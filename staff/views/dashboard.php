<?php
/**
 * Dashboard View - Staff (REDESIGNED)
 * Modern dashboard with statistics, charts, and quick overview
 */

// Get employee info
$employee_name = $employee['full_name'] ?? $user_name;
$position = $employee['position'] ?? 'Staff';
$unit = $employee['employment_unit'] ?? 'Sekolah';

// Get today's attendance
$today_attendance = null;
if ($employee) {
    $stmt = $pdo->prepare("SELECT * FROM attendance_records 
        WHERE employee_id = ? AND attendance_date = CURDATE()");
    $stmt->execute([$employee['id']]);
    $today_attendance = $stmt->fetch();
}

// Get this month's attendance stats
$month_stats = ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'alpha' => 0];
if ($employee) {
    $stmt = $pdo->prepare("SELECT status, COUNT(*) as cnt FROM attendance_records 
        WHERE employee_id = ? AND MONTH(attendance_date) = MONTH(CURDATE())
        GROUP BY status");
    $stmt->execute([$employee['id']]);
    while ($row = $stmt->fetch()) {
        $month_stats[strtolower($row['status'])] = $row['cnt'];
    }
}
$total_days = array_sum($month_stats) ?: 1;

// Get journal stats - JP based (Sync with Menu Jurnal)
$journal_total_jp = 0;
if ($employee) {
    $period_start = get_setting('journal_start_date', date('Y-01-01'));
    $period_end = get_setting('journal_end_date', date('Y-12-31'));

    // Total JP for Submitted journals in current period
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(COALESCE(ts.hours_count, 1)), 0) 
        FROM staff_journals tj
        LEFT JOIN staff_schedules ts ON tj.schedule_id = ts.id
        WHERE tj.employee_id = ? 
          AND tj.journal_date BETWEEN ? AND ?
          AND tj.status = 'Submitted'
    ");
    $stmt->execute([$employee['id'], $period_start, $period_end]);
    $journal_total_jp = (int) $stmt->fetchColumn();
}

// Get leave balance (sum of all types)
$leave_remaining = 0;
if ($employee) {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(remaining_leave), 0) FROM employee_leaves 
        WHERE employee_id = ? AND year = YEAR(CURDATE())");
    $stmt->execute([$employee['id']]);
    $leave_remaining = $stmt->fetchColumn() ?: 0;
}

// Get pending leave requests
$pending_leaves = 0;
if ($employee) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM leave_requests 
        WHERE employee_id = ? AND status = 'Pending'");
    $stmt->execute([$employee['id']]);
    $pending_leaves = $stmt->fetchColumn();
}

// Get today's schedule count
$today_schedule_count = 0;
$today = date('l');
$day_map = ['Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu', 'Sunday' => 'Minggu'];
$today_id = $day_map[$today] ?? $today;
if ($employee) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM staff_schedules WHERE employee_id = ? AND day = ? AND status = 'Approved'");
    $stmt->execute([$employee['id'], $today_id]);
    $today_schedule_count = $stmt->fetchColumn();
}

// Today's ibadah status for dashboard quick cards
$today_ibadah_status = [
    'tilawah' => false,
    'sholat' => false,
    'quyamul_lail' => false
];
if ($employee) {
    try {
        ensure_ibadah_reports_table();
        $stmt = $pdo->prepare("
            SELECT report_type
            FROM ibadah_reports
            WHERE employee_id = ?
              AND report_date = CURDATE()
        ");
        $stmt->execute([(int) $employee['id']]);
        $submitted_types = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $today_ibadah_status['tilawah'] = in_array('tilawah', $submitted_types, true);
        $today_ibadah_status['sholat'] = in_array('sholat', $submitted_types, true);
        $today_ibadah_status['quyamul_lail'] = in_array('quyamul_lail', $submitted_types, true);
    } catch (Exception $e) {
        // Keep dashboard alive in permissive mode.
    }
}
?>


<!-- ============================================ -->
<!-- SECTION 1: WELCOME GREETING (matching ref)  -->
<!-- ============================================ -->
<div style="padding: 0 1rem; padding-top: 1.5rem; padding-bottom: 1rem;">
    <div class="flex items-start justify-between animate-slide-up">
        <div>
            <p class="text-[0.75rem] font-semibold text-white/70 leading-none mb-1">Halo 👋</p>
            <h2 class="text-xl font-bold text-white tracking-tight leading-tight"><?= htmlspecialchars($employee_name) ?></h2>
            <p class="text-[0.65rem] text-white/50 font-semibold mt-1"><?= htmlspecialchars($position) ?> · <?= date('d F Y') ?></p>
        </div>
        <!-- Profile photo on the right (like reference) -->
        <div class="w-14 h-14 rounded-2xl overflow-hidden border-2 border-white/30 shadow-lg flex-shrink-0 mt-1"
             style="box-shadow: 0 8px 20px rgba(0,0,0,0.15);">
            <?php if ($user_photo && $user_photo !== 'default.png'): ?>
                <img src="<?= APP_URL ?>/uploads/users/<?= htmlspecialchars($user_photo) ?>" 
                     class="w-full h-full object-cover">
            <?php else: ?>
                <div class="w-full h-full bg-white/20 flex items-center justify-center text-white font-black text-lg">
                    <?= $user_initial ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- SECTION 2: QUICK ACTION ROW (floating card) -->
<!-- ============================================ -->
<div style="padding: 0 1rem; margin-bottom: 0.75rem;">
    <div class="animate-slide-up delay-1 mobile-muted-card" style="border-radius:1.35rem; padding: 1rem;">
        <div class="flex items-center justify-between mb-3 px-1">
            <div>
                <p class="text-[0.58rem] font-black text-slate-400 uppercase tracking-[0.22em]">Akses Cepat</p>
                <p class="text-[0.65rem] font-bold text-slate-500 mt-1">Menu yang paling sering dipakai hari ini</p>
            </div>
            <span class="soft-chip" style="background:var(--guru-accent-amber-soft); color:var(--guru-accent-amber);">Aktif</span>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <?php
            $quick_actions = [
                ['icon' => 'fa-fingerprint', 'label' => 'Absen', 'url' => '?page=absen', 'bg' => 'linear-gradient(135deg, var(--m3-primary-tonal), var(--m3-primary-tonal-strong))', 'color' => 'var(--m3-primary-strong)'],
                ['icon' => 'fa-book-open', 'label' => 'Jurnal', 'url' => '?page=jurnal', 'bg' => 'linear-gradient(135deg, var(--guru-accent-violet-soft), #ede9fe)', 'color' => 'var(--guru-accent-violet)'],
                ['icon' => 'fa-calendar-days', 'label' => 'Jadwal', 'url' => '?page=jadwal', 'bg' => 'linear-gradient(135deg, var(--guru-accent-amber-soft), #ffedd5)', 'color' => 'var(--guru-accent-amber)'],
            ];
            foreach ($quick_actions as $action): ?>
                <a href="<?= $action['url'] ?>" class="flex flex-col items-center gap-2 group rounded-[1.15rem] py-2.5">
                    <div class="w-14 h-14 rounded-2xl flex items-center justify-center shadow-sm transition-all group-active:scale-90"
                        style="background: <?= $action['bg'] ?>;">
                        <i class="fas <?= $action['icon'] ?> text-xl" style="color:<?= $action['color'] ?>;"></i>
                    </div>
                    <span class="text-[0.6rem] font-bold text-slate-500 uppercase tracking-wide"><?= $action['label'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- SECTION 3: PWA INSTALL RECOMMENDATION CARD  -->
<!-- ============================================ -->
<div id="pwaInstallCard" style="padding: 0 1rem; margin-bottom: 0.75rem;">
    <div class="animate-slide-up delay-2 mobile-muted-card border border-blue-100" style="border-radius:1.25rem; padding: 1rem;">
        <div class="flex items-start gap-3">
            <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                <i class="fas fa-mobile-screen-button text-lg"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[0.58rem] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Rekomendasi</p>
                <p id="pwaInstallTitle" class="text-[0.8rem] font-bold text-slate-800 leading-tight">Install Aplikasi Staff</p>
                <p id="pwaInstallDescription" class="text-[0.65rem] font-semibold text-slate-500 mt-1 leading-relaxed">
                    Biar lebih cepat dibuka dari homescreen dan tampil seperti aplikasi.
                </p>
                <div class="flex items-center gap-2 mt-3">
                    <button type="button" id="pwaInstallButton"
                        class="px-3.5 py-2 rounded-xl bg-blue-600 text-white text-[0.62rem] font-black uppercase tracking-wider shadow-lg shadow-blue-200">
                        Install Sekarang
                    </button>
                    <button type="button" id="pwaInstallLaterButton"
                        class="px-3.5 py-2 rounded-xl bg-slate-100 text-slate-500 text-[0.62rem] font-black uppercase tracking-wider">
                        Nanti
                    </button>
                </div>
                <p id="pwaInstallHint" class="text-[0.6rem] font-semibold text-slate-400 mt-2 leading-relaxed">
                    Menunggu prompt install dari browser...
                </p>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- SECTION 3: STATUS ATTENDANCE TODAY (banner) -->
<!-- ============================================ -->
<div style="padding: 0 1rem; margin-bottom: 0.75rem;">
    <div class="animate-slide-up delay-2" style="background: linear-gradient(135deg, var(--m3-primary-strong), var(--m3-primary)); border-radius:1.25rem; padding: 1.1rem 1.25rem; position:relative; overflow:hidden; box-shadow: 0 14px 28px rgba(51,140,255,0.24);">
        <!-- decorative circles -->
        <div style="position:absolute;right:-20px;top:-20px;width:80px;height:80px;background:rgba(255,255,255,0.06);border-radius:50%;"></div>
        <div style="position:absolute;right:30px;bottom:-30px;width:60px;height:60px;background:rgba(255,255,255,0.04);border-radius:50%;"></div>
        <div class="flex items-center justify-between relative z-10">
            <div>
                <p class="text-[0.6rem] font-bold text-white/50 uppercase tracking-widest mb-0.5">Status Hari Ini</p>
                <?php if ($today_attendance && $today_attendance['check_in_time']): ?>
                    <p class="text-sm font-bold text-white">✅ Sudah Check In</p>
                    <p class="text-[0.65rem] text-white/60 mt-0.5">
                        <?= date('H:i', strtotime($today_attendance['check_in_time'])) ?> WIB
                        <?= ($today_attendance['check_out_time'] ? ' · Pulang ' . date('H:i', strtotime($today_attendance['check_out_time'])) : '') ?>
                    </p>
                <?php else: ?>
                    <p class="text-sm font-bold text-white">⏰ Belum Check In</p>
                    <p class="text-[0.65rem] text-white/60 mt-0.5">Segera lakukan absensi</p>
                <?php endif; ?>
            </div>
            <div style="background:rgba(255,255,255,0.12);padding:0.6rem 1rem;border-radius:0.875rem;text-align:center;">
                <p class="text-[0.55rem] font-bold text-white/50 uppercase">Kehadiran</p>
                <p class="text-lg font-bold text-white"><?= $month_stats['hadir'] ?><span class="text-[0.6rem] text-white/50 ml-0.5">hr</span></p>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- SECTION 5: LAPORAN IBADAH HARIAN          -->
<!-- ============================================ -->
<div style="padding: 0 1rem; margin-bottom: 0.75rem;">
    <p class="text-[0.62rem] font-black text-slate-400 uppercase tracking-[0.16em] mb-2 px-1">Laporan Ibadah Harian</p>
    <div class="grid grid-cols-3 gap-3">
        <?php
        $ibadah_cards = [
            [
                'type' => 'tilawah',
                'label' => 'Tilawah',
                'icon' => 'fa-book-open-reader',
                'done' => !empty($today_ibadah_status['tilawah'])
            ],
            [
                'type' => 'sholat',
                'label' => 'Sholat',
                'icon' => 'fa-mosque',
                'done' => !empty($today_ibadah_status['sholat'])
            ],
            [
                'type' => 'quyamul_lail',
                'label' => 'Qiyamul Lail',
                'icon' => 'fa-moon',
                'done' => !empty($today_ibadah_status['quyamul_lail'])
            ]
        ];
        foreach ($ibadah_cards as $card):
        ?>
            <button
                type="button"
                class="ibadah-dash-card rounded-3xl border bg-white p-3.5 text-center shadow-sm active:scale-95 <?= $card['done'] ? 'is-done border-emerald-200 bg-emerald-50/70' : 'border-slate-200' ?>"
                data-report-type="<?= $card['type'] ?>"
                data-done="<?= $card['done'] ? '1' : '0' ?>"
                data-icon="fa <?= $card['icon'] ?>"
                data-label="<?= htmlspecialchars($card['label'], ENT_QUOTES) ?>"
            >
                <div class="ibadah-dash-icon-wrap w-14 h-14 rounded-2xl mx-auto flex items-center justify-center <?= $card['done'] ? 'bg-emerald-100 text-emerald-600' : 'bg-slate-100 text-[#3f6dc3]' ?>">
                    <i class="ibadah-dash-icon fas <?= $card['done'] ? 'fa-check' : $card['icon'] ?> text-xl"></i>
                </div>
                <p class="ibadah-dash-label text-[0.56rem] font-black uppercase tracking-wide mt-2 <?= $card['done'] ? 'text-emerald-700' : 'text-slate-600' ?>">
                    <?= $card['done'] ? ('✓ ' . strtoupper($card['label'])) : strtoupper($card['label']) ?>
                </p>
            </button>
        <?php endforeach; ?>
    </div>
</div>

<!-- ============================================ -->
<!-- SECTION 6: MAIN FEATURE MENU GRID         -->
<!-- ============================================ -->
<div style="padding: 0 1rem; margin-bottom: 1rem;">
    <p class="text-[0.6rem] font-bold text-slate-400 uppercase tracking-widest mb-2 px-1">Menu Utama</p>
    <div class="animate-slide-up delay-2 mobile-muted-card" style="border-radius:1.35rem; padding: 1rem;">
        <div class="grid grid-cols-4 gap-2">
            <?php
            $menus = [
                ['icon'=>'fa-book-open', 'label'=>'Jurnal', 'url'=>'?page=jurnal', 'bg'=>'linear-gradient(135deg, var(--guru-accent-violet-soft), #ede9fe)', 'color'=>'var(--guru-accent-violet)', 'ring'=>'rgba(139,92,246,0.12)'],
                ['icon'=>'fa-fingerprint', 'label'=>'Absen', 'url'=>'?page=absen', 'bg'=>'linear-gradient(135deg, var(--m3-primary-tonal), var(--m3-primary-tonal-strong))', 'color'=>'var(--m3-primary-strong)', 'ring'=>'rgba(95,168,255,0.15)'],
                ['icon'=>'fa-calendar-days', 'label'=>'Jadwal', 'url'=>'?page=jadwal', 'bg'=>'linear-gradient(135deg, var(--guru-accent-amber-soft), #ffedd5)', 'color'=>'var(--guru-accent-amber)', 'ring'=>'rgba(245,158,11,0.14)'],
                ['icon'=>'fa-umbrella-beach', 'label'=>'Cuti', 'url'=>'?page=cuti', 'bg'=>'linear-gradient(135deg, var(--guru-accent-cyan-soft), #dff7ff)', 'color'=>'var(--guru-accent-cyan)', 'ring'=>'rgba(14,165,233,0.14)'],
                ['icon'=>'fa-chart-bar', 'label'=>'Rekap', 'url'=>'?page=rekap', 'bg'=>'linear-gradient(135deg, var(--guru-accent-emerald-soft), #dff7ee)', 'color'=>'var(--guru-accent-emerald)', 'ring'=>'rgba(16,185,129,0.14)'],
                ['icon'=>'fa-user-circle', 'label'=>'Profil', 'url'=>'?page=akun', 'bg'=>'linear-gradient(135deg, #fff7ed, #ffedd5)', 'color'=>'var(--guru-accent-amber)', 'ring'=>'rgba(249,115,22,0.14)'],
                ['icon'=>'fa-file-circle-check', 'label'=>'Izin', 'url'=>'?page=izin', 'bg'=>'linear-gradient(135deg, var(--guru-accent-emerald-soft), #e8fff6)', 'color'=>'var(--guru-accent-emerald)', 'ring'=>'rgba(16,185,129,0.14)'],
                ['icon'=>'fa-user-clock', 'label'=>'Siswa', 'url'=>'?page=keterlambatan', 'bg'=>'linear-gradient(135deg, #fff1f2, #ffe4e6)', 'color'=>'var(--guru-accent-rose)', 'ring'=>'rgba(244,63,94,0.14)'],
            ];
            foreach ($menus as $m): ?>
            <a href="<?= $m['url'] ?>" class="flex flex-col items-center gap-2 py-3 px-1.5 group btn-press rounded-[1.15rem] border border-white/70 bg-white/72 backdrop-blur-sm" style="box-shadow: 0 12px 24px -24px <?= $m['ring'] ?>;">
                <div class="w-12 h-12 rounded-2xl flex items-center justify-center shadow-sm" style="background: <?= $m['bg'] ?>;">
                    <i class="fas <?= $m['icon'] ?> text-lg" style="color:<?= $m['color'] ?>;"></i>
                </div>
                <span class="text-[0.55rem] font-bold text-slate-500 uppercase tracking-wide text-center"><?= $m['label'] ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- SECTION 7: STATS SUMMARY CARD             -->
<!-- ============================================ -->
<div style="padding: 0 1rem; padding-bottom: 1.5rem;">
    <div class="animate-slide-up delay-3 mobile-muted-card" style="border-radius:1.35rem; padding: 1rem;">
        <p class="text-[0.6rem] font-bold text-slate-400 uppercase tracking-widest mb-3">Statistik Bulan Ini</p>
        <div class="grid grid-cols-3 gap-3">
            <div class="text-center rounded-2xl px-2 py-3" style="background:linear-gradient(180deg, var(--m3-primary-tonal), rgba(255,255,255,0.92));">
                <div class="text-xl font-bold text-slate-800"><?= $month_stats['hadir'] ?></div>
                <div class="text-[0.5rem] font-bold uppercase" style="color:var(--m3-primary-strong);">Hadir</div>
            </div>
            <div class="text-center rounded-2xl px-2 py-3" style="background:linear-gradient(180deg, var(--guru-accent-violet-soft), rgba(255,255,255,0.92));">
                <div class="text-xl font-bold text-slate-800"><?= $journal_total_jp ?></div>
                <div class="text-[0.5rem] font-bold uppercase" style="color:var(--guru-accent-violet);">JP Jurnal</div>
            </div>
            <div class="text-center rounded-2xl px-2 py-3" style="background:linear-gradient(180deg, var(--guru-accent-amber-soft), rgba(255,255,255,0.92));">
                <div class="text-xl font-bold text-slate-800"><?= $leave_remaining ?></div>
                <div class="text-[0.5rem] font-bold uppercase" style="color:var(--guru-accent-amber);">Sisa Cuti</div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODALS UNTUK IBADAH HARIAN DARI DASHBOARD    -->
<!-- ============================================ -->
<!-- Modal Tilawah -->
<div id="modalTilawah" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeModal('modalTilawah')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-md p-6 shadow-2xl animate-scale-up">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-lg">
                        <i class="fas fa-book-open-reader"></i>
                    </div>
                    <h3 class="text-lg font-black text-slate-800">Tilawah Al-Qur'an</h3>
                </div>
                <button type="button" onclick="closeModal('modalTilawah')" class="text-slate-400 hover:text-slate-600"><i class="fas fa-times text-xl"></i></button>
            </div>
            <form id="formTilawah" class="space-y-4">
                <input type="hidden" name="action" value="submit_tilawah">
                <input type="hidden" name="report_date" value="<?= date('Y-m-d') ?>">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                
                <div class="space-y-3">
                    <label class="block text-[0.65rem] font-black text-slate-400 uppercase tracking-widest mb-2 px-1">Jenis Tilawah</label>
                    <div class="grid grid-cols-1 gap-3">
                        <label class="relative flex items-center justify-between p-3.5 rounded-2xl border-2 border-slate-100 bg-white cursor-pointer hover:shadow-md transition-all">
                            <input type="checkbox" name="tilawah_types[]" value="Murojaah" class="peer sr-only">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400 peer-checked:bg-indigo-100 peer-checked:text-indigo-600 transition-colors">
                                    <i class="fas fa-book-open"></i>
                                </div>
                                <span class="text-sm font-bold text-slate-600 peer-checked:text-indigo-700 transition-colors">Murojaah</span>
                            </div>
                            <div class="w-6 h-6 rounded-full border-2 border-slate-200 flex items-center justify-center peer-checked:border-indigo-600 peer-checked:bg-indigo-600 transition-all">
                                <i class="fas fa-check text-white text-[0.6rem] opacity-0 peer-checked:opacity-100 transition-opacity"></i>
                            </div>
                            <div class="absolute inset-0 border-2 border-indigo-600 rounded-2xl opacity-0 peer-checked:opacity-100 transition-opacity pointer-events-none"></div>
                        </label>

                        <label class="relative flex items-center justify-between p-3.5 rounded-2xl border-2 border-slate-100 bg-white cursor-pointer hover:shadow-md transition-all">
                            <input type="checkbox" name="tilawah_types[]" value="Dengar Murotal" class="peer sr-only">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400 peer-checked:bg-indigo-100 peer-checked:text-indigo-600 transition-colors">
                                    <i class="fas fa-headphones"></i>
                                </div>
                                <span class="text-sm font-bold text-slate-600 peer-checked:text-indigo-700 transition-colors">Dengar Murotal</span>
                            </div>
                            <div class="w-6 h-6 rounded-full border-2 border-slate-200 flex items-center justify-center peer-checked:border-indigo-600 peer-checked:bg-indigo-600 transition-all">
                                <i class="fas fa-check text-white text-[0.6rem] opacity-0 peer-checked:opacity-100 transition-opacity"></i>
                            </div>
                            <div class="absolute inset-0 border-2 border-indigo-600 rounded-2xl opacity-0 peer-checked:opacity-100 transition-opacity pointer-events-none"></div>
                        </label>

                        <label class="relative flex items-center justify-between p-3.5 rounded-2xl border-2 border-slate-100 bg-white cursor-pointer hover:shadow-md transition-all">
                            <input type="checkbox" name="tilawah_types[]" value="Tilawah" class="peer sr-only">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400 peer-checked:bg-indigo-100 peer-checked:text-indigo-600 transition-colors">
                                    <i class="fas fa-quran"></i>
                                </div>
                                <span class="text-sm font-bold text-slate-600 peer-checked:text-indigo-700 transition-colors">Tilawah</span>
                            </div>
                            <div class="w-6 h-6 rounded-full border-2 border-slate-200 flex items-center justify-center peer-checked:border-indigo-600 peer-checked:bg-indigo-600 transition-all">
                                <i class="fas fa-check text-white text-[0.6rem] opacity-0 peer-checked:opacity-100 transition-opacity"></i>
                            </div>
                            <div class="absolute inset-0 border-2 border-indigo-600 rounded-2xl opacity-0 peer-checked:opacity-100 transition-opacity pointer-events-none"></div>
                        </label>
                    </div>
                </div>
                <button type="submit" class="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-black uppercase tracking-wider shadow-lg shadow-indigo-500/20 active:scale-95 transition-all">Simpan Laporan</button>
            </form>
        </div>
    </div>
</div>

<!-- Modal Sholat -->
<div id="modalSholat" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeModal('modalSholat')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-md p-6 shadow-2xl animate-scale-up">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg">
                        <i class="fas fa-mosque"></i>
                    </div>
                    <h3 class="text-lg font-black text-slate-800">Sholat Fardhu</h3>
                </div>
                <button type="button" onclick="closeModal('modalSholat')" class="text-slate-400 hover:text-slate-600"><i class="fas fa-times text-xl"></i></button>
            </div>
            <form id="formSholat" class="space-y-5">
                <input type="hidden" name="action" value="submit_sholat">
                <input type="hidden" name="report_date" value="<?= date('Y-m-d') ?>">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <!-- To keep compatibility with quick_submit backend for sholat_fardhu -->
                <input type="hidden" name="sholat_fardhu" value="1">
                
                <div class="space-y-5">
                    <div>
                        <label class="block text-[0.65rem] font-black text-slate-400 uppercase tracking-widest mb-3 px-1">Waktu Sholat</label>
                        <div class="grid grid-cols-3 gap-2">
                            <?php foreach(['Subuh', 'Dzuhur', 'Ashar', 'Maghrib', 'Isya'] as $waktu): ?>
                            <label class="relative cursor-pointer">
                                <input type="checkbox" name="sholat_types[]" value="<?= $waktu ?>" checked class="peer sr-only">
                                <div class="p-2.5 rounded-xl border-2 border-slate-100 bg-white text-center shadow-sm hover:border-emerald-100 transition-all peer-checked:border-emerald-500 peer-checked:bg-emerald-50">
                                    <span class="text-[0.7rem] font-bold text-slate-500 peer-checked:text-emerald-700 transition-colors"><?= $waktu ?></span>
                                </div>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[0.65rem] font-black text-slate-400 uppercase tracking-widest mb-3 px-1">Lokasi Sholat</label>
                        <div class="grid grid-cols-1 gap-3">
                            <?php $is_male = ($employee['gender'] ?? '') === 'Laki-laki'; ?>
                            
                            <label class="relative flex items-center justify-between p-3.5 rounded-2xl border-2 border-slate-100 bg-white cursor-pointer hover:shadow-md transition-all">
                                <input type="checkbox" name="sholat_locations[]" value="Di Masjid" <?= $is_male ? 'checked' : '' ?> class="peer sr-only">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400 peer-checked:bg-emerald-100 peer-checked:text-emerald-600 transition-colors">
                                        <i class="fas fa-mosque"></i>
                                    </div>
                                    <span class="text-sm font-bold text-slate-600 peer-checked:text-emerald-700 transition-colors">Di Masjid</span>
                                </div>
                                <div class="w-6 h-6 rounded-full border-2 border-slate-200 flex items-center justify-center peer-checked:border-emerald-600 peer-checked:bg-emerald-600 transition-all">
                                    <i class="fas fa-check text-white text-[0.6rem] opacity-0 peer-checked:opacity-100 transition-opacity"></i>
                                </div>
                                <div class="absolute inset-0 border-2 border-emerald-600 rounded-2xl opacity-0 peer-checked:opacity-100 transition-opacity pointer-events-none"></div>
                            </label>

                            <label class="relative flex items-center justify-between p-3.5 rounded-2xl border-2 border-slate-100 bg-white cursor-pointer hover:shadow-md transition-all">
                                <input type="checkbox" name="sholat_locations[]" value="Di Rumah" <?= !$is_male ? 'checked' : '' ?> class="peer sr-only">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400 peer-checked:bg-emerald-100 peer-checked:text-emerald-600 transition-colors">
                                        <i class="fas fa-house"></i>
                                    </div>
                                    <span class="text-sm font-bold text-slate-600 peer-checked:text-emerald-700 transition-colors">Di Rumah</span>
                                </div>
                                <div class="w-6 h-6 rounded-full border-2 border-slate-200 flex items-center justify-center peer-checked:border-emerald-600 peer-checked:bg-emerald-600 transition-all">
                                    <i class="fas fa-check text-white text-[0.6rem] opacity-0 peer-checked:opacity-100 transition-opacity"></i>
                                </div>
                                <div class="absolute inset-0 border-2 border-emerald-600 rounded-2xl opacity-0 peer-checked:opacity-100 transition-opacity pointer-events-none"></div>
                            </label>
                        </div>
                    </div>
                </div>
                
                <button type="submit" class="w-full py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-black uppercase tracking-wider shadow-lg shadow-emerald-500/20 active:scale-95 transition-all">Simpan Laporan</button>
            </form>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- DASHBOARD: INTERACTION SCRIPT                -->
<!-- ============================================ -->
<script>
    function openModal(id) {
        const el = document.getElementById(id);
        if(el) el.classList.remove('hidden');
    }
    function closeModal(id) {
        const el = document.getElementById(id);
        if(el) el.classList.add('hidden');
    }

const APP_URL = '<?= APP_URL ?>';
const IBADAH_API_URL = APP_URL + '/api/ibadah_report.php';
const IBADAH_REPORT_DATE = '<?= date('Y-m-d') ?>';
const CSRF_TOKEN = '<?= $_SESSION['csrf_token'] ?? '' ?>';
let deferredGuruPwaPrompt = null;
let hasSeenInstallPromptEvent = false;
const GURU_PWA_INSTALLED_KEY = 'guru_pwa_installed';

function hasSavedPwaInstalledFlag() {
    try {
        return localStorage.getItem(GURU_PWA_INSTALLED_KEY) === '1';
    } catch (e) {
        return false;
    }
}

function savePwaInstalledFlag() {
    try {
        localStorage.setItem(GURU_PWA_INSTALLED_KEY, '1');
    } catch (e) {
        // Ignore storage errors in private mode/restricted browser.
    }
}

function applyIbadahCardState(card, done) {
    const iconWrap = card.querySelector('.ibadah-dash-icon-wrap');
    const iconEl = card.querySelector('.ibadah-dash-icon');
    const labelEl = card.querySelector('.ibadah-dash-label');
    const baseIcon = card.dataset.icon || 'fa-circle';
    const baseLabel = String(card.dataset.label || '').toUpperCase();
    card.dataset.done = done ? '1' : '0';

    card.classList.remove('border-emerald-200', 'bg-emerald-50/70', 'border-slate-200');
    if (done) {
        card.classList.add('border-emerald-200', 'bg-emerald-50/70');
        card.classList.add('is-done');
    } else {
        card.classList.add('border-slate-200');
        card.classList.remove('is-done');
    }

    if (iconWrap) {
        iconWrap.classList.remove('bg-emerald-100', 'text-emerald-600', 'bg-slate-100', 'text-[#3f6dc3]');
        if (done) {
            iconWrap.classList.add('bg-emerald-100', 'text-emerald-600');
        } else {
            iconWrap.classList.add('bg-slate-100', 'text-[#3f6dc3]');
        }
    }

    if (iconEl) {
        iconEl.className = done
            ? 'ibadah-dash-icon fas fa-check text-xl'
            : ('ibadah-dash-icon fas ' + baseIcon + ' text-xl');
    }

    if (labelEl) {
        labelEl.classList.remove('text-emerald-700', 'text-slate-600');
        labelEl.classList.add(done ? 'text-emerald-700' : 'text-slate-600');
        labelEl.textContent = done ? ('✓ ' + baseLabel) : baseLabel;
    }
}

async function refreshIbadahCards() {
    const cards = document.querySelectorAll('.ibadah-dash-card');
    if (!cards.length) {
        return;
    }

    try {
        const response = await fetch(IBADAH_API_URL + '?action=check_today', { credentials: 'same-origin' });
        const json = await response.json();
        if (!json || !json.success) {
            return;
        }

        cards.forEach((card) => {
            const reportType = card.dataset.reportType || '';
            const done = !!json[reportType];
            applyIbadahCardState(card, done);
        });
    } catch (e) {
        // Keep dashboard responsive even when API fails.
    }
}

async function toggleIbadahCard(card) {
    if (card.dataset.busy === '1') {
        return;
    }

    const reportType = card.dataset.reportType || '';
    if (reportType === '') {
        return;
    }

    const isDone = card.dataset.done === '1';
    
    if (!isDone && reportType === 'tilawah') {
        openModal('modalTilawah');
        return;
    }
    if (!isDone && reportType === 'sholat') {
        openModal('modalSholat');
        return;
    }

    const targetDone = !isDone;
    card.dataset.busy = '1';
    applyIbadahCardState(card, targetDone);
    card.classList.remove('check-pop');
    void card.offsetWidth;
    card.classList.add('check-pop');

    const formData = new FormData();
    formData.append('action', isDone ? 'remove_ibadah' : 'quick_submit');
    formData.append('report_type', reportType);
    formData.append('report_date', IBADAH_REPORT_DATE);
    formData.append('csrf_token', CSRF_TOKEN);

    try {
        const response = await fetch(IBADAH_API_URL, {
            method: 'POST',
            credentials: 'same-origin',
            body: formData
        });
        const json = await response.json();
        if (!json || !json.success) {
            applyIbadahCardState(card, isDone);
            return;
        }
    } catch (e) {
        applyIbadahCardState(card, isDone);
    } finally {
        card.dataset.busy = '0';
        setTimeout(() => card.classList.remove('check-pop'), 260);
    }
}

function hidePwaInstallCard() {
    const card = document.getElementById('pwaInstallCard');
    if (card) {
        card.style.display = 'none';
        card.style.opacity = '1';
    }
}

function showPwaInstallCard() {
    const card = document.getElementById('pwaInstallCard');
    if (card) {
        card.style.display = 'block';
        card.style.opacity = '1';
    }
}

function isRunningStandalone() {
    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (standalone) {
        savePwaInstalledFlag();
    }
    return standalone;
}

function detectInstallPlatform() {
    const ua = navigator.userAgent || '';
    const isIOS = /iPhone|iPad|iPod/i.test(ua);
    const isAndroid = /Android/i.test(ua);
    if (isIOS) return 'ios';
    if (isAndroid) return 'android';
    return 'desktop';
}

function getManualInstallGuide() {
    const platform = detectInstallPlatform();
    if (platform === 'ios') {
        return 'Safari: tombol Share > Add to Home Screen.';
    }
    if (platform === 'android') {
        return 'Chrome Android: menu titik tiga > Install app / Add to Home screen.';
    }
    return 'Chrome Desktop: menu browser > Install aplikasi.';
}

function setPwaHint(text) {
    const hint = document.getElementById('pwaInstallHint');
    if (hint) {
        hint.textContent = text;
    }
}

function updatePwaCardState() {
    const installBtn = document.getElementById('pwaInstallButton');
    const laterBtn = document.getElementById('pwaInstallLaterButton');
    const title = document.getElementById('pwaInstallTitle');
    const description = document.getElementById('pwaInstallDescription');

    if (isRunningStandalone() || hasSavedPwaInstalledFlag()) {
        hidePwaInstallCard();
        return;
    }

    showPwaInstallCard();

    if (title) {
        title.textContent = 'Install Aplikasi Staff';
    }
    if (description) {
        description.textContent = 'Biar lebih cepat dibuka dari homescreen dan tampil seperti aplikasi.';
    }
    if (installBtn) {
        installBtn.style.display = 'inline-flex';
    }
    if (laterBtn) {
        laterBtn.textContent = 'Nanti';
    }

    if (deferredGuruPwaPrompt) {
        setPwaHint('Status: siap di-install. Tekan tombol Install Sekarang.');
    } else if (!window.isSecureContext) {
        setPwaHint('Status: install prompt butuh HTTPS (localhost tetap didukung).');
    } else if (hasSeenInstallPromptEvent) {
        setPwaHint('Status: prompt sempat tersedia, tapi sudah ditutup. Coba lagi dari menu browser.');
    } else {
        setPwaHint('Status: browser belum mengirim prompt. ' + getManualInstallGuide());
    }
}

window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    deferredGuruPwaPrompt = event;
    hasSeenInstallPromptEvent = true;
    updatePwaCardState();
});

window.addEventListener('appinstalled', function () {
    deferredGuruPwaPrompt = null;
    savePwaInstalledFlag();
    hidePwaInstallCard();
    updatePwaCardState();
});

document.addEventListener('DOMContentLoaded', function () {
    refreshIbadahCards();
    document.querySelectorAll('.ibadah-dash-card').forEach((card) => {
        card.addEventListener('click', function () {
            toggleIbadahCard(card);
        });
    });

    ['formTilawah', 'formSholat'].forEach(id => {
        const frm = document.getElementById(id);
        if (frm) {
            frm.addEventListener('submit', async function(e) {
                e.preventDefault();
                const formData = new FormData(frm);
                try {
                    const response = await fetch(IBADAH_API_URL, { method: 'POST', body: formData });
                    const result = await response.json();
                    if (result.success) {
                        closeModal(id === 'formTilawah' ? 'modalTilawah' : 'modalSholat');
                        refreshIbadahCards();
                    } else if (typeof Toast !== 'undefined' && Toast.show) {
                        Toast.show(result.message || 'Gagal menyimpan data', 'error');
                    }
                } catch (error) {
                    if (typeof Toast !== 'undefined' && Toast.show) Toast.show('Gagal menghubungi server.', 'error');
                }
            });
        }
    });

    const installBtn = document.getElementById('pwaInstallButton');
    const laterBtn = document.getElementById('pwaInstallLaterButton');

    updatePwaCardState();
    setTimeout(updatePwaCardState, 1200);
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.ready.then(function () {
            updatePwaCardState();
        }).catch(function () {
            updatePwaCardState();
        });
    }

    if (laterBtn) {
        laterBtn.addEventListener('click', function () {
            hidePwaInstallCard();
        });
    }

    if (installBtn) {
        installBtn.addEventListener('click', async function () {
            if (!deferredGuruPwaPrompt) {
                const manualGuide = getManualInstallGuide();
                if (typeof ConfirmModal !== 'undefined') {
                    ConfirmModal.show({
                        title: 'Install Manual',
                        message: manualGuide,
                        confirmText: 'Saya Mengerti',
                        type: 'info',
                        callback: function () {}
                    });
                }
                if (typeof Toast !== 'undefined') {
                    Toast.show(manualGuide, 'info');
                } else {
                    alert(manualGuide);
                }
                return;
            }

            deferredGuruPwaPrompt.prompt();
            let promptChoice = null;
            try {
                promptChoice = await deferredGuruPwaPrompt.userChoice;
            } catch (e) {
                // Ignore; user may dismiss.
            }
            if (promptChoice && promptChoice.outcome === 'accepted') {
                savePwaInstalledFlag();
                hidePwaInstallCard();
            }
            deferredGuruPwaPrompt = null;
            setPwaHint('Prompt install sudah ditampilkan. Lanjutkan dari dialog browser.');
            hidePwaInstallCard();
        });
    }
});

</script>

<style>
    .stagger-1 { animation-delay: 0.1s; opacity:0; animation-fill-mode: forwards; }
    .stagger-2 { animation-delay: 0.2s; opacity:0; animation-fill-mode: forwards; }
    .stagger-3 { animation-delay: 0.3s; opacity:0; animation-fill-mode: forwards; }
    #pwaInstallCard .animate-slide-up { animation-delay: 0.15s; }

    .ibadah-dash-card {
        transition: background-color .22s ease, border-color .22s ease, transform .18s ease, box-shadow .22s ease;
    }
    .ibadah-dash-icon-wrap,
    .ibadah-dash-label,
    .ibadah-dash-icon {
        transition: all .22s ease;
    }
    .ibadah-dash-card.is-done {
        box-shadow: 0 14px 28px -24px rgba(16, 185, 129, 0.65);
    }
    .ibadah-dash-card.check-pop .ibadah-dash-icon-wrap {
        animation: ibadahCheckPop .26s ease;
    }
    @keyframes ibadahCheckPop {
        0% { transform: scale(0.78); }
        70% { transform: scale(1.12); }
        100% { transform: scale(1); }
    }
</style>
