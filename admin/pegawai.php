<?php
$page_title = 'Manajemen Pegawai';
$active_menu = 'pegawai';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('master_pegawai', 'view');
$can_pegawai_create = user_can('master_pegawai', 'create', true);
$can_pegawai_update = user_can('master_pegawai', 'update', true);
$can_pegawai_delete = user_can('master_pegawai', 'delete', true);

// Fetch Dynamic Dropdown Options from Settings (Superadmin)
$unit_options = array_map('trim', explode(',', get_setting('emp_units', 'KB-TK, SD, SMP, SMA, Pondok, Yayasan')));
$status_options = array_map('trim', explode(',', get_setting('emp_statuses', 'GTY/PTY, Guru Honor, Tenaga Honor, Kontrak')));
// Fetch Dynamic Dropdown Options from Database
$position_options = $pdo->query("SELECT position_name FROM ref_positions ORDER BY position_name ASC")->fetchAll(PDO::FETCH_COLUMN);
$type_options = $pdo->query("SELECT type_name FROM ref_employment_types ORDER BY type_name ASC")->fetchAll(PDO::FETCH_COLUMN);


// Fetch Dynamic Dropdown Options from Settings (Superadmin)
$unit_options = array_map('trim', explode(',', get_setting('emp_units', 'KB-TK, SD, SMP, SMA, Pondok, Yayasan')));
$status_options = array_map('trim', explode(',', get_setting('emp_statuses', 'GTY/PTY, Guru Honor, Tenaga Honor, Kontrak')));
// Fetch Dynamic Dropdown Options from Database
$position_options = $pdo->query("SELECT position_name FROM ref_positions ORDER BY position_name ASC")->fetchAll(PDO::FETCH_COLUMN);
$type_options = $pdo->query("SELECT type_name FROM ref_employment_types ORDER BY type_name ASC")->fetchAll(PDO::FETCH_COLUMN);

// Handle Tambah Pegawai
if (isset($_POST['tambah_pegawai'])) {
    ensure_can('master_pegawai', 'create', APP_URL . '/admin/pegawai.php');
    if (!verify_csrf())
        exit;

    $data = [
        'employee_id' => sanitize($_POST['employee_id']),
        'niy' => sanitize($_POST['niy']),
        'nik' => sanitize($_POST['nik']),
        'full_name' => sanitize($_POST['full_name']),
        'name_with_title' => sanitize($_POST['name_with_title']),
        'gender' => $_POST['gender'],
        'birth_place' => sanitize($_POST['birth_place']),
        'birth_date' => !empty($_POST['birth_date']) ? $_POST['birth_date'] : null,
        'mother_name' => sanitize($_POST['mother_name']),
        'pendidikan_terakhir' => sanitize($_POST['pendidikan_terakhir']),
        'disabilitas' => $_POST['disabilitas'],
        'marital_status' => $_POST['marital_status'],
        'ktp_regency' => sanitize($_POST['ktp_regency']),
        'ktp_district' => sanitize($_POST['ktp_district']),
        'ktp_village' => sanitize($_POST['ktp_village']),
        'ktp_address' => sanitize($_POST['ktp_address']),
        'current_regency' => sanitize($_POST['current_regency']),
        'current_district' => sanitize($_POST['current_district']),
        'current_village' => sanitize($_POST['current_village']),
        'current_address' => sanitize($_POST['current_address']),
        'hired_date' => !empty($_POST['hired_date']) ? $_POST['hired_date'] : null,
        'employment_status' => $_POST['employment_status'],
        'employment_unit' => $_POST['employment_unit'],
        'employment_type' => $_POST['employment_type'],
        'position' => sanitize($_POST['position']),
        'dapodik_status' => $_POST['dapodik_status'],
        'phone' => sanitize($_POST['phone']),
        'email' => sanitize($_POST['email']),
        'status' => 'Aktif'
    ];

    $sql = "INSERT INTO employees (employee_id, niy, nik, full_name, name_with_title, gender, phone, email, birth_place, birth_date, mother_name, pendidikan_terakhir, disabilitas, marital_status, ktp_regency, ktp_district, ktp_village, ktp_address, current_regency, current_district, current_village, current_address, hired_date, employment_status, employment_unit, employment_type, position, dapodik_status, status) 
            VALUES (:employee_id, :niy, :nik, :full_name, :name_with_title, :gender, :phone, :email, :birth_place, :birth_date, :mother_name, :pendidikan_terakhir, :disabilitas, :marital_status, :ktp_regency, :ktp_district, :ktp_village, :ktp_address, :current_regency, :current_district, :current_village, :current_address, :hired_date, :employment_status, :employment_unit, :employment_type, :position, :dapodik_status, :status)";

    $stmt = $pdo->prepare($sql);
    if ($stmt->execute($data)) {
        redirect(APP_URL . '/admin/pegawai.php', 'success', 'Data pegawai berhasil ditambahkan!');
    } else {
        redirect(APP_URL . '/admin/pegawai.php', 'error', 'Gagal menambahkan data pegawai!');
    }
}

// Handle Update Pegawai
if (isset($_POST['update_pegawai'])) {
    ensure_can('master_pegawai', 'update', APP_URL . '/admin/pegawai.php');
    if (!verify_csrf())
        exit;

    $id = $_POST['id'];
    $data = [
        'id' => $id,
        'employee_id' => sanitize($_POST['employee_id']),
        'niy' => sanitize($_POST['niy']),
        'nik' => sanitize($_POST['nik']),
        'full_name' => sanitize($_POST['full_name']),
        'name_with_title' => sanitize($_POST['name_with_title']),
        'gender' => $_POST['gender'],
        'birth_place' => sanitize($_POST['birth_place']),
        'birth_date' => !empty($_POST['birth_date']) ? $_POST['birth_date'] : null,
        'mother_name' => sanitize($_POST['mother_name']),
        'pendidikan_terakhir' => sanitize(isset($_POST['pendidikan_terakhir']) ? $_POST['pendidikan_terakhir'] : ''),
        'disabilitas' => isset($_POST['disabilitas']) ? $_POST['disabilitas'] : 'Tidak',
        'marital_status' => $_POST['marital_status'],
        'ktp_regency' => sanitize($_POST['ktp_regency']),
        'ktp_district' => sanitize($_POST['ktp_district']),
        'ktp_village' => sanitize($_POST['ktp_village']),
        'ktp_address' => sanitize($_POST['ktp_address']),
        'current_regency' => sanitize($_POST['current_regency']),
        'current_district' => sanitize($_POST['current_district']),
        'current_village' => sanitize($_POST['current_village']),
        'current_address' => sanitize($_POST['current_address']),
        'hired_date' => !empty($_POST['hired_date']) ? $_POST['hired_date'] : null,
        'employment_status' => $_POST['employment_status'],
        'employment_unit' => $_POST['employment_unit'],
        'employment_type' => $_POST['employment_type'],
        'position' => sanitize($_POST['position']),
        'dapodik_status' => $_POST['dapodik_status'],
        'phone' => sanitize($_POST['phone']),
        'email' => sanitize($_POST['email'])
    ];

    $sql = "UPDATE employees SET employee_id = :employee_id, niy = :niy, nik = :nik, full_name = :full_name, name_with_title = :name_with_title, gender = :gender, phone = :phone, email = :email, birth_place = :birth_place, birth_date = :birth_date, mother_name = :mother_name, pendidikan_terakhir = :pendidikan_terakhir, disabilitas = :disabilitas, marital_status = :marital_status, ktp_regency = :ktp_regency, ktp_district = :ktp_district, ktp_village = :ktp_village, ktp_address = :ktp_address, current_regency = :current_regency, current_district = :current_district, current_village = :current_village, current_address = :current_address, hired_date = :hired_date, employment_status = :employment_status, employment_unit = :employment_unit, employment_type = :employment_type, position = :position, dapodik_status = :dapodik_status WHERE id = :id";

    $stmt = $pdo->prepare($sql);
    if ($stmt->execute($data)) {
        redirect(APP_URL . '/admin/pegawai.php', 'success', 'Data pegawai berhasil diperbarui!');
    } else {
        redirect(APP_URL . '/admin/pegawai.php', 'error', 'Gagal memperbarui data pegawai!');
    }
}

// Handle Status Toggle (Aktif/Nonaktif)
if (isset($_GET['toggle_status'])) {
    ensure_can('master_pegawai', 'update', APP_URL . '/admin/pegawai.php');
    $id = $_GET['id'];
    $new_status = $_GET['status'];
    $stmt = $pdo->prepare("UPDATE employees SET status = ? WHERE id = ?");
    if ($stmt->execute([$new_status, $id])) {
        redirect(APP_URL . '/admin/pegawai.php', 'success', 'Status pegawai berhasil diperbarui!');
    }
}

// Handle Hapus Pegawai (wajib sudah Nonaktif)
if (isset($_GET['delete_pegawai'])) {
    ensure_can('master_pegawai', 'delete', APP_URL . '/admin/pegawai.php');
    verify_csrf($_GET['csrf_token'] ?? '');

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        redirect(APP_URL . '/admin/pegawai.php', 'error', 'Data pegawai tidak valid.');
    }

    $stmt_emp = $pdo->prepare("SELECT id, full_name, status FROM employees WHERE id = ? LIMIT 1");
    $stmt_emp->execute([$id]);
    $emp = $stmt_emp->fetch();

    if (!$emp) {
        redirect(APP_URL . '/admin/pegawai.php', 'error', 'Data pegawai tidak ditemukan.');
    }

    if (($emp['status'] ?? '') !== 'Nonaktif') {
        redirect(APP_URL . '/admin/pegawai.php', 'error', 'Pegawai harus dinonaktifkan terlebih dahulu sebelum dihapus.');
    }

    // Cegah orphan akun login yang masih terhubung.
    $stmt_user = $pdo->prepare("SELECT COUNT(*) FROM users WHERE employee_id = ?");
    $stmt_user->execute([$id]);
    $linked_user_count = (int) $stmt_user->fetchColumn();
    if ($linked_user_count > 0) {
        redirect(APP_URL . '/admin/pegawai.php', 'error', 'Pegawai masih terhubung dengan akun user. Hapus/nonaktifkan akun user terlebih dahulu.');
    }

    try {
        $stmt_del = $pdo->prepare("DELETE FROM employees WHERE id = ? AND status = 'Nonaktif'");
        $stmt_del->execute([$id]);

        if ($stmt_del->rowCount() > 0) {
            redirect(APP_URL . '/admin/pegawai.php', 'success', 'Data pegawai nonaktif berhasil dihapus.');
        }

        redirect(APP_URL . '/admin/pegawai.php', 'error', 'Gagal menghapus data pegawai.');
    } catch (Exception $e) {
        redirect(APP_URL . '/admin/pegawai.php', 'error', 'Data pegawai tidak bisa dihapus karena masih dipakai data lain.');
    }
}

// Handle Import CSV
if (isset($_POST['import_csv'])) {
    ensure_can('master_pegawai', 'create', APP_URL . '/admin/pegawai.php');
    if (!verify_csrf())
        exit;

    if (!empty($_FILES['file_csv']['name'])) {
        $filename = $_FILES['file_csv']['tmp_name'];

        // Auto-detect delimiter
        $file = new SplFileObject($filename);
        $firstLine = $file->fgets();
        $sep = (strpos($firstLine, ';') !== false) ? ';' : ',';
        $file = null; // Close file

        $handle = fopen($filename, "r");
        $header = fgetcsv($handle, 1000, $sep); // Skip header

        $count = 0;
        $errors = 0;

        // Ensure table exists just in case
        $pdo->query("CREATE TABLE IF NOT EXISTS employees (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id VARCHAR(50) NULL,
            niy VARCHAR(50) NULL,
            nik VARCHAR(20) NULL,
            full_name VARCHAR(150) NOT NULL,
            name_with_title VARCHAR(200) NULL,
            gender ENUM('Laki-laki', 'Perempuan') NULL,
            birth_place VARCHAR(100) NULL,
            birth_date DATE NULL,
            mother_name VARCHAR(150) NULL,
            pendidikan_terakhir VARCHAR(100) NULL,
            disabilitas ENUM('Ya', 'Tidak') DEFAULT 'Tidak',
            marital_status VARCHAR(50) NULL,
            kk_document VARCHAR(255) NULL,
            ktp_regency VARCHAR(100) NULL,
            ktp_district VARCHAR(100) NULL,
            ktp_village VARCHAR(100) NULL,
            ktp_address TEXT NULL,
            current_regency VARCHAR(100) NULL,
            current_district VARCHAR(100) NULL,
            current_village VARCHAR(100) NULL,
            current_address TEXT NULL,
            hired_date DATE NULL,
            employment_status VARCHAR(100) NULL,
            employment_unit VARCHAR(100) NULL,
            employment_type VARCHAR(100) NULL,
            position VARCHAR(100) NULL,
            dapodik_status VARCHAR(50) NULL,
            status ENUM('Aktif', 'Nonaktif') DEFAULT 'Aktif',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");

        $stmt = $pdo->prepare("INSERT INTO employees (employee_id, niy, nik, full_name, name_with_title, gender, birth_place, birth_date, mother_name, marital_status, hired_date, employment_status, employment_unit, employment_type, position, status) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aktif')");

        while (($row = fgetcsv($handle, 1000, $sep)) !== FALSE) {
            // Skip empty rows
            if (empty(array_filter($row)))
                continue;

            // Clean data
            $row = array_map('trim', $row);

            try {
                $stmt->execute([
                    $row[0] ?? null,
                    $row[1] ?? null,
                    $row[2] ?? null,
                    $row[3] ?? 'TANPA NAMA',
                    $row[4] ?? null,
                    $row[5] ?? 'Laki-laki',
                    $row[6] ?? null,
                    (!empty($row[7]) && strtotime($row[7])) ? date('Y-m-d', strtotime($row[7])) : null,
                    $row[8] ?? null,
                    $row[9] ?? 'Belum Menikah',
                    (!empty($row[10]) && strtotime($row[10])) ? date('Y-m-d', strtotime($row[10])) : null,
                    $row[11] ?? null,
                    $row[12] ?? null,
                    $row[13] ?? null,
                    $row[14] ?? null
                ]);
                $count++;
            } catch (Exception $e) {
                $errors++;
            }
        }
        fclose($handle);

        if ($errors > 0) {
            redirect(APP_URL . '/admin/pegawai.php', 'warning', "$count data berhasil diimport, $errors data gagal.");
        } else {
            redirect(APP_URL . '/admin/pegawai.php', 'success', "$count data pegawai berhasil diimport!");
        }
    }
}

// Handle Export Excel
if (isset($_GET['export_excel'])) {
    ensure_can('master_pegawai', 'read');

    $filename = "Data_Pegawai_" . date('Ymd_His') . ".xls";

    header("Content-Type: application/vnd.ms-excel");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo '<table border="1">';
    echo '<tr>';
    $headers = [
        'ID', 'Employee ID', 'NIY', 'NIK', 'Nama Lengkap', 'Nama dengan Gelar', 
        'Jenis Kelamin', 'Tempat Lahir', 'Tanggal Lahir', 'Nama Ibu Kandung', 
        'Email', 'No. HP', 'Pendidikan Terakhir', 'Disabilitas', 'Status Pernikahan', 'No. KK', 
        'Kabupaten KTP', 'Kecamatan KTP', 'Desa/Kelurahan KTP', 'Alamat KTP', 
        'Kabupaten Domisili', 'Kecamatan Domisili', 'Desa/Kelurahan Domisili', 'Alamat Domisili', 
        'Tanggal Bergabung', 'Status Kepegawaian', 'Unit Kerja', 'Jenis Kepegawaian', 
        'Jabatan', 'Status Dapodik', 'Status Aktif'
    ];
    foreach ($headers as $header) {
        echo '<th style="background-color: #f2f2f2;">' . $header . '</th>';
    }
    echo '</tr>';

    // Data handling
    $export_tab = $_GET['tab'] ?? 'aktif';
    $search = $_GET['search'] ?? '';

    $where = [];
    $params = [];

    if ($export_tab == 'aktif') {
        $where[] = "status = 'Aktif'";
    } else {
        $where[] = "status = 'Nonaktif'";
    }

    if ($search) {
        $where[] = "(full_name LIKE :search OR niy LIKE :search OR nik LIKE :search)";
        $params['search'] = "%$search%";
    }

    $whereClause = implode(" AND ", $where);
    $stmt = $pdo->prepare("SELECT * FROM employees WHERE $whereClause ORDER BY full_name ASC");
    $stmt->execute($params);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo '<tr>';
        echo '<td>' . htmlspecialchars($row['id'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['employee_id'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['niy'] ?? '') . '</td>';
        echo '<td>="' . htmlspecialchars($row['nik'] ?? '') . '"</td>';
        echo '<td>' . htmlspecialchars($row['full_name'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['name_with_title'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['gender'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['birth_place'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['birth_date'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['mother_name'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['email'] ?? '') . '</td>';
        echo '<td>="' . htmlspecialchars($row['phone'] ?? '') . '"</td>';
        echo '<td>' . htmlspecialchars($row['pendidikan_terakhir'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['disabilitas'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['marital_status'] ?? '') . '</td>';
        echo '<td>="' . htmlspecialchars($row['kk_document'] ?? '') . '"</td>';
        echo '<td>' . htmlspecialchars($row['ktp_regency'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['ktp_district'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['ktp_village'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['ktp_address'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['current_regency'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['current_district'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['current_village'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['current_address'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['hired_date'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['employment_status'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['employment_unit'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['employment_type'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['position'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['dapodik_status'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['status'] ?? '') . '</td>';
        echo '</tr>';
    }

    echo '</table>';
    exit;
}

// Data Handling - Pagination & Search
$tab = $_GET['tab'] ?? 'aktif';
$display_status = ($tab == 'nonaktif') ? 'Nonaktif' : 'Aktif';

$search = $_GET['search'] ?? '';
$limit = $_GET['limit'] ?? '25';
$page = $_GET['page'] ?? 1;
$offset = ($page - 1) * (int) $limit;
$session_base_role = normalize_system_role($_SESSION['access_role_base'] ?? ($_SESSION['role'] ?? ''));
$is_global_admin_scope = in_array($session_base_role, ['Superadmin', 'Admin'], true);
$employee_scope = $is_global_admin_scope
    ? ['sql' => '', 'params' => []]
    : build_employee_scope_sql('employment_unit');

// Query Builder
$query_count = "SELECT COUNT(*) FROM employees WHERE status = ?";
$query_data = "SELECT * FROM employees WHERE status = ?";
$params = [$display_status];

if (!empty($employee_scope['sql'])) {
    $query_count .= $employee_scope['sql'];
    $query_data .= $employee_scope['sql'];
    $params = array_merge($params, $employee_scope['params']);
}

if (!empty($search)) {
    $search_cond = " AND (full_name LIKE ? OR niy LIKE ? OR nik LIKE ? OR position LIKE ?)";
    $query_count .= $search_cond;
    $query_data .= $search_cond;
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$query_data .= " ORDER BY full_name ASC";

if ($limit !== 'all') {
    $query_data .= " LIMIT ? OFFSET ?";
}

// Execute Count
$stmt_count = $pdo->prepare($query_count);
$index = 1;
foreach ($params as $val) {
    $stmt_count->bindValue($index++, $val);
}
$stmt_count->execute();
$total_data = $stmt_count->fetchColumn();
$total_pages = ($limit == 'all') ? 1 : ceil($total_data / (int) $limit);

// Execute Data
$stmt_data = $pdo->prepare($query_data);
$index = 1;
foreach ($params as $val) {
    $stmt_data->bindValue($index++, $val);
}
if ($limit !== 'all') {
    $stmt_data->bindValue($index++, (int) $limit, PDO::PARAM_INT);
    $stmt_data->bindValue($index++, (int) $offset, PDO::PARAM_INT);
}
$stmt_data->execute();
$employees = $stmt_data->fetchAll();

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Manajemen Pegawai</h1>
        <p class="text-gray-500">Kelola data seluruh staf dan pegawai unit.</p>
    </div>
    <div class="flex flex-wrap gap-3">
        <a href="?export_excel=1&tab=<?= $tab ?>&search=<?= urlencode($search) ?>"
            class="bg-green-500 hover:bg-green-600 text-white font-semibold py-3 px-6 rounded-2xl shadow-lg shadow-green-500/20 active:scale-95 transition-all flex items-center">
            <i class="fas fa-file-excel mr-2"></i> Export Excel
        </a>
        <?php if ($can_pegawai_create): ?>
            <button onclick="openModal('modalImport')"
                class="bg-emerald-500 hover:bg-emerald-600 text-white font-semibold py-3 px-6 rounded-2xl shadow-lg shadow-emerald-500/20 active:scale-95 transition-all flex items-center">
                <i class="fas fa-file-import mr-2"></i> Import CSV
            </button>
            <button onclick="openModal('modalTambah')"
                class="bg-blue-500 hover:bg-blue-600 text-white font-semibold py-3 px-6 rounded-2xl shadow-lg shadow-blue-500/20 active:scale-95 transition-all flex items-center">
                <i class="fas fa-plus mr-2"></i> Tambah Pegawai
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Controls: Search & Pagination Limit -->
<div class="flex flex-col md:flex-row justify-between items-center mb-6 gap-4">
    <!-- Tabs -->
    <div class="flex space-x-1 bg-white p-1 rounded-2xl shadow-sm border border-gray-100 w-full md:w-auto">
        <a href="?tab=aktif&limit=<?= $limit ?>"
            class="flex-1 md:w-40 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'aktif' ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
            Pegawai Aktif
        </a>
        <a href="?tab=nonaktif&limit=<?= $limit ?>"
            class="flex-1 md:w-40 py-2.5 px-4 rounded-xl text-center font-semibold text-sm transition-all <?= $tab == 'nonaktif' ? 'bg-red-500 text-white shadow-lg shadow-red-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
            Non Aktif
        </a>
    </div>

    <div class="flex flex-col md:flex-row items-center gap-3 w-full md:w-auto">
        <div class="relative w-full md:w-72 group">
            <i
                class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 group-focus-within:text-blue-500 transition-colors"></i>
            <input type="text" id="liveSearch" placeholder="Cari nama, NIY, atau jabatan..."
                value="<?= htmlspecialchars($search) ?>"
                class="w-full pl-11 pr-4 py-3 bg-white border border-gray-100 rounded-2xl text-sm font-medium focus:ring-2 focus:ring-blue-500 outline-none shadow-sm transition-all focus:shadow-md">
        </div>

        <!-- Limit -->
        <div class="flex items-center bg-white border border-gray-100 rounded-2xl p-1 shadow-sm shrink-0">
            <span class="text-xs font-semibold text-gray-400 px-3">Show:</span>
            <div class="flex gap-1">
                <?php foreach (['25', '50', '75', '100', 'all'] as $l): ?>
                    <a href="?tab=<?= $tab ?>&limit=<?= $l ?>&search=<?= $search ?>"
                        class="px-3 py-1.5 rounded-xl text-[10px] font-bold transition-all <?= $limit == $l ? 'bg-gray-800 text-white' : 'text-gray-500 hover:bg-gray-50' ?>">
                        <?= strtoupper($l) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- Employee Table -->
<div class="bg-white rounded-3xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-gray-50/50">
                    <th class="px-6 py-5 text-xs font-semibold text-gray-400 text-center w-16">
                        Icon</th>
                    <th class="px-6 py-5 text-xs font-semibold text-gray-400 text-center w-16">
                        No</th>
                    <th class="px-6 py-5 text-xs font-semibold text-gray-400">NIY</th>
                    <th class="px-6 py-5 text-xs font-semibold text-gray-400">Nama Pegawai
                    </th>
                    <th class="px-6 py-5 text-xs font-semibold text-gray-400">Unit / Jenjang
                    </th>
                    <th class="px-6 py-5 text-xs font-semibold text-gray-400">Jabatan</th>
                    <th class="px-6 py-5 text-xs font-semibold text-gray-400">Lama Kerja</th>
                    <th class="px-6 py-5 text-xs font-semibold text-gray-400 text-center">
                        Aksi</th>
                </tr>
            </thead>
            <tbody id="employeeTableBody" class="divide-y divide-gray-100/80">
                <?php if (empty($employees)): ?>
                    <tr>
                        <td colspan="8" class="px-6 py-16 text-center">
                            <i class="fas fa-user-clock text-4xl text-gray-200 mb-4 block"></i>
                            <span class="text-gray-400 italic font-medium">Belum ada data pegawai dalam kategori ini.</span>
                        </td>
                    </tr>
                <?php endif; ?>
                <?php
                $no = $offset + 1;
                foreach ($employees as $e):
                    // Hitung Lama Kerja
                    $lama_kerja = '-';
                    if (!empty($e['hired_date'])) {
                        $start = new DateTime($e['hired_date']);
                        $now = new DateTime();
                        $diff = $start->diff($now);

                        if ($diff->y > 0) {
                            $lama_kerja = $diff->y . " Thn " . $diff->m . " Bln";
                        } else {
                            $lama_kerja = $diff->m . " Bln " . $diff->d . " Hari";
                        }
                    }
                    ?>
                    <tr class="hover:bg-blue-50/40 transition-colors group">
                        <td class="px-6 py-4">
                            <div
                                class="w-10 h-10 mx-auto rounded-xl bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center text-white font-black shadow-lg shadow-blue-500/20 uppercase">
                                <?= substr(!empty($e['full_name']) ? $e['full_name'] : $e['name_with_title'], 0, 1) ?>
                            </div>
                        </td>
                        <td class="px-6 py-4 text-center text-sm font-semibold text-gray-400"><?= $no++ ?></td>
                        <td class="px-6 py-4 text-sm font-bold text-blue-600 tracking-tight"><?= $e['niy'] ?: '-' ?></td>
                        <td class="px-6 py-4">
                            <div>
                                <p class="font-bold text-gray-800 leading-none mb-1.5"><?= !empty($e['full_name']) ? htmlspecialchars($e['full_name']) : htmlspecialchars($e['name_with_title']) ?></p>
                                <p class="text-[10px] text-gray-400 font-bold uppercase tracking-tighter">NIK:
                                    <?= $e['nik'] ?: '-' ?>
                                </p>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span
                                class="px-3 py-1 bg-blue-50 text-blue-600 rounded-lg text-[10px] font-bold border border-blue-100">
                                <?= $e['employment_unit'] ?: '-' ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 text-sm font-medium text-gray-700">
                            <?= $e['position'] ?: '-' ?>
                        </td>
                        <td class="px-6 py-4 text-sm font-bold text-gray-600">
                            <?= $lama_kerja ?>
                        </td>
                        <td class="px-6 py-4">
                            <div class="flex justify-center space-x-2">
                                <?php if ($can_pegawai_update): ?>
                                    <button onclick='editPegawai(<?= json_encode($e, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                        class="w-9 h-9 rounded-xl bg-blue-50 text-blue-500 hover:bg-blue-500 hover:text-white transition-all shadow-sm flex items-center justify-center">
                                        <i class="fas fa-eye text-xs"></i>
                                    </button>
                                    <?php if ($e['status'] == 'Aktif'): ?>
                                        <button onclick="confirmStatusToggle(<?= $e['id'] ?>, 'Nonaktif')"
                                            class="w-9 h-9 rounded-xl bg-orange-50 text-orange-500 hover:bg-orange-500 hover:text-white transition-all shadow-sm flex items-center justify-center">
                                            <i class="fas fa-user-slash text-xs"></i>
                                        </button>
                                    <?php else: ?>
                                        <button onclick="confirmStatusToggle(<?= $e['id'] ?>, 'Aktif')"
                                            class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-500 hover:bg-emerald-500 hover:text-white transition-all shadow-sm flex items-center justify-center">
                                            <i class="fas fa-user-check text-xs"></i>
                                        </button>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($can_pegawai_delete && $e['status'] === 'Nonaktif'): ?>
                                    <button onclick='confirmDeletePegawai(<?= (int) $e['id'] ?>, <?= json_encode((string) ($e["full_name"] ?? ''), JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                        class="w-9 h-9 rounded-xl bg-rose-50 text-rose-500 hover:bg-rose-500 hover:text-white transition-all shadow-sm flex items-center justify-center">
                                        <i class="fas fa-trash text-xs"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination Footer -->
    <?php if ($limit !== 'all' && $total_pages > 1): ?>
        <div
            class="px-6 py-4 bg-gray-50/50 border-t border-gray-100 flex flex-col md:flex-row justify-between items-center gap-4">
            <p class="text-xs font-bold text-gray-400">
                Showing <span class="text-gray-700"><?= min($offset + 1, $total_data) ?></span> to <span
                    class="text-gray-700"><?= min($offset + (int) $limit, $total_data) ?></span> of <span
                    class="text-gray-700"><?= $total_data ?></span> results
            </p>
            <div class="flex items-center gap-1">
                <?php if ($page > 1): ?>
                    <a href="?tab=<?= $tab ?>&limit=<?= $limit ?>&search=<?= $search ?>&page=<?= $page - 1 ?>"
                        class="w-8 h-8 flex items-center justify-center rounded-lg bg-white border border-gray-200 text-gray-500 hover:bg-blue-500 hover:text-white hover:border-blue-500 transition-all">
                        <i class="fas fa-chevron-left text-[10px]"></i>
                    </a>
                <?php endif; ?>

                <?php
                $start_p = max(1, $page - 2);
                $end_p = min($total_pages, $page + 2);
                for ($i = $start_p; $i <= $end_p; $i++):
                    ?>
                    <a href="?tab=<?= $tab ?>&limit=<?= $limit ?>&search=<?= $search ?>&page=<?= $i ?>"
                        class="w-8 h-8 flex items-center justify-center rounded-lg font-bold text-[10px] transition-all <?= $page == $i ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/20' : 'bg-white border border-gray-200 text-gray-500 hover:bg-gray-50' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $total_pages): ?>
                    <a href="?tab=<?= $tab ?>&limit=<?= $limit ?>&search=<?= $search ?>&page=<?= $page + 1 ?>"
                        class="w-8 h-8 flex items-center justify-center rounded-lg bg-white border border-gray-200 text-gray-500 hover:bg-blue-500 hover:text-white hover:border-blue-500 transition-all">
                        <i class="fas fa-chevron-right text-[10px]"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Tambah / Edit -->
<div id="modalTambah" class="fixed inset-0 z-[60] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity"
            onclick="closeModal('modalTambah')"></div>
        <div
            class="relative transform overflow-hidden rounded-[2.5rem] bg-white text-left shadow-2xl transition-all sm:w-full sm:max-w-5xl animate-scale-up">
            <form action="" method="POST">
                <?= csrf_field() ?>
                <div class="px-8 pt-8 pb-6 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
                    <div class="flex items-center space-x-4">
                        <div
                            class="w-12 h-12 rounded-2xl bg-blue-500 text-white flex items-center justify-center text-xl shadow-lg shadow-blue-500/20">
                            <i class="fas fa-plus"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-gray-800 tracking-tight">Tambah Pegawai Baru</h3>
                            <p class="text-sm text-gray-400 font-medium mt-1">Lengkapi data pegawai di bawah ini secara
                                teliti.</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeModal('modalTambah')"
                        class="text-gray-400 hover:text-gray-600 p-2 transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>

                <div class="px-10 py-8 max-h-[75vh] overflow-y-auto">
                    <div class="space-y-10">
                        <!-- Identitas Utama -->
                        <div class="border-l-4 border-blue-500 pl-6">
                            <h4 class="text-lg font-bold text-gray-800 mb-6">1. Identitas Inti</h4>
                            <div class="space-y-6">
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">ID Pegawai
                                            Internal</label>
                                        <input type="text" name="employee_id" id="tambah_employee_id" readonly
                                            class="w-full px-5 py-4 bg-gray-100 border border-gray-100 rounded-2xl outline-none transition-all text-sm font-bold text-blue-600">
                                        <p class="text-[10px] text-gray-400 mt-1 italic">*ID digenerate otomatis oleh
                                            sistem.</p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">NIY
                                            (Yayasan)</label>
                                        <input type="text" name="niy" placeholder="NIY"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-medium">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">NIK (KTP) <span
                                                class="text-red-500">*</span></label>
                                        <input type="text" name="nik" required placeholder="16 digit NIK"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-medium">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Data Diri -->
                        <div class="border-l-4 border-emerald-500 pl-6">
                            <h4 class="text-lg font-bold text-gray-800 mb-6">2. Profil Lengkap</h4>
                            <div class="space-y-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Nama Lengkap
                                            (Sesuai KTP) <span class="text-red-500">*</span></label>
                                        <input type="text" name="full_name" required placeholder="Nama Lengkap"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-medium">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Nama Lengkap +
                                            Gelar</label>
                                        <input type="text" name="name_with_title" placeholder="Gelar Opsional"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-medium">
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Jenis
                                            Kelamin</label>
                                        <select name="gender"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <option value="Laki-laki">Laki-laki</option>
                                            <option value="Perempuan">Perempuan</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Status
                                            Pernikahan</label>
                                        <select name="marital_status"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <option value="Belum Menikah">Belum Menikah</option>
                                            <option value="Menikah">Menikah</option>
                                            <option value="Cerai Hidup">Cerai Hidup</option>
                                            <option value="Cerai Mati">Cerai Mati</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Tempat
                                            Lahir</label>
                                        <input type="text" name="birth_place" placeholder="Kota Lahir"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Tanggal
                                            Lahir</label>
                                        <input type="date" name="birth_date"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-600 mb-2">Nama Ibu
                                        Kandung</label>
                                    <input type="text" name="mother_name" placeholder="Nama Ibu"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">No. HP (WhatsApp) <span class="text-red-500">*</span></label>
                                        <input type="text" name="phone" required placeholder="08xxxxxxxxxx"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Email <span class="text-red-500">*</span></label>
                                        <input type="email" name="email" required placeholder="email@contoh.com"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Pendidikan Terakhir</label>
                                        <input type="text" name="pendidikan_terakhir" placeholder="Contoh: S1 Pendidikan Agama" class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Disabilitas</label>
                                        <select name="disabilitas" class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <option value="Tidak">Tidak</option>
                                            <option value="Ya">Ya</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Kepegawaian -->
                        <div class="border-l-4 border-purple-500 pl-6">
                            <h4 class="text-lg font-bold text-gray-800 mb-6">3. Status Kepegawaian</h4>
                            <div class="space-y-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Unit
                                            Penempatan</label>
                                        <select name="employment_unit"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <?php foreach ($unit_options as $opt): ?>
                                                <option value="<?= $opt ?>"><?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Jabatan /
                                            Tugas</label>
                                        <select name="position"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <option value="">-- Pilih Jabatan --</option>
                                            <?php foreach ($position_options as $opt): ?>
                                                <option value="<?= $opt ?>"><?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Status
                                            Kerja</label>
                                        <select name="employment_status"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <?php foreach ($status_options as $opt): ?>
                                                <option value="<?= $opt ?>"><?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Tipe
                                            Pegawai</label>
                                        <select name="employment_type"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <option value="">-- Pilih Tipe --</option>
                                            <?php foreach ($type_options as $opt): ?>
                                                <option value="<?= $opt ?>"><?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Tanggal
                                            Diterima</label>
                                        <input type="date" name="hired_date"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-600 mb-2">Status Dapodik</label>
                                    <select name="dapodik_status"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                        <option value="Terdaftar">Terdaftar</option>
                                        <option value="Belum Terdaftar">Belum Terdaftar</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Lokasi -->
                        <div class="border-l-4 border-orange-500 pl-6">
                            <h4 class="text-lg font-bold text-gray-800 mb-6">4. Alamat & Domisili</h4>
                            <div class="space-y-8">
                                <!-- Alamat KTP -->
                                <div>
                                    <p class="text-xs font-bold text-gray-400 mb-4 tracking-wider">A. Alamat Sesuai KTP
                                    </p>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                                        <input type="text" name="ktp_regency" placeholder="Kabupaten / Kota"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                        <input type="text" name="ktp_district" placeholder="Kecamatan"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                        <input type="text" name="ktp_village" placeholder="Kelurahan / Desa"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                    <textarea name="ktp_address" rows="2" placeholder="Alamat Lengkap KTP"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium"></textarea>
                                </div>
                                <!-- Alamat Domisili -->
                                <div>
                                    <p class="text-xs font-bold text-gray-400 mb-4 tracking-wider">B. Alamat Domisili
                                        Sekarang</p>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                                        <input type="text" name="current_regency" placeholder="Kabupaten / Kota"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                        <input type="text" name="current_district" placeholder="Kecamatan"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                        <input type="text" name="current_village" placeholder="Kelurahan / Desa"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                    <textarea name="current_address" rows="2" placeholder="Alamat Domisili Sekarang"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-10 py-6 bg-gray-50 border-t border-gray-100 flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('modalTambah')"
                        class="px-6 py-4 text-sm font-semibold text-gray-400 hover:text-gray-600 transition-colors">Batal</button>
                    <button type="submit" name="tambah_pegawai" <?= !$can_pegawai_create ? 'disabled class="px-10 py-4 bg-gray-300 text-gray-500 font-bold rounded-2xl cursor-not-allowed text-sm"' : 'class="px-10 py-4 bg-blue-600 text-white font-bold rounded-2xl shadow-xl shadow-blue-600/20 active:scale-95 transition-all text-sm"' ?>>Simpan
                        Data</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit Pegawai (Jumbo Vertical Layout) -->
<div id="modalEdit" class="fixed inset-0 z-[60] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4 w-full">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" onclick="closeModal('modalEdit')">
        </div>
        <div
            class="relative transform overflow-hidden rounded-[2.5rem] bg-white text-left shadow-2xl transition-all sm:w-full sm:max-w-5xl animate-scale-up">
            <form action="" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="id" id="edit_id">

                <!-- Header -->
                <div class="px-8 pt-8 pb-6 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
                    <div class="flex items-center space-x-4">
                        <div
                            class="w-12 h-12 rounded-2xl bg-amber-500 text-white flex items-center justify-center text-xl shadow-lg shadow-amber-500/20">
                            <i class="fas fa-user-edit"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-gray-800 tracking-tight">Edit Detail Pegawai</h3>
                            <p class="text-sm text-gray-400 font-medium mt-1">Perbarui informasi data diri dan
                                kepegawaian di bawah ini.</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeModal('modalEdit')"
                        class="text-gray-400 hover:text-gray-600 p-2 transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>

                <!-- Body (Full Vertical Flow) -->
                <div class="px-10 py-8 max-h-[75vh] overflow-y-auto">
                    <div class="space-y-12">

                        <!-- Group 1: Identitas Inti -->
                        <div class="border-l-4 border-blue-500 pl-6">
                            <h4 class="text-lg font-bold text-gray-800 mb-6">1. Identitas Inti</h4>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-600 mb-2">ID Pegawai
                                        Internal</label>
                                    <input type="text" name="employee_id" id="edit_employee_id"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-medium">
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-600 mb-2">NIY (Yayasan)</label>
                                    <input type="text" name="niy" id="edit_niy"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-medium">
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-600 mb-2">NIK (Sesuai KTP) <span
                                            class="text-red-500">*</span></label>
                                    <input type="text" name="nik" id="edit_nik" required
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-medium">
                                </div>
                            </div>
                        </div>

                        <!-- Group 2: Profil Lengkap -->
                        <div class="border-l-4 border-emerald-500 pl-6">
                            <h4 class="text-lg font-bold text-gray-800 mb-6">2. Profil Lengkap</h4>
                            <div class="space-y-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Nama Lengkap
                                            (Tanpa Gelar) <span class="text-red-500">*</span></label>
                                        <input type="text" name="full_name" id="edit_full_name" required
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-medium text-gray-700">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Nama Lengkap +
                                            Gelar</label>
                                        <input type="text" name="name_with_title" id="edit_name_with_title"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all text-sm font-medium text-gray-700">
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Jenis
                                            Kelamin</label>
                                        <select name="gender" id="edit_gender"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <option value="Laki-laki">Laki-laki</option>
                                            <option value="Perempuan">Perempuan</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Status
                                            Nikah</label>
                                        <select name="marital_status" id="edit_marital_status"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <option value="Belum Menikah">Belum Menikah</option>
                                            <option value="Menikah">Menikah</option>
                                            <option value="Cerai Hidup">Cerai Hidup</option>
                                            <option value="Cerai Mati">Cerai Mati</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Tempat
                                            Lahir</label>
                                        <input type="text" name="birth_place" id="edit_birth_place"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Tanggal
                                            Lahir</label>
                                        <input type="date" name="birth_date" id="edit_birth_date"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-600 mb-2">Nama Ibu
                                        Kandung</label>
                                    <input type="text" name="mother_name" id="edit_mother_name"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">No. HP (WhatsApp) <span class="text-red-500">*</span></label>
                                        <input type="text" name="phone" id="edit_phone" required placeholder="08xxxxxxxxxx"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Email <span class="text-red-500">*</span></label>
                                        <input type="email" name="email" id="edit_email" required placeholder="email@contoh.com"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Pendidikan Terakhir</label>
                                        <input type="text" name="pendidikan_terakhir" id="edit_pendidikan_terakhir" class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Disabilitas</label>
                                        <select name="disabilitas" id="edit_disabilitas" class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <option value="Tidak">Tidak</option>
                                            <option value="Ya">Ya</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Group 3: Penempatan & Jabatan -->
                        <div class="border-l-4 border-purple-500 pl-6">
                            <h4 class="text-lg font-bold text-gray-800 mb-6">3. Status Kepegawaian</h4>
                            <div class="space-y-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Unit Tugas</label>
                                        <select name="employment_unit" id="edit_employment_unit"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <?php foreach ($unit_options as $opt): ?>
                                                <option value="<?= $opt ?>"><?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Jabatan Saat
                                            Ini</label>
                                        <select name="position" id="edit_position"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <option value="">-- Pilih Jabatan --</option>
                                            <?php foreach ($position_options as $opt): ?>
                                                <option value="<?= $opt ?>"><?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Status
                                            Kerja</label>
                                        <select name="employment_status" id="edit_employment_status"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <?php foreach ($status_options as $opt): ?>
                                                <option value="<?= $opt ?>"><?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Tipe Kerja</label>
                                        <select name="employment_type" id="edit_employment_type"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <option value="">-- Pilih Tipe --</option>
                                            <?php foreach ($type_options as $opt): ?>
                                                <option value="<?= $opt ?>"><?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Status
                                            Dapodik</label>
                                        <select name="dapodik_status" id="edit_dapodik_status"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                            <option value="Terdaftar">Terdaftar</option>
                                            <option value="Belum Terdaftar">Belum Terdaftar</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-600 mb-2">Tgl
                                            Bergabung</label>
                                        <input type="date" name="hired_date" id="edit_hired_date"
                                            class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Group 4: Alamat -->
                        <div class="border-l-4 border-orange-500 pl-6">
                            <h4 class="text-lg font-bold text-gray-800 mb-6">4. Alamat & Lokasi</h4>
                            <div class="space-y-8">
                                <!-- Alamat KTP -->
                                <div>
                                    <p class="text-xs font-bold text-gray-400 mb-4 tracking-wider">Alamat Sesuai KTP</p>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                                        <input type="text" name="ktp_regency" id="edit_ktp_regency"
                                            placeholder="Kota / Kab"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                        <input type="text" name="ktp_district" id="edit_ktp_district"
                                            placeholder="Kecamatan"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                        <input type="text" name="ktp_village" id="edit_ktp_village"
                                            placeholder="Kelurahan"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                    <textarea name="ktp_address" id="edit_ktp_address" rows="2"
                                        placeholder="Alamat Detail KTP"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium"></textarea>
                                </div>
                                <!-- Alamat Sekarang -->
                                <div>
                                    <p class="text-xs font-bold text-gray-400 mb-4 tracking-wider">Alamat Domisili
                                        Sekarang</p>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                                        <input type="text" name="current_regency" id="edit_current_regency"
                                            placeholder="Kota / Kab"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                        <input type="text" name="current_district" id="edit_current_district"
                                            placeholder="Kecamatan"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                        <input type="text" name="current_village" id="edit_current_village"
                                            placeholder="Kelurahan"
                                            class="px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium">
                                    </div>
                                    <textarea name="current_address" id="edit_current_address" rows="2"
                                        placeholder="Alamat Detail Sekarang"
                                        class="w-full px-5 py-4 bg-gray-50 border border-gray-100 rounded-2xl text-sm font-medium"></textarea>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Footer -->
                <div class="px-10 py-6 bg-gray-50 border-t border-gray-100 flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('modalEdit')"
                        class="px-6 py-4 text-sm font-semibold text-gray-400 hover:text-gray-600 transition-colors">Batal</button>
                    <button type="submit" name="update_pegawai" <?= !$can_pegawai_update ? 'disabled class="px-10 py-4 bg-gray-300 text-gray-500 font-bold rounded-2xl cursor-not-allowed text-sm"' : 'class="px-10 py-4 bg-amber-500 text-white font-bold rounded-2xl shadow-xl shadow-amber-500/30 active:scale-95 transition-all text-sm"' ?>>Update
                        Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Import Data Pegawai -->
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
            <h3 class="text-2xl font-black text-gray-800 mb-3 tracking-tight">Import Data Pegawai</h3>
            <p class="text-gray-400 font-medium text-sm leading-relaxed mb-8 px-4">
                Pastikan file CSV Anda mengikuti format template yang disediakan untuk menghindari error.
            </p>

            <form action="" method="POST" enctype="multipart/form-data">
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
                        <input type="file" name="file_csv" accept=".csv" required class="hidden"
                            onchange="updateFileName(this)">
                    </label>
                    <p id="fileNameDisplay" class="text-xs text-emerald-600 font-bold mt-3 min-h-[1.25rem]"></p>
                </div>

                <!-- Download Template -->
                <a href="<?= APP_URL ?>/assets/templates/pegawai_template.csv"
                    class="inline-flex items-center text-blue-500 font-bold text-xs hover:text-blue-600 mb-10 transition-colors bg-blue-50/50 px-4 py-2 rounded-full border border-blue-100/50 hover:bg-blue-50">
                    <i class="fas fa-download mr-2"></i> Download Template CSV
                </a>

                <!-- Buttons -->
                <div class="flex justify-center gap-4 border-t border-gray-100 pt-8">
                    <button type="button" onclick="closeModal('modalImport')"
                        class="px-8 py-4 rounded-2xl font-bold text-gray-400 hover:text-gray-600 hover:bg-gray-50 transition-all text-xs uppercase tracking-wider">
                        Batal
                    </button>
                    <button type="submit" name="import_csv" <?= !$can_pegawai_create ? 'disabled class="px-10 py-4 rounded-2xl bg-gray-300 text-gray-500 font-bold cursor-not-allowed text-xs uppercase tracking-wider"' : 'class="px-10 py-4 rounded-2xl bg-emerald-500 text-white font-bold shadow-xl shadow-emerald-500/20 hover:bg-emerald-600 transition-all transform active:scale-95 text-xs uppercase tracking-wider"' ?>>
                        Proses Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function openModal(id) {
        if (id === 'modalTambah') {
            generateEmployeeID();
        }
        $(`#${id}`).removeClass('hidden').addClass('flex');
        $('body').addClass('overflow-hidden');
    }

    function closeModal(id) {
        $(`#${id}`).addClass('hidden').removeClass('flex');
        $('body').removeClass('overflow-hidden');
    }

    function generateEmployeeID() {
        const now = new Date();
        const dateStr = now.getDate().toString().padStart(2, '0') +
            (now.getMonth() + 1).toString().padStart(2, '0') +
            now.getFullYear();
        const timeStr = now.getHours().toString().padStart(2, '0') +
            now.getMinutes().toString().padStart(2, '0') +
            now.getSeconds().toString().padStart(2, '0');
        const randomStr = Math.floor(100000 + Math.random() * 900000).toString();
        const finalID = `PGW-${dateStr}${timeStr}${randomStr}`;
        $('#tambah_employee_id').val(finalID);
    }

    function updateFileName(input) {
        if (input.files && input.files[0]) {
            const name = input.files[0].name;
            $('#fileName').text(name).removeClass('text-gray-500').addClass('text-emerald-700');
        }
    }

    function confirmStatusToggle(id, status) {
        const title = status == 'Nonaktif' ? 'Nonaktifkan Pegawai?' : 'Aktifkan Pegawai?';
        const msg = status == 'Nonaktif' ? 'Pegawai akan dipindahkan ke tab Nonaktif.' : 'Pegawai akan kembali aktif di sistem.';
        const type = status == 'Nonaktif' ? 'warning' : 'info';

        confirmDialog(title, msg, type, status.toUpperCase(), function () {
            window.location.href = `?toggle_status=1&id=${id}&status=${status}`;
        });
    }

    function confirmDeletePegawai(id, fullName) {
        const csrfToken = '<?= csrf_token() ?>';
        const safeName = (fullName || 'pegawai').toString();
        const title = 'Hapus Data Pegawai?';
        const msg = `Data ${safeName} akan dihapus permanen. Hanya bisa dihapus jika statusnya Nonaktif.`;

        confirmDialog(title, msg, 'danger', 'HAPUS', function () {
            window.location.href = `?delete_pegawai=1&id=${id}&csrf_token=${encodeURIComponent(csrfToken)}`;
        });
    }

    function editPegawai(data) {
        $('#edit_id').val(data.id);
        $('#edit_employee_id').val(data.employee_id);
        $('#edit_niy').val(data.niy);
        $('#edit_nik').val(data.nik);
        $('#edit_full_name').val(data.full_name);
        $('#edit_name_with_title').val(data.name_with_title);
        $('#edit_gender').val(data.gender);
        $('#edit_marital_status').val(data.marital_status);
        $('#edit_birth_place').val(data.birth_place);
        $('#edit_birth_date').val(data.birth_date);
        $('#edit_mother_name').val(data.mother_name);
        $('#edit_phone').val(data.phone);
        $('#edit_email').val(data.email);
        $('#edit_employment_unit').val(data.employment_unit);
        $('#edit_position').val(data.position);
        $('#edit_employment_status').val(data.employment_status);
        $('#edit_employment_type').val(data.employment_type);
        $('#edit_hired_date').val(data.hired_date);
        $('#edit_dapodik_status').val(data.dapodik_status);
        $('#edit_pendidikan_terakhir').val(data.pendidikan_terakhir);
        $('#edit_disabilitas').val(data.disabilitas);
        $('#edit_ktp_regency').val(data.ktp_regency);
        $('#edit_ktp_district').val(data.ktp_district);
        $('#edit_ktp_village').val(data.ktp_village);
        $('#edit_ktp_address').val(data.ktp_address);
        $('#edit_current_regency').val(data.current_regency);
        $('#edit_current_district').val(data.current_district);
        $('#edit_current_village').val(data.current_village);
        $('#edit_current_address').val(data.current_address);

        openModal('modalEdit');
    }

    // Smart Global Search with Debounce
    let searchTimeout;
    $('#liveSearch').on('keyup', function () {
        const value = $(this).val();
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(function () {
            const url = new URL(window.location.href);
            url.searchParams.set('search', value);
            url.searchParams.set('page', 1);
            window.location.href = url.href;
        }, 700);
    });

    // Auto focus search
    const searchInput = $('#liveSearch');
    if (searchInput.length && searchInput.val() !== "") {
        const strLength = searchInput.val().length;
        searchInput.focus();
        searchInput[0].setSelectionRange(strLength, strLength);
    }
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
