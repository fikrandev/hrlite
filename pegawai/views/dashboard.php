<?php
/**
 * Dashboard View - Pegawai/Staff (REDESIGNED - MIRROR GURU)
 * Modern dashboard with statistics, charts, and quick overview
 */

// Get employee info
$employee_name = $employee['full_name'] ?? $user_name;
$position = $employee['position'] ?? 'Staff';
$unit = $employee['employment_unit'] ?? 'Kantor';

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

// Get journal stats
$journal_week = 0;
$journal_month = 0;
if ($employee) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM staff_journals 
        WHERE employee_id = ? AND YEARWEEK(journal_date) = YEARWEEK(CURDATE())");
    $stmt->execute([$employee['id']]);
    $journal_week = $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM staff_journals 
        WHERE employee_id = ? AND MONTH(journal_date) = MONTH(CURDATE())");
    $stmt->execute([$employee['id']]);
    $journal_month = $stmt->fetchColumn();
}

// Get leave balance
$leave_remaining = 0;
if ($employee) {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(remaining_leave), 0) FROM employee_leaves 
        WHERE employee_id = ? AND year = YEAR(CURDATE())");
    $stmt->execute([$employee['id']]);
    $leave_remaining = $stmt->fetchColumn() ?: 0;
}

// Get today's schedule count for staff
$today_schedule_count = 0;
$today = date('l');
$day_map = ['Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu', 'Sunday' => 'Minggu'];
$today_id = $day_map[$today] ?? $today;
if ($employee) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM staff_schedules WHERE employee_id = ? AND day = ?");
    $stmt->execute([$employee['id'], $today_id]);
    $today_schedule_count = $stmt->fetchColumn();
}
?>

<!-- ============================================ -->
<!-- SECTION 1: WELCOME GREETING  -->
<!-- ============================================ -->
<div style="padding: 0 1rem; padding-top: 1.5rem; padding-bottom: 1rem;">
    <div class="flex items-start justify-between animate-slide-up">
        <div>
            <p class="text-[0.75rem] font-semibold text-white/70 leading-none mb-1">Halo 👋</p>
            <h2 class="text-xl font-bold text-white tracking-tight leading-tight"><?= htmlspecialchars($employee_name) ?></h2>
            <p class="text-[0.65rem] text-white/50 font-semibold mt-1"><?= htmlspecialchars($position) ?> · <?= date('d F Y') ?></p>
        </div>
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
<!-- SECTION 2: QUICK ACTION ROW -->
<!-- ============================================ -->
<div style="padding: 0 1rem; margin-bottom: 0.75rem;">
    <div class="animate-slide-up delay-1 mobile-muted-card" style="border-radius:1.35rem; padding: 1rem;">
        <div class="flex items-center justify-between mb-3 px-1">
            <div>
                <p class="text-[0.58rem] font-black text-slate-400 uppercase tracking-[0.22em]">Akses Cepat</p>
                <p class="text-[0.65rem] font-bold text-slate-500 mt-1">Menu harian staff</p>
            </div>
            <span class="soft-chip" style="background:var(--m3-primary-tonal); color:var(--m3-primary-strong);">Aktif</span>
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
<!-- SECTION 3: STATUS ATTENDANCE TODAY -->
<!-- ============================================ -->
<div style="padding: 0 1rem; margin-bottom: 0.75rem;">
    <div class="animate-slide-up delay-2" style="background: linear-gradient(135deg, var(--m3-primary-strong), var(--m3-primary)); border-radius:1.25rem; padding: 1.1rem 1.25rem; position:relative; overflow:hidden; box-shadow: 0 14px 28px rgba(37,99,235,0.2);">
        <div style="position:absolute;right:-20px;top:-20px;width:80px;height:80px;background:rgba(255,255,255,0.06);border-radius:50%;"></div>
        <div class="flex items-center justify-between relative z-10">
            <div>
                <p class="text-[0.6rem] font-bold text-white/50 uppercase tracking-widest mb-0.5">Status Hari Ini</p>
                <?php if ($today_attendance && $today_attendance['check_in_time']): ?>
                    <p class="text-sm font-bold text-white">✅ Sudah Check In</p>
                    <p class="text-[0.65rem] text-white/60 mt-0.5">
                        <?= date('H:i', strtotime($today_attendance['check_in_time'])) ?> WIB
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
<!-- SECTION 4: MAIN FEATURE MENU GRID -->
<!-- ============================================ -->
<div style="padding: 0 1rem; margin-bottom: 1rem;">
    <p class="text-[0.6rem] font-bold text-slate-400 uppercase tracking-widest mb-2 px-1">Menu Utama</p>
    <div class="animate-slide-up delay-2 mobile-muted-card" style="border-radius:1.35rem; padding: 1rem;">
        <div class="grid grid-cols-4 gap-2">
            <?php
            $menus = [
                ['icon'=>'fa-book-open', 'label'=>'Jurnal', 'url'=>'?page=jurnal', 'bg'=>'linear-gradient(135deg, var(--guru-accent-violet-soft), #ede9fe)', 'color'=>'var(--guru-accent-violet)'],
                ['icon'=>'fa-fingerprint', 'label'=>'Absen', 'url'=>'?page=absen', 'bg'=>'linear-gradient(135deg, var(--m3-primary-tonal), var(--m3-primary-tonal-strong))', 'color'=>'var(--m3-primary-strong)'],
                ['icon'=>'fa-calendar-days', 'label'=>'Jadwal', 'url'=>'?page=jadwal', 'bg'=>'linear-gradient(135deg, var(--guru-accent-amber-soft), #ffedd5)', 'color'=>'var(--guru-accent-amber)'],
                ['icon'=>'fa-umbrella-beach', 'label'=>'Cuti', 'url'=>'?page=cuti', 'bg'=>'linear-gradient(135deg, var(--guru-accent-cyan-soft), #dff7ff)', 'color'=>'var(--guru-accent-cyan)'],
                ['icon'=>'fa-chart-bar', 'label'=>'Rekap', 'url'=>'?page=rekap', 'bg'=>'linear-gradient(135deg, var(--m3-primary-tonal), #eef2ff)', 'color'=>'var(--m3-primary-strong)'],
                ['icon'=>'fa-user-circle', 'label'=>'Profil', 'url'=>'?page=akun', 'bg'=>'linear-gradient(135deg, #fff7ed, #ffedd5)', 'color'=>'var(--guru-accent-amber)'],
                ['icon'=>'fa-file-signature', 'label'=>'Izin', 'url'=>'?page=izin', 'bg'=>'linear-gradient(135deg, var(--m3-primary-tonal), #f0f9ff)', 'color'=>'var(--m3-primary-strong)'],
                ['icon'=>'fa-clipboard-check', 'label'=>'Data', 'url'=>'?page=data_jurnal', 'bg'=>'linear-gradient(135deg, #fff1f2, #ffe4e6)', 'color'=>'var(--guru-accent-rose)'],
            ];
            foreach ($menus as $m): ?>
            <a href="<?= $m['url'] ?>" class="flex flex-col items-center gap-2 py-3 px-1.5 group btn-press rounded-[1.15rem] border border-white/70 bg-white/72 backdrop-blur-sm shadow-sm">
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
<!-- SECTION 5: STATS SUMMARY CARD -->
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
                <div class="text-xl font-bold text-slate-800"><?= $journal_month ?></div>
                <div class="text-[0.5rem] font-bold uppercase" style="color:var(--guru-accent-violet);">Jurnal</div>
            </div>
            <div class="text-center rounded-2xl px-2 py-3" style="background:linear-gradient(180deg, var(--guru-accent-amber-soft), rgba(255,255,255,0.92));">
                <div class="text-xl font-bold text-slate-800"><?= $leave_remaining ?></div>
                <div class="text-[0.5rem] font-bold uppercase" style="color:var(--guru-accent-amber);">Sisa Cuti</div>
            </div>
        </div>
    </div>
</div>

<style>
    .stagger-1 { animation-delay: 0.1s; opacity:0; animation-fill-mode: forwards; }
    .stagger-2 { animation-delay: 0.2s; opacity:0; animation-fill-mode: forwards; }
    .stagger-3 { animation-delay: 0.3s; opacity:0; animation-fill-mode: forwards; }
</style>