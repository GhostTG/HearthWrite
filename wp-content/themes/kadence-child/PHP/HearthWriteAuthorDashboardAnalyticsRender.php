<?php
/**
 * Author Dashboard — Analytics panel (Overview tab).
 *
 * Chart, funnel, heatmap and table-row primitives live in
 * HearthWriteAuthorDashboardAnalyticsCharts.php, required here so the panel and
 * the parts it draws with cannot load independently.
 *
 * @see docs/module-split-plan-phase2.md
 */
if (!defined('ABSPATH')) {
    exit;
}

$hw_ad_analytics_charts = __DIR__ . '/HearthWriteAuthorDashboardAnalyticsCharts.php';
if (is_readable($hw_ad_analytics_charts)) {
    require_once $hw_ad_analytics_charts;
}

if (!function_exists('hw_ad_render_analytics_chapters_ledger')) {
    /**
     * Chapters tab: problem strip + ordered lifetime ledger.
     *
     * @param array<string,mixed> $ctx
     */
    function hw_ad_render_analytics_chapters_ledger(array $ctx) {
        $story_id = (int) ($ctx['story_id'] ?? 0);
        $is_demo = !empty($ctx['demo']);
        $range_days = (int) (($ctx['timeframe']['days'] ?? 30));

        $ledger = $story_id > 0 && function_exists('hw_ad_analytics_chapter_ledger_rows')
            ? hw_ad_analytics_chapter_ledger_rows($story_id)
            : [];
        $drop_rows = $story_id > 0 && function_exists('hw_ad_analytics_chapter_dropoff_rows')
            ? hw_ad_analytics_chapter_dropoff_rows($story_id, 3)
            : [];

        if ($is_demo && empty($ledger)) {
            $ledger = [
                ['id' => 0, 'number' => 1, 'title' => __('The Ember Door', 'default'), 'opens' => 1200, 'completions' => 980, 'comments' => 42, 'likes' => 88, 'avg_read_min' => 12, 'completion_pct' => 81.7, 'drop_pct' => 18.3, 'continue_pct' => 92.0, 'flag' => 'strong_hold', 'low_sample' => false, 'permalink' => '#', 'edit_url' => ''],
                ['id' => 0, 'number' => 2, 'title' => __('Ash on the Map', 'default'), 'opens' => 1104, 'completions' => 860, 'comments' => 31, 'likes' => 64, 'avg_read_min' => 14, 'completion_pct' => 77.9, 'drop_pct' => 22.1, 'continue_pct' => 88.0, 'flag' => '', 'low_sample' => false, 'permalink' => '#', 'edit_url' => ''],
                ['id' => 0, 'number' => 3, 'title' => __('Quiet Bargain', 'default'), 'opens' => 972, 'completions' => 610, 'comments' => 54, 'likes' => 71, 'avg_read_min' => 18, 'completion_pct' => 62.8, 'drop_pct' => 37.2, 'continue_pct' => 71.0, 'flag' => 'hot_drop', 'low_sample' => false, 'permalink' => '#', 'edit_url' => ''],
                ['id' => 0, 'number' => 4, 'title' => __('River of Names', 'default'), 'opens' => 690, 'completions' => 540, 'comments' => 22, 'likes' => 40, 'avg_read_min' => 11, 'completion_pct' => 78.3, 'drop_pct' => 21.7, 'continue_pct' => null, 'flag' => '', 'low_sample' => false, 'permalink' => '#', 'edit_url' => ''],
            ];
            $drop_rows = [
                ['number' => 3, 'title' => __('Quiet Bargain', 'default'), 'drop_pct' => 37.2, 'opens' => 972],
                ['number' => 2, 'title' => __('Ash on the Map', 'default'), 'drop_pct' => 22.1, 'opens' => 1104],
            ];
        }

        $fmt_pct = static function ($value) {
            if ($value === null || $value === '') {
                return '—';
            }
            return number_format_i18n((float) $value, 0) . '%';
        };
        $fmt_num = static function ($value) {
            if ($value === null || $value === '') {
                return '—';
            }
            return number_format_i18n((int) $value);
        };

        $retention_url = function_exists('hw_ad_analytics_panel_url')
            ? hw_ad_analytics_panel_url(['hw_story' => $story_id, 'hw_range' => $range_days, 'hw_analytics_tab' => 'retention'])
            : '';

        ob_start();
        ?>
            <header class="hw-analytics-ws-head">
                <h2><?php esc_html_e('Chapter ledger', 'default'); ?></h2>
                <p><?php esc_html_e('Follow every published chapter in order — opens, completion, drop-off, and how many readers continue to the next.', 'default'); ?></p>
            </header>

            <div class="hw-analytics-ws-grid hw-analytics-ws-grid--chapters">
                <article class="hw-analytics-ws-card hw-analytics-card hw-analytics-ws-card--wide">
                    <h3><?php echo function_exists('hw_almanac_term') ? hw_almanac_term('drop-off', __('Chapters that need care', 'default')) : esc_html__('Chapters that need care', 'default'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h3>
                    <p><?php esc_html_e('Highest drop-off among chapters with enough opens. Lifetime chapter counters — not likes.', 'default'); ?></p>
                    <div class="hw-analytics-viz-rank-cards">
                        <?php if (empty($drop_rows)) : ?>
                            <p class="hw-analytics-ws-low-data"><?php esc_html_e('Needs more chapter opens before drop-off can be ranked.', 'default'); ?></p>
                        <?php else :
                            foreach ($drop_rows as $row) :
                                $drop_pct = (float) ($row['drop_pct'] ?? 0);
                                ?>
                                <article class="hw-analytics-drop-card">
                                    <strong><?php echo esc_html(sprintf(__('Chapter %d', 'default'), (int) $row['number'])); ?></strong>
                                    <span class="hw-analytics-drop-card__track" aria-hidden="true"><b style="width:<?php echo esc_attr((string) (int) round(min(100, $drop_pct))); ?>%"></b></span>
                                    <span><?php echo esc_html(sprintf(__('%s%% leave without completing · %d opens', 'default'), number_format_i18n($drop_pct, 0), (int) ($row['opens'] ?? 0))); ?></span>
                                </article>
                            <?php endforeach;
                        endif; ?>
                    </div>
                    <?php if ($retention_url !== '') : ?>
                        <p class="hw-analytics-ws-meta">
                            <a class="hw-analytics-link" href="<?php echo esc_url($retention_url); ?>"><?php esc_html_e('Open Retention funnel & session depth', 'default'); ?></a>
                        </p>
                    <?php endif; ?>
                </article>

                <article class="hw-analytics-ws-card hw-analytics-card hw-analytics-ws-card--wide">
                    <h3><?php esc_html_e('All chapters', 'default'); ?></h3>
                    <p><?php esc_html_e('Ordered by chapter number. Dash means fewer than three opens — sample too small to trust.', 'default'); ?></p>
                    <?php if (empty($ledger)) : ?>
                        <p class="hw-analytics-ws-low-data"><?php esc_html_e('No published chapters yet for this story.', 'default'); ?></p>
                    <?php else : ?>
                        <div class="hw-analytics-viz-table-wrap hw-analytics-chapter-ledger-wrap">
                            <table class="hw-analytics-viz-table hw-analytics-chapter-ledger">
                                <thead>
                                    <tr>
                                        <th scope="col">#</th>
                                        <th scope="col"><?php esc_html_e('Chapter', 'default'); ?></th>
                                        <th scope="col"><?php esc_html_e('Opens', 'default'); ?></th>
                                        <th scope="col"><?php esc_html_e('Complete', 'default'); ?></th>
                                        <th scope="col"><?php echo function_exists('hw_almanac_term') ? hw_almanac_term('drop-off', __('Drop-off', 'default')) : esc_html__('Drop-off', 'default'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
                                        <th scope="col"><?php esc_html_e('Continue', 'default'); ?></th>
                                        <th scope="col"><?php esc_html_e('Avg read', 'default'); ?></th>
                                        <th scope="col"><?php esc_html_e('Comments', 'default'); ?></th>
                                        <th scope="col"><?php esc_html_e('Likes', 'default'); ?></th>
                                        <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Signal', 'default'); ?></span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($ledger as $row) :
                                        $flag = (string) ($row['flag'] ?? '');
                                        $row_class = '';
                                        if ($flag === 'hot_drop') {
                                            $row_class = ' is-hot-drop';
                                        } elseif ($flag === 'strong_hold') {
                                            $row_class = ' is-strong-hold';
                                        }
                                        $title = (string) ($row['title'] ?? '');
                                        $permalink = (string) ($row['permalink'] ?? '');
                                        $edit_url = (string) ($row['edit_url'] ?? '');
                                        $avg = $row['avg_read_min'] ?? null;
                                        ?>
                                        <tr class="<?php echo esc_attr(trim($row_class)); ?>">
                                            <td><?php echo esc_html((string) (int) ($row['number'] ?? 0)); ?></td>
                                            <td class="hw-analytics-chapter-ledger__title">
                                                <?php if ($permalink !== '' && $permalink !== '#') : ?>
                                                    <a href="<?php echo esc_url($permalink); ?>"><?php echo esc_html($title); ?></a>
                                                <?php else : ?>
                                                    <?php echo esc_html($title); ?>
                                                <?php endif; ?>
                                                <?php if ($edit_url !== '') : ?>
                                                    <a class="hw-analytics-chapter-ledger__edit" href="<?php echo esc_url($edit_url); ?>"><?php esc_html_e('Edit', 'default'); ?></a>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo esc_html($fmt_num($row['opens'] ?? null)); ?></td>
                                            <td><?php echo esc_html(!empty($row['low_sample']) ? '—' : $fmt_pct($row['completion_pct'] ?? null)); ?></td>
                                            <td><?php echo esc_html(!empty($row['low_sample']) ? '—' : $fmt_pct($row['drop_pct'] ?? null)); ?></td>
                                            <td><?php echo esc_html(!empty($row['low_sample']) ? '—' : $fmt_pct($row['continue_pct'] ?? null)); ?></td>
                                            <td><?php echo esc_html($avg !== null ? sprintf(/* translators: %d: minutes */ __('%dm', 'default'), (int) $avg) : '—'); ?></td>
                                            <td><?php echo esc_html($fmt_num($row['comments'] ?? 0)); ?></td>
                                            <td><?php echo esc_html($fmt_num($row['likes'] ?? 0)); ?></td>
                                            <td>
                                                <?php if ($flag === 'hot_drop') : ?>
                                                    <span class="hw-analytics-chapter-flag hw-analytics-chapter-flag--drop"><?php esc_html_e('Hot drop', 'default'); ?></span>
                                                <?php elseif ($flag === 'strong_hold') : ?>
                                                    <span class="hw-analytics-chapter-flag hw-analytics-chapter-flag--hold"><?php esc_html_e('Strong hold', 'default'); ?></span>
                                                <?php else : ?>
                                                    <span class="hw-analytics-chapter-flag hw-analytics-chapter-flag--quiet" aria-hidden="true">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </article>
            </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_ad_render_analytics_workspace_tab')) {
    /**
     * Render Readers / Retention / Reception workspace tabs.
     *
     * @param array<string,mixed> $ctx
     */
    function hw_ad_render_analytics_workspace_tab($tab, array $ctx) {
        $tab = function_exists('hw_ad_analytics_normalize_tab_slug')
            ? hw_ad_analytics_normalize_tab_slug($tab)
            : sanitize_key((string) $tab);
        $engagement = (array) ($ctx['engagement'] ?? []);
        $fan = (array) ($ctx['fan'] ?? []);
        $kpis = (array) ($ctx['kpis'] ?? []);
        $story_id = (int) ($ctx['story_id'] ?? 0);
        $is_demo = !empty($ctx['demo']);

        $kpi_by = [];
        foreach ($kpis as $row) {
            $kpi_by[(string) ($row['key'] ?? '')] = $row;
        }
        $find_eng = static function ($key) use ($engagement) {
            foreach ($engagement as $row) {
                if (($row['key'] ?? '') === $key) {
                    return $row['count'] ?? null;
                }
            }
            return null;
        };

        ob_start();
        ?>
        <section class="hw-analytics-workspace" data-hw-analytics-workspace="<?php echo esc_attr($tab); ?>">
            <?php if ($tab === 'readers') : ?>
                <?php
                $ctx['story_id'] = $story_id;
                echo function_exists('hw_ad_render_audience_tab_panel') ? hw_ad_render_audience_tab_panel($ctx) : ''; // phpcs:ignore
                ?>
            <?php elseif ($tab === 'chapters') : ?>
                <?php
                echo function_exists('hw_ad_render_analytics_chapters_ledger')
                    ? hw_ad_render_analytics_chapters_ledger($ctx)
                    : ''; // phpcs:ignore
                ?>
            <?php elseif ($tab === 'retention' || $tab === 'reading') : ?>
                <?php
                $ret_curve = [];
                if ($story_id > 0) {
                    $ret_meta = [
                        1 => 100.0,
                        2 => (float) get_post_meta($story_id, 'hw_retention_chapter_2_rate', true),
                        3 => (float) get_post_meta($story_id, 'hw_retention_chapter_3_rate', true),
                        5 => (float) get_post_meta($story_id, 'hw_retention_chapter_5_rate', true),
                        10 => (float) get_post_meta($story_id, 'hw_retention_chapter_10_rate', true),
                    ];
                    foreach ($ret_meta as $ch_n => $rate) {
                        if ($ch_n === 1) {
                            $ret_curve[] = ['label' => 'C1', 'value' => 100];
                            continue;
                        }
                        if ($rate > 0) {
                            $pct = $rate <= 1 ? ($rate * 100) : $rate;
                            $ret_curve[] = ['label' => 'C' . $ch_n, 'value' => (int) round(max(0, min(100, $pct)))];
                        }
                    }
                }
                if ($is_demo && count($ret_curve) < 2) {
                    $ret_curve = [
                        ['label' => 'C1', 'value' => 100],
                        ['label' => 'C2', 'value' => 82],
                        ['label' => 'C3', 'value' => 71],
                        ['label' => 'C5', 'value' => 54],
                        ['label' => 'C10', 'value' => 31],
                    ];
                }
                $sessions = function_exists('hw_ad_analytics_session_snapshot')
                    ? hw_ad_analytics_session_snapshot($story_id)
                    : ['avg_seconds' => null, 'avg_chapters' => null, 'total_sessions' => null];
                if ($is_demo && empty($sessions['avg_seconds'])) {
                    $sessions = ['avg_seconds' => 1260, 'avg_chapters' => 4.2, 'total_sessions' => 890];
                }
                $timing = function_exists('hw_ad_analytics_update_timing_snapshot')
                    ? hw_ad_analytics_update_timing_snapshot($story_id)
                    : ['weekday_avg_min' => null, 'weekend_avg_min' => null, 'stronger' => null];
                if ($is_demo && empty($timing['weekday_avg_min'])) {
                    $timing = ['weekday_avg_min' => 18.4, 'weekend_avg_min' => 24.1, 'stronger' => 'weekend'];
                }
                $length_bands = function_exists('hw_ad_analytics_length_bands')
                    ? hw_ad_analytics_length_bands($story_id)
                    : [];
                if ($is_demo && empty($length_bands)) {
                    $length_bands = [
                        ['label' => __('Short', 'default'), 'chapters' => 6, 'avg_completion' => 78],
                        ['label' => __('Medium', 'default'), 'chapters' => 11, 'avg_completion' => 64],
                        ['label' => __('Long', 'default'), 'chapters' => 4, 'avg_completion' => 49],
                    ];
                }
                $drop_rows = function_exists('hw_ad_analytics_chapter_dropoff_rows')
                    ? hw_ad_analytics_chapter_dropoff_rows($story_id, 8)
                    : [];
                if ($is_demo && empty($drop_rows)) {
                    $drop_rows = [
                        ['number' => 11, 'title' => __('Chapter 11', 'default'), 'opens' => 420, 'drop_pct' => 31.0],
                        ['number' => 7, 'title' => __('Chapter 7', 'default'), 'opens' => 510, 'drop_pct' => 24.0],
                        ['number' => 3, 'title' => __('Chapter 3', 'default'), 'opens' => 680, 'drop_pct' => 18.0],
                    ];
                }
                $sess_min = $sessions['avg_seconds'] !== null
                    ? number_format_i18n(((float) $sessions['avg_seconds']) / 60.0, 1) . 'm'
                    : __('N/A', 'default');
                $sess_ch = $sessions['avg_chapters'] !== null
                    ? number_format_i18n((float) $sessions['avg_chapters'], 1)
                    : __('N/A', 'default');
                ?>
                <header class="hw-analytics-ws-head hw-analytics-card">
                    <h2><?php esc_html_e('Retention', 'default'); ?></h2>
                    <p><?php esc_html_e('Where readers continue, where they leave, and how deep sessions go.', 'default'); ?></p>
                    <div class="hw-analytics-ws-kpis">
                        <article><span><?php echo function_exists('hw_almanac_term') ? hw_almanac_term('retention') : esc_html__('Retention', 'default'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><strong><?php echo esc_html((string) (($kpi_by['retention']['value'] ?? __('N/A', 'default')))); ?></strong></article>
                        <article><span><?php esc_html_e('Avg session', 'default'); ?></span><strong><?php echo esc_html($sess_min); ?></strong></article>
                        <article><span><?php esc_html_e('Chapters / session', 'default'); ?></span><strong><?php echo esc_html($sess_ch); ?></strong></article>
                    </div>
                </header>
                <div class="hw-analytics-ws-grid">
                    <article class="hw-analytics-ws-card hw-analytics-card hw-analytics-ws-card--primary">
                        <h3><?php esc_html_e('Retention Curve', 'default'); ?></h3>
                        <p><?php esc_html_e('Chapter-to-chapter continuation from tracked retention rates.', 'default'); ?></p>
                        <?php
                        if (count($ret_curve) >= 2) {
                            echo hw_ad_analytics_svg_line_chart($ret_curve, 'hw-analytics-viz--retention'); // phpcs:ignore
                        } else {
                            echo '<p class="hw-analytics-ws-low-data">' . esc_html__('Not enough retention samples yet.', 'default') . '</p>';
                        }
                        ?>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Reader Funnel', 'default'); ?></h3>
                        <?php
                        $funnel_stages = [];
                        if ($story_id > 0) {
                            $c1 = (int) get_post_meta($story_id, 'hw_retention_chapter_1_count', true);
                            $c2 = (int) get_post_meta($story_id, 'hw_retention_chapter_2_count', true);
                            $c5 = (int) get_post_meta($story_id, 'hw_retention_chapter_5_count', true);
                            $completed = (int) get_post_meta($story_id, 'hw_story_completed_reader_count', true);
                            if ($c1 > 0) {
                                $funnel_stages[] = ['label' => __('Opened Chapter 1', 'default'), 'value' => $c1];
                            }
                            if ($c2 > 0) {
                                $funnel_stages[] = ['label' => __('Read Chapter 2', 'default'), 'value' => $c2];
                            }
                            if ($c5 > 0) {
                                $funnel_stages[] = ['label' => __('Read Chapter 5', 'default'), 'value' => $c5];
                            }
                            if ($completed > 0) {
                                $funnel_stages[] = ['label' => __('Completed Story', 'default'), 'value' => $completed];
                            }
                        }
                        if ($is_demo && count($funnel_stages) < 2) {
                            $funnel_stages = [
                                ['label' => __('Opened Chapter 1', 'default'), 'value' => 1200],
                                ['label' => __('Read Chapter 2', 'default'), 'value' => 980],
                                ['label' => __('Read Chapter 5', 'default'), 'value' => 640],
                                ['label' => __('Completed Story', 'default'), 'value' => 210],
                            ];
                        }
                        echo hw_ad_analytics_svg_funnel($funnel_stages); // phpcs:ignore
                        ?>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php echo function_exists('hw_almanac_term') ? hw_almanac_term('drop-off', __('Highest Drop-Off Chapters', 'default')) : esc_html__('Highest Drop-Off Chapters', 'default'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h3>
                        <p><?php esc_html_e('Ranked by weak chapter completion — not likes.', 'default'); ?></p>
                        <div class="hw-analytics-viz-rank-cards">
                            <?php if (empty($drop_rows)) : ?>
                                <p class="hw-analytics-ws-low-data"><?php esc_html_e('Needs more chapter opens before drop-off can be ranked.', 'default'); ?></p>
                            <?php else :
                                foreach (array_slice($drop_rows, 0, 4) as $row) :
                                    $drop_pct = (float) ($row['drop_pct'] ?? 0);
                                    ?>
                                    <article class="hw-analytics-drop-card">
                                        <strong><?php echo esc_html(sprintf(__('Chapter %d', 'default'), (int) $row['number'])); ?></strong>
                                        <span class="hw-analytics-drop-card__track" aria-hidden="true"><b style="width:<?php echo esc_attr((string) (int) round(min(100, $drop_pct))); ?>%"></b></span>
                                        <span><?php echo esc_html(sprintf(__('%s%% leave without completing · %d opens', 'default'), number_format_i18n($drop_pct, 0), (int) $row['opens'])); ?></span>
                                    </article>
                                <?php endforeach;
                            endif; ?>
                        </div>
                        <p class="hw-analytics-ws-meta">
                            <a class="hw-analytics-link" href="<?php echo esc_url(hw_ad_analytics_panel_url(['hw_story' => $story_id, 'hw_analytics_tab' => 'chapters'])); ?>"><?php esc_html_e('Open full chapter ledger', 'default'); ?></a>
                        </p>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Session Depth', 'default'); ?></h3>
                        <?php
                        $sess_total = $sessions['total_sessions'] !== null ? (int) $sessions['total_sessions'] : null;
                        $sess_ch_num = $sessions['avg_chapters'] !== null ? (float) $sessions['avg_chapters'] : null;
                        $sess_min_num = $sessions['avg_seconds'] !== null ? ((float) $sessions['avg_seconds']) / 60.0 : null;
                        $depth_meters = [
                            ['label' => __('Avg session', 'default'), 'display' => $sess_min, 'pct' => $sess_min_num !== null ? (int) min(100, round(($sess_min_num / 40) * 100)) : 0],
                            ['label' => __('Chapters / session', 'default'), 'display' => $sess_ch, 'pct' => $sess_ch_num !== null ? (int) min(100, round(($sess_ch_num / 8) * 100)) : 0],
                            ['label' => __('Tracked sessions', 'default'), 'display' => $sess_total !== null ? hw_author_dashboard_format_number($sess_total) : __('N/A', 'default'), 'pct' => $sess_total !== null ? (int) min(100, round(($sess_total / 1000) * 100)) : 0],
                        ];
                        ?>
                        <ul class="hw-analytics-depth-meters">
                            <?php foreach ($depth_meters as $meter) : ?>
                                <li>
                                    <div class="hw-analytics-depth-meters__head">
                                        <span><?php echo esc_html($meter['label']); ?></span>
                                        <em><?php echo esc_html((string) $meter['display']); ?></em>
                                    </div>
                                    <span class="hw-analytics-depth-meters__track" aria-hidden="true"><b style="width:<?php echo esc_attr((string) $meter['pct']); ?>%"></b></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </article>
                    <?php if ($timing['weekday_avg_min'] !== null || $timing['weekend_avg_min'] !== null) : ?>
                        <article class="hw-analytics-ws-card hw-analytics-card">
                            <h3><?php esc_html_e('Update Timing', 'default'); ?></h3>
                            <p><?php esc_html_e('Average session length by weekday vs weekend.', 'default'); ?></p>
                            <?php
                            $wd = $timing['weekday_avg_min'] !== null ? (float) $timing['weekday_avg_min'] : 0.0;
                            $we = $timing['weekend_avg_min'] !== null ? (float) $timing['weekend_avg_min'] : 0.0;
                            $timing_max = max($wd, $we, 1.0);
                            ?>
                            <div class="hw-analytics-compare-bars" role="img" aria-label="<?php esc_attr_e('Weekday versus weekend session length', 'default'); ?>">
                                <div class="hw-analytics-compare-bars__row">
                                    <span><?php esc_html_e('Weekday', 'default'); ?></span>
                                    <span class="hw-analytics-compare-bars__track"><b class="is-weekday" style="width:<?php echo esc_attr((string) (int) round(($wd / $timing_max) * 100)); ?>%"></b></span>
                                    <em><?php echo esc_html($timing['weekday_avg_min'] !== null ? number_format_i18n($wd, 1) . 'm' : '—'); ?></em>
                                </div>
                                <div class="hw-analytics-compare-bars__row">
                                    <span><?php esc_html_e('Weekend', 'default'); ?></span>
                                    <span class="hw-analytics-compare-bars__track"><b class="is-weekend" style="width:<?php echo esc_attr((string) (int) round(($we / $timing_max) * 100)); ?>%"></b></span>
                                    <em><?php echo esc_html($timing['weekend_avg_min'] !== null ? number_format_i18n($we, 1) . 'm' : '—'); ?></em>
                                </div>
                            </div>
                            <?php if ($timing['stronger'] === 'weekend') : ?>
                                <p class="hw-analytics-ws-meta"><?php esc_html_e('Readers stay longer on weekends — consider Friday/Saturday releases.', 'default'); ?></p>
                            <?php elseif ($timing['stronger'] === 'weekday') : ?>
                                <p class="hw-analytics-ws-meta"><?php esc_html_e('Weekday sessions run longer — midweek updates may land better.', 'default'); ?></p>
                            <?php endif; ?>
                        </article>
                    <?php endif; ?>
                    <?php if (!empty($length_bands)) : ?>
                        <article class="hw-analytics-ws-card hw-analytics-card">
                            <h3><?php esc_html_e('Chapter Length vs Completion', 'default'); ?></h3>
                            <div class="hw-analytics-length-bands">
                                <?php foreach ($length_bands as $band) :
                                    $comp = (float) ($band['avg_completion'] ?? 0);
                                    ?>
                                    <div class="hw-analytics-length-bands__row">
                                        <div class="hw-analytics-length-bands__meta">
                                            <strong><?php echo esc_html((string) $band['label']); ?></strong>
                                            <span><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', (int) $band['chapters'], 'default'), (int) $band['chapters'])); ?></span>
                                        </div>
                                        <span class="hw-analytics-length-bands__track" aria-hidden="true"><b style="width:<?php echo esc_attr((string) (int) round(min(100, $comp))); ?>%"></b></span>
                                        <em><?php echo esc_html(number_format_i18n($comp, 0)); ?>%</em>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </article>
                    <?php endif; ?>
                </div>
            <?php elseif ($tab === 'reception') : ?>
                <?php
                $ratings_pub = ($story_id > 0 && function_exists('hw_ratings_public_display'))
                    ? hw_ratings_public_display($story_id)
                    : [];
                $rating_score = (float) ($ratings_pub['score'] ?? 0);
                $rating_count = (int) ($ratings_pub['count'] ?? 0);
                $rating_conf = (float) ($ratings_pub['confidence'] ?? 0);
                $breakdown = is_array($ratings_pub['breakdown'] ?? null) ? $ratings_pub['breakdown'] : [];
                if ($is_demo && $rating_count <= 0) {
                    $rating_score = 4.2;
                    $rating_count = 64;
                    $rating_conf = 0.72;
                    $breakdown = [
                        'story' => ['weighted' => 4.2],
                        'characters' => ['weighted' => 4.0],
                        'worldbuilding' => ['weighted' => 4.4],
                        'writing' => ['weighted' => 3.9],
                        'pacing' => ['weighted' => 3.6],
                    ];
                }
                $conf_label = __('N/A', 'default');
                if ($rating_count > 0) {
                    if ($rating_conf < 0.45) {
                        $conf_label = __('Early', 'default');
                    } elseif ($rating_conf < 0.75) {
                        $conf_label = __('Developing', 'default');
                    } else {
                        $conf_label = __('Stable', 'default');
                    }
                }
                $recommend = $story_id > 0 ? (float) get_post_meta($story_id, 'recommend_percent', true) : 0;
                if ($is_demo && $recommend <= 0) {
                    $recommend = 74;
                }
                $star_dist = function_exists('hw_ad_analytics_rating_star_buckets')
                    ? hw_ad_analytics_rating_star_buckets($story_id)
                    : null;
                if ($is_demo && empty($star_dist['total'])) {
                    $star_dist = [
                        'total' => 100,
                        'buckets' => [5 => 42, 4 => 31, 3 => 16, 2 => 7, 1 => 4],
                    ];
                }
                $cat_defs = [
                    'story' => __('Story', 'default'),
                    'characters' => __('Characters', 'default'),
                    'worldbuilding' => __('Worldbuilding', 'default'),
                    'writing' => __('Writing', 'default'),
                    'pacing' => __('Pacing', 'default'),
                ];
                $share = function_exists('hw_story_strong_fan_share') ? hw_story_strong_fan_share($story_id) : null;
                if ($is_demo && ($share === null || (float) $share <= 0)) {
                    $share = 18.5;
                }
                $fan_meters = [
                    [
                        'label' => __('Fan Loyalty', 'default'),
                        'value' => $fan['fan_loyalty'] ?? null,
                        'max' => 100,
                        'suffix' => '',
                    ],
                    [
                        'label' => __('Fan Strength', 'default'),
                        'value' => $fan['fan_strength'] ?? null,
                        'max' => 100,
                        'suffix' => '',
                    ],
                    [
                        'label' => __('Topic activity', 'default'),
                        'value' => $fan['community_engagement'] ?? null,
                        'max' => 100,
                        'suffix' => '',
                    ],
                    [
                        'label' => __('Strong-fan share', 'default'),
                        'value' => $share,
                        'max' => 100,
                        'suffix' => '%',
                    ],
                ];
                ?>
                <header class="hw-analytics-ws-head hw-analytics-card">
                    <h2><?php esc_html_e('Reception', 'default'); ?></h2>
                    <p><?php esc_html_e('Ratings, engagement, and Fan Score — how readers feel about the story.', 'default'); ?></p>
                    <div class="hw-analytics-ws-kpis">
                        <article><span><?php esc_html_e('Overall rating', 'default'); ?></span><strong><?php echo esc_html($rating_count > 0 ? number_format_i18n($rating_score, 1) : __('N/A', 'default')); ?></strong></article>
                        <article><span><?php echo function_exists('hw_almanac_term') ? hw_almanac_term('fan-score') : esc_html__('Fan Score', 'default'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><strong><?php echo esc_html(($fan['fan_score'] ?? null) !== null ? number_format_i18n((float) $fan['fan_score'], 0) : __('N/A', 'default')); ?></strong></article>
                        <article><span><?php esc_html_e('Comments', 'default'); ?></span><strong><?php echo esc_html($find_eng('comments') !== null ? hw_author_dashboard_format_number((int) $find_eng('comments')) : __('N/A', 'default')); ?></strong></article>
                    </div>
                </header>
                <div class="hw-analytics-ws-grid hw-analytics-ws-grid--reception">
                    <article class="hw-analytics-ws-card hw-analytics-card hw-analytics-ws-card--rating-hero">
                        <h3><?php esc_html_e('Overall Rating', 'default'); ?></h3>
                        <div class="hw-analytics-rating-hero">
                            <div class="hw-analytics-rating-hero__score">
                                <strong><?php echo esc_html($rating_count > 0 ? number_format_i18n($rating_score, 1) : '—'); ?></strong>
                                <span>/ 5</span>
                            </div>
                            <ul class="hw-analytics-rating-hero__meta">
                                <li><span><?php esc_html_e('Ratings', 'default'); ?></span><em><?php echo esc_html($rating_count > 0 ? hw_author_dashboard_format_number($rating_count) : __('N/A', 'default')); ?></em></li>
                                <li><span><?php esc_html_e('Confidence', 'default'); ?></span><em><?php echo esc_html($conf_label); ?></em></li>
                                <li><span><?php esc_html_e('Recommend', 'default'); ?></span><em><?php echo esc_html($recommend > 0 ? number_format_i18n($recommend, 0) . '%' : 'N/A'); ?></em></li>
                            </ul>
                        </div>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Category Scores', 'default'); ?></h3>
                        <div class="hw-analytics-viz-radar" role="list">
                            <?php
                            $has_cats = false;
                            foreach ($cat_defs as $slug => $label) :
                                $weighted = (float) ($breakdown[$slug]['weighted'] ?? ($breakdown[$slug]['raw'] ?? 0));
                                if ($weighted <= 0) {
                                    continue;
                                }
                                $has_cats = true;
                                $pct = (int) round(min(100, ($weighted / 5) * 100));
                                ?>
                                <div class="hw-analytics-viz-radar__row" role="listitem">
                                    <span class="hw-analytics-viz-radar__label"><?php echo esc_html($label); ?></span>
                                    <span class="hw-analytics-viz-radar__track" aria-hidden="true"><b style="width:<?php echo esc_attr((string) $pct); ?>%"></b></span>
                                    <em class="hw-analytics-viz-radar__value"><?php echo esc_html(number_format_i18n($weighted, 1)); ?></em>
                                </div>
                            <?php endforeach;
                            if (!$has_cats) :
                                echo '<p class="hw-analytics-ws-low-data">' . esc_html__('Not enough category ratings yet.', 'default') . '</p>';
                            endif;
                            ?>
                        </div>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Rating Distribution', 'default'); ?></h3>
                        <?php if (!empty($star_dist['total'])) : ?>
                            <div class="hw-analytics-viz-histogram" role="img" aria-label="<?php esc_attr_e('Star rating distribution', 'default'); ?>">
                                <?php for ($star = 5; $star >= 1; $star--) :
                                    $count = (int) ($star_dist['buckets'][$star] ?? 0);
                                    $pct = $star_dist['total'] > 0 ? (int) round(($count / $star_dist['total']) * 100) : 0;
                                    $filled = $pct > 0 ? ' is-filled' : '';
                                    ?>
                                    <div class="hw-analytics-viz-histogram__col">
                                        <em><?php echo esc_html((string) $count); ?></em>
                                        <span class="hw-analytics-viz-histogram__track" aria-hidden="true">
                                            <b class="<?php echo esc_attr(trim($filled)); ?>" style="--hw-bar: <?php echo esc_attr((string) $pct); ?>%"></b>
                                        </span>
                                        <span><?php echo esc_html((string) $star); ?>★</span>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        <?php else : ?>
                            <p class="hw-analytics-ws-low-data"><?php esc_html_e('Needs more overall ratings before a distribution can be shown.', 'default'); ?></p>
                        <?php endif; ?>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Engagement Snapshot', 'default'); ?></h3>
                        <div class="hw-analytics-metric-grid">
                            <?php
                            $eng_icons = [
                                'reviews' => 'star',
                                'comments' => 'comment',
                                'likes' => 'heart',
                                'lists' => 'layers',
                                'follows' => 'users',
                            ];
                            foreach ($engagement as $row) :
                                $key = (string) ($row['key'] ?? '');
                                if ($key === 'favorites') {
                                    continue;
                                }
                                echo hw_ad_analytics_metric_tile($row, $eng_icons[$key] ?? 'chart'); // phpcs:ignore
                            endforeach;
                            ?>
                        </div>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card hw-analytics-ws-card--fan">
                        <h3><?php echo function_exists('hw_almanac_term') ? hw_almanac_term('fan-score', __('Fan Score drivers', 'default')) : esc_html__('Fan Score drivers', 'default'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h3>
                        <div class="hw-analytics-fan-score-block">
                            <div class="hw-analytics-fan-score-block__hero">
                                <strong><?php echo esc_html(($fan['fan_score'] ?? null) !== null ? number_format_i18n((float) $fan['fan_score'], 0) : '—'); ?></strong>
                                <span><?php echo esc_html((string) ($fan['fan_score_label'] ?? __('Devotion', 'default'))); ?></span>
                            </div>
                            <ul class="hw-analytics-fan-meters">
                                <?php foreach ($fan_meters as $meter) :
                                    $raw = $meter['value'];
                                    $has = $raw !== null && $raw !== '';
                                    $num = $has ? (float) $raw : 0.0;
                                    $pct = $has ? (int) round(min(100, max(0, ($num / max(1, (float) $meter['max'])) * 100))) : 0;
                                    $display = $has
                                        ? number_format_i18n($num, $meter['suffix'] === '%' ? 0 : 0) . $meter['suffix']
                                        : '—';
                                    ?>
                                    <li>
                                        <div class="hw-analytics-fan-meters__head">
                                            <span><?php echo esc_html((string) $meter['label']); ?></span>
                                            <em><?php echo esc_html($display); ?></em>
                                        </div>
                                        <span class="hw-analytics-fan-meters__track" aria-hidden="true"><b style="width:<?php echo esc_attr((string) $pct); ?>%"></b></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <p class="hw-analytics-ws-meta"><?php esc_html_e('Fan Score is audience devotion (0–100), not a star rating readers leave.', 'default'); ?></p>
                    </article>
                    <?php
                    $review_rows = function_exists('hw_ad_analytics_story_review_rows')
                        ? hw_ad_analytics_story_review_rows($story_id, 12)
                        : [];
                    if ($is_demo && empty($review_rows)) {
                        $review_rows = [
                            ['id' => 0, 'author' => __('Ash Reader', 'default'), 'rating' => 5.0, 'excerpt' => __('The opening hook hooked me immediately — worldbuilding feels lived-in without drowning the pace.', 'default'), 'date' => __('Mar 12, 2026', 'default'), 'net' => 14],
                            ['id' => 0, 'author' => __('Emberfox', 'default'), 'rating' => 4.0, 'excerpt' => __('Characters carry the middle chapters. A few pacing dips around chapter 7, but I stayed.', 'default'), 'date' => __('Mar 8, 2026', 'default'), 'net' => 9],
                            ['id' => 0, 'author' => __('QuietQuill', 'default'), 'rating' => 4.5, 'excerpt' => __('Recommend to fantasy fans who like slow-burn loyalty arcs and hearthside atmosphere.', 'default'), 'date' => __('Feb 28, 2026', 'default'), 'net' => 6],
                            ['id' => 0, 'author' => __('LanternLit', 'default'), 'rating' => 3.5, 'excerpt' => __('Solid writing with occasional info dumps. Still finishing because the cast is strong.', 'default'), 'date' => __('Feb 19, 2026', 'default'), 'net' => 2],
                        ];
                    }
                    $story_reviews_url = $story_id > 0 ? get_permalink($story_id) : '';
                    ?>
                    <article class="hw-analytics-ws-card hw-analytics-card hw-analytics-ws-card--reviews hw-analytics-ws-card--wide">
                        <div class="hw-analytics-reviews-head">
                            <div>
                                <h3><?php esc_html_e('Reader Reviews', 'default'); ?></h3>
                                <p><?php esc_html_e('Written reviews left on this story, newest first.', 'default'); ?></p>
                            </div>
                            <?php if ($story_reviews_url) : ?>
                                <a class="hw-analytics-link" href="<?php echo esc_url($story_reviews_url); ?>"><?php esc_html_e('Open on story page', 'default'); ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if (empty($review_rows)) : ?>
                            <p class="hw-analytics-ws-low-data"><?php esc_html_e('No written reviews yet.', 'default'); ?></p>
                        <?php else : ?>
                            <ul class="hw-analytics-reviews-list" data-hw-analytics-reviews>
                                <?php foreach ($review_rows as $idx => $rev) :
                                    $extra = $idx >= 3 ? ' is-extra' : '';
                                    $rating = (float) ($rev['rating'] ?? 0);
                                    ?>
                                    <li class="hw-analytics-reviews-list__item<?php echo esc_attr($extra); ?>" <?php echo $idx >= 3 ? 'hidden' : ''; ?>>
                                        <div class="hw-analytics-reviews-list__meta">
                                            <strong><?php echo esc_html((string) ($rev['author'] ?? '')); ?></strong>
                                            <span class="hw-analytics-reviews-list__rating"><?php echo esc_html($rating > 0 ? number_format_i18n($rating, 1) . '★' : '—'); ?></span>
                                            <em><?php echo esc_html((string) ($rev['date'] ?? '')); ?></em>
                                        </div>
                                        <?php if (!empty($rev['excerpt'])) : ?>
                                            <p><?php echo esc_html((string) $rev['excerpt']); ?></p>
                                        <?php else : ?>
                                            <p class="hw-analytics-ws-meta"><?php esc_html_e('Rating only — no written review text.', 'default'); ?></p>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if (count($review_rows) > 3) : ?>
                                <button type="button" class="hw-analytics-btn hw-analytics-btn--ghost" data-hw-analytics-reviews-toggle aria-expanded="false">
                                    <?php esc_html_e('View all reviews', 'default'); ?>
                                </button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </article>
                </div>
            <?php else : ?>
                <p class="hw-analytics-ws-low-data"><?php esc_html_e('Unknown analytics section.', 'default'); ?></p>
            <?php endif; ?>
        </section>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_render_analytics')) {
    function hw_author_dashboard_render_analytics($user_id) {
        $user_id = absint($user_id);
        $data = hw_ad_get_analytics_overview_data($user_id);
        $timeframe = (array) ($data['timeframe'] ?? hw_ad_parse_timeframe());
        $range_days = (int) ($timeframe['days'] ?? 30);
        $story_id = (int) ($data['story_id'] ?? 0);
        $story = (array) ($data['story'] ?? []);
        $stories = (array) ($data['stories'] ?? []);
        $health = (array) ($data['health'] ?? []);
        $kpis = (array) ($data['kpis'] ?? []);
        $chart = (array) ($data['unique_readers_chart'] ?? []);
        $chart_summary = (array) ($chart['summary'] ?? []);
        $reader_status = (array) ($data['reader_status'] ?? []);
        $engagement = (array) ($data['engagement'] ?? []);
        $fan = (array) ($data['fan'] ?? []);
        $rankings = (array) ($data['rankings'] ?? []);
        $insights = (array) ($data['insights'] ?? []);
        $recommendations = (array) ($data['recommendations'] ?? []);
        $activity = (array) ($data['activity'] ?? []);
        $active_tab = (string) ($data['active_tab'] ?? 'overview');
        $tabs = (array) ($data['tabs'] ?? hw_ad_analytics_tab_definitions());

        $hero_momentum = (array) ($data['hero_momentum'] ?? []);
        $momentum_display = (string) ($hero_momentum['value'] ?? __('N/A', 'default'));

        $story_title = (string) ($story['title'] ?? ($story_id > 0 ? get_the_title($story_id) : __('No stories yet', 'default')));
        $cover_url = (string) ($story['cover_url'] ?? '');
        if ($cover_url === '' && $story_id > 0 && function_exists('hw_ad_get_story_cover_url')) {
            $cover_url = hw_ad_get_story_cover_url($story_id);
        }
        if (array_key_exists('has_cover_art', $story)) {
            $has_cover = (bool) $story['has_cover_art'];
        } elseif ($story_id > 0 && function_exists('hw_ad_story_has_cover_art')) {
            $has_cover = hw_ad_story_has_cover_art($story_id, $cover_url);
        } else {
            $has_cover = $cover_url !== '';
        }
        $status_label = (string) ($story['status_label'] ?? '');
        $status_key = (string) ($story['status'] ?? 'draft');
        $genres = implode(', ', (array) ($story['genres'] ?? []));
        $chapter_count = (int) ($story['chapter_count'] ?? 0);
        $last_updated = (string) ($story['last_updated'] ?? '');

        ob_start();
        ?>
        <section class="hw-analytics-page hw-author-dashboard-analytics" data-hw-analytics-page>
            <?php if (!empty($data['demo'])) : ?>
                <p class="hw-analytics-page__demo-note" role="status"><?php esc_html_e('Demo preview mode &mdash; sample values for layout testing only.', 'default'); ?></p>
            <?php elseif (!empty($data['low_data'])) : ?>
                <p class="hw-analytics-page__low-data" role="status"><?php echo esc_html((string) ($data['low_data_message'] ?? '')); ?></p>
            <?php endif; ?>

            <?php if (function_exists('hw_ad_demo_is_admin_preview') && hw_ad_demo_is_admin_preview()) :
                $seed_url = wp_nonce_url(
                    add_query_arg(['hw_seed_demo' => '1'], function_exists('hw_author_dashboard_panel_url') ? hw_author_dashboard_panel_url('analytics') : home_url('/studio/?hw_dashboard=analytics')),
                    'hw_seed_demo'
                );
                $demo_url = function_exists('hw_ad_analytics_panel_url')
                    ? hw_ad_analytics_panel_url([
                        'hw_demo' => '1',
                        'hw_story' => $story_id,
                        'hw_analytics_tab' => $active_tab,
                        'hw_range' => $range_days,
                    ])
                    : add_query_arg(['hw_demo' => '1', 'hw_analytics_tab' => $active_tab], home_url('/studio/?hw_dashboard=analytics'));
                ?>
                <p class="hw-analytics-page__demo-tools" role="note">
                    <a href="<?php echo esc_url($seed_url); ?>"><?php esc_html_e('Create / refresh demo story with populated stats', 'default'); ?></a>
                    ·
                    <a href="<?php echo esc_url($demo_url); ?>"><?php esc_html_e('Force demo charts (hw_demo=1)', 'default'); ?></a>
                </p>
            <?php endif; ?>

            <header class="hw-analytics-page__header">
                <div class="hw-analytics-page__header-copy">
                    <h1 class="hw-analytics-page__title"><?php esc_html_e('Analytics', 'default'); ?></h1>
                    <p class="hw-analytics-page__subtitle">
                        <?php esc_html_e('Understand how readers discover, read, and return to your stories.', 'default'); ?>
                        <?php if (function_exists('hw_almanac_topic_url')) : ?>
                            <a class="hw-gb-link" href="<?php echo esc_url(hw_almanac_topic_url('understanding-analytics')); ?>"><?php esc_html_e('Author’s Almanac', 'default'); ?></a>
                        <?php elseif (function_exists('hw_guidebook_learn_more_link')) : ?>
                            <?php echo hw_guidebook_learn_more_link('understanding-analytics', __('Guidebook', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="hw-analytics-page__header-actions" data-hw-studio-actions>
                    <?php if (!empty($stories)) : ?>
                        <div class="hw-analytics-page__story-select">
                            <label class="screen-reader-text" for="hw-analytics-story"><?php esc_html_e('Story', 'default'); ?></label>
                            <select id="hw-analytics-story" class="hw-analytics-select" data-hw-analytics-story-select onchange="if(this.value){window.location.href=this.value;}">
                                <?php foreach ($stories as $s) :
                                    $sid = (int) ($s['id'] ?? 0);
                                    $url = hw_ad_analytics_panel_url([
                                        'hw_story' => $sid,
                                        'hw_range' => $range_days,
                                        'hw_analytics_tab' => $active_tab,
                                    ]);
                                    ?>
                                    <option value="<?php echo esc_url($url); ?>" <?php selected($sid, $story_id); ?>>
                                        <?php echo esc_html((string) ($s['title'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="hw-analytics-page__range-select">
                        <label class="screen-reader-text" for="hw-analytics-range"><?php esc_html_e('Time range', 'default'); ?></label>
                        <select id="hw-analytics-range" class="hw-analytics-select" data-hw-analytics-range onchange="if(this.value){window.location.href=this.value;}">
                            <?php
                            foreach ([30, 60, 90] as $days) :
                                $url = hw_ad_analytics_panel_url([
                                    'hw_story' => $story_id,
                                    'hw_range' => $days,
                                    'hw_analytics_tab' => $active_tab,
                                ]);
                                ?>
                                <option value="<?php echo esc_url($url); ?>" <?php selected($range_days, $days); ?>>
                                    <?php
                                    printf(
                                        /* translators: %d: day count */
                                        esc_html__('Last %d days', 'default'),
                                        $days
                                    );
                                    ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="button" class="hw-analytics-btn hw-analytics-btn--ghost" disabled>
                        <?php esc_html_e('Export', 'default'); ?>
                    </button>
                </div>
            </header>

            <nav class="hw-analytics-tabs" aria-label="<?php esc_attr_e('Analytics sections', 'default'); ?>">
                <ul class="hw-analytics-tabs__list">
                    <?php foreach ($tabs as $tab) :
                        $is_active = !empty($tab['active']);
                        $tab_slug = (string) ($tab['slug'] ?? 'overview');
                        ?>
                        <li>
                            <a
                                class="hw-analytics-tabs__link<?php echo $is_active ? ' is-active' : ''; ?>"
                                href="<?php echo esc_url(hw_ad_analytics_panel_url(['hw_story' => $story_id, 'hw_range' => $range_days, 'hw_analytics_tab' => $tab_slug])); ?>"
                                <?php echo $is_active ? 'aria-current="page"' : ''; ?>
                            >
                                <?php echo esc_html((string) ($tab['label'] ?? '')); ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>

            <?php if ($active_tab !== 'overview') : ?>
                <?php
                echo hw_ad_render_analytics_workspace_tab($active_tab, [
                    'story_id' => $story_id,
                    'demo' => !empty($data['demo']),
                    'timeframe' => $timeframe,
                    'reader_status' => $reader_status,
                    'engagement' => $engagement,
                    'fan' => $fan,
                    'audience' => (array) ($data['audience'] ?? []),
                    'rankings' => $rankings,
                    'kpis' => $kpis,
                    'chart' => $chart,
                    'insights' => $insights,
                    'recommendations' => $recommendations,
                    'activity' => $activity,
                    'hero_momentum' => $hero_momentum,
                ]); // phpcs:ignore
                ?>
            <?php else : ?>

            <article class="hw-analytics-hero hw-analytics-card">
                <div class="hw-analytics-hero__story">
                    <div class="hw-analytics-hero__cover">
                        <?php if ($has_cover) : ?>
                            <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($story_title); ?>" loading="lazy" width="110" height="165" />
                        <?php else : ?>
                            <span class="hw-analytics-hero__cover-ph" aria-hidden="true"><?php echo hw_author_dashboard_icon('book'); // phpcs:ignore ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="hw-analytics-hero__meta">
                        <div class="hw-analytics-hero__title-row">
                            <h2 class="hw-analytics-hero__title"><?php echo esc_html($story_title); ?></h2>
                            <?php if ($status_label !== '') : ?>
                                <span class="hw-analytics-hero__status hw-analytics-hero__status--<?php echo esc_attr($status_key); ?>"><?php echo esc_html($status_label); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($genres !== '') : ?>
                            <p class="hw-analytics-hero__genre"><?php echo esc_html($genres); ?></p>
                        <?php endif; ?>
                        <p class="hw-analytics-hero__chapters">
                            <?php
                            printf(
                                /* translators: 1: chapter count, 2: last updated */
                                esc_html(_n('%1$d chapter &middot; Updated %2$s', '%1$d chapters &middot; Updated %2$s', $chapter_count, 'default')),
                                $chapter_count,
                                $last_updated !== '' ? $last_updated : __('N/A', 'default')
                            );
                            ?>
                        </p>
                        <a class="hw-analytics-link" href="<?php echo esc_url(hw_author_dashboard_panel_url('overview')); ?>"><?php esc_html_e('View full story overview', 'default'); ?></a>
                    </div>
                </div>
                <div class="hw-analytics-hero__center">
                    <p class="hw-analytics-hero__health-label"><?php echo function_exists('hw_almanac_term') ? hw_almanac_term('story-health') : esc_html__('Story Health', 'default'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
                    <p class="hw-analytics-hero__health-status hw-analytics-hero__health-status--<?php echo esc_attr(sanitize_html_class(strtolower((string) ($health['status_key'] ?? 'building')))); ?>">
                        <?php echo esc_html((string) ($health['status'] ?? __('BUILDING', 'default'))); ?>
                    </p>
                    <p class="hw-analytics-hero__summary"><?php echo esc_html((string) ($health['summary'] ?? '')); ?></p>
                    <?php
                    $signal_lines = !empty($recommendations) ? $recommendations : $insights;
                    $primary_signal = '';
                    foreach ((array) $signal_lines as $line) {
                        $line = trim((string) $line);
                        if ($line !== '') {
                            $primary_signal = $line;
                            break;
                        }
                    }
                    if ($primary_signal !== '') :
                        ?>
                        <div class="hw-analytics-hero__next">
                            <span class="hw-analytics-hero__next-label"><?php esc_html_e('Signals', 'default'); ?></span>
                            <p class="hw-analytics-hero__next-text"><?php echo esc_html($primary_signal); ?></p>
                            <a class="hw-analytics-link" href="<?php echo esc_url(hw_ad_analytics_panel_url(['hw_story' => $story_id, 'hw_range' => $range_days, 'hw_analytics_tab' => 'retention'])); ?>"><?php esc_html_e('Open Retention diagnostics', 'default'); ?></a>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="hw-analytics-hero__side">
                    <div class="hw-analytics-hero__momentum">
                        <span class="hw-analytics-hero__momentum-crest" aria-hidden="true"><?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?></span>
                        <div class="hw-analytics-hero__momentum-copy">
                            <span class="hw-analytics-hero__mini-label"><?php echo function_exists('hw_almanac_term') ? hw_almanac_term('momentum') : esc_html__('Momentum', 'default'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <strong class="hw-analytics-hero__momentum-value"><?php echo esc_html($momentum_display); ?></strong>
                            <small><?php echo esc_html((string) ($hero_momentum['period'] ?? __('Discovery velocity', 'default'))); ?></small>
                        </div>
                    </div>
                    <div class="hw-analytics-hero__signals">
                        <?php echo hw_ad_analytics_section_head('target', __('Top Signals', 'default'), __('Key patterns from your latest activity', 'default')); // phpcs:ignore ?>
                        <ul class="hw-analytics-signal-list">
                            <?php foreach ((array) ($health['signals'] ?? []) as $signal) : ?>
                                <li class="hw-analytics-signal-list__item">
                                    <span class="hw-analytics-signal-list__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?></span>
                                    <span><?php echo esc_html((string) $signal); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </article>

            <div class="hw-analytics-kpis">
                <?php foreach ($kpis as $kpi) : ?>
                    <article class="hw-analytics-kpi hw-analytics-card">
                        <div class="hw-analytics-kpi__body">
                            <span class="hw-analytics-kpi__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon((string) ($kpi['icon'] ?? 'chart')); // phpcs:ignore ?></span>
                            <span class="hw-analytics-kpi__label">
                                <?php echo esc_html((string) ($kpi['label'] ?? '')); ?>
                                <?php if (!empty($kpi['help'])) : ?>
                                    <button type="button" class="hw-analytics-kpi__help" title="<?php echo esc_attr((string) $kpi['help']); ?>" aria-label="<?php echo esc_attr((string) $kpi['help']); ?>">?</button>
                                <?php endif; ?>
                            </span>
                            <strong class="hw-analytics-kpi__value"><?php echo esc_html((string) ($kpi['value'] ?? __('N/A', 'default'))); ?></strong>
                            <?php if (isset($kpi['delta']) && (string) $kpi['delta'] !== '') : ?>
                                <span class="hw-analytics-kpi__delta <?php echo esc_attr(hw_ad_analytics_delta_class((string) ($kpi['direction'] ?? 'flat'))); ?>"><?php echo esc_html((string) $kpi['delta']); ?></span>
                            <?php endif; ?>
                            <span class="hw-analytics-kpi__period"><?php echo esc_html((string) ($kpi['period'] ?? '')); ?></span>
                        </div>
                        <?php
                        $spark = (array) ($kpi['sparkline'] ?? []);
                        if (!empty($spark)) :
                            ?>
                            <div class="hw-analytics-kpi__spark" aria-hidden="true">
                                <?php echo hw_ad_analytics_sparkline($spark, 'purple'); // phpcs:ignore ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php
            $chart_metrics = (array) ($chart['metrics_available'] ?? []);
            $chart_historical_unavailable = (array) ($chart['metrics_historical_unavailable'] ?? []);
            $default_metric = (string) ($chart['default_metric'] ?? 'readers');
            $metric_defs = [
                'readers' => __('Unique Readers', 'default'),
                'views' => __('Views', 'default'),
                'followers' => __('Followers', 'default'),
                'fan_score' => __('Fan Score', 'default'),
            ];
            $summary_days = (int) ($chart_summary['period_days'] ?? $range_days);
            ?>
            <section class="hw-analytics-main-chart hw-analytics-card">
                <div class="hw-analytics-main-chart__head">
                    <div>
                        <h2 class="hw-analytics-main-chart__title" data-hw-analytics-chart-title><?php esc_html_e('Unique Readers Over Time', 'default'); ?></h2>
                        <p class="hw-analytics-main-chart__subtitle" data-hw-analytics-chart-subtitle><?php esc_html_e('The number of unique readers who opened your story.', 'default'); ?></p>
                    </div>
                    <div class="hw-analytics-metric-switch" data-hw-analytics-metric-toggles role="group" aria-label="<?php esc_attr_e('Chart metric', 'default'); ?>">
                        <?php foreach ($metric_defs as $metric_key => $metric_label) :
                            $available = !empty($data['demo']) || !empty($chart_metrics[$metric_key]);
                            $historical_blocked = !empty($chart_historical_unavailable[$metric_key]);
                            if ($historical_blocked && empty($data['demo'])) {
                                $available = false;
                            }
                            $is_active = $available && $metric_key === $default_metric;
                            ?>
                            <button
                                type="button"
                                class="hw-analytics-metric-switch__btn<?php echo $is_active ? ' is-active' : ''; ?>"
                                data-hw-analytics-metric="<?php echo esc_attr($metric_key); ?>"
                                <?php echo $available ? '' : 'disabled'; ?>
                                aria-pressed="<?php echo $is_active ? 'true' : 'false'; ?>"
                                title="<?php echo $available ? '' : esc_attr__('Historical tracking not available yet.', 'default'); ?>"
                            ><?php echo esc_html($metric_label); ?></button>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!empty($chart_historical_unavailable['followers']) || !empty($chart_historical_unavailable['fan_score'])) : ?>
                        <p class="hw-analytics-chart-historical-note"><?php esc_html_e('Historical tracking not available yet.', 'default'); ?></p>
                    <?php endif; ?>
                </div>
                <div class="hw-analytics-main-chart__body">
                    <div class="hw-analytics-main-chart__plot">
                        <?php
                        $series = (array) ($chart['series'] ?? []);
                        $chart_has_events = false;
                        foreach ($series as $pt) {
                            if (!empty($pt['event'])) {
                                $chart_has_events = true;
                                break;
                            }
                        }
                        if (count($series) >= 2) {
                            echo hw_ad_analytics_unique_readers_chart($series, $default_metric); // phpcs:ignore
                        } else {
                            echo '<p class="hw-analytics-empty">' . esc_html((string) ($chart['empty_message'] ?? __('Not enough reader data yet.', 'default'))) . '</p>';
                        }
                        ?>
                        <?php if ($chart_has_events) :
                            $legend = [
                                'chapter' => __('Chapter release', 'default'),
                                'campaign' => __('Ad campaign', 'default'),
                                'rank' => __('Ranking', 'default'),
                                'placement' => __('Placement', 'default'),
                            ];
                            $seen = [];
                            foreach ($series as $pt) {
                                foreach ((array) ($pt['event_types'] ?? []) as $event_type) {
                                    $seen[(string) $event_type] = true;
                                }
                                $fallback = (string) ($pt['event_type'] ?? '');
                                if ($fallback !== '' && empty($pt['event_types'])) {
                                    $seen[$fallback] = true;
                                }
                            }
                            ?>
                            <ul class="hw-analytics-chart-legend">
                                <?php foreach ($legend as $event_type => $event_label) :
                                    if (empty($seen[$event_type])) {
                                        continue;
                                    }
                                    ?>
                                    <li><span class="hw-analytics-chart-legend__dot hw-analytics-chart-legend__dot--<?php echo esc_attr($event_type); ?>"></span><?php echo esc_html($event_label); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                    <aside class="hw-analytics-main-chart__summary hw-analytics-card hw-analytics-card--inset">
                        <h3 data-hw-analytics-summary-title>
                            <?php
                            printf(
                                /* translators: %d: day count */
                                esc_html__('Unique Readers (%d Days)', 'default'),
                                $summary_days
                            );
                            ?>
                        </h3>
                        <p class="hw-analytics-summary__value" data-hw-analytics-summary-value><?php echo esc_html((string) ($chart_summary['value'] ?? __('N/A', 'default'))); ?></p>
                        <?php if (!empty($chart_summary['delta'])) : ?>
                            <p class="hw-analytics-summary__delta <?php echo esc_attr(hw_ad_analytics_delta_class((string) ($chart_summary['direction'] ?? 'flat'))); ?>"><?php echo esc_html((string) $chart_summary['delta']); ?></p>
                        <?php endif; ?>
                        <p class="hw-analytics-summary__text" data-hw-analytics-summary-description><?php echo esc_html((string) ($chart_summary['explanation'] ?? '')); ?></p>
                        <p class="hw-analytics-summary__source">
                            <strong data-hw-analytics-summary-source-label><?php esc_html_e('Strongest growth source', 'default'); ?></strong><br />
                            <span data-hw-analytics-summary-source-text><?php echo esc_html((string) ($chart_summary['source'] ?? '')); ?></span>
                        </p>
                        <a class="hw-analytics-link" data-hw-analytics-summary-action href="<?php echo esc_url(hw_ad_analytics_panel_url(['hw_story' => $story_id, 'hw_range' => $range_days, 'hw_analytics_tab' => 'readers'])); ?>"><?php esc_html_e('Open Readers', 'default'); ?></a>
                    </aside>
                </div>
            </section>

            <div class="hw-analytics-grid hw-analytics-grid--overview">
                <article class="hw-analytics-panel hw-analytics-card">
                    <?php echo hw_ad_analytics_section_head('users', __('Reader Status Snapshot', 'default'), __('How readers are tracking your story.', 'default')); // phpcs:ignore ?>
                    <?php
                    $rs_rows = (array) ($reader_status['rows'] ?? []);
                    $bar_parts = [];
                    foreach ($rs_rows as $row) {
                        if (($row['percent'] ?? null) !== null && (float) $row['percent'] > 0) {
                            $bar_parts[] = sprintf(
                                '<span class="hw-analytics-bar__seg hw-analytics-bar__seg--%1$s" style="width:%2$s%%" title="%3$s"></span>',
                                esc_attr(sanitize_html_class((string) ($row['key'] ?? 'seg'))),
                                esc_attr((string) $row['percent']),
                                esc_attr((string) ($row['label'] ?? ''))
                            );
                        }
                    }
                    ?>
                    <div class="hw-analytics-bar" aria-hidden="true"><?php echo $bar_parts ? implode('', $bar_parts) : ''; // phpcs:ignore ?></div>
                    <ul class="hw-analytics-list hw-analytics-list--status">
                        <?php foreach ($rs_rows as $row) : ?>
                            <li>
                                <span class="hw-analytics-status-row">
                                    <span class="hw-analytics-status-row__dot hw-analytics-status-row__dot--<?php echo esc_attr(sanitize_html_class((string) ($row['key'] ?? 'seg'))); ?>" aria-hidden="true"></span>
                                    <span class="hw-analytics-status-row__label"><?php echo esc_html((string) ($row['label'] ?? '')); ?></span>
                                </span>
                                <span class="hw-analytics-status-row__value">
                                    <?php
                                    echo esc_html($row['count'] !== null ? hw_author_dashboard_format_number((int) $row['count']) : __('N/A', 'default'));
                                    if (($row['percent'] ?? null) !== null) {
                                        echo ' &middot; ' . esc_html(number_format_i18n((float) $row['percent'], 1)) . '%';
                                    }
                                    ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <a class="hw-analytics-link" href="<?php echo esc_url(hw_ad_analytics_panel_url(['hw_story' => $story_id, 'hw_range' => $range_days, 'hw_analytics_tab' => 'readers'])); ?>"><?php esc_html_e('Open Readers', 'default'); ?></a>
                </article>

                <div class="hw-analytics-fan-rail">
                    <article class="hw-analytics-panel hw-analytics-card hw-analytics-panel--fan">
                        <?php
                        $fan_score_title = function_exists('hw_almanac_term')
                            ? hw_almanac_term('fan-score')
                            : __('Fan Score', 'default');
                        echo hw_ad_analytics_section_head('fire', $fan_score_title, __('Audience devotion — not a star rating.', 'default'), function_exists('hw_almanac_term')); // phpcs:ignore
                        ?>
                        <div class="hw-analytics-fan-score">
                            <strong class="hw-analytics-fan-score__value"><?php echo esc_html($fan['fan_score'] !== null ? number_format_i18n((float) $fan['fan_score'], 0) : __('N/A', 'default')); ?></strong>
                            <span class="hw-analytics-fan-score__label"><?php echo esc_html((string) ($fan['fan_score_label'] ?? '')); ?></span>
                        </div>
                        <a class="hw-analytics-link" href="<?php echo esc_url(hw_ad_analytics_panel_url(['hw_story' => $story_id, 'hw_range' => $range_days, 'hw_analytics_tab' => 'reception'])); ?>"><?php esc_html_e('See how Fan Score is calculated', 'default'); ?></a>
                    </article>

                    <article class="hw-analytics-panel hw-analytics-card hw-analytics-panel--activity" aria-label="<?php esc_attr_e('Recent activity', 'default'); ?>">
                        <?php echo hw_ad_analytics_section_head('fire', __('Recent Activity', 'default'), __('Latest reader and platform signals.', 'default')); // phpcs:ignore ?>
                        <?php if (!empty($activity)) : ?>
                            <ul class="hw-analytics-activity__list">
                                <?php foreach (array_slice($activity, 0, 5) as $item) : ?>
                                    <li>
                                        <span class="hw-analytics-activity__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon((string) ($item['icon'] ?? 'fire')); // phpcs:ignore ?></span>
                                        <span><?php echo esc_html((string) ($item['text'] ?? '')); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else : ?>
                            <p class="hw-analytics-empty"><?php esc_html_e('No recent activity yet.', 'default'); ?></p>
                        <?php endif; ?>
                    </article>
                </div>

                <?php echo hw_ad_analytics_render_visibility_card($rankings, $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
            <?php endif; ?>
        </section>
        <?php
        return ob_get_clean();
    }
}
