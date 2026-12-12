<?php
/*
 * Dossier d'une consultation, réservé au point focal de la structure qui l'a publiée.
 * Affichage commun : includes/consultation_dossier.php
 */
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
$idStructure = $structure ? (int) $structure['id_struc'] : 0;

// Uniquement une consultation de SA structure : sinon, même message que si elle n'existait pas
$requete = $db->prepare(
    "SELECT co.id_consultation, co.titre, co.contenu, co.theme, co.statut, co.date_ouverture, co.date_fermeture,
            co.id_structure, s.nom_struc
     FROM consultations co
     LEFT JOIN structure s ON s.id_struc = co.id_structure
     WHERE co.id_consultation = :id AND co.id_structure = :id_structure"
);
$requete->execute([':id' => (int) ($_GET['id'] ?? 0), ':id_structure' => $idStructure]);
$consultation = $requete->fetch(PDO::FETCH_ASSOC);

if (!$structure || !$consultation) {
    definir_flash("Consultation introuvable.", 'erreur');
    header('Location: mes_consultations.php');
    exit();
}

$idStructureFermeture = $idStructure;     // ne peut fermer que les consultations de sa structure
$avecModeration = false;                  // avis publiés uniquement
$documentsVisibles = 'structure';         // jamais les notes confidentielles du conseil
$pageRetour = 'mes_consultations.php';
$sidebar = 'sidebar_point_focal.php';
$classeDashboard = 'dashboard-point-focal';
$avatar = 'PF';
$nomUtilisateur = $structure['nom_struc'];
$roleUtilisateur = 'Point focal';

require '../../includes/consultation_dossier.php';
