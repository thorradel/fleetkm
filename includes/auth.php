<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
function is_logged_in() {
    return isset($_SESSION['user_id']);
}

function require_login() {
    if (!is_logged_in()) {
        header("Location: /fleetkm/login.php");
        exit;
    }
    
    // Check if the user is suspended or password was changed
    global $pdo;
    require_once __DIR__ . '/../config/database.php';
    $stmt = $pdo->prepare("SELECT status, password_hash FROM users WHERE id = :id");
    $stmt->execute([':id' => $_SESSION['user_id']]);
    $user = $stmt->fetch();
    
    if (!$user) {
        // Destroy session if user no longer exists
        $_SESSION = array();
        session_destroy();
        header("Location: /fleetkm/login.php");
        exit;
    }
    
    // Smooth transition for old active sessions that don't have user_hash set yet
    if (!isset($_SESSION['user_hash'])) {
        $_SESSION['user_hash'] = $user['password_hash'];
    }
    
    // Disconnect if password changed
    if ($_SESSION['user_hash'] !== $user['password_hash']) {
        // Clear token in database
        $stmt_token = $pdo->prepare("UPDATE users SET remember_token = NULL WHERE id = :id");
        $stmt_token->execute([':id' => $_SESSION['user_id']]);
        
        // Delete cookie
        setcookie('remember_user', '', time() - 3600, "/");
        
        // Destroy session
        $_SESSION = array();
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();
        
        header("Location: /fleetkm/login.php?error=password_changed");
        exit;
    }
    
    if ($user['status'] === 'suspended') {
        // Clear token in database
        $stmt_token = $pdo->prepare("UPDATE users SET remember_token = NULL WHERE id = :id");
        $stmt_token->execute([':id' => $_SESSION['user_id']]);
        
        // Delete cookie
        setcookie('remember_user', '', time() - 3600, "/");
        
        // Destroy session
        $_SESSION = array();
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();
        
        header("Location: /fleetkm/login.php?error=suspended");
        exit;
    }
}

function require_role($role) {
    require_login();
    if (!is_admin() && $_SESSION['user_role'] !== $role) {
        header("Location: dashboard.php");
        exit;
    }
}

function require_admin() {
    require_role('admin');
}

function require_manager() {
    require_role('manager');
}

function require_agent() {
    require_role('agent');
}

function is_admin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

function is_manager() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'manager';
}

function is_agent() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'agent';
}

?>
