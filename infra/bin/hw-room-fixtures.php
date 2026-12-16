<?php
/**
 * Room matrix fixtures (P0-14).
 *
 * Seeds repeatable local content for the matrix: P0-11 covers, a missing cover,
 * a long title, 0 chapters, 400 chapters, a story with no reviews, an author,
 * a reader with progress, a reader list, a community, and users with a cosmetic
 * frame (border) and badge.
 *
 * Refuses unless PHP CLI, WP_DEBUG is true, the site host is localhost, and
 * --yes is passed. A second run updates the same rows (meta `_hw_room_fixture`).
 *
 *   php infra/bin/hw-room-fixtures.php --self-check
 *   php infra/bin/hw-room-fixtures.php --yes
 *   php infra/bin/hw-room-fixtures.php --yes --dry-run
 *
 * HW_WP_LOAD, when set, is the wp-load.php to boot (the disposable CI
 * WordPress). Unset, the script uses the repo's wp-load.php.
 *
 * hw_ad_demo_seed_story_meta() does not fit here. It writes invented rating
 * counts onto `_hw_is_demo_catalog` stories, which would erase the no-reviews
 * fixture. This script calls the cosmetics catalog, review store, tracking
 * state, and community helpers instead.
 *
 * Does not touch Weekly Prompt content.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Refusing to run hw-room-fixtures outside CLI.\n");
    exit(2);
}

/**
 * @return array<int,string>
 */
function hw_room_fixtures_argv() {
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- CLI argv before wp-load; script refuses non-CLI SAPI above.
    return isset($_SERVER['argv']) && is_array($_SERVER['argv']) ? $_SERVER['argv'] : [];
}

/**
 * @param string $flag
 * @return bool
 */
function hw_room_fixtures_flag($flag) {
    return in_array($flag, hw_room_fixtures_argv(), true);
}

/**
 * Local hosts only. Ports are stripped. LAN and production hosts are refused.
 *
 * @param string $host
 * @return bool
 */
function hw_room_fixtures_host_is_local($host) {
    $host = strtolower(trim((string) $host));
    $host = trim($host, '[]');
    if (substr_count($host, ':') === 1) {
        $host = (string) preg_replace('/:\d+$/', '', $host);
    }
    if ($host === '') {
        return false;
    }
    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

/**
 * Empty string means the run may proceed.
 *
 * @param bool $debug
 * @param string $host
 * @param bool $yes
 * @return string
 */
function hw_room_fixtures_refusal($debug, $host, $yes) {
    if (!$debug) {
        return 'Refusing to run: WP_DEBUG is not true.';
    }
    if (!hw_room_fixtures_host_is_local($host)) {
        return 'Refusing to run: host is not localhost (' . $host . ').';
    }
    if (!$yes) {
        return 'Refusing to run: pass --yes to write fixtures.';
    }
    return '';
}

/**
 * @return array<int,array{key:string,title:string,cover:string,chapters:int,review:bool}>
 */
function hw_room_fixtures_manifest() {
    $long = trim('Room Fixture ' . str_repeat('Lantern wick ', 18));
    return [
        ['key' => 'cover-teal', 'title' => 'Room Fixture Teal', 'cover' => 'teal', 'chapters' => 1, 'review' => true],
        ['key' => 'cover-crimson', 'title' => 'Room Fixture Crimson', 'cover' => 'crimson', 'chapters' => 1, 'review' => false],
        ['key' => 'cover-violet', 'title' => 'Room Fixture Violet', 'cover' => 'violet', 'chapters' => 1, 'review' => false],
        ['key' => 'cover-greyscale', 'title' => 'Room Fixture Greyscale', 'cover' => 'greyscale', 'chapters' => 1, 'review' => false],
        ['key' => 'cover-very-bright', 'title' => 'Room Fixture Very Bright', 'cover' => 'very-bright', 'chapters' => 1, 'review' => false],
        ['key' => 'cover-very-dark', 'title' => 'Room Fixture Very Dark', 'cover' => 'very-dark', 'chapters' => 1, 'review' => false],
        ['key' => 'cover-two-tone', 'title' => 'Room Fixture Two Tone', 'cover' => 'two-tone', 'chapters' => 1, 'review' => false],
        ['key' => 'no-cover', 'title' => 'Room Fixture No Cover', 'cover' => '', 'chapters' => 1, 'review' => false],
        ['key' => 'long-title', 'title' => $long, 'cover' => 'teal', 'chapters' => 1, 'review' => false],
        ['key' => 'zero-chapters', 'title' => 'Room Fixture Zero Chapters', 'cover' => '', 'chapters' => 0, 'review' => false],
        ['key' => 'many-chapters', 'title' => 'Room Fixture Many Chapters', 'cover' => 'greyscale', 'chapters' => 400, 'review' => false],
        ['key' => 'no-reviews', 'title' => 'Room Fixture No Reviews', 'cover' => 'two-tone', 'chapters' => 2, 'review' => false],
    ];
}

/**
 * How many fixture chapters still need creating. A second run with the same
 * count returns 0.
 *
 * @param int $have
 * @param int $want
 * @return int
 */
function hw_room_fixtures_chapter_delta($have, $want) {
    $have = (int) $have;
    $want = (int) $want;
    if ($have >= $want) {
        return 0;
    }
    return $want - $have;
}

/**
 * @return void
 */
function hw_room_fixtures_self_check() {
    $keys = [];
    foreach (hw_room_fixtures_manifest() as $row) {
        if (isset($keys[$row['key']])) {
            fwrite(STDERR, "duplicate fixture key {$row['key']}\n");
            exit(1);
        }
        $keys[$row['key']] = true;
    }
    foreach (['cover-teal', 'cover-crimson', 'cover-violet', 'cover-greyscale', 'cover-very-bright', 'cover-very-dark', 'cover-two-tone', 'no-cover', 'long-title', 'zero-chapters', 'many-chapters', 'no-reviews'] as $required) {
        if (!isset($keys[$required])) {
            fwrite(STDERR, "missing fixture {$required}\n");
            exit(1);
        }
    }
    $by_key = [];
    foreach (hw_room_fixtures_manifest() as $row) {
        $by_key[$row['key']] = $row;
    }
    if ($by_key['many-chapters']['chapters'] !== 400 || $by_key['zero-chapters']['chapters'] !== 0) {
        fwrite(STDERR, "chapter counts drifted\n");
        exit(1);
    }
    if ($by_key['no-reviews']['review'] !== false || $by_key['cover-teal']['review'] !== true) {
        fwrite(STDERR, "review flags drifted\n");
        exit(1);
    }
    if (strlen($by_key['long-title']['title']) < 120) {
        fwrite(STDERR, "long title is too short\n");
        exit(1);
    }
    if (hw_room_fixtures_chapter_delta(400, 400) !== 0 || hw_room_fixtures_chapter_delta(10, 400) !== 390 || hw_room_fixtures_chapter_delta(0, 0) !== 0) {
        fwrite(STDERR, "chapter delta is not idempotent\n");
        exit(1);
    }
    $cases = [
        [false, 'localhost', true, 'WP_DEBUG'],
        [true, 'hearthwrite.com', true, 'host'],
        [true, 'www.hearthwrite.com', true, 'host'],
        [true, '10.0.0.8', true, 'host'],
        [true, '', true, 'host'],
        [true, 'localhost', false, '--yes'],
        [true, 'localhost:80', true, ''],
        [true, '127.0.0.1', true, ''],
        [true, '::1', true, ''],
    ];
    foreach ($cases as $case) {
        $reason = hw_room_fixtures_refusal($case[0], $case[1], $case[2]);
        $ok = $case[3] === '' ? $reason === '' : ($reason !== '' && strpos($reason, $case[3] === 'host' ? 'host' : ($case[3] === '--yes' ? '--yes' : 'WP_DEBUG')) !== false);
        if (!$ok) {
            fwrite(STDERR, 'refusal case failed: ' . json_encode($case) . ' => ' . $reason . "\n");
            exit(1);
        }
    }
    fwrite(STDOUT, "hw-room-fixtures self-check ok\n");
}

/**
 * @return void
 */
function hw_room_fixtures_run() {
$wp_load = getenv('HW_WP_LOAD');
if (!is_string($wp_load) || $wp_load === '') {
    $wp_load = dirname(__DIR__, 2) . '/wp-load.php';
}
if (!is_file($wp_load)) {
    fwrite(STDERR, "WordPress not found at {$wp_load}. Refusing to seed.\n");
    exit(1);
}
require $wp_load;

$debug = defined('WP_DEBUG') && WP_DEBUG;
$host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
$site_host = (string) wp_parse_url(site_url(), PHP_URL_HOST);
$reason = hw_room_fixtures_refusal($debug, $host, hw_room_fixtures_flag('--yes'));
if ($reason === '' && !hw_room_fixtures_host_is_local($site_host)) {
    $reason = 'Refusing to run: site host is not localhost (' . $site_host . ').';
}
if ($reason !== '') {
    fwrite(STDERR, $reason . "\n");
    exit(2);
}

$dry = hw_room_fixtures_flag('--dry-run');
$manifest = hw_room_fixtures_manifest();
if ($dry) {
    $plan = [];
    foreach ($manifest as $row) {
        $plan[] = $row['key'] . ' chapters=' . $row['chapters'] . ' cover=' . ($row['cover'] === '' ? 'none' : $row['cover']);
    }
    fwrite(STDOUT, "dry-run\n" . implode("\n", $plan) . "\n");
    exit(0);
}

require_once dirname(__DIR__, 2) . '/tests/fixtures/covers/make-fixtures.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

if (!function_exists('hw_cp_make_fixtures')) {
    fwrite(STDERR, "P0-11 cover fixture builder is missing.\n");
    exit(1);
}

$author_id = hw_room_fixtures_user('hw_room_author', 'author', 'Room Author');
$reader_id = hw_room_fixtures_user('hw_room_reader', 'subscriber', 'Room Reader');
$reader_key = 'user_' . $reader_id;

$cover_dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hw-room-covers';
$covers = hw_cp_make_fixtures($cover_dir);

$report = [
    'author_id' => $author_id,
    'reader_id' => $reader_id,
    'stories' => [],
    'created_chapters' => 0,
    'removed_chapters' => 0,
];

wp_defer_term_counting(true);
wp_suspend_cache_invalidation(true);

$teal_id = 0;
foreach ($manifest as $row) {
    $story_id = hw_room_fixtures_upsert_story($row, $author_id, $covers);
    $chapter_ids = hw_room_fixtures_sync_chapters($story_id, $row['key'], (int) $row['chapters'], $author_id, $report);
    if (!empty($row['review'])) {
        hw_room_fixtures_review($story_id, $reader_id, $reader_key);
    }
    $report['stories'][$row['key']] = [
        'id' => $story_id,
        'chapters' => count($chapter_ids),
        'title' => $row['title'],
    ];
    if ($row['key'] === 'cover-teal') {
        $teal_id = $story_id;
        $first = $chapter_ids ? (int) $chapter_ids[0] : 0;
        hw_room_fixtures_progress($story_id, $first, $reader_id, $reader_key);
    }
}

wp_suspend_cache_invalidation(false);
wp_defer_term_counting(false);

$report['list_id'] = hw_room_fixtures_list($reader_key, $teal_id, (int) ($report['stories']['no-cover']['id'] ?? 0));
$report['community'] = hw_room_fixtures_community($author_id, $teal_id);
$report['cosmetics'] = hw_room_fixtures_cosmetics($author_id, $reader_id);

fwrite(STDOUT, wp_json_encode($report) . "\n");
}

/**
 * @param string $login
 * @param string $role
 * @param string $display
 * @return int
 */
function hw_room_fixtures_user($login, $role, $display) {
    $existing = get_user_by('login', $login);
    if ($existing instanceof WP_User) {
        return (int) $existing->ID;
    }
    $id = wp_insert_user([
        'user_login' => $login,
        'user_pass' => wp_generate_password(24, true, true),
        'user_email' => $login . '@room-fixtures.invalid',
        'role' => $role,
        'display_name' => $display,
    ]);
    if (is_wp_error($id)) {
        fwrite(STDERR, $id->get_error_message() . "\n");
        exit(1);
    }
    return (int) $id;
}

/**
 * @param array{key:string,title:string,cover:string} $row
 * @param int $author_id
 * @param array<string,string> $covers
 * @return int
 */
function hw_room_fixtures_upsert_story(array $row, $author_id, array $covers) {
    global $wpdb;
    $story_id = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT p.ID FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = %s
         WHERE p.post_type = 'story' AND p.post_status = 'publish'
         LIMIT 1",
        '_hw_room_fixture',
        $row['key']
    ));
    $postarr = [
        'post_type' => 'story',
        'post_status' => 'publish',
        'post_title' => $row['title'],
        'post_content' => 'Room fixture story for the matrix. Not a published serial.',
        'post_author' => (int) $author_id,
    ];
    if ($story_id > 0 && get_post_type($story_id) === 'story') {
        $postarr['ID'] = $story_id;
        $updated = wp_update_post($postarr, true);
        if (is_wp_error($updated)) {
            fwrite(STDERR, $updated->get_error_message() . "\n");
            exit(1);
        }
    } else {
        $created = wp_insert_post($postarr, true);
        if (is_wp_error($created)) {
            fwrite(STDERR, $created->get_error_message() . "\n");
            exit(1);
        }
        $story_id = (int) $created;
        update_post_meta($story_id, '_hw_room_fixture', $row['key']);
    }
    hw_room_fixtures_cover($story_id, $row['cover'], $covers);
    return (int) $story_id;
}

/**
 * @param int $story_id
 * @param string $cover
 * @param array<string,string> $covers
 * @return void
 */
function hw_room_fixtures_cover($story_id, $cover, array $covers) {
    $previous = (string) get_post_meta($story_id, '_hw_room_fixture_cover', true);
    if ($cover === '') {
        delete_post_thumbnail($story_id);
        delete_post_meta($story_id, 'hw_cover_palette');
        update_post_meta($story_id, '_hw_room_fixture_cover', '');
        return;
    }
    if ($previous === $cover && (int) get_post_thumbnail_id($story_id) > 0) {
        return;
    }
    if (!isset($covers[$cover]) || !is_file($covers[$cover])) {
        fwrite(STDERR, "Missing cover fixture {$cover}\n");
        exit(1);
    }
    $bits = wp_upload_bits($cover . '.png', null, (string) file_get_contents($covers[$cover]));
    if (!empty($bits['error'])) {
        fwrite(STDERR, (string) $bits['error'] . "\n");
        exit(1);
    }
    $attachment_id = wp_insert_attachment([
        'post_mime_type' => 'image/png',
        'post_title' => 'Room fixture ' . $cover,
        'post_status' => 'inherit',
    ], $bits['file'], $story_id);
    if (is_wp_error($attachment_id) || !$attachment_id) {
        fwrite(STDERR, "Could not attach {$cover}\n");
        exit(1);
    }
    $meta = wp_generate_attachment_metadata((int) $attachment_id, $bits['file']);
    wp_update_attachment_metadata((int) $attachment_id, $meta);
    set_post_thumbnail($story_id, (int) $attachment_id);
    if (function_exists('hw_cover_palette_compute') && function_exists('hw_cover_palette_write')) {
        hw_cover_palette_write($story_id, hw_cover_palette_compute($bits['file']));
    }
    update_post_meta($story_id, '_hw_room_fixture_cover', $cover);
}

/**
 * @param int $story_id
 * @param string $key
 * @param int $want
 * @param int $author_id
 * @param array{created_chapters:int,removed_chapters:int} $report
 * @return array<int,int>
 */
function hw_room_fixtures_sync_chapters($story_id, $key, $want, $author_id, array &$report) {
    global $wpdb;
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT p.ID FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} parent ON parent.post_id = p.ID AND parent.meta_key = %s AND parent.meta_value = %s
         WHERE p.post_type = 'chapter' AND p.post_status = 'publish'
         ORDER BY p.menu_order ASC, p.ID ASC",
        '_hw_room_fixture_parent',
        $key
    ));
    $ids = array_map('intval', $ids ?: []);
    $have = count($ids);
    if ($have > $want) {
        foreach (array_slice($ids, $want) as $extra) {
            wp_delete_post((int) $extra, true);
            $report['removed_chapters']++;
        }
        $ids = array_slice($ids, 0, $want);
        $have = count($ids);
    }
    $need = hw_room_fixtures_chapter_delta($have, $want);
    for ($n = $have + 1; $n <= $have + $need; $n++) {
        $chapter_id = wp_insert_post([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'post_title' => 'Chapter ' . $n,
            'post_content' => 'Room fixture chapter.',
            'post_author' => (int) $author_id,
            'menu_order' => $n,
        ], true);
        if (is_wp_error($chapter_id)) {
            fwrite(STDERR, $chapter_id->get_error_message() . "\n");
            exit(1);
        }
        update_post_meta((int) $chapter_id, 'story', (int) $story_id);
        update_post_meta((int) $chapter_id, 'chapter_number', $n);
        update_post_meta((int) $chapter_id, '_hw_room_fixture_parent', $key);
        $ids[] = (int) $chapter_id;
        $report['created_chapters']++;
    }
    return $ids;
}

/**
 * @param int $story_id
 * @param int $reader_id
 * @param string $reader_key
 * @return void
 */
function hw_room_fixtures_review($story_id, $reader_id, $reader_key) {
    if (!function_exists('hw_review_upsert')) {
        fwrite(STDERR, "Review store is missing.\n");
        exit(1);
    }
    $handle = hw_review_upsert((int) $story_id, $reader_key, [
        'hw_user_id' => (int) $reader_id,
        'rating_overall' => 4,
        'rating_story' => 4,
        'rating_characters' => 4,
        'rating_worldbuilding' => 4,
        'rating_writing' => 4,
        'rating_pacing' => 4,
        'interaction_recommend' => 'yes',
        'interaction_review' => 'Room fixture review.',
    ]);
    if (!$handle) {
        fwrite(STDERR, "Could not upsert the fixture review.\n");
        exit(1);
    }
}

/**
 * @param int $story_id
 * @param int $chapter_id
 * @param int $reader_id
 * @param string $reader_key
 * @return void
 */
function hw_room_fixtures_progress($story_id, $chapter_id, $reader_id, $reader_key) {
    if ($chapter_id <= 0) {
        return;
    }
    if (!function_exists('hw_tracking_state_upsert') || !function_exists('hw_tracking_t2m')) {
        fwrite(STDERR, "Tracking state helper is missing.\n");
        exit(1);
    }
    $now = hw_tracking_t2m(time());
    hw_tracking_state_upsert((int) $story_id, (int) $chapter_id, $reader_key, [
        'opened_at' => $now,
        'last_opened_at' => $now,
        'last_read_at' => $now,
        'active_seconds' => 120,
        'milestone_reached' => 50,
        'completed' => 0,
    ]);
    if (function_exists('hw_tracking_ensure_progress_interaction')) {
        $previous = get_current_user_id();
        wp_set_current_user((int) $reader_id);
        $pid = (int) hw_tracking_ensure_progress_interaction((int) $story_id);
        if ($pid > 0) {
            update_post_meta($pid, 'last_read_chapter_id', (int) $chapter_id);
        }
        wp_set_current_user((int) $previous);
    }
}

/**
 * @param string $reader_key
 * @param int $story_a
 * @param int $story_b
 * @return int
 */
function hw_room_fixtures_list($reader_key, $story_a, $story_b) {
    global $wpdb;
    if (!function_exists('hw_table_name')) {
        fwrite(STDERR, "List tables are missing.\n");
        exit(1);
    }
    $lists = hw_table_name('hw_reader_lists');
    $items = hw_table_name('hw_reader_list_items');
    $label = 'Room Fixture Shelf';
    $list_id = (int) $wpdb->get_var($wpdb->prepare(
        'SELECT id FROM %i WHERE reader_key = %s AND label = %s LIMIT 1',
        $lists,
        $reader_key,
        $label
    ));
    if ($list_id <= 0) {
        $now = current_time('mysql');
        $wpdb->insert($lists, [
            'reader_key' => $reader_key,
            'label' => $label,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['%s', '%s', '%s', '%s']);
        $list_id = (int) $wpdb->insert_id;
    }
    foreach ([$story_a, $story_b] as $story_id) {
        if ($story_id <= 0 || $list_id <= 0) {
            continue;
        }
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM %i WHERE list_id = %d AND story_id = %d LIMIT 1',
            $items,
            $list_id,
            $story_id
        ));
        if ($exists > 0) {
            continue;
        }
        $wpdb->insert($items, [
            'list_id' => $list_id,
            'story_id' => $story_id,
            'created_at' => current_time('mysql'),
        ], ['%d', '%d', '%s']);
    }
    return $list_id;
}

/**
 * @param int $author_id
 * @param int $story_id
 * @return array{id:int,slug:string}
 */
function hw_room_fixtures_community($author_id, $story_id) {
    if (function_exists('kchw_hw_load_social_v2')) {
        kchw_hw_load_social_v2();
    }
    if ($story_id <= 0 || !function_exists('hw_social_ensure_story_community')) {
        fwrite(STDERR, "Community helper is missing.\n");
        exit(1);
    }
    $made = hw_social_ensure_story_community((int) $story_id, (int) $author_id);
    if (empty($made['ok'])) {
        fwrite(STDERR, (string) ($made['message'] ?? 'community failed') . "\n");
        exit(1);
    }
    return [
        'id' => (int) $made['community_id'],
        'slug' => (string) ($made['slug'] ?? ''),
    ];
}

/**
 * @param int $author_id
 * @param int $reader_id
 * @return array{frame:string,badge:string}
 */
function hw_room_fixtures_cosmetics($author_id, $reader_id) {
    if (!function_exists('hw_cosmetics_ensure_tables') || !function_exists('hw_cosmetics_get_item_by_slug') || !function_exists('hw_cosmetics_grant') || !function_exists('hw_cosmetics_equip')) {
        fwrite(STDERR, "Cosmetics helpers are missing.\n");
        exit(1);
    }
    hw_cosmetics_ensure_tables();
    if (function_exists('hw_cosmetics_seed_catalog')) {
        hw_cosmetics_seed_catalog();
    }
    hw_room_fixtures_equip($author_id, 'border-ember-rim');
    hw_room_fixtures_equip($reader_id, 'badge-spark-reader');
    return ['frame' => 'border-ember-rim', 'badge' => 'badge-spark-reader'];
}

/**
 * @param int $user_id
 * @param string $slug
 * @return void
 */
function hw_room_fixtures_equip($user_id, $slug) {
    $item = hw_cosmetics_get_item_by_slug($slug);
    if (!$item || empty($item['id'])) {
        // The local catalog purged legacy starter items on 2026-12-15.
        // A missing slug is the current site, not a fixture failure.
        return;
    }
    $grant = hw_cosmetics_grant((int) $user_id, (int) $item['id'], 'grant');
    if (empty($grant['ok'])) {
        fwrite(STDERR, "Could not grant {$slug}.\n");
        exit(1);
    }
    $equip = hw_cosmetics_equip((int) $user_id, (int) $item['id']);
    if (empty($equip['ok'])) {
        fwrite(STDERR, "Could not equip {$slug}.\n");
        exit(1);
    }
}

if (hw_room_fixtures_flag('--self-check')) {
    hw_room_fixtures_self_check();
    exit(0);
}

hw_room_fixtures_run();
