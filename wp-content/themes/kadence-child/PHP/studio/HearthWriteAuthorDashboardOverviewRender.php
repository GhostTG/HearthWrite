<?php
/**
 * Author Dashboard — Overview panel (clay lock).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_sparkline_svg')) {
    /**
     * @param int[] $points
     */
    function hw_ad_sparkline_svg(array $points, $variant = 'ember') {
        $points = array_values(array_map('intval', $points));
        if (count($points) < 2) {
            return '';
        }
        $w = 120;
        $h = 32;
        $max = max($points) ?: 1;
        $min = min($points);
        $range = max(1, $max - $min);
        $step = $w / max(1, count($points) - 1);
        $coords = [];
        foreach ($points as $i => $val) {
            $x = round($i * $step, 1);
            $y = round($h - (($val - $min) / $range) * ($h - 4) - 2, 1);
            $coords[] = $x . ',' . $y;
        }
        $poly = implode(' ', $coords);
        $area = '0,' . $h . ' ' . $poly . ' ' . $w . ',' . $h;
        return sprintf(
            '<svg class="hw-ad-sparkline hw-ad-sparkline--%1$s" viewBox="0 0 %2$d %3$d" preserveAspectRatio="none" aria-hidden="true"><polygon class="hw-ad-chart__area" points="%4$s"/><polyline class="hw-ad-chart__line" points="%5$s" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            esc_attr($variant),
            $w,
            $h,
            esc_attr($area),
            esc_attr($poly)
        );
    }
}

if (!function_exists('hw_ad_momentum_axis')) {
    /**
     * Data-range y axis. Returns min, max, and five tick labels from high to low.
     *
     * @param array<int,array<string,mixed>> $series
     * @return array{min:float,max:float,ticks:list<int>}
     */
    function hw_ad_momentum_axis(array $series) {
        $scores = [];
        foreach ($series as $row) {
            if (is_array($row) && isset($row['score']) && is_numeric($row['score'])) {
                $scores[] = (float) $row['score'];
            }
        }
        if (!$scores) {
            return ['min' => 0.0, 'max' => 1.0, 'ticks' => [1, 0]];
        }
        $min = min($scores);
        $max = max($scores);
        if ($max <= $min) {
            $max = $min + 1;
        }
        $pad = ($max - $min) * 0.12;
        $lo = max(0.0, $min - $pad);
        $hi = $max + $pad;
        $ticks = [];
        for ($i = 4; $i >= 0; $i--) {
            $ticks[] = (int) round($lo + (($hi - $lo) * ($i / 4)));
        }
        return ['min' => $lo, 'max' => $hi, 'ticks' => $ticks];
    }
}

if (!function_exists('hw_ad_interactive_momentum_chart')) {
    /**
     * @param array<int, array{date:string,score:int,readers:int,views:int,event:string}> $series
     */
    function hw_ad_interactive_momentum_chart(array $series) {
        if (count($series) < 2) {
            return '';
        }
        $axis = hw_ad_momentum_axis($series);
        $points = array_values(array_map(static function ($row) {
            return (float) ($row['score'] ?? 0);
        }, $series));
        $w = 640;
        $h = 160;
        $pad = 8;
        $min = (float) $axis['min'];
        $max = (float) $axis['max'];
        $range = max(0.001, $max - $min);
        $step = ($w - $pad * 2) / max(1, count($points) - 1);
        $coords = [];
        foreach ($points as $i => $val) {
            $x = round($pad + $i * $step, 1);
            $y = round($pad + ($h - $pad * 2) - (($val - $min) / $range) * ($h - $pad * 2), 1);
            $coords[] = [$x, $y];
        }
        $poly = implode(' ', array_map(static function ($c) {
            return $c[0] . ',' . $c[1];
        }, $coords));
        $area = $pad . ',' . ($h - $pad) . ' ' . $poly . ' ' . ($w - $pad) . ',' . ($h - $pad);
        $grid = '';
        $tick_count = max(1, count($axis['ticks']) - 1);
        foreach ($axis['ticks'] as $i => $tick) {
            unset($tick);
            $gy = round($pad + ($i / $tick_count) * ($h - $pad * 2), 1);
            $grid .= sprintf('<line x1="%1$d" y1="%2$s" x2="%3$d" y2="%2$s"/>', $pad, esc_attr((string) $gy), $w - $pad);
        }
        $svg = sprintf(
            '<svg class="hw-ad-chart hw-ad-chart--studio hw-studio-chart" viewBox="0 0 %1$d %2$d" preserveAspectRatio="none" role="img" aria-label="%3$s"><g class="hw-ad-chart__grid">%4$s</g><polygon class="hw-ad-chart__area" points="%5$s"/><polyline class="hw-ad-chart__line" points="%6$s" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            $w,
            $h,
            esc_attr__('Momentum trend chart', 'default'),
            $grid,
            esc_attr($area),
            esc_attr($poly)
        );
        return '<div class="hw-ad-momentum-chart__interactive" data-hw-ad-momentum-chart>' . $svg . '</div>';
    }
}

if (!function_exists('hw_ad_overview_kpi_tiles')) {
    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed>|null $earnings_pack
     * @return list<array<string,string>>
     */
    function hw_ad_overview_kpi_tiles(array $data, ?array $earnings_pack = null): array {
        $stats = (array) ($data['stats'] ?? []);
        $tiles = [];
        if (array_key_exists('total_readers', $stats) && $stats['total_readers'] !== null) {
            $tiles[] = [
                'icon' => 'users',
                'value' => number_format_i18n((int) $stats['total_readers']),
                'label' => __('Readers', 'default'),
            ];
        }
        if (array_key_exists('total_follows', $stats) && $stats['total_follows'] !== null) {
            $tiles[] = [
                'icon' => 'star',
                'value' => number_format_i18n((int) $stats['total_follows']),
                'label' => __('Follows', 'default'),
            ];
        }
        if (array_key_exists('fan_score', $stats) && $stats['fan_score'] !== null && $stats['fan_score'] !== '') {
            $label = __('Fan Score', 'default');
            $word = function_exists('hw_ad_fan_score_label') ? hw_ad_fan_score_label($stats['fan_score']) : '';
            if (is_string($word) && $word !== '') {
                $label .= ' · ' . $word;
            }
            $tiles[] = [
                'icon' => 'fire',
                'value' => (string) (int) round((float) $stats['fan_score']),
                'label' => $label,
            ];
        }
        if (is_array($earnings_pack)) {
            $tiles[] = [
                'icon' => 'wallet',
                'value' => number_format_i18n((int) ($earnings_pack['lifetime'] ?? 0)),
                'label' => __('Lifetime Embers', 'default'),
            ];
        }
        return $tiles;
    }
}

if (!function_exists('hw_author_dashboard_render_overview')) {
    function hw_author_dashboard_render_overview($user_id) {
        $user_id = absint($user_id);
        $data = hw_author_dashboard_get_overview_data($user_id);
        $timeframe = (array) ($data['timeframe'] ?? (function_exists('hw_ad_parse_timeframe') ? hw_ad_parse_timeframe() : []));
        $range_days = (int) ($timeframe['days'] ?? 30);
        $custom = !empty($timeframe['custom']);
        $top_stories = (array) ($data['top_stories'] ?? []);
        $new_story_url = function_exists('hw_author_dashboard_new_story_url')
            ? hw_author_dashboard_new_story_url($user_id)
            : hw_author_dashboard_panel_url('create-story');
        $continue_url = hw_author_dashboard_panel_url('chapters');
        $first_id = absint($top_stories[0]['id'] ?? 0);
        if ($first_id > 0) {
            $continue_url = hw_author_dashboard_panel_url('manage', ['story_id' => $first_id]);
        }
        $score = $data['stats']['momentum_score'] ?? null;
        $score_label = ($score !== null && $score !== '' && function_exists('hw_ad_momentum_label_from_score'))
            ? hw_ad_momentum_label_from_score($score)
            : '';
        $chart = (array) ($data['momentum_chart'] ?? []);
        $series = (array) ($chart['series'] ?? []);
        $axis = $series ? hw_ad_momentum_axis($series) : ['ticks' => []];
        $earnings_pack = function_exists('hw_ad_overview_earnings_pack') ? hw_ad_overview_earnings_pack($user_id) : null;
        $tiles = hw_ad_overview_kpi_tiles($data, $earnings_pack);
        $range_url = static function ($days) {
            $param = function_exists('hw_ad_studio_range_param') ? hw_ad_studio_range_param((int) $days) : (string) $days;
            return function_exists('hw_ad_studio_url_with_range')
                ? hw_ad_studio_url_with_range(['hw_range' => $param])
                : add_query_arg('hw_range', $param);
        };

        ob_start();
        ?>
        <div class="hw-ad-overview hw-author-overview-page" data-hw-ad-overview>
            <header class="lib-top hw-studio-pagehead">
                <h1 class="lib-h1"><?php esc_html_e('Writing Studio', 'default'); ?></h1>
                <div class="lib-top-r">
                    <nav class="lib-seg" aria-label="<?php esc_attr_e('Range', 'default'); ?>">
                        <?php foreach (hw_ad_studio_range_days() as $days) :
                            $on = !$custom && $range_days === $days;
                            ?>
                            <a class="<?php echo $on ? 'on' : ''; ?>" href="<?php echo esc_url($range_url($days)); ?>" <?php echo $on ? 'aria-current="true"' : ''; ?>>
                                <?php
                                echo esc_html(function_exists('hw_ad_studio_range_label')
                                    ? hw_ad_studio_range_label((int) $days)
                                    : sprintf(__('%d days', 'default'), $days));
                                ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                    <a class="cbtn" href="<?php echo esc_url($new_story_url); ?>">+ <?php esc_html_e('New Story', 'default'); ?></a>
                    <a class="cbtn pri" href="<?php echo esc_url($continue_url); ?>"><?php esc_html_e('Continue Writing', 'default'); ?></a>
                </div>
            </header>
            <div class="hw-ad-overview__body">
                <div class="hw-studio-hero">
                    <?php if ($tiles) : ?>
                        <div class="hw-studio-kpis" aria-label="<?php esc_attr_e('Key metrics', 'default'); ?>">
                            <?php foreach ($tiles as $tile) : ?>
                                <article class="hw-studio-kpi">
                                    <span class="hw-studio-ico hw-studio-kpi__ico" aria-hidden="true"><?php echo hw_author_dashboard_icon((string) $tile['icon']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                    <strong class="hw-studio-kpi__value"><?php echo esc_html($tile['value']); ?></strong>
                                    <span class="hw-studio-kpi__label"><?php echo esc_html($tile['label']); ?></span>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <section class="lib-slab hw-studio-mom" aria-label="<?php esc_attr_e('Momentum', 'default'); ?>">
                        <div class="hw-studio-mom__head">
                            <div>
                                <p class="hw-studio-mom__label"><?php esc_html_e('Momentum', 'default'); ?></p>
                                <?php if ($score !== null && $score !== '') : ?>
                                    <p class="hw-studio-mom__score">
                                        <?php echo esc_html((string) (int) round((float) $score)); ?>
                                        <?php if (is_string($score_label) && $score_label !== '') : ?>
                                            <small><?php echo esc_html($score_label); ?></small>
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if (count($series) >= 3) : ?>
                            <div class="hw-studio-plot">
                                <div class="hw-studio-plot__y" aria-hidden="true">
                                    <?php foreach ($axis['ticks'] as $tick) : ?>
                                        <span><?php echo esc_html((string) $tick); ?></span>
                                    <?php endforeach; ?>
                                </div>
                                <div>
                                    <?php echo hw_ad_interactive_momentum_chart($series); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <div class="hw-studio-plot__x" aria-hidden="true">
                                        <?php
                                        $labels = (array) ($chart['labels'] ?? []);
                                        $step = max(1, (int) floor(count($labels) / 5));
                                        foreach ($labels as $idx => $label) {
                                            if ($idx % $step !== 0 && $idx !== count($labels) - 1) {
                                                continue;
                                            }
                                            echo '<span>' . esc_html((string) $label) . '</span>';
                                        }
                                        ?>
                                    </div>
                                </div>
                            </div>
                        <?php else : ?>
                            <p class="hw-studio-empty"><?php echo esc_html((string) ($chart['empty_message'] ?? __('Not enough momentum data yet.', 'default'))); ?></p>
                        <?php endif; ?>
                    </section>
                </div>
                <?php
                echo function_exists('hw_studio_render_overview_panels')
                    ? hw_studio_render_overview_panels($user_id, $data, $earnings_pack) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    : '';
                ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_render')) {
    function hw_author_dashboard_render($forced_panel = null) {
        hw_author_dashboard_guard();
        $user_id = get_current_user_id();
        $panel = hw_author_dashboard_get_active_panel($forced_panel);
        $nav = function_exists('hw_author_dashboard_nav_items') ? array_column(hw_author_dashboard_nav_items(), 'slug') : [];
        $shell_title = ($panel !== 'overview' && in_array($panel, $nav, true) && function_exists('hw_studio_shell_title'))
            ? hw_studio_shell_title((string) $panel)
            : '';

        ob_start();
        ?>
        <div class="hw-author-dash hw-author-dashboard-shell" data-hw-author-dashboard data-hw-ad-panel="<?php echo esc_attr($panel); ?>"<?php echo $shell_title !== '' ? ' data-hw-studio-head="1"' : ''; ?>>
            <?php if ($shell_title !== '') : ?>
                <header class="lib-top hw-studio-pagehead">
                    <h1 class="lib-h1"><?php echo esc_html($shell_title); ?></h1>
                    <div class="lib-top-r" data-hw-studio-head-actions></div>
                </header>
            <?php endif; ?>
            <div class="hw-author-dash__cols">
                <?php echo hw_author_dashboard_render_sidebar($panel); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <div class="hw-author-dash__main">
                    <?php echo hw_author_dashboard_render_panel($user_id, $panel); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </div>
            <button type="button" class="hw-author-dash__sidebar-toggle" data-hw-author-dash-sidebar-toggle aria-expanded="false" aria-controls="hw-author-dash-sidebar">
                <span class="screen-reader-text"><?php esc_html_e('Toggle dashboard menu', 'default'); ?></span>
                <?php echo hw_author_dashboard_icon('menu'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </button>
        </div>
        <?php if ($shell_title !== '') : ?>
            <script>
            (function () {
              var slot = document.querySelector("[data-hw-studio-head-actions]");
              var src = document.querySelector("[data-hw-studio-actions]");
              if (slot && src) slot.appendChild(src);
            })();
            </script>
        <?php endif; ?>
        <?php
        return ob_get_clean();
    }
}
