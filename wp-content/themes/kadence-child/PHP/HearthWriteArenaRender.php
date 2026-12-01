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
 * Existing entry-discussion reply count (no topic create). 0 when none.
 *
 * @param int $submission_id
 */
function hw_arena_entry_reply_count($submission_id): int {
    $submission_id = (int) $submission_id;
    if ($submission_id <= 0 || !function_exists('hw_community_table')) {
        return 0;
    }
    global $wpdb;
    $t = (string) hw_community_table('hw_community_topics');
    if ($t === '') {
        return 0;
    }
    $n = $wpdb->get_var($wpdb->prepare(
        "SELECT reply_count FROM {$t} WHERE scope_type = %s AND scope_id = %d ORDER BY id ASC LIMIT 1",
        'prompt_entry',
        $submission_id
    ));
    return max(0, (int) $n);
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
    $comments = isset($sub['comment_count']) || isset($sub['reply_count'])
        ? max(0, (int) ($sub['comment_count'] ?? $sub['reply_count'] ?? 0))
        : hw_arena_entry_reply_count($sid);
    $rank = max(0, (int) $rank);
    $rk_class = 'wp2-rk' . ($rank > 0 && $rank <= 3 ? ' top' : '');
    ob_start();
    ?>
    <article class="wp2-row" data-submission-id="<?php echo esc_attr((string) $sid); ?>">
        <?php if ($rank > 0): ?>
            <span class="<?php echo esc_attr($rk_class); ?>" aria-hidden="true"><?php echo esc_html((string) $rank); ?></span>
        <?php else: ?>
            <span class="wp2-rk" aria-hidden="true">·</span>
        <?php endif; ?>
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
            <div class="ua"><?php echo esc_html(sprintf(__('by %s', 'default'), $name)); ?></div>
            <?php if ($opening !== ''): ?>
                <p class="wp2-op"><a href="<?php echo esc_url($entry_url); ?>">“<?php echo esc_html($opening); ?>”</a></p>
            <?php endif; ?>
            <?php echo hw_arena_render_cap_stats($votes, $words, $comments); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
        <div class="wp2-ra">
            <?php if ($can_vote): ?>
                <button type="button" class="btn wp2-vote<?php echo $voted ? ' pri is-active' : ''; ?>"
                        data-hw-arena-vote="<?php echo esc_attr((string) $sid); ?>"
                        aria-pressed="<?php echo $voted ? 'true' : 'false'; ?>">
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="M8 2.5 13 8.5H10v5H6v-5H3z"/></svg>
                    <?php echo $voted ? esc_html__('Voted', 'default') : esc_html__('Vote', 'default'); ?>
                </button>
            <?php elseif (!$me): ?>
                <a class="btn wp2-vote" href="<?php echo esc_url(wp_login_url(hw_arena_url())); ?>"><?php esc_html_e('Log in to vote', 'default'); ?></a>
            <?php endif; ?>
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
function hw_arena_render_you_strip($progress, $write_url = '', $votes_used = 0, $votes_budget = 0) {
    if (!is_user_logged_in() || !is_array($progress)) {
        return '';
    }
    $streak = (int) ($progress['streak_current'] ?? 0);
    $published = (int) ($progress['prompts_published'] ?? 0);
    $votes_recv = (int) ($progress['votes_received'] ?? 0);
    $profile_url = function_exists('hw_profile_url_for_user')
        ? hw_profile_url_for_user(get_current_user_id())
        : '';
    $votes_used = max(0, (int) $votes_used);
    $votes_budget = max(0, (int) $votes_budget);
    ob_start();
    ?>
    <section class="wp2-card" aria-label="<?php esc_attr_e('Your week', 'default'); ?>">
        <div class="sh">
            <h2 class="st"><?php esc_html_e('Your week', 'default'); ?></h2>
            <?php if ($write_url !== '' && $published <= 0): ?>
                <a class="lnk" href="<?php echo esc_url($write_url); ?>" data-hw-arena-nav data-hw-arena-view="write"><?php esc_html_e('Write first response', 'default'); ?><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"></path></svg></a>
            <?php elseif ($profile_url !== ''): ?>
                <a class="lnk" href="<?php echo esc_url($profile_url); ?>"><?php esc_html_e('Profile', 'default'); ?><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"></path></svg></a>
            <?php endif; ?>
        </div>
        <div class="wp2-facts">
            <div>
                <span class="v">
                    <?php if ($streak > 0): ?>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="var(--h3-accent)" d="M12 2c.8 4 6 6.2 6 11.6A6 6 0 0 1 12 19.6a6 6 0 0 1-6-6c0-2.8 1.6-4.2 2.8-5.8.4 2 1.2 3 2.2 3.5C10.6 8 11 5 12 2z"/></svg>
                    <?php endif; ?>
                    <?php echo esc_html((string) $streak); ?>
                </span>
                <span class="k"><?php esc_html_e('Streak', 'default'); ?></span>
            </div>
            <div>
                <span class="v"><?php echo esc_html((string) $published); ?></span>
                <span class="k"><?php esc_html_e('Responses', 'default'); ?></span>
            </div>
            <div>
                <span class="v"><?php echo esc_html((string) $votes_recv); ?></span>
                <span class="k"><?php esc_html_e('Votes received', 'default'); ?></span>
            </div>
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
    <section class="wp2-card" aria-label="<?php esc_attr_e('Leaderboard', 'default'); ?>"
             data-hw-arena-leaderboard
             data-prompt-id="<?php echo esc_attr((string) $prompt_id); ?>">
        <div class="sh">
            <h2 class="st"><?php esc_html_e('Leaderboard', 'default'); ?></h2>
            <a class="lnk" href="<?php echo esc_url($lb_url); ?>" data-hw-arena-nav data-hw-arena-view="leaderboard"><?php esc_html_e('Full board', 'default'); ?><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"></path></svg></a>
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
            <?php if ($prompt): ?>
                <section class="pband pband--tall" aria-label="<?php esc_attr_e('This week’s prompt', 'default'); ?>">
                    <div class="pb1">
                        <span class="ptag"><?php esc_html_e('This week’s invitation', 'default'); ?></span>
                        <?php if ($theme !== ''): ?><span class="ptime"><?php echo esc_html($theme); ?></span><?php endif; ?>
                        <?php if ($week_label !== ''): ?><span class="ptime"><?php echo esc_html($week_label); ?></span><?php endif; ?>
                    </div>
                    <div class="pb2">
                        <h2 class="ptitle"><?php echo esc_html(get_the_title($prompt)); ?></h2>
                        <div class="pexcerpt"><?php echo wp_kses_post(wpautop($prompt->post_content)); ?></div>
                    </div>
                    <div class="pbf">
                        <div class="pchips">
                            <?php if ($ends_label !== ''): ?><span><?php echo esc_html($ends_label); ?></span><?php endif; ?>
                            <span><?php echo esc_html(sprintf(__('%1$d–%2$s words', 'default'), (int) $cfg['min_words'], number_format_i18n((int) $cfg['max_words']))); ?></span>
                            <?php if ($votes_budget > 0): ?><span><?php echo esc_html(sprintf(__('Up to %d votes', 'default'), $votes_budget)); ?></span><?php endif; ?>
                        </div>
                        <div class="pb3">
                            <a class="pbtn" href="<?php echo esc_url($primary_url); ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l1-4L16 5l3 3L8 19z"/><path d="M14 7l3 3"/></svg>
                                <?php echo esc_html($primary_label); ?>
                            </a>
                            <a class="plk" href="<?php echo esc_url($archive_url); ?>" data-hw-arena-nav data-hw-arena-view="archive"><?php esc_html_e('View archive', 'default'); ?><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"></path></svg></a>
                        </div>
                    </div>
                </section>
            <?php else: ?>
                <section class="pband pband--tall" aria-label="<?php esc_attr_e('Weekly Prompt', 'default'); ?>">
                    <div class="pb1"><span class="ptag"><?php esc_html_e('Weekly Prompt', 'default'); ?></span></div>
                    <div class="pb2">
                        <h2 class="ptitle"><?php esc_html_e('No active prompt', 'default'); ?></h2>
                        <div class="pexcerpt"><p><?php esc_html_e('Check the archive for past weeks, or come back when the next invitation goes live.', 'default'); ?></p></div>
                    </div>
                    <div class="pbf">
                        <div class="pchips"></div>
                        <div class="pb3">
                            <a class="plk" href="<?php echo esc_url($archive_url); ?>" data-hw-arena-nav data-hw-arena-view="archive"><?php esc_html_e('View archive', 'default'); ?><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"></path></svg></a>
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
                                <span class="wp2-ct"><?php echo esc_html(sprintf(_n('%d response', '%d responses', $subs_total, 'default'), $subs_total)); ?></span>
                                <div class="seg" role="group" aria-label="<?php esc_attr_e('Sort responses', 'default'); ?>">
                                    <a class="hw-arena__sort<?php echo $sort === 'votes' ? ' on' : ''; ?>" href="<?php echo esc_url($sort_votes_url); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="votes"><?php esc_html_e('Top votes', 'default'); ?></a>
                                    <a class="hw-arena__sort<?php echo $sort === 'recent' ? ' on' : ''; ?>" href="<?php echo esc_url($sort_recent_url); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="recent"><?php esc_html_e('Newest', 'default'); ?></a>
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

            <section class="wp2-card" aria-label="<?php esc_attr_e('What counts as a response', 'default'); ?>">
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

            <section class="wp2-card" aria-label="<?php esc_attr_e('Past prompts', 'default'); ?>">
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
