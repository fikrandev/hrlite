<?php
/**
 * Akun View - Staff
 */

// Get quick stats for profile
$total_absen = 0;
$leave_rem = 0;

if ($employee) {
    // Count attendance this month
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance_records WHERE employee_id = ? AND MONTH(attendance_date) = MONTH(CURRENT_DATE)");
    $stmt->execute([$employee['id']]);
    $total_absen = $stmt->fetchColumn();

    // Get leave balance
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(remaining_leave), 0) FROM employee_leaves WHERE employee_id = ? AND year = YEAR(CURRENT_DATE)");
    $stmt->execute([$employee['id']]);
    $leave_rem = $stmt->fetchColumn() ?: 0;
}

$profile_npyp = '-';
if ($employee) {
    $profile_npyp = trim((string) ($employee['niy'] ?? ($employee['nik'] ?? '')));
    if ($profile_npyp === '') {
        $profile_npyp = '-';
    }
}
?>

<div class="animate-fade-in">
    <!-- Profile Header Section - Elite Blue -->
    <div class="mb-6 relative overflow-hidden rounded-[1.5rem]" style="background: linear-gradient(135deg, #2f72cf, #4f94ef); box-shadow: 0 10px 30px rgba(37, 99, 235, 0.28);">
        <!-- Decorations -->
        <div class="absolute -right-8 -top-8 w-32 h-32 bg-white/10 rounded-full blur-2xl"></div>
        <div class="absolute -left-12 -bottom-12 w-40 h-40 bg-white/10 rounded-full blur-2xl"></div>
        
        <div class="relative z-10 flex flex-col items-center pt-8 pb-6 bg-[url('<?= APP_URL ?>/assets/images/pattern-dot.png')] bg-repeat bg-[length:10px_10px]" style="background-blend-mode: overlay; background-color: transparent;">
            <div class="relative mb-4">
                <div class="w-24 h-24 rounded-[2rem] overflow-hidden border-4 border-white/20 shadow-2xl group-active:scale-95 transition-all">
                    <?php if ($user_photo && $user_photo !== 'default.png'): ?>
                        <img src="<?= APP_URL ?>/uploads/users/<?= htmlspecialchars($user_photo) ?>" class="w-full h-full object-cover">
<?php else: ?>
                        <div class="w-full h-full bg-white text-blue-600 flex items-center justify-center text-4xl font-black">
                            <?= $user_initial ?>
                        </div>
                    <?php endif; ?>
                </div>
                <!-- Status Dot -->
                <div class="absolute bottom-0 right-0 w-6 h-6 bg-blue-400 border-[3px] border-[#4f94ef] rounded-full shadow-lg"></div>
            </div>

            <div class="text-center px-4">
                <h2 class="text-xl font-black text-white tracking-tight leading-none mb-1.5">
                    <?= htmlspecialchars($user_name) ?>
                </h2>
                <p class="text-[0.65rem] font-bold text-blue-50 uppercase tracking-widest opacity-90">
                    <?= htmlspecialchars($employee['position'] ?? 'Staff Operational') ?>
                </p>
                
                <div class="inline-flex items-center gap-2 mt-3.5 px-3.5 py-1.5 bg-white/10 backdrop-blur-md rounded-full border border-white/20">
                    <span class="text-[0.6rem] font-bold text-white uppercase tracking-widest">
                        ID . <?= htmlspecialchars($profile_npyp) ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Quick Stats Grid -->
        <div class="grid grid-cols-2 bg-blue-800/20 border-t border-white/15 relative z-10">
            <div class="p-4 text-center border-r border-white/10">
                <p class="text-[0.55rem] font-bold text-blue-50 uppercase tracking-widest mb-1 opacity-80">Hadir Bulan Ini</p>
                <div class="flex items-center justify-center gap-1">
                    <span class="text-2xl font-black text-white leading-none"><?= $total_absen ?></span>
                    <span class="text-[0.6rem] font-bold text-white/50 mt-1">hr</span>
                </div>
            </div>
            <div class="p-4 text-center">
                <p class="text-[0.55rem] font-bold text-blue-50 uppercase tracking-widest mb-1 opacity-80">Sisa Cuti</p>
                <div class="flex items-center justify-center gap-1">
                    <span class="text-2xl font-black text-white leading-none"><?= $leave_rem ?></span>
                    <span class="text-[0.6rem] font-bold text-white/50 mt-1">hr</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Menu Sections -->
    <div class="space-y-6 pb-24">
        
        <!-- App Settings -->
        <div class="space-y-3 px-1">
            <div class="flex items-center gap-2 px-1">
                <p class="text-[0.6rem] font-bold text-slate-400 uppercase tracking-widest">PREFERENSI</p>
            </div>
            
            <div class="bg-white rounded-[1.25rem] p-1 shadow-[0_4px_15px_rgba(37, 99, 235, 0.06)] border border-slate-100">
                <div class="flex items-center justify-between p-3 rounded-xl hover:bg-slate-50 transition-colors">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <i class="fas fa-bell text-sm"></i>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-slate-800">Notifikasi Push</p>
                            <p class="text-[0.6rem] font-semibold text-slate-400">Peringatan tugas & shift</p>
                        </div>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" checked class="sr-only peer">
                        <div class="w-11 h-6 bg-slate-200 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600 shadow-inner"></div>
                    </label>
                </div>
            </div>
        </div>

        <!-- Account Security -->
        <div class="space-y-3 px-1">
            <div class="flex items-center gap-2 px-1">
                <p class="text-[0.6rem] font-bold text-slate-400 uppercase tracking-widest">AKUN & KEAMANAN</p>
            </div>
            
            <div class="bg-white rounded-[1.25rem] p-1 shadow-[0_4px_15px_rgba(37, 99, 235, 0.06)] border border-slate-100">
                <a href="#" class="flex items-center justify-between p-3 rounded-xl hover:bg-slate-50 transition-colors">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-orange-50 text-orange-600 flex items-center justify-center">
                            <i class="fas fa-key text-sm"></i>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-slate-800">Pengaturan Sandi</p>
                            <p class="text-[0.6rem] font-semibold text-slate-400">Ganti kata sandi & akses</p>
                        </div>
                    </div>
                    <i class="fas fa-chevron-right text-[0.6rem] text-slate-300 mr-2"></i>
                </a>
            </div>
        </div>

        <!-- Logout Button -->
        <div class="pt-3 px-1">
            <button onclick="confirmLogout()" class="w-full py-4 bg-red-50 text-red-600 rounded-2xl border border-red-100 font-bold uppercase tracking-widest text-[0.75rem] flex items-center justify-center gap-2 active:scale-[0.98] transition-transform relative overflow-hidden">
                <i class="fas fa-power-off text-sm opacity-80"></i>
                <span>Keluar Sesi Staff</span>
            </button>
            <p class="text-center text-[0.55rem] font-bold text-slate-300 uppercase tracking-widest mt-6">
                SIMS Version 3.0.4<br>BINA INSAN PALU
            </p>
        </div>

    </div>
</div>

<script>
    function confirmLogout() {
        if (confirm('Yakin ingin mengakhiri sesi Staff?')) {
            window.location.href = '<?= APP_URL ?>/logout.php';
        }
    }
</script>
