<?php
$page_title = 'Referensi Data';
$active_menu = 'referensi';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role('Superadmin');
check_permission('master_reference', 'view');
ensure_base_role_reference_table();

$tab = $_GET['tab'] ?? 'jabatan';
$can_ref_create = user_can('master_reference', 'create', true);
$can_ref_update = user_can('master_reference', 'update', true);
$can_ref_delete = user_can('master_reference', 'delete', true);

// --- Generic CRUD Handlers ---

// Jabatan
if (isset($_POST['save_position'])) {
    ensure_can('master_reference', ($_POST['id'] ?? null) ? 'update' : 'create', '?tab=jabatan');
    $id = $_POST['id'] ?? null;
    $name = sanitize($_POST['name']);
    if ($id) $pdo->prepare("UPDATE ref_positions SET position_name = ? WHERE id = ?")->execute([$name, $id]);
    else $pdo->prepare("INSERT INTO ref_positions (position_name) VALUES (?)")->execute([$name]);
    header("Location: ?tab=jabatan"); exit;
}
if (isset($_GET['delete_position'])) {
    ensure_can('master_reference', 'delete', '?tab=jabatan');
    $pdo->prepare("DELETE FROM ref_positions WHERE id = ?")->execute([$_GET['delete_position']]);
    header("Location: ?tab=jabatan"); exit;
}

// Tipe Pegawai
if (isset($_POST['save_type'])) {
    ensure_can('master_reference', ($_POST['id'] ?? null) ? 'update' : 'create', '?tab=tipe');
    $id = $_POST['id'] ?? null;
    $name = sanitize($_POST['name']);
    if ($id) $pdo->prepare("UPDATE ref_employment_types SET type_name = ? WHERE id = ?")->execute([$name, $id]);
    else $pdo->prepare("INSERT INTO ref_employment_types (type_name) VALUES (?)")->execute([$name]);
    header("Location: ?tab=tipe"); exit;
}
if (isset($_GET['delete_type'])) {
    ensure_can('master_reference', 'delete', '?tab=tipe');
    $pdo->prepare("DELETE FROM ref_employment_types WHERE id = ?")->execute([$_GET['delete_type']]);
    header("Location: ?tab=tipe"); exit;
}

// Jenjang (Education Levels)
if (isset($_POST['save_level'])) {
    ensure_can('master_reference', ($_POST['id'] ?? null) ? 'update' : 'create', '?tab=jenjang');
    $id = $_POST['id'] ?? null;
    $name = sanitize($_POST['name']);
    if ($id) $pdo->prepare("UPDATE ref_education_levels SET level_name = ? WHERE id = ?")->execute([$name, $id]);
    else $pdo->prepare("INSERT INTO ref_education_levels (level_name) VALUES (?)")->execute([$name]);
    header("Location: ?tab=jenjang"); exit;
}
if (isset($_GET['delete_level'])) {
    ensure_can('master_reference', 'delete', '?tab=jenjang');
    $pdo->prepare("DELETE FROM ref_education_levels WHERE id = ?")->execute([$_GET['delete_level']]);
    header("Location: ?tab=jenjang"); exit;
}

// Semester
if (isset($_POST['save_semester'])) {
    ensure_can('master_reference', ($_POST['id'] ?? null) ? 'update' : 'create', '?tab=semester');
    $id = $_POST['id'] ?? null;
    $name = sanitize($_POST['name']);
    if ($id) $pdo->prepare("UPDATE ref_semesters SET semester_name = ? WHERE id = ?")->execute([$name, $id]);
    else $pdo->prepare("INSERT INTO ref_semesters (semester_name) VALUES (?)")->execute([$name]);
    header("Location: ?tab=semester"); exit;
}
if (isset($_GET['activate_semester'])) {
    ensure_can('master_reference', 'update', '?tab=semester');
    $id = $_GET['activate_semester'];
    $pdo->exec("UPDATE ref_semesters SET is_active = 0"); // Deactivate all
    $pdo->prepare("UPDATE ref_semesters SET is_active = 1 WHERE id = ?")->execute([$id]); // Activate one
    header("Location: ?tab=semester"); exit;
}
if (isset($_GET['delete_semester'])) {
    ensure_can('master_reference', 'delete', '?tab=semester');
    $pdo->prepare("DELETE FROM ref_semesters WHERE id = ?")->execute([$_GET['delete_semester']]);
    header("Location: ?tab=semester"); exit;
}

// Pekerjaan (Occupations)
if (isset($_POST['save_occupation'])) {
    ensure_can('master_reference', ($_POST['id'] ?? null) ? 'update' : 'create', '?tab=pekerjaan');
    $id = $_POST['id'] ?? null;
    $name = sanitize($_POST['name']);
    if ($id) $pdo->prepare("UPDATE ref_occupations SET occupation_name = ? WHERE id = ?")->execute([$name, $id]);
    else $pdo->prepare("INSERT INTO ref_occupations (occupation_name) VALUES (?)")->execute([$name]);
    header("Location: ?tab=pekerjaan"); exit;
}
if (isset($_GET['delete_occupation'])) {
    ensure_can('master_reference', 'delete', '?tab=pekerjaan');
    $pdo->prepare("DELETE FROM ref_occupations WHERE id = ?")->execute([$_GET['delete_occupation']]);
    header("Location: ?tab=pekerjaan"); exit;
}

// Gaji (Salary Ranges)
if (isset($_POST['save_salary'])) {
    ensure_can('master_reference', ($_POST['id'] ?? null) ? 'update' : 'create', '?tab=gaji');
    $id = $_POST['id'] ?? null;
    $name = sanitize($_POST['name']);
    if ($id) $pdo->prepare("UPDATE ref_salary_ranges SET range_name = ? WHERE id = ?")->execute([$name, $id]);
    else $pdo->prepare("INSERT INTO ref_salary_ranges (range_name) VALUES (?)")->execute([$name]);
    header("Location: ?tab=gaji"); exit;
}
if (isset($_GET['delete_salary'])) {
    ensure_can('master_reference', 'delete', '?tab=gaji');
    $pdo->prepare("DELETE FROM ref_salary_ranges WHERE id = ?")->execute([$_GET['delete_salary']]);
    header("Location: ?tab=gaji"); exit;
}

// Base Role (for Dynamic Role profile source)
if (isset($_POST['save_base_role'])) {
    ensure_can('master_reference', ($_POST['id'] ?? null) ? 'update' : 'create', '?tab=base-role');
    $id = $_POST['id'] ?? null;
    $name = preg_replace('/\s+/', ' ', trim((string) ($_POST['name'] ?? '')));

    if ($name === '') {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Nama base role wajib diisi.'];
        header("Location: ?tab=base-role");
        exit;
    }
    if (function_exists('mb_strlen') ? mb_strlen($name) > 50 : strlen($name) > 50) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Nama base role maksimal 50 karakter.'];
        header("Location: ?tab=base-role");
        exit;
    }

    try {
        if ($id) {
            $pdo->prepare("UPDATE ref_base_roles SET role_name = ? WHERE id = ?")->execute([$name, $id]);
        } else {
            $pdo->prepare("INSERT INTO ref_base_roles (role_name, sort_order, is_active) VALUES (?, 999, 1)")->execute([$name]);
        }
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Base role berhasil disimpan.'];
    } catch (Exception $e) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal simpan base role: ' . $e->getMessage()];
    }

    header("Location: ?tab=base-role");
    exit;
}
if (isset($_GET['delete_base_role'])) {
    ensure_can('master_reference', 'delete', '?tab=base-role');
    $id = (int) $_GET['delete_base_role'];

    $stmt = $pdo->prepare("SELECT role_name FROM ref_base_roles WHERE id = ?");
    $stmt->execute([$id]);
    $role_name = $stmt->fetchColumn();

    if ($role_name !== false) {
        $stmtUsedDyn = $pdo->prepare("SELECT COUNT(*) FROM access_roles WHERE base_role = ?");
        $stmtUsedDyn->execute([$role_name]);
        $used_dynamic = (int) $stmtUsedDyn->fetchColumn();

        $stmtUsedUser = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = ?");
        $stmtUsedUser->execute([$role_name]);
        $used_users = (int) $stmtUsedUser->fetchColumn();

        if ($used_dynamic > 0 || $used_users > 0) {
            $_SESSION['flash'] = [
                'type' => 'warning',
                'message' => 'Base role dipakai di data lain (role dinamis/user), jadi tidak bisa dihapus.'
            ];
        } else {
            $pdo->prepare("DELETE FROM ref_base_roles WHERE id = ?")->execute([$id]);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Base role berhasil dihapus.'];
        }
    }

    header("Location: ?tab=base-role");
    exit;
}


// Fetch Data
$positions = $pdo->query("SELECT * FROM ref_positions ORDER BY position_name ASC")->fetchAll();
$types = $pdo->query("SELECT * FROM ref_employment_types ORDER BY type_name ASC")->fetchAll();
$levels = $pdo->query("SELECT * FROM ref_education_levels ORDER BY sort_order ASC, level_name ASC")->fetchAll();
$semesters = $pdo->query("SELECT * FROM ref_semesters ORDER BY id ASC")->fetchAll();
$occupations = $pdo->query("SELECT * FROM ref_occupations ORDER BY occupation_name ASC")->fetchAll();
$salaries = $pdo->query("SELECT * FROM ref_salary_ranges ORDER BY id ASC")->fetchAll();
$base_roles_ref = $pdo->query("SELECT * FROM ref_base_roles ORDER BY sort_order ASC, role_name ASC")->fetchAll();

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="mb-8">
    <h1 class="text-2xl font-bold text-gray-800">Referensi Data</h1>
    <p class="text-gray-500">Kelola master data referensi sistem.</p>
</div>

<!-- Tabs Navigation -->
<div class="flex flex-wrap gap-2 bg-white p-2 rounded-2xl shadow-sm border border-gray-100 w-full mb-6">
    <?php 
    $tabs = [
        'jabatan' => 'Jabatan (Posisi)',
        'tipe' => 'Tipe Pegawai',
        'jenjang' => 'Jenjang',
        'semester' => 'Semester / Tahun Ajaran',
        'pekerjaan' => 'Pekerjaan',
        'gaji' => 'Rentang Gaji',
        'base-role' => 'Base Role'
    ];
    foreach($tabs as $key => $label): ?>
    <a href="?tab=<?= $key ?>"
        class="px-5 py-2.5 rounded-xl font-bold text-sm transition-all <?= $tab == $key ? 'bg-blue-500 text-white shadow-lg shadow-blue-500/30' : 'text-gray-500 hover:bg-gray-50' ?>">
        <?= $label ?>
    </a>
    <?php endforeach; ?>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden max-w-4xl min-h-[400px]">
    
    <!-- Render helper function -->
    <?php 
    function renderRefTable($data, $type, $title, $placeholder) {
        global $can_ref_create, $can_ref_update, $can_ref_delete;
        // Special render for Semester to show Active badge and Activate button
        $isSemester = ($type === 'Semester');
    ?>
    <div class="p-6 border-b border-gray-100 flex justify-between items-center">
        <h3 class="font-bold text-gray-800"><?= $title ?></h3>
        <?php if ($can_ref_create): ?>
            <button onclick="openModal('modal<?= $type ?>')" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-xl text-xs font-bold shadow-lg shadow-blue-500/20 active:scale-95 transition-all">
                <i class="fas fa-plus mr-1"></i> TAMBAH
            </button>
        <?php endif; ?>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left">
            <thead class="bg-gray-50 text-gray-400 uppercase text-[10px] font-bold tracking-widest">
                <tr>
                    <th class="px-6 py-4 w-16 text-center">No</th>
                    <th class="px-6 py-4">Nama</th>
                    <?php if($isSemester): ?><th class="px-6 py-4 text-center">Status</th><?php endif; ?>
                    <th class="px-6 py-4 text-center w-32">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if (empty($data)): ?>
                    <tr><td colspan="<?= $isSemester ? 4 : 3 ?>" class="px-6 py-8 text-center text-gray-400 italic">Belum ada data.</td></tr>
                <?php endif; ?>
                <?php $no = 1; foreach ($data as $row): 
                    $nameKey = $type == 'Jabatan' ? 'position_name' : ($type == 'Tipe' ? 'type_name' : ($type == 'Jenjang' ? 'level_name' : ($type == 'Semester' ? 'semester_name' : ($type == 'Pekerjaan' ? 'occupation_name' : ($type == 'Gaji' ? 'range_name' : ($type == 'BaseRole' ? 'role_name' : 'name'))))));
                    $val = htmlspecialchars($row[$nameKey]);
                ?>
                    <tr class="hover:bg-gray-50/50 transition-colors group">
                        <td class="px-6 py-4 text-center text-gray-400 font-medium"><?= $no++ ?></td>
                        <td class="px-6 py-4 font-bold text-gray-700"><?= $val ?></td>
                        <?php if($isSemester): ?>
                        <td class="px-6 py-4 text-center">
                            <?php if($row['is_active']): ?>
                                <span class="px-3 py-1 bg-emerald-100 text-emerald-600 rounded-full text-xs font-bold">Aktif</span>
                            <?php elseif($can_ref_update): ?>
                                <a href="?tab=semester&activate_semester=<?= $row['id'] ?>" class="px-3 py-1 bg-gray-100 text-gray-400 rounded-full text-xs font-bold hover:bg-emerald-500 hover:text-white transition-colors">Aktifkan</a>
                            <?php else: ?>
                                <span class="px-3 py-1 bg-gray-100 text-gray-400 rounded-full text-xs font-bold">Nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                        <td class="px-6 py-4 text-center">
                            <div class="flex items-center justify-center space-x-2">
                                <?php if ($can_ref_update): ?>
                                    <button onclick="edit('<?= $type ?>', <?= $row['id'] ?>, '<?= $val ?>')" class="w-8 h-8 rounded-lg bg-amber-50 text-amber-500 flex items-center justify-center hover:bg-amber-100 transition-colors"><i class="fas fa-edit text-sm"></i></button>
                                <?php endif; ?>
                                <?php if ($can_ref_delete): ?>
                                    <button onclick="del('<?= $type ?>', <?= $row['id'] ?>, '<?= $val ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-500 flex items-center justify-center hover:bg-red-100 transition-colors"><i class="fas fa-trash-alt text-sm"></i></button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Modal for this type -->
    <div id="modal<?= $type ?>" class="fixed inset-0 z-[60] hidden overflow-y-auto overflow-x-hidden">
        <div class="flex items-center justify-center min-h-screen p-4 w-full">
            <div class="fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity" onclick="closeModal('modal<?= $type ?>')"></div>
            <div class="relative bg-white rounded-[2rem] shadow-2xl w-full max-w-md overflow-hidden transform transition-all duration-300">
                <div class="bg-blue-500 p-6 text-white flex justify-between items-center">
                    <h3 id="modalTitle<?= $type ?>" class="text-xl font-bold">Tambah <?= $title ?></h3>
                    <button onclick="closeModal('modal<?= $type ?>')" class="text-white/80 hover:text-white"><i class="fas fa-times"></i></button>
                </div>
                <form action="" method="POST" class="p-8 space-y-4">
                    <input type="hidden" name="id" id="id<?= $type ?>">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">Nama <?= $title ?></label>
                        <input type="text" name="name" id="name<?= $type ?>" required
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all"
                            placeholder="<?= $placeholder ?>">
                    </div>
                    <div class="pt-4 flex space-x-3">
                        <button type="button" onclick="closeModal('modal<?= $type ?>')" class="flex-1 px-6 py-3 border border-gray-200 rounded-xl font-bold text-gray-500 hover:bg-gray-50 transition-all">BATAL</button>
                        <?php 
                            $saveName = 'save_' . strtolower(($type == 'Jabatan' ? 'position' : ($type == 'Tipe' ? 'type' : ($type == 'Jenjang' ? 'level' : ($type == 'Semester' ? 'semester' : ($type == 'Pekerjaan' ? 'occupation' : ($type == 'Gaji' ? 'salary' : ($type == 'BaseRole' ? 'base_role' : '')))))))); 
                        ?>
                        <button type="submit" name="<?= $saveName ?>" class="flex-1 px-6 py-3 bg-blue-500 text-white rounded-xl font-bold hover:bg-blue-600 shadow-lg shadow-blue-500/20 transition-all">SIMPAN</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php } ?>

    <!-- Render Tabs Content -->
    <div class="<?= $tab == 'jabatan' ? 'block' : 'hidden' ?>"><?php renderRefTable($positions, 'Jabatan', 'Daftar Jabatan', 'Contoh: Kepala Sekolah'); ?></div>
    <div class="<?= $tab == 'tipe' ? 'block' : 'hidden' ?>"><?php renderRefTable($types, 'Tipe', 'Daftar Tipe Pegawai', 'Contoh: Struktural'); ?></div>
    <div class="<?= $tab == 'jenjang' ? 'block' : 'hidden' ?>"><?php renderRefTable($levels, 'Jenjang', 'Daftar Jenjang Pendidikan', 'Contoh: SD'); ?></div>
    <div class="<?= $tab == 'semester' ? 'block' : 'hidden' ?>"><?php renderRefTable($semesters, 'Semester', 'Daftar Semester', 'Contoh: 2024/2025 Ganjil'); ?></div>
    <div class="<?= $tab == 'pekerjaan' ? 'block' : 'hidden' ?>"><?php renderRefTable($occupations, 'Pekerjaan', 'Daftar Pekerjaan', 'Contoh: PNS'); ?></div>
    <div class="<?= $tab == 'gaji' ? 'block' : 'hidden' ?>"><?php renderRefTable($salaries, 'Gaji', 'Daftar Rentang Gaji', 'Contoh: 1 - 3 Juta'); ?></div>
    <div class="<?= $tab == 'base-role' ? 'block' : 'hidden' ?>"><?php renderRefTable($base_roles_ref, 'BaseRole', 'Daftar Base Role', 'Contoh: Sekretaris Yayasan'); ?></div>

</div>

<script>
    function refTypeLabel(type) {
        if (type === 'Jabatan') return 'Jabatan';
        if (type === 'Tipe') return 'Tipe Pegawai';
        if (type === 'Jenjang') return 'Jenjang';
        if (type === 'Semester') return 'Semester';
        if (type === 'Pekerjaan') return 'Pekerjaan';
        if (type === 'Gaji') return 'Rentang Gaji';
        if (type === 'BaseRole') return 'Base Role';
        return type;
    }

    function openModal(id) {
        $('#' + id).removeClass('hidden').addClass('flex');
        $('body').addClass('overflow-hidden');
    }

    function closeModal(id) {
        $('#' + id).addClass('hidden').removeClass('flex');
        $('body').removeClass('overflow-hidden');
        // Reset inputs deeply
        $('#' + id).find('input[type=text], input[type=hidden]').val('');
        // Reset title (naive approach)
        let type = id.replace('modal', '');
        $('#modalTitle' + type).text('Tambah ' + refTypeLabel(type));
    }

    function edit(type, id, name) {
        $('#id' + type).val(id);
        $('#name' + type).val(name);
        $('#modalTitle' + type).text('Edit ' + refTypeLabel(type));
        openModal('modal' + type);
    }

    function del(type, id, name) {
        let param = '';
        let tabSlug = type.toLowerCase();
        if(type === 'Jabatan') param = 'delete_position';
        if(type === 'Tipe') param = 'delete_type';
        if(type === 'Jenjang') param = 'delete_level';
        if(type === 'Semester') param = 'delete_semester';
        if(type === 'Pekerjaan') param = 'delete_occupation';
        if(type === 'Gaji') param = 'delete_salary';
        if(type === 'BaseRole') {
            param = 'delete_base_role';
            tabSlug = 'base-role';
        }

        confirmDialog('Hapus Data?', 'Yakin ingin menghapus "' + name + '"?', 'danger', 'HAPUS', function() {
            window.location.href = '?' + param + '=' + id + '&tab=' + tabSlug;
        });
    }
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
