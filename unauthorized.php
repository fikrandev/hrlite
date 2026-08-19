<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

// Get error message if set
$message = 'Anda tidak memiliki hak akses untuk melihat halaman ini.';
if (isset($_SESSION['flash'])) {
    $flash = $_SESSION['flash'];
    if ($flash['type'] == 'error') {
        $message = $flash['message'];
    }
    // Don't display standard flash, we show it inline
    unset($_SESSION['flash']);
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akses Ditolak -
        <?= APP_NAME ?>
    </title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
    </style>
</head>

<body class="bg-gray-100 h-screen flex items-center justify-center p-4">

    <div class="max-w-md w-full bg-white rounded-3xl shadow-xl overflow-hidden text-center p-8">
        <div class="w-24 h-24 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-6">
            <i class="fas fa-shield-alt text-4xl text-red-500"></i>
        </div>

        <h1 class="text-2xl font-bold text-gray-800 mb-2">Akses Ditolak</h1>
        <p class="text-gray-500 mb-8">
            <?= htmlspecialchars($message) ?>
        </p>

        <div class="space-y-3">
            <a href="javascript:history.back()"
                class="block w-full py-3 px-4 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold rounded-xl transition-colors">
                <i class="fas fa-arrow-left mr-2"></i> Kembali
            </a>

            <a href="<?= APP_URL ?>/redirect.php"
                class="block w-full py-3 px-4 bg-blue-500 hover:bg-blue-600 text-white font-semibold rounded-xl transition-colors shadow-lg shadow-blue-500/30">
                <i class="fas fa-home mr-2"></i> Ke Dashboard Utama
            </a>

            <a href="<?= APP_URL ?>/logout.php"
                class="block w-full py-3 px-4 border border-red-200 text-red-500 hover:bg-red-50 font-semibold rounded-xl transition-colors">
                <i class="fas fa-sign-out-alt mr-2"></i> Logout
            </a>
        </div>
    </div>

</body>

</html>