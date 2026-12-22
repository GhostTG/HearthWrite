<?php
/**
 * Weekly Prompt (Arena) view panels — hub, write, entry, archive.
 * Loaded with HearthWriteArenaRender.php via hw_arena_load_php_render().
 */

if (!defined('ABSPATH')) {
    exit;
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
        : (isset($_GET['hw_arena_sort']) ? sanitize_key(wp_unslash((string) $_GET['hw_arena_sort'])) : 'votes');
    $sort = $sort_raw === 'recent' ? 'recent' : 'votes';
    $page = isset($opts['page']) && (int) $opts['page'] > 0
        ? max(1, (int) $opts['page'])
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param.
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
                <article class="wp2-prose hw-arena-entry__body">
                    <?php echo wp_kses_post(wpautop((string) ($sub['content'] ?? ''))); ?>
                </article>
                <?php
                $author_serial_html = function_exists('hw_arena_render_author_serial_card')
                    ? hw_arena_render_author_serial_card($author_id)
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

/**
 * @param array<string,mixed> $opts
 * @return string
 */
function hw_arena_render_archive_panel($opts = []): string {
    ob_start();
    $opts = is_array($opts) ? $opts : [];
    $focus_id = isset($opts['prompt_id']) ? absint($opts['prompt_id']) : 0;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param.
    if ($focus_id <= 0 && isset($_GET['hw_arena_prompt'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param.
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
 *
 * @param int $prompt_id
 * @return string
 */
function hw_arena_render_archive_week($prompt_id): string {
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

