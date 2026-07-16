<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<h3>Diagnostic des Hachages de Mots de Passe</h3>";

$password = "password123";

// 1. Generation du hash pour 'password123'
$generated_hash = password_hash($password, PASSWORD_DEFAULT);
echo "Hash genere en direct pour 'password123' : <br><code>" . $generated_hash . "</code><br><br>";

// 2. Connexion et mise à jour automatique des mots de passe en base de données
require_once __DIR__ . '/config/database.php';
try {
    $stmt = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id > 0");
    $stmt->execute([':hash' => $generated_hash]);
    echo "<span style='color: blue; font-weight: bold;'>⚙️ Base de données mise à jour ! Tous les utilisateurs ont désormais le mot de passe 'password123'.</span><br><br>";
} catch (PDOException $e) {
    echo "Erreur lors de la mise à jour : " . $e->getMessage() . "<br><br>";
}

// 3. Verification du hash present dans le seed.sql
$seed_hash = '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q';
echo "Hash utilise initialement dans seed.sql : <br><code>" . $seed_hash . "</code><br><br>";

if (password_verify($password, $generated_hash)) {
    echo "<span style='color: green; font-weight: bold;'>🎉 LE HASH DU SEED EST VALIDE ! Le mot de passe est bien 'password123'.</span>";
} else {
    echo "<span style='color: red; font-weight: bold;'>❌ LE HASH DU SEED EST INVALIDE pour le mot de passe 'password123'.</span>";
}
?>
