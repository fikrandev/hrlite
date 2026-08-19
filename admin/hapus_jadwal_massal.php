<?php
/**
 * SIMS - Hapus Massal Jadwal Guru
 * Digunakan untuk mereset seluruh data jadwal mengajar.
 */

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(array_values(array_unique(array_merge(admin_panel_roles(), ['Waka Kurikulum']))));
check_permission('journal_guru', 'delete');

$error = '';
$success = '';

// Fetch teachers for dropdown
$teachers = $pdo->query("SELECT id, full_name FROM employees WHERE employment_type = 'Guru' ORDER BY full_name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
    verify_csrf($_POST['csrf_token'] ?? '');
    
    if (isset($_POST['delete_all']) && $_POST['delete_all'] === 'yes') {
        try {
            $pdo->beginTransaction();
            
            $unit = $_POST['unit'] ?? '';
            $employee_id = $_POST['employee_id'] ?? '';
            
            $conditions = [];
            $params = [];
            
            if (!empty($unit)) {
                $conditions[] = "unit = ?";
                $params[] = $unit;
            }
            if (!empty($employee_id)) {
                $conditions[] = "employee_id = ?";
                $params[] = $employee_id;
            }
            
            $whereClause = "";
            if (!empty($conditions)) {
                $whereClause = " WHERE " . implode(" AND ", $conditions);
            }
            
            if (empty($whereClause)) {
                // 1. Hapus delegasi terlebih dahulu (foreign key atau kaitan logis)
                $pdo->exec("DELETE FROM teacher_schedule_delegations");
                
                // 2. Hapus jadwal utama
                $pdo->exec("DELETE FROM teacher_schedules");
                
                // 3. Optional: Reset auto increment
                $pdo->exec("ALTER TABLE teacher_schedules AUTO_INCREMENT = 1");
                $pdo->exec("ALTER TABLE teacher_schedule_delegations AUTO_INCREMENT = 1");
                
                $msg = 'Seluruh jadwal guru berhasil dihapus.';
            } else {
                $stmt = $pdo->prepare("DELETE FROM teacher_schedule_delegations WHERE schedule_id IN (SELECT id FROM teacher_schedules" . $whereClause . ")");
                $stmt->execute($params);
                
                $stmt2 = $pdo->prepare("DELETE FROM teacher_schedules" . $whereClause);
                $stmt2->execute($params);
                
                $msgParts = [];
                if (!empty($unit)) $msgParts[] = "unit " . htmlspecialchars($unit);
                if (!empty($employee_id)) {
                    $stmt3 = $pdo->prepare("SELECT full_name FROM employees WHERE id = ?");
                    $stmt3->execute([$employee_id]);
                    $teacherName = $stmt3->fetchColumn();
                    $msgParts[] = "guru " . htmlspecialchars($teacherName);
                }
                $msg = 'Jadwal ' . implode(' dan ', $msgParts) . ' berhasil dihapus.';
            }
            
            $pdo->commit();
            redirect(APP_URL . '/admin/jurnal_guru.php?tab=jadwal', 'success', $msg);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = "Gagal menghapus data. Silakan coba lagi atau hubungi administrator.";
            if (function_exists('sims_log')) {
                sims_log('HAPUS_JADWAL_ERROR', $e->getMessage());
            }
        }
    } else {
        $error = "Silakan centang konfirmasi untuk melanjutkan.";
    }
}

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>

<div class="max-w-2xl mx-auto mt-10">
    <div class="bg-white rounded-3xl border border-rose-100 shadow-xl overflow-hidden">
        <div class="bg-rose-500 p-8 text-center text-white">
            <div class="w-20 h-20 bg-white/20 rounded-full flex items-center justify-center mx-auto mb-4 backdrop-blur-sm">
                <i class="fas fa-exclamation-triangle text-3xl"></i>
            </div>
            <h1 class="text-2xl font-black uppercase tracking-tight">Hapus Semua Jadwal?</h1>
            <p class="text-rose-100 mt-2 font-medium">Tindakan ini akan menghapus seluruh data jadwal mengajar guru secara permanen dari sistem.</p>
        </div>

        <div class="p-8">
            <?php if ($error): ?>
                <div class="mb-6 p-4 rounded-2xl bg-rose-50 border border-rose-100 text-rose-600 text-sm font-bold flex items-center gap-3">
                    <i class="fas fa-circle-exclamation text-lg"></i>
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="space-y-6 text-center">
                <?= csrf_field() ?>
                
                <div class="bg-slate-50 rounded-2xl p-6 border border-slate-100 text-left">
                    <label class="block text-sm font-bold text-slate-700 mb-2">Pilih Unit (Opsional)</label>
                    <select name="unit" id="unitSelect" class="w-full px-4 py-3 rounded-xl border border-slate-200 font-bold focus:ring-2 focus:ring-rose-500/20 outline-none transition-all mb-4 bg-white" onchange="updateWarningText()">
                        <option value="">-- Semua Unit --</option>
                        <option value="PAUD">PAUD</option>
                        <option value="TK">TK</option>
                        <option value="SD">SD</option>
                        <option value="SMP">SMP</option>
                        <option value="SMA">SMA</option>
                        <option value="SMK">SMK</option>
                    </select>

                    <label class="block text-sm font-bold text-slate-700 mb-2 mt-4">Pilih Guru (Opsional)</label>
                    <select name="employee_id" id="employeeSelect" class="w-full px-4 py-3 rounded-xl border border-slate-200 font-bold focus:ring-2 focus:ring-rose-500/20 outline-none transition-all mb-4 bg-white" onchange="updateWarningText()">
                        <option value="">-- Semua Guru --</option>
                        <?php foreach($teachers as $t): ?>
                        <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label class="flex items-center gap-3 cursor-pointer group mt-6">
                        <input type="checkbox" name="delete_all" value="yes" required class="w-6 h-6 rounded-lg border-slate-300 text-rose-600 focus:ring-rose-500">
                        <span id="warningText" class="text-sm font-black text-slate-700 uppercase tracking-wide group-hover:text-rose-600 transition-colors">
                            Ya, Saya yakin ingin menghapus SEMUA jadwal guru.
                        </span>
                    </label>
                </div>

                <div class="flex flex-col sm:flex-row gap-3 justify-center">
                    <a href="<?= APP_URL ?>/admin/jurnal_guru.php?tab=jadwal" class="px-8 py-4 rounded-2xl bg-slate-100 text-slate-600 text-sm font-black uppercase tracking-widest hover:bg-slate-200 transition-colors">
                        Batal
                    </a>
                    <button type="submit" name="confirm_delete" class="px-8 py-4 rounded-2xl bg-rose-600 text-white text-sm font-black uppercase tracking-widest hover:bg-rose-700 shadow-lg shadow-rose-200 transition-all active:scale-95">
                        HAPUS SEKARANG
                    </button>
                </div>
            </form>
        </div>
        
        <div class="p-6 bg-slate-50 border-t border-slate-100 text-center">
            <p class="text-[0.65rem] font-bold text-slate-400 uppercase tracking-[0.2em]">Peringatan: Data yang sudah dihapus tidak dapat dikembalikan lagi.</p>
        </div>
    </div>
</div>

<script>
function updateWarningText() {
    const unit = document.getElementById('unitSelect').value;
    const empSelect = document.getElementById('employeeSelect');
    const employeeId = empSelect.value;
    const employeeText = empSelect.options[empSelect.selectedIndex]?.text || '';
    
    const textSpan = document.getElementById('warningText');
    
    if (unit === '' && employeeId === '') {
        textSpan.textContent = 'Ya, Saya yakin ingin menghapus SEMUA jadwal guru.';
        textSpan.classList.add('text-rose-600');
    } else {
        let msg = 'Ya, Saya yakin ingin menghapus jadwal guru ';
        let parts = [];
        if (unit !== '') parts.push('unit ' + unit);
        if (employeeId !== '') parts.push('atas nama ' + employeeText);
        
        textSpan.textContent = msg + parts.join(' dan ') + '.';
        textSpan.classList.remove('text-rose-600');
    }
}

document.addEventListener('DOMContentLoaded', function() {
    if(typeof TomSelect !== 'undefined') {
        new TomSelect('#employeeSelect', {
            create: false,
            sortField: {
                field: "text",
                direction: "asc"
            },
            onChange: function() {
                updateWarningText();
            }
        });
    }
});
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
