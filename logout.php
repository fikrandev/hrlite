<?php
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// 1. Delete remember me token from DB
remember_login_forget_current();

// 2. Empty session data
$_SESSION = [];

// 3. Regenerate session ID to completely orphan the old session file
session_regenerate_id(true);

// 4. Destroy the session
session_destroy();

// 5. Hard delete session cookie
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    $c_path = $params['path'] ?? '/';
    $c_domain = $params['domain'] ?? '';
    $c_secure = (bool) ($params['secure'] ?? false);
    $c_httponly = (bool) ($params['httponly'] ?? true);
    
    if (PHP_VERSION_ID >= 70300) {
        setcookie(session_name(), '', [
            'expires' => time() - 86400,
            'path' => $c_path,
            'domain' => $c_domain,
            'secure' => $c_secure,
            'httponly' => $c_httponly,
            'samesite' => $params['samesite'] ?? 'Lax'
        ]);
    } else {
        setcookie(session_name(), '', time() - 86400, $c_path, $c_domain, $c_secure, $c_httponly);
    }
    
    // Fallback: forcefully delete on root path as well just in case
    setcookie(session_name(), '', time() - 86400, '/');
}

// 6. Hard delete remember me cookie just to be absolutely sure
$rem_cookie = function_exists('remember_login_cookie_name') ? remember_login_cookie_name() : 'sims_remember';
setcookie($rem_cookie, '', time() - 86400, '/');
if (function_exists('auth_cookie_path')) {
    setcookie($rem_cookie, '', time() - 86400, auth_cookie_path());
}
unset($_COOKIE[$rem_cookie]);

// 7. Prevent any caching of this redirect
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

header("Location: " . APP_URL . "/login.php");
exit;
