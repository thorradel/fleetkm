<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

// ----------------------------------------------------
// FETCH CHECKLISTS BY ROLE
// ----------------------------------------------------
if (is_admin() || is_manager()) {
    // Admin/Manager: Fetch all lists with agent names and progress counts
    $stmt = $pdo->prepare("
        SELECT rl.*, u.username AS agent_name,
               (SELECT COUNT(*) FROM reading_list_vehicles rlv WHERE rlv.reading_list_id = rl.id) AS total_vehicles,
               (SELECT COUNT(DISTINCT mr.vehicle_id) FROM mileage_readings mr WHERE mr.reading_list_id = rl.id AND mr.status = 'validated') AS read_vehicles
        FROM reading_lists rl
        LEFT JOIN users u ON rl.assigned_to_agent_id = u.id
        ORDER BY rl.end_date ASC, rl.id DESC
    ");
    $stmt->execute();
} else {
    // Agent: Fetch only assigned lists
    $stmt = $pdo->prepare("
        SELECT rl.*, u.username AS agent_name,
               (SELECT COUNT(*) FROM reading_list_vehicles rlv WHERE rlv.reading_list_id = rl.id) AS total_vehicles,
               (SELECT COUNT(DISTINCT mr.vehicle_id) FROM mileage_readings mr WHERE mr.reading_list_id = rl.id AND mr.status = 'validated') AS read_vehicles
        FROM reading_lists rl
        LEFT JOIN users u ON rl.assigned_to_agent_id = u.id
        WHERE rl.assigned_to_agent_id = :agent_id
        ORDER BY rl.status DESC, rl.end_date ASC, rl.id DESC
    ");
    $stmt->execute([':agent_id' => $_SESSION['user_id']]);
}
$lists = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Reading Lists</title>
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
        .progress {
            height: 8px;
            border-radius: 4px;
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

        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Reading Lists</h1>
                <p class="text-muted small mb-0">
                    <?= is_admin() || is_manager() ? 'Plan checklists, monitor completion rates, and audit agent progress.' : 'Your assigned checklists to complete.' ?>
                </p>
            </div>
            <?php if (is_admin() || is_manager()): ?>
                <div class="mt-3 mt-md-0">
                    <a href="create.php" class="btn btn-primary">Create Reading List</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Table / Card List of checklists -->
        <div class="card p-4 bg-white">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="listTable">
                    <thead class="table-light">
                        <tr>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="0">List Title <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="1">Start Date <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="2">Deadline <span class="sort-arrow"></span></th>
                            <?php if (is_admin() || is_manager()): ?>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="3">Assigned Agent <span class="sort-arrow"></span></th>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="4">Progress <span class="sort-arrow"></span></th>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="5">Status <span class="sort-arrow"></span></th>
                            <?php else: ?>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="3">Progress <span class="sort-arrow"></span></th>
                                <th style="cursor: pointer; user-select: none;" class="sortable" data-column="4">Status <span class="sort-arrow"></span></th>
                            <?php endif; ?>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($lists)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">No reading lists found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($lists as $list): ?>
                                <?php
                                    $total = (int)$list['total_vehicles'];
                                    $read = (int)$list['read_vehicles'];
                                    $pct = $total > 0 ? round(($read / $total) * 100) : 0;
                                    
                                    // Status Badge & Late calculation
                                    $is_late = false;
                                    $status_badge = '';
                                    if ($list['status'] === 'completed') {
                                        $status_badge = '<span class="badge bg-success-subtle text-success border border-success">Completed</span>';
                                    } else {
                                        // Pending
                                        if ($list['end_date'] && strtotime($list['end_date']) < time()) {
                                            $is_late = true;
                                            $status_badge = '<span class="badge bg-danger text-white">Overdue</span>';
                                        } else {
                                            $status_badge = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning">Pending</span>';
                                        }
                                    }
                                ?>
                                <tr class="list-row">
                                    <td>
                                        <a href="view.php?id=<?= $list['id'] ?>" class="fw-bold text-decoration-none text-dark">
                                            <?= htmlspecialchars($list['title']) ?>
                                        </a>
                                    </td>
                                    <td class="small text-muted">
                                        <?= $list['start_date'] ? date('Y-m-d H:i', strtotime($list['start_date'])) : 'N/A' ?>
                                    </td>
                                    <td class="small text-muted">
                                        <?= $list['end_date'] ? date('Y-m-d H:i', strtotime($list['end_date'])) : 'N/A' ?>
                                    </td>
                                    <?php if (is_admin() || is_manager()): ?>
                                        <td>
                                            <span class="badge bg-light text-dark border">
                                                <?= htmlspecialchars($list['agent_name'] ?: 'Unassigned') ?>
                                            </span>
                                        </td>
                                    <?php endif; ?>
                                    <td style="min-width: 180px;">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1">
                                                <div class="progress-bar <?= $pct === 100 ? 'bg-success' : 'bg-primary' ?>" role="progressbar" style="width: <?= $pct ?>%;" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                            </div>
                                            <span class="small fw-bold text-muted"><?= $read ?>/<?= $total ?> (<?= $pct ?>%)</span>
                                        </div>
                                    </td>
                                    <td>
                                        <?= $status_badge ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="view.php?id=<?= $list['id'] ?>" class="btn btn-sm btn-outline-secondary">View Detail</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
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

    </div>

    <!-- Local Bootstrap JS -->
    <script src="../assets/js/bootstrap.min.js?v=2"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const table = document.getElementById('listTable');
            const pageSizeSelect = document.getElementById('pageSizeSelect');
            const paginationContainer = document.getElementById('tablePagination');
            
            if (table && pageSizeSelect && paginationContainer) {
                const tbody = table.querySelector('tbody');
                const headers = table.querySelectorAll('thead th.sortable');
                let currentPage = 1;
                let currentSortColumn = -1;
                let currentSortAsc = true;
                
                function getVisibleRows() {
                    return Array.from(tbody.querySelectorAll('tr.list-row'));
                }
                
                function render() {
                    const rows = getVisibleRows();
                    const totalRows = rows.length;
                    let limit = pageSizeSelect.value === 'all' ? totalRows : parseInt(pageSizeSelect.value, 10);
                    if (isNaN(limit) || limit <= 0) limit = 10;
                    
                    const totalPages = Math.ceil(totalRows / limit) || 1;
                    
                    if (currentPage > totalPages) currentPage = totalPages;
                    if (currentPage < 1) currentPage = 1;
                    
                    tbody.querySelectorAll('tr.list-row').forEach(row => {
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
                        
                        const allRows = Array.from(tbody.querySelectorAll('tr.list-row'));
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
                
                render();
            }
        });
    </script>
</body>
</html>
