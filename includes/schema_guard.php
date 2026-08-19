<?php
/**
 * SIMS — Schema Guard
 * Controls when runtime schema bootstrap (ensure_*_schema) functions execute.
 *
 * Instead of running CREATE TABLE IF NOT EXISTS on EVERY request,
 * this guard uses a file-based flag to track schema version.
 * Schema bootstrap only runs when:
 *   1. The flag file is missing (fresh install)
 *   2. The schema version in the flag doesn't match SCHEMA_VERSION
 *   3. Force reset via ?_schema_reset=1 (Superadmin only)
 *
 * @since 1.1.0
 */

// Prevent direct access.
if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Forbidden');
}

// Bump this version number whenever you add new ensure_*_schema() calls
define('SIMS_SCHEMA_VERSION', '1.1.6');

/**
 * Path to the schema version flag file.
 */
function _schema_flag_path(): string
{
    $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__);
    return $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . '.schema_version';
}

/**
 * Check if schema bootstrap should run.
 */
function schema_needs_bootstrap(): bool
{
    $flag_file = _schema_flag_path();

    // Force reset for Superadmin.
    if (
        isset($_GET['_schema_reset']) && $_GET['_schema_reset'] === '1'
        && isset($_SESSION['role']) && $_SESSION['role'] === 'Superadmin'
    ) {
        @unlink($flag_file);
        return true;
    }

    if (!file_exists($flag_file)) {
        return true;
    }

    $current_version = trim((string) @file_get_contents($flag_file));
    return $current_version !== SIMS_SCHEMA_VERSION;
}

/**
 * Mark schema as bootstrapped.
 */
function schema_mark_complete(): void
{
    $flag_file = _schema_flag_path();
    $dir = dirname($flag_file);

    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    @file_put_contents($flag_file, SIMS_SCHEMA_VERSION);
}

/**
 * Run all schema bootstrap functions if needed.
 * Safe to call multiple times — will only execute once per deploy.
 */
function schema_guard_run(): void
{
    static $executed = false;

    if ($executed) {
        return;
    }
    $executed = true;

    if (!schema_needs_bootstrap()) {
        return;
    }

    // Run all ensure_*_schema() functions.
    // These are idempotent (CREATE TABLE IF NOT EXISTS, ADD COLUMN IF NOT EXISTS).
    if (function_exists('ensure_access_control_schema')) {
        ensure_access_control_schema();
    }
    if (function_exists('ensure_remember_login_schema')) {
        ensure_remember_login_schema();
    }
    if (function_exists('ensure_base_role_reference_table')) {
        ensure_base_role_reference_table();
    }
    if (function_exists('ensure_attendance_record_location_snapshot_columns')) {
        ensure_attendance_record_location_snapshot_columns();
    }
    if (function_exists('ensure_student_late_reports_table')) {
        global $pdo;
        if (isset($pdo)) {
            ensure_student_late_reports_table($pdo);
        }
    }
    if (function_exists('ensure_ibadah_reports_table')) {
        ensure_ibadah_reports_table();
    }
    if (function_exists('ensure_teacher_izin_schema')) {
        ensure_teacher_izin_schema();
    }
    ensure_push_subscriptions_schema();
    ensure_users_push_preferences_schema();
    ensure_leave_requests_schema();
    if (function_exists('ensure_employee_contacts_schema')) {
        ensure_employee_contacts_schema();
    }

    // Mark as complete so we don't run again until version changes.
    schema_mark_complete();
}

/**
 * Ensure push_subscriptions table exists
 */
function ensure_push_subscriptions_schema(): void
{
    global $pdo;
    if (!isset($pdo)) return;

    $sql = "CREATE TABLE IF NOT EXISTS push_subscriptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        endpoint VARCHAR(512) NOT NULL,
        p256dh VARCHAR(255) NOT NULL,
        auth VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_endpoint (endpoint(191)),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    try {
        $pdo->exec($sql);
    } catch (Throwable $t) {
        if (function_exists('sims_log')) {
            sims_log('SCHEMA_ERROR', 'Failed to create push_subscriptions table: ' . $t->getMessage());
        }
    }
}

/**
 * Ensure users table has push preferences column
 */
function ensure_users_push_preferences_schema(): void
{
    global $pdo;
    if (!isset($pdo)) return;

    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN enable_journal_reminder TINYINT(1) NOT NULL DEFAULT 1");
    } catch (PDOException $e) {
        // Ignore error 1060 (Duplicate column name)
        if ($e->getCode() != '42S21' && strpos($e->getMessage(), '1060') === false) {
            if (function_exists('sims_log')) {
                sims_log('SCHEMA_ERROR', "Failed to add column enable_journal_reminder to users: " . $e->getMessage());
            }
        }
    }
}

/**
 * Ensure leave_requests table has all required columns
 */
function ensure_leave_requests_schema(): void
{
    global $pdo;
    if (!isset($pdo)) return;

    $columns_to_add = [
        'deduction_details' => 'TEXT NULL AFTER attachments',
        'delegation_details' => 'TEXT NULL AFTER deduction_details',
        'current_approver_role' => 'VARCHAR(50) DEFAULT \'Kepala Sekolah\' AFTER delegation_details',
        'status_hrd' => 'VARCHAR(50) DEFAULT \'Pending\' AFTER current_approver_role',
        'note_hrd' => 'TEXT NULL AFTER status_hrd',
        'status_sekretaris' => 'VARCHAR(50) DEFAULT \'Pending\' AFTER note_hrd',
        'note_sekretaris' => 'TEXT NULL AFTER status_sekretaris'
    ];

    foreach ($columns_to_add as $column => $definition) {
        try {
            $pdo->exec("ALTER TABLE leave_requests ADD COLUMN {$column} {$definition}");
        } catch (PDOException $e) {
            // Ignore error 1060 (Duplicate column name)
            if ($e->getCode() != '42S21' && strpos($e->getMessage(), '1060') === false) {
                if (function_exists('sims_log')) {
                    sims_log('SCHEMA_ERROR', "Failed to add column {$column} to leave_requests: " . $e->getMessage());
                }
            }
        }
    }

    // Fix for total_days not having default value (legacy column)
    try {
        $pdo->exec("ALTER TABLE leave_requests MODIFY COLUMN total_days INT NULL DEFAULT NULL");
    } catch (PDOException $e) {
        // Ignore if column doesn't exist
    }

    // Fix for 'Data truncated for column leave_type' (legacy ENUM column)
    try {
        $pdo->exec("ALTER TABLE leave_requests MODIFY COLUMN leave_type VARCHAR(100) NOT NULL");
    } catch (PDOException $e) {
        // Ignore
    }
}

/**
 * Ensure employees table has phone and email columns
 */
function ensure_employee_contacts_schema(): void
{
    global $pdo;
    if (!isset($pdo)) return;

    $columns_to_add = [
        'phone' => 'VARCHAR(20) NULL AFTER gender',
        'email' => 'VARCHAR(100) NULL AFTER phone'
    ];

    foreach ($columns_to_add as $column => $definition) {
        try {
            $pdo->exec("ALTER TABLE employees ADD COLUMN {$column} {$definition}");
        } catch (PDOException $e) {
            // Ignore error 1060 (Duplicate column name)
            if ($e->getCode() != '42S21' && strpos($e->getMessage(), '1060') === false) {
                if (function_exists('sims_log')) {
                    sims_log('SCHEMA_ERROR', "Failed to add column {$column} to employees: " . $e->getMessage());
                }
            }
        }
    }
}
