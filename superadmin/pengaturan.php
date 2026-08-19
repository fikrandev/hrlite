<?php
$page_title = 'Pengaturan Akun';
$active_menu = 'settings';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role('Superadmin');
check_permission('system_settings', 'view');
$can_system_update = user_can('system_settings', 'update', true);

$user_id = $_SESSION['user_id'];

// Handler Update Profil
if (isset($_POST['update_profile'])) {
    ensure_can('system_settings', 'update', 'pengaturan');
    $nama_lengkap = sanitize($_POST['nama_lengkap']);
    $username = sanitize($_POST['username']);

    // Update data dasar
    $stmt = $pdo->prepare("UPDATE users SET nama_lengkap = ?, username = ? WHERE id = ?");
    $stmt->execute([$nama_lengkap, $username, $user_id]);

    // Update session
    $_SESSION['nama_lengkap'] = $nama_lengkap;
    $_SESSION['username'] = $username;

    // Handler Upload Foto
    if (!empty($_FILES['foto']['name'])) {
        $file_name = $_FILES['foto']['name'];
        $file_tmp = $_FILES['foto']['tmp_name'];
        $file_size = $_FILES['foto']['size'];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        $allowed = ['jpg', 'jpeg', 'png'];

        if (in_array($ext, $allowed)) {
            $new_name = "user_" . $user_id . "_" . time() . "." . $ext;
            $dest = dirname(__DIR__) . "/assets/img/" . $new_name;

            // Kompresi jika lebih dari 500KB
            $target_size = 512000;
            $gd_exists = extension_loaded('gd');

            if ($gd_exists && ($file_size > $target_size || in_array($ext, ['jpg', 'jpeg', 'png']))) {
                // Proses Kompresi menggunakan GD
                try {
                    if ($ext == 'png') {
                        $img = @imagecreatefrompng($file_tmp);
                    } else {
                        $img = @imagecreatefromjpeg($file_tmp);
                    }

                    if ($img) {
                        // Resize sederhana jika terlalu besar (max 800px)
                        list($width, $height) = getimagesize($file_tmp);
                        $max_dim = 800;
                        if ($width > $max_dim || $height > $max_dim) {
                            $ratio = $width / $height;
                            if ($ratio > 1) {
                                $new_width = $max_dim;
                                $new_height = $max_dim / $ratio;
                            } else {
                                $new_height = $max_dim;
                                $new_width = $max_dim * $ratio;
                            }
                            $resample = imagecreatetruecolor($new_width, $new_height);

                            if ($ext == 'png') {
                                imagealphablending($resample, false);
                                imagesavealpha($resample, true);
                            }

                            imagecopyresampled($resample, $img, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
                            $img = $resample;
                        }

                        // Save compressed
                        if ($ext == 'png') {
                            imagepng($img, $dest, 6);
                        } else {
                            imagejpeg($img, $dest, 75);
                        }
                        imagedestroy($img);
                    } else {
                        move_uploaded_file($file_tmp, $dest);
                    }
                } catch (Exception $e) {
                    move_uploaded_file($file_tmp, $dest);
                }
            } else {
                move_uploaded_file($file_tmp, $dest);
            }

            // Hapus foto lama jika bukan default
            $old_stmt = $pdo->prepare("SELECT foto FROM users WHERE id = ?");
            $old_stmt->execute([$user_id]);
            $old_foto = $old_stmt->fetchColumn();
            if ($old_foto && $old_foto != 'default.png') {
                @unlink(dirname(__DIR__) . "/assets/img/" . $old_foto);
            }

            // Update DB & Session
            $stmt = $pdo->prepare("UPDATE users SET foto = ? WHERE id = ?");
            $stmt->execute([$new_name, $user_id]);
            $_SESSION['foto'] = $new_name;
        }
    }

    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Profil berhasil diperbarui!'];
    header("Location: pengaturan");
    exit;
}

// Handler Update Password
if (isset($_POST['update_password'])) {
    ensure_can('system_settings', 'update', 'pengaturan');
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
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Password berhasil diubah!'];
        } else {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Konfirmasi password tidak cocok!'];
        }
    } else {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Password saat ini salah!'];
    }
    header("Location: pengaturan");
    exit;
}

// Handler Update Sekolah
if (isset($_POST['update_school'])) {
    ensure_can('system_settings', 'update', 'pengaturan');
    $school_name = sanitize($_POST['school_name']);
    $app_name = sanitize($_POST['app_name']);

    $stmt = $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES ('school_name', ?)");
    $stmt->execute([$school_name]);

    $stmt = $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES ('app_name', ?)");
    $stmt->execute([$app_name]);

    // Handle School Logo (Login & Sidebar)
    if (!empty($_FILES['school_logo']['name'])) {
        $file_name = $_FILES['school_logo']['name'];
        $file_tmp = $_FILES['school_logo']['tmp_name'];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png'];

        if (in_array($ext, $allowed)) {
            $new_logo = "logo_" . time() . "." . $ext;
            $dest = dirname(__DIR__) . "/assets/img/" . $new_logo;

            if (move_uploaded_file($file_tmp, $dest)) {
                $old_logo = get_setting('school_logo');
                if ($old_logo && $old_logo != 'default_logo.png' && @file_exists(dirname(__DIR__) . "/assets/img/" . $old_logo)) {
                    @unlink(dirname(__DIR__) . "/assets/img/" . $old_logo);
                }
                $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES ('school_logo', ?)")->execute([$new_logo]);
            }
        }
    }

    // Handle School Favicon
    if (!empty($_FILES['school_favicon']['name'])) {
        $file_name = $_FILES['school_favicon']['name'];
        $file_tmp = $_FILES['school_favicon']['tmp_name'];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'ico'];

        if (in_array($ext, $allowed)) {
            $new_favicon = "favicon_" . time() . "." . $ext;
            $dest = dirname(__DIR__) . "/assets/img/" . $new_favicon;

            if (move_uploaded_file($file_tmp, $dest)) {
                $old_favicon = get_setting('school_favicon');
                if ($old_favicon && $old_favicon != 'default_favicon.png' && @file_exists(dirname(__DIR__) . "/assets/img/" . $old_favicon)) {
                    @unlink(dirname(__DIR__) . "/assets/img/" . $old_favicon);
                }
                $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES ('school_favicon', ?)")->execute([$new_favicon]);
            }
        }
    }


    // Handle Dropdown Options
    if (isset($_POST['emp_units'])) {
        $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES ('emp_units', ?)")->execute([sanitize($_POST['emp_units'])]);
    }
    if (isset($_POST['emp_statuses'])) {
        $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES ('emp_statuses', ?)")->execute([sanitize($_POST['emp_statuses'])]);
    }

    // Handle Date Range
    if (isset($_POST['journal_start_date'])) {
        $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES ('journal_start_date', ?)")->execute([sanitize($_POST['journal_start_date'])]);
    }
    if (isset($_POST['journal_end_date'])) {
        $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES ('journal_end_date', ?)")->execute([sanitize($_POST['journal_end_date'])]);
    }

    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Informasi sekolah berhasil diperbarui!'];
    header("Location: pengaturan");
    exit;
}

// Data User
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$me = $stmt->fetch();

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="mb-8">
    <h1 class="text-2xl font-bold text-gray-800">Pengaturan Akun</h1>
    <p class="text-gray-500">Kelola informasi profil, keamanan, dan identitas sistem Anda.</p>
</div>

<!-- Tab Navigation -->
<div class="flex items-center space-x-2 mb-8 bg-gray-100/50 p-1.5 rounded-2xl w-fit">
    <button onclick="switchTab('profile')" id="btn-tab-profile"
        class="tab-btn px-6 py-3 rounded-xl font-bold text-sm transition-all duration-300 flex items-center space-x-2 bg-blue-500 text-white shadow-lg shadow-blue-500/20">
        <i class="fas fa-user-circle"></i>
        <span>Profil & Keamanan</span>
    </button>
    <button onclick="switchTab('school')" id="btn-tab-school"
        class="tab-btn px-6 py-3 rounded-xl font-bold text-sm transition-all duration-300 flex items-center space-x-2 text-gray-500 hover:bg-white hover:text-blue-500">
        <i class="fas fa-school"></i>
        <span>Identitas Sekolah</span>
    </button>
    <button onclick="switchTab('data')" id="btn-tab-data"
        class="tab-btn px-6 py-3 rounded-xl font-bold text-sm transition-all duration-300 flex items-center space-x-2 text-gray-500 hover:bg-white hover:text-blue-500">
        <i class="fas fa-database"></i>
        <span>Konfigurasi Data</span>
    </button>
</div>

<!-- Tab Content -->
<div id="tab-content">
    <!-- TAB: Profile & Security -->
    <div id="tab-profile" class="tab-pane animate-fade-in">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Profil Card -->
            <div class="lg:col-span-2 space-y-8">
                <form action="" method="POST" enctype="multipart/form-data"
                    class="bg-white rounded-3xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-8 border-b border-gray-100 flex items-center space-x-6">
                        <div class="relative group">
                            <div
                                class="w-24 h-24 rounded-2xl bg-blue-100 border-4 border-white shadow-md overflow-hidden">
                                <img id="preview" src="<?= APP_URL ?>/assets/img/<?= $me['foto'] ?>"
                                    class="w-full h-full object-cover">
                            </div>
                            <label for="foto"
                                class="absolute -bottom-2 -right-2 w-8 h-8 bg-blue-500 text-white rounded-lg flex items-center justify-center cursor-pointer shadow-lg hover:bg-blue-600 transition-all">
                                <i class="fas fa-camera text-xs"></i>
                            </label>
                            <input type="file" name="foto" id="foto" class="hidden" accept="image/*"
                                onchange="previewImage(this)">
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-gray-800">
                                <?= $me['nama_lengkap'] ?>
                            </h3>
                            <p class="text-sm text-gray-400 capitalize">
                                <?= $me['role'] ?>
                            </p>
                        </div>
                    </div>

                    <div class="p-8 space-y-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Nama Lengkap</label>
                                <input type="text" name="nama_lengkap" value="<?= $me['nama_lengkap'] ?>" required
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Username</label>
                                <input type="text" name="username" value="<?= $me['username'] ?>" required
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                            </div>
                        </div>

                        <div class="flex justify-end pt-4">
                            <button type="submit" name="update_profile" <?= !$can_system_update ? 'disabled class="bg-gray-300 text-gray-500 font-bold py-3 px-8 rounded-xl cursor-not-allowed"' : 'class="bg-blue-500 hover:bg-blue-600 text-white font-bold py-3 px-8 rounded-xl shadow-lg shadow-blue-500/20 active:scale-95 transition-all"' ?>>
                                SIMPAN PERUBAHAN
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Password Form -->
                <form action="" method="POST"
                    class="bg-white rounded-3xl shadow-sm border border-gray-100 p-8 space-y-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-key mr-3 text-blue-500"></i> Keamanan Password
                    </h3>

                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">Password Saat Ini</label>
                            <input type="password" name="current_password" required
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Password Baru</label>
                                <input type="password" name="new_password" required
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Konfirmasi
                                    Password</label>
                                <input type="password" name="confirm_password" required
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end pt-4">
                        <button type="submit" name="update_password" <?= !$can_system_update ? 'disabled class="bg-gray-300 text-gray-500 font-bold py-3 px-8 rounded-xl cursor-not-allowed"' : 'class="bg-gray-800 hover:bg-black text-white font-bold py-3 px-8 rounded-xl shadow-lg active:scale-95 transition-all"' ?>>
                            GANTI PASSWORD
                        </button>
                    </div>
                </form>
            </div>

        </div>

        <!-- Info Section (Sidebar of Profile Tab) -->
        <div class="space-y-6">
            <div class="bg-blue-50 p-8 rounded-3xl border border-blue-100">
                <h4 class="font-bold text-blue-800 mb-3 text-lg">Tips Keamanan</h4>
                <ul class="text-sm text-blue-600 space-y-3">
                    <li class="flex items-start">
                        <i class="fas fa-check-circle mt-1 mr-2 text-blue-500"></i>
                        Gunakan perpaduan huruf besar, kecil, angka, dan simbol.
                    </li>
                    <li class="flex items-start">
                        <i class="fas fa-check-circle mt-1 mr-2 text-blue-500"></i>
                        Ganti password Anda secara rutin setiap 3-6 bulan.
                    </li>
                    <li class="flex items-start">
                        <i class="fas fa-check-circle mt-1 mr-2 text-blue-500"></i>
                        Jangan pernah memberikan password Anda kepada siapapun.
                    </li>
                </ul>
            </div>
            <div class="bg-emerald-50 p-8 rounded-3xl border border-emerald-100">
                <h4 class="font-bold text-emerald-800 mb-2 text-lg">Status Akun</h4>
                <div class="flex items-center space-x-3">
                    <span class="w-3 h-3 bg-emerald-500 rounded-full animate-pulse"></span>
                    <span class="text-emerald-700 font-bold uppercase tracking-widest text-xs">Aktif &
                        Terverifikasi</span>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB: School Identity -->
    <div id="tab-school" class="tab-pane hidden animate-fade-in">
        <form action="" method="POST" enctype="multipart/form-data"
            class="bg-white rounded-[2.5rem] shadow-sm border border-gray-100 p-10 space-y-10">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-2xl font-black text-gray-800 flex items-center">
                        <i class="fas fa-fingerprint mr-4 text-blue-500"></i> Branding & Identitas Sekolah
                    </h3>
                    <p class="text-gray-400 mt-1 font-medium">Informasi ini akan muncul di seluruh laporan dan antarmuka
                        sistem.</p>
                </div>
                <div class="hidden md:block">
                    <i class="fas fa-shield-halved text-5xl text-gray-50"></i>
                </div>
            </div>

            <div class="space-y-8">
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-3 ml-1">Nama Aplikasi</label>
                    <input type="text" name="app_name" value="<?= get_setting('app_name', APP_NAME) ?>" required
                        class="w-full px-6 py-4 bg-gray-50 border border-gray-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all font-semibold text-gray-800">
                </div>
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-3 ml-1">Nama Instansi / Sekolah Resmi</label>
                    <input type="text" name="school_name" value="<?= get_setting('school_name', APP_NAME) ?>" required
                        class="w-full px-6 py-4 bg-gray-50 border border-gray-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all font-semibold text-gray-800">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-10">
                    <div
                        class="bg-gray-50/50 p-8 rounded-[2rem] border border-dashed border-gray-200 text-center flex flex-col items-center">
                        <label class="block text-sm font-black text-gray-600 mb-6 uppercase tracking-widest">Logo
                            Sekolah (Besar)</label>
                        <div class="relative group">
                            <div
                                class="w-40 h-40 rounded-3xl bg-white shadow-xl overflow-hidden flex items-center justify-center p-6 border border-gray-100 transition-transform group-hover:scale-105 duration-300">
                                <img id="logo-preview"
                                    src="<?= APP_URL ?>/assets/img/<?= get_setting('school_logo', 'default_logo.png') ?>?v=<?= time() ?>"
                                    class="max-w-full max-h-full object-contain">
                            </div>
                            <label for="school_logo"
                                class="absolute -bottom-3 -right-3 w-12 h-12 bg-blue-500 text-white rounded-2xl flex items-center justify-center cursor-pointer shadow-xl hover:bg-blue-600 transition-all hover:rotate-12">
                                <i class="fas fa-pencil text-sm"></i>
                            </label>
                            <input type="file" name="school_logo" id="school_logo" class="hidden" accept="image/*"
                                onchange="previewLogo(this)">
                        </div>
                        <p class="text-[11px] text-gray-400 mt-8 font-medium italic">Format PNG/JPG, Rasio 1:1
                            direkomendasikan.</p>
                    </div>

                    <div
                        class="bg-gray-50/50 p-8 rounded-[2rem] border border-dashed border-gray-200 text-center flex flex-col items-center">
                        <label class="block text-sm font-black text-gray-600 mb-6 uppercase tracking-widest">Favicon
                            (Tab Icon)</label>
                        <div class="relative group">
                            <div
                                class="w-40 h-40 rounded-3xl bg-white shadow-xl overflow-hidden flex items-center justify-center p-10 border border-gray-100 transition-transform group-hover:scale-105 duration-300">
                                <img id="favicon-preview"
                                    src="<?= APP_URL ?>/assets/img/<?= get_setting('school_favicon', 'default_favicon.png') ?>?v=<?= time() ?>"
                                    class="w-16 h-16 object-contain">
                            </div>
                            <label for="school_favicon"
                                class="absolute -bottom-3 -right-3 w-12 h-12 bg-blue-500 text-white rounded-2xl flex items-center justify-center cursor-pointer shadow-xl hover:bg-blue-600 transition-all hover:rotate-12">
                                <i class="fas fa-pencil text-sm"></i>
                            </label>
                            <input type="file" name="school_favicon" id="school_favicon" class="hidden" accept="image/*"
                                onchange="previewFavicon(this)">
                        </div>
                        <p class="text-[11px] text-gray-400 mt-8 font-medium italic">Icon yang muncul di tab browser
                            pengguna.</p>
                    </div>
                </div>
            </div>

            <button type="submit" name="update_school" <?= !$can_system_update ? 'disabled class="w-full bg-gray-300 text-gray-500 font-black py-5 rounded-2xl cursor-not-allowed tracking-widest uppercase text-sm"' : 'class="w-full bg-blue-600 hover:bg-blue-700 text-white font-black py-5 rounded-2xl shadow-xl shadow-blue-500/20 transition-all active:scale-[0.98] tracking-widest uppercase text-sm"' ?>>
                UPDATE IDENTITAS SISTEM
            </button>
        </form>
    </div>

    <!-- TAB: Data Configuration -->
    <div id="tab-data" class="tab-pane hidden animate-fade-in">
        <form action="" method="POST"
            class="bg-white rounded-[2.5rem] shadow-sm border border-gray-100 p-10 space-y-10">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-2xl font-black text-gray-800 flex items-center">
                        <i class="fas fa-layer-group mr-4 text-orange-500"></i> Master Data & Dropdown
                    </h3>
                    <p class="text-gray-400 mt-1 font-medium">Atur data master yang muncul pada pilihan form di seluruh
                        sistem.</p>
                </div>
                <div class="hidden md:block">
                    <i class="fas fa-database text-5xl text-gray-50"></i>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-10">
                <div class="space-y-4">
                    <div class="flex items-center space-x-3 mb-2">
                        <div
                            class="w-10 h-10 bg-orange-100 text-orange-600 rounded-xl flex items-center justify-center">
                            <i class="fas fa-building-user"></i>
                        </div>
                        <label class="block text-sm font-bold text-gray-700 uppercase tracking-tighter">Opsi Unit
                            Penempatan</label>
                    </div>
                    <textarea name="emp_units" rows="5"
                        class="w-full px-6 py-4 bg-gray-50 border border-gray-200 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all font-semibold text-gray-700 placeholder-gray-300"
                        placeholder="Pisahkan dengan koma..."><?= get_setting('emp_units', 'KB-TK, SD, SMP, SMA, Pondok, Yayasan') ?></textarea>
                    <p class="text-[11px] text-gray-400 font-medium leading-relaxed italic">* Contoh: KB-TK, SD, SMP,
                        SMA, Pondok, Yayasan, Tata Usaha</p>
                </div>

                <div class="space-y-4">
                    <div class="flex items-center space-x-3 mb-2">
                        <div class="w-10 h-10 bg-blue-100 text-blue-600 rounded-xl flex items-center justify-center">
                            <i class="fas fa-briefcase"></i>
                        </div>
                        <label class="block text-sm font-bold text-gray-700 uppercase tracking-tighter">Opsi Status
                            Kepegawaian</label>
                    </div>
                    <textarea name="emp_statuses" rows="5"
                        class="w-full px-6 py-4 bg-gray-50 border border-gray-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all font-semibold text-gray-700 placeholder-gray-300"
                        placeholder="Pisahkan dengan koma..."><?= get_setting('emp_statuses', 'GTY/PTY, Guru Honor, Tenaga Honor, Kontrak') ?></textarea>
                    <p class="text-[11px] text-gray-400 font-medium leading-relaxed italic">* Contoh: GTY/PTY, Guru
                        Honor, Tenaga Honor, Kontrak, Freelance</p>
                </div>
            </div>

            <!-- Date Range Settings -->
            <div class="p-8 bg-orange-50/50 rounded-[2rem] border border-orange-100 space-y-6">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="w-10 h-10 bg-orange-100 text-orange-600 rounded-xl flex items-center justify-center">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-gray-800 text-lg">Periode Laporan Jurnal</h4>
                        <p class="text-xs text-gray-500">Rentang tanggal ini akan digunakan sebagai filter default pada
                            Data Jurnal Guru.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-2 ml-1">Tanggal Mulai</label>
                        <input type="date" name="journal_start_date"
                            value="<?= get_setting('journal_start_date', date('Y-01-01')) ?>"
                            class="w-full px-6 py-4 bg-white border border-gray-200 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all font-bold text-gray-700">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-2 ml-1">Tanggal Selesai</label>
                        <input type="date" name="journal_end_date"
                            value="<?= get_setting('journal_end_date', date('Y-12-31')) ?>"
                            class="w-full px-6 py-4 bg-white border border-gray-200 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all font-bold text-gray-700">
                    </div>
                </div>
            </div>

            <div class="p-6 bg-blue-50 rounded-3xl border border-blue-100 flex items-center space-x-6">
                <div
                    class="w-16 h-16 bg-white rounded-2xl shadow-sm flex items-center justify-center text-blue-500 text-2xl">
                    <i class="fas fa-lightbulb"></i>
                </div>
                <div>
                    <h4 class="font-bold text-blue-800">Tips Konfigurasi</h4>
                    <p class="text-sm text-blue-600 font-medium">Pilihan di atas akan muncul secara otomatis saat Admin
                        menambah atau mengubah data pegawai. Pastikan pemisahan antar pilihan menggunakan tanda koma ( ,
                        ).</p>
                </div>
            </div>

            <button type="submit" name="update_school" <?= !$can_system_update ? 'disabled class="w-full bg-gray-300 text-gray-500 font-black py-5 rounded-2xl cursor-not-allowed tracking-widest uppercase text-sm"' : 'class="w-full bg-orange-500 hover:bg-orange-600 text-white font-black py-5 rounded-2xl shadow-xl shadow-orange-500/20 transition-all active:scale-[0.98] tracking-widest uppercase text-sm"' ?>>
                SIMPAN KONFIGURASI MASTER
            </button>
        </form>
    </div>
</div>
</div>

<script>
    function previewImage(input) {
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function (e) {
                $('#preview').attr('src', e.target.result);
            }
            reader.readAsDataURL(input.files[0]);
        }
    }

    function previewLogo(input) {
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function (e) {
                $('#logo-preview').attr('src', e.target.result);
            }
            reader.readAsDataURL(input.files[0]);
        }
    }

    function previewFavicon(input) {
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function (e) {
                $('#favicon-preview').attr('src', e.target.result);
            }
            reader.readAsDataURL(input.files[0]);
        }
    }

    function switchTab(tabId) {
        // Hide all panes
        $('.tab-pane').addClass('hidden');
        // Show target pane
        $('#tab-' + tabId).removeClass('hidden');

        // Update buttons styling
        $('.tab-btn').removeClass('bg-blue-500 text-white shadow-lg shadow-blue-500/20')
            .addClass('text-gray-500 hover:bg-white hover:text-blue-500');

        $('#btn-tab-' + tabId).addClass('bg-blue-500 text-white shadow-lg shadow-blue-500/20')
            .removeClass('text-gray-500 hover:bg-white hover:text-blue-500');

        // Save active tab to session storage to persist across refreshes
        sessionStorage.setItem('active_settings_tab', tabId);
    }

    // On page load, check for saved tab
    $(document).ready(function () {
        const activeTab = sessionStorage.getItem('active_settings_tab');
        if (activeTab && $('#tab-' + activeTab).length) {
            switchTab(activeTab);
        }
    });
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
