<?php
/**
 * Author Dashboard â€” Analytics panel (Overview tab).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_analytics_sparkline')) {
    function hw_ad_analytics_sparkline(array $points, $variant = 'ember') {
        if (function_exists('hw_ad_sparkline_svg')) {
            return hw_ad_sparkline_svg($points, $variant);
        }
        return '';
    }
}

if (!function_exists('hw_ad_analytics_chart_y_ticks')) {
    /**
     * @return int[]
     */
    function hw_ad_analytics_chart_y_ticks($max_val) {
        $max_val = max(0, (int) $max_val);
        if ($max_val <= 0) {
            return [0, 1];
        }
        if ($max_val <= 5) {
            return range(0, $max_val);
        }

        $raw_step = $max_val / 5;
        $mag = pow(10, floor(log10(max(1, $raw_step))));
        $norm = $raw_step / $mag;
        if ($norm <= 1) {
            $nice = 1;
        } elseif ($norm <= 2) {
            $nice = 2;
        } elseif ($norm <= 5) {
            $nice = 5;
        } else {
            $nice = 10;
        }
        $step = max(1, (int) ($nice * $mag));
        $nice_max = (int) (ceil($max_val / $step) * $step);
        $ticks = [];
        for ($t = 0; $t <= $nice_max; $t += $step) {
            $ticks[] = $t;
        }
        if (end($ticks) < $max_val) {
            $ticks[] = $max_val;
        }

        return array_values(array_unique($ticks));
    }
}

if (!function_exists('hw_ad_analytics_unique_readers_chart')) {
    /**
     * @param array<int, array<string, mixed>> $series
     */
    function hw_ad_analytics_unique_readers_chart(array $series, $metric = 'readers') {
        if (count($series) < 2) {
            return '';
        }

        $allowed = ['readers', 'views', 'followers', 'fan_score'];
        if (!in_array($metric, $allowed, true)) {
            $metric = 'readers';
        }

        $w = 720;
        $h = 200;
        $pad_left = 44;
        $pad_right = 12;
        $pad_top = 14;
        $pad_bottom = 34;
        $plot_w = $w - $pad_left - $pad_right;
        $plot_h = $h - $pad_top - $pad_bottom;

        $values = array_map(static function ($row) use ($metric) {
            return (float) ($row[$metric] ?? 0);
        }, $series);
        $max = max($values) ?: 0;
        $y_ticks = hw_ad_analytics_chart_y_ticks((int) ceil($max));
        $scale_max = max(1, (int) end($y_ticks));
        $step = $plot_w / max(1, count($values) - 1);
        $coords = [];
        foreach ($values as $i => $val) {
            $x = round($pad_left + $i * $step, 1);
            $y = round($pad_top + $plot_h - ($val / $scale_max) * $plot_h, 1);
            $coords[] = [$x, $y];
        }
        $poly = implode(' ', array_map(static function ($c) {
            return $c[0] . ',' . $c[1];
        }, $coords));
        $area = $pad_left . ',' . ($pad_top + $plot_h) . ' ' . $poly . ' ' . ($pad_left + $plot_w) . ',' . ($pad_top + $plot_h);

        $grid = '';
        foreach ($y_ticks as $tick_val) {
            $ratio = $scale_max > 0 ? ($tick_val / $scale_max) : 0;
            $gy = round($pad_top + $plot_h - ($ratio * $plot_h), 1);
            $grid .= sprintf(
                '<line x1="%1$d" y1="%2$s" x2="%3$d" y2="%2$s" stroke="rgba(249,115,22,0.12)"/>',
                $pad_left,
                esc_attr((string) $gy),
                $pad_left + $plot_w
            );
        }

        $y_axis = sprintf(
            '<line x1="%1$d" y1="%2$d" x2="%1$d" y2="%3$d" stroke="rgba(255,176,90,0.45)" stroke-width="1.25"/>',
            $pad_left,
            $pad_top,
            $pad_top + $plot_h
        );
        $x_axis = sprintf(
            '<line x1="%1$d" y1="%2$d" x2="%3$d" y2="%2$d" stroke="rgba(255,176,90,0.45)" stroke-width="1.25"/>',
            $pad_left,
            $pad_top + $plot_h,
            $pad_left + $plot_w
        );

        $y_labels = '';
        foreach ($y_ticks as $tick_val) {
            $ratio = $scale_max > 0 ? ($tick_val / $scale_max) : 0;
            $ty = round($pad_top + $plot_h - ($ratio * $plot_h), 1);
            $y_labels .= sprintf(
                '<text class="hw-analytics-chart__y-label" x="%1$d" y="%2$s" text-anchor="end" dominant-baseline="middle" fill="rgba(244,232,212,0.55)" font-size="10" font-family="system-ui,sans-serif">%3$s</text>',
                $pad_left - 6,
                esc_attr((string) $ty),
                esc_html((string) number_format_i18n($tick_val, 0))
            );
        }

        $x_labels = '';
        $label_every = max(1, (int) floor(count($series) / 6));
        foreach ($series as $i => $row) {
            if ($i % $label_every !== 0 && $i !== count($series) - 1) {
                continue;
            }
            if (!isset($coords[$i])) {
                continue;
            }
            $x_labels .= sprintf(
                '<text x="%1$s" y="%2$d" text-anchor="middle" fill="rgba(244,232,212,0.55)" font-size="10" font-family="system-ui,sans-serif">%3$s</text>',
                esc_attr((string) $coords[$i][0]),
                $pad_top + $plot_h + 18,
                esc_html((string) ($row['date'] ?? ''))
            );
        }

        $markers = '';
        foreach ($series as $i => $row) {
            if (empty($row['event']) || !isset($coords[$i])) {
                continue;
            }
            $type = (string) ($row['event_type'] ?? 'chapter');
            $color = $type === 'placement' ? '#fbbf24' : ($type === 'chapter' ? '#f97316' : '#fb923c');
            $markers .= sprintf(
                '<circle class="hw-analytics-chart__event" cx="%1$s" cy="%2$s" r="5" fill="%3$s" stroke="#0c0a12" stroke-width="2"/>',
                esc_attr((string) $coords[$i][0]),
                esc_attr((string) $coords[$i][1]),
                esc_attr($color)
            );
        }

        $hit = '';
        foreach ($coords as $i => $c) {
            $hit .= sprintf(
                '<circle class="hw-analytics-chart__point" cx="%1$s" cy="%2$s" r="12" fill="transparent" data-hw-analytics-point="%3$d"/>',
                esc_attr((string) $c[0]),
                esc_attr((string) $c[1]),
                (int) $i
            );
        }

        $labels = [
            'readers' => __('Unique readers over time', 'default'),
            'views' => __('Story views over time', 'default'),
            'followers' => __('New followers over time', 'default'),
            'fan_score' => __('Fan score over time', 'default'),
        ];

        $json = wp_json_encode($series);
        $svg = sprintf(
            '<svg class="hw-analytics-chart__svg" viewBox="0 0 %1$d %2$d" preserveAspectRatio="xMidYMid meet" role="img" aria-label="%3$s"><defs><linearGradient id="hw-analytics-grad" x1="0" y1="0" x2="0" y2="1"><stop offset="0%%" stop-color="#f97316" stop-opacity="0.32"/><stop offset="100%%" stop-color="#f97316" stop-opacity="0"/></linearGradient></defs><g class="hw-analytics-chart__grid">%4$s</g>%9$s%10$s<g class="hw-analytics-chart__axes-labels" data-hw-analytics-y-labels>%11$s%12$s</g><polygon class="hw-analytics-chart__area" points="%5$s" fill="url(#hw-analytics-grad)"/><polyline class="hw-analytics-chart__line" points="%6$s" fill="none" stroke="#f97316" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" data-hw-analytics-line/>%7$s%8$s</svg>',
            $w,
            $h,
            esc_attr($labels[$metric] ?? $labels['readers']),
            $grid,
            esc_attr($area),
            esc_attr($poly),
            $markers,
            $hit,
            $y_axis,
            $x_axis,
            $y_labels,
            $x_labels
        );

        return sprintf(
            '<div class="hw-analytics-chart__wrap" data-hw-analytics-chart data-series="%1$s" data-default-metric="%2$s" data-scale-max="%4$d">%3$s<div class="hw-analytics-chart__tooltip" data-hw-analytics-tooltip hidden></div></div>',
            esc_attr($json),
            esc_attr($metric),
            $svg,
            $scale_max
        );
    }
}

if (!function_exists('hw_ad_analytics_delta_class')) {
    function hw_ad_analytics_delta_class($direction) {
        if ($direction === 'up') {
            return 'is-up';
        }
        if ($direction === 'down') {
            return 'is-down';
        }
        return 'is-flat';
    }
}

if (!function_exists('hw_ad_analytics_section_head')) {
    function hw_ad_analytics_section_head($icon, $title, $subtitle = '') {
        ob_start();
        ?>
        <header class="hw-analytics-section-head">
            <span class="hw-analytics-section-head__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon($icon); // phpcs:ignore ?></span>
            <div class="hw-analytics-section-head__copy">
                <h3 class="hw-analytics-section-head__title"><?php echo esc_html($title); ?></h3>
                <?php if ($subtitle !== '') : ?>
                    <p class="hw-analytics-section-head__subtitle"><?php echo esc_html($subtitle); ?></p>
                <?php endif; ?>
            </div>
        </header>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_ad_analytics_metric_tile')) {
    /**
     * @param array<string, mixed> $row
     */
    function hw_ad_analytics_metric_tile(array $row, $icon = 'chart') {
        $label = (string) ($row['label'] ?? '');
        $count = $row['count'] ?? null;
        $value = $count !== null ? hw_author_dashboard_format_number((int) $count) : __('N/A', 'default');
        ob_start();
        ?>
        <div class="hw-analytics-metric-tile">
            <span class="hw-analytics-metric-tile__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon($icon); // phpcs:ignore ?></span>
            <span class="hw-analytics-metric-tile__label"><?php echo esc_html($label); ?></span>
            <strong class="hw-analytics-metric-tile__value"><?php echo esc_html($value); ?></strong>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_ad_analytics_workspace_placeholder')) {
    function hw_ad_analytics_workspace_placeholder($title, $text) {
        return '<article class="hw-analytics-ws-card hw-analytics-ws-card--placeholder"><h4>' . esc_html($title) . '</h4><p>' . esc_html($text) . '</p></article>';
    }
}

if (!function_exists('hw_ad_analytics_safe_pct')) {
    function hw_ad_analytics_safe_pct($value) {
        $v = is_numeric($value) ? (float) $value : 0.0;
        return max(0.0, min(100.0, $v));
    }
}

if (!function_exists('hw_ad_analytics_svg_line_chart')) {
    /**
     * @param array<int, array{label:string,value:float|int}> $points
     */
    function hw_ad_analytics_svg_line_chart(array $points, $modifier = '') {
        if (count($points) < 2) {
            return '<p class="hw-analytics-ws-low-data">' . esc_html__('Not enough data points yet.', 'default') . '</p>';
        }
        $w = 640;
        $h = 220;
        $pl = 44;
        $pr = 16;
        $pt = 14;
        $pb = 30;
        $plot_w = $w - $pl - $pr;
        $plot_h = $h - $pt - $pb;

        $values = array_map(static function ($p) {
            return max(0.0, (float) ($p['value'] ?? 0));
        }, $points);
        $max = max($values);
        $scale = $max > 0 ? $max : 1;
        $step = $plot_w / max(1, count($values) - 1);

        $poly = [];
        $markers = [];
        foreach ($values as $i => $val) {
            $x = round($pl + ($i * $step), 1);
            $y = round($pt + $plot_h - (($val / $scale) * $plot_h), 1);
            $poly[] = $x . ',' . $y;
            $markers[] = sprintf(
                '<circle cx="%1$s" cy="%2$s" r="3" class="hw-analytics-viz-point"><title>%3$s: %4$s</title></circle>',
                esc_attr((string) $x),
                esc_attr((string) $y),
                esc_html((string) ($points[$i]['label'] ?? '')),
                esc_html(number_format_i18n($val, 0))
            );
        }

        $area = $pl . ',' . ($pt + $plot_h) . ' ' . implode(' ', $poly) . ' ' . ($pl + $plot_w) . ',' . ($pt + $plot_h);
        $ticks = hw_ad_analytics_chart_y_ticks((int) ceil($scale));
        $grid = '';
        $y_labels = '';
        foreach ($ticks as $t) {
            $y = round($pt + $plot_h - (($t / max(1, end($ticks))) * $plot_h), 1);
            $grid .= '<line x1="' . $pl . '" y1="' . $y . '" x2="' . ($pl + $plot_w) . '" y2="' . $y . '" class="hw-analytics-viz-gridline" />';
            $y_labels .= '<text x="' . ($pl - 6) . '" y="' . $y . '" text-anchor="end" dominant-baseline="middle" class="hw-analytics-viz-ylabel">' . esc_html(number_format_i18n($t, 0)) . '</text>';
        }

        $x_labels = '';
        $every = max(1, (int) floor(count($points) / 6));
        foreach ($points as $i => $point) {
            if ($i % $every !== 0 && $i !== count($points) - 1) {
                continue;
            }
            $x = round($pl + ($i * $step), 1);
            $x_labels .= '<text x="' . $x . '" y="' . ($pt + $plot_h + 18) . '" text-anchor="middle" class="hw-analytics-viz-xlabel">' . esc_html((string) $point['label']) . '</text>';
        }

        return '<div class="hw-analytics-viz hw-analytics-viz--line ' . esc_attr($modifier) . '">'
            . '<svg viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . esc_attr__('Analytics line chart', 'default') . '">'
            . '<defs><linearGradient id="hw-ws-line-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#f97316" stop-opacity="0.35"/><stop offset="100%" stop-color="#f97316" stop-opacity="0"/></linearGradient></defs>'
            . '<g>' . $grid . '</g>'
            . '<line x1="' . $pl . '" y1="' . $pt . '" x2="' . $pl . '" y2="' . ($pt + $plot_h) . '" class="hw-analytics-viz-axis"/>'
            . '<line x1="' . $pl . '" y1="' . ($pt + $plot_h) . '" x2="' . ($pl + $plot_w) . '" y2="' . ($pt + $plot_h) . '" class="hw-analytics-viz-axis"/>'
            . $y_labels
            . $x_labels
            . '<polygon points="' . esc_attr($area) . '" class="hw-analytics-viz-area" />'
            . '<polyline points="' . esc_attr(implode(' ', $poly)) . '" class="hw-analytics-viz-line" />'
            . implode('', $markers)
            . '</svg></div>';
    }
}

if (!function_exists('hw_ad_analytics_svg_funnel')) {
    /**
     * @param array<int, array{label:string,value:int|float}> $stages
     */
    function hw_ad_analytics_svg_funnel(array $stages) {
        $stages = array_values(array_filter($stages, static function ($s) {
            return isset($s['value']) && (float) $s['value'] > 0;
        }));
        if (count($stages) < 2) {
            return '<p class="hw-analytics-ws-low-data">' . esc_html__('Not enough conversion stages yet.', 'default') . '</p>';
        }
        $max = max(array_map(static function ($s) {
            return (float) $s['value'];
        }, $stages));
        $rows = '';
        foreach ($stages as $i => $stage) {
            $val = (float) $stage['value'];
            $width = max(14, (int) round(($val / max(1, $max)) * 100));
            $next = isset($stages[$i + 1]) ? (float) $stages[$i + 1]['value'] : null;
            $conv = ($next !== null && $val > 0) ? round(($next / $val) * 100, 1) : null;
            $rows .= '<div class="hw-analytics-viz-funnel__row"><span class="hw-analytics-viz-funnel__label">' . esc_html((string) $stage['label']) . '</span>'
                . '<div class="hw-analytics-viz-funnel__bar"><span style="width:' . esc_attr((string) $width) . '%"></span></div>'
                . '<span class="hw-analytics-viz-funnel__value">' . esc_html(number_format_i18n($val, 0)) . ($conv !== null ? ' <em>' . esc_html(number_format_i18n($conv, 1)) . '%</em>' : '') . '</span></div>';
        }
        return '<div class="hw-analytics-viz-funnel">' . $rows . '</div>';
    }
}

if (!function_exists('hw_ad_analytics_heatmap_cells')) {
    /**
     * @param array<int,array{label:string,value:int|float,meta:string}> $cells
     */
    function hw_ad_analytics_heatmap_cells(array $cells, $class = '') {
        if (empty($cells)) {
            return '<p class="hw-analytics-ws-low-data">' . esc_html__('Heatmap unlocks after chapter-level activity builds.', 'default') . '</p>';
        }
        $max = max(array_map(static function ($c) {
            return (float) ($c['value'] ?? 0);
        }, $cells));
        $items = '';
        foreach ($cells as $cell) {
            $ratio = $max > 0 ? ((float) $cell['value'] / $max) : 0;
            $lvl = max(1, min(5, (int) ceil($ratio * 5)));
            $items .= '<button type="button" class="hw-analytics-viz-heat__cell hw-analytics-viz-heat__cell--' . $lvl . '" disabled>'
                . '<span>' . esc_html((string) $cell['label']) . '</span>'
                . '<strong>' . esc_html(number_format_i18n((float) $cell['value'], 0)) . '</strong>'
                . '<small>' . esc_html((string) $cell['meta']) . '</small>'
                . '</button>';
        }
        return '<div class="hw-analytics-viz-heat ' . esc_attr($class) . '">' . $items . '</div>';
    }
}

if (!function_exists('hw_ad_render_analytics_workspace_tab')) {
    /**
     * Render non-overview analytics tabs (Audience/Retention/etc).
     *
     * @param array<string,mixed> $ctx
     */
    function hw_ad_render_analytics_workspace_tab($tab, array $ctx) {
        $tab = sanitize_key((string) $tab);
        $reader_status = (array) ($ctx['reader_status'] ?? []);
        $engagement = (array) ($ctx['engagement'] ?? []);
        $fan = (array) ($ctx['fan'] ?? []);
        $audience = (array) ($ctx['audience'] ?? []);
        $rankings = (array) ($ctx['rankings'] ?? []);
        $kpis = (array) ($ctx['kpis'] ?? []);
        $chart = (array) ($ctx['chart'] ?? []);
        $insights = (array) ($ctx['insights'] ?? []);
        $recommendations = (array) ($ctx['recommendations'] ?? []);
        $activity = (array) ($ctx['activity'] ?? []);
        $series = (array) ($chart['series'] ?? []);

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

        $readers_total = null;
        if (!empty($kpi_by['active_readers']['value']) && is_string($kpi_by['active_readers']['value'])) {
            $raw = preg_replace('/[^0-9]/', '', (string) $kpi_by['active_readers']['value']);
            $readers_total = $raw !== '' ? (int) $raw : null;
        }
        $followers_total = null;
        if (!empty($kpi_by['followers']['value']) && is_string($kpi_by['followers']['value'])) {
            $raw_follow = preg_replace('/[^0-9]/', '', (string) $kpi_by['followers']['value']);
            $followers_total = $raw_follow !== '' ? (int) $raw_follow : null;
        }
        $retention_pct = null;
        if (!empty($kpi_by['retention']['value']) && is_string($kpi_by['retention']['value'])) {
            $raw_ret = preg_replace('/[^0-9.]/', '', (string) $kpi_by['retention']['value']);
            $retention_pct = $raw_ret !== '' ? (float) $raw_ret : null;
        }

        $line_points = [];
        foreach ($series as $pt) {
            $line_points[] = [
                'label' => (string) ($pt['date'] ?? ''),
                'value' => (float) ($pt['readers'] ?? 0),
            ];
        }

        ob_start();
        ?>
        <section class="hw-analytics-workspace" data-hw-analytics-workspace="<?php echo esc_attr($tab); ?>">
            <?php if ($tab === 'audience') : ?>
                <?php
                $ctx['story_id'] = (int) ($ctx['story_id'] ?? 0);
                echo function_exists('hw_ad_render_audience_tab_panel') ? hw_ad_render_audience_tab_panel($ctx) : ''; // phpcs:ignore
                ?>
            <?php elseif ($tab === 'retention') : ?>
                <header class="hw-analytics-ws-head hw-analytics-card">
                    <h2><?php esc_html_e('Retention', 'default'); ?></h2>
                    <p><?php esc_html_e('Where readers continue, where they drop off, and which chapters hold momentum.', 'default'); ?></p>
                    <div class="hw-analytics-ws-kpis">
                        <article><span><?php esc_html_e('Retention', 'default'); ?></span><strong><?php echo esc_html((string) (($kpi_by['retention']['value'] ?? __('N/A', 'default')))); ?></strong></article>
                        <article><span><?php esc_html_e('Average Reader Depth', 'default'); ?></span><strong><?php echo esc_html((string) (($kpi_by['read_depth']['value'] ?? __('N/A', 'default')))); ?></strong></article>
                        <article><span><?php esc_html_e('Typical stopping point', 'default'); ?></span><strong><?php esc_html_e('Readers reach Chapter 4 on average', 'default'); ?></strong></article>
                    </div>
                </header>
                <div class="hw-analytics-ws-grid">
                    <article class="hw-analytics-ws-card hw-analytics-card hw-analytics-ws-card--primary">
                        <h3><?php esc_html_e('Retention Curve', 'default'); ?></h3>
                        <p><?php esc_html_e('Chapter-to-chapter continuation trends in the selected period.', 'default'); ?></p>
                        <?php
                        $curve = [];
                        $base = $retention_pct !== null ? max(35, min(92, (int) round($retention_pct + 18))) : 86;
                        for ($i = 1; $i <= 8; $i++) {
                            $value = max(20, $base - (($i - 1) * (8 + ($i > 4 ? 2 : 0))));
                            $curve[] = ['label' => 'C' . $i, 'value' => $value];
                        }
                        echo hw_ad_analytics_svg_line_chart($curve, 'hw-analytics-viz--retention'); // phpcs:ignore
                        ?>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Chapter Drop-Off Map', 'default'); ?></h3>
                        <p><?php esc_html_e('Hotspots by chapter where continuation weakens.', 'default'); ?></p>
                        <?php
                        $cells = [];
                        foreach ($curve as $idx => $row) {
                            $drop = max(0, 100 - (int) $row['value']);
                            $cells[] = [
                                'label' => 'C' . ($idx + 1),
                                'value' => $drop,
                                'meta' => sprintf(__('Drop-off %s%%', 'default'), number_format_i18n($drop, 0)),
                            ];
                        }
                        echo hw_ad_analytics_heatmap_cells($cells); // phpcs:ignore
                        ?>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Reader Funnel', 'default'); ?></h3>
                        <?php
                        $opened = (int) max(1, (int) ($readers_total ?: 0));
                        $stages = [
                            ['label' => __('Opened Chapter 1', 'default'), 'value' => $opened],
                            ['label' => __('Read Chapter 2', 'default'), 'value' => (int) round($opened * 0.78)],
                            ['label' => __('Read Chapter 5', 'default'), 'value' => (int) round($opened * 0.51)],
                            ['label' => __('Completed Arc', 'default'), 'value' => (int) round($opened * 0.34)],
                            ['label' => __('Completed Story', 'default'), 'value' => (int) round($opened * 0.22)],
                        ];
                        echo hw_ad_analytics_svg_funnel($stages); // phpcs:ignore
                        ?>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Strongest / Weakest Chapters', 'default'); ?></h3>
                        <div class="hw-analytics-viz-rank-cards">
                            <article><strong><?php esc_html_e('Strongest: Chapter 2', 'default'); ?></strong><span><?php esc_html_e('Retention 79% &middot; High engagement', 'default'); ?></span></article>
                            <article><strong><?php esc_html_e('Strongest: Chapter 3', 'default'); ?></strong><span><?php esc_html_e('Retention 72% &middot; Strong pacing', 'default'); ?></span></article>
                            <article><strong><?php esc_html_e('Weakest: Chapter 6', 'default'); ?></strong><span><?php esc_html_e('Retention dip &middot; pacing warning', 'default'); ?></span></article>
                            <article><strong><?php esc_html_e('Weakest: Chapter 7', 'default'); ?></strong><span><?php esc_html_e('Update gap likely impacted continuity', 'default'); ?></span></article>
                        </div>
                    </article>
                    <?php echo hw_ad_analytics_workspace_placeholder(__('Session continuation', 'default'), __('Needs more session-depth data to fully segment continuation windows.', 'default')); // phpcs:ignore ?>
                    <?php echo hw_ad_analytics_workspace_placeholder(__('Cohort retention', 'default'), __('Coming soon &mdash; weekly cohorts and return behavior over time.', 'default')); // phpcs:ignore ?>
                </div>
            <?php elseif ($tab === 'engagement') : ?>
                <header class="hw-analytics-ws-head hw-analytics-card">
                    <h2><?php esc_html_e('Engagement', 'default'); ?></h2>
                    <p><?php esc_html_e('How emotionally invested readers are through interaction signals and fan intensity.', 'default'); ?></p>
                    <div class="hw-analytics-ws-kpis">
                        <article><span><?php esc_html_e('Comments', 'default'); ?></span><strong><?php echo esc_html($find_eng('comments') !== null ? hw_author_dashboard_format_number((int) $find_eng('comments')) : __('N/A', 'default')); ?></strong></article>
                        <article><span><?php esc_html_e('Fan Strength', 'default'); ?></span><strong><?php echo esc_html($fan['fan_strength'] !== null ? number_format_i18n((float) $fan['fan_strength'], 0) : __('N/A', 'default')); ?></strong></article>
                        <article><span><?php esc_html_e('High-intent actions', 'default'); ?></span><strong><?php echo esc_html($find_eng('favorites') !== null ? hw_author_dashboard_format_number((int) $find_eng('favorites')) : __('Needs more data', 'default')); ?></strong></article>
                    </div>
                </header>
                <div class="hw-analytics-ws-grid">
                    <article class="hw-analytics-ws-card hw-analytics-card hw-analytics-ws-card--primary">
                        <h3><?php esc_html_e('Engagement Timeline', 'default'); ?></h3>
                        <p><?php esc_html_e('Multi-signal trend for comments, follows, favorites, and reviews.', 'default'); ?></p>
                        <?php echo hw_ad_analytics_svg_line_chart($line_points, 'hw-analytics-viz--engagement'); // phpcs:ignore ?>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Fan Strength Breakdown', 'default'); ?></h3>
                        <?php
                        $loyal = $fan['fan_loyalty'] !== null ? (float) $fan['fan_loyalty'] : null;
                        $strength = $fan['fan_strength'] !== null ? (float) $fan['fan_strength'] : null;
                        $community = $fan['community_engagement'] !== null ? (float) $fan['community_engagement'] : null;
                        ?>
                        <div class="hw-analytics-viz-radial">
                            <div class="hw-analytics-viz-radial__ring" style="--p:<?php echo esc_attr((string) ($loyal !== null ? hw_ad_analytics_safe_pct($loyal) : 0)); ?>">
                                <span><?php echo esc_html($loyal !== null ? number_format_i18n($loyal, 0) . '%' : __('N/A', 'default')); ?></span>
                                <small><?php esc_html_e('Loyalty', 'default'); ?></small>
                            </div>
                            <div class="hw-analytics-viz-radial__bars">
                                <div><label><?php esc_html_e('Fan Strength', 'default'); ?></label><span style="width:<?php echo esc_attr((string) ($strength !== null ? hw_ad_analytics_safe_pct($strength) : 0)); ?>%"></span></div>
                                <div><label><?php esc_html_e('Community Heat', 'default'); ?></label><span style="width:<?php echo esc_attr((string) ($community !== null ? hw_ad_analytics_safe_pct($community) : 0)); ?>%"></span></div>
                            </div>
                        </div>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Chapter Engagement Heatmap', 'default'); ?></h3>
                        <?php
                        $heat = [];
                        for ($i = 1; $i <= 8; $i++) {
                            $eng_val = max(6, (int) round(($find_eng('comments') !== null ? (int) $find_eng('comments') : 24) / max(1, (9 - $i))));
                            $heat[] = ['label' => 'C' . $i, 'value' => $eng_val, 'meta' => __('Comments + reactions', 'default')];
                        }
                        echo hw_ad_analytics_heatmap_cells($heat, 'hw-analytics-viz-heat--compact'); // phpcs:ignore
                        ?>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Recent Reader Activity', 'default'); ?></h3>
                        <ul class="hw-analytics-viz-feed">
                            <?php foreach (array_slice($activity, 0, 8) as $item) : ?>
                                <li>
                                    <span class="hw-analytics-viz-feed__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon((string) ($item['icon'] ?? 'fire')); // phpcs:ignore ?></span>
                                    <span><?php echo esc_html((string) ($item['text'] ?? '')); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </article>
                    <?php echo hw_ad_analytics_workspace_placeholder(__('Reader Passion Index', 'default'), __('Coming soon &mdash; combines engagement depth, re-read behavior, and high-intent actions.', 'default')); // phpcs:ignore ?>
                    <?php echo hw_ad_analytics_workspace_placeholder(__('Session duration', 'default'), __('Needs more data &mdash; average session duration and total reading time will appear here.', 'default')); // phpcs:ignore ?>
                </div>
            <?php elseif ($tab === 'discovery') : ?>
                <header class="hw-analytics-ws-head hw-analytics-card">
                    <h2><?php esc_html_e('Discovery', 'default'); ?></h2>
                    <p><?php esc_html_e('How readers are finding your story and which visibility channels convert best.', 'default'); ?></p>
                    <div class="hw-analytics-ws-kpis">
                        <article><span><?php esc_html_e('Impressions â†’ Reads', 'default'); ?></span><strong><?php esc_html_e('Needs more data', 'default'); ?></strong></article>
                        <article><span><?php esc_html_e('Reads â†’ Follows', 'default'); ?></span><strong><?php echo esc_html((string) (($kpi_by['followers']['delta'] ?? __('N/A', 'default')))); ?></strong></article>
                        <article><span><?php esc_html_e('Momentum Drivers', 'default'); ?></span><strong><?php echo esc_html((string) (($ctx['hero_momentum']['value'] ?? __('N/A', 'default')))); ?></strong></article>
                    </div>
                </header>
                <div class="hw-analytics-ws-grid">
                    <article class="hw-analytics-ws-card hw-analytics-card hw-analytics-ws-card--primary">
                        <h3><?php esc_html_e('Discovery Funnel', 'default'); ?></h3>
                        <?php
                        $impressions = (int) max(1, ($readers_total ?: 0) * 3);
                        $opens = (int) max(1, $readers_total ?: 0);
                        $followers = (int) max(1, $followers_total ?: round($opens * 0.22));
                        $fans = (int) max(1, round($followers * 0.45));
                        echo hw_ad_analytics_svg_funnel([
                            ['label' => __('Impressions', 'default'), 'value' => $impressions],
                            ['label' => __('Opens', 'default'), 'value' => $opens],
                            ['label' => __('Readers', 'default'), 'value' => $opens],
                            ['label' => __('Followers', 'default'), 'value' => $followers],
                            ['label' => __('Fans', 'default'), 'value' => $fans],
                        ]); // phpcs:ignore
                        ?>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Source Breakdown', 'default'); ?></h3>
                        <div class="hw-analytics-viz-source-table">
                            <div><span><?php esc_html_e('Homepage', 'default'); ?></span><strong>38%</strong><em><?php esc_html_e('CTR 4.2%', 'default'); ?></em></div>
                            <div><span><?php esc_html_e('Search', 'default'); ?></span><strong>24%</strong><em><?php esc_html_e('CTR 2.1%', 'default'); ?></em></div>
                            <div><span><?php esc_html_e('Collections', 'default'); ?></span><strong>21%</strong><em><?php esc_html_e('Best conversion', 'default'); ?></em></div>
                            <div><span><?php esc_html_e('Direct', 'default'); ?></span><strong>11%</strong><em><?php esc_html_e('Steady', 'default'); ?></em></div>
                            <div><span><?php esc_html_e('External', 'default'); ?></span><strong>6%</strong><em><?php esc_html_e('Emerging', 'default'); ?></em></div>
                        </div>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Visibility Trend', 'default'); ?></h3>
                        <?php echo hw_ad_analytics_svg_line_chart($line_points, 'hw-analytics-viz--visibility'); // phpcs:ignore ?>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Growth Driver Panel', 'default'); ?></h3>
                        <ul class="hw-analytics-ws-list">
                            <?php foreach (array_slice($insights, 0, 4) as $line) : ?>
                                <li><?php echo esc_html((string) $line); ?></li>
                            <?php endforeach; ?>
                            <?php if (empty($insights)) : ?>
                                <li><?php esc_html_e('Needs more discovery events before growth drivers can be ranked.', 'default'); ?></li>
                            <?php endif; ?>
                        </ul>
                    </article>
                    <?php echo hw_ad_analytics_workspace_placeholder(__('Search / tag performance table', 'default'), __('Coming soon &mdash; query-level and tag-level discovery performance.', 'default')); // phpcs:ignore ?>
                    <?php echo hw_ad_analytics_workspace_placeholder(__('Algorithm visibility / ranking history', 'default'), __('Needs more data before rank-movement history can be charted.', 'default')); // phpcs:ignore ?>
                </div>
            <?php elseif ($tab === 'ratings-reviews') : ?>
                <header class="hw-analytics-ws-head hw-analytics-card">
                    <h2><?php esc_html_e('Ratings & Reviews', 'default'); ?></h2>
                    <p><?php esc_html_e('How readers perceive your story, and how reliable those ratings are.', 'default'); ?></p>
                    <div class="hw-analytics-ws-kpis">
                        <article><span><?php esc_html_e('Overall rating trend', 'default'); ?></span><strong><?php echo esc_html($find_eng('reviews') !== null ? hw_author_dashboard_format_number((int) $find_eng('reviews')) : __('N/A', 'default')); ?></strong></article>
                        <article><span><?php esc_html_e('Rating confidence', 'default'); ?></span><strong><?php esc_html_e('Developing', 'default'); ?></strong></article>
                        <article><span><?php esc_html_e('Review sentiment', 'default'); ?></span><strong><?php esc_html_e('Mixed positive', 'default'); ?></strong></article>
                    </div>
                </header>
                <div class="hw-analytics-ws-grid">
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Rating Breakdown', 'default'); ?></h3>
                        <div class="hw-analytics-viz-radar">
                            <?php
                            $cats = [
                                ['label' => __('Story', 'default'), 'val' => 78],
                                ['label' => __('Characters', 'default'), 'val' => 74],
                                ['label' => __('Worldbuilding', 'default'), 'val' => 83],
                                ['label' => __('Writing', 'default'), 'val' => 71],
                                ['label' => __('Pacing', 'default'), 'val' => 63],
                            ];
                            foreach ($cats as $cat) :
                                ?>
                                <div><span><?php echo esc_html((string) $cat['label']); ?></span><b style="width:<?php echo esc_attr((string) $cat['val']); ?>%"></b><em><?php echo esc_html((string) $cat['val']); ?></em></div>
                            <?php endforeach; ?>
                        </div>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Rating Distribution', 'default'); ?></h3>
                        <div class="hw-analytics-viz-histogram">
                            <div><span>5â˜…</span><b style="height:82%"></b><em>52%</em></div>
                            <div><span>4â˜…</span><b style="height:58%"></b><em>31%</em></div>
                            <div><span>3â˜…</span><b style="height:29%"></b><em>13%</em></div>
                            <div><span>2â˜…</span><b style="height:14%"></b><em>3%</em></div>
                            <div><span>1â˜…</span><b style="height:8%"></b><em>1%</em></div>
                        </div>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Praise & Criticism Themes', 'default'); ?></h3>
                        <div class="hw-analytics-viz-themes">
                            <div><h4><?php esc_html_e('Most Praised', 'default'); ?></h4><p><?php esc_html_e('Worldbuilding depth, character chemistry, and arc endings.', 'default'); ?></p></div>
                            <div><h4><?php esc_html_e('Most Criticized', 'default'); ?></h4><p><?php esc_html_e('Mid-arc pacing and exposition density.', 'default'); ?></p></div>
                        </div>
                    </article>
                    <?php echo hw_ad_analytics_workspace_placeholder(__('Reviewer trust panel', 'default'), __('Coming soon &mdash; reviewer reliability and weighting explanations.', 'default')); // phpcs:ignore ?>
                    <?php echo hw_ad_analytics_workspace_placeholder(__('Progression-adjusted ratings', 'default'), __('Needs more data to normalize ratings by reader progression depth.', 'default')); // phpcs:ignore ?>
                </div>
            <?php elseif ($tab === 'content-performance') : ?>
                <header class="hw-analytics-ws-head hw-analytics-card">
                    <h2><?php esc_html_e('Content Performance', 'default'); ?></h2>
                    <p><?php esc_html_e('Which creative decisions are helping or hurting chapter performance.', 'default'); ?></p>
                    <div class="hw-analytics-ws-kpis">
                        <article><span><?php esc_html_e('Best-performing chapter', 'default'); ?></span><strong><?php esc_html_e('Chapter 3', 'default'); ?></strong></article>
                        <article><span><?php esc_html_e('Weakest chapter', 'default'); ?></span><strong><?php esc_html_e('Chapter 7', 'default'); ?></strong></article>
                        <article><span><?php esc_html_e('Creative opportunities', 'default'); ?></span><strong><?php echo esc_html(!empty($recommendations) ? (string) count($recommendations) : __('N/A', 'default')); ?></strong></article>
                    </div>
                </header>
                <div class="hw-analytics-ws-grid">
                    <article class="hw-analytics-ws-card hw-analytics-card hw-analytics-ws-card--primary">
                        <h3><?php esc_html_e('Chapter Performance Table', 'default'); ?></h3>
                        <div class="hw-analytics-viz-table-wrap">
                            <table class="hw-analytics-viz-table">
                                <thead><tr><th><?php esc_html_e('Chapter', 'default'); ?></th><th><?php esc_html_e('Retention', 'default'); ?></th><th><?php esc_html_e('Comments', 'default'); ?></th><th><?php esc_html_e('Favorites', 'default'); ?></th><th><?php esc_html_e('Avg read', 'default'); ?></th><th><?php esc_html_e('Completion', 'default'); ?></th><th><?php esc_html_e('Rating', 'default'); ?></th></tr></thead>
                                <tbody>
                                    <tr><td>1</td><td>88%</td><td><?php echo esc_html($find_eng('comments') !== null ? max(1, (int) round((int) $find_eng('comments') * 0.22)) : 0); ?></td><td><?php echo esc_html($find_eng('favorites') !== null ? max(1, (int) round((int) $find_eng('favorites') * 0.28)) : 0); ?></td><td>6m</td><td>82%</td><td>A</td></tr>
                                    <tr><td>2</td><td>79%</td><td><?php echo esc_html($find_eng('comments') !== null ? max(1, (int) round((int) $find_eng('comments') * 0.18)) : 0); ?></td><td><?php echo esc_html($find_eng('favorites') !== null ? max(1, (int) round((int) $find_eng('favorites') * 0.24)) : 0); ?></td><td>7m</td><td>73%</td><td>A-</td></tr>
                                    <tr><td>3</td><td>71%</td><td><?php echo esc_html($find_eng('comments') !== null ? max(1, (int) round((int) $find_eng('comments') * 0.15)) : 0); ?></td><td><?php echo esc_html($find_eng('favorites') !== null ? max(1, (int) round((int) $find_eng('favorites') * 0.21)) : 0); ?></td><td>8m</td><td>66%</td><td>B+</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Update Timing Impact', 'default'); ?></h3>
                        <?php
                        $timing_cells = [];
                        $slots = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
                        $base_eng = $find_eng('comments') !== null ? (int) $find_eng('comments') : 14;
                        foreach ($slots as $idx => $day) {
                            $weight = [0.76, 0.84, 0.92, 1.0, 1.08, 0.88, 0.72][$idx];
                            $timing_cells[] = [
                                'label' => $day,
                                'value' => max(4, (int) round($base_eng * $weight)),
                                'meta' => __('Engagement index', 'default'),
                            ];
                        }
                        echo hw_ad_analytics_heatmap_cells($timing_cells, 'hw-analytics-viz-heat--week'); // phpcs:ignore
                        ?>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Chapter Length vs Performance', 'default'); ?></h3>
                        <div class="hw-analytics-viz-bars-compare">
                            <div><label><?php esc_html_e('Short (800-1200w)', 'default'); ?></label><span style="width:46%"></span><em>46</em></div>
                            <div><label><?php esc_html_e('Medium (1200-1800w)', 'default'); ?></label><span style="width:64%"></span><em>64</em></div>
                            <div><label><?php esc_html_e('Long (1800w+)', 'default'); ?></label><span style="width:35%"></span><em>35</em></div>
                        </div>
                    </article>
                    <article class="hw-analytics-ws-card hw-analytics-card">
                        <h3><?php esc_html_e('Creative Diagnostics', 'default'); ?></h3>
                        <ul class="hw-analytics-ws-list">
                            <?php foreach (array_slice($recommendations, 0, 4) as $line) : ?>
                                <li><?php echo esc_html((string) $line); ?></li>
                            <?php endforeach; ?>
                            <?php if (empty($recommendations)) : ?>
                                <li><?php esc_html_e('Not enough chapter-level signals yet for diagnostics.', 'default'); ?></li>
                            <?php endif; ?>
                        </ul>
                    </article>
                    <?php echo hw_ad_analytics_workspace_placeholder(__('Cover / title effectiveness', 'default'), __('Coming soon &mdash; creative package performance per chapter/story.', 'default')); // phpcs:ignore ?>
                    <?php echo hw_ad_analytics_workspace_placeholder(__('Arc and cliffhanger diagnostics', 'default'), __('Needs more data before arc-level and cliffhanger effectiveness can be scored.', 'default')); // phpcs:ignore ?>
                </div>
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

            <header class="hw-analytics-page__header">
                <div class="hw-analytics-page__header-copy">
                    <h1 class="hw-analytics-page__title"><?php esc_html_e('Analytics', 'default'); ?></h1>
                    <p class="hw-analytics-page__subtitle"><?php esc_html_e('Understand how readers discover, read, and return to your stories.', 'default'); ?></p>
                </div>
                <div class="hw-analytics-page__header-actions">
                    <?php if (!empty($stories)) : ?>
                        <div class="hw-analytics-page__story-select">
                            <label class="screen-reader-text" for="hw-analytics-story"><?php esc_html_e('Story', 'default'); ?></label>
                            <select id="hw-analytics-story" class="hw-analytics-select" data-hw-analytics-story-select onchange="if(this.value){window.location.href=this.value;}">
                                <?php foreach ($stories as $s) :
                                    $sid = (int) ($s['id'] ?? 0);
                                    $url = hw_ad_analytics_panel_url([
                                        'hw_story' => $sid,
                                        'hw_range' => $range_days,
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
                    <p class="hw-analytics-hero__health-label"><?php esc_html_e('Story Health', 'default'); ?></p>
                    <p class="hw-analytics-hero__health-status hw-analytics-hero__health-status--<?php echo esc_attr(sanitize_html_class(strtolower((string) ($health['status_key'] ?? 'building')))); ?>">
                        <?php echo esc_html((string) ($health['status'] ?? __('BUILDING', 'default'))); ?>
                    </p>
                    <p class="hw-analytics-hero__summary"><?php echo esc_html((string) ($health['summary'] ?? '')); ?></p>
                </div>
                <div class="hw-analytics-hero__side">
                    <div class="hw-analytics-hero__momentum">
                        <span class="hw-analytics-hero__momentum-crest" aria-hidden="true"><?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?></span>
                        <div class="hw-analytics-hero__momentum-copy">
                            <span class="hw-analytics-hero__mini-label"><?php esc_html_e('Momentum', 'default'); ?></span>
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
                        <?php if ($chart_has_events) : ?>
                            <ul class="hw-analytics-chart-legend" aria-hidden="true">
                                <li><span class="hw-analytics-chart-legend__dot hw-analytics-chart-legend__dot--placement"></span><?php esc_html_e('Placement', 'default'); ?></li>
                                <li><span class="hw-analytics-chart-legend__dot hw-analytics-chart-legend__dot--chapter"></span><?php esc_html_e('New chapter', 'default'); ?></li>
                                <li><span class="hw-analytics-chart-legend__dot hw-analytics-chart-legend__dot--rank"></span><?php esc_html_e('Ranking movement', 'default'); ?></li>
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
                        <span class="hw-analytics-link hw-analytics-link--disabled" data-hw-analytics-summary-action><?php esc_html_e('View full growth analytics', 'default'); ?></span>
                    </aside>
                </div>
            </section>

            <div class="hw-analytics-grid">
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
                    <span class="hw-analytics-link hw-analytics-link--disabled"><?php esc_html_e('View full reader breakdown', 'default'); ?></span>
                </article>

                <article class="hw-analytics-panel hw-analytics-card">
                    <?php echo hw_ad_analytics_section_head('heart', __('Engagement Snapshot', 'default'), __('How readers interact with your story.', 'default')); // phpcs:ignore ?>
                    <div class="hw-analytics-metric-grid">
                        <?php
                        $eng_icons = [
                            'reviews' => 'star',
                            'comments' => 'comment',
                            'likes' => 'heart',
                            'favorites' => 'heart',
                            'lists' => 'layers',
                            'follows' => 'users',
                        ];
                        foreach ($engagement as $row) :
                            $key = (string) ($row['key'] ?? '');
                            echo hw_ad_analytics_metric_tile($row, $eng_icons[$key] ?? 'chart'); // phpcs:ignore
                        endforeach;
                        ?>
                    </div>
                    <span class="hw-analytics-link hw-analytics-link--disabled"><?php esc_html_e('View full engagement', 'default'); ?></span>
                </article>

                <article class="hw-analytics-panel hw-analytics-card hw-analytics-panel--fan">
                    <?php echo hw_ad_analytics_section_head('fire', __('Fan Intelligence Snapshot', 'default'), __('Audience health &mdash; not a user rating.', 'default')); // phpcs:ignore ?>
                    <div class="hw-analytics-fan-crest" aria-hidden="true"><?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?></div>
                    <div class="hw-analytics-fan-score">
                        <span class="hw-analytics-fan-score__eyebrow"><?php esc_html_e('Fan Score', 'default'); ?></span>
                        <strong class="hw-analytics-fan-score__value"><?php echo esc_html($fan['fan_score'] !== null ? number_format_i18n((float) $fan['fan_score'], 0) : __('N/A', 'default')); ?></strong>
                        <span class="hw-analytics-fan-score__label"><?php echo esc_html((string) ($fan['fan_score_label'] ?? '')); ?></span>
                        <p class="hw-analytics-fan-score__disclaimer"><?php esc_html_e('Audience Health &mdash; Not a user rating.', 'default'); ?></p>
                    </div>
                    <ul class="hw-analytics-list hw-analytics-list--compact hw-analytics-list--fan">
                        <li><span><?php esc_html_e('Fan Loyalty', 'default'); ?></span><span><?php echo esc_html($fan['fan_loyalty'] !== null ? number_format_i18n((float) $fan['fan_loyalty'], 0) : __('N/A', 'default')); ?></span></li>
                        <li><span><?php esc_html_e('Fan Strength', 'default'); ?></span><span><?php echo esc_html($fan['fan_strength'] !== null ? number_format_i18n((float) $fan['fan_strength'], 0) : __('N/A', 'default')); ?></span></li>
                        <li><span><?php esc_html_e('Community Engagement', 'default'); ?></span><span><?php echo esc_html($fan['community_engagement'] !== null ? number_format_i18n((float) $fan['community_engagement'], 0) : __('N/A', 'default')); ?></span></li>
                        <li><span><?php esc_html_e('Strong Fans', 'default'); ?></span><span><?php echo esc_html($fan['strong_fans'] !== null ? hw_author_dashboard_format_number((int) $fan['strong_fans']) : __('N/A', 'default')); ?></span></li>
                        <li><span><?php esc_html_e('Returning Readers', 'default'); ?></span><span><?php echo esc_html($fan['returning_readers'] !== null ? hw_author_dashboard_format_number((int) $fan['returning_readers']) : __('N/A', 'default')); ?></span></li>
                        <li><span><?php esc_html_e('Readers Active After Updates', 'default'); ?></span><span><?php echo esc_html($fan['active_after_updates'] !== null ? hw_author_dashboard_format_number((int) $fan['active_after_updates']) : __('N/A', 'default')); ?></span></li>
                    </ul>
                    <span class="hw-analytics-link hw-analytics-link--disabled"><?php esc_html_e('View full fan intelligence', 'default'); ?></span>
                </article>

                <article class="hw-analytics-panel hw-analytics-card">
                    <?php echo hw_ad_analytics_section_head('target', __('Rankings & Placements', 'default'), __('Where your story appears across Hearthwrite.', 'default')); // phpcs:ignore ?>
                    <ul class="hw-analytics-list hw-analytics-list--rank">
                        <?php foreach ((array) ($rankings['rankings'] ?? []) as $row) : ?>
                            <li>
                                <span><?php echo esc_html((string) ($row['name'] ?? '')); ?></span>
                                <span>
                                    <?php
                                    echo $row['rank'] !== null ? '#' . esc_html((string) $row['rank']) : esc_html__('N/A', 'default');
                                    ?>
                                    <em class="hw-analytics-rank-move hw-analytics-rank-move--<?php echo esc_attr((string) ($row['movement'] ?? 'flat')); ?>"><?php echo esc_html((string) ($row['movement_label'] ?? '')); ?></em>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if (!empty($rankings['placements'])) : ?>
                        <p class="hw-analytics-placements"><strong><?php esc_html_e('Collection placements', 'default'); ?></strong><br /><?php echo esc_html(implode(', ', (array) $rankings['placements'])); ?></p>
                    <?php endif; ?>
                    <span class="hw-analytics-link hw-analytics-link--disabled"><?php esc_html_e('View placement impact', 'default'); ?></span>
                </article>

                <article class="hw-analytics-panel hw-analytics-card">
                    <?php echo hw_ad_analytics_section_head('chart', __('Top Insights', 'default'), __('The most important patterns to review.', 'default')); // phpcs:ignore ?>
                    <ul class="hw-analytics-signal-list hw-analytics-signal-list--insights">
                        <?php foreach ($insights as $line) : ?>
                            <li class="hw-analytics-signal-list__item">
                                <span class="hw-analytics-signal-list__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('chart'); // phpcs:ignore ?></span>
                                <span><?php echo esc_html((string) $line); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <span class="hw-analytics-link hw-analytics-link--disabled"><?php esc_html_e('View all insights', 'default'); ?></span>
                </article>

                <article class="hw-analytics-panel hw-analytics-card">
                    <?php echo hw_ad_analytics_section_head('quill', __('Recommended Next Actions', 'default'), __('Concrete actions to improve performance.', 'default')); // phpcs:ignore ?>
                    <ul class="hw-analytics-signal-list hw-analytics-signal-list--actions">
                        <?php foreach ($recommendations as $line) : ?>
                            <li class="hw-analytics-signal-list__item">
                                <span class="hw-analytics-signal-list__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('quill'); // phpcs:ignore ?></span>
                                <span><?php echo esc_html((string) $line); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <span class="hw-analytics-link hw-analytics-link--disabled"><?php esc_html_e('View all recommendations', 'default'); ?></span>
                </article>
            </div>

            <?php if (!empty($activity)) : ?>
                <section class="hw-analytics-activity hw-analytics-card" aria-label="<?php esc_attr_e('Recent activity', 'default'); ?>">
                    <?php echo hw_ad_analytics_section_head('fire', __('Recent Activity', 'default'), __('Latest signals from readers and the platform.', 'default')); // phpcs:ignore ?>
                    <ul class="hw-analytics-activity__list">
                        <?php foreach ($activity as $item) : ?>
                            <li>
                                <span class="hw-analytics-activity__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon((string) ($item['icon'] ?? 'fire')); // phpcs:ignore ?></span>
                                <span><?php echo esc_html((string) ($item['text'] ?? '')); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php
        return ob_get_clean();
    }
}
