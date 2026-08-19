<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('attendance_schedule', 'view');

$start_date = $_GET['start_date'] ?? get_setting('journal_start_date', date('Y-m-01'));
$end_date = $_GET['end_date'] ?? get_setting('journal_end_date', date('Y-m-t'));
$unit_filter = $_GET['unit'] ?? '';

// Format Dates for Header
$start_indo = format_date_indo($start_date);
$end_indo = format_date_indo($end_date);

// Fetch attendance recap grouped by employee
$params = ['start_date' => $start_date, 'end_date' => $end_date];
$recap_sql = "
    SELECT 
        e.id,
        e.full_name,
        e.employment_unit,
        COUNT(CASE WHEN ar.status IN ('Hadir', 'Terlambat') THEN 1 END) as total_masuk,
        COUNT(CASE WHEN ar.status = 'Terlambat' THEN 1 END) as total_terlambat,
        COUNT(CASE WHEN ar.status = 'Hadir' THEN 1 END) as total_tepat_waktu,
        COUNT(CASE WHEN ar.status = 'Izin' THEN 1 END) as total_izin,
        COUNT(CASE WHEN ar.status = 'Alpha' THEN 1 END) as total_alpha,
        COUNT(CASE WHEN ar.status = 'Sakit' THEN 1 END) as total_sakit
    FROM employees e
    LEFT JOIN attendance_records ar ON e.id = ar.employee_id 
        AND ar.attendance_date BETWEEN :start_date AND :end_date
    WHERE e.status = 'Aktif'
";

if (!empty($unit_filter)) {
    $recap_sql .= " AND e.employment_unit = :unit";
    $params['unit'] = $unit_filter;
}

$recap_sql .= " GROUP BY e.id, e.full_name, e.employment_unit ORDER BY e.full_name ASC";

$recap_stmt = $pdo->prepare($recap_sql);
$recap_stmt->execute($params);
$recap_data = $recap_stmt->fetchAll();

// Fetch leave requests to calculate cuti days
$leave_params = [
    'start_date' => $start_date,
    'end_date'   => $end_date
];
$leave_sql = "
    SELECT 
        lr.employee_id,
        lr.selected_dates
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    WHERE lr.status = 'Disetujui'
      AND lr.start_date <= :end_date 
      AND lr.end_date >= :start_date
";
if (!empty($unit_filter)) {
    $leave_sql .= " AND e.employment_unit = :unit";
    $leave_params['unit'] = $unit_filter;
}
$leave_stmt = $pdo->prepare($leave_sql);
$leave_stmt->execute($leave_params);
$leave_requests = $leave_stmt->fetchAll(PDO::FETCH_ASSOC);

$employee_cuti = [];
$start_ts = strtotime($start_date);
$end_ts = strtotime($end_date);
foreach ($leave_requests as $lr) {
    $emp_id = $lr['employee_id'];
    if (!isset($employee_cuti[$emp_id])) $employee_cuti[$emp_id] = 0;
    
    $dates = explode(',', $lr['selected_dates']);
    foreach ($dates as $d) {
        $d = trim($d);
        if (empty($d)) continue;
        $d_ts = strtotime($d);
        if ($d_ts >= $start_ts && $d_ts <= $end_ts) {
            $employee_cuti[$emp_id]++;
        }
    }
}

// Calculate totals
$grand_total = [
    'masuk' => 0,
    'terlambat' => 0,
    'tepat_waktu' => 0,
    'izin' => 0,
    'alpha' => 0,
    'sakit' => 0,
    'cuti' => 0
];
foreach ($recap_data as &$row) {
    $row['total_cuti'] = $employee_cuti[$row['id']] ?? 0;

    $grand_total['masuk'] += $row['total_masuk'];
    $grand_total['terlambat'] += $row['total_terlambat'];
    $grand_total['tepat_waktu'] += $row['total_tepat_waktu'];
    $grand_total['izin'] += $row['total_izin'];
    $grand_total['alpha'] += $row['total_alpha'];
    $grand_total['sakit'] += $row['total_sakit'];
    $grand_total['cuti'] += $row['total_cuti'];
}
unset($row);

// Fetch Principal/Admin for signature
$sql_principal = "SELECT full_name, name_with_title, niy FROM employees WHERE position LIKE '%Kepala Sekolah%' AND status = 'Aktif'";
$params_principal = [];

if (!empty($unit_filter)) {
    $sql_principal .= " AND employment_unit = ?";
    $params_principal[] = $unit_filter;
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
    <title>Cetak Rekap Absensi</title>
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

    <div class="max-w-5xl mx-auto bg-white p-8 shadow-sm print:shadow-none print:p-0">

        <!-- Header -->
        <div class="text-center border-b-2 border-gray-800 pb-6 mb-8">
            <h1 class="text-2xl font-black uppercase tracking-widest text-gray-900 mb-1">
                <?= htmlspecialchars($school_name) ?>
            </h1>
            <h2 class="text-lg font-bold text-gray-700 uppercase mb-2">Laporan Rekapitulasi Absensi Pegawai</h2>
            <?php if (!empty($unit_filter)): ?>
                <div class="inline-block px-3 py-1 bg-gray-100 rounded text-sm font-bold mt-2">UNIT:
                    <?= htmlspecialchars($unit_filter) ?>
                </div>
            <?php endif; ?>
            <p class="text-sm font-medium text-gray-500 mt-2">Periode:
                <?= $start_indo ?> s/d
                <?= $end_indo ?>
            </p>
        </div>

        <!-- Table -->
        <table class="w-full border-collapse border border-gray-300 text-sm">
            <thead>
                <tr class="bg-gray-100">
                    <th class="border border-gray-300 px-3 py-2 w-10 text-center">No</th>
                    <th class="border border-gray-300 px-3 py-2 text-left">Nama Pegawai</th>
                    <th class="border border-gray-300 px-3 py-2 text-center">Unit</th>
                    <th class="border border-gray-300 px-3 py-2 text-center w-16">Masuk</th>
                    <th class="border border-gray-300 px-3 py-2 text-center w-20">Terlambat</th>
                    <th class="border border-gray-300 px-3 py-2 text-center w-20">Tepat Waktu</th>
                    <th class="border border-gray-300 px-3 py-2 text-center w-14">Izin</th>
                    <th class="border border-gray-300 px-3 py-2 text-center w-14">Sakit</th>
                    <th class="border border-gray-300 px-3 py-2 text-center w-14">Cuti</th>
                    <th class="border border-gray-300 px-3 py-2 text-center w-14">Alpha</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recap_data)): ?>
                    <tr>
                        <td colspan="10" class="border border-gray-300 px-4 py-8 text-center text-gray-500 italic">Tidak ada
                            data ditemukan.</td>
                    </tr>
                <?php else: ?>
                    <?php
                    $no = 1;
                    foreach ($recap_data as $r):
                        ?>
                        <tr class="odd:bg-white even:bg-gray-50 print:bg-transparent">
                            <td class="border border-gray-300 px-3 py-2 text-center">
                                <?= $no++ ?>
                            </td>
                            <td class="border border-gray-300 px-3 py-2 font-semibold">
                                <?= htmlspecialchars($r['full_name']) ?>
                            </td>
                            <td class="border border-gray-300 px-3 py-2 text-center">
                                <?= htmlspecialchars($r['employment_unit'] ?? '-') ?>
                            </td>
                            <td class="border border-gray-300 px-3 py-2 text-center">
                                <?= $r['total_masuk'] ?>
                            </td>
                            <td class="border border-gray-300 px-3 py-2 text-center">
                                <?= $r['total_terlambat'] ?>
                            </td>
                            <td class="border border-gray-300 px-3 py-2 text-center">
                                <?= $r['total_tepat_waktu'] ?>
                            </td>
                            <td class="border border-gray-300 px-3 py-2 text-center">
                                <?= $r['total_izin'] ?>
                            </td>
                            <td class="border border-gray-300 px-3 py-2 text-center">
                                <?= $r['total_sakit'] ?>
                            </td>
                            <td class="border border-gray-300 px-3 py-2 text-center">
                                <?= $r['total_cuti'] ?>
                            </td>
                            <td class="border border-gray-300 px-3 py-2 text-center">
                                <?= $r['total_alpha'] ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <!-- Total Row -->
                    <tr class="bg-gray-200 font-bold">
                        <td colspan="3" class="border border-gray-300 px-3 py-2 text-center">TOTAL</td>
                        <td class="border border-gray-300 px-3 py-2 text-center">
                            <?= $grand_total['masuk'] ?>
                        </td>
                        <td class="border border-gray-300 px-3 py-2 text-center">
                            <?= $grand_total['terlambat'] ?>
                        </td>
                        <td class="border border-gray-300 px-3 py-2 text-center">
                            <?= $grand_total['tepat_waktu'] ?>
                        </td>
                        <td class="border border-gray-300 px-3 py-2 text-center">
                            <?= $grand_total['izin'] ?>
                        </td>
                        <td class="border border-gray-300 px-3 py-2 text-center">
                            <?= $grand_total['sakit'] ?>
                        </td>
                        <td class="border border-gray-300 px-3 py-2 text-center">
                            <?= $grand_total['cuti'] ?>
                        </td>
                        <td class="border border-gray-300 px-3 py-2 text-center">
                            <?= $grand_total['alpha'] ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Signature -->
        <div class="flex justify-end mt-16 print:mt-12 break-inside-avoid">
            <div class="text-center w-64">
                <p class="text-sm mb-20">Dicetak pada:
                    <?= date('d M Y') ?>
                </p>
                <p class="text-sm font-bold mt-2 underline decoration-gray-400">
                    <?= htmlspecialchars($principal_name) ?>
                </p>
                <p class="text-xs font-medium text-gray-500">NIY.
                    <?= htmlspecialchars($principal_niy) ?>
                </p>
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

    <script>
        <?php if (isset($_GET['autoprint'])): ?>
                window.onload = function () { window.print(); }
        <?php endif; ?>
    </script>
</body>

</html>
