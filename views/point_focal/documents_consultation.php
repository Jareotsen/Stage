<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
require_once '../../includes/csrf.php';
require_once '../../includes/dates.php';
require_once '../../includes/consultation_helpers.php';
is_authenticated();

if ($_SESSION['role'] !== 'point_focal') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

$resultat = $db->prepare("SELECT id_struc, nom_struc FROM structure WHERE id_responsable = :id_responsable");
$resultat->execute([':id_responsable' => $_SESSION['user_id']]);
$structure = $resultat->fetch(PDO::FETCH_ASSOC);

// Un point focal ne gère que les documents des consultations de SA structure
$consultation = false;
if ($structure) {
    $requete = $db->prepare(
        "SELECT id_consultation, titre, theme, id_structure, statut, date_fermeture
         FROM consultations
         WHERE id_consultation = :id AND id_structure = :id_structure"
    );
    $requete->execute([
        ':id' => (int) ($_GET['id'] ?? 0),
        ':id_structure' => $structure['id_struc'],
    ]);
    $consultation = $requete->fetch(PDO::FETCH_ASSOC);
}

if (!$consultation) {
    definir_flash("Consultation introuvable ou non autorisée.", 'erreur');
    header('Location: mes_consultations.php');
    exit();
}

$pageRetour = 'mes_consultations.php';
$sidebar = 'sidebar_point_focal.php';
$classeDashboard = 'dashboard-point-focal';
$avatar = 'PF';
$nomUtilisateur = $structure['nom_struc'];
$roleUtilisateur = 'Point focal';

require '../../includes/documents_consultation_page.php';
