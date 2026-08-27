<?php
/**
 * Staff Mobile App - AJAX View Endpoint
 * Used for SPA lazy loading navigation
 */

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

// If not logged in or wrong role, return JSON error to trigger reload
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    http_response_code(401);
    echo "Unauthorized";
    exit;
}
if ($_SESSION['role'] !== 'Staff') {
    http_response_code(403);
    echo "Forbidden";
    exit;
}

ensure_teacher_izin_schema();
ensure_ibadah_reports_table();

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
    } catch (Exception $e) { /* permissive */ }
    $done = true;
}
ensure_staff_journals_table();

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

$user_name = $_SESSION['nama_lengkap'] ?? 'Staff';
$user_photo = $_SESSION['foto'] ?? 'default.png';
$user_initial = strtoupper(substr($user_name, 0, 1));
$school_name = get_setting('school_name', APP_NAME);

// Return ONLY the view content
$view_file = __DIR__ . '/views/' . $page . '.php';
if (file_exists($view_file)) {
    include $view_file;
} else {
    echo '<div class="empty-state">
        <div class="empty-state-icon"><i class="fas fa-exclamation-triangle"></i></div>
        <p class="empty-state-title">Halaman tidak ditemukan</p>
    </div>';
}
