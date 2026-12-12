<?php
session_start();

function is_authenticated() {
   if (isset($_SESSION['user_id'])) {
       // Mot de passe provisoire (donné par le super administrateur) :
       // seule la page de changement du mot de passe est accessible.
       if (!empty($_SESSION['doit_changer_mdp'])
           && basename($_SERVER['SCRIPT_NAME']) !== 'changer_mot_de_passe.php') {
           header('Location: ../compte/changer_mot_de_passe.php');
           exit;
       }
       return true;
   } else {
       // Chemins relatifs à la page appelante, toujours située dans views/<dossier>/
       header('Location: ../public/connexion.php');
       exit;
   }
}

function redirection_vers_les_dashboards($role) {
    switch ($role) {
        case 'super_admin':
            header('Location: ../super_admin/dashboard.php');
            exit;
        case 'point_focal':
            header('Location: ../point_focal/dashboard.php');
            exit;
        case 'agent_ministere':
            header('Location: ../agent_ministere/dashboard.php');
            exit;
        case 'conseiller_membre':
            header('Location: ../conseiller_membre/dashboard.php');
            exit;
        default:
            echo "Rôle utilisateur inconnu.";
            exit;
    }
    
}     