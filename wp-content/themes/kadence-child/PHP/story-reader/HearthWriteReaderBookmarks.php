<?php
/**
 * Cross-device paragraph/scroll bookmarks persisted in hw_tracking_state.
 * Loaded by HearthWriteChapterReaderRender.php and HearthWriteLibraryReact.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_reader_bookmark_ensure_columns')) {
    /** @return bool True when bookmark columns are present on hw_tracking_state. */
    function hw_reader_bookmark_ensure_columns(): bool {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        if (!function_exists('hw_tracking_table')) {
            return $ready = false;
        }
        global $wpdb;
        $tbl = hw_tracking_table('hw_tracking_state');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($tbl)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
        if (!$exists) {
            return $ready = false;
        }
        if (get_option('hw_tracking_bookmark_cols_v', '') === '1') {
            return $ready = true;
        }
        $cols = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $tbl));
        if (!is_array($cols)) {
            return $ready = false;
        }
        if (!in_array('bookmark_scroll_y', $cols, true)) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD COLUMN bookmark_scroll_y INT UNSIGNED NOT NULL DEFAULT 0 AFTER return_7d', $tbl));
        }
        if (!in_array('bookmark_para_idx', $cols, true)) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD COLUMN bookmark_para_idx INT NOT NULL DEFAULT -1 AFTER bookmark_scroll_y', $tbl));
        }
        if (!in_array('bookmark_saved_at', $cols, true)) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD COLUMN bookmark_saved_at DATETIME NULL AFTER bookmark_para_idx', $tbl));
        }
        update_option('hw_tracking_bookmark_cols_v', '1', false);
        return $ready = true;
    }
}

if (!function_exists('hw_reader_bookmark_get_for_story')) {
    /**
     * @param int    $story_id
     * @param string $reader_key
     * @return array{story_id:int,chapter_id:int,scroll_y:int,para_idx:int,saved_at:string,saved_ts:int,chapter_title:string,chapter_url:string}|null
     */
    function hw_reader_bookmark_get_for_story($story_id, $reader_key = '') {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !hw_reader_bookmark_ensure_columns()) {
            return null;
        }
        $rk = $reader_key !== '' ? sanitize_text_field((string) $reader_key) : (function_exists('hw_current_user_or_guest_key') ? sanitize_text_field((string) hw_current_user_or_guest_key()) : '');
        if ($rk === '') {
            return null;
        }
        global $wpdb;
        $tbl = hw_tracking_table('hw_tracking_state');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT chapter_id, bookmark_scroll_y, bookmark_para_idx, bookmark_saved_at
             FROM %i
             WHERE story_id = %d AND reader_key = %s AND bookmark_saved_at IS NOT NULL
             ORDER BY bookmark_saved_at DESC
             LIMIT 1",
            $tbl,
            $story_id,
            $rk
        ), ARRAY_A);
        if (!is_array($row) || empty($row['chapter_id'])) {
            return null;
        }
        $cid = absint($row['chapter_id']);
        if ($cid <= 0 || get_post_status($cid) !== 'publish') {
            return null;
        }
        $saved = (string) ($row['bookmark_saved_at'] ?? '');
        return [
            'story_id' => $story_id,
            'chapter_id' => $cid,
            'scroll_y' => max(0, (int) ($row['bookmark_scroll_y'] ?? 0)),
            'para_idx' => (int) ($row['bookmark_para_idx'] ?? -1),
            'saved_at' => $saved,
            'saved_ts' => $saved !== '' ? ((int) strtotime($saved) * 1000) : 0,
            'chapter_title' => (string) get_the_title($cid),
            'chapter_url' => (string) get_permalink($cid),
        ];
    }
}

if (!function_exists('hw_reader_bookmark_get_all_for_reader')) {
    /**
     * Batch-fetch latest saved bookmark per story for the Library payload.
     *
     * @param string $reader_key
     * @return array<string,array<string,mixed>> Keyed by string story_id.
     */
    function hw_reader_bookmark_get_all_for_reader($reader_key = ''): array {
        if (!hw_reader_bookmark_ensure_columns()) {
            return [];
        }
        $rk = $reader_key !== '' ? sanitize_text_field((string) $reader_key) : (function_exists('hw_current_user_or_guest_key') ? sanitize_text_field((string) hw_current_user_or_guest_key()) : '');
        if ($rk === '') {
            return [];
        }
        global $wpdb;
        $tbl = hw_tracking_table('hw_tracking_state');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT story_id, chapter_id, bookmark_scroll_y, bookmark_para_idx, bookmark_saved_at
             FROM %i
             WHERE reader_key = %s AND bookmark_saved_at IS NOT NULL AND story_id > 0 AND chapter_id > 0
             ORDER BY bookmark_saved_at DESC
             LIMIT 100",
            $tbl,
            $rk
        ), ARRAY_A);
        $out = [];
        foreach ($rows ?: [] as $row) {
            $sid = absint($row['story_id'] ?? 0);
            $cid = absint($row['chapter_id'] ?? 0);
            if ($sid <= 0 || $cid <= 0 || isset($out[(string) $sid]) || get_post_status($cid) !== 'publish') {
                continue;
            }
            $saved = (string) ($row['bookmark_saved_at'] ?? '');
            $out[(string) $sid] = [
                'story_id' => $sid,
                'chapter_id' => $cid,
                'scroll_y' => max(0, (int) ($row['bookmark_scroll_y'] ?? 0)),
                'para_idx' => (int) ($row['bookmark_para_idx'] ?? -1),
                'saved_at' => $saved,
                'saved_ts' => $saved !== '' ? ((int) strtotime($saved) * 1000) : 0,
                'chapter_title' => (string) get_the_title($cid),
                'chapter_url' => (string) get_permalink($cid),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_reader_bookmark_chapter_belongs_to_story')) {
    /**
     * Verify a chapter is published and belongs to the given published story (prevents IDOR leaks).
     */
    function hw_reader_bookmark_chapter_belongs_to_story($chapter_id, $story_id): bool {
        $chapter_id = absint($chapter_id);
        $story_id = absint($story_id);
        if ($chapter_id <= 0 || $story_id <= 0) {
            return false;
        }
        if (get_post_type($story_id) !== 'story' || get_post_status($story_id) !== 'publish') {
            return false;
        }
        if (get_post_type($chapter_id) !== 'chapter' || get_post_status($chapter_id) !== 'publish') {
            return false;
        }
        $parent_id = 0;
        if (function_exists('hw_chapter_get_story_id')) {
            $parent_id = absint(hw_chapter_get_story_id($chapter_id));
        }
        if ($parent_id <= 0) {
            $raw = get_post_meta($chapter_id, 'story', true);
            if (is_array($raw)) {
                $parent_id = isset($raw['ID']) ? absint($raw['ID']) : absint(reset($raw));
            } elseif (is_object($raw) && isset($raw->ID)) {
                $parent_id = absint($raw->ID);
            } else {
                $parent_id = absint($raw);
            }
        }
        if ($parent_id <= 0) {
            $parent_id = absint(get_post_meta($chapter_id, 'story_id', true));
        }
        return $parent_id === $story_id;
    }
}

if (!function_exists('hw_reader_bookmark_save')) {
    /**
     * Save (or overwrite) the active cross-device bookmark for a story in hw_tracking_state.
     * Uses atomic INSERT ... ON DUPLICATE KEY UPDATE on uniq_state (story_id, chapter_id, reader_key).
     *
     * @return array<string,mixed>|false
     */
    function hw_reader_bookmark_save($story_id, $chapter_id, $scroll_y, $para_idx = -1, $reader_key = '') {
        $story_id = absint($story_id);
        $chapter_id = absint($chapter_id);
        $scroll_y = max(0, min(500000, (int) $scroll_y));
        $para_idx = max(-1, min(10000, (int) $para_idx));
        if ($story_id <= 0 || $chapter_id <= 0 || !hw_reader_bookmark_chapter_belongs_to_story($chapter_id, $story_id) || !hw_reader_bookmark_ensure_columns()) {
            return false;
        }
        $rk = $reader_key !== '' ? sanitize_text_field((string) $reader_key) : (function_exists('hw_current_user_or_guest_key') ? sanitize_text_field((string) hw_current_user_or_guest_key()) : '');
        if ($rk === '') {
            return false;
        }
        global $wpdb;
        $tbl = hw_tracking_table('hw_tracking_state');
        $now = current_time('mysql');
        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET bookmark_saved_at = NULL, bookmark_scroll_y = 0, bookmark_para_idx = -1
             WHERE story_id = %d AND reader_key = %s AND chapter_id <> %d AND bookmark_saved_at IS NOT NULL",
            $tbl,
            $story_id,
            $rk,
            $chapter_id
        ));
        $wpdb->query($wpdb->prepare(
            "INSERT INTO %i (story_id, chapter_id, reader_key, opened_at, last_opened_at, last_read_at, bookmark_scroll_y, bookmark_para_idx, bookmark_saved_at, updated_at)
             VALUES (%d, %d, %s, %s, %s, %s, %d, %d, %s, %s)
             ON DUPLICATE KEY UPDATE
                 bookmark_scroll_y = VALUES(bookmark_scroll_y),
                 bookmark_para_idx = VALUES(bookmark_para_idx),
                 bookmark_saved_at = VALUES(bookmark_saved_at),
                 updated_at = VALUES(updated_at)",
            $tbl,
            $story_id,
            $chapter_id,
            $rk,
            $now,
            $now,
            $now,
            $scroll_y,
            $para_idx,
            $now,
            $now
        ));
        return hw_reader_bookmark_get_for_story($story_id, $rk);
    }
}

if (!function_exists('hw_reader_bookmark_clear')) {
    function hw_reader_bookmark_clear($story_id, $reader_key = ''): bool {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !hw_reader_bookmark_ensure_columns()) {
            return false;
        }
        $rk = $reader_key !== '' ? sanitize_text_field((string) $reader_key) : (function_exists('hw_current_user_or_guest_key') ? sanitize_text_field((string) hw_current_user_or_guest_key()) : '');
        if ($rk === '') {
            return false;
        }
        global $wpdb;
        $tbl = hw_tracking_table('hw_tracking_state');
        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET bookmark_saved_at = NULL, bookmark_scroll_y = 0, bookmark_para_idx = -1
             WHERE story_id = %d AND reader_key = %s AND bookmark_saved_at IS NOT NULL",
            $tbl,
            $story_id,
            $rk
        ));
        return true;
    }
}

add_action('rest_api_init', static function () {
    $perm_write = static function (WP_REST_Request $req) {
        $wp_nonce = (string) $req->get_header('X-WP-Nonce');
        if ($wp_nonce !== '' && wp_verify_nonce($wp_nonce, 'wp_rest')) {
            return true;
        }
        $nonce = (string) ($req->get_header('X-HW-Nonce') ?: $req->get_param('nonce'));
        return $nonce !== '' && (bool) wp_verify_nonce($nonce, 'hw_story_nonce');
    };
    $cb_get = static function (WP_REST_Request $req) {
        $sid = absint($req->get_param('story_id'));
        if ($sid <= 0) {
            return new WP_Error('invalid_story', __('Invalid story.', 'default'), ['status' => 400]);
        }
        $res = new WP_REST_Response(['bookmark' => hw_reader_bookmark_get_for_story($sid)], 200);
        $res->header('Cache-Control', 'private, no-store');
        return $res;
    };
    $cb_post = static function (WP_REST_Request $req) {
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('reader_bookmark', 60, 60)) {
            return new WP_Error('rate_limited', __('Too many bookmark updates.', 'default'), ['status' => 429]);
        }
        $sid = absint($req->get_param('story_id'));
        if ($sid <= 0 || get_post_type($sid) !== 'story' || get_post_status($sid) !== 'publish') {
            return new WP_Error('invalid_story', __('Invalid story.', 'default'), ['status' => 400]);
        }
        if (!empty($req->get_param('clear'))) {
            hw_reader_bookmark_clear($sid);
            return rest_ensure_response(['ok' => true, 'bookmark' => null]);
        }
        $cid = absint($req->get_param('chapter_id'));
        if ($cid <= 0 || !hw_reader_bookmark_chapter_belongs_to_story($cid, $sid)) {
            return new WP_Error('invalid_chapter', __('Invalid chapter for this story.', 'default'), ['status' => 400]);
        }
        $scroll_y = max(0, (int) $req->get_param('scroll_y'));
        $para_idx = $req->has_param('para_idx') ? (int) $req->get_param('para_idx') : -1;
        $saved = hw_reader_bookmark_save($sid, $cid, $scroll_y, $para_idx);
        if (!$saved) {
            return new WP_Error('bookmark_failed', __('Could not save bookmark.', 'default'), ['status' => 500]);
        }
        return rest_ensure_response(['ok' => true, 'bookmark' => $saved]);
    };
    foreach (['/reader/bookmark', '/chapter-reader/bookmark'] as $route) {
        register_rest_route('hearthwrite/v1', $route, [
            ['methods' => WP_REST_Server::READABLE, 'permission_callback' => '__return_true', 'callback' => $cb_get],
            ['methods' => WP_REST_Server::CREATABLE, 'permission_callback' => $perm_write, 'callback' => $cb_post],
        ]);
    }
});
