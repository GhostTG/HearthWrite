<?php
/**
 * HearthWrite Jobs Board (legacy: Callings) — Phase 1–2
 *
 * Product name: Job Board. Internal module still uses hw_quest_board_* helpers.
 *
 * @see docs/quest-board-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

/** User meta: list of claim rows. */
define('HW_CALLING_CLAIMS_META', 'hw_calling_claims_v1');

/** Quarantine duration after claim terminal (seconds). */
define('HW_CALLING_QUARANTINE_SECONDS', DAY_IN_SECONDS);

/* =============================================================================
   Attribution / discovery quarantine (Phase 1 stubs)
============================================================================= */

if (!function_exists('hw_calling_score_quarantine')) {
    /**
     * Whether (user, story) score-facing stats must be ignored for organic discovery.
     * Active claim on story S OR within 24h after that claim ends.
     *
     * @param int $user_id
     * @param int $story_id
     */
    function hw_calling_score_quarantine($user_id, $story_id) {
        $user_id = absint($user_id);
        $story_id = absint($story_id);
        if ($user_id <= 0 || $story_id <= 0) {
            return false;
        }

        $now = time();
        foreach (hw_calling_user_claims($user_id) as $claim) {
            if ((int) ($claim['story_id'] ?? 0) !== $story_id) {
                continue;
            }
            $status = (string) ($claim['status'] ?? '');
            if (in_array($status, ['claimed', 'submitted', 'pending_settle'], true)) {
                return true;
            }
            $until = (int) ($claim['quarantine_until'] ?? 0);
            if ($until > $now) {
                return true;
            }
        }

        // Peer table claims (story-scoped).
        if (function_exists('hw_calling_store_table')) {
            global $wpdb;
            $claims = hw_calling_store_table('hw_calling_claims');
            $callings = hw_calling_store_table('hw_callings');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $claims)) === $claims) {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT cl.status, cl.quarantine_until
                     FROM %i cl
                     INNER JOIN %i c ON c.id = cl.calling_id
                     WHERE cl.claimer_id=%d AND c.story_id=%d
                     ORDER BY cl.updated_at DESC
                     LIMIT 1",
                    $claims,
                    $callings,
                    $user_id,
                    $story_id
                ), ARRAY_A);
                if (is_array($row)) {
                    $status = (string) ($row['status'] ?? '');
                    if (in_array($status, ['claimed', 'submitted', 'pending_settle'], true)) {
                        return true;
                    }
                    $until_raw = (string) ($row['quarantine_until'] ?? '');
                    if ($until_raw !== '') {
                        $until = strtotime($until_raw);
                        if ($until && $until > $now) {
                            return true;
                        }
                    }
                }
            }
        }

        /**
         * Allow discovery writers to add extra quarantine rules.
         *
         * @param bool $quarantine
         * @param int  $user_id
         * @param int  $story_id
         */
        return (bool) apply_filters('hw_calling_score_quarantine', false, $user_id, $story_id);
    }
}

if (!function_exists('hw_calling_attribution_writer_audit_list')) {
    /**
     * Discovery-facing writers that must consult the quarantine gate.
     *
     * This used to be a hand-maintained list of prose descriptions that nothing
     * verified. It now derives from hw_discovery_ingest_writers(), which is
     * enforced by the infra DriftCheck `discovery_ingest_coverage` rule and by
     * the DiscoveryIngestTest integration test.
     *
     * @return list<string>
     */
    function hw_calling_attribution_writer_audit_list() {
        $list = function_exists('hw_discovery_ingest_writers')
            ? array_keys(hw_discovery_ingest_writers())
            : [];
        return (array) apply_filters('hw_calling_attribution_writer_audit_list', $list);
    }
}

if (!function_exists('hw_calling_board_referrer_is_quarantined')) {
    /**
     * Board page / board→story traffic never feeds discovery (Phase 1 stub).
     * Call from tracking open writers when referrer/utm indicates quest-board.
     */
    function hw_calling_board_referrer_is_quarantined($referrer = '') {
        $ref = strtolower((string) $referrer);
        if ($ref !== '' && (strpos($ref, '/quest-board') !== false || strpos($ref, '/job-board') !== false || strpos($ref, 'calling_id=') !== false)) {
            return true;
        }
        if (!empty($_REQUEST['hw_calling']) || !empty($_REQUEST['calling_id'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return true;
        }
        return (bool) apply_filters('hw_calling_board_referrer_is_quarantined', false, $referrer);
    }
}

/* =============================================================================
   Claim storage
============================================================================= */

if (!function_exists('hw_calling_user_claims')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_calling_user_claims($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        $raw = get_user_meta($user_id, HW_CALLING_CLAIMS_META, true);
        if (!is_array($raw) || empty($raw['claims']) || !is_array($raw['claims'])) {
            return [];
        }
        return array_values($raw['claims']);
    }
}

if (!function_exists('hw_calling_save_user_claims')) {
    /**
     * @param list<array<string,mixed>> $claims
     */
    function hw_calling_save_user_claims($user_id, array $claims) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return;
        }
        // Keep last 40 claims.
        if (count($claims) > 40) {
            $claims = array_slice($claims, -40);
        }
        update_user_meta($user_id, HW_CALLING_CLAIMS_META, ['claims' => array_values($claims), 'v' => 1]);
    }
}

if (!function_exists('hw_calling_active_claims')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_calling_active_claims($user_id) {
        $out = [];
        foreach (hw_calling_user_claims($user_id) as $c) {
            if (in_array((string) ($c['status'] ?? ''), ['claimed', 'submitted', 'pending_settle'], true)) {
                $out[] = $c;
            }
        }
        return $out;
    }
}

/* =============================================================================
   Platform catalog (Phase 1 — Wisps; no public-review completion)
============================================================================= */

if (!function_exists('hw_calling_platform_catalog')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_calling_platform_catalog() {
        $arena_url = function_exists('hw_arena_url') ? hw_arena_url() : home_url('/writing-arena/');
        $communities = home_url('/communities/');
        $explore = home_url('/explore/');

        $catalog = [
            [
                'key' => 'platform_read_chapter',
                'source' => 'platform',
                'template_key' => 'beta_read',
                'taxonomy' => 'reader',
                'title' => __('First ember', 'default'),
                'tagline' => __('Read a chapter. Light your first ember.', 'default'),
                'brief' => __('Open any story and finish a chapter. Accept first, then read.', 'default'),
                'xp' => 15,
                'track' => 'reader',
                'quest_type' => __('Reading', 'default'),
                'difficulty' => 1,
                'difficulty_label' => __('Easy', 'default'),
                'repeatable' => __('Daily', 'default'),
                'estimate' => __('~10 min', 'default'),
                'series' => __('First Steps', 'default'),
                'requirements' => __('None! This calling is available to all Wanderers.', 'default'),
                'steps' => [
                    ['title' => __('Pick a story', 'default'), 'body' => __('Choose any story from the Explore page or your Library.', 'default')],
                    ['title' => __('Read one chapter', 'default'), 'body' => __('Open the story and read one full chapter.', 'default')],
                    ['title' => __('Ember is yours', 'default'), 'body' => __('When you finish the chapter, Wisps settle automatically.', 'default')],
                ],
                'verify_mode' => 'auto_hook',
                'hook' => 'hw_tracking_chapter_completed',
                'cta_hint' => __('Explore stories', 'default'),
                'cta_url' => $explore,
                'official' => true,
            ],
            [
                'key' => 'platform_community_react',
                'source' => 'platform',
                'template_key' => 'welcome_member',
                'taxonomy' => 'community',
                'title' => __('Spark a reaction', 'default'),
                'tagline' => __('Leave one reaction in a community room.', 'default'),
                'brief' => __('Leave one reaction in a community room.', 'default'),
                'xp' => 10,
                'track' => 'reader',
                'quest_type' => __('Community', 'default'),
                'difficulty' => 1,
                'difficulty_label' => __('Easy', 'default'),
                'repeatable' => __('Daily', 'default'),
                'estimate' => __('~5 min', 'default'),
                'series' => __('First Steps', 'default'),
                'requirements' => __('None — open to all Wanderers.', 'default'),
                'steps' => [
                    ['title' => __('Open Communities', 'default'), 'body' => __('Visit any community room on HearthWrite.', 'default')],
                    ['title' => __('React once', 'default'), 'body' => __('Leave a single reaction on a post or reply.', 'default')],
                    ['title' => __('Settle', 'default'), 'body' => __('Wisps land when the reaction is recorded.', 'default')],
                ],
                'verify_mode' => 'auto_hook',
                'hook' => 'hw_community_after_react',
                'cta_hint' => __('Visit Communities', 'default'),
                'cta_url' => $communities,
                'official' => true,
            ],
            [
                'key' => 'platform_chapter_comment',
                'source' => 'platform',
                'template_key' => 'chapter_feedback',
                'taxonomy' => 'feedback',
                'title' => __('Leave a chapter note', 'default'),
                'tagline' => __('A craft note — not a story-page star review.', 'default'),
                'brief' => __('Comment on a chapter (craft note — not a story-page star review).', 'default'),
                'xp' => 12,
                'track' => 'reader',
                'quest_type' => __('Feedback', 'default'),
                'difficulty' => 2,
                'difficulty_label' => __('Easy', 'default'),
                'repeatable' => __('Daily', 'default'),
                'estimate' => __('~15 min', 'default'),
                'series' => __('Craft Path', 'default'),
                'requirements' => __('None — open to all Wanderers.', 'default'),
                'steps' => [
                    ['title' => __('Find a chapter', 'default'), 'body' => __('Open any published chapter.', 'default')],
                    ['title' => __('Leave a note', 'default'), 'body' => __('Write a thoughtful chapter comment about craft.', 'default')],
                    ['title' => __('Settle', 'default'), 'body' => __('Wisps settle when the comment is created.', 'default')],
                ],
                'verify_mode' => 'auto_hook',
                'hook' => 'hw_chapter_comment_created',
                'cta_hint' => __('Find a chapter', 'default'),
                'cta_url' => $explore,
                'official' => true,
            ],
            [
                'key' => 'platform_community_post',
                'source' => 'platform',
                'template_key' => 'welcome_member',
                'taxonomy' => 'community',
                'title' => __('Speak at the hearth', 'default'),
                'tagline' => __('Post once in a community topic.', 'default'),
                'brief' => __('Post once in a community topic.', 'default'),
                'xp' => 12,
                'track' => 'reader',
                'quest_type' => __('Community', 'default'),
                'difficulty' => 2,
                'difficulty_label' => __('Easy', 'default'),
                'repeatable' => __('Daily', 'default'),
                'estimate' => __('~10 min', 'default'),
                'series' => __('First Steps', 'default'),
                'requirements' => __('None — open to all Wanderers.', 'default'),
                'steps' => [
                    ['title' => __('Open Communities', 'default'), 'body' => __('Pick a room that fits you.', 'default')],
                    ['title' => __('Post once', 'default'), 'body' => __('Share a reply or start a short topic.', 'default')],
                    ['title' => __('Settle', 'default'), 'body' => __('Wisps land when your post is published.', 'default')],
                ],
                'verify_mode' => 'auto_hook',
                'hook' => 'hw_community_after_reply',
                'cta_hint' => __('Communities', 'default'),
                'cta_url' => $communities,
                'official' => true,
            ],
            [
                'key' => 'platform_follow_story',
                'source' => 'platform',
                'template_key' => 'shelf_share',
                'taxonomy' => 'discovery',
                'title' => __('Follow a flame', 'default'),
                'tagline' => __('Follow a story you want to keep up with.', 'default'),
                'brief' => __('Follow a story you want to keep up with.', 'default'),
                'xp' => 20,
                'track' => 'reader',
                'quest_type' => __('Discovery', 'default'),
                'difficulty' => 1,
                'difficulty_label' => __('Easy', 'default'),
                'repeatable' => __('Daily', 'default'),
                'estimate' => __('~5 min', 'default'),
                'series' => __('First Steps', 'default'),
                'requirements' => __('None — open to all Wanderers.', 'default'),
                'steps' => [
                    ['title' => __('Explore', 'default'), 'body' => __('Browse stories on Explore.', 'default')],
                    ['title' => __('Follow', 'default'), 'body' => __('Follow one story you want to return to.', 'default')],
                    ['title' => __('Settle', 'default'), 'body' => __('Wisps settle when the follow is recorded.', 'default')],
                ],
                'verify_mode' => 'auto_hook',
                'hook' => 'hw_interaction_event',
                'cta_hint' => __('Explore', 'default'),
                'cta_url' => $explore,
                'official' => true,
            ],
            [
                'key' => 'platform_arena_response',
                'source' => 'platform',
                'template_key' => 'prompt_adjacent',
                'taxonomy' => 'competition',
                'title' => __('Answer the weekly invitation', 'default'),
                'tagline' => __('Submit in Weekly Prompts — the board points to Arena.', 'default'),
                'brief' => __('Submit a response in Weekly Prompts (Arena). The board does not run contests.', 'default'),
                'xp' => 50,
                'track' => 'reader',
                'quest_type' => __('Competition', 'default'),
                'difficulty' => 3,
                'difficulty_label' => __('Medium', 'default'),
                'repeatable' => __('Weekly', 'default'),
                'estimate' => __('~45 min', 'default'),
                'series' => __('Weekly Path', 'default'),
                'requirements' => __('None — open to all Wanderers.', 'default'),
                'steps' => [
                    ['title' => __('Open Weekly Prompts', 'default'), 'body' => __('Visit Weekly Prompts.', 'default')],
                    ['title' => __('Submit a response', 'default'), 'body' => __('Publish an entry for the current prompt.', 'default')],
                    ['title' => __('Settle', 'default'), 'body' => __('Wisps land when your submission is published.', 'default')],
                ],
                'verify_mode' => 'auto_hook',
                'hook' => 'hw_arena_submission_published',
                'cta_hint' => __('Weekly Prompts', 'default'),
                'cta_url' => $arena_url,
                'official' => true,
            ],
            [
                'key' => 'platform_publish_chapter',
                'source' => 'platform',
                'template_key' => 'chapter_feedback',
                'taxonomy' => 'author',
                'title' => __('Publish a chapter', 'default'),
                'tagline' => __('Ship a chapter on one of your stories.', 'default'),
                'brief' => __('Ship a chapter on one of your stories.', 'default'),
                'xp' => 80,
                'track' => 'author',
                'quest_type' => __('Author', 'default'),
                'difficulty' => 3,
                'difficulty_label' => __('Medium', 'default'),
                'repeatable' => __('Weekly', 'default'),
                'estimate' => __('~2 hr', 'default'),
                'series' => __('Emberwright', 'default'),
                'requirements' => __('You need a story you can publish chapters on.', 'default'),
                'steps' => [
                    ['title' => __('Open Studio', 'default'), 'body' => __('Go to your author dashboard.', 'default')],
                    ['title' => __('Publish', 'default'), 'body' => __('Publish a new chapter on one of your stories.', 'default')],
                    ['title' => __('Settle', 'default'), 'body' => __('Wisps land when the chapter is published.', 'default')],
                ],
                'verify_mode' => 'auto_hook',
                'hook' => 'transition_post_status',
                'cta_hint' => __('Open Studio', 'default'),
                'cta_url' => home_url('/studio/'),
                'official' => true,
            ],
        ];

        foreach ($catalog as $i => $item) {
            $catalog[$i]['wisps'] = (int) ($item['wisps'] ?? $item['xp'] ?? 0);
        }

        /**
         * @param list<array<string,mixed>> $catalog
         */
        return (array) apply_filters('hw_calling_platform_catalog', $catalog);
    }
}

if (!function_exists('hw_calling_job_is_official')) {
    /**
     * @param array<string,mixed> $row
     */
    function hw_calling_job_is_official(array $row) {
        if (!empty($row['official'])) {
            return true;
        }
        $source = (string) ($row['source'] ?? '');
        return $source === 'platform';
    }
}

if (!function_exists('hw_calling_reward_wisps')) {
    /**
     * Official jobs pay Wisps. Peer jobs do not.
     *
     * @param array<string,mixed> $row
     */
    function hw_calling_reward_wisps(array $row) {
        if (!hw_calling_job_is_official($row)) {
            return 0;
        }
        return max(0, (int) ($row['wisps'] ?? $row['xp'] ?? 0));
    }
}

if (!function_exists('hw_calling_catalog_by_key')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_calling_catalog_by_key($key) {
        $key = sanitize_key((string) $key);
        foreach (hw_calling_platform_catalog() as $row) {
            if (($row['key'] ?? '') === $key) {
                return $row;
            }
        }
        return null;
    }
}

if (!function_exists('hw_calling_public_review_templates_banned')) {
    /**
     * Template keys that must never be offered (paid public story reviews).
     *
     * @return list<string>
     */
    function hw_calling_public_review_templates_banned() {
        return (array) apply_filters('hw_calling_public_review_templates_banned', [
            'leave_public_review',
            'leave_review',
            'story_star_rating',
            'public_review',
        ]);
    }
}

if (!function_exists('hw_calling_peer_posting_enabled')) {
    function hw_calling_peer_posting_enabled() {
        // Hard launch: option defaults on; set option to 0 or filter false to disable.
        $default = (bool) get_option('hw_calling_peer_posting_enabled', true);
        return (bool) apply_filters('hw_calling_peer_posting_enabled', $default);
    }
}

/* =============================================================================
   Claim / settle
============================================================================= */

if (!function_exists('hw_calling_claim')) {
    /**
     * @return array{ok:bool,message:string,claim?:array<string,mixed>}
     */
    function hw_calling_claim($user_id, $calling_key) {
        $user_id = absint($user_id);
        $calling_key = sanitize_key((string) $calling_key);
        if ($user_id <= 0 || !is_user_logged_in() || get_current_user_id() !== $user_id) {
            return ['ok' => false, 'message' => __('Sign in to accept a job.', 'default')];
        }

        $def = hw_calling_catalog_by_key($calling_key);
        if (!$def) {
            return ['ok' => false, 'message' => __('That job is not available.', 'default')];
        }
        if (in_array((string) ($def['template_key'] ?? ''), hw_calling_public_review_templates_banned(), true)) {
            return ['ok' => false, 'message' => __('Public story reviews cannot be accepted as jobs.', 'default')];
        }

        $claims = hw_calling_user_claims($user_id);
        $active = 0;
        $day = current_time('Y-m-d');
        $claimed_today = 0;
        foreach ($claims as $c) {
            if (in_array((string) ($c['status'] ?? ''), ['claimed', 'submitted', 'pending_settle'], true)) {
                $active++;
                if (($c['calling_key'] ?? '') === $calling_key) {
                    return ['ok' => false, 'message' => __('You already accepted this job.', 'default')];
                }
            }
            if (!empty($c['claimed_day']) && $c['claimed_day'] === $day) {
                $claimed_today++;
            }
        }
        if ($active >= 3) {
            return ['ok' => false, 'message' => __('You can have at most 3 active jobs.', 'default')];
        }
        if ($claimed_today >= 10) {
            return ['ok' => false, 'message' => __('Daily accept limit reached. Try again tomorrow.', 'default')];
        }

        // One verified settle per calling key per calendar day (anti-farm).
        foreach ($claims as $c) {
            if (($c['calling_key'] ?? '') === $calling_key
                && ($c['status'] ?? '') === 'verified'
                && ($c['verified_day'] ?? '') === $day
            ) {
                return ['ok' => false, 'message' => __('You already completed this official job today.', 'default')];
            }
        }

        $claim = [
            'id' => uniqid('cl_', true),
            'calling_key' => $calling_key,
            'template_key' => (string) ($def['template_key'] ?? ''),
            'taxonomy' => (string) ($def['taxonomy'] ?? ''),
            'status' => 'claimed',
            'story_id' => 0,
            'claimed_at' => time(),
            'claimed_day' => $day,
            'verified_at' => 0,
            'verified_day' => '',
            'quarantine_until' => 0,
            'source' => 'platform',
        ];
        $claims[] = $claim;
        hw_calling_save_user_claims($user_id, $claims);

        // Evidence-first: if the work was already done today (e.g. read then Accept), settle now.
        $hook = (string) ($def['hook'] ?? '');
        $settled = false;
        if ($hook !== '' && function_exists('hw_calling_user_has_hook_evidence_today') && hw_calling_user_has_hook_evidence_today($user_id, $hook)) {
            $settled = hw_calling_try_settle_hook($user_id, $hook, 0);
        }

        if ($settled) {
            return [
                'ok' => true,
                'message' => __('Job complete — reward claimed.', 'default'),
                'claim' => $claim,
                'settled' => true,
            ];
        }

        return ['ok' => true, 'message' => __('Job accepted. Finish the work to claim your reward.', 'default'), 'claim' => $claim];
    }
}

if (!function_exists('hw_calling_user_has_hook_evidence_today')) {
    /**
     * True when the user already produced settle-eligible evidence for this hook today.
     */
    function hw_calling_user_has_hook_evidence_today($user_id, $hook) {
        $user_id = absint($user_id);
        $hook = (string) $hook;
        if ($user_id <= 0 || $hook === '') {
            return false;
        }

        if ($hook === 'hw_tracking_chapter_completed' && function_exists('hw_progression_log_table')) {
            if (function_exists('hw_progression_quest_done_today_or_week')
                && hw_progression_quest_done_today_or_week($user_id, 'read_chapter')
            ) {
                return true;
            }
            global $wpdb;
            $tbl = hw_progression_log_table();
            $day_start = current_time('Y-m-d') . ' 00:00:00';
            $found = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM %i WHERE user_id=%d AND reason=%s AND created_at >= %s LIMIT 1",
                $tbl,
                $user_id,
                'chapter_complete',
                $day_start
            ));
            return $found > 0;
        }

        // Community / comment / arena / follow: check same-day personal quest completion when mapped.
        if (function_exists('hw_progression_quest_done_today_or_week')) {
            $map = [
                'hw_community_after_react' => 'community_react',
                'hw_community_after_reply' => 'community_post',
                'hw_chapter_comment_created' => 'chapter_comment',
                'hw_arena_submission_published' => 'arena_response',
                'hw_interaction_event' => 'follow_story',
            ];
            $verb = $map[$hook] ?? '';
            if ($verb !== '') {
                return (bool) hw_progression_quest_done_today_or_week($user_id, $verb);
            }
        }

        return false;
    }
}

if (!function_exists('hw_calling_notify_reward')) {
    /**
     * In-app notification for job completion / payout.
     *
     * @param array{title?:string,xp?:int,wisps?:int,embers?:int,url?:string,kind?:string} $args
     */
    function hw_calling_notify_reward($user_id, array $args = []) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('hw_notifications_insert')) {
            return;
        }

        $job_title = trim((string) ($args['title'] ?? ''));
        $xp = max(0, (int) ($args['xp'] ?? 0));
        $wisps = max(0, (int) ($args['wisps'] ?? 0));
        $embers = max(0, (int) ($args['embers'] ?? 0));
        $kind = sanitize_key((string) ($args['kind'] ?? 'complete'));
        $url = (string) ($args['url'] ?? '');
        if ($url === '' && function_exists('hw_job_board_url')) {
            $url = hw_job_board_url(['view' => 'mine']);
        } elseif ($url === '' && function_exists('hw_quest_board_url')) {
            $url = hw_quest_board_url(['view' => 'mine']);
        }

        $bits = [];
        if ($wisps > 0) {
            $bits[] = sprintf(/* translators: %d: Wisp amount */ __('+%d Wisps', 'default'), $wisps);
        }
        if ($xp > 0) {
            $bits[] = sprintf(/* translators: %d: XP amount */ __('+%d XP', 'default'), $xp);
        }
        if ($embers > 0) {
            $currency = function_exists('hw_quest_board_currency_label')
                ? hw_quest_board_currency_label(true)
                : __('Embers', 'default');
            $bits[] = sprintf(
                /* translators: 1: amount, 2: currency name */
                __('+%1$d %2$s', 'default'),
                $embers,
                $currency
            );
        }
        $reward = $bits !== [] ? implode(' · ', $bits) : '';

        if ($kind === 'payout') {
            $headline = $job_title !== ''
                ? sprintf(/* translators: %s: job title */ __('Reward paid — %s', 'default'), $job_title)
                : __('Job reward paid', 'default');
            $type = 'calling_payout';
        } else {
            $headline = $job_title !== ''
                ? sprintf(/* translators: %s: job title */ __('Job complete — %s', 'default'), $job_title)
                : __('Job complete', 'default');
            $type = 'calling_complete';
        }

        hw_notifications_insert(
            'user_' . $user_id,
            $type,
            0,
            0,
            [
                'title' => $headline,
                'detail' => $reward,
                'story_title' => $reward,
                'url' => $url,
                'xp' => $xp,
                'wisps' => $wisps,
                'embers' => $embers,
                'job_title' => $job_title,
            ]
        );
    }
}

if (!function_exists('hw_calling_try_settle_hook')) {
    /**
     * Settle the first matching active claim for a hook + optional story scope.
     *
     * @param int    $user_id
     * @param string $hook
     * @param int    $story_id
     * @return bool
     */
    function hw_calling_try_settle_hook($user_id, $hook, $story_id = 0) {
        $user_id = absint($user_id);
        $hook = (string) $hook;
        $story_id = absint($story_id);
        if ($user_id <= 0 || $hook === '') {
            return false;
        }

        $claims = hw_calling_user_claims($user_id);
        $changed = false;
        $settled_def = null;
        $settled_wisps = 0;
        foreach ($claims as $i => $c) {
            if (($c['status'] ?? '') !== 'claimed') {
                continue;
            }
            $def = hw_calling_catalog_by_key((string) ($c['calling_key'] ?? ''));
            if (!$def || ($def['hook'] ?? '') !== $hook) {
                continue;
            }

            $wisps = hw_calling_reward_wisps($def);
            $calling_key = sanitize_key((string) ($c['calling_key'] ?? ''));
            $ref = 'calling_' . $calling_key . '_' . current_time('Y-m-d') . '_' . sanitize_key((string) ($c['id'] ?? ''));

            if ($wisps > 0 && function_exists('hw_wisps_grant')) {
                hw_wisps_grant($user_id, $wisps, 'calling_complete', $ref, [
                    'calling_key' => $calling_key,
                ]);
            }

            $claims[$i]['status'] = 'verified';
            $claims[$i]['verified_at'] = time();
            $claims[$i]['verified_day'] = current_time('Y-m-d');
            if ($story_id > 0) {
                $claims[$i]['story_id'] = $story_id;
                $claims[$i]['quarantine_until'] = time() + HW_CALLING_QUARANTINE_SECONDS;
            } else {
                // No story scope: still end claim; quarantine N/A.
                $claims[$i]['quarantine_until'] = 0;
            }
            $changed = true;
            $settled_def = $def;
            $settled_wisps = $wisps;
            break; // one settle per event
        }

        if ($changed) {
            hw_calling_save_user_claims($user_id, $claims);
            if (is_array($settled_def) && function_exists('hw_calling_notify_reward')) {
                $coins = (int) ($settled_def['coins'] ?? 0);
                hw_calling_notify_reward($user_id, [
                    'title' => (string) ($settled_def['title'] ?? ''),
                    'wisps' => $settled_wisps,
                    'embers' => $coins,
                    'kind' => $coins > 0 ? 'payout' : 'complete',
                    'url' => function_exists('hw_job_board_url')
                        ? hw_job_board_url(['calling' => (string) ($settled_def['key'] ?? '')])
                        : '',
                ]);
            }
            /**
             * Fires after a platform calling claim is verified.
             *
             * @param int                  $user_id
             * @param array<string,mixed>  $def
             * @param int                  $xp
             */
            do_action('hw_calling_platform_settled', $user_id, is_array($settled_def) ? $settled_def : [], $settled_xp);
        }
        return $changed;
    }
}

/* =============================================================================
   Hook listeners (platform auto_hook)
============================================================================= */

add_action('hw_tracking_chapter_completed', static function ($story_id, $chapter_id, $reader_key, $is_new) {
    // Active Job Board claims settle on any chapter-complete signal (including re-reads).
    // First-time ($is_new) still drives progression XP / streak elsewhere.
    unset($is_new, $chapter_id);
    $uid = 0;
    if (is_string($reader_key) && strpos($reader_key, 'user_') === 0) {
        $uid = absint(substr($reader_key, 5));
    }
    if ($uid <= 0) {
        $uid = (int) get_current_user_id();
    }
    if ($uid > 0) {
        hw_calling_try_settle_hook($uid, 'hw_tracking_chapter_completed', (int) $story_id);
    }
}, 20, 4);

add_action('hw_community_after_react', static function ($user_id, $target_type, $target_id, $emoji, $added) {
    if (!$added) {
        return;
    }
    hw_calling_try_settle_hook((int) $user_id, 'hw_community_after_react', 0);
}, 20, 5);

add_action('hw_community_after_reply', static function ($reply_id, $topic_id, $uid) {
    hw_calling_try_settle_hook((int) $uid, 'hw_community_after_reply', 0);
}, 20, 3);

add_action('hw_social_after_post', static function ($author_id, $post_id, $community_id) {
    if (!function_exists('hw_calling_try_settle_hook')) {
        return;
    }
    if ((int) $community_id > 0) {
        hw_calling_try_settle_hook((int) $author_id, 'hw_community_after_reply', (int) $community_id);
    }
}, 20, 3);

add_action('hw_social_after_appreciate', static function ($user_id, $target_type, $target_id) {
    if (!function_exists('hw_calling_try_settle_hook')) {
        return;
    }
    hw_calling_try_settle_hook((int) $user_id, 'hw_community_after_react', 0);
}, 20, 3);

add_action('hw_chapter_comment_created', static function ($comment_id, $chapter_id, $story_id, $user_id) {
    hw_calling_try_settle_hook((int) $user_id, 'hw_chapter_comment_created', (int) $story_id);
}, 20, 4);

add_action('hw_arena_submission_published', static function ($prompt_id, $submission_id, $user_id) {
    hw_calling_try_settle_hook((int) $user_id, 'hw_arena_submission_published', 0);
}, 20, 3);

add_action('hw_interaction_event', static function ($story_id, $type, $action, $interaction_id) {
    if ($type !== 'follow' || $action !== 'added') {
        // Support alternate payloads.
        if (!in_array((string) $type, ['follow', 'favorite'], true)) {
            return;
        }
        if (!in_array((string) $action, ['added', 'add', 'toggle_on'], true)) {
            return;
        }
    }
    $uid = get_current_user_id();
    if ($uid > 0 && (string) $type === 'follow') {
        hw_calling_try_settle_hook($uid, 'hw_interaction_event', (int) $story_id);
    }
}, 20, 4);

add_action('transition_post_status', static function ($new_status, $old_status, $post) {
    if ($new_status !== 'publish' || $old_status === 'publish' || !($post instanceof WP_Post)) {
        return;
    }
    if ($post->post_type !== 'chapter') {
        return;
    }
    $uid = (int) $post->post_author;
    $story_id = (int) get_post_meta($post->ID, 'story_id', true);
    if ($story_id <= 0 && $post->post_parent) {
        $story_id = (int) $post->post_parent;
    }
    hw_calling_try_settle_hook($uid, 'transition_post_status', $story_id);
}, 20, 3);

/* =============================================================================
   Page / URL / assets
============================================================================= */

if (!function_exists('hw_quest_board_ensure_page')) {
    function hw_quest_board_ensure_page() {
        $page_id = (int) (function_exists('hw_boot_flag_get') ? hw_boot_flag_get('quest_board_page_id', 'hw_quest_board_page_id', 0) : get_option('hw_quest_board_page_id', 0));
        if (!is_admin() && $page_id > 0) {
            return $page_id;
        }
        $job = get_page_by_path('job-board');
        $legacy = get_page_by_path('quest-board');

        // Prefer /job-board/; rename legacy Quest Board page when present.
        if ($job instanceof WP_Post && $job->post_status === 'publish') {
            $page_id = (int) $job->ID;
        } elseif ($legacy instanceof WP_Post) {
            $page_id = (int) $legacy->ID;
            wp_update_post([
                'ID' => $page_id,
                'post_title' => 'Job Board',
                'post_name' => 'job-board',
            ]);
            $job = get_post($page_id);
        } elseif ($page_id > 0 && get_post_status($page_id) === 'publish') {
            $post = get_post($page_id);
            if ($post instanceof WP_Post && $post->post_name === 'quest-board') {
                wp_update_post([
                    'ID' => $page_id,
                    'post_title' => 'Job Board',
                    'post_name' => 'job-board',
                ]);
            }
        }

        if ($page_id > 0 && get_post_status($page_id) === 'publish') {
            $post = get_post($page_id);
            if ($post instanceof WP_Post) {
                $needs = [];
                if ($post->post_title !== 'Job Board') {
                    $needs['post_title'] = 'Job Board';
                }
                if ($post->post_name !== 'job-board') {
                    $needs['post_name'] = 'job-board';
                }
                if (!has_shortcode((string) $post->post_content, 'hearthwrite_quest_board')
                    && !has_shortcode((string) $post->post_content, 'hearthwrite_job_board')
                    && !has_shortcode((string) $post->post_content, 'hearthwrite_callings')
                ) {
                    $needs['post_content'] = '[hearthwrite_job_board]';
                }
                if ($needs) {
                    $needs['ID'] = $page_id;
                    wp_update_post($needs);
                }
            }
            if (function_exists('hw_boot_flag_set')) { hw_boot_flag_set('quest_board_page_id', $page_id, 'hw_quest_board_page_id'); } else { update_option('hw_quest_board_page_id', $page_id, true); }
            return $page_id;
        }
        $id = wp_insert_post(['post_title' => 'Job Board', 'post_name' => 'job-board', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => '[hearthwrite_job_board]'], true);
        if (!is_wp_error($id) && $id > 0) {
            if (function_exists('hw_boot_flag_set')) { hw_boot_flag_set('quest_board_page_id', (int) $id, 'hw_quest_board_page_id'); } else { update_option('hw_quest_board_page_id', (int) $id, true); }
            return (int) $id;
        }
        return 0;
    }
}
add_action('init', 'hw_quest_board_ensure_page', 32);

if (!function_exists('hw_quest_board_url')) {
    /**
     * @param array<string,mixed> $args Query args: view=mine|board, calling=key
     */
    function hw_quest_board_url($args = []) {
        $page_id = (int) get_option('hw_quest_board_page_id', 0);
        if ($page_id > 0) {
            $permalink = get_permalink($page_id);
            $url = is_string($permalink) && $permalink !== '' ? $permalink : home_url('/job-board/');
        } else {
            $url = home_url('/job-board/');
        }
        $args = is_array($args) ? array_filter($args, static function ($v) {
            return $v !== '' && $v !== null;
        }) : [];
        return $args ? add_query_arg($args, $url) : $url;
    }
}

if (!function_exists('hw_job_board_url')) {
    function hw_job_board_url($args = []) {
        return hw_quest_board_url($args);
    }
}

if (!function_exists('hw_quest_board_currency_label')) {
    /**
     * Public product name for the platform currency.
     */
    function hw_quest_board_currency_label($plural = true) {
        if (function_exists('hw_embers_label')) {
            return hw_embers_label($plural);
        }
        return $plural ? __('Embers', 'default') : __('Ember', 'default');
    }
}

/**
 * Hub UI + platform claim AJAX. Loaded on /job-board/ and hw_calling_claim.
 */
function hw_quest_board_load_render() {
    static $loaded = false;
    if ($loaded || function_exists('hw_quest_board_shortcode')) {
        $loaded = true;
        return;
    }
    require_once __DIR__ . '/HearthWriteQuestBoardRender.php';
    $loaded = true;
}

function hw_quest_board_request_is_hub() {
    $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    if ($uri === '') {
        return false;
    }
    $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '');
    $path = '/' . trim($path, '/') . '/';
    return (bool) preg_match('#/(job-board|quest-board)/#i', $path);
}

function hw_quest_board_request_is_ajax() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only AJAX action dispatch check
    $action = isset($_REQUEST['action']) ? sanitize_key((string) wp_unslash($_REQUEST['action'])) : '';
    return $action === 'hw_calling_claim';
}

if (hw_quest_board_request_is_hub() || hw_quest_board_request_is_ajax()) {
    hw_quest_board_load_render();
}

add_action('init', static function () {
    if (function_exists('hw_quest_board_shortcode')) {
        return;
    }
    if (hw_quest_board_request_is_ajax()) {
        hw_quest_board_load_render();
    }
}, 0);

add_action('wp', static function () {
    if (function_exists('hw_quest_board_shortcode')) {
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
        has_shortcode($content, 'hearthwrite_job_board')
        || has_shortcode($content, 'hearthwrite_quest_board')
        || has_shortcode($content, 'hearthwrite_callings')
    ) {
        hw_quest_board_load_render();
    }
}, 1);
