#!/usr/bin/env php
<?php
/**
 * HearthWrite backup create + verify (local/XAMPP friendly).
 *
 * Usage:
 *   php infra/bin/hw-backup-verify.php
 *   php infra/bin/hw-backup-verify.php --create
 *
 * Reads DB credentials from wp-config.php when possible. Does not upload off-box.
 * Stores dumps under infra/backups/ (gitignored).
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
$backup_dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backups';
$create = in_array('--create', array_slice($argv ?? [], 1), true);

if (!is_dir($backup_dir)) {
    mkdir($backup_dir, 0775, true);
}

$creds = hw_backup_read_wp_config($repo . DIRECTORY_SEPARATOR . 'wp-config.php');
$mysqldump = hw_backup_find_mysqldump();

$report = [
    'timestamp' => gmdate('c'),
    'backup_dir' => $backup_dir,
    'mysqldump' => $mysqldump ?: null,
    'create_requested' => $create,
    'status' => 'pass',
    'checks' => [],
];

if ($create) {
    if (!$mysqldump || !$creds) {
        $report['status'] = 'fail';
        $report['checks']['create'] = 'missing mysqldump or wp-config credentials';
    } else {
        $stamp = gmdate('Ymd-His');
        $sql = $backup_dir . DIRECTORY_SEPARATOR . "hw-db-{$stamp}.sql";
        $cmd = sprintf(
            '%s --user=%s --password=%s --host=%s %s > %s',
            escapeshellarg($mysqldump),
            escapeshellarg($creds['DB_USER']),
            escapeshellarg($creds['DB_PASSWORD']),
            escapeshellarg($creds['DB_HOST']),
            escapeshellarg($creds['DB_NAME']),
            escapeshellarg($sql)
        );
        // Windows-friendly: use cmd redirection carefully
        if (stripos(PHP_OS, 'WIN') === 0) {
            $cmd = sprintf(
                '"%s" --user=%s --password=%s --host=%s --result-file=%s %s',
                $mysqldump,
                $creds['DB_USER'],
                $creds['DB_PASSWORD'],
                $creds['DB_HOST'],
                $sql,
                $creds['DB_NAME']
            );
            $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $proc = proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
            if (!is_resource($proc)) {
                $report['status'] = 'fail';
                $report['checks']['create'] = 'failed to start mysqldump';
            } else {
                fclose($pipes[0]);
                stream_set_blocking($pipes[1], false);
                stream_set_blocking($pipes[2], false);
                $start = time();
                $stderr = '';
                do {
                    $stderr .= (string) stream_get_contents($pipes[2]);
                    $status = proc_get_status($proc);
                    if (!$status['running']) {
                        break;
                    }
                    if (time() - $start > 60) {
                        proc_terminate($proc);
                        $report['status'] = 'fail';
                        $report['checks']['create'] = 'mysqldump timed out (60s) — is MySQL running?';
                        break;
                    }
                    usleep(200000);
                } while (true);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($proc);
                if (empty($report['checks']['create'])) {
                    $size = is_file($sql) ? filesize($sql) : 0;
                    if ($size < 100) {
                        $report['status'] = 'fail';
                        $report['checks']['create'] = "dump too small ({$size} bytes); stderr=" . trim($stderr);
                    } else {
                        $report['checks']['create'] = "wrote {$sql} ({$size} bytes)";
                    }
                }
            }
        } else {
            exec($cmd . ' 2>&1', $out, $code);
            $size = is_file($sql) ? filesize($sql) : 0;
            if ($size < 100) {
                $report['status'] = 'fail';
                $report['checks']['create'] = "dump too small ({$size} bytes)";
            } else {
                $report['checks']['create'] = "wrote {$sql} ({$size} bytes)";
            }
        }
    }
}

// Verify latest dumps
$files = glob($backup_dir . DIRECTORY_SEPARATOR . 'hw-db-*.sql') ?: [];
usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
if (!$files) {
    $report['status'] = $report['status'] === 'fail' ? 'fail' : 'warning';
    $report['checks']['latest'] = 'no dumps found — run with --create';
} else {
    $latest = $files[0];
    $size = filesize($latest);
    $age_h = (time() - filemtime($latest)) / 3600;
    $readable = is_readable($latest);
    $head = $readable ? (string) file_get_contents($latest, false, null, 0, 200) : '';
    $looks_sql = str_contains($head, 'MySQL') || str_contains($head, 'CREATE TABLE') || str_contains($head, '--');
    if (!$readable || $size < 100 || !$looks_sql) {
        $report['status'] = 'fail';
        $report['checks']['latest'] = "invalid dump: {$latest}";
    } elseif ($age_h > 48) {
        $report['status'] = $report['status'] === 'fail' ? 'fail' : 'warning';
        $report['checks']['latest'] = sprintf('OK but stale (%.1fh): %s (%d bytes)', $age_h, basename($latest), $size);
    } else {
        $report['checks']['latest'] = sprintf('OK %.1fh old: %s (%d bytes)', $age_h, basename($latest), $size);
    }
}

$theme = $repo . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'themes' . DIRECTORY_SEPARATOR . 'kadence-child';
$report['checks']['theme_tree'] = is_dir($theme) ? 'kadence-child present' : 'MISSING theme';
if (!is_dir($theme)) {
    $report['status'] = 'fail';
}

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
exit($report['status'] === 'fail' ? 1 : 0);

function hw_backup_read_wp_config(string $path): ?array {
    if (!is_readable($path)) {
        return null;
    }
    $src = (string) file_get_contents($path);
    $get = static function (string $key) use ($src): ?string {
        if (preg_match("/define\s*\(\s*['\"]{$key}['\"]\s*,\s*['\"]([^'\"]*)['\"]\s*\)/", $src, $m)) {
            return $m[1];
        }
        return null;
    };
    $name = $get('DB_NAME');
    $user = $get('DB_USER');
    $pass = $get('DB_PASSWORD');
    $host = $get('DB_HOST') ?: 'localhost';
    if ($name === null || $user === null) {
        return null;
    }
    return ['DB_NAME' => $name, 'DB_USER' => $user, 'DB_PASSWORD' => (string) $pass, 'DB_HOST' => $host];
}

function hw_backup_find_mysqldump(): ?string {
    $candidates = [
        'C:\\xampp\\mysql\\bin\\mysqldump.exe',
        '/usr/bin/mysqldump',
        '/usr/local/bin/mysqldump',
        'mysqldump',
    ];
    foreach ($candidates as $c) {
        if ($c === 'mysqldump') {
            return $c;
        }
        if (is_file($c)) {
            return $c;
        }
    }
    return null;
}
