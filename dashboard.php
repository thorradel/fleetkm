<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

require_once __DIR__ . '/config/database.php';

// ----------------------------------------------------
// 1. GLOBAL STATISTICS (Widgets accessible to all)
// ----------------------------------------------------
if (is_admin() || is_manager()) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as active_vehicles FROM vehicles WHERE status = 'active'");
    $stmt->execute();
    $active_vehicles = $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) as pending_lists FROM reading_lists WHERE status = 'pending'");
    $stmt->execute();
    $pending_lists = $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) as alerts FROM alerts WHERE resolved = 0");
    $stmt->execute();
    $alerts = $stmt->fetchColumn();
} else {
    // Agent: Scope statistics to their assigned tasks
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT v.id) 
        FROM vehicles v
        JOIN reading_list_vehicles rlv ON v.id = rlv.vehicle_id
        JOIN reading_lists rl ON rlv.reading_list_id = rl.id
        WHERE rl.assigned_to_agent_id = :agent_id AND v.status = 'active'
    ");
    $stmt->execute([':agent_id' => $_SESSION['user_id']]);
    $active_vehicles = $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM reading_lists 
        WHERE assigned_to_agent_id = :agent_id AND status = 'pending'
    ");
    $stmt->execute([':agent_id' => $_SESSION['user_id']]);
    $pending_lists = $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT a.id) 
        FROM alerts a
        JOIN reading_list_vehicles rlv ON a.vehicle_id = rlv.vehicle_id
        JOIN reading_lists rl ON rlv.reading_list_id = rl.id
        WHERE rl.assigned_to_agent_id = :agent_id AND a.resolved = 0
    ");
    $stmt->execute([':agent_id' => $_SESSION['user_id']]);
    $alerts = $stmt->fetchColumn();
}


// ----------------------------------------------------
// 2. DATA FOR ADMIN & MANAGER
// ----------------------------------------------------
$users = [];
$departments = [];
$vehicles = [];
$active_alerts_list = [];

if (is_admin() || is_manager()) {
    // Total number of users
    $stmt = $pdo->prepare("SELECT COUNT(*) as total_users_count FROM users");
    $stmt->execute();
    $total_users_count = $stmt->fetchColumn();

    // List of users
    $stmt = $pdo->prepare("SELECT * FROM users");
    $stmt->execute();
    $users = $stmt->fetchAll();

    // List of departments
    $stmt = $pdo->prepare("SELECT * FROM departments");
    $stmt->execute();
    $departments = $stmt->fetchAll();
    
    // List of vehicles (with brand, model, and department)
    $stmt = $pdo->prepare("
        SELECT v.*, vm.brand, vm.model_name, d.name AS department_name
        FROM vehicles v
        JOIN vehicle_models vm ON v.model_id = vm.id
        LEFT JOIN departments d ON v.department_id = d.id
        ORDER BY v.last_reading_date DESC
    ");
    $stmt->execute();
    $vehicles = $stmt->fetchAll();

    // List of unresolved alerts (with vehicle info)
    $stmt = $pdo->prepare("
        SELECT a.*, v.plate, vm.brand, vm.model_name 
        FROM alerts a 
        JOIN vehicles v ON a.vehicle_id = v.id 
        JOIN vehicle_models vm ON v.model_id = vm.id
        WHERE a.resolved = 0 
        ORDER BY a.created_at DESC
    ");
    $stmt->execute();
    $active_alerts_list = $stmt->fetchAll();
}


// ----------------------------------------------------
// 3. DATA FOR AGENTS
// ----------------------------------------------------
$agent_lists = [];
if (is_agent()) {
    $stmt = $pdo->prepare("
        SELECT rl.*,
               COALESCE(
                   (SELECT rlv.vehicle_id 
                    FROM reading_list_vehicles rlv 
                    LEFT JOIN mileage_readings mr ON rlv.vehicle_id = mr.vehicle_id AND mr.reading_list_id = rlv.reading_list_id
                    WHERE rlv.reading_list_id = rl.id AND mr.id IS NULL
                    LIMIT 1),
                   (SELECT rlv.vehicle_id 
                    FROM reading_list_vehicles rlv 
                    WHERE rlv.reading_list_id = rl.id 
                    LIMIT 1)
               ) AS first_vehicle_id
        FROM reading_lists rl
        WHERE rl.assigned_to_agent_id = :agent_id
        ORDER BY rl.status DESC, rl.created_at DESC
    ");
    $stmt->execute([':agent_id' => $_SESSION['user_id']]);
    $agent_lists = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Dashboard</title>
    <!-- Local Bootstrap CSS -->
    <link rel="stylesheet" href="assets/css/bootstrap.min.css?v=3">
    <script>const t=localStorage.getItem('theme')||'light';document.documentElement.setAttribute('data-theme',t);document.documentElement.setAttribute('data-bs-theme',t);</script>
    <style>
        body {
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
        .card-title {
            font-weight: 600;
        }
        .freshness-badge {
            font-size: 0.8rem;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
        }
    </style>
</head>
<body>

    <!-- 1. NAVIGATION BAR -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom py-3">
        <div class="container">
            <a class="navbar-brand text-primary" href="dashboard.php">FleetKM</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item">
                        <a class="nav-link active" href="dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="vehicles/index.php">Vehicles</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="reading_lists/index.php">Reading Lists</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="readings/history.php">History</a>
                    </li>
                    <?php if (is_admin()): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="users/index.php">Users</a>
                        </li>
                    <?php endif; ?>
                </ul>
                <span class="navbar-text me-3 text-dark">
                    Logged in as: <strong><?= htmlspecialchars($_SESSION['user_name']) ?></strong> (<?= ucfirst($_SESSION['user_role']) ?>)
                </span>
                <a href="logout.php" class="btn btn-outline-danger btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container my-4">
        
        <!-- Welcome Message -->
        <div class="row mb-4">
            <div class="col-md-12">
                <h1 class="h3 fw-bold">Dashboard</h1>
                <p class="text-muted">Welcome to the fleet mileage tracking system.</p>
            </div>
        </div>

        <!-- 2. STATISTICS COUNTERS (WIDGETS) -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card p-3 border-0 bg-primary text-white">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h6 class="card-subtitle mb-1 text-white-50"><?= is_agent() ? 'My Active Vehicles' : 'Active Vehicles' ?></h6>
                            <h2 class="card-title mb-0"><?= $active_vehicles ?></h2>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card p-3 border-0 bg-warning text-dark">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h6 class="card-subtitle mb-1 text-dark-50"><?= is_agent() ? 'My Pending Lists' : 'Pending Lists' ?></h6>
                            <h2 class="card-title mb-0"><?= $pending_lists ?></h2>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card p-3 border-0 bg-danger text-white">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h6 class="card-subtitle mb-1 text-white-50"><?= is_agent() ? 'My Alerts' : 'Active Alerts' ?></h6>
                            <h2 class="card-title mb-0"><?= $alerts ?></h2>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. ROLE-BASED DISPLAY -->
        
        <?php if (is_admin() || is_manager()): ?>
            <!-- ============================================== -->
            <!-- ADMIN & MANAGER AREA                           -->
            <!-- ============================================== -->
            <div class="row g-4">
                
                <!-- Vehicles Monitoring Table -->
                <div class="col-lg-8 col-md-12">
                    <div class="card p-4 bg-white">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0">Fleet Management</h5>
                            <?php if (is_admin()): ?>
                                <a href="vehicles/create.php" class="btn btn-sm btn-primary">Add Vehicle</a>
                            <?php endif; ?>
                        </div>

                        <!-- Instant Search Bar -->
                        <div class="mb-3">
                            <input type="text" id="vehicleSearch" class="form-control" placeholder="Search vehicles by plate, model, department...">
                        </div>
                        
                        <div class="table-responsive">
                            <table class="table table-hover table-striped align-middle" id="vehicleTable">
                                <thead class="table-light">
                                    <tr>
                                        <th style="cursor: pointer; user-select: none;" class="sortable" data-column="0">Plate <span class="sort-arrow"></span></th>
                                        <th style="cursor: pointer; user-select: none;" class="sortable" data-column="1">Model <span class="sort-arrow"></span></th>
                                        <th style="cursor: pointer; user-select: none;" class="sortable" data-column="2">Department <span class="sort-arrow"></span></th>
                                        <th style="cursor: pointer; user-select: none;" class="sortable" data-column="3">Current Mileage <span class="sort-arrow"></span></th>
                                        <th style="cursor: pointer; user-select: none;" class="sortable" data-column="4">Last Reading <span class="sort-arrow"></span></th>
                                        <th style="cursor: pointer; user-select: none;" class="sortable" data-column="5">Status <span class="sort-arrow"></span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($vehicles as $vehicle): ?>
                                        <?php
                                            // Compute mileage freshness indicator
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
                                        <tr class="vehicle-row">
                                            <td class="font-monospace fw-bold text-primary"><?= htmlspecialchars($vehicle['plate']) ?></td>
                                            <td><?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model_name']) ?></td>
                                            <td><?= htmlspecialchars(isset($vehicle['department_name']) ? $vehicle['department_name'] : 'Unassigned') ?></td>
                                            <td class="fw-bold"><?= number_format($vehicle['current_mileage'], 0, ',', ' ') ?> km</td>
                                            <td>
                                                <?php if ($vehicle['last_reading_date']): ?>
                                                    <?= date('Y-m-d', strtotime($vehicle['last_reading_date'])) ?>
                                                    <?php if ($freshness_status === 'critical'): ?>
                                                        <span class="freshness-badge bg-danger text-white ms-1" title="No readings for over 30 days!">+30d</span>
                                                    <?php elseif ($freshness_status === 'warning'): ?>
                                                        <span class="freshness-badge bg-warning text-dark ms-1" title="No readings for over 15 days!">+15d</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">None</span>
                                                    <span class="freshness-badge bg-secondary text-white ms-1">Never</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($vehicle['status'] === 'active'): ?>
                                                    <span class="badge bg-success">Active</span>
                                                <?php elseif ($vehicle['status'] === 'maintenance'): ?>
                                                    <span class="badge bg-warning text-dark">Maintenance</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <!-- Pagination Footer -->
                        <div class="d-flex justify-content-between align-items-center flex-wrap mt-3 pt-3 border-top gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <span class="small text-muted">Show</span>
                                <select class="form-select form-select-sm" id="pageSizeSelect" style="width: auto;">
                                    <option value="5">5</option>
                                    <option value="10" selected>10</option>
                                    <option value="25">25</option>
                                    <option value="50">50</option>
                                    <option value="all">All</option>
                                </select>
                                <span class="small text-muted">entries</span>
                            </div>
                            <nav aria-label="Table navigation">
                                <ul class="pagination pagination-sm mb-0" id="tablePagination">
                                    <!-- Dynamic pages -->
                                </ul>
                            </nav>
                        </div>
                    </div>
                </div>

                <!-- Active Alerts Section -->
                <div class="col-lg-4 col-md-12">
                    <div class="card p-4 bg-white h-100">
                        <h5 class="fw-bold mb-3 text-danger">Active Alerts</h5>
                        
                        <?php if (empty($active_alerts_list)): ?>
                            <div class="text-center py-5">
                                <p class="text-muted mb-0">No active alerts reported.</p>
                            </div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-3">
                                <?php foreach ($active_alerts_list as $alert): ?>
                                    <?php
                                        $alert_border = 'border-danger text-danger bg-danger-subtle';
                                        if ($alert['type_alert'] === 'maintenance') {
                                            $alert_border = 'border-warning text-warning-emphasis bg-warning-subtle';
                                        } elseif ($alert['type_alert'] === 'missing_reading') {
                                            $alert_border = 'border-secondary text-secondary bg-light';
                                        }
                                    ?>
                                    <div class="p-3 border rounded border-start border-4 <?= $alert_border ?>">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <strong class="text-capitalize"><?= htmlspecialchars($alert['type_alert']) ?></strong>
                                            <span class="badge bg-dark font-monospace"><?= htmlspecialchars($alert['plate']) ?></span>
                                        </div>
                                        <p class="small mb-1"><?= htmlspecialchars($alert['description']) ?></p>
                                        <small class="text-muted d-block"><?= date('Y-m-d H:i', strtotime($alert['created_at'])) ?></small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        <?php endif; ?>

        <?php if (is_agent()): ?>
            <!-- ============================================== -->
            <!-- AGENT WORKSPACE                                -->
            <!-- ============================================== -->
            <div class="row">
                <div class="col-md-8 mx-auto">
                    <div class="card p-4 bg-white">
                        <h5 class="fw-bold mb-3 text-primary">My Assigned Reading Lists</h5>
                        
                        <?php if (empty($agent_lists)): ?>
                            <div class="text-center py-5">
                                <p class="text-muted mb-0">No reading lists assigned to you.</p>
                            </div>
                        <?php else: ?>
                            <div class="list-group">
                                <?php foreach ($agent_lists as $list): ?>
                                    <div class="list-group-item d-flex align-items-center justify-content-between py-3">
                                        <div>
                                            <h6 class="fw-bold mb-1"><?= htmlspecialchars($list['title']) ?></h6>
                                            <small class="text-muted">Created: <?= date('Y-m-d', strtotime($list['created_at'])) ?></small>
                                        </div>
                                        <div class="d-flex align-items-center">
                                            <?php if ($list['status'] === 'completed'): ?>
                                                <span class="badge bg-success me-3">Completed</span>
                                                <button class="btn btn-secondary btn-sm" disabled>Submitted</button>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark me-3">To Do</span>
                                                <a href="readings/create.php?vehicle_id=<?= $list['first_vehicle_id'] ?>&list_id=<?= $list['id'] ?>" class="btn btn-primary btn-sm">Enter Mileage</a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    </div>

    <!-- Local Bootstrap JS -->
    <script src="assets/js/bootstrap.min.js?v=3"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const table = document.getElementById('vehicleTable');
            const pageSizeSelect = document.getElementById('pageSizeSelect');
            const paginationContainer = document.getElementById('tablePagination');
            const searchInput = document.getElementById('vehicleSearch');
            
            if (table && pageSizeSelect && paginationContainer) {
                const tbody = table.querySelector('tbody');
                const headers = table.querySelectorAll('thead th.sortable');
                let currentPage = 1;
                let currentSortColumn = -1;
                let currentSortAsc = true;
                
                function getVisibleRows() {
                    return Array.from(tbody.querySelectorAll('tr.vehicle-row')).filter(row => {
                        return row.getAttribute('data-filtered-out') !== 'true';
                    });
                }
                
                function render() {
                    const rows = getVisibleRows();
                    const totalRows = rows.length;
                    let limit = pageSizeSelect.value === 'all' ? totalRows : parseInt(pageSizeSelect.value, 10);
                    if (isNaN(limit) || limit <= 0) limit = 10;
                    
                    const totalPages = Math.ceil(totalRows / limit) || 1;
                    
                    if (currentPage > totalPages) currentPage = totalPages;
                    if (currentPage < 1) currentPage = 1;
                    
                    tbody.querySelectorAll('tr.vehicle-row').forEach(row => {
                        row.style.display = 'none';
                    });
                    
                    const start = (currentPage - 1) * limit;
                    const end = start + limit;
                    const pageRows = rows.slice(start, end);
                    pageRows.forEach(row => {
                        row.style.display = '';
                    });
                    
                    paginationContainer.innerHTML = '';
                    
                    const prevLi = document.createElement('li');
                    prevLi.className = 'page-item' + (currentPage === 1 ? ' disabled' : '');
                    prevLi.innerHTML = `<a class="page-link" href="#" data-page="${currentPage - 1}">&laquo;</a>`;
                    paginationContainer.appendChild(prevLi);
                    
                    for (let i = 1; i <= totalPages; i++) {
                        const li = document.createElement('li');
                        li.className = 'page-item' + (currentPage === i ? ' active' : '');
                        li.innerHTML = `<a class="page-link" href="#" data-page="${i}">${i}</a>`;
                        paginationContainer.appendChild(li);
                    }
                    
                    const nextLi = document.createElement('li');
                    nextLi.className = 'page-item' + (currentPage === totalPages ? ' disabled' : '');
                    nextLi.innerHTML = `<a class="page-link" href="#" data-page="${currentPage + 1}">&raquo;</a>`;
                    paginationContainer.appendChild(nextLi);
                }
                
                pageSizeSelect.addEventListener('change', function() {
                    currentPage = 1;
                    render();
                });
                
                paginationContainer.addEventListener('click', function(e) {
                    e.preventDefault();
                    const target = e.target.closest('a');
                    if (!target) return;
                    const page = parseInt(target.getAttribute('data-page'), 10);
                    if (isNaN(page)) return;
                    currentPage = page;
                    render();
                });
                
                headers.forEach(th => {
                    th.addEventListener('click', function() {
                        const colIndex = parseInt(this.getAttribute('data-column'), 10);
                        if (isNaN(colIndex)) return;
                        
                        if (currentSortColumn === colIndex) {
                            currentSortAsc = !currentSortAsc;
                        } else {
                            currentSortColumn = colIndex;
                            currentSortAsc = true;
                        }
                        
                        headers.forEach(h => {
                            const arrow = h.querySelector('.sort-arrow');
                            if (arrow) arrow.textContent = '';
                        });
                        
                        const arrow = this.querySelector('.sort-arrow');
                        if (arrow) {
                            arrow.textContent = currentSortAsc ? ' ▲' : ' ▼';
                        }
                        
                        const allRows = Array.from(tbody.querySelectorAll('tr.vehicle-row'));
                        allRows.sort((a, b) => {
                            const cellA = a.cells[colIndex].textContent.trim();
                            const cellB = b.cells[colIndex].textContent.trim();
                            
                            const isSpecialA = cellA === 'Never' || cellA === 'None' || cellA === '';
                            const isSpecialB = cellB === 'Never' || cellB === 'None' || cellB === '';
                            
                            if (isSpecialA && !isSpecialB) return currentSortAsc ? 1 : -1;
                            if (!isSpecialA && isSpecialB) return currentSortAsc ? -1 : 1;
                            if (isSpecialA && isSpecialB) return 0;
                            
                            const dateA = Date.parse(cellA);
                            const dateB = Date.parse(cellB);
                            const isDate = !isNaN(dateA) && !isNaN(dateB) && isNaN(cellA) && isNaN(cellB) && cellA.includes('-');
                            
                            if (isDate) {
                                return currentSortAsc ? dateA - dateB : dateB - dateA;
                            }
                            
                            const numA = parseFloat(cellA.replace(/[^\d.-]/g, ''));
                            const numB = parseFloat(cellB.replace(/[^\d.-]/g, ''));
                            
                            const isNum = /^[+-]?[\d\s,.]+(km|%)?$/i.test(cellA) && /^[+-]?[\d\s,.]+(km|%)?$/i.test(cellB);
                            if (isNum && !isNaN(numA) && !isNaN(numB)) {
                                return currentSortAsc ? numA - numB : numB - numA;
                            }
                            
                            return currentSortAsc ? cellA.localeCompare(cellB) : cellB.localeCompare(cellA);
                        });
                        
                        allRows.forEach(row => tbody.appendChild(row));
                        currentPage = 1;
                        render();
                    });
                });
                
                // Search Integration
                if (searchInput) {
                    searchInput.addEventListener('input', function () {
                        const query = this.value.toLowerCase().trim();
                        const rows = tbody.querySelectorAll('tr.vehicle-row');
                        
                        rows.forEach(row => {
                            const plate = row.cells[0].textContent.toLowerCase();
                            const model = row.cells[1].textContent.toLowerCase();
                            const department = row.cells[2].textContent.toLowerCase();
                            
                            if (plate.includes(query) || model.includes(query) || department.includes(query)) {
                                row.removeAttribute('data-filtered-out');
                            } else {
                                row.setAttribute('data-filtered-out', 'true');
                            }
                        });
                        
                        currentPage = 1;
                        render();
                    });
                }
                
                render();
            }
        });
    </script>
</body>
</html>
