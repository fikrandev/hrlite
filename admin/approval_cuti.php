<?php
$page_title = 'Persetujuan Cuti';
$active_menu = 'approval_cuti';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('leave_approval', 'view');

$tab = $_GET['tab'] ?? 'pending';

// 1. Determine User's "Approver Role" and Unit
$user_id = $_SESSION['user_id'];
$user_role = normalize_system_role($_SESSION['role'] ?? '');
$user_position = '';
$user_unit = '';

// Get employee details
$stmt = $pdo->prepare("SELECT position, employment_unit FROM employees e JOIN users u ON u.employee_id = e.id WHERE u.id = ?");
$stmt->execute([$user_id]);
$emp = $stmt->fetch();

if ($emp) {
    $user_position = $emp['position'];
    $user_unit = $emp['employment_unit'];
}

$can_approve = get_user_approval_roles();
$can_approve_action = user_can('leave_approval', 'approve', true) || !empty($can_approve);

// Redirect if no approval access
if (empty($can_approve)) {
    // Optional: Allow read-only or redirect
    // echo "Anda tidak memiliki akses persetujuan cuti.";
    // exit;
}

// Handle Approval Action
if (isset($_POST['action']) && isset($_POST['request_id'])) {
    if (!$can_approve_action) {
        redirect(APP_URL . '/admin/approval_cuti.php', 'error', 'Role Anda tidak punya izin approve.');
    }

    $csrf_token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        redirect(APP_URL . '/admin/approval_cuti.php', 'error', 'Token tidak valid.');
    }

    $request_id = (int) $_POST['request_id'];
    $action = $_POST['action']; // 'approve' or 'reject'
    $approver_role = normalize_system_role($_POST['approver_role'] ?? ''); // The role they are acting as
    $note = trim($_POST['note'] ?? '');

    if (in_array($approver_role, $can_approve)) {
        // Fetch request to verify current stage
        $stmt = $pdo->prepare("SELECT * FROM leave_requests WHERE id = ?");
        $stmt->execute([$request_id]);
        $req = $stmt->fetch();

        if ($req && $req['current_approver_role'] == $approver_role && $req['status'] == 'Pending') {
            $emp_req_stmt = $pdo->prepare("SELECT position, employment_type, employment_status FROM employees WHERE id = ? LIMIT 1");
            $emp_req_stmt->execute([$req['employee_id']]);
            $emp_req = $emp_req_stmt->fetch();

            $request_signature = strtoupper(
                trim(($emp_req['position'] ?? '') . ' ' . ($emp_req['employment_type'] ?? '') . ' ' . ($emp_req['employment_status'] ?? ''))
            );
            $is_teacher_request = strpos($request_signature, 'GURU') !== false;

            $next_role = null;
            $final_approval = false;
            $column_to_update = '';
            $note_column = '';

            // Map approver to status columns + next stage workflow.
            switch ($approver_role) {
                case 'HRD':
                    $column_to_update = 'status_hrd';
                    $note_column = 'note_hrd';
                    // Legacy compatibility:
                    // - Old teacher flow: Kepsek -> HRD (HRD final)
                    // - Old staff flow: Sekretaris -> HRD (HRD final)
                    $legacy_teacher_final_at_hrd = $is_teacher_request && (($req['status_kepsek'] ?? 'Pending') === 'Approved');
                    $legacy_staff_final_at_hrd = !$is_teacher_request && (($req['status_sekretaris'] ?? 'Pending') === 'Approved');

                    if ($legacy_teacher_final_at_hrd || $legacy_staff_final_at_hrd) {
                        $final_approval = true;
                    } else {
                        // New flow:
                        // Guru  : Pengajuan -> HRD -> Kepala Sekolah
                        // Staff : Pengajuan -> HRD -> Sekretaris Yayasan
                        $next_role = $is_teacher_request ? 'Kepala Sekolah' : 'Sekretaris Yayasan';
                    }
                    break;
                case 'Kepala Sekolah':
                    $column_to_update = 'status_kepsek';
                    $note_column = 'note_kepsek';
                    $final_approval = true;
                    break;
                case 'Sekretaris Yayasan':
                    $column_to_update = 'status_sekretaris';
                    $note_column = 'note_sekretaris';
                    $final_approval = true;
                    break;
                case 'Ketua Yayasan':
                    $column_to_update = 'status_ketua_yayasan';
                    $note_column = 'note_ketua_yayasan';
                    $final_approval = true;
                    break;
            }

            if ($column_to_update === '' || $note_column === '') {
                redirect(APP_URL . '/admin/approval_cuti.php', 'error', 'Role approver tidak valid untuk tahap ini.');
            }

            // Workflow Logic
            if ($action == 'approve') {
                // Execute Updates
                $pdo->beginTransaction();
                try {
                    // 1. Update status and note
                    $sql = "UPDATE leave_requests SET $column_to_update = 'Approved', $note_column = ? WHERE id = ?";
                    $pdo->prepare($sql)->execute([$note, $request_id]);

                    // 2. Legacy fallback:
                    // New flow deducts balance on submit. If old request has no deduction snapshot,
                    // deduct now to keep backward compatibility.
                    if ($approver_role === 'HRD') {
                        $existing_details = normalize_leave_deduction_details($req['deduction_details'] ?? '');
                        if (empty($existing_details)) {
                            $plan = build_leave_deduction_plan((int) $req['employee_id'], (int) ($req['leave_type_id'] ?? 0), (int) $req['days_count']);
                            if (empty($plan['ok'])) {
                                throw new Exception($plan['message'] ?: 'Saldo cuti tidak mencukupi.');
                            }

                            $deduction_details = apply_leave_deduction_details((int) $req['employee_id'], $plan['details'], 'deduct');
                            if (!empty($deduction_details)) {
                                $pdo->prepare("UPDATE leave_requests SET deduction_details = ? WHERE id = ?")
                                    ->execute([json_encode($deduction_details), $request_id]);
                            }
                        }
                    }

                    if ($final_approval) {
                        // 3. Final Approval
                        $pdo->prepare("UPDATE leave_requests SET status = 'Disetujui', current_approver_role = 'Finished', approved_by = ?, approved_at = NOW() WHERE id = ?")->execute([$_SESSION['user_id'], $request_id]);
                        
                        // Handle Teacher Delegation & Journal
                        if ($is_teacher_request && !empty($req['delegation_details']) && !empty($req['selected_dates'])) {
                            $delegations = json_decode($req['delegation_details'], true) ?: [];
                            
                            // Map selected dates to their day names
                            $selected_dates = array_unique(array_filter(array_map('trim', explode(',', $req['selected_dates']))));
                            $dates_by_day = [];
                            $daysIndo = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                            foreach ($selected_dates as $date_str) {
                                if (empty($date_str)) continue;
                                $d = new DateTime($date_str);
                                $day_name = $daysIndo[$d->format('w')];
                                $dates_by_day[$day_name][] = $date_str;
                            }
                            
                            $stmtDelegation = $pdo->prepare("
                                INSERT INTO teacher_schedule_delegations (leave_request_id, delegation_date, schedule_id, source_employee_id, replacement_employee_id, delegation_status, created_by_user_id)
                                VALUES (?, ?, ?, ?, ?, 'Active', ?)
                                ON DUPLICATE KEY UPDATE
                                    leave_request_id = VALUES(leave_request_id),
                                    source_employee_id = VALUES(source_employee_id),
                                    delegation_status = 'Active',
                                    updated_at = CURRENT_TIMESTAMP
                            ");
                            
                            $stmtCheckJournal = $pdo->prepare("
                                SELECT id FROM teacher_journals WHERE employee_id = ? AND schedule_id = ? AND journal_date = ? LIMIT 1
                            ");
                            $stmtUpdateJournal = $pdo->prepare("
                                UPDATE teacher_journals SET status = 'Off', activity = ?, leave_request_id = ?, updated_at = NOW() WHERE id = ?
                            ");
                            $stmtInsertJournal = $pdo->prepare("
                                INSERT INTO teacher_journals (employee_id, schedule_id, leave_request_id, journal_date, class_name, subject, activity, status, duty_role_label)
                                VALUES (?, ?, ?, ?, ?, ?, ?, 'Off', ?)
                            ");
                            $stmtSchedDet = $pdo->prepare("SELECT class_name, activity as display_subject, duty_role FROM teacher_schedules WHERE id = ?");

                            foreach ($delegations as $day_name => $schedules) {
                                if (empty($dates_by_day[$day_name])) continue;

                                foreach ($dates_by_day[$day_name] as $date_str) {
                                    foreach ($schedules as $sched_id => $rep_id) {
                                        if (!empty($rep_id)) {
                                            $stmtDelegation->execute([
                                                $request_id,
                                                $date_str,
                                                $sched_id,
                                                $req['employee_id'],
                                                $rep_id,
                                                $_SESSION['user_id']
                                            ]);
                                        }
                                        
                                        // Update journals
                                        $stmtCheckJournal->execute([$req['employee_id'], $sched_id, $date_str]);
                                        $journal_id = $stmtCheckJournal->fetchColumn();
                                        
                                        $off_note = 'Off karena cuti disetujui.';
                                        if ($journal_id) {
                                            $stmtUpdateJournal->execute([$off_note, $request_id, $journal_id]);
                                        } else {
                                            // fetch schedule details
                                            $stmtSchedDet->execute([$sched_id]);
                                            $sd = $stmtSchedDet->fetch(PDO::FETCH_ASSOC);
                                            if ($sd) {
                                                $stmtInsertJournal->execute([
                                                    $req['employee_id'],
                                                    $sched_id,
                                                    $request_id,
                                                    $date_str,
                                                    $sd['class_name'] ?: '-',
                                                    $sd['display_subject'] ?: '-',
                                                    $off_note,
                                                    $sd['duty_role'] ?? 'Guru Mata Pelajaran'
                                                ]);
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    } else {
                        // Mark skipped stage to keep tracking consistent with active flow.
                        if ($is_teacher_request && (
                                ($approver_role === 'HRD' && $next_role === 'Kepala Sekolah')
                                || ($approver_role === 'Kepala Sekolah' && $next_role === 'HRD')
                            )) {
                            $pdo->prepare("
                                UPDATE leave_requests
                                SET status_sekretaris = 'Approved',
                                    note_sekretaris = CASE
                                        WHEN note_sekretaris IS NULL OR note_sekretaris = ''
                                        THEN 'Dilewati otomatis sesuai alur guru'
                                        ELSE note_sekretaris
                                    END
                                WHERE id = ? AND status_sekretaris = 'Pending'
                            ")->execute([$request_id]);
                        }

                        if (!$is_teacher_request && (
                                ($approver_role === 'HRD' && $next_role === 'Sekretaris Yayasan')
                                || ($approver_role === 'Sekretaris Yayasan' && $next_role === 'HRD')
                            )) {
                            $pdo->prepare("
                                UPDATE leave_requests
                                SET status_kepsek = 'Approved',
                                    note_kepsek = CASE
                                        WHEN note_kepsek IS NULL OR note_kepsek = ''
                                        THEN 'Dilewati otomatis sesuai alur staff'
                                        ELSE note_kepsek
                                    END
                                WHERE id = ? AND status_kepsek = 'Pending'
                            ")->execute([$request_id]);
                        }

                        if (empty($next_role)) {
                            throw new Exception('Alur approval tidak valid untuk pengajuan ini.');
                        }

                        // 4. Move to next stage
                        $pdo->prepare("UPDATE leave_requests SET current_approver_role = ? WHERE id = ?")->execute([$next_role, $request_id]);
                    }

                    $pdo->commit();
                    redirect(APP_URL . '/admin/approval_cuti.php', 'success', 'Pengajuan berhasil disetujui.');

                } catch (Exception $e) {
                    $pdo->rollBack();
                    redirect(APP_URL . '/admin/approval_cuti.php', 'error', 'Gagal memproses: ' . $e->getMessage());
                }

            } elseif ($action == 'reject') {
                $pdo->beginTransaction();
                try {
                    // Restore held balance if this request already deducted on submit.
                    $details = normalize_leave_deduction_details($req['deduction_details'] ?? '');
                    if (!empty($details)) {
                        apply_leave_deduction_details((int) $req['employee_id'], $details, 'restore');
                    }

                    $pdo->prepare("UPDATE leave_requests SET $column_to_update = 'Rejected', $note_column = ?, status = 'Ditolak', current_approver_role = 'Finished' WHERE id = ?")->execute([$note, $request_id]);
                    $pdo->commit();
                    redirect(APP_URL . '/admin/approval_cuti.php', 'warning', 'Pengajuan ditolak. Saldo cuti dikembalikan.');
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    redirect(APP_URL . '/admin/approval_cuti.php', 'error', 'Gagal memproses penolakan: ' . $e->getMessage());
                }
            }
        }
    }
}

// --- DATA FETCHING ---

$requests = [];

// Base Filters (Permissions)
$unit_filter_sql = "";
$params = [];
$scope_params = [];

// For Kepala Sekolah, restrict to their Unit
if ($user_role == 'Kepala Sekolah') {
    $unit_filter_sql = " AND e.employment_unit = ?";
    $params[] = $user_unit;
}

// Additional dynamic scope from role profile
$scope_filter = build_employee_scope_sql('e.employment_unit');
if (!empty($scope_filter['sql'])) {
    $unit_filter_sql .= $scope_filter['sql'];
    $scope_params = $scope_filter['params'];
}

if ($tab == 'pending') {
    // Fetch Pending Actions
    if (!empty($can_approve)) {
        $placeholders = str_repeat('?,', count($can_approve) - 1) . '?';

        // Re-merge params for this specific query: [roles..., unit?]
        $query_params = $can_approve;
        if ($user_role == 'Kepala Sekolah') {
            $query_params[] = $user_unit;
        }
        if (!empty($scope_params)) {
            $query_params = array_merge($query_params, $scope_params);
        }

        $sql = "SELECT lr.*, e.full_name, e.niy, e.employment_unit, e.position, e.employment_type, e.employment_status
                FROM leave_requests lr 
                JOIN employees e ON lr.employee_id = e.id 
                WHERE lr.current_approver_role IN ($placeholders) 
                AND lr.status = 'Pending' $unit_filter_sql
                ORDER BY lr.created_at ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($query_params);
        $requests = $stmt->fetchAll();
    }
} elseif ($tab == 'history') {
    // Fetch History (All Requests visible to this user)
    // For Kepsek: All in Unit. For Others: All Global.

    $sql = "SELECT lr.*, e.full_name, e.niy, e.employment_unit, e.position, e.employment_type, e.employment_status
            FROM leave_requests lr 
            JOIN employees e ON lr.employee_id = e.id 
            WHERE 1=1 $unit_filter_sql
            ORDER BY lr.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge($params, $scope_params));
    $requests = $stmt->fetchAll();
}

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800">Persetujuan Cuti</h1>
            <p class="text-gray-500 font-medium mt-1">
                Anda masuk sebagai: <span class="text-blue-600 font-bold">
                    <?= implode(', ', $can_approve) ?>
                </span>
                <?php if ($user_role == 'Kepala Sekolah')
                    echo "($user_unit)"; ?>
            </p>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-col md:flex-row justify-between items-center gap-4">
        <div class="flex space-x-1 bg-white p-1 rounded-2xl shadow-sm border border-gray-100 w-full md:w-auto">
            <a href="?tab=pending"
                class="flex-1 md:w-48 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'pending' ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                Menunggu Persetujuan
            </a>
            <a href="?tab=history"
                class="flex-1 md:w-48 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'history' ? 'bg-purple-500 text-white shadow-lg shadow-purple-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
                Riwayat Approval
            </a>
        </div>
    </div>

    <!-- START PENDING LIST -->
    <?php if ($tab == 'pending'): ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                <div class="flex items-center gap-3">
                    <div
                        class="w-10 h-10 rounded-xl bg-orange-100 text-orange-600 flex items-center justify-center text-lg">
                        <i class="fas fa-tasks"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Perlu Tindakan</h2>
                        <p class="text-xs text-gray-400 font-medium">
                            <?= count($requests) ?> pengajuan menunggu persetujuan Anda
                        </p>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-gray-50/50 border-b border-gray-100">
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Pegawai</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Jenis Cuti</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Periode</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Alasan</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Lampiran</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($requests)): ?>
                            <tr>
                                <td colspan="6" class="px-8 py-12 text-center text-gray-400 italic">Tidak ada pengajuan pending.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($requests as $r): ?>
                                <tr class="hover:bg-orange-50/30 transition-colors">
                                    <td class="px-6 py-4">
                                        <p class="font-bold text-gray-800">
                                            <?= htmlspecialchars($r['full_name']) ?>
                                        </p>
                                        <p class="text-xs text-gray-500">
                                            <?= $r['position'] ?> -
                                            <?= $r['employment_unit'] ?>
                                        </p>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="px-3 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs font-bold">
                                            <?= $r['leave_type'] ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-600">
                                        <?= date('d M', strtotime($r['start_date'])) ?> -
                                        <?= date('d M Y', strtotime($r['end_date'])) ?>
                                        <div class="text-xs font-bold text-orange-500 mt-1">
                                            <?= $r['days_count'] ?> Hari
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-600 max-w-xs truncate"
                                        title="<?= htmlspecialchars($r['reason']) ?>">
                                        <?= htmlspecialchars($r['reason']) ?>
                                    </td>
                                    <td class="px-6 py-4 text-sm">
                                        <?php
                                        $attachments = json_decode($r['attachments'] ?? '[]', true);
                                        if (!empty($attachments)):
                                            ?>
                                            <button onclick='showAttachments(<?= json_encode($attachments) ?>)'
                                                class="text-blue-500 hover:text-blue-700 text-xs font-bold underline">
                                                Lihat (
                                                <?= count($attachments) ?>)
                                            </button>
                                        <?php else: ?>
                                            <span class="text-xs text-gray-400">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <button onclick='openProcessModal(<?= json_encode($r) ?>)'
                                            class="px-4 py-2 bg-blue-600 text-white rounded-xl shadow-lg shadow-blue-200 hover:bg-blue-700 hover:shadow-xl transition-all text-xs font-bold">
                                            Proses
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- START HISTORY LIST -->
    <?php if ($tab == 'history'): ?>
        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                <div class="flex items-center gap-3">
                    <div
                        class="w-10 h-10 rounded-xl bg-purple-100 text-purple-600 flex items-center justify-center text-lg">
                        <i class="fas fa-history"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Riwayat Pengajuan & Approval</h2>
                        <p class="text-xs text-gray-400 font-medium">
                            <?= count($requests) ?> total data pengajuan
                        </p>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-gray-50/50 border-b border-gray-100">
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Tanggal</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Pegawai</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Info Cuti</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Status Akhir</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500">Posisi</th>
                            <th class="px-6 py-4 text-xs font-medium text-gray-500 text-center">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php if (empty($requests)): ?>
                            <tr>
                                <td colspan="6" class="px-8 py-12 text-center text-gray-400 italic">Belum ada riwayat data.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($requests as $r): ?>
                                <tr class="hover:bg-gray-50/50 transition-colors">
                                    <td class="px-6 py-4 text-sm text-gray-500">
                                        <?= date('d/m/Y', strtotime($r['created_at'])) ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <p class="font-bold text-gray-800"><?= htmlspecialchars($r['full_name']) ?></p>
                                        <p class="text-xs text-gray-500"><?= $r['employment_unit'] ?></p>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span
                                            class="text-xs font-bold text-blue-600 bg-blue-50 px-2 py-1 rounded"><?= $r['leave_type'] ?></span>
                                        <div class="text-xs text-gray-500 mt-1">
                                            <?= $r['days_count'] ?> hari
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <?php
                                        $statusClass = match ($r['status']) {
                                            'Disetujui' => 'bg-emerald-100 text-emerald-600',
                                            'Ditolak' => 'bg-rose-100 text-rose-600',
                                            default => 'bg-yellow-100 text-yellow-600'
                                        };
                                        ?>
                                        <span class="px-3 py-1 rounded-full text-xs font-bold <?= $statusClass ?>">
                                            <?= $r['status'] ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <?php if ($r['status'] == 'Pending'): ?>
                                            <span class="text-xs font-bold text-gray-500">Menunggu:
                                                <?= $r['current_approver_role'] ?></span>
                                        <?php else: ?>
                                            <span class="text-xs font-bold text-gray-400">Selesai</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <button onclick='viewDetails(<?= json_encode($r) ?>)'
                                            class="text-gray-400 hover:text-blue-600 transition-colors">
                                            <i class="fas fa-eye"></i>
                                        </button>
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

<!-- Modal Attachments -->
<div id="modalAttachments" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/80 backdrop-blur-sm" onclick="closeModal('modalAttachments')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-3xl p-6 shadow-2xl">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-xl font-bold text-gray-800">Lampiran</h3>
                <button onclick="closeModal('modalAttachments')" class="text-gray-400 hover:text-gray-600"><i
                        class="fas fa-times text-xl"></i></button>
            </div>
            <div id="attachmentContainer" class="grid grid-cols-2 md:grid-cols-3 gap-4"></div>
        </div>
    </div>
</div>

<!-- Modal Process Approval -->
<div id="modalProcess" class="fixed inset-0 z-[50] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModal('modalProcess')"></div>
        <div class="relative bg-white rounded-[2.5rem] w-full max-w-lg p-8 shadow-2xl transform transition-all">
            <div class="flex justify-between items-start mb-6">
                <div>
                    <h3 class="text-2xl font-black text-gray-800">Proses Pengajuan</h3>
                    <p class="text-gray-500 text-sm mt-1">Berikan keputusan pengajuan cuti ini.</p>
                </div>
                <button onclick="closeModal('modalProcess')"
                    class="p-2 bg-gray-50 rounded-full text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors"><i
                        class="fas fa-times text-lg"></i></button>
            </div>

            <form action="" method="POST" id="formProcess">
                <?= csrf_field() ?>
                <input type="hidden" name="request_id" id="process_request_id">
                <input type="hidden" name="approver_role" id="process_approver_role">
                <input type="hidden" name="action" id="process_action">

                <!-- Previous Notes Section -->
                <div id="previous_notes_block" class="mb-6 p-4 bg-gray-50 rounded-2xl border border-gray-100">
                    <h4 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">Catatan Approver
                        Sebelumnya</h4>
                    <div id="previous_notes" class="space-y-3 text-sm text-gray-600">
                        <!-- Populated by JS -->
                        <p class="italic text-gray-400">Tidak ada catatan.</p>
                    </div>
                </div>

                <!-- Teacher Delegation Details -->
                <div id="process_delegation_block" class="mb-6 hidden">
                    <!-- Populated by JS -->
                </div>

                <!-- Chat Proof / Attachments Details -->
                <div id="process_attachments_block" class="mb-6 hidden">
                    <!-- Populated by JS -->
                </div>

                <div class="mb-8">
                    <label class="block text-sm font-bold text-gray-700 mb-2">Catatan Anda (Opsional)</label>
                    <textarea name="note" rows="3"
                        class="w-full px-4 py-3 rounded-xl bg-gray-50 border border-gray-200 focus:border-blue-500 focus:ring-0 transition-colors"
                        placeholder="Tulis alasan atau catatan tambahan..."></textarea>
                </div>

                <div class="flex gap-4">
                    <button type="button" onclick="submitProcess('reject')"
                        class="flex-1 px-6 py-3 bg-white border-2 border-rose-100 text-rose-500 font-bold rounded-xl hover:bg-rose-50 hover:border-rose-200 transition-all">
                        <i class="fas fa-times mr-2"></i> Tolak
                    </button>
                    <button type="button" onclick="submitProcess('approve')"
                        class="flex-1 px-6 py-3 bg-blue-600 text-white font-bold rounded-xl shadow-lg shadow-blue-200 hover:shadow-blue-300 hover:-translate-y-1 transition-all">
                        <i class="fas fa-check mr-2"></i> Setujui
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Detail (History) -->
<div id="modalDetail" class="fixed inset-0 z-[60] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModalDetail()"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-2xl p-8 shadow-2xl">
            <div class="flex justify-between items-center mb-6">
                <h3 class="text-xl font-bold text-gray-800">Detail Pengajuan</h3>
                <button onclick="closeModalDetail()" class="text-gray-400 hover:text-gray-600"><i
                        class="fas fa-times text-xl"></i></button>
            </div>

            <div id="detailContent" class="space-y-6">
                <!-- Populated by JS -->
            </div>
        </div>
    </div>
</div>

<script>
<?php
// Fetch all employees for name mapping
$all_employees_map = [];
$employees_stmt = $pdo->query("SELECT id, full_name, employment_unit FROM employees");
while ($row = $employees_stmt->fetch(PDO::FETCH_ASSOC)) {
    $all_employees_map[$row['id']] = $row;
}

// Fetch all teacher schedules for activity mapping
$all_schedules_map = [];
$schedules_stmt = $pdo->query("SELECT id, day, start_time, end_time, class_name, activity, duty_role FROM teacher_schedules");
while ($row = $schedules_stmt->fetch(PDO::FETCH_ASSOC)) {
    $all_schedules_map[$row['id']] = $row;
}
?>
    const allEmployeesMap = <?= json_encode($all_employees_map) ?>;
    const allSchedulesMap = <?= json_encode($all_schedules_map) ?>;
    const ROLE_CONFIGS = {
        hrd: {
            label: 'HRD',
            color: 'pink',
            statusField: 'status_hrd',
            noteField: 'note_hrd',
            approverRole: 'HRD'
        },
        kepsek: {
            label: 'Kepala Sekolah',
            color: 'blue',
            statusField: 'status_kepsek',
            noteField: 'note_kepsek',
            approverRole: 'Kepala Sekolah'
        },
        sekretaris: {
            label: 'Sekretaris Yayasan',
            color: 'purple',
            statusField: 'status_sekretaris',
            noteField: 'note_sekretaris',
            approverRole: 'Sekretaris Yayasan'
        }
    };

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getRequestSignature(r) {
        return `${r.position ?? ''} ${r.employment_type ?? ''} ${r.employment_status ?? ''}`.toUpperCase();
    }

    function isTeacherRequest(r) {
        return getRequestSignature(r).includes('GURU');
    }

    function getPrimaryFlow(r) {
        return isTeacherRequest(r) ? ['hrd', 'kepsek'] : ['hrd', 'sekretaris'];
    }

    function getOrderedRolesForDisplay(r) {
        const primaryFlow = getPrimaryFlow(r);
        const extras = Object.keys(ROLE_CONFIGS).filter(roleKey => !primaryFlow.includes(roleKey));
        return primaryFlow.concat(extras);
    }

    function getStatusBadge(status, note = '') {
        const noteText = String(note || '').toLowerCase();
        const isSkipped = status === 'Approved' && noteText.includes('dilewati otomatis');
        if (isSkipped) {
            return '<span class="px-2 py-0.5 rounded text-xs font-bold bg-slate-100 text-slate-500">Dilewati</span>';
        }
        if (status === 'Approved') {
            return '<span class="px-2 py-0.5 rounded text-xs font-bold bg-emerald-100 text-emerald-600">Disetujui</span>';
        }
        if (status === 'Rejected') {
            return '<span class="px-2 py-0.5 rounded text-xs font-bold bg-rose-100 text-rose-600">Ditolak</span>';
        }
        return '<span class="px-2 py-0.5 rounded text-xs font-bold bg-gray-100 text-gray-400">Menunggu</span>';
    }

    function buildTrackingTimeline(r) {
        const primaryFlow = getPrimaryFlow(r);
        const orderedRoles = getOrderedRolesForDisplay(r);
        const items = [];

        orderedRoles.forEach((roleKey, index) => {
            const roleCfg = ROLE_CONFIGS[roleKey];
            const status = r[roleCfg.statusField] || 'Pending';
            const note = r[roleCfg.noteField] || '';
            const isPrimaryStage = index < primaryFlow.length;
            const isCurrentStage = (r.current_approver_role || '') === roleCfg.approverRole;
            const hasActivity = status !== 'Pending' || note !== '' || isCurrentStage;

            if (isPrimaryStage || hasActivity) {
                items.push({
                    label: roleCfg.label,
                    color: roleCfg.color,
                    statusHtml: getStatusBadge(status, note),
                    noteHtml: note ? `<div class="mt-1 text-sm text-gray-600 bg-gray-50 p-2 rounded italic">"${escapeHtml(note)}"</div>` : ''
                });
            }
        });

        return items
            .map(item => `
                <div class="relative">
                    <div class="absolute -left-[1.65rem] top-1 w-4 h-4 rounded-full bg-${item.color}-500 border-4 border-white shadow-sm"></div>
                    <p class="text-xs font-bold text-${item.color}-500 mb-1">${item.label}</p>
                    ${item.statusHtml}
                    ${item.noteHtml}
                </div>
            `)
            .join('');
    }

    function showAttachments(files) {
        const container = document.getElementById('attachmentContainer');
        container.innerHTML = '';
        files.forEach(file => {
            const div = document.createElement('div');
            div.innerHTML = `<a href="<?= APP_URL ?>/${file}" target="_blank"><img src="<?= APP_URL ?>/${file}" class="w-full h-32 object-cover rounded-xl border border-gray-200 hover:opacity-80 transition-opacity"></a>`;
            container.appendChild(div);
        });
        document.getElementById('modalAttachments').classList.remove('hidden');
    }

    function buildDelegationHtml(req) {
        let delegation = {};
        try {
            delegation = typeof req.delegation_details === 'string' ? JSON.parse(req.delegation_details || '{}') : (req.delegation_details || {});
        } catch (e) {
            delegation = {};
        }

        let tableRows = '';
        let hasDelegates = false;
        for (const day in delegation) {
            const schedules = delegation[day];
            for (const schedId in schedules) {
                const repId = schedules[schedId];
                if (!repId) continue;
                const sched = allSchedulesMap[schedId] || null;
                const rep = allEmployeesMap[repId] || null;
                
                hasDelegates = true;
                const schedStr = sched 
                    ? `<strong>${escapeHtml(sched.day)}</strong><br><span class="text-[0.65rem] text-gray-500">${escapeHtml(sched.activity || '-')} (${escapeHtml(sched.class_name || '-')})<br>${sched.start_time.substring(0,5)} - ${sched.end_time.substring(0,5)}</span>`
                    : `<strong>${escapeHtml(day)}</strong><br><span class="text-[0.65rem] text-gray-400">Jadwal #${schedId}</span>`;
                    
                const repStr = rep
                    ? `<span class="font-bold text-blue-700 text-xs">${escapeHtml(rep.full_name)}</span>${rep.employment_unit ? `<br><span class="text-[0.65rem] text-gray-400">${escapeHtml(rep.employment_unit)}</span>` : ''}`
                    : '<span class="text-rose-500 font-semibold italic text-xs">— Belum Dipilih —</span>';
                    
                tableRows += `<tr class="hover:bg-slate-50/50 transition-colors">
                    <td class="px-3 py-2 border-r border-gray-50 text-[0.7rem] text-slate-700">${schedStr}</td>
                    <td class="px-3 py-2 text-[0.7rem] text-slate-700">${repStr}</td>
                </tr>`;
            }
        }

        if (hasDelegates) {
            return `
                <div class="mb-6">
                    <h4 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Delegasi Mengajar (Guru Pengganti)</h4>
                    <div class="overflow-hidden border border-gray-100 rounded-xl bg-white shadow-sm">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-gray-50/80 border-b border-gray-100">
                                    <th class="px-3 py-2 text-[0.65rem] font-bold text-gray-500 uppercase tracking-wider">Jadwal / Hari</th>
                                    <th class="px-3 py-2 text-[0.65rem] font-bold text-gray-500 uppercase tracking-wider">Guru Pengganti</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                ${tableRows}
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        }
        return '';
    }

    function buildAttachmentsHtml(req) {
        let attachments = [];
        try {
            attachments = typeof req.attachments === 'string' ? JSON.parse(req.attachments || '[]') : (req.attachments || []);
        } catch (e) {
            attachments = [];
        }

        if (attachments.length > 0) {
            let attachmentsHtml = `
                <div class="mb-6">
                    <h4 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Bukti Chat / Lampiran</h4>
                    <div class="grid grid-cols-2 gap-3">`;
            attachments.forEach(file => {
                attachmentsHtml += `
                    <a href="<?= APP_URL ?>/${file}" target="_blank" class="block border border-gray-100 rounded-xl overflow-hidden shadow-sm hover:opacity-85 transition-opacity bg-white">
                        <img src="<?= APP_URL ?>/${file}" class="w-full h-24 object-cover">
                        <div class="p-1.5 bg-gray-50 text-[0.65rem] text-center text-blue-600 font-bold underline">Buka Lampiran</div>
                    </a>`;
            });
            attachmentsHtml += `</div></div>`;
            return attachmentsHtml;
        }
        return '';
    }

    function openProcessModal(req) {
        document.getElementById('process_request_id').value = req.id;
        document.getElementById('process_approver_role').value = req.current_approver_role;

        // Populate Previous Notes
        const notesBlock = document.getElementById('previous_notes_block');
        const notesContainer = document.getElementById('previous_notes');
        let notesHtml = '';
        const orderedRoles = getOrderedRolesForDisplay(req);

        orderedRoles.forEach(roleKey => {
            const roleCfg = ROLE_CONFIGS[roleKey];
            const note = req[roleCfg.noteField];
            if (note && !note.toLowerCase().includes('dilewati otomatis')) {
                notesHtml += `<div class="flex flex-col"><span class="text-xs font-bold text-${roleCfg.color}-600">${roleCfg.label}</span><span class="bg-white p-2 rounded-lg border border-gray-100 shadow-sm">${escapeHtml(note)}</span></div>`;
            }
        });

        if (notesHtml === '') {
            notesBlock.classList.add('hidden');


        } else {
            notesContainer.innerHTML = notesHtml;
            notesBlock.classList.remove('hidden');
        }

        // Populate Delegation Table
        const delegationBlock = document.getElementById('process_delegation_block');
        delegationBlock.innerHTML = buildDelegationHtml(req);
        if (delegationBlock.innerHTML.trim() !== '') {
            delegationBlock.classList.remove('hidden');
        } else {
            delegationBlock.classList.add('hidden');
        }

        // Populate Attachments / Chat Proof
        const attachmentsBlock = document.getElementById('process_attachments_block');
        attachmentsBlock.innerHTML = buildAttachmentsHtml(req);
        if (attachmentsBlock.innerHTML.trim() !== '') {
            attachmentsBlock.classList.remove('hidden');
        } else {
            attachmentsBlock.classList.add('hidden');
        }
        document.getElementById('modalProcess').classList.remove('hidden');
    }

    function submitProcess(action) {
        const msg = action === 'approve' ? 'Setujui pengajuan ini?' : 'Tolak pengajuan ini?';
        if (confirm(msg)) {
            document.getElementById('process_action').value = action;
            document.getElementById('formProcess').submit();
        }
    }

    function closeModal(id) {
        document.getElementById(id).classList.add('hidden');
    }

    // History Detail Function
    function viewDetails(r) {
        const container = document.getElementById('detailContent');
        const trackingHtml = buildTrackingTimeline(r);
        const delegationHtml = buildDelegationHtml(r);
        const attachmentsHtml = buildAttachmentsHtml(r);

        const html = `
        <div class="grid grid-cols-2 gap-4 mb-4">
            <div>
                <span class="text-xs text-gray-400 uppercase tracking-wider">Nama</span>
                <p class="font-bold text-gray-800">${escapeHtml(r.full_name)}</p>
            </div>
             <div>
                <span class="text-xs text-gray-400 uppercase tracking-wider">Unit/Posisi</span>
                <p class="font-bold text-gray-800">${escapeHtml(r.employment_unit)} - ${escapeHtml(r.position)}</p>
            </div>
            <div>
                <span class="text-xs text-gray-400 uppercase tracking-wider">Jenis Cuti</span>
                <p class="font-bold text-gray-800">${escapeHtml(r.leave_type)}</p>
            </div>
            <div>
                <span class="text-xs text-gray-400 uppercase tracking-wider">Durasi</span>
                <p class="font-bold text-gray-800">${escapeHtml(r.days_count)} Hari</p>
            </div>
        </div>
        
        <div class="mb-6">
             <span class="text-xs text-gray-400 uppercase tracking-wider">Alasan</span>
             <p class="text-gray-700 bg-gray-50 p-3 rounded-xl mt-1">${escapeHtml(r.reason)}</p>
        </div>

        ${delegationHtml}
        ${attachmentsHtml}

        <div class="border-t border-gray-100 pt-6">
            <h4 class="font-bold text-gray-800 mb-4">Tracking Approval</h4>
            <div class="relative pl-6 border-l-2 border-gray-200 space-y-6">
                ${trackingHtml}
            </div>
        </div>
    `;

        container.innerHTML = html;
        document.getElementById('modalDetail').classList.remove('hidden');
    }

    function closeModalDetail() {
        document.getElementById('modalDetail').classList.add('hidden');
    }
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
