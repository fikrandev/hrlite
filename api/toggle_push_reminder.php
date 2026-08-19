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

if (!isset($data['enable'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid data']);
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$enable = $data['enable'] ? 1 : 0;

try {
    $stmt = $pdo->prepare("UPDATE users SET enable_journal_reminder = ? WHERE id = ?");
    $stmt->execute([$enable, $user_id]);

    echo json_encode(['success' => true, 'message' => 'Pengaturan notifikasi berhasil diperbarui']);
} catch (Exception $e) {
    if (function_exists('sims_log')) {
        sims_log('TOGGLE_PUSH_ERROR', $e->getMessage());
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal server error']);
}
