<?php
/**
 * Author Dashboard — Overview panel (reference layout).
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
        $stroke = $variant === 'green' ? '#d8a84f' : ($variant === 'purple' ? '#c084fc' : ($variant === 'teal' ? '#5eead4' : ($variant === 'blue' ? '#60a5fa' : '#d9a85b')));
        $fill_id = 'hw-ad-spark-' . sanitize_html_class($variant) . '-' . wp_rand(1000, 9999);
        $poly = implode(' ', $coords);
        $area = '0,' . $h . ' ' . $poly . ' ' . $w . ',' . $h;
        return sprintf(
            '<svg class="hw-ad-sparkline hw-ad-sparkline--%1$s" viewBox="0 0 %2$d %3$d" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="%4$s" x1="0" y1="0" x2="0" y2="1"><stop offset="0%%" stop-color="%5$s" stop-opacity="0.35"/><stop offset="100%%" stop-color="%5$s" stop-opacity="0"/></linearGradient></defs><polygon points="%6$s" fill="url(#%4$s)"/><polyline points="%7$s" fill="none" stroke="%5$s" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            esc_attr($variant),
            $w,
            $h,
            esc_attr($fill_id),
            esc_attr($stroke),
            esc_attr($area),
            esc_attr($poly)
        );
    }
}

if (!function_exists('hw_ad_line_chart_svg')) {
    /**
     * @param int[] $points 0–100 scale
     */
    function hw_ad_line_chart_svg(array $points, $variant = 'ember', array $events = []) {
        $points = array_values(array_map('intval', $points));
        if (count($points) < 2) {
            return '';
        }
        $w = 640;
        $h = 200;
        $pad = 12;
        $max = max($points);
        $min = min($points);
        if ($variant === 'ember' && $max <= 100 && $min >= 0) {
            $max = 100;
            $min = 0;
        }
        $range = max(1, $max - $min);
        $step = ($w - $pad * 2) / max(1, count($points) - 1);
        $coords = [];
        foreach ($points as $i => $val) {
            $x = round($pad + $i * $step, 1);
            $y = round($pad + ($h - $pad * 2) - (($val - $min) / $range) * ($h - $pad * 2), 1);
            $coords[] = [$x, $y];
        }
        $stroke = $variant === 'green' ? '#d8a84f' : '#d9a85b';
        $poly = implode(' ', array_map(static function ($c) {
            return $c[0] . ',' . $c[1];
        }, $coords));
        $area = $pad . ',' . ($h - $pad) . ' ' . $poly . ' ' . ($w - $pad) . ',' . ($h - $pad);
        $markers = '';
        foreach ($events as $event) {
            $idx = (int) ($event['index'] ?? 0);
            if (!isset($coords[$idx])) {
                continue;
            }
            $type = (string) ($event['type'] ?? 'chapter');
            $color = $type === 'review' ? '#fbbf24' : ($type === 'follower' ? '#4ade80' : '#a78bfa');
            $cx = $coords[$idx][0];
            $cy = $coords[$idx][1];
            $markers .= sprintf(
                '<circle cx="%1$s" cy="%2$s" r="6" fill="%3$s" stroke="#0c0a12" stroke-width="2"/>',
                esc_attr((string) $cx),
                esc_attr((string) $cy),
                esc_attr($color)
            );
        }
        $grid = '';
        for ($g = 0; $g <= 100; $g += 25) {
            $gy = round($pad + ($h - $pad * 2) - ($g / 100) * ($h - $pad * 2), 1);
            $grid .= sprintf('<line x1="%1$d" y1="%2$s" x2="%3$d" y2="%2$s" stroke="rgba(48, 56, 60,0.08)"/>', $pad, esc_attr((string) $gy), $w - $pad);
        }
        return sprintf(
            '<svg class="hw-ad-chart hw-ad-chart--%1$s" viewBox="0 0 %2$d %3$d" preserveAspectRatio="none" role="img" aria-label="%4$s"><g class="hw-ad-chart__grid">%5$s</g><polygon class="hw-ad-chart__area" points="%6$s" fill="url(#hw-ad-chart-grad-%1$s)"/><polyline class="hw-ad-chart__line" points="%7$s" fill="none" stroke="%8$s" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>%9$s</svg>',
            esc_attr($variant),
            $w,
            $h,
            esc_attr__('Momentum trend chart', 'default'),
            $grid,
            esc_attr($area),
            esc_attr($poly),
            esc_attr($stroke),
            $markers
        );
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

        $points = array_values(array_map(static function ($row) {
            return (int) ($row['score'] ?? 0);
        }, $series));

        $w = 640;
        $h = 200;
        $pad = 12;
        $max = 100;
        $min = 0;
        $range = max(1, $max - $min);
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
        for ($g = 0; $g <= 100; $g += 25) {
            $gy = round($pad + ($h - $pad * 2) - ($g / 100) * ($h - $pad * 2), 1);
            $grid .= sprintf('<line x1="%1$d" y1="%2$s" x2="%3$d" y2="%2$s" stroke="rgba(48, 56, 60,0.08)"/>', $pad, esc_attr((string) $gy), $w - $pad);
        }

        $hit_points = '';
        $event_markers = '';
        foreach ($series as $i => $row) {
            if (!isset($coords[$i])) {
                continue;
            }
            $cx = $coords[$i][0];
            $cy = $coords[$i][1];
            $hit_points .= sprintf(
                '<circle class="hw-ad-chart__point" cx="%1$s" cy="%2$s" r="8" fill="transparent" stroke="transparent" data-hw-ad-point-index="%3$d" aria-hidden="true"/>',
                esc_attr((string) $cx),
                esc_attr((string) $cy),
                (int) $i
            );

            if (!empty($row['event'])) {
                $event_markers .= sprintf(
                    '<circle class="hw-ad-chart__event" cx="%1$s" cy="%2$s" r="5" fill="#fbbf24" stroke="#0c0a12" stroke-width="2"/>',
                    esc_attr((string) $cx),
                    esc_attr((string) $cy)
                );
            }
        }

        $json = wp_json_encode($series);
        $svg = sprintf(
            '<svg class="hw-ad-chart hw-ad-chart--studio hw-ad-chart--interactive" viewBox="0 0 %1$d %2$d" preserveAspectRatio="none" role="img" aria-label="%3$s"><g class="hw-ad-chart__grid">%4$s</g><polygon class="hw-ad-chart__area" points="%5$s" fill="rgba(217, 168, 91,0.12)"/><polyline class="hw-ad-chart__line" points="%6$s" fill="none" stroke="#d9a85b" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>%7$s%8$s</svg>',
            $w,
            $h,
            esc_attr__('Momentum trend chart', 'default'),
            $grid,
            esc_attr($area),
            esc_attr($poly),
            $event_markers,
            $hit_points
        );

        return sprintf(
            '<div class="hw-ad-momentum-chart__interactive" data-hw-ad-momentum-chart data-series="%1$s">%2$s<div class="hw-ad-chart-tooltip" data-hw-ad-chart-tooltip hidden></div></div>',
            esc_attr($json),
            $svg
        );
    }
}

if (!function_exists('hw_ad_default_spark_points')) {
    function hw_ad_default_spark_points($seed = 1) {
        $base = [8, 12, 10, 14, 16, 15, 18, 20, 19, 22, 24, 23];
        return array_map(static function ($v) use ($seed) {
            return $v + ($seed % 5);
        }, $base);
    }
}

if (!function_exists('hw_ad_render_empty_state')) {
    function hw_ad_render_empty_state($message, $class = '') {
        return sprintf(
            '<div class="hw-ad-empty-state%s"><p>%s</p></div>',
            $class !== '' ? ' ' . esc_attr($class) : '',
            esc_html((string) $message)
        );
    }
}

if (!function_exists('hw_author_dashboard_render_overview')) {
    function hw_author_dashboard_render_overview($user_id) {
        $user_id = absint($user_id);
        $user = get_userdata($user_id);
        $data = hw_author_dashboard_get_overview_data($user_id);
        $profile_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('profile', '/profile/')
            : home_url('/profile/');
        $new_story_url = function_exists('hw_author_dashboard_new_story_url')
            ? hw_author_dashboard_new_story_url($user_id)
            : hw_author_dashboard_panel_url('create-story');
        $studio_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        $author = $data['author'] ?? [];
        $display_name = (string) ($author['name'] ?? ($user ? $user->display_name : __('Author', 'default')));
        $avatar = get_avatar($user_id, 88, '', $display_name, ['class' => 'hw-ad-profile__avatar-img']);
        $pulse_stats = (array) ($data['pulse_stats'] ?? []);
        $top_stories = (array) ($data['top_stories'] ?? []);
        $insight_cards = (array) ($data['insight_cards'] ?? []);
        $timeframe = (array) ($data['timeframe'] ?? hw_ad_parse_timeframe());
        $range_days = (int) ($timeframe['days'] ?? 30);
        $momentum_chart = (array) ($data['momentum_chart'] ?? []);
        $stories_url = hw_author_dashboard_panel_url('stories');
        $chapters_url = hw_author_dashboard_panel_url('chapters');
        $analytics_url = hw_author_dashboard_panel_url('analytics');
        $continue_url = $chapters_url;
        if (!empty($top_stories[0]['url'])) {
            $first_id = absint($top_stories[0]['id'] ?? 0);
            if ($first_id > 0) {
                $continue_url = hw_author_dashboard_panel_url('manage', ['story_id' => $first_id]);
            }
        }

        ob_start();
        ?>
        <div class="hw-ad-overview hw-author-overview-page" data-hw-ad-overview>
            <header class="hw-ad-header">
                <div class="hw-ad-header__copy">
                    <h1 class="hw-ad-header__title"><?php esc_html_e('Author Overview', 'default'); ?></h1>
                    <p class="hw-ad-header__subtitle"><?php esc_html_e('Your stories. Your readers. Your world.', 'default'); ?></p>
                </div>
                <div class="hw-ad-header__actions">
                    <div class="hw-ad-header__range-wrap" data-hw-ad-range-wrap>
                        <button type="button" class="hw-ad-header__range" data-hw-ad-range-toggle aria-expanded="false" aria-haspopup="true">
                            <span class="hw-ad-header__range-icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('calendar'); // phpcs:ignore ?></span>
                            <span><?php echo esc_html((string) ($data['date_range'] ?? '')); ?></span>
                        </button>
                        <div class="hw-ad-header__range-menu" data-hw-ad-range-menu hidden>
                            <a class="hw-ad-header__range-option<?php echo $range_days === 30 && empty($timeframe['custom']) ? ' is-active' : ''; ?>" href="<?php echo esc_url(hw_ad_studio_url_with_range(['hw_range' => '30'])); ?>"><?php esc_html_e('Last 30 days', 'default'); ?></a>
                            <a class="hw-ad-header__range-option<?php echo $range_days === 60 && empty($timeframe['custom']) ? ' is-active' : ''; ?>" href="<?php echo esc_url(hw_ad_studio_url_with_range(['hw_range' => '60'])); ?>"><?php esc_html_e('Last 60 days', 'default'); ?></a>
                            <a class="hw-ad-header__range-option<?php echo $range_days === 90 && empty($timeframe['custom']) ? ' is-active' : ''; ?>" href="<?php echo esc_url(hw_ad_studio_url_with_range(['hw_range' => '90'])); ?>"><?php esc_html_e('Last 90 days', 'default'); ?></a>
                            <form class="hw-ad-header__range-custom" method="get" action="<?php echo esc_url($studio_url); ?>" data-hw-ad-range-custom>
                                <p class="hw-ad-header__range-custom-label"><?php esc_html_e('Custom 30-day window', 'default'); ?></p>
                                <label>
                                    <span><?php esc_html_e('Start', 'default'); ?></span>
                                    <input type="date" name="hw_start" value="<?php echo esc_attr(!empty($timeframe['custom']) ? gmdate('Y-m-d', (int) $timeframe['start']) : ''); ?>" required />
                                </label>
                                <label>
                                    <span><?php esc_html_e('End', 'default'); ?></span>
                                    <input type="date" name="hw_end" value="<?php echo esc_attr(!empty($timeframe['custom']) ? gmdate('Y-m-d', (int) $timeframe['end']) : ''); ?>" required />
                                </label>
                                <button type="submit"><?php esc_html_e('Apply range', 'default'); ?></button>
                            </form>
                        </div>
                    </div>
                    <button type="button" class="hw-ad-header__icon-btn" aria-label="<?php esc_attr_e('Help', 'default'); ?>">
                        <?php echo hw_author_dashboard_icon('info'); // phpcs:ignore ?>
                    </button>
                    <button type="button" class="hw-ad-header__icon-btn" aria-label="<?php esc_attr_e('Notifications', 'default'); ?>">
                        <?php echo hw_author_dashboard_icon('bell'); // phpcs:ignore ?>
                    </button>
                    <a class="hw-ad-header__profile" href="<?php echo esc_url($profile_url); ?>">
                        <span class="hw-ad-header__profile-avatar"><?php echo $avatar; // phpcs:ignore ?></span>
                        <span class="hw-ad-header__profile-meta">
                            <strong><?php echo esc_html($display_name); ?></strong>
                            <span><?php esc_html_e('View Profile', 'default'); ?></span>
                        </span>
                    </a>
                </div>
            </header>

            <section class="hw-ad-focus hw-ad-focus--a1" aria-label="<?php echo esc_attr__('Today\'s focus', 'default'); ?>">
                <h2 class="hw-ad-focus__title"><?php echo esc_html__('Today\'s Focus', 'default'); ?></h2>
                <p class="hw-ad-focus__text"><?php echo esc_html((string) ($data['insight'] ?? __('Keep writing — insights appear as readers engage.', 'default'))); ?></p>
                <div class="hw-ad-focus__actions">
                    <a class="hw-ad-focus__btn hw-ad-focus__btn--primary" href="<?php echo esc_url($continue_url); ?>">
                        <?php esc_html_e('Continue Writing', 'default'); ?> →
                    </a>
                    <a class="hw-ad-focus__btn hw-ad-focus__btn--ghost" href="<?php echo esc_url($new_story_url); ?>">
                        <?php esc_html_e('New Story', 'default'); ?>
                    </a>
                </div>
            </section>

            <?php
            $lead_story_id = absint($top_stories[0]['id'] ?? 0);
            $lead_vis = ($lead_story_id > 0 && function_exists('hw_ad_analytics_rankings_snapshot'))
                ? hw_ad_analytics_rankings_snapshot($lead_story_id)
                : null;
            if (is_array($lead_vis)) :
                $vis_summary = (string) ($lead_vis['summary'] ?? '');
                $vis_analytics = hw_author_dashboard_panel_url('analytics', [
                    'hw_story' => $lead_story_id,
                    'hw_analytics_tab' => 'overview',
                ]);
                $vis_rank = function_exists('hw_ad_analytics_rankings_public_url')
                    ? hw_ad_analytics_rankings_public_url((string) ($lead_vis['highlight_id'] ?? 'momentum'))
                    : (function_exists('hw_get_page_url_by_path')
                        ? hw_get_page_url_by_path('collections', '/collections/')
                        : home_url('/collections/'));
                $lead_title = (string) ($top_stories[0]['title'] ?? '');
                ?>
                <section class="hw-ad-visibility" aria-label="<?php esc_attr_e('Discovery visibility', 'default'); ?>">
                    <div class="hw-ad-visibility__copy">
                        <p class="hw-ad-visibility__eyebrow"><?php esc_html_e('Visibility', 'default'); ?></p>
                        <?php if ($vis_summary !== '') : ?>
                            <p class="hw-ad-visibility__text">
                                <?php
                                if ($lead_title !== '') {
                                    printf(
                                        /* translators: 1: story title, 2: shelf list */
                                        esc_html__('%1$s is on %2$s', 'default'),
                                        esc_html($lead_title),
                                        esc_html($vis_summary)
                                    );
                                } else {
                                    echo esc_html(sprintf(
                                        /* translators: %s: shelf list */
                                        __('On shelves: %s', 'default'),
                                        $vis_summary
                                    ));
                                }
                                ?>
                            </p>
                        <?php else : ?>
                            <p class="hw-ad-visibility__text">
                                <?php
                                echo $lead_title !== ''
                                    ? esc_html(sprintf(
                                        /* translators: %s: story title */
                                        __('%s is not on a public shelf yet', 'default'),
                                        $lead_title
                                    ))
                                    : esc_html__('Not on a public shelf yet', 'default');
                                ?>
                            </p>
                        <?php endif; ?>
                    </div>
                    <div class="hw-ad-visibility__actions">
                        <a class="hw-ad-focus__btn hw-ad-focus__btn--ghost" href="<?php echo esc_url($vis_analytics); ?>"><?php esc_html_e('Analytics visibility', 'default'); ?></a>
                        <a class="hw-ad-focus__btn hw-ad-focus__btn--ghost" href="<?php echo esc_url($vis_rank); ?>"><?php esc_html_e('Public rankings', 'default'); ?></a>
                    </div>
                </section>
            <?php endif; ?>

            <?php
            /* Accent ideas (same treatment on every KPI): rail | crown | wash — change data-hw-kpi-accent to preview. */
            $kpi_accent = apply_filters('hw_ad_overview_kpi_accent', 'rail');
            $kpi_accent = in_array($kpi_accent, ['rail', 'crown', 'wash'], true) ? $kpi_accent : 'rail';
            ?>
            <section class="hw-ad-desk-kpis" data-hw-kpi-accent="<?php echo esc_attr($kpi_accent); ?>" aria-label="<?php esc_attr_e('Key metrics', 'default'); ?>">
                <?php foreach ($pulse_stats as $stat) :
                    $stat_key = sanitize_html_class((string) ($stat['key'] ?? 'stat'));
                    $spark = (array) ($stat['sparkline'] ?? []);
                    $is_unavailable = !empty($stat['unavailable']);
                    ?>
                    <article class="hw-ad-card hw-ad-desk-kpi hw-ad-desk-kpi--<?php echo esc_attr($stat_key); ?><?php echo $is_unavailable ? ' is-unavailable' : ''; ?>">
                        <span class="hw-ad-desk-kpi__label"><?php echo esc_html((string) ($stat['label'] ?? '')); ?></span>
                        <strong class="hw-ad-desk-kpi__value"><?php echo esc_html((string) ($stat['value'] ?? __('N/A', 'default'))); ?></strong>
                        <div class="hw-ad-desk-kpi__spark">
                            <?php
                            if (!empty($spark)) {
                                echo hw_ad_sparkline_svg($spark, 'ember'); // phpcs:ignore
                            } elseif ($is_unavailable) {
                                echo '<span class="hw-ad-desk-kpi__empty" aria-hidden="true"></span>'; // phpcs:ignore
                            }
                            ?>
                        </div>
                        <?php if (!empty($stat['delta'])) : ?>
                            <span class="hw-ad-desk-kpi__delta"><?php echo esc_html((string) $stat['delta']); ?></span>
                        <?php elseif (!empty($stat['sub'])) : ?>
                            <span class="hw-ad-desk-kpi__delta is-muted"><?php echo esc_html((string) $stat['sub']); ?></span>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>

            <section class="hw-ad-command hw-ad-command--a1" aria-label="<?php esc_attr_e('Momentum and unique insights', 'default'); ?>">
                <article class="hw-ad-card hw-ad-panel hw-ad-momentum-chart">
                    <header class="hw-ad-panel__head hw-ad-panel__head--split">
                        <h2><?php esc_html_e('Momentum', 'default'); ?></h2>
                        <span class="hw-ad-panel__filter-label"><?php echo esc_html(sprintf(/* translators: %d days */ __('Last %d days', 'default'), $range_days)); ?></span>
                    </header>
                    <div class="hw-ad-momentum-chart__body">
                        <div class="hw-ad-momentum-chart__y" aria-hidden="true">
                            <span>100</span><span>75</span><span>50</span><span>25</span><span>0</span>
                        </div>
                        <div class="hw-ad-momentum-chart__plot">
                            <?php
                            $chart_series = (array) ($momentum_chart['series'] ?? []);
                            if (count($chart_series) >= 3) {
                                echo hw_ad_interactive_momentum_chart($chart_series); // phpcs:ignore
                                ?>
                                <div class="hw-ad-momentum-chart__x" aria-hidden="true">
                                    <?php
                                    $x_labels = (array) ($momentum_chart['labels'] ?? []);
                                    $x_step = max(1, (int) floor(count($x_labels) / 6));
                                    foreach ($x_labels as $idx => $label) {
                                        if ($idx % $x_step !== 0 && $idx !== count($x_labels) - 1) {
                                            continue;
                                        }
                                        echo '<span>' . esc_html((string) $label) . '</span>';
                                    }
                                    ?>
                                </div>
                                <?php
                            } else {
                                echo hw_ad_render_empty_state( // phpcs:ignore
                                    (string) ($momentum_chart['empty_message'] ?? __('Not enough momentum data yet.', 'default')),
                                    'hw-ad-empty-state--chart'
                                );
                            }
                            ?>
                        </div>
                    </div>
                    <ul class="hw-ad-momentum-chart__legend">
                        <li><span class="hw-ad-legend-dot hw-ad-legend-dot--momentum"></span><?php esc_html_e('Momentum Score', 'default'); ?></li>
                        <li><span class="hw-ad-legend-dot hw-ad-legend-dot--chapter"></span><?php esc_html_e('Chapter Release', 'default'); ?></li>
                        <li><span class="hw-ad-legend-dot hw-ad-legend-dot--review"></span><?php esc_html_e('Review Surge', 'default'); ?></li>
                        <li><span class="hw-ad-legend-dot hw-ad-legend-dot--follower"></span><?php esc_html_e('Follower Surge', 'default'); ?></li>
                    </ul>
                </article>

                <article class="hw-ad-card hw-ad-panel hw-ad-unique-insights">
                    <header class="hw-ad-panel__head">
                        <h2><?php esc_html_e('Unique Insights', 'default'); ?></h2>
                    </header>
                    <ul class="hw-ad-unique-insights__list">
                        <?php
                        if (empty($insight_cards)) {
                            $insight_cards = [
                                [
                                    'key' => 'peak_engagement',
                                    'icon' => 'clock',
                                    'title' => __('Peak Engagement', 'default'),
                                    'value' => __('Building…', 'default'),
                                    'note' => __('Not enough reading sessions yet to spot a peak window.', 'default'),
                                    'available' => false,
                                    'href' => hw_ad_insight_analytics_url(0, 'engagement'),
                                ],
                                [
                                    'key' => 'opportunity_zone',
                                    'icon' => 'chart',
                                    'title' => __('Opportunity Zone', 'default'),
                                    'value' => __('Building…', 'default'),
                                    'note' => __('Weekend vs weekday patterns unlock as more readers visit.', 'default'),
                                    'available' => false,
                                    'href' => hw_ad_insight_analytics_url(0, 'content-performance'),
                                ],
                            ];
                        }
                        foreach ($insight_cards as $card) :
                            $avail = !empty($card['available']);
                            $card_key = sanitize_html_class((string) ($card['key'] ?? 'insight'));
                            $card_tab = sanitize_key((string) ($card['analytics_tab'] ?? 'overview'));
                            $card_story = absint($card['story_id'] ?? 0);
                            $card_href = (string) ($card['href'] ?? '');
                            if ($card_href === '' && function_exists('hw_ad_insight_analytics_url')) {
                                $card_href = hw_ad_insight_analytics_url($card_story, $card_tab !== '' ? $card_tab : 'overview');
                            }
                            if ($card_href === '') {
                                $card_href = $analytics_url;
                            }
                            ?>
                            <li>
                                <a
                                    class="hw-ad-unique-insights__item hw-ad-unique-insights__item--<?php echo esc_attr($card_key); ?><?php echo $avail ? '' : ' is-empty'; ?>"
                                    href="<?php echo esc_url($card_href); ?>"
                                    <?php echo $card_story > 0 ? 'data-hw-insight-story="' . esc_attr((string) $card_story) . '"' : ''; ?>
                                    <?php echo $card_tab !== '' ? 'data-hw-insight-tab="' . esc_attr($card_tab) . '"' : ''; ?>
                                >
                                    <span class="hw-ad-unique-insights__mark" aria-hidden="true">
                                        <?php echo hw_author_dashboard_icon((string) ($card['icon'] ?? 'info')); // phpcs:ignore ?>
                                    </span>
                                    <div class="hw-ad-unique-insights__body">
                                        <span class="hw-ad-unique-insights__label"><?php echo esc_html((string) ($card['title'] ?? '')); ?></span>
                                        <strong class="hw-ad-unique-insights__value"><?php echo esc_html((string) ($card['value'] ?? '')); ?></strong>
                                        <span class="hw-ad-unique-insights__note"><?php echo esc_html((string) ($card['note'] ?? '')); ?></span>
                                    </div>
                                    <span class="hw-ad-unique-insights__go" aria-hidden="true">→</span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </article>
            </section>

            <section class="hw-ad-top-stories hw-author-dashboard-stories" aria-label="<?php esc_attr_e('Your top stories', 'default'); ?>">
                <header class="hw-ad-top-stories__head hw-ad-top-stories__head--a1">
                    <div class="hw-ad-top-stories__heading">
                        <p class="hw-ad-top-stories__eyebrow"><?php esc_html_e('Catalog', 'default'); ?></p>
                        <h2 class="hw-ad-top-stories__title"><?php esc_html_e('Your Top Stories', 'default'); ?></h2>
                    </div>
                    <a class="hw-ad-top-stories__view-all" href="<?php echo esc_url($stories_url); ?>"><?php esc_html_e('View all', 'default'); ?></a>
                </header>
                <?php if (empty($top_stories)) : ?>
                    <?php
                    if (function_exists('hw_feature_promo_render_contextual')) {
                        echo hw_feature_promo_render_contextual('author_no_stories'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    } else {
                        echo hw_ad_render_empty_state( // phpcs:ignore
                            __('No stories yet. Create your first story to begin tracking performance.', 'default')
                        );
                    }
                    ?>
                <?php else :
                    $shelf_stories = array_slice($top_stories, 0, 3);
                    ?>
                    <div class="hw-ad-top-stories__stage">
                        <div class="hw-ad-top-stories__shelf hw-stories-shelf-row" data-hw-stories-shelf>
                            <div class="hw-stories-shelf-books">
                                <?php foreach ($shelf_stories as $story) :
                                    $sid = absint($story['id'] ?? 0);
                                    $title = (string) ($story['title'] ?? '');
                                    $thumb = (string) ($story['thumb'] ?? '');
                                    $url = (string) ($story['url'] ?? '#');
                                    $manage = $sid > 0
                                        ? hw_author_dashboard_panel_url('manage', ['story_id' => $sid])
                                        : $url;
                                    ?>
                                    <article class="hw-story-book hw-ad-top-stories__book">
                                        <div class="hw-story-book-shadow" aria-hidden="true"></div>
                                        <div class="hw-story-book-body">
                                            <div class="hw-story-book-spine" aria-hidden="true">
                                                <span class="hw-story-book-spine__line" aria-hidden="true"></span>
                                            </div>
                                            <a class="hw-story-book-cover" href="<?php echo esc_url($manage); ?>" aria-label="<?php echo esc_attr($title); ?>">
                                                <?php if ($thumb !== '') : ?>
                                                    <img class="hw-story-book-image" src="<?php echo esc_url($thumb); ?>" alt="" loading="lazy" width="200" height="300" />
                                                <?php else : ?>
                                                    <div class="hw-story-book-placeholder" aria-hidden="true">
                                                        <span class="hw-story-book-placeholder__icon"><?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?></span>
                                                        <span class="hw-story-book-placeholder__label"><?php esc_html_e('No Cover', 'default'); ?></span>
                                                    </div>
                                                <?php endif; ?>
                                                <span class="hw-story-book-overlay" aria-hidden="true"></span>
                                                <span class="hw-story-book-frame" aria-hidden="true"></span>
                                            </a>
                                            <div class="hw-story-book-pages" aria-hidden="true"></div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                            <div class="hw-stories-shelf-contact" aria-hidden="true"></div>
                            <div class="hw-stories-shelf-top" aria-hidden="true"></div>
                            <div class="hw-stories-shelf-front" aria-hidden="true"></div>
                            <div class="hw-stories-shelf-shadow" aria-hidden="true"></div>
                        </div>

                        <div class="hw-ad-top-stories__captions" style="--hw-ad-shelf-count: <?php echo esc_attr((string) count($shelf_stories)); ?>">
                            <?php foreach ($shelf_stories as $story) :
                                $sid = absint($story['id'] ?? 0);
                                $title = (string) ($story['title'] ?? '');
                                $genre = (string) ($story['genre'] ?? '');
                                $url = (string) ($story['url'] ?? '#');
                                $readers = (string) ($story['readers'] ?? '');
                                $momentum = (string) ($story['momentum'] ?? '');
                                $manage = $sid > 0
                                    ? hw_author_dashboard_panel_url('manage', ['story_id' => $sid])
                                    : $url;
                                $meta_bits = [];
                                if ($readers !== '' && $readers !== __('N/A', 'default')) {
                                    $meta_bits[] = sprintf(/* translators: %s: reader count */ __('%s readers', 'default'), $readers);
                                }
                                if ($momentum !== '' && $momentum !== __('N/A', 'default')) {
                                    $meta_bits[] = $momentum;
                                }
                                ?>
                                <div class="hw-ad-top-stories__caption">
                                    <h3 class="hw-ad-top-stories__book-title">
                                        <a href="<?php echo esc_url($manage); ?>"><?php echo esc_html($title); ?></a>
                                    </h3>
                                    <?php if ($genre !== '' && $genre !== '—') : ?>
                                        <p class="hw-ad-top-stories__book-genre"><?php echo esc_html($genre); ?></p>
                                    <?php endif; ?>
                                    <?php if ($meta_bits) : ?>
                                        <p class="hw-ad-top-stories__book-meta"><?php echo esc_html(implode(' · ', $meta_bits)); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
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

        ob_start();
        ?>
        <div class="hw-author-dash hw-author-dashboard-shell" data-hw-author-dashboard data-hw-ad-panel="<?php echo esc_attr($panel); ?>">
            <?php echo hw_author_dashboard_render_sidebar($panel); // phpcs:ignore ?>
            <div class="hw-author-dash__main">
                <?php echo hw_author_dashboard_render_panel($user_id, $panel); // phpcs:ignore ?>
            </div>
            <button type="button" class="hw-author-dash__sidebar-toggle" data-hw-author-dash-sidebar-toggle aria-expanded="false" aria-controls="hw-author-dash-sidebar">
                <span class="screen-reader-text"><?php esc_html_e('Toggle dashboard menu', 'default'); ?></span>
                <?php echo hw_author_dashboard_icon('menu'); // phpcs:ignore ?>
            </button>
        </div>
        <?php
        return ob_get_clean();
    }
}
