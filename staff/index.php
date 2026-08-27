<?php
/**
 * Staff Mobile App - Main Entry Point
 * Android-style interface for Staff
 */

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role('Staff');
ensure_teacher_izin_schema();

// ============================================
// Auto-migration: staff_schedules & staff_journals tables
// ============================================
function ensure_staff_schedules_table() {
    global $pdo;
    static $done = false;
    if ($done) return;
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
    } catch (Exception $e) { /* permissive */ }
    $done = true;
}
ensure_staff_schedules_table();

function ensure_staff_journals_table() {
    global $pdo;
    static $done = false;
    if ($done) return;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS staff_journals (
                id INT AUTO_INCREMENT PRIMARY KEY,
                employee_id INT NOT NULL,
                schedule_id INT NULL,
                izin_request_id INT NULL,
                leave_request_id INT NULL,
                journal_date DATE NOT NULL,
                room_name VARCHAR(100) NULL,
                work_type VARCHAR(100) NULL,
                duty_role_label VARCHAR(100) NULL,
                class_name VARCHAR(100) NULL,
                subject VARCHAR(255) NULL,
                activity TEXT NULL,
                topic VARCHAR(255) NULL,
                student_attendance TEXT NULL,
                description TEXT NULL,
                start_time TIME NULL,
                end_time TIME NULL,
                notes TEXT NULL,
                status ENUM('Submitted','Off','Pending','Draft') DEFAULT 'Submitted',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_staff_j_emp (employee_id),
                INDEX idx_staff_j_date (journal_date),
                INDEX idx_staff_j_sched (schedule_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $cols = $pdo->query("SHOW COLUMNS FROM staff_journals")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('izin_request_id', $cols, true)) {
            $pdo->exec("ALTER TABLE staff_journals ADD COLUMN izin_request_id INT NULL AFTER schedule_id");
        }
        if (!in_array('leave_request_id', $cols, true)) {
            $pdo->exec("ALTER TABLE staff_journals ADD COLUMN leave_request_id INT NULL AFTER izin_request_id");
        }
        if (!in_array('class_name', $cols, true)) {
            $pdo->exec("ALTER TABLE staff_journals ADD COLUMN class_name VARCHAR(100) NULL AFTER duty_role_label");
        }
        if (!in_array('subject', $cols, true)) {
            $pdo->exec("ALTER TABLE staff_journals ADD COLUMN subject VARCHAR(255) NULL AFTER class_name");
        }
        if (!in_array('topic', $cols, true)) {
            $pdo->exec("ALTER TABLE staff_journals ADD COLUMN topic VARCHAR(255) NULL AFTER activity");
        }
        if (!in_array('student_attendance', $cols, true)) {
            $pdo->exec("ALTER TABLE staff_journals ADD COLUMN student_attendance TEXT NULL AFTER topic");
        }
    } catch (Exception $e) { /* permissive */ }
    $done = true;
}
ensure_staff_journals_table();

// Prevent browser/proxy from keeping stale dashboard HTML.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

    // Get current page from query string
    $page = isset($_GET['page']) ? $_GET['page'] : 'dashboard';
    $valid_pages = ['dashboard', 'absen', 'jurnal', 'cuti', 'jadwal', 'rekap', 'ibadah', 'akun', 'keterlambatan', 'rekap_keterlambatan', 'data_jurnal', 'izin'];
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

// ============================================
// Handle AJAX: Create Schedule Period
// ============================================
if ($page === 'jadwal' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_schedule_period'])) {
    header('Content-Type: application/json');
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid']);
        exit;
    }

    if ($employee) {
        $period_name = trim($_POST['period_name'] ?? '');
        $start_date = trim($_POST['start_date'] ?? '');
        $end_date = trim($_POST['end_date'] ?? '');

        if (empty($period_name) || empty($start_date) || empty($end_date)) {
            echo json_encode(['success' => false, 'message' => 'Semua field wajib diisi']);
            exit;
        }

        try {
            $stmt = $pdo->prepare("INSERT INTO staff_schedule_periods (employee_id, period_name, start_date, end_date, status) VALUES (?, ?, ?, ?, 'Pending')");
            $stmt->execute([$employee['id'], $period_name, $start_date, $end_date]);
            echo json_encode(['success' => true, 'message' => 'Periode Jadwal berhasil dibuat']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Gagal membuat Periode Jadwal']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Data pegawai tidak ditemukan']);
    }
    exit;
}

// ============================================
// Handle AJAX: Delete Schedule Period
// ============================================
if ($page === 'jadwal' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_schedule_period'])) {
    header('Content-Type: application/json');
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid']);
        exit;
    }

    $period_id = (int)($_POST['period_id'] ?? 0);
    if ($employee && $period_id > 0) {
        try {
            // Check if there are schedules tied to this period
            $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM staff_schedules WHERE period_id = ? AND employee_id = ?");
            $stmt_check->execute([$period_id, $employee['id']]);
            if ($stmt_check->fetchColumn() > 0) {
                echo json_encode(['success' => false, 'message' => 'Tidak bisa menghapus periode yang sudah memiliki jadwal. Hapus jadwalnya terlebih dahulu.']);
                exit;
            }

            $stmt = $pdo->prepare("DELETE FROM staff_schedule_periods WHERE id = ? AND employee_id = ?");
            $stmt->execute([$period_id, $employee['id']]);
            if ($stmt->rowCount() > 0) {
                echo json_encode(['success' => true, 'message' => 'Periode Jadwal berhasil dihapus']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Periode tidak ditemukan atau Anda tidak memiliki akses']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Gagal menghapus Periode Jadwal']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Data tidak valid']);
    }
    exit;
}

// ============================================
// Handle AJAX: Submit Schedule Proposal
// ============================================
if ($page === 'jadwal' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_schedule'])) {
    header('Content-Type: application/json');
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid']);
        exit;
    }

    if ($employee) {
        $period_id = (int)($_POST['period_id'] ?? 0);
        $days = $_POST['days'] ?? [];
        $jam_kegiatan = trim($_POST['jam_kegiatan'] ?? '');
        $activity = trim($_POST['activity'] ?? '');
        $class_name = trim($_POST['class_name'] ?? '');
        
        // Removed fields, so we assign default or empty values
        $unit = '';
        $duty_role = '';
        $hours_count = 1;

        if ($period_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Pilih Periode Jadwal terlebih dahulu']);
            exit;
        }

        if (empty($days) || !is_array($days) || empty($jam_kegiatan) || empty($activity)) {
            echo json_encode(['success' => false, 'message' => 'Hari, waktu, dan aktivitas wajib diisi']);
            exit;
        }
        
        $times = explode('-', $jam_kegiatan);
        if (count($times) !== 2) {
            echo json_encode(['success' => false, 'message' => 'Format jam kegiatan tidak valid']);
            exit;
        }
        $start_time = str_replace('.', ':', trim($times[0]));
        $end_time = str_replace('.', ':', trim($times[1]));

        try {
            // Get period dates
            $stmt_p = $pdo->prepare("SELECT start_date, end_date FROM staff_schedule_periods WHERE id = ? AND employee_id = ?");
            $stmt_p->execute([$period_id, $employee['id']]);
            $period = $stmt_p->fetch();

            if (!$period) {
                echo json_encode(['success' => false, 'message' => 'Periode Jadwal tidak valid']);
                exit;
            }

            $pdo->beginTransaction();

            $stmt_insert = $pdo->prepare("INSERT INTO staff_schedules 
                (employee_id, staff_name, schedule_code, period_id, day, start_time, end_time, start_date, end_date, activity, class_name, unit, hours_count, duty_role, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')");

            foreach ($days as $day_name) {
                $code = 'SS-' . $employee['id'] . '-' . strtoupper(substr($day_name, 0, 3)) . '-' . date('His') . '-' . rand(10,99);
                $stmt_insert->execute([
                    $employee['id'],
                    $employee['full_name'],
                    $code,
                    $period_id,
                    $day_name,
                    $start_time,
                    $end_time,
                    $period['start_date'],
                    $period['end_date'],
                    $activity,
                    $class_name,
                    $unit,
                    $hours_count,
                    $duty_role
                ]);
            }
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Pengajuan jadwal berhasil dikirim, menunggu persetujuan admin']);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            file_put_contents('error_log.txt', $e->getMessage() . "\n", FILE_APPEND);
            echo json_encode(['success' => false, 'message' => 'Gagal mengajukan jadwal: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Data pegawai tidak ditemukan']);
    }
    exit;
}

// Handle AJAX: Delete Schedule Proposal (only Pending)
if ($page === 'jadwal' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_schedule'])) {
    header('Content-Type: application/json');
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid']);
        exit;
    }

    $schedule_id = (int)($_POST['schedule_id'] ?? 0);
    if ($employee && $schedule_id > 0) {
        try {
            $stmt = $pdo->prepare("DELETE FROM staff_schedules WHERE id = ? AND employee_id = ? AND status = 'Pending'");
            $stmt->execute([$schedule_id, $employee['id']]);
            if ($stmt->rowCount() > 0) {
                echo json_encode(['success' => true, 'message' => 'Pengajuan jadwal berhasil dihapus']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Hanya pengajuan pending yang bisa dihapus']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Gagal menghapus']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
    }
    exit;
}

// Handle Update Profile Data
if ($page === 'akun' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!verify_csrf()) {
        redirect(APP_URL . '/staff/index.php?page=akun', 'error', 'Token CSRF tidak valid.');
    }
    
    if ($employee) {
        $full_name = trim($_POST['full_name'] ?? '');
        $name_with_title = trim($_POST['name_with_title'] ?? '');
        $employee_id_val = trim($_POST['employee_id'] ?? '');
        $niy = trim($_POST['niy'] ?? '');
        $nik = trim($_POST['nik'] ?? '');
        $gender = trim($_POST['gender'] ?? '');
        $marital_status = trim($_POST['marital_status'] ?? '');
        $birth_place = trim($_POST['birth_place'] ?? '');
        $birth_date = trim($_POST['birth_date'] ?? '');
        if (empty($birth_date)) $birth_date = null;
        $mother_name = trim($_POST['mother_name'] ?? '');
        $ktp_regency = trim($_POST['ktp_regency'] ?? '');
        $ktp_district = trim($_POST['ktp_district'] ?? '');
        $ktp_village = trim($_POST['ktp_village'] ?? '');
        $ktp_address = trim($_POST['ktp_address'] ?? '');
        $current_regency = trim($_POST['current_regency'] ?? '');
        $current_district = trim($_POST['current_district'] ?? '');
        $current_village = trim($_POST['current_village'] ?? '');
        $current_address = trim($_POST['current_address'] ?? '');
        $pendidikan_terakhir = trim($_POST['pendidikan_terakhir'] ?? '');
        $disabilitas = trim($_POST['disabilitas'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if (empty($full_name)) {
            redirect(APP_URL . '/staff/index.php?page=akun', 'error', 'Nama Lengkap wajib diisi.');
        }
        if (empty($phone) || empty($email)) {
            redirect(APP_URL . '/staff/index.php?page=akun', 'error', 'No. HP dan Email wajib diisi.');
        }

        try {
            $stmt = $pdo->prepare("UPDATE employees SET 
                full_name = ?, name_with_title = ?, employee_id = ?, niy = ?, nik = ?, gender = ?, marital_status = ?, birth_place = ?, birth_date = ?, mother_name = ?, pendidikan_terakhir = ?, disabilitas = ?, ktp_regency = ?, ktp_district = ?, ktp_village = ?, ktp_address = ?, current_regency = ?, current_district = ?, current_village = ?, current_address = ?, phone = ?, email = ?
                WHERE id = ?");
            $stmt->execute([$full_name, $name_with_title, $employee_id_val, $niy, $nik, $gender, $marital_status, $birth_place, $birth_date, $mother_name, $pendidikan_terakhir, $disabilitas, $ktp_regency, $ktp_district, $ktp_village, $ktp_address, $current_regency, $current_district, $current_village, $current_address, $phone, $email, $employee['id']]);
            
            // Update session if name changed
            $_SESSION['nama_lengkap'] = $full_name;
            
            $_SESSION['akun_alert'] = ['type' => 'success', 'message' => 'Profil berhasil diperbarui.'];
            header("Location: " . APP_URL . "/staff/index.php?page=akun");
            exit;
        } catch (Exception $e) {
            $_SESSION['akun_alert'] = ['type' => 'error', 'message' => 'Gagal memperbarui profil.'];
            header("Location: " . APP_URL . "/staff/index.php?page=akun");
            exit;
        }
    }
}

// Handle Profile Photo Upload
if ($page === 'akun' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_photo'])) {
    if (!verify_csrf()) {
        redirect(APP_URL . '/staff/index.php?page=akun', 'error', 'Token CSRF tidak valid.');
    }

    if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['profile_photo'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png'];

        if (!in_array($ext, $allowed)) {
            redirect(APP_URL . '/staff/index.php?page=akun', 'error', 'Format foto harus JPG, JPEG, atau PNG.');
        }

        if ($file['size'] > 2 * 1024 * 1024) { // 2MB max
            $_SESSION['akun_alert'] = ['type' => 'error', 'message' => 'Ukuran foto maksimal 2MB.'];
            header("Location: " . APP_URL . "/staff/index.php?page=akun");
            exit;
        }

        $upload_dir = dirname(__DIR__) . '/uploads/users/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        $new_filename = 'user_' . $_SESSION['user_id'] . '_' . time() . '.' . $ext;
        $destination = $upload_dir . $new_filename;

        if (move_uploaded_file($file['tmp_name'], $destination)) {
            try {
                // Delete old photo if it's not default
                $stmt = $pdo->prepare("SELECT foto FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $old_photo = $stmt->fetchColumn();
                
                if ($old_photo && $old_photo !== 'default.png' && file_exists($upload_dir . $old_photo)) {
                    unlink($upload_dir . $old_photo);
                }

                // Update DB
                $stmt = $pdo->prepare("UPDATE users SET foto = ? WHERE id = ?");
                $stmt->execute([$new_filename, $_SESSION['user_id']]);

                // Update Session
                $_SESSION['foto'] = $new_filename;
                
                $_SESSION['akun_alert'] = ['type' => 'success', 'message' => 'Foto profil berhasil diperbarui.'];
                header("Location: " . APP_URL . "/staff/index.php?page=akun");
                exit;
            } catch (Exception $e) {
                $_SESSION['akun_alert'] = ['type' => 'error', 'message' => 'Gagal menyimpan foto ke database.'];
                header("Location: " . APP_URL . "/staff/index.php?page=akun");
                exit;
            }
        } else {
            $_SESSION['akun_alert'] = ['type' => 'error', 'message' => 'Gagal mengupload foto.'];
            header("Location: " . APP_URL . "/staff/index.php?page=akun");
            exit;
        }
    }
}

// Handle AJAX requests for cuti BEFORE any HTML output
if ($page === 'cuti' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Delete request
    if (isset($_POST['delete_leave'])) {
        header('Content-Type: application/json');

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
        // Disable error reporting for API response to prevent HTML warnings breaking JSON
        error_reporting(0);
        ini_set('display_errors', 0);

        header('Content-Type: application/json');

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

            // Handle file uploads
            $uploaded_files = [];

            if (isset($_FILES['attachments'])) {
                $files = $_FILES['attachments'];
                $count = count($files['name']);

                // Ensure upload directory exists
                $upload_dir = dirname(__DIR__) . '/uploads/leave_attachments/';
                if (!file_exists($upload_dir)) {
                    if (!mkdir($upload_dir, 0777, true)) {
                        // Try to continue anyway, maybe it exists but is not writable (will fail later)
                    }
                }

                for ($i = 0; $i < $count; $i++) {
                    if ($files['error'][$i] === UPLOAD_ERR_OK && $i < 5) {
                        try {
                            $tmp_name = $files['tmp_name'][$i];
                            $original_name = $files['name'][$i];
                            $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
                            
                            // Validate extension (security)
                            $allowed = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx'];
                            if (!in_array($ext, $allowed)) {
                                $ext = 'jpg'; // fallback
                            }
                            
                            $name = time() . '_' . uniqid() . '.' . $ext;
                            $destination = $upload_dir . $name;

                            // Move the file (Client side already compressed it)
                            if (move_uploaded_file($tmp_name, $destination)) {
                                $uploaded_files[] = 'uploads/leave_attachments/' . $name;
                            } else {
                                throw new Exception("Failed to move uploaded file");
                            }

                        } catch (Throwable $t) {
                            // Log specific image error but continue
                            if (function_exists('sims_log')) {
                                sims_log('LEAVE_UPLOAD_ERROR', $t->getMessage());
                            }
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
                
                $delegation_details = $_POST['delegation_details'] ?? null;
                if ($delegation_details === '{}' || empty(json_decode($delegation_details, true))) {
                    $delegation_details = null;
                }

                $stmt = $pdo->prepare("INSERT INTO leave_requests 
                    (employee_id, leave_type, leave_type_id, start_date, end_date, days_count, reason, selected_dates, attachments, deduction_details, delegation_details, current_approver_role, status_hrd, note_hrd, status_kepsek, note_kepsek) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Sekretaris Yayasan', 'Approved', 'Hanya Mengetahui (HRD)', 'Approved', 'Dilewati otomatis (Staff)')");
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
                    !empty($deduction_details) ? json_encode($deduction_details) : null,
                    $delegation_details
                ]);

                $pdo->commit();
                echo json_encode(['success' => true, 'message' => 'Pengajuan cuti berhasil dikirim! Saldo cuti langsung diperbarui.']);
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                // Log error via proper logging system
                if (function_exists('sims_log')) {
                    sims_log('LEAVE_REQUEST_ERROR', $e->getMessage(), [
                        'trace' => $e->getTraceAsString(),
                        'employee_id' => $employee['id'] ?? null
                    ]);
                }

                echo json_encode(['success' => false, 'message' => 'Gagal mengajukan cuti. Silakan coba lagi.']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
        }
        exit;
    }
}

// Handle AJAX requests for student lateness BEFORE any HTML output
if ($page === 'keterlambatan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    $csrf_token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Token tidak valid']);
        exit;
    }

    if (isset($_POST['save_student_lateness'])) {
        ensure_student_late_reports_table($pdo);

        $student_id = (int) ($_POST['student_id'] ?? 0);
        $note = trim($_POST['note'] ?? '');
        $late_date = date('Y-m-d');

        if (!$employee || $student_id <= 0 || $note === '') {
            echo json_encode(['success' => false, 'message' => 'Data belum lengkap']);
            exit;
        }

        try {
            $stmt = $pdo->prepare("SELECT id, nama_lengkap, kelas, jenjang FROM students WHERE id = ? LIMIT 1");
            $stmt->execute([$student_id]);
            $student = $stmt->fetch();

            if (!$student) {
                echo json_encode(['success' => false, 'message' => 'Siswa tidak ditemukan']);
                exit;
            }

            $teacher_scope = normalize_education_scope($employee['employment_unit'] ?? '');
            $student_scope = normalize_education_scope($student['jenjang'] ?? '');

            // SMP & SMA share the same student pool
            $smp_sma = ['SMP', 'SMA'];
            $scope_match = ($teacher_scope === '' || $student_scope === '' || $student_scope === $teacher_scope
                || (in_array($teacher_scope, $smp_sma, true) && in_array($student_scope, $smp_sma, true)));

            if (!$scope_match) {
                echo json_encode(['success' => false, 'message' => 'Siswa berada di luar jenjang guru Anda']);
                exit;
            }

            $stmt = $pdo->prepare("
                INSERT INTO student_late_reports
                    (student_id, teacher_id, late_date, note, student_name, student_class, student_level, teacher_name, teacher_unit)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    teacher_id = VALUES(teacher_id),
                    note = VALUES(note),
                    student_name = VALUES(student_name),
                    student_class = VALUES(student_class),
                    student_level = VALUES(student_level),
                    teacher_name = VALUES(teacher_name),
                    teacher_unit = VALUES(teacher_unit),
                    updated_at = CURRENT_TIMESTAMP
            ");
            $stmt->execute([
                $student['id'],
                $employee['id'],
                $late_date,
                $note,
                $student['nama_lengkap'],
                $student['kelas'] ?? null,
                $student['jenjang'] ?? null,
                $employee['full_name'] ?? ($_SESSION['nama_lengkap'] ?? 'Staff'),
                $employee['employment_unit'] ?? null
            ]);

            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM student_late_reports
                WHERE student_id = ?
                  AND YEAR(late_date) = YEAR(CURDATE())
                  AND MONTH(late_date) = MONTH(CURDATE())
            ");
            $stmt->execute([$student['id']]);
            $monthly_late_count = (int) $stmt->fetchColumn();

            $warning_message = null;
            if ($monthly_late_count >= 3) {
                $warning_message = 'Maaf ananda ' . $student['nama_lengkap'] . ' sudah terlambat ' . $monthly_late_count . ' kali bulan ini silahkan di pulangkan atau laporkan ke kepala sekolah';
            }

            echo json_encode([
                'success' => true,
                'message' => 'Catatan keterlambatan berhasil disimpan',
                'record' => [
                    'student_name' => $student['nama_lengkap'],
                    'student_class' => $student['kelas'] ?? '-',
                    'student_level' => $student['jenjang'] ?? '-',
                    'late_date' => $late_date,
                    'note' => $note,
                    'monthly_late_count' => $monthly_late_count
                ],
                'monthly_late_count' => $monthly_late_count,
                'warning_message' => $warning_message
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Gagal menyimpan keterlambatan']);
        }
        exit;
    }
}

// Handle form submit for izin guru (non-AJAX, with flash redirect).
// Robust to PWA/navigation edge-cases where query `?page=izin` may be dropped on submit.
$is_izin_post = $_SERVER['REQUEST_METHOD'] === 'POST'
    && (
        $page === 'izin'
        || isset($_POST['submit_izin'])
        || isset($_POST['cancel_izin'])
        || (
            isset($_POST['izin_type'], $_POST['izin_date'], $_POST['reason'])
            && !isset($_POST['submit_leave'])
            && !isset($_POST['save_student_lateness'])
            && !isset($_POST['delete_leave'])
        )
    );

if ($is_izin_post) {
    ensure_teacher_izin_schema();
    $csrf_token = $_POST['csrf_token'] ?? '';
    $csrf_valid = !empty($_SESSION['csrf_token']) && is_string($csrf_token) && hash_equals((string) $_SESSION['csrf_token'], $csrf_token);
    if (!$csrf_valid) {
        // Fallback for stale cached pages/PWA: still allow same-origin submissions.
        $normalize_host = static function ($value) {
            $host = strtolower(trim((string) $value));
            if ($host === '') {
                return '';
            }
            if (strpos($host, '://') === false) {
                $host = 'http://' . $host;
            }
            $parsed = (string) (parse_url($host, PHP_URL_HOST) ?? '');
            return strtolower(trim($parsed));
        };

        $app_host = $normalize_host((string) parse_url((string) APP_URL, PHP_URL_HOST));
        if ($app_host === '') {
            $app_host = $normalize_host((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
        }

        $origin_host = $normalize_host((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $referer_host = $normalize_host((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        $fetch_site = strtolower(trim((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
        $is_same_site_fetch = in_array($fetch_site, ['same-origin', 'same-site', 'none'], true);

        if (($app_host !== '' && ($origin_host === $app_host || $referer_host === $app_host)) || $is_same_site_fetch) {
            $csrf_valid = true;
            if (function_exists('csrf_regenerate')) {
                csrf_regenerate();
            }
        }
    }
    if (!$csrf_valid) {
        redirect(APP_URL . '/staff?page=izin', 'error', 'Sesi form sudah habis. Silakan kirim ulang.');
    }

    if (!$employee) {
        redirect(APP_URL . '/staff?page=izin', 'error', 'Data pegawai tidak ditemukan.');
    }

    if (isset($_POST['cancel_izin'])) {
        $request_id = (int) ($_POST['request_id'] ?? 0);
        if ($request_id <= 0) {
            redirect(APP_URL . '/staff?page=izin', 'error', 'Request izin tidak valid.');
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE teacher_izin_requests
                SET status = 'Cancelled', updated_at = NOW()
                WHERE id = ?
                  AND employee_id = ?
                  AND status = 'Pending'
                LIMIT 1
            ");
            $stmt->execute([$request_id, $employee['id']]);

            if ($stmt->rowCount() > 0) {
                redirect(APP_URL . '/staff?page=izin', 'success', 'Pengajuan izin berhasil dibatalkan.');
            }

            redirect(APP_URL . '/staff?page=izin', 'warning', 'Pengajuan tidak bisa dibatalkan.');
        } catch (Exception $e) {
            redirect(APP_URL . '/staff?page=izin', 'error', 'Gagal membatalkan izin.');
        }
    }

    $is_submit_izin = isset($_POST['submit_izin']) || (!isset($_POST['cancel_izin']) && isset($_POST['izin_type'], $_POST['izin_date'], $_POST['reason']));
    if ($is_submit_izin) {
        $izin_type = trim((string) ($_POST['izin_type'] ?? ''));
        $izin_date = trim((string) ($_POST['izin_date'] ?? date('Y-m-d')));
        $time_start = trim((string) ($_POST['time_start'] ?? ''));
        $time_end = trim((string) ($_POST['time_end'] ?? ''));
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $replacement_employee_id = (int) ($_POST['replacement_employee_id'] ?? $_POST['replacement_employee_id_global'] ?? 0);
        if ($replacement_employee_id <= 0) $replacement_employee_id = null;

        // Per-schedule replacement mapping (JSON from frontend)
        $schedule_replacements_raw = trim((string) ($_POST['schedule_replacements'] ?? ''));
        $schedule_replacements = [];
        if ($schedule_replacements_raw !== '' && $schedule_replacements_raw !== '{}') {
            $decoded = json_decode($schedule_replacements_raw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $sched_id => $repl_id) {
                    $sched_id = (int) $sched_id;
                    $repl_id = (int) $repl_id;
                    if ($sched_id > 0 && $repl_id > 0) {
                        $schedule_replacements[$sched_id] = $repl_id;
                    }
                }
            }
            // Use first replacement as primary for backward compat
            if (empty($replacement_employee_id) && !empty($schedule_replacements)) {
                $replacement_employee_id = reset($schedule_replacements);
            }
        }

        $allowed_types = ['tidak_masuk', 'keluar_kelas', 'keluar_sekolah'];
        if (!in_array($izin_type, $allowed_types, true)) {
            redirect(APP_URL . '/staff?page=izin', 'error', 'Jenis izin tidak valid.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $izin_date)) {
            redirect(APP_URL . '/staff?page=izin', 'error', 'Tanggal izin tidak valid.');
        }
        if ($reason === '') {
            redirect(APP_URL . '/staff?page=izin', 'error', 'Alasan izin wajib diisi.');
        }

        if ($izin_type === 'keluar_kelas' || $izin_type === 'keluar_sekolah') {
            $has_time = preg_match('/^\d{2}:\d{2}$/', $time_start) && preg_match('/^\d{2}:\d{2}$/', $time_end);
            if ($izin_type === 'keluar_kelas' && !$has_time) {
                redirect(APP_URL . '/staff?page=izin', 'error', 'Jam mulai dan jam selesai wajib diisi untuk izin keluar kelas.');
            }

            if ($has_time) {
                if ($time_start >= $time_end) {
                    redirect(APP_URL . '/staff?page=izin', 'error', 'Rentang jam izin tidak valid.');
                }
                $time_start .= ':00';
                $time_end .= ':00';
            } else {
                $time_start = null;
                $time_end = null;
            }
        } else {
            $time_start = null;
            $time_end = null;
        }

        // 1. Wajib upload foto bukti (mandatory upload)
        if (empty($_FILES['izin_attachments']['name'][0])) {
            redirect(APP_URL . '/staff?page=izin', 'error', 'Foto bukti wajib diupload.');
        }

        try {
            // Handle file uploads
            $attachment_filenames = [];
            if (!empty($_FILES['izin_attachments']['name'][0])) {
                $upload_dir = dirname(__DIR__) . '/uploads/izin_attachments';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
                $max_size = 2 * 1024 * 1024; // 2MB
                $max_files = 5;

                $file_count = count($_FILES['izin_attachments']['name']);
                for ($i = 0; $i < min($file_count, $max_files); $i++) {
                    if ($_FILES['izin_attachments']['error'][$i] !== UPLOAD_ERR_OK) continue;
                    if (!in_array($_FILES['izin_attachments']['type'][$i], $allowed_types)) continue;

                    $ext = pathinfo($_FILES['izin_attachments']['name'][$i], PATHINFO_EXTENSION);
                    $file_size = $_FILES['izin_attachments']['size'][$i];
                    $tmp_name = $_FILES['izin_attachments']['tmp_name'][$i];
                    
                    if ($file_size > $max_size) {
                        // Compress the image and save it as JPG for better compression
                        $filename = 'izin_' . (int)$employee['id'] . '_' . date('Ymd_His') . '_' . $i . '.jpg';
                        $dest = $upload_dir . '/' . $filename;
                        
                        if (function_exists('auto_compress_image')) {
                            if (auto_compress_image($tmp_name, $dest)) {
                                $attachment_filenames[] = $filename;
                            }
                        }
                    } else {
                        // Keep original extension if not over max size
                        $filename = 'izin_' . (int)$employee['id'] . '_' . date('Ymd_His') . '_' . $i . '.' . strtolower($ext);
                        $dest = $upload_dir . '/' . $filename;
                        
                        if (move_uploaded_file($tmp_name, $dest)) {
                            $attachment_filenames[] = $filename;
                        }
                    }
                }
            }

            if (empty($attachment_filenames)) {
                redirect(APP_URL . '/staff?page=izin', 'error', 'Foto bukti tidak valid atau terlalu besar (maksimal 2MB, JPG/PNG).');
            }

            $attachments_json = !empty($attachment_filenames) ? json_encode($attachment_filenames) : null;

            $payload = [
                'employee_id' => (int) $employee['id'],
                'izin_date' => $izin_date,
                'izin_type' => $izin_type,
                'time_start' => $time_start,
                'time_end' => $time_end,
                'reason' => $reason,
                'replacement_employee_id' => $replacement_employee_id,
                'status' => 'Approved',
                'approval_role' => 'Auto Approved',
                'created_by_user_id' => (int) ($_SESSION['user_id'] ?? 0),
                'attachments' => $attachments_json,
                'schedule_replacements' => (!empty($schedule_replacements) ? json_encode($schedule_replacements) : null)
            ];

            // Try widest payload first, then gracefully fallback for old schemas.
            $insert_variants = [
                ['employee_id', 'izin_date', 'izin_type', 'time_start', 'time_end', 'reason', 'replacement_employee_id', 'status', 'approval_role', 'created_by_user_id', 'attachments', 'schedule_replacements'],
                ['employee_id', 'izin_date', 'izin_type', 'time_start', 'time_end', 'reason', 'replacement_employee_id', 'status', 'approval_role', 'created_by_user_id', 'attachments'],
                ['employee_id', 'izin_date', 'izin_type', 'time_start', 'time_end', 'reason', 'replacement_employee_id', 'status', 'approval_role', 'created_by_user_id'],
                ['employee_id', 'izin_date', 'izin_type', 'time_start', 'time_end', 'reason', 'replacement_employee_id', 'status', 'approval_role'],
                ['employee_id', 'izin_date', 'izin_type', 'time_start', 'time_end', 'reason', 'replacement_employee_id', 'status'],
                ['employee_id', 'izin_date', 'izin_type', 'time_start', 'time_end', 'reason', 'status', 'approval_role', 'created_by_user_id'],
                ['employee_id', 'izin_date', 'izin_type', 'time_start', 'time_end', 'reason', 'status'],
                ['employee_id', 'izin_date', 'izin_type', 'reason']
            ];

            $insert_ok = false;
            $last_error = '';
            foreach ($insert_variants as $insert_cols) {
                $insert_vals = [];
                foreach ($insert_cols as $col_name) {
                    $insert_vals[] = $payload[$col_name] ?? null;
                }

                $placeholders = implode(',', array_fill(0, count($insert_cols), '?'));
                $sql = "INSERT INTO teacher_izin_requests (" . implode(',', $insert_cols) . ") VALUES ($placeholders)";
                try {
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($insert_vals);
                    $insert_ok = true;
                    break;
                } catch (Throwable $variant_error) {
                    $last_error = (string) $variant_error->getMessage();
                }
            }

            if (!$insert_ok) {
                throw new Exception($last_error !== '' ? $last_error : 'Tidak dapat menyimpan izin ke database.');
            }

            $request_id = (int) $pdo->lastInsertId();

            // Perform instant delegation and approval side effects for staff
            // 1. Auto-set attendance to "Izin" for izin_type = tidak_masuk
            if ($izin_type === 'tidak_masuk') {
                $stmtCheckAtt = $pdo->prepare("SELECT id FROM attendance_records WHERE employee_id = ? AND attendance_date = ? LIMIT 1");
                $stmtCheckAtt->execute([$employee['id'], $izin_date]);
                $existing_att_id = (int) ($stmtCheckAtt->fetchColumn() ?: 0);

                if ($existing_att_id > 0) {
                    $pdo->prepare("UPDATE attendance_records SET status = 'Izin', updated_at = NOW() WHERE id = ?")->execute([$existing_att_id]);
                } else {
                    $pdo->prepare("INSERT INTO attendance_records (employee_id, attendance_date, status) VALUES (?, ?, 'Izin')")->execute([$employee['id'], $izin_date]);
                }
            }

            // 2. Fetch all schedules of the employee for the date (from staff_schedules)
            $day_name = get_indo_day_name($izin_date);
            $sched_sql = "SELECT * FROM staff_schedules WHERE employee_id = ? AND day = ?";
            $sched_params = [$employee['id'], $day_name];
            if ($izin_type === 'keluar_kelas' || $izin_type === 'keluar_sekolah') {
                if (!empty($time_start) && !empty($time_end)) {
                    $sched_sql .= " AND NOT (end_time <= ? OR start_time >= ?)";
                    $sched_params[] = $time_start;
                    $sched_params[] = $time_end;
                }
            }
            $sched_stmt = $pdo->prepare($sched_sql);
            $sched_stmt->execute($sched_params);
            $day_schedules = $sched_stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            // 3. Auto set journals as Off (from staff_journals)
            $stmtCheckJournal = $pdo->prepare("SELECT id FROM staff_journals WHERE employee_id = ? AND schedule_id = ? AND journal_date = ? LIMIT 1");
            $stmtUpdateJournal = $pdo->prepare("UPDATE staff_journals SET status = 'Off', activity = ?, class_name = ?, subject = ?, duty_role_label = ?, izin_request_id = ?, updated_at = NOW() WHERE id = ?");
            $stmtInsertJournal = $pdo->prepare("INSERT INTO staff_journals (employee_id, schedule_id, izin_request_id, journal_date, class_name, subject, activity, status, duty_role_label) VALUES (?, ?, ?, ?, ?, ?, ?, 'Off', ?)");
            $off_note = 'Off karena izin disetujui otomatis.';

            // 4. Delegations (table name is teacher_schedule_delegations)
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

            foreach ($day_schedules as $schedule) {
                $sched_id = (int) $schedule['id'];
                $class_name = (string) ($schedule['unit'] ?? ''); // staff uses unit instead of class_name
                $subject = (string) ($schedule['activity'] ?? '');
                $duty_label = get_effective_duty_role_label($schedule['duty_role'] ?? '', false);

                // Update journal for original employee
                $stmtCheckJournal->execute([$employee['id'], $sched_id, $izin_date]);
                $existing_journal_id = (int) ($stmtCheckJournal->fetchColumn() ?: 0);
                if ($existing_journal_id > 0) {
                    $stmtUpdateJournal->execute([$off_note, $class_name, $subject, $duty_label, $request_id, $existing_journal_id]);
                } else {
                    $stmtInsertJournal->execute([
                        $employee['id'],
                        $sched_id,
                        $request_id,
                        $izin_date,
                        $class_name,
                        $subject,
                        $off_note,
                        $duty_label
                    ]);
                }

                // Create delegation
                // Check if there is a specific substitute for this schedule in $schedule_replacements
                // Fallback to global $replacement_employee_id
                $rep_id = $schedule_replacements[$sched_id] ?? $replacement_employee_id;
                if ($rep_id > 0 && $rep_id !== (int)$employee['id']) {
                    $stmtDelegation->execute([
                        $request_id,
                        $izin_date,
                        $sched_id,
                        $employee['id'],
                        $rep_id,
                        (int) ($_SESSION['user_id'] ?? 0)
                    ]);
                }
            }

            // AJAX: return JSON
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => 'Pengajuan izin berhasil diproses secara otomatis.']);
                exit;
            }

            redirect(APP_URL . '/staff?page=izin', 'success', 'Pengajuan izin berhasil diproses secara otomatis.');
        } catch (Throwable $e) {
            if (function_exists('sims_log')) {
                sims_log('IZIN_REQUEST_ERROR', $e->getMessage(), [
                    'user_id' => (int) ($_SESSION['user_id'] ?? 0),
                    'employee_id' => (int) ($employee['id'] ?? 0)
                ]);
            }

            // AJAX: return JSON error
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Gagal mengirim pengajuan izin.']);
                exit;
            }

            redirect(APP_URL . '/staff?page=izin', 'error', 'Gagal mengirim pengajuan izin.');
        }
    }
}

// Get user data
$user_name = $_SESSION['nama_lengkap'] ?? 'Staff';
$user_photo = $_SESSION['foto'] ?? 'default.png';
$user_initial = strtoupper(substr($user_name, 0, 1));
$school_name = get_setting('school_name', APP_NAME);
$pwa_app_name = trim((string) get_setting('pwa_app_name', 'HRLite'));
if ($pwa_app_name === '') {
    $pwa_app_name = 'HRLite';
}
$school_favicon = get_setting('school_favicon', 'default_favicon.png');
$guru_sw_version = @filemtime(__DIR__ . '/sw.js') ?: APP_VERSION;
$guru_icon_version = @filemtime(dirname(__DIR__) . '/assets/img/' . $school_favicon) ?: $guru_sw_version;
$guru_dashboard_version = @filemtime(__DIR__ . '/views/dashboard.php') ?: $guru_sw_version;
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
    <meta name="apple-mobile-web-app-title" content="<?= htmlspecialchars($pwa_app_name) ?>">
    <title><?= ucfirst($page) ?> - SIMS Staff</title>
    <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/<?= htmlspecialchars($school_favicon) ?>">
    <link rel="apple-touch-icon" href="<?= APP_URL ?>/staff/pwa_icon.php?size=192&v=<?= urlencode((string) $guru_icon_version) ?>">
    <link rel="manifest" href="<?= APP_URL ?>/staff/manifest.php?v=<?= urlencode((string) $guru_sw_version) ?>">

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap"
        rel="stylesheet">

    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <!-- Mobile CSS -->
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/mobile.css">

    <style>
        /* SPA Transitions */
        .spa-transitioning {
            opacity: 0.3;
            transform: translateY(4px) scale(0.99);
            transition: opacity 0.25s ease, transform 0.25s ease;
            pointer-events: none;
        }
        .spa-ready {
            opacity: 1;
            transform: none;
            transition: opacity 0.3s ease, transform 0.3s ease;
        }
        #spa-loader {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, rgba(255,255,255,0), rgba(47,114,207,0.9), rgba(255,255,255,0));
            z-index: 100000;
            transform: translateX(-100%);
            display: none;
        }
        @keyframes spa-loading {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }
        * {
            -webkit-tap-highlight-color: transparent;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: #F9FAFB;
            overflow-x: hidden;
        }

        body.guru-app {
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
            --guru-accent-emerald: #10b981;
            --guru-accent-emerald-soft: #ecfdf5;
            --guru-accent-rose: #f43f5e;
            --guru-accent-rose-soft: #fff1f2;
        }

        body.guru-app::before {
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

        body.guru-app main.mobile-content {
            padding-bottom: 1rem;
        }

        .guru-app .text-blue-600 {
            color: var(--m3-primary-strong) !important;
        }

        .guru-app .text-blue-500 {
            color: var(--m3-primary) !important;
        }

        .guru-app .text-blue-300 {
            color: #9ec7ff !important;
        }

        .guru-app .bg-blue-600 {
            background-color: var(--m3-primary-strong) !important;
        }

        .guru-app .bg-blue-500 {
            background-color: var(--m3-primary) !important;
        }

        .guru-app .bg-blue-50,
        .guru-app .bg-blue-50\/50 {
            background-color: var(--m3-primary-tonal) !important;
        }

        .guru-app .mobile-muted-card {
            background: linear-gradient(180deg, rgba(255,255,255,0.96), rgba(247,250,255,0.92));
            border: 1px solid rgba(133, 182, 255, 0.18);
            box-shadow: 0 16px 30px -24px rgba(76, 141, 255, 0.28);
        }

        .guru-app .soft-chip {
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

        .guru-app [class*="border-blue-100"] {
            border-color: var(--m3-primary-tonal-strong) !important;
        }

        .guru-app [class*="shadow-blue-100"],
        .guru-app [class*="shadow-blue-200"] {
            --tw-shadow-color: rgba(95, 168, 255, 0.28) !important;
        }

        .status-active {
            color: #10B981;
        }
    </style>
</head>

<body class="mobile-app guru-app">
    <div id="spa-loader"></div>
    <?php if (isset($_GET['pwa_probe']) && $_GET['pwa_probe'] === '1'): ?>
        <div style="position:fixed;top:6px;right:6px;z-index:100001;background:#ef4444;color:#fff;padding:6px 8px;border-radius:10px;font:700 11px/1 Arial,sans-serif;box-shadow:0 6px 18px rgba(239,68,68,.35);">
            PROBE <?= htmlspecialchars((string) $guru_dashboard_version) ?>
        </div>
    <?php endif; ?>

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
        'success' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
        'error' => 'border-rose-200 bg-rose-50 text-rose-700',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-700',
        'info' => 'border-blue-200 bg-blue-50 text-blue-700'
    ];
    $mobile_flash_class = $mobile_flash_styles[$mobile_flash_type] ?? $mobile_flash_styles['info'];
    ?>

    <?php if ($mobile_flash_message !== ''): ?>
        <div id="guru-flash-message" class="mobile-container mt-2 mb-2 animate-fade-in">
            <div class="rounded-2xl border px-4 py-3 text-[0.7rem] font-bold <?= $mobile_flash_class ?>">
                <?= htmlspecialchars($mobile_flash_message) ?>
            </div>
        </div>
        <script>
            (function () {
                const flashEl = document.getElementById('guru-flash-message');
                if (!flashEl) {
                    return;
                }
                setTimeout(function () {
                    flashEl.style.transition = 'opacity 240ms ease';
                    flashEl.style.opacity = '0';
                    setTimeout(function () {
                        if (flashEl && flashEl.parentNode) {
                            flashEl.parentNode.removeChild(flashEl);
                        }
                    }, 260);
                }, 4500);
            })();
        </script>
    <?php endif; ?>

    <main id="main-content" class="mobile-container mobile-content" style="margin-top: -1rem;">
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
        window.csrfToken = '<?= $_SESSION['csrf_token'] ?? '' ?>';
        // Initialize API
        AttendanceAPI.init('<?= APP_URL ?>', window.csrfToken);
        JournalAPI.init('<?= APP_URL ?>', 'teacher', window.csrfToken);

        const GURU_SW_URL = '<?= APP_URL ?>/staff/sw.js?v=<?= urlencode((string) $guru_sw_version) ?>';
        const GURU_SW_VERSION = '<?= urlencode((string) $guru_sw_version) ?>';
        const GURU_PWA_MIGRATION_KEY = 'guru-pwa-migrated-v3';
        const GURU_PWA_RELOAD_KEY = 'guru-pwa-reload-' + GURU_SW_VERSION;

        function safeLocalStorageGet(key) {
            try {
                return window.localStorage.getItem(key);
            } catch (e) {
                return null;
            }
        }

        function safeLocalStorageSet(key, value) {
            try {
                window.localStorage.setItem(key, value);
            } catch (e) {
                // Ignore storage errors in private mode.
            }
        }

        async function cleanupLegacyGuruPwa() {
            if (!('serviceWorker' in navigator)) {
                return false;
            }

            const shouldMigrate = safeLocalStorageGet(GURU_PWA_MIGRATION_KEY) !== '1';
            if (!shouldMigrate) {
                return false;
            }

            let changed = false;

            try {
                const registrations = await navigator.serviceWorker.getRegistrations();
                for (const registration of registrations) {
                    try {
                        const scopePath = new URL(registration.scope).pathname || '';
                        if (scopePath.indexOf('/staff/') !== -1) {
                            const unregistered = await registration.unregister();
                            if (unregistered) {
                                changed = true;
                            }
                        }
                    } catch (e) {
                        // Ignore invalid scope entries.
                    }
                }
            } catch (e) {
                // Ignore registration enumeration errors.
            }

            if ('caches' in window) {
                try {
                    const cacheKeys = await caches.keys();
                    for (const cacheKey of cacheKeys) {
                        if (cacheKey.indexOf('sims-staff-pwa-') === 0) {
                            const deleted = await caches.delete(cacheKey);
                            if (deleted) {
                                changed = true;
                            }
                        }
                    }
                } catch (e) {
                    // Ignore cache cleanup errors.
                }
            }

            safeLocalStorageSet(GURU_PWA_MIGRATION_KEY, '1');
            return changed;
        }

        async function registerGuruServiceWorker() {
            const changed = await cleanupLegacyGuruPwa();

            if (changed) {
                try {
                    if (sessionStorage.getItem(GURU_PWA_RELOAD_KEY) !== '1') {
                        sessionStorage.setItem(GURU_PWA_RELOAD_KEY, '1');
                        window.location.reload();
                        return;
                    }
                } catch (e) {
                    // Ignore sessionStorage issues and continue registration.
                }
            }

            try {
                const registration = await navigator.serviceWorker.register(GURU_SW_URL, {
                    updateViaCache: 'none'
                });
                registration.update().catch(function () {
                    // Ignore update errors; next load will retry.
                });
            } catch (err) {
                console.warn('SW registration failed:', err);
            }
        }

        // Register service worker for Guru PWA.
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                registerGuruServiceWorker();
            });
        }
    </script>
    <!-- ================================================ -->
    <!-- GLOBAL CUSTOM CONFIRM MODAL (replaces confirm())  -->
    <!-- ================================================ -->

    <!-- Overlay -->
    <div id="g-confirm-overlay" onclick="ConfirmModal._cancel()" style="
        display:none; position:fixed; inset:0; z-index:99998;
        background:rgba(15,23,42,0.55); backdrop-filter:blur(4px);
        opacity:0; transition:opacity 0.25s ease;
    "></div>

    <!-- Modal Sheet -->
    <div id="g-confirm-modal" style="
        display:none; position:fixed; bottom:0; left:0; right:0; z-index:99999;
        background:#fff; border-radius:1.5rem 1.5rem 0 0;
        padding:1.5rem 1.5rem calc(1.5rem + env(safe-area-inset-bottom));
        box-shadow: 0 -8px 40px rgba(15,23,42,0.18);
        transform: translateY(100%);
        transition: transform 0.38s cubic-bezier(0.34, 1.2, 0.64, 1);
        font-family: 'Poppins', sans-serif;
        max-width: 480px; margin: 0 auto;
        min-height: 340px; /* Fixed footprint */
    ">
        <!-- drag handle -->
        <div style="width:40px;height:4px;background:#e2e8f0;border-radius:2px;margin:0 auto 1.25rem;"></div>

        <!-- icon -->
        <div id="g-confirm-icon" style="
            width:56px;height:56px;border-radius:18px;
            display:flex;align-items:center;justify-content:center;
            font-size:1.5rem;margin:0 auto 1.1rem;
        "></div>

        <!-- text -->
        <h3 id="g-confirm-title" style="font-size:1rem;font-weight:700;color:#0f172a;text-align:center;margin-bottom:0.4rem;margin-top:0;"></h3>
        <p  id="g-confirm-msg"   style="font-size:0.73rem;color:#64748b;font-weight:500;text-align:center;line-height:1.6;margin-bottom:1.6rem;margin-top:0;"></p>

        <!-- action buttons -->
        <div style="display:flex;flex-direction:column;gap:0.625rem;">
            <button id="g-confirm-ok" onclick="ConfirmModal._confirm()" style="
                width:100%;padding:0.95rem;border-radius:0.9rem;border:none;cursor:pointer;
                color:#fff;font-size:0.82rem;font-weight:700;
                font-family:'Poppins',sans-serif;letter-spacing:0.02em;
                transition:opacity 0.15s ease; -webkit-tap-highlight-color:transparent;
            " onmousedown="this.style.opacity='.85'" onmouseup="this.style.opacity='1'"
               ontouchstart="this.style.opacity='.85'" ontouchend="this.style.opacity='1'">
                Lanjutkan
            </button>
            <button onclick="ConfirmModal._cancel()" style="
                width:100%;padding:0.9rem;border-radius:0.9rem;
                border:1.5px solid #e2e8f0;background:transparent;cursor:pointer;
                color:#64748b;font-size:0.78rem;font-weight:600;
                font-family:'Poppins',sans-serif;
                transition:background 0.15s ease; -webkit-tap-highlight-color:transparent;
            " onmousedown="this.style.background='#f8fafc'" onmouseup="this.style.background='transparent'"
               ontouchstart="this.style.background='#f8fafc'" ontouchend="this.style.background='transparent'">
                Batal
            </button>
        </div>
    </div>



    <script>
    window.ConfirmModal = {
        _cb: null,

        show({ title = 'Konfirmasi', message = 'Apakah Anda yakin?',
               confirmText = 'Lanjutkan', type = 'info', callback } = {}) {

            const map = {
                danger  : { icon:'fa-trash-can',              bg:'#fef2f2', color:'#ef4444', btn:'linear-gradient(135deg,#ef4444,#dc2626)' },
                warning : { icon:'fa-triangle-exclamation',   bg:'#fffbeb', color:'#f59e0b', btn:'linear-gradient(135deg,#f59e0b,#d97706)' },
                logout  : { icon:'fa-right-from-bracket',     bg:'#edf6ff', color:'#338cff', btn:'linear-gradient(135deg,#5fa8ff,#338cff)' },
                info    : { icon:'fa-circle-info',            bg:'#edf6ff', color:'#338cff', btn:'linear-gradient(135deg,#5fa8ff,#338cff)' },
            };
            const m = map[type] || map.info;

            // populate
            document.getElementById('g-confirm-title').textContent = title;
            document.getElementById('g-confirm-msg').textContent   = message;

            const okBtn = document.getElementById('g-confirm-ok');
            okBtn.textContent    = confirmText;
            okBtn.style.background = m.btn;

            const icon = document.getElementById('g-confirm-icon');
            icon.style.background = m.bg;
            icon.style.color      = m.color;
            icon.innerHTML        = `<i class="fas ${m.icon}"></i>`;

            this._cb = callback || null;

            const overlay = document.getElementById('g-confirm-overlay');
            const modal   = document.getElementById('g-confirm-modal');

            // 1. Make visible but still off-screen/invisible
            overlay.style.display   = 'block';
            overlay.style.opacity   = '0';
            modal.style.display     = 'block';
            modal.style.transform   = 'translateY(100%)';
            document.body.style.overflow = 'hidden';

            // 2. Double rAF so browser has time to paint before transition fires
            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    overlay.style.opacity  = '1';
                    modal.style.transform  = 'translateY(0)';
                });
            });
        },

        _hide() {
            const modal   = document.getElementById('g-confirm-modal');
            const overlay = document.getElementById('g-confirm-overlay');
            modal.style.transform  = 'translateY(110%)';
            overlay.style.opacity  = '0';
            setTimeout(() => {
                modal.style.display   = 'none';
                overlay.style.display = 'none';
                document.body.style.overflow = '';
            }, 380);
        },

        _confirm() {
            const cb = this._cb;
            this._hide();
            if (typeof cb === 'function') setTimeout(() => cb(true), 60);
        },

        _cancel() {
            const cb = this._cb;
            this._hide();
            if (typeof cb === 'function') setTimeout(() => cb(false), 60);
        }
    };
    </script>

    <!-- SPA Styles & Preloading -->
    <style>
    /* Smooth Transition Styles */
    #main-content {
        transition: opacity 0.3s cubic-bezier(0.4, 0, 0.2, 1), transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        will-change: opacity, transform;
    }
    #main-content.spa-transitioning {
        opacity: 0 !important;
        transform: translateY(15px) scale(0.98) !important;
        pointer-events: none;
    }
    #main-content.spa-ready {
        opacity: 1 !important;
        transform: translateY(0) scale(1) !important;
    }
    
    /* Subtle overlay loader to prevent total freeze perception */
    #spa-loader {
        position: fixed;
        top: 0; left: 0; right: 0; bottom: 0;
        z-index: 9999;
        display: none;
        background: rgba(255,255,255,0.4);
        backdrop-filter: blur(2px);
        -webkit-backdrop-filter: blur(2px);
    }
    #spa-loader::after {
        content: '';
        position: absolute;
        top: 50%; left: 50%;
        transform: translate(-50%, -50%);
        width: 40px; height: 40px;
        border: 4px solid #e2e8f0;
        border-top-color: #3b82f6;
        border-radius: 50%;
        animation: spa-spin 0.8s linear infinite;
    }
    @keyframes spa-spin {
        to { transform: translate(-50%, -50%) rotate(360deg); }
    }
    </style>

    <!-- SPA Navigation Engine -->
    <script>
    (function() {
        const mainContent = document.getElementById('main-content');
        const loader = document.getElementById('spa-loader');
        let currentController = null;
        
        // Lazy Loading / Prefetch Cache
        const prefetchCache = new Map();
        
        // Execute scripts in newly injected HTML
        function executeScripts(element) {
            const scripts = element.querySelectorAll('script');
            scripts.forEach(oldScript => {
                const newScript = document.createElement('script');
                Array.from(oldScript.attributes).forEach(attr => newScript.setAttribute(attr.name, attr.value));
                newScript.appendChild(document.createTextNode(oldScript.innerHTML));
                if (oldScript.parentNode) {
                    oldScript.parentNode.replaceChild(newScript, oldScript);
                }
            });
        }
        
        // Update Bottom Nav active state
        function updateBottomNav(url) {
            const urlObj = new URL(url, window.location.origin);
            const page = urlObj.searchParams.get('page') || 'dashboard';
            
            document.querySelectorAll('.bnav-item, .bnav-fab, .bnav-fab-ring, .bnav-fab-btn').forEach(el => {
                el.classList.remove('bnav-active', 'bnav-fab-ring-active', 'bnav-fab-active');
            });
            
            // Handle bottom nav styles
            const navLinks = document.querySelectorAll('.bnav-item[href*="page="], .bnav-fab[href*="page="]');
            navLinks.forEach(link => {
                const href = link.getAttribute('href');
                if (href && href.includes('page=' + page)) {
                    if (link.classList.contains('bnav-fab')) {
                        link.querySelector('.bnav-fab-ring').classList.add('bnav-fab-ring-active');
                        link.querySelector('.bnav-fab-btn').classList.add('bnav-fab-active');
                    } else {
                        link.classList.add('bnav-active');
                    }
                } else if (page === 'data_jurnal' && href.includes('page=jurnal')) {
                    // special case for data_jurnal acting as jurnal
                    link.classList.add('bnav-active');
                }
            });
        }

        async function prefetchUrl(url) {
            const targetUrl = new URL(url, window.location.origin);
            const page = targetUrl.searchParams.get('page') || 'dashboard';
            const fetchUrl = `<?= APP_URL ?>/staff/ajax_view.php${targetUrl.search || ('?page=' + page)}`;
            
            if (prefetchCache.has(fetchUrl)) return; // Already fetched or fetching
            
            // Store the promise so navigateTo can await it if clicked while fetching
            const fetchPromise = fetch(fetchUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(res => {
                    if (!res.ok) throw new Error('Prefetch failed');
                    return res.text();
                })
                .catch(err => {
                    prefetchCache.delete(fetchUrl); // Remove from cache on fail
                });
            prefetchCache.set(fetchUrl, fetchPromise);
        }

        async function navigateTo(url, pushState = true) {
            if (currentController) currentController.abort();
            currentController = new AbortController();
            
            try {
                const targetUrl = new URL(url, window.location.origin);
                const page = targetUrl.searchParams.get('page') || 'dashboard';
                const fetchUrl = `<?= APP_URL ?>/staff/ajax_view.php${targetUrl.search || ('?page=' + page)}`;
                
                // Show transition instantly
                if (mainContent) {
                    mainContent.classList.remove('spa-ready');
                    mainContent.classList.add('spa-transitioning');
                }
                
                let html = null;
                
                // Use prefetched promise if available
                if (prefetchCache.has(fetchUrl)) {
                    html = await prefetchCache.get(fetchUrl);
                }
                
                // If not prefetched or prefetch failed, fetch it now
                if (!html) {
                    if (loader) {
                        loader.style.display = 'block';
                    }
                    const response = await fetch(fetchUrl, {
                        signal: currentController.signal,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    
                    if (!response.ok) {
                        if (response.status === 401 || response.status === 403) {
                            window.location.reload(); 
                            return;
                        }
                        throw new Error('Network response was not ok');
                    }
                    html = await response.text();
                    prefetchCache.set(fetchUrl, Promise.resolve(html)); // Cache for future
                }
                
                // Update History API
                if (pushState) {
                    window.history.pushState({ url: url, page: page }, '', url);
                }
                
                // Wait slightly for smooth transition out
                await new Promise(r => setTimeout(r, 100)); 
                
                // Swap content
                if (mainContent) {
                    mainContent.innerHTML = html;
                    executeScripts(mainContent);
                }
                
                updateBottomNav(url);
                window.scrollTo({ top: 0, behavior: 'instant' });
                
                // End transition - Wait for next frame to ensure DOM is updated
                requestAnimationFrame(() => {
                    if (mainContent) {
                        mainContent.classList.remove('spa-transitioning');
                        mainContent.classList.add('spa-ready');
                        setTimeout(() => mainContent.classList.remove('spa-ready'), 350);
                    }
                });
                
            } catch (err) {
                if (err.name !== 'AbortError') {
                    console.error('SPA Navigation failed:', err);
                    window.location.href = url; // Fallback
                }
            } finally {
                if (loader) {
                    loader.style.animation = 'none';
                    loader.style.display = 'none';
                }
            }
        }
        
        // Intercept clicks on internal links
        document.addEventListener('click', function(e) {
            const a = e.target.closest('a');
            if (!a || !a.href) return;
            
            const hrefUrl = new URL(a.href);
            const currentUrl = new URL(window.location.href);
            
            if (hrefUrl.origin === currentUrl.origin && 
                hrefUrl.pathname === currentUrl.pathname && 
                hrefUrl.searchParams.has('page') &&
                !a.hasAttribute('target') && 
                !a.hasAttribute('download') &&
                !a.hasAttribute('data-no-spa')) {
                
                e.preventDefault();
                if (hrefUrl.href !== window.location.href) {
                    navigateTo(a.href);
                }
            }
        });
        
        // Preload on hover / touchstart for lazy-loading feel
        document.addEventListener('mouseover', function(e) {
            const a = e.target.closest('a');
            if (!a || !a.href) return;
            const hrefUrl = new URL(a.href);
            const currentUrl = new URL(window.location.href);
            
            if (hrefUrl.origin === currentUrl.origin && 
                hrefUrl.pathname === currentUrl.pathname && 
                hrefUrl.searchParams.has('page') &&
                !a.hasAttribute('target')) {
                prefetchUrl(a.href);
            }
        });

        document.addEventListener('touchstart', function(e) {
            const a = e.target.closest('a');
            if (!a || !a.href) return;
            const hrefUrl = new URL(a.href);
            const currentUrl = new URL(window.location.href);
            
            if (hrefUrl.origin === currentUrl.origin && 
                hrefUrl.pathname === currentUrl.pathname && 
                hrefUrl.searchParams.has('page') &&
                !a.hasAttribute('target')) {
                prefetchUrl(a.href);
            }
        }, {passive: true});

        // Handle Back/Forward buttons
        window.addEventListener('popstate', function(e) {
            if (e.state && e.state.url) {
                navigateTo(e.state.url, false);
            } else {
                navigateTo(window.location.href, false);
            }
        });
        
        // Set initial state
        window.history.replaceState({ 
            url: window.location.href, 
            page: new URL(window.location.href).searchParams.get('page') || 'dashboard' 
        }, '', window.location.href);
        
    })();
    </script>

    <!-- PWA Service Worker Registration -->
    <script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('<?= APP_URL ?>/staff/sw.js')
                .then(registration => {
                    console.log('ServiceWorker registration successful with scope: ', registration.scope);
                }).catch(err => {
                    console.error('ServiceWorker registration failed: ', err);
                });
        });
    }
    </script>
</body>

</html>

