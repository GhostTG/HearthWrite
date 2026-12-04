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

    if (function_exists('hw_enqueue_design_tokens')) {
        hw_enqueue_design_tokens();
    }
    if (!wp_style_is('kchw-hw-design-tokens', 'enqueued') && !wp_style_is('kchw-hw-design-tokens', 'registered')) {
        $tok = $dir . '/CSS/HearthWriteDesignTokens.css';
        if (is_readable($tok)) {
            wp_enqueue_style('kchw-hw-design-tokens', $uri . '/CSS/HearthWriteDesignTokens.css', [], (string) filemtime($tok));
        }
    }

    // Shared H3 kit + mockup-B page layout (Vite island CSS).
    if (function_exists('hw_frontend_enqueue_island')) {
        hw_frontend_enqueue_island('weekly-prompt');
    }

    $arena_deps = [];
    if (wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
        $arena_deps[] = 'kchw-hw-design-tokens';
    }
    if (is_readable($css)) {
        wp_enqueue_style('hw-arena', $uri . '/CSS/HearthWriteArena.css', $arena_deps, $ver_css);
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
 * Up / net score / down rail. Contest votes are one toggle per entry (`hw_arena_vote`):
 * up casts the vote, down withdraws it. Score is the live published vote_count.
 *
 * @param int  $submission_id
 * @param int  $count         Live vote_count.
 * @param bool $voted         Viewer has an active vote.
 * @param bool $can_vote      Viewer may vote (active prompt, not own entry).
 * @param bool $guest         Logged-out viewer (buttons send them to login).
 */
function hw_arena_render_vote_rail($submission_id, $count, $voted = false, $can_vote = false, $guest = false) {
    $submission_id = (int) $submission_id;
    $count = max(0, (int) $count);
    $live = $can_vote || $guest;
    ob_start();
    ?>
    <div class="wp2-vr<?php echo $voted ? ' is-voted' : ''; ?>" data-hw-arena-rail role="group" aria-label="<?php esc_attr_e('Votes', 'default'); ?>">
        <button type="button" class="wp2-vr__b wp2-vr__b--up<?php echo $voted ? ' is-active' : ''; ?>"
                <?php if ($live): ?>data-hw-arena-vote="<?php echo esc_attr((string) $submission_id); ?>" data-hw-arena-dir="up"<?php else: ?>disabled<?php endif; ?>
                aria-pressed="<?php echo $voted ? 'true' : 'false'; ?>"
                aria-label="<?php esc_attr_e('Vote up', 'default'); ?>">
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 10 8 5.5 12.5 10"/></svg>
        </button>
        <span class="wp2-vr__n" data-hw-arena-vote-count aria-live="polite"><?php echo esc_html((string) $count); ?></span>
        <button type="button" class="wp2-vr__b wp2-vr__b--down"
                <?php if ($live): ?>data-hw-arena-vote="<?php echo esc_attr((string) $submission_id); ?>" data-hw-arena-dir="down"<?php else: ?>disabled<?php endif; ?>
                <?php echo ($can_vote && !$voted) ? 'disabled' : ''; ?>
                aria-label="<?php esc_attr_e('Remove your vote', 'default'); ?>">
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 6 8 10.5 12.5 6"/></svg>
        </button>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Shared H3 CapStats markup (icon 16px + value 13px) for prompt responses.
 * Votes → `stat-votes`; words → `stat-chapters`; comments → `stat-comments` only when > 0.
 * Never uses `stat-rating`. Omits zeros. No parallel CapStats skin.
 *
 * @param int $votes
 * @param int $words
 * @param int $comments
 * @return string CapStats HTML, or empty string when all stats are zero.
 */
function hw_arena_render_cap_stats($votes, $words, $comments = 0): string {
    $votes = max(0, (int) $votes);
    $words = max(0, (int) $words);
    $comments = max(0, (int) $comments);
    $bits = [];
    if ($votes > 0) {
        $bits[] = [
            'name' => 'stat-votes',
            'label' => __('Votes', 'default'),
            'value' => (string) $votes,
            'vote' => true,
        ];
    }
    if ($words > 0) {
        $bits[] = [
            'name' => 'stat-chapters',
            'label' => __('Words', 'default'),
            'value' => number_format_i18n($words),
            'vote' => false,
        ];
    }
    if ($comments > 0) {
        $bits[] = [
            'name' => 'stat-comments',
            'label' => __('Comments', 'default'),
            'value' => number_format_i18n($comments),
            'vote' => false,
        ];
    }
    if (!$bits) {
        return '';
    }
    $base = trailingslashit(get_stylesheet_directory_uri()) . 'assets/hw-icons/';
    ob_start();
    ?>
    <div class="cap-stats" aria-label="<?php esc_attr_e('Response stats', 'default'); ?>">
        <?php foreach ($bits as $b):
            $src = $base . $b['name'] . '.svg';
            ?>
            <span class="cap-stat" title="<?php echo esc_attr($b['label']); ?>">
                <img class="hw-pack-icon cap-stat__icon" src="<?php echo esc_url($src); ?>" alt="" width="16" height="16" decoding="async" aria-hidden="true" />
                <span class="cap-stat__val"<?php echo !empty($b['vote']) ? ' data-hw-arena-vote-count' : ''; ?>><?php echo esc_html($b['value']); ?></span>
            </span>
        <?php endforeach; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Mockup-B response row: rank | title/byline/excerpt/CapStats | Vote+Read.
 *
 * @param array<string,mixed> $sub
 * @param array<string,mixed> $prompt_meta
 * @param int                 $rank
 */
function hw_arena_render_submission_card($sub, $prompt_meta = [], $rank = 0) {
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
        ? hw_arena_opening_line((string) ($sub['content'] ?? ''), 320)
        : wp_trim_words(wp_strip_all_tags((string) ($sub['content'] ?? '')), 40);
    $entry_url = hw_arena_entry_url($sid);
    $votes = (int) ($sub['vote_count'] ?? 0);
    $words = (int) ($sub['word_count'] ?? 0);
    /* Comments glyph only when a real count is already on the row (no invented / N+1 lookup). */
    $comments = max(0, (int) ($sub['comment_count'] ?? $sub['reply_count'] ?? 0));
    $rank = max(0, (int) $rank);
    $guest = $me <= 0;
    $words_fmt = $words > 0 ? sprintf(_n('%s word', '%s words', $words, 'default'), number_format_i18n($words)) : '';
    ob_start();
    ?>
    <article class="wp2-row" data-submission-id="<?php echo esc_attr((string) $sid); ?>">
        <?php echo hw_arena_render_vote_rail($sid, $votes, $voted, $can_vote, $guest); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        <div class="wp2-rm">
            <div class="wp2-rt">
                <a class="ut" href="<?php echo esc_url($entry_url); ?>">
                    <?php if ($rank > 0): ?><span class="hw-h3-sr"><?php echo esc_html(sprintf(__('Number %d: ', 'default'), $rank)); ?></span><?php endif; ?>
                    <?php echo esc_html($title); ?>
                </a>
                <?php if (!empty($sub['featured'])): ?>
                    <span class="wp2-feat"><?php esc_html_e('Featured', 'default'); ?></span>
                <?php endif; ?>
            </div>
            <?php if ($opening !== ''): ?>
                <p class="wp2-op"><a href="<?php echo esc_url($entry_url); ?>"><?php echo esc_html($opening); ?></a></p>
            <?php endif; ?>
            <div class="ua">
                <span><?php echo esc_html(sprintf(__('by %s', 'default'), $name)); ?></span>
                <?php if ($words_fmt !== ''): ?><b><?php echo esc_html($words_fmt); ?></b><?php endif; ?>
                <?php if ($comments > 0): ?><b><?php echo esc_html(sprintf(_n('%s comment', '%s comments', $comments, 'default'), number_format_i18n($comments))); ?></b><?php endif; ?>
            </div>
        </div>
        <div class="wp2-ra">
            <a class="lnk" href="<?php echo esc_url($entry_url); ?>"><?php esc_html_e('Read', 'default'); ?><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"></path></svg></a>
        </div>
    </article>
    <?php
    return (string) ob_get_clean();
}

function hw_arena_shortcode($atts = []) {
    hw_arena_enqueue_assets();
    $atts = shortcode_atts([
        'view' => '',
    ], (array) $atts, 'hearthwrite_writing_arena');

    $view = sanitize_key((string) ($atts['view'] ?: ($_GET['hw_arena_view'] ?? 'hub')));
    if (!in_array($view, ['hub', 'write', 'archive', 'entry', 'leaderboard'], true)) {
        $view = 'hub';
    }

    $lb_url = add_query_arg('hw_arena_view', 'leaderboard', hw_arena_url());
    $write_url = add_query_arg('hw_arena_view', 'write', hw_arena_url());
    $archive_url = add_query_arg('hw_arena_view', 'archive', hw_arena_url());
    $hub_url = hw_arena_url();
    $body = hw_arena_render_view_body($view, [
        'sort' => isset($_GET['hw_arena_sort']) ? sanitize_key(wp_unslash((string) $_GET['hw_arena_sort'])) : '',
        'page' => isset($_GET['hw_arena_page']) ? absint($_GET['hw_arena_page']) : 0,
        'prompt_id' => isset($_GET['hw_arena_prompt']) ? absint($_GET['hw_arena_prompt']) : 0,
        'entry_id' => isset($_GET['hw_arena_entry']) ? absint($_GET['hw_arena_entry']) : 0,
    ]);

    $tab = static function ($key, $label, $url, $active) {
        $cls = 'hw-arena__tab' . ($active ? ' on is-active' : '');
        printf(
            '<a class="%1$s" href="%2$s" data-hw-arena-nav data-hw-arena-view="%3$s"%4$s>%5$s</a>',
            esc_attr($cls),
            esc_url($url),
            esc_attr($key),
            $active ? ' aria-current="page"' : '',
            esc_html($label)
        );
    };

    ob_start();
    ?>
    <div class="hw-h3 wp2" data-hw-page="weekly-prompt" data-hw-arena data-view="<?php echo esc_attr($view); ?>">
        <div class="grain" aria-hidden="true" style="position:fixed"></div>
        <div class="page">
            <div class="W">
                <header class="wp2-head">
                    <h1 class="wp2-h1"><?php esc_html_e('Weekly Prompt', 'default'); ?></h1>
                    <nav aria-label="<?php esc_attr_e('Weekly Prompt sections', 'default'); ?>">
                        <div class="seg" role="group" aria-label="<?php esc_attr_e('Weekly Prompt sections', 'default'); ?>">
                            <?php
                            $tab('hub', __('Hub', 'default'), $hub_url, $view === 'hub' || $view === 'entry');
                            $tab('write', __('Write', 'default'), $write_url, $view === 'write');
                            $tab('leaderboard', __('Leaderboard', 'default'), $lb_url, $view === 'leaderboard');
                            $tab('archive', __('Archive', 'default'), $archive_url, $view === 'archive');
                            ?>
                        </div>
                    </nav>
                </header>
                <div class="<?php echo $view === 'hub' ? 'wp2-hub' : 'wp2-panel'; ?>" data-hw-arena-panel aria-live="polite" tabindex="-1">
                    <?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </div>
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
 * @param string                   $write_url
 * @param int                      $votes_used
 * @param int                      $votes_budget
 */
function hw_arena_render_you_strip($progress, $write_url = '', $votes_used = 0, $votes_budget = 0, $compact = false) {
    if (!is_user_logged_in() || !is_array($progress)) {
        return '';
    }
    $streak = (int) ($progress['streak_current'] ?? 0);
    $best = (int) ($progress['streak_longest'] ?? 0);
    $published = (int) ($progress['prompts_published'] ?? 0);
    $votes_recv = (int) ($progress['votes_received'] ?? 0);
    $profile_url = function_exists('hw_profile_url_for_user')
        ? hw_profile_url_for_user(get_current_user_id())
        : '';
    $votes_used = max(0, (int) $votes_used);
    $votes_budget = max(0, (int) $votes_budget);
    $title = $compact ? __('Your week', 'default') : __('Your Weekly Prompts', 'default');
    $arrow = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg>';
    ob_start();
    ?>
    <section class="wp2-card wp2-card--you" aria-label="<?php echo esc_attr($title); ?>">
        <div class="sh">
            <h2 class="st"><?php echo esc_html($title); ?></h2>
            <?php if ($write_url !== '' && $published <= 0): ?>
                <a class="lnk" href="<?php echo esc_url($write_url); ?>" data-hw-arena-nav data-hw-arena-view="write"><?php esc_html_e('Write first response', 'default'); ?><?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
            <?php elseif ($profile_url !== ''): ?>
                <a class="lnk" href="<?php echo esc_url($profile_url); ?>"><?php esc_html_e('Profile', 'default'); ?><?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
            <?php endif; ?>
        </div>
        <div class="wp2-facts<?php echo $compact ? ' wp2-facts--3' : ''; ?>">
            <div>
                <span class="v"><?php echo esc_html((string) $streak); ?></span>
                <span class="k"><?php esc_html_e('Streak', 'default'); ?></span>
            </div>
            <div>
                <span class="v"><?php echo esc_html((string) $published); ?></span>
                <span class="k"><?php esc_html_e('Responses', 'default'); ?></span>
            </div>
            <div>
                <span class="v"><?php echo esc_html((string) $votes_recv); ?></span>
                <span class="k" title="<?php esc_attr_e('Votes received on your responses', 'default'); ?>"><?php esc_html_e('Votes', 'default'); ?></span>
            </div>
            <?php if (!$compact): ?>
                <div>
                    <span class="v"><?php echo esc_html((string) $best); ?></span>
                    <span class="k"><?php esc_html_e('Best streak', 'default'); ?></span>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($votes_budget > 0): ?>
            <div class="wp2-used">
                <span class="k"><?php esc_html_e('Votes used', 'default'); ?></span>
                <span class="pips" data-hw-arena-vote-pips>
                    <?php for ($i = 0; $i < $votes_budget; $i++): ?>
                        <i<?php echo $i < $votes_used ? ' class="on"' : ''; ?>></i>
                    <?php endfor; ?>
                </span>
                <b data-hw-arena-vote-budget><?php echo esc_html((string) $votes_used . ' / ' . (string) $votes_budget); ?></b>
            </div>
        <?php endif; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * @param list<array<string,mixed>> $rows
 * @param string                    $mode week|alltime
 */
function hw_arena_render_leaderboard_list($rows, $mode = 'week') {
    $mode = $mode === 'alltime' ? 'alltime' : 'week';
    if (!$rows) {
        return '';
    }
    ob_start();
    ?>
    <div class="wp2-list" data-hw-arena-lb-body>
        <?php foreach ($rows as $row):
            $rank = (int) ($row['rank'] ?? 0);
            $rk = 'wp2-rk sm' . ($rank > 0 && $rank <= 3 ? ' top' : '');
            ?>
            <div class="rw">
                <span class="<?php echo esc_attr($rk); ?>"><?php echo esc_html((string) $rank); ?></span>
                <div>
                    <?php if ($mode === 'alltime'):
                        $profile = (string) ($row['profile_url'] ?? '');
                        $name = (string) ($row['display_name'] ?? '');
                        if ($profile !== ''): ?>
                            <a class="nm" href="<?php echo esc_url($profile); ?>"><?php echo esc_html($name); ?></a>
                        <?php else: ?>
                            <span class="nm"><?php echo esc_html($name); ?></span>
                        <?php endif; ?>
                        <div class="rd"><?php echo esc_html(sprintf(_n('%d response', '%d responses', (int) ($row['responses'] ?? 0), 'default'), (int) ($row['responses'] ?? 0))); ?></div>
                    <?php else: ?>
                        <a class="nm" href="<?php echo esc_url(hw_arena_entry_url((int) ($row['submission_id'] ?? 0))); ?>"><?php echo esc_html((string) ($row['title'] ?? '')); ?></a>
                        <div class="rd"><?php echo esc_html((string) ($row['display_name'] ?? '')); ?></div>
                    <?php endif; ?>
                </div>
                <span class="wp2-lv"><?php echo esc_html((string) (int) ($row['vote_count'] ?? 0)); ?><small><?php esc_html_e('votes', 'default'); ?></small></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Compact hub sidebar preview (top 8 + link to full Leaderboard tab).
 *
 * @param WP_Post|null              $prompt
 * @param array<string,mixed>       $meta
 * @param list<array<string,mixed>> $rows_week
 * @param list<array<string,mixed>> $rows_alltime
 */
function hw_arena_render_leaderboard_panel($prompt, $meta, $rows_week, $rows_alltime) {
    unset($rows_alltime);
    $prompt_id = $prompt ? (int) $prompt->ID : 0;
    $week_enabled = $prompt && !empty($meta['leaderboard_enabled']);
    $lb_url = add_query_arg('hw_arena_view', 'leaderboard', hw_arena_url());
    $preview_week = array_slice($rows_week, 0, 8);
    ob_start();
    ?>
    <section class="wp2-card wp2-card--lb" aria-label="<?php esc_attr_e('Leaderboard', 'default'); ?>"
             data-hw-arena-leaderboard
             data-prompt-id="<?php echo esc_attr((string) $prompt_id); ?>">
        <div class="sh">
            <h2 class="st"><?php esc_html_e('Leaderboard', 'default'); ?></h2>
            <span class="wp2-pill"><?php esc_html_e('This week', 'default'); ?></span>
        </div>
        <div data-hw-arena-lb-pane="week" class="is-active">
            <?php if (!$week_enabled): ?>
                <p class="meta"><?php esc_html_e('Leaderboard is off for this week.', 'default'); ?></p>
            <?php elseif (!$preview_week): ?>
                <p class="meta"><?php esc_html_e('Votes will fill this board.', 'default'); ?></p>
            <?php else: ?>
                <?php echo hw_arena_render_leaderboard_list($preview_week, 'week'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php endif; ?>
        </div>
        <a class="lnk wp2-card__more" href="<?php echo esc_url($lb_url); ?>" data-hw-arena-nav data-hw-arena-view="leaderboard"><?php esc_html_e('Full board', 'default'); ?><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg></a>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * Full Leaderboard tab — This week + All time.
 *
 * @param WP_Post|null             $prompt
 * @param array<string,mixed>      $meta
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
    <?php
    $podium_view = $podium;
    if (count($podium) === 3) {
        $podium_view = [$podium[1], $podium[0], $podium[2]];
    }
    $uid_lb = get_current_user_id();
    $my_row = null;
    if ($uid_lb > 0) {
        foreach ($rows_week as $lb_row) {
            if ((int) ($lb_row['user_id'] ?? 0) === $uid_lb) {
                $my_row = $lb_row;
                break;
            }
        }
    }
    $lb_guide_url = '';
    if (post_type_exists('hw_guide')) {
        $lb_guide = get_page_by_path('weekly-prompt', OBJECT, 'hw_guide');
        $lb_guide_url = $lb_guide instanceof WP_Post
            ? (string) get_permalink($lb_guide)
            : (function_exists('hw_guidebook_home_url') ? (string) hw_guidebook_home_url() : '');
    }
    $arrow = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg>';
    ?>
    <div class="wp2-lbv hw-arena__layout--lb">
        <p class="hw-arena-entry__crumb wp2-crumb">
            <a href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Weekly Prompt hub', 'default'); ?></a>
            <span aria-hidden="true">›</span>
            <span><?php esc_html_e('Leaderboard', 'default'); ?></span>
        </p>
        <?php if ($prompt): ?>
            <div class="wp2-lbhead">
                <span class="wp2-pill"><?php echo esc_html(implode(' · ', array_filter([$week_label, $ends_label]))); ?></span>
                <h2 class="wp2-lbhead__title"><?php echo esc_html(get_the_title($prompt)); ?></h2>
                <span class="wp2-pill"><?php echo esc_html(sprintf(_n('%d response', '%d responses', (int) ($meta['submission_count'] ?? 0), 'default'), (int) ($meta['submission_count'] ?? 0))); ?></span>
            </div>
        <?php endif; ?>
        <div class="wp2-cols">
            <div class="wp2-main wp2-lbv__main">
                <?php if ($podium): ?>
                    <section class="wp2-card wp2-card--podium hw-arena-podium" aria-label="<?php esc_attr_e('Top three this week', 'default'); ?>">
                        <div class="sh">
                            <h2 class="st"><?php esc_html_e('Podium', 'default'); ?></h2>
                        </div>
                        <ol class="hw-arena-podium__list">
                            <?php foreach ($podium_view as $i => $row):
                                $place = (int) ($row['rank'] ?? ($i + 1));
                                $row_name = (string) ($row['display_name'] ?? '');
                                $row_ini = function_exists('mb_substr') ? mb_strtoupper(mb_substr($row_name, 0, 1)) : strtoupper(substr($row_name, 0, 1));
                                $row_xp = (int) ($row['points_earned'] ?? 0);
                                ?>
                                <li class="hw-arena-podium__item hw-arena-podium__item--<?php echo esc_attr((string) $place); ?>">
                                    <span class="hw-arena-podium__place">#<?php echo esc_html((string) $place); ?></span>
                                    <a class="hw-arena-podium__title" href="<?php echo esc_url(hw_arena_entry_url((int) ($row['submission_id'] ?? 0))); ?>">
                                        <?php echo esc_html((string) ($row['title'] ?? __('Untitled', 'default'))); ?>
                                    </a>
                                    <span class="hw-arena-podium__by"><span class="wp2-ini wp2-ini--sm" aria-hidden="true"><?php echo esc_html($row_ini); ?></span><?php echo esc_html($row_name); ?></span>
                                    <span class="hw-arena-podium__votes">
                                        <b><?php echo esc_html((string) (int) ($row['vote_count'] ?? 0)); ?></b> <?php echo esc_html(_n('vote', 'votes', (int) ($row['vote_count'] ?? 0), 'default')); ?>
                                    </span>
                                    <?php if ($row_xp > 0): ?><span class="wp2-chip wp2-chip--xp">+<?php echo esc_html((string) $row_xp); ?> XP</span><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </section>
                <?php endif; ?>

            <section class="wp2-card wp2-card--rank hw-arena-lb-page"
                     data-hw-arena-leaderboard
                     data-prompt-id="<?php echo esc_attr((string) $prompt_id); ?>"
                     data-hw-arena-lb-default="<?php echo esc_attr($scope); ?>">
                <div class="sh">
                    <h2 class="st"><?php esc_html_e('Rankings', 'default'); ?></h2>
                    <div class="hw-arena-lb-tabs wp2-yrs" role="tablist" aria-label="<?php esc_attr_e('Leaderboard range', 'default'); ?>">
                        <button type="button"
                                class="hw-arena-lb-tabs__btn<?php echo $scope === 'week' ? ' is-active on' : ''; ?>"
                                role="tab"
                                aria-selected="<?php echo $scope === 'week' ? 'true' : 'false'; ?>"
                                data-hw-arena-lb-tab="week"><?php esc_html_e('This week', 'default'); ?></button>
                        <button type="button"
                                class="hw-arena-lb-tabs__btn<?php echo $scope === 'alltime' ? ' is-active on' : ''; ?>"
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

            <aside class="wp2-aside" aria-label="<?php esc_attr_e('Leaderboard sidebar', 'default'); ?>">
                <?php if ($my_row): ?>
                    <section class="wp2-card wp2-card--you" aria-label="<?php esc_attr_e('Your result', 'default'); ?>">
                        <div class="sh">
                            <h2 class="st"><?php esc_html_e('Your result', 'default'); ?></h2>
                            <a class="wp2-pill wp2-pill--link" href="<?php echo esc_url(hw_arena_entry_url((int) ($my_row['submission_id'] ?? 0))); ?>"><?php esc_html_e('View entry', 'default'); ?> →</a>
                        </div>
                        <div class="wp2-facts">
                            <div><span class="v">#<?php echo esc_html((string) (int) ($my_row['rank'] ?? 0)); ?></span><span class="k"><?php esc_html_e('Placement', 'default'); ?></span></div>
                            <div><span class="v"><?php echo esc_html((string) (int) ($my_row['vote_count'] ?? 0)); ?></span><span class="k"><?php esc_html_e('Votes', 'default'); ?></span></div>
                            <div><span class="v"><?php echo esc_html((string) (int) ($my_row['points_earned'] ?? 0)); ?></span><span class="k"><?php esc_html_e('XP earned', 'default'); ?></span></div>
                            <div><span class="v"><?php echo esc_html((string) (int) (is_array($progress) ? ($progress['streak_current'] ?? 0) : 0)); ?></span><span class="k"><?php esc_html_e('Streak', 'default'); ?></span></div>
                        </div>
                    </section>
                <?php else: ?>
                    <?php echo hw_arena_render_you_strip($progress, $write_url); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php endif; ?>
                <?php if ($rows_alltime): ?>
                    <section class="wp2-card wp2-card--alltime" aria-label="<?php esc_attr_e('All time', 'default'); ?>">
                        <div class="sh">
                            <h2 class="st"><?php esc_html_e('All time', 'default'); ?></h2>
                            <a class="wp2-pill wp2-pill--link" href="<?php echo esc_url(add_query_arg(['hw_arena_view' => 'leaderboard', 'hw_arena_lb' => 'alltime'], hw_arena_url())); ?>" data-hw-arena-nav data-hw-arena-view="leaderboard"><?php esc_html_e('Leaderboard', 'default'); ?> →</a>
                        </div>
                        <div class="wp2-list">
                            <?php foreach (array_slice($rows_alltime, 0, 5) as $row):
                                $at_name = (string) ($row['display_name'] ?? '');
                                ?>
                                <div class="rw">
                                    <span class="wp2-rk sm<?php echo ((int) ($row['rank'] ?? 0)) === 1 ? ' top' : ''; ?>"><?php echo esc_html((string) (int) ($row['rank'] ?? 0)); ?></span>
                                    <div>
                                        <?php if (!empty($row['profile_url'])): ?>
                                            <a class="nm" href="<?php echo esc_url((string) $row['profile_url']); ?>"><?php echo esc_html($at_name); ?></a>
                                        <?php else: ?>
                                            <span class="nm"><?php echo esc_html($at_name); ?></span>
                                        <?php endif; ?>
                                        <div class="rd"><?php echo esc_html(sprintf(_n('%d response', '%d responses', (int) ($row['responses'] ?? 0), 'default'), (int) ($row['responses'] ?? 0))); ?></div>
                                    </div>
                                    <span class="wp2-lv"><?php echo esc_html((string) (int) ($row['vote_count'] ?? 0)); ?><small><?php esc_html_e('votes', 'default'); ?></small></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
                <?php if ($lb_guide_url !== ''): ?>
                    <a class="lnk wp2-aside__guide" href="<?php echo esc_url($lb_guide_url); ?>"><?php esc_html_e('Guidebook', 'default'); ?><?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
                <?php endif; ?>
            </aside>
        </div>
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

    $primary_label = __('Write your response', 'default');
    $primary_url = is_user_logged_in() ? $write_url : wp_login_url($write_url);
    if ($mine && ($mine['status'] ?? '') === 'published') {
        $primary_label = __('View your entry', 'default');
        $primary_url = hw_arena_entry_url((int) $mine['id']);
    } elseif ($mine && ($mine['status'] ?? '') === 'draft') {
        $primary_label = __('Continue your draft', 'default');
        $primary_url = is_user_logged_in() ? $write_url : wp_login_url($write_url);
    } elseif (!is_user_logged_in()) {
        $primary_label = __('Log in to write', 'default');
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
    <div class="wp2-cols"<?php echo ($votes_budget > 0 && $uid) ? ' data-hw-arena-votes-used="' . esc_attr((string) $votes_used) . '" data-hw-arena-votes-budget="' . esc_attr((string) $votes_budget) . '"' : ''; ?>>
        <div class="wp2-main">
            <?php
            $lb_view_url = add_query_arg('hw_arena_view', 'leaderboard', hw_arena_url());
            $ends_ts = ($prompt && !empty($meta['ends_at']) && ($meta['status'] ?? '') === 'active') ? (int) strtotime((string) $meta['ends_at']) : 0;
            $left = $ends_ts > 0 ? max(0, $ends_ts - current_time('timestamp')) : 0;
            $clock_days = (int) floor($left / DAY_IN_SECONDS);
            $clock_hours = (int) floor(($left % DAY_IN_SECONDS) / HOUR_IN_SECONDS);
            $clock_mins = (int) floor(($left % HOUR_IN_SECONDS) / MINUTE_IN_SECONDS);
            ?>
            <?php if ($prompt): ?>
                <section class="wp2-hero" aria-label="<?php esc_attr_e('This week’s prompt', 'default'); ?>">
                    <div class="wp2-hero__main">
                        <div class="wp2-chips">
                            <?php if ($theme !== ''): ?><span class="wp2-chip"><?php echo esc_html($theme); ?></span><?php endif; ?>
                            <span class="wp2-chip"><?php echo esc_html(sprintf(__('%1$d–%2$s words', 'default'), (int) $cfg['min_words'], number_format_i18n((int) $cfg['max_words']))); ?></span>
                            <?php if ($week_label !== ''): ?><span class="wp2-chip"><?php echo esc_html($week_label); ?></span><?php endif; ?>
                            <?php if ($ends_ts <= 0 && $ends_label !== ''): ?><span class="wp2-chip"><?php echo esc_html($ends_label); ?></span><?php endif; ?>
                        </div>
                        <h2 class="wp2-hero__title"><?php echo esc_html(get_the_title($prompt)); ?></h2>
                        <div class="wp2-hero__body"><?php echo wp_kses_post(wpautop($prompt->post_content)); ?></div>
                        <div class="wp2-hero__actions">
                            <a class="cbtn pri" href="<?php echo esc_url($primary_url); ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l1-4L16 5l3 3L8 19z"/><path d="M14 7l3 3"/></svg>
                                <?php echo esc_html($primary_label); ?>
                            </a>
                            <a class="cbtn" href="<?php echo esc_url($lb_view_url); ?>" data-hw-arena-nav data-hw-arena-view="leaderboard"><?php esc_html_e('View leaderboard', 'default'); ?></a>
                        </div>
                    </div>
                    <?php if ($ends_ts > 0 && $left > 0): ?>
                        <div class="wp2-hero__clock" role="timer" aria-label="<?php echo esc_attr($ends_label); ?>">
                            <span class="k"><?php esc_html_e('Closes in', 'default'); ?></span>
                            <div class="wp2-clock">
                                <?php if ($clock_days > 0): ?>
                                    <div><b><?php echo esc_html((string) $clock_days); ?></b><span><?php echo esc_html(_n('day', 'days', $clock_days, 'default')); ?></span></div>
                                    <div><b><?php echo esc_html((string) $clock_hours); ?></b><span><?php echo esc_html(_n('hour', 'hours', $clock_hours, 'default')); ?></span></div>
                                <?php else: ?>
                                    <div><b><?php echo esc_html((string) $clock_hours); ?></b><span><?php echo esc_html(_n('hour', 'hours', $clock_hours, 'default')); ?></span></div>
                                    <div><b><?php echo esc_html((string) $clock_mins); ?></b><span><?php echo esc_html(_n('minute', 'minutes', $clock_mins, 'default')); ?></span></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <section class="wp2-hero" aria-label="<?php esc_attr_e('Weekly Prompt', 'default'); ?>">
                    <div class="wp2-hero__main">
                        <div class="wp2-chips"><span class="wp2-chip"><?php esc_html_e('Weekly Prompt', 'default'); ?></span></div>
                        <h2 class="wp2-hero__title"><?php esc_html_e('No active prompt', 'default'); ?></h2>
                        <div class="wp2-hero__body"><p><?php esc_html_e('Check the archive for past weeks, or come back when the next invitation goes live.', 'default'); ?></p></div>
                        <div class="wp2-hero__actions">
                            <a class="cbtn pri" href="<?php echo esc_url($archive_url); ?>" data-hw-arena-nav data-hw-arena-view="archive"><?php esc_html_e('View archive', 'default'); ?></a>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($prompt): ?>
                <section class="wp2-sec" aria-label="<?php esc_attr_e('Responses', 'default'); ?>">
                    <div class="sh">
                        <h2 class="st"><?php esc_html_e('Responses', 'default'); ?></h2>
                        <div class="shc">
                            <?php if ($subs_total > 0): ?>
                                <span class="wp2-ct" title="<?php echo esc_attr(sprintf(_n('%d response', '%d responses', $subs_total, 'default'), $subs_total)); ?>"><?php echo esc_html((string) $subs_total); ?></span>
                                <div class="seg" role="group" aria-label="<?php esc_attr_e('Sort responses', 'default'); ?>">
                                    <a class="hw-arena__sort<?php echo $sort === 'votes' ? ' on' : ''; ?>" href="<?php echo esc_url($sort_votes_url); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="votes"><?php esc_html_e('Votes', 'default'); ?></a>
                                    <a class="hw-arena__sort<?php echo $sort === 'recent' ? ' on' : ''; ?>" href="<?php echo esc_url($sort_recent_url); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="recent"><?php esc_html_e('Recent', 'default'); ?></a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (!$subs): ?>
                        <p class="meta"><?php esc_html_e('No published responses yet — be the first.', 'default'); ?></p>
                    <?php else: ?>
                        <div class="wp2-rows">
                            <?php
                            $i = 0;
                            foreach ($subs as $sub) {
                                $rank = (($page - 1) * $per_page) + (++$i);
                                echo hw_arena_render_submission_card($sub, $meta, $rank); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            }
                            ?>
                        </div>
                        <?php if ($pages > 1): ?>
                            <nav class="wp2-pg" aria-label="<?php esc_attr_e('Pagination', 'default'); ?>">
                                <?php if ($page > 1): ?>
                                    <a class="btn" href="<?php echo esc_url(add_query_arg(['hw_arena_sort' => $sort, 'hw_arena_page' => $page - 1], $hub_base)); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="<?php echo esc_attr($sort); ?>" data-hw-arena-page="<?php echo esc_attr((string) ($page - 1)); ?>"><?php esc_html_e('Previous', 'default'); ?></a>
                                <?php else: ?>
                                    <button class="btn" type="button" disabled><?php esc_html_e('Previous', 'default'); ?></button>
                                <?php endif; ?>
                                <span><?php echo esc_html(sprintf(__('Page %1$d of %2$d', 'default'), $page, $pages)); ?></span>
                                <?php if ($page < $pages): ?>
                                    <a class="btn" href="<?php echo esc_url(add_query_arg(['hw_arena_sort' => $sort, 'hw_arena_page' => $page + 1], $hub_base)); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="<?php echo esc_attr($sort); ?>" data-hw-arena-page="<?php echo esc_attr((string) ($page + 1)); ?>"><?php esc_html_e('Next', 'default'); ?></a>
                                <?php else: ?>
                                    <button class="btn" type="button" disabled><?php esc_html_e('Next', 'default'); ?></button>
                                <?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>

        <aside class="wp2-aside" aria-label="<?php esc_attr_e('Weekly Prompt sidebar', 'default'); ?>">
            <?php echo hw_arena_render_you_strip($progress, $write_url, $votes_used, $votes_budget); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php echo hw_arena_render_leaderboard_panel($prompt, $meta, $lb_week, []); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

            <section class="wp2-card wp2-card--rules" aria-label="<?php esc_attr_e('What counts as a response', 'default'); ?>">
                <div class="sh"><h2 class="st"><?php esc_html_e('What counts as a response', 'default'); ?></h2></div>
                <ul class="wp2-rules">
                    <li><?php echo esc_html(sprintf(__('%1$d–%2$s words.', 'default'), (int) $cfg['min_words'], number_format_i18n((int) $cfg['max_words']))); ?></li>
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
                    <a class="lnk" href="<?php echo esc_url($guide_url); ?>"><?php esc_html_e('Guidebook: Weekly Prompt', 'default'); ?><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"></path></svg></a>
                <?php endif; ?>
            </section>

            <section class="wp2-card wp2-card--past" aria-label="<?php esc_attr_e('Past prompts', 'default'); ?>">
                <div class="sh">
                    <h2 class="st"><?php esc_html_e('Past prompts', 'default'); ?></h2>
                    <a class="lnk" href="<?php echo esc_url($archive_url); ?>" data-hw-arena-nav data-hw-arena-view="archive"><?php esc_html_e('View full archive', 'default'); ?><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"></path></svg></a>
                </div>
                <?php if (!$past): ?>
                    <p class="meta"><?php esc_html_e('Archive will fill as weeks close.', 'default'); ?></p>
                <?php else: ?>
                    <div class="wp2-list">
                        <?php foreach ($past as $p):
                            $pm = hw_arena_get_prompt_meta((int) $p->ID);
                            $n = (int) ($pm['submission_count'] ?? 0);
                            $past_theme = trim((string) ($pm['theme'] ?? ''));
                            $past_week = hw_arena_week_of_label((string) ($pm['starts_at'] ?? ''), $p);
                            $rd_bits = array_filter([$past_week !== '' ? preg_replace('/^Week of\s+/i', '', $past_week) : '', $past_theme]);
                            ?>
                            <div class="rw wp2-past">
                                <div>
                                    <a class="nm" href="<?php echo esc_url(hw_arena_prompt_archive_url((int) $p->ID)); ?>" data-hw-arena-nav data-hw-arena-view="archive" data-hw-arena-prompt="<?php echo esc_attr((string) (int) $p->ID); ?>"><?php echo esc_html(get_the_title($p)); ?></a>
                                    <?php if ($rd_bits): ?><div class="rd"><?php echo esc_html(implode(' · ', $rd_bits)); ?></div><?php endif; ?>
                                </div>
                                <span class="wp2-lv"><?php echo esc_html((string) $n); ?><small><?php echo esc_html(_n('response', 'responses', $n, 'default')); ?></small></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </aside>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * @param WP_Post|null             $prompt
 * @param array<string,mixed>      $meta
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
    <?php
    $author_id = (int) ($sub['user_id'] ?? 0);
    $initials = '';
    foreach (array_slice(preg_split('/\s+/', trim($name)) ?: [], 0, 2) as $part) {
        $initials .= function_exists('mb_substr') ? mb_strtoupper(mb_substr($part, 0, 1)) : strtoupper(substr($part, 0, 1));
    }
    $submitted_ts = !empty($sub['submitted_at']) ? (int) strtotime((string) $sub['submitted_at']) : 0;
    $entry_words = (int) ($sub['word_count'] ?? 0);
    $by_bits = array_filter([
        $entry_words > 0 ? sprintf(_n('%s word', '%s words', $entry_words, 'default'), number_format_i18n($entry_words)) : '',
        $submitted_ts > 0 ? sprintf(__('Published %s', 'default'), date_i18n('M j', $submitted_ts)) : '',
    ]);
    $entry_week = ($prompt instanceof WP_Post) ? hw_arena_week_of_label((string) ($meta['starts_at'] ?? ''), $prompt) : '';
    $entry_theme = trim((string) ($meta['theme'] ?? ''));
    $cfg_entry = hw_arena_config();
    $budget = max(0, (int) ($cfg_entry['votes_per_user_per_prompt'] ?? 0));
    $used = ($me > 0 && $prompt_id > 0) ? hw_arena_user_vote_count_for_prompt($prompt_id, $me) : 0;
    $more = $prompt_id > 0 ? array_values(array_filter(
        hw_arena_list_submissions($prompt_id, ['per_page' => 5, 'order' => 'votes']),
        static function ($row) use ($submission_id) {
            return (int) ($row['id'] ?? 0) !== (int) $submission_id;
        }
    )) : [];
    $more = array_slice($more, 0, 4);
    $comments_html = '';
    $topic_id = function_exists('hw_arena_ensure_entry_discussion_topic') ? (int) hw_arena_ensure_entry_discussion_topic($submission_id) : 0;
    if (function_exists('hw_community_load_php_render')) {
        hw_community_load_php_render();
    }
    if (function_exists('hw_community_render_topics_panel') && $topic_id > 0) {
        $comments_html = hw_community_render_topics_panel('prompt_entry', $submission_id, [
            'comments_only' => true,
            'force_topic_id' => $topic_id,
            'variant' => 'prompt_entry',
        ]);
    }
    $progress_entry = $me > 0 && function_exists('hw_arena_user_progress_summary') ? hw_arena_user_progress_summary($me) : null;
    ?>
    <div class="wp2-entry hw-arena-entry" data-submission-id="<?php echo esc_attr((string) $submission_id); ?>">
        <p class="hw-arena-entry__crumb wp2-crumb">
            <a href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Weekly Prompt hub', 'default'); ?></a>
            <?php if ($prompt instanceof WP_Post && in_array((string) ($meta['status'] ?? ''), ['closed', 'archived'], true)): ?>
                <span aria-hidden="true">›</span>
                <a href="<?php echo esc_url(hw_arena_prompt_archive_url($prompt_id)); ?>" data-hw-arena-nav data-hw-arena-view="archive" data-hw-arena-prompt="<?php echo esc_attr((string) $prompt_id); ?>"><?php echo esc_html(get_the_title($prompt)); ?></a>
            <?php elseif ($prompt instanceof WP_Post): ?>
                <span aria-hidden="true">›</span>
                <span><?php echo esc_html(get_the_title($prompt)); ?></span>
            <?php endif; ?>
        </p>
        <header class="wp2-ehead">
            <div class="wp2-ehead__main">
                <div class="wp2-chips">
                    <?php if (!empty($sub['featured'])): ?><span class="wp2-chip wp2-chip--ember"><?php esc_html_e('Featured', 'default'); ?></span><?php endif; ?>
                    <?php if ($entry_week !== ''): ?><span class="wp2-chip"><?php echo esc_html($entry_week); ?></span><?php endif; ?>
                    <?php if ($entry_theme !== ''): ?><span class="wp2-chip"><?php echo esc_html($entry_theme); ?></span><?php endif; ?>
                </div>
                <h2 class="wp2-ehead__title hw-arena-entry__title"><?php echo esc_html((string) ($sub['title'] ?: __('Untitled', 'default'))); ?></h2>
                <div class="wp2-ehead__by">
                    <span class="wp2-ini" aria-hidden="true"><?php echo esc_html($initials); ?></span>
                    <div class="wp2-ehead__who">
                        <?php if ($profile_url !== ''): ?>
                            <a class="wp2-ehead__name" href="<?php echo esc_url($profile_url); ?>"><?php echo esc_html($name); ?></a>
                        <?php else: ?>
                            <span class="wp2-ehead__name"><?php echo esc_html($name); ?></span>
                        <?php endif; ?>
                        <?php if ($by_bits): ?><span class="wp2-ehead__meta"><?php echo esc_html(implode(' · ', $by_bits)); ?></span><?php endif; ?>
                    </div>
                    <?php if ($me > 0 && $me !== $author_id): ?>
                        <?php
                        $following_opp = function_exists('hw_user_is_following') && hw_user_is_following($me, $author_id);
                        ?>
                        <span class="hw-arena-entry__follow" data-hw-social-actions data-profile-user="<?php echo esc_attr((string) $opp_id); ?>" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>">
                    <button type="button" class="cbtn cfol<?php echo $following_opp ? ' is-active' : ''; ?>" data-hw-social-follow>
                        <?php echo $following_opp ? esc_html__('Following', 'default') : esc_html__('Follow writer', 'default'); ?>
                    </button>
                </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="wp2-ehead__side">
                <?php echo hw_arena_render_vote_rail($submission_id, (int) ($sub['vote_count'] ?? 0), $voted, $can_vote, $me <= 0); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <div class="wp2-ehead__acts">
                    <?php if ($budget > 0 && $me > 0): ?>
                        <span class="wp2-pill wp2-pill--votes"><?php esc_html_e('Votes used', 'default'); ?> <b data-hw-arena-vote-budget><?php echo esc_html($used . ' / ' . $budget); ?></b></span>
                    <?php endif; ?>
                    <?php if ($me > 0 && $me !== $author_id): ?>
                        <button type="button" class="wp2-link-btn" data-hw-arena-report="<?php echo esc_attr((string) $submission_id); ?>"><?php esc_html_e('Report', 'default'); ?></button>
                    <?php endif; ?>
                </div>
            </div>
        </header>
        <div class="wp2-cols wp2-cols--entry">
            <div class="wp2-main">
                <article class="wp2-prose hw-arena-entry__body">
                    <?php echo wp_kses_post(wpautop((string) ($sub['content'] ?? ''))); ?>
                </article>
                <?php if ($comments_html !== ''): ?>
                    <section class="hw-arena-entry-comments" aria-label="<?php echo esc_attr__('Entry comments', 'default'); ?>">
                        <?php echo $comments_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </section>
                <?php endif; ?>
            </div>
            <aside class="wp2-aside" aria-label="<?php esc_attr_e('Weekly Prompt sidebar', 'default'); ?>">
                <?php if ($more): ?>
                    <section class="wp2-card wp2-card--more" aria-label="<?php esc_attr_e('This week', 'default'); ?>">
                        <div class="sh">
                            <h2 class="st"><?php esc_html_e('This week', 'default'); ?></h2>
                            <a class="wp2-pill wp2-pill--link" href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Hub', 'default'); ?> →</a>
                        </div>
                        <div class="wp2-mini">
                            <?php foreach ($more as $row):
                                $row_id = (int) ($row['id'] ?? 0);
                                $row_user = get_userdata((int) ($row['user_id'] ?? 0));
                                $row_words = (int) ($row['word_count'] ?? 0);
                                $row_voted = $me > 0 && hw_arena_user_voted($row_id, $me);
                                $row_can = $me > 0 && $me !== (int) ($row['user_id'] ?? 0) && (($meta['status'] ?? '') === 'active') && !empty($meta['voting_enabled']);
                                ?>
                                <div class="wp2-mini__row" data-submission-id="<?php echo esc_attr((string) $row_id); ?>">
                                    <div class="wp2-mini__txt">
                                        <a class="nm" href="<?php echo esc_url(hw_arena_entry_url($row_id)); ?>"><?php echo esc_html((string) ($row['title'] ?: __('Untitled', 'default'))); ?></a>
                                        <span class="rd"><?php echo esc_html(trim(($row_user ? $row_user->display_name : __('Writer', 'default')) . ($row_words > 0 ? ' · ' . sprintf(_n('%s word', '%s words', $row_words, 'default'), number_format_i18n($row_words)) : ''))); ?></span>
                                    </div>
                                    <?php echo hw_arena_render_vote_rail($row_id, (int) ($row['vote_count'] ?? 0), $row_voted, $row_can, $me <= 0); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
                <?php echo hw_arena_render_you_strip($progress_entry, add_query_arg('hw_arena_view', 'write', hw_arena_url()), 0, 0, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </aside>
        </div>
    </div>
    <?php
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
    $prompts = hw_arena_list_archive_prompts(50);
    $uid = get_current_user_id();
    $progress = $uid ? hw_arena_user_progress_summary($uid) : null;
    $active = hw_arena_get_active_prompt();
    $active_meta = $active ? hw_arena_get_prompt_meta((int) $active->ID) : [];
    $write_url = add_query_arg('hw_arena_view', 'write', hw_arena_url());
    $total_responses = 0;
    $by_month = [];
    $years = [];
    foreach ($prompts as $p) {
        $m = hw_arena_get_prompt_meta((int) $p->ID);
        $n = (int) ($m['submission_count'] ?? 0);
        $total_responses += $n;
        $ts = !empty($m['ends_at']) ? (int) strtotime((string) $m['ends_at']) : (int) strtotime((string) $p->post_date);
        $lb_rows = json_decode((string) get_post_meta((int) $p->ID, 'hw_prompt_leaderboard_json', true), true);
        $lb_rows = is_array($lb_rows) ? $lb_rows : [];
        $winner = !empty($lb_rows[0]) && is_array($lb_rows[0]) ? $lb_rows[0] : null;
        $mine_rank = 0;
        if ($uid > 0) {
            foreach ($lb_rows as $lb_row) {
                if (is_array($lb_row) && (int) ($lb_row['user_id'] ?? 0) === $uid) {
                    $mine_rank = (int) ($lb_row['rank'] ?? 0);
                    break;
                }
            }
        }
        $wk = hw_arena_week_key_for_prompt((int) $p->ID);
        $month_key = date_i18n('Y-m', $ts);
        $years[date_i18n('Y', $ts)] = true;
        $by_month[$month_key]['label'] = strtoupper(date_i18n('M Y', $ts));
        $by_month[$month_key]['rows'][] = [
            'post' => $p,
            'meta' => $m,
            'n' => $n,
            'ts' => $ts,
            'year' => date_i18n('Y', $ts),
            'week_no' => (int) substr($wk, -2),
            'winner' => $winner,
            'mine_rank' => $mine_rank,
        ];
    }
    $arrow = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg>';
    ?>
    <div class="wp2-arch hw-arena-archive-panel" data-hw-arena-archive>
        <p class="hw-arena-entry__crumb wp2-crumb">
            <a href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Weekly Prompt hub', 'default'); ?></a>
            <span aria-hidden="true">›</span>
            <span><?php esc_html_e('Archive', 'default'); ?></span>
        </p>
        <?php if (!$prompts): ?>
            <section class="wp2-card">
                <div class="hw-arena-empty-state">
                    <span class="hw-arena-empty-state__icon" aria-hidden="true"><?php echo hw_arena_icon('quill'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <p><?php esc_html_e('Archive will fill as weeks close.', 'default'); ?></p>
                </div>
            </section>
        <?php else: ?>
            <div class="wp2-arch__top">
                <section class="wp2-card wp2-arch__sum" aria-label="<?php esc_attr_e('Past weeks', 'default'); ?>">
                    <div class="sh">
                        <h2 class="st"><?php esc_html_e('Past weeks', 'default'); ?></h2>
                        <span class="wp2-pill"><?php echo esc_html((string) count($prompts)); ?></span>
                    </div>
                    <div class="wp2-stats">
                        <div><span class="v"><?php echo esc_html(number_format_i18n(count($prompts))); ?></span><span class="k"><?php esc_html_e('Weeks run', 'default'); ?></span></div>
                        <div><span class="v"><?php echo esc_html(number_format_i18n($total_responses)); ?></span><span class="k"><?php esc_html_e('Responses', 'default'); ?></span></div>
                        <?php if (is_array($progress)): ?>
                            <div><span class="v"><?php echo esc_html(number_format_i18n((int) ($progress['prompts_published'] ?? 0))); ?></span><span class="k"><?php esc_html_e('Your entries', 'default'); ?></span></div>
                            <div><span class="v"><?php echo esc_html(number_format_i18n((int) ($progress['votes_received'] ?? 0))); ?></span><span class="k"><?php esc_html_e('Votes received', 'default'); ?></span></div>
                        <?php endif; ?>
                    </div>
                </section>
                <?php if ($active): ?>
                    <section class="wp2-card wp2-arch__now" aria-label="<?php esc_attr_e('This week', 'default'); ?>">
                        <div class="sh"><h2 class="st"><?php esc_html_e('This week', 'default'); ?></h2></div>
                        <div class="wp2-now">
                            <div class="wp2-now__txt">
                                <span class="wp2-now__kicker"><?php echo esc_html(trim(__('Open now', 'default') . ' · ' . hw_arena_week_of_label((string) ($active_meta['starts_at'] ?? ''), $active))); ?></span>
                                <a class="wp2-now__title" href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php echo esc_html(get_the_title($active)); ?></a>
                                <span class="wp2-now__meta"><?php echo esc_html(implode(' · ', array_filter([
                                    hw_arena_ends_in_label((string) ($active_meta['ends_at'] ?? '')),
                                    sprintf(_n('%d response', '%d responses', (int) ($active_meta['submission_count'] ?? 0), 'default'), (int) ($active_meta['submission_count'] ?? 0)),
                                ]))); ?></span>
                            </div>
                            <a class="cbtn pri" href="<?php echo esc_url($uid ? $write_url : wp_login_url($write_url)); ?>" data-hw-arena-nav data-hw-arena-view="write"><?php esc_html_e('Write', 'default'); ?></a>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
            <section class="wp2-card wp2-arch__list" aria-label="<?php esc_attr_e('Past prompts', 'default'); ?>">
                <div class="wp2-arch__bar">
                    <label class="wp2-search">
                        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="7" cy="7" r="4.5"/><path d="M10.5 10.5 14 14"/></svg>
                        <span class="hw-h3-sr"><?php esc_html_e('Search past prompts', 'default'); ?></span>
                        <input type="search" data-hw-arena-archive-search placeholder="<?php esc_attr_e('Search past prompts', 'default'); ?>" autocomplete="off">
                    </label>
                    <?php if (count($years) > 1): ?>
                        <div class="wp2-yrs" role="group" aria-label="<?php esc_attr_e('Year', 'default'); ?>">
                            <button type="button" class="on" data-hw-arena-archive-year=""><?php esc_html_e('All', 'default'); ?></button>
                            <?php foreach (array_keys($years) as $yr): ?>
                                <button type="button" data-hw-arena-archive-year="<?php echo esc_attr((string) $yr); ?>"><?php echo esc_html((string) $yr); ?></button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="wp2-arch__months">
                    <?php foreach ($by_month as $month): ?>
                        <div class="wp2-month" data-hw-arena-archive-month>
                            <div class="wp2-month__h">
                                <span><?php echo esc_html($month['label']); ?></span>
                                <span><?php echo esc_html(sprintf(_n('%d week', '%d weeks', count($month['rows']), 'default'), count($month['rows']))); ?></span>
                            </div>
                            <?php foreach ($month['rows'] as $r):
                                $p = $r['post'];
                                $m = $r['meta'];
                                $theme = trim((string) ($m['theme'] ?? ''));
                                $winner = $r['winner'];
                                $search_blob = strtolower(trim(get_the_title($p) . ' ' . $theme . ' ' . (is_array($winner) ? (string) ($winner['display_name'] ?? '') : '')));
                                ?>
                                <article class="wp2-arow" data-hw-arena-archive-row data-year="<?php echo esc_attr((string) $r['year']); ?>" data-search="<?php echo esc_attr($search_blob); ?>">
                                    <span class="wp2-arow__no" title="<?php echo esc_attr(sprintf(__('Week %d', 'default'), (int) $r['week_no'])); ?>"><?php echo esc_html((string) $r['week_no']); ?></span>
                                    <div class="wp2-arow__main">
                                        <a class="wp2-arow__title" href="<?php echo esc_url(hw_arena_prompt_archive_url((int) $p->ID)); ?>" data-hw-arena-nav data-hw-arena-view="archive" data-hw-arena-prompt="<?php echo esc_attr((string) (int) $p->ID); ?>"><?php echo esc_html(get_the_title($p)); ?></a>
                                        <div class="wp2-chips">
                                            <?php if ($theme !== ''): ?><span class="wp2-chip"><?php echo esc_html($theme); ?></span><?php endif; ?>
                                            <?php if ((int) $r['mine_rank'] > 0): ?><span class="wp2-chip wp2-chip--ember"><?php echo esc_html(sprintf(__('You · #%d', 'default'), (int) $r['mine_rank'])); ?></span><?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="wp2-arow__n"><b><?php echo esc_html(number_format_i18n((int) $r['n'])); ?></b><span><?php echo esc_html(_n('response', 'responses', (int) $r['n'], 'default')); ?></span></div>
                                    <div class="wp2-arow__closed"><span><?php esc_html_e('Closed', 'default'); ?></span><b><?php echo esc_html(date_i18n('M j', (int) $r['ts'])); ?></b></div>
                                    <div class="wp2-arow__win">
                                        <?php if (is_array($winner) && !empty($winner['display_name'])): ?>
                                            <span class="wp2-ini wp2-ini--sm" aria-hidden="true"><?php echo esc_html(function_exists('mb_substr') ? mb_strtoupper(mb_substr((string) $winner['display_name'], 0, 1)) : strtoupper(substr((string) $winner['display_name'], 0, 1))); ?></span>
                                            <span><b><?php echo esc_html((string) $winner['display_name']); ?></b><em><?php echo esc_html(sprintf(_n('%d vote', '%d votes', (int) ($winner['vote_count'] ?? 0), 'default'), (int) ($winner['vote_count'] ?? 0))); ?></em></span>
                                        <?php endif; ?>
                                    </div>
                                    <a class="lnk wp2-arow__open" href="<?php echo esc_url(hw_arena_prompt_archive_url((int) $p->ID)); ?>" data-hw-arena-nav data-hw-arena-view="archive" data-hw-arena-prompt="<?php echo esc_attr((string) (int) $p->ID); ?>"><?php esc_html_e('Open week', 'default'); ?><?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                    <p class="meta wp2-arch__empty" data-hw-arena-archive-empty hidden><?php esc_html_e('No past prompts match.', 'default'); ?></p>
                </div>
            </section>
        <?php endif; ?>
    </div>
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
    <div class="wp2-arch hw-arena-archive-week">
        <p class="hw-arena-entry__crumb wp2-crumb">
            <a href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Weekly Prompt hub', 'default'); ?></a>
            <span aria-hidden="true">›</span>
            <a href="<?php echo esc_url(add_query_arg('hw_arena_view', 'archive', hw_arena_url())); ?>" data-hw-arena-nav data-hw-arena-view="archive"><?php esc_html_e('Archive', 'default'); ?></a>
            <span aria-hidden="true">›</span>
            <span><?php echo esc_html(get_the_title($prompt)); ?></span>
        </p>
        <section class="wp2-hero wp2-hero--week" aria-label="<?php esc_attr_e('Prompt', 'default'); ?>">
            <div class="wp2-hero__main">
                <div class="wp2-chips">
                    <?php if (!empty($meta['theme'])): ?><span class="wp2-chip"><?php echo esc_html((string) $meta['theme']); ?></span><?php endif; ?>
                    <span class="wp2-chip"><?php echo esc_html(hw_arena_week_of_label((string) ($meta['starts_at'] ?? ''), $prompt)); ?></span>
                    <span class="wp2-chip"><?php echo esc_html(sprintf(_n('%d response', '%d responses', (int) ($meta['submission_count'] ?? 0), 'default'), (int) ($meta['submission_count'] ?? 0))); ?></span>
                </div>
                <h2 class="wp2-hero__title"><?php echo esc_html(get_the_title($prompt)); ?></h2>
                <div class="wp2-hero__body"><?php echo wp_kses_post(wpautop($prompt->post_content)); ?></div>
            </div>
        </section>

        <?php if ($featured): ?>
            <section class="wp2-sec" aria-label="<?php esc_attr_e('Featured winners', 'default'); ?>">
                <div class="sh"><h2 class="st"><?php esc_html_e('Featured winners', 'default'); ?></h2></div>
                <div class="wp2-rows">
                    <?php foreach ($featured as $sub) {
                        echo hw_arena_render_submission_card($sub, $meta); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    } ?>
                </div>
            </section>
        <?php endif; ?>

        <section class="wp2-sec" aria-label="<?php esc_attr_e('Top responses', 'default'); ?>">
            <div class="sh"><h2 class="st"><?php esc_html_e('Top responses', 'default'); ?></h2></div>
            <?php if (!$subs): ?>
                <p class="meta"><?php esc_html_e('No published responses for this week.', 'default'); ?></p>
            <?php else: ?>
                <div class="wp2-rows">
                    <?php foreach ($subs as $sub) {
                        echo hw_arena_render_submission_card($sub, $meta); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    } ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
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
