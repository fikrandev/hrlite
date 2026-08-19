<?php
$page_title = 'Pengajuan Cuti';
$active_menu = 'cuti';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role('Yayasan');
check_permission('leave_balance', 'view');
$can_yayasan_submit_leave = user_can('leave_balance', 'create', true);

// Get current employee data
$stmt = $pdo->prepare("SELECT e.* FROM employees e 
    JOIN users u ON u.employee_id = e.id 
    WHERE u.id = ?");
$stmt->execute([$_SESSION['user_id']]);
$employee = $stmt->fetch();

if (!$employee) {
    echo "Data pegawai tidak ditemukan. Hubungi administrator.";
    exit;
}

$tab = isset($_GET['tab']) ? $_GET['tab'] : 'pengajuan';

// Handle Submission
if (isset($_POST['action']) && $_POST['action'] == 'submit_leave') {
    ensure_can('leave_balance', 'create', APP_URL . '/yayasan/cuti?tab=pengajuan');
    $leave_type_id = (int) $_POST['leave_type_id'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $reason = $_POST['reason'];

    // Get leave type name from DB
    $lt_stmt = $pdo->prepare("SELECT name FROM leave_types WHERE id = ?");
    $lt_stmt->execute([$leave_type_id]);
    $leave_type = $lt_stmt->fetchColumn() ?: 'Lainnya';

    $start = new DateTime($start_date);
    $end = new DateTime($end_date);
    $diff = $start->diff($end);
    $days_count = $diff->days + 1;

    // Handle File Uploads (Client-Side Compressed)
    $uploaded_files = [];
    $upload_dir = dirname(__DIR__) . '/uploads/leave_attachments/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }

    if (isset($_FILES['attachments'])) {
        $files = $_FILES['attachments'];
        $count = count($files['name']);

        for ($i = 0; $i < $count; $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK && $i < 5) {
                $tmp_name = $files['tmp_name'][$i];
                $name = time() . '_' . uniqid() . '.jpg';
                $destination = $upload_dir . $name;

                if (move_uploaded_file($tmp_name, $destination)) {
                    $uploaded_files[] = 'uploads/leave_attachments/' . $name;
                }
            }
        }
    }

    try {
        $pdo->beginTransaction();

        $plan = build_leave_deduction_plan($employee['id'], $leave_type_id, $days_count);
        if (empty($plan['ok'])) {
            throw new Exception($plan['message'] ?: 'Saldo cuti tidak mencukupi.');
        }

        $deduction_details = apply_leave_deduction_details($employee['id'], $plan['details'], 'deduct');

        // Yayasan -> HRD
        $stmt = $pdo->prepare("INSERT INTO leave_requests 
            (employee_id, leave_type, leave_type_id, start_date, end_date, days_count, reason, attachments, deduction_details, current_approver_role, status_kepsek, status_sekretaris, status_ketua_yayasan) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'HRD', 'Approved', 'Approved', 'Pending')");

        $stmt->execute([
            $employee['id'],
            $leave_type,
            $leave_type_id,
            $start_date,
            $end_date,
            $days_count,
            $reason,
            !empty($uploaded_files) ? json_encode($uploaded_files) : null,
            !empty($deduction_details) ? json_encode($deduction_details) : null
        ]);

        $pdo->commit();
        redirect(APP_URL . '/yayasan/cuti?tab=riwayat', 'success', 'Pengajuan cuti berhasil dikirim ke HRD! Saldo cuti langsung diperbarui.');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirect(APP_URL . '/yayasan/cuti?tab=pengajuan', 'error', 'Gagal: ' . $e->getMessage());
    }
}

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800">Pengajuan Cuti</h1>
            <p class="text-gray-500 font-medium mt-1">Ajukan cuti dan pantau status persetujuan.</p>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-col md:flex-row justify-between items-center gap-4">
        <div class="flex space-x-1 bg-white p-1 rounded-2xl shadow-sm border border-gray-100 w-full md:w-auto">
            <a href="?tab=pengajuan"
                class="flex-1 md:w-40 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'pengajuan' ? 'bg-orange-500 text-white shadow-lg shadow-orange-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                Form Pengajuan
            </a>
            <a href="?tab=riwayat"
                class="flex-1 md:w-40 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'riwayat' ? 'bg-purple-500 text-white shadow-lg shadow-purple-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                Riwayat Pengajuan
            </a>
        </div>
    </div>

    <!-- TAB 1: FORM PENGAJUAN -->
    <?php if ($tab == 'pengajuan'): ?>
        <div
            class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden max-w-4xl mx-auto">
            <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                <div class="flex items-center gap-3">
                    <div
                        class="w-10 h-10 rounded-xl bg-orange-100 text-orange-600 flex items-center justify-center text-lg">
                        <i class="fas fa-paper-plane"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Form Pengajuan Cuti</h2>
                        <p class="text-xs text-gray-400 font-medium">Lengkapi data di bawah ini</p>
                    </div>
                </div>
            </div>

            <form action="" method="POST" enctype="multipart/form-data" class="p-8 space-y-6">
                <input type="hidden" name="action" value="submit_leave">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-2">Jenis Cuti</label>
                        <?php $yf_types = $pdo->query("SELECT * FROM leave_types WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll(); ?>
                        <select name="leave_type_id" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none">
                            <option value="">-- Pilih Jenis Cuti --</option>
                            <?php foreach ($yf_types as $ylt): ?>
                                <option value="<?= $ylt['id'] ?>"><?= htmlspecialchars($ylt['name']) ?> (<?= $ylt['default_days'] ?> hari)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <!-- Attachments -->
                        <label class="block text-xs font-medium text-gray-500 mb-2">Lampiran (Foto/Surat Dokter)</label>
                        <input type="file" name="attachments[]" multiple accept="image/*"
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-blue-500/10 outline-none">
                        <p class="text-[10px] text-gray-400 mt-1">Maksimal 5 file gambar.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-2">Tanggal Mulai</label>
                        <input type="date" name="start_date" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-blue-500/10 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-2">Tanggal Selesai</label>
                        <input type="date" name="end_date" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-blue-500/10 outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-2">Alasan/Keterangan</label>
                    <textarea name="reason" rows="3" required
                        class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-blue-500/10 outline-none resize-none"
                        placeholder="Tuliskan alasan pengajuan cuti..."></textarea>
                </div>

                <div class="flex justify-end pt-4">
                    <button type="submit" <?= !$can_yayasan_submit_leave ? 'disabled class="bg-gray-300 text-gray-500 font-bold py-3 px-8 rounded-2xl cursor-not-allowed flex items-center gap-2"' : 'class="bg-orange-500 hover:bg-orange-600 text-white font-bold py-3 px-8 rounded-2xl shadow-lg shadow-orange-500/20 active:scale-95 transition-all flex items-center gap-2"' ?>>
                        <i class="fas fa-paper-plane"></i> Ajukan Cuti
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- TAB 2: RIWAYAT -->
    <?php if ($tab == 'riwayat'): ?>
        <?php
        $requests = $pdo->prepare("SELECT * FROM leave_requests WHERE employee_id = ? ORDER BY created_at DESC");
        $requests->execute([$employee['id']]);
        $rows = $requests->fetchAll();
        ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                <div class="flex items-center gap-3">
                    <div
                        class="w-10 h-10 rounded-xl bg-purple-100 text-purple-600 flex items-center justify-center text-lg">
                        <i class="fas fa-history"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Riwayat Saya</h2>
                        <p class="text-xs text-gray-400 font-medium">Status pengajuan terbaru</p>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-gray-50/50 border-b border-gray-100">
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Tanggal Pengajuan</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Jenis Cuti</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Periode</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Keperluannya</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500 text-center">Posisi Disetujui</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500 text-center">Status Akhir</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="6" class="px-8 py-12 text-center text-gray-400 italic">Belum ada riwayat.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $r): ?>
                                <tr class="hover:bg-purple-50/30 transition-colors">
                                    <td class="px-6 py-4 text-sm text-gray-600">
                                        <?= date('d M Y H:i', strtotime($r['created_at'])) ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="px-3 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs font-bold">
                                            <?= $r['leave_type'] ?>
                                        </span>
                                        <?php 
                                        $details = json_decode($r['deduction_details'] ?? '[]', true);
                                        if (!empty($details)): 
                                        ?>
                                            <div class="mt-1.5 flex flex-col gap-1">
                                                <?php foreach ($details as $d): ?>
                                                    <div class="flex items-center gap-1 text-[10px] text-gray-400 font-medium">
                                                        <i class="fas fa-caret-right text-gray-300"></i>
                                                        <span><?= $d['type'] ?>: <span class="text-blue-500 font-bold"><?= $d['days'] ?> hari</span></span>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-600">
                                        <?= date('d M Y', strtotime($r['start_date'])) ?> <span
                                            class="text-gray-400 text-xs">s/d</span>
                                        <?= date('d M Y', strtotime($r['end_date'])) ?>
                                        <br><span class="text-xs font-bold text-gray-500">(
                                            <?= $r['days_count'] ?> hari)
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-600 max-w-xs truncate">
                                        <?= htmlspecialchars($r['reason']) ?>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="px-3 py-1 bg-gray-100 text-gray-600 rounded-full text-xs font-bold">
                                            <?= $r['current_approver_role'] ?: '-' ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <?php
                                        $status = $r['status'];
                                        $color = $status == 'Disetujui' ? 'emerald' : ($status == 'Ditolak' ? 'rose' : 'yellow');
                                        ?>
                                        <span
                                            class="px-3 py-1 bg-<?= $color ?>-50 text-<?= $color ?>-600 rounded-lg text-xs font-bold border border-<?= $color ?>-100">
                                            <?= $status ?>
                                        </span>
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
