<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';

echo "Database: " . ($db ?? 'unknown') . "\n";
echo "\n--- staff_schedules columns ---\n";
$cols = $pdo->query("SHOW COLUMNS FROM staff_schedules")->fetchAll(PDO::FETCH_ASSOC);
foreach ($cols as $c) echo $c['Field'] . " | " . $c['Type'] . "\n";

echo "\n--- staff_schedule_periods columns ---\n";
$cols2 = $pdo->query("SHOW COLUMNS FROM staff_schedule_periods")->fetchAll(PDO::FETCH_ASSOC);
foreach ($cols2 as $c) echo $c['Field'] . " | " . $c['Type'] . "\n";

echo "\n--- Test UPDATE query ---\n";
try {
    $stmt = $pdo->prepare("UPDATE staff_schedules SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE id = 0");
    $stmt->execute([1]);
    echo "staff_schedules UPDATE OK\n";
} catch (Exception $e) {
    echo "staff_schedules UPDATE FAIL: " . $e->getMessage() . "\n";
}

try {
    $stmt = $pdo->prepare("UPDATE staff_schedule_periods SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE id = 0");
    $stmt->execute([1]);
    echo "staff_schedule_periods UPDATE OK\n";
} catch (Exception $e) {
    echo "staff_schedule_periods UPDATE FAIL: " . $e->getMessage() . "\n";
}
