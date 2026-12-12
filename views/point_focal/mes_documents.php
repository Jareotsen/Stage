<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
require_once '../../includes/csrf.php';
require_once '../../includes/dates.php';
require_once '../../includes/consultation_helpers.php';
require_once '../../includes/documents.php';
require_once '../../includes/documents_televersement.php';

is_authenticated();

if ($_SESSION['role'] !== 'point_focal') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

$resultat = $db->prepare("SELECT * FROM structure WHERE id_responsable = :id_responsable");
$resultat->execute([':id_responsable' => $_SESSION['user_id']]);
$structure = $resultat->fetch(PDO::FETCH_ASSOC);
$idStructure = $structure ? (int) $structure['id_struc'] : 0;

$erreur = null;
$saisie = ['nom_affichage' => '', 'visibilite' => 'public'];

if (televersement_trop_volumineux()) {
    $erreur = "Le fichier dépasse la taille autorisée.";

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifier_token_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Requête invalide. Veuillez réessayer.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'televerser') {
        $saisie['nom_affichage'] = trim((string) ($_POST['nom_affichage'] ?? ''));
        $saisie['visibilite'] = (string) ($_POST['visibility'] ?? 'public');

        if (!$structure) {
            $erreur = "Aucune structure n'est associée à votre compte.";
        } elseif (!in_array($saisie['visibilite'], ['public', 'prive'], true)) {
            $erreur = "La visibilité sélectionnée est invalide.";
        } else {
            $erreur = televerser_document(
                $db,
                $_FILES['documents'] ?? null,
                $saisie['nom_affichage'],
                $saisie['visibilite'] === 'public',
                $idStructure,
                null,
                (int) $_SESSION['user_id']
            );
            if ($erreur === null) {
                definir_flash("Le document a été téléversé avec succès.");
                header('Location: mes_documents.php');
                exit();
            }
        }

    } elseif ($action === 'supprimer') {
        $document = document_charger($db, $_POST['id_document'] ?? null);
        // Uniquement un document de SA structure
        if ($document && $idStructure > 0 && (int) $document['id_structure'] === $idStructure) {
            supprimer_document($db, $document);
            definir_flash("Document supprimé.");
        } else {
            definir_flash("Document introuvable.", 'erreur');
        }
        header('Location: mes_documents.php');
        exit();
    }
}

// Documents de la structure : ceux du point focal et ceux joints à ses consultations
$documents = [];
if ($structure) {
    $stmt = $db->prepare(
        "SELECT d.id_document, d.doc_url, d.nom_affichage, d.est_public, d.date_ajout, d.id_consultation,
                c.titre AS titre_consultation, u.username AS auteur
         FROM documents d
         LEFT JOIN consultations c ON c.id_consultation = d.id_consultation
         LEFT JOIN utilisateurs u ON u.id = d.id_auteur
         WHERE d.id_structure = :id
         ORDER BY d.date_ajout DESC, d.id_document DESC"
    );
    $stmt->execute([':id' => $idStructure]);
    $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$nbPublics = count(array_filter($documents, static fn(array $d): bool => (int) $d['est_public'] === 1));
$nbConfidentiels = count($documents) - $nbPublics;

$token = generer_token_csrf();

require '../../includes/header_dashboard.php';
?>

<style>
    .md-ext { display: inline-block; padding: 2px 8px; border-radius: 4px; background: #E8EDFB; color: #1B3FAE; font-size: .7rem; font-weight: 700; text-transform: uppercase; }
    .md-badge { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: .7rem; font-weight: 700; white-space: nowrap; }
    .md-badge.public { background: #E5F5EC; color: #0B6B3A; }
    .md-badge.prive { background: #FFF4DB; color: #8A5A00; }
    .md-lien { color: #1B3FAE; font-weight: 600; font-size: .8rem; margin-right: 10px; }
    .md-btn-suppr { padding: 5px 12px; border: 1px solid #c0392b; border-radius: 6px; background: #fff; color: #c0392b; font-weight: 700; font-size: .76rem; cursor: pointer; }
    .md-btn-suppr:hover { background: #c0392b; color: #fff; }
    .md-consultation { color: #667085; font-size: .8rem; }
    .md-visibilite { display: flex; flex-wrap: wrap; gap: 10px; }
    .md-visibilite label { display: flex; flex: 1 1 180px; gap: 10px; align-items: flex-start; padding: 12px 14px; border: 1px solid #DCD6C8; border-radius: 10px; cursor: pointer; font-size: .86rem; }
    .md-visibilite label:has(input:checked) { border-color: #009A44; background: #F1F8F4; }
    .md-visibilite small { display: block; color: #667085; font-size: .76rem; }
</style>

<div class="mrri-dashboard dashboard-point-focal">

    <?php $pageActive = 'documents'; require '../../includes/sidebar_point_focal.php'; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Documents</strong>
            </div>
            <div class="mrri-user">
                <div class="mrri-user-avatar">PF</div>
                <div class="mrri-user-info">
                    <div class="mrri-user-name"><?= echapper($structure['nom_struc'] ?? 'Point focal') ?></div>
                    <div class="mrri-user-role">Point focal</div>
                </div>
            </div>
        </header>

        <section class="mrri-content">

            <?php afficher_flash(); ?>

            <div class="mrri-page-header">
                <div>
                    <div class="mrri-breadcrumb"><a href="dashboard.php">Tableau de bord</a> / <span class="active">Documents</span></div>
                    <h1 class="mrri-page-title">Mes documents</h1>
                    <p class="mrri-page-description">
                        Documents téléversés pour <?= echapper($structure['nom_struc'] ?? 'votre structure') ?> :
                        <?= $nbPublics ?> public<?= $nbPublics > 1 ? 's' : '' ?>, <?= $nbConfidentiels ?> confidentiel<?= $nbConfidentiels > 1 ? 's' : '' ?>.
                    </p>
                </div>
                <?php if ($structure): ?>
                    <button type="button" class="mrri-btn mrri-btn-primary" data-mrri-modal="modal-ajouter-document">
                        <i class="bi bi-upload" aria-hidden="true"></i> Ajouter un document
                    </button>
                <?php endif; ?>
            </div>

            <div class="mrri-panel">
                <div class="mrri-panel-header">
                    <h2 class="mrri-panel-title">Documents (<?= count($documents) ?>)</h2>
                </div>
                <div class="mrri-panel-body" style="overflow-x:auto;">
                    <?php if (!$structure): ?>
                        <div class="cx-vide">
                            <strong>Aucune structure associée</strong>
                            <p>Votre compte n'est rattaché à aucune structure. Contactez l'administrateur.</p>
                        </div>
                    <?php elseif (empty($documents)): ?>
                        <div class="cx-vide">
                            <strong>Aucun document pour l'instant</strong>
                            <p>Partagez les rapports, textes et communiqués de votre structure.</p>
                            <button type="button" class="mrri-btn mrri-btn-primary" data-mrri-modal="modal-ajouter-document">Ajouter un document</button>
                        </div>
                    <?php else: ?>
                        <div class="mrri-vues-liste" data-vues="documents-point-focal" data-vue="tableau">
                        <table class="cg-table">
                            <thead>
                                <tr><th>Document</th><th>Type</th><th>Visibilité</th><th>Consultation</th><th>Ajouté le</th><th>Par</th><th>Actions</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($documents as $d): ?>
                                    <?php $public = (int) $d['est_public'] === 1; ?>
                                    <tr>
                                        <td><strong><?= echapper($d['nom_affichage'] ?: 'Sans titre') ?></strong></td>
                                        <td><span class="md-ext"><?= echapper(document_extension($d)) ?></span></td>
                                        <td><span class="md-badge <?= $public ? 'public' : 'prive' ?>"><?= $public ? 'Public' : 'Confidentiel' ?></span></td>
                                        <td class="md-consultation"><?= !empty($d['titre_consultation']) ? echapper(mb_strimwidth($d['titre_consultation'], 0, 60, '…')) : '—' ?></td>
                                        <td><?= !empty($d['date_ajout']) ? formaterDateFr($d['date_ajout']) : '—' ?></td>
                                        <td><?= echapper($d['auteur'] ?? '—') ?></td>
                                        <td style="white-space:nowrap;">
                                            <a class="md-lien" href="../public/document.php?id=<?= (int) $d['id_document'] ?>">Voir</a>
                                            <a class="md-lien" href="../telecharger.php?id_document=<?= (int) $d['id_document'] ?>">Télécharger</a>
                                            <form action="" method="post" style="display:inline;"
                                                  data-confirmer-titre="Supprimer le document ?" data-confirmer="Cette action est définitive." data-confirmer-bouton="Supprimer" data-confirmer-type="danger">
                                                <input type="hidden" name="csrf_token" value="<?= echapper($token) ?>">
                                                <input type="hidden" name="action" value="supprimer">
                                                <input type="hidden" name="id_document" value="<?= (int) $d['id_document'] ?>">
                                                <button type="submit" class="md-btn-suppr">Supprimer</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </section>
    </main>
</div>

<?php if ($structure): ?>
<dialog class="mrri-modal" id="modal-ajouter-document" aria-labelledby="modal-ajouter-document-titre"<?= $erreur ? ' data-ouvrir' : '' ?>>
    <div class="mrri-modal-header">
        <div>
            <h2 class="mrri-modal-title" id="modal-ajouter-document-titre">Ajouter un document</h2>
            <p class="mrri-modal-subtitle">Pour <?= echapper($structure['nom_struc']) ?>.</p>
        </div>
        <button type="button" class="mrri-modal-close" data-mrri-modal-close aria-label="Fermer">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>
    <div class="mrri-modal-body">
        <?php if ($erreur): ?>
            <div class="mrri-alert mrri-alert-danger"><?= echapper($erreur) ?></div>
        <?php endif; ?>

        <form id="form-ajouter-document" action="" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= echapper($token) ?>">
            <input type="hidden" name="action" value="televerser">

            <div class="mb-3">
                <label for="nom_affichage" class="form-label">Titre du document</label>
                <input type="text" id="nom_affichage" name="nom_affichage" class="form-control" maxlength="225" required
                       placeholder="Ex. : Rapport annuel 2026" value="<?= echapper($saisie['nom_affichage']) ?>">
            </div>

            <div class="mb-3">
                <label for="documents" class="form-label">Fichier</label>
                <input type="file" id="documents" name="documents" class="form-control" accept=".pdf,.doc,.docx,.txt" required>
                <div class="form-text">PDF, Word ou texte.</div>
            </div>

            <fieldset class="mb-3">
                <legend class="form-label">Visibilité</legend>
                <div class="md-visibilite">
                    <label>
                        <input type="radio" name="visibility" value="public" <?= $saisie['visibilite'] !== 'prive' ? 'checked' : '' ?>>
                        <span>Public<small>Visible et téléchargeable par tous les citoyens.</small></span>
                    </label>
                    <label>
                        <input type="radio" name="visibility" value="prive" <?= $saisie['visibilite'] === 'prive' ? 'checked' : '' ?>>
                        <span>Confidentiel<small>Réservé à votre structure et aux agents du ministère.</small></span>
                    </label>
                </div>
            </fieldset>
        </form>
    </div>
    <div class="mrri-modal-footer">
        <button type="button" class="mrri-btn mrri-btn-outline" data-mrri-modal-close>Annuler</button>
        <button type="submit" class="mrri-btn mrri-btn-primary" form="form-ajouter-document">Téléverser</button>
    </div>
</dialog>
<?php endif; ?>

<?php require '../../includes/footer_dashboard.php'; ?>
