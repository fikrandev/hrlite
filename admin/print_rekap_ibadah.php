<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(array_values(array_unique(array_merge(admin_panel_roles(), ['Waka Kurikulum']))));
check_permission('ibadah_guru', 'view');
ensure_ibadah_reports_table();

require_once __DIR__ . '/ibadah_rekap_data.php';

$f = ibadah_rekap_filters($_GET);
[$rows, $totals] = ibadah_rekap_load($pdo, $f);

$yayasan_name = get_setting('school_name', APP_NAME);
$school_address = get_setting('school_address', '');
$logo = get_setting('school_logo', 'default_logo.png');
$kop_title = 'SEKOLAH ISLAM TERPADU BINA INSAN PALU';

// Penandatangan
$sql_principal = "SELECT full_name, name_with_title, niy FROM employees WHERE position LIKE '%Kepala Sekolah%' AND status = 'Aktif'";
$params_principal = [];
if ($f['unit'] !== '') {
    $sql_principal .= " AND employment_unit = ?";
    $params_principal[] = $f['unit'];
}
$sql_principal .= " LIMIT 1";
$stmt_p = $pdo->prepare($sql_principal);
$stmt_p->execute($params_principal);
$principal = $stmt_p->fetch();
$principal_name = !empty($principal['name_with_title']) ? $principal['name_with_title'] : ($principal['full_name'] ?? '.........................');
$principal_niy = $principal['niy'] ?? '-';

$print_colors = ['emerald' => '#059669', 'blue' => '#2563eb', 'amber' => '#d97706', 'rose' => '#e11d48'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Tilawah - <?= htmlspecialchars(ibadah_jenis_label($f['jenis'])) ?> - <?= htmlspecialchars($f['start']) ?> sd <?= htmlspecialchars($f['end']) ?></title>
    <style>
        @page { size: A4 landscape; margin: 1cm; }
        * { box-sizing: border-box; }
        body { font-family: 'Times New Roman', Times, serif; background: #f3f4f6; color: #000; margin: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .toolbar { text-align: center; padding: 12px; background: #1f2937; position: sticky; top: 0; z-index: 10; }
        .toolbar button { font-family: sans-serif; font-weight: bold; border: 0; border-radius: 6px; padding: 8px 20px; color: #fff; cursor: pointer; margin: 0 4px; }
        .page { width: 297mm; min-height: 210mm; margin: 16px auto; background: #fff; padding: 12mm 14mm; box-shadow: 0 0 10px rgba(0,0,0,.1); }
        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .page { width: auto; min-height: auto; margin: 0; padding: 0; box-shadow: none; }
        }
        .kop { display: flex; align-items: center; border-bottom: 3px solid #000; padding-bottom: 8px; position: relative; }
        .kop::after { content: ''; position: absolute; left: 0; right: 0; bottom: -6px; border-bottom: 1px solid #000; }
        .kop img { width: 70px; height: auto; }
        .kop-text { flex: 1; text-align: center; padding-right: 70px; }
        .kop-yayasan { font-size: 13pt; font-weight: bold; text-transform: uppercase; }
        .kop-title { font-size: 16pt; font-weight: bold; text-transform: uppercase; margin: 2px 0; }
        .kop-address { font-size: 9.5pt; font-style: italic; }
        h2.title { text-align: center; font-size: 13pt; text-transform: uppercase; text-decoration: underline; margin: 22px 0 10px; }
        .info { font-size: 10.5pt; margin-bottom: 10px; display: flex; justify-content: space-between; gap: 16px; }
        .info table td { padding: 1px 4px; vertical-align: top; }
        .summary { display: flex; gap: 8px; margin-bottom: 10px; }
        .summary div { flex: 1; border: 1px solid #000; padding: 6px; text-align: center; font-size: 9pt; }
        .summary b { display: block; font-size: 14pt; }
        table.data { width: 100%; border-collapse: collapse; font-size: 9.5pt; }
        table.data th, table.data td { border: 1px solid #000; padding: 4px 5px; }
        table.data th { background: #e5e7eb; text-align: center; }
        table.data thead { display: table-header-group; }
        table.data tr { page-break-inside: avoid; }
        .c { text-align: center; }
        .bar { height: 9px; background: #e5e7eb; border: 1px solid #9ca3af; border-radius: 2px; overflow: hidden; }
        .bar span { display: block; height: 100%; }
        .ttd { display: flex; justify-content: flex-end; margin-top: 28px; font-size: 10.5pt; page-break-inside: avoid; }
        .ttd div { text-align: center; width: 260px; }
        .note { font-size: 8.5pt; margin-top: 6px; font-style: italic; }
    </style>
</head>
<body>
    <div class="toolbar">
        <button onclick="window.print()" style="background:#2563eb">Cetak / Simpan PDF</button>
        <button onclick="window.close()" style="background:#4b5563">Tutup</button>
    </div>

    <div class="page">
        <div class="kop">
            <img src="<?= APP_URL ?>/assets/img/<?= htmlspecialchars($logo) ?>" alt="Logo">
            <div class="kop-text">
                <div class="kop-yayasan">YAYASAN <?= htmlspecialchars(strtoupper($yayasan_name)) ?></div>
                <div class="kop-title"><?= htmlspecialchars($kop_title) ?></div>
                <?php if ($school_address !== ''): ?>
                    <div class="kop-address"><?= htmlspecialchars($school_address) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <h2 class="title">Laporan Rekapitulasi Tilawah <?= htmlspecialchars(ibadah_jenis_label($f['jenis'])) ?></h2>

        <div class="info">
            <table>
                <tr><td><b>Periode</b></td><td>:</td><td><?= htmlspecialchars(format_date_indo($f['start'])) ?> s/d <?= htmlspecialchars(format_date_indo($f['end'])) ?></td></tr>
                <tr><td><b>Total Hari</b></td><td>:</td><td><?= (int) $f['total_days'] ?> hari</td></tr>
            </table>
            <table>
                <tr><td><b>Jenis Pegawai</b></td><td>:</td><td><?= htmlspecialchars(ibadah_jenis_label($f['jenis'])) ?></td></tr>
                <tr><td><b>Unit</b></td><td>:</td><td><?= $f['unit'] !== '' ? htmlspecialchars($f['unit']) : 'Semua Unit' ?></td></tr>
            </table>
        </div>

        <div class="summary">
            <div><b><?= (int) $totals['employees'] ?></b>Jumlah Pegawai</div>
            <div><b><?= number_format($totals['avg_percent'], 1, ',', '.') ?>%</b>Rata-rata Presentase</div>
            <div><b><?= (int) $totals['tilawah'] ?></b>Total Hari Tilawah</div>
            <div><b><?= (int) $totals['tilawah_pages'] ?></b>Total Halaman</div>
            <?php foreach ($totals['predikat'] as $pk => $pv): ?>
                <div><b><?= (int) $pv ?></b><?= $pk ?></div>
            <?php endforeach; ?>
        </div>

        <table class="data">
            <thead>
                <tr>
                    <th style="width:32px">No</th>
                    <th>Nama</th>
                    <th style="width:90px">Jenis</th>
                    <th style="width:70px">Unit</th>
                    <th style="width:70px">Hari Tilawah</th>
                    <th style="width:60px">Total Hari</th>
                    <th style="width:150px">Presentase</th>
                    <th style="width:65px">Total Halaman</th>
                    <th style="width:70px">Rata-rata Hal/Hari</th>
                    <th style="width:80px">Predikat</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="10" class="c" style="padding:16px;font-style:italic">Tidak ada data pada filter ini.</td></tr>
                <?php else: $no = 1; foreach ($rows as $r): ?>
                    <tr>
                        <td class="c"><?= $no++ ?></td>
                        <td><?= htmlspecialchars((string) $r['full_name']) ?></td>
                        <td class="c"><?= $r['is_guru'] ? 'Guru' : htmlspecialchars((string) ($r['employment_type'] ?: 'Pegawai')) ?></td>
                        <td class="c"><?= htmlspecialchars((string) ($r['employment_unit'] ?: '-')) ?></td>
                        <td class="c"><?= (int) $r['tilawah_days'] ?></td>
                        <td class="c"><?= (int) $f['total_days'] ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:6px">
                                <div class="bar" style="flex:1"><span style="width:<?= (float) $r['tilawah_percent'] ?>%;background:<?= $print_colors[$r['predikat_color']] ?>"></span></div>
                                <b style="width:44px;text-align:right"><?= number_format($r['tilawah_percent'], 1, ',', '.') ?>%</b>
                            </div>
                        </td>
                        <td class="c"><?= (int) $r['tilawah_pages_total'] ?></td>
                        <td class="c"><?= number_format($r['tilawah_avg_pages'], 1, ',', '.') ?></td>
                        <td class="c" style="color:<?= $print_colors[$r['predikat_color']] ?>;font-weight:bold"><?= $r['predikat'] ?></td>
                    </tr>
                <?php endforeach; ?>
                    <tr style="font-weight:bold;background:#f3f4f6">
                        <td colspan="4" class="c">TOTAL / RATA-RATA</td>
                        <td class="c"><?= (int) $totals['tilawah'] ?></td>
                        <td class="c"><?= (int) $f['total_days'] ?></td>
                        <td class="c"><?= number_format($totals['avg_percent'], 1, ',', '.') ?>%</td>
                        <td class="c"><?= (int) $totals['tilawah_pages'] ?></td>
                        <td class="c"><?= $totals['tilawah'] > 0 ? number_format($totals['tilawah_pages'] / $totals['tilawah'], 1, ',', '.') : '0' ?></td>
                        <td class="c"><?= ibadah_tilawah_predikat((float) $totals['avg_percent'])[0] ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        <p class="note">Presentase = jumlah hari tilawah ÷ total hari periode × 100%. Predikat: Sangat Baik ≥ 80%, Baik 60–79%, Cukup 40–59%, Kurang &lt; 40%.</p>

        <div class="ttd">
            <div>
                <p>Palu, <?= htmlspecialchars(format_date_indo(date('Y-m-d'))) ?></p>
                <p>Kepala Sekolah</p>
                <div style="height:65px"></div>
                <p style="font-weight:bold;text-decoration:underline;margin:0"><?= htmlspecialchars($principal_name) ?></p>
                <p style="margin:0">NIY. <?= htmlspecialchars($principal_niy) ?></p>
            </div>
        </div>
    </div>

    <script>
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });
    </script>
</body>
</html>
