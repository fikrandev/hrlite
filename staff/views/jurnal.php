<?php
/**
 * Jurnal View - Staff
 * Premium Mobile Redesign
 */

$today = date('l');
$day_map = ['Monday'=>'Senin','Tuesday'=>'Selasa','Wednesday'=>'Rabu','Thursday'=>'Kamis','Friday'=>'Jumat','Saturday'=>'Sabtu','Sunday'=>'Minggu'];
$today_id = $day_map[$today] ?? $today;

$schedules = [];
$filled_schedules = [];
$unfilled_schedules = [];

if ($employee) {
    ensure_teacher_izin_schema();
    $stmt = $pdo->prepare("
        SELECT
            sched.schedule_id AS id,
            sched.class_name,
            sched.activity,
            sched.start_time,
            sched.end_time,
            sched.day,
            sched.unit,
            sched.duty_role,
            sched.effective_duty_role,
            sched.is_delegated,
            sched.hours_count,
            tj.id AS journal_id,
            tj.activity AS journal_activity,
            tj.status AS journal_status,
            tj.created_at AS journal_time
        FROM (
            SELECT
                ts.id AS schedule_id,
                ts.unit AS class_name,
                ts.activity,
                ts.start_time,
                ts.end_time,
                ts.day,
                ts.unit,
                ts.duty_role,
                COALESCE(NULLIF(TRIM(ts.duty_role), ''), 'PIC') AS effective_duty_role,
                0 AS is_delegated,
                COALESCE(ts.hours_count, 1) AS hours_count
            FROM staff_schedules ts
            WHERE ts.employee_id = ? AND ts.day = ? AND ts.status = 'Approved'
              AND (ts.start_date IS NULL OR CURDATE() BETWEEN ts.start_date AND ts.end_date)

            UNION ALL

            SELECT
                ts.id AS schedule_id,
                ts.unit AS class_name,
                ts.activity,
                ts.start_time,
                ts.end_time,
                ts.day,
                ts.unit,
                ts.duty_role,
                'Mengganti' AS effective_duty_role,
                1 AS is_delegated,
                COALESCE(ts.hours_count, 1) AS hours_count
            FROM teacher_schedule_delegations d
            LEFT JOIN teacher_izin_requests r ON r.id = d.izin_request_id
            LEFT JOIN leave_requests l ON l.id = d.leave_request_id
            JOIN staff_schedules ts ON ts.id = d.schedule_id
            WHERE d.replacement_employee_id = ?
              AND d.delegation_date = CURDATE()
              AND d.delegation_status = 'Active'
              AND (
                  (d.izin_request_id IS NOT NULL AND r.status = 'Approved')
                  OR
                  (d.leave_request_id IS NOT NULL AND l.status = 'Disetujui')
              )
              AND (ts.start_date IS NULL OR CURDATE() BETWEEN ts.start_date AND ts.end_date)
        ) AS sched
        LEFT JOIN staff_journals tj
               ON tj.schedule_id = sched.schedule_id
              AND tj.journal_date = CURDATE()
              AND tj.employee_id = ?
        ORDER BY sched.start_time ASC, sched.schedule_id ASC
    ");
    $stmt->execute([$employee['id'], $today_id, $employee['id'], $employee['id']]);
    $schedules = $stmt->fetchAll();
    
    $filled_count = 0;
    $total_count = 0;
    foreach ($schedules as $s) {
        $hc = (int) ($s['hours_count'] ?? 1);
        $total_count += $hc;
        if (!empty($s['journal_id'])) {
            $filled_count += $hc;
            $filled_schedules[] = $s;
        } else {
            $unfilled_schedules[] = $s;
        }
    }
    $unfilled_count = $total_count - $filled_count;
    $unfilled_items_count = count($unfilled_schedules);
    $filled_items_count = count($filled_schedules);
    $active_tab = $_GET['tab'] ?? 'belum';
}

// Rekap periodik mengikuti rentang tanggal dari pengaturan Superadmin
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

// NEW: Calculate specific status totals for the 3-column grid (by period)
$total_pic = 0;
$total_mengganti = 0;
$total_mendampingi = 0;
$total_off = 0;

if ($employee) {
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
            COALESCE(SUM(CASE 
                WHEN tj.status = 'Off' 
                THEN COALESCE(ts.hours_count, 1) ELSE 0 
            END), 0) AS total_off
        FROM staff_journals tj
        LEFT JOIN staff_schedules ts ON tj.schedule_id = ts.id
        WHERE tj.employee_id = ?
          AND tj.journal_date BETWEEN ? AND ?
    ");
    $stmt->execute([$employee['id'], $period_start, $period_end]);
    $period_stats = $stmt->fetch();

    if ($period_stats) {
        $total_pic = (int) $period_stats['total_pic'];
        $total_mengganti = (int) $period_stats['total_mengganti'];
        $total_mendampingi = (int) $period_stats['total_mendampingi'];
        $total_off = (int) $period_stats['total_off'];
    }
}

if (!function_exists('calculateJP')) {
    function calculateJP($start, $end) {
        return ceil((strtotime($end) - strtotime($start)) / 60 / 45);
    }
}
?>
<!-- Elite Journal Header Widget -->
<div class="mobile-container pt-4 animate-slide-up">
    <div class="card-m3 !pb-6 bg-pattern relative overflow-hidden">
        <div class="flex justify-between items-center mb-6">
            <div>
                <p class="text-[0.6rem] font-bold text-slate-400 uppercase tracking-wider mb-1.5 leading-none">
                    <?= date('l, d F Y') ?>
                </p>
                <h2 class="text-xl font-bold text-slate-800 tracking-tight leading-none">Jurnal <span class="font-light opacity-50">Kegiatan</span></h2>
            </div>
            <div class="bg-blue-50 px-3 py-1.5 rounded-xl border border-blue-100/50">
                <span class="text-base font-bold text-blue-600"><?= $filled_count ?> <span class="text-[0.55rem] text-blue-300 tracking-wider">/ <?= $total_count ?></span></span>
            </div>
        </div>
        
        <!-- Progress Bar -->
        <div class="space-y-1.5 mb-6">
            <div class="h-1.5 bg-slate-100 rounded-full overflow-hidden border border-slate-200/50">
                <div class="h-full bg-blue-600 rounded-full shadow-[0_0_8px_rgba(0,102,255,0.3)] transition-all duration-1000" style="width: <?= $total_count > 0 ? ($filled_count / $total_count) * 100 : 0 ?>%"></div>
            </div>
            <div class="flex justify-between items-center">
                <span class="text-[0.5rem] font-bold text-slate-400 uppercase tracking-widest">Penyelesaian Jurnal Hari Ini</span>
                <span class="text-[0.6rem] font-bold text-blue-600"><?= $total_count > 0 ? round(($filled_count / $total_count) * 100) : 0 ?>%</span>
            </div>
        </div>

        <!-- 4-Column Quick Stats -->
        <div class="grid grid-cols-4 gap-2">
            <div class="bg-blue-50/50 border border-blue-100/40 p-2.5 rounded-2xl text-center">
                <p class="text-[0.5rem] font-black text-blue-600 uppercase tracking-widest mb-1">PIC</p>
                <div class="text-xl font-black text-blue-600 leading-none"><?= $total_pic ?></div>
            </div>
            <div class="bg-orange-50/50 border border-orange-100/40 p-2.5 rounded-2xl text-center">
                <p class="text-[0.5rem] font-black text-orange-600 uppercase tracking-widest mb-1">Mengganti</p>
                <div class="text-xl font-black text-orange-600 leading-none"><?= $total_mengganti ?></div>
            </div>
            <div class="bg-violet-50/50 border border-violet-100/40 p-2.5 rounded-2xl text-center">
                <p class="text-[0.5rem] font-black text-violet-600 uppercase tracking-tight mb-1">Mendampingi</p>
                <div class="text-xl font-black text-violet-600 leading-none"><?= $total_mendampingi ?></div>
            </div>
            <div class="bg-red-50/50 border border-red-100/40 p-2.5 rounded-2xl text-center">
                <p class="text-[0.5rem] font-black text-red-500 tracking-widest mb-1">Off</p>
                <div class="text-xl font-black text-red-500 leading-none"><?= $total_off ?></div>
            </div>
        </div>
        <p class="mt-3 text-center text-[0.52rem] font-bold text-slate-400 uppercase tracking-widest">
            Rekap Periode <?= date('d M Y', strtotime($period_start)) ?> - <?= date('d M Y', strtotime($period_end)) ?>
        </p>
    </div>
</div>


<div class="mobile-container">
    <a href="<?= APP_URL ?>/staff?page=data_jurnal"
       class="card-m3 overflow-hidden mb-4 block relative transition-all active:scale-[0.98] btn-press"
       style="background: linear-gradient(135deg, var(--m3-primary-strong), var(--m3-primary)); color: white; border: none; box-shadow: 0 16px 32px rgba(51, 140, 255, 0.24);">
        <div class="absolute -right-10 -top-10 w-32 h-32 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute -left-10 -bottom-10 w-28 h-28 rounded-full bg-white/10 blur-2xl"></div>
        <div class="relative z-10 flex items-center justify-between gap-3">
            <div class="min-w-0">
                <p class="text-[0.58rem] font-black text-white/65 uppercase tracking-[0.16em] mb-1.5">Data Jurnal</p>
                <h3 class="text-base font-black leading-tight">Lihat Data Jurnal Periode</h3>
                <p class="text-[0.62rem] font-bold text-white/75 mt-1">
                    <?= date('d M Y', strtotime($period_start)) ?> - <?= date('d M Y', strtotime($period_end)) ?>
                </p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-white/15 border border-white/20 flex items-center justify-center shrink-0">
                <i class="fas fa-chevron-right text-white/90 text-xs"></i>
            </div>
        </div>
    </a>

    <!-- Elite Segmented Navigation -->
    <div class="flex bg-slate-100/80 p-1.5 rounded-[1.5rem] mb-6 animate-slide-up delay-1 border border-slate-200/30">
        <a href="<?= APP_URL ?>/staff?page=jurnal&tab=belum" 
           class="flex-1 text-center py-3 rounded-xl text-[0.7rem] font-black uppercase tracking-[0.1em] transition-all duration-300 <?= $active_tab === 'belum' ? 'bg-white shadow-lg text-blue-600' : 'text-slate-400 opacity-60' ?>">
            Belum Terisi (<?= $unfilled_items_count ?>)
        </a>
        <a href="<?= APP_URL ?>/staff?page=jurnal&tab=sudah" 
           class="flex-1 text-center py-3 rounded-xl text-[0.7rem] font-black uppercase tracking-[0.1em] transition-all duration-300 <?= $active_tab === 'sudah' ? 'bg-white shadow-lg text-blue-600' : 'text-slate-400 opacity-60' ?>">
            Terisi (<?= $filled_items_count ?>)
        </a>
    </div>



    <!-- M3 List Items -->
    <div class="space-y-3 pb-8 animate-fade-in-up stagger-2">
        <?php 
        $display_schedules = $active_tab === 'sudah' ? $filled_schedules : $unfilled_schedules;
        if (empty($display_schedules)): 
        ?>
            <div class="card-m3 text-center py-12 opacity-60">
                <i class="fas <?= $active_tab === 'sudah' ? 'fa-folder-open' : 'fa-clipboard-check' ?> text-slate-200 text-3xl mb-3"></i>
                <p class="text-[0.65rem] font-black text-slate-400 uppercase tracking-widest"><?= $active_tab === 'sudah' ? 'Kosong' : 'Selesai' ?></p>
            </div>
        <?php else: ?>
            <?php foreach ($display_schedules as $s): 
                $jp = (int) ($s['hours_count'] ?? 1);
                $is_filled = !empty($s['journal_id']);
                $is_off = $is_filled && $s['journal_status'] === 'Off';
                $effective_role = trim((string) ($s['effective_duty_role'] ?? $s['duty_role'] ?? 'PIC'));
                $role_lc = strtolower($effective_role);
                $role_badge = 'bg-slate-100 text-slate-500';
                if (strpos($role_lc, 'ganti') !== false || strpos($role_lc, 'sub') !== false) {
                    $role_badge = 'bg-orange-50 text-orange-600';
                } elseif (strpos($role_lc, 'mendamp') !== false) {
                    $role_badge = 'bg-violet-50 text-violet-600';
                } elseif (strpos($role_lc, 'pic') !== false) {
                    $role_badge = 'bg-blue-50 text-blue-600';
                }
            ?>
                <div class="card-m3 !p-0 overflow-hidden flex flex-col transition-all active:scale-[0.98] btn-press">
                    <div class="p-4 flex items-center gap-4">
                        <div class="w-12 h-12 flex-shrink-0 rounded-2xl bg-slate-50 flex flex-col items-center justify-center border border-slate-50 text-slate-600">
                            <span class="text-[0.7rem] font-black leading-none"><?= date('H:i', strtotime($s['start_time'])) ?></span>
                            <div class="w-4 h-[1px] bg-slate-200 my-1"></div>
                            <span class="text-[0.55rem] font-bold opacity-50"><?= date('H:i', strtotime($s['end_time'])) ?></span>
                        </div>
                        
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2 mb-1">
                                <span class="badge-m3 primary text-[0.5rem]"><?= htmlspecialchars($s['class_name']) ?></span>
                                <span class="px-2 py-0.5 rounded-md text-[0.5rem] font-black uppercase tracking-widest <?= $role_badge ?>"><?= htmlspecialchars($effective_role) ?></span>
                                <span class="text-[0.6rem] font-black text-slate-300 uppercase"><?= $jp ?> JP</span>
                            </div>
                            <h4 class="text-[0.85rem] font-black text-slate-800 leading-tight truncate"><?= htmlspecialchars($s['activity']) ?></h4>
                        </div>
                        
                        <?php if (!$is_filled): ?>
                            <div class="flex flex-col gap-2">
                                <button onclick="openJurnalPopup(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['class_name'])) ?>', '<?= htmlspecialchars(addslashes($s['activity'])) ?>', 'masuk', '', null)"
                                        class="w-9 h-9 rounded-xl bg-blue-600 text-white flex items-center justify-center shadow-md">
                                    <i class="fas fa-plus text-xs"></i>
                                </button>
                                <button onclick="openJurnalPopup(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['class_name'])) ?>', '<?= htmlspecialchars(addslashes($s['activity'])) ?>', 'off', '', null)"
                                        class="w-9 h-9 rounded-xl bg-red-50 text-red-500 flex items-center justify-center border border-red-100">
                                    <i class="fas fa-ban text-xs"></i>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if ($is_filled): ?>
                        <div class="px-4 py-3 bg-slate-50/50 border-t border-slate-100">
                            <div class="flex justify-between items-center mb-1">
                                <span class="text-[0.55rem] font-black uppercase <?= $is_off ? 'text-red-500' : 'text-blue-600' ?>">
                                    <?= $is_off ? 'Tidak Hadir' : 'Berhasil Terisi' ?>
                                </span>
                                <div class="flex gap-3">
                                    <button onclick="openJurnalPopup(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['class_name'])) ?>', '<?= htmlspecialchars(addslashes($s['activity'])) ?>', '<?= $is_off ? 'off' : 'masuk' ?>', '<?= htmlspecialchars(addslashes($s['journal_activity'])) ?>', <?= $s['journal_id'] ?>)" class="text-blue-500 text-xs">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button onclick="confirmDelete(<?= $s['journal_id'] ?>, '<?= htmlspecialchars(addslashes($s['class_name'])) ?>')" class="text-red-400 text-xs hover:text-red-600 transition-colors">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                            <p class="text-[0.7rem] text-slate-600 font-bold italic line-clamp-2">"<?= htmlspecialchars($s['journal_activity']) ?>"</p>
                            <p class="mt-1 text-[0.5rem] font-bold text-slate-300 uppercase"><i class="fas fa-clock mr-1 opacity-50"></i> Terisi <?= date('H:i', strtotime($s['journal_time'])) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- M3 Bottom Sheet Jurnal -->
<style>
    #jurnalOverlay {
        display: none;
        position: fixed;
        top: 0; left: 0; right: 0; bottom: 0;
        z-index: 999999;
    }
    #jurnalOverlay.active { display: block; }

    #jurnalOverlay .j-backdrop {
        position: absolute;
        top: 0; left: 0; right: 0; bottom: 0;
        background: rgba(15,23,42,0.65);
        backdrop-filter: blur(5px);
        -webkit-backdrop-filter: blur(5px);
        opacity: 0;
        transition: opacity 0.3s ease;
    }
    #jurnalOverlay.show .j-backdrop { opacity: 1; }

    #jurnalOverlay .j-sheet {
        position: absolute;
        bottom: 0; left: 0; right: 0;
        max-width: 480px;
        margin: 0 auto;
        background: #fff;
        border-radius: 28px 28px 0 0;
        box-shadow: 0 -12px 50px rgba(0,0,0,0.25);
        transform: translateY(100%);
        transition: transform 0.35s cubic-bezier(0.16, 1, 0.3, 1);
        padding-bottom: env(safe-area-inset-bottom);
    }
    #jurnalOverlay.show .j-sheet { transform: translateY(0); }

    .j-handle {
        width: 42px; height: 5px;
        background: #e2e8f0;
        border-radius: 99px;
        margin: 14px auto 0;
    }
    .j-body {
        padding: 1rem 1.5rem 1.75rem;
    }
    .j-header {
        display: flex;
        align-items: center;
        gap: 1rem;
        margin-bottom: 1.5rem;
    }
    .j-icon {
        width: 48px; height: 48px;
        border-radius: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        font-size: 1.15rem;
    }
    .j-title {
        font-size: 1rem;
        font-weight: 900;
        color: #0f172a;
        margin: 0;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        line-height: 1.2;
    }
    .j-subtitle {
        font-size: 0.78rem;
        font-weight: 700;
        color: #94a3b8;
        margin: 3px 0 0;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .j-close {
        width: 34px; height: 34px;
        border-radius: 50%;
        border: none;
        background: #f1f5f9;
        color: #94a3b8;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.85rem;
        flex-shrink: 0;
        transition: all 0.2s;
    }
    .j-close:active { background: #e2e8f0; }
    .j-label-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 0.5rem;
    }
    .j-label {
        font-size: 0.65rem;
        font-weight: 800;
        color: #94a3b8;
        text-transform: uppercase;
        letter-spacing: 0.08em;
    }
    .j-counter {
        font-size: 0.65rem;
        font-weight: 800;
        color: #0055dd;
    }
    .j-counter .dim { opacity: 0.35; }
    .j-textarea {
        width: 100%;
        height: 130px;
        box-sizing: border-box;
        padding: 0.9rem 1rem;
        background: #f8fafc;
        border: 2px solid #e2e8f0;
        border-radius: 16px;
        font-size: 0.9rem;
        font-weight: 600;
        color: #1e293b;
        line-height: 1.55;
        resize: none;
        outline: none;
        font-family: 'Poppins', sans-serif;
        transition: border-color 0.25s, box-shadow 0.25s;
    }
    .j-textarea:focus {
        border-color: #0055dd;
        box-shadow: 0 0 0 4px rgba(0,85,221,0.08);
        background: #fff;
    }
    .j-submit {
        width: 100%;
        margin-top: 1rem;
        padding: 1rem;
        border: none;
        border-radius: 16px;
        cursor: pointer;
        background: linear-gradient(135deg, var(--m3-primary), var(--m3-primary-strong));
        color: #fff;
        font-size: 0.8rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.07em;
        font-family: 'Poppins', sans-serif;
        box-shadow: 0 8px 24px rgba(0,62,179,0.3);
        transition: transform 0.15s, opacity 0.15s;
    }
    .j-submit:active {
        transform: scale(0.97);
        opacity: 0.9;
    }
    .j-submit:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }
</style>

<div id="jurnalOverlay">
    <div class="j-backdrop" onclick="closeJurnalPopup()"></div>
    <div class="j-sheet">
        <div class="j-handle"></div>
        <div class="j-body">
            <!-- Header -->
            <div class="j-header">
                <div id="modalIcon" class="j-icon" style="background:#eff4ff;color:#0055dd;">
                    <i class="fas fa-pen-nib"></i>
                </div>
                <div style="flex:1;min-width:0;">
                    <h3 id="modalTitle" class="j-title">Isi Jurnal</h3>
                    <p id="modalClassInfo" class="j-subtitle">Kelas &bull; Aktivitas</p>
                </div>
                <button onclick="closeJurnalPopup()" class="j-close">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <form id="jurnalForm">
                <input type="hidden" id="scheduleId" name="schedule_id">
                <input type="hidden" id="journalId"  name="journal_id">
                <input type="hidden" id="jurnalStatus" name="status">

                <div class="j-label-row">
                    <label id="labelText" class="j-label">Keterangan Aktivitas</label>
                    <span class="j-counter">
                        <span id="charCount">0</span><span class="dim"> /15</span>
                    </span>
                </div>

                <textarea id="jurnalDesc" class="j-textarea"
                    placeholder="Tuliskan materi atau alasan..."></textarea>

                <button type="submit" id="submitBtn" class="j-submit">
                    <span class="btn-text">Konfirmasi &amp; Simpan</span>
                    <span class="btn-loading" style="display:none;"><i class="fas fa-spinner fa-spin"></i></span>
                </button>
            </form>
        </div>
    </div>
</div>


<script>
// Move modal to body so it escapes any parent container styling
(function() {
    const overlay = document.getElementById('jurnalOverlay');
    if (overlay && overlay.parentNode !== document.body) {
        document.body.appendChild(overlay);
    }
})();

function openJurnalPopup(scheduleId, className, activity, mode, existingDesc, journalId) {
    const overlay = document.getElementById('jurnalOverlay');

    // Set values
    document.getElementById('scheduleId').value   = scheduleId;
    document.getElementById('journalId').value    = journalId || '';
    document.getElementById('modalClassInfo').innerHTML = `${className} <span style="opacity:.4">&bull;</span> ${activity}`;
    document.getElementById('jurnalDesc').value   = existingDesc || '';
    document.getElementById('jurnalStatus').value = mode === 'off' ? 'Off' : 'Submitted';

    // Mode appearance
    const icon = document.getElementById('modalIcon');
    const btn  = document.getElementById('submitBtn');
    if (mode === 'off') {
        document.getElementById('modalTitle').textContent = 'Laporkan Absen';
        document.getElementById('labelText').textContent  = 'Alasan Tidak Hadir';
        icon.style.background = '#f1f5f9';
        icon.style.color      = '#64748b';
        icon.innerHTML        = '<i class="fas fa-ban"></i>';
        btn.style.background  = 'linear-gradient(135deg,#334155,#1e293b)';
        btn.style.boxShadow   = '0 6px 18px rgba(0,0,0,.2)';
    } else {
        document.getElementById('modalTitle').textContent = journalId ? 'Edit Jurnal' : 'Isi Jurnal';
        document.getElementById('labelText').textContent  = 'Keterangan Aktivitas';
        icon.style.background = '#eff4ff';
        icon.style.color      = '#0055dd';
        icon.innerHTML        = '<i class="fas fa-pen-nib"></i>';
        btn.style.background  = 'linear-gradient(135deg,var(--m3-primary),var(--m3-primary-strong))';
        btn.style.boxShadow   = '0 8px 24px rgba(0,62,179,.3)';
    }

    updateCharCount();

    // Show: add .active first (display:block), then .show on next frame for transition
    overlay.classList.add('active');
    document.body.style.overflow = 'hidden';
    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            overlay.classList.add('show');
        });
    });
    setTimeout(() => document.getElementById('jurnalDesc').focus(), 380);
}

function closeJurnalPopup() {
    const overlay = document.getElementById('jurnalOverlay');
    overlay.classList.remove('show');
    setTimeout(() => {
        overlay.classList.remove('active');
        document.body.style.overflow = '';
    }, 350);
}

function updateCharCount() {
    const len = document.getElementById('jurnalDesc').value.length;
    const charCountEl = document.getElementById('charCount');
    if (charCountEl) charCountEl.textContent = len;
    const submitBtn = document.getElementById('submitBtn');
    if (submitBtn) submitBtn.disabled = len < 15;
}

const jurnalDesc = document.getElementById('jurnalDesc');
if (jurnalDesc) {
    jurnalDesc.addEventListener('input', updateCharCount);
}

const jurnalForm = document.getElementById('jurnalForm');
if (jurnalForm) {
    jurnalForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        const submitBtn = document.getElementById('submitBtn');
        if (submitBtn) submitBtn.disabled = true;
        
        const btnText = submitBtn ? submitBtn.querySelector('.btn-text') : null;
        const btnLoading = submitBtn ? submitBtn.querySelector('.btn-loading') : null;
        
        if (btnText) btnText.style.display    = 'none';
        if (btnLoading) btnLoading.style.display = 'inline';
        
        const formData = new URLSearchParams({
            action: 'create',
            schedule_id: document.getElementById('scheduleId').value,
            journal_id: document.getElementById('journalId').value,
            activity: document.getElementById('jurnalDesc').value.trim(),
            status: document.getElementById('jurnalStatus').value,
            journal_date: '<?= date("Y-m-d") ?>'
        });
        
        try {
            const response = await fetch('<?= APP_URL ?>/api/staff_journal.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData.toString()
            });
            
            const res = await response.json();
            
            if (res.status === 'success') {
                if (typeof Toast !== 'undefined') Toast.show(res.message, 'success');
                else alert(res.message);
                setTimeout(() => {
                    window.location.reload();
                }, 1000);
            } else {
                throw new Error(res.message || 'Gagal menyimpan jurnal');
            }
        } catch (err) {
            if (typeof Toast !== 'undefined') Toast.show(err.message, 'error');
            else alert(err.message);
            if (submitBtn) submitBtn.disabled = false;
            if (btnText) btnText.style.display    = 'inline';
            if (btnLoading) btnLoading.style.display = 'none';
        }
    });
}
</script>
