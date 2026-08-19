<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('journal_guru', 'create');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['file_csv'])) {
    verify_csrf($_POST['csrf_token'] ?? '');
    $file = $_FILES['file_csv']['tmp_name'];

    if (is_uploaded_file($file)) {
        if (($handle = fopen($file, "r")) !== FALSE) {
            // Skip Header
            fgetcsv($handle, 1000, ",");

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("INSERT INTO teacher_schedules 
                    (schedule_code, employee_id, teacher_name, start_time, end_time, activity, class_name, hours_count, day, unit, duty_role) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    // Mapping based on NEW template (no id_jadwal):
                    // 0: id_pegawai, 1: nama, 2: jam, 3: kegiatan, 4: kelas, 5: jumlah_jam, 6: hari, 7: unit, 8: tugas

                    // Generate Schedule Code
                    $schedule_code = 'JDWL-' . date('ymd') . '-' . uniqid();

                    $employee_raw = $data[0] ?? '';

                    $emp_id_lookup = $pdo->prepare("SELECT id FROM employees WHERE employee_id = ? LIMIT 1");
                    $emp_id_lookup->execute([$employee_raw]);
                    $emp_row = $emp_id_lookup->fetch();
                    $employee_id_int = $emp_row ? $emp_row['id'] : null;

                    $teacher_name = $data[1] ?? '';

                    // Split time: 06.30 - 07.30
                    $time_raw = $data[2] ?? '';
                    $times = explode('-', $time_raw);
                    $start_time = str_replace('.', ':', trim($times[0] ?? ''));
                    $end_time = str_replace('.', ':', trim($times[1] ?? ''));

                    $activity = $data[3] ?? '';
                    $class_name = $data[4] ?? '';
                    $hours_count = (int) ($data[5] ?? 0);
                    $day = $data[6] ?? '';
                    $unit = $data[7] ?? '';
                    $duty_role = $data[8] ?? '';

                    $stmt->execute([
                        $schedule_code,
                        $employee_id_int,
                        $teacher_name,
                        $start_time,
                        $end_time,
                        $activity,
                        $class_name,
                        $hours_count,
                        $day,
                        $unit,
                        $duty_role
                    ]);
                }

                $pdo->commit();
                fclose($handle);
                redirect(APP_URL . '/admin/jurnal_guru.php?tab=jadwal', 'success', 'Import jadwal berhasil!');

            } catch (Exception $e) {
                $pdo->rollBack();
                fclose($handle);
                redirect(APP_URL . '/admin/jurnal_guru.php?tab=jadwal', 'error', 'Error import: ' . $e->getMessage());
            }
        } else {
            redirect(APP_URL . '/admin/jurnal_guru.php?tab=jadwal', 'error', 'Gagal membuka file CSV.');
        }
    } else {
        redirect(APP_URL . '/admin/jurnal_guru.php?tab=jadwal', 'error', 'File tidak valid.');
    }
}
?>
