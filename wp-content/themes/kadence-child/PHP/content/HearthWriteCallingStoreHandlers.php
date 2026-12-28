<?php
/**
 * Split module from HearthWriteCallingStore.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_hw_calling_post_peer', static function () {
    if (!check_ajax_referer('hw_quest_board', 'nonce', false)) {
        wp_send_json_error(['message' => __('Invalid session.', 'default')], 403);
    }
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in to post.', 'default')], 401);
    }
    $result = hw_calling_create_peer($uid, [
        'template_key' => isset($_POST['template_key']) ? sanitize_key(wp_unslash((string) $_POST['template_key'])) : '',
        'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '',
        'brief' => isset($_POST['brief']) ? sanitize_textarea_field(wp_unslash((string) $_POST['brief'])) : '',
        'reward_coins' => isset($_POST['reward_coins']) ? absint($_POST['reward_coins']) : 0,
        'story_id' => isset($_POST['story_id']) ? absint($_POST['story_id']) : 0,
        'community_id' => isset($_POST['community_id']) ? absint($_POST['community_id']) : 0,
        'reward_xp' => isset($_POST['reward_xp']) ? absint($_POST['reward_xp']) : 0,
        'slots' => isset($_POST['slots']) ? absint($_POST['slots']) : 1,
        'scope_spec' => isset($_POST['scope_spec']) ? sanitize_text_field(wp_unslash((string) $_POST['scope_spec'])) : '',
        'turnaround_days' => isset($_POST['turnaround_days']) ? absint($_POST['turnaround_days']) : 0,
        'revisions' => isset($_POST['revisions']) ? sanitize_text_field(wp_unslash((string) $_POST['revisions'])) : '',
        'content_notes' => isset($_POST['content_notes']) ? sanitize_text_field(wp_unslash((string) $_POST['content_notes'])) : '',
        'sample_title' => isset($_POST['sample_title']) ? sanitize_text_field(wp_unslash((string) $_POST['sample_title'])) : '',
        'sample_text' => isset($_POST['sample_text']) ? sanitize_textarea_field(wp_unslash((string) $_POST['sample_text'])) : '',
        'focus_questions' => isset($_POST['focus_questions']) ? sanitize_textarea_field(wp_unslash((string) $_POST['focus_questions'])) : '',
        'deliverables' => isset($_POST['deliverables']) ? sanitize_textarea_field(wp_unslash((string) $_POST['deliverables'])) : '',
        'no_ai' => !empty($_POST['no_ai']) ? 1 : 0,
        'confidential' => !empty($_POST['confidential']) ? 1 : 0,
        'commercial_rights' => !empty($_POST['commercial_rights']) ? 1 : 0,
    ]);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => $result['message'] ?? __('Post failed.', 'default')]);
    }
    wp_send_json_success([
        'message' => $result['message'],
        'calling_id' => $result['calling_id'] ?? 0,
        'redirect' => function_exists('hw_quest_board_url')
            ? hw_quest_board_url(['calling' => 'peer_' . (int) ($result['calling_id'] ?? 0)])
            : '',
        'wallet' => function_exists('hw_hearthcoin_wallet_summary') ? hw_hearthcoin_wallet_summary($uid) : null,
        'standing' => function_exists('hw_calling_standing_summary') ? hw_calling_standing_summary($uid) : null,
    ]);
});

add_action('wp_ajax_hw_calling_story_sample', static function () {
    if (!check_ajax_referer('hw_quest_board', 'nonce', false)) {
        wp_send_json_error(['message' => __('Invalid session.', 'default')], 403);
    }
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $story = $story_id > 0 ? get_post($story_id) : null;
    if (!$story || $story->post_type !== 'story') {
        wp_send_json_error(['message' => __('Story not found.', 'default')], 404);
    }
    if ((int) $story->post_author !== $uid && !current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('You can only pull samples from your own stories.', 'default')], 403);
    }
    $chapters = get_posts([
        'post_type' => 'chapter',
        'post_status' => ['publish', 'draft', 'private'],
        'posts_per_page' => 1,
        'orderby' => ['menu_order' => 'ASC', 'date' => 'ASC'],
        'meta_query' => [[
            'key' => 'story',
            'value' => $story_id,
            'compare' => '=',
        ]],
    ]);
    if (empty($chapters) || !($chapters[0] instanceof WP_Post)) {
        wp_send_json_error(['message' => __('No chapters found on this story yet.', 'default')]);
    }
    $ch = $chapters[0];
    $raw = wp_strip_all_tags((string) $ch->post_content);
    $raw = preg_replace("/\r\n|\r/", "\n", $raw);
    $raw = preg_replace("/\n{3,}/", "\n\n", (string) $raw);
    $words = preg_split('/(\s+)/u', trim((string) $raw), -1, PREG_SPLIT_DELIM_CAPTURE);
    $excerpt = '';
    $word_count = 0;
    if (is_array($words)) {
        foreach ($words as $tok) {
            if (trim($tok) !== '') {
                $word_count++;
                if ($word_count > 380) {
                    $excerpt = rtrim($excerpt) . '…';
                    break;
                }
            }
            $excerpt .= $tok;
        }
    }
    wp_send_json_success([
        'sample_title' => get_the_title($ch),
        'sample_text' => trim($excerpt),
    ]);
});

add_action('wp_ajax_hw_calling_claim_peer', static function () {
    if (!check_ajax_referer('hw_quest_board', 'nonce', false)) {
        wp_send_json_error(['message' => __('Invalid session.', 'default')], 403);
    }
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in to accept.', 'default')], 401);
    }
    $calling_id = isset($_POST['calling_id']) ? absint($_POST['calling_id']) : 0;
    $result = hw_calling_claim_peer($uid, $calling_id);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => $result['message'] ?? __('Could not accept.', 'default')]);
    }
    wp_send_json_success([
        'message' => $result['message'],
        'claim_id' => $result['claim_id'] ?? 0,
        'redirect' => function_exists('hw_quest_board_url') ? hw_quest_board_url(['view' => 'mine']) : '',
    ]);
});

add_action('wp_ajax_hw_calling_submit_peer', static function () {
    if (!check_ajax_referer('hw_quest_board', 'nonce', false)) {
        wp_send_json_error(['message' => __('Invalid session.', 'default')], 403);
    }
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in.', 'default')], 401);
    }
    $claim_id = isset($_POST['claim_id']) ? absint($_POST['claim_id']) : 0;
    $evidence = isset($_POST['evidence']) ? sanitize_textarea_field(wp_unslash((string) $_POST['evidence'])) : '';
    $result = hw_calling_submit_peer_claim($uid, $claim_id, $evidence);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => $result['message'] ?? __('Submit failed.', 'default')]);
    }
    wp_send_json_success(['message' => $result['message']]);
});

add_action('wp_ajax_hw_calling_accept_peer', static function () {
    if (!check_ajax_referer('hw_quest_board', 'nonce', false)) {
        wp_send_json_error(['message' => __('Invalid session.', 'default')], 403);
    }
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in.', 'default')], 401);
    }
    $claim_id = isset($_POST['claim_id']) ? absint($_POST['claim_id']) : 0;
    $result = hw_calling_accept_peer_claim($uid, $claim_id);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => $result['message'] ?? __('Accept failed.', 'default')]);
    }
    wp_send_json_success([
        'message' => $result['message'],
        'standing' => function_exists('hw_calling_standing_summary') ? hw_calling_standing_summary($uid) : null,
        'wallet' => function_exists('hw_hearthcoin_wallet_summary') ? hw_hearthcoin_wallet_summary($uid) : null,
    ]);
});

add_action('wp_ajax_hw_calling_reject_peer', static function () {
    if (!check_ajax_referer('hw_quest_board', 'nonce', false)) {
        wp_send_json_error(['message' => __('Invalid session.', 'default')], 403);
    }
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in.', 'default')], 401);
    }
    $claim_id = isset($_POST['claim_id']) ? absint($_POST['claim_id']) : 0;
    $reason = isset($_POST['reason']) ? sanitize_key(wp_unslash((string) $_POST['reason'])) : '';
    $result = hw_calling_reject_peer_claim($uid, $claim_id, $reason);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => $result['message'] ?? __('Reject failed.', 'default')]);
    }
    wp_send_json_success([
        'message' => $result['message'],
        'standing' => function_exists('hw_calling_standing_summary') ? hw_calling_standing_summary($uid) : null,
        'wallet' => function_exists('hw_hearthcoin_wallet_summary') ? hw_hearthcoin_wallet_summary($uid) : null,
    ]);
});

add_action('wp_ajax_hw_calling_cancel_peer', static function () {
    if (!check_ajax_referer('hw_quest_board', 'nonce', false)) {
        wp_send_json_error(['message' => __('Invalid session.', 'default')], 403);
    }
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in.', 'default')], 401);
    }
    $calling_id = isset($_POST['calling_id']) ? absint($_POST['calling_id']) : 0;
    $result = hw_calling_cancel_peer_calling($calling_id, $uid);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => $result['message'] ?? __('Cancel failed.', 'default')]);
    }
    wp_send_json_success([
        'message' => $result['message'],
        'wallet' => function_exists('hw_hearthcoin_wallet_summary') ? hw_hearthcoin_wallet_summary($uid) : null,
    ]);
});

add_action('wp_ajax_hw_calling_open_dispute', static function () {
    if (!check_ajax_referer('hw_quest_board', 'nonce', false)) {
        wp_send_json_error(['message' => __('Invalid session.', 'default')], 403);
    }
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in.', 'default')], 401);
    }
    $claim_id = isset($_POST['claim_id']) ? absint($_POST['claim_id']) : 0;
    $reason = isset($_POST['reason']) ? sanitize_key(wp_unslash((string) $_POST['reason'])) : 'unfair_reject';
    $notes = isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash((string) $_POST['notes'])) : '';
    $result = hw_calling_open_dispute($uid, $claim_id, $reason, $notes);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => $result['message'] ?? __('Could not open dispute.', 'default')]);
    }
    wp_send_json_success(['message' => $result['message'], 'dispute_id' => $result['dispute_id'] ?? 0]);
});

add_action('wp_ajax_hw_calling_resolve_dispute', static function () {
    if (!check_ajax_referer('hw_quest_board', 'nonce', false)) {
        wp_send_json_error(['message' => __('Invalid session.', 'default')], 403);
    }
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Admins only.', 'default')], 403);
    }
    $uid = get_current_user_id();
    $dispute_id = isset($_POST['dispute_id']) ? absint($_POST['dispute_id']) : 0;
    $resolution = isset($_POST['resolution']) ? sanitize_key(wp_unslash((string) $_POST['resolution'])) : '';
    $result = hw_calling_resolve_dispute($dispute_id, $uid, $resolution);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => $result['message'] ?? __('Resolve failed.', 'default')]);
    }
    wp_send_json_success(['message' => $result['message']]);
});

add_action('wp_ajax_hw_hearthcoin_wallet', static function () {
    if (!check_ajax_referer('hw_quest_board', 'nonce', false)) {
        wp_send_json_error(['message' => __('Invalid session.', 'default')], 403);
    }
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in.', 'default')], 401);
    }
    if (function_exists('hw_embers_try_daily_visit_grant')) {
        hw_embers_try_daily_visit_grant($uid);
    }
    wp_send_json_success([
        'wallet' => hw_hearthcoin_wallet_summary($uid),
        'standing' => function_exists('hw_calling_standing_summary') ? hw_calling_standing_summary($uid) : null,
    ]);
});

add_action('init', static function () {
    if (!wp_next_scheduled('hw_calling_auto_release_cron')) {
        wp_schedule_event(time() + 300, 'hourly', 'hw_calling_auto_release_cron');
    }
}, 30);

add_action('hw_calling_auto_release_cron', static function () {
    if (function_exists('hw_calling_auto_release_due_claims')) {
        hw_calling_auto_release_due_claims(40);
    }
    if (function_exists('hw_calling_open_stale_settle_disputes')) {
        hw_calling_open_stale_settle_disputes(20);
    }
});

if (!function_exists('hw_calling_open_dispute')) {
    /**
     * @return array{ok:bool,message:string,dispute_id?:int}
     * @param mixed $claim_id
     * @param mixed $notes
     * @param mixed $opener_id
     * @param mixed $reason
     */
    function hw_calling_open_dispute($opener_id, $claim_id, $reason, $notes = '') {
        global $wpdb;
        $opener_id = absint($opener_id);
        $claim_id = absint($claim_id);
        $reason = sanitize_key((string) $reason);
        $allowed = ['unfair_reject', 'non_payment', 'abuse', 'other'];
        if (!in_array($reason, $allowed, true)) {
            $reason = 'other';
        }
        $claims_tbl = hw_calling_store_table('hw_calling_claims');
        $claim = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", $claims_tbl, $claim_id), ARRAY_A);
        if (!is_array($claim)) {
            return ['ok' => false, 'message' => __('Claim not found.', 'default')];
        }
        $calling = hw_calling_get((int) ($claim['calling_id'] ?? 0));
        if (!$calling) {
            return ['ok' => false, 'message' => __('Job not found.', 'default')];
        }
        $is_party = $opener_id === (int) ($claim['claimer_id'] ?? 0)
            || $opener_id === (int) ($calling['poster_id'] ?? 0);
        if (!$is_party && !user_can($opener_id, 'manage_options')) {
            return ['ok' => false, 'message' => __('Not your dispute.', 'default')];
        }
        $status = (string) ($claim['status'] ?? '');
        if (!in_array($status, ['rejected', 'pending_settle', 'verified'], true)) {
            return ['ok' => false, 'message' => __('This claim cannot be disputed yet.', 'default')];
        }

        $tbl = hw_calling_store_table('hw_calling_disputes');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return ['ok' => false, 'message' => __('Disputes are not available.', 'default')];
        }
        $open_existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE claim_id=%d AND status='open' LIMIT 1",
            $tbl,
            $claim_id
        ));
        if ($open_existing > 0) {
            return ['ok' => false, 'message' => __('A dispute is already open for this claim.', 'default')];
        }

        $now = current_time('mysql');
        $ok = $wpdb->insert(
            $tbl,
            [
                'claim_id' => $claim_id,
                'calling_id' => (int) ($calling['id'] ?? 0),
                'opened_by' => $opener_id,
                'reason' => $reason,
                'notes' => sanitize_textarea_field((string) $notes),
                'status' => 'open',
                'resolution' => '',
                'resolved_by' => 0,
                'created_at' => $now,
                'resolved_at' => null,
            ],
            ['%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s']
        );
        if (!$ok) {
            return ['ok' => false, 'message' => __('Could not open dispute.', 'default')];
        }
        return [
            'ok' => true,
            'message' => __('Dispute opened. An admin will review.', 'default'),
            'dispute_id' => (int) $wpdb->insert_id,
        ];
    }
}

if (!function_exists('hw_calling_resolve_dispute')) {
    /**
     * @return array{ok:bool,message:string}
     * @param mixed $admin_id
     * @param mixed $dispute_id
     * @param mixed $resolution
     */
    function hw_calling_resolve_dispute($dispute_id, $admin_id, $resolution) {
        global $wpdb;
        $dispute_id = absint($dispute_id);
        $admin_id = absint($admin_id);
        $resolution = sanitize_key((string) $resolution);
        $allowed = ['force_pay', 'force_refund', 'dismiss', 'sanction'];
        if (!in_array($resolution, $allowed, true)) {
            return ['ok' => false, 'message' => __('Invalid resolution.', 'default')];
        }
        $tbl = hw_calling_store_table('hw_calling_disputes');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", $tbl, $dispute_id), ARRAY_A);
        if (!is_array($row) || ($row['status'] ?? '') !== 'open') {
            return ['ok' => false, 'message' => __('Dispute not open.', 'default')];
        }
        $claim_id = (int) ($row['claim_id'] ?? 0);
        $claims_tbl = hw_calling_store_table('hw_calling_claims');
        $claim = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", $claims_tbl, $claim_id), ARRAY_A);
        if (!is_array($claim)) {
            return ['ok' => false, 'message' => __('Claim missing.', 'default')];
        }

        if ($resolution === 'force_pay') {
            if (in_array((string) ($claim['status'] ?? ''), ['pending_settle', 'submitted', 'claimed', 'rejected'], true)) {
                if ((string) ($claim['status'] ?? '') === 'rejected') {
                    $wpdb->update($claims_tbl, ['status' => 'pending_settle'], ['id' => $claim_id], ['%s'], ['%d']);
                }
                $settle = hw_calling_settle_peer_claim($claim_id, (int) ($claim['claimer_id'] ?? 0));
                if (empty($settle['ok'])) {
                    return ['ok' => false, 'message' => $settle['message'] ?? __('Force pay failed.', 'default')];
                }
            }
        } elseif ($resolution === 'force_refund') {
            $calling = hw_calling_get((int) ($claim['calling_id'] ?? 0));
            $escrow_id = $calling ? (int) ($calling['escrow_id'] ?? 0) : 0;
            if ($escrow_id > 0 && in_array((string) ($claim['status'] ?? ''), ['pending_settle', 'submitted', 'claimed'], true)) {
                $refund = function_exists('hw_hearthcoin_escrow_refund_slot')
                    ? hw_hearthcoin_escrow_refund_slot($escrow_id)
                    : ['ok' => false];
                if (empty($refund['ok'])) {
                    return ['ok' => false, 'message' => $refund['message'] ?? __('Force refund failed.', 'default')];
                }
                $now = current_time('mysql');
                $wpdb->update(
                    $claims_tbl,
                    ['status' => 'cancelled', 'settled_at' => $now, 'updated_at' => $now],
                    ['id' => $claim_id],
                    ['%s', '%s', '%s'],
                    ['%d']
                );
            }
        } elseif ($resolution === 'sanction') {
            $poster = (int) ($claim['claimer_id'] ?? 0);
            if ($poster > 0 && function_exists('hw_calling_standing_bump')) {
                hw_calling_standing_bump($poster, 'claimer', 'rejected');
                hw_calling_standing_bump($poster, 'claimer', 'rejected');
            }
        }

        $now = current_time('mysql');
        $wpdb->update(
            $tbl,
            [
                'status' => 'resolved_' . $resolution,
                'resolution' => $resolution,
                'resolved_by' => $admin_id,
                'resolved_at' => $now,
            ],
            ['id' => $dispute_id],
            ['%s', '%s', '%d', '%s'],
            ['%d']
        );
        return ['ok' => true, 'message' => __('Dispute resolved.', 'default')];
    }
}

if (!function_exists('hw_calling_open_stale_settle_disputes')) {
    /**
     * Auto-flag claims stuck in pending_settle past SLA after auto-release window (ops backlog).
     * @return mixed
     * @param mixed $limit
     */
    function hw_calling_open_stale_settle_disputes($limit = 20) {
        global $wpdb;
        $limit = max(1, min(50, (int) $limit));
        $claims_tbl = hw_calling_store_table('hw_calling_claims');
        $disputes = hw_calling_store_table('hw_calling_disputes');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $disputes)) !== $disputes) {
            return 0;
        }
        $grace_hours = (int) apply_filters('hw_calling_stale_dispute_grace_hours', 24);
        $cutoff = gmdate('Y-m-d H:i:s', time() - max(1, $grace_hours) * HOUR_IN_SECONDS);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT c.* FROM %i c
            LEFT JOIN %i d ON d.claim_id = c.id AND d.status = 'open'
            WHERE c.status = 'pending_settle'
              AND c.settle_deadline IS NOT NULL
              AND c.settle_deadline < %s
              AND d.id IS NULL
            LIMIT %d",
            $claims_tbl,
            $disputes,
            $cutoff,
            $limit
        ), ARRAY_A);
        if (!is_array($rows)) {
            return 0;
        }
        $n = 0;
        foreach ($rows as $claim) {
            $opened = hw_calling_open_dispute(
                (int) ($claim['claimer_id'] ?? 0),
                (int) ($claim['id'] ?? 0),
                'non_payment',
                'Auto-opened: settle deadline exceeded without release.'
            );
            if (!empty($opened['ok'])) {
                $n++;
            }
        }
        return $n;
    }
}
