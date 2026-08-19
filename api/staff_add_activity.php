<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_once dirname(__DIR__) . '/includes/api_guard.php';

$ctx = api_guard(['require_employee' => true]);
$employee_id = $ctx['employee_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employee_id = $_SESSION['employee_id'] ?? null;
    if (!$employee_id) {
        $stmt = $pdo->prepare("SELECT id FROM employees WHERE full_name = ? LIMIT 1");
        $stmt->execute([$_SESSION['nama_lengkap']]);
        $emp = $stmt->fetch();
        $employee_id = $emp ? $emp['id'] : null;
    }

    if (!$employee_id) {
        echo json_encode(['status' => 'error', 'message' => 'Data pegawai tidak ditemukan']);
        exit;
    }

    $activity = trim($_POST['activity'] ?? '');
    $target = trim($_POST['target'] ?? '');
    $time_slot = $_POST['time_slot'] ?? '';
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $days = $_POST['days'] ?? []; // Array of days, e.g. ['Senin', 'Selasa']

    if (empty($activity) || empty($time_slot) || empty($start_date) || empty($end_date) || empty($days)) {
        echo json_encode(['status' => 'error', 'message' => 'Semua kolom wajib diisi']);
        exit;
    }

    // Parse time_slot (e.g. "07:00-09:00")
    $time_parts = explode('-', $time_slot);
    if (count($time_parts) !== 2) {
        echo json_encode(['status' => 'error', 'message' => 'Format jam tidak valid']);
        exit;
    }
    
    $start_time = date('H:i:s', strtotime(trim($time_parts[0])));
    $end_time = date('H:i:s', strtotime(trim($time_parts[1])));

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            INSERT INTO staff_schedules 
            (schedule_code, employee_id, staff_name, day, start_date, end_date, start_time, end_time, activity, target, status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Approved')
        ");

        foreach ($days as $day) {
            $schedule_code = 'STF-' . time() . '-' . rand(1000, 9999);
            $stmt->execute([
                $schedule_code,
                $employee_id,
                $_SESSION['nama_lengkap'],
                $day,
                $start_date,
                $end_date,
                $start_time,
                $end_time,
                $activity,
                $target
            ]);
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'message' => 'Kegiatan berhasil ditambahkan']);
    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data: ' . $e->getMessage()]);
    }
}
