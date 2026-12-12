<?php
$page_title = 'Rekap Ibadah Guru & Pegawai';
$active_menu = 'ibadah_guru';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(array_values(array_unique(array_merge(admin_panel_roles(), ['Waka Kurikulum']))));
check_permission('ibadah_guru', 'view');
ensure_ibadah_reports_table();

require_once __DIR__ . '/ibadah_rekap_data.php';

$f = ibadah_rekap_filters($_GET);
[$ibadah_recap_rows, $ibadah_totals] = ibadah_rekap_load($pdo, $f);
$unit_options = ibadah_unit_options($pdo);

$print_query = http_build_query([
    'ibadah_start' => $f['start'],
    'ibadah_end' => $f['end'],
    'jenis' => $f['jenis'],
    'unit' => $f['unit'],
]);

$color_map = [
    'emerald' => ['bar' => 'bg-emerald-500', 'badge' => 'bg-emerald-50 text-emerald-600'],
    'blue' => ['bar' => 'bg-blue-500', 'badge' => 'bg-blue-50 text-blue-600'],
    'amber' => ['bar' => 'bg-amber-500', 'badge' => 'bg-amber-50 text-amber-600'],
    'rose' => ['bar' => 'bg-rose-500', 'badge' => 'bg-rose-50 text-rose-600'],
];

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">Rekap Ibadah Guru &amp; Pegawai</h1>
            <p class="text-gray-500 font-medium mt-1">Monitoring Tilawah, Sholat, dan Qiyamul Lail Guru serta Pegawai Yayasan.</p>
        </div>
        <a href="<?= APP_URL ?>/admin/print_rekap_ibadah.php?<?= htmlspecialchars($print_query) ?>" target="_blank"
            class="px-6 py-3 rounded-xl bg-rose-600 text-white text-sm font-black uppercase tracking-wider hover:bg-rose-700 transition-all shadow-lg shadow-rose-200 flex items-center gap-2">
            <i class="fas fa-file-pdf"></i> Cetak PDF (Landscape)
        </a>
    </div>

    <!-- Filter -->
    <form method="GET" class="bg-white rounded-[2rem] p-6 shadow-sm border border-gray-100 grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
        <div>
            <label class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2">Tanggal Mulai</label>
            <input type="date" name="ibadah_start" value="<?= htmlspecialchars($f['start']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-gray-200 text-sm font-bold text-gray-700 outline-none focus:ring-2 focus:ring-blue-500/20">
        </div>
        <div>
            <label class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2">Tanggal Selesai</label>
            <input type="date" name="ibadah_end" value="<?= htmlspecialchars($f['end']) ?>" class="w-full px-4 py-2.5 rounded-xl border border-gray-200 text-sm font-bold text-gray-700 outline-none focus:ring-2 focus:ring-blue-500/20">
        </div>
        <div>
            <label class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2">Jenis Pegawai</label>
            <select name="jenis" class="w-full px-4 py-2.5 rounded-xl border border-gray-200 text-sm font-bold text-gray-700 outline-none focus:ring-2 focus:ring-blue-500/20">
                <option value="" <?= $f['jenis'] === '' ? 'selected' : '' ?>>Semua</option>
                <option value="guru" <?= $f['jenis'] === 'guru' ? 'selected' : '' ?>>Guru</option>
                <option value="yayasan" <?= $f['jenis'] === 'yayasan' ? 'selected' : '' ?>>Pegawai Yayasan (Non Guru)</option>
            </select>
        </div>
        <div>
            <label class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2">Unit</label>
            <select name="unit" class="w-full px-4 py-2.5 rounded-xl border border-gray-200 text-sm font-bold text-gray-700 outline-none focus:ring-2 focus:ring-blue-500/20">
                <option value="">Semua Unit</option>
                <?php foreach ($unit_options as $u): ?>
                    <option value="<?= htmlspecialchars($u) ?>" <?= $f['unit'] === $u ? 'selected' : '' ?>><?= htmlspecialchars($u) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="px-6 py-2.5 rounded-xl bg-gray-800 text-white text-sm font-black uppercase tracking-wider hover:bg-black transition-all shadow-lg shadow-gray-200">
            <i class="fas fa-filter mr-1"></i> Filter Data
        </button>
    </form>

    <!-- Quick Stats -->
    <div class="grid grid-cols-2 md:grid-cols-6 gap-4">
        <?php
        $cards = [
            ['Pegawai', $ibadah_totals['employees'], 'fa-users', 'gray'],
            ['Tilawah', $ibadah_totals['tilawah'], 'fa-book-quran', 'emerald'],
            ['Sholat', $ibadah_totals['sholat'], 'fa-person-praying', 'blue'],
            ['Qiyamul', $ibadah_totals['qiyamul'], 'fa-moon', 'indigo'],
            ['Halaman', $ibadah_totals['tilawah_pages'], 'fa-file-lines', 'orange'],
            ['Rakaat', $ibadah_totals['qiyamul_rakaat'], 'fa-list-ol', 'rose'],
        ];
        foreach ($cards as [$label, $val, $icon, $c]): ?>
            <div class="bg-white rounded-[2rem] p-5 shadow-sm border border-gray-100 flex flex-col items-center text-center">
                <div class="w-11 h-11 rounded-2xl bg-<?= $c ?>-50 text-<?= $c ?>-500 flex items-center justify-center text-lg mb-3">
                    <i class="fas <?= $icon ?>"></i>
                </div>
                <p class="text-[0.6rem] font-black text-gray-400 uppercase tracking-widest leading-none mb-2"><?= $label ?></p>
                <p class="text-2xl font-black text-gray-800 leading-none"><?= (int) $val ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Presentase Tilawah -->
    <div class="bg-gradient-to-br from-emerald-600 to-teal-700 rounded-[2rem] p-6 md:p-8 text-white shadow-xl">
        <div class="flex flex-col md:flex-row md:items-center gap-6">
            <div class="flex-1">
                <p class="text-xs font-black uppercase tracking-widest text-emerald-100">Presentase Tilawah</p>
                <h2 class="text-4xl font-black mt-1"><?= number_format($ibadah_totals['avg_percent'], 1, ',', '.') ?>%</h2>
                <p class="text-sm text-emerald-100 mt-2">
                    Rata-rata kehadiran tilawah per pegawai dari total
                    <b><?= (int) $f['total_days'] ?> hari</b>
                    (<?= htmlspecialchars(format_date_indo($f['start'])) ?> s/d <?= htmlspecialchars(format_date_indo($f['end'])) ?>)
                    &middot; <?= htmlspecialchars(ibadah_jenis_label($f['jenis'])) ?><?= $f['unit'] !== '' ? ' &middot; Unit ' . htmlspecialchars($f['unit']) : '' ?>
                </p>
                <div class="w-full h-3 bg-white/20 rounded-full mt-4 overflow-hidden">
                    <div class="h-full bg-white rounded-full" style="width: <?= min(100, (float) $ibadah_totals['avg_percent']) ?>%"></div>
                </div>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 md:w-[28rem]">
                <?php foreach ($ibadah_totals['predikat'] as $pk => $pv): ?>
                    <div class="bg-white/10 rounded-2xl p-3 text-center">
                        <p class="text-2xl font-black"><?= (int) $pv ?></p>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-100"><?= $pk ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <p class="text-[10px] text-emerald-100 mt-4">Predikat: Sangat Baik ≥ 80% &middot; Baik 60–79% &middot; Cukup 40–59% &middot; Kurang &lt; 40%</p>
    </div>

    <div class="bg-white rounded-[2.5rem] shadow-xl border border-gray-100 overflow-hidden">
        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
            <h2 class="text-lg font-black text-gray-800 tracking-tight uppercase">Data Rekapitulasi</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-gray-50 border-b text-[10px] text-gray-400 font-black uppercase tracking-widest">
                    <tr>
                        <th class="px-6 py-5">Nama</th>
                        <th class="px-4 py-5">Jenis</th>
                        <th class="px-4 py-5">Unit</th>
                        <th class="px-4 py-5 text-center">Tilawah (Hari)</th>
                        <th class="px-4 py-5 min-w-[180px]">Presentase Tilawah</th>
                        <th class="px-4 py-5 text-center">Halaman</th>
                        <th class="px-4 py-5 text-center">Sholat</th>
                        <th class="px-4 py-5 text-center">Qiyamul</th>
                        <th class="px-4 py-5 text-center">Rakaat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php if (empty($ibadah_recap_rows)): ?>
                        <tr>
                            <td colspan="9" class="px-8 py-12 text-center text-sm font-semibold text-gray-400 italic">Belum ada data rekap ibadah untuk filter ini.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($ibadah_recap_rows as $row):
                            $cm = $color_map[$row['predikat_color']]; ?>
                            <tr class="hover:bg-gray-50/70 group transition-all duration-300">
                                <td class="px-6 py-4 font-bold text-sm text-gray-800 group-hover:text-blue-600 transition-colors"><?= htmlspecialchars((string) ($row['full_name'] ?? '-')) ?></td>
                                <td class="px-4 py-4">
                                    <span class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider <?= $row['is_guru'] ? 'bg-sky-50 text-sky-600' : 'bg-purple-50 text-purple-600' ?>">
                                        <?= $row['is_guru'] ? 'Guru' : htmlspecialchars((string) ($row['employment_type'] ?: 'Pegawai')) ?>
                                    </span>
                                </td>
                                <td class="px-4 py-4 text-xs font-black text-gray-400 uppercase tracking-widest"><?= htmlspecialchars((string) ($row['employment_unit'] ?: '-')) ?></td>
                                <td class="px-4 py-4 text-center">
                                    <span class="font-black text-sm text-gray-700"><?= (int) $row['tilawah_days'] ?></span>
                                    <span class="text-xs text-gray-400">/ <?= (int) $f['total_days'] ?></span>
                                </td>
                                <td class="px-4 py-4">
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                                            <div class="h-full <?= $cm['bar'] ?> rounded-full" style="width: <?= (float) $row['tilawah_percent'] ?>%"></div>
                                        </div>
                                        <span class="text-xs font-black text-gray-700 w-12 text-right"><?= number_format($row['tilawah_percent'], 1, ',', '.') ?>%</span>
                                    </div>
                                    <span class="inline-block mt-1 px-2 py-0.5 rounded text-[9px] font-black uppercase <?= $cm['badge'] ?>"><?= $row['predikat'] ?></span>
                                </td>
                                <td class="px-4 py-4 text-center font-black text-sm text-gray-700"><?= (int) $row['tilawah_pages_total'] ?></td>
                                <td class="px-4 py-4 text-center">
                                    <span class="px-3 py-1 rounded-lg <?= $row['sholat_count'] > 0 ? 'bg-blue-50 text-blue-600' : 'bg-gray-50 text-gray-300' ?> font-black text-xs"><?= (int) $row['sholat_count'] ?></span>
                                </td>
                                <td class="px-4 py-4 text-center">
                                    <span class="px-3 py-1 rounded-lg <?= $row['qiyamul_count'] > 0 ? 'bg-indigo-50 text-indigo-600' : 'bg-gray-50 text-gray-300' ?> font-black text-xs"><?= (int) $row['qiyamul_count'] ?></span>
                                </td>
                                <td class="px-4 py-4 text-center font-black text-sm text-gray-700"><?= (int) $row['qiyamul_rakaat_total'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
