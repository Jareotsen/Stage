<?php
require_once '../../config/database.php';
require_once '../../includes/auth.php';
require_once '../../includes/flash.php';
require_once '../../includes/csrf.php';
require_once '../../includes/documents_televersement.php';

is_authenticated();

// Vérifier le rôle de l'utilisateur
if ($_SESSION['role'] !== 'point_focal') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

// Récupérer la structure associée au point focal
$resultat = $db->prepare(
    "SELECT * FROM structure WHERE id_responsable = :id_responsable"
);

$resultat->execute([
    ':id_responsable' => $_SESSION['user_id']
]);

$structures = $resultat->fetch(PDO::FETCH_ASSOC);

$erreur = '';

if (televersement_trop_volumineux()) {
    $erreur = "Le fichier dépasse la taille autorisée.";

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Vérifier le jeton CSRF
    if (!verifier_token_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Requête invalide. Veuillez réessayer.');
    }

    $visibility = $_POST['visibility'] ?? 'public';

    // 2. Vérifier que le point focal possède une structure
    if (!$structures) {
        $erreur = "Aucune structure n'est associée à votre compte.";

    } elseif (!in_array($visibility, ['public', 'prive'], true)) {
        $erreur = "La visibilité sélectionnée est invalide.";

    } else {
        // 3. Contrôles du fichier, enregistrement sur le disque et en base
        $erreur = televerser_document(
            $db,
            $_FILES['documents'] ?? null,
            $_POST['nom_affichage'] ?? '',
            $visibility === 'public',
            (int) $structures['id_struc'],
            null,
            (int) $_SESSION['user_id']
        );

        if ($erreur === null) {
            definir_flash("Le document a été téléversé avec succès.");
            header("Location: dashboard.php");
            exit();
        }
    }
}
// Générer le jeton CSRF une seule fois pour le formulaire
$token = generer_token_csrf();

require '../../includes/header_dashboard.php';
?>

<?php
$pageActive = 'documents';
require '../../includes/sidebar_point_focal.php';
?>

<main class="container my-4" style="max-width: 560px;">

    <h1 class="h3">Téléverser un document</h1>

    <p class="text-secondary">
        Pour :
        <strong>
            <?= htmlspecialchars($structures['nom_struc'] ?? '', ENT_QUOTES, 'UTF-8') ?>
        </strong>
    </p>

    <?php if (!empty($erreur)): ?>
        <div class="alert alert-danger" role="alert">
            <?= htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form action="" method="post" enctype="multipart/form-data">

        <div class="mb-3">
            <label for="nom_affichage" class="form-label">
                Titre du document
            </label>

            <input
                type="text"
                id="nom_affichage"
                name="nom_affichage"
                class="form-control"
                placeholder="Ex. : Rapport annuel 2026"
                maxlength="225"
                required
            >
        </div>

        <div class="mb-3">
            <label for="documents" class="form-label">
                Fichier
            </label>

            <input
                type="file"
                id="documents"
                name="documents"
                accept=".pdf,.doc,.docx,.txt"
                class="form-control"
                required
            >
        </div>

        <div class="mb-3">
            <label class="form-label d-block">
                Visibilité
            </label>

            <div class="form-check form-check-inline">
                <input
                    class="form-check-input"
                    type="radio"
                    name="visibility"
                    value="public"
                    id="vPublic"
                    checked
                >

                <label class="form-check-label" for="vPublic">
                    Public
                </label>
            </div>

            <div class="form-check form-check-inline">
                <input
                    class="form-check-input"
                    type="radio"
                    name="visibility"
                    value="prive"
                    id="vPrive"
                >

                <label class="form-check-label" for="vPrive">
                    Confidentiel
                </label>
            </div>
        </div>

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>"
        >

        <button type="submit" class="btn btn-mrri">
            Téléverser
        </button>

    </form>

</main>

<?php
require '../../includes/footer_dashboard.php';
?>

