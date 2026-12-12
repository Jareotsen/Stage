<?php
session_start();

// Trace la déconnexion tant que l'on sait encore qui se déconnecte
if (isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/includes/audit.php';
    journaliser($db, 'connexion.deconnexion');
}

session_unset();
session_destroy();
header('Location: views/public/connexion.php');
exit;
