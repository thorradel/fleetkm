<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

$errors = [];
$success = '';

// 1. RESOLVE VEHICLE & CHECKLIST
$vehicle_id = isset($_GET['vehicle_id']) ? (int)$_GET['vehicle_id'] : 0;
$list_id = isset($_GET['list_id']) ? (int)$_GET['list_id'] : 0;

$vehicle = null;
$list = null;

if ($vehicle_id > 0) {
    // Fetch vehicle details
    $stmt = $pdo->prepare("
        SELECT v.*, vm.brand, vm.model_name, d.name AS department_name
        FROM vehicles v
        JOIN vehicle_models vm ON v.model_id = vm.id
        LEFT JOIN departments d ON v.department_id = d.id
        WHERE v.id = :id
    ");
    $stmt->execute([':id' => $vehicle_id]);
    $vehicle = $stmt->fetch();
}

if ($list_id > 0) {
    // Fetch reading list
    $stmt = $pdo->prepare("SELECT * FROM reading_lists WHERE id = :id");
    $stmt->execute([':id' => $list_id]);
    $list = $stmt->fetch();
}

// 2. SEARCH ENGINE FOR DIRECT PLATES
$search_query = isset($_POST['search_query']) ? trim($_POST['search_query']) : '';
$search_results = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['search_vehicle'])) {
    if (!empty($search_query)) {
        $stmt = $pdo->prepare("
            SELECT v.*, vm.brand, vm.model_name
            FROM vehicles v
            JOIN vehicle_models vm ON v.model_id = vm.id
            WHERE v.plate LIKE :query OR vm.brand LIKE :query OR vm.model_name LIKE :query
            LIMIT 10
        ");
        $stmt->execute([':query' => "%$search_query%"]);
        $search_results = $stmt->fetchAll();
    }
}

// 3. FORM SUBMISSION PROCESSOR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_reading'])) {
    $v_id = (int)$_POST['vehicle_id'];
    $l_id = isset($_POST['list_id']) ? (int)$_POST['list_id'] : null;
    $mileage_value = isset($_POST['mileage_value']) ? (int)$_POST['mileage_value'] : 0;
    $reading_date = isset($_POST['reading_date']) ? $_POST['reading_date'] : date('Y-m-d H:i:s');
    $comment = isset($_POST['comment']) ? trim($_POST['comment']) : '';
    $vehicle_status = isset($_POST['vehicle_status']) ? $_POST['vehicle_status'] : 'active';
    $input_mode = isset($_POST['input_mode']) ? $_POST['input_mode'] : ($l_id ? 'list' : 'manual');

    // Fetch the target vehicle's current mileage to validate
    $stmt = $pdo->prepare("SELECT * FROM vehicles WHERE id = :id");
    $stmt->execute([':id' => $v_id]);
    $target_vehicle = $stmt->fetch();

    if (!$target_vehicle) {
        $errors[] = 'Vehicle not found.';
    } else {
        $current_mileage = (int)$target_vehicle['current_mileage'];
        
        // Validation rules
        if ($mileage_value <= 0) {
            $errors[] = 'Odometer mileage must be a positive number.';
        }
        
        if ($mileage_value < $current_mileage) {
            $errors[] = "New mileage ({$mileage_value} km) cannot be lower than the last recorded mileage ({$current_mileage} km).";
        }

        // Mileage gap check
        $gap = $mileage_value - $current_mileage;
        if ($gap > 1000 && empty($comment)) {
            $errors[] = "An important mileage gap of {$gap} km was detected. You MUST provide an explanatory note in the comment section.";
        }

        // File upload handling (Photo)
        $photo_path = null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = '../uploads/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
            $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];
            
            if (in_array($file_ext, $allowed_exts)) {
                $file_name = uniqid('reading_', true) . '.' . $file_ext;
                $dest_path = $upload_dir . $file_name;
                if (move_uploaded_file($_FILES['photo']['tmp_name'], $dest_path)) {
                    $photo_path = 'uploads/' . $file_name;
                } else {
                    $errors[] = 'Failed to save uploaded photo.';
                }
            } else {
                $errors[] = 'Invalid photo format. Only JPG, PNG, and WEBP are allowed.';
            }
        }

        // Save entry if no errors
        if (empty($errors)) {
            $pdo->beginTransaction();
            try {
                // 1. Insert Mileage Reading
                $stmt = $pdo->prepare("
                    INSERT INTO mileage_readings (vehicle_id, previous_mileage, reading_list_id, agent_id, mileage_value, input_mode, comment, photo_path, reading_date, status)
                    VALUES (:vehicle_id, :previous_mileage, :reading_list_id, :agent_id, :mileage_value, :input_mode, :comment, :photo_path, :reading_date, 'validated')
                ");
                $stmt->execute([
                    ':vehicle_id' => $v_id,
                    ':previous_mileage' => $current_mileage,
                    ':reading_list_id' => $l_id > 0 ? $l_id : null,
                    ':agent_id' => $_SESSION['user_id'],
                    ':mileage_value' => $mileage_value,
                    ':input_mode' => $input_mode,
                    ':comment' => $comment,
                    ':photo_path' => $photo_path,
                    ':reading_date' => $reading_date
                ]);

                // 2. Update Vehicle Odometer and Status
                $stmt = $pdo->prepare("
                    UPDATE vehicles 
                    SET current_mileage = :mileage, last_reading_date = :date, status = :status
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':mileage' => $mileage_value,
                    ':date' => $reading_date,
                    ':status' => $vehicle_status,
                    ':id' => $v_id
                ]);

                // 3. Resolve Reading List completion rate
                if ($l_id > 0) {
                    // Count total vehicles in checklist
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM reading_list_vehicles WHERE reading_list_id = :list_id");
                    $stmt->execute([':list_id' => $l_id]);
                    $total_vehicles_in_list = (int)$stmt->fetchColumn();

                    // Count vehicles read in this checklist
                    $stmt = $pdo->prepare("
                        SELECT COUNT(DISTINCT rlv.vehicle_id) 
                        FROM reading_list_vehicles rlv
                        JOIN mileage_readings mr ON rlv.reading_list_id = mr.reading_list_id AND rlv.vehicle_id = mr.vehicle_id
                        WHERE rlv.reading_list_id = :list_id
                    ");
                    $stmt->execute([':list_id' => $l_id]);
                    $read_vehicles_in_list = (int)$stmt->fetchColumn();

                    if ($read_vehicles_in_list >= $total_vehicles_in_list) {
                        $stmt = $pdo->prepare("UPDATE reading_lists SET status = 'completed' WHERE id = :list_id");
                        $stmt->execute([':list_id' => $l_id]);
                    }
                }

                $pdo->commit();
                $success = 'Mileage reading successfully recorded.';
                
                // Redirect back to source checklist or dashboard
                if ($l_id > 0) {
                    header("Location: ../reading_lists/view.php?id=" . $l_id);
                } else {
                    header("Location: ../dashboard.php");
                }
                exit;

            } catch (Exception $e) {
                $pdo->rollBack();
                $errors[] = 'System error: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Saisie Kilométrique</title>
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
        .freshness-badge {
            font-size: 0.75rem;
            padding: 0.25em 0.5em;
            border-radius: 4px;
        }
        .ocr-box {
            border: 2px dashed #0d6efd;
            background-color: #f0f7ff;
            border-radius: 8px;
            padding: 1.5rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
        }
        .ocr-box:hover {
            background-color: #e2f0ff;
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
                        <a class="nav-link active" href="../vehicles/index.php">Vehicles</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../reading_lists/index.php">Reading Lists</a>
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

    <div class="container my-5">
        
        <?php if (!$vehicle): ?>
            <!-- ============================================== -->
            <!-- VEHICLE SELECTION / SEARCH SCREEN              -->
            <!-- ============================================== -->
            <div class="row">
                <div class="col-md-8 mx-auto">
                    <div class="card p-4 bg-white mb-4">
                        <h2 class="h4 card-title mb-3">Record Mileage Reading</h2>
                        <p class="text-muted">Search and select a vehicle to log a new mileage reading.</p>
                        
                        <form action="create.php" method="POST" class="mb-4">
                            <div class="input-group input-group-lg">
                                <input type="text" name="search_query" class="form-control" placeholder="Search by plate, brand, or model..." required value="<?= htmlspecialchars($search_query) ?>">
                                <button type="submit" name="search_vehicle" class="btn btn-primary fw-semibold">Search</button>
                            </div>
                        </form>

                        <?php if (isset($_POST['search_vehicle'])): ?>
                            <h5 class="fw-bold mb-3">Search Results</h5>
                            <?php if (empty($search_results)): ?>
                                <div class="alert alert-warning">No matching vehicles found.</div>
                            <?php else: ?>
                                <div class="list-group">
                                    <?php foreach ($search_results as $res): ?>
                                        <a href="create.php?vehicle_id=<?= $res['id'] ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3">
                                            <div>
                                                <strong class="font-monospace text-primary"><?= htmlspecialchars($res['plate']) ?></strong> - 
                                                <span><?= htmlspecialchars($res['brand'] . ' ' . $res['model_name']) ?></span>
                                            </div>
                                            <span class="badge bg-light text-dark border">Select &rarr;</span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- ============================================== -->
            <!-- MILEAGE ENTRY FORM SCREEN                      -->
            <!-- ============================================== -->
            <?php
                // Freshness indicator
                $freshness_status = 'ok';
                if ($vehicle['last_reading_date']) {
                    $last_date = new DateTime($vehicle['last_reading_date']);
                    $now = new DateTime();
                    $interval = $last_date->diff($now);
                    if ($interval->days > 30) {
                        $freshness_status = 'critical';
                    } elseif ($interval->days > 15) {
                        $freshness_status = 'warning';
                    }
                } else {
                    $freshness_status = 'none';
                }
            ?>
            <div class="row g-4">
                
                <!-- Left Column: Vehicle Details Summary -->
                <div class="col-md-5">
                    <div class="card p-4 bg-white border-0 shadow-sm h-100">
                        <div class="border-bottom pb-3 mb-4">
                            <span class="text-uppercase small text-muted fw-bold">Vehicle Profile</span>
                            <h2 class="h3 font-monospace fw-bold text-primary mb-1 mt-1"><?= htmlspecialchars($vehicle['plate']) ?></h2>
                            <h5 class="text-dark fw-semibold"><?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model_name']) ?></h5>
                        </div>

                        <div class="d-flex flex-column gap-3 mb-4">
                            <div>
                                <span class="text-muted small d-block">Department Assignment</span>
                                <span class="badge bg-light text-dark border fs-6 mt-1"><?= htmlspecialchars($vehicle['department_name'] ?: 'Unassigned') ?></span>
                            </div>
                            <div>
                                <span class="text-muted small d-block">Current Mileage</span>
                                <span class="fw-bold fs-4 text-dark"><?= number_format($vehicle['current_mileage'], 0, ',', ' ') ?> km</span>
                            </div>
                            <div>
                                <span class="text-muted small d-block">Last Logged Date</span>
                                <span class="fw-semibold text-dark">
                                    <?= $vehicle['last_reading_date'] ? date('Y-m-d H:i', strtotime($vehicle['last_reading_date'])) : 'Never logged' ?>
                                </span>
                                <div class="mt-1">
                                    <?php if ($freshness_status === 'critical'): ?>
                                        <span class="freshness-badge bg-danger text-white" title="No readings for over 30 days!">Critical: +30d</span>
                                    <?php elseif ($freshness_status === 'warning'): ?>
                                        <span class="freshness-badge bg-warning text-dark" title="No readings for over 15 days!">Warning: +15d</span>
                                    <?php elseif ($freshness_status === 'none'): ?>
                                        <span class="freshness-badge bg-secondary text-white">Never Logged</span>
                                    <?php else: ?>
                                        <span class="freshness-badge bg-success text-white">Fresh Reading</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <?php if ($list): ?>
                            <div class="alert alert-info border-0 p-3 mb-0">
                                <strong>Linked Checklist:</strong><br>
                                <span class="small"><?= htmlspecialchars($list['title']) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Right Column: Mileage Form Saisie -->
                <div class="col-md-7">
                    <div class="card p-4 bg-white">
                        <div class="d-flex justify-content-between align-items-center mb-4 border-bottom pb-2">
                            <h2 class="h4 card-title mb-0">Enter Odometer Details</h2>
                            <?php if ($list): ?>
                                <a href="../reading_lists/view.php?id=<?= $list['id'] ?>" class="btn btn-sm btn-outline-secondary">Back to List</a>
                            <?php else: ?>
                                <a href="create.php" class="btn btn-sm btn-outline-secondary">Change Vehicle</a>
                            <?php endif; ?>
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

                        <!-- OCR Suggestion Alert (Hidden by default) -->
                        <div id="ocrToast" class="alert alert-primary alert-dismissible fade d-none" role="alert">
                            <strong>📷 OCR Scanner Speedometer Suggestion:</strong> We detected <span id="ocrVal"></span> km.
                            <button type="button" class="btn btn-sm btn-light ms-3 fw-bold text-primary" id="applyOcrBtn">Apply Ocr Value</button>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>

                        <form action="create.php?vehicle_id=<?= $vehicle['id'] ?><?= $list ? '&list_id=' . $list['id'] : '' ?>" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="vehicle_id" value="<?= $vehicle['id'] ?>">
                            <?php if ($list): ?>
                                <input type="hidden" name="list_id" value="<?= $list['id'] ?>">
                            <?php endif; ?>
                            <input type="hidden" name="input_mode" id="input_mode" value="<?= $list ? 'list' : 'manual' ?>">

                            <div class="mb-3">
                                <label for="mileage_value" class="form-label fw-semibold small text-muted">New Mileage (km) *</label>
                                <input type="number" name="mileage_value" id="mileage_value" class="form-control form-control-lg fw-bold" required
                                       value="<?= isset($_POST['mileage_value']) ? htmlspecialchars($_POST['mileage_value']) : '' ?>"
                                       placeholder="Enter new mileage, e.g. <?= $vehicle['current_mileage'] + 100 ?>">
                                <div id="gapWarning" class="alert alert-warning border-warning p-2 mt-2 d-none small">
                                    ⚠️ An important mileage gap is detected. You will be required to write a justification note in the comment box below.
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="reading_date" class="form-label fw-semibold small text-muted">Date & Time of Saisie *</label>
                                <input type="datetime-local" name="reading_date" id="reading_date" class="form-control" required
                                       value="<?= isset($_POST['reading_date']) ? htmlspecialchars($_POST['reading_date']) : date('Y-m-d\TH:i') ?>">
                            </div>

                            <div class="mb-3">
                                <label for="photo" class="form-label fw-semibold small text-muted">Counter Photo (Optional)</label>
                                <input type="file" name="photo" id="photo" class="form-control" accept="image/*">
                                <div class="form-text small text-muted">Max file size: 5MB. Supports JPG, PNG, WEBP.</div>
                            </div>

                            <div class="mb-3">
                                <label for="comment" class="form-label fw-semibold small text-muted">Comment / Notes</label>
                                <textarea name="comment" id="comment" class="form-control" rows="3" placeholder="Enter comments or explanation notes..."><?= isset($_POST['comment']) ? htmlspecialchars($_POST['comment']) : '' ?></textarea>
                            </div>

                            <div class="mb-4">
                                <label for="vehicle_status" class="form-label fw-semibold small text-muted">Vehicle Availability Status *</label>
                                <select name="vehicle_status" id="vehicle_status" class="form-select">
                                    <option value="active" <?= $vehicle['status'] === 'active' ? 'selected' : '' ?>>En service (Active)</option>
                                    <option value="maintenance" <?= $vehicle['status'] === 'maintenance' ? 'selected' : '' ?>>En panne (Maintenance)</option>
                                    <option value="inactive" <?= $vehicle['status'] === 'inactive' ? 'selected' : '' ?>>Hors service (Inactive)</option>
                                </select>
                            </div>

                            <button type="submit" name="submit_reading" class="btn btn-primary btn-lg w-100 fw-bold">Submit Odometer Reading</button>
                        </form>
                    </div>
                </div>

            </div>
        <?php endif; ?>

    </div>

    <!-- Local Bootstrap JS -->
    <script src="../assets/js/bootstrap.min.js?v=3"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const mileageInput = document.getElementById('mileage_value');
            const commentInput = document.getElementById('comment');
            const gapWarning = document.getElementById('gapWarning');
            const photoInput = document.getElementById('photo');
            const ocrToast = document.getElementById('ocrToast');
            const ocrValSpan = document.getElementById('ocrVal');
            const applyOcrBtn = document.getElementById('applyOcrBtn');
            const inputModeInput = document.getElementById('input_mode');

            const currentMileage = <?= $vehicle ? (int)$vehicle['current_mileage'] : 0 ?>;

            // 1. GAP DETECTOR AND VALIDATOR
            if (mileageInput) {
                mileageInput.addEventListener('input', function () {
                    const newVal = parseInt(this.value, 10);
                    if (!isNaN(newVal)) {
                        const gap = newVal - currentMileage;
                        if (gap > 1000) {
                            gapWarning.classList.remove('d-none');
                            commentInput.setAttribute('required', 'required');
                        } else {
                            gapWarning.classList.add('d-none');
                            commentInput.removeAttribute('required');
                        }
                    }
                });
            }

            // 2. OCR SIMULATION
            if (photoInput) {
                photoInput.addEventListener('change', function () {
                    if (this.files && this.files[0]) {
                        // Show OCR simulation toast loading
                        ocrToast.classList.remove('d-none', 'alert-primary');
                        ocrToast.classList.add('alert-info', 'show');
                        ocrValSpan.textContent = 'Scanning...';
                        applyOcrBtn.classList.add('d-none');

                        // Simulate OCR API Processing delay (1.5 seconds)
                        setTimeout(function () {
                            // Generate a mock speedometer reading: current mileage + randomized offset (e.g. 35 to 180 km)
                            const offset = Math.floor(Math.random() * 145) + 35;
                            const ocrDetected = currentMileage + offset;

                            ocrToast.classList.remove('alert-info');
                            ocrToast.classList.add('alert-primary');
                            ocrValSpan.textContent = ocrDetected.toLocaleString();
                            applyOcrBtn.classList.remove('d-none');
                            
                            // Bind apply button click handler
                            applyOcrBtn.onclick = function () {
                                mileageInput.value = ocrDetected;
                                inputModeInput.value = 'ocr';
                                // Trigger validation recalculation
                                mileageInput.dispatchEvent(new Event('input'));
                                ocrToast.classList.add('d-none');
                            };
                        }, 1500);
                    }
                });
            }
        });
    </script>
</body>
</html>
