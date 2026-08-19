<?php
/**
 * SIMS — Security Headers
 * Automatically sends hardening HTTP headers on every response.
 * Include this file early (from config.php) BEFORE any output.
 *
 * @since 1.1.0
 */

// Prevent this file from being called directly.
if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Forbidden');
}

// ── Anti-clickjacking ──────────────────────────────────────────
header('X-Frame-Options: SAMEORIGIN');

// ── Prevent MIME-type sniffing ─────────────────────────────────
header('X-Content-Type-Options: nosniff');

// ── XSS auditor (legacy browsers) ─────────────────────────────
header('X-XSS-Protection: 1; mode=block');

// ── Referrer policy ────────────────────────────────────────────
header('Referrer-Policy: strict-origin-when-cross-origin');

// ── Permissions policy (restrict powerful features) ────────────
// Allow geolocation only from same origin (needed for GPS attendance).
header("Permissions-Policy: camera=(), microphone=(), geolocation=(self), payment=(), usb=()");

// ── Hide PHP version from response headers ─────────────────────
if (function_exists('header_remove')) {
    header_remove('X-Powered-By');
}

// ── Strict Transport Security (HTTPS only) ─────────────────────
if (
    (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
    || strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0])) === 'https'
) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// ── Content Security Policy (basic, non-breaking) ──────────────
// Allow inline scripts/styles for Tailwind CDN + jQuery + Chart.js compatibility.
// Tighten this policy as you migrate to local assets.
$csp_parts = [
    "default-src 'self'",
    "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://code.jquery.com",
    "style-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://cdnjs.cloudflare.com https://fonts.googleapis.com",
    "font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com",
    "img-src 'self' data: blob: https:",
    "connect-src 'self'",
    "frame-ancestors 'self'",
    "base-uri 'self'",
    "form-action 'self'"
];
header('Content-Security-Policy: ' . implode('; ', $csp_parts));
