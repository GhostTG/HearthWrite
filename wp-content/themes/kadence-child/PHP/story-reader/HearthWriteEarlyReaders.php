<?php
/**
 * Founding Readers & Author Milestone Thank-You (Wave 4B).
 *
 * - Permanently stamps first_read_chapter_num on hw_reader_interactions (write-once).
 * - Evaluates Founding Reader status (ch <= 10 OR earliest completion <= 30d of debut),
 *   strictly isolated from progression/awards.
 * - Provides 30-day rate-limited AJAX hw_author_milestone_thank_you dispatching
 *   author_milestone_thanks notifications to up to 250 Founding / Devoted+ readers.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

defined('HW_EARLY_READERS_DB_VERSION') || define('HW_EARLY_READERS_DB_VERSION', '1.0.0');
defined('HW_FOUNDING_READER_MAX_CHAPTER') || define('HW_FOUNDING_READER_MAX_CHAPTER', 10);
defined('HW_FOUNDING_READER_DEBUT_DAYS') || define('HW_FOUNDING_READER_DEBUT_DAYS', 30);
defined('HW_MILESTONE_THANKS_COOLDOWN_DAYS') || define('HW_MILESTONE_THANKS_COOLDOWN_DAYS', 30);
defined('HW_MILESTONE_THANKS_MIN_LEN') || define('HW_MILESTONE_THANKS_MIN_LEN', 10);
defined('HW_MILESTONE_THANKS_MAX_LEN') || define('HW_MILESTONE_THANKS_MAX_LEN', 320);
defined('HW_MILESTONE_THANKS_MAX_RECIPIENTS') || define('HW_MILESTONE_THANKS_MAX_RECIPIENTS', 250);

if (!function_exists('hw_early_readers_day_seconds')) {
    function hw_early_readers_day_seconds(): int {
        return defined('DAY_IN_SECONDS') ? (int) DAY_IN_SECONDS : 86400;
    }
}

if (!function_exists('hw_early_readers_parse_gmt_ts')) {
    /** @param mixed $raw */
    function hw_early_readers_parse_gmt_ts($raw): int {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : 0;
        }
        $str = trim((string) $raw);
        if ($str === '' || strpos($str, '0000-00-00') === 0) {
            return 0;
        }
        if (ctype_digit($str)) {
            return max(0, (int) $str);
        }
        $ts = strtotime($str . ' UTC');
        return is_int($ts) && $ts > 0 ? $ts : 0;
    }
}

if (!function_exists('hw_early_readers_install')) {
    /** Safely add first_read_chapter_num to hw_reader_interactions (SHOW COLUMNS guard). */
    function hw_early_readers_install(bool $force = false): bool {
        if (!$force && get_option('hw_early_readers_db_v', '') === HW_EARLY_READERS_DB_VERSION) {
            return true;
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !function_exists('hw_table_name')) {
            return false;
        }
        $table = hw_table_name('hw_reader_interactions');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            return false;
        }
        $has_col = (bool) $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, 'first_read_chapter_num'));
        if (!$has_col) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD COLUMN first_read_chapter_num SMALLINT UNSIGNED NOT NULL DEFAULT 0', $table));
        }
        update_option('hw_early_readers_db_v', HW_EARLY_READERS_DB_VERSION, false);
        return true;
    }
}

if (!function_exists('hw_early_readers_ensure_column')) {
    function hw_early_readers_ensure_column(): void {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        if (!function_exists('hw_schema_is_current') || !hw_schema_is_current()) {
            hw_early_readers_install(false);
        }
    }
}

if (!function_exists('hw_early_readers_chapter_position')) {
    /** Resolve a chapter's 1-based position within its parent story. */
    function hw_early_readers_chapter_position(int $story_id, int $chapter_id): int {
        $story_id = absint($story_id);
        $chapter_id = absint($chapter_id);
        if ($story_id <= 0 || $chapter_id <= 0) {
            return 0;
        }
        if (function_exists('hw_story_get_chapter_meta_rows')) {
            $idx = 0;
            foreach ((array) hw_story_get_chapter_meta_rows($story_id) as $row) {
                $cid = absint($row['ID'] ?? 0);
                if ($cid > 0 && ++$idx && $cid === $chapter_id) {
                    return min(65535, $idx);
                }
            }
        }
        $meta_num = absint(get_post_meta($chapter_id, 'chapter_number', true));
        if ($meta_num > 0) {
            return min(65535, $meta_num);
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || empty($wpdb->posts)) {
            return 0;
        }
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM %i WHERE post_type = 'chapter' AND post_parent = %d AND post_status = 'publish' ORDER BY menu_order ASC, post_date ASC, ID ASC",
            $wpdb->posts,
            $story_id
        ));
        foreach ((array) $ids as $i => $cid) {
            if ((int) $cid === $chapter_id) {
                return min(65535, $i + 1);
            }
        }
        return 0;
    }
}

if (!function_exists('hw_early_readers_stamp_first_chapter')) {
    /** Permanently stamp first_read_chapter_num on hw_reader_interactions (write-once). */
    function hw_early_readers_stamp_first_chapter(int $story_id, string $reader_key, int $chapter_num, int $user_id = 0): bool {
        $story_id = absint($story_id);
        $reader_key = sanitize_text_field(trim($reader_key));
        $chapter_num = min(65535, absint($chapter_num));
        $user_id = $user_id > 0 ? absint($user_id) : (strpos($reader_key, 'user_') === 0 ? absint(substr($reader_key, 5)) : 0);
        if ($story_id <= 0 || $reader_key === '' || $chapter_num <= 0) {
            return false;
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !function_exists('hw_table_name')) {
            return false;
        }
        hw_early_readers_ensure_column();
        $table = hw_table_name('hw_reader_interactions');
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COALESCE(MAX(first_read_chapter_num), 0) FROM %i WHERE story_id = %d AND reader_key = %s',
            $table,
            $story_id,
            $reader_key
        ));
        if ($existing > 0) {
            return false;
        }
        $updated = $wpdb->query($wpdb->prepare(
            'UPDATE %i SET first_read_chapter_num = %d WHERE story_id = %d AND reader_key = %s AND first_read_chapter_num = 0',
            $table,
            $chapter_num,
            $story_id,
            $reader_key
        ));
        if (is_numeric($updated) && (int) $updated > 0) {
            return true;
        }
        $now = function_exists('hw_now_mysql') ? (string) hw_now_mysql() : gmdate('Y-m-d H:i:s');
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT INTO %i (story_id, reader_key, interaction_type, interaction_value, interaction_post_id, user_id, first_read_chapter_num, created_at, updated_at)
             VALUES (%d, %s, 'view', '', 0, %d, %d, %s, %s)
             ON DUPLICATE KEY UPDATE first_read_chapter_num = IF(first_read_chapter_num = 0, VALUES(first_read_chapter_num), first_read_chapter_num)",
            $table,
            $story_id,
            $reader_key,
            $user_id,
            $chapter_num,
            $now,
            $now
        ));
        return $inserted !== false;
    }
}

if (!function_exists('hw_early_readers_on_chapter_completed')) {
    /** @param int $story_id @param int $chapter_id @param string $reader_key @param bool $is_new */
    function hw_early_readers_on_chapter_completed($story_id, $chapter_id, $reader_key, $is_new = true): bool {
        $story_id = absint($story_id);
        $chapter_id = absint($chapter_id);
        $reader_key = sanitize_text_field(trim((string) $reader_key));
        if ($story_id <= 0 || $chapter_id <= 0 || $reader_key === '') {
            return false;
        }
        $pos = hw_early_readers_chapter_position($story_id, $chapter_id);
        if ($pos <= 0) {
            return false;
        }
        $user_id = strpos($reader_key, 'user_') === 0 ? absint(substr($reader_key, 5)) : 0;
        return hw_early_readers_stamp_first_chapter($story_id, $reader_key, $pos, $user_id);
    }
}
add_action('hw_tracking_chapter_completed', 'hw_early_readers_on_chapter_completed', 15, 4);

if (!function_exists('hw_early_readers_evaluate_founding')) {
    /** Pure Founding Reader predicate: ch 1..10 OR earliest completion <= 30d of debut. */
    function hw_early_readers_evaluate_founding(int $first_read_chapter_num, int $earliest_completed_ts, int $story_debut_ts): bool {
        if ($first_read_chapter_num > 0 && $first_read_chapter_num <= HW_FOUNDING_READER_MAX_CHAPTER) {
            return true;
        }
        if ($story_debut_ts > 0 && $earliest_completed_ts > 0) {
            return $earliest_completed_ts <= ($story_debut_ts + (HW_FOUNDING_READER_DEBUT_DAYS * hw_early_readers_day_seconds()));
        }
        return false;
    }
}

if (!function_exists('hw_reader_is_founding_reader')) {
    /** Determine whether a reader qualifies as a Founding Reader for a story. */
    function hw_reader_is_founding_reader(int $story_id, int $user_id = 0, string $reader_key = ''): bool {
        $story_id = absint($story_id);
        $user_id = absint($user_id);
        $reader_key = sanitize_text_field(trim($reader_key));
        if ($reader_key === '' && $user_id > 0) {
            $reader_key = 'user_' . $user_id;
        }
        global $wpdb;
        if ($story_id <= 0 || ($user_id <= 0 && $reader_key === '') || !isset($wpdb) || !is_object($wpdb) || !function_exists('hw_table_name')) {
            return false;
        }
        $interactions_t = hw_table_name('hw_reader_interactions');
        if ($user_id > 0 && $reader_key !== '') {
            $first_ch = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COALESCE(MIN(first_read_chapter_num), 0) FROM %i WHERE story_id = %d AND (reader_key = %s OR user_id = %d) AND first_read_chapter_num > 0',
                $interactions_t,
                $story_id,
                $reader_key,
                $user_id
            ));
        } elseif ($reader_key !== '') {
            $first_ch = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(MIN(first_read_chapter_num), 0) FROM %i WHERE story_id = %d AND reader_key = %s AND first_read_chapter_num > 0', $interactions_t, $story_id, $reader_key));
        } else {
            $first_ch = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(MIN(first_read_chapter_num), 0) FROM %i WHERE story_id = %d AND user_id = %d AND first_read_chapter_num > 0', $interactions_t, $story_id, $user_id));
        }
        if ($first_ch > 0 && $first_ch <= HW_FOUNDING_READER_MAX_CHAPTER) {
            return true;
        }
        $earliest_ts = 0;
        if ($reader_key !== '') {
            $marks_t = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_marks') : hw_table_name('hw_tracking_marks');
            $earliest_ts = hw_early_readers_parse_gmt_ts($wpdb->get_var($wpdb->prepare(
                'SELECT MIN(created_at) FROM %i WHERE story_id = %d AND reader_key = %s AND mark_type = %s',
                $marks_t,
                $story_id,
                $reader_key,
                'hw_chapter_completed_reader_keys'
            )));
        }
        $story_post = get_post($story_id);
        $debut_raw = is_object($story_post) ? (string) ($story_post->post_date_gmt ?? '') : '';
        if ($debut_raw === '' || strpos($debut_raw, '0000-00-00') === 0) {
            $debut_raw = is_object($story_post) ? (string) ($story_post->post_date ?? '') : '';
        }
        return hw_early_readers_evaluate_founding($first_ch, $earliest_ts, hw_early_readers_parse_gmt_ts($debut_raw));
    }
}

if (!function_exists('hw_early_readers_user_can_thank')) {
    /** Story owner or accepted collaborator may send a milestone thank-you. */
    function hw_early_readers_user_can_thank(int $story_id, int $user_id): bool {
        $story_id = absint($story_id);
        $user_id = absint($user_id);
        $post = ($story_id > 0 && $user_id > 0) ? get_post($story_id) : null;
        if (!is_object($post) || (string) ($post->post_type ?? '') !== 'story') {
            return false;
        }
        return (int) ($post->post_author ?? 0) === $user_id
            || (function_exists('hw_story_user_can_edit_drafts') && (bool) hw_story_user_can_edit_drafts($story_id, $user_id));
    }
}

if (!function_exists('hw_early_readers_sanitize_thank_you_message')) {
    /** @return array{ok:bool,message:string,error:string} */
    function hw_early_readers_sanitize_thank_you_message(string $raw): array {
        $stripped = wp_strip_all_tags($raw, true);
        $normalized = preg_replace('/\s+/u', ' ', $stripped);
        $clean = trim(sanitize_text_field(is_string($normalized) ? $normalized : $stripped));
        $len = function_exists('mb_strlen') ? mb_strlen($clean, 'UTF-8') : strlen($clean);
        if ($len < HW_MILESTONE_THANKS_MIN_LEN) {
            return ['ok' => false, 'message' => '', 'error' => __('Message must be at least 10 characters of plain text.', 'default')];
        }
        if ($len > HW_MILESTONE_THANKS_MAX_LEN) {
            return ['ok' => false, 'message' => '', 'error' => __('Message cannot exceed 320 characters.', 'default')];
        }
        return ['ok' => true, 'message' => $clean, 'error' => ''];
    }
}

if (!function_exists('hw_early_readers_thank_you_cooldown')) {
    /** @return array{allowed:bool,days_remaining:int,next_allowed_gmt:string,last_gmt:string} */
    function hw_early_readers_thank_you_cooldown(int $story_id, int $now_gmt = 0): array {
        $now = $now_gmt > 0 ? $now_gmt : time();
        $day = hw_early_readers_day_seconds();
        $cooldown_secs = HW_MILESTONE_THANKS_COOLDOWN_DAYS * $day;
        $last_ts = hw_early_readers_parse_gmt_ts(get_post_meta(absint($story_id), 'hw_milestone_thanks_last_gmt', true));
        if ($last_ts > 0 && ($now - $last_ts) < $cooldown_secs) {
            return [
                'allowed' => false,
                'days_remaining' => max(1, (int) ceil(($cooldown_secs - ($now - $last_ts)) / $day)),
                'next_allowed_gmt' => gmdate('Y-m-d H:i:s', $last_ts + $cooldown_secs),
                'last_gmt' => gmdate('Y-m-d H:i:s', $last_ts),
            ];
        }
        return [
            'allowed' => true,
            'days_remaining' => 0,
            'next_allowed_gmt' => gmdate('Y-m-d H:i:s', $now + $cooldown_secs),
            'last_gmt' => $last_ts > 0 ? gmdate('Y-m-d H:i:s', $last_ts) : '',
        ];
    }
}

if (!function_exists('hw_early_readers_thank_you_recipients')) {
    /** @return list<int> */
    function hw_early_readers_thank_you_recipients(int $story_id, int $author_id, int $actor_id = 0, int $limit = HW_MILESTONE_THANKS_MAX_RECIPIENTS): array {
        $story_id = absint($story_id);
        $author_id = absint($author_id);
        $actor_id = absint($actor_id);
        $limit = max(1, min(HW_MILESTONE_THANKS_MAX_RECIPIENTS, $limit));
        global $wpdb;
        if ($story_id <= 0 || !isset($wpdb) || !is_object($wpdb) || !function_exists('hw_table_name')) {
            return [];
        }
        $interactions_t = hw_table_name('hw_reader_interactions');
        $candidates = [];
        foreach ((array) $wpdb->get_col($wpdb->prepare(
            'SELECT DISTINCT user_id FROM %i WHERE story_id = %d AND user_id > 0 AND first_read_chapter_num > 0 AND first_read_chapter_num <= %d LIMIT 300',
            $interactions_t,
            $story_id,
            HW_FOUNDING_READER_MAX_CHAPTER
        )) as $uid) {
            if (($uid = absint($uid)) > 0) {
                $candidates[$uid] = true;
            }
        }
        $story_post = get_post($story_id);
        $debut_ts = is_object($story_post) ? hw_early_readers_parse_gmt_ts((string) ($story_post->post_date_gmt ?? $story_post->post_date ?? '')) : 0;
        if ($debut_ts > 0) {
            $cutoff = gmdate('Y-m-d H:i:s', $debut_ts + (HW_FOUNDING_READER_DEBUT_DAYS * hw_early_readers_day_seconds()));
            $marks_t = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_marks') : hw_table_name('hw_tracking_marks');
            $user_like = 'user_%';
            foreach ((array) $wpdb->get_col($wpdb->prepare(
                'SELECT DISTINCT reader_key FROM %i WHERE story_id = %d AND mark_type = %s AND reader_key LIKE %s AND created_at <= %s LIMIT 300',
                $marks_t,
                $story_id,
                'hw_chapter_completed_reader_keys',
                $user_like,
                $cutoff
            )) as $rk) {
                if (strpos((string) $rk, 'user_') === 0 && ($uid = absint(substr((string) $rk, 5))) > 0) {
                    $candidates[$uid] = true;
                }
            }
        }
        if (count($candidates) < $limit && function_exists('hw_chapter_discussion_reader_fan_profile')) {
            foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT DISTINCT user_id FROM %i WHERE story_id = %d AND user_id > 0 LIMIT 300', $interactions_t, $story_id)) as $uid) {
                $uid = absint($uid);
                if ($uid > 0 && !isset($candidates[$uid])) {
                    $fan = hw_chapter_discussion_reader_fan_profile($story_id, $uid, 'user_' . $uid);
                    if (in_array((string) ($fan['tier'] ?? ''), ['devoted', 'hearthsworn', 'chronicler'], true)) {
                        $candidates[$uid] = true;
                    }
                }
            }
        }
        $recipients = [];
        foreach (array_keys($candidates) as $uid) {
            if ($uid === $author_id || ($actor_id > 0 && $uid === $actor_id)) {
                continue;
            }
            if (function_exists('hw_user_block_either_way')
                && (($author_id > 0 && hw_user_block_either_way($author_id, $uid))
                    || ($actor_id > 0 && $actor_id !== $author_id && hw_user_block_either_way($actor_id, $uid)))) {
                continue;
            }
            $recipients[] = (int) $uid;
            if (count($recipients) >= $limit) {
                break;
            }
        }
        return $recipients;
    }
}

if (!function_exists('hw_ajax_author_milestone_thank_you')) {
    /** AJAX: 30-day rate-limited milestone thank-you to up to 250 Founding / Devoted+ readers. */
    function hw_ajax_author_milestone_thank_you(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $actor_id = (int) get_current_user_id();
        if ($actor_id <= 0) {
            wp_send_json_error(['message' => __('Please sign in to send a milestone thank-you.', 'default')], 401);
            return;
        }
        $story_id = isset($_POST['story_id']) ? absint(wp_unslash($_POST['story_id'])) : 0;
        if ($story_id <= 0 || !hw_early_readers_user_can_thank($story_id, $actor_id)) {
            wp_send_json_error(['message' => __('Only the story author or collaborators can send a milestone thank-you.', 'default')], 403);
            return;
        }
        $validated = hw_early_readers_sanitize_thank_you_message(isset($_POST['message']) ? sanitize_text_field(wp_unslash((string) $_POST['message'])) : '');
        if (!$validated['ok']) {
            wp_send_json_error(['message' => $validated['error']], 400);
            return;
        }
        $now = time();
        $cooldown = hw_early_readers_thank_you_cooldown($story_id, $now);
        if (!$cooldown['allowed']) {
            wp_send_json_error([
                'message' => sprintf(__('You can send another milestone thank-you in %d day(s).', 'default'), (int) $cooldown['days_remaining']),
                'days_remaining' => (int) $cooldown['days_remaining'],
                'next_allowed_gmt' => (string) $cooldown['next_allowed_gmt'],
            ], 429);
            return;
        }
        $story_post = get_post($story_id);
        $author_id = is_object($story_post) ? (int) ($story_post->post_author ?? 0) : 0;
        $recipients = hw_early_readers_thank_you_recipients($story_id, $author_id, $actor_id);
        $sent_count = 0;
        if (function_exists('hw_notifications_insert')) {
            $payload = [
                'story_id' => $story_id,
                'story_title' => sanitize_text_field((string) get_the_title($story_id)),
                'story_url' => esc_url_raw((string) get_permalink($story_id)),
                'author_id' => $actor_id,
                'author_name' => sanitize_text_field((string) get_the_author_meta('display_name', $actor_id)),
                'message' => $validated['message'],
            ];
            foreach ($recipients as $recipient_uid) {
                if ((int) hw_notifications_insert('user_' . $recipient_uid, 'author_milestone_thanks', $story_id, 0, $payload) > 0) {
                    $sent_count++;
                }
            }
        }
        $next_allowed_gmt = gmdate('Y-m-d H:i:s', $now + (HW_MILESTONE_THANKS_COOLDOWN_DAYS * hw_early_readers_day_seconds()));
        update_post_meta($story_id, 'hw_milestone_thanks_last_gmt', gmdate('Y-m-d H:i:s', $now));
        wp_send_json_success(['sent_count' => $sent_count, 'next_allowed_gmt' => $next_allowed_gmt]);
    }
}
add_action('wp_ajax_hw_author_milestone_thank_you', 'hw_ajax_author_milestone_thank_you');
