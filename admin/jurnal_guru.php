<?php
$page_title = 'Jurnal Guru';
$active_menu = 'jurnal_guru';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(array_values(array_unique(array_merge(admin_panel_roles(), ['Waka Kurikulum']))));
check_permission('journal_guru', 'view');
$can_jg_create = user_can('journal_guru', 'create', true);
$can_jg_update = user_can('journal_guru', 'update', true);
$can_jg_delete = user_can('journal_guru', 'delete', true);

$tab = isset($_GET['tab']) ? $_GET['tab'] : 'jadwal';
$class_options = $pdo->query("SELECT DISTINCT kelas FROM students WHERE kelas IS NOT NULL AND kelas != '' ORDER BY kelas ASC")->fetchAll(PDO::FETCH_COLUMN);

// --- HANDLERS ---
if (isset($_GET['delete_schedule'])) {
    ensure_can('journal_guru', 'delete', APP_URL . '/admin/jurnal_guru.php?tab=jadwal');
    $stmt = $pdo->prepare("DELETE FROM teacher_schedules WHERE id = ?");
    if ($stmt->execute([$_GET['delete_schedule']])) redirect(APP_URL . '/admin/jurnal_guru.php?tab=jadwal', 'success', 'Berhasil dihapus.');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    if (isset($_POST['import_schedule'])) {
        ensure_can('journal_guru', 'create', APP_URL . '/admin/jurnal_guru.php?tab=jadwal');
        if (!empty($_FILES['file_csv']['name'])) {
            $h = fopen($_FILES['file_csv']['tmp_name'], "r");
            $line = fgets($h); $sep = (strpos($line, ';') !== false) ? ';' : ','; rewind($h);
            $head = fgetcsv($h, 1000, $sep); if($head) $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0]);
            $pdo->beginTransaction(); $c = 0;
            try {
                $sc = $pdo->prepare("SELECT id, full_name FROM employees WHERE employee_id = ? OR id = ? LIMIT 1");
                $si = $pdo->prepare("INSERT INTO teacher_schedules (schedule_code, employee_id, teacher_name, start_time, end_time, activity, class_name, hours_count, day, unit, duty_role) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
                while (($r = fgetcsv($h, 1000, $sep)) !== FALSE) {
                    if (empty($r[0])) continue;
                    $sc->execute([$r[0], $r[0]]); $e = $sc->fetch(); if (!$e) continue;
                    $ts = preg_split('/[-–]/', $r[2] ?? '');
                    $s_t = isset($ts[0]) ? trim(str_replace('.', ':', $ts[0])) : '00:00';
                    $e_t = isset($ts[1]) ? trim(str_replace('.', ':', $ts[1])) : '00:00';
                    $code = 'JDWL-' . date('ymd') . rand(1000, 9999);
                    $si->execute([$code, $e['id'], $e['full_name'], $s_t, $e_t, trim($r[3]??''), trim($r[4]??''), (int)($r[5]??1), trim($r[6]??''), trim($r[7]??''), trim($r[8]??'')]);
                    $c++;
                }
                $pdo->commit(); fclose($h); redirect(APP_URL . '/admin/jurnal_guru.php?tab=jadwal', 'success', "$c jadwal diimport.");
            } catch (Exception $ex) { $pdo->rollBack(); redirect(APP_URL . '/admin/jurnal_guru.php?tab=jadwal', 'error', $ex->getMessage()); }
        }
    }
    
    if ($action == 'add_schedule') {
        ensure_can('journal_guru', 'create', APP_URL . '/admin/jurnal_guru.php?tab=jadwal');
        $eid = $_POST['employee_id']; $day = $_POST['day']; $st = $_POST['start_time'] ?? []; $et = $_POST['end_time'] ?? []; $act = $_POST['activity'] ?? []; $cls = $_POST['class_name'] ?? []; $unt = $_POST['unit'] ?? []; $dt = $_POST['duty_role'] ?? [];
        $stmt = $pdo->prepare("SELECT full_name FROM employees WHERE id = ?"); $stmt->execute([$eid]); $tname = $stmt->fetchColumn();
        $pdo->beginTransaction();
        try {
            $si = $pdo->prepare("INSERT INTO teacher_schedules (schedule_code, employee_id, teacher_name, start_time, end_time, activity, class_name, hours_count, day, unit, duty_role) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
            for ($i=0; $i<count($st); $i++) {
                if (empty($st[$i]) || empty($act[$i])) continue;
                $code = 'JDWL-' . date('ymd') . rand(1000, 9999);
                $hc = isset($_POST['hours_count_row'][$i]) ? (int)$_POST['hours_count_row'][$i] : 1;
                $si->execute([$code, $eid, $tname, $st[$i], $et[$i], $act[$i], $cls[$i], $hc, $day, $unt[$i], $dt[$i]]);
            }
            $pdo->commit(); redirect(APP_URL . '/admin/jurnal_guru.php?tab=jadwal' , 'success', 'Berhasil ditambahkan.');
        } catch (Exception $ex) { $pdo->rollBack(); redirect(APP_URL . '/admin/jurnal_guru.php?tab=jadwal', 'error', $ex->getMessage()); }
    }

    if ($action == 'edit_schedule') {
        ensure_can('journal_guru', 'update', APP_URL . '/admin/jurnal_guru.php?tab=jadwal');
        $id = $_POST['schedule_id'];
        $hc = (int)($_POST['hours_count'] ?? 1);
        $stmt = $pdo->prepare("UPDATE teacher_schedules SET day=?, start_time=?, end_time=?, activity=?, class_name=?, unit=?, duty_role=?, hours_count=? WHERE id=?");
        $stmt->execute([$_POST['day'], $_POST['start_time'], $_POST['end_time'], $_POST['activity'], $_POST['class_name'], $_POST['unit'], $_POST['duty_role'], $hc, $id]);
        redirect(APP_URL . '/admin/jurnal_guru.php?tab=jadwal', 'success', 'Jadwal diperbarui.');
    }

    if ($action == 'edit_journal') {
        ensure_can('journal_guru', 'update', APP_URL . '/admin/jurnal_guru.php?tab=data');
        $stmt = $pdo->prepare("UPDATE teacher_journals SET activity=?, status=? WHERE id=?");
        $stmt->execute([$_POST['activity'], $_POST['status'], $_POST['journal_id']]);
        redirect(APP_URL . '/admin/jurnal_guru.php?tab=data', 'success', 'Jurnal diperbarui.');
    }

    if ($action == 'delete_journal') {
        ensure_can('journal_guru', 'delete', APP_URL . '/admin/jurnal_guru.php?tab=data');
        $pdo->prepare("DELETE FROM teacher_journals WHERE id=?")->execute([$_POST['journal_id']]);
        redirect(APP_URL . '/admin/jurnal_guru.php?tab=data', 'success', 'Jurnal dihapus.');
    }
}

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>

<div class="space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800">Manajemen Jurnal Guru</h1>
            <p class="text-gray-500 font-medium">Kelola jadwal dan data harian jurnal.</p>
        </div>
        <div class="flex gap-3">
            <?php if ($can_jg_create): ?>
                <button onclick="openModal('modalImport')" class="bg-indigo-600 text-white font-bold py-3 px-6 rounded-2xl shadow-lg shadow-indigo-500/20 active:scale-95 transition-all flex items-center">
                    <i class="fas fa-file-import mr-2"></i> Import CSV
                </button>
                <button onclick="openModal('modalTambahJadwal')" class="bg-blue-600 text-white font-bold py-3 px-6 rounded-2xl shadow-lg shadow-blue-500/20 active:scale-95 transition-all flex items-center">
                    <i class="fas fa-plus mr-2"></i> Tambah Jadwal
                </button>
                <a href="<?= APP_URL ?>/admin/hapus_jadwal_massal.php" class="bg-rose-600 text-white font-bold py-3 px-6 rounded-2xl shadow-lg shadow-rose-500/20 active:scale-95 transition-all flex items-center hover:bg-rose-700">
                    <i class="fas fa-trash-alt mr-2"></i> Hapus Semua
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="flex space-x-1 bg-white p-1 rounded-2xl shadow-sm border border-gray-100 w-fit">
        <a href="?tab=jadwal" class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all <?= $tab=='jadwal' ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">Jadwal</a>
        <a href="?tab=data" class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all <?= $tab=='data' ? 'bg-orange-500 text-white shadow-lg shadow-orange-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">Data Jurnal</a>
        <a href="?tab=rekap" class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all <?= $tab=='rekap' ? 'bg-purple-500 text-white shadow-lg shadow-purple-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">Rekapitulasi</a>
    </div>

    <?php if ($tab == 'jadwal'): ?>
        <?php
        $raw = $pdo->query("SELECT * FROM teacher_schedules ORDER BY teacher_name, start_time")->fetchAll();
        $matrix = [];
        foreach($raw as $s) {
            $m[$s['teacher_name']][$s['start_time'].' - '.$s['end_time']]['days'][$s['day']] = $s;
            $m[$s['teacher_name']][$s['start_time'].' - '.$s['end_time']]['st'] = $s['start_time'];
            $m[$s['teacher_name']][$s['start_time'].' - '.$s['end_time']]['et'] = $s['end_time'];
        }
        ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl border border-gray-100 overflow-hidden mt-4">
             <div class="px-8 py-6 border-b border-gray-100 flex justify-between items-center bg-gray-50/30">
                <h2 class="text-lg font-bold text-gray-800">Matriks Jadwal Guru</h2>
                <input type="text" id="teacherSearch" placeholder="Cari Guru..." class="px-4 py-2 rounded-xl border border-gray-200 text-sm">
             </div>
             <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse" id="tableJadwal">
                    <thead class="bg-gray-50 border-b">
                        <tr>
                            <th class="px-6 py-4 text-[10px] font-black text-gray-400 uppercase tracking-widest sticky left-0 bg-gray-50">Guru</th>
                            <th class="px-6 py-4 text-[10px] font-black text-gray-400 uppercase tracking-widest">Waktu</th>
                            <th class="px-6 py-4 text-[10px] font-black text-gray-400 uppercase tracking-widest text-center">Senin</th>
                            <th class="px-6 py-4 text-[10px] font-black text-gray-400 uppercase tracking-widest text-center">Selasa</th>
                            <th class="px-6 py-4 text-[10px] font-black text-gray-400 uppercase tracking-widest text-center">Rabu</th>
                            <th class="px-6 py-4 text-[10px] font-black text-gray-400 uppercase tracking-widest text-center">Kamis</th>
                            <th class="px-6 py-4 text-[10px] font-black text-gray-400 uppercase tracking-widest text-center">Jumat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if(empty($m)): ?><tr><td colspan="7" class="p-10 text-center text-gray-400">Belum ada data.</td></tr><?php else: ?>
                        <?php foreach($m as $teacher => $slots): $first=true; ?>
                            <?php foreach($slots as $time => $data): ?>
                            <tr class="hover:bg-gray-50 group border-b border-gray-50" data-teacher="<?= strtolower($teacher) ?>">
                                <?php if($first): ?><td rowspan="<?= count($slots) ?>" class="px-6 py-4 sticky left-0 bg-white group-hover:bg-gray-50 font-bold text-gray-700 text-sm align-top border-r"><?= $teacher ?></td><?php endif; ?>
                                <td class="px-6 py-4 text-[11px] font-bold text-gray-500 whitespace-nowrap"><?= $time ?></td>
                                <?php foreach(['Senin','Selasa','Rabu','Kamis','Jumat'] as $day): ?>
                                <td class="p-1 min-w-[140px] align-top">
                                    <?php if(isset($data['days'][$day])): $s=$data['days'][$day]; $role=strtolower($s['duty_role']); ?>
                                    <div class="p-2 rounded-xl border <?= (strpos($role,'pic')!==false)?'bg-emerald-50 border-emerald-100':'bg-orange-50 border-orange-100' ?> group/card relative">
                                        <div class="flex justify-between items-start mb-1">
                                            <div class="text-[9px] font-black text-gray-800"><?= $s['class_name'] ?></div>
                                            <div class="text-[8px] font-black text-gray-400"><?= $s['hours_count'] ?> JP</div>
                                        </div>
                                        <div class="text-[9px] font-medium leading-tight line-clamp-2 mb-1"><?= $s['activity'] ?></div>
                                        <div class="text-[7px] font-black uppercase <?= (strpos($role,'pic')!==false)?'text-emerald-500':'text-orange-500' ?>"><?= $s['duty_role'] ?></div>
                                        <div class="flex justify-end gap-1 mt-2 opacity-0 group-hover/card:opacity-100 transition-all">
                                            <button onclick="openEditSchedule(<?= htmlspecialchars(json_encode($s)) ?>)" class="w-5 h-5 bg-white rounded shadow-sm text-blue-500 text-[8px] flex items-center justify-center"><i class="fas fa-edit"></i></button>
                                            <button onclick="confirmDelete(<?= $s['id'] ?>)" class="w-5 h-5 bg-white rounded shadow-sm text-red-500 text-[8px] flex items-center justify-center"><i class="fas fa-trash"></i></button>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </td>
                                <?php endforeach; ?>
                            </tr>
                            <?php $first=false; endforeach; ?>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
             </div>
        </div>
        <script>
            document.getElementById('teacherSearch').onkeyup = function() {
                let v = this.value.toLowerCase();
                document.querySelectorAll('#tableJadwal tbody tr').forEach(r => {
                    r.style.display = r.dataset.teacher.includes(v) ? '' : 'none';
                });
            }
        </script>    <?php elseif ($tab == 'data'): ?>
        <?php
        $search = $_GET['search'] ?? '';
        $stmt = $pdo->prepare("SELECT tj.*, e.full_name FROM teacher_journals tj JOIN employees e ON tj.employee_id = e.id WHERE (e.full_name LIKE ? OR tj.class_name LIKE ? OR tj.activity LIKE ?) ORDER BY tj.journal_date DESC LIMIT 500");
        $stmt->execute(["%$search%", "%$search%", "%$search%"]);
        $journals = $stmt->fetchAll();
        ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl border border-gray-100 overflow-hidden">
             <div class="px-8 py-6 border-b border-gray-100 flex justify-between items-center">
                <h2 class="text-lg font-bold text-gray-800">Riwayat Jurnal</h2>
                <form action="" method="GET" class="flex gap-2">
                    <input type="hidden" name="tab" value="data">
                    <input type="text" name="search" value="<?= $search ?>" placeholder="Cari data..." class="px-4 py-2 rounded-xl border text-sm">
                    <button class="bg-gray-800 text-white px-4 py-2 rounded-xl text-sm font-bold">Cari</button>
                </form>
             </div>
             <table class="w-full text-left">
                <thead class="bg-gray-50 border-b text-[10px] text-gray-400 font-black uppercase">
                    <tr>
                        <th class="px-8 py-4">Tanggal</th>
                        <th class="px-8 py-4">Guru</th>
                        <th class="px-8 py-4">Kelas</th>
                        <th class="px-8 py-4">Aktivitas</th>
                        <th class="px-8 py-4">Status</th>
                        <th class="px-8 py-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php if(empty($journals)): ?><tr><td colspan="6" class="p-10 text-center text-gray-400">Data tidak ditemukan.</td></tr><?php endif; ?>
                    <?php foreach($journals as $j): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-8 py-4 text-sm font-bold text-gray-700"><?= date('d/m/Y', strtotime($j['journal_date'])) ?></td>
                        <td class="px-8 py-4 text-sm font-bold text-gray-800"><?= $j['full_name'] ?></td>
                        <td class="px-8 py-4 text-sm font-bold text-gray-500"><?= $j['class_name'] ?></td>
                        <td class="px-8 py-4 text-sm text-gray-600"><?= $j['activity'] ?></td>
                        <td class="px-8 py-4">
                            <span class="px-3 py-1 rounded-lg text-[10px] font-black <?= $j['status']=='Submitted' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' ?>">
                                <?= $j['status'] ?>
                            </span>
                        </td>
                        <td class="px-8 py-4 text-center">
                            <button onclick='openEditJournal(<?= json_encode($j) ?>)' class="text-blue-500 hover:text-blue-700"><i class="fas fa-edit"></i></button>
                            <form action="" method="POST" class="inline" onsubmit="return confirm('Hapus jurnal ini?')">
                                <input type="hidden" name="action" value="delete_journal">
                                <input type="hidden" name="journal_id" value="<?= $j['id'] ?>">
                                <button class="text-red-500 hover:text-red-700 ml-2"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
             </table>
        </div>    <?php elseif ($tab == 'rekap'): ?>
        <?php
        $start = $_GET['start'] ?? get_setting('journal_start_date', date('Y-m-01'));
        $end = $_GET['end'] ?? get_setting('journal_end_date', date('Y-m-t'));
        $jenjang = $_GET['jenjang'] ?? '';
        
        $sql = "SELECT 
                    e.full_name, 
                    COALESCE(stats.pic, 0) as pic,
                    COALESCE(stats.mengganti, 0) as mengganti,
                    COALESCE(stats.mendampingi, 0) as mendampingi,
                    COALESCE(stats.off, 0) as off
                FROM employees e
                LEFT JOIN (
                    SELECT 
                        tj.employee_id,
                        SUM(CASE WHEN tj.status = 'Submitted' AND LOWER(tj.duty_role_label) LIKE '%pic%' THEN COALESCE(ts.hours_count, 1) ELSE 0 END) as pic,
                        SUM(CASE WHEN tj.status = 'Submitted' AND (LOWER(tj.duty_role_label) LIKE '%ganti%' OR LOWER(tj.duty_role_label) LIKE '%sub%') THEN COALESCE(ts.hours_count, 1) ELSE 0 END) as mengganti,
                        SUM(CASE WHEN tj.status = 'Submitted' AND LOWER(tj.duty_role_label) LIKE '%mendampingi%' THEN COALESCE(ts.hours_count, 1) ELSE 0 END) as mendampingi,
                        SUM(CASE WHEN tj.status = 'Off' THEN COALESCE(ts.hours_count, 1) ELSE 0 END) as off
                    FROM teacher_journals tj
                    LEFT JOIN teacher_schedules ts ON tj.schedule_id = ts.id
                    WHERE tj.journal_date BETWEEN ? AND ?
                    GROUP BY tj.employee_id
                ) stats ON e.id = stats.employee_id
                WHERE e.employment_type = 'Guru'";
                
        $params = [$start, $end];
        if (!empty($jenjang)) {
            $sql .= " AND e.employment_unit = ?";
            $params[] = $jenjang;
        }
        $sql .= " ORDER BY e.full_name ASC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rekap = $stmt->fetchAll();
        ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl border border-gray-100 overflow-hidden">
             <div class="px-8 py-6 border-b border-gray-100 flex flex-col md:flex-row justify-between items-center gap-4 bg-gray-50/30">
                <h2 class="text-lg font-bold text-gray-800">Rekapitulasi Kinerja Jurnal</h2>
                <div class="flex flex-col md:flex-row gap-4 items-center">
                    <div class="relative">
                        <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="text" id="rekapSearch" placeholder="Cari Nama Guru..." class="pl-10 pr-4 py-2 rounded-xl border border-gray-200 text-sm focus:ring-2 focus:ring-blue-500/20 outline-none w-64 transition-all bg-white">
                    </div>
                    <form class="flex gap-2">
                        <input type="hidden" name="tab" value="rekap">
                        <select name="jenjang" class="px-4 py-2 rounded-xl border text-sm font-bold focus:ring-2 focus:ring-purple-500/20 outline-none bg-white">
                            <option value="">Semua Jenjang</option>
                            <option value="PAUD" <?= $jenjang == 'PAUD' ? 'selected' : '' ?>>PAUD</option>
                            <option value="TK" <?= $jenjang == 'TK' ? 'selected' : '' ?>>TK</option>
                            <option value="SD" <?= $jenjang == 'SD' ? 'selected' : '' ?>>SD</option>
                            <option value="SMP" <?= $jenjang == 'SMP' ? 'selected' : '' ?>>SMP</option>
                            <option value="SMA" <?= $jenjang == 'SMA' ? 'selected' : '' ?>>SMA</option>
                            <option value="SMK" <?= $jenjang == 'SMK' ? 'selected' : '' ?>>SMK</option>
                        </select>
                        <input type="date" name="start" value="<?= $start ?>" class="px-4 py-2 rounded-xl border text-sm font-bold focus:ring-2 focus:ring-purple-500/20 outline-none">
                        <input type="date" name="end" value="<?= $end ?>" class="px-4 py-2 rounded-xl border text-sm font-bold focus:ring-2 focus:ring-purple-500/20 outline-none">
                        <button type="submit" class="bg-purple-600 text-white px-6 py-2 rounded-xl text-sm font-bold shadow-lg shadow-purple-600/20 hover:bg-purple-700 transition-all">Filter</button>
                        <a href="cetak_rekap_jurnal.php?start=<?= $start ?>&end=<?= $end ?>&jenjang=<?= urlencode($jenjang) ?>" target="_blank" class="bg-rose-600 text-white px-6 py-2 rounded-xl text-sm font-bold shadow-lg shadow-rose-600/20 hover:bg-rose-700 transition-all flex items-center">
                            <i class="fas fa-file-pdf mr-2"></i> Cetak
                        </a>
                    </form>
                </div>
             </div>
             <div class="overflow-x-auto">
                <table class="w-full text-left" id="rekapTable">
                    <thead class="bg-gray-50 border-b text-[10px] text-gray-400 font-black uppercase tracking-widest">
                        <tr>
                            <th class="px-8 py-5">Nama Guru</th>
                            <th class="px-8 py-5 text-center">PIC</th>
                            <th class="px-8 py-5 text-center">Mengganti</th>
                            <th class="px-8 py-5 text-center">Mendampingi</th>
                            <th class="px-8 py-5 text-center">OFF</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($rekap)): ?>
                            <tr><td colspan="5" class="p-10 text-center text-gray-400 font-medium">Data tidak ditemukan untuk periode ini.</td></tr>
                        <?php endif; ?>
                        <?php foreach($rekap as $r): ?>
                        <tr class="hover:bg-gray-50 group transition-colors">
                            <td class="px-8 py-4">
                                <div class="teacher-name font-bold text-sm text-gray-800 group-hover:text-blue-600 transition-colors"><?= $r['full_name'] ?></div>
                            </td>
                            <td class="px-8 py-4 text-center">
                                <span class="px-4 py-1.5 rounded-full <?= $r['pic'] > 0 ? 'bg-blue-50 text-blue-600' : 'bg-gray-50 text-gray-300' ?> font-black text-xs min-w-[40px] inline-block border border-blue-100/50">
                                    <?= $r['pic'] ?>
                                </span>
                            </td>
                            <td class="px-8 py-4 text-center">
                                <span class="px-4 py-1.5 rounded-full <?= $r['mengganti'] > 0 ? 'bg-orange-50 text-orange-600' : 'bg-gray-50 text-gray-300' ?> font-black text-xs min-w-[40px] inline-block border border-orange-100/50">
                                    <?= $r['mengganti'] ?>
                                </span>
                            </td>
                            <td class="px-8 py-4 text-center">
                                <span class="px-4 py-1.5 rounded-full <?= $r['mendampingi'] > 0 ? 'bg-violet-50 text-violet-600' : 'bg-gray-50 text-gray-300' ?> font-black text-xs min-w-[40px] inline-block border border-violet-100/50">
                                    <?= $r['mendampingi'] ?>
                                </span>
                            </td>
                            <td class="px-8 py-4 text-center">
                                <span class="px-4 py-1.5 rounded-full <?= $r['off'] > 0 ? 'bg-red-50 text-red-600' : 'bg-gray-50 text-gray-300' ?> font-black text-xs min-w-[40px] inline-block border border-red-100/50">
                                    <?= $r['off'] ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
             </div>
        </div>
    <?php endif; ?>
</div><!-- MODAL TAMBAH JADWAL -->
<div id="modalTambahJadwal" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" onclick="closeModal('modalTambahJadwal')"></div>
        <div class="relative bg-white rounded-[2.5rem] w-full max-w-5xl p-10 shadow-2xl animate-scale-up">
            <h3 class="text-2xl font-black text-gray-800 mb-8 flex items-center gap-3 tracking-tight"><i class="fas fa-plus-circle text-blue-600"></i> Buat Jadwal Baru</h3>
            <form action="" method="POST">
                <input type="hidden" name="action" value="add_schedule">
                <div class="grid grid-cols-2 gap-6 mb-8">
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Pilih Guru</label>
                        <select name="employee_id" id="select-guru-global" required class="w-full">
                            <option value="">-- Cari Nama Guru --</option>
                            <?php $emps = $pdo->query("SELECT id, full_name FROM employees WHERE employment_type='Guru' ORDER BY full_name")->fetchAll(); ?>
                            <?php foreach($emps as $e): ?><option value="<?= $e['id'] ?>"><?= $e['full_name'] ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-black text-gray-400 uppercase mb-2">Hari</label>
                        <select name="day" required class="w-full px-4 py-3 rounded-xl border font-bold">
                            <?php foreach(['Senin','Selasa','Rabu','Kamis','Jumat'] as $d): ?><option value="<?= $d ?>"><?= $d ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div id="schedule-rows" class="space-y-4 max-h-[400px] overflow-y-auto p-2">
                    <div class="schedule-row relative p-6 bg-gray-50/50 rounded-2xl border border-gray-100 grid grid-cols-12 gap-4">
                        <div class="col-span-3">
                            <label class="block text-[10px] font-black text-gray-400 mb-2">WAKTU (MULAI - SELESAI)</label>
                            <div class="flex gap-1">
                                <input type="time" name="start_time[]" required class="w-full p-2 rounded-lg border text-xs">
                                <input type="time" name="end_time[]" required class="w-full p-2 rounded-lg border text-xs">
                            </div>
                        </div>
                        <div class="col-span-3">
                            <label class="block text-[10px] font-black text-gray-400 mb-2">KELAS</label>
                            <select name="class_name[]" required class="select-kelas-row w-full">
                                <option value="">-- Kelas --</option>
                                <?php foreach($class_options as $co): ?><option value="<?= $co ?>"><?= $co ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="block text-[10px] font-black text-gray-400 mb-2">UNIT</label>
                            <select name="unit[]" required class="w-full p-2 rounded-lg border text-xs font-bold">
                                <option value="PAUD">PAUD</option><option value="SD">SD</option><option value="SMP">SMP</option><option value="SMA">SMA</option>
                            </select>
                        </div>
                        <div class="col-span-4">
                            <label class="block text-[10px] font-black text-gray-400 mb-2">MAPEL / AKTIVITAS</label>
                            <div class="flex gap-2">
                                <input type="text" name="activity[]" required class="w-full p-2 rounded-lg border text-xs" placeholder="Contoh: Matematika">
                                <input type="number" name="hours_count_row[]" value="1" min="1" max="10" step="1" required class="w-12 p-2 rounded-lg border text-xs font-bold text-center">
                                <select name="duty_role[]" required class="w-32 p-2 rounded-lg border text-[10px] font-bold"><option value="PIC">PIC</option><option value="Mendampingi">Mendampingi</option></select>
                            </div>
                        </div>
                        <button type="button" onclick="removeRow(this)" class="absolute -top-2 -right-2 w-6 h-6 bg-rose-500 text-white rounded-full flex items-center justify-center text-[10px] shadow-lg"><i class="fas fa-times"></i></button>
                    </div>
                </div>

                <div class="mt-6 flex justify-between items-center border-t pt-6">
                    <button type="button" onclick="addScheduleRow()" class="px-6 py-3 bg-blue-50 text-blue-600 rounded-xl text-xs font-black uppercase"><i class="fas fa-plus mr-2"></i> Tambah Baris</button>
                    <div class="flex gap-3">
                        <button type="button" onclick="closeModal('modalTambahJadwal')" class="px-6 py-3 text-gray-400 font-bold">Batal</button>
                        <button type="submit" class="px-10 py-3 bg-blue-500 text-white rounded-xl font-bold shadow-xl shadow-blue-500/20">Simpan Jadwal</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL EDIT JADWAL -->
<div id="modalEditJadwal" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" onclick="closeModal('modalEditJadwal')"></div>
        <div class="relative bg-white rounded-[2.5rem] w-full max-w-lg p-8 shadow-2xl animate-scale-up">
            <h3 class="text-xl font-bold text-gray-800 mb-6 font-black tracking-tight">Edit Jadwal</h3>
            <form action="" method="POST">
                <input type="hidden" name="action" value="edit_schedule">
                <input type="hidden" name="schedule_id" id="edit_id">
                <div class="space-y-4">
                    <input type="text" id="edit_name" disabled class="w-full px-4 py-3 rounded-xl bg-gray-50 border text-gray-500 font-bold">
                    <div class="grid grid-cols-2 gap-4">
                        <select name="day" id="edit_day" class="w-full px-4 py-3 rounded-xl border font-bold">
                            <?php foreach(['Senin','Selasa','Rabu','Kamis','Jumat'] as $d): ?><option value="<?= $d ?>"><?= $d ?></option><?php endforeach; ?>
                        </select>
                        <div class="flex gap-2">
                            <input type="time" name="start_time" id="edit_st" class="w-full px-4 py-3 rounded-xl border">
                            <input type="time" name="end_time" id="edit_et" class="w-full px-4 py-3 rounded-xl border">
                        </div>
                    </div>
                    <input type="text" name="activity" id="edit_act" class="w-full px-4 py-3 rounded-xl border font-bold">
                    <div class="grid grid-cols-4 gap-4">
                        <input type="text" name="class_name" id="edit_cls" class="w-full px-4 py-3 rounded-xl border col-span-1">
                        <select name="unit" id="edit_unt" class="w-full px-4 py-3 rounded-xl border col-span-1">
                            <option value="PAUD">PAUD</option><option value="SD">SD</option><option value="SMP">SMP</option><option value="SMA">SMA</option>
                        </select>
                        <select name="duty_role" id="edit_role" class="w-full px-4 py-3 rounded-xl border col-span-1">
                            <option value="PIC">PIC</option><option value="Mendampingi">Mendampingi</option>
                        </select>
                        <input type="number" name="hours_count" id="edit_hc" class="w-full px-4 py-3 rounded-xl border col-span-1 font-bold text-center">
                    </div>
                </div>
                <div class="flex justify-end gap-3 mt-8 pt-6 border-t">
                    <button type="button" onclick="closeModal('modalEditJadwal')" class="px-6 py-3 text-gray-400">Batal</button>
                    <button type="submit" class="px-8 py-3 bg-blue-500 text-white rounded-xl font-bold">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL EDIT JURNAL -->
<div id="modalEditJournal" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" onclick="closeModal('modalEditJournal')"></div>
        <div class="relative bg-white rounded-[2.5rem] w-full max-w-lg p-8 shadow-2xl animate-scale-up">
            <h3 class="text-xl font-bold text-gray-800 mb-6 font-black tracking-tight">Edit Log Jurnal</h3>
            <form action="" method="POST">
                <input type="hidden" name="action" value="edit_journal">
                <input type="hidden" name="journal_id" id="j_id">
                <div id="j_info" class="mb-4"></div>
                <textarea name="activity" id="j_act" rows="4" class="w-full px-4 py-3 rounded-xl border mb-4"></textarea>
                <select name="status" id="j_status" class="w-full px-4 py-3 rounded-xl border font-bold">
                    <option value="Submitted">Submitted</option><option value="Off">Off</option>
                </select>
                <div class="flex justify-end gap-3 mt-8 pt-6 border-t">
                    <button type="button" onclick="closeModal('modalEditJournal')" class="px-6 py-3 text-gray-400">Batal</button>
                    <button type="submit" class="px-8 py-3 bg-orange-500 text-white rounded-xl font-bold">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL IMPORT -->
<div id="modalImport" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" onclick="closeModal('modalImport')"></div>

        <!-- Centered Card Design -->
        <div class="relative bg-white rounded-[2.5rem] w-full max-w-lg p-10 shadow-2xl animate-scale-up text-center">
            <!-- Icon -->
            <div class="w-24 h-24 rounded-[2rem] bg-emerald-50 text-emerald-500 flex items-center justify-center text-4xl mx-auto mb-6 shadow-sm">
                <i class="fas fa-file-csv"></i>
            </div>

            <!-- Text -->
            <h3 class="text-2xl font-black text-gray-800 mb-3 tracking-tight">Import Jadwal Guru</h3>
            <p class="text-gray-400 font-medium text-sm leading-relaxed mb-8 px-4">
                Pilih file CSV dengan format <b>ID_PEGAWAI, NAMA, JAM, KEGIATAN, KELAS, JML_JAM, HARI, UNIT, TUGAS</b>.
            </p>

            <form action="" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="import_schedule" value="1">
                <!-- File Input (Dashed Box) -->
                <div class="mb-4">
                    <label class="flex flex-col items-center justify-center w-full h-32 border-2 border-dashed border-gray-200 rounded-3xl cursor-pointer hover:bg-emerald-50/30 hover:border-emerald-300 transition-all group relative overflow-hidden">
                        <div class="flex flex-col items-center justify-center pt-5 pb-6 relative z-10">
                            <i class="fas fa-cloud-upload-alt text-2xl text-gray-300 group-hover:text-emerald-500 mb-3 transition-colors transform group-hover:scale-110 duration-300"></i>
                            <p class="text-sm text-gray-400 font-bold group-hover:text-emerald-600 transition-colors">Pilih File CSV</p>
                        </div>
                        <input type="file" name="file_csv" accept=".csv" required class="hidden" onchange="updateImportFileName(this)">
                    </label>
                    <p id="importFileName" class="text-xs text-emerald-600 font-bold mt-3 min-h-[1.25rem]"></p>
                </div>

                <!-- Download Template -->
                <a href="download_template_jadwal.php" class="inline-flex items-center text-blue-500 font-bold text-xs hover:text-blue-600 mb-10 transition-colors bg-blue-50/50 px-4 py-2 rounded-full border border-blue-100/50 hover:bg-blue-50">
                    <i class="fas fa-download mr-2"></i> Download Template CSV
                </a>

                <!-- Buttons -->
                <div class="flex justify-center gap-4 border-t border-gray-100 pt-8">
                    <button type="button" onclick="closeModal('modalImport')" class="px-8 py-4 rounded-2xl font-bold text-gray-400 hover:text-gray-600 hover:bg-gray-50 transition-all text-xs uppercase tracking-wider">
                        Batal
                    </button>
                    <button type="submit" class="px-10 py-4 rounded-2xl bg-emerald-500 text-white font-bold shadow-xl shadow-emerald-500/20 hover:bg-emerald-600 transition-all transform active:scale-95 text-xs uppercase tracking-wider">
                        Proses Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL DELETE -->
<div id="modalDelete" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" onclick="closeModal('modalDelete')"></div>
        <div class="relative bg-white rounded-[2.5rem] p-8 max-w-sm w-full text-center shadow-2xl animate-scale-up">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-2xl flex items-center justify-center text-2xl mx-auto mb-4"><i class="fas fa-trash"></i></div>
            <h4 class="text-lg font-bold mb-2 font-black tracking-tight text-gray-800">Hapus Jadwal?</h4>
            <p class="text-sm text-gray-500 mb-8 font-medium">Data yang dihapus tidak bisa dikembalikan.</p>
            <div class="flex gap-3">
                <button type="button" onclick="closeModal('modalDelete')" class="flex-1 py-3 text-gray-400 font-bold uppercase text-xs">Batal</button>
                <a id="btnDelCon" href="#" class="flex-1 py-3 bg-red-500 text-white rounded-xl font-bold uppercase text-xs shadow-lg shadow-red-500/20 active:scale-95 transition-all text-center">Hapus</a>
            </div>
        </div>
    </div>
</div><script>
    function openModal(id) {
        const m = document.getElementById(id);
        if (m) {
            m.classList.remove('hidden');
            m.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }
    }

    function closeModal(id) {
        const m = document.getElementById(id);
        if (m) {
            m.classList.add('hidden');
            m.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }
    }

    function initTS(el) { if(typeof TomSelect!=='undefined') new TomSelect(el, {create:true}); }
    document.addEventListener('DOMContentLoaded', function() {
        // Move modals to body to ensure proper centering relative to viewport
        ['modalImport', 'modalTambahJadwal', 'modalEditJadwal', 'modalEditJournal', 'modalDelete'].forEach(id => {
            const m = document.getElementById(id);
            if(m) document.body.appendChild(m);
        });

        if(typeof TomSelect!=='undefined') {
            const sg = document.getElementById('select-guru-global');
            if(sg) new TomSelect(sg, {sortField:'text'});
            document.querySelectorAll('.select-kelas-row').forEach(el => initTS(el));
        }
    });

    function addScheduleRow() {
        const c = document.getElementById('schedule-rows');
        const r = c.querySelector('.schedule-row').cloneNode(true);
        r.querySelectorAll('input').forEach(i => i.value = '');
        r.querySelectorAll('.ts-wrapper').forEach(w => w.remove());
        const s = r.querySelector('.select-kelas-row');
        if(s) { s.classList.remove('tomselected','ts-hidden-visually'); s.style.display=''; initTS(s); }
        c.appendChild(r);
    }
    function removeRow(b) { if(document.querySelectorAll('.schedule-row').length > 1) b.closest('.schedule-row').remove(); }
    
    function openEditSchedule(d) {
        document.getElementById('edit_id').value = d.id;
        document.getElementById('edit_name').value = d.teacher_name;
        document.getElementById('edit_day').value = d.day;
        document.getElementById('edit_st').value = d.start_time;
        document.getElementById('edit_et').value = d.end_time;
        document.getElementById('edit_act').value = d.activity;
        document.getElementById('edit_cls').value = d.class_name;
        document.getElementById('edit_unt').value = d.unit;
        document.getElementById('edit_role').value = d.duty_role;
        document.getElementById('edit_hc').value = d.hours_count;
        openModal('modalEditJadwal');
    }

    function openEditJournal(d) {
        document.getElementById('j_id').value = d.id;
        document.getElementById('j_act').value = d.activity;
        document.getElementById('j_status').value = d.status;
        document.getElementById('j_info').innerHTML = `<div class='p-3 bg-gray-50 rounded-xl text-xs font-bold'>Guru: ${d.full_name}<br>Kelas: ${d.class_name}</div>`;
        openModal('modalEditJournal');
    }

    function confirmDelete(id) {
        document.getElementById('btnDelCon').href = '?delete_schedule=' + id;
        openModal('modalDelete');
    }

    function updateImportFileName(input) {
        const display = document.getElementById('importFileName');
        if (input.files && input.files[0]) {
            display.textContent = input.files[0].name;
            display.classList.remove('text-gray-400');
            display.classList.add('text-emerald-600');
        } else {
            display.textContent = '';
        }
    }

    // Live search for Rekapitulasi
    const rs = document.getElementById('rekapSearch');
    if(rs) {
        rs.addEventListener('keyup', function() {
            let v = this.value.toLowerCase();
            document.querySelectorAll('#rekapTable tbody tr').forEach(row => {
                let name = row.querySelector('.teacher-name');
                if(name) row.style.display = name.textContent.toLowerCase().includes(v) ? '' : 'none';
            });
        });
    }
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>