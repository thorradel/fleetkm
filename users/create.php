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

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $role = isset($_POST['role']) ? $_POST['role'] : 'agent';
    $department_id = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? (int)$_POST['department_id'] : null;
    $status = isset($_POST['status']) ? $_POST['status'] : 'active';

    // Server-side validation
    if (strlen($username) < 3 || strlen($username) > 50) {
        $errors[] = 'Username must be between 3 and 50 characters.';
    } elseif (!preg_match('/^[a-zA-Z0-9_-]+$/', $username)) {
        $errors[] = 'Username can only contain alphanumeric characters, hyphens, and underscores.';
    }

    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email address format.';
    }

    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }

    if (!in_array($role, ['admin', 'manager', 'agent'])) {
        $errors[] = 'Invalid role selected.';
    }

    if (!in_array($status, ['active', 'suspended'])) {
        $errors[] = 'Invalid status selected.';
    }

    // Check if username already exists
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = :username");
        $stmt->execute([':username' => $username]);
        if ($stmt->fetchColumn() > 0) {
            $errors[] = 'Username already exists.';
        }
    }

    // Insert user into database
    if (empty($errors)) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $api_key = bin2hex(openssl_random_pseudo_bytes(32));

        $stmt = $pdo->prepare("
            INSERT INTO users (username, email, password_hash, role, status, department_id, api_key)
            VALUES (:username, :email, :password_hash, :role, :status, :department_id, :api_key)
        ");
        
        $params = [
            ':username' => $username,
            ':email' => !empty($email) ? $email : null,
            ':password_hash' => $password_hash,
            ':role' => $role,
            ':status' => $status,
            ':department_id' => $department_id,
            ':api_key' => $api_key
        ];
        
        try {
            if ($stmt->execute($params)) {
                header("Location: index.php?msg=created");
                exit;
            } else {
                $errors[] = 'Database insertion failed.';
            }
        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

// Fetch departments for dropdown
$stmt = $pdo->prepare("SELECT * FROM departments ORDER BY name ASC");
$stmt->execute();
$departments = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Create User</title>
    <!-- Local Bootstrap CSS -->
    <link rel="stylesheet" href="../assets/css/bootstrap.min.css?v=3">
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
                        <h2 class="h4 card-title mb-0">Create New User</h2>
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

                    <form action="create.php" method="POST">
                        <div class="mb-3">
                            <label for="username" class="form-label fw-semibold small text-muted">Username *</label>
                            <input type="text" name="username" id="username" class="form-control" required 
                                   value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>"
                                   placeholder="Enter username (alphanumeric, hyphens, underscores)">
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label fw-semibold small text-muted">Email Address</label>
                            <input type="email" name="email" id="email" class="form-control"
                                   value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>"
                                   placeholder="Enter email (optional)">
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label fw-semibold small text-muted">Password *</label>
                            <div class="input-group">
                                <input type="password" name="password" id="password" class="form-control" required
                                       placeholder="Enter password (min 6 characters)">
                                <button class="btn btn-outline-secondary" type="button" id="togglePassword">Show</button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="role" class="form-label fw-semibold small text-muted">Role *</label>
                            <select name="role" id="role" class="form-select" required>
                                <option value="agent" <?= isset($_POST['role']) && $_POST['role'] === 'agent' ? 'selected' : '' ?>>Agent</option>
                                <option value="manager" <?= isset($_POST['role']) && $_POST['role'] === 'manager' ? 'selected' : '' ?>>Manager</option>
                                <option value="admin" <?= isset($_POST['role']) && $_POST['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="department_id" class="form-label fw-semibold small text-muted">Department</label>
                            <select name="department_id" id="department_id" class="form-select">
                                <option value="">None / Unassigned</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= $dept['id'] ?>" <?= isset($_POST['department_id']) && (int)$_POST['department_id'] === (int)$dept['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($dept['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label for="status" class="form-label fw-semibold small text-muted">Status *</label>
                            <select name="status" id="status" class="form-select" required>
                                <option value="active" <?= isset($_POST['status']) && $_POST['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="suspended" <?= isset($_POST['status']) && $_POST['status'] === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 fw-semibold">Create Account</button>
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
