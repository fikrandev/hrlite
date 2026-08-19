<?php
$page_title = 'Manajemen User';
$active_menu = 'users';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role('Superadmin');
ensure_access_control_schema();
check_permission('user_management', 'view');
$superadmin_users_url = (APP_BASE_PATH ?: '') . '/superadmin/users.php';
$superadmin_print_accounts_url = (APP_BASE_PATH ?: '') . '/superadmin/print_accounts.php';

// --- Handler CRUD ---
if (isset($_GET['check_username'])) {
    header('Content-Type: application/json');

    $username = trim((string) ($_GET['username'] ?? ''));
    $exclude_id = !empty($_GET['exclude_id']) ? (int) $_GET['exclude_id'] : 0;

    if ($username === '') {
        echo json_encode([
            'available' => false,
            'message' => 'Username wajib diisi.'
        ]);
        exit;
    }

    $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE LOWER(username) = LOWER(?) AND id != ? LIMIT 1");
    $stmtCheck->execute([$username, $exclude_id]);
    $exists = (bool) $stmtCheck->fetchColumn();

    echo json_encode([
        'available' => !$exists,
        'message' => $exists ? 'Username sudah digunakan, silakan pakai username lain.' : ''
    ]);
    exit;
}

// Bulk generate akun Guru dari data pegawai.
if (isset($_POST['generate_guru_accounts'])) {
    if (!user_can('user_management', 'create', true) && !user_can('user_management', 'update', true)) {
        redirect($superadmin_users_url, 'error', 'Role Anda tidak punya izin generate akun.');
    }

    $bulk_domain = 'binainsanpalu.sch.id';
    $bulk_password_plain = trim((string) ($_POST['bulk_password'] ?? 'F55117002@akun'));
    $max_local_len = (int) ($_POST['bulk_username_max_len'] ?? 12);
    if ($max_local_len < 8) {
        $max_local_len = 8;
    } elseif ($max_local_len > 24) {
        $max_local_len = 24;
    }

    if ($bulk_password_plain === '') {
        redirect($superadmin_users_url, 'error', 'Password default bulk tidak boleh kosong.');
    }

    $normalize_name_tokens = function ($full_name) {
        $name = strtolower(trim((string) $full_name));
        $name = preg_replace('/[^a-z0-9\s]/', ' ', $name);
        $raw_parts = preg_split('/\s+/', $name) ?: [];

        $stop_tokens = [
            'dr',
            'dra',
            'drs',
            'hj',
            'h',
            'ir',
            'prof',
            's',
            'pd',
            'm',
            'mpd',
            'mt',
            'ma',
            'sag',
            'ssi',
            'spsi',
            'st',
            'lc',
            'sh',
            'spd',
            'spdi'
        ];

        $parts = [];
        foreach ($raw_parts as $part) {
            $part = trim((string) $part);
            if ($part === '' || strlen($part) < 2) {
                continue;
            }
            if (in_array($part, $stop_tokens, true)) {
                continue;
            }
            $parts[] = $part;
        }

        if (empty($parts)) {
            $parts[] = 'guru';
        }

        return $parts;
    };

    $build_local_candidates = function ($full_name, $max_len) use ($normalize_name_tokens) {
        $parts = $normalize_name_tokens($full_name);
        $first = $parts[0] ?? 'guru';
        $second = $parts[1] ?? '';
        $last = $parts[count($parts) - 1] ?? $first;

        $candidates = [];
        if ($second !== '') {
            $candidates[] = $first . $second;
        }
        if ($last !== '' && $last !== $second) {
            $candidates[] = $first . $last;
        }
        if (count($parts) >= 3) {
            $candidates[] = $first . substr($parts[1], 0, 1) . $last;
        }
        $candidates[] = $first;
        $candidates[] = implode('', array_slice($parts, 0, 3));

        $normalized = [];
        foreach ($candidates as $cand) {
            $cand = strtolower((string) $cand);
            $cand = preg_replace('/[^a-z0-9]/', '', $cand);
            if ($cand === '') {
                continue;
            }
            $cand = substr($cand, 0, $max_len);
            if ($cand !== '' && !in_array($cand, $normalized, true)) {
                $normalized[] = $cand;
            }
        }

        if (empty($normalized)) {
            $normalized[] = 'guru';
        }

        return $normalized;
    };

    $pick_unique_email = function (array $locals, $domain, $max_len, array &$taken_map) {
        foreach ($locals as $local) {
            $base = substr((string) $local, 0, $max_len);
            if ($base === '') {
                continue;
            }

            for ($i = 0; $i < 300; $i++) {
                $suffix = $i === 0 ? '' : (string) ($i + 1);
                $cut_len = $max_len - strlen($suffix);
                if ($cut_len < 3) {
                    $cut_len = 3;
                }
                $final_local = substr($base, 0, $cut_len) . $suffix;
                $email = $final_local . '@' . $domain;
                $key = strtolower($email);

                if (!isset($taken_map[$key])) {
                    return $email;
                }
            }
        }

        for ($i = 1; $i <= 300; $i++) {
            $fallback_local = 'guru' . $i;
            $fallback_local = substr($fallback_local, 0, $max_len);
            $email = $fallback_local . '@' . $domain;
            $key = strtolower($email);
            if (!isset($taken_map[$key])) {
                return $email;
            }
        }

        return null;
    };

    try {
        $teachers = $pdo->query("
            SELECT id, full_name, niy, employee_id, employment_type, position, status
            FROM employees
            WHERE status = 'Aktif'
              AND (
                    LOWER(COALESCE(employment_type, '')) LIKE '%guru%'
                 OR LOWER(COALESCE(position, '')) LIKE '%guru%'
              )
            ORDER BY full_name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        if (empty($teachers)) {
            redirect($superadmin_users_url, 'warning', 'Tidak ada data pegawai Guru aktif yang ditemukan.');
        }

        $existing_usernames = $pdo->query("
            SELECT LOWER(TRIM(username)) AS username_lc
            FROM users
            WHERE username IS NOT NULL AND TRIM(username) <> ''
        ")->fetchAll(PDO::FETCH_COLUMN);
        $taken_map = [];
        foreach ($existing_usernames as $u_lc) {
            $u_lc = trim((string) $u_lc);
            if ($u_lc !== '') {
                $taken_map[$u_lc] = true;
            }
        }

        $stmt_find_user = $pdo->prepare("SELECT id, username, role FROM users WHERE employee_id = ? LIMIT 1");
        $stmt_update_user = $pdo->prepare("
            UPDATE users
            SET username = ?, password = ?, nama_lengkap = ?, role = 'Guru', status = 'Aktif', access_role_id = NULL
            WHERE id = ?
        ");
        $stmt_insert_user = $pdo->prepare("
            INSERT INTO users (username, password, nama_lengkap, role, status, employee_id, access_role_id)
            VALUES (?, ?, ?, 'Guru', 'Aktif', ?, NULL)
        ");

        $created = 0;
        $updated = 0;
        $skipped = 0;

        $pdo->beginTransaction();
        foreach ($teachers as $teacher) {
            $emp_id = (int) ($teacher['id'] ?? 0);
            if ($emp_id <= 0) {
                $skipped++;
                continue;
            }

            $stmt_find_user->execute([$emp_id]);
            $existing_user = $stmt_find_user->fetch(PDO::FETCH_ASSOC);

            if ($existing_user) {
                $existing_role = normalize_system_role($existing_user['role'] ?? '');
                if ($existing_role === 'Superadmin') {
                    $skipped++;
                    continue;
                }

                $existing_username_key = strtolower(trim((string) ($existing_user['username'] ?? '')));
                if ($existing_username_key !== '') {
                    unset($taken_map[$existing_username_key]);
                }
            }

            $locals = $build_local_candidates($teacher['full_name'] ?? '', $max_local_len);
            $email = $pick_unique_email($locals, $bulk_domain, $max_local_len, $taken_map);
            if (!$email) {
                if ($existing_user && !empty($existing_user['username'])) {
                    $taken_map[strtolower(trim((string) $existing_user['username']))] = true;
                }
                $skipped++;
                continue;
            }

            $taken_map[strtolower($email)] = true;
            $password_hash = password_hash($bulk_password_plain, PASSWORD_DEFAULT);
            $full_name = trim((string) ($teacher['full_name'] ?? ''));

            if ($existing_user) {
                $stmt_update_user->execute([$email, $password_hash, $full_name, (int) $existing_user['id']]);
                $updated++;
            } else {
                $stmt_insert_user->execute([$email, $password_hash, $full_name, $emp_id]);
                $created++;
            }
        }
        $pdo->commit();

        // Simpan informasi generate terakhir untuk kebutuhan export akun.
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS settings (
                    setting_key VARCHAR(50) PRIMARY KEY,
                    setting_value TEXT,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                )
            ");
            $stmtSaveSetting = $pdo->prepare("
                INSERT INTO settings (setting_key, setting_value)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            $stmtSaveSetting->execute(['bulk_guru_last_password', $bulk_password_plain]);
            $stmtSaveSetting->execute(['bulk_guru_last_generated_at', date('Y-m-d H:i:s')]);
        } catch (Exception $e) {
            // Tidak mengganggu proses utama jika gagal simpan metadata.
        }

        $msg = "Generate akun Guru selesai: {$created} dibuat, {$updated} diperbarui, {$skipped} dilewati.";
        redirect($superadmin_users_url, 'success', $msg);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirect($superadmin_users_url, 'error', 'Gagal generate akun Guru: ' . $e->getMessage());
    }
}

// Tambah/Update User
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && !isset($_POST['generate_guru_accounts'])
    && (
        isset($_POST['save_user'])
        || (isset($_POST['username']) && isset($_POST['status']))
    )
) {
    $is_update = !empty($_POST['id']);
    $needed_action = $is_update ? 'update' : 'create';
    if (!user_can('user_management', $needed_action, true)) {
        redirect($superadmin_users_url, 'error', 'Role Anda tidak punya izin aksi ini.');
    }

    $id = $_POST['id'] ?? null;
    $username = sanitize($_POST['username']);
    $nama_lengkap = sanitize($_POST['nama_lengkap']);
    $employee_id = !empty($_POST['employee_id']) ? (int) $_POST['employee_id'] : null;
    $role = normalize_system_role($_POST['role'] ?? '');
    $status = trim((string) ($_POST['status'] ?? 'Aktif'));
    if (!in_array($status, ['Aktif', 'Nonaktif'], true)) {
        $status = 'Aktif';
    }
    $employee_account_code = '';
    $default_username_domain = 'binainsanpalu.sch.id';
    $plain_password_input = trim((string) ($_POST['password'] ?? ''));
    $access_role_id = !empty($_POST['access_role_id']) ? (int) $_POST['access_role_id'] : null;

    $existing_user_row = null;
    if ($is_update && $id) {
        try {
            $stmtExistingRow = $pdo->prepare("SELECT nama_lengkap, employee_id, role, access_role_id, status FROM users WHERE id = ? LIMIT 1");
            $stmtExistingRow->execute([(int) $id]);
            $existing_user_row = $stmtExistingRow->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Exception $e) {
            $existing_user_row = null;
        }
    }

    if ($is_update && $nama_lengkap === '' && $id) {
        try {
            if ($existing_user_row) {
                $nama_lengkap = trim((string) ($existing_user_row['nama_lengkap'] ?? ''));
            } else {
                $stmtExisting = $pdo->prepare("SELECT nama_lengkap FROM users WHERE id = ? LIMIT 1");
                $stmtExisting->execute([(int) $id]);
                $nama_lengkap = trim((string) ($stmtExisting->fetchColumn() ?: ''));
            }
        } catch (Exception $e) {
            $nama_lengkap = '';
        }
    }
    if ($access_role_id) {
        $stmtRole = $pdo->prepare("SELECT role_name, base_role FROM access_roles WHERE id = ? AND is_active = 1 LIMIT 1");
        $stmtRole->execute([$access_role_id]);
        $dynamicRole = $stmtRole->fetch(PDO::FETCH_ASSOC);

        if ($dynamicRole) {
            $baseRole = normalize_system_role($dynamicRole['base_role'] ?? '');
            $dynamicRoleName = trim((string) ($dynamicRole['role_name'] ?? ''));

            // Keep explicit Role Akses selected by user.
            // Base role from dynamic role is only used as fallback for legacy empty submissions.
            if ($role === '' && $baseRole !== '') {
                $role = $baseRole;
            } elseif ($role === '' && $dynamicRoleName !== '' && in_array($dynamicRoleName, access_base_roles(), true)) {
                // Recovery for legacy dynamic roles with empty/invalid base_role.
                $role = $dynamicRoleName;
            }
        } else {
            $access_role_id = null;
        }
    }

    // Fallback auto-link by exact full name for legacy form submissions without employee_id.
    if (!$employee_id && $nama_lengkap !== '') {
        $stmtEmp = $pdo->prepare("
            SELECT id
            FROM employees
            WHERE TRIM(full_name) = ?
            ORDER BY (status = 'Aktif') DESC, id ASC
            LIMIT 1
        ");
        $stmtEmp->execute([trim($nama_lengkap)]);
        $employee_id = (int) ($stmtEmp->fetchColumn() ?: 0) ?: null;
    }

    if ($is_update && !$employee_id && $existing_user_row && !empty($existing_user_row['employee_id'])) {
        $employee_id = (int) $existing_user_row['employee_id'];
    }

    // Resolve account code source (NIY preferred, fallback employee_id).
    if ($employee_id) {
        $stmtEmpCode = $pdo->prepare("SELECT niy, employee_id FROM employees WHERE id = ? LIMIT 1");
        $stmtEmpCode->execute([$employee_id]);
        $empRow = $stmtEmpCode->fetch(PDO::FETCH_ASSOC);
        $employee_code_raw = '';
        if ($empRow) {
            $employee_code_raw = trim((string) ($empRow['niy'] ?? ''));
            if ($employee_code_raw === '') {
                $employee_code_raw = trim((string) ($empRow['employee_id'] ?? ''));
            }
        }
        $employee_account_code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $employee_code_raw));
    }

    // Auto defaults for new account generation.
    if (!$is_update) {
        if ($role === '') {
            $role = 'Guru';
        }
        if ($username === '' && $employee_account_code !== '') {
            $username = $employee_account_code . '@' . $default_username_domain;
        }
        if ($plain_password_input === '' && $employee_account_code !== '') {
            $plain_password_input = $employee_account_code . '@akun';
        }

        // Enforce domain username untuk akun baru.
        $domain_suffix = '@' . $default_username_domain;
        if ($username !== '' && !preg_match('/@' . preg_quote($default_username_domain, '/') . '$/i', $username)) {
            if (strpos($username, '@') === false) {
                $username .= $domain_suffix;
            } else {
                redirect($superadmin_users_url, 'error', 'Username akun baru wajib berakhiran @' . $default_username_domain . '.');
            }
        }
    }

    if ($role === '') {
        redirect($superadmin_users_url, 'error', 'Role tidak boleh kosong. Pilih Role Akses atau perbaiki Base Role pada Role Dinamis.');
    }

    if ($username === '') {
        redirect($superadmin_users_url, 'error', 'Username tidak boleh kosong.');
    }

    if ($nama_lengkap === '') {
        redirect($superadmin_users_url, 'error', 'Nama lengkap tidak boleh kosong.');
    }

    $check_duplicate_stmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(username) = LOWER(?) AND id != ? LIMIT 1");
    $check_duplicate_stmt->execute([$username, (int) ($id ?: 0)]);
    if ($check_duplicate_stmt->fetchColumn()) {
        redirect($superadmin_users_url, 'error', 'Username sudah digunakan. Gunakan username/email lain.');
    }

    // Jika password diisi (untuk baru atau reset)
    $password_sql = "";
    $params = [$username, $nama_lengkap, $role, $status, $employee_id, $access_role_id];

    if ($plain_password_input !== '') {
        $password = password_hash($plain_password_input, PASSWORD_DEFAULT);
        if ($id) {
            $password_sql = ", password = ?";
            $params[] = $password;
        }
    }

    if ($id) {
        // Update
        $sql = "UPDATE users SET username = ?, nama_lengkap = ?, role = ?, status = ?, employee_id = ?, access_role_id = ? $password_sql WHERE id = ?";
        $params[] = $id;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $msg = "User berhasil diperbarui!";
    } else {
        // Insert
        if ($plain_password_input === '') {
            $plain_password_input = '123456';
        }
        $password = password_hash($plain_password_input, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, password, nama_lengkap, role, status, employee_id, access_role_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$username, $password, $nama_lengkap, $role, $status, $employee_id, $access_role_id]);
        $msg = "User baru berhasil ditambahkan!";
    }

    $_SESSION['flash'] = ['type' => 'success', 'message' => $msg];
    header('Location: ' . $superadmin_users_url);
    exit;
}

// Hapus User
if (isset($_GET['delete'])) {
    if (!user_can('user_management', 'delete', true)) {
        redirect($superadmin_users_url, 'error', 'Role Anda tidak punya izin hapus user.');
    }

    $id = $_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role != 'Superadmin'"); // Proteksi Superadmin tidak sengaja dihapus
    $stmt->execute([$id]);
    $_SESSION['flash'] = ['type' => 'success', 'message' => "User berhasil dihapus!"];
    header('Location: ' . $superadmin_users_url);
    exit;
}

// --- Ambil Data ---
$users = $pdo->query("
    SELECT u.*, ar.role_name AS access_role_name
    FROM users u
    LEFT JOIN access_roles ar ON ar.id = u.access_role_id
    ORDER BY u.created_at DESC
")->fetchAll();
$roles = assignable_user_roles();
$dynamic_roles = $pdo->query("SELECT id, role_name, base_role FROM access_roles WHERE is_active = 1 ORDER BY role_name ASC")->fetchAll();

// Ambil list pegawai untuk dropdown search
$employees = $pdo->query("SELECT id, full_name, niy, employee_id FROM employees WHERE status = 'Aktif' ORDER BY full_name ASC")->fetchAll();
$bulk_default_password = 'F55117002@akun';

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Tom Select CSS -->
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>

<style>
    /* Custom Tom Select Styling to match Tailwind */
    .ts-control {
        border-radius: 0.75rem !important; /* rounded-xl */
        padding: 0.75rem 1rem !important;
        background-color: #f9fafb !important; /* bg-gray-50 */
        border: 1px solid #e5e7eb !important; /* border-gray-200 */
        font-family: inherit;
        font-size: 0.875rem !important; /* text-sm */
    }
    .ts-control:focus-within {
        border-color: #3b82f6 !important; /* border-blue-500 */
        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1) !important; /* focus:ring-4 */
    }
    .ts-dropdown {
        border-radius: 1rem !important;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1) !important;
        border: 1px solid #f3f4f6 !important;
    }
    .ts-dropdown .active {
        background-color: #3b82f6 !important;
        color: white !important;
    }
</style>

<div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-8">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Manajemen Pengguna</h1>
        <p class="text-gray-500">Kelola semua akun akses sistem SIMS di sini.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <button onclick="openModal('modalBulkGuru')"
            class="bg-emerald-500 hover:bg-emerald-600 text-white px-5 py-3 rounded-xl font-bold shadow-lg shadow-emerald-500/20 flex items-center transition-all active:scale-95">
            <i class="fas fa-bolt mr-2"></i> GENERATE AKUN GURU
        </button>
        <a href="<?= $superadmin_print_accounts_url ?>?role=Guru&autoprint=1"
            target="_blank"
            class="bg-rose-500 hover:bg-rose-600 text-white px-5 py-3 rounded-xl font-bold shadow-lg shadow-rose-500/20 flex items-center transition-all active:scale-95">
            <i class="fas fa-file-pdf mr-2"></i> EKSPOR PDF AKUN
        </a>
        <button onclick="openModal('modalUser')"
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-xl font-bold shadow-lg shadow-blue-500/20 flex items-center transition-all active:scale-95">
            <i class="fas fa-plus mr-2"></i> TAMBAH USER
        </button>
    </div>
</div>

<!-- Table Container -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left">
            <thead class="bg-gray-50 text-gray-400 uppercase text-[10px] font-bold tracking-widest">
                <tr>
                    <th class="px-6 py-4">Pengguna</th>
                    <th class="px-6 py-4">Role</th>
                    <th class="px-6 py-4">Status</th>
                    <th class="px-6 py-4">Login Terakhir</th>
                    <th class="px-6 py-4 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($users as $u): ?>
                    <tr class="hover:bg-gray-50/50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex items-center space-x-3">
                                <div
                                    class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center text-blue-500 font-bold overflow-hidden shadow-sm">
                                    <img src="<?= APP_URL ?>/assets/img/<?= !empty($u['foto']) ? $u['foto'] : 'default.png' ?>"
                                        class="w-full h-full object-cover"
                                        onerror="this.src='<?= APP_URL ?>/assets/img/default.png'">
                                </div>
                                <div>
                                    <p class="text-sm font-bold text-gray-800">
                                        <?= $u['nama_lengkap'] ?>
                                    </p>
                                    <p class="text-xs text-gray-400 italic">@
                                        <?= $u['username'] ?>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <?php
                            $base_role = trim((string) ($u['role'] ?? ''));
                            $dynamic_role = trim((string) ($u['access_role_name'] ?? ''));
                            $primary_role = $base_role !== '' ? $base_role : $dynamic_role;
                            ?>

                            <?php if ($primary_role !== ''): ?>
                                <span
                                    class="px-3 py-1 text-[10px] font-bold rounded-full bg-blue-50 text-blue-500 border border-blue-100 uppercase">
                                    <?= htmlspecialchars($primary_role) ?>
                                </span>
                            <?php else: ?>
                                <span
                                    class="px-3 py-1 text-[10px] font-bold rounded-full bg-gray-100 text-gray-500 border border-gray-200 uppercase">
                                    -
                                </span>
                            <?php endif; ?>

                            <?php if ($dynamic_role !== ''): ?>
                                <div class="mt-1 text-[10px] font-bold text-emerald-600 bg-emerald-50 border border-emerald-100 rounded px-2 py-0.5 inline-block uppercase">
                                    Dinamis: <?= htmlspecialchars($dynamic_role) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4">
                            <?php if ($u['status'] == 'Aktif'): ?>
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">
                                    <span class="w-1 h-1 bg-green-500 rounded-full mr-1.5"></span> Aktif
                                </span>
                            <?php else: ?>
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800">
                                    <span class="w-1 h-1 bg-red-500 rounded-full mr-1.5"></span> Nonaktif
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-xs text-gray-500">
                            <?= $u['last_login'] ? date('d M Y, H:i', strtotime($u['last_login'])) : '-' ?>
                        </td>
                        <td class="px-6 py-4 text-center">
                            <div class="flex items-center justify-center space-x-2">
                                <button onclick="editUser(<?= htmlspecialchars(json_encode($u)) ?>)"
                                    class="w-8 h-8 rounded-lg bg-amber-50 text-amber-500 flex items-center justify-center hover:bg-amber-100 transition-colors"
                                    title="Edit">
                                    <i class="fas fa-edit text-sm"></i>
                                </button>
                                <?php if ($u['id'] != $_SESSION['user_id']): ?>
                                    <button onclick="deleteUser(<?= $u['id'] ?>, '<?= $u['nama_lengkap'] ?>')"
                                        class="w-8 h-8 rounded-lg bg-red-50 text-red-500 flex items-center justify-center hover:bg-red-100 transition-colors no-load"
                                        title="Hapus">
                                        <i class="fas fa-trash-alt text-sm"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah/Edit User -->
<div id="modalUser" class="fixed inset-0 z-[60] hidden overflow-y-auto overflow-x-hidden">
    <!-- Wrapper for centering -->
    <div class="flex items-center justify-center min-h-screen p-4 w-full">
        <!-- Overlay (Static) -->
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity">
        </div>

        <!-- Modal Content -->
        <div
            class="relative bg-white rounded-[2rem] shadow-2xl w-full max-w-lg overflow-hidden transform transition-all duration-300">
            <div class="bg-blue-500 p-6 text-white flex justify-between items-center">
                <h3 id="modalTitle" class="text-xl font-bold">Tambah Pengguna Baru</h3>
                <button onclick="closeModal('modalUser')" class="text-white/80 hover:text-white"><i
                        class="fas fa-times"></i></button>
            </div>

            <form action="" method="POST" class="p-8 space-y-4" id="userForm">
                <input type="hidden" name="save_user" value="1">
                <input type="hidden" name="id" id="user_id">
                <input type="hidden" name="employee_id" id="employee_id">

                <div class="space-y-4">
                    <!-- Nama Lengkap (Select Dropdown) -->
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">Pilih Pegawai (Nama Lengkap)</label>
                        <select name="nama_lengkap" id="nama_lengkap"
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                            <option value="">-- Pilih Nama Pegawai --</option>
                            <?php foreach ($employees as $emp): ?>
                                <?php $account_code = !empty($emp['niy']) ? $emp['niy'] : $emp['employee_id']; ?>
                                <option value="<?= htmlspecialchars($emp['full_name']) ?>"
                                    data-employee-id="<?= (int) $emp['id'] ?>"
                                    data-account-code="<?= htmlspecialchars((string) $account_code) ?>">
                                    <?= htmlspecialchars($emp['full_name']) ?> (<?= !empty($emp['niy']) ? $emp['niy'] : $emp['employee_id'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Username (Auto generated) -->
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">Username / Email Sistem</label>
                        <input type="text" name="username" id="username" required
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all"
                            placeholder="username@binainsanpalu.sch.id">
                        <p id="username_status" class="hidden text-[11px] mt-1 font-semibold"></p>
                    </div>

                    <!-- Password -->
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">Password</label>
                        <input type="password" name="password" id="password"
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all"
                            placeholder="Kosongkan jika tidak diubah">
                        <p class="text-[10px] text-gray-400 mt-1 italic">*Default otomatis (baru): KodePegawai@akun</p>
                    </div>

                    <!-- Role & Status (Single Column) -->
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">Role Akses</label>
                        <select name="role" id="role" required
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= $r ?>" <?= $r === 'Guru' ? 'selected' : '' ?>>
                                    <?= $r ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">Status Akun</label>
                        <select name="status" id="status" required
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                            <option value="Aktif">Aktif</option>
                            <option value="Nonaktif">Nonaktif</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">Role Dinamis (Opsional)</label>
                        <select name="access_role_id" id="access_role_id"
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                            <option value="">-- Tanpa Role Dinamis --</option>
                            <?php foreach ($dynamic_roles as $dr): ?>
                                <option value="<?= (int) $dr['id'] ?>" data-base-role="<?= htmlspecialchars($dr['base_role']) ?>">
                                    <?= htmlspecialchars($dr['role_name']) ?> (<?= htmlspecialchars($dr['base_role']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-[10px] text-gray-400 mt-1 italic">Jika dipilih, akses modul mengikuti konfigurasi role dinamis.</p>
                    </div>
                </div>

                <div class="pt-4 flex space-x-3">
                    <button type="button" onclick="closeModal('modalUser')"
                        class="flex-1 px-6 py-3 border border-gray-200 rounded-xl font-bold text-gray-500 hover:bg-gray-50 transition-all">BATAL</button>
                    <button type="submit" id="saveUserBtn"
                        class="flex-1 px-6 py-3 bg-blue-500 text-white rounded-xl font-bold hover:bg-blue-600 shadow-lg shadow-blue-500/20 transition-all">SIMPAN
                        DATA</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Bulk Generate Guru -->
<div id="modalBulkGuru" class="fixed inset-0 z-[70] hidden overflow-y-auto overflow-x-hidden">
    <div class="flex items-center justify-center min-h-screen p-4 w-full">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity"></div>

        <div class="relative bg-white rounded-[2rem] shadow-2xl w-full max-w-xl overflow-hidden transform transition-all duration-300">
            <div class="bg-emerald-500 p-6 text-white flex justify-between items-center">
                <h3 class="text-xl font-bold">Generate Akun Guru Massal</h3>
                <button type="button" onclick="closeModal('modalBulkGuru')" class="text-white/80 hover:text-white">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <form action="" method="POST" class="p-8 space-y-4">
                <input type="hidden" name="generate_guru_accounts" value="1">

                <div class="rounded-xl border border-emerald-100 bg-emerald-50 p-4 text-[12px] text-emerald-700 leading-relaxed">
                    Proses ini akan membuat/memperbarui akun dari semua pegawai aktif dengan kategori Guru.
                    Role otomatis diset ke <strong>Guru</strong>, role dinamis dikosongkan, dan password akan direset ke nilai default di bawah.
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Domain Username</label>
                    <input type="text" value="@binainsanpalu.sch.id" readonly
                        class="w-full px-4 py-3 bg-gray-100 border border-gray-200 rounded-xl text-gray-500">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Password Default Semua Akun Guru</label>
                    <input type="text" name="bulk_password" value="<?= htmlspecialchars($bulk_default_password) ?>" required
                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
                    <p class="text-[11px] text-gray-400 mt-1">Contoh sesuai request: <code><?= htmlspecialchars($bulk_default_password) ?></code></p>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Maksimal Panjang Nama Username (sebelum domain)</label>
                    <input type="number" name="bulk_username_max_len" value="12" min="8" max="24" required
                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
                    <p class="text-[11px] text-gray-400 mt-1">Contoh hasil: <code>putridwi@binainsanpalu.sch.id</code> atau <code>putriavriani@binainsanpalu.sch.id</code>.</p>
                </div>

                <div class="pt-3 flex space-x-3">
                    <button type="button" onclick="closeModal('modalBulkGuru')"
                        class="flex-1 px-6 py-3 border border-gray-200 rounded-xl font-bold text-gray-500 hover:bg-gray-50 transition-all">
                        BATAL
                    </button>
                    <button type="submit"
                        onclick="return confirm('Lanjut generate akun guru massal sekarang? Password akun guru akan direset.')"
                        class="flex-1 px-6 py-3 bg-emerald-500 text-white rounded-xl font-bold hover:bg-emerald-600 shadow-lg shadow-emerald-500/20 transition-all">
                        GENERATE SEKARANG
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    let usernameCheckTimer = null;
    let usernameChecking = false;
    let usernameAvailable = true;
    const AUTO_USERNAME_DOMAIN = 'binainsanpalu.sch.id';

    function updateSaveButtonState() {
        const saveBtn = document.getElementById('saveUserBtn');
        if (!saveBtn) return;

        const shouldDisable = usernameChecking || !usernameAvailable;
        saveBtn.disabled = shouldDisable;
        if (shouldDisable) {
            saveBtn.classList.add('opacity-60', 'cursor-not-allowed');
        } else {
            saveBtn.classList.remove('opacity-60', 'cursor-not-allowed');
        }
    }

    function setUsernameStatus(type, message) {
        const statusEl = document.getElementById('username_status');
        if (!statusEl) return;

        statusEl.classList.remove('hidden', 'text-red-500', 'text-gray-400');

        if (!message) {
            statusEl.classList.add('hidden');
            statusEl.textContent = '';
            return;
        }

        if (type === 'error') {
            statusEl.classList.add('text-red-500');
        } else {
            statusEl.classList.add('text-gray-400');
        }

        statusEl.textContent = message;
    }

    async function checkUsernameAvailability() {
        const usernameInput = document.getElementById('username');
        const userId = ($('#user_id').val() || '').trim();
        const username = (usernameInput?.value || '').trim();

        if (!username) {
            usernameChecking = false;
            usernameAvailable = true;
            setUsernameStatus('neutral', '');
            updateSaveButtonState();
            return true;
        }

        usernameChecking = true;
        setUsernameStatus('neutral', 'Memeriksa username...');
        updateSaveButtonState();

        try {
            const params = new URLSearchParams({
                check_username: '1',
                username: username,
                exclude_id: userId || '0'
            });

            const response = await fetch(`?${params.toString()}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await response.json();

            usernameAvailable = !!data.available;
            if (usernameAvailable) {
                setUsernameStatus('neutral', '');
            } else {
                setUsernameStatus('error', data.message || 'Username sudah digunakan.');
            }
        } catch (e) {
            // Fallback: allow submit, backend still validates uniqueness.
            usernameAvailable = true;
            setUsernameStatus('neutral', '');
        } finally {
            usernameChecking = false;
            updateSaveButtonState();
        }

        return usernameAvailable;
    }

    function scheduleUsernameCheck() {
        if (usernameCheckTimer) {
            clearTimeout(usernameCheckTimer);
        }
        usernameCheckTimer = setTimeout(checkUsernameAvailability, 300);
    }

    // Initialize Tom Select
    var tsNamaLengkap = new TomSelect('#nama_lengkap', {
        create: false,
        sortField: {
            field: "text",
            direction: "asc"
        },
        placeholder: "-- Pilih Nama Pegawai --",
    });

    function normalizeAccountCode(raw) {
        return String(raw || '').replace(/[^a-zA-Z0-9]/g, '').toUpperCase();
    }

    function applyAutoCredentialFromSelection(selectedValue) {
        const userId = ($('#user_id').val() || '').trim();
        if (userId) return; // only for new user

        const matchedOpt = $('#nama_lengkap option').filter(function () {
            return ($(this).val() || '') === selectedValue;
        }).first();
        const employeeId = matchedOpt.length ? (matchedOpt.data('employee-id') || '') : '';
        const accountCodeRaw = matchedOpt.length ? (matchedOpt.data('account-code') || '') : '';
        const accountCode = normalizeAccountCode(accountCodeRaw);

        $('#employee_id').val(employeeId);

        if (!accountCode) return;

        $('#username').val(`${accountCode}@${AUTO_USERNAME_DOMAIN}`);
        if (!($('#password').val() || '').trim()) {
            $('#password').val(`${accountCode}@akun`);
        }
        setRoleIfAvailable('Guru');
        scheduleUsernameCheck();
    }

    // Auto generate username/password from selected employee code
    tsNamaLengkap.on('change', function(value) {
        applyAutoCredentialFromSelection((value || '').trim());
    });

    $('#username').on('input', function() {
        scheduleUsernameCheck();
    });

    $('#username').on('blur', function() {
        checkUsernameAvailability();
    });

    function setRoleIfAvailable(roleValue) {
        const role = (roleValue || '').trim();
        if (!role) return;

        const roleSelect = document.getElementById('role');
        if (!roleSelect) return;

        const exists = Array.from(roleSelect.options).some(opt => opt.value === role);
        if (exists) {
            $('#role').val(role);
        }
    }

    function ensureLegacyRoleOption(roleValue) {
        const role = (roleValue || '').trim();
        if (!role) return;

        const roleSelect = document.getElementById('role');
        if (!roleSelect) return;

        const exists = Array.from(roleSelect.options).some(opt => opt.value === role);
        if (!exists) {
            const option = document.createElement('option');
            option.value = role;
            option.textContent = role + ' (Legacy)';
            option.setAttribute('data-legacy-option', '1');
            roleSelect.appendChild(option);
        }
    }

    function ensureLegacyEmployeeOption(user) {
        const fullName = (user?.nama_lengkap || '').trim();
        if (!fullName) return;

        const employeeSelect = document.getElementById('nama_lengkap');
        if (!employeeSelect) return;

        const exists = Array.from(employeeSelect.options).some(opt => (opt.value || '').trim() === fullName);
        if (exists) return;

        const empIdRaw = (user?.employee_id ?? '').toString().trim();
        const legacyLabel = empIdRaw ? `${fullName} (${empIdRaw})` : `${fullName} (Akun Manual)`;

        const option = document.createElement('option');
        option.value = fullName;
        option.textContent = legacyLabel;
        option.setAttribute('data-employee-id', empIdRaw);
        option.setAttribute('data-account-code', '');
        option.setAttribute('data-legacy-option', '1');
        employeeSelect.appendChild(option);

        if (typeof tsNamaLengkap !== 'undefined' && tsNamaLengkap) {
            tsNamaLengkap.addOption({ value: fullName, text: legacyLabel });
            tsNamaLengkap.refreshOptions(false);
        }
    }

    $('#access_role_id').on('change', function() {
        const selected = this.options[this.selectedIndex];
        const baseRole = selected ? (selected.getAttribute('data-base-role') || '').trim() : '';
        setRoleIfAvailable(baseRole);
    });

    function openModal(id) {
        $('#' + id).removeClass('hidden').addClass('flex');
        $('body').addClass('overflow-hidden');
    }

    function resetUserForm() {
        $('#user_id').val('');
        $('#employee_id').val('');
        $('#username').val('');
        tsNamaLengkap.clear();
        $('#nama_lengkap option[data-legacy-option="1"]').each(function() {
            const optValue = ($(this).val() || '').trim();
            if (optValue && typeof tsNamaLengkap !== 'undefined' && tsNamaLengkap) {
                tsNamaLengkap.removeOption(optValue);
            }
            $(this).remove();
        });
        $('#role option[data-legacy-option="1"]').remove();
        $('#role').val('Guru');
        $('#status').val('Aktif');
        $('#access_role_id').val('');
        $('#password').val('');
        setUsernameStatus('neutral', '');
        usernameAvailable = true;
        usernameChecking = false;
        updateSaveButtonState();
        $('#modalTitle').text('Tambah Pengguna Baru');
    }

    function closeModal(id) {
        $('#' + id).addClass('hidden').removeClass('flex');
        $('body').removeClass('overflow-hidden');

        // Reset Form
        if (id == 'modalUser') {
            resetUserForm();
        }
    }

    function editUser(user) {
        $('#user_id').val(user.id);
        $('#username').val(user.username);
        
        // Set Tom Select Value
        ensureLegacyEmployeeOption(user);
        tsNamaLengkap.setValue(user.nama_lengkap);
        $('#employee_id').val(user.employee_id || '');
        
        ensureLegacyRoleOption(user.role || '');
        setRoleIfAvailable(user.role || '');
        $('#status').val(user.status);
        $('#access_role_id').val(user.access_role_id || '');

        if (!(user.role || '').trim()) {
            const selected = document.getElementById('access_role_id').options[document.getElementById('access_role_id').selectedIndex];
            const baseRole = selected ? (selected.getAttribute('data-base-role') || '').trim() : '';
            setRoleIfAvailable(baseRole);
        }
        $('#password').val('');
        checkUsernameAvailability();
        $('#modalTitle').text('Edit Pengguna: ' + user.nama_lengkap);
        openModal('modalUser');
    }

    $('#userForm').on('submit', function(e) {
        e.preventDefault();
        const form = this;

        (async function () {
            const ok = await checkUsernameAvailability();
            if (!ok || usernameChecking) {
                setUsernameStatus('error', 'Username sudah digunakan, silakan ganti dulu.');
                return;
            }
            form.submit();
        })();

        return false;
    });

    function deleteUser(id, name) {
        confirmDialog(
            'Konfirmasi Hapus',
            `Apakah Anda yakin ingin menghapus user <b>${name}</b>? Data yang dihapus tidak dapat dikembalikan.`,
            'danger',
            'HAPUS SEKARANG',
            function () {
                window.location.href = `?delete=${id}`;
            }
        );
    }
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
