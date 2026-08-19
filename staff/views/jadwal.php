<?php
/**
 * Jadwal View - Staff
 * Schedule display with self-service proposal workflow
 */

// Get all days schedule (only Approved)
$all_schedules = [];
$days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$today = date('l');
$day_map = ['Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu', 'Sunday' => 'Minggu'];
$today_id = $day_map[$today] ?? $today;

if ($employee) {
    $stmt = $pdo->prepare("SELECT * FROM staff_schedules 
        WHERE employee_id = ? AND status = 'Approved'
        ORDER BY FIELD(day, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'), start_time ASC");
    $stmt->execute([$employee['id']]);
    while ($row = $stmt->fetch()) {
        $all_schedules[$row['day']][] = $row;
    }
}

// Get selected day from query, default to today
$selected_day = $_GET['day'] ?? $today_id;
if (!in_array($selected_day, $days)) {
    $selected_day = $today_id;
}

// Get pending/rejected proposals
$proposals = [];
if ($employee) {
    $stmt = $pdo->prepare("SELECT ss.*, sp.period_name 
        FROM staff_schedules ss
        LEFT JOIN staff_schedule_periods sp ON ss.period_id = sp.id
        WHERE ss.employee_id = ? AND ss.status IN ('Pending', 'Rejected')
        ORDER BY ss.created_at DESC");
    $stmt->execute([$employee['id']]);
    $proposals = $stmt->fetchAll();
}

// Get periods
$periods = [];
if ($employee) {
    $stmt = $pdo->prepare("SELECT * FROM staff_schedule_periods WHERE employee_id = ? ORDER BY created_at DESC");
    $stmt->execute([$employee['id']]);
    $periods = $stmt->fetchAll();
}

// Get selected day from query, default to today
$selected_day = $_GET['day'] ?? $today_id;
if (!in_array($selected_day, $days)) {
    $selected_day = $today_id;
}
?>

<!-- Material 3 Header -->
<div class="mobile-header-float animate-fade-in-up" style="margin-top: -1.5rem; position: relative; z-index: 20; padding: 0 1rem;">
    <div class="card-m3 card-m3-tonal !mb-0 overflow-hidden relative" style="background: linear-gradient(135deg, var(--m3-primary-strong), var(--m3-primary)); color: white; border: none; box-shadow: 0 14px 30px rgba(51,140,255,0.24);">
        <div class="absolute inset-0 bg-[url('<?= APP_URL ?>/assets/images/pattern-dot.png')] bg-repeat bg-[length:10px_10px] opacity-20" style="background-blend-mode: overlay;"></div>
        
        <div class="flex justify-between items-center relative z-10">
            <div>
                <div class="flex items-center gap-2 mb-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse shadow-[0_0_8px_rgba(52,211,153,0.8)]"></span>
                    <span class="text-[0.6rem] font-bold uppercase tracking-[0.2em] text-blue-200">Jadwal Kerja</span>
                </div>
                <h2 class="text-xl font-black tracking-tight">Jadwal <span class="font-light opacity-90">Staff</span></h2>
                <p class="text-[0.6rem] text-blue-100 font-bold uppercase tracking-widest mt-1">T.A. <?= date('Y') ?>/<?= date('Y')+1 ?></p>
            </div>
            <div class="flex items-center gap-2">
                <button onclick="openPeriodModal()" class="w-10 h-10 rounded-2xl bg-white/15 flex items-center justify-center backdrop-blur-sm border border-white/10 shadow-inner active:scale-90 transition-transform" title="Buat Periode Baru">
                    <i class="fas fa-calendar-plus text-sm text-white"></i>
                </button>
                <button onclick="openProposalModal()" class="w-10 h-10 rounded-2xl bg-white/15 flex items-center justify-center backdrop-blur-sm border border-white/10 shadow-inner active:scale-90 transition-transform" title="Ajukan Jadwal">
                    <i class="fas fa-plus text-sm text-white"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<div class="mobile-container mt-6">
    <!-- Day Tabs (M3 Filter Chips style) -->
    <div class="flex gap-2 overflow-x-auto pb-4 no-scrollbar animate-fade-in-up stagger-1">
        <?php foreach ($days as $day): 
            $isActive = $selected_day === $day;
            $isToday = $today_id === $day;
        ?>
            <a href="<?= APP_URL ?>/staff?page=jadwal&day=<?= $day ?>" 
               class="flex-shrink-0 px-5 py-2.5 rounded-full text-[0.65rem] font-black uppercase tracking-wider transition-all duration-300 <?= $isActive ? 'text-white shadow-md' : 'bg-white/90 text-slate-400 border border-white shadow-[0_10px_24px_-20px_rgba(15,23,42,0.18)]' ?>"
               style="<?= $isActive ? 'background:linear-gradient(135deg, var(--m3-primary-strong), var(--m3-primary)); box-shadow:0 14px 26px -18px rgba(51,140,255,0.55);' : '' ?>">
                <?= $day ?>
                <?php if ($isToday): ?>
                    <span class="ml-1 text-[10px]" style="<?= $isActive ? 'color:rgba(255,255,255,0.8);' : 'color:var(--guru-accent-amber);' ?>">•</span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Schedule List (Approved Only) -->
    <div class="mt-4 space-y-3 animate-fade-in-up stagger-2">
        <div class="flex justify-between items-center px-2 mb-4">
            <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest italic"><?= $selected_day ?></h3>
            <span class="badge-m3 primary text-[0.55rem]"><?= isset($all_schedules[$selected_day]) ? count($all_schedules[$selected_day]) : 0 ?> Sesi</span>
        </div>

        <?php if (!isset($all_schedules[$selected_day]) || empty($all_schedules[$selected_day])): ?>
            <div class="card-m3 text-center py-14 bg-slate-50 border border-slate-100">
                <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4" style="background:linear-gradient(135deg, var(--guru-accent-amber-soft), #ffedd5); color:var(--guru-accent-amber);">
                    <i class="fas fa-coffee text-2xl"></i>
                </div>
                <p class="text-[0.65rem] font-black text-slate-500 uppercase tracking-widest leading-none mb-1.5">Tidak ada jadwal</p>
                <p class="text-[0.55rem] font-bold text-slate-400 uppercase tracking-widest opacity-80">Belum ada jadwal yang disetujui untuk hari ini</p>
            </div>
        <?php else: ?>
            <div class="relative pl-4 border-l border-slate-100 space-y-4 ml-2">
                <?php foreach ($all_schedules[$selected_day] as $index => $s): ?>
                    <div class="relative">
                        <div class="absolute -left-[21px] top-5 w-2.5 h-2.5 rounded-full border-2 border-white shadow-sm" style="background:<?= $index % 2 === 0 ? 'var(--m3-primary-strong)' : 'var(--guru-accent-cyan)' ?>;"></div>
                        <div class="card-m3 !p-4 !mb-0 transition-all hover:border-blue-200">
                            <div class="flex items-center gap-4">
                                <div class="text-right min-w-[55px]">
                                    <p class="text-[0.75rem] font-black text-slate-800"><?= date('H:i', strtotime($s['start_time'])) ?></p>
                                    <p class="text-[0.6rem] font-bold text-slate-400"><?= date('H:i', strtotime($s['end_time'])) ?></p>
                                </div>
                                <div class="w-[1px] h-10 bg-slate-50"></div>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 mb-1.5">
                                        <span class="px-2 py-0.5 rounded-md text-[0.55rem] font-black uppercase tracking-tighter" style="background:<?= $index % 2 === 0 ? 'var(--m3-primary-tonal)' : 'var(--guru-accent-cyan-soft)' ?>; color:<?= $index % 2 === 0 ? 'var(--m3-primary-strong)' : 'var(--guru-accent-cyan)' ?>;"><?= htmlspecialchars($s['class_name'] ?? '-') ?></span>
                                        <?php if (!empty($s['duty_role'])): ?>
                                            <span class="px-2 py-0.5 rounded-md bg-slate-50 text-slate-400 text-[0.55rem] font-black uppercase tracking-tighter"><?= htmlspecialchars($s['duty_role']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <h4 class="text-[0.85rem] font-black text-slate-800 leading-tight truncate"><?= htmlspecialchars($s['activity']) ?></h4>
                                    <p class="text-[0.6rem] text-slate-400 font-bold uppercase tracking-widest mt-1"><i class="fas fa-location-dot mr-1 opacity-40"></i> <?= htmlspecialchars($s['unit'] ?? '-') ?></p>
                                </div>
                                <a href="<?= APP_URL ?>/staff?page=jurnal&schedule_id=<?= $s['id'] ?>&class=<?= urlencode($s['class_name'] ?? '') ?>" 
                                   class="w-10 h-10 rounded-xl flex items-center justify-center transition-all btn-press"
                                   style="background:linear-gradient(135deg, var(--guru-accent-violet-soft), #ede9fe); color:var(--guru-accent-violet);">
                                    <i class="fas fa-pen-to-square text-sm"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Proposals Section (Pending & Rejected) -->
    <?php if (!empty($proposals)): ?>
    <div class="mt-8 animate-fade-in-up stagger-3">
        <div class="flex justify-between items-center px-2 mb-4">
            <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest italic">Pengajuan Jadwal</h3>
            <span class="badge-m3 primary text-[0.55rem]"><?= count($proposals) ?> Pengajuan</span>
        </div>
        <div class="space-y-3">
            <?php foreach ($proposals as $p): 
                $isPending = $p['status'] === 'Pending';
                $statusColor = $isPending ? 'bg-amber-50 text-amber-600 border-amber-200' : 'bg-red-50 text-red-500 border-red-200';
                $statusIcon = $isPending ? 'fa-clock' : 'fa-times-circle';
                $statusLabel = $isPending ? 'Menunggu' : 'Ditolak';
            ?>
                <div class="card-m3 !p-4 !mb-0 border <?= $isPending ? 'border-amber-100' : 'border-red-100' ?>">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0 <?= $isPending ? 'bg-amber-50 text-amber-500' : 'bg-red-50 text-red-400' ?>">
                            <i class="fas <?= $statusIcon ?>"></i>
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2 mb-1">
                                <span class="px-2 py-0.5 rounded-md text-[0.5rem] font-black uppercase tracking-wider border <?= $statusColor ?>"><?= $statusLabel ?></span>
                                <span class="text-[0.55rem] font-bold text-slate-400"><?= htmlspecialchars($p['day']) ?></span>
                            </div>
                            <h4 class="text-[0.8rem] font-bold text-slate-700 truncate"><?= htmlspecialchars($p['activity']) ?></h4>
                            <p class="text-[0.6rem] text-slate-400 font-semibold mt-0.5">
                                <?= date('H:i', strtotime($p['start_time'])) ?> - <?= date('H:i', strtotime($p['end_time'])) ?>
                                · <?= htmlspecialchars($p['class_name'] ?? '-') ?>
                                <br>
                                <span class="text-[0.55rem] text-blue-500 italic mt-1 inline-block">Periode: <?= htmlspecialchars($p['period_name'] ?? '-') ?></span>
                            </p>
                            <?php if (!$isPending && !empty($p['reject_reason'])): ?>
                                <p class="text-[0.6rem] text-red-400 font-semibold mt-1 italic">
                                    <i class="fas fa-info-circle mr-1"></i> <?= htmlspecialchars($p['reject_reason']) ?>
                                </p>
                            <?php endif; ?>
                        </div>
                        <?php if ($isPending): ?>
                            <button onclick="deleteProposal(<?= $p['id'] ?>)" class="w-9 h-9 rounded-xl bg-red-50 text-red-400 flex items-center justify-center flex-shrink-0 active:scale-90 transition-transform">
                                <i class="fas fa-trash-can text-xs"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- FAB: Add Schedule -->
    <div class="fixed bottom-28 right-5 z-50">
        <button onclick="openProposalModal()" class="w-14 h-14 rounded-2xl flex items-center justify-center shadow-xl active:scale-90 transition-transform"
                style="background: linear-gradient(135deg, var(--m3-primary-strong), var(--m3-primary)); box-shadow: 0 14px 28px rgba(51,140,255,0.35);">
            <i class="fas fa-plus text-xl text-white"></i>
        </button>
    </div>
</div>

<!-- Modal: Ajukan Jadwal Baru -->
<div id="modalProposal" class="fixed inset-0 z-[99999] hidden overflow-y-auto">
    <div class="flex min-h-screen items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeProposalModal()"></div>
        <div class="relative bg-white rounded-t-[2rem] sm:rounded-[2rem] w-full max-w-md shadow-2xl animate-scale-up" style="max-height: 90vh; display: flex; flex-direction: column;">
            <!-- Header -->
            <div class="flex items-center justify-between p-6 pb-4 flex-shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center text-lg" style="background: var(--m3-primary-tonal); color: var(--m3-primary-strong);">
                        <i class="fas fa-calendar-plus"></i>
                    </div>
                    <h3 class="text-lg font-black text-slate-800">Ajukan Jadwal</h3>
                </div>
                <button type="button" onclick="closeProposalModal()" class="text-slate-400 hover:text-slate-600"><i class="fas fa-times text-xl"></i></button>
            </div>
            <!-- Body (scrollable) -->
            <div class="px-6 pb-6 overflow-y-auto flex-1 min-h-0">
                <form id="formProposal" class="space-y-4">
                    <input type="hidden" name="submit_schedule" value="1">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    
                    <div>
                        <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Periode Jadwal *</label>
                        <select name="period_id" required class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih Periode</option>
                            <?php foreach ($periods as $p): ?>
                                <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['period_name']) ?> (<?= date('d/m', strtotime($p['start_date'])) ?> - <?= date('d/m', strtotime($p['end_date'])) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-[0.55rem] text-slate-400 mt-1 italic ml-1">* Buat Periode terlebih dahulu jika belum ada</p>
                    </div>

                    <div class="mb-4">
                        <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Hari Pelaksanaan *</label>
                        <div class="grid grid-cols-2 gap-2">
                            <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $dayName): ?>
                                <label class="flex items-center p-3 bg-slate-50 border border-slate-200 rounded-xl cursor-pointer hover:bg-slate-100 transition-colors">
                                    <input type="checkbox" name="days[]" value="<?= $dayName ?>" class="w-4 h-4 text-blue-500 bg-white border-slate-300 rounded focus:ring-blue-500 focus:ring-2">
                                    <span class="ml-2 text-sm font-semibold text-slate-700"><?= $dayName ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Jam Kegiatan *</label>
                        <div class="relative">
                            <select name="jam_kegiatan" required class="w-full px-4 py-3.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 appearance-none transition-all">
                                <option value="">Pilih Jam Kegiatan</option>
                                <option value="07.00-09.00">07.00 - 09.00</option>
                                <option value="09.00-11.30">09.00 - 11.30</option>
                                <option value="13.00-16.00">13.00 - 16.00</option>
                            </select>
                            <i class="fas fa-chevron-down absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Aktivitas / Kegiatan *</label>
                        <input type="text" name="activity" required placeholder="Contoh: Piket Pagi, Administrasi..." class="w-full px-4 py-3.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all placeholder:text-slate-400">
                    </div>

                    <div class="mb-6">
                        <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Target Kegiatan *</label>
                        <input type="text" name="class_name" required placeholder="Contoh: Menyelesaikan laporan..." class="w-full px-4 py-3.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all placeholder:text-slate-400">
                    </div>

                    <button type="submit" id="btnSubmitProposal" class="w-full py-4 mt-2 bg-blue-600 text-white rounded-xl font-bold uppercase tracking-widest text-[0.75rem] shadow-lg shadow-blue-500/30 active:scale-[0.98] transition-transform">
                        <i class="fas fa-paper-plane mr-2"></i> Kirim Pengajuan
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Buat Periode Baru -->
<div id="modalPeriod" class="fixed inset-0 z-[99999] hidden overflow-y-auto">
    <div class="flex min-h-screen items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closePeriodModal()"></div>
        <div class="relative bg-white rounded-t-[2rem] sm:rounded-[2rem] w-full max-w-md shadow-2xl animate-scale-up" style="max-height: 90vh; display: flex; flex-direction: column;">
            <!-- Header -->
            <div class="flex items-center justify-between p-6 pb-4 flex-shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center text-lg" style="background: var(--guru-accent-amber-soft); color: var(--guru-accent-amber);">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <h3 class="text-lg font-black text-slate-800">Buat Periode</h3>
                </div>
                <button type="button" onclick="closePeriodModal()" class="text-slate-400 hover:text-slate-600"><i class="fas fa-times text-xl"></i></button>
            </div>
            <!-- Body -->
            <div class="px-6 pb-6 overflow-y-auto flex-1 min-h-0">
                <form id="formPeriod" class="space-y-4">
                    <input type="hidden" name="create_schedule_period" value="1">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    
                    <div>
                        <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Nama Periode *</label>
                        <input type="text" name="period_name" required placeholder="Contoh: Semester Ganjil 2026..." class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Tanggal Mulai *</label>
                            <input type="date" name="start_date" required class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100">
                        </div>
                        <div>
                            <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Tanggal Akhir *</label>
                            <input type="date" name="end_date" required class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100">
                        </div>
                    </div>

                    <button type="submit" id="btnSubmitPeriod" class="w-full py-4 mt-2 bg-amber-500 text-white rounded-xl font-bold uppercase tracking-widest text-[0.75rem] shadow-lg shadow-amber-500/30 active:scale-[0.98] transition-transform">
                        <i class="fas fa-save mr-2"></i> Simpan Periode
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
.no-scrollbar::-webkit-scrollbar { display: none; }
.no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
.stagger-1 { animation-delay: 0.1s; }
.stagger-2 { animation-delay: 0.2s; }
.stagger-3 { animation-delay: 0.3s; }
</style>

<script>
function openPeriodModal() {
    document.getElementById('modalPeriod').classList.remove('hidden');
}
function closePeriodModal() {
    document.getElementById('modalPeriod').classList.add('hidden');
}

function openProposalModal() {
    document.getElementById('modalProposal').classList.remove('hidden');
}
function closeProposalModal() {
    document.getElementById('modalProposal').classList.add('hidden');
}

// Submit proposal via AJAX
document.getElementById('formProposal').addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitProposal');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Mengirim...';

    try {
        const formData = new FormData(this);
        const response = await fetch('<?= APP_URL ?>/staff/index.php?page=jadwal', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();
        
        if (result.success) {
            closeProposalModal();
            if (typeof Notify !== 'undefined') {
                Notify.show({ type: 'success', title: 'Berhasil', message: result.message });
            }
            // Reload page after short delay
            setTimeout(() => { window.location.reload(); }, 800);
        } else {
            if (typeof Notify !== 'undefined') {
                Notify.show({ type: 'error', title: 'Gagal', message: result.message });
            }
        }
    } catch (err) {
        if (typeof Notify !== 'undefined') {
            Notify.show({ type: 'error', title: 'Error', message: 'Gagal menghubungi server' });
        }
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-paper-plane mr-2"></i> Kirim Pengajuan';
    }
});

// Submit period via AJAX
document.getElementById('formPeriod').addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitPeriod');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Menyimpan...';

    try {
        const formData = new FormData(this);
        const response = await fetch('<?= APP_URL ?>/staff/index.php?page=jadwal', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();
        
        if (result.success) {
            closePeriodModal();
            if (typeof Notify !== 'undefined') {
                Notify.show({ type: 'success', title: 'Berhasil', message: result.message });
            }
            setTimeout(() => { window.location.reload(); }, 800);
        } else {
            if (typeof Notify !== 'undefined') {
                Notify.show({ type: 'error', title: 'Gagal', message: result.message });
            }
        }
    } catch (err) {
        if (typeof Notify !== 'undefined') {
            Notify.show({ type: 'error', title: 'Error', message: 'Gagal menghubungi server' });
        }
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-save mr-2"></i> Simpan Periode';
    }
});

// Delete pending proposal
async function deleteProposal(id) {
    if (typeof ConfirmModal !== 'undefined') {
        ConfirmModal.show({
            title: 'Hapus Pengajuan',
            message: 'Yakin ingin menghapus pengajuan jadwal ini?',
            confirmText: 'Ya, Hapus',
            type: 'danger',
            callback: async function(confirmed) {
                if (!confirmed) return;
                await doDeleteProposal(id);
            }
        });
    } else {
        if (confirm('Yakin ingin menghapus pengajuan jadwal ini?')) {
            await doDeleteProposal(id);
        }
    }
}

async function doDeleteProposal(id) {
    try {
        const formData = new FormData();
        formData.append('delete_schedule', '1');
        formData.append('schedule_id', id);
        formData.append('csrf_token', '<?= $_SESSION['csrf_token'] ?? '' ?>');

        const response = await fetch('<?= APP_URL ?>/staff/index.php?page=jadwal', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();
        
        if (result.success) {
            if (typeof Notify !== 'undefined') {
                Notify.show({ type: 'success', title: 'Berhasil', message: result.message });
            }
            setTimeout(() => { window.location.reload(); }, 800);
        } else {
            if (typeof Notify !== 'undefined') {
                Notify.show({ type: 'error', title: 'Gagal', message: result.message });
            }
        }
    } catch (err) {
        if (typeof Notify !== 'undefined') {
            Notify.show({ type: 'error', title: 'Error', message: 'Gagal menghubungi server' });
        }
    }
}

// Delete period
async function deletePeriod(id) {
    if (typeof ConfirmModal !== 'undefined') {
        ConfirmModal.show({
            title: 'Hapus Periode',
            message: 'Yakin ingin menghapus periode ini? Pastikan tidak ada jadwal yang terikat.',
            confirmText: 'Ya, Hapus',
            type: 'danger',
            callback: async function(confirmed) {
                if (!confirmed) return;
                await doDeletePeriod(id);
            }
        });
    } else {
        if (confirm('Yakin ingin menghapus periode ini?')) {
            await doDeletePeriod(id);
        }
    }
}

async function doDeletePeriod(id) {
    try {
        const formData = new FormData();
        formData.append('delete_schedule_period', '1');
        formData.append('period_id', id);
        formData.append('csrf_token', '<?= $_SESSION['csrf_token'] ?? '' ?>');

        const response = await fetch('<?= APP_URL ?>/staff/index.php?page=jadwal', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();
        
        if (result.success) {
            if (typeof Notify !== 'undefined') {
                Notify.show({ type: 'success', title: 'Berhasil', message: result.message });
            }
            setTimeout(() => { window.location.reload(); }, 800);
        } else {
            if (typeof Notify !== 'undefined') {
                Notify.show({ type: 'error', title: 'Gagal', message: result.message });
            }
        }
    } catch (err) {
        if (typeof Notify !== 'undefined') {
            Notify.show({ type: 'error', title: 'Error', message: 'Gagal menghubungi server' });
        }
    }
}

// Move modals to body to prevent z-index issues with bottom nav
document.addEventListener('DOMContentLoaded', function() {
    const modalPeriod = document.getElementById('modalPeriod');
    if (modalPeriod) document.body.appendChild(modalPeriod);
    
    const modalProposal = document.getElementById('modalProposal');
    if (modalProposal) document.body.appendChild(modalProposal);
});
</script>
