<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$pwa_default_name = 'HRLite';
$pwa_name = trim((string) get_setting('pwa_app_name', $pwa_default_name));
if ($pwa_name === '') {
    $pwa_name = $pwa_default_name;
}
$pwa_short_name = substr($pwa_name, 0, 12);
if ($pwa_short_name === '') {
    $pwa_short_name = $pwa_default_name;
}

$favicon = trim((string) get_setting('school_favicon', 'default_favicon.png'));
if ($favicon === '') {
    $favicon = 'default_favicon.png';
}

$icon_file = dirname(__DIR__) . '/assets/img/' . basename($favicon);
$icon_version = @filemtime($icon_file) ?: APP_VERSION;
$icon_192_url = APP_URL . '/staff/pwa_icon.php?size=192&v=' . rawurlencode((string) $icon_version);
$icon_512_url = APP_URL . '/staff/pwa_icon.php?size=512&v=' . rawurlencode((string) $icon_version);

$manifest = [
    'id' => APP_URL . '/staff/',
    'name' => $pwa_name,
    'short_name' => $pwa_short_name,
    'description' => 'Aplikasi mobile guru untuk absensi, jurnal, cuti, dan laporan harian.',
    'start_url' => APP_URL . '/staff/?page=dashboard&source=pwa',
    'scope' => APP_URL . '/staff/',
    'display' => 'standalone',
    'display_override' => ['standalone', 'minimal-ui', 'browser'],
    'background_color' => '#f3f8ff',
    'theme_color' => '#5FA8FF',
    'icons' => [
        [
            'src' => $icon_192_url,
            'sizes' => '192x192',
            'type' => 'image/png',
            'purpose' => 'any maskable'
        ],
        [
            'src' => $icon_512_url,
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'any maskable'
        ]
    ]
];

echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
