<?php
/**
 * Staff Journal API — Handles schedule-based journal CRUD for Staff
 */

require_once dirname(__DIR__) . '/includes/api_guard.php';

$ctx = api_guard(['require_employee' => true]);
$employee_id = $ctx['employee_id'];

$action = $_POST['action'] ?? $_GET['action'] ?? 'list';

api_handle(function () use ($pdo, $employee_id, $action) {
    switch ($action) {
        case 'create':
            $schedule_id = (int) ($_POST['schedule_id'] ?? 0);
            $journal_id = (int) ($_POST['journal_id'] ?? 0);
            $activity = trim($_POST['activity'] ?? '');
            $status = $_POST['status'] ?? 'Submitted';
            $journal_date = $_POST['journal_date'] ?? date('Y-m-d');
            
            if (empty($activity) && $status !== 'Off') api_error('Aktivitas wajib diisi');

            $room_name = null; $work_type = 'Reguler'; $start_time = null; $end_time = null; $duty_role = 'PIC';

            if ($schedule_id > 0) {
                $stmt_s = $pdo->prepare("SELECT * FROM staff_schedules WHERE id = ?");
                $stmt_s->execute([$schedule_id]);
                $sched = $stmt_s->fetch();
                if ($sched) { $room_name = $sched['room_name']; $work_type = $sched['activity']; $start_time = $sched['start_time']; $end_time = $sched['end_time']; $duty_role = $sched['duty_role'] ?: 'PIC'; }
            }

            if ($journal_id > 0) {
                $stmt = $pdo->prepare("UPDATE staff_journals SET activity = ?, status = ?, updated_at = NOW() WHERE id = ? AND employee_id = ?");
                $stmt->execute([$activity, $status, $journal_id, $employee_id]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO staff_journals (employee_id, schedule_id, journal_date, room_name, work_type, duty_role_label, activity, status, start_time, end_time) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$employee_id, $schedule_id ?: null, $journal_date, $room_name, $work_type, $duty_role, $activity, $status, $start_time, $end_time]);
            }

            api_success(['id' => $journal_id ?: $pdo->lastInsertId()], 'Jurnal berhasil disimpan!');
            break;

        case 'list':
            $limit = (int) ($_GET['limit'] ?? 20);
            $offset = (int) ($_GET['offset'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM staff_journals WHERE employee_id = ? ORDER BY journal_date DESC, start_time ASC LIMIT ? OFFSET ?");
            $stmt->execute([$employee_id, $limit, $offset]);
            api_success($stmt->fetchAll());
            break;

        case 'delete':
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM staff_journals WHERE id = ? AND employee_id = ?");
            $stmt->execute([$id, $employee_id]);
            api_success(null, 'Jurnal berhasil dihapus');
            break;

        default:
            api_error('Invalid action');
    }
});
