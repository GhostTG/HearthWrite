<?php
/**
 * Platform suggestions — feature feedback board (Royal Road–style).
 * Reuses hw_community_topics with scope_type=platform, scope_id=0.
 *
 * Shortcode: [hearthwrite_suggestions]
 * Route: /suggestions/
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_SUGGESTIONS_SCOPE_TYPE')) {
    define('HW_SUGGESTIONS_SCOPE_TYPE', 'platform');
}

if (!defined('HW_SUGGESTIONS_META_DB_VERSION')) {
    define('HW_SUGGESTIONS_META_DB_VERSION', '1.0.0');
}

if (!function_exists('hw_suggestions_can_manage')) {
    /**
     * Staff capability gate for roadmap status, official response, and merges.
     * Matches HearthWriteAjaxRegistry.php (`cap:edit_others_posts`).
     *
     * @param int $user_id Optional user ID (defaults to current user).
     * @return bool
     */
    function hw_suggestions_can_manage($user_id = 0) {
        $user_id = absint($user_id);
        if ($user_id > 0) {
            return user_can($user_id, 'edit_others_posts');
        }
        return current_user_can('edit_others_posts');
    }
}

if (!function_exists('hw_suggestions_roadmap_statuses')) {
    /**
     * Public roadmap tabs / badges. Empty storage means under review.
     *
     * @return array<string,string>
     */
    function hw_suggestions_roadmap_statuses() {
        return [
            'under_review' => __('Under review', 'default'),
            'planned' => __('Planned', 'default'),
            'in_progress' => __('In progress', 'default'),
            'shipped' => __('Shipped', 'default'),
            'declined' => __('Declined', 'default'),
            'merged' => __('Merged', 'default'),
        ];
    }
}

if (!function_exists('hw_suggestions_normalize_roadmap_status')) {
    /**
     * Normalize a raw roadmap status slug. Returns '' when unrecognized and $fallback is false.
     *
     * @param mixed $raw
     * @param bool  $fallback_to_default
     * @return string
     */
    function hw_suggestions_normalize_roadmap_status($raw, $fallback_to_default = true) {
        $slug = sanitize_key((string) $raw);
        if ($slug === '' || $slug === 'open') {
            return 'under_review';
        }
        $statuses = hw_suggestions_roadmap_statuses();
        if (isset($statuses[$slug])) {
            return $slug;
        }
        return $fallback_to_default ? 'under_review' : '';
    }
}

if (!function_exists('hw_suggestions_notifiable_statuses')) {
    /**
     * Roadmap milestones that trigger submitter + upvoter notifications.
     *
     * @return list<string>
     */
    function hw_suggestions_notifiable_statuses() {
        return ['planned', 'in_progress', 'shipped'];
    }
}

if (!function_exists('hw_suggestions_should_notify_status')) {
    /**
     * Pure idempotency check: notify only on first transition into planned, in_progress, or shipped.
     *
     * @param string $new_status
     * @param string $prev_status
     * @param string $notified_csv Comma-separated statuses already notified.
     * @return bool
     */
    function hw_suggestions_should_notify_status($new_status, $prev_status, $notified_csv = '') {
        $new_norm = hw_suggestions_normalize_roadmap_status($new_status, false);
        $prev_norm = hw_suggestions_normalize_roadmap_status($prev_status, true);
        if ($new_norm === '' || !in_array($new_norm, hw_suggestions_notifiable_statuses(), true)) {
            return false;
        }
        if ($new_norm === $prev_norm) {
            return false;
        }
        $already = array_filter(array_map('trim', explode(',', (string) $notified_csv)));
        return !in_array($new_norm, $already, true);
    }
}

if (!function_exists('hw_suggestions_append_notified_status')) {
    /**
     * Append a status to the comma-separated notified list without duplicates.
     *
     * @param string $notified_csv
     * @param string $status
     * @return string
     */
    function hw_suggestions_append_notified_status($notified_csv, $status) {
        $status = sanitize_key((string) $status);
        $parts = array_values(array_filter(array_map('sanitize_key', explode(',', (string) $notified_csv))));
        if ($status !== '' && !in_array($status, $parts, true)) {
            $parts[] = $status;
        }
        return implode(',', $parts);
    }
}

if (!function_exists('hw_suggestions_meta_table')) {
    function hw_suggestions_meta_table() {
        global $wpdb;
        return $wpdb->prefix . 'hw_suggestion_meta';
    }
}

if (!function_exists('hw_suggestions_meta_table_exists')) {
    function hw_suggestions_meta_table_exists($reset = false) {
        static $exists = null;
        if ($reset) {
            $exists = null;
            return false;
        }
        if ($exists !== null) {
            return $exists;
        }
        global $wpdb;
        $t = hw_suggestions_meta_table();
        $exists = function_exists('hw_table_exists')
            ? (bool) hw_table_exists($t)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t);
        return $exists;
    }
}

if (!function_exists('hw_suggestions_ensure_meta_table')) {
    /**
     * Lazily create hw_suggestion_meta table and backfill legacy option statuses once.
     *
     * @return bool
     */
    function hw_suggestions_ensure_meta_table() {
        if (get_option('hw_suggestions_meta_db_v') === HW_SUGGESTIONS_META_DB_VERSION && hw_suggestions_meta_table_exists()) {
            return true;
        }
        global $wpdb;
        $t = hw_suggestions_meta_table();
        $charset = $wpdb->get_charset_collate();
        // Lazy idempotent DDL for standalone installs before migration registration.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
        $wpdb->query("CREATE TABLE IF NOT EXISTS `{$t}` (
            topic_id BIGINT UNSIGNED NOT NULL,
            roadmap_status VARCHAR(24) NOT NULL DEFAULT 'under_review',
            staff_note TEXT NULL,
            staff_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            staff_updated_at DATETIME NULL,
            merged_into_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            notified_statuses VARCHAR(255) NOT NULL DEFAULT '',
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (topic_id),
            KEY idx_roadmap_status (roadmap_status),
            KEY idx_merged_into (merged_into_id)
        ) {$charset}");
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange

        hw_suggestions_meta_table_exists(true);
        if (!hw_suggestions_meta_table_exists()) {
            return false;
        }

        // One-time backfill from legacy wp_options map (never overwrites existing rows).
        $legacy = get_option('hw_suggestion_roadmap_status', []);
        if (is_array($legacy) && !empty($legacy)) {
            $now = current_time('mysql');
            foreach ($legacy as $tid => $raw_status) {
                $tid = absint($tid);
                $status = hw_suggestions_normalize_roadmap_status($raw_status, false);
                if ($tid <= 0 || $status === '' || $status === 'under_review') {
                    continue;
                }
                $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO %i (topic_id, roadmap_status, staff_note, staff_user_id, staff_updated_at, merged_into_id, notified_statuses, updated_at)
                     VALUES (%d, %s, '', 0, NULL, 0, '', %s)",
                    $t,
                    $tid,
                    $status,
                    $now
                ));
            }
        }

        update_option('hw_suggestions_meta_db_v', HW_SUGGESTIONS_META_DB_VERSION, false);
        return true;
    }
}

if (!function_exists('hw_suggestions_default_meta')) {
    /**
     * @param int $topic_id
     * @return array{topic_id:int,roadmap_status:string,staff_note:string,staff_user_id:int,staff_author_name:string,staff_updated_at:string,merged_into_id:int,notified_statuses:string}
     */
    function hw_suggestions_default_meta($topic_id = 0) {
        return [
            'topic_id' => absint($topic_id),
            'roadmap_status' => 'under_review',
            'staff_note' => '',
            'staff_user_id' => 0,
            'staff_author_name' => '',
            'staff_updated_at' => '',
            'merged_into_id' => 0,
            'notified_statuses' => '',
        ];
    }
}

if (!function_exists('hw_suggestions_get_meta_batch')) {
    /**
     * Batch-load roadmap status, staff response note, and merge metadata for topic IDs.
     *
     * @param list<int> $topic_ids
     * @return array<int, array<string,mixed>>
     */
    function hw_suggestions_get_meta_batch(array $topic_ids) {
        $ids = array_values(array_unique(array_filter(array_map('absint', $topic_ids))));
        if (!$ids) {
            return [];
        }
        $legacy = get_option('hw_suggestion_roadmap_status', []);
        if (!is_array($legacy)) {
            $legacy = [];
        }
        $out = [];
        foreach ($ids as $tid) {
            $meta = hw_suggestions_default_meta($tid);
            if (isset($legacy[$tid])) {
                $meta['roadmap_status'] = hw_suggestions_normalize_roadmap_status($legacy[$tid], true);
            }
            $out[$tid] = $meta;
        }
        if (hw_suggestions_meta_table_exists()) {
            global $wpdb;
            $t = hw_suggestions_meta_table();
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $params = array_merge([$t], $ids);
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN placeholder list strictly integer bound.
            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE topic_id IN ({$placeholders})", ...$params), ARRAY_A);
            foreach ($rows ?: [] as $row) {
                $tid = absint($row['topic_id'] ?? 0);
                if ($tid <= 0 || !isset($out[$tid])) {
                    continue;
                }
                $staff_uid = absint($row['staff_user_id'] ?? 0);
                $staff_name = $staff_uid > 0 ? (string) get_the_author_meta('display_name', $staff_uid) : '';
                $out[$tid] = [
                    'topic_id' => $tid,
                    'roadmap_status' => hw_suggestions_normalize_roadmap_status($row['roadmap_status'] ?? '', true),
                    'staff_note' => (string) ($row['staff_note'] ?? ''),
                    'staff_user_id' => $staff_uid,
                    'staff_author_name' => $staff_name,
                    'staff_updated_at' => (string) ($row['staff_updated_at'] ?? ''),
                    'merged_into_id' => absint($row['merged_into_id'] ?? 0),
                    'notified_statuses' => (string) ($row['notified_statuses'] ?? ''),
                ];
            }
        }
        return $out;
    }
}

if (!function_exists('hw_suggestions_get_meta')) {
    /**
     * @param int $topic_id
     * @return array<string,mixed>
     */
    function hw_suggestions_get_meta($topic_id) {
        $topic_id = absint($topic_id);
        if ($topic_id <= 0) {
            return hw_suggestions_default_meta(0);
        }
        $batch = hw_suggestions_get_meta_batch([$topic_id]);
        return $batch[$topic_id] ?? hw_suggestions_default_meta($topic_id);
    }
}

if (!function_exists('hw_suggestions_get_roadmap_status')) {
    function hw_suggestions_get_roadmap_status($topic_id) {
        $meta = hw_suggestions_get_meta($topic_id);
        return (string) ($meta['roadmap_status'] ?? 'under_review');
    }
}

if (!function_exists('hw_suggestions_get_staff_note')) {
    function hw_suggestions_get_staff_note($topic_id) {
        $meta = hw_suggestions_get_meta($topic_id);
        return (string) ($meta['staff_note'] ?? '');
    }
}

if (!function_exists('hw_suggestions_get_merged_into')) {
    function hw_suggestions_get_merged_into($topic_id) {
        $meta = hw_suggestions_get_meta($topic_id);
        return absint($meta['merged_into_id'] ?? 0);
    }
}

if (!function_exists('hw_suggestions_set_roadmap_status')) {
    /**
     * Persist roadmap status, official staff response note, and optional merge target.
     *
     * @param int         $topic_id
     * @param string      $status
     * @param string|null $staff_note Null preserves existing note; string updates/clears it.
     * @param array<string,mixed> $opts Optional: merged_into_id (int), skip_notify (bool), bypass_cap (bool), staff_user_id (int).
     * @return bool
     */
    function hw_suggestions_set_roadmap_status($topic_id, $status, $staff_note = null, array $opts = []) {
        if (empty($opts['bypass_cap']) && !hw_suggestions_can_manage()) {
            return false;
        }
        $topic_id = absint($topic_id);
        if ($topic_id <= 0) {
            return false;
        }
        $raw_status = sanitize_key((string) $status);
        if ($raw_status === '' || $raw_status === 'open') {
            $norm_status = 'under_review';
        } else {
            $norm_status = hw_suggestions_normalize_roadmap_status($raw_status, false);
            if ($norm_status === '') {
                return false;
            }
        }

        $prev = hw_suggestions_get_meta($topic_id);
        $prev_status = (string) ($prev['roadmap_status'] ?? 'under_review');
        $prev_note = (string) ($prev['staff_note'] ?? '');
        $prev_notified = (string) ($prev['notified_statuses'] ?? '');
        $prev_merged = absint($prev['merged_into_id'] ?? 0);

        $next_note = $staff_note !== null
            ? substr(trim(sanitize_textarea_field((string) $staff_note)), 0, 2000)
            : $prev_note;
        if (array_key_exists('merged_into_id', $opts)) {
            $merged_into_id = absint($opts['merged_into_id']);
        } elseif ($norm_status !== 'merged') {
            $merged_into_id = 0;
        } else {
            $merged_into_id = $prev_merged;
        }

        $should_notify = empty($opts['skip_notify'])
            && hw_suggestions_should_notify_status($norm_status, $prev_status, $prev_notified);
        $next_notified = $should_notify
            ? hw_suggestions_append_notified_status($prev_notified, $norm_status)
            : $prev_notified;

        $staff_uid = isset($opts['staff_user_id']) ? absint($opts['staff_user_id']) : get_current_user_id();
        $now = current_time('mysql');
        $staff_updated_at = ($staff_note !== null || $norm_status !== $prev_status)
            ? $now
            : ((string) ($prev['staff_updated_at'] ?? '') ?: $now);

        if (hw_suggestions_ensure_meta_table()) {
            global $wpdb;
            $t = hw_suggestions_meta_table();
            $wpdb->query($wpdb->prepare(
                "INSERT INTO %i (topic_id, roadmap_status, staff_note, staff_user_id, staff_updated_at, merged_into_id, notified_statuses, updated_at)
                 VALUES (%d, %s, %s, %d, %s, %d, %s, %s)
                 ON DUPLICATE KEY UPDATE
                    roadmap_status = VALUES(roadmap_status),
                    staff_note = VALUES(staff_note),
                    staff_user_id = VALUES(staff_user_id),
                    staff_updated_at = VALUES(staff_updated_at),
                    merged_into_id = VALUES(merged_into_id),
                    notified_statuses = VALUES(notified_statuses),
                    updated_at = VALUES(updated_at)",
                $t,
                $topic_id,
                $norm_status,
                $next_note,
                $staff_uid,
                $staff_updated_at,
                $merged_into_id,
                $next_notified,
                $now
            ));
        }

        // Keep legacy wp_options map synchronized for any legacy readers.
        $map = get_option('hw_suggestion_roadmap_status', []);
        if (!is_array($map)) {
            $map = [];
        }
        if ($norm_status === 'under_review') {
            unset($map[$topic_id]);
        } else {
            $map[$topic_id] = $norm_status;
        }
        update_option('hw_suggestion_roadmap_status', $map, false);

        if ($norm_status === 'shipped' || $prev_status === 'shipped') {
            delete_transient('hw_changelog_latest_ts');
        }

        if ($should_notify && function_exists('hw_suggestions_notify_status_change')) {
            hw_suggestions_notify_status_change($topic_id, $norm_status, $next_note);
        }

        do_action('hw_suggestions_status_updated', $topic_id, $norm_status, $prev_status, $next_note);
        return true;
    }
}

if (!function_exists('hw_suggestions_category_catalog')) {
    /**
     * Primary composer / filter categories (mockup-aligned).
     *
     * @return array<string,string>
     */
    function hw_suggestions_category_catalog() {
        return [
            'bug' => __('Bug', 'default'),
            'feature' => __('Feature request', 'default'),
            'performance' => __('Site performance', 'default'),
            'moderation' => __('Moderation', 'default'),
        ];
    }
}

if (!function_exists('hw_suggestions_category_label')) {
    function hw_suggestions_category_label($slug) {
        $slug = sanitize_key((string) $slug);
        $catalog = hw_suggestions_category_catalog();
        if (isset($catalog[$slug])) {
            return $catalog[$slug];
        }
        $legacy = [
            'ui' => __('UI / UX', 'default'),
            'discovery' => __('Discovery', 'default'),
            'general' => __('General', 'default'),
        ];
        return $legacy[$slug] ?? ($slug !== '' ? $slug : __('General', 'default'));
    }
}

if (!function_exists('hw_suggestions_sanitize_category')) {
    function hw_suggestions_sanitize_category($raw) {
        $slug = sanitize_key((string) $raw);
        $catalog = hw_suggestions_category_catalog();
        if (isset($catalog[$slug])) {
            return $slug;
        }
        // Preserve legacy tags already stored on topics.
        $legacy = ['ui', 'discovery', 'general'];
        return in_array($slug, $legacy, true) ? $slug : '';
    }
}

if (!function_exists('hw_suggestions_relative_time')) {
    function hw_suggestions_relative_time($mysql_datetime) {
        $ts = strtotime((string) $mysql_datetime);
        if (!$ts) {
            return '';
        }
        return sprintf(
            /* translators: %s: relative time (e.g. "4 days") */
            __('%s ago', 'default'),
            human_time_diff($ts, current_time('timestamp'))
        );
    }
}

if (!function_exists('hw_suggestions_home_url')) {
    function hw_suggestions_home_url(array $query = []) {
        $base = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('suggestions', '/suggestions/')
            : home_url('/suggestions/');
        return empty($query) ? $base : add_query_arg($query, $base);
    }
}

if (!function_exists('hw_suggestions_topic_url')) {
    function hw_suggestions_topic_url($topic_id) {
        return add_query_arg('hw_topic', absint($topic_id), hw_suggestions_home_url());
    }
}

if (!function_exists('hw_suggestions_is_page')) {
    function hw_suggestions_is_page() {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        if (is_admin() || !is_singular('page')) {
            $cached = false;
            return $cached;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            $cached = false;
            return $cached;
        }
        $cached = ($post->post_name === 'suggestions')
            || has_shortcode((string) $post->post_content, 'hearthwrite_suggestions');
        return $cached;
    }
}

if (!function_exists('hw_suggestions_enqueue_assets')) {
    function hw_suggestions_enqueue_assets() {
        if (function_exists('hw_community_enqueue_assets')) {
            hw_community_enqueue_assets();
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = trailingslashit($dir) . 'CSS/HearthWriteSuggestions.css';
        if (is_readable($css)) {
            $deps = ['hw-community', 'kchw-hw-frontend-tokens'];
            if (!wp_style_is('kchw-hw-frontend-tokens', 'registered') && !wp_style_is('kchw-hw-frontend-tokens', 'enqueued')) {
                $fe = trailingslashit($dir) . 'CSS/HearthWriteFrontendTokens.css';
                if (is_readable($fe)) {
                    wp_enqueue_style(
                        'kchw-hw-frontend-tokens',
                        trailingslashit($uri) . 'CSS/HearthWriteFrontendTokens.css',
                        [],
                        (string) filemtime($fe)
                    );
                } else {
                    $deps = ['hw-community'];
                }
            }
            wp_enqueue_style(
                'hw-suggestions',
                trailingslashit($uri) . 'CSS/HearthWriteSuggestions.css',
                $deps,
                (string) filemtime($css)
            );
        }
        if (function_exists('hw_community_enqueue_board_script')) {
            hw_community_enqueue_board_script();
        }
        $js = trailingslashit($dir) . 'JS/HearthWriteSuggestions.js';
        if (is_readable($js)) {
            wp_enqueue_script(
                'hw-suggestions',
                trailingslashit($uri) . 'JS/HearthWriteSuggestions.js',
                [],
                (string) filemtime($js),
                true
            );
            wp_localize_script('hw-suggestions', 'HWSuggestionsLabels', [
                'filters' => __('Filters', 'default'),
                'done' => __('Done', 'default'),
                'restUrl' => esc_url_raw(rest_url('hw/v1/suggestions')),
                'restNonce' => wp_create_nonce('wp_rest'),
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_story_nonce'),
                'canManage' => hw_suggestions_can_manage(),
                'roadmapStatuses' => hw_suggestions_roadmap_statuses(),
                'i18n' => [
                    'similarHeading' => __('Similar existing suggestions — upvote instead of duplicating:', 'default'),
                    'votes' => __('votes', 'default'),
                    'submittedBy' => __('Submitted by', 'default'),
                    'staffResponse' => __('Official response', 'default'),
                    'mergedInto' => __('Merged into #%d', 'default'),
                    'staffControls' => __('Staff status', 'default'),
                    'saveStatus' => __('Save status', 'default'),
                    'statusSaved' => __('Roadmap status updated.', 'default'),
                    'statusFailed' => __('Could not update status.', 'default'),
                    'mergeLabel' => __('Merge into #ID', 'default'),
                    'mergeAction' => __('Merge', 'default'),
                    'mergeConfirm' => __('Merge suggestion #%1$d into #%2$d? Unique upvotes will transfer to #%2$d.', 'default'),
                    'mergeSuccess' => __('Merged into #%d.', 'default'),
                    'mergeFailed' => __('Could not merge suggestions.', 'default'),
                    'prevPage' => __('Previous', 'default'),
                    'nextPage' => __('Next', 'default'),
                    'pageOf' => __('Page %1$d of %2$d', 'default'),
                    'showingCount' => __('%d suggestions', 'default'),
                    'loading' => __('Loading suggestions…', 'default'),
                    'loadError' => __('Could not load suggestions. Please try again.', 'default'),
                    'upvote' => __('Upvote', 'default'),
                    'downvote' => __('Downvote', 'default'),
                    'discussion' => __('Discussion', 'default'),
                ],
            ]);
        }
    }
}
add_action('wp_enqueue_scripts', static function () {
    if (hw_suggestions_is_page()) {
        hw_suggestions_enqueue_assets();
    }
}, 41);

if (!function_exists('hw_suggestions_body_class')) {
    function hw_suggestions_body_class($classes) {
        if (hw_suggestions_is_page()) {
            $classes[] = 'hw-suggestions-page';
        }
        return $classes;
    }
}
add_filter('body_class', 'hw_suggestions_body_class');

if (!function_exists('hw_suggestions_ensure_page')) {
    function hw_suggestions_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_suggestions_page_id', 0);
        if ($stored_id > 0 && get_post_status($stored_id)) {
            return;
        }
        $existing = get_page_by_path('suggestions', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_suggestions')) {
                wp_update_post([
                    'ID' => $existing->ID,
                    'post_content' => '[hearthwrite_suggestions]',
                ]);
            }
            update_option('hw_suggestions_page_id', $existing->ID, false);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => __('Suggestions', 'default'),
            'post_name' => 'suggestions',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_suggestions]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_suggestions_page_id', (int) $page_id, false);
        }
    }
}
add_action('init', 'hw_suggestions_ensure_page', 14);

if (!function_exists('hw_suggestions_shortcode')) {
    function hw_suggestions_shortcode() {
        hw_suggestions_enqueue_assets();
        if (function_exists('hw_community_load_php_render')) {
            hw_community_load_php_render();
        }
        if (!function_exists('hw_community_render_topics_panel')) {
            return '';
        }
        return hw_community_render_topics_panel(HW_SUGGESTIONS_SCOPE_TYPE, 0, [
            'variant' => 'platform',
        ]);
    }
}
add_shortcode('hearthwrite_suggestions', 'hw_suggestions_shortcode');

add_filter('hw_ajax_action_registry', static function ($registry) {
    if (!is_array($registry)) {
        return $registry;
    }
    if (!isset($registry['hw_suggestions_merge'])) {
        $registry['hw_suggestions_merge'] = [
            'mutating' => true,
            'auth' => 'cap:edit_others_posts',
            'nonce' => 'hw_story_nonce',
            'limit' => 20,
            'window' => 60,
        ];
    }
    return $registry;
});

add_action('wp_ajax_hw_suggestions_set_roadmap_status', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!hw_suggestions_can_manage()) {
        wp_send_json_error(['message' => __('Forbidden', 'default')], 403);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('suggestions_roadmap', 30, 60);
    }
    $topic_id = isset($_POST['topic_id']) ? absint($_POST['topic_id']) : 0;
    $status = isset($_POST['roadmap_status']) ? sanitize_key((string) wp_unslash($_POST['roadmap_status'])) : '';
    $staff_note = isset($_POST['staff_note'])
        ? sanitize_textarea_field((string) wp_unslash($_POST['staff_note']))
        : null;
    if ($topic_id <= 0 || !hw_suggestions_set_roadmap_status($topic_id, $status, $staff_note)) {
        wp_send_json_error(['message' => __('Invalid request', 'default')], 400);
    }
    $meta = hw_suggestions_get_meta($topic_id);
    $statuses = hw_suggestions_roadmap_statuses();
    $rs = (string) ($meta['roadmap_status'] ?? 'under_review');
    wp_send_json_success([
        'topic_id' => $topic_id,
        'roadmap_status' => $rs,
        'roadmap_label' => (string) ($statuses[$rs] ?? $rs),
        'staff_note' => (string) ($meta['staff_note'] ?? ''),
        'staff_author_name' => (string) ($meta['staff_author_name'] ?? ''),
        'staff_updated_at' => (string) ($meta['staff_updated_at'] ?? ''),
        'merged_into_id' => absint($meta['merged_into_id'] ?? 0),
    ]);
});

add_action('wp_ajax_hw_suggestions_merge', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!hw_suggestions_can_manage()) {
        wp_send_json_error(['message' => __('Forbidden', 'default')], 403);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('suggestions_merge', 20, 60);
    }
    $source_id = isset($_POST['source_id'])
        ? absint($_POST['source_id'])
        : (isset($_POST['topic_id']) ? absint($_POST['topic_id']) : 0);
    $target_id = isset($_POST['target_id']) ? absint($_POST['target_id']) : 0;
    $staff_note = isset($_POST['staff_note']) ? sanitize_textarea_field((string) wp_unslash($_POST['staff_note'])) : '';
    $result = hw_suggestions_merge_topic($source_id, $target_id, $staff_note);
    if (is_wp_error($result)) {
        $data = $result->get_error_data();
        $code = (is_array($data) && isset($data['status'])) ? (int) $data['status'] : 400;
        wp_send_json_error(['message' => $result->get_error_message()], $code);
    }
    wp_send_json_success($result);
});

require_once __DIR__ . '/HearthWriteSuggestionsApi.php';
