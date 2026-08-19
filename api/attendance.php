<?php
/**
 * Attendance API
 * Handles check-in and check-out for Guru and Pegawai
 */

require_once dirname(__DIR__) . '/includes/api_guard.php';

// Auth + CSRF + rate limit in one call
$ctx = api_guard(['require_employee' => true]);
$employee_id = $ctx['employee_id'];

ensure_attendance_record_location_snapshot_columns();

$action = $_POST['action'] ?? '';
$latitude = $_POST['latitude'] ?? null;
$longitude = $_POST['longitude'] ?? null;
$latitude = is_numeric($latitude) ? (float) $latitude : null;
$longitude = is_numeric($longitude) ? (float) $longitude : null;

$today = date('Y-m-d');
$now = date('H:i:s');

api_handle(function () use ($pdo, $employee_id, $action, $latitude, $longitude, $today, $now) {
    switch ($action) {
        case 'check_in':
            // Check if already checked in today
            $stmt = $pdo->prepare("SELECT * FROM attendance_records WHERE employee_id = ? AND attendance_date = ?");
            $stmt->execute([$employee_id, $today]);
            $existing = $stmt->fetch();

            if ($existing && $existing['check_in_time']) {
                api_error('Anda sudah check-in hari ini');
            }

            // Resolve target location from employee daily schedule (fallback global setting)
            $target = get_attendance_target_location($employee_id, $today);
            $late_threshold = !empty($target['start_time']) ? $target['start_time'] : '08:00:00';
            $target_lat = $target['latitude'];
            $target_lng = $target['longitude'];
            $target_radius = (int) ($target['radius'] ?? 100);
            $target_day = (string) ($target['day'] ?? get_indo_day_name($today));
            $target_office = (string) ($target['office_name'] ?? 'Lokasi Absen');

            // Determine status (late if check-in after scheduled time + 59 seconds)
            $status = 'Hadir';
            if (strtotime($now) > (strtotime($late_threshold) + 59)) {
                $status = 'Terlambat';
            }

            $distance_m = calculate_distance_meters($latitude, $longitude, $target_lat, $target_lng);
            $is_inside = is_numeric($distance_m) ? ($distance_m <= $target_radius) : null;

            // ── Geofencing: Bina Insan Palu = wajib dalam area ─────
            // Jika lokasi absen adalah kantor utama (Bina Insan Palu / lokasi global),
            // pegawai WAJIB berada dalam radius 30 meter untuk bisa check-in.
            // Jika lokasi jadwal BUKAN kantor utama, boleh absen dari mana saja.
            $school_name = strtolower(trim(get_setting('school_name', '')));
            $office_lower = strtolower(trim($target_office));
            $is_main_campus = (
                $target['source'] === 'global'
                || strpos($office_lower, 'bina insan') !== false
                || ($school_name !== '' && strpos($office_lower, $school_name) !== false)
            );

            if ($is_main_campus) {
                $geofence_radius = $target_radius > 0 ? $target_radius : 100; // Mengikuti radius database, tidak di-hardcode 30m
                if ($latitude === null || $longitude === null) {
                    api_error('Lokasi GPS tidak terdeteksi. Aktifkan GPS untuk absen di area sekolah.');
                }
                if (!is_numeric($distance_m)) {
                    api_error('Gagal menghitung jarak. Pastikan GPS aktif dan coba lagi.');
                }
                if ($distance_m > $geofence_radius) {
                    $distance_display = round($distance_m, 0);
                    api_error("Anda berada {$distance_display}m dari lokasi absen. Maksimal {$geofence_radius}m untuk absen di {$target_office}.");
                }
            }

            if ($existing) {
                $stmt = $pdo->prepare("UPDATE attendance_records SET 
                    check_in_time = ?, check_in_latitude = ?, check_in_longitude = ?,
                    schedule_day = ?, scheduled_start_time = ?, schedule_office_name = ?,
                    schedule_latitude = ?, schedule_longitude = ?, schedule_radius_meters = ?,
                    status = ? WHERE id = ?");
                $stmt->execute([$now, $latitude, $longitude, $target_day, $late_threshold, $target_office, $target_lat, $target_lng, $target_radius, $status, $existing['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO attendance_records 
                    (employee_id, attendance_date, check_in_time, check_in_latitude, check_in_longitude,
                     schedule_day, scheduled_start_time, schedule_office_name, schedule_latitude, schedule_longitude, schedule_radius_meters, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$employee_id, $today, $now, $latitude, $longitude, $target_day, $late_threshold, $target_office, $target_lat, $target_lng, $target_radius, $status]);
            }

            api_success([
                'time' => date('H:i', strtotime($now)),
                'status' => $status,
                'distance_m' => is_numeric($distance_m) ? round($distance_m, 1) : null,
                'radius_m' => $target_radius,
                'is_inside_area' => $is_inside,
                'target_location' => $target_office
            ], 'Check-in berhasil! ' . ($status === 'Terlambat' ? '(Terlambat)' : ''));
            break;

        case 'check_out':
            $stmt = $pdo->prepare("SELECT * FROM attendance_records WHERE employee_id = ? AND attendance_date = ?");
            $stmt->execute([$employee_id, $today]);
            $existing = $stmt->fetch();

            if (!$existing || !$existing['check_in_time']) {
                api_error('Anda belum check-in hari ini');
            }
            if ($existing['check_out_time']) {
                api_error('Anda sudah check-out hari ini');
            }

            $target = get_attendance_target_location($employee_id, $today);
            $target_day = (string) ($target['day'] ?? get_indo_day_name($today));
            $target_office = (string) ($target['office_name'] ?? 'Lokasi Absen');
            $target_start = !empty($target['start_time']) ? $target['start_time'] : null;
            $target_radius = (int) ($target['radius'] ?? 100);

            $stmt = $pdo->prepare("UPDATE attendance_records SET 
                check_out_time = ?, check_out_latitude = ?, check_out_longitude = ?,
                schedule_day = COALESCE(schedule_day, ?), scheduled_start_time = COALESCE(scheduled_start_time, ?),
                schedule_office_name = COALESCE(schedule_office_name, ?), schedule_latitude = COALESCE(schedule_latitude, ?),
                schedule_longitude = COALESCE(schedule_longitude, ?), schedule_radius_meters = COALESCE(schedule_radius_meters, ?)
                WHERE id = ?");
            $stmt->execute([$now, $latitude, $longitude, $target_day, $target_start, $target_office, $target['latitude'], $target['longitude'], $target_radius, $existing['id']]);

            api_success(['time' => date('H:i', strtotime($now))], 'Check-out berhasil!');
            break;

        case 'status':
            $stmt = $pdo->prepare("SELECT * FROM attendance_records WHERE employee_id = ? AND attendance_date = ?");
            $stmt->execute([$employee_id, $today]);
            $record = $stmt->fetch();

            api_success([
                'data' => [
                    'checked_in' => $record && $record['check_in_time'] ? true : false,
                    'checked_out' => $record && $record['check_out_time'] ? true : false,
                    'check_in_time' => $record ? ($record['check_in_time'] ?? null) : null,
                    'check_out_time' => $record ? ($record['check_out_time'] ?? null) : null,
                    'status' => $record ? ($record['status'] ?? null) : null
                ]
            ]);
            break;

        default:
            api_error('Invalid action');
    }
});
