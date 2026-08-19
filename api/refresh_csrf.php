<?php
/**
 * API Endpoint to refresh CSRF token
 * Used by mobile JS to transparently recover from expired sessions
 */

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Auto-login via remember me cookie if session expired
if (!isset($_SESSION['user_id'])) {
    if (function_exists('attempt_remember_login')) {
        attempt_remember_login();
    }
}

header('Content-Type: application/json');

if (isset($_SESSION['user_id'])) {
    echo json_encode([
        'success' => true,
        'csrf_token' => csrf_token()
    ]);
} else {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized'
    ]);
}
