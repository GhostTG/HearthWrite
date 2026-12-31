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
                'savedGrace' => __('Typo fixes saved', 'default'),
                'voteError' => __('Could not record vote', 'default'),
                'loginRequired' => __('Log in to write or vote', 'default'),
                'reportTitle' => __('Report this entry', 'default'),
                'reportPrompt' => __('Why are you reporting this entry?', 'default'),
                'reportSubmit' => __('Submit report', 'default'),
                'reportDetailsPlaceholder' => __('Optional details for moderators…', 'default'),
                'reportSuccess' => __('Report sent to moderators. Thank you.', 'default'),
                'reportReasons' => [
                    __('Spam or self-promotion', 'default'),
                    __('Harassment or hate speech', 'default'),
                    __('Plagiarism or copied work', 'default'),
                    __('Untagged mature or graphic content', 'default'),
                    __('Off-topic response', 'default'),
                    __('Other', 'default'),
                ],
                'reported' => __('Reported', 'default'),
                'cancel' => __('Cancel', 'default'),
                'withdrawTitle' => __('Withdraw your entry?', 'default'),
                'withdrawBody' => __('Withdrawing removes your entry and its votes from this week’s prompt. You can still write a new draft before the deadline.', 'default'),
                'withdrawConfirm' => __('Withdraw entry', 'default'),
                'withdrawn' => __('Entry withdrawn.', 'default'),
                'expandBusy' => __('Creating draft serial…', 'default'),
                'expandFailed' => __('Could not create draft serial. Try again.', 'default'),
                'alertsOn' => __('Weekly alerts on', 'default'),
                'alertsOff' => __('Notify me each week', 'default'),
                'previewEmpty' => __('Start writing above to see a formatted preview.', 'default'),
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
    $cw_keys = function_exists('hw_arena_sanitize_content_warnings')
        ? hw_arena_sanitize_content_warnings((string) ($sub['content_warnings'] ?? ''))
        : [];
    $cw_opts = function_exists('hw_arena_content_warning_options') ? hw_arena_content_warning_options() : [];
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
                <?php foreach ($cw_keys as $cw_key):
                    if (!isset($cw_opts[$cw_key])) {
                        continue;
                    }
                    ?>
                    <span class="wp2-cw-pill"><?php echo esc_html($cw_opts[$cw_key]); ?></span>
                <?php endforeach; ?>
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
        <div class="wp2-toast-host" data-hw-arena-toasts aria-live="polite" aria-atomic="true"></div>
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

require_once __DIR__ . '/HearthWriteArenaRenderSections.php';
