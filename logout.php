
<?php
require_once __DIR__ . '/config/database.php';
session_start();

if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("UPDATE users SET remember_token = NULL WHERE id = :id");
    $stmt->execute([':id' => $_SESSION['user_id']]);
}


setcookie('remember_user', '', time() - 3600, "/");

$_SESSION = array();
session_destroy();
header("Location: login.php");
exit;
?>

    
