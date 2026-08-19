<?php
/**
 * Pegawai (Staff) Mobile App - Main Entry Point
 * Android-style interface for Staff/Employees
 */

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(employee_mobile_roles());
check_permission('dashboard', 'view');

// Prevent browser/proxy from keeping stale dashboard HTML.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Get current page from query string
$page = isset($_GET['page']) ? $_GET['page'] : 'dashboard';
$valid_pages = ['dashboard', 'absen', 'jurnal', 'cuti', 'jadwal', 'rekap', 'akun', 'data_jurnal', 'izin'];

if (!in_array($page, $valid_pages)) {
    $page = 'dashboard';
}

// Get employee data linked to user
$employee = null;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT e.* FROM employees e 
        JOIN users u ON u.employee_id = e.id 
        WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $employee = $stmt->fetch();
}

// Handle AJAX requests for cuti BEFORE any HTML output
if ($page === 'cuti' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Delete request
    if (isset($_POST['delete_leave'])) {
        header('Content-Type: application/json');

        if (!user_can('leave_balance', 'delete', true)) {
            echo json_encode(['success' => false, 'message' => 'Akses tidak diizinkan']);
            exit;
        }

        // Manual CSRF validation (don't use verify_csrf which redirects)
        $csrf_token = $_POST['csrf_token'] ?? '';
        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
            echo json_encode(['success' => false, 'message' => 'Token tidak valid']);
            exit;
        }

        $leave_id = (int) ($_POST['leave_id'] ?? 0);
        if ($employee && $leave_id > 0) {
            try {
                $pdo->beginTransaction();

                $stmt_req = $pdo->prepare("SELECT id, deduction_details FROM leave_requests WHERE id = ? AND employee_id = ? AND status = 'Pending' LIMIT 1");
                $stmt_req->execute([$leave_id, $employee['id']]);
                $req = $stmt_req->fetch();
                if (!$req) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => 'Hanya pengajuan pending yang bisa dihapus']);
                    exit;
                }

                $details = normalize_leave_deduction_details($req['deduction_details'] ?? '');
                if (!empty($details)) {
                    apply_leave_deduction_details($employee['id'], $details, 'restore');
                }

                $stmt = $pdo->prepare("DELETE FROM leave_requests WHERE id = ? AND employee_id = ? AND status = 'Pending'");
                $stmt->execute([$leave_id, $employee['id']]);

                $pdo->commit();
                echo json_encode(['success' => true, 'message' => 'Pengajuan berhasil dihapus dan saldo dikembalikan']);
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                echo json_encode(['success' => false, 'message' => 'Gagal menghapus']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
        }
        exit;
    }

    // Submit leave request
    if (isset($_POST['submit_leave'])) {
        header('Content-Type: application/json');

        if (!user_can('leave_balance', 'create', true)) {
            echo json_encode(['success' => false, 'message' => 'Akses tidak diizinkan']);
            exit;
        }

        // Manual CSRF validation (don't use verify_csrf which redirects)
        $csrf_token = $_POST['csrf_token'] ?? '';
        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
            echo json_encode(['success' => false, 'message' => 'Token tidak valid']);
            exit;
        }

        $leave_type = $_POST['leave_type'] ?? '';
        $leave_type_id = (int) ($_POST['leave_type_id'] ?? 0);
        if ($leave_type_id <= 0 && $leave_type !== '') {
            $leave_type_id = (int) get_leave_type_id_by_name($leave_type);
        }
        $selected_dates = $_POST['selected_dates'] ?? '';
        $reason = trim($_POST['reason'] ?? '');

        $dates_array = array_filter(explode(',', $selected_dates));

        if ($employee && $leave_type && !empty($dates_array)) {
            sort($dates_array);
            $start_date = $dates_array[0];
            $end_date = end($dates_array);
            $days_count = count($dates_array);

            // Handle file uploads (Consistent with Guru app)
            $uploaded_files = [];

            if (isset($_FILES['attachments'])) {
                $files = $_FILES['attachments'];
                $count = count($files['name']);
                $upload_dir = dirname(__DIR__) . '/uploads/leave_attachments/';
                
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                for ($i = 0; $i < $count; $i++) {
                    if ($files['error'][$i] === UPLOAD_ERR_OK && $i < 5) {
                        $tmp_name = $files['tmp_name'][$i];
                        $original_name = $files['name'][$i];
                        $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
                        
                        // Validate extension
                        $allowed = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx'];
                        if (!in_array($ext, $allowed)) $ext = 'jpg';
                        
                        $name = time() . '_' . uniqid() . '.' . $ext;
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

                $stmt = $pdo->prepare("INSERT INTO leave_requests 
                    (employee_id, leave_type, leave_type_id, start_date, end_date, days_count, reason, selected_dates, attachments, deduction_details, current_approver_role, status_hrd, note_hrd, status_kepsek, note_kepsek) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Sekretaris Yayasan', 'Approved', 'Hanya Mengetahui (HRD)', 'Approved', 'Dilewati otomatis (Staff)')");
                $stmt->execute([
                    $employee['id'],
                    $leave_type,
                    $leave_type_id ?: null,
                    $start_date,
                    $end_date,
                    $days_count,
                    $reason,
                    $selected_dates,
                    !empty($uploaded_files) ? json_encode($uploaded_files) : null,
                    !empty($deduction_details) ? json_encode($deduction_details) : null
                ]);

                $pdo->commit();
                echo json_encode(['success' => true, 'message' => 'Pengajuan cuti berhasil dikirim! Saldo cuti langsung diperbarui.']);
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (function_exists('sims_log')) {
                    sims_log('PEGAWAI_LEAVE_ERROR', $e->getMessage(), ['employee_id' => $employee['id'] ?? null]);
                }
                $safe_message = 'Gagal mengajukan cuti. Silakan coba lagi.';
                // Allow business logic messages (from build_leave_deduction_plan) to pass through
                if (strpos($e->getMessage(), 'Saldo') !== false || strpos($e->getMessage(), 'tidak mencukupi') !== false) {
                    $safe_message = $e->getMessage();
                }
                echo json_encode(['success' => false, 'message' => $safe_message]);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
        }
        exit;
    }
}

// Get user data
$user_name = $_SESSION['nama_lengkap'] ?? 'Pegawai';
$user_photo = $_SESSION['foto'] ?? 'default.png';
$user_initial = strtoupper(substr($user_name, 0, 1));

// Handle form submit for izin pegawai (non-AJAX, with flash redirect).
$is_izin_post = $_SERVER['REQUEST_METHOD'] === 'POST'
    && (
        $page === 'izin'
        || isset($_POST['submit_izin'])
        || isset($_POST['cancel_izin'])
        || (
            isset($_POST['izin_type'], $_POST['izin_date'], $_POST['reason'])
            && !isset($_POST['submit_leave'])
            && !isset($_POST['delete_leave'])
        )
    );

if ($is_izin_post) {
    if (function_exists('ensure_teacher_izin_schema')) {
        ensure_teacher_izin_schema();
    }
    
    // CSRF check
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], (string) $csrf_token)) {
        redirect(APP_URL . '/pegawai?page=izin', 'error', 'Sesi form sudah habis. Silakan kirim ulang.');
    }

    if (!$employee) {
        redirect(APP_URL . '/pegawai?page=izin', 'error', 'Data pegawai tidak ditemukan.');
    }

    if (isset($_POST['cancel_izin'])) {
        $request_id = (int) ($_POST['request_id'] ?? 0);
        try {
            $stmt = $pdo->prepare("UPDATE teacher_izin_requests SET status = 'Cancelled' WHERE id = ? AND employee_id = ? AND status = 'Pending' LIMIT 1");
            $stmt->execute([$request_id, $employee['id']]);
            redirect(APP_URL . '/pegawai?page=izin', 'success', 'Pengajuan izin berhasil dibatalkan.');
        } catch (Exception $e) {
            redirect(APP_URL . '/pegawai?page=izin', 'error', 'Gagal membatalkan izin.');
        }
    }

    $is_submit_izin = isset($_POST['submit_izin']) || (!isset($_POST['cancel_izin']) && isset($_POST['izin_type'], $_POST['izin_date'], $_POST['reason']));
    if ($is_submit_izin) {
        $izin_type = trim((string) ($_POST['izin_type'] ?? ''));
        $izin_date = trim((string) ($_POST['izin_date'] ?? date('Y-m-d')));
        $time_start = trim((string) ($_POST['time_start'] ?? ''));
        $time_end = trim((string) ($_POST['time_end'] ?? ''));
        $reason = trim((string) ($_POST['reason'] ?? ''));

        if ($izin_type === '' || $reason === '') {
            redirect(APP_URL . '/pegawai?page=izin', 'error', 'Data pengajuan belum lengkap.');
        }

        try {
            $stmt = $pdo->prepare("INSERT INTO teacher_izin_requests (employee_id, izin_date, izin_type, time_start, time_end, reason, status, approval_role, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, 'Pending', 'Pimpinan', ?)");
            $stmt->execute([
                $employee['id'],
                $izin_date,
                $izin_type,
                ($time_start !== '' ? $time_start . ':00' : null),
                ($time_end !== '' ? $time_end . ':00' : null),
                $reason,
                $_SESSION['user_id']
            ]);
            redirect(APP_URL . '/pegawai?page=izin', 'success', 'Pengajuan izin berhasil dikirim.');
        } catch (Exception $e) {
            redirect(APP_URL . '/pegawai?page=izin', 'error', 'Gagal mengirim pengajuan izin.');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#5FA8FF">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>
        <?= ucfirst($page) ?> - SIMS Staff
    </title>

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap"
        rel="stylesheet">

    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Mobile CSS -->
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/mobile.css">

    <style>
        * {
            -webkit-tap-highlight-color: transparent;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: #F9FAFB;
            overflow-x: hidden;
        }

        body.staff-app {
            --m3-primary: #4f94ef;
            --m3-primary-strong: #2f72cf;
            --m3-primary-tonal: #eef5ff;
            --m3-primary-tonal-strong: #d8e8ff;
            --m3-bg: #f3f8ff;
            --m3-surface: #ffffff;
            --m3-surface-soft: #f5f9ff;
            --m3-line: rgba(94, 148, 224, 0.26);
            --m3-shadow: 0 18px 36px -24px rgba(38, 92, 171, 0.44), 0 10px 20px -18px rgba(38, 92, 171, 0.26);
            
            --guru-accent-cyan: #0ea5e9;
            --guru-accent-cyan-soft: #ecfeff;
            --guru-accent-violet: #8b5cf6;
            --guru-accent-violet-soft: #f5f3ff;
            --guru-accent-amber: #f59e0b;
            --guru-accent-amber-soft: #fff7ed;
            --guru-accent-emerald: #2f72cf;
            --guru-accent-emerald-soft: #eef5ff;
            --guru-accent-rose: #f43f5e;
            --guru-accent-rose-soft: #fff1f2;
        }

        body.staff-app::before {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: -1;
            pointer-events: none;
            background:
                radial-gradient(circle at top right, rgba(255, 255, 255, 0.14), transparent 28%),
                radial-gradient(circle at left 18%, rgba(14, 165, 233, 0.1), transparent 22%),
                linear-gradient(135deg, #2f72cf 0%, #3f85df 50%, #4a95ee 100%);
            height: 340px;
            clip-path: ellipse(120% 82% at 50% 0%);
        }

        .staff-app .mobile-muted-card {
            background: linear-gradient(180deg, rgba(255,255,255,0.96), rgba(247,250,255,0.92));
            border: 1px solid rgba(133, 182, 255, 0.18);
            box-shadow: 0 16px 30px -24px rgba(76, 141, 255, 0.28);
        }

        .staff-app .soft-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.35rem 0.7rem;
            border-radius: 999px;
            font-size: 0.58rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .staff-app [class*="bg-emerald-50"] {
            background-color: var(--m3-primary-tonal) !important;
        }
        .staff-app [class*="text-emerald-600"] {
            color: var(--m3-primary-strong) !important;
        }
        .staff-app [class*="bg-emerald-600"] {
            background-color: var(--m3-primary-strong) !important;
        }
        .staff-app [class*="border-emerald-100"] {
            border-color: var(--m3-primary-tonal-strong) !important;
        }
    </style>
</head>

<body class="mobile-app staff-app">

    <?php include __DIR__ . '/components/header.php'; ?>

    <?php
    $mobile_flash = null;
    if (isset($_SESSION['flash']) && is_array($_SESSION['flash'])) {
        $mobile_flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
    }
    $mobile_flash_type = strtolower((string) ($mobile_flash['type'] ?? ''));
    $mobile_flash_message = trim((string) ($mobile_flash['message'] ?? ''));
    $mobile_flash_styles = [
        'success' => 'border-blue-200 bg-blue-50 text-blue-700',
        'error' => 'border-rose-200 bg-rose-50 text-rose-700',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-700',
        'info' => 'border-blue-200 bg-blue-50 text-blue-700'
    ];
    $mobile_flash_class = $mobile_flash_styles[$mobile_flash_type] ?? $mobile_flash_styles['info'];
    ?>

    <?php if ($mobile_flash_message !== ''): ?>
        <div id="staff-flash-message" class="mobile-container mt-2 mb-2 animate-fade-in">
            <div class="rounded-2xl border px-4 py-3 text-[0.7rem] font-bold <?= $mobile_flash_class ?>">
                <?= htmlspecialchars($mobile_flash_message) ?>
            </div>
        </div>
        <script>
            setTimeout(function () {
                const flashEl = document.getElementById('staff-flash-message');
                if (flashEl) {
                    flashEl.style.transition = 'opacity 300ms ease';
                    flashEl.style.opacity = '0';
                    setTimeout(() => flashEl.remove(), 300);
                }
            }, 4000);
        </script>
    <?php endif; ?>

    <main class="mobile-container mobile-content" style="margin-top: -1rem;">
        <?php
        $view_file = __DIR__ . '/views/' . $page . '.php';
        if (file_exists($view_file)) {
            include $view_file;
        } else {
            echo '<div class="empty-state">
                <div class="empty-state-icon"><i class="fas fa-exclamation-triangle"></i></div>
                <p class="empty-state-title">Halaman tidak ditemukan</p>
            </div>';
        }
        ?>
    </main>

    <?php include __DIR__ . '/components/bottom_nav.php'; ?>

    <!-- Mobile JS -->
    <script src="<?= APP_URL ?>/assets/js/mobile.js"></script>
    <script>
        // Initialize API
        AttendanceAPI.init('<?= APP_URL ?>');
        JournalAPI.init('<?= APP_URL ?>', 'staff');
    </script>
</body>

</html>
