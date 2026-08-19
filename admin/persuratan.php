<?php
$page_title = 'Persuratan';
$active_menu = 'persuratan';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('persuratan', 'view');
$can_pers_create = user_can('persuratan', 'create', true);
$can_pers_update = user_can('persuratan', 'update', true);
$can_pers_delete = user_can('persuratan', 'delete', true);

$tab = isset($_GET['tab']) ? $_GET['tab'] : 'masuk';

// -- Create Table Surat Masuk if not exist --
$pdo->exec("CREATE TABLE IF NOT EXISTS surat_masuk (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tgl_masuk DATE NOT NULL,
    unit_tujuan VARCHAR(100),
    asal_instansi VARCHAR(255),
    nama_bertanda_tangan VARCHAR(255),
    no_surat VARCHAR(100),
    tgl_surat DATE,
    jenis_surat VARCHAR(100),
    perihal TEXT,
    ditujukan_kepada INT,
    kontak_pengirim VARCHAR(100),
    keterangan TEXT,
    file_path VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Fetch Data for Dropdowns
$unit_options = array_map('trim', explode(',', get_setting('emp_units', 'KB-TK, SD, SMP, SMA, Pondok, Yayasan')));
$employees = $pdo->query("SELECT id, full_name, niy FROM employees WHERE status = 'Aktif' ORDER BY full_name ASC")->fetchAll();

if (isset($_GET['delete_surat_masuk'])) {
    ensure_can('persuratan', 'delete', 'persuratan.php?tab=masuk');
    $delete_id = (int) $_GET['delete_surat_masuk'];
    try {
        $stmt_file = $pdo->prepare("SELECT file_path FROM surat_masuk WHERE id = ? LIMIT 1");
        $stmt_file->execute([$delete_id]);
        $file_path = $stmt_file->fetchColumn();

        $stmt_del = $pdo->prepare("DELETE FROM surat_masuk WHERE id = ?");
        $stmt_del->execute([$delete_id]);

        if ($file_path) {
            $abs_file = dirname(__DIR__) . '/' . ltrim($file_path, '/');
            if (is_file($abs_file)) {
                @unlink($abs_file);
            }
        }

        redirect('persuratan.php?tab=masuk', 'success', 'Data surat berhasil dihapus.');
    } catch (Exception $e) {
        redirect('persuratan.php?tab=masuk', 'error', 'Gagal menghapus data surat.');
    }
}

// Handle Form Submission: Surat Masuk
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_surat_masuk'])) {
    ensure_can('persuratan', 'create', 'persuratan.php?tab=masuk');
    if (!verify_csrf())
        exit;

    try {
        $uploadDir = dirname(__DIR__) . '/assets/uploads/surat_masuk/';
        if (!is_dir($uploadDir))
            mkdir($uploadDir, 0777, true);

        $filePath = null;
        if (!empty($_FILES['file_surat']['name'])) {
            $fileName = time() . '_' . basename($_FILES['file_surat']['name']);
            $targetPath = $uploadDir . $fileName;
            if (move_uploaded_file($_FILES['file_surat']['tmp_name'], $targetPath)) {
                $filePath = 'assets/uploads/surat_masuk/' . $fileName;
            }
        }

        $stmt = $pdo->prepare("INSERT INTO surat_masuk (tgl_masuk, unit_tujuan, asal_instansi, nama_bertanda_tangan, no_surat, tgl_surat, jenis_surat, perihal, ditujukan_kepada, kontak_pengirim, keterangan, file_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $_POST['tgl_masuk'],
            $_POST['unit_tujuan'],
            $_POST['asal_instansi'],
            $_POST['nama_bertanda_tangan'],
            $_POST['no_surat'],
            $_POST['tgl_surat'],
            $_POST['jenis_surat'],
            $_POST['perihal'],
            $_POST['ditujukan_kepada'],
            $_POST['kontak_pengirim'],
            $_POST['keterangan'],
            $filePath
        ]);

        redirect('persuratan.php?tab=masuk', 'success', 'Surat Masuk berhasil dicatat!');
    } catch (Exception $e) {
        redirect('persuratan.php?tab=masuk', 'error', 'Gagal: ' . $e->getMessage());
    }
}

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="mb-8">
    <h1 class="text-2xl font-bold text-gray-800">Manajemen Persuratan</h1>
    <p class="text-gray-500">Kelola arsip surat masuk, surat keluar, dan surat pernyataan.</p>
</div>

<!-- Tabs -->
<div class="flex space-x-1 bg-white p-1 rounded-2xl shadow-sm border border-gray-100 max-w-fit mb-6">
    <a href="?tab=masuk"
        class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all <?= $tab == 'masuk' ? 'bg-blue-600 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
        <i class="fas fa-inbox mr-2"></i> Surat Masuk
    </a>
    <a href="?tab=keluar"
        class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all <?= $tab == 'keluar' ? 'bg-orange-500 text-white shadow-lg shadow-orange-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
        <i class="fas fa-paper-plane mr-2"></i> Surat Keluar
    </a>
    <a href="?tab=pernyataan"
        class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all <?= $tab == 'pernyataan' ? 'bg-purple-500 text-white shadow-lg shadow-purple-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
        <i class="fas fa-file-contract mr-2"></i> Surat Pernyataan
    </a>
</div>

<?php if ($tab == 'masuk'): ?>
    <!-- Konten Surat Masuk -->
    <div class="bg-white rounded-[2rem] shadow-sm border border-gray-100 p-8">
        <div class="flex justify-between items-center mb-6">
            <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-envelope-open-text text-blue-500"></i> Daftar Surat Masuk
            </h3>
            <div class="flex gap-3">
                <button onclick="openModal('modalCetakLaporan')"
                    class="px-4 py-2 bg-gray-100 text-gray-600 rounded-xl font-bold text-sm hover:bg-gray-200 transition-colors">
                    <i class="fas fa-print mr-2"></i> Laporan
                </button>
                <?php if ($can_pers_create): ?>
                    <button onclick="openModal('modalAddSuratMasuk')"
                        class="px-4 py-2 bg-blue-600 text-white rounded-xl font-bold text-sm hover:bg-blue-700 shadow-lg shadow-blue-500/20 transition-all active:scale-95">
                        <i class="fas fa-plus mr-2"></i> Catat Surat
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wider">
                        <th class="px-6 py-4 rounded-l-xl">No. Surat</th>
                        <th class="px-6 py-4">Pengirim / Instansi</th>
                        <th class="px-6 py-4">Perihal</th>
                        <th class="px-6 py-4">Tujuan</th>
                        <th class="px-6 py-4">Tanggal Masuk</th>
                        <th class="px-6 py-4 rounded-r-xl text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php
                    $surat_masuk = $pdo->query("
                        SELECT sm.*, e.full_name as penerima_nama 
                        FROM surat_masuk sm 
                        LEFT JOIN employees e ON sm.ditujukan_kepada = e.id 
                        ORDER BY sm.tgl_masuk DESC
                    ")->fetchAll();

                    if (empty($surat_masuk)): ?>
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center text-gray-400 italic">Belum ada data surat masuk.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($surat_masuk as $s): ?>
                            <tr class="hover:bg-blue-50/50 transition-colors">
                                <td class="px-6 py-4 font-bold text-gray-700"><?= htmlspecialchars($s['no_surat']) ?></td>
                                <td class="px-6 py-4">
                                    <div class="font-bold text-gray-800"><?= htmlspecialchars($s['asal_instansi']) ?></div>
                                    <div class="text-xs text-gray-500"><?= htmlspecialchars($s['kontak_pengirim']) ?></div>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-600 max-w-xs break-words">
                                    <?= htmlspecialchars($s['perihal']) ?>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="block text-xs font-bold text-blue-600 bg-blue-50 px-2 py-1 rounded w-fit mb-1">
                                        <?= htmlspecialchars($s['unit_tujuan']) ?>
                                    </span>
                                    <div class="text-xs text-gray-500"><?= htmlspecialchars($s['penerima_nama'] ?? '-') ?></div>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-600">
                                    <?= date('d M Y', strtotime($s['tgl_masuk'])) ?>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <div class="flex justify-center gap-2">
                                        <?php if ($s['file_path']): ?>
                                            <button
                                                onclick="viewFile('<?= APP_URL . '/' . $s['file_path'] ?>', '<?= htmlspecialchars($s['perihal']) ?>')"
                                                class="w-8 h-8 flex items-center justify-center bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200 transition-colors"
                                                title="Lihat File">
                                                <i class="fas fa-file-alt"></i>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($can_pers_delete): ?>
                                            <a href="?tab=masuk&delete_surat_masuk=<?= (int) $s['id'] ?>"
                                                onclick="return confirm('Hapus surat ini?')"
                                                class="w-8 h-8 inline-flex items-center justify-center bg-red-50 text-red-500 rounded-lg hover:bg-red-100 transition-colors"
                                                title="Hapus">
                                                <i class="fas fa-trash-alt"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Tambah Surat Masuk -->
    <div id="modalAddSuratMasuk" class="fixed inset-0 z-[100] hidden overflow-y-auto">
        <div class="flex min-h-screen items-center justify-center p-4">
            <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity"
                onclick="closeModal('modalAddSuratMasuk')"></div>
            <div class="relative bg-white rounded-[2rem] w-full max-w-4xl shadow-2xl animate-scale-up overflow-hidden">
                <div class="bg-blue-600 px-8 py-6 flex justify-between items-center">
                    <h3 class="text-xl font-bold text-white flex items-center gap-3">
                        <i class="fas fa-envelope-open-text"></i> Catat Surat Masuk
                    </h3>
                    <button onclick="closeModal('modalAddSuratMasuk')"
                        class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>

                <form action="" method="POST" enctype="multipart/form-data" class="p-8">
                    <?= csrf_field() ?>
                    <input type="hidden" name="add_surat_masuk" value="1">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <!-- Kolom Kiri -->
                        <div class="space-y-5">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 mb-1 uppercase tracking-wider">Info
                                    Surat</label>
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="text-xs text-gray-400 mb-1 block">No. Surat</label>
                                        <input type="text" name="no_surat" required placeholder="Nomor Surat"
                                            class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 outline-none bg-gray-50 font-bold text-gray-700">
                                    </div>
                                    <div>
                                        <label class="text-xs text-gray-400 mb-1 block">Tgl Surat</label>
                                        <input type="date" name="tgl_surat" required
                                            class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 outline-none bg-gray-50">
                                    </div>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-500 mb-1 uppercase tracking-wider">Asal &
                                    Pengirim</label>
                                <input type="text" name="asal_instansi" required placeholder="Asal Instansi / Organisasi"
                                    class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 outline-none bg-gray-50 mb-3">

                                <div class="grid grid-cols-2 gap-4">
                                    <input type="text" name="nama_bertanda_tangan" placeholder="Nama Penandatangan"
                                        class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 outline-none bg-gray-50 text-sm">
                                    <input type="text" name="kontak_pengirim" placeholder="Kontak / HP"
                                        class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 outline-none bg-gray-50 text-sm">
                                </div>
                            </div>

                            <div>
                                <label
                                    class="block text-xs font-bold text-gray-500 mb-1 uppercase tracking-wider">Detail</label>
                                <input type="text" name="jenis_surat" placeholder="Jenis Surat (e.g. Undangan, Dinas)"
                                    class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 outline-none bg-gray-50 mb-3">
                                <textarea name="perihal" rows="2" required placeholder="Perihal Surat..."
                                    class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 outline-none bg-gray-50"></textarea>
                            </div>
                        </div>

                        <!-- Kolom Kanan -->
                        <div class="space-y-5">
                            <div>
                                <label
                                    class="block text-xs font-bold text-gray-500 mb-1 uppercase tracking-wider">Penerimaan</label>
                                <div class="mb-3">
                                    <label class="text-xs text-gray-400 mb-1 block">Tanggal Masuk</label>
                                    <input type="date" name="tgl_masuk" value="<?= date('Y-m-d') ?>" required
                                        class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 outline-none bg-gray-50">
                                </div>
                                <div class="mb-3">
                                    <label class="text-xs text-gray-400 mb-1 block">Unit Tujuan</label>
                                    <select name="unit_tujuan"
                                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 outline-none">
                                        <option value="">-- Pilih Unit --</option>
                                        <?php foreach ($unit_options as $uni): ?>
                                            <option value="<?= $uni ?>"><?= $uni ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="text-xs text-gray-400 mb-1 block">Ditujukan Kepada (Notifikasi)</label>
                                    <select id="select-penerima" name="ditujukan_kepada" placeholder="Cari Nama Pegawai..."
                                        autocomplete="off">
                                        <option value="">Pilih Pegawai...</option>
                                        <?php foreach ($employees as $emp): ?>
                                            <option value="<?= $emp['id'] ?>"><?= $emp['full_name'] ?> (<?= $emp['niy'] ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-500 mb-1 uppercase tracking-wider">Berkas &
                                    Catatan</label>
                                <div
                                    class="border-2 border-dashed border-gray-300 rounded-xl p-6 text-center hover:bg-gray-50 transition-colors relative mb-3">
                                    <input type="file" name="file_surat"
                                        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                                        onchange="previewFile(this)">
                                    <div id="file-preview-area">
                                        <i class="fas fa-cloud-upload-alt text-3xl text-gray-400 mb-2"></i>
                                        <p class="text-sm text-gray-500 font-medium">Drag & Drop file surat di sini</p>
                                        <p class="text-xs text-gray-400 mt-1">atau klik untuk memilih (PDF, JPG, PNG)</p>
                                    </div>
                                </div>
                                <textarea name="keterangan" rows="2" placeholder="Keterangan tambahan..."
                                    class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 outline-none bg-gray-50 text-sm"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="pt-6 mt-6 border-t border-gray-100 flex justify-end gap-3">
                        <button type="button" onclick="closeModal('modalAddSuratMasuk')"
                            class="px-6 py-3 rounded-xl font-bold text-gray-500 hover:bg-gray-100">Batal</button>
                        <button type="submit" <?= !$can_pers_create ? 'disabled class="px-8 py-3 rounded-xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed"' : 'class="px-8 py-3 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 shadow-lg shadow-blue-500/20 active:scale-95 transition-all"' ?>>
                            Simpan Surat
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal File Preview -->
    <!-- Modal File Preview -->
    <div id="modalFilePreview" class="fixed inset-0 z-[110] hidden overflow-y-auto">
        <div class="flex min-h-screen items-center justify-center p-4 w-full">
            <div class="fixed inset-0 bg-gray-900/80 backdrop-blur-sm transition-opacity"
                onclick="closeModal('modalFilePreview')"></div>
            <div
                class="relative bg-white rounded-[2rem] shadow-2xl w-full max-w-7xl h-[85vh] overflow-hidden animate-scale-up flex flex-col">
                <div class="px-8 py-5 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
                    <div class="flex items-center space-x-3">
                        <div
                            class="w-10 h-10 rounded-xl bg-slate-500 text-white flex items-center justify-center text-lg shadow-lg shadow-slate-500/20">
                            <i class="fas fa-file-pdf"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-gray-800" id="previewTitle">Preview Surat</h3>
                            <p class="text-xs text-gray-400 font-medium">Mode Pratinjau Dokumen</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeModal('modalFilePreview')"
                        class="text-gray-400 hover:text-gray-600 p-2 transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                <div class="flex-1 bg-gray-100 p-4">
                    <iframe id="previewFrame" src=""
                        class="w-full h-full rounded-xl border border-gray-200 bg-white"></iframe>
                </div>
            </div>
        </div>
    </div>
    </div>

    <!-- Modal Cetak Laporan -->
    <div id="modalCetakLaporan" class="fixed inset-0 z-[100] hidden overflow-y-auto">
        <div class="flex min-h-screen items-center justify-center p-4">
            <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity"
                onclick="closeModal('modalCetakLaporan')"></div>
            <div class="relative bg-white rounded-[2rem] w-full max-w-lg shadow-2xl animate-scale-up overflow-hidden">
                <div class="bg-gray-800 px-8 py-6 flex justify-between items-center">
                    <h3 class="text-xl font-bold text-white flex items-center gap-3">
                        <i class="fas fa-print"></i> Cetak Laporan
                    </h3>
                    <button onclick="closeModal('modalCetakLaporan')"
                        class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>

                <form action="cetak_surat_masuk.php" method="GET" target="_blank" class="p-8">
                    <div class="space-y-5">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 mb-1 uppercase tracking-wider">Jenjang /
                                Unit</label>
                            <select name="unit"
                                class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">Semua Jenjang</option>
                                <?php foreach ($unit_options as $uni): ?>
                                    <option value="<?= $uni ?>"><?= $uni ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="text-xs text-gray-400 mt-1">*Kosongkan untuk mencetak semua unit</p>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 mb-1 uppercase tracking-wider">Dari
                                    Tanggal</label>
                                <input type="date" name="start_date" value="<?= get_setting('journal_start_date', date('Y-m-01')) ?>"
                                    class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 outline-none bg-gray-50">
                            </div>
                            <div>
                                <label
                                    class="block text-xs font-bold text-gray-500 mb-1 uppercase tracking-wider">Sampai</label>
                                <input type="date" name="end_date" value="<?= get_setting('journal_end_date', date('Y-m-t')) ?>"
                                    class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 outline-none bg-gray-50">
                            </div>
                        </div>
                    </div>

                    <div class="pt-6 mt-6 border-t border-gray-100 flex justify-end gap-3">
                        <button type="button" onclick="closeModal('modalCetakLaporan')"
                            class="px-6 py-3 rounded-xl font-bold text-gray-500 hover:bg-gray-100">Batal</button>
                        <button type="submit" onclick="closeModal('modalCetakLaporan')"
                            class="px-8 py-3 rounded-xl bg-gray-800 text-white font-bold hover:bg-gray-900 shadow-lg shadow-gray-800/20 active:scale-95 transition-all">
                            <i class="fas fa-print mr-2"></i> Cetak PDF
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    </div>
<?php elseif ($tab == 'keluar'): ?>
    <div class="bg-white rounded-[2rem] p-10 text-center border border-gray-100 shadow-sm">
        <i class="fas fa-tools text-6xl text-gray-200 mb-4"></i>
        <h3 class="text-xl font-bold text-gray-800">Fitur Sedang Dikembangkan</h3>
        <p class="text-gray-500">Modul Surat Keluar akan segera hadir.</p>
    </div>
<?php else: ?>
    <div class="bg-white rounded-[2rem] p-10 text-center border border-gray-100 shadow-sm">
        <i class="fas fa-tools text-6xl text-gray-200 mb-4"></i>
        <h3 class="text-xl font-bold text-gray-800">Fitur Sedang Dikembangkan</h3>
        <p class="text-gray-500">Modul Surat Pernyataan akan segera hadir.</p>
    </div>
<?php endif; ?>

<!-- Libraries -->
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>

<script>
    // Tom Select Initialization
    document.addEventListener('DOMContentLoaded', function () {
        if (document.getElementById('select-penerima')) {
            new TomSelect('#select-penerima', {
                create: false,
                sortField: { field: "text", direction: "asc" },
                items: [], // Initialize empty
                placeholder: 'Cari Nama Pegawai...'
            });
        }
    });

    function openModal(id) {
        document.getElementById(id).classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeModal(id) {
        document.getElementById(id).classList.add('hidden');
        document.body.style.overflow = 'auto';
    }

    function previewFile(input) {
        const previewArea = document.getElementById('file-preview-area');
        if (input.files && input.files[0]) {
            const file = input.files[0];
            previewArea.innerHTML = `
                <i class="fas fa-file-check text-3xl text-emerald-500 mb-2"></i>
                <p class="text-sm text-gray-800 font-bold truncate max-w-[200px] mx-auto">${file.name}</p>
                <p class="text-xs text-gray-500 mt-1">${(file.size / 1024).toFixed(1)} KB</p>
            `;
        }
    }

    function viewFile(url, title) {
        document.getElementById('previewTitle').innerText = title;
        document.getElementById('previewFrame').src = url;
        openModal('modalFilePreview');
    }
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
