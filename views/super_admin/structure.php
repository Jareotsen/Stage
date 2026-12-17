<?php
/*
 * Fiche interne d'une structure pour le super administrateur.
 * Affichage commun : includes/structure_fiche_interne.php
 */
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
is_authenticated();

if ($_SESSION['role'] !== 'super_admin') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

$sidebar = 'sidebar_super_admin.php';
$pageActive = 'categories';
$pageRetour = 'gerer_categories.php';
$libelleRetour = 'Structures et catégories';
$lienConsultation = static fn(int $id): ?string => null; // pas de dossier de consultation côté super admin
$classeDashboard = 'dashboard-super-admin';
$avatar = 'SA';
$nomUtilisateur = 'Super administrateur';
$roleUtilisateur = 'Administration globale';

require '../../includes/structure_fiche_interne.php';
