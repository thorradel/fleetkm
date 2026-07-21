<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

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
