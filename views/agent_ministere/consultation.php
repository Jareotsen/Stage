<?php
/*
 * Dossier d'une consultation pour l'agent du ministère (toutes les consultations) :
 * l'agent modère, il voit donc les avis de tous les statuts.
 * Affichage commun : includes/consultation_dossier.php
 */
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
is_authenticated();

if ($_SESSION['role'] !== 'agent_ministere') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

$requete = $db->prepare(
    "SELECT co.id_consultation, co.titre, co.contenu, co.theme, co.statut, co.date_ouverture, co.date_fermeture,
            co.id_structure, s.nom_struc
     FROM consultations co
     LEFT JOIN structure s ON s.id_struc = co.id_structure
     WHERE co.id_consultation = :id AND co.statut != 'brouillon'"
);
$requete->execute([':id' => (int) ($_GET['id'] ?? 0)]);
$consultation = $requete->fetch(PDO::FETCH_ASSOC);

if (!$consultation) {
    definir_flash("Consultation introuvable.", 'erreur');
    header('Location: gerer_consultation.php');
    exit();
}

$idStructureFermeture = null;             // l'agent peut fermer toutes les consultations
$avecModeration = true;                   // avis publiés, en attente et rejetés
$documentsVisibles = 'tous';              // y compris les notes confidentielles du conseil
$pageRetour = 'gerer_consultation.php';
$sidebar = 'sidebar_agent.php';
$classeDashboard = 'dashboard-agent';
$avatar = 'AM';
$nomUtilisateur = 'Agent du ministère';
$roleUtilisateur = 'Accès lecture étendue';

require '../../includes/consultation_dossier.php';
