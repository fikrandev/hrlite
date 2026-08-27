<?php
/**
 * Guru Mobile App - AJAX View Endpoint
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
if ($_SESSION['role'] !== 'Guru') {
    http_response_code(403);
    echo "Forbidden";
    exit;
}

ensure_teacher_izin_schema();
ensure_ibadah_reports_table();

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

$user_name = $_SESSION['nama_lengkap'] ?? 'Guru';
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
