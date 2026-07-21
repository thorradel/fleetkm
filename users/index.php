<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

// Strictly reserved to Admin
if (!is_admin()) {
    header("Location: ../dashboard.php");
    exit;
}

require_once __DIR__ . '/../config/database.php';

// Toggle user status handler
if (isset($_GET['toggle_status']) && is_numeric($_GET['toggle_status'])) {
    $target_user_id = (int)$_GET['toggle_status'];
    // Prevent admin from suspending themselves
    if ($target_user_id !== (int)$_SESSION['user_id']) {
        $stmt = $pdo->prepare("SELECT role, status FROM users WHERE id = :id");
        $stmt->execute([':id' => $target_user_id]);
        $target_user = $stmt->fetch();
        // Prevent suspending any admin user
        if ($target_user && $target_user['role'] !== 'admin') {
            $new_status = ($target_user['status'] === 'active') ? 'suspended' : 'active';
            $stmt = $pdo->prepare("UPDATE users SET status = :status WHERE id = :id");
            $stmt->execute([':status' => $new_status, ':id' => $target_user_id]);
        }
    }
    header("Location: index.php");
    exit;
}

// Fetch users with their departments
$stmt = $pdo->prepare("
    SELECT u.*, d.name AS department_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    ORDER BY u.username ASC
");
$stmt->execute();
$users = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FleetKM - Personnel Registry</title>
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
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            border: 1px solid rgba(0,0,0,0.125);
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

    <div class="container my-4">

        <!-- Welcome Message -->
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Personnel Registry</h1>
                <p class="text-muted small mb-0">Manage accounts, department attachments, access roles, and status controls.</p>
            </div>
            <div class="mt-3 mt-md-0">
                <a href="create.php" class="btn btn-primary">Add New User</a>
            </div>
        </div>

        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'created'): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <strong>Success!</strong> The user has been successfully created.
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'updated'): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <strong>Success!</strong> The user has been successfully updated.
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'pwd_reset'): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <strong>Success!</strong> The password has been successfully reset.
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="card p-4 bg-white mb-4">
            <!-- Search & Filter Controls -->
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label for="userSearch" class="form-label small fw-semibold text-muted">Search User</label>
                    <input type="text" id="userSearch" class="form-control" placeholder="Search by username, email, or department...">
                </div>
                <div class="col-md-3">
                    <label for="filterRole" class="form-label small fw-semibold text-muted">Role</label>
                    <select id="filterRole" class="form-select">
                        <option value="">All Roles</option>
                        <option value="admin">Admin</option>
                        <option value="manager">Manager</option>
                        <option value="agent">Agent</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="filterStatus" class="form-label small fw-semibold text-muted">Status</label>
                    <select id="filterStatus" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle" id="userTable">
                    <thead class="table-light">
                        <tr>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="0">Username <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="1">Email Address <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="2">Role <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="3">Department <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="4">API Key <span class="sort-arrow"></span></th>
                            <th style="cursor: pointer; user-select: none;" class="sortable" data-column="5">Status <span class="sort-arrow"></span></th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">No users found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $user): ?>
                                <tr class="user-row"
                                    data-username="<?= htmlspecialchars(strtolower($user['username'])) ?>"
                                    data-email="<?= htmlspecialchars(strtolower($user['email'])) ?>"
                                    data-role="<?= htmlspecialchars($user['role']) ?>"
                                    data-dept="<?= htmlspecialchars(strtolower($user['department_name'] ?: 'Unassigned')) ?>"
                                    data-status="<?= htmlspecialchars($user['status']) ?>">
                                    <td class="fw-bold text-dark"><?= htmlspecialchars($user['username']) ?></td>
                                    <td class="text-muted small"><?= htmlspecialchars($user['email'] ?: 'No email registered') ?></td>
                                    <td>
                                        <?php if ($user['role'] === 'admin'): ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger">Admin</span>
                                        <?php elseif ($user['role'] === 'manager'): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning">Manager</span>
                                        <?php else: ?>
                                            <span class="badge bg-info-subtle text-info-emphasis border border-info">Agent</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border">
                                            <?= htmlspecialchars($user['department_name'] ?: 'Unassigned') ?>
                                        </span>
                                    </td>
                                    <td class="font-monospace small">
                                        <?php if (!empty($user['api_key'])): ?>
                                            <span title="Click to copy API Key: <?= htmlspecialchars($user['api_key']) ?>" class="cursor-pointer text-primary user-select-none" style="cursor: pointer;" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($user['api_key']) ?>'); alert('API Key copied to clipboard!');">
                                                <?= htmlspecialchars(substr($user['api_key'], 0, 6) . '...' . substr($user['api_key'], -4)) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">None</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($user['status'] === 'active'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success">Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary">Suspended</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-group">
                                            <a href="edit.php?id=<?= $user['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                            <a href="reset_password.php?id=<?= $user['id'] ?>" class="btn btn-sm btn-outline-secondary">Reset Pwd</a>
                                            <?php if ($user['id'] !== $_SESSION['user_id'] && $user['role'] !== 'admin'): ?>
                                                <?php if ($user['status'] === 'active'): ?>
                                                    <a href="index.php?toggle_status=<?= $user['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to suspend this user?');">Suspend</a>
                                                <?php else: ?>
                                                    <a href="index.php?toggle_status=<?= $user['id'] ?>" class="btn btn-sm btn-outline-success">Activate</a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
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
    <script src="../assets/js/bootstrap.min.js?v=3"></script>

    <!-- Client-Side Search and Filters Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('userSearch');
            const roleFilter = document.getElementById('filterRole');
            const statusFilter = document.getElementById('filterStatus');

            function applyFilters() {
                const query = searchInput.value.toLowerCase().trim();
                const selectedRole = roleFilter.value;
                const selectedStatus = statusFilter.value;

                const rows = document.querySelectorAll('#userTable tbody tr.user-row');
                rows.forEach(row => {
                    const username = row.getAttribute('data-username');
                    const email = row.getAttribute('data-email');
                    const role = row.getAttribute('data-role');
                    const dept = row.getAttribute('data-dept');
                    const status = row.getAttribute('data-status');

                    const matchesSearch = !query || username.includes(query) || email.includes(query) || dept.includes(query);
                    const matchesRole = !selectedRole || role === selectedRole;
                    const matchesStatus = !selectedStatus || status === selectedStatus;

                    if (matchesSearch && matchesRole && matchesStatus) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                });
            }

            // --- Client-Side Pagination & Sorting ---
            const table = document.getElementById('userTable');
            const pageSizeSelect = document.getElementById('pageSizeSelect');
            const paginationContainer = document.getElementById('tablePagination');
            
            if (table && pageSizeSelect && paginationContainer) {
                const tbody = table.querySelector('tbody');
                const headers = table.querySelectorAll('thead th.sortable');
                let currentPage = 1;
                let currentSortColumn = -1;
                let currentSortAsc = true;
                
                function getVisibleRows() {
                    return Array.from(tbody.querySelectorAll('tr.user-row')).filter(row => {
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
                    Array.from(tbody.querySelectorAll('tr.user-row')).forEach(row => {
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
                        
                        const allRows = Array.from(tbody.querySelectorAll('tr.user-row'));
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
                
                // Integrate with original filters
                const searchInput = document.getElementById('userSearch');
                const roleFilter = document.getElementById('filterRole');
                const statusFilter = document.getElementById('filterStatus');
                
                function applyFiltersAndResetPagination() {
                    const query = searchInput.value.toLowerCase().trim();
                    const selectedRole = roleFilter.value;
                    const selectedStatus = statusFilter.value;
                    
                    const rows = tbody.querySelectorAll('tr.user-row');
                    rows.forEach(row => {
                        const username = row.getAttribute('data-username');
                        const email = row.getAttribute('data-email');
                        const role = row.getAttribute('data-role');
                        const dept = row.getAttribute('data-dept');
                        const status = row.getAttribute('data-status');
                        
                        const matchesSearch = !query || username.includes(query) || email.includes(query) || dept.includes(query);
                        const matchesRole = !selectedRole || role === selectedRole;
                        const matchesStatus = !selectedStatus || status === selectedStatus;
                        
                        if (matchesSearch && matchesRole && matchesStatus) {
                            row.removeAttribute('data-filtered-out');
                        } else {
                            row.setAttribute('data-filtered-out', 'true');
                        }
                    });
                    currentPage = 1;
                    render();
                }
                
                if (searchInput) {
                    searchInput.removeEventListener('input', applyFilters);
                    searchInput.addEventListener('input', applyFiltersAndResetPagination);
                }
                if (roleFilter) {
                    roleFilter.removeEventListener('change', applyFilters);
                    roleFilter.addEventListener('change', applyFiltersAndResetPagination);
                }
                if (statusFilter) {
                    statusFilter.removeEventListener('change', applyFilters);
                    statusFilter.addEventListener('change', applyFiltersAndResetPagination);
                }
                
                // Trigger initial render
                render();
            }
        });
    </script>
</body>
</html>
