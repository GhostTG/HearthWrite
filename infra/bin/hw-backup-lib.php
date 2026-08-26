<?php
/**
 * Shared helpers for backup create / restore-drill CLIs.
 */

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
    foreach ([
        'C:\\xampp\\mysql\\bin\\mysqldump.exe',
        '/usr/bin/mysqldump',
        '/usr/local/bin/mysqldump',
    ] as $c) {
        if (is_file($c)) {
            return $c;
        }
    }
    return null;
}

function hw_backup_find_mysql_client(): ?string {
    foreach ([
        'C:\\xampp\\mysql\\bin\\mysql.exe',
        '/usr/bin/mysql',
        '/usr/local/bin/mysql',
    ] as $c) {
        if (is_file($c)) {
            return $c;
        }
    }
    return null;
}

/**
 * @param array{user:string,pass:string,host:string} $admin
 * @return array{0:bool,1:string}
 */
function hw_backup_mysql_exec(string $mysql, array $admin, string $sql, string $database = ''): array {
    $args = [
        $mysql,
        '--user=' . $admin['user'],
        '--password=' . $admin['pass'],
        '--host=' . $admin['host'],
        '-e',
        $sql,
    ];
    if ($database !== '') {
        array_splice($args, 4, 0, [$database]);
    }
    return hw_backup_proc($args);
}

/**
 * @param array{user:string,pass:string,host:string} $admin
 * @return array{0:bool,1:string}
 */
function hw_backup_mysql_import(string $mysql, array $admin, string $database, string $dump_file): array {
    $args = [
        $mysql,
        '--user=' . $admin['user'],
        '--password=' . $admin['pass'],
        '--host=' . $admin['host'],
        $database,
        '-e',
        'source ' . str_replace('\\', '/', $dump_file),
    ];
    // Prefer stdin redirect via proc pipes for large dumps.
    $cmd = sprintf(
        '"%s" --user=%s --password=%s --host=%s %s',
        $mysql,
        $admin['user'],
        $admin['pass'],
        $admin['host'],
        $database
    );
    $descriptors = [
        0 => ['file', $dump_file, 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($proc)) {
        return [false, 'failed to start mysql import'];
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    $out = trim((string) $stdout . "\n" . (string) $stderr);
    return [$code === 0, $out];
}

/**
 * @param list<string> $args
 * @return array{0:bool,1:string}
 */
function hw_backup_proc(array $args): array {
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($args, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($proc)) {
        return [false, 'proc_open failed'];
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return [$code === 0, trim((string) $stdout . "\n" . (string) $stderr)];
}
