<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
is_authenticated();

if ($_SESSION['role'] !== 'agent_ministere') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

$resultat = $db->query("
    SELECT structure.id_struc, structure.nom_struc, structure.adresse, structure.directeur_general,
           categories.nom_cat, structure.sigle
    FROM structure
    JOIN categories ON structure.id_cat = categories.id_cat
");
$structures = $resultat->fetchAll(PDO::FETCH_ASSOC);

$nbStructures = count($structures);

// Indicateurs, échéances et activité de la plateforme
require_once '../../includes/dates.php';
require_once '../../includes/dashboard_widgets.php';

$nbConsultOuvertes = (int) $db->query(
    "SELECT COUNT(*) FROM consultations WHERE statut = 'ouverte' AND (date_fermeture IS NULL OR date_fermeture > NOW())"
)->fetchColumn();
$nbEnAttente = (int) $db->query("SELECT COUNT(*) FROM contributions WHERE statut = 'en_attente'")->fetchColumn();
$nbDocsPublics = (int) $db->query("SELECT COUNT(*) FROM documents WHERE est_public = 1")->fetchColumn();

// Consultations qui ferment dans les 14 prochains jours
$echeances = $db->query(
    "SELECT co.id_consultation, co.titre, co.date_fermeture, s.sigle
     FROM consultations co LEFT JOIN structure s ON s.id_struc = co.id_structure
     WHERE co.statut = 'ouverte' AND co.date_fermeture BETWEEN NOW() AND NOW() + INTERVAL 14 DAY
     ORDER BY co.date_fermeture LIMIT 4"
)->fetchAll(PDO::FETCH_ASSOC);

$activite = activite_recente($db, null, 5);

require '../../includes/header_dashboard.php';
?>

<div class="mrri-dashboard dashboard-agent">

    <?php $pageActive = 'structures'; require '../../includes/sidebar_agent.php'; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Structures</strong>
            </div>
            <div class="mrri-user">
                <div class="mrri-user-avatar">AM</div>
                <div class="mrri-user-info">
                    <div class="mrri-user-name">Agent du ministère</div>
                    <div class="mrri-user-role">Accès lecture étendue</div>
                </div>
            </div>
        </header>

        <section class="mrri-content">

            <?php afficher_flash(); ?>

            <div class="mrri-page-header">
                <div>
                    <div class="mrri-breadcrumb">Espace professionnel / <span class="active">Structures</span></div>
                    <h1 class="mrri-page-title">Vue d'ensemble des I.C et A.A.I</h1>
                    <p class="mrri-page-description">Accès agent du Ministère — <?= $nbStructures ?> structure(s) enregistrée(s)</p>
                </div>
            </div>

            <div class="mrri-stat-grid">
                <div class="mrri-stat-card stat-vert">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20.5 7h-17z" fill="currentColor" fill-opacity=".16"/><path d="M3 21.5h18"/><path d="M4.5 18h15"/><path d="M6 18v-7.5"/><path d="M10 18v-7.5"/><path d="M14 18v-7.5"/><path d="M18 18v-7.5"/></svg>
                    </div>
                    <div class="mrri-stat-label">Structures</div>
                    <div class="mrri-stat-value"><?= $nbStructures ?></div>
                </div>
                <div class="mrri-stat-card stat-or">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 9a2 2 0 0 1-2 2H6l-4 4V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2z" fill="currentColor" fill-opacity=".16"/><path d="M18 9h2a2 2 0 0 1 2 2v11l-4-4h-6a2 2 0 0 1-2-2v-1"/></svg>
                    </div>
                    <div class="mrri-stat-label">Consultations ouvertes</div>
                    <div class="mrri-stat-value"><?= $nbConsultOuvertes ?></div>
                </div>
                <a href="moderation.php" class="mrri-stat-card <?= $nbEnAttente > 0 ? 'stat-danger' : 'stat-nuit' ?>">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" fill="currentColor" fill-opacity=".16"/><path d="m9 12 2 2 4-4"/></svg>
                    </div>
                    <div class="mrri-stat-label">À modérer</div>
                    <div class="mrri-stat-value"><?= $nbEnAttente ?></div>
                </a>
                <div class="mrri-stat-card stat-bleu">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h7l4 4v10a2 2 0 0 1-2 2Z" fill="currentColor" fill-opacity=".16"/><path d="M20 7h-3a2 2 0 0 1-2-2V2"/><path d="M3 7.6v12.8A1.6 1.6 0 0 0 4.6 22h9.8"/></svg>
                    </div>
                    <div class="mrri-stat-label">Documents publics</div>
                    <div class="mrri-stat-value"><?= $nbDocsPublics ?></div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-lg-6 d-flex flex-column gap-4">
                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Échéances à 14 jours</h2>
                            <a href="gerer_consultation.php" class="cx-lien-fleche">Consultations</a>
                        </div>
                        <div class="mrri-panel-body">
                            <?php if (!$echeances): ?>
                                <p class="cx-vide-mini">Aucune consultation ne ferme dans les deux prochaines semaines.</p>
                            <?php else: ?>
                                <ul class="cx-echeances">
                                    <?php foreach ($echeances as $e): ?>
                                        <?php $t = strtotime($e['date_fermeture']); ?>
                                        <li>
                                            <span class="cx-calendrier">
                                                <b><?= date('d', $t) ?></b>
                                                <?= ['', 'janv', 'févr', 'mars', 'avr', 'mai', 'juin', 'juil', 'août', 'sept', 'oct', 'nov', 'déc'][(int) date('n', $t)] ?>
                                            </span>
                                            <span>
                                                <a href="consultation.php?id=<?= (int) $e['id_consultation'] ?>" class="cx-lien-titre"><strong><?= htmlspecialchars($e['titre']) ?></strong></a>
                                                <small><?= htmlspecialchars($e['sigle'] ?? 'Consultation générale') ?></small>
                                            </span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Actions rapides</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <div class="cx-tuiles cx-tuiles-3">
                                <a href="gerer_consultation.php#modal-nouvelle-consultation" class="cx-tuile">
                                    <span class="cx-tuile-ic"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 9a2 2 0 0 1-2 2H6l-4 4V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2z" fill="currentColor" fill-opacity=".16"/><path d="M18 9h2a2 2 0 0 1 2 2v11l-4-4h-6a2 2 0 0 1-2-2v-1"/></svg></span>
                                    Nouvelle consultation
                                </a>
                                <a href="moderation.php" class="cx-tuile">
                                    <span class="cx-tuile-ic"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" fill="currentColor" fill-opacity=".16"/><path d="m9 12 2 2 4-4"/></svg></span>
                                    Modérer
                                </a>
                                <a href="statistiques.php" class="cx-tuile">
                                    <span class="cx-tuile-ic"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="m7 16.5 4-4.5 3 3 5.5-6.5"/></svg></span>
                                    Statistiques
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="mrri-panel h-100">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Activité récente</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <?php afficher_activite($activite); ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mrri-panel">
                <div class="mrri-panel-header">
                    <h2 class="mrri-panel-title">Institutions Constitutionnelles et Autorité Administrative Indépendante</h2>
                </div>
                <div class="mrri-panel-body">
                    <div class="row row-cols-1 row-cols-md-3 g-3">
                        <?php foreach ($structures as $s): ?>
                            <div class="col">
                                <div class="mrri-panel h-100" style="box-shadow:none; border-color:var(--mrri-bordure);">
                                    <div class="mrri-panel-body">
                                        <h5 style="font-size:.92rem; margin-bottom:4px;"><?= htmlspecialchars($s['nom_struc']) ?></h5>
                                        <p class="mrri-page-description" style="margin-bottom:8px;"><?= htmlspecialchars($s['sigle'] ?? '') ?></p>
                                        <span class="mrri-badge mrri-badge-bleu" style="margin-bottom:10px; display:inline-block;">
                                            <?= htmlspecialchars($s['nom_cat']) ?>
                                        </span>
                                        <p class="mrri-page-description">
                                            <?= htmlspecialchars($s['adresse'] ?? 'Adresse non renseignée') ?>
                                        </p>
                                        <a href="../public/fiche.php?id=<?= $s['id_struc'] ?>" class="mrri-btn mrri-btn-outline mt-2">
                                            Voir la fiche
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

        </section>
    </main>
</div>

<?php require '../../includes/footer_dashboard.php'; ?>
