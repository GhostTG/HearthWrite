<?php
/**
 * Callings table store (Phase 2).
 *
 * Peer/user callings in DB; platform catalog stays in code until migrated.
 *
 * @see docs/quest-board-system.md
 * @see docs/database-schema.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_CALLING_STORE_DB_VERSION')) {
    define('HW_CALLING_STORE_DB_VERSION', '1.3.0');
}

if (!function_exists('hw_calling_store_table')) {
    function hw_calling_store_table($suffix) {
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }
}

if (!function_exists('hw_calling_store_install_tables')) {
    function hw_calling_store_install_tables() {
        if (get_option('hw_calling_store_db_v') === HW_CALLING_STORE_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $callings = hw_calling_store_table('hw_callings');
        $claims = hw_calling_store_table('hw_calling_claims');

        dbDelta("CREATE TABLE {$callings} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source VARCHAR(24) NOT NULL DEFAULT 'user',
            template_key VARCHAR(64) NOT NULL DEFAULT '',
            poster_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            community_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            chapter_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            title VARCHAR(191) NOT NULL DEFAULT '',
            brief TEXT NULL,
            meta_json LONGTEXT NULL,
            reward_coins INT UNSIGNED NOT NULL DEFAULT 0,
            reward_xp INT UNSIGNED NOT NULL DEFAULT 0,
            reward_xp_track VARCHAR(16) NOT NULL DEFAULT 'reader',
            escrow_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            slots TINYINT UNSIGNED NOT NULL DEFAULT 1,
            slots_filled TINYINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'open',
            verify_mode VARCHAR(24) NOT NULL DEFAULT 'poster_confirm',
            trust_gate INT UNSIGNED NOT NULL DEFAULT 0,
            boost_until DATETIME NULL,
            boost_tier TINYINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_status_created (status, created_at),
            KEY idx_story_status (story_id, status),
            KEY idx_poster_created (poster_id, created_at),
            KEY idx_template_status (template_key, status)
        ) {$charset};");

        dbDelta("CREATE TABLE {$claims} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            calling_id BIGINT UNSIGNED NOT NULL,
            claimer_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'claimed',
            evidence_json LONGTEXT NULL,
            reject_reason VARCHAR(64) NOT NULL DEFAULT '',
            settle_deadline DATETIME NULL,
            quarantine_until DATETIME NULL,
            settled_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_calling_claimer (calling_id, claimer_id),
            KEY idx_claimer_status (claimer_id, status),
            KEY idx_status_deadline (status, settle_deadline),
            KEY idx_claimer_quarantine (claimer_id, quarantine_until)
        ) {$charset};");

        $disputes = hw_calling_store_table('hw_calling_disputes');
        dbDelta("CREATE TABLE {$disputes} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            claim_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            calling_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            opened_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            reason VARCHAR(64) NOT NULL DEFAULT '',
            notes TEXT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'open',
            resolution VARCHAR(32) NOT NULL DEFAULT '',
            resolved_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            resolved_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_claim_status (claim_id, status),
            KEY idx_status_created (status, created_at),
            KEY idx_calling (calling_id)
        ) {$charset};");

        update_option('hw_calling_store_db_v', HW_CALLING_STORE_DB_VERSION);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_calling_peer_templates')) {
    /**
     * Allowed peer calling templates (no public-review completion).
     * Each template carries structured defaults for the Post a Job composer,
     * Browse emblem seals, and Detail page sections.
     *
     * @return array<string,array<string,mixed>>
     */
    function hw_calling_peer_templates() {
        $templates = [
            'beta_read' => [
                'label' => __('Beta Reading', 'default'),
                'short' => __('Beta', 'default'),
                'group' => 'beta',
                'taxonomy' => 'feedback',
                'verify_mode' => 'poster_confirm',
                'brief_hint' => __('Stress-test pacing, POV immersion, character arcs, and worldbuilding clarity before launch.', 'default'),
                'scope_placeholder' => __('e.g. 18,000 words · Chapters 1–6', 'default'),
                'sample_label' => __('Sample text excerpt', 'default'),
                'sample_placeholder' => __('Paste a 250–600 word excerpt (or pull from your story) so readers can judge voice and fit before claiming.', 'default'),
                'default_turnaround' => 7,
                'default_revisions' => __('1 clarification round', 'default'),
                'default_no_ai' => true,
                'default_confidential' => true,
                'default_commercial' => false,
                'default_deliverables' => [
                    __('Written pacing & character report (min 500 words)', 'default'),
                    __('Inline margin notes across the assigned chapters', 'default'),
                    __('Direct answers to all author focus questions', 'default'),
                    __('100% human critique — zero AI summaries', 'default'),
                ],
                'default_questions' => [
                    __('Where did your attention dip or speed up?', 'default'),
                    __('Were the world rules and stakes clear by the end?', 'default'),
                    __('Did the main character’s decisions feel earned?', 'default'),
                    __('Would you keep reading the next chapter? Why or why not?', 'default'),
                ],
            ],
            'cover_art' => [
                'label' => __('Cover & Art', 'default'),
                'short' => __('Art', 'default'),
                'group' => 'art',
                'taxonomy' => 'author',
                'verify_mode' => 'poster_confirm',
                'brief_hint' => __('Commission a 2:3 book cover, character portrait, or chapter header illustration.', 'default'),
                'scope_placeholder' => __('e.g. 1600×2560 px · 300 DPI + layered source', 'default'),
                'sample_label' => __('Visual & mood brief / key scene', 'default'),
                'sample_placeholder' => __('Describe central imagery, color palette, mood comps, typography safe-zones, or paste a key scene.', 'default'),
                'default_turnaround' => 14,
                'default_revisions' => __('2 revision rounds (sketch + color)', 'default'),
                'default_no_ai' => true,
                'default_confidential' => false,
                'default_commercial' => true,
                'default_deliverables' => [
                    __('Initial rough composition sketch for approval', 'default'),
                    __('Final 2:3 cover illustration (1600×2560 px, 300 DPI PNG)', 'default'),
                    __('Layered source file or typography-free clean version', 'default'),
                    __('100% original human artwork — zero AI generation', 'default'),
                ],
                'default_questions' => [
                    __('Include a link to 2–3 portfolio pieces in a matching style', 'default'),
                    __('Confirm your sketch-milestone date within the turnaround window', 'default'),
                ],
            ],
            'line_edit' => [
                'label' => __('Line Editing', 'default'),
                'short' => __('Edit', 'default'),
                'group' => 'edit',
                'taxonomy' => 'feedback',
                'verify_mode' => 'poster_confirm',
                'brief_hint' => __('Tighten prose rhythm, dialogue cadence, filter words, and scene-level clarity.', 'default'),
                'scope_placeholder' => __('e.g. 9,200 words · Chapters 1–3', 'default'),
                'sample_label' => __('Sample prose excerpt', 'default'),
                'sample_placeholder' => __('Paste 300–500 words from the manuscript so editors can gauge prose density and editing scope.', 'default'),
                'default_turnaround' => 7,
                'default_revisions' => __('1 follow-up Q&A', 'default'),
                'default_no_ai' => true,
                'default_confidential' => true,
                'default_commercial' => false,
                'default_deliverables' => [
                    __('Line-by-line tracked suggestions across assigned chapters', 'default'),
                    __('Short style sheet noting recurring habits and continuity flags', 'default'),
                    __('100% human editing — zero AI rewrites', 'default'),
                ],
                'default_questions' => [
                    __('Which dialogue exchanges felt stiff or repetitive?', 'default'),
                    __('Are there recurring crutch words or pacing drags to cut?', 'default'),
                ],
            ],
            'proofread' => [
                'label' => __('Proofreading', 'default'),
                'short' => __('Proof', 'default'),
                'group' => 'proof',
                'taxonomy' => 'feedback',
                'verify_mode' => 'poster_confirm',
                'brief_hint' => __('Final pre-publish sweep for typos, punctuation, grammar, and formatting slips.', 'default'),
                'scope_placeholder' => __('e.g. 12,000 words · Final pre-publish pass', 'default'),
                'sample_label' => __('Sample excerpt', 'default'),
                'sample_placeholder' => __('Paste a representative page so proofreaders can estimate error density and turnaround.', 'default'),
                'default_turnaround' => 5,
                'default_revisions' => __('1 verification pass', 'default'),
                'default_no_ai' => true,
                'default_confidential' => true,
                'default_commercial' => false,
                'default_deliverables' => [
                    __('Complete typo, punctuation, and grammar correction log', 'default'),
                    __('Consistency check on character names and capitalization', 'default'),
                ],
                'default_questions' => [
                    __('Note any recurring punctuation or formatting issues across chapters', 'default'),
                ],
            ],
            'world_map' => [
                'label' => __('Maps & World', 'default'),
                'short' => __('Map', 'default'),
                'group' => 'map',
                'taxonomy' => 'author',
                'verify_mode' => 'poster_confirm',
                'brief_hint' => __('Commission a hand-drawn regional map, city plan, or worldbuilding diagram for Story Manager Atlas.', 'default'),
                'scope_placeholder' => __('e.g. 4000×3000 px PNG · 6 cities & trade routes', 'default'),
                'sample_label' => __('Lore & geography brief', 'default'),
                'sample_placeholder' => __('List key landmarks, climate zones, compass orientation, and desired parchment/ink style.', 'default'),
                'default_turnaround' => 10,
                'default_revisions' => __('2 revision rounds (layout + labels)', 'default'),
                'default_no_ai' => true,
                'default_confidential' => false,
                'default_commercial' => true,
                'default_deliverables' => [
                    __('Rough landmass & landmark placement sketch', 'default'),
                    __('High-resolution labeled and unlabeled PNG files (Atlas-ready)', 'default'),
                    __('100% original human cartography — zero AI generation', 'default'),
                ],
                'default_questions' => [
                    __('Confirm compatibility with clean high-res PNG export for Story Manager Atlas', 'default'),
                ],
            ],
            'formatting_pitch' => [
                'label' => __('Formatting & Pitch', 'default'),
                'short' => __('Format', 'default'),
                'group' => 'format',
                'taxonomy' => 'author',
                'verify_mode' => 'poster_confirm',
                'brief_hint' => __('Book blurb polish, synopsis tightening, or clean EPUB/print interior typesetting.', 'default'),
                'scope_placeholder' => __('e.g. Blurb + 1-page synopsis or 65k word EPUB', 'default'),
                'sample_label' => __('Current blurb or sample chapter', 'default'),
                'sample_placeholder' => __('Paste your current blurb/synopsis draft or a sample chapter layout.', 'default'),
                'default_turnaround' => 5,
                'default_revisions' => __('2 polish rounds', 'default'),
                'default_no_ai' => true,
                'default_confidential' => true,
                'default_commercial' => false,
                'default_deliverables' => [
                    __('2 distinct hook/blurb variants tailored to genre comps', 'default'),
                    __('Clean, ready-to-publish output files or final copy', 'default'),
                ],
                'default_questions' => [
                    __('Does the opening hook clearly signal genre and stakes?', 'default'),
                ],
            ],
            // Legacy keys preserved for backward compatibility with existing DB rows
            'chapter_feedback' => [
                'label' => __('Chapter Craft Note', 'default'),
                'short' => __('Beta', 'default'),
                'group' => 'beta',
                'taxonomy' => 'feedback',
                'verify_mode' => 'poster_confirm',
                'legacy' => true,
                'brief_hint' => __('Request line-level craft feedback — not a public star review.', 'default'),
                'default_turnaround' => 5,
            ],
            'welcome_member' => [
                'label' => __('Community Welcome', 'default'),
                'short' => __('Beta', 'default'),
                'group' => 'beta',
                'taxonomy' => 'community',
                'verify_mode' => 'poster_confirm',
                'legacy' => true,
                'brief_hint' => __('Invite someone to participate in your community room.', 'default'),
                'default_turnaround' => 7,
            ],
            'shelf_share' => [
                'label' => __('Shelf Share', 'default'),
                'short' => __('Beta', 'default'),
                'group' => 'beta',
                'taxonomy' => 'discovery',
                'verify_mode' => 'hybrid',
                'legacy' => true,
                'brief_hint' => __('Ask readers to try your story with honest engagement.', 'default'),
                'default_turnaround' => 7,
            ],
        ];
        return (array) apply_filters('hw_calling_peer_templates', $templates);
    }
}

if (!function_exists('hw_calling_decode_meta')) {
    /**
     * Decode structured job brief metadata from a calling row.
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    function hw_calling_decode_meta(array $row): array {
        $raw = (string) ($row['meta_json'] ?? '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('hw_calling_sanitize_meta_input')) {
    /**
     * Sanitize structured brief fields submitted from the Post a Job composer.
     *
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    function hw_calling_sanitize_meta_input(array $args): array {
        $split_lines = static function ($raw, int $max_items, int $max_len): array {
            $lines = preg_split("/\r\n|\n|\r/", (string) $raw) ?: [];
            $out = [];
            foreach ($lines as $line) {
                $clean = sanitize_text_field(trim((string) $line));
                if ($clean === '') {
                    continue;
                }
                if (function_exists('mb_substr')) {
                    $clean = mb_substr($clean, 0, $max_len);
                } else {
                    $clean = substr($clean, 0, $max_len);
                }
                $out[] = $clean;
                if (count($out) >= $max_items) {
                    break;
                }
            }
            return $out;
        };

        $sample_text = sanitize_textarea_field((string) ($args['sample_text'] ?? ''));
        if (function_exists('mb_substr')) {
            $sample_text = mb_substr($sample_text, 0, 4500);
        } else {
            $sample_text = substr($sample_text, 0, 4500);
        }

        $turnaround = absint($args['turnaround_days'] ?? 0);
        if ($turnaround > 60) {
            $turnaround = 60;
        }

        return [
            'scope_spec' => sanitize_text_field(substr((string) ($args['scope_spec'] ?? ''), 0, 140)),
            'turnaround_days' => $turnaround,
            'revisions' => sanitize_text_field(substr((string) ($args['revisions'] ?? ''), 0, 90)),
            'content_notes' => sanitize_text_field(substr((string) ($args['content_notes'] ?? ''), 0, 140)),
            'sample_title' => sanitize_text_field(substr((string) ($args['sample_title'] ?? ''), 0, 120)),
            'sample_text' => $sample_text,
            'focus_questions' => $split_lines($args['focus_questions'] ?? '', 6, 200),
            'deliverables' => $split_lines($args['deliverables'] ?? '', 8, 200),
            'no_ai' => !empty($args['no_ai']),
            'confidential' => !empty($args['confidential']),
            'commercial_rights' => !empty($args['commercial_rights']),
        ];
    }
}

if (!function_exists('hw_calling_peer_template')) {
    function hw_calling_peer_template($key) {
        $key = sanitize_key((string) $key);
        $all = hw_calling_peer_templates();
        return isset($all[$key]) ? $all[$key] : null;
    }
}

if (!function_exists('hw_calling_get')) {
    function hw_calling_get($calling_id) {
        global $wpdb;
        $calling_id = absint($calling_id);
        if ($calling_id <= 0) {
            return null;
        }
        $tbl = hw_calling_store_table('hw_callings');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", $tbl, $calling_id), ARRAY_A);
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_calling_list_open_peer')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_calling_list_open_peer($limit = 24) {
        global $wpdb;
        $limit = max(1, min(50, (int) $limit));
        $tbl = hw_calling_store_table('hw_callings');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return [];
        }
        $now = current_time('mysql');
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i
                WHERE source IN ('user','community') AND status='open' AND slots_filled < slots
                AND (expires_at IS NULL OR expires_at > %s)
                ORDER BY created_at DESC
                LIMIT %d",
                $tbl,
                $now,
                $limit
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_calling_row_to_card')) {
    function hw_calling_row_to_card(array $row) {
        $template = hw_calling_peer_template((string) ($row['template_key'] ?? ''));
        $coins = (int) ($row['reward_coins'] ?? 0);
        $slots = max(1, (int) ($row['slots'] ?? 1));
        $poster_id = (int) ($row['poster_id'] ?? 0);
        $created_raw = (string) ($row['created_at'] ?? '');
        $created_ts = $created_raw !== '' ? (int) strtotime($created_raw) : 0;
        $poster_rep = ($poster_id > 0 && function_exists('hw_calling_user_reputation_score'))
            ? (int) hw_calling_user_reputation_score($poster_id)
            : 0;
        $meta = hw_calling_decode_meta($row);
        return [
            'key' => 'peer_' . (int) ($row['id'] ?? 0),
            'calling_id' => (int) ($row['id'] ?? 0),
            'source' => (string) ($row['source'] ?? 'user'),
            'template_key' => (string) ($row['template_key'] ?? ''),
            'group' => (string) ($template['group'] ?? 'beta'),
            'taxonomy' => $template['taxonomy'] ?? 'feedback',
            'title' => (string) ($row['title'] ?? ''),
            'brief' => (string) ($row['brief'] ?? ''),
            'meta' => $meta,
            'has_sample' => trim((string) ($meta['sample_text'] ?? '')) !== '',
            'coins' => $coins,
            'xp' => 0,
            'track' => (string) ($row['reward_xp_track'] ?? 'reader'),
            'story_id' => (int) ($row['story_id'] ?? 0),
            'community_id' => (int) ($row['community_id'] ?? 0),
            'poster_id' => $poster_id,
            'slots' => $slots,
            'slots_filled' => (int) ($row['slots_filled'] ?? 0),
            'official' => false,
            'verify_mode' => (string) ($row['verify_mode'] ?? 'poster_confirm'),
            'created_at' => $created_raw,
            'created_ts' => max(0, $created_ts),
            'reward_pool' => $coins * $slots,
            'poster_rep' => $poster_rep,
        ];
    }
}

if (!function_exists('hw_calling_create_peer')) {
    /**
     * @param array<string,mixed> $args
     * @return array{ok:bool,message:string,calling_id?:int}
     */
    function hw_calling_create_peer($poster_id, array $args) {
        global $wpdb;
        $poster_id = absint($poster_id);
        if ($poster_id <= 0 || !is_user_logged_in() || get_current_user_id() !== $poster_id) {
            return ['ok' => false, 'message' => __('Sign in to post a calling.', 'default')];
        }
        if (!function_exists('hw_calling_peer_posting_enabled') || !hw_calling_peer_posting_enabled()) {
            return ['ok' => false, 'message' => __('Peer callings are not open yet.', 'default')];
        }
        if (!function_exists('hw_hearthcoin_enabled') || !hw_hearthcoin_enabled()) {
            return ['ok' => false, 'message' => __('Embers are not enabled.', 'default')];
        }
        if (function_exists('hw_account_email_is_verified') && !hw_account_email_is_verified($poster_id)) {
            return [
                'ok' => false,
                'message' => function_exists('hw_account_email_verification_required_message')
                    ? hw_account_email_verification_required_message()
                    : __('Confirm your email before posting peer callings.', 'default'),
            ];
        }
        if (function_exists('hw_calling_account_age_ok')) {
            $age = hw_calling_account_age_ok($poster_id, 'post');
            if (empty($age['ok'])) {
                return ['ok' => false, 'message' => $age['message'] ?? __('Account too new to post jobs.', 'default')];
            }
        }
        if (function_exists('hw_calling_bot_gate_ok')) {
            $bot = hw_calling_bot_gate_ok('post_peer', $poster_id);
            if (empty($bot['ok'])) {
                return ['ok' => false, 'message' => $bot['message'] ?? __('Bot check failed.', 'default')];
            }
        }

        $template_key = sanitize_key((string) ($args['template_key'] ?? ''));
        $template = hw_calling_peer_template($template_key);
        if (!$template) {
            return ['ok' => false, 'message' => __('Invalid calling type.', 'default')];
        }
        if (function_exists('hw_calling_public_review_templates_banned')
            && in_array($template_key, hw_calling_public_review_templates_banned(), true)
        ) {
            return ['ok' => false, 'message' => __('That calling type is not allowed.', 'default')];
        }

        if (function_exists('hw_calling_poster_can_post')) {
            $gate = hw_calling_poster_can_post($poster_id);
            if (empty($gate['ok'])) {
                return ['ok' => false, 'message' => $gate['message'] ?? __('You cannot post right now.', 'default')];
            }
        }

        $title = sanitize_text_field((string) ($args['title'] ?? ''));
        $brief = sanitize_textarea_field((string) ($args['brief'] ?? ''));
        $reward_coins = max(0, (int) ($args['reward_coins'] ?? 0));
        $story_id = absint($args['story_id'] ?? 0);
        $reward_xp = max(0, min(50, (int) ($args['reward_xp'] ?? 0)));
        $max_slots = function_exists('hw_calling_poster_max_slots') ? hw_calling_poster_max_slots($poster_id) : 5;
        $slots = max(1, min($max_slots, (int) ($args['slots'] ?? 1)));

        if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($poster_id)) {
            return ['ok' => false, 'message' => __('Your account cannot post jobs right now.', 'default')];
        }

        if ($title === '' || strlen($title) < 4) {
            return ['ok' => false, 'message' => __('Title is too short.', 'default')];
        }
        if ($brief === '' || strlen($brief) < 12) {
            return ['ok' => false, 'message' => __('Brief must describe the work clearly.', 'default')];
        }
        $meta = hw_calling_sanitize_meta_input($args);
        $meta_json = wp_json_encode($meta);
        $scan_payload = $title . "\n" . $brief . ($meta['sample_text'] !== '' ? "\n" . $meta['sample_text'] : '');
        $text_scan = function_exists('hw_moderation_scan_text')
            ? hw_moderation_scan_text($scan_payload)
            : ['flagged' => false, 'reason' => '', 'matches' => []];
        if ($reward_coins < hw_hearthcoin_stake_min() || $reward_coins > hw_hearthcoin_stake_max()) {
            return ['ok' => false, 'message' => __('Reward must be within stake limits.', 'default')];
        }
        if ($story_id > 0) {
            $story = get_post($story_id);
            if (!$story || $story->post_type !== 'story' || (int) $story->post_author !== $poster_id) {
                if (!current_user_can('manage_options')) {
                    return ['ok' => false, 'message' => __('You can only attach jobs to your own stories.', 'default')];
                }
            }
        }

        $community_id = absint($args['community_id'] ?? 0);
        if ($community_id > 0) {
            if (function_exists('kchw_hw_load_social_v2')) {
                kchw_hw_load_social_v2();
            }
            if (!function_exists('hw_social_community_get') || !hw_social_community_get($community_id)) {
                return ['ok' => false, 'message' => __('Community not found.', 'default')];
            }
            if (function_exists('hw_social_membership_get')) {
                $mem = hw_social_membership_get($community_id, $poster_id);
                if (!$mem || ($mem['status'] ?? '') !== 'active') {
                    return ['ok' => false, 'message' => __('Join the community before posting a calling there.', 'default')];
                }
            }
        }

        if (function_exists('hw_calling_store_install_tables')) {
            hw_calling_store_install_tables();
        }
        $tbl = hw_calling_store_table('hw_callings');
        $now = current_time('mysql');
        $expires = gmdate('Y-m-d H:i:s', time() + (14 * DAY_IN_SECONDS));

        $wpdb->insert(
            $tbl,
            [
                'source' => $community_id > 0 ? 'community' : 'user',
                'template_key' => $template_key,
                'poster_id' => $poster_id,
                'community_id' => $community_id,
                'story_id' => $story_id,
                'chapter_id' => absint($args['chapter_id'] ?? 0),
                'title' => $title,
                'brief' => $brief,
                'meta_json' => is_string($meta_json) ? $meta_json : null,
                'reward_coins' => $reward_coins,
                'reward_xp' => $reward_xp,
                'reward_xp_track' => sanitize_key((string) ($args['reward_xp_track'] ?? 'reader')),
                'escrow_id' => 0,
                'slots' => $slots,
                'slots_filled' => 0,
                'status' => 'pending_escrow',
                'verify_mode' => sanitize_key((string) ($template['verify_mode'] ?? 'poster_confirm')),
                'trust_gate' => 0,
                'created_at' => $now,
                'expires_at' => $expires,
            ],
            ['%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s']
        );
        $calling_id = (int) $wpdb->insert_id;
        if ($calling_id <= 0) {
            return ['ok' => false, 'message' => __('Could not create calling.', 'default')];
        }

        $escrow = function_exists('hw_hearthcoin_escrow_hold_pool')
            ? hw_hearthcoin_escrow_hold_pool($poster_id, $calling_id, $reward_coins, $slots, 'calling_escrow_' . $calling_id)
            : hw_hearthcoin_escrow_hold($poster_id, $calling_id, $reward_coins, 'calling_escrow_' . $calling_id);
        if (empty($escrow['ok'])) {
            $wpdb->delete($tbl, ['id' => $calling_id], ['%d']);
            return ['ok' => false, 'message' => $escrow['message'] ?? __('Escrow failed.', 'default')];
        }

        $wpdb->update(
            $tbl,
            [
                'escrow_id' => (int) ($escrow['escrow_id'] ?? 0),
                'status' => 'open',
            ],
            ['id' => $calling_id],
            ['%d', '%s'],
            ['%d']
        );

        if (!empty($text_scan['flagged']) && function_exists('hw_moderation_enqueue_pattern')) {
            hw_moderation_enqueue_pattern(
                'calling',
                'calling:' . $calling_id,
                $poster_id,
                $text_scan,
                [
                    'title' => $title,
                    'excerpt' => $brief,
                    'url' => function_exists('hw_quest_board_url')
                        ? hw_quest_board_url(['calling' => 'peer_' . $calling_id])
                        : '',
                ],
                ['calling_id' => $calling_id]
            );
        }

        return [
            'ok' => true,
            'message' => sprintf(
                /* translators: 1: slot count 2: ember reward */
                __('Job posted for %1$d people. %2$d Embers locked per person.', 'default'),
                $slots,
                $reward_coins
            ),
            'calling_id' => $calling_id,
        ];
    }
}

if (!function_exists('hw_calling_claim_peer')) {
    /**
     * @return array{ok:bool,message:string,claim_id?:int}
     */
    function hw_calling_claim_peer($user_id, $calling_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $calling_id = absint($calling_id);
        if ($user_id <= 0 || $calling_id <= 0) {
            return ['ok' => false, 'message' => __('Invalid claim.', 'default')];
        }
        if (!function_exists('hw_calling_peer_posting_enabled') || !hw_calling_peer_posting_enabled()) {
            return ['ok' => false, 'message' => __('Peer jobs are not open yet.', 'default')];
        }
        $calling = hw_calling_get($calling_id);
        if (!$calling || ($calling['status'] ?? '') !== 'open') {
            return ['ok' => false, 'message' => __('That calling is not available.', 'default')];
        }
        if (!in_array((string) ($calling['source'] ?? ''), ['user', 'community'], true)) {
            return ['ok' => false, 'message' => __('That calling is not available.', 'default')];
        }
        if ((int) ($calling['poster_id'] ?? 0) === $user_id) {
            return ['ok' => false, 'message' => __('You cannot claim your own calling.', 'default')];
        }
        if (function_exists('hw_account_email_is_verified') && !hw_account_email_is_verified($user_id)) {
            $dust = (int) apply_filters('hw_calling_email_verify_claim_min_coins', 5, $user_id, $calling);
            if ((int) ($calling['reward_coins'] ?? 0) >= $dust) {
                return [
                    'ok' => false,
                    'message' => function_exists('hw_account_email_verification_required_message')
                        ? hw_account_email_verification_required_message()
                        : __('Confirm your email before accepting paid jobs.', 'default'),
                ];
            }
        }
        if (function_exists('hw_calling_account_age_ok')) {
            $dust = (int) apply_filters('hw_calling_account_age_claim_min_coins', 5, $user_id, $calling);
            if ((int) ($calling['reward_coins'] ?? 0) >= $dust) {
                $age = hw_calling_account_age_ok($user_id, 'claim');
                if (empty($age['ok'])) {
                    return ['ok' => false, 'message' => $age['message'] ?? __('Account too new to accept this job.', 'default')];
                }
            }
        }
        if (function_exists('hw_calling_bot_gate_ok')) {
            $dust = (int) apply_filters('hw_calling_bot_gate_claim_min_coins', 25, $user_id, $calling);
            if ((int) ($calling['reward_coins'] ?? 0) >= $dust) {
                $bot = hw_calling_bot_gate_ok('claim_peer', $user_id);
                if (empty($bot['ok'])) {
                    return ['ok' => false, 'message' => $bot['message'] ?? __('Bot check failed.', 'default')];
                }
            }
        }
        if ((int) ($calling['slots_filled'] ?? 0) >= (int) ($calling['slots'] ?? 1)) {
            return ['ok' => false, 'message' => __('All slots are filled.', 'default')];
        }

        $max_concurrent = function_exists('hw_calling_claimer_max_concurrent')
            ? hw_calling_claimer_max_concurrent($user_id)
            : 3;
        $active_peer = hw_calling_peer_active_claim_count($user_id);
        $active_platform = function_exists('hw_calling_active_claims') ? count(hw_calling_active_claims($user_id)) : 0;
        if (($active_peer + $active_platform) >= $max_concurrent) {
            return [
                'ok' => false,
                'message' => sprintf(
                    /* translators: %d: max concurrent jobs */
                    __('You can have at most %d active jobs (based on your reputation and rejection rate).', 'default'),
                    $max_concurrent
                ),
            ];
        }

        $max_daily = function_exists('hw_calling_claimer_max_daily')
            ? hw_calling_claimer_max_daily($user_id)
            : 10;
        if (hw_calling_peer_claims_today($user_id) >= $max_daily) {
            return [
                'ok' => false,
                'message' => sprintf(
                    /* translators: %d: daily claim cap */
                    __('Daily accept limit reached (%d). Try again tomorrow.', 'default'),
                    $max_daily
                ),
            ];
        }

        $claims_tbl = hw_calling_store_table('hw_calling_claims');
        $now = current_time('mysql');
        $deadline = gmdate('Y-m-d H:i:s', time() + (7 * DAY_IN_SECONDS));
        $story_id = (int) ($calling['story_id'] ?? 0);
        $quarantine = $story_id > 0
            ? gmdate('Y-m-d H:i:s', time() + (defined('HW_CALLING_QUARANTINE_SECONDS') ? HW_CALLING_QUARANTINE_SECONDS : DAY_IN_SECONDS))
            : null;

        $inserted = $wpdb->insert(
            $claims_tbl,
            [
                'calling_id' => $calling_id,
                'claimer_id' => $user_id,
                'status' => 'claimed',
                'evidence_json' => null,
                'reject_reason' => '',
                'settle_deadline' => $deadline,
                'quarantine_until' => $quarantine,
                'settled_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );
        if (!$inserted) {
            return ['ok' => false, 'message' => __('Could not accept (maybe already accepted).', 'default')];
        }

        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET slots_filled = slots_filled + 1 WHERE id=%d AND slots_filled < slots",
            hw_calling_store_table('hw_callings'),
            $calling_id
        ));

        return [
            'ok' => true,
            'message' => __('Job accepted. Submit your work for the poster to review.', 'default'),
            'claim_id' => (int) $wpdb->insert_id,
        ];
    }
}

if (!function_exists('hw_calling_peer_active_claim_count')) {
    function hw_calling_peer_active_claim_count($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        $tbl = hw_calling_store_table('hw_calling_claims');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return 0;
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE claimer_id=%d AND status IN ('claimed','submitted','pending_settle')",
            $tbl,
            $user_id
        ));
    }
}

if (!function_exists('hw_calling_peer_claims_today')) {
    function hw_calling_peer_claims_today($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        $tbl = hw_calling_store_table('hw_calling_claims');
        $day = current_time('Y-m-d');
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE claimer_id=%d AND DATE(created_at)=%s",
            $tbl,
            $user_id,
            $day
        ));
    }
}

if (!function_exists('hw_calling_settle_peer_claim')) {
    /**
     * Release escrow to claimer. Called on poster accept or auto-release.
     *
     * @return array{ok:bool,message:string}
     */
    function hw_calling_settle_peer_claim($claim_id, $claimer_id = 0) {
        global $wpdb;
        $claim_id = absint($claim_id);
        $claims_tbl = hw_calling_store_table('hw_calling_claims');
        $claim = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", $claims_tbl, $claim_id), ARRAY_A);
        if (!is_array($claim)) {
            return ['ok' => false, 'message' => __('Claim not found.', 'default')];
        }
        if (!in_array((string) ($claim['status'] ?? ''), ['claimed', 'submitted', 'pending_settle'], true)) {
            return ['ok' => false, 'message' => __('Claim already settled.', 'default')];
        }
        $claimer_id = $claimer_id > 0 ? $claimer_id : (int) ($claim['claimer_id'] ?? 0);
        $calling = hw_calling_get((int) ($claim['calling_id'] ?? 0));
        if (!$calling) {
            return ['ok' => false, 'message' => __('Calling not found.', 'default')];
        }
        $escrow_id = (int) ($calling['escrow_id'] ?? 0);
        if ($escrow_id <= 0) {
            return ['ok' => false, 'message' => __('No escrow for this calling.', 'default')];
        }

        if (function_exists('hw_calling_reciprocal_settle_blocked')) {
            $block = hw_calling_reciprocal_settle_blocked(
                (int) ($calling['poster_id'] ?? 0),
                $claimer_id
            );
            if (!empty($block['blocked'])) {
                return [
                    'ok' => false,
                    'message' => $block['message'] ?? __('Settle delayed — too many mutual rewards with this partner recently.', 'default'),
                ];
            }
        }

        $release = function_exists('hw_hearthcoin_escrow_release_slot')
            ? hw_hearthcoin_escrow_release_slot($escrow_id, $claimer_id)
            : hw_hearthcoin_escrow_release($escrow_id, $claimer_id);
        if (empty($release['ok'])) {
            return ['ok' => false, 'message' => $release['message'] ?? __('Release failed.', 'default')];
        }

        $now = current_time('mysql');
        $story_id = (int) ($calling['story_id'] ?? 0);
        $quarantine_until = $story_id > 0
            ? gmdate('Y-m-d H:i:s', time() + (defined('HW_CALLING_QUARANTINE_SECONDS') ? HW_CALLING_QUARANTINE_SECONDS : DAY_IN_SECONDS))
            : null;

        $wpdb->update(
            $claims_tbl,
            [
                'status' => 'verified',
                'quarantine_until' => $quarantine_until,
                'settled_at' => $now,
                'updated_at' => $now,
            ],
            ['id' => $claim_id],
            ['%s', '%s', '%s', '%s'],
            ['%d']
        );

        if (function_exists('hw_calling_standing_bump')) {
            hw_calling_standing_bump((int) ($calling['poster_id'] ?? 0), 'poster', 'accepted');
            hw_calling_standing_bump($claimer_id, 'claimer', 'verified');
        }

        hw_calling_maybe_close_peer_calling((int) $calling['id']);

        if (function_exists('hw_calling_notify_reward')) {
            hw_calling_notify_reward($claimer_id, [
                'title' => (string) ($calling['title'] ?? ''),
                'embers' => (int) ($calling['reward_coins'] ?? 0),
                'kind' => 'payout',
                'url' => function_exists('hw_job_board_url')
                    ? hw_job_board_url(['view' => 'mine'])
                    : '',
            ]);
        }

        /**
         * Decoupled post-settlement event. Marketplace code never calls gamification directly.
         */
        do_action(
            'hw_calling_peer_claim_settled',
            (int) ($calling['poster_id'] ?? 0),
            (int) $claimer_id,
            (int) ($calling['id'] ?? 0),
            (int) $claim_id
        );

        return ['ok' => true, 'message' => __('Reward released.', 'default')];
    }
}

if (!function_exists('hw_calling_maybe_close_peer_calling')) {
    function hw_calling_maybe_close_peer_calling($calling_id) {
        global $wpdb;
        $calling = hw_calling_get($calling_id);
        if (!$calling) {
            return;
        }
        $claims_tbl = hw_calling_store_table('hw_calling_claims');
        $openish = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE calling_id=%d AND status IN ('claimed','submitted','pending_settle')",
            $claims_tbl,
            absint($calling_id)
        ));
        $filled = (int) ($calling['slots_filled'] ?? 0);
        $slots = (int) ($calling['slots'] ?? 1);
        if ($openish === 0 && $filled >= $slots) {
            $wpdb->update(
                hw_calling_store_table('hw_callings'),
                ['status' => 'closed'],
                ['id' => absint($calling_id)],
                ['%s'],
                ['%d']
            );
        }
    }
}

if (!function_exists('hw_calling_submit_peer_claim')) {
    /**
     * Claimer submits evidence → pending_settle (poster has confirm window).
     *
     * @return array{ok:bool,message:string}
     */
    function hw_calling_submit_peer_claim($claimer_id, $claim_id, $evidence_text = '') {
        global $wpdb;
        $claimer_id = absint($claimer_id);
        $claim_id = absint($claim_id);
        $claims_tbl = hw_calling_store_table('hw_calling_claims');
        $claim = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", $claims_tbl, $claim_id), ARRAY_A);
        if (!is_array($claim) || (int) ($claim['claimer_id'] ?? 0) !== $claimer_id) {
            return ['ok' => false, 'message' => __('Claim not found.', 'default')];
        }
        if ((string) ($claim['status'] ?? '') !== 'claimed') {
            return ['ok' => false, 'message' => __('This claim cannot be submitted.', 'default')];
        }
        $evidence_text = trim(wp_strip_all_tags((string) $evidence_text));
        $min_len = (int) apply_filters('hw_calling_submit_min_length', 40, $claim);
        if (strlen($evidence_text) < $min_len) {
            return [
                'ok' => false,
                'message' => sprintf(
                    /* translators: %d: min chars */
                    __('Add more detail (at least %d characters) so the poster can review your work.', 'default'),
                    $min_len
                ),
            ];
        }

        $window = (int) apply_filters('hw_calling_poster_confirm_window_hours', 72, $claim);
        $window = max(24, min(168, $window));
        $now = current_time('mysql');
        $deadline = gmdate('Y-m-d H:i:s', time() + ($window * HOUR_IN_SECONDS));
        $evidence = [
            'text' => $evidence_text,
            'submitted_at' => time(),
        ];
        $wpdb->update(
            $claims_tbl,
            [
                'status' => 'pending_settle',
                'evidence_json' => wp_json_encode($evidence),
                'settle_deadline' => $deadline,
                'updated_at' => $now,
            ],
            ['id' => $claim_id],
            ['%s', '%s', '%s', '%s'],
            ['%d']
        );
        return [
            'ok' => true,
            'message' => sprintf(
                /* translators: %d: hours */
                __('Submitted. The poster has %d hours to accept, or Embers auto-release to you.', 'default'),
                $window
            ),
        ];
    }
}

if (!function_exists('hw_calling_accept_peer_claim')) {
    /**
     * @return array{ok:bool,message:string}
     */
    function hw_calling_accept_peer_claim($poster_id, $claim_id) {
        global $wpdb;
        $poster_id = absint($poster_id);
        $claim_id = absint($claim_id);
        $claims_tbl = hw_calling_store_table('hw_calling_claims');
        $claim = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", $claims_tbl, $claim_id), ARRAY_A);
        if (!is_array($claim)) {
            return ['ok' => false, 'message' => __('Claim not found.', 'default')];
        }
        $calling = hw_calling_get((int) ($claim['calling_id'] ?? 0));
        if (!$calling || (int) ($calling['poster_id'] ?? 0) !== $poster_id) {
            return ['ok' => false, 'message' => __('Not your job.', 'default')];
        }
        if (!in_array((string) ($claim['status'] ?? ''), ['pending_settle', 'submitted'], true)) {
            return ['ok' => false, 'message' => __('Nothing to accept yet.', 'default')];
        }
        return hw_calling_settle_peer_claim($claim_id, (int) ($claim['claimer_id'] ?? 0));
    }
}

if (!function_exists('hw_calling_reject_peer_claim')) {
    /**
     * @return array{ok:bool,message:string}
     */
    function hw_calling_reject_peer_claim($poster_id, $claim_id, $reason) {
        global $wpdb;
        $poster_id = absint($poster_id);
        $claim_id = absint($claim_id);
        $reason = sanitize_key((string) $reason);
        $allowed = function_exists('hw_calling_reject_reasons') ? array_keys(hw_calling_reject_reasons()) : [];
        if (!in_array($reason, $allowed, true)) {
            return ['ok' => false, 'message' => __('Pick a valid reject reason.', 'default')];
        }

        $claims_tbl = hw_calling_store_table('hw_calling_claims');
        $claim = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", $claims_tbl, $claim_id), ARRAY_A);
        if (!is_array($claim)) {
            return ['ok' => false, 'message' => __('Claim not found.', 'default')];
        }
        $calling = hw_calling_get((int) ($claim['calling_id'] ?? 0));
        if (!$calling || (int) ($calling['poster_id'] ?? 0) !== $poster_id) {
            return ['ok' => false, 'message' => __('Not your job.', 'default')];
        }
        if (!in_array((string) ($claim['status'] ?? ''), ['pending_settle', 'submitted', 'claimed'], true)) {
            return ['ok' => false, 'message' => __('This claim cannot be rejected.', 'default')];
        }

        $escrow_id = (int) ($calling['escrow_id'] ?? 0);
        if ($escrow_id > 0 && function_exists('hw_hearthcoin_escrow_refund_slot')) {
            $refund = hw_hearthcoin_escrow_refund_slot($escrow_id);
            if (empty($refund['ok'])) {
                return ['ok' => false, 'message' => $refund['message'] ?? __('Could not refund stake slot.', 'default')];
            }
        }

        $now = current_time('mysql');
        $story_id = (int) ($calling['story_id'] ?? 0);
        $quarantine_until = $story_id > 0
            ? gmdate('Y-m-d H:i:s', time() + (defined('HW_CALLING_QUARANTINE_SECONDS') ? HW_CALLING_QUARANTINE_SECONDS : DAY_IN_SECONDS))
            : null;

        $wpdb->update(
            $claims_tbl,
            [
                'status' => 'rejected',
                'reject_reason' => $reason,
                'quarantine_until' => $quarantine_until,
                'settled_at' => $now,
                'updated_at' => $now,
            ],
            ['id' => $claim_id],
            ['%s', '%s', '%s', '%s', '%s'],
            ['%d']
        );

        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET slots_filled = GREATEST(0, slots_filled - 1), status='open' WHERE id=%d",
            hw_calling_store_table('hw_callings'),
            (int) $calling['id']
        ));

        if (function_exists('hw_calling_standing_bump')) {
            hw_calling_standing_bump($poster_id, 'poster', 'rejected');
            hw_calling_standing_bump((int) ($claim['claimer_id'] ?? 0), 'claimer', 'rejected');
        }

        return ['ok' => true, 'message' => __('Submission rejected. Slot reopened for another claimer.', 'default')];
    }
}

if (!function_exists('hw_calling_auto_release_due_claims')) {
    /**
     * Silence = pay claimer. Cron entrypoint.
     */
    function hw_calling_auto_release_due_claims($limit = 40) {
        global $wpdb;
        $limit = max(1, min(100, (int) $limit));
        $claims_tbl = hw_calling_store_table('hw_calling_claims');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $claims_tbl)) !== $claims_tbl) {
            return 0;
        }
        $now = current_time('mysql');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, claimer_id FROM %i
             WHERE status='pending_settle' AND settle_deadline IS NOT NULL AND settle_deadline <= %s
             ORDER BY settle_deadline ASC
             LIMIT %d",
            $claims_tbl,
            $now,
            $limit
        ), ARRAY_A);
        $n = 0;
        foreach ((array) $rows as $row) {
            $res = hw_calling_settle_peer_claim((int) ($row['id'] ?? 0), (int) ($row['claimer_id'] ?? 0));
            if (!empty($res['ok'])) {
                $n++;
            }
        }
        return $n;
    }
}

if (!function_exists('hw_calling_list_pending_for_poster')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_calling_list_pending_for_poster($poster_id, $limit = 20) {
        global $wpdb;
        $poster_id = absint($poster_id);
        $limit = max(1, min(50, (int) $limit));
        if ($poster_id <= 0) {
            return [];
        }
        $claims = hw_calling_store_table('hw_calling_claims');
        $callings = hw_calling_store_table('hw_callings');
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.*, cl.id AS claim_id, cl.status AS claim_status, cl.evidence_json, cl.settle_deadline, cl.claimer_id, cl.reject_reason
                 FROM %i cl
                 INNER JOIN %i c ON c.id = cl.calling_id
                 WHERE c.poster_id=%d AND cl.status='pending_settle'
                 ORDER BY cl.settle_deadline ASC
                 LIMIT %d",
                $claims,
                $callings,
                $poster_id,
                $limit
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_calling_list_active_for_claimer')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_calling_list_active_for_claimer($claimer_id, $limit = 20) {
        global $wpdb;
        $claimer_id = absint($claimer_id);
        $limit = max(1, min(50, (int) $limit));
        if ($claimer_id <= 0) {
            return [];
        }
        $claims = hw_calling_store_table('hw_calling_claims');
        $callings = hw_calling_store_table('hw_callings');
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.*, cl.id AS claim_id, cl.status AS claim_status, cl.evidence_json, cl.settle_deadline
                 FROM %i cl
                 INNER JOIN %i c ON c.id = cl.calling_id
                 WHERE cl.claimer_id=%d AND cl.status IN ('claimed','submitted','pending_settle')
                 ORDER BY cl.updated_at DESC
                 LIMIT %d",
                $claims,
                $callings,
                $claimer_id,
                $limit
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_calling_list_history_for_claimer')) {
    /**
     * Settled / rejected peer claims for My Jobs history.
     *
     * @return list<array<string,mixed>>
     */
    function hw_calling_list_history_for_claimer($claimer_id, $limit = 20) {
        global $wpdb;
        $claimer_id = absint($claimer_id);
        $limit = max(1, min(50, (int) $limit));
        if ($claimer_id <= 0) {
            return [];
        }
        $claims = hw_calling_store_table('hw_calling_claims');
        $callings = hw_calling_store_table('hw_callings');
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.*, cl.id AS claim_id, cl.status AS claim_status, cl.settled_at, cl.reject_reason, cl.updated_at
                 FROM %i cl
                 INNER JOIN %i c ON c.id = cl.calling_id
                 WHERE cl.claimer_id=%d AND cl.status IN ('verified','rejected')
                 ORDER BY COALESCE(cl.settled_at, cl.updated_at) DESC
                 LIMIT %d",
                $claims,
                $callings,
                $claimer_id,
                $limit
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_calling_list_posted_for_poster')) {
    /**
     * Jobs this user posted (open + closed) for My Jobs.
     *
     * @return list<array<string,mixed>>
     */
    function hw_calling_list_posted_for_poster($poster_id, $limit = 20) {
        global $wpdb;
        $poster_id = absint($poster_id);
        $limit = max(1, min(50, (int) $limit));
        if ($poster_id <= 0) {
            return [];
        }
        $callings = hw_calling_store_table('hw_callings');
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i
                 WHERE poster_id=%d AND source='user'
                 ORDER BY created_at DESC
                 LIMIT %d",
                $callings,
                $poster_id,
                $limit
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_calling_cancel_peer_calling')) {
    /**
     * Cancel an open peer calling. Refunds only unclaimed escrow slots.
     * Active claims (claimed / submitted / pending_settle) keep their held slots and still settle.
     *
     * @return array{ok:bool,message:string,refunded?:int}
     */
    function hw_calling_cancel_peer_calling($calling_id, $actor_id = 0) {
        global $wpdb;
        $calling_id = absint($calling_id);
        $actor_id = absint($actor_id);
        $calling = hw_calling_get($calling_id);
        if (!$calling || !in_array((string) ($calling['status'] ?? ''), ['open', 'pending_escrow'], true)) {
            return ['ok' => false, 'message' => __('Cannot cancel.', 'default')];
        }
        if ($actor_id > 0 && (int) ($calling['poster_id'] ?? 0) !== $actor_id && !current_user_can('manage_options')) {
            return ['ok' => false, 'message' => __('Not your job.', 'default')];
        }

        $claims_tbl = hw_calling_store_table('hw_calling_claims');
        $active = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE calling_id=%d AND status IN ('claimed','submitted','pending_settle')",
            $claims_tbl,
            $calling_id
        ));

        $escrow_id = (int) ($calling['escrow_id'] ?? 0);
        $refunded = 0;
        if ($escrow_id > 0 && function_exists('hw_hearthcoin_escrow_refund_remaining_slots')) {
            $refund = hw_hearthcoin_escrow_refund_remaining_slots($escrow_id, $active);
            if (empty($refund['ok'])) {
                return [
                    'ok' => false,
                    'message' => $refund['message'] ?? __('Could not refund unused stake.', 'default'),
                ];
            }
            $refunded = (int) ($refund['refunded'] ?? 0);
        } elseif ($escrow_id > 0 && $active === 0 && function_exists('hw_hearthcoin_escrow_refund')) {
            $full = hw_hearthcoin_escrow_refund($escrow_id);
            if (empty($full['ok'])) {
                return ['ok' => false, 'message' => $full['message'] ?? __('Could not refund stake.', 'default')];
            }
            $refunded = 1;
        }

        $wpdb->update(
            hw_calling_store_table('hw_callings'),
            ['status' => 'cancelled'],
            ['id' => $calling_id],
            ['%s'],
            ['%d']
        );

        $msg = $active > 0
            ? __('Job closed to new claims. Active submissions still settle; unused Embers were refunded.', 'default')
            : __('Job cancelled and unused Embers refunded.', 'default');

        return ['ok' => true, 'message' => $msg, 'refunded' => $refunded];
    }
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