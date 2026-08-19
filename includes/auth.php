<?php
/**
 * SIMS — Authentication Module
 * Handles login checks, session management, and persistent remember-me tokens.
 *
 * Extracted from functions.php for modularity.
 * @since 1.1.0
 */

// Prevent direct access.
if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Cek status login
 */
function check_login()
{
    if (function_exists('schema_guard_run')) {
        schema_guard_run();
    } else {
        ensure_access_control_schema();
    }
    attempt_remember_login();
    if (!isset($_SESSION['user_id'])) {
        redirect(APP_URL . '/login.php', 'error', 'Silakan login terlebih dahulu.');
    }
    sync_user_access_session();
}

/**
 * Cookie name for persistent remember-login.
 */
function remember_login_cookie_name()
{
    return 'sims_remember';
}

/**
 * Runtime HTTPS detector (proxy-aware).
 */
function is_https_request()
{
    $https = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    $port_https = ((string) ($_SERVER['SERVER_PORT'] ?? '')) === '443';
    $forwarded_proto = strtolower(trim((string) explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    $forwarded_ssl = strtolower(trim((string) explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? ($_SERVER['HTTP_FRONT_END_HTTPS'] ?? '')))[0]));
    $request_scheme = strtolower(trim((string) ($_SERVER['REQUEST_SCHEME'] ?? '')));

    return $https
        || $port_https
        || $forwarded_proto === 'https'
        || in_array($forwarded_ssl, ['on', '1', 'true', 'https'], true)
        || $request_scheme === 'https';
}

/**
 * Shared cookie path for app session/remember token.
 */
function auth_cookie_path()
{
    return (defined('APP_BASE_PATH') && APP_BASE_PATH !== '') ? APP_BASE_PATH : '/';
}

/**
 * Bootstrap table for remember-login tokens.
 */
function ensure_remember_login_schema()
{
    global $pdo;
    static $initialized = false;

    if ($initialized || !isset($pdo)) {
        return;
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS auth_remember_tokens (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                selector VARCHAR(24) NOT NULL UNIQUE,
                token_hash CHAR(64) NOT NULL,
                user_agent VARCHAR(255) NULL,
                expires_at DATETIME NOT NULL,
                last_used_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_remember_user (user_id),
                INDEX idx_remember_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Exception $e) {
        // Keep app permissive if migration fails.
    }

    $initialized = true;
}

/**
 * Set remember cookie.
 */
function set_remember_login_cookie($cookie_value, $expires_ts)
{
    $cookie_name = remember_login_cookie_name();
    $cookie_path = auth_cookie_path();
    $is_https = is_https_request();

    if (PHP_VERSION_ID >= 70300) {
        setcookie($cookie_name, $cookie_value, [
            'expires' => (int) $expires_ts,
            'path' => $cookie_path,
            'domain' => '',
            'secure' => $is_https,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    } else {
        setcookie($cookie_name, $cookie_value, (int) $expires_ts, $cookie_path, '', $is_https, true);
    }

    $_COOKIE[$cookie_name] = $cookie_value;
}

/**
 * Clear remember cookie.
 */
function clear_remember_login_cookie()
{
    $cookie_name = remember_login_cookie_name();
    $cookie_path = auth_cookie_path();
    $is_https = is_https_request();

    if (PHP_VERSION_ID >= 70300) {
        setcookie($cookie_name, '', [
            'expires' => time() - 3600,
            'path' => $cookie_path,
            'domain' => '',
            'secure' => $is_https,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    } else {
        setcookie($cookie_name, '', time() - 3600, $cookie_path, '', $is_https, true);
    }

    unset($_COOKIE[$cookie_name]);
}

/**
 * Parse remember cookie payload.
 */
function parse_remember_login_cookie($cookie_value)
{
    $cookie_value = trim((string) $cookie_value);
    if ($cookie_value === '') {
        return null;
    }

    $parts = explode(':', $cookie_value, 2);
    if (count($parts) !== 2) {
        return null;
    }

    $selector = strtolower(trim((string) $parts[0]));
    $validator = strtolower(trim((string) $parts[1]));

    if (!preg_match('/^[a-f0-9]{12,64}$/', $selector)) {
        return null;
    }
    if (!preg_match('/^[a-f0-9]{32,128}$/', $validator)) {
        return null;
    }

    return [
        'selector' => $selector,
        'validator' => $validator
    ];
}

/**
 * Persist long-lived remember token for a user.
 */
function remember_login_issue_token($user_id)
{
    global $pdo;
    $user_id = (int) $user_id;
    if ($user_id <= 0 || !isset($pdo)) {
        return false;
    }

    ensure_remember_login_schema();

    try {
        $selector = bin2hex(random_bytes(9)); // 18 chars
        $validator = bin2hex(random_bytes(32)); // 64 chars
        $token_hash = hash('sha256', $validator);
        $expires_ts = time() + (60 * 60 * 24 * 365 * 10); // 10 years
        $expires_at = date('Y-m-d H:i:s', $expires_ts);
        $user_agent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        $pdo->exec("DELETE FROM auth_remember_tokens WHERE expires_at < NOW()");

        $stmt = $pdo->prepare("
            INSERT INTO auth_remember_tokens (user_id, selector, token_hash, user_agent, expires_at, last_used_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$user_id, $selector, $token_hash, $user_agent, $expires_at]);

        set_remember_login_cookie($selector . ':' . $validator, $expires_ts);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Remove remember token bound to current browser.
 */
function remember_login_forget_current()
{
    global $pdo;

    $parsed = parse_remember_login_cookie($_COOKIE[remember_login_cookie_name()] ?? '');
    if ($parsed && isset($pdo)) {
        ensure_remember_login_schema();
        try {
            $stmt = $pdo->prepare("DELETE FROM auth_remember_tokens WHERE selector = ?");
            $stmt->execute([$parsed['selector']]);
        } catch (Exception $e) {
            // Ignore DB cleanup failure.
        }
    }

    clear_remember_login_cookie();
}

/**
 * Attempt restoring login session from persistent token cookie.
 */
function attempt_remember_login()
{
    global $pdo;

    if (!empty($_SESSION['user_id']) || !isset($pdo)) {
        return false;
    }

    $parsed = parse_remember_login_cookie($_COOKIE[remember_login_cookie_name()] ?? '');
    if (!$parsed) {
        return false;
    }

    ensure_remember_login_schema();

    try {
        $stmt = $pdo->prepare("
            SELECT rt.id AS token_id, rt.user_id, rt.token_hash, rt.expires_at,
                   u.username, u.nama_lengkap, u.role, u.foto, u.access_role_id
            FROM auth_remember_tokens rt
            JOIN users u ON u.id = rt.user_id
            WHERE rt.selector = ?
              AND u.status = 'Aktif'
            LIMIT 1
        ");
        $stmt->execute([$parsed['selector']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            clear_remember_login_cookie();
            return false;
        }

        $expires_ts = strtotime((string) ($row['expires_at'] ?? ''));
        if ($expires_ts === false || $expires_ts < time()) {
            $del = $pdo->prepare("DELETE FROM auth_remember_tokens WHERE id = ?");
            $del->execute([(int) $row['token_id']]);
            clear_remember_login_cookie();
            return false;
        }

        $incoming_hash = hash('sha256', $parsed['validator']);
        $stored_hash = strtolower((string) ($row['token_hash'] ?? ''));
        if ($stored_hash === '' || !hash_equals($stored_hash, strtolower($incoming_hash))) {
            $del = $pdo->prepare("DELETE FROM auth_remember_tokens WHERE id = ?");
            $del->execute([(int) $row['token_id']]);
            clear_remember_login_cookie();
            return false;
        }

        $_SESSION['user_id'] = (int) $row['user_id'];
        $_SESSION['username'] = (string) ($row['username'] ?? '');
        $_SESSION['nama_lengkap'] = (string) ($row['nama_lengkap'] ?? '');
        $_SESSION['role'] = (string) ($row['role'] ?? '');
        $_SESSION['foto'] = (string) ($row['foto'] ?? 'default.png');
        $_SESSION['access_role_id'] = !empty($row['access_role_id']) ? (int) $row['access_role_id'] : null;
        $_SESSION['_access_sync_user'] = (int) $row['user_id'];

        $update = $pdo->prepare("UPDATE auth_remember_tokens SET last_used_at = NOW() WHERE id = ?");
        $update->execute([(int) $row['token_id']]);

        // Rotate token each successful auto-login to reduce replay risk.
        $new_token_ok = remember_login_issue_token((int) $row['user_id']);
        if ($new_token_ok) {
            $delOld = $pdo->prepare("DELETE FROM auth_remember_tokens WHERE id = ?");
            $delOld->execute([(int) $row['token_id']]);
        }

        return true;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Cek role user
 */
function normalize_system_role($role)
{
    $role = trim((string) $role);
    if (strcasecmp($role, 'Sekertaris Yayasan') === 0) {
        return 'Sekretaris Yayasan';
    }
    return $role;
}

/**
 * Cek role user
 */
function check_role($allowed_roles)
{
    $current_role = normalize_system_role($_SESSION['role'] ?? '');
    $allowed_roles = array_map('normalize_system_role', (array) $allowed_roles);
    if ($current_role === '' || !in_array($current_role, $allowed_roles, true)) {
        redirect(APP_URL . '/unauthorized.php', 'error', 'Anda tidak memiliki hak akses ke halaman ini.');
    }
}
