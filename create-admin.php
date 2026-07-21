<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "Début de la creation";
$username="thorradel";
$password = password_hash('1234', PASSWORD_DEFAULT);
$role="admin";

require_once __DIR__ . '/config/database.php';

$sql = "INSERT INTO users (username, password_hash, role) VALUES (:username, :password, :role)";
$stmt = $pdo->prepare($sql);
$stmt->execute([':username' => $username, ':password' => $password, ':role' => $role]);

echo "creaton de l'admin avec success";
?>
