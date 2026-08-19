<?php
/**
 * SIMS — API Guard Middleware
 * Centralized authentication, CSRF, rate-limiting, and error handling for JSON APIs.
 *
 * Usage in any api/*.php file:
 *   require_once dirname(__DIR__) . '/includes/api_guard.php';
 *   $api = api_guard();               // Returns ['employee_id' => int, 'user_id' => int, 'user' => array]
 *   // ... handle action ...
 *
 * Features:
 *   - Session-based auth check
 *   - CSRF validation for POST/PUT/DELETE requests
 *   - Session-based rate limiting (configurable)
 *   - Secure JSON error responses (no DB detail leakage)
 *   - Employee ID auto-resolution
 *
 * @since 1.1.0
 */

// Ensure core dependencies are loaded.
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

// Disable error reporting for APIs to prevent HTML warnings breaking JSON responses.
// Any fatal errors will be caught by the try-catch block in api_handle() or logged.
error_reporting(0);
ini_set('display_errors', '0');

// Always respond with JSON.
header('Content-Type: application/json; charset=utf-8');

/**
 * Send a JSON error response and exit.
 */
function api_error(string $message, int $http_code = 400): void
{
    http_response_code($http_code);
    echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send a JSON success response and exit.
 */
function api_success($data = null, string $message = 'OK', int $http_code = 200): void
{
    http_response_code($http_code);
    $response = ['success' => true, 'message' => $message];
    if ($data !== null) {
        if (is_array($data) && !isset($data[0]) && !empty($data)) {
            $response = array_merge($response, $data);
        } else {
            $response['data'] = $data;
        }
    }
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Wrap an API handler in a try-catch that produces safe error messages.
 *
 * @param callable $handler Function containing the API logic.
 */
function api_handle(callable $handler): void
{
    try {
        $handler();
    } catch (\Throwable $e) {
        // Log the real error for debugging.
        if (function_exists('sims_log')) {
            sims_log('API_ERROR', $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
        }

        // In debug mode, show the real error.
        if (defined('APP_DEBUG') && APP_DEBUG) {
            api_error('Database error: ' . $e->getMessage(), 500);
        }

        // In production, show a generic message.
        api_error('Terjadi kesalahan pada server. Silakan coba lagi.', 500);
    }
}

/**
 * Simple session-based rate limiter.
 *
 * @param string $key       Unique key for the rate limit bucket.
 * @param int    $max_hits  Maximum requests allowed in the window.
 * @param int    $window_s  Time window in seconds.
 * @return bool True if rate limit exceeded.
 */
function api_rate_limited(string $key = 'api_global', int $max_hits = 60, int $window_s = 60): bool
{
    $now = time();
    $bucket_key = '_rate_' . $key;

    if (!isset($_SESSION[$bucket_key]) || !is_array($_SESSION[$bucket_key])) {
        $_SESSION[$bucket_key] = ['count' => 0, 'reset_at' => $now + $window_s];
    }

    $bucket = &$_SESSION[$bucket_key];

    // Reset window if expired.
    if ($now >= $bucket['reset_at']) {
        $bucket['count'] = 0;
        $bucket['reset_at'] = $now + $window_s;
    }

    $bucket['count']++;

    if ($bucket['count'] > $max_hits) {
        return true; // Rate limited.
    }

    return false;
}

/**
 * Main guard function. Call at the top of every API endpoint.
 *
 * Options:
 *   'require_employee' => bool (default true) — Require user to have an employee record.
 *   'require_csrf'     => bool (default true) — Validate CSRF on mutating methods.
 *   'rate_limit'       => int  (default 60)   — Max requests per minute.
 *   'allowed_methods'  => array (default ['GET','POST']) — Allowed HTTP methods.
 *
 * @return array ['user_id' => int, 'employee_id' => int|null, 'user' => array]
 */
function api_guard(array $options = []): array
{
    global $pdo;

    $require_employee = $options['require_employee'] ?? true;
    $require_csrf = $options['require_csrf'] ?? true;
    $rate_limit = $options['rate_limit'] ?? 60;
    $allowed_methods = $options['allowed_methods'] ?? ['GET', 'POST'];

    // ── Method check ───────────────────────────────────────────
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($method, $allowed_methods, true)) {
        api_error('Method not allowed.', 405);
    }

    // ── Auth check ─────────────────────────────────────────────
    if (!isset($_SESSION['user_id'])) {
        api_error('Unauthorized. Silakan login terlebih dahulu.', 401);
    }

    // ── Rate limit ─────────────────────────────────────────────
    if ($rate_limit > 0) {
        $rate_key = 'api_' . basename($_SERVER['SCRIPT_FILENAME'] ?? 'global');
        if (api_rate_limited($rate_key, $rate_limit, 60)) {
            api_error('Terlalu banyak request. Silakan tunggu sebentar.', 429);
        }
    }

    // ── CSRF for mutating methods ──────────────────────────────
    $mutating_methods = ['POST', 'PUT', 'PATCH', 'DELETE'];
    if ($require_csrf && in_array($method, $mutating_methods, true)) {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $token)) {
            api_error('Token keamanan tidak valid. Silakan refresh halaman.', 403);
        }
    }

    // ── Resolve employee ───────────────────────────────────────
    $user_id = (int) $_SESSION['user_id'];
    $employee_id = null;
    $user_row = null;

    if ($require_employee && isset($pdo)) {
        try {
            $stmt = $pdo->prepare("
                SELECT u.employee_id, e.full_name
                FROM users u
                LEFT JOIN employees e ON e.id = u.employee_id
                WHERE u.id = ?
                LIMIT 1
            ");
            $stmt->execute([$user_id]);
            $user_row = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$user_row || !$user_row['employee_id']) {
                api_error('Data pegawai tidak ditemukan.', 403);
            }

            $employee_id = (int) $user_row['employee_id'];
        } catch (\Throwable $e) {
            if (function_exists('sims_log')) {
                sims_log('API_ERROR', 'Employee resolution failed: ' . $e->getMessage());
            }
            api_error('Gagal memuat data pengguna.', 500);
        }
    }

    return [
        'user_id' => $user_id,
        'employee_id' => $employee_id,
        'user' => $user_row ?: [],
    ];
}
