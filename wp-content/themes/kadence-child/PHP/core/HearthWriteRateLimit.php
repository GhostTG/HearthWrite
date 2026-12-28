<?php
/**
 * Shared AJAX rate-limit helper (transient buckets per reader_key + action).
 * Loaded with Core Systems; safe no-op if called before reader key exists.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_rate_limit_reader_key')) {
    /**
     * Read-only rate-limit subject key: never mints Set-Cookie: hw_guest_key
     * and never mutates $_COOKIE so public GET responses remain CDN/guest cacheable.
     *
     * @return string
     */
    function hw_rate_limit_reader_key() {
        if (function_exists('hw_peek_user_or_guest_key')) {
            $key = (string) hw_peek_user_or_guest_key();
            if ($key !== '') {
                return $key;
            }
        } elseif (is_user_logged_in()) {
            return 'user_' . (int) get_current_user_id();
        } elseif (!empty($_COOKIE['hw_guest_key'])) {
            $cookie_key = sanitize_text_field(wp_unslash((string) $_COOKIE['hw_guest_key']));
            if ($cookie_key !== '') {
                return $cookie_key;
            }
        }
        $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : 'x';
        return 'anon_' . substr(md5($remote_addr), 0, 16);
    }
}

if (!function_exists('hw_rate_limit_allow')) {
    /**
     * Increment a burst counter; return false when over max within window.
     *
     * @param string $action Short action slug (e.g. review, follow, comment).
     * @param int    $max    Max attempts in window.
     * @param int    $window Seconds.
     */
    function hw_rate_limit_allow($action, $max = 20, $window = 60) {
        $action = sanitize_key((string) $action);
        if ($action === '') {
            return true;
        }
        $max = max(1, (int) $max);
        $window = max(1, (int) $window);
        $key = 'hw_rl_' . $action . '_' . md5(hw_rate_limit_reader_key());
        $count = (int) get_transient($key);
        if ($count >= $max) {
            return false;
        }
        set_transient($key, $count + 1, $window);
        return true;
    }
}

if (!function_exists('hw_rate_limit_fail_json')) {
    /**
     * Send JSON error and exit when rate limited (for handlers using wp_send_json_*).
     */
    function hw_rate_limit_fail_json($action, $max = 20, $window = 60, $message = '') {
        if (hw_rate_limit_allow($action, $max, $window)) {
            return;
        }
        $msg = $message !== '' ? $message : __('Slow down; try again shortly.', 'default');
        if (function_exists('hw_json_fail')) {
            hw_json_fail($msg);
        }
        wp_send_json_error(['code' => 'rate_limited', 'message' => $msg], 429);
    }
}

if (!function_exists('hw_publish_gate_story')) {
    /**
     * Data-side publish readiness for a story (warnings + blockers).
     *
     * @return array{ok:bool,blockers:list<string>,warnings:list<string>}
     */
    function hw_publish_gate_story($story_id) {
        $story_id = (int) $story_id;
        $blockers = [];
        $warnings = [];
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return ['ok' => false, 'blockers' => ['Invalid story.'], 'warnings' => []];
        }
        $title = get_the_title($story_id);
        if ($title === '' || $title === __('(no title)')) {
            $blockers[] = 'Story needs a title.';
        }
        $synopsis = function_exists('hw_story_synopsis_text')
            ? hw_story_synopsis_text($story_id)
            : trim(wp_strip_all_tags((string) (
                get_post_meta($story_id, 'hw_story_synopsis', true)
                ?: get_post_meta($story_id, 'synopsis', true)
                ?: get_post_field('post_excerpt', $story_id)
            )));
        if ($synopsis === '') {
            $blockers[] = 'Add a synopsis before promoting the story.';
        }
        $subtitle = trim((string) get_post_meta($story_id, 'hw_story_subtitle', true));
        if ($subtitle === '') {
            $subtitle = trim((string) get_post_field('post_excerpt', $story_id));
        }
        if ($subtitle === '') {
            $blockers[] = 'Add a subtitle or hook before publishing the story.';
        }
        $has_cover = function_exists('hw_story_has_cover')
            ? hw_story_has_cover($story_id)
            : (has_post_thumbnail($story_id) || (int) get_post_meta($story_id, 'cover_image_id', true) > 0);
        if (!$has_cover) {
            $warnings[] = 'Cover image missing — required for discovery shelves.';
        }
        $live = function_exists('hw_story_live_chapter_count')
            ? hw_story_live_chapter_count($story_id)
            : 0;
        if ($live < 1) {
            $chapters = new WP_Query([
                'post_type' => 'chapter',
                'post_status' => ['publish', 'draft', 'future'],
                'posts_per_page' => 1,
                'fields' => 'ids',
                'meta_query' => [['key' => 'story', 'value' => $story_id]],
                'no_found_rows' => true,
            ]);
            if (empty($chapters->posts)) {
                $warnings[] = 'No chapters yet — drafts are allowed, but readers need at least one published chapter.';
            } else {
                $warnings[] = 'Publish at least one chapter with enough body text for discovery.';
            }
        }
        $rating = sanitize_key((string) get_post_meta($story_id, 'hw_story_content_rating', true));
        if ($rating === '') {
            $blockers[] = 'Set a content rating before publishing the story.';
        }
        if (function_exists('hw_publish_gate_import_ownership') && function_exists('hw_story_is_import') && hw_story_is_import($story_id)) {
            $own = hw_publish_gate_import_ownership($story_id);
            if (empty($own['ok'])) {
                foreach ((array) ($own['blockers'] ?? []) as $b) {
                    $blockers[] = (string) $b;
                }
            }
        }
        return [
            'ok' => empty($blockers),
            'blockers' => $blockers,
            'warnings' => $warnings,
        ];
    }
}

if (!function_exists('hw_publish_gate_chapter')) {
    /**
     * @return array{ok:bool,blockers:list<string>,warnings:list<string>}
     */
    function hw_publish_gate_chapter($chapter_id) {
        $chapter_id = (int) $chapter_id;
        $blockers = [];
        $warnings = [];
        if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter') {
            return ['ok' => false, 'blockers' => ['Invalid chapter.'], 'warnings' => []];
        }
        $title = get_the_title($chapter_id);
        if ($title === '' || $title === __('(no title)')) {
            $blockers[] = 'Chapter needs a title.';
        }
        $body = trim(wp_strip_all_tags((string) get_post_field('post_content', $chapter_id)));
        if ($body === '') {
            $blockers[] = 'Chapter body is empty.';
        } elseif (strlen($body) < 40) {
            $warnings[] = 'Chapter body is very short.';
        }
        $story = (int) get_post_meta($chapter_id, 'story', true);
        if ($story <= 0 || get_post_type($story) !== 'story') {
            $blockers[] = 'Chapter must belong to a story.';
        }
        return [
            'ok' => empty($blockers),
            'blockers' => $blockers,
            'warnings' => $warnings,
        ];
    }
}
