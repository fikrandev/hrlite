<?php
$page_title = 'Jurnal Staff';
$active_menu = 'jurnal_staff';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('journal_staff', 'view');
$can_js_create = user_can('journal_staff', 'create', true);
$can_js_update = user_can('journal_staff', 'update', true);
$can_js_delete = user_can('journal_staff', 'delete', true);

$tab = isset($_GET['tab']) ? $_GET['tab'] : 'proker';

// -- Create Tables if not exist --
$pdo->exec("CREATE TABLE IF NOT EXISTS staff_prokers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    start_date DATE,
    end_date DATE,
    status ENUM('Pending', 'In Progress', 'Completed', 'Cancelled') DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS staff_tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    proker_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    deadline DATE,
    status ENUM('Pending', 'In Progress', 'Completed', 'Overdue') DEFAULT 'Pending',
    score INT DEFAULT 0,
    admin_notes TEXT,
    completed_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (proker_id) REFERENCES staff_prokers(id) ON DELETE CASCADE
)");

// Fetch Staff
$employees = $pdo->query("SELECT id, niy, full_name, employment_unit FROM employees WHERE status = 'Aktif' ORDER BY full_name ASC")->fetchAll();

// Helper Function: Sync Proker Status
function syncProkerStatus($pdo, $proker_id)
{
    $stmt = $pdo->prepare("SELECT status FROM staff_tasks WHERE proker_id = ?");
    $stmt->execute([$proker_id]);
    $tasks = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($tasks)) {
        $newStatus = 'Pending';
    } else {
        $allCompleted = true;
        $anyInProgress = false;
        $anyCompleted = false;

        foreach ($tasks as $s) {
            if ($s != 'Completed')
                $allCompleted = false;
            if ($s == 'In Progress')
                $anyInProgress = true;
            if ($s == 'Completed')
                $anyCompleted = true;
        }

        if ($allCompleted) {
            $newStatus = 'Completed';
        } elseif ($anyInProgress || $anyCompleted) {
            $newStatus = 'In Progress';
        } else {
            $newStatus = 'Pending';
        }
    }

    $stmt = $pdo->prepare("UPDATE staff_prokers SET status = ? WHERE id = ?");
    $stmt->execute([$newStatus, $proker_id]);
}

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_proker'])) {
        ensure_can('journal_staff', 'create', 'jurnal_staff.php?tab=proker');
        try {
            $stmt = $pdo->prepare("INSERT INTO staff_prokers (employee_id, title, description, start_date, end_date) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([
                $_POST['employee_id'],
                $_POST['title'],
                $_POST['description'],
                $_POST['start_date'],
                $_POST['end_date']
            ]);
            redirect('jurnal_staff.php?tab=proker', 'success', 'Proker berhasil ditambahkan!');
        } catch (Exception $e) {
            redirect('jurnal_staff.php?tab=proker', 'error', 'Gagal: ' . $e->getMessage());
        }
    }

    if (isset($_POST['update_proker'])) {
        ensure_can('journal_staff', 'update', 'jurnal_staff.php?tab=proker');
        try {
            $stmt = $pdo->prepare("UPDATE staff_prokers SET employee_id = ?, title = ?, description = ?, start_date = ?, end_date = ? WHERE id = ?");
            $stmt->execute([
                $_POST['employee_id'],
                $_POST['title'],
                $_POST['description'],
                $_POST['start_date'],
                $_POST['end_date'],
                $_POST['proker_id']
            ]);
            redirect('jurnal_staff.php?tab=proker', 'success', 'Proker berhasil diperbarui!');
        } catch (Exception $e) {
            redirect('jurnal_staff.php?tab=proker', 'error', 'Gagal update: ' . $e->getMessage());
        }
    }

    if (isset($_POST['delete_proker'])) {
        ensure_can('journal_staff', 'delete', 'jurnal_staff.php?tab=proker');
        try {
            $stmt = $pdo->prepare("DELETE FROM staff_prokers WHERE id = ?");
            $stmt->execute([$_POST['proker_id']]);
            redirect('jurnal_staff.php?tab=proker', 'success', 'Proker berhasil dihapus!');
        } catch (Exception $e) {
            redirect('jurnal_staff.php?tab=proker', 'error', 'Gagal hapus: ' . $e->getMessage());
        }
    }

    if (isset($_POST['add_task'])) {
        ensure_can('journal_staff', 'create', 'jurnal_staff.php?tab=timeline');
        try {
            $stmt = $pdo->prepare("INSERT INTO staff_tasks (proker_id, title, description, deadline) VALUES (?, ?, ?, ?)");
            $stmt->execute([
                $_POST['proker_id'],
                $_POST['title'],
                $_POST['description'],
                $_POST['deadline']
            ]);
            redirect('jurnal_staff.php?tab=timeline', 'success', 'Tugas berhasil ditambahkan!');
        } catch (Exception $e) {
            redirect('jurnal_staff.php?tab=timeline', 'error', 'Gagal: ' . $e->getMessage());
        }
    }


    if (isset($_POST['update_task'])) {
        ensure_can('journal_staff', 'update', 'jurnal_staff.php?tab=timeline');
        try {
            $stmt = $pdo->prepare("UPDATE staff_tasks SET title = ?, description = ?, deadline = ? WHERE id = ?");
            $stmt->execute([
                $_POST['title'],
                $_POST['description'],
                $_POST['deadline'],
                $_POST['task_id']
            ]);
            redirect('jurnal_staff.php?tab=timeline&proker_id=' . $_POST['proker_id'], 'success', 'Tugas berhasil diperbarui!');
        } catch (Exception $e) {
            redirect('jurnal_staff.php?tab=timeline', 'error', 'Gagal update tugas: ' . $e->getMessage());
        }
    }

    if (isset($_POST['delete_task'])) {
        ensure_can('journal_staff', 'delete', 'jurnal_staff.php?tab=timeline');
        try {
            $stmt = $pdo->prepare("DELETE FROM staff_tasks WHERE id = ?");
            $stmt->execute([$_POST['task_id']]);
            syncProkerStatus($pdo, $_POST['proker_id']);
            redirect('jurnal_staff.php?tab=timeline&proker_id=' . $_POST['proker_id'], 'success', 'Tugas berhasil dihapus!');
        } catch (Exception $e) {
            redirect('jurnal_staff.php?tab=timeline', 'error', 'Gagal hapus tugas: ' . $e->getMessage());
        }
    }

    if (isset($_POST['update_task_status'])) {
        ensure_can('journal_staff', 'update', 'jurnal_staff.php?tab=timeline');
        try {
            $status = $_POST['status'];
            $score = 0;
            $completed_at = null;

            if ($status == 'Completed') {
                $stmt = $pdo->prepare("SELECT deadline FROM staff_tasks WHERE id = ?");
                $stmt->execute([$_POST['task_id']]);
                $task = $stmt->fetch();
                $completed_at = date('Y-m-d H:i:s');
                if ($task) {
                    $deadline = $task['deadline'];
                    $today = date('Y-m-d');
                    $score = ($today <= $deadline) ? 100 : 0;
                }
            }

            $stmt = $pdo->prepare("UPDATE staff_tasks SET status = ?, completed_at = ?, score = ? WHERE id = ?");
            $stmt->execute([$status, $completed_at, $score, $_POST['task_id']]);

            syncProkerStatus($pdo, $_POST['proker_id']);

            $msg = ($status == 'Completed') ?
                ($score == 100 ? 'Tugas selesai tepat waktu! (Nilai: 100)' : 'Tugas selesai terlambat. (Nilai: 0)') :
                'Status tugas diperbarui!';

            redirect('jurnal_staff.php?tab=timeline&proker_id=' . $_POST['proker_id'], 'success', $msg);
        } catch (Exception $e) {
            redirect('jurnal_staff.php?tab=timeline', 'error', 'Gagal update status: ' . $e->getMessage());
        }
    }

    if (isset($_POST['mark_task_complete'])) {
        ensure_can('journal_staff', 'update', 'jurnal_staff.php?tab=timeline');
        try {
            // Fetch task deadline first
            $stmt = $pdo->prepare("SELECT deadline FROM staff_tasks WHERE id = ?");
            $stmt->execute([$_POST['task_id']]);
            $task = $stmt->fetch();

            if ($task) {
                $deadline = $task['deadline'];
                $today = date('Y-m-d');
                $score = ($today <= $deadline) ? 100 : 0;

                $stmt = $pdo->prepare("UPDATE staff_tasks SET status = 'Completed', completed_at = NOW(), score = ? WHERE id = ?");
                $stmt->execute([$score, $_POST['task_id']]);

                $msg = $score == 100 ? 'Tugas selesai tepat waktu! (Nilai: 100)' : 'Tugas selesai terlambat. (Nilai: 0)';
                redirect('jurnal_staff.php?tab=timeline&proker_id=' . $_POST['proker_id'], 'success', $msg);
            }
        } catch (Exception $e) {
            redirect('jurnal_staff.php?tab=timeline', 'error', 'Gagal update status: ' . $e->getMessage());
        }
    }

    if (isset($_POST['update_score'])) {
        ensure_can('journal_staff', 'update', 'jurnal_staff.php?tab=penilaian');
        try {
            $stmt = $pdo->prepare("UPDATE staff_tasks SET score = ?, admin_notes = ? WHERE id = ?");
            $stmt->execute([$_POST['score'], $_POST['admin_notes'], $_POST['task_id']]);
            redirect('jurnal_staff.php?tab=penilaian', 'success', 'Nilai berhasil disimpan!');
        } catch (Exception $e) {
            redirect('jurnal_staff.php?tab=penilaian', 'error', 'Gagal menyimpan nilai: ' . $e->getMessage());
        }
    }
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
        border: 1px solid #e5e7eb !important;
    }

    .ts-dropdown {
        border-radius: 1rem !important;
        z-index: 50 !important;
    }
</style>
<style>
    /* Custom Scrollbar for Timeline */
    .timeline-scroll {
        scrollbar-width: thin;
        scrollbar-color: #f97316 #fed7aa;
    }

    /* Webkit (Chrome/Safari/Edge) */
    .timeline-scroll::-webkit-scrollbar {
        height: 12px;
        /* Horizontal scrollbar height */
        width: 12px;
        /* Vertical scrollbar width */
    }

    .timeline-scroll::-webkit-scrollbar-track {
        background: #fed7aa;
        border-radius: 10px;
    }

    .timeline-scroll::-webkit-scrollbar-thumb {
        background: #f97316;
        border-radius: 10px;
        border: 2px solid #fed7aa;
    }

    .timeline-scroll::-webkit-scrollbar-thumb:hover {
        background: #ea580c;
    }

    /* Additional spacing for the table to not be hidden by scrollbar */
    .timeline-scroll table {
        padding-bottom: 5px;
    }
</style>

<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800">Jurnal Staff & Proker</h1>
            <p class="text-gray-500 font-medium mt-1">Manajemen Program Kerja, Tugas, dan Penilaian Staff.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <?php if ($can_js_create): ?>
                <button onclick="openModal('modalAddProker')"
                    class="bg-blue-500 hover:bg-blue-600 text-white font-bold py-3 px-6 rounded-2xl shadow-lg shadow-blue-500/20 active:scale-95 transition-all flex items-center">
                    <i class="fas fa-plus-circle mr-2"></i> Buat Proker
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-col md:flex-row gap-4">
        <div class="flex space-x-1 bg-white p-1 rounded-2xl shadow-sm border border-gray-100 w-full md:w-auto">
            <a href="?tab=proker"
                class="px-6 py-2.5 rounded-xl font-bold text-sm transition-all <?= $tab == 'proker' ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                Daftar Proker
            </a>
            <a href="?tab=timeline"
                class="px-6 py-2.5 rounded-xl font-bold text-sm transition-all <?= $tab == 'timeline' ? 'bg-orange-500 text-white shadow-lg shadow-orange-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                Timeline & Tugas
            </a>
            <a href="?tab=penilaian"
                class="px-6 py-2.5 rounded-xl font-bold text-sm transition-all <?= $tab == 'penilaian' ? 'bg-emerald-500 text-white shadow-lg shadow-emerald-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                Penilaian Staff
            </a>
        </div>
    </div>

    <!-- CONTENT: DAFTAR PROKER -->
    <?php if ($tab == 'proker'): ?>
        <?php
        $prokers = $pdo->query("SELECT sp.*, e.full_name, e.niy 
                               FROM staff_prokers sp 
                               JOIN employees e ON sp.employee_id = e.id 
                               ORDER BY sp.created_at DESC")->fetchAll();
        ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                <h3 class="font-bold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-list-alt text-blue-500"></i> Data Program Kerja
                </h3>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="bg-gray-50/50 border-b border-gray-100">
                        <tr>
                            <th class="px-8 py-4 text-xs font-bold text-gray-500 uppercase">Staff</th>
                            <th class="px-8 py-4 text-xs font-bold text-gray-500 uppercase">Judul Proker</th>
                            <th class="px-8 py-4 text-xs font-bold text-gray-500 uppercase text-center">Periode</th>
                            <th class="px-8 py-4 text-xs font-bold text-gray-500 uppercase text-center">Status</th>
                            <th class="px-8 py-4 text-xs font-bold text-gray-500 uppercase text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($prokers)): ?>
                            <tr>
                                <td colspan="5" class="px-8 py-10 text-center text-gray-400 font-medium">Belum ada data proker.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($prokers as $p): ?>
                                <tr class="hover:bg-gray-50/50 transition-colors">
                                    <td class="px-8 py-4">
                                        <div class="font-bold text-gray-800">
                                            <?= htmlspecialchars($p['full_name']) ?>
                                        </div>
                                        <div class="text-xs text-gray-400">NIY:
                                            <?= $p['niy'] ?? '-' ?>
                                        </div>
                                    </td>
                                    <td class="px-8 py-4">
                                        <div class="font-bold text-gray-800">
                                            <?= htmlspecialchars($p['title']) ?>
                                        </div>
                                        <div class="text-xs text-gray-500 line-clamp-1">
                                            <?= htmlspecialchars($p['description']) ?>
                                        </div>
                                    </td>
                                    <td class="px-8 py-4 text-center">
                                        <span class="text-xs font-medium bg-blue-50 text-blue-600 px-3 py-1 rounded-lg">
                                            <?= date('d M', strtotime($p['start_date'])) ?> -
                                            <?= date('d M Y', strtotime($p['end_date'])) ?>
                                        </span>
                                    </td>
                                    <td class="px-8 py-4 text-center">
                                        <?php
                                        $statusColor = match ($p['status']) {
                                            'Pending' => 'gray',
                                            'In Progress' => 'blue',
                                            'Completed' => 'emerald',
                                            'Cancelled' => 'red',
                                            default => 'gray'
                                        };
                                        ?>
                                        <span
                                            class="text-xs font-bold bg-<?= $statusColor ?>-100 text-<?= $statusColor ?>-600 px-3 py-1 rounded-full uppercase">
                                            <?= $p['status'] ?>
                                        </span>
                                    </td>
                                    <td class="px-8 py-4 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            <button onclick='openEditProkerModal(<?= json_encode($p) ?>)'
                                                class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 flex items-center justify-center transition-colors"
                                                title="Edit Proker">
                                                <i class="fas fa-edit"></i>
                                            </button>

                                            <form action="" method="POST" class="inline" id="delete-form-proker-<?= $p['id'] ?>">
                                                <input type="hidden" name="delete_proker" value="<?= $p['id'] ?>">
                                                <button type="button" onclick="confirmDeleteProker(<?= $p['id'] ?>)"
                                                    class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 flex items-center justify-center transition-colors"
                                                    title="Hapus Proker">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>

                                            <button
                                                class="w-8 h-8 rounded-lg bg-orange-50 text-orange-600 hover:bg-orange-100 flex items-center justify-center transition-colors"
                                                title="Lihat Tugas & Timeline"
                                                onclick="window.location.href='?tab=timeline&proker_id=<?= $p['id'] ?>'">
                                                <i class="fas fa-chart-gantt"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- CONTENT: TIMELINE & TUGAS -->
    <?php if ($tab == 'timeline'): ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <!-- Left: List Proker (Navigation) -->
            <div class="col-span-1 space-y-4">
                <div class="bg-white rounded-[2rem] p-6 shadow-xl shadow-gray-200/50 border border-gray-100">
                    <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <i class="fas fa-folder-open text-orange-500"></i> Pilih Proker
                    </h3>
                    <div class="space-y-3 max-h-[600px] overflow-y-auto pr-2 custom-scrollbar">
                        <?php
                        $allProkers = $pdo->query("SELECT sp.*, e.full_name FROM staff_prokers sp JOIN employees e ON sp.employee_id = e.id ORDER BY sp.created_at DESC")->fetchAll();
                        $selectedProkerId = $_GET['proker_id'] ?? ($allProkers[0]['id'] ?? null);
                        ?>
                        <?php if (empty($allProkers)): ?>
                            <p class="text-xs text-gray-400 text-center py-4">Belum ada proker.</p>
                        <?php else: ?>
                            <?php foreach ($allProkers as $p): ?>
                                <a href="?tab=timeline&proker_id=<?= $p['id'] ?>"
                                    class="block p-4 rounded-xl border transition-all hover:shadow-md <?= $selectedProkerId == $p['id'] ? 'bg-orange-50 border-orange-200 ring-2 ring-orange-500/20' : 'bg-gray-50 border-gray-100 hover:bg-white' ?>">
                                    <div class="font-bold text-gray-800 text-sm mb-1"><?= htmlspecialchars($p['title']) ?></div>
                                    <div class="text-xs text-gray-500 mb-2 flex items-center gap-1">
                                        <i class="fas fa-user-circle"></i> <?= htmlspecialchars($p['full_name']) ?>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span
                                            class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-white border border-gray-200 text-gray-500">
                                            <?= date('d M', strtotime($p['start_date'])) ?>
                                        </span>
                                        <?php
                                        // Count tasks
                                        $taskCount = $pdo->query("SELECT COUNT(*) FROM staff_tasks WHERE proker_id = {$p['id']}")->fetchColumn();
                                        $doneCount = $pdo->query("SELECT COUNT(*) FROM staff_tasks WHERE proker_id = {$p['id']} AND status = 'Completed'")->fetchColumn();
                                        $progress = $taskCount > 0 ? round(($doneCount / $taskCount) * 100) : 0;
                                        ?>
                                        <div class="flex items-center gap-1">
                                            <div class="w-16 h-1.5 bg-gray-200 rounded-full overflow-hidden">
                                                <div class="h-full bg-orange-500 rounded-full" style="width: <?= $progress ?>%">
                                                </div>
                                            </div>
                                            <span class="text-[10px] font-bold text-orange-600"><?= $progress ?>%</span>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right: Task List & Timeline -->
            <div class="col-span-1 md:col-span-2">
                <?php if ($selectedProkerId):
                    // Auto-sync status when viewing
                    syncProkerStatus($pdo, $selectedProkerId);

                    $activeProker = $pdo->query("SELECT * FROM staff_prokers WHERE id = $selectedProkerId")->fetch();
                    $tasks = $pdo->query("SELECT * FROM staff_tasks WHERE proker_id = $selectedProkerId ORDER BY deadline ASC")->fetchAll();
                    ?>
                    <div
                        class="bg-white rounded-[2rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden min-h-[600px]">
                        <!-- Header -->
                        <div class="px-8 py-6 border-b border-gray-100 bg-orange-50/10 flex justify-between items-center">
                            <div>
                                <h3 class="font-black text-gray-800 text-xl"><?= htmlspecialchars($activeProker['title']) ?>
                                </h3>
                                <p class="text-gray-500 text-sm mt-1"><?= htmlspecialchars($activeProker['description']) ?></p>
                            </div>
                            <button onclick="openModal('modalAddTask')"
                                class="bg-orange-500 hover:bg-orange-600 text-white text-sm font-bold py-2.5 px-5 rounded-xl shadow-lg shadow-orange-500/20 active:scale-95 transition-all flex items-center">
                                <i class="fas fa-plus mr-2"></i> Tambah Tugas
                            </button>
                        </div>


                        <!-- Task Card View -->
                        <div class="p-6">
                            <?php if (empty($tasks)): ?>
                                <div class="text-center py-20">
                                    <i class="fas fa-clipboard-list text-6xl text-gray-100 mb-4"></i>
                                    <p class="text-gray-400 font-medium">Belum ada tugas untuk proker ini.</p>
                                </div>
                            <?php else: ?>
                                <h4 class="font-bold text-gray-700 mb-4 flex items-center gap-2">
                                    <i class="fas fa-tasks text-orange-500"></i> Daftar Tugas
                                </h4>

                                <!-- Color Legend -->
                                <div class="flex items-center gap-6 mb-4 text-sm">
                                    <div class="flex items-center gap-2">
                                        <div class="w-4 h-4 bg-red-500 rounded"></div>
                                        <span class="text-gray-600 font-medium">Belum Mulai</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <div class="w-4 h-4 bg-orange-500 rounded"></div>
                                        <span class="text-gray-600 font-medium">Progress</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <div class="w-4 h-4 bg-emerald-500 rounded"></div>
                                        <span class="text-gray-600 font-medium">Selesai</span>
                                    </div>
                                </div>

                                <div class="space-y-3">
                                    <?php foreach ($tasks as $t):
                                        // Determine color based on status
                                        if ($t['status'] == 'Completed') {
                                            $bgColor = 'bg-emerald-50';
                                            $borderColor = 'border-l-emerald-500';
                                            $dotColor = 'bg-emerald-500';
                                        } elseif ($t['status'] == 'In Progress') {
                                            $bgColor = 'bg-orange-50';
                                            $borderColor = 'border-l-orange-500';
                                            $dotColor = 'bg-orange-500';
                                        } else {
                                            // Pending
                                            $bgColor = 'bg-red-50';
                                            $borderColor = 'border-l-red-500';
                                            $dotColor = 'bg-red-500';
                                        }
                                        ?>
                                        <div
                                            class="<?= $bgColor ?> rounded-xl border border-gray-100 border-l-4 <?= $borderColor ?> p-4 hover:shadow-md transition-all">
                                            <div class="flex items-center justify-between gap-4">
                                                <!-- Left: Task Info -->
                                                <div class="flex items-center gap-4 flex-1">
                                                    <div class="w-3 h-3 <?= $dotColor ?> rounded-full flex-shrink-0"></div>
                                                    <div class="flex-1">
                                                        <h4
                                                            class="font-bold text-gray-800 <?= $t['status'] == 'Completed' ? 'line-through text-gray-400' : '' ?>">
                                                            <?= htmlspecialchars($t['title']) ?>
                                                        </h4>
                                                        <p class="text-xs text-gray-500 mt-1 line-clamp-1">
                                                            <?= htmlspecialchars($t['description']) ?>
                                                        </p>
                                                    </div>
                                                </div>

                                                <!-- Middle: Deadline -->
                                                <div class="text-center flex-shrink-0">
                                                    <div class="text-[10px] font-bold text-gray-400 uppercase">Deadline</div>
                                                    <div
                                                        class="text-sm font-bold <?= strtotime($t['deadline']) < time() && $t['status'] != 'Completed' ? 'text-red-500' : 'text-gray-700' ?>">
                                                        <?= date('d M Y', strtotime($t['deadline'])) ?>
                                                    </div>
                                                </div>

                                                <!-- Right: Status Badge & Action -->
                                                <div class="flex items-center gap-2 flex-shrink-0">
                                                    <!-- Status Dropdown -->
                                                    <form action="" method="POST" class="inline">
                                                        <input type="hidden" name="update_task_status" value="1">
                                                        <input type="hidden" name="task_id" value="<?= $t['id'] ?>">
                                                        <input type="hidden" name="proker_id" value="<?= $selectedProkerId ?>">

                                                        <?php
                                                        $statusClass = match ($t['status']) {
                                                            'Completed' => 'bg-emerald-100 text-emerald-600',
                                                            'In Progress' => 'bg-orange-100 text-orange-600',
                                                            default => 'bg-red-100 text-red-600'
                                                        };
                                                        ?>
                                                        <select name="status" onchange="this.form.submit()"
                                                            class="text-xs font-bold px-3 py-1 rounded-full border-none outline-none cursor-pointer appearance-none <?= $statusClass ?> hover:brightness-95 transition-all text-center">
                                                            <option value="Pending" <?= $t['status'] == 'Pending' ? 'selected' : '' ?>>
                                                                Start</option>
                                                            <option value="In Progress" <?= $t['status'] == 'In Progress' ? 'selected' : '' ?>>Progress</option>
                                                            <option value="Completed" <?= $t['status'] == 'Completed' ? 'selected' : '' ?>>
                                                                Selesai</option>
                                                        </select>
                                                    </form>

                                                    <!-- Edit Button -->
                                                    <button onclick='openEditTaskModal(<?= json_encode($t) ?>)'
                                                        class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 flex items-center justify-center transition-colors"
                                                        title="Edit Tugas">
                                                        <i class="fas fa-edit"></i>
                                                    </button>

                                                    <!-- Delete Button -->
                                                    <form action="" method="POST" class="inline"
                                                        onsubmit="return confirm('Yakin ingin menghapus tugas ini?')">
                                                        <input type="hidden" name="delete_task" value="1">
                                                        <input type="hidden" name="task_id" value="<?= $t['id'] ?>">
                                                        <input type="hidden" name="proker_id" value="<?= $selectedProkerId ?>">
                                                        <button type="submit"
                                                            class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 flex items-center justify-center transition-colors"
                                                            title="Hapus Tugas">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div
                        class="h-full flex items-center justify-center bg-gray-50 rounded-[2rem] border border-dashed border-gray-300 min-h-[400px]">
                        <div class="text-center">
                            <i class="fas fa-mouse-pointer text-4xl text-gray-300 mb-4 animate-bounce"></i>
                            <p class="text-gray-400 font-bold">Pilih Proker di sebelah kiri untuk melihat detail.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Gantt Chart Timeline (Full Width) -->
        <?php if ($selectedProkerId && !empty($tasks)): ?>
            <div class="bg-white rounded-[2rem] shadow-xl shadow-gray-200/50 border border-gray-100 mt-6">
                <div class="px-8 py-5 border-b border-gray-100 bg-orange-50/30 rounded-t-[2rem]">
                    <h4 class="font-bold text-gray-800 flex items-center gap-2">
                        <i class="fas fa-chart-gantt text-orange-500"></i> Timeline Deadline -
                        <?= htmlspecialchars($activeProker['title']) ?>
                    </h4>
                </div>

                <?php
                // Calculate date range for the Gantt chart
                $startDate = new DateTime($activeProker['start_date']);
                $endDate = new DateTime($activeProker['end_date']);
                $endDate->modify('+1 day'); // Include end date
                $interval = new DateInterval('P1D');
                $dateRange = new DatePeriod($startDate, $interval, $endDate);
                $dates = iterator_to_array($dateRange);
                $today = new DateTime();
                $today->setTime(0, 0, 0);
                ?>

                <div
                    class="p-6 overflow-x-auto overflow-y-auto max-h-[500px] timeline-scroll relative rounded-b-[2rem] w-full max-w-full">
                    <table class="min-w-full text-sm border-separate border-spacing-0 whitespace-nowrap">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th
                                    class="text-left py-3 px-4 font-bold text-gray-600 bg-gray-50 sticky left-0 top-0 z-20 min-w-[200px] border-b border-gray-200">
                                    Tugas</th>
                                <?php foreach ($dates as $date): ?>
                                    <th
                                        class="text-center py-3 px-2 font-bold min-w-[50px] sticky top-0 z-10 bg-white border-b border-gray-200 <?= $date->format('Y-m-d') == $today->format('Y-m-d') ? 'bg-blue-100 text-blue-600 rounded-lg' : 'text-gray-400' ?>">
                                        <div class="text-[10px] uppercase"><?= $date->format('D') ?></div>
                                        <div class="text-base"><?= $date->format('d') ?></div>
                                        <div class="text-[10px]"><?= $date->format('M') ?></div>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tasks as $t):
                                $taskDeadline = new DateTime($t['deadline']);
                                $taskDeadline->setTime(0, 0, 0);
                                ?>
                                <tr class="border-b border-gray-100 hover:bg-gray-50 transition-colors">
                                    <td class="py-3 px-4 font-medium text-gray-700 bg-white sticky left-0 border-r border-gray-100">
                                        <div class="truncate max-w-[180px] font-bold" title="<?= htmlspecialchars($t['title']) ?>">
                                            <?= htmlspecialchars($t['title']) ?>
                                        </div>
                                        <div class="text-xs text-gray-400 mt-0.5">
                                            <?= htmlspecialchars(substr($t['description'], 0, 40)) ?>...
                                        </div>
                                    </td>
                                    <?php foreach ($dates as $date):
                                        $isDeadline = $date->format('Y-m-d') == $taskDeadline->format('Y-m-d');
                                        $isToday = $date->format('Y-m-d') == $today->format('Y-m-d');

                                        // Determine cell color
                                        if ($isDeadline) {
                                            if ($t['status'] == 'Completed') {
                                                $cellClass = 'bg-emerald-500';
                                            } elseif ($t['status'] == 'In Progress') {
                                                $cellClass = 'bg-orange-500';
                                            } else {
                                                $cellClass = 'bg-red-500';
                                            }
                                        } else {
                                            $cellClass = '';
                                        }
                                        ?>
                                        <td class="py-3 px-2 text-center <?= $isToday ? 'bg-blue-50' : '' ?>">
                                            <?php if ($isDeadline): ?>
                                                <div
                                                    class="w-8 h-8 mx-auto rounded-lg <?= $cellClass ?> flex items-center justify-center text-white font-bold shadow-md">
                                                    <?php if ($t['status'] == 'Completed'): ?>
                                                        <i class="fas fa-check"></i>
                                                    <?php else: ?>
                                                        <i class="fas fa-flag"></i>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Legend -->
                <div class="px-8 py-4 bg-gray-50 border-t border-gray-100 flex items-center gap-6 text-xs text-gray-600">
                    <span class="font-bold">Keterangan:</span>
                    <div class="flex items-center gap-2">
                        <div class="w-4 h-4 bg-red-500 rounded"></div> Deadline (Belum Mulai)
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-4 h-4 bg-orange-500 rounded"></div> Deadline (Progress)
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-4 h-4 bg-emerald-500 rounded"></div> Deadline (Selesai)
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-4 h-4 bg-blue-100 border border-blue-300 rounded"></div> Hari Ini
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Modal Add Task -->
        <div id="modalAddTask" class="fixed inset-0 z-[100] hidden overflow-y-auto">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalAddTask')"></div>
                <div class="relative bg-white rounded-[2rem] w-full max-w-lg shadow-2xl animate-scale-up">
                    <div class="bg-orange-500 px-8 py-6 rounded-t-[2rem]">
                        <h3 class="text-xl font-bold text-white flex items-center gap-3">
                            <i class="fas fa-plus-circle"></i> Tambah Tugas Baru
                        </h3>
                    </div>
                    <form action="" method="POST" class="p-8 space-y-4">
                        <input type="hidden" name="add_task" value="1">
                        <input type="hidden" name="proker_id" value="<?= $selectedProkerId ?>">

                        <div>
                            <label class="block text-xs font-bold text-gray-500 mb-1">Judul Tugas</label>
                            <input type="text" name="title" required
                                class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:ring-2 focus:ring-orange-500 outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-500 mb-1">Deskripsi & Target</label>
                            <textarea name="description" rows="3"
                                class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:ring-2 focus:ring-orange-500 outline-none"></textarea>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-500 mb-1">Deadline</label>
                            <input type="date" name="deadline" required
                                class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 outline-none">
                        </div>

                        <div class="flex justify-end gap-3 pt-4">
                            <button type="button" onclick="closeModal('modalAddTask')"
                                class="px-6 py-3 rounded-xl font-bold text-gray-500 hover:bg-gray-100">Batal</button>
                            <button type="submit"
                                class="px-6 py-3 rounded-xl bg-orange-500 text-white font-bold hover:bg-orange-600 shadow-lg shadow-orange-500/20">Simpan
                                Tugas</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- CONTENT: PENILAIAN -->
    <?php if ($tab == 'penilaian'): ?>
        <?php
        // Fetch Completed Tasks for Grading
        $completedTasks = $pdo->query("SELECT st.*, sp.title as proker_title, e.full_name, e.niy 
                                      FROM staff_tasks st 
                                      JOIN staff_prokers sp ON st.proker_id = sp.id 
                                      JOIN employees e ON sp.employee_id = e.id 
                                      WHERE st.status = 'Completed' 
                                      ORDER BY st.completed_at DESC")->fetchAll();
        ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 bg-emerald-50/30">
                <h3 class="font-bold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-star text-emerald-500"></i> Penilaian Kinerja Staff
                </h3>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="bg-gray-50/50 border-b border-gray-100">
                        <tr>
                            <th class="px-8 py-4 text-xs font-bold text-gray-500 uppercase">Staff & Proker</th>
                            <th class="px-8 py-4 text-xs font-bold text-gray-500 uppercase">Tugas</th>
                            <th class="px-8 py-4 text-xs font-bold text-gray-500 uppercase text-center">Waktu</th>
                            <th class="px-8 py-4 text-xs font-bold text-gray-500 uppercase text-center">Nilai (0-100)</th>
                            <th class="px-8 py-4 text-xs font-bold text-gray-500 uppercase text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($completedTasks)): ?>
                            <tr>
                                <td colspan="5" class="px-8 py-10 text-center text-gray-400 font-medium">Belum ada tugas yang
                                    diselesaikan.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($completedTasks as $ct): ?>
                                <tr class="hover:bg-gray-50/50 transition-colors group">
                                    <form action="" method="POST">
                                        <input type="hidden" name="update_score" value="1">
                                        <input type="hidden" name="task_id" value="<?= $ct['id'] ?>">

                                        <td class="px-8 py-4">
                                            <div class="font-bold text-gray-800"><?= htmlspecialchars($ct['full_name']) ?></div>
                                            <div class="text-xs text-gray-400 mb-1"><?= $ct['niy'] ?></div>
                                            <div
                                                class="text-[10px] font-bold bg-blue-50 text-blue-600 px-2 py-0.5 rounded-md inline-block">
                                                <?= htmlspecialchars($ct['proker_title']) ?>
                                            </div>
                                        </td>
                                        <td class="px-8 py-4 max-w-xs">
                                            <div class="font-bold text-gray-700 text-sm"><?= htmlspecialchars($ct['title']) ?></div>
                                            <div class="text-xs text-gray-500 line-clamp-2 mt-1">
                                                <?= htmlspecialchars($ct['description']) ?>
                                            </div>
                                            <input type="text" name="admin_notes" placeholder="Catatan admin..."
                                                value="<?= htmlspecialchars($ct['admin_notes'] ?? '') ?>"
                                                class="mt-2 w-full text-xs border-b border-gray-200 focus:border-emerald-500 focus:outline-none bg-transparent py-1 placeholder-gray-300">
                                        </td>
                                        <td class="px-8 py-4 text-center">
                                            <div class="text-xs text-gray-500">
                                                <div class="mb-1">Deadline: <span
                                                        class="font-bold"><?= date('d/m/y', strtotime($ct['deadline'])) ?></span>
                                                </div>
                                                <div class="mb-1">Selesai: <span
                                                        class="font-bold text-emerald-600"><?= date('d/m/y', strtotime($ct['completed_at'])) ?></span>
                                                </div>

                                                <?php
                                                $deadline = new DateTime($ct['deadline']);
                                                $completed = new DateTime($ct['completed_at']);
                                                $diff = $deadline->diff($completed);
                                                $isLate = $completed > $deadline;
                                                ?>
                                                <?php if ($isLate): ?>
                                                    <span
                                                        class="text-[10px] bg-red-100 text-red-600 px-2 py-0.5 rounded-full font-bold">Telat
                                                        <?= $diff->days ?> hari</span>
                                                <?php else: ?>
                                                    <span
                                                        class="text-[10px] bg-emerald-100 text-emerald-600 px-2 py-0.5 rounded-full font-bold">Tepat
                                                        Waktu</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-8 py-4 text-center">
                                            <div class="flex items-center justify-center gap-1">
                                                <input type="number" name="score" value="<?= $ct['score'] ?>" min="0" max="100"
                                                    class="w-16 text-center font-bold text-lg border border-gray-200 rounded-lg py-1 focus:ring-2 focus:ring-emerald-500 outline-none">
                                                <span class="font-bold text-gray-500">%</span>
                                            </div>
                                        </td>
                                        <td class="px-8 py-4 text-center">
                                            <button type="submit"
                                                class="bg-emerald-500 hover:bg-emerald-600 text-white w-8 h-8 rounded-lg shadow-lg shadow-emerald-500/20 active:scale-95 transition-all">
                                                <i class="fas fa-save"></i>
                                            </button>
                                        </td>
                                    </form>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Add Proker -->
<div id="modalAddProker" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalAddProker')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-lg shadow-2xl animate-scale-up">
            <div class="bg-blue-600 px-8 py-6 rounded-t-[2rem]">
                <h3 class="text-xl font-bold text-white flex items-center gap-3">
                    <i class="fas fa-plus-circle"></i> Tambah Program Kerja
                </h3>
            </div>
            <form action="" method="POST" class="p-8 space-y-4">
                <input type="hidden" name="add_proker" value="1">

                <div>
                    <label class="block text-xs font-bold text-gray-500 mb-1">Pilih Staff</label>
                    <select id="select-staff" name="employee_id" required>
                        <option value="">-- Cari Staff --</option>
                        <?php foreach ($employees as $e): ?>
                            <option value="<?= $e['id'] ?>">
                                <?= $e['full_name'] ?> (
                                <?= $e['niy'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 mb-1">Judul Proker</label>
                    <input type="text" name="title" required
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:ring-2 focus:ring-blue-500 outline-none">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 mb-1">Deskripsi</label>
                    <textarea name="description" rows="3"
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:ring-2 focus:ring-blue-500 outline-none"></textarea>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">Tanggal Mulai</label>
                        <input type="date" name="start_date" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">Tanggal Selesai</label>
                        <input type="date" name="end_date" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 outline-none">
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="closeModal('modalAddProker')"
                        class="px-6 py-3 rounded-xl font-bold text-gray-500 hover:bg-gray-100">Batal</button>
                    <button type="submit"
                        class="px-6 py-3 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 shadow-lg shadow-blue-500/20">Simpan
                        Proker</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit Proker -->
<div id="modalEditProker" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalEditProker')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-lg shadow-2xl animate-scale-up">
            <div class="bg-blue-600 px-8 py-6 rounded-t-[2rem]">
                <h3 class="text-xl font-bold text-white flex items-center gap-3">
                    <i class="fas fa-edit"></i> Edit Program Kerja
                </h3>
            </div>
            <form action="" method="POST" class="p-8 space-y-4">
                <input type="hidden" name="update_proker" value="1">
                <input type="hidden" name="proker_id" id="edit_proker_id">

                <div>
                    <label class="block text-xs font-bold text-gray-500 mb-1">Pilih Staff</label>
                    <select id="edit-select-staff" name="employee_id" required>
                        <option value="">-- Cari Staff --</option>
                        <?php foreach ($employees as $e): ?>
                            <option value="<?= $e['id'] ?>">
                                <?= $e['full_name'] ?> (<?= $e['niy'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 mb-1">Judul Proker</label>
                    <input type="text" name="title" id="edit_title" required
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:ring-2 focus:ring-blue-500 outline-none">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 mb-1">Deskripsi</label>
                    <textarea name="description" id="edit_description" rows="3"
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:ring-2 focus:ring-blue-500 outline-none"></textarea>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">Tanggal Mulai</label>
                        <input type="date" name="start_date" id="edit_start_date" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">Tanggal Selesai</label>
                        <input type="date" name="end_date" id="edit_end_date" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 outline-none">
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="closeModal('modalEditProker')"
                        class="px-6 py-3 rounded-xl font-bold text-gray-500 hover:bg-gray-100">Batal</button>
                    <button type="submit"
                        class="px-6 py-3 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 shadow-lg shadow-blue-500/20">Simpan
                        Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    let tomSelectEdit;

    document.addEventListener('DOMContentLoaded', function () {
        new TomSelect('#select-staff', {
            create: false,
            sortField: { field: "text", direction: "asc" },
            placeholder: "Cari Staff..."
        });

        tomSelectEdit = new TomSelect('#edit-select-staff', {
            create: false,
            sortField: { field: "text", direction: "asc" },
            placeholder: "Cari Staff..."
        });
    });

    function openEditProkerModal(data) {
        document.getElementById('edit_proker_id').value = data.id;
        document.getElementById('edit_title').value = data.title;
        document.getElementById('edit_description').value = data.description;
        document.getElementById('edit_start_date').value = data.start_date;
        document.getElementById('edit_end_date').value = data.end_date;

        if (tomSelectEdit) {
            tomSelectEdit.setValue(data.employee_id);
        }

        openModal('modalEditProker');
    }

    function openEditTaskModal(data) {
        document.getElementById('edit_task_id').value = data.id;
        document.getElementById('edit_task_title').value = data.title;
        document.getElementById('edit_task_description').value = data.description;
        document.getElementById('edit_task_deadline').value = data.deadline;
        openModal('modalEditTask');
    }

    function openModal(id) {
        document.getElementById(id).classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }
    function closeModal(id) {
        document.getElementById(id).classList.add('hidden');
        document.body.style.overflow = 'auto';
    }
</script>

<!-- Modal Edit Task -->
<div id="modalEditTask" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalEditTask')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-lg shadow-2xl animate-scale-up">
            <div class="bg-orange-500 px-8 py-6 rounded-t-[2rem]">
                <h3 class="text-xl font-bold text-white flex items-center gap-3">
                    <i class="fas fa-edit"></i> Edit Tugas
                </h3>
            </div>
            <form action="" method="POST" class="p-8 space-y-4">
                <input type="hidden" name="update_task" value="1">
                <input type="hidden" name="task_id" id="edit_task_id">
                <input type="hidden" name="proker_id" value="<?= $selectedProkerId ?? '' ?>">

                <div>
                    <label class="block text-xs font-bold text-gray-500 mb-1">Judul Tugas</label>
                    <input type="text" name="title" id="edit_task_title" required
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:ring-2 focus:ring-orange-500 outline-none">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 mb-1">Deskripsi & Target</label>
                    <textarea name="description" id="edit_task_description" rows="3"
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:ring-2 focus:ring-orange-500 outline-none"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 mb-1">Deadline</label>
                    <input type="date" name="deadline" id="edit_task_deadline" required
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 outline-none">
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="closeModal('modalEditTask')"
                        class="px-6 py-3 rounded-xl font-bold text-gray-500 hover:bg-gray-100">Batal</button>
                    <button type="submit"
                        class="px-6 py-3 rounded-xl bg-orange-500 text-white font-bold hover:bg-orange-600 shadow-lg shadow-orange-500/20">Simpan
                        Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>
</script>

<script>
    function confirmDeleteProker(id) {
        Swal.fire({
            title: 'Hapus Program Kerja?',
            text: "Semua tugas di dalamnya akan ikut terhapus!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('delete-form-proker-' + id).submit();
            }
        })
    }

    function confirmDeleteTask(id) {
        Swal.fire({
            title: 'Hapus Tugas?',
            text: "Data yang dihapus tidak dapat dikembalikan.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('delete-form-task-' + id).submit();
            }
        })
    }
</script>
<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
