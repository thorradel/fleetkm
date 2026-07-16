<?php
$dbHost = 'localhost';
$dbName = 'fleetkm';
$dbUser = 'root'; 
$dbPass = '';     

try {
    // Connexion à MySQL avec PDO
    $pdo = new PDO(
        'mysql:host=' . $dbHost . ';dbname=' . $dbName . ';charset=utf8',
        $dbUser,
        $dbPass
    );
    
  
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

} catch (PDOException $exception) {
  
    die('Erreur de connexion à la base de données.');
}
?>