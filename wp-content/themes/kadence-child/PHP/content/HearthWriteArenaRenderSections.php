<?php
/**
 * Split module from HearthWriteArenaRender.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Full Leaderboard tab — This week + All time.
 *
 * @param WP_Post|null             $prompt
 * @param array<string,mixed>      $meta
 * @param array<string,mixed>|null $progress
 * @return mixed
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

/**
 * @return mixed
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

/**
 * Weekly Prompt -> Story funnel: compact clay card linking to the entry writer's
 * author-selected linked_story_id (when published) or top published serial.
 * Returns empty string when the writer has no published story.
 *
 * @param int $author_id
 * @param int $linked_story_id
 * @return string
 */
function hw_arena_render_author_serial_card($author_id, $linked_story_id = 0): string {
    $author_id = absint($author_id);
    $linked_story_id = absint($linked_story_id);
    if ($author_id <= 0 || !post_type_exists('story')) {
        return '';
    }
    $story_post = null;
    if ($linked_story_id > 0) {
        $cand = get_post($linked_story_id);
        if ($cand instanceof WP_Post
            && $cand->post_type === 'story'
            && $cand->post_status === 'publish'
            && (int) $cand->post_author === $author_id) {
            $story_post = $cand;
        }
    }
    if (!$story_post instanceof WP_Post) {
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
    }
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
    $born_badge = hw_arena_born_from_prompt_badge_html($story_id);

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
                <div class="wp2-chips">
                    <span class="wp2-pill"><?php echo esc_html(sprintf(__('Serial by %s', 'default'), $author_name ?: __('this writer', 'default'))); ?></span>
                    <?php if ($born_badge !== ''): echo $born_badge; endif; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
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

/**
 * Paginated archive of past Weekly Prompt weeks.
 *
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
    $page = isset($opts['page']) && (int) $opts['page'] > 0
        ? max(1, (int) $opts['page'])
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param.
        : max(1, isset($_GET['hw_arena_page']) ? absint($_GET['hw_arena_page']) : 1);
    if ($focus_id > 0) {
        echo hw_arena_render_archive_week($focus_id, $page); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        return (string) ob_get_clean();
    }
    $per_page = 12;
    $total_weeks = function_exists('hw_arena_count_archive_prompts') ? hw_arena_count_archive_prompts() : 0;
    $pages = $total_weeks > 0 ? (int) ceil($total_weeks / $per_page) : 1;
    if ($page > $pages) {
        $page = $pages;
    }
    $prompts = hw_arena_list_archive_prompts($per_page, $page);
    if ($total_weeks <= 0 && $prompts) {
        $total_weeks = count($prompts);
    }
    $uid = get_current_user_id();
    $progress = $uid ? hw_arena_user_progress_summary($uid) : null;
    $active = hw_arena_get_active_prompt();
    $active_meta = $active ? hw_arena_get_prompt_meta((int) $active->ID) : [];
    $write_url = add_query_arg('hw_arena_view', 'write', hw_arena_url());
    $archive_base = add_query_arg('hw_arena_view', 'archive', hw_arena_url());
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
                        <span class="wp2-pill"><?php echo esc_html((string) $total_weeks); ?></span>
                    </div>
                    <div class="wp2-stats">
                        <div><span class="v"><?php echo esc_html(number_format_i18n($total_weeks)); ?></span><span class="k"><?php esc_html_e('Weeks run', 'default'); ?></span></div>
                        <div><span class="v"><?php echo esc_html(number_format_i18n($total_responses)); ?></span><span class="k"><?php esc_html_e('Responses (page)', 'default'); ?></span></div>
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
                <?php if ($pages > 1): ?>
                    <nav class="wp2-pg" aria-label="<?php esc_attr_e('Archive pagination', 'default'); ?>">
                        <?php if ($page > 1): ?>
                            <a class="btn" href="<?php echo esc_url(add_query_arg('hw_arena_page', $page - 1, $archive_base)); ?>" data-hw-arena-nav data-hw-arena-view="archive" data-hw-arena-page="<?php echo esc_attr((string) ($page - 1)); ?>"><?php esc_html_e('Previous', 'default'); ?></a>
                        <?php else: ?>
                            <button class="btn" type="button" disabled><?php esc_html_e('Previous', 'default'); ?></button>
                        <?php endif; ?>
                        <span><?php echo esc_html(sprintf(__('Page %1$d of %2$d', 'default'), $page, $pages)); ?></span>
                        <?php if ($page < $pages): ?>
                            <a class="btn" href="<?php echo esc_url(add_query_arg('hw_arena_page', $page + 1, $archive_base)); ?>" data-hw-arena-nav data-hw-arena-view="archive" data-hw-arena-page="<?php echo esc_attr((string) ($page + 1)); ?>"><?php esc_html_e('Next', 'default'); ?></a>
                        <?php else: ?>
                            <button class="btn" type="button" disabled><?php esc_html_e('Next', 'default'); ?></button>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Closed week detail: prompt + featured winners + paginated responses (no 12-entry cutoff).
 *
 * @param int $prompt_id
 * @param int $page
 * @return string
 */
function hw_arena_render_archive_week($prompt_id, $page = 1): string {
    $prompt_id = (int) $prompt_id;
    $page = max(1, (int) $page);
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
    $per_page = 12;
    $subs_total = hw_arena_count_submissions($prompt_id);
    $pages = $subs_total > 0 ? (int) ceil($subs_total / $per_page) : 1;
    if ($page > $pages) {
        $page = $pages;
    }
    $subs = hw_arena_list_submissions($prompt_id, ['per_page' => $per_page, 'page' => $page, 'order' => 'votes']);
    if ($subs && function_exists('hw_arena_hydrate_comment_counts')) {
        $subs = hw_arena_hydrate_comment_counts($subs);
    }
    $featured = ($page === 1 && function_exists('hw_arena_list_featured_submissions'))
        ? hw_arena_list_featured_submissions($prompt_id, 6)
        : [];
    if ($featured && function_exists('hw_arena_hydrate_comment_counts')) {
        $featured = hw_arena_hydrate_comment_counts($featured);
    }
    $week_base = hw_arena_prompt_archive_url($prompt_id);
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
                    <span class="wp2-chip"><?php echo esc_html(sprintf(_n('%d response', '%d responses', $subs_total, 'default'), $subs_total)); ?></span>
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

        <section class="wp2-sec" aria-label="<?php esc_attr_e('All responses', 'default'); ?>">
            <div class="sh">
                <h2 class="st"><?php esc_html_e('Responses', 'default'); ?></h2>
                <?php if ($subs_total > 0): ?><span class="wp2-ct"><?php echo esc_html((string) $subs_total); ?></span><?php endif; ?>
            </div>
            <?php if (!$subs): ?>
                <p class="meta"><?php esc_html_e('No published responses for this week.', 'default'); ?></p>
            <?php else: ?>
                <div class="wp2-rows">
                    <?php
                    $idx = 0;
                    foreach ($subs as $sub) {
                        $rank = (($page - 1) * $per_page) + (++$idx);
                        echo hw_arena_render_submission_card($sub, $meta, $rank); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    }
                    ?>
                </div>
                <?php if ($pages > 1): ?>
                    <nav class="wp2-pg" aria-label="<?php esc_attr_e('Week responses pagination', 'default'); ?>">
                        <?php if ($page > 1): ?>
                            <a class="btn" href="<?php echo esc_url(add_query_arg('hw_arena_page', $page - 1, $week_base)); ?>" data-hw-arena-nav data-hw-arena-view="archive" data-hw-arena-prompt="<?php echo esc_attr((string) $prompt_id); ?>" data-hw-arena-page="<?php echo esc_attr((string) ($page - 1)); ?>"><?php esc_html_e('Previous', 'default'); ?></a>
                        <?php else: ?>
                            <button class="btn" type="button" disabled><?php esc_html_e('Previous', 'default'); ?></button>
                        <?php endif; ?>
                        <span><?php echo esc_html(sprintf(__('Page %1$d of %2$d', 'default'), $page, $pages)); ?></span>
                        <?php if ($page < $pages): ?>
                            <a class="btn" href="<?php echo esc_url(add_query_arg('hw_arena_page', $page + 1, $week_base)); ?>" data-hw-arena-nav data-hw-arena-view="archive" data-hw-arena-prompt="<?php echo esc_attr((string) $prompt_id); ?>" data-hw-arena-page="<?php echo esc_attr((string) ($page + 1)); ?>"><?php esc_html_e('Next', 'default'); ?></a>
                        <?php else: ?>
                            <button class="btn" type="button" disabled><?php esc_html_e('Next', 'default'); ?></button>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
    <?php
    return (string) ob_get_clean();
}

