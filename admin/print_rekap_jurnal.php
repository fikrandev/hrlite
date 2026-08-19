<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(array_values(array_unique(array_merge(admin_panel_roles(), ['Waka Kurikulum']))));
check_permission('journal_guru', 'view');

$start_date = $_GET['start_date'] ?? date('Y-01-01');
$end_date = $_GET['end_date'] ?? date('Y-12-31');
$unit_filter = $_GET['unit'] ?? '';

// Format Dates for Header
$start_indo = format_date_indo($start_date); // Requires functions.php update
$end_indo = format_date_indo($end_date);

// Params
$params = [$start_date, $end_date, $start_date, $end_date, $start_date, $end_date];

// Query
$sql = "SELECT e.id, e.full_name, e.employment_type, e.employment_unit,
        (SELECT COUNT(*) FROM teacher_journals tj 
            JOIN teacher_schedules ts ON tj.schedule_id = ts.id 
            WHERE ts.employee_id = e.id 
            AND tj.journal_date BETWEEN ? AND ? 
            AND tj.status = 'Submitted' 
            AND ts.duty_role = 'PIC') as count_pic,
        (SELECT COUNT(*) FROM teacher_journals tj 
            JOIN teacher_schedules ts ON tj.schedule_id = ts.id 
            WHERE ts.employee_id = e.id 
            AND tj.journal_date BETWEEN ? AND ? 
            AND tj.status = 'Submitted' 
            AND ts.duty_role = 'Mendampingi') as count_mendampingi,
        (SELECT COUNT(*) FROM teacher_journals tj 
            JOIN teacher_schedules ts ON tj.schedule_id = ts.id 
            WHERE ts.employee_id = e.id 
            AND tj.journal_date BETWEEN ? AND ? 
            AND tj.status = 'Off') as count_off
        FROM employees e 
        WHERE e.employment_type = 'Guru'";

if (!empty($unit_filter)) {
    $sql .= " AND e.employment_unit = ?";
    $params[] = $unit_filter;
}

$sql .= " ORDER BY e.full_name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rekap = $stmt->fetchAll();

// Fetch Principal (Kepala Sekolah)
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
    <title>Cetak Rekap Jurnal</title>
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

    <div class="max-w-4xl mx-auto bg-white p-8 shadow-sm print:shadow-none print:p-0">

        <!-- Header -->
        <div class="text-center border-b-2 border-gray-800 pb-6 mb-8">
            <h1 class="text-2xl font-black uppercase tracking-widest text-gray-900 mb-1">
                <?= htmlspecialchars($school_name) ?>
            </h1>
            <h2 class="text-lg font-bold text-gray-700 uppercase mb-2">Laporan Rekapitulasi Jurnal Mengajar</h2>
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
                    <th class="border border-gray-300 px-4 py-2 w-12 text-center">No</th>
                    <th class="border border-gray-300 px-4 py-2 text-left">Nama Guru</th>
                    <th class="border border-gray-300 px-4 py-2 text-center">Unit</th>
                    <th class="border border-gray-300 px-4 py-2 text-center w-24">PIC</th>
                    <th class="border border-gray-300 px-4 py-2 text-center w-24">Mendampingi</th>
                    <th class="border border-gray-300 px-4 py-2 text-center w-24">OFF</th>
                    <th class="border border-gray-300 px-4 py-2 text-center w-24">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rekap)): ?>
                    <tr>
                        <td colspan="7" class="border border-gray-300 px-4 py-8 text-center text-gray-500 italic">Tidak ada
                            data ditemukan.</td>
                    </tr>
                <?php else: ?>
                    <?php
                    $no = 1;
                    foreach ($rekap as $r):
                        $total = $r['count_pic'] + $r['count_mendampingi'] + $r['count_off'];
                        ?>
                        <tr class="odd:bg-white even:bg-gray-50 print:bg-transparent">
                            <td class="border border-gray-300 px-4 py-2 text-center">
                                <?= $no++ ?>
                            </td>
                            <td class="border border-gray-300 px-4 py-2 font-semibold">
                                <?= htmlspecialchars($r['full_name']) ?>
                            </td>
                            <td class="border border-gray-300 px-4 py-2 text-center">
                                <?= htmlspecialchars($r['employment_unit']) ?>
                            </td>
                            <td class="border border-gray-300 px-4 py-2 text-center">
                                <?= $r['count_pic'] ?>
                            </td>
                            <td class="border border-gray-300 px-4 py-2 text-center">
                                <?= $r['count_mendampingi'] ?>
                            </td>
                            <td class="border border-gray-300 px-4 py-2 text-center">
                                <?= $r['count_off'] ?>
                            </td>
                            <td class="border border-gray-300 px-4 py-2 text-center font-bold bg-gray-50">
                                <?= $total ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Signature -->
        <div class="flex justify-end mt-16 print:mt-12 break-inside-avoid">
            <div class="text-center w-64">
                <p class="text-sm mb-20">Dicetak pada:
                    <?= date('d M Y') ?>
                </p>
                <p class="text-sm font-bold mt-2 underline decoration-gray-400"><?= htmlspecialchars($principal_name) ?>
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

    <script>
        // Auto print on load if req uested 
        <?php if (isset($_GET['autoprint'])): ?>
            window.onload = function () { window.print(); }
        <?php endif; ?>
    </script>
</body>

</html>
