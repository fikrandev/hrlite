<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('persuratan', 'view');

$unit = $_GET['unit'] ?? '';
$startDate = $_GET['start_date'] ?? get_setting('journal_start_date', date('Y-m-01'));
$endDate = $_GET['end_date'] ?? get_setting('journal_end_date', date('Y-m-t'));

// Build Query
$sql = "SELECT sm.*, e.full_name as penerima_nama 
        FROM surat_masuk sm 
        LEFT JOIN employees e ON sm.ditujukan_kepada = e.id 
        WHERE sm.tgl_masuk BETWEEN ? AND ?";
$params = [$startDate, $endDate];

if (!empty($unit)) {
    $sql .= " AND sm.unit_tujuan = ?";
    $params[] = $unit;
}

$sql .= " ORDER BY sm.tgl_masuk ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Surat Masuk</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            .no-print {
                display: none;
            }

            body {
                background: white;
                -webkit-print-color-adjust: exact;
            }
        }

        body {
            font-family: 'Times New Roman', Times, serif;
        }
    </style>
</head>

<body class="bg-white text-black p-8" onload="window.print()">

    <!-- Header Laporan -->
    <div class="text-center mb-8 border-b-2 border-gray-800 pb-4">
        <h1 class="text-2xl font-bold uppercase tracking-widest mb-2">Laporan Surat Masuk</h1>
        <p class="text-sm font-semibold">
            Periode:
            <?= date('d M Y', strtotime($startDate)) ?> -
            <?= date('d M Y', strtotime($endDate)) ?>
        </p>
        <?php if ($unit): ?>
            <p class="text-sm font-semibold mt-1">Unit:
                <?= htmlspecialchars($unit) ?>
            </p>
        <?php endif; ?>
    </div>

    <!-- Tabel Data -->
    <div class="w-full">
        <table class="w-full text-xs border-collapse border border-black">
            <thead>
                <tr class="uppercase tracking-wider">
                    <th class="border border-black px-3 py-2 text-center w-10">No</th>
                    <th class="border border-black px-3 py-2 text-left">Tgl Masuk</th>
                    <th class="border border-black px-3 py-2 text-left">No. Surat</th>
                    <th class="border border-black px-3 py-2 text-left">Pengirim / Instansi</th>
                    <th class="border border-black px-3 py-2 text-left">Perihal</th>
                    <th class="border border-black px-3 py-2 text-center">Unit</th>
                    <th class="border border-black px-3 py-2 text-left">Penerima</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($data)): ?>
                    <tr>
                        <td colspan="7" class="border border-black px-4 py-8 text-center italic">
                            Tidak ada data surat masuk pada periode ini.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($data as $index => $row): ?>
                        <tr>
                            <td class="border border-black px-3 py-2 text-center">
                                <?= $index + 1 ?>
                            </td>
                            <td class="border border-black px-3 py-2 whitespace-nowrap">
                                <?= date('d/m/Y', strtotime($row['tgl_masuk'])) ?>
                            </td>
                            <td class="border border-black px-3 py-2 font-bold">
                                <?= htmlspecialchars($row['no_surat']) ?>
                            </td>
                            <td class="border border-black px-3 py-2">
                                <div class="font-bold">
                                    <?= htmlspecialchars($row['asal_instansi']) ?>
                                </div>
                                <div class="text-[10px]">
                                    <?= htmlspecialchars($row['kontak_pengirim']) ?>
                                </div>
                            </td>
                            <td class="border border-black px-3 py-2">
                                <?= htmlspecialchars($row['perihal']) ?>
                            </td>
                            <td class="border border-black px-3 py-2 text-center text-[10px] font-bold uppercase">
                                <?= htmlspecialchars($row['unit_tujuan']) ?>
                            </td>
                            <td class="border border-black px-3 py-2">
                                <?= htmlspecialchars($row['penerima_nama']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Tanda Tangan (Opsional) -->
    <div class="mt-12 flex justify-end no-print">
        <button onclick="window.print()"
            class="bg-blue-600 text-white px-6 py-2 rounded-lg font-bold shadow-lg hover:bg-blue-700 transition">
            <i class="fas fa-print mr-2"></i> Cetak Lagi
        </button>
    </div>

</body>

</html>
