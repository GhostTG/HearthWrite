<?php
/**
 * Job Board hub UI — shortcodes, enqueue, platform claim AJAX.
 * Lazy-loaded from HearthWriteQuestBoard.php on /job-board/ and hw_calling_claim.
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteQuestBoardOfficial.php';
require_once __DIR__ . '/HearthWriteQuestBoardDetail.php';
require_once __DIR__ . '/HearthWriteQuestBoardMine.php';
require_once __DIR__ . '/HearthWriteQuestBoardPost.php';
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
        $icon = hw_quest_board_icon('ember', 'hw-qb__icon hw-qb__icon--ember');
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
                'storyNonce' => wp_create_nonce('hw_story_nonce'),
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
                    'fire' => hw_quest_board_icon('ember', 'hw-qb__icon hw-qb__icon--ember'),
                ],
                'i18n' => [
                    'claim' => __('Accept', 'default'),
                    'accept' => __('Accept', 'default'),
                    'claimed' => __('In progress', 'default'),
                    'done' => __('Reward claimed', 'default'),
                    'error' => __('Something went wrong.', 'default'),
                    'postCalling' => __('Hold Embers & publish', 'default'),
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
        $taxonomies = $ctx['taxonomies'];
        $progress_url = (string) $ctx['progress_url'];
        $in_progress = hw_quest_board_in_progress_tickets($uid, $maps, $taxonomies);
        $hero = $in_progress[0] ?? null;
        $progress_keys = [];
        foreach ($in_progress as $progress_row) {
            $progress_key = (string) ($progress_row['key'] ?? '');
            if ($progress_key !== '') {
                $progress_keys[$progress_key] = true;
            }
        }
        $post_url = hw_quest_board_url(['view' => 'post']);
        $mine_url = hw_quest_board_url(['view' => 'mine']);
        $can_post = hw_calling_peer_posting_enabled() && $uid > 0 && $wallet && !empty($wallet['enabled']);

        $group_labels = [
            'all' => __('All', 'default'),
            'beta' => __('Beta Reading', 'default'),
            'art' => __('Cover & Art', 'default'),
            'edit' => __('Editing', 'default'),
            'proof' => __('Proofreading', 'default'),
            'map' => __('Maps & World', 'default'),
            'format' => __('Formatting', 'default'),
        ];
        $counts = array_fill_keys(array_keys($group_labels), 0);
        $open_rows = [];
        foreach ($catalog as $count_row) {
            $ck = (string) ($count_row['key'] ?? '');
            if ($ck !== '' && isset($progress_keys[$ck])) {
                continue;
            }
            $is_off = !empty($count_row['official']) || (string) ($count_row['source'] ?? '') === 'platform';
            if ($is_off) {
                continue;
            }
            $open_rows[] = $count_row;
            $counts['all']++;
            $spec = function_exists('hw_qb_type_emblem_spec') ? hw_qb_type_emblem_spec($count_row) : ['group' => 'beta'];
            $grp = (string) ($spec['group'] ?? 'beta');
            if (isset($counts[$grp])) {
                $counts[$grp]++;
            }
        }
        // If no peer jobs exist yet, show official tasks in the main list so the board is never empty.
        $showing_official_fallback = false;
        if ($open_rows === []) {
            $showing_official_fallback = true;
            foreach ($catalog as $count_row) {
                $ck = (string) ($count_row['key'] ?? '');
                if ($ck !== '' && isset($progress_keys[$ck])) {
                    continue;
                }
                $open_rows[] = $count_row;
                $counts['all']++;
            }
        }
        $active_count = count($in_progress);
        ?>
        <div class="lib-top">
            <h1 class="lib-h1" id="hw-qb-stage-title"><?php echo esc_html__('Jobs Board', 'default'); ?></h1>
            <div class="lib-top-r">
                <?php if ($uid > 0) : ?>
                    <a class="cbtn" href="<?php echo esc_url($mine_url); ?>"><?php echo esc_html($active_count > 0 ? sprintf(__('My Jobs (%d)', 'default'), $active_count) : __('My Jobs', 'default')); ?></a>
                <?php else : ?>
                    <a class="cbtn" href="<?php echo esc_url(wp_login_url(hw_quest_board_url())); ?>"><?php echo esc_html__('Sign in', 'default'); ?></a>
                <?php endif; ?>
                <?php if ($can_post) : ?>
                    <a class="cbtn pri" href="<?php echo esc_url($post_url); ?>"><?php echo hw_quest_board_icon('plus', 'hw-qb__icon'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html__('Post a job', 'default'); ?></a>
                <?php elseif ($uid <= 0 && hw_calling_peer_posting_enabled()) : ?>
                    <a class="cbtn pri" href="<?php echo esc_url(wp_login_url($post_url)); ?>"><?php echo hw_quest_board_icon('plus', 'hw-qb__icon'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html__('Post a job', 'default'); ?></a>
                <?php else : ?>
                    <button type="button" class="cbtn pri" disabled><?php echo esc_html__('Post a job', 'default'); ?></button>
                <?php endif; ?>
            </div>
        </div>

        <section class="jb-cmd" aria-label="<?php echo esc_attr__('Filter jobs', 'default'); ?>">
            <div class="jb-cmd__cats" role="tablist" aria-label="<?php echo esc_attr__('Job category', 'default'); ?>">
                <?php foreach ($group_labels as $gkey => $glabel) :
                    $on = $gkey === 'all';
                    ?>
                    <button type="button" role="tab" class="jb-cp<?php echo $on ? ' on is-active' : ''; ?>" data-hw-qb-filter="<?php echo esc_attr($gkey); ?>" aria-selected="<?php echo $on ? 'true' : 'false'; ?>">
                        <span><?php echo esc_html($glabel); ?></span>
                        <b><?php echo esc_html((string) (int) $counts[$gkey]); ?></b>
                    </button>
                <?php endforeach; ?>
            </div>
            <div class="jb-cmd__right">
                <label class="jb-cmd__search">
                    <?php echo hw_quest_board_icon('search', 'hw-qb__icon'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <input type="search" id="hw-qb-search" placeholder="<?php echo esc_attr__('Search briefs…', 'default'); ?>" aria-label="<?php echo esc_attr__('Search jobs', 'default'); ?>" data-hw-qb-search autocomplete="off" />
                </label>
                <button type="button" class="jb-cp" data-hw-qb-sample-toggle aria-pressed="false"><?php echo esc_html__('Sample only', 'default'); ?></button>
                <label class="jb-cmd__sort">
                    <select data-hw-qb-sort aria-label="<?php echo esc_attr__('Sort jobs', 'default'); ?>">
                        <option value="newest" selected><?php echo esc_html__('Newest', 'default'); ?></option>
                        <option value="reward_high"><?php echo esc_html__('Highest payout', 'default'); ?></option>
                        <option value="oldest"><?php echo esc_html__('Oldest', 'default'); ?></option>
                        <option value="reward_low"><?php echo esc_html__('Lowest payout', 'default'); ?></option>
                        <option value="rep_high"><?php echo esc_html__('Reputation', 'default'); ?></option>
                    </select>
                </label>
            </div>
        </section>

        <section class="jb-strips" data-hw-qb-grid aria-label="<?php echo esc_attr__('Open jobs', 'default'); ?>">
            <?php hw_quest_board_render_open_list($open_rows, $maps, $taxonomies); ?>
        </section>

        <?php if (count($open_rows) > 10) : ?>
            <div class="jb-more"><button type="button" class="cbtn" data-hw-qb-more><?php echo esc_html(sprintf(
                /* translators: hidden job count */
                __('Show %d more', 'default'),
                count($open_rows) - 10
            )); ?></button></div>
        <?php endif; ?>

        <div class="hw-qb__vessel hw-qb__vessel--filter" data-hw-qb-empty hidden>
            <p><?php echo esc_html__('No jobs match these filters.', 'default'); ?></p>
        </div>

        <?php if (!$showing_official_fallback && function_exists('hw_quest_board_render_official_strip')) : ?>
            <?php echo hw_quest_board_render_official_strip($catalog, $maps); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        <?php endif; ?>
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
        $shell = 'hw-qb md md-jobs hw-qb--' . $route['view'];
        echo '<div class="' . esc_attr($shell) . '" data-hw-qb data-view="' . esc_attr($route['view']) . '">';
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
