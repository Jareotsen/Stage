<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
require_once '../../includes/dates.php';
require_once '../../includes/consultation_helpers.php';
is_authenticated();

if ($_SESSION['role'] !== 'conseiller_membre') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

/* =========================================================
   CHIFFRES CLÉS
   ========================================================= */
$conditionOuverte = "co.statut = 'ouverte' AND (co.date_fermeture IS NULL OR co.date_fermeture >= NOW())";

$nbOuvertes = (int) $db->query("SELECT COUNT(*) FROM consultations co WHERE $conditionOuverte")->fetchColumn();
$nbContributions = (int) $db->query("SELECT COUNT(*) FROM contributions")->fetchColumn();
$nbConfidentiels = (int) $db->query("SELECT COUNT(*) FROM documents WHERE est_public = 0")->fetchColumn();

/* =========================================================
   FILTRES : recherche, thème, statut
   ========================================================= */
$recherche = trim((string) ($_GET['q'] ?? ''));
$theme = isset(THEMES_CONSULTATION[$_GET['theme'] ?? '']) ? $_GET['theme'] : '';
$statut = in_array($_GET['statut'] ?? '', ['ouverte', 'fermee'], true) ? $_GET['statut'] : '';

$conditions = [];
$parametres = [];
if ($recherche !== '') {
    $conditions[] = "(co.titre LIKE :q OR co.contenu LIKE :q OR s.nom_struc LIKE :q OR s.sigle LIKE :q)";
    $parametres[':q'] = "%$recherche%";
}
if ($theme !== '') {
    $conditions[] = "co.theme = :theme";
    $parametres[':theme'] = $theme;
}
if ($statut === 'ouverte') {
    $conditions[] = "($conditionOuverte)";
} elseif ($statut === 'fermee') {
    $conditions[] = "NOT ($conditionOuverte)";
}
$whereSQL = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

$liste = $db->prepare(
    "SELECT co.id_consultation, co.titre, co.theme, co.statut, co.date_ouverture, co.date_fermeture,
            co.id_structure, s.nom_struc, s.sigle,
            (SELECT COUNT(*) FROM contributions c WHERE c.id_consultation = co.id_consultation) AS nb_contributions,
            (SELECT COUNT(*) FROM contributions c WHERE c.id_consultation = co.id_consultation AND c.statut = 'en_attente') AS nb_en_attente,
            (SELECT COUNT(*) FROM documents d WHERE d.id_consultation = co.id_consultation) AS nb_documents
     FROM consultations co
     LEFT JOIN structure s ON s.id_struc = co.id_structure"
     . $whereSQL .
    " ORDER BY co.date_ouverture DESC"
);
$liste->execute($parametres);
$consultations = $liste->fetchAll(PDO::FETCH_ASSOC);

require '../../includes/header_dashboard.php';
?>

<style>
    .cm-filtres { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; margin-bottom: 18px; }
    .cm-filtres > div { flex: 1 1 180px; }
    .cm-filtres > div.large { flex: 2 1 260px; }
    .cm-table { width: 100%; border-collapse: collapse; font-size: .84rem; }
    .cm-table th { text-align: left; padding: 10px 12px; background: #F5F7FA; color: #667085; font-size: .72rem; text-transform: uppercase; border-bottom: 1px solid #E4E7EC; white-space: nowrap; }
    .cm-table td { padding: 12px; border-bottom: 1px solid #E4E7EC; vertical-align: middle; }
    .cm-badge { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: .7rem; font-weight: 700; white-space: nowrap; }
    .cm-badge.ouverte { background: #E5F5EC; color: #0B6B3A; }
    .cm-badge.fermee { background: #EEF1F2; color: #667085; }
    .cm-badge.theme { background: #FFF4DB; color: #8A5A00; }
    .cm-attente { color: #8A5A00; font-size: .74rem; font-weight: 700; }
    .cm-lien { color: #1B3FAE; font-weight: 700; font-size: .8rem; white-space: nowrap; }
</style>

<div class="mrri-dashboard dashboard-conseiller">

    <?php $pageActive = 'consultations'; require '../../includes/sidebar_conseiller.php'; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Consultations</strong>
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
                    <div class="mrri-breadcrumb">Espace conseil / <span class="active">Consultations</span></div>
                    <h1 class="mrri-page-title">Préparation des séances plénières</h1>
                    <p class="mrri-page-description">Suivez les consultations, lisez les avis des citoyens et les documents publics ou confidentiels.</p>
                </div>
                <a href="documents.php" class="mrri-btn mrri-btn-primary">+ Partager un document</a>
            </div>

            <div class="mrri-stat-grid">
                <div class="mrri-stat-card stat-vert">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 9a2 2 0 0 1-2 2H6l-4 4V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2z" fill="currentColor" fill-opacity=".16"/><path d="M18 9h2a2 2 0 0 1 2 2v11l-4-4h-6a2 2 0 0 1-2-2v-1"/></svg>
                    </div>
                    <div class="mrri-stat-label">Consultations ouvertes</div>
                    <div class="mrri-stat-value"><?= $nbOuvertes ?></div>
                </div>
                <div class="mrri-stat-card stat-bleu">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" fill="currentColor" fill-opacity=".16"/><path d="M8 9h8"/><path d="M8 13h5"/></svg>
                    </div>
                    <div class="mrri-stat-label">Contributions reçues</div>
                    <div class="mrri-stat-value"><?= $nbContributions ?></div>
                </div>
                <div class="mrri-stat-card stat-or">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2" fill="currentColor" fill-opacity=".16"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                    </div>
                    <div class="mrri-stat-label">Documents confidentiels</div>
                    <div class="mrri-stat-value"><?= $nbConfidentiels ?></div>
                </div>
            </div>

            <div class="mrri-panel">
                <div class="mrri-panel-header">
                    <h2 class="mrri-panel-title">Consultations (<?= count($consultations) ?>)</h2>
                </div>
                <div class="mrri-panel-body" style="overflow-x:auto;">

                    <form action="" method="get" class="cm-filtres" role="search">
                        <div class="large">
                            <label for="q" class="form-label">Rechercher</label>
                            <input type="text" id="q" name="q" class="form-control" placeholder="Titre, sujet, structure…" value="<?= echapper($recherche) ?>">
                        </div>
                        <div>
                            <label for="theme" class="form-label">Thème</label>
                            <select id="theme" name="theme" class="form-select">
                                <option value="">Tous les thèmes</option>
                                <?php foreach (THEMES_CONSULTATION as $cle => $libelle): ?>
                                    <option value="<?= $cle ?>" <?= $theme === $cle ? 'selected' : '' ?>><?= $libelle ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="statut" class="form-label">Statut</label>
                            <select id="statut" name="statut" class="form-select">
                                <option value="">Toutes</option>
                                <option value="ouverte" <?= $statut === 'ouverte' ? 'selected' : '' ?>>Ouvertes</option>
                                <option value="fermee" <?= $statut === 'fermee' ? 'selected' : '' ?>>Fermées</option>
                            </select>
                        </div>
                        <div style="flex:0 0 auto;">
                            <button type="submit" class="mrri-btn mrri-btn-primary">Filtrer</button>
                            <?php if ($recherche !== '' || $theme !== '' || $statut !== ''): ?>
                                <a href="dashboard.php" class="mrri-btn mrri-btn-outline">Réinitialiser</a>
                            <?php endif; ?>
                        </div>
                    </form>

                    <?php if (empty($consultations)): ?>
                        <p class="mrri-page-description">Aucune consultation ne correspond à ces critères.</p>
                    <?php else: ?>
                        <table class="cm-table">
                            <thead>
                                <tr>
                                    <th>Consultation</th>
                                    <th>Thème</th>
                                    <th>Statut</th>
                                    <th>Clôture</th>
                                    <th>Avis</th>
                                    <th>Documents</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($consultations as $c): ?>
                                    <?php $ouverte = consultationEstOuverte($c); ?>
                                    <tr>
                                        <td>
                                            <strong><?= echapper($c['titre']) ?></strong><br>
                                            <small class="text-secondary"><?= empty($c['id_structure']) ? 'Consultation générale' : echapper($c['sigle'] ?: $c['nom_struc']) ?></small>
                                        </td>
                                        <td><span class="cm-badge theme"><?= libelleTheme($c['theme']) ?></span></td>
                                        <td><span class="cm-badge <?= $ouverte ? 'ouverte' : 'fermee' ?>"><?= $ouverte ? 'Ouverte' : 'Fermée' ?></span></td>
                                        <td><?= !empty($c['date_fermeture']) ? formaterDateFr($c['date_fermeture']) : '—' ?></td>
                                        <td>
                                            <?= (int) $c['nb_contributions'] ?>
                                            <?php if ((int) $c['nb_en_attente'] > 0): ?>
                                                <br><span class="cm-attente"><?= (int) $c['nb_en_attente'] ?> en attente</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= (int) $c['nb_documents'] ?></td>
                                        <td><a class="cm-lien" href="consultation.php?id=<?= (int) $c['id_consultation'] ?>">Ouvrir le dossier →</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

        </section>
    </main>
</div>

<?php require '../../includes/footer_dashboard.php'; ?>
