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

// Retrieve Vehicle ID from GET
$vehicle_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($vehicle_id <= 0) {
    header("Location: index.php");
    exit;
}

// Fetch existing vehicle details
$stmt = $pdo->prepare("
    SELECT v.*, vm.brand, vm.model_name 
    FROM vehicles v 
    JOIN vehicle_models vm ON v.model_id = vm.id 
    WHERE v.id = :id
");
$stmt->execute([':id' => $vehicle_id]);
$vehicle = $stmt->fetch();

if (!$vehicle) {
    header("Location: index.php");
    exit;
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $plate = isset($_POST['plate']) ? trim($_POST['plate']) : '';
    $vin = isset($_POST['vin']) ? trim($_POST['vin']) : '';
    $model_id = isset($_POST['model_id']) ? (int)$_POST['model_id'] : 0;
    $type_vehicule = isset($_POST['type_vehicule']) ? $_POST['type_vehicule'] : 'voiture';
    $department_id = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? (int)$_POST['department_id'] : null;
    $dummy_driver = isset($_POST['dummy_driver']) ? trim($_POST['dummy_driver']) : '';
    $ownership_type = isset($_POST['ownership_type']) ? $_POST['ownership_type'] : 'entreprise';
    $status = isset($_POST['status']) ? $_POST['status'] : 'active';
    $service_start_date = isset($_POST['service_start_date']) && $_POST['service_start_date'] !== '' ? $_POST['service_start_date'] : null;

    // Server-side validation
    if (empty($plate)) {
        $errors[] = 'License plate is required.';
    }

    if ($model_id <= 0) {
        $errors[] = 'Please select a valid vehicle model.';
    }

    if (!in_array($type_vehicule, ['voiture', 'pickup', 'camion', 'bus', 'minibus', 'utility', 'other'])) {
        $errors[] = 'Invalid vehicle category selected.';
    }

    if (!in_array($ownership_type, ['entreprise', 'location'])) {
        $errors[] = 'Invalid ownership type selected.';
    }

    if (!in_array($status, ['active', 'inactive'])) {
        $errors[] = 'Invalid status selected.';
    }

    // Plate normalization and uniqueness check
    if (empty($errors)) {
        // Normalize plate: remove spaces, hyphens, and convert to uppercase
        $plate_normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $plate));
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM vehicles WHERE plate_normalized = :plate_normalized AND id != :id");
        $stmt->execute([':plate_normalized' => $plate_normalized, ':id' => $vehicle_id]);
        if ($stmt->fetchColumn() > 0) {
            $errors[] = 'A vehicle with this license plate already exists.';
        }
    }

    if (empty($errors)) {
        // Track changes for activity logs
        $changes = [];
        if ($plate !== $vehicle['plate']) $changes[] = "plate: '{$vehicle['plate']}' -> '$plate'";
        if ($vin !== $vehicle['vin']) $changes[] = "vin: '{$vehicle['vin']}' -> '$vin'";
        if ($model_id !== (int)$vehicle['model_id']) {
            // Fetch names for logging
            $m_stmt = $pdo->prepare("SELECT brand, model_name FROM vehicle_models WHERE id = :id");
            $m_stmt->execute([':id' => $model_id]);
            $new_model = $m_stmt->fetch();
            $new_model_name = $new_model ? "{$new_model['brand']} {$new_model['model_name']}" : "ID $model_id";
            $old_model_name = "{$vehicle['brand']} {$vehicle['model_name']}";
            $changes[] = "model: '$old_model_name' -> '$new_model_name'";
        }
        if ($type_vehicule !== $vehicle['type_vehicule']) $changes[] = "category: '{$vehicle['type_vehicule']}' -> '$type_vehicule'";
        if ($department_id !== ($vehicle['department_id'] !== null ? (int)$vehicle['department_id'] : null)) {
            $changes[] = "department_id: " . ($vehicle['department_id'] ?: 'None') . " -> " . ($department_id ?: 'None');
        }
        if ($dummy_driver !== $vehicle['dummy_driver']) $changes[] = "dummy_driver: '{$vehicle['dummy_driver']}' -> '$dummy_driver'";
        if ($ownership_type !== $vehicle['ownership_type']) $changes[] = "ownership_type: '{$vehicle['ownership_type']}' -> '$ownership_type'";
        if ($status !== $vehicle['status']) $changes[] = "status: '{$vehicle['status']}' -> '$status'";
        if ($service_start_date !== $vehicle['service_start_date']) $changes[] = "service_start_date: '{$vehicle['service_start_date']}' -> '$service_start_date'";

        // Update database
        $stmt = $pdo->prepare("
            UPDATE vehicles 
            SET plate = :plate, 
                plate_normalized = :plate_normalized, 
                vin = :vin, 
                model_id = :model_id, 
                type_vehicule = :type_vehicule, 
                department_id = :department_id, 
                dummy_driver = :dummy_driver, 
                ownership_type = :ownership_type, 
                service_start_date = :service_start_date, 
                status = :status
            WHERE id = :id
        ");

        $params = [
            ':plate' => $plate,
            ':plate_normalized' => $plate_normalized,
            ':vin' => !empty($vin) ? $vin : null,
            ':model_id' => $model_id,
            ':type_vehicule' => $type_vehicule,
            ':department_id' => $department_id,
            ':dummy_driver' => !empty($dummy_driver) ? $dummy_driver : null,
            ':ownership_type' => $ownership_type,
            ':service_start_date' => $service_start_date,
            ':status' => $status,
            ':id' => $vehicle_id
        ];

        try {
            if ($stmt->execute($params)) {
                if (!empty($changes)) {
                    $details = "Updated vehicle '{$vehicle['plate']}' (ID: $vehicle_id). Changes: " . implode(', ', $changes);
                    $log_stmt = $pdo->prepare("
                        INSERT INTO activity_logs (user_id, action, details)
                        VALUES (:user_id, :action, :details)
                    ");
                    $log_stmt->execute([
                        ':user_id' => $_SESSION['user_id'],
                        ':action' => 'Edit Vehicle',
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

// Fetch vehicle models for dropdown
$stmt = $pdo->prepare("SELECT id, brand, model_name FROM vehicle_models ORDER BY brand ASC, model_name ASC");
$stmt->execute();
$models = $stmt->fetchAll();

// Fetch departments for dropdown
$stmt = $pdo->prepare("SELECT id, name FROM departments ORDER BY name ASC");
$stmt->execute();
$departments = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Edit Vehicle</title>
    <!-- Local Bootstrap CSS -->
    <link class="bootstrap-css" rel="stylesheet" href="../assets/css/bootstrap.min.css?v=2">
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
                        <a class="nav-link active" href="index.php">Vehicles</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../reading_lists/index.php">Reading Lists</a>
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
            <div class="col-md-8 mx-auto">
                <div class="card p-4 bg-white">
                    <div class="d-flex justify-content-between align-items-center mb-4 border-bottom pb-2">
                        <h2 class="h4 card-title mb-0">Edit Vehicle Details</h2>
                        <a href="index.php" class="btn btn-sm btn-outline-secondary">Back to Registry</a>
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

                    <form action="edit.php?id=<?= $vehicle['id'] ?>" method="POST">
                        <div class="row">
                            <!-- Left Column -->
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="plate" class="form-label fw-semibold small text-muted">License Plate *</label>
                                    <input type="text" name="plate" id="plate" class="form-control" required 
                                           value="<?= htmlspecialchars(isset($_POST['plate']) ? $_POST['plate'] : $vehicle['plate']) ?>"
                                           placeholder="e.g. AA-123-AA">
                                </div>

                                <div class="mb-3">
                                    <label for="vin" class="form-label fw-semibold small text-muted">VIN (Vehicle Identification Number)</label>
                                    <input type="text" name="vin" id="vin" class="form-control"
                                           value="<?= htmlspecialchars(isset($_POST['vin']) ? $_POST['vin'] : ($vehicle['vin'] ?: '')) ?>"
                                           placeholder="Enter VIN code">
                                </div>

                                <div class="mb-3">
                                    <label for="model_id" class="form-label fw-semibold small text-muted">Brand & Model *</label>
                                    <select name="model_id" id="model_id" class="form-select" required>
                                        <option value="">Select Brand & Model</option>
                                        <?php 
                                            $current_model = isset($_POST['model_id']) ? (int)$_POST['model_id'] : (int)$vehicle['model_id'];
                                        ?>
                                        <?php foreach ($models as $m): ?>
                                            <option value="<?= $m['id'] ?>" <?= $current_model === (int)$m['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($m['brand'] . ' ' . $m['model_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label for="type_vehicule" class="form-label fw-semibold small text-muted">Category *</label>
                                    <select name="type_vehicule" id="type_vehicule" class="form-select" required>
                                        <?php 
                                            $current_cat = isset($_POST['type_vehicule']) ? $_POST['type_vehicule'] : $vehicle['type_vehicule'];
                                        ?>
                                        <option value="voiture" <?= $current_cat === 'voiture' ? 'selected' : '' ?>>Voiture (Car)</option>
                                        <option value="pickup" <?= $current_cat === 'pickup' ? 'selected' : '' ?>>Pickup</option>
                                        <option value="camion" <?= $current_cat === 'camion' ? 'selected' : '' ?>>Camion (Truck)</option>
                                        <option value="bus" <?= $current_cat === 'bus' ? 'selected' : '' ?>>Bus</option>
                                        <option value="minibus" <?= $current_cat === 'minibus' ? 'selected' : '' ?>>Minibus</option>
                                        <option value="utility" <?= $current_cat === 'utility' ? 'selected' : '' ?>>Utilitaire (Utility)</option>
                                        <option value="other" <?= $current_cat === 'other' ? 'selected' : '' ?>>Autre (Other)</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label for="department_id" class="form-label fw-semibold small text-muted">Department</label>
                                    <select name="department_id" id="department_id" class="form-select">
                                        <option value="">None / Unassigned</option>
                                        <?php 
                                            $current_dept = isset($_POST['department_id']) ? $_POST['department_id'] : $vehicle['department_id']; 
                                        ?>
                                        <?php foreach ($departments as $dept): ?>
                                            <option value="<?= $dept['id'] ?>" <?= (int)$current_dept === (int)$dept['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($dept['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- Right Column -->
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="current_mileage" class="form-label fw-semibold small text-muted">Current Mileage (km) <span class="text-danger fw-bold">* Read-Only *</span></label>
                                    <input type="text" id="current_mileage" class="form-control bg-light" disabled readonly
                                           value="<?= htmlspecialchars($vehicle['current_mileage']) ?> km" 
                                           title="Mileage must be updated via odometer readings creation only.">
                                    <span class="text-muted small d-block mt-1">Mileage is managed strictly via mileage logs (Section 5).</span>
                                </div>

                                <div class="mb-3">
                                    <label for="dummy_driver" class="form-label fw-semibold small text-muted">Dummy Driver (Conducteur Fictif)</label>
                                    <input type="text" name="dummy_driver" id="dummy_driver" class="form-control"
                                           value="<?= htmlspecialchars(isset($_POST['dummy_driver']) ? $_POST['dummy_driver'] : ($vehicle['dummy_driver'] ?: '')) ?>"
                                           placeholder="e.g. Jean Dupont">
                                </div>

                                <div class="mb-3">
                                    <label for="ownership_type" class="form-label fw-semibold small text-muted">Ownership Type *</label>
                                    <select name="ownership_type" id="ownership_type" class="form-select" required>
                                        <?php 
                                            $current_own = isset($_POST['ownership_type']) ? $_POST['ownership_type'] : $vehicle['ownership_type'];
                                        ?>
                                        <option value="entreprise" <?= $current_own === 'entreprise' ? 'selected' : '' ?>>Entreprise (Company)</option>
                                        <option value="location" <?= $current_own === 'location' ? 'selected' : '' ?>>Location (Rental)</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label for="status" class="form-label fw-semibold small text-muted">Status *</label>
                                    <select name="status" id="status" class="form-select" required>
                                        <?php 
                                            $current_status = isset($_POST['status']) ? $_POST['status'] : $vehicle['status'];
                                        ?>
                                        <option value="active" <?= $current_status === 'active' ? 'selected' : '' ?>>Actif (Active)</option>
                                        <option value="inactive" <?= $current_status === 'inactive' ? 'selected' : '' ?>>Inactif (Inactive)</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label for="service_start_date" class="form-label fw-semibold small text-muted">Service Start Date (Mise en service)</label>
                                    <input type="date" name="service_start_date" id="service_start_date" class="form-control"
                                           value="<?= htmlspecialchars(isset($_POST['service_start_date']) ? $_POST['service_start_date'] : ($vehicle['service_start_date'] ?: '')) ?>">
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 border-top pt-3">
                            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Save Vehicle Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Local Bootstrap JS -->
    <script src="../assets/js/bootstrap.min.js?v=2"></script>
</body>
</html>
