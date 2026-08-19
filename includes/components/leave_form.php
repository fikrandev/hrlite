<?php
/**
 * Shared Leave Request Form Component
 * 
 * Required variables:
 * - $theme: 'guru' (blue) or 'pegawai' (green)
 */

$theme_config = [
    'guru' => [
        'icon_bg' => 'bg-blue-100',
        'icon_color' => 'text-blue-500',
        'btn_style' => 'style="background: linear-gradient(135deg, #3B82F6 0%, #2563EB 100%); color: white; box-shadow: 0 4px 15px rgba(59, 130, 246, 0.4);"',
        'card_selected' => 'bg-blue-500 text-white shadow-lg shadow-blue-500/30',
        'card_hover' => 'hover:border-blue-400 hover:bg-blue-50',
        'primary_color' => '#3B82F6'
    ],
    'pegawai' => [
        'icon_bg' => 'bg-emerald-100',
        'icon_color' => 'text-emerald-500',
        'btn_style' => 'style="background: linear-gradient(135deg, #10B981 0%, #059669 100%); color: white; box-shadow: 0 4px 15px rgba(16, 185, 129, 0.4);"',
        'card_selected' => 'bg-emerald-500 text-white shadow-lg shadow-emerald-500/30',
        'card_hover' => 'hover:border-emerald-400 hover:bg-emerald-50',
        'primary_color' => '#10B981'
    ]
];

$t = $theme_config[$theme ?? 'guru'];

// Generate dates for the current month and next month
$today = new DateTime();
$current_month = clone $today;
$next_month = (clone $today)->modify('first day of next month');

function generateMonthDates($month_start, $theme_color)
{
    $dates = [];
    $month_end = (clone $month_start)->modify('last day of this month');
    $current = clone $month_start;
    $current->modify('first day of this month');

    while ($current <= $month_end) {
        $dates[] = [
            'date' => $current->format('Y-m-d'),
            'day' => $current->format('d'),
            'day_name' => $current->format('D'),
            'is_weekend' => in_array($current->format('w'), ['0', '6']),
            'is_past' => $current < new DateTime('today')
        ];
        $current->modify('+1 day');
    }
    return $dates;
}

$current_month_dates = generateMonthDates($current_month, $t['primary_color']);
$next_month_dates = generateMonthDates($next_month, $t['primary_color']);

$months_indo = [
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember'
];
?>
<!-- Material 3 Leave Form Card -->
<div class="card-m3 animate-fade-in-up stagger-1">
    <div class="flex items-center gap-3 mb-6">
        <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
            <i class="fas fa-paper-plane text-sm"></i>
        </div>
        <div>
            <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest">Ajukan Cuti</h3>
            <p class="text-[0.6rem] font-bold text-slate-400 uppercase">Pilih tanggal rencana cuti</p>
        </div>
    </div>

    <form method="POST" class="space-y-5" id="leaveForm">
        <?= csrf_field() ?>
        <input type="hidden" name="submit_leave" value="1">
        <input type="hidden" name="selected_dates" id="selectedDatesInput" value="">
        <input type="hidden" name="leave_type_id" id="leaveTypeIdInput" value="">

        <!-- Input Group: Type (Dynamic from DB) -->
        <?php
        // Fetch active leave types from DB
        $form_leave_types = $pdo->query("SELECT * FROM leave_types WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();
        // Build balance map for JS
        $balance_js = [];
        if (!empty($leave_balances)) {
            foreach ($leave_balances as $lb) {
                $balance_js[$lb['leave_type_id']] = (int) $lb['remaining_leave'];
            }
        }
        ?>
        <div class="space-y-1.5">
            <label class="text-[0.65rem] font-black text-slate-400 uppercase tracking-[0.1em] px-1">Jenis Layanan Cuti</label>
            <select name="leave_type" id="leaveTypeSelect" class="w-full px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-xs font-bold text-slate-700 focus:border-blue-600 focus:bg-white transition-all appearance-none outline-none" required onchange="onLeaveTypeChange(this)">
                <option value="">-- Pilih Jenis --</option>
                <?php foreach ($form_leave_types as $flt): ?>
                    <?php $bal_val = $balance_js[$flt['id']] ?? 0; ?>
                    <option value="<?= htmlspecialchars($flt['name']) ?>" data-id="<?= $flt['id'] ?>" data-days="<?= $flt['default_days'] ?>" data-balance="<?= $bal_val ?>">
                        <?= htmlspecialchars($flt['name']) ?> (saldo: <?= $bal_val ?> hari)
                    </option>
                <?php endforeach; ?>
            </select>
            <!-- Saldo info badge -->
            <div id="leaveTypeInfo" class="hidden px-1 mt-1">
                <span id="leaveTypeInfoBadge" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[0.6rem] font-bold"></span>
            </div>
        </div>

        <!-- Date Picker Section -->
        <div class="space-y-3">
            <div class="flex items-center justify-between px-1">
                <label class="text-[0.65rem] font-black text-slate-400 uppercase tracking-[0.1em]">Pilih Tanggal</label>
                <span id="selectedCount" class="text-[0.6rem] font-black text-blue-600 bg-blue-50 px-2 py-0.5 rounded-md">0 HARI</span>
            </div>
            <p class="px-1 text-[0.56rem] font-bold text-slate-300 uppercase tracking-wider">
                Klik tanggal awal lalu tanggal akhir untuk pilih rentang otomatis
            </p>

            <!-- Month Tabs (M3 Filter Chips style) -->
            <div class="flex gap-2">
                <button type="button" onclick="showMonth('current')" id="tabCurrent"
                    class="flex-1 py-2 px-3 rounded-full text-[0.6rem] font-black uppercase tracking-widest transition-all bg-slate-100 text-slate-400">
                    <?= $months_indo[(int) $current_month->format('n')] ?>
                </button>
                <button type="button" onclick="showMonth('next')" id="tabNext"
                    class="flex-1 py-2 px-3 rounded-full text-[0.6rem] font-black uppercase tracking-widest transition-all bg-slate-50 text-slate-300">
                    <?= $months_indo[(int) $next_month->format('n')] ?>
                </button>
            </div>

            <!-- Calendar Display -->
            <div class="bg-white p-3 rounded-2xl border border-slate-50">
                <!-- Day Headers -->
                <div class="grid grid-cols-7 gap-1 mb-2">
                    <?php foreach (['Mi', 'Se', 'Se', 'Ra', 'Ka', 'Ju', 'Sa'] as $day): ?>
                        <div class="text-center text-[0.55rem] font-black text-slate-300 uppercase"><?= $day ?></div>
                    <?php endforeach; ?>
                </div>

                <!-- Current Month Dates -->
                <div id="monthCurrent" class="grid grid-cols-7 gap-1">
                    <?php
                    $first_day = (new DateTime($current_month->format('Y-m-01')))->format('w');
                    for ($i = 0; $i < $first_day; $i++): ?>
                        <div class="aspect-square"></div>
                    <?php endfor; ?>

                    <?php foreach ($current_month_dates as $d): ?>
                        <button type="button"
                            class="date-button rounded-lg aspect-square text-[0.7rem] font-bold <?= $d['is_past'] ? 'opacity-20 cursor-not-allowed' : ($d['is_weekend'] ? 'text-red-400' : 'text-slate-600') ?>"
                            data-date="<?= $d['date'] ?>" <?= $d['is_past'] ? 'disabled' : '' ?>
                            onclick="toggleDate(this, '<?= $d['date'] ?>')">
                            <?= $d['day'] ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <!-- Next Month Dates -->
                <div id="monthNext" class="grid grid-cols-7 gap-1 hidden">
                    <?php
                    $first_day = (new DateTime($next_month->format('Y-m-01')))->format('w');
                    for ($i = 0; $i < $first_day; $i++): ?>
                        <div class="aspect-square"></div>
                    <?php endfor; ?>

                    <?php foreach ($next_month_dates as $d): ?>
                        <button type="button" class="date-button rounded-lg aspect-square text-[0.7rem] font-bold <?= $d['is_weekend'] ? 'text-red-400' : 'text-slate-600' ?>"
                            data-date="<?= $d['date'] ?>" onclick="toggleDate(this, '<?= $d['date'] ?>')">
                            <?= $d['day'] ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Selected Dates Tags -->
        <div id="selectedDatesPreview" class="hidden px-1">
            <div id="selectedDatesTags" class="flex flex-wrap gap-2"></div>
        </div>

        <?php if (($theme ?? 'guru') === 'guru'): ?>
        <!-- Delegasi Jadwal Mengajar (Guru Pengganti) -->
        <div id="delegationSection" class="hidden space-y-2 mt-4">
            <label class="text-[0.65rem] font-black text-slate-400 uppercase tracking-[0.1em] px-1">Delegasi Jadwal Mengajar <span class="text-slate-300">(opsional)</span></label>
            <div id="delegationList" class="space-y-2"></div>
            <input type="hidden" name="delegation_details" id="delegationDetailsInput" value="{}">
        </div>
        <?php endif; ?>

        <!-- Alasan -->
        <div class="space-y-1.5">
            <label class="text-[0.65rem] font-black text-slate-400 uppercase tracking-[0.1em] px-1">Alasan Penjelasan</label>
            <textarea name="reason" id="reasonInput" class="w-full h-24 px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-xs font-bold text-slate-700 focus:border-blue-600 focus:bg-white transition-all outline-none resize-none"
                placeholder="Tuliskan alasan lengkap pengajuan cuti Anda..."></textarea>
        </div>

        <!-- File Upload -->
        <div class="space-y-2">
            <label class="text-[0.65rem] font-black text-slate-400 uppercase tracking-[0.1em] px-1">Lampiran Pendukung</label>
            <div class="relative">
                <input type="file" name="attachments[]" id="attachmentInput" multiple accept="image/*,application/pdf" class="hidden" onchange="handleFileSelect(this)">
                <div onclick="document.getElementById('attachmentInput').click()"
                    class="border border-dashed border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:bg-slate-50 transition-colors">
                    <i class="fas fa-cloud-arrow-up text-xl text-slate-300 mb-1"></i>
                    <p class="text-[0.6rem] text-slate-400 font-bold uppercase">Ketuk untuk upload file bukti</p>
                </div>
                <div id="filePreviewContainer" class="grid grid-cols-5 gap-2 mt-2 hidden"></div>
            </div>
        </div>

        <button type="button" class="w-full py-4 bg-blue-600 text-white rounded-2xl font-black uppercase tracking-widest text-[0.7rem] shadow-lg shadow-blue-100 btn-press disabled:opacity-30" id="submitBtn" disabled
            onclick="showConfirmModal()">
            Kirim Pengajuan
        </button>
    </form>
</div>

<!-- M3 Confirmation Modal -->
<div id="confirmModal" class="fixed inset-0 z-[9999] hidden overflow-y-auto p-4 sm:p-6" style="min-height: 100dvh; padding-top: max(1rem, env(safe-area-inset-top)); padding-bottom: max(1rem, env(safe-area-inset-bottom));">
    <div class="absolute inset-0 bg-slate-950/45 backdrop-blur-md" onclick="closeConfirmModal()"></div>
    <div class="relative flex min-h-full items-center justify-center">
        <div class="relative w-full max-w-xs bg-white rounded-[28px] p-6 shadow-[0_24px_80px_rgba(15,23,42,0.24)] animate-modal-in max-h-[90vh] overflow-y-auto">
        <div class="text-center">
            <div class="w-12 h-12 bg-blue-50 text-blue-600 rounded-2xl flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-check-to-slot text-xl"></i>
            </div>
            <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest mb-1">Konfirmasi</h3>
            <p class="text-[0.65rem] font-bold text-slate-400 uppercase mb-6">Ajukan cuti sekarang?</p>
            
            <div class="bg-slate-50 rounded-2xl p-4 mb-6 text-left space-y-1.5">
                <div class="flex justify-between">
                    <span class="text-[0.55rem] font-black text-slate-400 uppercase">Tipe</span>
                    <span class="text-[0.55rem] font-black text-slate-800" id="confirmLeaveType">-</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-[0.55rem] font-black text-slate-400 uppercase">Durasi</span>
                    <span class="text-[0.55rem] font-black text-blue-600" id="confirmDaysCount">0 Hari</span>
                </div>
                <hr class="border-slate-100 my-1">
                <div id="confirmDatesList" class="flex flex-wrap gap-1"></div>
            </div>

            <div class="flex gap-2">
                <button onclick="closeConfirmModal()" class="flex-1 py-3 bg-slate-100 text-slate-500 rounded-xl text-[0.6rem] font-black uppercase">Batal</button>
                <button onclick="submitLeaveForm()" class="flex-1 py-3 bg-blue-600 text-white rounded-xl text-[0.6rem] font-black uppercase shadow-lg shadow-blue-100">Ya, Kirim</button>
            </div>
        </div>
        </div>
    </div>
</div>

<!-- M3 Limit Modal -->
<div id="leaveLimitModal" class="fixed inset-0 z-[9999] hidden overflow-y-auto p-4 sm:p-6" style="min-height: 100dvh; padding-top: max(1rem, env(safe-area-inset-top)); padding-bottom: max(1rem, env(safe-area-inset-bottom));">
    <div class="absolute inset-0 bg-slate-950/45 backdrop-blur-md" onclick="closeLeaveLimitModal()"></div>
    <div class="relative flex min-h-full items-center justify-center">
        <div class="relative w-full max-w-xs bg-white rounded-[28px] p-6 shadow-[0_24px_80px_rgba(15,23,42,0.24)] animate-modal-in">
            <div class="text-center">
                <div class="w-12 h-12 bg-rose-50 text-rose-600 rounded-2xl flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-exclamation-triangle text-xl"></i>
                </div>
                <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest mb-2" id="leaveLimitTitle">Saldo Cuti Tidak Cukup</h3>
                <p class="text-[0.65rem] font-bold text-slate-500 leading-relaxed mb-6" id="leaveLimitMessage">Jumlah hari melebihi saldo Cuti Tahunan.</p>
                <button onclick="closeLeaveLimitModal()" class="w-full py-3 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-[0.6rem] font-black uppercase tracking-wider shadow-lg shadow-rose-200 transition-colors">Mengerti</button>
            </div>
        </div>
    </div>
</div>

<!-- M3 Success Modal -->
<div id="successModal" class="fixed inset-0 z-[9999] hidden overflow-y-auto p-4 sm:p-6" style="min-height: 100dvh; padding-top: max(1rem, env(safe-area-inset-top)); padding-bottom: max(1rem, env(safe-area-inset-bottom));">
    <div class="absolute inset-0 bg-slate-950/45 backdrop-blur-sm"></div>
    <div class="relative flex min-h-full items-center justify-center">
        <div class="relative w-full max-w-xs bg-white rounded-[1.5rem] p-8 text-center shadow-[0_20px_60px_rgba(0,0,0,0.18)] leave-notify-in">
        <div class="w-[72px] h-[72px] rounded-full bg-blue-50 flex items-center justify-center mx-auto mb-4">
            <svg viewBox="0 0 52 52" style="width:52px;height:52px;">
                <circle cx="26" cy="26" r="25" fill="none" stroke="#2563EB" stroke-width="2"
                    stroke-dasharray="157" stroke-dashoffset="157"
                    style="animation:leaveNotifyCircle .5s ease forwards;" />
                <path fill="none" stroke="#2563EB" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"
                    d="M14 27 l8 8 l16-16"
                    stroke-dasharray="40" stroke-dashoffset="40"
                    style="animation:leaveNotifyCheck .4s .4s ease forwards;" />
            </svg>
        </div>
        <h3 class="text-[0.95rem] font-bold text-slate-900 mb-1">Sukses Terkirim!</h3>
        <p class="text-[0.75rem] font-medium text-slate-500 leading-relaxed mb-6">Pengajuan Anda telah masuk dalam antrian persetujuan.</p>
        <button onclick="window.location.reload()" class="w-full py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-[0.7rem] font-black uppercase tracking-wider shadow-lg shadow-blue-200 transition-colors">Oke</button>
        </div>
    </div>
</div>

<style>
.date-button { transition: all 0.2s; border: 1px solid #f8fafc; }
.date-button.selected { background: var(--m3-primary) !important; color: white !important; transform: scale(1.1); box-shadow: 0 4px 8px rgba(0,97,224,0.3); border-color: transparent; }
.date-button:active { transform: scale(0.9); }
.animate-modal-in { animation: modalIn 0.3s cubic-bezier(0.34, 1.56, 0.64, 1); }
@keyframes modalIn { from { opacity: 0; transform: translateY(20px) scale(0.9); } to { opacity: 1; transform: translateY(0) scale(1); } }
.leave-notify-in { animation: leaveNotifyIn .3s cubic-bezier(0.34, 1.4, 0.64, 1) forwards; }
@keyframes leaveNotifyIn { from { opacity: 0; transform: scale(.85); } to { opacity: 1; transform: scale(1); } }
@keyframes leaveNotifyCircle { to { stroke-dashoffset: 0; } }
@keyframes leaveNotifyCheck { to { stroke-dashoffset: 0; } }
.date-badge { display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; background: #eff6ff; color: #1d4ed8; border-radius: 99px; font-size: 10px; font-weight: 800; text-transform: uppercase; }
.date-badge button { width: 14px; height: 14px; background: #2563eb; color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 8px; }
</style>


<script>
    // ====== Variable Declarations ======
    const selectedDates = new Set();
    const monthsIndo = {
        1: 'Jan', 2: 'Feb', 3: 'Mar', 4: 'Apr', 5: 'Mei', 6: 'Jun',
        7: 'Jul', 8: 'Agu', 9: 'Sep', 10: 'Okt', 11: 'Nov', 12: 'Des'
    };
    let currentLeaveTypeBalance = 0;
    let currentLeaveTypeName = '';
    let annualLeaveBalance = 0;
    let annualLeaveTypeName = 'Cuti Tahunan';
    let isCurrentTypeAnnual = false;

    function portalizeLeaveModal(id) {
        const modal = document.getElementById(id);
        if (modal && modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }
    }

    function setLeaveModalBodyLock(isLocked) {
        document.body.style.overflow = isLocked ? 'hidden' : '';
    }

    document.addEventListener('DOMContentLoaded', () => {
        portalizeLeaveModal('confirmModal');
        portalizeLeaveModal('leaveLimitModal');
        portalizeLeaveModal('successModal');
        refreshAnnualLeaveBalance();
    });

    function normalizeLeaveTypeName(name) {
        return (name || '').toString().trim().toLowerCase().replace(/\s+/g, ' ');
    }

    function isTahunanTypeName(name) {
        return normalizeLeaveTypeName(name).includes('tahunan');
    }

    function refreshAnnualLeaveBalance() {
        const select = document.getElementById('leaveTypeSelect');
        annualLeaveBalance = 0;
        annualLeaveTypeName = 'Cuti Tahunan';
        if (!select) return;

        for (const opt of Array.from(select.options)) {
            if (!opt.value) continue;
            if (isTahunanTypeName(opt.value)) {
                annualLeaveBalance = parseInt(opt.dataset.balance || '0', 10) || 0;
                annualLeaveTypeName = opt.value;
                break;
            }
        }
    }

    function getAnnualLimitValidation() {
        const count = selectedDates.size;
        const selectedBalance = Math.max(currentLeaveTypeBalance || 0, 0);
        const tahunanBalance = Math.max(annualLeaveBalance || 0, 0);

        if (!currentLeaveTypeName || count <= 0) {
            return { valid: true };
        }

        if (isCurrentTypeAnnual) {
            if (count > tahunanBalance) {
                return {
                    valid: false,
                    maxDays: tahunanBalance,
                    shortMessage: `Maksimal ${tahunanBalance} hari (saldo ${annualLeaveTypeName || 'Cuti Tahunan'}).`,
                    modalMessage: `Saldo ${annualLeaveTypeName || 'Cuti Tahunan'} tidak cukup. Anda hanya bisa mengambil maksimal ${tahunanBalance} hari.`
                };
            }
            return { valid: true };
        }

        if (count <= selectedBalance) {
            return { valid: true };
        }

        const overflow = count - selectedBalance;
        if (overflow <= tahunanBalance) {
            return { valid: true };
        }

        const maxDays = selectedBalance + tahunanBalance;
        return {
            valid: false,
            maxDays: maxDays,
            shortMessage: `Maksimal ${maxDays} hari (${selectedBalance} ${currentLeaveTypeName} + ${tahunanBalance} ${annualLeaveTypeName || 'Cuti Tahunan'}).`,
            modalMessage: `Pengajuan melebihi saldo Cuti Tahunan. Anda hanya bisa mengambil maksimal ${maxDays} hari: ${selectedBalance} hari dari ${currentLeaveTypeName} dan ${tahunanBalance} hari dari ${annualLeaveTypeName || 'Cuti Tahunan'}.`
        };
    }

    function openLeaveLimitModal(message, title) {
        document.getElementById('leaveLimitTitle').textContent = title || 'Saldo Cuti Tidak Cukup';
        document.getElementById('leaveLimitMessage').textContent = message || 'Jumlah hari melebihi saldo Cuti Tahunan.';
        document.getElementById('leaveLimitModal').classList.remove('hidden');
        setLeaveModalBodyLock(true);
    }

    function closeLeaveLimitModal() {
        document.getElementById('leaveLimitModal').classList.add('hidden');
        setLeaveModalBodyLock(false);
    }

    function validateAnnualLimitOrPopup() {
        const check = getAnnualLimitValidation();
        if (!check.valid) {
            openLeaveLimitModal(check.modalMessage || check.shortMessage || 'Jumlah hari melebihi saldo Cuti Tahunan.');
            return false;
        }
        return true;
    }

    // ====== Date Selection ======
    function selectDate(date) {
        selectedDates.add(date);
        document.querySelectorAll(`[data-date="${date}"]`).forEach(el => {
            if (!el.disabled) {
                el.classList.add('selected');
            }
        });
    }

    function selectDateRange(startDate, endDate) {
        const from = startDate <= endDate ? startDate : endDate;
        const to = startDate <= endDate ? endDate : startDate;

        document.querySelectorAll('.date-button[data-date]').forEach(el => {
            if (el.disabled) return;
            const date = el.dataset.date || '';
            if (date >= from && date <= to) {
                selectedDates.add(date);
                el.classList.add('selected');
            }
        });
    }

    function toggleDate(btn, date) {
        if (btn.disabled) return;

        if (selectedDates.has(date)) {
            selectedDates.delete(date);
            btn.classList.remove('selected');
            updateSelectedDisplay();
            return;
        }

        if (selectedDates.size === 1) {
            const firstSelectedDate = Array.from(selectedDates)[0];
            selectDateRange(firstSelectedDate, date);
        } else {
            selectDate(date);
        }

        updateSelectedDisplay();
    }

    function removeDate(date) {
        selectedDates.delete(date);
        document.querySelectorAll(`[data-date="${date}"]`).forEach(el => {
            el.classList.remove('selected');
        });
        updateSelectedDisplay();
    }

    function updateSelectedDisplay() {
        const count = selectedDates.size;
        document.getElementById('selectedCount').textContent = count + ' HARI';
        document.getElementById('selectedDatesInput').value = Array.from(selectedDates).sort().join(',');
        document.getElementById('submitBtn').disabled = count === 0;

        const preview = document.getElementById('selectedDatesPreview');
        const tags = document.getElementById('selectedDatesTags');

        if (count > 0) {
            preview.classList.remove('hidden');
            const sortedDates = Array.from(selectedDates).sort();
            tags.innerHTML = sortedDates.map(d => {
                const parts = d.split('-');
                const label = parseInt(parts[2]) + ' ' + monthsIndo[parseInt(parts[1])];
                return `<span class="date-badge">${label}<button type="button" onclick="removeDate('${d}')"><i class="fas fa-times"></i></button></span>`;
            }).join('');
        } else {
            preview.classList.add('hidden');
        }
    }

    // ====== Month Tabs ======
    function showMonth(which) {
        const current = document.getElementById('monthCurrent');
        const next = document.getElementById('monthNext');
        const tabCurrent = document.getElementById('tabCurrent');
        const tabNext = document.getElementById('tabNext');

        if (which === 'current') {
            current.classList.remove('hidden');
            next.classList.add('hidden');
            tabCurrent.className = 'flex-1 py-2 px-3 rounded-full text-[0.6rem] font-black uppercase tracking-widest transition-all bg-slate-100 text-slate-500';
            tabNext.className = 'flex-1 py-2 px-3 rounded-full text-[0.6rem] font-black uppercase tracking-widest transition-all bg-slate-50 text-slate-300';
        } else {
            current.classList.add('hidden');
            next.classList.remove('hidden');
            tabNext.className = 'flex-1 py-2 px-3 rounded-full text-[0.6rem] font-black uppercase tracking-widest transition-all bg-slate-100 text-slate-500';
            tabCurrent.className = 'flex-1 py-2 px-3 rounded-full text-[0.6rem] font-black uppercase tracking-widest transition-all bg-slate-50 text-slate-300';
        }
    }

    // ====== File Upload ======
    let selectedFiles = [];

    function handleFileSelect(input) {
        const files = Array.from(input.files);
        const maxFiles = 5;
        const totalFiles = selectedFiles.length + files.length;

        if (totalFiles > maxFiles) {
            if (typeof Toast !== 'undefined') {
                Toast.show(`Maksimal ${maxFiles} file`, 'error');
            } else {
                alert(`Maksimal ${maxFiles} file`);
            }
            input.value = '';
            return;
        }

        // Process each file
        const processingPromises = files.map(file => {
            if (file.type.match('image.*')) {
                return compressImage(file, 500 * 1024).then(compressedFile => {
                    selectedFiles.push(compressedFile);
                }).catch(() => {
                    selectedFiles.push(file);
                });
            } else {
                // Non-image files (PDF, DOC) - add directly
                selectedFiles.push(file);
                return Promise.resolve();
            }
        });

        Promise.all(processingPromises).then(() => {
            updateFilePreview();
            input.value = '';
        });
    }

    function compressImage(file, targetSize) {
        return new Promise((resolve, reject) => {
            if (file.size <= targetSize) {
                resolve(file);
                return;
            }

            const reader = new FileReader();
            reader.readAsDataURL(file);
            reader.onload = function (event) {
                const img = new Image();
                img.src = event.target.result;
                img.onload = function () {
                    const canvas = document.createElement('canvas');
                    const ctx = canvas.getContext('2d');

                    let width = img.width;
                    let height = img.height;
                    const maxDimension = 2000;

                    if (width > maxDimension || height > maxDimension) {
                        if (width > height) {
                            height = Math.round(height * (maxDimension / width));
                            width = maxDimension;
                        } else {
                            width = Math.round(width * (maxDimension / height));
                            height = maxDimension;
                        }
                    }

                    canvas.width = width;
                    canvas.height = height;
                    ctx.drawImage(img, 0, 0, width, height);

                    let quality = 0.9;

                    function tryCompress() {
                        canvas.toBlob(function (blob) {
                            if (!blob) {
                                reject(new Error("Canvas to Blob failed"));
                                return;
                            }

                            if (blob.size <= targetSize || quality <= 0.1) {
                                const newFile = new File([blob], file.name, {
                                    type: 'image/jpeg',
                                    lastModified: Date.now()
                                });
                                resolve(newFile);
                            } else {
                                quality -= 0.1;
                                tryCompress();
                            }
                        }, 'image/jpeg', quality);
                    }

                    tryCompress();
                };
                img.onerror = error => reject(error);
            };
            reader.onerror = error => reject(error);
        });
    }

    function removeFile(index) {
        selectedFiles.splice(index, 1);
        updateFilePreview();
    }

    function updateFilePreview() {
        const container = document.getElementById('filePreviewContainer');

        container.innerHTML = '';

        if (selectedFiles.length > 0) {
            container.classList.remove('hidden');

            selectedFiles.forEach((file, index) => {
                const div = document.createElement('div');
                div.className = 'relative aspect-square rounded-xl overflow-hidden border border-gray-200';

                if (file.type.match('image.*')) {
                    const reader = new FileReader();
                    reader.onload = function (e) {
                        div.innerHTML = `
                            <img src="${e.target.result}" class="w-full h-full object-cover">
                            <button type="button" onclick="removeFile(${index})" 
                                class="absolute top-1 right-1 w-6 h-6 rounded-full bg-red-500 text-white flex items-center justify-center text-xs shadow-md">
                                <i class="fas fa-times"></i>
                            </button>
                        `;
                    };
                    reader.readAsDataURL(file);
                } else {
                    // Non-image file (PDF, DOC etc)
                    const ext = file.name.split('.').pop().toUpperCase();
                    div.innerHTML = `
                        <div class="w-full h-full bg-slate-100 flex flex-col items-center justify-center gap-1">
                            <i class="fas fa-file-pdf text-red-400 text-lg"></i>
                            <span class="text-[0.5rem] font-bold text-slate-400 uppercase">${ext}</span>
                        </div>
                        <button type="button" onclick="removeFile(${index})" 
                            class="absolute top-1 right-1 w-6 h-6 rounded-full bg-red-500 text-white flex items-center justify-center text-xs shadow-md">
                            <i class="fas fa-times"></i>
                        </button>
                    `;
                }
                container.appendChild(div);
            });
        } else {
            container.classList.add('hidden');
        }
    }

    // Show confirmation modal
    function showConfirmModal() {
        if (selectedDates.size === 0) {
            if (typeof Toast !== 'undefined') Toast.show('Pilih minimal 1 tanggal cuti', 'error');
            else if (typeof Swal !== 'undefined') Swal.fire('Peringatan', 'Pilih minimal 1 tanggal cuti', 'error');
            else alert('Pilih minimal 1 tanggal cuti');
            return;
        }

        // Get form values
        const leaveType = document.querySelector('[name="leave_type"]').value;
        const leaveTypeText = document.querySelector('[name="leave_type"] option:checked').text;

        if (!leaveType) {
            if (typeof Toast !== 'undefined') Toast.show('Pilih jenis cuti terlebih dahulu', 'error');
            else if (typeof Swal !== 'undefined') Swal.fire('Peringatan', 'Pilih jenis cuti terlebih dahulu', 'error');
            else alert('Pilih jenis cuti terlebih dahulu');
            return;
        }

        if (!validateAnnualLimitOrPopup()) {
            return;
        }

        // Update modal content
        document.getElementById('confirmLeaveType').textContent = leaveTypeText;
        document.getElementById('confirmDaysCount').textContent = selectedDates.size + ' hari';

        // Show dates in modal
        const sortedDates = Array.from(selectedDates).sort();
        const datesList = document.getElementById('confirmDatesList');
        datesList.innerHTML = sortedDates.map(d => {
            const parts = d.split('-');
            const label = parseInt(parts[2]) + ' ' + monthsIndo[parseInt(parts[1])];
            return `<span class="text-xs bg-gray-200 text-gray-700 px-2 py-1 rounded-lg font-medium">${label}</span>`;
        }).join('');

        // Show modal
        document.getElementById('confirmModal').classList.remove('hidden');
        setLeaveModalBodyLock(true);
    }

    function closeConfirmModal() {
        document.getElementById('confirmModal').classList.add('hidden');
        setLeaveModalBodyLock(false);
    }

    function submitLeaveForm() {
        // Close confirm modal
        closeConfirmModal();

        // Show loading state on button
        const submitBtn = document.getElementById('submitBtn');
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengirim...';
        submitBtn.disabled = true;

        // Submit form via AJAX
        const formData = new FormData(document.getElementById('leaveForm'));

        // Append selected files
        selectedFiles.forEach(file => {
            formData.append('attachments[]', file);
        });

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Show success modal
                    document.getElementById('successModal').classList.remove('hidden');
                    setLeaveModalBodyLock(true);
                } else {
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;
                    setLeaveModalBodyLock(false);
                    const errorMessage = data.message || 'Terjadi kesalahan';
                    const lowerMsg = errorMessage.toLowerCase();
                    if (lowerMsg.includes('saldo cuti tahunan tidak mencukupi') || lowerMsg.includes('maksimal')) {
                        openLeaveLimitModal(errorMessage, 'Saldo Cuti Tahunan Tidak Cukup');
                        return;
                    }
                    if (typeof Toast !== 'undefined') {
                        Toast.show(errorMessage, 'error');
                    } else {
                        alert(errorMessage);
                    }
                }
            })
            .catch(error => {
                console.error('Error:', error);
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
                setLeaveModalBodyLock(false);
                if (typeof Toast !== 'undefined') {
                    Toast.show('Terjadi kesalahan, silakan coba lagi', 'error');
                } else {
                    alert('Terjadi kesalahan, silakan coba lagi');
                }
            });
    }

    // ====== Leave Type Change Handler ======

    function onLeaveTypeChange(select) {
        const opt = select.options[select.selectedIndex];
        const infoDiv = document.getElementById('leaveTypeInfo');
        const infoBadge = document.getElementById('leaveTypeInfoBadge');
        const idInput = document.getElementById('leaveTypeIdInput');

        if (!opt || !opt.value) {
            infoDiv.classList.add('hidden');
            idInput.value = '';
            currentLeaveTypeBalance = 0;
            currentLeaveTypeName = '';
            isCurrentTypeAnnual = false;
            updateOverflowInfo();
            return;
        }

        const typeId = opt.dataset.id || '';
        const balance = parseInt(opt.dataset.balance) || 0;

        idInput.value = typeId;
        currentLeaveTypeBalance = balance;
        currentLeaveTypeName = opt.value;
        isCurrentTypeAnnual = isTahunanTypeName(currentLeaveTypeName);
        refreshAnnualLeaveBalance();

        // Show balance info
        infoDiv.classList.remove('hidden');
        if (balance > 0) {
            infoBadge.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[0.6rem] font-bold bg-emerald-50 text-emerald-600';
            infoBadge.innerHTML = '<i class="fas fa-check-circle"></i> Saldo tersisa: ' + balance + ' hari';
        } else {
            infoBadge.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[0.6rem] font-bold bg-orange-50 text-orange-600';
            infoBadge.innerHTML = '<i class="fas fa-info-circle"></i> Saldo habis — akan diambil dari Cuti Tahunan';
        }

        updateOverflowInfo();
    }

    function updateOverflowInfo() {
        const count = selectedDates.size;
        const infoDiv = document.getElementById('leaveTypeInfo');
        const infoBadge = document.getElementById('leaveTypeInfoBadge');

        if (!currentLeaveTypeName) return;

        if (count === 0) {
            infoDiv.classList.remove('hidden');
            if (currentLeaveTypeBalance > 0) {
                infoBadge.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[0.6rem] font-bold bg-emerald-50 text-emerald-600';
                infoBadge.innerHTML = '<i class="fas fa-check-circle"></i> Saldo tersisa: ' + currentLeaveTypeBalance + ' hari';
            } else {
                infoBadge.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[0.6rem] font-bold bg-orange-50 text-orange-600';
                infoBadge.innerHTML = '<i class="fas fa-info-circle"></i> Saldo habis - akan diambil dari ' + (annualLeaveTypeName || 'Cuti Tahunan');
            }
            return;
        }

        const validation = getAnnualLimitValidation();
        if (!validation.valid) {
            infoDiv.classList.remove('hidden');
            infoBadge.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[0.6rem] font-bold bg-rose-50 text-rose-600';
            infoBadge.innerHTML = '<i class="fas fa-circle-exclamation"></i> ' + validation.shortMessage;
            return;
        }

        if (count > currentLeaveTypeBalance && currentLeaveTypeBalance >= 0) {
            const overflow = count - Math.max(currentLeaveTypeBalance, 0);
            if (overflow > 0 && !isCurrentTypeAnnual) {
                infoDiv.classList.remove('hidden');
                infoBadge.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[0.6rem] font-bold bg-amber-50 text-amber-600';
                infoBadge.innerHTML = '<i class="fas fa-exclamation-triangle"></i> ' + Math.min(count, currentLeaveTypeBalance) + ' hari dari ' + currentLeaveTypeName + ', ' + overflow + ' hari dari ' + (annualLeaveTypeName || 'Cuti Tahunan');
            }
        }
    }

    // Override updateSelectedDisplay to also check overflow
    const _originalUpdateDisplay = updateSelectedDisplay;
    updateSelectedDisplay = function() {
        _originalUpdateDisplay();
        updateOverflowInfo();
        if (typeof updateDelegationUI === 'function') {
            updateDelegationUI();
        }
    };

    function updateDelegationUI() {
        const delegationSection = document.getElementById('delegationSection');
        const delegationList = document.getElementById('delegationList');
        if (!delegationSection) return;

        if (selectedDates.size === 0) {
            delegationSection.classList.add('hidden');
            document.getElementById('delegationDetailsInput').value = '{}';
            return;
        }

        if (typeof teacherSchedules === 'undefined' || typeof allTeachers === 'undefined') return;

        const daysIndo = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const sortedDates = Array.from(selectedDates).sort();
        
        // Find unique day names present in the selected dates
        const uniqueDays = new Set();
        sortedDates.forEach(dateStr => {
            const d = new Date(dateStr);
            uniqueDays.add(daysIndo[d.getDay()]);
        });

        delegationList.innerHTML = '';
        const currentSelections = JSON.parse(document.getElementById('delegationDetailsInput').value || '{}');
        const newSelections = {};
        let hasSchedules = false;

        // Sort unique days to match standard order
        const sortedDays = Array.from(uniqueDays).sort((a, b) => daysIndo.indexOf(a) - daysIndo.indexOf(b));

        const esc = s => (s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');

        sortedDays.forEach(dayName => {
            const schedulesForDay = teacherSchedules.filter(s => s.day === dayName);
            
            if (schedulesForDay.length > 0) {
                hasSchedules = true;
                
                const groupDiv = document.createElement('div');
                groupDiv.className = 'bg-blue-50/40 border border-blue-100 rounded-xl p-3 mb-2';
                groupDiv.innerHTML = `<h4 class="text-xs font-bold text-blue-700 mb-2">Hari ${dayName}</h4>`;
                
                const groupList = document.createElement('div');
                groupList.className = 'space-y-2';
                groupDiv.appendChild(groupList);

                if (!newSelections[dayName]) newSelections[dayName] = {};

                schedulesForDay.forEach(sched => {
                    const prevSelection = (currentSelections[dayName] && currentSelections[dayName][sched.id]) || '';
                    newSelections[dayName][sched.id] = prevSelection;

                    const roleBadge = sched.duty_role && sched.duty_role !== 'PIC' 
                        ? `<span class="inline-block px-1.5 py-0.5 ml-1 text-[0.55rem] font-black uppercase tracking-wider bg-slate-100 text-slate-500 rounded">${sched.duty_role}</span>` 
                        : '';

                    const card = document.createElement('div');
                    card.className = 'bg-white p-2.5 rounded-lg border border-slate-200';
                    card.innerHTML = `
                        <div class="flex justify-between items-start mb-1.5">
                            <div>
                                <div class="text-[0.65rem] font-bold text-slate-800">${sched.activity || '-'} ${roleBadge}</div>
                                <div class="text-[0.6rem] text-slate-500">${sched.class_name || '-'} • ${sched.start_time.substring(0,5)} - ${sched.end_time.substring(0,5)}</div>
                            </div>
                        </div>
                    `;

                    // Create searchable dropdown
                    const dropdown = createSearchableDropdownForCuti(dayName, sched.id, prevSelection);
                    card.appendChild(dropdown);
                    groupList.appendChild(card);
                });

                delegationList.appendChild(groupDiv);
            }
        });

        if (hasSchedules) {
            delegationSection.classList.remove('hidden');
        } else {
            delegationList.innerHTML = '<div class="text-xs text-slate-400 italic p-2 text-center bg-slate-50 rounded-xl border border-slate-100">Tidak ada jadwal mengajar pada rentang tanggal tersebut.</div>';
            delegationSection.classList.remove('hidden');
        }

        document.getElementById('delegationDetailsInput').value = JSON.stringify(newSelections);
    }

    function createSearchableDropdownForCuti(dayName, schedId, currentVal) {
        const currentTeacher = allTeachers.find(t => t.id == currentVal);
        const wrapper = document.createElement('div');
        wrapper.className = 'search-dropdown';
        wrapper.style.cssText = 'position:relative; width:100%; margin-top: 6px;';

        const btn = document.createElement('div');
        btn.className = 'sd-btn';
        btn.style.cssText = 'width:100%; padding:8px 30px 8px 10px; border-radius:8px; border:1px solid #cbd5e1; background:#f8fafc; font-size:0.72rem; font-weight:700; color:#475569; cursor:pointer; min-height:36px; display:flex; align-items:center; word-break:break-word; line-height:1.4; position:relative;';
        
        const esc = s => (s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        
        btn.innerHTML = currentTeacher
            ? `<span style="flex:1;">${esc(currentTeacher.full_name)}${currentTeacher.employment_unit ? ' <span style="color:#94a3b8;">(' + esc(currentTeacher.employment_unit) + ')</span>' : ''}</span>`
            : '<span style="color:#94a3b8; flex:1;">— Pilih Guru Pengganti —</span>';

        const chevron = document.createElement('i');
        chevron.className = 'fas fa-chevron-down';
        chevron.style.cssText = 'position:absolute; right:10px; top:50%; transform:translateY(-50%); font-size:0.6rem; color:#94a3b8; pointer-events:none;';
        btn.appendChild(chevron);
        wrapper.appendChild(btn);

        const panel = document.createElement('div');
        panel.className = 'sd-panel';
        panel.style.cssText = 'display:none; position:absolute; left:0; right:0; top:calc(100% + 4px); background:#fff; border-radius:8px; border:1px solid #cbd5e1; box-shadow:0 8px 24px rgba(0,0,0,0.12); z-index:100; max-height:180px; overflow:hidden; flex-direction:column;';

        const searchWrap = document.createElement('div');
        searchWrap.style.cssText = 'padding:6px; border-bottom:1px solid #f1f5f9; flex-shrink:0;';
        const searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.placeholder = 'Cari guru...';
        searchInput.style.cssText = 'width:100%; padding:6px 8px; border:1px solid #e2e8f0; border-radius:6px; font-size:0.7rem; font-weight:600; color:#334155; outline:none; font-family:inherit; box-sizing:border-box;';
        searchWrap.appendChild(searchInput);
        panel.appendChild(searchWrap);

        const optList = document.createElement('div');
        optList.style.cssText = 'overflow-y:auto; max-height:130px; padding:3px;';
        panel.appendChild(optList);
        wrapper.appendChild(panel);

        function renderOptions(filter) {
            optList.innerHTML = '';
            const q = (filter || '').toLowerCase();
            let count = 0;

            const clearOpt = document.createElement('div');
            clearOpt.style.cssText = 'padding:6px 8px; font-size:0.7rem; font-weight:600; color:#94a3b8; cursor:pointer; border-radius:6px; word-break:break-word; line-height:1.4;';
            clearOpt.textContent = '— Pilih Guru Pengganti —';
            clearOpt.onmouseenter = () => clearOpt.style.background = '#f1f5f9';
            clearOpt.onmouseleave = () => clearOpt.style.background = '';
            clearOpt.onclick = () => selectTeacher(null);
            if (!q) optList.appendChild(clearOpt);

            allTeachers.forEach(t => {
                const name = t.full_name || '';
                const unit = t.employment_unit || '';
                if (q && !name.toLowerCase().includes(q) && !unit.toLowerCase().includes(q)) return;
                count++;

                const opt = document.createElement('div');
                opt.style.cssText = 'padding:6px 8px; font-size:0.7rem; font-weight:700; color:#334155; cursor:pointer; border-radius:6px; word-break:break-word; line-height:1.4;';
                opt.innerHTML = esc(name) + (unit ? ' <span style="color:#94a3b8; font-weight:600;">(' + esc(unit) + ')</span>' : '');

                if (t.id == currentVal) {
                    opt.style.background = '#eff6ff';
                    opt.style.color = '#2563eb';
                }

                opt.onmouseenter = () => { if (t.id != currentVal) opt.style.background = '#f8fafc'; };
                opt.onmouseleave = () => { if (t.id != currentVal) opt.style.background = ''; };
                opt.onclick = () => selectTeacher(t);
                optList.appendChild(opt);
            });

            if (count === 0 && q) {
                const empty = document.createElement('div');
                empty.style.cssText = 'padding:10px 8px; font-size:0.65rem; font-weight:600; color:#94a3b8; text-align:center;';
                empty.textContent = 'Tidak ditemukan';
                optList.appendChild(empty);
            }
        }

        function selectTeacher(teacher) {
            if (teacher) {
                updateDelegationState(dayName, schedId, teacher.id);
                btn.innerHTML = `<span style="flex:1;">${esc(teacher.full_name)}${teacher.employment_unit ? ' <span style="color:#94a3b8;">(' + esc(teacher.employment_unit) + ')</span>' : ''}</span>`;
            } else {
                updateDelegationState(dayName, schedId, '');
                btn.innerHTML = '<span style="color:#94a3b8; flex:1;">— Pilih Guru Pengganti —</span>';
            }
            btn.appendChild(chevron);
            panel.style.display = 'none';
        }

        btn.onclick = (e) => {
            e.stopPropagation();
            const isOpen = panel.style.display === 'flex';
            document.querySelectorAll('.sd-panel').forEach(p => p.style.display = 'none');
            if (!isOpen) {
                panel.style.display = 'flex';
                renderOptions('');
                searchInput.focus();
            }
        };

        searchInput.addEventListener('input', () => renderOptions(searchInput.value));
        searchInput.onclick = (e) => e.stopPropagation();

        return wrapper;
    }

    window.updateDelegationState = function(dayName, schedId, repId) {
        const input = document.getElementById('delegationDetailsInput');
        const data = JSON.parse(input.value || '{}');
        if (!data[dayName]) data[dayName] = {};
        data[dayName][schedId] = repId;
        input.value = JSON.stringify(data);
    };

    document.addEventListener('click', () => {
        document.querySelectorAll('.sd-panel').forEach(p => p.style.display = 'none');
    });
</script>
