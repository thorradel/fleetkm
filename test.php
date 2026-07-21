<?php
// Force PHP à afficher toutes les erreurs à l'écran
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "Début du test...<br>";

// On tente d'inclure le fichier de connexion
require_once __DIR__ . '/config/database.php';

echo "Connexion réussie à la base de données ! 🎉";
?>
