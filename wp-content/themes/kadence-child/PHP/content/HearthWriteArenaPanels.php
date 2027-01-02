<?php
/**
 * Weekly Prompt (Arena) view panels — hub, write, entry, archive.
 * Loaded with HearthWriteArenaRender.php via hw_arena_load_php_render().
 */

if (!defined('ABSPATH')) {
    exit;
}
if (is_readable(__DIR__ . '/HearthWriteArenaPromote.php')) {
    require_once __DIR__ . '/HearthWriteArenaPromote.php';
}

/**
 * @param WP_Post|null             $prompt
 * @param array<string,mixed>      $meta
 * @param array<string,mixed>|null $mine
 * @param array<string,mixed>|null $progress
 * @param array<string,mixed>      $opts Optional: sort, page
 * @return string
 */
function hw_arena_render_hub_panel($prompt, $meta, $mine, $progress, $opts = []): string {
    $cfg = hw_arena_config();
    $write_url = add_query_arg('hw_arena_view', 'write', hw_arena_url());
    $archive_url = add_query_arg('hw_arena_view', 'archive', hw_arena_url());
    $past = hw_arena_list_archive_prompts(3);
    $opts = is_array($opts) ? $opts : [];
    $sort_raw = isset($opts['sort']) && (string) $opts['sort'] !== ''
        ? sanitize_key((string) $opts['sort'])
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param.
        : (isset($_GET['hw_arena_sort']) ? sanitize_key(wp_unslash((string) $_GET['hw_arena_sort'])) : 'fair');
    $sort = in_array($sort_raw, ['fair', 'votes', 'recent'], true) ? $sort_raw : 'fair';
    $page = isset($opts['page']) && (int) $opts['page'] > 0
        ? max(1, (int) $opts['page'])
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param.
        : max(1, isset($_GET['hw_arena_page']) ? absint($_GET['hw_arena_page']) : 1);
    $per_page = 12;
    $subs_total = $prompt ? hw_arena_count_submissions((int) $prompt->ID) : 0;
    $pages = $subs_total > 0 ? (int) ceil($subs_total / $per_page) : 1;
    if ($page > $pages) {
        $page = $pages;
    }
    $subs = $prompt
        ? hw_arena_list_submissions((int) $prompt->ID, [
            'per_page' => $per_page,
            'page' => $page,
            'order' => $sort,
        ])
        : [];
    if ($subs && function_exists('hw_arena_hydrate_comment_counts')) {
        $subs = hw_arena_hydrate_comment_counts($subs);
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
    $sort_fair_url = add_query_arg(['hw_arena_sort' => 'fair'], $hub_base);
    $sort_votes_url = add_query_arg(['hw_arena_sort' => 'votes'], $hub_base);
    $sort_recent_url = add_query_arg(['hw_arena_sort' => 'recent'], $hub_base);
    $alerts_on = $uid > 0 && (string) get_user_meta($uid, 'hw_arena_prompt_alerts', true) === '1';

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
                            <button type="button"
                                    class="cbtn wp2-alert-btn<?php echo $alerts_on ? ' is-active' : ''; ?>"
                                    data-hw-arena-alerts-toggle
                                    aria-pressed="<?php echo $alerts_on ? 'true' : 'false'; ?>">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                                <span data-hw-arena-alerts-label><?php echo $alerts_on ? esc_html__('Weekly alerts on', 'default') : esc_html__('Notify me each week', 'default'); ?></span>
                            </button>
                        </div>
                    </div>
                    <?php if ($ends_ts > 0 && $left > 0): ?>
                        <div class="wp2-hero__clock" role="timer" aria-label="<?php echo esc_attr($ends_label); ?>">
                            <span class="k"><svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="8" r="6"/><path d="M8 4.8V8l2.2 1.4"/></svg><?php esc_html_e('Closes in', 'default'); ?></span>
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
                                    <a class="hw-arena__sort<?php echo $sort === 'fair' ? ' on' : ''; ?>" href="<?php echo esc_url($sort_fair_url); ?>" title="<?php esc_attr_e('Surfaces entries needing votes first in a fair daily shuffle', 'default'); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="fair"><?php esc_html_e('Fair Shuffle', 'default'); ?></a>
                                    <a class="hw-arena__sort<?php echo $sort === 'votes' ? ' on' : ''; ?>" href="<?php echo esc_url($sort_votes_url); ?>" data-hw-arena-nav data-hw-arena-view="hub" data-hw-arena-sort="votes"><?php esc_html_e('Top Votes', 'default'); ?></a>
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
                                $rank = $sort === 'votes' ? (($page - 1) * $per_page) + (++$i) : 0;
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
                    <li><?php esc_html_e('One published entry per writer — 15-minute typo grace window after submit.', 'default'); ?></li>
                    <?php if ($require_submit): ?>
                        <li><?php esc_html_e('Publish your response before voting on others.', 'default'); ?></li>
                    <?php endif; ?>
                    <?php if ($votes_budget > 0): ?>
                        <li><?php echo esc_html(sprintf(__('Up to %d votes per week (you can move them).', 'default'), $votes_budget)); ?></li>
                    <?php endif; ?>
                    <li><?php esc_html_e('Use the Content Warnings checkboxes to flag mature themes or spoilers.', 'default'); ?></li>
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
 * @return string
 */
function hw_arena_render_write_panel($prompt, $meta, $mine): string {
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
    $uid = get_current_user_id();
    $sid = $mine ? (int) $mine['id'] : 0;
    $title = $mine ? (string) $mine['title'] : '';
    $content = $mine ? (string) $mine['content'] : '';
    $status = $mine ? (string) $mine['status'] : 'draft';
    $grace = ($status === 'published' && function_exists('hw_arena_can_edit_published'))
        ? hw_arena_can_edit_published($mine, (string) ($meta['status'] ?? ''))
        : ['allowed' => false, 'seconds_left' => 0, 'grace_minutes' => 15];
    $grace_edit = !empty($grace['allowed']);
    $frozen = ($status === 'published') && !$grace_edit;
    $grace_mins = $grace_edit ? max(1, (int) ceil(((int) $grace['seconds_left']) / 60)) : 0;
    $cw_options = function_exists('hw_arena_content_warning_options') ? hw_arena_content_warning_options() : [];
    $cw_selected = ($mine && function_exists('hw_arena_sanitize_content_warnings'))
        ? hw_arena_sanitize_content_warnings((string) ($mine['content_warnings'] ?? ''))
        : [];
    $linked_story_id = $mine ? (int) ($mine['linked_story_id'] ?? 0) : 0;
    $user_stories = function_exists('hw_arena_get_user_stories') ? hw_arena_get_user_stories($uid) : [];
    ?>
    <section class="hw-arena-panel hw-arena-write"
             data-hw-arena-write
             data-prompt-id="<?php echo esc_attr((string) $prompt->ID); ?>"
             data-submission-id="<?php echo esc_attr((string) $sid); ?>"
             data-min-words="<?php echo esc_attr((string) ($cfg['min_words'] ?? 50)); ?>"
             data-max-words="<?php echo esc_attr((string) ($cfg['max_words'] ?? 2500)); ?>"
             data-frozen="<?php echo $frozen ? '1' : '0'; ?>"
             data-edit-mode="<?php echo $grace_edit ? 'grace' : 'draft'; ?>">
        <div class="hw-arena-write__chip">
            <p class="hw-arena-write__kicker"><?php esc_html_e('This week’s invitation', 'default'); ?></p>
            <div class="hw-arena-write__chip-body"><?php echo wp_kses_post(wpautop($prompt->post_content)); ?></div>
            <?php if (!empty($meta['ends_at'])): ?>
                <span class="hw-arena-write__chip-meta"><?php echo esc_html(hw_arena_ends_in_label((string) $meta['ends_at']) ?: sprintf(__('Deadline: %s', 'default'), $meta['ends_at'])); ?></span>
            <?php endif; ?>
        </div>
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
                <p><?php esc_html_e('Your entry is published and frozen for this week. You can still vote on other writers or expand your entry into a serial.', 'default'); ?></p>
                <div class="wp2-entry-owner-bar">
                    <a class="hw-arena-btn hw-arena-btn--primary" href="<?php echo esc_url(hw_arena_entry_url($sid)); ?>"><?php esc_html_e('Read your entry', 'default'); ?></a>
                    <a class="hw-arena-btn hw-arena-btn--ghost" href="<?php echo esc_url(hw_arena_url()); ?>" data-hw-arena-nav data-hw-arena-view="hub"><?php esc_html_e('Back to hub', 'default'); ?></a>
                    <button type="button" class="hw-arena-btn hw-arena-btn--ghost wp2-btn-danger" data-hw-arena-withdraw="<?php echo esc_attr((string) $sid); ?>"><?php esc_html_e('Withdraw entry', 'default'); ?></button>
                </div>
            </div>
        <?php else: ?>
            <?php if ($grace_edit): ?>
                <div class="wp2-grace-bar" role="status">
                    <span><?php echo esc_html(sprintf(_n('Typo edit window open — about %d minute left before your entry freezes.', 'Typo edit window open — about %d minutes left before your entry freezes.', $grace_mins, 'default'), $grace_mins)); ?></span>
                    <button type="button" class="wp2-link-btn wp2-link-btn--danger" data-hw-arena-withdraw="<?php echo esc_attr((string) $sid); ?>"><?php esc_html_e('Withdraw entry', 'default'); ?></button>
                </div>
            <?php endif; ?>
            <form class="hw-arena-write__form" autocomplete="off">
                <label class="hw-arena-field">
                    <span><?php esc_html_e('Title', 'default'); ?></span>
                    <input type="text" name="title" maxlength="120" value="<?php echo esc_attr($title); ?>" required>
                </label>
                <div class="hw-arena-field">
                    <div class="wp2-fmt-head">
                        <span><?php esc_html_e('Your response', 'default'); ?></span>
                        <div class="wp2-fmt-bar" role="toolbar" aria-label="<?php esc_attr_e('Formatting', 'default'); ?>">
                            <button type="button" class="wp2-fmt-btn" data-hw-arena-fmt="bold" title="<?php esc_attr_e('Bold (Ctrl+B)', 'default'); ?>"><strong>B</strong></button>
                            <button type="button" class="wp2-fmt-btn" data-hw-arena-fmt="italic" title="<?php esc_attr_e('Italic (Ctrl+I)', 'default'); ?>"><em>I</em></button>
                            <button type="button" class="wp2-fmt-btn" data-hw-arena-fmt="scene" title="<?php esc_attr_e('Insert scene break', 'default'); ?>">***</button>
                            <button type="button" class="wp2-fmt-btn wp2-fmt-btn--preview" data-hw-arena-preview-toggle aria-pressed="false"><?php esc_html_e('Preview', 'default'); ?></button>
                        </div>
                    </div>
                    <textarea name="content" rows="16" required><?php echo esc_textarea($content); ?></textarea>
                    <div class="wp2-write-preview wp2-prose" data-hw-arena-preview hidden></div>
                </div>
                <?php if ($cw_options): ?>
                    <fieldset class="wp2-cw-fieldset">
                        <legend><?php esc_html_e('Content warnings (optional)', 'default'); ?></legend>
                        <div class="wp2-cw-grid">
                            <?php foreach ($cw_options as $cw_key => $cw_label): ?>
                                <label class="wp2-cw-opt">
                                    <input type="checkbox" name="content_warnings[]" value="<?php echo esc_attr($cw_key); ?>" <?php checked(in_array($cw_key, $cw_selected, true)); ?>>
                                    <span><?php echo esc_html($cw_label); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                <?php endif; ?>
                <?php if ($user_stories): ?>
                    <label class="hw-arena-field">
                        <span><?php esc_html_e('Featured serial beneath your entry (optional)', 'default'); ?></span>
                        <select name="linked_story_id">
                            <option value="0"><?php esc_html_e('Automatic (your top published serial)', 'default'); ?></option>
                            <?php foreach ($user_stories as $st):
                                $st_suffix = ($st['status'] ?? '') !== 'publish' ? ' (' . __('Draft', 'default') . ')' : '';
                                ?>
                                <option value="<?php echo esc_attr((string) (int) $st['id']); ?>" <?php selected($linked_story_id, (int) $st['id']); ?>>
                                    <?php echo esc_html((string) $st['title'] . $st_suffix); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <div class="hw-arena-write__toolbar">
                    <div class="hw-arena-write__toolbar-meta">
                        <span class="hw-arena-write__words" data-hw-arena-words>0</span>
                        <span class="hw-arena-write__status" data-hw-arena-status><?php echo esc_html($grace_edit ? __('grace window', 'default') : $status); ?></span>
                    </div>
                    <div class="hw-arena-write__toolbar-actions">
                        <?php if (!$grace_edit): ?>
                            <button type="button" class="hw-arena-btn hw-arena-btn--ghost" data-hw-arena-save><?php esc_html_e('Save draft', 'default'); ?></button>
                        <?php endif; ?>
                        <button type="submit" class="hw-arena-btn hw-arena-btn--primary" data-hw-arena-submit>
                            <?php echo $grace_edit ? esc_html__('Save typo fixes', 'default') : esc_html__('Submit', 'default'); ?>
                        </button>
                    </div>
                </div>
                <p class="hw-arena-write__hint">
                    <?php echo esc_html(sprintf(__('%1$d–%2$d words. You have a %3$d-minute typo grace window after submitting.', 'default'), (int) $cfg['min_words'], (int) $cfg['max_words'], (int) ($cfg['edit_grace_minutes'] ?? 15))); ?>
                </p>
            </form>
        <?php endif; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * Full entry reader for a published submission.
 *
 * @param int $submission_id
 * @return string
 */
function hw_arena_render_entry_panel($submission_id): string {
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
    $is_owner = $me > 0 && $me === $author_id;
    $prompt_active = ($meta['status'] ?? '') === 'active';
    $owner_grace = ($is_owner && $prompt_active && function_exists('hw_arena_can_edit_published'))
        ? hw_arena_can_edit_published($sub, 'active')
        : ['allowed' => false, 'seconds_left' => 0];
    $owner_grace_mins = !empty($owner_grace['allowed']) ? max(1, (int) ceil(((int) $owner_grace['seconds_left']) / 60)) : 0;
    $linked_story_id = (int) ($sub['linked_story_id'] ?? 0);
    $expanded_story_url = '';
    if ($is_owner && $linked_story_id > 0
        && get_post_type($linked_story_id) === 'story'
        && get_post_status($linked_story_id) !== 'trash'
        && (int) get_post_meta($linked_story_id, 'hw_born_from_submission_id', true) === $submission_id) {
        $expanded_story_url = function_exists('hw_arena_studio_manage_story_url')
            ? hw_arena_studio_manage_story_url($linked_story_id)
            : add_query_arg(['hw_dashboard' => 'manage', 'story_id' => $linked_story_id], home_url('/studio/'));
    }
    $entry_cw_keys = function_exists('hw_arena_sanitize_content_warnings')
        ? hw_arena_sanitize_content_warnings((string) ($sub['content_warnings'] ?? ''))
        : [];
    $entry_cw_opts = function_exists('hw_arena_content_warning_options') ? hw_arena_content_warning_options() : [];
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
                    <?php foreach ($entry_cw_keys as $cw_key):
                        if (!isset($entry_cw_opts[$cw_key])) {
                            continue;
                        }
                        ?>
                        <span class="wp2-cw-pill"><?php echo esc_html($entry_cw_opts[$cw_key]); ?></span>
                    <?php endforeach; ?>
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
                        <span class="hw-arena-entry__follow" data-hw-social-actions data-profile-user="<?php echo esc_attr((string) $author_id); ?>" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>">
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
                <?php if ($is_owner): ?>
                    <div class="wp2-card wp2-entry-owner-card">
                        <div class="wp2-entry-owner-bar">
                            <?php
                            if (function_exists('hw_arena_promote_owner_button_html')) {
                                echo hw_arena_promote_owner_button_html($submission_id, $sub); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            } elseif ($expanded_story_url !== '') {
                                echo '<a class="cbtn" href="' . esc_url($expanded_story_url) . '">' . esc_html__('Open draft story in Studio', 'default') . '</a>';
                            } else {
                                echo '<button type="button" class="cbtn" data-hw-arena-promote="' . esc_attr((string) $submission_id) . '">' . esc_html__('Grow into a Story', 'default') . '</button>';
                            }
                            ?>
                            <?php if ($owner_grace_mins > 0): ?>
                                <a class="cbtn" href="<?php echo esc_url(add_query_arg('hw_arena_view', 'write', hw_arena_url())); ?>" data-hw-arena-nav data-hw-arena-view="write"><?php echo esc_html(sprintf(_n('Edit typos (%d min left)', 'Edit typos (%d min left)', $owner_grace_mins, 'default'), $owner_grace_mins)); ?></a>
                            <?php endif; ?>
                            <?php if ($prompt_active): ?>
                                <button type="button" class="cbtn wp2-btn-danger" data-hw-arena-withdraw="<?php echo esc_attr((string) $submission_id); ?>"><?php esc_html_e('Withdraw entry', 'default'); ?></button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
                <article class="wp2-prose hw-arena-entry__body">
                    <?php echo function_exists('hw_arena_format_entry_html') ? hw_arena_format_entry_html((string) ($sub['content'] ?? '')) : wp_kses_post(wpautop((string) ($sub['content'] ?? ''))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </article>
                <?php
                $author_serial_html = function_exists('hw_arena_render_author_serial_card')
                    ? hw_arena_render_author_serial_card($author_id, $linked_story_id)
                    : '';
                if ($author_serial_html !== '') {
                    echo $author_serial_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                }
                ?>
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

