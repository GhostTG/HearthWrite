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
        $stroke = $variant === 'green' ? '#d8a84f' : ($variant === 'purple' ? '#c084fc' : ($variant === 'teal' ? '#5eead4' : ($variant === 'blue' ? '#60a5fa' : '#f97316')));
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
        $stroke = $variant === 'green' ? '#d8a84f' : '#f97316';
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
            $grid .= sprintf('<line x1="%1$d" y1="%2$s" x2="%3$d" y2="%2$s" stroke="rgba(253,186,116,0.08)"/>', $pad, esc_attr((string) $gy), $w - $pad);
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
            $grid .= sprintf('<line x1="%1$d" y1="%2$s" x2="%3$d" y2="%2$s" stroke="rgba(253,186,116,0.08)"/>', $pad, esc_attr((string) $gy), $w - $pad);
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
            '<svg class="hw-ad-chart hw-ad-chart--ember hw-ad-chart--interactive" viewBox="0 0 %1$d %2$d" preserveAspectRatio="none" role="img" aria-label="%3$s"><g class="hw-ad-chart__grid">%4$s</g><polygon class="hw-ad-chart__area" points="%5$s" fill="rgba(249,115,22,0.12)"/><polyline class="hw-ad-chart__line" points="%6$s" fill="none" stroke="#f97316" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>%7$s%8$s</svg>',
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
        $kpis = (array) ($data['kpis'] ?? []);
        $top_stories = (array) ($data['top_stories'] ?? []);
        $insights = (array) ($data['insights'] ?? []);
        $activity = array_slice((array) ($data['recent_activity'] ?? []), 0, 20);
        $milestones = (array) ($data['milestones'] ?? []);
        $achievements = (array) ($data['achievements'] ?? hw_ad_build_achievements_placeholder());
        $timeframe = (array) ($data['timeframe'] ?? hw_ad_parse_timeframe());
        $range_days = (int) ($timeframe['days'] ?? 30);
        $revenue = (array) ($data['revenue'] ?? []);
        $momentum_chart = (array) ($data['momentum_chart'] ?? []);
        $streak = $author['streak'] ?? null;
        $tier = (array) ($data['tier'] ?? []);
        $tier_name = (string) ($tier['name'] ?? __('Rising', 'default'));
        $tier_label = sprintf(
            /* translators: %s: author tier label */
            __('%s Author', 'default'),
            $tier_name
        );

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

            <section class="hw-ad-hero-grid" aria-label="<?php esc_attr_e('Author summary', 'default'); ?>">
                <article class="hw-ad-card hw-ad-pulse-card">
                    <div class="hw-ad-author-band">
                        <div class="hw-ad-author-band__avatar-wrap">
                            <span class="hw-ad-author-band__avatar-glow" aria-hidden="true"></span>
                            <div class="hw-ad-author-band__avatar-ring">
                                <div class="hw-ad-author-band__avatar"><?php echo $avatar; // phpcs:ignore ?></div>
                            </div>
                        </div>
                        <div class="hw-ad-author-band__identity">
                            <div class="hw-ad-author-band__headline">
                                <h2 class="hw-ad-author-band__name"><?php echo esc_html($display_name); ?></h2>
                                <span class="hw-ad-author-band__tier"><?php echo esc_html($tier_label); ?></span>
                            </div>
                            <div class="hw-ad-author-band__meta-row">
                                <?php if (!empty($author['since'])) : ?>
                                    <span class="hw-ad-author-band__meta-item">
                                        <?php echo hw_author_dashboard_icon('calendar'); // phpcs:ignore ?>
                                        <?php
                                        echo esc_html(
                                            sprintf(
                                                /* translators: %s: month year */
                                                __('Author since %s', 'default'),
                                                (string) $author['since']
                                            )
                                        );
                                        ?>
                                    </span>
                                <?php endif; ?>
                                <span class="hw-ad-author-band__meta-item">
                                    <?php echo hw_author_dashboard_icon('book'); // phpcs:ignore ?>
                                    <?php
                                    echo esc_html(
                                        sprintf(
                                            _n('%d story published', '%d stories published', (int) ($author['stories'] ?? 0), 'default'),
                                            (int) ($author['stories'] ?? 0)
                                        )
                                    );
                                    ?>
                                </span>
                                <span class="hw-ad-author-band__meta-item">
                                    <?php echo hw_author_dashboard_icon('layers'); // phpcs:ignore ?>
                                    <?php
                                    echo esc_html(
                                        sprintf(
                                            _n('%d chapter published', '%d chapters published', (int) ($author['chapters'] ?? 0), 'default'),
                                            (int) ($author['chapters'] ?? 0)
                                        )
                                    );
                                    ?>
                                </span>
                                <span class="hw-ad-author-band__meta-item<?php echo $streak === null || (int) $streak <= 0 ? ' is-muted' : ''; ?>">
                                    <?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?>
                                    <?php
                                    if ($streak !== null && (int) $streak > 0) {
                                        echo esc_html(sprintf(_n('%d-day streak', '%d-day streak', (int) $streak, 'default'), (int) $streak));
                                    } else {
                                        esc_html_e('No streak yet', 'default');
                                    }
                                    ?>
                                </span>
                            </div>
                            <p class="hw-ad-author-band__footer"><?php esc_html_e('Keep the flame alive.', 'default'); ?></p>
                        </div>
                    </div>

                    <div class="hw-ad-pulse-stats" role="list">
                        <?php foreach ($pulse_stats as $stat) :
                            $stat_key = sanitize_html_class((string) ($stat['key'] ?? 'stat'));
                            $spark = (array) ($stat['sparkline'] ?? []);
                            $is_unavailable = !empty($stat['unavailable']);
                            ?>
                            <article class="hw-ad-pulse-stat hw-ad-pulse-stat--<?php echo esc_attr($stat_key); ?><?php echo $is_unavailable ? ' is-unavailable' : ''; ?>" role="listitem">
                                <div class="hw-ad-pulse-stat__top">
                                    <span class="hw-ad-pulse-stat__badge" aria-hidden="true">
                                        <?php echo hw_author_dashboard_icon((string) ($stat['icon'] ?? 'chart')); // phpcs:ignore ?>
                                    </span>
                                    <?php if (!empty($stat['delta'])) : ?>
                                        <span class="hw-ad-pulse-stat__delta is-up"><?php echo esc_html((string) $stat['delta']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <span class="hw-ad-pulse-stat__label"><?php echo esc_html((string) ($stat['label'] ?? '')); ?></span>
                                <strong class="hw-ad-pulse-stat__value<?php echo !empty($stat['momentum']) ? ' hw-ad-pulse-stat__value--momentum' : ''; ?>">
                                    <?php echo esc_html((string) ($stat['value'] ?? __('N/A', 'default'))); ?>
                                </strong>
                                <?php if (!empty($stat['sub'])) : ?>
                                    <span class="hw-ad-pulse-stat__sub"><?php echo esc_html((string) $stat['sub']); ?></span>
                                <?php endif; ?>
                                <div class="hw-ad-pulse-stat__viz">
                                    <?php
                                    if (!empty($stat['momentum']) && ($stat['raw'] ?? null) !== null) {
                                        $mom_pct = min(100, max(0, (int) round((float) $stat['raw'])));
                                        echo '<div class="hw-ad-pulse-stat__progress" role="presentation"><span style="width:' . esc_attr((string) $mom_pct) . '%"></span></div>'; // phpcs:ignore
                                    } elseif (!empty($spark)) {
                                        echo hw_ad_sparkline_svg($spark, 'ember'); // phpcs:ignore
                                    } elseif ($is_unavailable) {
                                        echo '<span class="hw-ad-pulse-stat__empty-viz" aria-hidden="true"></span>'; // phpcs:ignore
                                    }
                                    ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <p class="hw-ad-pulse-insight">
                        <span class="hw-ad-pulse-insight__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('quill'); // phpcs:ignore ?></span>
                        <?php echo esc_html((string) ($data['insight'] ?? '')); ?>
                    </p>
                </article>

                <article class="hw-ad-card hw-ad-create-card">
                    <div class="hw-ad-create-card__bg" aria-hidden="true"></div>
                    <span class="hw-ad-create-card__deco" aria-hidden="true"><?php echo hw_author_dashboard_icon('quill'); // phpcs:ignore ?></span>
                    <div class="hw-ad-create-card__content">
                        <div>
                            <h2 class="hw-ad-create-card__title"><?php esc_html_e('Create a New Story', 'default'); ?></h2>
                            <p class="hw-ad-create-card__subtitle"><?php esc_html_e('Start a new serial, draft a premise, or bring another world to life.', 'default'); ?></p>
                        </div>
                        <div class="hw-ad-create-card__actions">
                            <a class="hw-ad-create-card__btn" href="<?php echo esc_url($new_story_url); ?>">
                                <span aria-hidden="true">+</span>
                                <?php esc_html_e('Create New Story', 'default'); ?>
                            </a>
                            <p class="hw-ad-create-card__note"><?php esc_html_e('You can save it as draft before publishing.', 'default'); ?></p>
                        </div>
                    </div>
                </article>
            </section>

            <section class="hw-ad-kpi-row" aria-label="<?php esc_attr_e('Key metrics', 'default'); ?>">
                <?php
                $kpi_icon_map = [
                    'new_readers' => 'users',
                    'follow_conversion' => 'heart',
                    'avg_chapters' => 'layers',
                    'reviews' => 'star',
                    'fan_score' => 'fire',
                ];
                foreach ($kpis as $kpi) :
                    $kpi_key = (string) ($kpi['key'] ?? '');
                    $accent = (string) ($kpi['accent'] ?? 'ember');
                    $confidence = (string) ($kpi['confidence'] ?? 'unavailable');
                    $is_unavailable = !empty($kpi['unavailable']);
                    $confidence_tip = $confidence !== 'high' && $confidence !== 'unavailable'
                        ? hw_ad_confidence_label($confidence)
                        : ($confidence === 'unavailable' ? __('Not enough data yet', 'default') : '');
                    $kpi_icon = (string) ($kpi['icon'] ?? ($kpi_icon_map[$kpi_key] ?? 'chart'));
                    ?>
                    <article class="hw-ad-card hw-ad-kpi hw-ad-kpi--<?php echo esc_attr($accent); ?><?php echo $is_unavailable ? ' is-unavailable' : ''; ?><?php echo $confidence !== 'high' && $confidence !== 'unavailable' ? ' is-estimated' : ''; ?>">
                        <div class="hw-ad-kpi__glow" aria-hidden="true"></div>
                        <div class="hw-ad-kpi__top">
                            <span class="hw-ad-kpi__icon-wrap" aria-hidden="true">
                                <?php echo hw_author_dashboard_icon($kpi_icon); // phpcs:ignore ?>
                            </span>
                            <?php if ($confidence_tip !== '' && !$is_unavailable) : ?>
                                <span class="hw-ad-kpi__confidence" title="<?php echo esc_attr($confidence_tip); ?>"><?php echo esc_html($confidence_tip); ?></span>
                            <?php endif; ?>
                        </div>
                        <span class="hw-ad-kpi__label"><?php echo esc_html((string) ($kpi['label'] ?? '')); ?></span>
                        <strong class="hw-ad-kpi__value"><?php echo esc_html((string) ($kpi['value'] ?? __('N/A', 'default'))); ?></strong>
                        <span class="hw-ad-kpi__sub"><?php echo esc_html((string) ($kpi['sub'] ?? '')); ?></span>
                        <?php if (!empty($kpi['delta'])) : ?>
                            <span class="hw-ad-kpi__delta<?php echo !empty($kpi['delta_is_label']) ? ' is-label' : ' is-up'; ?>">
                                <?php echo esc_html((string) $kpi['delta']); ?>
                            </span>
                        <?php endif; ?>
                        <div class="hw-ad-kpi__spark-wrap">
                            <?php
                            $kpi_spark = (array) ($kpi['sparkline'] ?? []);
                            if (!empty($kpi_spark)) {
                                echo hw_ad_sparkline_svg($kpi_spark, $accent); // phpcs:ignore
                            } elseif ($is_unavailable) {
                                echo '<span class="hw-ad-kpi__empty-viz" aria-hidden="true"></span>'; // phpcs:ignore
                            }
                            ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>

            <section class="hw-ad-analytics hw-ad-main-grid" aria-label="<?php esc_attr_e('Analytics', 'default'); ?>">
                <div class="hw-ad-analytics__main">
                    <article class="hw-ad-card hw-ad-panel hw-ad-momentum-chart">
                        <header class="hw-ad-panel__head hw-ad-panel__head--split">
                            <h2><?php esc_html_e('Momentum Over Time', 'default'); ?></h2>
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

                    <article class="hw-ad-card hw-ad-panel hw-ad-stories-table">
                        <header class="hw-ad-panel__head">
                            <h2><?php esc_html_e('Top Stories at a Glance', 'default'); ?></h2>
                        </header>
                        <div class="hw-ad-stories-table__wrap">
                            <?php if (empty($top_stories)) : ?>
                                <?php echo hw_ad_render_empty_state( // phpcs:ignore
                                    __('No stories yet. Create your first story to begin tracking performance.', 'default')
                                ); ?>
                            <?php else : ?>
                            <table class="hw-ad-stories-table">
                                <thead>
                                    <tr>
                                        <th scope="col"><?php esc_html_e('Story', 'default'); ?></th>
                                        <th scope="col"><?php esc_html_e('Momentum', 'default'); ?></th>
                                        <th scope="col"><?php esc_html_e('Retention', 'default'); ?></th>
                                        <th scope="col"><?php esc_html_e('Readers', 'default'); ?></th>
                                        <th scope="col"><?php esc_html_e('Views', 'default'); ?></th>
                                        <th scope="col"><?php esc_html_e('Trend', 'default'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($top_stories as $story) : ?>
                                        <tr>
                                            <td>
                                                <a class="hw-ad-stories-table__story" href="<?php echo esc_url((string) ($story['url'] ?? '#')); ?>">
                                                    <span class="hw-ad-stories-table__thumb<?php echo empty($story['thumb']) ? ' is-empty' : ''; ?>">
                                                        <?php if (!empty($story['thumb'])) : ?>
                                                            <img src="<?php echo esc_url((string) $story['thumb']); ?>" alt="" loading="lazy" width="32" height="44" />
                                                        <?php endif; ?>
                                                    </span>
                                                    <span>
                                                        <strong><?php echo esc_html((string) ($story['title'] ?? '')); ?></strong>
                                                        <small><?php echo esc_html((string) ($story['genre'] ?? '')); ?></small>
                                                    </span>
                                                </a>
                                            </td>
                                            <td>
                                                <?php if (($story['score'] ?? null) !== null) : ?>
                                                <span class="hw-ad-momentum-pill hw-ad-momentum-pill--<?php echo esc_attr(sanitize_html_class(strtolower((string) ($story['momentum'] ?? 'medium')))); ?>">
                                                    <?php echo esc_html((string) ($story['momentum'] ?? '')); ?>
                                                    <em><?php echo esc_html((string) (int) $story['score']); ?></em>
                                                </span>
                                                <?php else : ?>
                                                    <?php echo esc_html((string) ($story['momentum'] ?? __('N/A', 'default'))); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo esc_html((string) ($story['retention'] ?? __('N/A', 'default'))); ?></td>
                                            <td><?php echo esc_html((string) ($story['readers'] ?? __('N/A', 'default'))); ?></td>
                                            <td><?php echo esc_html((string) ($story['views'] ?? __('N/A', 'default'))); ?></td>
                                            <td class="hw-ad-stories-table__trend">
                                                <?php
                                                $story_spark = (array) ($story['sparkline'] ?? []);
                                                if (!empty($story_spark)) {
                                                    echo hw_ad_sparkline_svg($story_spark, 'ember'); // phpcs:ignore
                                                } else {
                                                    echo esc_html('—');
                                                }
                                                ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php endif; ?>
                        </div>
                    </article>
                </div>

                <aside class="hw-ad-analytics__side">
                    <article class="hw-ad-card hw-ad-panel hw-ad-revenue">
                        <header class="hw-ad-panel__head hw-ad-panel__head--split">
                            <div class="hw-ad-panel__head-copy">
                                <h2><?php esc_html_e('Revenue Snapshot', 'default'); ?></h2>
                                <?php if (!empty($revenue['is_dummy'])) : ?>
                                    <span class="hw-ad-panel__demo-pill"><?php esc_html_e('Demo data', 'default'); ?></span>
                                <?php endif; ?>
                            </div>
                            <a class="hw-ad-panel__link" href="<?php echo esc_url(hw_author_dashboard_panel_url('monetization')); ?>"><?php esc_html_e('View monetization →', 'default'); ?></a>
                        </header>
                        <?php
                        $rev_total = $revenue['total'] ?? null;
                        $rev_available = !empty($revenue['available']) || (is_numeric($rev_total) && (float) $rev_total > 0);
                        ?>
                        <div class="hw-ad-revenue__total">
                            <span class="hw-ad-revenue__label"><?php esc_html_e('Total Estimated Earnings', 'default'); ?></span>
                            <strong><?php
                            if ($rev_available) {
                                echo esc_html('$' . number_format_i18n((float) $rev_total, 2));
                            } else {
                                echo esc_html((string) ($revenue['empty_message'] ?? __('No revenue data yet.', 'default')));
                            }
                            ?></strong>
                            <?php if ($rev_available && !empty($revenue['delta'])) : ?>
                                <span class="hw-ad-revenue__delta is-up"><?php echo esc_html((string) $revenue['delta']); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($rev_available && !empty($revenue['breakdown'])) : ?>
                        <div class="hw-ad-revenue__breakdown">
                            <?php foreach ((array) $revenue['breakdown'] as $row) : ?>
                                <div class="hw-ad-revenue__item">
                                    <span><?php echo esc_html((string) ($row['label'] ?? '')); ?></span>
                                    <strong><?php echo esc_html((string) ($row['value'] ?? '')); ?></strong>
                                    <?php if (!empty($row['delta'])) : ?>
                                        <em class="is-up"><?php echo esc_html((string) $row['delta']); ?></em>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        <div class="hw-ad-revenue__chart">
                            <?php
                            $rev_chart_values = hw_ad_revenue_chart_values($revenue);
                            if (hw_ad_has_enough_series_data($rev_chart_values)) {
                                echo hw_ad_line_chart_svg(array_map('intval', $rev_chart_values), 'green'); // phpcs:ignore
                            } elseif (!$rev_available) {
                                echo hw_ad_render_empty_state(__('No revenue data yet.', 'default'), 'hw-ad-empty-state--chart'); // phpcs:ignore
                            }
                            ?>
                        </div>
                    </article>

                    <div class="hw-ad-side-duo">
                        <article class="hw-ad-card hw-ad-panel hw-ad-insights">
                            <header class="hw-ad-panel__head hw-ad-panel__head--split">
                                <h2><?php esc_html_e('Insights', 'default'); ?></h2>
                                <a class="hw-ad-panel__link" href="<?php echo esc_url($studio_url . '#insights'); ?>"><?php esc_html_e('View all insights', 'default'); ?></a>
                            </header>
                            <ul class="hw-ad-insights__list">
                                <?php if (empty($insights)) : ?>
                                    <li class="hw-ad-insight-row">
                                        <span class="hw-ad-insight-row__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('info'); // phpcs:ignore ?></span>
                                        <span class="hw-ad-insight-text"><?php esc_html_e('No insights yet. Hearthwrite will generate recommendations once your stories receive more reader activity.', 'default'); ?></span>
                                    </li>
                                <?php else : ?>
                                    <?php foreach ($insights as $insight) : ?>
                                        <li class="hw-ad-insight-row">
                                            <span class="hw-ad-insight-row__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('info'); // phpcs:ignore ?></span>
                                            <span class="hw-ad-insight-text"><?php echo esc_html((string) $insight); ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </ul>
                        </article>

                        <article class="hw-ad-card hw-ad-panel hw-ad-activity">
                            <header class="hw-ad-panel__head">
                                <h2><?php esc_html_e('Recent Activity', 'default'); ?></h2>
                            </header>
                            <div class="hw-ad-activity__scroll">
                                <ul class="hw-ad-activity__list hw-ad-recent-activity-list">
                                <?php if (empty($activity)) : ?>
                                    <li class="hw-ad-activity-row">
                                        <span class="hw-ad-activity-row__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('comment'); // phpcs:ignore ?></span>
                                        <div class="hw-ad-activity-row__body">
                                            <p class="hw-ad-activity-text"><?php esc_html_e('No recent activity yet.', 'default'); ?></p>
                                        </div>
                                    </li>
                                <?php else : ?>
                                    <?php foreach ($activity as $item) : ?>
                                        <li class="hw-ad-activity-row">
                                            <span class="hw-ad-activity-row__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon((string) ($item['icon'] ?? 'comment')); // phpcs:ignore ?></span>
                                            <div class="hw-ad-activity-row__body">
                                                <p class="hw-ad-activity-text"><?php echo esc_html((string) ($item['text'] ?? '')); ?></p>
                                                <?php if (!empty($item['time'])) : ?>
                                                    <time class="hw-ad-activity-row__time"><?php echo esc_html((string) $item['time']); ?></time>
                                                <?php endif; ?>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                </ul>
                            </div>
                            <footer class="hw-ad-activity__footer">
                                <a class="hw-ad-panel__link" href="<?php echo esc_url(hw_author_dashboard_panel_url('community')); ?>"><?php esc_html_e('View all activity →', 'default'); ?></a>
                            </footer>
                        </article>
                    </div>
                </aside>
            </section>

            <section class="hw-ad-card hw-ad-achievements" aria-label="<?php esc_attr_e('Achievements', 'default'); ?>">
                <header class="hw-ad-achievements__head">
                    <h2><?php echo esc_html((string) ($achievements['title'] ?? __('Achievements', 'default'))); ?></h2>
                    <p><?php echo esc_html((string) ($achievements['subtitle'] ?? __('Milestones will unlock as your stories grow.', 'default'))); ?></p>
                </header>
                <div class="hw-ad-achievements__path">
                    <?php foreach ((array) ($achievements['slots'] ?? []) as $slot) : ?>
                        <article class="hw-ad-achievement-slot<?php echo !empty($slot['next']) ? ' is-next' : ''; ?>">
                            <span class="hw-ad-achievement-slot__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('lock'); // phpcs:ignore ?></span>
                            <span class="hw-ad-achievement-slot__label"><?php echo esc_html((string) ($slot['label'] ?? '')); ?></span>
                        </article>
                    <?php endforeach; ?>
                </div>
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
