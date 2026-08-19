<?php
require_once dirname(__DIR__) . '/config/config.php';

$dashboard_file = __DIR__ . '/views/dashboard.php';
$index_file = __DIR__ . '/index.php';
$sw_file = __DIR__ . '/sw.js';

$payload = [
    'now' => date('Y-m-d H:i:s'),
    'app_url' => APP_URL,
    'cwd' => __DIR__,
    'dashboard_exists' => is_file($dashboard_file),
    'dashboard_mtime' => @filemtime($dashboard_file) ?: 0,
    'dashboard_md5' => is_file($dashboard_file) ? md5_file($dashboard_file) : '',
    'index_mtime' => @filemtime($index_file) ?: 0,
    'index_md5' => is_file($index_file) ? md5_file($index_file) : '',
    'sw_mtime' => @filemtime($sw_file) ?: 0,
    'sw_md5' => is_file($sw_file) ? md5_file($sw_file) : '',
    'tips' => [
        'Buka /reset_pwa_guru.php lalu ulangi /staff/?page=dashboard&pwa_probe=1&ts=RANDOM',
        'Jika badge PROBE tidak muncul, berarti yang kebuka bukan file index terbaru ini.',
    ]
];

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
