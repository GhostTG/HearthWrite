<?php
/**
 * Job detail (platform + peer) — Condensed v3 two-column architecture.
 * Colored tags, large linked story card, Lora sample text reader, deliverables + terms,
 * and cosmetic-safe Author & Participants cards.
 *
 * @see docs/quest-board-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_qb_detail_word_count')) {
    function hw_qb_detail_word_count(string $text): int {
        $text = trim(wp_strip_all_tags($text));
        if ($text === '') {
            return 0;
        }
        $parts = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        return is_array($parts) ? count($parts) : 0;
    }
}

if (!function_exists('hw_qb_detail_verify_label')) {
    function hw_qb_detail_verify_label(string $mode): string {
        if ($mode === 'auto_hook') {
            return __('Automatic', 'default');
        }
        if ($mode === 'hybrid' || $mode === 'poster_confirm') {
            return __('Poster confirms (72h auto)', 'default');
        }
        $mode = trim($mode);
        return $mode === '' ? '' : ucwords(str_replace('_', ' ', $mode));
    }
}

if (!function_exists('hw_qb_detail_claim_status_label')) {
    function hw_qb_detail_claim_status_label(string $status): string {
        $map = [
            'claimed' => __('Working', 'default'),
            'submitted' => __('In review', 'default'),
            'pending_settle' => __('In review', 'default'),
            'verified' => __('Settled', 'default'),
            'rejected' => __('Rejected', 'default'),
            'expired' => __('Expired', 'default'),
            'cancelled' => __('Cancelled', 'default'),
        ];
        return $map[$status] ?? ucwords(str_replace('_', ' ', $status));
    }
}

if (!function_exists('hw_qb_detail_chapter_count')) {
    function hw_qb_detail_chapter_count(int $story_id): int {
        if ($story_id <= 0) {
            return 0;
        }
        $query = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'meta_query' => [[
                'key' => 'story',
                'value' => $story_id,
                'compare' => '=',
            ]],
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);
        return (int) $query->found_posts;
    }
}

if (!function_exists('hw_qb_detail_poster_job_count')) {
    function hw_qb_detail_poster_job_count(int $poster_id): int {
        global $wpdb;
        if ($poster_id <= 0 || !function_exists('hw_calling_store_table')) {
            return 0;
        }
        $table = hw_calling_store_table('hw_callings');
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE poster_id=%d AND source IN ('user','community')",
            $table,
            $poster_id
        ));
        return max(0, (int) $count);
    }
}

if (!function_exists('hw_qb_detail_claims')) {
    /**
     * @return list<array{claimer_id:int,status:string,created_at:string}>
     */
    function hw_qb_detail_claims(int $calling_id): array {
        global $wpdb;
        if ($calling_id <= 0 || !function_exists('hw_calling_store_table')) {
            return [];
        }
        $table = hw_calling_store_table('hw_calling_claims');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT claimer_id, status, created_at FROM %i WHERE calling_id=%d ORDER BY created_at ASC LIMIT 20",
            $table,
            $calling_id
        ), ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'claimer_id' => (int) ($row['claimer_id'] ?? 0),
                'status' => (string) ($row['status'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_qb_detail_more_jobs')) {
    /**
     * @return list<array{id:int,title:string,reward_coins:int,story_id:int}>
     */
    function hw_qb_detail_more_jobs(int $poster_id, int $except_id): array {
        global $wpdb;
        if ($poster_id <= 0 || !function_exists('hw_calling_store_table')) {
            return [];
        }
        $table = hw_calling_store_table('hw_callings');
        $now = current_time('mysql');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, title, reward_coins, story_id FROM %i
             WHERE poster_id=%d AND id<>%d AND source IN ('user','community') AND status='open'
             AND slots_filled < slots AND (expires_at IS NULL OR expires_at > %s)
             ORDER BY created_at DESC LIMIT 6",
            $table,
            $poster_id,
            $except_id,
            $now
        ), ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'title' => (string) ($row['title'] ?? ''),
                'reward_coins' => (int) ($row['reward_coins'] ?? 0),
                'story_id' => (int) ($row['story_id'] ?? 0),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_qb_detail_paragraphs')) {
    function hw_qb_detail_paragraphs(string $text): string {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $parts = preg_split("/\r\n|\n|\r/", $text) ?: [];
        $html = '';
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part === '') {
                continue;
            }
            $html .= '<p>' . esc_html($part) . '</p>';
        }
        return $html;
    }
}

if (!function_exists('hw_qb_detail_user_avatar_html')) {
    /**
     * Render a cosmetic-aware user avatar with overflow-safe framing.
     */
    function hw_qb_detail_user_avatar_html(int $user_id, string $name, int $size = 44): string {
        if ($user_id > 0 && function_exists('hw_cosmetics_flair_avatar_html')) {
            $html = hw_cosmetics_flair_avatar_html($user_id, '', [
                'class' => 'jd-ava-flair',
                'alt' => $name,
                'size' => $size,
            ]);
            if ($html !== '') {
                return '<div class="jd-av-slot">' . $html . '</div>';
            }
        }
        return '<div class="jd-av-slot">' . get_avatar($user_id, $size, '', $name, ['class' => 'jd-ava']) . '</div>';
    }
}

if (!function_exists('hw_qb_detail_user_name_html')) {
    /**
     * Render a user's display name with equipped username cosmetic effects when available.
     */
    function hw_qb_detail_user_name_html(int $user_id, string $name, string $url = ''): string {
        $flair_attrs = '';
        if ($user_id > 0 && function_exists('hw_cosmetics_user_flair_attrs')) {
            $attrs = hw_cosmetics_user_flair_attrs($user_id);
            if (is_array($attrs)) {
                foreach ($attrs as $ak => $av) {
                    $flair_attrs .= ' ' . sanitize_key((string) $ak) . '="' . esc_attr((string) $av) . '"';
                }
            }
        }
        $inner = '<span class="jd-uname hw-cosmetic-username"' . $flair_attrs . '>' . esc_html($name) . '</span>';
        if ($url !== '') {
            return '<a class="jd-uname-link" href="' . esc_url($url) . '">' . $inner . '</a>';
        }
        return $inner;
    }
}

if (!function_exists('hw_quest_board_render_detail')) {
    /**
     * @param array<string, mixed> $ctx
     */
    function hw_quest_board_render_detail(array $ctx): void {
        $key = (string) ($ctx['calling_key'] ?? '');
        if (strpos($key, 'peer_') === 0 && function_exists('hw_calling_get')) {
            $peer_id = absint(substr($key, 5));
            $peer = $peer_id > 0 ? hw_calling_get($peer_id) : null;
            if (is_array($peer)) {
                hw_quest_board_render_peer_detail($ctx, $peer);
                return;
            }
        }

        $row = function_exists('hw_calling_catalog_by_key') ? hw_calling_catalog_by_key($key) : null;
        if (!$row && !empty($ctx['catalog']) && is_array($ctx['catalog'])) {
            foreach ($ctx['catalog'] as $candidate) {
                if (is_array($candidate) && (string) ($candidate['key'] ?? '') === $key) {
                    $row = $candidate;
                    break;
                }
            }
        }
        if (!is_array($row)) {
            echo '<p class="jd-empty">' . esc_html__('That job was not found.', 'default') . '</p>';
            echo '<a class="cbtn" href="' . esc_url(hw_quest_board_url()) . '">' . esc_html__('Jobs Board', 'default') . '</a>';
            return;
        }

        $uid = (int) ($ctx['uid'] ?? 0);
        $maps = (isset($ctx['maps']) && is_array($ctx['maps'])) ? $ctx['maps'] : [];
        $active = (isset($maps['active']) && is_array($maps['active'])) ? $maps['active'] : [];
        $done_map = (isset($maps['verified_today']) && is_array($maps['verified_today'])) ? $maps['verified_today'] : [];
        $state = isset($done_map[$key]) ? 'done' : (isset($active[$key]) ? 'claimed' : 'open');
        if ($uid <= 0 && $state === 'open') {
            $state = 'guest';
        }
        $tax = (string) ($row['taxonomy'] ?? 'reader');
        $taxonomies = (isset($ctx['taxonomies']) && is_array($ctx['taxonomies'])) ? $ctx['taxonomies'] : [];
        $tax_label = isset($taxonomies[$tax]) ? (string) $taxonomies[$tax] : ucfirst($tax);
        $type_label = (string) ($row['quest_type'] ?? $tax_label);
        $difficulty = trim((string) ($row['difficulty_label'] ?? ''));
        $series = trim((string) ($row['series'] ?? ''));
        $wisps = function_exists('hw_calling_reward_wisps') ? (int) hw_calling_reward_wisps($row) : (int) ($row['wisps'] ?? 0);
        $wisp_label = function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default');

        $deliverables = [];
        if (isset($row['steps']) && is_array($row['steps'])) {
            foreach ($row['steps'] as $step) {
                if (!is_array($step)) {
                    continue;
                }
                $st = trim((string) ($step['title'] ?? ''));
                $sb = trim((string) ($step['body'] ?? ''));
                if ($st !== '' && $sb !== '') {
                    $deliverables[] = $st . ' — ' . $sb;
                } elseif ($st !== '') {
                    $deliverables[] = $st;
                }
            }
        }
        $brief = (string) ($row['brief'] ?? '');
        $tagline = trim((string) ($row['tagline'] ?? ''));
        if ($tagline !== '' && $tagline !== trim($brief)) {
            $brief = trim($tagline . "\n\n" . $brief);
        }
        $cta = (string) ($row['cta_url'] ?? '');
        if ($cta === '') {
            $cta = home_url('/explore/');
        }

        hw_qb_detail_render([
            'is_peer' => false,
            'crumb_mid' => $series !== '' ? $series : __('Official', 'default'),
            'crumb_end' => (string) ($row['title'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'tags' => array_values(array_filter([
                ['label' => $type_label, 'tone' => 'cat'],
                ['label' => __('Official Task', 'default'), 'tone' => 'sample'],
                $difficulty !== '' ? ['label' => $difficulty, 'tone' => 'neutral'] : null,
            ])),
            'story' => null,
            'specs' => array_values(array_filter([
                ['label' => __('Reward', 'default'), 'value' => '+' . $wisps . ' ' . $wisp_label],
                !empty($row['repeatable']) ? ['label' => __('Cadence', 'default'), 'value' => (string) $row['repeatable']] : null,
                !empty($row['estimate']) ? ['label' => __('Estimated time', 'default'), 'value' => (string) $row['estimate']] : null,
                ['label' => __('Verification', 'default'), 'value' => __('Automatic', 'default')],
            ])),
            'brief' => $brief,
            'focus_questions' => [],
            'sample_title' => '',
            'sample_text' => '',
            'deliverables' => $deliverables,
            'terms' => [
                ['label' => __('Currency', 'default'), 'value' => __('Wisps (bypasses daily earn cap)', 'default')],
                ['label' => __('Verification', 'default'), 'value' => __('Automatic upon completion', 'default')],
            ],
            'payout' => [
                'currency' => 'wisps',
                'amount' => $wisps,
                'unit' => $wisp_label,
                'pool' => 0,
                'slots_open' => 1,
                'slots_total' => 1,
                'slots_filled' => 0,
            ],
            'actions_html' => hw_qb_detail_actions_html([
                'state' => $state,
                'peer' => false,
                'key' => $key,
                'calling_id' => 0,
                'amount' => $wisps,
                'unit' => $wisp_label,
                'cta_url' => $cta,
                'cta_label' => (string) ($row['cta_hint'] ?? __('Open story', 'default')),
                'can_cancel' => false,
            ]),
            'poster' => null,
            'claims' => [],
            'more' => [],
            'more_label' => '',
            'report_ref' => $key,
            'report_user' => 0,
        ]);
    }
}

if (!function_exists('hw_quest_board_render_peer_detail')) {
    /**
     * @param array<string, mixed> $ctx
     * @param array<string, mixed> $peer
     */
    function hw_quest_board_render_peer_detail(array $ctx, array $peer): void {
        $uid = (int) ($ctx['uid'] ?? 0);
        $calling_id = (int) ($peer['id'] ?? 0);
        $card = function_exists('hw_calling_row_to_card') ? hw_calling_row_to_card($peer) : $peer;
        $meta = (isset($card['meta']) && is_array($card['meta']))
            ? $card['meta']
            : (function_exists('hw_calling_decode_meta') ? hw_calling_decode_meta($peer) : []);
        $key = (string) ($card['key'] ?? ('peer_' . $calling_id));
        $tpl_key = (string) ($peer['template_key'] ?? '');
        $template = function_exists('hw_calling_peer_template') ? hw_calling_peer_template($tpl_key) : null;
        $template_label = is_array($template) ? (string) ($template['label'] ?? __('Beta Reading', 'default')) : __('Beta Reading', 'default');

        $poster_id = (int) ($peer['poster_id'] ?? 0);
        $raw_story = (int) ($peer['story_id'] ?? 0);
        $story_id = ($raw_story > 0 && get_post_status($raw_story)) ? $raw_story : 0;
        $is_poster = $uid > 0 && $uid === $poster_id;
        $status = (string) ($peer['status'] ?? 'open');
        $slots = max(1, (int) ($card['slots'] ?? 1));
        $filled = (int) ($card['slots_filled'] ?? 0);
        $slots_open = max(0, $slots - $filled);
        $coins = (int) ($card['coins'] ?? 0);
        $pool = $coins * $slots;

        $my_claim = false;
        if ($uid > 0 && function_exists('hw_calling_list_active_for_claimer')) {
            foreach (hw_calling_list_active_for_claimer($uid, 50) as $active_row) {
                if (is_array($active_row) && (int) ($active_row['id'] ?? 0) === $calling_id) {
                    $my_claim = true;
                    break;
                }
            }
        }
        $state = 'open';
        if ($is_poster) {
            $state = 'poster';
        } elseif ($uid <= 0) {
            $state = 'guest';
        } elseif ($my_claim) {
            $state = 'claimed';
        } elseif ($status !== 'open' || $filled >= $slots) {
            $state = 'full';
        }

        $user = $poster_id > 0 ? get_userdata($poster_id) : false;
        $poster_name = ($user instanceof WP_User) ? $user->display_name : '';
        $profile = ($poster_id > 0 && function_exists('hw_profile_url_for_user'))
            ? (string) hw_profile_url_for_user($poster_id)
            : '';
        $posted_n = hw_qb_detail_poster_job_count($poster_id);
        $poster_rep = ($poster_id > 0 && function_exists('hw_calling_user_reputation_score'))
            ? (int) hw_calling_user_reputation_score($poster_id)
            : 0;
        $standing = ($poster_id > 0 && function_exists('hw_calling_standing_summary'))
            ? hw_calling_standing_summary($poster_id)
            : [];

        $story_info = null;
        $story_url = '';
        if ($story_id > 0) {
            $story_url = (string) get_permalink($story_id);
            $genre = '';
            $terms = get_the_terms($story_id, 'genre');
            if (is_array($terms) && isset($terms[0]) && $terms[0] instanceof WP_Term) {
                $genre = $terms[0]->name;
            }
            $chapters = hw_qb_detail_chapter_count($story_id);
            $content_notes = trim((string) ($meta['content_notes'] ?? ''));
            $pills = array_values(array_filter(array_merge(
                [$genre],
                $content_notes !== '' ? array_map('trim', explode(',', $content_notes)) : []
            )));
            $story_info = [
                'id' => $story_id,
                'title' => (string) get_the_title($story_id),
                'url' => $story_url,
                'genre' => $genre,
                'chapters' => $chapters,
                'pills' => array_slice($pills, 0, 5),
            ];
        }

        $unit = hw_quest_board_currency_label(true);
        $verify = hw_qb_detail_verify_label((string) ($card['verify_mode'] ?? 'poster_confirm'));
        $turnaround = (int) ($meta['turnaround_days'] ?? ($template['default_turnaround'] ?? 7));
        $scope_spec = trim((string) ($meta['scope_spec'] ?? ''));
        if ($scope_spec === '' && $story_info && $story_info['chapters'] > 0) {
            $scope_spec = sprintf(_n('%d chapter', '%d chapters', $story_info['chapters'], 'default'), $story_info['chapters']);
        }
        $revisions = trim((string) ($meta['revisions'] ?? ($template['default_revisions'] ?? '')));
        $sample_text = trim((string) ($meta['sample_text'] ?? ''));
        $sample_title = trim((string) ($meta['sample_title'] ?? ''));
        if ($sample_title === '' && is_array($template)) {
            $sample_title = (string) ($template['sample_label'] ?? __('Sample excerpt', 'default'));
        }
        $focus_questions = (isset($meta['focus_questions']) && is_array($meta['focus_questions'])) ? $meta['focus_questions'] : [];
        $deliverables = (isset($meta['deliverables']) && is_array($meta['deliverables']) && $meta['deliverables'] !== [])
            ? $meta['deliverables']
            : (is_array($template) && !empty($template['default_deliverables']) ? (array) $template['default_deliverables'] : []);
        $no_ai = array_key_exists('no_ai', $meta) ? !empty($meta['no_ai']) : !empty($template['default_no_ai']);
        $confidential = array_key_exists('confidential', $meta) ? !empty($meta['confidential']) : !empty($template['default_confidential']);
        $commercial = array_key_exists('commercial_rights', $meta) ? !empty($meta['commercial_rights']) : !empty($template['default_commercial']);

        $tags = [
            ['label' => $template_label, 'tone' => 'cat'],
        ];
        if ($coins > 0) {
            $tags[] = ['label' => __('Escrow Funded', 'default'), 'tone' => 'escrow', 'icon' => 'shield'];
        }
        if ($sample_text !== '') {
            $tags[] = ['label' => __('Sample Excerpt Included', 'default'), 'tone' => 'sample', 'icon' => 'doc'];
        }
        if ($commercial) {
            $tags[] = ['label' => __('Commercial Rights', 'default'), 'tone' => 'gold'];
        }
        if ($no_ai) {
            $tags[] = ['label' => __('No-AI Policy', 'default'), 'tone' => 'neutral'];
        }

        $claims = hw_qb_detail_claims($calling_id);
        $more = hw_qb_detail_more_jobs($poster_id, $calling_id);
        $claim_ids = [];
        foreach ($claims as $claim) {
            if ($claim['claimer_id'] > 0) {
                $claim_ids[] = $claim['claimer_id'];
            }
        }
        if ($claim_ids !== [] && function_exists('cache_users')) {
            cache_users($claim_ids);
        }

        hw_qb_detail_render([
            'is_peer' => true,
            'crumb_mid' => $template_label,
            'crumb_end' => sprintf(__('Job #%d', 'default'), $calling_id),
            'title' => (string) ($peer['title'] ?? ''),
            'tags' => $tags,
            'story' => $story_info,
            'specs' => [
                ['label' => __('Scope', 'default'), 'value' => $scope_spec !== '' ? $scope_spec : __('See brief below', 'default')],
                ['label' => __('Turnaround', 'default'), 'value' => $turnaround > 0 ? sprintf(_n('%d day from claim', '%d days from claim', $turnaround, 'default'), $turnaround) : __('Flexible', 'default')],
                ['label' => __('Verification', 'default'), 'value' => $verify !== '' ? $verify : __('Poster confirms', 'default')],
                ['label' => __('Follow-up', 'default'), 'value' => $revisions !== '' ? $revisions : __('1 clarification round', 'default')],
            ],
            'brief' => (string) ($peer['brief'] ?? ''),
            'focus_questions' => $focus_questions,
            'sample_title' => $sample_title,
            'sample_text' => $sample_text,
            'deliverables' => $deliverables,
            'terms' => [
                ['label' => __('Rights', 'default'), 'value' => $commercial ? __('Commercial usage granted on payout', 'default') : __('Author retains full rights', 'default')],
                ['label' => __('Confidentiality', 'default'), 'value' => $confidential ? __('Private draft · Do not share', 'default') : __('Standard confidentiality', 'default')],
                ['label' => __('Public reviews', 'default'), 'value' => __('Excluded (critique labor only)', 'default')],
                ['label' => __('Auto-release', 'default'), 'value' => __('72h after submission', 'default')],
            ],
            'payout' => [
                'currency' => 'embers',
                'amount' => $coins,
                'unit' => $unit,
                'pool' => $pool,
                'slots_open' => $slots_open,
                'slots_total' => $slots,
                'slots_filled' => $filled,
            ],
            'actions_html' => hw_qb_detail_actions_html([
                'state' => $state,
                'peer' => true,
                'key' => $key,
                'calling_id' => $calling_id,
                'amount' => $coins,
                'unit' => $unit,
                'cta_url' => '',
                'cta_label' => '',
                'can_cancel' => $is_poster && $status === 'open',
            ]),
            'poster' => $poster_name !== '' ? [
                'id' => $poster_id,
                'name' => $poster_name,
                'profile' => $profile,
                'fulfillment' => $poster_rep > 0 ? min(100, $poster_rep) : 100,
                'posted_n' => $posted_n,
                'settled_n' => (int) ($standing['settled_count'] ?? $posted_n),
                'follow_html' => hw_qb_detail_follow_html($uid, $poster_id, $key),
            ] : null,
            'claims' => $claims,
            'more' => $more,
            'more_label' => $poster_name !== '' ? sprintf(__('More from %s', 'default'), $poster_name) : '',
            'report_ref' => $key,
            'report_user' => $poster_id,
        ]);
    }
}

if (!function_exists('hw_qb_detail_follow_html')) {
    function hw_qb_detail_follow_html(int $uid, int $poster_id, string $key): string {
        if ($poster_id <= 0 || $uid === $poster_id) {
            return '';
        }
        if (!function_exists('hw_social_messaging_enabled') || !hw_social_messaging_enabled()) {
            return '';
        }
        if (!function_exists('hw_user_is_following')) {
            return '';
        }
        if ($uid <= 0) {
            return '<a class="cbtn sm" href="' . esc_url(wp_login_url(hw_quest_board_url(['calling' => $key]))) . '">'
                . esc_html__('Follow', 'default') . '</a>';
        }
        $on = hw_user_is_following($uid, $poster_id);
        return '<button type="button" class="cbtn sm" data-hw-qb-follow data-user-id="' . esc_attr((string) $poster_id) . '" aria-pressed="' . ($on ? 'true' : 'false') . '">'
            . esc_html($on ? __('Following', 'default') : __('Follow', 'default')) . '</button>';
    }
}

if (!function_exists('hw_qb_detail_actions_html')) {
    /**
     * @param array{state:string,peer:bool,key:string,calling_id:int,amount:int,unit:string,cta_url:string,cta_label:string,can_cancel:bool} $spec
     */
    function hw_qb_detail_actions_html(array $spec): string {
        $state = (string) $spec['state'];
        $key = (string) $spec['key'];
        $calling_id = (int) $spec['calling_id'];
        $mine = hw_quest_board_url(['view' => 'mine']);
        $login = wp_login_url(hw_quest_board_url(['calling' => $key]));
        $label = !empty($spec['peer']) ? __('Claim slot', 'default') : __('Accept task', 'default');
        $cta = (string) ($spec['cta_url'] ?? '');
        $cta_label = (string) ($spec['cta_label'] ?? '');
        $html = '';
        $cta_used = false;
        if ($state === 'guest') {
            $html .= '<a class="cbtn pri jd-cta-full" href="' . esc_url($login) . '">' . esc_html($label) . '</a>';
        } elseif ($state === 'open') {
            if (!empty($spec['peer'])) {
                $html .= '<button type="button" class="cbtn pri jd-cta-full" data-hw-qb-claim-peer data-calling-id="'
                    . esc_attr((string) $calling_id) . '">' . esc_html($label) . '</button>';
            } else {
                $html .= '<button type="button" class="cbtn pri jd-cta-full" data-hw-qb-claim data-calling-key="'
                    . esc_attr($key) . '">' . esc_html($label) . '</button>';
            }
        } elseif ($state === 'claimed' && empty($spec['peer'])) {
            if ($cta !== '' && $cta_label !== '') {
                $html .= '<a class="cbtn pri jd-cta-full" href="' . esc_url($cta) . '">' . esc_html($cta_label) . '</a>';
                $cta_used = true;
            }
            $html .= '<a class="cbtn jd-cta-full" href="' . esc_url($mine) . '">' . esc_html__('My Jobs', 'default') . '</a>';
        } elseif ($state === 'claimed') {
            $html .= '<a class="cbtn pri jd-cta-full" href="' . esc_url($mine) . '">' . esc_html__('Continue in My Jobs', 'default') . '</a>';
        } elseif ($state === 'poster') {
            $html .= '<a class="cbtn pri jd-cta-full" href="' . esc_url($mine) . '">' . esc_html__('Manage in My Jobs', 'default') . '</a>';
            if (!empty($spec['can_cancel'])) {
                $html .= '<button type="button" class="cbtn jd-cta-full" data-hw-qb-cancel-peer data-calling-id="'
                    . esc_attr((string) $calling_id) . '">' . esc_html__('Cancel job', 'default') . '</button>';
            }
        } elseif ($state === 'done') {
            $html .= '<p class="jd-note">' . esc_html__('Completed for today.', 'default') . '</p>';
            $html .= '<a class="cbtn jd-cta-full" href="' . esc_url($mine) . '">' . esc_html__('My Jobs', 'default') . '</a>';
        } else {
            $html .= '<p class="jd-note">' . esc_html__('No open slots on this job.', 'default') . '</p>';
        }
        if (!$cta_used && $cta !== '' && $cta_label !== '' && $state !== 'done') {
            $html .= '<a class="cbtn jd-cta-full" href="' . esc_url($cta) . '">' . esc_html($cta_label) . '</a>';
        }
        return $html;
    }
}

require_once __DIR__ . '/HearthWriteQuestBoardDetailSections.php';
