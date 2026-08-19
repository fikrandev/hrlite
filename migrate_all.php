<?php
/**
 * Global Migration Script for SIMS
 * Aman dijalankan berkali-kali karena menggunakan skema IF NOT EXISTS.
 * Ini memastikan semua tabel dan kolom tersedia tanpa menghapus data yang sudah ada.
 */

require_once __DIR__ . '/config/database.php';

echo "<h1>SIMS Global Database Migration</h1>";
echo "<pre>";

function migrate_has_column(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function migrate_has_index(PDO $pdo, string $table, string $index): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND INDEX_NAME = ?
    ");
    $stmt->execute([$table, $index]);
    return (int) $stmt->fetchColumn() > 0;
}

function migrate_has_table(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
    ");
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

try {
    echo "Starting migration...\n\n";

    $queries = [
        "CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(50) PRIMARY KEY,
            setting_value LONGTEXT,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            nama_lengkap VARCHAR(100) NOT NULL,
            role ENUM('Superadmin', 'Admin', 'Yayasan', 'Kepala Sekolah', 'Wakil Kepala Sekolah', 'Guru', 'Pegawai') NOT NULL,
            foto VARCHAR(255) DEFAULT 'default.png',
            status ENUM('Aktif', 'Nonaktif') DEFAULT 'Aktif',
            last_login DATETIME NULL,
            employee_id INT NULL,
            remember_token VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS employees (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id VARCHAR(50) NULL,
            niy VARCHAR(50) NULL,
            nik VARCHAR(20) NULL,
            full_name VARCHAR(150) NOT NULL,
            name_with_title VARCHAR(200) NULL,
            gender ENUM('Laki-laki', 'Perempuan') NULL,
            birth_place VARCHAR(100) NULL,
            birth_date DATE NULL,
            mother_name VARCHAR(150) NULL,
            pendidikan_terakhir VARCHAR(100) NULL,
            disabilitas ENUM('Ya', 'Tidak') DEFAULT 'Tidak',
            marital_status VARCHAR(50) NULL,
            kk_document VARCHAR(255) NULL,
            ktp_regency VARCHAR(100) NULL,
            ktp_district VARCHAR(100) NULL,
            ktp_village VARCHAR(100) NULL,
            ktp_address TEXT NULL,
            current_regency VARCHAR(100) NULL,
            current_district VARCHAR(100) NULL,
            current_village VARCHAR(100) NULL,
            current_address TEXT NULL,
            hired_date DATE NULL,
            employment_status VARCHAR(100) NULL,
            employment_unit VARCHAR(100) NULL,
            employment_type VARCHAR(100) NULL,
            position VARCHAR(100) NULL,
            dapodik_status VARCHAR(50) NULL,
            status ENUM('Aktif', 'Nonaktif') DEFAULT 'Aktif',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS students (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_siswa VARCHAR(50) NOT NULL UNIQUE,
            nama_lengkap VARCHAR(150) NOT NULL,
            tempat_lahir VARCHAR(100) NULL,
            tgl_lahir DATE NULL,
            umur INT NULL,
            jenis_kelamin ENUM('Laki-laki', 'Perempuan') NULL,
            no_nik VARCHAR(20) NULL,
            no_kk VARCHAR(20) NULL,
            no_registrasi_akta VARCHAR(50) NULL,
            kebutuhan_khusus VARCHAR(100) NULL,
            anak_ke INT NULL,
            alergi VARCHAR(100) NULL,
            nama_alergi VARCHAR(100) NULL,
            tinggi_badan INT NULL,
            berat_badan INT NULL,
            asal_sekolah VARCHAR(150) NULL,
            alamat_sekolah TEXT NULL,
            nis VARCHAR(20) NULL,
            nisn VARCHAR(20) NULL,
            nama_ayah VARCHAR(150) NULL,
            nama_ibu VARCHAR(150) NULL,
            alamat TEXT NULL,
            rt VARCHAR(10) NULL,
            rw VARCHAR(10) NULL,
            kelurahan VARCHAR(100) NULL,
            kecamatan VARCHAR(100) NULL,
            kota VARCHAR(100) NULL,
            provinsi VARCHAR(100) NULL,
            kode_pos VARCHAR(10) NULL,
            lintang VARCHAR(50) NULL,
            bujur VARCHAR(50) NULL,
            tempat_tinggal VARCHAR(100) NULL,
            moda_transportasi VARCHAR(100) NULL,
            dusun VARCHAR(100) NULL,
            no_hp VARCHAR(20) NULL,
            jenjang VARCHAR(50) NULL,
            tahun_ajaran VARCHAR(20) NULL,
            semester ENUM('Ganjil', 'Genap') NULL,
            nik_ibu VARCHAR(20) NULL,
            tahun_lahir_ibu VARCHAR(4) NULL,
            pendidikan_ibu VARCHAR(50) NULL,
            pekerjaan_ibu VARCHAR(100) NULL,
            kantor_ibu VARCHAR(150) NULL,
            jabatan_ibu VARCHAR(100) NULL,
            penghasilan_ibu VARCHAR(50) NULL,
            kebutuhan_khusus_ibu VARCHAR(100) NULL,
            nik_ayah VARCHAR(20) NULL,
            tahun_lahir_ayah VARCHAR(4) NULL,
            pendidikan_ayah VARCHAR(50) NULL,
            pekerjaan_ayah VARCHAR(100) NULL,
            kantor_ayah VARCHAR(150) NULL,
            jabatan_ayah VARCHAR(100) NULL,
            penghasilan_ayah VARCHAR(50) NULL,
            kebutuhan_khusus_ayah VARCHAR(100) NULL,
            email VARCHAR(100) NULL,
            kelas VARCHAR(50) NULL,
            dapodik VARCHAR(50) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS attendance_schedules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            day VARCHAR(20) NOT NULL,
            start_time TIME NULL,
            office_name VARCHAR(100) NOT NULL,
            latitude DECIMAL(10, 8),
            longitude DECIMAL(11, 8),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS teacher_journals (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            schedule_id INT NULL,
            journal_date DATE NOT NULL,
            class_name VARCHAR(50),
            subject VARCHAR(100),
            duty_role_label VARCHAR(100) NULL,
            izin_request_id INT NULL,
            leave_request_id INT NULL,
            activity TEXT,
            topic TEXT,
            student_attendance INT DEFAULT 0,
            notes TEXT,
            status ENUM('Draft', 'Submitted', 'Off') DEFAULT 'Draft',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS staff_journals (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            schedule_id INT NULL,
            journal_date DATE NOT NULL,
            work_type VARCHAR(100),
            description TEXT,
            start_time TIME,
            end_time TIME,
            status ENUM('Draft', 'Submitted', 'Off') DEFAULT 'Draft',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS attendance_records (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            attendance_date DATE NOT NULL,
            schedule_day VARCHAR(20) NULL,
            scheduled_start_time TIME NULL,
            schedule_office_name VARCHAR(100) NULL,
            schedule_latitude DECIMAL(10,8) NULL,
            schedule_longitude DECIMAL(11,8) NULL,
            schedule_radius_meters INT NULL,
            check_in_time TIME,
            check_out_time TIME,
            check_in_latitude DECIMAL(10,8),
            check_in_longitude DECIMAL(11,8),
            check_out_latitude DECIMAL(10,8),
            check_out_longitude DECIMAL(11,8),
            check_in_photo VARCHAR(255),
            check_out_photo VARCHAR(255),
            status ENUM('Hadir', 'Terlambat', 'Izin', 'Sakit', 'Alpha') DEFAULT 'Hadir',
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_attendance (employee_id, attendance_date),
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // Additions from schema_guard and others
        "CREATE TABLE IF NOT EXISTS push_subscriptions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            endpoint VARCHAR(512) NOT NULL,
            p256dh VARCHAR(255) NOT NULL,
            auth VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_endpoint (endpoint(191)),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS teacher_izin_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            izin_date DATE NOT NULL,
            izin_type ENUM('tidak_masuk','keluar_kelas','keluar_sekolah') NOT NULL,
            time_start TIME NULL,
            time_end TIME NULL,
            reason TEXT NULL,
            status ENUM('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
            approval_role VARCHAR(80) NULL,
            approved_by_user_id INT NULL,
            approved_at DATETIME NULL,
            approval_note TEXT NULL,
            rejected_by_user_id INT NULL,
            rejected_at DATETIME NULL,
            rejection_note TEXT NULL,
            created_by_user_id INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS teacher_schedule_delegations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            izin_request_id INT NULL,
            leave_request_id INT NULL,
            delegation_date DATE NOT NULL,
            schedule_id INT NOT NULL,
            source_employee_id INT NOT NULL,
            replacement_employee_id INT NOT NULL,
            delegation_status ENUM('Active','Cancelled') NOT NULL DEFAULT 'Active',
            created_by_user_id INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_tsd_delegation (delegation_date, schedule_id, replacement_employee_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        
        "CREATE TABLE IF NOT EXISTS leave_types (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            default_days INT NOT NULL DEFAULT 0,
            description TEXT NULL,
            is_active TINYINT(1) DEFAULT 1,
            sort_order INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        
        "CREATE TABLE IF NOT EXISTS employee_leaves (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            leave_type_id INT NOT NULL DEFAULT 0,
            annual_leave INT DEFAULT 12,
            remaining_leave INT DEFAULT 12,
            year YEAR DEFAULT (YEAR(CURDATE())),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_employee_type_year (employee_id, leave_type_id, year)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        
        "CREATE TABLE IF NOT EXISTS leave_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            leave_type VARCHAR(50) NOT NULL,
            leave_type_id INT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            days_count INT NOT NULL,
            reason TEXT,
            attachments TEXT NULL,
            status ENUM('Pending', 'Disetujui', 'Ditolak') DEFAULT 'Pending',
            approved_by INT NULL,
            approved_at DATETIME NULL,
            notes TEXT NULL,
            deduction_details TEXT NULL,
            selected_dates TEXT NULL,
            current_approver_role VARCHAR(50) DEFAULT NULL,
            status_kepsek ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
            status_hrd ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
            status_sekretaris ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
            status_ketua_yayasan ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
            note_kepsek TEXT NULL,
            note_hrd TEXT NULL,
            note_sekretaris TEXT NULL,
            note_ketua_yayasan TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS staff_schedules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            schedule_code VARCHAR(50) UNIQUE,
            employee_id INT,
            teacher_name VARCHAR(100),
            day VARCHAR(20),
            start_date DATE NULL,
            end_date DATE NULL,
            start_time TIME,
            end_time TIME,
            activity VARCHAR(255),
            target VARCHAR(255) NULL,
            unit VARCHAR(50),
            duty_role VARCHAR(100),
            hours_count INT DEFAULT 1,
            status ENUM('Draft', 'Approved', 'Archived') DEFAULT 'Approved',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS staff_prokers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            proker_name VARCHAR(255) NOT NULL,
            description TEXT,
            start_date DATE,
            end_date DATE,
            status ENUM('Active', 'Completed', 'Cancelled') DEFAULT 'Active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS staff_tasks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            proker_id INT NULL,
            task_name VARCHAR(255) NOT NULL,
            assignee_id INT NULL,
            deadline DATE,
            status ENUM('Pending', 'In Progress', 'Completed') DEFAULT 'Pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS surat_masuk (
            id INT AUTO_INCREMENT PRIMARY KEY,
            no_surat VARCHAR(100),
            tanggal_surat DATE,
            tanggal_terima DATE,
            pengirim VARCHAR(150),
            perihal VARCHAR(255),
            file_lampiran VARCHAR(255),
            keterangan TEXT,
            status ENUM('Proses', 'Selesai', 'Arsip') DEFAULT 'Proses',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        
        "CREATE TABLE IF NOT EXISTS teacher_schedules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            schedule_code VARCHAR(50) UNIQUE,
            employee_id INT,
            teacher_name VARCHAR(100),
            day VARCHAR(20),
            start_time TIME,
            end_time TIME,
            activity VARCHAR(255),
            class_name VARCHAR(50),
            unit VARCHAR(50),
            duty_role VARCHAR(100),
            hours_count INT DEFAULT 1,
            status ENUM('Draft', 'Approved', 'Archived') DEFAULT 'Approved',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        
        "CREATE TABLE IF NOT EXISTS ibadah_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            report_date DATE NOT NULL,
            report_type ENUM('tilawah', 'sholat', 'quyamul_lail', 'other') NOT NULL,
            tilawah_pages INT DEFAULT 0,
            tilawah_notes VARCHAR(255) DEFAULT NULL,
            tilawah_types VARCHAR(255) DEFAULT NULL,
            qiyamul_rakaat INT DEFAULT 0,
            qiyamul_notes VARCHAR(255) DEFAULT NULL,
            sholat_fardhu BOOLEAN DEFAULT FALSE,
            sholat_rawatib BOOLEAN DEFAULT FALSE,
            sholat_dhuha BOOLEAN DEFAULT FALSE,
            sholat_notes VARCHAR(255) DEFAULT NULL,
            sholat_types VARCHAR(255) DEFAULT NULL,
            sholat_locations VARCHAR(255) DEFAULT NULL,
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_emp_date_type (employee_id, report_date, report_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS access_roles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            role_name VARCHAR(120) NOT NULL UNIQUE,
            base_role VARCHAR(50) NOT NULL,
            description VARCHAR(255) NULL,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS access_role_permissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            role_id INT NOT NULL,
            module_key VARCHAR(80) NOT NULL,
            can_view TINYINT(1) DEFAULT 0,
            can_create TINYINT(1) DEFAULT 0,
            can_update TINYINT(1) DEFAULT 0,
            can_delete TINYINT(1) DEFAULT 0,
            can_approve TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_role_module (role_id, module_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS access_role_scopes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            role_id INT NOT NULL,
            scope_type ENUM('unit','jenjang') NOT NULL,
            scope_value VARCHAR(100) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_role_scope (role_id, scope_type, scope_value)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS ref_base_roles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            role_name VARCHAR(50) NOT NULL UNIQUE,
            sort_order INT DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS auth_remember_tokens (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            selector VARCHAR(24) NOT NULL UNIQUE,
            token_hash CHAR(64) NOT NULL,
            user_agent VARCHAR(255) NULL,
            expires_at DATETIME NOT NULL,
            last_used_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS student_late_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NULL,
            teacher_id INT NULL,
            late_date DATE NOT NULL,
            note TEXT NOT NULL,
            student_name VARCHAR(150) NOT NULL,
            student_class VARCHAR(50) NULL,
            student_level VARCHAR(50) NULL,
            teacher_name VARCHAR(150) NOT NULL,
            teacher_unit VARCHAR(100) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_student_late_daily (student_id, late_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ];

    function migrate_sync_table(PDO $pdo, string $createSql) {
        if (!preg_match('/CREATE\s+TABLE\s+(IF\s+NOT\s+EXISTS\s+)?([a-zA-Z0-9_]+)/i', $createSql, $matches)) {
            return;
        }
        $tableName = $matches[2];
        
        // 1. Ensure table exists
        $pdo->exec($createSql);
        
        // 2. Create temporary table to mirror the intended schema
        $tmpTableName = "_tmp_migrate_" . $tableName;
        $pdo->exec("DROP TABLE IF EXISTS `$tmpTableName`");
        $tmpSql = preg_replace('/CREATE\s+TABLE\s+(IF\s+NOT\s+EXISTS\s+)?([a-zA-Z0-9_]+)/i', "CREATE TABLE `$tmpTableName`", $createSql);
        $pdo->exec($tmpSql);
        
        // 3. Compare columns
        $stmtActual = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
        $stmtActual->execute([$tableName]);
        $actualCols = $stmtActual->fetchAll(PDO::FETCH_COLUMN);
        
        $stmtTmp = $pdo->prepare("SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
        $stmtTmp->execute([$tmpTableName]);
        $tmpCols = $stmtTmp->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($tmpCols as $tmpCol) {
            $colName = $tmpCol['COLUMN_NAME'];
            if (!in_array($colName, $actualCols)) {
                // Extract original column definition line
                $lines = explode("\n", $createSql);
                $defLine = "";
                foreach ($lines as $line) {
                    if (preg_match('/^\s*`?'.$colName.'`?\s+(.+)$/i', $line, $lineMatches)) {
                        $defLine = trim($line, ", \t\n\r");
                        break;
                    }
                }
                
                if ($defLine) {
                    try {
                        $pdo->exec("ALTER TABLE `$tableName` ADD COLUMN $defLine");
                        echo "[OK] Added missing column `$colName` to table `$tableName`\n";
                    } catch (Exception $e) {
                        echo "[ERROR] Failed to add column `$colName` to `$tableName`: " . $e->getMessage() . "\n";
                    }
                } else {
                    // Fallback using information_schema
                    $type = $tmpCol['COLUMN_TYPE'];
                    $null = $tmpCol['IS_NULLABLE'] === 'YES' ? 'NULL' : 'NOT NULL';
                    $default = "";
                    if ($tmpCol['COLUMN_DEFAULT'] !== null) {
                        if (strtoupper($tmpCol['COLUMN_DEFAULT']) === 'CURRENT_TIMESTAMP') {
                            $default = "DEFAULT CURRENT_TIMESTAMP";
                        } else {
                            $default = "DEFAULT '" . $tmpCol['COLUMN_DEFAULT'] . "'";
                        }
                    } elseif ($tmpCol['IS_NULLABLE'] === 'YES') {
                        $default = "DEFAULT NULL";
                    }
                    $extra = $tmpCol['EXTRA'];
                    
                    try {
                        $pdo->exec("ALTER TABLE `$tableName` ADD COLUMN `$colName` $type $null $default $extra");
                        echo "[OK] Added missing column `$colName` to table `$tableName` (fallback)\n";
                    } catch (Exception $e) {
                        echo "[ERROR] Failed to add column `$colName` to `$tableName` (fallback): " . $e->getMessage() . "\n";
                    }
                }
            }
        }
        
        // 4. Cleanup
        $pdo->exec("DROP TABLE IF EXISTS `$tmpTableName`");
    }

    foreach ($queries as $sql) {
        migrate_sync_table($pdo, $sql);
    }
    echo "[OK] All baseline tables ensured and schema synchronized.\n";
    
    // Default config values
    try {
        $pdo->exec("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES 
            ('school_name', 'SIMS Sekolah Management'),
            ('school_logo', 'default_logo.png'),
            ('school_favicon', 'default_favicon.png')");
        echo "[OK] Initial settings inserted.\n";
    } catch (Exception $e) {}

    try {
        $pdo->exec("INSERT IGNORE INTO users (username, password, nama_lengkap, role) 
            VALUES ('superadmin', '\$2y\$10\$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Super User Account', 'Superadmin')");
        echo "[OK] Superadmin user checked.\n";
    } catch (Exception $e) {}

    // --- EXTRA COLUMN MIGRATIONS (columns not in CREATE TABLE definitions) ---
    
    // users.access_role_id (from RBAC system)
    if (migrate_has_table($pdo, 'users') && !migrate_has_column($pdo, 'users', 'access_role_id')) {
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN access_role_id INT NULL AFTER role");
            echo "[OK] Added users.access_role_id\n";
        } catch (Exception $e) {}
    }
    
    // leave_requests extra columns (already included in CREATE TABLE above, handled by migrate_sync_table)
    

    // teacher_izin_requests extra columns
    if (migrate_has_table($pdo, 'teacher_izin_requests')) {
        $izin_cols = [
            'attachments' => "TEXT NULL",
            'schedule_replacements' => "TEXT NULL"
        ];
        foreach ($izin_cols as $col => $def) {
            if (!migrate_has_column($pdo, 'teacher_izin_requests', $col)) {
                try {
                    $pdo->exec("ALTER TABLE teacher_izin_requests ADD COLUMN $col $def");
                    echo "[OK] Added teacher_izin_requests.$col\n";
                } catch (Exception $e) {}
            }
        }
    }

    // Ensure izin_request_id is nullable (fix for missing default value error)
    if (migrate_has_table($pdo, 'teacher_schedule_delegations')) {
        try {
            $pdo->exec("ALTER TABLE teacher_schedule_delegations MODIFY izin_request_id INT NULL");
            echo "[OK] Modified teacher_schedule_delegations.izin_request_id to NULL\n";
        } catch (Exception $e) {}
    }
    if (migrate_has_table($pdo, 'teacher_journals')) {
        try {
            $pdo->exec("ALTER TABLE teacher_journals MODIFY izin_request_id INT NULL");
            echo "[OK] Modified teacher_journals.izin_request_id to NULL\n";
        } catch (Exception $e) {}
    }

    echo "\n=== MIGRATION COMPLETED SUCCESSFULLY ===";

} catch (Exception $e) {
    echo "\n[ERROR] Migration failed: " . $e->getMessage();
}

echo "</pre>";
