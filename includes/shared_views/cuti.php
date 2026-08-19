<?php
/**
 * Cuti View - Guru
 * Leave request submission and history
 * Uses shared components for consistency
 * Note: AJAX handlers are in guru/index.php (before HTML output)
 */

// Get leave balances (multi-type)
$leave_balances = [];
$leave_types_list = [];
$year = date('Y');

if ($employee) {
    // Fetch all balances for this employee
    $stmt = $pdo->prepare("SELECT el.*, lt.name as type_name, lt.default_days 
        FROM employee_leaves el 
        JOIN leave_types lt ON el.leave_type_id = lt.id 
        WHERE el.employee_id = ? AND el.year = ? AND lt.is_active = 1
        ORDER BY lt.sort_order ASC");
    $stmt->execute([$employee['id'], $year]);
    $leave_balances = $stmt->fetchAll();

    // Fetch active leave types
    $leave_types_list = $pdo->query("SELECT * FROM leave_types WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();
}

// Backward compatibility
$remaining = 0;
$annual = 0;
foreach ($leave_balances as $lb) {
    $remaining += $lb['remaining_leave'];
    $annual += $lb['annual_leave'];
}
if ($remaining == 0 && $annual == 0) {
    $remaining = 12;
    $annual = 12;
}

// Get leave history
$leave_history = [];
$teacher_schedules = [];
$all_teachers = [];

if ($employee) {
    $stmt = $pdo->prepare("SELECT * FROM leave_requests WHERE employee_id = ? ORDER BY created_at DESC LIMIT 10");
    $stmt->execute([$employee['id']]);
    $leave_history = $stmt->fetchAll();

    // Fetch Weekly Schedule — try with duty_role first, fallback without
    try {
        $stmtSched = $pdo->prepare("
            SELECT id, day, start_time, end_time, class_name, activity, duty_role
            FROM {$schedule_table}
            WHERE employee_id = ? {$schedule_status_filter}
            ORDER BY FIELD(day, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'), start_time ASC
        ");
        $stmtSched->execute([$employee['id']]);
        $teacher_schedules = $stmtSched->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        // Fallback: duty_role column might not exist yet
        try {
            $stmtSched = $pdo->prepare("
                SELECT id, day, start_time, end_time, class_name, activity, 'PIC' AS duty_role
                FROM {$schedule_table}
                WHERE employee_id = ? {$schedule_status_filter}
                ORDER BY FIELD(day, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'), start_time ASC
            ");
            $stmtSched->execute([$employee['id']]);
            $teacher_schedules = $stmtSched->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e2) {
            $teacher_schedules = [];
        }
    }

    // Fetch all active teachers (employees status Aktif with non-empty names in the same unit)
    try {
        $stmtAll = $pdo->prepare("
            SELECT e.id, e.full_name, e.employment_unit
            FROM employees e
            WHERE e.id != ? AND e.status = 'Aktif' 
              AND e.full_name IS NOT NULL AND e.full_name != ''
              AND (e.employment_unit = ? OR ? = '')
            ORDER BY e.full_name ASC
        ");
        $stmtAll->execute([$employee['id'], $employee['employment_unit'] ?: '', $employee['employment_unit'] ?: '']);
        $all_teachers = $stmtAll->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        $all_teachers = [];
    }
}
?>

<script>
    const teacherSchedules = <?= @json_encode($teacher_schedules, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)) ?: '[]' ?>;
    const allTeachers = <?= @json_encode($all_teachers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)) ?: '[]' ?>;
</script>

<div class="animate-fade-in space-y-6">
    <!-- 1. Leave Balance (Tonal Card) -->
    <?php include dirname(dirname(__DIR__)) . '/includes/components/leave_balance.php'; ?>

    <!-- 2. Leave Request Form (M3 Card) -->
    <?php include dirname(dirname(__DIR__)) . '/includes/components/leave_form.php'; ?>

    <!-- 3. Leave History (List) -->
    <?php include dirname(dirname(__DIR__)) . '/includes/components/leave_history.php'; ?>
</div>