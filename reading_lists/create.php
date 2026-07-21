<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

// Restricted to Admins and Managers
if (!is_admin() && !is_manager()) {
    header("Location: ../dashboard.php");
    exit;
}

require_once __DIR__ . '/../config/database.php';

$errors = [];
$success = '';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = isset($_POST['title']) ? trim($_POST['title']) : '';
    $assigned_to_agent_id = isset($_POST['assigned_to_agent_id']) ? (int)$_POST['assigned_to_agent_id'] : 0;
    $start_date = isset($_POST['start_date']) && $_POST['start_date'] !== '' ? $_POST['start_date'] : null;
    $end_date = isset($_POST['end_date']) && $_POST['end_date'] !== '' ? $_POST['end_date'] : null;
    $selected_vehicles = isset($_POST['vehicles']) && is_array($_POST['vehicles']) ? $_POST['vehicles'] : [];

    // Validation
    if (empty($title)) {
        $errors[] = 'Checklist title is required.';
    }

    if ($assigned_to_agent_id <= 0) {
        $errors[] = 'Please assign a terrain agent.';
    }

    if (empty($selected_vehicles)) {
        $errors[] = 'You must select at least one vehicle for this reading list.';
    }

    if (empty($errors)) {
        try {
            // Begin Transaction
            $pdo->beginTransaction();

            // 1. Insert into reading_lists
            $stmt = $pdo->prepare("
                INSERT INTO reading_lists (title, start_date, end_date, assigned_to_agent_id, status)
                VALUES (:title, :start_date, :end_date, :assigned_to_agent_id, 'pending')
            ");
            $stmt->execute([
                ':title' => $title,
                ':start_date' => $start_date,
                ':end_date' => $end_date,
                ':assigned_to_agent_id' => $assigned_to_agent_id
            ]);

            $list_id = $pdo->lastInsertId();

            // 2. Insert into reading_list_vehicles
            $stmt_vehicle = $pdo->prepare("
                INSERT INTO reading_list_vehicles (reading_list_id, vehicle_id)
                VALUES (:reading_list_id, :vehicle_id)
            ");
            foreach ($selected_vehicles as $veh_id) {
                $stmt_vehicle->execute([
                    ':reading_list_id' => $list_id,
                    ':vehicle_id' => (int)$veh_id
                ]);
            }

            // 3. Log Activity
            $details = "Created reading list '{$title}' (ID: $list_id) assigned to agent ID $assigned_to_agent_id containing " . count($selected_vehicles) . " vehicles.";
            $log_stmt = $pdo->prepare("
                INSERT INTO activity_logs (user_id, action, details)
                VALUES (:user_id, :action, :details)
            ");
            $log_stmt->execute([
                ':user_id' => $_SESSION['user_id'],
                ':action' => 'Create Reading List',
                ':details' => $details
            ]);

            // Commit Transaction
            $pdo->commit();

            header("Location: index.php?msg=created");
            exit;

        } catch (PDOException $e) {
            $pdo->rollBack();
            $errors[] = 'Failed to create reading list: ' . $e->getMessage();
        }
    }
}

// Fetch active agents (role = agent and status = active)
$stmt = $pdo->prepare("SELECT id, username FROM users WHERE role = 'agent' AND status = 'active' ORDER BY username ASC");
$stmt->execute();
$agents = $stmt->fetchAll();

// Fetch departments
$stmt = $pdo->prepare("SELECT id, name FROM departments ORDER BY name ASC");
$stmt->execute();
$departments = $stmt->fetchAll();

// Fetch active vehicles with models & departments
$stmt = $pdo->prepare("
    SELECT v.*, vm.brand, vm.model_name, d.name AS department_name
    FROM vehicles v
    JOIN vehicle_models vm ON v.model_id = vm.id
    LEFT JOIN departments d ON v.department_id = d.id
    WHERE v.status = 'active'
    ORDER BY v.plate ASC
");
$stmt->execute();
$vehicles = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Create Reading List</title>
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
        .vehicle-selection-box {
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid rgba(0,0,0,0.1);
            border-radius: 6px;
            padding: 12px;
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
                        <a class="nav-link active" href="index.php">Reading Lists</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../readings/history.php">History</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../users/index.php">Users</a>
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
            <div class="col-lg-10 mx-auto">
                <div class="card p-4 bg-white">
                    <div class="d-flex justify-content-between align-items-center mb-4 border-bottom pb-2">
                        <h2 class="h4 card-title mb-0">Create Control Checklist / Tournée</h2>
                        <a href="index.php" class="btn btn-sm btn-outline-secondary">Back to Lists</a>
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

                    <form action="create.php" method="POST" id="checklistForm">
                        <div class="row g-4">
                            <!-- Left Column: Details -->
                            <div class="col-md-5">
                                <h5 class="fw-bold mb-3 small text-uppercase text-primary">Tournée Configuration</h5>
                                
                                <div class="mb-3">
                                    <label for="title" class="form-label fw-semibold small text-muted">Tournée Title *</label>
                                    <input type="text" name="title" id="title" class="form-control" required
                                           value="<?= htmlspecialchars(isset($_POST['title']) ? $_POST['title'] : '') ?>"
                                           placeholder="e.g. Tournée Hebdomadaire - Secteur Ouest">
                                </div>

                                <div class="mb-3">
                                    <label for="assigned_to_agent_id" class="form-label fw-semibold small text-muted">Assign Terrain Agent *</label>
                                    <select name="assigned_to_agent_id" id="assigned_to_agent_id" class="form-select" required>
                                        <option value="">Select Agent</option>
                                        <?php 
                                            $selected_agent = isset($_POST['assigned_to_agent_id']) ? (int)$_POST['assigned_to_agent_id'] : 0;
                                        ?>
                                        <?php foreach ($agents as $agent): ?>
                                            <option value="<?= $agent['id'] ?>" <?= $selected_agent === (int)$agent['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($agent['username']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label for="start_date" class="form-label fw-semibold small text-muted">Start Date & Time</label>
                                    <input type="datetime-local" name="start_date" id="start_date" class="form-control"
                                           value="<?= htmlspecialchars(isset($_POST['start_date']) ? $_POST['start_date'] : '') ?>">
                                </div>

                                <div class="mb-3">
                                    <label for="end_date" class="form-label fw-semibold small text-muted">Deadline Date & Time (Overdue Limit)</label>
                                    <input type="datetime-local" name="end_date" id="end_date" class="form-control"
                                           value="<?= htmlspecialchars(isset($_POST['end_date']) ? $_POST['end_date'] : '') ?>">
                                </div>
                            </div>

                            <!-- Right Column: Vehicles Selection -->
                            <div class="col-md-7">
                                <h5 class="fw-bold mb-3 small text-uppercase text-primary">Vehicles Allocation</h5>
                                
                                <!-- Mass pre-selection filters -->
                                <div class="card p-3 bg-light border-0 mb-3">
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <label class="form-label small fw-semibold text-muted mb-1">Pre-select by Department</label>
                                            <select id="massDeptSelect" class="form-select form-select-sm">
                                                <option value="">Choose Department</option>
                                                <?php foreach ($departments as $dept): ?>
                                                    <option value="<?= htmlspecialchars($dept['name']) ?>"><?= htmlspecialchars($dept['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small fw-semibold text-muted mb-1">Pre-select by Category</label>
                                            <select id="massCategorySelect" class="form-select form-select-sm">
                                                <option value="">Choose Category</option>
                                                <option value="voiture">Voiture</option>
                                                <option value="pickup">Pickup</option>
                                                <option value="camion">Camion</option>
                                                <option value="bus">Bus</option>
                                                <option value="minibus">Minibus</option>
                                                <option value="utility">Utilitaire</option>
                                                <option value="other">Autre</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="d-flex justify-content-between mt-2 pt-2 border-top">
                                        <button type="button" class="btn btn-xs btn-outline-primary py-1 px-2 small fw-semibold" id="btnCheckAll">Check All</button>
                                        <button type="button" class="btn btn-xs btn-outline-secondary py-1 px-2 small fw-semibold" id="btnUncheckAll">Uncheck All</button>
                                    </div>
                                </div>

                                <div class="vehicle-selection-box bg-white">
                                    <?php if (empty($vehicles)): ?>
                                        <p class="text-muted text-center my-3 small">No active vehicles registered.</p>
                                    <?php else: ?>
                                        <?php foreach ($vehicles as $v): ?>
                                            <div class="form-check py-2 border-bottom vehicle-item-row"
                                                 data-dept="<?= htmlspecialchars($v['department_name'] ?: '') ?>"
                                                 data-category="<?= htmlspecialchars($v['type_vehicule']) ?>">
                                                <input class="form-check-input vehicle-checkbox" type="checkbox" name="vehicles[]" 
                                                       value="<?= $v['id'] ?>" id="vehicle_<?= $v['id'] ?>"
                                                       <?= isset($_POST['vehicles']) && in_array((string)$v['id'], $_POST['vehicles']) ? 'checked' : '' ?>>
                                                <label class="form-check-label w-100" for="vehicle_<?= $v['id'] ?>">
                                                    <span class="font-monospace fw-bold text-primary small me-2"><?= htmlspecialchars($v['plate']) ?></span>
                                                    <span class="fw-semibold small me-2"><?= htmlspecialchars($v['brand'] . ' ' . $v['model_name']) ?></span>
                                                    <span class="badge bg-light text-dark border small me-1">
                                                        <?= htmlspecialchars($v['department_name'] ?: 'Unassigned') ?>
                                                    </span>
                                                    <span class="text-muted small text-capitalize">(<?= htmlspecialchars($v['type_vehicule']) ?>)</span>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 border-top pt-3">
                            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Save and Assign Checklist</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Local Bootstrap JS -->
    <script src="../assets/js/bootstrap.min.js?v=3"></script>

    <!-- Client-Side Mass Selection Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const checkboxes = document.querySelectorAll('.vehicle-checkbox');
            const massDeptSelect = document.getElementById('massDeptSelect');
            const massCategorySelect = document.getElementById('massCategorySelect');
            const btnCheckAll = document.getElementById('btnCheckAll');
            const btnUncheckAll = document.getElementById('btnUncheckAll');

            // Pre-selection by Department
            massDeptSelect.addEventListener('change', function () {
                const targetDept = this.value;
                if (!targetDept) return;

                document.querySelectorAll('.vehicle-item-row').forEach(row => {
                    const rowDept = row.getAttribute('data-dept');
                    const checkbox = row.querySelector('.vehicle-checkbox');
                    if (rowDept === targetDept) {
                        checkbox.checked = true;
                    }
                });
                this.value = ''; // Reset select
            });

            // Pre-selection by Category
            massCategorySelect.addEventListener('change', function () {
                const targetCat = this.value;
                if (!targetCat) return;

                document.querySelectorAll('.vehicle-item-row').forEach(row => {
                    const rowCat = row.getAttribute('data-category');
                    const checkbox = row.querySelector('.vehicle-checkbox');
                    if (rowCat === targetCat) {
                        checkbox.checked = true;
                    }
                });
                this.value = ''; // Reset select
            });

            // Check All
            btnCheckAll.addEventListener('click', function () {
                checkboxes.forEach(cb => cb.checked = true);
            });

            // Uncheck All
            btnUncheckAll.addEventListener('click', function () {
                checkboxes.forEach(cb => cb.checked = false);
            });
        });
    </script>
</body>
</html>
