<?php
$page_title = 'Rekap Keterlambatan Siswa';
$active_menu = 'keterlambatan_siswa';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('student_late', 'view');

ensure_student_late_reports_table($pdo);

$tab = $_GET['tab'] ?? 'rekap';
$start_date = $_GET['start_date'] ?? get_setting('journal_start_date', date('Y-m-01'));
$end_date = $_GET['end_date'] ?? get_setting('journal_end_date', date('Y-m-t'));
$filter_level = $_GET['jenjang'] ?? '';
$filter_teacher = $_GET['teacher_id'] ?? '';
$search = trim($_GET['search'] ?? '');

$teachers = $pdo->query("
    SELECT id, full_name, employment_unit
    FROM employees
    WHERE employment_type = 'Guru'
    ORDER BY full_name ASC
")->fetchAll();

$level_options = $pdo->query("
    SELECT DISTINCT student_level
    FROM student_late_reports
    WHERE student_level IS NOT NULL AND student_level != ''
    ORDER BY student_level ASC
")->fetchAll(PDO::FETCH_COLUMN);

$summary_sql = "
    SELECT
        COUNT(*) AS total_records,
        COUNT(DISTINCT student_id) AS unique_students,
        COUNT(DISTINCT teacher_id) AS active_teachers,
        COUNT(CASE WHEN late_date = CURDATE() THEN 1 END) AS today_records
    FROM student_late_reports
    WHERE late_date BETWEEN ? AND ?
";
$summary_params = [$start_date, $end_date];
if ($filter_level !== '') {
    $summary_sql .= " AND student_level = ?";
    $summary_params[] = $filter_level;
}
if ($filter_teacher !== '') {
    $summary_sql .= " AND teacher_id = ?";
    $summary_params[] = $filter_teacher;
}
if ($search !== '') {
    $summary_sql .= " AND (student_name LIKE ? OR student_class LIKE ? OR note LIKE ?)";
    $like = '%' . $search . '%';
    $summary_params[] = $like;
    $summary_params[] = $like;
    $summary_params[] = $like;
}
$stmt = $pdo->prepare($summary_sql);
$stmt->execute($summary_params);
$summary = $stmt->fetch() ?: [
    'total_records' => 0,
    'unique_students' => 0,
    'active_teachers' => 0,
    'today_records' => 0,
];

$rekap_sql = "
    SELECT
        teacher_id,
        teacher_name,
        teacher_unit,
        COUNT(*) AS total_records,
        COUNT(DISTINCT student_id) AS unique_students,
        COUNT(CASE WHEN late_date = CURDATE() THEN 1 END) AS today_records,
        MAX(late_date) AS latest_date
    FROM student_late_reports
    WHERE late_date BETWEEN ? AND ?
";
$rekap_params = [$start_date, $end_date];
if ($filter_level !== '') {
    $rekap_sql .= " AND student_level = ?";
    $rekap_params[] = $filter_level;
}
if ($filter_teacher !== '') {
    $rekap_sql .= " AND teacher_id = ?";
    $rekap_params[] = $filter_teacher;
}
if ($search !== '') {
    $rekap_sql .= " AND (student_name LIKE ? OR student_class LIKE ? OR note LIKE ?)";
    $like = '%' . $search . '%';
    $rekap_params[] = $like;
    $rekap_params[] = $like;
    $rekap_params[] = $like;
}
$rekap_sql .= "
    GROUP BY teacher_id, teacher_name, teacher_unit
    ORDER BY total_records DESC, teacher_name ASC
";
$stmt = $pdo->prepare($rekap_sql);
$stmt->execute($rekap_params);
$rekap_rows = $stmt->fetchAll();

$detail_sql = "
    SELECT
        id,
        student_name,
        student_class,
        student_level,
        teacher_name,
        teacher_unit,
        late_date,
        note,
        updated_at
    FROM student_late_reports
    WHERE late_date BETWEEN ? AND ?
";
$detail_params = [$start_date, $end_date];
if ($filter_level !== '') {
    $detail_sql .= " AND student_level = ?";
    $detail_params[] = $filter_level;
}
if ($filter_teacher !== '') {
    $detail_sql .= " AND teacher_id = ?";
    $detail_params[] = $filter_teacher;
}
if ($search !== '') {
    $detail_sql .= " AND (student_name LIKE ? OR student_class LIKE ? OR note LIKE ?)";
    $like = '%' . $search . '%';
    $detail_params[] = $like;
    $detail_params[] = $like;
    $detail_params[] = $like;
}
$detail_sql .= " ORDER BY late_date DESC, updated_at DESC";
$stmt = $pdo->prepare($detail_sql);
$stmt->execute($detail_params);
$detail_rows = $stmt->fetchAll();

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<link href="<?= APP_URL ?>/assets/css/admin-style.css" rel="stylesheet">

<div class="space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800">Rekap Keterlambatan Siswa</h1>
            <p class="text-gray-500 font-medium mt-1">Catatan keterlambatan yang diinput dari aplikasi guru.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-3xl border border-gray-100 shadow-sm p-5">
            <p class="text-[11px] font-black text-gray-400 uppercase tracking-widest mb-2">Total Catatan</p>
            <p class="text-3xl font-black text-gray-800 leading-none"><?= number_format((int) $summary['total_records']) ?></p>
        </div>
        <div class="bg-white rounded-3xl border border-gray-100 shadow-sm p-5">
            <p class="text-[11px] font-black text-gray-400 uppercase tracking-widest mb-2">Siswa Tercatat</p>
            <p class="text-3xl font-black text-blue-600 leading-none"><?= number_format((int) $summary['unique_students']) ?></p>
        </div>
        <div class="bg-white rounded-3xl border border-gray-100 shadow-sm p-5">
            <p class="text-[11px] font-black text-gray-400 uppercase tracking-widest mb-2">Guru Penginput</p>
            <p class="text-3xl font-black text-indigo-600 leading-none"><?= number_format((int) $summary['active_teachers']) ?></p>
        </div>
        <div class="bg-white rounded-3xl border border-gray-100 shadow-sm p-5">
            <p class="text-[11px] font-black text-gray-400 uppercase tracking-widest mb-2">Hari Ini</p>
            <p class="text-3xl font-black text-amber-500 leading-none"><?= number_format((int) $summary['today_records']) ?></p>
        </div>
    </div>

    <div class="flex space-x-1 bg-white p-1 rounded-2xl shadow-sm border border-gray-100 w-full md:w-auto inline-flex">
        <a href="?tab=rekap&start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>&jenjang=<?= urlencode($filter_level) ?>&teacher_id=<?= urlencode($filter_teacher) ?>&search=<?= urlencode($search) ?>"
            class="px-6 py-2.5 rounded-xl text-center font-semibold text-sm transition-all <?= $tab === 'rekap' ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
            Rekap Per Guru
        </a>
        <a href="?tab=detail&start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>&jenjang=<?= urlencode($filter_level) ?>&teacher_id=<?= urlencode($filter_teacher) ?>&search=<?= urlencode($search) ?>"
            class="px-6 py-2.5 rounded-xl text-center font-semibold text-sm transition-all <?= $tab === 'detail' ? 'bg-indigo-500 text-white shadow-lg shadow-indigo-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
            Data Detail
        </a>
    </div>

    <form method="GET" class="bg-white rounded-3xl border border-gray-100 shadow-sm p-4 flex flex-wrap items-center gap-3">
        <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">

        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari siswa, kelas, atau catatan..."
            class="px-4 py-3 bg-gray-50 rounded-2xl border-none text-sm font-bold text-gray-700 focus:ring-2 focus:ring-blue-500/20 outline-none min-w-[220px]">

        <select name="jenjang" class="px-4 py-3 bg-gray-50 rounded-2xl border-none text-sm font-bold text-gray-700 focus:ring-2 focus:ring-blue-500/20 outline-none min-w-[140px]">
            <option value="">Semua Jenjang</option>
            <?php foreach ($level_options as $level): ?>
                <option value="<?= htmlspecialchars($level) ?>" <?= $filter_level === $level ? 'selected' : '' ?>><?= htmlspecialchars($level) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="teacher_id" class="px-4 py-3 bg-gray-50 rounded-2xl border-none text-sm font-bold text-gray-700 focus:ring-2 focus:ring-blue-500/20 outline-none min-w-[180px]">
            <option value="">Semua Guru</option>
            <?php foreach ($teachers as $teacher): ?>
                <option value="<?= (int) $teacher['id'] ?>" <?= (string) $filter_teacher === (string) $teacher['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($teacher['full_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <div class="flex items-center gap-2">
            <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>"
                class="px-4 py-3 bg-gray-50 rounded-2xl border-none text-sm font-bold text-gray-700 focus:ring-2 focus:ring-blue-500/20 outline-none">
            <span class="text-gray-400 font-bold">-</span>
            <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>"
                class="px-4 py-3 bg-gray-50 rounded-2xl border-none text-sm font-bold text-gray-700 focus:ring-2 focus:ring-blue-500/20 outline-none">
        </div>

        <button type="submit" class="px-5 py-3 rounded-2xl bg-blue-600 text-white text-sm font-black uppercase tracking-widest shadow-lg shadow-blue-200">
            Terapkan
        </button>
    </form>

    <?php if ($tab === 'rekap'): ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                <h2 class="text-lg font-bold text-gray-800">Ringkasan Per Guru</h2>
                <p class="text-xs text-gray-400 font-medium">Periode <?= date('d M Y', strtotime($start_date)) ?> s/d <?= date('d M Y', strtotime($end_date)) ?></p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-50/50 border-b border-gray-100">
                        <tr>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest">Guru</th>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">Total Catatan</th>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">Siswa Unik</th>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">Hari Ini</th>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">Terakhir Input</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($rekap_rows)): ?>
                            <tr>
                                <td colspan="5" class="px-8 py-12 text-center text-gray-400 text-sm">Belum ada data keterlambatan siswa pada filter ini.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rekap_rows as $row): ?>
                                <tr class="hover:bg-gray-50/50 transition-colors">
                                    <td class="px-6 py-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-black text-sm">
                                                <?= htmlspecialchars(strtoupper(substr($row['teacher_name'], 0, 1))) ?>
                                            </div>
                                            <div>
                                                <p class="font-bold text-gray-800 text-sm"><?= htmlspecialchars($row['teacher_name']) ?></p>
                                                <p class="text-xs text-gray-400"><?= htmlspecialchars($row['teacher_unit'] ?: '-') ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-flex px-3 py-1 rounded-full bg-blue-50 text-blue-600 text-xs font-bold"><?= (int) $row['total_records'] ?> catatan</span>
                                    </td>
                                    <td class="px-6 py-4 text-center text-sm font-bold text-gray-700"><?= (int) $row['unique_students'] ?> siswa</td>
                                    <td class="px-6 py-4 text-center text-sm font-bold text-amber-600"><?= (int) $row['today_records'] ?></td>
                                    <td class="px-6 py-4 text-center text-sm font-semibold text-gray-500"><?= $row['latest_date'] ? date('d M Y', strtotime($row['latest_date'])) : '-' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                <h2 class="text-lg font-bold text-gray-800">Data Detail Keterlambatan</h2>
                <p class="text-xs text-gray-400 font-medium">Menampilkan detail catatan yang diinput oleh guru.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-50/50 border-b border-gray-100">
                        <tr>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest">Tanggal</th>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest">Siswa</th>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest">Guru</th>
                            <th class="px-6 py-4 text-[11px] font-black text-gray-400 uppercase tracking-widest">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($detail_rows)): ?>
                            <tr>
                                <td colspan="4" class="px-8 py-12 text-center text-gray-400 text-sm">Tidak ada data detail pada filter ini.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($detail_rows as $row): ?>
                                <tr class="hover:bg-gray-50/50 transition-colors align-top">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex px-3 py-1 rounded-full bg-amber-50 text-amber-600 text-xs font-bold">
                                            <?= date('d M Y', strtotime($row['late_date'])) ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <p class="font-bold text-gray-800 text-sm"><?= htmlspecialchars($row['student_name']) ?></p>
                                        <p class="text-xs text-gray-400 mt-1"><?= htmlspecialchars(($row['student_class'] ?: 'Tanpa Kelas') . ' . ' . ($row['student_level'] ?: '-')) ?></p>
                                    </td>
                                    <td class="px-6 py-4">
                                        <p class="font-bold text-gray-800 text-sm"><?= htmlspecialchars($row['teacher_name']) ?></p>
                                        <p class="text-xs text-gray-400 mt-1"><?= htmlspecialchars($row['teacher_unit'] ?: '-') ?></p>
                                    </td>
                                    <td class="px-6 py-4 max-w-[340px]">
                                        <p class="text-sm text-gray-600 leading-relaxed"><?= htmlspecialchars($row['note']) ?></p>
                                        <p class="text-[11px] text-gray-400 font-medium mt-2">Diperbarui <?= date('d M Y H:i', strtotime($row['updated_at'])) ?></p>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
