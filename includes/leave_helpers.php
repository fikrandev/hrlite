<?php
/**
 * SIMS — Leave Management Helpers
 * @since 1.1.0
 */
if (!defined('APP_NAME')) { http_response_code(403); exit('Forbidden'); }

function get_cuti_tahunan_type_id() {
    global $pdo; static $resolved = false; static $cached_id = 0;
    if ($resolved || !isset($pdo)) return $cached_id;
    try {
        $stmt = $pdo->query("SELECT id FROM leave_types WHERE LOWER(TRIM(name)) = 'cuti tahunan' LIMIT 1");
        $cached_id = (int) ($stmt->fetchColumn() ?: 0);
        if ($cached_id <= 0) { $stmt2 = $pdo->query("SELECT id FROM leave_types WHERE LOWER(name) LIKE '%tahunan%' ORDER BY id ASC LIMIT 1"); $cached_id = (int) ($stmt2->fetchColumn() ?: 0); }
    } catch (Exception $e) { $cached_id = 0; }
    $resolved = true; return $cached_id;
}

function get_leave_type_name_by_id($leave_type_id) {
    global $pdo; static $cache = [];
    $leave_type_id = (int) $leave_type_id;
    if ($leave_type_id <= 0 || !isset($pdo)) return '';
    if (isset($cache[$leave_type_id])) return $cache[$leave_type_id];
    try { $stmt = $pdo->prepare("SELECT name FROM leave_types WHERE id = ? LIMIT 1"); $stmt->execute([$leave_type_id]); $cache[$leave_type_id] = (string) ($stmt->fetchColumn() ?: ''); } catch (Exception $e) { $cache[$leave_type_id] = ''; }
    return $cache[$leave_type_id];
}

function get_leave_type_id_by_name($name) {
    global $pdo; static $cache = [];
    $name = trim((string) $name);
    if ($name === '' || !isset($pdo)) return 0;
    $key = strtolower($name);
    if (isset($cache[$key])) return (int) $cache[$key];
    try { $stmt = $pdo->prepare("SELECT id FROM leave_types WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1"); $stmt->execute([$name]); $cache[$key] = (int) ($stmt->fetchColumn() ?: 0); } catch (Exception $e) { $cache[$key] = 0; }
    return (int) $cache[$key];
}

function get_employee_leave_remaining($employee_id, $leave_type_id, $year = null) {
    global $pdo;
    $employee_id = (int) $employee_id; $leave_type_id = (int) $leave_type_id; $year = (int) ($year ?: date('Y'));
    if ($employee_id <= 0 || $leave_type_id <= 0 || !isset($pdo)) return 0;
    try { $stmt = $pdo->prepare("SELECT remaining_leave FROM employee_leaves WHERE employee_id = ? AND leave_type_id = ? AND year = ? LIMIT 1"); $stmt->execute([$employee_id, $leave_type_id, $year]); return max(0, (int) ($stmt->fetchColumn() ?: 0)); } catch (Exception $e) { return 0; }
}

function build_leave_deduction_plan($employee_id, $leave_type_id, $days_count, $year = null) {
    $employee_id = (int) $employee_id; $leave_type_id = (int) $leave_type_id; $days_count = (int) $days_count; $year = (int) ($year ?: date('Y'));
    if ($employee_id <= 0 || $days_count <= 0) return ['ok' => false, 'message' => 'Data pengajuan cuti tidak valid.', 'details' => []];
    $tahunan_id = (int) get_cuti_tahunan_type_id();
    if ($leave_type_id <= 0) $leave_type_id = $tahunan_id;
    if ($leave_type_id <= 0) return ['ok' => false, 'message' => 'Jenis cuti tidak valid.', 'details' => []];
    $details = []; $remaining_need = $days_count; $selected_name = get_leave_type_name_by_id($leave_type_id) ?: 'Cuti';
    if ($leave_type_id !== $tahunan_id) {
        $selected_balance = get_employee_leave_remaining($employee_id, $leave_type_id, $year);
        $tahunan_balance = $tahunan_id > 0 ? get_employee_leave_remaining($employee_id, $tahunan_id, $year) : 0;
        $max_days = $selected_balance + $tahunan_balance;
        if ($days_count > $max_days) {
            if ($tahunan_id > 0) return ['ok' => false, 'message' => "Saldo Cuti Tahunan tidak mencukupi. Maksimal {$max_days} hari ({$selected_balance} hari {$selected_name} + {$tahunan_balance} hari Cuti Tahunan).", 'details' => []];
            return ['ok' => false, 'message' => "Cuti Tahunan belum tersedia. Maksimal {$max_days} hari dari saldo {$selected_name}.", 'details' => []];
        }
        $take_selected = min($remaining_need, $selected_balance);
        if ($take_selected > 0) { $details[] = ['type_id' => $leave_type_id, 'type' => $selected_name, 'days' => $take_selected]; $remaining_need -= $take_selected; }
        if ($remaining_need > 0 && $tahunan_id > 0) { $details[] = ['type_id' => $tahunan_id, 'type' => get_leave_type_name_by_id($tahunan_id) ?: 'Cuti Tahunan', 'days' => $remaining_need]; $remaining_need = 0; }
    } else {
        $balance = get_employee_leave_remaining($employee_id, $leave_type_id, $year);
        if ($balance < $remaining_need) return ['ok' => false, 'message' => "Saldo Cuti Tahunan tidak mencukupi. Maksimal {$balance} hari.", 'details' => []];
        $details[] = ['type_id' => $leave_type_id, 'type' => $selected_name, 'days' => $remaining_need]; $remaining_need = 0;
    }
    if ($remaining_need > 0 || empty($details)) return ['ok' => false, 'message' => 'Gagal menghitung potongan saldo cuti.', 'details' => []];
    return ['ok' => true, 'message' => '', 'details' => $details];
}

function normalize_leave_deduction_details($raw_details) {
    $details = $raw_details;
    if (is_string($raw_details)) { $decoded = json_decode($raw_details, true); $details = is_array($decoded) ? $decoded : []; }
    if (!is_array($details)) return [];
    $normalized = [];
    foreach ($details as $row) {
        if (!is_array($row)) continue;
        $days = max(0, (int) ($row['days'] ?? 0)); if ($days <= 0) continue;
        $type_id = (int) ($row['type_id'] ?? 0); $type_name = trim((string) ($row['type'] ?? ''));
        if ($type_id <= 0 && $type_name !== '') $type_id = (int) get_leave_type_id_by_name($type_name);
        if ($type_id <= 0) continue;
        if ($type_name === '') $type_name = get_leave_type_name_by_id($type_id);
        $normalized[] = ['type_id' => $type_id, 'type' => $type_name !== '' ? $type_name : ('Jenis #' . $type_id), 'days' => $days];
    }
    return $normalized;
}

function apply_leave_deduction_details($employee_id, $raw_details, $mode = 'deduct', $year = null) {
    global $pdo;
    $employee_id = (int) $employee_id; $year = (int) ($year ?: date('Y')); $mode = strtolower((string) $mode);
    $details = normalize_leave_deduction_details($raw_details);
    if (!isset($pdo) || $employee_id <= 0 || empty($details)) return [];
    $update_deduct = $pdo->prepare("UPDATE employee_leaves SET remaining_leave = remaining_leave - ? WHERE employee_id = ? AND leave_type_id = ? AND year = ? AND remaining_leave >= ?");
    $update_restore = $pdo->prepare("UPDATE employee_leaves SET remaining_leave = remaining_leave + ? WHERE employee_id = ? AND leave_type_id = ? AND year = ?");
    $insert_restore = $pdo->prepare("INSERT INTO employee_leaves (employee_id, leave_type_id, remaining_leave, annual_leave, year) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE remaining_leave = remaining_leave + VALUES(remaining_leave)");
    foreach ($details as $row) {
        $type_id = (int) $row['type_id']; $days = max(0, (int) $row['days']);
        if ($type_id <= 0 || $days <= 0) continue;
        if ($mode === 'restore') { $update_restore->execute([$days, $employee_id, $type_id, $year]); if ($update_restore->rowCount() === 0) $insert_restore->execute([$employee_id, $type_id, $days, $days, $year]); continue; }
        $update_deduct->execute([$days, $employee_id, $type_id, $year, $days]);
        if ($update_deduct->rowCount() === 0) { $type_name = $row['type'] ?: ('Jenis #' . $type_id); throw new Exception("Saldo {$type_name} tidak mencukupi."); }
    }
    return $details;
}
