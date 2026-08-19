<?php
/**
 * Cuti View - Pegawai (Staff)
 * Leave request submission and history
 * Uses shared components for consistency
 * Note: AJAX handlers are in pegawai/index.php (before HTML output)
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
if ($employee) {
    $stmt = $pdo->prepare("SELECT * FROM leave_requests WHERE employee_id = ? ORDER BY created_at DESC LIMIT 10");
    $stmt->execute([$employee['id']]);
    $leave_history = $stmt->fetchAll();
}

// Set theme for components (guru theme is blue)
$theme = 'guru';

// Render shared components
include dirname(dirname(__DIR__)) . '/includes/components/leave_balance.php';
include dirname(dirname(__DIR__)) . '/includes/components/leave_form.php';
include dirname(dirname(__DIR__)) . '/includes/components/leave_history.php';
?>