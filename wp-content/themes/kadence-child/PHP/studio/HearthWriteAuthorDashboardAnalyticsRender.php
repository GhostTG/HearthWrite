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

if (!function_exists('hw_author_dashboard_render_analytics')) {
    /**
     * @return string
     */
    function hw_author_dashboard_render_analytics(int $user_id): string {
        $user_id = absint($user_id);
        if (!function_exists('hw_ad_get_analytics_overview_data')) {
            return hw_ad_an_empty(__('Analytics is unavailable.', 'default'));
        }
        $data = hw_ad_get_analytics_overview_data($user_id);
        if (!is_array($data)) {
            return hw_ad_an_empty(__('Analytics is unavailable.', 'default'));
        }
        $timeframe = is_array($data['timeframe'] ?? null) ? $data['timeframe'] : [];
        $days = (int) ($timeframe['days'] ?? 30);
        $story_id = (int) ($data['story_id'] ?? 0);
        $story = is_array($data['story'] ?? null) ? $data['story'] : [];
        $stories = is_array($data['stories'] ?? null) ? $data['stories'] : [];
        $health = is_array($data['health'] ?? null) ? $data['health'] : [];
        $kpis = is_array($data['kpis'] ?? null) ? $data['kpis'] : [];
        $chart = is_array($data['unique_readers_chart'] ?? null) ? $data['unique_readers_chart'] : [];
        $rankings = is_array($data['rankings'] ?? null) ? $data['rankings'] : [];
        $recommendations = is_array($data['recommendations'] ?? null) ? $data['recommendations'] : [];
        $activity = is_array($data['activity'] ?? null) ? $data['activity'] : [];
        $active = (string) ($data['active_tab'] ?? 'overview');
        $tabs = is_array($data['tabs'] ?? null) ? $data['tabs'] : [];
        $hero = is_array($data['hero_momentum'] ?? null) ? $data['hero_momentum'] : [];
        $chart_metric = hw_ad_an_query_key('hw_chart', 'readers');
        $allowed_metrics = ['readers', 'views', 'followers', 'fan_score'];
        if (!in_array($chart_metric, $allowed_metrics, true)) {
            $chart_metric = 'readers';
        }
        $unavailable = is_array($chart['metrics_historical_unavailable'] ?? null) ? $chart['metrics_historical_unavailable'] : [];
        $available = is_array($chart['metrics_available'] ?? null) ? $chart['metrics_available'] : [];
        $metric_off = static function (string $key) use ($unavailable, $available): bool {
            return !empty($unavailable[$key]) && empty($available[$key]);
        };
        if ($metric_off($chart_metric)) {
            $chart_metric = 'readers';
        }
        $ctx = $data;
        $ctx['timeframe'] = $timeframe;

        ob_start();
        ?>
        <div class="hw-an hw-analytics-page ap ap-v7 v6" data-hw-analytics-tab="<?php echo esc_attr($active); ?>">
            <div data-hw-studio-actions>
                <label class="ap-sel">
                    <span class="screen-reader-text"><?php esc_html_e('Story', 'default'); ?></span>
                    <select onchange="if(this.value){window.location.href=this.value;}">
                        <?php if ($stories === []) : ?>
                            <option value=""><?php esc_html_e('No stories yet', 'default'); ?></option>
                        <?php endif; ?>
                        <?php foreach ($stories as $option) :
                            if (!is_array($option)) {
                                continue;
                            }
                            $oid = (int) ($option['id'] ?? 0);
                            $href = hw_ad_an_url($oid, $days, $active, $active === 'overview' ? ['hw_chart' => $chart_metric] : []);
                            ?>
                            <option value="<?php echo esc_url($href); ?>" <?php selected($oid, $story_id); ?>><?php echo esc_html((string) ($option['title'] ?? '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="ap-sel">
                    <span class="screen-reader-text"><?php esc_html_e('Range', 'default'); ?></span>
                    <select onchange="if(this.value){window.location.href=this.value;}">
                        <?php foreach (hw_ad_studio_range_days() as $range_days) :
                            $href = hw_ad_an_url($story_id, $range_days, $active, $active === 'overview' ? ['hw_chart' => $chart_metric] : []);
                            $rlabel = function_exists('hw_ad_studio_range_label')
                                ? hw_ad_studio_range_label((int) $range_days)
                                : sprintf(__('%d days', 'default'), $range_days);
                            ?>
                            <option value="<?php echo esc_url($href); ?>" <?php selected($range_days, $days); ?>><?php echo esc_html($rlabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button class="cbtn" type="button" disabled><?php esc_html_e('Export', 'default'); ?></button>
            </div>
            <nav class="lib-tabs hw-an-tabs" aria-label="<?php esc_attr_e('Analytics', 'default'); ?>">
                <?php foreach ($tabs as $tab) :
                    if (!is_array($tab)) {
                        continue;
                    }
                    $slug = (string) ($tab['slug'] ?? '');
                    $on = !empty($tab['active']);
                    $href = hw_ad_an_url($story_id, $days, $slug, $slug === 'overview' ? ['hw_chart' => $chart_metric] : []);
                    ?>
                    <a class="lib-tab<?php echo $on ? ' on is-active' : ''; ?>" href="<?php echo esc_url($href); ?>" <?php echo $on ? 'aria-current="page"' : ''; ?>><span class="lt"><?php echo esc_html((string) ($tab['label'] ?? '')); ?></span></a>
                <?php endforeach; ?>
            </nav>
            <div class="ap-g12 v6-g">
                <?php if ($active === 'overview') :
                    $title = (string) ($story['title'] ?? '');
                    $cover = (string) ($story['cover_url'] ?? '');
                    $status = (string) ($story['status'] ?? '');
                    $status_label = (string) ($story['status_label'] ?? '');
                    $permalink = (string) ($story['permalink'] ?? '');
                    $updated = '';
                    if (!empty($story['last_updated_ts'])) {
                        $updated = date_i18n('M j, Y', (int) $story['last_updated_ts']);
                    }
                    $chapter_count = isset($story['chapter_count']) ? (int) $story['chapter_count'] : null;
                    $chip = 'md-chip';
                    if (in_array($status, ['published', 'completed'], true)) {
                        $chip .= ' t-strong';
                    } elseif ($status === 'paused') {
                        $chip .= ' t-bad';
                    }
                    $health_key = (string) ($health['status_key'] ?? 'building');
                    $health_word = [
                        'strong' => __('Strong', 'default'),
                        'stable' => __('Stable', 'default'),
                        'at_risk' => __('At risk', 'default'),
                        'building' => __('Building', 'default'),
                    ][$health_key] ?? (string) ($health['status'] ?? '');
                    $health_hue = [
                        'strong' => 'hu-ok',
                        'stable' => 'hu-info',
                        'at_risk' => 'hu-bad',
                    ][$health_key] ?? 'hu-faint';
                    $health_score = isset($health['score']) && is_numeric($health['score']) ? (float) $health['score'] : null;
                    $momentum_raw = (string) ($hero['value'] ?? '');
                    $momentum_num = null;
                    $momentum_plain = str_replace([',', ' '], '', $momentum_raw);
                    if ($momentum_plain !== '' && is_numeric($momentum_plain)) {
                        $momentum_num = (float) $momentum_plain;
                    }
                    $lead = '';
                    $lead_link = false;
                    if (isset($recommendations[0]) && is_string($recommendations[0]) && $recommendations[0] !== '') {
                        $lead = $recommendations[0];
                        $lead_link = true;
                    } elseif (!empty($health['summary']) && is_string($health['summary'])) {
                        $lead = $health['summary'];
                    }
                    $signals = [];
                    foreach ((array) ($health['signals'] ?? []) as $signal) {
                        if (is_string($signal) && $signal !== '') {
                            $signals[] = $signal;
                        }
                    }
                    $signals = array_slice($signals, 0, 3);
                    $almanac = function_exists('hw_almanac_topic_url') ? hw_almanac_topic_url('understanding-analytics') : '';
                    $kpi_hue = [
                        'active_readers' => 'hu-info',
                        'views' => 'hu-ember',
                        'read_depth' => 'hu-gold',
                        'retention' => 'hu-ok',
                        'followers' => 'hu-flame',
                        'comments' => 'hu-gold',
                    ];
                    $kpi_icon = [
                        'followers' => 'bookmark',
                    ];
                    ?>
                    <section class="lib-slab ap-card v6-c s12">
                        <div class="md-well">
                            <?php if ($story_id <= 0) : ?>
                                <?php echo hw_ad_an_empty(__('Publish a story to see analytics.', 'default')); ?>
                            <?php else : ?>
                                <div class="v7-hero">
                                    <div class="v7-story">
                                        <span class="v7-cv<?php echo $cover === '' ? ' v7-cv--none' : ''; ?>"><?php if ($cover !== '') : ?><img src="<?php echo esc_url($cover); ?>" alt=""><?php else : ?><svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 4.5A1.5 1.5 0 0 1 6.5 3H19v15H6.5A1.5 1.5 0 0 0 5 19.5z"/><path d="M5 19.5A1.5 1.5 0 0 0 6.5 21H19v-3"/></svg><?php endif; ?></span>
                                        <div class="v7-copy">
                                            <div class="v6-tr">
                                                <h2><?php echo esc_html($title); ?></h2>
                                                <?php if ($status_label !== '') : ?><span class="<?php echo esc_attr($chip); ?>"><?php echo esc_html($status_label); ?></span><?php endif; ?>
                                            </div>
                                            <?php
                                            $genres = [];
                                            foreach ((array) ($story['genres'] ?? []) as $genre) {
                                                if (is_string($genre) && $genre !== '') {
                                                    $genres[] = $genre;
                                                }
                                            }
                                            if ($genres !== [] || $chapter_count !== null || $updated !== '') :
                                                ?>
                                                <p class="v6-meta">
                                                    <?php foreach ($genres as $genre) : ?><span><?php echo esc_html($genre); ?></span><?php endforeach; ?>
                                                    <?php if ($chapter_count !== null) : ?><span><?php echo esc_html(sprintf(
                                                        /* translators: %s: chapter count */
                                                        _n('%s chapter', '%s chapters', $chapter_count, 'default'),
                                                        number_format_i18n($chapter_count)
                                                    )); ?></span><?php endif; ?>
                                                    <?php if ($updated !== '') : ?><span><?php echo esc_html(sprintf(
                                                        /* translators: %s: date */
                                                        __('Updated %s', 'default'),
                                                        $updated
                                                    )); ?></span><?php endif; ?>
                                                </p>
                                            <?php endif; ?>
                                            <p class="v6-ln">
                                                <?php if ($permalink !== '') : ?>
                                                    <a class="ap-link" href="<?php echo esc_url($permalink); ?>"><?php esc_html_e('View full story overview', 'default'); ?><?php echo hw_ad_analytics_link_arrow(); ?></a>
                                                <?php endif; ?>
                                                <?php if ($almanac !== '') : ?>
                                                    <a class="ap-link" href="<?php echo esc_url($almanac); ?>"><?php esc_html_e('Author’s Almanac', 'default'); ?><?php echo hw_ad_analytics_link_arrow(); ?></a>
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                    </div>
                                    <div class="v7-stats">
                                        <div class="v7-stat">
                                            <?php echo hw_ad_analytics_ring($health_score, $health_hue); ?>
                                            <div class="v7-sd">
                                                <span class="ap-lbl"><?php esc_html_e('Story Health', 'default'); ?></span>
                                                <b class="<?php echo $health_score === null ? 'is-word' : ''; ?>"><?php echo esc_html($health_score === null ? $health_word : number_format_i18n($health_score, 0)); ?></b>
                                                <?php if ($health_score !== null) : ?><small><?php echo esc_html($health_word); ?></small><?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="v7-stat">
                                            <?php echo hw_ad_analytics_ring($momentum_num, 'hu-flame'); ?>
                                            <div class="v7-sd">
                                                <span class="ap-lbl"><?php esc_html_e('Momentum', 'default'); ?></span>
                                                <b><?php echo esc_html($momentum_num === null ? '—' : number_format_i18n($momentum_num, 0)); ?></b>
                                            </div>
                                        </div>
                                    </div>
                                    <?php if ($lead !== '' || $signals !== []) : ?>
                                        <div class="v7-sig">
                                            <?php if ($lead !== '') : ?>
                                                <div class="v7-lead">
                                                    <?php hw_ad_an_icon('target'); ?>
                                                    <span><?php echo esc_html($lead); ?></span>
                                                    <?php if ($lead_link) : ?>
                                                        <a class="ap-link" href="<?php echo esc_url(hw_ad_an_url($story_id, $days, 'retention')); ?>"><?php esc_html_e('Retention', 'default'); ?></a>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($signals !== []) : ?>
                                                <ul>
                                                    <?php foreach ($signals as $signal) : ?>
                                                        <li><?php hw_ad_an_icon('fire'); ?><span><?php echo esc_html($signal); ?></span></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                    <section class="lib-slab ap-card v6-c s12">
                        <div class="md-well"><div class="ap-k6">
                            <?php foreach ($kpis as $kpi) :
                                if (!is_array($kpi)) {
                                    continue;
                                }
                                $key = (string) ($kpi['key'] ?? '');
                                $hue = $kpi_hue[$key] ?? 'hu-ember';
                                $icon = $kpi_icon[$key] ?? (string) ($kpi['icon'] ?? 'chart');
                                $delta = (string) ($kpi['delta'] ?? '');
                                if (preg_match('/^[+\-]?0(?:\.0+)?%?$/', $delta) === 1) {
                                    $delta = '';
                                }
                                $period = (string) ($kpi['period'] ?? '');
                                if ($delta !== '' && $period !== '' && str_starts_with($period, 'vs ')) {
                                    $delta .= ' ' . $period;
                                }
                                $spark = is_array($kpi['sparkline'] ?? null) ? $kpi['sparkline'] : [];
                                ?>
                                <article class="ap-kpi <?php echo esc_attr($hue); ?>">
                                    <div class="ap-kt">
                                        <span class="ap-ico"><?php hw_ad_an_icon($icon); ?></span>
                                        <span><?php echo esc_html((string) ($kpi['label'] ?? '')); ?></span>
                                        <?php if (!empty($kpi['help'])) : ?><span class="ap-help" title="<?php echo esc_attr((string) $kpi['help']); ?>">?</span><?php endif; ?>
                                    </div>
                                    <strong><?php echo esc_html((string) ($kpi['value'] ?? '—')); ?></strong>
                                    <?php echo hw_ad_an_delta_html($delta, (string) ($kpi['direction'] ?? 'flat')); ?>
                                    <?php
                                    if (count($spark) >= 2 && function_exists('hw_ad_analytics_sparkline')) {
                                        echo hw_ad_analytics_sparkline($spark, $hue);
                                    }
                                    ?>
                                </article>
                            <?php endforeach; ?>
                        </div></div>
                    </section>
                    <?php
                    $series = is_array($chart['series'] ?? null) ? $chart['series'] : [];
                    $points = [];
                    $seen_types = [];
                    foreach ($series as $row) {
                        if (!is_array($row) || !array_key_exists($chart_metric, $row) || $row[$chart_metric] === null) {
                            continue;
                        }
                        $types = is_array($row['event_types'] ?? null) ? $row['event_types'] : [];
                        $type = isset($types[0]) && is_string($types[0]) ? $types[0] : '';
                        $mark = ['chapter' => 'hu-gold', 'campaign' => 'hu-ember', 'rank' => 'hu-info'][$type] ?? '';
                        if ($type !== '') {
                            $seen_types[$type] = true;
                        }
                        $tip = (string) ($row['date'] ?? '') . ' · ' . number_format_i18n((float) $row[$chart_metric]);
                        if (!empty($row['event'])) {
                            $tip .= ' · ' . (string) $row['event'];
                        }
                        $points[] = [
                            'label' => (string) ($row['date'] ?? ''),
                            'value' => (float) $row[$chart_metric],
                            'tip' => $tip,
                            'mark' => $mark,
                            'mark_title' => (string) ($row['event'] ?? ''),
                        ];
                    }
                    $titles = [
                        'readers' => __('Unique Readers Over Time', 'default'),
                        'views' => __('Views Over Time', 'default'),
                        'followers' => __('Followers Over Time', 'default'),
                        'fan_score' => __('Fan Score Over Time', 'default'),
                    ];
                    $chart_hue = ['readers' => 'hu-gold', 'views' => 'hu-info', 'followers' => 'hu-ember', 'fan_score' => 'hu-gold'][$chart_metric];
                    ?>
                    <section class="lib-slab ap-card v6-c s12">
                        <div class="md-well">
                            <header class="ap-h v6-h">
                                <div class="ap-ht"><h3><?php echo esc_html($titles[$chart_metric] ?? $titles['readers']); ?></h3></div>
                                <div class="lib-seg ap-mswitch">
                                    <?php
                                    $pills = [
                                        'readers' => __('Unique Readers', 'default'),
                                        'views' => __('Views', 'default'),
                                        'followers' => __('Followers', 'default'),
                                        'fan_score' => __('Fan Score', 'default'),
                                    ];
                                    foreach ($pills as $key => $label) :
                                        if ($metric_off($key)) :
                                            ?>
                                            <span class="is-off" title="<?php esc_attr_e('No daily history for this metric yet.', 'default'); ?>"><?php echo esc_html($label); ?></span>
                                            <?php
                                            continue;
                                        endif;
                                        $on = $key === $chart_metric;
                                        ?>
                                        <a class="<?php echo $on ? 'on' : ''; ?>" href="<?php echo esc_url(hw_ad_an_url($story_id, $days, 'overview', ['hw_chart' => $key])); ?>" <?php echo $on ? 'aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
                                    <?php endforeach; ?>
                                </div>
                            </header>
                            <?php
                            echo function_exists('hw_ad_analytics_area_chart')
                                ? hw_ad_analytics_area_chart($points, [
                                    'aria' => $titles[$chart_metric] ?? '',
                                    'empty' => (string) ($chart['empty_message'] ?? __('Not enough reader data yet.', 'default')),
                                    'hue' => $chart_hue,
                                    'modifier' => 'ap-ch--readers',
                                ])
                                : '';
                            $legend = [
                                'chapter' => __('Chapter', 'default'),
                                'campaign' => __('Campaign', 'default'),
                                'rank' => __('Ranking', 'default'),
                            ];
                            $legend_hue = ['chapter' => 'hu-gold', 'campaign' => 'hu-ember', 'rank' => 'hu-info'];
                            if ($seen_types !== []) :
                                ?>
                                <ul class="ap-legend">
                                    <?php foreach ($legend as $type => $label) :
                                        if (empty($seen_types[$type])) {
                                            continue;
                                        }
                                        ?>
                                        <li><i class="<?php echo esc_attr($legend_hue[$type]); ?>"></i><?php echo esc_html($label); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>
                    <?php
                    $placements = is_array($rankings['placements'] ?? null) ? $rankings['placements'] : [];
                    $scores = is_array($rankings['scores'] ?? null) ? $rankings['scores'] : [];
                    $highlight = (string) ($rankings['highlight_id'] ?? '');
                    ?>
                    <section class="lib-slab ap-card v6-c s8">
                        <div class="md-well">
                            <header class="ap-h v6-h">
                                <div class="ap-ht"><h3><?php esc_html_e('Visibility', 'default'); ?></h3></div>
                                <a class="ap-link" href="<?php echo esc_url(hw_ad_analytics_rankings_public_url('')); ?>"><?php esc_html_e('View public rankings', 'default'); ?><?php echo hw_ad_analytics_link_arrow(); ?></a>
                            </header>
                            <?php if ($placements === [] && $scores === []) : ?>
                                <?php echo hw_ad_an_empty(__('This story is not on a public shelf yet.', 'default')); ?>
                            <?php else : ?>
                                <?php if ($placements !== []) : ?>
                                    <ul class="ap-chips">
                                        <?php foreach ($placements as $place) :
                                            if (!is_array($place)) {
                                                continue;
                                            }
                                            $cat = (string) ($place['rank_cat'] ?? '');
                                            ?>
                                            <li><a href="<?php echo esc_url(hw_ad_analytics_rankings_public_url($cat)); ?>"><?php echo esc_html((string) ($place['label'] ?? '')); ?> <b>#<?php echo esc_html((string) ($place['position'] ?? '')); ?></b></a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                                <?php if ($scores !== []) : ?>
                                    <ul class="ap-scores">
                                        <?php foreach ($scores as $score_row) :
                                            if (!is_array($score_row)) {
                                                continue;
                                            }
                                            $sid = (string) ($score_row['id'] ?? '');
                                            $klass = '';
                                            if (!empty($score_row['on_shelf'])) {
                                                $klass .= ' on';
                                            }
                                            if ($sid !== '' && $sid === $highlight) {
                                                $klass .= ' hl';
                                            }
                                            $value = (float) ($score_row['value'] ?? 0);
                                            ?>
                                            <li class="<?php echo esc_attr(trim($klass)); ?>">
                                                <div class="ap-sm"><span><?php echo esc_html((string) ($score_row['name'] ?? '')); ?></span><b><?php echo esc_html(number_format_i18n($value, 0)); ?></b></div>
                                                <?php echo hw_ad_an_track(min(100.0, $value), ''); ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </section>
                    <section class="lib-slab ap-card v6-c s4">
                        <div class="md-well">
                            <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Recent Activity', 'default'); ?></h3></div></header>
                            <?php
                            $activity = array_slice($activity, 0, 5);
                            if ($activity === []) :
                                echo hw_ad_an_empty(__('No recent activity yet.', 'default'));
                            else :
                                $act_hue = [
                                    'fire' => 'hu-ember',
                                    'star' => 'hu-gold',
                                    'comment' => 'hu-info',
                                    'chart' => 'hu-ok',
                                    'users' => 'hu-ember',
                                    'book' => 'hu-gold',
                                    'target' => 'hu-info',
                                    'heart' => 'hu-ember',
                                ];
                                ?>
                                <ul class="ap-act">
                                    <?php foreach ($activity as $item) :
                                        if (!is_array($item) || (string) ($item['text'] ?? '') === '') {
                                            continue;
                                        }
                                        $icon = (string) ($item['icon'] ?? 'fire');
                                        ?>
                                        <li><span class="<?php echo esc_attr($act_hue[$icon] ?? 'hu-ember'); ?>"><?php hw_ad_an_icon($icon); ?></span><span><?php echo esc_html((string) $item['text']); ?></span></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>
                    <?php
                    if ($story_id > 0) :
                        $diags = function_exists('hw_ad_analytics_funnel_diagnostics')
                            ? hw_ad_analytics_funnel_diagnostics($story_id, $ctx)
                            : [];
                        $promo_card_url = function_exists('hw_seo_og_card_url')
                            ? hw_seo_og_card_url(['kind' => 'story', 'id' => $story_id, 'download' => 1])
                            : '';
                        $story_base_url = $permalink !== '' ? $permalink : (string) get_permalink($story_id);
                        $story_hook = (string) get_post_meta($story_id, 'hw_story_subtitle', true);
                        $story_genre_str = implode(', ', $genres);
                        $promo_snippet = trim(
                            '**' . $title . '**'
                            . ($story_genre_str !== '' ? ' (' . $story_genre_str . ')' : '')
                            . ($story_hook !== '' ? "\n" . $story_hook : '')
                            . ($chapter_count ? "\n" . sprintf(_n('%s chapter live on HearthWrite', '%s chapters live on HearthWrite', $chapter_count, 'default'), number_format_i18n($chapter_count)) : '')
                            . "\n" . add_query_arg(['utm_source' => 'reddit', 'utm_medium' => 'author_share'], $story_base_url)
                        );
                        $promo_span = $diags !== [] ? 's6' : 's12';
                        ?>
                        <?php if ($diags !== []) : ?>
                            <section class="lib-slab ap-card v6-c s6">
                                <div class="md-well">
                                    <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Funnel Diagnostics', 'default'); ?></h3></div></header>
                                    <ul class="hw-an-diag">
                                        <?php foreach ($diags as $diag) : ?>
                                            <li class="hw-an-diag__item hw-an-diag__item--<?php echo esc_attr((string) ($diag['tone'] ?? 'info')); ?>">
                                                <div class="hw-an-diag__body">
                                                    <strong><?php echo esc_html((string) ($diag['title'] ?? '')); ?></strong>
                                                    <p><?php echo esc_html((string) ($diag['detail'] ?? '')); ?></p>
                                                </div>
                                                <?php if (!empty($diag['cta_url']) && !empty($diag['cta_label'])) : ?>
                                                    <a class="ap-link" href="<?php echo esc_url((string) $diag['cta_url']); ?>"><?php echo esc_html((string) $diag['cta_label']); ?><?php echo hw_ad_analytics_link_arrow(); ?></a>
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </section>
                        <?php endif; ?>
                        <section class="lib-slab ap-card v6-c <?php echo esc_attr($promo_span); ?>" data-hw-promo-kit data-story-url="<?php echo esc_url($story_base_url); ?>">
                            <div class="md-well">
                                <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Share & Promote', 'default'); ?></h3></div></header>
                                <div class="hw-an-promo">
                                    <div class="hw-an-promo__row">
                                        <label class="ap-sel">
                                            <span class="screen-reader-text"><?php esc_html_e('Campaign source', 'default'); ?></span>
                                            <select data-hw-promo-source>
                                                <option value="reddit"><?php esc_html_e('Reddit', 'default'); ?></option>
                                                <option value="discord"><?php esc_html_e('Discord', 'default'); ?></option>
                                                <option value="x"><?php esc_html_e('X / Twitter', 'default'); ?></option>
                                                <option value="tiktok"><?php esc_html_e('TikTok', 'default'); ?></option>
                                                <option value="newsletter"><?php esc_html_e('Newsletter', 'default'); ?></option>
                                                <option value="author_share"><?php esc_html_e('Direct share', 'default'); ?></option>
                                            </select>
                                        </label>
                                        <button type="button" class="cbtn" data-hw-promo-copy-link><?php esc_html_e('Copy tracked link', 'default'); ?></button>
                                        <button type="button" class="cbtn" data-hw-promo-copy-snippet data-snippet="<?php echo esc_attr($promo_snippet); ?>"><?php esc_html_e('Copy promo snippet', 'default'); ?></button>
                                        <?php if ($promo_card_url !== '') : ?>
                                            <a class="cbtn pri" href="<?php echo esc_url($promo_card_url); ?>" download><?php esc_html_e('Download promo card', 'default'); ?></a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </section>
                    <?php endif; ?>
                <?php else :
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped HTML from internal analytics renderer.
                    echo hw_ad_render_analytics_workspace_tab($active, $ctx);
                endif; ?>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
