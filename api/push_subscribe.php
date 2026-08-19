<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data || !isset($data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid subscription data']);
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$endpoint = $data['endpoint'];
$p256dh = $data['keys']['p256dh'];
$auth = $data['keys']['auth'];

try {
    // Insert or update subscription
    $stmt = $pdo->prepare("
        INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE 
            user_id = VALUES(user_id),
            p256dh = VALUES(p256dh),
            auth = VALUES(auth),
            updated_at = CURRENT_TIMESTAMP
    ");
    $stmt->execute([$user_id, $endpoint, $p256dh, $auth]);

    echo json_encode(['success' => true, 'message' => 'Subscription saved successfully']);
} catch (Exception $e) {
    if (function_exists('sims_log')) {
        sims_log('PUSH_SUBSCRIBE_ERROR', $e->getMessage());
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal server error']);
}
