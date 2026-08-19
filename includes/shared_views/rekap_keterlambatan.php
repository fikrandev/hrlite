<?php
/**
 * Rekap Keterlambatan Siswa - Guru
 */

ensure_student_late_reports_table($pdo);

$late_month = $_GET['late_month'] ?? date('Y-m');
$late_month_start = date('Y-m-01', strtotime($late_month . '-01'));
$late_month_end = date('Y-m-t', strtotime($late_month . '-01'));

$late_summary = ['records' => 0, 'students' => 0, 'classes' => 0];
$late_class_groups = [];

if ($employee) {
    $stmt = $pdo->prepare("
        SELECT student_class, student_name, COUNT(*) AS total_late, MAX(late_date) AS latest_date
        FROM student_late_reports
        WHERE teacher_id = ? AND late_date BETWEEN ? AND ?
        GROUP BY student_class, student_name
        ORDER BY student_class ASC, total_late DESC, student_name ASC
    ");
    $stmt->execute([$employee['id'], $late_month_start, $late_month_end]);
    $late_rows = $stmt->fetchAll();

    foreach ($late_rows as $row) {
        $class_name = $row['student_class'] ?: 'Tanpa Kelas';
        if (!isset($late_class_groups[$class_name])) {
            $late_class_groups[$class_name] = [
                'class_name' => $class_name,
                'total_records' => 0,
                'students_count' => 0,
                'latest_date' => null,
                'students' => [],
            ];
        }

        $late_class_groups[$class_name]['students'][] = $row;
        $late_class_groups[$class_name]['total_records'] += (int) $row['total_late'];
        $late_class_groups[$class_name]['students_count']++;

        if (
            !$late_class_groups[$class_name]['latest_date'] ||
            strtotime($row['latest_date']) > strtotime($late_class_groups[$class_name]['latest_date'])
        ) {
            $late_class_groups[$class_name]['latest_date'] = $row['latest_date'];
        }

        $late_summary['records'] += (int) $row['total_late'];
        $late_summary['students']++;
    }

    $late_summary['classes'] = count($late_class_groups);
    ksort($late_class_groups, SORT_NATURAL);
}
?>

<div class="animate-fade-in pb-10 space-y-5">
    <div class="card-m3 overflow-hidden" style="background: linear-gradient(135deg, var(--m3-primary-strong), var(--m3-primary)); color: white; border: none; box-shadow: 0 16px 32px rgba(51, 140, 255, 0.24);">
        <div class="absolute -right-10 -top-10 w-32 h-32 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute -left-10 -bottom-10 w-28 h-28 rounded-full bg-white/10 blur-2xl"></div>
        <div class="relative z-10 flex items-start justify-between gap-4">
            <div>
                <p class="text-[0.6rem] font-black text-white/60 uppercase tracking-[0.18em] mb-2">Rekap Keterlambatan Siswa</p>
                <h2 class="text-lg font-black leading-tight"><?= htmlspecialchars($employee['full_name'] ?? $user_name ?? 'Staff') ?></h2>
                <p class="text-[0.65rem] font-bold text-white/70 mt-1">Periode <?= htmlspecialchars(date('F Y', strtotime($late_month_start))) ?></p>
            </div>
            <a href="<?= APP_URL ?>/<?= $module_path ?>?page=keterlambatan" class="rounded-2xl bg-white/15 border border-white/10 px-4 py-3 text-[0.58rem] font-black uppercase tracking-widest text-white shrink-0">
                Input Telat
            </a>
        </div>
    </div>

    <div class="card-m3 !p-5 shadow-sm border-blue-50/50">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                <i class="fas fa-filter"></i>
            </div>
            <div>
                <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest leading-none">Filter Bulan</h3>
                <p class="text-[0.6rem] font-bold text-slate-400 uppercase mt-1">Pilih bulan rekap keterlambatan</p>
            </div>
        </div>

        <form action="" method="GET" class="space-y-3">
            <input type="hidden" name="page" value="rekap_keterlambatan">
            <input type="month" name="late_month" value="<?= htmlspecialchars($late_month) ?>"
                class="w-full bg-slate-50 border-none rounded-xl p-3 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20">
            <button type="submit" class="btn-premium w-full !py-3 text-[0.7rem] !rounded-xl">
                <i class="fas fa-sync-alt mr-2"></i> Perbarui Rekap
            </button>
        </form>
    </div>

    <div class="grid grid-cols-3 gap-2 px-1">
        <div class="bg-white p-3 rounded-2xl shadow-sm border border-slate-50 text-center">
            <p class="text-lg font-black text-slate-800 leading-none"><?= $late_summary['classes'] ?></p>
            <p class="text-[0.5rem] font-black text-blue-500 uppercase tracking-tighter mt-1">Kelas</p>
        </div>
        <div class="bg-white p-3 rounded-2xl shadow-sm border border-slate-50 text-center">
            <p class="text-lg font-black text-slate-800 leading-none"><?= $late_summary['students'] ?></p>
            <p class="text-[0.5rem] font-black text-amber-500 uppercase tracking-tighter mt-1">Siswa</p>
        </div>
        <div class="bg-white p-3 rounded-2xl shadow-sm border border-slate-50 text-center">
            <p class="text-lg font-black text-slate-800 leading-none"><?= $late_summary['records'] ?></p>
            <p class="text-[0.5rem] font-black text-rose-500 uppercase tracking-tighter mt-1">Total Telat</p>
        </div>
    </div>

    <div class="space-y-3">
        <?php if (empty($late_class_groups)): ?>
            <div class="card-m3 text-center py-12 opacity-70">
                <i class="fas fa-user-clock text-slate-200 text-3xl mb-3"></i>
                <p class="text-[0.65rem] font-black text-slate-400 uppercase tracking-widest">Belum Ada Rekap</p>
                <p class="text-[0.55rem] font-bold text-slate-300 uppercase mt-1">Tidak ada keterlambatan siswa pada bulan ini</p>
            </div>
        <?php else: ?>
            <?php foreach ($late_class_groups as $class_group): ?>
                <details class="card-m3 group overflow-hidden">
                    <summary class="list-none cursor-pointer flex items-center justify-between gap-4">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center font-black text-sm shrink-0">
                                <?= htmlspecialchars(strtoupper(substr($class_group['class_name'], 0, 2))) ?>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-black text-slate-800 uppercase tracking-tight truncate"><?= htmlspecialchars($class_group['class_name']) ?></p>
                                <p class="text-[0.58rem] font-bold text-slate-400 uppercase mt-1">
                                    <?= $class_group['students_count'] ?> siswa terlambat . <?= $class_group['total_records'] ?> catatan
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-3 shrink-0">
                            <span class="px-2 py-1 rounded-full bg-amber-50 text-amber-600 text-[0.5rem] font-black uppercase">
                                <?= $class_group['total_records'] ?> kali
                            </span>
                            <i class="fas fa-chevron-down text-slate-300 text-xs transition-transform group-open:rotate-180"></i>
                        </div>
                    </summary>

                    <div class="mt-4 pt-4 border-t border-slate-100 space-y-2">
                        <?php foreach ($class_group['students'] as $student_row): ?>
                            <div class="rounded-2xl bg-slate-50 border border-slate-100 px-3 py-3 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-[0.72rem] font-black text-slate-800 truncate"><?= htmlspecialchars($student_row['student_name']) ?></p>
                                    <p class="text-[0.55rem] font-bold text-slate-400 uppercase mt-1">
                                        Terakhir: <?= htmlspecialchars(date('d M Y', strtotime($student_row['latest_date']))) ?>
                                    </p>
                                </div>
                                <span class="shrink-0 px-2.5 py-1 rounded-full <?= (int) $student_row['total_late'] >= 3 ? 'bg-rose-50 text-rose-600' : 'bg-blue-50 text-blue-600' ?> text-[0.55rem] font-black uppercase">
                                    <?= (int) $student_row['total_late'] ?> kali
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<style>
    .btn-premium {
        background: linear-gradient(135deg, var(--m3-primary) 0%, var(--m3-primary-strong) 100%);
        box-shadow: 0 12px 24px -14px rgba(95, 168, 255, 0.55);
    }

    details summary::-webkit-details-marker {
        display: none;
    }
</style>
