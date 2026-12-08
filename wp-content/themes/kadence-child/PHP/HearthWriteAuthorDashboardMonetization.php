<?php
/**
 * Studio Monetization data. Clay markup is HearthWriteAuthorDashboardMonetizationRender.php.
 *
 * Ledger reads stay on the Embers table. Payout spends are entry_type spend with
 * reason payout (hw_embers_spend). A reversed payout (key + ":reverse") is skipped.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_author_dashboard_monetization_fee_rows')) {
    /**
     * @return list<array{label:string,bps:int}>
     */
    function hw_author_dashboard_monetization_fee_rows(): array {
        return [
            [
                'label' => __('Tips', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_tips') ? (int) hw_monetization_fee_bps_tips() : 2000,
            ],
            [
                'label' => __('Jobs Board payout', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_jobs') ? (int) hw_monetization_fee_bps_jobs() : 1500,
            ],
            [
                'label' => __('Ad marketplace', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_ads') ? (int) hw_monetization_fee_bps_ads() : 3000,
            ],
            [
                'label' => __('Featured placement', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_featured') ? (int) hw_monetization_fee_bps_featured() : 3000,
            ],
            [
                'label' => __('Peer gifts', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_peer_embers') ? (int) hw_monetization_fee_bps_peer_embers() : 500,
            ],
            [
                'label' => __('Creator cash-out', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_payout') ? (int) hw_monetization_fee_bps_payout() : 500,
            ],
        ];
    }
}

if (!function_exists('hw_author_dashboard_monetization_stream_label')) {
    /**
     * @param string $stream
     */
    function hw_author_dashboard_monetization_stream_label(string $stream): string {
        $map = [
            'tips' => __('Tips', 'default'),
            'jobs' => __('Jobs Board', 'default'),
            'gifts' => __('Peer gifts', 'default'),
            'ads' => __('Campaign refunds', 'default'),
            'payouts' => __('Cash-outs', 'default'),
            'other' => __('Other', 'default'),
        ];
        $stream = sanitize_key($stream);
        return $map[$stream] ?? $map['other'];
    }
}

if (!function_exists('hw_author_dashboard_monetization_classify_entry')) {
    /**
     * @param string              $entry_type
     * @param array<string,mixed> $meta
     */
    function hw_author_dashboard_monetization_classify_entry(string $entry_type, array $meta): string {
        $type = sanitize_key($entry_type);
        $stream = sanitize_key((string) ($meta['stream'] ?? ''));
        $reason = sanitize_key((string) ($meta['reason'] ?? ''));
        if ($type === 'tip_credit' || $stream === 'tips') {
            return 'tips';
        }
        if ($type === 'escrow_release' || $stream === 'jobs' || $stream === 'callings') {
            return 'jobs';
        }
        if ($type === 'peer_receive') {
            return 'gifts';
        }
        if ($type === 'escrow_refund' && ($stream === 'ads' || $reason === 'campaign_cancel')) {
            return 'ads';
        }
        if ($type === 'payout' || ($type === 'spend' && $reason === 'payout')) {
            return 'payouts';
        }
        return 'other';
    }
}

if (!function_exists('hw_author_dashboard_monetization_ledger_rows')) {
    /**
     * Recent hard-Ember ledger rows for Studio (single-user, capped).
     *
     * @param int $user_id
     * @param int $limit
     * @return list<array<string,mixed>>
     */
    function hw_author_dashboard_monetization_ledger_rows(int $user_id, int $limit = 400): array {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('hw_embers_ledger_table')) {
            return [];
        }
        $tbl = hw_embers_ledger_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return [];
        }
        $limit = max(50, min(800, $limit));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT entry_type, amount_cents, meta_json, created_at, idempotency_key
             FROM %i
             WHERE account_id = %d
               AND account_type = %s
             ORDER BY id DESC
             LIMIT %d",
            $tbl,
            $user_id,
            defined('HW_EMBERS_ACCOUNT') ? HW_EMBERS_ACCOUNT : 'embers',
            $limit
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_author_dashboard_monetization_earnings')) {
    /**
     * @param int $user_id
     * @return array{
     *   lifetime:int,
     *   this_month:int,
     *   month_buckets:array{tips:int,jobs:int,gifts:int,remainder:array<string,int>},
     *   by_stream:array{tips:int,jobs:int,gifts:int,ads:int,other:int},
     *   payout_total:int,
     *   payouts:list<array{amount:int,created_at:string}>,
     *   tips:list<array{amount:int,created_at:string,story_id:int,story_title:string}>,
     *   months:list<array{key:string,label:string,earned:int,out:int}>,
     *   windows:array{earned:array{recent:int,previous:int},payout:array{recent:int,previous:int},tips:array{recent:int,previous:int}}
     * }
     */
    function hw_author_dashboard_monetization_earnings(int $user_id): array {
        $credit_types = ['tip_credit', 'escrow_release', 'peer_receive', 'escrow_refund'];
        $by_stream = ['tips' => 0, 'jobs' => 0, 'gifts' => 0, 'ads' => 0, 'other' => 0];
        $payout_total = 0;
        $payout_rows = [];
        $tip_rows = [];
        $month_in = [];
        $month_out = [];
        $month_tips = 0;
        $month_jobs = 0;
        $month_gifts = 0;
        $month_rest = [];
        $windows = [
            'earned' => ['recent' => 0, 'previous' => 0],
            'payout' => ['recent' => 0, 'previous' => 0],
            'tips' => ['recent' => 0, 'previous' => 0],
        ];
        $start = new DateTimeImmutable('first day of this month', wp_timezone());
        for ($i = 11; $i >= 0; $i--) {
            $key = $start->modify('-' . $i . ' months')->format('Y-m');
            $month_in[$key] = 0;
            $month_out[$key] = 0;
        }
        $this_month_key = $start->format('Y-m');
        $this_month = 0;
        $lifetime = 0;
        $rows = hw_author_dashboard_monetization_ledger_rows($user_id);
        $reversed = [];
        foreach ($rows as $row) {
            $key = (string) ($row['idempotency_key'] ?? '');
            if ($key !== '' && str_ends_with($key, ':reverse')) {
                $reversed[substr($key, 0, -strlen(':reverse'))] = true;
            }
        }
        $now = time();
        $cut_recent = $now - (30 * DAY_IN_SECONDS);
        $cut_prev = $now - (60 * DAY_IN_SECONDS);

        foreach ($rows as $row) {
            $type = sanitize_key((string) ($row['entry_type'] ?? ''));
            $amount = (int) ($row['amount_cents'] ?? 0);
            $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
            $meta = is_array($meta) ? $meta : [];
            $created = (string) ($row['created_at'] ?? '');
            $stamp = $created !== '' ? strtotime($created) : false;
            $month = ($stamp !== false) ? gmdate('Y-m', $stamp) : '';
            $stream = hw_author_dashboard_monetization_classify_entry($type, $meta);
            $key = (string) ($row['idempotency_key'] ?? '');
            $window = '';
            if ($stamp !== false && $stamp >= $cut_recent) {
                $window = 'recent';
            } elseif ($stamp !== false && $stamp >= $cut_prev) {
                $window = 'previous';
            }
            $in_window = ($window === 'recent' || $window === 'previous');

            if ($stream === 'payouts' && $amount > 0) {
                if ($key !== '' && isset($reversed[$key])) {
                    continue;
                }
                $payout_total += $amount;
                if (isset($month_out[$month])) {
                    $month_out[$month] += $amount;
                }
                if ($in_window) {
                    $windows['payout'][$window] += $amount;
                }
                if (count($payout_rows) < 12) {
                    $payout_rows[] = ['amount' => $amount, 'created_at' => $created];
                }
                continue;
            }

            if (in_array($type, $credit_types, true) && $amount > 0 && $stream !== 'ads') {
                $lifetime += $amount;
                if (isset($by_stream[$stream])) {
                    $by_stream[$stream] += $amount;
                } else {
                    $by_stream['other'] += $amount;
                }
                if (isset($month_in[$month])) {
                    $month_in[$month] += $amount;
                }
                if ($in_window) {
                    $windows['earned'][$window] += $amount;
                }
                if ($month === $this_month_key) {
                    $this_month += $amount;
                    if ($stream === 'tips') {
                        $month_tips += $amount;
                    } elseif ($stream === 'jobs') {
                        $month_jobs += $amount;
                    } elseif ($stream === 'gifts') {
                        $month_gifts += $amount;
                    } else {
                        $month_rest[$type] = (int) ($month_rest[$type] ?? 0) + $amount;
                    }
                }
                if ($stream === 'tips') {
                    if ($in_window) {
                        $windows['tips'][$window] += $amount;
                    }
                    if (count($tip_rows) < 12) {
                        $story_id = absint($meta['story_id'] ?? 0);
                        $tip_rows[] = [
                            'amount' => $amount,
                            'created_at' => $created,
                            'story_id' => $story_id,
                            'story_title' => $story_id > 0 ? (string) get_the_title($story_id) : '',
                        ];
                    }
                }
            }

            if ($type === 'spend' && isset($month_out[$month])) {
                $reason = sanitize_key((string) ($meta['reason'] ?? ''));
                if (in_array($reason, ['ad_campaign', 'ad_community'], true) || ($meta['stream'] ?? '') === 'ads') {
                    $month_out[$month] += $amount;
                }
            }
        }

        $months = [];
        foreach ($month_in as $key => $in) {
            $dt = DateTimeImmutable::createFromFormat('Y-m', $key);
            $months[] = [
                'key' => $key,
                'label' => $dt ? $dt->format('M') : $key,
                'earned' => (int) $in,
                'out' => (int) ($month_out[$key] ?? 0),
            ];
        }

        return [
            'lifetime' => $lifetime,
            'this_month' => $this_month,
            'month_buckets' => [
                'tips' => $month_tips,
                'jobs' => $month_jobs,
                'gifts' => $month_gifts,
                'remainder' => $month_rest,
            ],
            'by_stream' => $by_stream,
            'payout_total' => $payout_total,
            'payouts' => $payout_rows,
            'tips' => $tip_rows,
            'months' => $months,
            'windows' => $windows,
        ];
    }
}

if (!function_exists('hw_author_dashboard_monetization_published_stories')) {
    /**
     * @param int $user_id
     * @return list<array{id:int,title:string}>
     */
    function hw_author_dashboard_monetization_published_stories(int $user_id): array {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        $ids = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => 'publish',
            'posts_per_page' => 80,
            'fields' => 'ids',
            'no_found_rows' => true,
            'suppress_filters' => true,
        ]);
        $out = [];
        foreach ((array) $ids as $id) {
            $id = absint($id);
            $out[] = [
                'id' => $id,
                'title' => (string) get_the_title($id),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_author_dashboard_monetization_impression_windows')) {
    /**
     * Impression counts for the author's bids. Null when the table is missing.
     *
     * @param list<int> $bid_ids
     * @return array{recent:int,previous:int}|null
     */
    function hw_author_dashboard_monetization_impression_windows(array $bid_ids): ?array {
        global $wpdb;
        $ids = [];
        foreach ($bid_ids as $id) {
            $id = absint($id);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        if ($ids === [] || !function_exists('hw_marketplace_table')) {
            return ['recent' => 0, 'previous' => 0];
        }
        $table = hw_marketplace_table('hw_ad_impressions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return null;
        }
        $recent = gmdate('Y-m-d H:i:s', time() - (30 * DAY_IN_SECONDS));
        $previous = gmdate('Y-m-d H:i:s', time() - (60 * DAY_IN_SECONDS));
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT
                SUM(CASE WHEN created_at >= %s THEN 1 ELSE 0 END) AS recent,
                SUM(CASE WHEN created_at >= %s AND created_at < %s THEN 1 ELSE 0 END) AS previous
             FROM %i
             WHERE bid_id IN (" . implode(',', array_fill(0, count($ids), '%d')) . ")",
            ...array_merge([$recent, $previous, $recent, $table], $ids)
        ), ARRAY_A);
        if (!is_array($row)) {
            return ['recent' => 0, 'previous' => 0];
        }
        return [
            'recent' => (int) ($row['recent'] ?? 0),
            'previous' => (int) ($row['previous'] ?? 0),
        ];
    }
}

if (!function_exists('hw_author_dashboard_monetization_bars')) {
    /**
     * Grouped 12-month bars. Axis math is the Analytics helper.
     *
     * @param list<array<string,mixed>> $months
     */
    function hw_author_dashboard_monetization_bars(array $months, string $aria, bool $grouped = true): string {
        $empty = __('No earnings in the last 12 months.', 'default');
        $max = 0.0;
        $has = false;
        foreach ($months as $month) {
            $earned = (float) ($month['earned'] ?? 0);
            $out = (float) ($month['out'] ?? 0);
            if ($earned > 0.0 || $out > 0.0) {
                $has = true;
            }
            $max = max($max, $earned, $out);
        }
        if (!$has || !function_exists('hw_ad_analytics_axis') || !function_exists('hw_ad_analytics_num')) {
            return function_exists('hw_ad_analytics_chart_empty')
                ? hw_ad_analytics_chart_empty($empty)
                : '<p class="hw-studio-empty">' . esc_html($empty) . '</p>';
        }
        $axis = hw_ad_analytics_axis(0.0, $max, false);
        $span = max(0.001, $axis['hi'] - $axis['lo']);
        $n = max(1, count($months));
        $slot = 100.0 / $n;
        $bar = $slot * 0.28;
        $y = '';
        $grid = '';
        foreach ($axis['ticks'] as $tick) {
            $top = 100.0 - ((($tick - $axis['lo']) / $span) * 100.0);
            $label = function_exists('hw_ad_analytics_tick_label')
                ? hw_ad_analytics_tick_label($tick, false)
                : (string) $tick;
            $y .= '<span style="top:' . esc_attr(hw_ad_analytics_num($top)) . '%">' . esc_html($label) . '</span>';
            $grid .= '<line class="gl" x1="0" x2="100" y1="' . esc_attr(hw_ad_analytics_num($top)) . '" y2="' . esc_attr(hw_ad_analytics_num($top)) . '"/>';
        }
        $rects = '';
        $x = '';
        $last = $n - 1;
        foreach ($months as $i => $month) {
            $earned = (float) ($month['earned'] ?? 0);
            $out = (float) ($month['out'] ?? 0);
            $cx = ($i + 0.5) * $slot;
            $pair = $grouped
                ? [
                    ['value' => $earned, 'class' => 'hw-mono-bar' . ($i === $last ? ' is-now' : ''), 'x' => $cx - $bar - 0.4],
                    ['value' => $out, 'class' => 'hw-mono-bar is-out', 'x' => $cx + 0.4],
                ]
                : [
                    ['value' => $earned, 'class' => 'hw-mono-bar' . ($i === $last ? ' is-now' : ''), 'x' => $cx - ($bar / 2)],
                ];
            foreach ($pair as $bar_row) {
                $height = (($bar_row['value'] - $axis['lo']) / $span) * 100.0;
                $height = max(0.0, min(100.0, $height));
                if ($height <= 0.0) {
                    continue;
                }
                $rects .= '<rect class="' . esc_attr($bar_row['class']) . '" x="' . esc_attr(hw_ad_analytics_num($bar_row['x'])) . '" y="' . esc_attr(hw_ad_analytics_num(100.0 - $height)) . '" width="' . esc_attr(hw_ad_analytics_num($bar)) . '" height="' . esc_attr(hw_ad_analytics_num($height)) . '"/>';
            }
            $x .= '<span>' . esc_html((string) ($month['label'] ?? '')) . '</span>';
        }
        return '<div class="ap-ch hw-mono-ch" role="img" aria-label="' . esc_attr($aria) . '">'
            . '<div class="ap-y">' . $y . '</div>'
            . '<div class="ap-plot"><svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">' . $grid . $rects . '</svg></div>'
            . '<div class="ap-x hw-mono-x">' . $x . '</div></div>';
    }
}

$hw_mono_render = __DIR__ . '/HearthWriteAuthorDashboardMonetizationRender.php';
if (is_readable($hw_mono_render)) {
    require_once $hw_mono_render;
}

add_filter('hw_author_dashboard_total_revenue', static function ($total, $story_ids) {
    $user_id = get_current_user_id();
    if ($user_id <= 0 || !function_exists('hw_author_dashboard_monetization_earnings')) {
        return $total;
    }
    $earned = (int) hw_author_dashboard_monetization_earnings($user_id)['lifetime'];
    if ($earned <= 0) {
        return $total;
    }
    return $earned / 100;
}, 20, 2);
