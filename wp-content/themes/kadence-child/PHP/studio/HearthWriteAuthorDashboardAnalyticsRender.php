<?php
/**
 * Studio Analytics panel — clay layout for Overview, Audience, Retention, Chapters, Reception.
 *
 * Chart SVG lives in HearthWriteAuthorDashboardAnalyticsCharts.php.
 *
 * @see docs/author-dashboard.md
 */
if (!defined('ABSPATH')) {
    exit;
}

$hw_ad_analytics_charts = __DIR__ . '/HearthWriteAuthorDashboardAnalyticsCharts.php';
if (is_readable($hw_ad_analytics_charts)) {
    require_once $hw_ad_analytics_charts;
}
$hw_ad_deep_render = __DIR__ . '/HearthWriteAnalyticsDeepRender.php';
if (is_readable($hw_ad_deep_render)) {
    require_once $hw_ad_deep_render;
}

if (!function_exists('hw_ad_an_icon')) {
    function hw_ad_an_icon(string $name): void {
        if (function_exists('hw_icon')) {
            echo hw_icon($name, 'hw-author-dash__icon');
        }
    }
}

if (!function_exists('hw_ad_an_url')) {
    /**
     * @param array<string,int|string> $extra
     */
    function hw_ad_an_url(int $story_id, int $days, string $tab, array $extra = []): string {
        $days = hw_ad_studio_range_day($days);
        $range_param = function_exists('hw_ad_studio_range_param') ? hw_ad_studio_range_param($days) : (string) $days;
        $query = array_merge([
            'hw_analytics_tab' => sanitize_key($tab),
            'hw_range' => $range_param,
        ], $extra);
        if ($story_id > 0) {
            $query['hw_story'] = $story_id;
        }
        return function_exists('hw_ad_analytics_panel_url') ? hw_ad_analytics_panel_url($query) : '';
    }
}

if (!function_exists('hw_ad_an_query_key')) {
    function hw_ad_an_query_key(string $key, string $fallback): string {
        $raw = filter_input(INPUT_GET, $key);
        if (!is_string($raw) || $raw === '') {
            return $fallback;
        }
        $clean = sanitize_key($raw);
        return $clean !== '' ? $clean : $fallback;
    }
}

if (!function_exists('hw_ad_an_delta_html')) {
    function hw_ad_an_delta_html(string $label, string $direction): string {
        if ($label === '') {
            return '';
        }
        $class = function_exists('hw_ad_analytics_delta_class')
            ? hw_ad_analytics_delta_class($direction)
            : 'ap-flat';
        return '<span class="ap-d ' . esc_attr($class) . '">' . esc_html($label) . '</span>';
    }
}

if (!function_exists('hw_ad_an_track')) {
    function hw_ad_an_track(float $pct, string $hue): string {
        $pct = max(0.0, min(100.0, $pct));
        return '<span class="ap-track ' . esc_attr(sanitize_html_class($hue)) . '" aria-hidden="true"><b style="width:' . esc_attr(hw_ad_analytics_num($pct)) . '%"></b></span>';
    }
}

if (!function_exists('hw_ad_an_empty')) {
    function hw_ad_an_empty(string $message): string {
        return '<p class="hw-an-empty">' . esc_html($message) . '</p>';
    }
}

if (!function_exists('hw_ad_render_analytics_chapters_ledger')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_ad_render_analytics_chapters_ledger(array $ctx): string {
        $story_id = (int) ($ctx['story_id'] ?? 0);
        $rows = ($story_id > 0 && function_exists('hw_ad_analytics_chapter_ledger_rows'))
            ? hw_ad_analytics_chapter_ledger_rows($story_id)
            : [];
        ob_start();
        ?>
        <section class="lib-slab ap-card v6-c s12">
            <div class="md-well">
                <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Chapter Ledger', 'default'); ?></h3></div></header>
                <?php if ($rows === []) : ?>
                    <?php echo hw_ad_an_empty(__('No published chapters to ledger yet.', 'default')); ?>
                <?php else : ?>
                    <div class="ap-tw">
                        <table class="ap-tb v6-tb">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('#', 'default'); ?></th>
                                    <th><?php esc_html_e('Chapter', 'default'); ?></th>
                                    <th><?php esc_html_e('Opens', 'default'); ?></th>
                                    <th><?php esc_html_e('Complete', 'default'); ?></th>
                                    <th><?php esc_html_e('Continue', 'default'); ?></th>
                                    <th><?php esc_html_e('Avg read', 'default'); ?></th>
                                    <th><?php esc_html_e('Comments', 'default'); ?></th>
                                    <th><?php esc_html_e('Signal', 'default'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($rows as $row) :
                                if (!is_array($row)) {
                                    continue;
                                }
                                $flag = (string) ($row['flag'] ?? '');
                                $klass = $flag === 'hot_drop' ? 'hot' : ($flag === 'strong_hold' ? 'hold' : '');
                                $opens = $row['opens'] ?? null;
                                $complete = $row['completion_pct'] ?? null;
                                $cont = $row['continue_pct'] ?? null;
                                $avg = $row['avg_read_min'] ?? null;
                                $edit = (string) ($row['edit_url'] ?? '');
                                ?>
                                <tr class="<?php echo esc_attr($klass); ?>">
                                    <td><?php echo esc_html((string) ($row['number'] ?? '')); ?></td>
                                    <td class="ch">
                                        <span><?php echo esc_html((string) ($row['title'] ?? '')); ?></span>
                                        <?php if ($edit !== '') : ?>
                                            <a class="ap-link" href="<?php echo esc_url($edit); ?>"><?php esc_html_e('Edit', 'default'); ?></a>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $opens === null ? '—' : esc_html(number_format_i18n((int) $opens)); ?></td>
                                    <td><?php echo $complete === null ? '—' : esc_html(number_format_i18n((float) $complete, 0) . '%'); ?></td>
                                    <td><?php echo $cont === null ? '—' : esc_html(number_format_i18n((float) $cont, 0) . '%'); ?></td>
                                    <td><?php echo $avg === null ? '—' : esc_html(sprintf(
                                        /* translators: %s: minutes */
                                        __('%s min', 'default'),
                                        number_format_i18n((int) $avg)
                                    )); ?></td>
                                    <td><?php echo esc_html(number_format_i18n((int) ($row['comments'] ?? 0))); ?></td>
                                    <td>
                                        <?php if ($flag === 'hot_drop') : ?>
                                            <span class="md-chip t-bad"><?php esc_html_e('Hot drop', 'default'); ?></span>
                                        <?php elseif ($flag === 'strong_hold') : ?>
                                            <span class="md-chip t-strong"><?php esc_html_e('Strong hold', 'default'); ?></span>
                                        <?php else : ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_ad_render_analytics_workspace_tab')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_ad_render_analytics_workspace_tab(string $tab, array $ctx): string {
        $tab = function_exists('hw_ad_analytics_normalize_tab_slug')
            ? hw_ad_analytics_normalize_tab_slug($tab)
            : sanitize_key($tab);
        $story_id = (int) ($ctx['story_id'] ?? 0);
        $days = (int) (($ctx['timeframe']['days'] ?? 30));
        ob_start();
        if ($tab === 'readers' && function_exists('hw_ad_render_audience_tab_panel')) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped HTML from internal analytics renderer.
            echo hw_ad_render_audience_tab_panel($ctx);
        } elseif ($tab === 'chapters') {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped HTML from internal analytics renderer.
            echo hw_ad_render_analytics_chapters_ledger($ctx);
            if (function_exists('hw_ad_deep_render_chapters_slabs')) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped HTML from internal deep analytics renderer.
                echo hw_ad_deep_render_chapters_slabs($story_id);
            }
        } elseif ($tab === 'retention') {
            $chapter_numbers = function_exists('hw_ad_analytics_published_chapter_numbers')
                ? hw_ad_analytics_published_chapter_numbers($story_id)
                : [];
            $rates = [
                1 => 0.0,
                        2 => (float) get_post_meta($story_id, 'hw_retention_chapter_2_rate', true),
                        3 => (float) get_post_meta($story_id, 'hw_retention_chapter_3_rate', true),
                        5 => (float) get_post_meta($story_id, 'hw_retention_chapter_5_rate', true),
                        10 => (float) get_post_meta($story_id, 'hw_retention_chapter_10_rate', true),
            ];
                            $c1 = (int) get_post_meta($story_id, 'hw_retention_chapter_1_count', true);
                            $c2 = (int) get_post_meta($story_id, 'hw_retention_chapter_2_count', true);
                            $c5 = (int) get_post_meta($story_id, 'hw_retention_chapter_5_count', true);
                            $completed = (int) get_post_meta($story_id, 'hw_story_completed_reader_count', true);
            if ($c1 > 0 && $rates[2] <= 0.0 && $c2 > 0) {
                $rates[2] = ($c2 / $c1) * 100.0;
            }
            if ($c1 > 0 && $rates[5] <= 0.0 && $c5 > 0) {
                $rates[5] = ($c5 / $c1) * 100.0;
            }
            $rate_stored = [];
            foreach ([2, 3, 5, 10] as $chapter) {
                $rate_stored[$chapter] = $story_id > 0 && metadata_exists('post', $story_id, 'hw_retention_chapter_' . $chapter . '_rate');
            }
            $later = false;
            foreach ([2, 3, 5, 10] as $chapter) {
                if (empty($chapter_numbers[$chapter])) {
                    continue;
                }
                if ($rates[$chapter] > 0.0 || !empty($rate_stored[$chapter])) {
                    $later = true;
                    break;
                }
            }
            if ($later && $c1 > 0 && !empty($chapter_numbers[1])) {
                $rates[1] = 100.0;
            }
            $points = [];
            $labels = [1 => __('C1', 'default'), 2 => __('C2', 'default'), 3 => __('C3', 'default'), 5 => __('C5', 'default'), 10 => __('C10', 'default')];
            foreach ([1, 2, 3, 5, 10] as $chapter) {
                if (empty($chapter_numbers[$chapter])) {
                    continue;
                }
                if ($chapter === 1 && $rates[1] <= 0.0) {
                    continue;
                }
                if ($chapter !== 1 && $rates[$chapter] <= 0.0 && empty($rate_stored[$chapter])) {
                    continue;
                }
                if ((float) $rates[$chapter] < 0.0) {
                    continue;
                }
                $points[] = [
                    'label' => $labels[$chapter],
                    'value' => (float) $rates[$chapter],
                    'tip' => $labels[$chapter] . ' · ' . number_format_i18n((float) $rates[$chapter], 0) . '%',
                ];
            }
            $sessions = function_exists('hw_ad_analytics_session_snapshot')
                ? hw_ad_analytics_session_snapshot($story_id)
                : ['avg_seconds' => null, 'avg_chapters' => null, 'total_sessions' => null];
            $timing = function_exists('hw_ad_analytics_update_timing_snapshot')
                ? hw_ad_analytics_update_timing_snapshot($story_id)
                : ['weekday_avg_min' => null, 'weekend_avg_min' => null, 'stronger' => null];
            $drops = function_exists('hw_ad_analytics_chapter_dropoff_rows')
                ? hw_ad_analytics_chapter_dropoff_rows($story_id, 4)
                : [];
            $bands = function_exists('hw_ad_analytics_length_bands')
                ? hw_ad_analytics_length_bands($story_id)
                : [];
            $weekday = $timing['weekday_avg_min'] ?? null;
            $weekend = $timing['weekend_avg_min'] ?? null;
            $max_min = 0.0;
            if (is_numeric($weekday)) {
                $max_min = max($max_min, (float) $weekday);
            }
            if (is_numeric($weekend)) {
                $max_min = max($max_min, (float) $weekend);
            }
            ?>
            <section class="lib-slab ap-card v6-c s8">
                <div class="md-well">
                    <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Retention Curve', 'default'); ?></h3></div></header>
                    <?php
                    echo function_exists('hw_ad_analytics_area_chart')
                        ? hw_ad_analytics_area_chart($points, [
                            'aria' => __('Retention by chapter', 'default'),
                            'empty' => __('Not enough chapter-to-chapter retention yet.', 'default'),
                            'hue' => 'hu-info',
                            'modifier' => 'ap-ch--retention',
                            'percent' => true,
                        ])
                        : hw_ad_an_empty(__('Not enough chapter-to-chapter retention yet.', 'default'));
                    if ($c1 > 0 && $completed > 0) :
                        $done_pct = ($completed / $c1) * 100.0;
                        ?>
                        <p class="v6-done">
                            <span><?php esc_html_e('Completed story', 'default'); ?></span>
                            <b><?php echo esc_html(number_format_i18n($completed)); ?></b>
                            <span><?php echo esc_html(sprintf(
                                /* translators: 1: percent, 2: chapter-1 openers */
                                __('%1$s%% of %2$s who opened chapter 1', 'default'),
                                number_format_i18n($done_pct, 0),
                                number_format_i18n($c1)
                            )); ?></span>
                        </p>
                    <?php endif; ?>
                </div>
            </section>
            <section class="lib-slab ap-card v6-c s4">
                <div class="md-well">
                    <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Sessions', 'default'); ?></h3></div></header>
                    <?php if ($sessions['avg_seconds'] === null && $sessions['avg_chapters'] === null && $weekday === null && $weekend === null) : ?>
                        <?php echo hw_ad_an_empty(__('Not enough session data yet.', 'default')); ?>
                    <?php else : ?>
                        <ul class="ap-meters">
                            <?php if ($sessions['avg_seconds'] !== null) : ?>
                                <li>
                                    <div class="mh"><span><?php esc_html_e('Avg session', 'default'); ?></span><em><?php echo esc_html(sprintf(
                                        /* translators: %s: minutes */
                                        __('%s min', 'default'),
                                        number_format_i18n(((float) $sessions['avg_seconds']) / 60.0, 0)
                                    )); ?></em></div>
                                </li>
                            <?php endif; ?>
                            <?php if ($sessions['avg_chapters'] !== null) : ?>
                                <li>
                                    <div class="mh"><span><?php esc_html_e('Chapters / session', 'default'); ?></span><em><?php echo esc_html(number_format_i18n((float) $sessions['avg_chapters'], 1)); ?></em></div>
                                </li>
                            <?php endif; ?>
                        </ul>
                        <?php if ($weekday !== null || $weekend !== null) : ?>
                            <div class="v6-wk">
                                <div class="ap-cmp">
                                    <?php if (is_numeric($weekday)) : ?>
                                        <div class="cr"><span><?php esc_html_e('Weekday', 'default'); ?></span><?php echo hw_ad_an_track($max_min > 0 ? ((float) $weekday / $max_min) * 100.0 : 0.0, 'hu-info'); ?><em><?php echo esc_html(number_format_i18n((float) $weekday, 0)); ?></em></div>
                                    <?php endif; ?>
                                    <?php if (is_numeric($weekend)) : ?>
                                        <div class="cr"><span><?php esc_html_e('Weekend', 'default'); ?></span><?php echo hw_ad_an_track($max_min > 0 ? ((float) $weekend / $max_min) * 100.0 : 0.0, 'hu-ember'); ?><em><?php echo esc_html(number_format_i18n((float) $weekend, 0)); ?></em></div>
                                    <?php endif; ?>
                                </div>
                                <?php if (($timing['stronger'] ?? '') === 'weekend') : ?>
                                    <p class="hw-an-note"><?php esc_html_e('Weekend sessions run longer.', 'default'); ?></p>
                                <?php elseif (($timing['stronger'] ?? '') === 'weekday') : ?>
                                    <p class="hw-an-note"><?php esc_html_e('Weekday sessions run longer.', 'default'); ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>
            <section class="lib-slab ap-card v6-c s6">
                <div class="md-well">
                    <header class="ap-h v6-h">
                        <div class="ap-ht"><h3><?php esc_html_e('Highest Drop-Off', 'default'); ?></h3></div>
                        <a class="ap-link" href="<?php echo esc_url(hw_ad_an_url($story_id, $days, 'chapters')); ?>"><?php esc_html_e('Open ledger', 'default'); ?><?php echo hw_ad_analytics_link_arrow(); ?></a>
                    </header>
                    <?php if ($drops === []) : ?>
                        <?php echo hw_ad_an_empty(__('No chapter has enough opens to rank drop-off.', 'default')); ?>
                    <?php else : ?>
                        <ul class="v6-drops">
                            <?php foreach ($drops as $drop) :
                                if (!is_array($drop)) {
                                    continue;
                                }
                                ?>
                                <li>
                                    <strong><?php echo esc_html('#' . (string) ($drop['number'] ?? '')); ?></strong>
                                    <span class="t"><?php echo esc_html((string) ($drop['title'] ?? '')); ?></span>
                                    <?php echo hw_ad_an_track((float) ($drop['drop_pct'] ?? 0), 'hu-bad'); ?>
                                    <b><?php echo esc_html(number_format_i18n((float) ($drop['drop_pct'] ?? 0), 0) . '%'); ?></b>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </section>
            <section class="lib-slab ap-card v6-c s6">
                <div class="md-well">
                    <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Chapter Length vs Completion', 'default'); ?></h3></div></header>
                    <?php if ($bands === []) : ?>
                        <?php echo hw_ad_an_empty(__('Not enough chapters in two length bands yet.', 'default')); ?>
                    <?php else : ?>
                        <div class="ap-bands">
                            <?php foreach ($bands as $band) :
                                if (!is_array($band) || $band['avg_completion'] === null) {
                                    continue;
                                }
                                ?>
                                <div class="cr">
                                    <span><?php echo esc_html((string) ($band['label'] ?? '')); ?></span>
                                    <?php echo hw_ad_an_track((float) $band['avg_completion'], 'hu-gold'); ?>
                                    <em><?php echo esc_html(number_format_i18n((float) $band['avg_completion'], 0) . '%'); ?></em>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
            <?php
            if (function_exists('hw_ad_deep_render_retention_slabs')) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped HTML from internal deep analytics renderer.
                echo hw_ad_deep_render_retention_slabs($story_id, $days);
            }
            ?>
            <?php
        } elseif ($tab === 'reception') {
            $display = function_exists('hw_ratings_public_display') ? hw_ratings_public_display($story_id) : [];
            $display = is_array($display) ? $display : [];
            $rating_count = (int) ($display['count'] ?? 0);
            $rating_score = (float) ($display['score'] ?? 0);
            $rating_conf = (float) ($display['confidence'] ?? 0);
            $conf_label = '';
            if ($rating_count > 0) {
                if ($rating_conf < 0.45) {
                    $conf_label = __('Early', 'default');
                } elseif ($rating_conf < 0.75) {
                    $conf_label = __('Developing', 'default');
                } else {
                    $conf_label = __('Stable', 'default');
                }
            }
            $recommend = null;
            if ($story_id > 0 && metadata_exists('post', $story_id, 'recommend_percent')) {
                $recommend = (float) get_post_meta($story_id, 'recommend_percent', true);
            }
            $stars = function_exists('hw_ad_analytics_rating_star_buckets')
                ? hw_ad_analytics_rating_star_buckets($story_id)
                : null;
            $buckets = (is_array($stars) && !empty($stars['buckets'])) ? (array) $stars['buckets'] : [];
            $star_max = 0;
            foreach ($buckets as $count) {
                $star_max = max($star_max, (int) $count);
            }
            $breakdown = is_array($display['breakdown'] ?? null) ? $display['breakdown'] : [];
            $cat_defs = [
                'story' => __('Story', 'default'),
                'characters' => __('Characters', 'default'),
                'worldbuilding' => __('Worldbuilding', 'default'),
                'writing' => __('Writing', 'default'),
                'pacing' => __('Pacing', 'default'),
            ];
            $fan = is_array($ctx['fan'] ?? null) ? $ctx['fan'] : [];
            $fan_score = isset($fan['fan_score']) && is_numeric($fan['fan_score']) ? (float) $fan['fan_score'] : null;
            $fan_meters = [
                ['label' => __('Fan Loyalty', 'default'), 'value' => $fan['fan_loyalty'] ?? null],
                ['label' => __('Fan Strength', 'default'), 'value' => $fan['fan_strength'] ?? null],
                ['label' => __('Topic activity', 'default'), 'value' => $fan['community_engagement'] ?? null],
            ];
            $reviews = function_exists('hw_ad_analytics_story_review_rows')
                ? hw_ad_analytics_story_review_rows($story_id, 12)
                : [];
            $review_total = function_exists('hw_review_all_handles') ? count((array) hw_review_all_handles($story_id)) : count($reviews);
            $story = is_array($ctx['story'] ?? null) ? $ctx['story'] : [];
            $permalink = (string) ($story['permalink'] ?? ($story_id > 0 ? (string) get_permalink($story_id) : ''));
            ?>
            <section class="lib-slab ap-card v6-c s4">
                <div class="md-well">
                    <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Overall Rating', 'default'); ?></h3></div></header>
                    <?php if ($rating_count <= 0) : ?>
                        <?php echo hw_ad_an_empty(__('No ratings yet.', 'default')); ?>
                    <?php else : ?>
                        <div class="v6-rh">
                            <p class="sc"><strong><?php echo esc_html(number_format_i18n($rating_score, 1)); ?></strong><span>/5</span></p>
                            <ul class="ap-rows">
                                <li><i class="hu-gold"></i><span><?php esc_html_e('Ratings', 'default'); ?></span><b><?php echo esc_html(number_format_i18n($rating_count)); ?></b></li>
                                <li><i class="hu-info"></i><span><?php esc_html_e('Reviews', 'default'); ?></span><b><?php echo esc_html(number_format_i18n($review_total)); ?></b></li>
                                <?php if ($recommend !== null) : ?>
                                    <li><i class="hu-ok"></i><span><?php esc_html_e('Recommend', 'default'); ?></span><b><?php echo esc_html(number_format_i18n($recommend, 0) . '%'); ?></b></li>
                                <?php endif; ?>
                                <?php if ($conf_label !== '') : ?>
                                    <li><i class="hu-ember"></i><span><?php esc_html_e('Confidence', 'default'); ?></span><b><?php echo esc_html($conf_label); ?></b></li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
            <section class="lib-slab ap-card v6-c s4">
                <div class="md-well">
                    <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Rating Distribution', 'default'); ?></h3></div></header>
                    <?php if ($star_max <= 0) : ?>
                        <?php echo hw_ad_an_empty(__('No star distribution yet.', 'default')); ?>
                    <?php else : ?>
                        <div class="ap-hist v6-hist" role="img" aria-label="<?php esc_attr_e('Star rating distribution', 'default'); ?>">
                            <?php foreach ([5, 4, 3, 2, 1] as $star) :
                                $count = (int) ($buckets[$star] ?? 0);
                                $h = (int) round(($count / $star_max) * 100);
                                ?>
                                <div class="col">
                                    <em><?php echo esc_html(number_format_i18n($count)); ?></em>
                                    <span class="tr"><b style="--h:<?php echo esc_attr((string) $h); ?>%"></b></span>
                                    <span><?php echo esc_html((string) $star); ?>★</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
            <section class="lib-slab ap-card v6-c s4">
                <div class="md-well">
                    <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Category Scores', 'default'); ?></h3></div></header>
                    <?php
                    $shown_cat = false;
                    echo '<div class="ap-cat">';
                    foreach ($cat_defs as $key => $label) {
                        $cat = is_array($breakdown[$key] ?? null) ? $breakdown[$key] : [];
                        $cnt = (int) ($cat['count'] ?? 0);
                        $val = (float) ($cat['weighted'] ?? ($cat['raw'] ?? 0));
                        if ($cnt <= 0 || $val <= 0) {
                            continue;
                        }
                        $shown_cat = true;
                        echo '<div class="cr"><span>' . esc_html($label) . '</span>'
                            . hw_ad_an_track(($val / 5.0) * 100.0, 'hu-gold')
                            . '<em>' . esc_html(number_format_i18n($val, 1)) . '</em></div>';
                    }
                    echo '</div>';
                    if (!$shown_cat) {
                        echo hw_ad_an_empty(__('No category scores yet.', 'default'));
                    }
                    ?>
                </div>
            </section>
            <?php
            $rh_range = is_array($ctx['timeframe'] ?? null) ? $ctx['timeframe'] : [];
            $rh = function_exists('hw_ad_analytics_rating_history')
                ? hw_ad_analytics_rating_history($story_id, $rh_range)
                : ['points' => [], 'current_avg' => null, 'period_delta' => null, 'new_in_window' => 0, 'total_ratings' => 0, 'all_time' => false];
            $rh_chart_points = [];
            foreach ((array) ($rh['points'] ?? []) as $pt) {
                $avg_v = (float) ($pt['avg'] ?? 0);
                $nc = (int) ($pt['new_count'] ?? 0);
                $rh_chart_points[] = [
                    'label' => (string) ($pt['label'] ?? ''),
                    'value' => $avg_v,
                    'tip' => sprintf(
                        /* translators: 1: date label, 2: avg rating, 3: new rating count */
                        __('%1$s · %2$s★ (%3$d new)', 'default'),
                        (string) ($pt['label'] ?? ''),
                        number_format_i18n($avg_v, 2),
                        $nc
                    ),
                ];
            }
            $rh_delta = $rh['period_delta'] ?? null;
            $rh_delta_label = '';
            $rh_delta_dir = 'flat';
            if (is_numeric($rh_delta) && abs((float) $rh_delta) >= 0.005) {
                $rh_delta_dir = (float) $rh_delta > 0 ? 'up' : 'down';
                $rh_delta_label = ((float) $rh_delta > 0 ? '+' : '') . number_format_i18n((float) $rh_delta, 2) . '★';
            }
            $rh_new = (int) ($rh['new_in_window'] ?? 0);
            ?>
            <section class="lib-slab ap-card v6-c s12">
                <div class="md-well">
                    <header class="ap-h v6-h">
                        <div class="ap-ht"><h3><?php esc_html_e('Rating History', 'default'); ?></h3></div>
                        <?php if ($rh['current_avg'] !== null) : ?>
                            <div class="hw-an-rh-meta">
                                <span class="hw-an-rh-avg"><strong><?php echo esc_html(number_format_i18n((float) $rh['current_avg'], 2)); ?></strong>/5</span>
                                <?php if ($rh_delta_label !== '') : ?>
                                    <?php echo hw_ad_an_delta_html($rh_delta_label, $rh_delta_dir); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <?php endif; ?>
                                <?php if ($rh_new > 0) : ?>
                                    <span class="hw-an-rh-cnt"><?php echo esc_html(sprintf(_n('%s rating in range', '%s ratings in range', $rh_new, 'default'), number_format_i18n($rh_new))); ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </header>
                    <?php
                    if (count($rh_chart_points) >= 2 && function_exists('hw_ad_analytics_area_chart')) {
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- server-rendered clay SVG chart.
                        echo hw_ad_analytics_area_chart($rh_chart_points, [
                            'aria' => __('Rating history over time', 'default'),
                            'empty' => __('Not enough ratings in this window yet.', 'default'),
                            'hue' => 'hu-gold',
                        ]);
                    } elseif (count($rh_chart_points) === 1) {
                        $only_pt = $rh_chart_points[0];
                        echo '<p class="hw-an-empty">' . esc_html(sprintf(
                            /* translators: 1: date label, 2: avg rating */
                            __('1 rating bucket recorded on %1$s (%2$s★). A second bucket will draw the trend line.', 'default'),
                            (string) $only_pt['label'],
                            number_format_i18n((float) $only_pt['value'], 2)
                        )) . '</p>';
                    } else {
                        echo hw_ad_an_empty(__('No ratings recorded in this window.', 'default'));
                    }
                    ?>
                </div>
            </section>
            <section class="lib-slab ap-card v6-c s4">
                <div class="md-well">
                    <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Fan Score', 'default'); ?></h3></div></header>
                    <?php
                    $fan_any = $fan_score !== null || is_numeric($fan['strong_fans'] ?? null);
                    foreach ($fan_meters as $meter) {
                        if (is_numeric($meter['value'])) {
                            $fan_any = true;
                        }
                    }
                    if (!$fan_any) : ?>
                        <?php echo hw_ad_an_empty(__('Fan score isn’t available yet.', 'default')); ?>
                    <?php else : ?>
                        <div class="v6-fan">
                            <div class="ap-fsh">
                                <strong><?php echo $fan_score === null ? '—' : esc_html(number_format_i18n($fan_score, 0)); ?></strong>
                                <?php if (!empty($fan['fan_score_label']) && $fan_score !== null) : ?>
                                    <span><?php echo esc_html((string) $fan['fan_score_label']); ?></span>
                                <?php endif; ?>
                            </div>
                            <ul class="ap-meters">
                                <?php foreach ($fan_meters as $meter) :
                                    if (!is_numeric($meter['value'])) {
                                        continue;
                                    }
                                    $mv = (float) $meter['value'];
                                    ?>
                                    <li>
                                        <div class="mh"><span><?php echo esc_html((string) $meter['label']); ?></span><em><?php echo esc_html(number_format_i18n($mv, 0)); ?></em></div>
                                        <?php echo hw_ad_an_track($mv, 'hu-gold'); ?>
                                    </li>
                                <?php endforeach; ?>
                                <?php if (is_numeric($fan['strong_fans'] ?? null)) : ?>
                                    <li>
                                        <div class="mh"><span><?php esc_html_e('Strong fans', 'default'); ?></span><em><?php echo esc_html(number_format_i18n((int) $fan['strong_fans'])); ?></em></div>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
            <section class="lib-slab ap-card v6-c s8">
                <div class="md-well">
                    <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Reader Reviews', 'default'); ?></h3></div></header>
                    <?php if ($reviews === []) : ?>
                        <?php echo hw_ad_an_empty(__('No written reviews yet.', 'default')); ?>
                    <?php else : ?>
                        <input class="hw-an-revs" id="hw-an-revs" type="checkbox">
                        <ul class="ap-revs">
                            <?php foreach ($reviews as $index => $review) :
                                if (!is_array($review)) {
                                    continue;
                                }
                                ?>
                                <li class="<?php echo $index >= 3 ? 'is-extra' : ''; ?>">
                                    <div class="ap-rh">
                                        <strong><?php echo esc_html((string) ($review['author'] ?? '')); ?></strong>
                                        <b><?php echo esc_html(number_format_i18n((float) ($review['rating'] ?? 0), 1)); ?></b>
                                        <span><?php echo esc_html((string) ($review['date'] ?? '')); ?></span>
                                    </div>
                                    <?php if ((string) ($review['excerpt'] ?? '') !== '') : ?>
                                        <p><?php echo esc_html((string) $review['excerpt']); ?></p>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if (count($reviews) > 3) : ?>
                            <label class="ap-link hw-an-revs-more" for="hw-an-revs"><span class="more"><?php esc_html_e('View all reviews', 'default'); ?></span><span class="less"><?php esc_html_e('Show fewer', 'default'); ?></span></label>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($permalink !== '') : ?>
                        <p class="hw-an-foot"><a class="ap-link" href="<?php echo esc_url($permalink); ?>"><?php esc_html_e('Open on story page', 'default'); ?><?php echo hw_ad_analytics_link_arrow(); ?></a></p>
                    <?php endif; ?>
                </div>
            </section>
            <?php
        }
        return (string) ob_get_clean();
    }
}

require_once __DIR__ . '/HearthWriteAuthorDashboardAnalyticsRenderSections.php';
