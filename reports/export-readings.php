<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

// BUILD SEARCH & FILTER QUERY (Same as readings/history.php)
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

// Set headers for download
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
