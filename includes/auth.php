<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
function is_logged_in() {
    return isset($_SESSION['user_id']);
}

function require_login() {
    if (!is_logged_in()) {
        header("Location: login.php");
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