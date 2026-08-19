<?php
/**
 * SIMS — Centralized Error & Exception Handler
 * Provides production-safe error display with file-based logging.
 *
 * In production (APP_DEBUG=false):
 *   - User sees generic "something went wrong" message.
 *   - Full details are written to log file.
 *
 * In development (APP_DEBUG=true):
 *   - Full error details are displayed on screen.
 *
 * Log files are stored in: uploads/logs/error_YYYY-MM-DD.log
 *
 * @since 1.1.0
 */

// Prevent direct access.
if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Get the log directory path, create it if missing.
 */
function sims_log_directory(): string
{
    // Prefer APP_ROOT if available, otherwise derive from this file.
    $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__);
    $log_dir = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'logs';

    if (!is_dir($log_dir)) {
        @mkdir($log_dir, 0775, true);

        // Protect log directory with .htaccess
        $htaccess = $log_dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }
    }

    return $log_dir;
}

/**
 * Write a log entry to the daily log file.
 *
 * @param string $level   E.g. ERROR, WARNING, NOTICE, INFO
 * @param string $message Human-readable message
 * @param array  $context Optional extra data (file, line, trace, etc.)
 */
function sims_log(string $level, string $message, array $context = []): void
{
    $log_dir = sims_log_directory();
    $log_file = $log_dir . DIRECTORY_SEPARATOR . 'error_' . date('Y-m-d') . '.log';

    $timestamp = date('Y-m-d H:i:s');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
    $uri = $_SERVER['REQUEST_URI'] ?? 'N/A';
    $user_id = $_SESSION['user_id'] ?? 'guest';

    $entry = "[{$timestamp}] [{$level}] [{$ip}] [user:{$user_id}] [{$uri}] {$message}";

    if (!empty($context['file'])) {
        $entry .= " in {$context['file']}";
    }
    if (!empty($context['line'])) {
        $entry .= ":{$context['line']}";
    }
    if (!empty($context['trace'])) {
        $entry .= "\n  Stack trace:\n  " . str_replace("\n", "\n  ", $context['trace']);
    }

    $entry .= "\n";

    @file_put_contents($log_file, $entry, FILE_APPEND | LOCK_EX);

    // Auto-cleanup: remove log files older than 30 days (run infrequently).
    static $cleaned = false;
    if (!$cleaned) {
        $cleaned = true;
        sims_log_cleanup($log_dir, 30);
    }
}

/**
 * Remove log files older than $days_to_keep.
 */
function sims_log_cleanup(string $log_dir, int $days_to_keep = 30): void
{
    // Only run cleanup ~1% of requests to avoid I/O overhead.
    if (mt_rand(1, 100) > 1) {
        return;
    }

    $cutoff = time() - ($days_to_keep * 86400);
    $files = @glob($log_dir . DIRECTORY_SEPARATOR . 'error_*.log');

    if (!is_array($files)) {
        return;
    }

    foreach ($files as $file) {
        if (@filemtime($file) < $cutoff) {
            @unlink($file);
        }
    }
}

/**
 * Custom error handler — converts PHP errors to log entries.
 */
function sims_error_handler(int $errno, string $errstr, string $errfile = '', int $errline = 0): bool
{
    // Respect error_reporting setting (e.g. @-suppressed errors).
    if (!(error_reporting() & $errno)) {
        return false;
    }

    $level_map = [
        E_ERROR => 'ERROR',
        E_WARNING => 'WARNING',
        E_NOTICE => 'NOTICE',
        E_DEPRECATED => 'DEPRECATED',
        E_USER_ERROR => 'USER_ERROR',
        E_USER_WARNING => 'USER_WARNING',
        E_USER_NOTICE => 'USER_NOTICE',
        E_USER_DEPRECATED => 'USER_DEPRECATED',
        E_STRICT => 'STRICT',
    ];

    $level = $level_map[$errno] ?? 'UNKNOWN';

    sims_log($level, $errstr, [
        'file' => $errfile,
        'line' => $errline,
    ]);

    // In debug mode, let PHP's default handler also fire (shows on screen).
    if (defined('APP_DEBUG') && APP_DEBUG) {
        return false; // Let default handler proceed.
    }

    // In production, suppress display but continue execution.
    return true;
}

/**
 * Custom exception handler — catches uncaught exceptions.
 */
function sims_exception_handler(\Throwable $e): void
{
    sims_log('FATAL', $e->getMessage(), [
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString(),
    ]);

    if (defined('APP_DEBUG') && APP_DEBUG) {
        // Show full detail in development.
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo "SIMS Fatal Error:\n";
        echo $e->getMessage() . "\n";
        echo $e->getFile() . ':' . $e->getLine() . "\n\n";
        echo $e->getTraceAsString() . "\n";
        exit(1);
    }

    // In production, show a safe page.
    if (!headers_sent()) {
        http_response_code(500);
    }

    // If this is an API/JSON request, return JSON error.
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    $content_type = '';
    foreach (headers_list() as $h) {
        if (stripos($h, 'Content-Type:') === 0) {
            $content_type = $h;
            break;
        }
    }
    $is_json = stripos($content_type, 'application/json') !== false
        || stripos($accept, 'application/json') !== false;

    if ($is_json) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'message' => 'Terjadi kesalahan internal. Silakan coba lagi nanti.'
        ]);
        exit(1);
    }

    // HTML fallback for browser requests.
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Error</title></head>';
    echo '<body style="font-family:sans-serif;text-align:center;padding:60px;">';
    echo '<h1 style="color:#e53e3e;">Terjadi Kesalahan</h1>';
    echo '<p>Maaf, terjadi kesalahan internal. Silakan coba lagi nanti.</p>';
    echo '<p><a href="javascript:history.back()">← Kembali</a></p>';
    echo '</body></html>';
    exit(1);
}

/**
 * Shutdown handler — catches fatal errors that bypass set_error_handler.
 */
function sims_shutdown_handler(): void
{
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        sims_log('FATAL', $error['message'], [
            'file' => $error['file'],
            'line' => $error['line'],
        ]);
    }
}

// ── Register handlers ──────────────────────────────────────────
set_error_handler('sims_error_handler');
set_exception_handler('sims_exception_handler');
register_shutdown_function('sims_shutdown_handler');

// ── Production error display settings ──────────────────────────
if (!defined('APP_DEBUG') || !APP_DEBUG) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    // Point PHP's own error log to our directory too.
    $php_log = sims_log_directory() . DIRECTORY_SEPARATOR . 'php_' . date('Y-m-d') . '.log';
    ini_set('error_log', $php_log);
} else {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}
