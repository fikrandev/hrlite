<?php
require 'config/database.php';
$stmt = $pdo->query('SELECT COUNT(*) as count FROM employees');
echo 'Employees: ' . $stmt->fetch()['count'] . "\n";
$stmt = $pdo->query('SELECT COUNT(DISTINCT employee_id) as count FROM attendance_schedules');
echo 'With schedule: ' . $stmt->fetch()['count'] . "\n";

$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('school_lat', 'school_lng', 'attendance_radius')");
echo "Settings:\n";
while($row = $stmt->fetch()) {
    echo "  " . $row['setting_key'] . ": " . $row['setting_value'] . "\n";
}
