#!/usr/bin/env php
<?php
/**
 * Restore drill: import latest dump into a throwaway database, verify tables, drop DB.
 *
 * Usage:
 *   php infra/bin/hw-backup-restore-drill.php
 *   php infra/bin/hw-backup-restore-drill.php --keep   # leave throwaway DB for inspection
 *
 * Does NOT touch the live WordPress database.
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
$backup_dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backups';
$keep = in_array('--keep', array_slice($argv ?? [], 1), true);

require_once __DIR__ . '/hw-backup-lib.php';

$creds = hw_backup_read_wp_config($repo . DIRECTORY_SEPARATOR . 'wp-config.php');
$mysql = hw_backup_find_mysql_client();
$mysqldump = hw_backup_find_mysqldump();

$report = [
    'timestamp' => gmdate('c'),
    'status' => 'pass',
    'checks' => [],
];

if (!$creds || !$mysql) {
    $report['status'] = 'fail';
    $report['checks']['prereq'] = 'missing wp-config credentials or mysql client';
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(1);
}

$files = glob($backup_dir . DIRECTORY_SEPARATOR . 'hw-db-*.sql') ?: [];
usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
if (!$files) {
    $report['status'] = 'fail';
    $report['checks']['dump'] = 'no dumps — run php infra/bin/hw-backup-verify.php --create first';
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(1);
}

$dump = $files[0];
$report['checks']['dump'] = basename($dump) . ' (' . filesize($dump) . ' bytes)';

$throwaway = 'hw_restore_drill_' . gmdate('YmdHis');
if ($throwaway === $creds['DB_NAME']) {
    $report['status'] = 'fail';
    $report['checks']['safety'] = 'refusing to use live DB name';
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(1);
}

$admin = [
    'user' => $creds['DB_USER'],
    'pass' => $creds['DB_PASSWORD'],
    'host' => $creds['DB_HOST'],
];

$create_sql = "CREATE DATABASE `{$throwaway}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;";
[$ok, $out] = hw_backup_mysql_exec($mysql, $admin, $create_sql);
if (!$ok) {
    $report['status'] = 'fail';
    $report['checks']['create_db'] = trim($out) ?: 'CREATE DATABASE failed';
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(1);
}
$report['checks']['create_db'] = "created {$throwaway}";

[$ok, $out] = hw_backup_mysql_import($mysql, $admin, $throwaway, $dump);
if (!$ok) {
    $report['status'] = 'fail';
    $report['checks']['import'] = trim($out) ?: 'import failed';
    hw_backup_mysql_exec($mysql, $admin, "DROP DATABASE IF EXISTS `{$throwaway}`;");
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(1);
}
$report['checks']['import'] = 'OK';

[$ok, $tables_out] = hw_backup_mysql_exec(
    $mysql,
    $admin,
    "SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema='{$throwaway}';",
    $throwaway
);
$table_count = 0;
if ($ok && preg_match('/\b(\d+)\b/', $tables_out, $m)) {
    $table_count = (int) $m[1];
}
if ($table_count < 10) {
    $report['status'] = 'fail';
    $report['checks']['tables'] = "too few tables ({$table_count})";
} else {
    $report['checks']['tables'] = "{$table_count} tables present";
}

// Spot-check a few WP / HearthWrite tables if present.
[$ok, $spot] = hw_backup_mysql_exec(
    $mysql,
    $admin,
    "SHOW TABLES LIKE 'wp_posts'; SHOW TABLES LIKE 'wp_hw_reader_interactions';",
    $throwaway
);
$report['checks']['spot'] = trim(preg_replace('/\s+/', ' ', $spot));

if (!$keep) {
    hw_backup_mysql_exec($mysql, $admin, "DROP DATABASE IF EXISTS `{$throwaway}`;");
    $report['checks']['cleanup'] = "dropped {$throwaway}";
} else {
    $report['checks']['cleanup'] = "KEPT {$throwaway} (--keep)";
}

$report['throwaway_db'] = $throwaway;
$report['mysqldump'] = $mysqldump;
$report['mysql'] = $mysql;

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
exit($report['status'] === 'fail' ? 1 : 0);
