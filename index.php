<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

// Jika sudah login, arahkan ke dashboard masing-masing role
if (isset($_SESSION['user_id'])) {
    header("Location: " . APP_URL . "/redirect.php");
} else {
    // Jika belum login, ke halaman login
    header("Location: " . APP_URL . "/login.php");
}
exit;
?>
