<?php
// download_template_absen.php
// Script to download CSV template for Employee Attendance Schedule
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

check_login();
check_permission('attendance_schedule', 'view');

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="template_jadwal_absen.csv"');

$output = fopen('php://output', 'w');

// Header Columns
fputcsv($output, ['ID Pegawai', 'Hari', 'Nama Kantor', 'Latitude', 'Longitude']);

// Example Row
fputcsv($output, ['12345', 'Senin', 'Kantor Pusat', '-0.90234', '119.8234']);
fputcsv($output, ['67890', 'Jumat', 'Cabang A', '-0.88123', '119.9123']);

fclose($output);
exit();
