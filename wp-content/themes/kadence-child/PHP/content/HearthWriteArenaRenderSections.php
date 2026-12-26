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

