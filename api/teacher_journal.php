<?php
/**
 * Teacher Journal API — Handles journal CRUD for Guru
 */

require_once dirname(__DIR__) . '/includes/api_guard.php';

$ctx = api_guard(['require_employee' => true]);
$employee_id = $ctx['employee_id'];

ensure_teacher_izin_schema();

$action = $_POST['action'] ?? $_GET['action'] ?? 'list';

api_handle(function () use ($pdo, $employee_id, $action) {
    switch ($action) {
        case 'create':
            $schedule_id = (int) ($_POST['schedule_id'] ?? 0);
            $activity = trim($_POST['activity'] ?? '');
            $journal_date = $_POST['journal_date'] ?? date('Y-m-d');
            $status = $_POST['status'] ?? 'Submitted';

            if (!in_array($status, ['Submitted', 'Off'])) $status = 'Submitted';
            if (strlen($activity) < 15) api_error('Keterangan minimal 15 karakter');

            $class_name = trim($_POST['class_name'] ?? '');
            $subject = trim($_POST['subject'] ?? '');
            $duty_role_label = null;

            if ($schedule_id > 0) {
                $stmt = $pdo->prepare("SELECT id, employee_id, class_name, activity as subject, duty_role FROM teacher_schedules WHERE id = ? LIMIT 1");
                $stmt->execute([$schedule_id]);
                $schedule = $stmt->fetch();
                if (!$schedule) api_error('Jadwal tidak ditemukan');

                $is_owner = (int) ($schedule['employee_id'] ?? 0) === (int) $employee_id;
                $is_delegated = !$is_owner && is_schedule_delegated_to_teacher($schedule_id, $employee_id, $journal_date);
                if (!$is_owner && !$is_delegated) api_error('Anda tidak memiliki akses ke jadwal ini.');

                $class_name = (string) ($schedule['class_name'] ?? '');
                $subject = (string) ($schedule['subject'] ?? '');
                $duty_role_label = get_effective_duty_role_label($schedule['duty_role'] ?? '', $is_delegated);

                $stmt = $pdo->prepare("SELECT id FROM teacher_journals WHERE employee_id = ? AND schedule_id = ? AND journal_date = ?");
                $stmt->execute([$employee_id, $schedule_id, $journal_date]);
                $existing = $stmt->fetch();

                if ($existing) {
                    $stmt = $pdo->prepare("UPDATE teacher_journals SET activity = ?, status = ?, class_name = ?, subject = ?, duty_role_label = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$activity, $status, $class_name, $subject, $duty_role_label, $existing['id']]);
                    api_success(['id' => $existing['id']], $status === 'Off' ? 'Jurnal ditandai tidak masuk!' : 'Jurnal berhasil diupdate!');
                    break;
                }
            }

            $stmt = $pdo->prepare("INSERT INTO teacher_journals (employee_id, schedule_id, journal_date, class_name, subject, activity, status, duty_role_label) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$employee_id, $schedule_id ?: null, $journal_date, $class_name, $subject, $activity, $status, $duty_role_label]);
            api_success(['id' => $pdo->lastInsertId()], $status === 'Off' ? 'Jurnal ditandai tidak masuk!' : 'Jurnal berhasil disimpan!');
            break;

        case 'list':
            $limit = (int) ($_GET['limit'] ?? 10);
            $offset = (int) ($_GET['offset'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM teacher_journals WHERE employee_id = ? ORDER BY journal_date DESC, created_at DESC LIMIT ? OFFSET ?");
            $stmt->execute([$employee_id, $limit, $offset]);
            api_success($stmt->fetchAll());
            break;

        case 'get':
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM teacher_journals WHERE id = ? AND employee_id = ?");
            $stmt->execute([$id, $employee_id]);
            $journal = $stmt->fetch();
            if (!$journal) api_error('Jurnal tidak ditemukan');
            api_success($journal);
            break;

        case 'delete':
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM teacher_journals WHERE id = ? AND employee_id = ?");
            $stmt->execute([$id, $employee_id]);
            api_success(null, 'Jurnal berhasil dihapus');
            break;

        default:
            api_error('Invalid action');
    }
});
