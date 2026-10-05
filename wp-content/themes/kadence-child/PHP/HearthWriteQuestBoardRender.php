<?php
/**
 * Job Board hub UI — shortcodes, enqueue, platform claim AJAX.
 * Lazy-loaded from HearthWriteQuestBoard.php on /job-board/ and hw_calling_claim.
 */
if (!defined('ABSPATH')) {
    exit;
}
if (!function_exists('hw_quest_board_asset_uri')) {
    function hw_quest_board_asset_uri($filename) {
        $filename = ltrim((string) $filename, '/');
        $path = get_stylesheet_directory() . '/assets/quest-board/' . $filename;
        if (!is_readable($path)) {
            return '';
        }
        return get_stylesheet_directory_uri() . '/assets/quest-board/' . $filename;
    }
}

if (!function_exists('hw_quest_board_track_label')) {
    function hw_quest_board_track_label($track) {
        return $track === 'author'
            ? __('Emberwright XP', 'default')
            : __('Wanderer XP', 'default');
    }
}


if (!function_exists('hw_quest_board_tax_icon_name')) {
    function hw_quest_board_tax_icon_name($taxonomy) {
        $map = [
            'reader' => 'book',
            'author' => 'quill',
            'community' => 'users',
            'feedback' => 'comment',
            'discovery' => 'compass',
            'competition' => 'star',
            'all' => 'fire',
        ];
        $taxonomy = sanitize_key((string) $taxonomy);
        return $map[$taxonomy] ?? 'fire';
    }
}

if (!function_exists('hw_quest_board_icon')) {
    function hw_quest_board_icon($name, $class = 'hw-qb__icon') {
        if (function_exists('hw_icon')) {
            return hw_icon($name, $class);
        }
        return '';
    }
}

if (!function_exists('hw_quest_board_ember_amount_html')) {
    /**
     * Fire icon + numeric Ember amount for post/escrow UI.
     *
     * @param int|string $amount
     */
    function hw_quest_board_ember_amount_html($amount, $include_label = true) {
        $n = max(0, (int) $amount);
        $icon = hw_quest_board_icon('fire', 'hw-qb__icon hw-qb__icon--ember');
        $html = '<span class="hw-qb__ember-amt">'
            . '<span class="hw-qb__ember-amt-icon" aria-hidden="true">' . $icon . '</span>'
            . '<strong class="hw-qb__ember-amt-num">' . esc_html(number_format_i18n($n)) . '</strong>';
        if ($include_label) {
            $html .= '<span class="hw-qb__ember-amt-unit">' . esc_html(hw_quest_board_currency_label(true)) . '</span>';
        }
        $html .= '</span>';
        return $html;
    }
}

if (!function_exists('hw_quest_board_card_sort_meta')) {
    /**
     * Normalize browse-card sort keys for data attributes.
     *
     * @param array<string,mixed> $row
     * @return array{created_ts:int,reward_pool:int,poster_rep:int,official:int}
     */
    function hw_quest_board_card_sort_meta(array $row) {
        $coins = (int) ($row['coins'] ?? $row['reward_coins'] ?? 0);
        $slots = max(1, (int) ($row['slots'] ?? 1));
        $pool = isset($row['reward_pool']) ? (int) $row['reward_pool'] : ($coins * $slots);
        $created_ts = isset($row['created_ts']) ? (int) $row['created_ts'] : 0;
        if ($created_ts <= 0 && !empty($row['created_at'])) {
            $created_ts = (int) strtotime((string) $row['created_at']);
        }
        $poster_rep = isset($row['poster_rep']) ? (int) $row['poster_rep'] : 0;
        if ($poster_rep <= 0 && !empty($row['poster_id']) && function_exists('hw_calling_user_reputation_score')) {
            $poster_rep = (int) hw_calling_user_reputation_score((int) $row['poster_id']);
        }
        return [
            'created_ts' => max(0, $created_ts),
            'reward_pool' => max(0, $pool),
            'poster_rep' => max(0, $poster_rep),
            'official' => !empty($row['official']) ? 1 : 0,
        ];
    }
}

if (!function_exists('hw_quest_board_current_view')) {
    /**
     * @return array{view:string,calling_key:string}
     */
    function hw_quest_board_current_view() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $calling = isset($_GET['calling']) ? sanitize_key(wp_unslash((string) $_GET['calling'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $view = isset($_GET['view']) ? sanitize_key(wp_unslash((string) $_GET['view'])) : '';
        if ($calling !== '') {
            return ['view' => 'detail', 'calling_key' => $calling];
        }
        if ($view === 'mine' || $view === 'my') {
            return ['view' => 'mine', 'calling_key' => ''];
        }
        if ($view === 'post') {
            return ['view' => 'post', 'calling_key' => ''];
        }
        return ['view' => 'board', 'calling_key' => ''];
    }
}

if (!function_exists('hw_quest_board_is_page')) {
    function hw_quest_board_is_page() {
        if (is_page('job-board') || is_page('quest-board')) {
            return true;
        }
        $page_id = (int) get_option('hw_quest_board_page_id', 0);
        return $page_id > 0 && is_page($page_id);
    }
}

add_filter('body_class', static function ($classes) {
    if (function_exists('hw_quest_board_is_page') && hw_quest_board_is_page()) {
        $classes[] = 'hw-quest-board-page';
        $classes[] = 'hw-job-board-page';
        $classes[] = 'hw-hide-entry-title';
        $ctx = hw_quest_board_current_view();
        $classes[] = 'hw-quest-board-view--' . sanitize_html_class($ctx['view']);
        $classes[] = 'hw-job-board-view--' . sanitize_html_class($ctx['view']);
    }
    return $classes;
});

if (!function_exists('hw_quest_board_enqueue_assets')) {
    function hw_quest_board_enqueue_assets() {
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = $dir . '/CSS/HearthWriteQuestBoard.css';
        $js = $dir . '/JS/HearthWriteQuestBoard.js';
        $deps = [];
        $fe = $dir . '/CSS/HearthWriteFrontendTokens.css';
        if (is_readable($fe)) {
            wp_enqueue_style(
                'kchw-hw-frontend-tokens',
                $uri . '/CSS/HearthWriteFrontendTokens.css',
                [],
                (string) filemtime($fe)
            );
            $deps[] = 'kchw-hw-frontend-tokens';
        }
        if (is_readable($css)) {
            wp_enqueue_style(
                'hw-quest-board',
                $uri . '/CSS/HearthWriteQuestBoard.css',
                $deps,
                (string) filemtime($css)
            );
        }
        if (is_readable($js)) {
            $js_deps = [];
            if (wp_script_is('kchw-hw-toast', 'registered') || wp_script_is('kchw-hw-toast', 'enqueued')) {
                $js_deps[] = 'kchw-hw-toast';
            }
            wp_enqueue_script(
                'hw-quest-board',
                $uri . '/JS/HearthWriteQuestBoard.js',
                $js_deps,
                (string) filemtime($js),
                true
            );
            wp_localize_script('hw-quest-board', 'HWQuestBoard', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_quest_board'),
                'loggedIn' => is_user_logged_in() ? 1 : 0,
                'loginUrl' => wp_login_url(hw_quest_board_url()),
                'boardUrl' => hw_quest_board_url(),
                'mineUrl' => hw_quest_board_url(['view' => 'mine']),
                'postUrl' => hw_quest_board_url(['view' => 'post']),
                'peerEnabled' => hw_calling_peer_posting_enabled() ? 1 : 0,
                'hearthcoinEnabled' => function_exists('hw_hearthcoin_enabled') && hw_hearthcoin_enabled() ? 1 : 0,
                'wallet' => (is_user_logged_in() && function_exists('hw_hearthcoin_wallet_summary'))
                    ? hw_hearthcoin_wallet_summary(get_current_user_id())
                    : null,
                'peerTemplates' => function_exists('hw_calling_peer_templates') ? hw_calling_peer_templates() : [],
                'icons' => [
                    'fire' => hw_quest_board_icon('fire', 'hw-qb__icon hw-qb__icon--ember'),
                ],
                'i18n' => [
                    'claim' => __('Accept', 'default'),
                    'accept' => __('Accept', 'default'),
                    'claimed' => __('In progress', 'default'),
                    'done' => __('Reward claimed', 'default'),
                    'error' => __('Something went wrong.', 'default'),
                    'postCalling' => __('Post a job', 'default'),
                    'posting' => __('Posting…', 'default'),
                    'coins' => hw_quest_board_currency_label(true),
                    'embers' => hw_quest_board_currency_label(true),
                ],
            ]);
        }
    }
}

/* =============================================================================
   AJAX
============================================================================= */

add_action('wp_ajax_hw_calling_claim', static function () {
    if (!check_ajax_referer('hw_quest_board', 'nonce', false)) {
        wp_send_json_error(['message' => __('Invalid session. Refresh and try again.', 'default')], 403);
    }
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in to accept.', 'default')], 401);
    }
    $key = isset($_POST['calling_key']) ? sanitize_key(wp_unslash((string) $_POST['calling_key'])) : '';
    $result = hw_calling_claim($uid, $key);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => $result['message'] ?? __('Could not accept.', 'default')]);
    }
    wp_send_json_success([
        'message' => $result['message'],
        'claim' => $result['claim'] ?? null,
        'redirect' => hw_quest_board_url(['calling' => $key]),
    ]);
});

/* =============================================================================
   View helpers
============================================================================= */

if (!function_exists('hw_quest_board_user_claim_maps')) {
    /**
     * @return array{active:array<string,array>,verified_today:array<string,bool>,history:list<array>}
     */
    function hw_quest_board_user_claim_maps($uid) {
        $active = [];
        $verified_today = [];
        $history = [];
        $day = current_time('Y-m-d');
        if ($uid <= 0) {
            return compact('active', 'verified_today', 'history');
        }
        foreach (hw_calling_user_claims($uid) as $c) {
            $k = (string) ($c['calling_key'] ?? '');
            $status = (string) ($c['status'] ?? '');
            if (in_array($status, ['claimed', 'submitted', 'pending_settle'], true)) {
                $active[$k] = $c;
            }
            if ($status === 'verified') {
                if (($c['verified_day'] ?? '') === $day) {
                    $verified_today[$k] = true;
                }
                $history[] = $c;
            }
        }
        usort($history, static function ($a, $b) {
            return (int) ($b['verified_at'] ?? 0) <=> (int) ($a['verified_at'] ?? 0);
        });
        return [
            'active' => $active,
            'verified_today' => $verified_today,
            'history' => array_slice($history, 0, 12),
        ];
    }
}

if (!function_exists('hw_quest_board_difficulty_pips')) {
    function hw_quest_board_difficulty_pips($level) {
        $level = max(1, min(5, (int) $level));
        $html = '<span class="hw-qb__diff" aria-hidden="true">';
        for ($i = 1; $i <= 5; $i++) {
            $html .= '<i class="hw-qb__diff-pip' . ($i <= $level ? ' is-on' : '') . '"></i>';
        }
        $html .= '</span>';
        return $html;
    }
}

if (!function_exists('hw_quest_board_render_wisp_badge')) {
    function hw_quest_board_render_wisp_badge($wisps) {
        $wisps = (int) $wisps;
        if ($wisps <= 0) {
            return '';
        }
        $label = __('Wisps', 'default');
        return '<span class="hw-qb__xp-badge hw-qb__xp-badge--wisp" title="' . esc_attr($label) . '">'
            . '<span class="hw-qb__xp-badge-glow" aria-hidden="true"></span>'
            . '<span class="hw-qb__xp-badge-icon" aria-hidden="true">' . hw_quest_board_icon('wisp', 'hw-qb__icon hw-qb__icon--wisp') . '</span>'
            . '<span class="hw-qb__xp-badge-val">+' . esc_html((string) $wisps) . '</span>'
            . '<span class="hw-qb__xp-badge-unit">' . esc_html($label) . '</span>'
            . '</span>';
    }
}

if (!function_exists('hw_quest_board_render_job_pay')) {
    /**
     * Official jobs: Wisps. Peer jobs: Embers when escrowed.
     *
     * @param array<string,mixed> $row
     */
    function hw_quest_board_render_job_pay(array $row) {
        $html = '';
        $wisps = function_exists('hw_calling_reward_wisps') ? hw_calling_reward_wisps($row) : 0;
        if ($wisps > 0) {
            $html .= hw_quest_board_render_wisp_badge($wisps);
        }
        $coins = (int) ($row['coins'] ?? $row['reward_coins'] ?? 0);
        if ($coins > 0) {
            $html .= '<span class="hw-qb__coins">'
                . '<span aria-hidden="true">' . hw_quest_board_icon('fire', 'hw-qb__icon hw-qb__icon--meta') . '</span>'
                . esc_html((string) $coins) . ' ' . esc_html(hw_quest_board_currency_label(true))
                . '</span>';
        }
        return $html;
    }
}

if (!function_exists('hw_quest_board_render_xp_badge')) {
    function hw_quest_board_render_xp_badge($xp, $track = 'reader') {
        $xp = (int) $xp;
        if ($xp <= 0) {
            return '';
        }
        $label = hw_quest_board_track_label($track);
        $mod = $track === 'author' ? ' hw-qb__xp-badge--author' : ' hw-qb__xp-badge--reader';
        return '<span class="hw-qb__xp-badge' . esc_attr($mod) . '" title="' . esc_attr($label) . '">'
            . '<span class="hw-qb__xp-badge-glow" aria-hidden="true"></span>'
            . '<span class="hw-qb__xp-badge-icon" aria-hidden="true">' . hw_quest_board_icon('sparkles', 'hw-qb__icon hw-qb__icon--xp') . '</span>'
            . '<span class="hw-qb__xp-badge-val">+' . esc_html((string) $xp) . '</span>'
            . '<span class="hw-qb__xp-badge-unit">XP</span>'
            . '</span>';
    }
}

if (!function_exists('hw_quest_board_render_claim_button')) {
    function hw_quest_board_render_claim_button(array $row, $state, $extra_class = '') {
        $key = (string) ($row['key'] ?? '');
        if ($state === 'open') {
            $class = trim('hw-qb__claim hw-qb__claim--primary ' . $extra_class);
            if (!empty($row['calling_id'])) {
                return '<button type="button" class="' . esc_attr($class) . '" data-hw-qb-claim-peer data-calling-id="' . esc_attr((string) (int) $row['calling_id']) . '">' . esc_html__('Claim', 'default') . '</button>';
            }
            return '<button type="button" class="' . esc_attr($class) . '" data-hw-qb-claim data-calling-key="' . esc_attr($key) . '">' . esc_html__('Claim', 'default') . '</button>';
        }
        if ($state === 'claimed') {
            $detail = hw_quest_board_url(['calling' => $key]);
            $class = trim('hw-qb__claim hw-qb__claim--go ' . $extra_class);
            return '<a class="' . esc_attr($class) . '" href="' . esc_url($detail) . '">' . esc_html__('Continue', 'default') . '</a>';
        }
        return '<span class="hw-qb__claim-done">' . esc_html__('Done', 'default') . '</span>';
    }
}

if (!function_exists('hw_quest_board_claim_status_label')) {
    function hw_quest_board_claim_status_label($status) {
        $status = sanitize_key((string) $status);
        $map = [
            'claimed' => __('In progress', 'default'),
            'submitted' => __('Submitted', 'default'),
            'pending_settle' => __('Awaiting poster', 'default'),
        ];
        return $map[$status] ?? __('In progress', 'default');
    }
}

if (!function_exists('hw_quest_board_claim_progress_pct')) {
    function hw_quest_board_claim_progress_pct($status) {
        $status = sanitize_key((string) $status);
        if ($status === 'submitted') {
            return 70;
        }
        if ($status === 'pending_settle') {
            return 88;
        }
        return 38;
    }
}

if (!function_exists('hw_quest_board_in_progress_tickets')) {
    /**
     * Active claims for the browse hero ticket. Peer work first, then platform.
     *
     * @param array<string,mixed> $maps
     * @param array<string,string> $taxonomies
     * @return list<array<string,mixed>>
     */
    function hw_quest_board_in_progress_tickets($uid, array $maps, array $taxonomies) {
        $uid = (int) $uid;
        $out = [];
        $seen = [];
        if ($uid <= 0) {
            return $out;
        }
        if (function_exists('hw_calling_list_active_for_claimer') && function_exists('hw_calling_row_to_card')) {
            foreach (hw_calling_list_active_for_claimer($uid, 6) as $prow) {
                $card = hw_calling_row_to_card($prow);
                $key = (string) ($card['key'] ?? '');
                if ($key === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $tax = (string) ($card['taxonomy'] ?? 'feedback');
                $out[] = array_merge($card, [
                    'claim_status' => (string) ($prow['claim_status'] ?? 'claimed'),
                    'settle_deadline' => (string) ($prow['settle_deadline'] ?? ''),
                    'tax_label' => isset($taxonomies[$tax]) ? (string) $taxonomies[$tax] : ucfirst($tax),
                ]);
            }
        }
        foreach ($maps['active'] as $akey => $aclaim) {
            $key = (string) $akey;
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $def = hw_calling_catalog_by_key($key);
            if (!$def) {
                continue;
            }
            $seen[$key] = true;
            $tax = (string) ($def['taxonomy'] ?? '');
            $out[] = array_merge($def, [
                'claim_status' => (string) ($aclaim['status'] ?? 'claimed'),
                'tax_label' => isset($taxonomies[$tax]) ? (string) $taxonomies[$tax] : ucfirst($tax),
            ]);
        }
        return $out;
    }
}

/* =============================================================================
   View: board (all jobs)
============================================================================= */

if (!function_exists('hw_quest_board_render_board')) {
    function hw_quest_board_render_board(array $ctx) {
        $uid = (int) $ctx['uid'];
        $catalog = $ctx['catalog'];
        $maps = $ctx['maps'];
        $wallet = $ctx['wallet'];
        $personal = $ctx['personal'];
        $progress_url = $ctx['progress_url'];
        $taxonomies = $ctx['taxonomies'];

        $in_progress = hw_quest_board_in_progress_tickets($uid, $maps, $taxonomies);
        $hero = $in_progress[0] ?? null;
        $hero_key = $hero ? (string) ($hero['key'] ?? '') : '';
        $more_progress = array_slice($in_progress, 1);
        $post_url = hw_quest_board_url(['view' => 'post']);
        $can_post = hw_calling_peer_posting_enabled() && $uid > 0 && $wallet && !empty($wallet['enabled']);
        ?>
        <header class="hw-qb__masthead hw-qb__masthead--board">
            <div class="hw-qb__mast-copy">
                <h1 class="hw-qb__title"><?php echo esc_html__('Jobs Board', 'default'); ?></h1>
                <p class="hw-qb__lede"><?php echo esc_html__('Find real writing work — critique, beta reads, community help. Embers escrow, not ranking juice.', 'default'); ?></p>
            </div>
            <div class="hw-qb__mast-meta">
                <?php if ($uid > 0) : ?>
                    <a class="hw-qb__text-link" href="<?php echo esc_url(hw_quest_board_url(['view' => 'mine'])); ?>"><?php echo esc_html__('My Jobs', 'default'); ?></a>
                <?php else : ?>
                    <a class="hw-qb__text-link" href="<?php echo esc_url(wp_login_url(hw_quest_board_url())); ?>"><?php echo esc_html__('Sign in to claim', 'default'); ?></a>
                <?php endif; ?>
                <?php if ($wallet && !empty($wallet['enabled'])) : ?>
                    <span class="hw-qb__ember-chip hw-qb__ember-chip--quiet" title="<?php echo esc_attr__('Embers wallet', 'default'); ?>">
                        <span aria-hidden="true"><?php echo hw_quest_board_icon('fire', 'hw-qb__icon hw-qb__icon--chip'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <?php echo esc_html(number_format_i18n((int) $wallet['balance'])); ?>
                        <small><?php echo esc_html(hw_quest_board_currency_label(true)); ?></small>
                    </span>
                <?php endif; ?>
            </div>
            <p class="hw-qb__tos-note"><?php echo esc_html__('Paid jobs use Embers escrow. Confirm your email and meet the account age requirement. Completing work never buys Rankings.', 'default'); ?></p>
        </header>

        <div class="hw-qb__command">
            <div class="hw-qb__search" role="search">
                <label class="screen-reader-text" for="hw-qb-search"><?php echo esc_html__('Search jobs', 'default'); ?></label>
                <span class="hw-qb__search-icon" aria-hidden="true"><?php echo hw_quest_board_icon('search', 'hw-qb__icon hw-qb__icon--search'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <input type="search" id="hw-qb-search" class="hw-qb__search-input" placeholder="<?php echo esc_attr__('Search jobs by title, keywords, or genre…', 'default'); ?>" data-hw-qb-search autocomplete="off" />
            </div>
            <?php if ($can_post) : ?>
                <a class="hw-qb__post-cta" href="<?php echo esc_url($post_url); ?>">
                    <span class="hw-qb__post-cta-label"><?php echo esc_html__('Post a job', 'default'); ?></span>
                    <span class="hw-qb__post-cta-sub"><?php echo esc_html__('Escrow Embers · hire beta eyes', 'default'); ?></span>
                </a>
            <?php elseif ($uid <= 0 && hw_calling_peer_posting_enabled()) : ?>
                <a class="hw-qb__post-cta" href="<?php echo esc_url(wp_login_url($post_url)); ?>">
                    <span class="hw-qb__post-cta-label"><?php echo esc_html__('Post a job', 'default'); ?></span>
                    <span class="hw-qb__post-cta-sub"><?php echo esc_html__('Sign in to escrow Embers', 'default'); ?></span>
                </a>
            <?php else : ?>
                <div class="hw-qb__post-soon">
                    <button type="button" class="hw-qb__post-cta" disabled>
                        <span class="hw-qb__post-cta-label"><?php echo esc_html__('Post a job', 'default'); ?></span>
                        <span class="hw-qb__post-cta-sub"><?php echo esc_html__('Coming soon', 'default'); ?></span>
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <section class="hw-qb__desk" aria-labelledby="hw-qb-desk-heading">
            <h2 id="hw-qb-desk-heading" class="screen-reader-text"><?php echo esc_html__('Your current ticket', 'default'); ?></h2>
            <?php if ($hero) :
                $hero_tax = (string) ($hero['taxonomy'] ?? 'feedback');
                $hero_status = (string) ($hero['claim_status'] ?? 'claimed');
                $hero_detail = hw_quest_board_url(['calling' => (string) ($hero['key'] ?? '')]);
                $hero_coins = (int) ($hero['coins'] ?? 0);
                $hero_wisps = function_exists('hw_calling_reward_wisps') ? hw_calling_reward_wisps($hero) : 0;
                $hero_pct = hw_quest_board_claim_progress_pct($hero_status);
                $poster = !empty($hero['poster_id']) ? get_userdata((int) $hero['poster_id']) : null;
                ?>
                <article class="hw-qb__hero-ticket hw-qb__hero-ticket--<?php echo esc_attr($hero_tax); ?>">
                    <div class="hw-qb__hero-stub">
                        <?php if ($hero_coins > 0) : ?>
                            <span class="hw-qb__hero-stub-kicker"><?php echo esc_html__('Escrow', 'default'); ?></span>
                            <strong><?php echo esc_html(number_format_i18n($hero_coins)); ?></strong>
                            <span class="hw-qb__hero-stub-unit"><?php echo esc_html(hw_quest_board_currency_label(true)); ?></span>
                        <?php else : ?>
                            <span class="hw-qb__hero-stub-kicker"><?php echo esc_html__('Official', 'default'); ?></span>
                            <strong>+<?php echo esc_html((string) $hero_wisps); ?></strong>
                            <span class="hw-qb__hero-stub-unit"><?php echo esc_html__('Wisps', 'default'); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="hw-qb__hero-body">
                        <p class="hw-qb__kicker"><?php echo esc_html(sprintf(
                            /* translators: 1: status, 2: taxonomy */
                            __('Your ticket · %1$s · %2$s', 'default'),
                            hw_quest_board_claim_status_label($hero_status),
                            (string) ($hero['tax_label'] ?? '')
                        )); ?></p>
                        <h3 class="hw-qb__hero-title"><?php echo esc_html((string) ($hero['title'] ?? '')); ?></h3>
                        <p class="hw-qb__hero-brief"><?php echo esc_html((string) ($hero['brief'] ?? '')); ?></p>
                        <div class="hw-qb__ticket-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $hero_pct); ?>" aria-label="<?php echo esc_attr__('Claim progress', 'default'); ?>">
                            <i style="width: <?php echo esc_attr((string) $hero_pct); ?>%"></i>
                        </div>
                    </div>
                    <div class="hw-qb__hero-act">
                        <?php if ($poster) : ?>
                            <span class="hw-qb__hero-poster"><?php echo esc_html(sprintf(
                                /* translators: display name */
                                __('Poster %s', 'default'),
                                $poster->display_name
                            )); ?></span>
                        <?php endif; ?>
                        <a class="hw-qb__btn hw-qb__btn--primary" href="<?php echo esc_url($hero_detail); ?>"><?php echo esc_html__('Continue ticket', 'default'); ?></a>
                        <a class="hw-qb__btn hw-qb__btn--ghost" href="<?php echo esc_url(hw_quest_board_url(['view' => 'mine'])); ?>"><?php echo esc_html__('My Jobs', 'default'); ?></a>
                    </div>
                </article>
                <?php if ($more_progress) : ?>
                    <ul class="hw-qb__desk-more">
                        <?php foreach ($more_progress as $extra) : ?>
                            <li>
                                <a href="<?php echo esc_url(hw_quest_board_url(['calling' => (string) ($extra['key'] ?? '')])); ?>">
                                    <?php echo esc_html((string) ($extra['title'] ?? '')); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php else : ?>
                <div class="hw-qb__vessel hw-qb__vessel--desk">
                    <span class="hw-qb__vessel-mark" aria-hidden="true"></span>
                    <?php if ($uid <= 0) : ?>
                        <p><?php echo esc_html__('No ticket on the desk yet.', 'default'); ?></p>
                        <a class="hw-qb__text-link" href="<?php echo esc_url(wp_login_url(hw_quest_board_url())); ?>"><?php echo esc_html__('Sign in to pick up work', 'default'); ?></a>
                    <?php else : ?>
                        <p><?php echo esc_html__('No job in progress. Claim an open ticket below.', 'default'); ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <div class="hw-qb__board-layout">
            <div class="hw-qb__board-main">
                <div class="hw-qb__bench-head">
                    <div>
                        <h2 class="hw-qb__section-title"><?php echo esc_html__('Open tickets', 'default'); ?></h2>
                        <p class="hw-qb__bench-note"><?php echo esc_html__('Peer work pays Embers. Official jobs pay Wisps.', 'default'); ?></p>
                    </div>
                    <div class="hw-qb__toolbar">
                        <div class="hw-qb__filters" role="toolbar" aria-label="<?php echo esc_attr__('Filter jobs', 'default'); ?>">
                            <?php
                            $filter_keys = ['all', 'reader', 'author', 'community', 'feedback'];
                            foreach ($filter_keys as $tax_key) :
                                if (!isset($taxonomies[$tax_key])) {
                                    continue;
                                }
                                $tax_label = $taxonomies[$tax_key];
                                ?>
                                <button type="button"
                                    class="hw-qb__chip hw-qb__chip--<?php echo esc_attr($tax_key); ?><?php echo $tax_key === 'all' ? ' is-active' : ''; ?>"
                                    data-hw-qb-filter="<?php echo esc_attr($tax_key); ?>">
                                    <span class="hw-qb__chip-icon" aria-hidden="true"><?php echo hw_quest_board_icon(hw_quest_board_tax_icon_name($tax_key), 'hw-qb__icon hw-qb__icon--chip'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                    <?php echo esc_html($tax_label); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <label class="hw-qb__sort">
                            <span class="hw-qb__sort-label"><?php echo esc_html__('Sort', 'default'); ?></span>
                            <select data-hw-qb-sort aria-label="<?php echo esc_attr__('Sort jobs', 'default'); ?>">
                                <option value="newest" selected><?php echo esc_html__('Newest', 'default'); ?></option>
                                <option value="oldest"><?php echo esc_html__('Oldest', 'default'); ?></option>
                                <option value="reward_high"><?php echo esc_html__('Reward pool · high to low', 'default'); ?></option>
                                <option value="reward_low"><?php echo esc_html__('Reward pool · low to high', 'default'); ?></option>
                                <option value="rep_high"><?php echo esc_html__('Poster reputation · high to low', 'default'); ?></option>
                            </select>
                        </label>
                    </div>
                </div>

                <div class="hw-qb__list hw-qb__tickets" data-hw-qb-grid>
                    <?php foreach ($catalog as $row) :
                        $key = (string) ($row['key'] ?? '');
                        if ($key !== '' && $key === $hero_key) {
                            continue;
                        }
                        $tax = (string) ($row['taxonomy'] ?? '');
                        $is_active = isset($maps['active'][$key]);
                        $is_done = isset($maps['verified_today'][$key]);
                        $state = $is_done ? 'done' : ($is_active ? 'claimed' : 'open');
                        $detail_url = hw_quest_board_url(['calling' => $key]);
                        $tax_label = isset($taxonomies[$tax]) ? (string) $taxonomies[$tax] : ucfirst($tax);
                        $sort = hw_quest_board_card_sort_meta($row);
                        ?>
                        <article class="hw-qb__ticket hw-qb__ticket--<?php echo esc_attr($tax); ?><?php echo !empty($row['official']) ? ' hw-qb__ticket--official' : ''; ?>"
                            data-hw-qb-card
                            data-taxonomy="<?php echo esc_attr($tax); ?>"
                            data-title="<?php echo esc_attr(strtolower((string) ($row['title'] ?? '') . ' ' . (string) ($row['brief'] ?? ''))); ?>"
                            data-calling-key="<?php echo esc_attr($key); ?>"
                            data-state="<?php echo esc_attr($state); ?>"
                            data-created="<?php echo esc_attr((string) $sort['created_ts']); ?>"
                            data-reward-pool="<?php echo esc_attr((string) $sort['reward_pool']); ?>"
                            data-poster-rep="<?php echo esc_attr((string) $sort['poster_rep']); ?>"
                            data-official="<?php echo esc_attr((string) $sort['official']); ?>">
                            <span class="hw-qb__ticket-seal" aria-hidden="true">
                                <i></i>
                                <?php echo hw_quest_board_icon(hw_quest_board_tax_icon_name($tax), 'hw-qb__icon hw-qb__icon--row'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </span>
                            <div class="hw-qb__ticket-body">
                                <p class="hw-qb__ticket-kicker">
                                    <?php echo esc_html($tax_label); ?>
                                    <?php if (!empty($row['official'])) : ?>
                                        · <?php echo esc_html__('Official', 'default'); ?>
                                    <?php endif; ?>
                                </p>
                                <h3 class="hw-qb__ticket-title">
                                    <a href="<?php echo esc_url($detail_url); ?>"><?php echo esc_html((string) ($row['title'] ?? '')); ?></a>
                                </h3>
                                <p class="hw-qb__ticket-brief"><?php echo esc_html((string) ($row['brief'] ?? '')); ?></p>
                            </div>
                            <div class="hw-qb__ticket-rule" aria-hidden="true"></div>
                            <div class="hw-qb__ticket-foot">
                                <div class="hw-qb__ticket-pay">
                                    <?php echo hw_quest_board_render_job_pay($row); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <?php if (!empty($row['slots'])) : ?>
                                        <span class="hw-qb__meta-chip"><?php echo esc_html(sprintf(
                                            /* translators: 1: filled 2: total */
                                            __('%1$d / %2$d slots', 'default'),
                                            (int) ($row['slots_filled'] ?? 0),
                                            (int) $row['slots']
                                        )); ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php echo hw_quest_board_render_claim_button($row, $state, 'hw-qb__claim--outline'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <div class="hw-qb__vessel hw-qb__vessel--filter" data-hw-qb-empty hidden>
                    <span class="hw-qb__vessel-mark" aria-hidden="true"></span>
                    <p><?php echo esc_html__('No tickets match this search.', 'default'); ?></p>
                </div>
            </div>

            <aside class="hw-qb__tonight" aria-labelledby="hw-qb-tonight-heading">
                <div class="hw-qb__tonight-head">
                    <span class="hw-qb__tonight-flame" aria-hidden="true"><?php echo hw_quest_board_icon('fire', 'hw-qb__icon hw-qb__icon--tonight'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <div>
                        <h2 id="hw-qb-tonight-heading" class="hw-qb__tonight-title"><?php echo esc_html__("Tonight's Official", 'default'); ?></h2>
                        <p class="hw-qb__tonight-sub"><?php echo esc_html__('Official platform jobs. Earn Wisps and help keep Hearthwrite glowing.', 'default'); ?></p>
                    </div>
                </div>
                <ul class="hw-qb__tonight-list">
                    <?php
                    $tonight = 0;
                    foreach (array_slice($catalog, 0, 4) as $row) {
                        $k = (string) ($row['key'] ?? '');
                        if ($k === '') {
                            continue;
                        }
                        $tonight++;
                        $done = isset($maps['verified_today'][$k]);
                        $wisps = function_exists('hw_calling_reward_wisps') ? hw_calling_reward_wisps($row) : (int) ($row['wisps'] ?? 0);
                        ?>
                        <li class="hw-qb__tonight-item<?php echo $done ? ' is-done' : ''; ?>">
                            <div class="hw-qb__tonight-item-body">
                                <strong><?php echo esc_html((string) ($row['title'] ?? '')); ?></strong>
                                <span class="hw-qb__tonight-xp">+<?php echo esc_html((string) $wisps); ?> <?php echo esc_html__('Wisps', 'default'); ?></span>
                            </div>
                        </li>
                        <?php
                    }
                    if ($tonight === 0) :
                        ?>
                        <li class="hw-qb__tonight-item">
                            <div class="hw-qb__tonight-item-body">
                                <strong><?php echo esc_html__('No official jobs listed yet.', 'default'); ?></strong>
                            </div>
                        </li>
                    <?php endif; ?>
                </ul>
                <a class="hw-qb__tonight-link" href="<?php echo esc_url($progress_url); ?>"><?php echo esc_html__('View full Progress →', 'default'); ?></a>
            </aside>
        </div>
        <?php
    }
}

/* =============================================================================
   View: mine (active + settled)
============================================================================= */

if (!function_exists('hw_quest_board_render_mine')) {
    function hw_quest_board_render_mine(array $ctx) {
        $uid = (int) $ctx['uid'];
        $maps = $ctx['maps'];
        $wallet = $ctx['wallet'];
        $promo = hw_quest_board_asset_uri('qb-mine-hearth.png');
        $balance = $wallet ? (int) ($wallet['balance'] ?? 0) : 0;

        if ($uid <= 0) {
            echo '<p class="hw-qb__signin"><a href="' . esc_url(wp_login_url(hw_quest_board_url(['view' => 'mine']))) . '">' . esc_html__('Sign in', 'default') . '</a> ' . esc_html__('to review your jobs.', 'default') . '</p>';
            return;
        }

        $active_rows = [];
        foreach ($maps['active'] as $key => $claim) {
            $def = hw_calling_catalog_by_key($key);
            if ($def) {
                $active_rows[] = ['def' => $def, 'claim' => $claim];
            }
        }

        $peer_claimer = function_exists('hw_calling_list_active_for_claimer')
            ? hw_calling_list_active_for_claimer($uid, 20)
            : [];
        $peer_pending = function_exists('hw_calling_list_pending_for_poster')
            ? hw_calling_list_pending_for_poster($uid, 20)
            : [];
        $peer_posted = function_exists('hw_calling_list_posted_for_poster')
            ? hw_calling_list_posted_for_poster($uid, 20)
            : [];
        $peer_history = function_exists('hw_calling_list_history_for_claimer')
            ? hw_calling_list_history_for_claimer($uid, 20)
            : [];
        $reject_reasons = function_exists('hw_calling_reject_reasons') ? hw_calling_reject_reasons() : [];
        $standing = function_exists('hw_calling_standing_summary') ? hw_calling_standing_summary($uid) : null;
        ?>
        <header class="hw-qb__masthead hw-qb__masthead--mine">
            <div class="hw-qb__mast-row">
                <div class="hw-qb__mast-copy">
                    <h1 class="hw-qb__title"><?php echo esc_html__('My Jobs', 'default'); ?></h1>
                    <p class="hw-qb__lede"><?php echo esc_html__('Jobs you posted, work you’re doing, reviews waiting, and settled history.', 'default'); ?></p>
                    <?php if ($standing) : ?>
                        <ul class="hw-qb__standing-pills" aria-label="<?php echo esc_attr__('Your board standing', 'default'); ?>">
                            <li class="hw-qb__standing-pill">
                                <span class="hw-qb__standing-pill-label"><?php echo esc_html__('Poster reject', 'default'); ?></span>
                                <strong><?php echo esc_html((string) (int) ($standing['poster_reject_rate'] ?? 0)); ?>%</strong>
                            </li>
                            <li class="hw-qb__standing-pill">
                                <span class="hw-qb__standing-pill-label"><?php echo esc_html__('Submission reject', 'default'); ?></span>
                                <strong><?php echo esc_html((string) (int) ($standing['claimer_reject_rate'] ?? 0)); ?>%</strong>
                            </li>
                            <li class="hw-qb__standing-pill">
                                <span class="hw-qb__standing-pill-label"><?php echo esc_html__('Claim capacity', 'default'); ?></span>
                                <strong><?php echo esc_html(sprintf(/* translators: %d active claims */ __('%d active', 'default'), (int) ($standing['max_concurrent_claims'] ?? 2))); ?></strong>
                            </li>
                        </ul>
                    <?php endif; ?>
                </div>
                <div class="hw-qb__mast-actions">
                    <?php if (hw_calling_peer_posting_enabled() && $wallet && !empty($wallet['enabled'])) : ?>
                        <a class="hw-qb__btn hw-qb__btn--primary" href="<?php echo esc_url(hw_quest_board_url(['view' => 'post'])); ?>"><?php echo esc_html__('Post a job', 'default'); ?></a>
                    <?php endif; ?>
                    <a class="hw-qb__text-link" href="<?php echo esc_url(hw_quest_board_url()); ?>"><?php echo esc_html__('Browse Job Board', 'default'); ?></a>
                    <?php if ($wallet && !empty($wallet['enabled'])) : ?>
                        <div class="hw-qb__ember-chip" title="<?php echo esc_attr(hw_quest_board_currency_label(true)); ?>">
                            <span aria-hidden="true"><?php echo hw_quest_board_icon('fire', 'hw-qb__icon hw-qb__icon--chip'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <?php echo esc_html(number_format_i18n($balance)); ?>
                            <small><?php echo esc_html(hw_quest_board_currency_label(true)); ?></small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <nav class="hw-qb__mine-tabs" aria-label="<?php echo esc_attr__('My Jobs sections', 'default'); ?>" data-hw-qb-mine-tabs>
                <button type="button" class="hw-qb__mine-tab is-active" data-hw-qb-mine-tab="posted"><?php echo esc_html__('Posted', 'default'); ?></button>
                <button type="button" class="hw-qb__mine-tab" data-hw-qb-mine-tab="active"><?php echo esc_html__('Active claims', 'default'); ?></button>
                <button type="button" class="hw-qb__mine-tab" data-hw-qb-mine-tab="review"><?php echo esc_html__('Review queue', 'default'); ?></button>
                <button type="button" class="hw-qb__mine-tab" data-hw-qb-mine-tab="history"><?php echo esc_html__('History', 'default'); ?></button>
            </nav>
        </header>

        <div class="hw-qb__mine-layout">
            <div class="hw-qb__mine-main">
                <section class="hw-qb__mine-posted hw-qb__mine-panel is-active" data-hw-qb-mine-panel="posted" aria-labelledby="hw-qb-posted-heading">
                    <h2 id="hw-qb-posted-heading" class="hw-qb__section-title"><?php echo esc_html__('Jobs you posted', 'default'); ?></h2>
                    <?php if (empty($peer_posted)) : ?>
                        <p class="hw-qb__empty"><?php echo esc_html__('No posted jobs yet.', 'default'); ?></p>
                    <?php else : ?>
                    <div class="hw-qb__mine-grid">
                        <?php foreach ($peer_posted as $row) :
                            $st = (string) ($row['status'] ?? 'open');
                            $slots = (int) ($row['slots'] ?? 1);
                            $filled = (int) ($row['slots_filled'] ?? 0);
                            ?>
                            <article class="hw-qb__mine-card">
                                <div class="hw-qb__mine-card-top">
                                    <span class="hw-qb__pill"><?php echo esc_html__('POSTED', 'default'); ?></span>
                                    <span class="hw-qb__status-badge"><?php echo esc_html(ucwords(str_replace('_', ' ', $st))); ?></span>
                                </div>
                                <h3 class="hw-qb__mine-card-title"><?php echo esc_html((string) ($row['title'] ?? '')); ?></h3>
                                <p class="hw-qb__mine-card-brief"><?php echo esc_html((string) ($row['brief'] ?? '')); ?></p>
                                <div class="hw-qb__mine-card-foot">
                                    <span class="hw-qb__meta-chip"><?php echo esc_html(sprintf(
                                        /* translators: 1: filled 2: total */
                                        __('%1$d/%2$d slots', 'default'),
                                        $filled,
                                        $slots
                                    )); ?></span>
                                    <span class="hw-qb__coins"><?php echo esc_html((string) (int) ($row['reward_coins'] ?? 0)); ?> <?php echo esc_html(hw_quest_board_currency_label(true)); ?>/person</span>
                                    <?php if ($st === 'open') : ?>
                                        <a class="hw-qb__mine-link" href="<?php echo esc_url(hw_quest_board_url(['calling' => 'peer_' . (int) ($row['id'] ?? 0)])); ?>"><?php echo esc_html__('View', 'default'); ?></a>
                                        <button type="button" class="hw-qb__btn hw-qb__btn--ghost" data-hw-qb-cancel-peer data-calling-id="<?php echo esc_attr((string) (int) ($row['id'] ?? 0)); ?>">
                                            <?php echo esc_html__('Cancel job', 'default'); ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </section>

                <section class="hw-qb__mine-review hw-qb__mine-panel" data-hw-qb-mine-panel="review" aria-labelledby="hw-qb-review-heading" hidden>
                    <h2 id="hw-qb-review-heading" class="hw-qb__section-title"><?php echo esc_html__('Review submissions', 'default'); ?></h2>
                    <p class="hw-qb__lede"><?php echo esc_html__('Accept fair work (pays the claimer) or reject with a reason (reopens the slot). Silence auto-pays.', 'default'); ?></p>
                    <?php if (empty($peer_pending)) : ?>
                        <p class="hw-qb__empty"><?php echo esc_html__('Nothing waiting for review.', 'default'); ?></p>
                    <?php else : ?>
                    <div class="hw-qb__mine-grid">
                        <?php foreach ($peer_pending as $row) :
                            $evidence = json_decode((string) ($row['evidence_json'] ?? ''), true);
                            $evidence_text = is_array($evidence) ? (string) ($evidence['text'] ?? '') : '';
                            $claimer = get_userdata((int) ($row['claimer_id'] ?? 0));
                            ?>
                            <article class="hw-qb__mine-card hw-qb__mine-card--review">
                                <div class="hw-qb__mine-card-top">
                                    <span class="hw-qb__pill"><?php echo esc_html__('PEER', 'default'); ?></span>
                                    <span class="hw-qb__status-badge"><?php echo esc_html__('Awaiting you', 'default'); ?></span>
                                </div>
                                <h3 class="hw-qb__mine-card-title"><?php echo esc_html((string) ($row['title'] ?? '')); ?></h3>
                                <p class="hw-qb__mine-card-brief">
                                    <?php echo esc_html(sprintf(/* translators: user */ __('From %s', 'default'), $claimer ? $claimer->display_name : __('claimer', 'default'))); ?>
                                </p>
                                <div class="hw-qb__evidence"><?php echo esc_html($evidence_text); ?></div>
                                <p class="hw-qb__meta-chip">
                                    <?php
                                    if (!empty($row['settle_deadline'])) {
                                        echo esc_html(sprintf(
                                            /* translators: datetime */
                                            __('Auto-pays after %s', 'default'),
                                            $row['settle_deadline']
                                        ));
                                    }
                                    ?>
                                </p>
                                <div class="hw-qb__mine-card-foot hw-qb__review-actions">
                                    <button type="button" class="hw-qb__btn hw-qb__btn--primary" data-hw-qb-accept-peer data-claim-id="<?php echo esc_attr((string) (int) ($row['claim_id'] ?? 0)); ?>">
                                        <?php echo esc_html__('Accept & pay', 'default'); ?>
                                    </button>
                                    <label class="hw-qb__field hw-qb__field--inline">
                                        <select data-hw-qb-reject-reason data-claim-id="<?php echo esc_attr((string) (int) ($row['claim_id'] ?? 0)); ?>">
                                            <?php foreach ($reject_reasons as $rk => $rl) : ?>
                                                <option value="<?php echo esc_attr($rk); ?>"><?php echo esc_html($rl); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <button type="button" class="hw-qb__btn hw-qb__btn--ghost" data-hw-qb-reject-peer data-claim-id="<?php echo esc_attr((string) (int) ($row['claim_id'] ?? 0)); ?>">
                                        <?php echo esc_html__('Reject', 'default'); ?>
                                    </button>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </section>

                <?php if (!empty($peer_claimer)) : ?>
                <section class="hw-qb__mine-peer hw-qb__mine-panel" data-hw-qb-mine-panel="active" aria-labelledby="hw-qb-peer-heading" hidden>
                    <h2 id="hw-qb-peer-heading" class="hw-qb__section-title"><?php echo esc_html__('Peer jobs you’re working', 'default'); ?></h2>
                    <div class="hw-qb__mine-grid">
                        <?php foreach ($peer_claimer as $row) :
                            $st = (string) ($row['claim_status'] ?? 'claimed');
                            ?>
                            <article class="hw-qb__mine-card">
                                <div class="hw-qb__mine-card-top">
                                    <span class="hw-qb__pill"><?php echo esc_html__('PEER', 'default'); ?></span>
                                    <span class="hw-qb__status-badge"><?php echo esc_html(ucwords(str_replace('_', ' ', $st))); ?></span>
                                </div>
                                <h3 class="hw-qb__mine-card-title"><?php echo esc_html((string) ($row['title'] ?? '')); ?></h3>
                                <p class="hw-qb__mine-card-brief"><?php echo esc_html((string) ($row['brief'] ?? '')); ?></p>
                                <div class="hw-qb__mine-card-foot">
                                    <span class="hw-qb__coins">+<?php echo esc_html((string) (int) ($row['reward_coins'] ?? 0)); ?> <?php echo esc_html(hw_quest_board_currency_label(true)); ?></span>
                                    <?php if ($st === 'claimed') : ?>
                                        <form class="hw-qb__submit-form" data-hw-qb-submit-form data-claim-id="<?php echo esc_attr((string) (int) ($row['claim_id'] ?? 0)); ?>">
                                            <textarea name="evidence" rows="3" required placeholder="<?php echo esc_attr__('Describe the work you completed…', 'default'); ?>"></textarea>
                                            <button type="submit" class="hw-qb__btn hw-qb__btn--primary"><?php echo esc_html__('Submit for review', 'default'); ?></button>
                                        </form>
                                    <?php elseif ($st === 'pending_settle') : ?>
                                        <span class="hw-qb__meta-chip"><?php echo esc_html__('Waiting on poster (auto-pays if silent)', 'default'); ?></span>
                                    <?php elseif ($st === 'rejected') : ?>
                                        <button type="button" class="hw-qb__btn hw-qb__btn--ghost" data-hw-qb-open-dispute data-claim-id="<?php echo esc_attr((string) (int) ($row['claim_id'] ?? 0)); ?>">
                                            <?php echo esc_html__('Open dispute', 'default'); ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>

                <section class="hw-qb__mine-active hw-qb__mine-panel" data-hw-qb-mine-panel="active" aria-labelledby="hw-qb-active-heading" hidden>
                    <h2 id="hw-qb-active-heading" class="hw-qb__section-title"><?php echo esc_html__('Official (active)', 'default'); ?></h2>
                    <?php if (empty($active_rows)) : ?>
                        <p class="hw-qb__empty"><?php echo esc_html__('No active jobs — browse the board to accept one.', 'default'); ?></p>
                        <a class="hw-qb__btn hw-qb__btn--primary" href="<?php echo esc_url(hw_quest_board_url()); ?>"><?php echo esc_html__('Browse Job Board', 'default'); ?></a>
                    <?php else : ?>
                        <div class="hw-qb__mine-grid">
                            <?php foreach ($active_rows as $item) :
                                $def = $item['def'];
                                $claim = $item['claim'];
                                $key = (string) ($def['key'] ?? '');
                                $tax = (string) ($def['taxonomy'] ?? '');
                                $claimed_at = (int) ($claim['claimed_at'] ?? 0);
                                $age_h = $claimed_at > 0 ? max(1, (int) floor((time() - $claimed_at) / HOUR_IN_SECONDS)) : 0;
                                $progress = min(90, 20 + ($age_h * 8));
                                ?>
                                <article class="hw-qb__mine-card hw-qb__mine-card--<?php echo esc_attr($tax); ?>">
                                    <div class="hw-qb__mine-card-top">
                                        <span class="hw-qb__pill"><?php echo esc_html(strtoupper($tax)); ?></span>
                                        <span class="hw-qb__status-badge"><?php echo esc_html__('Accepted', 'default'); ?></span>
                                    </div>
                                    <h3 class="hw-qb__mine-card-title"><?php echo esc_html((string) ($def['title'] ?? '')); ?></h3>
                                    <p class="hw-qb__mine-card-brief"><?php echo esc_html((string) ($def['brief'] ?? '')); ?></p>
                                    <div class="hw-qb__progress">
                                        <div class="hw-qb__progress-bar"><span style="width:<?php echo esc_attr((string) $progress); ?>%"></span></div>
                                        <span class="hw-qb__progress-pct"><?php echo esc_html((string) $progress); ?>%</span>
                                    </div>
                                    <div class="hw-qb__mine-card-foot">
                                        <span class="hw-qb__meta-chip"><?php echo esc_html(sprintf(/* translators: hours */ __('In progress · %dh', 'default'), $age_h)); ?></span>
                                        <?php echo hw_quest_board_render_wisp_badge(function_exists('hw_calling_reward_wisps') ? hw_calling_reward_wisps($def) : (int) ($def['wisps'] ?? 0)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        <a class="hw-qb__mine-link" href="<?php echo esc_url(hw_quest_board_url(['calling' => $key])); ?>"><?php echo esc_html__('View Details', 'default'); ?></a>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="hw-qb__mine-history hw-qb__mine-panel" data-hw-qb-mine-panel="history" aria-labelledby="hw-qb-history-heading" hidden>
                    <h2 id="hw-qb-history-heading" class="hw-qb__section-title"><?php echo esc_html__('Settled History', 'default'); ?></h2>
                    <?php
                    $has_official_hist = !empty($maps['history']);
                    $has_peer_hist = !empty($peer_history);
                    if (!$has_official_hist && !$has_peer_hist) :
                        ?>
                        <p class="hw-qb__empty"><?php echo esc_html__('Settled jobs will appear here.', 'default'); ?></p>
                    <?php else : ?>
                        <div class="hw-qb__table-wrap">
                            <table class="hw-qb__table">
                                <thead>
                                    <tr>
                                        <th><?php echo esc_html__('Job', 'default'); ?></th>
                                        <th><?php echo esc_html__('Type', 'default'); ?></th>
                                        <th><?php echo esc_html__('Settled', 'default'); ?></th>
                                        <th><?php echo esc_html__('Outcome', 'default'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($maps['history'] as $h) :
                                        $def = hw_calling_catalog_by_key((string) ($h['calling_key'] ?? ''));
                                        if (!$def) {
                                            continue;
                                        }
                                        $when = !empty($h['verified_at']) ? date_i18n(get_option('date_format'), (int) $h['verified_at']) : ($h['verified_day'] ?? '');
                                        ?>
                                        <tr>
                                            <td>
                                                <a href="<?php echo esc_url(hw_quest_board_url(['calling' => (string) $def['key']])); ?>">
                                                    <?php echo esc_html((string) ($def['title'] ?? '')); ?>
                                                </a>
                                            </td>
                                            <td><?php echo esc_html((string) ($def['quest_type'] ?? ucfirst((string) ($def['taxonomy'] ?? '')))); ?></td>
                                            <td><?php echo esc_html((string) $when); ?></td>
                                            <td class="hw-qb__table-earn">+<?php echo esc_html((string) (function_exists('hw_calling_reward_wisps') ? hw_calling_reward_wisps($def) : (int) ($def['wisps'] ?? 0))); ?> <?php echo esc_html__('Wisps', 'default'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php foreach ($peer_history as $ph) :
                                        $when_raw = (string) ($ph['settled_at'] ?? $ph['updated_at'] ?? '');
                                        $when = $when_raw !== '' ? date_i18n(get_option('date_format'), strtotime($when_raw)) : '';
                                        $cst = (string) ($ph['claim_status'] ?? '');
                                        $outcome = $cst === 'verified'
                                            ? sprintf('+%d %s', (int) ($ph['reward_coins'] ?? 0), hw_quest_board_currency_label(true))
                                            : __('Rejected', 'default');
                                        ?>
                                        <tr>
                                            <td><?php echo esc_html((string) ($ph['title'] ?? '')); ?></td>
                                            <td><?php echo esc_html__('Peer', 'default'); ?></td>
                                            <td><?php echo esc_html($when); ?></td>
                                            <td class="hw-qb__table-earn"><?php echo esc_html($outcome); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <aside class="hw-qb__mine-aside">
                <div class="hw-qb__promo hw-qb__promo--mine"<?php echo $promo ? ' style="--hw-qb-promo-img:url(' . esc_url($promo) . ')"' : ''; ?>>
                    <p><?php echo esc_html__('Keep the hearth burning. Your words help stories—and writers—come to life.', 'default'); ?></p>
                </div>
                <nav class="hw-qb__quick" aria-label="<?php echo esc_attr__('Quick links', 'default'); ?>">
                    <a href="<?php echo esc_url(hw_quest_board_url()); ?>"><?php echo esc_html__('Browse Job Board', 'default'); ?> <span aria-hidden="true">→</span></a>
                    <a href="<?php echo esc_url(home_url('/guide/')); ?>"><?php echo esc_html__('How Jobs Work', 'default'); ?> <span aria-hidden="true">→</span></a>
                    <a href="<?php echo esc_url($ctx['progress_url']); ?>"><?php echo esc_html__('Your Progress', 'default'); ?> <span aria-hidden="true">→</span></a>
                    <a href="<?php echo esc_url(home_url('/communities/')); ?>"><?php echo esc_html__('Community', 'default'); ?> <span aria-hidden="true">→</span></a>
                </nav>
                <blockquote class="hw-qb__creed">
                    <p><?php echo esc_html__('We rise by lifting stories worth telling.', 'default'); ?></p>
                    <cite><?php echo esc_html__('— The Hearthwrite Creed', 'default'); ?></cite>
                </blockquote>
            </aside>
        </div>
        <?php
    }
}

/* =============================================================================
   View: post (peer composer)
============================================================================= */

if (!function_exists('hw_quest_board_author_stories_for_post')) {
    /**
     * @return list<array{id:int,title:string}>
     */
    function hw_quest_board_author_stories_for_post($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        if (function_exists('hw_profile_author_stories')) {
            $rows = hw_profile_author_stories($user_id, 24);
            $out = [];
            foreach ($rows as $row) {
                $out[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'title' => (string) ($row['title'] ?? ''),
                ];
            }
            return $out;
        }
        $posts = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => ['publish', 'draft', 'private'],
            'posts_per_page' => 24,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);
        $out = [];
        foreach ($posts as $p) {
            $out[] = ['id' => (int) $p->ID, 'title' => get_the_title($p)];
        }
        return $out;
    }
}

if (!function_exists('hw_quest_board_render_post')) {
    function hw_quest_board_render_post(array $ctx) {
        $uid = (int) $ctx['uid'];
        $wallet = $ctx['wallet'];
        $peer_templates = $ctx['peer_templates'];

        if (!hw_calling_peer_posting_enabled()) {
            echo '<p class="hw-qb__empty">' . esc_html__('Peer job posting is not open yet.', 'default') . '</p>';
            echo '<a class="hw-qb__btn hw-qb__btn--ghost" href="' . esc_url(hw_quest_board_url()) . '">' . esc_html__('← Job Board', 'default') . '</a>';
            return;
        }
        if ($uid <= 0) {
            echo '<p class="hw-qb__signin"><a href="' . esc_url(wp_login_url(hw_quest_board_url(['view' => 'post']))) . '">' . esc_html__('Sign in', 'default') . '</a> ' . esc_html__('to post a job.', 'default') . '</p>';
            return;
        }
        if (!$wallet || empty($wallet['enabled'])) {
            echo '<p class="hw-qb__empty">' . esc_html__('Embers must be enabled to post paid jobs.', 'default') . '</p>';
            return;
        }

        $stories = hw_quest_board_author_stories_for_post($uid);
        $fee = (int) ($wallet['listing_fee'] ?? (function_exists('hw_hearthcoin_listing_fee') ? hw_hearthcoin_listing_fee($uid) : 2));
        $stake_min = (int) ($wallet['stake_min'] ?? (function_exists('hw_hearthcoin_stake_min') ? hw_hearthcoin_stake_min() : 5));
        $stake_max = (int) ($wallet['stake_max'] ?? (function_exists('hw_hearthcoin_stake_max') ? hw_hearthcoin_stake_max() : 200));
        $balance = (int) ($wallet['balance'] ?? 0);
        $daily_rem = (int) ($wallet['budget_daily']['remaining'] ?? 0);
        $weekly_rem = (int) ($wallet['budget_weekly']['remaining'] ?? 0);
        ?>
        <nav class="hw-qb__crumbs" aria-label="<?php echo esc_attr__('Breadcrumb', 'default'); ?>">
            <a href="<?php echo esc_url(hw_quest_board_url()); ?>"><?php echo esc_html__('Job Board', 'default'); ?></a>
            <span aria-hidden="true">›</span>
            <span class="is-here"><?php echo esc_html__('Post a job', 'default'); ?></span>
        </nav>

        <div class="hw-qb__post-stage">
            <form class="hw-qb__post-card" data-hw-qb-post-form data-listing-fee="<?php echo esc_attr((string) $fee); ?>" data-stake-min="<?php echo esc_attr((string) $stake_min); ?>" data-stake-max="<?php echo esc_attr((string) $stake_max); ?>" data-budget-daily="<?php echo esc_attr((string) $daily_rem); ?>" data-budget-weekly="<?php echo esc_attr((string) $weekly_rem); ?>" data-balance="<?php echo esc_attr((string) $balance); ?>">
                <header class="hw-qb__post-card-head">
                    <h1 class="hw-qb__title"><?php echo esc_html__('Post a job', 'default'); ?></h1>
                    <p class="hw-qb__lede"><?php echo esc_html__('Describe your project and invite the right writers.', 'default'); ?></p>
                </header>
                <div class="hw-qb__post-grid">
                    <label class="hw-qb__field hw-qb__field--wide">
                        <span class="hw-qb__field-label"><?php echo esc_html__('Job title', 'default'); ?></span>
                        <span class="hw-qb__field-hint"><?php echo esc_html__('Clear, specific titles get better matches.', 'default'); ?></span>
                        <input type="text" name="title" maxlength="120" required placeholder="<?php echo esc_attr__('e.g. Looking for beta readers for my fantasy novella', 'default'); ?>" />
                    </label>

                    <label class="hw-qb__field">
                        <span class="hw-qb__field-label"><?php echo esc_html__('Type', 'default'); ?></span>
                        <span class="hw-qb__field-hint"><?php echo esc_html__('What kind of help are you looking for?', 'default'); ?></span>
                        <select name="template_key" required>
                            <option value=""><?php echo esc_html__('Choose a template…', 'default'); ?></option>
                            <?php foreach ($peer_templates as $tkey => $tpl) : ?>
                                <option value="<?php echo esc_attr((string) $tkey); ?>"><?php echo esc_html((string) ($tpl['label'] ?? $tkey)); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="hw-qb__field-hint" data-hw-qb-template-hint></span>
                    </label>

                    <label class="hw-qb__field">
                        <span class="hw-qb__field-label"><?php echo esc_html__('Your story', 'default'); ?></span>
                        <span class="hw-qb__field-hint"><?php echo esc_html__('Applicants can open this story for context.', 'default'); ?></span>
                        <select name="story_id" required>
                            <option value=""><?php echo esc_html__('Select a story…', 'default'); ?></option>
                            <?php foreach ($stories as $story) : ?>
                                <option value="<?php echo esc_attr((string) (int) $story['id']); ?>"><?php echo esc_html((string) $story['title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$stories) : ?>
                            <span class="hw-qb__field-hint"><?php echo esc_html__('Publish or draft a story first.', 'default'); ?></span>
                        <?php endif; ?>
                    </label>

                    <label class="hw-qb__field">
                        <span class="hw-qb__field-label"><?php echo esc_html__('Reward in Embers', 'default'); ?></span>
                        <span class="hw-qb__field-hint"><?php echo esc_html__('Escrowed Embers are held securely and released on completion.', 'default'); ?></span>
                        <span class="hw-qb__ember-input">
                            <span class="hw-qb__ember-input-icon" aria-hidden="true"><?php echo hw_quest_board_icon('fire', 'hw-qb__icon hw-qb__icon--ember'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <input type="number" name="reward_coins" min="<?php echo esc_attr((string) $stake_min); ?>" max="<?php echo esc_attr((string) $stake_max); ?>" value="<?php echo esc_attr((string) $stake_min); ?>" required data-hw-qb-escrow-reward aria-label="<?php echo esc_attr__('Reward in Embers', 'default'); ?>" />
                        </span>
                    </label>

                    <label class="hw-qb__field">
                        <span class="hw-qb__field-label"><?php echo esc_html__('Slots', 'default'); ?></span>
                        <span class="hw-qb__field-hint"><?php echo esc_html__('How many people can claim this job.', 'default'); ?></span>
                        <input type="number" name="slots" min="1" max="10" value="1" required data-hw-qb-escrow-slots />
                    </label>

                    <label class="hw-qb__field hw-qb__field--wide">
                        <span class="hw-qb__field-label"><?php echo esc_html__('Scope', 'default'); ?></span>
                        <span class="hw-qb__field-hint"><?php echo esc_html__('What are you looking for? Be clear about goals and expectations.', 'default'); ?></span>
                        <textarea name="brief" rows="6" maxlength="2000" required placeholder="<?php echo esc_attr__('Describe your project, what kind of feedback you need, tone, length…', 'default'); ?>"></textarea>
                    </label>
                </div>

                <aside class="hw-qb__escrow-preview" aria-live="polite">
                    <h2 class="hw-qb__section-title"><?php echo esc_html__('Escrow preview', 'default'); ?></h2>
                    <dl class="hw-qb__escrow-dl">
                        <div><dt><?php echo esc_html__('Reward pool', 'default'); ?></dt><dd data-hw-qb-escrow-pool><?php echo hw_quest_board_ember_amount_html(0); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd></div>
                        <div><dt><?php echo esc_html__('Listing fee', 'default'); ?></dt><dd data-hw-qb-escrow-fee><?php echo hw_quest_board_ember_amount_html($fee); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd></div>
                        <div class="hw-qb__escrow-total"><dt><?php echo esc_html__('Total charged', 'default'); ?></dt><dd data-hw-qb-escrow-total><?php echo hw_quest_board_ember_amount_html($fee); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd></div>
                    </dl>
                    <p class="hw-qb__field-error is-hidden" data-hw-qb-escrow-error></p>
                </aside>

                <footer class="hw-qb__post-foot">
                    <div class="hw-qb__post-budget">
                        <span><?php echo esc_html__('Budget remaining', 'default'); ?></span>
                        <strong><?php echo hw_quest_board_ember_amount_html($balance); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></strong>
                        <small><?php echo esc_html(sprintf(/* translators: 1 daily 2 weekly */ __('Daily %1$d · Weekly %2$d', 'default'), $daily_rem, $weekly_rem)); ?></small>
                    </div>
                    <div class="hw-qb__post-actions">
                        <a class="hw-qb__btn hw-qb__btn--ghost" href="<?php echo esc_url(hw_quest_board_url()); ?>"><?php echo esc_html__('Cancel', 'default'); ?></a>
                        <button type="submit" class="hw-qb__btn hw-qb__btn--primary" data-hw-qb-post-submit disabled><?php echo esc_html__('Hold Embers & publish', 'default'); ?></button>
                    </div>
                </footer>
            </form>
        </div>
        <?php
    }
}

/* =============================================================================
   View: peer detail
============================================================================= */

if (!function_exists('hw_quest_board_render_peer_detail')) {
    /**
     * @param array<string,mixed> $ctx
     * @param array<string,mixed> $peer
     */
    function hw_quest_board_render_peer_detail(array $ctx, array $peer) {
        $uid = (int) $ctx['uid'];
        $card = hw_calling_row_to_card($peer);
        $key = (string) ($card['key'] ?? '');
        $template = function_exists('hw_calling_peer_template')
            ? hw_calling_peer_template((string) ($peer['template_key'] ?? ''))
            : null;
        $tax = (string) ($card['taxonomy'] ?? 'feedback');
        $coins = (int) ($card['coins'] ?? 0);
        $slots = (int) ($card['slots'] ?? 1);
        $filled = (int) ($card['slots_filled'] ?? 0);
        $status = (string) ($peer['status'] ?? 'open');
        $story_id = (int) ($peer['story_id'] ?? 0);
        $story_url = $story_id > 0 ? get_permalink($story_id) : '';
        $poster = get_userdata((int) ($peer['poster_id'] ?? 0));
        $is_poster = $uid > 0 && $uid === (int) ($peer['poster_id'] ?? 0);

        $my_claim = null;
        if ($uid > 0 && function_exists('hw_calling_list_active_for_claimer')) {
            foreach (hw_calling_list_active_for_claimer($uid, 50) as $row) {
                if ((int) ($row['id'] ?? 0) === (int) ($peer['id'] ?? 0)) {
                    $my_claim = $row;
                    break;
                }
            }
        }

        $state = 'open';
        if ($my_claim) {
            $state = 'claimed';
        } elseif ($status !== 'open' || $filled >= $slots) {
            $state = 'done';
        }

        $steps = [
            [
                'title' => __('Read the brief', 'default'),
                'body' => (string) ($peer['brief'] ?? ''),
            ],
            [
                'title' => __('Do the work on the story', 'default'),
                'body' => $template['brief_hint'] ?? __('Complete the requested work honestly.', 'default'),
            ],
            [
                'title' => __('Submit evidence', 'default'),
                'body' => __('From My Jobs, send a short note of what you delivered. The poster accepts or rejects.', 'default'),
            ],
        ];
        $promo = hw_quest_board_asset_uri('qb-explore-promo.png');
        ?>
        <nav class="hw-qb__crumbs" aria-label="<?php echo esc_attr__('Breadcrumb', 'default'); ?>">
            <a href="<?php echo esc_url(hw_quest_board_url()); ?>"><?php echo esc_html__('Jobs', 'default'); ?></a>
            <span aria-hidden="true">›</span>
            <span><?php echo esc_html__('Peer', 'default'); ?></span>
            <span aria-hidden="true">›</span>
            <span class="is-here"><?php echo esc_html((string) ($peer['title'] ?? '')); ?></span>
        </nav>

        <div class="hw-qb__detail-layout">
            <div class="hw-qb__detail-main">
                <header class="hw-qb__detail-head">
                    <h1 class="hw-qb__title"><?php echo esc_html((string) ($peer['title'] ?? '')); ?></h1>
                    <div class="hw-qb__badges">
                        <span class="hw-qb__badge hw-qb__badge--tax hw-qb__badge--<?php echo esc_attr($tax); ?>"><?php echo esc_html(ucfirst($tax)); ?></span>
                        <span class="hw-qb__badge"><?php echo esc_html((string) ($template['label'] ?? __('Peer job', 'default'))); ?></span>
                        <?php if ($state === 'claimed') : ?>
                            <span class="hw-qb__badge hw-qb__badge--claimed"><?php echo esc_html__('Accepted', 'default'); ?></span>
                        <?php endif; ?>
                    </div>
                </header>

                <div class="hw-qb__meta-bar" role="list">
                    <div class="hw-qb__meta-item" role="listitem">
                        <span class="hw-qb__meta-label"><?php echo esc_html__('Reward', 'default'); ?></span>
                        <strong class="hw-qb__meta-value hw-qb__meta-value--flame">
                            +<?php echo esc_html((string) $coins); ?> <?php echo esc_html(hw_quest_board_currency_label(true)); ?>
                        </strong>
                    </div>
                    <div class="hw-qb__meta-item" role="listitem">
                        <span class="hw-qb__meta-label"><?php echo esc_html__('Slots', 'default'); ?></span>
                        <strong class="hw-qb__meta-value"><?php echo esc_html(sprintf('%1$d/%2$d', $filled, $slots)); ?></strong>
                    </div>
                    <div class="hw-qb__meta-item" role="listitem">
                        <span class="hw-qb__meta-label"><?php echo esc_html__('Verify', 'default'); ?></span>
                        <strong class="hw-qb__meta-value"><?php echo esc_html((string) ($card['verify_mode'] ?? 'poster_confirm')); ?></strong>
                    </div>
                    <div class="hw-qb__meta-item" role="listitem">
                        <span class="hw-qb__meta-label"><?php echo esc_html__('Poster', 'default'); ?></span>
                        <strong class="hw-qb__meta-value"><?php echo esc_html($poster ? $poster->display_name : __('Author', 'default')); ?></strong>
                    </div>
                </div>

                <section class="hw-qb__how" aria-labelledby="hw-qb-peer-how">
                    <h2 id="hw-qb-peer-how" class="hw-qb__section-title"><?php echo esc_html__('How it works', 'default'); ?></h2>
                    <ol class="hw-qb__steps">
                        <?php foreach ($steps as $i => $step) : ?>
                            <li class="hw-qb__step">
                                <span class="hw-qb__step-num"><?php echo esc_html((string) ($i + 1)); ?></span>
                                <div>
                                    <strong><?php echo esc_html((string) ($step['title'] ?? '')); ?></strong>
                                    <p><?php echo esc_html((string) ($step['body'] ?? '')); ?></p>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            </div>

            <aside class="hw-qb__detail-aside">
                <?php if ($story_url) : ?>
                    <div class="hw-qb__promo hw-qb__promo--explore"<?php echo $promo ? ' style="--hw-qb-promo-img:url(' . esc_url($promo) . ')"' : ''; ?>>
                        <h3><?php echo esc_html__('Target story', 'default'); ?></h3>
                        <p><?php echo esc_html(get_the_title($story_id)); ?></p>
                        <a class="hw-qb__btn hw-qb__btn--primary" href="<?php echo esc_url($story_url); ?>"><?php echo esc_html__('Open story', 'default'); ?> →</a>
                    </div>
                <?php endif; ?>
                <div class="hw-qb__summary">
                    <div class="hw-qb__summary-row">
                        <span class="hw-qb__summary-label"><?php echo esc_html__("You'll earn", 'default'); ?></span>
                        <p class="hw-qb__summary-earn">+<?php echo esc_html((string) $coins); ?> <?php echo esc_html(hw_quest_board_currency_label(true)); ?></p>
                    </div>
                    <div class="hw-qb__summary-actions">
                        <?php if ($is_poster) : ?>
                            <a class="hw-qb__btn hw-qb__btn--primary hw-qb__claim--wide" href="<?php echo esc_url(hw_quest_board_url(['view' => 'mine'])); ?>"><?php echo esc_html__('Manage in My Jobs', 'default'); ?></a>
                            <?php if ($status === 'open') : ?>
                                <button type="button" class="hw-qb__btn hw-qb__btn--ghost" data-hw-qb-cancel-peer data-calling-id="<?php echo esc_attr((string) (int) ($peer['id'] ?? 0)); ?>">
                                    <?php echo esc_html__('Cancel job', 'default'); ?>
                                </button>
                            <?php endif; ?>
                        <?php elseif ($state === 'open' && $uid > 0) : ?>
                            <?php echo hw_quest_board_render_claim_button($card, 'open', 'hw-qb__claim--wide'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php elseif ($state === 'claimed') : ?>
                            <a class="hw-qb__btn hw-qb__btn--primary hw-qb__claim--wide" href="<?php echo esc_url(hw_quest_board_url(['view' => 'mine'])); ?>"><?php echo esc_html__('Continue in My Jobs', 'default'); ?></a>
                        <?php elseif ($uid <= 0) : ?>
                            <a class="hw-qb__btn hw-qb__btn--primary hw-qb__claim--wide" href="<?php echo esc_url(wp_login_url(hw_quest_board_url(['calling' => $key]))); ?>"><?php echo esc_html__('Sign in to accept', 'default'); ?></a>
                        <?php else : ?>
                            <p class="hw-qb__empty"><?php echo esc_html__('No open slots on this job.', 'default'); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </aside>
        </div>
        <?php
    }
}

/* =============================================================================
   View: detail (single calling)
============================================================================= */

if (!function_exists('hw_quest_board_render_detail')) {
    function hw_quest_board_render_detail(array $ctx) {
        $uid = (int) $ctx['uid'];
        $key = (string) $ctx['calling_key'];

        // Peer job detail: calling=peer_{id}
        if (strpos($key, 'peer_') === 0 && function_exists('hw_calling_get')) {
            $peer_id = absint(substr($key, 5));
            $peer = $peer_id > 0 ? hw_calling_get($peer_id) : null;
            if ($peer) {
                hw_quest_board_render_peer_detail($ctx, $peer);
                return;
            }
        }

        $row = hw_calling_catalog_by_key($key);
        if (!$row && !empty($ctx['catalog'])) {
            foreach ($ctx['catalog'] as $c) {
                if ((string) ($c['key'] ?? '') === $key) {
                    $row = $c;
                    break;
                }
            }
        }
        if (!$row) {
            echo '<p class="hw-qb__empty">' . esc_html__('That job was not found.', 'default') . '</p>';
            echo '<a class="hw-qb__btn hw-qb__btn--ghost" href="' . esc_url(hw_quest_board_url()) . '">' . esc_html__('← All jobs', 'default') . '</a>';
            return;
        }

        $maps = $ctx['maps'];
        $is_active = isset($maps['active'][$key]);
        $is_done = isset($maps['verified_today'][$key]);
        $state = $is_done ? 'done' : ($is_active ? 'claimed' : 'open');
        $tax = (string) ($row['taxonomy'] ?? 'reader');
        $explore = home_url('/explore/');
        $promo = hw_quest_board_asset_uri('qb-explore-promo.png');
        $guide = home_url('/guide/');
        $series = (string) ($row['series'] ?? __('Jobs Board', 'default'));
        $steps = is_array($row['steps'] ?? null) ? $row['steps'] : [];
        ?>
        <nav class="hw-qb__crumbs" aria-label="<?php echo esc_attr__('Breadcrumb', 'default'); ?>">
            <a href="<?php echo esc_url(hw_quest_board_url()); ?>"><?php echo esc_html__('Jobs', 'default'); ?></a>
            <span aria-hidden="true">›</span>
            <span><?php echo esc_html($series); ?></span>
            <span aria-hidden="true">›</span>
            <span class="is-here"><?php echo esc_html((string) ($row['title'] ?? '')); ?></span>
        </nav>

        <div class="hw-qb__detail-layout">
            <div class="hw-qb__detail-main">
                <header class="hw-qb__detail-head">
                    <h1 class="hw-qb__title"><?php echo esc_html((string) ($row['title'] ?? '')); ?></h1>
                    <?php if (!empty($row['tagline'])) : ?>
                        <p class="hw-qb__tagline"><?php echo esc_html((string) $row['tagline']); ?></p>
                    <?php endif; ?>
                    <div class="hw-qb__badges">
                        <span class="hw-qb__badge hw-qb__badge--tax hw-qb__badge--<?php echo esc_attr($tax); ?>"><?php echo esc_html(ucfirst($tax)); ?></span>
                        <?php if (!empty($row['official'])) : ?>
                            <span class="hw-qb__badge hw-qb__badge--official"><?php echo esc_html__('Official', 'default'); ?></span>
                        <?php endif; ?>
                        <?php if ($state === 'claimed') : ?>
                            <span class="hw-qb__badge hw-qb__badge--claimed"><?php echo esc_html__('Accepted', 'default'); ?></span>
                        <?php elseif ($state === 'done') : ?>
                            <span class="hw-qb__badge hw-qb__badge--done"><?php echo esc_html__('Complete today', 'default'); ?></span>
                        <?php endif; ?>
                    </div>
                </header>

                <div class="hw-qb__meta-bar" role="list">
                    <div class="hw-qb__meta-item" role="listitem">
                        <span class="hw-qb__meta-label"><?php echo esc_html__('Reward', 'default'); ?></span>
                        <strong class="hw-qb__meta-value hw-qb__meta-value--flame">
                            <?php echo hw_quest_board_render_job_pay($row); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </strong>
                    </div>
                    <div class="hw-qb__meta-item" role="listitem">
                        <span class="hw-qb__meta-label"><?php echo esc_html__('Job type', 'default'); ?></span>
                        <strong class="hw-qb__meta-value"><?php echo esc_html((string) ($row['quest_type'] ?? ucfirst($tax))); ?></strong>
                    </div>
                    <div class="hw-qb__meta-item" role="listitem">
                        <span class="hw-qb__meta-label"><?php echo esc_html__('Difficulty', 'default'); ?></span>
                        <strong class="hw-qb__meta-value">
                            <?php echo hw_quest_board_difficulty_pips((int) ($row['difficulty'] ?? 1)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php echo esc_html((string) ($row['difficulty_label'] ?? __('Easy', 'default'))); ?>
                        </strong>
                    </div>
                    <div class="hw-qb__meta-item" role="listitem">
                        <span class="hw-qb__meta-label"><?php echo esc_html__('Repeatable', 'default'); ?></span>
                        <strong class="hw-qb__meta-value"><?php echo esc_html((string) ($row['repeatable'] ?? __('Yes', 'default'))); ?></strong>
                    </div>
                    <div class="hw-qb__meta-item" role="listitem">
                        <span class="hw-qb__meta-label"><?php echo esc_html__('Completion', 'default'); ?></span>
                        <strong class="hw-qb__meta-value"><?php echo esc_html((string) ($row['estimate'] ?? __('~10 min', 'default'))); ?></strong>
                    </div>
                </div>

                <?php if ($steps) : ?>
                    <section class="hw-qb__how" aria-labelledby="hw-qb-how-heading">
                        <h2 id="hw-qb-how-heading" class="hw-qb__section-title"><?php echo esc_html__('How it works', 'default'); ?></h2>
                        <ol class="hw-qb__steps">
                            <?php foreach ($steps as $i => $step) : ?>
                                <li class="hw-qb__step">
                                    <span class="hw-qb__step-num"><?php echo esc_html((string) ($i + 1)); ?></span>
                                    <div>
                                        <strong><?php echo esc_html((string) ($step['title'] ?? '')); ?></strong>
                                        <p><?php echo esc_html((string) ($step['body'] ?? '')); ?></p>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </section>
                <?php endif; ?>

                <div class="hw-qb__guide-bar">
                    <p><?php echo esc_html__('New to reading on Hearthwrite? Visit our Guide to learn more.', 'default'); ?></p>
                    <a class="hw-qb__btn hw-qb__btn--ghost" href="<?php echo esc_url($guide); ?>"><?php echo esc_html__('Open guide', 'default'); ?></a>
                </div>
            </div>

            <aside class="hw-qb__detail-aside">
                <div class="hw-qb__promo hw-qb__promo--explore"<?php echo $promo ? ' style="--hw-qb-promo-img:url(' . esc_url($promo) . ')"' : ''; ?>>
                    <h3><?php echo esc_html__('Stories are waiting', 'default'); ?></h3>
                    <p><?php echo esc_html__('Find worlds, voices, and ideas that stay with you', 'default'); ?></p>
                    <a class="hw-qb__btn hw-qb__btn--primary" href="<?php echo esc_url(!empty($row['cta_url']) ? (string) $row['cta_url'] : $explore); ?>">
                        <?php echo esc_html((string) ($row['cta_hint'] ?? __('Explore stories', 'default'))); ?> →
                    </a>
                </div>
                <div class="hw-qb__summary">
                    <div class="hw-qb__summary-row">
                        <span class="hw-qb__summary-label"><?php echo esc_html__('Requirements', 'default'); ?></span>
                        <p><?php echo esc_html((string) ($row['requirements'] ?? __('None — available to all Wanderers.', 'default'))); ?></p>
                    </div>
                    <div class="hw-qb__summary-row">
                        <span class="hw-qb__summary-label"><?php echo esc_html__("You'll earn", 'default'); ?></span>
                        <p class="hw-qb__summary-earn"><?php echo hw_quest_board_render_job_pay($row); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
                    </div>
                    <div class="hw-qb__summary-actions">
                        <?php if ($state === 'open') : ?>
                            <?php echo hw_quest_board_render_claim_button($row, $state, 'hw-qb__claim--wide'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php elseif ($state === 'claimed') : ?>
                            <a class="hw-qb__btn hw-qb__btn--primary hw-qb__claim--wide" href="<?php echo esc_url(!empty($row['cta_url']) ? (string) $row['cta_url'] : $explore); ?>">
                                <?php echo esc_html((string) ($row['cta_hint'] ?? __('Continue', 'default'))); ?>
                            </a>
                            <a class="hw-qb__btn hw-qb__btn--ghost" href="<?php echo esc_url(hw_quest_board_url(['view' => 'mine'])); ?>"><?php echo esc_html__('View in My Jobs', 'default'); ?></a>
                        <?php else : ?>
                            <p class="hw-qb__empty"><?php echo esc_html__('Completed for today. Come back tomorrow.', 'default'); ?></p>
                            <a class="hw-qb__btn hw-qb__btn--ghost" href="<?php echo esc_url(hw_quest_board_url(['view' => 'mine'])); ?>"><?php echo esc_html__('My Jobs', 'default'); ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            </aside>
        </div>
        <?php
    }
}

/* =============================================================================
   Shortcode render
============================================================================= */

if (!function_exists('hw_quest_board_shortcode')) {
    function hw_quest_board_shortcode($atts = []) {
        hw_quest_board_enqueue_assets();

        $uid = get_current_user_id();
        $route = hw_quest_board_current_view();
        $catalog = hw_calling_platform_catalog();
        if (hw_calling_peer_posting_enabled() && function_exists('hw_calling_list_open_peer')) {
            foreach (hw_calling_list_open_peer(24) as $peer_row) {
                $catalog[] = hw_calling_row_to_card($peer_row);
            }
        }

        $wallet = ($uid > 0 && function_exists('hw_hearthcoin_wallet_summary') && function_exists('hw_hearthcoin_enabled') && hw_hearthcoin_enabled())
            ? hw_hearthcoin_wallet_summary($uid)
            : null;
        $peer_templates = function_exists('hw_calling_peer_templates') ? hw_calling_peer_templates() : [];
        $maps = hw_quest_board_user_claim_maps($uid);

        $taxonomies = [
            'all' => __('All', 'default'),
            'reader' => __('Reader', 'default'),
            'author' => __('Author', 'default'),
            'community' => __('Community', 'default'),
            'feedback' => __('Feedback', 'default'),
            'discovery' => __('Discovery', 'default'),
            'competition' => __('Competition', 'default'),
        ];

        $profile_url = $uid > 0 && function_exists('hw_profile_url_for_user')
            ? hw_profile_url_for_user($uid)
            : home_url('/profile/');
        $progress_url = add_query_arg('tab', 'progress', $profile_url);
        $personal = ($uid > 0 && function_exists('hw_progression_quest_state'))
            ? hw_progression_quest_state($uid)
            : ['daily' => [], 'weekly' => []];

        $ctx = [
            'uid' => $uid,
            'catalog' => $catalog,
            'maps' => $maps,
            'wallet' => $wallet,
            'peer_templates' => $peer_templates,
            'taxonomies' => $taxonomies,
            'progress_url' => $progress_url,
            'personal' => $personal,
            'calling_key' => $route['calling_key'],
        ];

        ob_start();
        echo '<div class="hw-qb hw-qb--' . esc_attr($route['view']) . '" data-hw-qb data-view="' . esc_attr($route['view']) . '">';
        if ($route['view'] === 'detail') {
            hw_quest_board_render_detail($ctx);
        } elseif ($route['view'] === 'mine') {
            hw_quest_board_render_mine($ctx);
        } elseif ($route['view'] === 'post') {
            hw_quest_board_render_post($ctx);
        } else {
            hw_quest_board_render_board($ctx);
        }
        echo '</div>';
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_quest_board', 'hw_quest_board_shortcode');
add_shortcode('hearthwrite_job_board', 'hw_quest_board_shortcode');
add_shortcode('hearthwrite_callings', 'hw_quest_board_shortcode');
