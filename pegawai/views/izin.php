<?php
/**
 * Izin View - Staff
 */

// Use existing helper if available, or just proceed if table already exists from Guru setup
if (function_exists('ensure_teacher_izin_schema')) {
    ensure_teacher_izin_schema();
}

$izin_rows = [];
$staff_schedules = [];

if ($employee) {
    try {
        $stmt = $pdo->prepare("
            SELECT *
            FROM teacher_izin_requests
            WHERE employee_id = ?
            ORDER BY izin_date DESC, id DESC
            LIMIT 40
        ");
        $stmt->execute([$employee['id']]);
        $izin_rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Fetch Weekly Schedule for Staff
        $stmtSched = $pdo->prepare("
            SELECT id, day, start_time, end_time, room_name, activity
            FROM staff_schedules
            WHERE employee_id = ?
            ORDER BY FIELD(day, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'), start_time ASC
        ");
        $stmtSched->execute([$employee['id']]);
        $staff_schedules = $stmtSched->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        $izin_rows = [];
        $staff_schedules = [];
    }
}

$status_badge = [
    'Pending' => 'bg-amber-50 text-amber-600 border border-amber-100',
    'Approved' => 'bg-blue-50 text-blue-600 border border-blue-100',
    'Rejected' => 'bg-rose-50 text-rose-600 border border-rose-100',
    'Cancelled' => 'bg-slate-100 text-slate-500 border border-slate-200'
];

$type_labels = [
    'tidak_masuk' => 'Izin Tidak Masuk',
    'keluar_kelas' => 'Izin Keluar Kantor / Unit',
    'keluar_sekolah' => 'Izin Keluar Sekolah (Tugas Luar)'
];
?>

<div class="mobile-container pt-4 pb-24 space-y-4 animate-fade-in">
    <div class="card-m3 overflow-hidden relative" style="background: linear-gradient(135deg, #2f72cf, #4f94ef); color: white; border: none; box-shadow: 0 16px 30px rgba(37, 99, 235, 0.26);">
        <div class="absolute -right-10 -top-10 w-32 h-32 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute -left-10 -bottom-10 w-28 h-28 rounded-full bg-white/10 blur-2xl"></div>
        <div class="relative z-10 flex items-start justify-between gap-3">
            <div>
                <p class="text-[0.58rem] font-black text-white/65 uppercase tracking-[0.16em] mb-1.5">Izin Staff</p>
                <h2 class="text-lg font-black leading-tight">Pengajuan Izin Kerja</h2>
                <p class="text-[0.62rem] font-bold text-white/75 mt-1">Approval oleh Pimpinan / HRD</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-white/15 border border-white/20 flex items-center justify-center shrink-0">
                <i class="fas fa-file-circle-check text-white/90 text-sm"></i>
            </div>
        </div>
    </div>

    <div class="card-m3 !p-4 shadow-sm border-emerald-50/50">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                <i class="fas fa-pen-to-square"></i>
            </div>
            <div>
                <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest leading-none">Form Izin Staff</h3>
                <p class="text-[0.6rem] font-bold text-slate-400 uppercase mt-1">Isi data pengajuan izin</p>
            </div>
        </div>

        <form method="POST" action="?page=izin" class="space-y-3">
            <?= csrf_field() ?>

            <div>
                <label class="block text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-1">Jenis Izin</label>
                <select name="izin_type" id="izinType" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-[0.72rem] font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="tidak_masuk">Izin Tidak Masuk</option>
                    <option value="keluar_kelas">Izin Keluar Kantor / Unit</option>
                    <option value="keluar_sekolah">Izin Keluar Sekolah (Tugas Luar)</option>
                </select>
            </div>

            <div>
                <label class="block text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-1">Tanggal</label>
                <input type="date"
                       name="izin_date"
                       value="<?= date('Y-m-d') ?>"
                       required
                       class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-[0.72rem] font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-200">
            </div>

            <div id="timeRangeWrap" class="hidden space-y-3">
                <div id="scheduleQuickSelect" class="bg-blue-50/50 rounded-2xl p-3 border border-blue-100 hidden">
                    <p class="text-[0.58rem] font-black text-blue-600 uppercase tracking-widest mb-2 flex items-center gap-2">
                        <i class="fas fa-clock"></i> Pilih dari Shift <span id="currentDayLabel" class="text-blue-400"></span>
                    </p>
                    <div id="scheduleChips" class="flex flex-wrap gap-2">
                        <!-- Chips injected by JS -->
                    </div>
                </div>

                <input type="hidden" name="time_start" id="timeStart">
                <input type="hidden" name="time_end" id="timeEnd">
            </div>

            <div>
                <label class="block text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-1">Alasan</label>
                <textarea name="reason"
                          rows="3"
                          required
                          placeholder="Jelaskan alasan izin secara singkat..."
                          class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-[0.72rem] font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-200"></textarea>
            </div>

            <button type="submit"
                    name="submit_izin"
                    value="1"
                    class="w-full py-3 rounded-xl bg-blue-600 text-white text-[0.7rem] font-black uppercase tracking-wider shadow-md">
                Kirim Pengajuan Izin
            </button>
        </form>
    </div>

    <div class="card-m3 !p-4 shadow-sm border-slate-50">
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest">Riwayat Izin</h3>
            <span class="text-[0.58rem] font-black text-slate-400 uppercase"><?= count($izin_rows) ?> data</span>
        </div>

        <?php if (empty($izin_rows)): ?>
            <div class="text-center py-8 opacity-70">
                <i class="fas fa-inbox text-slate-200 text-3xl mb-3"></i>
                <p class="text-[0.65rem] font-black text-slate-400 uppercase tracking-widest">Belum Ada Data</p>
            </div>
        <?php else: ?>
            <div class="space-y-2.5">
                <?php foreach ($izin_rows as $row): ?>
                    <?php
                    $status = (string) ($row['status'] ?? 'Pending');
                    $badge_class = $status_badge[$status] ?? 'bg-slate-100 text-slate-500 border border-slate-200';
                    $izin_type = (string) ($row['izin_type'] ?? '');
                    $type_label = $type_labels[$izin_type] ?? strtoupper(str_replace('_', ' ', $izin_type));
                    ?>
                    <div class="rounded-2xl border border-slate-100 p-3 bg-white">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-1"><?= date('d M Y', strtotime((string) $row['izin_date'])) ?></p>
                                <p class="text-[0.75rem] font-black text-slate-800 leading-tight"><?= htmlspecialchars($type_label) ?></p>
                                <?php if (!empty($row['time_start']) && !empty($row['time_end'])): ?>
                                    <p class="text-[0.62rem] font-bold text-blue-600 mt-1">
                                        <?= date('H:i', strtotime((string) $row['time_start'])) ?> - <?= date('H:i', strtotime((string) $row['time_end'])) ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <span class="shrink-0 px-2 py-1 rounded-lg text-[0.55rem] font-black uppercase tracking-widest <?= $badge_class ?>">
                                <?= htmlspecialchars($status) ?>
                            </span>
                        </div>
                        <p class="mt-2 text-[0.66rem] font-semibold text-slate-600 leading-relaxed"><?= nl2br(htmlspecialchars((string) ($row['reason'] ?? '-'))) ?></p>

                        <?php if ($status === 'Pending'): ?>
                            <form method="POST" action="?page=izin" class="mt-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="request_id" value="<?= (int) $row['id'] ?>">
                                <button type="submit"
                                        name="cancel_izin"
                                        value="1"
                                        class="text-[0.58rem] font-black uppercase tracking-widest text-rose-500">
                                    Batalkan Pengajuan
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    const typeEl = document.getElementById('izinType');
    const dateEl = document.querySelector('input[name="izin_date"]');
    const timeWrap = document.getElementById('timeRangeWrap');
    const quickSelectWrap = document.getElementById('scheduleQuickSelect');
    const chipsContainer = document.getElementById('scheduleChips');
    const dayLabel = document.getElementById('currentDayLabel');
    const timeStartInput = document.getElementById('timeStart');
    const timeEndInput = document.getElementById('timeEnd');

    const staffSchedules = <?= json_encode($staff_schedules) ?>;
    const daysIndo = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    let selectedSessions = [];

    const updateScheduleOutput = () => {
        if (selectedSessions.length === 0) {
            timeStartInput.value = '';
            timeEndInput.value = '';
            return;
        }

        const sorted = [...selectedSessions].sort((a, b) => a.start_time.localeCompare(b.start_time));
        timeStartInput.value = sorted[0].start_time.substring(0, 5);
        timeEndInput.value = sorted[sorted.length - 1].end_time.substring(0, 5);
    };

    const updateScheduleChips = () => {
        if (!dateEl.value) return;
        
        const dateObj = new Date(dateEl.value);
        const dayName = daysIndo[dateObj.getDay()];
        dayLabel.textContent = `(${dayName})`;

        const daySchedules = staffSchedules.filter(s => s.day === dayName);
        
        chipsContainer.innerHTML = '';
        if (daySchedules.length === 0) {
            quickSelectWrap.classList.add('hidden');
            return;
        }

        quickSelectWrap.classList.remove('hidden');
        daySchedules.forEach(s => {
            const isSelected = selectedSessions.some(sel => sel.id === s.id);
            const chip = document.createElement('button');
            chip.type = 'button';
            
            if (isSelected) {
                chip.className = 'px-3 py-1.5 rounded-lg bg-blue-600 border border-blue-600 text-[0.62rem] font-black text-white shadow-sm transition-all';
                chip.innerHTML = `${s.start_time.substring(0, 5)} - ${s.end_time.substring(0, 5)}<br><span class="text-[0.55rem] text-blue-100 opacity-80">${s.room_name || ''}</span>`;
            } else {
                chip.className = 'px-3 py-1.5 rounded-lg bg-white border border-blue-100 text-[0.62rem] font-black text-blue-600 hover:bg-blue-50 transition-all';
                chip.innerHTML = `${s.start_time.substring(0, 5)} - ${s.end_time.substring(0, 5)}<br><span class="text-[0.55rem] text-slate-400 opacity-75">${s.room_name || ''}</span>`;
            }
            
            chip.onclick = () => {
                const idx = selectedSessions.findIndex(sel => sel.id === s.id);
                if (idx > -1) {
                    selectedSessions.splice(idx, 1);
                } else {
                    selectedSessions.push(s);
                }
                updateScheduleChips();
                updateScheduleOutput();
            };
            
            chipsContainer.appendChild(chip);
        });
    };

    const sync = () => {
        const type = (typeEl.value || '').toLowerCase();
        const isTimeNeeded = (type === 'keluar_kelas' || type === 'keluar_sekolah');
        timeWrap.classList.toggle('hidden', !isTimeNeeded);
        if (isTimeNeeded) {
            updateScheduleChips();
        }
    };

    typeEl.addEventListener('change', sync);
    dateEl.addEventListener('change', () => {
        selectedSessions = [];
        updateScheduleChips();
        updateScheduleOutput();
    });
    sync();
})();
</script>
