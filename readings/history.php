<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

// ----------------------------------------------------
// BUILD SEARCH & FILTER QUERY
// ----------------------------------------------------
$params = [];
$where_clauses = [];

// Access constraint: Agent can only see their own readings
if (is_agent()) {
    $where_clauses[] = "mr.agent_id = :session_agent_id";
    $params[':session_agent_id'] = $_SESSION['user_id'];
}

// Filters for Admin/Manager
if (is_admin() || is_manager()) {
    // Filter by vehicle plate
    if (!empty($_GET['plate'])) {
        $where_clauses[] = "v.plate LIKE :plate";
        $params[':plate'] = '%' . $_GET['plate'] . '%';
    }
    // Filter by agent
    if (!empty($_GET['agent_id']) && is_numeric($_GET['agent_id'])) {
        $where_clauses[] = "mr.agent_id = :agent_id";
        $params[':agent_id'] = (int)$_GET['agent_id'];
    }
    // Filter by date from
    if (!empty($_GET['date_from'])) {
        $where_clauses[] = "mr.reading_date >= :date_from";
        $params[':date_from'] = $_GET['date_from'] . ' 00:00:00';
    }
    // Filter by date to
    if (!empty($_GET['date_to'])) {
        $where_clauses[] = "mr.reading_date <= :date_to";
        $params[':date_to'] = $_GET['date_to'] . ' 23:59:59';
    }
}

$where_sql = "";
if (!empty($where_clauses)) {
    $where_sql = "WHERE " . implode(" AND ", $where_clauses);
}

// Fetch matching readings sorted from newest to oldest
$query_str = "
    SELECT mr.*, 
           v.plate, v.status AS vehicle_status,
           vm.brand, vm.model_name,
           u.username AS agent_name,
           uc.username AS corrector_name
    FROM mileage_readings mr
    JOIN vehicles v ON mr.vehicle_id = v.id
    JOIN vehicle_models vm ON v.model_id = vm.id
    JOIN users u ON mr.agent_id = u.id
    LEFT JOIN users uc ON mr.corrected_by = uc.id
    $where_sql
    ORDER BY mr.reading_date DESC, mr.id DESC
";

$stmt = $pdo->prepare($query_str);
$stmt->execute($params);
$readings = $stmt->fetchAll();

// ----------------------------------------------------
// CSV EXPORT HANDLER
// ----------------------------------------------------
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if (is_agent()) {
        // Stop unauthorized agent export of other data (though query already scopes it)
    }
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=mileage_history_' . date('Ymd_His') . '.csv');
    
    $output = fopen('php://output', 'w');
    // Add UTF-8 BOM for proper Excel display
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // Header
    fputcsv($output, [
        'Vehicle Plate', 
        'Brand & Model', 
        'Previous Mileage (km)', 
        'New Mileage (km)', 
        'Distance Traveled (km)', 
        'Agent Name', 
        'Date & Time', 
        'Input Mode', 
        'Status', 
        'Comment', 
        'Is Corrected', 
        'Original Mileage', 
        'Correction Reason', 
        'Corrected By', 
        'Corrected At'
    ]);
    
    foreach ($readings as $r) {
        $diff = $r['mileage_value'] - $r['previous_mileage'];
        
        $mode_label = 'Depuis une liste';
        if ($r['input_mode'] === 'manual') $mode_label = 'Recherche manuelle';
        elseif ($r['input_mode'] === 'ocr') $mode_label = 'Photo/OCR';
        elseif ($r['input_mode'] === 'dummy') $mode_label = 'Données fictives';
        
        fputcsv($output, [
            $r['plate'],
            $r['brand'] . ' ' . $r['model_name'],
            $r['previous_mileage'],
            $r['mileage_value'],
            $diff,
            $r['agent_name'],
            $r['reading_date'],
            $mode_label,
            ucfirst($r['status']),
            $r['comment'],
            $r['original_mileage'] !== null ? 'Yes' : 'No',
            $r['original_mileage'],
            $r['correction_reason'],
            $r['corrector_name'],
            $r['corrected_at']
        ]);
    }
    fclose($output);
    exit;
}

// Fetch agents list for filter dropdown
$agents = [];
if (is_admin() || is_manager()) {
    $stmt = $pdo->prepare("SELECT id, username FROM users WHERE role = 'agent' ORDER BY username ASC");
    $stmt->execute();
    $agents = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Mileage Readings History</title>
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

    <div class="container my-4">

        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Mileage Readings History</h1>
                <p class="text-muted small mb-0">
                    <?= is_admin() || is_manager() ? 'Audited registry of all odometer log entries across the entire fleet.' : 'Your submitted mileage readings.' ?>
                </p>
            </div>
            <?php if (is_admin() || is_manager()): ?>
                <div class="mt-3 mt-md-0">
                    <a href="?export=csv<?= isset($_GET['plate']) ? '&plate='.urlencode($_GET['plate']) : '' ?><?= isset($_GET['agent_id']) ? '&agent_id='.urlencode($_GET['agent_id']) : '' ?><?= isset($_GET['date_from']) ? '&date_from='.urlencode($_GET['date_from']) : '' ?><?= isset($_GET['date_to']) ? '&date_to='.urlencode($_GET['date_to']) : '' ?>" class="btn btn-outline-primary">Export CSV</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Filters Form for Admin/Manager -->
        <?php if (is_admin() || is_manager()): ?>
            <div class="card p-3 bg-white mb-4">
                <form method="get" action="history.php" class="row g-2">
                    <div class="col-md-3 col-6">
                        <input type="text" name="plate" class="form-control" placeholder="Search by Plate" value="<?= isset($_GET['plate']) ? htmlspecialchars($_GET['plate']) : '' ?>">
                    </div>
                    <div class="col-md-3 col-6">
                        <select name="agent_id" class="form-select">
                            <option value="">-- All Agents --</option>
                            <?php foreach ($agents as $ag): ?>
                                <option value="<?= $ag['id'] ?>" <?= (isset($_GET['agent_id']) && $_GET['agent_id'] == $ag['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($ag['username']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 col-6">
                        <input type="date" name="date_from" class="form-control" placeholder="From Date" value="<?= isset($_GET['date_from']) ? htmlspecialchars($_GET['date_from']) : '' ?>">
                    </div>
                    <div class="col-md-2 col-6">
                        <input type="date" name="date_to" class="form-control" placeholder="To Date" value="<?= isset($_GET['date_to']) ? htmlspecialchars($_GET['date_to']) : '' ?>">
                    </div>
                    <div class="col-md-2 col-12 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                        <a href="history.php" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- Readings History Table -->
        <div class="card p-4 bg-white">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="historyTable">
                    <thead class="table-light">
                        <tr>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="0">Vehicle Plate <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="1">Brand & Model <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="2">Previous (km) <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="3">New (km) <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="4">Distance (km) <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="5">Logged By <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="6">Date & Time <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="7">Input Mode <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="8">Notes <span class="sort-arrow"></span></th>
                            <?php if (is_admin() || is_manager()): ?>
                                <th class="text-end">Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($readings)): ?>
                            <tr>
                                <td colspan="<?= is_admin() || is_manager() ? 10 : 9 ?>" class="text-center py-4 text-muted">No mileage readings found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($readings as $r): ?>
                                <?php 
                                    $diff = $r['mileage_value'] - $r['previous_mileage'];
                                    
                                    // Saisie mode translation
                                    $mode_text = 'Liste';
                                    if ($r['input_mode'] === 'manual') $mode_text = 'Manuel';
                                    elseif ($r['input_mode'] === 'ocr') $mode_text = 'Photo/OCR';
                                    elseif ($r['input_mode'] === 'dummy') $mode_text = 'Fictive';

                                    $is_corrected = ($r['original_mileage'] !== null);
                                ?>
                                <tr class="reading-row">
                                    <td class="text-monospace fw-bold text-primary">
                                        <?= htmlspecialchars($r['plate']) ?>
                                    </td>
                                    <td><?= htmlspecialchars($r['brand'] . ' ' . $r['model_name']) ?></td>
                                    <td><?= number_format($r['previous_mileage'], 0, ',', ' ') ?></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-1">
                                            <span><?= number_format($r['mileage_value'], 0, ',', ' ') ?></span>
                                            <?php if ($is_corrected): ?>
                                                <span class="badge bg-warning text-dark border border-warning" title="Corrected by <?= htmlspecialchars($r['corrector_name']) ?>. Original: <?= number_format($r['original_mileage'], 0, ',', ' ') ?> km. Reason: <?= htmlspecialchars($r['correction_reason']) ?>" style="cursor: help;">Corrected</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="fw-bold <?= $diff < 0 ? 'text-danger' : 'text-success' ?>">
                                        <?= ($diff >= 0 ? '+' : '') . number_format($diff, 0, ',', ' ') ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border"><?= htmlspecialchars($r['agent_name']) ?></span>
                                    </td>
                                    <td class="small text-muted"><?= date('Y-m-d H:i', strtotime($r['reading_date'])) ?></td>
                                    <td>
                                        <span class="text-muted small"><?= $mode_text ?></span>
                                    </td>
                                    <td class="small text-muted" style="max-width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                        <?= htmlspecialchars($r['comment'] ?: '') ?>
                                    </td>
                                    <?php if (is_admin() || is_manager()): ?>
                                        <td class="text-end">
                                            <a href="correct.php?id=<?= $r['id'] ?>" class="btn btn-sm btn-warning text-dark fw-semibold">Correct</a>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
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
    <script src="../assets/js/bootstrap.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const table = document.getElementById('historyTable');
            const pageSizeSelect = document.getElementById('pageSizeSelect');
            const paginationContainer = document.getElementById('tablePagination');
            
            if (table && pageSizeSelect && paginationContainer) {
                const tbody = table.querySelector('tbody');
                const headers = table.querySelectorAll('thead th.sortable');
                let currentPage = 1;
                let currentSortColumn = -1;
                let currentSortAsc = true;
                
                function getVisibleRows() {
                    return Array.from(tbody.querySelectorAll('tr.reading-row'));
                }
                
                function render() {
                    const rows = getVisibleRows();
                    const totalRows = rows.length;
                    let limit = pageSizeSelect.value === 'all' ? totalRows : parseInt(pageSizeSelect.value, 10);
                    if (isNaN(limit) || limit <= 0) limit = 10;
                    
                    const totalPages = Math.ceil(totalRows / limit) || 1;
                    
                    if (currentPage > totalPages) currentPage = totalPages;
                    if (currentPage < 1) currentPage = 1;
                    
                    tbody.querySelectorAll('tr.reading-row').forEach(row => {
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
                        
                        const allRows = Array.from(tbody.querySelectorAll('tr.reading-row'));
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
