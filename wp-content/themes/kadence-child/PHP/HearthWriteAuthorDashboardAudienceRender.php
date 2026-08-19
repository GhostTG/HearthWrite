<?php
/**
 * Author Dashboard — Audience tab (isolated from Overview).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_audience_format_count')) {
    function hw_audience_format_count($value) {
        if ($value === null) {
            return null;
        }
        return number_format_i18n(max(0, (int) $value));
    }
}

if (!function_exists('hw_audience_render_delta')) {
    function hw_audience_render_delta(array $delta) {
        $label = (string) ($delta['label'] ?? '');
        if ($label === '' || ($delta['value'] ?? null) === null) {
            return '';
        }
        $dir = (string) ($delta['direction'] ?? 'flat');
        $class = $dir === 'up' ? 'is-up' : ($dir === 'down' ? 'is-down' : 'is-flat');
        return '<span class="hw-audience-kpi__delta ' . esc_attr($class) . '">' . esc_html($label) . '</span>';
    }
}

if (!function_exists('hw_ad_render_audience_tab_panel')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_ad_render_audience_tab_panel(array $ctx) {
        $audience = (array) ($ctx['audience'] ?? []);
        $story_id = (int) ($ctx['story_id'] ?? 0);
        $range = (array) ($audience['range'] ?? ($ctx['timeframe'] ?? []));
        $range_days = (int) ($range['days'] ?? 30);
        $range_label = (string) ($range['label'] ?? '');

        $js_payload = function_exists('hw_ad_build_audience_js_payload')
            ? hw_ad_build_audience_js_payload($audience, $story_id)
            : [];

        ob_start();
        ?>
        <div class="hw-audience-analytics-page" data-hw-audience-analytics>
            <header class="hw-audience-page__header">
                <div class="hw-audience-page__header-copy">
                    <h2 class="hw-audience-page__title"><?php esc_html_e('Audience', 'default'); ?></h2>
                    <p class="hw-audience-page__subtitle"><?php esc_html_e('Understand who your readers are, where they come from, and how your audience is changing.', 'default'); ?></p>
                </div>
                <div class="hw-audience-page__header-actions">
                    <label class="hw-audience-page__range hw-audience-control-group">
                        <span class="screen-reader-text"><?php esc_html_e('Date range', 'default'); ?></span>
                        <select class="hw-audience-select hw-audience-control hw-audience-range-select" data-hw-audience-range>
                            <?php
                            foreach ([7 => __('Last 7 days', 'default'), 30 => __('Last 30 days', 'default'), 90 => __('Last 90 days', 'default'), 0 => __('All time', 'default')] as $days => $label) :
                                $value = $days === 0 ? 'all' : (string) $days;
                                ?>
                                <option value="<?php echo esc_attr($value); ?>" <?php selected($range_days, $days); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="button" class="hw-analytics-btn hw-analytics-btn--ghost" disabled><?php esc_html_e('Export Report', 'default'); ?></button>
                </div>
            </header>

            <div class="hw-audience-kpis" role="list">
                <?php
                $kpi_order = ['total_readers', 'followers', 'fans', 'favorites', 'lists'];
                foreach ($kpi_order as $key) :
                    $kpi = (array) (($audience['kpis'][$key] ?? []));
                    $val = hw_audience_format_count($kpi['value'] ?? null);
                    ?>
                    <article class="hw-audience-kpi hw-audience-card" role="listitem">
                        <span class="hw-audience-kpi__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon((string) ($kpi['icon'] ?? 'chart')); // phpcs:ignore ?></span>
                        <span class="hw-audience-kpi__label"><?php echo esc_html((string) ($kpi['label'] ?? '')); ?></span>
                        <strong class="hw-audience-kpi__value" data-hw-audience-kpi-value="<?php echo esc_attr($key); ?>"><?php echo esc_html($val !== null ? $val : '—'); ?></strong>
                        <span data-hw-audience-kpi-delta="<?php echo esc_attr($key); ?>"><?php echo wp_kses_post(hw_audience_render_delta((array) ($kpi['delta'] ?? []))); ?></span>
                    </article>
                <?php endforeach; ?>
            </div>

            <article class="hw-audience-growth hw-audience-card hw-audience-chart-card hw-audience-chart-card--primary">
                <header class="hw-audience-card__head">
                    <div>
                        <h3><?php esc_html_e('Audience Growth', 'default'); ?></h3>
                        <p><?php esc_html_e('Track any audience metric over time.', 'default'); ?></p>
                    </div>
                    <div class="hw-audience-growth__controls">
                        <label class="hw-audience-control-group">
                            <span><?php esc_html_e('Metric', 'default'); ?></span>
                            <select class="hw-audience-select hw-audience-control hw-audience-metric-select" id="hwAudienceGrowthMetric" data-hw-audience-growth-metric>
                                <?php foreach ((array) ($audience['growth']['metrics'] ?? []) as $metric) : ?>
                                    <option value="<?php echo esc_attr((string) ($metric['key'] ?? '')); ?>" <?php selected((string) ($audience['growth']['default_metric'] ?? ''), (string) ($metric['key'] ?? '')); ?>>
                                        <?php echo esc_html((string) ($metric['label'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="hw-audience-control-group">
                            <span><?php esc_html_e('Period', 'default'); ?></span>
                            <select class="hw-audience-select hw-audience-control hw-audience-period-select" disabled>
                                <option data-hw-audience-period-label><?php echo esc_html($range_label !== '' ? $range_label : __('Selected range', 'default')); ?></option>
                            </select>
                        </label>
                    </div>
                </header>
                <div class="hw-audience-growth__chart-wrap">
                    <canvas id="hwAudienceGrowthChart" class="hw-audience-chart-canvas" aria-label="<?php esc_attr_e('Audience growth chart', 'default'); ?>"></canvas>
                    <p class="hw-audience-empty-state" id="hwAudienceGrowthEmpty" hidden><?php esc_html_e('Not enough history yet to chart this metric.', 'default'); ?></p>
                </div>
            </article>

            <div class="hw-audience-row hw-audience-row--split">
                <article class="hw-audience-card hw-audience-chart-card hw-audience-nvr">
                    <header class="hw-audience-card__head">
                        <h3><?php esc_html_e('New vs Returning Readers Over Time', 'default'); ?></h3>
                    </header>
                    <div class="hw-audience-nvr__body">
                        <div class="hw-audience-nvr__chart">
                            <div id="hwNewReturningStackedArea" class="hw-audience-nvr__stacked-area" role="img" aria-label="<?php esc_attr_e('100 percent stacked area chart of new vs returning readers', 'default'); ?>"></div>
                            <canvas id="hwNewReturningChart" class="hw-audience-chart-canvas" aria-label="<?php esc_attr_e('New vs returning readers chart', 'default'); ?>"></canvas>
                            <p class="hw-audience-empty-state" id="hwNewReturningEmpty" <?php echo !empty($audience['new_vs_returning']['has_data']) ? 'hidden' : ''; ?>>
                                <?php esc_html_e('Reader mix trends will appear after more tracked reading sessions.', 'default'); ?>
                            </p>
                        </div>
                        <div class="hw-audience-nvr__stats">
                            <div>
                                <span><?php esc_html_e('New Readers', 'default'); ?></span>
                                <strong data-hw-audience-avg-new><?php echo esc_html(number_format_i18n((float) ($audience['new_vs_returning']['avg_new_share'] ?? 0), 1)); ?>%</strong>
                            </div>
                            <div>
                                <span><?php esc_html_e('Returning Readers', 'default'); ?></span>
                                <strong data-hw-audience-avg-returning><?php echo esc_html(number_format_i18n((float) ($audience['new_vs_returning']['avg_returning_share'] ?? 0), 1)); ?>%</strong>
                            </div>
                        </div>
                    </div>
                </article>

                <article class="hw-audience-card hw-audience-chart-card hw-audience-composition">
                    <header class="hw-audience-card__head">
                        <h3><?php esc_html_e('Reader Composition', 'default'); ?></h3>
                    </header>
                    <div class="hw-audience-composition__body" id="hwReaderCompositionWrap">
                        <div class="hw-audience-composition__chart">
                            <canvas id="hwReaderCompositionChart" class="hw-audience-chart-canvas" aria-label="<?php esc_attr_e('Reader composition chart', 'default'); ?>"></canvas>
                            <div class="hw-audience-composition__center">
                                <strong><?php echo esc_html(hw_audience_format_count($audience['composition']['total'] ?? 0)); ?></strong>
                                <span><?php esc_html_e('Total Readers', 'default'); ?></span>
                            </div>
                        </div>
                        <ul class="hw-audience-composition__legend">
                            <?php foreach ((array) ($audience['composition']['segments'] ?? []) as $seg) : ?>
                                <li>
                                    <i data-seg="<?php echo esc_attr((string) ($seg['key'] ?? '')); ?>"></i>
                                    <span><?php echo esc_html((string) ($seg['label'] ?? '')); ?></span>
                                    <em><?php echo esc_html(number_format_i18n((float) ($seg['percent'] ?? 0), 1) . '% · ' . hw_audience_format_count($seg['count'] ?? 0)); ?></em>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="hw-audience-empty-state" id="hwReaderCompositionEmpty" <?php echo !empty($audience['composition']['has_data']) ? 'hidden' : ''; ?>>
                            <?php esc_html_e('Composition segments appear once readers are classified from tracked activity.', 'default'); ?>
                        </p>
                    </div>
                </article>
            </div>

            <div class="hw-audience-row hw-audience-row--split">
                <article class="hw-audience-card hw-audience-chart-card hw-audience-sources">
                    <header class="hw-audience-card__head">
                        <h3><?php esc_html_e('New Reader Sources', 'default'); ?></h3>
                    </header>
                    <div class="hw-audience-sources__body">
                        <div class="hw-audience-sources__rank-wrap">
                            <ul class="hw-audience-sources-legend" id="hwReaderSourcesLegend" hidden></ul>
                            <ul class="hw-audience-sources-shell" id="hwReaderSourcesShell" <?php echo !empty($audience['sources']['has_data']) ? 'hidden' : ''; ?>>
                                <li><span><?php esc_html_e('Direct / Bookmark', 'default'); ?></span><i></i></li>
                                <li><span><?php esc_html_e('Search Engines', 'default'); ?></span><i></i></li>
                                <li><span><?php esc_html_e('Internal Discovery', 'default'); ?></span><i></i></li>
                                <li><span><?php esc_html_e('Recommendations', 'default'); ?></span><i></i></li>
                                <li><span><?php esc_html_e('Social Media', 'default'); ?></span><i></i></li>
                                <li><span><?php esc_html_e('External Links', 'default'); ?></span><i></i></li>
                                <li><span><?php esc_html_e('Unknown', 'default'); ?></span><i></i></li>
                            </ul>
                        </div>
                        <div class="hw-audience-sources__chart-wrap" id="hwReaderSourcesChartWrap">
                            <canvas id="hwReaderSourcesChart" class="hw-audience-chart-canvas" aria-label="<?php esc_attr_e('New reader sources chart', 'default'); ?>"></canvas>
                            <div class="hw-audience-sources__chart-shell" id="hwReaderSourcesChartShell" <?php echo !empty($audience['sources']['has_data']) ? 'hidden' : ''; ?> aria-hidden="true"><span></span></div>
                        </div>
                        <p class="hw-audience-empty-state" id="hwReaderSourcesEmpty" <?php echo !empty($audience['sources']['has_data']) ? 'hidden' : ''; ?>>
                            <?php
                            echo esc_html(
                                !empty($audience['sources']['tracking_enabled'])
                                    ? __('Source tracking will begin after the next new reader visit.', 'default')
                                    : __('Source tracking is being enabled for new reader visits.', 'default')
                            );
                            ?>
                        </p>
                    </div>
                </article>

                <article class="hw-audience-card hw-audience-countries">
                    <header class="hw-audience-card__head">
                        <h3><?php esc_html_e('Geographic Breakdown', 'default'); ?></h3>
                    </header>
                    <div class="hw-audience-geo" id="hwAudienceGeoWrap">
                        <div class="hw-audience-geo__map" id="hwAudienceGeoMap" aria-label="<?php esc_attr_e('Audience world map', 'default'); ?>">
                            <div class="hw-audience-geo__vector"></div>
                            <p class="hw-audience-empty-state" id="hwAudienceGeoEmpty" <?php echo !empty($audience['countries']['available']) ? 'hidden' : ''; ?>><?php echo esc_html((string) ($audience['countries']['message'] ?? '')); ?></p>
                        </div>
                        <div class="hw-audience-geo__list-wrap">
                            <h4 class="hw-audience-geo__list-title"><?php esc_html_e('Top Countries', 'default'); ?></h4>
                            <ul class="hw-audience-geo__list" id="hwAudienceGeoList" <?php echo !empty($audience['countries']['available']) ? '' : 'hidden'; ?>></ul>
                            <ul class="hw-audience-geo__list-shell" id="hwAudienceGeoListShell" <?php echo !empty($audience['countries']['available']) ? 'hidden' : ''; ?>>
                                <li><?php esc_html_e('No country data yet', 'default'); ?></li>
                                <li><?php esc_html_e('Geography insights will appear after privacy-safe country signals are collected.', 'default'); ?></li>
                            </ul>
                        </div>
                    </div>
                </article>
            </div>

            <div class="hw-audience-row hw-audience-row--split">
                <article class="hw-audience-card hw-audience-community">
                    <header class="hw-audience-card__head">
                        <h3><?php esc_html_e('Community Interaction', 'default'); ?></h3>
                    </header>
                    <ul class="hw-audience-community__tiles" data-hw-audience-community-tiles>
                        <?php
                        $community_icons = [
                            'comments' => 'comment',
                            'reactions' => 'heart',
                            'favorites' => 'book',
                            'lists' => 'layers',
                        ];
                        foreach ((array) ($audience['community'] ?? []) as $row) :
                            $count = hw_audience_format_count($row['count'] ?? null);
                            $metric_key = (string) ($row['key'] ?? '');
                            ?>
                            <li class="hw-audience-community__tile" data-hw-audience-community-tile="<?php echo esc_attr($metric_key); ?>">
                                <div class="hw-audience-community__tile-head">
                                    <span class="hw-audience-community__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon((string) ($community_icons[$metric_key] ?? 'chart')); // phpcs:ignore ?></span>
                                    <span class="hw-audience-community__label"><?php echo esc_html((string) ($row['label'] ?? '')); ?></span>
                                </div>
                                <div class="hw-audience-community__tile-value">
                                    <strong data-hw-audience-community-count="<?php echo esc_attr($metric_key); ?>"><?php echo esc_html($count !== null ? $count : '—'); ?></strong>
                                    <small data-hw-audience-community-delta="<?php echo esc_attr($metric_key); ?>"><?php echo wp_kses_post(hw_audience_render_delta((array) ($row['delta'] ?? []))); ?></small>
                                </div>
                                <div class="hw-audience-community__meter"><i data-hw-audience-community-meter="<?php echo esc_attr($metric_key); ?>"></i></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </article>

                <article class="hw-audience-card hw-audience-device">
                    <header class="hw-audience-card__head">
                        <h3><?php esc_html_e('Device Breakdown', 'default'); ?></h3>
                    </header>
                    <div class="hw-audience-device__body">
                        <div class="hw-audience-device__chart-wrap">
                            <canvas id="hwAudienceDeviceChart" class="hw-audience-chart-canvas" aria-label="<?php esc_attr_e('Device breakdown chart', 'default'); ?>"></canvas>
                            <div class="hw-audience-device__chart-shell" id="hwAudienceDeviceChartShell" <?php echo !empty($audience['device']['available']) ? 'hidden' : ''; ?> aria-hidden="true"><span></span></div>
                        </div>
                        <ul class="hw-audience-device__list" id="hwAudienceDeviceList" <?php echo !empty($audience['device']['available']) ? '' : 'hidden'; ?>></ul>
                        <ul class="hw-audience-device__shell" id="hwAudienceDeviceShell" <?php echo !empty($audience['device']['available']) ? 'hidden' : ''; ?>>
                            <li><?php esc_html_e('Mobile — awaiting data', 'default'); ?></li>
                            <li><?php esc_html_e('Desktop — awaiting data', 'default'); ?></li>
                            <li><?php esc_html_e('Tablet — awaiting data', 'default'); ?></li>
                            <li><?php esc_html_e('Unknown — awaiting data', 'default'); ?></li>
                        </ul>
                        <p class="hw-audience-empty-state" id="hwAudienceDeviceEmpty" <?php echo !empty($audience['device']['available']) ? 'hidden' : ''; ?>><?php echo esc_html((string) (($audience['device']['message'] ?? __('Device insights will appear once reader device signals are available.', 'default')))); ?></p>
                    </div>
                </article>
            </div>

            <div class="hw-audience-row hw-audience-row--full">
                <article class="hw-audience-card hw-audience-heatmap hw-audience-heatmap--full">
                    <header class="hw-audience-card__head">
                        <h3><?php esc_html_e('Reader Activity Heatmap', 'default'); ?></h3>
                    </header>
                    <div class="hw-audience-heatmap__layout">
                        <div id="hwReaderActivityHeatmap" class="hw-audience-heatmap__grid" role="img" aria-label="<?php esc_attr_e('Reader activity by day and hour', 'default'); ?>">
                            <p class="hw-audience-empty-state" id="hwReaderActivityHeatmapEmpty" <?php echo !empty($audience['heatmap']['has_data']) ? 'hidden' : ''; ?>>
                                <?php esc_html_e('Not enough data yet to identify peak activity.', 'default'); ?>
                            </p>
                        </div>
                        <aside class="hw-audience-heatmap__peak-card" id="hwAudiencePeakCard">
                            <h4><?php esc_html_e('Peak Activity', 'default'); ?></h4>
                            <strong data-hw-audience-peak-label><?php echo esc_html((string) ($audience['heatmap']['peak']['label'] ?? __('Awaiting data', 'default'))); ?></strong>
                            <p><?php esc_html_e('Your readers are most active during this window.', 'default'); ?></p>
                            <small data-hw-audience-peak-day><?php echo esc_html((string) ($audience['heatmap']['peak']['day'] ?? '')); ?></small>
                            <em><?php esc_html_e('Consider publishing shortly before this window.', 'default'); ?></em>
                        </aside>
                    </div>
                </article>
            </div>

            <footer class="hw-audience-page__footer">
                <p><?php esc_html_e('Analytics are updated periodically. All times are shown in your local time zone.', 'default'); ?></p>
            </footer>
        </div>
        <script>
        window.HWAudienceAnalytics = <?php echo wp_json_encode($js_payload); ?>;
        </script>
        <?php
        return ob_get_clean();
    }
}
