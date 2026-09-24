<?php
/**
 * Shared snapshot option keys and version constants.
 * Loaded by HearthWriteCoreSystems.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   HOMEPAGE DISCOVERY SNAPSHOT (V1)
============================================================ */

if (!defined('HW_HOME_SNAPSHOT_VERSION')) {
    define('HW_HOME_SNAPSHOT_VERSION', 1);
}
if (!defined('HW_HOME_SNAPSHOT_OPTION')) {
    define('HW_HOME_SNAPSHOT_OPTION', 'hw_home_snapshot_v1');
}
if (!defined('HW_HOME_FEATURED_CONFIG_OPTION')) {
    define('HW_HOME_FEATURED_CONFIG_OPTION', 'hw_featured_config');
}
// Build mutexes are no longer transients. See hw_build_lock_acquire() in
// HearthWriteBuildLock.php: the transient pattern was check-then-set and could
// not exclude two concurrent builders. Lock names are 'home_snapshot' and
// 'collections_snapshot'.
if (!defined('HW_HOME_SNAPSHOT_CRON_HOOK')) {
    define('HW_HOME_SNAPSHOT_CRON_HOOK', 'hw_home_rebuild_snapshot_event');
}
if (!defined('HW_COLLECTIONS_SNAPSHOT_VERSION')) {
    define('HW_COLLECTIONS_SNAPSHOT_VERSION', 1);
}
if (!defined('HW_COLLECTIONS_SNAPSHOT_OPTION')) {
    define('HW_COLLECTIONS_SNAPSHOT_OPTION', 'hw_collections_snapshot_v1');
}
if (!defined('HW_COLLECTIONS_SNAPSHOT_CRON_HOOK')) {
    define('HW_COLLECTIONS_SNAPSHOT_CRON_HOOK', 'hw_collections_rebuild_snapshot_event');
}
if (!defined('HW_COLLECTIONS_SNAPSHOT_DIAG_TRANSIENT')) {
    define('HW_COLLECTIONS_SNAPSHOT_DIAG_TRANSIENT', 'hw_collections_last_snapshot_diagnostics');
}
