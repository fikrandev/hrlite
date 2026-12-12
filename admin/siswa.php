<?php
$page_title = 'Manajemen Siswa';
$active_menu = 'siswa';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('master_siswa', 'view');
$can_siswa_create = user_can('master_siswa', 'create', true);
$can_siswa_update = user_can('master_siswa', 'update', true);
$can_siswa_delete = user_can('master_siswa', 'delete', true);
$student_scope = build_student_scope_sql('jenjang');
$effective_scope_jenjang = get_effective_scope_jenjang();

// Fetch Dynamic Options
$jenjang_options = $pdo->query("SELECT level_name FROM ref_education_levels ORDER BY sort_order ASC")->fetchAll(PDO::FETCH_COLUMN);
$semester_active = $pdo->query("SELECT semester_name FROM ref_semesters WHERE is_active = 1 LIMIT 1")->fetchColumn();
$semester_options = $pdo->query("SELECT semester_name FROM ref_semesters ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);
$occupation_options = $pdo->query("SELECT occupation_name FROM ref_occupations ORDER BY occupation_name ASC")->fetchAll(PDO::FETCH_COLUMN);
$salary_options = $pdo->query("SELECT range_name FROM ref_salary_ranges ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);

if (!empty($effective_scope_jenjang)) {
    $jenjang_options = array_values(array_filter($jenjang_options, function ($opt) use ($effective_scope_jenjang) {
        return in_array(normalize_education_scope($opt), $effective_scope_jenjang, true);
    }));
}

// Fallback if semester not set
if (!$semester_active)
    $semester_active = 'Ganjil';

// Handle Tambah Siswa
if (isset($_POST['tambah_siswa'])) {
    ensure_can('master_siswa', 'create', APP_URL . '/admin/siswa.php');
    if (!verify_csrf())
        exit;

    if (isset($_POST['semester']))
        $_POST['tahun_ajaran'] = $_POST['semester'];
    $fields = [
        'id_siswa',
        'nama_lengkap',
        'tempat_lahir',
        'tgl_lahir',
        'umur',
        'jenis_kelamin',
        'no_nik',
        'no_kk',
        'no_registrasi_akta',
        'kebutuhan_khusus',
        'anak_ke',
        'alergi',
        'nama_alergi',
        'tinggi_badan',
        'berat_badan',
        'asal_sekolah',
        'alamat_sekolah',
        'nis',
        'nisn',
        'nama_ayah',
        'nama_ibu',
        'alamat',
        'rt',
        'rw',
        'kelurahan',
        'kecamatan',
        'kota',
        'provinsi',
        'kode_pos',
        'lintang',
        'bujur',
        'tempat_tinggal',
        'moda_transportasi',
        'dusun',
        'no_hp',
        'jenjang',
        'tahun_ajaran',
        'semester',
        'nik_ibu',
        'tahun_lahir_ibu',
        'pendidikan_ibu',
        'pekerjaan_ibu',
        'kantor_ibu',
        'jabatan_ibu',
        'penghasilan_ibu',
        'kebutuhan_khusus_ibu',
        'nik_ayah',
        'tahun_lahir_ayah',
        'pendidikan_ayah',
        'pekerjaan_ayah',
        'kantor_ayah',
        'jabatan_ayah',
        'penghasilan_ayah',
        'kebutuhan_khusus_ayah',
        'email',
        'kelas',
        'dapodik'
    ];

    $data = [];
    foreach ($fields as $field) {
        if (in_array($field, ['tgl_lahir'])) {
            $data[$field] = !empty($_POST[$field]) ? $_POST[$field] : null;
        } else {
            $data[$field] = isset($_POST[$field]) ? sanitize($_POST[$field]) : null;
        }
    }

    // Fix Logic: Compile columns and placeholders AFTER handling potential file uploads addition
    $file_fields = ['file_kk', 'file_akta', 'file_ktp_ayah', 'file_ktp_ibu'];

    // Handle File Uploads (Insert)
    $upload_dir = dirname(__DIR__) . '/uploads/documents/';
    if (!file_exists($upload_dir))
        mkdir($upload_dir, 0777, true);

    foreach ($file_fields as $f_field) {
        if (isset($_FILES[$f_field]) && $_FILES[$f_field]['error'] == UPLOAD_ERR_OK) {
            $tmp_name = $_FILES[$f_field]['tmp_name'];
            $name = basename($_FILES[$f_field]['name']);
            $size = $_FILES[$f_field]['size'];
            $type = $_FILES[$f_field]['type'];

            // Validate PDF and Size (500KB = 512000 bytes)
            if ($type != 'application/pdf')
                continue; // Skip invalid type
            if ($size > 512000)
                continue; // Skip too large

            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $new_name = strtoupper(str_replace('file_', '', $f_field)) . '_' . time() . '_' . uniqid() . '.' . $ext;

            if (move_uploaded_file($tmp_name, $upload_dir . $new_name)) {
                $fields[] = $f_field; // Add to fields array
                $data[$f_field] = $new_name; // Add to data array
            }
        }
    }

    $columns = implode(', ', $fields);
    $placeholders = ':' . implode(', :', $fields);

    $sql = "INSERT INTO students ($columns) VALUES ($placeholders)";
    $stmt = $pdo->prepare($sql);

    if ($stmt->execute($data)) {
        redirect(APP_URL . '/admin/siswa.php', 'success', 'Data siswa berhasil ditambahkan!');
    } else {
        redirect(APP_URL . '/admin/siswa.php', 'error', 'Gagal menambahkan data siswa!');
    }
}

// Handle Update Siswa
if (isset($_POST['update_siswa'])) {
    ensure_can('master_siswa', 'update', APP_URL . '/admin/siswa.php');
    if (!verify_csrf())
        exit;

    if (isset($_POST['semester']))
        $_POST['tahun_ajaran'] = $_POST['semester'];
    $id = $_POST['id'];
    $fields = [
        'id_siswa',
        'nama_lengkap',
        'tempat_lahir',
        'tgl_lahir',
        'umur',
        'jenis_kelamin',
        'no_nik',
        'no_kk',
        'no_registrasi_akta',
        'kebutuhan_khusus',
        'anak_ke',
        'alergi',
        'nama_alergi',
        'tinggi_badan',
        'berat_badan',
        'asal_sekolah',
        'alamat_sekolah',
        'nis',
        'nisn',
        'nama_ayah',
        'nama_ibu',
        'alamat',
        'rt',
        'rw',
        'kelurahan',
        'kecamatan',
        'kota',
        'provinsi',
        'kode_pos',
        'lintang',
        'bujur',
        'tempat_tinggal',
        'moda_transportasi',
        'dusun',
        'no_hp',
        'jenjang',
        'tahun_ajaran',
        'semester',
        'nik_ibu',
        'tahun_lahir_ibu',
        'pendidikan_ibu',
        'pekerjaan_ibu',
        'kantor_ibu',
        'jabatan_ibu',
        'penghasilan_ibu',
        'kebutuhan_khusus_ibu',
        'nik_ayah',
        'tahun_lahir_ayah',
        'pendidikan_ayah',
        'pekerjaan_ayah',
        'kantor_ayah',
        'jabatan_ayah',
        'penghasilan_ayah',
        'kebutuhan_khusus_ayah',
        'email',
        'kelas',
        'dapodik'
    ];

    $update_parts = [];
    $data = [':id' => $id];
    foreach ($fields as $field) {
        $update_parts[] = "$field = :$field";
        if (in_array($field, ['tgl_lahir'])) {
            $data[":$field"] = !empty($_POST[$field]) ? $_POST[$field] : null;
        } else {
            $data[":$field"] = isset($_POST[$field]) ? sanitize($_POST[$field]) : null;
        }
    }

    // Handle File Uploads (Update)
    $upload_dir = dirname(__DIR__) . '/uploads/documents/';
    if (!file_exists($upload_dir))
        mkdir($upload_dir, 0777, true);

    $file_fields = ['file_kk', 'file_akta', 'file_ktp_ayah', 'file_ktp_ibu'];

    // Get existing files to delete if replacing
    $stmt_old = $pdo->prepare("SELECT " . implode(',', $file_fields) . " FROM students WHERE id = ?");
    $stmt_old->execute([$id]);
    $old_files = $stmt_old->fetch(PDO::FETCH_ASSOC);

    foreach ($file_fields as $f_field) {
        if (isset($_FILES[$f_field]) && $_FILES[$f_field]['error'] == UPLOAD_ERR_OK) {
            $tmp_name = $_FILES[$f_field]['tmp_name'];
            $name = basename($_FILES[$f_field]['name']);
            $size = $_FILES[$f_field]['size'];
            $type = $_FILES[$f_field]['type'];

            if ($type != 'application/pdf')
                continue; // Warning: Silent fail on invalid type for now
            if ($size > 512000)
                continue;

            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $new_name = strtoupper(str_replace('file_', '', $f_field)) . '_' . time() . '_' . uniqid() . '.' . $ext;

            if (move_uploaded_file($tmp_name, $upload_dir . $new_name)) {
                $update_parts[] = "$f_field = :$f_field";
                $data[":$f_field"] = $new_name;

                // Delete old file
                if (!empty($old_files[$f_field]) && file_exists($upload_dir . $old_files[$f_field])) {
                    unlink($upload_dir . $old_files[$f_field]);
                }
            }
        }
    }

    $sql = "UPDATE students SET " . implode(', ', $update_parts) . " WHERE id = :id";
    $stmt = $pdo->prepare($sql);

    if ($stmt->execute($data)) {
        redirect(APP_URL . '/admin/siswa.php', 'success', 'Data siswa berhasil diperbarui!');
    } else {
        redirect(APP_URL . '/admin/siswa.php', 'error', 'Gagal memperbarui data siswa!');
    }
}

// Handle Delete Siswa
if (isset($_GET['delete'])) {
    ensure_can('master_siswa', 'delete', APP_URL . '/admin/siswa.php');
    $id = $_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM students WHERE id = ?");
    if ($stmt->execute([$id])) {
        redirect(APP_URL . '/admin/siswa.php', 'success', 'Data siswa berhasil dihapus!');
    } else {
        redirect(APP_URL . '/admin/siswa.php', 'error', 'Gagal menghapus data siswa!');
    }
}

// Handle Status Toggle (Aktif/Nonaktif)
// Handle Status Toggle (Aktif/Nonaktif)
if (isset($_POST['toggle_status'])) {
    ensure_can('master_siswa', 'update', APP_URL . '/admin/siswa.php');
    if (!verify_csrf())
        exit;

    $id = $_POST['id'];
    $new_status = $_POST['status'];
    $reason = isset($_POST['reason']) ? trim($_POST['reason']) : null;

    $stmt = $pdo->prepare("UPDATE students SET status = ?, status_reason = ? WHERE id = ?");
    if ($stmt->execute([$new_status, $reason, $id])) {
        redirect(APP_URL . '/admin/siswa.php', 'success', 'Status siswa berhasil diperbarui!');
    } else {
        redirect(APP_URL . '/admin/siswa.php', 'error', 'Gagal memperbarui status siswa!');
    }
}

// Handle Import CSV
if (isset($_POST['import_csv']) && isset($_FILES['csv_file'])) {
    ensure_can('master_siswa', 'create', APP_URL . '/admin/siswa.php');
    if (!verify_csrf())
        exit;

    $file = $_FILES['csv_file']['tmp_name'];
    if (is_uploaded_file($file)) {
        $handle = fopen($file, "r");

        // Detect Delimiter
        $firstLine = fgets($handle);
        $delimiters = [';', ',', "\t"];
        $delimiter = ',';
        foreach ($delimiters as $d) {
            if (strpos($firstLine, $d) !== false) {
                $delimiter = $d;
                break;
            }
        }
        rewind($handle);

        $header = fgetcsv($handle, 0, $delimiter);
        $fields = [
            'id_siswa',
            'nama_lengkap',
            'tempat_lahir',
            'tgl_lahir',
            'umur',
            'jenis_kelamin',
            'no_nik',
            'no_kk',
            'no_registrasi_akta',
            'kebutuhan_khusus',
            'anak_ke',
            'alergi',
            'nama_alergi',
            'tinggi_badan',
            'berat_badan',
            'asal_sekolah',
            'alamat_sekolah',
            'nis',
            'nisn',
            'nama_ayah',
            'nama_ibu',
            'alamat',
            'rt',
            'rw',
            'kelurahan',
            'kecamatan',
            'kota',
            'provinsi',
            'kode_pos',
            'lintang',
            'bujur',
            'tempat_tinggal',
            'moda_transportasi',
            'dusun',
            'no_hp',
            'jenjang',
            'tahun_ajaran',
            'semester',
            'nik_ibu',
            'tahun_lahir_ibu',
            'pendidikan_ibu',
            'pekerjaan_ibu',
            'kantor_ibu',
            'jabatan_ibu',
            'penghasilan_ibu',
            'kebutuhan_khusus_ibu',
            'nik_ayah',
            'tahun_lahir_ayah',
            'pendidikan_ayah',
            'pekerjaan_ayah',
            'kantor_ayah',
            'jabatan_ayah',
            'penghasilan_ayah',
            'kebutuhan_khusus_ayah',
            'email',
            'kelas',
            'dapodik'
        ];

        $count = 0;
        $errors = 0;
        while (($row = fgetcsv($handle, 0, $delimiter)) !== FALSE) {
            if (count($row) < 2)
                continue; // Skip empty rows

            $data = [];
            foreach ($fields as $index => $field) {
                $val = isset($row[$index]) ? trim($row[$index]) : null;
                // Basic conversion for dates
                if ($field == 'tgl_lahir' && !empty($val)) {
                    $val = date('Y-m-d', strtotime($val));
                }
                $data[$field] = $val;
            }

            // check if id_siswa already exists
            $stmt = $pdo->prepare("SELECT id FROM students WHERE id_siswa = ?");
            $stmt->execute([$data['id_siswa']]);
            if ($stmt->fetch()) {
                // Update
                $update_parts = [];
                $params = [':id_siswa_key' => $data['id_siswa']];
                foreach ($fields as $f) {
                    if ($f == 'id_siswa')
                        continue;
                    $update_parts[] = "$f = :$f";
                    $params[":$f"] = $data[$f];
                }
                $sql = "UPDATE students SET " . implode(', ', $update_parts) . " WHERE id_siswa = :id_siswa_key";
                $pdo->prepare($sql)->execute($params);
            } else {
                // Insert
                $columns = implode(', ', $fields);
                $placeholders = ':' . implode(', :', $fields);
                $sql = "INSERT INTO students ($columns) VALUES ($placeholders)";
                $pdo->prepare($sql)->execute($data);
            }
            $count++;
        }
        fclose($handle);
        redirect(APP_URL . '/admin/siswa.php', 'success', "$count data siswa berhasil diproses!");
    }
}

// Data Handling - Pagination & Filters
$tab = $_GET['tab'] ?? 'aktif';
$display_status = ($tab == 'nonaktif') ? 'Nonaktif' : 'Aktif';

$search = $_GET['search'] ?? '';
$filter_jenjang = $_GET['jenjang'] ?? '';
$filter_kelas = $_GET['kelas'] ?? '';
$limit = $_GET['limit'] ?? '25';
$page = $_GET['page'] ?? 1;
$offset = ($page - 1) * (int) $limit;

if (!empty($effective_scope_jenjang) && !empty($filter_jenjang)) {
    if (!in_array(normalize_education_scope($filter_jenjang), $effective_scope_jenjang, true)) {
        $filter_jenjang = '';
    }
}

// Fetch unique classes for dropdown
$stmt_classes = $pdo->prepare("SELECT DISTINCT kelas FROM students WHERE kelas IS NOT NULL AND kelas != ''" . $student_scope['sql'] . " ORDER BY kelas ASC");
$stmt_classes->execute($student_scope['params']);
$class_options = $stmt_classes->fetchAll(PDO::FETCH_COLUMN);

// Query Builder
$conditions = ["status = ?"];
$params = [$display_status];

if (!empty($search)) {
    $conditions[] = "(nama_lengkap LIKE ? OR id_siswa LIKE ? OR nis LIKE ? OR nisn LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($filter_jenjang)) {
    $conditions[] = "jenjang = ?";
    $params[] = $filter_jenjang;
}

if (!empty($filter_kelas)) {
    $conditions[] = "kelas = ?";
    $params[] = $filter_kelas;
}

$where_clause = implode(" AND ", $conditions);
$scope_clause = $student_scope['sql'];

$query_count = "SELECT COUNT(*) FROM students WHERE $where_clause" . $scope_clause;
$query_data = "SELECT * FROM students WHERE $where_clause" . $scope_clause . " ORDER BY nama_lengkap ASC";
$query_params = array_merge($params, $student_scope['params']);

// Execute Count
$stmt_count = $pdo->prepare($query_count);
$index = 1;
foreach ($query_params as $val) {
    $stmt_count->bindValue($index++, $val);
}
$stmt_count->execute();
$total_data = $stmt_count->fetchColumn();
$total_pages = ($limit == 'all') ? 1 : ceil($total_data / (int) $limit);

// Execute Data
if ($limit !== 'all') {
    $query_data .= " LIMIT ? OFFSET ?";
}
$stmt_data = $pdo->prepare($query_data);
$index = 1;
foreach ($query_params as $val) {
    $stmt_data->bindValue($index++, $val);
}
if ($limit !== 'all') {
    $stmt_data->bindValue($index++, (int) $limit, PDO::PARAM_INT);
    $stmt_data->bindValue($index++, (int) $offset, PDO::PARAM_INT);
}
$stmt_data->execute();
$students = $stmt_data->fetchAll();

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Manajemen Siswa</h1>
        <p class="text-gray-500">Kelola data seluruh siswa dan peserta didik.</p>
    </div>
    <div class="flex flex-wrap gap-3">
        <?php if ($can_siswa_create): ?>
            <button onclick="openModal('modalImport')"
                class="bg-emerald-500 hover:bg-emerald-600 text-white font-semibold py-3 px-6 rounded-2xl shadow-lg shadow-emerald-500/20 active:scale-95 transition-all flex items-center">
                <i class="fas fa-file-import mr-2"></i> Import CSV
            </button>
            <button onclick="openModal('modalTambah')"
                class="bg-blue-500 hover:bg-blue-600 text-white font-semibold py-3 px-6 rounded-2xl shadow-lg shadow-blue-500/20 active:scale-95 transition-all flex items-center">
                <i class="fas fa-plus mr-2"></i> Tambah Siswa
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Tabs & Controls -->
<div class="flex flex-col md:flex-row justify-between items-center mb-6 gap-4">
    <!-- Tabs -->
    <div class="flex space-x-1 bg-white p-1 rounded-2xl shadow-sm border border-gray-100 w-full md:w-auto">
        <a href="?tab=aktif&limit=<?= $limit ?>"
            class="flex-1 md:w-40 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'aktif' ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
            Siswa Aktif
        </a>
        <a href="?tab=nonaktif&limit=<?= $limit ?>"
            class="flex-1 md:w-40 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'nonaktif' ? 'bg-red-500 text-white shadow-lg shadow-red-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
            Non Aktif
        </a>
    </div>
</div>

<!-- Controls: Search & Filters -->
<div class="bg-white p-6 rounded-[2rem] shadow-sm border border-gray-100 mb-8">
    <form action="" method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="relative group md:col-span-2">
            <i
                class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 group-focus-within:text-blue-500 transition-colors"></i>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                placeholder="Cari nama, ID, NIS, atau NISN..."
                class="w-full pl-12 pr-4 py-3 bg-gray-50 border border-gray-100 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm font-medium">
        </div>
        <div>
            <select name="jenjang" onchange="this.form.submit()"
                class="w-full px-4 py-3 bg-gray-50 border border-gray-100 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm font-medium">
                <option value="">-- Semua Jenjang --</option>
                <?php foreach ($jenjang_options as $opt): ?>
                    <option value="<?= $opt ?>" <?= $filter_jenjang == $opt ? 'selected' : '' ?>>
                        <?= $opt ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <select name="kelas" onchange="this.form.submit()"
                class="w-full px-4 py-3 bg-gray-50 border border-gray-100 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm font-medium">
                <option value="">-- Semua Kelas --</option>
                <?php foreach ($class_options as $opt): ?>
                    <option value="<?= $opt ?>" <?= $filter_kelas == $opt ? 'selected' : '' ?>>
                        <?= $opt ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</div>

<!-- Table View -->
<div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left">
            <thead>
                <tr class="bg-gray-50/50 border-b border-gray-100">
                    <th class="px-8 py-5 text-[11px] font-black text-gray-400 uppercase tracking-widest">Siswa</th>
                    <th class="px-8 py-5 text-[11px] font-black text-gray-400 uppercase tracking-widest">Identitas</th>
                    <th class="px-8 py-5 text-[11px] font-black text-gray-400 uppercase tracking-widest">Akademik</th>
                    <th class="px-8 py-5 text-[11px] font-black text-gray-400 uppercase tracking-widest">Dokumen</th>
                    <th class="px-8 py-5 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                        Dapodik</th>
                    <?php if ($tab == 'nonaktif'): ?>
                        <th class="px-8 py-5 text-[11px] font-black text-gray-400 uppercase tracking-widest">Keterangan</th>
                    <?php endif; ?>
                    <th class="px-8 py-5 text-[11px] font-black text-gray-400 uppercase tracking-widest text-center">
                        Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                <?php if (empty($students)): ?>
                    <tr>
                        <td colspan="6" class="px-8 py-20 text-center">
                            <i class="fas fa-user-graduate text-6xl text-gray-100 mb-4 block"></i>
                            <p class="text-gray-400 font-medium">Tidak ada data siswa ditemukan.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($students as $s): ?>
                        <tr class="hover:bg-blue-50/30 transition-colors group">
                            <td class="px-8 py-5">
                                <div class="flex items-center space-x-4">
                                    <div
                                        class="w-12 h-12 rounded-2xl <?= $tab == 'aktif' ? 'bg-gradient-to-br from-blue-50 to-blue-100/50 text-blue-500' : 'bg-gradient-to-br from-gray-50 to-gray-100 text-gray-500' ?> flex items-center justify-center font-bold text-lg shadow-sm">
                                        <?= substr($s['nama_lengkap'], 0, 1) ?>
                                    </div>
                                    <div>
                                        <p class="font-bold text-gray-800 group-hover:text-blue-600 transition-colors">
                                            <?= $s['nama_lengkap'] ?>
                                        </p>
                                        <p class="text-xs text-gray-400 font-medium">
                                            <?= $s['jenis_kelamin'] ?>
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-8 py-5">
                                <div class="space-y-1">
                                    <p class="text-[11px] text-gray-400 font-medium">NIS: <span
                                            class="text-blue-500 font-bold"><?= $s['nis'] ?? '-' ?></span></p>
                                    <p class="text-[11px] text-gray-400 font-medium">NISN: <span
                                            class="font-bold"><?= $s['nisn'] ?? '-' ?></span></p>
                                </div>
                            </td>
                            <td class="px-8 py-5">
                                <span
                                    class="px-3 py-1 bg-blue-50 text-blue-600 rounded-lg text-[10px] font-black uppercase tracking-tighter">
                                    <?= $s['jenjang'] ?>
                                </span>
                                <span
                                    class="px-3 py-1 bg-gray-50 text-gray-600 rounded-lg text-[10px] font-black uppercase tracking-tighter ml-1">Kelas
                                    <?= $s['kelas'] ?>
                                </span>
                            </td>
                            <td class="px-8 py-5">
                                <div class="grid grid-cols-2 gap-1.5 w-20">
                                    <?php if (!empty($s['file_kk'])): ?>
                                        <button
                                            onclick="viewDocument('<?= APP_URL ?>/uploads/documents/<?= $s['file_kk'] ?>', 'Kartu Keluarga')"
                                            class="w-9 h-9 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center font-bold text-[10px] hover:bg-blue-500 hover:text-white transition-all shadow-sm"
                                            title="Kartu Keluarga">
                                            KK
                                        </button>
                                    <?php else: ?>
                                        <div class="w-9 h-9 rounded-lg bg-gray-50 text-gray-300 flex items-center justify-center font-bold text-[10px] border border-dashed border-gray-200"
                                            title="KK Belum Ada">KK</div>
                                    <?php endif; ?>
                                    <?php if (!empty($s['file_akta'])): ?>
                                        <button
                                            onclick="viewDocument('<?= APP_URL ?>/uploads/documents/<?= $s['file_akta'] ?>', 'Akta Kelahiran')"
                                            class="w-9 h-9 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold text-[10px] hover:bg-emerald-500 hover:text-white transition-all shadow-sm"
                                            title="Akta Kelahiran">
                                            AK
                                        </button>
                                    <?php else: ?>
                                        <div class="w-9 h-9 rounded-lg bg-gray-50 text-gray-300 flex items-center justify-center font-bold text-[10px] border border-dashed border-gray-200"
                                            title="Akta Belum Ada">AK</div>
                                    <?php endif; ?>
                                    <?php if (!empty($s['file_ktp_ayah'])): ?>
                                        <button
                                            onclick="viewDocument('<?= APP_URL ?>/uploads/documents/<?= $s['file_ktp_ayah'] ?>', 'KTP Ayah')"
                                            class="w-9 h-9 rounded-lg bg-slate-50 text-slate-600 flex items-center justify-center font-bold text-[10px] hover:bg-slate-500 hover:text-white transition-all shadow-sm"
                                            title="KTP Ayah">
                                            AY
                                        </button>
                                    <?php else: ?>
                                        <div class="w-9 h-9 rounded-lg bg-gray-50 text-gray-300 flex items-center justify-center font-bold text-[10px] border border-dashed border-gray-200"
                                            title="KTP Ayah Belum Ada">AY</div>
                                    <?php endif; ?>
                                    <?php if (!empty($s['file_ktp_ibu'])): ?>
                                        <button
                                            onclick="viewDocument('<?= APP_URL ?>/uploads/documents/<?= $s['file_ktp_ibu'] ?>', 'KTP Ibu')"
                                            class="w-9 h-9 rounded-lg bg-pink-50 text-pink-500 flex items-center justify-center font-bold text-[10px] hover:bg-pink-500 hover:text-white transition-all shadow-sm"
                                            title="KTP Ibu">
                                            IB
                                        </button>
                                    <?php else: ?>
                                        <div class="w-9 h-9 rounded-lg bg-gray-50 text-gray-300 flex items-center justify-center font-bold text-[10px] border border-dashed border-gray-200"
                                            title="KTP Ibu Belum Ada">IB</div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-8 py-5 text-center">
                                <?php
                                $dapodik_status = strtolower(trim($s['dapodik'] ?? ''));
                                $is_dapodik = in_array($dapodik_status, ['sudah', 'ya', 'yes', '1', 'true', 'terdaftar']);
                                ?>
                                <?php if ($is_dapodik): ?>
                                    <span
                                        class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-50 text-emerald-600 rounded-lg text-[10px] font-black uppercase tracking-tight border border-emerald-100">
                                        <i class="fas fa-check-circle"></i> Sudah
                                    </span>
                                <?php else: ?>
                                    <span
                                        class="inline-flex items-center gap-1 px-3 py-1.5 bg-rose-50 text-rose-500 rounded-lg text-[10px] font-black uppercase tracking-tight border border-rose-100">
                                        <i class="fas fa-times-circle"></i> Belum
                                    </span>
                                <?php endif; ?>
                            </td>
                            <?php if ($tab == 'nonaktif'): ?>
                                <td class="px-8 py-5">
                                    <p
                                        class="text-xs font-semibold text-gray-600 bg-yellow-50 px-3 py-2 rounded-lg border border-yellow-100 inline-block max-w-[200px] leading-relaxed">
                                        <?= !empty($s['status_reason']) ? htmlspecialchars($s['status_reason']) : '-' ?>
                                    </p>
                                </td>
                            <?php endif; ?>
                            <td class="px-8 py-5">
                                <div class="flex justify-center space-x-2">
                                    <?php if ($can_siswa_update): ?>
                                        <button onclick='editSiswa(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                            class="w-10 h-10 flex items-center justify-center rounded-xl bg-blue-50 text-blue-500 hover:bg-blue-500 hover:text-white transition-all shadow-sm">
                                            <i class="fas fa-edit text-xs"></i>
                                        </button>

                                        <?php if ($s['status'] == 'Aktif'): ?>
                                            <button
                                                onclick="toggleStatus(<?= $s['id'] ?>, 'Nonaktif', '<?= addslashes($s['nama_lengkap']) ?>')"
                                                class="w-10 h-10 flex items-center justify-center rounded-xl bg-yellow-50 text-yellow-500 hover:bg-yellow-500 hover:text-white transition-all shadow-sm"
                                                title="Nonaktifkan Siswa">
                                                <i class="fas fa-user-slash text-xs"></i>
                                            </button>
                                        <?php else: ?>
                                            <button
                                                onclick="toggleStatus(<?= $s['id'] ?>, 'Aktif', '<?= addslashes($s['nama_lengkap']) ?>')"
                                                class="w-10 h-10 flex items-center justify-center rounded-xl bg-emerald-50 text-emerald-500 hover:bg-emerald-500 hover:text-white transition-all shadow-sm"
                                                title="Aktifkan Siswa">
                                                <i class="fas fa-user-check text-xs"></i>
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <?php if ($can_siswa_delete): ?>
                                        <button onclick="deleteSiswa(<?= $s['id'] ?>, '<?= addslashes($s['nama_lengkap']) ?>')"
                                            class="w-10 h-10 flex items-center justify-center rounded-xl bg-rose-50 text-rose-500 hover:bg-rose-500 hover:text-white transition-all shadow-sm">
                                            <i class="fas fa-trash text-xs"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <!-- Pagination Area -->
    <?php if ($total_pages > 1): ?>
        <div
            class="px-8 py-6 bg-gray-50/50 border-t border-gray-100 flex flex-col md:flex-row justify-between items-center gap-4">
            <p class="text-xs text-gray-400 font-medium">Menampilkan
                <?= count($students) ?> dari
                <?= $total_data ?> data siswa
            </p>
            <div class="flex items-center space-x-2">
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page - 1 ?>&search=<?= $search ?>&jenjang=<?= $filter_jenjang ?>&kelas=<?= $filter_kelas ?>&limit=<?= $limit ?>"
                        class="w-8 h-8 flex items-center justify-center rounded-lg bg-white border border-gray-200 text-gray-500 hover:bg-blue-500 hover:text-white transition-all">
                        <i class="fas fa-chevron-left text-[10px]"></i>
                    </a>
                <?php endif; ?>

                <?php
                $start = max(1, $page - 2);
                $end = min($total_pages, $page + 2);
                for ($i = $start; $i <= $end; $i++): ?>
                    <a href="?page=<?= $i ?>&search=<?= $search ?>&jenjang=<?= $filter_jenjang ?>&kelas=<?= $filter_kelas ?>&limit=<?= $limit ?>"
                        class="w-8 h-8 flex items-center justify-center rounded-lg font-bold text-[11px] transition-all <?= $i == $page ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/20 border-transparent' : 'bg-white border border-gray-200 text-gray-500 hover:border-blue-500 hover:text-blue-500' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $total_pages): ?>
                    <a href="?page=<?= $page + 1 ?>&search=<?= $search ?>&jenjang=<?= $filter_jenjang ?>&kelas=<?= $filter_kelas ?>&limit=<?= $limit ?>"
                        class="w-8 h-8 flex items-center justify-center rounded-lg bg-white border border-gray-200 text-gray-500 hover:bg-blue-500 hover:text-white transition-all">
                        <i class="fas fa-chevron-right text-[10px]"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Import CSV -->
<div id="modalImport" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity"
            onclick="closeModal('modalImport')"></div>

        <!-- Centered Card Design -->
        <div class="relative bg-white rounded-[2.5rem] w-full max-w-lg p-10 shadow-2xl animate-scale-up text-center">
            <!-- Icon -->
            <div
                class="w-24 h-24 rounded-[2rem] bg-emerald-50 text-emerald-500 flex items-center justify-center text-4xl mx-auto mb-6 shadow-sm">
                <i class="fas fa-file-csv"></i>
            </div>

            <!-- Text -->
            <h3 class="text-2xl font-black text-gray-800 mb-3 tracking-tight">Import Data Siswa</h3>
            <p class="text-gray-400 font-medium text-sm leading-relaxed mb-8 px-4">
                Pastikan file CSV Anda mengikuti format template yang disediakan untuk menghindari error.
            </p>

            <form action="" method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <!-- File Input (Dashed Box) -->
                <div class="mb-4">
                    <label
                        class="flex flex-col items-center justify-center w-full h-32 border-2 border-dashed border-gray-200 rounded-3xl cursor-pointer hover:bg-emerald-50/30 hover:border-emerald-300 transition-all group relative overflow-hidden">
                        <div class="flex flex-col items-center justify-center pt-5 pb-6 relative z-10">
                            <i
                                class="fas fa-cloud-upload-alt text-2xl text-gray-300 group-hover:text-emerald-500 mb-3 transition-colors transform group-hover:scale-110 duration-300"></i>
                            <p class="text-sm text-gray-400 font-bold group-hover:text-emerald-600 transition-colors">
                                Pilih File CSV</p>
                        </div>
                        <input type="file" name="csv_file" accept=".csv" required class="hidden"
                            onchange="updateFileName(this)">
                    </label>
                    <p id="fileNameDisplay" class="text-xs text-emerald-600 font-bold mt-3 min-h-[1.25rem]"></p>
                </div>

                <!-- Download Template -->
                <a href="<?= APP_URL ?>/admin/download_template_siswa.php"
                    class="inline-flex items-center text-blue-500 font-bold text-xs hover:text-blue-600 mb-10 transition-colors bg-blue-50/50 px-4 py-2 rounded-full border border-blue-100/50 hover:bg-blue-50">
                    <i class="fas fa-download mr-2"></i> Download Template CSV
                </a>

                <!-- Buttons -->
                <div class="flex justify-center gap-4 border-t border-gray-100 pt-8">
                    <button type="button" onclick="closeModal('modalImport')"
                        class="px-8 py-4 rounded-2xl font-bold text-gray-400 hover:text-gray-600 hover:bg-gray-50 transition-all text-xs uppercase tracking-wider">
                        Batal
                    </button>
                    <button type="submit" name="import_csv" <?= !$can_siswa_create ? 'disabled class="px-10 py-4 rounded-2xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed text-xs uppercase tracking-wider"' : 'class="px-10 py-4 rounded-2xl bg-emerald-500 text-white font-bold shadow-xl shadow-emerald-500/20 hover:bg-emerald-600 transition-all transform active:scale-95 text-xs uppercase tracking-wider"' ?>>
                        Proses Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function updateFileName(input) {
        const display = document.getElementById('fileNameDisplay');
        if (input.files && input.files[0]) {
            display.textContent = input.files[0].name;
            display.classList.remove('text-red-500');
            display.classList.add('text-emerald-600');
        } else {
            display.textContent = '';
        }
    }
</script>
</div>

<!-- Modal Document Viewer -->
<div id="modalDokumen" class="fixed inset-0 z-[110] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/80 backdrop-blur-sm transition-opacity"
            onclick="closeModal('modalDokumen')"></div>
        <div
            class="relative bg-white rounded-[2rem] shadow-2xl w-full max-w-7xl h-[85vh] overflow-hidden animate-scale-up flex flex-col">
            <div class="px-8 py-5 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
                <div class="flex items-center space-x-3">
                    <div
                        class="w-10 h-10 rounded-xl bg-slate-500 text-white flex items-center justify-center text-lg shadow-lg shadow-slate-500/20">
                        <i class="fas fa-file-pdf"></i>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-gray-800" id="docTitle">Document Preview</h3>
                        <p class="text-xs text-gray-400 font-medium">Mode Pratinjau Dokuman</p>
                    </div>
                </div>
                <button type="button" onclick="closeModal('modalDokumen')"
                    class="text-gray-400 hover:text-gray-600 p-2 transition-colors">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="flex-1 bg-gray-100 p-4">
                <iframe id="docFrame" src="" class="w-full h-full rounded-xl border border-gray-200 bg-white"></iframe>
            </div>
        </div>
    </div>
</div>

</div>
</div>

<!-- Modal Status Reason -->
<div id="modalStatus" class="fixed inset-0 z-[120] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity"
            onclick="closeModal('modalStatus')"></div>
        <div class="relative bg-white rounded-[2rem] shadow-2xl w-full max-w-md overflow-hidden animate-scale-up">
            <form action="" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="toggle_status" value="true">
                <input type="hidden" name="id" id="status_id">
                <input type="hidden" name="status" id="status_val">

                <div class="p-8 text-center">
                    <div
                        class="w-16 h-16 rounded-full bg-yellow-100 text-yellow-500 flex items-center justify-center text-2xl mx-auto mb-6">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-800 mb-2">Konfirmasi Nonaktif</h3>
                    <p class="text-gray-500 text-sm mb-6">Mohon berikan alasan untuk menonaktifkan siswa ini.</p>

                    <div class="text-left mb-6">
                        <label
                            class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Keterangan
                            / Alasan</label>
                        <textarea name="reason" rows="3" required
                            placeholder="Contoh: Pindah Sekolah, Lulus, Dikeluarkan, dll..."
                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-yellow-500/10 focus:border-yellow-500 outline-none transition-all text-sm font-semibold text-gray-700 placeholder-gray-300 resize-none"></textarea>
                    </div>

                    <div class="flex space-x-3">
                        <button type="button" onclick="closeModal('modalStatus')"
                            class="flex-1 py-3 font-bold text-gray-400 hover:text-gray-600">BATAL</button>
                        <button type="submit"
                            class="flex-1 py-3 bg-yellow-500 text-white font-bold rounded-2xl shadow-lg shadow-yellow-500/20 active:scale-95 transition-all">SIMPAN</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Tambah / Edit Siswa -->
<div id="modalTambah" class="fixed inset-0 z-[60] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity"
            onclick="closeModal('modalTambah')"></div>
        <div
            class="relative transform overflow-hidden rounded-[2.5rem] bg-white text-left shadow-2xl transition-all sm:w-full sm:max-w-6xl animate-scale-up">
            <form action="" method="POST" id="formSiswa" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="id" id="edit_id">
                <div class="px-8 pt-8 pb-6 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
                    <div class="flex items-center space-x-4">
                        <div
                            class="w-12 h-12 rounded-2xl bg-blue-500 text-white flex items-center justify-center text-xl shadow-lg shadow-blue-500/20">
                            <i class="fas fa-user-graduate" id="modalIcon"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-gray-800 tracking-tight" id="modalTitle">Tambah Siswa
                                Baru
                            </h3>
                            <p class="text-sm text-gray-400 font-medium mt-1">Lengkapi data akademik dan personal
                                siswa.
                            </p>
                        </div>
                    </div>
                    <button type="button" onclick="closeModal('modalTambah')"
                        class="text-gray-400 hover:text-gray-600 p-2 transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>

                <div class="px-10 py-8 max-h-[75vh] overflow-y-auto bg-white">
                    <div class="space-y-12">
                        <!-- Identitas Utama -->
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-10">
                            <div class="lg:col-span-1">
                                <h4 class="text-sm font-black text-blue-500 uppercase tracking-widest mb-4">1.
                                    Identitas
                                    Inti</h4>
                                <p class="text-xs text-gray-400 leading-relaxed">Data dasar siswa untuk keperluan
                                    administrasi dan identifikasi sistem.</p>
                            </div>
                            <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="md:col-span-2">
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Nama
                                        Lengkap Sesuai Akta</label>
                                    <input type="text" name="nama_lengkap" id="nama_lengkap" required
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-bold text-gray-700">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">ID
                                        Siswa Internal</label>
                                    <input type="text" name="id_siswa" id="tambah_id_siswa" readonly
                                        class="w-full px-5 py-4 bg-gray-100 border border-gray-100 rounded-2xl outline-none text-sm font-bold text-blue-600">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Kelas</label>
                                    <input type="text" name="kelas" id="kelas" placeholder="Contoh: 1A" required
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">NIS</label>
                                    <input type="text" name="nis" id="nis"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">NISN</label>
                                    <input type="text" name="nisn" id="nisn"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Jenjang</label>
                                    <select name="jenjang" id="jenjang" required
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-semibold">
                                        <option value="">-- Pilih Jenjang --</option>
                                        <?php foreach ($jenjang_options as $opt): ?>
                                            <option value="<?= $opt ?>"><?= $opt ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Jenis
                                        Kelamin</label>
                                    <select name="jenis_kelamin" id="jenis_kelamin" required
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-semibold">
                                        <option value="Laki-laki">Laki-laki</option>
                                        <option value="Perempuan">Perempuan</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Kelahiran & Fisik -->
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-10">
                            <div class="lg:col-span-1">
                                <h4 class="text-sm font-black text-emerald-500 uppercase tracking-widest mb-4">2.
                                    Kelahiran & Kondisi Fisik</h4>
                                <p class="text-xs text-gray-400 leading-relaxed">Informasi medis dasar dan data
                                    kelahiran sesuai dokumen kependudukan.</p>
                            </div>
                            <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Tempat
                                        Lahir</label>
                                    <input type="text" name="tempat_lahir" id="tempat_lahir"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-emerald-500/10 focus:border-emerald-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Tanggal
                                        Lahir</label>
                                    <input type="date" name="tgl_lahir" id="tgl_lahir"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-emerald-500/10 focus:border-emerald-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Umur
                                        (Tahun)</label>
                                    <input type="number" name="umur" id="umur"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-emerald-500/10 focus:border-emerald-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">No
                                        NIK Siswa</label>
                                    <input type="text" name="no_nik" id="no_nik"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-emerald-500/10 focus:border-emerald-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Anak
                                        Ke-</label>
                                    <input type="number" name="anak_ke" id="anak_ke"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-emerald-500/10 focus:border-emerald-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Kebutuhan
                                        Khusus</label>
                                    <input type="text" name="kebutuhan_khusus" id="kebutuhan_khusus"
                                        placeholder="Kosongkan jika tidak ada"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-emerald-500/10 focus:border-emerald-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label
                                            class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Tinggi
                                            (cm)</label>
                                        <input type="number" name="tinggi_badan" id="tinggi_badan"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-emerald-500/10 focus:border-emerald-500 outline-none transition-all text-sm font-semibold">
                                    </div>
                                    <div>
                                        <label
                                            class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Berat
                                            (kg)</label>
                                        <input type="number" name="berat_badan" id="berat_badan"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-emerald-500/10 focus:border-emerald-500 outline-none transition-all text-sm font-semibold">
                                    </div>
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Alergi
                                        & Nama Alergi</label>
                                    <div class="flex space-x-2">
                                        <select name="alergi" id="alergi"
                                            class="w-24 px-4 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-semibold">
                                            <option value="Tidak">Tidak</option>
                                            <option value="Ada">Ada</option>
                                        </select>
                                        <input type="text" name="nama_alergi" id="nama_alergi"
                                            placeholder="Nama alergi..."
                                            class="flex-1 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-emerald-500/10 focus:border-emerald-500 outline-none transition-all text-sm font-semibold">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Data Akademik & Sekolah Asal -->
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-10">
                            <div class="lg:col-span-1">
                                <h4 class="text-sm font-black text-purple-500 uppercase tracking-widest mb-4">3.
                                    Data
                                    Akademik</h4>
                                <p class="text-xs text-gray-400 leading-relaxed">Status kependidikan terakhir dan
                                    sinkronisasi data Dapodik Kemendikbud.</p>
                            </div>
                            <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Asal
                                        Sekolah</label>
                                    <input type="text" name="asal_sekolah" id="asal_sekolah"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-purple-500/10 focus:border-purple-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Tahun
                                        Ajaran / Semester</label>
                                    <div class="flex space-x-2">
                                        <!-- Merged Field: Semester Acts as both -->
                                        <input type="text" name="semester" id="semester" value="<?= $semester_active ?>"
                                            readonly
                                            class="w-full px-5 py-4 bg-gray-100 border border-gray-100 rounded-2xl text-sm font-semibold text-gray-500 cursor-not-allowed">
                                    </div>
                                </div>
                                <div class="md:col-span-2">
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Status
                                        Dapodik</label>
                                    <select name="dapodik" id="dapodik"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-purple-500/10 focus:border-purple-500 outline-none transition-all text-sm font-semibold">
                                        <option value="">-- Pilih Status --</option>
                                        <option value="Terdaftar">Terdaftar</option>
                                        <option value="Belum Terdaftar">Belum Terdaftar</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Domisili & Transport -->
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-10">
                            <div class="lg:col-span-1">
                                <h4 class="text-sm font-black text-orange-500 uppercase tracking-widest mb-4">4.
                                    Alamat
                                    & Kontak</h4>
                                <p class="text-xs text-gray-400 leading-relaxed">Detail lokasi tempat tinggal dan
                                    moda
                                    transportasi yang digunakan sehari-hari.</p>
                            </div>
                            <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="md:col-span-2">
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Alamat
                                        Lengkap</label>
                                    <textarea name="alamat" id="alamat" rows="2"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all text-sm font-semibold"></textarea>
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Kelurahan
                                        / Kecamatan</label>
                                    <div class="flex space-x-2">
                                        <input type="text" name="kelurahan" id="kelurahan" placeholder="Kelurahan"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all text-sm font-semibold">
                                        <input type="text" name="kecamatan" id="kecamatan" placeholder="Kecamatan"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all text-sm font-semibold">
                                    </div>
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Kota
                                        / Provinsi</label>
                                    <div class="flex space-x-2">
                                        <input type="text" name="kota" id="kota" placeholder="Kota"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all text-sm font-semibold">
                                        <input type="text" name="provinsi" id="provinsi" placeholder="Provinsi"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all text-sm font-semibold">
                                    </div>
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">No
                                        HP & Email</label>
                                    <div class="flex space-x-2">
                                        <input type="text" name="no_hp" id="no_hp" placeholder="No HP"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all text-sm font-semibold">
                                        <input type="email" name="email" id="email" placeholder="Email"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all text-sm font-semibold">
                                    </div>
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Moda
                                        Transport & Jarak</label>
                                    <div class="flex space-x-2">
                                        <input type="text" name="moda_transportasi" id="moda_transportasi"
                                            placeholder="Motor/Kaki"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all text-sm font-semibold">
                                        <input type="text" name="kode_pos" id="kode_pos" placeholder="Kode Pos"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 outline-none transition-all text-sm font-semibold">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Data Orang Tua (Ayah) -->
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-10">
                            <div class="lg:col-span-1">
                                <h4 class="text-sm font-black text-slate-700 uppercase tracking-widest mb-4">5.
                                    Identitas Ayah Kandung</h4>
                                <p class="text-xs text-gray-400 leading-relaxed">Informasi lengkap wali murid atau
                                    ayah
                                    kandung untuk pendataan Dapodik.</p>
                            </div>
                            <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="md:col-span-2">
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Nama
                                        Lengkap Ayah</label>
                                    <input type="text" name="nama_ayah" id="nama_ayah"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-slate-500/10 focus:border-slate-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">NIK
                                        Ayah</label>
                                    <input type="text" name="nik_ayah" id="nik_ayah"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-slate-500/10 focus:border-slate-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Tahun
                                        Lahir & Pendidikan</label>
                                    <div class="flex space-x-2">
                                        <input type="text" name="tahun_lahir_ayah" id="tahun_lahir_ayah"
                                            placeholder="YYYY"
                                            class="w-24 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-semibold">
                                        <input type="text" name="pendidikan_ayah" id="pendidikan_ayah"
                                            placeholder="S1/SMA/dll"
                                            class="flex-1 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-semibold">
                                    </div>
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Pekerjaan
                                        & Jabatan</label>
                                    <div class="flex space-x-2">
                                        <select name="pekerjaan_ayah" id="pekerjaan_ayah"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-semibold">
                                            <option value="">-- Pekerjaan --</option>
                                            <?php foreach ($occupation_options as $opt): ?>
                                                <option value="<?= $opt ?>"><?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="text" name="jabatan_ayah" id="jabatan_ayah"
                                            placeholder="Jabatan (Opsional)"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-semibold">
                                    </div>
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Penghasilan
                                        Per Bulan</label>
                                    <select name="penghasilan_ayah" id="penghasilan_ayah"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-semibold">
                                        <option value="">-- Pilih Rentang Gaji --</option>
                                        <?php foreach ($salary_options as $opt): ?>
                                            <option value="<?= $opt ?>"><?= $opt ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Data Orang Tua (Ibu) -->
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-10">
                            <div class="lg:col-span-1">
                                <h4 class="text-sm font-black text-rose-500 uppercase tracking-widest mb-4">6.
                                    Identitas
                                    Ibu Kandung</h4>
                                <p class="text-xs text-gray-400 leading-relaxed">Informasi lengkap ibu kandung untuk
                                    keperluan database sekolah dan laporan.</p>
                            </div>
                            <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-6 pb-12">
                                <div class="md:col-span-2">
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Nama
                                        Lengkap Ibu</label>
                                    <input type="text" name="nama_ibu" id="nama_ibu"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-rose-500/10 focus:border-rose-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">NIK
                                        Ibu</label>
                                    <input type="text" name="nik_ibu" id="nik_ibu"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-rose-500/10 focus:border-rose-500 outline-none transition-all text-sm font-semibold">
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Tahun
                                        Lahir & Pendidikan</label>
                                    <div class="flex space-x-2">
                                        <input type="text" name="tahun_lahir_ibu" id="tahun_lahir_ibu"
                                            placeholder="YYYY"
                                            class="w-24 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-semibold">
                                        <input type="text" name="pendidikan_ibu" id="pendidikan_ibu"
                                            placeholder="S1/SMA/dll"
                                            class="flex-1 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-semibold">
                                    </div>
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Pekerjaan
                                        & Jabatan</label>
                                    <div class="flex space-x-2">
                                        <select name="pekerjaan_ibu" id="pekerjaan_ibu"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-semibold">
                                            <option value="">-- Pekerjaan --</option>
                                            <?php foreach ($occupation_options as $opt): ?>
                                                <option value="<?= $opt ?>"><?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="text" name="jabatan_ibu" id="jabatan_ibu"
                                            placeholder="Jabatan (Opsional)"
                                            class="w-1/2 px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-semibold">
                                    </div>
                                </div>
                                <div>
                                    <label
                                        class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Penghasilan
                                        Per Bulan</label>
                                    <select name="penghasilan_ibu" id="penghasilan_ibu"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-semibold">
                                        <option value="">-- Pilih Rentang Gaji --</option>
                                        <?php foreach ($salary_options as $opt): ?>
                                            <option value="<?= $opt ?>"><?= $opt ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Data Dokumen Pendukung -->
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-10">
                            <div class="lg:col-span-1">
                                <h4 class="text-sm font-black text-emerald-500 uppercase tracking-widest mb-4">7.
                                    Dokumen Pendukung</h4>
                                <p class="text-xs text-gray-400 leading-relaxed">Upload dokumen legalitas siswa.
                                    Maksimal ukuran 500KB per file. Format PDF.</p>
                            </div>
                            <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-6 pb-12">
                                <div class="md:col-span-2">
                                    <h5 class="text-xs font-bold text-gray-500 uppercase mb-4">Dokumen Wajib</h5>

                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                        <!-- Kartu Keluarga -->
                                        <div>
                                            <label
                                                class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Kartu
                                                Keluarga (KK)</label>
                                            <div class="relative group">
                                                <input type="file" name="file_kk" id="file_kk" accept="application/pdf"
                                                    class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10"
                                                    onchange="updateFileName(this)">
                                                <div class="border-2 border-dashed border-gray-200 rounded-2xl p-6 text-center group-hover:border-emerald-500 group-hover:bg-emerald-50 transition-all"
                                                    id="preview_file_kk">
                                                    <i
                                                        class="fas fa-file-pdf text-3xl text-gray-300 mb-2 group-hover:text-emerald-500"></i>
                                                    <p class="text-xs font-semibold text-gray-500 file-label">Drag &
                                                        Drop atau Klik untuk Upload</p>
                                                    <p class="text-[10px] text-gray-400 mt-1">PDF, Max 500KB</p>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Akta Kelahiran -->
                                        <div>
                                            <label
                                                class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">Akta
                                                Kelahiran</label>
                                            <div class="relative group">
                                                <input type="file" name="file_akta" id="file_akta"
                                                    accept="application/pdf"
                                                    class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10"
                                                    onchange="updateFileName(this)">
                                                <div class="border-2 border-dashed border-gray-200 rounded-2xl p-6 text-center group-hover:border-emerald-500 group-hover:bg-emerald-50 transition-all"
                                                    id="preview_file_akta">
                                                    <i
                                                        class="fas fa-file-pdf text-3xl text-gray-300 mb-2 group-hover:text-emerald-500"></i>
                                                    <p class="text-xs font-semibold text-gray-500 file-label">Drag &
                                                        Drop atau Klik untuk Upload</p>
                                                    <p class="text-[10px] text-gray-400 mt-1">PDF, Max 500KB</p>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- KTP Ayah -->
                                        <div>
                                            <label
                                                class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">FC
                                                KTP Ayah</label>
                                            <div class="relative group">
                                                <input type="file" name="file_ktp_ayah" id="file_ktp_ayah"
                                                    accept="application/pdf"
                                                    class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10"
                                                    onchange="updateFileName(this)">
                                                <div class="border-2 border-dashed border-gray-200 rounded-2xl p-6 text-center group-hover:border-emerald-500 group-hover:bg-emerald-50 transition-all"
                                                    id="preview_file_ktp_ayah">
                                                    <i
                                                        class="fas fa-file-pdf text-3xl text-gray-300 mb-2 group-hover:text-emerald-500"></i>
                                                    <p class="text-xs font-semibold text-gray-500 file-label">Drag &
                                                        Drop atau Klik untuk Upload</p>
                                                    <p class="text-[10px] text-gray-400 mt-1">PDF, Max 500KB</p>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- KTP Ibu -->
                                        <div>
                                            <label
                                                class="block text-[11px] font-black text-gray-400 uppercase tracking-tighter mb-2">FC
                                                KTP Ibu</label>
                                            <div class="relative group">
                                                <input type="file" name="file_ktp_ibu" id="file_ktp_ibu"
                                                    accept="application/pdf"
                                                    class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10"
                                                    onchange="updateFileName(this)">
                                                <div class="border-2 border-dashed border-gray-200 rounded-2xl p-6 text-center group-hover:border-emerald-500 group-hover:bg-emerald-50 transition-all"
                                                    id="preview_file_ktp_ibu">
                                                    <i
                                                        class="fas fa-file-pdf text-3xl text-gray-300 mb-2 group-hover:text-emerald-500"></i>
                                                    <p class="text-xs font-semibold text-gray-500 file-label">Drag &
                                                        Drop atau Klik untuk Upload</p>
                                                    <p class="text-[10px] text-gray-400 mt-1">PDF, Max 500KB</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="px-8 py-6 bg-gray-50 flex justify-end space-x-3">
                            <button type="button" onclick="closeModal('modalTambah')"
                                class="px-6 py-3 font-bold text-gray-400 hover:text-gray-600 transition-colors">BATAL</button>
                            <button type="submit" name="tambah_siswa" id="submitBtn" <?= !$can_siswa_create ? 'disabled class="px-10 py-3 bg-gray-300 text-gray-500 font-black rounded-2xl cursor-not-allowed text-sm uppercase tracking-widest"' : 'class="px-10 py-3 bg-blue-500 text-white font-black rounded-2xl shadow-xl shadow-blue-500/20 active:scale-95 transition-all text-sm uppercase tracking-widest"' ?>>
                                SIMPAN DATA SISWA
                            </button>
                        </div>
            </form>
        </div>
    </div>
</div>

<script>
    const CAN_SISWA_CREATE = <?= $can_siswa_create ? 'true' : 'false' ?>;
    const CAN_SISWA_UPDATE = <?= $can_siswa_update ? 'true' : 'false' ?>;

    function openModal(id) {
        if (id === 'modalTambah') {
            if (!$('#edit_id').val()) {
                $('#modalTitle').text('Tambah Siswa Baru');
                $('#submitBtn').attr('name', 'tambah_siswa').text('SIMPAN DATA SISWA');
                if (!CAN_SISWA_CREATE) {
                    $('#submitBtn').prop('disabled', true)
                        .removeClass('bg-blue-500 text-white shadow-xl shadow-blue-500/20 active:scale-95')
                        .addClass('bg-gray-300 text-gray-500 cursor-not-allowed');
                }
                $('#formSiswa')[0].reset();
                generateSiswaID();
            }
        }
        $(`#${id}`).removeClass('hidden').addClass('flex');
        $('body').addClass('overflow-hidden');
    }

    function closeModal(id) {
        $(`#${id}`).addClass('hidden').removeClass('flex');
        $('body').removeClass('overflow-hidden');
        if (id === 'modalTambah') {
            $('#edit_id').val('');
            // Reset File Inputs
            $('.file-label').text('Drag & Drop atau Klik untuk Upload');
            $('input[type="file"]').val('');
        }
        if (id === 'modalDokumen') {
            $('#docFrame').attr('src', '');
        }
    }

    function updateFileName(input) {
        const parent = $(input).parent().find('.border-2');
        const label = $(input).parent().find('.file-label');

        if (input.files && input.files[0]) {
            const file = input.files[0];

            // Validate size 500KB
            if (file.size > 512000) {
                Swal.fire('Error', 'Ukuran file terlalu besar! Maksimal 500KB.', 'error');
                input.value = ''; // Reset
                label.text('Drag & Drop atau Klik untuk Upload');
                parent.removeClass('border-emerald-500 bg-emerald-50 text-emerald-600').addClass('border-gray-200');
                $(input).parent().find('i').removeClass('text-emerald-500').addClass('text-gray-300');
                return;
            }

            label.text(file.name);
            parent.removeClass('border-gray-200').addClass('border-emerald-500 bg-emerald-50 text-emerald-600');
            $(input).parent().find('i').removeClass('text-gray-300').addClass('text-emerald-500');
        } else {
            label.text('Drag & Drop atau Klik untuk Upload');
            parent.removeClass('border-emerald-500 bg-emerald-50 text-emerald-600').addClass('border-gray-200');
        }
    }

    function editSiswa(data) {
        if (!CAN_SISWA_UPDATE) {
            Swal.fire('Akses Ditolak', 'Anda tidak memiliki izin untuk mengubah data siswa.', 'warning');
            return;
        }
        $('#modalTitle').text('Edit Data Siswa');
        $('#submitBtn').attr('name', 'update_siswa').text('PERBARUI DATA SISWA');
        $('#submitBtn').prop('disabled', false)
            .removeClass('bg-gray-300 text-gray-500 cursor-not-allowed')
            .addClass('bg-blue-500 text-white shadow-xl shadow-blue-500/20 active:scale-95');

        $('#edit_id').val(data.id);

        const fields = [
            'nama_lengkap', 'tempat_lahir', 'tgl_lahir', 'umur', 'jenis_kelamin',
            'no_nik', 'no_kk', 'no_registrasi_akta', 'kebutuhan_khusus', 'anak_ke', 'alergi',
            'nama_alergi', 'tinggi_badan', 'berat_badan', 'asal_sekolah', 'alamat_sekolah',
            'nis', 'nisn', 'nama_ayah', 'nama_ibu', 'alamat', 'rt', 'rw', 'kelurahan',
            'kecamatan', 'kota', 'provinsi', 'kode_pos', 'lintang', 'bujur', 'tempat_tinggal',
            'moda_transportasi', 'dusun', 'no_hp', 'jenjang', 'tahun_ajaran', 'semester',
            'nik_ibu', 'tahun_lahir_ibu', 'pendidikan_ibu', 'pekerjaan_ibu', 'kantor_ibu',
            'jabatan_ibu', 'penghasilan_ibu', 'kebutuhan_khusus_ibu', 'nik_ayah', 'tahun_lahir_ayah',
            'pendidikan_ayah', 'pekerjaan_ayah', 'kantor_ayah', 'jabatan_ayah', 'penghasilan_ayah',
            'kebutuhan_khusus_ayah', 'email', 'kelas', 'dapodik'
        ];

        fields.forEach(f => {
            if ($(`#${f}`).length) {
                $(`#${f}`).val(data[f]);
            }
        });

        // Special handling for id_siswa field which has id="tambah_id_siswa"
        $('#tambah_id_siswa').val(data.id_siswa);

        // Force Semester to Active System Semester
        const ACTIVE_SEMESTER = "<?= $semester_active ?>";
        $('#semester').val(ACTIVE_SEMESTER);

        openModal('modalTambah');
    }

    function generateSiswaID() {
        const now = new Date();
        const dateStr = now.getDate().toString().padStart(2, '0') +
            (now.getMonth() + 1).toString().padStart(2, '0') +
            now.getFullYear();
        const timeStr = now.getHours().toString().padStart(2, '0') +
            now.getMinutes().toString().padStart(2, '0') +
            now.getSeconds().toString().padStart(2, '0');
        const randomStr = Math.floor(100000 + Math.random() * 900000).toString();
        const finalID = `SIS-${dateStr}${timeStr}${randomStr}`;
        $('#tambah_id_siswa').val(finalID);
    }

    function deleteSiswa(id, name) {
        confirmDialog(
            'Konfirmasi Hapus',
            `Apakah Anda yakin ingin menghapus data siswa <b>${name}</b>? Data yang dihapus tidak dapat dikembalikan.`,
            'danger',
            'HAPUS SEKARANG',
            function () {
                window.location.href = `?delete=${id}`;
            }
        );
    }

    function toggleStatus(id, status, name) {
        if (status === 'Nonaktif') {
            $('#status_id').val(id);
            $('#status_val').val(status);
            $('#modalStatus').removeClass('hidden').addClass('flex');
            return;
        }

        const action = status === 'Aktif' ? 'mengaktifkan' : 'menonaktifkan';
        const btnText = status === 'Aktif' ? 'AKTIFKAN' : 'NONAKTIFKAN';
        const color = status === 'Aktif' ? 'success' : 'warning';

        // Use form submission for activation too
        confirmDialog(
            `Konfirmasi ${status}`,
            `Apakah Anda yakin ingin <b>${action}</b> siswa <b>${name}</b>?`,
            color,
            btnText,
            function () {
                // Create a hidden form and submit it
                var form = $('<form action="" method="POST">' +
                    '<input type="hidden" name="toggle_status" value="true">' +
                    '<input type="hidden" name="id" value="' + id + '">' +
                    '<input type="hidden" name="status" value="' + status + '">' +
                    '</form>');
                $('body').append(form);
                form.submit();
            }
        );
    }

    function updateImportFileName(input) {
        if (input.files && input.files[0]) {
            $('#fileName').text(input.files[0].name).removeClass('text-gray-400').addClass('text-emerald-600 font-bold');
        }
    }

    function viewDocument(url, title) {
        $('#docTitle').text(title);
        $('#docFrame').attr('src', url);
        $('#modalDokumen').removeClass('hidden').addClass('flex');
        $('body').addClass('overflow-hidden');
    }
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
