<?php
/**
 * Ibadah View - Guru
 * Input harian: Tilawah, Sholat, Qiyamul Lail
 */

ensure_ibadah_reports_table();

$report_date = trim((string) ($_GET['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $report_date)) {
    $report_date = date('Y-m-d');
}

$ibadah_rows = [
    'tilawah' => [
        'exists' => false,
        'tilawah_pages' => 0,
        'tilawah_notes' => ''
    ],
    'sholat' => [
        'exists' => false,
        'sholat_fardhu' => 0,
        'sholat_rawatib' => 0,
        'sholat_dhuha' => 0,
        'sholat_notes' => ''
    ],
    'quyamul_lail' => [
        'exists' => false,
        'qiyamul_rakaat' => 0,
        'qiyamul_notes' => ''
    ]
];

$month_start = date('Y-m-01', strtotime($report_date));
$month_end = date('Y-m-t', strtotime($report_date));
$monthly_summary = [
    'tilawah' => 0,
    'sholat' => 0,
    'quyamul_lail' => 0
];

if ($employee) {
    try {
        $stmt = $pdo->prepare("
            SELECT *
            FROM ibadah_reports
            WHERE employee_id = ?
              AND report_date = ?
        ");
        $stmt->execute([(int) $employee['id'], $report_date]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $type = (string) ($row['report_type'] ?? '');
            if (!isset($ibadah_rows[$type])) {
                continue;
            }
            $ibadah_rows[$type] = array_merge($ibadah_rows[$type], $row, ['exists' => true]);
        }

        $stmtMonth = $pdo->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN report_type = 'tilawah' THEN 1 ELSE 0 END), 0) AS tilawah_count,
                COALESCE(SUM(CASE WHEN report_type = 'sholat' THEN 1 ELSE 0 END), 0) AS sholat_count,
                COALESCE(SUM(CASE WHEN report_type = 'quyamul_lail' THEN 1 ELSE 0 END), 0) AS qiyamul_count
            FROM ibadah_reports
            WHERE employee_id = ?
              AND report_date BETWEEN ? AND ?
        ");
        $stmtMonth->execute([(int) $employee['id'], $month_start, $month_end]);
        $rowMonth = $stmtMonth->fetch(PDO::FETCH_ASSOC) ?: [];
        $monthly_summary['tilawah'] = (int) ($rowMonth['tilawah_count'] ?? 0);
        $monthly_summary['sholat'] = (int) ($rowMonth['sholat_count'] ?? 0);
        $monthly_summary['quyamul_lail'] = (int) ($rowMonth['qiyamul_count'] ?? 0);
    } catch (Exception $e) {
        // Keep page alive in permissive mode.
    }
}
?>

<div class="mobile-container pt-4 pb-24 space-y-4 animate-fade-in">
    <div class="card-m3 overflow-hidden relative" style="background: linear-gradient(135deg, #4f46e5, #1d4ed8); color: white; border: none; box-shadow: 0 16px 30px rgba(29,78,216,0.28);">
        <div class="absolute -right-10 -top-10 w-32 h-32 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute -left-10 -bottom-10 w-28 h-28 rounded-full bg-white/10 blur-2xl"></div>
        <div class="relative z-10 flex items-start justify-between gap-3">
            <div>
                <p class="text-[0.58rem] font-black text-white/65 uppercase tracking-[0.16em] mb-1.5">Ibadah Harian</p>
                <h2 class="text-lg font-black leading-tight">Tilawah, Sholat, Qiyamul Lail</h2>
                <p class="text-[0.62rem] font-bold text-white/75 mt-1">Isi checklist ibadah harian guru</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-white/15 border border-white/20 flex items-center justify-center shrink-0">
                <i class="fas fa-book-quran text-white/90 text-sm"></i>
            </div>
        </div>
    </div>

    <div class="card-m3 !p-4">
        <form method="GET" class="space-y-3">
            <input type="hidden" name="page" value="ibadah">
            <div>
                <label class="block text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-1">Tanggal Laporan</label>
                <input type="date" name="date" value="<?= htmlspecialchars($report_date) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-[0.72rem] font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-200">
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-indigo-600 text-white text-[0.7rem] font-black uppercase tracking-wider shadow-md">
                Tampilkan Data
            </button>
        </form>
    </div>

    <div class="space-y-4">
        <p class="text-[0.63rem] font-black text-slate-400 uppercase tracking-[0.15em] mb-2 px-1">Checklist Ibadah Harian</p>
        
        <?php
        $ibadah_types = [
            [
                'id' => 'tilawah',
                'icon' => 'fa-book-open-reader',
                'label' => 'Tilawah Al-Qur\'an',
                'desc' => 'Membaca Al-Qur\'an hari ini',
                'color' => 'indigo'
            ],
            [
                'id' => 'sholat',
                'icon' => 'fa-mosque',
                'label' => 'Sholat',
                'desc' => 'Melaksanakan sholat hari ini',
                'color' => 'emerald'
            ],
            [
                'id' => 'quyamul_lail',
                'icon' => 'fa-moon',
                'label' => 'Qiyamul Lail',
                'desc' => 'Sholat Tahajud / Lail',
                'color' => 'amber'
            ]
        ];

        foreach ($ibadah_types as $item):
            $is_done = !empty($ibadah_rows[$item['id']]['exists']);
        ?>
        <div class="card-m3 !p-4 flex items-center justify-between gap-4 transition-all <?= $is_done ? 'ring-2 ring-emerald-500/20 bg-emerald-50/30 border-emerald-100' : '' ?>">
            <div class="flex items-center gap-4 flex-1">
                <div class="w-12 h-12 rounded-2xl flex items-center justify-center shrink-0 <?= $is_done ? 'bg-emerald-500 text-white' : 'bg-slate-100 text-slate-400' ?> shadow-sm">
                    <i class="fas <?= $item['icon'] ?> text-lg"></i>
                </div>
                <div class="min-w-0">
                    <h4 class="text-sm font-black text-slate-800 leading-none"><?= $item['label'] ?></h4>
                    <p class="text-[0.62rem] font-bold text-slate-400 mt-1 uppercase"><?= $item['desc'] ?></p>
                </div>
            </div>

            <button
                type="button"
                data-action="<?= $is_done ? 'remove_ibadah' : 'quick_submit' ?>"
                data-report-type="<?= $item['id'] ?>"
                data-report-date="<?= htmlspecialchars($report_date) ?>"
                class="ibadah-quick-btn shrink-0 w-24 py-2.5 rounded-xl text-[0.65rem] font-black uppercase tracking-wider transition-all shadow-sm <?= $is_done ? 'bg-rose-500 text-white' : 'bg-blue-600 text-white' ?>"
            >
                <?= $is_done ? 'Batalkan' : 'YA' ?>
            </button>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="card-m3 !p-4">
        <div class="flex items-center justify-between">
            <div>
                <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest">Ringkasan Bulan Ini</h3>
                <p class="text-[0.6rem] font-bold text-slate-400 uppercase mt-1"><?= date('F Y', strtotime($report_date)) ?></p>
            </div>
            <a href="<?= APP_URL ?>/<?= $module_path ?>?page=rekap&tab=ibadah&start_date=<?= urlencode($month_start) ?>&end_date=<?= urlencode($month_end) ?>" class="px-3 py-2 rounded-xl bg-blue-50 text-blue-600 text-[0.58rem] font-black uppercase tracking-widest">
                Riwayat Lengkap
            </a>
        </div>
        <div class="grid grid-cols-3 gap-3 mt-4">
            <div class="rounded-2xl bg-indigo-50/50 border border-indigo-100 p-3 text-center">
                <p class="text-xl font-black text-indigo-600"><?= (int) $monthly_summary['tilawah'] ?></p>
                <p class="text-[0.52rem] font-black text-indigo-400 uppercase tracking-widest mt-0.5">Tilawah</p>
            </div>
            <div class="rounded-2xl bg-emerald-50/50 border border-emerald-100 p-3 text-center">
                <p class="text-xl font-black text-emerald-600"><?= (int) $monthly_summary['sholat'] ?></p>
                <p class="text-[0.52rem] font-black text-emerald-400 uppercase tracking-widest mt-0.5">Sholat</p>
            </div>
            <div class="rounded-2xl bg-amber-50/50 border border-amber-100 p-3 text-center">
                <p class="text-xl font-black text-amber-600"><?= (int) $monthly_summary['quyamul_lail'] ?></p>
                <p class="text-[0.52rem] font-black text-amber-400 uppercase tracking-widest mt-0.5">Qiyamul</p>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tilawah -->
<div id="modalTilawah" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeModal('modalTilawah')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-md p-6 shadow-2xl animate-scale-up">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-lg">
                        <i class="fas fa-book-open-reader"></i>
                    </div>
                    <h3 class="text-lg font-black text-slate-800">Tilawah Al-Qur'an</h3>
                </div>
                <button type="button" onclick="closeModal('modalTilawah')" class="text-slate-400 hover:text-slate-600"><i class="fas fa-times text-xl"></i></button>
            </div>
            <form id="formTilawah" class="space-y-4">
                <input type="hidden" name="action" value="submit_tilawah">
                <input type="hidden" name="report_date" value="<?= htmlspecialchars($report_date) ?>">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                
                <div class="space-y-3">
                    <label class="block text-[0.65rem] font-black text-slate-400 uppercase tracking-widest mb-2 px-1">Jenis Tilawah</label>
                    <div class="grid grid-cols-1 gap-3">
                        <label class="relative flex items-center justify-between p-3.5 rounded-2xl border-2 border-slate-100 bg-white cursor-pointer hover:shadow-md transition-all">
                            <input type="checkbox" name="tilawah_types[]" value="Murojaah" class="peer sr-only">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400 peer-checked:bg-indigo-100 peer-checked:text-indigo-600 transition-colors">
                                    <i class="fas fa-book-open"></i>
                                </div>
                                <span class="text-sm font-bold text-slate-600 peer-checked:text-indigo-700 transition-colors">Murojaah</span>
                            </div>
                            <div class="w-6 h-6 rounded-full border-2 border-slate-200 flex items-center justify-center peer-checked:border-indigo-600 peer-checked:bg-indigo-600 transition-all">
                                <i class="fas fa-check text-white text-[0.6rem] opacity-0 peer-checked:opacity-100 transition-opacity"></i>
                            </div>
                            <div class="absolute inset-0 border-2 border-indigo-600 rounded-2xl opacity-0 peer-checked:opacity-100 transition-opacity pointer-events-none"></div>
                        </label>

                        <label class="relative flex items-center justify-between p-3.5 rounded-2xl border-2 border-slate-100 bg-white cursor-pointer hover:shadow-md transition-all">
                            <input type="checkbox" name="tilawah_types[]" value="Dengar Murotal" class="peer sr-only">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400 peer-checked:bg-indigo-100 peer-checked:text-indigo-600 transition-colors">
                                    <i class="fas fa-headphones"></i>
                                </div>
                                <span class="text-sm font-bold text-slate-600 peer-checked:text-indigo-700 transition-colors">Dengar Murotal</span>
                            </div>
                            <div class="w-6 h-6 rounded-full border-2 border-slate-200 flex items-center justify-center peer-checked:border-indigo-600 peer-checked:bg-indigo-600 transition-all">
                                <i class="fas fa-check text-white text-[0.6rem] opacity-0 peer-checked:opacity-100 transition-opacity"></i>
                            </div>
                            <div class="absolute inset-0 border-2 border-indigo-600 rounded-2xl opacity-0 peer-checked:opacity-100 transition-opacity pointer-events-none"></div>
                        </label>

                        <label class="relative flex items-center justify-between p-3.5 rounded-2xl border-2 border-slate-100 bg-white cursor-pointer hover:shadow-md transition-all">
                            <input type="checkbox" name="tilawah_types[]" value="Tilawah" class="peer sr-only">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400 peer-checked:bg-indigo-100 peer-checked:text-indigo-600 transition-colors">
                                    <i class="fas fa-quran"></i>
                                </div>
                                <span class="text-sm font-bold text-slate-600 peer-checked:text-indigo-700 transition-colors">Tilawah</span>
                            </div>
                            <div class="w-6 h-6 rounded-full border-2 border-slate-200 flex items-center justify-center peer-checked:border-indigo-600 peer-checked:bg-indigo-600 transition-all">
                                <i class="fas fa-check text-white text-[0.6rem] opacity-0 peer-checked:opacity-100 transition-opacity"></i>
                            </div>
                            <div class="absolute inset-0 border-2 border-indigo-600 rounded-2xl opacity-0 peer-checked:opacity-100 transition-opacity pointer-events-none"></div>
                        </label>
                    </div>
                </div>
                <button type="submit" class="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-black uppercase tracking-wider shadow-lg shadow-indigo-500/20 active:scale-95 transition-all">Simpan Laporan</button>
            </form>
        </div>
    </div>
</div>

<!-- Modal Sholat -->
<div id="modalSholat" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeModal('modalSholat')"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-md p-6 shadow-2xl animate-scale-up">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg">
                        <i class="fas fa-mosque"></i>
                    </div>
                    <h3 class="text-lg font-black text-slate-800">Sholat Fardhu</h3>
                </div>
                <button type="button" onclick="closeModal('modalSholat')" class="text-slate-400 hover:text-slate-600"><i class="fas fa-times text-xl"></i></button>
            </div>
            <form id="formSholat" class="space-y-5">
                <input type="hidden" name="action" value="submit_sholat">
                <input type="hidden" name="report_date" value="<?= htmlspecialchars($report_date) ?>">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <!-- To keep compatibility with quick_submit backend for sholat_fardhu -->
                <input type="hidden" name="sholat_fardhu" value="1">
                
                <div class="space-y-5">
                    <div>
                        <label class="block text-[0.65rem] font-black text-slate-400 uppercase tracking-widest mb-3 px-1">Waktu Sholat</label>
                        <div class="grid grid-cols-3 gap-2">
                            <?php foreach(['Subuh', 'Dzuhur', 'Ashar', 'Maghrib', 'Isya'] as $waktu): ?>
                            <label class="relative cursor-pointer">
                                <input type="checkbox" name="sholat_types[]" value="<?= $waktu ?>" checked class="peer sr-only">
                                <div class="p-2.5 rounded-xl border-2 border-slate-100 bg-white text-center shadow-sm hover:border-emerald-100 transition-all peer-checked:border-emerald-500 peer-checked:bg-emerald-50">
                                    <span class="text-[0.7rem] font-bold text-slate-500 peer-checked:text-emerald-700 transition-colors"><?= $waktu ?></span>
                                </div>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[0.65rem] font-black text-slate-400 uppercase tracking-widest mb-3 px-1">Lokasi Sholat</label>
                        <div class="grid grid-cols-1 gap-3">
                            <?php $is_male = ($employee['gender'] ?? '') === 'Laki-laki'; ?>
                            
                            <label class="relative flex items-center justify-between p-3.5 rounded-2xl border-2 border-slate-100 bg-white cursor-pointer hover:shadow-md transition-all">
                                <input type="checkbox" name="sholat_locations[]" value="Di Masjid" <?= $is_male ? 'checked' : '' ?> class="peer sr-only">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400 peer-checked:bg-emerald-100 peer-checked:text-emerald-600 transition-colors">
                                        <i class="fas fa-mosque"></i>
                                    </div>
                                    <span class="text-sm font-bold text-slate-600 peer-checked:text-emerald-700 transition-colors">Di Masjid</span>
                                </div>
                                <div class="w-6 h-6 rounded-full border-2 border-slate-200 flex items-center justify-center peer-checked:border-emerald-600 peer-checked:bg-emerald-600 transition-all">
                                    <i class="fas fa-check text-white text-[0.6rem] opacity-0 peer-checked:opacity-100 transition-opacity"></i>
                                </div>
                                <div class="absolute inset-0 border-2 border-emerald-600 rounded-2xl opacity-0 peer-checked:opacity-100 transition-opacity pointer-events-none"></div>
                            </label>

                            <label class="relative flex items-center justify-between p-3.5 rounded-2xl border-2 border-slate-100 bg-white cursor-pointer hover:shadow-md transition-all">
                                <input type="checkbox" name="sholat_locations[]" value="Di Rumah" <?= !$is_male ? 'checked' : '' ?> class="peer sr-only">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400 peer-checked:bg-emerald-100 peer-checked:text-emerald-600 transition-colors">
                                        <i class="fas fa-house"></i>
                                    </div>
                                    <span class="text-sm font-bold text-slate-600 peer-checked:text-emerald-700 transition-colors">Di Rumah</span>
                                </div>
                                <div class="w-6 h-6 rounded-full border-2 border-slate-200 flex items-center justify-center peer-checked:border-emerald-600 peer-checked:bg-emerald-600 transition-all">
                                    <i class="fas fa-check text-white text-[0.6rem] opacity-0 peer-checked:opacity-100 transition-opacity"></i>
                                </div>
                                <div class="absolute inset-0 border-2 border-emerald-600 rounded-2xl opacity-0 peer-checked:opacity-100 transition-opacity pointer-events-none"></div>
                            </label>
                        </div>
                    </div>
                </div>
                
                <button type="submit" class="w-full py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-black uppercase tracking-wider shadow-lg shadow-emerald-500/20 active:scale-95 transition-all">Simpan Laporan</button>
            </form>
        </div>
    </div>
</div>

<script>
    function openModal(id) {
        document.getElementById(id).classList.remove('hidden');
    }
    function closeModal(id) {
        document.getElementById(id).classList.add('hidden');
    }

(function () {
    const apiUrl = '<?= APP_URL ?>/api/ibadah_report.php';
    const reportDate = '<?= htmlspecialchars($report_date, ENT_QUOTES) ?>';

    const notifyResult = (ok, message) => {
        if (typeof Toast !== 'undefined' && Toast.show) {
            Toast.show(message || (ok ? 'Berhasil' : 'Gagal'), ok ? 'success' : 'error');
            return;
        }
        alert(message || (ok ? 'Berhasil' : 'Gagal'));
    };

    document.querySelectorAll('.ibadah-form').forEach((form) => {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const formData = new FormData(form);
            try {
                const response = await fetch(apiUrl, {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();
                notifyResult(!!result.success, result.message || 'Selesai');
                if (result.success) {
                    window.location.href = '?page=ibadah&date=' + encodeURIComponent(reportDate);
                }
            } catch (error) {
                notifyResult(false, 'Gagal mengirim data ibadah.');
            }
        });
    });

    ['formTilawah', 'formSholat'].forEach(id => {
        const frm = document.getElementById(id);
        if (frm) {
            frm.addEventListener('submit', async function(e) {
                e.preventDefault();
                const formData = new FormData(frm);
                try {
                    const response = await fetch(apiUrl, { method: 'POST', body: formData });
                    const result = await response.json();
                    notifyResult(!!result.success, result.message || 'Selesai');
                    if (result.success) {
                        window.location.href = '?page=ibadah&date=' + encodeURIComponent(reportDate);
                    }
                } catch (error) {
                    notifyResult(false, 'Gagal menyimpan data.');
                }
            });
        }
    });

    document.querySelectorAll('.ibadah-quick-btn').forEach((button) => {
        button.addEventListener('click', async function () {
            const action = button.getAttribute('data-action') || '';
            const reportType = button.getAttribute('data-report-type') || '';
            const reportDateParam = button.getAttribute('data-report-date') || reportDate;
            
            if (action === 'quick_submit') {
                if (reportType === 'tilawah') {
                    openModal('modalTilawah');
                    return;
                }
                if (reportType === 'sholat') {
                    openModal('modalSholat');
                    return;
                }
            }

            const formData = new FormData();
            formData.append('action', action);
            formData.append('report_type', reportType);
            formData.append('report_date', reportDateParam);
            formData.append('csrf_token', '<?= $_SESSION['csrf_token'] ?? '' ?>');

            try {
                const response = await fetch(apiUrl, {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();
                notifyResult(!!result.success, result.message || 'Selesai');
                if (result.success) {
                    window.location.href = '?page=ibadah&date=' + encodeURIComponent(reportDateParam);
                }
            } catch (error) {
                notifyResult(false, 'Gagal memperbarui checklist ibadah.');
            }
        });
    });
})();
</script>
