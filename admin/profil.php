<?php
$page_title = 'Keamanan Akun';
$active_menu = 'profile';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('profile', 'view');
$can_profile_update = user_can('profile', 'update', true);

$user_id = $_SESSION['user_id'];

// Reuse logic from superadmin/pengaturan.php but simplified for Admin
if (isset($_POST['update_profile'])) {
    ensure_can('profile', 'update', APP_URL . '/admin/profil.php');
    if (!verify_csrf())
        exit;

    $nama_lengkap = sanitize($_POST['nama_lengkap']);
    $username = sanitize($_POST['username']);

    $stmt = $pdo->prepare("UPDATE users SET nama_lengkap = ?, username = ? WHERE id = ?");
    $stmt->execute([$nama_lengkap, $username, $user_id]);

    $_SESSION['nama_lengkap'] = $nama_lengkap;
    $_SESSION['username'] = $username;

    redirect(APP_URL . '/admin/profil.php', 'success', 'Profil berhasil diperbarui!');
}

if (isset($_POST['update_password'])) {
    ensure_can('profile', 'update', APP_URL . '/admin/profil.php');
    if (!verify_csrf())
        exit;

    $current = $_POST['current_password'];
    $new = $_POST['new_password'];
    $confirm = $_POST['confirm_password'];

    $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $hashed = $stmt->fetchColumn();

    if (password_verify($current, $hashed)) {
        if ($new === $confirm) {
            $new_hashed = password_hash($new, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$new_hashed, $user_id]);
            redirect(APP_URL . '/admin/profil.php', 'success', 'Password berhasil diubah!');
        } else {
            redirect(APP_URL . '/admin/profil.php', 'error', 'Konfirmasi password tidak cocok!');
        }
    } else {
        redirect(APP_URL . '/admin/profil.php', 'error', 'Password saat ini salah!');
    }
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$me = $stmt->fetch();

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="mb-8">
    <h1 class="text-2xl font-bold text-gray-800">Keamanan Akun</h1>
    <p class="text-gray-500">Kelola informasi profil dan password Anda.</p>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    <div class="lg:col-span-2 space-y-8">
        <form action="" method="POST" class="bg-white rounded-3xl shadow-sm border border-gray-100 overflow-hidden">
            <?= csrf_field() ?>
            <div class="p-8 border-b border-gray-100 bg-gray-50/50">
                <h3 class="text-lg font-bold text-gray-800">Profil Dasar</h3>
            </div>
            <div class="p-8 space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Nama Lengkap</label>
                        <input type="text" name="nama_lengkap" value="<?= htmlspecialchars($me['nama_lengkap']) ?>" required
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Username</label>
                        <input type="text" name="username" value="<?= htmlspecialchars($me['username']) ?>" required
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                    </div>
                </div>
                <div class="flex justify-end pt-4">
                    <button type="submit" name="update_profile" <?= !$can_profile_update ? 'disabled class="bg-gray-300 text-gray-500 font-bold py-3 px-8 rounded-xl cursor-not-allowed"' : 'class="bg-blue-500 hover:bg-blue-600 text-white font-bold py-3 px-8 rounded-xl shadow-lg shadow-blue-500/20 active:scale-95 transition-all"' ?>>
                        SIMPAN PERUBAHAN
                    </button>
                </div>
            </div>
        </form>

        <form action="" method="POST" class="bg-white rounded-3xl shadow-sm border border-gray-100 overflow-hidden">
            <?= csrf_field() ?>
            <div class="p-8 border-b border-gray-100 bg-gray-50/50">
                <h3 class="text-lg font-bold text-gray-800">Ganti Password</h3>
            </div>
            <div class="p-8 space-y-6">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Password Saat Ini</label>
                    <input type="password" name="current_password" required
                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Password Baru</label>
                        <input type="password" name="new_password" required
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Konfirmasi Password Baru</label>
                        <input type="password" name="confirm_password" required
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                    </div>
                </div>
                <div class="flex justify-end pt-4">
                    <button type="submit" name="update_password" <?= !$can_profile_update ? 'disabled class="bg-gray-300 text-gray-500 font-bold py-3 px-8 rounded-xl cursor-not-allowed"' : 'class="bg-gray-800 hover:bg-black text-white font-bold py-3 px-8 rounded-xl shadow-lg active:scale-95 transition-all"' ?>>
                        UPDATE PASSWORD
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
