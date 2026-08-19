<?php
/**
 * Database Configuration
 * Menggunakan PDO untuk keamanan dan fleksibilitas
 */
if (!defined('DB_HOST') || !defined('DB_NAME') || !defined('DB_USER') || !defined('DB_PASS')) {
    require_once __DIR__ . '/config.php';
}

$host = trim((string) getenv('DB_HOST'));
$db = trim((string) getenv('DB_NAME'));
$user = trim((string) getenv('DB_USER'));
$pass = getenv('DB_PASS');
$port = trim((string) getenv('DB_PORT'));
$charset = trim((string) getenv('DB_CHARSET'));

if ($host === '' && defined('DB_HOST')) {
    $host = (string) DB_HOST;
}
if ($db === '' && defined('DB_NAME')) {
    $db = (string) DB_NAME;
}
if ($user === '' && defined('DB_USER')) {
    $user = (string) DB_USER;
}
if (($pass === false || $pass === null) && defined('DB_PASS')) {
    $pass = (string) DB_PASS;
}
if ($port === '' && defined('DB_PORT')) {
    $port = (string) DB_PORT;
}
if ($charset === '' && defined('DB_CHARSET')) {
    $charset = (string) DB_CHARSET;
}

if ($host === '') $host = 'localhost';
if ($db === '') $db = 'db_sims';
if ($user === '') $user = 'root';
if ($pass === false || $pass === null) $pass = '';
if ($charset === '') $charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
if ($port !== '' && ctype_digit((string) $port)) {
    $dsn .= ";port=" . (int) $port;
}
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    throw new \PDOException($e->getMessage(), (int) $e->getCode());
}
?>
