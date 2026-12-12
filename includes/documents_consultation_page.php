<?php
/*
 * Documents publics d'une consultation : téléversement, liste, suppression.
 * Partagé par l'agent du ministère et le point focal. La page qui l'inclut
 * a déjà vérifié le rôle ET que l'utilisateur a le droit de gérer cette consultation.
 *
 * Variables attendues :
 *   $consultation    ligne de la consultation (id_consultation, titre, theme, id_structure, statut, date_fermeture)
 *   $pageRetour      lien de retour vers la liste des consultations
 *   $sidebar         fichier de sidebar à inclure (ex. 'sidebar_agent.php')
 *   $classeDashboard classe CSS du tableau de bord (ex. 'dashboard-agent')
 *   $avatar, $nomUtilisateur, $roleUtilisateur  affichage de la barre du haut
 */

/**
 * @var PDO    $db
 * @var array  $consultation
 * @var string $pageRetour
 * @var string $sidebar
 * @var string $classeDashboard
 * @var string $avatar
 * @var string $nomUtilisateur
 * @var string $roleUtilisateur
 */

require_once __DIR__ . '/documents_televersement.php';

$idConsultation = (int) $consultation['id_consultation'];
$urlPage = 'documents_consultation.php?id=' . $idConsultation;
$erreur = null;
$titreSaisi = '';

if (televersement_trop_volumineux()) {
    $erreur = "Le fichier dépasse la taille autorisée.";

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifier_token_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Requête invalide. Veuillez réessayer.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'televerser') {
        $titreSaisi = trim((string) ($_POST['nom_affichage'] ?? ''));

        // Toujours public : ces documents sont mis à disposition des citoyens.
        // id_structure suit la consultation (NULL pour une consultation générale).
        $erreur = televerser_document(
            $db,
            $_FILES['document'] ?? null,
            $titreSaisi,
            true,
            $consultation['id_structure'] !== null ? (int) $consultation['id_structure'] : null,
            $idConsultation,
            (int) $_SESSION['user_id']
        );

        if ($erreur === null) {
            definir_flash("Le document a été ajouté à la consultation. Il est désormais téléchargeable par les citoyens.");
            header("Location: $urlPage");
            exit();
        }

    } elseif ($action === 'supprimer') {
        $document = document_charger($db, $_POST['id_document'] ?? null);

        // Uniquement un document public de CETTE consultation
        // (jamais un document confidentiel)
        if ($document
            && (int) $document['id_consultation'] === $idConsultation
            && (int) $document['est_public'] === 1) {
            supprimer_document($db, $document);
            definir_flash("Document supprimé.");
        } else {
            definir_flash("Document introuvable.", 'erreur');
        }
        header("Location: $urlPage");
        exit();
    }
}

$liste = $db->prepare(
    "SELECT d.id_document, d.nom_affichage, d.doc_url, d.date_ajout, u.username AS auteur
     FROM documents d
     LEFT JOIN utilisateurs u ON u.id = d.id_auteur
     WHERE d.id_consultation = :id AND d.est_public = 1
     ORDER BY d.date_ajout DESC, d.id_document DESC"
);
$liste->execute([':id' => $idConsultation]);
$documents = $liste->fetchAll(PDO::FETCH_ASSOC);

$token = generer_token_csrf();

require __DIR__ . '/header_dashboard.php';
?>

<style>
    .dc-table { width: 100%; border-collapse: collapse; font-size: .84rem; }
    .dc-table th { text-align: left; padding: 10px 12px; background: #F5F7FA; color: #667085; font-size: .72rem; text-transform: uppercase; border-bottom: 1px solid #E4E7EC; }
    .dc-table td { padding: 12px; border-bottom: 1px solid #E4E7EC; vertical-align: middle; }
    .dc-ext { display: inline-block; padding: 2px 8px; border-radius: 4px; background: #E8EDFB; color: #1B3FAE; font-size: .7rem; font-weight: 700; text-transform: uppercase; }
    .dc-lien { color: #1B3FAE; font-weight: 600; font-size: .8rem; margin-right: 10px; }
    .dc-btn-suppr { padding: 5px 12px; border: 1px solid #c0392b; border-radius: 6px; background: #fff; color: #c0392b; font-weight: 700; font-size: .76rem; cursor: pointer; }
    .dc-btn-suppr:hover { background: #c0392b; color: #fff; }
    .dc-aide { font-size: .78rem; color: #667085; margin-top: 4px; }
</style>

<div class="mrri-dashboard <?= echapper($classeDashboard) ?>">

    <?php $pageActive = 'consultations'; require __DIR__ . '/' . $sidebar; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Documents de consultation</strong>
            </div>
            <div class="mrri-user">
                <div class="mrri-user-avatar"><?= echapper($avatar) ?></div>
                <div class="mrri-user-info">
                    <div class="mrri-user-name"><?= echapper($nomUtilisateur) ?></div>
                    <div class="mrri-user-role"><?= echapper($roleUtilisateur) ?></div>
                </div>
            </div>
        </header>

        <section class="mrri-content">

            <?php afficher_flash(); ?>

            <div class="mrri-page-header">
                <div>
                    <div class="mrri-breadcrumb">
                        <a href="<?= echapper($pageRetour) ?>">Consultations</a> / <span class="active">Documents</span>
                    </div>
                    <h1 class="mrri-page-title"><?= echapper($consultation['titre']) ?></h1>
                    <p class="mrri-page-description">
                        Thème : <strong><?= libelleTheme($consultation['theme']) ?></strong>
                        — <?= consultationEstOuverte($consultation) ? 'Ouverte' : 'Fermée' ?>
                    </p>
                </div>
                <a href="../public/consultation_detail.php?id=<?= $idConsultation ?>" class="mrri-btn mrri-btn-outline">Voir la page publique</a>
            </div>

            <div class="row g-4">
                <div class="col-12">
                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Documents publiés (<?= count($documents) ?>)</h2>
                            <button type="button" class="mrri-btn mrri-btn-primary" data-mrri-modal="modal-ajouter-document">
                                <i class="bi bi-upload" aria-hidden="true"></i> Ajouter un document
                            </button>
                        </div>
                        <div class="mrri-panel-body" style="overflow-x:auto;">
                            <?php if (empty($documents)): ?>
                                <p class="mrri-page-description">Aucun document n'est encore joint à cette consultation.</p>
                            <?php else: ?>
                                <div class="mrri-vues-liste" data-vues="documents-consultation" data-vue="tableau">
                                <table class="dc-table">
                                    <thead>
                                        <tr><th>Document</th><th>Type</th><th>Ajouté le</th><th>Par</th><th>Actions</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($documents as $d): ?>
                                            <tr>
                                                <td><strong><?= echapper($d['nom_affichage']) ?></strong></td>
                                                <td><span class="dc-ext"><?= echapper(document_extension($d)) ?></span></td>
                                                <td><?= !empty($d['date_ajout']) ? formaterDateFr($d['date_ajout']) : '—' ?></td>
                                                <td><?= echapper($d['auteur'] ?? '—') ?></td>
                                                <td style="white-space:nowrap;">
                                                    <a class="dc-lien" href="../public/document.php?id=<?= (int) $d['id_document'] ?>">Voir</a>
                                                    <form action="" method="post" style="display:inline;"
                                                          data-confirmer-titre="Supprimer le document ?" data-confirmer="Les citoyens ne pourront plus le télécharger." data-confirmer-bouton="Supprimer" data-confirmer-type="danger">
                                                        <input type="hidden" name="csrf_token" value="<?= echapper($token) ?>">
                                                        <input type="hidden" name="action" value="supprimer">
                                                        <input type="hidden" name="id_document" value="<?= (int) $d['id_document'] ?>">
                                                        <button type="submit" class="dc-btn-suppr">Supprimer</button>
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
                </div>
            </div>

        </section>
    </main>
</div>

<dialog class="mrri-modal" id="modal-ajouter-document" aria-labelledby="modal-ajouter-document-titre"<?= (!empty($erreur)) ? ' data-ouvrir' : '' ?>>
    <div class="mrri-modal-header">
        <div>
            <h2 class="mrri-modal-title" id="modal-ajouter-document-titre">Ajouter un document</h2>
            <p class="mrri-modal-subtitle">Joignez un document public à cette consultation.</p>
        </div>
        <button type="button" class="mrri-modal-close" data-mrri-modal-close aria-label="Fermer">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>
    <div class="mrri-modal-body">
        <?php if (!empty($erreur)): ?>
            <div class="mrri-alert mrri-alert-danger"><?= echapper($erreur) ?></div>
        <?php endif; ?>

        <form id="form-ajouter-document" action="" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= echapper($token) ?>">
            <input type="hidden" name="action" value="televerser">

            <div class="mb-3">
                <label for="nom_affichage" class="form-label">Titre du document</label>
                <input type="text" id="nom_affichage" name="nom_affichage" class="form-control"
                       placeholder="Ex. : Projet de loi, note de présentation…"
                       maxlength="225" required value="<?= echapper($titreSaisi) ?>">
            </div>

            <div class="mb-3">
                <label for="document" class="form-label">Fichier</label>
                <input type="file" id="document" name="document" class="form-control"
                       accept=".pdf,.doc,.docx,.txt" required>
                <div class="dc-aide">PDF, Word ou texte. Le document sera <strong>public</strong> :
                    tous les citoyens pourront le consulter et le télécharger.</div>
            </div>

        </form>
    </div>
    <div class="mrri-modal-footer">
        <button type="button" class="mrri-btn mrri-btn-outline" data-mrri-modal-close>Annuler</button>
        <button type="submit" class="mrri-btn mrri-btn-primary" form="form-ajouter-document">Téléverser</button>
    </div>
</dialog>

<?php require __DIR__ . '/footer_dashboard.php'; ?>
