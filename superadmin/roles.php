<?php
$page_title = 'Manajemen Role Dinamis';
$active_menu = 'roles';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role('Superadmin');
ensure_access_control_schema();
check_permission('user_management', 'update');
$superadmin_roles_url = (APP_BASE_PATH ?: '') . '/superadmin/roles.php';

$module_catalog = access_module_catalog();
$base_roles = assignable_user_roles();
$jenjang_options = ['PAUD', 'SD', 'SMP', 'SMA', 'Staff', 'Yayasan'];

// Save role (create/update)
if (isset($_POST['save_role'])) {
    verify_csrf();

    $role_id = !empty($_POST['role_id']) ? (int) $_POST['role_id'] : 0;
    $role_name = sanitize($_POST['role_name'] ?? '');
    $base_role = normalize_system_role($_POST['base_role'] ?? '');
    $description = sanitize($_POST['description'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $perm_post = $_POST['perm'] ?? [];
    $scope_jenjang = array_values(array_unique(array_filter(array_map('trim', (array) ($_POST['scope_jenjang'] ?? [])))));

    if ($role_name === '' || !in_array($base_role, $base_roles, true)) {
        redirect($superadmin_roles_url, 'error', 'Nama role dan base role wajib valid.');
    }

    try {
        $pdo->beginTransaction();

        if ($role_id > 0) {
            $stmt = $pdo->prepare("UPDATE access_roles SET role_name = ?, base_role = ?, description = ?, is_active = ? WHERE id = ?");
            $stmt->execute([$role_name, $base_role, $description ?: null, $is_active, $role_id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO access_roles (role_name, base_role, description, is_active) VALUES (?, ?, ?, ?)");
            $stmt->execute([$role_name, $base_role, $description ?: null, $is_active]);
            $role_id = (int) $pdo->lastInsertId();
        }

        // Replace permission matrix
        $pdo->prepare("DELETE FROM access_role_permissions WHERE role_id = ?")->execute([$role_id]);
        $stmt_perm = $pdo->prepare("
            INSERT INTO access_role_permissions
            (role_id, module_key, can_view, can_create, can_update, can_delete, can_approve)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($module_catalog as $module_key => $module_label) {
            $row = $perm_post[$module_key] ?? [];
            $stmt_perm->execute([
                $role_id,
                $module_key,
                isset($row['view']) ? 1 : 0,
                isset($row['create']) ? 1 : 0,
                isset($row['update']) ? 1 : 0,
                isset($row['delete']) ? 1 : 0,
                isset($row['approve']) ? 1 : 0
            ]);
        }

        // Replace scopes
        $pdo->prepare("DELETE FROM access_role_scopes WHERE role_id = ?")->execute([$role_id]);
        $stmt_scope = $pdo->prepare("INSERT IGNORE INTO access_role_scopes (role_id, scope_type, scope_value) VALUES (?, ?, ?)");
        foreach ($scope_jenjang as $jenjang) {
            $stmt_scope->execute([$role_id, 'jenjang', normalize_education_scope($jenjang)]);
        }

        $pdo->commit();
        redirect($superadmin_roles_url . '?edit=' . $role_id, 'success', 'Role dinamis berhasil disimpan.');
    } catch (Exception $e) {
        $pdo->rollBack();
        redirect($superadmin_roles_url, 'error', 'Gagal menyimpan role: ' . $e->getMessage());
    }
}

// Delete role
if (isset($_GET['delete'])) {
    verify_csrf($_GET['csrf_token'] ?? '');
    $delete_id = (int) $_GET['delete'];

    if ($delete_id > 0) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE users SET access_role_id = NULL WHERE access_role_id = ?")->execute([$delete_id]);
            $pdo->prepare("DELETE FROM access_roles WHERE id = ?")->execute([$delete_id]);
            $pdo->commit();
            redirect($superadmin_roles_url, 'success', 'Role dinamis berhasil dihapus.');
        } catch (Exception $e) {
            $pdo->rollBack();
            redirect($superadmin_roles_url, 'error', 'Gagal menghapus role: ' . $e->getMessage());
        }
    }
}

$roles = $pdo->query("
    SELECT ar.*, COUNT(u.id) AS total_users
    FROM access_roles ar
    LEFT JOIN users u ON u.access_role_id = ar.id
    GROUP BY ar.id
    ORDER BY ar.role_name ASC
")->fetchAll();

$edit_id = !empty($_GET['edit']) ? (int) $_GET['edit'] : 0;
$edit_role = null;
$edit_perm = [];
$edit_scope_jenjang = [];

if ($edit_id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM access_roles WHERE id = ?");
    $stmt->execute([$edit_id]);
    $edit_role = $stmt->fetch();

    if ($edit_role) {
        $stmt_perm = $pdo->prepare("SELECT * FROM access_role_permissions WHERE role_id = ?");
        $stmt_perm->execute([$edit_id]);
        foreach ($stmt_perm->fetchAll() as $row) {
            $edit_perm[$row['module_key']] = $row;
        }

        $stmt_scope = $pdo->prepare("SELECT scope_type, scope_value FROM access_role_scopes WHERE role_id = ?");
        $stmt_scope->execute([$edit_id]);
        foreach ($stmt_scope->fetchAll() as $row) {
            if ($row['scope_type'] === 'jenjang') {
                $edit_scope_jenjang[] = $row['scope_value'];
            }
        }
    }
}

if (!empty($edit_role['base_role']) && !in_array($edit_role['base_role'], $base_roles, true)) {
    $base_roles[] = $edit_role['base_role'];
    sort($base_roles, SORT_NATURAL | SORT_FLAG_CASE);
}

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Role & Akses Dinamis</h1>
        <p class="text-gray-500">Buat role custom, centang fitur/aksi, lalu tentukan scope jenjang data yang bisa diakses.</p>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="xl:col-span-1 bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                <h2 class="text-sm font-bold text-gray-800 uppercase tracking-wider">Daftar Role</h2>
            </div>
            <div class="max-h-[68vh] overflow-auto divide-y divide-gray-100">
                <?php if (empty($roles)): ?>
                    <div class="px-6 py-10 text-center text-sm text-gray-400 italic">Belum ada role dinamis.</div>
                <?php else: ?>
                    <?php foreach ($roles as $r): ?>
                        <div class="px-5 py-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-gray-800 truncate"><?= htmlspecialchars($r['role_name']) ?></p>
                                    <p class="text-xs text-gray-500 mt-1">
                                        Base: <span class="font-semibold"><?= htmlspecialchars($r['base_role']) ?></span> .
                                        User: <span class="font-semibold"><?= (int) $r['total_users'] ?></span>
                                    </p>
                                    <p class="text-[11px] mt-1 <?= (int) $r['is_active'] === 1 ? 'text-emerald-600' : 'text-rose-500' ?> font-bold uppercase">
                                        <?= (int) $r['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                                    </p>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <a href="<?= $superadmin_roles_url ?>?edit=<?= (int) $r['id'] ?>"
                                        class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center hover:bg-amber-100">
                                        <i class="fas fa-pen text-xs"></i>
                                    </a>
                                    <a href="<?= $superadmin_roles_url ?>?delete=<?= (int) $r['id'] ?>&csrf_token=<?= urlencode(csrf_token()) ?>"
                                        onclick="return confirm('Hapus role ini? User yang pakai role ini akan dilepas ke mode default.')"
                                        class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center hover:bg-rose-100">
                                        <i class="fas fa-trash text-xs"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="xl:col-span-2 bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                <h2 class="text-sm font-bold text-gray-800 uppercase tracking-wider"><?= $edit_role ? 'Edit Role Dinamis' : 'Buat Role Dinamis Baru' ?></h2>
                <?php if ($edit_role): ?>
                    <a href="<?= $superadmin_roles_url ?>" class="text-xs font-bold text-blue-600 hover:text-blue-700">Reset Form</a>
                <?php endif; ?>
            </div>

            <form method="POST" class="p-6 space-y-6">
                <?= csrf_field() ?>
                <input type="hidden" name="role_id" value="<?= (int) ($edit_role['id'] ?? 0) ?>">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Nama Role</label>
                        <input type="text" name="role_name" required value="<?= htmlspecialchars($edit_role['role_name'] ?? '') ?>"
                            class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/10 outline-none"
                            placeholder="Contoh: Kepala Sekolah SD">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Base Role</label>
                        <select name="base_role" required
                            class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/10 outline-none"
                        >
                            <option value="">-- Pilih Base Role --</option>
                            <?php foreach ($base_roles as $b): ?>
                                <option value="<?= htmlspecialchars($b) ?>" <?= ($edit_role['base_role'] ?? '') === $b ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($b) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1 text-[11px] text-gray-400">Role dasar: Admin, Guru, Staff, HRD, Sekretaris Yayasan, Ketua Yayasan, Tim Kebersihan, Tim Keamanan.</p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Deskripsi</label>
                    <textarea name="description" rows="2"
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/10 outline-none"
                        placeholder="Catatan fungsi role ini..."><?= htmlspecialchars($edit_role['description'] ?? '') ?></textarea>
                </div>

                <div class="flex items-center gap-2">
                    <input type="checkbox" id="is_active" name="is_active" value="1" <?= !isset($edit_role['is_active']) || (int) $edit_role['is_active'] === 1 ? 'checked' : '' ?>>
                    <label for="is_active" class="text-sm font-semibold text-gray-700">Role aktif</label>
                </div>

                <div class="border border-gray-100 rounded-2xl overflow-hidden">
                    <div class="px-4 py-3 bg-gray-50 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
                        <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider">Permission Matrix</h3>
                        <div class="flex items-center gap-2">
                            <button type="button" id="perm-fill-all"
                                class="px-3 py-1.5 rounded-lg text-[11px] font-bold uppercase tracking-wider bg-blue-600 text-white hover:bg-blue-700">
                                Centang Semua
                            </button>
                            <button type="button" id="perm-clear-all"
                                class="px-3 py-1.5 rounded-lg text-[11px] font-bold uppercase tracking-wider bg-gray-200 text-gray-700 hover:bg-gray-300">
                                Kosongkan
                            </button>
                            <label class="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-gray-500 bg-white border border-gray-200 px-2.5 py-1.5 rounded-lg">
                                <input type="checkbox" id="perm-toggle-all">
                                Pilih Semua
                            </label>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table id="permission-matrix" class="w-full text-left">
                            <thead class="bg-white border-b border-gray-100">
                                <tr>
                                    <th class="px-4 py-3 text-[11px] text-gray-400 uppercase font-bold">Modul</th>
                                    <th class="px-4 py-3 text-[11px] text-gray-400 uppercase font-bold text-center">
                                        <div class="flex flex-col items-center gap-1">
                                            <span>View</span>
                                            <input type="checkbox" class="perm-col-toggle" data-action="view" title="Centang semua View">
                                        </div>
                                    </th>
                                    <th class="px-4 py-3 text-[11px] text-gray-400 uppercase font-bold text-center">
                                        <div class="flex flex-col items-center gap-1">
                                            <span>Create</span>
                                            <input type="checkbox" class="perm-col-toggle" data-action="create" title="Centang semua Create">
                                        </div>
                                    </th>
                                    <th class="px-4 py-3 text-[11px] text-gray-400 uppercase font-bold text-center">
                                        <div class="flex flex-col items-center gap-1">
                                            <span>Update</span>
                                            <input type="checkbox" class="perm-col-toggle" data-action="update" title="Centang semua Update">
                                        </div>
                                    </th>
                                    <th class="px-4 py-3 text-[11px] text-gray-400 uppercase font-bold text-center">
                                        <div class="flex flex-col items-center gap-1">
                                            <span>Delete</span>
                                            <input type="checkbox" class="perm-col-toggle" data-action="delete" title="Centang semua Delete">
                                        </div>
                                    </th>
                                    <th class="px-4 py-3 text-[11px] text-gray-400 uppercase font-bold text-center">
                                        <div class="flex flex-col items-center gap-1">
                                            <span>Approve</span>
                                            <input type="checkbox" class="perm-col-toggle" data-action="approve" title="Centang semua Approve">
                                        </div>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <?php foreach ($module_catalog as $module_key => $module_name): ?>
                                    <?php $perm = $edit_perm[$module_key] ?? []; ?>
                                    <tr>
                                        <td class="px-4 py-3 text-sm font-semibold text-gray-700">
                                            <label class="inline-flex items-center gap-2">
                                                <input type="checkbox" class="perm-row-toggle" data-module="<?= htmlspecialchars($module_key) ?>" title="Centang semua aksi untuk modul ini">
                                                <span><?= htmlspecialchars($module_name) ?></span>
                                            </label>
                                        </td>
                                        <td class="px-4 py-3 text-center"><input type="checkbox" class="perm-checkbox" data-module="<?= htmlspecialchars($module_key) ?>" data-action="view" name="perm[<?= $module_key ?>][view]" <?= !empty($perm['can_view']) ? 'checked' : '' ?>></td>
                                        <td class="px-4 py-3 text-center"><input type="checkbox" class="perm-checkbox" data-module="<?= htmlspecialchars($module_key) ?>" data-action="create" name="perm[<?= $module_key ?>][create]" <?= !empty($perm['can_create']) ? 'checked' : '' ?>></td>
                                        <td class="px-4 py-3 text-center"><input type="checkbox" class="perm-checkbox" data-module="<?= htmlspecialchars($module_key) ?>" data-action="update" name="perm[<?= $module_key ?>][update]" <?= !empty($perm['can_update']) ? 'checked' : '' ?>></td>
                                        <td class="px-4 py-3 text-center"><input type="checkbox" class="perm-checkbox" data-module="<?= htmlspecialchars($module_key) ?>" data-action="delete" name="perm[<?= $module_key ?>][delete]" <?= !empty($perm['can_delete']) ? 'checked' : '' ?>></td>
                                        <td class="px-4 py-3 text-center"><input type="checkbox" class="perm-checkbox" data-module="<?= htmlspecialchars($module_key) ?>" data-action="approve" name="perm[<?= $module_key ?>][approve]" <?= !empty($perm['can_approve']) ? 'checked' : '' ?>></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div>
                    <div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Scope Data (Jenjang)</p>
                        <p class="text-[11px] text-gray-400 mb-3">Centang jenjang yang boleh diakses. Contoh: centang SD berarti data yang tampil hanya SD.</p>
                        <div class="grid grid-cols-2 gap-2">
                            <?php foreach ($jenjang_options as $j): ?>
                                <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                                    <input type="checkbox" name="scope_jenjang[]" value="<?= $j ?>" <?= in_array($j, $edit_scope_jenjang, true) ? 'checked' : '' ?>>
                                    <?= $j ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="pt-2 flex items-center justify-end gap-3">
                    <button type="submit" name="save_role"
                        class="px-6 py-3 bg-blue-600 text-white rounded-xl font-bold hover:bg-blue-700 shadow-lg shadow-blue-200 transition-all">
                        Simpan Role
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    (function () {
        const matrix = document.getElementById('permission-matrix');
        if (!matrix) return;

        const allBoxes = Array.from(matrix.querySelectorAll('.perm-checkbox'));
        const colToggles = Array.from(matrix.querySelectorAll('.perm-col-toggle'));
        const rowToggles = Array.from(matrix.querySelectorAll('.perm-row-toggle'));
        const toggleAll = document.getElementById('perm-toggle-all');
        const fillAllBtn = document.getElementById('perm-fill-all');
        const clearAllBtn = document.getElementById('perm-clear-all');

        function setToggleState(toggle, boxes) {
            const total = boxes.length;
            if (total === 0) {
                toggle.checked = false;
                toggle.indeterminate = false;
                return;
            }

            const checked = boxes.filter((box) => box.checked).length;
            toggle.checked = checked === total;
            toggle.indeterminate = checked > 0 && checked < total;
        }

        function getByAction(action) {
            return allBoxes.filter((box) => box.dataset.action === action);
        }

        function getByModule(module) {
            return allBoxes.filter((box) => box.dataset.module === module);
        }

        function refreshStates() {
            colToggles.forEach((toggle) => {
                setToggleState(toggle, getByAction(toggle.dataset.action));
            });
            rowToggles.forEach((toggle) => {
                setToggleState(toggle, getByModule(toggle.dataset.module));
            });
            setToggleState(toggleAll, allBoxes);
        }

        function setAll(boxes, checked) {
            boxes.forEach((box) => {
                box.checked = checked;
            });
        }

        allBoxes.forEach((box) => {
            box.addEventListener('change', refreshStates);
        });

        colToggles.forEach((toggle) => {
            toggle.addEventListener('change', function () {
                setAll(getByAction(toggle.dataset.action), toggle.checked);
                refreshStates();
            });
        });

        rowToggles.forEach((toggle) => {
            toggle.addEventListener('change', function () {
                setAll(getByModule(toggle.dataset.module), toggle.checked);
                refreshStates();
            });
        });

        if (toggleAll) {
            toggleAll.addEventListener('change', function () {
                setAll(allBoxes, toggleAll.checked);
                refreshStates();
            });
        }

        if (fillAllBtn) {
            fillAllBtn.addEventListener('click', function () {
                setAll(allBoxes, true);
                refreshStates();
            });
        }

        if (clearAllBtn) {
            clearAllBtn.addEventListener('click', function () {
                setAll(allBoxes, false);
                refreshStates();
            });
        }

        refreshStates();
    })();
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
