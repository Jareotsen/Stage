<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
is_authenticated();

if ($_SESSION['role'] !== 'point_focal') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

$resultat = $db->prepare("SELECT * FROM structure WHERE id_responsable = :id_responsable");
$resultat->execute([':id_responsable' => $_SESSION['user_id']]);
$structure = $resultat->fetch(PDO::FETCH_ASSOC);

// Statistiques simples pour les cartes du tableau de bord
$nbActualites = 0;
$nbDocuments = 0;
if ($structure) {
    $stmtActu = $db->prepare("SELECT COUNT(*) FROM actualites WHERE id_structure = :id");
    $stmtActu->execute([':id' => $structure['id_struc']]);
    $nbActualites = (int) $stmtActu->fetchColumn();

    $stmtDoc = $db->prepare("SELECT COUNT(*) FROM documents WHERE id_structure = :id");
    $stmtDoc->execute([':id' => $structure['id_struc']]);
    $nbDocuments = (int) $stmtDoc->fetchColumn();
}

// Consultations de la structure, contributions reçues, activité et complétude de la fiche
require_once '../../includes/dates.php';
require_once '../../includes/consultation_helpers.php';
require_once '../../includes/dashboard_widgets.php';

$nbConsultOuvertes = 0;
$nbContributions = 0;
$dernieresConsultations = [];
$activite = [];
$completude = 0;
$champsManquants = [];
if ($structure) {
    $idStruc = (int) $structure['id_struc'];

    $stmt = $db->prepare("SELECT co.id_consultation, co.titre, co.theme, co.statut, co.date_fermeture,
                                 (SELECT COUNT(*) FROM contributions c WHERE c.id_consultation = co.id_consultation) AS nb_contributions
                          FROM consultations co WHERE co.id_structure = :id
                          ORDER BY co.date_ouverture DESC");
    $stmt->execute([':id' => $idStruc]);
    $consultationsStruc = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($consultationsStruc as $c) {
        $nbContributions += (int) $c['nb_contributions'];
        if (consultationEstOuverte($c)) {
            $nbConsultOuvertes++;
        }
    }
    $dernieresConsultations = array_slice($consultationsStruc, 0, 4);
    $activite = activite_recente($db, $idStruc, 5);

    // Fiche publique : part des rubriques renseignées
    $rubriques = [
        'adresse' => 'Adresse', 'telephone' => 'Téléphone', 'email' => 'E-mail', 'site_web' => 'Site web',
        'mission' => 'Mission', 'historique' => 'Historique', 'composition' => 'Composition',
        'directeur_general' => 'Dirigeant', 'photo_dirigeant' => 'Photo du dirigeant', 'texte_fondateur' => 'Texte fondateur',
    ];
    foreach ($rubriques as $col => $lib) {
        if (trim((string) ($structure[$col] ?? '')) === '') {
            $champsManquants[] = $lib;
        }
    }
    $completude = (int) round(100 * (count($rubriques) - count($champsManquants)) / count($rubriques));
}

// Accès rapides : lien, libellé, contenu de l'icône SVG
$accesRapides = [
    ['modifier_structure.php', 'Modifier la fiche', '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" fill="currentColor" fill-opacity=".16"/>'],
    ['ajouter_actualite.php', 'Publier une actualité', '<path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2Zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2"/><path d="M10 6h8v4h-8z" fill="currentColor" fill-opacity=".16"/><path d="M18 14h-8"/>'],
    ['mes_documents.php#modal-ajouter-document', 'Ajouter un document', '<path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5Z" fill="currentColor" fill-opacity=".16"/><path d="M12 18v-6"/><path d="m9 15 3-3 3 3"/>'],
    ['mes_consultations.php#modal-nouvelle-consultation', 'Nouvelle consultation', '<path d="M14 9a2 2 0 0 1-2 2H6l-4 4V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2z" fill="currentColor" fill-opacity=".16"/><path d="M18 9h2a2 2 0 0 1 2 2v11l-4-4h-6a2 2 0 0 1-2-2v-1"/>'],
    ['mes_actualites.php', 'Mes actualités', '<path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><circle cx="3.5" cy="6" r="1"/><circle cx="3.5" cy="12" r="1"/><circle cx="3.5" cy="18" r="1"/>'],
    ['../public/fiche.php?id=' . (int) ($structure['id_struc'] ?? 0), 'Voir ma fiche publique', '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" fill="currentColor" fill-opacity=".16"/><circle cx="12" cy="12" r="3"/>'],
];

require '../../includes/header_dashboard.php';
?>
<div class="mrri-dashboard dashboard-point-focal">

  <?php $pageActive = 'dashboard'; require '../../includes/sidebar_point_focal.php'; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Tableau de bord</strong>
            </div>
            <div class="mrri-user">
                <div class="mrri-user-avatar">PF</div>
                <div class="mrri-user-info">
                    <div class="mrri-user-name"><?= htmlspecialchars($structure['nom_struc'] ?? 'Point focal') ?></div>
                    <div class="mrri-user-role">Point focal</div>
                </div>
            </div>
        </header>

        <section class="mrri-content">

            <?php afficher_flash(); ?>

            <div class="mrri-page-header">
                <div>
                    <div class="mrri-breadcrumb">Espace professionnel / <span class="active">Tableau de bord</span></div>
                    <h1 class="mrri-page-title">Bienvenue, <?= htmlspecialchars($structure['nom_struc'] ?? '') ?></h1>
                    <p class="mrri-page-description">
                        Sigle : <?= htmlspecialchars($structure['sigle'] ?? '—') ?>
                        — Adresse : <?= htmlspecialchars($structure['adresse'] ?? 'Non renseignée') ?>
                    </p>
                </div>
                <a href="ajouter_actualite.php" class="mrri-btn mrri-btn-primary">+ Ajouter une actualité</a>
            </div>

            <div class="mrri-stat-grid">
                <a href="mes_actualites.php" class="mrri-stat-card stat-vert" aria-label="Actualités publiées : <?= $nbActualites ?>. Voir mes actualités">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2Zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2"/><path d="M18 14h-8"/><path d="M15 18h-5"/><path d="M10 6h8v4h-8z" fill="currentColor" fill-opacity=".16"/></svg>
                    </div>
                    <div class="mrri-stat-label">Actualités publiées</div>
                    <div class="mrri-stat-value"><?= $nbActualites ?></div>
                </a>
                <a href="mes_documents.php" class="mrri-stat-card stat-bleu" aria-label="Documents partagés : <?= $nbDocuments ?>. Voir mes documents">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h7l4 4v10a2 2 0 0 1-2 2Z" fill="currentColor" fill-opacity=".16"/><path d="M20 7h-3a2 2 0 0 1-2-2V2"/><path d="M3 7.6v12.8A1.6 1.6 0 0 0 4.6 22h9.8"/></svg>
                    </div>
                    <div class="mrri-stat-label">Documents partagés</div>
                    <div class="mrri-stat-value"><?= $nbDocuments ?></div>
                </a>
                <a href="mes_consultations.php" class="mrri-stat-card stat-or" aria-label="Consultations ouvertes : <?= $nbConsultOuvertes ?>. Voir mes consultations">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 9a2 2 0 0 1-2 2H6l-4 4V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2z" fill="currentColor" fill-opacity=".16"/><path d="M18 9h2a2 2 0 0 1 2 2v11l-4-4h-6a2 2 0 0 1-2-2v-1"/></svg>
                    </div>
                    <div class="mrri-stat-label">Consultations ouvertes</div>
                    <div class="mrri-stat-value"><?= $nbConsultOuvertes ?></div>
                </a>
                <a href="mes_consultations.php" class="mrri-stat-card stat-nuit" aria-label="Contributions reçues : <?= $nbContributions ?>. Voir les consultations et leurs contributions">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" fill="currentColor" fill-opacity=".16"/><path d="M8 9h8"/><path d="M8 13h5"/></svg>
                    </div>
                    <div class="mrri-stat-label">Contributions reçues</div>
                    <div class="mrri-stat-value"><?= $nbContributions ?></div>
                </a>
            </div>

            <div class="row g-4">
                <div class="col-xl-8 d-flex flex-column gap-4">

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Actions rapides</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <div class="cx-tuiles">
                                <?php foreach ($accesRapides as [$url, $libelle, $icone]): ?>
                                    <a href="<?= htmlspecialchars($url) ?>" class="cx-tuile">
                                        <span class="cx-tuile-ic">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icone ?></svg>
                                        </span>
                                        <?= $libelle ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Mes dernières consultations</h2>
                            <a href="mes_consultations.php" class="cx-lien-fleche">Tout voir</a>
                        </div>
                        <div class="mrri-panel-body" style="overflow-x:auto;">
                            <?php if (!$dernieresConsultations): ?>
                                <div class="cx-vide">
                                    <strong>Aucune consultation publiée</strong>
                                    <p>Interrogez les citoyens sur un projet de votre structure.</p>
                                    <a href="mes_consultations.php" class="mrri-btn mrri-btn-primary">Créer une consultation</a>
                                </div>
                            <?php else: ?>
                                <table class="cg-table">
                                    <thead>
                                        <tr><th>Titre</th><th>Thème</th><th>Statut</th><th>Contrib.</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($dernieresConsultations as $c): ?>
                                            <?php $ouverte = consultationEstOuverte($c); ?>
                                            <tr>
                                                <td><a href="consultation.php?id=<?= (int) $c['id_consultation'] ?>" class="cx-lien-titre"><strong><?= htmlspecialchars($c['titre']) ?></strong></a></td>
                                                <td><span class="cg-badge theme"><?= libelleTheme($c['theme']) ?></span></td>
                                                <td><span class="cg-badge <?= $ouverte ? 'ouverte' : 'fermee' ?>"><?= $ouverte ? 'Ouverte' : 'Fermée' ?></span></td>
                                                <td><?= (int) $c['nb_contributions'] ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-xl-4 d-flex flex-column gap-4">
                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Fiche publique</h2>
                            <span class="cx-pastille-pct"><?= $completude ?> %</span>
                        </div>
                        <div class="mrri-panel-body">
                            <div class="cx-jauge" role="progressbar" aria-valuenow="<?= $completude ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Complétude de la fiche">
                                <span style="width: <?= $completude ?>%"></span>
                            </div>
                            <?php if ($champsManquants): ?>
                                <p class="cx-note">À compléter : <?= htmlspecialchars(implode(', ', $champsManquants)) ?>.</p>
                            <?php else: ?>
                                <p class="cx-note">Toutes les rubriques sont renseignées.</p>
                            <?php endif; ?>
                            <a href="modifier_structure.php" class="mrri-btn mrri-btn-outline">Compléter la fiche</a>
                        </div>
                    </div>

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Activité récente</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <?php afficher_activite($activite); ?>
                        </div>
                    </div>
                </div>
            </div>

        </section>
    </main>
</div>

<?php require '../../includes/footer_dashboard.php'; ?>
