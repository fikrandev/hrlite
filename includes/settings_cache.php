<?php
/**
 * SIMS — Settings Cache Layer
 * Loads all settings once per request from DB into a static array.
 * Eliminates the per-call CREATE TABLE + SELECT pattern.
 *
 * @since 1.1.0
 */

// Prevent direct access.
if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Internal settings store — singleton pattern via static variable.
 * Loaded once, used everywhere.
 */
function &_sims_settings_store(): array
{
    static $store = null;
    static $loaded = false;

    if (!$loaded) {
        $store = _sims_settings_load_all();
        $loaded = true;
    }

    return $store;
}

/**
 * Load all settings from DB in a single query.
 * Falls back to defaults if table doesn't exist yet.
 */
function _sims_settings_load_all(): array
{
    global $pdo;

    $defaults = [
        'school_name' => 'SIMS Sekolah Management',
        'school_logo' => 'default_logo.png',
        'school_favicon' => 'default_favicon.png',
        'school_lat' => '-0.9169',
        'school_lng' => '119.8437',
        'attendance_radius' => '100',
    ];

    if (!isset($pdo)) {
        return $defaults;
    }

    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
        $rows = $stmt->fetchAll(\PDO::FETCH_KEY_PAIR);

        if (is_array($rows) && !empty($rows)) {
            // Merge DB values over defaults so new defaults still work.
            return array_merge($defaults, $rows);
        }

        return $defaults;
    } catch (\Throwable $e) {
        // Table may not exist yet on fresh install.
        // In that case, return defaults — migrate.php will create the table.
        return $defaults;
    }
}

/**
 * Get a single setting value (cached).
 *
 * Drop-in replacement for the old get_setting() that ran CREATE TABLE every call.
 *
 * @param string $key     Setting key.
 * @param mixed  $default Default value if not found.
 * @return mixed
 */
function get_setting_cached(string $key, $default = null)
{
    $store = &_sims_settings_store();
    return array_key_exists($key, $store) ? $store[$key] : $default;
}

/**
 * Update a setting in DB and refresh the cache.
 *
 * @param string $key   Setting key.
 * @param mixed  $value New value.
 * @return bool
 */
function update_setting(string $key, $value): bool
{
    global $pdo;

    if (!isset($pdo)) {
        return false;
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO settings (setting_key, setting_value) 
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        $stmt->execute([$key, (string) $value]);

        // Update in-memory cache immediately.
        $store = &_sims_settings_store();
        $store[$key] = (string) $value;

        return true;
    } catch (\Throwable $e) {
        if (function_exists('sims_log')) {
            sims_log('WARNING', "Failed to update setting '{$key}': " . $e->getMessage());
        }
        return false;
    }
}

/**
 * Get all settings as associative array (cached).
 *
 * @return array
 */
function get_all_settings(): array
{
    return _sims_settings_store();
}
