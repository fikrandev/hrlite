<?php
/**
 * SIMS — RBAC (Role-Based Access Control) Module
 * Dynamic role profiles, permissions, scope filtering, and access control.
 *
 * Extracted from functions.php for modularity.
 * @since 1.1.0
 */

// Prevent direct access.
if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * RBAC schema bootstrap (dynamic role + permission + scope).
 * Non-destructive and backward-compatible with legacy role checks.
 */
function ensure_access_control_schema()
{
    global $pdo;
    static $initialized = false;

    if ($initialized || !isset($pdo)) {
        return;
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS access_roles (
                id INT AUTO_INCREMENT PRIMARY KEY,
                role_name VARCHAR(120) NOT NULL UNIQUE,
                base_role VARCHAR(50) NOT NULL,
                description VARCHAR(255) NULL,
                is_active TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_access_roles_base (base_role),
                INDEX idx_access_roles_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS access_role_permissions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                role_id INT NOT NULL,
                module_key VARCHAR(80) NOT NULL,
                can_view TINYINT(1) DEFAULT 0,
                can_create TINYINT(1) DEFAULT 0,
                can_update TINYINT(1) DEFAULT 0,
                can_delete TINYINT(1) DEFAULT 0,
                can_approve TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_role_module (role_id, module_key),
                INDEX idx_perm_module (module_key),
                CONSTRAINT fk_perm_role FOREIGN KEY (role_id) REFERENCES access_roles(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS access_role_scopes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                role_id INT NOT NULL,
                scope_type ENUM('unit','jenjang') NOT NULL,
                scope_value VARCHAR(100) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_role_scope (role_id, scope_type, scope_value),
                INDEX idx_scope_type_value (scope_type, scope_value),
                CONSTRAINT fk_scope_role FOREIGN KEY (role_id) REFERENCES access_roles(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Add users.access_role_id if missing
        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM information_schema.COLUMNS 
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'users'
              AND COLUMN_NAME = 'access_role_id'
        ");
        $stmt->execute();
        $has_access_role_col = (int) $stmt->fetchColumn() > 0;

        if (!$has_access_role_col) {
            $pdo->exec("ALTER TABLE users ADD COLUMN access_role_id INT NULL AFTER role");
            $pdo->exec("ALTER TABLE users ADD INDEX idx_users_access_role (access_role_id)");
        }

        // Upgrade legacy users.role enum to flexible varchar for dynamic/base roles.
        $stmtRoleCol = $pdo->prepare("
            SELECT DATA_TYPE
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'users'
              AND COLUMN_NAME = 'role'
            LIMIT 1
        ");
        $stmtRoleCol->execute();
        $role_data_type = strtolower((string) $stmtRoleCol->fetchColumn());
        if ($role_data_type === 'enum') {
            $pdo->exec("ALTER TABLE users MODIFY COLUMN role VARCHAR(100) NOT NULL");
        }

        // Add foreign key if missing
        $stmtFk = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'users'
              AND COLUMN_NAME = 'access_role_id'
              AND REFERENCED_TABLE_NAME = 'access_roles'
        ");
        $stmtFk->execute();
        $has_fk = (int) $stmtFk->fetchColumn() > 0;
        if (!$has_fk) {
            try {
                $pdo->exec("
                    ALTER TABLE users
                    ADD CONSTRAINT fk_users_access_role
                    FOREIGN KEY (access_role_id) REFERENCES access_roles(id) ON DELETE SET NULL
                ");
            } catch (Exception $e) {
                // Ignore FK add failure to keep app running in permissive mode.
            }
        }
    } catch (Exception $e) {
        // Keep legacy auth flow alive if schema bootstrap fails.
    }

    $initialized = true;
}

/**
 * Base role options for dynamic role profiles.
 */
function default_base_roles()
{
    return [
        'Admin',
        'Kepala Sekolah',
        'Guru',
        'Staff',
        'HRD',
        'Sekretaris Yayasan',
        'Ketua Yayasan',
        'Tim Kebersihan',
        'Tim Keamanan'
    ];
}

/**
 * Role akses yang dipilih saat membuat user/role dinamis.
 */
function assignable_user_roles()
{
    return default_base_roles();
}

/**
 * Role mobile non-guru yang menggunakan app pegawai.
 */
function employee_mobile_roles()
{
    return ['Pegawai', 'Staff', 'Tim Kebersihan', 'Tim Keamanan'];
}

/**
 * Ensure master reference table for base role exists.
 */
function ensure_base_role_reference_table()
{
    global $pdo;
    static $initialized = false;

    if ($initialized || !isset($pdo)) {
        return;
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS ref_base_roles (
                id INT AUTO_INCREMENT PRIMARY KEY,
                role_name VARCHAR(50) NOT NULL UNIQUE,
                sort_order INT DEFAULT 0,
                is_active TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_ref_base_roles_sort (sort_order),
                INDEX idx_ref_base_roles_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $count = (int) $pdo->query("SELECT COUNT(*) FROM ref_base_roles")->fetchColumn();
        if ($count === 0) {
            $stmt = $pdo->prepare("INSERT INTO ref_base_roles (role_name, sort_order, is_active) VALUES (?, ?, 1)");
            $sort = 10;
            foreach (default_base_roles() as $base_role) {
                $stmt->execute([$base_role, $sort]);
                $sort += 10;
            }
        }

        // Ensure default roles always exist on upgraded installations too.
        $stmtDefault = $pdo->prepare("
            INSERT INTO ref_base_roles (role_name, sort_order, is_active)
            VALUES (?, ?, 1)
            ON DUPLICATE KEY UPDATE role_name = VALUES(role_name)
        ");
        $sort = 10;
        foreach (default_base_roles() as $base_role) {
            $stmtDefault->execute([$base_role, $sort]);
            $sort += 10;
        }

        // Sync old dynamic role base values into reference table.
        $legacy_rows = $pdo->query("
            SELECT DISTINCT TRIM(base_role) AS base_role
            FROM access_roles
            WHERE base_role IS NOT NULL
              AND TRIM(base_role) <> ''
        ")->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($legacy_rows)) {
            $stmtLegacy = $pdo->prepare("
                INSERT INTO ref_base_roles (role_name, sort_order, is_active)
                VALUES (?, 999, 1)
                ON DUPLICATE KEY UPDATE role_name = VALUES(role_name)
            ");
            foreach ($legacy_rows as $legacy_role) {
                $legacy_role = trim((string) $legacy_role);
                if ($legacy_role !== '') {
                    $stmtLegacy->execute([$legacy_role]);
                }
            }
        }
    } catch (Exception $e) {
        // Keep legacy flow alive.
    }

    $initialized = true;
}

function access_base_roles()
{
    global $pdo;

    $base_roles = default_base_roles();

    if (isset($pdo)) {
        try {
            ensure_base_role_reference_table();
            $rows = $pdo->query("
                SELECT role_name
                FROM ref_base_roles
                WHERE is_active = 1
                  AND TRIM(role_name) <> ''
                ORDER BY sort_order ASC, role_name ASC
            ")->fetchAll(PDO::FETCH_COLUMN);

            if (!empty($rows)) {
                $base_roles = array_values(array_unique(array_map('trim', $rows)));
            }
        } catch (Exception $e) {
            // Fallback to default base roles.
        }
    }

    return $base_roles;
}

/**
 * Roles allowed to access shared admin web modules (non-guru mobile).
 */
function admin_panel_roles()
{
    $allowed_roles = ['Superadmin', 'Admin', 'Yayasan', 'Kepala Sekolah', 'Wakil Kepala Sekolah', 'Sekretaris Yayasan', 'Sekertaris Yayasan', 'HRD', 'Ketua Yayasan'];
    $mobile_roles = array_map('strtolower', employee_mobile_roles());

    foreach (access_base_roles() as $base_role) {
        $base_role = normalize_system_role($base_role);
        if ($base_role === '') {
            continue;
        }

        $base_role_lc = strtolower($base_role);
        if ($base_role_lc === 'guru' || in_array($base_role_lc, $mobile_roles, true)) {
            continue;
        }

        if (!in_array($base_role, $allowed_roles, true)) {
            $allowed_roles[] = $base_role;
        }
    }

    return $allowed_roles;
}

/**
 * Catalog of modules that can be configured by Superadmin.
 */
function access_module_catalog()
{
    return [
        'dashboard' => 'Dashboard',
        'master_pegawai' => 'Data Pegawai',
        'master_siswa' => 'Data Siswa',
        'student_late' => 'Keterlambatan Siswa',
        'journal_guru' => 'Jurnal Guru',
        'journal_staff' => 'Jurnal Staff',
        'jadwal_staff' => 'Jadwal Staff',
        'attendance_schedule' => 'Jadwal Absen',
        'ibadah_guru' => 'Rekap Ibadah Guru',
        'izin_guru' => 'Monitoring Izin Guru',
        'persuratan' => 'Persuratan',
        'leave_balance' => 'Master Sisa Cuti',
        'leave_approval' => 'Monitoring & Approval Cuti',
        'profile' => 'Profil/Keamanan Akun',
        'system_settings' => 'Pengaturan Sistem',
        'user_management' => 'Manajemen User',
        'master_reference' => 'Referensi Data'
    ];
}

/**
 * Sync access role snapshot into session.
 */
function sync_user_access_session()
{
    global $pdo;

    if (empty($_SESSION['user_id']) || !isset($pdo)) {
        return;
    }

    // Fast path when already synced for current request.
    if (isset($_SESSION['_access_sync_user']) && (int) $_SESSION['_access_sync_user'] === (int) $_SESSION['user_id']) {
        return;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT u.access_role_id, ar.role_name AS access_role_name, ar.base_role, ar.is_active
            FROM users u
            LEFT JOIN access_roles ar ON ar.id = u.access_role_id
            WHERE u.id = ?
            LIMIT 1
        ");
        $stmt->execute([$_SESSION['user_id']]);
        $row = $stmt->fetch();

        if ($row) {
            $role_id = !empty($row['access_role_id']) ? (int) $row['access_role_id'] : null;
            if (!empty($row['is_active']) && (int) $row['is_active'] === 0) {
                $role_id = null;
            }

            $_SESSION['access_role_id'] = $role_id;
            $_SESSION['access_role_name'] = $role_id ? (string) ($row['access_role_name'] ?? '') : null;
            $_SESSION['access_role_base'] = $role_id ? (string) ($row['base_role'] ?? '') : null;
            $_SESSION['_access_sync_user'] = (int) $_SESSION['user_id'];
        }
    } catch (Exception $e) {
        // Silent fallback.
    }
}

function get_user_access_role_id()
{
    sync_user_access_session();
    return !empty($_SESSION['access_role_id']) ? (int) $_SESSION['access_role_id'] : null;
}

/**
 * Check if user has capability on module action.
 * Uses dynamic role profile first, then legacy role fallback.
 */
function user_can($module_key, $action = 'view', $legacy_default = true)
{
    global $pdo;
    static $rolePermCache = [];

    $module_key = (string) $module_key;
    $action = strtolower((string) $action);
    $action_col = match ($action) {
        'view' => 'can_view',
        'create' => 'can_create',
        'update' => 'can_update',
        'delete' => 'can_delete',
        'approve' => 'can_approve',
        default => 'can_view'
    };

    $access_role_id = get_user_access_role_id();
    if ($access_role_id && isset($pdo)) {
        try {
            if (!isset($rolePermCache[$access_role_id])) {
                $stmt = $pdo->prepare("
                    SELECT module_key, can_view, can_create, can_update, can_delete, can_approve
                    FROM access_role_permissions
                    WHERE role_id = ?
                ");
                $stmt->execute([$access_role_id]);
                $rolePermCache[$access_role_id] = [];
                foreach ($stmt->fetchAll() as $row) {
                    $rolePermCache[$access_role_id][$row['module_key']] = $row;
                }
            }

            $perm = $rolePermCache[$access_role_id][$module_key] ?? null;

            if ($perm) {
                return !empty($perm[$action_col]) && (int) $perm[$action_col] === 1;
            }

            // Dynamic role exists but module not configured -> return legacy default.
            return $legacy_default;
        } catch (Exception $e) {
            // Fallback to legacy map below.
        }
    }

    // Legacy compatibility matrix
    $legacy_role = normalize_system_role($_SESSION['role'] ?? '');
    $legacy_map = [
        'leave_approval' => [
            'view' => ['Superadmin', 'Admin', 'Kepala Sekolah', 'HRD', 'Sekretaris Yayasan', 'Sekertaris Yayasan', 'Ketua Yayasan', 'Yayasan'],
            'approve' => ['Superadmin', 'Admin', 'Kepala Sekolah', 'HRD', 'Sekretaris Yayasan', 'Sekertaris Yayasan', 'Ketua Yayasan']
        ],
        'user_management' => ['view' => ['Superadmin'], 'create' => ['Superadmin'], 'update' => ['Superadmin'], 'delete' => ['Superadmin']],
        'system_settings' => ['view' => ['Superadmin'], 'update' => ['Superadmin']],
        'master_reference' => ['view' => ['Superadmin'], 'update' => ['Superadmin']],
        'master_pegawai' => ['view' => ['Admin'], 'create' => ['Admin'], 'update' => ['Admin'], 'delete' => ['Admin']],
        'master_siswa' => ['view' => ['Admin'], 'create' => ['Admin'], 'update' => ['Admin'], 'delete' => ['Admin']],
        'student_late' => ['view' => ['Admin'], 'create' => ['Admin'], 'update' => ['Admin'], 'delete' => ['Admin']],
        'journal_guru' => ['view' => ['Admin', 'Waka Kurikulum'], 'update' => ['Admin', 'Waka Kurikulum']],
        'journal_staff' => ['view' => ['Admin'], 'update' => ['Admin']],
        'jadwal_staff' => ['view' => ['Admin'], 'create' => ['Admin'], 'update' => ['Admin'], 'delete' => ['Admin']],
        'attendance_schedule' => ['view' => ['Admin', 'Superadmin', 'Waka Kurikulum'], 'update' => ['Admin', 'Superadmin', 'Waka Kurikulum']],
        'ibadah_guru' => ['view' => ['Admin', 'Waka Kurikulum', 'Kepala Sekolah', 'Superadmin']],
        'izin_guru' => ['view' => ['Admin', 'Waka Kurikulum', 'Kepala Sekolah', 'Superadmin'], 'create' => ['Admin', 'Kepala Sekolah', 'Superadmin'], 'update' => ['Admin', 'Kepala Sekolah', 'Superadmin'], 'approve' => ['Admin', 'Kepala Sekolah', 'Superadmin']],
        'persuratan' => ['view' => ['Admin'], 'create' => ['Admin'], 'update' => ['Admin'], 'delete' => ['Admin']],
        'leave_balance' => [
            'view' => ['Admin', 'Yayasan', 'Pegawai'],
            'create' => ['Admin', 'Yayasan', 'Pegawai'],
            'update' => ['Admin'],
            'delete' => ['Admin']
        ],
        'profile' => ['view' => ['Admin', 'Superadmin', 'Yayasan', 'Kepala Sekolah', 'Pegawai', 'Guru']]
    ];

    if (isset($legacy_map[$module_key][$action])) {
        $allowed = array_map('normalize_system_role', $legacy_map[$module_key][$action]);
        return in_array($legacy_role, $allowed, true);
    }

    return $legacy_default;
}

/**
 * Guard helper for page access.
 */
function check_permission($module_key, $action = 'view')
{
    if (!user_can($module_key, $action, true)) {
        redirect(APP_URL . '/unauthorized.php', 'error', 'Akses fitur tidak diizinkan untuk role ini.');
    }
}

/**
 * Guard helper for mutating actions inside page handlers.
 */
function ensure_can($module_key, $action = 'view', $fallback_url = null, $message = null)
{
    if (user_can($module_key, $action, true)) {
        return true;
    }

    if ($fallback_url) {
        redirect($fallback_url, 'error', $message ?: 'Anda tidak memiliki izin untuk melakukan aksi ini.');
    }

    redirect(APP_URL . '/unauthorized.php', 'error', $message ?: 'Akses fitur tidak diizinkan untuk role ini.');
}

/**
 * Returns roles this user can approve as (workflow stage names).
 */
function get_user_approval_roles()
{
    global $pdo;

    $roles = [];
    $dynamic_role_name = (string) ($_SESSION['access_role_name'] ?? '');
    $legacy_role = normalize_system_role($_SESSION['role'] ?? '');
    if ($legacy_role === 'Superadmin') {
        return ['Kepala Sekolah', 'HRD', 'Sekretaris Yayasan', 'Ketua Yayasan'];
    }
    if ($legacy_role === 'Kepala Sekolah') {
        $roles[] = 'Kepala Sekolah';
    }
    if ($legacy_role === 'HRD') {
        $roles[] = 'HRD';
    }
    if ($legacy_role === 'Sekretaris Yayasan') {
        $roles[] = 'Sekretaris Yayasan';
    }
    if ($legacy_role === 'Ketua Yayasan') {
        $roles[] = 'Ketua Yayasan';
    }

    // Dynamic role name mapping
    if ($dynamic_role_name !== '') {
        if (stripos($dynamic_role_name, 'kepala sekolah') !== false || stripos($dynamic_role_name, 'kepsek') !== false) {
            $roles[] = 'Kepala Sekolah';
        }
        if (stripos($dynamic_role_name, 'hrd') !== false) {
            $roles[] = 'HRD';
        }
        if ((stripos($dynamic_role_name, 'sekertaris yayasan') !== false) || (stripos($dynamic_role_name, 'sekretaris yayasan') !== false)) {
            $roles[] = 'Sekretaris Yayasan';
        }
        if (stripos($dynamic_role_name, 'ketua yayasan') !== false) {
            $roles[] = 'Ketua Yayasan';
        }
    }

    // Position fallback for accounts with generic base role.
    if (!empty($_SESSION['user_id']) && isset($pdo)) {
        try {
            $stmt = $pdo->prepare("
                SELECT e.position
                FROM employees e
                JOIN users u ON u.employee_id = e.id
                WHERE u.id = ?
                LIMIT 1
            ");
            $stmt->execute([$_SESSION['user_id']]);
            $position = (string) $stmt->fetchColumn();
            if ($position !== '') {
                if (stripos($position, 'HRD') !== false) {
                    $roles[] = 'HRD';
                }
                if ((stripos($position, 'Sekertaris') !== false || stripos($position, 'Sekretaris') !== false) && stripos($position, 'Yayasan') !== false) {
                    $roles[] = 'Sekretaris Yayasan';
                }
                if (stripos($position, 'Ketua') !== false && stripos($position, 'Yayasan') !== false) {
                    $roles[] = 'Ketua Yayasan';
                }
            }
        } catch (Exception $e) {
            // Ignore fallback errors
        }
    }

    return array_values(array_unique($roles));
}

/**
 * Fetch scope values from dynamic role profile.
 */
function get_user_scope_values($scope_type)
{
    global $pdo;
    $scope_type = strtolower(trim((string) $scope_type));
    if (!in_array($scope_type, ['unit', 'jenjang'], true)) {
        return [];
    }

    $access_role_id = get_user_access_role_id();
    if (!$access_role_id || !isset($pdo)) {
        return [];
    }

    try {
        $stmt = $pdo->prepare("
            SELECT scope_value
            FROM access_role_scopes
            WHERE role_id = ? AND scope_type = ?
            ORDER BY scope_value ASC
        ");
        $stmt->execute([$access_role_id, $scope_type]);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return array_values(array_unique(array_map('trim', $rows ?: [])));
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Normalisasi jenjang/unit menjadi scope pendidikan utama.
 */
function normalize_education_scope($value)
{
    $value = strtoupper(trim((string) $value));
    if ($value === '') {
        return '';
    }

    if (
        strpos($value, 'PAUD') !== false ||
        strpos($value, 'TK') !== false ||
        strpos($value, 'KB') !== false
    ) {
        return 'PAUD';
    }

    if (
        preg_match('/\bSD\b/', $value) ||
        strpos($value, 'MI') !== false
    ) {
        return 'SD';
    }

    if (
        preg_match('/\bSMP\b/', $value) ||
        strpos($value, 'MTS') !== false
    ) {
        return 'SMP';
    }

    if (
        preg_match('/\bSMA\b/', $value) ||
        strpos($value, 'SMK') !== false ||
        strpos($value, 'MA') !== false
    ) {
        return 'SMA';
    }

    return $value;
}

/**
 * Effective scope jenjang.
 */
function get_effective_scope_jenjang()
{
    $jenjangs = array_map('normalize_education_scope', get_user_scope_values('jenjang'));
    $jenjangs = array_values(array_unique(array_filter($jenjangs)));
    if (!empty($jenjangs)) {
        return $jenjangs;
    }

    $units = array_values(array_unique(array_filter(array_map('trim', get_user_scope_values('unit')))));
    if (!empty($units)) {
        $derived = [];
        foreach ($units as $unit) {
            $norm = normalize_education_scope($unit);
            if ($norm !== '') {
                $derived[] = $norm;
            }
        }
        $derived = array_values(array_unique(array_filter($derived)));
        if (!empty($derived)) {
            return $derived;
        }
    }

    return [];
}

/**
 * Build SQL filter for employee unit/jenjang scope.
 */
function build_employee_scope_sql($unit_column = 'e.employment_unit')
{
    $jenjangs = get_effective_scope_jenjang();
    if (empty($jenjangs)) {
        return ['sql' => '', 'params' => []];
    }

    $params = [];
    $levelParts = [];
    foreach ($jenjangs as $lvl) {
        switch ($lvl) {
            case 'PAUD':
                $levelParts[] = "($unit_column LIKE ? OR $unit_column LIKE ? OR $unit_column LIKE ?)";
                array_push($params, '%PAUD%', '%TK%', '%KB%');
                break;
            case 'SD':
                $levelParts[] = "($unit_column LIKE ?)";
                $params[] = '%SD%';
                break;
            case 'SMP':
                $levelParts[] = "($unit_column LIKE ?)";
                $params[] = '%SMP%';
                break;
            case 'SMA':
                $levelParts[] = "($unit_column LIKE ? OR $unit_column LIKE ? OR $unit_column LIKE ?)";
                array_push($params, '%SMA%', '%SMK%', '%MA%');
                break;
            default:
                $levelParts[] = "($unit_column LIKE ?)";
                $params[] = '%' . $lvl . '%';
        }
    }

    return [
        'sql' => ' AND (' . implode(' OR ', $levelParts) . ')',
        'params' => $params
    ];
}

/**
 * Build SQL filter for student jenjang scope.
 */
function build_student_scope_sql($jenjang_column = 's.jenjang')
{
    $jenjangs = get_effective_scope_jenjang();
    if (empty($jenjangs)) {
        return ['sql' => '', 'params' => []];
    }

    $params = [];
    $parts = [];

    foreach ($jenjangs as $lvl) {
        switch ($lvl) {
            case 'PAUD':
                $parts[] = "(UPPER($jenjang_column) IN (?,?,?))";
                array_push($params, 'PAUD', 'TK', 'KB');
                break;
            case 'SD':
                $parts[] = "(UPPER($jenjang_column) IN (?,?))";
                array_push($params, 'SD', 'MI');
                break;
            case 'SMP':
                $parts[] = "(UPPER($jenjang_column) IN (?,?))";
                array_push($params, 'SMP', 'MTS');
                break;
            case 'SMA':
                $parts[] = "(UPPER($jenjang_column) IN (?,?,?))";
                array_push($params, 'SMA', 'SMK', 'MA');
                break;
            default:
                $parts[] = "(UPPER($jenjang_column) = ?)";
                $params[] = strtoupper($lvl);
                break;
        }
    }

    return [
        'sql' => ' AND (' . implode(' OR ', $parts) . ')',
        'params' => $params
    ];
}
