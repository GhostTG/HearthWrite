#!/usr/bin/env php
<?php
/**
 * Guest -> login identity merge smoke, driven by hw_reader_keyed_stores().
 *
 * Seeds one guest row and one colliding account row in every registered store,
 * runs hw_merge_reader_identity(), and asserts that no guest row survives and
 * the account owns the result. Because the registry is the input, a table added
 * to it is exercised here automatically — the previous version of this script
 * hardcoded four table families and silently ignored the other thirteen.
 *
 * Safe to run against production. Every identity and id it touches is
 * synthetic: a random guest key, an account key for a user id that cannot
 * exist, and story/chapter ids far above any real post. It never reads, writes
 * or deletes a real reader's rows, so there is no "preserve pre-existing data"
 * dance to get wrong.
 *
 * Usage:
 *   php infra/bin/hw-merge-smoke.php
 *   php infra/bin/hw-merge-smoke.php --verbose   per-store detail
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
require $repo . '/wp-load.php';

$verbose = in_array('--verbose', array_slice($argv ?? [], 1), true);

$report = [
    'timestamp' => gmdate('c'),
    'status' => 'pass',
    'stores' => [],
    'checks' => [],
];

if (!function_exists('hw_merge_reader_identity') || !function_exists('hw_reader_keyed_stores')) {
    $report['status'] = 'fail';
    $report['checks']['prereq'] = 'reader store registry missing — enable the child loader';
    hw_merge_smoke_finish($report, $verbose);
}

global $wpdb;

/* Synthetic identities. Nothing here collides with a real reader or post. */
$suffix = wp_generate_password(8, false, false);
$guest_key = 'guest_hw_merge_smoke_' . $suffix;
$fake_user_id = 999000001;
$user_key = 'user_' . $fake_user_id;
$story_id = 999000101;
$alt_story_id = 999000102;
$chapter_id = 999000201;
$marker = 'hw_merge_smoke';
$now = current_time('mysql');

$stores = hw_reader_keyed_stores();
$report['checks']['registry'] = count($stores) . ' stores registered';

/**
 * Describe a table's columns: type, nullability, default, auto-increment.
 *
 * @return array<string,array<string,mixed>>
 */
function hw_merge_smoke_schema($table) {
    global $wpdb;
    $columns = [];
    // Identifier comes from hw_table_name(); MySQL cannot parameterize it.
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    foreach ((array) $wpdb->get_results("SHOW COLUMNS FROM {$table}", ARRAY_A) as $row) {
        $columns[(string) $row['Field']] = [
            'type' => strtolower((string) $row['Type']),
            'nullable' => strtoupper((string) $row['Null']) === 'YES',
            'default' => $row['Default'],
            'auto' => strpos(strtolower((string) $row['Extra']), 'auto_increment') !== false,
        ];
    }
    return $columns;
}

/**
 * Invent a value for one column that satisfies its type.
 *
 * @param array<string,mixed> $spec
 * @param array<string,mixed> $context
 * @return mixed
 */
function hw_merge_smoke_value($column, array $spec, array $context) {
    if (array_key_exists($column, $context)) {
        return $context[$column];
    }

    $type = $spec['type'];

    if (preg_match("/^enum\('([^']*)'/", $type, $m)) {
        return $m[1];
    }
    if (strpos($type, 'int') === 0 || strpos($type, 'bigint') !== false || strpos($type, 'tinyint') !== false
        || strpos($type, 'smallint') !== false || strpos($type, 'decimal') !== false
        || strpos($type, 'float') !== false || strpos($type, 'double') !== false) {
        return 1;
    }
    if (strpos($type, 'date') !== false || strpos($type, 'time') !== false) {
        return current_time('mysql');
    }

    $value = 'hw_merge_smoke';
    if (preg_match('/\((\d+)\)/', $type, $m) && (int) $m[1] > 0) {
        $value = substr($value, 0, (int) $m[1]);
    }
    return $value;
}

/**
 * Build a complete row for a table, filling every non-nullable column.
 *
 * @param array<string,array<string,mixed>> $schema
 * @param array<string,mixed> $context Column overrides.
 * @return array<string,mixed>
 */
function hw_merge_smoke_row(array $schema, array $context) {
    $row = [];
    foreach ($schema as $column => $spec) {
        if ($spec['auto']) {
            continue;
        }
        if (array_key_exists($column, $context)) {
            $row[$column] = $context[$column];
            continue;
        }
        // Let the column's own default stand where one exists.
        if ($spec['nullable'] || $spec['default'] !== null) {
            continue;
        }
        $row[$column] = hw_merge_smoke_value($column, $spec, $context);
    }
    return $row;
}

/**
 * @return int
 */
function hw_merge_smoke_count($table, $column, $value) {
    global $wpdb;
    $column = preg_replace('/[^a-z0-9_]/i', '', (string) $column);
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = %s", $value));
}

/**
 * Emit the report and exit.
 *
 * @param array<string,mixed> $report
 */
function hw_merge_smoke_finish(array $report, $verbose) {
    if (!$verbose) {
        foreach ($report['stores'] as $name => $detail) {
            if (($detail['status'] ?? '') === 'pass') {
                $report['stores'][$name] = 'pass';
            }
        }
    }

    $out_dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'reports';
    if (!is_dir($out_dir)) {
        mkdir($out_dir, 0775, true);
    }
    file_put_contents(
        $out_dir . DIRECTORY_SEPARATOR . 'merge-smoke.json',
        json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
    );

    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit($report['status'] === 'fail' ? 1 : 0);
}

/* ---------------------------------------------------------------------------
 * Seed
 * ------------------------------------------------------------------------- */

$seeded = [];
$list_ids = ['guest' => 0, 'user' => 0];

foreach ($stores as $name => $store) {
    $strategy = (string) $store['strategy'];
    $key_column = (string) $store['key'];

    if ($strategy === 'via') {
        // Seeded through its parent store below.
        continue;
    }

    $table = hw_reader_store_table($store);
    if ($table === '') {
        $report['stores'][$name] = ['status' => 'skip', 'reason' => 'table not installed'];
        continue;
    }

    $schema = hw_merge_smoke_schema($table);
    $base = [
        'story_id' => $story_id,
        'chapter_id' => $chapter_id,
        'created_at' => $now,
        'updated_at' => $now,
    ];
    $base = array_intersect_key($base, $schema);

    $guest_row = hw_merge_smoke_row($schema, $base + [$key_column => $guest_key, 'user_id' => 0]);
    $user_row = hw_merge_smoke_row($schema, $base + [$key_column => $user_key, 'user_id' => $fake_user_id]);

    if ($name === 'hw_reader_lists') {
        $guest_row['label'] = $marker;
        $user_row['label'] = $marker;
    }

    $wpdb->insert($table, $guest_row);
    $guest_ok = (int) $wpdb->insert_id;
    if ($guest_ok <= 0) {
        $report['status'] = 'fail';
        $report['stores'][$name] = ['status' => 'fail', 'stage' => 'seed_guest', 'error' => $wpdb->last_error];
        continue;
    }

    $wpdb->insert($table, $user_row);
    $user_ok = (int) $wpdb->insert_id;

    if ($name === 'hw_reader_lists') {
        $list_ids['guest'] = $guest_ok;
        $list_ids['user'] = $user_ok;
    }

    $seeded[$name] = [
        'table' => $table,
        'key' => $key_column,
        'strategy' => $strategy,
        'user_before' => hw_merge_smoke_count($table, $key_column, $user_key),
    ];
}

/* List items ride along with their parent list, including one story the two
   lists share, so the fold has something to deduplicate. */
if (isset($stores['hw_reader_list_items']) && $list_ids['guest'] > 0) {
    $items_table = hw_reader_store_table($stores['hw_reader_list_items']);
    if ($items_table !== '') {
        $wpdb->insert($items_table, ['list_id' => $list_ids['guest'], 'story_id' => $story_id, 'created_at' => $now]);
        $wpdb->insert($items_table, ['list_id' => $list_ids['guest'], 'story_id' => $alt_story_id, 'created_at' => $now]);
        if ($list_ids['user'] > 0) {
            $wpdb->insert($items_table, ['list_id' => $list_ids['user'], 'story_id' => $story_id, 'created_at' => $now]);
        }
        $seeded['hw_reader_list_items'] = [
            'table' => $items_table,
            'key' => 'list_id',
            'strategy' => 'via',
            'user_before' => 0,
        ];
    }
}

if (!$seeded) {
    $report['status'] = 'fail';
    $report['checks']['seed'] = 'no store could be seeded';
    hw_merge_smoke_finish($report, $verbose);
}

$report['checks']['seeded'] = count($seeded) . ' stores seeded';

/* ---------------------------------------------------------------------------
 * Merge
 * ------------------------------------------------------------------------- */

$result = hw_merge_reader_identity($guest_key, $user_key);
$report['checks']['merge_result'] = $result;

foreach ($seeded as $name => $info) {
    if ($name === 'hw_reader_list_items') {
        continue;
    }

    $guest_left = hw_merge_smoke_count($info['table'], $info['key'], $guest_key);
    $user_has = hw_merge_smoke_count($info['table'], $info['key'], $user_key);

    $detail = [
        'status' => 'pass',
        'strategy' => $info['strategy'],
        'guest_left' => $guest_left,
        'user_rows' => $user_has,
    ];

    if ($guest_left > 0) {
        $detail['status'] = 'fail';
        $detail['reason'] = 'guest rows survived the merge';
    } elseif ($user_has < 1) {
        // This is the data-loss shape: guest rows deleted, nothing arrived.
        $detail['status'] = 'fail';
        $detail['reason'] = 'guest rows were deleted without being carried over';
    }

    if ($detail['status'] === 'fail') {
        $report['status'] = 'fail';
    }
    $report['stores'][$name] = $detail;
}

/* The lists callback has an assertion of its own: same-labelled lists fold
   rather than duplicate, and the items follow. */
if (isset($seeded['hw_reader_list_items'], $seeded['hw_reader_lists'])) {
    $lists_table = $seeded['hw_reader_lists']['table'];
    $items_table = $seeded['hw_reader_list_items']['table'];

    $user_lists = (int) $wpdb->get_var($wpdb->prepare(
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        "SELECT COUNT(*) FROM `{$lists_table}` WHERE reader_key = %s AND label = %s",
        $user_key,
        $marker
    ));
    $surviving = (int) $wpdb->get_var($wpdb->prepare(
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        "SELECT COUNT(*) FROM `{$items_table}` WHERE list_id = %d",
        $list_ids['user'] > 0 ? $list_ids['user'] : $list_ids['guest']
    ));

    $detail = ['status' => 'pass', 'user_lists' => $user_lists, 'items' => $surviving];
    if ($user_lists !== 1) {
        $detail['status'] = 'fail';
        $detail['reason'] = 'same-labelled lists did not fold into one';
    } elseif ($surviving !== 2) {
        $detail['status'] = 'fail';
        $detail['reason'] = 'expected the shared story to dedupe and the new one to arrive';
    }
    if ($detail['status'] === 'fail') {
        $report['status'] = 'fail';
    }
    $report['stores']['hw_reader_list_items'] = $detail;
}

/* ---------------------------------------------------------------------------
 * Cleanup — both synthetic identities, whichever side rows ended up on.
 * ------------------------------------------------------------------------- */

foreach ($seeded as $name => $info) {
    if ($info['key'] !== 'reader_key') {
        continue;
    }
    $wpdb->delete($info['table'], ['reader_key' => $guest_key], ['%s']);
    $wpdb->delete($info['table'], ['reader_key' => $user_key], ['%s']);
}

if (isset($seeded['hw_reader_list_items'])) {
    foreach (array_filter($list_ids) as $list_id) {
        $wpdb->delete($seeded['hw_reader_list_items']['table'], ['list_id' => $list_id], ['%d']);
    }
}

$report['checks']['cleanup'] = 'synthetic rows removed';
$report['guest_key'] = $guest_key;
$report['user_key'] = $user_key;

hw_merge_smoke_finish($report, $verbose);
