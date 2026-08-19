<?php
require_once dirname(__DIR__) . '/config/database.php';

try {
    echo "Updating 'leave_requests' table for multi-level approval...\n";

    // Helper function to add column if not exists
    function addColumnIfNotExists($pdo, $table, $column, $definition)
    {
        $stmt = $pdo->query("SHOW COLUMNS FROM $table LIKE '$column'");
        if (!$stmt->fetch()) {
            echo "Adding '$column'...\n";
            $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
        } else {
            echo "Column '$column' already exists.\n";
        }
    }

    // Add approval status columns
    // Enum values: 'Pending', 'Approved', 'Rejected' - Default 'Pending' (or NULL if not involved yet? Let's say Pending by default or NULL if not applicable)
    // Actually, distinct status for each role is better.
    // Default 'Pending' for all might be confusing if they are not in the current loop. 
    // Let's make them NULLABLE and set to 'Pending' only when it's their turn? 
    // OR simpler: Default 'Pending' is fine if we check 'current_approver_role'.
    // Let's stick to simple ENUMs.

    addColumnIfNotExists($pdo, 'leave_requests', 'status_kepsek', "ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending'");
    addColumnIfNotExists($pdo, 'leave_requests', 'status_hrd', "ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending'");
    addColumnIfNotExists($pdo, 'leave_requests', 'status_sekretaris', "ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending'");
    addColumnIfNotExists($pdo, 'leave_requests', 'status_ketua_yayasan', "ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending'");

    // Add current approver role
    addColumnIfNotExists($pdo, 'leave_requests', 'current_approver_role', "VARCHAR(50) DEFAULT NULL");

    // Add rejected reason or notes if needed? Maybe later.

    echo "Migration completed successfully.\n";

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>