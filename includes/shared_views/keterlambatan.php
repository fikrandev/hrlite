<?php
/**
 * Keterlambatan Siswa - Guru
 */

ensure_student_late_reports_table($pdo);

$teacher_scope = normalize_education_scope($employee['employment_unit'] ?? '');
$teacher_unit_label = $employee['employment_unit'] ?? 'Unit belum diatur';
$teacher_name = $employee['full_name'] ?? ($user_name ?? 'Staff');
$today_label = format_date_indo(date('Y-m-d'));

$students_raw = [];
$scoped_students = [];
$month_late_counts = [];
$today_reports = [];
$today_report_map = [];
$recent_reports = [];
$today_count = 0;
$month_count = 0;

try {
    $stmt = $pdo->query("
        SELECT id, id_siswa, nis, nama_lengkap, kelas, jenjang, status
        FROM students
        WHERE status = 'Aktif' OR status IS NULL
        ORDER BY kelas ASC, nama_lengkap ASC
    ");
    $students_raw = $stmt->fetchAll();
} catch (Exception $e) {
    $stmt = $pdo->query("
        SELECT id, id_siswa, nis, nama_lengkap, kelas, jenjang
        FROM students
        ORDER BY kelas ASC, nama_lengkap ASC
    ");
    $students_raw = $stmt->fetchAll();
}

// SMP & SMA share the same student pool
$smp_sma_scopes = ['SMP', 'SMA'];
$teacher_is_smp_sma = in_array($teacher_scope, $smp_sma_scopes, true);

foreach ($students_raw as $student) {
    if ($teacher_scope !== '') {
        $student_scope = normalize_education_scope($student['jenjang'] ?? '');
        if ($teacher_is_smp_sma) {
            // SMP/SMA guru sees both SMP and SMA students
            if (!in_array($student_scope, $smp_sma_scopes, true)) {
                continue;
            }
        } else {
            if ($student_scope !== $teacher_scope) {
                continue;
            }
        }
    }
    $scoped_students[] = $student;
}

if ($employee) {
    $stmt = $pdo->prepare("
        SELECT student_id, COUNT(*) AS total
        FROM student_late_reports
        WHERE YEAR(late_date) = YEAR(CURDATE())
          AND MONTH(late_date) = MONTH(CURDATE())
        GROUP BY student_id
    ");
    $stmt->execute();
    foreach ($stmt->fetchAll() as $row) {
        $month_late_counts[(int) $row['student_id']] = (int) $row['total'];
    }

    $stmt = $pdo->prepare("
        SELECT id, student_id, late_date, note, student_name, student_class, student_level, updated_at
        FROM student_late_reports
        WHERE teacher_id = ? AND late_date = CURDATE()
        ORDER BY student_name ASC
    ");
    $stmt->execute([$employee['id']]);
    $today_reports = $stmt->fetchAll();

    foreach ($today_reports as $report) {
        $today_report_map[(int) $report['student_id']] = $report;
    }

    $stmt = $pdo->prepare("
        SELECT id, late_date, note, student_name, student_class, student_level, updated_at
        FROM student_late_reports
        WHERE teacher_id = ?
        ORDER BY late_date DESC, updated_at DESC
        LIMIT 12
    ");
    $stmt->execute([$employee['id']]);
    $recent_reports = $stmt->fetchAll();

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM student_late_reports
        WHERE teacher_id = ? AND late_date = CURDATE()
    ");
    $stmt->execute([$employee['id']]);
    $today_count = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM student_late_reports
        WHERE teacher_id = ? AND MONTH(late_date) = MONTH(CURDATE()) AND YEAR(late_date) = YEAR(CURDATE())
    ");
    $stmt->execute([$employee['id']]);
    $month_count = (int) $stmt->fetchColumn();
}
?>

<div class="animate-fade-in space-y-5 pb-24">
    <div class="card-m3 overflow-hidden" style="background: linear-gradient(135deg, var(--m3-primary-strong), var(--m3-primary)); color: white; border: none; box-shadow: 0 16px 32px rgba(51, 140, 255, 0.24);">
        <div class="absolute -right-10 -top-10 w-32 h-32 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute -left-10 -bottom-10 w-28 h-28 rounded-full bg-white/10 blur-2xl"></div>
        <div class="relative z-10">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-[0.6rem] font-black text-white/60 uppercase tracking-[0.18em] mb-2">Keterlambatan Siswa</p>
                    <h2 class="text-lg font-black leading-tight"><?= htmlspecialchars($teacher_name) ?></h2>
                    <p class="text-[0.65rem] font-bold text-white/70 mt-1"><?= htmlspecialchars($teacher_unit_label) ?> . <?= htmlspecialchars($today_label) ?></p>
                </div>
                <div class="w-12 h-12 rounded-2xl bg-white/15 border border-white/10 flex items-center justify-center">
                    <i class="fas fa-user-clock text-xl text-white"></i>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2 mt-5">
                <div class="rounded-2xl bg-white/10 border border-white/10 px-3 py-3 text-center">
                    <p class="text-[0.55rem] font-black text-white/60 uppercase tracking-widest mb-1">Siswa Scope</p>
                    <p class="text-lg font-black"><?= count($scoped_students) ?></p>
                </div>
                <div class="rounded-2xl bg-white/10 border border-white/10 px-3 py-3 text-center">
                    <p class="text-[0.55rem] font-black text-white/60 uppercase tracking-widest mb-1">Hari Ini</p>
                    <p class="text-lg font-black"><?= $today_count ?></p>
                </div>
                <div class="rounded-2xl bg-white/10 border border-white/10 px-3 py-3 text-center">
                    <p class="text-[0.55rem] font-black text-white/60 uppercase tracking-widest mb-1">Bulan Ini</p>
                    <p class="text-lg font-black"><?= $month_count ?></p>
                </div>
            </div>
        </div>
    </div>

    <?php if ($teacher_scope === ''): ?>
        <div class="card-m3 border border-blue-100 bg-blue-50/70">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-2xl bg-blue-100 text-blue-600 flex items-center justify-center shrink-0">
                    <i class="fas fa-info-circle"></i>
                </div>
                <div>
                    <p class="text-xs font-black text-blue-700 uppercase tracking-widest">Semua Siswa Ditampilkan</p>
                    <p class="text-[0.7rem] font-bold text-blue-600 mt-1 leading-relaxed">
                        Unit guru belum terpetakan ke jenjang spesifik. Seluruh siswa aktif ditampilkan.
                    </p>
                </div>
            </div>
        </div>
    <?php endif; ?>
        <a href="<?= APP_URL ?>/<?= $module_path ?>?page=rekap_keterlambatan"
            class="card-m3 overflow-hidden mb-4 block relative transition-all active:scale-[0.98] btn-press"
            style="background: linear-gradient(135deg, var(--m3-primary-strong), var(--m3-primary)); color: white; border: none; box-shadow: 0 16px 32px rgba(51, 140, 255, 0.24);">
            <div class="absolute -right-10 -top-10 w-32 h-32 rounded-full bg-white/10 blur-2xl"></div>
            <div class="absolute -left-10 -bottom-10 w-28 h-28 rounded-full bg-white/10 blur-2xl"></div>
            <div class="relative z-10 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[0.58rem] font-black text-white/65 uppercase tracking-[0.16em] mb-1.5">Rekap Keterlambatan</p>
                    <h3 class="text-base font-black leading-tight">Buka Rekap Keterlambatan</h3>
                    <p class="text-[0.62rem] font-bold text-white/75 mt-1">
                        Lihat rekap per kelas dan nama siswa
                    </p>
                </div>
                <div class="w-10 h-10 rounded-xl bg-white/15 border border-white/20 flex items-center justify-center shrink-0">
                    <i class="fas fa-chevron-right text-white/90 text-xs"></i>
                </div>
            </div>
        </a>

        <div class="card-m3">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center">
                    <i class="fas fa-magnifying-glass text-sm"></i>
                </div>
                <div>
                    <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest">Cari Siswa</h3>
                    <p class="text-[0.6rem] font-bold text-slate-400 uppercase">Menampilkan siswa jenjang <?= htmlspecialchars($teacher_scope) ?></p>
                </div>
            </div>

            <div class="relative">
                <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-300 text-sm"></i>
                <input type="text" id="studentSearchInput" placeholder="Cari nama, kelas, NIS, atau ID siswa..."
                    class="w-full rounded-2xl border border-slate-100 bg-slate-50 pl-11 pr-4 py-3 text-xs font-bold text-slate-700 outline-none focus:border-blue-200 focus:bg-white">
            </div>
        </div>

        <div class="space-y-3" id="studentLateList">
            <?php if (empty($scoped_students)): ?>
                <div class="card-m3 text-center py-10">
                    <div class="w-16 h-16 rounded-full bg-slate-100 text-slate-300 flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-user-slash text-2xl"></i>
                    </div>
                    <p class="text-[0.65rem] font-black text-slate-400 uppercase tracking-widest">Belum Ada Data Siswa</p>
                </div>
            <?php else: ?>
                <?php foreach ($scoped_students as $student):
                    $today_report = $today_report_map[(int) $student['id']] ?? null;
                    $month_late_count = (int) ($month_late_counts[(int) $student['id']] ?? 0);
                    $search_blob = strtolower(trim(implode(' ', [
                        $student['nama_lengkap'] ?? '',
                        $student['kelas'] ?? '',
                        $student['id_siswa'] ?? '',
                        $student['nis'] ?? '',
                    ])));
                    ?>
                    <div class="card-m3 student-late-item" data-search="<?= htmlspecialchars($search_blob) ?>">
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center font-black text-sm shrink-0">
                                <?= htmlspecialchars(strtoupper(substr($student['nama_lengkap'], 0, 1))) ?>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-xs font-black text-slate-800 truncate uppercase tracking-tight"><?= htmlspecialchars($student['nama_lengkap']) ?></p>
                                        <p class="text-[0.6rem] font-bold text-slate-400 uppercase mt-1">
                                            <?= htmlspecialchars($student['kelas'] ?: 'Tanpa Kelas') ?> . <?= htmlspecialchars($student['jenjang'] ?: '-') ?>
                                        </p>
                                        <p class="text-[0.58rem] font-bold <?= $month_late_count >= 3 ? 'text-rose-500' : 'text-slate-300' ?> uppercase mt-1">
                                            Bulan ini: <?= $month_late_count ?> kali
                                        </p>
                                    </div>
                                    <span class="shrink-0 px-2 py-1 rounded-full text-[0.5rem] font-black uppercase <?= $today_report ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-400' ?>">
                                        <?= $today_report ? 'Sudah Dicatat' : 'Belum Dicatat' ?>
                                    </span>
                                </div>

                                <div class="flex items-center justify-between gap-3 mt-3">
                                    <p class="text-[0.58rem] font-bold text-slate-400 truncate">
                                        <?= htmlspecialchars($student['id_siswa'] ?: ($student['nis'] ?: 'ID belum tersedia')) ?>
                                    </p>
                                    <button type="button"
                                        data-late-trigger="true"
                                        data-student-id="<?= (int) $student['id'] ?>"
                                        data-student-name="<?= htmlspecialchars($student['nama_lengkap'] ?? '', ENT_QUOTES) ?>"
                                        data-student-class="<?= htmlspecialchars($student['kelas'] ?: 'Tanpa Kelas', ENT_QUOTES) ?>"
                                        data-student-level="<?= htmlspecialchars($student['jenjang'] ?: '-', ENT_QUOTES) ?>"
                                        data-month-count="<?= $month_late_count ?>"
                                        data-current-note="<?= htmlspecialchars($today_report['note'] ?? '', ENT_QUOTES) ?>"
                                        class="rounded-xl px-3 py-2 text-[0.58rem] font-black uppercase tracking-widest <?= $today_report ? 'bg-emerald-50 text-emerald-600 border border-emerald-100' : 'bg-blue-600 text-white shadow-lg shadow-blue-100' ?>">
                                        <?= $today_report ? 'Tandai Terlambat' : 'Tandai Terlambat' ?>
                                    </button>
                                </div>

                                <?php if ($today_report): ?>
                                    <div class="mt-3 rounded-2xl border border-emerald-100 bg-emerald-50 px-3 py-2">
                                        <p class="text-[0.55rem] font-black text-emerald-600 uppercase tracking-widest mb-1">Catatan Hari Ini</p>
                                        <p class="text-[0.68rem] font-bold text-slate-700 leading-relaxed"><?= htmlspecialchars($today_report['note']) ?></p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="flex items-center gap-2 mt-8">
            <div class="w-1.5 h-6 bg-blue-600 rounded-full"></div>
            <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest">Riwayat Catatan Anda</h3>
        </div>

        <div class="space-y-3">
            <?php if (empty($recent_reports)): ?>
                <div class="card-m3 text-center py-10">
                    <div class="w-16 h-16 rounded-full bg-slate-100 text-slate-300 flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-clock-rotate-left text-2xl"></i>
                    </div>
                    <p class="text-[0.65rem] font-black text-slate-400 uppercase tracking-widest">Belum Ada Catatan</p>
                </div>
            <?php else: ?>
                <?php foreach ($recent_reports as $report): ?>
                    <div class="card-m3">
                        <div class="flex items-start gap-3">
                            <div class="w-11 h-11 rounded-2xl bg-slate-50 text-slate-500 flex items-center justify-center shrink-0">
                                <i class="fas fa-note-sticky"></i>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-xs font-black text-slate-800 truncate uppercase tracking-tight"><?= htmlspecialchars($report['student_name']) ?></p>
                                        <p class="text-[0.58rem] font-bold text-slate-400 uppercase mt-1">
                                            <?= htmlspecialchars($report['student_class'] ?: 'Tanpa Kelas') ?> . <?= htmlspecialchars($report['student_level'] ?: '-') ?>
                                        </p>
                                    </div>
                                    <span class="px-2 py-1 rounded-full bg-blue-50 text-blue-600 text-[0.5rem] font-black uppercase whitespace-nowrap">
                                        <?= htmlspecialchars(date('d M Y', strtotime($report['late_date']))) ?>
                                    </span>
                                </div>
                                <p class="text-[0.68rem] font-bold text-slate-700 leading-relaxed mt-3"><?= htmlspecialchars($report['note']) ?></p>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

</div>

<div id="studentLateModal" class="fixed inset-0 z-[9999] hidden overflow-y-auto p-4 sm:p-6" style="min-height: 100dvh; padding-top: max(1rem, env(safe-area-inset-top)); padding-bottom: max(1rem, env(safe-area-inset-bottom));">
    <div class="absolute inset-0 bg-slate-950/50 backdrop-blur-md" onclick="closeLateModal()"></div>
    <div class="relative flex min-h-full items-center justify-center">
        <div class="relative w-full max-w-sm rounded-[28px] bg-white p-6 shadow-[0_24px_80px_rgba(15,23,42,0.24)] animate-modal-in">
            <div class="text-center mb-6">
                <div class="w-14 h-14 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-user-clock text-xl"></i>
                </div>
                <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest">Tandai Terlambat</h3>
                <p class="text-[0.62rem] font-bold text-slate-400 uppercase mt-1" id="lateModalStudentMeta">-</p>
            </div>

            <form id="studentLateForm" class="space-y-4">
                <?= csrf_field() ?>
                <input type="hidden" name="save_student_lateness" value="1">
                <input type="hidden" name="student_id" id="lateStudentId" value="">

                <div class="rounded-2xl border border-slate-100 bg-slate-50 px-4 py-3">
                    <p class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest mb-1">Tanggal</p>
                    <p class="text-xs font-black text-slate-800"><?= htmlspecialchars($today_label) ?></p>
                </div>

                <div id="lateCountInfo" class="rounded-2xl border border-blue-100 bg-blue-50 px-4 py-3">
                    <p class="text-[0.55rem] font-black text-blue-600 uppercase tracking-widest mb-1">Riwayat Bulan Ini</p>
                    <p class="text-[0.7rem] font-bold text-slate-700" id="lateCountText">Belum ada catatan keterlambatan bulan ini.</p>
                </div>

                <div id="lateWarningBox" class="hidden rounded-2xl border border-rose-100 bg-rose-50 px-4 py-3">
                    <p class="text-[0.55rem] font-black text-rose-600 uppercase tracking-widest mb-1">Peringatan</p>
                    <p class="text-[0.68rem] font-bold text-rose-700 leading-relaxed" id="lateWarningText"></p>
                </div>

                <div class="space-y-1.5">
                    <label class="text-[0.6rem] font-black text-slate-400 uppercase tracking-[0.12em] px-1">Masukkan Alasan</label>
                    <textarea name="note" id="lateNoteInput" rows="4"
                        class="w-full rounded-2xl border border-slate-100 bg-slate-50 px-4 py-3 text-xs font-bold text-slate-700 outline-none resize-none focus:border-blue-200 focus:bg-white"
                        placeholder="Tuliskan alasan keterlambatan siswa hari ini..." required></textarea>
                </div>

                <div class="flex gap-2 pt-1">
                    <button type="button" onclick="closeLateModal()" class="flex-1 rounded-xl bg-slate-100 py-3 text-[0.62rem] font-black uppercase text-slate-500">Batal</button>
                    <button type="submit" class="flex-1 rounded-xl bg-blue-600 py-3 text-[0.62rem] font-black uppercase text-white shadow-lg shadow-blue-100">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .animate-modal-in {
        animation: studentLateModalIn 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
    }

    @keyframes studentLateModalIn {
        from {
            opacity: 0;
            transform: translateY(20px) scale(0.92);
        }

        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

 </style>

<script>
    function portalizeStudentLateModal() {
        const modal = document.getElementById('studentLateModal');
        if (modal && modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }
    }

    function setStudentLateBodyLock(isLocked) {
        document.body.style.overflow = isLocked ? 'hidden' : '';
    }

    function openLateModal(studentId, studentName, studentClass, studentLevel, currentNote, monthCount = 0) {
        const normalizedMonthCount = Number(monthCount || 0);
        const hasTodayReport = Boolean((currentNote || '').trim());
        const projectedCount = hasTodayReport ? normalizedMonthCount : normalizedMonthCount + 1;
        const countText = normalizedMonthCount > 0
            ? `${studentName} sudah tercatat terlambat ${normalizedMonthCount} kali bulan ini.`
            : `${studentName} belum memiliki catatan keterlambatan bulan ini.`;

        document.getElementById('lateStudentId').value = studentId;
        document.getElementById('lateModalStudentMeta').textContent = `${studentName} . ${studentClass} . ${studentLevel}`;
        document.getElementById('lateNoteInput').value = currentNote || '';
        document.getElementById('lateCountText').textContent = countText;

        const warningBox = document.getElementById('lateWarningBox');
        const warningText = document.getElementById('lateWarningText');
        if (projectedCount >= 3) {
            warningText.textContent = `Maaf ananda ${studentName} sudah terlambat ${projectedCount} kali bulan ini silahkan di pulangkan atau laporkan ke kepala sekolah`;
            warningBox.classList.remove('hidden');
        } else {
            warningText.textContent = '';
            warningBox.classList.add('hidden');
        }

        document.getElementById('studentLateModal').classList.remove('hidden');
        setStudentLateBodyLock(true);
        setTimeout(() => {
            document.getElementById('lateNoteInput').focus();
        }, 60);
    }

    function closeLateModal() {
        document.getElementById('studentLateModal').classList.add('hidden');
        setStudentLateBodyLock(false);
    }

    document.addEventListener('DOMContentLoaded', () => {
        portalizeStudentLateModal();

        document.querySelectorAll('[data-late-trigger="true"]').forEach((button) => {
            button.addEventListener('click', () => {
                openLateModal(
                    button.dataset.studentId,
                    button.dataset.studentName || '',
                    button.dataset.studentClass || 'Tanpa Kelas',
                    button.dataset.studentLevel || '-',
                    button.dataset.currentNote || '',
                    button.dataset.monthCount || 0
                );
            });
        });

        const searchInput = document.getElementById('studentSearchInput');
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const keyword = this.value.trim().toLowerCase();
                document.querySelectorAll('.student-late-item').forEach((item) => {
                    const haystack = item.getAttribute('data-search') || '';
                    item.style.display = haystack.includes(keyword) ? '' : 'none';
                });
            });
        }

        const form = document.getElementById('studentLateForm');
        if (form) {
            form.addEventListener('submit', async function(event) {
                event.preventDefault();
                Loading.show('Menyimpan catatan keterlambatan...');

                try {
                    const response = await fetch(window.location.href, {
                        method: 'POST',
                        body: new FormData(form)
                    });
                    const data = await response.json();
                    Loading.hide();

                    if (data.success) {
                        closeLateModal();
                        if (data.warning_message) {
                            Notify.show({
                                type: 'error',
                                title: 'Perlu Tindak Lanjut',
                                message: data.warning_message,
                                autoDismiss: 2600
                            });
                        } else {
                            Notify.show({
                                type: 'success',
                                title: 'Catatan Tersimpan',
                                message: data.message,
                                autoDismiss: 1600
                            });
                        }
                        setTimeout(() => window.location.reload(), 700);
                    } else {
                        Toast.show(data.message || 'Gagal menyimpan catatan', 'error');
                    }
                } catch (error) {
                    Loading.hide();
                    Toast.show('Koneksi bermasalah', 'error');
                }
            });
        }
    });
</script>
