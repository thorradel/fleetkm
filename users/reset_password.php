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

$user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($user_id <= 0) {
    header("Location: index.php");
    exit;
}

// Fetch user details
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$stmt->execute([':id' => $user_id]);
$user = $stmt->fetch();

if (!$user) {
    header("Location: index.php");
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $confirm_password = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }

    if ($password !== $confirm_password) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare("UPDATE users SET password_hash = :password_hash WHERE id = :id");
        try {
            if ($stmt->execute([':password_hash' => $password_hash, ':id' => $user_id])) {
                if ($user_id === (int)$_SESSION['user_id']) {
                    $_SESSION['user_hash'] = $password_hash;
                }
                // Log action
                $details = "Reset password for user '{$user['username']}' (ID: $user_id).";
                $log_stmt = $pdo->prepare("
                    INSERT INTO activity_logs (user_id, action, details)
                    VALUES (:user_id, :action, :details)
                ");
                $log_stmt->execute([
                    ':user_id' => $_SESSION['user_id'],
                    ':action' => 'Reset User Password',
                    ':details' => $details
                ]);

                header("Location: index.php?msg=pwd_reset");
                exit;
            } else {
                $errors[] = 'Failed to reset password.';
            }
        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Reset Password</title>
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
                        <h2 class="h4 card-title mb-0">Reset Password</h2>
                        <a href="index.php" class="btn btn-sm btn-outline-secondary">Back to Users</a>
                    </div>

                    <div class="alert alert-info py-2 small">
                        Resetting password for user: <strong><?= htmlspecialchars($user['username']) ?></strong>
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

                    <form action="reset_password.php?id=<?= $user['id'] ?>" method="POST">
                        <div class="mb-3">
                            <label for="password" class="form-label fw-semibold small text-muted">New Password *</label>
                            <div class="input-group">
                                <input type="password" name="password" id="password" class="form-control" required placeholder="Enter new password">
                                <button class="btn btn-outline-secondary" type="button" id="togglePassword">Show</button>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="confirm_password" class="form-label fw-semibold small text-muted">Confirm New Password *</label>
                            <input type="password" name="confirm_password" id="confirm_password" class="form-control" required placeholder="Confirm new password">
                        </div>

                        <button type="submit" class="btn btn-primary w-100 fw-semibold py-2">Reset Password</button>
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
            const confirmPasswordInput = document.getElementById('confirm_password');
            const toggleButton = document.getElementById('togglePassword');
            
            if (toggleButton && passwordInput) {
                toggleButton.addEventListener('click', function () {
                    const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                    passwordInput.setAttribute('type', type);
                    confirmPasswordInput.setAttribute('type', type);
                    toggleButton.textContent = type === 'password' ? 'Show' : 'Hide';
                });
            }
        });
    </script>
</body>
</html>
