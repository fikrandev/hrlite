<?php
$page_title = 'Jadwal Absen Pegawai';
$active_menu = 'jadwal_absen';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(array_values(array_unique(array_merge(admin_panel_roles(), ['Waka Kurikulum']))));
check_permission('attendance_schedule', 'view');
$can_absen_create = user_can('attendance_schedule', 'create', true);
$can_absen_update = user_can('attendance_schedule', 'update', true);
$can_absen_delete = user_can('attendance_schedule', 'delete', true);

// Handle Get Rekap Detail via AJAX
if (isset($_GET['action']) && $_GET['action'] == 'get_rekap_detail') {
    header('Content-Type: application/json');
    $employee_id = $_GET['employee_id'] ?? 0;
    $start_date = $_GET['start_date'] ?? date('Y-m-01');
    $end_date = $_GET['end_date'] ?? date('Y-m-t');

    // Fetch details (all attendance statuses)
    $stmt = $pdo->prepare("
        SELECT attendance_date, status, check_in_time 
        FROM attendance_records 
        WHERE employee_id = ? AND attendance_date BETWEEN ? AND ?
        ORDER BY attendance_date ASC
    ");
    $stmt->execute([$employee_id, $start_date, $end_date]);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $details = [];
    foreach ($records as $r) {
        $details[$r['attendance_date']] = $r;
    }

    // Fetch Izin Tidak Masuk
    $izin_stmt = $pdo->prepare("
        SELECT izin_date 
        FROM teacher_izin_requests 
        WHERE employee_id = ? AND status = 'Approved' AND izin_type = 'tidak_masuk'
          AND izin_date BETWEEN ? AND ?
    ");
    $izin_stmt->execute([$employee_id, $start_date, $end_date]);
    $izin_tidak_masuk = $izin_stmt->fetchAll(PDO::FETCH_COLUMN);

    // Fetch cuti
    $leave_stmt = $pdo->prepare("
        SELECT selected_dates 
        FROM leave_requests 
        WHERE employee_id = ? AND status = 'Disetujui'
          AND start_date <= ? AND end_date >= ?
    ");
    $leave_stmt->execute([$employee_id, $end_date, $start_date]);
    $leave_requests = $leave_stmt->fetchAll(PDO::FETCH_ASSOC);

    $cuti_dates = [];
    $start_ts = strtotime($start_date);
    $end_ts = strtotime($end_date);
    foreach ($leave_requests as $lr) {
        $dates = explode(',', $lr['selected_dates']);
        foreach ($dates as $d) {
            $d = trim($d);
            if (empty($d)) continue;
            $d_ts = strtotime($d);
            if ($d_ts >= $start_ts && $d_ts <= $end_ts) {
                $cuti_dates[] = $d;
            }
        }
    }
    sort($cuti_dates);

    echo json_encode([
        'status' => 'success',
        'details' => $details,
        'cuti_dates' => $cuti_dates,
        'izin_tidak_masuk' => $izin_tidak_masuk
    ]);
    exit;
}

$tab = isset($_GET['tab']) ? $_GET['tab'] : 'jadwal';

$get_attendance_unit_coordinate_map = static function () {
    $raw = json_decode(get_setting('attendance_unit_coordinates', ''), true);
    if (!is_array($raw)) {
        return [];
    }

    if (isset($raw['units']) && is_array($raw['units'])) {
        $raw = $raw['units'];
    }

    $map = [];
    foreach ($raw as $unit_name => $coords) {
        $unit_name = trim((string) $unit_name);
        if ($unit_name === '' || !is_array($coords)) {
            continue;
        }

        $lat = trim((string) ($coords['latitude'] ?? ''));
        $lng = trim((string) ($coords['longitude'] ?? ''));
        $map[$unit_name] = [
            'latitude' => $lat,
            'longitude' => $lng
        ];
    }

    return $map;
};

// Handle Delete Schedule
if (isset($_GET['delete_schedule'])) {
    ensure_can('attendance_schedule', 'delete', APP_URL . '/admin/jadwal_absen.php?tab=jadwal');
    $id = $_GET['delete_schedule'];
    $stmt = $pdo->prepare("DELETE FROM attendance_schedules WHERE id = ?");
    if ($stmt->execute([$id])) {
        redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'success', 'Jadwal absen berhasil dihapus!');
    }
}

// Handle Import Schedule
if (isset($_POST['import_schedule'])) {
    ensure_can('attendance_schedule', 'create', APP_URL . '/admin/jadwal_absen.php?tab=jadwal');
    if (!empty($_FILES['file_csv']['name'])) {
        $filename = $_FILES['file_csv']['tmp_name'];
        $file = new SplFileObject($filename);
        $firstLine = $file->fgets();
        $sep = (strpos($firstLine, ';') !== false) ? ';' : ',';
        $file = null;

        $handle = fopen($filename, "r");
        fgetcsv($handle, 1000, $sep); // Skip Header

        $count = 0;
        $errors = 0;

        $pdo->beginTransaction();
        try {
            $stmt_check_emp = $pdo->prepare("SELECT id FROM employees WHERE employee_id = ? LIMIT 1");
            $stmt_insert = $pdo->prepare("INSERT INTO attendance_schedules (employee_id, day, office_name, latitude, longitude) VALUES (?, ?, ?, ?, ?)");

            while (($row = fgetcsv($handle, 1000, $sep)) !== FALSE) {
                // [0]id_pegawai, [1]hari, [2]nama_kantor, [3]lintang, [4]bujur
                $emp_id_str = trim($row[0] ?? '');
                $day = trim($row[1] ?? '');
                $office = trim($row[2] ?? '');
                $lat = trim($row[3] ?? '');
                $long = trim($row[4] ?? '');

                if (empty($emp_id_str) || empty($day))
                    continue;

                $stmt_check_emp->execute([$emp_id_str]);
                $emp = $stmt_check_emp->fetch();

                if (!$emp) {
                    $errors++;
                    continue;
                }

                $stmt_insert->execute([$emp['id'], $day, $office, $lat, $long]);
                $count++;
            }

            $pdo->commit();
            fclose($handle);

            if ($count > 0) {
                redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'success', "$count jadwal berhasil diimport!");
            } else {
                redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'warning', "Kosong atau format salah.");
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'error', 'Error: ' . $e->getMessage());
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';

    // === EDIT ABSEN ===
    if ($action == 'edit_absen') {
        ensure_can('attendance_schedule', 'update', APP_URL . '/admin/jadwal_absen.php?tab=data');
        $id = $_POST['id'] ?? '';
        $check_in_time = $_POST['check_in_time'] ?: null;
        $check_out_time = $_POST['check_out_time'] ?: null;
        $status = $_POST['status'] ?? 'Hadir';
        
        $stmt = $pdo->prepare("UPDATE attendance_records SET check_in_time = ?, check_out_time = ?, status = ? WHERE id = ?");
        if ($stmt->execute([$check_in_time, $check_out_time, $status, $id])) {
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=data', 'success', 'Data absen berhasil diperbarui!');
        } else {
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=data', 'error', 'Gagal memperbarui data absen.');
        }
    }

    // === DELETE ABSEN ===
    if ($action == 'delete_absen') {
        ensure_can('attendance_schedule', 'delete', APP_URL . '/admin/jadwal_absen.php?tab=data');
        $id = $_POST['id'] ?? '';
        
        $stmt = $pdo->prepare("DELETE FROM attendance_records WHERE id = ?");
        if ($stmt->execute([$id])) {
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=data', 'success', 'Data absen berhasil dihapus!');
        } else {
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=data', 'error', 'Gagal menghapus data absen.');
        }
    }

    // === SET DEFAULT SCHEDULE ===
    if ($action == 'set_default_schedule') {
        ensure_can('attendance_schedule', 'update', APP_URL . '/admin/jadwal_absen.php?tab=jadwal');
        try {
            $pdo->beginTransaction();
            $pdo->exec("DELETE FROM attendance_schedules");

            $employees = $pdo->query("SELECT id, employment_unit FROM employees WHERE status='Aktif'")->fetchAll();
            $stmt = $pdo->prepare("INSERT INTO attendance_schedules (employee_id, day, start_time, office_name, latitude, longitude) VALUES (?, ?, ?, ?, ?, ?)");
            $attendance_unit_coordinate_map = $get_attendance_unit_coordinate_map();

            // Load saved default config from settings
            $default_config = json_decode(get_setting('attendance_default_config', ''), true);

            // Fallback to hardcoded defaults if no config saved
            if (empty($default_config)) {
                $default_config = [
                    'office_name' => 'Bina Insan Palu',
                    'latitude' => '-0.9159992',
                    'longitude' => '119.8577063',
                    'schedule' => [
                        'Senin' => '07:00',
                        'Selasa' => '07:00',
                        'Rabu' => '07:00',
                        'Kamis' => '07:00',
                        'Jumat' => '07:00',
                        'Sabtu' => '07:30'
                    ]
                ];
            }

            $office = $default_config['office_name'];
            $lat = $default_config['latitude'];
            $long = $default_config['longitude'];
            $schedule = $default_config['schedule'];

            foreach ($employees as $emp) {
                $emp_unit = trim((string) ($emp['employment_unit'] ?? ''));
                $unit_coords = $attendance_unit_coordinate_map[$emp_unit] ?? null;
                $emp_office = $office;
                $emp_lat = $lat;
                $emp_long = $long;

                if ($unit_coords) {
                    if (is_numeric($unit_coords['latitude'] ?? null)) {
                        $emp_lat = $unit_coords['latitude'];
                    }
                    if (is_numeric($unit_coords['longitude'] ?? null)) {
                        $emp_long = $unit_coords['longitude'];
                    }
                }

                foreach ($schedule as $day => $time) {
                    $stmt->execute([$emp['id'], $day, $time, $emp_office, $emp_lat, $emp_long]);
                }
            }
            $pdo->commit();
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'success', 'Jadwal Default berhasil diterapkan!');
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'error', 'Error: ' . $e->getMessage());
        }
    }

    // === SAVE SCHEDULE SNAPSHOT ===
    if ($action == 'save_schedule_snapshot') {
        ensure_can('attendance_schedule', 'update', APP_URL . '/admin/jadwal_absen.php?tab=jadwal');
        try {
            $unit_latitudes = $_POST['unit_latitude'] ?? [];
            $unit_longitudes = $_POST['unit_longitude'] ?? [];
            $unit_coordinate_map = [];
            $updated_units = 0;

            $pdo->beginTransaction();

            if (is_array($unit_latitudes) || is_array($unit_longitudes)) {
                $update_unit_schedule = $pdo->prepare("
                    UPDATE attendance_schedules s
                    JOIN employees e ON s.employee_id = e.id
                    SET s.latitude = ?, s.longitude = ?
                    WHERE e.employment_unit = ?
                ");

                $unit_names = array_unique(array_merge(
                    array_keys(is_array($unit_latitudes) ? $unit_latitudes : []),
                    array_keys(is_array($unit_longitudes) ? $unit_longitudes : [])
                ));

                foreach ($unit_names as $unit_name) {
                    $unit_name = trim((string) $unit_name);
                    if ($unit_name === '') {
                        continue;
                    }

                    $lat_raw = trim((string) ($unit_latitudes[$unit_name] ?? ''));
                    $lng_raw = trim((string) ($unit_longitudes[$unit_name] ?? ''));

                    if ($lat_raw === '' && $lng_raw === '') {
                        continue;
                    }

                    if ($lat_raw === '' || $lng_raw === '') {
                        throw new Exception("Koordinat unit {$unit_name} harus lengkap.");
                    }

                    if (!is_numeric($lat_raw) || !is_numeric($lng_raw)) {
                        throw new Exception("Koordinat unit {$unit_name} harus berupa angka yang valid.");
                    }

                    $unit_coordinate_map[$unit_name] = [
                        'latitude' => $lat_raw,
                        'longitude' => $lng_raw
                    ];

                    $update_unit_schedule->execute([$lat_raw, $lng_raw, $unit_name]);
                    $updated_units++;
                }

                if (!empty($unit_coordinate_map)) {
                    $stmt_unit_coords = $pdo->prepare("
                        INSERT INTO settings (setting_key, setting_value)
                        VALUES ('attendance_unit_coordinates', ?)
                        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                    ");
                    $stmt_unit_coords->execute([json_encode([
                        'updated_at' => date('Y-m-d H:i:s'),
                        'units' => $unit_coordinate_map
                    ])]);
                }
            }

            // Get all current schedules
            $schedules = $pdo->query("SELECT employee_id, day, start_time, office_name, latitude, longitude FROM attendance_schedules")->fetchAll(PDO::FETCH_ASSOC);

            if (empty($schedules)) {
                $pdo->rollBack();
                redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'warning', 'Tidak ada jadwal untuk disimpan!');
            }

            $snapshot = [
                'saved_at' => date('Y-m-d H:i:s'),
                'schedules' => $schedules
            ];

            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('attendance_schedule_snapshot', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            $stmt->execute([json_encode($snapshot)]);
            $pdo->commit();

            $message = 'Jadwal saat ini berhasil disimpan sebagai snapshot!';
            if ($updated_units > 0) {
                $message .= " Koordinat {$updated_units} unit pendidikan juga diperbarui.";
            }
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'success', $message);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'error', 'Error: ' . $e->getMessage());
        }
    }

    // === RESTORE SCHEDULE SNAPSHOT ===
    if ($action == 'restore_schedule_snapshot') {
        ensure_can('attendance_schedule', 'update', APP_URL . '/admin/jadwal_absen.php?tab=jadwal');
        try {
            $snapshot_json = get_setting('attendance_schedule_snapshot', '');
            $snapshot = json_decode($snapshot_json, true);

            if (empty($snapshot) || empty($snapshot['schedules'])) {
                redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'warning', 'Tidak ada snapshot yang tersimpan!');
            }

            $pdo->beginTransaction();
            $pdo->exec("DELETE FROM attendance_schedules");

            $stmt = $pdo->prepare("INSERT INTO attendance_schedules (employee_id, day, start_time, office_name, latitude, longitude) VALUES (?, ?, ?, ?, ?, ?)");

            foreach ($snapshot['schedules'] as $s) {
                $stmt->execute([$s['employee_id'], $s['day'], $s['start_time'], $s['office_name'], $s['latitude'], $s['longitude']]);
            }

            $pdo->commit();
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'success', 'Jadwal berhasil dikembalikan dari snapshot (disimpan: ' . $snapshot['saved_at'] . ')!');
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'error', 'Error: ' . $e->getMessage());
        }
    }

    // === EDIT SCHEDULE ===
    if ($action == 'edit_schedule') {
        ensure_can('attendance_schedule', 'update', APP_URL . '/admin/jadwal_absen.php?tab=jadwal');
        $id = $_POST['schedule_id'];
        $employee_id = $_POST['employee_id'];
        $day = $_POST['day'];
        $start_time = $_POST['start_time'];
        $office = $_POST['office_name'];
        $lat = $_POST['latitude'];
        $long = $_POST['longitude'];
        $is_ajax = isset($_POST['ajax']);

        try {
            $stmt = $pdo->prepare("UPDATE attendance_schedules SET employee_id=?, day=?, start_time=?, office_name=?, latitude=?, longitude=? WHERE id=?");
            $stmt->execute([$employee_id, $day, $start_time, $office, $lat, $long, $id]);

            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'success', 'message' => 'Jadwal berhasil diperbarui!', 'data' => $_POST]);
                exit;
            }
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'success', 'Jadwal berhasil diperbarui!');
        } catch (Exception $e) {
            if ($is_ajax) {
                http_response_code(500);
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'Gagal: ' . $e->getMessage()]);
                exit;
            }
            redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'error', 'Gagal: ' . $e->getMessage());
        }
    }

    // === ADD SCHEDULE ===
    elseif ($action == 'add_schedule') {
        ensure_can('attendance_schedule', 'create', APP_URL . '/admin/jadwal_absen.php?tab=jadwal');
        $employee_id = $_POST['employee_id'] ?? null;
        $day = $_POST['day'] ?? null;
        $start_time = $_POST['start_time'] ?? '';
        $office = $_POST['office_name'] ?? '';
        $lat = $_POST['latitude'] ?? '';
        $long = $_POST['longitude'] ?? '';

        if ($employee_id && $day) {
            try {
                // Check if exists
                $check = $pdo->prepare("SELECT id FROM attendance_schedules WHERE employee_id = ? AND day = ?");
                $check->execute([$employee_id, $day]);
                if ($check->rowCount() > 0) {
                    redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'warning', 'Jadwal untuk pegawai dan hari tersebut sudah ada.');
                }

                $stmt = $pdo->prepare("INSERT INTO attendance_schedules (employee_id, day, start_time, office_name, latitude, longitude) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$employee_id, $day, $start_time, $office, $lat, $long]);

                redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'success', 'Jadwal berhasil ditambahkan!');
            } catch (Exception $e) {
                redirect(APP_URL . '/admin/jadwal_absen.php?tab=jadwal', 'error', 'Gagal: ' . $e->getMessage());
            }
        }
    }

    // === MASS UPDATE SCHEDULE ===
    elseif ($action == 'mass_update_schedule') {
        ensure_can('attendance_schedule', 'update', APP_URL . '/admin/jadwal_absen.php?tab=jadwal');
        $unit = $_POST['unit'] ?? '';
        $day = $_POST['day'];
        $start_time = $_POST['start_time'];
        $office = $_POST['office_name'];
        $lat = $_POST['latitude'];
        $long = $_POST['longitude'];

        try {
            if (!empty($unit)) {
                // Update based on Unit
                $sql = "UPDATE attendance_schedules s
                        JOIN employees e ON s.employee_id = e.id
                        SET s.start_time = ?, s.office_name = ?, s.latitude = ?, s.longitude = ?
                        WHERE s.day = ? AND e.employment_unit = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$start_time, $office, $lat, $long, $day, $unit]);

                $msg = "Jadwal untuk Unit '$unit' pada hari $day berhasil diperbarui!";
            } else {
                // Update ALL
                $sql = "UPDATE attendance_schedules 
                        SET start_time = ?, office_name = ?, latitude = ?, longitude = ?
                        WHERE day = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$start_time, $office, $lat, $long, $day]);

                $msg = "Jadwal untuk SEMUA pegawai pada hari $day berhasil diperbarui!";
            }

            redirect(APP_URL . '/admin/jadwal-absen?tab=jadwal', 'success', $msg);
        } catch (Exception $e) {
            redirect(APP_URL . '/admin/jadwal-absen?tab=jadwal', 'error', 'Gagal: ' . $e->getMessage());
        }
    }
}

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Tom Select CSS -->
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>

<style>
    .ts-control {
        border-radius: 0.75rem !important;
        padding: 0.75rem 1rem !important;
        background-color: #f9fafb !important;
        border: 1px solid #e5e7eb !important;
        font-size: 0.875rem !important;
    }

    .ts-control:focus-within {
        border-color: #3b82f6 !important;
        background-color: white !important;
    }

    .ts-dropdown {
        border-radius: 1rem !important;
        z-index: 10001 !important;
    }

    .ts-dropdown .active {
        background-color: #3b82f6 !important;
        color: white !important;
    }
</style>

<div class="space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800">Absen Pegawai</h1>
            <p class="text-gray-500 font-medium mt-1">Kelola data kehadiran, jadwal, dan rekapitulasi absen.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <?php if ($can_absen_update): ?>
                <button onclick="openModal('modalSetDefault')"
                    class="bg-purple-500 hover:bg-purple-600 text-white font-bold py-3 px-6 rounded-2xl shadow-lg shadow-purple-500/20 active:scale-95 transition-all flex items-center">
                    <i class="fas fa-magic mr-2"></i> Set Default
                </button>
                <button onclick="openModal('modalMassUpdate')"
                    class="bg-orange-500 hover:bg-orange-600 text-white font-bold py-3 px-6 rounded-2xl shadow-lg shadow-orange-500/20 active:scale-95 transition-all flex items-center">
                    <i class="fas fa-layer-group mr-2"></i> Update Massal
                </button>
            <?php endif; ?>

            <?php if ($can_absen_create): ?>
                <button onclick="openModal('modalTambahJadwal')"
                    class="bg-blue-500 hover:bg-blue-600 text-white font-bold py-3 px-6 rounded-2xl shadow-lg shadow-blue-500/20 active:scale-95 transition-all flex items-center">
                    <i class="fas fa-plus mr-2"></i> Tambah Jadwal
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-col md:flex-row justify-between items-center gap-4 mb-6">
        <div
            class="flex space-x-1 bg-white p-1 rounded-2xl shadow-sm border border-gray-100 w-full md:w-auto overflow-x-auto">
            <a href="?tab=jadwal"
                class="flex-1 md:w-40 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all whitespace-nowrap <?= $tab == 'jadwal' ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                <i class="fas fa-calendar-alt mr-2"></i> Jadwal
            </a>
            <a href="?tab=data"
                class="flex-1 md:w-40 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all whitespace-nowrap <?= $tab == 'data' ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                <i class="fas fa-user-clock mr-2"></i> Data Absen
            </a>
            <a href="?tab=rekap"
                class="flex-1 md:w-40 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all whitespace-nowrap <?= $tab == 'rekap' ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                <i class="fas fa-clipboard-list mr-2"></i> Rekap Absen
            </a>
        </div>
    </div>

    <?php if ($tab == 'jadwal'): ?>
        <?php
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = 1000;
        $offset = ($page - 1) * $limit;

        $total_data = $pdo->query("SELECT COUNT(DISTINCT employee_id) FROM attendance_schedules")->fetchColumn();
        $total_pages = ceil($total_data / $limit);

        // Fetch Data Joined
        $stmt = $pdo->prepare("
            SELECT s.*, e.full_name as employee_name 
            FROM attendance_schedules s 
            JOIN employees e ON s.employee_id = e.id 
            ORDER BY e.full_name ASC 
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $raw_schedules = $stmt->fetchAll();

        // Group by Employee
        $matrix = [];
        foreach ($raw_schedules as $s) {
            $name = $s['employee_name'];
            if (!isset($matrix[$name])) {
                $matrix[$name] = [
                    'employee_id' => $s['employee_id'],
                    'days' => []
                ];
            }
            $matrix[$name]['days'][$s['day']] = $s;
        }
        ?>

        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div
                class="px-8 py-6 border-b border-gray-100 flex flex-col md:flex-row justify-between items-center gap-4 bg-gray-50/30">
                <div class="flex items-center gap-3">
                    <div
                        class="w-10 h-10 rounded-xl bg-orange-100 text-orange-600 flex items-center justify-center text-lg">
                        <i class="fas fa-map-marker-alt"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Matrix Lokasi Absen</h2>
                        <p class="text-xs text-gray-400 font-medium">Monitoring lokasi absensi per hari</p>
                    </div>
                </div>
                <!-- Search + Snapshot Buttons -->
                <div class="flex items-center gap-3 w-full md:w-auto">
                    <div class="relative flex-1 md:w-64">
                        <input type="text" id="employeeSearch" placeholder="Cari Pegawai..."
                            class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-gray-200 bg-white text-sm font-bold text-gray-700 focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 transition-all shadow-sm">
                        <i class="fas fa-search absolute left-4 top-3.5 text-gray-400"></i>
                    </div>
                    <?php if ($can_absen_update): ?>
                        <button onclick="openModal('modalSimpanSnapshot')"
                            class="bg-teal-500 hover:bg-teal-600 text-white font-bold py-2.5 px-4 rounded-xl shadow-lg shadow-teal-500/20 active:scale-95 transition-all flex items-center text-sm whitespace-nowrap">
                            <i class="fas fa-save mr-2"></i> Simpan
                        </button>
                        <button onclick="openModal('modalRestoreSnapshot')"
                            class="bg-indigo-500 hover:bg-indigo-600 text-white font-bold py-2.5 px-4 rounded-xl shadow-lg shadow-indigo-500/20 active:scale-95 transition-all flex items-center text-sm whitespace-nowrap">
                            <i class="fas fa-undo mr-2"></i> Restore
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="overflow-auto h-[calc(100vh-280px)] custom-scrollbar relative">
                <!-- Loading State -->
                <div id="schedule-loading" class="absolute inset-0 z-[100] bg-white min-h-full">
                    <div class="sticky top-0 h-[calc(100vh-280px)] flex flex-col items-center justify-center gap-3">
                        <div class="w-10 h-10 border-4 border-orange-100 border-t-orange-500 rounded-full animate-spin">
                        </div>
                        <p class="text-[10px] font-black text-orange-400 uppercase tracking-widest animate-pulse">Memuat
                            Data...</p>
                    </div>
                </div>

                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-50 border-b border-gray-100 sticky top-0 z-40 shadow-sm ring-1 ring-gray-900/5">
                        <tr>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-left sticky left-0 bg-gray-50 z-[60] w-48 border-r border-gray-100 shadow-[4px_0_24px_rgba(0,0,0,0.02)]">
                                Nama Pegawai
                            </th>
                            <?php
                            $days_map = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                            foreach ($days_map as $d): ?>
                                <th
                                    class="px-4 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center border-l border-gray-100 min-w-[140px]">
                                    <?= $d ?>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($matrix)): ?>
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-gray-400 italic">Belum ada data jadwal.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($matrix as $name => $data): ?>
                                <tr class="hover:bg-gray-50 transition-colors group" data-employee-name="<?= htmlspecialchars(mb_strtolower($name), ENT_QUOTES, 'UTF-8') ?>">
                                    <!-- Name Column -->
                                    <td
                                        class="px-6 py-4 sticky left-0 bg-white z-20 border-r border-gray-100 group-hover:bg-gray-50 transition-colors">
                                        <div class="flex items-center gap-3">
                                            <div
                                                class="w-8 h-8 rounded-lg bg-gray-100 flex items-center justify-center text-gray-500 font-bold text-xs uppercase">
                                                <?= substr($name, 0, 2) ?>
                                            </div>
                                            <span class="text-xs font-bold text-gray-700 w-32 truncate"
                                                title="<?= htmlspecialchars($name) ?>">
                                                <?= htmlspecialchars($name) ?>
                                            </span>
                                        </div>
                                    </td>

                                    <!-- Days Columns -->
                                    <?php foreach ($days_map as $day): ?>
                                        <td class="px-2 py-3 border-l border-gray-50 align-top">
                                            <?php if (isset($data['days'][$day])):
                                                $s = $data['days'][$day];
                                                ?>
                                                <div id="schedule-cell-<?= $s['id'] ?>"
                                                    class="relative group/cell bg-blue-50/50 hover:bg-blue-50 border border-blue-100 p-3 rounded-xl transition-all h-full">
                                                    <div class="flex items-start justify-between mb-2">
                                                        <div class="text-[10px] font-bold text-blue-600 uppercase tracking-wider">
                                                            <?= htmlspecialchars($s['office_name']) ?>
                                                        </div>
                                                        <span
                                                            class="text-[10px] font-black text-orange-500 bg-orange-50 border border-orange-200 px-2 py-1 rounded-md leading-none shadow-sm"><?= date('H:i', strtotime($s['start_time'] ?? '07:00')) ?></span>
                                                    </div>

                                                    <!-- Coords (Truncated) -->
                                                    <div class="text-[9px] text-gray-400 font-mono mb-2">
                                                        <?= number_format($s['latitude'], 4) ?>,
                                                        <?= number_format($s['longitude'], 4) ?>
                                                    </div>

                                                    <!-- Actions -->
                                                    <div
                                                        class="flex justify-end gap-1 opacity-0 group-hover/cell:opacity-100 transition-opacity">
                                                        <?php
                                                        $s['teacher_name'] = $name; // Hack for edit modal to show name
                                                        $jsonS = htmlspecialchars(json_encode($s), ENT_QUOTES, 'UTF-8');
                                                        ?>
                                                        <?php if ($can_absen_update): ?>
                                                            <button type="button" onclick="openEditSchedule(<?= $jsonS ?>)"
                                                                class="w-5 h-5 rounded bg-white text-blue-500 hover:text-blue-600 shadow-sm flex items-center justify-center transition-colors">
                                                                <i class="fas fa-pencil-alt text-[10px]"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                        <?php if ($can_absen_delete): ?>
                                                            <button type="button" onclick="confirmDelete(<?= $s['id'] ?>)"
                                                                class="w-5 h-5 rounded bg-white text-rose-500 hover:text-rose-600 shadow-sm flex items-center justify-center transition-colors">
                                                                <i class="fas fa-trash text-[10px]"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <div class="h-full flex items-center justify-center">
                                                    <span class="text-gray-200 text-lg">&middot;</span>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($tab == 'data'): ?>
        <?php
        // --- DATA ABSEN FILTERS & LOGIC ---
    
        // 1. Filters
        $start_date = $_GET['start_date'] ?? get_setting('journal_start_date', date('Y-m-01'));
        $end_date = $_GET['end_date'] ?? get_setting('journal_end_date', date('Y-m-t'));
        $unit_filter = $_GET['unit'] ?? '';

        // 2. Build Query
        $params = [$start_date, $end_date];
        $sql = "SELECT ar.*, e.full_name, e.employment_unit 
                FROM attendance_records ar
                JOIN employees e ON ar.employee_id = e.id
                WHERE ar.attendance_date BETWEEN ? AND ?";

        if (!empty($unit_filter)) {
            $sql .= " AND e.employment_unit = ?";
            $params[] = $unit_filter;
        }

        $sql .= " ORDER BY ar.attendance_date DESC, ar.check_in_time DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $logs = $stmt->fetchAll();

        // 3. Helper: Distance Calculation (Haversine)
        function getDistance($lat1, $lon1, $lat2, $lon2)
        {
            if (!$lat1 || !$lon1 || !$lat2 || !$lon2)
                return 0;
            $theta = $lon1 - $lon2;
            $dist = sin(deg2rad($lat1)) * sin(deg2rad($lat2)) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($theta));
            $dist = acos($dist);
            $dist = rad2deg($dist);
            $miles = $dist * 60 * 1.1515;
            $unit = "K"; // Kilometers
            return ($miles * 1.609344) * 1000; // Returns meters
        }

        // 4. Fetch Schedules for Location Comparison
        // We need to know the office location for EACH employee for the specific DAY of attendance
        // Strategy: Fetch all schedules -> Map by [empid][day]
        $schedules_raw = $pdo->query("SELECT * FROM attendance_schedules")->fetchAll();
        $schedules_map = [];
        foreach ($schedules_raw as $s) {
            $schedules_map[$s['employee_id']][$s['day']] = $s;
        }

        // Helper to convert date to Indonesian Day
        function getIndoDay($date)
        {
            $days = [
                'Sunday' => 'Minggu',
                'Monday' => 'Senin',
                'Tuesday' => 'Selasa',
                'Wednesday' => 'Rabu',
                'Thursday' => 'Kamis',
                'Friday' => 'Jumat',
                'Saturday' => 'Sabtu'
            ];
            return $days[date('l', strtotime($date))];
        }

        $units_avail = explode(',', get_setting('emp_units', 'KB-TK, SD, SMP, SMA, Pondok, Yayasan'));
        $far_distance_threshold = max(200, (int) get_setting('attendance_radius', '100'));
        ?>

        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <!-- Header & Filters -->
            <div
                class="px-8 py-6 border-b border-gray-100 flex flex-col md:flex-row justify-between items-center gap-4 bg-gray-50/30">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center text-lg">
                        <i class="fas fa-history"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Log Absensi</h2>
                        <p class="text-xs text-gray-400 font-medium whitespace-nowrap">Riwayat kehadiran pegawai</p>
                    </div>
                </div>

                <form action="" method="GET"
                    class="flex flex-wrap items-center gap-3 bg-white p-1 rounded-2xl border border-gray-100 shadow-sm">
                    <input type="hidden" name="tab" value="data">

                    <!-- Unit Filter -->
                    <select name="unit" onchange="this.form.submit()"
                        class="px-4 py-2 bg-gray-50 rounded-xl border-none text-sm font-bold text-gray-700 focus:ring-2 focus:ring-blue-500/20 outline-none">
                        <option value="">Semua Unit</option>
                        <?php foreach ($units_avail as $u):
                            $u = trim($u); ?>
                            <option value="<?= $u ?>" <?= $unit_filter == $u ? 'selected' : '' ?>><?= $u ?></option>
                        <?php endforeach; ?>
                    </select>

                    <div class="h-6 w-px bg-gray-200"></div>

                    <!-- Date Range -->
                    <div class="flex items-center gap-2">
                        <input type="date" name="start_date" value="<?= $start_date ?>" onchange="this.form.submit()"
                            class="px-4 py-2 bg-gray-50 rounded-xl border-none text-sm font-bold text-gray-700 focus:ring-2 focus:ring-blue-500/20 outline-none w-32">
                        <span class="text-gray-400 font-bold">-</span>
                        <input type="date" name="end_date" value="<?= $end_date ?>" onchange="this.form.submit()"
                            class="px-4 py-2 bg-gray-50 rounded-xl border-none text-sm font-bold text-gray-700 focus:ring-2 focus:ring-blue-500/20 outline-none w-32">
                    </div>
                </form>
            </div>

            <!-- Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-50/50 border-b border-gray-100">
                        <tr>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest">Pegawai
                            </th>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest">Tanggal
                            </th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Jam Masuk</th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Jam Keluar</th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Status</th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Lokasi Masuk</th>
                            <?php if ($can_absen_update || $can_absen_delete): ?>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($logs)): ?>
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center text-gray-400 italic">
                                    <div class="flex flex-col items-center">
                                        <i class="fas fa-search text-3xl mb-3 text-gray-200"></i>
                                        Belum ada data absensi pada periode ini.
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($logs as $log):
                                $indo_day = getIndoDay($log['attendance_date']);
                                // Get scheduled location for this employee on this day
                                $sched = $schedules_map[$log['employee_id']][$indo_day] ?? null;

                                $target_lat = null;
                                $target_lng = null;

                                // Prefer snapshot target location saved during check-in.
                                if (is_numeric($log['schedule_latitude'] ?? null) && is_numeric($log['schedule_longitude'] ?? null)) {
                                    $target_lat = (float) $log['schedule_latitude'];
                                    $target_lng = (float) $log['schedule_longitude'];
                                } elseif ($sched && is_numeric($sched['latitude'] ?? null) && is_numeric($sched['longitude'] ?? null)) {
                                    $target_lat = (float) $sched['latitude'];
                                    $target_lng = (float) $sched['longitude'];
                                }

                                // Calculate Distance
                                $distance = 0;
                                $is_far = false;
                                if (
                                    is_numeric($target_lat) &&
                                    is_numeric($target_lng) &&
                                    is_numeric($log['check_in_latitude'] ?? null) &&
                                    is_numeric($log['check_in_longitude'] ?? null)
                                ) {
                                    $distance = getDistance(
                                        $log['check_in_latitude'],
                                        $log['check_in_longitude'],
                                        $target_lat,
                                        $target_lng
                                    );

                                    $threshold = (int) ($log['schedule_radius_meters'] ?? 0);
                                    if ($threshold <= 0) {
                                        $threshold = $far_distance_threshold;
                                    }

                                    if ($distance > $threshold)
                                        $is_far = true;
                                }

                                // Status Badge
                                $status_color = 'bg-gray-100 text-gray-500';
                                if ($log['status'] == 'Hadir')
                                    $status_color = 'bg-emerald-100 text-emerald-600';
                                elseif ($log['status'] == 'Terlambat')
                                    $status_color = 'bg-amber-100 text-amber-600';
                                elseif ($log['status'] == 'Izin' || $log['status'] == 'Sakit')
                                    $status_color = 'bg-blue-100 text-blue-600';
                                elseif ($log['status'] == 'Alpha')
                                    $status_color = 'bg-rose-100 text-rose-600';
                                ?>
                                <tr class="hover:bg-gray-50/50 transition-colors">
                                    <td class="px-6 py-4">
                                        <div>
                                            <div class="font-bold text-gray-800 text-sm"><?= htmlspecialchars($log['full_name']) ?>
                                            </div>
                                            <div class="text-[10px] items-center gap-1 text-gray-400 flex">
                                                <i class="fas fa-building text-[9px]"></i>
                                                <?= htmlspecialchars($log['employment_unit']) ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex flex-col">
                                            <span class="text-xs font-bold text-gray-700"><?= $indo_day ?></span>

                                            <span class="text-[10px] text-gray-400"><?= date('d M Y', strtotime($log['attendance_date'])) ?></span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <?php if ($log['check_in_time']): ?>
                                            <span class="font-mono text-sm font-bold text-gray-700"><?= date('H:i', strtotime($log['check_in_time'])) ?></span>
                                        <?php else: ?>
                                            <span class="text-gray-300">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <?php if ($log['check_out_time']): ?>
                                            <span class="font-mono text-sm font-bold text-gray-700"><?= date('H:i', strtotime($log['check_out_time'])) ?></span>
                                        <?php else: ?>
                                            <span class="text-gray-300">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-flex px-3 py-1 rounded-lg text-[10px] font-black uppercase tracking-wide <?= $status_color ?>">
                                            <?= $log['status'] ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <?php if ($log['check_in_latitude'] && $log['check_in_longitude']): ?>
                                            <a href="https://www.google.com/maps?q=<?= $log['check_in_latitude'] ?>,<?= $log['check_in_longitude'] ?>"
                                                target="_blank"
                                                class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border transition-all text-[11px] font-bold
                                               <?= $is_far ? 'bg-rose-50 border-rose-100 text-rose-600 hover:bg-rose-100' : 'bg-emerald-50 border-emerald-100 text-emerald-600 hover:bg-emerald-100' ?>">
                                                <i class="fas fa-map-marker-alt <?= $is_far ? 'animate-bounce' : '' ?>"></i>
                                                <span><?= number_format($distance, 0) ?>m<?= $is_far ? ' (Jauh)' : '' ?></span>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-xs text-gray-300 italic">No Loc</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($can_absen_update || $can_absen_delete): ?>
                                    <td class="px-6 py-4 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            <?php if ($can_absen_update): ?>
                                                <button onclick="editAbsen(<?= $log['id'] ?>, '<?= $log['check_in_time'] ?>', '<?= $log['check_out_time'] ?>', '<?= $log['status'] ?>')"
                                                    class="p-2 text-blue-600 bg-blue-50 rounded-xl hover:bg-blue-100 transition-colors" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                            <?php endif; ?>
                                            <?php if ($can_absen_delete): ?>
                                                <form action="" method="POST" class="inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus data absen ini?');">
                                                    <input type="hidden" name="action" value="delete_absen">
                                                    <input type="hidden" name="id" value="<?= $log['id'] ?>">
                                                    <button type="submit" class="p-2 text-rose-600 bg-rose-50 rounded-xl hover:bg-rose-100 transition-colors" title="Hapus">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($tab == 'rekap'): ?>
        <?php
        // Get Default Date Range from Settings (same as Journal)
        $default_start = get_setting('journal_start_date', date('Y-m-01'));
        $default_end = get_setting('journal_end_date', date('Y-m-t'));

        // Get filter parameters 
        $start_date = isset($_GET['start_date']) ? $_GET['start_date'] : $default_start;
        $end_date = isset($_GET['end_date']) ? $_GET['end_date'] : $default_end;
        $unit_filter = isset($_GET['unit']) ? $_GET['unit'] : '';

        // Fetch all units for dropdown
        $units_stmt = $pdo->query("SELECT DISTINCT employment_unit FROM employees WHERE employment_unit IS NOT NULL AND employment_unit != '' ORDER BY employment_unit");
        $all_units = $units_stmt->fetchAll(PDO::FETCH_COLUMN);

        // Build query with optional unit filter
        $params = ['start_date' => $start_date, 'end_date' => $end_date];
        $recap_sql = "            SELECT 
                e.id,
                e.full_name,
                e.employment_unit,
                COUNT(CASE WHEN ar.status IN ('Hadir', 'Terlambat') THEN 1 END) as total_masuk,
                COUNT(CASE WHEN ar.status = 'Terlambat' THEN 1 END) as total_terlambat,
                COUNT(CASE WHEN ar.status = 'Hadir' THEN 1 END) as total_tepat_waktu,
                COUNT(CASE WHEN ar.status = 'Izin' THEN 1 END) as total_izin,
                COUNT(CASE WHEN ar.status = 'Alpha' THEN 1 END) as total_alpha,
                COUNT(CASE WHEN ar.status = 'Sakit' THEN 1 END) as total_sakit
            FROM employees e
            LEFT JOIN attendance_records ar ON e.id = ar.employee_id 
                AND ar.attendance_date BETWEEN :start_date AND :end_date
            WHERE e.status = 'Aktif'
        ";

        if (!empty($unit_filter)) {
            $recap_sql .= " AND e.employment_unit = :unit";
            $params['unit'] = $unit_filter;
        }

        $recap_sql .= " GROUP BY e.id, e.full_name, e.employment_unit ORDER BY e.full_name ASC";

        $recap_stmt = $pdo->prepare($recap_sql);
        $recap_stmt->execute($params);
        $recap_data = $recap_stmt->fetchAll();

        // Fetch leave requests to calculate cuti days
        $leave_params = [
            'start_date' => $start_date,
            'end_date'   => $end_date
        ];
        $leave_sql = "
            SELECT 
                lr.employee_id,
                lr.selected_dates
            FROM leave_requests lr
            JOIN employees e ON lr.employee_id = e.id
            WHERE lr.status = 'Disetujui'
              AND lr.start_date <= :end_date 
              AND lr.end_date >= :start_date
        ";
        if (!empty($unit_filter)) {
            $leave_sql .= " AND e.employment_unit = :unit";
            $leave_params['unit'] = $unit_filter;
        }
        $leave_stmt = $pdo->prepare($leave_sql);
        $leave_stmt->execute($leave_params);
        $leave_requests = $leave_stmt->fetchAll(PDO::FETCH_ASSOC);

        $employee_cuti = [];
        $start_ts = strtotime($start_date);
        $end_ts = strtotime($end_date);
        foreach ($leave_requests as $lr) {
            $emp_id = $lr['employee_id'];
            if (!isset($employee_cuti[$emp_id])) $employee_cuti[$emp_id] = 0;
            
            $dates = explode(',', $lr['selected_dates']);
            foreach ($dates as $d) {
                $d = trim($d);
                if (empty($d)) continue;
                $d_ts = strtotime($d);
                if ($d_ts >= $start_ts && $d_ts <= $end_ts) {
                    $employee_cuti[$emp_id]++;
                }
            }
        }

        // Calculate totals
        $grand_total = [
            'masuk' => 0,
            'terlambat' => 0,
            'tepat_waktu' => 0,
            'izin' => 0,
            'alpha' => 0,
            'sakit' => 0,
            'cuti' => 0
        ];
        foreach ($recap_data as &$row) {
            $row['total_cuti'] = $employee_cuti[$row['id']] ?? 0;

            $grand_total['masuk'] += $row['total_masuk'];
            $grand_total['terlambat'] += $row['total_terlambat'];
            $grand_total['tepat_waktu'] += $row['total_tepat_waktu'];
            $grand_total['izin'] += $row['total_izin'];
            $grand_total['alpha'] += $row['total_alpha'];
            $grand_total['sakit'] += $row['total_sakit'];
            $grand_total['cuti'] += $row['total_cuti'];
        }
        unset($row);
        ?>

        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <!-- Header with Filters -->
            <div
                class="px-8 py-6 border-b border-gray-100 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 bg-gray-50/30">
                <div class="flex flex-col gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center text-lg shrink-0">
                            <i class="fas fa-clipboard-list"></i>
                        </div>
                        <div>
                            <h2 class="text-lg font-bold text-gray-800">Rekap Absensi</h2>
                            <p class="text-xs text-gray-400 font-medium">
                                <?= format_date_indo($start_date) ?> s/d <?= format_date_indo($end_date) ?>
                                <?= !empty($unit_filter) ? " • Unit: $unit_filter" : '' ?>
                            </p>
                        </div>
                    </div>
                    <!-- Search Input -->
                    <div class="relative w-full md:w-72">
                        <input type="text" id="rekapSearch" placeholder="Cari Pegawai..."
                            class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-gray-200 bg-white text-sm font-bold text-gray-700 focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 transition-all shadow-sm">
                        <i class="fas fa-search absolute left-4 top-3.5 text-gray-400"></i>
                    </div>
                </div>

                <!-- Filters -->
                <div class="flex flex-wrap items-center gap-3">
                    <form method="GET"
                        class="flex flex-wrap items-center gap-3 bg-white p-1 rounded-2xl border border-gray-100 shadow-sm">
                        <input type="hidden" name="tab" value="rekap">
                        <span class="pl-2 text-xs font-bold text-gray-400 uppercase hidden md:inline">Periode:</span>
                        <div class="flex items-center gap-2">
                            <input type="date" name="start_date" value="<?= $start_date ?>" onchange="this.form.submit()"
                                class="px-4 py-2 bg-gray-50 rounded-xl border-none text-sm font-bold text-gray-700 focus:ring-2 focus:ring-blue-500/20 outline-none w-32">
                            <span class="text-gray-400 font-bold">-</span>
                            <input type="date" name="end_date" value="<?= $end_date ?>" onchange="this.form.submit()"
                                class="px-4 py-2 bg-gray-50 rounded-xl border-none text-sm font-bold text-gray-700 focus:ring-2 focus:ring-blue-500/20 outline-none w-32">
                        </div>
                        <div class="h-6 w-px bg-gray-200"></div>
                        <select name="unit" onchange="this.form.submit()"
                            class="px-4 py-2 bg-gray-50 rounded-xl border-none text-sm font-bold text-gray-700 focus:ring-2 focus:ring-blue-500/20 outline-none">
                            <option value="">Semua Unit</option>
                            <?php foreach ($all_units as $unit): ?>
                                <option value="<?= htmlspecialchars($unit) ?>" <?= $unit_filter == $unit ? 'selected' : '' ?>>
                                   <?= htmlspecialchars($unit) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>

                    <!-- Print Button -->
                    <a href="print_rekap_absen.php?start_date=<?= $start_date ?>&end_date=<?= $end_date ?>&unit=<?= urlencode($unit_filter) ?>"
                        target="_blank"
                        class="bg-rose-500 hover:bg-rose-600 text-white font-bold py-2 px-4 rounded-xl shadow-lg shadow-rose-500/20 active:scale-95 transition-all flex items-center gap-2 text-sm">
                        <i class="fas fa-print"></i> Cetak
                    </a>
                </div>
            </div>

            <!-- Summary Cards -->
            <div class="grid grid-cols-2 md:grid-cols-7 gap-4 p-6 bg-gray-50/50 border-b border-gray-100">
                <div class="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                    <p class="text-xs text-gray-400 font-bold uppercase">Total Masuk</p>
                    <p class="text-2xl font-black text-emerald-600"><?= number_format($grand_total['masuk']) ?></p>
                </div>
                <div class="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                    <p class="text-xs text-gray-400 font-bold uppercase">Terlambat</p>
                    <p class="text-2xl font-black text-amber-600"><?= number_format($grand_total['terlambat']) ?></p>
                </div>
                <div class="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                    <p class="text-xs text-gray-400 font-bold uppercase">Tepat Waktu</p>
                    <p class="text-2xl font-black text-blue-600"><?= number_format($grand_total['tepat_waktu']) ?></p>
                </div>
                <div class="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                    <p class="text-xs text-gray-400 font-bold uppercase">Izin</p>
                    <p class="text-2xl font-black text-indigo-600"><?= number_format($grand_total['izin']) ?></p>
                </div>
                <div class="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                    <p class="text-xs text-gray-400 font-bold uppercase">Sakit</p>
                    <p class="text-2xl font-black text-purple-600"><?= number_format($grand_total['sakit']) ?></p>
                </div>
                <div class="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                    <p class="text-xs text-gray-400 font-bold uppercase">Cuti</p>
                    <p class="text-2xl font-black text-orange-600"><?= number_format($grand_total['cuti']) ?></p>
                </div>
                <div class="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                    <p class="text-xs text-gray-400 font-bold uppercase">Alpha</p>
                    <p class="text-2xl font-black text-rose-600"><?= number_format($grand_total['alpha']) ?></p>
                </div>
            </div>

            <!-- Data Table -->
            <div class="overflow-auto max-h-[calc(100vh-400px)]">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-50 border-b border-gray-100 sticky top-0 z-10">
                        <tr>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest">No</th>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest">Nama
                                Pegawai</th>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest">Unit</th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Masuk</th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Terlambat</th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Tepat Waktu</th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Izin</th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Sakit</th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Cuti</th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Alpha</th>
                            <th
                                class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                                Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="rekapTableBody" class="divide-y divide-gray-50">
                        <?php if (empty($recap_data)): ?>
                            <tr class="empty-state">
                                <td colspan="11" class="px-6 py-12 text-center">
                                    <div class="flex flex-col items-center gap-3">
                                        <div
                                            class="w-16 h-16 rounded-2xl bg-gray-100 flex items-center justify-center text-2xl text-gray-300">
                                            <i class="fas fa-clipboard-list"></i>
                                        </div>
                                        <p class="text-gray-400 font-medium">Tidak ada data rekap untuk periode ini</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $no = 1;
                            foreach ($recap_data as $row): ?>
                                <tr class="hover:bg-blue-50/30 transition-colors" data-employee-name="<?= htmlspecialchars(mb_strtolower($row['full_name']), ENT_QUOTES, 'UTF-8') ?>">
                                    <td class="px-6 py-4 text-sm font-bold text-gray-400"><?= $no++ ?></td>
                                    <td class="px-6 py-4">
                                        <button type="button" 
                                            data-employee-id="<?= $row['id'] ?>" 
                                            data-employee-name="<?= htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8') ?>" 
                                            data-start-date="<?= $start_date ?>" 
                                            data-end-date="<?= $end_date ?>" 
                                            onclick="openDetailRekap(this)" 
                                            class="text-sm font-bold text-blue-600 hover:text-blue-800 hover:underline transition-colors text-left flex items-center gap-2 group">
                                            <?= htmlspecialchars($row['full_name']) ?>
                                            <i class="fas fa-external-link-alt text-[10px] opacity-0 group-hover:opacity-100 transition-opacity"></i>
                                        </button>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="px-3 py-1 rounded-lg bg-gray-100 text-gray-600 text-xs font-bold">
                                            <?= htmlspecialchars($row['employment_unit'] ?? '-') ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span
                                            class="inline-flex items-center justify-center w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 font-black text-sm">
                                            <?= $row['total_masuk'] ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span
                                            class="inline-flex items-center justify-center w-10 h-10 rounded-xl <?= $row['total_terlambat'] > 0 ? 'bg-amber-50 text-amber-600' : 'bg-gray-50 text-gray-400' ?> font-black text-sm">
                                            <?= $row['total_terlambat'] ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span
                                            class="inline-flex items-center justify-center w-10 h-10 rounded-xl bg-blue-50 text-blue-600 font-black text-sm">
                                            <?= $row['total_tepat_waktu'] ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span
                                            class="inline-flex items-center justify-center w-10 h-10 rounded-xl <?= $row['total_izin'] > 0 ? 'bg-indigo-50 text-indigo-600' : 'bg-gray-50 text-gray-400' ?> font-black text-sm">
                                            <?= $row['total_izin'] ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span
                                            class="inline-flex items-center justify-center w-10 h-10 rounded-xl <?= $row['total_sakit'] > 0 ? 'bg-purple-50 text-purple-600' : 'bg-gray-50 text-gray-400' ?> font-black text-sm">
                                            <?= $row['total_sakit'] ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span
                                            class="inline-flex items-center justify-center w-10 h-10 rounded-xl <?= $row['total_cuti'] > 0 ? 'bg-orange-50 text-orange-600' : 'bg-gray-50 text-gray-400' ?> font-black text-sm">
                                            <?= $row['total_cuti'] ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span
                                            class="inline-flex items-center justify-center w-10 h-10 rounded-xl <?= $row['total_alpha'] > 0 ? 'bg-rose-50 text-rose-600' : 'bg-gray-50 text-gray-400' ?> font-black text-sm">
                                            <?= $row['total_alpha'] ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <button type="button" 
                                            data-employee-id="<?= $row['id'] ?>" 
                                            data-employee-name="<?= htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8') ?>" 
                                            data-start-date="<?= $start_date ?>" 
                                            data-end-date="<?= $end_date ?>" 
                                            onclick="openDetailRekap(this)" 
                                            class="px-3 py-1.5 rounded-xl bg-blue-50 text-blue-600 hover:bg-blue-100 font-bold text-xs transition-colors flex items-center gap-1 mx-auto">
                                            <i class="fas fa-list"></i> Detail
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php
// Load existing snapshot info for display
$snapshot_data = json_decode(get_setting('attendance_schedule_snapshot', ''), true);
$snapshot_exists = !empty($snapshot_data) && !empty($snapshot_data['schedules']);
$snapshot_saved_at = $snapshot_exists ? $snapshot_data['saved_at'] : null;
$snapshot_count = $snapshot_exists ? count($snapshot_data['schedules']) : 0;

$attendance_unit_rows = $pdo->query("
    SELECT
        e.employment_unit,
        MIN(CASE WHEN s.latitude IS NOT NULL THEN s.latitude END) AS latitude,
        MIN(CASE WHEN s.longitude IS NOT NULL THEN s.longitude END) AS longitude
    FROM employees e
    LEFT JOIN attendance_schedules s ON s.employee_id = e.id
    WHERE e.employment_unit IS NOT NULL
      AND TRIM(e.employment_unit) <> ''
    GROUP BY e.employment_unit
    ORDER BY e.employment_unit ASC
")->fetchAll(PDO::FETCH_ASSOC);

$saved_unit_coordinate_map = $get_attendance_unit_coordinate_map();
$attendance_unit_coordinate_defaults = [];
foreach ($attendance_unit_rows as $unit_row) {
    $unit_name = trim((string) ($unit_row['employment_unit'] ?? ''));
    if ($unit_name === '') {
        continue;
    }

    $saved_coords = $saved_unit_coordinate_map[$unit_name] ?? [];
    $attendance_unit_coordinate_defaults[$unit_name] = [
        'latitude' => trim((string) ($saved_coords['latitude'] ?? $unit_row['latitude'] ?? '')),
        'longitude' => trim((string) ($saved_coords['longitude'] ?? $unit_row['longitude'] ?? ''))
    ];
}
?>

<!-- Modal Simpan Snapshot -->
<div id="modalSimpanSnapshot" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalSimpanSnapshot')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-3xl p-8 shadow-2xl animate-scale-up">
            <div
                class="w-20 h-20 rounded-full bg-teal-50 text-teal-500 flex items-center justify-center text-4xl mx-auto mb-6">
                <i class="fas fa-save"></i>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-2 text-center">Simpan Snapshot Jadwal?</h3>
            <p class="text-gray-500 text-sm mb-6 text-center">
                Menyimpan semua jadwal pegawai saat ini sebagai <strong>snapshot</strong>.
                Snapshot ini bisa digunakan untuk mengembalikan jadwal nanti.
            </p>
            <?php if ($snapshot_exists): ?>
                <div class="bg-amber-50 border border-amber-100 rounded-xl p-4 mb-6 text-left">
                    <p class="text-xs text-amber-600 font-medium">
                        <i class="fas fa-exclamation-triangle mr-1"></i>
                        Snapshot sebelumnya (<?= $snapshot_saved_at ?>) akan ditimpa!
                    </p>
                </div>
            <?php endif; ?>
            <form action="" method="POST">
                <input type="hidden" name="action" value="save_schedule_snapshot">
                <div class="rounded-2xl border border-teal-100 bg-teal-50/60 p-5 mb-6">
                    <div class="flex items-start gap-3 mb-4">
                        <div class="w-10 h-10 rounded-xl bg-white text-teal-500 flex items-center justify-center shadow-sm shrink-0">
                            <i class="fas fa-location-dot"></i>
                        </div>
                        <div>
                            <h4 class="text-sm font-bold text-gray-800">Koordinat Per Unit Pendidikan</h4>
                            <p class="text-xs text-gray-500 mt-1">
                                Saat disimpan, koordinat di bawah akan diterapkan ke jadwal absen sesuai unit pendidikan masing-masing.
                            </p>
                        </div>
                    </div>

                    <?php if (empty($attendance_unit_coordinate_defaults)): ?>
                        <div class="rounded-xl bg-white border border-dashed border-teal-200 px-4 py-6 text-center text-sm text-gray-400 italic">
                            Belum ada unit pendidikan yang bisa dikonfigurasi.
                        </div>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($attendance_unit_coordinate_defaults as $unit_name => $coords): ?>
                                <div class="grid grid-cols-1 md:grid-cols-[180px_1fr_1fr] gap-3 items-center bg-white border border-teal-100 rounded-xl p-4">
                                    <div class="text-sm font-bold text-gray-700">
                                        <?= htmlspecialchars($unit_name) ?>
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-black text-gray-400 uppercase mb-2">Latitude</label>
                                        <input type="text"
                                            name="unit_latitude[<?= htmlspecialchars($unit_name) ?>]"
                                            value="<?= htmlspecialchars((string) ($coords['latitude'] ?? '')) ?>"
                                            placeholder="-0.9159992"
                                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-gray-50 font-bold text-gray-700">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-black text-gray-400 uppercase mb-2">Longitude</label>
                                        <input type="text"
                                            name="unit_longitude[<?= htmlspecialchars($unit_name) ?>]"
                                            value="<?= htmlspecialchars((string) ($coords['longitude'] ?? '')) ?>"
                                            placeholder="119.8577063"
                                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-gray-50 font-bold text-gray-700">
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="flex gap-3 justify-center border-t border-gray-100 pt-6">
                    <button type="button" onclick="closeModal('modalSimpanSnapshot')"
                        class="px-6 py-3 rounded-xl font-bold text-gray-400 hover:bg-gray-50 transition-all">Batal</button>
                    <button type="submit" <?= !$can_absen_update ? 'disabled class="px-6 py-3 rounded-xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed"' : 'class="px-6 py-3 rounded-xl bg-teal-500 text-white font-bold shadow-lg shadow-teal-500/20 active:scale-95 transition-all"' ?>>
                        <i class="fas fa-save mr-2"></i>Ya, Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Restore Snapshot -->
<div id="modalRestoreSnapshot" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalRestoreSnapshot')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-md p-8 shadow-2xl animate-scale-up text-center">
            <div
                class="w-20 h-20 rounded-full bg-indigo-50 text-indigo-500 flex items-center justify-center text-4xl mx-auto mb-6">
                <i class="fas fa-undo"></i>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-2">Restore Snapshot Jadwal?</h3>
            <?php if ($snapshot_exists): ?>
                <p class="text-gray-500 text-sm mb-4">
                    Mengembalikan jadwal ke snapshot yang tersimpan.
                </p>
                <div class="bg-gray-50 rounded-xl p-4 mb-6 text-left">
                    <p class="text-xs text-gray-600"><strong>Disimpan:</strong> <?= $snapshot_saved_at ?></p>
                    <p class="text-xs text-gray-600"><strong>Jumlah data:</strong> <?= number_format($snapshot_count) ?>
                        jadwal</p>
                </div>
                <div class="bg-rose-50 border border-rose-100 rounded-xl p-4 mb-6 text-left">
                    <p class="text-xs text-rose-600 font-medium">
                        <i class="fas fa-exclamation-triangle mr-1"></i>
                        Jadwal saat ini akan dihapus dan diganti dengan snapshot!
                    </p>
                </div>
                <form action="" method="POST">
                    <input type="hidden" name="action" value="restore_schedule_snapshot">
                    <div class="flex gap-3 justify-center border-t border-gray-100 pt-6">
                        <button type="button" onclick="closeModal('modalRestoreSnapshot')"
                            class="px-6 py-3 rounded-xl font-bold text-gray-400 hover:bg-gray-50 transition-all">Batal</button>
                        <button type="submit" <?= !$can_absen_update ? 'disabled class="px-6 py-3 rounded-xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed"' : 'class="px-6 py-3 rounded-xl bg-indigo-500 text-white font-bold shadow-lg shadow-indigo-500/20 active:scale-95 transition-all"' ?>>
                            <i class="fas fa-undo mr-2"></i>Ya, Restore
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <p class="text-gray-500 text-sm mb-6">
                    Tidak ada snapshot yang tersimpan. Simpan snapshot terlebih dahulu.
                </p>
                <div class="flex gap-3 justify-center border-t border-gray-100 pt-6">
                    <button type="button" onclick="closeModal('modalRestoreSnapshot')"
                        class="px-6 py-3 rounded-xl font-bold text-gray-400 hover:bg-gray-50 transition-all">Tutup</button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Set Default Confirmation -->
<div id="modalSetDefault" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalSetDefault')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-md p-8 shadow-2xl animate-scale-up text-center">
            <div
                class="w-20 h-20 rounded-full bg-purple-50 text-purple-500 flex items-center justify-center text-4xl mx-auto mb-6">
                <i class="fas fa-magic"></i>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-2">Set Jadwal Default?</h3>
            <p class="text-gray-500 text-sm mb-6">
                Akan mereset dan menambahkan jadwal default untuk <strong>SEMUA Pegawai</strong>:<br>
            <div class="mt-4 space-y-2 text-left bg-gray-50 p-4 rounded-xl text-xs text-gray-600">
                <p><strong>Lokasi:</strong> Bina Insan Palu</p>
                <p><strong>Koordinat:</strong> -0.9159992, 119.8577063</p>
                <p class="pt-2 border-t border-gray-200 mt-2"><strong>Jadwal:</strong></p>
                <p class="pl-2">Senin - Jumat: 07:00</p>
                <p class="pl-2">Sabtu: 07:30</p>
            </div>
            </p>
            <form action="" method="POST">
                <input type="hidden" name="action" value="set_default_schedule">
                <div class="flex gap-3 justify-center border-t border-gray-100 pt-6">
                    <button type="button" onclick="closeModal('modalSetDefault')"
                        class="px-6 py-3 rounded-xl font-bold text-gray-400 hover:bg-gray-50 transition-all">Batal</button>
                    <button type="submit" <?= !$can_absen_update ? 'disabled class="px-6 py-3 rounded-xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed"' : 'class="px-6 py-3 rounded-xl bg-purple-500 text-white font-bold shadow-lg shadow-purple-500/20 active:scale-95 transition-all"' ?>>Ya,
                        Proses</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Delete -->
<div id="modalDelete" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalDelete')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-sm p-8 shadow-2xl animate-scale-up text-center">
            <div
                class="w-20 h-20 rounded-full bg-rose-50 text-rose-500 flex items-center justify-center text-4xl mx-auto mb-6">
                <i class="fas fa-trash-alt"></i>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-2">Hapus Jadwal?</h3>
            <p class="text-gray-500 text-sm mb-8">Data yang dihapus tidak dapat dikembalikan.</p>
            <div class="flex gap-3 justify-center">
                <button onclick="closeModal('modalDelete')"
                    class="px-6 py-3 rounded-xl font-bold text-gray-400 hover:bg-gray-50 transition-all">Batal</button>
                <?php if ($can_absen_delete): ?>
                    <a id="btnConfirmDelete" href="#"
                        class="px-6 py-3 rounded-xl bg-rose-500 text-white font-bold shadow-lg shadow-rose-500/20 active:scale-95 transition-all">Ya,
                        Hapus</a>
                <?php else: ?>
                    <button type="button" class="px-6 py-3 rounded-xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed">Tidak
                        Diizinkan</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal Edit -->
<div id="modalEditJadwal" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalEditJadwal')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-lg p-8 shadow-2xl animate-scale-up">
            <h3 class="text-xl font-bold text-gray-800 flex items-center gap-2 mb-6">
                <i class="fas fa-edit text-blue-500"></i> Edit Lokasi Absen
            </h3>
            <form action="" method="POST" data-ajax="true">
                <input type="hidden" name="action" value="edit_schedule">
                <input type="hidden" name="schedule_id" id="edit_schedule_id">
                <input type="hidden" name="employee_id" id="edit_employee_id_hidden">

                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Nama Pegawai</label>
                        <input type="text" id="edit_teacher_name_display" disabled
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-gray-50 text-gray-500 font-bold">
                    </div>
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Hari</label>
                        <select name="day" id="edit_day" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-white font-bold text-gray-700 outline-none">
                            <option value="Senin">Senin</option>
                            <option value="Selasa">Selasa</option>
                            <option value="Rabu">Rabu</option>
                            <option value="Kamis">Kamis</option>
                            <option value="Jumat">Jumat</option>
                            <option value="Sabtu">Sabtu</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Jam Masuk</label>
                        <input type="time" name="start_time" id="edit_start_time" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                    </div>
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Nama Kantor</label>
                        <input type="text" name="office_name" id="edit_office_name" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-black text-gray-400 uppercase mb-2">Latitude</label>
                            <input type="text" name="latitude" id="edit_latitude" required
                                class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                        </div>
                        <div>
                            <label class="block text-xs font-black text-gray-400 uppercase mb-2">Longitude</label>
                            <input type="text" name="longitude" id="edit_longitude" required
                                class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-8 border-t border-gray-100 pt-6">
                    <button type="button" onclick="closeModal('modalEditJadwal')"
                        class="px-6 py-3 rounded-xl font-bold text-gray-400 hover:bg-gray-50 transition-all">Batal</button>
                    <button type="submit" <?= !$can_absen_update ? 'disabled class="px-8 py-3 rounded-xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed"' : 'class="px-8 py-3 rounded-xl bg-blue-500 text-white font-bold shadow-lg shadow-blue-500/20 active:scale-95 transition-all"' ?>>Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Tambah -->
<div id="modalTambahJadwal" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalTambahJadwal')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-lg p-8 shadow-2xl animate-scale-up">
            <h3 class="text-xl font-bold text-gray-800 flex items-center gap-2 mb-6">
                <i class="fas fa-plus-circle text-blue-500"></i> Tambah Lokasi Absen
            </h3>
            <form action="" method="POST">
                <input type="hidden" name="action" value="add_schedule">

                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Pegawai</label>
                        <select name="employee_id" id="select-pegawai" required class="w-full">
                            <option value="">-- Cari Nama Pegawai --</option>
                            <?php
                            $employees = $pdo->query("SELECT id, full_name FROM employees ORDER BY full_name ASC")->fetchAll();
                            foreach ($employees as $emp): ?>
                                <option value="<?= $emp['id'] ?>">
                                    <?= htmlspecialchars($emp['full_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Hari</label>
                        <select name="day" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-white font-bold text-gray-700 outline-none">
                            <option value="Senin">Senin</option>
                            <option value="Selasa">Selasa</option>
                            <option value="Rabu">Rabu</option>
                            <option value="Kamis">Kamis</option>
                            <option value="Jumat">Jumat</option>
                            <option value="Sabtu">Sabtu</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Jam Masuk</label>
                        <input type="time" name="start_time" placeholder="07:00" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                    </div>
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Nama Kantor</label>
                        <input type="text" name="office_name" placeholder="Contoh: Kantor Pusat" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-black text-gray-400 uppercase mb-2">Latitude</label>
                            <input type="text" name="latitude" placeholder="-0.123" required
                                class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                        </div>
                        <div>
                            <label class="block text-xs font-black text-gray-400 uppercase mb-2">Longitude</label>
                            <input type="text" name="longitude" placeholder="119.123" required
                                class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-8 border-t border-gray-100 pt-6">
                    <button type="button" onclick="closeModal('modalTambahJadwal')"
                        class="px-6 py-3 rounded-xl font-bold text-gray-400 hover:bg-gray-50 transition-all">Batal</button>
                    <button type="submit" <?= !$can_absen_create ? 'disabled class="px-8 py-3 rounded-xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed"' : 'class="px-8 py-3 rounded-xl bg-blue-500 text-white font-bold shadow-lg shadow-blue-500/20 active:scale-95 transition-all"' ?>>Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Mass Update -->
<div id="modalMassUpdate" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalMassUpdate')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-lg p-8 shadow-2xl animate-scale-up">
            <h3 class="text-xl font-bold text-gray-800 flex items-center gap-2 mb-6">
                <i class="fas fa-layer-group text-orange-500"></i> Update Jadwal Massal
            </h3>
            <div class="bg-orange-50 border border-orange-100 rounded-xl p-4 mb-6">
                <p class="text-xs text-orange-600 font-medium leading-relaxed">
                    <i class="fas fa-info-circle mr-1"></i>
                    Fitur ini akan mengubah jadwal (Jam Masuk & Lokasi) untuk <strong>semua pegawai</strong> dalam Unit
                    yang dipilih pada Hari tertentu.
                </p>
            </div>
            <form action="" method="POST">
                <input type="hidden" name="action" value="mass_update_schedule">

                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Pilih Unit
                            (Opsional)</label>
                        <select name="unit"
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-white font-bold text-gray-700 outline-none">
                            <option value="">-- Semua Unit / Keseluruhan --</option>
                            <?php
                            $units = $pdo->query("SELECT DISTINCT employment_unit FROM employees WHERE employment_unit IS NOT NULL AND employment_unit != '' ORDER BY employment_unit ASC")->fetchAll(PDO::FETCH_COLUMN);
                            foreach ($units as $u): ?>
                                <option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-[10px] text-gray-400 mt-1">*Jika kosong, akan update SEMUA pegawai.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Hari</label>
                        <select name="day" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-white font-bold text-gray-700 outline-none">
                            <option value="Senin">Senin</option>
                            <option value="Selasa">Selasa</option>
                            <option value="Rabu">Rabu</option>
                            <option value="Kamis">Kamis</option>
                            <option value="Jumat">Jumat</option>
                            <option value="Sabtu">Sabtu</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Jam Masuk</label>
                        <input type="time" name="start_time" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                    </div>
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Nama Kantor</label>
                        <input type="text" name="office_name" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-black text-gray-400 uppercase mb-2">Latitude</label>
                            <input type="text" name="latitude" required
                                class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                        </div>
                        <div>
                            <label class="block text-xs font-black text-gray-400 uppercase mb-2">Longitude</label>
                            <input type="text" name="longitude" required
                                class="w-full px-4 py-3 rounded-xl border border-gray-100 font-bold text-gray-700">
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-8 border-t border-gray-100 pt-6">
                    <button type="button" onclick="closeModal('modalMassUpdate')"
                        class="px-6 py-3 rounded-xl font-bold text-gray-400 hover:bg-gray-50 transition-all">Batal</button>
                    <button type="submit" <?= !$can_absen_update ? 'disabled class="px-8 py-3 rounded-xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed"' : 'class="px-8 py-3 rounded-xl bg-orange-500 text-white font-bold shadow-lg shadow-orange-500/20 active:scale-95 transition-all"' ?>>Proses
                        Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Import -->
<div id="modalImport" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalImport')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-lg p-10 shadow-2xl animate-scale-up text-center">
            <div
                class="w-24 h-24 rounded-[2rem] bg-emerald-50 text-emerald-500 flex items-center justify-center text-4xl mx-auto mb-6 shadow-sm">
                <i class="fas fa-file-csv"></i>
            </div>
            <h3 class="text-2xl font-black text-gray-800 mb-3 tracking-tight">Import Jadwal Absen</h3>
            <p class="text-gray-400 font-medium text-sm leading-relaxed mb-8 px-4">Pastikan file CSV mengikuti format:
                ID Pegawai, Hari, Nama Kantor, Latitude, Longitude.</p>

            <form action="" method="POST" enctype="multipart/form-data">
                <div class="mb-4">
                    <label
                        class="flex flex-col items-center justify-center w-full h-32 border-2 border-dashed border-gray-200 rounded-3xl cursor-pointer hover:bg-emerald-50/30 hover:border-emerald-300 transition-all group relative overflow-hidden">
                        <div class="flex flex-col items-center justify-center pt-5 pb-6 relative z-10">
                            <i
                                class="fas fa-cloud-upload-alt text-2xl text-gray-300 group-hover:text-emerald-500 mb-3 transition-colors transform group-hover:scale-110 duration-300"></i>
                            <p class="text-sm text-gray-400 font-bold group-hover:text-emerald-600 transition-colors">
                                Pilih File CSV</p>
                        </div>
                        <input type="file" name="file_csv" accept=".csv" required class="hidden"
                            onchange="document.getElementById('fileName').textContent = this.files[0].name">
                    </label>
                    <p id="fileName" class="text-xs text-emerald-600 font-bold mt-3 min-h-[1.25rem]"></p>
                </div>
                <!-- Template Link -->
                <a href="<?= APP_URL ?>/download_template_absen.php"
                    class="inline-flex items-center text-blue-500 font-bold text-xs hover:text-blue-600 mb-10 transition-colors bg-blue-50/50 px-4 py-2 rounded-full border border-blue-100/50 hover:bg-blue-50"><i
                        class="fas fa-download mr-2"></i> Download Template</a>

                <div class="flex justify-center gap-4 border-t border-gray-100 pt-8">
                    <button type="button" onclick="closeModal('modalImport')"
                        class="px-8 py-4 rounded-2xl font-bold text-gray-400 hover:text-gray-600 hover:bg-gray-50 transition-all text-xs uppercase tracking-wider">Batal</button>
                    <button type="submit" name="import_schedule" <?= !$can_absen_create ? 'disabled class="px-10 py-4 rounded-2xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed text-xs uppercase tracking-wider"' : 'class="px-10 py-4 rounded-2xl bg-emerald-500 text-white font-bold shadow-xl shadow-emerald-500/20 hover:bg-emerald-600 transition-all transform active:scale-95 text-xs uppercase tracking-wider"' ?>>Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const CAN_ABSEN_UPDATE = <?= $can_absen_update ? 'true' : 'false' ?>;
    const CAN_ABSEN_DELETE = <?= $can_absen_delete ? 'true' : 'false' ?>;

    function openModal(id) { document.getElementById(id).classList.remove('hidden'); document.body.classList.add('overflow-hidden'); }
    function closeModal(id) { document.getElementById(id).classList.add('hidden'); document.body.classList.remove('overflow-hidden'); } function confirmDelete(id) {
        if (!CAN_ABSEN_DELETE) return;
        document.getElementById('btnConfirmDelete').href = '?delete_schedule=' + id;
        openModal('modalDelete');
    }

    function openEditSchedule(data) {
        if (!CAN_ABSEN_UPDATE) return;
        document.getElementById('edit_schedule_id').value = data.id;
        document.getElementById('edit_employee_id_hidden').value = data.employee_id;
        document.getElementById('edit_teacher_name_display').value = data.teacher_name; // from json hack
        document.getElementById('edit_day').value = data.day;
        document.getElementById('edit_start_time').value = data.start_time;
        document.getElementById('edit_office_name').value = data.office_name;
        document.getElementById('edit_latitude').value = data.latitude;
        document.getElementById('edit_longitude').value = data.longitude;
        openModal('modalEditJadwal');
    }

    // Tom Select for Add Modal
    new TomSelect("#select-pegawai", { create: false, sortField: { field: "text", direction: "asc" }, placeholder: "-- Cari Nama Pegawai --" });

    // Live Search
    document.addEventListener('DOMContentLoaded', function () {
        const employeeSearch = document.getElementById('employeeSearch');
        if (employeeSearch) {
            employeeSearch.addEventListener('input', function (e) {
                const searchTerm = e.target.value.toLowerCase().trim();
                const rows = document.querySelectorAll('tbody tr[data-employee-name]');
                rows.forEach(row => {
                    if (!row.closest('#rekapTableBody')) {
                        const name = row.getAttribute('data-employee-name');
                        row.style.display = name.includes(searchTerm) ? '' : 'none';
                    }
                });
            });
        }

        // Live Search for Rekap Tab
        const rekapSearch = document.getElementById('rekapSearch');
        if (rekapSearch) {
            rekapSearch.addEventListener('input', function (e) {
                const searchTerm = e.target.value.toLowerCase();
                const rows = document.querySelectorAll('#rekapTableBody tr:not(.empty-state)');
                
                rows.forEach(row => {
                    const name = row.getAttribute('data-employee-name') || '';
                    if (name.includes(searchTerm)) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                });
            });
        }

        // Hide loader
        const loader = document.getElementById('schedule-loading');
        if (loader) {
            setTimeout(() => {
                loader.style.opacity = '0';
                setTimeout(() => loader.remove(), 300);
            }, 600);
        }
    });

    // Toast Notification
    function showToast(message, type = 'success') {
        const toast = document.createElement('div');
        toast.className = `fixed top-4 right-4 z-[9999] px-6 py-4 rounded-2xl shadow-2xl flex items-center gap-3 transform transition-all duration-500 translate-y-[-100%] opacity-0 ${type === 'success' ? 'bg-white text-emerald-600 border border-emerald-100' : 'bg-white text-rose-600 border border-rose-100'}`;
        toast.innerHTML = `
            <div class="w-8 h-8 rounded-full flex items-center justify-center ${type === 'success' ? 'bg-emerald-50' : 'bg-rose-50'}">
                <i class="fas ${type === 'success' ? 'fa-check' : 'fa-times'}"></i>
            </div>
            <span class="font-bold text-sm text-gray-700">${message}</span>
        `;
        document.body.appendChild(toast);

        requestAnimationFrame(() => {
            toast.style.transform = 'translateY(0)';
            toast.style.opacity = '1';
        });

        setTimeout(() => {
            toast.style.transform = 'translateY(-100%)';
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }

    // AJAX Edit Handling
    const editForm = document.querySelector('#modalEditJadwal form');
    if (editForm) {
        editForm.addEventListener('submit', function (e) {
            e.preventDefault();

            const form = this;
            const btn = form.querySelector('button[type="submit"]');
            const originalText = btn.innerHTML;

            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';
            btn.disabled = true;

            const formData = new FormData(form);
            formData.append('ajax', '1');

            fetch('', {
                method: 'POST',
                body: formData
            })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        showToast(data.message);
                        closeModal('modalEditJadwal');

                        const id = formData.get('schedule_id');
                        const cell = document.getElementById(`schedule-cell-${id}`);
                        if (cell) {
                            const office = formData.get('office_name');
                            const time = formData.get('start_time');
                            const lat = parseFloat(formData.get('latitude')).toFixed(4);
                            const long = parseFloat(formData.get('longitude')).toFixed(4);

                            // Pass data back to openEditSchedule for next click
                            const newData = {
                                id: id,
                                employee_id: formData.get('employee_id'),
                                day: formData.get('day'),
                                start_time: time,
                                office_name: office,
                                latitude: formData.get('latitude'),
                                longitude: formData.get('longitude')
                            };
                            const jsonString = JSON.stringify(newData).replace(/"/g, "&quot;");
                            const actionButtons = `
                                ${CAN_ABSEN_UPDATE ? `<button type="button" onclick="openEditSchedule(${jsonString})" class="w-5 h-5 rounded bg-white text-blue-500 hover:text-blue-600 shadow-sm flex items-center justify-center transition-colors"><i class="fas fa-pencil-alt text-[10px]"></i></button>` : ''}
                                ${CAN_ABSEN_DELETE ? `<button type="button" onclick="confirmDelete(${id})" class="w-5 h-5 rounded bg-white text-rose-500 hover:text-rose-600 shadow-sm flex items-center justify-center transition-colors"><i class="fas fa-trash text-[10px]"></i></button>` : ''}
                            `;

                            cell.innerHTML = `
                            <div class="flex items-start justify-between mb-2">
                                <div class="text-[10px] font-bold text-blue-600 uppercase tracking-wider">${office}</div>
                                <span class="text-[10px] font-black text-orange-500 bg-orange-50 border border-orange-200 px-2 py-1 rounded-md leading-none shadow-sm">${time.substring(0, 5)}</span>
                            </div>
                            <div class="text-[9px] text-gray-400 font-mono mb-2">${lat}, ${long}</div>
                            <div class="flex justify-end gap-1 opacity-0 group-hover/cell:opacity-100 transition-opacity">
                                ${actionButtons}
                            </div>
                        `;
                        }
                    } else {
                        showToast(data.message || 'Gagal menyimpan.', 'error');
                    }
                })
                .catch(err => {
                    console.error(err);
                    showToast('Terjadi kesalahan jaringan.', 'error');
                })
                .finally(() => {
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                });
        });
    }
</script>

<!-- Modal Detail Rekap -->
<div id="modalDetailRekap" class="fixed inset-0 z-[999] hidden overflow-y-auto">
    <div class="absolute inset-0 bg-gray-900/40 backdrop-blur-sm" onclick="closeModal('modalDetailRekap')"></div>
    <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
        <div class="relative bg-white rounded-[2rem] text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:max-w-5xl sm:w-full border border-gray-100">
            <div class="px-6 py-5 border-b border-gray-100 bg-gray-50 flex justify-between items-center">
                <div>
                    <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                        <i class="fas fa-list-alt text-blue-500"></i> Detail Rekap Kehadiran
                    </h3>
                    <p class="text-xs text-gray-500 mt-1" id="detailRekapSubtitle">Memuat data...</p>
                </div>
                <button onclick="closeModal('modalDetailRekap')" class="text-gray-400 hover:text-gray-600 bg-white hover:bg-gray-100 w-8 h-8 rounded-full flex items-center justify-center transition-colors shadow-sm">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <div class="p-6">
                <!-- Action Buttons inside Modal -->
                <div class="flex justify-end mb-4 hidden" id="detailRekapActionContainer">
                    <a href="#" id="btnCetakDetailRekap" target="_blank" class="px-4 py-2 bg-rose-500 hover:bg-rose-600 text-white rounded-xl text-sm font-bold shadow-lg shadow-rose-500/20 active:scale-95 transition-all flex items-center gap-2">
                        <i class="fas fa-print"></i> Cetak Detail
                    </a>
                </div>

                <div id="detailRekapLoading" class="flex flex-col items-center justify-center py-10 hidden">
                    <i class="fas fa-circle-notch fa-spin text-4xl text-blue-500 mb-4"></i>
                    <p class="text-gray-500 text-sm font-bold">Mengambil data detail...</p>
                </div>

                <div id="calendarContainer" class="hidden">
                    <!-- Calendar will be rendered here by JS -->
                </div>
            </div>
            <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 text-right">
                <button type="button" onclick="closeModal('modalDetailRekap')" class="px-6 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl font-bold transition-colors text-sm">
                    Tutup
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function formatDateIndo(dateStr) {
        if(!dateStr) return '';
        const d = new Date(dateStr + 'T00:00:00');
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];
        return d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
    }

    function openDetailRekap(employeeId, employeeName, startDate, endDate) {
        if (typeof employeeId === 'object' && employeeId !== null) {
            const btn = employeeId;
            employeeId = btn.dataset.employeeId || btn.dataset.id;
            employeeName = btn.dataset.employeeName || btn.dataset.name;
            startDate = btn.dataset.startDate || btn.dataset.start;
            endDate = btn.dataset.endDate || btn.dataset.end;
        }

        const modal = document.getElementById('modalDetailRekap');
        const subtitle = document.getElementById('detailRekapSubtitle');
        const loading = document.getElementById('detailRekapLoading');
        const calendarContainer = document.getElementById('calendarContainer');
        
        subtitle.innerHTML = `<strong>${escapeHtml(employeeName)}</strong> &middot; Periode: ${formatDateIndo(startDate)} - ${formatDateIndo(endDate)}`;
        
        // Show modal and loading state
        modal.classList.remove('hidden');
        loading.classList.remove('hidden');
        calendarContainer.classList.add('hidden');
        document.getElementById('detailRekapActionContainer').classList.add('hidden');
        
        // Set Print Link
        const btnCetak = document.getElementById('btnCetakDetailRekap');
        btnCetak.href = `print_detail_absen.php?employee_id=${encodeURIComponent(employeeId)}&start_date=${encodeURIComponent(startDate)}&end_date=${encodeURIComponent(endDate)}`;
        
        // Fetch details
        fetch(`?action=get_rekap_detail&employee_id=${encodeURIComponent(employeeId)}&start_date=${encodeURIComponent(startDate)}&end_date=${encodeURIComponent(endDate)}`)
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    const d = data.details || {};
                    const c = data.cuti_dates || [];
                    const i = data.izin_tidak_masuk || [];

                    // Render Calendar
                    const start = new Date(startDate + 'T00:00:00');
                    const end = new Date(endDate + 'T00:00:00');
                    
                    let months = [];
                    let currentMonth = new Date(start.getFullYear(), start.getMonth(), 1);
                    const endMonthObj = new Date(end.getFullYear(), end.getMonth(), 1);
                    
                    while(currentMonth <= endMonthObj) {
                        months.push(new Date(currentMonth));
                        currentMonth.setMonth(currentMonth.getMonth() + 1);
                    }
                    
                    let html = '<div class="grid grid-cols-1 md:grid-cols-2 gap-3">';
                    const monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                    const dayNames = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
                    
                    months.forEach(month => {
                        html += `<div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm flex flex-col">
                                    <div class="bg-gray-50 px-3 py-2 border-b border-gray-200 font-bold text-gray-700 text-center text-sm">
                                        ${monthNames[month.getMonth()]} ${month.getFullYear()}
                                    </div>
                                    <div class="grid grid-cols-7 text-center text-[10px] font-semibold text-gray-400 bg-white pt-2 pb-1">`;
                        
                        dayNames.forEach(day => {
                            html += `<div>${day}</div>`;
                        });
                        
                        html += `</div><div class="grid grid-cols-7 gap-[2px] p-2 text-center text-xs bg-white mb-1">`;
                        
                        const firstDay = new Date(month.getFullYear(), month.getMonth(), 1).getDay();
                        const daysInMonth = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
                        
                        for (let j = 0; j < firstDay; j++) {
                            html += `<div></div>`;
                        }
                        
                        for (let j = 1; j <= daysInMonth; j++) {
                            const dateStr = `${month.getFullYear()}-${String(month.getMonth() + 1).padStart(2, '0')}-${String(j).padStart(2, '0')}`;
                            const cellDate = new Date(dateStr + 'T00:00:00');
                            
                            let bgClass = '';
                            let title = '';
                            
                            if (i.includes(dateStr)) {
                                bgClass = 'bg-rose-500 text-white font-bold hover:bg-rose-600 shadow-sm';
                                title = 'Tidak Hadir (Izin)';
                            } else if (c.includes(dateStr)) {
                                bgClass = 'bg-gray-400 text-white font-bold hover:bg-gray-500 shadow-sm';
                                title = 'Cuti';
                            } else if (d[dateStr]) {
                                const status = d[dateStr].status;
                                if (status === 'Terlambat') {
                                    bgClass = 'bg-amber-400 text-amber-900 font-bold hover:bg-amber-500 shadow-sm';
                                    title = 'Terlambat (' + (d[dateStr].check_in_time ? d[dateStr].check_in_time.substring(0,5) : '') + ') — Klik untuk menandai';
                                } else if (status === 'Hadir') {
                                    bgClass = 'bg-emerald-500 text-white font-bold hover:bg-emerald-600 shadow-sm';
                                    title = 'Hadir (' + (d[dateStr].check_in_time ? d[dateStr].check_in_time.substring(0,5) : '') + ')';
                                } else if (status === 'Alpha') {
                                    bgClass = 'bg-rose-500 text-white font-bold hover:bg-rose-600 shadow-sm';
                                    title = 'Alpha';
                                } else if (status === 'Izin') {
                                    bgClass = 'bg-indigo-500 text-white font-bold hover:bg-indigo-600 shadow-sm';
                                    title = 'Izin (Lainnya)';
                                } else if (status === 'Sakit') {
                                    bgClass = 'bg-purple-500 text-white font-bold hover:bg-purple-600 shadow-sm';
                                    title = 'Sakit';
                                } else {
                                    bgClass = 'bg-emerald-500 text-white font-bold hover:bg-emerald-600 shadow-sm';
                                    title = status;
                                }
                            } else {
                                if (cellDate < start || cellDate > end) {
                                    bgClass = 'text-gray-300';
                                } else {
                                    if (cellDate.getDay() === 0) {
                                        // Minggu tetap tanggal merah
                                        bgClass = 'bg-gray-50 hover:bg-gray-100 text-rose-500 font-bold';
                                        title = 'Libur (Minggu)';
                                    } else if (cellDate.getDay() === 6) {
                                        // Sabtu jangan tanggal merah
                                        bgClass = 'bg-gray-50 hover:bg-gray-100 text-gray-700 font-bold';
                                        title = 'Sabtu';
                                    } else {
                                        // Hari kerja tapi kosong
                                        const today = new Date();
                                        today.setHours(0, 0, 0, 0);
                                        if (cellDate <= today) {
                                            bgClass = 'bg-rose-500 text-white font-bold hover:bg-rose-600 shadow-sm';
                                            title = 'Alpha / Tidak Hadir';
                                        } else {
                                            bgClass = 'bg-gray-50 hover:bg-gray-100 text-gray-700';
                                        }
                                    }
                                }
                            }
                            
                            const isTerlambat = (d[dateStr] && d[dateStr].status === 'Terlambat');
                            html += `<div class="aspect-square flex items-center justify-center rounded-lg transition-all duration-200 ${isTerlambat ? 'cursor-pointer relative' : 'cursor-default'} ${bgClass}" title="${title}" ${isTerlambat ? 'data-terlambat="true" data-date="' + dateStr + '"' : ''}>
                                        ${j}
                                        ${isTerlambat ? '<svg class="terlambat-check hidden absolute bottom-0.5 right-0.5 w-3 h-3 text-white drop-shadow" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>' : ''}
                                     </div>`;
                        }
                        
                        const totalCells = firstDay + daysInMonth;
                        const remainingCells = (7 - (totalCells % 7)) % 7;
                        if (remainingCells !== 7 && remainingCells !== 0) {
                            for (let j = 0; j < remainingCells; j++) {
                                html += `<div></div>`;
                            }
                        }
                        
                        html += `</div></div>`;
                    });
                    
                    html += `</div>`; // Close grid container
                    
                    html += `
                        <div class="flex flex-wrap gap-4 justify-center text-xs mt-6 mb-2">
                            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-emerald-500 shadow-sm"></span> Hadir</div>
                            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-amber-400 shadow-sm"></span> Terlambat</div>
                            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-pink-400 shadow-sm"></span> Terlambat (Ditandai)</div>
                            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-rose-500 shadow-sm"></span> Tidak Hadir / Alpha</div>
                            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-gray-400 shadow-sm"></span> Cuti</div>
                            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-indigo-500 shadow-sm"></span> Izin (Lainnya)</div>
                            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-purple-500 shadow-sm"></span> Sakit</div>
                        </div>
                    `;

                    calendarContainer.innerHTML = html;

                    // Setup click toggle for Terlambat dates
                    calendarContainer.querySelectorAll('[data-terlambat]').forEach(cell => {
                        cell.addEventListener('click', function() {
                            const isMarked = this.classList.contains('terlambat-marked');
                            const checkIcon = this.querySelector('.terlambat-check');
                            if (isMarked) {
                                // Revert to original amber
                                this.classList.remove('terlambat-marked', 'bg-pink-400', 'text-white', 'hover:bg-pink-500', 'ring-2', 'ring-pink-300', 'ring-offset-1');
                                this.classList.add('bg-amber-400', 'text-amber-900', 'hover:bg-amber-500');
                                if (checkIcon) checkIcon.classList.add('hidden');
                            } else {
                                // Mark as pink
                                this.classList.add('terlambat-marked', 'bg-pink-400', 'text-white', 'hover:bg-pink-500', 'ring-2', 'ring-pink-300', 'ring-offset-1');
                                this.classList.remove('bg-amber-400', 'text-amber-900', 'hover:bg-amber-500');
                                if (checkIcon) checkIcon.classList.remove('hidden');
                            }
                        });
                    });
                    
                    document.getElementById('detailRekapActionContainer').classList.remove('hidden');
                    loading.classList.add('hidden');
                    calendarContainer.classList.remove('hidden');
                } else {
                    showToast('Gagal memuat detail rekap', 'error');
                    closeModal('modalDetailRekap');
                }
            })
            .catch(err => {
                console.error(err);
                showToast('Terjadi kesalahan jaringan', 'error');
                closeModal('modalDetailRekap');
            });
    }
</script>

<!-- Modal Edit Absen -->
<div id="modalEditAbsen" class="fixed inset-0 z-[999] hidden">
    <div class="absolute inset-0 bg-gray-900/40 backdrop-blur-sm" onclick="closeModal('modalEditAbsen')"></div>
    <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
        <div class="relative bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:max-w-lg sm:w-full border border-gray-100">
            <div class="px-6 py-4 border-b border-gray-100 bg-gray-50 flex justify-between items-center">
                <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-edit text-blue-500"></i> Edit Data Absen
                </h3>
                <button onclick="closeModal('modalEditAbsen')" class="text-gray-400 hover:text-gray-600 transition-colors">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <form action="" method="POST" class="p-6">
                <input type="hidden" name="action" value="edit_absen">
                <input type="hidden" name="id" id="edit_absen_id">
                
                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-2">Jam Masuk</label>
                            <input type="time" name="check_in_time" id="edit_check_in_time"
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm font-bold text-gray-700">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-2">Jam Keluar</label>
                            <input type="time" name="check_out_time" id="edit_check_out_time"
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm font-bold text-gray-700">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-2">Status</label>
                        <select name="status" id="edit_status" required
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm font-bold text-gray-700">
                            <option value="Hadir">Hadir</option>
                            <option value="Terlambat">Terlambat</option>
                            <option value="Izin">Izin</option>
                            <option value="Sakit">Sakit</option>
                            <option value="Alpha">Alpha</option>
                        </select>
                    </div>
                </div>

                <div class="mt-8 flex justify-end gap-3">
                    <button type="button" onclick="closeModal('modalEditAbsen')"
                        class="px-6 py-2.5 rounded-xl text-sm font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 transition-colors">
                        Batal
                    </button>
                    <button type="submit"
                        class="px-6 py-2.5 rounded-xl text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 shadow-lg shadow-blue-500/30 transition-all active:scale-95">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function editAbsen(id, checkIn, checkOut, status) {
        document.getElementById('edit_absen_id').value = id;
        document.getElementById('edit_check_in_time').value = checkIn ? checkIn.substring(0, 5) : '';
        document.getElementById('edit_check_out_time').value = checkOut ? checkOut.substring(0, 5) : '';
        document.getElementById('edit_status').value = status;
        
        const modal = document.getElementById('modalEditAbsen');
        modal.classList.remove('hidden');
        // Add tiny delay for animation if needed
        setTimeout(() => {
            modal.querySelector('.transform').style.transform = 'scale(1)';
        }, 10);
    }
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
