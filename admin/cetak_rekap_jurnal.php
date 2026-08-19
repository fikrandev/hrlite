<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(array_values(array_unique(array_merge(admin_panel_roles(), ['Waka Kurikulum']))));

$start = $_GET['start'] ?? get_setting('journal_start_date', date('Y-m-01'));
$end = $_GET['end'] ?? get_setting('journal_end_date', date('Y-m-t'));
$jenjang = $_GET['jenjang'] ?? '';

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $start = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) $end = date('Y-m-t');
if ($start > $end) {
    [$start, $end] = [$end, $start];
}

$sql = "SELECT 
            e.full_name, 
            e.employment_unit,
            COALESCE(stats.pic, 0) as pic,
            COALESCE(stats.mengganti, 0) as mengganti,
            COALESCE(stats.mendampingi, 0) as mendampingi,
            COALESCE(stats.off, 0) as off
        FROM employees e
        LEFT JOIN (
            SELECT 
                tj.employee_id,
                SUM(CASE WHEN tj.status = 'Submitted' AND LOWER(tj.duty_role_label) LIKE '%pic%' THEN COALESCE(ts.hours_count, 1) ELSE 0 END) as pic,
                SUM(CASE WHEN tj.status = 'Submitted' AND (LOWER(tj.duty_role_label) LIKE '%ganti%' OR LOWER(tj.duty_role_label) LIKE '%sub%') THEN COALESCE(ts.hours_count, 1) ELSE 0 END) as mengganti,
                SUM(CASE WHEN tj.status = 'Submitted' AND LOWER(tj.duty_role_label) LIKE '%mendampingi%' THEN COALESCE(ts.hours_count, 1) ELSE 0 END) as mendampingi,
                SUM(CASE WHEN tj.status = 'Off' THEN COALESCE(ts.hours_count, 1) ELSE 0 END) as off
            FROM teacher_journals tj
            LEFT JOIN teacher_schedules ts ON tj.schedule_id = ts.id
            WHERE tj.journal_date BETWEEN ? AND ?
            GROUP BY tj.employee_id
        ) stats ON e.id = stats.employee_id
        WHERE e.employment_type = 'Guru'";
        
$params = [$start, $end];
if (!empty($jenjang)) {
    $sql .= " AND e.employment_unit = ?";
    $params[] = $jenjang;
}
$sql .= " ORDER BY e.full_name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rekap = $stmt->fetchAll();

$yayasan_name = get_setting('school_name', APP_NAME);
$school_address = get_setting('school_address', 'Jl. Contoh Alamat Sekolah No. 1, Kota, Provinsi');
$logo = get_setting('school_logo', 'default_logo.png');

$unit = strtoupper($jenjang);
$kop_title = "SEKOLAH ISLAM TERPADU BINA INSAN PALU";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Rekap Jurnal Guru</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            .no-print { display: none !important; }
            body { 
                background: white; 
                -webkit-print-color-adjust: exact; 
                print-color-adjust: exact;
                font-family: 'Times New Roman', Times, serif;
            }
            @page { margin: 1cm; size: A4 portrait; }
        }
        body { font-family: 'Times New Roman', Times, serif; background: #f3f4f6; color: #000; }
        .print-container { max-width: 210mm; min-height: 297mm; margin: 0 auto; background: white; padding: 15mm; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
        @media print {
            .print-container { box-shadow: none; padding: 0; margin: 0; max-width: 100%; }
            body { background: white; }
        }
        
        .kop-surat { border-bottom: 3px solid #000; padding-bottom: 10px; margin-bottom: 20px; position: relative; }
        .kop-surat::after { content: ''; display: block; border-bottom: 1px solid #000; margin-top: 2px; }
        .logo { width: 80px; height: auto; position: absolute; left: 0; top: 0; }
        .kop-text { text-align: center; margin-left: 90px; }
        .kop-yayasan { font-size: 14pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        .kop-title { font-size: 18pt; font-weight: bold; text-transform: uppercase; margin: 5px 0; letter-spacing: 1px; }
        .kop-address { font-size: 10pt; font-style: italic; }
        
        .table-data { width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 10pt; }
        .table-data th, .table-data td { border: 1px solid #000; padding: 6px; }
        .table-data th { background-color: #f3f4f6; font-weight: bold; text-align: center; }
        
        .ttd-container { display: flex; justify-content: flex-end; margin-top: 50px; font-size: 11pt; }
        .ttd-box { text-align: center; width: 250px; }
        .ttd-space { height: 80px; }
    </style>
</head>
<body onload="window.print()">

    <!-- Print Button for Desktop View -->
    <div class="no-print text-center py-4 bg-gray-800 sticky top-0 z-50 shadow-md">
        <button onclick="window.print()" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-6 rounded shadow">
            Cetak / Simpan PDF
        </button>
        <button onclick="window.close()" class="bg-gray-600 hover:bg-gray-700 text-white font-bold py-2 px-6 rounded shadow ml-2">
            Tutup
        </button>
    </div>

    <div class="print-container">
        
        <!-- KOP SURAT -->
        <div class="kop-surat flex items-center justify-center">
            <img src="<?= APP_URL ?>/assets/img/<?= htmlspecialchars($logo) ?>" alt="Logo" class="logo">
            <div class="kop-text">
                <div class="kop-yayasan">YAYASAN <?= htmlspecialchars(strtoupper($yayasan_name)) ?></div>
                <div class="kop-title"><?= htmlspecialchars($kop_title) ?></div>
                <?php if (!empty($unit)): ?>
                <div style="font-size: 13pt; font-weight: bold; letter-spacing: 2px; margin-bottom: 5px;">UNIT: <?= htmlspecialchars($unit) ?></div>
                <?php endif; ?>
                <div class="kop-address"><?= htmlspecialchars($school_address) ?></div>
            </div>
        </div>

        <div class="text-center mb-6">
            <h2 class="text-lg font-bold uppercase underline">Rekapitulasi Kinerja Jurnal Guru</h2>
        </div>

        <!-- Info Rekap -->
        <table class="mb-4 text-[11pt]">
            <?php if (!empty($jenjang)): ?>
            <tr>
                <td class="w-32 font-bold">Jenjang / Unit</td>
                <td class="w-4">:</td>
                <td><?= htmlspecialchars($jenjang) ?></td>
            </tr>
            <?php endif; ?>
            <tr>
                <td class="font-bold">Periode</td>
                <td>:</td>
                <td><?= date('d/m/Y', strtotime($start)) ?> s.d <?= date('d/m/Y', strtotime($end)) ?></td>
            </tr>
        </table>

        <!-- Table Data -->
        <table class="table-data">
            <thead>
                <tr>
                    <th style="width: 40px;">No</th>
                    <th>Nama Guru</th>
                    <?php if (empty($jenjang)): ?>
                        <th style="width: 80px;">Unit</th>
                    <?php endif; ?>
                    <th style="width: 80px;">PIC</th>
                    <th style="width: 80px;">Mengganti</th>
                    <th style="width: 90px;">Mendampingi</th>
                    <th style="width: 80px;">OFF</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rekap)): ?>
                    <tr>
                        <td colspan="<?= empty($jenjang) ? 7 : 6 ?>" class="text-center italic py-4">Tidak ada data rekap pada periode ini.</td>
                    </tr>
                <?php else: ?>
                    <?php 
                    $no = 1;
                    $sum_pic = 0; $sum_mengganti = 0; $sum_mendampingi = 0; $sum_off = 0;
                    foreach ($rekap as $row): 
                        $sum_pic += $row['pic'];
                        $sum_mengganti += $row['mengganti'];
                        $sum_mendampingi += $row['mendampingi'];
                        $sum_off += $row['off'];
                    ?>
                        <tr>
                            <td class="text-center"><?= $no++ ?></td>
                            <td><?= htmlspecialchars($row['full_name']) ?></td>
                            <?php if (empty($jenjang)): ?>
                                <td class="text-center"><?= htmlspecialchars($row['employment_unit'] ?: '-') ?></td>
                            <?php endif; ?>
                            <td class="text-center"><?= (int)$row['pic'] ?></td>
                            <td class="text-center"><?= (int)$row['mengganti'] ?></td>
                            <td class="text-center"><?= (int)$row['mendampingi'] ?></td>
                            <td class="text-center"><?= (int)$row['off'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($rekap)): ?>
            <tfoot>
                <tr>
                    <th colspan="<?= empty($jenjang) ? 3 : 2 ?>" class="text-right">Total:</th>
                    <th class="text-center"><?= $sum_pic ?></th>
                    <th class="text-center"><?= $sum_mengganti ?></th>
                    <th class="text-center"><?= $sum_mendampingi ?></th>
                    <th class="text-center"><?= $sum_off ?></th>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>

        <!-- TTD -->
        <div class="ttd-container">
            <div class="ttd-box">
                <p>Palu, <?= date('d M Y') ?></p>
                <p>Mengetahui,</p>
                <p>Kepala Sekolah / Kurikulum</p>
                <div class="ttd-space"></div>
                <p class="font-bold underline">___________________________</p>
                <p>NIP/NIY: ........................</p>
            </div>
        </div>

    </div>

</body>
</html>
