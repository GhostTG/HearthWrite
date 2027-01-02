<?php
/**
 * Weekly Prompt → Story Promotion & Voter Launch Notifications.
 *
 * Allows the author of a published Weekly Prompt entry to promote it into a
 * draft Story + Chapter 1 in Studio (idempotently), and notifies up to 200
 * prompt voters once when the promoted story's first chapter is published.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_arena_promote_table')) {
    function hw_arena_promote_table(string $suffix): string {
        if (function_exists('hw_table_name')) return (string) hw_table_name($suffix);
        global $wpdb;
        $prefix = (isset($wpdb) && is_object($wpdb) && isset($wpdb->prefix)) ? (string) $wpdb->prefix : 'wp_';
        return $prefix . ltrim($suffix, '_');
    }
}

if (!function_exists('hw_arena_promote_edit_url')) {
    function hw_arena_promote_edit_url(int $story_id): string {
        $base = function_exists('home_url') ? (string) home_url('/studio/') : '/studio/';
        if (function_exists('add_query_arg')) {
            return (string) add_query_arg(['hw_dashboard' => 'manage', 'story_id' => $story_id], $base);
        }
        return rtrim($base, '/') . '/?hw_dashboard=manage&story_id=' . $story_id;
    }
}

if (!function_exists('hw_arena_promote_get_submission')) {
    /** @return array<string,mixed>|null */
    function hw_arena_promote_get_submission(int $entry_id): ?array {
        if ($entry_id <= 0) return null;
        if (function_exists('hw_arena_get_submission')) {
            $row = hw_arena_get_submission($entry_id);
            return is_array($row) ? $row : null;
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return null;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', hw_arena_promote_table('hw_prompt_submissions'), $entry_id), ARRAY_A);
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_arena_find_promoted_story_id')) {
    /** @param array<string,mixed>|null $sub */
    function hw_arena_find_promoted_story_id(int $entry_id, ?array $sub = null): int {
        if ($entry_id <= 0) return 0;
        $candidates = [];
        if (is_array($sub)) {
            if (!empty($sub['hw_promoted_story_id'])) $candidates[] = absint($sub['hw_promoted_story_id']);
            if (!empty($sub['linked_story_id'])) $candidates[] = absint($sub['linked_story_id']);
            $prompt_id = absint($sub['prompt_id'] ?? 0);
            if ($prompt_id > 0 && function_exists('get_post_meta')) {
                $from_prompt = absint(get_post_meta($prompt_id, 'hw_promoted_story_id_' . $entry_id, true));
                if ($from_prompt > 0) $candidates[] = $from_prompt;
            }
        }
        foreach (array_unique(array_filter($candidates)) as $sid) {
            if (get_post_type($sid) !== 'story' || get_post_status($sid) === 'trash') continue;
            $origin = (int) get_post_meta($sid, 'hw_origin_prompt_entry_id', true);
            $born = (int) get_post_meta($sid, 'hw_born_from_submission_id', true);
            $promoted = (int) get_post_meta($sid, 'hw_promoted_story_id', true);
            if ($origin === $entry_id || $born === $entry_id || $promoted === $sid) return $sid;
        }
        global $wpdb;
        if (isset($wpdb) && is_object($wpdb) && isset($wpdb->posts, $wpdb->postmeta)) {
            $found = $wpdb->get_var($wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
                 WHERE p.post_type = 'story' AND p.post_status != 'trash'
                   AND pm.meta_key IN ('hw_origin_prompt_entry_id', 'hw_born_from_submission_id')
                   AND pm.meta_value = %s
                 ORDER BY p.ID ASC LIMIT 1",
                (string) $entry_id
            ));
            $sid = absint($found);
            if ($sid > 0) return $sid;
        }
        return 0;
    }
}

if (!function_exists('hw_arena_promote_entry_to_story')) {
    /** @return array{story_id:int,chapter_id:int,edit_url:string,already_promoted:bool}|WP_Error */
    function hw_arena_promote_entry_to_story(int $entry_id, int $user_id) {
        if ($entry_id <= 0 || $user_id <= 0) {
            return new WP_Error('invalid_entry', __('Invalid prompt entry.', 'default'));
        }
        $sub = hw_arena_promote_get_submission($entry_id);
        if (!$sub || (int) ($sub['user_id'] ?? 0) !== $user_id || (string) ($sub['status'] ?? '') !== 'published') {
            return new WP_Error('forbidden', __('Only your own published Weekly Prompt entries can be grown into a story.', 'default'));
        }
        $existing_story_id = hw_arena_find_promoted_story_id($entry_id, $sub);
        if ($existing_story_id > 0) {
            return [
                'story_id' => $existing_story_id,
                'chapter_id' => 0,
                'edit_url' => hw_arena_promote_edit_url($existing_story_id),
                'already_promoted' => true,
            ];
        }

        $prompt_id = absint($sub['prompt_id'] ?? 0);
        $title = trim(sanitize_text_field((string) ($sub['title'] ?? '')));
        if ($title === '') $title = __('Untitled Story', 'default');
        $raw_body = (string) ($sub['content'] ?? '');
        $body_html = function_exists('hw_arena_format_entry_html') ? (string) hw_arena_format_entry_html($raw_body) : wp_kses_post(wpautop($raw_body));
        $word_count = absint($sub['word_count'] ?? 0) ?: str_word_count(wp_strip_all_tags($raw_body));
        $plain = trim(wp_strip_all_tags($raw_body));
        $synopsis = function_exists('mb_substr') ? mb_substr($plain, 0, 240) : substr($plain, 0, 240);

        $story_id = wp_insert_post([
            'post_type' => 'story',
            'post_status' => 'draft',
            'post_title' => $title,
            'post_content' => '',
            'post_excerpt' => $synopsis,
            'post_author' => $user_id,
        ], true);
        if (is_wp_error($story_id) || (int) $story_id <= 0) {
            return new WP_Error('story_failed', __('Could not create draft story.', 'default'));
        }
        $story_id = (int) $story_id;

        update_post_meta($story_id, 'story_status', 'ongoing');
        update_post_meta($story_id, 'hw_story_synopsis', $synopsis);
        update_post_meta($story_id, 'hw_origin_prompt_entry_id', $entry_id);
        update_post_meta($story_id, 'hw_origin_prompt_id', $prompt_id);
        update_post_meta($story_id, 'hw_promoted_story_id', $story_id);
        update_post_meta($story_id, 'hw_born_from_submission_id', $entry_id);
        update_post_meta($story_id, 'hw_born_from_prompt_id', $prompt_id);
        if ($prompt_id > 0) update_post_meta($prompt_id, 'hw_promoted_story_id_' . $entry_id, $story_id);

        $chapter_id = wp_insert_post([
            'post_type' => 'chapter',
            'post_status' => 'draft',
            'post_title' => sprintf(__('Chapter 1: %s', 'default'), $title),
            'post_content' => $body_html,
            'post_author' => $user_id,
            'menu_order' => 1,
        ], true);
        if (is_wp_error($chapter_id) || (int) $chapter_id <= 0) {
            $chapter_id = 0;
        } else {
            $chapter_id = (int) $chapter_id;
            update_post_meta($chapter_id, 'story', $story_id);
            update_post_meta($chapter_id, 'chapter_number', 1);
            update_post_meta($chapter_id, 'hw_chapter_word_count', $word_count);
            update_post_meta($chapter_id, 'hw_origin_prompt_entry_id', $entry_id);
            update_post_meta($chapter_id, 'hw_origin_prompt_id', $prompt_id);
        }

        global $wpdb;
        if (isset($wpdb) && is_object($wpdb) && method_exists($wpdb, 'update')) {
            $now = function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s');
            $wpdb->update(hw_arena_promote_table('hw_prompt_submissions'), ['linked_story_id' => $story_id, 'updated_at' => $now], ['id' => $entry_id], ['%d', '%s'], ['%d']);
        }
        return [
            'story_id' => $story_id,
            'chapter_id' => $chapter_id,
            'edit_url' => hw_arena_promote_edit_url($story_id),
            'already_promoted' => false,
        ];
    }
}

if (!function_exists('hw_arena_ajax_promote_to_story')) {
    function hw_arena_ajax_promote_to_story(): void {
        check_ajax_referer('hw_arena_nonce', 'nonce');
        if (!is_user_logged_in()) wp_send_json_error(['message' => 'Login required.'], 401);
        if (function_exists('hw_rate_limit_fail_json')) hw_rate_limit_fail_json('arena_promote_story', 5, 300);
        $entry_id = isset($_POST['entry_id']) ? absint($_POST['entry_id']) : (isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0);
        $res = hw_arena_promote_entry_to_story($entry_id, (int) get_current_user_id());
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], $res->get_error_code() === 'forbidden' ? 403 : 400);
        }
        wp_send_json_success($res);
    }
}

if (!function_exists('hw_arena_promote_on_chapter_publish')) {
    /**
     * Notify up to 200 prompt voters once when the first chapter of a promoted story publishes.
     *
     * @param mixed $post
     */
    function hw_arena_promote_on_chapter_publish(string $new_status, string $old_status, $post): int {
        if ($new_status !== 'publish' || !in_array($old_status, ['draft', 'pending', 'future', 'auto-draft'], true)) return 0;
        if (!is_object($post) || (string) ($post->post_type ?? '') !== 'chapter') return 0;
        $chapter_id = absint($post->ID ?? 0);
        if ($chapter_id <= 0) return 0;
        $story_meta = get_post_meta($chapter_id, 'story', true);
        if (is_array($story_meta)) $story_meta = reset($story_meta);
        elseif (is_object($story_meta) && isset($story_meta->ID)) $story_meta = $story_meta->ID;
        $story_id = absint($story_meta);
        if ($story_id <= 0) return 0;

        $entry_id = absint(get_post_meta($story_id, 'hw_origin_prompt_entry_id', true));
        if ($entry_id <= 0 || (string) get_post_meta($story_id, 'hw_origin_prompt_notified', true) === '1') return 0;
        update_post_meta($story_id, 'hw_origin_prompt_notified', '1');

        global $wpdb;
        if (!function_exists('hw_notifications_insert') || !isset($wpdb) || !is_object($wpdb)) return 0;
        $story_author = (int) get_post_field('post_author', $story_id);
        $voter_ids = (array) $wpdb->get_col($wpdb->prepare(
            'SELECT DISTINCT user_id FROM %i WHERE submission_id = %d AND user_id > 0 AND user_id != %d ORDER BY id ASC LIMIT 200',
            hw_arena_promote_table('hw_prompt_votes'),
            $entry_id,
            $story_author
        ));
        $story_title = (string) get_the_title($story_id);
        $story_url = (string) get_permalink($story_id);
        $prompt_id = absint(get_post_meta($story_id, 'hw_origin_prompt_id', true));
        $notified = 0;
        foreach (array_slice(array_unique(array_map('absint', $voter_ids)), 0, 200) as $voter_id) {
            if ($voter_id <= 0 || $voter_id === $story_author) continue;
            $inserted = hw_notifications_insert('user_' . $voter_id, 'prompt_story_launched', $story_id, $chapter_id, [
                'story_title' => $story_title,
                'story_url' => $story_url,
                'prompt_entry_id' => $entry_id,
                'prompt_id' => $prompt_id,
                'message' => sprintf(__('"%s" from Weekly Prompt has grown into a full story!', 'default'), $story_title),
            ]);
            if ($inserted) $notified++;
        }
        return $notified;
    }
}

if (!function_exists('hw_arena_promote_owner_button_html')) {
    /** @param array<string,mixed> $sub */
    function hw_arena_promote_owner_button_html(int $entry_id, array $sub): string {
        $promoted_story_id = hw_arena_find_promoted_story_id($entry_id, $sub);
        if ($promoted_story_id > 0) {
            return '<a class="cbtn" href="' . esc_url(hw_arena_promote_edit_url($promoted_story_id)) . '">' . esc_html__('Open draft story in Studio', 'default') . '</a>';
        }
        $ajax_url = function_exists('admin_url') ? (string) admin_url('admin-ajax.php') : '/wp-admin/admin-ajax.php';
        $nonce = function_exists('wp_create_nonce') ? (string) wp_create_nonce('hw_arena_nonce') : '';
        return '<button type="button" class="cbtn" data-hw-arena-promote="' . esc_attr((string) $entry_id) . '" data-ajax-url="' . esc_url($ajax_url) . '" data-nonce="' . esc_attr($nonce) . '">' . esc_html__('Grow into a Story', 'default') . '</button>';
    }
}

if (!function_exists('hw_arena_promote_footer_script')) {
    function hw_arena_promote_footer_script(): void {
        static $printed = false;
        if ($printed) return;
        $printed = true;
        echo '<script>(function(){document.addEventListener("click",function(e){var b=e.target&&e.target.closest?e.target.closest("[data-hw-arena-promote]"):null;if(!b||b.disabled)return;e.preventDefault();var cfg=window.HearthwriteArena||{};var u=b.getAttribute("data-ajax-url")||cfg.ajaxUrl||"";var n=b.getAttribute("data-nonce")||cfg.nonce||"";if(!u)return;b.disabled=true;var fd=new FormData();fd.append("action","hw_arena_promote_to_story");fd.append("nonce",n);fd.append("entry_id",b.getAttribute("data-hw-arena-promote")||"0");fetch(u,{method:"POST",credentials:"same-origin",body:fd}).then(function(r){return r.json();}).then(function(j){if(j&&j.success&&j.data&&j.data.edit_url){window.location.href=j.data.edit_url;}else{b.disabled=false;}}).catch(function(){b.disabled=false;});});})();</script>';
    }
}

if (function_exists('add_action')) {
    add_action('wp_ajax_hw_arena_promote_to_story', 'hw_arena_ajax_promote_to_story');
    add_action('transition_post_status', 'hw_arena_promote_on_chapter_publish', 10, 3);
    add_action('wp_footer', 'hw_arena_promote_footer_script', 99);
}
