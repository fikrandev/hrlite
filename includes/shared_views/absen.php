<?php
/**
 * Absen View - Guru
 * Attendance check-in/check-out with geolocation
 */

// Get today's attendance
$today_attendance = null;
if ($employee) {
    $stmt = $pdo->prepare("SELECT * FROM attendance_records 
        WHERE employee_id = ? AND attendance_date = CURDATE()");
    $stmt->execute([$employee['id']]);
    $today_attendance = $stmt->fetch();
}

$has_checked_in = $today_attendance && !empty($today_attendance['check_in_time']);
$has_checked_out = $today_attendance && !empty($today_attendance['check_out_time']);

// Get attendance history (last 7 days)
$history = [];
if ($employee) {
    $stmt = $pdo->prepare("SELECT * FROM attendance_records 
        WHERE employee_id = ? 
        ORDER BY attendance_date DESC 
        LIMIT 7");
    $stmt->execute([$employee['id']]);
    $history = $stmt->fetchAll();
}

// Resolve target location for today's attendance validation.
$attendance_target = [
    'source' => 'global',
    'office_name' => (string) get_setting('school_name', 'Sekolah'),
    'latitude' => (float) get_setting('school_lat', '-0.9169'),
    'longitude' => (float) get_setting('school_lng', '119.8437'),
    'radius' => (int) get_setting('attendance_radius', '100')
];
if ($employee) {
    $attendance_target = get_attendance_target_location((int) $employee['id'], date('Y-m-d'));
}

$target_source_label = ($attendance_target['source'] ?? 'global') === 'schedule'
    ? 'Jadwal Hari Ini'
    : 'Lokasi Default';
?>

<!-- Elite Clock Widget -->
<div class="mobile-container pt-4 animate-slide-up">
    <div class="card-m3 text-center !pb-8">
        <div class="mb-6">
            <p class="text-label mb-2" id="clock-date">Memuat...</p>
            <div class="text-[3rem] font-bold text-slate-800 tracking-tighter leading-none" id="clock-time">--:--:--</div>
            <p class="text-[0.55rem] font-semibold text-slate-400 uppercase tracking-widest mt-2 opacity-40">Realtime UTC+8</p>
        </div>

        <!-- Tonal Status Badges -->
        <div class="flex gap-3 mb-6">
            <div class="flex-1 p-3 rounded-2xl border transition-all duration-500 <?= $has_checked_in ? 'bg-blue-50 border-blue-100 text-blue-600' : 'bg-gray-50 border-gray-100 text-gray-400' ?>">
                <p class="text-[0.5rem] font-bold uppercase tracking-widest mb-1 opacity-60">Check In</p>
                <p class="text-sm font-bold tracking-tight"><?= $has_checked_in ? date('H:i', strtotime($today_attendance['check_in_time'])) : '--:--' ?></p>
            </div>
            <div class="flex-1 p-3 rounded-2xl border transition-all duration-500 <?= $has_checked_out ? 'bg-emerald-50 border-emerald-100 text-emerald-600' : 'bg-gray-50 border-gray-100 text-gray-400' ?>">
                <p class="text-[0.5rem] font-bold uppercase tracking-widest mb-1 opacity-60">Check Out</p>
                <p class="text-sm font-bold tracking-tight"><?= $has_checked_out ? date('H:i', strtotime($today_attendance['check_out_time'])) : '--:--' ?></p>
            </div>
        </div>

        <!-- Premium Action Button -->
        <?php if (!$has_checked_in): ?>
            <button type="button" class="btn-premium w-full !py-4" onclick="handleCheckIn()">
                <i class="fas fa-fingerprint text-lg"></i>
                Check In Sekarang
            </button>
        <?php elseif (!$has_checked_out): ?>
            <button type="button" class="btn-premium w-full !py-4" onclick="handleCheckOut()" style="background:linear-gradient(135deg, var(--guru-accent-emerald), #34d399); box-shadow:0 14px 25px -14px rgba(16,185,129,0.55);">
                <i class="fas fa-arrow-right-from-bracket text-lg"></i>
                Check Out Sekarang
            </button>
        <?php else: ?>
            <div class="py-4 animate-fade-in">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-emerald-50 flex items-center justify-center mb-4 text-emerald-600 border border-emerald-100 shadow-sm">
                    <i class="fas fa-circle-check text-2xl"></i>
                </div>
                <p class="text-slate-800 font-black text-xs uppercase tracking-widest">Presensi Selesai</p>
                <p class="text-slate-400 text-[0.6rem] font-bold mt-1 opacity-50 uppercase tracking-widest">Selamat Beristirahat, Broku!</p>
            </div>
        <?php endif; ?>
    </div>
</div>






<!-- Precision Location Info (Tonal Card) -->
<div id="location-info" class="card-m3 card-m3-tonal !p-4 !mb-6 hidden animate-fade-in-up">
    <div class="flex items-center gap-4">
        <div id="radius-icon-bg" class="w-12 h-12 rounded-2xl bg-white/50 flex items-center justify-center flex-shrink-0 text-blue-700 transition-colors duration-500">
            <i id="radius-icon" class="fas fa-location-crosshairs text-lg"></i>
        </div>
        <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between mb-0.5">
                <p class="text-[0.6rem] font-black uppercase tracking-widest opacity-60">Status Lokasi Preview</p>
                <span id="radius-badge" class="text-[0.55rem] font-black px-2 py-0.5 rounded-md uppercase">Checking...</span>
            </div>
            <p class="text-sm font-black text-slate-800" id="distance-text">Menghitung jarak...</p>
            <p class="text-[0.55rem] font-bold text-slate-400 mt-0.5" id="location-text">Memuat koordinat GPS...</p>
        </div>
    </div>
</div>

<!-- History Header -->
<div class="flex items-center justify-between mt-8 mb-4 px-2 animate-fade-in-up stagger-1">
    <h3 class="text-xs font-black text-slate-800 uppercase tracking-widest">Riwayat Presensi</h3>
    <span class="soft-chip" style="background:var(--guru-accent-violet-soft); color:var(--guru-accent-violet);">7 Hari Terakhir</span>
</div>

<!-- History List (Material 3 List) -->
<div class="space-y-2 animate-fade-in-up stagger-1">
    <?php if (empty($history)): ?>
        <div class="card-m3 text-center py-10 opacity-60">
            <i class="fas fa-calendar-xmark text-slate-200 text-3xl mb-3"></i>
            <p class="text-[0.6rem] font-black text-slate-400 uppercase">Belum ada data</p>
        </div>
    <?php else: ?>
        <?php foreach ($history as $h):
            $status = $h['status'];
            $status_class = 'primary';
            if ($status === 'Terlambat') $status_class = 'warning';
            elseif (in_array($status, ['Alpha', 'Izin', 'Sakit'])) $status_class = 'error';
        ?>
            <div class="card-m3 !p-3 !mb-0 flex items-center gap-4">
                <div class="w-12 h-12 rounded-2xl bg-slate-50 flex flex-col items-center justify-center flex-shrink-0">
                    <span class="text-[0.5rem] font-black text-slate-400 uppercase"><?= date('D', strtotime($h['attendance_date'])) ?></span>
                    <span class="text-sm font-black text-slate-800 mt-[-2px]"><?= date('d', strtotime($h['attendance_date'])) ?></span>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-[0.65rem] font-black text-slate-800 uppercase tracking-tight"><?= date('M Y', strtotime($h['attendance_date'])) ?></p>
                    <div class="flex items-center gap-2 mt-0.5 text-[0.6rem] font-bold text-slate-400">
                        <span class="<?= $h['check_in_time'] ? 'text-blue-600' : '' ?>">
                            IN: <?= $h['check_in_time'] ? date('H:i', strtotime($h['check_in_time'])) : '--:--' ?>
                        </span>
                        <span class="opacity-20">•</span>
                        <span class="<?= $h['check_out_time'] ? 'text-emerald-600' : '' ?>">
                            OUT: <?= $h['check_out_time'] ? date('H:i', strtotime($h['check_out_time'])) : '--:--' ?>
                        </span>
                    </div>
                </div>
                <span class="badge-m3 <?= $status_class === 'primary' ? 'primary' : ($status_class === 'warning' ? 'bg-orange-50 text-orange-600' : 'error') ?> text-[0.5rem]">
                    <?= $status ?>
                </span>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>



<script>
    const SCHOOL_LOC = <?= json_encode([
        'lat' => (float) ($attendance_target['latitude'] ?? 0),
        'lng' => (float) ($attendance_target['longitude'] ?? 0),
        'radius' => (int) ($attendance_target['radius'] ?? 100),
        'office_name' => (string) ($attendance_target['office_name'] ?? 'Lokasi Absen'),
        'source_label' => $target_source_label
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

    let userLocation = null;

    // Clear any existing watch from previous SPA navigations
    if (window.activeLocationWatch) {
        navigator.geolocation.clearWatch(window.activeLocationWatch);
        window.activeLocationWatch = null;
    }

    function startRealtimeLocation() {
        const infoCard = document.getElementById('location-info');
        const distText = document.getElementById('distance-text');
        const locText = document.getElementById('location-text');
        const badge = document.getElementById('radius-badge');
        const iconBg = document.getElementById('radius-icon-bg');
        const icon = document.getElementById('radius-icon');

        if (!navigator.geolocation) {
            infoCard.classList.remove('hidden');
            locText.textContent = "Geolocation tidak didukung browser ini.";
            return;
        }

        infoCard.classList.remove('hidden');
        locText.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Mendapatkan sinyal GPS paling akurat...';

        window.activeLocationWatch = navigator.geolocation.watchPosition(
            (position) => {
                userLocation = {
                    latitude: position.coords.latitude,
                    longitude: position.coords.longitude,
                    accuracy: position.coords.accuracy
                };

                const distance = GeoLocation.calculateDistance(
                    userLocation.latitude, userLocation.longitude,
                    SCHOOL_LOC.lat, SCHOOL_LOC.lng
                );

                if (distance <= SCHOOL_LOC.radius) {
                    distText.innerHTML = `<span class="text-blue-600">${distance.toFixed(1)}m</span> dari ${SCHOOL_LOC.office_name}`;
                    badge.innerHTML = `<i class="fas fa-satellite-dish animate-pulse mr-1"></i>Dalam Radius`;
                    badge.className = 'text-[0.55rem] font-black px-2 py-0.5 rounded-md uppercase bg-blue-100 text-blue-700 flex items-center';
                    iconBg.className = 'w-12 h-12 rounded-2xl bg-blue-100 flex items-center justify-center flex-shrink-0 text-blue-600 transition-colors duration-500';
                    icon.className = 'fas fa-check-circle text-lg';
                } else {
                    distText.innerHTML = `<span class="text-rose-600">${distance.toFixed(1)}m</span> dari ${SCHOOL_LOC.office_name}`;
                    badge.innerHTML = `<i class="fas fa-satellite-dish animate-pulse mr-1"></i>Luar Area`;
                    badge.className = 'text-[0.55rem] font-black px-2 py-0.5 rounded-md uppercase bg-rose-100 text-rose-700 flex items-center';
                    iconBg.className = 'w-12 h-12 rounded-2xl bg-rose-100 flex items-center justify-center flex-shrink-0 text-rose-600 transition-colors duration-500';
                    icon.className = 'fas fa-circle-exclamation text-lg';
                }

                locText.textContent = `${userLocation.latitude.toFixed(6)}, ${userLocation.longitude.toFixed(6)} | Akurasi: ±${Math.round(position.coords.accuracy)}m`;
            },
            (error) => {
                console.error("GPS Error:", error);
                locText.textContent = `Gagal melacak GPS (${error.message}). Pastikan izin lokasi aktif.`;
                badge.innerHTML = 'Gagal';
                badge.className = 'text-[0.55rem] font-black px-2 py-0.5 rounded-md uppercase bg-gray-100 text-gray-500 flex items-center';
            },
            {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 0 // Do not use cached positions
            }
        );
    }

    // Call immediately (works with both full reload and SPA)
    startRealtimeLocation();

    // The check-in and check-out logic will now use the realtime userLocation
    // instead of calling getCurrentPosition which can be slow and inaccurate.
    async function handleCheckIn() {
        if (!userLocation) {
            Toast.show('Sedang melacak lokasi Anda. Mohon tunggu sinyal GPS stabil...', 'warning');
            return;
        }
        if (userLocation.accuracy > 100) { // arbitrary threshold to ensure it's not wildly inaccurate
            const confirm = await ConfirmModal.show({
                title: 'Akurasi Rendah',
                message: `Sinyal GPS Anda saat ini kurang akurat (±${Math.round(userLocation.accuracy)}m). Tetap lanjutkan absen?`,
                confirmText: 'Tetap Absen',
                type: 'warning'
            });
            if (!confirm) return;
        }

        try {
            await AttendanceAPI.checkIn(userLocation.latitude, userLocation.longitude);
            // using SPA reload
            const pageUrl = '<?= APP_URL ?>/<?= $module_path ?>?page=absen';
            if (typeof window.navigateTo === 'function') {
                window.navigateTo(pageUrl, false);
            } else {
                setTimeout(() => window.location.reload(), 1000);
            }
        } catch (error) {
            // Error is handled by API
        }
    }

    async function handleCheckOut() {
        if (!userLocation) {
            Toast.show('Sedang melacak lokasi Anda. Mohon tunggu sinyal GPS stabil...', 'warning');
            return;
        }
        if (userLocation.accuracy > 100) {
            const confirm = await ConfirmModal.show({
                title: 'Akurasi Rendah',
                message: `Sinyal GPS Anda saat ini kurang akurat (±${Math.round(userLocation.accuracy)}m). Tetap lanjutkan absen?`,
                confirmText: 'Tetap Absen',
                type: 'warning'
            });
            if (!confirm) return;
        }

        try {
            await AttendanceAPI.checkOut(userLocation.latitude, userLocation.longitude);
            // using SPA reload
            const pageUrl = '<?= APP_URL ?>/<?= $module_path ?>?page=absen';
            if (typeof window.navigateTo === 'function') {
                window.navigateTo(pageUrl, false);
            } else {
                setTimeout(() => window.location.reload(), 1000);
            }
        } catch (error) {
            // Error is handled by API
        }
    }
</script>

