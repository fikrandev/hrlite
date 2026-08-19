<?php
/**
 * Migration: Multi Leave Types System
 * 
 * Creates leave_types reference table and updates employee_leaves
 * to support per-type leave balances.
 */
require_once dirname(__DIR__) . '/config/database.php';

try {
    echo "=== Migration: Multi Leave Types ===\n\n";

    // 1. Create leave_types table
    echo "1. Creating 'leave_types' table...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS leave_types (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        default_days INT NOT NULL DEFAULT 0,
        description TEXT NULL,
        is_active TINYINT(1) DEFAULT 1,
        sort_order INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "   OK\n";

    // 2. Seed default leave types (only if table is empty)
    $count = $pdo->query("SELECT COUNT(*) FROM leave_types")->fetchColumn();
    if ($count == 0) {
        echo "2. Seeding default leave types...\n";
        $types = [
            ['Cuti Tahunan', 12, 'Cuti tahunan reguler pegawai', 1],
            ['Cuti Melahirkan', 30, 'Cuti melahirkan untuk pegawai wanita', 2],
            ['Cuti Melahirkan/Keguguran', 2, 'Cuti karena keguguran', 3],
            ['Pernikahan Anak Pegawai', 2, 'Cuti saat anak pegawai menikah', 4],
            ['Melaksanakan Pemilu', 1, 'Cuti untuk pelaksanaan pemilu', 5],
            ['Aqiqah Anak Pegawai', 1, 'Cuti untuk aqiqah anak', 6],
            ['Pegawai Menikah', 3, 'Cuti pernikahan pegawai sendiri', 7],
            ['Menghitankan Anak', 1, 'Cuti khitanan anak pegawai', 8],
            ['Menikahkan Anak', 2, 'Cuti menikahkan anak pegawai', 9],
            ['Keluarga Meninggal', 2, 'Cuti duka keluarga meninggal', 10],
            ['Menunaikan Ibadah', 0, 'Cuti menunaikan ibadah (haji/umroh)', 11],
            ['Rawat Inap/Rumah Sakit', 0, 'Cuti rawat inap di rumah sakit', 12],
        ];

        $stmt = $pdo->prepare("INSERT INTO leave_types (name, default_days, description, sort_order) VALUES (?, ?, ?, ?)");
        foreach ($types as $t) {
            $stmt->execute($t);
            echo "   + {$t[0]} ({$t[1]} hari)\n";
        }
    } else {
        echo "2. Leave types already seeded ($count records). Skipping.\n";
    }

    // 3. Add leave_type_id column to employee_leaves if not exists
    echo "3. Adding 'leave_type_id' to employee_leaves...\n";
    $col = $pdo->query("SHOW COLUMNS FROM employee_leaves LIKE 'leave_type_id'")->fetch();
    if (!$col) {
        $pdo->exec("ALTER TABLE employee_leaves ADD COLUMN leave_type_id INT NOT NULL DEFAULT 0 AFTER employee_id");
        echo "   Column added.\n";

        // Migrate existing data: assign to Cuti Tahunan (id=1)
        $tahunan = $pdo->query("SELECT id FROM leave_types WHERE name = 'Cuti Tahunan' LIMIT 1")->fetchColumn();
        if ($tahunan) {
            $pdo->exec("UPDATE employee_leaves SET leave_type_id = $tahunan WHERE leave_type_id = 0");
            echo "   Existing records migrated to 'Cuti Tahunan' (id=$tahunan).\n";
        }

        // Update unique key
        echo "   Updating unique constraint...\n";
        try {
            $pdo->exec("ALTER TABLE employee_leaves DROP INDEX unique_employee_year");
        } catch (Exception $e) {
            // Index might not exist
        }
        try {
            $pdo->exec("ALTER TABLE employee_leaves ADD UNIQUE KEY unique_employee_type_year (employee_id, leave_type_id, year)");
            echo "   New unique key (employee_id, leave_type_id, year) created.\n";
        } catch (Exception $e) {
            echo "   Unique key already exists or error: " . $e->getMessage() . "\n";
        }
    } else {
        echo "   Column already exists. Skipping.\n";
    }

    // 4. Add leave_type_id to leave_requests if not exists
    echo "4. Adding 'leave_type_id' to leave_requests...\n";
    $col2 = $pdo->query("SHOW COLUMNS FROM leave_requests LIKE 'leave_type_id'")->fetch();
    if (!$col2) {
        $pdo->exec("ALTER TABLE leave_requests ADD COLUMN leave_type_id INT NULL AFTER leave_type");
        echo "   Column added.\n";

        // Add deduction_details column for overflow tracking
        $pdo->exec("ALTER TABLE leave_requests ADD COLUMN deduction_details TEXT NULL AFTER notes");
        echo "   Added 'deduction_details' column.\n";
    } else {
        echo "   Column already exists. Skipping.\n";
    }

    echo "\n=== Migration Complete! ===\n";

} catch (PDOException $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
?>
