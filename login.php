<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
session_start();
require_once __DIR__ . '/config/database.php';
$error = "";
if(isset($_SESSION['user_id'])){
    header("Location: dashboard.php");
    exit;
}


if (isset($_COOKIE['remember_user'])) {
    $token = $_COOKIE['remember_user'];
    $sql = "SELECT * FROM users WHERE remember_token = :token";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':token' => $token]);
    $user_cookie = $stmt->fetch();
    
    if ($user_cookie) {
        $_SESSION['user_id'] = $user_cookie['id'];
        $_SESSION['user_role'] = $user_cookie['role'];
        $_SESSION['user_name'] = $user_cookie['username'];
        header("Location: dashboard.php");
        exit;
    }
}
if($_SERVER['REQUEST_METHOD'] == 'POST'){
    $username = $_POST['username'];
    $password = $_POST['password'];
    if(empty($username) ||empty($password)){
        $error = "Required Fields Are Empty";
        
    }
    else{
        $sql = "SELECT * FROM users WHERE username = :username";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch();
        if($user && password_verify($password, $user['password_hash'])){
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_name'] = $user['username'];
            
          
            if (isset($_POST['remember_me'])) {
                $token = bin2hex(random_bytes(32));
                $sql = "UPDATE users SET remember_token = :token WHERE id = :id";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':token' => $token, ':id' => $user['id']]);
                setcookie('remember_user', $token, time() + (30 * 24 * 3600), "/", "", false, true);
            }
            
            header("Location: dashboard.php");
            exit;
        }else{
            $error = "Invalid Credentials";
        }
    }
    
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
</head>
<body>
    <form action="login.php" method="post">
        <input type="text" name="username" placeholder="Username">
        <input type="password" name="password" placeholder="Password">
        <button type="submit">Login</button>
        <label>
            <input type="checkbox" name="remember_me"> Remember me
        </label>
    </form>
    <?php if (!empty($error)): ?>
    <p style="color: red;"><?= $error; ?></p>
<?php endif; ?>
</body>


</html>