<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

check_login();

$role = normalize_system_role($_SESSION['role'] ?? '');
$role_base = normalize_system_role($_SESSION['access_role_base'] ?? '');
$effective_role = $role_base !== '' ? $role_base : $role;

switch ($effective_role) {
    case 'Superadmin':
        redirect(APP_URL . '/superadmin');
    case 'Admin':
        redirect(APP_URL . '/admin');
    case 'Guru':
        redirect(APP_URL . '/guru');
    case 'Orang Tua':
        redirect(APP_URL . '/orangtua');
    case 'Staff':
        redirect(APP_URL . '/staff');
    case 'Tim Kebersihan':
        redirect(APP_URL . '/tim_kebersihan');
    case 'Tim Keamanan':
        redirect(APP_URL . '/tim_keamanan');
    case 'HRD':
    case 'Sekretaris Yayasan':
    case 'Ketua Yayasan':
        redirect(APP_URL . '/admin');
    case 'Pegawai':
        redirect(APP_URL . '/pegawai');
    case 'Yayasan':
        redirect(APP_URL . '/yayasan');
    default:
        if (in_array($effective_role, admin_panel_roles(), true)) {
            redirect(APP_URL . '/admin');
        }
        redirect(APP_URL . '/unauthorized.php', 'error', 'Role akun belum memiliki halaman tujuan login.');
}

?>
