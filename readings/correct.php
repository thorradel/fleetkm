<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

// Restricted to Admin and Manager
if (!is_admin() && !is_manager()) {
    header("Location: ../dashboard.php");
    exit;
}

require_once __DIR__ . '/../config/database.php';

// Validate ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: history.php");
    exit;
}
$reading_id = (int)$_GET['id'];

// Fetch the reading details
$stmt = $pdo->prepare("
    SELECT mr.*, 
           v.plate, v.current_mileage AS vehicle_current_mileage,
           vm.brand, vm.model_name,
           u.username AS agent_name
    FROM mileage_readings mr
    JOIN vehicles v ON mr.vehicle_id = v.id
    JOIN vehicle_models vm ON v.model_id = vm.id
    JOIN users u ON mr.agent_id = u.id
    WHERE mr.id = :id
");
$stmt->execute([':id' => $reading_id]);
$reading = $stmt->fetch();

if (!$reading) {
    header("Location: history.php");
    exit;
}

$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_mileage = isset($_POST['new_mileage']) ? trim($_POST['new_mileage']) : '';
    $reason = isset($_POST['reason']) ? trim($_POST['reason']) : '';

    if (!is_numeric($new_mileage) || (int)$new_mileage < 0) {
        $error = 'The corrected mileage value must be a valid positive number.';
    } elseif (empty($reason)) {
        $error = 'You must enter a reason for the correction.';
    } else {
        $new_mileage = (int)$new_mileage;
        
        try {
            $pdo->beginTransaction();

            // 1. Keep original mileage if not already corrected
            $orig_mileage = $reading['original_mileage'];
            if ($orig_mileage === null) {
                $orig_mileage = $reading['mileage_value'];
            }

            // 2. Update the reading
            $stmt = $pdo->prepare("
                UPDATE mileage_readings 
                SET mileage_value = :new_mileage,
                    original_mileage = :orig_mileage,
                    correction_reason = :reason,
                    corrected_by = :corrected_by,
                    corrected_at = NOW()
                WHERE id = :id
            ");
            $stmt->execute([
                ':new_mileage' => $new_mileage,
                ':orig_mileage' => $orig_mileage,
                ':reason' => $reason,
                ':corrected_by' => $_SESSION['user_id'],
                ':id' => $reading_id
            ]);

            // 3. Recalculate vehicle current mileage from the latest validated reading
            $stmt = $pdo->prepare("
                SELECT mileage_value 
                FROM mileage_readings 
                WHERE vehicle_id = :vehicle_id AND status = 'validated' 
                ORDER BY reading_date DESC, id DESC 
                LIMIT 1
            ");
            $stmt->execute([':vehicle_id' => $reading['vehicle_id']]);
            $latest_mileage = $stmt->fetchColumn();

            if ($latest_mileage !== false) {
                $stmt = $pdo->prepare("UPDATE vehicles SET current_mileage = :mileage WHERE id = :vehicle_id");
                $stmt->execute([
                    ':mileage' => $latest_mileage,
                    ':vehicle_id' => $reading['vehicle_id']
                ]);
            }

            $pdo->commit();
            header("Location: history.php");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'An error occurred while saving the correction: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Correct Mileage Reading</title>
    <!-- Local Bootstrap CSS -->
    <link rel="stylesheet" href="../assets/css/bootstrap.min.css?v=2">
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
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            border: 1px solid rgba(0,0,0,0.125);
        }
        .text-monospace {
            font-family: SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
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
                        <a class="nav-link active" href="history.php">History</a>
                    </li>
                    <?php if (is_admin()): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="../users/index.php">Users</a>
                        </li>
                    <?php endif; ?>
                </ul>
                <span class="navbar-text me-3 text-dark">
                    Logged in as: <strong><?= htmlspecialchars($_SESSION['user_name']) ?></strong> (<?= ucfirst($_SESSION['user_role']) ?>)
                </span>
                <a href="../logout.php" class="btn btn-outline-danger btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container my-4" style="max-width: 600px;">

        <!-- Back link -->
        <div class="mb-3">
            <a href="history.php" class="text-decoration-none small text-muted">&larr; Back to History</a>
        </div>

        <div class="card p-4 bg-white">
            <h2 class="h4 fw-bold mb-3">Correct Mileage Reading</h2>
            <p class="text-muted small">
                Correction logs are permanently stored for audit compliance. The original value will be kept as reference.
            </p>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger py-2 px-3 small mb-3 border-0 rounded-3" role="alert">
                    <?= htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <!-- Target Reading Details -->
            <div class="bg-light p-3 rounded-3 mb-4 small border">
                <div class="row g-2">
                    <div class="col-6"><strong>Vehicle:</strong> <?= htmlspecialchars($reading['brand'] . ' ' . $reading['model_name']) ?></div>
                    <div class="col-6"><strong>Plate:</strong> <span class="text-monospace fw-bold"><?= htmlspecialchars($reading['plate']) ?></span></div>
                    <div class="col-6"><strong>Original Agent:</strong> <?= htmlspecialchars($reading['agent_name']) ?></div>
                    <div class="col-6"><strong>Logged Date:</strong> <?= date('Y-m-d H:i', strtotime($reading['reading_date'])) ?></div>
                    <div class="col-12 mt-2 pt-2 border-top">
                        <strong>Logged Value:</strong> <span class="badge bg-secondary"><?= number_format($reading['mileage_value'], 0, ',', ' ') ?> km</span>
                        <?php if ($reading['original_mileage'] !== null): ?>
                            <br><small class="text-muted">Already corrected from initial: <?= number_format($reading['original_mileage'], 0, ',', ' ') ?> km</small>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Correction Form -->
            <form method="post" action="correct.php?id=<?= $reading['id'] ?>">
                <div class="mb-3">
                    <label for="new_mileage" class="form-label small fw-semibold text-muted">New Corrected Mileage (km)</label>
                    <input type="number" name="new_mileage" id="new_mileage" class="form-control" value="<?= htmlspecialchars($reading['mileage_value']) ?>" required min="0" autofocus>
                </div>

                <div class="mb-3">
                    <label for="reason" class="form-label small fw-semibold text-muted">Reason for Correction</label>
                    <textarea name="reason" id="reason" class="form-control" rows="4" placeholder="Please specify why this correction is necessary..." required><?= htmlspecialchars($reading['correction_reason'] ?: '') ?></textarea>
                </div>

                <div class="d-flex gap-2 justify-content-end mt-4">
                    <a href="history.php" class="btn btn-outline-secondary">Cancel</a>
                    <button type="submit" class="btn btn-warning text-dark fw-bold">Apply Correction</button>
                </div>
            </form>
        </div>

    </div>

    <!-- Local Bootstrap JS -->
    <script src="../assets/js/bootstrap.min.js?v=2"></script>
</body>
</html>
