<?php
$module_path = strpos($_SERVER['REQUEST_URI'], '/staff') !== false ? 'staff' : 'guru';
$schedule_table = $module_path === 'staff' ? 'staff_schedules' : 'teacher_schedules';
$schedule_status_filter = $module_path === 'staff' ? " AND status = 'Approved'" : "";
?>
