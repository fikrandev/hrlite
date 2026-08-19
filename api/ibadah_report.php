<?php
/**
 * Ibadah Reports API — Tilawah, Sholat, and Quyamul Lail
 */

require_once dirname(__DIR__) . '/includes/api_guard.php';

$ctx = api_guard(['require_employee' => true]);
$employee_id = $ctx['employee_id'];

// Use schema guard instead of inline CREATE TABLE
ensure_ibadah_reports_table();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

api_handle(function () use ($pdo, $employee_id, $action) {
    switch ($action) {
        case 'submit_tilawah':
            $types = isset($_POST['tilawah_types']) && is_array($_POST['tilawah_types']) ? implode(', ', $_POST['tilawah_types']) : '';
            $pages = (int)($_POST['tilawah_pages'] ?? 1);
            $notes = trim($_POST['tilawah_notes'] ?? '');
            $date = $_POST['report_date'] ?? date('Y-m-d');

            $stmt = $pdo->prepare("INSERT INTO ibadah_reports (employee_id, report_date, report_type, tilawah_pages, tilawah_notes, tilawah_types) VALUES (?, ?, 'tilawah', ?, ?, ?) ON DUPLICATE KEY UPDATE tilawah_pages = VALUES(tilawah_pages), tilawah_notes = VALUES(tilawah_notes), tilawah_types = VALUES(tilawah_types), updated_at = NOW()");
            $stmt->execute([$employee_id, $date, $pages, $notes, $types]);
            api_success(null, 'Laporan tilawah berhasil disimpan!');
            break;

        case 'submit_sholat':
            $fardhu = isset($_POST['sholat_fardhu']) ? 1 : 0;
            $rawatib = isset($_POST['sholat_rawatib']) ? 1 : 0;
            $dhuha = isset($_POST['sholat_dhuha']) ? 1 : 0;
            $notes = trim($_POST['sholat_notes'] ?? '');
            
            $types = isset($_POST['sholat_types']) && is_array($_POST['sholat_types']) ? implode(', ', $_POST['sholat_types']) : '';
            $locations = isset($_POST['sholat_locations']) && is_array($_POST['sholat_locations']) ? implode(', ', $_POST['sholat_locations']) : '';

            $date = $_POST['report_date'] ?? date('Y-m-d');

            $stmt = $pdo->prepare("INSERT INTO ibadah_reports (employee_id, report_date, report_type, sholat_fardhu, sholat_rawatib, sholat_dhuha, sholat_notes, sholat_types, sholat_locations) VALUES (?, ?, 'sholat', ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE sholat_fardhu = VALUES(sholat_fardhu), sholat_rawatib = VALUES(sholat_rawatib), sholat_dhuha = VALUES(sholat_dhuha), sholat_notes = VALUES(sholat_notes), sholat_types = VALUES(sholat_types), sholat_locations = VALUES(sholat_locations), updated_at = NOW()");
            $stmt->execute([$employee_id, $date, $fardhu, $rawatib, $dhuha, $notes, $types, $locations]);
            api_success(null, 'Laporan sholat berhasil disimpan!');
            break;

        case 'submit_qiyamul':
            $rakaat = (int)($_POST['qiyamul_rakaat'] ?? 0);
            $notes = trim($_POST['qiyamul_notes'] ?? '');
            $date = $_POST['report_date'] ?? date('Y-m-d');
            if ($rakaat < 1) api_error('Jumlah rakaat harus diisi');

            $stmt = $pdo->prepare("INSERT INTO ibadah_reports (employee_id, report_date, report_type, qiyamul_rakaat, qiyamul_notes) VALUES (?, ?, 'quyamul_lail', ?, ?) ON DUPLICATE KEY UPDATE qiyamul_rakaat = VALUES(qiyamul_rakaat), qiyamul_notes = VALUES(qiyamul_notes), updated_at = NOW()");
            $stmt->execute([$employee_id, $date, $rakaat, $notes]);
            api_success(null, 'Laporan Qiyamul Lail berhasil disimpan!');
            break;

        case 'check_today':
            $date = date('Y-m-d');
            $stmt = $pdo->prepare("SELECT report_type FROM ibadah_reports WHERE employee_id = ? AND report_date = ?");
            $stmt->execute([$employee_id, $date]);
            $submitted = $stmt->fetchAll(PDO::FETCH_COLUMN);
            api_success(['submitted' => $submitted, 'tilawah' => in_array('tilawah', $submitted), 'sholat' => in_array('sholat', $submitted), 'quyamul_lail' => in_array('quyamul_lail', $submitted)]);
            break;

        case 'remove_ibadah':
            $report_type = $_POST['report_type'] ?? '';
            $date = $_POST['report_date'] ?? date('Y-m-d');
            $stmt = $pdo->prepare("DELETE FROM ibadah_reports WHERE employee_id = ? AND report_date = ? AND report_type = ?");
            $stmt->execute([$employee_id, $date, $report_type]);
            $label_map = ['tilawah' => 'Tilawah', 'sholat' => 'Sholat', 'quyamul_lail' => 'Qiyamul Lail'];
            api_success(null, ($label_map[$report_type] ?? 'Ibadah') . ' dihapus!');
            break;

        case 'quick_submit':
            $report_type = $_POST['report_type'] ?? '';
            $date = $_POST['report_date'] ?? date('Y-m-d');
            $valid_types = ['tilawah', 'sholat', 'quyamul_lail'];
            if (!in_array($report_type, $valid_types)) api_error('Tipe ibadah tidak valid');

            $fields = ''; $values_placeholder = ''; $values = [$employee_id, $date]; $update_clause = '';
            switch ($report_type) {
                case 'tilawah': $fields = ', tilawah_pages, tilawah_notes'; $values_placeholder = ', ?, ?'; $values[] = 1; $values[] = 'Sudah Tilawah'; $update_clause = "tilawah_pages = VALUES(tilawah_pages), tilawah_notes = VALUES(tilawah_notes)"; break;
                case 'sholat': $fields = ', sholat_fardhu, sholat_rawatib, sholat_dhuha, sholat_notes'; $values_placeholder = ', ?, ?, ?, ?'; array_push($values, 1, 1, 1, 'Sudah Sholat'); $update_clause = "sholat_fardhu = VALUES(sholat_fardhu), sholat_rawatib = VALUES(sholat_rawatib), sholat_dhuha = VALUES(sholat_dhuha), sholat_notes = VALUES(sholat_notes)"; break;
                case 'quyamul_lail': $fields = ', qiyamul_rakaat, qiyamul_notes'; $values_placeholder = ', ?, ?'; $values[] = 1; $values[] = 'Sudah Qiyamul Lail'; $update_clause = "qiyamul_rakaat = VALUES(qiyamul_rakaat), qiyamul_notes = VALUES(qiyamul_notes)"; break;
            }

            $stmt = $pdo->prepare("INSERT INTO ibadah_reports (employee_id, report_date, report_type{$fields}) VALUES (?, ?, ?{$values_placeholder}) ON DUPLICATE KEY UPDATE {$update_clause}, updated_at = NOW()");
            array_splice($values, 2, 0, [$report_type]);
            $stmt->execute($values);
            $label_map = ['tilawah' => 'Tilawah', 'sholat' => 'Sholat', 'quyamul_lail' => 'Qiyamul Lail'];
            api_success(null, $label_map[$report_type] . ' berhasil dicatat!');
            break;

        default:
            api_error('Invalid action');
    }
});
