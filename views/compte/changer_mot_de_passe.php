<?php
/* =========================================================
   CHANGER MON MOT DE PASSE — commune à tous les rôles
   Deux situations :
   1. Changement OBLIGATOIRE : le compte utilise un mot de passe donné par le
      super administrateur ($_SESSION['doit_changer_mdp'] = 1). L'utilisateur
      est redirigé ici par includes/auth.php et ne peut aller nulle part ailleurs
      tant qu'il n'a pas choisi son propre mot de passe.
   2. Changement VOLONTAIRE : lien « Mon mot de passe » du menu.
   ========================================================= */
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/csrf.php';
require_once '../../includes/flash.php';
require_once '../../includes/audit.php';
is_authenticated();

$obligatoire = !empty($_SESSION['doit_changer_mdp']);
$erreur = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actuel = (string) ($_POST['mot_de_passe_actuel'] ?? '');
    $nouveau = (string) ($_POST['nouveau_mot_de_passe'] ?? '');
    $confirmation = (string) ($_POST['confirmation'] ?? '');

    // Le hash actuel est relu en base (jamais gardé en session)
    $moi = $db->prepare("SELECT password FROM utilisateurs WHERE id = :id");
    $moi->execute([':id' => $_SESSION['user_id']]);
    $hashActuel = (string) $moi->fetchColumn();

    // Trace commune à toutes les tentatives
    $cible = ['cible_type' => 'utilisateur', 'cible_id' => $_SESSION['user_id'], 'cible_libelle' => $_SESSION['username'] ?? null];

    if (!verifier_token_csrf($_POST['csrf_token'] ?? null)) {
        $erreur = "La session a expiré. Rechargez la page et réessayez.";
    } elseif (!password_verify($actuel, $hashActuel)) {
        // On redemande l'ancien mot de passe : quelqu'un qui trouve une session
        // ouverte sur un poste ne peut pas s'approprier le compte
        $erreur = "Mot de passe actuel incorrect.";
        journaliser($db, 'compte.changement_mdp', $cible + [
            'resultat' => 'echec', 'details' => ['Motif' => 'Mot de passe actuel incorrect'],
        ]);
    } elseif (mb_strlen($nouveau) < 8) {
        $erreur = "Le nouveau mot de passe doit contenir au moins 8 caractères.";
    } elseif ($nouveau !== $confirmation) {
        $erreur = "La confirmation ne correspond pas au nouveau mot de passe.";
    } elseif (password_verify($nouveau, $hashActuel)) {
        // Sinon, le mot de passe connu du super administrateur resterait valable
        $erreur = "Le nouveau mot de passe doit être différent de l'actuel.";
    } elseif (strcasecmp($nouveau, (string) ($_SESSION['username'] ?? '')) === 0) {
        $erreur = "Le mot de passe ne doit pas être identique à votre identifiant.";
    } else {
        // Nouveau mot de passe enregistré ET drapeau baissé, dans la même requête
        $maj = $db->prepare("UPDATE utilisateurs SET password = :password, doit_changer_mdp = 0 WHERE id = :id");
        $maj->execute([':password' => password_hash($nouveau, PASSWORD_DEFAULT), ':id' => $_SESSION['user_id']]);

        journaliser($db, 'compte.changement_mdp', $cible + [
            'details' => ['Type' => $obligatoire ? 'Obligatoire (mot de passe provisoire remplacé)' : 'Volontaire'],
        ]);

        // Nouvel identifiant de session après un changement de mot de passe
        session_regenerate_id(true);
        unset($_SESSION['doit_changer_mdp']);

        definir_flash("Votre mot de passe a été modifié. Vous seul le connaissez désormais.");
        redirection_vers_les_dashboards($_SESSION['role']);
    }
}

require '../../includes/header_dashboard.php';
?>
<main class="container py-5" style="max-width: 560px;">
    <div class="mrri-panel">
        <div class="mrri-panel-header">
            <h1 class="mrri-panel-title" style="font-size: 1.4rem;">
                <i class="bi bi-shield-lock" aria-hidden="true"></i>
                <?= $obligatoire ? 'Choisissez votre mot de passe' : 'Changer mon mot de passe' ?>
            </h1>
        </div>
        <div class="mrri-panel-body">

            <?php if ($obligatoire): ?>
                <div class="alert alert-warning">
                    Votre mot de passe actuel vous a été remis par l'administrateur.
                    <strong>Pour des raisons de sécurité, vous devez en choisir un nouveau</strong>
                    avant d'accéder à votre espace. Vous seul le connaîtrez.
                </div>
            <?php endif; ?>

            <?php if ($erreur): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form method="post" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generer_token_csrf(), ENT_QUOTES, 'UTF-8') ?>">

                <div class="mb-3">
                    <label class="form-label" for="mot_de_passe_actuel">
                        <?= $obligatoire ? 'Mot de passe remis par l\'administrateur' : 'Mot de passe actuel' ?>
                    </label>
                    <input type="password" id="mot_de_passe_actuel" name="mot_de_passe_actuel"
                           class="form-control" required autocomplete="current-password">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="nouveau_mot_de_passe">Nouveau mot de passe</label>
                    <input type="password" id="nouveau_mot_de_passe" name="nouveau_mot_de_passe"
                           class="form-control" minlength="8" required autocomplete="new-password"
                           aria-describedby="aide-mdp">
                    <div id="aide-mdp" class="form-text">8 caractères minimum, différent de l'actuel et de votre identifiant.</div>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="confirmation">Confirmer le nouveau mot de passe</label>
                    <input type="password" id="confirmation" name="confirmation"
                           class="form-control" minlength="8" required autocomplete="new-password">
                </div>

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <?php if ($obligatoire): ?>
                        <a href="../../deconnexion.php" class="btn btn-outline-secondary">Se déconnecter</a>
                    <?php else: ?>
                        <a href="../<?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8') ?>/dashboard.php" class="btn btn-outline-secondary">Retour à mon espace</a>
                    <?php endif; ?>
                    <button type="submit" class="mrri-btn mrri-btn-primary">Enregistrer mon mot de passe</button>
                </div>
            </form>
        </div>
    </div>
</main>
<?php require '../../includes/footer_dashboard.php'; ?>
