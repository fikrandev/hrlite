<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('journal_guru', 'view');

// Fetch Teachers
$stmt = $pdo->query("SELECT id, employee_id, full_name, employment_unit FROM employees WHERE employment_type = 'Guru' ORDER BY full_name ASC");
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Set Headers
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="template_jadwal_guru.csv"');

$output = fopen('php://output', 'w');

// Header Row (Removed id_jadwal)
fputcsv($output, ['id_pegawai', 'nama', 'jam', 'kegiatan', 'kelas', 'jumlah_jam', 'hari', 'unit', 'tugas']);

// Fill Data
if (count($teachers) > 0) {
    foreach ($teachers as $t) {
        fputcsv($output, [
            $t['employee_id'],   // id_pegawai
            $t['full_name'],     // nama
            '',                  // jam
            '',                  // kegiatan
            '',                  // kelas
            '',                  // jumlah_jam
            '',                  // hari
            $t['employment_unit'], // unit (Pre-fill if available)
            'PIC'                // tugas (Default)
        ]);
    }
} else {
    // Empty row example if no teachers found
    fputcsv($output, ['PGW-XXXX', 'Nama Guru', '07.30 - 08.30', 'Matematika', '1 Ali', '2', 'Senin', 'SD', 'Guru Mapel']);
}

fclose($output);
exit;
?>
