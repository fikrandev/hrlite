<?php
/**
 * Global Configuration
 * SIMS - School Information Management System
 */

// Runtime config helpers:
// - supports ENV (getenv/$_ENV)
// - supports Nginx fastcgi_param via $_SERVER (aaPanel-friendly)
$read_runtime_config = static function (string $key): string {
    $candidates = [];
    if (isset($_SERVER[$key])) {
        $candidates[] = $_SERVER[$key];
    }
    if (isset($_ENV[$key])) {
        $candidates[] = $_ENV[$key];
    }
    $env_value = getenv($key);
    if ($env_value !== false) {
        $candidates[] = $env_value;
    }

    foreach ($candidates as $candidate) {
        $value = trim((string) $candidate);
        if ($value !== '') {
            return $value;
        }
    }

    return '';
};

$first_forwarded_value = static function (string $value): string {
    if ($value === '') {
        return '';
    }
    $parts = explode(',', $value);
    return trim((string) ($parts[0] ?? ''));
};

$normalize_base_path = static function (string $path): string {
    $path = str_replace('\\', '/', $path);
    $path = preg_replace('#/+#', '/', $path);
    $path = '/' . trim($path, '/');
    if ($path === '/' || $path === '/.') {
        return '';
    }
    return rtrim($path, '/');
};

$detect_base_path_from_script = static function (string $app_root) use ($normalize_base_path): string {
    $script_name = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $script_filename_raw = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
    if ($script_name === '' || $script_filename_raw === '') {
        return '';
    }

    $script_filename = realpath($script_filename_raw) ?: $script_filename_raw;
    $app_root_fs = realpath($app_root) ?: $app_root;

    $script_filename_norm = str_replace('\\', '/', $script_filename);
    $app_root_norm = rtrim(str_replace('\\', '/', $app_root_fs), '/');

    if (DIRECTORY_SEPARATOR === '\\') {
        $script_filename_norm = strtolower($script_filename_norm);
        $app_root_norm = strtolower($app_root_norm);
    }

    if (strpos($script_filename_norm, $app_root_norm) !== 0) {
        return '';
    }

    $relative_script = substr($script_filename_norm, strlen($app_root_norm));
    if ($relative_script === false || $relative_script === '') {
        return '';
    }

    $script_name_for_compare = $script_name;
    $relative_script_for_compare = $relative_script;
    if (DIRECTORY_SEPARATOR === '\\') {
        $script_name_for_compare = strtolower($script_name_for_compare);
        $relative_script_for_compare = strtolower($relative_script_for_compare);
    }

    if (strlen($script_name_for_compare) <= strlen($relative_script_for_compare)) {
        return '';
    }

    if (substr($script_name_for_compare, -strlen($relative_script_for_compare)) !== $relative_script_for_compare) {
        return '';
    }

    $candidate = substr($script_name, 0, -strlen($relative_script));
    return $normalize_base_path((string) $candidate);
};

// Detect APP_URL automatically (can be overridden by APP_URL)
$env_app_url = $read_runtime_config('APP_URL');
$env_app_host = $read_runtime_config('APP_HOST');
$env_app_scheme = strtolower($read_runtime_config('APP_SCHEME'));
$env_app_base_path = $read_runtime_config('APP_BASE_PATH');

$base_path = '';

if ($env_app_url !== '') {
    $app_url = rtrim($env_app_url, '/');
    $parsed_path = (string) (parse_url($app_url, PHP_URL_PATH) ?? '');
    $base_path = $normalize_base_path($parsed_path);
} else {
    $scheme = 'http';
    if (in_array($env_app_scheme, ['http', 'https'], true)) {
        $scheme = $env_app_scheme;
    } else {
        $forwarded_proto = strtolower($first_forwarded_value((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        $forwarded_ssl = strtolower($first_forwarded_value((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? $_SERVER['HTTP_FRONT_END_HTTPS'] ?? '')));
        $request_scheme = strtolower(trim((string) ($_SERVER['REQUEST_SCHEME'] ?? '')));

        if (in_array($forwarded_proto, ['http', 'https'], true)) {
            $scheme = $forwarded_proto;
        } elseif (in_array($forwarded_ssl, ['on', '1', 'true', 'https'], true)) {
            $scheme = 'https';
        } elseif (in_array($request_scheme, ['http', 'https'], true)) {
            $scheme = $request_scheme;
        } elseif (
            (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
        ) {
            $scheme = 'https';
        }
    }

    $host = $env_app_host;
    if ($host === '') {
        $host = (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
    }
    $host = $first_forwarded_value(trim($host));
    if ($host === '') {
        $host = 'localhost';
    }
    if (strpos($host, '://') !== false) {
        $parsed_host = (string) (parse_url($host, PHP_URL_HOST) ?? '');
        if ($parsed_host !== '') {
            $host = $parsed_host;
        }
    }
    $host = trim($host, '/');

    $forwarded_port = $first_forwarded_value((string) ($_SERVER['HTTP_X_FORWARDED_PORT'] ?? ''));
    if ($forwarded_port !== '' && ctype_digit($forwarded_port) && strpos($host, ':') === false) {
        $port = (int) $forwarded_port;
        $is_default_port = ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80);
        if (!$is_default_port) {
            $host .= ':' . $port;
        }
    }

    if ($env_app_base_path !== '') {
        $base_path = $normalize_base_path($env_app_base_path);
    } else {
        $doc_root = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
        $app_root = realpath(dirname(__DIR__)) ?: dirname(__DIR__);

        if ($doc_root !== '' && $app_root !== '') {
            $doc_root_norm = rtrim(str_replace('\\', '/', $doc_root), '/');
            $app_root_norm = rtrim(str_replace('\\', '/', $app_root), '/');

            if (DIRECTORY_SEPARATOR === '\\') {
                $doc_root_norm = strtolower($doc_root_norm);
                $app_root_norm = strtolower($app_root_norm);
            }

            if (strpos($app_root_norm, $doc_root_norm) === 0) {
                $base_path = substr($app_root_norm, strlen($doc_root_norm));
            }
        }

        $base_path = $normalize_base_path((string) $base_path);

        if ($base_path === '') {
            $base_path = $detect_base_path_from_script(dirname(__DIR__));
        }
    }

    $app_url = $scheme . '://' . $host . $base_path;
}

// Basic Application Info
define('APP_NAME', 'SIMS');
define('APP_FULL_NAME', 'Sekolah Information Management System');
define('APP_URL', $app_url);
define('APP_BASE_PATH', $base_path);
define('APP_ROOT', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
define('APP_VERSION', '1.1.0');

// Debug mode: auto-detect from environment or hostname.
// Set APP_DEBUG=true in env/server vars to force debug mode.
$_app_debug_env = strtolower(trim($read_runtime_config('APP_DEBUG')));
if ($_app_debug_env !== '') {
    define('APP_DEBUG', in_array($_app_debug_env, ['1', 'true', 'yes', 'on'], true));
} else {
    // Auto-detect: localhost/127.0.0.1 = debug, everything else = production.
    $_app_host_check = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '')));
    define('APP_DEBUG', in_array(explode(':', $_app_host_check)[0], ['localhost', '127.0.0.1', '::1'], true));
}

// Disable PHP version exposure.
ini_set('expose_php', '0');

// Database Settings
$db_host_cfg = $read_runtime_config('DB_HOST');
$db_user_cfg = $read_runtime_config('DB_USER');
$db_pass_cfg = $read_runtime_config('DB_PASS');
$db_name_cfg = $read_runtime_config('DB_NAME');
$db_port_cfg = $read_runtime_config('DB_PORT');
$db_charset_cfg = $read_runtime_config('DB_CHARSET');

define('DB_HOST', $db_host_cfg !== '' ? $db_host_cfg : 'localhost');
define('DB_USER', $db_user_cfg !== '' ? $db_user_cfg : 'root');
define('DB_PASS', $db_pass_cfg);
define('DB_NAME', $db_name_cfg !== '' ? $db_name_cfg : 'db_sims');
define('DB_PORT', $db_port_cfg !== '' ? (int) $db_port_cfg : 3306);
define('DB_CHARSET', $db_charset_cfg !== '' ? $db_charset_cfg : 'utf8mb4');

// UI Settings
define('THEME_COLOR', 'blue-500');
define('FONT_FAMILY', 'Poppins');

// Session Start
if (session_status() === PHP_SESSION_NONE) {
    // Persistent login session (long-lived) until user explicitly logs out.
    $session_lifetime = 60 * 60 * 24 * 365 * 10; // 10 years
    $forwarded_proto = strtolower($first_forwarded_value((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    $forwarded_ssl = strtolower($first_forwarded_value((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? $_SERVER['HTTP_FRONT_END_HTTPS'] ?? '')));
    $request_scheme = strtolower(trim((string) ($_SERVER['REQUEST_SCHEME'] ?? '')));
    $is_https = (
        (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
        || $forwarded_proto === 'https'
        || in_array($forwarded_ssl, ['on', '1', 'true', 'https'], true)
        || $request_scheme === 'https'
    );
    $session_cookie_path = APP_BASE_PATH !== '' ? APP_BASE_PATH : '/';

    // Custom session path to prevent default GC from wiping our 10-year sessions
    $session_dir = dirname(__DIR__) . '/sessions';
    if (!is_dir($session_dir)) {
        @mkdir($session_dir, 0777, true);
    }
    
    // Only use custom path if we can actually write to it, otherwise fallback to system default
    if (is_writable($session_dir)) {
        ini_set('session.save_path', $session_dir);
    }

    ini_set('session.gc_maxlifetime', (string) $session_lifetime);
    ini_set('session.cookie_lifetime', (string) $session_lifetime);

    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => $session_lifetime,
            'path' => $session_cookie_path,
            'domain' => '',
            'secure' => $is_https,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    } else {
        session_set_cookie_params($session_lifetime, $session_cookie_path, '', $is_https, true);
    }

    session_start();

    // Sliding expiration: renew cookie lifetime on each request.
    if (isset($_COOKIE[session_name()])) {
        if (PHP_VERSION_ID >= 70300) {
            setcookie(session_name(), session_id(), [
                'expires' => time() + $session_lifetime,
                'path' => $session_cookie_path,
                'domain' => '',
                'secure' => $is_https,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        } else {
            setcookie(session_name(), session_id(), time() + $session_lifetime, $session_cookie_path, '', $is_https, true);
        }
    }
}

// Locale & Timezone
date_default_timezone_set('Asia/Makassar');

// ── Load centralized error handler ─────────────────────────────
// Must load after APP_NAME and APP_DEBUG are defined.
$_error_handler_path = dirname(__DIR__) . '/includes/error_handler.php';
if (file_exists($_error_handler_path)) {
    require_once $_error_handler_path;
}

// ── Load security headers ──────────────────────────────────────
// Must load after APP_NAME is defined and before any output.
$_security_headers_path = dirname(__DIR__) . '/includes/security_headers.php';
if (file_exists($_security_headers_path) && !headers_sent()) {
    require_once $_security_headers_path;
}
