<?php
/**
 * Weekly Prompt — bootstrap (CPT, tables, cron, config, hub page).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_ARENA_DB_VERSION')) {
    define('HW_ARENA_DB_VERSION', '1.1.0');
}
if (!defined('HW_ARENA_CPT')) {
    define('HW_ARENA_CPT', 'hw_weekly_prompt');
}

require_once __DIR__ . '/HearthWriteArenaData.php';
require_once __DIR__ . '/HearthWriteArenaProgress.php';
require_once __DIR__ . '/HearthWriteArenaRotation.php';

/**
 * Weekly Prompt AJAX (`hw_arena_*`). Loaded on admin-ajax actions and the hub page.
 */
function hw_arena_load_ajax() {
    static $loaded = false;
    if ($loaded || function_exists('hw_arena_ajax_boot')) {
        $loaded = true;
        return;
    }
    require_once __DIR__ . '/HearthWriteArenaAjax.php';
    $loaded = true;
}

/**
 * Shortcodes + enqueue. Loaded on the Weekly Prompt hub (`/writing-arena/`) and pages with the shortcode.
 */
function hw_arena_load_render() {
    hw_arena_load_ajax();
    static $loaded = false;
    if ($loaded || function_exists('hw_arena_shortcode')) {
        $loaded = true;
        return;
    }
    require_once __DIR__ . '/HearthWriteArenaRender.php';
    require_once __DIR__ . '/HearthWriteArenaPanels.php';
    $loaded = true;
}

/**
 * CPT metaboxes, submissions queue, Settings. wp-admin screens only (not AJAX).
 */
function hw_arena_load_admin() {
    static $loaded = false;
    if ($loaded || function_exists('hw_arena_render_prompt_metabox')) {
        $loaded = true;
        return;
    }
    require_once __DIR__ . '/HearthWriteArenaAdmin.php';
    $loaded = true;
}

function hw_arena_request_is_hub() {
    $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    if ($uri === '') {
        return false;
    }
    $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '');
    $path = '/' . trim($path, '/') . '/';
    return (bool) preg_match('#/(writing-arena|weekly-prompt)/#i', $path);
}

function hw_arena_request_is_ajax() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only AJAX action dispatch for lazy module loading; handler verifies nonce.
    $action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';
    return $action !== '' && str_starts_with($action, 'hw_arena_');
}

if (hw_arena_request_is_hub()) {
    hw_arena_load_render();
}
if (hw_arena_request_is_ajax()) {
    hw_arena_load_ajax();
}
$hw_arena_doing_ajax = (defined('DOING_AJAX') && DOING_AJAX)
    || (function_exists('wp_doing_ajax') && wp_doing_ajax());
if (is_admin() && !$hw_arena_doing_ajax) {
    hw_arena_load_admin();
}

add_action('init', static function () {
    if (function_exists('hw_arena_ajax_boot')) {
        return;
    }
    if (hw_arena_request_is_ajax()) {
        hw_arena_load_ajax();
    }
}, 0);

add_action('wp', static function () {
    if (function_exists('hw_arena_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    $content = (string) $post->post_content;
    if (
        has_shortcode($content, 'hearthwrite_writing_arena')
        || has_shortcode($content, 'hearthwrite_weekly_prompt')
    ) {
        hw_arena_load_render();
    }
}, 1);

/**
 * @return array<string,mixed>
 */
function hw_arena_default_config() {
    return [
        'xp_submit' => 40,
        'xp_vote_cast' => 3,
        'xp_votes_received_batch' => 10,
        'votes_received_batch_size' => 5,
        'xp_top10' => 60,
        'xp_top3' => 120,
        'xp_first' => 200,
        'xp_streak_bonus' => 25,
        'min_words' => 50,
        'max_words' => 2500,
        'max_title' => 120,
        'edit_grace_minutes' => 15,
        'vote_while_active_only' => true,
        /** Max applause votes a user may cast per prompt (0 = unlimited). */
        'votes_per_user_per_prompt' => 5,
        /** Must publish an entry before voting. Default off — readers can vote freely. */
        'require_published_to_vote' => false,
        'archive_after_days' => 30,
        /** Length of an auto-started rotation week when the schedule queue is empty. */
        'rotation_duration_days' => 7,
        'homepage_card_ttl' => 180,
        'leaderboard_active_ttl' => 60,
        'leaderboard_alltime_ttl' => 300,
    ];
}

/**
 * Invalidate cached homepage Weekly Prompt card transients.
 */
function hw_arena_bust_home_card_cache() {
    delete_transient('hw_arena_home_card_v5');
    delete_transient('hw_arena_home_card');
}

/**
 * Lazily add linked_story_id and content_warnings columns to hw_prompt_submissions
 * on existing databases without triggering schema drift.
 */
function hw_arena_ensure_submission_columns() {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    if ((string) get_option('hw_arena_sub_cols_v2', '') === '1') {
        return;
    }
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb) || !function_exists('hw_table_name')) {
        return;
    }
    $subs = hw_table_name('hw_prompt_submissions');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $subs)) !== $subs) {
        return;
    }
    $cols = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $subs));
    if (!is_array($cols)) {
        return;
    }
    if (!in_array('linked_story_id', $cols, true)) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("ALTER TABLE {$subs} ADD COLUMN linked_story_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER word_count");
    }
    if (!in_array('content_warnings', $cols, true)) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("ALTER TABLE {$subs} ADD COLUMN content_warnings VARCHAR(255) NOT NULL DEFAULT '' AFTER linked_story_id");
    }
    update_option('hw_arena_sub_cols_v2', '1', false);
}

/**
 * @return array<string,mixed>
 */
function hw_arena_config() {
    $stored = get_option('hw_arena_config', []);
    if (!is_array($stored)) {
        $stored = [];
    }
    return array_merge(hw_arena_default_config(), $stored);
}

function hw_arena_install_tables() {
    $installed = (string) get_option('hw_arena_db_v', '');
    if ($installed === HW_ARENA_DB_VERSION) {
        return;
    }
    if (!function_exists('hw_table_name')) {
        return;
    }

    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();

    $subs = hw_table_name('hw_prompt_submissions');
    $votes = hw_table_name('hw_prompt_votes');
    $events = hw_table_name('hw_prompt_event_log');
    $reports = hw_table_name('hw_prompt_reports');

    dbDelta("CREATE TABLE {$subs} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        prompt_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        title VARCHAR(191) NOT NULL DEFAULT '',
        content LONGTEXT NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'draft',
        vote_count INT UNSIGNED NOT NULL DEFAULT 0,
        points_earned INT UNSIGNED NOT NULL DEFAULT 0,
        featured TINYINT(1) NOT NULL DEFAULT 0,
        word_count INT UNSIGNED NOT NULL DEFAULT 0,
        linked_story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        content_warnings VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        submitted_at DATETIME NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_user_prompt (user_id, prompt_id),
        KEY idx_prompt_status (prompt_id, status),
        KEY idx_prompt_votes (prompt_id, vote_count),
        KEY idx_featured (prompt_id, featured)
    ) {$charset};");

    dbDelta("CREATE TABLE {$votes} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        submission_id BIGINT UNSIGNED NOT NULL,
        prompt_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        vote_value TINYINT NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_submission_user (submission_id, user_id),
        KEY idx_prompt_user (prompt_id, user_id)
    ) {$charset};");

    dbDelta("CREATE TABLE {$events} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        event_key VARCHAR(64) NOT NULL,
        ref_key VARCHAR(128) NOT NULL,
        payload LONGTEXT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_user_event_ref (user_id, event_key, ref_key),
        KEY idx_event (event_key)
    ) {$charset};");

    dbDelta("CREATE TABLE {$reports} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        submission_id BIGINT UNSIGNED NOT NULL,
        prompt_id BIGINT UNSIGNED NOT NULL,
        reporter_user_id BIGINT UNSIGNED NOT NULL,
        reason VARCHAR(255) NOT NULL DEFAULT '',
        status VARCHAR(20) NOT NULL DEFAULT 'open',
        created_at DATETIME NOT NULL,
        resolved_at DATETIME NULL,
        resolved_by BIGINT UNSIGNED NULL,
        PRIMARY KEY (id),
        KEY idx_status (status, created_at),
        KEY idx_submission (submission_id),
        KEY idx_prompt (prompt_id),
        KEY idx_reporter (reporter_user_id)
    ) {$charset};");

    if (version_compare($installed === '' ? '0' : $installed, '1.1.0', '<')) {
        hw_arena_migrate_v11_unique_user_prompt();
    }

    update_option('hw_arena_db_v', HW_ARENA_DB_VERSION, false);
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

/**
 * Deduplicate one-row-per-user-per-prompt then ensure UNIQUE index.
 */
function hw_arena_migrate_v11_unique_user_prompt() {
    global $wpdb;
    if (!function_exists('hw_table_name')) {
        return;
    }
    $subs = hw_table_name('hw_prompt_submissions');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $subs)) !== $subs) {
        return;
    }

    $dupes = $wpdb->get_results(
        $wpdb->prepare(
            'SELECT user_id, prompt_id, COUNT(*) AS c
             FROM %i
             GROUP BY user_id, prompt_id
             HAVING c > 1',
            $subs
        ),
        ARRAY_A
    );
    foreach ((array) $dupes as $row) {
        $uid = (int) ($row['user_id'] ?? 0);
        $pid = (int) ($row['prompt_id'] ?? 0);
        if ($uid <= 0 || $pid <= 0) {
            continue;
        }
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM %i
             WHERE user_id = %d AND prompt_id = %d
             ORDER BY FIELD(status,'published','draft','hidden','submitted'), id DESC",
            $subs,
            $uid,
            $pid
        ));
        if (count($ids) < 2) {
            continue;
        }
        $keep = (int) array_shift($ids);
        foreach ($ids as $drop_id) {
            $drop_id = (int) $drop_id;
            $votes = hw_table_name('hw_prompt_votes');
            $wpdb->delete($votes, ['submission_id' => $drop_id], ['%d']);
            $wpdb->delete($subs, ['id' => $drop_id], ['%d']);
        }
        unset($keep);
    }

    $indexes = $wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i', $subs), ARRAY_A);
    $has_unique = false;
    $has_old_key = false;
    foreach ((array) $indexes as $idx) {
        $name = (string) ($idx['Key_name'] ?? '');
        if ($name === 'uniq_user_prompt') {
            $has_unique = true;
        }
        if ($name === 'idx_user_prompt') {
            $has_old_key = true;
        }
    }
    if ($has_old_key && !$has_unique) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("ALTER TABLE {$subs} DROP INDEX idx_user_prompt");
    }
    if (!$has_unique) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("ALTER TABLE {$subs} ADD UNIQUE KEY uniq_user_prompt (user_id, prompt_id)");
    }
}

function hw_arena_register_cpt() {
    register_post_type(HW_ARENA_CPT, [
        'labels' => [
            'name' => __('Weekly Prompts', 'default'),
            'singular_name' => __('Weekly Prompt', 'default'),
            'add_new_item' => __('Add Weekly Prompt', 'default'),
            'edit_item' => __('Edit Weekly Prompt', 'default'),
            'menu_name' => __('Weekly Prompts', 'default'),
        ],
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => true,
        'menu_icon' => 'dashicons-edit-page',
        'menu_position' => 26,
        'supports' => ['title', 'editor', 'excerpt', 'thumbnail'],
        'capability_type' => 'post',
        'capabilities' => [
            'edit_post' => 'edit_others_posts',
            'read_post' => 'edit_others_posts',
            'delete_post' => 'edit_others_posts',
            'edit_posts' => 'edit_others_posts',
            'edit_others_posts' => 'edit_others_posts',
            'publish_posts' => 'edit_others_posts',
            'read_private_posts' => 'edit_others_posts',
            'delete_posts' => 'edit_others_posts',
            'delete_others_posts' => 'edit_others_posts',
            'create_posts' => 'edit_others_posts',
        ],
        'map_meta_cap' => false,
    ]);
}
add_action('init', 'hw_arena_register_cpt', 5);

/**
 * Ensure Weekly Prompt hub page with shortcode exists (legacy slug `/writing-arena/`).
 */
function hw_arena_ensure_page() {
    $legacy_titles = ['Writing Arena', 'Weekly Prompts', 'Weekly Prompt', ''];
    $page_id = (int) get_option('hw_arena_page_id', 0);
    if ($page_id > 0 && get_post_status($page_id) === 'publish') {
        $t = get_the_title($page_id);
        if (in_array($t, $legacy_titles, true) && $t !== 'Weekly Prompt') {
            wp_update_post([
                'ID' => $page_id,
                'post_title' => 'Weekly Prompt',
            ]);
        }
        return $page_id;
    }
    $existing = get_page_by_path('writing-arena');
    if ($existing instanceof WP_Post) {
        update_option('hw_arena_page_id', (int) $existing->ID, false);
        $updates = [];
        if (!has_shortcode((string) $existing->post_content, 'hearthwrite_writing_arena')
            && !has_shortcode((string) $existing->post_content, 'hearthwrite_weekly_prompt')) {
            $updates['post_content'] = '[hearthwrite_writing_arena]';
        }
        if (in_array($existing->post_title, $legacy_titles, true) && $existing->post_title !== 'Weekly Prompt') {
            $updates['post_title'] = 'Weekly Prompt';
        }
        if ($updates) {
            $updates['ID'] = (int) $existing->ID;
            wp_update_post($updates);
        }
        return (int) $existing->ID;
    }
    $id = wp_insert_post([
        'post_title' => 'Weekly Prompt',
        'post_name' => 'writing-arena',
        'post_status' => 'publish',
        'post_type' => 'page',
        'post_content' => '[hearthwrite_writing_arena]',
    ], true);
    if (!is_wp_error($id) && $id > 0) {
        update_option('hw_arena_page_id', (int) $id, false);
        return (int) $id;
    }
    return 0;
}
add_action('init', 'hw_arena_ensure_page', 30);

function hw_arena_url($path = '') {
    $base = home_url('/writing-arena/');
    $path = ltrim((string) $path, '/');
    if ($path === '') {
        return $base;
    }
    return add_query_arg([], trailingslashit($base) . $path);
}

/**
 * Deep link to a published Weekly Prompt entry.
 */
function hw_arena_entry_url($submission_id) {
    $submission_id = (int) $submission_id;
    if ($submission_id <= 0) {
        return hw_arena_url();
    }
    return add_query_arg(
        [
            'hw_arena_view' => 'entry',
            'hw_arena_entry' => $submission_id,
        ],
        hw_arena_url()
    );
}

/**
 * Archive week detail (closed/featured responses for one prompt).
 */
function hw_arena_prompt_archive_url($prompt_id) {
    $prompt_id = (int) $prompt_id;
    if ($prompt_id <= 0) {
        return add_query_arg('hw_arena_view', 'archive', hw_arena_url());
    }
    return add_query_arg(
        [
            'hw_arena_view' => 'archive',
            'hw_arena_prompt' => $prompt_id,
        ],
        hw_arena_url()
    );
}

function hw_arena_register_cron() {
    if (!wp_next_scheduled('hw_arena_hourly_tick')) {
        wp_schedule_event(time() + 120, 'hourly', 'hw_arena_hourly_tick');
    }
}
add_action('init', 'hw_arena_register_cron', 20);

add_action('hw_arena_hourly_tick', 'hw_arena_cron_tick');

/**
 * Activate due prompts, close expired, archive aged closed, then auto-start
 * the next rotation week when the schedule queue is empty.
 */
function hw_arena_cron_tick() {
    if (!function_exists('hw_arena_get_prompt_meta')) {
        return;
    }
    $now = current_time('timestamp');
    $now_mysql = current_time('mysql');

    // Activate scheduled prompts whose start has passed (and end is still ahead).
    $scheduled = get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => 20,
        'meta_query' => [
            [
                'key' => 'hw_prompt_status',
                'value' => 'scheduled',
            ],
        ],
        'meta_key' => 'hw_prompt_starts_at',
        'orderby' => 'meta_value',
        'meta_type' => 'DATETIME',
        'order' => 'ASC',
        'fields' => 'ids',
    ]);
    foreach ($scheduled as $pid) {
        $pid = (int) $pid;
        $starts = (string) get_post_meta($pid, 'hw_prompt_starts_at', true);
        $ends = (string) get_post_meta($pid, 'hw_prompt_ends_at', true);
        if ($starts === '') {
            continue;
        }
        $start_ts = strtotime($starts);
        if (!$start_ts || $start_ts > $now) {
            continue;
        }
        // Do not activate a prompt that already expired — close/archive instead.
        if ($ends !== '') {
            $end_ts = strtotime($ends);
            if ($end_ts && $end_ts <= $now) {
                update_post_meta($pid, 'hw_prompt_status', 'closed');
                update_post_meta($pid, 'hw_prompt_closed_at', $now_mysql);
                continue;
            }
        }
        hw_arena_activate_prompt($pid);
    }

    // Close active prompts past end.
    $active = get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => 5,
        'meta_key' => 'hw_prompt_status',
        'meta_value' => 'active',
        'fields' => 'ids',
    ]);
    foreach ($active as $pid) {
        $pid = (int) $pid;
        $ends = (string) get_post_meta($pid, 'hw_prompt_ends_at', true);
        if ($ends === '') {
            continue;
        }
        $ts = strtotime($ends);
        if ($ts && $ts <= $now) {
            hw_arena_close_prompt($pid);
        }
    }

    // Archive closed prompts older than N days (from closed_at).
    $cfg = hw_arena_config();
    $days = max(7, (int) ($cfg['archive_after_days'] ?? 30));
    $closed = get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => 50,
        'meta_key' => 'hw_prompt_status',
        'meta_value' => 'closed',
        'fields' => 'ids',
    ]);
    foreach ($closed as $pid) {
        $pid = (int) $pid;
        $closed_at = (string) get_post_meta($pid, 'hw_prompt_closed_at', true);
        if ($closed_at === '') {
            continue;
        }
        $ts = strtotime($closed_at);
        if ($ts && ($now - $ts) >= $days * DAY_IN_SECONDS) {
            update_post_meta($pid, 'hw_prompt_status', 'archived');
            update_post_meta($pid, 'hw_prompt_archived_at', $now_mysql);
        }
    }

    // Queue empty and nothing live → start the next rotation week.
    hw_arena_ensure_active_prompt();

    // Remind authors with saved drafts when an active prompt closes within 24h.
    if (function_exists('hw_arena_send_draft_deadline_nudges')) {
        hw_arena_send_draft_deadline_nudges($now);
    }
}

/**
 * Activate a prompt; closes any other currently active prompt first.
 */
function hw_arena_activate_prompt($prompt_id) {
    $prompt_id = (int) $prompt_id;
    if ($prompt_id <= 0 || get_post_type($prompt_id) !== HW_ARENA_CPT) {
        return false;
    }
    $others = get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => 10,
        'meta_key' => 'hw_prompt_status',
        'meta_value' => 'active',
        'fields' => 'ids',
        'post__not_in' => [$prompt_id],
    ]);
    foreach ($others as $oid) {
        hw_arena_close_prompt((int) $oid);
    }
    update_post_meta($prompt_id, 'hw_prompt_status', 'active');
    if (!(string) get_post_meta($prompt_id, 'hw_prompt_starts_at', true)) {
        update_post_meta($prompt_id, 'hw_prompt_starts_at', current_time('mysql'));
    }
    hw_arena_bust_home_card_cache();
    do_action('hw_arena_prompt_activated', $prompt_id);
    if (function_exists('hw_arena_notify_prompt_live')) {
        hw_arena_notify_prompt_live($prompt_id);
    }
    return true;
}

/**
 * Close prompt, freeze voting, snapshot leaderboard, run placement awards.
 */
function hw_arena_close_prompt($prompt_id) {
    $prompt_id = (int) $prompt_id;
    if ($prompt_id <= 0 || get_post_type($prompt_id) !== HW_ARENA_CPT) {
        return false;
    }
    $status = (string) get_post_meta($prompt_id, 'hw_prompt_status', true);
    if ($status === 'closed' || $status === 'archived') {
        return true;
    }
    update_post_meta($prompt_id, 'hw_prompt_status', 'closed');
    update_post_meta($prompt_id, 'hw_prompt_closed_at', current_time('mysql'));

    $lb = function_exists('hw_arena_build_leaderboard')
        ? hw_arena_build_leaderboard($prompt_id, 50)
        : [];
    update_post_meta($prompt_id, 'hw_prompt_leaderboard_json', wp_json_encode($lb));
    delete_transient('hw_arena_lb_' . $prompt_id);
    hw_arena_bust_home_card_cache();

    if (function_exists('hw_arena_progress_on_prompt_close')) {
        hw_arena_progress_on_prompt_close($prompt_id, $lb);
    }
    do_action('hw_arena_prompt_closed', $prompt_id, $lb);
    return true;
}

function hw_arena_is_page() {
    if (is_page('writing-arena')) {
        return true;
    }
    $page_id = (int) get_option('hw_arena_page_id', 0);
    return $page_id > 0 && is_page($page_id);
}

add_filter('body_class', static function ($classes) {
    if (hw_arena_is_page()) {
        $classes[] = 'hw-arena-page';
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

add_action('wp_enqueue_scripts', static function () {
    if (!hw_arena_is_page()) {
        return;
    }
    hw_arena_load_render();
    if (function_exists('hw_arena_enqueue_assets')) {
        hw_arena_enqueue_assets();
    }
}, 20);

// Homepage + nav filters.
add_filter('hw_home_weekly_prompt_url', static function ($url) {
    if (is_string($url) && $url !== '') {
        return $url;
    }
    return hw_arena_url();
});

add_filter('hw_home_weekly_prompt_participants', static function ($n) {
    $card = function_exists('hw_arena_get_homepage_card') ? hw_arena_get_homepage_card() : null;
    if (is_array($card) && isset($card['participants'])) {
        return max(0, (int) $card['participants']);
    }
    return $n;
});

/**
 * Badge pill for stories born from a Weekly Prompt entry (globally available).
 *
 * @param int $story_id
 * @return string
 */
function hw_arena_born_from_prompt_badge_html($story_id): string {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return '';
    }
    $prompt_id = (int) get_post_meta($story_id, 'hw_born_from_prompt_id', true);
    $sub_id = (int) get_post_meta($story_id, 'hw_born_from_submission_id', true);
    if ($prompt_id <= 0 && $sub_id <= 0) {
        return '';
    }
    $num = (int) get_post_meta($story_id, 'hw_born_from_prompt_number', true);
    if ($num <= 0 && $prompt_id > 0 && function_exists('hw_arena_prompt_number')) {
        $num = hw_arena_prompt_number($prompt_id);
    }
    $label = $num > 0
        ? sprintf(__('Born from Weekly Prompt #%d', 'default'), $num)
        : __('Born from Weekly Prompt', 'default');
    $url = $sub_id > 0
        ? hw_arena_entry_url($sub_id)
        : ($prompt_id > 0 ? hw_arena_prompt_archive_url($prompt_id) : hw_arena_url());
    return '<a class="wp2-pill wp2-born-badge" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
}
