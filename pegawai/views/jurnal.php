<?php
/**
 * Jurnal View - Pegawai/Staff (MIRROR GURU)
 * Premium Mobile Redesign
 */

$today = date('l');
$day_map = ['Monday'=>'Senin','Tuesday'=>'Selasa','Wednesday'=>'Rabu','Thursday'=>'Kamis','Friday'=>'Jumat','Saturday'=>'Sabtu','Sunday'=>'Minggu'];
$today_id = $day_map[$today] ?? $today;

$schedules = [];
$filled_schedules = [];
$unfilled_schedules = [];

if ($employee) {
    $stmt = $pdo->prepare("
        SELECT
            sched.id,
            sched.room_name,
            sched.activity,
            sched.start_time,
            sched.end_time,
            sched.day,
            sched.unit,
            sched.duty_role,
            sj.id AS journal_id,
            sj.activity AS journal_activity,
            sj.status AS journal_status,
            sj.created_at AS journal_time
        FROM staff_schedules sched
        LEFT JOIN staff_journals sj
               ON sj.schedule_id = sched.id
              AND sj.journal_date = CURDATE()
              AND sj.employee_id = ?
        WHERE sched.employee_id = ? AND sched.day = ?
        ORDER BY sched.start_time ASC
    ");
    $stmt->execute([$employee['id'], $employee['id'], $today_id]);
    $schedules = $stmt->fetchAll();
    
    foreach ($schedules as $s) {
        if (!empty($s['journal_id'])) {
            $filled_schedules[] = $s;
        } else {
            $unfilled_schedules[] = $s;
        }
    }
    $filled_count = count($filled_schedules);
    $total_count = count($schedules);
    $unfilled_items_count = count($unfilled_schedules);
    $filled_items_count = count($filled_schedules);
    $active_tab = $_GET['tab'] ?? 'belum';
}

// Rekap periodik
$period_start = date('Y-m-01');
$period_end = date('Y-m-t');

$total_journals = 0;
if ($employee) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM staff_journals WHERE employee_id = ? AND journal_date BETWEEN ? AND ?");
    $stmt->execute([$employee['id'], $period_start, $period_end]);
    $total_journals = (int) $stmt->fetchColumn();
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
                <h2 class="text-xl font-bold text-slate-800 tracking-tight leading-none">Jurnal <span class="font-light opacity-50">Kerja</span></h2>
            </div>
            <div class="bg-blue-50 px-3 py-1.5 rounded-xl border border-blue-100/50">
                <span class="text-base font-bold text-blue-600"><?= $filled_count ?> <span class="text-[0.55rem] text-blue-300 tracking-wider">/ <?= $total_count ?></span></span>
            </div>
        </div>
        
        <!-- Progress Bar -->
        <div class="space-y-1.5 mb-6">
            <div class="h-1.5 bg-slate-100 rounded-full overflow-hidden border border-slate-200/50">
                <div class="h-full bg-blue-600 rounded-full shadow-[0_0_8px_rgba(37,99,235,0.3)] transition-all duration-1000" style="width: <?= $total_count > 0 ? ($filled_count / $total_count) * 100 : 0 ?>%"></div>
            </div>
            <div class="flex justify-between items-center">
                <span class="text-[0.5rem] font-bold text-slate-400 uppercase tracking-widest">Penyelesaian Shift Hari Ini</span>
                <span class="text-[0.6rem] font-bold text-blue-600"><?= $total_count > 0 ? round(($filled_count / $total_count) * 100) : 0 ?>%</span>
            </div>
        </div>

        <div class="bg-slate-50/50 border border-slate-100/40 p-3 rounded-2xl text-center">
            <p class="text-[0.5rem] font-black text-slate-400 uppercase tracking-widest mb-1">Total Jurnal Bulan Ini</p>
            <div class="text-2xl font-black text-slate-800 leading-none"><?= $total_journals ?></div>
        </div>
    </div>
</div>

<div class="mobile-container">
    <!-- Elite Segmented Navigation -->
    <div class="flex bg-slate-100/80 p-1.5 rounded-[1.5rem] mb-6 animate-slide-up delay-1 border border-slate-200/30">
        <a href="<?= APP_URL ?>/pegawai?page=jurnal&tab=belum" 
           class="flex-1 text-center py-3 rounded-xl text-[0.7rem] font-black uppercase tracking-[0.1em] transition-all duration-300 <?= $active_tab === 'belum' ? 'bg-white shadow-lg text-blue-600' : 'text-slate-400 opacity-60' ?>">
            Belum Terisi (<?= $unfilled_items_count ?>)
        </a>
        <a href="<?= APP_URL ?>/pegawai?page=jurnal&tab=sudah" 
           class="flex-1 text-center py-3 rounded-xl text-[0.7rem] font-black uppercase tracking-[0.1em] transition-all duration-300 <?= $active_tab === 'sudah' ? 'bg-white shadow-lg text-blue-600' : 'text-slate-400 opacity-60' ?>">
            Terisi (<?= $filled_items_count ?>)
        </a>
    </div>

    <!-- M3 List Items -->
    <div class="space-y-3 pb-24 animate-fade-in-up stagger-2">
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
                $is_filled = !empty($s['journal_id']);
                $is_off = $is_filled && $s['journal_status'] === 'Off';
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
                                <span class="badge-m3 primary text-[0.5rem]"><?= htmlspecialchars($s['room_name']) ?></span>
                                <span class="px-2 py-0.5 rounded-md text-[0.5rem] font-black uppercase tracking-widest bg-blue-50 text-blue-600"><?= htmlspecialchars($s['duty_role'] ?: 'PIC') ?></span>
                            </div>
                            <h4 class="text-[0.85rem] font-black text-slate-800 leading-tight truncate"><?= htmlspecialchars($s['activity']) ?></h4>
                        </div>
                        
                        <?php if (!$is_filled): ?>
                            <div class="flex flex-col gap-2">
                                <button onclick="openJurnalPopup(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['room_name'])) ?>', '<?= htmlspecialchars(addslashes($s['activity'])) ?>', 'masuk', '', null)"
                                        class="w-9 h-9 rounded-xl bg-blue-600 text-white flex items-center justify-center shadow-md">
                                    <i class="fas fa-plus text-xs"></i>
                                </button>
                                <button onclick="openJurnalPopup(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['room_name'])) ?>', '<?= htmlspecialchars(addslashes($s['activity'])) ?>', 'off', '', null)"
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
                                    <button onclick="openJurnalPopup(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['room_name'])) ?>', '<?= htmlspecialchars(addslashes($s['activity'])) ?>', '<?= $is_off ? 'off' : 'masuk' ?>', '<?= htmlspecialchars(addslashes($s['journal_activity'])) ?>', <?= $s['journal_id'] ?>)" class="text-blue-500 text-xs">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button onclick="confirmDelete(<?= $s['journal_id'] ?>, '<?= htmlspecialchars(addslashes($s['room_name'])) ?>')" class="text-red-400 text-xs hover:text-red-600 transition-colors">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                            <p class="text-[0.7rem] text-slate-600 font-bold italic line-clamp-2">"<?= htmlspecialchars($s['journal_activity']) ?>"</p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- M3 Bottom Sheet Jurnal -->
<div id="jurnalOverlay">
    <div class="j-backdrop" onclick="closeJurnalPopup()"></div>
    <div class="j-sheet">
        <div class="j-handle"></div>
        <div class="j-body">
            <div class="j-header">
                <div id="modalIcon" class="j-icon" style="background:#eff6ff;color:#2563eb;">
                    <i class="fas fa-pen-nib"></i>
                </div>
                <div style="flex:1;min-width:0;">
                    <h3 id="modalTitle" class="j-title">Isi Jurnal</h3>
                    <p id="modalClassInfo" class="j-subtitle">Ruangan &bull; Aktivitas</p>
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
                    <label id="labelText" class="j-label">Deskripsi Pekerjaan</label>
                    <span class="j-counter">
                        <span id="charCount">0</span><span class="dim"> /10</span>
                    </span>
                </div>

                <textarea id="jurnalDesc" class="j-textarea"
                    placeholder="Tuliskan apa yang Anda kerjakan..."></textarea>

                <button type="submit" id="submitBtn" class="j-submit">
                    <span class="btn-text">Simpan Jurnal</span>
                    <span class="btn-loading" style="display:none;"><i class="fas fa-spinner fa-spin"></i></span>
                </button>
            </form>
        </div>
    </div>
</div>

<style>
    #jurnalOverlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 999999; }
    #jurnalOverlay.active { display: block; }
    #jurnalOverlay .j-backdrop { position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(15,23,42,0.65); backdrop-filter: blur(5px); opacity: 0; transition: opacity 0.3s ease; }
    #jurnalOverlay.show .j-backdrop { opacity: 1; }
    #jurnalOverlay .j-sheet { position: absolute; bottom: 0; left: 0; right: 0; max-width: 480px; margin: 0 auto; background: #fff; border-radius: 28px 28px 0 0; transform: translateY(100%); transition: transform 0.35s cubic-bezier(0.16, 1, 0.3, 1); padding-bottom: env(safe-area-inset-bottom); }
    #jurnalOverlay.show .j-sheet { transform: translateY(0); }
    .j-handle { width: 42px; height: 5px; background: #e2e8f0; border-radius: 99px; margin: 14px auto 0; }
    .j-body { padding: 1rem 1.5rem 1.75rem; }
    .j-header { display: flex; align-items: center; gap: 1rem; margin-bottom: 1.5rem; }
    .j-icon { width: 48px; height: 48px; border-radius: 16px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 1.15rem; }
    .j-title { font-size: 1rem; font-weight: 900; color: #0f172a; margin: 0; text-transform: uppercase; letter-spacing: 0.08em; line-height: 1.2; }
    .j-subtitle { font-size: 0.78rem; font-weight: 700; color: #94a3b8; margin: 3px 0 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .j-close { width: 34px; height: 34px; border-radius: 50%; border: none; background: #f1f5f9; color: #94a3b8; display: flex; align-items: center; justify-content: center; font-size: 0.85rem; flex-shrink: 0; }
    .j-label-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; }
    .j-label { font-size: 0.65rem; font-weight: 800; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.08em; }
    .j-counter { font-size: 0.65rem; font-weight: 800; color: var(--m3-primary-strong); }
    .j-textarea { width: 100%; height: 130px; box-sizing: border-box; padding: 0.9rem 1rem; background: #f8fafc; border: 2px solid #e2e8f0; border-radius: 16px; font-size: 0.9rem; font-weight: 600; color: #1e293b; line-height: 1.55; resize: none; outline: none; font-family: 'Poppins', sans-serif; }
    .j-textarea:focus { border-color: var(--m3-primary); background: #fff; }
    .j-submit { width: 100%; margin-top: 1rem; padding: 1rem; border: none; border-radius: 16px; background: linear-gradient(135deg, var(--m3-primary), var(--m3-primary-strong)); color: #fff; font-size: 0.8rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.07em; font-family: 'Poppins', sans-serif; box-shadow: 0 8px 24px rgba(16,185,129,0.3); }
</style>

<script>
(function() {
    const overlay = document.getElementById('jurnalOverlay');
    if (overlay && overlay.parentNode !== document.body) {
        document.body.appendChild(overlay);
    }
})();

function openJurnalPopup(scheduleId, roomName, activity, mode, existingDesc, journalId) {
    const overlay = document.getElementById('jurnalOverlay');
    document.getElementById('scheduleId').value   = scheduleId;
    document.getElementById('journalId').value    = journalId || '';
    document.getElementById('modalClassInfo').innerHTML = `${roomName} <span style="opacity:.4">&bull;</span> ${activity}`;
    document.getElementById('jurnalDesc').value   = existingDesc || '';
    document.getElementById('jurnalStatus').value = mode === 'off' ? 'Off' : 'Submitted';

    const icon = document.getElementById('modalIcon');
    const btn  = document.getElementById('submitBtn');
    if (mode === 'off') {
        document.getElementById('modalTitle').textContent = 'Laporkan Absen';
        document.getElementById('labelText').textContent  = 'Alasan Tidak Hadir';
        icon.style.background = '#f1f5f9';
        icon.style.color      = '#64748b';
        icon.innerHTML        = '<i class="fas fa-ban"></i>';
        btn.style.background  = 'linear-gradient(135deg,#334155,#1e293b)';
    } else {
        document.getElementById('modalTitle').textContent = journalId ? 'Edit Jurnal' : 'Isi Jurnal';
        document.getElementById('labelText').textContent  = 'Deskripsi Pekerjaan';
        icon.style.background = '#eff6ff';
        icon.style.color      = '#2563eb';
        icon.innerHTML        = '<i class="fas fa-pen-nib"></i>';
        btn.style.background  = 'linear-gradient(135deg,var(--m3-primary),var(--m3-primary-strong))';
    }

    updateCharCount();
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
    document.getElementById('charCount').textContent = len;
    document.getElementById('submitBtn').disabled = len < 10;
}

document.getElementById('jurnalDesc').addEventListener('input', updateCharCount);

document.getElementById('jurnalForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const submitBtn = document.getElementById('submitBtn');
    submitBtn.disabled = true;
    submitBtn.querySelector('.btn-text').style.display    = 'none';
    submitBtn.querySelector('.btn-loading').style.display = 'inline';
    
    const formData = new URLSearchParams({
        action: 'create',
        schedule_id: document.getElementById('scheduleId').value,
        journal_id: document.getElementById('journalId').value,
        activity: document.getElementById('jurnalDesc').value.trim(),
        status: document.getElementById('jurnalStatus').value,
        journal_date: '<?= date('Y-m-d') ?>'
    });
    
    try {
        const response = await fetch('<?= APP_URL ?>/api/staff_journal.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: formData
        });
        const data = await response.json();
        if (data.success) {
            closeJurnalPopup();
            if (typeof Loading !== 'undefined') Loading.hide();
            if (typeof Notify !== 'undefined') {
                Notify.show({ type: 'success', title: 'Jurnal Tersimpan!', message: data.message, autoDismiss: 2000 });
            } else {
                alert(data.message);
            }
            setTimeout(() => window.location.reload(), 1800);
        } else {
            alert(data.message);
            submitBtn.disabled = false;
        }
    } catch (error) {
        alert('Koneksi bermasalah');
        submitBtn.disabled = false;
    } finally {
        submitBtn.querySelector('.btn-text').style.display    = 'inline';
        submitBtn.querySelector('.btn-loading').style.display = 'none';
    }
});

function confirmDelete(id, kls) {
    if (confirm(`Hapus jurnal ruangan ${kls}?`)) {
        fetch('<?= APP_URL ?>/api/staff_journal.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=delete&id=${id}`
        }).then(r => r.json()).then(d => {
            if (d.success) {
                window.location.reload();
            } else {
                alert(d.message);
            }
        });
    }
}
</script>
