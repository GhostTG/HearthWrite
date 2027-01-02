<?php
/**
 * Studio Analytics — Audience tab (clay). Server-rendered; no Chart.js and no map.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_audience_format_count')) {
    /**
     * @param mixed $value
     */
    function hw_audience_format_count($value): ?string {
        if ($value === null || $value === '') {
            return null;
        }
        return number_format_i18n(max(0, (int) $value));
    }
}

if (!function_exists('hw_audience_render_delta')) {
    /**
     * @param array<string,mixed> $delta
     */
    function hw_audience_render_delta(array $delta): string {
        $label = (string) ($delta['label'] ?? '');
        if ($label === '' || ($delta['value'] ?? null) === null) {
            return '';
        }
        if ((float) ($delta['value'] ?? 0) === 0.0) {
            return '';
        }
        $class = function_exists('hw_ad_analytics_delta_class')
            ? hw_ad_analytics_delta_class((string) ($delta['direction'] ?? 'flat'))
            : 'ap-flat';
        return '<span class="ap-d ' . esc_attr($class) . '">' . esc_html($label) . '</span>';
    }
}

if (!function_exists('hw_ad_render_audience_tab_panel')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_ad_render_audience_tab_panel(array $ctx): string {
        $audience = is_array($ctx['audience'] ?? null) ? $ctx['audience'] : [];
        $story_id = (int) ($ctx['story_id'] ?? 0);
        $days = (int) ((is_array($ctx['timeframe'] ?? null) ? $ctx['timeframe']['days'] : null) ?? 30);
        $growth = is_array($audience['growth'] ?? null) ? $audience['growth'] : [];
        $metrics = is_array($growth['metrics'] ?? null) ? $growth['metrics'] : [];
        $series_by = is_array($growth['series_by_metric'] ?? null) ? $growth['series_by_metric'] : [];
        $metric = hw_ad_an_query_key('hw_aud_metric', (string) ($growth['default_metric'] ?? 'total_readers'));
        $metric_keys = [];
        foreach ($metrics as $row) {
            if (is_array($row) && (string) ($row['key'] ?? '') !== '') {
                $metric_keys[] = (string) $row['key'];
            }
        }
        if (!in_array($metric, $metric_keys, true)) {
            $metric = (string) ($growth['default_metric'] ?? 'total_readers');
        }
        $kpis = is_array($audience['kpis'] ?? null) ? $audience['kpis'] : [];
        $status = is_array($ctx['reader_status'] ?? null) ? $ctx['reader_status'] : [];
        $status_rows = is_array($status['rows'] ?? null) ? $status['rows'] : [];
        $composition = is_array($audience['composition'] ?? null) ? $audience['composition'] : [];
        $nvr = is_array($audience['new_vs_returning'] ?? null) ? $audience['new_vs_returning'] : [];
        $sources = is_array($audience['sources'] ?? null) ? $audience['sources'] : [];
        $countries = is_array($audience['countries'] ?? null) ? $audience['countries'] : [];
        $device = is_array($audience['device'] ?? null) ? $audience['device'] : [];
        $heatmap = is_array($audience['heatmap'] ?? null) ? $audience['heatmap'] : [];
        $status_hue = [
            'currently_reading' => 'hu-info',
            'want_to_read' => 'hu-gold',
            'completed' => 'hu-ok',
            'on_hold' => 'hu-faint',
            'dropped' => 'hu-bad',
        ];
        $comp_hue = [
            'casual' => 'hu-ember',
            'loyal' => 'hu-info',
            'core_fan' => 'hu-gold',
            'super_fan' => 'hu-ok',
        ];
        $device_hue = [
            'mobile' => 'hu-ember',
            'desktop' => 'hu-info',
            'tablet' => 'hu-gold',
            'unknown' => 'hu-faint',
        ];
        ob_start();

        $series = is_array($series_by[$metric] ?? null) ? $series_by[$metric] : [];
        $points = [];
        $signal = false;
        foreach ($series as $point) {
            if (!is_array($point)) {
                continue;
            }
            $value = (float) ($point['value'] ?? 0);
            if ($value > 0) {
                $signal = true;
            }
            $points[] = [
                'label' => (string) ($point['label'] ?? $point['date'] ?? ''),
                'value' => $value,
            ];
        }
        if (!$signal) {
            $points = [];
        }
        ?>
        <section class="lib-slab ap-card v6-c s8">
            <div class="md-well">
                <header class="ap-h v6-h">
                    <div class="ap-ht"><h3><?php esc_html_e('Audience Growth', 'default'); ?></h3></div>
                    <?php if ($metrics !== []) : ?>
                        <label class="ap-sel">
                            <span class="screen-reader-text"><?php esc_html_e('Growth metric', 'default'); ?></span>
                            <select class="ap-metric" onchange="if(this.value){window.location.href=this.value;}">
                                <?php foreach ($metrics as $row) :
                                    if (!is_array($row)) {
                                        continue;
                                    }
                                    $key = (string) ($row['key'] ?? '');
                                    $href = hw_ad_an_url($story_id, $days, 'readers', ['hw_aud_metric' => $key]);
                                    ?>
                                    <option value="<?php echo esc_url($href); ?>" <?php selected($key, $metric); ?>><?php echo esc_html((string) ($row['label'] ?? '')); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                </header>
                <?php echo hw_ad_analytics_area_chart($points, [
                    'aria' => __('Audience growth', 'default'),
                    'empty' => __('Not enough audience history in this range yet.', 'default'),
                    'hue' => 'hu-ember',
                    'modifier' => 'ap-ch--growth',
                ]); ?>
            </div>
        </section>
        <section class="lib-slab ap-card v6-c s4">
            <div class="md-well v6-ks">
                <div class="v6-kst">
                    <?php foreach (['total_readers', 'fans', 'lists'] as $key) :
                        $kpi = is_array($kpis[$key] ?? null) ? $kpis[$key] : [];
                        $formatted = hw_audience_format_count($kpi['value'] ?? null);
                        $delta = is_array($kpi['delta'] ?? null) ? $kpi['delta'] : [];
                        ?>
                        <article class="ap-kpi <?php echo $key === 'fans' ? 'hu-gold' : ($key === 'lists' ? 'hu-info' : 'hu-ember'); ?>">
                            <div class="ap-kt"><span class="ap-ico"><?php hw_ad_an_icon($key === 'fans' ? 'fire' : ($key === 'lists' ? 'layers' : 'users')); ?></span><span><?php echo esc_html((string) ($kpi['label'] ?? $key)); ?></span></div>
                            <strong><?php echo esc_html($formatted ?? '—'); ?></strong>
                            <?php echo hw_audience_render_delta($delta); ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php
        $status_live = [];
        foreach ($status_rows as $row) {
            if (!is_array($row) || $row['count'] === null) {
                continue;
            }
            $status_live[] = $row;
        }
        ?>
        <section class="lib-slab ap-card v6-c s6">
            <div class="md-well">
                <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Reader Status', 'default'); ?></h3></div></header>
                <?php if ($status_live === []) : ?>
                    <?php echo hw_ad_an_empty(__('No reader status counts yet.', 'default')); ?>
                <?php else : ?>
                    <div class="ap-segbar" aria-hidden="true">
                        <?php foreach ($status_live as $row) :
                            $pct = (float) ($row['percent'] ?? 0);
                            if ($pct <= 0) {
                                continue;
                            }
                            $hue = $status_hue[(string) ($row['key'] ?? '')] ?? 'hu-faint';
                            ?>
                            <i class="<?php echo esc_attr($hue); ?>" style="flex:<?php echo esc_attr(hw_ad_analytics_num($pct)); ?>"></i>
                        <?php endforeach; ?>
                    </div>
                    <ul class="ap-rows">
                        <?php foreach ($status_live as $row) :
                            $hue = $status_hue[(string) ($row['key'] ?? '')] ?? 'hu-faint';
                            ?>
                            <li><i class="<?php echo esc_attr($hue); ?>"></i><span><?php echo esc_html((string) ($row['label'] ?? '')); ?></span><b><?php echo esc_html(number_format_i18n((int) $row['count'])); ?><?php if ($row['percent'] !== null) : ?> <em><?php echo esc_html(number_format_i18n((float) $row['percent'], 0) . '%'); ?></em><?php endif; ?></b></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
        <?php
        $segments = is_array($composition['segments'] ?? null) ? $composition['segments'] : [];
        $slices = [];
        foreach ($segments as $seg) {
            if (!is_array($seg)) {
                continue;
            }
            $slices[] = [
                'value' => (float) ($seg['count'] ?? 0),
                'hue' => $comp_hue[(string) ($seg['key'] ?? '')] ?? 'hu-faint',
            ];
        }
        ?>
        <section class="lib-slab ap-card v6-c s6">
            <div class="md-well">
                <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Reader Composition', 'default'); ?></h3></div></header>
                <?php if (empty($composition['has_data'])) : ?>
                    <?php echo hw_ad_an_empty(__('Not enough readers to describe composition yet.', 'default')); ?>
                <?php else : ?>
                    <div class="ap-comp v6-comp">
                        <div class="ap-donut-wrap">
                            <?php echo hw_ad_analytics_donut($slices); ?>
                            <div class="ap-dc"><strong><?php echo esc_html(number_format_i18n((int) ($composition['total'] ?? 0))); ?></strong></div>
                        </div>
                        <ul class="ap-rows">
                            <?php foreach ($segments as $seg) :
                                if (!is_array($seg) || (int) ($seg['count'] ?? 0) <= 0) {
                                    continue;
                                }
                                $hue = $comp_hue[(string) ($seg['key'] ?? '')] ?? 'hu-faint';
                                ?>
                                <li><i class="<?php echo esc_attr($hue); ?>"></i><span><?php echo esc_html((string) ($seg['label'] ?? '')); ?></span><b><?php echo esc_html(number_format_i18n((int) $seg['count'])); ?> <em><?php echo esc_html(number_format_i18n((float) ($seg['percent'] ?? 0), 0) . '%'); ?></em></b></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
        $nvr_series = is_array($nvr['series'] ?? null) ? $nvr['series'] : [];
        $share_points = [];
        foreach ($nvr_series as $row) {
            if (!is_array($row)) {
                continue;
            }
            $new = (int) ($row['new_readers'] ?? 0);
            $ret = (int) ($row['returning_readers'] ?? 0);
            $share_points[] = [
                'label' => (string) ($row['label'] ?? ''),
                'share' => (float) ($row['new_share'] ?? 0),
                'tip' => (string) ($row['label'] ?? '') . ' · ' . sprintf(
                    /* translators: 1: new readers, 2: returning readers */
                    __('%1$s new · %2$s returning', 'default'),
                    number_format_i18n($new),
                    number_format_i18n($ret)
                ),
            ];
        }
        ?>
        <section class="lib-slab ap-card v6-c s6">
            <div class="md-well">
                <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('New vs Returning', 'default'); ?></h3></div></header>
                <?php echo hw_ad_analytics_share_chart(
                    $share_points,
                    __('New and returning readers', 'default'),
                    __('Not enough new and returning readers in this range yet.', 'default')
                ); ?>
                <?php if (!empty($nvr['has_data'])) : ?>
                    <ul class="ap-legend">
                        <li><i class="hu-ember"></i><?php esc_html_e('New', 'default'); ?> <b><?php echo esc_html(number_format_i18n((float) ($nvr['avg_new_share'] ?? 0), 0) . '%'); ?></b></li>
                        <li><i class="hu-info"></i><?php esc_html_e('Returning', 'default'); ?> <b><?php echo esc_html(number_format_i18n((float) ($nvr['avg_returning_share'] ?? 0), 0) . '%'); ?></b></li>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
        <?php $source_rows = is_array($sources['rows'] ?? null) ? $sources['rows'] : []; ?>
        <section class="lib-slab ap-card v6-c s6">
            <div class="md-well">
                <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('New Reader Sources', 'default'); ?></h3></div></header>
                <?php if (empty($sources['has_data'])) : ?>
                    <?php echo hw_ad_an_empty(__('No source data yet.', 'default')); ?>
                <?php else : ?>
                    <ul class="ap-rank v6-src">
                        <?php foreach ($source_rows as $row) :
                            if (!is_array($row) || (int) ($row['count'] ?? 0) <= 0) {
                                continue;
                            }
                            ?>
                            <li>
                                <span><?php echo esc_html((string) ($row['label'] ?? '')); ?><em><?php echo esc_html(number_format_i18n((float) ($row['percent'] ?? 0), 0) . '%'); ?></em></span>
                                <b><?php echo esc_html(number_format_i18n((int) $row['count'])); ?></b>
                                <?php echo hw_ad_an_track((float) ($row['percent'] ?? 0), 'hu-ember'); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
        <?php
        $country_rows = is_array($countries['rows'] ?? null) ? $countries['rows'] : [];
        $country_message = (string) ($countries['message'] ?? '');
        ?>
        <section class="lib-slab ap-card v6-c s8">
            <div class="md-well">
                <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Where Readers Are', 'default'); ?></h3></div></header>
                <?php if ($country_rows === []) : ?>
                    <?php echo hw_ad_an_empty($country_message !== '' ? $country_message : __('No country data yet.', 'default')); ?>
                <?php else : ?>
                    <ul class="ap-rank">
                        <?php foreach ($country_rows as $row) :
                            if (!is_array($row)) {
                                continue;
                            }
                            $name = (string) ($row['country_name'] ?? $row['country_code'] ?? '');
                            ?>
                            <li>
                                <span><?php echo esc_html($name); ?><em><?php echo esc_html(number_format_i18n((float) ($row['share'] ?? 0), 0) . '%'); ?></em></span>
                                <b><?php echo esc_html(number_format_i18n((int) ($row['readers'] ?? 0))); ?></b>
                                <?php echo hw_ad_an_track((float) ($row['share'] ?? 0), 'hu-gold'); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
        <?php
        $device_rows = is_array($device['rows'] ?? null) ? $device['rows'] : [];
        $device_slices = [];
        foreach ($device_rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $device_slices[] = [
                'value' => (float) ($row['count'] ?? 0),
                'hue' => $device_hue[(string) ($row['key'] ?? '')] ?? 'hu-faint',
            ];
        }
        ?>
        <section class="lib-slab ap-card v6-c s4">
            <div class="md-well">
                <header class="ap-h v6-h"><div class="ap-ht"><h3><?php esc_html_e('Devices', 'default'); ?></h3></div></header>
                <?php if (empty($device['available'])) : ?>
                    <?php echo hw_ad_an_empty((string) ($device['message'] ?? __('No device data yet.', 'default'))); ?>
                <?php else : ?>
                    <div class="v6-dev">
                        <?php echo hw_ad_analytics_donut($device_slices); ?>
                        <ul class="ap-list3">
                            <?php foreach ($device_rows as $row) :
                                if (!is_array($row) || (int) ($row['count'] ?? 0) <= 0) {
                                    continue;
                                }
                                $hue = $device_hue[(string) ($row['key'] ?? '')] ?? 'hu-faint';
                                ?>
                                <li><i class="<?php echo esc_attr($hue); ?>"></i><span><?php echo esc_html((string) ($row['label'] ?? '')); ?></span><b><?php echo esc_html(number_format_i18n((int) $row['count'])); ?></b><em><?php echo esc_html(number_format_i18n((float) ($row['percent'] ?? 0), 0) . '%'); ?></em></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
        $cells = is_array($heatmap['cells'] ?? null) ? $heatmap['cells'] : [];
        $grid = [];
        foreach ($cells as $cell) {
            if (!is_array($cell)) {
                continue;
            }
            $grid[(int) ($cell['day'] ?? -1) . ':' . (int) ($cell['hour'] ?? -1)] = (int) ($cell['count'] ?? 0);
        }
        $max = (int) ($heatmap['max'] ?? 0);
        $peak = is_array($heatmap['peak'] ?? null) ? $heatmap['peak'] : null;
        $day_order = [1 => __('Mon', 'default'), 2 => __('Tue', 'default'), 3 => __('Wed', 'default'), 4 => __('Thu', 'default'), 5 => __('Fri', 'default'), 6 => __('Sat', 'default'), 0 => __('Sun', 'default')];
        ?>
        <section class="lib-slab ap-card v6-c s12">
            <div class="md-well">
                <header class="ap-h v6-h">
                    <div class="ap-ht"><h3><?php esc_html_e('When Readers Read', 'default'); ?></h3></div>
                    <?php if ($peak && $max > 0) : ?>
                        <p class="v6-peak"><span><?php esc_html_e('Peak', 'default'); ?></span><strong><?php echo esc_html(trim((string) ($peak['day'] ?? '') . ' · ' . (string) ($peak['label'] ?? ''), ' ·')); ?></strong></p>
                    <?php endif; ?>
                </header>
                <?php if (empty($heatmap['has_data'])) : ?>
                    <?php echo hw_ad_an_empty(__('Not enough reading times in this range yet.', 'default')); ?>
                <?php else : ?>
                    <div class="ap-hm v6-hm" role="img" aria-label="<?php esc_attr_e('Reader activity by day and hour', 'default'); ?>">
                        <div class="hr"><span></span><?php for ($hour = 0; $hour < 24; $hour++) : ?><span><?php echo $hour % 3 === 0 ? esc_html(sprintf('%02d', $hour)) : ''; ?></span><?php endfor; ?></div>
                        <?php foreach ($day_order as $day_index => $day_label) : ?>
                            <div class="rw"><span><?php echo esc_html($day_label); ?></span>
                                <?php for ($hour = 0; $hour < 24; $hour++) :
                                    $count = (int) ($grid[$day_index . ':' . $hour] ?? 0);
                                    $alpha = $max > 0 ? $count / $max : 0;
                                    ?>
                                    <i style="--a:<?php echo esc_attr(hw_ad_analytics_num($alpha)); ?>" title="<?php echo esc_attr(sprintf(
                                        /* translators: 1: day, 2: hour, 3: opens */
                                        __('%1$s %2$d:00 — %3$s opens', 'default'),
                                        $day_label,
                                        $hour,
                                        number_format_i18n($count)
                                    )); ?>"></i>
                                <?php endfor; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
        if (function_exists('hw_ad_deep_render_audience_slabs')) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped HTML from internal deep analytics renderer.
            echo hw_ad_deep_render_audience_slabs($story_id, $days);
        }
        return (string) ob_get_clean();
    }
}
