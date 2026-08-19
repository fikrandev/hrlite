<?php
/**
 * Mobile Header Component - Pegawai (Staff)
 * Optimized for Royal Blue Theme
 */
$greeting = 'Selamat Datang';
$hour = (int) date('H');
if ($hour >= 5 && $hour < 12) {
    $greeting = 'Selamat Pagi';
} elseif ($hour >= 12 && $hour < 15) {
    $greeting = 'Selamat Siang';
} elseif ($hour >= 15 && $hour < 18) {
    $greeting = 'Selamat Sore';
} else {
    $greeting = 'Selamat Malam';
}
?>

<header class="mobile-header">
    <div class="header-content animate-slide-up">
        <div class="flex items-center gap-3">
            <div class="profile-bubble">
                <?php if ($user_photo && $user_photo !== 'default.png'): ?>
                    <img src="<?= APP_URL ?>/uploads/users/<?= htmlspecialchars($user_photo) ?>" alt="Profile">
                <?php else: ?>
                    <div class="w-full h-full bg-white flex items-center justify-center font-black text-[color:var(--m3-primary-strong)]">
                        <?= $user_initial ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="flex flex-col">
                <p class="text-[0.6rem] font-bold text-white/75 uppercase tracking-[0.15em] leading-tight" style="text-shadow: 0 1px 8px rgba(37, 99, 235, 0.18);">
                    <?= $greeting ?> 👋
                </p>
                <h1 class="text-sm font-black text-white tracking-tight truncate max-w-[150px] leading-tight" style="text-shadow: 0 2px 12px rgba(29, 78, 216, 0.22);">
                    <?= htmlspecialchars($user_name) ?>
                </h1>
            </div>
        </div>

        <button class="w-10 h-10 rounded-xl bg-white/12 text-white/90 flex items-center justify-center btn-press hover:bg-white/20 transition-all border border-white/15" onclick="confirmLogout()">
            <i class="fas fa-power-off text-sm"></i>
        </button>
    </div>
</header>

<script>
    function confirmLogout() {
        if (typeof ConfirmModal !== 'undefined') {
            ConfirmModal.show({
                title: 'Keluar Aplikasi',
                message: 'Apakah Anda yakin ingin keluar dari akun ini?',
                confirmText: 'Ya, Keluar',
                type: 'logout',
                callback(ok) {
                    if (ok) window.location.href = '<?= APP_URL ?>/logout.php';
                }
            });
        } else {
            if (confirm('Apakah Anda yakin ingin keluar?')) {
                window.location.href = '<?= APP_URL ?>/logout.php';
            }
        }
    }
</script>