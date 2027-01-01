<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_chapter_require_author')) {
    function hw_ad_chapter_require_author() {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Login required.'], 401);
        }
        if (!function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => 'Creators only.'], 403);
        }
        check_ajax_referer('hw_ad_chapters', 'nonce');
    }
}

if (!function_exists('hw_ad_chapter_user_can_edit_story')) {
    function hw_ad_chapter_user_can_edit_story($story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return false;
        }
        $post = get_post($story_id);
        if (!$post) {
            return false;
        }
        $uid = get_current_user_id();
        return ((int) $post->post_author === $uid) || current_user_can('edit_post', $story_id);
    }
}

if (!function_exists('hw_ad_chapter_get_working_draft')) {
    /**
     * Read pending working draft edits buffered for a published chapter.
     *
     * @return array{title:string,content:string,saved_gmt:string,base_modified_gmt:string}|null
     */
    function hw_ad_chapter_get_working_draft(int $chapter_id): ?array {
        $raw = get_post_meta($chapter_id, '_hw_chapter_working_draft', true);
        if (!is_array($raw)) {
            return null;
        }
        $title = isset($raw['title']) ? (string) $raw['title'] : '';
        $content = isset($raw['content']) ? (string) $raw['content'] : '';
        if ($title === '' && $content === '') {
            return null;
        }
        return [
            'title' => $title,
            'content' => $content,
            'saved_gmt' => isset($raw['saved_gmt']) ? (string) $raw['saved_gmt'] : '',
            'base_modified_gmt' => isset($raw['base_modified_gmt']) ? (string) $raw['base_modified_gmt'] : '',
        ];
    }
}

if (!function_exists('hw_ad_chapter_list_for_story')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_ad_chapter_list_for_story($story_id) {
        $q = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => ['publish', 'draft', 'future', 'private'],
            'posts_per_page' => 500,
            'orderby' => 'menu_order title',
            'order' => 'ASC',
            'meta_query' => [['key' => 'story', 'value' => (int) $story_id]],
            'no_found_rows' => true,
        ]);
        $out = [];
        foreach ($q->posts ?: [] as $p) {
            $num = (int) get_post_meta($p->ID, 'chapter_number', true);
            $out[] = [
                'id' => (int) $p->ID,
                'title' => hw_plain_display_text(get_the_title($p)),
                'status' => $p->post_status,
                'menu_order' => (int) $p->menu_order,
                'chapter_number' => $num > 0 ? $num : (int) $p->menu_order,
                'excerpt' => wp_trim_words(wp_strip_all_tags((string) $p->post_content), 24),
                'scheduled' => $p->post_status === 'future' ? get_date_from_gmt($p->post_date_gmt, 'c') : '',
                'released_at' => $p->post_status === 'publish' && $p->post_date_gmt ? get_date_from_gmt($p->post_date_gmt, 'c') : '',
                'created' => get_the_date('M j', $p),
                'edit_url' => get_edit_post_link($p->ID, 'raw'),
                'view_url' => get_permalink($p),
                'gate' => function_exists('hw_publish_gate_chapter') ? hw_publish_gate_chapter($p->ID) : null,
                'volume_id' => function_exists('hw_story_chapter_volume_id') ? hw_story_chapter_volume_id((int) $p->ID) : 0,
                'arc_id' => function_exists('hw_story_chapter_arc_id') ? hw_story_chapter_arc_id((int) $p->ID) : 0,
                'summary' => (string) get_post_meta($p->ID, 'hw_chapter_summary', true),
                'purpose' => (string) get_post_meta($p->ID, 'hw_chapter_purpose', true),
                'pre_note' => (string) get_post_meta($p->ID, 'hw_chapter_pre_note', true),
                'post_note' => (string) get_post_meta($p->ID, 'hw_chapter_post_note', true),
                'poll_question' => (string) get_post_meta($p->ID, 'hw_chapter_poll_question', true),
                'poll_options' => (string) get_post_meta($p->ID, 'hw_chapter_poll_options', true),
                'word_count' => (int) get_post_meta($p->ID, 'hw_chapter_word_count', true),
                'modified_gmt' => (string) $p->post_modified_gmt,
                'has_working_draft' => ($p->post_status === 'publish' && hw_ad_chapter_get_working_draft((int) $p->ID) !== null),
            ];
            $out[array_key_last($out)]['word_count'] = str_word_count(wp_strip_all_tags((string) $p->post_content));
        }
        return $out;
    }
}

function hw_ad_ajax_chapter_get() {
    hw_ad_chapter_require_author();
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    $story_id = (int) get_post_meta($chapter_id, 'story', true);
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid chapter.'], 403);
    }
    $p = get_post($chapter_id);
    if (!$p || $p->post_type !== 'chapter') {
        wp_send_json_error(['message' => 'Invalid chapter.']);
    }
    $working_draft = $p->post_status === 'publish' ? hw_ad_chapter_get_working_draft((int) $p->ID) : null;
    wp_send_json_success(array_merge([
        'id' => (int) $p->ID,
        'title' => hw_plain_display_text(get_the_title($p)),
        'content' => (string) $p->post_content,
        'status' => $p->post_status,
        'chapter_number' => (int) get_post_meta($p->ID, 'chapter_number', true) ?: (int) $p->menu_order,
        'scheduled' => $p->post_status === 'future' ? get_date_from_gmt($p->post_date_gmt, 'Y-m-d\TH:i') : '',
        'volume_id' => function_exists('hw_story_chapter_volume_id') ? hw_story_chapter_volume_id((int) $p->ID) : 0,
        'arc_id' => function_exists('hw_story_chapter_arc_id') ? hw_story_chapter_arc_id((int) $p->ID) : 0,
        'summary' => (string) get_post_meta($p->ID, 'hw_chapter_summary', true),
        'purpose' => (string) get_post_meta($p->ID, 'hw_chapter_purpose', true),
        'pre_note' => (string) get_post_meta($p->ID, 'hw_chapter_pre_note', true),
        'post_note' => (string) get_post_meta($p->ID, 'hw_chapter_post_note', true),
        'poll_question' => (string) get_post_meta($p->ID, 'hw_chapter_poll_question', true),
        'poll_options' => (string) get_post_meta($p->ID, 'hw_chapter_poll_options', true),
        'word_count' => (int) get_post_meta($p->ID, 'hw_chapter_word_count', true),
        'modified_gmt' => (string) $p->post_modified_gmt,
        'working_draft' => $working_draft,
    ], ['word_count' => str_word_count(wp_strip_all_tags((string) $p->post_content))]));
}

function hw_ad_ajax_chapter_list() {
    hw_ad_chapter_require_author();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }
    $health = function_exists('hw_publish_gate_story') ? hw_publish_gate_story($story_id) : null;
    wp_send_json_success([
        'story_id' => $story_id,
        'chapters' => hw_ad_chapter_list_for_story($story_id),
        'story_health' => $health,
    ]);
}

function hw_ad_ajax_chapter_save() {
    hw_ad_chapter_require_author();
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned(get_current_user_id())) {
        wp_send_json_error(['message' => __('Your account is restricted from saving or publishing chapters.', 'default')], 403);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('ad_chapter_save', 30, 60);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }

    $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
    $title_only = isset($_POST['title_only']) && sanitize_text_field(wp_unslash((string) $_POST['title_only'])) === '1';
    $meta_only = isset($_POST['meta_only']) && sanitize_text_field(wp_unslash((string) $_POST['meta_only'])) === '1';
    if ($chapter_id > 0 && $meta_only) {
        $existing = get_post($chapter_id);
        if (!$existing || $existing->post_type !== 'chapter' || !hw_ad_chapter_user_can_edit_story((int) get_post_meta($chapter_id, 'story', true))) {
            wp_send_json_error(['message' => 'Invalid chapter.'], 403);
        }
        $autosave = true; $status = (string) $existing->post_status; $content = (string) $existing->post_content;
        goto hw_ad_chapter_save_meta;
    }
    if ($chapter_id > 0 && $title_only) {
        $existing = get_post($chapter_id);
        if (!$existing || $existing->post_type !== 'chapter' || !hw_ad_chapter_user_can_edit_story((int) get_post_meta($chapter_id, 'story', true))) {
            wp_send_json_error(['message' => 'Invalid chapter.'], 403);
        }
        $named = $title !== '' ? $title : __('Untitled chapter', 'default');
        $renamed = wp_update_post(['ID' => $chapter_id, 'post_title' => $named], true);
        if (is_wp_error($renamed)) {
            wp_send_json_error(['message' => $renamed->get_error_message()]);
        }
        $saved = get_post($chapter_id);
        wp_send_json_success([
            'chapter_id' => $chapter_id,
            'title' => $saved ? (string) $saved->post_title : $named,
            'modified_gmt' => $saved ? (string) $saved->post_modified_gmt : '',
            'word_count' => str_word_count(wp_strip_all_tags((string) ($saved ? $saved->post_content : ''))),
            'status' => $saved ? (string) $saved->post_status : 'draft',
        ]);
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized immediately via hw_story_manager_kses_chapter() / wp_kses_post().
    $posted = isset($_POST['content']) ? wp_unslash((string) $_POST['content']) : '';
    $content = function_exists('hw_story_manager_kses_chapter') ? hw_story_manager_kses_chapter($posted) : wp_kses_post($posted);
    $autosave = isset($_POST['autosave']) && sanitize_text_field(wp_unslash((string) $_POST['autosave'])) === '1';
    $status = isset($_POST['status']) ? sanitize_key((string) wp_unslash($_POST['status'])) : 'draft';
    if (!in_array($status, ['draft', 'publish', 'future'], true)) {
        $status = 'draft';
    }
    $schedule = isset($_POST['schedule']) ? sanitize_text_field(wp_unslash((string) $_POST['schedule'])) : '';
    $postarr = [
        'post_type' => 'chapter',
        'post_title' => $title !== '' ? $title : __('Untitled chapter', 'default'),
        'post_content' => $content,
        'post_status' => $status === 'future' ? 'future' : $status,
        'post_author' => get_current_user_id(),
    ];

    if ($status === 'future') {
        $ts = $schedule !== '' ? strtotime($schedule) : false;
        if (!$ts || $ts <= time()) {
            wp_send_json_error(['message' => 'Schedule a future date/time for scheduled chapters.']);
        }
        $postarr['post_date'] = wp_date('Y-m-d H:i:s', $ts);
        $postarr['post_date_gmt'] = get_gmt_from_date($postarr['post_date']);
    }

    if ($chapter_id > 0) {
        $existing = get_post($chapter_id);
        if (!$existing || $existing->post_type !== 'chapter' || !hw_ad_chapter_user_can_edit_story((int) get_post_meta($chapter_id, 'story', true))) {
            wp_send_json_error(['message' => 'Invalid chapter.'], 403);
        }
        // Refuse to wipe existing manuscript body with an empty save unless explicitly allowed.
        $incoming_empty = trim(wp_strip_all_tags($content)) === '';
        $existing_text = trim(wp_strip_all_tags((string) $existing->post_content));
        $allow_empty = isset($_POST['allow_empty']) && sanitize_text_field(wp_unslash((string) $_POST['allow_empty'])) === '1';
        if ($incoming_empty && $existing_text !== '' && !$allow_empty) {
            wp_send_json_error([
                'message' => __('Save blocked: refusing to overwrite chapter text with an empty body.', 'default'),
                'code' => 'refuse_empty_overwrite',
            ], 400);
        }
        if ($autosave) {
            $base = isset($_POST['base_modified_gmt']) ? sanitize_text_field(wp_unslash((string) $_POST['base_modified_gmt'])) : '';
            $conflict = function_exists('hw_ad_chapter_modified_conflict')
                ? hw_ad_chapter_modified_conflict($chapter_id, $base)
                : true;
            if (is_wp_error($conflict)) {
                $data = $conflict->get_error_data();
                wp_send_json_error([
                    'message' => $conflict->get_error_message(),
                    'code' => 'conflict',
                    'modified_gmt' => is_array($data) ? (string) ($data['modified_gmt'] ?? '') : '',
                ], 409);
            }
            if ($existing->post_status === 'publish') {
                $draft = [
                    'title' => $postarr['post_title'],
                    'content' => $content,
                    'saved_gmt' => gmdate('Y-m-d H:i:s'),
                    'base_modified_gmt' => (string) $existing->post_modified_gmt,
                ];
                update_post_meta($chapter_id, '_hw_chapter_working_draft', $draft);
                wp_send_json_success([
                    'chapter_id' => $chapter_id,
                    'modified_gmt' => (string) $existing->post_modified_gmt,
                    'word_count' => str_word_count(wp_strip_all_tags($content)),
                    'status' => 'publish',
                    'working_draft' => $draft,
                    'working_draft_saved' => true,
                    'live_title' => hw_plain_display_text(get_the_title($existing)),
                    'live_content' => (string) $existing->post_content,
                    'links' => function_exists('hw_story_manager_sync_chapter_mentions')
                        ? hw_story_manager_sync_chapter_mentions($story_id, $chapter_id, $content)
                        : [],
                ]);
            }
            $status = (string) $existing->post_status;
            $postarr['post_status'] = $status === 'future' ? 'future' : $status;
            unset($postarr['post_date'], $postarr['post_date_gmt']);
            $prev_words = (int) get_post_meta($chapter_id, 'hw_chapter_word_count', true);
            $next_words = str_word_count(wp_strip_all_tags($content));
            if ($prev_words === $next_words) {
                $GLOBALS['hw_sm_skip_catalog'] = true;
            }
        }
        $postarr['ID'] = $chapter_id;
        $result = wp_update_post($postarr, true);
        if (!is_wp_error($result) && !$autosave) {
            delete_post_meta($chapter_id, '_hw_chapter_working_draft');
        }
    } else {
        if ($autosave) {
            $status = 'draft';
            $postarr['post_status'] = 'draft';
        }
        $count = count(hw_ad_chapter_list_for_story($story_id));
        $postarr['menu_order'] = $count + 1;
        $result = wp_insert_post($postarr, true);
    }

    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    $chapter_id = (int) $result;
    update_post_meta($chapter_id, 'story', $story_id);
    $num = isset($_POST['chapter_number']) ? absint($_POST['chapter_number']) : (int) get_post_field('menu_order', $chapter_id);
    if ($num > 0) {
        update_post_meta($chapter_id, 'chapter_number', $num);
        wp_update_post(['ID' => $chapter_id, 'menu_order' => $num]);
    }

    if (function_exists('hw_story_assign_chapter_structure') && (array_key_exists('volume_id', $_POST) || array_key_exists('arc_id', $_POST))) {
        $volume_id = isset($_POST['volume_id']) ? absint($_POST['volume_id']) : 0;
        $arc_id = isset($_POST['arc_id']) ? absint($_POST['arc_id']) : 0;
        $struct = hw_story_assign_chapter_structure($chapter_id, $story_id, $volume_id, $arc_id);
        if (is_wp_error($struct)) {
            wp_send_json_error(['message' => $struct->get_error_message()]);
        }
    }

    hw_ad_chapter_save_meta:
    if (array_key_exists('summary', $_POST)) {
        update_post_meta($chapter_id, 'hw_chapter_summary', sanitize_textarea_field(wp_unslash((string) $_POST['summary'])));
    }
    if (array_key_exists('purpose', $_POST)) {
        update_post_meta($chapter_id, 'hw_chapter_purpose', sanitize_textarea_field(wp_unslash((string) $_POST['purpose'])));
    }
    if (array_key_exists('pre_note', $_POST)) {
        update_post_meta($chapter_id, 'hw_chapter_pre_note', mb_substr(sanitize_textarea_field(wp_unslash((string) $_POST['pre_note'])), 0, 2000));
    }
    if (array_key_exists('post_note', $_POST)) {
        update_post_meta($chapter_id, 'hw_chapter_post_note', mb_substr(sanitize_textarea_field(wp_unslash((string) $_POST['post_note'])), 0, 2000));
    }
    if (array_key_exists('poll_question', $_POST)) {
        update_post_meta($chapter_id, 'hw_chapter_poll_question', mb_substr(sanitize_text_field(wp_unslash((string) $_POST['poll_question'])), 0, 240));
    }
    if (array_key_exists('poll_options', $_POST)) {
        update_post_meta($chapter_id, 'hw_chapter_poll_options', mb_substr(sanitize_textarea_field(wp_unslash((string) $_POST['poll_options'])), 0, 900));
    }
    if ($meta_only) { goto hw_ad_chapter_save_done; }
    if (!empty($GLOBALS['hw_sm_skip_catalog'])) {
        unset($GLOBALS['hw_sm_skip_catalog']);
    }

    if (!$autosave && $status === 'publish') {
        if (function_exists('hw_story_trust_rate_limit_action')) {
            $rl = hw_story_trust_rate_limit_action(get_current_user_id(), 'chapter_publish');
            if (is_wp_error($rl)) {
                wp_update_post(['ID' => $chapter_id, 'post_status' => 'draft']);
                wp_send_json_error(['message' => $rl->get_error_message(), 'code' => $rl->get_error_code()]);
            }
        }
        if (function_exists('hw_publish_gate_import_ownership')) {
            $own = hw_publish_gate_import_ownership($story_id);
            if (empty($own['ok'])) {
                wp_update_post(['ID' => $chapter_id, 'post_status' => 'draft']);
                wp_send_json_error([
                    'message' => implode(' ', $own['blockers']),
                    'gate' => $own,
                    'code' => 'import_ownership_required',
                ]);
            }
        }
        if (function_exists('hw_publish_gate_chapter')) {
            $gate = hw_publish_gate_chapter($chapter_id);
            if (!$gate['ok']) {
                wp_update_post(['ID' => $chapter_id, 'post_status' => 'draft']);
                wp_send_json_error(['message' => implode(' ', $gate['blockers']), 'gate' => $gate]);
            }
        }
        if (function_exists('hw_story_trust_update_chapter_fingerprint')) {
            hw_story_trust_update_chapter_fingerprint($chapter_id);
            $dup = function_exists('hw_story_trust_check_near_duplicate')
                ? hw_story_trust_check_near_duplicate($chapter_id)
                : ['hit' => false];
            if (!empty($dup['hit'])) {
                wp_update_post(['ID' => $chapter_id, 'post_status' => 'draft']);
                wp_send_json_error([
                    'message' => __('Possible duplicate content detected. This chapter was saved as a draft pending review.', 'default'),
                    'code' => 'originality_review_required',
                    'duplicate' => $dup,
                ]);
            }
        }
    } elseif (function_exists('hw_story_trust_update_chapter_fingerprint')) {
        hw_story_trust_update_chapter_fingerprint($chapter_id);
    }

    hw_ad_chapter_save_done:
    $saved = get_post($chapter_id);
    wp_send_json_success([
        'chapter_id' => $chapter_id,
        'modified_gmt' => $saved ? (string) $saved->post_modified_gmt : '',
        'word_count' => str_word_count(wp_strip_all_tags((string) ($saved ? $saved->post_content : $content))),
        'status' => $saved ? (string) $saved->post_status : $status,
        'chapters' => hw_ad_chapter_list_for_story($story_id),
        'gate' => function_exists('hw_publish_gate_chapter') ? hw_publish_gate_chapter($chapter_id) : null,
        'ownership_gate' => function_exists('hw_publish_gate_import_ownership') ? hw_publish_gate_import_ownership($story_id) : null,
        'links' => (!$meta_only && function_exists('hw_story_manager_sync_chapter_mentions')) ? hw_story_manager_sync_chapter_mentions($story_id, $chapter_id, (string) ($saved ? $saved->post_content : $content)) : [],
    ]);
}

function hw_ad_ajax_chapter_reorder() {
    hw_ad_chapter_require_author();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }
    $order = isset($_POST['order']) ? array_map('absint', (array) wp_unslash($_POST['order'])) : [];
    $i = 1;
    foreach ($order as $cid) {
        $cid = absint($cid);
        if ($cid <= 0) {
            continue;
        }
        if ((int) get_post_meta($cid, 'story', true) !== $story_id) {
            continue;
        }
        wp_update_post(['ID' => $cid, 'menu_order' => $i]);
        update_post_meta($cid, 'chapter_number', $i);
        $i++;
    }
    wp_send_json_success(['chapters' => hw_ad_chapter_list_for_story($story_id)]);
}

/**
 * Schedule one chapter, clear that schedule, or apply a repeating release rhythm.
 * Does not rewrite chapter text.
 */
function hw_ad_ajax_chapter_release() {
    hw_ad_chapter_require_author();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }
    $op = isset($_POST['op']) ? sanitize_key((string) wp_unslash($_POST['op'])) : '';
    if ($op === 'cadence') {
        $days = isset($_POST['every_days']) ? absint($_POST['every_days']) : 0;
        $days = max(1, min(90, $days));
        $time = isset($_POST['time']) ? sanitize_text_field(wp_unslash((string) $_POST['time'])) : '09:00';
        if (!preg_match('/^\d{2}:\d{2}$/', $time)) {
            $time = '09:00';
        }
        update_post_meta($story_id, 'hw_story_release_every_days', $days);
        update_post_meta($story_id, 'hw_story_release_time', $time);
        $parts = array_map('intval', explode(':', $time));
        $hour = $parts[0];
        $minute = $parts[1] ?? 0;
        $zone = wp_timezone();
        $now = new DateTimeImmutable('now', $zone);
        $cursor = $now;
        foreach (hw_ad_chapter_list_for_story($story_id) as $chapter) {
            $status = (string) ($chapter['status'] ?? '');
            if ($status !== 'publish' && $status !== 'future') {
                continue;
            }
            $stamp = $status === 'future' ? strtotime((string) ($chapter['scheduled'] ?? '')) : false;
            if (!$stamp) {
                $post = get_post((int) $chapter['id']);
                $stamp = $post ? strtotime($post->post_date_gmt . ' GMT') : false;
            }
            if ($stamp) {
                $when = (new DateTimeImmutable('@' . $stamp))->setTimezone($zone);
                if ($when > $cursor) {
                    $cursor = $when;
                }
            }
        }
        $scheduled = 0;
        foreach (hw_ad_chapter_list_for_story($story_id) as $chapter) {
            if ((string) ($chapter['status'] ?? '') === 'publish') {
                continue;
            }
            $cursor = $cursor->modify('+' . $days . ' days')->setTime($hour, $minute, 0);
            if ($cursor <= $now) {
                $cursor = $now->modify('+' . $days . ' days')->setTime($hour, $minute, 0);
            }
            $local = $cursor->format('Y-m-d H:i:s');
            $updated = wp_update_post([
                'ID' => (int) $chapter['id'],
                'post_status' => 'future',
                'post_date' => $local,
                'post_date_gmt' => get_gmt_from_date($local),
            ], true);
            if (!is_wp_error($updated)) {
                $scheduled++;
            }
        }
        wp_send_json_success([
            'every_days' => $days,
            'time' => $time,
            'scheduled' => $scheduled,
            'chapters' => hw_ad_chapter_list_for_story($story_id),
        ]);
    }

    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    if ((int) get_post_meta($chapter_id, 'story', true) !== $story_id) {
        wp_send_json_error(['message' => 'Invalid chapter.'], 403);
    }
    $existing = get_post($chapter_id);
    if (!$existing || $existing->post_type !== 'chapter') {
        wp_send_json_error(['message' => 'Invalid chapter.']);
    }
    if ($op === 'clear') {
        $cleared = wp_update_post([
            'ID' => $chapter_id,
            'post_status' => 'draft',
        ], true);
        if (is_wp_error($cleared)) {
            wp_send_json_error(['message' => $cleared->get_error_message()]);
        }
        wp_send_json_success(['chapter_id' => $chapter_id, 'status' => 'draft']);
    }
    if ($op !== 'set') {
        wp_send_json_error(['message' => 'Unknown release action.']);
    }
    $schedule = isset($_POST['schedule']) ? sanitize_text_field(wp_unslash((string) $_POST['schedule'])) : '';
    $ts = $schedule !== '' ? strtotime($schedule) : false;
    if (!$ts || $ts <= time()) {
        wp_send_json_error(['message' => 'Choose a release time in the future.']);
    }
    $local = wp_date('Y-m-d H:i:s', $ts);
    $updated = wp_update_post([
        'ID' => $chapter_id,
        'post_status' => 'future',
        'post_date' => $local,
        'post_date_gmt' => get_gmt_from_date($local),
    ], true);
    if (is_wp_error($updated)) {
        wp_send_json_error(['message' => $updated->get_error_message()]);
    }
    wp_send_json_success([
        'chapter_id' => $chapter_id,
        'status' => 'future',
        'scheduled' => get_date_from_gmt(get_gmt_from_date($local), 'c'),
    ]);
}

function hw_ad_ajax_chapter_delete() {
    hw_ad_chapter_require_author();
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    $story_id = (int) get_post_meta($chapter_id, 'story', true);
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid chapter.'], 403);
    }
    wp_trash_post($chapter_id);
    wp_send_json_success(['chapters' => hw_ad_chapter_list_for_story($story_id)]);
}

function hw_ad_ajax_chapter_duplicate() {
    hw_ad_chapter_require_author();
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    $story_id = (int) get_post_meta($chapter_id, 'story', true);
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid chapter.'], 403);
    }
    $source = get_post($chapter_id);
    if (!$source || $source->post_type !== 'chapter') {
        wp_send_json_error(['message' => 'Invalid chapter.']);
    }
    $title = trim((string) $source->post_title);
    $copy_title = $title !== '' ? $title . ' (copy)' : __('Untitled chapter', 'default');
    $new_id = wp_insert_post([
        'post_type' => 'chapter',
        'post_status' => 'draft',
        'post_title' => $copy_title,
        'post_content' => (string) $source->post_content,
        'post_author' => get_current_user_id(),
        'menu_order' => (int) $source->menu_order,
    ], true);
    if (is_wp_error($new_id) || !$new_id) {
        wp_send_json_error(['message' => 'Could not duplicate the chapter.']);
    }
    $new_id = (int) $new_id;
    update_post_meta($new_id, 'story', $story_id);
    foreach (['chapter_volume_id', 'chapter_arc_id', 'hw_chapter_summary', 'hw_chapter_purpose'] as $key) {
        $value = get_post_meta($chapter_id, $key, true);
        if ($value !== '' && $value !== false && $value !== null) {
            update_post_meta($new_id, $key, $value);
        }
    }
    update_post_meta($new_id, 'hw_chapter_word_count', str_word_count(wp_strip_all_tags((string) $source->post_content)));

    $ids = [];
    foreach (hw_ad_chapter_list_for_story($story_id) as $chapter) {
        $id = (int) ($chapter['id'] ?? 0);
        if ($id > 0 && $id !== $new_id) {
            $ids[] = $id;
        }
    }
    $pos = array_search($chapter_id, $ids, true);
    if ($pos === false) {
        $ids[] = $new_id;
    } else {
        array_splice($ids, $pos + 1, 0, [$new_id]);
    }
    $i = 1;
    foreach ($ids as $cid) {
        wp_update_post(['ID' => $cid, 'menu_order' => $i]);
        update_post_meta($cid, 'chapter_number', $i);
        $i++;
    }
    wp_send_json_success([
        'chapter_id' => $new_id,
        'chapters' => hw_ad_chapter_list_for_story($story_id),
    ]);
}

function hw_ad_ajax_chapter_import_parse() {
    hw_ad_chapter_require_author();
    if (function_exists('hw_account_email_is_verified') && !hw_account_email_is_verified(get_current_user_id())) {
        wp_send_json_error([
            'code' => 'email_unverified',
            'message' => function_exists('hw_account_email_verification_required_message')
                ? hw_account_email_verification_required_message()
                : __('Confirm your email before importing.', 'default'),
        ], 403);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('ad_chapter_import_parse', 12, 60);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }

    if (function_exists('hw_import_ensure_parsers')) {
        hw_import_ensure_parsers();
    } elseif (is_readable(__DIR__ . '/HearthWriteImportParsers.php')) {
        require_once __DIR__ . '/HearthWriteImportParsers.php';
    }
    if (!function_exists('hw_import_parse_text') || !function_exists('hw_import_parse_file')) {
        wp_send_json_error(['message' => 'Import parsers unavailable.']);
    }

    $parsed = null;
    $url = isset($_POST['url']) ? esc_url_raw(wp_unslash((string) $_POST['url'])) : '';
    if ($url !== '' && preg_match('#^https?://#i', $url)) {
        if (!function_exists('hw_import_parse_url')) {
            $url_mod = __DIR__ . '/HearthWriteImportUrl.php';
            if (is_readable($url_mod)) {
                require_once $url_mod;
            }
        }
        if (!function_exists('hw_import_parse_url')) {
            wp_send_json_error(['message' => 'URL import unavailable.']);
        }
        $parsed = hw_import_parse_url($url, ['fill_bodies' => false]);
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- temp upload path validated by is_uploaded_file().
    } elseif (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
        $name = isset($_FILES['file']['name']) ? sanitize_file_name(wp_unslash((string) $_FILES['file']['name'])) : 'upload.txt';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- temp upload path validated by is_uploaded_file() above.
        $parsed = hw_import_parse_file($_FILES['file']['tmp_name'], $name);
    } else {
        $text = isset($_POST['text']) ? sanitize_textarea_field(wp_unslash((string) $_POST['text'])) : '';
        $text = trim($text);
        if ($text === '') {
            wp_send_json_error(['message' => 'Paste text, upload a file, or enter a URL.']);
        }
        $parsed = hw_import_parse_text($text);
    }

    if (!is_array($parsed) || empty($parsed['chapters']) || !is_array($parsed['chapters'])) {
        wp_send_json_error([
            'message' => 'No chapters detected. Try a clearer URL, headings like “Chapter 1”, or another file.',
            'warnings' => is_array($parsed) ? ($parsed['warnings'] ?? []) : [],
        ]);
    }

    $preview = [];
    foreach ($parsed['chapters'] as $ch) {
        $preview[] = [
            'title' => (string) ($ch['title'] ?? 'Untitled'),
            'word_count' => (int) ($ch['word_count'] ?? 0),
            'order' => (int) ($ch['order'] ?? 0),
            'body_fetched' => !empty($ch['body_fetched']) || (int) ($ch['word_count'] ?? 0) > 0,
            'needs_review' => !empty($ch['needs_review']),
        ];
    }

    $token = wp_generate_password(20, false, false);
    set_transient('hw_ad_chapter_import_' . $token, [
        'user_id' => get_current_user_id(),
        'story_id' => $story_id,
        'chapters' => $parsed['chapters'],
        'warnings' => $parsed['warnings'] ?? [],
        'source_type' => $parsed['source_type'] ?? 'paste',
        'platform' => $parsed['platform'] ?? '',
        'source_url' => $parsed['source_url'] ?? $url,
        'quality_tier' => $parsed['quality_tier'] ?? '',
        'parsed' => $parsed,
    ], 30 * MINUTE_IN_SECONDS);

    $pending = (int) ($parsed['bodies_pending'] ?? 0);
    wp_send_json_success([
        'token' => $token,
        'chapters' => $preview,
        'count' => count($preview),
        'warnings' => $parsed['warnings'] ?? [],
        'bodies_pending' => $pending,
        'bodies_total' => count($preview),
        'platform' => $parsed['platform'] ?? '',
        'quality_tier' => $parsed['quality_tier'] ?? '',
        'source_url' => $parsed['source_url'] ?? $url,
        'source_type' => $parsed['source_type'] ?? '',
    ]);
}

function hw_ad_ajax_chapter_import_fetch_chunk() {
    hw_ad_chapter_require_author();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('ad_chapter_import_chunk', 60, 60);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash((string) $_POST['token'])) : '';
    if (!hw_ad_chapter_user_can_edit_story($story_id) || $token === '') {
        wp_send_json_error(['message' => 'Invalid import.'], 403);
    }
    if (function_exists('hw_import_ensure_parsers')) {
        hw_import_ensure_parsers();
    }
    if (!function_exists('hw_import_url_fill_bodies')) {
        wp_send_json_error(['message' => 'URL import unavailable.']);
    }
    $payload = get_transient('hw_ad_chapter_import_' . $token);
    if (!is_array($payload)
        || (int) ($payload['user_id'] ?? 0) !== get_current_user_id()
        || (int) ($payload['story_id'] ?? 0) !== $story_id
    ) {
        wp_send_json_error(['message' => 'Import expired. Detect chapters again.']);
    }
    $parsed = isset($payload['parsed']) && is_array($payload['parsed'])
        ? $payload['parsed']
        : [
            'chapters' => $payload['chapters'] ?? [],
            'platform' => $payload['platform'] ?? '',
            'quality_tier' => $payload['quality_tier'] ?? '',
            'warnings' => $payload['warnings'] ?? [],
        ];
    $parsed = hw_import_url_fill_bodies($parsed, function_exists('hw_import_url_chunk_size') ? hw_import_url_chunk_size() : 5);
    if (function_exists('hw_import_url_persist_bodies')) {
        $parsed = hw_import_url_persist_bodies($parsed, get_current_user_id(), $token);
    }
    $payload['parsed'] = $parsed;
    $payload['chapters'] = $parsed['chapters'] ?? [];
    $payload['warnings'] = $parsed['warnings'] ?? [];
    set_transient('hw_ad_chapter_import_' . $token, $payload, 30 * MINUTE_IN_SECONDS);

    $pending = (int) ($parsed['bodies_pending'] ?? 0);
    $total = count($payload['chapters']);
    $preview = [];
    foreach ($payload['chapters'] as $ch) {
        $preview[] = [
            'title' => (string) ($ch['title'] ?? 'Untitled'),
            'word_count' => (int) ($ch['word_count'] ?? 0),
            'order' => (int) ($ch['order'] ?? 0),
            'body_fetched' => !empty($ch['body_fetched']) || (int) ($ch['word_count'] ?? 0) > 0,
            'needs_review' => !empty($ch['needs_review']),
        ];
    }
    wp_send_json_success([
        'token' => $token,
        'chapters' => $preview,
        'bodies_pending' => $pending,
        'bodies_total' => $total,
        'bodies_done' => max(0, $total - $pending),
        'complete' => $pending <= 0,
        'warnings' => $payload['warnings'],
    ]);
}

/**
 * Commit parsed chapters onto the current story as drafts.
 */
function hw_ad_ajax_chapter_import_commit() {
    hw_ad_chapter_require_author();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('ad_chapter_import_commit', 8, 60);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash((string) $_POST['token'])) : '';
    if (!hw_ad_chapter_user_can_edit_story($story_id) || $token === '') {
        wp_send_json_error(['message' => 'Invalid import.'], 403);
    }

    $payload = get_transient('hw_ad_chapter_import_' . $token);
    if (!is_array($payload)
        || (int) ($payload['user_id'] ?? 0) !== get_current_user_id()
        || (int) ($payload['story_id'] ?? 0) !== $story_id
        || empty($payload['chapters'])
        || !is_array($payload['chapters'])
    ) {
        wp_send_json_error(['message' => 'Import expired. Detect chapters again.']);
    }

    if (function_exists('hw_import_ensure_parsers')) {
        hw_import_ensure_parsers();
    } elseif (is_readable(__DIR__ . '/HearthWriteImportParsers.php')) {
        require_once __DIR__ . '/HearthWriteImportParsers.php';
    }

    if (!empty($payload['parsed']) && is_array($payload['parsed']) && function_exists('hw_import_url_hydrate_bodies')) {
        $payload['parsed'] = hw_import_url_hydrate_bodies($payload['parsed']);
        $payload['chapters'] = $payload['parsed']['chapters'] ?? $payload['chapters'];
    }

    $existing = hw_ad_chapter_list_for_story($story_id);
    $next_num = count($existing) + 1;
    $created = 0;
    $user_id = get_current_user_id();

    foreach ($payload['chapters'] as $ch) {
        $title = sanitize_text_field((string) ($ch['title'] ?? ''));
        $content = function_exists('hw_import_sanitize_html')
            ? hw_import_sanitize_html((string) ($ch['content'] ?? ''))
            : wp_kses_post((string) ($ch['content'] ?? ''));
        if (trim(wp_strip_all_tags($content)) === '') {
            continue;
        }
        if ($title === '' && $content === '') {
            continue;
        }
        $ch_id = wp_insert_post([
            'post_type' => 'chapter',
            'post_status' => 'draft',
            'post_title' => $title !== '' ? $title : sprintf(__('Imported chapter %d', 'default'), $next_num),
            'post_content' => $content,
            'post_author' => $user_id,
            'menu_order' => $next_num,
        ], true);
        if (is_wp_error($ch_id) || !$ch_id) {
            continue;
        }
        $ch_id = (int) $ch_id;
        update_post_meta($ch_id, 'story', $story_id);
        update_post_meta($ch_id, 'chapter_number', $next_num);
        if (!empty($ch['word_count'])) {
            update_post_meta($ch_id, 'hw_chapter_word_count', (int) $ch['word_count']);
        }
        update_post_meta($ch_id, 'hw_import_source_title', $title);
        if (!empty($ch['source_url'])) {
            update_post_meta($ch_id, 'hw_import_source_url', esc_url_raw((string) $ch['source_url']));
        }
        if (!empty($ch['needs_review'])) {
            update_post_meta($ch_id, 'hw_import_needs_review', '1');
        }
        if (function_exists('hw_story_trust_update_chapter_fingerprint')) {
            hw_story_trust_update_chapter_fingerprint($ch_id);
        }
        $next_num++;
        $created++;
    }

        if ($created < 1) {
            wp_send_json_error([
                'code' => 'empty_chapters',
                'message' => __('No chapters with text were imported. Re-detect after bodies finish downloading.', 'default'),
            ], 400);
        }

        // Stamp story-level provenance when chapters-panel URL import runs.
    if ($created > 0) {
        if (!get_post_meta($story_id, 'hw_import_source_type', true) && !empty($payload['source_type'])) {
            update_post_meta($story_id, 'hw_import_source_type', sanitize_key((string) $payload['source_type']));
        }
        if (!empty($payload['source_url']) && !get_post_meta($story_id, 'hw_import_source_url', true)) {
            update_post_meta($story_id, 'hw_import_source_url', esc_url_raw((string) $payload['source_url']));
        }
        if (!empty($payload['platform']) && !get_post_meta($story_id, 'hw_import_platform', true)) {
            update_post_meta($story_id, 'hw_import_platform', sanitize_key((string) $payload['platform']));
        }
        if (!empty($payload['quality_tier'])) {
            update_post_meta($story_id, 'hw_import_quality_tier', sanitize_key((string) $payload['quality_tier']));
        }
        if (!get_post_meta($story_id, 'hw_create_story_mode', true) && !empty($payload['source_type'])) {
            update_post_meta($story_id, 'hw_create_story_mode', 'import');
            if (!get_post_meta($story_id, 'hw_import_ownership_status', true)) {
                update_post_meta($story_id, 'hw_import_ownership_status', 'unverified');
            }
            if (function_exists('hw_publish_gate_import_ownership')) {
                $own = hw_publish_gate_import_ownership($story_id);
                update_post_meta($story_id, 'hw_import_publish_gate', (string) ($own['gate'] ?? 'review_required'));
            }
        }
    }

    delete_transient('hw_ad_chapter_import_' . $token);

    wp_send_json_success([
        'created' => $created,
        'chapters' => hw_ad_chapter_list_for_story($story_id),
        'message' => sprintf(
            /* translators: %d: number of chapters */
            _n('%d chapter imported as draft.', '%d chapters imported as drafts.', $created, 'default'),
            $created
        ),
    ]);
}

function hw_ad_ajax_structure_list() {
    hw_ad_chapter_require_author();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }
    if (!function_exists('hw_story_structure_tree_for_studio')) {
        wp_send_json_error(['message' => 'Structure module unavailable.']);
    }
    wp_send_json_success([
        'structure' => hw_story_structure_tree_for_studio($story_id),
        'chapters' => hw_ad_chapter_list_for_story($story_id),
    ]);
}

function hw_ad_ajax_volume_save() {
    hw_ad_chapter_require_author();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }
    if (!function_exists('hw_story_save_volume')) {
        wp_send_json_error(['message' => 'Structure module unavailable.']);
    }
    $result = hw_story_save_volume($story_id, [
        'id' => isset($_POST['volume_id']) ? absint($_POST['volume_id']) : 0,
        'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '',
        'number' => isset($_POST['number']) ? absint($_POST['number']) : 1,
        'description' => isset($_POST['description']) ? sanitize_textarea_field(wp_unslash((string) $_POST['description'])) : '',
    ]);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    wp_send_json_success([
        'volume' => $result,
        'structure' => hw_story_structure_tree_for_studio($story_id),
    ]);
}

function hw_ad_ajax_volume_delete() {
    hw_ad_chapter_require_author();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $volume_id = isset($_POST['volume_id']) ? absint($_POST['volume_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }
    if (!function_exists('hw_story_delete_volume')) {
        wp_send_json_error(['message' => 'Structure module unavailable.']);
    }
    $result = hw_story_delete_volume($story_id, $volume_id);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    wp_send_json_success([
        'structure' => hw_story_structure_tree_for_studio($story_id),
        'chapters' => hw_ad_chapter_list_for_story($story_id),
    ]);
}

function hw_ad_ajax_arc_save() {
    hw_ad_chapter_require_author();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }
    if (!function_exists('hw_story_save_arc')) {
        wp_send_json_error(['message' => 'Structure module unavailable.']);
    }
    $result = hw_story_save_arc($story_id, [
        'id' => isset($_POST['arc_id']) ? absint($_POST['arc_id']) : 0,
        'volume_id' => isset($_POST['volume_id']) ? absint($_POST['volume_id']) : 0,
        'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '',
        'number' => isset($_POST['number']) ? absint($_POST['number']) : 1,
        'description' => isset($_POST['description']) ? sanitize_textarea_field(wp_unslash((string) $_POST['description'])) : '',
    ]);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    wp_send_json_success([
        'arc' => $result,
        'structure' => hw_story_structure_tree_for_studio($story_id),
    ]);
}

function hw_ad_ajax_arc_delete() {
    hw_ad_chapter_require_author();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $arc_id = isset($_POST['arc_id']) ? absint($_POST['arc_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }
    if (!function_exists('hw_story_delete_arc')) {
        wp_send_json_error(['message' => 'Structure module unavailable.']);
    }
    $result = hw_story_delete_arc($story_id, $arc_id);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    wp_send_json_success([
        'structure' => hw_story_structure_tree_for_studio($story_id),
        'chapters' => hw_ad_chapter_list_for_story($story_id),
    ]);
}

function hw_ad_ajax_chapter_assign_structure() {
    hw_ad_chapter_require_author();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }
    if (!function_exists('hw_story_assign_chapter_structure')) {
        wp_send_json_error(['message' => 'Structure module unavailable.']);
    }
    $volume_id = isset($_POST['volume_id']) ? absint($_POST['volume_id']) : 0;
    $arc_id = isset($_POST['arc_id']) ? absint($_POST['arc_id']) : 0;
    $result = hw_story_assign_chapter_structure($chapter_id, $story_id, $volume_id, $arc_id);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    wp_send_json_success([
        'structure' => hw_story_structure_tree_for_studio($story_id),
        'chapters' => hw_ad_chapter_list_for_story($story_id),
    ]);
}


if (!function_exists('hw_ad_chapter_publish_working_draft')) {
    /**
     * Auto-snapshot the current live published chapter, promote buffered working draft
     * to live post_content/post_title, and clear _hw_chapter_working_draft.
     *
     * @return array<string,mixed>|WP_Error
     */
    function hw_ad_chapter_publish_working_draft(int $chapter_id, int $story_id, ?string $title_override = null, ?string $content_override = null) {
        $existing = get_post($chapter_id);
        if (!$existing || $existing->post_type !== 'chapter' || (int) get_post_meta($chapter_id, 'story', true) !== $story_id) {
            return new WP_Error('invalid_chapter', __('Invalid chapter.', 'default'), ['status' => 403]);
        }
        if ($existing->post_status !== 'publish') {
            return new WP_Error('not_published', __('Only published chapters use a working draft buffer.', 'default'), ['status' => 400]);
        }
        $draft = hw_ad_chapter_get_working_draft($chapter_id);
        $raw_title = $title_override !== null ? sanitize_text_field($title_override) : ($draft['title'] ?? '');
        $raw_content = $content_override !== null
            ? (function_exists('hw_story_manager_kses_chapter') ? hw_story_manager_kses_chapter($content_override) : wp_kses_post($content_override))
            : ($draft['content'] ?? '');
        if ($draft === null && $content_override === null) {
            return new WP_Error('no_working_draft', __('No draft changes to publish.', 'default'), ['status' => 404]);
        }
        $incoming_empty = trim(wp_strip_all_tags($raw_content)) === '';
        $existing_text = trim(wp_strip_all_tags((string) $existing->post_content));
        if ($incoming_empty && $existing_text !== '') {
            return new WP_Error('refuse_empty_overwrite', __('Save blocked: refusing to overwrite chapter text with an empty body.', 'default'), ['status' => 400]);
        }

        // Snapshot current live chapter before promoting draft edits.
        $live_content = (string) $existing->post_content;
        $live_title = hw_plain_display_text(get_the_title($existing));
        $snapshot = [
            'id' => 'snap_' . gmdate('YmdHis') . '_' . substr(wp_generate_password(6, false, false), 0, 6),
            'label' => __('Before live update', 'default'),
            'title' => mb_substr($live_title, 0, 200),
            'content' => $live_content,
            'word_count' => str_word_count(wp_strip_all_tags($live_content)),
            'created_gmt' => gmdate('Y-m-d H:i:s'),
        ];
        $snapshots = function_exists('hw_story_manager_read_snapshots')
            ? hw_story_manager_read_snapshots($chapter_id)
            : (is_array(get_post_meta($chapter_id, '_hw_chapter_snapshots', true)) ? get_post_meta($chapter_id, '_hw_chapter_snapshots', true) : []);
        array_unshift($snapshots, $snapshot);
        if (count($snapshots) > 30) {
            $snapshots = array_slice($snapshots, 0, 30);
        }
        update_post_meta($chapter_id, '_hw_chapter_snapshots', $snapshots);

        $next_title = $raw_title !== '' ? $raw_title : ($live_title !== '' ? $live_title : __('Untitled chapter', 'default'));
        $updated = wp_update_post([
            'ID' => $chapter_id,
            'post_title' => $next_title,
            'post_content' => $raw_content,
        ], true);
        if (is_wp_error($updated)) {
            return $updated;
        }
        delete_post_meta($chapter_id, '_hw_chapter_working_draft');
        $word_count = str_word_count(wp_strip_all_tags($raw_content));
        update_post_meta($chapter_id, 'hw_chapter_word_count', $word_count);
        if (function_exists('hw_story_trust_update_chapter_fingerprint')) {
            hw_story_trust_update_chapter_fingerprint($chapter_id);
        }
        $saved = get_post($chapter_id);
        return [
            'chapter_id' => $chapter_id,
            'title' => $saved ? hw_plain_display_text(get_the_title($saved)) : $next_title,
            'content' => $saved ? (string) $saved->post_content : $raw_content,
            'modified_gmt' => $saved ? (string) $saved->post_modified_gmt : '',
            'word_count' => $word_count,
            'status' => $saved ? (string) $saved->post_status : 'publish',
            'working_draft' => null,
            'snapshot' => [
                'id' => $snapshot['id'],
                'label' => $snapshot['label'],
                'title' => $snapshot['title'],
                'word_count' => $snapshot['word_count'],
                'created_gmt' => $snapshot['created_gmt'],
            ],
            'chapters' => hw_ad_chapter_list_for_story($story_id),
            'links' => function_exists('hw_story_manager_sync_chapter_mentions')
                ? hw_story_manager_sync_chapter_mentions($story_id, $chapter_id, $raw_content)
                : [],
        ];
    }
}

if (!function_exists('hw_ad_chapter_discard_working_draft')) {
    /**
     * Discard buffered working draft edits and return the current live chapter state.
     *
     * @return array<string,mixed>|WP_Error
     */
    function hw_ad_chapter_discard_working_draft(int $chapter_id, int $story_id) {
        $existing = get_post($chapter_id);
        if (!$existing || $existing->post_type !== 'chapter' || (int) get_post_meta($chapter_id, 'story', true) !== $story_id) {
            return new WP_Error('invalid_chapter', __('Invalid chapter.', 'default'), ['status' => 403]);
        }
        delete_post_meta($chapter_id, '_hw_chapter_working_draft');
        $live_content = (string) $existing->post_content;
        return [
            'chapter_id' => $chapter_id,
            'title' => hw_plain_display_text(get_the_title($existing)),
            'content' => $live_content,
            'modified_gmt' => (string) $existing->post_modified_gmt,
            'word_count' => str_word_count(wp_strip_all_tags($live_content)),
            'status' => (string) $existing->post_status,
            'working_draft' => null,
            'chapters' => hw_ad_chapter_list_for_story($story_id),
        ];
    }
}

function hw_ad_ajax_chapter_publish_working_draft() {
    hw_ad_chapter_require_author();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }
    $title_override = array_key_exists('title', $_POST) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : null;
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized inside hw_ad_chapter_publish_working_draft().
    $content_override = array_key_exists('content', $_POST) ? (string) wp_unslash($_POST['content']) : null;
    $result = hw_ad_chapter_publish_working_draft($chapter_id, $story_id, $title_override, $content_override);
    if (is_wp_error($result)) {
        $data = $result->get_error_data();
        $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 400;
        wp_send_json_error(['message' => $result->get_error_message(), 'code' => $result->get_error_code()], $status);
    }
    wp_send_json_success($result);
}

function hw_ad_ajax_chapter_discard_working_draft() {
    hw_ad_chapter_require_author();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    if (!hw_ad_chapter_user_can_edit_story($story_id)) {
        wp_send_json_error(['message' => 'Invalid story.'], 403);
    }
    $result = hw_ad_chapter_discard_working_draft($chapter_id, $story_id);
    if (is_wp_error($result)) {
        $data = $result->get_error_data();
        $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 400;
        wp_send_json_error(['message' => $result->get_error_message(), 'code' => $result->get_error_code()], $status);
    }
    wp_send_json_success($result);
}

add_action('wp_ajax_hw_ad_chapter_publish_working_draft', 'hw_ad_ajax_chapter_publish_working_draft');
add_action('wp_ajax_hw_ad_chapter_discard_working_draft', 'hw_ad_ajax_chapter_discard_working_draft');
