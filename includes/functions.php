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
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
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
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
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
}
