<?php
/**
 * SIMS — Attendance Helpers Module
 * GPS distance calculation, schedule resolution, and attendance record management.
 *
 * Extracted from functions.php for modularity.
 * @since 1.1.0
 */

// Prevent direct access.
if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Membuat tabel pencatatan keterlambatan siswa jika belum ada.
 */
function ensure_student_late_reports_table(PDO $pdo)
{
    static $initialized = false;

    if ($initialized) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS student_late_reports (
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
            UNIQUE KEY unique_student_late_daily (student_id, late_date),
            KEY idx_student_late_date (late_date),
            KEY idx_student_late_teacher (teacher_id),
            KEY idx_student_late_level (student_level)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $initialized = true;
}

/**
 * Pastikan kolom snapshot lokasi jadwal tersedia di attendance_records.
 */
function ensure_attendance_record_location_snapshot_columns()
{
    global $pdo;
    static $initialized = false;

    if ($initialized || !isset($pdo)) {
        return;
    }

    try {
        $stmtTable = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'attendance_records'
        ");
        $stmtTable->execute();
        $has_table = (int) $stmtTable->fetchColumn() > 0;
        if (!$has_table) {
            $initialized = true;
            return;
        }

        $columns = [
            'check_in_latitude' => "ALTER TABLE attendance_records ADD COLUMN check_in_latitude DECIMAL(10,8) NULL AFTER check_in_time",
            'check_in_longitude' => "ALTER TABLE attendance_records ADD COLUMN check_in_longitude DECIMAL(11,8) NULL AFTER check_in_latitude",
            'check_out_latitude' => "ALTER TABLE attendance_records ADD COLUMN check_out_latitude DECIMAL(10,8) NULL AFTER check_out_time",
            'check_out_longitude' => "ALTER TABLE attendance_records ADD COLUMN check_out_longitude DECIMAL(11,8) NULL AFTER check_out_latitude",
            'schedule_day' => "ALTER TABLE attendance_records ADD COLUMN schedule_day VARCHAR(20) NULL AFTER attendance_date",
            'scheduled_start_time' => "ALTER TABLE attendance_records ADD COLUMN scheduled_start_time TIME NULL AFTER schedule_day",
            'schedule_office_name' => "ALTER TABLE attendance_records ADD COLUMN schedule_office_name VARCHAR(100) NULL AFTER scheduled_start_time",
            'schedule_latitude' => "ALTER TABLE attendance_records ADD COLUMN schedule_latitude DECIMAL(10,8) NULL AFTER schedule_office_name",
            'schedule_longitude' => "ALTER TABLE attendance_records ADD COLUMN schedule_longitude DECIMAL(11,8) NULL AFTER schedule_latitude",
            'schedule_radius_meters' => "ALTER TABLE attendance_records ADD COLUMN schedule_radius_meters INT NULL AFTER schedule_longitude"
        ];

        $stmtCol = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'attendance_records'
              AND COLUMN_NAME = ?
        ");

        foreach ($columns as $column_name => $ddl) {
            $stmtCol->execute([$column_name]);
            $exists = (int) $stmtCol->fetchColumn() > 0;
            if (!$exists) {
                $pdo->exec($ddl);
            }
        }
    } catch (Exception $e) {
        // Silent fallback, keep attendance flow alive.
    }

    $initialized = true;
}

/**
 * Ambil nama hari Indonesia dari tanggal.
 */
function get_indo_day_name($date = null)
{
    $date = $date ?: date('Y-m-d');
    $days = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu'
    ];

    $en_day = date('l', strtotime((string) $date));
    return $days[$en_day] ?? 'Senin';
}

/**
 * Ambil jadwal absen pegawai untuk tanggal tertentu.
 */
function get_employee_schedule_for_date($employee_id, $date = null)
{
    global $pdo;
    $employee_id = (int) $employee_id;
    if ($employee_id <= 0 || !isset($pdo)) {
        return null;
    }

    $day_name = get_indo_day_name($date ?: date('Y-m-d'));

    try {
        $stmt = $pdo->prepare("
            SELECT day, start_time, office_name, latitude, longitude
            FROM attendance_schedules
            WHERE employee_id = ? AND day = ?
            LIMIT 1
        ");
        $stmt->execute([$employee_id, $day_name]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Ambil lokasi target validasi absen.
 * Prioritas: jadwal harian pegawai -> fallback lokasi global sekolah.
 */
function get_attendance_target_location($employee_id, $date = null)
{
    $employee_id = (int) $employee_id;
    $radius = max(1, (int) get_setting('attendance_radius', '100'));
    $fallback_lat = get_setting('school_lat', '-0.9169');
    $fallback_lng = get_setting('school_lng', '119.8437');
    $fallback_office = get_setting('school_name', 'Sekolah');

    $target = [
        'source' => 'global',
        'day' => get_indo_day_name($date ?: date('Y-m-d')),
        'start_time' => null,
        'office_name' => (string) $fallback_office,
        'latitude' => is_numeric($fallback_lat) ? (float) $fallback_lat : 0.0,
        'longitude' => is_numeric($fallback_lng) ? (float) $fallback_lng : 0.0,
        'radius' => $radius
    ];

    $schedule = get_employee_schedule_for_date($employee_id, $date);
    if (!$schedule) {
        return $target;
    }

    $target['day'] = (string) ($schedule['day'] ?? $target['day']);
    $target['start_time'] = !empty($schedule['start_time']) ? (string) $schedule['start_time'] : null;

    $schedule_lat = $schedule['latitude'] ?? null;
    $schedule_lng = $schedule['longitude'] ?? null;
    $has_schedule_point = is_numeric($schedule_lat) && is_numeric($schedule_lng);
    if ($has_schedule_point) {
        $target['source'] = 'schedule';
        $target['latitude'] = (float) $schedule_lat;
        $target['longitude'] = (float) $schedule_lng;
        $schedule_office = trim((string) ($schedule['office_name'] ?? ''));
        if ($schedule_office !== '') {
            $target['office_name'] = $schedule_office;
        }
    }

    return $target;
}

/**
 * Hitung jarak 2 titik koordinat (meter) dengan rumus Haversine.
 */
function calculate_distance_meters($lat1, $lon1, $lat2, $lon2)
{
    if (
        !is_numeric($lat1) || !is_numeric($lon1) ||
        !is_numeric($lat2) || !is_numeric($lon2)
    ) {
        return null;
    }

    $lat1 = (float) $lat1;
    $lon1 = (float) $lon1;
    $lat2 = (float) $lat2;
    $lon2 = (float) $lon2;

    $earth_radius = 6371000.0; // meter
    $dlat = deg2rad($lat2 - $lat1);
    $dlon = deg2rad($lon2 - $lon1);
    $a = sin($dlat / 2) * sin($dlat / 2)
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
        * sin($dlon / 2) * sin($dlon / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

    return $earth_radius * $c;
}
