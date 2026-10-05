<?php
/**
 * Weekly Prompt — front-end shortcodes + enqueue.
 */
if (!defined('ABSPATH')) {
    exit;
}

function hw_arena_enqueue_assets() {
    $dir = get_stylesheet_directory();
    $uri = get_stylesheet_directory_uri();
    $css = $dir . '/CSS/HearthWriteArena.css';
    $js = $dir . '/JS/HearthWriteArena.js';
    $ver_css = is_readable($css) ? (string) filemtime($css) : '1';
    $ver_js = is_readable($js) ? (string) filemtime($js) : '1';
    if (is_readable($css)) {
        $deps = ['kchw-hw-frontend-tokens'];
        if (!wp_style_is('kchw-hw-frontend-tokens', 'registered') && !wp_style_is('kchw-hw-frontend-tokens', 'enqueued')) {
            $fe = $dir . '/CSS/HearthWriteFrontendTokens.css';
            if (is_readable($fe)) {
                wp_enqueue_style(
                    'kchw-hw-frontend-tokens',
                    $uri . '/CSS/HearthWriteFrontendTokens.css',
                    [],
                    (string) filemtime($fe)
                );
            } else {
                $deps = [];
            }
        }
        wp_enqueue_style('hw-arena', $uri . '/CSS/HearthWriteArena.css', $deps, $ver_css);
    }
    if (is_readable($js)) {
        wp_enqueue_script('hw-arena', $uri . '/JS/HearthWriteArena.js', [], $ver_js, true);
        wp_localize_script('hw-arena', 'HearthwriteArena', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_arena_nonce'),
            'baseUrl' => hw_arena_url(),
            'loginUrl' => wp_login_url(hw_arena_url()),
            'isLoggedIn' => is_user_logged_in() ? 1 : 0,
            'i18n' => [
                'saved' => __('Draft saved', 'default'),
                'saving' => __('Saving…', 'default'),
                'submitted' => __('Submitted to Weekly Prompt', 'default'),
                'voteError' => __('Could not record vote', 'default'),
                'loginRequired' => __('Log in to write or vote', 'default'),
                'reportPrompt' => __('Why are you reporting this entry?', 'default'),
                'reported' => __('Reported', 'default'),
                'wordRange' => __('Word count must be between %1$d and %2$d.', 'default'),
                'navError' => __('Could not load that section. Try again.', 'default'),
            ],
        ]);
    }
    $social_js = $dir . '/JS/HearthWriteSocial.js';
    if (is_user_logged_in() && is_readable($social_js)) {
        wp_enqueue_script('hearthwrite-social', $uri . '/JS/HearthWriteSocial.js', [], (string) filemtime($social_js), true);
    }

    // Always load community CSS so soft-nav into an entry can render comments chrome.
    $community_css = $dir . '/CSS/HearthWriteCommunity.css';
    if (is_readable($community_css) && !wp_style_is('hw-community', 'enqueued')) {
        wp_enqueue_style(
            'hw-community',
            $uri . '/CSS/HearthWriteCommunity.css',
            ['hw-arena'],
            (string) filemtime($community_css)
        );
    }
}

/**
 * Render the active Weekly Prompt body for a view (no chrome / tabs).
 *
 * @param string               $view hub|write|archive|entry|leaderboard
 * @param array<string,mixed>  $args Optional: sort, page, prompt_id, entry_id
 */
function hw_arena_render_view_body($view, $args = []) {
    $view = sanitize_key((string) $view);
    if (!in_array($view, ['hub', 'write', 'archive', 'entry', 'leaderboard'], true)) {
        $view = 'hub';
    }
    $args = is_array($args) ? $args : [];

    $prompt = hw_arena_get_active_prompt();
    $prompt_id = $prompt ? (int) $prompt->ID : 0;
    $meta = $prompt_id ? hw_arena_get_prompt_meta($prompt_id) : [];
    $uid = get_current_user_id();
    $mine = ($prompt_id && $uid) ? hw_arena_get_user_submission($prompt_id, $uid) : null;
    $progress = $uid ? hw_arena_user_progress_summary($uid) : null;

    $entry_id = isset($args['entry_id']) ? absint($args['entry_id']) : 0;
    if ($entry_id <= 0 && isset($_GET['hw_arena_entry'])) {
        $entry_id = absint($_GET['hw_arena_entry']);
    }

    if ($view === 'entry') {
        return hw_arena_render_entry_panel($entry_id);
    }
    if ($view === 'write') {
        return hw_arena_render_write_panel($prompt, $meta, $mine);
    }
    if ($view === 'leaderboard') {
        return hw_arena_render_leaderboard_view($prompt, $meta, $progress);
    }
    if ($view === 'archive') {
        return hw_arena_render_archive_panel($args);
    }
    return hw_arena_render_hub_panel($prompt, $meta, $mine, $progress, $args);
}

/**
 * @param array<string,mixed> $sub
 */
function hw_arena_render_submission_card($sub, $prompt_meta = []) {
    $uid = (int) ($sub['user_id'] ?? 0);
    $user = get_userdata($uid);
    $sid = (int) ($sub['id'] ?? 0);
    $me = get_current_user_id();
    $voted = $me > 0 && hw_arena_user_voted($sid, $me);
    $can_vote = $me > 0
        && $me !== $uid
        && (($prompt_meta['status'] ?? '') === 'active')
        && !empty($prompt_meta['voting_enabled']);
    $name = $user ? $user->display_name : __('Writer', 'default');
    $title = (string) ($sub['title'] ?: __('Untitled', 'default'));
    $opening = function_exists('hw_arena_opening_line')
        ? hw_arena_opening_line((string) ($sub['content'] ?? ''))
        : wp_trim_words(wp_strip_all_tags((string) ($sub['content'] ?? '')), 28);
    $entry_url = hw_arena_entry_url($sid);
    $votes = (int) ($sub['vote_count'] ?? 0);
    $words = (int) ($sub['word_count'] ?? 0);
    ob_start();
    ?>
    <article class="hw-arena-card hw-arena-card--letter" data-submission-id="<?php echo esc_attr((string) $sid); ?>">
        <?php if (!empty($sub['featured'])): ?>
            <span class="hw-arena-card__badge"><?php esc_html_e('Featured', 'default'); ?></span>
        <?php endif; ?>
        <?php if ($opening !== ''): ?>
            <p class="hw-arena-card__opening">
                <a href="<?php echo esc_url($entry_url); ?>">
                    <span class="hw-arena-card__opening-mark" aria-hidden="true">“</span><?php echo esc_html($opening); ?><span class="hw-arena-card__opening-mark" aria-hidden="true">”</span>
                </a>
            </p>
        <?php else: ?>
            <h3 class="hw-arena-card__title">
                <a href="<?php echo esc_url($entry_url); ?>"><?php echo esc_html($title); ?></a>
            </h3>
        <?php endif; ?>
        <footer class="hw-arena-card__foot">
            <div class="hw-arena-card__actions">
                <?php if ($can_vote): ?>
                    <button type="button" class="hw-arena-btn hw-arena-btn--vote<?php echo $voted ? ' is-active' : ''; ?>"
                            data-hw-arena-vote="<?php echo esc_attr((string) $sid); ?>">
                        <?php echo $voted ? esc_html__('Voted', 'default') : esc_html__('Vote', 'default'); ?>
                    </button>
                <?php elseif (!$me): ?>
                    <a class="hw-arena-btn hw-arena-btn--ghost hw-arena-btn--vote-login" href="<?php echo esc_url(wp_login_url(hw_arena_url())); ?>"><?php esc_html_e('Log in to vote', 'default'); ?></a>
                <?php endif; ?>
                <a class="hw-arena-card__read" href="<?php echo esc_url($entry_url); ?>"><?php esc_html_e('Read', 'default'); ?></a>
            </div>
            <div class="hw-arena-card__identity">
                <a class="hw-arena-card__title" href="<?php echo esc_url($entry_url); ?>"><?php echo esc_html($title); ?></a>
                <span class="hw-arena-card__by"><?php echo esc_html(sprintf(__('by %s', 'default'), $name)); ?></span>
            </div>
            <span class="hw-arena-card__meta hw-arena-card__votes" data-hw-arena-vote-count>
                <?php echo esc_html(sprintf(_n('%d vote', '%d votes', $votes, 'default'), $votes)); ?>
            </span>
            <span class="hw-arena-card__meta"><?php echo esc_html(sprintf(_n('%d word', '%d words', $words, 'default'), $words)); ?></span>
        </footer>
    </article>
    <?php
    return (string) ob_get_clean();
}

/**
 * Hourglass phase for the Weekly Prompt header ornament.
 *
 * @return string 'mid' or 'last'
 */
function hw_arena_hourglass_phase() {
    if (!function_exists('hw_arena_get_active_prompt') || !function_exists('hw_arena_get_prompt_meta')) {
        return 'last';
    }
    $prompt = hw_arena_get_active_prompt();
    if (!$prompt instanceof WP_Post) {
        return 'last';
    }
    $meta = hw_arena_get_prompt_meta((int) $prompt->ID);
    $ends = (string) ($meta['ends_at'] ?? '');
    $ts = $ends !== '' ? strtotime($ends) : false;
    if (!$ts) {
        return 'mid';
    }
    $now = (int) current_time('timestamp');
    if ($ts <= $now) {
        return 'last';
    }
    return (($ts - $now) <= DAY_IN_SECONDS) ? 'last' : 'mid';
}

/**
 * Constructed walnut/brass hourglass for the site header (Weekly Prompt pages).
 *
 * @param string $phase mid|last
 */
function hw_arena_render_header_hourglass($phase = '', $variant = 'hero') {
    $phase = $phase === 'last' || $phase === 'mid' ? $phase : hw_arena_hourglass_phase();
    $is_last = $phase === 'last';
    $variant = $variant === 'invite' ? 'invite' : 'hero';
    $id = $variant === 'invite' ? 'inv' : 'hero';
    ob_start();
    ?>
    <div class="hw-arena-hourglass hw-arena-hourglass--<?php echo esc_attr($phase); ?> hw-arena-hourglass--<?php echo esc_attr($variant); ?>" aria-hidden="true">
        <svg class="hw-arena-hourglass__svg" viewBox="0 0 320 480" xmlns="http://www.w3.org/2000/svg" focusable="false">
            <defs>
                <linearGradient id="hw-arena-hg-<?php echo esc_attr($id); ?>-wood" x1="0.2" y1="0" x2="0.85" y2="1">
                    <stop offset="0%" stop-color="#a07050" />
                    <stop offset="50%" stop-color="#5a3424" />
                    <stop offset="100%" stop-color="#1c100c" />
                </linearGradient>
                <linearGradient id="hw-arena-hg-<?php echo esc_attr($id); ?>-edge" x1="0" y1="0" x2="1" y2="0.12">
                    <stop offset="0%" stop-color="#3a2218" />
                    <stop offset="100%" stop-color="#120a08" />
                </linearGradient>
                <linearGradient id="hw-arena-hg-<?php echo esc_attr($id); ?>-brass" x1="0.15" y1="0" x2="0.9" y2="1">
                    <stop offset="0%" stop-color="#f0d4a0" />
                    <stop offset="42%" stop-color="#c45a22" />
                    <stop offset="100%" stop-color="#6a2814" />
                </linearGradient>
                <linearGradient id="hw-arena-hg-<?php echo esc_attr($id); ?>-glass" x1="0.2" y1="0" x2="0.85" y2="1">
                    <stop offset="0%" stop-color="rgba(252,250,247,0.62)" />
                    <stop offset="48%" stop-color="rgba(214,196,172,0.2)" />
                    <stop offset="100%" stop-color="rgba(72,48,32,0.16)" />
                </linearGradient>
                <linearGradient id="hw-arena-hg-<?php echo esc_attr($id); ?>-sand" x1="0.35" y1="0" x2="0.7" y2="1">
                    <stop offset="0%" stop-color="#f6e2c4" />
                    <stop offset="100%" stop-color="#b85c3a" />
                </linearGradient>
                <clipPath id="hw-arena-hg-<?php echo esc_attr($id); ?>-up">
                    <path d="M102 86 C102 86 218 86 218 86 C236 96 240 124 222 162 C204 200 176 220 160 226 C144 220 116 200 98 162 C80 124 84 96 102 86 Z" />
                </clipPath>
                <clipPath id="hw-arena-hg-<?php echo esc_attr($id); ?>-lo">
                    <path d="M160 254 C176 260 204 280 222 318 C240 356 236 384 218 394 H102 C84 384 80 356 98 318 C116 280 144 260 160 254 Z" />
                </clipPath>
            </defs>
            <ellipse cx="160" cy="446" rx="124" ry="16" fill="rgba(33,27,22,0.2)" />
            <path d="M48 404 H250 L274 384 H72 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-wood)" />
            <path d="M250 404 L274 384 V406 L250 426 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-edge)" />
            <rect x="48" y="404" width="202" height="22" fill="#3a2218" />
            <path d="M68 404 H88 L92 72 H72 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-brass)" />
            <path d="M88 404 L98 386 L102 60 L92 72 Z" fill="#6a2814" />
            <path d="M232 404 H252 L248 72 H228 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-brass)" />
            <path d="M252 404 L266 386 L262 58 L248 72 Z" fill="#6a2814" />
            <path d="M96 84 C96 84 224 84 224 84 C246 96 250 128 228 170 C208 210 176 232 160 240 C144 232 112 210 92 170 C70 128 74 96 96 84 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-glass)" />
            <path d="M160 240 C176 248 208 268 228 310 C250 352 246 384 224 396 H96 C74 384 70 352 92 310 C112 268 144 248 160 240 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-glass)" />
            <path d="M96 84 C74 96 70 128 92 170 C100 186 112 200 124 210 C108 168 112 120 128 96 C148 88 96 84 96 84 Z" fill="rgba(33,27,22,0.12)" />
            <path d="M218 86 C232 110 236 148 222 186 C214 208 200 220 188 228 C210 190 220 140 214 104 C208 90 218 86 218 86 Z" fill="rgba(252,250,247,0.28)" />
            <g clip-path="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-up)">
                <?php if ($is_last) : ?>
                    <path d="M136 208 L184 208 L172 224 L148 224 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-sand)" />
                <?php else : ?>
                    <path d="M88 148 L232 148 L218 196 L102 196 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-sand)" />
                    <path d="M102 196 L218 196 L176 224 L144 224 Z" fill="#c45a22" />
                <?php endif; ?>
            </g>
            <rect class="hw-arena-hourglass__thread" x="157" y="222" width="6" height="40" rx="2" fill="#c45a22" />
            <g clip-path="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-lo)">
                <?php if ($is_last) : ?>
                    <path d="M92 300 L228 300 L232 392 L88 392 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-sand)" />
                    <path d="M120 278 L200 278 L216 300 L104 300 Z" fill="#d48a58" />
                <?php else : ?>
                    <path d="M108 352 L212 352 L228 392 L92 392 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-sand)" />
                    <path d="M128 336 L192 336 L208 352 L112 352 Z" fill="#d48a58" />
                <?php endif; ?>
            </g>
            <ellipse cx="160" cy="240" rx="14" ry="8" fill="none" stroke="#c45a22" stroke-width="3" />
            <path d="M56 72 H248 L268 54 H76 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-wood)" />
            <path d="M248 72 L268 54 V74 L248 92 Z" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-edge)" />
            <rect x="56" y="72" width="192" height="16" fill="#4a2c1c" />
            <rect x="64" y="58" width="176" height="10" rx="1" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-brass)" />
            <rect x="64" y="414" width="176" height="8" rx="1" fill="url(#hw-arena-hg-<?php echo esc_attr($id); ?>-brass)" />
        </svg>
    </div>
    <?php
    return (string) ob_get_clean();
}

function hw_arena_shortcode($atts = []) {
    hw_arena_enqueue_assets();
    $atts = shortcode_atts([
        'view' => '', // active|write|archive|auto
    ], (array) $atts, 'hearthwrite_writing_arena');

    $view = sanitize_key((string) ($atts['view'] ?: ($_GET['hw_arena_view'] ?? 'hub')));
    if (!in_array($view, ['hub', 'write', 'archive', 'entry', 'leaderboard'], true)) {
        $view = 'hub';
    }

    $lb_url = add_query_arg('hw_arena_view', 'leaderboard', hw_arena_url());
    $write_url = add_query_arg('hw_arena_view', 'write', hw_arena_url());
    $archive_url = add_query_arg('hw_arena_view', 'archive', hw_arena_url());
    $hub_url = hw_arena_url();
    // Phone Write header names the live prompt instead of the product (CSS shows it <=720 on Write only).
    $hero_prompt = hw_arena_get_active_prompt();
    $hero_prompt_meta = $hero_prompt ? hw_arena_get_prompt_meta((int) $hero_prompt->ID) : [];
    $hero_prompt_title = ($hero_prompt && ($hero_prompt_meta['status'] ?? '') === 'active') ? (string) get_the_title($hero_prompt) : '';
    $body = hw_arena_render_view_body($view, [
        'sort' => isset($_GET['hw_arena_sort']) ? sanitize_key(wp_unslash((string) $_GET['hw_arena_sort'])) : '',
        'page' => isset($_GET['hw_arena_page']) ? absint($_GET['hw_arena_page']) : 0,
        'prompt_id' => isset($_GET['hw_arena_prompt']) ? absint($_GET['hw_arena_prompt']) : 0,
        'entry_id' => isset($_GET['hw_arena_entry']) ? absint($_GET['hw_arena_entry']) : 0,
    ]);

    ob_start();
    ?>
        <div class="hw-arena" data-hw-arena data-view="<?php echo esc_attr($view); ?>">
        <header class="hw-arena__hero">
            <div class="hw-arena__chrome">
                <?php /* Batch J: product title on every view; on phone Write the live prompt's title replaces it (desktop unchanged). */ ?>
                <h1 class="hw-arena__title<?php echo $hero_prompt_title !== '' ? ' has-prompt-title' : ''; ?>"><span class="hw-arena__title-product"><?php esc_html_e('Weekly Prompt', 'default'); ?></span><?php if ($hero_prompt_title !== ''): ?><span class="hw-arena__title-prompt"><?php echo esc_html($hero_prompt_title); ?></span><?php endif; ?></h1>
                <p class="hw-arena__lede"><?php esc_html_e('Answer the week’s invitation. Vote on fellow writers. Earn Wanderer XP and Weekly Prompt badges.', 'default'); ?></p>
                <?php echo hw_arena_render_header_hourglass('', 'hero'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
            <nav class="hw-arena__tabs" aria-label="<?php esc_attr_e('Weekly Prompt sections', 'default'); ?>">
                <a class="hw-arena__tab<?php echo $view === 'hub' ? ' is-active' : ''; ?>" href="<?php echo esc_url($hub_url); ?>" data-hw-arena-nav data-hw-arena-view="hub"<?php echo $view === 'hub' ? ' aria-current="page"' : ''; ?>><?php esc_html_e('Hub', 'default'); ?></a>
                <a class="hw-arena__tab<?php echo $view === 'write' ? ' is-active' : ''; ?>" href="<?php echo esc_url($write_url); ?>" data-hw-arena-nav data-hw-arena-view="write"<?php echo $view === 'write' ? ' aria-current="page"' : ''; ?>><?php esc_html_e('Write', 'default'); ?></a>
                <a class="hw-arena__tab<?php echo $view === 'leaderboard' ? ' is-active' : ''; ?>" href="<?php echo esc_url($lb_url); ?>" data-hw-arena-nav data-hw-arena-view="leaderboard"<?php echo $view === 'leaderboard' ? ' aria-current="page"' : ''; ?>><?php esc_html_e('Leaderboard', 'default'); ?></a>
                <a class="hw-arena__tab<?php echo $view === 'archive' ? ' is-active' : ''; ?>" href="<?php echo esc_url($archive_url); ?>" data-hw-arena-nav data-hw-arena-view="archive"<?php echo $view === 'archive' ? ' aria-current="page"' : ''; ?>><?php esc_html_e('Archive', 'default'); ?></a>
            </nav>
        </header>

        <div class="hw-arena__panel" data-hw-arena-panel aria-live="polite" tabindex="-1">
            <?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
}
add_shortcode('hearthwrite_writing_arena', 'hw_arena_shortcode');
add_shortcode('hearthwrite_weekly_prompt', 'hw_arena_shortcode');

/**
 * @param string $ends_at MySQL datetime or empty.
 */
function hw_arena_ends_in_label($ends_at) {
    $ends_at = (string) $ends_at;
    if ($ends_at === '') {
        return '';
    }
    $ts = strtotime($ends_at);
    if (!$ts) {
        return '';
    }
    $now = current_time('timestamp');
    if ($ts <= $now) {
        return __('Ended', 'default');
    }
    return sprintf(
        /* translators: %s: relative time */
        __('Ends in %s', 'default'),
        human_time_diff($now, $ts)
    );
}

/**
 * @param string $starts_at
 * @param WP_Post|null $prompt
 */
function hw_arena_week_of_label($starts_at, $prompt = null) {
    $ts = $starts_at !== '' ? strtotime($starts_at) : false;
    if (!$ts && $prompt instanceof WP_Post) {
        $ts = strtotime((string) $prompt->post_date);
    }
    if (!$ts) {
        $ts = current_time('timestamp');
    }
    return sprintf(
        /* translators: %s: month day */
        __('Week of %s', 'default'),
        date_i18n('M j', $ts)
    );
}

function hw_arena_icon($name) {
    if (function_exists('hw_icon')) {
        return hw_icon($name, 'hw-arena__icon');
    }
    return '';
}

/**
 * Compact logged-in progress strip for hub sidebar (not a full panel).
 *
 * @param array<string,mixed>|null $progress
 */
function hw_arena_render_you_strip($progress, $write_url = '') {
    if (!is_user_logged_in() || !is_array($progress)) {
        return '';
    }
    $streak = (int) ($progress['streak_current'] ?? 0);
    $published = (int) ($progress['prompts_published'] ?? 0);
    $votes_recv = (int) ($progress['votes_received'] ?? 0);
    $profile_url = function_exists('hw_profile_url_for_user')
        ? hw_profile_url_for_user(get_current_user_id())
        : '';
    ob_start();
    ?>
    <section class="hw-arena-panel hw-arena-you" aria-label="<?php esc_attr_e('Your week', 'default'); ?>">
        <div class="hw-arena-panel__head hw-arena-you__head">
            <h2 class="hw-arena-panel__title"><?php esc_html_e('Your week', 'default'); ?></h2>
            <?php if ($write_url !== '' && $published <= 0): ?>
                <a class="hw-arena-you__link" href="<?php echo esc_url($write_url); ?>" data-hw-arena-nav data-hw-arena-view="write"><?php esc_html_e('Write first response', 'default'); ?></a>
            <?php elseif ($profile_url !== ''): ?>
                <a class="hw-arena-you__link" href="<?php echo esc_url($profile_url); ?>"><?php esc_html_e('Profile', 'default'); ?></a>
            <?php endif; ?>
        </div>
        <dl class="hw-arena-you__stats">
            <div class="hw-arena-you__stat">
                <dd>
                    <?php if ($streak > 0): ?>
                        <span class="hw-arena-you__flame" aria-hidden="true"><?php echo hw_arena_icon('fire'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <?php endif; ?>
                    <?php echo esc_html((string) $streak); ?>
                </dd>
                <dt><?php esc_html_e('Streak', 'default'); ?></dt>
            </div>
            <div class="hw-arena-you__stat">
                <dd><?php echo esc_html((string) $published); ?></dd>
                <dt><?php esc_html_e('Responses', 'default'); ?></dt>
            </div>
            <div class="hw-arena-you__stat">
                <dd><?php echo esc_html((string) $votes_recv); ?></dd>
                <dt><?php esc_html_e('Votes', 'default'); ?></dt>
            </div>
        </dl>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * @param list<array<string,mixed>> $rows
 */
function hw_arena_render_leaderboard_list($rows, $mode = 'week') {
    $mode = $mode === 'alltime' ? 'alltime' : 'week';
    if (!$rows) {
        return '';
    }
    ob_start();
    ?>
    <ol class="hw-arena-lb">
        <?php foreach ($rows as $row): ?>
            <li>
                <span class="hw-arena-lb__rank">#<?php echo esc_html((string) (int) ($row['rank'] ?? 0)); ?></span>
                <?php if ($mode === 'alltime'): ?>
                    <?php
                    $profile = (string) ($row['profile_url'] ?? '');
                    $name = (string) ($row['display_name'] ?? '');
                    ?>
                    <?php if ($profile !== ''): ?>
                        <a class="hw-arena-lb__title" href="<?php echo esc_url($profile); ?>"><?php echo esc_html($name); ?></a>
                    <?php else: ?>
                        <span class="hw-arena-lb__title"><?php echo esc_html($name); ?></span>
                    <?php endif; ?>
                    <span class="hw-arena-lb__by">
                        <?php
                        echo esc_html(sprintf(
                            _n('%d response', '%d responses', (int) ($row['responses'] ?? 0), 'default'),
                            (int) ($row['responses'] ?? 0)
                        ));
                        ?>
                    </span>
                <?php else: ?>
                    <a class="hw-arena-lb__title" href="<?php echo esc_url(hw_arena_entry_url((int) ($row['submission_id'] ?? 0))); ?>"><?php echo esc_html((string) ($row['title'] ?? '')); ?></a>
                    <span class="hw-arena-lb__by"><?php echo esc_html((string) ($row['display_name'] ?? '')); ?></span>
                <?php endif; ?>
                <span class="hw-arena-lb__votes"><?php echo esc_html((string) (int) ($row['vote_count'] ?? 0)); ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php
    return (string) ob_get_clean();
}

/**
 * Compact hub sidebar preview (top 5 + link to full Leaderboard tab).
 *
 * @param list<array<string,mixed>> $rows_week
 * @param list<array<string,mixed>> $rows_alltime
 * @param array<string,mixed> $meta
 */
function hw_arena_render_leaderboard_panel($prompt, $meta, $rows_week, $rows_alltime) {
    unset($rows_alltime);
    $prompt_id = $prompt ? (int) $prompt->ID : 0;
    $week_enabled = $prompt && !empty($meta['leaderboard_enabled']);
    $lb_url = add_query_arg('hw_arena_view', 'leaderboard', hw_arena_url());
    $preview_week = array_slice($rows_week, 0, 5);
    ob_start();
    ?>
    <section class="hw-arena-panel hw-arena-lb-card"
             data-hw-arena-leaderboard
             data-prompt-id="<?php echo esc_attr((string) $prompt_id); ?>">
        <div class="hw-arena-panel__head hw-arena-lb-card__head">
            <h2 class="hw-arena-panel__title"><?php esc_html_e('Leaderboard', 'default'); ?></h2>
            <a class="hw-arena-you__link" href="<?php echo esc_url($lb_url); ?>"><?php esc_html_e('Full board', 'default'); ?></a>
        </div>
        <div data-hw-arena-lb-pane="week" class="hw-arena-lb-pane is-active">
            <div data-hw-arena-lb-body>
                <?php if (!$week_enabled): ?>
                    <div class="hw-arena-empty-state hw-arena-empty-state--compact">
                        <p><?php esc_html_e('Leaderboard is off for this week.', 'default'); ?></p>
                    </div>
                <?php elseif (!$preview_week): ?>
                    <div class="hw-arena-empty-state hw-arena-empty-state--compact">
                        <span class="hw-arena-empty-state__icon hw-arena-empty-state__icon--gold" aria-hidden="true"><?php echo hw_arena_icon('trophy'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <p><?php esc_html_e('Votes will fill this board.', 'default'); ?></p>
                    </div>
                <?php else: ?>
                    <?php echo hw_arena_render_leaderboard_list($preview_week, 'week'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php endif; ?>
            </div>
        </div>
        <a class="hw-arena-btn hw-arena-btn--ghost hw-arena-btn--wide" href="<?php echo esc_url($lb_url); ?>" data-hw-arena-nav data-hw-arena-view="leaderboard"><?php esc_html_e('Open leaderboard', 'default'); ?></a>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * Full Leaderboard tab — This week + All time.
 *
 * @param WP_Post|null $prompt
 * @param array<string,mixed> $meta
 * @param array<string,mixed>|null $progress
 */
function hw_arena_render_leaderboard_view($prompt, $meta, $progress = null) {
    $prompt_id = $prompt ? (int) $prompt->ID : 0;
    $week_enabled = $prompt && !empty($meta['leaderboard_enabled']);
    $rows_week = ($prompt_id && $week_enabled) ? hw_arena_build_leaderboard($prompt_id, 25) : [];
    $rows_alltime = hw_arena_build_alltime_leaderboard(25);
    $write_url = add_query_arg('hw_arena_view', 'write', hw_arena_url());
    $ends_label = $prompt ? hw_arena_ends_in_label((string) ($meta['ends_at'] ?? '')) : '';
    $week_label = $prompt ? hw_arena_week_of_label((string) ($meta['starts_at'] ?? ''), $prompt) : '';
    $scope = (isset($_GET['hw_arena_lb']) && (string) $_GET['hw_arena_lb'] === 'alltime') ? 'alltime' : 'week';
    $podium = ($scope === 'week') ? array_slice($rows_week, 0, 3) : [];

    ob_start();
    ?>
    <div class="hw-arena__layout hw-arena__layout--lb">
        <div class="hw-arena__main">
            <section class="hw-arena-panel hw-arena-lb-hero">
                <p class="hw-arena-lb-hero__kicker"><?php esc_html_e('Weekly Prompt standings', 'default'); ?></p>
                <h2 class="hw-arena-lb-hero__title"><?php esc_html_e('Leaderboard', 'default'); ?></h2>
                <p class="hw-arena-lb-hero__lede">
                    <?php esc_html_e('This week ranks published responses by votes. All time ranks writers by total votes received across every prompt.', 'default'); ?>
                </p>
                <?php if ($prompt): ?>
                    <p class="hw-arena-lb-hero__meta">
                        <span><?php echo esc_html(get_the_title($prompt)); ?></span>
                        <?php if ($week_label !== ''): ?>
                            <span aria-hidden="true">·</span>
                            <span><?php echo esc_html($week_label); ?></span>
                        <?php endif; ?>
                        <?php if ($ends_label !== ''): ?>
                            <span aria-hidden="true">·</span>
                            <span><?php echo esc_html($ends_label); ?></span>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </section>

            <?php if ($podium): ?>
                <section class="hw-arena-panel hw-arena-podium" aria-label="<?php esc_attr_e('Top three this week', 'default'); ?>">
                    <h3 class="hw-arena-panel__title"><?php esc_html_e('Podium', 'default'); ?></h3>
                    <ol class="hw-arena-podium__list">
                        <?php foreach ($podium as $i => $row):
                            $place = (int) ($row['rank'] ?? ($i + 1));
                            ?>
                            <li class="hw-arena-podium__item hw-arena-podium__item--<?php echo esc_attr((string) $place); ?>">
                                <span class="hw-arena-podium__place">#<?php echo esc_html((string) $place); ?></span>
                                <a class="hw-arena-podium__title" href="<?php echo esc_url(hw_arena_entry_url((int) ($row['submission_id'] ?? 0))); ?>">
                                    <?php echo esc_html((string) ($row['title'] ?? __('Untitled', 'default'))); ?>
                                </a>
                                <span class="hw-arena-podium__by"><?php echo esc_html((string) ($row['display_name'] ?? '')); ?></span>
                                <span class="hw-arena-podium__votes">
                                    <?php echo esc_html(sprintf(_n('%d vote', '%d votes', (int) ($row['vote_count'] ?? 0), 'default'), (int) ($row['vote_count'] ?? 0))); ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            <?php endif; ?>

            <section class="hw-arena-panel hw-arena-lb-page"
                     data-hw-arena-leaderboard
                     data-prompt-id="<?php echo esc_attr((string) $prompt_id); ?>"
                     data-hw-arena-lb-default="<?php echo esc_attr($scope); ?>">
                <div class="hw-arena-panel__head hw-arena-lb-card__head">
                    <h2 class="hw-arena-panel__title"><?php esc_html_e('Rankings', 'default'); ?></h2>
                    <div class="hw-arena-lb-tabs" role="tablist" aria-label="<?php esc_attr_e('Leaderboard range', 'default'); ?>">
                        <button type="button"
                                class="hw-arena-lb-tabs__btn<?php echo $scope === 'week' ? ' is-active' : ''; ?>"
                                role="tab"
                                aria-selected="<?php echo $scope === 'week' ? 'true' : 'false'; ?>"
                                data-hw-arena-lb-tab="week"><?php esc_html_e('This week', 'default'); ?></button>
                        <button type="button"
                                class="hw-arena-lb-tabs__btn<?php echo $scope === 'alltime' ? ' is-active' : ''; ?>"
                                role="tab"
                                aria-selected="<?php echo $scope === 'alltime' ? 'true' : 'false'; ?>"
                                data-hw-arena-lb-tab="alltime"><?php esc_html_e('All time', 'default'); ?></button>
                    </div>
                </div>

                <div class="hw-arena-lb-pane<?php echo $scope === 'week' ? ' is-active' : ''; ?>"
                     data-hw-arena-lb-pane="week"
                     role="tabpanel"
                     <?php echo $scope !== 'week' ? 'hidden' : ''; ?>>
                    <div data-hw-arena-lb-body>
                        <?php if (!$week_enabled): ?>
                            <div class="hw-arena-empty-state">
                                <span class="hw-arena-empty-state__icon hw-arena-empty-state__icon--gold" aria-hidden="true"><?php echo hw_arena_icon('trophy'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <p><?php esc_html_e('Leaderboard is off for this week’s prompt.', 'default'); ?></p>
                            </div>
                        <?php elseif (!$rows_week): ?>
                            <div class="hw-arena-empty-state">
                                <span class="hw-arena-empty-state__icon hw-arena-empty-state__icon--gold" aria-hidden="true"><?php echo hw_arena_icon('trophy'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <p><?php esc_html_e('No votes yet — publish a response or cast the first applause.', 'default'); ?></p>
                                <p class="hw-arena-empty-state__tip">
                                    <a href="<?php echo esc_url($write_url); ?>" data-hw-arena-nav data-hw-arena-view="write"><?php esc_html_e('Open the editor', 'default'); ?></a>
                                    ·
                                    <a href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Back to hub', 'default'); ?></a>
                                </p>
                            </div>
                        <?php else: ?>
                            <?php echo hw_arena_render_leaderboard_list($rows_week, 'week'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="hw-arena-lb-pane<?php echo $scope === 'alltime' ? ' is-active' : ''; ?>"
                     data-hw-arena-lb-pane="alltime"
                     role="tabpanel"
                     <?php echo $scope !== 'alltime' ? 'hidden' : ''; ?>>
                    <div data-hw-arena-lb-body>
                        <?php if (!$rows_alltime): ?>
                            <div class="hw-arena-empty-state">
                                <p><?php esc_html_e('All-time rankings appear once writers publish responses.', 'default'); ?></p>
                            </div>
                        <?php else: ?>
                            <?php echo hw_arena_render_leaderboard_list($rows_alltime, 'alltime'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        </div>

        <aside class="hw-arena__aside" aria-label="<?php esc_attr_e('Leaderboard sidebar', 'default'); ?>">
            <?php
            echo hw_arena_render_you_strip($progress, $write_url); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            ?>
            <section class="hw-arena-panel hw-arena-rules">
                <h2 class="hw-arena-panel__title"><?php esc_html_e('How rankings work', 'default'); ?></h2>
                <ul class="hw-arena-rules__list">
                    <li><?php esc_html_e('This week: published entries ordered by vote count.', 'default'); ?></li>
                    <li><?php esc_html_e('All time: writers ordered by total votes across every prompt.', 'default'); ?></li>
                    <li><?php esc_html_e('Self-votes are never counted.', 'default'); ?></li>
                    <li><?php esc_html_e('Ties break by earlier submission time.', 'default'); ?></li>
                </ul>
                <a class="hw-arena-btn hw-arena-btn--ghost hw-arena-btn--wide" href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Back to hub', 'default'); ?></a>
            </section>
        </aside>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * @param WP_Post|null $prompt
 * @param array<string,mixed> $meta
 * @param array<string,mixed>|null $mine
 * @param array<string,mixed>|null $progress
 * @param array<string,mixed> $opts Optional: sort, page
 */
function hw_arena_render_hub_panel($prompt, $meta, $mine, $progress, $opts = []) {
    $cfg = hw_arena_config();
    $write_url = add_query_arg('hw_arena_view', 'write', hw_arena_url());
    $archive_url = add_query_arg('hw_arena_view', 'archive', hw_arena_url());
    $past = hw_arena_list_archive_prompts(3);
    $opts = is_array($opts) ? $opts : [];
    $sort_raw = isset($opts['sort']) && (string) $opts['sort'] !== ''
        ? sanitize_key((string) $opts['sort'])
        : (isset($_GET['hw_arena_sort']) ? sanitize_key(wp_unslash((string) $_GET['hw_arena_sort'])) : 'votes');
    $sort = $sort_raw === 'recent' ? 'recent' : 'votes';
    $page = isset($opts['page']) && (int) $opts['page'] > 0
        ? max(1, (int) $opts['page'])
        : max(1, isset($_GET['hw_arena_page']) ? absint($_GET['hw_arena_page']) : 1);
    $per_page = 12;
    $subs_total = $prompt ? hw_arena_count_submissions((int) $prompt->ID) : 0;
    $subs = $prompt
        ? hw_arena_list_submissions((int) $prompt->ID, [
            'per_page' => $per_page,
            'page' => $page,
            'order' => $sort,
        ])
        : [];
    $pages = $subs_total > 0 ? (int) ceil($subs_total / $per_page) : 1;
    if ($page > $pages) {
        $page = $pages;
    }
    $lb_week = ($prompt && !empty($meta['leaderboard_enabled']))
        ? hw_arena_build_leaderboard((int) $prompt->ID, 8)
        : [];
    $ends_label = $prompt ? hw_arena_ends_in_label((string) ($meta['ends_at'] ?? '')) : '';
    $week_label = $prompt ? hw_arena_week_of_label((string) ($meta['starts_at'] ?? ''), $prompt) : '';
    $theme = trim((string) ($meta['theme'] ?? ''));
    if ($theme === '') {
        $theme = __('Ember Correspondence', 'default');
    }

    $primary_label = __('Write your response', 'default');
    $primary_url = is_user_logged_in() ? $write_url : wp_login_url($write_url);
    $secondary_url = '';
    $secondary_label = '';
    if ($mine && ($mine['status'] ?? '') === 'published') {
        $primary_label = __('View your entry', 'default');
        $primary_url = hw_arena_entry_url((int) $mine['id']);
        $secondary_url = $archive_url;
        $secondary_label = __('Browse archive', 'default');
    } elseif ($mine && ($mine['status'] ?? '') === 'draft') {
        $primary_label = __('Continue your draft', 'default');
        $primary_url = is_user_logged_in() ? $write_url : wp_login_url($write_url);
    } elseif (!is_user_logged_in()) {
        $primary_label = __('Log in to write', 'default');
        $secondary_url = $archive_url;
        $secondary_label = __('View archive', 'default');
    }

    $votes_budget = max(0, (int) ($cfg['votes_per_user_per_prompt'] ?? 5));
    $uid = get_current_user_id();
    $votes_used = ($prompt && $uid) ? hw_arena_user_vote_count_for_prompt((int) $prompt->ID, $uid) : 0;
    $require_submit = !empty($cfg['require_published_to_vote']);

    $guide_url = '';
    if (post_type_exists('hw_guide')) {
        $guide_post = get_page_by_path('weekly-prompt', OBJECT, 'hw_guide');
        if ($guide_post instanceof WP_Post) {
            $guide_url = get_permalink($guide_post);
        } elseif (function_exists('hw_guidebook_home_url')) {
            $guide_url = hw_guidebook_home_url();
        }
    }

    $hub_base = hw_arena_url();
    $sort_votes_url = add_query_arg(['hw_arena_sort' => 'votes'], $hub_base);
    $sort_recent_url = add_query_arg(['hw_arena_sort' => 'recent'], $hub_base);

    ob_start();
    ?>
    <div class="hw-arena__layout"<?php echo ($votes_budget > 0 && $uid) ? ' data-hw-arena-votes-used="' . esc_attr((string) $votes_used) . '" data-hw-arena-votes-budget="' . esc_attr((string) $votes_budget) . '"' : ''; ?>>
        <div class="hw-arena__main">
            <?php if ($prompt): ?>
                <section class="hw-arena-panel hw-arena-prompt hw-arena-prompt--invite">
                    <div class="hw-arena-prompt__copy">
                        <div class="hw-arena-prompt__head">
                            <span class="hw-arena-prompt__theme"><?php echo esc_html($theme); ?></span>
                            <?php if ($week_label !== ''): ?>
                                <span class="hw-arena-prompt__week"><?php echo esc_html($week_label); ?></span>
                            <?php endif; ?>
                        </div>
                        <h2 class="hw-arena-prompt__title"><?php echo esc_html(get_the_title($prompt)); ?></h2>
                        <div class="hw-arena-prompt__body"><?php echo wp_kses_post(wpautop($prompt->post_content)); ?></div>
                        <div class="hw-arena-prompt__meta">
                            <?php if ($ends_label !== ''): ?>
                                <span class="hw-arena-prompt__chip"><?php echo esc_html($ends_label); ?></span>
                            <?php endif; ?>
                            <span class="hw-arena-prompt__chip"><?php echo esc_html(sprintf(__('%1$d–%2$d words', 'default'), (int) $cfg['min_words'], (int) $cfg['max_words'])); ?></span>
                            <?php if ($votes_budget > 0): ?>
                                <span class="hw-arena-prompt__chip"><?php echo esc_html(sprintf(__('Up to %d votes', 'default'), $votes_budget)); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="hw-arena-prompt__cta">
                            <a class="hw-arena-btn hw-arena-btn--primary" href="<?php echo esc_url($primary_url); ?>"><?php echo esc_html($primary_label); ?></a>
                            <?php if ($secondary_label !== '' && $secondary_url !== ''): ?>
                                <a class="hw-arena-btn hw-arena-btn--ghost" href="<?php echo esc_url($secondary_url); ?>"><?php echo esc_html($secondary_label); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
            <?php else: ?>
                <section class="hw-arena-panel hw-arena-prompt hw-arena-prompt--invite hw-arena-prompt--empty">
                    <div class="hw-arena-prompt__copy">
                        <div class="hw-arena-prompt__head">
                            <span class="hw-arena-prompt__theme"><?php esc_html_e('Weekly Prompt', 'default'); ?></span>
                        </div>
                        <h2 class="hw-arena-prompt__title"><?php esc_html_e('No active prompt', 'default'); ?></h2>
                        <p class="hw-arena-prompt__body"><?php esc_html_e('Check the archive for past weeks, or come back when the next invitation goes live.', 'default'); ?></p>
                        <div class="hw-arena-prompt__cta">
                            <a class="hw-arena-btn hw-arena-btn--ghost" href="<?php echo esc_url($archive_url); ?>" data-hw-arena-nav data-hw-arena-view="archive"><?php esc_html_e('View archive', 'default'); ?></a>
                            <?php if ($guide_url): ?>
                                <a class="hw-arena-btn hw-arena-btn--ghost" href="<?php echo esc_url($guide_url); ?>"><?php esc_html_e('How Weekly Prompt works', 'default'); ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if ($past): ?>
                            <div class="hw-arena-prompt__teaser">
                                <p class="hw-arena-prompt__teaser-label"><?php esc_html_e('Recent weeks', 'default'); ?></p>
                                <ul class="hw-arena-past__list hw-arena-past__list--teaser">
                                    <?php foreach (array_slice($past, 0, 3) as $p):
                                        $pm = hw_arena_get_prompt_meta((int) $p->ID);
                                        $n = (int) ($pm['submission_count'] ?? 0);
                                        ?>
                                        <li>
                                            <a class="hw-arena-past__link" href="<?php echo esc_url(hw_arena_prompt_archive_url((int) $p->ID)); ?>" data-hw-arena-nav data-hw-arena-view="archive" data-hw-arena-prompt="<?php echo esc_attr((string) (int) $p->ID); ?>">
                                                <span class="hw-arena-past__title"><?php echo esc_html(get_the_title($p)); ?></span>
                                                <span class="hw-arena-past__count"><?php echo esc_html(sprintf(_n('%d response', '%d responses', $n, 'default'), $n)); ?></span>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($prompt): ?>
                <section class="hw-arena-panel hw-arena-responses">
                    <div class="hw-arena-panel__head hw-arena-panel__head--responses">
                        <h2 class="hw-arena-panel__title"><?php esc_html_e('Responses', 'default'); ?></h2>
                        <?php if ($subs_total > 0): ?>
                            <div class="hw-arena-sort" role="group" aria-label="<?php esc_attr_e('Sort responses', 'default'); ?>">
                                <a class="hw-arena-sort__link<?php echo $sort === 'votes' ? ' is-active' : ''; ?>" href="<?php echo esc_url($sort_votes_url); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="votes"><?php esc_html_e('Top votes', 'default'); ?></a>
                                <a class="hw-arena-sort__link<?php echo $sort === 'recent' ? ' is-active' : ''; ?>" href="<?php echo esc_url($sort_recent_url); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="recent"><?php esc_html_e('Newest', 'default'); ?></a>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if (!$subs): ?>
                        <div class="hw-arena-empty-state">
                            <span class="hw-arena-empty-state__icon" aria-hidden="true"><?php echo hw_arena_icon('quill'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <p><?php esc_html_e('No published responses yet — be the first.', 'default'); ?></p>
                            <?php if ($guide_url): ?>
                                <p class="hw-arena-empty-state__tip">
                                    <a href="<?php echo esc_url($guide_url); ?>"><?php esc_html_e('How Weekly Prompt works', 'default'); ?></a>
                                    ·
                                    <a href="<?php echo esc_url($write_url); ?>" data-hw-arena-nav data-hw-arena-view="write"><?php esc_html_e('Open the editor', 'default'); ?></a>
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="hw-arena-grid">
                            <?php foreach ($subs as $sub) {
                                echo hw_arena_render_submission_card($sub, $meta); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            } ?>
                        </div>
                        <?php if ($pages > 1): ?>
                            <nav class="hw-arena-pager" aria-label="<?php esc_attr_e('Response pages', 'default'); ?>">
                                <?php if ($page > 1): ?>
                                    <a class="hw-arena-btn hw-arena-btn--ghost" href="<?php echo esc_url(add_query_arg(['hw_arena_sort' => $sort, 'hw_arena_page' => $page - 1], $hub_base)); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="<?php echo esc_attr($sort); ?>" data-hw-arena-page="<?php echo esc_attr((string) ($page - 1)); ?>"><?php esc_html_e('Previous', 'default'); ?></a>
                                <?php endif; ?>
                                <span class="hw-arena-pager__status"><?php echo esc_html(sprintf(__('Page %1$d of %2$d', 'default'), $page, $pages)); ?></span>
                                <?php if ($page < $pages): ?>
                                    <a class="hw-arena-btn hw-arena-btn--ghost" href="<?php echo esc_url(add_query_arg(['hw_arena_sort' => $sort, 'hw_arena_page' => $page + 1], $hub_base)); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="<?php echo esc_attr($sort); ?>" data-hw-arena-page="<?php echo esc_attr((string) ($page + 1)); ?>"><?php esc_html_e('Next', 'default'); ?></a>
                                <?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>

                <aside class="hw-arena__aside" aria-label="<?php esc_attr_e('Weekly Prompt sidebar', 'default'); ?>">
            <div class="hw-arena-aside__stack">
                <?php
                echo hw_arena_render_you_strip($progress, $write_url); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>

                <details class="hw-arena-sheet hw-arena-sheet--rules">
                    <summary class="hw-arena-sheet__summary"><?php esc_html_e('What counts as a response', 'default'); ?></summary>
                    <div class="hw-arena-sheet__body">
                        <section class="hw-arena-panel hw-arena-rules">
                            <h2 class="hw-arena-panel__title hw-arena-sheet__desktop-title"><?php esc_html_e('What counts as a response', 'default'); ?></h2>
                            <ul class="hw-arena-rules__list">
                                <li><?php echo esc_html(sprintf(__('%1$d–%2$d words.', 'default'), (int) $cfg['min_words'], (int) $cfg['max_words'])); ?></li>
                                <li><?php esc_html_e('Must answer this week’s prompt.', 'default'); ?></li>
                                <li><?php esc_html_e('One published entry per writer — entries freeze on submit.', 'default'); ?></li>
                                <?php if ($require_submit): ?>
                                    <li><?php esc_html_e('Publish your response before voting on others.', 'default'); ?></li>
                                <?php endif; ?>
                                <?php if ($votes_budget > 0): ?>
                                    <li><?php echo esc_html(sprintf(__('Up to %d votes per week (you can move them).', 'default'), $votes_budget)); ?></li>
                                <?php endif; ?>
                                <li><?php esc_html_e('Spoilers and mature themes should be tagged in your title.', 'default'); ?></li>
                            </ul>
                            <?php if ($guide_url): ?>
                                <p class="hw-arena-rules__guide"><a href="<?php echo esc_url($guide_url); ?>"><?php esc_html_e('Guidebook: Weekly Prompt', 'default'); ?></a></p>
                            <?php endif; ?>
                            <?php if ($uid && $prompt && $votes_budget > 0 && ($meta['status'] ?? '') === 'active'): ?>
                                <p class="hw-arena-rules__votes" data-hw-arena-vote-budget>
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: 1: used, 2: budget */
                                        __('Votes used: %1$d / %2$d', 'default'),
                                        $votes_used,
                                        $votes_budget
                                    ));
                                    ?>
                                </p>
                            <?php endif; ?>
                        </section>
                    </div>
                </details>

                <details class="hw-arena-sheet hw-arena-sheet--lb">
                    <summary class="hw-arena-sheet__summary"><?php esc_html_e('Leaderboard', 'default'); ?></summary>
                    <div class="hw-arena-sheet__body">
                        <?php
                        echo hw_arena_render_leaderboard_panel($prompt, $meta, $lb_week, []); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        ?>
                    </div>
                </details>

                <details class="hw-arena-sheet hw-arena-sheet--past">
                    <summary class="hw-arena-sheet__summary"><?php esc_html_e('Past prompts', 'default'); ?></summary>
                    <div class="hw-arena-sheet__body">
                        <section class="hw-arena-panel hw-arena-past">
                            <h2 class="hw-arena-panel__title hw-arena-sheet__desktop-title"><?php esc_html_e('Past prompts', 'default'); ?></h2>
                            <?php if (!$past): ?>
                                <p class="hw-arena-muted"><?php esc_html_e('Archive will fill as weeks close.', 'default'); ?></p>
                            <?php else: ?>
                                <ul class="hw-arena-past__list">
                                    <?php foreach ($past as $p):
                                        $pm = hw_arena_get_prompt_meta((int) $p->ID);
                                        $n = (int) ($pm['submission_count'] ?? 0);
                                        ?>
                                        <li>
                                            <a class="hw-arena-past__link" href="<?php echo esc_url(hw_arena_prompt_archive_url((int) $p->ID)); ?>" data-hw-arena-nav data-hw-arena-view="archive" data-hw-arena-prompt="<?php echo esc_attr((string) (int) $p->ID); ?>">
                                                <span class="hw-arena-past__title"><?php echo esc_html(get_the_title($p)); ?></span>
                                                <span class="hw-arena-past__count"><?php echo esc_html(sprintf(_n('%d response', '%d responses', $n, 'default'), $n)); ?></span>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <a class="hw-arena-btn hw-arena-btn--ghost hw-arena-btn--wide" href="<?php echo esc_url($archive_url); ?>" data-hw-arena-nav data-hw-arena-view="archive"><?php esc_html_e('View full archive', 'default'); ?></a>
                        </section>
                    </div>
                </details>
            </div>
        </aside>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * @param WP_Post|null $prompt
 * @param array<string,mixed> $meta
 * @param array<string,mixed>|null $mine
 */
function hw_arena_render_write_panel($prompt, $meta, $mine) {
    ob_start();
    if (!$prompt || ($meta['status'] ?? '') !== 'active') {
        echo '<div class="hw-arena-empty"><p>' . esc_html__('There is no active prompt to write for right now.', 'default') . '</p></div>';
        return (string) ob_get_clean();
    }
    if (!is_user_logged_in()) {
        echo '<div class="hw-arena-empty"><p><a href="' . esc_url(wp_login_url(add_query_arg('hw_arena_view', 'write', hw_arena_url()))) . '">' . esc_html__('Log in to write', 'default') . '</a></p></div>';
        return (string) ob_get_clean();
    }
    $cfg = hw_arena_config();
    $sid = $mine ? (int) $mine['id'] : 0;
    $title = $mine ? (string) $mine['title'] : '';
    $content = $mine ? (string) $mine['content'] : '';
    $status = $mine ? (string) $mine['status'] : 'draft';
    $frozen = $status === 'published';
    ?>
    <section class="hw-arena-panel hw-arena-write"
             data-hw-arena-write
             data-prompt-id="<?php echo esc_attr((string) $prompt->ID); ?>"
             data-submission-id="<?php echo esc_attr((string) $sid); ?>"
             data-min-words="<?php echo esc_attr((string) ($cfg['min_words'] ?? 50)); ?>"
             data-max-words="<?php echo esc_attr((string) ($cfg['max_words'] ?? 2500)); ?>"
             data-frozen="<?php echo $frozen ? '1' : '0'; ?>">
        <?php /* Phone (<=720) sticky chip: prompt body only — no prompt title. */ ?>
        <div class="hw-arena-write__chip">
            <p class="hw-arena-write__kicker"><?php esc_html_e('This week’s invitation', 'default'); ?></p>
            <div class="hw-arena-write__chip-body"><?php echo wp_kses_post(wpautop($prompt->post_content)); ?></div>
            <?php if (!empty($meta['ends_at'])): ?>
                <span class="hw-arena-write__chip-meta"><?php echo esc_html(hw_arena_ends_in_label((string) $meta['ends_at']) ?: sprintf(__('Deadline: %s', 'default'), $meta['ends_at'])); ?></span>
            <?php endif; ?>
        </div>
        <?php /* Desktop (>=721) prompt block: keeps the prompt title (hero no longer repeats it). */ ?>
        <div class="hw-arena-write__prompt">
            <p class="hw-arena-write__kicker"><?php esc_html_e('This week’s invitation', 'default'); ?></p>
            <h2><?php echo esc_html(get_the_title($prompt)); ?></h2>
            <div class="hw-arena-write__body"><?php echo wp_kses_post(wpautop($prompt->post_content)); ?></div>
            <?php if (!empty($meta['ends_at'])): ?>
                <p class="hw-arena-write__deadline"><?php echo esc_html(hw_arena_ends_in_label((string) $meta['ends_at']) ?: sprintf(__('Deadline: %s', 'default'), $meta['ends_at'])); ?></p>
            <?php endif; ?>
        </div>
        <?php if ($frozen): ?>
            <div class="hw-arena-write__frozen">
                <p><?php esc_html_e('Your entry is published and frozen for this week. You can still vote on other writers.', 'default'); ?></p>
                <a class="hw-arena-btn hw-arena-btn--primary" href="<?php echo esc_url(hw_arena_entry_url($sid)); ?>"><?php esc_html_e('Read your entry', 'default'); ?></a>
                <a class="hw-arena-btn hw-arena-btn--ghost" href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Back to hub', 'default'); ?></a>
            </div>
        <?php else: ?>
            <form class="hw-arena-write__form" autocomplete="off">
                <label class="hw-arena-field">
                    <span><?php esc_html_e('Title', 'default'); ?></span>
                    <input type="text" name="title" maxlength="120" value="<?php echo esc_attr($title); ?>" required>
                </label>
                <label class="hw-arena-field">
                    <span><?php esc_html_e('Your response', 'default'); ?></span>
                    <textarea name="content" rows="16" required><?php echo esc_textarea($content); ?></textarea>
                </label>
                <div class="hw-arena-write__toolbar">
                    <div class="hw-arena-write__toolbar-meta">
                        <span class="hw-arena-write__words" data-hw-arena-words>0</span>
                        <span class="hw-arena-write__status" data-hw-arena-status><?php echo esc_html($status); ?></span>
                    </div>
                    <div class="hw-arena-write__toolbar-actions">
                        <button type="button" class="hw-arena-btn hw-arena-btn--ghost" data-hw-arena-save><?php esc_html_e('Save draft', 'default'); ?></button>
                        <button type="submit" class="hw-arena-btn hw-arena-btn--primary" data-hw-arena-submit><?php esc_html_e('Submit', 'default'); ?></button>
                    </div>
                </div>
                <p class="hw-arena-write__hint"><?php echo esc_html(sprintf(__('%1$d–%2$d words. One published entry per prompt — submit freezes your text.', 'default'), (int) $cfg['min_words'], (int) $cfg['max_words'])); ?></p>
            </form>
        <?php endif; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * Full entry reader for a published submission.
 */
function hw_arena_render_entry_panel($submission_id) {
    $submission_id = (int) $submission_id;
    $sub = $submission_id > 0 ? hw_arena_get_submission($submission_id) : null;
    ob_start();
    if (!$sub || (string) ($sub['status'] ?? '') !== 'published') {
        ?>
        <section class="hw-arena-panel hw-arena-entry hw-arena-entry--missing">
            <h2><?php esc_html_e('Entry not found', 'default'); ?></h2>
            <p><?php esc_html_e('This response is missing or no longer public.', 'default'); ?></p>
            <a class="hw-arena-btn hw-arena-btn--ghost" href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Back to hub', 'default'); ?></a>
        </section>
        <?php
        return (string) ob_get_clean();
    }

    $prompt_id = (int) ($sub['prompt_id'] ?? 0);
    $prompt = $prompt_id ? get_post($prompt_id) : null;
    $meta = $prompt_id ? hw_arena_get_prompt_meta($prompt_id) : [];
    $author = get_userdata((int) ($sub['user_id'] ?? 0));
    $name = $author ? $author->display_name : __('Writer', 'default');
    $me = get_current_user_id();
    $voted = $me > 0 && hw_arena_user_voted($submission_id, $me);
    $can_vote = $me > 0
        && $me !== (int) ($sub['user_id'] ?? 0)
        && (($meta['status'] ?? '') === 'active')
        && !empty($meta['voting_enabled']);
    $profile_url = ($author && function_exists('hw_profile_url_for_user'))
        ? hw_profile_url_for_user((int) $author->ID)
        : '';
    ?>
    <article class="hw-arena-panel hw-arena-entry" data-submission-id="<?php echo esc_attr((string) $submission_id); ?>">
        <p class="hw-arena-entry__crumb">
            <a href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Weekly Prompt hub', 'default'); ?></a>
            <?php if ($prompt instanceof WP_Post && in_array((string) ($meta['status'] ?? ''), ['closed', 'archived'], true)): ?>
                <span aria-hidden="true">/</span>
                <a href="<?php echo esc_url(hw_arena_prompt_archive_url($prompt_id)); ?>"><?php echo esc_html(get_the_title($prompt)); ?></a>
            <?php elseif ($prompt instanceof WP_Post): ?>
                <span aria-hidden="true">/</span>
                <span><?php echo esc_html(get_the_title($prompt)); ?></span>
            <?php endif; ?>
        </p>
        <?php if (!empty($sub['featured'])): ?>
            <span class="hw-arena-card__badge"><?php esc_html_e('Featured', 'default'); ?></span>
        <?php endif; ?>
        <header class="hw-arena-entry__head">
            <h2 class="hw-arena-entry__title"><?php echo esc_html((string) ($sub['title'] ?: __('Untitled', 'default'))); ?></h2>
            <p class="hw-arena-entry__by">
                <?php if ($profile_url !== ''): ?>
                    <a href="<?php echo esc_url($profile_url); ?>"><?php echo esc_html($name); ?></a>
                <?php else: ?>
                    <?php echo esc_html($name); ?>
                <?php endif; ?>
                <span class="hw-arena-entry__meta">
                    <?php echo esc_html(sprintf(_n('%d vote', '%d votes', (int) ($sub['vote_count'] ?? 0), 'default'), (int) ($sub['vote_count'] ?? 0))); ?>
                    ·
                    <?php echo esc_html(sprintf(_n('%d word', '%d words', (int) ($sub['word_count'] ?? 0), 'default'), (int) ($sub['word_count'] ?? 0))); ?>
                </span>
            </p>
        </header>
        <div class="hw-arena-entry__body">
            <?php echo wp_kses_post(wpautop((string) ($sub['content'] ?? ''))); ?>
        </div>
        <footer class="hw-arena-entry__foot">
            <?php if ($can_vote): ?>
                <button type="button" class="hw-arena-btn hw-arena-btn--vote<?php echo $voted ? ' is-active' : ''; ?>"
                        data-hw-arena-vote="<?php echo esc_attr((string) $submission_id); ?>">
                    <?php echo $voted ? esc_html__('Voted', 'default') : esc_html__('Vote', 'default'); ?>
                </button>
            <?php elseif (!$me): ?>
                <a class="hw-arena-btn hw-arena-btn--ghost" href="<?php echo esc_url(wp_login_url(hw_arena_entry_url($submission_id))); ?>"><?php esc_html_e('Log in to vote', 'default'); ?></a>
            <?php endif; ?>
            <?php if ($me > 0 && $me !== (int) ($sub['user_id'] ?? 0)): ?>
                <?php
                $opp_id = (int) ($sub['user_id'] ?? 0);
                $following_opp = function_exists('hw_user_is_following') && hw_user_is_following($me, $opp_id);
                ?>
                <span class="hw-arena-entry__follow" data-hw-social-actions data-profile-user="<?php echo esc_attr((string) $opp_id); ?>" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>">
                    <button type="button" class="hw-arena-btn hw-arena-btn--ghost<?php echo $following_opp ? ' is-active' : ''; ?>" data-hw-social-follow>
                        <?php echo $following_opp ? esc_html__('Following', 'default') : esc_html__('Follow writer', 'default'); ?>
                    </button>
                </span>
                <button type="button" class="hw-arena-btn hw-arena-btn--ghost" data-hw-arena-report="<?php echo esc_attr((string) $submission_id); ?>"><?php esc_html_e('Report', 'default'); ?></button>
            <?php endif; ?>
            <a class="hw-arena-btn hw-arena-btn--ghost" href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Back to hub', 'default'); ?></a>
        </footer>
    </article>
    <?php
    $topic_id = 0;
    if (function_exists('hw_arena_ensure_entry_discussion_topic')) {
        $topic_id = (int) hw_arena_ensure_entry_discussion_topic($submission_id);
    }
    if (function_exists('hw_community_load_php_render')) {
        hw_community_load_php_render();
    }
    if (function_exists('hw_community_render_topics_panel') && $topic_id > 0) {
        ?>
        <section class="hw-arena-entry-comments" aria-label="<?php echo esc_attr__('Entry comments', 'default'); ?>">
            <?php
            echo hw_community_render_topics_panel('prompt_entry', $submission_id, [ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                'comments_only' => true,
                'force_topic_id' => $topic_id,
                'variant' => 'prompt_entry',
            ]);
            ?>
        </section>
        <?php
    }
    return (string) ob_get_clean();
}

function hw_arena_render_archive_panel($opts = []) {
    ob_start();
    $opts = is_array($opts) ? $opts : [];
    $focus_id = isset($opts['prompt_id']) ? absint($opts['prompt_id']) : 0;
    if ($focus_id <= 0 && isset($_GET['hw_arena_prompt'])) {
        $focus_id = absint($_GET['hw_arena_prompt']);
    }
    if ($focus_id > 0) {
        echo hw_arena_render_archive_week($focus_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        return (string) ob_get_clean();
    }
    $prompts = hw_arena_list_archive_prompts(20);
    ?>
    <section class="hw-arena-panel hw-arena-archive-panel">
        <h2 class="hw-arena-panel__title"><?php esc_html_e('Past prompts', 'default'); ?></h2>
        <?php if (!$prompts): ?>
            <div class="hw-arena-empty-state">
                <span class="hw-arena-empty-state__icon" aria-hidden="true"><?php echo hw_arena_icon('quill'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <p><?php esc_html_e('Archive will fill as weeks close.', 'default'); ?></p>
            </div>
        <?php else: ?>
            <ul class="hw-arena-archive">
                <?php foreach ($prompts as $p):
                    $m = hw_arena_get_prompt_meta((int) $p->ID);
                    $n = (int) ($m['submission_count'] ?? 0);
                    ?>
                    <li>
                        <a class="hw-arena-archive__link" href="<?php echo esc_url(hw_arena_prompt_archive_url((int) $p->ID)); ?>" data-hw-arena-nav data-hw-arena-view="archive" data-hw-arena-prompt="<?php echo esc_attr((string) (int) $p->ID); ?>">
                            <div class="hw-arena-archive__main">
                                <strong><?php echo esc_html(get_the_title($p)); ?></strong>
                                <?php if (!empty($m['theme'])): ?>
                                    <span class="hw-arena-archive__theme"><?php echo esc_html($m['theme']); ?></span>
                                <?php endif; ?>
                            </div>
                            <span class="hw-arena-archive__status"><?php echo esc_html((string) $m['status']); ?></span>
                            <span class="hw-arena-archive__count"><?php echo esc_html(sprintf(_n('%d response', '%d responses', $n, 'default'), $n)); ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * Closed week detail: prompt + featured / top responses.
 */
function hw_arena_render_archive_week($prompt_id) {
    $prompt_id = (int) $prompt_id;
    $prompt = get_post($prompt_id);
    $meta = $prompt_id ? hw_arena_get_prompt_meta($prompt_id) : [];
    ob_start();
    if (!$prompt instanceof WP_Post || $prompt->post_type !== HW_ARENA_CPT) {
        ?>
        <section class="hw-arena-panel">
            <p><?php esc_html_e('That week was not found.', 'default'); ?></p>
            <a class="hw-arena-btn hw-arena-btn--ghost" href="<?php echo esc_url(add_query_arg('hw_arena_view', 'archive', hw_arena_url())); ?>" data-hw-arena-nav data-hw-arena-view="archive"><?php esc_html_e('Full archive', 'default'); ?></a>
        </section>
        <?php
        return (string) ob_get_clean();
    }
    $subs = hw_arena_list_submissions($prompt_id, ['per_page' => 12, 'order' => 'votes']);
    $featured = array_values(array_filter($subs, static function ($s) {
        return !empty($s['featured']);
    }));
    ?>
    <section class="hw-arena-panel hw-arena-archive-week">
        <p class="hw-arena-entry__crumb">
            <a href="<?php echo esc_url(add_query_arg('hw_arena_view', 'archive', hw_arena_url())); ?>" data-hw-arena-nav data-hw-arena-view="archive"><?php esc_html_e('Archive', 'default'); ?></a>
            <span aria-hidden="true">/</span>
            <span><?php echo esc_html(get_the_title($prompt)); ?></span>
        </p>
        <div class="hw-arena-prompt__head">
            <?php if (!empty($meta['theme'])): ?>
                <span class="hw-arena-prompt__theme"><?php echo esc_html((string) $meta['theme']); ?></span>
            <?php endif; ?>
            <span class="hw-arena-archive__status"><?php echo esc_html((string) ($meta['status'] ?? '')); ?></span>
        </div>
        <h2 class="hw-arena-prompt__title"><?php echo esc_html(get_the_title($prompt)); ?></h2>
        <div class="hw-arena-prompt__body"><?php echo wp_kses_post(wpautop($prompt->post_content)); ?></div>

        <?php if ($featured): ?>
            <h3 class="hw-arena-panel__subtitle"><?php esc_html_e('Featured winners', 'default'); ?></h3>
            <div class="hw-arena-grid">
                <?php foreach ($featured as $sub) {
                    echo hw_arena_render_submission_card($sub, $meta); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                } ?>
            </div>
        <?php endif; ?>

        <h3 class="hw-arena-panel__subtitle"><?php esc_html_e('Top responses', 'default'); ?></h3>
        <?php if (!$subs): ?>
            <p class="hw-arena-muted"><?php esc_html_e('No published responses for this week.', 'default'); ?></p>
        <?php else: ?>
            <div class="hw-arena-grid">
                <?php foreach ($subs as $sub) {
                    echo hw_arena_render_submission_card($sub, $meta); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                } ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * HTML fragment for homepage prompt card (used when Core integrates).
 */
function hw_arena_homepage_card_html() {
    $card = hw_arena_get_homepage_card();
    ob_start();
    ?>
    <div class="hw-home-prompt-placeholder-inner">
        <div class="hw-home-prompt-deco" aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                <path d="M6 3h12a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8l-4 2V5a2 2 0 0 1 2-2z"/>
                <line x1="10" y1="8" x2="16" y2="8"/><line x1="10" y1="12" x2="16" y2="12"/><line x1="10" y1="16" x2="14" y2="16"/>
            </svg>
        </div>
        <div class="hw-home-prompt-body">
            <h3><?php echo esc_html(!empty($card['has_active']) ? (string) $card['title'] : __('This week’s invitation', 'default')); ?></h3>
            <p class="hw-home-prompt-sample"><?php echo esc_html((string) ($card['excerpt'] ?? '')); ?></p>
            <?php if (!empty($card['time_remaining'])): ?>
                <p class="hw-home-prompt-desc"><?php echo esc_html((string) $card['time_remaining']); ?></p>
            <?php endif; ?>
            <?php
            $n = (int) ($card['participants'] ?? 0);
            if ($n > 0):
            ?>
            <p class="hw-home-prompt-participants">
                <?php echo esc_html(sprintf(_n('%s writer joined', '%s writers joined', $n, 'default'), number_format_i18n($n))); ?>
            </p>
            <?php endif; ?>
            <div class="hw-home-prompt-footer">
                <?php if (!empty($card['has_active']) && !empty($card['url'])): ?>
                    <a class="hw-home-btn hw-home-btn-small" href="<?php echo esc_url((string) $card['url']); ?>"><?php esc_html_e('Join the Prompt', 'default'); ?></a>
                <?php elseif (!empty($card['url'])): ?>
                    <a class="hw-home-btn hw-home-btn-small" href="<?php echo esc_url((string) $card['url']); ?>"><?php esc_html_e('Visit Weekly Prompt', 'default'); ?></a>
                <?php else: ?>
                    <span class="hw-home-prompt-badge" role="status"><?php esc_html_e('Prompt Coming Soon', 'default'); ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
}
