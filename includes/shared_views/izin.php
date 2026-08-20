<?php
/**
 * Izin View - Guru
 * Per-schedule replacement teacher selection via modal.
 * Only shows teachers with duty_role = 'Mendampingi' on the same slot.
 */

ensure_teacher_izin_schema();

$izin_rows = [];
$teacher_schedules = [];
$schedule_companions = []; // schedule_id => [{companion_id, full_name, employment_unit}, ...]
$all_teachers = [];

if ($employee) {
    try {
        // Try full query with approver name
        try {
            $stmt = $pdo->prepare("
                SELECT r.*,
                       e_repl.full_name AS replacement_teacher_name,
                       e_appr.full_name AS approved_by_name
                FROM teacher_izin_requests r
                LEFT JOIN employees e_repl ON e_repl.id = r.replacement_employee_id
                LEFT JOIN users u_appr ON u_appr.id = r.approved_by_user_id
                LEFT JOIN employees e_appr ON e_appr.user_id = u_appr.id
                WHERE r.employee_id = ?
                ORDER BY r.izin_date DESC, r.id DESC
                LIMIT 40
            ");
            $stmt->execute([$employee['id']]);
            $izin_rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e2) {
            // Fallback: simpler query without approver JOIN
            $stmt = $pdo->prepare("
                SELECT r.*, e_repl.full_name AS replacement_teacher_name
                FROM teacher_izin_requests r
                LEFT JOIN employees e_repl ON e_repl.id = r.replacement_employee_id
                WHERE r.employee_id = ?
                ORDER BY r.izin_date DESC, r.id DESC
                LIMIT 40
            ");
            $stmt->execute([$employee['id']]);
            $izin_rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    } catch (Exception $e) {
        $izin_rows = [];
    }

    // Fetch Weekly Schedule — try with duty_role first, fallback without
    try {
        $stmtSched = $pdo->prepare("
            SELECT id, day, start_time, end_time, class_name, activity, duty_role
            FROM {$schedule_table}
            WHERE employee_id = ? {$schedule_status_filter}
            ORDER BY FIELD(day, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'), start_time ASC
        ");
        $stmtSched->execute([$employee['id']]);
        $teacher_schedules = $stmtSched->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        // Fallback: duty_role column might not exist yet
        try {
            $stmtSched = $pdo->prepare("
                SELECT id, day, start_time, end_time, class_name, activity, 'PIC' AS duty_role
                FROM {$schedule_table}
                WHERE employee_id = ? {$schedule_status_filter}
                ORDER BY FIELD(day, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'), start_time ASC
            ");
            $stmtSched->execute([$employee['id']]);
            $teacher_schedules = $stmtSched->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e2) {
            $teacher_schedules = [];
        }
    }

    // Find ALL companion teachers (non-PIC) — show in every schedule dropdown in the same unit
    if (!empty($teacher_schedules)) {
        try {
            $stmtCompanion = $pdo->prepare("
                SELECT DISTINCT e.id AS companion_id, e.full_name, e.employment_unit
                FROM {$schedule_table} ts
                JOIN employees e ON e.id = ts.employee_id AND e.status = 'Aktif'
                WHERE ts.employee_id != ?
                  {$schedule_status_filter}
                  AND (ts.duty_role != 'PIC' OR ts.duty_role IS NULL)
                  AND (e.employment_unit = ? OR ? = '')
                  AND e.full_name IS NOT NULL AND e.full_name != ''
                ORDER BY e.full_name ASC
            ");
            $stmtCompanion->execute([$employee['id'], $employee['employment_unit'] ?: '', $employee['employment_unit'] ?: '']);
            $all_companions = $stmtCompanion->fetchAll(PDO::FETCH_ASSOC) ?: [];

            // Assign same list to every schedule
            foreach ($teacher_schedules as $sched) {
                $schedule_companions[$sched['id']] = $all_companions;
            }
        } catch (Exception $e) {
            $schedule_companions = [];
        }
    }

    // Fallback: all active employees in the same unit for schedules with no companions
    try {
        $stmtAll = $pdo->prepare("
            SELECT e.id, e.full_name, e.employment_unit
            FROM employees e
            WHERE e.id != ? AND e.status = 'Aktif' 
              AND e.full_name IS NOT NULL AND e.full_name != ''
              AND (e.employment_unit = ? OR ? = '')
            ORDER BY e.full_name ASC
        ");
        $stmtAll->execute([$employee['id'], $employee['employment_unit'] ?: '', $employee['employment_unit'] ?: '']);
        $all_teachers = $stmtAll->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        $all_teachers = [];
    }
}

$status_badge = [
    'Pending' => 'bg-amber-50 text-amber-600 border border-amber-100',
    'Approved' => 'bg-emerald-50 text-emerald-600 border border-emerald-100',
    'Rejected' => 'bg-rose-50 text-rose-600 border border-rose-100',
    'Cancelled' => 'bg-slate-100 text-slate-500 border border-slate-200'
];

$type_labels = [
    'tidak_masuk' => 'Izin Tidak Masuk',
    'keluar_kelas' => 'Izin Keluar Kelas',
    'keluar_sekolah' => 'Izin Keluar Sekolah'
];
?>

<div class="mobile-container pt-4 pb-24 space-y-4 animate-fade-in">
    <div class="card-m3 overflow-hidden relative" style="background: linear-gradient(135deg, #0ea5e9, #2563eb); color: white; border: none; box-shadow: 0 16px 30px rgba(37,99,235,0.26);">
        <div class="absolute -right-10 -top-10 w-32 h-32 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute -left-10 -bottom-10 w-28 h-28 rounded-full bg-white/10 blur-2xl"></div>
        <div class="relative z-10 flex items-start justify-between gap-3">
            <div>
                <p class="text-[0.58rem] font-black text-white/65 uppercase tracking-[0.16em] mb-1.5">Izin Guru</p>
                <h2 class="text-lg font-black leading-tight">Pengajuan Izin Mengajar</h2>
                <p class="text-[0.62rem] font-bold text-white/75 mt-1">Approval oleh Kepala Sekolah</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-white/15 border border-white/20 flex items-center justify-center shrink-0">
                <i class="fas fa-file-circle-check text-white/90 text-sm"></i>
            </div>
        </div>
    </div>

    <div class="card-m3 !p-4">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                <i class="fas fa-pen-to-square"></i>
            </div>
            <div>
                <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest leading-none">Form Izin</h3>
                <p class="text-[0.6rem] font-bold text-slate-400 uppercase mt-1">Isi sesuai kebutuhan</p>
            </div>
        </div>

        <form method="POST" action="?page=izin" id="formIzin" class="space-y-3" enctype="multipart/form-data">
            <?= csrf_field() ?>

            <div>
                <label class="block text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-1">Jenis Izin</label>
                <select name="izin_type" id="izinType" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-[0.72rem] font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="tidak_masuk">Izin Tidak Masuk</option>
                    <option value="keluar_kelas">Izin Keluar Kelas / Tidak Mengajar</option>
                    <option value="keluar_sekolah">Izin Keluar Sekolah</option>
                </select>
            </div>

            <div>
                <label class="block text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-1">Tanggal</label>
                <input type="date"
                       name="izin_date"
                       id="izinDate"
                       value="<?= date('Y-m-d') ?>"
                       required
                       class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-[0.72rem] font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-200">
            </div>

            <!-- Guru Pengganti: button opens modal -->
            <div>
                <label class="block text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-1">Guru Pengganti <span class="text-slate-300">(opsional)</span></label>
                <button type="button" id="btnOpenModal"
                        class="w-full px-3 py-2.5 rounded-xl border border-dashed border-blue-300 bg-blue-50/40 text-[0.72rem] font-bold text-blue-600 hover:bg-blue-50 transition-all flex items-center justify-center gap-2">
                    <i class="fas fa-user-plus text-[0.65rem]"></i>
                    <span id="btnModalLabel">Pilih Guru Pengganti</span>
                </button>
                <!-- Summary of selected replacements -->
                <div id="replacementSummary" class="mt-2 space-y-1 hidden"></div>
            </div>

            <!-- Hidden fields for backend -->
            <input type="hidden" name="time_start" id="timeStart">
            <input type="hidden" name="time_end" id="timeEnd">
            <input type="hidden" name="schedule_replacements" id="scheduleReplacements">
            <input type="hidden" name="replacement_employee_id" id="replacementEmployeeId">

            <div>
                <label class="block text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-1">Alasan</label>
                <textarea name="reason"
                          rows="3"
                          required
                          placeholder="Contoh: ada kegiatan dinas luar / urusan keluarga"
                          class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-[0.72rem] font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-200"></textarea>
            </div>

            <!-- Lampiran Bukti -->
            <div>
                <label class="block text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-1">Lampiran <span class="text-red-400">*</span></label>
                <p style="font-size:0.62rem; font-weight:600; color:#94a3b8; margin:0 0 8px; line-height:1.5;">Silahkan tambahkan screenshot bukti izin atau bukti mengganti</p>
                <div id="attachmentArea" style="border:1.5px dashed #cbd5e1; border-radius:12px; padding:16px; background:#f8fafc; text-align:center; cursor:pointer; transition:all 0.2s;" onclick="document.getElementById('izinFiles').click()">
                    <i class="fas fa-cloud-arrow-up" style="font-size:1.5rem; color:#94a3b8; margin-bottom:6px; display:block;"></i>
                    <p style="font-size:0.68rem; font-weight:700; color:#64748b; margin:0;">Tap untuk upload gambar</p>
                    <p style="font-size:0.58rem; font-weight:600; color:#94a3b8; margin:4px 0 0;">JPG, PNG, JPEG • Maks 5 file • Maks 2MB/file</p>
                </div>
                <input type="file" id="izinFiles" name="izin_attachments[]" multiple accept="image/jpeg,image/png,image/jpg" style="display:none;">
                <div id="previewGrid" style="display:none; margin-top:10px; display:grid; grid-template-columns:repeat(3,1fr); gap:8px;"></div>
            </div>

            <button type="submit"
                    name="submit_izin"
                    value="1"
                    class="w-full py-3 rounded-xl bg-blue-600 text-white text-[0.7rem] font-black uppercase tracking-wider shadow-md">
                Kirim Pengajuan Izin
            </button>
        </form>
    </div>

    <!-- RIWAYAT IZIN -->
    <div class="card-m3 !p-4">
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
            <div class="space-y-2">
                <?php foreach ($izin_rows as $ri => $row): ?>
                    <?php
                    $status = (string) ($row['status'] ?? 'Pending');
                    $badge_class = $status_badge[$status] ?? 'bg-slate-100 text-slate-500 border border-slate-200';
                    $izin_type_val = (string) ($row['izin_type'] ?? '');
                    $type_label = $type_labels[$izin_type_val] ?? strtoupper(str_replace('_', ' ', $izin_type_val));

                    // Prepare detail data for JS modal
                    $detail_data = [
                        'id' => (int) $row['id'],
                        'date' => date('d M Y', strtotime((string) $row['izin_date'])),
                        'type' => $type_label,
                        'status' => $status,
                        'time_start' => !empty($row['time_start']) ? date('H:i', strtotime((string) $row['time_start'])) : '',
                        'time_end' => !empty($row['time_end']) ? date('H:i', strtotime((string) $row['time_end'])) : '',
                        'reason' => (string) ($row['reason'] ?? '-'),
                        'approval_note' => (string) ($row['approval_note'] ?? ''),
                        'rejection_note' => (string) ($row['rejection_note'] ?? ''),
                        'approved_by' => (string) ($row['approved_by_name'] ?? $row['approval_role'] ?? ''),
                        'approved_at' => !empty($row['approved_at']) ? date('d M Y H:i', strtotime((string) $row['approved_at'])) : '',
                        'rejected_at' => !empty($row['rejected_at']) ? date('d M Y H:i', strtotime((string) $row['rejected_at'])) : '',
                        'replacement' => (string) ($row['replacement_teacher_name'] ?? ''),
                        'attachments' => [],
                    ];
                    $att_raw = json_decode($row['attachments'] ?? '', true);
                    if (is_array($att_raw)) {
                        $detail_data['attachments'] = array_map(function($f) { return APP_URL . '/uploads/izin_attachments/' . $f; }, $att_raw);
                    }
                    ?>
                    <div onclick='openIzinDetail(<?= htmlspecialchars(@json_encode($detail_data, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)), ENT_QUOTES, "UTF-8") ?>)'
                         style="border-radius:14px; border:1.5px solid #f1f5f9; padding:12px 14px; background:#fff; display:flex; align-items:center; justify-content:space-between; gap:8px; cursor:pointer; transition:all 0.15s;"
                         ontouchstart="this.style.background='#f8fafc'" ontouchend="this.style.background='#fff'">
                        <div style="min-width:0; flex:1;">
                            <p style="font-size:0.58rem; font-weight:900; color:#94a3b8; text-transform:uppercase; letter-spacing:0.06em; margin:0 0 2px;"><?= date('d M Y', strtotime((string) $row['izin_date'])) ?></p>
                            <p style="font-size:0.72rem; font-weight:900; color:#1e293b; margin:0; line-height:1.3;"><?= htmlspecialchars($type_label) ?></p>
                            <?php if (!empty($row['time_start']) && !empty($row['time_end'])): ?>
                                <p style="font-size:0.58rem; font-weight:700; color:#64748b; margin:2px 0 0;">
                                    <i class="fas fa-clock" style="font-size:0.48rem; margin-right:2px;"></i><?= date('H:i', strtotime((string) $row['time_start'])) ?> - <?= date('H:i', strtotime((string) $row['time_end'])) ?>
                                </p>
                            <?php endif; ?>
                        </div>
                        <div style="display:flex; align-items:center; gap:6px; flex-shrink:0;">
                            <span class="<?= $badge_class ?>" style="padding:3px 8px; border-radius:8px; font-size:0.5rem; font-weight:900; text-transform:uppercase; letter-spacing:0.06em;"><?= htmlspecialchars($status) ?></span>
                            <i class="fas fa-chevron-right" style="font-size:0.55rem; color:#cbd5e1;"></i>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Detail Izin Bottom Sheet Modal -->
<div id="izinDetailModal" style="display:none; position:fixed; inset:0; z-index:99990;">
    <div id="izinDetailBackdrop" style="position:absolute; inset:0; background:rgba(15,23,42,0.5); backdrop-filter:blur(4px);" onclick="closeIzinDetail()"></div>
    <div id="izinDetailSheet" style="position:absolute; bottom:0; left:0; right:0; background:#fff; border-radius:24px 24px 0 0; max-height:85vh; display:flex; flex-direction:column; animation:slideUp 0.3s ease-out forwards; box-shadow:0 -10px 40px rgba(0,0,0,0.15);">
        <!-- Handle -->
        <div style="padding:10px 0 4px; text-align:center; flex-shrink:0;">
            <div style="width:36px; height:4px; border-radius:4px; background:#e2e8f0; margin:0 auto;"></div>
        </div>
        <!-- Header -->
        <div style="padding:4px 20px 12px; border-bottom:1px solid #f1f5f9; display:flex; align-items:center; justify-content:space-between; flex-shrink:0;">
            <div>
                <h3 style="font-size:0.85rem; font-weight:900; color:#1e293b; margin:0; text-transform:uppercase; letter-spacing:0.04em;">Detail Izin</h3>
                <p id="detailDate" style="font-size:0.62rem; font-weight:700; color:#94a3b8; margin:2px 0 0;"></p>
            </div>
            <button onclick="closeIzinDetail()" style="width:32px; height:32px; border-radius:50%; background:#f1f5f9; border:none; color:#94a3b8; cursor:pointer; display:flex; align-items:center; justify-content:center;">
                <i class="fas fa-times" style="font-size:0.75rem;"></i>
            </button>
        </div>
        <!-- Body -->
        <div id="detailBody" style="padding:16px 20px 24px; overflow-y:auto; flex:1;"></div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════ -->
<!-- MODAL: Pilih Guru Pengganti per Jadwal         -->
<!-- ═══════════════════════════════════════════════ -->
<div id="modalReplacement" style="display:none; position:fixed; inset:0; z-index:99990;">
    <!-- Backdrop -->
    <div id="modalBackdrop" style="position:absolute; inset:0; background:rgba(0,0,0,0.5); backdrop-filter:blur(4px);"></div>
    <!-- Panel -->
    <div style="position:absolute; bottom:0; left:0; right:0; max-height:85vh; background:#fff; border-radius:1.5rem 1.5rem 0 0; box-shadow:0 -8px 40px rgba(0,0,0,0.18); display:flex; flex-direction:column; animation:slideUp 0.3s ease-out forwards;">
        <!-- Drag Handle -->
        <div style="width:40px;height:4px;background:#e2e8f0;border-radius:2px;margin:12px auto 0;"></div>
        <!-- Header -->
        <div style="display:flex; align-items:center; justify-content:space-between; padding:16px 20px 12px; border-bottom:1px solid #f1f5f9; flex-shrink:0;">
            <div>
                <h3 style="font-size:0.85rem; font-weight:900; color:#1e293b; text-transform:uppercase; letter-spacing:0.08em; margin:0;">Pilih Guru Pengganti</h3>
                <p style="font-size:0.65rem; font-weight:700; color:#94a3b8; margin:4px 0 0;">Jadwal hari <span id="modalDayLabel" style="color:#3b82f6;"></span></p>
            </div>
            <button type="button" id="btnCloseModal" style="width:32px;height:32px;border-radius:50%;background:#f1f5f9;border:none;color:#94a3b8;font-size:14px;cursor:pointer;display:flex;align-items:center;justify-content:center;">
                <i class="fas fa-xmark"></i>
            </button>
        </div>
        <!-- Body -->
        <div id="modalBody" style="flex:1; overflow-y:auto; padding:16px 20px; display:flex; flex-direction:column; gap:12px;">
            <p style="text-align:center; font-size:0.65rem; font-weight:700; color:#94a3b8; padding:32px 0;">Tidak ada jadwal pada hari ini.</p>
        </div>
        <!-- Footer -->
        <div style="padding:12px 20px 20px; border-top:1px solid #f1f5f9; flex-shrink:0;">
            <button type="button" id="btnConfirmModal"
                    style="width:100%; padding:14px; border-radius:12px; background:linear-gradient(135deg,#3b82f6,#2563eb); color:#fff; font-size:0.75rem; font-weight:900; text-transform:uppercase; letter-spacing:0.06em; border:none; cursor:pointer; box-shadow:0 4px 15px rgba(37,99,235,0.35);">
                <i class="fas fa-check" style="margin-right:4px;"></i> Simpan Pilihan
            </button>
        </div>
    </div>
</div>

<style>
@keyframes slideUp { from { transform: translateY(100%); } to { transform: translateY(0); } }
.animate-slide-up { animation: slideUp 0.3s ease-out forwards; }
</style>

<script>
// ─── Izin Detail Modal ────────────────────────────
function openIzinDetail(d) {
    const modal = document.getElementById('izinDetailModal');
    if(modal.parentNode !== document.body) {
        document.body.appendChild(modal);
    }
    document.getElementById('detailDate').textContent = d.date;
    const body = document.getElementById('detailBody');

    // Status colors
    const statusColors = {
        'Pending': { bg: '#fffbeb', color: '#d97706', icon: 'fas fa-clock' },
        'Approved': { bg: '#ecfdf5', color: '#059669', icon: 'fas fa-check-circle' },
        'Rejected': { bg: '#fef2f2', color: '#dc2626', icon: 'fas fa-times-circle' },
        'Cancelled': { bg: '#f8fafc', color: '#64748b', icon: 'fas fa-ban' }
    };
    const sc = statusColors[d.status] || statusColors['Pending'];

    let html = '';

    // Status banner
    html += `<div style="padding:12px 14px; border-radius:12px; background:${sc.bg}; display:flex; align-items:center; gap:10px; margin-bottom:16px;">
        <i class="${sc.icon}" style="font-size:1.1rem; color:${sc.color};"></i>
        <div>
            <p style="font-size:0.72rem; font-weight:900; color:${sc.color}; margin:0; text-transform:uppercase; letter-spacing:0.04em;">${d.status}</p>
            <p style="font-size:0.58rem; font-weight:700; color:${sc.color}; opacity:0.7; margin:2px 0 0;">${d.type}</p>
        </div>
    </div>`;

    // Info rows
    const rows = [];
    if (d.time_start && d.time_end) {
        rows.push({ icon: 'fas fa-clock', label: 'Jam', value: d.time_start + ' - ' + d.time_end });
    }
    rows.push({ icon: 'fas fa-align-left', label: 'Alasan', value: d.reason });

    if (d.replacement) {
        rows.push({ icon: 'fas fa-user-check', label: 'Guru Pengganti', value: d.replacement });
    }

    // Approval info
    if (d.status === 'Approved' && d.approved_by) {
        rows.push({ icon: 'fas fa-user-shield', label: 'Disetujui oleh', value: d.approved_by });
        if (d.approved_at) {
            rows.push({ icon: 'fas fa-calendar-check', label: 'Tanggal Approve', value: d.approved_at });
        }
        if (d.approval_note) {
            rows.push({ icon: 'fas fa-comment', label: 'Catatan', value: d.approval_note });
        }
    }

    // Rejection info
    if (d.status === 'Rejected') {
        if (d.rejected_at) {
            rows.push({ icon: 'fas fa-calendar-times', label: 'Tanggal Ditolak', value: d.rejected_at });
        }
        if (d.rejection_note) {
            rows.push({ icon: 'fas fa-comment-slash', label: 'Alasan Penolakan', value: d.rejection_note });
        }
    }

    rows.forEach(r => {
        html += `<div style="display:flex; align-items:flex-start; gap:10px; padding:10px 0; border-bottom:1px solid #f8fafc;">
            <div style="width:28px; height:28px; border-radius:8px; background:#f1f5f9; color:#94a3b8; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                <i class="${r.icon}" style="font-size:0.55rem;"></i>
            </div>
            <div style="min-width:0; flex:1;">
                <p style="font-size:0.55rem; font-weight:800; color:#94a3b8; text-transform:uppercase; letter-spacing:0.06em; margin:0;">${r.label}</p>
                <p style="font-size:0.68rem; font-weight:700; color:#334155; margin:3px 0 0; line-height:1.5; word-break:break-word;">${r.value.replace(/\n/g, '<br>')}</p>
            </div>
        </div>`;
    });

    // Attachments
    if (d.attachments && d.attachments.length > 0) {
        // Register gallery for lightbox
        if (!window._mGalleries) window._mGalleries = {};
        window._mGalleries['detail_' + d.id] = d.attachments;

        html += `<div style="padding:12px 0 0;">
            <p style="font-size:0.55rem; font-weight:800; color:#94a3b8; text-transform:uppercase; letter-spacing:0.06em; margin:0 0 8px;">Lampiran (${d.attachments.length})</p>
            <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:6px;">`;
        d.attachments.forEach((url, idx) => {
            html += `<a href="javascript:void(0)" onclick="event.stopPropagation(); openMobileLightbox('detail_${d.id}', ${idx})" style="display:block; border-radius:10px; overflow:hidden; aspect-ratio:1; border:1.5px solid #e2e8f0;">
                <img src="${url}" alt="Lampiran" style="width:100%; height:100%; object-fit:cover;" loading="lazy">
            </a>`;
        });
        html += `</div></div>`;
    }

    // Cancel button (only for Pending)
    if (d.status === 'Pending') {
        const csrfVal = document.querySelector('#formIzin input[name="csrf_token"]')?.value || '';
        html += `<div style="padding-top:16px; margin-top:8px; border-top:1px solid #f1f5f9;">
            <form method="POST" action="?page=izin">
                <input type="hidden" name="csrf_token" value="${csrfVal}">
                <input type="hidden" name="request_id" value="${d.id}">
                <button type="submit" name="cancel_izin" value="1"
                        style="width:100%; padding:12px; border-radius:12px; background:#fef2f2; color:#ef4444; border:1.5px solid #fecaca; font-size:0.68rem; font-weight:900; text-transform:uppercase; letter-spacing:0.06em; cursor:pointer;">
                    <i class="fas fa-times-circle" style="margin-right:4px;"></i> Batalkan Pengajuan
                </button>
            </form>
        </div>`;
    }

    body.innerHTML = html;
    modal.style.display = 'block';
    document.body.style.overflow = 'hidden';
}

function closeIzinDetail() {
    document.getElementById('izinDetailModal').style.display = 'none';
    document.body.style.overflow = '';
}
</script>

<script>
(function () {
    // ─── Elements ──────────────────────────────────────
    const typeEl = document.getElementById('izinType');
    const dateEl = document.getElementById('izinDate');
    const btnOpen = document.getElementById('btnOpenModal');
    const btnLabel = document.getElementById('btnModalLabel');
    const summaryWrap = document.getElementById('replacementSummary');
    const timeStartInput = document.getElementById('timeStart');
    const timeEndInput = document.getElementById('timeEnd');
    const schedReplInput = document.getElementById('scheduleReplacements');
    const replIdInput = document.getElementById('replacementEmployeeId');

    // Modal elements
    const modal = document.getElementById('modalReplacement');
    const modalBackdrop = document.getElementById('modalBackdrop');
    const modalBody = document.getElementById('modalBody');
    const modalDayLabel = document.getElementById('modalDayLabel');
    const btnClose = document.getElementById('btnCloseModal');
    const btnConfirm = document.getElementById('btnConfirmModal');

    // ─── Data from PHP ─────────────────────────────────
    const teacherSchedules = <?= @json_encode($teacher_schedules, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)) ?: '[]' ?>;
    const scheduleCompanions = <?= @json_encode($schedule_companions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)) ?: '{}' ?>;
    const allTeachers = <?= @json_encode($all_teachers ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)) ?: '[]' ?>;
    const daysIndo = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    // ─── State ─────────────────────────────────────────
    let modalSelections = {}; // {schedule_id: replacement_employee_id}

    const esc = s => (s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    // ─── Build custom searchable dropdown per schedule ──
    function createSearchDropdown(schedId, companions) {
        const uid = 'sdrop_' + schedId;
        const currentVal = modalSelections[schedId] || '';
        const currentTeacher = companions.find(c => c.companion_id == currentVal);

        const wrapper = document.createElement('div');
        wrapper.className = 'search-dropdown';
        wrapper.id = uid;
        wrapper.style.cssText = 'position:relative; width:100%;';

        // Display button
        const btn = document.createElement('div');
        btn.className = 'sd-btn';
        btn.dataset.schedId = schedId;
        btn.style.cssText = 'width:100%; padding:10px 36px 10px 12px; border-radius:12px; border:1.5px solid #e2e8f0; background:#fff; font-size:0.72rem; font-weight:700; color:#475569; cursor:pointer; min-height:42px; display:flex; align-items:center; word-break:break-word; line-height:1.4; position:relative;';
        btn.innerHTML = currentTeacher
            ? `<span style="flex:1;">${esc(currentTeacher.full_name)}${currentTeacher.employment_unit ? ' <span style="color:#94a3b8;">(' + esc(currentTeacher.employment_unit) + ')</span>' : ''}</span>`
            : '<span style="color:#94a3b8; flex:1;">— Pilih Guru Pengganti —</span>';
        // Chevron
        const chevron = document.createElement('i');
        chevron.className = 'fas fa-chevron-down';
        chevron.style.cssText = 'position:absolute; right:12px; top:50%; transform:translateY(-50%); font-size:0.6rem; color:#94a3b8; pointer-events:none;';
        btn.appendChild(chevron);
        wrapper.appendChild(btn);

        // Dropdown panel
        const panel = document.createElement('div');
        panel.className = 'sd-panel';
        panel.style.cssText = 'display:none; position:absolute; left:0; right:0; top:calc(100% + 4px); background:#fff; border-radius:12px; border:1.5px solid #e2e8f0; box-shadow:0 8px 24px rgba(0,0,0,0.12); z-index:100; max-height:200px; overflow:hidden; flex-direction:column;';

        // Search input
        const searchWrap = document.createElement('div');
        searchWrap.style.cssText = 'padding:8px; border-bottom:1px solid #f1f5f9; flex-shrink:0;';
        const searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.placeholder = 'Cari guru...';
        searchInput.style.cssText = 'width:100%; padding:8px 10px; border:1.5px solid #e2e8f0; border-radius:8px; font-size:0.72rem; font-weight:600; color:#334155; outline:none; font-family:inherit; box-sizing:border-box;';
        searchWrap.appendChild(searchInput);
        panel.appendChild(searchWrap);

        // Options list
        const optList = document.createElement('div');
        optList.style.cssText = 'overflow-y:auto; max-height:150px; padding:4px;';
        panel.appendChild(optList);

        wrapper.appendChild(panel);

        // Render options
        function renderOptions(filter) {
            optList.innerHTML = '';
            const q = (filter || '').toLowerCase();
            let count = 0;

            // "Clear" option
            const clearOpt = document.createElement('div');
            clearOpt.style.cssText = 'padding:8px 10px; font-size:0.72rem; font-weight:600; color:#94a3b8; cursor:pointer; border-radius:8px; word-break:break-word; line-height:1.4;';
            clearOpt.textContent = '— Pilih Guru Pengganti —';
            clearOpt.onmouseenter = () => clearOpt.style.background = '#f1f5f9';
            clearOpt.onmouseleave = () => clearOpt.style.background = '';
            clearOpt.onclick = () => selectTeacher(schedId, null, wrapper);
            if (!q) optList.appendChild(clearOpt);

            companions.forEach(c => {
                const name = c.full_name || '';
                const unit = c.employment_unit || '';
                if (q && !name.toLowerCase().includes(q) && !unit.toLowerCase().includes(q)) return;
                count++;

                const opt = document.createElement('div');
                opt.style.cssText = 'padding:8px 10px; font-size:0.72rem; font-weight:700; color:#334155; cursor:pointer; border-radius:8px; word-break:break-word; line-height:1.4;';
                opt.innerHTML = esc(name) + (unit ? ' <span style="color:#94a3b8; font-weight:600;">(' + esc(unit) + ')</span>' : '');

                if (c.companion_id == currentVal) {
                    opt.style.background = '#eff6ff';
                    opt.style.color = '#2563eb';
                }

                opt.onmouseenter = () => { if (c.companion_id != currentVal) opt.style.background = '#f8fafc'; };
                opt.onmouseleave = () => { if (c.companion_id != currentVal) opt.style.background = ''; };
                opt.onclick = () => selectTeacher(schedId, c, wrapper);
                optList.appendChild(opt);
            });

            if (count === 0 && q) {
                const empty = document.createElement('div');
                empty.style.cssText = 'padding:12px 10px; font-size:0.68rem; font-weight:600; color:#94a3b8; text-align:center;';
                empty.textContent = 'Tidak ditemukan';
                optList.appendChild(empty);
            }
        }

        // Select handler
        function selectTeacher(sid, teacher, wrap) {
            const b = wrap.querySelector('.sd-btn');
            if (teacher) {
                modalSelections[sid] = teacher.companion_id;
                b.innerHTML = `<span style="flex:1;">${esc(teacher.full_name)}${teacher.employment_unit ? ' <span style="color:#94a3b8;">(' + esc(teacher.employment_unit) + ')</span>' : ''}</span>`;
            } else {
                delete modalSelections[sid];
                b.innerHTML = '<span style="color:#94a3b8; flex:1;">— Pilih Guru Pengganti —</span>';
            }
            // Re-add chevron
            const ch = document.createElement('i');
            ch.className = 'fas fa-chevron-down';
            ch.style.cssText = 'position:absolute; right:12px; top:50%; transform:translateY(-50%); font-size:0.6rem; color:#94a3b8; pointer-events:none;';
            b.appendChild(ch);
            closeDropdown(wrap);
        }

        function closeDropdown(wrap) {
            const p = wrap.querySelector('.sd-panel');
            p.style.display = 'none';
            const inp = p.querySelector('input');
            if (inp) inp.value = '';
        }

        // Toggle dropdown
        btn.onclick = (e) => {
            e.stopPropagation();
            const isOpen = panel.style.display === 'flex';
            // Close all other dropdowns first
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

    // Close dropdowns on outside click
    document.addEventListener('click', () => {
        document.querySelectorAll('.sd-panel').forEach(p => p.style.display = 'none');
    });

    // ─── Get day schedules ─────────────────────────────
    function getDaySchedules() {
        if (!dateEl.value) return [];
        const dateObj = new Date(dateEl.value + 'T00:00:00');
        const dayName = daysIndo[dateObj.getDay()];
        return { dayName, schedules: teacherSchedules.filter(s => s.day === dayName) };
    }

    // ─── Open Modal ────────────────────────────────────
    function openModal() {
        if(modal.parentNode !== document.body) {
            document.body.appendChild(modal);
        }
        const { dayName, schedules } = getDaySchedules();
        modalDayLabel.textContent = dayName || '-';

        if (!schedules || schedules.length === 0) {
            modalBody.innerHTML = `
                <div style="text-align:center; padding:40px 0;">
                    <i class="fas fa-calendar-xmark" style="font-size:2rem; color:#e2e8f0; margin-bottom:12px; display:block;"></i>
                    <p style="font-size:0.65rem; font-weight:900; color:#94a3b8; text-transform:uppercase; letter-spacing:0.08em;">Tidak ada jadwal pada hari ${esc(dayName)}</p>
                </div>`;
        } else {
            modalBody.innerHTML = '';

            // Summary header: total JP
            const totalJP = schedules.length;
            const summaryHeader = document.createElement('div');
            summaryHeader.style.cssText = 'padding:8px 12px; border-radius:10px; background:linear-gradient(135deg,#eff6ff,#e0f2fe); display:flex; align-items:center; justify-content:space-between;';
            summaryHeader.innerHTML = `
                <span style="font-size:0.65rem; font-weight:800; color:#3b82f6; text-transform:uppercase; letter-spacing:0.06em;">Total Jadwal</span>
                <span style="font-size:0.75rem; font-weight:900; color:#1d4ed8;">${totalJP} JP</span>
            `;
            modalBody.appendChild(summaryHeader);

            schedules.forEach((s, idx) => {
                const time = (s.start_time || '').substring(0, 5) + ' – ' + (s.end_time || '').substring(0, 5);
                const cls = s.class_name || '-';
                const activity = s.activity || '-';
                const role = s.duty_role || 'PIC';

                const raw = scheduleCompanions[s.id];
                const companions = Array.isArray(raw) ? raw : (raw ? Object.values(raw) : []);

                const card = document.createElement('div');
                card.style.cssText = 'border-radius:16px; border:1.5px solid #f1f5f9; background:#fafbfc; padding:14px; display:flex; flex-direction:column; gap:10px;';

                // Header row
                const headerRow = document.createElement('div');
                headerRow.style.cssText = 'display:flex; align-items:center; gap:10px;';
                headerRow.innerHTML = `
                    <div style="width:36px; height:36px; border-radius:10px; background:#eff6ff; color:#3b82f6; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                        <span style="font-size:0.7rem; font-weight:900;">${idx + 1}</span>
                    </div>
                    <div style="min-width:0; flex:1;">
                        <p style="font-size:0.75rem; font-weight:900; color:#1e293b; line-height:1.3; margin:0;">
                            ${time}
                            <span style="font-size:0.58rem; font-weight:800; color:#3b82f6; background:#eff6ff; padding:1px 6px; border-radius:4px; margin-left:4px;">1 JP</span>
                        </p>
                        <p style="font-size:0.62rem; font-weight:700; color:#64748b; margin:2px 0 0; line-height:1.4;">
                            <i class="fas fa-chalkboard" style="font-size:0.5rem; color:#94a3b8; margin-right:3px;"></i>${esc(cls)}
                            <span style="color:#cbd5e1; margin:0 4px;">|</span>
                            <i class="fas fa-book-open" style="font-size:0.5rem; color:#94a3b8; margin-right:3px;"></i>${esc(activity)}
                            <span style="color:#cbd5e1; margin:0 4px;">|</span>
                            <span style="color:#8b5cf6; font-weight:800;">${esc(role)}</span>
                        </p>
                    </div>
                `;
                card.appendChild(headerRow);

                // Searchable dropdown
                const dropdown = createSearchDropdown(s.id, companions);
                card.appendChild(dropdown);

                modalBody.appendChild(card);
            });
        }

        modal.style.display = 'block';
        document.body.style.overflow = 'hidden';
    }

    // ─── Close Modal ───────────────────────────────────
    function closeModal() {
        modal.style.display = 'none';
        document.body.style.overflow = '';
    }

    // ─── Confirm Modal ─────────────────────────────────
    function confirmModal() {
        // modalSelections is already updated by searchable dropdown clicks

        // Compute time range from selected schedules
        const { schedules } = getDaySchedules();
        const selectedSchedules = (schedules || []).filter(s => modalSelections[s.id]);

        if (selectedSchedules.length > 0) {
            const sorted = [...selectedSchedules].sort((a, b) => a.start_time.localeCompare(b.start_time));
            timeStartInput.value = sorted[0].start_time.substring(0, 5);
            timeEndInput.value = sorted[sorted.length - 1].end_time.substring(0, 5);
        }

        // Set hidden inputs
        schedReplInput.value = JSON.stringify(modalSelections);
        const firstVal = Object.values(modalSelections)[0];
        replIdInput.value = firstVal || '';

        // Update button & summary
        const count = Object.keys(modalSelections).length;
        if (count > 0) {
            btnLabel.innerHTML = '<i class="fas fa-check-circle" style="margin-right:4px;"></i> ' + count + ' Jam Terpilih';
            btnOpen.style.borderColor = '#6ee7b7';
            btnOpen.style.background = '#ecfdf5';
            btnOpen.style.color = '#047857';

            // Show summary
            let sumHtml = '';
            (schedules || []).forEach(s => {
                if (!modalSelections[s.id]) return;
                const time = (s.start_time || '').substring(0, 5) + '–' + (s.end_time || '').substring(0, 5);
                // Find teacher name
                let teacherName = '-';
                const raw = scheduleCompanions[s.id];
                const comps = Array.isArray(raw) ? raw : (raw ? Object.values(raw) : []);
                const found = comps.find(c => c.companion_id == modalSelections[s.id]);
                if (found) teacherName = found.full_name;

                sumHtml += `
                    <div style="display:flex; align-items:center; gap:6px; font-size:0.62rem;">
                        <span style="padding:2px 8px; border-radius:6px; background:#eff6ff; color:#2563eb; font-weight:900;">${time}</span>
                        <i class="fas fa-arrow-right" style="font-size:0.5rem; color:#cbd5e1;"></i>
                        <span style="font-weight:700; color:#475569; word-break:break-word;">${esc(teacherName)}</span>
                    </div>`;
            });
            summaryWrap.innerHTML = sumHtml;
            summaryWrap.style.display = 'block';
        } else {
            btnLabel.textContent = 'Pilih Guru Pengganti';
            btnOpen.style.borderColor = '';
            btnOpen.style.background = '';
            btnOpen.style.color = '';
            summaryWrap.style.display = 'none';
            timeStartInput.value = '';
            timeEndInput.value = '';
            schedReplInput.value = '';
            replIdInput.value = '';
        }

        closeModal();
    }

    // ─── Reset state on date/type change ───────────────
    function resetReplacements() {
        modalSelections = {};
        timeStartInput.value = '';
        timeEndInput.value = '';
        schedReplInput.value = '';
        replIdInput.value = '';
        btnLabel.textContent = 'Pilih Guru Pengganti';
        btnOpen.style.borderColor = '';
        btnOpen.style.background = '';
        btnOpen.style.color = '';
        summaryWrap.innerHTML = '';
        summaryWrap.style.display = 'none';
    }

    // ─── Event Listeners ───────────────────────────────
    btnOpen.addEventListener('click', openModal);
    btnClose.addEventListener('click', closeModal);
    modalBackdrop.addEventListener('click', closeModal);
    btnConfirm.addEventListener('click', confirmModal);
    dateEl.addEventListener('change', resetReplacements);
    typeEl.addEventListener('change', resetReplacements);

    // ─── File Upload Preview ───────────────────────────
    const fileInput = document.getElementById('izinFiles');
    const previewGrid = document.getElementById('previewGrid');
    const attachArea = document.getElementById('attachmentArea');
    let selectedFiles = [];

    if (fileInput && previewGrid) {
        // Image Compression Helper
        const compressImage = (file, maxSizeKB) => {
            return new Promise((resolve, reject) => {
                const maxSize = maxSizeKB * 1024;
                if (file.size <= maxSize) return resolve(file);

                const reader = new FileReader();
                reader.onload = (e) => {
                    const img = new Image();
                    img.onload = () => {
                        const canvas = document.createElement('canvas');
                        let { width, height } = img;
                        const maxDim = 1200;

                        if (width > height && width > maxDim) {
                            height *= maxDim / width;
                            width = maxDim;
                        } else if (height > maxDim) {
                            width *= maxDim / height;
                            height = maxDim;
                        }

                        canvas.width = width;
                        canvas.height = height;
                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(img, 0, 0, width, height);

                        let quality = 0.9;
                        const tryCompress = () => {
                            canvas.toBlob((blob) => {
                                if (blob.size <= maxSize || quality <= 0.2) {
                                    resolve(new File([blob], file.name, { type: 'image/jpeg', lastModified: Date.now() }));
                                } else {
                                    quality -= 0.15;
                                    tryCompress();
                                }
                            }, 'image/jpeg', quality);
                        };
                        tryCompress();
                    };
                    img.onerror = reject;
                    img.src = e.target.result;
                };
                reader.onerror = reject;
                reader.readAsDataURL(file);
            });
        };

        fileInput.addEventListener('change', async function() {
            const newFiles = Array.from(this.files);
            
            // Show loading visually on attachArea if exists
            if (attachArea) attachArea.style.opacity = '0.5';
            
            for (let f of newFiles) {
                if (selectedFiles.length >= 5) break;
                if (!f.type.match(/^image\/(jpeg|png|jpg)$/)) {
                    if (typeof Toast !== 'undefined') Toast.show('File harus berformat gambar (JPG/PNG)', 'error');
                    continue;
                }
                
                try {
                    // Compress to max 500KB
                    const compressedFile = await compressImage(f, 500);
                    selectedFiles.push(compressedFile);
                } catch (e) {
                    console.error('Image compression failed', e);
                    // Fallback
                    if (f.size > 2 * 1024 * 1024) {
                        if (typeof Toast !== 'undefined') Toast.show('File ' + f.name + ' melebihi 2MB', 'error');
                    } else {
                        selectedFiles.push(f);
                    }
                }
            }
            
            if (attachArea) attachArea.style.opacity = '1';
            renderPreviews();
            syncFileInput();
        });
    }

    function renderPreviews() {
        if (!previewGrid) return;
        previewGrid.innerHTML = '';

        if (selectedFiles.length === 0) {
            previewGrid.style.display = 'none';
            if (attachArea) attachArea.style.display = '';
            return;
        }

        previewGrid.style.display = 'grid';
        if (attachArea) attachArea.style.display = 'none';

        selectedFiles.forEach((file, idx) => {
            const card = document.createElement('div');
            card.style.cssText = 'position:relative; border-radius:10px; overflow:hidden; aspect-ratio:1; border:1.5px solid #e2e8f0; background:#f8fafc;';

            const img = document.createElement('img');
            img.style.cssText = 'width:100%; height:100%; object-fit:cover;';
            img.src = URL.createObjectURL(file);
            card.appendChild(img);

            // Remove button
            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.style.cssText = 'position:absolute; top:4px; right:4px; width:22px; height:22px; border-radius:50%; background:rgba(239,68,68,0.9); color:#fff; border:none; font-size:0.6rem; cursor:pointer; display:flex; align-items:center; justify-content:center; box-shadow:0 2px 6px rgba(0,0,0,0.2);';
            removeBtn.innerHTML = '<i class="fas fa-xmark"></i>';
            removeBtn.onclick = (e) => {
                e.stopPropagation();
                selectedFiles.splice(idx, 1);
                renderPreviews();
                syncFileInput();
            };
            card.appendChild(removeBtn);

            previewGrid.appendChild(card);
        });

        // Add "add more" button if < 5
        if (selectedFiles.length < 5) {
            const addBtn = document.createElement('div');
            addBtn.style.cssText = 'border-radius:10px; border:1.5px dashed #cbd5e1; aspect-ratio:1; display:flex; flex-direction:column; align-items:center; justify-content:center; cursor:pointer; background:#f8fafc;';
            addBtn.innerHTML = '<i class="fas fa-plus" style="font-size:1rem; color:#94a3b8; margin-bottom:2px;"></i><span style="font-size:0.55rem; font-weight:700; color:#94a3b8;">Tambah</span>';
            addBtn.onclick = () => fileInput.click();
            previewGrid.appendChild(addBtn);
        }
    }

    function syncFileInput() {
        // Re-create file list from selectedFiles using DataTransfer
        const dt = new DataTransfer();
        selectedFiles.forEach(f => dt.items.add(f));
        fileInput.files = dt.files;
    }

    // ─── AJAX Form Submission ──────────────────────────
    const form = document.getElementById('formIzin');
    const submitBtn = form ? form.querySelector('button[type="submit"]') : null;
    let submitting = false;

    if (form && submitBtn) {
        const originalBtnText = submitBtn.innerHTML;

        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            if (submitting) return;

            // Enforce file upload
            if (selectedFiles.length === 0) {
                if (typeof Notify !== 'undefined') {
                    Notify.show({
                        type: 'error',
                        title: 'Foto Bukti Wajib!',
                        message: 'Harap upload foto bukti terlebih dahulu.',
                        autoDismiss: 3000
                    });
                } else {
                    alert('Harap upload foto bukti terlebih dahulu.');
                }
                return;
            }

            submitting = true;

            // Auto-sync modalSelections to hidden inputs (in case guru didn't click Simpan)
            if (Object.keys(modalSelections).length > 0) {
                schedReplInput.value = JSON.stringify(modalSelections);
                const firstVal = Object.values(modalSelections)[0];
                replIdInput.value = firstVal || '';
            }

            // Loading state on button
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin" style="margin-right:6px;"></i> Mengirim...';
            submitBtn.style.opacity = '0.7';

            try {
                const formData = new FormData(form);

                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData
                });

                const result = await response.json();

                // Reset button
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnText;
                submitBtn.style.opacity = '';
                submitting = false;

                if (result.success) {
                    // Show success notification (same as journal)
                    if (typeof Notify !== 'undefined') {
                        Notify.show({
                            type: 'success',
                            title: 'Berhasil!',
                            message: result.message || 'Pengajuan izin berhasil dikirim.',
                            autoDismiss: 2200
                        });
                    }
                    // Reload page after animation
                    setTimeout(() => {
                        window.location.href = '?page=izin';
                    }, 2400);
                } else {
                    if (typeof Notify !== 'undefined') {
                        Notify.show({
                            type: 'error',
                            title: 'Gagal!',
                            message: result.message || 'Terjadi kesalahan saat mengirim izin.',
                            autoDismiss: 3000
                        });
                    }
                }
            } catch (err) {
                // Reset button
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnText;
                submitBtn.style.opacity = '';
                submitting = false;

                if (typeof Notify !== 'undefined') {
                    Notify.show({
                        type: 'error',
                        title: 'Gagal!',
                        message: 'Koneksi gagal. Silakan coba lagi.',
                        autoDismiss: 3000
                    });
                }
            }
        });
    }
})();
</script>

<!-- Mobile Lightbox for Attachments -->
<div id="mobileLightbox" style="display:none; position:fixed; inset:0; z-index:99999; background:rgba(0,0,0,0.95);">
    <!-- Close -->
    <button onclick="closeMobileLightbox()" style="position:absolute; top:12px; right:12px; z-index:10; width:36px; height:36px; border-radius:50%; background:rgba(255,255,255,0.15); color:#fff; border:none; font-size:1rem; cursor:pointer; display:flex; align-items:center; justify-content:center;">
        <i class="fas fa-times"></i>
    </button>
    <!-- Counter -->
    <div id="mlbCounter" style="position:absolute; top:16px; left:50%; transform:translateX(-50%); z-index:10; color:rgba(255,255,255,0.6); font-size:0.68rem; font-weight:700; letter-spacing:0.08em;"></div>
    <!-- Prev -->
    <button id="mlbPrev" onclick="mlbNav(-1)" style="position:absolute; left:8px; top:50%; transform:translateY(-50%); z-index:10; width:36px; height:36px; border-radius:50%; background:rgba(255,255,255,0.15); color:#fff; border:none; cursor:pointer; display:flex; align-items:center; justify-content:center;">
        <i class="fas fa-chevron-left"></i>
    </button>
    <!-- Next -->
    <button id="mlbNext" onclick="mlbNav(1)" style="position:absolute; right:8px; top:50%; transform:translateY(-50%); z-index:10; width:36px; height:36px; border-radius:50%; background:rgba(255,255,255,0.15); color:#fff; border:none; cursor:pointer; display:flex; align-items:center; justify-content:center;">
        <i class="fas fa-chevron-right"></i>
    </button>
    <!-- Image -->
    <div id="mlbImageWrap" style="position:absolute; inset:0; display:flex; align-items:center; justify-content:center; padding:48px 16px;">
        <img id="mlbImg" src="" alt="Preview" style="max-width:100%; max-height:100%; object-fit:contain; border-radius:12px; user-select:none;" draggable="false">
    </div>
</div>

<script>
(function() {
    let _gid = '', _idx = 0, _touchX = 0;

    window.openMobileLightbox = function(galleryId, index) {
        _gid = galleryId;
        _idx = index;
        const imgs = window._mGalleries?.[galleryId] || [];
        if (!imgs.length) return;
        renderMlb(imgs);
        document.getElementById('mobileLightbox').style.display = 'block';
        document.body.style.overflow = 'hidden';
    };

    window.closeMobileLightbox = function() {
        document.getElementById('mobileLightbox').style.display = 'none';
        document.body.style.overflow = '';
    };

    window.mlbNav = function(dir) {
        const imgs = window._mGalleries?.[_gid] || [];
        if (!imgs.length) return;
        _idx = (_idx + dir + imgs.length) % imgs.length;
        renderMlb(imgs);
    };

    function renderMlb(imgs) {
        document.getElementById('mlbImg').src = imgs[_idx];
        document.getElementById('mlbCounter').textContent = (_idx + 1) + ' / ' + imgs.length;
        document.getElementById('mlbPrev').style.display = imgs.length > 1 ? '' : 'none';
        document.getElementById('mlbNext').style.display = imgs.length > 1 ? '' : 'none';
    }

    // Swipe
    const wrap = document.getElementById('mlbImageWrap');
    if (wrap) {
        wrap.addEventListener('touchstart', function(e) {
            _touchX = e.changedTouches[0].screenX;
        }, { passive: true });
        wrap.addEventListener('touchend', function(e) {
            const diff = e.changedTouches[0].screenX - _touchX;
            if (Math.abs(diff) > 50) mlbNav(diff < 0 ? 1 : -1);
        }, { passive: true });
    }

    // Backdrop click close
    document.getElementById('mobileLightbox')?.addEventListener('click', function(e) {
        if (e.target === this || e.target === document.getElementById('mlbImageWrap')) {
            closeMobileLightbox();
        }
    });
})();
</script>
