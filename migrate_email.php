<?php
/**
 * Standalone Migration Script for Phone and Email fields
 * Eksekusi file ini dengan mengakses http://localhost/sims/migrate_email.php (sesuaikan domain) di browser
 */

require_once __DIR__ . '/config/database.php';

echo "<h2>Migrasi Database: Menambahkan No HP dan Email</h2>";

try {
    echo "Menambahkan kolom 'phone' ke tabel 'employees'...<br>";
    $pdo->exec("ALTER TABLE employees ADD COLUMN phone VARCHAR(20) NULL AFTER gender");
    echo "<span style='color:green;'>Berhasil menambahkan kolom 'phone'.</span><br><br>";
} catch (PDOException $e) {
    if ($e->getCode() == '42S21' || strpos($e->getMessage(), '1060') !== false) {
        echo "<span style='color:orange;'>Kolom 'phone' sudah ada (dilewati).</span><br><br>";
    } else {
        echo "<span style='color:red;'>Gagal menambahkan kolom 'phone': " . htmlspecialchars($e->getMessage()) . "</span><br><br>";
    }
}

try {
    echo "Menambahkan kolom 'email' ke tabel 'employees'...<br>";
    $pdo->exec("ALTER TABLE employees ADD COLUMN email VARCHAR(100) NULL AFTER phone");
    echo "<span style='color:green;'>Berhasil menambahkan kolom 'email'.</span><br><br>";
} catch (PDOException $e) {
    if ($e->getCode() == '42S21' || strpos($e->getMessage(), '1060') !== false) {
        echo "<span style='color:orange;'>Kolom 'email' sudah ada (dilewati).</span><br><br>";
    } else {
        echo "<span style='color:red;'>Gagal menambahkan kolom 'email': " . htmlspecialchars($e->getMessage()) . "</span><br><br>";
    }
}

echo "<br><b>Selesai!</b> Silakan hapus file ini jika proses migrasi sudah sukses dijalankan.";
?>
