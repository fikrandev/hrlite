<?php
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
check_login();
$header_role_label = trim((string) ($_SESSION['access_role_name'] ?? ''));
if ($header_role_label === '') {
    $header_role_label = normalize_system_role($_SESSION['role'] ?? '');
}
$app_base_path = APP_BASE_PATH ?: '';
$profile_page_url = APP_URL . '/admin/profil.php';
if (($_SESSION['role'] ?? '') === 'Superadmin') {
    $profile_page_url = $app_base_path . '/superadmin/pengaturan.php';
} elseif (($_SESSION['role'] ?? '') === 'Yayasan') {
    $profile_page_url = APP_URL . '/yayasan/cuti.php';
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $page_title ?? 'Dashboard' ?> -
        <?= get_setting('school_name', APP_NAME) ?>
    </title>
    <!-- Favicon -->
    <link rel="icon" type="image/png"
        href="<?= APP_URL ?>/assets/img/<?= get_setting('school_favicon', 'default_favicon.png') ?>?v=<?= time() ?>">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Google Fonts Poppins -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            overflow-x: hidden;
        }

        .sidebar-transition {
            transition: all 0.3s ease;
        }

        .sidebar-item:hover {
            background: rgba(59, 130, 246, 0.1);
        }

        .sidebar-active {
            background: #3b82f6;
            color: white !important;
        }

        #loading-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255, 255, 255, 0.8);
            z-index: 9999;
            justify-content: center;
            align-items: center;
        }

        .spinner {
            width: 50px;
            height: 50px;
            border: 5px solid #f3f3f3;
            border-top: 5px solid #3b82f6;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        @keyframes scaleUp {
            from {
                opacity: 0;
                transform: scale(0.9);
            }

            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        .animate-scale-up {
            animation: scaleUp 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        .animate-fade-in {
            animation: fadeIn 0.3s ease-out;
        }
    </style>
</head>

<body class="bg-gray-50">

    <!-- Loading Overlay -->
    <div id="loading-overlay">
        <div class="text-center">
            <div class="spinner mx-auto mb-4"></div>
            <p class="text-blue-500 font-semibold italic">Sedang memproses...</p>
        </div>
    </div>

    <?= display_flash() ?>

    <div class="flex min-h-screen">
        <!-- Sidebar -->
        <aside id="sidebar" class="bg-white w-72 sidebar-transition fixed h-screen shadow-xl z-20 overflow-y-auto">
            <div class="p-6 border-b border-gray-100/50">
                <div class="flex items-center space-x-3">
                    <div
                        class="w-10 h-10 bg-white border border-gray-100 rounded-xl shadow-sm flex items-center justify-center overflow-hidden p-1.5">
                        <img src="<?= APP_URL ?>/assets/img/<?= get_setting('school_logo', 'default_logo.png') ?>?v=<?= time() ?>"
                            class="w-full h-full object-contain">
                    </div>
                    <div>
                        <h2 class="text-xs font-black tracking-wider uppercase text-gray-800 truncate max-w-[150px]">
                            <?= get_setting('school_name', APP_NAME) ?>
                        </h2>
                        <span class="text-[9px] text-blue-500 font-bold tracking-widest uppercase">
                            <?= get_setting('app_name', 'Ecosystem Sistem') ?>
                        </span>
                    </div>
                </div>
            </div>

            <?php
            $is_dynamic_web_role = !empty($_SESSION['access_role_id'])
                && !in_array($_SESSION['role'], ['Superadmin', 'Admin', 'Guru', 'Pegawai', 'Waka Kurikulum'], true);
            ?>

            <nav class="mt-6 px-4 space-y-2">
                <?php if (!$is_dynamic_web_role): ?>
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest px-4 mb-2">Main Menu</p>

                    <a href="<?= APP_URL ?>/redirect.php"
                        class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'dashboard' ? 'sidebar-active' : '' ?>">
                        <i class="fas fa-home w-8 text-lg"></i>
                        <span class="font-medium">Dashboard</span>
                    </a>
                <?php endif; ?>

                <?php if ($_SESSION['role'] == 'Superadmin'): ?>
                    <?php if (user_can('user_management', 'view', true)): ?>
                        <a href="<?= $app_base_path ?>/superadmin/users.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'users' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-users-cog w-8 text-lg"></i>
                            <span class="font-medium">Manajemen User</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('user_management', 'update', true)): ?>
                        <a href="<?= $app_base_path ?>/superadmin/roles.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'roles' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-user-shield w-8 text-lg"></i>
                            <span class="font-medium">Role Dinamis</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('master_reference', 'view', true)): ?>
                        <a href="<?= $app_base_path ?>/superadmin/referensi.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'referensi' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-layer-group w-8 text-lg"></i>
                            <span class="font-medium">Referensi Data</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('system_settings', 'view', true)): ?>
                        <a href="<?= $app_base_path ?>/superadmin/pengaturan.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'settings' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-tools w-8 text-lg"></i>
                            <span class="font-medium">Pengaturan Sistem</span>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($_SESSION['role'] == 'Admin'): ?>
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest px-4 mt-6 mb-2">Master Data</p>
                    <?php if (user_can('master_pegawai', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/pegawai.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'pegawai' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-id-card w-8 text-lg"></i>
                            <span class="font-medium">Data Pegawai</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('master_siswa', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/siswa.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'siswa' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-user-graduate w-8 text-lg"></i>
                            <span class="font-medium">Data Siswa</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('student_late', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/keterlambatan_siswa.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'keterlambatan_siswa' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-user-clock w-8 text-lg"></i>
                            <span class="font-medium">Keterlambatan Siswa</span>
                        </a>
                    <?php endif; ?>

                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest px-4 mt-6 mb-2">Akademik &
                        Jurnal</p>
                    <?php if (user_can('journal_guru', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/jurnal_guru.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'jurnal_guru' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-book-open w-8 text-lg"></i>
                            <span class="font-medium">Jurnal Guru</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('journal_staff', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/jurnal_staff.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'jurnal_staff' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-clipboard-list w-8 text-lg"></i>
                            <span class="font-medium">Jurnal Staff</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('jadwal_staff', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/jadwal_staff.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'jadwal_staff' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-calendar-alt w-8 text-lg"></i>
                            <span class="font-medium">Jadwal Staff</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('attendance_schedule', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/jadwal_absen.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'jadwal_absen' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-map-marked-alt w-8 text-lg"></i>
                            <span class="font-medium">Jadwal Absen</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('izin_guru', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/izin_guru.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'izin_guru' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-file-circle-check w-8 text-lg"></i>
                            <span class="font-medium">Izin Guru</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('ibadah_guru', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/ibadah_guru.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'ibadah_guru' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-pray w-8 text-lg"></i>
                            <span class="font-medium">Ibadah Guru & Pegawai</span>
                        </a>
                    <?php endif; ?>

                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest px-4 mt-6 mb-2">Administrasi</p>

                    <?php if (user_can('persuratan', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/persuratan.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'persuratan' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-envelope w-8 text-lg"></i>
                            <span class="font-medium">Persuratan</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('leave_balance', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/cuti.php" class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl
                    transition-all group <?= ($active_menu ?? '') == 'cuti' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-calendar-minus w-8 text-lg"></i>
                            <span class="font-medium">Master Sisa Cuti</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('leave_approval', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/data_cuti.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'data_cuti' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-file-invoice w-8 text-lg"></i>
                            <span class="font-medium">Monitoring & Approval</span>
                        </a>
                    <?php endif; ?>

                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest px-4 mt-6 mb-2">Pengaturan</p>
                    <a href="<?= APP_URL ?>/admin/profil.php"
                        class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'profile' ? 'sidebar-active' : '' ?>">
                        <i class="fas fa-user-shield w-8 text-lg"></i>
                        <span class="font-medium">Keamanan Akun</span>
                    </a>
                <?php endif; ?>

                <?php if ($is_dynamic_web_role): ?>
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest px-4 mt-6 mb-2">Menu Dinamis</p>

                    <?php if (user_can('dashboard', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/index.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'dashboard' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-home w-8 text-lg"></i>
                            <span class="font-medium">Dashboard</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('master_pegawai', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/pegawai.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'pegawai' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-id-card w-8 text-lg"></i>
                            <span class="font-medium">Data Pegawai</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('master_siswa', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/siswa.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'siswa' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-user-graduate w-8 text-lg"></i>
                            <span class="font-medium">Data Siswa</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('student_late', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/keterlambatan_siswa.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'keterlambatan_siswa' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-user-clock w-8 text-lg"></i>
                            <span class="font-medium">Keterlambatan Siswa</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('journal_guru', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/jurnal_guru.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'jurnal_guru' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-book-open w-8 text-lg"></i>
                            <span class="font-medium">Jurnal Guru</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('journal_staff', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/jurnal_staff.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'jurnal_staff' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-clipboard-list w-8 text-lg"></i>
                            <span class="font-medium">Jurnal Staff</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('jadwal_staff', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/jadwal_staff.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'jadwal_staff' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-calendar-alt w-8 text-lg"></i>
                            <span class="font-medium">Jadwal Staff</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('attendance_schedule', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/jadwal_absen.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'jadwal_absen' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-map-marked-alt w-8 text-lg"></i>
                            <span class="font-medium">Jadwal Absen</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('izin_guru', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/izin_guru.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'izin_guru' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-file-circle-check w-8 text-lg"></i>
                            <span class="font-medium">Izin Guru</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('ibadah_guru', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/ibadah_guru.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'ibadah_guru' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-pray w-8 text-lg"></i>
                            <span class="font-medium">Ibadah Guru & Pegawai</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('persuratan', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/persuratan.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'persuratan' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-envelope w-8 text-lg"></i>
                            <span class="font-medium">Persuratan</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('leave_balance', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/cuti.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'cuti' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-calendar-minus w-8 text-lg"></i>
                            <span class="font-medium">Master Sisa Cuti</span>
                        </a>
                    <?php endif; ?>
                    <?php if (user_can('leave_approval', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/data_cuti.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'data_cuti' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-file-invoice w-8 text-lg"></i>
                            <span class="font-medium">Monitoring & Approval</span>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($_SESSION['role'] == 'Waka Kurikulum'): ?>
                    <a href="<?= APP_URL ?>/admin/jurnal_guru.php"
                        class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'jurnal_guru' ? 'sidebar-active' : '' ?>">
                        <i class="fas fa-book-open w-8 text-lg"></i>
                        <span class="font-medium">Jurnal Guru</span>
                    </a>
                    <a href="<?= APP_URL ?>/admin/jadwal_absen.php"
                        class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'jadwal_absen' ? 'sidebar-active' : '' ?>">
                        <i class="fas fa-map-marked-alt w-8 text-lg"></i>
                        <span class="font-medium">Jadwal Absen</span>
                    </a>
                <?php endif; ?>

                <?php if ($_SESSION['role'] == 'Yayasan'): ?>
                    <a href="<?= APP_URL ?>/yayasan/cuti.php"
                        class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'cuti' ? 'sidebar-active' : '' ?>">
                        <i class="fas fa-calendar-minus w-8 text-lg"></i>
                        <span class="font-medium">Pengajuan Cuti</span>
                    </a>
                    <?php if (user_can('leave_approval', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/data_cuti.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'data_cuti' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-file-invoice w-8 text-lg"></i>
                            <span class="font-medium">Monitoring & Approval</span>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($_SESSION['role'] == 'Kepala Sekolah' && !$is_dynamic_web_role): ?>
                    <?php if (user_can('leave_approval', 'view', true)): ?>
                        <a href="<?= APP_URL ?>/admin/data_cuti.php"
                            class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'data_cuti' ? 'sidebar-active' : '' ?>">
                            <i class="fas fa-file-invoice w-8 text-lg"></i>
                            <span class="font-medium">Monitoring & Approval</span>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>

                <div class="pt-4 border-t border-gray-100">
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest px-4 mb-2">Akun</p>
                    <a href="<?= $profile_page_url ?>"
                        class="sidebar-item flex items-center px-4 py-3 text-gray-600 rounded-xl transition-all group <?= ($active_menu ?? '') == 'profile' ? 'sidebar-active' : '' ?>">
                        <i class="fas fa-user-circle w-8 text-lg"></i>
                        <span class="font-medium">Profil Saya</span>
                    </a>
                    <a href="<?= APP_URL ?>/logout.php"
                        class="sidebar-item flex items-center px-4 py-3 text-red-500 rounded-xl transition-all group hover:bg-red-50">
                        <i class="fas fa-right-from-bracket w-8 text-lg"></i>
                        <span class="font-medium">Keluar</span>
                    </a>
                </div>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="flex-1 ml-72 min-h-screen transition-all sidebar-transition min-w-0" id="main-content">
            <!-- Topbar -->
            <header
                class="bg-white h-20 shadow-sm border-b border-gray-100 flex items-center justify-between px-8 sticky top-0 z-10">
                <button id="toggle-sidebar" class="text-gray-500 hover:text-blue-500 p-2 rounded-lg transition-colors">
                    <i class="fas fa-bars-staggered text-xl"></i>
                </button>

                <div class="flex items-center space-x-6">
                    <div class="hidden md:flex flex-col items-end">
                        <span class="text-sm font-bold text-gray-800">
                            <?= $_SESSION['nama_lengkap'] ?>
                        </span>
                        <span class="text-[10px] text-gray-500">
                            <?= htmlspecialchars($header_role_label) ?>
                        </span>
                    </div>
                    <div
                        class="w-10 h-10 rounded-xl bg-blue-100 border-2 border-white shadow-sm flex items-center justify-center overflow-hidden">
                        <img src="<?= APP_URL ?>/assets/img/<?= !empty($_SESSION['foto']) ? $_SESSION['foto'] : 'default.png' ?>"
                            alt="Avatar" class="w-full h-full object-cover"
                            onerror="this.src='<?= APP_URL ?>/assets/img/default.png'">
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <div class="p-8">
