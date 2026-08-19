<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role('Superadmin');
check_permission('user_management', 'view');

$role_filter = trim((string) ($_GET['role'] ?? 'Guru'));
if ($role_filter === '') {
    $role_filter = 'Guru';
}

$default_password = (string) get_setting('bulk_guru_last_password', 'F55117002@akun');
$generated_at = (string) get_setting('bulk_guru_last_generated_at', '-');
$school_name = (string) get_setting('school_name', 'Sekolah');

$stmt = $pdo->prepare("
    SELECT
        u.id,
        u.nama_lengkap,
        u.username,
        u.role,
        u.status,
        e.niy,
        e.employee_id AS emp_code,
        e.employment_unit
    FROM users u
    LEFT JOIN employees e ON e.id = u.employee_id
    WHERE LOWER(TRIM(u.role)) = LOWER(TRIM(?))
    ORDER BY u.nama_lengkap ASC
");
$stmt->execute([$role_filter]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun <?= htmlspecialchars($role_filter) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            body {
                -webkit-print-color-adjust: exact;
            }

            .no-print {
                display: none;
            }
        }
    </style>
</head>

<body class="bg-gray-50 min-h-screen p-8 text-gray-800">
    <div class="max-w-6xl mx-auto bg-white p-8 shadow-sm print:shadow-none print:p-0">
        <div class="text-center border-b-2 border-gray-800 pb-6 mb-8">
            <h1 class="text-2xl font-black uppercase tracking-widest text-gray-900 mb-1"><?= htmlspecialchars($school_name) ?></h1>
            <h2 class="text-lg font-bold text-gray-700 uppercase mb-2">Daftar Akun <?= htmlspecialchars($role_filter) ?></h2>
            <p class="text-sm text-gray-500">Dicetak pada: <?= date('d M Y H:i') ?></p>
            <p class="text-xs text-gray-500 mt-1">
                Password default bulk: <span class="font-bold"><?= htmlspecialchars($default_password) ?></span>
                <?php if ($generated_at !== ''): ?>
                    | Generate terakhir: <?= htmlspecialchars($generated_at) ?>
                <?php endif; ?>
            </p>
        </div>

        <table class="w-full border-collapse border border-gray-300 text-xs">
            <thead>
                <tr class="bg-gray-100">
                    <th class="border border-gray-300 px-2 py-2 w-10 text-center">No</th>
                    <th class="border border-gray-300 px-2 py-2 text-left">Nama</th>
                    <th class="border border-gray-300 px-2 py-2 text-left">Kode</th>
                    <th class="border border-gray-300 px-2 py-2 text-left">Username</th>
                    <th class="border border-gray-300 px-2 py-2 text-left">Password</th>
                    <th class="border border-gray-300 px-2 py-2 text-left">Unit</th>
                    <th class="border border-gray-300 px-2 py-2 text-center w-16">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="7" class="border border-gray-300 px-4 py-8 text-center text-gray-500 italic">
                            Tidak ada data akun untuk role <?= htmlspecialchars($role_filter) ?>.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php $no = 1; ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $code = trim((string) ($row['niy'] ?? ''));
                        if ($code === '') {
                            $code = trim((string) ($row['emp_code'] ?? '-'));
                        }
                        ?>
                        <tr class="odd:bg-white even:bg-gray-50 print:bg-transparent">
                            <td class="border border-gray-300 px-2 py-2 text-center"><?= $no++ ?></td>
                            <td class="border border-gray-300 px-2 py-2 font-semibold"><?= htmlspecialchars($row['nama_lengkap'] ?? '-') ?></td>
                            <td class="border border-gray-300 px-2 py-2"><?= htmlspecialchars($code !== '' ? $code : '-') ?></td>
                            <td class="border border-gray-300 px-2 py-2"><?= htmlspecialchars($row['username'] ?? '-') ?></td>
                            <td class="border border-gray-300 px-2 py-2"><?= htmlspecialchars($default_password) ?></td>
                            <td class="border border-gray-300 px-2 py-2"><?= htmlspecialchars($row['employment_unit'] ?? '-') ?></td>
                            <td class="border border-gray-300 px-2 py-2 text-center"><?= htmlspecialchars($row['status'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="fixed bottom-8 right-8 no-print">
        <button onclick="window.print()"
            class="bg-blue-600 hover:bg-blue-700 text-white rounded-full p-4 shadow-xl hover:shadow-2xl transition-all transform hover:scale-110"
            title="Cetak / Simpan PDF">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z">
                </path>
            </svg>
        </button>
    </div>

    <script>
        <?php if (isset($_GET['autoprint'])): ?>
            window.onload = function () { window.print(); };
        <?php endif; ?>
    </script>
</body>

</html>
