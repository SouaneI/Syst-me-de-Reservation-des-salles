<?php
// logout.php - Gestion de la déconnexion
require_once 'config/database.php';

SessionManager::start();

// Détruire la session
if (SessionManager::isLoggedIn()) {
    session_destroy();
}

// Rediriger vers la page de connexion
header('Location: login.php');
exit();
?>