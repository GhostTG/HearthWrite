<?php
/**
 * Split module from HearthWriteAuthorDashboardAnalyticsRender.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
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
                    if ($active === 'chapters' && $story_id > 0) :
                        $scroll_funnels = is_array($ctx['chapter_scroll_funnels'] ?? null)
                            ? $ctx['chapter_scroll_funnels']
                            : (function_exists('hw_ad_analytics_chapter_scroll_funnels') ? hw_ad_analytics_chapter_scroll_funnels($story_id, $timeframe) : []);
                        if ($scroll_funnels !== []) :
                            ?>
                            <section class="lib-slab ap-card v6-c s12" data-hw-scroll-depth-funnel>
                                <div class="md-well">
                                    <header class="ap-h v6-h">
                                        <div class="ap-ht"><h3><?php esc_html_e('Scroll-Depth Funnel', 'default'); ?></h3></div>
                                    </header>
                                    <div class="ap-tbl-wrap">
                                        <table class="ap-tbl">
                                            <thead>
                                                <tr>
                                                    <th><?php esc_html_e('Chapter', 'default'); ?></th>
                                                    <th><?php esc_html_e('Opens', 'default'); ?></th>
                                                    <th>25%</th>
                                                    <th>50%</th>
                                                    <th>75%</th>
                                                    <th><?php esc_html_e('Complete', 'default'); ?></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($scroll_funnels as $row) :
                                                    $funnel = is_array($row['funnel'] ?? null) ? $row['funnel'] : null;
                                                    ?>
                                                    <tr>
                                                        <td><?php echo esc_html(sprintf(__('Ch. %1$d · %2$s', 'default'), (int) ($row['number'] ?? 0), (string) ($row['title'] ?? ''))); ?></td>
                                                        <td><?php echo esc_html(number_format_i18n((int) ($row['opens'] ?? 0))); ?></td>
                                                        <?php if ($funnel === null) : ?>
                                                            <td>—</td>
                                                            <td>—</td>
                                                            <td>—</td>
                                                            <td>—</td>
                                                        <?php else : ?>
                                                            <td>
                                                                <span><?php echo esc_html((string) $funnel['p25']); ?>%</span>
                                                                <?php echo hw_ad_an_track((float) $funnel['p25'], 'hu-info'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                            </td>
                                                            <td>
                                                                <span><?php echo esc_html((string) $funnel['p50']); ?>%</span>
                                                                <?php echo hw_ad_an_track((float) $funnel['p50'], 'hu-gold'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                            </td>
                                                            <td>
                                                                <span><?php echo esc_html((string) $funnel['p75']); ?>%</span>
                                                                <?php echo hw_ad_an_track((float) $funnel['p75'], 'hu-ember'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                            </td>
                                                            <td>
                                                                <span><?php echo esc_html((string) $funnel['complete']); ?>%</span>
                                                                <?php echo hw_ad_an_track((float) $funnel['complete'], 'hu-ok'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                            </td>
                                                        <?php endif; ?>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </section>
                            <?php
                        endif;
                    endif;
                    if ($active === 'reception' && $story_id > 0 && function_exists('hw_review_cards')) :
                        $reception_cards = hw_review_cards($story_id, 20, 'recent');
                        $reception_nonce = wp_create_nonce('hw_story_nonce');
                        $reception_ajax = admin_url('admin-ajax.php');
                        ?>
                        <section class="lib-slab ap-card v6-c s12" data-hw-reception-responses data-ajax="<?php echo esc_url($reception_ajax); ?>" data-nonce="<?php echo esc_attr($reception_nonce); ?>">
                            <div class="md-well">
                                <header class="ap-h v6-h">
                                    <div class="ap-ht"><h3><?php esc_html_e('Review Responses', 'default'); ?></h3></div>
                                </header>
                                <?php if ($reception_cards === []) : ?>
                                    <?php echo hw_ad_an_empty(__('No reviews yet.', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <?php else : ?>
                                    <ul class="ap-revs">
                                        <?php foreach ($reception_cards as $rcard) :
                                            $rid = (int) ($rcard['review_id'] ?? 0);
                                            $ruid = (int) ($rcard['user_id'] ?? 0);
                                            $rname = $ruid > 0 ? (string) get_the_author_meta('display_name', $ruid) : __('Hearthwrite Reader', 'default');
                                            $rtext = trim(wp_strip_all_tags((string) ($rcard['text'] ?? '')));
                                            $reply_html = trim((string) ($rcard['author_reply_html'] ?? ''));
                                            $reply_plain = trim(wp_strip_all_tags($reply_html));
                                            $reply_date = (string) ($rcard['author_reply_date_label'] ?? '');
                                            ?>
                                            <li data-hw-reception-review="<?php echo esc_attr((string) $rid); ?>">
                                                <div class="ap-rh">
                                                    <strong><?php echo esc_html($rname); ?></strong>
                                                    <b><?php echo esc_html(number_format_i18n((float) ($rcard['overall'] ?? 0), 1)); ?></b>
                                                    <span><?php echo esc_html((string) ($rcard['date_label'] ?? '')); ?></span>
                                                </div>
                                                <?php if ($rtext !== '') : ?>
                                                    <p><?php echo esc_html(wp_html_excerpt($rtext, 240, '…')); ?></p>
                                                <?php endif; ?>
                                                <div class="hw-review-author-reply" data-hw-author-reply-box<?php echo $reply_html === '' ? ' hidden' : ''; ?>>
                                                    <header class="hw-review-author-reply__head">
                                                        <strong><?php esc_html_e('Author response', 'default'); ?></strong>
                                                        <small data-hw-author-reply-date><?php echo esc_html($reply_date); ?></small>
                                                    </header>
                                                    <div class="hw-review-author-reply__body" data-hw-author-reply-body><?php echo $reply_html !== '' ? wpautop(wp_kses_post($reply_html)) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized via wp_kses_post ?></div>
                                                </div>
                                                <form class="hw-ad-review-reply-form" data-hw-review-reply-form data-review-id="<?php echo esc_attr((string) $rid); ?>">
                                                    <textarea class="hw-input" name="reply" rows="2" maxlength="1500" placeholder="<?php echo esc_attr__('Write an author response…', 'default'); ?>"><?php echo esc_textarea($reply_plain); ?></textarea>
                                                    <div class="hw-ad-community__report-actions">
                                                        <button type="submit" class="cbtn pri sm"><?php echo esc_html($reply_html !== '' ? __('Update response', 'default') : __('Reply', 'default')); ?></button>
                                                        <?php if ($reply_html !== '') : ?>
                                                            <button type="button" class="cbtn sm" data-hw-review-reply-delete data-review-id="<?php echo esc_attr((string) $rid); ?>"><?php esc_html_e('Delete response', 'default'); ?></button>
                                                        <?php endif; ?>
                                                        <button type="button" class="cbtn sm" data-hw-review-dispute data-review-id="<?php echo esc_attr((string) $rid); ?>"><?php esc_html_e('Dispute', 'default'); ?></button>
                                                        <span class="hw-ad-community__status" data-hw-review-reply-status role="status"></span>
                                                    </div>
                                                </form>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </section>
                        <script>
                        (function () {
                          var box = document.querySelector('[data-hw-reception-responses]');
                          if (!box || box.getAttribute('data-bound') === '1') return;
                          box.setAttribute('data-bound', '1');
                          var ajax = box.getAttribute('data-ajax') || '';
                          var nonce = box.getAttribute('data-nonce') || '';
                          function post(action, fields) {
                            var fd = new FormData();
                            fd.append('action', action);
                            fd.append('nonce', nonce);
                            Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k]); });
                            return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
                          }
                          box.addEventListener('submit', function (e) {
                            var form = e.target.closest('[data-hw-review-reply-form]');
                            if (!form) return;
                            e.preventDefault();
                            var rid = form.getAttribute('data-review-id') || '0';
                            var ta = form.querySelector('textarea[name="reply"]');
                            var status = form.querySelector('[data-hw-review-reply-status]');
                            var btn = form.querySelector('[type="submit"]');
                            var reply = ta ? String(ta.value || '').trim() : '';
                            if (!reply) return;
                            if (btn) btn.disabled = true;
                            post('hw_author_reply_review', { review_id: rid, reply: reply }).then(function (json) {
                              if (btn) btn.disabled = false;
                              if (!(json && json.success && json.data)) {
                                if (status) status.textContent = (json && json.data && json.data.message) || 'Could not save response.';
                                return;
                              }
                              var li = form.closest('[data-hw-reception-review]');
                              if (li) {
                                var rbox = li.querySelector('[data-hw-author-reply-box]');
                                var rbody = li.querySelector('[data-hw-author-reply-body]');
                                var rdate = li.querySelector('[data-hw-author-reply-date]');
                                if (rbody) rbody.textContent = reply;
                                if (rdate) rdate.textContent = json.data.date_label || '';
                                if (rbox) rbox.hidden = false;
                              }
                              if (btn) btn.textContent = 'Update response';
                              if (status) status.textContent = 'Saved.';
                            }).catch(function () {
                              if (btn) btn.disabled = false;
                              if (status) status.textContent = 'Network error.';
                            });
                          });
                          box.addEventListener('click', function (e) {
                            var delBtn = e.target.closest('[data-hw-review-reply-delete]');
                            if (delBtn) {
                              e.preventDefault();
                              var rid = delBtn.getAttribute('data-review-id') || '0';
                              var li = delBtn.closest('[data-hw-reception-review]');
                              var status = li ? li.querySelector('[data-hw-review-reply-status]') : null;
                              delBtn.disabled = true;
                              post('hw_author_reply_review', { review_id: rid, delete: '1' }).then(function (json) {
                                delBtn.disabled = false;
                                if (!(json && json.success)) {
                                  if (status) status.textContent = (json && json.data && json.data.message) || 'Could not delete response.';
                                  return;
                                }
                                if (li) {
                                  var rbox = li.querySelector('[data-hw-author-reply-box]');
                                  var rbody = li.querySelector('[data-hw-author-reply-body]');
                                  var ta = li.querySelector('textarea[name="reply"]');
                                  if (rbody) rbody.textContent = '';
                                  if (rbox) rbox.hidden = true;
                                  if (ta) ta.value = '';
                                }
                                delBtn.remove();
                                if (status) status.textContent = 'Deleted.';
                              }).catch(function () {
                                delBtn.disabled = false;
                              });
                              return;
                            }
                            var dispBtn = e.target.closest('[data-hw-review-dispute]');
                            if (dispBtn) {
                              e.preventDefault();
                              var rid2 = dispBtn.getAttribute('data-review-id') || '0';
                              var li2 = dispBtn.closest('[data-hw-reception-review]');
                              var status2 = li2 ? li2.querySelector('[data-hw-review-reply-status]') : null;
                              dispBtn.disabled = true;
                              post('hw_author_dispute_review', { review_id: rid2 }).then(function (json) {
                                if (!(json && json.success)) {
                                  dispBtn.disabled = false;
                                  if (status2) status2.textContent = (json && json.data && json.data.message) || 'Could not submit dispute.';
                                  return;
                                }
                                dispBtn.textContent = 'Disputed';
                                if (status2) status2.textContent = json.data && json.data.already_open ? 'Dispute already open.' : 'Dispute queued.';
                              }).catch(function () {
                                dispBtn.disabled = false;
                              });
                            }
                          });
                        })();
                        </script>
                    <?php endif;
                endif; ?>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

