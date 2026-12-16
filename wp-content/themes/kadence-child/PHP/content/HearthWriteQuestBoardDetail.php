<?php
/**
 * Job detail (platform + peer) — clay tray layout.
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
            return __('Poster confirms', 'default');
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

if (!function_exists('hw_quest_board_render_detail')) {
    /**
     * @param array<string, mixed> $ctx
     *
     * @return void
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
        $steps = [];
        if (isset($row['steps']) && is_array($row['steps'])) {
            foreach ($row['steps'] as $step) {
                if (!is_array($step)) {
                    continue;
                }
                $steps[] = [
                    'title' => (string) ($step['title'] ?? ''),
                    'note' => (string) ($step['body'] ?? ''),
                ];
            }
        }
        $brief = (string) ($row['brief'] ?? '');
        $tagline = trim((string) ($row['tagline'] ?? ''));
        if ($tagline !== '' && $tagline !== trim($brief)) {
            $brief = trim($tagline . "\n\n" . $brief);
        }
        $requirements = trim((string) ($row['requirements'] ?? ''));
        if ($requirements !== '' && $requirements !== trim($brief)) {
            $brief = trim($brief . "\n\n" . $requirements);
        }
        $cta = (string) ($row['cta_url'] ?? '');
        if ($cta === '') {
            $cta = home_url('/explore/');
        }
        hw_qb_detail_render([
            'middle' => $series !== '' ? $series : __('Official', 'default'),
            'middle_url' => '',
            'title' => (string) ($row['title'] ?? ''),
            'chips' => array_values(array_filter([
                $type_label,
                $difficulty,
                !empty($row['official']) ? __('Official', 'default') : '',
            ])),
            'story_id' => 0,
            'rating' => 0.0,
            'chapters' => 0,
            'poster_html' => '',
            'kpis' => array_values(array_filter([
                $wisps > 0 ? ['value' => (string) $wisps, 'unit' => $wisp_label, 'label' => __('Reward', 'default')] : null,
                ['value' => (string) ($row['repeatable'] ?? ''), 'unit' => '', 'label' => __('Repeatable', 'default')],
                ['value' => (string) ($row['estimate'] ?? ''), 'unit' => '', 'label' => __('Completion', 'default')],
            ])),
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
            'brief' => $brief,
            'signature' => '',
            'signed' => '',
            'steps_label' => __('How it works', 'default'),
            'steps' => $steps,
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
     *
     * @return void
     */
    function hw_quest_board_render_peer_detail(array $ctx, array $peer): void {
        $uid = (int) ($ctx['uid'] ?? 0);
        $calling_id = (int) ($peer['id'] ?? 0);
        $card = function_exists('hw_calling_row_to_card') ? hw_calling_row_to_card($peer) : $peer;
        $key = (string) ($card['key'] ?? ('peer_' . $calling_id));
        $template = function_exists('hw_calling_peer_template')
            ? hw_calling_peer_template((string) ($peer['template_key'] ?? ''))
            : null;
        $template_label = is_array($template) ? (string) ($template['label'] ?? '') : '';
        $hint = is_array($template) ? (string) ($template['brief_hint'] ?? '') : '';
        $tax = (string) ($card['taxonomy'] ?? '');
        $taxonomies = (isset($ctx['taxonomies']) && is_array($ctx['taxonomies'])) ? $ctx['taxonomies'] : [];
        $tax_label = isset($taxonomies[$tax]) ? (string) $taxonomies[$tax] : ($tax !== '' ? ucfirst($tax) : '');
        $poster_id = (int) ($peer['poster_id'] ?? 0);
        $raw_story = (int) ($peer['story_id'] ?? 0);
        $story_id = ($raw_story > 0 && get_post_status($raw_story)) ? $raw_story : 0;
        $is_poster = $uid > 0 && $uid === $poster_id;
        $status = (string) ($peer['status'] ?? 'open');
        $slots = max(1, (int) ($card['slots'] ?? 1));
        $filled = (int) ($card['slots_filled'] ?? 0);
        $coins = (int) ($card['coins'] ?? 0);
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
        $created_raw = (string) ($peer['created_at'] ?? '');
        $created_ts = $created_raw !== '' ? (int) strtotime($created_raw) : 0;
        $posted_n = hw_qb_detail_poster_job_count($poster_id);
        $meta = '';
        if ($created_ts > 0) {
            $meta = sprintf(
                /* translators: date */
                __('Posted %s', 'default'),
                date_i18n('M j', $created_ts)
            );
        }
        if ($posted_n > 0) {
            $jobs = sprintf(
                /* translators: job count */
                _n('%d job posted', '%d jobs posted', $posted_n, 'default'),
                $posted_n
            );
            $meta = $meta !== '' ? $meta . ' · ' . $jobs : $jobs;
        }
        $poster_html = '';
        if ($poster_name !== '') {
            $follow = hw_qb_detail_follow_html($uid, $poster_id, $key);
            $name_html = $profile !== ''
                ? '<a href="' . esc_url($profile) . '"><b>' . esc_html($poster_name) . '</b></a>'
                : '<b>' . esc_html($poster_name) . '</b>';
            $poster_html = '<div class="jd-poster">'
                . get_avatar($poster_id, 40, '', $poster_name, ['class' => 'jd-ava'])
                . '<div class="md-meta">' . $name_html
                . ($meta !== '' ? '<span>' . esc_html($meta) . '</span>' : '')
                . '</div>' . $follow . '</div>';
        }

        $genre = '';
        $rating = 0.0;
        $chapters = 0;
        if ($story_id > 0) {
            $terms = get_the_terms($story_id, 'genre');
            if (is_array($terms) && isset($terms[0]) && $terms[0] instanceof WP_Term) {
                $genre = $terms[0]->name;
            }
            if (function_exists('hw_hero_meta')) {
                $rating = (float) hw_hero_meta($story_id, 'rating_weighted', 0);
            } else {
                $rating = (float) get_post_meta($story_id, 'rating_weighted', true);
            }
            $chapters = hw_qb_detail_chapter_count($story_id);
        }
        $story_title = $story_id > 0 ? get_the_title($story_id) : '';
        $story_url = $story_id > 0 ? (string) get_permalink($story_id) : '';
        $chips = array_values(array_filter([
            $template_label !== '' ? $template_label : $tax_label,
            $genre,
            $story_title,
        ]));
        $closes = '';
        $expires = (string) ($peer['expires_at'] ?? '');
        if ($expires !== '') {
            $expires_ts = strtotime($expires);
            if ($expires_ts) {
                $closes = date_i18n('M j', $expires_ts);
            }
        }
        $unit = hw_quest_board_currency_label(true);
        $verify = hw_qb_detail_verify_label((string) ($card['verify_mode'] ?? ''));
        $kpis = [
            ['value' => number_format_i18n($coins), 'unit' => $unit, 'label' => __('Reward', 'default')],
            ['value' => (string) $filled, 'unit' => '/ ' . $slots, 'label' => __('Slots claimed', 'default')],
        ];
        if ($verify !== '') {
            $kpis[] = ['value' => $verify, 'unit' => '', 'label' => __('Verify', 'default')];
        }
        if ($closes !== '') {
            $kpis[] = ['value' => $closes, 'unit' => '', 'label' => __('Closes', 'default')];
        }
        $claims = hw_qb_detail_claims($calling_id);
        $more = hw_qb_detail_more_jobs($poster_id, $calling_id);
        $ids = [];
        foreach ($more as $job) {
            if ($job['story_id'] > 0) {
                $ids[] = $job['story_id'];
            }
        }
        if ($ids !== []) {
            _prime_post_caches($ids, true, false);
        }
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
            'middle' => $poster_name !== '' ? $poster_name : __('Peer', 'default'),
            'middle_url' => $profile,
            'title' => (string) ($peer['title'] ?? ''),
            'chips' => $chips,
            'story_id' => $story_id,
            'rating' => $rating,
            'chapters' => $chapters,
            'poster_html' => $poster_html,
            'kpis' => $kpis,
            'actions_html' => hw_qb_detail_actions_html([
                'state' => $state,
                'peer' => true,
                'key' => $key,
                'calling_id' => $calling_id,
                'amount' => $coins,
                'unit' => $unit,
                'cta_url' => $story_url,
                'cta_label' => __('Open story', 'default'),
                'can_cancel' => $is_poster && $status === 'open',
            ]),
            'brief' => (string) ($peer['brief'] ?? ''),
            'signature' => $poster_name,
            'signed' => $created_ts > 0 ? date_i18n('M j, Y', $created_ts) : '',
            'steps_label' => __('Steps', 'default'),
            'steps' => [
                ['title' => __('Read the brief', 'default'), 'note' => ''],
                ['title' => __('Do the work', 'default'), 'note' => $hint],
                ['title' => __('Submit for review', 'default'), 'note' => $verify],
            ],
            'claims' => $claims,
            'more' => $more,
            'more_label' => $poster_name !== ''
                ? sprintf(
                    /* translators: poster name */
                    __('More from %s', 'default'),
                    $poster_name
                )
                : '',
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
        $amount = (int) $spec['amount'];
        $unit = (string) $spec['unit'];
        $mine = hw_quest_board_url(['view' => 'mine']);
        $login = wp_login_url(hw_quest_board_url(['calling' => $key]));
        $label = $amount > 0
            ? sprintf(
                /* translators: 1: amount, 2: currency */
                __('Claim · %1$s %2$s', 'default'),
                number_format_i18n($amount),
                $unit
            )
            : __('Claim', 'default');
        $cta = (string) ($spec['cta_url'] ?? '');
        $cta_label = (string) ($spec['cta_label'] ?? '');
        $html = '';
        $cta_used = false;
        if ($state === 'guest') {
            $html .= '<a class="cbtn pri" href="' . esc_url($login) . '">' . esc_html($label) . '</a>';
        } elseif ($state === 'open') {
            if (!empty($spec['peer'])) {
                $html .= '<button type="button" class="cbtn pri" data-hw-qb-claim-peer data-calling-id="'
                    . esc_attr((string) $calling_id) . '">' . esc_html($label) . '</button>';
            } else {
                $html .= '<button type="button" class="cbtn pri" data-hw-qb-claim data-calling-key="'
                    . esc_attr($key) . '">' . esc_html($label) . '</button>';
            }
        } elseif ($state === 'claimed' && empty($spec['peer'])) {
            if ($cta !== '' && $cta_label !== '') {
                $html .= '<a class="cbtn pri" href="' . esc_url($cta) . '">' . esc_html($cta_label) . '</a>';
                $cta_used = true;
            }
            $html .= '<a class="cbtn" href="' . esc_url($mine) . '">' . esc_html__('My Jobs', 'default') . '</a>';
        } elseif ($state === 'claimed') {
            $html .= '<a class="cbtn pri" href="' . esc_url($mine) . '">' . esc_html__('Continue', 'default') . '</a>';
        } elseif ($state === 'poster') {
            $html .= '<a class="cbtn pri" href="' . esc_url($mine) . '">' . esc_html__('Manage in My Jobs', 'default') . '</a>';
            if (!empty($spec['can_cancel'])) {
                $html .= '<button type="button" class="cbtn" data-hw-qb-cancel-peer data-calling-id="'
                    . esc_attr((string) $calling_id) . '">' . esc_html__('Cancel job', 'default') . '</button>';
            }
        } elseif ($state === 'done') {
            $html .= '<p class="jd-note">' . esc_html__('Completed for today.', 'default') . '</p>';
            $html .= '<a class="cbtn" href="' . esc_url($mine) . '">' . esc_html__('My Jobs', 'default') . '</a>';
        } else {
            $html .= '<p class="jd-note">' . esc_html__('No open slots on this job.', 'default') . '</p>';
        }
        if (!$cta_used && $cta !== '' && $cta_label !== '' && $state !== 'done') {
            $html .= '<a class="cbtn" href="' . esc_url($cta) . '">' . esc_html($cta_label) . '</a>';
        }
        return $html;
    }
}

if (!function_exists('hw_qb_detail_render')) {
    /**
     * @param array{
     *   middle:string,middle_url:string,title:string,chips:list<string>,story_id:int,rating:float,chapters:int,
     *   poster_html:string,kpis:list<array{value:string,unit:string,label:string}>,actions_html:string,
     *   brief:string,signature:string,signed:string,steps_label:string,steps:list<array{title:string,note:string}>,
     *   claims:list<array{claimer_id:int,status:string,created_at:string}>,
     *   more:list<array{id:int,title:string,reward_coins:int,story_id:int}>,
     *   more_label:string,report_ref:string,report_user:int
     * } $view
     *
     * @return void
     */
    function hw_qb_detail_render(array $view): void {
        $title = (string) $view['title'];
        $board = hw_quest_board_url();
        $guide = home_url('/guidebook/');
        $story_id = (int) $view['story_id'];
        $hero_class = $story_id > 0 ? 'lib-slab jd-hero' : 'lib-slab jd-hero jd-hero--plain';
        $words = hw_qb_detail_word_count((string) $view['brief']);
        ?>
        <nav class="jd-crumbs" aria-label="<?php echo esc_attr__('Breadcrumb', 'default'); ?>">
            <a href="<?php echo esc_url($board); ?>"><?php echo esc_html__('Jobs Board', 'default'); ?></a>
            <span aria-hidden="true">/</span>
            <?php if ((string) $view['middle_url'] !== '') : ?>
                <a href="<?php echo esc_url((string) $view['middle_url']); ?>"><?php echo esc_html((string) $view['middle']); ?></a>
            <?php else : ?>
                <span><?php echo esc_html((string) $view['middle']); ?></span>
            <?php endif; ?>
            <span aria-hidden="true">/</span>
            <span><?php echo esc_html($title); ?></span>
        </nav>
        <section class="<?php echo esc_attr($hero_class); ?>" aria-label="<?php echo esc_attr($title); ?>">
            <?php if ($story_id > 0) : ?>
                <div class="jd-cover">
                    <div class="pc-well"><?php echo hw_qb_d2_cover($story_id, 'ccv'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                    <?php
                    $bits = [];
                    if ((float) $view['rating'] > 0) {
                        $bits[] = '<b>' . esc_html(number_format_i18n((float) $view['rating'], 1)) . '</b> ' . esc_html__('rating', 'default');
                    }
                    if ((int) $view['chapters'] > 0) {
                        $bits[] = '<b>' . esc_html(number_format_i18n((int) $view['chapters'])) . '</b> ' . esc_html__('chapters', 'default');
                    }
                    if ($bits !== []) {
                        echo '<p class="jd-stats">' . implode('<span aria-hidden="true"> · </span>', $bits) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    }
                    ?>
                </div>
            <?php endif; ?>
            <div class="jd-head">
                <?php if ($view['chips'] !== []) : ?>
                    <div class="jd-chips">
                        <?php foreach ($view['chips'] as $chip) : ?>
                            <span class="clay-pill"><?php echo esc_html($chip); ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <h1><?php echo esc_html($title); ?></h1>
                <?php echo $view['poster_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
            <div class="jd-act">
                <?php if ($view['kpis'] !== []) : ?>
                    <div class="jd-facts">
                        <?php foreach ($view['kpis'] as $kpi) :
                            if ($kpi['value'] === '' && $kpi['unit'] === '') {
                                continue;
                            }
                            $long = strlen($kpi['value']) > 8;
                            ?>
                            <div class="jc-stat">
                                <div>
                                    <b<?php echo $long ? ' class="is-long"' : ''; ?>><?php echo esc_html($kpi['value']); ?><?php if ($kpi['unit'] !== '') : ?><small><?php echo esc_html($kpi['unit']); ?></small><?php endif; ?></b>
                                    <span><?php echo esc_html($kpi['label']); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php echo $view['actions_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <div class="jd-links">
                    <a class="e-link" href="<?php echo esc_url($guide); ?>"><?php echo esc_html__('Guidebook', 'default'); ?></a>
                    <button type="button" class="e-link jd-report" data-hw-qb-report data-content-ref="<?php echo esc_attr((string) $view['report_ref']); ?>" data-subject-user="<?php echo esc_attr((string) (int) $view['report_user']); ?>"><?php echo esc_html__('Report', 'default'); ?></button>
                </div>
            </div>
        </section>
        <div class="jd-cols">
            <section class="lib-slab" aria-label="<?php echo esc_attr__('The brief', 'default'); ?>">
                <header class="csh">
                    <h2 class="cst"><?php echo esc_html__('The brief', 'default'); ?></h2>
                    <?php if ($words > 0) : ?>
                        <div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html(number_format_i18n($words)); ?> <?php echo esc_html__('words', 'default'); ?></span></div>
                    <?php endif; ?>
                </header>
                <article class="jd-brief">
                    <?php echo hw_qb_detail_paragraphs((string) $view['brief']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php if ((string) $view['signature'] !== '' || (string) $view['signed'] !== '') : ?>
                        <p class="jd-sign">
                            <?php if ((string) $view['signature'] !== '') : ?><span><?php echo esc_html((string) $view['signature']); ?></span><?php endif; ?>
                            <?php if ((string) $view['signed'] !== '') : ?><span><?php echo esc_html((string) $view['signed']); ?></span><?php endif; ?>
                        </p>
                    <?php endif; ?>
                </article>
            </section>
            <div class="jd-side">
                <?php if ($view['steps'] !== []) : ?>
                    <section class="lib-slab" aria-label="<?php echo esc_attr__('Steps', 'default'); ?>">
                        <header class="csh"><h2 class="cst"><?php echo esc_html((string) $view['steps_label']); ?></h2></header>
                        <ol class="jd-steps">
                            <?php foreach ($view['steps'] as $i => $step) : ?>
                                <li class="jd-step">
                                    <b><?php echo esc_html((string) ($i + 1)); ?></b>
                                    <span><?php echo esc_html((string) $step['title']); ?></span>
                                    <?php if ((string) $step['note'] !== '') : ?><em<?php echo strlen((string) $step['note']) > 42 ? ' class="is-long"' : ''; ?>><?php echo esc_html((string) $step['note']); ?></em><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </section>
                <?php endif; ?>
                <?php if ($view['claims'] !== []) : ?>
                    <section class="lib-slab" aria-label="<?php echo esc_attr__('Claimed by', 'default'); ?>">
                        <header class="csh">
                            <h2 class="cst"><?php echo esc_html__('Claimed by', 'default'); ?></h2>
                            <div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html((string) count($view['claims'])); ?></span></div>
                        </header>
                        <div class="jd-people">
                            <?php foreach ($view['claims'] as $claim) :
                                $person = get_userdata($claim['claimer_id']);
                                $name = ($person instanceof WP_User) ? $person->display_name : __('Member', 'default');
                                $when_ts = $claim['created_at'] !== '' ? strtotime($claim['created_at']) : false;
                                ?>
                                <div class="jd-person">
                                    <?php echo get_avatar($claim['claimer_id'], 36, '', $name, ['class' => 'jd-ava']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <div>
                                        <h3><?php echo esc_html($name); ?></h3>
                                        <?php if ($when_ts) : ?><span><?php echo esc_html(sprintf(
                                            /* translators: date */
                                            __('Claimed %s', 'default'),
                                            date_i18n('M j', $when_ts)
                                        )); ?></span><?php endif; ?>
                                    </div>
                                    <span class="md-chip"><?php echo esc_html(hw_qb_detail_claim_status_label($claim['status'])); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
                <?php if ($view['more'] !== [] && (string) $view['more_label'] !== '') : ?>
                    <section class="lib-slab" aria-label="<?php echo esc_attr((string) $view['more_label']); ?>">
                        <header class="csh">
                            <h2 class="cst"><?php echo esc_html((string) $view['more_label']); ?></h2>
                            <div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html((string) count($view['more'])); ?></span></div>
                        </header>
                        <div class="jd-people">
                            <?php foreach ($view['more'] as $job) :
                                $href = hw_quest_board_url(['calling' => 'peer_' . $job['id']]);
                                ?>
                                <div class="jd-person">
                                    <?php echo hw_qb_d2_cover($job['story_id'], 'ccv th'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <div>
                                        <h3><?php echo esc_html($job['title']); ?></h3>
                                        <span><b><?php echo esc_html(number_format_i18n($job['reward_coins'])); ?></b> <?php echo esc_html(hw_quest_board_currency_label(true)); ?></span>
                                    </div>
                                    <a class="cbtn sm" href="<?php echo esc_url($href); ?>"><?php echo esc_html__('View', 'default'); ?></a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
