<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

// Strictly reserved to Admin
if (!is_admin()) {
    header("Location: ../dashboard.php");
    exit;
}

require_once __DIR__ . '/../config/database.php';

$errors = [];
$success = '';

// Retrieve User ID from GET
$user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($user_id <= 0) {
    header("Location: index.php");
    exit;
}

// Fetch existing user details
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$stmt->execute([':id' => $user_id]);
$user = $stmt->fetch();

if (!$user) {
    header("Location: index.php");
    exit;
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $role = isset($_POST['role']) ? $_POST['role'] : $user['role'];
    $department_id = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? (int)$_POST['department_id'] : null;
    $status = isset($_POST['status']) ? $_POST['status'] : $user['status'];

    // Server-side validation
    if (strlen($username) < 3 || strlen($username) > 50) {
        $errors[] = 'Username must be between 3 and 50 characters.';
    } elseif (!preg_match('/^[a-zA-Z0-9_-]+$/', $username)) {
        $errors[] = 'Username can only contain alphanumeric characters, hyphens, and underscores.';
    }

    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email address format.';
    }

    if (!empty($password) && strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long if changed.';
    }

    if (!in_array($role, ['admin', 'manager', 'agent'])) {
        $errors[] = 'Invalid role selected.';
    }

    if (!in_array($status, ['active', 'suspended'])) {
        $errors[] = 'Invalid status selected.';
    }

    // Safety checks: Logged in admin modifying themselves
    if ((int)$_SESSION['user_id'] === $user_id) {
        if ($role !== 'admin') {
            $errors[] = 'You cannot demote your own admin account role.';
        }
        if ($status !== 'active') {
            $errors[] = 'You cannot suspend your own admin account.';
        }
    }

    // Check if username already exists for another user
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = :username AND id != :id");
        $stmt->execute([':username' => $username, ':id' => $user_id]);
        if ($stmt->fetchColumn() > 0) {
            $errors[] = 'Username is already taken by another user.';
        }
    }

    // Update user details
    if (empty($errors)) {
        // Track changes for activity logs
        $changes = [];
        if ($username !== $user['username']) $changes[] = "username: '{$user['username']}' -> '$username'";
        if ($email !== $user['email']) $changes[] = "email: '{$user['email']}' -> '$email'";
        if ($role !== $user['role']) $changes[] = "role: '{$user['role']}' -> '$role'";
        if ($department_id !== $user['department_id']) $changes[] = "department_id: " . ($user['department_id'] ?: 'None') . " -> " . ($department_id ?: 'None');
        if ($status !== $user['status']) $changes[] = "status: '{$user['status']}' -> '$status'";
        if (!empty($password)) $changes[] = "password reset";

        $password_hash = $user['password_hash'];
        if (!empty($password)) {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
        }

        $api_key = $user['api_key'];
        if (isset($_POST['regenerate_api_key'])) {
            $api_key = bin2hex(openssl_random_pseudo_bytes(32));
            $changes[] = "API Key regenerated";
        }

        $stmt = $pdo->prepare("
            UPDATE users 
            SET username = :username, email = :email, password_hash = :password_hash, role = :role, status = :status, department_id = :department_id, api_key = :api_key
            WHERE id = :id
        ");

        $params = [
            ':username' => $username,
            ':email' => !empty($email) ? $email : null,
            ':password_hash' => $password_hash,
            ':role' => $role,
            ':status' => $status,
            ':department_id' => $department_id,
            ':api_key' => $api_key,
            ':id' => $user_id
        ];

        try {
            if ($stmt->execute($params)) {
                if ($user_id === (int)$_SESSION['user_id']) {
                    $_SESSION['user_hash'] = $password_hash;
                }
                // If there are changes, log them in activity_logs
                if (!empty($changes)) {
                    $details = "Updated user '{$user['username']}' (ID: $user_id). Changes: " . implode(', ', $changes);
                    $log_stmt = $pdo->prepare("
                        INSERT INTO activity_logs (user_id, action, details)
                        VALUES (:user_id, :action, :details)
                    ");
                    $log_stmt->execute([
                        ':user_id' => $_SESSION['user_id'],
                        ':action' => 'Edit User',
                        ':details' => $details
                    ]);
                }
                
                header("Location: index.php?msg=updated");
                exit;
            } else {
                $errors[] = 'Database update failed.';
            }
        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

// Fetch departments for dropdown select
$stmt = $pdo->prepare("SELECT * FROM departments ORDER BY name ASC");
$stmt->execute();
$departments = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Edit User</title>
    <!-- Local Bootstrap CSS -->
    <link class="bootstrap-css" rel="stylesheet" href="../assets/css/bootstrap.min.css?v=3">
    <script>const t=localStorage.getItem('theme')||'light';document.documentElement.setAttribute('data-theme',t);document.documentElement.setAttribute('data-bs-theme',t);</script>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background-color: #f8f9fa;
            color: #212529;
        }
        .navbar-brand {
            font-weight: 700;
        }
        .card {
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            border: 1px solid rgba(0,0,0,0.08);
        }
        .card-title {
            font-weight: 600;
        }
    </style>
</head>
<body>

    <!-- 1. NAVIGATION BAR -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom py-3">
        <div class="container">
            <a class="navbar-brand text-primary" href="../dashboard.php">FleetKM</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item">
                        <a class="nav-link" href="../dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../vehicles/index.php">Vehicles</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../reading_lists/index.php">Reading Lists</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../readings/history.php">History</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="index.php">Users</a>
                    </li>
                </ul>
                <span class="navbar-text me-3 text-dark">
                    Logged in as: <strong><?= htmlspecialchars($_SESSION['user_name']) ?></strong> (<?= ucfirst($_SESSION['user_role']) ?>)
                </span>
                <a href="../logout.php" class="btn btn-outline-danger btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container my-5">
        <div class="row">
            <div class="col-md-6 mx-auto">
                <div class="card p-4 bg-white">
                    <div class="d-flex justify-content-between align-items-center mb-4 border-bottom pb-2">
                        <h2 class="h4 card-title mb-0">Edit User Details</h2>
                        <a href="index.php" class="btn btn-sm btn-outline-secondary">Back to List</a>
                    </div>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= htmlspecialchars($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form action="edit.php?id=<?= $user['id'] ?>" method="POST">
                        <div class="mb-3">
                            <label for="username" class="form-label fw-semibold small text-muted">Username *</label>
                            <input type="text" name="username" id="username" class="form-control" required 
                                   value="<?= htmlspecialchars(isset($_POST['username']) ? $_POST['username'] : $user['username']) ?>"
                                   placeholder="Enter username">
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label fw-semibold small text-muted">Email Address</label>
                            <input type="email" name="email" id="email" class="form-control"
                                   value="<?= htmlspecialchars(isset($_POST['email']) ? $_POST['email'] : ($user['email'] ?: '')) ?>"
                                   placeholder="Enter email">
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label fw-semibold small text-muted">Password (leave blank to keep current)</label>
                            <div class="input-group">
                                <input type="password" name="password" id="password" class="form-control"
                                       placeholder="Enter new password to reset">
                                <button class="btn btn-outline-secondary" type="button" id="togglePassword">Show</button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="role" class="form-label fw-semibold small text-muted">Role *</label>
                            <select name="role" id="role" class="form-select" required <?= (int)$_SESSION['user_id'] === $user_id ? 'disabled' : '' ?>>
                                <?php $current_role = isset($_POST['role']) ? $_POST['role'] : $user['role']; ?>
                                <option value="agent" <?= $current_role === 'agent' ? 'selected' : '' ?>>Agent</option>
                                <option value="manager" <?= $current_role === 'manager' ? 'selected' : '' ?>>Manager</option>
                                <option value="admin" <?= $current_role === 'admin' ? 'selected' : '' ?>>Admin</option>
                            </select>
                            <?php if ((int)$_SESSION['user_id'] === $user_id): ?>
                                <span class="text-muted small">You cannot modify your own role.</span>
                                <input type="hidden" name="role" value="<?= htmlspecialchars($user['role']) ?>">
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="department_id" class="form-label fw-semibold small text-muted">Department</label>
                            <select name="department_id" id="department_id" class="form-select">
                                <option value="">None / Unassigned</option>
                                <?php 
                                    $current_dept = isset($_POST['department_id']) ? $_POST['department_id'] : $user['department_id']; 
                                ?>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= $dept['id'] ?>" <?= (int)$current_dept === (int)$dept['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($dept['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label for="status" class="form-label fw-semibold small text-muted">Status *</label>
                            <select name="status" id="status" class="form-select" required <?= (int)$_SESSION['user_id'] === $user_id ? 'disabled' : '' ?>>
                                <?php $current_status = isset($_POST['status']) ? $_POST['status'] : $user['status']; ?>
                                <option value="active" <?= $current_status === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="suspended" <?= $current_status === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                            </select>
                            <?php if ((int)$_SESSION['user_id'] === $user_id): ?>
                                <span class="text-muted small">You cannot suspend your own account.</span>
                                <input type="hidden" name="status" value="<?= htmlspecialchars($user['status']) ?>">
                            <?php endif; ?>
                        </div>

                        <div class="mb-4 p-3 bg-light border rounded-3 text-dark">
                            <label for="api_key" class="form-label fw-bold small text-primary mb-1">API Key</label>
                            <div class="input-group mb-2">
                                <input type="text" id="api_key" class="form-control bg-white font-monospace small" readonly value="<?= htmlspecialchars($user['api_key'] ?: '') ?>">
                                <button class="btn btn-outline-secondary btn-sm font-monospace" type="button" onclick="navigator.clipboard.writeText(document.getElementById('api_key').value); alert('API Key copied to clipboard!');">Copy</button>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="regenerate_api_key" id="regenerate_api_key" value="1">
                                <label class="form-check-label small text-muted" for="regenerate_api_key">
                                    Regenerate secure API key on save
                                </label>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 fw-semibold">Save Changes</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Local Bootstrap JS -->
    <script src="../assets/js/bootstrap.min.js?v=3"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const passwordInput = document.getElementById('password');
            const toggleButton = document.getElementById('togglePassword');
            
            if (toggleButton && passwordInput) {
                toggleButton.addEventListener('click', function () {
                    const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                    passwordInput.setAttribute('type', type);
                    toggleButton.textContent = type === 'password' ? 'Show' : 'Hide';
                });
            }
        });
    </script>
</body>
</html>
