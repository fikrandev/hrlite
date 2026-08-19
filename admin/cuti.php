<?php
$page_title = 'Manajemen Cuti';
$active_menu = 'cuti';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('leave_balance', 'view');
$can_leave_create = user_can('leave_balance', 'create', true);
$can_leave_update = user_can('leave_balance', 'update', true);
$can_leave_delete = user_can('leave_balance', 'delete', true);

$tab = isset($_GET['tab']) ? $_GET['tab'] : 'jenis';

// ====================================================================
// Ensure tables exist
// ====================================================================
$pdo->exec("CREATE TABLE IF NOT EXISTS leave_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    default_days INT NOT NULL DEFAULT 0,
    description TEXT NULL,
    is_active TINYINT(1) DEFAULT 1,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS employee_leaves (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    leave_type_id INT NOT NULL DEFAULT 0,
    annual_leave INT DEFAULT 12,
    remaining_leave INT DEFAULT 12,
    year YEAR DEFAULT (YEAR(CURDATE())),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_employee_type_year (employee_id, leave_type_id, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS leave_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    leave_type VARCHAR(50) NOT NULL,
    leave_type_id INT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    days_count INT NOT NULL,
    reason TEXT,
    attachments TEXT NULL,
    status ENUM('Pending', 'Disetujui', 'Ditolak') DEFAULT 'Pending',
    approved_by INT NULL,
    approved_at DATETIME NULL,
    notes TEXT NULL,
    deduction_details TEXT NULL,
    selected_dates TEXT NULL,
    current_approver_role VARCHAR(50) DEFAULT NULL,
    status_kepsek ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
    status_hrd ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
    status_sekretaris ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
    status_ketua_yayasan ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
    note_kepsek TEXT NULL,
    note_hrd TEXT NULL,
    note_sekretaris TEXT NULL,
    note_ketua_yayasan TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure leave_type_id column exists on employee_leaves (for upgrades)
try {
    $col = $pdo->query("SHOW COLUMNS FROM employee_leaves LIKE 'leave_type_id'")->fetch();
    if (!$col) {
        $pdo->exec("ALTER TABLE employee_leaves ADD COLUMN leave_type_id INT NOT NULL DEFAULT 0 AFTER employee_id");
        try { $pdo->exec("ALTER TABLE employee_leaves DROP INDEX unique_employee_year"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employee_leaves ADD UNIQUE KEY unique_employee_type_year (employee_id, leave_type_id, year)"); } catch (Exception $e) {}
    }
} catch (Exception $e) {}

// Ensure leave_type_id column exists on leave_requests
try {
    $col2 = $pdo->query("SHOW COLUMNS FROM leave_requests LIKE 'leave_type_id'")->fetch();
    if (!$col2) {
        $pdo->exec("ALTER TABLE leave_requests ADD COLUMN leave_type_id INT NULL AFTER leave_type");
    }
} catch (Exception $e) {}

// Ensure deduction_details column exists
try {
    $col3 = $pdo->query("SHOW COLUMNS FROM leave_requests LIKE 'deduction_details'")->fetch();
    if (!$col3) {
        $pdo->exec("ALTER TABLE leave_requests ADD COLUMN deduction_details TEXT NULL AFTER notes");
    }
} catch (Exception $e) {}

// Fetch active leave types
$leave_types = $pdo->query("SELECT * FROM leave_types ORDER BY sort_order ASC, id ASC")->fetchAll();

// Fetch employees for dropdowns
$employees = $pdo->query("SELECT id, employee_id, niy, full_name, employment_unit FROM employees WHERE status = 'Aktif' ORDER BY full_name ASC")->fetchAll();

// ====================================================================
// HANDLE POST ACTIONS
// ====================================================================

// --- Jenis Cuti CRUD ---
if (isset($_POST['action'])) {
    $action = $_POST['action'];

    // Save Leave Type
    if ($action == 'save_leave_type') {
        ensure_can('leave_balance', ($_POST['lt_edit_id'] ?? '') ? 'update' : 'create', APP_URL . '/admin/cuti.php?tab=jenis');
        $name = trim($_POST['lt_name']);
        $default_days = (int) $_POST['lt_default_days'];
        $description = trim($_POST['lt_description'] ?? '');
        $sort_order = (int) ($_POST['lt_sort_order'] ?? 0);
        $edit_id = $_POST['lt_edit_id'] ?? '';

        try {
            if ($edit_id) {
                $stmt = $pdo->prepare("UPDATE leave_types SET name=?, default_days=?, description=?, sort_order=? WHERE id=?");
                $stmt->execute([$name, $default_days, $description, $sort_order, $edit_id]);
                redirect(APP_URL . '/admin/cuti.php?tab=jenis', 'success', 'Jenis cuti berhasil diupdate!');
            } else {
                $stmt = $pdo->prepare("INSERT INTO leave_types (name, default_days, description, sort_order) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $default_days, $description, $sort_order]);
                redirect(APP_URL . '/admin/cuti.php?tab=jenis', 'success', 'Jenis cuti berhasil ditambahkan!');
            }
        } catch (Exception $e) {
            redirect(APP_URL . '/admin/cuti.php?tab=jenis', 'error', 'Gagal: ' . $e->getMessage());
        }
    }

    // Toggle leave type active/inactive
    if ($action == 'toggle_leave_type') {
        ensure_can('leave_balance', 'update', APP_URL . '/admin/cuti.php?tab=jenis');
        $id = (int) $_POST['lt_id'];
        $pdo->prepare("UPDATE leave_types SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
        redirect(APP_URL . '/admin/cuti.php?tab=jenis', 'success', 'Status jenis cuti berhasil diubah!');
    }

    // Delete leave type
    if ($action == 'delete_leave_type') {
        ensure_can('leave_balance', 'delete', APP_URL . '/admin/cuti.php?tab=jenis');
        $id = (int) $_POST['lt_id'];
        $pdo->prepare("DELETE FROM leave_types WHERE id = ?")->execute([$id]);
        redirect(APP_URL . '/admin/cuti.php?tab=jenis', 'success', 'Jenis cuti berhasil dihapus!');
    }

    // Save individual employee leave balance
    if ($action == 'save_leave') {
        ensure_can('leave_balance', 'update', APP_URL . '/admin/cuti.php?tab=data');
        $employee_id = $_POST['employee_id'];
        $leave_type_id = (int) $_POST['leave_type_id'];
        $remaining_leave = (int) $_POST['remaining_leave'];
        $annual_leave = (int) $_POST['annual_leave'];
        $year = date('Y');

        try {
            $stmt = $pdo->prepare("INSERT INTO employee_leaves (employee_id, leave_type_id, remaining_leave, annual_leave, year) 
                VALUES (?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE remaining_leave = VALUES(remaining_leave), annual_leave = VALUES(annual_leave)");
            $stmt->execute([$employee_id, $leave_type_id, $remaining_leave, $annual_leave, $year]);
            redirect(APP_URL . '/admin/cuti.php?tab=data', 'success', 'Data cuti berhasil disimpan!');
        } catch (Exception $e) {
            redirect(APP_URL . '/admin/cuti.php?tab=data', 'error', 'Gagal: ' . $e->getMessage());
        }
    }

    // Save custom leave balances (bulk per employee)
    if ($action == 'save_leave_bulk') {
        ensure_can('leave_balance', 'update', APP_URL . '/admin/cuti.php?tab=data');
        $employee_id = (int) ($_POST['employee_id'] ?? 0);
        $year = date('Y');
        $annual_map = $_POST['annual_leave'] ?? [];
        $remaining_map = $_POST['remaining_leave'] ?? [];

        if ($employee_id <= 0 || empty($annual_map) || empty($remaining_map)) {
            redirect(APP_URL . '/admin/cuti.php?tab=data', 'error', 'Data custom cuti tidak lengkap.');
        }

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO employee_leaves (employee_id, leave_type_id, remaining_leave, annual_leave, year)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE remaining_leave = VALUES(remaining_leave), annual_leave = VALUES(annual_leave)");

            $updated = 0;
            foreach ($annual_map as $leave_type_id => $annual_leave) {
                $leave_type_id = (int) $leave_type_id;
                if ($leave_type_id <= 0) {
                    continue;
                }

                $annual_leave = max(0, (int) $annual_leave);
                $remaining_leave = max(0, (int) ($remaining_map[$leave_type_id] ?? 0));
                $stmt->execute([$employee_id, $leave_type_id, $remaining_leave, $annual_leave, $year]);
                $updated++;
            }

            $pdo->commit();
            redirect(APP_URL . '/admin/cuti.php?tab=data', 'success', "Custom saldo cuti berhasil disimpan ({$updated} jenis cuti).");
        } catch (Exception $e) {
            $pdo->rollBack();
            redirect(APP_URL . '/admin/cuti.php?tab=data', 'error', 'Gagal simpan custom cuti: ' . $e->getMessage());
        }
    }

    // Generate balances for all active employees
    if ($action == 'generate_balances') {
        ensure_can('leave_balance', 'update', APP_URL . '/admin/cuti.php?tab=data');
        $year = date('Y');
        $active_types = $pdo->query("SELECT id, default_days FROM leave_types WHERE is_active = 1")->fetchAll();
        $active_emps = $pdo->query("SELECT id FROM employees WHERE status = 'Aktif'")->fetchAll();

        $count = 0;
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO employee_leaves (employee_id, leave_type_id, remaining_leave, annual_leave, year) 
                VALUES (?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE annual_leave = VALUES(annual_leave)");
            // Note: ON DUPLICATE we only update annual_leave, NOT remaining_leave (to preserve existing balances)

            foreach ($active_emps as $emp) {
                foreach ($active_types as $lt) {
                    $stmt->execute([$emp['id'], $lt['id'], $lt['default_days'], $lt['default_days'], $year]);
                    $count++;
                }
            }
            $pdo->commit();
            redirect(APP_URL . '/admin/cuti.php?tab=data', 'success', "$count saldo cuti berhasil di-generate untuk " . count($active_emps) . " pegawai!");
        } catch (Exception $e) {
            $pdo->rollBack();
            redirect(APP_URL . '/admin/cuti.php?tab=data', 'error', 'Gagal: ' . $e->getMessage());
        }
    }

    // Submit leave request (by admin)
    if ($action == 'submit_leave') {
        ensure_can('leave_balance', 'create', APP_URL . '/admin/cuti.php?tab=pengajuan');
        $employee_id = $_POST['employee_id'];
        $leave_type_id = (int) $_POST['leave_type_id'];
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $reason = $_POST['reason'];

        // Get leave type name
        $lt_stmt = $pdo->prepare("SELECT name FROM leave_types WHERE id = ?");
        $lt_stmt->execute([$leave_type_id]);
        $leave_type_name = $lt_stmt->fetchColumn() ?: 'Lainnya';

        $start = new DateTime($start_date);
        $end = new DateTime($end_date);
        $diff = $start->diff($end);
        $days_count = $diff->days + 1;

        $emp_flow_stmt = $pdo->prepare("SELECT position, employment_type, employment_status FROM employees WHERE id = ? LIMIT 1");
        $emp_flow_stmt->execute([$employee_id]);
        $emp_flow = $emp_flow_stmt->fetch();
        $emp_signature = strtoupper(
            trim(($emp_flow['position'] ?? '') . ' ' . ($emp_flow['employment_type'] ?? '') . ' ' . ($emp_flow['employment_status'] ?? ''))
        );
        $is_teacher = strpos($emp_signature, 'GURU') !== false;

        // New workflow:
        // Guru  : Pengajuan -> HRD -> Kepala Sekolah
        // Staff : Pengajuan -> HRD -> Sekretaris Yayasan
        $initial_approver = 'HRD';
        $status_kepsek = $is_teacher ? 'Pending' : 'Approved';
        $note_kepsek = $is_teacher ? null : 'Dilewati otomatis sesuai alur staff (tanpa Kepala Sekolah)';
        $status_sekretaris = $is_teacher ? 'Approved' : 'Pending';
        $note_sekretaris = $is_teacher ? 'Dilewati otomatis sesuai alur guru (tanpa Sekretaris Yayasan)' : null;

        try {
            $pdo->beginTransaction();

            $plan = build_leave_deduction_plan($employee_id, $leave_type_id, $days_count);
            if (empty($plan['ok'])) {
                throw new Exception($plan['message'] ?: 'Saldo cuti tidak mencukupi.');
            }

            $deduction_details = apply_leave_deduction_details($employee_id, $plan['details'], 'deduct');

            $stmt = $pdo->prepare("INSERT INTO leave_requests (
                    employee_id, leave_type, leave_type_id, start_date, end_date, days_count, reason, deduction_details,
                    current_approver_role, status_kepsek, note_kepsek, status_sekretaris, note_sekretaris
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $employee_id,
                $leave_type_name,
                $leave_type_id,
                $start_date,
                $end_date,
                $days_count,
                $reason,
                !empty($deduction_details) ? json_encode($deduction_details) : null,
                $initial_approver,
                $status_kepsek,
                $note_kepsek,
                $status_sekretaris,
                $note_sekretaris
            ]);

            $pdo->commit();
            redirect(APP_URL . '/admin/cuti.php?tab=riwayat', 'success', 'Pengajuan cuti berhasil dibuat! Saldo cuti langsung diperbarui.');
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            redirect(APP_URL . '/admin/cuti.php?tab=pengajuan', 'error', 'Gagal: ' . $e->getMessage());
        }
    }
}

// Handle Import CSV
if (isset($_POST['import_cuti'])) {
    ensure_can('leave_balance', 'create', APP_URL . '/admin/cuti.php?tab=data');
    if (!empty($_FILES['file_csv']['name'])) {
        $filename = $_FILES['file_csv']['tmp_name'];
        $file = new SplFileObject($filename);
        $firstLine = $file->fgets();
        $sep = (strpos($firstLine, ';') !== false) ? ';' : ',';
        $file = null;

        $handle = fopen($filename, "r");
        fgetcsv($handle, 1000, $sep);

        $count = 0;
        $errors = 0;
        $year = date('Y');

        $pdo->beginTransaction();
        try {
            $stmt_check = $pdo->prepare("SELECT id FROM employees WHERE employee_id = ? LIMIT 1");
            $stmt_upsert = $pdo->prepare("INSERT INTO employee_leaves (employee_id, leave_type_id, remaining_leave, annual_leave, year) 
                VALUES (?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE remaining_leave = VALUES(remaining_leave), annual_leave = VALUES(annual_leave)");

            while (($row = fgetcsv($handle, 1000, $sep)) !== FALSE) {
                $emp_id_str = trim($row[0] ?? '');
                $leave_type_id = (int) trim($row[1] ?? 0);
                $sisa_cuti = (int) trim($row[2] ?? 0);
                $jatah_cuti = (int) trim($row[3] ?? 0);

                if (empty($emp_id_str) || count($row) < 4)
                    continue;

                $stmt_check->execute([$emp_id_str]);
                $emp = $stmt_check->fetch();

                if (!$emp) {
                    $errors++;
                    continue;
                }

                $stmt_upsert->execute([$emp['id'], $leave_type_id, $sisa_cuti, $jatah_cuti, $year]);
                $count++;
            }

            $pdo->commit();
            fclose($handle);

            if ($count > 0) {
                redirect(APP_URL . '/admin/cuti.php?tab=data', 'success', "$count data cuti berhasil diimport!");
            } else {
                redirect(APP_URL . '/admin/cuti.php?tab=data', 'warning', "Tidak ada data yang berhasil diimport.");
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            redirect(APP_URL . '/admin/cuti.php?tab=data', 'error', 'Gagal Import: ' . $e->getMessage());
        }
    }
}

// Handle Delete employee leave record
if (isset($_GET['delete_leave'])) {
    ensure_can('leave_balance', 'delete', APP_URL . '/admin/cuti.php?tab=data');
    $id = $_GET['delete_leave'];
    $pdo->prepare("DELETE FROM employee_leaves WHERE id = ?")->execute([$id]);
    redirect(APP_URL . '/admin/cuti.php?tab=data', 'success', 'Data cuti berhasil dihapus!');
}

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Tom Select CSS -->
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>

<style>
    .ts-control {
        border-radius: 0.75rem !important;
        padding: 0.75rem 1rem !important;
        background-color: #f9fafb !important;
        border: 1px solid #e5e7eb !important;
        font-size: 0.875rem !important;
    }

    .ts-control:focus-within {
        border-color: #3b82f6 !important;
        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1) !important;
    }

    .ts-dropdown {
        border-radius: 1rem !important;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1) !important;
        z-index: 10001 !important;
    }

    .leave-type-card {
        transition: all 0.2s ease;
    }
    .leave-type-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px -5px rgba(0,0,0,0.08);
    }

    .employee-row {
        transition: all 0.2s ease;
    }
    .employee-row:hover {
        background: rgba(59, 130, 246, 0.03);
    }
</style>

<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800">Manajemen Data Cuti</h1>
            <p class="text-gray-500 font-medium mt-1">Kelola jenis cuti, data saldo, pengajuan, dan riwayat cuti pegawai.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <?php if ($tab == 'jenis'): ?>
                <?php if ($can_leave_create): ?>
                    <button onclick="resetLTModal(); openModal('modalLeaveType')"
                        class="bg-blue-500 hover:bg-blue-600 text-white font-bold py-3 px-6 rounded-2xl shadow-lg shadow-blue-500/20 active:scale-95 transition-all flex items-center">
                        <i class="fas fa-plus mr-2"></i> Tambah Jenis Cuti
                    </button>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($tab == 'data'): ?>
                <?php if ($can_leave_create): ?>
                    <button onclick="openModal('modalImport')"
                        class="bg-emerald-500 hover:bg-emerald-600 text-white font-bold py-3 px-6 rounded-2xl shadow-lg shadow-emerald-500/20 active:scale-95 transition-all flex items-center">
                        <i class="fas fa-file-import mr-2"></i> Import CSV
                    </button>
                <?php endif; ?>
                <?php if ($can_leave_update): ?>
                    <form action="" method="POST" class="inline">
                        <input type="hidden" name="action" value="generate_balances">
                        <button type="submit" onclick="return confirm('Generate saldo cuti untuk semua pegawai aktif berdasarkan jatah default?')"
                            class="bg-orange-500 hover:bg-orange-600 text-white font-bold py-3 px-6 rounded-2xl shadow-lg shadow-orange-500/20 active:scale-95 transition-all flex items-center">
                            <i class="fas fa-magic mr-2"></i> Generate Saldo
                        </button>
                    </form>
                    <button onclick="resetTambahModal(); openModal('modalTambah')"
                        class="bg-blue-500 hover:bg-blue-600 text-white font-bold py-3 px-6 rounded-2xl shadow-lg shadow-blue-500/20 active:scale-95 transition-all flex items-center">
                        <i class="fas fa-plus mr-2"></i> Tambah Data
                    </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-col md:flex-row justify-between items-center gap-4">
        <div class="flex space-x-1 bg-white p-1 rounded-2xl shadow-sm border border-gray-100 w-full md:w-auto">
            <a href="?tab=jenis"
                class="flex-1 md:w-36 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'jenis' ? 'bg-indigo-500 text-white shadow-lg shadow-indigo-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                Jenis Cuti
            </a>
            <a href="?tab=data"
                class="flex-1 md:w-36 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'data' ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                Data Cuti
            </a>
            <a href="?tab=pengajuan"
                class="flex-1 md:w-36 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'pengajuan' ? 'bg-orange-500 text-white shadow-lg shadow-orange-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                Pengajuan
            </a>
            <a href="?tab=riwayat"
                class="flex-1 md:w-36 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'riwayat' ? 'bg-purple-500 text-white shadow-lg shadow-purple-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                Riwayat
            </a>
        </div>
    </div>

    <!-- ============================================================ -->
    <!-- TAB 1: JENIS CUTI (Reference Data) -->
    <!-- ============================================================ -->
    <?php if ($tab == 'jenis'): ?>
        <?php $all_types = $pdo->query("SELECT * FROM leave_types ORDER BY sort_order ASC, id ASC")->fetchAll(); ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center text-lg">
                        <i class="fas fa-list-check"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Referensi Jenis Cuti</h2>
                        <p class="text-xs text-gray-400 font-medium">Total: <?= count($all_types) ?> jenis cuti</p>
                    </div>
                </div>
            </div>

            <div class="p-6">
                <?php if (empty($all_types)): ?>
                    <div class="text-center py-16">
                        <i class="fas fa-inbox text-6xl text-gray-100 mb-4 block"></i>
                        <p class="text-gray-400 font-medium">Belum ada jenis cuti. Tambahkan sekarang.</p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <?php foreach ($all_types as $i => $lt): ?>
                            <div class="leave-type-card border border-gray-100 rounded-2xl p-5 relative <?= $lt['is_active'] ? 'bg-white' : 'bg-gray-50 opacity-60' ?>">
                                <!-- Status badge -->
                                <div class="absolute top-4 right-4">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase <?= $lt['is_active'] ? 'bg-emerald-50 text-emerald-600' : 'bg-gray-100 text-gray-400' ?>">
                                        <?= $lt['is_active'] ? 'Aktif' : 'Nonaktif' ?>
                                    </span>
                                </div>

                                <!-- Content -->
                                <div class="flex items-start gap-3 mb-3">
                                    <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-500 flex items-center justify-center font-black text-sm shrink-0">
                                        <?= $i + 1 ?>
                                    </div>
                                    <div class="min-w-0">
                                        <h3 class="font-bold text-gray-800 text-sm truncate"><?= htmlspecialchars($lt['name']) ?></h3>
                                        <p class="text-xs text-gray-400 truncate"><?= $lt['description'] ?: '-' ?></p>
                                    </div>
                                </div>

                                <!-- Days badge -->
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex items-center gap-1 px-3 py-1.5 bg-blue-50 text-blue-600 rounded-xl text-sm font-black border border-blue-100">
                                            <?= $lt['default_days'] ?>
                                            <span class="text-xs font-medium">hari</span>
                                        </span>
                                    </div>

                                    <!-- Actions -->
                                    <div class="flex gap-1">
                                        <?php if ($can_leave_update): ?>
                                            <button onclick='editLT(<?= json_encode($lt) ?>)'
                                                class="w-8 h-8 rounded-lg bg-blue-50 text-blue-500 hover:bg-blue-500 hover:text-white transition-all flex items-center justify-center">
                                                <i class="fas fa-edit text-xs"></i>
                                            </button>
                                            <form action="" method="POST" class="inline">
                                                <input type="hidden" name="action" value="toggle_leave_type">
                                                <input type="hidden" name="lt_id" value="<?= $lt['id'] ?>">
                                                <button type="submit"
                                                    class="w-8 h-8 rounded-lg <?= $lt['is_active'] ? 'bg-orange-50 text-orange-500 hover:bg-orange-500' : 'bg-emerald-50 text-emerald-500 hover:bg-emerald-500' ?> hover:text-white transition-all flex items-center justify-center">
                                                    <i class="fas <?= $lt['is_active'] ? 'fa-eye-slash' : 'fa-eye' ?> text-xs"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- ============================================================ -->
    <!-- TAB 2: DATA CUTI (Employee Balances per Type) -->
    <!-- ============================================================ -->
    <?php if ($tab == 'data'): ?>
        <?php
        $year = date('Y');
        $search = $_GET['search'] ?? '';
        $filter_unit = $_GET['unit'] ?? '';

        // Get distinct units
        $units = $pdo->query("SELECT DISTINCT employment_unit FROM employees WHERE status = 'Aktif' AND employment_unit IS NOT NULL ORDER BY employment_unit")->fetchAll(PDO::FETCH_COLUMN);

        // Get employees with their leave balances  
        $emp_sql = "SELECT e.id, e.employee_id as emp_code, e.niy, e.full_name, e.employment_unit 
            FROM employees e WHERE e.status = 'Aktif'";
        $params = [];
        if ($search) {
            $emp_sql .= " AND (e.full_name LIKE ? OR e.niy LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }
        if ($filter_unit) {
            $emp_sql .= " AND e.employment_unit = ?";
            $params[] = $filter_unit;
        }
        $emp_sql .= " ORDER BY e.full_name ASC";
        
        $stmt_emp = $pdo->prepare($emp_sql);
        $stmt_emp->execute($params);
        $emp_list = $stmt_emp->fetchAll();

        $active_types = $pdo->query("SELECT * FROM leave_types WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();
        ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 flex flex-col md:flex-row justify-between items-center bg-gray-50/30 gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center text-lg">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Data Saldo Cuti <?= $year ?></h2>
                        <p class="text-xs text-gray-400 font-medium">Total: <?= count($emp_list) ?> pegawai · <?= count($active_types) ?> jenis cuti aktif</p>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2 w-full md:w-auto">
                    <!-- Unit Filter -->
                    <select onchange="window.location='?tab=data&unit='+this.value+'&search=<?= urlencode($search) ?>'"
                        class="px-3 py-2 bg-white border border-gray-100 rounded-xl text-xs font-medium focus:outline-none">
                        <option value="">Semua Unit</option>
                        <?php foreach ($units as $u): ?>
                            <option value="<?= $u ?>" <?= $filter_unit == $u ? 'selected' : '' ?>><?= $u ?></option>
                        <?php endforeach; ?>
                    </select>
                    <!-- Search -->
                    <form method="GET" class="relative group">
                        <input type="hidden" name="tab" value="data">
                        <input type="hidden" name="unit" value="<?= htmlspecialchars($filter_unit) ?>">
                        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-300 group-focus-within:text-blue-500 transition-colors"></i>
                        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari pegawai..."
                            class="pl-9 pr-4 py-2 bg-white border border-gray-100 rounded-xl focus:outline-none focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 text-xs w-48 transition-all">
                    </form>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-gray-50/50 border-b border-gray-100">
                            <th class="px-6 py-4 text-xs font-medium text-gray-500 w-12 text-center">No</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Pegawai</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500 text-center">Total Sisa Cuti</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500 text-center w-28">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($emp_list)): ?>
                            <tr>
                                <td colspan="4" class="px-8 py-16 text-center">
                                    <i class="fas fa-inbox text-5xl text-gray-100 mb-4 block"></i>
                                    <p class="text-gray-400 font-medium">Belum ada data. Klik "Generate Saldo" untuk membuat.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $no = 1; foreach ($emp_list as $emp):
                                // Fetch balances for this employee
                                $bal_stmt = $pdo->prepare("SELECT el.leave_type_id, el.remaining_leave, el.annual_leave, lt.name as type_name, lt.default_days 
                                    FROM employee_leaves el 
                                    JOIN leave_types lt ON el.leave_type_id = lt.id 
                                    WHERE el.employee_id = ? AND el.year = ? AND lt.is_active = 1
                                    ORDER BY lt.sort_order ASC");
                                $bal_stmt->execute([$emp['id'], $year]);
                                $balances_arr = $bal_stmt->fetchAll();
                                $total_sisa = array_sum(array_column($balances_arr, 'remaining_leave'));
                                $total_jatah = array_sum(array_column($balances_arr, 'annual_leave'));
                                
                                // Prepare detail JSON for modal
                                $detail_data = [
                                    'employee_id' => (int) $emp['id'],
                                    'name' => $emp['full_name'],
                                    'unit' => $emp['employment_unit'],
                                    'niy' => $emp['niy'] ?? '-',
                                    'total_sisa' => $total_sisa,
                                    'total_jatah' => $total_jatah,
                                    'balances' => $balances_arr
                                ];
                            ?>
                                <tr class="employee-row">
                                    <td class="px-6 py-4 text-center text-sm text-gray-400 font-medium"><?= $no++ ?></td>
                                    <td class="px-6 py-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-blue-50 to-blue-100 text-blue-600 flex items-center justify-center font-bold text-xs shrink-0">
                                                <?= mb_substr($emp['full_name'], 0, 1) ?>
                                            </div>
                                            <div>
                                                <p class="font-bold text-gray-800 text-sm"><?= htmlspecialchars($emp['full_name']) ?></p>
                                                <p class="text-[10px] text-gray-400"><?= $emp['employment_unit'] ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <?php if (!empty($balances_arr)): ?>
                                            <div class="inline-flex items-baseline gap-1">
                                                <span class="text-2xl font-black text-blue-600"><?= $total_sisa ?></span>
                                                <span class="text-xs text-gray-400 font-medium">/ <?= $total_jatah ?> hari</span>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-xs text-gray-300 italic">Belum ada</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <div class="inline-flex items-center gap-2">
                                            <button onclick='showDetailCuti(<?= htmlspecialchars(json_encode($detail_data), ENT_QUOTES) ?>)'
                                                class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-50 text-blue-600 hover:bg-blue-600 hover:text-white rounded-xl text-xs font-bold transition-all active:scale-95">
                                                <i class="fas fa-eye text-[10px]"></i> Detail
                                            </button>
                                            <?php if ($can_leave_update): ?>
                                                <button onclick='openCustomCutiModal(<?= htmlspecialchars(json_encode($detail_data), ENT_QUOTES) ?>)'
                                                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-amber-50 text-amber-600 hover:bg-amber-500 hover:text-white rounded-xl text-xs font-bold transition-all active:scale-95">
                                                    <i class="fas fa-pen-to-square text-[10px]"></i> Edit
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Modal Detail Saldo Cuti -->
        <div id="modalDetailCuti" class="fixed inset-0 z-[100] hidden overflow-y-auto">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalDetailCuti')"></div>
                <div class="relative bg-white rounded-[2rem] w-full max-w-lg shadow-2xl animate-scale-up overflow-hidden">
                    <!-- Header -->
                    <div class="bg-gradient-to-r from-blue-500 to-blue-600 px-8 py-6">
                        <div class="flex justify-between items-start">
                            <div>
                                <h3 class="text-lg font-bold text-white" id="detailCutiName">-</h3>
                                <p class="text-blue-100 text-xs mt-1" id="detailCutiUnit">-</p>
                            </div>
                            <button onclick="closeModal('modalDetailCuti')" class="text-white/70 hover:text-white text-xl mt-1">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <!-- Summary -->
                        <div class="flex items-center gap-6 mt-5">
                            <div class="text-center">
                                <div class="text-3xl font-black text-white" id="detailCutiSisa">0</div>
                                <div class="text-[10px] font-bold text-blue-200 uppercase tracking-wider">Sisa</div>
                            </div>
                            <div class="w-px h-10 bg-white/20"></div>
                            <div class="text-center">
                                <div class="text-3xl font-black text-white/60" id="detailCutiJatah">0</div>
                                <div class="text-[10px] font-bold text-blue-200 uppercase tracking-wider">Total Jatah</div>
                            </div>
                            <div class="w-px h-10 bg-white/20"></div>
                            <div class="text-center">
                                <div class="text-3xl font-black text-white/60" id="detailCutiTerpakai">0</div>
                                <div class="text-[10px] font-bold text-blue-200 uppercase tracking-wider">Terpakai</div>
                            </div>
                        </div>
                    </div>

                    <!-- Breakdown List -->
                    <div class="p-6 max-h-[400px] overflow-y-auto">
                        <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-3">Rincian Per Jenis Cuti</p>
                        <div class="space-y-2" id="detailCutiList">
                            <!-- Populated by JS -->
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="px-6 pb-6">
                        <button onclick="closeModal('modalDetailCuti')" class="w-full py-3 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-xl text-sm font-bold transition-all">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Custom Edit Saldo Cuti -->
        <div id="modalCustomCuti" class="fixed inset-0 z-[110] hidden overflow-y-auto">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalCustomCuti')"></div>
                <div class="relative bg-white rounded-[2rem] w-full max-w-2xl shadow-2xl animate-scale-up overflow-hidden">
                    <div class="bg-gradient-to-r from-amber-500 to-orange-500 px-8 py-6">
                        <div class="flex justify-between items-start gap-4">
                            <div>
                                <h3 class="text-lg font-bold text-white">Custom Saldo Cuti Pegawai</h3>
                                <p class="text-amber-100 text-xs mt-1" id="customCutiEmployeeMeta">-</p>
                            </div>
                            <button onclick="closeModal('modalCustomCuti')" class="text-white/70 hover:text-white text-xl mt-1">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>

                    <form action="" method="POST" class="p-6 space-y-4">
                        <input type="hidden" name="action" value="save_leave_bulk">
                        <input type="hidden" name="employee_id" id="customCutiEmployeeId" value="">

                        <div class="rounded-2xl border border-gray-100 overflow-hidden">
                            <div class="overflow-x-auto max-h-[420px]">
                                <table class="w-full text-left">
                                    <thead class="sticky top-0 bg-gray-50 border-b border-gray-100 z-10">
                                        <tr>
                                            <th class="px-4 py-3 text-[11px] text-gray-500 font-bold uppercase">Jenis Cuti</th>
                                            <th class="px-4 py-3 text-[11px] text-gray-500 font-bold uppercase text-center">Jatah</th>
                                            <th class="px-4 py-3 text-[11px] text-gray-500 font-bold uppercase text-center">Sisa</th>
                                        </tr>
                                    </thead>
                                    <tbody id="customCutiRows" class="divide-y divide-gray-50">
                                        <!-- Rendered by JS -->
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="flex justify-end gap-3 pt-2">
                            <button type="button" onclick="closeModal('modalCustomCuti')"
                                class="px-6 py-3 rounded-xl font-medium text-gray-500 hover:bg-gray-50">Batal</button>
                            <button type="submit"
                                class="px-8 py-3 rounded-xl bg-amber-500 text-white font-bold shadow-lg shadow-amber-500/20 hover:bg-amber-600 active:scale-95 transition-all">
                                <i class="fas fa-save mr-2"></i>Simpan Custom
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- ============================================================ -->
    <!-- TAB 3: PENGAJUAN CUTI (By Admin) -->
    <!-- ============================================================ -->
    <?php if ($tab == 'pengajuan'): ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-orange-100 text-orange-600 flex items-center justify-center text-lg">
                        <i class="fas fa-paper-plane"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Form Pengajuan Cuti</h2>
                        <p class="text-xs text-gray-400 font-medium">Isi form untuk mengajukan cuti pegawai</p>
                    </div>
                </div>
            </div>

            <form action="" method="POST" class="p-8 space-y-6">
                <input type="hidden" name="action" value="submit_leave">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-2">Pilih Pegawai</label>
                        <select name="employee_id" id="select-pegawai" required class="w-full">
                            <option value="">-- Pilih Pegawai --</option>
                            <?php foreach ($employees as $e): ?>
                                <option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['full_name']) ?>
                                    (<?= $e['employee_id'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-2">Jenis Cuti</label>
                        <select name="leave_type_id" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none">
                            <option value="">-- Pilih Jenis Cuti --</option>
                            <?php foreach ($leave_types as $lt): ?>
                                <?php if ($lt['is_active']): ?>
                                    <option value="<?= $lt['id'] ?>"><?= htmlspecialchars($lt['name']) ?> (<?= $lt['default_days'] ?> hari)</option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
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
                    <textarea name="reason" rows="3"
                        class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-blue-500/10 outline-none resize-none"
                        placeholder="Tuliskan alasan pengajuan cuti..."></textarea>
                </div>

                <div class="flex justify-end pt-4">
                    <button type="submit" <?= !$can_leave_create ? 'disabled class="bg-gray-300 text-gray-500 font-bold py-3 px-8 rounded-2xl cursor-not-allowed flex items-center gap-2"' : 'class="bg-orange-500 hover:bg-orange-600 text-white font-bold py-3 px-8 rounded-2xl shadow-lg shadow-orange-500/20 active:scale-95 transition-all flex items-center gap-2"' ?>>
                        <i class="fas fa-paper-plane"></i> Ajukan Cuti
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ============================================================ -->
    <!-- TAB 4: RIWAYAT PENGAJUAN -->
    <!-- ============================================================ -->
    <?php if ($tab == 'riwayat'): ?>
        <?php
        $filter_status = $_GET['status'] ?? '';
        $where = "";
        if ($filter_status) {
            $where = "WHERE lr.status = " . $pdo->quote($filter_status);
        }
        $requests = $pdo->query("SELECT lr.*, e.full_name, e.employee_id as emp_code, e.employment_unit 
            FROM leave_requests lr 
            JOIN employees e ON lr.employee_id = e.id 
            $where
            ORDER BY lr.created_at DESC")->fetchAll();
        ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 bg-gray-50/30">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-purple-100 text-purple-600 flex items-center justify-center text-lg">
                        <i class="fas fa-history"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Riwayat Cuti</h2>
                        <p class="text-xs text-gray-400 font-medium">Total: <?= count($requests) ?> pengajuan</p>
                    </div>
                </div>
                <!-- Filter -->
                <div class="flex gap-2">
                    <a href="?tab=riwayat"
                        class="px-4 py-2 rounded-xl text-xs font-bold <?= !$filter_status ? 'bg-purple-500 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?> transition-all">Semua</a>
                    <a href="?tab=riwayat&status=Pending"
                        class="px-4 py-2 rounded-xl text-xs font-bold <?= $filter_status == 'Pending' ? 'bg-yellow-500 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?> transition-all">Pending</a>
                    <a href="?tab=riwayat&status=Disetujui"
                        class="px-4 py-2 rounded-xl text-xs font-bold <?= $filter_status == 'Disetujui' ? 'bg-emerald-500 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?> transition-all">Disetujui</a>
                    <a href="?tab=riwayat&status=Ditolak"
                        class="px-4 py-2 rounded-xl text-xs font-bold <?= $filter_status == 'Ditolak' ? 'bg-rose-500 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?> transition-all">Ditolak</a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-gray-50/50 border-b border-gray-100">
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Pegawai</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Jenis Cuti</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Tanggal</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500 text-center">Durasi</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Alasan</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($requests)): ?>
                            <tr>
                                <td colspan="6" class="px-8 py-20 text-center">
                                    <i class="fas fa-inbox text-6xl text-gray-100 mb-4 block"></i>
                                    <p class="text-gray-400 font-medium">Belum ada riwayat pengajuan cuti.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($requests as $r): ?>
                                <tr class="hover:bg-purple-50/30 transition-colors">
                                    <td class="px-6 py-4">
                                        <p class="font-bold text-gray-800"><?= htmlspecialchars($r['full_name']) ?></p>
                                        <p class="text-xs text-gray-400"><?= $r['employment_unit'] ?></p>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="px-3 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs font-bold"><?= $r['leave_type'] ?></span>
                                        <?php 
                                        $details = json_decode($r['deduction_details'] ?? '[]', true);
                                        if (!empty($details)): 
                                        ?>
                                            <div class="mt-1.5 flex flex-col gap-1">
                                                <?php foreach ($details as $d): ?>
                                                    <div class="flex items-center gap-1.5 text-[9px] font-bold text-gray-400">
                                                        <i class="fas fa-caret-right text-gray-300"></i>
                                                        <span><?= $d['type'] ?>: <span class="text-blue-500"><?= $d['days'] ?> hari</span></span>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <p class="text-sm font-bold text-gray-700"><?= date('d M Y', strtotime($r['start_date'])) ?></p>
                                        <p class="text-xs text-gray-400">s/d <?= date('d M Y', strtotime($r['end_date'])) ?></p>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="text-lg font-black text-gray-700"><?= $r['days_count'] ?></span>
                                        <span class="text-xs text-gray-400">hari</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <p class="text-xs text-gray-600 max-w-[200px] truncate"
                                            title="<?= htmlspecialchars($r['reason']) ?>">
                                            <?= htmlspecialchars($r['reason']) ?: '-' ?>
                                        </p>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <?php
                                        $status = $r['status'];
                                        $statusColors = [
                                            'Pending' => 'yellow',
                                            'Disetujui' => 'emerald',
                                            'Ditolak' => 'rose'
                                        ];
                                        $color = $statusColors[$status] ?? 'gray';
                                        $icons = [
                                            'Pending' => 'fa-clock',
                                            'Disetujui' => 'fa-check-circle',
                                            'Ditolak' => 'fa-times-circle'
                                        ];
                                        $icon = $icons[$status] ?? 'fa-question-circle';
                                        ?>
                                        <span class="inline-flex items-center gap-1 px-3 py-1.5 bg-<?= $color ?>-50 text-<?= $color ?>-600 rounded-lg text-[10px] font-black uppercase border border-<?= $color ?>-100">
                                            <i class="fas <?= $icon ?>"></i> <?= $status ?>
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

<!-- ============================================================ -->
<!-- MODAL: Tambah/Edit Jenis Cuti -->
<!-- ============================================================ -->
<div id="modalLeaveType" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalLeaveType')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-lg shadow-2xl animate-scale-up overflow-hidden">
            <div class="bg-gradient-to-r from-indigo-500 to-indigo-600 px-8 py-6" id="ltModalHeader">
                <div class="flex justify-between items-center">
                    <h3 class="text-xl font-bold text-white flex items-center gap-3" id="ltModalTitle">
                        <div class="w-10 h-10 bg-white/20 rounded-xl flex items-center justify-center">
                            <i class="fas fa-plus"></i>
                        </div>
                        Tambah Jenis Cuti
                    </h3>
                    <button onclick="closeModal('modalLeaveType')" class="text-white/70 hover:text-white text-xl">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <p class="text-indigo-100 text-sm mt-2" id="ltModalDesc">Tambahkan referensi jenis cuti baru</p>
            </div>

            <form action="" method="POST" class="p-8 space-y-5">
                <input type="hidden" name="action" value="save_leave_type">
                <input type="hidden" name="lt_edit_id" id="lt_edit_id" value="">

                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-2">Nama Jenis Cuti</label>
                    <input type="text" name="lt_name" id="lt_name" required placeholder="Contoh: Cuti Menikah"
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 outline-none">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-2">Jatah Default (Hari)</label>
                        <input type="number" name="lt_default_days" id="lt_default_days" value="0" min="0" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-indigo-500/10 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-2">Urutan</label>
                        <input type="number" name="lt_sort_order" id="lt_sort_order" value="0" min="0"
                            class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-indigo-500/10 outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-2">Deskripsi (Opsional)</label>
                    <textarea name="lt_description" id="lt_description" rows="2"
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-indigo-500/10 outline-none resize-none"
                        placeholder="Keterangan singkat..."></textarea>
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="closeModal('modalLeaveType')"
                        class="px-6 py-3 rounded-xl font-medium text-gray-500 hover:bg-gray-50">Batal</button>
                    <button type="submit" <?= !$can_leave_create && !$can_leave_update ? 'disabled class="px-8 py-3 rounded-xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed"' : 'class="px-8 py-3 rounded-xl bg-indigo-500 text-white font-bold shadow-lg shadow-indigo-500/20 hover:bg-indigo-600 active:scale-95 transition-all"' ?>>
                        <i class="fas fa-save mr-2"></i>Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- MODAL: Import CSV -->
<!-- ============================================================ -->
<div id="modalImport" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity"
            onclick="closeModal('modalImport')"></div>
        <div class="relative bg-white rounded-[2.5rem] w-full max-w-lg p-10 shadow-2xl animate-scale-up text-center">
            <div class="w-24 h-24 rounded-[2rem] bg-emerald-50 text-emerald-500 flex items-center justify-center text-4xl mx-auto mb-6 shadow-sm">
                <i class="fas fa-file-csv"></i>
            </div>
            <h3 class="text-2xl font-black text-gray-800 mb-3 tracking-tight">Import Data Cuti</h3>
            <p class="text-gray-400 font-medium text-sm leading-relaxed mb-8 px-4">
                Format CSV: <code class="bg-gray-100 px-2 py-0.5 rounded text-xs">id_pegawai, leave_type_id, sisa_cuti, jatah_cuti</code>
            </p>
            <form action="" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="import_cuti" value="1">
                <div class="mb-4">
                    <label class="flex flex-col items-center justify-center w-full h-32 border-2 border-dashed border-gray-200 rounded-3xl cursor-pointer hover:bg-emerald-50/30 hover:border-emerald-300 transition-all group relative overflow-hidden">
                        <div class="flex flex-col items-center justify-center pt-5 pb-6 relative z-10">
                            <i class="fas fa-cloud-upload-alt text-2xl text-gray-300 group-hover:text-emerald-500 mb-3 transition-colors transform group-hover:scale-110 duration-300"></i>
                            <p class="text-sm text-gray-400 font-bold group-hover:text-emerald-600 transition-colors">Pilih File CSV</p>
                        </div>
                        <input type="file" name="file_csv" accept=".csv" required class="hidden" onchange="updateFileName(this)">
                    </label>
                    <p id="fileNameDisplay" class="text-xs text-emerald-600 font-bold mt-3 min-h-[1.25rem]"></p>
                </div>
                <div class="flex justify-center gap-4 border-t border-gray-100 pt-8">
                    <button type="button" onclick="closeModal('modalImport')"
                        class="px-8 py-4 rounded-2xl font-bold text-gray-400 hover:text-gray-600 hover:bg-gray-50 transition-all text-xs uppercase tracking-wider">Batal</button>
                    <button type="submit" <?= !$can_leave_create ? 'disabled class="px-10 py-4 rounded-2xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed text-xs uppercase tracking-wider"' : 'class="px-10 py-4 rounded-2xl bg-emerald-500 text-white font-bold shadow-xl shadow-emerald-500/20 hover:bg-emerald-600 transition-all transform active:scale-95 text-xs uppercase tracking-wider"' ?>>Proses Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- MODAL: Tambah/Edit Data Cuti per Pegawai -->
<!-- ============================================================ -->
<div id="modalTambah" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalTambah')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-lg shadow-2xl animate-scale-up overflow-hidden">
            <div class="bg-gradient-to-r from-blue-500 to-blue-600 px-8 py-6">
                <div class="flex justify-between items-center">
                    <h3 class="text-xl font-bold text-white flex items-center gap-3">
                        <div class="w-10 h-10 bg-white/20 rounded-xl flex items-center justify-center">
                            <i class="fas fa-plus"></i>
                        </div>
                        Tambah Data Cuti
                    </h3>
                    <button onclick="closeModal('modalTambah')" class="text-white/70 hover:text-white text-xl">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <p class="text-blue-100 text-sm mt-2">Set saldo cuti per pegawai per jenis</p>
            </div>

            <form action="" method="POST" class="p-8 space-y-5">
                <input type="hidden" name="action" value="save_leave">

                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-2">Pilih Pegawai</label>
                    <select name="employee_id" id="modal-employee" required
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none">
                        <option value="">-- Pilih Pegawai --</option>
                        <?php foreach ($employees as $e): ?>
                            <option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['full_name']) ?>
                                (<?= $e['niy'] ?? '-' ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-2">Jenis Cuti</label>
                    <select name="leave_type_id" required
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-blue-500/10 outline-none">
                        <option value="">-- Pilih Jenis --</option>
                        <?php foreach ($leave_types as $lt): ?>
                            <?php if ($lt['is_active']): ?>
                                <option value="<?= $lt['id'] ?>"><?= htmlspecialchars($lt['name']) ?> (<?= $lt['default_days'] ?> hari)</option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-2">Jatah Cuti</label>
                        <input type="number" name="annual_leave" id="modal-annual" value="12" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-blue-500/10 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-2">Sisa Cuti</label>
                        <input type="number" name="remaining_leave" id="modal-remaining" value="12" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 focus:ring-4 focus:ring-blue-500/10 outline-none">
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="closeModal('modalTambah')"
                        class="px-6 py-3 rounded-xl font-medium text-gray-500 hover:bg-gray-50">Batal</button>
                    <button type="submit" <?= !$can_leave_update ? 'disabled class="px-8 py-3 rounded-xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed"' : 'class="px-8 py-3 rounded-xl bg-blue-500 text-white font-bold shadow-lg shadow-blue-500/20 hover:bg-blue-600 active:scale-95 transition-all"' ?>>
                        <i class="fas fa-save mr-2"></i>Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const activeLeaveTypes = <?= $tab == 'data'
        ? json_encode(array_map(static function ($lt) {
            return [
                'id' => (int) $lt['id'],
                'name' => (string) $lt['name'],
                'default_days' => (int) $lt['default_days']
            ];
        }, $active_types), JSON_UNESCAPED_UNICODE)
        : '[]' ?>;

    // Init Tom Select
    document.addEventListener('DOMContentLoaded', function () {
        const selectPegawai = document.getElementById('select-pegawai');
        if (selectPegawai) {
            new TomSelect('#select-pegawai', {
                create: false,
                sortField: { field: "text", direction: "asc" },
                placeholder: "-- Pilih Pegawai --"
            });
        }
    });

    // Modal Functions
    function openModal(id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }
    }

    function closeModal(id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.classList.add('hidden');
            document.body.style.overflow = 'auto';
        }
    }

    function updateFileName(input) {
        const display = document.getElementById('fileNameDisplay');
        if (input.files && input.files[0]) {
            display.textContent = input.files[0].name;
        } else {
            display.textContent = '';
        }
    }

    function openCustomCutiModal(data) {
        const employeeId = parseInt(data.employee_id || 0, 10);
        if (!employeeId) return;

        document.getElementById('customCutiEmployeeId').value = employeeId;
        document.getElementById('customCutiEmployeeMeta').textContent = `${data.name || '-'} • ${data.unit || '-'} • ${data.niy || '-'}`;

        const balanceMap = {};
        const balances = Array.isArray(data.balances) ? data.balances : [];
        balances.forEach((b) => {
            const typeId = parseInt(b.leave_type_id || 0, 10);
            if (typeId > 0) {
                balanceMap[typeId] = b;
            }
        });

        let rowsHtml = '';
        activeLeaveTypes.forEach((type) => {
            const current = balanceMap[type.id] || null;
            const annual = current ? parseInt(current.annual_leave || 0, 10) : parseInt(type.default_days || 0, 10);
            const remaining = current ? parseInt(current.remaining_leave || 0, 10) : annual;

            rowsHtml += `
                <tr>
                    <td class="px-4 py-3">
                        <p class="text-sm font-bold text-gray-700">${type.name}</p>
                        <p class="text-[10px] text-gray-400">Default: ${type.default_days} hari</p>
                    </td>
                    <td class="px-4 py-3 text-center">
                        <input type="number" min="0" name="annual_leave[${type.id}]"
                            value="${Number.isNaN(annual) ? 0 : annual}"
                            class="w-24 px-2.5 py-2 rounded-lg border border-gray-200 bg-gray-50 text-center text-sm font-semibold focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 outline-none">
                    </td>
                    <td class="px-4 py-3 text-center">
                        <input type="number" min="0" name="remaining_leave[${type.id}]"
                            value="${Number.isNaN(remaining) ? 0 : remaining}"
                            class="w-24 px-2.5 py-2 rounded-lg border border-gray-200 bg-gray-50 text-center text-sm font-semibold focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 outline-none">
                    </td>
                </tr>
            `;
        });

        if (!rowsHtml) {
            rowsHtml = `
                <tr>
                    <td colspan="3" class="px-4 py-8 text-center text-sm text-gray-400 italic">
                        Belum ada jenis cuti aktif.
                    </td>
                </tr>
            `;
        }

        document.getElementById('customCutiRows').innerHTML = rowsHtml;
        openModal('modalCustomCuti');
    }

    // Leave Type Modal Functions
    function resetLTModal() {
        document.getElementById('lt_edit_id').value = '';
        document.getElementById('lt_name').value = '';
        document.getElementById('lt_default_days').value = 0;
        document.getElementById('lt_sort_order').value = 0;
        document.getElementById('lt_description').value = '';
        document.getElementById('ltModalTitle').innerHTML = '<div class="w-10 h-10 bg-white/20 rounded-xl flex items-center justify-center"><i class="fas fa-plus"></i></div>Tambah Jenis Cuti';
        document.getElementById('ltModalDesc').textContent = 'Tambahkan referensi jenis cuti baru';
    }

    function editLT(data) {
        document.getElementById('lt_edit_id').value = data.id;
        document.getElementById('lt_name').value = data.name;
        document.getElementById('lt_default_days').value = data.default_days;
        document.getElementById('lt_sort_order').value = data.sort_order;
        document.getElementById('lt_description').value = data.description || '';
        document.getElementById('ltModalTitle').innerHTML = '<div class="w-10 h-10 bg-white/20 rounded-xl flex items-center justify-center"><i class="fas fa-edit"></i></div>Edit Jenis Cuti';
        document.getElementById('ltModalDesc').textContent = 'Edit referensi jenis cuti';
        openModal('modalLeaveType');
    }

    // Data Cuti Modal
    function resetTambahModal() {
        document.getElementById('modal-employee').value = '';
        document.getElementById('modal-annual').value = 12;
        document.getElementById('modal-remaining').value = 12;
    }

    // Detail Cuti Modal
    function showDetailCuti(data) {
        document.getElementById('detailCutiName').textContent = data.name;
        document.getElementById('detailCutiUnit').textContent = data.unit + ' · ' + data.niy;
        document.getElementById('detailCutiSisa').textContent = data.total_sisa;
        document.getElementById('detailCutiJatah').textContent = data.total_jatah;
        document.getElementById('detailCutiTerpakai').textContent = data.total_jatah - data.total_sisa;

        const list = document.getElementById('detailCutiList');
        if (!data.balances || data.balances.length === 0) {
            list.innerHTML = '<p class="text-center text-gray-300 py-6 text-sm italic">Belum ada saldo cuti</p>';
        } else {
            list.innerHTML = data.balances.map(b => {
                const sisa = parseInt(b.remaining_leave);
                const jatah = parseInt(b.annual_leave);
                const terpakai = jatah - sisa;
                const persen = jatah > 0 ? ((terpakai / jatah) * 100) : 0;
                const colorClass = sisa > (jatah / 2) ? 'text-emerald-600 bg-emerald-50' : (sisa > 0 ? 'text-orange-600 bg-orange-50' : 'text-rose-600 bg-rose-50');
                const barColor = sisa > (jatah / 2) ? '#10B981' : (sisa > 0 ? '#F59E0B' : '#EF4444');
                
                return `
                    <div class="flex items-center justify-between p-3 rounded-xl bg-gray-50/80 hover:bg-gray-50 transition-colors">
                        <div class="flex-1 min-w-0 mr-3">
                            <p class="text-xs font-bold text-gray-700 truncate">${b.type_name}</p>
                            <div class="flex items-center gap-2 mt-1.5">
                                <div class="flex-1 h-1.5 bg-gray-200 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full transition-all" style="width: ${persen}%; background: ${barColor};"></div>
                                </div>
                                <span class="text-[10px] font-bold text-gray-400 whitespace-nowrap">${terpakai}/${jatah}</span>
                            </div>
                        </div>
                        <div class="text-center shrink-0 ml-2">
                            <span class="inline-flex items-center px-3 py-1.5 rounded-xl text-sm font-black ${colorClass}">
                                ${sisa}
                            </span>
                            <div class="text-[9px] font-bold text-gray-300 mt-0.5">sisa</div>
                        </div>
                    </div>
                `;
            }).join('');
        }

        openModal('modalDetailCuti');
    }
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
