<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
require_once '../../includes/csrf.php';
require_once '../../includes/dates.php';
require_once '../../includes/consultation_helpers.php';
require_once '../../includes/consult_utils.php';
require_once '../../includes/documents_televersement.php';
is_authenticated();

if ($_SESSION['role'] !== 'conseiller_membre') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

$requete = $db->prepare(
    "SELECT co.id_consultation, co.titre, co.contenu, co.theme, co.statut, co.date_ouverture, co.date_fermeture,
            co.id_structure, s.nom_struc, s.sigle
     FROM consultations co
     LEFT JOIN structure s ON s.id_struc = co.id_structure
     WHERE co.id_consultation = :id"
);
$requete->execute([':id' => (int) ($_GET['id'] ?? 0)]);
$consultation = $requete->fetch(PDO::FETCH_ASSOC);

if (!$consultation) {
    definir_flash("Consultation introuvable.", 'erreur');
    header('Location: dashboard.php');
    exit();
}

$idConsultation = (int) $consultation['id_consultation'];
$urlPage = 'consultation.php?id=' . $idConsultation;
$erreur = null;
$titreSaisi = '';

/* =========================================================
   TÉLÉVERSEMENT D'UNE NOTE CONFIDENTIELLE LIÉE À LA CONSULTATION
   (visible des seuls conseillers membres et agents du ministère)
   ========================================================= */
if (televersement_trop_volumineux()) {
    $erreur = "Le fichier dépasse la taille autorisée.";

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifier_token_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Requête invalide. Veuillez réessayer.');
    }

    $titreSaisi = trim((string) ($_POST['nom_affichage'] ?? ''));
    $erreur = televerser_document(
        $db, $_FILES['document'] ?? null, $titreSaisi,
        false, null, $idConsultation, (int) $_SESSION['user_id']
    );

    if ($erreur === null) {
        definir_flash("Document partagé avec les conseillers membres.");
        header("Location: $urlPage#documents");
        exit();
    }
}

/* =========================================================
   CONTRIBUTIONS (tous statuts) + votes
   ========================================================= */
$filtreStatut = in_array($_GET['statut'] ?? '', ['en_attente', 'validee', 'rejetee'], true) ? $_GET['statut'] : '';

$compteurs = $db->prepare("SELECT statut, COUNT(*) FROM contributions WHERE id_consultation = :id GROUP BY statut");
$compteurs->execute([':id' => $idConsultation]);
$nbParStatut = array_map('intval', $compteurs->fetchAll(PDO::FETCH_KEY_PAIR)) + ['en_attente' => 0, 'validee' => 0, 'rejetee' => 0];

$sqlContrib =
    "SELECT c.id_contribution, c.email_contributeur, c.contenu, c.statut, c.date_contribution,
            SUM(v.valeur_vote = 'pour') AS nb_pour, SUM(v.valeur_vote = 'contre') AS nb_contre
     FROM contributions c
     LEFT JOIN votes v ON v.id_contribution = c.id_contribution
     WHERE c.id_consultation = :id"
    . ($filtreStatut !== '' ? " AND c.statut = :statut" : "") .
    " GROUP BY c.id_contribution
     ORDER BY c.date_contribution DESC";
$contribStmt = $db->prepare($sqlContrib);
$contribStmt->execute([':id' => $idConsultation] + ($filtreStatut !== '' ? [':statut' => $filtreStatut] : []));
$contributions = $contribStmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   DOCUMENTS LIÉS : publics (citoyens) et confidentiels (conseil)
   ========================================================= */
$docsStmt = $db->prepare(
    "SELECT d.id_document, d.nom_affichage, d.doc_url, d.est_public, d.date_ajout, u.username AS auteur
     FROM documents d
     LEFT JOIN utilisateurs u ON u.id = d.id_auteur
     WHERE d.id_consultation = :id
     ORDER BY d.est_public ASC, d.date_ajout DESC"
);
$docsStmt->execute([':id' => $idConsultation]);
$documents = $docsStmt->fetchAll(PDO::FETCH_ASSOC);

$ouverte = consultationEstOuverte($consultation);
$token = generer_token_csrf();
$libellesStatuts = ['en_attente' => 'En attente', 'validee' => 'Validée', 'rejetee' => 'Rejetée'];

require '../../includes/header_dashboard.php';
?>

<style>
    .cm-badge { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: .7rem; font-weight: 700; white-space: nowrap; }
    .cm-badge.ouverte, .cm-badge.validee, .cm-badge.public { background: #E5F5EC; color: #0B6B3A; }
    .cm-badge.fermee, .cm-badge.rejetee { background: #EEF1F2; color: #667085; }
    .cm-badge.en_attente, .cm-badge.theme { background: #FFF4DB; color: #8A5A00; }
    .cm-badge.confidentiel { background: #FDECEC; color: #B42318; }
    .cm-texte { white-space: pre-line; font-size: .9rem; line-height: 1.65; color: #344054; max-height: 340px; overflow-y: auto; }
    .cm-onglets { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 14px; }
    .cm-onglets a { padding: 5px 12px; border: 1px solid #E4E7EC; border-radius: 999px; font-size: .78rem; font-weight: 600; color: #344054; }
    .cm-onglets a.actif { border-color: #1B3FAE; background: #1B3FAE; color: #fff; }
    .cm-contrib { padding: 14px 0; border-bottom: 1px solid #E4E7EC; }
    .cm-contrib:last-child { border-bottom: 0; }
    .cm-contrib-tete { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 6px; font-size: .78rem; color: #667085; }
    .cm-contrib p { margin: 0; white-space: pre-line; font-size: .88rem; color: #1D2939; overflow-wrap: anywhere; }
    .cm-votes { margin-top: 6px; font-size: .76rem; font-weight: 700; }
    .cm-votes .pour { color: #0B6B3A; margin-right: 10px; }
    .cm-votes .contre { color: #B42318; }
    .cm-docs { list-style: none; margin: 0; padding: 0; }
    .cm-docs li { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; padding: 10px 0; border-bottom: 1px solid #E4E7EC; font-size: .84rem; }
    .cm-docs li:last-child { border-bottom: 0; }
    .cm-docs a { flex: 1 1 160px; min-width: 0; color: #1B3FAE; font-weight: 600; overflow-wrap: anywhere; }
    .cm-docs small { color: #667085; flex-basis: 100%; }
    .cm-aide { font-size: .76rem; color: #667085; margin-top: 4px; }
</style>

<div class="mrri-dashboard dashboard-conseiller">

    <?php $pageActive = 'consultations'; require '../../includes/sidebar_conseiller.php'; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Dossier de consultation</strong>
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
                    <div class="mrri-breadcrumb"><a href="dashboard.php">Consultations</a> / <span class="active">Dossier</span></div>
                    <h1 class="mrri-page-title"><?= echapper($consultation['titre']) ?></h1>
                    <p class="mrri-page-description">
                        <span class="cm-badge theme"><?= libelleTheme($consultation['theme']) ?></span>
                        <span class="cm-badge <?= $ouverte ? 'ouverte' : 'fermee' ?>"><?= $ouverte ? 'Ouverte' : 'Fermée' ?></span>
                        <?= empty($consultation['id_structure']) ? 'Consultation générale' : echapper($consultation['nom_struc']) ?>
                        — ouverte le <?= formaterDateFr($consultation['date_ouverture']) ?>
                        <?= !empty($consultation['date_fermeture']) ? ', clôture le ' . formaterDateFr($consultation['date_fermeture']) : '' ?>
                    </p>
                </div>
                <a href="../public/consultation_detail.php?id=<?= $idConsultation ?>" class="mrri-btn mrri-btn-outline">Voir la page publique</a>
            </div>

            <div class="row g-4">
                <div class="col-lg-7">
                    <div class="mrri-panel mb-4">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Présentation</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <div class="cm-texte"><?= echapper($consultation['contenu']) ?></div>
                        </div>
                    </div>

                    <div class="mrri-panel" id="contributions">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Avis des citoyens (<?= array_sum($nbParStatut) ?>)</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <nav class="cm-onglets" aria-label="Filtrer par statut">
                                <a href="<?= echapper($urlPage) ?>#contributions" class="<?= $filtreStatut === '' ? 'actif' : '' ?>">Toutes (<?= array_sum($nbParStatut) ?>)</a>
                                <?php foreach ($libellesStatuts as $cle => $libelle): ?>
                                    <a href="<?= echapper($urlPage . '&statut=' . $cle) ?>#contributions" class="<?= $filtreStatut === $cle ? 'actif' : '' ?>"><?= $libelle ?> (<?= $nbParStatut[$cle] ?>)</a>
                                <?php endforeach; ?>
                            </nav>

                            <?php if (empty($contributions)): ?>
                                <p class="mrri-page-description">Aucune contribution<?= $filtreStatut !== '' ? ' avec ce statut' : '' ?>.</p>
                            <?php endif; ?>

                            <?php foreach ($contributions as $contrib): ?>
                                <article class="cm-contrib">
                                    <div class="cm-contrib-tete">
                                        <span class="cm-badge <?= echapper($contrib['statut']) ?>"><?= $libellesStatuts[$contrib['statut']] ?? echapper($contrib['statut']) ?></span>
                                        <span><?= echapper(masquerEmail((string) $contrib['email_contributeur'])) ?></span>
                                        <span>· <?= formaterDateFr($contrib['date_contribution']) ?></span>
                                    </div>
                                    <p><?= echapper($contrib['contenu']) ?></p>
                                    <?php if ($contrib['statut'] === 'validee'): ?>
                                        <div class="cm-votes">
                                            <span class="pour"><i class="bi bi-hand-thumbs-up" aria-hidden="true"></i> <?= (int) $contrib['nb_pour'] ?> pour</span>
                                            <span class="contre"><i class="bi bi-hand-thumbs-down" aria-hidden="true"></i> <?= (int) $contrib['nb_contre'] ?> contre</span>
                                        </div>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="mrri-panel mb-4" id="documents">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Documents de la consultation (<?= count($documents) ?>)</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <?php if (empty($documents)): ?>
                                <p class="mrri-page-description">Aucun document lié à cette consultation.</p>
                            <?php else: ?>
                                <ul class="cm-docs">
                                    <?php foreach ($documents as $d): ?>
                                        <li>
                                            <span class="cm-badge <?= $d['est_public'] ? 'public' : 'confidentiel' ?>"><?= $d['est_public'] ? 'Public' : 'Confidentiel' ?></span>
                                            <a href="../public/document.php?id=<?= (int) $d['id_document'] ?>"><?= echapper($d['nom_affichage']) ?></a>
                                            <a href="../telecharger.php?id_document=<?= (int) $d['id_document'] ?>" style="flex:0 0 auto;">Télécharger</a>
                                            <small>
                                                <?= strtoupper(echapper(document_extension($d))) ?>
                                                <?= !empty($d['date_ajout']) ? ' · ' . formaterDateFr($d['date_ajout']) : '' ?>
                                                <?= !empty($d['auteur']) ? ' · par ' . echapper($d['auteur']) : '' ?>
                                            </small>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Partager une note confidentielle</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <?php if (!empty($erreur)): ?>
                                <div class="mrri-alert mrri-alert-danger"><?= echapper($erreur) ?></div>
                            <?php endif; ?>
                            <form action="" method="post" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?= echapper($token) ?>">
                                <div class="mb-3">
                                    <label for="nom_affichage" class="form-label">Titre</label>
                                    <input type="text" id="nom_affichage" name="nom_affichage" class="form-control" maxlength="225" required
                                           placeholder="Ex. : Synthèse pour la séance plénière" value="<?= echapper($titreSaisi) ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="document" class="form-label">Fichier</label>
                                    <input type="file" id="document" name="document" class="form-control" accept=".pdf,.doc,.docx,.txt" required>
                                    <div class="cm-aide">Visible uniquement par les conseillers membres et les agents du ministère.</div>
                                </div>
                                <button type="submit" class="mrri-btn mrri-btn-primary">Partager</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

        </section>
    </main>
</div>

<?php require '../../includes/footer_dashboard.php'; ?>
