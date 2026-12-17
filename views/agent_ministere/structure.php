<?php
/*
 * Fiche interne d'une structure pour l'agent du ministère.
 * Affichage commun : includes/structure_fiche_interne.php
 */
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
is_authenticated();

if ($_SESSION['role'] !== 'agent_ministere') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

$sidebar = 'sidebar_agent.php';
$pageActive = 'structures';
$pageRetour = 'dashboard.php';
$libelleRetour = 'Structures';
$lienConsultation = static fn(int $id): string => 'consultation.php?id=' . $id;
$classeDashboard = 'dashboard-agent';
$avatar = 'AM';
$nomUtilisateur = 'Agent du ministère';
$roleUtilisateur = 'Accès lecture étendue';

require '../../includes/structure_fiche_interne.php';
