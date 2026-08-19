<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('attendance_schedule', 'view');

$employee_id = $_GET['employee_id'] ?? 0;
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

// Fetch employee info
$stmt_emp = $pdo->prepare("SELECT full_name, employment_unit, position, niy FROM employees WHERE id = ?");
$stmt_emp->execute([$employee_id]);
$employee = $stmt_emp->fetch();

if (!$employee) {
    die("Data Pegawai tidak ditemukan.");
}

// Fetch details
$stmt = $pdo->prepare("
    SELECT attendance_date, status, check_in_time 
    FROM attendance_records 
    WHERE employee_id = ? AND attendance_date BETWEEN ? AND ?
    AND status IN ('Terlambat', 'Izin', 'Sakit', 'Alpha')
    ORDER BY attendance_date ASC
");
$stmt->execute([$employee_id, $start_date, $end_date]);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

$details = [
    'Terlambat' => [],
    'Izin' => [],
    'Sakit' => [],
    'Alpha' => []
];
foreach ($records as $r) {
    $details[$r['status']][] = $r;
}

// Fetch cuti
$leave_stmt = $pdo->prepare("
    SELECT selected_dates 
    FROM leave_requests 
    WHERE employee_id = ? AND status = 'Disetujui'
      AND start_date <= ? AND end_date >= ?
");
$leave_stmt->execute([$employee_id, $end_date, $start_date]);
$leave_requests = $leave_stmt->fetchAll(PDO::FETCH_ASSOC);

$cuti_dates = [];
$start_ts = strtotime($start_date);
$end_ts = strtotime($end_date);
foreach ($leave_requests as $lr) {
    $dates = explode(',', $lr['selected_dates']);
    foreach ($dates as $d) {
        $d = trim($d);
        if (empty($d)) continue;
        $d_ts = strtotime($d);
        if ($d_ts >= $start_ts && $d_ts <= $end_ts) {
            $cuti_dates[] = $d;
        }
    }
}
sort($cuti_dates);

// Fetch Principal/Admin for signature
$sql_principal = "SELECT full_name, name_with_title, niy FROM employees WHERE position LIKE '%Kepala Sekolah%' AND status = 'Aktif'";
$params_principal = [];

if (!empty($employee['employment_unit'])) {
    $sql_principal .= " AND employment_unit = ?";
    $params_principal[] = $employee['employment_unit'];
}

$sql_principal .= " LIMIT 1";
$stmt_p = $pdo->prepare($sql_principal);
$stmt_p->execute($params_principal);
$principal = $stmt_p->fetch();

$principal_name = !empty($principal['name_with_title']) ? $principal['name_with_title'] : ($principal['full_name'] ?? '.........................');
$principal_niy = $principal['niy'] ?? '-';

$school_name = get_setting('school_name', 'Sekolah Indonesia');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Detail Absensi - <?= htmlspecialchars($employee['full_name']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            body {
                -webkit-print-color-adjust: exact;
            }

            .no-print {
                display: none;
            }
        }
    </style>
</head>

<body class="bg-gray-50 min-h-screen p-8 text-gray-800">

    <div class="max-w-4xl mx-auto bg-white p-10 shadow-sm print:shadow-none print:p-0">

        <!-- Header -->
        <div class="text-center border-b-2 border-gray-800 pb-6 mb-8">
            <h1 class="text-2xl font-black uppercase tracking-widest text-gray-900 mb-1">
                <?= htmlspecialchars($school_name) ?>
            </h1>
            <h2 class="text-lg font-bold text-gray-700 uppercase mb-2">Laporan Detail Absensi Pegawai</h2>
            <p class="text-sm font-medium text-gray-500 mt-2">Periode:
                <?= format_date_indo($start_date) ?> s/d <?= format_date_indo($end_date) ?>
            </p>
        </div>

        <!-- Employee Info -->
        <div class="mb-8 p-4 bg-gray-50 border border-gray-200 rounded-lg print:bg-transparent print:border-none print:p-0">
            <table class="w-full text-sm">
                <tr>
                    <td class="w-32 py-1 font-bold">Nama Pegawai</td>
                    <td class="w-4 py-1">:</td>
                    <td class="py-1 uppercase"><?= htmlspecialchars($employee['full_name']) ?></td>
                </tr>
                <tr>
                    <td class="py-1 font-bold">NIY</td>
                    <td class="py-1">:</td>
                    <td class="py-1 uppercase"><?= htmlspecialchars($employee['niy'] ?? '-') ?></td>
                </tr>
                <tr>
                    <td class="py-1 font-bold">Unit Kerja</td>
                    <td class="py-1">:</td>
                    <td class="py-1 uppercase"><?= htmlspecialchars($employee['employment_unit'] ?? '-') ?></td>
                </tr>
                <tr>
                    <td class="py-1 font-bold">Jabatan</td>
                    <td class="py-1">:</td>
                    <td class="py-1 uppercase"><?= htmlspecialchars($employee['position'] ?? '-') ?></td>
                </tr>
            </table>
        </div>

        <div class="space-y-6">
            <?php 
            $hasData = false;

            // Helper function to render table
            function renderStatusTable($title, $items, $isCuti = false) {
                global $hasData;
                if (empty($items)) return;
                $hasData = true;
                ?>
                <div>
                    <h3 class="font-bold text-gray-800 mb-2 uppercase text-sm border-l-4 border-gray-800 pl-2"><?= $title ?></h3>
                    <table class="w-full border-collapse border border-gray-300 text-sm mb-4">
                        <thead>
                            <tr class="bg-gray-100">
                                <th class="border border-gray-300 px-4 py-2 w-16 text-center">No</th>
                                <th class="border border-gray-300 px-4 py-2 text-left">Tanggal</th>
                                <?php if ($title === 'Terlambat'): ?>
                                <th class="border border-gray-300 px-4 py-2 text-center w-32">Jam Masuk</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($items as $item): ?>
                                <tr>
                                    <td class="border border-gray-300 px-4 py-2 text-center"><?= $no++ ?></td>
                                    <td class="border border-gray-300 px-4 py-2">
                                        <?php 
                                            $date = $isCuti ? $item : $item['attendance_date'];
                                            echo format_date_indo($date);
                                        ?>
                                    </td>
                                    <?php if ($title === 'Terlambat'): ?>
                                    <td class="border border-gray-300 px-4 py-2 text-center text-gray-600 font-mono">
                                        <?= substr($item['check_in_time'], 0, 5) ?>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php
            }

            renderStatusTable('Terlambat', $details['Terlambat']);
            renderStatusTable('Izin', $details['Izin']);
            renderStatusTable('Sakit', $details['Sakit']);
            renderStatusTable('Cuti', $cuti_dates, true);
            renderStatusTable('Alpha', $details['Alpha']);

            if (!$hasData):
            ?>
                <div class="text-center py-12 border border-dashed border-gray-300 rounded-lg text-gray-500 italic print:border-none print:py-4">
                    Pegawai ini tidak memiliki catatan Terlambat, Izin, Sakit, Cuti, maupun Alpha pada periode ini.
                </div>
            <?php endif; ?>
        </div>

        <!-- Signature -->
        <div class="flex justify-end mt-16 print:mt-12 break-inside-avoid">
            <div class="text-center w-64">
                <p class="text-sm mb-20">Dicetak pada: <?= date('d M Y') ?></p>
                <p class="text-sm font-bold mt-2 underline decoration-gray-400">
                    <?= htmlspecialchars($principal_name) ?>
                </p>
                <p class="text-xs font-medium text-gray-500">NIY. <?= htmlspecialchars($principal_niy) ?></p>
                <p class="text-sm font-bold mt-1">Kepala Sekolah</p>
            </div>
        </div>
    </div>

    <div class="fixed bottom-8 right-8 no-print">
        <button onclick="window.print()"
            class="bg-blue-600 hover:bg-blue-700 text-white rounded-full p-4 shadow-xl hover:shadow-2xl transition-all transform hover:scale-110">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z">
                </path>
            </svg>
        </button>
    </div>

</body>
</html>
