<?php
require 'config/database.php';

try {
    echo 'Schedules: ' . $pdo->query('SELECT COUNT(*) FROM teacher_schedules')->fetchColumn() . "\n";
    echo 'Journals: ' . $pdo->query('SELECT COUNT(*) FROM teacher_journals')->fetchColumn() . "\n";
    echo 'Delegations: ' . $pdo->query('SELECT COUNT(*) FROM teacher_schedule_delegations')->fetchColumn() . "\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
