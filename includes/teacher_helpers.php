<?php
/**
 * SIMS — Teacher Izin/Delegation Helpers
 * @since 1.1.0
 */
if (!defined('APP_NAME')) { http_response_code(403); exit('Forbidden'); }

function ensure_ibadah_reports_table() {
    global $pdo; static $initialized = false;
    if ($initialized || !isset($pdo)) return;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS ibadah_reports (
            id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, report_date DATE NOT NULL,
            report_type ENUM('tilawah','sholat','quyamul_lail') NOT NULL,
            tilawah_pages INT DEFAULT NULL, tilawah_notes VARCHAR(255) DEFAULT NULL, tilawah_types VARCHAR(255) DEFAULT NULL,
            sholat_fardhu TINYINT(1) DEFAULT 0, sholat_rawatib TINYINT(1) DEFAULT 0, sholat_dhuha TINYINT(1) DEFAULT 0, sholat_notes VARCHAR(255) DEFAULT NULL, sholat_types VARCHAR(255) DEFAULT NULL, sholat_locations VARCHAR(255) DEFAULT NULL,
            qiyamul_rakaat INT DEFAULT NULL, qiyamul_notes VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_daily_report (employee_id, report_date, report_type),
            INDEX idx_ibadah_employee_date (employee_id, report_date), INDEX idx_ibadah_report_type (report_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Upgrade-safe column checks for ibadah_reports
        $stmtIbadahCol = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ibadah_reports' AND COLUMN_NAME = ?");
        $ibadahColumns = [
            'tilawah_types' => "ALTER TABLE ibadah_reports ADD COLUMN tilawah_types VARCHAR(255) DEFAULT NULL AFTER tilawah_notes",
            'sholat_types' => "ALTER TABLE ibadah_reports ADD COLUMN sholat_types VARCHAR(255) DEFAULT NULL AFTER sholat_notes",
            'sholat_locations' => "ALTER TABLE ibadah_reports ADD COLUMN sholat_locations VARCHAR(255) DEFAULT NULL AFTER sholat_types"
        ];
        foreach ($ibadahColumns as $col => $ddl) { 
            $stmtIbadahCol->execute([$col]); 
            if ((int) $stmtIbadahCol->fetchColumn() <= 0) { 
                try { $pdo->exec($ddl); } catch (Exception $e) {} 
            } 
        }
    } catch (Exception $e) {}
    $initialized = true;
}

function ensure_teacher_izin_schema() {
    global $pdo; static $initialized = false;
    if ($initialized || !isset($pdo)) return;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS teacher_izin_requests (
            id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, izin_date DATE NOT NULL,
            izin_type ENUM('tidak_masuk','keluar_kelas','keluar_sekolah') NOT NULL, time_start TIME NULL, time_end TIME NULL,
            reason TEXT NULL, status ENUM('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
            approval_role VARCHAR(80) NULL, approved_by_user_id INT NULL, approved_at DATETIME NULL, approval_note TEXT NULL,
            rejected_by_user_id INT NULL, rejected_at DATETIME NULL, rejection_note TEXT NULL, created_by_user_id INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_tir_employee_date (employee_id, izin_date), INDEX idx_tir_status (status), INDEX idx_tir_type (izin_type), INDEX idx_tir_approval_role (approval_role)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS teacher_schedule_delegations (
            id INT AUTO_INCREMENT PRIMARY KEY, izin_request_id INT NOT NULL, delegation_date DATE NOT NULL,
            schedule_id INT NOT NULL, source_employee_id INT NOT NULL, replacement_employee_id INT NOT NULL,
            delegation_status ENUM('Active','Cancelled') NOT NULL DEFAULT 'Active', created_by_user_id INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_tsd_delegation (delegation_date, schedule_id, replacement_employee_id),
            INDEX idx_tsd_request (izin_request_id), INDEX idx_tsd_source (source_employee_id, delegation_date),
            INDEX idx_tsd_replacement (replacement_employee_id, delegation_date), INDEX idx_tsd_status (delegation_status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Upgrade-safe column checks for teacher_izin_requests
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
        foreach ($izinColumns as $col => $ddl) { $stmtIzinCol->execute([$col]); if ((int) $stmtIzinCol->fetchColumn() <= 0) { try { $pdo->exec($ddl); } catch (Exception $e) {} } }

        // Ensure enum izin_type and status are up-to-date
        try {
            $st = $pdo->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_izin_requests' AND COLUMN_NAME = 'izin_type' LIMIT 1");
            $st->execute(); $ct = strtolower((string) $st->fetchColumn());
            if ($ct !== '' && strpos($ct, "'keluar_sekolah'") === false) $pdo->exec("ALTER TABLE teacher_izin_requests MODIFY COLUMN izin_type ENUM('tidak_masuk','keluar_kelas','keluar_sekolah') NOT NULL");
        } catch (Exception $e) {}
        try {
            $st = $pdo->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_izin_requests' AND COLUMN_NAME = 'status' LIMIT 1");
            $st->execute(); $ct = strtolower((string) $st->fetchColumn());
            if ($ct !== '' && strpos($ct, "'cancelled'") === false) $pdo->exec("ALTER TABLE teacher_izin_requests MODIFY COLUMN status ENUM('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending'");
        } catch (Exception $e) {}

        // Delegation columns
        $stmtDelCol = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_schedule_delegations' AND COLUMN_NAME = ?");
        $delColumns = [
            'delegation_status' => "ALTER TABLE teacher_schedule_delegations ADD COLUMN delegation_status ENUM('Active','Cancelled') NOT NULL DEFAULT 'Active' AFTER replacement_employee_id",
            'created_by_user_id' => "ALTER TABLE teacher_schedule_delegations ADD COLUMN created_by_user_id INT NULL AFTER delegation_status"
        ];
        foreach ($delColumns as $col => $ddl) { $stmtDelCol->execute([$col]); if ((int) $stmtDelCol->fetchColumn() <= 0) { try { $pdo->exec($ddl); } catch (Exception $e) {} } }

        // Teacher journals columns
        $stmtCol = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_journals' AND COLUMN_NAME = ?");
        $columns = ['duty_role_label' => "ALTER TABLE teacher_journals ADD COLUMN duty_role_label VARCHAR(100) NULL AFTER subject", 'izin_request_id' => "ALTER TABLE teacher_journals ADD COLUMN izin_request_id INT NULL AFTER schedule_id"];
        foreach ($columns as $col => $ddl) { $stmtCol->execute([$col]); if ((int) $stmtCol->fetchColumn() <= 0) { try { $pdo->exec($ddl); } catch (Exception $e) {} } }

        // Teacher journals indexes
        $stmtIdx = $pdo->prepare("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_journals' AND INDEX_NAME = ?");
        $indexes = ['idx_tj_emp_schedule_date' => "ALTER TABLE teacher_journals ADD INDEX idx_tj_emp_schedule_date (employee_id, schedule_id, journal_date)", 'idx_tj_izin_request' => "ALTER TABLE teacher_journals ADD INDEX idx_tj_izin_request (izin_request_id)"];
        foreach ($indexes as $idx => $ddl) { $stmtIdx->execute([$idx]); if ((int) $stmtIdx->fetchColumn() <= 0) { try { $pdo->exec($ddl); } catch (Exception $e) {} } }

        // Ensure journal status enum supports Off
        try {
            $st = $pdo->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_journals' AND COLUMN_NAME = 'status' LIMIT 1");
            $st->execute(); $ct = strtolower((string) $st->fetchColumn());
            if ($ct !== '' && strpos($ct, "'off'") === false) $pdo->exec("ALTER TABLE teacher_journals MODIFY COLUMN status ENUM('Draft','Submitted','Off') NOT NULL DEFAULT 'Submitted'");
        } catch (Exception $e) {}
    } catch (Exception $e) {}
    $initialized = true;
}

function get_teacher_schedules_with_delegations($employee_id, $date, $request_id, $time_start = null, $time_end = null) {
    global $pdo; ensure_teacher_izin_schema();
    $employee_id = (int) $employee_id; $request_id = (int) $request_id; $date = trim((string) $date);
    if ($employee_id <= 0 || $date === '' || !isset($pdo)) return [];
    $day_name = get_indo_day_name($date); $params = [$date, $request_id, $employee_id, $day_name];
    $sql = "SELECT ts.*, d.replacement_employee_id, e.full_name as replacement_name FROM teacher_schedules ts LEFT JOIN teacher_schedule_delegations d ON d.schedule_id = ts.id AND d.delegation_date = ? AND d.izin_request_id = ? AND d.delegation_status = 'Active' LEFT JOIN employees e ON e.id = d.replacement_employee_id WHERE ts.employee_id = ? AND ts.day = ?";
    $time_start = trim((string) $time_start); $time_end = trim((string) $time_end);
    $has_tw = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time_start) && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time_end);
    if ($has_tw) { if (strlen($time_start) === 5) $time_start .= ':00'; if (strlen($time_end) === 5) $time_end .= ':00'; if ($time_start < $time_end) { $sql .= " AND NOT (ts.end_time <= ? OR ts.start_time >= ?)"; $params[] = $time_start; $params[] = $time_end; } }
    $sql .= " ORDER BY ts.start_time ASC, ts.id ASC";
    try { $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Exception $e) { return []; }
}

function get_teacher_schedules_for_date($employee_id, $date, $time_start = null, $time_end = null) {
    global $pdo; ensure_teacher_izin_schema();
    $employee_id = (int) $employee_id; $date = trim((string) $date);
    if ($employee_id <= 0 || $date === '' || !isset($pdo)) return [];
    $day_name = get_indo_day_name($date); $params = [$employee_id, $day_name];
    $sql = "SELECT * FROM teacher_schedules WHERE employee_id = ? AND day = ?";
    $time_start = trim((string) $time_start); $time_end = trim((string) $time_end);
    $has_tw = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time_start) && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time_end);
    if ($has_tw) { if (strlen($time_start) === 5) $time_start .= ':00'; if (strlen($time_end) === 5) $time_end .= ':00'; if ($time_start < $time_end) { $sql .= " AND NOT (end_time <= ? OR start_time >= ?)"; $params[] = $time_start; $params[] = $time_end; } }
    $sql .= " ORDER BY start_time ASC, id ASC";
    try { $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Exception $e) { return []; }
}

function is_schedule_delegated_to_teacher($schedule_id, $replacement_employee_id, $date) {
    global $pdo; ensure_teacher_izin_schema();
    $schedule_id = (int) $schedule_id; $replacement_employee_id = (int) $replacement_employee_id; $date = trim((string) $date);
    if ($schedule_id <= 0 || $replacement_employee_id <= 0 || $date === '' || !isset($pdo)) return false;
    try {
        $stmt = $pdo->prepare("
            SELECT d.id 
            FROM teacher_schedule_delegations d 
            LEFT JOIN teacher_izin_requests r ON r.id = d.izin_request_id 
            LEFT JOIN leave_requests l ON l.id = d.leave_request_id
            WHERE d.schedule_id = ? AND d.replacement_employee_id = ? AND d.delegation_date = ? AND d.delegation_status = 'Active' 
              AND (
                  (d.izin_request_id IS NOT NULL AND r.status = 'Approved')
                  OR
                  (d.leave_request_id IS NOT NULL AND l.status = 'Disetujui')
              )
            LIMIT 1
        ");
        $stmt->execute([$schedule_id, $replacement_employee_id, $date]); return (bool) $stmt->fetchColumn();
    } catch (Exception $e) { return false; }
}

function get_effective_duty_role_label($base_role, $is_delegated = false) {
    if ($is_delegated) return 'Mengganti';
    $base_role = trim((string) $base_role);
    return $base_role !== '' ? $base_role : 'PIC';
}
