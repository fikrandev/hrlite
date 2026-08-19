<?php
/**
 * Teacher Schedule API — update/delete operations
 */

require_once dirname(__DIR__) . '/includes/api_guard.php';

// Require login but don't require employee (admin can manage schedules)
$ctx = api_guard(['require_employee' => false]);

// Permission check — only authorized roles can modify schedules
if (!user_can('journal_guru', 'update')) {
    api_error('Anda tidak memiliki izin untuk mengubah jadwal.', 403);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

api_handle(function () use ($pdo, $action) {
    switch ($action) {
        case 'update':
            $id = $_POST['schedule_id'] ?? null;
            $employee_id = $_POST['employee_id'] ?? null;
            $day = $_POST['day'] ?? null;
            $start_time = $_POST['start_time'] ?? null;
            $end_time = $_POST['end_time'] ?? null;
            $activity = $_POST['activity'] ?? null;
            $class_name = $_POST['class_name'] ?? null;
            $unit = $_POST['unit'] ?? null;
            $duty_role = $_POST['duty_role'] ?? null;

            if (!$id) api_error('ID is required');

            $stmt = $pdo->prepare("SELECT full_name FROM employees WHERE id = ?");
            $stmt->execute([$employee_id]);
            $teacher_name = $stmt->fetchColumn();

            $start = strtotime($start_time); $end = strtotime($end_time);
            $diff = ($end - $start) / 3600;
            $hours_count = ceil($diff);
            if ($hours_count < 1) $hours_count = 1;

            $stmt = $pdo->prepare("UPDATE teacher_schedules SET employee_id=?, teacher_name=?, day=?, start_time=?, end_time=?, activity=?, class_name=?, unit=?, duty_role=?, hours_count=? WHERE id=?");
            $stmt->execute([$employee_id, $teacher_name, $day, $start_time, $end_time, $activity, $class_name, $unit, $duty_role, $hours_count, $id]);

            api_success([
                'data' => ['id' => $id, 'employee_id' => $employee_id, 'teacher_name' => $teacher_name, 'day' => $day, 'start_time' => $start_time, 'end_time' => $end_time, 'activity' => $activity, 'class_name' => $class_name, 'unit' => $unit, 'duty_role' => $duty_role, 'hours_count' => $hours_count]
            ], 'Jadwal berhasil diperbarui!');
            break;

        case 'delete':
            $id = $_POST['schedule_id'] ?? $_GET['id'] ?? null;
            if (!$id) api_error('ID is required');
            $stmt = $pdo->prepare("DELETE FROM teacher_schedules WHERE id = ?");
            $stmt->execute([$id]);
            api_success(null, 'Jadwal berhasil dihapus!');
            break;

        default:
            api_error('Invalid action');
    }
});
