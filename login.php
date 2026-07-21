<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
session_start();
require_once __DIR__ . '/config/database.php';
$error = "";
if (isset($_GET['error']) && $_GET['error'] === 'suspended') {
    $error = "Your session was terminated because your account has been suspended.";
} elseif (isset($_GET['error']) && $_GET['error'] === 'password_changed') {
    $error = "Your session has expired because your password was changed. Please sign in again.";
}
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
        if ($user_cookie['status'] === 'suspended') {
            // Delete cookie for suspended account
            setcookie('remember_user', '', time() - 3600, "/");
            $error = "Your account has been suspended. Please contact administration.";
        } else {
            $_SESSION['user_id'] = $user_cookie['id'];
            $_SESSION['user_role'] = $user_cookie['role'];
            $_SESSION['user_name'] = $user_cookie['username'];
            $_SESSION['user_hash'] = $user_cookie['password_hash'];
            header("Location: dashboard.php");
            exit;
        }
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
            if ($user['status'] === 'suspended') {
                $error = "Your account has been suspended. Please contact administration.";
            } else {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['user_name'] = $user['username'];
                $_SESSION['user_hash'] = $user['password_hash'];
                
              
                if (isset($_POST['remember_me'])) {
                    if (function_exists('random_bytes')) {
                        $token = bin2hex(random_bytes(32));
                    } elseif (function_exists('openssl_random_pseudo_bytes')) {
                        $token = bin2hex(openssl_random_pseudo_bytes(32));
                    } else {
                        $token = md5(uniqid(mt_rand(), true)) . md5(uniqid(mt_rand(), true));
                    }
                    $sql = "UPDATE users SET remember_token = :token WHERE id = :id";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([':token' => $token, ':id' => $user['id']]);
                    setcookie('remember_user', $token, time() + (30 * 24 * 3600), "/", "", false, true);
                }
                
                header("Location: dashboard.php");
                exit;
            }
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
    <title>FleetKM - Login</title>
    <!-- Local Bootstrap CSS -->
    <link rel="stylesheet" href="assets/css/bootstrap.min.css?v=3">
    <script>const t=localStorage.getItem('theme')||'light';document.documentElement.setAttribute('data-theme',t);document.documentElement.setAttribute('data-bs-theme',t);</script>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background-color: #f8f9fa;
            color: #212529;
        }
        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .login-card {
            width: 100%;
            max-width: 400px;
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            border: 1px solid rgba(0, 0, 0, 0.08);
            padding: 2rem;
        }
        .brand-logo {
            font-size: 2rem;
            font-weight: 700;
            letter-spacing: -0.5px;
        }
        .form-control:focus {
            box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.15);
        }
        [data-theme="dark"] body, [data-bs-theme="dark"] body {
            background-color: var(--bg-color) !important;
            color: var(--text-color) !important;
        }
        [data-theme="dark"] .login-card, [data-bs-theme="dark"] .login-card {
            background: var(--card-bg) !important;
            border-color: var(--card-border) !important;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25) !important;
        }
        [data-theme="dark"] #togglePassword, [data-bs-theme="dark"] #togglePassword {
            background-color: var(--input-bg) !important;
            color: var(--text-color) !important;
            border-color: var(--input-border) !important;
        }
        [data-theme="dark"] #togglePassword:hover, [data-bs-theme="dark"] #togglePassword:hover {
            background-color: #1e293b !important;
            color: #fff !important;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="text-center mb-4">
                <a href="login.php" class="text-decoration-none">
                    <span class="brand-logo text-primary">FleetKM</span>
                </a>
                <p class="text-muted small mt-1">Sign in to manage fleet mileage</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger py-2 px-3 small mb-3 border-0 rounded-3 text-center" role="alert">
                    <?= htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form action="login.php" method="post">
                <div class="mb-3">
                    <label for="username" class="form-label small fw-semibold text-muted">Username</label>
                    <input type="text" class="form-control py-2" id="username" name="username" placeholder="Enter username" required autofocus>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label small fw-semibold text-muted">Password</label>
                    <div class="input-group">
                        <input type="password" class="form-control py-2" id="password" name="password" placeholder="Enter password" required>
                        <button class="btn btn-outline-secondary" type="button" id="togglePassword" style="border-top-right-radius: 6px; border-bottom-right-radius: 6px;">Show</button>
                    </div>
                </div>
                <div class="mb-3 form-check">
                    <input type="checkbox" class="form-check-input" id="remember_me" name="remember_me">
                    <label class="form-check-label small text-muted user-select-none" for="remember_me">Remember me on this device</label>
                </div>
                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold mt-2">Sign In</button>
            </form>
        </div>
    </div>

    <!-- Local Bootstrap JS -->
    <script src="assets/js/bootstrap.min.js?v=3"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const togglePassword = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('password');
            if (togglePassword && passwordInput) {
                togglePassword.addEventListener('click', function() {
                    const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                    passwordInput.setAttribute('type', type);
                    this.textContent = type === 'password' ? 'Show' : 'Hide';
                });
            }
        });
    </script>
</body>
</html>
