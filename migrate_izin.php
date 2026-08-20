<?php
/**
 * Script Migrasi Manual untuk Tabel Izin
 * Upload file ini ke server dan jalankan di browser: namadomain.com/migrate_izin.php
 */

require_once 'config/config.php';
require_once 'config/database.php';

// Disable the global exception handler temporarily so we can see raw errors
restore_exception_handler();
restore_error_handler();
ini_set('display_errors', '1');

echo "<h2>Migrasi Tabel Izin Guru</h2>";
echo "<pre>";

try {
    // 1. Create table teacher_izin_requests
    echo "Creating table teacher_izin_requests... ";
    $pdo->exec("CREATE TABLE IF NOT EXISTS teacher_izin_requests (
        id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, izin_date DATE NOT NULL,
        izin_type ENUM('tidak_masuk','keluar_kelas','keluar_sekolah') NOT NULL, time_start TIME NULL, time_end TIME NULL,
        reason TEXT NULL, status ENUM('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
        approval_role VARCHAR(80) NULL, approved_by_user_id INT NULL, approved_at DATETIME NULL, approval_note TEXT NULL,
        rejected_by_user_id INT NULL, rejected_at DATETIME NULL, rejection_note TEXT NULL, created_by_user_id INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_tir_employee_date (employee_id, izin_date), INDEX idx_tir_status (status), INDEX idx_tir_type (izin_type), INDEX idx_tir_approval_role (approval_role)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "[OK]\n";
} catch (Exception $e) {
    echo "[ERROR] " . $e->getMessage() . "\n";
}

try {
    // 2. Create table teacher_schedule_delegations
    echo "Creating table teacher_schedule_delegations... ";
    $pdo->exec("CREATE TABLE IF NOT EXISTS teacher_schedule_delegations (
        id INT AUTO_INCREMENT PRIMARY KEY, izin_request_id INT NOT NULL, delegation_date DATE NOT NULL,
        schedule_id INT NOT NULL, source_employee_id INT NOT NULL, replacement_employee_id INT NOT NULL,
        delegation_status ENUM('Active','Cancelled') NOT NULL DEFAULT 'Active', created_by_user_id INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_tsd_delegation (delegation_date, schedule_id, replacement_employee_id),
        INDEX idx_tsd_request (izin_request_id), INDEX idx_tsd_source (source_employee_id, delegation_date),
        INDEX idx_tsd_replacement (replacement_employee_id, delegation_date), INDEX idx_tsd_status (delegation_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "[OK]\n";
} catch (Exception $e) {
    echo "[ERROR] " . $e->getMessage() . "\n";
}

// 3. Add Columns to teacher_izin_requests
echo "\nChecking columns for teacher_izin_requests:\n";
$stmtIzinCol = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_izin_requests' AND COLUMN_NAME = ?");
$izinColumns = [
    'time_start' => "ALTER TABLE teacher_izin_requests ADD COLUMN time_start TIME NULL AFTER izin_type",
    'time_end' => "ALTER TABLE teacher_izin_requests ADD COLUMN time_end TIME NULL AFTER time_start",
    'reason' => "ALTER TABLE teacher_izin_requests ADD COLUMN reason TEXT NULL AFTER time_end",
    'replacement_employee_id' => "ALTER TABLE teacher_izin_requests ADD COLUMN replacement_employee_id INT NULL AFTER reason",
    'approval_role' => "ALTER TABLE teacher_izin_requests ADD COLUMN approval_role VARCHAR(80) NULL AFTER status",
    'approved_by_user_id' => "ALTER TABLE teacher_izin_requests ADD COLUMN approved_by_user_id INT NULL AFTER approval_role",
    'approved_at' => "ALTER TABLE teacher_izin_requests ADD COLUMN approved_at DATETIME NULL AFTER approved_by_user_id",
    'approval_note' => "ALTER TABLE teacher_izin_requests ADD COLUMN approval_note TEXT NULL AFTER approved_at",
    'rejected_by_user_id' => "ALTER TABLE teacher_izin_requests ADD COLUMN rejected_by_user_id INT NULL AFTER approval_note",
    'rejected_at' => "ALTER TABLE teacher_izin_requests ADD COLUMN rejected_at DATETIME NULL AFTER rejected_by_user_id",
    'rejection_note' => "ALTER TABLE teacher_izin_requests ADD COLUMN rejection_note TEXT NULL AFTER rejected_at",
    'created_by_user_id' => "ALTER TABLE teacher_izin_requests ADD COLUMN created_by_user_id INT NULL AFTER rejection_note",
    'attachments' => "ALTER TABLE teacher_izin_requests ADD COLUMN attachments TEXT NULL AFTER created_by_user_id",
    'schedule_replacements' => "ALTER TABLE teacher_izin_requests ADD COLUMN schedule_replacements TEXT NULL AFTER attachments"
];

foreach ($izinColumns as $col => $ddl) { 
    try {
        $stmtIzinCol->execute([$col]); 
        if ((int) $stmtIzinCol->fetchColumn() <= 0) { 
            echo "- Adding column '$col'... ";
            $pdo->exec($ddl); 
            echo "[OK]\n";
        } else {
            echo "- Column '$col' already exists.\n";
        }
    } catch (Exception $e) {
        echo "[ERROR] " . $e->getMessage() . "\n";
    }
}

// 4. Update ENUMs
echo "\nChecking ENUM values for teacher_izin_requests:\n";
try {
    $st = $pdo->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_izin_requests' AND COLUMN_NAME = 'izin_type' LIMIT 1");
    $st->execute(); $ct = strtolower((string) $st->fetchColumn());
    if ($ct !== '' && strpos($ct, "'keluar_sekolah'") === false) {
        echo "- Updating ENUM izin_type... ";
        $pdo->exec("ALTER TABLE teacher_izin_requests MODIFY COLUMN izin_type ENUM('tidak_masuk','keluar_kelas','keluar_sekolah') NOT NULL");
        echo "[OK]\n";
    } else {
        echo "- ENUM izin_type is up to date.\n";
    }
} catch (Exception $e) {
    echo "[ERROR] " . $e->getMessage() . "\n";
}

try {
    $st = $pdo->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_izin_requests' AND COLUMN_NAME = 'status' LIMIT 1");
    $st->execute(); $ct = strtolower((string) $st->fetchColumn());
    if ($ct !== '' && strpos($ct, "'cancelled'") === false) {
        echo "- Updating ENUM status... ";
        $pdo->exec("ALTER TABLE teacher_izin_requests MODIFY COLUMN status ENUM('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending'");
        echo "[OK]\n";
    } else {
        echo "- ENUM status is up to date.\n";
    }
} catch (Exception $e) {
    echo "[ERROR] " . $e->getMessage() . "\n";
}

// 5. Add Columns to teacher_schedule_delegations
echo "\nChecking columns for teacher_schedule_delegations:\n";
$stmtDelCol = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_schedule_delegations' AND COLUMN_NAME = ?");
$delColumns = [
    'delegation_status' => "ALTER TABLE teacher_schedule_delegations ADD COLUMN delegation_status ENUM('Active','Cancelled') NOT NULL DEFAULT 'Active' AFTER replacement_employee_id",
    'created_by_user_id' => "ALTER TABLE teacher_schedule_delegations ADD COLUMN created_by_user_id INT NULL AFTER delegation_status"
];
foreach ($delColumns as $col => $ddl) { 
    try {
        $stmtDelCol->execute([$col]); 
        if ((int) $stmtDelCol->fetchColumn() <= 0) { 
            echo "- Adding column '$col'... ";
            $pdo->exec($ddl); 
            echo "[OK]\n";
        } else {
            echo "- Column '$col' already exists.\n";
        }
    } catch (Exception $e) {
        echo "[ERROR] " . $e->getMessage() . "\n";
    }
}

echo "\n<b>Migrasi Selesai.</b>\n";
echo "Silakan cek pesan di atas, jika ada tulisan [ERROR] berwarna merah, harap hubungi penyedia hosting atau cek hak akses database Anda.";
echo "</pre>";
