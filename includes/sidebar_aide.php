<?php
// Carte en bas de la barre latérale : date du jour et accès au site public.
// Incluse par chaque includes/sidebar_*.php, juste avant le bouton Déconnexion.
$joursFr = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
$moisFr = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
           'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
?>
<div class="cx-sidebar-carte">
    <div class="cx-sidebar-date">
        <?= ucfirst($joursFr[(int) date('w')]) ?> <?= (int) date('j') ?> <?= $moisFr[(int) date('n')] ?> <?= date('Y') ?>
    </div>
    <p>Voyez vos publications telles que les citoyens les découvrent.</p>
    <a href="../public/accueil.php" target="_blank" rel="noopener">
        Ouvrir le site public
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
    </a>
</div>
