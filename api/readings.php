<?php
require_once __DIR__ . '/auth.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // BUILD SEARCH & FILTER QUERY (Same as readings/history.php)
    $params = [];
    $where_clauses = [];

    // Access constraint: Agent can only see their own readings
    if ($api_user['role'] === 'agent') {
        $where_clauses[] = "mr.agent_id = :session_agent_id";
        $params[':session_agent_id'] = $api_user['id'];
    }

    // Filters for Admin/Manager
    if ($api_user['role'] === 'admin' || $api_user['role'] === 'manager') {
        if (!empty($_GET['plate'])) {
            $where_clauses[] = "v.plate LIKE :plate";
            $params[':plate'] = '%' . $_GET['plate'] . '%';
        }
        if (!empty($_GET['agent_id']) && is_numeric($_GET['agent_id'])) {
            $where_clauses[] = "mr.agent_id = :agent_id";
            $params[':agent_id'] = (int)$_GET['agent_id'];
        }
        if (!empty($_GET['date_from'])) {
            $where_clauses[] = "mr.reading_date >= :date_from";
            $params[':date_from'] = $_GET['date_from'] . ' 00:00:00';
        }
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
               v.plate,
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

    echo json_encode(['success' => true, 'count' => count($readings), 'data' => $readings]);
    exit;

} elseif ($method === 'POST') {
    // Read input (support JSON raw input or standard POST fields)
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        $input = $_POST;
    }

    $v_id = isset($input['vehicle_id']) ? (int)$input['vehicle_id'] : 0;
    $l_id = isset($input['list_id']) && $input['list_id'] !== '' ? (int)$input['list_id'] : null;
    $mileage_value = isset($input['mileage_value']) ? (int)$input['mileage_value'] : 0;
    $comment = isset($input['comment']) ? trim($input['comment']) : '';
    $reading_date = date('Y-m-d H:i:s');

    if ($v_id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'vehicle_id is required.']);
        exit;
    }

    // Fetch the target vehicle
    $stmt = $pdo->prepare("SELECT * FROM vehicles WHERE id = :id");
    $stmt->execute([':id' => $v_id]);
    $target_vehicle = $stmt->fetch();

    if (!$target_vehicle) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Vehicle not found.']);
        exit;
    }

    $current_mileage = (int)$target_vehicle['current_mileage'];

    // Validation checks
    if ($mileage_value <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Odometer mileage must be a positive number.']);
        exit;
    }

    if ($mileage_value < $current_mileage) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "New mileage ({$mileage_value} km) cannot be lower than the last recorded mileage ({$current_mileage} km)."]);
        exit;
    }

    // Mileage gap check (>1000 km requires a comment)
    $gap = $mileage_value - $current_mileage;
    if ($gap > 1000 && empty($comment)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "An important mileage gap of {$gap} km was detected. You MUST provide an explanatory comment."]);
        exit;
    }

    // Insert reading & update vehicle inside database transaction
    $pdo->beginTransaction();
    try {
        // 1. Insert Mileage Reading
        $stmt_read = $pdo->prepare("
            INSERT INTO mileage_readings (vehicle_id, previous_mileage, reading_list_id, agent_id, mileage_value, input_mode, comment, reading_date, status)
            VALUES (:vehicle_id, :previous_mileage, :reading_list_id, :agent_id, :mileage_value, 'manual', :comment, :reading_date, 'validated')
        ");
        $stmt_read->execute([
            ':vehicle_id' => $v_id,
            ':previous_mileage' => $current_mileage,
            ':reading_list_id' => $l_id > 0 ? $l_id : null,
            ':agent_id' => $api_user['id'],
            ':mileage_value' => $mileage_value,
            ':comment' => $comment,
            ':reading_date' => $reading_date
        ]);

        // 2. Update Vehicle Odometer
        $stmt_veh = $pdo->prepare("
            UPDATE vehicles 
            SET current_mileage = :mileage, last_reading_date = :date, status = 'active'
            WHERE id = :id
        ");
        $stmt_veh->execute([
            ':mileage' => $mileage_value,
            ':date' => $reading_date,
            ':id' => $v_id
        ]);

        // 3. Resolve Reading List completion rate
        if ($l_id > 0) {
            // Count total vehicles in checklist
            $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM reading_list_vehicles WHERE reading_list_id = :list_id");
            $stmt_count->execute([':list_id' => $l_id]);
            $total_vehicles_in_list = (int)$stmt_count->fetchColumn();

            // Count vehicles read in this checklist
            $stmt_reads = $pdo->prepare("
                SELECT COUNT(DISTINCT rlv.vehicle_id) 
                FROM reading_list_vehicles rlv
                JOIN mileage_readings mr ON rlv.reading_list_id = mr.reading_list_id AND rlv.vehicle_id = mr.vehicle_id
                WHERE rlv.reading_list_id = :list_id
            ");
            $stmt_reads->execute([':list_id' => $l_id]);
            $read_vehicles_in_list = (int)$stmt_reads->fetchColumn();

            if ($read_vehicles_in_list >= $total_vehicles_in_list) {
                $stmt_complete = $pdo->prepare("UPDATE reading_lists SET status = 'completed' WHERE id = :list_id");
                $stmt_complete->execute([':list_id' => $l_id]);
            }
        }

        // Commit Transaction
        $pdo->commit();

        echo json_encode(['success' => true, 'message' => 'Mileage reading recorded successfully.']);
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to record reading: ' . $e->getMessage()]);
        exit;
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed. Only GET and POST are supported.']);
    exit;
}
?>
