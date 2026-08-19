<?php
require_once dirname(__DIR__) . '/config/database.php';

try {
    echo "Checking 'leave_requests' table...\n";

    // Check if column exists
    $stmt = $pdo->query("SHOW COLUMNS FROM leave_requests LIKE 'attachments'");
    $column = $stmt->fetch();

    if (!$column) {
        echo "Adding 'attachments' column...\n";
        $pdo->exec("ALTER TABLE leave_requests ADD COLUMN attachments TEXT DEFAULT NULL AFTER reason");
        echo "Column 'attachments' added successfully.\n";
    } else {
        echo "Column 'attachments' already exists.\n";
    }

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>