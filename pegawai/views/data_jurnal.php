<?php
/**
 * Data Jurnal Periode - Staff
 */

$period_start = get_setting('journal_start_date', date('Y-01-01'));
$period_end = get_setting('journal_end_date', date('Y-12-31'));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $period_start)) {
    $period_start = date('Y-01-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $period_end)) {
    $period_end = date('Y-12-31');
}
if ($period_start > $period_end) {
    [$period_start, $period_end] = [$period_end, $period_start];
}

$today_date = date('Y-m-d');
$today_in_period = ($today_date >= $period_start && $today_date <= $period_end);

$view_date_raw = trim($_GET['view_date'] ?? '');
$view_date = '';
$view_date_error = '';
$period_journals = [];
$period_journals_loaded = false;
$daily_total = 0;
$daily_off = 0;

if ($view_date_raw !== '') {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $view_date_raw)) {
        $view_date_error = 'Format tanggal tidak valid.';
    } elseif ($view_date_raw < $period_start || $view_date_raw > $period_end) {
        $view_date_error = 'Tanggal harus berada dalam periode jurnal.';
    } else {
        $view_date = $view_date_raw;
        $period_journals_loaded = true;

        if ($employee) {
            $stmt = $pdo->prepare("
                SELECT
                    sj.id AS journal_id,
                    sj.journal_date,
                    sj.status AS journal_status,
                    sj.activity AS journal_activity,
                    sj.created_at AS journal_time,
                    COALESCE(ss.room_name, sj.room_name, '-') AS room_name,
                    COALESCE(ss.activity, sj.work_type, '-') AS schedule_activity,
                    ss.start_time,
                    ss.end_time,
                    COALESCE(ss.hours_count, 1) AS hours_count
                FROM staff_journals sj
                LEFT JOIN staff_schedules ss ON sj.schedule_id = ss.id
                WHERE sj.employee_id = ?
                  AND sj.journal_date = ?
                ORDER BY (ss.start_time IS NULL) ASC, ss.start_time ASC, sj.created_at DESC
            ");
            $stmt->execute([$employee['id'], $view_date]);
            $period_journals = $stmt->fetchAll();
            foreach ($period_journals as $row) {
                $hc = (int) ($row['hours_count'] ?? 1);
                $daily_total += $hc;
                if (($row['journal_status'] ?? '') === 'Off') {
                    $daily_off += $hc;
                }
            }
        }
    }
}
?>

<div class="mobile-container pt-4 animate-fade-in pb-24 space-y-4">
    <div class="card-m3 overflow-hidden" style="background: linear-gradient(135deg, #2f72cf, #4f94ef); color: white; border: none; box-shadow: 0 16px 32px rgba(37, 99, 235, 0.24);">
        <div class="absolute -right-10 -top-10 w-32 h-32 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute -left-10 -bottom-10 w-28 h-28 rounded-full bg-white/10 blur-2xl"></div>
        <div class="relative z-10 flex items-start justify-between gap-3">
            <div>
                <p class="text-[0.58rem] font-black text-white/65 uppercase tracking-[0.16em] mb-1.5">Data Jurnal Staff</p>
                <h2 class="text-lg font-black leading-tight">Riwayat Jurnal</h2>
                <p class="text-[0.62rem] font-bold text-white/75 mt-1">
                    <?= date('d M Y', strtotime($period_start)) ?> - <?= date('d M Y', strtotime($period_end)) ?>
                </p>
            </div>
            <a href="<?= APP_URL ?>/pegawai?page=jurnal" class="rounded-2xl bg-white/15 border border-white/10 px-4 py-3 text-[0.58rem] font-black uppercase tracking-widest text-white shrink-0">
                Kembali
            </a>
        </div>
    </div>

    <div class="card-m3 !p-4 shadow-sm border-emerald-50/50">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                <i class="fas fa-calendar-alt"></i>
            </div>
            <div>
                <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest leading-none">Pilih Tanggal</h3>
                <p class="text-[0.6rem] font-bold text-slate-400 uppercase mt-1">Lihat riwayat jurnal staff</p>
            </div>
        </div>

        <form method="GET" action="<?= APP_URL ?>/pegawai" class="flex items-center gap-2">
            <input type="hidden" name="page" value="data_jurnal">
            <input type="date"
                   name="view_date"
                   value="<?= htmlspecialchars($view_date) ?>"
                   min="<?= htmlspecialchars($period_start) ?>"
                   max="<?= htmlspecialchars($period_end) ?>"
                   class="flex-1 px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-[0.72rem] font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-200">
            <button type="submit"
                    class="px-3.5 py-2 rounded-xl bg-blue-600 text-white text-[0.65rem] font-black uppercase tracking-wider shadow-md">
                Tampil
            </button>
            <?php if ($today_in_period): ?>
                <a href="<?= APP_URL ?>/pegawai?page=data_jurnal&view_date=<?= urlencode($today_date) ?>"
                   class="px-3 py-2 rounded-xl bg-blue-50 text-blue-600 text-[0.62rem] font-black uppercase tracking-wider border border-blue-100">
                    Hari Ini
                </a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($view_date_error !== ''): ?>
        <div class="card-m3 border border-red-100 bg-red-50 text-center py-5">
            <p class="text-[0.65rem] font-black text-red-500 uppercase tracking-widest"><?= htmlspecialchars($view_date_error) ?></p>
        </div>
    <?php elseif (!$period_journals_loaded): ?>
        <div class="card-m3 text-center py-10 opacity-70">
            <i class="fas fa-calendar-day text-slate-200 text-3xl mb-3"></i>
            <p class="text-[0.65rem] font-black text-slate-400 uppercase tracking-widest">Belum Ditampilkan</p>
            <p class="text-[0.55rem] font-bold text-slate-300 uppercase mt-1">Pilih tanggal untuk melihat data</p>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-2 gap-2 px-1">
            <div class="bg-white p-3 rounded-2xl shadow-sm border border-slate-50 text-center">
                <p class="text-lg font-black text-slate-800 leading-none"><?= $daily_total ?></p>
                <p class="text-[0.5rem] font-black text-blue-500 uppercase tracking-tighter mt-1">Total Jurnal</p>
            </div>
            <div class="bg-white p-3 rounded-2xl shadow-sm border border-slate-50 text-center">
                <p class="text-lg font-black text-slate-800 leading-none"><?= $daily_off ?></p>
                <p class="text-[0.5rem] font-black text-rose-500 uppercase tracking-tighter mt-1">Status Off</p>
            </div>
        </div>

        <div class="space-y-3">
            <?php if (empty($period_journals)): ?>
                <div class="card-m3 text-center py-10 opacity-70">
                    <i class="fas fa-inbox text-slate-200 text-3xl mb-3"></i>
                    <p class="text-[0.65rem] font-black text-slate-400 uppercase tracking-widest">Tidak Ada Data</p>
                    <p class="text-[0.55rem] font-bold text-slate-300 uppercase mt-1">Belum ada jurnal di tanggal ini</p>
                </div>
            <?php else: ?>
                <?php foreach ($period_journals as $j): ?>
                    <?php
                    $is_off_history = ($j['journal_status'] ?? '') === 'Off';
                    $time_label = '-';
                    if (!empty($j['start_time']) && !empty($j['end_time'])) {
                        $time_label = date('H:i', strtotime($j['start_time'])) . ' - ' . date('H:i', strtotime($j['end_time']));
                    } elseif (!empty($j['journal_time'])) {
                        $time_label = 'Input ' . date('H:i', strtotime($j['journal_time']));
                    }
                    ?>
                    <div class="card-m3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-[0.58rem] font-black text-slate-400 uppercase tracking-widest mb-1"><?= htmlspecialchars($time_label) ?></p>
                                <h4 class="text-[0.82rem] font-black text-slate-800 leading-tight truncate"><?= htmlspecialchars($j['room_name']) ?></h4>
                                <p class="text-[0.66rem] font-bold text-slate-500 truncate"><?= htmlspecialchars($j['schedule_activity']) ?></p>
                            </div>
                            <span class="shrink-0 text-[0.55rem] font-black uppercase tracking-widest px-2 py-1 rounded-lg <?= $is_off_history ? 'bg-red-50 text-red-500 border border-red-100' : 'bg-blue-50 text-blue-600 border border-blue-100' ?>">
                                <?= $is_off_history ? 'OFF' : 'Terisi' ?>
                            </span>
                        </div>
                        <p class="mt-2 text-[0.68rem] font-semibold text-slate-600 leading-relaxed">"<?= htmlspecialchars($j['journal_activity']) ?>"</p>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
