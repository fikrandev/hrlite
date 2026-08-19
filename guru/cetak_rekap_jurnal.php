<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role('Guru');

// Get employee data
$employee = null;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT e.* FROM employees e 
        JOIN users u ON u.employee_id = e.id 
        WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $employee = $stmt->fetch();
}

if (!$employee) {
    die("Data pegawai tidak ditemukan.");
}

$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
    $start_date = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
    $end_date = date('Y-m-t');
}
if ($start_date > $end_date) {
    [$start_date, $end_date] = [$end_date, $start_date];
}

$unit = strtoupper($employee['employment_unit'] ?? 'SEKOLAH');
$yayasan_name = get_setting('school_name', APP_NAME);
$school_address = get_setting('school_address', 'Jl. Contoh Alamat Sekolah No. 1, Kota, Provinsi');
$logo = get_setting('school_logo', 'default_logo.png');

$kop_title = "SEKOLAH ISLAM TERPADU BINA INSAN PALU";

// Fetch journals
$stmt = $pdo->prepare("
    SELECT
        tj.journal_date,
        tj.status AS journal_status,
        tj.activity AS journal_activity,
        tj.created_at AS journal_time,
        COALESCE(ts.class_name, tj.class_name, '-') AS class_name,
        COALESCE(ts.activity, tj.subject, '-') AS schedule_activity,
        ts.start_time,
        ts.end_time,
        COALESCE(ts.hours_count, 1) AS hours_count,
        COALESCE(NULLIF(tj.duty_role_label, ''), ts.duty_role, 'PIC') AS effective_duty_role
    FROM teacher_journals tj
    LEFT JOIN teacher_schedules ts ON tj.schedule_id = ts.id
    WHERE tj.employee_id = ?
      AND tj.journal_date BETWEEN ? AND ?
    ORDER BY tj.journal_date ASC, (ts.start_time IS NULL) ASC, ts.start_time ASC, tj.created_at DESC
");
$stmt->execute([$employee['id'], $start_date, $end_date]);
$journals = $stmt->fetchAll();

$total_jam = 0;
foreach ($journals as $j) {
    if ($j['journal_status'] !== 'Off') {
        $total_jam += (int) $j['hours_count'];
    }
}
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
        
        .ttd-container { display: flex; justify-content: space-between; margin-top: 50px; font-size: 11pt; }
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
                <div style="font-size: 13pt; font-weight: bold; letter-spacing: 2px; margin-bottom: 5px;">UNIT: <?= htmlspecialchars($unit) ?></div>
                <div class="kop-address"><?= htmlspecialchars($school_address) ?></div>
            </div>
        </div>

        <div class="text-center mb-6">
            <h2 class="text-lg font-bold uppercase underline">Laporan Jurnal Mengajar Guru</h2>
        </div>

        <!-- Info Pegawai -->
        <table class="mb-4 text-[11pt]">
            <tr>
                <td class="w-32 font-bold">Nama Guru</td>
                <td class="w-4">:</td>
                <td><?= htmlspecialchars($employee['full_name']) ?></td>
            </tr>
            <tr>
                <td class="font-bold">Unit / Jabatan</td>
                <td>:</td>
                <td><?= htmlspecialchars($unit) ?> / Guru</td>
            </tr>
            <tr>
                <td class="font-bold">Periode</td>
                <td>:</td>
                <td><?= date('d/m/Y', strtotime($start_date)) ?> s.d <?= date('d/m/Y', strtotime($end_date)) ?></td>
            </tr>
        </table>

        <!-- Table Data -->
        <table class="table-data">
            <thead>
                <tr>
                    <th style="width: 30px;">No</th>
                    <th style="width: 80px;">Hari/Tanggal</th>
                    <th style="width: 80px;">Waktu</th>
                    <th style="width: 80px;">Kelas</th>
                    <th>Aktivitas/Mata Pelajaran</th>
                    <th>Uraian Jurnal</th>
                    <th style="width: 40px;">JP</th>
                    <th style="width: 80px;">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($journals)): ?>
                    <tr>
                        <td colspan="8" class="text-center italic py-4">Tidak ada data jurnal pada periode ini.</td>
                    </tr>
                <?php else: ?>
                    <?php 
                    $no = 1;
                    foreach ($journals as $row): 
                        $time_label = '-';
                        if (!empty($row['start_time']) && !empty($row['end_time'])) {
                            $time_label = date('H:i', strtotime($row['start_time'])) . ' - ' . date('H:i', strtotime($row['end_time']));
                        }
                    ?>
                        <tr>
                            <td class="text-center"><?= $no++ ?></td>
                            <td class="text-center">
                                <?= get_indo_day_name($row['journal_date']) ?>,<br>
                                <?= date('d/m/Y', strtotime($row['journal_date'])) ?>
                            </td>
                            <td class="text-center"><?= htmlspecialchars($time_label) ?></td>
                            <td class="text-center font-bold"><?= htmlspecialchars($row['class_name']) ?></td>
                            <td><?= htmlspecialchars($row['schedule_activity']) ?></td>
                            <td><?= nl2br(htmlspecialchars($row['journal_activity'])) ?></td>
                            <td class="text-center"><?= (int)$row['hours_count'] ?></td>
                            <td class="text-center">
                                <?php if ($row['journal_status'] === 'Off'): ?>
                                    <span style="color: red; font-weight: bold;">OFF</span>
                                <?php else: ?>
                                    <?= htmlspecialchars($row['effective_duty_role']) ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($journals)): ?>
            <tfoot>
                <tr>
                    <th colspan="6" class="text-right">Total Jam Pelajaran (JP) Terisi:</th>
                    <th class="text-center"><?= $total_jam ?></th>
                    <th></th>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>

        <!-- TTD -->
        <div class="ttd-container">
            <div class="ttd-box">
                <p>Mengetahui,</p>
                <p>Kepala Sekolah / Kurikulum</p>
                <div class="ttd-space"></div>
                <p class="font-bold underline">___________________________</p>
                <p>NIP/NIY: ........................</p>
            </div>
            <div class="ttd-box">
                <p>Palu, <?= date('d M Y') ?></p>
                <p>Guru Mata Pelajaran</p>
                <div class="ttd-space"></div>
                <p class="font-bold underline"><?= htmlspecialchars($employee['full_name']) ?></p>
                <p>NIY: <?= htmlspecialchars($employee['niy'] ?: '........................') ?></p>
            </div>
        </div>

    </div>

</body>
</html>
