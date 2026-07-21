<?php
require_once __DIR__ . '/auth.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $vehicle_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if ($vehicle_id > 0) {
        $stmt = $pdo->prepare("
            SELECT v.*, vm.brand, vm.model_name, d.name AS department_name
            FROM vehicles v
            JOIN vehicle_models vm ON v.model_id = vm.id
            LEFT JOIN departments d ON v.department_id = d.id
            WHERE v.id = :id
        ");
        $stmt->execute([':id' => $vehicle_id]);
        $vehicle = $stmt->fetch();
        
        if (!$vehicle) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Vehicle not found.']);
            exit;
        }
        
        echo json_encode(['success' => true, 'data' => $vehicle]);
        exit;
    } else {
        // Query list of vehicles
        $where_clauses = ["v.status = 'active'"];
        $params = [];
        
        if (!empty($_GET['plate'])) {
            $where_clauses[] = "v.plate LIKE :plate";
            $params[':plate'] = '%' . $_GET['plate'] . '%';
        }
        if (!empty($_GET['department_id']) && is_numeric($_GET['department_id'])) {
            $where_clauses[] = "v.department_id = :department_id";
            $params[':department_id'] = (int)$_GET['department_id'];
        }
        
        $where_sql = implode(" AND ", $where_clauses);
        
        $stmt = $pdo->prepare("
            SELECT v.*, vm.brand, vm.model_name, d.name AS department_name
            FROM vehicles v
            JOIN vehicle_models vm ON v.model_id = vm.id
            LEFT JOIN departments d ON v.department_id = d.id
            WHERE $where_sql
            ORDER BY v.plate ASC
        ");
        $stmt->execute($params);
        $vehicles = $stmt->fetchAll();
        
        echo json_encode(['success' => true, 'count' => count($vehicles), 'data' => $vehicles]);
        exit;
    }
} elseif ($method === 'POST') {
    // Inserts or Modifies
    if ($api_user['role'] !== 'admin' && $api_user['role'] !== 'manager') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Forbidden. Only Admins and Managers can create or edit vehicles.']);
        exit;
    }
    
    // Read input (support JSON raw input or form-urlencoded)
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        $input = $_POST;
    }
    
    $vehicle_id = isset($input['id']) ? (int)$input['id'] : 0;
    $plate = isset($input['plate']) ? trim($input['plate']) : '';
    $vin = isset($input['vin']) ? trim($input['vin']) : '';
    $model_id = isset($input['model_id']) ? (int)$input['model_id'] : 0;
    $type_vehicule = isset($input['type_vehicule']) ? $input['type_vehicule'] : 'voiture';
    $department_id = isset($input['department_id']) && $input['department_id'] !== '' ? (int)$input['department_id'] : null;
    $dummy_driver = isset($input['dummy_driver']) ? trim($input['dummy_driver']) : '';
    $ownership_type = isset($input['ownership_type']) ? $input['ownership_type'] : 'entreprise';
    $status = isset($input['status']) ? $input['status'] : 'active';
    $service_start_date = isset($input['service_start_date']) && $input['service_start_date'] !== '' ? $input['service_start_date'] : null;
    
    // Validations
    if (empty($plate)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'License plate is required.']);
        exit;
    }
    if ($model_id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Valid model_id is required.']);
        exit;
    }
    
    // Normalize plate
    $plate_normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $plate));
    
    if ($vehicle_id > 0) {
        // EDIT EXISTING VEHICLE
        $stmt = $pdo->prepare("SELECT * FROM vehicles WHERE id = :id");
        $stmt->execute([':id' => $vehicle_id]);
        $vehicle = $stmt->fetch();
        
        if (!$vehicle) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Vehicle not found.']);
            exit;
        }
        
        // Uniqueness check
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM vehicles WHERE plate_normalized = :plate_normalized AND id != :id");
        $stmt->execute([':plate_normalized' => $plate_normalized, ':id' => $vehicle_id]);
        if ($stmt->fetchColumn() > 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'A vehicle with this license plate already exists.']);
            exit;
        }
        
        // Update database
        $stmt = $pdo->prepare("
            UPDATE vehicles 
            SET plate = :plate, 
                plate_normalized = :plate_normalized, 
                vin = :vin, 
                model_id = :model_id, 
                type_vehicule = :type_vehicule, 
                department_id = :department_id, 
                dummy_driver = :dummy_driver, 
                ownership_type = :ownership_type, 
                service_start_date = :service_start_date, 
                status = :status
            WHERE id = :id
        ");
        
        $params = [
            ':plate' => $plate,
            ':plate_normalized' => $plate_normalized,
            ':vin' => !empty($vin) ? $vin : null,
            ':model_id' => $model_id,
            ':type_vehicule' => $type_vehicule,
            ':department_id' => $department_id,
            ':dummy_driver' => !empty($dummy_driver) ? $dummy_driver : null,
            ':ownership_type' => $ownership_type,
            ':service_start_date' => $service_start_date,
            ':status' => $status,
            ':id' => $vehicle_id
        ];
        
        if ($stmt->execute($params)) {
            // Log action
            $details = "Updated vehicle '{$plate}' via API (User: {$api_user['username']}, ID: {$api_user['id']})";
            $log_stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, details) VALUES (:user_id, :action, :details)");
            $log_stmt->execute([':user_id' => $api_user['id'], ':action' => 'API Edit Vehicle', ':details' => $details]);
            
            echo json_encode(['success' => true, 'message' => 'Vehicle updated successfully.']);
            exit;
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Failed to update vehicle.']);
            exit;
        }
    } else {
        // CREATE NEW VEHICLE
        $current_mileage = isset($input['current_mileage']) ? (int)$input['current_mileage'] : 0;
        if ($current_mileage < 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Initial mileage cannot be negative.']);
            exit;
        }
        
        // Uniqueness check
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM vehicles WHERE plate_normalized = :plate_normalized");
        $stmt->execute([':plate_normalized' => $plate_normalized]);
        if ($stmt->fetchColumn() > 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'A vehicle with this license plate already exists.']);
            exit;
        }
        
        // Insert database
        $stmt = $pdo->prepare("
            INSERT INTO vehicles (plate, plate_normalized, vin, model_id, type_vehicule, department_id, dummy_driver, ownership_type, service_start_date, current_mileage, status)
            VALUES (:plate, :plate_normalized, :vin, :model_id, :type_vehicule, :department_id, :dummy_driver, :ownership_type, :service_start_date, :current_mileage, :status)
        ");
        
        $params = [
            ':plate' => $plate,
            ':plate_normalized' => $plate_normalized,
            ':vin' => !empty($vin) ? $vin : null,
            ':model_id' => $model_id,
            ':type_vehicule' => $type_vehicule,
            ':department_id' => $department_id,
            ':dummy_driver' => !empty($dummy_driver) ? $dummy_driver : null,
            ':ownership_type' => $ownership_type,
            ':service_start_date' => $service_start_date,
            ':current_mileage' => $current_mileage,
            ':status' => $status
        ];
        
        if ($stmt->execute($params)) {
            $new_id = $pdo->lastInsertId();
            // Log action
            $details = "Created vehicle '{$plate}' via API (User: {$api_user['username']}, ID: {$api_user['id']}, Initial Mileage: {$current_mileage} km)";
            $log_stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, details) VALUES (:user_id, :action, :details)");
            $log_stmt->execute([':user_id' => $api_user['id'], ':action' => 'API Create Vehicle', ':details' => $details]);
            
            echo json_encode(['success' => true, 'message' => 'Vehicle created successfully.', 'vehicle_id' => $new_id]);
            exit;
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Failed to create vehicle.']);
            exit;
        }
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed. Only GET and POST are supported.']);
    exit;
}
?>
