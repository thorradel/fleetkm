<?php
// Set JSON output headers
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';

// Retrieve API Key from HTTP headers or request parameters
$api_key = null;
if (isset($_SERVER['HTTP_X_API_KEY'])) {
    $api_key = $_SERVER['HTTP_X_API_KEY'];
} elseif (isset($_REQUEST['api_key'])) {
    $api_key = $_REQUEST['api_key'];
}

if (empty($api_key)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'API Key is missing. Please provide it via X-API-KEY header or api_key parameter.']);
    exit;
}

// Fetch user matching the API Key
$stmt = $pdo->prepare("SELECT * FROM users WHERE api_key = :api_key");
$stmt->execute([':api_key' => $api_key]);
$api_user = $stmt->fetch();

if (!$api_user) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Invalid API Key.']);
    exit;
}

if ($api_user['status'] === 'suspended') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Your account is suspended. API access denied.']);
    exit;
}
?>
