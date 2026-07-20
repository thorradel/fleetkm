<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

// ----------------------------------------------------
// 1. DATA EXPORT HANDLER (CSV)
// ----------------------------------------------------
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    // Determine vehicle list query based on user role
    if (is_admin() || is_manager()) {
        $stmt = $pdo->prepare("
            SELECT v.*, vm.brand, vm.model_name, d.name AS department_name
            FROM vehicles v
            JOIN vehicle_models vm ON v.model_id = vm.id
            LEFT JOIN departments d ON v.department_id = d.id
            ORDER BY v.plate ASC
        ");
        $stmt->execute();
    } else {
        // Agent: Only export assigned vehicles
        $stmt = $pdo->prepare("
            SELECT v.*, vm.brand, vm.model_name, d.name AS department_name
            FROM vehicles v
            JOIN vehicle_models vm ON v.model_id = vm.id
            LEFT JOIN departments d ON v.department_id = d.id
            JOIN reading_list_vehicles rlv ON v.id = rlv.vehicle_id
            JOIN reading_lists rl ON rlv.reading_list_id = rl.id
            WHERE rl.assigned_to_agent_id = :agent_id
            GROUP BY v.id
            ORDER BY v.plate ASC
        ");
        $stmt->execute([':agent_id' => $_SESSION['user_id']]);
    }
    $export_vehicles = $stmt->fetchAll();

    // Set headers for download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="vehicles_export_' . date('Y-m-d') . '.csv"');

    // Create file pointer
    $output = fopen('php://output', 'w');

    // Output headers (add BOM for Excel UTF-8 support)
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, ['Plate', 'Brand', 'Model', 'Department', 'Type', 'Current Mileage (km)', 'Last Reading Date', 'Status']);

    foreach ($export_vehicles as $v) {
        fputcsv($output, [
            $v['plate'],
            $v['brand'],
            $v['model_name'],
            $v['department_name'] ?: 'Unassigned',
            ucfirst($v['type_vehicule']),
            $v['current_mileage'],
            $v['last_reading_date'] ?: 'Never',
            ucfirst($v['status'])
        ]);
    }
    fclose($output);
    exit;
}

// ----------------------------------------------------
// 2. FETCH DATA FOR RENDERING
// ----------------------------------------------------
$departments = [];
if (is_admin() || is_manager()) {
    // Fetch departments for filter dropdown
    $stmt = $pdo->prepare("SELECT * FROM departments ORDER BY name ASC");
    $stmt->execute();
    $departments = $stmt->fetchAll();

    // Fetch all vehicles
    $stmt = $pdo->prepare("
        SELECT v.*, vm.brand, vm.model_name, d.name AS department_name
        FROM vehicles v
        JOIN vehicle_models vm ON v.model_id = vm.id
        LEFT JOIN departments d ON v.department_id = d.id
        ORDER BY v.plate ASC
    ");
    $stmt->execute();
    $vehicles = $stmt->fetchAll();
} else {
    // Agent: Fetch only assigned vehicles
    $stmt = $pdo->prepare("
        SELECT v.*, vm.brand, vm.model_name, d.name AS department_name
        FROM vehicles v
        JOIN vehicle_models vm ON v.model_id = vm.id
        LEFT JOIN departments d ON v.department_id = d.id
        JOIN reading_list_vehicles rlv ON v.id = rlv.vehicle_id
        JOIN reading_lists rl ON rlv.reading_list_id = rl.id
        WHERE rl.assigned_to_agent_id = :agent_id
        GROUP BY v.id
        ORDER BY v.plate ASC
    ");
    $stmt->execute([':agent_id' => $_SESSION['user_id']]);
    $vehicles = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Vehicles</title>
    <!-- Local Bootstrap CSS -->
    <link rel="stylesheet" href="../assets/css/bootstrap.min.css">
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
        .card-title {
            font-weight: 600;
        }
        .freshness-badge {
            font-size: 0.8rem;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
        }
        .vehicle-card {
            transition: transform 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
        }
        .vehicle-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.08);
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

        <!-- Welcome Message -->
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Vehicles Registry</h1>
                <p class="text-muted small mb-0">
                    <?= is_admin() || is_manager() ? 'Manage and track the full company fleet.' : 'View your assigned vehicles and record mileage.' ?>
                </p>
            </div>
            <div class="d-flex gap-2 mt-3 mt-md-0">
                <a href="index.php?export=csv" class="btn btn-outline-secondary">
                    Export CSV
                </a>
                <?php if (is_admin()): ?>
                    <a href="create.php" class="btn btn-primary">Add Vehicle</a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (is_admin() || is_manager()): ?>
            <!-- ============================================== -->
            <!-- ADMIN & MANAGER AREA: GLOBAL VUE               -->
            <!-- ============================================== -->
            <div class="card p-4 bg-white mb-4">
                <!-- Search & Filters Row -->
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label for="vehicleSearch" class="form-label small fw-semibold text-muted">Search Plate / Model</label>
                        <input type="text" id="vehicleSearch" class="form-control" placeholder="Search by plate, brand, model...">
                    </div>
                    <div class="col-md-3">
                        <label for="filterDepartment" class="form-label small fw-semibold text-muted">Department</label>
                        <select id="filterDepartment" class="form-select">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?= htmlspecialchars($dept['name']) ?>"><?= htmlspecialchars($dept['name']) ?></option>
                            <?php endforeach; ?>
                            <option value="Unassigned">Unassigned</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="filterCategory" class="form-label small fw-semibold text-muted">Category</label>
                        <select id="filterCategory" class="form-select">
                            <option value="">All Categories</option>
                            <option value="voiture">Voiture</option>
                            <option value="pickup">Pickup</option>
                            <option value="camion">Camion</option>
                            <option value="bus">Bus</option>
                            <option value="minibus">Minibus</option>
                            <option value="utility">Utility</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="filterStatus" class="form-label small fw-semibold text-muted">Status</label>
                        <select id="filterStatus" class="form-select">
                            <option value="">All Statuses</option>
                            <option value="active">Active</option>
                            <option value="maintenance">Maintenance</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle" id="vehicleTable">
                        <thead class="table-light">
                            <tr>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="0">Plate <span class="sort-arrow"></span></th>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="1">Model <span class="sort-arrow"></span></th>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="2">Department <span class="sort-arrow"></span></th>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="3">Category <span class="sort-arrow"></span></th>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="4">Current Mileage <span class="sort-arrow"></span></th>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="5">Last Reading <span class="sort-arrow"></span></th>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="6">Status <span class="sort-arrow"></span></th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($vehicles)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-4 text-muted">No vehicles registered yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($vehicles as $vehicle): ?>
                                    <?php
                                        // Compute freshness indicator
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
                                    <tr class="vehicle-row" 
                                        data-plate="<?= htmlspecialchars(strtolower($vehicle['plate'])) ?>"
                                        data-brand-model="<?= htmlspecialchars(strtolower($vehicle['brand'] . ' ' . $vehicle['model_name'])) ?>"
                                        data-dept="<?= htmlspecialchars($vehicle['department_name'] ?: 'Unassigned') ?>"
                                        data-category="<?= htmlspecialchars($vehicle['type_vehicule']) ?>"
                                        data-status="<?= htmlspecialchars($vehicle['status']) ?>">
                                        <td class="font-monospace fw-bold text-primary"><?= htmlspecialchars($vehicle['plate']) ?></td>
                                        <td><?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model_name']) ?></td>
                                        <td>
                                            <span class="badge bg-light text-dark border">
                                                <?= htmlspecialchars($vehicle['department_name'] ?: 'Unassigned') ?>
                                            </span>
                                        </td>
                                        <td class="text-capitalize small"><?= htmlspecialchars($vehicle['type_vehicule']) ?></td>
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
                                                <span class="badge bg-success-subtle text-success border border-success">Active</span>
                                            <?php elseif ($vehicle['status'] === 'maintenance'): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning">Maintenance</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary">Inactive</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <a href="edit.php?id=<?= $vehicle['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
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

        <?php else: ?>
            <!-- ============================================== -->
            <!-- AGENT VIEW: MOBILE FRIENDLY TARGETED VIEW      -->
            <!-- ============================================== -->
            <div class="row mb-3">
                <div class="col-md-6 mx-auto">
                    <input type="text" id="agentSearch" class="form-control form-control-lg" placeholder="🔍 Quick search by plate or model...">
                </div>
            </div>

            <div class="row g-3" id="agentVehicleList">
                <?php if (empty($vehicles)): ?>
                    <div class="col-md-6 mx-auto text-center py-5">
                        <p class="text-muted">No assigned vehicles found in your lists.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($vehicles as $vehicle): ?>
                        <div class="col-md-6 mx-auto agent-vehicle-card-wrapper" 
                             data-plate="<?= htmlspecialchars(strtolower($vehicle['plate'])) ?>"
                             data-brand-model="<?= htmlspecialchars(strtolower($vehicle['brand'] . ' ' . $vehicle['model_name'])) ?>">
                            <div class="card p-3 bg-white vehicle-card">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <span class="badge bg-primary-subtle text-primary font-monospace fw-bold fs-6 mb-1 d-inline-block">
                                            <?= htmlspecialchars($vehicle['plate']) ?>
                                        </span>
                                        <h5 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model_name']) ?></h5>
                                    </div>
                                    <div>
                                        <?php if ($vehicle['status'] === 'active'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success">Active</span>
                                        <?php elseif ($vehicle['status'] === 'maintenance'): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning">Maintenance</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary">Inactive</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="row g-2 mb-3 text-muted small">
                                    <div class="col-6">
                                        <span class="d-block text-uppercase font-monospace text-xs">Current Mileage</span>
                                        <strong class="text-dark fs-5"><?= number_format($vehicle['current_mileage'], 0, ',', ' ') ?> km</strong>
                                    </div>
                                    <div class="col-6 text-end">
                                        <span class="d-block text-uppercase font-monospace text-xs">Last Reading</span>
                                        <strong class="text-dark">
                                            <?= $vehicle['last_reading_date'] ? date('Y-m-d', strtotime($vehicle['last_reading_date'])) : 'Never' ?>
                                        </strong>
                                    </div>
                                </div>
                                <div class="d-grid">
                                    <a href="../readings/enter.php?vehicle_id=<?= $vehicle['id'] ?>" class="btn btn-primary fw-semibold">
                                        Saisir kilométrage
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    </div>

    <!-- Local Bootstrap JS -->
    <script src="../assets/js/bootstrap.min.js"></script>

    <!-- Client-Side Search and Filters Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Admin / Manager filtering
            const searchInput = document.getElementById('vehicleSearch');
            const deptFilter = document.getElementById('filterDepartment');
            const catFilter = document.getElementById('filterCategory');
            const statusFilter = document.getElementById('filterStatus');

            function applyAdminFilters() {
                const query = searchInput.value.toLowerCase().trim();
                const selectedDept = deptFilter.value;
                const selectedCat = catFilter.value;
                const selectedStatus = statusFilter.value;

                const rows = document.querySelectorAll('#vehicleTable tbody tr.vehicle-row');
                rows.forEach(row => {
                    const plate = row.getAttribute('data-plate');
                    const brandModel = row.getAttribute('data-brand-model');
                    const dept = row.getAttribute('data-dept');
                    const category = row.getAttribute('data-category');
                    const status = row.getAttribute('data-status');

                    const matchesSearch = !query || plate.includes(query) || brandModel.includes(query);
                    const matchesDept = !selectedDept || dept === selectedDept;
                    const matchesCat = !selectedCat || category === selectedCat;
                    const matchesStatus = !selectedStatus || status === selectedStatus;

                    if (matchesSearch && matchesDept && matchesCat && matchesStatus) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                });
            }

            if (searchInput) searchInput.addEventListener('input', applyAdminFilters);
            if (deptFilter) deptFilter.addEventListener('change', applyAdminFilters);
            if (catFilter) catFilter.addEventListener('change', applyAdminFilters);
            if (statusFilter) statusFilter.addEventListener('change', applyAdminFilters);

            // Agent Search
            const agentSearch = document.getElementById('agentSearch');
            if (agentSearch) {
                agentSearch.addEventListener('input', function () {
                    const query = this.value.toLowerCase().trim();
                    const cards = document.querySelectorAll('#agentVehicleList .agent-vehicle-card-wrapper');
                    
                    cards.forEach(card => {
                    });
                });
            }

            // --- Client-Side Pagination & Sorting ---
            const table = document.getElementById('vehicleTable');
            const pageSizeSelect = document.getElementById('pageSizeSelect');
            const paginationContainer = document.getElementById('tablePagination');
            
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
                    
                    // Hide all rows first
                    Array.from(tbody.querySelectorAll('tr.vehicle-row')).forEach(row => {
                        row.style.display = 'none';
                    });
                    
                    // Show rows in current page range
                    const start = (currentPage - 1) * limit;
                    const end = start + limit;
                    const pageRows = rows.slice(start, end);
                    pageRows.forEach(row => {
                        row.style.display = '';
                    });
                    
                    // Render controls
                    paginationContainer.innerHTML = '';
                    
                    // Previous button
                    const prevLi = document.createElement('li');
                    prevLi.className = 'page-item' + (currentPage === 1 ? ' disabled' : '');
                    prevLi.innerHTML = `<a class="page-link" href="#" data-page="${currentPage - 1}">&laquo;</a>`;
                    paginationContainer.appendChild(prevLi);
                    
                    // Page numbers
                    for (let i = 1; i <= totalPages; i++) {
                        const li = document.createElement('li');
                        li.className = 'page-item' + (currentPage === i ? ' active' : '');
                        li.innerHTML = `<a class="page-link" href="#" data-page="${i}">${i}</a>`;
                        paginationContainer.appendChild(li);
                    }
                    
                    // Next button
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
                
                // Integrate with original applyAdminFilters:
                // Modify the original filters script to set data-filtered-out attribute instead of style.display
                // Let's modify the filter logic so it works seamlessly!
                const searchInput = document.getElementById('vehicleSearch');
                const deptFilter = document.getElementById('filterDepartment');
                const catFilter = document.getElementById('filterCategory');
                const statusFilter = document.getElementById('filterStatus');
                
                function applyFiltersAndResetPagination() {
                    const query = searchInput.value.toLowerCase().trim();
                    const selectedDept = deptFilter.value;
                    const selectedCat = catFilter.value;
                    const selectedStatus = statusFilter.value;
                    
                    const rows = tbody.querySelectorAll('tr.vehicle-row');
                    rows.forEach(row => {
                        const plate = row.getAttribute('data-plate');
                        const brandModel = row.getAttribute('data-brand-model');
                        const dept = row.getAttribute('data-dept');
                        const category = row.getAttribute('data-category');
                        const status = row.getAttribute('data-status');
                        
                        const matchesSearch = !query || plate.includes(query) || brandModel.includes(query);
                        const matchesDept = !selectedDept || dept === selectedDept;
                        const matchesCat = !selectedCat || category === selectedCat;
                        const matchesStatus = !selectedStatus || status === selectedStatus;
                        
                        if (matchesSearch && matchesDept && matchesCat && matchesStatus) {
                            row.removeAttribute('data-filtered-out');
                        } else {
                            row.setAttribute('data-filtered-out', 'true');
                        }
                    });
                    currentPage = 1;
                    render();
                }
                
                if (searchInput) {
                    searchInput.removeEventListener('input', applyAdminFilters);
                    searchInput.addEventListener('input', applyFiltersAndResetPagination);
                }
                if (deptFilter) {
                    deptFilter.removeEventListener('change', applyAdminFilters);
                    deptFilter.addEventListener('change', applyFiltersAndResetPagination);
                }
                if (catFilter) {
                    catFilter.removeEventListener('change', applyAdminFilters);
                    catFilter.addEventListener('change', applyFiltersAndResetPagination);
                }
                if (statusFilter) {
                    statusFilter.removeEventListener('change', applyAdminFilters);
                    statusFilter.addEventListener('change', applyFiltersAndResetPagination);
                }
                
                // Trigger initial render
                render();
            }
        });
    </script>
</body>
</html>
