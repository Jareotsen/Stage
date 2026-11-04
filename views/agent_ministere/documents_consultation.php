<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
require_once '../../includes/csrf.php';
require_once '../../includes/dates.php';
require_once '../../includes/consultation_helpers.php';
is_authenticated();

if ($_SESSION['role'] !== 'agent_ministere') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

// L'agent du ministère peut joindre des documents à toutes les consultations
$requete = $db->prepare(
    "SELECT id_consultation, titre, theme, id_structure, statut, date_fermeture
     FROM consultations WHERE id_consultation = :id"
);
$requete->execute([':id' => (int) ($_GET['id'] ?? 0)]);
$consultation = $requete->fetch(PDO::FETCH_ASSOC);

if (!$consultation) {
    definir_flash("Consultation introuvable.", 'erreur');
    header('Location: gerer_consultation.php');
    exit();
}

$pageRetour = 'gerer_consultation.php';
$sidebar = 'sidebar_agent.php';
$classeDashboard = 'dashboard-agent';
$avatar = 'AM';
$nomUtilisateur = 'Agent du ministère';
$roleUtilisateur = 'Accès lecture étendue';

require '../../includes/documents_consultation_page.php';
