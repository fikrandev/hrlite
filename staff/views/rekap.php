<?php
/**
 * Rekap View - Staff
 * Tab: Rekap Absen, Rekap Jurnal, Rekap Izin, Rekap Ibadah
 */

// Default period from Superadmin setting.
$default_period_start = get_setting('journal_start_date', date('Y-01-01'));
$default_period_end = get_setting('journal_end_date', date('Y-12-31'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $default_period_start)) {
    $default_period_start = date('Y-01-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $default_period_end)) {
    $default_period_end = date('Y-12-31');
}
if ($default_period_start > $default_period_end) {
    [$default_period_start, $default_period_end] = [$default_period_end, $default_period_start];
}

// Attendance/Journal period can be adjusted from this page.
$start_date = $_GET['start_date'] ?? $default_period_start;
$end_date = $_GET['end_date'] ?? $default_period_end;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $start_date)) {
    $start_date = $default_period_start;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $end_date)) {
    $end_date = $default_period_end;
}
if ($start_date > $end_date) {
    [$start_date, $end_date] = [$end_date, $start_date];
}

$active_tab = strtolower((string) ($_GET['tab'] ?? 'absen'));
if (!in_array($active_tab, ['absen', 'jurnal', 'izin', 'ibadah'], true)) {
    $active_tab = 'absen';
}

// Default data
$attendance_stats = ['Hadir' => 0, 'Terlambat' => 0, 'Izin' => 0, 'Alpha' => 0, 'Sakit' => 0];
$trend_labels = [];
$trend_data = [];
$threshold_hour = 7.5;

$total_pic = 0;
$total_mengganti = 0;
$total_mendampingi = 0;
$total_off = 0;
$total_submitted = 0;
$journal_expected_slots = 0;
$journal_missing_slots = 0;
$journal_pic_donut = 0;
$journal_mengganti_donut = 0;
$journal_mendampingi_donut = 0;
$journal_tidak_isi = 0;

$izin_counts = [
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0,
    'cancelled' => 0,
    'tidak_masuk' => 0,
    'keluar_kelas' => 0,
    'keluar_sekolah' => 0
];

$ibadah_counts = [
    'tilawah' => 0,
    'sholat' => 0,
    'quyamul_lail' => 0,
    'tilawah_pages' => 0,
    'qiyamul_rakaat' => 0,
    'sholat_fardhu' => 0,
    'sholat_rawatib' => 0,
    'sholat_dhuha' => 0
];

if ($employee) {
    // ==========================================
    // 1) Rekap Absen
    // ==========================================
    $stmt = $pdo->prepare("
        SELECT status, COUNT(*) AS cnt
        FROM attendance_records
        WHERE employee_id = ? AND attendance_date BETWEEN ? AND ?
        GROUP BY status
    ");
    $stmt->execute([$employee['id'], $start_date, $end_date]);
    foreach ($stmt->fetchAll() as $row) {
        $status = (string) ($row['status'] ?? '');
        if (isset($attendance_stats[$status])) {
            $attendance_stats[$status] = (int) $row['cnt'];
        }
    }

    $stmt = $pdo->prepare("
        SELECT attendance_date, check_in_time
        FROM attendance_records
        WHERE employee_id = ? AND attendance_date BETWEEN ? AND ?
        ORDER BY attendance_date ASC
    ");
    $stmt->execute([$employee['id'], $start_date, $end_date]);
    foreach ($stmt->fetchAll() as $row) {
        $trend_labels[] = date('d M', strtotime((string) $row['attendance_date']));
        if (!empty($row['check_in_time'])) {
            $h = (int) date('H', strtotime((string) $row['check_in_time']));
            $m = (int) date('i', strtotime((string) $row['check_in_time']));
            $trend_data[] = $h + ($m / 60);
        } else {
            $trend_data[] = null;
        }
    }

    try {
        $stmt = $pdo->prepare("SELECT MIN(start_time) FROM attendance_schedules WHERE employee_id = ?");
        $stmt->execute([$employee['id']]);
        $sched_start = (string) ($stmt->fetchColumn() ?: '07:30:00');
        $threshold_hour = (int) date('H', strtotime($sched_start)) + ((int) date('i', strtotime($sched_start)) / 60);
    } catch (Exception $e) {
        $threshold_hour = 7.5;
    }

    // ==========================================
    // 2) Rekap Jurnal (ambil dari fitur jurnal staff)
    // ==========================================
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE
                WHEN tj.status = 'Submitted' AND LOWER(COALESCE(NULLIF(tj.duty_role_label, ''), ts.duty_role, '')) LIKE '%pic%'
                THEN COALESCE(ts.hours_count, 1) ELSE 0
            END), 0) AS total_pic,
            COALESCE(SUM(CASE
                WHEN tj.status = 'Submitted' AND (
                    LOWER(COALESCE(NULLIF(tj.duty_role_label, ''), ts.duty_role, '')) LIKE '%ganti%' OR
                    LOWER(COALESCE(NULLIF(tj.duty_role_label, ''), ts.duty_role, '')) LIKE '%sub%'
                )
                THEN COALESCE(ts.hours_count, 1) ELSE 0
            END), 0) AS total_mengganti,
            COALESCE(SUM(CASE
                WHEN tj.status = 'Submitted' AND LOWER(COALESCE(NULLIF(tj.duty_role_label, ''), ts.duty_role, '')) LIKE '%mendampingi%'
                THEN COALESCE(ts.hours_count, 1) ELSE 0
            END), 0) AS total_mendampingi,
            COALESCE(SUM(CASE WHEN tj.status = 'Submitted' THEN COALESCE(ts.hours_count, 1) ELSE 0 END), 0) AS total_submitted,
            COALESCE(SUM(CASE WHEN tj.status = 'Off' THEN COALESCE(ts.hours_count, 1) ELSE 0 END), 0) AS total_off
        FROM staff_journals tj
        LEFT JOIN staff_schedules ts ON tj.schedule_id = ts.id
        WHERE tj.employee_id = ?
          AND tj.journal_date BETWEEN ? AND ?
    ");
    $stmt->execute([$employee['id'], $start_date, $end_date]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $total_pic = (int) ($row['total_pic'] ?? 0);
        $total_mengganti = (int) ($row['total_mengganti'] ?? 0);
        $total_mendampingi = (int) ($row['total_mendampingi'] ?? 0);
        $total_submitted = (int) ($row['total_submitted'] ?? 0);
        $total_off = (int) ($row['total_off'] ?? 0);
    }

    // Expected schedule slots in selected range to compute "Tidak Isi" (Off + no data).
    $schedule_slots_by_day = [];
    $stmt = $pdo->prepare("
        SELECT day, COUNT(*) AS total_slots
        FROM staff_schedules
        WHERE employee_id = ? AND status = 'Approved'
        GROUP BY day
    ");
    $stmt->execute([$employee['id']]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $slot_row) {
        $day_name = trim((string) ($slot_row['day'] ?? ''));
        if ($day_name !== '') {
            $schedule_slots_by_day[$day_name] = (int) ($slot_row['total_slots'] ?? 0);
        }
    }

    $cursor = strtotime($start_date . ' 00:00:00');
    $cursor_end = strtotime($end_date . ' 00:00:00');
    while ($cursor <= $cursor_end) {
        $day_name = get_indo_day_name(date('Y-m-d', $cursor));
        $journal_expected_slots += (int) ($schedule_slots_by_day[$day_name] ?? 0);
        $cursor += 86400;
    }

    $submitted_unknown = max(0, $total_submitted - ($total_pic + $total_mengganti + $total_mendampingi));
    $journal_pic_donut = $total_pic + $submitted_unknown;
    $journal_mengganti_donut = $total_mengganti;
    $journal_mendampingi_donut = $total_mendampingi;
    $journal_missing_slots = max(0, $journal_expected_slots - ($total_submitted + $total_off));
    $journal_tidak_isi = $total_off + $journal_missing_slots;

    // ==========================================
    // 3) Rekap Izin
    // ==========================================
    try {
        ensure_teacher_izin_schema();
        $stmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END), 0) AS pending_count,
                COALESCE(SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END), 0) AS approved_count,
                COALESCE(SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END), 0) AS rejected_count,
                COALESCE(SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END), 0) AS cancelled_count,
                COALESCE(SUM(CASE WHEN izin_type = 'tidak_masuk' THEN 1 ELSE 0 END), 0) AS tidak_masuk_count,
                COALESCE(SUM(CASE WHEN izin_type = 'keluar_kelas' THEN 1 ELSE 0 END), 0) AS keluar_kelas_count,
                COALESCE(SUM(CASE WHEN izin_type = 'keluar_sekolah' THEN 1 ELSE 0 END), 0) AS keluar_sekolah_count
            FROM teacher_izin_requests
            WHERE employee_id = ?
              AND izin_date BETWEEN ? AND ?
        ");
        $stmt->execute([$employee['id'], $start_date, $end_date]);
        $izin_row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($izin_row) {
            $izin_counts['pending'] = (int) ($izin_row['pending_count'] ?? 0);
            $izin_counts['approved'] = (int) ($izin_row['approved_count'] ?? 0);
            $izin_counts['rejected'] = (int) ($izin_row['rejected_count'] ?? 0);
            $izin_counts['cancelled'] = (int) ($izin_row['cancelled_count'] ?? 0);
            $izin_counts['tidak_masuk'] = (int) ($izin_row['tidak_masuk_count'] ?? 0);
            $izin_counts['keluar_kelas'] = (int) ($izin_row['keluar_kelas_count'] ?? 0);
            $izin_counts['keluar_sekolah'] = (int) ($izin_row['keluar_sekolah_count'] ?? 0);
        }
    } catch (Exception $e) {
        // Keep page alive in permissive mode.
    }

    // ==========================================
    // 4) Rekap Ibadah
    // ==========================================
    try {
        ensure_ibadah_reports_table();
        $stmtIbadah = $pdo->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN report_type = 'tilawah' THEN 1 ELSE 0 END), 0) AS tilawah_count,
                COALESCE(SUM(CASE WHEN report_type = 'sholat' THEN 1 ELSE 0 END), 0) AS sholat_count,
                COALESCE(SUM(CASE WHEN report_type = 'quyamul_lail' THEN 1 ELSE 0 END), 0) AS qiyamul_count,
                COALESCE(SUM(CASE WHEN report_type = 'tilawah' THEN COALESCE(tilawah_pages, 0) ELSE 0 END), 0) AS tilawah_pages_total,
                COALESCE(SUM(CASE WHEN report_type = 'quyamul_lail' THEN COALESCE(qiyamul_rakaat, 0) ELSE 0 END), 0) AS qiyamul_rakaat_total,
                COALESCE(SUM(CASE WHEN report_type = 'sholat' THEN COALESCE(sholat_fardhu, 0) ELSE 0 END), 0) AS sholat_fardhu_total,
                COALESCE(SUM(CASE WHEN report_type = 'sholat' THEN COALESCE(sholat_rawatib, 0) ELSE 0 END), 0) AS sholat_rawatib_total,
                COALESCE(SUM(CASE WHEN report_type = 'sholat' THEN COALESCE(sholat_dhuha, 0) ELSE 0 END), 0) AS sholat_dhuha_total
            FROM ibadah_reports
            WHERE employee_id = ?
              AND report_date BETWEEN ? AND ?
        ");
        $stmtIbadah->execute([$employee['id'], $start_date, $end_date]);
        $ibadah_row = $stmtIbadah->fetch(PDO::FETCH_ASSOC) ?: [];
        $ibadah_counts['tilawah'] = (int) ($ibadah_row['tilawah_count'] ?? 0);
        $ibadah_counts['sholat'] = (int) ($ibadah_row['sholat_count'] ?? 0);
        $ibadah_counts['quyamul_lail'] = (int) ($ibadah_row['qiyamul_count'] ?? 0);
        $ibadah_counts['tilawah_pages'] = (int) ($ibadah_row['tilawah_pages_total'] ?? 0);
        $ibadah_counts['qiyamul_rakaat'] = (int) ($ibadah_row['qiyamul_rakaat_total'] ?? 0);
        $ibadah_counts['sholat_fardhu'] = (int) ($ibadah_row['sholat_fardhu_total'] ?? 0);
        $ibadah_counts['sholat_rawatib'] = (int) ($ibadah_row['sholat_rawatib_total'] ?? 0);
        $ibadah_counts['sholat_dhuha'] = (int) ($ibadah_row['sholat_dhuha_total'] ?? 0);
    } catch (Exception $e) {
        // Keep page alive in permissive mode.
    }
}

$total_presence = array_sum($attendance_stats);
$total_hadir = ($attendance_stats['Hadir'] ?? 0) + ($attendance_stats['Terlambat'] ?? 0);
$attendance_rate = $total_presence > 0 ? round(($total_hadir / $total_presence) * 100, 1) : 0;

$journal_donut_total = $journal_pic_donut + $journal_mengganti_donut + $journal_mendampingi_donut + $journal_tidak_isi;
$journal_pct_pic = $journal_donut_total > 0 ? round(($journal_pic_donut / $journal_donut_total) * 100, 1) : 0;
$journal_pct_mengganti = $journal_donut_total > 0 ? round(($journal_mengganti_donut / $journal_donut_total) * 100, 1) : 0;
$journal_pct_mendampingi = $journal_donut_total > 0 ? round(($journal_mendampingi_donut / $journal_donut_total) * 100, 1) : 0;
$journal_pct_tidak_isi = $journal_donut_total > 0 ? round(($journal_tidak_isi / $journal_donut_total) * 100, 1) : 0;

$izin_total = array_sum([$izin_counts['pending'], $izin_counts['approved'], $izin_counts['rejected'], $izin_counts['cancelled']]);
$izin_pct_approved = $izin_total > 0 ? round(($izin_counts['approved'] / $izin_total) * 100, 1) : 0;
$ibadah_total = array_sum([$ibadah_counts['tilawah'], $ibadah_counts['sholat'], $ibadah_counts['quyamul_lail']]);

$period_days_total = 1;
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $start_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $end_date)) {
    $start_ts = strtotime($start_date . ' 00:00:00');
    $end_ts = strtotime($end_date . ' 00:00:00');
    if ($start_ts !== false && $end_ts !== false && $end_ts >= $start_ts) {
        $period_days_total = (int) floor(($end_ts - $start_ts) / 86400) + 1;
    }
}
$period_days_total = max(1, (int) $period_days_total);

$ibadah_done_days = [
    'tilawah' => min($period_days_total, max(0, (int) $ibadah_counts['tilawah'])),
    'sholat' => min($period_days_total, max(0, (int) $ibadah_counts['sholat'])),
    'quyamul_lail' => min($period_days_total, max(0, (int) $ibadah_counts['quyamul_lail']))
];
$ibadah_not_done_days = [
    'tilawah' => max(0, $period_days_total - $ibadah_done_days['tilawah']),
    'sholat' => max(0, $period_days_total - $ibadah_done_days['sholat']),
    'quyamul_lail' => max(0, $period_days_total - $ibadah_done_days['quyamul_lail'])
];
$ibadah_done_pct = [
    'tilawah' => round(($ibadah_done_days['tilawah'] / $period_days_total) * 100, 1),
    'sholat' => round(($ibadah_done_days['sholat'] / $period_days_total) * 100, 1),
    'quyamul_lail' => round(($ibadah_done_days['quyamul_lail'] / $period_days_total) * 100, 1)
];
$ibadah_not_done_pct = [
    'tilawah' => round(($ibadah_not_done_days['tilawah'] / $period_days_total) * 100, 1),
    'sholat' => round(($ibadah_not_done_days['sholat'] / $period_days_total) * 100, 1),
    'quyamul_lail' => round(($ibadah_not_done_days['quyamul_lail'] / $period_days_total) * 100, 1)
];
?>

<div class="animate-fade-in pb-10">
    <div class="card-m3 !p-3 !mb-6 shadow-sm border-blue-50/50">
        <div class="flex bg-slate-100/80 p-1.5 rounded-2xl border border-slate-200/40">
            <a href="?page=rekap&tab=absen&start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>"
               class="flex-1 text-center py-3 rounded-xl text-[0.66rem] font-black uppercase tracking-[0.1em] transition-all <?= $active_tab === 'absen' ? 'bg-white shadow-lg text-blue-600' : 'text-slate-400 opacity-70' ?>">
                Rekap Absen
            </a>
            <a href="?page=rekap&tab=jurnal&start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>"
               class="flex-1 text-center py-3 rounded-xl text-[0.66rem] font-black uppercase tracking-[0.1em] transition-all <?= $active_tab === 'jurnal' ? 'bg-white shadow-lg text-blue-600' : 'text-slate-400 opacity-70' ?>">
                Rekap Jurnal
            </a>
            <a href="?page=rekap&tab=izin&start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>"
               class="flex-1 text-center py-3 rounded-xl text-[0.66rem] font-black uppercase tracking-[0.1em] transition-all <?= $active_tab === 'izin' ? 'bg-white shadow-lg text-blue-600' : 'text-slate-400 opacity-70' ?>">
                Rekap Izin
            </a>
            <a href="?page=rekap&tab=ibadah&start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>"
               class="flex-1 text-center py-3 rounded-xl text-[0.66rem] font-black uppercase tracking-[0.1em] transition-all <?= $active_tab === 'ibadah' ? 'bg-white shadow-lg text-blue-600' : 'text-slate-400 opacity-70' ?>">
                Rekap Ibadah
            </a>
        </div>
    </div>

    <?php if ($active_tab === 'absen'): ?>
        <div class="card-m3 !p-5 !mb-6 shadow-sm border-blue-50/50">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                    <i class="fas fa-filter"></i>
                </div>
                <div>
                    <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest leading-none">Filter Periode</h3>
                    <p class="text-[0.6rem] font-bold text-slate-400 uppercase mt-1">Rekap Absen</p>
                </div>
            </div>

            <form action="" method="GET" class="space-y-3">
                <input type="hidden" name="page" value="rekap">
                <input type="hidden" name="tab" value="absen">
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest px-1">Mulai</label>
                        <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>"
                            class="w-full bg-slate-50 border-none rounded-xl p-3 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20">
                    </div>
                    <div class="space-y-1">
                        <label class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest px-1">Selesai</label>
                        <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>"
                            class="w-full bg-slate-50 border-none rounded-xl p-3 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20">
                    </div>
                </div>
                <button type="submit" class="btn-premium w-full !py-3 text-[0.7rem] !rounded-xl">
                    <i class="fas fa-sync-alt mr-2"></i> Perbarui Data
                </button>
            </form>
        </div>

        <div class="grid grid-cols-4 gap-2 mb-6 px-1">
            <?php
            $badges = [
                ['label' => 'Hadir', 'val' => $attendance_stats['Hadir'], 'color' => 'blue'],
                ['label' => 'Late', 'val' => $attendance_stats['Terlambat'], 'color' => 'amber'],
                ['label' => 'Izin', 'val' => $attendance_stats['Izin'] + $attendance_stats['Sakit'], 'color' => 'emerald'],
                ['label' => 'Alpha', 'val' => $attendance_stats['Alpha'], 'color' => 'rose'],
            ];
            foreach ($badges as $b):
            ?>
                <div class="bg-white p-3 rounded-2xl shadow-sm border border-slate-50 text-center">
                    <p class="text-lg font-black text-slate-800 leading-none"><?= (int) $b['val'] ?></p>
                    <p class="text-[0.5rem] font-black text-<?= $b['color'] ?>-500 uppercase tracking-tighter mt-1"><?= $b['label'] ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card-m3 !p-0 overflow-hidden !mb-6 border-slate-50">
            <div class="p-5 flex items-center justify-between border-b border-slate-50 bg-slate-50/30">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-blue-600 text-white flex items-center justify-center text-xs shadow-lg shadow-blue-100">
                        <i class="fas fa-chart-pie"></i>
                    </div>
                    <h3 class="text-[0.65rem] font-black text-slate-800 uppercase tracking-widest">Komposisi Presensi</h3>
                </div>
            </div>
            <div class="p-6">
                <div class="relative h-64 flex items-center justify-center">
                    <canvas id="donutChart"></canvas>
                    <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                        <span class="text-3xl font-black text-slate-800 tracking-tight leading-none"><?= $attendance_rate ?>%</span>
                        <span class="text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mt-1.5">Kehadiran</span>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-4">
                    <div class="flex items-center gap-2"><div class="w-2 h-2 rounded-full bg-blue-500"></div><span class="text-[0.55rem] font-bold text-slate-500 uppercase">Tepat Waktu</span></div>
                    <div class="flex items-center gap-2"><div class="w-2 h-2 rounded-full bg-amber-500"></div><span class="text-[0.55rem] font-bold text-slate-500 uppercase">Terlambat</span></div>
                    <div class="flex items-center gap-2"><div class="w-2 h-2 rounded-full bg-emerald-500"></div><span class="text-[0.55rem] font-bold text-slate-500 uppercase">Izin/Sakit</span></div>
                    <div class="flex items-center gap-2"><div class="w-2 h-2 rounded-full bg-rose-500"></div><span class="text-[0.55rem] font-bold text-slate-500 uppercase">Alpha</span></div>
                </div>
            </div>
        </div>

        <div class="card-m3 !p-0 overflow-hidden border-slate-50">
            <div class="p-5 flex items-center justify-between border-b border-slate-50 bg-slate-50/30">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-blue-600 text-white flex items-center justify-center text-xs shadow-lg shadow-blue-100">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <h3 class="text-[0.65rem] font-black text-slate-800 uppercase tracking-widest">Tren Kedatangan</h3>
                </div>
            </div>
            <div class="p-5">
                <div class="relative h-64">
                    <canvas id="trendChart"></canvas>
                </div>
                <p class="text-[0.5rem] font-bold text-slate-400 mt-4 leading-relaxed text-center px-4">
                    Garis merah putus-putus menunjukkan batas awal jam kerja.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($active_tab === 'jurnal'): ?>
        <div class="card-m3 !p-5 !mb-6 shadow-sm border-blue-50/50">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <div>
                    <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest leading-none">Filter Periode</h3>
                    <p class="text-[0.6rem] font-bold text-slate-400 uppercase mt-1">Rekap Jurnal</p>
                </div>
            </div>

            <form action="" method="GET" class="space-y-3">
                <input type="hidden" name="page" value="rekap">
                <input type="hidden" name="tab" value="jurnal">
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest px-1">Mulai</label>
                        <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>"
                            class="w-full bg-slate-50 border-none rounded-xl p-3 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20">
                    </div>
                    <div class="space-y-1">
                        <label class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest px-1">Selesai</label>
                        <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>"
                            class="w-full bg-slate-50 border-none rounded-xl p-3 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20">
                    </div>
                </div>
                <button type="submit" class="btn-premium w-full !py-3 text-[0.7rem] !rounded-xl">
                    <i class="fas fa-sync-alt mr-2"></i> Perbarui Data
                </button>
            </form>
            <p class="text-[0.52rem] font-bold text-slate-400 mt-3 uppercase tracking-widest text-center">
                Default dari Superadmin: <?= date('d M Y', strtotime($default_period_start)) ?> - <?= date('d M Y', strtotime($default_period_end)) ?>
            </p>
        </div>

        <div class="card-m3 !mb-6">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest">Rekap Data Jurnal</h3>
                    <p class="text-[0.58rem] font-bold text-slate-400 uppercase mt-1">
                        Periode Rekap: <?= date('d M Y', strtotime($start_date)) ?> - <?= date('d M Y', strtotime($end_date)) ?>
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="<?= APP_URL ?>/staff?page=data_jurnal"
                       class="px-3 py-2 rounded-xl bg-blue-50 text-blue-600 text-[0.55rem] font-black uppercase tracking-widest border border-blue-100">
                        Detail
                    </a>
                    <a href="<?= APP_URL ?>/staff/cetak_rekap_jurnal.php?start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>"
                       target="_blank"
                       class="px-3 py-2 rounded-xl bg-blue-600 text-white text-[0.55rem] font-black uppercase tracking-widest shadow-md">
                        <i class="fas fa-file-pdf mr-1"></i> Cetak
                    </a>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-4 gap-2">
            <div class="bg-white p-4 rounded-2xl border border-blue-100/60 shadow-sm text-center">
                <p class="text-[0.5rem] font-black text-blue-600 uppercase tracking-widest mb-1">PIC</p>
                <p class="text-2xl font-black text-blue-600 leading-none"><?= (int) $total_pic ?></p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-amber-100/60 shadow-sm text-center">
                <p class="text-[0.5rem] font-black text-amber-600 uppercase tracking-widest mb-1">Mengganti</p>
                <p class="text-2xl font-black text-amber-600 leading-none"><?= (int) $total_mengganti ?></p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-violet-100/60 shadow-sm text-center">
                <p class="text-[0.5rem] font-black text-violet-600 uppercase tracking-widest mb-1">Mendampingi</p>
                <p class="text-2xl font-black text-violet-600 leading-none"><?= (int) $total_mendampingi ?></p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-rose-100/60 shadow-sm text-center">
                <p class="text-[0.5rem] font-black text-rose-600 uppercase tracking-widest mb-1">Off</p>
                <p class="text-2xl font-black text-rose-600 leading-none"><?= (int) $total_off ?></p>
            </div>
        </div>

        <div class="card-m3 !p-0 overflow-hidden !mt-6 border-slate-50">
            <div class="p-5 flex items-center justify-between border-b border-slate-50 bg-slate-50/30">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-blue-600 text-white flex items-center justify-center text-xs shadow-lg shadow-blue-100">
                        <i class="fas fa-chart-pie"></i>
                    </div>
                    <h3 class="text-[0.65rem] font-black text-slate-800 uppercase tracking-widest">Komposisi Jurnal</h3>
                </div>
            </div>
            <div class="p-6">
                <div class="relative h-64 flex items-center justify-center">
                    <canvas id="journalDonutChart"></canvas>
                    <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                        <span class="text-3xl font-black text-slate-800 tracking-tight leading-none"><?= $journal_pct_pic ?>%</span>
                        <span class="text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mt-1.5">PIC / Terisi</span>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-1 gap-2 text-[0.55rem] font-bold uppercase tracking-wider">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2 text-slate-500">
                            <div class="w-2 h-2 rounded-full bg-rose-500"></div>
                            <span>Tidak Isi (Off + Tidak Ada Data)</span>
                        </div>
                        <span class="text-rose-600"><?= $journal_pct_tidak_isi ?>% (<?= (int) $journal_tidak_isi ?>)</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2 text-slate-500">
                            <div class="w-2 h-2 rounded-full bg-amber-500"></div>
                            <span>Mengganti</span>
                        </div>
                        <span class="text-amber-600"><?= $journal_pct_mengganti ?>% (<?= (int) $journal_mengganti_donut ?>)</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2 text-slate-500">
                            <div class="w-2 h-2 rounded-full bg-violet-500"></div>
                            <span>Mendampingi</span>
                        </div>
                        <span class="text-violet-600"><?= $journal_pct_mendampingi ?>% (<?= (int) $journal_mendampingi_donut ?>)</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2 text-slate-500">
                            <div class="w-2 h-2 rounded-full bg-blue-500"></div>
                            <span>PIC</span>
                        </div>
                        <span class="text-blue-600"><?= $journal_pct_pic ?>% (<?= (int) $journal_pic_donut ?>)</span>
                    </div>
                </div>
                <p class="text-center text-[0.5rem] font-bold text-slate-400 mt-4 uppercase tracking-widest">
                    Total Slot Jadwal Periode: <?= (int) $journal_expected_slots ?>
                </p>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($active_tab === 'izin'): ?>
        <div class="card-m3 !mb-6">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest">Rekap Data Izin</h3>
                    <p class="text-[0.58rem] font-bold text-slate-400 uppercase mt-1">
                        Periode Rekap: <?= date('d M Y', strtotime($start_date)) ?> - <?= date('d M Y', strtotime($end_date)) ?>
                    </p>
                </div>
                <span class="px-3 py-2 rounded-xl bg-blue-50 text-blue-600 text-[0.55rem] font-black uppercase tracking-widest">
                    <?= (int) $izin_total ?> Pengajuan
                </span>
            </div>
        </div>

        <div class="grid grid-cols-4 gap-2 mb-4">
            <div class="bg-white p-4 rounded-2xl border border-amber-100/60 shadow-sm text-center">
                <p class="text-[0.5rem] font-black text-amber-600 uppercase tracking-widest mb-1">Pending</p>
                <p class="text-2xl font-black text-amber-600 leading-none"><?= (int) $izin_counts['pending'] ?></p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-emerald-100/60 shadow-sm text-center">
                <p class="text-[0.5rem] font-black text-emerald-600 uppercase tracking-widest mb-1">Approved</p>
                <p class="text-2xl font-black text-emerald-600 leading-none"><?= (int) $izin_counts['approved'] ?></p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-rose-100/60 shadow-sm text-center">
                <p class="text-[0.5rem] font-black text-rose-600 uppercase tracking-widest mb-1">Rejected</p>
                <p class="text-2xl font-black text-rose-600 leading-none"><?= (int) $izin_counts['rejected'] ?></p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm text-center">
                <p class="text-[0.5rem] font-black text-slate-500 uppercase tracking-widest mb-1">Cancelled</p>
                <p class="text-2xl font-black text-slate-500 leading-none"><?= (int) $izin_counts['cancelled'] ?></p>
            </div>
        </div>

        <div class="card-m3 !p-0 overflow-hidden border-slate-50">
            <div class="p-5 flex items-center justify-between border-b border-slate-50 bg-slate-50/30">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-blue-600 text-white flex items-center justify-center text-xs shadow-lg shadow-blue-100">
                        <i class="fas fa-chart-pie"></i>
                    </div>
                    <h3 class="text-[0.65rem] font-black text-slate-800 uppercase tracking-widest">Distribusi Jenis Izin</h3>
                </div>
                <p class="text-[0.52rem] font-black text-slate-400 uppercase"><?= (int) $izin_total ?> total</p>
            </div>
            <div class="p-5 space-y-2 text-[0.55rem] font-bold uppercase tracking-wider">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2 text-slate-500">
                        <div class="w-2 h-2 rounded-full bg-blue-500"></div>
                        <span>Tidak Masuk</span>
                    </div>
                    <span class="text-blue-600"><?= (int) $izin_counts['tidak_masuk'] ?></span>
                </div>
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2 text-slate-500">
                        <div class="w-2 h-2 rounded-full bg-amber-500"></div>
                        <span>Keluar Kelas</span>
                    </div>
                    <span class="text-amber-600"><?= (int) $izin_counts['keluar_kelas'] ?></span>
                </div>
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2 text-slate-500">
                        <div class="w-2 h-2 rounded-full bg-violet-500"></div>
                        <span>Keluar Sekolah</span>
                    </div>
                    <span class="text-violet-600"><?= (int) $izin_counts['keluar_sekolah'] ?></span>
                </div>
                <div class="pt-2 mt-2 border-t border-slate-100 flex items-center justify-between">
                    <span class="text-slate-500">Tingkat Disetujui</span>
                    <span class="text-emerald-600"><?= $izin_pct_approved ?>%</span>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($active_tab === 'ibadah'): ?>
        <div class="card-m3 !p-5 !mb-6 shadow-sm border-blue-50/50">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <div>
                    <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest leading-none">Filter Periode</h3>
                    <p class="text-[0.6rem] font-bold text-slate-400 uppercase mt-1">Rekap Ibadah</p>
                </div>
            </div>

            <form action="" method="GET" class="space-y-3">
                <input type="hidden" name="page" value="rekap">
                <input type="hidden" name="tab" value="ibadah">
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest px-1">Mulai</label>
                        <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>"
                            class="w-full bg-slate-50 border-none rounded-xl p-3 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20">
                    </div>
                    <div class="space-y-1">
                        <label class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest px-1">Selesai</label>
                        <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>"
                            class="w-full bg-slate-50 border-none rounded-xl p-3 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20">
                    </div>
                </div>
                <button type="submit" class="btn-premium w-full !py-3 text-[0.7rem] !rounded-xl">
                    <i class="fas fa-sync-alt mr-2"></i> Perbarui Data
                </button>
            </form>
        </div>

        <div class="grid grid-cols-1 gap-3 mb-4">
            <div class="card-m3 !p-0 overflow-hidden border-indigo-100/40">
                <div class="p-4 flex items-center justify-between border-b border-slate-50 bg-slate-50/30">
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-xs shadow-lg shadow-indigo-100">
                            <i class="fas fa-chart-pie"></i>
                        </div>
                        <h3 class="text-[0.65rem] font-black text-slate-800 uppercase tracking-widest">Tilawah</h3>
                    </div>
                    <span class="text-[0.52rem] font-black text-slate-400 uppercase"><?= (int) $period_days_total ?> hari</span>
                </div>
                <div class="p-5">
                    <div class="relative h-56 flex items-center justify-center">
                        <canvas id="ibadahTilawahDonut"></canvas>
                        <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                            <span class="text-2xl font-black text-indigo-600 tracking-tight leading-none"><?= $ibadah_done_pct['tilawah'] ?>%</span>
                            <span class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest mt-1">Tilawah</span>
                        </div>
                    </div>
                    <div class="mt-4 grid grid-cols-1 gap-2 text-[0.55rem] font-bold uppercase tracking-wider">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2 text-slate-500">
                                <div class="w-2 h-2 rounded-full bg-indigo-500"></div>
                                <span>Tilawah</span>
                            </div>
                            <span class="text-indigo-600"><?= $ibadah_done_pct['tilawah'] ?>% (<?= (int) $ibadah_done_days['tilawah'] ?>)</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2 text-slate-500">
                                <div class="w-2 h-2 rounded-full bg-slate-300"></div>
                                <span>Tidak Tilawah</span>
                            </div>
                            <span class="text-slate-500"><?= $ibadah_not_done_pct['tilawah'] ?>% (<?= (int) $ibadah_not_done_days['tilawah'] ?>)</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-m3 !p-0 overflow-hidden border-blue-100/40">
                <div class="p-4 flex items-center justify-between border-b border-slate-50 bg-slate-50/30">
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-lg bg-blue-600 text-white flex items-center justify-center text-xs shadow-lg shadow-blue-100">
                            <i class="fas fa-chart-pie"></i>
                        </div>
                        <h3 class="text-[0.65rem] font-black text-slate-800 uppercase tracking-widest">Sholat</h3>
                    </div>
                    <span class="text-[0.52rem] font-black text-slate-400 uppercase"><?= (int) $period_days_total ?> hari</span>
                </div>
                <div class="p-5">
                    <div class="relative h-56 flex items-center justify-center">
                        <canvas id="ibadahSholatDonut"></canvas>
                        <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                            <span class="text-2xl font-black text-blue-600 tracking-tight leading-none"><?= $ibadah_done_pct['sholat'] ?>%</span>
                            <span class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest mt-1">Sholat</span>
                        </div>
                    </div>
                    <div class="mt-4 grid grid-cols-1 gap-2 text-[0.55rem] font-bold uppercase tracking-wider">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2 text-slate-500">
                                <div class="w-2 h-2 rounded-full bg-blue-500"></div>
                                <span>Sholat</span>
                            </div>
                            <span class="text-blue-600"><?= $ibadah_done_pct['sholat'] ?>% (<?= (int) $ibadah_done_days['sholat'] ?>)</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2 text-slate-500">
                                <div class="w-2 h-2 rounded-full bg-slate-300"></div>
                                <span>Tidak Sholat</span>
                            </div>
                            <span class="text-slate-500"><?= $ibadah_not_done_pct['sholat'] ?>% (<?= (int) $ibadah_not_done_days['sholat'] ?>)</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-m3 !p-0 overflow-hidden border-violet-100/40">
                <div class="p-4 flex items-center justify-between border-b border-slate-50 bg-slate-50/30">
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-lg bg-violet-600 text-white flex items-center justify-center text-xs shadow-lg shadow-violet-100">
                            <i class="fas fa-chart-pie"></i>
                        </div>
                        <h3 class="text-[0.65rem] font-black text-slate-800 uppercase tracking-widest">Qiyamul</h3>
                    </div>
                    <span class="text-[0.52rem] font-black text-slate-400 uppercase"><?= (int) $period_days_total ?> hari</span>
                </div>
                <div class="p-5">
                    <div class="relative h-56 flex items-center justify-center">
                        <canvas id="ibadahQiyamulDonut"></canvas>
                        <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                            <span class="text-2xl font-black text-violet-600 tracking-tight leading-none"><?= $ibadah_done_pct['quyamul_lail'] ?>%</span>
                            <span class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest mt-1">Qiyamul</span>
                        </div>
                    </div>
                    <div class="mt-4 grid grid-cols-1 gap-2 text-[0.55rem] font-bold uppercase tracking-wider">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2 text-slate-500">
                                <div class="w-2 h-2 rounded-full bg-violet-500"></div>
                                <span>Qiyamul</span>
                            </div>
                            <span class="text-violet-600"><?= $ibadah_done_pct['quyamul_lail'] ?>% (<?= (int) $ibadah_done_days['quyamul_lail'] ?>)</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2 text-slate-500">
                                <div class="w-2 h-2 rounded-full bg-slate-300"></div>
                                <span>Tidak Qiyamul</span>
                            </div>
                            <span class="text-slate-500"><?= $ibadah_not_done_pct['quyamul_lail'] ?>% (<?= (int) $ibadah_not_done_days['quyamul_lail'] ?>)</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-m3 !p-4">
            <div class="flex items-center justify-between mb-3">
                <p class="text-[0.62rem] font-black text-indigo-600 uppercase tracking-widest">Ringkasan Ibadah</p>
                <p class="text-[0.58rem] font-black text-slate-400 uppercase"><?= (int) $ibadah_total ?> total laporan</p>
            </div>
            <div class="space-y-2 text-xs font-bold">
                <div class="flex items-center justify-between"><span class="text-slate-500">Total Halaman Tilawah</span><span class="text-slate-800"><?= (int) $ibadah_counts['tilawah_pages'] ?></span></div>
                <div class="flex items-center justify-between"><span class="text-slate-500">Total Rakaat Qiyamul</span><span class="text-slate-800"><?= (int) $ibadah_counts['qiyamul_rakaat'] ?></span></div>
                <div class="flex items-center justify-between"><span class="text-slate-500">Centang Sholat Fardhu</span><span class="text-slate-800"><?= (int) $ibadah_counts['sholat_fardhu'] ?></span></div>
                <div class="flex items-center justify-between"><span class="text-slate-500">Centang Sholat Rawatib</span><span class="text-slate-800"><?= (int) $ibadah_counts['sholat_rawatib'] ?></span></div>
                <div class="flex items-center justify-between"><span class="text-slate-500">Centang Sholat Dhuha</span><span class="text-slate-800"><?= (int) $ibadah_counts['sholat_dhuha'] ?></span></div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
(function() {
    function initRekapCharts() {
        if (typeof Chart === 'undefined') {
            setTimeout(initRekapCharts, 100);
            return;
        }

        Chart.defaults.font.family = "'Poppins', sans-serif";
        Chart.defaults.font.weight = '700';
        Chart.defaults.color = '#94a3b8';

        // 1. Absen Donut
        const absenCanvas = document.getElementById('donutChart');
        if (absenCanvas) {
            const oldChart = Chart.getChart(absenCanvas);
            if (oldChart) oldChart.destroy();

            const donutCtx = absenCanvas.getContext('2d');
            new Chart(donutCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Hadir', 'Terlambat', 'Izin/Sakit', 'Alpha'],
                    datasets: [{
                        data: [
                            <?= (int) $attendance_stats['Hadir'] ?>,
                            <?= (int) $attendance_stats['Terlambat'] ?>,
                            <?= (int) ($attendance_stats['Izin'] + $attendance_stats['Sakit']) ?>,
                            <?= (int) $attendance_stats['Alpha'] ?>
                        ],
                        backgroundColor: ['#3b82f6', '#f59e0b', '#10b981', '#ef4444'],
                        borderWidth: 0,
                        hoverOffset: 15,
                        borderRadius: 8,
                        spacing: 5
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '75%',
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#1e293b',
                            callbacks: {
                                label: function (item) {
                                    const val = item.raw || 0;
                                    const total = item.dataset.data.reduce((a, b) => a + b, 0);
                                    const pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0.0';
                                    return ` ${item.label}: ${val} Hari (${pct}%)`;
                                }
                            }
                        }
                    }
                }
            });
        }

        // 2. Jurnal Donut
        const journalCanvas = document.getElementById('journalDonutChart');
        if (journalCanvas) {
            const oldChart = Chart.getChart(journalCanvas);
            if (oldChart) oldChart.destroy();

            new Chart(journalCanvas.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: ['Tidak Isi', 'Mengganti', 'Mendampingi', 'PIC'],
                    datasets: [{
                        data: [
                            <?= (int) $journal_tidak_isi ?>,
                            <?= (int) $journal_mengganti_donut ?>,
                            <?= (int) $journal_mendampingi_donut ?>,
                            <?= (int) $journal_pic_donut ?>
                        ],
                        backgroundColor: ['#ef4444', '#f59e0b', '#8b5cf6', '#3b82f6'],
                        borderWidth: 0,
                        hoverOffset: 12,
                        borderRadius: 8,
                        spacing: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '75%',
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#1e293b',
                            callbacks: {
                                label: function (item) {
                                    const val = item.raw || 0;
                                    const total = item.dataset.data.reduce((a, b) => a + b, 0);
                                    const pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0.0';
                                    return ` ${item.label}: ${val} slot (${pct}%)`;
                                }
                            }
                        }
                    }
                }
            });
        }

        // 3. Ibadah Donuts
        const createIbadahDonut = (canvasId, doneDays, notDoneDays, doneColor, notDoneColor, doneLabel, notDoneLabel) => {
            const canvas = document.getElementById(canvasId);
            if (!canvas) return;

            const oldChart = Chart.getChart(canvas);
            if (oldChart) oldChart.destroy();

            new Chart(canvas.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: [doneLabel, notDoneLabel],
                    datasets: [{
                        data: [doneDays, notDoneDays],
                        backgroundColor: [doneColor, notDoneColor],
                        borderWidth: 0,
                        hoverOffset: 12,
                        borderRadius: 8,
                        spacing: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '75%',
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#1e293b',
                            callbacks: {
                                label: function (item) {
                                    const val = item.raw || 0;
                                    const total = item.dataset.data.reduce((a, b) => a + b, 0);
                                    const pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0.0';
                                    return ` ${item.label}: ${val} hari (${pct}%)`;
                                }
                            }
                        }
                    }
                }
            });
        };

        createIbadahDonut(
            'ibadahTilawahDonut',
            <?= (int) $ibadah_done_days['tilawah'] ?>,
            <?= (int) $ibadah_not_done_days['tilawah'] ?>,
            '#6366f1',
            '#e2e8f0',
            'Tilawah',
            'Tidak Tilawah'
        );
        createIbadahDonut(
            'ibadahSholatDonut',
            <?= (int) $ibadah_done_days['sholat'] ?>,
            <?= (int) $ibadah_not_done_days['sholat'] ?>,
            '#3b82f6',
            '#e2e8f0',
            'Sholat',
            'Tidak Sholat'
        );
        createIbadahDonut(
            'ibadahQiyamulDonut',
            <?= (int) $ibadah_done_days['quyamul_lail'] ?>,
            <?= (int) $ibadah_not_done_days['quyamul_lail'] ?>,
            '#8b5cf6',
            '#e2e8f0',
            'Qiyamul',
            'Tidak Qiyamul'
        );

        // 4. Absen Trend Line Chart
        const trendCanvas = document.getElementById('trendChart');
        if (trendCanvas) {
            const oldChart = Chart.getChart(trendCanvas);
            if (oldChart) oldChart.destroy();

            const trendCtx = trendCanvas.getContext('2d');
            const gradient = trendCtx.createLinearGradient(0, 0, 0, 300);
            gradient.addColorStop(0, 'rgba(59, 130, 246, 0.15)');
            gradient.addColorStop(1, 'rgba(59, 130, 246, 0)');

            new Chart(trendCtx, {
                type: 'line',
                data: {
                    labels: <?= json_encode($trend_labels) ?>,
                    datasets: [
                        {
                            label: 'Jam Datang',
                            data: <?= json_encode($trend_data) ?>,
                            borderColor: '#3b82f6',
                            borderWidth: 3,
                            pointBackgroundColor: '#fff',
                            pointBorderColor: '#3b82f6',
                            pointBorderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            tension: 0.4,
                            fill: true,
                            backgroundColor: gradient
                        },
                        {
                            label: 'Batas Jam Kerja',
                            data: <?= json_encode(array_fill(0, count($trend_labels), $threshold_hour)) ?>,
                            borderColor: '#ef4444',
                            borderWidth: 2,
                            borderDash: [5, 5],
                            pointRadius: 0,
                            fill: false
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: false,
                            suggestedMin: 6,
                            suggestedMax: 10,
                            grid: { color: '#f8fafc', drawBorder: false },
                            ticks: {
                                stepSize: 0.5,
                                callback: function (value) {
                                    const h = Math.floor(value);
                                    const m = Math.round((value - h) * 60);
                                    return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
                                }
                            }
                        },
                        x: {
                            grid: { display: false },
                            ticks: { maxRotation: 0, font: { size: 9 } }
                        }
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#1e293b',
                            displayColors: false,
                            callbacks: {
                                label: function (item) {
                                    if (item.datasetIndex === 1 || item.raw === null) return null;
                                    const h = Math.floor(item.raw);
                                    const m = Math.round((item.raw - h) * 60);
                                    return `Jam: ${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')} WIB`;
                                }
                            }
                        }
                    }
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initRekapCharts);
    } else {
        initRekapCharts();
    }
})();
</script>

<style>
    .btn-premium {
        background: linear-gradient(135deg, var(--m3-primary) 0%, var(--m3-primary-strong) 100%);
        box-shadow: 0 12px 24px -14px rgba(95, 168, 255, 0.55);
    }
</style>
