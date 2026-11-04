<?php
// Fonctions partagées par consultations.php et consultation_detail.php
 
if (!function_exists('consultationEstOuverte')) {
    /**
     * Une consultation est ouverte si son statut est 'ouverte'
     * ET que sa date de clôture (si elle existe) n'est pas dépassée.
     */
    function consultationEstOuverte(array $c): bool
    {
        if (($c['statut'] ?? '') !== 'ouverte') {
            return false;
        }
        if (!empty($c['date_fermeture']) && strtotime($c['date_fermeture']) < time()) {
            return false;
        }
        return true;
    }
}
 
if (!function_exists('echapper')) {
    function echapper(?string $valeur): string
    {
        return htmlspecialchars($valeur ?? '', ENT_QUOTES, 'UTF-8');
    }
}
 

if (!defined('THEMES_CONSULTATION')) {
    // Clé stockée en base => libellé affiché (même ordre partout)
    define('THEMES_CONSULTATION', [
        'economie'        => 'Économie',
        'social'          => 'Social',
        'culturel'        => 'Culturel',
        'environnemental' => 'Environnemental',
    ]);
}

if (!function_exists('libelleTheme')) {
    /** Libellé d'un thème ; les anciennes consultations sans thème sont « Non classée ». */
    function libelleTheme(?string $theme): string
    {
        return THEMES_CONSULTATION[$theme ?? ''] ?? 'Non classée';
    }
}
