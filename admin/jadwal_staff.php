<?php
$page_title = 'Jadwal Staff';
$active_menu = 'jadwal_staff';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(array_values(array_unique(array_merge(admin_panel_roles(), ['Waka Kurikulum']))));

// Ensure table exists
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS staff_schedules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            schedule_code VARCHAR(50),
            employee_id INT NOT NULL,
            staff_name VARCHAR(255),
            start_time TIME,
            end_time TIME,
            activity VARCHAR(255),
            class_name VARCHAR(100),
            hours_count INT DEFAULT 1,
            day VARCHAR(20),
            unit VARCHAR(100),
            duty_role VARCHAR(100),
            status ENUM('Pending','Approved','Rejected') DEFAULT 'Pending',
            approved_by INT NULL,
            approved_at DATETIME NULL,
            reject_reason TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_staff_emp (employee_id),
            INDEX idx_staff_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (Exception $e) { /* already exists */ }

// --- API HANDLER UNTUK MODAL DETAIL PERIODE ---
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_period_schedules') {
    $period_id = (int)$_GET['period_id'];
    $stmt = $pdo->prepare("SELECT day, start_time, end_time, activity, class_name, unit, hours_count, duty_role FROM staff_schedules WHERE period_id = ? ORDER BY FIELD(day, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'), start_time ASC");
    $stmt->execute([$period_id]);
    $schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $schedules]);
    exit;
}

// --- HANDLERS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'approve_schedule') {
        $id = (int)($_POST['schedule_id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE staff_schedules SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE id = ? AND status = 'Pending'");
            $stmt->execute([$_SESSION['user_id'], $id]);
            redirect(APP_URL . '/admin/jadwal_staff.php?tab=' . ($_POST['tab'] ?? 'pending'), 'success', 'Jadwal berhasil disetujui.');
        }
    }

    if ($action === 'reject_schedule') {
        $id = (int)($_POST['schedule_id'] ?? 0);
        $reason = trim($_POST['reject_reason'] ?? '');
        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE staff_schedules SET status = 'Rejected', approved_by = ?, approved_at = NOW(), reject_reason = ? WHERE id = ? AND status = 'Pending'");
            $stmt->execute([$_SESSION['user_id'], $reason, $id]);
            redirect(APP_URL . '/admin/jadwal_staff.php?tab=' . ($_POST['tab'] ?? 'pending'), 'success', 'Jadwal ditolak.');
        }
    }

    if ($action === 'bulk_approve') {
        $ids = $_POST['schedule_ids'] ?? [];
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $params = array_merge([$_SESSION['user_id']], $ids);
            $stmt = $pdo->prepare("UPDATE staff_schedules SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE id IN ($placeholders) AND status = 'Pending'");
            $stmt->execute($params);
            redirect(APP_URL . '/admin/jadwal_staff.php?tab=pending', 'success', count($ids) . ' jadwal disetujui.');
        }
    }

    if ($action === 'delete_schedule') {
        $id = (int)($_POST['schedule_id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare("DELETE FROM staff_schedules WHERE id = ?");
            $stmt->execute([$id]);
            redirect(APP_URL . '/admin/jadwal_staff.php?tab=' . ($_POST['tab'] ?? 'approved'), 'success', 'Jadwal dihapus.');
        }
    }

    if ($action === 'approve_period') {
        $period_id = (int)($_POST['period_id'] ?? 0);
        if ($period_id > 0) {
            $pdo->beginTransaction();
            try {
                // Approve the period
                $stmt = $pdo->prepare("UPDATE staff_schedule_periods SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE id = ?");
                $stmt->execute([$_SESSION['user_id'], $period_id]);
                
                // Approve all pending schedules in this period
                $stmt2 = $pdo->prepare("UPDATE staff_schedules SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE period_id = ? AND status = 'Pending'");
                $stmt2->execute([$_SESSION['user_id'], $period_id]);
                
                $pdo->commit();
                redirect(APP_URL . '/admin/jadwal_staff.php?tab=periods', 'success', 'Periode dan jadwal didalamnya berhasil disetujui.');
            } catch (Exception $e) {
                $pdo->rollBack();
                file_put_contents(dirname(__DIR__) . '/error_log.txt', date('Y-m-d H:i:s') . ' approve_period: ' . $e->getMessage() . "\n", FILE_APPEND);
                redirect(APP_URL . '/admin/jadwal_staff.php?tab=periods', 'error', 'Gagal menyetujui periode: ' . $e->getMessage());
            }
        }
    }

    if ($action === 'reject_period') {
        $period_id = (int)($_POST['period_id'] ?? 0);
        $reason = trim($_POST['reject_reason'] ?? '');
        if ($period_id > 0) {
            $pdo->beginTransaction();
            try {
                // Reject the period
                $stmt = $pdo->prepare("UPDATE staff_schedule_periods SET status = 'Rejected', approved_by = ?, approved_at = NOW() WHERE id = ?");
                $stmt->execute([$_SESSION['user_id'], $period_id]);
                
                // Reject all pending schedules in this period
                $stmt2 = $pdo->prepare("UPDATE staff_schedules SET status = 'Rejected', approved_by = ?, approved_at = NOW(), reject_reason = ? WHERE period_id = ? AND status = 'Pending'");
                $stmt2->execute([$_SESSION['user_id'], $reason, $period_id]);
                
                $pdo->commit();
                redirect(APP_URL . '/admin/jadwal_staff.php?tab=periods', 'success', 'Periode ditolak.');
            } catch (Exception $e) {
                $pdo->rollBack();
                redirect(APP_URL . '/admin/jadwal_staff.php?tab=periods', 'error', 'Gagal menolak periode.');
            }
        }
    }
}

$tab = $_GET['tab'] ?? 'pending';

// Fetch data based on tab
$schedules = [];
if ($tab === 'pending') {
    $schedules = $pdo->query("SELECT ss.*, e.full_name, e.position 
        FROM staff_schedules ss 
        LEFT JOIN employees e ON ss.employee_id = e.id 
        WHERE ss.status = 'Pending' 
        ORDER BY ss.created_at DESC")->fetchAll();
} elseif ($tab === 'approved') {
    $schedules = $pdo->query("SELECT ss.*, e.full_name, e.position, u.nama_lengkap as approver_name
        FROM staff_schedules ss 
        LEFT JOIN employees e ON ss.employee_id = e.id 
        LEFT JOIN users u ON ss.approved_by = u.id
        WHERE ss.status = 'Approved' 
        ORDER BY ss.staff_name, FIELD(ss.day, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'), ss.start_time")->fetchAll();
} elseif ($tab === 'rejected') {
    $schedules = $pdo->query("SELECT ss.*, e.full_name, e.position, u.nama_lengkap as approver_name
        FROM staff_schedules ss 
        LEFT JOIN employees e ON ss.employee_id = e.id 
        LEFT JOIN users u ON ss.approved_by = u.id
        WHERE ss.status = 'Rejected' 
        ORDER BY ss.approved_at DESC")->fetchAll();
}

// Fetch periods if tab is periods
$periods = [];
if ($tab === 'periods') {
    $periods = $pdo->query("SELECT sp.*, e.full_name, e.position, 
        (SELECT COUNT(*) FROM staff_schedules WHERE period_id = sp.id) as total_schedules 
        FROM staff_schedule_periods sp 
        LEFT JOIN employees e ON sp.employee_id = e.id 
        WHERE sp.status = 'Pending' 
        ORDER BY sp.created_at DESC")->fetchAll();
}

// Counts
$count_pending = $pdo->query("SELECT COUNT(*) FROM staff_schedules WHERE status = 'Pending'")->fetchColumn();
$count_approved = $pdo->query("SELECT COUNT(*) FROM staff_schedules WHERE status = 'Approved'")->fetchColumn();
$count_rejected = $pdo->query("SELECT COUNT(*) FROM staff_schedules WHERE status = 'Rejected'")->fetchColumn();

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800">Jadwal Staff</h1>
            <p class="text-gray-500 font-medium">Kelola pengajuan jadwal dari staff.</p>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex space-x-1 bg-white p-1 rounded-2xl shadow-sm border border-gray-100 w-fit flex-wrap">
        <a href="?tab=pending" class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all <?= $tab=='pending' ? 'bg-amber-500 text-white shadow-lg shadow-amber-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
            Schedules Menunggu <span class="ml-1 px-2 py-0.5 rounded-full bg-white/20 text-xs font-black"><?= $count_pending ?></span>
        </a>
        <a href="?tab=periods" class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all <?= $tab=='periods' ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
            Periode Jadwal
        </a>
        <a href="?tab=approved" class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all <?= $tab=='approved' ? 'bg-emerald-500 text-white shadow-lg shadow-emerald-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
            Disetujui <span class="ml-1 px-2 py-0.5 rounded-full bg-white/20 text-xs font-black"><?= $count_approved ?></span>
        </a>
        <a href="?tab=rejected" class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all <?= $tab=='rejected' ? 'bg-red-500 text-white shadow-lg shadow-red-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
            Ditolak <span class="ml-1 px-2 py-0.5 rounded-full bg-white/20 text-xs font-black"><?= $count_rejected ?></span>
        </a>
    </div>

    <?php if ($tab === 'pending'): ?>
    <!-- PENDING TAB -->
    <div class="bg-white rounded-[2.5rem] shadow-xl border border-gray-100 overflow-hidden">
        <div class="px-8 py-6 border-b border-gray-100 flex justify-between items-center bg-amber-50/30">
            <h2 class="text-lg font-bold text-gray-800"><i class="fas fa-clock text-amber-500 mr-2"></i> Pengajuan Menunggu Persetujuan</h2>
            <?php if (count($schedules) > 0): ?>
            <form method="POST" id="formBulkApprove">
                <input type="hidden" name="action" value="bulk_approve">
                <button type="submit" onclick="return confirmBulkApprove()" class="bg-emerald-600 text-white font-bold py-2.5 px-6 rounded-xl shadow-lg shadow-emerald-500/20 active:scale-95 transition-all text-sm">
                    <i class="fas fa-check-double mr-2"></i> Approve Semua Terpilih
                </button>
            </form>
            <?php endif; ?>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-gray-50 border-b text-[10px] text-gray-400 font-black uppercase tracking-widest">
                    <tr>
                        <th class="px-6 py-4 w-10"><input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)"></th>
                        <th class="px-6 py-4">Staff</th>
                        <th class="px-6 py-4">Hari</th>
                        <th class="px-6 py-4">Waktu</th>
                        <th class="px-6 py-4">Aktivitas</th>
                        <th class="px-6 py-4">Ruangan</th>
                        <th class="px-6 py-4">Unit</th>
                        <th class="px-6 py-4">JP</th>
                        <th class="px-6 py-4">Diajukan</th>
                        <th class="px-6 py-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php if (empty($schedules)): ?>
                        <tr><td colspan="10" class="p-10 text-center text-gray-400 font-medium">Tidak ada pengajuan menunggu.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($schedules as $s): ?>
                    <tr class="hover:bg-amber-50/30 group transition-colors">
                        <td class="px-6 py-4">
                            <input type="checkbox" name="schedule_ids[]" value="<?= $s['id'] ?>" form="formBulkApprove" class="schedule-checkbox">
                        </td>
                        <td class="px-6 py-4">
                            <div class="font-bold text-sm text-gray-800"><?= htmlspecialchars($s['staff_name'] ?? $s['full_name'] ?? '-') ?></div>
                            <div class="text-[10px] text-gray-400 font-semibold"><?= htmlspecialchars($s['position'] ?? '') ?></div>
                        </td>
                        <td class="px-6 py-4 text-sm font-bold text-gray-600"><?= htmlspecialchars($s['day']) ?></td>
                        <td class="px-6 py-4 text-sm font-bold text-gray-600 whitespace-nowrap"><?= date('H:i', strtotime($s['start_time'])) ?> - <?= date('H:i', strtotime($s['end_time'])) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-700 font-semibold max-w-[200px] truncate"><?= htmlspecialchars($s['activity']) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-500"><?= htmlspecialchars($s['class_name'] ?: '-') ?></td>
                        <td class="px-6 py-4 text-sm text-gray-500"><?= htmlspecialchars($s['unit'] ?: '-') ?></td>
                        <td class="px-6 py-4 text-sm font-bold text-gray-600"><?= $s['hours_count'] ?></td>
                        <td class="px-6 py-4 text-[11px] text-gray-400 whitespace-nowrap"><?= date('d/m/Y H:i', strtotime($s['created_at'])) ?></td>
                        <td class="px-6 py-4 text-center">
                            <div class="flex items-center justify-center gap-2">
                                <form method="POST" class="inline">
                                    <input type="hidden" name="action" value="approve_schedule">
                                    <input type="hidden" name="schedule_id" value="<?= $s['id'] ?>">
                                    <input type="hidden" name="tab" value="pending">
                                    <button type="submit" class="w-8 h-8 bg-emerald-100 text-emerald-600 rounded-lg flex items-center justify-center hover:bg-emerald-200 transition-colors" title="Setujui">
                                        <i class="fas fa-check text-xs"></i>
                                    </button>
                                </form>
                                <button onclick="openRejectModal(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['staff_name'] ?? $s['full_name'] ?? '')) ?>')" class="w-8 h-8 bg-red-100 text-red-500 rounded-lg flex items-center justify-center hover:bg-red-200 transition-colors" title="Tolak">
                                    <i class="fas fa-times text-xs"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($tab === 'periods'): ?>
    <!-- PERIODS TAB -->
    <div class="bg-white rounded-[2.5rem] shadow-xl border border-gray-100 overflow-hidden">
        <div class="px-8 py-6 border-b border-gray-100 flex justify-between items-center bg-blue-50/30">
            <h2 class="text-lg font-bold text-gray-800"><i class="fas fa-calendar-alt text-blue-500 mr-2"></i> Pengajuan Periode Jadwal</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-gray-50 border-b text-[10px] text-gray-400 font-black uppercase tracking-widest">
                    <tr>
                        <th class="px-6 py-4">Staff</th>
                        <th class="px-6 py-4">Nama Periode</th>
                        <th class="px-6 py-4">Rentang Waktu</th>
                        <th class="px-6 py-4 text-center">Jumlah Jadwal</th>
                        <th class="px-6 py-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php if (empty($periods)): ?>
                        <tr><td colspan="5" class="p-10 text-center text-gray-400 font-medium">Tidak ada periode menunggu.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($periods as $p): ?>
                    <tr class="hover:bg-blue-50/30 group transition-colors">
                        <td class="px-6 py-4">
                            <div class="font-bold text-sm text-gray-800"><?= htmlspecialchars($p['full_name'] ?? '-') ?></div>
                            <div class="text-[10px] text-gray-400 font-semibold"><?= htmlspecialchars($p['position'] ?? '') ?></div>
                        </td>
                        <td class="px-6 py-4 text-sm font-bold text-gray-600"><?= htmlspecialchars($p['period_name']) ?></td>
                        <td class="px-6 py-4 text-sm font-bold text-gray-600 whitespace-nowrap"><?= date('d/m/y', strtotime($p['start_date'])) ?> - <?= date('d/m/y', strtotime($p['end_date'])) ?></td>
                        <td class="px-6 py-4 text-sm font-bold text-gray-600 text-center">
                            <button type="button" onclick="viewPeriodDetails(<?= $p['id'] ?>, '<?= htmlspecialchars(addslashes($p['period_name'])) ?>', '<?= htmlspecialchars(addslashes($p['full_name'] ?? '')) ?>')" class="bg-blue-100 text-blue-600 hover:bg-blue-200 transition-colors px-3 py-1.5 rounded-full text-xs flex items-center justify-center gap-2 mx-auto focus:outline-none focus:ring-2 focus:ring-blue-300 font-bold" title="Lihat daftar jadwal">
                                <i class="fas fa-eye"></i> <?= $p['total_schedules'] ?> Jadwal
                            </button>
                        </td>
                        <td class="px-6 py-4 text-center">
                            <div class="flex items-center justify-center gap-2">
                                <form method="POST" class="inline">
                                    <input type="hidden" name="action" value="approve_period">
                                    <input type="hidden" name="period_id" value="<?= $p['id'] ?>">
                                    <button type="submit" onclick="return confirm('Setujui periode ini beserta semua jadwal didalamnya?');" class="bg-emerald-100 text-emerald-600 px-3 py-1.5 rounded-lg flex items-center justify-center hover:bg-emerald-200 transition-colors text-xs font-bold" title="Setujui Periode">
                                        <i class="fas fa-check mr-1"></i> Approve
                                    </button>
                                </form>
                                <button onclick="openRejectPeriodModal(<?= $p['id'] ?>, '<?= htmlspecialchars(addslashes($p['full_name'] ?? '')) ?>')" class="bg-red-100 text-red-500 px-3 py-1.5 rounded-lg flex items-center justify-center hover:bg-red-200 transition-colors text-xs font-bold" title="Tolak Periode">
                                    <i class="fas fa-times mr-1"></i> Reject
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($tab === 'approved'): ?>
    <!-- APPROVED TAB -->
    <div class="bg-white rounded-[2.5rem] shadow-xl border border-gray-100 overflow-hidden">
        <div class="px-8 py-6 border-b border-gray-100 flex justify-between items-center bg-emerald-50/30">
            <h2 class="text-lg font-bold text-gray-800"><i class="fas fa-check-circle text-emerald-500 mr-2"></i> Jadwal Disetujui</h2>
            <input type="text" id="searchApproved" placeholder="Cari staff..." class="px-4 py-2 rounded-xl border border-gray-200 text-sm">
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left" id="tableApproved">
                <thead class="bg-gray-50 border-b text-[10px] text-gray-400 font-black uppercase tracking-widest">
                    <tr>
                        <th class="px-8 py-4">Staff</th>
                        <th class="px-8 py-4">Hari</th>
                        <th class="px-8 py-4">Waktu</th>
                        <th class="px-8 py-4">Aktivitas</th>
                        <th class="px-8 py-4">Ruangan</th>
                        <th class="px-8 py-4">Unit</th>
                        <th class="px-8 py-4">JP</th>
                        <th class="px-8 py-4">Disetujui Oleh</th>
                        <th class="px-8 py-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php if (empty($schedules)): ?>
                        <tr><td colspan="9" class="p-10 text-center text-gray-400 font-medium">Belum ada jadwal yang disetujui.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($schedules as $s): ?>
                    <tr class="hover:bg-gray-50 group transition-colors" data-name="<?= strtolower($s['staff_name'] ?? '') ?>">
                        <td class="px-8 py-4 font-bold text-sm text-gray-800"><?= htmlspecialchars($s['staff_name'] ?? '-') ?></td>
                        <td class="px-8 py-4 text-sm font-bold text-gray-600"><?= htmlspecialchars($s['day']) ?></td>
                        <td class="px-8 py-4 text-sm font-bold text-gray-600 whitespace-nowrap"><?= date('H:i', strtotime($s['start_time'])) ?> - <?= date('H:i', strtotime($s['end_time'])) ?></td>
                        <td class="px-8 py-4 text-sm text-gray-700"><?= htmlspecialchars($s['activity']) ?></td>
                        <td class="px-8 py-4 text-sm text-gray-500"><?= htmlspecialchars($s['class_name'] ?: '-') ?></td>
                        <td class="px-8 py-4 text-sm text-gray-500"><?= htmlspecialchars($s['unit'] ?: '-') ?></td>
                        <td class="px-8 py-4 text-sm font-bold text-gray-600"><?= $s['hours_count'] ?></td>
                        <td class="px-8 py-4 text-[11px] text-gray-400"><?= htmlspecialchars($s['approver_name'] ?? '-') ?></td>
                        <td class="px-8 py-4 text-center">
                            <form method="POST" class="inline" onsubmit="return confirm('Hapus jadwal ini?')">
                                <input type="hidden" name="action" value="delete_schedule">
                                <input type="hidden" name="schedule_id" value="<?= $s['id'] ?>">
                                <input type="hidden" name="tab" value="approved">
                                <button class="text-red-500 hover:text-red-700"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($tab === 'rejected'): ?>
    <!-- REJECTED TAB -->
    <div class="bg-white rounded-[2.5rem] shadow-xl border border-gray-100 overflow-hidden">
        <div class="px-8 py-6 border-b border-gray-100 bg-red-50/30">
            <h2 class="text-lg font-bold text-gray-800"><i class="fas fa-times-circle text-red-500 mr-2"></i> Jadwal Ditolak</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-gray-50 border-b text-[10px] text-gray-400 font-black uppercase tracking-widest">
                    <tr>
                        <th class="px-8 py-4">Staff</th>
                        <th class="px-8 py-4">Hari</th>
                        <th class="px-8 py-4">Waktu</th>
                        <th class="px-8 py-4">Aktivitas</th>
                        <th class="px-8 py-4">Alasan Penolakan</th>
                        <th class="px-8 py-4">Ditolak Oleh</th>
                        <th class="px-8 py-4">Tanggal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php if (empty($schedules)): ?>
                        <tr><td colspan="7" class="p-10 text-center text-gray-400 font-medium">Tidak ada jadwal yang ditolak.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($schedules as $s): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-8 py-4 font-bold text-sm text-gray-800"><?= htmlspecialchars($s['staff_name'] ?? '-') ?></td>
                        <td class="px-8 py-4 text-sm text-gray-600"><?= htmlspecialchars($s['day']) ?></td>
                        <td class="px-8 py-4 text-sm text-gray-600 whitespace-nowrap"><?= date('H:i', strtotime($s['start_time'])) ?> - <?= date('H:i', strtotime($s['end_time'])) ?></td>
                        <td class="px-8 py-4 text-sm text-gray-700"><?= htmlspecialchars($s['activity']) ?></td>
                        <td class="px-8 py-4 text-sm text-red-500 italic max-w-[250px]"><?= htmlspecialchars($s['reject_reason'] ?: '-') ?></td>
                        <td class="px-8 py-4 text-[11px] text-gray-400"><?= htmlspecialchars($s['approver_name'] ?? '-') ?></td>
                        <td class="px-8 py-4 text-[11px] text-gray-400"><?= $s['approved_at'] ? date('d/m/Y H:i', strtotime($s['approved_at'])) : '-' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- MODAL REJECT -->
<div id="modalReject" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalReject')"></div>
        <div class="relative bg-white rounded-[2.5rem] p-8 max-w-md w-full shadow-2xl animate-scale-up">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-2xl flex items-center justify-center text-2xl mx-auto mb-4"><i class="fas fa-times-circle"></i></div>
            <h4 class="text-lg font-black text-gray-800 mb-2 text-center">Tolak Pengajuan?</h4>
            <p id="rejectStaffName" class="text-sm text-gray-500 mb-6 text-center font-medium"></p>
            <form method="POST">
                <input type="hidden" name="action" value="reject_schedule">
                <input type="hidden" name="schedule_id" id="rejectScheduleId">
                <input type="hidden" name="tab" value="pending">
                <div class="mb-6">
                    <label class="block text-xs font-black text-gray-400 uppercase mb-2">Alasan Penolakan</label>
                    <textarea name="reject_reason" rows="3" class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm" placeholder="Opsional: Jelaskan alasan penolakan..."></textarea>
                </div>
                <div class="flex gap-3">
                    <button type="button" onclick="closeModal('modalReject')" class="flex-1 py-3 text-gray-400 font-bold uppercase text-xs">Batal</button>
                    <button type="submit" class="flex-1 py-3 bg-red-500 text-white rounded-xl font-bold uppercase text-xs shadow-lg shadow-red-500/20 active:scale-95 transition-all">Tolak</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL REJECT PERIOD -->
<div id="modalRejectPeriod" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalRejectPeriod')"></div>
        <div class="relative bg-white rounded-[2.5rem] p-8 max-w-md w-full shadow-2xl animate-scale-up">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-2xl flex items-center justify-center text-2xl mx-auto mb-4"><i class="fas fa-times-circle"></i></div>
            <h4 class="text-lg font-black text-gray-800 mb-2 text-center">Tolak Periode?</h4>
            <p id="rejectPeriodStaffName" class="text-sm text-gray-500 mb-6 text-center font-medium"></p>
            <form method="POST">
                <input type="hidden" name="action" value="reject_period">
                <input type="hidden" name="period_id" id="rejectPeriodId">
                <input type="hidden" name="tab" value="periods">
                <div class="mb-6">
                    <label class="block text-xs font-black text-gray-400 uppercase mb-2">Alasan Penolakan</label>
                    <textarea name="reject_reason" rows="3" class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm" placeholder="Jelaskan alasan penolakan..."></textarea>
                </div>
                <div class="flex gap-3">
                    <button type="button" onclick="closeModal('modalRejectPeriod')" class="flex-1 py-3 text-gray-400 font-bold uppercase text-xs">Batal</button>
                    <button type="submit" class="flex-1 py-3 bg-red-500 text-white rounded-xl font-bold uppercase text-xs shadow-lg shadow-red-500/20 active:scale-95 transition-all">Tolak</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openModal(id) {
    const m = document.getElementById(id);
    if (m) { m.classList.remove('hidden'); document.body.classList.add('overflow-hidden'); }
}
function closeModal(id) {
    const m = document.getElementById(id);
    if (m) { m.classList.add('hidden'); document.body.classList.remove('overflow-hidden'); }
}

function openRejectModal(id, name) {
    document.getElementById('rejectScheduleId').value = id;
    document.getElementById('rejectStaffName').textContent = 'Pengajuan dari: ' + name;
    openModal('modalReject');
}

function openRejectPeriodModal(id, name) {
    document.getElementById('rejectPeriodId').value = id;
    document.getElementById('rejectPeriodStaffName').textContent = 'Periode dari: ' + name;
    openModal('modalRejectPeriod');
}

function toggleSelectAll(el) {
    document.querySelectorAll('.schedule-checkbox').forEach(cb => cb.checked = el.checked);
}

function confirmBulkApprove() {
    const checked = document.querySelectorAll('.schedule-checkbox:checked');
    if (checked.length === 0) {
        alert('Pilih minimal satu pengajuan.');
        return false;
    }
    return confirm('Setujui ' + checked.length + ' pengajuan jadwal?');
}

function viewPeriodDetails(periodId, periodName, staffName) {
    document.getElementById('viewPeriodTitle').textContent = periodName;
    document.getElementById('viewPeriodSubtitle').textContent = 'Staff: ' + staffName;
    
    const loading = document.getElementById('viewPeriodLoading');
    const table = document.getElementById('viewPeriodTable');
    const tbody = document.getElementById('viewPeriodTableBody');
    
    loading.classList.remove('hidden');
    table.classList.add('hidden');
    tbody.innerHTML = '';
    
    openModal('modalViewPeriod');
    
    fetch(`?action=get_period_schedules&period_id=${periodId}`)
        .then(res => res.json())
        .then(res => {
            loading.classList.add('hidden');
            if (res.success && res.data.length > 0) {
                table.classList.remove('hidden');
                let html = '';
                res.data.forEach(item => {
                    const timeRange = item.start_time.substring(0,5) + ' - ' + item.end_time.substring(0,5);
                    const hours = item.hours_count ? `(${item.hours_count} JP)` : '';
                    let detail = '-';
                    if (item.class_name && item.class_name !== '') {
                        detail = `Target: <strong>${item.class_name}</strong>`;
                    } else if (item.unit && item.unit !== '') {
                        detail = `Unit: <strong>${item.unit}</strong>`;
                    } else if (item.duty_role && item.duty_role !== '') {
                        detail = `Tugas: <strong>${item.duty_role}</strong>`;
                    }
                    
                    html += `
                        <tr class="hover:bg-blue-50/30 transition-colors">
                            <td class="px-4 py-3">
                                <div class="font-bold text-sm text-gray-800">${item.day}</div>
                                <div class="text-[11px] text-gray-500 font-semibold">${timeRange} ${hours}</div>
                            </td>
                            <td class="px-4 py-3 text-sm font-semibold text-gray-700">${item.activity}</td>
                            <td class="px-4 py-3 text-xs text-gray-600">${detail}</td>
                        </tr>
                    `;
                });
                tbody.innerHTML = html;
            } else {
                loading.classList.remove('hidden');
                loading.innerHTML = '<p class="text-sm text-gray-500">Tidak ada jadwal ditemukan untuk periode ini.</p>';
            }
        })
        .catch(err => {
            loading.classList.remove('hidden');
            loading.innerHTML = '<p class="text-sm text-red-500">Gagal memuat detail jadwal.</p>';
        });
}

// Search approved tab
const searchInput = document.getElementById('searchApproved');
if (searchInput) {
    searchInput.addEventListener('keyup', function() {
        const v = this.value.toLowerCase();
        document.querySelectorAll('#tableApproved tbody tr').forEach(r => {
            const name = r.getAttribute('data-name') || '';
            r.style.display = name.includes(v) ? '' : 'none';
        });
    });
}

// Move modal to body
document.addEventListener('DOMContentLoaded', function() {
    const m = document.getElementById('modalReject');
    if (m) document.body.appendChild(m);
    const mP = document.getElementById('modalRejectPeriod');
    if (mP) document.body.appendChild(mP);
    const mViewP = document.getElementById('modalViewPeriod');
    if (mViewP) document.body.appendChild(mViewP);
});
</script>

<!-- MODAL VIEW PERIOD DETAILS -->
<div id="modalViewPeriod" class="fixed inset-0 z-[120] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalViewPeriod')"></div>
        <div class="relative bg-white rounded-[2rem] p-6 max-w-2xl w-full shadow-2xl animate-scale-up">
            <div class="flex justify-between items-center border-b border-gray-100 pb-4 mb-4">
                <div>
                    <h3 class="text-xl font-bold text-gray-800" id="viewPeriodTitle">Detail Periode</h3>
                    <p class="text-sm text-gray-500 font-medium" id="viewPeriodSubtitle">Staff</p>
                </div>
                <button type="button" onclick="closeModal('modalViewPeriod')" class="text-gray-400 hover:text-gray-600 transition-colors w-8 h-8 flex items-center justify-center rounded-full hover:bg-gray-100">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>
            
            <div id="viewPeriodLoading" class="text-center py-10 hidden">
                <i class="fas fa-circle-notch fa-spin text-3xl text-blue-500 mb-3"></i>
                <p class="text-sm text-gray-500 font-medium">Memuat daftar jadwal...</p>
            </div>
            
            <div class="overflow-x-auto max-h-[60vh] overflow-y-auto rounded-xl border border-gray-100">
                <table class="w-full text-left hidden" id="viewPeriodTable">
                    <thead class="bg-gray-50 border-b text-[10px] text-gray-400 font-black uppercase tracking-widest sticky top-0 z-10">
                        <tr>
                            <th class="px-4 py-3">Hari & Waktu</th>
                            <th class="px-4 py-3">Kegiatan</th>
                            <th class="px-4 py-3">Target / Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50" id="viewPeriodTableBody">
                    </tbody>
                </table>
            </div>
            <div class="mt-6 flex justify-end">
                <button type="button" onclick="closeModal('modalViewPeriod')" class="px-6 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl font-bold text-sm transition-colors focus:outline-none focus:ring-2 focus:ring-gray-300">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
