<?php
$page_title = 'Rekap Ibadah Guru';
$active_menu = 'ibadah_guru';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(array_values(array_unique(array_merge(admin_panel_roles(), ['Waka Kurikulum']))));
check_permission('ibadah_guru', 'view');
ensure_ibadah_reports_table();

// Rekap ibadah guru
$ibadah_start_date = trim((string) ($_GET['ibadah_start'] ?? date('Y-m-01')));
$ibadah_end_date = trim((string) ($_GET['ibadah_end'] ?? date('Y-m-t')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ibadah_start_date)) {
    $ibadah_start_date = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ibadah_end_date)) {
    $ibadah_end_date = date('Y-m-t');
}
if ($ibadah_start_date > $ibadah_end_date) {
    [$ibadah_start_date, $ibadah_end_date] = [$ibadah_end_date, $ibadah_start_date];
}

$scope = build_employee_scope_sql('e.employment_unit');

$stmtIbadahRecap = $pdo->prepare("
    SELECT
        e.id AS employee_id,
        e.full_name,
        e.employment_unit,
        COALESCE(SUM(CASE WHEN ir.report_type = 'tilawah' THEN 1 ELSE 0 END), 0) AS tilawah_count,
        COALESCE(SUM(CASE WHEN ir.report_type = 'sholat' THEN 1 ELSE 0 END), 0) AS sholat_count,
        COALESCE(SUM(CASE WHEN ir.report_type = 'quyamul_lail' THEN 1 ELSE 0 END), 0) AS qiyamul_count,
        COALESCE(SUM(CASE WHEN ir.report_type = 'tilawah' THEN COALESCE(ir.tilawah_pages, 0) ELSE 0 END), 0) AS tilawah_pages_total,
        COALESCE(SUM(CASE WHEN ir.report_type = 'quyamul_lail' THEN COALESCE(ir.qiyamul_rakaat, 0) ELSE 0 END), 0) AS qiyamul_rakaat_total
    FROM employees e
    LEFT JOIN ibadah_reports ir
           ON ir.employee_id = e.id
          AND ir.report_date BETWEEN ? AND ?
    WHERE e.employment_type = 'Guru'
    " . $scope['sql'] . "
    GROUP BY e.id, e.full_name, e.employment_unit
    ORDER BY e.full_name ASC
");
$stmtIbadahRecap->execute(array_merge([$ibadah_start_date, $ibadah_end_date], $scope['params']));
$ibadah_recap_rows = $stmtIbadahRecap->fetchAll(PDO::FETCH_ASSOC) ?: [];

$ibadah_totals = [
    'tilawah' => 0,
    'sholat' => 0,
    'qiyamul' => 0,
    'tilawah_pages' => 0,
    'qiyamul_rakaat' => 0
];
foreach ($ibadah_recap_rows as $ibadah_row) {
    $ibadah_totals['tilawah'] += (int) ($ibadah_row['tilawah_count'] ?? 0);
    $ibadah_totals['sholat'] += (int) ($ibadah_row['sholat_count'] ?? 0);
    $ibadah_totals['qiyamul'] += (int) ($ibadah_row['qiyamul_count'] ?? 0);
    $ibadah_totals['tilawah_pages'] += (int) ($ibadah_row['tilawah_pages_total'] ?? 0);
    $ibadah_totals['qiyamul_rakaat'] += (int) ($ibadah_row['qiyamul_rakaat_total'] ?? 0);
}

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">Rekap Ibadah Guru</h1>
            <p class="text-gray-500 font-medium mt-1">Monitoring Tilawah, Sholat, dan Qiyamul Lail secara periodik.</p>
        </div>
    </div>

    <!-- Quick Stats Card -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <div class="bg-white rounded-[2.5rem] p-6 shadow-sm border border-gray-100 flex flex-col items-center text-center group hover:shadow-xl transition-all duration-500">
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-500 flex items-center justify-center text-xl mb-4 group-hover:scale-110 transition-transform">
                <i class="fas fa-book-quran"></i>
            </div>
            <p class="text-[0.6rem] font-black text-gray-400 uppercase tracking-widest leading-none mb-2">Tilawah</p>
            <p class="text-2xl font-black text-gray-800 leading-none"><?= (int) $ibadah_totals['tilawah'] ?></p>
        </div>
        <div class="bg-white rounded-[2.5rem] p-6 shadow-sm border border-gray-100 flex flex-col items-center text-center group hover:shadow-xl transition-all duration-500">
            <div class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-500 flex items-center justify-center text-xl mb-4 group-hover:scale-110 transition-transform">
                <i class="fas fa-person-praying"></i>
            </div>
            <p class="text-[0.6rem] font-black text-gray-400 uppercase tracking-widest leading-none mb-2">Sholat</p>
            <p class="text-2xl font-black text-gray-800 leading-none"><?= (int) $ibadah_totals['sholat'] ?></p>
        </div>
        <div class="bg-white rounded-[2.5rem] p-6 shadow-sm border border-gray-100 flex flex-col items-center text-center group hover:shadow-xl transition-all duration-500">
            <div class="w-12 h-12 rounded-2xl bg-indigo-50 text-indigo-500 flex items-center justify-center text-xl mb-4 group-hover:scale-110 transition-transform">
                <i class="fas fa-moon"></i>
            </div>
            <p class="text-[0.6rem] font-black text-gray-400 uppercase tracking-widest leading-none mb-2">Qiyamul</p>
            <p class="text-2xl font-black text-gray-800 leading-none"><?= (int) $ibadah_totals['qiyamul'] ?></p>
        </div>
        <div class="bg-white rounded-[2.5rem] p-6 shadow-sm border border-gray-100 flex flex-col items-center text-center group hover:shadow-xl transition-all duration-500">
            <div class="w-12 h-12 rounded-2xl bg-orange-50 text-orange-500 flex items-center justify-center text-xl mb-4 group-hover:scale-110 transition-transform">
                <i class="fas fa-file-lines"></i>
            </div>
            <p class="text-[0.6rem] font-black text-gray-400 uppercase tracking-widest leading-none mb-2">Halaman</p>
            <p class="text-2xl font-black text-gray-800 leading-none"><?= (int) $ibadah_totals['tilawah_pages'] ?></p>
        </div>
        <div class="bg-white rounded-[2.5rem] p-6 shadow-sm border border-gray-100 flex flex-col items-center text-center group hover:shadow-xl transition-all duration-500">
            <div class="w-12 h-12 rounded-2xl bg-rose-50 text-rose-500 flex items-center justify-center text-xl mb-4 group-hover:scale-110 transition-transform">
                <i class="fas fa-list-ol"></i>
            </div>
            <p class="text-[0.6rem] font-black text-gray-400 uppercase tracking-widest leading-none mb-2">Rakaat</p>
            <p class="text-2xl font-black text-gray-800 leading-none"><?= (int) $ibadah_totals['qiyamul_rakaat'] ?></p>
        </div>
    </div>

    <div class="bg-white rounded-[2.5rem] shadow-xl border border-gray-100 overflow-hidden">
        <!-- Header & Filters -->
        <div class="px-8 py-6 border-b border-gray-100 flex flex-col md:flex-row justify-between items-center gap-4 bg-gray-50/30">
            <h2 class="text-lg font-bold text-gray-800 font-black tracking-tight uppercase">Data Rekapitulasi</h2>
            <form method="GET" class="flex flex-wrap gap-2 items-center">
                <input type="date" name="ibadah_start" value="<?= htmlspecialchars($ibadah_start_date) ?>" class="px-4 py-2 rounded-xl border border-gray-200 text-sm font-bold text-gray-700 outline-none focus:ring-2 focus:ring-blue-500/20">
                <input type="date" name="ibadah_end" value="<?= htmlspecialchars($ibadah_end_date) ?>" class="px-4 py-2 rounded-xl border border-gray-200 text-sm font-bold text-gray-700 outline-none focus:ring-2 focus:ring-blue-500/20">
                <button type="submit" class="px-6 py-2 rounded-xl bg-gray-800 text-white text-sm font-black uppercase tracking-wider hover:bg-black transition-all shadow-lg shadow-gray-200">Filter Data</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-gray-50 border-b text-[10px] text-gray-400 font-black uppercase tracking-widest">
                    <tr>
                        <th class="px-8 py-5">Nama Guru</th>
                        <th class="px-8 py-5">Unit</th>
                        <th class="px-4 py-5 text-center">Tilawah</th>
                        <th class="px-4 py-5 text-center">Sholat</th>
                        <th class="px-4 py-5 text-center">Qiyamul</th>
                        <th class="px-4 py-5 text-center">Halaman</th>
                        <th class="px-4 py-5 text-center">Rakaat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php if (empty($ibadah_recap_rows)): ?>
                        <tr>
                            <td colspan="7" class="px-8 py-12 text-center text-sm font-semibold text-gray-400 italic">Belum ada data rekap ibadah untuk periode ini.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($ibadah_recap_rows as $row): ?>
                            <tr class="hover:bg-gray-50/70 group transition-all duration-300">
                                <td class="px-8 py-4 font-bold text-sm text-gray-800 group-hover:text-blue-600 transition-colors"><?= htmlspecialchars((string) ($row['full_name'] ?? '-')) ?></td>
                                <td class="px-8 py-4 text-xs font-black text-gray-400 uppercase tracking-widest"><?= htmlspecialchars((string) ($row['employment_unit'] ?? '-')) ?></td>
                                <td class="px-4 py-4 text-center">
                                    <span class="px-3 py-1 rounded-lg <?= $row['tilawah_count'] > 0 ? 'bg-emerald-50 text-emerald-600' : 'bg-gray-50 text-gray-300' ?> font-black text-xs"><?= (int) ($row['tilawah_count'] ?? 0) ?></span>
                                </td>
                                <td class="px-4 py-4 text-center">
                                    <span class="px-3 py-1 rounded-lg <?= $row['sholat_count'] > 0 ? 'bg-blue-50 text-blue-600' : 'bg-gray-50 text-gray-300' ?> font-black text-xs"><?= (int) ($row['sholat_count'] ?? 0) ?></span>
                                </td>
                                <td class="px-4 py-4 text-center">
                                    <span class="px-3 py-1 rounded-lg <?= $row['qiyamul_count'] > 0 ? 'bg-indigo-50 text-indigo-600' : 'bg-gray-50 text-gray-300' ?> font-black text-xs"><?= (int) ($row['qiyamul_count'] ?? 0) ?></span>
                                </td>
                                <td class="px-4 py-4 text-center">
                                    <span class="font-black text-sm text-gray-700"><?= (int) ($row['tilawah_pages_total'] ?? 0) ?></span>
                                </td>
                                <td class="px-4 py-4 text-center">
                                    <span class="font-black text-sm text-gray-700"><?= (int) ($row['qiyamul_rakaat_total'] ?? 0) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
