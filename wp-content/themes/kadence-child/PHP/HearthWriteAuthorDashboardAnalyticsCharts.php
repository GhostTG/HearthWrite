<?php
/**
 * Studio Analytics — clay SVG charts and the chapter/session row builders.
 *
 * Strokes and fills are CSS classes on clay tokens. No Chart.js, no map library.
 *
 * @see docs/author-dashboard.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_analytics_num')) {
    function hw_ad_analytics_num(float $n): string {
        return (string) round($n, 2);
    }
}

if (!function_exists('hw_ad_analytics_delta_class')) {
    function hw_ad_analytics_delta_class(string $direction): string {
        if ($direction === 'up') {
            return 'ap-up';
        }
        if ($direction === 'down') {
            return 'ap-dn';
        }
        return 'ap-flat';
    }
}

if (!function_exists('hw_ad_analytics_rankings_public_url')) {
    function hw_ad_analytics_rankings_public_url(string $category = ''): string {
        if (function_exists('hw_home_rankings_url')) {
            return hw_home_rankings_url(sanitize_key($category));
        }
        return function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('collections', '/collections/')
            : home_url('/collections/');
    }
}

if (!function_exists('hw_ad_analytics_link_arrow')) {
    function hw_ad_analytics_link_arrow(): string {
        return '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg>';
    }
}

if (!function_exists('hw_ad_analytics_axis')) {
    /**
     * @return array{lo:float,hi:float,ticks:list<float>}
     */
    function hw_ad_analytics_axis(float $min, float $max, bool $percent): array {
        if ($percent) {
            return ['lo' => 0.0, 'hi' => 100.0, 'ticks' => [0.0, 25.0, 50.0, 75.0, 100.0]];
        }
        if ($max < $min) {
            $swap = $min;
            $min = $max;
            $max = $swap;
        }
        if ($max <= $min) {
            $max = $min + 1.0;
        }
        $lo = ($min >= 0.0 && $min <= $max * 0.5) ? 0.0 : $min;
        $span = max(0.001, $max - $lo);
        $raw = $span / 3.0;
        $mag = pow(10, floor(log10(max(0.001, $raw))));
        $norm = $raw / $mag;
        if ($norm <= 1) {
            $nice = 1.0;
        } elseif ($norm <= 2) {
            $nice = 2.0;
        } elseif ($norm <= 5) {
            $nice = 5.0;
        } else {
            $nice = 10.0;
        }
        $step = $nice * $mag;
        $start = floor($lo / $step) * $step;
        if ($start < 0.0 && $lo >= 0.0) {
            $start = 0.0;
        }
        $end = $start;
        $ticks = [];
        for ($i = 0; $i < 6; $i++) {
            $ticks[] = $start + ($step * $i);
            $end = $start + ($step * $i);
            if ($end >= $max) {
                break;
            }
        }
        if ($end < $max) {
            $end += $step;
            $ticks[] = $end;
        }
        return ['lo' => $start, 'hi' => max($end, $start + $step), 'ticks' => $ticks];
    }
}

if (!function_exists('hw_ad_analytics_smooth_d')) {
    /**
     * @param list<float> $xs
     * @param list<float> $ys
     */
    function hw_ad_analytics_smooth_d(array $xs, array $ys): string {
        $n = count($xs);
        if ($n === 0 || $n !== count($ys)) {
            return '';
        }
        $d = 'M' . hw_ad_analytics_num($xs[0]) . ',' . hw_ad_analytics_num($ys[0]);
        for ($i = 0; $i < $n - 1; $i++) {
            $x0 = $xs[max(0, $i - 1)];
            $y0 = $ys[max(0, $i - 1)];
            $x1 = $xs[$i];
            $y1 = $ys[$i];
            $x2 = $xs[$i + 1];
            $y2 = $ys[$i + 1];
            $x3 = $xs[min($n - 1, $i + 2)];
            $y3 = $ys[min($n - 1, $i + 2)];
            $c1y = min(100.0, max(0.0, $y1 + (($y2 - $y0) / 6)));
            $c2y = min(100.0, max(0.0, $y2 - (($y3 - $y1) / 6)));
            $d .= ' C' . hw_ad_analytics_num($x1 + (($x2 - $x0) / 6))
                . ',' . hw_ad_analytics_num($c1y)
                . ' ' . hw_ad_analytics_num($x2 - (($x3 - $x1) / 6))
                . ',' . hw_ad_analytics_num($c2y)
                . ' ' . hw_ad_analytics_num($x2)
                . ',' . hw_ad_analytics_num($y2);
        }
        return $d;
    }
}

if (!function_exists('hw_ad_analytics_tick_label')) {
    function hw_ad_analytics_tick_label(float $tick, bool $percent): string {
        if ($percent) {
            return number_format_i18n($tick, 0) . '%';
        }
        if (abs($tick) >= 10 || abs($tick - round($tick)) < 0.05) {
            return number_format_i18n((int) round($tick));
        }
        return number_format_i18n($tick, 1);
    }
}

if (!function_exists('hw_ad_analytics_chart_empty')) {
    function hw_ad_analytics_chart_empty(string $message): string {
        return '<p class="hw-an-empty">' . esc_html($message) . '</p>';
    }
}

if (!function_exists('hw_ad_analytics_area_chart')) {
    /**
     * Clay area/line chart. Y labels and the x row are HTML so type stays DM Sans.
     *
     * @param list<array{label:string,value:float,tip?:string,mark?:string,mark_title?:string}> $points
     * @param array{aria:string,empty:string,hue?:string,modifier?:string,percent?:bool} $opts
     */
    function hw_ad_analytics_area_chart(array $points, array $opts): string {
        $empty = (string) ($opts['empty'] ?? __('Not enough data yet.', 'default'));
        if (count($points) < 2) {
            return hw_ad_analytics_chart_empty($empty);
        }
        $values = [];
        foreach ($points as $point) {
            $values[] = (float) $point['value'];
        }
        $percent = !empty($opts['percent']);
        $axis = hw_ad_analytics_axis(min($values), max($values), $percent);
        $span = max(0.001, $axis['hi'] - $axis['lo']);
        $n = count($points);
        $xs = [];
        $ys = [];
        foreach ($values as $i => $value) {
            $xs[] = ($i / ($n - 1)) * 100.0;
            $ys[] = 100.0 - ((($value - $axis['lo']) / $span) * 100.0);
        }
        $line = hw_ad_analytics_smooth_d($xs, $ys);
        $fill = $line . ' L100,100 L0,100 Z';
        $hue = sanitize_html_class((string) ($opts['hue'] ?? 'hu-gold'));
        $mod = sanitize_html_class((string) ($opts['modifier'] ?? ''));
        $y = '';
        foreach ($axis['ticks'] as $tick) {
            $top = 100.0 - ((($tick - $axis['lo']) / $span) * 100.0);
            $y .= '<span style="top:' . esc_attr(hw_ad_analytics_num($top)) . '%">' . esc_html(hw_ad_analytics_tick_label($tick, $percent)) . '</span>';
        }
        $grid = '';
        foreach ($axis['ticks'] as $tick) {
            $gy = 100.0 - ((($tick - $axis['lo']) / $span) * 100.0);
            $grid .= '<line class="gl" x1="0" x2="100" y1="' . esc_attr(hw_ad_analytics_num($gy)) . '" y2="' . esc_attr(hw_ad_analytics_num($gy)) . '"/>';
        }
        $marks = '';
        $hits = '';
        foreach ($points as $i => $point) {
            $left = hw_ad_analytics_num($xs[$i]);
            $top = hw_ad_analytics_num($ys[$i]);
            $tip = (string) ($point['tip'] ?? ((string) $point['label'] . ' · ' . hw_ad_analytics_tick_label((float) $point['value'], $percent)));
            $hits .= '<span class="ap-hit" style="left:' . esc_attr($left) . '%;top:' . esc_attr($top) . '%"><span class="ap-tip">' . esc_html($tip) . '</span></span>';
            $mark = (string) ($point['mark'] ?? '');
            if ($mark !== '') {
                $marks .= '<i class="ap-ev ' . esc_attr(sanitize_html_class($mark)) . '" style="left:' . esc_attr($left) . '%;top:' . esc_attr($top) . '%" title="' . esc_attr((string) ($point['mark_title'] ?? '')) . '"></i>';
            }
        }
        $step = max(1, (int) floor($n / 6));
        $x = '';
        foreach ($points as $i => $point) {
            if ($i % $step !== 0 && $i !== $n - 1) {
                continue;
            }
            $x .= '<span style="left:' . esc_attr(hw_ad_analytics_num($xs[$i])) . '%">' . esc_html((string) $point['label']) . '</span>';
        }
        $class = trim('ap-ch ' . $hue . ' ' . $mod);
        return '<div class="' . esc_attr($class) . '" role="img" aria-label="' . esc_attr((string) $opts['aria']) . '">'
            . '<div class="ap-y">' . $y . '</div>'
            . '<div class="ap-plot"><svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">'
            . $grid
            . '<path class="fl" d="' . esc_attr($fill) . '"/>'
            . '<path class="ln" d="' . esc_attr($line) . '"/>'
            . '</svg>' . $marks . $hits . '</div>'
            . '<div class="ap-x">' . $x . '</div></div>';
    }
}

if (!function_exists('hw_ad_analytics_share_chart')) {
    /**
     * 100% stacked split: lower band is the share, upper band is the remainder.
     *
     * @param list<array{label:string,share:float,tip:string}> $points
     */
    function hw_ad_analytics_share_chart(array $points, string $aria, string $empty): string {
        $signal = false;
        foreach ($points as $point) {
            if ((float) $point['share'] > 0.0) {
                $signal = true;
                break;
            }
        }
        if (!$signal || count($points) < 2) {
            return hw_ad_analytics_chart_empty($empty);
        }
        $n = count($points);
        $xs = [];
        $ys = [];
        foreach ($points as $i => $point) {
            $share = max(0.0, min(100.0, (float) $point['share']));
            $xs[] = ($i / ($n - 1)) * 100.0;
            $ys[] = 100.0 - $share;
        }
        $line = hw_ad_analytics_smooth_d($xs, $ys);
        $lower = $line . ' L100,100 L0,100 Z';
        $y = '';
        foreach ([0.0, 25.0, 50.0, 75.0, 100.0] as $tick) {
            $y .= '<span style="top:' . esc_attr(hw_ad_analytics_num(100.0 - $tick)) . '%">' . esc_html(number_format_i18n($tick, 0) . '%') . '</span>';
        }
        $grid = '';
        foreach ([0.0, 25.0, 50.0, 75.0, 100.0] as $tick) {
            $gy = 100.0 - $tick;
            $grid .= '<line class="gl" x1="0" x2="100" y1="' . esc_attr(hw_ad_analytics_num($gy)) . '" y2="' . esc_attr(hw_ad_analytics_num($gy)) . '"/>';
        }
        $hits = '';
        foreach ($points as $i => $point) {
            $hits .= '<span class="ap-hit" style="left:' . esc_attr(hw_ad_analytics_num($xs[$i])) . '%;top:' . esc_attr(hw_ad_analytics_num($ys[$i])) . '%"><span class="ap-tip">' . esc_html((string) $point['tip']) . '</span></span>';
        }
        $step = max(1, (int) floor($n / 5));
        $x = '';
        foreach ($points as $i => $point) {
            if ($i % $step !== 0 && $i !== $n - 1) {
                continue;
            }
            $x .= '<span style="left:' . esc_attr(hw_ad_analytics_num($xs[$i])) . '%">' . esc_html((string) $point['label']) . '</span>';
        }
        return '<div class="ap-ch ap-ch--share" role="img" aria-label="' . esc_attr($aria) . '">'
            . '<div class="ap-y">' . $y . '</div>'
            . '<div class="ap-plot"><svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">'
            . $grid
            . '<rect class="fl fl-ret" x="0" y="0" width="100" height="100"/>'
            . '<path class="fl fl-new" d="' . esc_attr($lower) . '"/>'
            . '<path class="ln" d="' . esc_attr($line) . '"/>'
            . '</svg>' . $hits . '</div>'
            . '<div class="ap-x">' . $x . '</div></div>';
    }
}

if (!function_exists('hw_ad_analytics_sparkline')) {
    /**
     * @param list<int|float> $points
     */
    function hw_ad_analytics_sparkline(array $points, string $variant = 'info'): string {
        $vals = array_values(array_map('floatval', $points));
        if (count($vals) < 2) {
            return '';
        }
        $min = min($vals);
        $max = max($vals);
        if ($max <= $min) {
            $max = $min + 1.0;
        }
        $n = count($vals);
        $xs = [];
        $ys = [];
        foreach ($vals as $i => $value) {
            $xs[] = ($i / ($n - 1)) * 100.0;
            $ys[] = 90.0 - ((($value - $min) / ($max - $min)) * 80.0);
        }
        $hue = sanitize_html_class($variant);
        return '<div class="ap-spark ' . esc_attr($hue) . '" aria-hidden="true"><svg viewBox="0 0 100 100" preserveAspectRatio="none"><path d="' . esc_attr(hw_ad_analytics_smooth_d($xs, $ys)) . '"/></svg></div>';
    }
}

if (!function_exists('hw_ad_analytics_donut')) {
    /**
     * @param list<array{value:float,hue:string}> $slices
     */
    function hw_ad_analytics_donut(array $slices): string {
        $total = 0.0;
        foreach ($slices as $slice) {
            $total += max(0.0, (float) $slice['value']);
        }
        if ($total <= 0.0) {
            return '';
        }
        $r = 32.0;
        $c = 2 * M_PI * $r;
        $offset = 0.0;
        $rings = '<circle class="trk" cx="50" cy="50" r="32"/>';
        foreach ($slices as $slice) {
            $value = max(0.0, (float) $slice['value']);
            if ($value <= 0.0) {
                continue;
            }
            $len = ($value / $total) * $c;
            $rings .= '<circle class="val ' . esc_attr(sanitize_html_class((string) $slice['hue'])) . '" cx="50" cy="50" r="32" stroke-dasharray="' . esc_attr(hw_ad_analytics_num($len) . ' ' . hw_ad_analytics_num($c)) . '" stroke-dashoffset="' . esc_attr(hw_ad_analytics_num(-$offset)) . '"/>';
            $offset += $len;
        }
        return '<div class="ap-donut"><svg viewBox="0 0 100 100" aria-hidden="true">' . $rings . '</svg></div>';
    }
}

if (!function_exists('hw_ad_analytics_ring')) {
    function hw_ad_analytics_ring(?float $score, string $hue): string {
        $c = 2 * M_PI * 38.0;
        $val = '';
        if ($score !== null) {
            $len = max(0.0, min(100.0, $score)) / 100.0 * $c;
            $val = '<circle class="val ' . esc_attr(sanitize_html_class($hue)) . '" cx="50" cy="50" r="38" stroke-dasharray="' . esc_attr(hw_ad_analytics_num($len) . ' ' . hw_ad_analytics_num($c)) . '" transform="rotate(-90 50 50)"/>';
        }
        return '<svg class="v7-ring" viewBox="0 0 100 100" aria-hidden="true"><circle class="trk" cx="50" cy="50" r="38"/>' . $val . '</svg>';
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
