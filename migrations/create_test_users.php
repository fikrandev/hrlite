<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once dirname(__DIR__) . '/config/database.php';

// 1. Create Ketua Yayasan Employee if not exists
$stmt = $pdo->query("SELECT id FROM employees WHERE position LIKE '%Ketua Yayasan%'");
$ketua = $stmt->fetch();

if (!$ketua) {
    echo "Creating Ketua Yayasan employee...\n";
    $pdo->prepare("INSERT INTO employees (full_name, position, employment_unit, status) VALUES ('Bapak Ketua', 'Ketua Yayasan', 'Yayasan', 'Aktif')")->execute();
    $ketua_id = $pdo->lastInsertId();
} else {
    $ketua_id = $ketua['id'];
    echo "Ketua Yayasan found (ID: $ketua_id)\n";
}

// 2. Create Users
$users = [
    [
        'username' => 'kepsek@binainsanpalu.sch.id',
        'password' => '123456',
        'role' => 'Kepala Sekolah',
        'employee_id' => 8 // Feni
    ],
    [
        'username' => 'hrd@binainsanpalu.sch.id',
        'password' => '123456',
        'role' => 'Admin', // HRD often has Admin role, or Yayasan. Let's use Admin as they need to manage data.
        'employee_id' => 15 // Eunike Wahyuningsih
    ],
    [
        'username' => 'ketua@binainsanpalu.sch.id',
        'password' => '123456',
        'role' => 'Yayasan',
        'employee_id' => $ketua_id
    ]
];

foreach ($users as $u) {
    // Check if exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$u['username']]);
    if ($stmt->fetch()) {
        echo "User {$u['username']} already exists.\n";
    } else {
        echo "Creating user {$u['username']}...\n";
        $hash = password_hash($u['password'], PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (username, password, role, employee_id, nama_lengkap, status) VALUES (?, ?, ?, ?, 'Test User', 'Aktif')")
            ->execute([$u['username'], $hash, $u['role'], $u['employee_id']]);
    }
}

echo "Test users setup complete.\n";
