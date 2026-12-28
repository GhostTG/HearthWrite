<?php
/**
 * Phase 1 moderation baseline: operator queue, text filters, flat reports, UGC gates.
 *
 * Phase 2 (weighted reports) and Phase 3 (volunteer mods) consume the same
 * queue + audit trail; report `weight` defaults to 1 here.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_MODERATION_DB_VERSION')) {
    define('HW_MODERATION_DB_VERSION', '1.0.0');
}

if (!function_exists('hw_moderation_table')) {
    function hw_moderation_table($name) {
        global $wpdb;
        return $wpdb->prefix . sanitize_key((string) $name);
    }
}

if (!function_exists('hw_moderation_install')) {
    function hw_moderation_install() {
        $ver = function_exists('hw_boot_flag_get')
            ? (string) hw_boot_flag_get('moderation_db_v', 'hw_moderation_db_v', '')
            : (string) get_option('hw_moderation_db_v', '');
        if ($ver === HW_MODERATION_DB_VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        $queue = hw_moderation_table('hw_moderation_queue');
        dbDelta("CREATE TABLE {$queue} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source VARCHAR(32) NOT NULL DEFAULT '',
            content_type VARCHAR(32) NOT NULL DEFAULT '',
            content_ref VARCHAR(96) NOT NULL DEFAULT '',
            subject_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            reporter_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            weight INT NOT NULL DEFAULT 1,
            status VARCHAR(24) NOT NULL DEFAULT 'open',
            reason VARCHAR(191) NOT NULL DEFAULT '',
            preview_json LONGTEXT NULL,
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            resolved_at DATETIME NULL,
            resolved_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY idx_status_created (status, created_at),
            KEY idx_source_status (source, status),
            KEY idx_content (content_type, content_ref),
            KEY idx_subject (subject_user_id),
            KEY idx_reporter (reporter_user_id)
        ) {$charset};");

        $audit = hw_moderation_table('hw_moderation_audit');
        dbDelta("CREATE TABLE {$audit} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            queue_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            action_key VARCHAR(48) NOT NULL DEFAULT '',
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_queue (queue_id),
            KEY idx_actor_created (actor_id, created_at),
            KEY idx_action_created (action_key, created_at)
        ) {$charset};");

        update_option('hw_moderation_db_v', HW_MODERATION_DB_VERSION, true);
        if (function_exists('hw_boot_flag_set')) {
            hw_boot_flag_set('moderation_db_v', HW_MODERATION_DB_VERSION);
        }
    }
}

/* ============================================================
   UGC standing gate (reuse Jobs board age + email verify)
============================================================ */

if (!function_exists('hw_moderation_ugc_gate_ok')) {
    /**
     * Minimum standing before sensitive UGC actions.
     *
     * @param string $context art_submit|avatar|banner|cover|calling_post|calling_claim|cosmetic_list|ad_bid|other
     * @return array{ok:bool,message:string}
     */
    function hw_moderation_ugc_gate_ok($user_id, $context = 'other') {
        $user_id = absint($user_id);
        $context = sanitize_key((string) $context);
        if ($user_id <= 0) {
            return ['ok' => false, 'message' => __('Login required.', 'default')];
        }

        if (function_exists('hw_account_email_is_verified') && !hw_account_email_is_verified($user_id)) {
            return [
                'ok' => false,
                'message' => __('Verify your email before posting this content.', 'default'),
            ];
        }

        if (function_exists('hw_calling_account_age_ok')) {
            $age = hw_calling_account_age_ok($user_id, $context);
            if (empty($age['ok'])) {
                $msg = (string) ($age['message'] ?? '');
                // Soften Jobs-board wording for non-jobs contexts.
                if ($context !== 'post' && $context !== 'claim' && str_contains($msg, 'Job Board')) {
                    $days = (int) apply_filters('hw_calling_min_account_age_days', 7, $user_id, $context);
                    $msg = sprintf(
                        /* translators: %d: days */
                        __('Accounts must be at least %d days old for this action.', 'default'),
                        max(0, $days)
                    );
                }
                return ['ok' => false, 'message' => $msg !== '' ? $msg : __('Account too new.', 'default')];
            }
        }

        return (array) apply_filters('hw_moderation_ugc_gate_ok', ['ok' => true, 'message' => ''], $user_id, $context);
    }
}

/* ============================================================
   Text / pattern filter
============================================================ */

if (!function_exists('hw_moderation_text_patterns')) {
    /**
     * Launch blocklist: spam, banned solicitation, obvious harassment.
     * Matches enqueue for operator review — they do not auto-delete.
     *
     * @return list<array{id:string,pattern:string}>
     */
    function hw_moderation_text_patterns() {
        $patterns = [
            ['id' => 'leave_5_stars', 'pattern' => '/\b(leave|drop|give)\s+(me\s+)?(a\s+)?5[\s\-]?stars?\b/i'],
            ['id' => 'rate_five_stars', 'pattern' => '/\b(rate|rating)\s+(this\s+)?(story\s+)?(5|five)[\s\-]?stars?\b/i'],
            ['id' => 'positive_review_for_hire', 'pattern' => '/\b(paid|pay|paying)\s+(for\s+)?(positive|5[\s\-]?star)\s+reviews?\b/i'],
            ['id' => 'spam_url_flood', 'pattern' => '/(https?:\/\/\S+)(?:.*\1){2,}/is'],
            ['id' => 'promo_telegram_discord', 'pattern' => '/\b(join\s+(my|our)\s+)?(telegram|discord|whatsapp)\s*(group|server|channel)?\b.*\b(http|t\.me|discord\.gg)\b/i'],
            ['id' => 'crypto_pump', 'pattern' => '/\b(buy\s+now|guaranteed\s+profit|crypto\s+signal|nft\s+drop)\b/i'],
        ];
        // Minimal harassment tokens — intentionally short; expand via filter.
        $slurs = [
            'slur_block_1' => '/\b(nigg(?:er|a)|faggot|tranny|kike|retard(?:ed)?)\b/i',
        ];
        foreach ($slurs as $id => $pattern) {
            $patterns[] = ['id' => $id, 'pattern' => $pattern];
        }
        return (array) apply_filters('hw_moderation_text_patterns', $patterns);
    }
}

if (!function_exists('hw_moderation_scan_text')) {
    /**
     * @return array{flagged:bool,reason:string,matches:list<string>}
     */
    function hw_moderation_scan_text($text) {
        $text = (string) $text;
        $matches = [];
        if ($text === '') {
            return ['flagged' => false, 'reason' => '', 'matches' => []];
        }
        foreach (hw_moderation_text_patterns() as $row) {
            $id = sanitize_key((string) ($row['id'] ?? ''));
            $pattern = (string) ($row['pattern'] ?? '');
            if ($id === '' || $pattern === '') {
                continue;
            }
            $ok = @preg_match($pattern, $text);
            if ($ok === 1) {
                $matches[] = $id;
            }
        }
        $matches = array_values(array_unique($matches));
        if (!$matches) {
            return ['flagged' => false, 'reason' => '', 'matches' => []];
        }
        return [
            'flagged' => true,
            'reason' => 'pattern:' . $matches[0],
            'matches' => $matches,
        ];
    }
}

/* ============================================================
   Fraud signal write (forward-compat weight trail)
============================================================ */

if (!function_exists('hw_moderation_record_fraud_signal')) {
    /**
     * Best-effort write into marketplace hw_fraud_signals when that table exists.
     */
    function hw_moderation_record_fraud_signal($signal_type, $subject_type, $subject_id, $actor_id, $weight = 1, array $meta = []) {
        if (!function_exists('hw_marketplace_table')) {
            return 0;
        }
        global $wpdb;
        $table = hw_marketplace_table('hw_fraud_signals');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            return 0;
        }
        $wpdb->insert(
            $table,
            [
                'signal_type' => sanitize_key((string) $signal_type),
                'subject_type' => sanitize_key((string) $subject_type),
                'subject_id' => absint($subject_id),
                'actor_id' => absint($actor_id),
                'weight' => max(1, (int) $weight),
                'meta_json' => $meta ? wp_json_encode($meta) : null,
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%s', '%d', '%d', '%d', '%s', '%s']
        );
        return (int) $wpdb->insert_id;
    }
}

/* ============================================================
   Queue enqueue / list / resolve
============================================================ */

if (!function_exists('hw_moderation_enqueue')) {
    /**
     * @param array{
     *   source:string,
     *   content_type:string,
     *   content_ref:string,
     *   subject_user_id?:int,
     *   reporter_user_id?:int,
     *   weight?:int,
     *   reason?:string,
     *   preview?:array,
     *   meta?:array
     * } $args
     * @return int Queue id (0 on failure). Dedupes open items with same content_ref+source when reporter is 0.
     */
    function hw_moderation_enqueue(array $args) {
        hw_moderation_install();
        global $wpdb;
        $table = hw_moderation_table('hw_moderation_queue');
        $source = sanitize_key((string) ($args['source'] ?? ''));
        $content_type = sanitize_key((string) ($args['content_type'] ?? ''));
        $content_ref = substr(sanitize_text_field((string) ($args['content_ref'] ?? '')), 0, 96);
        $subject = absint($args['subject_user_id'] ?? 0);
        $reporter = absint($args['reporter_user_id'] ?? 0);
        $weight = max(1, (int) ($args['weight'] ?? 1));
        $reason = substr(sanitize_text_field((string) ($args['reason'] ?? '')), 0, 191);
        $preview = isset($args['preview']) && is_array($args['preview']) ? $args['preview'] : [];
        $meta = isset($args['meta']) && is_array($args['meta']) ? $args['meta'] : [];

        if ($source === '' || $content_type === '' || $content_ref === '') {
            return 0;
        }

        // Collapse duplicate automated flags for the same content.
        if ($reporter === 0 && in_array($source, ['screening', 'pattern'], true)) {
            $existing = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM %i WHERE status='open' AND source=%s AND content_ref=%s LIMIT 1",
                $table,
                $source,
                $content_ref
            ));
            if ($existing > 0) {
                return $existing;
            }
        }

        $wpdb->insert(
            $table,
            [
                'source' => $source,
                'content_type' => $content_type,
                'content_ref' => $content_ref,
                'subject_user_id' => $subject,
                'reporter_user_id' => $reporter,
                'weight' => $weight,
                'status' => 'open',
                'reason' => $reason,
                'preview_json' => $preview ? wp_json_encode($preview) : null,
                'meta_json' => $meta ? wp_json_encode($meta) : null,
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s']
        );
        $id = (int) $wpdb->insert_id;
        if ($id > 0) {
            hw_moderation_record_fraud_signal(
                $source === 'user_report' ? 'user_report' : 'moderation_' . $source,
                $content_type,
                (int) preg_replace('/\D+/', '', $content_ref) ?: 0,
                $reporter > 0 ? $reporter : $subject,
                $weight,
                [
                    'queue_id' => $id,
                    'content_ref' => $content_ref,
                    'reason' => $reason,
                ]
            );
        }
        return $id;
    }
}

if (!function_exists('hw_moderation_audit_log')) {
    function hw_moderation_audit_log($queue_id, $actor_id, $action_key, array $meta = []) {
        hw_moderation_install();
        global $wpdb;
        $wpdb->insert(
            hw_moderation_table('hw_moderation_audit'),
            [
                'queue_id' => absint($queue_id),
                'actor_id' => absint($actor_id),
                'action_key' => sanitize_key((string) $action_key),
                'meta_json' => $meta ? wp_json_encode($meta) : null,
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%s', '%s']
        );
        return (int) $wpdb->insert_id;
    }
}

if (!function_exists('hw_moderation_list_open')) {
    /**
     * @param array{source?:string,content_type?:string,limit?:int,offset?:int} $args
     * @return list<array<string,mixed>>
     */
    function hw_moderation_list_open(array $args = []) {
        hw_moderation_install();
        global $wpdb;
        $table = hw_moderation_table('hw_moderation_queue');
        $limit = max(1, min(200, (int) ($args['limit'] ?? 50)));
        $offset = max(0, (int) ($args['offset'] ?? 0));
        $source = !empty($args['source']) ? sanitize_key((string) $args['source']) : '';
        $content_type = !empty($args['content_type']) ? sanitize_key((string) $args['content_type']) : '';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i
                 WHERE status = 'open'
                   AND (%s = '' OR source = %s)
                   AND (%s = '' OR content_type = %s)
                 ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $table,
                $source,
                $source,
                $content_type,
                $content_type,
                $limit,
                $offset
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_moderation_get')) {
    function hw_moderation_get($id) {
        hw_moderation_install();
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE id=%d',
                hw_moderation_table('hw_moderation_queue'),
                absint($id)
            ),
            ARRAY_A
        );
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_moderation_apply_content_action')) {
    /**
     * Side effects when operator approves or removes content.
     *
     * @param string $op approve|remove|ban
     */
    function hw_moderation_apply_content_action(array $item, $op, $actor_id) {
        $op = sanitize_key((string) $op);
        $type = sanitize_key((string) ($item['content_type'] ?? ''));
        $ref = (string) ($item['content_ref'] ?? '');
        $subject = absint($item['subject_user_id'] ?? 0);
        $meta = [];
        if (!empty($item['meta_json'])) {
            $decoded = json_decode((string) $item['meta_json'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        if ($type === 'story_art' || $type === 'art_sub') {
            $sub_id = 0;
            if (preg_match('/^(?:art_sub|story_art):(\d+)$/', $ref, $m)) {
                $sub_id = (int) $m[1];
            } elseif (!empty($meta['submission_id'])) {
                $sub_id = absint($meta['submission_id']);
            }
            if ($sub_id > 0 && function_exists('hw_story_art_get_submission')) {
                global $wpdb;
                $table = hw_story_art_table('hw_art_submissions');
                if ($op === 'approve') {
                    $wpdb->update(
                        $table,
                        [
                            'status' => 'pending',
                            'screen_status' => 'pass',
                            'screen_reason' => '',
                        ],
                        ['id' => $sub_id],
                        ['%s', '%s', '%s'],
                        ['%d']
                    );
                    $row = hw_story_art_get_submission($sub_id);
                    if ($row && function_exists('hw_story_art_notify_author')) {
                        hw_story_art_notify_author((int) $row['story_id'], $sub_id, 'pending');
                    }
                } elseif ($op === 'remove') {
                    $wpdb->update(
                        $table,
                        ['status' => 'rejected', 'screen_status' => 'removed'],
                        ['id' => $sub_id],
                        ['%s', '%s'],
                        ['%d']
                    );
                }
            }
        }

        if ($type === 'author_cosmetic' && function_exists('hw_author_cosmetic_apply_moderation')) {
            $cos_id = 0;
            if (preg_match('/^cosmetic:(\d+)$/', $ref, $cm)) {
                $cos_id = (int) $cm[1];
            } elseif (!empty($meta['item_id'])) {
                $cos_id = absint($meta['item_id']);
            }
            if ($cos_id > 0) {
                hw_author_cosmetic_apply_moderation($cos_id, $op);
            }
        }

        if ($type === 'calling' && $op === 'remove') {
            $calling_id = 0;
            if (preg_match('/^calling:(\d+)$/', $ref, $m)) {
                $calling_id = (int) $m[1];
            } elseif (!empty($meta['calling_id'])) {
                $calling_id = absint($meta['calling_id']);
            }
            if ($calling_id > 0 && function_exists('hw_calling_store_table')) {
                global $wpdb;
                $wpdb->update(
                    hw_calling_store_table('hw_callings'),
                    ['status' => 'cancelled'],
                    ['id' => $calling_id],
                    ['%s'],
                    ['%d']
                );
            }
        }

        if (in_array($type, ['avatar', 'banner', 'cover'], true) && $op === 'remove') {
            $att_id = 0;
            if (preg_match('/^attachment:(\d+)$/', $ref, $m)) {
                $att_id = (int) $m[1];
            }
            if ($att_id > 0) {
                update_post_meta($att_id, '_hw_moderation_blocked', 1);
                if ($type === 'avatar' && $subject > 0) {
                    $cur = (int) get_user_meta($subject, 'hw_profile_avatar_attachment_id', true);
                    if ($cur === $att_id) {
                        delete_user_meta($subject, 'hw_profile_avatar_attachment_id');
                    }
                }
                if ($type === 'banner' && $subject > 0) {
                    $cur = (int) get_user_meta($subject, 'hw_profile_banner_attachment_id', true);
                    if ($cur === $att_id) {
                        delete_user_meta($subject, 'hw_profile_banner_attachment_id');
                    }
                    if (function_exists('hw_profile_banner_config_get') && function_exists('hw_profile_banner_config_save')) {
                        $cfg = hw_profile_banner_config_get($subject);
                        if ((int) ($cfg['attachment_id'] ?? 0) === $att_id) {
                            $cfg['source'] = 'none';
                            $cfg['attachment_id'] = 0;
                            hw_profile_banner_config_save($subject, $cfg);
                        }
                    }
                }
                if ($type === 'cover') {
                    $story_id = absint($meta['story_id'] ?? 0);
                    if ($story_id > 0 && (int) get_post_thumbnail_id($story_id) === $att_id) {
                        delete_post_thumbnail($story_id);
                    }
                }
            }
        }

        if (in_array($type, ['story', 'chapter'], true)) {
            $post_id = 0;
            if (preg_match('/^(?:story|chapter):(\d+)$/', $ref, $pm)) {
                $post_id = (int) $pm[1];
            } elseif (!empty($meta['story_id']) && $type === 'story') {
                $post_id = absint($meta['story_id']);
            } elseif (!empty($meta['chapter_id']) && $type === 'chapter') {
                $post_id = absint($meta['chapter_id']);
            } elseif (!empty($meta['post_id'])) {
                $post_id = absint($meta['post_id']);
            }
            if ($post_id > 0 && get_post_type($post_id) === $type) {
                if ($op === 'remove') {
                    wp_update_post([
                        'ID' => $post_id,
                        'post_status' => 'draft',
                    ]);
                    update_post_meta($post_id, '_hw_moderation_removed', 1);
                    update_post_meta($post_id, '_hw_moderation_removed_at', current_time('mysql'));
                    update_post_meta($post_id, '_hw_moderation_removed_by', absint($actor_id));
                } elseif ($op === 'approve') {
                    delete_post_meta($post_id, '_hw_moderation_removed');
                }
                if ($type === 'story') {
                    delete_post_meta($post_id, 'hw_trust_report_open');
                    if (!empty($meta['trust_report_id']) && function_exists('hw_story_trust_table')) {
                        global $wpdb;
                        $wpdb->update(
                            hw_story_trust_table('hw_trust_reports'),
                            ['status' => $op === 'remove' ? 'resolved' : 'dismissed'],
                            ['id' => absint($meta['trust_report_id'])],
                            ['%s'],
                            ['%d']
                        );
                    }
                }
            }
        }

        if ($type === 'review' && $op === 'remove') {
            $review_id = 0;
            if (preg_match('/^review:(\d+)$/', $ref, $rm)) {
                $review_id = (int) $rm[1];
            } elseif (!empty($meta['review_id'])) {
                $review_id = absint($meta['review_id']);
            }
            if ($review_id > 0 && function_exists('hw_review_delete')) {
                $story_id = absint($meta['story_id'] ?? 0);
                if ($story_id <= 0 && function_exists('hw_review_get')) {
                    $rev = hw_review_get($review_id);
                    if (is_array($rev) && !empty($rev['story_id'])) {
                        $story_id = absint($rev['story_id']);
                    }
                }
                hw_review_delete($review_id);
                if ($story_id > 0 && function_exists('hw_recalculate_story_ratings')) {
                    hw_recalculate_story_ratings($story_id);
                }
            }
        }

        if (in_array($type, ['topic', 'reply'], true) && in_array($op, ['remove', 'approve'], true)) {
            $target_id = 0;
            if (preg_match('/^(?:topic|reply):(\d+)$/', $ref, $tm)) {
                $target_id = (int) $tm[1];
            } elseif (!empty($meta['legacy_target_id'])) {
                $target_id = absint($meta['legacy_target_id']);
            }
            if ($target_id > 0 && function_exists('hw_community_target_table')) {
                global $wpdb;
                $tbl = hw_community_target_table($type);
                if ($tbl !== '') {
                    $wpdb->update(
                        $tbl,
                        ['status' => $op === 'remove' ? 'hidden' : 'visible'],
                        ['id' => $target_id],
                        ['%s'],
                        ['%d']
                    );
                }
                if (function_exists('hw_community_table')) {
                    $wpdb->update(
                        hw_community_table('hw_community_reports'),
                        ['status' => $op === 'remove' ? 'resolved' : 'dismissed'],
                        ['target_type' => $type, 'target_id' => $target_id, 'status' => 'open'],
                        ['%s'],
                        ['%s', '%d', '%s']
                    );
                }
            }
        }

        if ($type === 'comment' && in_array($op, ['remove', 'approve'], true)) {
            $comment_id = 0;
            if (preg_match('/^comment:(\d+)$/', $ref, $cm2)) {
                $comment_id = (int) $cm2[1];
            } elseif (!empty($meta['comment_id'])) {
                $comment_id = absint($meta['comment_id']);
            }
            if ($comment_id > 0) {
                if ($op === 'remove') {
                    wp_trash_comment($comment_id);
                } else {
                    wp_set_comment_status($comment_id, 'approve');
                }
            }
        }

        if (in_array($type, ['dm', 'message'], true) && $op === 'remove') {
            $msg_id = 0;
            if (preg_match('/^(?:dm|message):(\d+)$/', $ref, $dm)) {
                $msg_id = (int) $dm[1];
            } elseif (!empty($meta['message_id'])) {
                $msg_id = absint($meta['message_id']);
            }
            if ($msg_id > 0 && function_exists('hw_messages_table')) {
                global $wpdb;
                $msg_tbl = hw_messages_table('hw_dm_messages');
                $row = $wpdb->get_row($wpdb->prepare("SELECT conversation_id FROM %i WHERE id=%d LIMIT 1", $msg_tbl, $msg_id), ARRAY_A);
                $wpdb->update($msg_tbl, ['deleted_by_sender' => 1], ['id' => $msg_id], ['%d'], ['%d']);
                $conv_id = (int) ($row['conversation_id'] ?? 0);
                if ($conv_id > 0) {
                    $latest_id = (int) $wpdb->get_var($wpdb->prepare("SELECT MAX(id) FROM %i WHERE conversation_id=%d", $msg_tbl, $conv_id));
                    if ($latest_id === $msg_id) {
                        $wpdb->update(
                            hw_messages_table('hw_dm_conversations'),
                            ['last_message_preview' => __('Message removed', 'default')],
                            ['id' => $conv_id],
                            ['%s'],
                            ['%d']
                        );
                    }
                }
            }
        }

        if ($op === 'ban' && $subject > 0) {
            update_user_meta($subject, 'hw_moderation_ugc_banned', 1);
            update_user_meta($subject, 'hw_moderation_ugc_banned_at', current_time('mysql'));
            update_user_meta($subject, 'hw_moderation_ugc_banned_by', absint($actor_id));
        }
    }
}

if (!function_exists('hw_moderation_resolve')) {
    /**
     * @param string $decision approve|remove|ban|dismiss
     * @return array{ok:bool,message:string}
     */
    function hw_moderation_resolve($queue_id, $decision, $actor_id, array $extra = []) {
        $queue_id = absint($queue_id);
        $actor_id = absint($actor_id);
        $decision = sanitize_key((string) $decision);
        if (!in_array($decision, ['approve', 'remove', 'ban', 'dismiss'], true)) {
            return ['ok' => false, 'message' => __('Invalid decision.', 'default')];
        }
        $item = hw_moderation_get($queue_id);
        if (!$item || ($item['status'] ?? '') !== 'open') {
            return ['ok' => false, 'message' => __('Item not open.', 'default')];
        }

        $status_map = [
            'approve' => 'approved',
            'remove' => 'removed',
            'ban' => 'removed',
            'dismiss' => 'dismissed',
        ];
        $new_status = $status_map[$decision];

        if (in_array($decision, ['approve', 'remove', 'ban'], true)) {
            hw_moderation_apply_content_action($item, $decision === 'dismiss' ? 'approve' : $decision, $actor_id);
        }

        global $wpdb;
        $wpdb->update(
            hw_moderation_table('hw_moderation_queue'),
            [
                'status' => $new_status,
                'resolved_at' => current_time('mysql'),
                'resolved_by' => $actor_id,
            ],
            ['id' => $queue_id],
            ['%s', '%s', '%d'],
            ['%d']
        );

        hw_moderation_audit_log($queue_id, $actor_id, $decision, array_merge($extra, [
            'content_type' => $item['content_type'] ?? '',
            'content_ref' => $item['content_ref'] ?? '',
            'source' => $item['source'] ?? '',
        ]));

        return ['ok' => true, 'message' => ''];
    }
}

if (!function_exists('hw_moderation_resolve_bulk')) {
    /**
     * @param list<int> $ids
     * @param string $decision approve|remove|dismiss
     * @return array{ok:int,fail:int}
     */
    function hw_moderation_resolve_bulk(array $ids, $decision, $actor_id) {
        $ok = 0;
        $fail = 0;
        $decision = sanitize_key((string) $decision);
        if ($decision === 'ban') {
            // Ban is per-subject; allow but keep sequential.
        } elseif (!in_array($decision, ['approve', 'remove', 'dismiss'], true)) {
            return ['ok' => 0, 'fail' => count($ids)];
        }
        foreach ($ids as $id) {
            $res = hw_moderation_resolve((int) $id, $decision, $actor_id, ['bulk' => 1]);
            if (!empty($res['ok'])) {
                $ok++;
            } else {
                $fail++;
            }
        }
        hw_moderation_audit_log(0, absint($actor_id), 'bulk_' . $decision, [
            'ids' => array_map('absint', $ids),
            'ok' => $ok,
            'fail' => $fail,
        ]);
        return ['ok' => $ok, 'fail' => $fail];
    }
}

/* ============================================================
   User reports (flat weight=1)
============================================================ */

if (!function_exists('hw_moderation_report_create')) {
    /**
     * Phase 1: every report weight defaults to 1.
     *
     * @return array{ok:bool,queue_id?:int,message:string}
     */
    function hw_moderation_report_create($reporter_id, $content_type, $content_ref, $reason, array $preview = [], array $meta = []) {
        $reporter_id = absint($reporter_id);
        $content_type = sanitize_key((string) $content_type);
        $content_ref = substr(sanitize_text_field((string) $content_ref), 0, 96);
        $reason = substr(sanitize_text_field((string) $reason), 0, 191);

        if ($reporter_id <= 0 || $content_type === '' || $content_ref === '' || $reason === '') {
            return ['ok' => false, 'message' => __('Invalid report.', 'default')];
        }

        $subject = absint($meta['subject_user_id'] ?? 0);
        $weight = max(1, (int) apply_filters('hw_moderation_report_weight', 1, $reporter_id, $content_type, $content_ref));

        $queue_id = hw_moderation_enqueue([
            'source' => 'user_report',
            'content_type' => $content_type,
            'content_ref' => $content_ref,
            'subject_user_id' => $subject,
            'reporter_user_id' => $reporter_id,
            'weight' => $weight,
            'reason' => $reason,
            'preview' => $preview,
            'meta' => $meta,
        ]);

        if ($queue_id <= 0) {
            return ['ok' => false, 'message' => __('Could not file report.', 'default')];
        }
        return ['ok' => true, 'queue_id' => $queue_id, 'message' => ''];
    }
}

if (!function_exists('hw_moderation_user_is_ugc_banned')) {
    function hw_moderation_user_is_ugc_banned($user_id) {
        return (int) get_user_meta(absint($user_id), 'hw_moderation_ugc_banned', true) === 1;
    }
}

/* ============================================================
   Helpers for upload paths
============================================================ */

if (!function_exists('hw_moderation_hold_attachment')) {
    function hw_moderation_hold_attachment($attachment_id, $reason = '') {
        $attachment_id = absint($attachment_id);
        if ($attachment_id <= 0) {
            return;
        }
        update_post_meta($attachment_id, '_hw_moderation_held', 1);
        update_post_meta($attachment_id, '_hw_moderation_hold_reason', sanitize_text_field((string) $reason));
    }
}

if (!function_exists('hw_moderation_enqueue_screening')) {
    function hw_moderation_enqueue_screening($content_type, $content_ref, $subject_user_id, array $screen, array $preview = [], array $meta = []) {
        $reason = sanitize_text_field((string) ($screen['reason'] ?? 'screening'));
        return hw_moderation_enqueue([
            'source' => 'screening',
            'content_type' => sanitize_key((string) $content_type),
            'content_ref' => (string) $content_ref,
            'subject_user_id' => absint($subject_user_id),
            'weight' => 1,
            'reason' => $reason !== '' ? $reason : 'screening',
            'preview' => $preview,
            'meta' => array_merge($meta, [
                'provider' => $screen['provider'] ?? '',
                'flagged' => !empty($screen['flagged']),
                'held' => !empty($screen['held']),
            ]),
        ]);
    }
}

if (!function_exists('hw_moderation_enqueue_pattern')) {
    function hw_moderation_enqueue_pattern($content_type, $content_ref, $subject_user_id, array $scan, array $preview = [], array $meta = []) {
        return hw_moderation_enqueue([
            'source' => 'pattern',
            'content_type' => sanitize_key((string) $content_type),
            'content_ref' => (string) $content_ref,
            'subject_user_id' => absint($subject_user_id),
            'weight' => 1,
            'reason' => (string) ($scan['reason'] ?? 'pattern'),
            'preview' => $preview,
            'meta' => array_merge($meta, ['matches' => $scan['matches'] ?? []]),
        ]);
    }
}

require_once __DIR__ . '/HearthWriteMediaScreening.php';

add_action('wp_ajax_hw_moderation_report', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $uid = get_current_user_id();
    if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('hw_moderation_report_' . $uid, 8, 300)) {
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json();
        }
        wp_send_json_error(['message' => __('Too many reports. Try again later.', 'default')], 429);
    }

    $content_type = isset($_POST['content_type']) ? sanitize_key(wp_unslash((string) $_POST['content_type'])) : '';
    $content_ref = isset($_POST['content_ref']) ? sanitize_text_field(wp_unslash((string) $_POST['content_ref'])) : '';
    $reason = isset($_POST['reason']) ? sanitize_text_field(wp_unslash((string) $_POST['reason'])) : '';
    $subject = isset($_POST['subject_user_id']) ? absint($_POST['subject_user_id']) : 0;
    $allowed = (array) apply_filters('hw_moderation_reportable_types', [
        'story',
        'chapter',
        'review',
        'dm',
        'message',
        'support',
        'story_art',
        'art_sub',
        'calling',
        'calling_review',
        'cosmetic',
        'comment',
        'topic',
        'reply',
        'arena_entry',
        'trust',
        'social_post',
        'avatar',
        'banner',
        'cover',
    ]);
    if (!in_array($content_type, $allowed, true) || $content_ref === '' || $reason === '') {
        wp_send_json_error(['message' => __('Invalid report.', 'default')], 400);
    }

    $res = hw_moderation_report_create($uid, $content_type, $content_ref, $reason, [
        'note' => isset($_POST['note']) ? sanitize_textarea_field(wp_unslash((string) $_POST['note'])) : '',
    ], [
        'subject_user_id' => $subject,
    ]);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => $res['message'] ?: __('Could not file report.', 'default')], 400);
    }
    wp_send_json_success(['ok' => true, 'queue_id' => (int) ($res['queue_id'] ?? 0)]);
});

add_action('init', static function () {
    if (!function_exists('hw_schema_is_current') || !hw_schema_is_current()) {
        return;
    }
    $ver = function_exists('hw_boot_flag_get')
        ? (string) hw_boot_flag_get('moderation_db_v', 'hw_moderation_db_v', '')
        : (string) get_option('hw_moderation_db_v', '');
    if ($ver !== HW_MODERATION_DB_VERSION) {
        hw_moderation_install();
    }
}, 20);

// Always load admin menu + resolve AJAX (admin_menu only fires in wp-admin).
require_once __DIR__ . '/HearthWriteModerationAdmin.php';
require_once __DIR__ . '/HearthWriteSupport.php';
