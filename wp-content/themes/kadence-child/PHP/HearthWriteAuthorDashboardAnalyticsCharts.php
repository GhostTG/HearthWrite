<?php
/**
 * Author Dashboard - analytics chart and table primitives.
 *
 * Split out of HearthWriteAuthorDashboardAnalyticsRender.php. Everything here
 * turns numbers into a markup fragment or a row array and holds no page state;
 * the panels that assemble them stay in the render module.
 *
 * @see docs/module-split-plan-phase2.md
 * @see docs/author-dashboard.md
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
                '<line x1="%1$d" y1="%2$s" x2="%3$d" y2="%2$s" stroke="rgba(217, 168, 91,0.12)"/>',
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
                '<text class="hw-analytics-chart__y-label" x="%1$d" y="%2$s" text-anchor="end" dominant-baseline="middle" fill="#211b16" font-size="11" font-family="system-ui,sans-serif">%3$s</text>',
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
                '<text class="hw-analytics-chart__x-label" x="%1$s" y="%2$d" text-anchor="middle" fill="#211b16" font-size="11" font-family="system-ui,sans-serif">%3$s</text>',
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
            $colors = [
                'chapter' => '#8d3f28',
                'campaign' => '#6b5344',
                'rank' => '#b85c3a',
                'placement' => '#d9a85b',
            ];
            $color = $colors[$type] ?? '#b85c3a';
            $markers .= sprintf(
                '<circle class="hw-analytics-chart__event" data-hw-analytics-event="%4$d" cx="%1$s" cy="%2$s" r="5" fill="%3$s" stroke="#fffaf4" stroke-width="2"/>',
                esc_attr((string) $coords[$i][0]),
                esc_attr((string) $coords[$i][1]),
                esc_attr($color),
                (int) $i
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
            '<svg class="hw-analytics-chart__svg" viewBox="0 0 %1$d %2$d" preserveAspectRatio="xMidYMid meet" role="img" aria-label="%3$s"><defs><linearGradient id="hw-analytics-grad" x1="0" y1="0" x2="0" y2="1"><stop offset="0%%" stop-color="#d9a85b" stop-opacity="0.32"/><stop offset="100%%" stop-color="#d9a85b" stop-opacity="0"/></linearGradient></defs><g class="hw-analytics-chart__grid">%4$s</g>%9$s%10$s<g class="hw-analytics-chart__axes-labels" data-hw-analytics-y-labels>%11$s%12$s</g><polygon class="hw-analytics-chart__area" points="%5$s" fill="url(#hw-analytics-grad)"/><polyline class="hw-analytics-chart__line" points="%6$s" fill="none" stroke="#d9a85b" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" data-hw-analytics-line/>%7$s%8$s</svg>',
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
    function hw_ad_analytics_section_head($icon, $title, $subtitle = '', $title_html = false) {
        ob_start();
        ?>
        <header class="hw-analytics-section-head">
            <span class="hw-analytics-section-head__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon($icon); // phpcs:ignore ?></span>
            <div class="hw-analytics-section-head__copy">
                <h3 class="hw-analytics-section-head__title">
                    <?php
                    if ($title_html) {
                        echo wp_kses(
                            (string) $title,
                            [
                                'a' => [
                                    'class' => true,
                                    'href' => true,
                                    'data-hw-almanac-term' => true,
                                    'data-blurb' => true,
                                    'title' => true,
                                ],
                            ]
                        );
                    } else {
                        echo esc_html((string) $title);
                    }
                    ?>
                </h3>
                <?php if ($subtitle !== '') : ?>
                    <p class="hw-analytics-section-head__subtitle"><?php echo esc_html($subtitle); ?></p>
                <?php endif; ?>
            </div>
        </header>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_ad_analytics_rankings_public_url')) {
    /**
     * Public rankings board URL, optionally switched to a category.
     */
    function hw_ad_analytics_rankings_public_url($category = '') {
        if (function_exists('hw_home_rankings_url')) {
            return hw_home_rankings_url(sanitize_key((string) $category));
        }
        return function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('collections', '/collections/')
            : home_url('/collections/');
    }
}

if (!function_exists('hw_ad_analytics_score_almanac_key')) {
    /**
     * Map L2 score id → Almanac term key (empty if none).
     */
    function hw_ad_analytics_score_almanac_key($score_id) {
        $map = [
            'momentum' => 'momentum',
            'popular' => 'popular',
            'consistency' => 'consistency',
            'hidden_gem' => 'hidden-gem',
            'bingeable' => 'bingeable',
        ];
        $score_id = sanitize_key((string) $score_id);
        return $map[$score_id] ?? '';
    }
}

if (!function_exists('hw_ad_analytics_render_visibility_card')) {
    /**
     * Overview “visibility pulse”: shelf chips + L2 bars + public rankings link.
     *
     * @param array<string,mixed> $rankings From hw_ad_analytics_rankings_snapshot().
     */
    function hw_ad_analytics_render_visibility_card(array $rankings, $story_id = 0) {
        $placements = (array) ($rankings['placements'] ?? []);
        $scores = (array) ($rankings['scores'] ?? []);
        $highlight = sanitize_key((string) ($rankings['highlight_id'] ?? 'momentum'));
        if ($highlight === '') {
            $highlight = 'momentum';
        }
        $public_url = hw_ad_analytics_rankings_public_url($highlight);
        $almanac_url = function_exists('hw_almanac_topic_url')
            ? hw_almanac_topic_url('discovery-and-shelves')
            : '';

        // Normalize legacy string placements.
        $chips = [];
        foreach ($placements as $p) {
            if (is_string($p) && $p !== '') {
                $chips[] = [
                    'id' => sanitize_title($p),
                    'label' => $p,
                    'rank_cat' => '',
                    'position' => null,
                    'of' => null,
                ];
                continue;
            }
            if (!is_array($p) || empty($p['label'])) {
                continue;
            }
            $chips[] = [
                'id' => (string) ($p['id'] ?? ''),
                'label' => (string) $p['label'],
                'rank_cat' => (string) ($p['rank_cat'] ?? ''),
                'position' => isset($p['position']) ? (int) $p['position'] : null,
                'of' => isset($p['of']) ? (int) $p['of'] : null,
            ];
        }

        ob_start();
        ?>
        <article class="hw-analytics-panel hw-analytics-card hw-analytics-panel--visibility">
            <?php echo hw_ad_analytics_section_head('target', __('Visibility', 'default'), __('Where this story appears — and how strong its discovery scores are.', 'default')); // phpcs:ignore ?>

            <?php if (!empty($chips)) : ?>
                <p class="hw-analytics-visibility__eyebrow"><?php esc_html_e('On shelves now', 'default'); ?></p>
                <ul class="hw-analytics-visibility__chips">
                    <?php foreach ($chips as $chip) :
                        $cat = sanitize_key((string) ($chip['rank_cat'] ?? ''));
                        $href = $cat !== '' ? hw_ad_analytics_rankings_public_url($cat) : $public_url;
                        $pos = $chip['position'];
                        $of = $chip['of'];
                        $title = (string) $chip['label'];
                        if ($pos !== null && $of !== null && $of > 0) {
                            $title = sprintf(
                                /* translators: 1: shelf name, 2: position, 3: shelf size */
                                __('%1$s — #%2$d of %3$d on this shelf snapshot', 'default'),
                                (string) $chip['label'],
                                (int) $pos,
                                (int) $of
                            );
                        }
                        ?>
                        <li>
                            <a class="hw-analytics-visibility__chip" href="<?php echo esc_url($href); ?>" title="<?php echo esc_attr($title); ?>">
                                <span class="hw-analytics-visibility__chip-label"><?php echo esc_html((string) $chip['label']); ?></span>
                                <?php if ($pos !== null) : ?>
                                    <span class="hw-analytics-visibility__chip-pos">#<?php echo esc_html((string) (int) $pos); ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else : ?>
                <p class="hw-analytics-ws-low-data"><?php esc_html_e('Not currently featured on a public shelf.', 'default'); ?></p>
            <?php endif; ?>

            <?php if (!empty($scores)) : ?>
                <p class="hw-analytics-visibility__eyebrow"><?php esc_html_e('Discovery scores', 'default'); ?></p>
                <ul class="hw-analytics-visibility__scores">
                    <?php foreach ($scores as $score_row) :
                        $sid = sanitize_key((string) ($score_row['id'] ?? ''));
                        $name = (string) ($score_row['name'] ?? '');
                        $val = (float) ($score_row['value'] ?? 0);
                        $pct = max(0, min(100, (int) round($val)));
                        $on_shelf = !empty($score_row['on_shelf']);
                        $term_key = hw_ad_analytics_score_almanac_key($sid);
                        $label_html = ($term_key !== '' && function_exists('hw_almanac_term'))
                            ? hw_almanac_term($term_key, $name)
                            : esc_html($name);
                        ?>
                        <li class="hw-analytics-visibility__score<?php echo $on_shelf ? ' is-on-shelf' : ''; ?><?php echo $sid === $highlight ? ' is-highlight' : ''; ?>">
                            <div class="hw-analytics-visibility__score-meta">
                                <span class="hw-analytics-visibility__score-name"><?php echo $label_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <span class="hw-analytics-visibility__score-val"><?php echo esc_html(number_format_i18n($val, 0)); ?></span>
                            </div>
                            <div class="hw-analytics-visibility__bar" aria-hidden="true">
                                <span style="width:<?php echo esc_attr((string) $pct); ?>%"></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <div class="hw-analytics-visibility__actions">
                <a class="hw-analytics-link" href="<?php echo esc_url($public_url); ?>"><?php esc_html_e('View public rankings', 'default'); ?></a>
                <?php if ($almanac_url !== '') : ?>
                    <a class="hw-analytics-link" href="<?php echo esc_url($almanac_url); ?>"><?php esc_html_e('How shelves work', 'default'); ?></a>
                <?php endif; ?>
            </div>
        </article>
        <?php
        unset($story_id);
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
            . '<defs><linearGradient id="hw-ws-line-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#d9a85b" stop-opacity="0.35"/><stop offset="100%" stop-color="#d9a85b" stop-opacity="0"/></linearGradient></defs>'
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

if (!function_exists('hw_ad_analytics_rating_star_buckets')) {
    /**
     * Bucket overall interaction ratings into 1–5 stars for histogram.
     *
     * @return array{buckets:array<int,int>,total:int}|null
     */
    function hw_ad_analytics_rating_star_buckets($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }
        // Was every story_interaction post for the story, without filtering to
        // reviews, so any type that happened to carry a rating landed in the
        // histogram. Reviews are the only thing that has an overall rating.
        $ids = hw_review_all_handles($story_id);
        if (empty($ids)) {
            return null;
        }
        $buckets = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        $total = 0;
        foreach ($ids as $iid) {
            $v = (float) hw_review_field((int) $iid, 'interaction_rating_overall');
            if ($v <= 0) {
                continue;
            }
            $star = (int) max(1, min(5, (int) round($v)));
            $buckets[$star]++;
            $total++;
        }
        if ($total <= 0) {
            return null;
        }
        return ['buckets' => $buckets, 'total' => $total];
    }
}

if (!function_exists('hw_ad_analytics_chapter_performance_rows')) {
    /**
     * Real chapter rows for content performance (likes / opens / completions).
     *
     * @return array<int, array<string, mixed>>
     */
    function hw_ad_analytics_chapter_performance_rows($story_id, $limit = 12) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return [];
        }
        $limit = max(1, min(40, (int) $limit));
        $chapters = get_posts([
            'post_type' => 'chapter',
            'post_status' => ['publish', 'future', 'draft'],
            'posts_per_page' => $limit,
            'meta_key' => 'chapter_number',
            'orderby' => 'meta_value_num',
            'order' => 'ASC',
            'meta_query' => [
                [
                    'key' => 'story',
                    'value' => $story_id,
                    'compare' => '=',
                    'type' => 'NUMERIC',
                ],
            ],
            'no_found_rows' => true,
        ]);
        $rows = [];
        foreach ($chapters as $ch) {
            $cid = (int) $ch->ID;
            $num = (int) get_post_meta($cid, 'chapter_number', true);
            if ($num <= 0) {
                $num = (int) $ch->menu_order;
            }
            $likes = (int) get_post_meta($cid, 'hw_chapter_like_count', true);
            $opens = (int) get_post_meta($cid, 'hw_chapter_open_count', true);
            $completions = (int) get_post_meta($cid, 'hw_chapter_completion_count', true);
            $comment_count = (int) get_comments_number($cid);
            $seconds = (int) get_post_meta($cid, 'hw_total_time_spent_seconds', true);
            $avg_read = null;
            if ($opens > 0 && $seconds > 0) {
                $avg_read = (int) round($seconds / $opens / 60);
            }
            $completion_pct = null;
            if ($opens > 0 && $completions >= 0) {
                $completion_pct = (int) round(min(100, ($completions / max(1, $opens)) * 100));
            }
            $rows[] = [
                'id' => $cid,
                'number' => $num > 0 ? $num : count($rows) + 1,
                'title' => get_the_title($cid),
                'likes' => $likes,
                'opens' => $opens > 0 ? $opens : null,
                'comments' => $comment_count,
                'avg_read_min' => $avg_read,
                'completion_pct' => $completion_pct,
                'score' => ($likes * 3) + $comment_count + (int) round(($completions > 0 ? $completions : 0) * 0.5),
            ];
        }
        return $rows;
    }
}

if (!function_exists('hw_ad_analytics_chapter_dropoff_rows')) {
    /**
     * Rank chapters by continuation weakness (higher drop = weaker).
     *
     * @return list<array{id:int,number:int,title:string,opens:int,completions:int,drop_pct:float,score:float}>
     */
    function hw_ad_analytics_chapter_dropoff_rows($story_id, $limit = 12) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return [];
        }
        $perf = function_exists('hw_ad_analytics_chapter_performance_rows')
            ? hw_ad_analytics_chapter_performance_rows($story_id, max(12, (int) $limit))
            : [];
        $rows = [];
        foreach ($perf as $row) {
            $opens = (int) ($row['opens'] ?? 0);
            if ($opens < 3) {
                continue;
            }
            $completion_pct = $row['completion_pct'];
            if ($completion_pct === null) {
                continue;
            }
            $drop = max(0.0, 100.0 - (float) $completion_pct);
            $rows[] = [
                'id' => (int) $row['id'],
                'number' => (int) $row['number'],
                'title' => (string) $row['title'],
                'opens' => $opens,
                'completions' => (int) round($opens * ((float) $completion_pct / 100.0)),
                'drop_pct' => round($drop, 1),
                'score' => $drop,
            ];
        }
        usort($rows, static function ($a, $b) {
            return ($b['score'] <=> $a['score']);
        });
        return array_slice($rows, 0, max(1, min(40, (int) $limit)));
    }
}

if (!function_exists('hw_ad_analytics_chapter_ledger_rows')) {
    /**
     * Full ordered chapter ledger for Studio Analytics (lifetime chapter meta).
     *
     * @return list<array<string,mixed>>
     */
    function hw_ad_analytics_chapter_ledger_rows($story_id, $max = 200) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return [];
        }
        $max = max(1, min(250, (int) $max));
        $min_sample = (int) apply_filters('hw_ad_analytics_chapter_ledger_min_opens', 3, $story_id);

        $chapters = get_posts([
            'post_type' => 'chapter',
            'post_status' => ['publish'],
            'posts_per_page' => $max,
            'meta_key' => 'chapter_number',
            'orderby' => 'meta_value_num',
            'order' => 'ASC',
            'meta_query' => [
                [
                    'key' => 'story',
                    'value' => $story_id,
                    'compare' => '=',
                    'type' => 'NUMERIC',
                ],
            ],
            'no_found_rows' => true,
        ]);

        $raw = [];
        foreach ($chapters as $idx => $ch) {
            $cid = (int) $ch->ID;
            $num = (int) get_post_meta($cid, 'chapter_number', true);
            if ($num <= 0) {
                $num = (int) $ch->menu_order;
            }
            if ($num <= 0) {
                $num = $idx + 1;
            }
            $likes = (int) get_post_meta($cid, 'hw_chapter_like_count', true);
            $opens = (int) get_post_meta($cid, 'hw_chapter_open_count', true);
            $completions = (int) get_post_meta($cid, 'hw_chapter_completion_count', true);
            $comments = (int) get_comments_number($cid);
            $seconds = (int) get_post_meta($cid, 'hw_total_time_spent_seconds', true);
            $avg_read = null;
            if ($opens >= $min_sample && $seconds > 0) {
                $avg_read = (int) round($seconds / $opens / 60);
            }
            $completion_pct = null;
            $drop_pct = null;
            if ($opens >= $min_sample) {
                $completion_pct = round(min(100.0, ($completions / max(1, $opens)) * 100), 1);
                $drop_pct = round(max(0.0, 100.0 - $completion_pct), 1);
            }
            $raw[] = [
                'id' => $cid,
                'number' => $num,
                'title' => get_the_title($cid),
                'status' => get_post_status($cid),
                'permalink' => get_permalink($cid),
                'edit_url' => get_edit_post_link($cid, 'raw') ?: '',
                'likes' => $likes,
                'opens' => $opens > 0 ? $opens : null,
                'completions' => $completions > 0 ? $completions : null,
                'comments' => $comments,
                'avg_read_min' => $avg_read,
                'completion_pct' => $completion_pct,
                'drop_pct' => $drop_pct,
                'continue_pct' => null,
                'flag' => '',
                'low_sample' => $opens < $min_sample,
            ];
        }

        $count = count($raw);
        for ($i = 0; $i < $count; $i++) {
            $opens = (int) ($raw[$i]['opens'] ?? 0);
            $next_opens = ($i + 1 < $count) ? (int) ($raw[$i + 1]['opens'] ?? 0) : 0;
            if ($opens >= $min_sample && $i + 1 < $count) {
                $raw[$i]['continue_pct'] = round(min(100.0, ($next_opens / max(1, $opens)) * 100), 1);
            }
            if (!$raw[$i]['low_sample'] && $raw[$i]['drop_pct'] !== null) {
                if ((float) $raw[$i]['drop_pct'] >= 25.0 && $opens >= 5) {
                    $raw[$i]['flag'] = 'hot_drop';
                } elseif ($raw[$i]['completion_pct'] !== null && (float) $raw[$i]['completion_pct'] >= 85.0 && $opens >= 5) {
                    $raw[$i]['flag'] = 'strong_hold';
                }
            }
        }

        return $raw;
    }
}

if (!function_exists('hw_ad_analytics_session_snapshot')) {
    /**
     * @return array{avg_seconds:float|null,avg_chapters:float|null,total_sessions:int|null}
     */
    function hw_ad_analytics_session_snapshot($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return ['avg_seconds' => null, 'avg_chapters' => null, 'total_sessions' => null];
        }
        $avg_seconds = metadata_exists('post', $story_id, 'hw_avg_session_seconds')
            ? (float) get_post_meta($story_id, 'hw_avg_session_seconds', true) : null;
        $avg_chapters = metadata_exists('post', $story_id, 'hw_avg_chapters_per_session')
            ? (float) get_post_meta($story_id, 'hw_avg_chapters_per_session', true) : null;
        $total = metadata_exists('post', $story_id, 'hw_total_sessions')
            ? (int) get_post_meta($story_id, 'hw_total_sessions', true) : null;
        if ($avg_seconds !== null && $avg_seconds <= 0) {
            $avg_seconds = null;
        }
        if ($avg_chapters !== null && $avg_chapters <= 0) {
            $avg_chapters = null;
        }
        if ($total !== null && $total <= 0) {
            $total = null;
        }
        return [
            'avg_seconds' => $avg_seconds,
            'avg_chapters' => $avg_chapters,
            'total_sessions' => $total,
        ];
    }
}

if (!function_exists('hw_ad_analytics_update_timing_snapshot')) {
    /**
     * Weekday vs weekend session depth for one story.
     *
     * @return array{weekday_avg_min:float|null,weekend_avg_min:float|null,stronger:string|null}
     */
    function hw_ad_analytics_update_timing_snapshot($story_id) {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_tracking_table')) {
            return ['weekday_avg_min' => null, 'weekend_avg_min' => null, 'stronger' => null];
        }
        $table = hw_tracking_table('hw_tracking_sessions');
        if ($table === '' || (function_exists('hw_tracking_table_exists') && !hw_tracking_table_exists('hw_tracking_sessions'))) {
            return ['weekday_avg_min' => null, 'weekend_avg_min' => null, 'stronger' => null];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT CASE WHEN DAYOFWEEK(last_activity_at) IN (1,7) THEN 'weekend' ELSE 'weekday' END AS bucket,
                    AVG(seconds_spent) AS avg_sec, COUNT(*) AS n
             FROM %i
             WHERE story_id = %d AND seconds_spent > 0
             GROUP BY bucket",
            $table,
            $story_id
        ), ARRAY_A);
        $weekday = null;
        $weekend = null;
        foreach ((array) $rows as $row) {
            $n = (int) ($row['n'] ?? 0);
            if ($n < 5) {
                continue;
            }
            $mins = ((float) ($row['avg_sec'] ?? 0)) / 60.0;
            if (($row['bucket'] ?? '') === 'weekend') {
                $weekend = round($mins, 1);
            } else {
                $weekday = round($mins, 1);
            }
        }
        $stronger = null;
        if ($weekday !== null && $weekend !== null) {
            $stronger = $weekend > $weekday * 1.08 ? 'weekend' : ($weekday > $weekend * 1.08 ? 'weekday' : 'even');
        }
        return [
            'weekday_avg_min' => $weekday,
            'weekend_avg_min' => $weekend,
            'stronger' => $stronger,
        ];
    }
}

if (!function_exists('hw_ad_analytics_length_bands')) {
    /**
     * Chapter word-count bands vs completion when sample allows.
     *
     * @return list<array{label:string,chapters:int,avg_completion:float|null}>
     */
    function hw_ad_analytics_length_bands($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return [];
        }
        $chapters = get_posts([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'posts_per_page' => 40,
            'meta_query' => [['key' => 'story', 'value' => $story_id, 'compare' => '=', 'type' => 'NUMERIC']],
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        $bands = [
            'short' => ['label' => __('Short (<1.5k)', 'default'), 'min' => 0, 'max' => 1499, 'comp' => [], 'n' => 0],
            'medium' => ['label' => __('Medium (1.5–3k)', 'default'), 'min' => 1500, 'max' => 2999, 'comp' => [], 'n' => 0],
            'long' => ['label' => __('Long (3k+)', 'default'), 'min' => 3000, 'max' => 999999, 'comp' => [], 'n' => 0],
        ];
        foreach ($chapters as $cid) {
            $cid = (int) $cid;
            $words = (int) get_post_meta($cid, 'hw_chapter_word_count', true);
            if ($words <= 0) {
                $content = (string) get_post_field('post_content', $cid);
                $words = str_word_count(wp_strip_all_tags($content));
            }
            $opens = (int) get_post_meta($cid, 'hw_chapter_open_count', true);
            $completions = (int) get_post_meta($cid, 'hw_chapter_completion_count', true);
            if ($opens < 3) {
                continue;
            }
            $pct = min(100.0, ($completions / max(1, $opens)) * 100.0);
            foreach ($bands as $key => &$band) {
                if ($words >= $band['min'] && $words <= $band['max']) {
                    $band['comp'][] = $pct;
                    $band['n']++;
                    break;
                }
            }
            unset($band);
        }
        $out = [];
        $usable = 0;
        foreach ($bands as $band) {
            if ($band['n'] < 2) {
                continue;
            }
            ++$usable;
            $avg = array_sum($band['comp']) / max(1, count($band['comp']));
            $out[] = [
                'label' => $band['label'],
                'chapters' => $band['n'],
                'avg_completion' => round($avg, 1),
            ];
        }
        return $usable >= 2 ? $out : [];
    }
}
