<?php
/**
 * Studio Monetization data. Clay markup is HearthWriteAuthorDashboardMonetizationRender.php.
* Studio Monetization data. Clay markup is HearthWriteStudioMembershipsRender.php.
 *
 * Ledger reads stay on the Embers table. Totals are SQL sums. The capped read
 * is only the tip and payout lists. Payout spends are entry_type spend with
 * reason payout (hw_embers_spend). A reversed payout (key + ":reverse") is skipped.
 * created_at is site-local (current_time('mysql')), so windows use wp_timezone().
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
                'bps' => function_exists('hw_monetization_fee_bps_tips') ? (int) hw_monetization_fee_bps_tips() : 1000,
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
                'label' => __('Story cosmetics (70/30)', 'default'),
                'bps' => 3000,
            ],
            [
                'label' => __('Peer gifts', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_peer_embers') ? (int) hw_monetization_fee_bps_peer_embers() : 500,
            ],
            [
                'label' => __('Creator cash-out', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_payout') ? (int) hw_monetization_fee_bps_payout() : 0,
            ],
        ];
    }
}

if (!function_exists('hw_author_dashboard_monetization_ledger_table')) {
    /**
     * Ledger table name when it exists. Empty string when it does not.
     * LIKE underscores are escaped so they stay literal.
     */
    function hw_author_dashboard_monetization_ledger_table(): string {
        global $wpdb;
        static $cache = false;
        if (is_string($cache)) {
            return $cache;
        }
        if (!function_exists('hw_embers_ledger_table')) {
            $cache = '';
            return '';
        }
        $table = (string) hw_embers_ledger_table();
        if ($table === '') {
            $cache = '';
            return '';
        }
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        $cache = is_string($found) && $found === $table ? $table : '';
        return $cache;
    }
}

if (!function_exists('hw_author_dashboard_monetization_account')) {
    function hw_author_dashboard_monetization_account(): string {
        return defined('HW_EMBERS_ACCOUNT') ? (string) HW_EMBERS_ACCOUNT : 'embers';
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
        if ($type === 'author_cosmetic_credit' || $type === 'cosmetic_split' || $stream === 'cosmetics') {
            return 'cosmetics';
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
        $tbl = hw_author_dashboard_monetization_ledger_table();
        if ($user_id <= 0 || $tbl === '') {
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
            hw_author_dashboard_monetization_account(),
            $limit
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_author_dashboard_monetization_sql_rows')) {
    /**
     * @param mixed $rows
     * @return list<array<string,mixed>>
     */
    function hw_author_dashboard_monetization_sql_rows(mixed $rows): array {
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }
}

if (!function_exists('hw_author_dashboard_monetization_sums')) {
    /**
     * Uncapped ledger sums. Credit classes follow hw_author_dashboard_monetization_classify_entry.
     * Month keys are the site-local calendar (created_at stores current_time('mysql')).
     *
     * @param list<string> $month_keys
     * @return array{
     *   lifetime:int,
     *   this_month:int,
     *   prev_month:int,
     *   prev_tips:int,
     *   payout_total:int,
     *   by_stream:array{tips:int,jobs:int,gifts:int,ads:int,other:int},
     *   month_buckets:array{tips:int,jobs:int,gifts:int,remainder:array<string,int>},
     *   month_earned:array<string,int>,
     *   month_out:array<string,int>
     * }
     */
    function hw_author_dashboard_monetization_sums(int $user_id, array $month_keys, string $range_start, string $range_end, string $this_key, string $prev_key): array {
        global $wpdb;
        $by_stream = ['tips' => 0, 'jobs' => 0, 'gifts' => 0, 'cosmetics' => 0, 'ads' => 0, 'other' => 0];
        $month_earned = [];
        $month_out = [];
        foreach ($month_keys as $key) {
            $month_earned[$key] = 0;
            $month_out[$key] = 0;
        }
        $user_id = absint($user_id);
        $table = hw_author_dashboard_monetization_ledger_table();
        if ($user_id <= 0 || $table === '') {
            return [
                'lifetime' => 0,
                'this_month' => 0,
                'prev_month' => 0,
                'prev_tips' => 0,
                'payout_total' => 0,
                'by_stream' => $by_stream,
                'month_buckets' => ['tips' => 0, 'jobs' => 0, 'gifts' => 0, 'remainder' => []],
                'month_earned' => $month_earned,
                'month_out' => $month_out,
            ];
        }
        $account = hw_author_dashboard_monetization_account();
        $life = hw_author_dashboard_monetization_sql_rows($wpdb->get_results($wpdb->prepare(
            "SELECT cls, COALESCE(SUM(amount_cents), 0) AS total
             FROM (
                SELECT amount_cents,
                    CASE
                        WHEN entry_type = 'tip_credit' OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.stream')), '') = 'tips' THEN 'tips'
                        WHEN entry_type = 'escrow_release' OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.stream')), '') IN ('jobs', 'callings') THEN 'jobs'
                        WHEN entry_type IN ('author_cosmetic_credit', 'cosmetic_split') OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.stream')), '') = 'cosmetics' THEN 'cosmetics'
                        WHEN entry_type = 'peer_receive' THEN 'gifts'
                        WHEN entry_type = 'escrow_refund' AND (
                            COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.stream')), '') = 'ads'
                            OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.reason')), '') = 'campaign_cancel'
                        ) THEN 'ads'
                        ELSE 'other'
                    END AS cls
                FROM %i
                WHERE account_id = %d
                  AND account_type = %s
                  AND amount_cents > 0
                  AND entry_type IN ('tip_credit', 'escrow_release', 'peer_receive', 'escrow_refund', 'advance_chapter_credit', 'membership_credit', 'ad_revshare_credit', 'arc_download_credit', 'author_cosmetic_credit', 'cosmetic_split')
             ) AS credited
             WHERE cls <> 'ads'
             GROUP BY cls",
            $table,
            $user_id,
            $account
        ), ARRAY_A));
        foreach ($life as $row) {
            $cls = (string) ($row['cls'] ?? '');
            if (isset($by_stream[$cls])) {
                $by_stream[$cls] = (int) ($row['total'] ?? 0);
            }
        }
        $month_rows = hw_author_dashboard_monetization_sql_rows($wpdb->get_results($wpdb->prepare(
            "SELECT LEFT(created_at, 7) AS ym, cls, entry_type, COALESCE(SUM(amount_cents), 0) AS total
             FROM (
                SELECT amount_cents, created_at, entry_type,
                    CASE
                        WHEN entry_type = 'tip_credit' OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.stream')), '') = 'tips' THEN 'tips'
                        WHEN entry_type = 'escrow_release' OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.stream')), '') IN ('jobs', 'callings') THEN 'jobs'
                        WHEN entry_type IN ('author_cosmetic_credit', 'cosmetic_split') OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.stream')), '') = 'cosmetics' THEN 'cosmetics'
                        WHEN entry_type = 'peer_receive' THEN 'gifts'
                        WHEN entry_type = 'escrow_refund' AND (
                            COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.stream')), '') = 'ads'
                            OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.reason')), '') = 'campaign_cancel'
                        ) THEN 'ads'
                        ELSE 'other'
                    END AS cls
                FROM %i
                WHERE account_id = %d
                  AND account_type = %s
                  AND amount_cents > 0
                  AND entry_type IN ('tip_credit', 'escrow_release', 'peer_receive', 'escrow_refund', 'advance_chapter_credit', 'membership_credit', 'ad_revshare_credit', 'arc_download_credit', 'author_cosmetic_credit', 'cosmetic_split')
             ) AS credited
             WHERE cls <> 'ads'
               AND created_at >= %s
               AND created_at < %s
             GROUP BY LEFT(created_at, 7), cls, entry_type",
            $table,
            $user_id,
            $account,
            $range_start,
            $range_end
        ), ARRAY_A));
        $buckets = ['tips' => 0, 'jobs' => 0, 'gifts' => 0];
        $remainder = [];
        $this_month = 0;
        $prev_month = 0;
        $prev_tips = 0;
        foreach ($month_rows as $row) {
            $ym = (string) ($row['ym'] ?? '');
            $cls = (string) ($row['cls'] ?? '');
            $total = (int) ($row['total'] ?? 0);
            if (!isset($month_earned[$ym])) {
                continue;
            }
            $month_earned[$ym] += $total;
            if ($ym === $this_key) {
                $this_month += $total;
                if (isset($buckets[$cls])) {
                    $buckets[$cls] += $total;
                } elseif ($cls === 'other') {
                    $type = sanitize_key((string) ($row['entry_type'] ?? ''));
                    $remainder[$type] = (int) ($remainder[$type] ?? 0) + $total;
                }
            }
            if ($ym === $prev_key) {
                $prev_month += $total;
                if ($cls === 'tips') {
                    $prev_tips += $total;
                }
            }
        }
        $payout_total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(p.amount_cents), 0)
             FROM %i AS p
             WHERE p.account_id = %d
               AND p.account_type = %s
               AND p.amount_cents > 0
               AND (
                    p.entry_type = 'payout'
                    OR (
                        p.entry_type = 'spend'
                        AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.meta_json, '$.reason')), '') = 'payout'
                    )
               )
               AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.meta_json, '$.stream')), '') NOT IN ('tips', 'jobs', 'callings')
               AND (
                    p.idempotency_key IS NULL
                    OR p.idempotency_key = ''
                    OR NOT EXISTS (
                        SELECT 1 FROM %i AS rev
                        WHERE rev.account_id = p.account_id
                          AND rev.idempotency_key = CONCAT(p.idempotency_key, ':reverse')
                    )
               )",
            $table,
            $user_id,
            $account,
            $table
        ));
        $payout_months = hw_author_dashboard_monetization_sql_rows($wpdb->get_results($wpdb->prepare(
            "SELECT LEFT(p.created_at, 7) AS ym, COALESCE(SUM(p.amount_cents), 0) AS total
             FROM %i AS p
             WHERE p.account_id = %d
               AND p.account_type = %s
               AND p.amount_cents > 0
               AND p.created_at >= %s
               AND p.created_at < %s
               AND (
                    p.entry_type = 'payout'
                    OR (
                        p.entry_type = 'spend'
                        AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.meta_json, '$.reason')), '') = 'payout'
                    )
               )
               AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.meta_json, '$.stream')), '') NOT IN ('tips', 'jobs', 'callings')
               AND (
                    p.idempotency_key IS NULL
                    OR p.idempotency_key = ''
                    OR NOT EXISTS (
                        SELECT 1 FROM %i AS rev
                        WHERE rev.account_id = p.account_id
                          AND rev.idempotency_key = CONCAT(p.idempotency_key, ':reverse')
                    )
               )
             GROUP BY LEFT(p.created_at, 7)",
            $table,
            $user_id,
            $account,
            $range_start,
            $range_end,
            $table
        ), ARRAY_A));
        foreach ($payout_months as $row) {
            $ym = (string) ($row['ym'] ?? '');
            if (isset($month_out[$ym])) {
                $month_out[$ym] += (int) ($row['total'] ?? 0);
            }
        }
        $spend_months = hw_author_dashboard_monetization_sql_rows($wpdb->get_results($wpdb->prepare(
            "SELECT LEFT(created_at, 7) AS ym, COALESCE(SUM(amount_cents), 0) AS total
             FROM %i
             WHERE account_id = %d
               AND account_type = %s
               AND amount_cents > 0
               AND entry_type = 'spend'
               AND created_at >= %s
               AND created_at < %s
               AND (
                    COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.reason')), '') IN ('ad_campaign', 'ad_community')
                    OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.stream')), '') = 'ads'
               )
               AND NOT (
                    COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.reason')), '') = 'payout'
                    AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.stream')), '') NOT IN ('tips', 'jobs', 'callings')
               )
             GROUP BY LEFT(created_at, 7)",
            $table,
            $user_id,
            $account,
            $range_start,
            $range_end
        ), ARRAY_A));
        foreach ($spend_months as $row) {
            $ym = (string) ($row['ym'] ?? '');
            if (isset($month_out[$ym])) {
                $month_out[$ym] += (int) ($row['total'] ?? 0);
            }
        }
        return [
            'lifetime' => $by_stream['tips'] + $by_stream['jobs'] + $by_stream['gifts'] + $by_stream['cosmetics'] + $by_stream['other'],
            'this_month' => $this_month,
            'prev_month' => $prev_month,
            'prev_tips' => $prev_tips,
            'payout_total' => $payout_total,
            'by_stream' => $by_stream,
            'month_buckets' => [
                'tips' => $buckets['tips'],
                'jobs' => $buckets['jobs'],
                'gifts' => $buckets['gifts'],
                'remainder' => $remainder,
            ],
            'month_earned' => $month_earned,
            'month_out' => $month_out,
        ];
    }
}

if (!function_exists('hw_author_dashboard_monetization_earnings')) {
    /**
     * @param int $user_id
     * @return array{
     *   lifetime:int,
     *   this_month:int,
     *   prev_month:int,
     *   prev_tips:int,
     *   month_buckets:array{tips:int,jobs:int,gifts:int,remainder:array<string,int>},
     *   by_stream:array{tips:int,jobs:int,gifts:int,ads:int,other:int},
     *   payout_total:int,
     *   payouts:list<array{amount:int,created_at:string}>,
     *   tips:list<array{amount:int,created_at:string,story_id:int,story_title:string}>,
     *   months:list<array{key:string,label:string,earned:int,out:int}>
     * }
     */
    function hw_author_dashboard_monetization_earnings(int $user_id): array {
        $tz = wp_timezone();
        $month_start = new DateTimeImmutable('first day of this month 00:00:00', $tz);
        $range_start = $month_start->modify('-11 months');
        $range_end = $month_start->modify('+1 month');
        $prev_month_start = $month_start->modify('-1 month');
        $month_keys = [];
        for ($i = 11; $i >= 0; $i--) {
            $month_keys[] = $month_start->modify('-' . $i . ' months')->format('Y-m');
        }
        $sums = hw_author_dashboard_monetization_sums(
            $user_id,
            $month_keys,
            $range_start->format('Y-m-d H:i:s'),
            $range_end->format('Y-m-d H:i:s'),
            $month_start->format('Y-m'),
            $prev_month_start->format('Y-m')
        );
        $payout_rows = [];
        $tip_rows = [];
        $reversed = [];
        $rows = hw_author_dashboard_monetization_ledger_rows($user_id);
        foreach ($rows as $row) {
            $key = (string) ($row['idempotency_key'] ?? '');
            if ($key !== '' && str_ends_with($key, ':reverse')) {
                $reversed[substr($key, 0, -strlen(':reverse'))] = true;
            }
        }
        $credit_types = ['tip_credit', 'escrow_release', 'peer_receive', 'escrow_refund'];
        foreach ($rows as $row) {
            $type = sanitize_key((string) ($row['entry_type'] ?? ''));
            $amount = (int) ($row['amount_cents'] ?? 0);
            if ($amount <= 0) {
                continue;
            }
            $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
            $meta = is_array($meta) ? $meta : [];
            $created = (string) ($row['created_at'] ?? '');
            $stream = hw_author_dashboard_monetization_classify_entry($type, $meta);
            $key = (string) ($row['idempotency_key'] ?? '');
            if ($stream === 'payouts') {
                if ($key !== '' && isset($reversed[$key])) {
                    continue;
                }
                if (count($payout_rows) < 12) {
                    $payout_rows[] = ['amount' => $amount, 'created_at' => $created];
                }
                continue;
            }
            if (!in_array($type, $credit_types, true) || $stream !== 'tips' || count($tip_rows) >= 12) {
                continue;
            }
            $story_id = absint($meta['story_id'] ?? 0);
            $tip_rows[] = [
                'amount' => $amount,
                'created_at' => $created,
                'story_id' => $story_id,
                'story_title' => $story_id > 0 ? (string) get_the_title($story_id) : '',
            ];
        }
        $months = [];
        foreach ($month_keys as $key) {
            $label_dt = DateTimeImmutable::createFromFormat('!Y-m', $key, $tz);
            $months[] = [
                'key' => $key,
                'label' => $label_dt instanceof DateTimeImmutable ? $label_dt->format('M') : $key,
                'earned' => (int) ($sums['month_earned'][$key] ?? 0),
                'out' => (int) ($sums['month_out'][$key] ?? 0),
            ];
        }
        return [
            'lifetime' => $sums['lifetime'],
            'this_month' => $sums['this_month'],
            'prev_month' => $sums['prev_month'],
            'prev_tips' => $sums['prev_tips'],
            'month_buckets' => $sums['month_buckets'],
            'by_stream' => $sums['by_stream'],
            'payout_total' => $sums['payout_total'],
            'payouts' => $payout_rows,
            'tips' => $tip_rows,
            'months' => $months,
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
            $cover = get_the_post_thumbnail_url($id, 'medium_large');
            $excerpt = wp_trim_words(wp_strip_all_tags((string) get_post_field('post_excerpt', $id)), 20);
            if ($excerpt === '') {
                $excerpt = wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $id)), 20);
            }
            $author_id = (int) get_post_field('post_author', $id);
            $author_name = $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : '';
            $genres = wp_get_object_terms($id, 'genre', ['fields' => 'names']);
            $genre = (is_array($genres) && !empty($genres)) ? (string) $genres[0] : '';
            $out[] = [
                'id' => $id,
                'title' => (string) get_the_title($id),
                'cover' => $cover ? (string) $cover : '',
                'excerpt' => (string) $excerpt,
                'author' => $author_name,
                'genre' => $genre,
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
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        if ($found !== $table) {
            return null;
        }
        $now = new DateTimeImmutable((string) current_time('mysql', false), wp_timezone());
        $recent = $now->modify('-30 days')->format('Y-m-d H:i:s');
        $previous = $now->modify('-60 days')->format('Y-m-d H:i:s');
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
$hw_mem_render = __DIR__ . '/HearthWriteStudioMembershipsRender.php';
if (is_readable($hw_mem_render)) {
    require_once $hw_mem_render;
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
