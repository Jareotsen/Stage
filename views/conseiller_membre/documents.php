<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
require_once '../../includes/csrf.php';
require_once '../../includes/dates.php';
require_once '../../includes/consultation_helpers.php';
require_once '../../includes/documents_televersement.php';
is_authenticated();

if ($_SESSION['role'] !== 'conseiller_membre') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

$idUtilisateur = (int) $_SESSION['user_id'];
$erreur = null;
$saisie = ['nom_affichage' => '', 'id_consultation' => ''];

// Consultations proposées pour rattacher un document (facultatif)
$toutesConsultations = $db->query(
    "SELECT id_consultation, titre FROM consultations ORDER BY date_ouverture DESC"
)->fetchAll(PDO::FETCH_KEY_PAIR);

/* =========================================================
   TRAITEMENT : partager ou supprimer un document de l'espace conseil
   ========================================================= */
if (televersement_trop_volumineux()) {
    $erreur = "Le fichier dépasse la taille autorisée.";

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifier_token_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Requête invalide. Veuillez réessayer.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'televerser') {
        $saisie = [
            'nom_affichage' => trim((string) ($_POST['nom_affichage'] ?? '')),
            'id_consultation' => (string) ($_POST['id_consultation'] ?? ''),
        ];
        $idConsultation = (int) $saisie['id_consultation'];

        if ($saisie['id_consultation'] !== '' && !isset($toutesConsultations[$idConsultation])) {
            $erreur = "La consultation choisie est introuvable.";
        } else {
            // Confidentiel, sans structure : visible des conseillers membres et des agents du ministère
            $erreur = televerser_document(
                $db, $_FILES['document'] ?? null, $saisie['nom_affichage'],
                false, null, $idConsultation ?: null, $idUtilisateur
            );
        }

        if ($erreur === null) {
            definir_flash("Document partagé avec les conseillers membres.");
            header('Location: documents.php');
            exit();
        }

    } elseif ($action === 'supprimer') {
        $document = document_charger($db, $_POST['id_document'] ?? null);

        // Un conseiller ne supprime que les documents qu'il a lui-même partagés
        if ($document && (int) $document['id_auteur'] === $idUtilisateur && (int) $document['est_public'] === 0) {
            supprimer_document($db, $document);
            definir_flash("Document supprimé.");
        } else {
            definir_flash("Vous ne pouvez supprimer que les documents que vous avez partagés.", 'erreur');
        }
        header('Location: documents.php');
        exit();
    }
}

/* =========================================================
   LISTE : tous les documents, publics et confidentiels
   ========================================================= */
$recherche = trim((string) ($_GET['q'] ?? ''));
$visibilite = in_array($_GET['visibilite'] ?? '', ['public', 'confidentiel'], true) ? $_GET['visibilite'] : '';
$origine = in_array($_GET['origine'] ?? '', ['conseil', 'structure', 'consultation'], true) ? $_GET['origine'] : '';

$conditions = [];
$parametres = [];
if ($recherche !== '') {
    $conditions[] = "(d.nom_affichage LIKE :q OR s.nom_struc LIKE :q OR s.sigle LIKE :q OR co.titre LIKE :q)";
    $parametres[':q'] = "%$recherche%";
}
if ($visibilite !== '') {
    $conditions[] = "d.est_public = " . ($visibilite === 'public' ? 1 : 0);
}
if ($origine === 'conseil') {
    $conditions[] = "u.role = 'conseiller_membre'";
} elseif ($origine === 'structure') {
    $conditions[] = "d.id_structure IS NOT NULL AND d.id_consultation IS NULL";
} elseif ($origine === 'consultation') {
    $conditions[] = "d.id_consultation IS NOT NULL";
}

$liste = $db->prepare(
    "SELECT d.id_document, d.nom_affichage, d.doc_url, d.est_public, d.date_ajout, d.id_auteur,
            d.id_consultation, co.titre AS titre_consultation,
            s.nom_struc, s.sigle, u.username AS auteur, u.role AS role_auteur
     FROM documents d
     LEFT JOIN structure s ON s.id_struc = d.id_structure
     LEFT JOIN consultations co ON co.id_consultation = d.id_consultation
     LEFT JOIN utilisateurs u ON u.id = d.id_auteur"
    . ($conditions ? ' WHERE ' . implode(' AND ', $conditions) : '') .
    " ORDER BY d.date_ajout DESC, d.id_document DESC"
);
$liste->execute($parametres);
$documents = $liste->fetchAll(PDO::FETCH_ASSOC);

$token = generer_token_csrf();

require '../../includes/header_dashboard.php';
?>

<style>
    .cm-filtres { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; margin-bottom: 18px; }
    .cm-filtres > div { flex: 1 1 160px; }
    .cm-filtres > div.large { flex: 2 1 240px; }
    .cm-table { width: 100%; border-collapse: collapse; font-size: .84rem; }
    .cm-table th { text-align: left; padding: 10px 12px; background: #F5F7FA; color: #667085; font-size: .72rem; text-transform: uppercase; border-bottom: 1px solid #E4E7EC; white-space: nowrap; }
    .cm-table td { padding: 12px; border-bottom: 1px solid #E4E7EC; vertical-align: middle; }
    .cm-badge { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: .7rem; font-weight: 700; white-space: nowrap; }
    .cm-badge.public { background: #E5F5EC; color: #0B6B3A; }
    .cm-badge.confidentiel { background: #FDECEC; color: #B42318; }
    .cm-lien { color: #1B3FAE; font-weight: 600; font-size: .8rem; margin-right: 10px; white-space: nowrap; }
    .cm-btn-suppr { padding: 5px 12px; border: 1px solid #c0392b; border-radius: 6px; background: #fff; color: #c0392b; font-weight: 700; font-size: .76rem; cursor: pointer; }
    .cm-btn-suppr:hover { background: #c0392b; color: #fff; }
    .cm-aide { font-size: .76rem; color: #667085; margin-top: 4px; }
</style>

<div class="mrri-dashboard dashboard-conseiller">

    <?php $pageActive = 'documents'; require '../../includes/sidebar_conseiller.php'; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Documents</strong>
            </div>
            <div class="mrri-user">
                <div class="mrri-user-avatar">CM</div>
                <div class="mrri-user-info">
                    <div class="mrri-user-name"><?= echapper($_SESSION['username'] ?? 'Conseiller') ?></div>
                    <div class="mrri-user-role">Conseiller membre</div>
                </div>
            </div>
        </header>

        <section class="mrri-content">

            <?php afficher_flash(); ?>

            <div class="mrri-page-header">
                <div>
                    <div class="mrri-breadcrumb">Espace conseil / <span class="active">Documents</span></div>
                    <h1 class="mrri-page-title">Documents publics et confidentiels</h1>
                    <p class="mrri-page-description">Documents des structures, des consultations et ceux partagés entre conseillers membres.</p>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-12">
                    <div class="mrri-panel" data-zone="resultats">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Bibliothèque (<?= count($documents) ?>)</h2>
                            <button type="button" class="mrri-btn mrri-btn-primary" data-mrri-modal="modal-partager-document">
                                <i class="bi bi-upload" aria-hidden="true"></i> Partager un document
                            </button>
                        </div>
                        <div class="mrri-panel-body" style="overflow-x:auto;">

                            <form action="" method="get" class="cm-filtres" role="search">
                                <div class="large">
                                    <label for="q" class="form-label">Rechercher</label>
                                    <input type="text" id="q" name="q" class="form-control" placeholder="Titre, structure, consultation…" value="<?= echapper($recherche) ?>">
                                </div>
                                <div>
                                    <label for="visibilite" class="form-label">Visibilité</label>
                                    <select id="visibilite" name="visibilite" class="form-select">
                                        <option value="">Toutes</option>
                                        <option value="confidentiel" <?= $visibilite === 'confidentiel' ? 'selected' : '' ?>>Confidentiels</option>
                                        <option value="public" <?= $visibilite === 'public' ? 'selected' : '' ?>>Publics</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="origine" class="form-label">Origine</label>
                                    <select id="origine" name="origine" class="form-select">
                                        <option value="">Toutes</option>
                                        <option value="conseil" <?= $origine === 'conseil' ? 'selected' : '' ?>>Espace conseil</option>
                                        <option value="consultation" <?= $origine === 'consultation' ? 'selected' : '' ?>>Consultations</option>
                                        <option value="structure" <?= $origine === 'structure' ? 'selected' : '' ?>>Structures</option>
                                    </select>
                                </div>
                                <div style="flex:0 0 auto;">
                                    <button type="submit" class="mrri-btn mrri-btn-primary">Filtrer</button>
                                </div>
                            </form>

                            <?php if (empty($documents)): ?>
                                <p class="mrri-page-description">Aucun document ne correspond à ces critères.</p>
                            <?php else: ?>
                                <div class="mrri-vues-liste" data-vues="documents-conseiller" data-vue="tableau">
                                <table class="cm-table">
                                    <thead>
                                        <tr><th>Document</th><th>Visibilité</th><th>Rattachement</th><th>Ajouté</th><th>Actions</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($documents as $d): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= echapper($d['nom_affichage']) ?></strong><br>
                                                    <small class="text-secondary"><?= strtoupper(echapper(document_extension($d))) ?></small>
                                                </td>
                                                <td><span class="cm-badge <?= $d['est_public'] ? 'public' : 'confidentiel' ?>"><?= $d['est_public'] ? 'Public' : 'Confidentiel' ?></span></td>
                                                <td>
                                                    <?php if (!empty($d['id_consultation'])): ?>
                                                        <a class="cm-lien" href="consultation.php?id=<?= (int) $d['id_consultation'] ?>"><?= echapper(mb_strimwidth((string) $d['titre_consultation'], 0, 50, '…')) ?></a>
                                                    <?php elseif (!empty($d['nom_struc'])): ?>
                                                        <?= echapper($d['sigle'] ?: $d['nom_struc']) ?>
                                                    <?php else: ?>
                                                        Espace conseil
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?= !empty($d['date_ajout']) ? formaterDateFr($d['date_ajout']) : '—' ?>
                                                    <?php if (!empty($d['auteur'])): ?><br><small class="text-secondary">par <?= echapper($d['auteur']) ?></small><?php endif; ?>
                                                </td>
                                                <td style="white-space:nowrap;">
                                                    <a class="cm-lien" href="../public/document.php?id=<?= (int) $d['id_document'] ?>">Voir</a>
                                                    <a class="cm-lien" href="../telecharger.php?id_document=<?= (int) $d['id_document'] ?>">Télécharger</a>
                                                    <?php if ((int) $d['id_auteur'] === $idUtilisateur && !$d['est_public']): ?>
                                                        <form action="" method="post" style="display:inline;" onsubmit="return confirm('Supprimer ce document ?');">
                                                            <input type="hidden" name="csrf_token" value="<?= echapper($token) ?>">
                                                            <input type="hidden" name="action" value="supprimer">
                                                            <input type="hidden" name="id_document" value="<?= (int) $d['id_document'] ?>">
                                                            <button type="submit" class="cm-btn-suppr">Supprimer</button>
                                                        </form>
                                                    <?php endif; ?>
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

<dialog class="mrri-modal" id="modal-partager-document" aria-labelledby="modal-partager-document-titre"<?= (!empty($erreur)) ? ' data-ouvrir' : '' ?>>
    <div class="mrri-modal-header">
        <div>
            <h2 class="mrri-modal-title" id="modal-partager-document-titre">Partager un document</h2>
            <p class="mrri-modal-subtitle">Document confidentiel, réservé aux conseillers membres et aux agents du ministère.</p>
        </div>
        <button type="button" class="mrri-modal-close" data-mrri-modal-close aria-label="Fermer">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>
    <div class="mrri-modal-body">
        <?php if (!empty($erreur)): ?>
            <div class="mrri-alert mrri-alert-danger"><?= echapper($erreur) ?></div>
        <?php endif; ?>

        <form id="form-partager-document" action="" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= echapper($token) ?>">
            <input type="hidden" name="action" value="televerser">

            <div class="mb-3">
                <label for="nom_affichage" class="form-label">Titre du document</label>
                <input type="text" id="nom_affichage" name="nom_affichage" class="form-control" maxlength="225" required
                       placeholder="Ex. : Ordre du jour de la séance" value="<?= echapper($saisie['nom_affichage']) ?>">
            </div>

            <div class="mb-3">
                <label for="id_consultation" class="form-label">Consultation concernée (facultatif)</label>
                <select id="id_consultation" name="id_consultation" class="form-select">
                    <option value="">— Aucune —</option>
                    <?php foreach ($toutesConsultations as $idC => $titreC): ?>
                        <option value="<?= (int) $idC ?>" <?= $saisie['id_consultation'] === (string) $idC ? 'selected' : '' ?>>
                            <?= echapper(mb_strimwidth($titreC, 0, 70, '…')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label for="document" class="form-label">Fichier</label>
                <input type="file" id="document" name="document" class="form-control" accept=".pdf,.doc,.docx,.txt" required>
                <div class="cm-aide">PDF, Word ou texte. Document <strong>confidentiel</strong> : visible uniquement
                    par les conseillers membres et les agents du ministère.</div>
            </div>

        </form>
    </div>
    <div class="mrri-modal-footer">
        <button type="button" class="mrri-btn mrri-btn-outline" data-mrri-modal-close>Annuler</button>
        <button type="submit" class="mrri-btn mrri-btn-primary" form="form-partager-document">Partager</button>
    </div>
</dialog>

<?php require '../../includes/footer_dashboard.php'; ?>
