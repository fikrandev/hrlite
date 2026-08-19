<?php
$page_title = 'Monitoring Izin Guru';
$active_menu = 'izin_guru';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(array_values(array_unique(array_merge(admin_panel_roles(), ['Waka Kurikulum']))));
check_permission('izin_guru', 'view');
ensure_teacher_izin_schema();
ensure_ibadah_reports_table();

$current_role = normalize_system_role($_SESSION['role'] ?? '');
$approval_roles = get_user_approval_roles();

$stmtEmp = $pdo->prepare("SELECT employment_unit FROM employees e JOIN users u ON u.employee_id = e.id WHERE u.id = ?");
$stmtEmp->execute([$_SESSION['user_id'] ?? 0]);
$user_unit = $stmtEmp->fetchColumn() ?: '';
$can_approve_izin = user_can('izin_guru', 'approve', true);
$can_update_izin = user_can('izin_guru', 'update', true) || $can_approve_izin;

$pref_approval_role = in_array('Kepala Sekolah', $approval_roles, true) ? 'Kepala Sekolah' : ($approval_roles[0] ?? 'Admin');

$type_labels = [
    'tidak_masuk' => 'Izin Tidak Masuk',
    'keluar_kelas' => 'Izin Keluar Kelas / Tidak Mengajar',
    'keluar_sekolah' => 'Izin Keluar Sekolah'
];

$status_badges = [
    'Pending' => 'bg-amber-50 text-amber-600 border border-amber-100',
    'Approved' => 'bg-emerald-50 text-emerald-600 border border-emerald-100',
    'Rejected' => 'bg-rose-50 text-rose-600 border border-rose-100',
    'Cancelled' => 'bg-slate-100 text-slate-500 border border-slate-200'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'reject_request' || $action === 'approve_request') {
        $request_id = (int) ($_POST['request_id'] ?? 0);
        if ($request_id <= 0) {
            redirect(APP_URL . '/admin/izin_guru.php', 'error', 'Request izin tidak valid.');
        }

        $stmtReq = $pdo->prepare("SELECT e.employment_type, e.employment_unit FROM teacher_izin_requests r JOIN employees e ON r.employee_id = e.id WHERE r.id = ?");
        $stmtReq->execute([$request_id]);
        $reqData = $stmtReq->fetch();
        
        if (!$reqData) {
            redirect(APP_URL . '/admin/izin_guru.php', 'error', 'Data tidak ditemukan.');
        }
        
        $is_guru_request = (strpos($reqData['employment_type'] ?? '', 'Guru') !== false);
        $can_approve_this = false;

        if ($is_guru_request) {
            if ($current_role === 'Kepala Sekolah' && $user_unit === $reqData['employment_unit']) {
                $can_approve_this = true;
            }
        } else {
            if ($current_role === 'Sekretaris Yayasan' || $current_role === 'Sekertaris Yayasan') {
                $can_approve_this = true;
            }
        }

        if (!$can_approve_this) {
            redirect(APP_URL . '/admin/izin_guru.php', 'error', 'Anda tidak berhak merespons izin ini.');
        }
    }

    if ($action === 'reject_request') {
        $note = trim((string) ($_POST['rejection_note'] ?? ''));

        try {
            $stmt = $pdo->prepare("
                UPDATE teacher_izin_requests
                SET status = 'Rejected',
                    rejection_note = ?,
                    rejected_by_user_id = ?,
                    rejected_at = NOW(),
                    approval_role = ?,
                    updated_at = NOW()
                WHERE id = ?
                  AND status = 'Pending'
                LIMIT 1
            ");
            $stmt->execute([$note !== '' ? $note : 'Ditolak oleh ' . $pref_approval_role . '.', (int) $_SESSION['user_id'], $pref_approval_role, $request_id]);

            if ($stmt->rowCount() > 0) {
                redirect(APP_URL . '/admin/izin_guru.php', 'success', 'Pengajuan izin berhasil ditolak.');
            }

            redirect(APP_URL . '/admin/izin_guru.php', 'warning', 'Pengajuan sudah diproses sebelumnya.');
        } catch (Exception $e) {
            redirect(APP_URL . '/admin/izin_guru.php', 'error', 'Gagal menolak pengajuan izin.');
        }
    }

    if ($action === 'approve_request') {
        $replacement_employee_id = (int) ($_POST['replacement_employee_id'] ?? 0);
        $select_all = (string) ($_POST['select_all'] ?? '') === '1';
        $approval_note = trim((string) ($_POST['approval_note'] ?? ''));
        $selected_schedule_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['schedule_ids'] ?? [])))));

        try {
            $pdo->beginTransaction();

            $stmtReq = $pdo->prepare("
                SELECT r.*, e.full_name AS teacher_name
                FROM teacher_izin_requests r
                JOIN employees e ON e.id = r.employee_id
                WHERE r.id = ?
                  AND (r.status = 'Pending' OR r.status = 'Approved')
                LIMIT 1
                FOR UPDATE
            ");
            $stmtReq->execute([$request_id]);
            $request = $stmtReq->fetch(PDO::FETCH_ASSOC);

            if (!$request) {
                throw new Exception('Pengajuan tidak ditemukan.');
            }

            $current_status = (string) ($request['status'] ?? 'Pending');
            if ($current_status === 'Rejected' || $current_status === 'Cancelled') {
                throw new Exception('Pengajuan sudah ' . $current_status . ' dan tidak bisa didelegasikan.');
            }

            $source_employee_id = (int) $request['employee_id'];
            $izin_date = (string) $request['izin_date'];
            $time_start = (string) ($request['time_start'] ?? '');
            $time_end = (string) ($request['time_end'] ?? '');
            
            // Gunakan helper yang sudah join dengan data delegasi yang ada
            $day_schedules = get_teacher_schedules_with_delegations($source_employee_id, $izin_date, $request_id, $time_start, $time_end);
            $schedule_map = [];
            foreach ($day_schedules as $row) {
                $schedule_map[(int) $row['id']] = $row;
            }

            // Auto set seluruh jurnal pada scope izin sebagai Off (Hanya jika masih Pending).
            if ($current_status === 'Pending' && !empty($day_schedules)) {
                $stmtCheckJournal = $pdo->prepare("
                    SELECT id
                    FROM teacher_journals
                    WHERE employee_id = ?
                      AND schedule_id = ?
                      AND journal_date = ?
                    LIMIT 1
                ");
                $stmtUpdateJournal = $pdo->prepare("
                    UPDATE teacher_journals
                    SET status = 'Off',
                        activity = ?,
                        class_name = ?,
                        subject = ?,
                        duty_role_label = ?,
                        izin_request_id = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmtInsertJournal = $pdo->prepare("
                    INSERT INTO teacher_journals
                        (employee_id, schedule_id, izin_request_id, journal_date, class_name, subject, activity, status, duty_role_label)
                    VALUES
                        (?, ?, ?, ?, ?, ?, ?, 'Off', ?)
                ");

                $off_note = 'Off karena izin disetujui.';
                if ($approval_note !== '') {
                    $off_note = 'Off karena izin disetujui: ' . $approval_note;
                }

                foreach ($day_schedules as $schedule) {
                    $schedule_id = (int) $schedule['id'];
                    $class_name = (string) ($schedule['class_name'] ?? '');
                    $subject = (string) ($schedule['activity'] ?? '');
                    $duty_label = get_effective_duty_role_label($schedule['duty_role'] ?? '', false);

                    $stmtCheckJournal->execute([$source_employee_id, $schedule_id, $izin_date]);
                    $existing_journal_id = (int) ($stmtCheckJournal->fetchColumn() ?: 0);

                    if ($existing_journal_id > 0) {
                        $stmtUpdateJournal->execute([$off_note, $class_name, $subject, $duty_label, $request_id, $existing_journal_id]);
                    } else {
                        $stmtInsertJournal->execute([
                            $source_employee_id,
                            $schedule_id,
                            $request_id,
                            $izin_date,
                            $class_name,
                            $subject,
                            $off_note,
                            $duty_label
                        ]);
                    }
                }
            }

            // Auto-set attendance to "Izin" for izin_type = tidak_masuk
            if ($current_status === 'Pending') {
                $izin_type = (string) ($request['izin_type'] ?? '');
                if ($izin_type === 'tidak_masuk') {
                    try {
                        $stmtCheckAtt = $pdo->prepare("
                            SELECT id FROM attendance_records
                            WHERE employee_id = ? AND attendance_date = ?
                            LIMIT 1
                        ");
                        $stmtCheckAtt->execute([$source_employee_id, $izin_date]);
                        $existing_att_id = (int) ($stmtCheckAtt->fetchColumn() ?: 0);

                        if ($existing_att_id > 0) {
                            $stmtUpdateAtt = $pdo->prepare("
                                UPDATE attendance_records
                                SET status = 'Izin',
                                    updated_at = NOW()
                                WHERE id = ?
                            ");
                            $stmtUpdateAtt->execute([$existing_att_id]);
                        } else {
                            $stmtInsertAtt = $pdo->prepare("
                                INSERT INTO attendance_records
                                    (employee_id, attendance_date, status)
                                VALUES (?, ?, 'Izin')
                            ");
                            $stmtInsertAtt->execute([$source_employee_id, $izin_date]);
                        }
                    } catch (Exception $attEx) {
                        // Non-critical: don't break approval if attendance table has different schema
                        if (function_exists('sims_log')) {
                            sims_log('IZIN_ATTENDANCE_SYNC', $attEx->getMessage());
                        }
                    }
                }
            }

            // Delegasi jadwal ke guru pengganti (opsional).
            $delegated_count = 0;
            if ($replacement_employee_id > 0 && $replacement_employee_id !== $source_employee_id) {
                if ($select_all) {
                    $selected_schedule_ids = array_keys($schedule_map);
                }

                $selected_schedule_ids = array_values(array_filter($selected_schedule_ids, static function ($id) use ($schedule_map) {
                    return isset($schedule_map[(int) $id]);
                }));

                if (!empty($selected_schedule_ids)) {
                    // CANCELLATION LOGIC: Cancel previous delegations for this request & schedule to prevent "double replacement"
                    $placeholders = implode(',', array_fill(0, count($selected_schedule_ids), '?'));
                    $stmtCancel = $pdo->prepare("
                        UPDATE teacher_schedule_delegations 
                        SET delegation_status = 'Cancelled', updated_at = CURRENT_TIMESTAMP 
                        WHERE izin_request_id = ? 
                          AND schedule_id IN ($placeholders) 
                          AND replacement_employee_id != ?
                    ");
                    $cancelParams = array_merge([$request_id], $selected_schedule_ids, [$replacement_employee_id]);
                    $stmtCancel->execute($cancelParams);

                    $stmtDelegation = $pdo->prepare("
                        INSERT INTO teacher_schedule_delegations
                            (izin_request_id, delegation_date, schedule_id, source_employee_id, replacement_employee_id, delegation_status, created_by_user_id)
                        VALUES
                            (?, ?, ?, ?, ?, 'Active', ?)
                        ON DUPLICATE KEY UPDATE
                            izin_request_id = VALUES(izin_request_id),
                            source_employee_id = VALUES(source_employee_id),
                            replacement_employee_id = VALUES(replacement_employee_id),
                            delegation_status = 'Active',
                            created_by_user_id = VALUES(created_by_user_id),
                            updated_at = CURRENT_TIMESTAMP
                    ");

                    foreach ($selected_schedule_ids as $schedule_id) {
                        $stmtDelegation->execute([
                            $request_id,
                            $izin_date,
                            (int) $schedule_id,
                            $source_employee_id,
                            $replacement_employee_id,
                            (int) $_SESSION['user_id']
                        ]);
                        $delegated_count++;
                    }
                }
            }

            if ($current_status === 'Pending') {
                $stmtApprove = $pdo->prepare("
                    UPDATE teacher_izin_requests
                    SET status = 'Approved',
                        approval_note = ?,
                        approved_by_user_id = ?,
                        approved_at = NOW(),
                        approval_role = ?,
                        updated_at = NOW()
                    WHERE id = ?
                      AND status = 'Pending'
                    LIMIT 1
                ");
                $stmtApprove->execute([
                    $approval_note !== '' ? $approval_note : 'Disetujui ' . $pref_approval_role . '.',
                    (int) $_SESSION['user_id'],
                    $pref_approval_role,
                    $request_id
                ]);
            } else if ($approval_note !== '') {
                // Jika sudah Approved, update catatannya saja (append atau replace)
                $stmtUpdateNote = $pdo->prepare("
                    UPDATE teacher_izin_requests
                    SET approval_note = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmtUpdateNote->execute([$approval_note, $request_id]);
            }

            $pdo->commit();

            $msg = 'Izin disetujui. Jurnal guru otomatis ditandai Off.';
            if ($delegated_count > 0) {
                $msg .= ' ' . $delegated_count . ' jadwal didelegasikan ke guru pengganti.';
            }
            redirect(APP_URL . '/admin/izin_guru.php', 'success', $msg);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            redirect(APP_URL . '/admin/izin_guru.php', 'error', 'Gagal approve izin: ' . $e->getMessage());
        }
    }
}

// Filters pengajuan izin
$filter_status = trim((string) ($_GET['status'] ?? ''));
$filter_type = trim((string) ($_GET['type'] ?? ''));
$filter_date = trim((string) ($_GET['date'] ?? ''));

$allowed_status = ['Pending', 'Approved', 'Rejected', 'Cancelled'];
if (!in_array($filter_status, $allowed_status, true)) {
    $filter_status = '';
}
if (!array_key_exists($filter_type, $type_labels)) {
    $filter_type = '';
}
if ($filter_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter_date)) {
    $filter_date = '';
}

$requests_sql = "
    SELECT r.*, e.full_name AS teacher_name, e.employment_unit, e.id AS employee_ref, e.employment_type
    FROM teacher_izin_requests r
    JOIN employees e ON e.id = r.employee_id
    WHERE 1=1
";
$scope = build_employee_scope_sql('e.employment_unit');
$requests_sql .= $scope['sql'];
$requests_params = $scope['params'];
if ($filter_status !== '') {
    $requests_sql .= " AND r.status = ?";
    $requests_params[] = $filter_status;
}
if ($filter_type !== '') {
    $requests_sql .= " AND r.izin_type = ?";
    $requests_params[] = $filter_type;
}
if ($filter_date !== '') {
    $requests_sql .= " AND r.izin_date = ?";
    $requests_params[] = $filter_date;
}
$requests_sql .= " ORDER BY (r.status = 'Pending') DESC, r.izin_date DESC, r.id DESC";

$stmt = $pdo->prepare($requests_sql);
$stmt->execute($requests_params);
$izin_requests = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Guru pengganti (juga scoped)
$replacement_teachers_sql = "
    SELECT id, full_name, employment_unit
    FROM employees e
    WHERE employment_type = 'Guru'
";
$replacement_teachers_sql .= $scope['sql'];
$replacement_teachers_sql .= " ORDER BY full_name ASC";
$stmtRepl = $pdo->prepare($replacement_teachers_sql);
$stmtRepl->execute($scope['params']);
$replacement_teachers = $stmtRepl->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Build schedule list untuk seluruh request (biar bisa kelola delegasi setelah approved)
$request_schedules = [];
foreach ($izin_requests as $row) {
    if (($row['status'] ?? '') === 'Rejected' || ($row['status'] ?? '') === 'Cancelled') {
        continue;
    }
    $req_id = (int) $row['id'];
    $request_schedules[$req_id] = get_teacher_schedules_with_delegations(
        (int) $row['employee_id'],
        (string) $row['izin_date'],
        $req_id,
        (string) ($row['time_start'] ?? ''),
        (string) ($row['time_end'] ?? '')
    );
}

// Statistik ringkas
$summary = [
    'Pending' => 0,
    'Approved' => 0,
    'Rejected' => 0,
    'Cancelled' => 0
];
foreach ($izin_requests as $row) {
    $status = (string) ($row['status'] ?? '');
    if (isset($summary[$status])) {
        $summary[$status]++;
    }
}

// Jadwal mendampingi (filter hari, jam, kelas)
$assist_date = trim((string) ($_GET['assist_date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $assist_date)) {
    $assist_date = date('Y-m-d');
}
$assist_time = trim((string) ($_GET['assist_time'] ?? ''));
$assist_class = trim((string) ($_GET['assist_class'] ?? ''));
$assist_day_name = get_indo_day_name($assist_date);

$assist_sql = "
    SELECT
        ts.id,
        ts.teacher_name,
        ts.class_name,
        ts.activity,
        ts.start_time,
        ts.end_time,
        ts.duty_role,
        e.full_name AS source_teacher_name,
        d.replacement_employee_id,
        er.full_name AS replacement_teacher_name
    FROM teacher_schedules ts
    LEFT JOIN employees e ON e.id = ts.employee_id
    LEFT JOIN teacher_schedule_delegations d
           ON d.schedule_id = ts.id
          AND d.delegation_date = ?
          AND d.delegation_status = 'Active'
    LEFT JOIN employees er ON er.id = d.replacement_employee_id
    WHERE ts.day = ?
      AND LOWER(COALESCE(ts.duty_role, '')) LIKE '%mendampingi%'
";
$assist_params = [$assist_date, $assist_day_name];
if ($assist_class !== '') {
    $assist_sql .= " AND ts.class_name LIKE ?";
    $assist_params[] = '%' . $assist_class . '%';
}
if (preg_match('/^\d{2}:\d{2}$/', $assist_time)) {
    $assist_time_sec = $assist_time . ':00';
    $assist_sql .= " AND ts.start_time <= ? AND ts.end_time >= ?";
    $assist_params[] = $assist_time_sec;
    $assist_params[] = $assist_time_sec;
}
$assist_sql .= " ORDER BY ts.start_time ASC, ts.teacher_name ASC";

$stmtAssist = $pdo->prepare($assist_sql);
$stmtAssist->execute($assist_params);
$assist_rows = $stmtAssist->fetchAll(PDO::FETCH_ASSOC) ?: [];

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<link href="<?= APP_URL ?>/assets/css/admin-style.css" rel="stylesheet">

<div class="space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800">Izin Guru</h1>
            <p class="text-gray-500 font-medium mt-1">Approval izin, auto status Off jurnal, dan delegasi jadwal ke guru pengganti.</p>
        </div>
        <?php if (!$can_approve_izin): ?>
            <span class="inline-flex items-center px-3 py-2 rounded-xl bg-amber-50 text-amber-600 text-xs font-black uppercase tracking-wider">
                Read Only
            </span>
        <?php endif; ?>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-2xl border border-gray-100 p-4">
            <p class="text-[0.62rem] font-black text-amber-500 uppercase tracking-widest">Pending</p>
            <p class="text-2xl font-black text-gray-800 mt-1"><?= (int) $summary['Pending'] ?></p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-100 p-4">
            <p class="text-[0.62rem] font-black text-emerald-500 uppercase tracking-widest">Approved</p>
            <p class="text-2xl font-black text-gray-800 mt-1"><?= (int) $summary['Approved'] ?></p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-100 p-4">
            <p class="text-[0.62rem] font-black text-rose-500 uppercase tracking-widest">Rejected</p>
            <p class="text-2xl font-black text-gray-800 mt-1"><?= (int) $summary['Rejected'] ?></p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-100 p-4">
            <p class="text-[0.62rem] font-black text-slate-500 uppercase tracking-widest">Cancelled</p>
            <p class="text-2xl font-black text-gray-800 mt-1"><?= (int) $summary['Cancelled'] ?></p>
        </div>
    </div>


    <form method="GET" class="bg-white rounded-2xl border border-gray-100 p-4 flex flex-wrap gap-3 items-center">
        <select name="status" class="px-3 py-2 rounded-xl bg-gray-50 border border-gray-100 text-sm font-bold text-gray-700">
            <option value="">Semua Status</option>
            <?php foreach ($allowed_status as $st): ?>
                <option value="<?= $st ?>" <?= $filter_status === $st ? 'selected' : '' ?>><?= $st ?></option>
            <?php endforeach; ?>
        </select>

        <select name="type" class="px-3 py-2 rounded-xl bg-gray-50 border border-gray-100 text-sm font-bold text-gray-700">
            <option value="">Semua Jenis</option>
            <?php foreach ($type_labels as $type_key => $type_label): ?>
                <option value="<?= $type_key ?>" <?= $filter_type === $type_key ? 'selected' : '' ?>><?= htmlspecialchars($type_label) ?></option>
            <?php endforeach; ?>
        </select>

        <input type="date" name="date" value="<?= htmlspecialchars($filter_date) ?>" class="px-3 py-2 rounded-xl bg-gray-50 border border-gray-100 text-sm font-bold text-gray-700">

        <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-sm font-black uppercase tracking-wider">Filter</button>
        <a href="<?= APP_URL ?>/admin/izin_guru.php" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 text-sm font-black uppercase tracking-wider">Reset</a>
    </form>

    <div class="space-y-3">
        <?php if (empty($izin_requests)): ?>
            <div class="bg-white rounded-2xl border border-gray-100 p-10 text-center">
                <p class="text-sm font-bold text-gray-400">Belum ada data pengajuan izin.</p>
            </div>
        <?php else: ?>
            <?php foreach ($izin_requests as $row): ?>
                <?php
                $request_id = (int) $row['id'];
                $status = (string) ($row['status'] ?? 'Pending');
                $badge = $status_badges[$status] ?? 'bg-slate-100 text-slate-500 border border-slate-200';
                $type_key = (string) ($row['izin_type'] ?? '');
                $type_label = $type_labels[$type_key] ?? strtoupper(str_replace('_', ' ', $type_key));
                $time_label = '-';
                if (!empty($row['time_start']) && !empty($row['time_end'])) {
                    $time_label = date('H:i', strtotime((string) $row['time_start'])) . ' - ' . date('H:i', strtotime((string) $row['time_end']));
                }
                $schedule_rows = $request_schedules[$request_id] ?? [];
                ?>
                <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden">
                    <div class="p-4 border-b border-gray-100">
                        <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-2">
                            <div>
                                <p class="text-[11px] font-black text-gray-400 uppercase tracking-widest mb-1">
                                    <?= date('d M Y', strtotime((string) $row['izin_date'])) ?> | <?= htmlspecialchars((string) ($row['teacher_name'] ?? '-')) ?>
                                </p>
                                <h3 class="text-sm font-black text-gray-800"><?= htmlspecialchars($type_label) ?></h3>
                                <p class="text-xs font-bold text-gray-500 mt-1">
                                    Unit: <?= htmlspecialchars((string) ($row['employment_unit'] ?? '-')) ?> | Jam: <?= htmlspecialchars($time_label) ?>
                                </p>
                                <p class="text-sm text-gray-600 mt-2"><?= nl2br(htmlspecialchars((string) ($row['reason'] ?? '-'))) ?></p>

                                <?php
                                // Show guru pengganti yang dipilih guru
                                $sr_json = $row['schedule_replacements'] ?? '';
                                $sr_data = json_decode($sr_json, true);
                                if (!empty($sr_data) && is_array($sr_data)):
                                    $repl_ids = array_unique(array_values($sr_data));
                                    $repl_names = [];
                                    foreach ($repl_ids as $rid) {
                                        foreach ($replacement_teachers as $rt) {
                                            if ((int)$rt['id'] === (int)$rid) {
                                                $repl_names[] = htmlspecialchars($rt['full_name']);
                                                break;
                                            }
                                        }
                                    }
                                    if (!empty($repl_names)):
                                ?>
                                    <div class="mt-2 flex flex-wrap gap-1.5 items-center">
                                        <span class="text-[10px] font-black text-blue-500 uppercase tracking-wider">Guru Pengganti (dipilih):</span>
                                        <?php foreach ($repl_names as $rn): ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-lg bg-blue-50 text-blue-600 border border-blue-100 text-[10px] font-bold">
                                                <i class="fas fa-user-tag mr-1 text-[8px]"></i><?= $rn ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; endif; ?>

                                <?php
                                // Show attachments
                                $att_json = $row['attachments'] ?? '';
                                $att_data = json_decode($att_json, true);
                                if (!empty($att_data) && is_array($att_data)):
                                    $gallery_id = 'gallery_' . $request_id;
                                ?>
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        <?php foreach ($att_data as $aidx => $att_file): ?>
                                            <a href="javascript:void(0)"
                                               onclick="openLightbox('<?= $gallery_id ?>', <?= $aidx ?>)"
                                               class="block w-16 h-16 rounded-xl overflow-hidden border border-gray-200 hover:border-blue-400 transition-all hover:shadow-md">
                                                <img src="<?= APP_URL ?>/uploads/izin_attachments/<?= htmlspecialchars($att_file) ?>"
                                                     alt="Lampiran"
                                                     class="w-full h-full object-cover"
                                                     loading="lazy">
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                    <script>
                                    if (!window._lightboxGalleries) window._lightboxGalleries = {};
                                    window._lightboxGalleries['<?= $gallery_id ?>'] = <?= json_encode(array_map(function($f) { return APP_URL . '/uploads/izin_attachments/' . $f; }, $att_data)) ?>;
                                    </script>
                                <?php endif; ?>
                            </div>
                            <span class="inline-flex items-center px-3 py-1 rounded-xl text-[11px] font-black uppercase tracking-widest <?= $badge ?>">
                                <?= htmlspecialchars($status) ?>
                            </span>
                        </div>
                    </div>

                    <?php 
                    $is_guru_request = (strpos($row['employment_type'] ?? '', 'Guru') !== false);
                    $can_approve_this_row = false;

                    if ($status === 'Pending') {
                        if ($is_guru_request) {
                            if ($current_role === 'Kepala Sekolah' && $user_unit === $row['employment_unit']) {
                                $can_approve_this_row = true;
                            }
                        } else {
                            if ($current_role === 'Sekretaris Yayasan' || $current_role === 'Sekertaris Yayasan') {
                                $can_approve_this_row = true;
                            }
                        }
                    }
                    ?>
                    <?php if ($can_approve_this_row): ?>
                        <div class="p-4 bg-gray-50/50 flex flex-wrap gap-2">
                            <button type="button" 
                                    onclick="openDelegasiModal(<?= htmlspecialchars(json_encode([
                                        "id" => $request_id,
                                        "teacher_name" => $row["teacher_name"],
                                        "type_label" => $type_label,
                                        "izin_type" => $type_key,
                                        "izin_date" => $row["izin_date"],
                                        "time_start" => $row["time_start"],
                                        "time_end" => $row["time_end"],
                                        "schedules" => $schedule_rows,
                                        "schedule_replacements" => json_decode($row['schedule_replacements'] ?? '{}', true) ?: []
                                    ]), ENT_QUOTES, 'UTF-8') ?>)"
                                    class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black uppercase tracking-wider transition-all shadow-sm flex items-center gap-2">
                                <i class="fas fa-check-circle text-sm"></i>
                                Approve & Delegasikan
                            </button>
                            <button type="button"
                                    onclick="openRejectModal(<?= $request_id ?>, '<?= htmlspecialchars(addslashes($row['teacher_name'])) ?>')"
                                    class="px-5 py-2.5 rounded-xl bg-white border border-rose-200 text-rose-500 hover:bg-rose-50 text-xs font-black uppercase tracking-wider transition-all flex items-center gap-2">
                                <i class="fas fa-times-circle text-sm"></i>
                                Tolak
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="p-3 bg-gray-50/50 flex flex-col gap-2">
                            <?php if ($status === 'Approved'): ?>
                                <div class="flex items-center justify-between gap-4">
                                    <div class="flex items-center gap-2 text-emerald-600 text-xs font-bold">
                                        <i class="fas fa-check-circle"></i>
                                        <span><?= htmlspecialchars((string) ($row['approval_note'] ?: 'Disetujui.')) ?></span>
                                    </div>
                                    <button type="button" 
                                            onclick="openDelegasiModal(<?= htmlspecialchars(json_encode([
                                                "id" => $request_id,
                                                "teacher_name" => $row["teacher_name"],
                                                "type_label" => $type_label,
                                                "izin_type" => $type_key,
                                                "izin_date" => $row["izin_date"],
                                                "time_start" => $row["time_start"],
                                                "time_end" => $row["time_end"],
                                                "schedules" => $schedule_rows,
                                                "schedule_replacements" => json_decode($row['schedule_replacements'] ?? '{}', true) ?: []
                                            ]), ENT_QUOTES, 'UTF-8') ?>)"
                                            class="px-4 py-2 rounded-xl bg-blue-50 text-blue-600 hover:bg-blue-100 text-[10px] font-black uppercase tracking-widest transition-all">
                                        <i class="fas fa-users-cog mr-1"></i>
                                        Kelola Delegasi
                                    </button>
                                </div>
                            <?php elseif ($status === 'Rejected'): ?>
                                <div class="flex items-center gap-2 text-rose-500 text-xs font-bold">
                                    <i class="fas fa-times-circle"></i>
                                    <span><?= htmlspecialchars((string) ($row['rejection_note'] ?: 'Ditolak.')) ?></span>
                                </div>
                            <?php else: ?>
                                <span class="text-xs font-bold text-gray-400">Tidak ada catatan tambahan.</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100">
            <h3 class="text-sm font-black text-gray-800 uppercase tracking-widest">Jadwal Mendampingi</h3>
            <p class="text-xs font-bold text-gray-400 mt-1">Filter jadwal mendampingi per hari, jam, dan kelas.</p>
        </div>
        <div class="p-4">
            <form method="GET" class="flex flex-wrap gap-2 items-center mb-4">
                <input type="date" name="assist_date" value="<?= htmlspecialchars($assist_date) ?>" class="px-3 py-2 rounded-xl bg-gray-50 border border-gray-200 text-sm font-bold text-gray-700">
                <input type="time" name="assist_time" value="<?= htmlspecialchars($assist_time) ?>" class="px-3 py-2 rounded-xl bg-gray-50 border border-gray-200 text-sm font-bold text-gray-700">
                <input type="text" name="assist_class" value="<?= htmlspecialchars($assist_class) ?>" placeholder="Filter kelas" class="px-3 py-2 rounded-xl bg-gray-50 border border-gray-200 text-sm font-bold text-gray-700">
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-black uppercase tracking-wider">Terapkan</button>
            </form>

            <?php if (empty($assist_rows)): ?>
                <div class="rounded-xl border border-gray-100 px-4 py-8 text-center text-sm font-bold text-gray-400">
                    Tidak ada jadwal mendampingi pada filter ini.
                </div>
            <?php else: ?>
                <div class="overflow-auto rounded-xl border border-gray-100">
                    <table class="w-full text-xs">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left font-black text-gray-400 uppercase">Jam</th>
                                <th class="px-3 py-2 text-left font-black text-gray-400 uppercase">Guru</th>
                                <th class="px-3 py-2 text-left font-black text-gray-400 uppercase">Kelas</th>
                                <th class="px-3 py-2 text-left font-black text-gray-400 uppercase">Aktivitas</th>
                                <th class="px-3 py-2 text-left font-black text-gray-400 uppercase">Pengganti</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($assist_rows as $row): ?>
                                <tr class="border-t border-gray-50">
                                    <td class="px-3 py-2 font-bold text-gray-700">
                                        <?= date('H:i', strtotime((string) $row['start_time'])) ?> - <?= date('H:i', strtotime((string) $row['end_time'])) ?>
                                    </td>
                                    <td class="px-3 py-2 font-bold text-gray-700"><?= htmlspecialchars((string) ($row['source_teacher_name'] ?: $row['teacher_name'])) ?></td>
                                    <td class="px-3 py-2 text-gray-600"><?= htmlspecialchars((string) ($row['class_name'] ?? '-')) ?></td>
                                    <td class="px-3 py-2 text-gray-600"><?= htmlspecialchars((string) ($row['activity'] ?? '-')) ?></td>
                                    <td class="px-3 py-2">
                                        <?php if (!empty($row['replacement_teacher_name'])): ?>
                                            <span class="inline-flex items-center px-2 py-1 rounded-lg bg-orange-50 text-orange-600 border border-orange-100 font-black uppercase tracking-wider text-[10px]">
                                                <?= htmlspecialchars((string) $row['replacement_teacher_name']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-gray-300 font-bold">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Delegasi Modern -->
<div id="delegasiModal" class="fixed inset-0 z-[100] hidden">
    <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm animate-fade-in" onclick="closeDelegasiModal()"></div>
    <div class="absolute inset-x-0 bottom-0 md:relative md:inset-auto md:mx-auto md:mt-20 max-w-2xl w-full bg-white md:rounded-3xl rounded-t-[2.5rem] shadow-2xl animate-slide-up overflow-hidden">
        <div class="p-6 border-b border-gray-100 flex justify-between items-center">
            <div>
                <h3 class="text-lg font-black text-gray-800 uppercase tracking-tight">Delegasi & Approve</h3>
                <p id="modalReqInfo" class="text-xs font-bold text-gray-400 mt-0.5 uppercase tracking-widest"></p>
            </div>
            <button onclick="closeDelegasiModal()" class="w-10 h-10 rounded-full bg-gray-50 flex items-center justify-center text-gray-400 hover:text-gray-600 transition-colors">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form method="POST" class="p-6 space-y-6">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="approve_request">
            <input type="hidden" id="modalReqId" name="request_id">

            <!-- Schedule List -->
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-black text-gray-400 uppercase tracking-widest">Pilih Jadwal untuk Didelegasikan</p>
                    <label class="inline-flex items-center gap-2 text-[10px] font-black text-blue-600 cursor-pointer">
                        <input type="checkbox" id="modalSelectAll" class="rounded border-gray-300">
                        PILIH SEMUA
                    </label>
                </div>
                
                <div id="modalScheduleContainer" class="max-h-60 overflow-auto border border-gray-100 rounded-2xl bg-gray-50/50">
                    <!-- Schedule items injected by JS -->
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="space-y-2">
                    <label class="block text-xs font-black text-gray-400 uppercase tracking-widest">Guru Pengganti</label>
                    <select name="replacement_employee_id" class="w-full px-4 py-3 rounded-2xl bg-gray-50 border border-transparent focus:border-blue-500 focus:bg-white text-sm font-bold text-gray-700 transition-all outline-none">
                        <option value="0">Tanpa delegasi (Hanya Off)</option>
                        <?php foreach ($replacement_teachers as $teacher): ?>
                            <option value="<?= (int) $teacher['id'] ?>" data-unit="<?= htmlspecialchars((string) $teacher['employment_unit']) ?>">
                                <?= htmlspecialchars((string) $teacher['full_name']) ?> (<?= htmlspecialchars((string) $teacher['employment_unit']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="space-y-2">
                    <label class="block text-xs font-black text-gray-400 uppercase tracking-widest">Catatan Approval</label>
                    <input type="text" name="approval_note" placeholder="Tulis catatan opsional..." class="w-full px-4 py-3 rounded-2xl bg-gray-50 border border-transparent focus:border-blue-500 focus:bg-white text-sm font-bold text-gray-700 transition-all outline-none">
                </div>
            </div>

            <div class="pt-2">
                <button type="submit" class="w-full py-4 rounded-2xl bg-emerald-600 hover:bg-emerald-700 text-white font-black uppercase tracking-wider shadow-lg shadow-emerald-200 transition-all active:scale-[0.98]">
                    Approve & Proses Delegasi
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Reject -->
<div id="rejectModal" class="fixed inset-0 z-[100] hidden">
    <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm animate-fade-in" onclick="closeRejectModal()"></div>
    <div class="absolute inset-x-0 bottom-0 md:relative md:inset-auto md:mx-auto md:mt-40 max-w-md w-full bg-white md:rounded-3xl rounded-t-[2.5rem] shadow-2xl animate-slide-up overflow-hidden">
        <form method="POST" class="p-6 space-y-6">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reject_request">
            <input type="hidden" id="rejectReqId" name="request_id">
            
            <div class="text-center">
                <div class="w-16 h-16 bg-rose-50 text-rose-500 rounded-full flex items-center justify-center mx-auto mb-4 text-2xl">
                    <i class="fas fa-times-circle"></i>
                </div>
                <h3 class="text-lg font-black text-gray-800 uppercase">Tolak Pengajuan?</h3>
                <p id="rejectReqInfo" class="text-xs font-bold text-gray-400 mt-1"></p>
            </div>

            <div class="space-y-2">
                <label class="block text-xs font-black text-gray-400 uppercase tracking-widest px-1">Alasan Penolakan</label>
                <textarea name="rejection_note" required placeholder="Tuliskan alasan penolakan..." class="w-full h-24 px-4 py-3 rounded-2xl bg-gray-50 border border-transparent focus:border-blue-500 focus:bg-white text-sm font-bold text-gray-700 transition-all outline-none resize-none"></textarea>
            </div>

            <div class="flex gap-3">
                <button type="button" onclick="closeRejectModal()" class="flex-1 py-4 rounded-2xl bg-gray-100 text-gray-500 font-black uppercase tracking-wider">Batal</button>
                <button type="submit" class="flex-1 py-4 rounded-2xl bg-rose-500 hover:bg-rose-600 text-white font-black uppercase tracking-wider shadow-lg shadow-rose-200">Ya, Tolak</button>
            </div>
        </form>
    </div>
</div>

<script>
// Replacement teachers lookup for name resolution
const replacementTeachersMap = {};
<?php foreach ($replacement_teachers as $t): ?>
replacementTeachersMap[<?= (int) $t['id'] ?>] = <?= json_encode(['id' => (int) $t['id'], 'full_name' => $t['full_name'], 'employment_unit' => $t['employment_unit']]) ?>;
<?php endforeach; ?>

function openDelegasiModal(req) {
    const modal = document.getElementById('delegasiModal');
    document.getElementById('modalReqId').value = req.id;
    document.getElementById('modalReqInfo').textContent = `${req.teacher_name} • ${req.type_label} • ${moment(req.izin_date).format('DD MMM YYYY')}`;
    
    // Pre-selected schedule replacements from guru's submission
    const guruReplacements = req.schedule_replacements || {};
    
    // Build schedule list
    const container = document.getElementById('modalScheduleContainer');
    container.innerHTML = '';
    
    if (!req.schedules || req.schedules.length === 0) {
        container.innerHTML = `<div class="p-6 text-center text-xs font-bold text-gray-400 italic">Tidak ada jadwal megajar aktif pada hari tersebut.</div>`;
    } else {
        const table = document.createElement('table');
        table.className = 'w-full text-xs';
        table.innerHTML = `
            <thead class="bg-white sticky top-0 border-b border-gray-100">
                <tr>
                    <th class="px-4 py-3 text-left font-black text-gray-400 uppercase tracking-widest">Pilih</th>
                    <th class="px-4 py-3 text-left font-black text-gray-400 uppercase tracking-widest">Jam</th>
                    <th class="px-4 py-3 text-left font-black text-gray-400 uppercase tracking-widest">Kelas & Mapel</th>
                    <th class="px-4 py-3 text-left font-black text-gray-400 uppercase tracking-widest">Delegasi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50"></tbody>
        `;
        const tbody = table.querySelector('tbody');
        
        // Count replacement frequency to auto-select dropdown
        const replFreq = {};
        
        req.schedules.forEach(s => {
            const tr = document.createElement('tr');
            
            // Check if guru pre-selected a replacement for this schedule
            const guruReplId = guruReplacements[String(s.id)] || guruReplacements[s.id] || null;
            const guruReplTeacher = guruReplId ? replacementTeachersMap[guruReplId] : null;
            
            // Existing delegation (already approved before)
            const existingRepl = s.replacement_name || null;
            
            // Determine display name for DELEGASI column
            let delegasiHtml = '';
            if (existingRepl) {
                delegasiHtml = `<span class="inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-600 border border-emerald-100 font-bold">
                    <i class="fas fa-user-check mr-1 scale-75"></i> ${existingRepl}
                </span>`;
            } else if (guruReplTeacher) {
                delegasiHtml = `<span class="inline-flex items-center px-2 py-0.5 rounded-md bg-blue-50 text-blue-600 border border-blue-100 font-bold">
                    <i class="fas fa-user-tag mr-1 scale-75"></i> ${guruReplTeacher.full_name}
                </span>
                <div class="text-[8px] text-blue-400 font-bold mt-0.5">Dipilih oleh guru</div>`;
                // Count this replacement
                replFreq[guruReplId] = (replFreq[guruReplId] || 0) + 1;
            } else {
                delegasiHtml = `<span class="text-gray-300 italic">Belum ada</span>`;
            }

            // Smart auto-check
            let isAutoCheck = false;
            if (req.izin_type === 'tidak_masuk') {
                isAutoCheck = !existingRepl;
            } else if (req.time_start && req.time_end && !existingRepl) {
                const sStart = s.start_time;
                const sEnd = s.end_time;
                const pStart = req.time_start;
                const pEnd = req.time_end;
                if (sStart < pEnd && sEnd > pStart) {
                    isAutoCheck = true;
                }
            }
            
            tr.className = 'hover:bg-white transition-colors ' + (existingRepl ? 'bg-amber-50/30' : (guruReplTeacher ? 'bg-blue-50/20' : ''));

            tr.innerHTML = `
                <td class="px-4 py-3">
                    <input type="checkbox" name="schedule_ids[]" value="${s.id}" class="modal-schedule-item rounded border-gray-300 w-4 h-4 text-blue-600" ${isAutoCheck ? 'checked' : ''}>
                </td>
                <td class="px-4 py-3 text-[10px]">
                    <div class="font-black text-gray-700">${s.start_time.substring(0,5)} - ${s.end_time.substring(0,5)}</div>
                </td>
                <td class="px-4 py-3 text-[10px]">
                    <div class="font-bold text-gray-800">${s.class_name || '-'}</div>
                    <div class="text-[9px] text-gray-400 font-bold uppercase truncate max-w-[120px]">${s.activity || '-'}</div>
                </td>
                <td class="px-4 py-3 text-[10px]">
                    ${delegasiHtml}
                </td>
            `;
            tbody.appendChild(tr);
        });
        container.appendChild(table);
        
        // Auto-select the most frequent replacement in the dropdown
        const replSelect = modal.querySelector('select[name="replacement_employee_id"]');
        if (replSelect) {
            let bestReplId = 0;
            let bestCount = 0;
            for (const [rid, count] of Object.entries(replFreq)) {
                if (count > bestCount) {
                    bestCount = count;
                    bestReplId = parseInt(rid);
                }
            }
            if (bestReplId > 0) {
                replSelect.value = String(bestReplId);
            }
        }
    }

    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeDelegasiModal() {
    document.getElementById('delegasiModal').classList.add('hidden');
    document.body.style.overflow = '';
}

function openRejectModal(id, name) {
    document.getElementById('rejectReqId').value = id;
    document.getElementById('rejectReqInfo').textContent = `Menolak pengajuan izin dari: ${name}`;
    document.getElementById('rejectModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeRejectModal() {
    document.getElementById('rejectModal').classList.add('hidden');
    document.body.style.overflow = '';
}

// Select All Toggle
document.getElementById('modalSelectAll')?.addEventListener('change', function() {
    const isChecked = this.checked;
    document.querySelectorAll('.modal-schedule-item').forEach(item => {
        item.checked = isChecked;
    });
});

// Import moment.js for easier date formatting if not already present
if (typeof moment === 'undefined') {
    const s = document.createElement('script');
    s.src = 'https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/moment.min.js';
    document.head.appendChild(s);
}
</script>

<!-- Lightbox Modal for Attachments -->
<div id="lightboxModal" class="fixed inset-0 z-[200] hidden" style="background:rgba(0,0,0,0.92);">
    <!-- Close -->
    <button onclick="closeLightbox()" class="absolute top-4 right-4 z-10 w-10 h-10 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-all">
        <i class="fas fa-times text-lg"></i>
    </button>
    <!-- Counter -->
    <div id="lightboxCounter" class="absolute top-5 left-1/2 -translate-x-1/2 z-10 text-white/70 text-xs font-bold tracking-widest"></div>
    <!-- Prev -->
    <button id="lightboxPrev" onclick="lightboxNav(-1)" class="absolute left-3 top-1/2 -translate-y-1/2 z-10 w-10 h-10 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-all">
        <i class="fas fa-chevron-left"></i>
    </button>
    <!-- Next -->
    <button id="lightboxNext" onclick="lightboxNav(1)" class="absolute right-3 top-1/2 -translate-y-1/2 z-10 w-10 h-10 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-all">
        <i class="fas fa-chevron-right"></i>
    </button>
    <!-- Image -->
    <div id="lightboxImageWrap" class="absolute inset-0 flex items-center justify-center p-8">
        <img id="lightboxImg" src="" alt="Preview" class="max-w-full max-h-full object-contain rounded-xl shadow-2xl select-none" draggable="false">
    </div>
</div>

<script>
// Lightbox logic
let _lbGalleryId = '';
let _lbIndex = 0;
let _lbTouchStartX = 0;

function openLightbox(galleryId, index) {
    _lbGalleryId = galleryId;
    _lbIndex = index;
    const images = window._lightboxGalleries?.[galleryId] || [];
    if (images.length === 0) return;

    showLightboxImage(images);
    document.getElementById('lightboxModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeLightbox() {
    document.getElementById('lightboxModal').classList.add('hidden');
    document.body.style.overflow = '';
}

function lightboxNav(dir) {
    const images = window._lightboxGalleries?.[_lbGalleryId] || [];
    if (images.length === 0) return;
    _lbIndex = (_lbIndex + dir + images.length) % images.length;
    showLightboxImage(images);
}

function showLightboxImage(images) {
    const img = document.getElementById('lightboxImg');
    const counter = document.getElementById('lightboxCounter');
    img.src = images[_lbIndex];
    counter.textContent = `${_lbIndex + 1} / ${images.length}`;

    // Hide nav if only 1 image
    document.getElementById('lightboxPrev').style.display = images.length > 1 ? '' : 'none';
    document.getElementById('lightboxNext').style.display = images.length > 1 ? '' : 'none';
}

// Keyboard navigation
document.addEventListener('keydown', function(e) {
    const modal = document.getElementById('lightboxModal');
    if (modal.classList.contains('hidden')) return;
    if (e.key === 'Escape') closeLightbox();
    if (e.key === 'ArrowLeft') lightboxNav(-1);
    if (e.key === 'ArrowRight') lightboxNav(1);
});

// Swipe support
const lbWrap = document.getElementById('lightboxImageWrap');
if (lbWrap) {
    lbWrap.addEventListener('touchstart', function(e) {
        _lbTouchStartX = e.changedTouches[0].screenX;
    }, { passive: true });
    lbWrap.addEventListener('touchend', function(e) {
        const diff = e.changedTouches[0].screenX - _lbTouchStartX;
        if (Math.abs(diff) > 50) {
            lightboxNav(diff < 0 ? 1 : -1);
        }
    }, { passive: true });
}

// Click backdrop to close
document.getElementById('lightboxModal')?.addEventListener('click', function(e) {
    if (e.target === this || e.target === document.getElementById('lightboxImageWrap')) {
        closeLightbox();
    }
});
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
