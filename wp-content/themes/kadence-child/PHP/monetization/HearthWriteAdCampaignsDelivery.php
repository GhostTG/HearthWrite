<?php
/**
 * Story ad campaigns delivery engine: CPM pricing, signed viewability/click
 * tokens, guest viewer isolation, 7-day conversion attribution, targeting,
 * daily pacing, weighted rotation, hourly expiry cron, and REST endpoints.
 *
 * Loaded via require_once from HearthWriteAdCampaigns.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HOUR_IN_SECONDS')) { define('HOUR_IN_SECONDS', 3600); }
if (!defined('DAY_IN_SECONDS')) { define('DAY_IN_SECONDS', 86400); }
if (!defined('HW_AD_MICRO_PER_EMBER')) { define('HW_AD_MICRO_PER_EMBER', 1000); }
if (!defined('HW_AD_TOKEN_TTL')) { define('HW_AD_TOKEN_TTL', 1800); }
if (!defined('HW_AD_DAILY_FREQ_CAP')) { define('HW_AD_DAILY_FREQ_CAP', 2); }
if (!defined('HW_AD_ATTR_COOKIE')) { define('HW_AD_ATTR_COOKIE', 'hw_ad_attr'); }
if (!defined('HW_AD_VIEWER_COOKIE')) { define('HW_AD_VIEWER_COOKIE', 'hw_ad_vk'); }

/* ── Lazy v1.2.0 column guard (non-dbDelta fallback before migration runs) ── */

if (!function_exists('hw_ad_campaigns_ensure_v12_columns')) {
    function hw_ad_campaigns_ensure_v12_columns(): void {
        static $checked = false;
        if ($checked) { return; }
        $checked = true;
        if (function_exists('get_option') && get_option('hw_marketplace_db_v') === '1.2.0') { return; }
        global $wpdb;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_col') || !function_exists('hw_marketplace_table')) { return; }

        $specs = [
            hw_marketplace_table('hw_ad_bids') => [
                'remaining_micro_embers' => 'ADD COLUMN remaining_micro_embers BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER amount_embers',
                'impressions' => 'ADD COLUMN impressions BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER remaining_micro_embers',
                'clicks' => 'ADD COLUMN clicks BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER impressions',
                'attributed_follows' => 'ADD COLUMN attributed_follows INT UNSIGNED NOT NULL DEFAULT 0 AFTER clicks',
                'attributed_reads' => 'ADD COLUMN attributed_reads INT UNSIGNED NOT NULL DEFAULT 0 AFTER attributed_follows',
            ],
            hw_marketplace_table('hw_ad_impressions') => [
                'viewer_key' => "ADD COLUMN viewer_key VARCHAR(64) NOT NULL DEFAULT '' AFTER viewer_id",
                'surface' => "ADD COLUMN surface VARCHAR(32) NOT NULL DEFAULT '' AFTER viewer_key",
                'story_id' => 'ADD COLUMN story_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER surface',
            ],
        ];
        foreach ($specs as $tbl => $cols_needed) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) { continue; }
            $have = array_flip((array) $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $tbl)));
            $add = [];
            foreach ($cols_needed as $col => $ddl) {
                if (!isset($have[$col])) { $add[] = $ddl; }
            }
            if ($add !== []) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- static DDL clauses with %i table identifier
                $wpdb->query($wpdb->prepare('ALTER TABLE %i ' . implode(', ', $add), $tbl));
            }
        }
    }
}

/* ── CPM pricing & micro-Ember helpers ───────────────────────────────────── */

if (!function_exists('hw_ad_campaign_effective_cpm')) {
    /**
     * CPM (Embers per 1,000 viewable impressions) with 10% Author Premium discount.
     * Since 1 Ember = 1,000 micro-Embers, CPM Embers == cost in micro-Embers per 1 impression.
     */
    function hw_ad_campaign_effective_cpm(int $base_cpm, int $user_id = 0): int {
        $base = max(1, $base_cpm);
        if ($user_id > 0 && function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($user_id)) {
            return max(1, (int) round($base * 0.90));
        }
        return $base;
    }
}

if (!function_exists('hw_ad_campaign_estimated_impressions')) {
    function hw_ad_campaign_estimated_impressions(int $working_embers, int $effective_cpm): int {
        if ($working_embers <= 0 || $effective_cpm <= 0) { return 0; }
        return (int) floor(($working_embers * HW_AD_MICRO_PER_EMBER) / $effective_cpm);
    }
}

if (!function_exists('hw_ad_campaign_row_cost_micro')) {
    /** @param array<string,mixed> $row @param array<string,mixed> $meta */
    function hw_ad_campaign_row_cost_micro(array $row, array $meta = []): int {
        if ($meta === [] && isset($row['meta_json']) && function_exists('hw_ad_campaign_decode_meta')) {
            $meta = hw_ad_campaign_decode_meta($row['meta_json']);
        }
        if (!empty($meta['cost_micro_per_imp'])) { return max(1, (int) $meta['cost_micro_per_imp']); }
        if (!empty($meta['cpm_embers'])) { return max(1, (int) $meta['cpm_embers']); }
        $placement = sanitize_key((string) ($meta['placement'] ?? 'in_feed_card'));
        $catalog = function_exists('hw_ad_campaign_placements') ? hw_ad_campaign_placements() : [];
        $base_cpm = (int) ($catalog[$placement]['cpm_embers'] ?? $catalog[$placement]['cost_micro_per_imp'] ?? 220);
        return hw_ad_campaign_effective_cpm($base_cpm, (int) ($row['bidder_id'] ?? 0));
    }
}

if (!function_exists('hw_ad_campaign_row_remaining_micro')) {
    /** @param array<string,mixed> $row @param array<string,mixed> $meta */
    function hw_ad_campaign_row_remaining_micro(array $row, array $meta = []): int {
        if ($meta === [] && isset($row['meta_json']) && function_exists('hw_ad_campaign_decode_meta')) {
            $meta = hw_ad_campaign_decode_meta($row['meta_json']);
        }
        $col_micro = isset($row['remaining_micro_embers']) ? max(0, (int) $row['remaining_micro_embers']) : 0;
        if ($col_micro > 0) { return $col_micro; }
        if (empty($meta['micro_initialized'])) {
            $legacy = isset($meta['remaining_embers']) ? max(0, (int) $meta['remaining_embers']) : max(0, (int) ($row['amount_embers'] ?? 0));
            if ($legacy > 0) { return $legacy * HW_AD_MICRO_PER_EMBER; }
        }
        return 0;
    }
}

if (!function_exists('hw_ad_campaign_row_impressions')) {
    /** @param array<string,mixed> $row @param array<string,mixed> $meta */
    function hw_ad_campaign_row_impressions(array $row, array $meta = []): int {
        return max(0, (int) ($row['impressions'] ?? 0), (int) ($meta['impressions'] ?? 0));
    }
}

if (!function_exists('hw_ad_campaign_row_clicks')) {
    /** @param array<string,mixed> $row @param array<string,mixed> $meta */
    function hw_ad_campaign_row_clicks(array $row, array $meta = []): int {
        return max(0, (int) ($row['clicks'] ?? 0), (int) ($meta['clicks'] ?? 0));
    }
}

/* ── Viewer identity & signed HMAC tokens ────────────────────────────────── */

if (!function_exists('hw_ad_token_secret')) {
    function hw_ad_token_secret(): string {
        $base = function_exists('wp_salt')
            ? (string) wp_salt('auth')
            : (defined('AUTH_KEY') && AUTH_KEY !== '' ? (string) AUTH_KEY : 'hw-ad-token-fallback-key');
        return (string) (function_exists('apply_filters') ? apply_filters('hw_ad_token_secret', $base) : $base);
    }
}

if (!function_exists('hw_ad_base64url_encode')) {
    function hw_ad_base64url_encode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}

if (!function_exists('hw_ad_base64url_decode')) {
    function hw_ad_base64url_decode(string $data): string {
        $pad = strlen($data) % 4;
        if ($pad > 0) { $data .= str_repeat('=', 4 - $pad); }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }
}

if (!function_exists('hw_ad_viewer_key')) {
    /** Per-viewer key: 'u_<id>' for logged-in users or signed/HMAC 'g_<24hex>' for guests. */
    function hw_ad_viewer_key(int $user_id = 0): string {
        $uid = $user_id > 0 ? absint($user_id) : (function_exists('get_current_user_id') ? absint(get_current_user_id()) : 0);
        if ($uid > 0) { return 'u_' . $uid; }
        $secret = hw_ad_token_secret();
        $raw = isset($_COOKIE[HW_AD_VIEWER_COOKIE]) ? sanitize_text_field(wp_unslash((string) $_COOKIE[HW_AD_VIEWER_COOKIE])) : '';
        if ($raw !== '' && str_contains($raw, '.')) {
            [$cid, $csig] = explode('.', $raw, 2);
            if (preg_match('/^[a-f0-9]{16,32}$/', $cid) && hash_equals(substr(hash_hmac('sha256', 'vk:' . $cid, $secret), 0, 16), $csig)) {
                return 'g_' . substr($cid, 0, 24);
            }
        }
        if (!empty($_COOKIE['hw_guest_key'])) {
            $gk = preg_replace('/[^A-Za-z0-9_\-]/', '', sanitize_text_field(wp_unslash((string) $_COOKIE['hw_guest_key']))) ?? '';
            if ($gk !== '') { return 'g_' . substr(hash_hmac('sha256', 'gk:' . $gk, $secret), 0, 24); }
        }
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : '0.0.0.0';
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT'])) : '';
        return 'g_' . substr(hash_hmac('sha256', $ip . '|' . $ua, $secret), 0, 24);
    }
}

if (!function_exists('hw_ad_sign_token')) {
    /** @param array<string,mixed> $payload */
    function hw_ad_sign_token(array $payload, int $ttl = HW_AD_TOKEN_TTL): string {
        $kind = sanitize_key((string) ($payload['kind'] ?? 'imp'));
        if (!in_array($kind, ['imp', 'click'], true)) { $kind = 'imp'; }
        $data = [
            'bid_id' => absint($payload['bid_id'] ?? 0),
            'slot_id' => absint($payload['slot_id'] ?? 0),
            'story_id' => absint($payload['story_id'] ?? 0),
            'surface' => sanitize_key((string) ($payload['surface'] ?? 'explore')),
            'viewer_key' => substr(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($payload['viewer_key'] ?? '')) ?? '', 0, 64),
            'exp' => isset($payload['exp']) ? (int) $payload['exp'] : (time() + max(60, $ttl)),
            'kind' => $kind,
        ];
        $json = function_exists('wp_json_encode') ? (string) wp_json_encode($data) : (string) json_encode($data);
        $body = hw_ad_base64url_encode($json);
        $sig = hw_ad_base64url_encode(hash_hmac('sha256', $body, hw_ad_token_secret(), true));
        return $body . '.' . $sig;
    }
}

if (!function_exists('hw_ad_verify_token')) {
    /** @return array<string,mixed>|null */
    function hw_ad_verify_token(string $token, string $expected_kind = '', ?int $now = null): ?array {
        $token = trim($token);
        if ($token === '' || substr_count($token, '.') !== 1) { return null; }
        [$body, $sig] = explode('.', $token, 2);
        if ($body === '' || $sig === '') { return null; }
        $expected = hw_ad_base64url_encode(hash_hmac('sha256', $body, hw_ad_token_secret(), true));
        if (!hash_equals($expected, $sig)) { return null; }
        $d = json_decode(hw_ad_base64url_decode($body), true);
        if (!is_array($d)) { return null; }
        $bid_id = absint($d['bid_id'] ?? 0);
        $exp = (int) ($d['exp'] ?? 0);
        $kind = sanitize_key((string) ($d['kind'] ?? ''));
        if ($bid_id <= 0 || $exp <= 0 || !in_array($kind, ['imp', 'click'], true)) { return null; }
        if ($expected_kind !== '' && $kind !== $expected_kind) { return null; }
        if ($exp < ($now !== null ? $now : time())) { return null; }
        return [
            'bid_id' => $bid_id,
            'slot_id' => absint($d['slot_id'] ?? 0),
            'story_id' => absint($d['story_id'] ?? 0),
            'surface' => sanitize_key((string) ($d['surface'] ?? 'explore')),
            'viewer_key' => substr(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($d['viewer_key'] ?? '')) ?? '', 0, 64),
            'exp' => $exp,
            'kind' => $kind,
        ];
    }
}

if (!function_exists('hw_ad_is_bot_ua')) {
    function hw_ad_is_bot_ua(string $ua): bool {
        if (function_exists('hw_chapter_ad_is_bot_ua')) { return hw_chapter_ad_is_bot_ua($ua); }
        $ua = trim($ua);
        if ($ua === '') { return true; }
        return (bool) preg_match('/(bot|crawl|spider|slurp|mediapartners|facebookexternalhit|bingpreview|headlesschrome|phantomjs|python-requests|curl|wget|scrapy|go-http-client|lighthouse|pagespeed)/i', $ua);
    }
}

/* ── Viewability billing, click tracking & 7-day attribution ─────────────── */

if (!function_exists('hw_ad_viewer_daily_impressions')) {
    function hw_ad_viewer_daily_impressions(int $bid_id, string $viewer_key, string $day_utc = ''): int {
        global $wpdb;
        if ($bid_id <= 0 || $viewer_key === '' || !is_object($wpdb) || !function_exists('hw_marketplace_table')) { return 0; }
        $day = $day_utc !== '' ? $day_utc : gmdate('Y-m-d');
        $start = $day . ' 00:00:00';
        $end = gmdate('Y-m-d', strtotime($day . ' UTC') + DAY_IN_SECONDS) . ' 00:00:00';
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE bid_id = %d AND viewer_key = %s AND event_type = 'impression' AND created_at >= %s AND created_at < %s",
            hw_marketplace_table('hw_ad_impressions'), $bid_id, $viewer_key, $start, $end
        ));
    }
}

if (!function_exists('hw_ad_impressions_today_map')) {
    /**
     * Batched lookup of today's impressions per bid_id (global when viewer_key === '', else per viewer).
     *
     * @param list<int> $bid_ids
     * @return array<int,int>
     */
    function hw_ad_impressions_today_map(array $bid_ids, string $viewer_key = ''): array {
        global $wpdb;
        $bid_ids = array_values(array_filter(array_map('absint', $bid_ids)));
        if ($bid_ids === [] || !is_object($wpdb) || !function_exists('hw_marketplace_table')) { return []; }
        $tbl = hw_marketplace_table('hw_ad_impressions');
        $start = gmdate('Y-m-d') . ' 00:00:00';
        $in = implode(',', array_fill(0, count($bid_ids), '%d'));
        if ($viewer_key !== '') {
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic %d IN-list built from absint($bid_ids)
            $sql = $wpdb->prepare(
                "SELECT bid_id, COUNT(*) AS cnt FROM %i WHERE viewer_key = %s AND event_type = 'impression' AND created_at >= %s AND bid_id IN ({$in}) GROUP BY bid_id",
                array_merge([$tbl, $viewer_key, $start], $bid_ids)
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above
            $rows = $wpdb->get_results($sql, ARRAY_A);
        } else {
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic %d IN-list built from absint($bid_ids)
            $sql = $wpdb->prepare(
                "SELECT bid_id, COUNT(*) AS cnt FROM %i WHERE event_type = 'impression' AND created_at >= %s AND bid_id IN ({$in}) GROUP BY bid_id",
                array_merge([$tbl, $start], $bid_ids)
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above
            $rows = $wpdb->get_results($sql, ARRAY_A);
        }
        $out = [];
        foreach ((array) $rows as $r) { $out[(int) ($r['bid_id'] ?? 0)] = (int) ($r['cnt'] ?? 0); }
        return $out;
    }
}

if (!function_exists('hw_ad_record_viewable_impression')) {
    /** @return array{ok:bool,billed:bool,remaining_embers?:int,impressions?:int,reason?:string} */
    function hw_ad_record_viewable_impression(string $imp_token, string $surface_override = '', ?string $user_agent = null): array {
        hw_ad_campaigns_ensure_v12_columns();
        $payload = hw_ad_verify_token($imp_token, 'imp');
        if ($payload === null) { return ['ok' => false, 'billed' => false, 'reason' => 'invalid_token']; }
        $ua = $user_agent !== null ? $user_agent : (isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT'])) : '');
        if (hw_ad_is_bot_ua($ua)) { return ['ok' => true, 'billed' => false, 'reason' => 'bot']; }
        $uid = function_exists('get_current_user_id') ? absint(get_current_user_id()) : 0;
        $viewer_key = (string) ($payload['viewer_key'] ?: hw_ad_viewer_key($uid));
        $token_uid = str_starts_with($viewer_key, 'u_') ? absint(substr($viewer_key, 2)) : 0;
        if ($uid > 0 && $token_uid > 0 && $token_uid !== $uid) {
            return ['ok' => false, 'billed' => false, 'reason' => 'viewer_mismatch'];
        }
        $effective_uid = $uid > 0 ? $uid : $token_uid;
        if ($effective_uid > 0 && function_exists('hw_user_has_reader_premium') && hw_user_has_reader_premium($effective_uid)) {
            return ['ok' => true, 'billed' => false, 'reason' => 'premium_suppressed'];
        }
        $bid_id = (int) $payload['bid_id'];
        $slot_id = (int) $payload['slot_id'];
        $story_id = (int) $payload['story_id'];
        if ($effective_uid > 0 && $story_id > 0 && function_exists('get_post_field') && (int) get_post_field('post_author', $story_id) === $effective_uid) {
            return ['ok' => true, 'billed' => false, 'reason' => 'owner_suppressed'];
        }
        $surface = sanitize_key($surface_override !== '' ? $surface_override : (string) $payload['surface']);

        $replay_key = 'hw_ad_itok_' . md5($imp_token);
        if (function_exists('get_transient') && get_transient($replay_key) !== false) {
            return ['ok' => true, 'billed' => false, 'reason' => 'duplicate_token'];
        }
        $cap = max(1, (int) (function_exists('apply_filters') ? apply_filters('hw_ad_daily_freq_cap', HW_AD_DAILY_FREQ_CAP) : HW_AD_DAILY_FREQ_CAP));
        if (hw_ad_viewer_daily_impressions($bid_id, $viewer_key) >= $cap) {
            return ['ok' => true, 'billed' => false, 'reason' => 'freq_cap'];
        }

        global $wpdb;
        if (!is_object($wpdb) || !function_exists('hw_marketplace_table')) {
            return ['ok' => false, 'billed' => false, 'reason' => 'db_unavailable'];
        }
        $bids = hw_marketplace_table('hw_ad_bids');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d LIMIT 1", $bids, $bid_id), ARRAY_A);
        if (!is_array($row) || (string) ($row['status'] ?? '') !== 'open') {
            return ['ok' => true, 'billed' => false, 'reason' => 'not_open', 'remaining_embers' => 0];
        }
        $now_ts = time();
        $p_start = (string) ($row['period_start'] ?? '');
        $p_end = (string) ($row['period_end'] ?? '');
        if ($p_start !== '' && strtotime($p_start . ' UTC') > $now_ts) { return ['ok' => true, 'billed' => false, 'reason' => 'not_started']; }
        if ($p_end !== '' && strtotime($p_end . ' UTC') < $now_ts) { return ['ok' => true, 'billed' => false, 'reason' => 'expired']; }

        $meta = function_exists('hw_ad_campaign_decode_meta') ? hw_ad_campaign_decode_meta($row['meta_json'] ?? '') : [];
        $cost_micro = hw_ad_campaign_row_cost_micro($row, $meta);

        // Lazy sync pre-1.2.0 rows into remaining_micro_embers once before atomic SQL decrement.
        if ((int) ($row['remaining_micro_embers'] ?? 0) === 0 && empty($meta['micro_initialized'])) {
            $seed = hw_ad_campaign_row_remaining_micro($row, $meta);
            if ($seed > 0) {
                $wpdb->query($wpdb->prepare("UPDATE %i SET remaining_micro_embers = %d WHERE id = %d AND remaining_micro_embers = 0", $bids, $seed, $bid_id));
            }
        }

        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = CASE WHEN remaining_micro_embers - %d < %d THEN 'spent' ELSE status END,
             remaining_micro_embers = remaining_micro_embers - %d,
             impressions = impressions + 1
             WHERE id = %d AND status = 'open' AND remaining_micro_embers >= %d",
            $bids, $cost_micro, $cost_micro, $cost_micro, $bid_id, $cost_micro
        ));
        if ((int) $updated < 1) { return ['ok' => true, 'billed' => false, 'reason' => 'exhausted', 'remaining_embers' => 0]; }
        if (function_exists('set_transient')) { set_transient($replay_key, 1, HW_AD_TOKEN_TTL); }

        $now_mysql = gmdate('Y-m-d H:i:s', $now_ts);
        $wpdb->insert(hw_marketplace_table('hw_ad_impressions'), [
            'bid_id' => $bid_id, 'slot_id' => $slot_id > 0 ? $slot_id : (int) ($row['slot_id'] ?? 0),
            'viewer_id' => $effective_uid, 'viewer_key' => $viewer_key, 'surface' => $surface,
            'story_id' => $story_id > 0 ? $story_id : (int) ($row['story_id'] ?? 0),
            'event_type' => 'impression', 'created_at' => $now_mysql,
        ], ['%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s']);

        $fresh = (array) $wpdb->get_row($wpdb->prepare("SELECT remaining_micro_embers, impressions, amount_embers, story_id FROM %i WHERE id = %d", $bids, $bid_id), ARRAY_A);
        $rem_embers = (int) floor(max(0, (int) ($fresh['remaining_micro_embers'] ?? 0)) / HW_AD_MICRO_PER_EMBER);
        $impr_total = (int) ($fresh['impressions'] ?? (hw_ad_campaign_row_impressions($row, $meta) + 1));

        $meta['remaining_embers'] = $rem_embers;
        $meta['impressions'] = $impr_total;
        $meta['micro_initialized'] = true;
        $wpdb->update($bids, ['meta_json' => wp_json_encode($meta)], ['id' => $bid_id], ['%s'], ['%d']);

        if (($meta['source'] ?? '') === 'community') {
            $sid = (int) ($fresh['story_id'] ?? $row['story_id'] ?? 0);
            $spent = max(0, (int) ($fresh['amount_embers'] ?? $row['amount_embers'] ?? 0) - $rem_embers);
            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET spent_embers = GREATEST(spent_embers, %d), updated_at = %s WHERE story_id = %d OR pool_key = %s",
                hw_marketplace_table('hw_ad_sponsor_pools'), $spent, $now_mysql, $sid, 'story_' . $sid
            ));
        }

        return ['ok' => true, 'billed' => true, 'remaining_embers' => $rem_embers, 'impressions' => $impr_total];
    }
}

if (!function_exists('hw_ad_set_attribution')) {
    function hw_ad_set_attribution(string $viewer_key, int $story_id, int $bid_id): void {
        if ($story_id <= 0 || $bid_id <= 0 || $viewer_key === '') { return; }
        $map = hw_ad_get_attribution_map($viewer_key);
        $map[(string) $story_id] = ['bid_id' => $bid_id, 'ts' => time()];
        if (count($map) > 12) {
            uasort($map, static fn($a, $b) => ((int) ($b['ts'] ?? 0)) <=> ((int) ($a['ts'] ?? 0)));
            $map = array_slice($map, 0, 12, true);
        }
        $ttl = 7 * DAY_IN_SECONDS;
        if (function_exists('set_transient')) { set_transient('hw_ad_attr_' . md5($viewer_key), $map, $ttl); }
        $json = function_exists('wp_json_encode') ? (string) wp_json_encode($map) : (string) json_encode($map);
        $body = hw_ad_base64url_encode($json);
        $sig = substr(hw_ad_base64url_encode(hash_hmac('sha256', 'attr:' . $body, hw_ad_token_secret(), true)), 0, 24);
        $val = $body . '.' . $sig;
        $_COOKIE[HW_AD_ATTR_COOKIE] = $val;
        if (!headers_sent()) {
            setcookie(HW_AD_ATTR_COOKIE, $val, [
                'expires' => time() + $ttl,
                'path' => defined('COOKIEPATH') && COOKIEPATH !== '' ? COOKIEPATH : '/',
                'domain' => defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '',
                'secure' => function_exists('is_ssl') ? is_ssl() : false,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }
}

if (!function_exists('hw_ad_get_attribution_map')) {
    /** @return array<string,array{bid_id:int,ts:int}> */
    function hw_ad_get_attribution_map(string $viewer_key = ''): array {
        $map = [];
        $cutoff = time() - (7 * DAY_IN_SECONDS);
        $raw = isset($_COOKIE[HW_AD_ATTR_COOKIE]) ? sanitize_text_field(wp_unslash((string) $_COOKIE[HW_AD_ATTR_COOKIE])) : '';
        if ($raw !== '' && substr_count($raw, '.') === 1) {
            [$body, $sig] = explode('.', $raw, 2);
            $expected = substr(hw_ad_base64url_encode(hash_hmac('sha256', 'attr:' . $body, hw_ad_token_secret(), true)), 0, 24);
            if ($sig !== '' && hash_equals($expected, $sig)) {
                $decoded = json_decode(hw_ad_base64url_decode($body), true);
                if (is_array($decoded)) { $map = $decoded; }
            }
        }
        $vk = $viewer_key !== '' ? $viewer_key : hw_ad_viewer_key();
        if ($vk !== '' && function_exists('get_transient')) {
            $cached = get_transient('hw_ad_attr_' . md5($vk));
            if (is_array($cached)) {
                foreach ($cached as $sid => $entry) {
                    if (!isset($map[$sid]) || (int) ($entry['ts'] ?? 0) > (int) ($map[$sid]['ts'] ?? 0)) { $map[$sid] = $entry; }
                }
            }
        }
        $clean = [];
        foreach ($map as $sid => $entry) {
            if (!is_array($entry)) { continue; }
            $bid_id = absint($entry['bid_id'] ?? 0);
            $ts = (int) ($entry['ts'] ?? 0);
            if ($bid_id > 0 && $ts >= $cutoff) { $clean[(string) absint($sid)] = ['bid_id' => $bid_id, 'ts' => $ts]; }
        }
        return $clean;
    }
}

if (!function_exists('hw_ad_record_click')) {
    /** @return array{ok:bool,recorded:bool,bid_id?:int,story_id?:int,reason?:string} */
    function hw_ad_record_click(string $click_token, string $surface_override = '', ?string $user_agent = null): array {
        hw_ad_campaigns_ensure_v12_columns();
        $payload = hw_ad_verify_token($click_token, 'click');
        if ($payload === null) { return ['ok' => false, 'recorded' => false, 'reason' => 'invalid_token']; }
        $ua = $user_agent !== null ? $user_agent : (isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT'])) : '');
        if (hw_ad_is_bot_ua($ua)) { return ['ok' => true, 'recorded' => false, 'reason' => 'bot']; }
        $uid = function_exists('get_current_user_id') ? absint(get_current_user_id()) : 0;
        $viewer_key = (string) ($payload['viewer_key'] ?: hw_ad_viewer_key($uid));
        $bid_id = (int) $payload['bid_id'];
        $slot_id = (int) $payload['slot_id'];
        $story_id = (int) $payload['story_id'];
        $surface = sanitize_key($surface_override !== '' ? $surface_override : (string) $payload['surface']);

        hw_ad_set_attribution($viewer_key, $story_id, $bid_id);

        global $wpdb;
        if (!is_object($wpdb) || !function_exists('hw_marketplace_table')) {
            return ['ok' => false, 'recorded' => false, 'reason' => 'db_unavailable'];
        }
        $impr_tbl = hw_marketplace_table('hw_ad_impressions');
        $since = gmdate('Y-m-d H:i:s', time() - HOUR_IN_SECONDS);
        $recent = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE bid_id = %d AND viewer_key = %s AND event_type = 'click' AND created_at >= %s LIMIT 1",
            $impr_tbl, $bid_id, $viewer_key, $since
        ));
        if ($recent > 0) {
            return ['ok' => true, 'recorded' => false, 'bid_id' => $bid_id, 'story_id' => $story_id, 'reason' => 'deduped'];
        }

        $wpdb->insert($impr_tbl, [
            'bid_id' => $bid_id, 'slot_id' => $slot_id, 'viewer_id' => $uid, 'viewer_key' => $viewer_key,
            'surface' => $surface, 'story_id' => $story_id, 'event_type' => 'click', 'created_at' => gmdate('Y-m-d H:i:s'),
        ], ['%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s']);

        $bids = hw_marketplace_table('hw_ad_bids');
        $wpdb->query($wpdb->prepare("UPDATE %i SET clicks = clicks + 1 WHERE id = %d", $bids, $bid_id));
        $row = $wpdb->get_row($wpdb->prepare("SELECT clicks, meta_json FROM %i WHERE id = %d", $bids, $bid_id), ARRAY_A);
        if (is_array($row) && function_exists('hw_ad_campaign_decode_meta')) {
            $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
            $meta['clicks'] = (int) ($row['clicks'] ?? 0);
            $wpdb->update($bids, ['meta_json' => wp_json_encode($meta)], ['id' => $bid_id], ['%s'], ['%d']);
        }
        return ['ok' => true, 'recorded' => true, 'bid_id' => $bid_id, 'story_id' => $story_id];
    }
}

if (!function_exists('hw_ad_attribute_conversion')) {
    function hw_ad_attribute_conversion(int $story_id, string $type, string $viewer_key = ''): bool {
        $story_id = absint($story_id);
        $type = sanitize_key($type);
        if ($story_id <= 0 || !in_array($type, ['follow', 'ch1_read'], true)) { return false; }
        $vk = $viewer_key !== '' ? $viewer_key : hw_ad_viewer_key();
        if ($vk === '') { return false; }
        $entry = hw_ad_get_attribution_map($vk)[(string) $story_id] ?? null;
        if (!is_array($entry) || empty($entry['bid_id'])) { return false; }
        $bid_id = absint($entry['bid_id']);

        global $wpdb;
        if (!is_object($wpdb) || !function_exists('hw_marketplace_table')) { return false; }
        hw_ad_campaigns_ensure_v12_columns();
        $impr_tbl = hw_marketplace_table('hw_ad_impressions');
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE bid_id = %d AND viewer_key = %s AND event_type = %s LIMIT 1",
            $impr_tbl, $bid_id, $vk, $type
        ));
        if ($exists > 0) { return false; }

        $bids = hw_marketplace_table('hw_ad_bids');
        $slot_id = (int) $wpdb->get_var($wpdb->prepare("SELECT slot_id FROM %i WHERE id = %d LIMIT 1", $bids, $bid_id));
        $uid = function_exists('get_current_user_id') ? absint(get_current_user_id()) : 0;
        $wpdb->insert($impr_tbl, [
            'bid_id' => $bid_id, 'slot_id' => $slot_id, 'viewer_id' => $uid, 'viewer_key' => $vk,
            'surface' => 'attribution', 'story_id' => $story_id, 'event_type' => $type, 'created_at' => gmdate('Y-m-d H:i:s'),
        ], ['%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s']);

        $col = $type === 'follow' ? 'attributed_follows' : 'attributed_reads';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- whitelisted column literal
        $wpdb->query($wpdb->prepare("UPDATE %i SET {$col} = {$col} + 1 WHERE id = %d", $bids, $bid_id));
        return true;
    }
}

/* ── Context targeting, daily pacing & weighted rotation ─────────────────── */

if (!function_exists('hw_ad_campaign_relevance_score')) {
    /** @param array<string,mixed> $dto @param array<string,mixed> $context */
    function hw_ad_campaign_relevance_score(array $dto, array $context = []): float {
        $ctx_genres = hw_ad_normalize_slug_list($context['genre'] ?? ($context['genres'] ?? []), 10);
        $ctx_tags = hw_ad_normalize_slug_list($context['tags'] ?? [], 15);
        $ctx_search = strtolower(trim(sanitize_text_field((string) ($context['search'] ?? ''))));

        $placement = sanitize_key((string) ($dto['placement'] ?? 'in_feed_card'));
        $story_id = absint($dto['story_id'] ?? 0);
        $target_genres = hw_ad_normalize_slug_list($dto['target_genres'] ?? [], 10);
        $target_tags = hw_ad_normalize_slug_list($dto['target_tags'] ?? [], 15);
        $target_kw = strtolower(trim((string) ($dto['target_keywords'] ?? '')));

        $story_genres = isset($dto['_story_genres']) && is_array($dto['_story_genres'])
            ? hw_ad_normalize_slug_list($dto['_story_genres'], 10)
            : ($story_id > 0 && function_exists('wp_get_post_terms') ? hw_ad_normalize_slug_list(wp_get_post_terms($story_id, 'genre', ['fields' => 'slugs']), 10) : []);
        $story_tags = isset($dto['_story_tags']) && is_array($dto['_story_tags'])
            ? hw_ad_normalize_slug_list($dto['_story_tags'], 15)
            : ($story_id > 0 && function_exists('wp_get_post_terms') ? hw_ad_normalize_slug_list(wp_get_post_terms($story_id, 'story_tag', ['fields' => 'slugs']), 15) : []);

        $all_genres = array_values(array_unique(array_merge($target_genres, $story_genres)));
        $all_tags = array_values(array_unique(array_merge($target_tags, $story_tags)));
        $genre_hit = $ctx_genres !== [] && array_intersect($ctx_genres, $all_genres) !== [];
        $tag_hit = $ctx_tags !== [] && array_intersect($ctx_tags, $all_tags) !== [];

        if ($ctx_genres !== [] && $target_genres !== [] && array_intersect($ctx_genres, $target_genres) === []) { return 0.0; }
        if ($ctx_tags !== [] && $target_tags !== [] && array_intersect($ctx_tags, $target_tags) === []) { return 0.0; }

        $search_hit = false;
        if ($ctx_search !== '') {
            $haystack = strtolower(implode(' ', array_filter([
                (string) ($dto['story_title'] ?? ''), (string) ($dto['hook'] ?? ''), $target_kw,
                implode(' ', $all_genres), implode(' ', $all_tags),
                $story_id > 0 && function_exists('get_post_field') ? wp_strip_all_tags((string) get_post_field('post_excerpt', $story_id)) : '',
            ])));
            if ($haystack !== '' && str_contains($haystack, $ctx_search)) {
                $search_hit = true;
            } else {
                foreach (array_filter(preg_split('/\s+/', $ctx_search) ?: [], static fn($w) => strlen($w) >= 3) as $tok) {
                    if ($haystack !== '' && str_contains($haystack, $tok)) { $search_hit = true; break; }
                }
            }
        }

        if ($placement === 'genre_rail') { return $ctx_genres !== [] ? ($genre_hit ? 3.0 : 0.0) : 1.0; }
        if ($placement === 'search_boost') {
            if ($ctx_search !== '') { return $search_hit ? 3.0 : ($tag_hit || $genre_hit ? 1.5 : 0.0); }
            if ($ctx_tags !== []) { return $tag_hit ? 2.5 : 0.0; }
            return 1.0;
        }
        return ($genre_hit ? 2.0 : 1.0) * ($tag_hit ? 1.75 : 1.0) * ($search_hit ? 1.5 : 1.0);
    }
}

if (!function_exists('hw_ad_campaign_daily_pacing_weight')) {
    /** @param array<string,mixed> $dto @return array{days_left:int,daily_target_embers:float,today_spent_embers:float,throttled:bool,weight:float} */
    function hw_ad_campaign_daily_pacing_weight(array $dto, int $today_impressions = 0, ?int $now = null): array {
        $ts = $now !== null ? $now : time();
        $days_left = max(1, (int) ($dto['days'] ?? 7));
        $end_str = (string) ($dto['period_end'] ?? '');
        if ($end_str !== '') {
            $end_ts = strtotime($end_str . ' UTC');
            if ($end_ts !== false) { $days_left = max(1, (int) ceil(max(1, $end_ts - $ts) / DAY_IN_SECONDS)); }
        }
        $rem_micro = isset($dto['remaining_micro_embers'])
            ? max(0, (int) $dto['remaining_micro_embers'])
            : max(0, (int) ($dto['remaining_embers'] ?? 0)) * HW_AD_MICRO_PER_EMBER;
        $cost_micro = max(1, (int) ($dto['cost_micro_per_imp'] ?? $dto['cpm_embers'] ?? 220));
        $daily_micro = (float) $rem_micro / (float) $days_left;
        $spent_micro = (float) (max(0, $today_impressions) * $cost_micro);
        $throttled = $daily_micro > 0.0 && $spent_micro >= $daily_micro;
        $headroom = $daily_micro > 0.0 ? max(0.05, min(1.0, ($daily_micro - $spent_micro) / $daily_micro)) : 1.0;
        return [
            'days_left' => $days_left,
            'daily_target_embers' => round($daily_micro / HW_AD_MICRO_PER_EMBER, 2),
            'today_spent_embers' => round($spent_micro / HW_AD_MICRO_PER_EMBER, 2),
            'throttled' => $throttled,
            'weight' => max(1.0, ($daily_micro / HW_AD_MICRO_PER_EMBER) * $headroom),
        ];
    }
}

if (!function_exists('hw_ad_campaign_weighted_pick')) {
    /** @param list<array<string,mixed>> $candidates @return list<array<string,mixed>> */
    function hw_ad_campaign_weighted_pick(array $candidates, int $limit, ?callable $rng = null): array {
        $limit = max(1, $limit);
        $unthrottled = [];
        $throttled = [];
        foreach ($candidates as $c) {
            if ((float) ($c['_weight'] ?? 0) <= 0.0) { continue; }
            if (!empty($c['_throttled'])) { $throttled[] = $c; } else { $unthrottled[] = $c; }
        }
        $draw = static function (array $pool, int $need, array $used) use ($rng): array {
            $picked = [];
            while ($need > 0 && $pool !== []) {
                $total = 0.0;
                foreach ($pool as $item) { $total += max(0.001, (float) ($item['_weight'] ?? 1.0)); }
                $u = $rng !== null ? (float) $rng() : (random_int(0, 999999) / 1000000.0);
                $r = max(0.0, min(0.999999, $u)) * $total;
                $acc = 0.0;
                $chosen_idx = 0;
                foreach ($pool as $idx => $item) {
                    $acc += max(0.001, (float) ($item['_weight'] ?? 1.0));
                    if ($r <= $acc) { $chosen_idx = $idx; break; }
                }
                $chosen = $pool[$chosen_idx];
                array_splice($pool, $chosen_idx, 1);
                $sid = (int) ($chosen['story_id'] ?? 0);
                if ($sid > 0 && isset($used[$sid])) { continue; }
                if ($sid > 0) { $used[$sid] = true; }
                $picked[] = $chosen;
                $need--;
            }
            return [$picked, $used];
        };
        [$picked, $used] = $draw($unthrottled, $limit, []);
        if (count($picked) < $limit && $throttled !== []) {
            [$extra] = $draw($throttled, $limit - count($picked), $used);
            $picked = array_merge($picked, $extra);
        }
        return $picked;
    }
}

/* ── Hourly expiry refund cron ───────────────────────────────────────────── */

if (!function_exists('hw_ad_campaigns_expire_and_refund')) {
    /** @return array{expired:int,refunded_campaigns:int,refunded_embers:int} */
    function hw_ad_campaigns_expire_and_refund(?int $now = null): array {
        global $wpdb;
        $stats = ['expired' => 0, 'refunded_campaigns' => 0, 'refunded_embers' => 0];
        if (!is_object($wpdb) || !function_exists('hw_marketplace_table')) { return $stats; }
        hw_ad_campaigns_ensure_v12_columns();
        $bids = hw_marketplace_table('hw_ad_bids');
        if (!(function_exists('hw_table_exists') ? hw_table_exists($bids) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $bids)) === $bids))) {
            return $stats;
        }
        $now_mysql = gmdate('Y-m-d H:i:s', $now !== null ? $now : time());
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE status IN ('open', 'paused') AND period_end IS NOT NULL AND period_end < %s ORDER BY id ASC LIMIT 100",
            $bids, $now_mysql
        ), ARRAY_A);
        foreach ((array) $rows as $row) {
            $cid = absint($row['id'] ?? 0);
            $bidder_id = absint($row['bidder_id'] ?? 0);
            if ($cid <= 0) { continue; }
            $meta = function_exists('hw_ad_campaign_decode_meta') ? hw_ad_campaign_decode_meta($row['meta_json'] ?? '') : [];
            $is_community = ($meta['source'] ?? 'author') === 'community';
            $impressions = hw_ad_campaign_row_impressions($row, $meta);
            $rem_micro = hw_ad_campaign_row_remaining_micro($row, $meta);
            $gross = max(0, (int) ($meta['gross_embers'] ?? $row['amount_embers'] ?? 0));
            $refund = (!$is_community && $bidder_id > 0)
                ? ($impressions === 0 ? $gross : (int) floor($rem_micro / HW_AD_MICRO_PER_EMBER))
                : 0;

            $meta['remaining_embers'] = 0;
            $meta['micro_initialized'] = true;
            $meta['expired_at'] = $now_mysql;
            if ($refund > 0) { $meta['expiry_refund_embers'] = $refund; }
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE %i SET status = 'ended', remaining_micro_embers = 0, meta_json = %s WHERE id = %d AND status IN ('open', 'paused')",
                $bids, wp_json_encode($meta), $cid
            ));
            if ((int) $updated < 1) { continue; }
            $stats['expired']++;
            if ($refund > 0 && function_exists('hw_embers_ledger_write')) {
                $key = function_exists('hw_ledger_key') ? hw_ledger_key(['ad', 'expire_refund', $cid, $bidder_id]) : ('ad_expire_refund_' . $cid . '_' . $bidder_id);
                hw_embers_ledger_write($bidder_id, 'escrow_refund', $refund, $key, [
                    'stream' => 'ads', 'hard' => true,
                    'reason' => $impressions === 0 ? 'campaign_expired_zero_impressions' : 'campaign_expired',
                    'campaign_id' => $cid,
                ]);
                $stats['refunded_campaigns']++;
                $stats['refunded_embers'] += $refund;
            }
        }
        return $stats;
    }
}

/* ── WordPress hooks: REST endpoints, click fallback, attribution & cron ─── */

if (function_exists('add_action')) {
    add_action('rest_api_init', static function () {
        if (!function_exists('register_rest_route')) { return; }
        register_rest_route('hw/v1', '/ads/impression', [
            'methods' => 'POST',
            'permission_callback' => '__return_true',
            'args' => [
                'imp_token' => ['required' => true, 'sanitize_callback' => 'sanitize_text_field'],
                'surface' => ['required' => false, 'sanitize_callback' => 'sanitize_key', 'default' => ''],
            ],
            'callback' => static function ($request) {
                $res = hw_ad_record_viewable_impression((string) $request->get_param('imp_token'), sanitize_key((string) $request->get_param('surface')));
                return new WP_REST_Response($res, !empty($res['ok']) ? 200 : 400);
            },
        ]);
        register_rest_route('hw/v1', '/ads/click', [
            'methods' => 'POST',
            'permission_callback' => '__return_true',
            'args' => [
                'click_token' => ['required' => true, 'sanitize_callback' => 'sanitize_text_field'],
                'surface' => ['required' => false, 'sanitize_callback' => 'sanitize_key', 'default' => ''],
            ],
            'callback' => static function ($request) {
                $res = hw_ad_record_click((string) $request->get_param('click_token'), sanitize_key((string) $request->get_param('surface')));
                return new WP_REST_Response($res, !empty($res['ok']) ? 200 : 400);
            },
        ]);
    });

    add_action('template_redirect', static function () {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed HMAC click token
        if (!empty($_GET['hw_ad_click'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed HMAC click token
            hw_ad_record_click(sanitize_text_field(wp_unslash((string) $_GET['hw_ad_click'])), 'landing');
            return;
        }
        // First-party 7-day promo attribution via ?hw_promo_bid={bid_id} (strictly quarantined from organic scores).
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public promo attribution query param
        if (!empty($_GET['hw_promo_bid'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public promo attribution query param
            $promo_bid_id = absint(wp_unslash((string) $_GET['hw_promo_bid']));
            if ($promo_bid_id > 0) {
                $story_id = 0;
                if (function_exists('is_singular') && is_singular('story') && function_exists('get_the_ID')) {
                    $story_id = absint(get_the_ID());
                } elseif (function_exists('is_singular') && is_singular('chapter') && function_exists('get_the_ID')) {
                    $cid = absint(get_the_ID());
                    $story_id = absint(get_post_meta($cid, 'story', true));
                    if ($story_id <= 0) {
                        $story_id = absint(get_post_meta($cid, 'story_id', true));
                    }
                }
                hw_ad_record_promo_bid_landing($promo_bid_id, $story_id);
            }
        }
    }, 5);

    add_action('hw_interaction_event', static function ($story_id, $type, $action = 'added') {
        if (sanitize_key((string) $type) === 'follow' && sanitize_key((string) $action) === 'added') {
            hw_ad_attribute_conversion(absint($story_id), 'follow');
        }
    }, 20, 3);
    add_action('hw_reader_interaction_toggled', static function ($story_id, $type, $active = true) {
        if ($active && sanitize_key((string) $type) === 'follow') { hw_ad_attribute_conversion(absint($story_id), 'follow'); }
    }, 20, 3);
    add_action('hw_reader_status_changed', static function ($story_id, $status, $old_status = '') {
        if (in_array(sanitize_key((string) $status), ['want_to_read', 'currently_reading'], true) && (string) $old_status === '') {
            hw_ad_attribute_conversion(absint($story_id), 'follow');
        }
    }, 20, 3);
    add_action('hw_reader_status_updated', static function ($story_id, $status) {
        if (in_array(sanitize_key((string) $status), ['want_to_read', 'currently_reading'], true)) {
            hw_ad_attribute_conversion(absint($story_id), 'follow');
        }
    }, 20, 2);
    add_action('hw_tracking_chapter_opened', static function ($story_id) { hw_ad_attribute_conversion(absint($story_id), 'ch1_read'); }, 20, 1);
    add_action('hw_tracking_chapter_open', static function ($story_id) { hw_ad_attribute_conversion(absint($story_id), 'ch1_read'); }, 20, 1);

    add_action('hw_ad_campaigns_expire_cron', static function () { hw_ad_campaigns_expire_and_refund(); });
    add_action('init', static function () {
        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_event') && !wp_next_scheduled('hw_ad_campaigns_expire_cron')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'hw_ad_campaigns_expire_cron');
        }
    }, 30);
}

/* ── First-party ?hw_promo_bid landing attribution & Campaign ROI Metrics ── */

if (!function_exists('hw_ad_record_promo_bid_landing')) {
    /**
     * Propagate ?hw_promo_bid={bid_id} into the 7-day first-party attribution
     * cookie/transient and record a deduped click + attributed open.
     * Strictly quarantined from organic ranking scores.
     *
     * @return array{ok:bool,recorded:bool,bid_id:int,story_id:int,reason?:string}
     */
    function hw_ad_record_promo_bid_landing(int $bid_id, int $story_id = 0, ?string $user_agent = null): array {
        $bid_id = absint($bid_id);
        $story_id = absint($story_id);
        if ($bid_id <= 0) {
            return ['ok' => false, 'recorded' => false, 'bid_id' => 0, 'story_id' => $story_id, 'reason' => 'invalid_bid'];
        }
        $ua = $user_agent !== null
            ? $user_agent
            : (isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT'])) : '');
        if (hw_ad_is_bot_ua($ua)) {
            return ['ok' => true, 'recorded' => false, 'bid_id' => $bid_id, 'story_id' => $story_id, 'reason' => 'bot'];
        }

        global $wpdb;
        if (!is_object($wpdb) || !function_exists('hw_marketplace_table')) {
            return ['ok' => false, 'recorded' => false, 'bid_id' => $bid_id, 'story_id' => $story_id, 'reason' => 'db_unavailable'];
        }
        hw_ad_campaigns_ensure_v12_columns();
        $bids = hw_marketplace_table('hw_ad_bids');
        $row = $wpdb->get_row($wpdb->prepare("SELECT id, slot_id, story_id FROM %i WHERE id = %d LIMIT 1", $bids, $bid_id), ARRAY_A);
        if (!is_array($row) || empty($row['story_id'])) {
            return ['ok' => false, 'recorded' => false, 'bid_id' => $bid_id, 'story_id' => $story_id, 'reason' => 'not_found'];
        }
        $bid_story_id = absint($row['story_id']);
        if ($story_id > 0 && $bid_story_id !== $story_id) {
            return ['ok' => false, 'recorded' => false, 'bid_id' => $bid_id, 'story_id' => $story_id, 'reason' => 'story_mismatch'];
        }
        $story_id = $bid_story_id;

        $uid = function_exists('get_current_user_id') ? absint(get_current_user_id()) : 0;
        $viewer_key = hw_ad_viewer_key($uid);
        hw_ad_set_attribution($viewer_key, $story_id, $bid_id);

        $impr_tbl = hw_marketplace_table('hw_ad_impressions');
        $since = gmdate('Y-m-d H:i:s', time() - HOUR_IN_SECONDS);
        $recent = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE bid_id = %d AND viewer_key = %s AND event_type = 'click' AND created_at >= %s LIMIT 1",
            $impr_tbl, $bid_id, $viewer_key, $since
        ));
        $recorded = false;
        if ($recent <= 0) {
            $wpdb->insert($impr_tbl, [
                'bid_id' => $bid_id,
                'slot_id' => absint($row['slot_id'] ?? 0),
                'viewer_id' => $uid,
                'viewer_key' => $viewer_key,
                'surface' => 'promo_bid',
                'story_id' => $story_id,
                'event_type' => 'click',
                'created_at' => gmdate('Y-m-d H:i:s'),
            ], ['%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s']);
            $wpdb->query($wpdb->prepare("UPDATE %i SET clicks = clicks + 1 WHERE id = %d", $bids, $bid_id));
            $recorded = true;
        }
        hw_ad_attribute_conversion($story_id, 'ch1_read', $viewer_key);

        return ['ok' => true, 'recorded' => $recorded, 'bid_id' => $bid_id, 'story_id' => $story_id];
    }
}

if (!function_exists('hw_ad_campaign_compute_roi_metrics')) {
    /**
     * Pure ROI metrics calculator for Studio Promotions & Analytics.
     *
     * @param array{impressions?:int,clicks?:int,attributed_opens?:int,attributed_follows?:int,spent_embers?:int} $counts
     * @return array{
     *   impressions:int,
     *   clicks:int,
     *   ctr:float,
     *   attributed_opens:int,
     *   attributed_follows:int,
     *   cost_per_follow_embers:?float
     * }
     */
    function hw_ad_campaign_compute_roi_metrics(array $counts): array {
        $impressions = max(0, (int) ($counts['impressions'] ?? 0));
        $clicks = max(0, (int) ($counts['clicks'] ?? 0));
        $opens = max(0, (int) ($counts['attributed_opens'] ?? 0));
        $follows = max(0, (int) ($counts['attributed_follows'] ?? 0));
        $spent = max(0, (int) ($counts['spent_embers'] ?? 0));

        $ctr = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
        $cpf = $follows > 0 ? round($spent / $follows, 2) : null;

        return [
            'impressions' => $impressions,
            'clicks' => $clicks,
            'ctr' => $ctr,
            'attributed_opens' => $opens,
            'attributed_follows' => $follows,
            'cost_per_follow_embers' => $cpf,
        ];
    }
}

if (!function_exists('hw_ad_campaign_roi_metrics')) {
    /**
     * Return ROI attribution metrics for a single campaign ID.
     *
     * @return array{
     *   impressions:int,
     *   clicks:int,
     *   ctr:float,
     *   attributed_opens:int,
     *   attributed_follows:int,
     *   cost_per_follow_embers:?float
     * }
     */
    function hw_ad_campaign_roi_metrics(int $campaign_id): array {
        $campaign_id = absint($campaign_id);
        $empty = hw_ad_campaign_compute_roi_metrics([]);
        if ($campaign_id <= 0) {
            return $empty;
        }
        global $wpdb;
        if (!is_object($wpdb) || !function_exists('hw_marketplace_table')) {
            return $empty;
        }
        hw_ad_campaigns_ensure_v12_columns();
        $bids = hw_marketplace_table('hw_ad_bids');
        if (!(function_exists('hw_table_exists') ? hw_table_exists($bids) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $bids)) === $bids))) {
            return $empty;
        }
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d LIMIT 1", $bids, $campaign_id), ARRAY_A);
        if (!is_array($row)) {
            return $empty;
        }
        $meta = function_exists('hw_ad_campaign_decode_meta') ? hw_ad_campaign_decode_meta($row['meta_json'] ?? '') : [];
        $impressions = hw_ad_campaign_row_impressions($row, $meta);
        $clicks = hw_ad_campaign_row_clicks($row, $meta);
        $budget = max(0, (int) ($row['amount_embers'] ?? 0));
        $remaining = (int) floor(hw_ad_campaign_row_remaining_micro($row, $meta) / HW_AD_MICRO_PER_EMBER);
        $spent = max(0, $budget - $remaining);

        return hw_ad_campaign_compute_roi_metrics([
            'impressions' => $impressions,
            'clicks' => $clicks,
            'attributed_opens' => max(0, (int) ($row['attributed_reads'] ?? 0)),
            'attributed_follows' => max(0, (int) ($row['attributed_follows'] ?? 0)),
            'spent_embers' => $spent,
        ]);
    }
}
