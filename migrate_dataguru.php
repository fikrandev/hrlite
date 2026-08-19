<?php
/**
 * Migration Script for Data Guru/Pegawai
 * Menambahkan field Pendidikan Terakhir dan Disabilitas ke tabel employees
 */
require_once __DIR__ . '/config/database.php';

echo "<h1>Migrasi Data Guru/Pegawai</h1>";
echo "<pre>";

try {
    // Check if pendidikan_terakhir exists
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'employees'
          AND COLUMN_NAME = 'pendidikan_terakhir'
    ");
    $stmt->execute();
    $has_pendidikan = (int) $stmt->fetchColumn() > 0;

    if (!$has_pendidikan) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN pendidikan_terakhir VARCHAR(100) NULL AFTER mother_name");
        echo "[OK] Field 'pendidikan_terakhir' berhasil ditambahkan.\n";
    } else {
        echo "[INFO] Field 'pendidikan_terakhir' sudah ada.\n";
    }

    // Check if disabilitas exists
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'employees'
          AND COLUMN_NAME = 'disabilitas'
    ");
    $stmt->execute();
    $has_disabilitas = (int) $stmt->fetchColumn() > 0;

    if (!$has_disabilitas) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN disabilitas ENUM('Ya', 'Tidak') NULL DEFAULT 'Tidak' AFTER pendidikan_terakhir");
        echo "[OK] Field 'disabilitas' berhasil ditambahkan.\n";
    } else {
        echo "[INFO] Field 'disabilitas' sudah ada.\n";
    }

    echo "\n=== MIGRATION COMPLETED SUCCESSFULLY ===";

} catch (Exception $e) {
    echo "\n[ERROR] Migration failed: " . $e->getMessage();
}

echo "</pre>";
