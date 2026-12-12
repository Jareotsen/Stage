<?php
/**
 * Sidebar du conseiller membre.
 * Usage dans une page de views/conseiller_membre/ :
 *     <?php $pageActive = 'documents'; require '../../includes/sidebar_conseiller.php'; ?>
 *
 * Clés possibles : consultations, documents
 *
 * @var string $pageActive
 */
$pageActive = $pageActive ?? '';

// cle => [lien, libellé, contenu de l'icône SVG]
$liens = [
    'consultations' => ['dashboard.php', 'Consultations',
        '<path d="M14 9a2 2 0 0 1-2 2H6l-4 4V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2z" fill="currentColor" fill-opacity=".16"/><path d="M18 9h2a2 2 0 0 1 2 2v11l-4-4h-6a2 2 0 0 1-2-2v-1"/>'],
    'documents' => ['documents.php', 'Documents',
        '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z" fill="currentColor" fill-opacity=".16"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M12 12v6"/><path d="m15 15-3-3-3 3"/>'],
];
?>
<!-- Bouton du menu sur téléphone (le script est dans includes/footer_dashboard.php) -->
<button type="button" class="mrri-menu-btn" aria-controls="mrri-sidebar" aria-expanded="false" aria-label="Ouvrir le menu">
    <svg class="ouvrir" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16"/><path d="M4 12h16"/><path d="M4 17h10"/></svg>
    <svg class="fermer" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
</button>
<div class="mrri-sidebar-overlay" hidden></div>
<aside class="mrri-sidebar" id="mrri-sidebar">
    <div class="mrri-sidebar-brand">
        <img src="../../publique/image/sceau.png" alt="Armoiries du Gabon">
        <div>
            <strong>Plateforme<br>de consultations</strong>
            <small>Espace conseiller membre</small>
        </div>
    </div>

    <div class="mrri-sidebar-section">Séances plénières</div>
    <ul class="mrri-sidebar-nav">
        <?php foreach ($liens as $cle => [$url, $libelle, $icone]): ?>
            <li>
                <a href="<?= $url ?>"
                   class="mrri-sidebar-link <?= $pageActive === $cle ? 'active' : '' ?>"
                   <?= $pageActive === $cle ? 'aria-current="page"' : '' ?>>
                    <span class="icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icone ?></svg>
                    </span>
                    <?= $libelle ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php require __DIR__ . '/sidebar_aide.php'; ?>

    <div class="mrri-sidebar-bottom">
        <a href="../compte/changer_mot_de_passe.php" class="mrri-sidebar-link mb-2">
            <span class="icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2" fill="currentColor" fill-opacity=".16"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            </span>
            Mon mot de passe
        </a>
        <a href="../../deconnexion.php" class="mrri-sidebar-logout">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
            Déconnexion
        </a>
    </div>
</aside>
