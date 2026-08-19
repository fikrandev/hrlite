<?php
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
ensure_access_control_schema();

// Proses Login
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['login'])) {
    // Verify CSRF token
    if (!verify_csrf()) {
        exit;
    }

    $username = sanitize($_POST['username']);
    $password = $_POST['password'];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND status = 'Aktif'");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['foto'] = $user['foto'];
        $_SESSION['access_role_id'] = !empty($user['access_role_id']) ? (int) $user['access_role_id'] : null;
        $_SESSION['_access_sync_user'] = (int) $user['id'];
        sync_user_access_session();

        // Update Last Login
        $stmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        $stmt->execute([$user['id']]);

        // Persist login on this device until explicit logout.
        remember_login_issue_token((int) $user['id']);

        redirect(APP_URL . '/redirect.php');
    } else {
        // Cek login Orang Tua via NIS di tabel students
        $stmt = $pdo->prepare("SELECT * FROM students WHERE nis = ?");
        $stmt->execute([$username]);
        $student = $stmt->fetch();

        if ($student) {
            $default_password = $student['tgl_lahir'] ? date('dmY', strtotime($student['tgl_lahir'])) : $student['nis'];
            $is_password_valid = false;

            if (!empty($student['password_orangtua'])) {
                $is_password_valid = password_verify($password, $student['password_orangtua']);
            } else {
                $is_password_valid = ($password === $default_password);
            }

            if ($is_password_valid) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = 'student_' . $student['id'];
                $_SESSION['student_id'] = $student['id'];
                $_SESSION['username'] = $student['nis'];
                $_SESSION['nama_lengkap'] = 'Orang Tua ' . $student['nama_lengkap'];
                $_SESSION['role'] = 'Orang Tua';
                $_SESSION['foto'] = 'default.png';
                
                redirect(APP_URL . '/redirect.php');
            } else {
                redirect(APP_URL . '/login.php', 'error', 'Username atau Password salah!');
            }
        } else {
            redirect(APP_URL . '/login.php', 'error', 'Username atau Password salah!');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= get_setting('school_name', APP_NAME) ?></title>
    <!-- Favicon -->
    <link rel="icon" type="image/png"
        href="<?= APP_URL ?>/assets/img/<?= get_setting('school_favicon', 'default_favicon.png') ?>?v=<?= time() ?>">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts Poppins -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }

        .glass {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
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

<body class="bg-blue-500 min-h-screen flex items-center justify-center p-4">

    <!-- Loading Overlay -->
    <div id="loading-overlay">
        <div class="text-center">
            <div class="spinner mx-auto mb-4"></div>
            <p class="text-blue-500 font-semibold italic">Memproses...</p>
        </div>
    </div>

    <?= display_flash() ?>

    <div class="max-w-md w-full glass rounded-3xl shadow-2xl p-10 transform transition-all animate-scale-up">
        <div class="text-center mb-12">
            <div
                class="inline-flex items-center justify-center w-24 h-24 bg-white rounded-[2rem] mb-6 shadow-xl shadow-blue-500/10 overflow-hidden p-4">
                <img src="<?= APP_URL ?>/assets/img/<?= get_setting('school_logo', 'default_logo.png') ?>?v=<?= time() ?>"
                    class="w-full h-full object-contain">
            </div>
            <h1 class="text-3xl font-black text-gray-800 tracking-tight">
                <?= get_setting('school_name', APP_NAME) ?>
            </h1>
            <p class="text-gray-500 mt-2 font-medium">SIMS - Sekolah Management System</p>
        </div>

        <form action="" method="POST" id="loginForm">
            <?= csrf_field() ?>
            <div class="space-y-6">
                <!-- Username -->
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Username</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                            <i class="fas fa-user text-sm"></i>
                        </span>
                        <input type="text" name="username" required
                            class="w-full pl-10 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all"
                            placeholder="Masukkan username">
                    </div>
                </div>

                <!-- Password -->
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Password</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                            <i class="fas fa-lock text-sm"></i>
                        </span>
                        <input type="password" name="password" required
                            class="w-full pl-10 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all"
                            placeholder="Masukkan password">
                    </div>
                </div>

                <!-- Submit Button -->
                <button type="submit" name="login"
                    class="w-full bg-blue-500 hover:bg-blue-600 text-white font-bold py-3 px-4 rounded-xl shadow-lg shadow-blue-500/30 transform transition-all active:scale-95 flex items-center justify-center space-x-2">
                    <span>MASUK SEKARANG</span>
                    <i class="fas fa-arrow-right-long transition-transform group-hover:translate-x-1"></i>
                </button>
            </div>
        </form>

        <div class="mt-8 pt-6 border-t border-gray-100 text-center">
            <p class="text-sm text-gray-400">&copy;
                <?= date('Y') ?>
                <?= APP_FULL_NAME ?>
            </p>
            <p class="text-xs text-gray-400 mt-1">v
                <?= APP_VERSION ?>
            </p>
        </div>
    </div>

    <script>
        $(document).ready(function () {
            $('#loginForm').on('submit', function () {
                $('#loading-overlay').css('display', 'flex');
            });
        });
    </script>
</body>

</html>
