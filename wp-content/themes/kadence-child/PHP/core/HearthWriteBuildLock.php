<?php
/**
 * Atomic build locks for expensive rebuilds (snapshots, benchmark syncs).
 * Loaded by HearthWriteCoreSystems.php.
 *
 * The snapshot builders previously guarded themselves with
 * `get_transient()` then `set_transient()`. That is check-then-set: two
 * builders arriving together both read "no lock" and both proceed. Both then
 * call hw_home_select_featured_id(), which advances the featured rotation
 * index, so a race double-rotates the featured story and burns a slot.
 *
 * Mutual exclusion has to come from a single statement the database
 * arbitrates. `add_option()` cannot do it -- core implements it as
 * INSERT ... ON DUPLICATE KEY UPDATE, so it overwrites an existing lock
 * instead of refusing. So the lock is an INSERT IGNORE against the UNIQUE
 * index on `option_name`: exactly one caller sees a row inserted. Same shape
 * as the webhook replay claim in HearthWritePaymentWebhooks.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   ATOMIC BUILD LOCK
============================================================ */

if (!defined('HW_BUILD_LOCK_PREFIX')) {
    define('HW_BUILD_LOCK_PREFIX', 'hw_lock_');
}

if (!defined('HW_BUILD_LOCK_TTL')) {
    /** Ceiling on how long a crashed builder can block the next one. */
    define('HW_BUILD_LOCK_TTL', 5 * MINUTE_IN_SECONDS);
}

if (!function_exists('hw_build_lock_option_name')) {
    /**
     * @param string $name
     * @return string
     */
    function hw_build_lock_option_name($name) {
        return HW_BUILD_LOCK_PREFIX . sanitize_key($name);
    }
}

if (!function_exists('hw_build_lock_acquire')) {
    /**
     * Take a named lock, or return '' if someone else holds it.
     *
     * The return value is the lock's stored payload, and it doubles as the
     * ownership token: release requires the exact bytes back, so a builder
     * whose lock already expired and was taken over cannot delete the new
     * holder's lock on its way out.
     *
     * @param string $name
     * @param int    $ttl Seconds before the lock is considered abandoned.
     * @return string Token on success, '' when the lock is held.
     */
    function hw_build_lock_acquire($name, $ttl = HW_BUILD_LOCK_TTL) {
        global $wpdb;

        $option = hw_build_lock_option_name($name);
        $ttl = max(1, (int) $ttl);
        $now = time();

        $token = wp_json_encode([
            'owner' => wp_generate_password(12, false),
            'acquired_at' => $now,
            'expires_at' => $now + $ttl,
        ]);
        if (!is_string($token)) {
            return '';
        }

        // Autoload 'off': a lock must never ride along in the alloptions blob.
        // Every core version treats a value outside the autoload allow-list as
        // not autoloaded, so this is safe across 6.x and 7.x.
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
            $option,
            $token
        ));

        if ($inserted === 1) {
            hw_build_lock_forget_cache($option);
            return $token;
        }

        // Someone holds it, or held it and died. Read the row directly: the
        // options cache is not authoritative for a value written by raw SQL.
        $current = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            $option
        ));

        if (!is_string($current) || $current === '') {
            // Released between the INSERT and the SELECT. The next caller wins;
            // reporting failure here is cheaper than looping.
            return '';
        }

        $held = json_decode($current, true);
        $expires = (is_array($held) && isset($held['expires_at'])) ? (int) $held['expires_at'] : 0;
        if ($expires > $now) {
            return '';
        }

        // Abandoned. Take it over with a compare-and-swap on the exact stored
        // value, so only one of several waiting builders can succeed.
        $stolen = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            $token,
            $option,
            $current
        ));

        if ($stolen === 1) {
            hw_build_lock_forget_cache($option);
            return $token;
        }

        return '';
    }
}

if (!function_exists('hw_build_lock_release')) {
    /**
     * Release a lock, but only if the caller still owns it.
     *
     * @param string $name
     * @param string $token Value returned by hw_build_lock_acquire().
     * @return bool True when this caller's lock was the one removed.
     */
    function hw_build_lock_release($name, $token) {
        global $wpdb;

        if (!is_string($token) || $token === '') {
            return false;
        }

        $option = hw_build_lock_option_name($name);
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            $option,
            $token
        ));

        hw_build_lock_forget_cache($option);

        return $deleted === 1;
    }
}

if (!function_exists('hw_build_lock_inspect')) {
    /**
     * Describe a lock's current state, for health reporting.
     *
     * @param string $name
     * @return array{held:bool, age:int, expires_in:int, acquired_at:int}
     */
    function hw_build_lock_inspect($name) {
        global $wpdb;

        $empty = ['held' => false, 'age' => 0, 'expires_in' => 0, 'acquired_at' => 0];

        $current = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            hw_build_lock_option_name($name)
        ));
        if (!is_string($current) || $current === '') {
            return $empty;
        }

        $held = json_decode($current, true);
        if (!is_array($held)) {
            return $empty;
        }

        $now = time();
        $acquired = isset($held['acquired_at']) ? (int) $held['acquired_at'] : 0;
        $expires = isset($held['expires_at']) ? (int) $held['expires_at'] : 0;

        return [
            'held' => $expires > $now,
            'age' => $acquired > 0 ? max(0, $now - $acquired) : 0,
            'expires_in' => $expires - $now,
            'acquired_at' => $acquired,
        ];
    }
}

if (!function_exists('hw_build_lock_forget_cache')) {
    /**
     * Drop the options cache entry for a lock written by raw SQL.
     *
     * Without this, a later get_option() on the same request could serve a
     * value from before the INSERT or DELETE.
     *
     * @param string $option
     */
    function hw_build_lock_forget_cache($option) {
        wp_cache_delete($option, 'options');
        wp_cache_delete('notoptions', 'options');
        wp_cache_delete('alloptions', 'options');
    }
}
