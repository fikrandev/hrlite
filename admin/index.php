<?php
$page_title = 'Dashboard Admin';
$active_menu = 'dashboard';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('dashboard', 'view');

$employee_scope = build_employee_scope_sql('employment_unit');
$student_scope = build_student_scope_sql('jenjang');

// --- STATISTIK PEGAWAI ---
// Total Aktif/Nonaktif
$stmt = $pdo->prepare("SELECT 
    COUNT(CASE WHEN status = 'Aktif' THEN 1 END) as aktif,
    COUNT(CASE WHEN status = 'Nonaktif' THEN 1 END) as nonaktif
    FROM employees
    WHERE 1 = 1" . $employee_scope['sql']);
$stmt->execute($employee_scope['params']);
$emp_stats = $stmt->fetch() ?: ['aktif' => 0, 'nonaktif' => 0];

// Pegawai per Unit & Gender
$stmt = $pdo->prepare("SELECT 
    employment_unit,
    COUNT(CASE WHEN gender = 'Laki-laki' THEN 1 END) as laki,
    COUNT(CASE WHEN gender = 'Perempuan' THEN 1 END) as perempuan,
    COUNT(*) as total
    FROM employees 
    WHERE status = 'Aktif'" . $employee_scope['sql'] . "
    GROUP BY employment_unit");
$stmt->execute($employee_scope['params']);
$emp_by_unit = $stmt->fetchAll(PDO::FETCH_ASSOC);


// --- STATISTIK SISWA ---
// Total Aktif/Nonaktif
$stmt = $pdo->prepare("SELECT 
    COUNT(CASE WHEN status = 'Aktif' THEN 1 END) as aktif,
    COUNT(CASE WHEN status = 'Nonaktif' THEN 1 END) as nonaktif
    FROM students
    WHERE 1 = 1" . $student_scope['sql']);
$stmt->execute($student_scope['params']);
$stu_stats = $stmt->fetch() ?: ['aktif' => 0, 'nonaktif' => 0];

// Helper to calculate age from birthdate
// MySQL TIMESTAMPDIFF(YEAR, tgl_lahir, CURDATE()) might be more efficient but let's do robust logic
$sql_siswa = "SELECT 
    jenjang,
    kelas,
    jenis_kelamin,
    TIMESTAMPDIFF(YEAR, tgl_lahir, CURDATE()) as umur
    FROM students 
    WHERE status = 'Aktif'" . $student_scope['sql']; // Count only active students for detailed breakdown
$stmt = $pdo->prepare($sql_siswa);
$stmt->execute($student_scope['params']);
$raw_students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Process Student Data in PHP to handle groupings flexibly
$stats_siswa = [
    'PAUD' => ['L' => 0, 'P' => 0, 'total' => 0, 'ages' => [], 'kelas' => []], 
    'SD'   => ['L' => 0, 'P' => 0, 'total' => 0, 'ages' => [], 'kelas' => []],
    'SMP'  => ['L' => 0, 'P' => 0, 'total' => 0, 'ages' => [], 'kelas' => []],
    'SMA'  => ['L' => 0, 'P' => 0, 'total' => 0, 'ages' => [], 'kelas' => []]
];

foreach ($raw_students as $s) {
        $j = strtoupper($s['jenjang'] ?? '');
    
    // Normalize Jenjang
    $group = '';
    if (in_array($j, ['KB', 'TK', 'PAUD'])) $group = 'PAUD';
    elseif ($j == 'SD') $group = 'SD';
    elseif ($j == 'SMP') $group = 'SMP';
    elseif ($j == 'SMA' || $j == 'SMK') $group = 'SMA';
    
    if ($group) {
        // Gender (Robust check: first letter L, case-insensitive)
        $gender_norm = strtoupper(substr($s['jenis_kelamin'] ?? '', 0, 1));
        if ($gender_norm == 'L') $stats_siswa[$group]['L']++;
        else $stats_siswa[$group]['P']++;
        
        $stats_siswa[$group]['total']++;
        
        // Age
        if ($s['umur'] !== null) $stats_siswa[$group]['ages'][] = $s['umur'];
        
        // Kelas Breakdown
        $k = $s['kelas'] ?: 'Tanpa Kelas';
        if (!isset($stats_siswa[$group]['kelas'][$k])) {
            $stats_siswa[$group]['kelas'][$k] = ['L' => 0, 'P' => 0, 'total' => 0];
        }
        if ($gender_norm == 'L') $stats_siswa[$group]['kelas'][$k]['L']++;
        else $stats_siswa[$group]['kelas'][$k]['P']++;
        $stats_siswa[$group]['kelas'][$k]['total']++;
    }
}

// Calculate Average Ages
foreach ($stats_siswa as $level => &$data) {
    $data['avg_age'] = count($data['ages']) > 0 ? round(array_sum($data['ages']) / count($data['ages']), 1) : 0;
    // Sort classes naturally
    ksort($data['kelas'], SORT_NATURAL);
}
unset($data);

// --- CHART DATA PREPARATION ---
$start_year = 2015;
$current_year = date('Y');
$years = range($start_year, $current_year);

// Initialize Data Structures
$chart_years = array_map('strval', $years);

// 1. Student Growth (by Year & Jenjang)
// Jenjang: PAUD, SD, SMP, SMA
$student_growth = [
    'PAUD' => array_fill_keys($chart_years, 0),
    'SD'   => array_fill_keys($chart_years, 0),
    'SMP'  => array_fill_keys($chart_years, 0),
    'SMA'  => array_fill_keys($chart_years, 0)
];

// Fetch all students logic for charts
// We assume 'tahun_ajaran' format like "2020/2021" or "202021" or "2020". We extract the first 4 digits.
// If 'tahun_ajaran' is empty, we might skip or put in unknown. Here we filter > 2015.
$stmt = $pdo->prepare("SELECT jenjang, tahun_ajaran FROM students WHERE 1 = 1" . $student_scope['sql']);
$stmt->execute($student_scope['params']);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $y_str = substr(preg_replace('/[^0-9]/', '', $row['tahun_ajaran'] ?? ''), 0, 4);
    $year = (int)$y_str;
    
    // Normalize Jenjang
    $j = strtoupper($row['jenjang'] ?? '');
    $cat = '';
    if (in_array($j, ['KB', 'TK', 'PAUD'])) $cat = 'PAUD';
    elseif ($j == 'SD') $cat = 'SD';
    elseif ($j == 'SMP') $cat = 'SMP';
    elseif (in_array($j, ['SMA', 'SMK', 'MA'])) $cat = 'SMA';

    if ($cat && $year >= $start_year && $year <= $current_year) {
        $student_growth[$cat][(string)$year]++;
    }
}

// 2. Employee Growth (by Year & Unit)
// Units: KB-TK (PAUD), SD, SMP, SMA, Pondok (Yayasan?), Yayasan
// Mapping User Request:
// PAUD -> KB-TK
// SD -> SD
// SMP -> SMP
// SMA -> SMA
// Staff -> Tendik / Non-Guru? Or Unit 'Karyawan'? 
// Let's look at `employment_unit` values.
// User requested: PAUD, SD, SMP, SMA, Staff, Yayasan.
// We need to map database values to these categories.
$emp_growth = [
    'PAUD'    => array_fill_keys($chart_years, 0),
    'SD'      => array_fill_keys($chart_years, 0),
    'SMP'     => array_fill_keys($chart_years, 0),
    'SMA'     => array_fill_keys($chart_years, 0),
    'Staff'   => array_fill_keys($chart_years, 0), // Assuming 'Karyawan' or similar
    'Yayasan' => array_fill_keys($chart_years, 0)
];

$stmt = $pdo->prepare("SELECT employment_unit, hired_date, position, employment_type FROM employees WHERE 1 = 1" . $employee_scope['sql']);
$stmt->execute($employee_scope['params']);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    if (empty($row['hired_date'])) continue;
    $year = (int)date('Y', strtotime($row['hired_date']));
    
    if ($year >= $start_year && $year <= $current_year) {
        $unit = strtoupper($row['employment_unit'] ?? '');
        $pos  = strtoupper($row['position'] ?? '');
        $type = strtoupper($row['employment_type'] ?? '');
        
        $target = '';
        
        // Logic to determine category
        if (strpos($unit, 'KB') !== false || strpos($unit, 'TK') !== false || strpos($unit, 'PAUD') !== false) {
            $target = 'PAUD';
        } elseif ($unit == 'SD') {
            $target = 'SD';
        } elseif ($unit == 'SMP') {
            $target = 'SMP';
        } elseif ($unit == 'SMA' || $unit == 'SMK') {
            $target = 'SMA';
        } elseif ($unit == 'YAYASAN' || strpos($unit, 'PONDOK') !== false) {
            $target = 'Yayasan';
        } else {
            // Fallback or explicit Staff check
            // If position implies Staff/Tendik
            if (strpos($pos, 'GURU') === false && strpos($type, 'GURU') === false) {
                 $target = 'Staff';
            } else {
                 // Default to unit if it's a teacher but unit mismatch? 
                 // Let's assume 'Staff' captures remaining non-teaching or specific unit 'Kantor'/'Staff'
                 $target = 'Staff'; 
            }
        }

        if (isset($emp_growth[$target])) {
            $emp_growth[$target][(string)$year]++;
        }
    }
}

// Convert arrays to simple indexed arrays for JSON
$json_years = json_encode(array_values($chart_years));
$json_stu = [];
foreach ($student_growth as $k => $v) $json_stu[$k] = array_values($v);
$json_emp = [];
foreach ($emp_growth as $k => $v) $json_emp[$k] = array_values($v);

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="mb-8">
    <h1 class="text-2xl font-bold text-gray-800">Dashboard Statistik</h1>
    <p class="text-gray-500">Ringkasan data siswa dan pegawai terkini sekolah.</p>
</div>

<!-- Quick Stats Cards (Pegawai) -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
    <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-100 flex items-center space-x-4">
        <div class="w-12 h-12 bg-blue-100 text-blue-500 rounded-2xl flex items-center justify-center text-xl">
            <i class="fas fa-users"></i>
        </div>
        <div>
            <p class="text-sm text-gray-500 font-medium">Total Seluruh Pegawai</p>
            <h3 class="text-2xl font-bold text-gray-800"><?= $emp_stats['aktif'] + $emp_stats['nonaktif'] ?></h3>
        </div>
    </div>
    <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-100 flex items-center space-x-4">
        <div class="w-12 h-12 bg-emerald-100 text-emerald-500 rounded-2xl flex items-center justify-center text-xl">
            <i class="fas fa-user-check"></i>
        </div>
        <div>
            <p class="text-sm text-gray-500 font-medium">Pegawai Aktif</p>
            <h3 class="text-2xl font-bold text-gray-800"><?= $emp_stats['aktif'] ?></h3>
        </div>
    </div>
    <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-100 flex items-center space-x-4">
        <div class="w-12 h-12 bg-gray-100 text-gray-500 rounded-2xl flex items-center justify-center text-xl">
            <i class="fas fa-user-slash"></i>
        </div>
        <div>
            <p class="text-sm text-gray-500 font-medium">Pegawai Nonaktif</p>
            <h3 class="text-2xl font-bold text-gray-800"><?= $emp_stats['nonaktif'] ?></h3>
        </div>
    </div>
</div>

<!-- Statistik Siswa Per Jenjang -->
<div class="mb-8">
    <h2 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
        <i class="fas fa-graduation-cap text-blue-500 mr-3"></i> Statistik Siswa
    </h2>

    <!-- Student Status Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
        <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-100 flex items-center space-x-4">
            <div class="w-12 h-12 bg-purple-100 text-purple-500 rounded-2xl flex items-center justify-center text-xl">
                <i class="fas fa-users-viewfinder"></i>
            </div>
            <div>
                <p class="text-sm text-gray-500 font-medium">Total Seluruh Siswa</p>
                <h3 class="text-2xl font-bold text-gray-800"><?= $stu_stats['aktif'] + $stu_stats['nonaktif'] ?></h3>
            </div>
        </div>
        <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-100 flex items-center space-x-4">
            <div class="w-12 h-12 bg-emerald-100 text-emerald-500 rounded-2xl flex items-center justify-center text-xl">
                <i class="fas fa-circle-check"></i>
            </div>
            <div>
                <p class="text-sm text-gray-500 font-medium">Siswa Aktif</p>
                <h3 class="text-2xl font-bold text-gray-800"><?= $stu_stats['aktif'] ?></h3>
            </div>
        </div>
        <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-100 flex items-center space-x-4">
            <div class="w-12 h-12 bg-gray-100 text-gray-500 rounded-2xl flex items-center justify-center text-xl">
                <i class="fas fa-circle-xmark"></i>
            </div>
            <div>
                <p class="text-sm text-gray-500 font-medium">Siswa Tidak Aktif</p>
                <h3 class="text-2xl font-bold text-gray-800"><?= $stu_stats['nonaktif'] ?></h3>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-4 gap-6">
        <?php 
        $colors = [
            'PAUD' => 'orange',
            'SD' => 'red', 
            'SMP' => 'blue',
            'SMA' => 'emerald'
        ];
        foreach ($stats_siswa as $level => $data): 
            $c = $colors[$level];
        ?>
        <div class="bg-white rounded-[2rem] shadow-sm border border-gray-100 overflow-hidden flex flex-col h-full">
            <div class="p-6 bg-<?= $c ?>-50/50 border-b border-<?= $c ?>-100">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <h3 class="text-lg font-black text-gray-800"><?= $level ?></h3>
                        <p class="text-xs font-semibold text-<?= $c ?>-600 uppercase tracking-wider">Jenjang Pendidikan</p>
                    </div>
                    <div class="px-3 py-1 bg-white text-<?= $c ?>-600 rounded-lg text-xs font-bold shadow-sm border border-<?= $c ?>-100">
                        <?= $data['total'] ?> Siswa
                    </div>
                </div>
                
                <div class="flex items-center justify-between text-sm">
                    <div class="text-center flex-1 border-r border-<?= $c ?>-200">
                        <span class="block text-gray-400 text-[10px] font-bold uppercase">Rata-rata Umur</span>
                        <span class="block font-black text-gray-800 text-lg"><?= $data['avg_age'] ?> <span class="text-xs font-normal text-gray-400">th</span></span>
                    </div>
                    <div class="text-center flex-1">
                        <span class="block text-gray-400 text-[10px] font-bold uppercase">L / P</span>
                        <div class="font-bold text-gray-600">
                            <span class="text-blue-600"><?= $data['L'] ?></span> / <span class="text-pink-500"><?= $data['P'] ?></span>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="p-0 flex-1 overflow-hidden flex flex-col">
                <div class="px-5 py-3 bg-gray-50 border-b border-gray-100 text-[10px] font-bold text-gray-400 uppercase tracking-widest">
                    Detail Per Kelas
                </div>
                <div class="overflow-y-auto max-h-60" style="scrollbar-width: thin;">
                    <table class="w-full text-sm text-left">
                        <thead class="sticky top-0 bg-white shadow-sm z-10 text-[10px] uppercase text-gray-400">
                            <tr>
                                <th class="px-5 py-2 font-semibold">Kelas</th>
                                <th class="px-2 py-2 font-semibold text-center text-blue-500"><i class="fas fa-mars"></i></th>
                                <th class="px-2 py-2 font-semibold text-center text-pink-500"><i class="fas fa-venus"></i></th>
                                <th class="px-5 py-2 font-semibold text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <?php if(empty($data['kelas'])): ?>
                                <tr><td colspan="4" class="px-5 py-4 text-center text-gray-400 text-xs italic">Belum ada data kelas</td></tr>
                            <?php else: ?>
                                <?php foreach ($data['kelas'] as $kelas => $k): ?>
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="px-5 py-2.5 font-bold text-gray-700"><?= $kelas ?></td>
                                    <td class="px-2 py-2.5 text-center font-medium text-gray-600 bg-blue-50/30"><?= $k['L'] ?></td>
                                    <td class="px-2 py-2.5 text-center font-medium text-gray-600 bg-pink-50/30"><?= $k['P'] ?></td>
                                    <td class="px-5 py-2.5 text-right font-bold text-gray-800"><?= $k['total'] ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Statistik Guru & Pegawai -->
<div class="mb-12">
    <h2 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
        <i class="fas fa-chalkboard-teacher text-purple-500 mr-3"></i> Statistik Pegawai per Unit
    </h2>
    <div class="bg-white rounded-[2.5rem] shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-200">
                        <th class="px-8 py-5 text-xs font-black text-gray-500 uppercase tracking-widest w-1/3">Unit Kerja</th>
                        <th class="px-8 py-5 text-xs font-black text-blue-500 uppercase tracking-widest text-center w-1/6">Laki-laki</th>
                        <th class="px-8 py-5 text-xs font-black text-pink-500 uppercase tracking-widest text-center w-1/6">Perempuan</th>
                        <th class="px-8 py-5 text-xs font-black text-gray-500 uppercase tracking-widest text-right w-1/6">Total</th>
                        <th class="px-8 py-5 text-xs font-black text-gray-500 uppercase tracking-widest w-1/6">Persentase</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if(empty($emp_by_unit)): ?>
                        <tr><td colspan="5" class="px-8 py-8 text-center text-gray-400 italic">Belum ada data pegawai aktif.</td></tr>
                    <?php else: ?>
                        <?php 
                        $total_all_emp = 0;
                        foreach($emp_by_unit as $u) $total_all_emp += $u['total'];
                        
                        foreach ($emp_by_unit as $row): 
                            $percent = $total_all_emp > 0 ? round(($row['total'] / $total_all_emp) * 100, 1) : 0;
                        ?>
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="px-8 py-5">
                                <span class="font-bold text-gray-700 bg-gray-100 px-3 py-1 rounded-lg text-sm">
                                    <?= $row['employment_unit'] ?: 'Tidak ada Unit' ?>
                                </span>
                            </td>
                            <td class="px-8 py-5 text-center font-semibold text-gray-600 bg-blue-50/20">
                                <?= $row['laki'] ?>
                            </td>
                            <td class="px-8 py-5 text-center font-semibold text-gray-600 bg-pink-50/20">
                                <?= $row['perempuan'] ?>
                            </td>
                            <td class="px-8 py-5 text-right font-black text-gray-800 text-lg">
                                <?= $row['total'] ?>
                            </td>
                            <td class="px-8 py-5">
                                <div class="flex items-center space-x-3">
                                    <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                                        <div class="h-full bg-blue-500 rounded-full" style="width: <?= $percent ?>%"></div>
                                    </div>
                                    <span class="text-xs font-bold text-gray-500 w-10 text-right"><?= $percent ?>%</span>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>


<!-- GRAFIK STATISTIK -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-12">
    <!-- Grafik Siswa -->
    <div class="bg-white p-8 rounded-[2.5rem] shadow-sm border border-gray-100">
        <h3 class="text-lg font-bold text-gray-800 mb-6 flex items-center">
            <i class="fas fa-chart-line text-blue-500 mr-3"></i> Pertumbuhan Siswa Tiap Tahun
        </h3>
        <div class="relative h-80 w-full">
            <canvas id="chartSiswa"></canvas>
        </div>
    </div>

    <!-- Grafik Pegawai -->
    <div class="bg-white p-8 rounded-[2.5rem] shadow-sm border border-gray-100">
        <h3 class="text-lg font-bold text-gray-800 mb-6 flex items-center">
            <i class="fas fa-chart-bar text-emerald-500 mr-3"></i> Jumlah Pegawai Tiap Tahun
        </h3>
        <div class="relative h-80 w-full">
            <canvas id="chartPegawai"></canvas>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Shared Options
        const commonOptions = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        padding: 20,
                        font: { family: "'Inter', sans-serif", size: 11 }
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(255, 255, 255, 0.9)',
                    titleColor: '#1f2937',
                    bodyColor: '#4b5563',
                    borderColor: '#e5e7eb',
                    borderWidth: 1,
                    padding: 12,
                    displayColors: true,
                    titleFont: { family: "'Inter', sans-serif", size: 13, weight: 'bold' },
                    bodyFont: { family: "'Inter', sans-serif", size: 12 }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: '#f3f4f6' },
                    ticks: { font: { family: "'Inter', sans-serif", size: 10 } }
                },
                x: {
                    grid: { display: false },
                    ticks: { font: { family: "'Inter', sans-serif", size: 10 } }
                }
            },
            interaction: {
                mode: 'index',
                intersect: false,
            }
        };

        // --- CHART SISWA ---
        const ctxSiswa = document.getElementById('chartSiswa').getContext('2d');
        new Chart(ctxSiswa, {
            type: 'line',
            data: {
                labels: <?= $json_years ?>,
                datasets: [
                    {
                        label: 'PAUD',
                        data: <?= json_encode($json_stu['PAUD']) ?>,
                        borderColor: '#F59E0B', // Kuning Tua (Amber-500)
                        backgroundColor: '#F59E0B',
                        tension: 0.4,
                        borderWidth: 2,
                        pointRadius: 3
                    },
                    {
                        label: 'SD',
                        data: <?= json_encode($json_stu['SD']) ?>,
                        borderColor: '#3B82F6', // Biru Muda (Blue-500)
                        backgroundColor: '#3B82F6',
                        tension: 0.4,
                        borderWidth: 2,
                        pointRadius: 3
                    },
                    {
                        label: 'SMP',
                        data: <?= json_encode($json_stu['SMP']) ?>,
                        borderColor: '#1E3A8A', // Biru Tua (Blue-900)
                        backgroundColor: '#1E3A8A',
                        tension: 0.4,
                        borderWidth: 2,
                        pointRadius: 3
                    },
                    {
                        label: 'SMA',
                        data: <?= json_encode($json_stu['SMA']) ?>,
                        borderColor: '#0EA5E9', // Biru Tile (Sky-500 / Cyan-esque) - Adjusted to Sky for contrast with Cyan
                        backgroundColor: '#0EA5E9',
                        tension: 0.4,
                        borderWidth: 2,
                        pointRadius: 3
                    }
                ]
            },
            options: commonOptions
        });

        // --- CHART PEGAWAI ---
        const ctxPegawai = document.getElementById('chartPegawai').getContext('2d');
        new Chart(ctxPegawai, {
            type: 'bar',
            data: {
                labels: <?= $json_years ?>,
                datasets: [
                    {
                        label: 'PAUD',
                        data: <?= json_encode($json_emp['PAUD']) ?>,
                        backgroundColor: '#F59E0B', // Kuning Tua
                    },
                    {
                        label: 'SD',
                        data: <?= json_encode($json_emp['SD']) ?>,
                        backgroundColor: '#3B82F6', // Biru Muda
                    },
                    {
                        label: 'SMP',
                        data: <?= json_encode($json_emp['SMP']) ?>,
                        backgroundColor: '#1E3A8A', // Biru Tua
                    },
                    {
                        label: 'SMA',
                        data: <?= json_encode($json_emp['SMA']) ?>,
                        backgroundColor: '#0EA5E9', // Biru Tile (Using Sky-500 to match Siswa)
                    },
                    {
                        label: 'Staff',
                        data: <?= json_encode($json_emp['Staff']) ?>,
                        backgroundColor: '#06B6D4', // Biru Cyan (Cyan-500)
                    },
                    {
                        label: 'Yayasan',
                        data: <?= json_encode($json_emp['Yayasan']) ?>,
                        backgroundColor: '#10B981', // Hijau (Emerald-500)
                    }
                ]
            },
            options: {
                ...commonOptions,
                scales: {
                    x: { stacked: true, grid: { display: false } }, // Stacked bar for employees often looks cleaner for total counts, but user didn't specify. Standard bar is fine. Let's stick to grouped bar for comparison.
                    y: { beginAtZero: true }
                }
            }
        });
    });
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
