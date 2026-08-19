<?php
$page_title = 'Dashboard Superadmin';
$active_menu = 'dashboard';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

// Proteksi Halaman Superadmin — harus sebelum render HTML
check_login();
check_role('Superadmin');
check_permission('dashboard', 'view');
$superadmin_users_url = (APP_BASE_PATH ?: '') . '/superadmin/users.php';

require_once dirname(__DIR__) . '/layouts/header.php';

// Query Statistik
$stats = [
    'users' => $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'admin' => $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'Admin'")->fetchColumn(),
    'guru' => $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'Guru'")->fetchColumn(),
    'pegawai' => $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'Pegawai'")->fetchColumn(),
];

// User Terakhir Login
$recent_users = $pdo->query("SELECT username, nama_lengkap, role, last_login, foto FROM users ORDER BY last_login DESC LIMIT 5")->fetchAll();
?>

<div class="mb-8">
    <h1 class="text-2xl font-bold text-gray-800">Selamat Datang,
        <?= $_SESSION['nama_lengkap'] ?>!
    </h1>
    <p class="text-gray-500">Berikut adalah ringkasan sistem SIMS hari ini.</p>
</div>

<!-- Statistik Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
    <!-- Card 1 -->
    <div
        class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 flex items-center space-x-4 transition-all hover:shadow-md">
        <div
            class="w-14 h-14 bg-blue-500 rounded-2xl flex items-center justify-center text-white shadow-lg shadow-blue-500/20">
            <i class="fas fa-users text-2xl"></i>
        </div>
        <div>
            <p class="text-sm text-gray-400 font-medium">Total Pengguna</p>
            <h3 class="text-2xl font-bold text-gray-800">
                <?= $stats['users'] ?>
            </h3>
        </div>
    </div>

    <!-- Card 2 -->
    <div
        class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 flex items-center space-x-4 transition-all hover:shadow-md">
        <div
            class="w-14 h-14 bg-indigo-500 rounded-2xl flex items-center justify-center text-white shadow-lg shadow-indigo-500/20">
            <i class="fas fa-user-shield text-2xl"></i>
        </div>
        <div>
            <p class="text-sm text-gray-400 font-medium">Admin</p>
            <h3 class="text-2xl font-bold text-gray-800">
                <?= $stats['admin'] ?>
            </h3>
        </div>
    </div>

    <!-- Card 3 -->
    <div
        class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 flex items-center space-x-4 transition-all hover:shadow-md">
        <div
            class="w-14 h-14 bg-emerald-500 rounded-2xl flex items-center justify-center text-white shadow-lg shadow-emerald-500/20">
            <i class="fas fa-chalkboard-user text-2xl"></i>
        </div>
        <div>
            <p class="text-sm text-gray-400 font-medium">Guru</p>
            <h3 class="text-2xl font-bold text-gray-800">
                <?= $stats['guru'] ?>
            </h3>
        </div>
    </div>

    <!-- Card 4 -->
    <div
        class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 flex items-center space-x-4 transition-all hover:shadow-md">
        <div
            class="w-14 h-14 bg-orange-500 rounded-2xl flex items-center justify-center text-white shadow-lg shadow-orange-500/20">
            <i class="fas fa-user-tie text-2xl"></i>
        </div>
        <div>
            <p class="text-sm text-gray-400 font-medium">Pegawai</p>
            <h3 class="text-2xl font-bold text-gray-800">
                <?= $stats['pegawai'] ?>
            </h3>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    <!-- User Management Section -->
    <div class="lg:col-span-2 bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="p-6 border-b border-gray-100 flex justify-between items-center">
            <h3 class="font-bold text-gray-800">Aktivitas Login Terakhir</h3>
            <a href="<?= $superadmin_users_url ?>" class="text-sm text-blue-500 font-semibold hover:underline">Lihat
                Semua</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-gray-50 text-gray-400 uppercase text-[10px] font-bold tracking-widest">
                    <tr>
                        <th class="px-6 py-4">Pengguna</th>
                        <th class="px-6 py-4">Role</th>
                        <th class="px-6 py-4">Waktu Login</th>
                        <th class="px-6 py-4">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($recent_users as $user): ?>
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="px-6 py-4">
                                <div class="flex items-center space-x-3">
                                    <img src="<?= APP_URL ?>/assets/img/<?= !empty($user['foto']) ? $user['foto'] : 'default.png' ?>"
                                        class="w-8 h-8 rounded-lg object-cover"
                                        onerror="this.src='<?= APP_URL ?>/assets/img/default.png'">
                                    <div>
                                        <p class="text-sm font-bold text-gray-800">
                                            <?= $user['nama_lengkap'] ?>
                                        </p>
                                        <p class="text-xs text-gray-400">@
                                            <?= $user['username'] ?>
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <span class="px-2 py-1 text-[10px] font-bold rounded-lg bg-blue-50 text-blue-500 uppercase">
                                    <?= $user['role'] ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-500 italic">
                                <?= $user['last_login'] ? date('d/m/Y H:i', strtotime($user['last_login'])) : '-' ?>
                            </td>
                            <td class="px-6 py-4">
                                <span class="flex items-center text-xs text-green-500 font-medium">
                                    <span class="w-1.5 h-1.5 rounded-full bg-green-500 mr-2 animate-pulse"></span>
                                    Online
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Quick Access / Info -->
    <div class="space-y-6">
        <div class="bg-gradient-to-br from-blue-500 to-indigo-600 p-8 rounded-2xl shadow-lg text-white">
            <h3 class="text-lg font-bold mb-2 text-white">Informasi Sistem</h3>
            <p class="text-blue-100 text-sm mb-6">Pastikan database selalu dibackup secara berkala untuk menjaga
                keamanan data sekolah.</p>
            <div class="space-y-4">
                <div class="flex justify-between items-center text-sm border-b border-blue-400/50 pb-2">
                    <span class="text-blue-200">Versi PHP</span>
                    <span class="font-bold">
                        <?= phpversion() ?>
                    </span>
                </div>
                <div class="flex justify-between items-center text-sm border-b border-blue-400/50 pb-2">
                    <span class="text-blue-200">Host</span>
                    <span class="font-bold">
                        <?= $_SERVER['HTTP_HOST'] ?>
                    </span>
                </div>
                <div class="flex justify-between items-center text-sm">
                    <span class="text-blue-200">Waktu Server</span>
                    <span class="font-bold">
                        <?= date('H:i') ?> WIB
                    </span>
                </div>
            </div>
            <button
                class="w-full mt-6 bg-white text-blue-600 font-bold py-3 rounded-xl shadow-md hover:bg-blue-50 transition-colors">
                KONTROL PANEL
            </button>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
