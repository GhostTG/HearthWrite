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
            // Soft-nav into an entry adds this sheet on demand (comment chrome).
            'communityCss' => is_readable($dir . '/CSS/HearthWriteCommunity.css')
                ? add_query_arg('ver', (string) filemtime($dir . '/CSS/HearthWriteCommunity.css'), $uri . '/CSS/HearthWriteCommunity' . (is_readable($dir . '/CSS/HearthWriteCommunity.min.css') && !(defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) ? '.min' : '') . '.css')
                : '',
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
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param.
    if ($entry_id <= 0 && isset($_GET['hw_arena_entry'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param.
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
 * @return string
 */
function hw_arena_render_vote_rail($submission_id, $count, $voted = false, $can_vote = false, $guest = false): string {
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
                <?php if (function_exists('hw_pack_icon_html')) : ?>
                    <?php echo hw_pack_icon_html((string) $b['name'], 'cap-stat__icon', 16); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php else : ?>
                    <img class="hw-pack-icon cap-stat__icon" src="<?php echo esc_url($src); ?>" alt="" width="16" height="16" decoding="async" aria-hidden="true" />
                <?php endif; ?>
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

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param.
    $raw_view = $atts['view'] ?: (isset($_GET['hw_arena_view']) ? sanitize_key(wp_unslash((string) $_GET['hw_arena_view'])) : 'hub');
    $view = sanitize_key((string) $raw_view);
    if (!in_array($view, ['hub', 'write', 'archive', 'entry', 'leaderboard'], true)) {
        $view = 'hub';
    }
    // Entry comments use community chrome. Other Arena views do not.
    if ($view === 'entry' && !wp_style_is('hw-community', 'enqueued')) {
        $community_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteCommunity.css';
        if (is_readable($community_css)) {
            wp_enqueue_style(
                'hw-community',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteCommunity.css',
                ['hw-arena'],
                (string) filemtime($community_css)
            );
        }
    }

    $lb_url = add_query_arg('hw_arena_view', 'leaderboard', hw_arena_url());
    $write_url = add_query_arg('hw_arena_view', 'write', hw_arena_url());
    $archive_url = add_query_arg('hw_arena_view', 'archive', hw_arena_url());
    $hub_url = hw_arena_url();
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query params for view rendering.
    $body = hw_arena_render_view_body($view, [
        'sort' => isset($_GET['hw_arena_sort']) ? sanitize_key(wp_unslash((string) $_GET['hw_arena_sort'])) : '',
        'page' => isset($_GET['hw_arena_page']) ? absint($_GET['hw_arena_page']) : 0,
        'prompt_id' => isset($_GET['hw_arena_prompt']) ? absint($_GET['hw_arena_prompt']) : 0,
        'entry_id' => isset($_GET['hw_arena_entry']) ? absint($_GET['hw_arena_entry']) : 0,
    ]);
    // phpcs:enable WordPress.Security.NonceVerification.Recommended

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
 * @param bool                     $compact
 * @return string
 */
function hw_arena_render_you_strip($progress, $write_url = '', $votes_used = 0, $votes_budget = 0, $compact = false): string {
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
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param.
    $scope = (isset($_GET['hw_arena_lb']) && sanitize_key(wp_unslash((string) $_GET['hw_arena_lb'])) === 'alltime') ? 'alltime' : 'week';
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

/**
 * Weekly Prompt -> Story funnel: compact clay card linking to the entry writer's
 * top published serial (highest popularity score, falling back to most recent).
 * Returns empty string when the writer has no published story.
 *
 * @param int $author_id
 * @return string
 */
function hw_arena_render_author_serial_card($author_id): string {
    $author_id = absint($author_id);
    if ($author_id <= 0 || !post_type_exists('story')) {
        return '';
    }
    $q = new WP_Query([
        'post_type' => 'story',
        'post_status' => 'publish',
        'author' => $author_id,
        'posts_per_page' => 1,
        'no_found_rows' => true,
        'meta_key' => 'hw_popularity_score',
        'orderby' => ['meta_value_num' => 'DESC', 'date' => 'DESC'],
    ]);
    $story_post = !empty($q->posts) ? $q->posts[0] : null;
    if (!$story_post instanceof WP_Post) {
        $q_recent = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'author' => $author_id,
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'orderby' => 'date',
            'order' => 'DESC',
        ]);
        $story_post = !empty($q_recent->posts) ? $q_recent->posts[0] : null;
    }
    if (!$story_post instanceof WP_Post) {
        return '';
    }

    $story_id = (int) $story_post->ID;
    $story_url = add_query_arg('ref', 'weekly_prompt', (string) get_permalink($story_id));
    $title = (string) get_the_title($story_id);
    $cover_url = (string) get_the_post_thumbnail_url($story_id, 'medium');
    $genres = wp_get_object_terms($story_id, 'genre', ['fields' => 'names']);
    $genre = (is_array($genres) && !empty($genres)) ? (string) $genres[0] : '';
    $chapters = (int) get_post_meta($story_id, 'hw_story_published_chapter_count', true);
    $rating = (float) get_post_meta($story_id, 'rating_weighted', true);
    $synopsis = function_exists('hw_story_synopsis_text')
        ? wp_trim_words(wp_strip_all_tags((string) hw_story_synopsis_text($story_id)), 24, '…')
        : wp_trim_words(wp_strip_all_tags((string) get_the_excerpt($story_id)), 24, '…');
    $author_name = (string) get_the_author_meta('display_name', $author_id);

    $meta_bits = array_filter([
        $genre,
        $chapters > 0 ? sprintf(_n('%s chapter', '%s chapters', $chapters, 'default'), number_format_i18n($chapters)) : '',
        $rating > 0 ? number_format_i18n($rating, 1) . ' ★' : '',
    ]);

    ob_start();
    ?>
    <aside class="wp2-card hw-arena-author-serial" aria-label="<?php echo esc_attr(sprintf(__('More by %s', 'default'), $author_name ?: __('this writer', 'default'))); ?>">
        <div class="hw-arena-author-serial__row">
            <?php if ($cover_url !== ''): ?>
                <a class="hw-arena-author-serial__cover" href="<?php echo esc_url($story_url); ?>">
                    <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($title); ?>" loading="lazy" />
                </a>
            <?php endif; ?>
            <div class="hw-arena-author-serial__body">
                <span class="wp2-pill"><?php echo esc_html(sprintf(__('Serial by %s', 'default'), $author_name ?: __('this writer', 'default'))); ?></span>
                <h3 class="hw-arena-author-serial__title">
                    <a href="<?php echo esc_url($story_url); ?>"><?php echo esc_html($title); ?></a>
                </h3>
                <?php if (!empty($meta_bits)): ?>
                    <p class="hw-arena-author-serial__meta"><?php echo esc_html(implode(' · ', $meta_bits)); ?></p>
                <?php endif; ?>
                <?php if ($synopsis !== ''): ?>
                    <p class="hw-arena-author-serial__desc"><?php echo esc_html($synopsis); ?></p>
                <?php endif; ?>
            </div>
            <div class="hw-arena-author-serial__cta">
                <a class="cbtn pri" href="<?php echo esc_url($story_url); ?>"><?php esc_html_e('Start reading', 'default'); ?></a>
            </div>
        </div>
    </aside>
    <?php
    return (string) ob_get_clean();
}
