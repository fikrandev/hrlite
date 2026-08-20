<?php
/**
 * SIMS — Global Utility Functions (Facade)
 *
 * This file loads all modular function files for backward compatibility.
 * All existing files that require_once 'includes/functions.php' will
 * continue to work without any changes.
 *
 * Modules:
 *   auth.php             — Authentication & remember-me
 *   rbac.php             — Role-based access control & permissions
 *   settings_cache.php   — Settings cache layer
 *   schema_guard.php     — Schema bootstrap optimizer
 *   attendance_helpers.php — GPS, schedules, attendance
 *   leave_helpers.php    — Leave balance & deduction
 *   teacher_helpers.php  — Teacher izin & delegation
 *
 * @since 1.1.0 (modularized)
 */

// ── Load modular function files ────────────────────────────────
require_once __DIR__ . '/settings_cache.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/rbac.php';
require_once __DIR__ . '/schema_guard.php';
require_once __DIR__ . '/attendance_helpers.php';
require_once __DIR__ . '/leave_helpers.php';
require_once __DIR__ . '/teacher_helpers.php';

// ═══════════════════════════════════════════════════════════════
// Shared utility functions that remain in this facade file.
// These are small, cross-cutting utilities used everywhere.
// ═══════════════════════════════════════════════════════════════

/**
 * Redirect dengan pesan feedback
 */
function redirect($url, $type = null, $message = null)
{
    // Handle AJAX requests
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => ($type === 'success'),
            'message' => $message,
            'redirect' => $url
        ]);
        exit;
    }

    if ($type && $message) {
        $_SESSION['flash'] = [
            'type' => $type, // success, error, warning, info
            'message' => $message
        ];
    }
    header("Location: " . $url);
    exit;
}

/**
 * Format mata uang Rupiah
 */
function format_rp($angka)
{
    return "Rp " . number_format($angka, 0, ',', '.');
}

/**
 * Sanitize Input
 */
function sanitize($data)
{
    return htmlspecialchars(stripslashes(trim($data)));
}

/**
 * Generate Flash Message UI (Tailwind)
 */
function display_flash()
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);

        $icons = [
            'success' => 'fa-circle-check',
            'error' => 'fa-circle-xmark',
            'warning' => 'fa-triangle-exclamation',
            'info' => 'fa-circle-info'
        ];

        $colors = [
            'success' => 'bg-emerald-500',
            'error' => 'bg-rose-500',
            'warning' => 'bg-amber-500',
            'info' => 'bg-blue-500'
        ];

        $icon = $icons[$flash['type']] ?? $icons['info'];
        $color = $colors[$flash['type']] ?? $colors['info'];

        $escaped_message = htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8');
        $flash_label = strtoupper($flash['type']);

        return "
        <div id='flash-overlay' class='fixed inset-0 z-[200] flex items-center justify-center p-4 bg-black/40 backdrop-blur-sm animate-fade-in'>
            <div class='bg-white rounded-[2.5rem] shadow-2xl overflow-hidden max-w-sm w-full animate-scale-up border border-gray-100 transform transition-all'>
                <div class='{$color} p-8 text-center'>
                    <i class='fas {$icon} text-7xl text-white'></i>
                </div>
                <div class='p-10 text-center'>
                    <h3 class='text-2xl font-black text-gray-800 mb-2'>{$flash_label}</h3>
                    <p class='text-gray-500 mb-8 leading-relaxed font-medium'>{$escaped_message}</p>
                    <button onclick=\"\$('#flash-overlay').fadeOut(300, function() { \$(this).remove(); })\" class='w-full py-4 {$color} hover:opacity-90 text-white font-bold rounded-2xl shadow-xl shadow-blue-500/20 transition-all active:scale-95 uppercase tracking-wider'>
                        OKE, MENGERTI
                    </button>
                </div>
            </div>
        </div>
        <script>
            setTimeout(function() { 
                \$('#flash-overlay').fadeOut(500, function() { \$(this).remove(); }); 
            }, 4000);
        </script>
        ";
    }
    return '';
}

/**
 * Get Global Setting — now uses the cache layer.
 * Drop-in replacement for the old version that ran CREATE TABLE per call.
 */
function get_setting($key, $default = null)
{
    return get_setting_cached($key, $default);
}

/**
 * Format Date to Indonesian
 * Example: 2026-02-05 -> Kamis, 05 Feb 2026
 */
function format_date_indo($date)
{
    $days = [
        'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat',
        'Saturday' => 'Sabtu'
    ];

    $months = [
        'Jan' => 'Jan', 'Feb' => 'Feb', 'Mar' => 'Mar', 'Apr' => 'Apr',
        'May' => 'Mei', 'Jun' => 'Jun', 'Jul' => 'Jul', 'Aug' => 'Ags',
        'Sep' => 'Sep', 'Oct' => 'Okt', 'Nov' => 'Nov', 'Dec' => 'Des'
    ];

    $timestamp = strtotime($date);
    $day_en = date('l', $timestamp);
    $month_en = date('M', $timestamp);

    $day_id = $days[$day_en] ?? $day_en;
    $month_id = $months[$month_en] ?? $month_en;

    return $day_id . ', ' . date('d', $timestamp) . ' ' . $month_id . ' ' . date('Y', $timestamp);
}

/**
 * Generate CSRF Token
 */
function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        if (!empty($_COOKIE['sims_csrf_token'])) {
            $_SESSION['csrf_token'] = $_COOKIE['sims_csrf_token'];
        } else {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            
            $cookie_path = defined('APP_BASE_PATH') && APP_BASE_PATH !== '' ? APP_BASE_PATH : '/';
            $is_https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
            $expires = time() + (60 * 60 * 24 * 365 * 10);
            
            if (PHP_VERSION_ID >= 70300) {
                setcookie('sims_csrf_token', $_SESSION['csrf_token'], [
                    'expires' => $expires,
                    'path' => $cookie_path,
                    'domain' => '',
                    'secure' => $is_https,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            } else {
                setcookie('sims_csrf_token', $_SESSION['csrf_token'], $expires, $cookie_path, '', $is_https, true);
            }
        }
    }
    return $_SESSION['csrf_token'];
}

/**
 * Output CSRF Hidden Input Field
 */
function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

/**
 * Verify CSRF Token
 */
function verify_csrf($token = null)
{
    $token = $token ?? ($_POST['csrf_token'] ?? '');
    $valid_token = csrf_token(); // This ensures token is restored from cookie if session is wiped
    if (empty($valid_token) || !hash_equals($valid_token, (string) $token)) {
        redirect(APP_URL, 'error', 'Sesi tidak valid. Silakan coba lagi.');
        return false;
    }
    return true;
}

/**
 * Regenerate CSRF Token
 */
function csrf_regenerate()
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    
    $cookie_path = defined('APP_BASE_PATH') && APP_BASE_PATH !== '' ? APP_BASE_PATH : '/';
    $is_https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    $expires = time() + (60 * 60 * 24 * 365 * 10);
    
    if (PHP_VERSION_ID >= 70300) {
        setcookie('sims_csrf_token', $_SESSION['csrf_token'], [
            'expires' => $expires,
            'path' => $cookie_path,
            'domain' => '',
            'secure' => $is_https,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    } else {
        setcookie('sims_csrf_token', $_SESSION['csrf_token'], $expires, $cookie_path, '', $is_https, true);
    }
}

/**
 * Automatically compress image to ~500KB or lower if it's over a certain threshold.
 * It resizes dimensions and reduces JPEG quality to bring down size.
 */
function auto_compress_image($source, $destination)
{
    $info = @getimagesize($source);
    if (!$info) return false;

    // Load image based on mime type
    if ($info['mime'] == 'image/jpeg') {
        $image = @imagecreatefromjpeg($source);
    } elseif ($info['mime'] == 'image/png') {
        $image = @imagecreatefrompng($source);
    } elseif ($info['mime'] == 'image/gif') {
        $image = @imagecreatefromgif($source);
    } else {
        return false;
    }

    if (!$image) return false;

    // Calculate dimensions
    $width = $info[0];
    $height = $info[1];
    
    // Target dimensions if too large (e.g. max 1280x1280)
    $max_dim = 1280;
    if ($width > $max_dim || $height > $max_dim) {
        if ($width > $height) {
            $new_width = $max_dim;
            $new_height = floor($height * ($max_dim / $width));
        } else {
            $new_height = $max_dim;
            $new_width = floor($width * ($max_dim / $height));
        }
        
        $new_image = imagecreatetruecolor($new_width, $new_height);
        
        // Handle transparency for PNG
        if ($info['mime'] == 'image/png' || $info['mime'] == 'image/gif') {
            imagealphablending($new_image, false);
            imagesavealpha($new_image, true);
            $transparent = imagecolorallocatealpha($new_image, 255, 255, 255, 127);
            imagefilledrectangle($new_image, 0, 0, $new_width, $new_height, $transparent);
        }
        
        imagecopyresampled($new_image, $image, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
        imagedestroy($image);
        $image = $new_image;
    }

    $ext = strtolower(pathinfo($destination, PATHINFO_EXTENSION));
    
    if ($ext === 'png') {
        // Since PNG is lossless, compression might not hit 500kb.
        // We will save as PNG, 9 is highest compression (0-9).
        $result = imagepng($image, $destination, 9);
    } elseif ($ext === 'gif') {
        $result = imagegif($image, $destination);
    } else {
        // Save as JPG with quality 70 (usually < 500kb for 1280px)
        $result = imagejpeg($image, $destination, 70);
    }

    imagedestroy($image);
    return $result;
}
