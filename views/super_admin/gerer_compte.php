<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
require_once '../../includes/csrf.php';
require_once '../../includes/audit.php';
is_authenticated();

if ($_SESSION['role'] !== 'super_admin') {
    redirection_vers_les_dashboards($_SESSION['role']);
}


$erreur = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

if (!verifier_token_csrf($_POST['csrf_token'] ?? null)) {
    exit('Requête invalide.');
}
    $action = $_POST['action'] ?? '';
    $idCible = $_POST['id'] ?? null;

    // Changement de son propre mot de passe : le mot de passe actuel est exigé
    if ($action === 'mon_mot_de_passe') {
        $actuel = (string) ($_POST['mot_de_passe_actuel'] ?? '');
        $nouveau = (string) ($_POST['nouveau_mot_de_passe'] ?? '');
        $confirmation = (string) ($_POST['confirmation'] ?? '');

        $moi = $db->prepare("SELECT password FROM utilisateurs WHERE id = :id");
        $moi->execute([':id' => $_SESSION['user_id']]);
        $hashActuel = (string) $moi->fetchColumn();

        if (!password_verify($actuel, $hashActuel)) {
            definir_flash("Mot de passe actuel incorrect.", 'erreur');
            journaliser($db, 'compte.changement_mdp', [
                'resultat' => 'echec', 'cible_type' => 'utilisateur',
                'cible_id' => $_SESSION['user_id'], 'cible_libelle' => $_SESSION['username'] ?? null,
                'details' => ['Motif' => 'Mot de passe actuel incorrect'],
            ]);
        } elseif (mb_strlen($nouveau) < 8) {
            definir_flash("Le nouveau mot de passe doit contenir au moins 8 caractères.", 'erreur');
        } elseif ($nouveau !== $confirmation) {
            definir_flash("La confirmation ne correspond pas au nouveau mot de passe.", 'erreur');
        } else {
            $maj = $db->prepare("UPDATE utilisateurs SET password = :password WHERE id = :id");
            $maj->execute([':password' => password_hash($nouveau, PASSWORD_DEFAULT), ':id' => $_SESSION['user_id']]);
            journaliser($db, 'compte.changement_mdp', [
                'cible_type' => 'utilisateur', 'cible_id' => $_SESSION['user_id'], 'cible_libelle' => $_SESSION['username'] ?? null,
            ]);
            definir_flash("Votre mot de passe a été modifié.");
        }
        header("Location: gerer_compte.php");
        exit();
    }

    $verif = $db->prepare(
        "SELECT u.username, u.role, s.nom_struc
         FROM utilisateurs u LEFT JOIN structure s ON s.id_responsable = u.id
         WHERE u.id = :id"
    );
    $verif->execute([':id' => $idCible]);
    $compteCible = $verif->fetch(PDO::FETCH_ASSOC);
    // Élément visé, commun à toutes les traces ci-dessous
    $cibleAudit = ['cible_type' => 'utilisateur', 'cible_id' => $idCible, 'cible_libelle' => $compteCible['username'] ?? null];
    if (!$compteCible || $compteCible['role'] === 'super_admin') {
        $erreur = "Action non autorisée sur ce compte.";
        $actionsAudit = ['supprimer' => 'compte.suppression', 'modifier' => 'compte.modification', 'mot_de_passe' => 'compte.reinitialisation_mdp'];
        if (isset($actionsAudit[$action])) {
            journaliser($db, $actionsAudit[$action], $cibleAudit + [
                'resultat' => 'echec',
                'details' => ['Motif' => $compteCible ? 'Compte super administrateur protégé' : 'Compte inexistant'],
            ]);
        }
   } elseif ($action === 'supprimer') {
    try {
        $db->beginTransaction();

        $detacher = $db->prepare("UPDATE structure SET id_responsable = NULL WHERE id_responsable = :id");
        $detacher->execute([':id' => $idCible]);

        $supprimer = $db->prepare("DELETE FROM utilisateurs WHERE id = :id");
        $supprimer->execute([':id' => $idCible]);

        $db->commit();
        journaliser($db, 'compte.suppression', $cibleAudit + [
            'details' => array_filter([
                'Rôle' => AUDIT_ROLES[$compteCible['role']] ?? $compteCible['role'],
                'Structure détachée' => $compteCible['nom_struc'],
            ]),
        ]);
        definir_flash("Compte supprimé.");
    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();   // annule aussi le détachement de la structure
        }
        if (($e->errorInfo[1] ?? null) === 1451) {
            journaliser($db, 'compte.suppression', $cibleAudit + [
                'resultat' => 'echec', 'details' => ['Motif' => 'Compte lié à des données à conserver'],
            ]);
            definir_flash("Suppression impossible : ce compte est lié à des demandes ou à d'autres données qui doivent être conservées.", 'erreur');
        } else {
            error_log("Suppression compte : " . $e->getMessage());
            definir_flash("Impossible de supprimer le compte. Veuillez réessayer.", 'erreur');
        }
    }
    header("Location: gerer_compte.php");
    exit();
} elseif ($action === 'modifier') {
        $nouveauRole = in_array($_POST['role'] ?? '', ['point_focal', 'agent_ministere'], true) ? $_POST['role'] : '';
        if ($nouveauRole === '') {
            exit('Rôle invalide.');
        }
        $nouvelleStructure = filter_var($_POST['structure'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        // Structure visée : doit exister ; on note son responsable actuel pour prévenir l'administrateur
        $ancienResponsable = null;
        if ($nouveauRole === 'point_focal') {
            $verifStructure = $db->prepare(
                "SELECT s.id_struc, u.username AS responsable, s.id_responsable
                 FROM structure s LEFT JOIN utilisateurs u ON u.id = s.id_responsable
                 WHERE s.id_struc = :id"
            );
            $verifStructure->execute([':id' => $nouvelleStructure ?: 0]);
            $structureVisee = $verifStructure->fetch(PDO::FETCH_ASSOC);
            if (!$structureVisee) {
                definir_flash("Choisissez une structure valide pour un point focal.", 'erreur');
                header("Location: gerer_compte.php");
                exit();
            }
            if (!empty($structureVisee['id_responsable']) && (int) $structureVisee['id_responsable'] !== (int) $idCible) {
                $ancienResponsable = $structureVisee['responsable'];
            }
        }

        // Rôle + détachement + rattachement : tout ou rien
        $db->beginTransaction();

        $majRole = $db->prepare("UPDATE utilisateurs SET role = :role WHERE id = :id");
        $majRole->execute([':role' => $nouveauRole, ':id' => $idCible]);

        $detacher = $db->prepare("UPDATE structure SET id_responsable = NULL WHERE id_responsable = :id");
        $detacher->execute([':id' => $idCible]);

        if ($nouveauRole === 'point_focal') {
            $rattacher = $db->prepare("UPDATE structure SET id_responsable = :id WHERE id_struc = :id_struc");
            $rattacher->execute([':id' => $idCible, ':id_struc' => $nouvelleStructure]);
        }

        $db->commit();

        $nomNouvelleStructure = null;
        if ($nouveauRole === 'point_focal') {
            $nomStmt = $db->prepare("SELECT nom_struc FROM structure WHERE id_struc = :id");
            $nomStmt->execute([':id' => $nouvelleStructure]);
            $nomNouvelleStructure = $nomStmt->fetchColumn() ?: null;
        }
        $differences = audit_differences(
            ['Rôle' => AUDIT_ROLES[$compteCible['role']] ?? $compteCible['role'], 'Structure rattachée' => $compteCible['nom_struc']],
            ['Rôle' => AUDIT_ROLES[$nouveauRole], 'Structure rattachée' => $nomNouvelleStructure]
        );
        if ($ancienResponsable !== null) {
            $differences['Ancien point focal détaché de la structure'] = $ancienResponsable;
        }
        journaliser($db, 'compte.modification', $cibleAudit + [
            'details' => $differences ?: ['Changement' => 'Aucun (rôle et structure identiques)'],
        ]);

        definir_flash($ancienResponsable !== null
            ? "Compte mis à jour. Attention : « {$ancienResponsable} » n'est plus rattaché à cette structure."
            : "Compte mis à jour.", $ancienResponsable !== null ? 'warning' : 'succes');
        header("Location: gerer_compte.php");
        exit();
    } elseif ($action === 'mot_de_passe') {
        $nouveauMotDePasse = (string) ($_POST['nouveau_mot_de_passe'] ?? '');
        if (mb_strlen($nouveauMotDePasse) < 8) {
            definir_flash("Le nouveau mot de passe doit contenir au moins 8 caractères.", 'erreur');
        } else {
            // doit_changer_mdp = 1 : l'utilisateur devra choisir son propre mot de passe à la connexion
            $majMotDePasse = $db->prepare("UPDATE utilisateurs SET password = :password, doit_changer_mdp = 1 WHERE id = :id");
            $majMotDePasse->execute([
                ':password' => password_hash($nouveauMotDePasse, PASSWORD_DEFAULT),
                ':id' => $idCible,
            ]);
            // Un mot de passe remis par l'administrateur lève aussi le blocage dû aux essais ratés
            $debloquer = $db->prepare("DELETE FROM tentatives_connexion WHERE username = :username");
            $debloquer->execute([':username' => $compteCible['username']]);
            journaliser($db, 'compte.reinitialisation_mdp', $cibleAudit + [
                'details' => $debloquer->rowCount() > 0 ? ['Compte débloqué' => $debloquer->rowCount() . ' échec(s) de connexion effacé(s)'] : null,
            ]);
            definir_flash("Mot de passe du compte « {$compteCible['username']} » réinitialisé. Communiquez-le à l'utilisateur par un canal sûr : il devra le remplacer à sa prochaine connexion.");
        }
        header("Location: gerer_compte.php");
        exit();
    }
}
$comptesStmt = $db->query("
    SELECT utilisateurs.id, utilisateurs.username, utilisateurs.role, structure.nom_struc, structure.id_struc
    FROM utilisateurs
    LEFT JOIN structure ON structure.id_responsable = utilisateurs.id
    WHERE utilisateurs.role != 'super_admin'
    ORDER BY utilisateurs.role, utilisateurs.username
");
$comptes = $comptesStmt->fetchAll(PDO::FETCH_ASSOC);

// rôle => [classes du badge, libellé]
$badgesRoles = [
    'point_focal'       => ['bg-secondary-subtle text-secondary', 'Point focal'],
    'agent_ministere'   => ['bg-warning-subtle text-warning-emphasis', 'Agent du Ministère'],
];

$structuresStmt = $db->query("SELECT id_struc, nom_struc FROM structure ORDER BY nom_struc");
$toutesLesStructures = $structuresStmt->fetchAll(PDO::FETCH_ASSOC);

require '../../includes/header_dashboard.php';
?>
<style>
    /* ---------- Cartes de compte : affichage Tableau (lignes) et Grille (cartes) ---------- */
    .comptes-liste { --vue-min: 320px; --vue-gap: 16px; --vue-gap-tableau: 0px; }
    .compte-carte, .compte-carte * { min-width: 0; }
    .compte-carte .form-select, .compte-carte .form-control { width: 100%; max-width: 100%; text-overflow: ellipsis; }
    .compte-carte .btn { white-space: nowrap; }
    .compte-carte [hidden] { display: none !important; }

    .compte-tete { display: flex; align-items: center; gap: 12px; }
    .compte-avatar { display: flex; flex: 0 0 40px; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 50%; background: #E6F4EC; color: #006B30; font-size: .8rem; font-weight: 800; }
    .compte-identite { display: flex; flex-direction: column; align-items: flex-start; gap: 4px; }
    .compte-identite strong { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .98rem; }
    .compte-rattache { display: flex; gap: 8px; margin: 10px 0 0; color: #6A7489; font-size: .8rem; line-height: 1.45; }
    .compte-rattache i { flex-shrink: 0; margin-top: 2px; }
    .compte-rattache b { color: #344054; font-weight: 600; overflow-wrap: anywhere; }
    .compte-vide { font-style: italic; }

    .compte-bloc { display: flex; flex-direction: column; gap: 6px; margin: 0; }
    .compte-label { color: #6A7489; font-size: .7rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
    .compte-bloc .btn { align-self: flex-start; }
    .compte-suppr { margin: 0; }

    /* Tableau : une ligne par compte, 4 colonnes */
    .comptes-liste[data-vue="tableau"] .compte-carte {
        display: grid;
        grid-template-columns: minmax(200px, 1.2fr) minmax(220px, 1.4fr) minmax(190px, 1fr) auto;
        align-items: start;
        gap: 18px;
        padding: 18px 4px;
        border-bottom: 1px solid #F1EDE3;
    }
    .comptes-liste[data-vue="tableau"] .compte-carte:last-child { border-bottom: 0; }
    .comptes-liste[data-vue="tableau"] .compte-suppr { align-self: center; }

    /* Grille : une carte par compte, sections empilées */
    .comptes-liste[data-vue="grille"] .compte-carte {
        display: flex;
        flex-direction: column;
        gap: 14px;
        padding: 18px;
        border: 1px solid #E9E4D7;
        border-radius: 14px;
        background: #fff;
    }
    .comptes-liste[data-vue="grille"] .compte-bloc { padding-top: 14px; border-top: 1px solid #F1EDE3; }
    .comptes-liste[data-vue="grille"] .compte-suppr { margin-top: auto; padding-top: 14px; border-top: 1px solid #F1EDE3; }

    /* Écrans moyens : le tableau passe sur deux colonnes */
    @media (max-width: 1199.98px) {
        .comptes-liste[data-vue="tableau"] .compte-carte { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .comptes-liste[data-vue="tableau"] .compte-suppr { align-self: end; }
    }
    @media (max-width: 575.98px) {
        .comptes-liste[data-vue="tableau"] .compte-carte { grid-template-columns: minmax(0, 1fr); }
    }
</style>

<?php $pageActive = 'comptes'; require '../../includes/sidebar_super_admin.php'; ?>
<main class="container my-4" style="max-width: 1180px;">
    <?php afficher_flash(); ?>
    <h1 class="h3">Gestion des comptes</h1>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="dashboard.php" class="link-secondary">← Retour au tableau de bord</a>
        <button type="button" class="btn btn-mrri" data-mrri-modal="modal-mon-mot-de-passe">
            <i class="bi bi-key" aria-hidden="true"></i> Modifier mon mot de passe
        </button>
    </div>
     
    <?php if ($erreur && ($_POST['action'] ?? '') !== 'mon_mot_de_passe'): ?><div class="alert alert-danger"><?= htmlspecialchars($erreur) ?></div><?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-body">
            <?php if (empty($comptes)): ?><p class="text-secondary">Aucun compte à gérer pour le moment.</p><?php endif; ?>
            
            <?php if (!empty($comptes)): ?>
            <div class="comptes-liste" data-vues="comptes" data-vue="tableau">
            <?php foreach ($comptes as $compte): ?>
                <?php
                    $idCompte = (int) $compte['id'];
                    $nomCompte = htmlspecialchars($compte['username']);
                    [$classeBadge, $libelleRole] = $badgesRoles[$compte['role']] ?? ['bg-light text-dark', $compte['role']];
                    $estPointFocal = $compte['role'] === 'point_focal';
                ?>
                <article class="compte-carte">
                    <div class="compte-infos">
                        <div class="compte-tete">
                            <span class="compte-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($compte['username'], 0, 2))) ?></span>
                            <div class="compte-identite">
                                <strong title="<?= $nomCompte ?>"><?= $nomCompte ?></strong>
                                <span class="badge <?= $classeBadge ?>"><?= htmlspecialchars($libelleRole) ?></span>
                            </div>
                        </div>
                        <p class="compte-rattache">
                            <i class="bi bi-building" aria-hidden="true"></i>
                            <?php if ($compte['nom_struc']): ?>
                                <span>Rattaché à : <b><?= htmlspecialchars($compte['nom_struc']) ?></b></span>
                            <?php else: ?>
                                <span class="compte-vide">Aucune structure rattachée</span>
                            <?php endif; ?>
                        </p>
                    </div>

                    <form action="" method="post" class="compte-bloc">
                        <input type="hidden" name="action" value="modifier">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generer_token_csrf()) ?>">
                        <input type="hidden" name="id" value="<?= $idCompte ?>">
                        <label class="compte-label" for="role-<?= $idCompte ?>">Rôle et rattachement</label>
                        <select name="role" id="role-<?= $idCompte ?>" class="form-select form-select-sm" onchange="basculerStructure(<?= $idCompte ?>, this.value)">
                            <option value="point_focal" <?= $estPointFocal ? 'selected' : '' ?>>Point focal</option>
                            <option value="agent_ministere" <?= $compte['role'] === 'agent_ministere' ? 'selected' : '' ?>>Agent Ministère</option>
                        </select>
                        <select name="structure" id="structure-select-<?= $idCompte ?>" class="form-select form-select-sm"
                                aria-label="Structure rattachée à <?= $nomCompte ?>" <?= $estPointFocal ? '' : 'hidden' ?>>
                            <?php foreach ($toutesLesStructures as $s): ?>
                                <option value="<?= $s['id_struc'] ?>" <?= $s['id_struc'] == $compte['id_struc'] ? 'selected' : '' ?>><?= htmlspecialchars($s['nom_struc']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-outline-success btn-sm">Enregistrer</button>
                    </form>

                    <form action="" method="post" class="compte-bloc"
                          data-confirmer-titre="Réinitialiser le mot de passe ?"
                          data-confirmer="<?= htmlspecialchars('Un mot de passe provisoire sera attribué au compte « ' . $compte['username'] . ' ». L\'utilisateur devra le changer à sa prochaine connexion.', ENT_QUOTES) ?>"
                          data-confirmer-bouton="Réinitialiser">
                        <input type="hidden" name="action" value="mot_de_passe">
                        <input type="hidden" name="id" value="<?= $idCompte ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generer_token_csrf()) ?>">
                        <label class="compte-label" for="mdp-<?= $idCompte ?>">Nouveau mot de passe</label>
                        <input type="password" id="mdp-<?= $idCompte ?>" name="nouveau_mot_de_passe" class="form-control form-control-sm"
                               placeholder="8 caractères minimum" minlength="8" required autocomplete="new-password"
                               title="Nouveau mot de passe pour <?= $nomCompte ?>">
                        <button type="submit" class="btn btn-outline-secondary btn-sm">Réinitialiser</button>
                    </form>

                    <form action="" method="post" class="compte-suppr" data-confirmer-titre="Supprimer le compte ?" data-confirmer="Le compte sera supprimé définitivement. Les actions déjà enregistrées restent dans le journal d'audit." data-confirmer-bouton="Supprimer" data-confirmer-type="danger">
                        <input type="hidden" name="action" value="supprimer">
                        <input type="hidden" name="id" value="<?= $idCompte ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generer_token_csrf()) ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm" aria-label="Supprimer le compte <?= $nomCompte ?>">
                            <i class="bi bi-trash3" aria-hidden="true"></i> Supprimer
                        </button>
                    </form>
                </article>
            <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<script>
    
function basculerStructure(id, role) {
    document.getElementById('structure-select-' + id).hidden = role !== 'point_focal';
}
</script>

<dialog class="mrri-modal" id="modal-mon-mot-de-passe" aria-labelledby="modal-mon-mot-de-passe-titre"<?= ($erreur && ($_POST['action'] ?? '') === 'mon_mot_de_passe') ? ' data-ouvrir' : '' ?>>
    <div class="mrri-modal-header">
        <div>
            <h2 class="mrri-modal-title" id="modal-mon-mot-de-passe-titre">Mon mot de passe</h2>
            <p class="mrri-modal-subtitle">Saisissez votre mot de passe actuel puis le nouveau.</p>
        </div>
        <button type="button" class="mrri-modal-close" data-mrri-modal-close aria-label="Fermer">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>
    <div class="mrri-modal-body">
        <?php if ($erreur && ($_POST['action'] ?? '') === 'mon_mot_de_passe'): ?>
            <div class="mrri-alert mrri-alert-danger"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <form id="form-mon-mot-de-passe" action="" method="post">
            <input type="hidden" name="action" value="mon_mot_de_passe">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generer_token_csrf()) ?>">
            <div class="mb-3">
                <label class="form-label" for="mot_de_passe_actuel">Mot de passe actuel</label>
                <input type="password" id="mot_de_passe_actuel" name="mot_de_passe_actuel" class="form-control" required autocomplete="current-password">
            </div>
            <div class="mb-3">
                <label class="form-label" for="nouveau_mdp">Nouveau mot de passe</label>
                <input type="password" id="nouveau_mdp" name="nouveau_mot_de_passe" class="form-control" minlength="8" required autocomplete="new-password">
                <div class="form-text">8 caractères minimum.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="confirmation">Confirmation</label>
                <input type="password" id="confirmation" name="confirmation" class="form-control" minlength="8" required autocomplete="new-password">
            </div>
        </form>
    </div>
    <div class="mrri-modal-footer">
        <button type="button" class="mrri-btn mrri-btn-outline" data-mrri-modal-close>Annuler</button>
        <button type="submit" class="mrri-btn mrri-btn-primary" form="form-mon-mot-de-passe">Modifier</button>
    </div>
</dialog>

<?php require '../../includes/footer_dashboard.php'; ?>
