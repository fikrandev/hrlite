<?php


// Get quick stats for profile
$total_absen = 0;
$leave_rem = 0;

$enable_journal_reminder = 1;

if ($employee) {
    // Fetch push notification preference
    $stmt = $pdo->prepare("SELECT enable_journal_reminder FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $enable_journal_reminder = (int) $stmt->fetchColumn();

    // Count attendance this month
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance_records WHERE employee_id = ? AND MONTH(attendance_date) = MONTH(CURRENT_DATE)");
    $stmt->execute([$employee['id']]);
    $total_absen = $stmt->fetchColumn();

    // Get leave balance (sum of all types)
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(remaining_leave), 0) FROM employee_leaves WHERE employee_id = ? AND year = YEAR(CURRENT_DATE)");
    $stmt->execute([$employee['id']]);
    $leave_rem = $stmt->fetchColumn() ?: 0;
}

$profile_niy = '-';
if ($employee) {
    $profile_niy = trim((string) ($employee['niy'] ?? ($employee['npyp'] ?? ($employee['npwp'] ?? ''))));
    if ($profile_niy === '') {
        $profile_niy = '-';
    }
}
?>

<?php if (isset($_SESSION['akun_alert'])): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof Notify !== 'undefined') {
            Notify.show({
                type: '<?= $_SESSION['akun_alert']['type'] ?>',
                title: '<?= $_SESSION['akun_alert']['type'] === 'success' ? 'Berhasil!' : 'Gagal' ?>',
                message: '<?= addslashes($_SESSION['akun_alert']['message']) ?>',
                autoDismiss: 2500
            });
        }
    });
</script>
<?php unset($_SESSION['akun_alert']); ?>
<?php endif; ?>

<div class="animate-fade-in">
    <!-- Profile Header Section - Stylish & Vibrant -->
    <div class="mb-6 relative overflow-hidden rounded-[1.5rem]" style="background: linear-gradient(135deg, #002a83, #003fbf); box-shadow: 0 10px 30px rgba(9,46,130,0.28);">
        <!-- Decorations -->
        <div class="absolute -right-8 -top-8 w-32 h-32 bg-white/10 rounded-full blur-2xl"></div>
        <div class="absolute -left-12 -bottom-12 w-40 h-40 bg-white/10 rounded-full blur-2xl"></div>
        
        <div class="relative z-10 flex flex-col items-center pt-8 pb-6 bg-[url('<?= APP_URL ?>/assets/images/pattern-dot.png')] bg-repeat bg-[length:10px_10px]" style="background-blend-mode: overlay; background-color: transparent;">
            <div class="relative mb-4">
                <form action="<?= APP_URL ?>/<?= $module_path ?>/index.php?page=akun" method="POST" enctype="multipart/form-data" id="photoForm">
                    <?= csrf_field() ?>
                    <label class="block relative w-24 h-24 rounded-[2rem] overflow-hidden border-4 border-white/20 shadow-2xl group-active:scale-95 transition-all cursor-pointer group">
                        <?php if ($user_photo && $user_photo !== 'default.png'): ?>
                            <img src="<?= APP_URL ?>/uploads/users/<?= htmlspecialchars($user_photo) ?>" class="w-full h-full object-cover">
                        <?php else: ?>
                            <div class="w-full h-full bg-white text-blue-600 flex items-center justify-center text-4xl font-black">
                                <?= $user_initial ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Hover Overlay -->
                        <div class="absolute inset-0 bg-black/40 flex flex-col items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                            <i class="fas fa-camera text-white text-xl mb-1"></i>
                            <span class="text-white text-[0.55rem] font-bold uppercase tracking-widest">Ubah Foto</span>
                        </div>
                        <input type="file" name="profile_photo" accept="image/*" class="hidden" onchange="document.getElementById('photoForm').submit();">
                        <input type="hidden" name="update_photo" value="1">
                    </label>
                </form>
                <!-- Status Dot -->
                <div class="absolute bottom-0 right-0 w-6 h-6 bg-emerald-400 border-[3px] border-[#004ada] rounded-full shadow-lg"></div>
            </div>

            <div class="text-center px-4">
                <h2 class="text-xl font-black text-white tracking-tight leading-none mb-1.5">
                    <?= htmlspecialchars($user_name) ?>
                </h2>
                <p class="text-[0.65rem] font-bold text-blue-100 uppercase tracking-widest opacity-90">
                    <?= htmlspecialchars($employee['position'] ?? 'Guru Kelas') ?>
                </p>
                
                <div class="inline-flex items-center gap-2 mt-3.5 px-3.5 py-1.5 bg-white/10 backdrop-blur-md rounded-full border border-white/20">
                    <span class="text-[0.6rem] font-bold text-white uppercase tracking-widest">
                        NIY . <?= htmlspecialchars($profile_niy) ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Quick Stats Grid (Stylish) -->
        <div class="grid grid-cols-2 bg-[#002f93]/60 border-t border-white/15 relative z-10">
            <div class="p-4 text-center border-r border-white/10">
                <p class="text-[0.55rem] font-bold text-blue-200 uppercase tracking-widest mb-1 opacity-80">Hadir Bulan Ini</p>
                <div class="flex items-center justify-center gap-1">
                    <span class="text-2xl font-black text-white leading-none"><?= $total_absen ?></span>
                    <span class="text-[0.6rem] font-bold text-white/50 mt-1">hr</span>
                </div>
            </div>
            <div class="p-4 text-center">
                <p class="text-[0.55rem] font-bold text-blue-200 uppercase tracking-widest mb-1 opacity-80">Sisa Cuti</p>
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
            
            <div class="bg-white rounded-[1.25rem] p-1 shadow-[0_4px_15px_rgba(0,102,255,0.06)] border border-slate-100">
                <div class="flex items-center justify-between p-3 rounded-xl hover:bg-slate-50 transition-colors">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <i class="fas fa-bell text-sm"></i>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-slate-800">Notifikasi Push</p>
                            <p class="text-[0.6rem] font-semibold text-slate-400">Peringatan jadwal & absensi</p>
                        </div>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" id="pushToggle" class="sr-only peer" <?= $enable_journal_reminder ? 'checked' : '' ?>>
                        <div class="w-11 h-6 bg-slate-200 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600 shadow-inner"></div>
                    </label>
                </div>

                <div class="w-full h-px bg-slate-50 my-0"></div>

                <div class="flex items-center justify-between p-3 rounded-xl hover:bg-slate-50 transition-colors opacity-60">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-500 flex items-center justify-center">
                            <i class="fas fa-moon text-sm"></i>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-slate-800">Mode Gelap</p>
                            <p class="text-[0.6rem] font-semibold text-slate-400">Tema antarmuka gelap</p>
                        </div>
                    </div>
                    <span class="text-[0.55rem] font-black text-slate-400 bg-slate-100 px-2 py-0.5 rounded-lg border border-slate-200 uppercase tracking-widest leading-none">SOON</span>
                </div>
            </div>
        </div>

        <!-- Account Security -->
        <div class="space-y-3 px-1">
            <div class="flex items-center gap-2 px-1">
                <p class="text-[0.6rem] font-bold text-slate-400 uppercase tracking-widest">AKUN & KEAMANAN</p>
            </div>
            
            <div class="bg-white rounded-[1.25rem] p-1 shadow-[0_4px_15px_rgba(0,102,255,0.06)] border border-slate-100">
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

                <div class="w-full h-px bg-slate-50 my-0"></div>

                <a href="javascript:void(0)" onclick="document.getElementById('profileEditModal').classList.remove('hidden')" class="flex items-center justify-between p-3 rounded-xl hover:bg-slate-50 transition-colors">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <i class="fas fa-user-edit text-sm"></i>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-slate-800">Edit Profil</p>
                            <p class="text-[0.6rem] font-semibold text-slate-400">Sinkronkan data dengan Admin</p>
                        </div>
                    </div>
                    <i class="fas fa-chevron-right text-[0.6rem] text-slate-300 mr-2"></i>
                </a>

                <div class="w-full h-px bg-slate-50 my-0"></div>

                <a href="#" class="flex items-center justify-between p-3 rounded-xl hover:bg-slate-50 transition-colors">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                            <i class="fas fa-shield-halved text-sm"></i>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-slate-800">Privasi Data</p>
                            <p class="text-[0.6rem] font-semibold text-slate-400">Kebijakan dan info pribadi</p>
                        </div>
                    </div>
                    <i class="fas fa-chevron-right text-[0.6rem] text-slate-300 mr-2"></i>
                </a>
            </div>
        </div>

        <!-- Edit Profile Modal -->
        <div id="profileEditModal" class="fixed inset-0 hidden flex flex-col justify-end bg-black/40 backdrop-blur-sm animate-fade-in transition-all" style="z-index: 10000;">
            <div class="bg-white w-full rounded-t-[2rem] shadow-2xl flex flex-col overflow-hidden" style="max-height: 85vh;">
                <!-- Header -->
                <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-white shrink-0">
                    <h3 class="text-base font-black text-slate-800 tracking-tight">Edit Data Profil</h3>
                    <button onclick="document.getElementById('profileEditModal').classList.add('hidden')" class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 flex items-center justify-center active:scale-95 transition-transform">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <!-- Content -->
                <div class="p-6 overflow-y-auto" style="padding-bottom: calc(env(safe-area-inset-bottom, 20px) + 20px);">
                    <form action="<?= APP_URL ?>/<?= $module_path ?>/index.php?page=akun" method="POST" class="space-y-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="update_profile" value="1">
                        
                        <div>
                            <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Nama Lengkap (Sesuai KTP)</label>
                            <input type="text" name="full_name" value="<?= htmlspecialchars($employee['full_name'] ?? '') ?>" required
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                        </div>

                        <div>
                            <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Nama Lengkap Beserta Gelar</label>
                            <input type="text" name="name_with_title" value="<?= htmlspecialchars($employee['name_with_title'] ?? '') ?>" 
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                        </div>

                        <input type="hidden" name="employee_id" value="<?= htmlspecialchars($employee['employee_id'] ?? '') ?>">

                        <div>
                            <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">NIY</label>
                            <input type="text" name="niy" value="<?= htmlspecialchars($employee['niy'] ?? '') ?>" readonly
                                class="w-full px-4 py-3 bg-slate-100 border border-slate-200 rounded-xl text-sm font-semibold text-slate-500 focus:outline-none cursor-not-allowed transition-all">
                        </div>

                        <div>
                            <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">NIK (KTP)</label>
                            <input type="text" name="nik" value="<?= htmlspecialchars($employee['nik'] ?? '') ?>" 
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Jenis Kelamin</label>
                                <select name="gender" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                                    <option value="Laki-laki" <?= ($employee['gender'] ?? '') === 'Laki-laki' ? 'selected' : '' ?>>Laki-laki</option>
                                    <option value="Perempuan" <?= ($employee['gender'] ?? '') === 'Perempuan' ? 'selected' : '' ?>>Perempuan</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Status Nikah</label>
                                <select name="marital_status" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                                    <option value="Belum Menikah" <?= ($employee['marital_status'] ?? '') === 'Belum Menikah' ? 'selected' : '' ?>>Belum Menikah</option>
                                    <option value="Menikah" <?= ($employee['marital_status'] ?? '') === 'Menikah' ? 'selected' : '' ?>>Menikah</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Tempat Lahir</label>
                                <input type="text" name="birth_place" value="<?= htmlspecialchars($employee['birth_place'] ?? '') ?>" 
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                            </div>
                            <div>
                                <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Tgl Lahir</label>
                                <input type="date" name="birth_date" value="<?= htmlspecialchars($employee['birth_date'] ?? '') ?>" 
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                            </div>
                        </div>

                        <div>
                            <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Nama Ibu Kandung</label>
                            <input type="text" name="mother_name" value="<?= htmlspecialchars($employee['mother_name'] ?? '') ?>" 
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Pendidikan Terakhir</label>
                                <input type="text" name="pendidikan_terakhir" value="<?= htmlspecialchars($employee['pendidikan_terakhir'] ?? '') ?>" 
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                            </div>
                            <div>
                                <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Disabilitas</label>
                                <select name="disabilitas" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                                    <option value="Tidak" <?= ($employee['disabilitas'] ?? '') === 'Tidak' ? 'selected' : '' ?>>Tidak</option>
                                    <option value="Ya" <?= ($employee['disabilitas'] ?? '') === 'Ya' ? 'selected' : '' ?>>Ya</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">No. HP (WA) <span class="text-red-500">*</span></label>
                                <input type="text" name="phone" value="<?= htmlspecialchars($employee['phone'] ?? '') ?>" required
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                            </div>
                            <div>
                                <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Email <span class="text-red-500">*</span></label>
                                <input type="email" name="email" value="<?= htmlspecialchars($employee['email'] ?? '') ?>" required
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                            </div>
                        </div>

                        <div class="pt-2">
                            <h4 class="text-xs font-bold text-slate-800 mb-3 border-b border-slate-100 pb-2">Alamat Sesuai KTP</h4>
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Kota / Kabupaten</label>
                                    <input type="text" name="ktp_regency" id="ktp_regency" value="<?= htmlspecialchars($employee['ktp_regency'] ?? '') ?>" 
                                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Kecamatan</label>
                                        <input type="text" name="ktp_district" id="ktp_district" value="<?= htmlspecialchars($employee['ktp_district'] ?? '') ?>" 
                                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                                    </div>
                                    <div>
                                        <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Desa / Kelurahan</label>
                                        <input type="text" name="ktp_village" id="ktp_village" value="<?= htmlspecialchars($employee['ktp_village'] ?? '') ?>" 
                                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Jalan / Detail Alamat</label>
                                    <textarea name="ktp_address" id="ktp_address" rows="2"
                                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all"><?= htmlspecialchars($employee['ktp_address'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2">
                            <div class="flex justify-between items-center mb-3 border-b border-slate-100 pb-2">
                                <h4 class="text-xs font-bold text-slate-800">Alamat Domisili Saat Ini</h4>
                                <label class="flex items-center gap-2 cursor-pointer group">
                                    <input type="checkbox" id="sameAsKtp" class="w-4 h-4 text-blue-600 rounded border-slate-300 focus:ring-blue-500 transition-all">
                                    <span class="text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest group-hover:text-blue-600 transition-colors">Sama dengan KTP</span>
                                </label>
                            </div>
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Kota / Kabupaten</label>
                                    <input type="text" name="current_regency" id="current_regency" value="<?= htmlspecialchars($employee['current_regency'] ?? '') ?>" 
                                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Kecamatan</label>
                                        <input type="text" name="current_district" id="current_district" value="<?= htmlspecialchars($employee['current_district'] ?? '') ?>" 
                                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                                    </div>
                                    <div>
                                        <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Desa / Kelurahan</label>
                                        <input type="text" name="current_village" id="current_village" value="<?= htmlspecialchars($employee['current_village'] ?? '') ?>" 
                                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-[0.65rem] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Jalan / Detail Alamat</label>
                                    <textarea name="current_address" id="current_address" rows="2"
                                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all"><?= htmlspecialchars($employee['current_address'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="w-full py-4 mt-2 bg-blue-600 text-white rounded-xl font-bold uppercase tracking-widest text-[0.75rem] shadow-lg shadow-blue-500/30 active:scale-[0.98] transition-transform">
                            Simpan Perubahan
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Logout Button -->
        <div class="pt-3 px-1">
            <button onclick="confirmLogout()" class="w-full py-4 bg-red-50 text-red-600 rounded-2xl border border-red-100 font-bold uppercase tracking-widest text-[0.75rem] flex items-center justify-center gap-2 active:scale-[0.98] transition-transform btn-press relative overflow-hidden">
                <i class="fas fa-power-off text-sm opacity-80"></i>
                <span>Keluar Sesi <?= ucfirst($module_path) ?></span>
            </button>
            <p class="text-center text-[0.55rem] font-bold text-slate-300 uppercase tracking-widest mt-6">
                SIMS Version 3.0.4<br>BINA INSAN PALU
            </p>
        </div>

    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const editModal = document.getElementById('profileEditModal');
        if (editModal) {
            document.body.appendChild(editModal);
        }
    });

    function confirmLogout() {
        if (typeof ConfirmModal !== 'undefined') {
            ConfirmModal.show({
                title: 'Akhiri Sesi?',
                message: 'Anda akan keluar dari aplikasi <?= ucfirst($module_path) ?> SIMS. Perubahan yang belum disimpan mungkin akan hilang.',
                confirmText: 'Keluar Sekarang',
                type: 'logout',
                callback(ok) {
                    if (ok) {
                        Loading.show('Mengakhiri sesi...');
                        setTimeout(() => {
                            window.location.href = '<?= APP_URL ?>/logout.php';
                        }, 500);
                    }
                }
            });
        } else {
            if (confirm('Yakin ingin mengakhiri sesi?')) {
                window.location.href = '<?= APP_URL ?>/logout.php';
            }
        }
    }

    // Web Push Notification Logic
    document.addEventListener('DOMContentLoaded', () => {
        const pushToggle = document.getElementById('pushToggle');
        
        // Cek dukungan push
        if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
            pushToggle.disabled = true;
            return;
        }

        // Cek status saat ini
        let isBrowserSubscribed = false;
        navigator.serviceWorker.ready.then(reg => {
            reg.pushManager.getSubscription().then(sub => {
                isBrowserSubscribed = (sub !== null);
                // Jika browser disubscribe tetapi toggle mati (atau sebaliknya), kita harus sinkron.
                // Tapi untuk UX, kita anggap UI state (checked/unchecked) mengikuti DB yang sudah di render di HTML,
                // dan toggle ini mengatur DB sekaligus browser subscription.
            });
        });

        // Valid VAPID public key
        <?php
        $push_keys = @include dirname(__DIR__, 2) . '/config/push_keys.php';
        $vapid_public = $push_keys['publicKey'] ?? '';
        ?>
        const applicationServerPublicKey = '<?= $vapid_public ?>';

        pushToggle.addEventListener('change', async (e) => {
            const isChecked = e.target.checked;
            pushToggle.disabled = true; // disable sementara saat proses

            try {
                const reg = await navigator.serviceWorker.ready;
                
                if (isChecked) {
                    // Minta izin
                    const permission = await Notification.requestPermission();
                    if (permission !== 'granted') {
                        throw new Error('Izin notifikasi ditolak.');
                    }
                    
                    // Subscribe
                    const sub = await reg.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlB64ToUint8Array(applicationServerPublicKey)
                    });
                    
                    // Kirim ke server untuk menyimpan subscription
                    await fetch('<?= APP_URL ?>/api/push_subscribe.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify(sub)
                    });
                    
                    // Simpan preferensi pengguna ke database
                    await fetch('<?= APP_URL ?>/api/toggle_push_reminder.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ enable: true })
                    });
                    
                    if (typeof Notify !== 'undefined') Notify.show({ type: 'success', title: 'Berhasil', message: 'Notifikasi berhasil diaktifkan' });
                } else {
                    // Unsubscribe dari browser
                    const sub = await reg.pushManager.getSubscription();
                    if (sub) {
                        await sub.unsubscribe();
                    }
                    
                    // Simpan preferensi pengguna ke database
                    await fetch('<?= APP_URL ?>/api/toggle_push_reminder.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ enable: false })
                    });
                    
                    if (typeof Notify !== 'undefined') Notify.show({ type: 'success', title: 'Berhasil', message: 'Notifikasi dimatikan' });
                }
            } catch (err) {
                console.error('Push error:', err);
                pushToggle.checked = !isChecked; // Revert
                if (typeof Notify !== 'undefined') Notify.show({ type: 'error', title: 'Gagal', message: err.message });
            } finally {
                pushToggle.disabled = false;
            }
        });
        
        // Helper function
        function urlB64ToUint8Array(base64String) {
            const padding = '='.repeat((4 - base64String.length % 4) % 4);
            const base64 = (base64String + padding)
                .replace(/\-/g, '+')
                .replace(/_/g, '/');
            const rawData = window.atob(base64);
            const outputArray = new Uint8Array(rawData.length);
            for (let i = 0; i < rawData.length; ++i) {
                outputArray[i] = rawData.charCodeAt(i);
            }
            return outputArray;
        }
        // Sama dengan KTP Checkbox Logic
        const sameAsKtp = document.getElementById('sameAsKtp');
        const ktpFields = ['regency', 'district', 'village', 'address'];
        
        if(sameAsKtp) {
            sameAsKtp.addEventListener('change', function() {
                if(this.checked) {
                    ktpFields.forEach(field => {
                        const current = document.getElementById('current_' + field);
                        const ktp = document.getElementById('ktp_' + field);
                        if(current && ktp) {
                            current.value = ktp.value;
                            current.setAttribute('readonly', true);
                            current.classList.add('bg-slate-100', 'text-slate-500', 'cursor-not-allowed');
                        }
                    });
                } else {
                    ktpFields.forEach(field => {
                        const current = document.getElementById('current_' + field);
                        if(current) {
                            current.value = '';
                            current.removeAttribute('readonly');
                            current.classList.remove('bg-slate-100', 'text-slate-500', 'cursor-not-allowed');
                        }
                    });
                }
            });

            // Update current fields if KTP fields are modified while checkbox is checked
            ktpFields.forEach(field => {
                const ktp = document.getElementById('ktp_' + field);
                if(ktp) {
                    ktp.addEventListener('input', function() {
                        if(sameAsKtp.checked) {
                            const current = document.getElementById('current_' + field);
                            if(current) current.value = this.value;
                        }
                    });
                }
            });
        }
    });
</script>
