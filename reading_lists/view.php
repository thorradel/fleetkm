<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

// Validate ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php");
    exit;
}
$list_id = (int)$_GET['id'];

// Fetch checklist information
$stmt = $pdo->prepare("
    SELECT rl.*, u.username AS agent_name
    FROM reading_lists rl
    LEFT JOIN users u ON rl.assigned_to_agent_id = u.id
    WHERE rl.id = :id
");
$stmt->execute([':id' => $list_id]);
$list = $stmt->fetch();

if (!$list) {
    header("Location: index.php");
    exit;
}

// Security: Agent can only view their own assigned checklist
if (is_agent() && (int)$list['assigned_to_agent_id'] !== (int)$_SESSION['user_id']) {
    header("Location: index.php");
    exit;
}

// Fetch vehicles in this checklist with their readings and alerts
$stmt = $pdo->prepare("
    SELECT v.*, vm.brand, vm.model_name, d.name AS department_name,
           mr.id AS reading_id, mr.mileage_value, mr.reading_date, mr.status AS reading_status,
           (SELECT COUNT(*) FROM alerts a WHERE a.vehicle_id = v.id AND a.resolved = 0) AS active_alerts_count
    FROM reading_list_vehicles rlv
    JOIN vehicles v ON rlv.vehicle_id = v.id
    JOIN vehicle_models vm ON v.model_id = vm.id
    LEFT JOIN departments d ON v.department_id = d.id
    LEFT JOIN mileage_readings mr ON mr.reading_list_id = rlv.reading_list_id AND mr.vehicle_id = v.id
    WHERE rlv.reading_list_id = :list_id
    ORDER BY v.plate ASC
");
$stmt->execute([':list_id' => $list_id]);
$vehicles = $stmt->fetchAll();

// Calculate counts for stats and progress
$total_count = count($vehicles);
$completed_count = 0;
$anomalies_count = 0;
$unavailable_count = 0;
$overdue_count = 0;
$pending_count = 0;

$now = time();
$deadline_passed = $list['end_date'] && strtotime($list['end_date']) < $now;

$classified_vehicles = [];
foreach ($vehicles as $v) {
    $status = 'pending'; // default
    
    if ($v['status'] === 'maintenance' || $v['status'] === 'inactive') {
        $status = 'unavailable';
        $unavailable_count++;
    } elseif ($v['reading_id'] && $v['reading_status'] === 'validated' && (int)$v['active_alerts_count'] === 0) {
        $status = 'completed';
        $completed_count++;
    } elseif ((int)$v['active_alerts_count'] > 0 || $v['reading_status'] === 'rejected') {
        $status = 'anomaly';
        $anomalies_count++;
    } elseif (!$v['reading_id'] && $deadline_passed) {
        $status = 'overdue';
        $overdue_count++;
    } else {
        $status = 'pending';
        $pending_count++;
    }
    
    $v['calculated_status'] = $status;
    $classified_vehicles[] = $v;
}

$progress_pct = $total_count > 0 ? round(($completed_count / $total_count) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Checklist Details</title>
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
        .stat-card {
            border-radius: 6px;
            text-align: center;
            padding: 15px;
        }
        .progress {
            height: 12px;
            border-radius: 6px;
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

    <div class="container my-4">

        <!-- Back Link & Header -->
        <div class="mb-3">
            <a href="index.php" class="text-decoration-none small text-muted">&larr; Back to Reading Lists</a>
        </div>

        <div class="card p-4 bg-white mb-4">
            <div class="row align-items-center g-3">
                <div class="col-md-8">
                    <h1 class="h3 fw-bold mb-1"><?= htmlspecialchars($list['title']) ?></h1>
                    <p class="text-muted small mb-0">
                        Assigned Agent: <strong><?= htmlspecialchars($list['agent_name'] ?: 'Unassigned') ?></strong> 
                        &bull; Start: <?= date('Y-m-d H:i', strtotime($list['start_date'])) ?> 
                        &bull; Deadline: <?= date('Y-m-d H:i', strtotime($list['end_date'])) ?>
                    </p>
                </div>
                <div class="col-md-4 text-md-end">
                    <?php if ($list['status'] === 'completed'): ?>
                        <span class="badge bg-success fs-6 py-2 px-3">Completed</span>
                    <?php elseif ($deadline_passed): ?>
                        <span class="badge bg-danger fs-6 py-2 px-3">Overdue</span>
                    <?php else: ?>
                        <span class="badge bg-warning text-dark fs-6 py-2 px-3">In Progress</span>
                    <?php endif; ?>
                </div>
            </div>

            <hr class="my-3">

            <!-- Progress Bar -->
            <div class="mb-2 d-flex justify-content-between align-items-center small fw-bold">
                <span>Checklist Progression</span>
                <span><?= $completed_count ?> / <?= $total_count ?> Vehicles Verified (<?= $progress_pct ?>%)</span>
            </div>
            <div class="progress mb-2">
                <div class="progress-bar <?= $progress_pct === 100 ? 'bg-success' : 'bg-primary' ?>" role="progressbar" style="width: <?= $progress_pct ?>%;" aria-valuenow="<?= $progress_pct ?>" aria-valuemin="0" aria-valuemax="100"></div>
            </div>
        </div>

        <!-- Stat Widgets -->
        <div class="row g-3 mb-4">
            <div class="col-md-2 col-6">
                <div class="stat-card bg-primary-subtle text-primary border border-primary">
                    <h3 class="fw-bold mb-0"><?= $total_count ?></h3>
                    <small class="small">Total Vehicles</small>
                </div>
            </div>
            <div class="col-md-2 col-6">
                <div class="stat-card bg-success-subtle text-success border border-success">
                    <h3 class="fw-bold mb-0"><?= $completed_count ?></h3>
                    <small class="small">Relevés</small>
                </div>
            </div>
            <div class="col-md-2 col-6">
                <div class="stat-card bg-info-subtle text-info-emphasis border border-info">
                    <h3 class="fw-bold mb-0"><?= $pending_count ?></h3>
                    <small class="small">À Relever</small>
                </div>
            </div>
            <div class="col-md-2 col-6">
                <div class="stat-card bg-danger-subtle text-danger border border-danger">
                    <h3 class="fw-bold mb-0"><?= $anomalies_count ?></h3>
                    <small class="small">Anomalies</small>
                </div>
            </div>
            <div class="col-md-2 col-6">
                <div class="stat-card bg-warning-subtle text-warning-emphasis border border-warning">
                    <h3 class="fw-bold mb-0"><?= $overdue_count ?></h3>
                    <small class="small">En Retard</small>
                </div>
            </div>
            <div class="col-md-2 col-6">
                <div class="stat-card bg-secondary-subtle text-secondary border border-secondary">
                    <h3 class="fw-bold mb-0"><?= $unavailable_count ?></h3>
                    <small class="small">Indisponibles</small>
                </div>
            </div>
        </div>

        <!-- Vehicle Details Table -->
        <div class="card p-4 bg-white">
            <h5 class="fw-bold mb-3 text-dark">Vehicles Status Audit</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Plate</th>
                            <th>Brand & Model</th>
                            <th>Department</th>
                            <th>Checklist Status</th>
                            <th>Logged Mileage</th>
                            <th>Reading Date</th>
                            <?php if (is_agent() && $list['status'] !== 'completed'): ?>
                                <th class="text-end">Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($classified_vehicles as $v): ?>
                            <?php
                                // Assign text and colors depending on status
                                $status_badge = '';
                                if ($v['calculated_status'] === 'completed') {
                                    $status_badge = '<span class="badge bg-success-subtle text-success border border-success">Relevé</span>';
                                } elseif ($v['calculated_status'] === 'anomaly') {
                                    $status_badge = '<span class="badge bg-danger-subtle text-danger border border-danger">Anomalie détectée</span>';
                                } elseif ($v['calculated_status'] === 'unavailable') {
                                    $status_badge = '<span class="badge bg-secondary-subtle text-secondary border border-secondary">Indisponible</span>';
                                } elseif ($v['calculated_status'] === 'overdue') {
                                    $status_badge = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning">En retard</span>';
                                } else {
                                    $status_badge = '<span class="badge bg-info-subtle text-info-emphasis border border-info">À relever</span>';
                                }
                            ?>
                            <tr>
                                <td class="font-monospace fw-bold text-primary"><?= htmlspecialchars($v['plate']) ?></td>
                                <td><?= htmlspecialchars($v['brand'] . ' ' . $v['model_name']) ?></td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        <?= htmlspecialchars($v['department_name'] ?: 'Unassigned') ?>
                                    </span>
                                </td>
                                <td>
                                    <?= $status_badge ?>
                                    <?php if ($v['active_alerts_count'] > 0): ?>
                                        <span class="badge bg-danger text-white ms-1" title="Unresolved active alerts reported.">Alert (<?= $v['active_alerts_count'] ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold">
                                    <?= $v['mileage_value'] ? number_format($v['mileage_value'], 0, ',', ' ') . ' km' : '<span class="text-muted small">None</span>' ?>
                                </td>
                                <td class="small text-muted">
                                    <?= $v['reading_date'] ? date('Y-m-d H:i', strtotime($v['reading_date'])) : '<span class="text-muted small">None</span>' ?>
                                </td>
                                <?php if (is_agent() && $list['status'] !== 'completed'): ?>
                                    <td class="text-end">
                                        <?php if ($v['calculated_status'] === 'pending' || $v['calculated_status'] === 'overdue' || $v['calculated_status'] === 'anomaly'): ?>
                                            <a href="../readings/create.php?list_id=<?= $list['id'] ?>&vehicle_id=<?= $v['id'] ?>" class="btn btn-sm btn-primary">Enter Mileage</a>
                                        <?php else: ?>
                                            <button class="btn btn-sm btn-outline-secondary" disabled>Done</button>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- Local Bootstrap JS -->
    <script src="../assets/js/bootstrap.min.js?v=2"></script>
</body>
</html>
