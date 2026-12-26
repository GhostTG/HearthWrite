<?php
/**
 * Self-Serve Affiliate Link Generator, ?ref= Attribution Engine,
 * Commission Ledger, Stripe Webhook Fulfillment & WP Admin Manager.
 *
 * Locked economics:
 * - Reader Premium (365-day window from signup): 20% standard (2000 bps) / 25% partner (2500 bps)
 * - Author Premium (365-day window from signup): 25% standard (2500 bps) / 30% partner (3000 bps)
 * - First Ember Pack Bonus: one-time 10% (1000 bps) per referred buyer (non-voided)
 * - 30-day pending hold before commissions mature to payable
 * - Auto-tier promotion standard -> partner at 25+ distinct non-voided conversions (unless admin-pinned)
 * - $50.00 (5000 cents) minimum Stripe Connect payout
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_AFFILIATES_DB_VERSION')) {
    define('HW_AFFILIATES_DB_VERSION', '1.0.0');
}
if (!defined('HW_AFF_PARTNER_THRESHOLD')) {
    define('HW_AFF_PARTNER_THRESHOLD', 25);
}
if (!defined('HW_AFF_PAYOUT_MIN_CENTS')) {
    define('HW_AFF_PAYOUT_MIN_CENTS', 5000);
}
if (!defined('HW_AFF_HOLD_DAYS')) {
    define('HW_AFF_HOLD_DAYS', 30);
}
if (!defined('HW_AFF_SUB_WINDOW_DAYS')) {
    define('HW_AFF_SUB_WINDOW_DAYS', 365);
}
if (!defined('HW_AFF_COOKIE_NAME')) {
    define('HW_AFF_COOKIE_NAME', 'hw_aff_ref');
}
if (!defined('HW_AFF_COOKIE_DAYS')) {
    define('HW_AFF_COOKIE_DAYS', 30);
}
if (!defined('HW_AFF_NONCE_ACTION')) {
    define('HW_AFF_NONCE_ACTION', 'hw_affiliate_self_nonce');
}

/* -------------------------------------------------------------------------
 * Tables & Schema Installer (registered in HearthWriteSchema.php)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliates_links_table')) {
    function hw_affiliates_links_table(): string {
        global $wpdb;
        return function_exists('hw_monetization_table')
            ? (string) hw_monetization_table('hw_affiliate_links')
            : ($wpdb->prefix . 'hw_affiliate_links');
    }
}

if (!function_exists('hw_affiliates_commissions_table')) {
    function hw_affiliates_commissions_table(): string {
        global $wpdb;
        return function_exists('hw_monetization_table')
            ? (string) hw_monetization_table('hw_affiliate_commissions')
            : ($wpdb->prefix . 'hw_affiliate_commissions');
    }
}

if (!function_exists('hw_affiliates_install')) {
    /**
     * Install or upgrade the affiliate links and commissions tables.
     * Invoked via HearthWriteSchema.php / infra/migrations/0014-affiliates.php.
     */
    function hw_affiliates_install(): void {
        if (get_option('hw_affiliates_db_version') === HW_AFFILIATES_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $links_table = hw_affiliates_links_table();
        $commissions_table = hw_affiliates_commissions_table();
        $charset = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE {$links_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            code VARCHAR(32) NOT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'active',
            tier VARCHAR(24) NOT NULL DEFAULT 'standard',
            platform VARCHAR(64) NOT NULL DEFAULT '',
            channel_url VARCHAR(300) NOT NULL DEFAULT '',
            clicks_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            signups_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            conversions_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_user_id (user_id),
            UNIQUE KEY uniq_code (code),
            KEY idx_status_tier (status, tier),
            KEY idx_created_at (created_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$commissions_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            affiliate_user_id BIGINT UNSIGNED NOT NULL,
            referred_user_id BIGINT UNSIGNED NOT NULL,
            link_id BIGINT UNSIGNED NOT NULL,
            event_type VARCHAR(32) NOT NULL,
            provider_event_id VARCHAR(128) NOT NULL,
            gross_cents INT UNSIGNED NOT NULL DEFAULT 0,
            rate_bps SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            commission_cents INT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'pending',
            available_at DATETIME NOT NULL,
            paid_at DATETIME NULL,
            payout_ref VARCHAR(128) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_provider_event (provider_event_id),
            KEY idx_affiliate_status (affiliate_user_id, status, available_at),
            KEY idx_referred_event (referred_user_id, event_type, status),
            KEY idx_link_status (link_id, status),
            KEY idx_status_available (status, available_at),
            KEY idx_payout_ref (payout_ref)
        ) {$charset};");

        update_option('hw_affiliates_db_version', HW_AFFILIATES_DB_VERSION, false);
        hw_affiliates_tables_ready(false, true);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_affiliates_tables_ready')) {
    function hw_affiliates_tables_ready(bool $auto_install = false, bool $reset = false): bool {
        static $ready = null;
        if ($reset) {
            $ready = null;
            return false;
        }
        if ($ready === true) {
            return true;
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) {
            return false;
        }
        $links = hw_affiliates_links_table();
        $comms = hw_affiliates_commissions_table();
        if (
            $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $links)) === $links
            && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $comms)) === $comms
        ) {
            $ready = true;
            return true;
        }
        if (!$auto_install) {
            return false;
        }
        delete_option('hw_affiliates_db_version');
        if (function_exists('hw_schema_run_installer_now')) {
            hw_schema_run_installer_now('hw_affiliates_install');
        } else {
            hw_affiliates_install();
        }
        if (
            $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $links)) === $links
            && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $comms)) === $comms
        ) {
            $ready = true;
            return true;
        }
        return false;
    }
}

/* -------------------------------------------------------------------------
 * Configuration, Validation & Anti-Abuse Helpers
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliate_partner_threshold')) {
    function hw_affiliate_partner_threshold(): int {
        return max(1, (int) apply_filters('hw_affiliate_partner_threshold', HW_AFF_PARTNER_THRESHOLD));
    }
}

if (!function_exists('hw_affiliate_payout_min_cents')) {
    function hw_affiliate_payout_min_cents(): int {
        return max(100, (int) apply_filters('hw_affiliate_payout_min_cents', HW_AFF_PAYOUT_MIN_CENTS));
    }
}

if (!function_exists('hw_affiliate_allowed_platforms')) {
    /** @return list<string> */
    function hw_affiliate_allowed_platforms(): array {
        return [
            'YouTube',
            'TikTok / Reels / Shorts',
            'Newsletter / Substack',
            'Blog / Review Site',
            'Podcast',
            'Discord / Community',
            'Other',
        ];
    }
}

if (!function_exists('hw_affiliate_reserved_codes')) {
    /** @return list<string> */
    function hw_affiliate_reserved_codes(): array {
        $reserved = [
            'admin', 'administrator', 'hearthwrite', 'hearth', 'support', 'staff', 'official', 'root',
            'api', 'login', 'register', 'logout', 'studio', 'premium', 'wallet', 'explore',
            'collections', 'library', 'rankings', 'affiliates', 'affiliate', 'partner', 'partners',
            'founding', 'founder', 'founding-authors', 'help', 'guidebook', 'settings', 'profile',
            'messages', 'notifications', 'communities', 'social', 'cosmetics', 'mod', 'moderator',
            'system', 'null', 'undefined', 'test', 'demo', 'billing', 'stripe', 'payout',
            'security', 'privacy', 'terms', 'about', 'guidelines', 'contact',
        ];
        return array_values(array_unique(array_map('strtolower', (array) apply_filters('hw_affiliate_reserved_codes', $reserved))));
    }
}

if (!function_exists('hw_affiliate_normalize_code')) {
    function hw_affiliate_normalize_code(string $raw): string {
        return strtolower(trim($raw));
    }
}

if (!function_exists('hw_affiliate_validate_code')) {
    /** @return array{ok:bool,code:string,error:string} */
    function hw_affiliate_validate_code(string $raw): array {
        $code = hw_affiliate_normalize_code($raw);
        if (!preg_match('/^[a-z0-9_-]{3,24}$/', $code)) {
            return ['ok' => false, 'code' => '', 'error' => 'invalid_code'];
        }
        if (in_array($code, hw_affiliate_reserved_codes(), true)) {
            return ['ok' => false, 'code' => '', 'error' => 'reserved_code'];
        }
        return ['ok' => true, 'code' => $code, 'error' => ''];
    }
}

if (!function_exists('hw_affiliate_validate_platform')) {
    /** @return array{ok:bool,platform:string,error:string} */
    function hw_affiliate_validate_platform(string $raw): array {
        $clean = trim(sanitize_text_field($raw));
        if ($clean === '') {
            return ['ok' => true, 'platform' => '', 'error' => ''];
        }
        if (!in_array($clean, hw_affiliate_allowed_platforms(), true)) {
            return ['ok' => false, 'platform' => '', 'error' => 'invalid_platform'];
        }
        return ['ok' => true, 'platform' => $clean, 'error' => ''];
    }
}

if (!function_exists('hw_affiliate_validate_channel_url')) {
    /** @return array{ok:bool,url:string,error:string} */
    function hw_affiliate_validate_channel_url(string $raw): array {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return ['ok' => true, 'url' => '', 'error' => ''];
        }
        $url = esc_url_raw($trimmed, ['http', 'https']);
        if ($url === '' || strlen($url) > 300) {
            return ['ok' => false, 'url' => '', 'error' => 'invalid_url'];
        }
        if (!preg_match('#^https?://[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+(?::\d{2,5})?(?:/.*)?$#i', $url)) {
            return ['ok' => false, 'url' => '', 'error' => 'invalid_url'];
        }
        return ['ok' => true, 'url' => $url, 'error' => ''];
    }
}

if (!function_exists('hw_affiliate_normalize_email')) {
    /** Normalize email for self-referral defense: lowercase, strip +tag, strip Gmail dots. */
    function hw_affiliate_normalize_email(string $email): string {
        $email = strtolower(trim($email));
        if ($email === '' || strpos($email, '@') === false) {
            return '';
        }
        [$local, $domain] = explode('@', $email, 2);
        $local = trim($local);
        $domain = trim($domain);
        if ($local === '' || $domain === '') {
            return '';
        }
        $plus = strpos($local, '+');
        if ($plus !== false) {
            $local = substr($local, 0, $plus);
        }
        if ($domain === 'googlemail.com') {
            $domain = 'gmail.com';
        }
        if ($domain === 'gmail.com') {
            $local = str_replace('.', '', $local);
        }
        return $local === '' ? '' : ($local . '@' . $domain);
    }
}

if (!function_exists('hw_affiliate_is_self_referral')) {
    /** Fail-closed self-referral check enforcing distinct user IDs AND distinct normalized emails. */
    function hw_affiliate_is_self_referral(int $affiliate_user_id, int $referred_user_id): bool {
        if ($affiliate_user_id <= 0 || $referred_user_id <= 0 || $affiliate_user_id === $referred_user_id) {
            return true;
        }
        $aff_user = get_userdata($affiliate_user_id);
        $ref_user = get_userdata($referred_user_id);
        if (!$aff_user || !$ref_user) {
            return true;
        }
        $aff_email = hw_affiliate_normalize_email((string) ($aff_user->user_email ?? ''));
        $ref_email = hw_affiliate_normalize_email((string) ($ref_user->user_email ?? ''));
        return $aff_email === '' || $ref_email === '' || $aff_email === $ref_email;
    }
}

if (!function_exists('hw_affiliate_build_url')) {
    function hw_affiliate_build_url(string $code, string $path = '/'): string {
        $code = hw_affiliate_normalize_code($code);
        return $code === '' ? '' : esc_url_raw(add_query_arg('ref', $code, home_url($path)));
    }
}

if (!function_exists('hw_affiliate_format_cents')) {
    function hw_affiliate_format_cents(int $cents): string {
        return ($cents < 0 ? '-' : '') . '$' . number_format(abs($cents) / 100, 2);
    }
}

/* -------------------------------------------------------------------------
 * Link Queries & Code Generation
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliate_cast_link_row')) {
    /**
     * @param array<string,mixed>|null $row
     * @return array{id:int,user_id:int,code:string,status:string,tier:string,platform:string,channel_url:string,clicks_count:int,signups_count:int,conversions_count:int,created_at:string,updated_at:string}|null
     */
    function hw_affiliate_cast_link_row($row): ?array {
        if (!is_array($row) || empty($row['id'])) {
            return null;
        }
        $status = in_array((string) ($row['status'] ?? ''), ['active', 'suspended'], true) ? (string) $row['status'] : 'suspended';
        $tier = in_array((string) ($row['tier'] ?? ''), ['standard', 'partner'], true) ? (string) $row['tier'] : 'standard';
        return [
            'id' => (int) $row['id'],
            'user_id' => (int) ($row['user_id'] ?? 0),
            'code' => (string) ($row['code'] ?? ''),
            'status' => $status,
            'tier' => $tier,
            'platform' => (string) ($row['platform'] ?? ''),
            'channel_url' => (string) ($row['channel_url'] ?? ''),
            'clicks_count' => max(0, (int) ($row['clicks_count'] ?? 0)),
            'signups_count' => max(0, (int) ($row['signups_count'] ?? 0)),
            'conversions_count' => max(0, (int) ($row['conversions_count'] ?? 0)),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_affiliate_get_link_by_code')) {
    /** @return array{id:int,user_id:int,code:string,status:string,tier:string,platform:string,channel_url:string,clicks_count:int,signups_count:int,conversions_count:int,created_at:string,updated_at:string}|null */
    function hw_affiliate_get_link_by_code(string $code): ?array {
        $code = hw_affiliate_normalize_code($code);
        if ($code === '' || !preg_match('/^[a-z0-9_-]{3,24}$/', $code) || !hw_affiliates_tables_ready()) {
            return null;
        }
        global $wpdb;
        return hw_affiliate_cast_link_row($wpdb->get_row($wpdb->prepare(
            'SELECT id, user_id, code, status, tier, platform, channel_url, clicks_count, signups_count, conversions_count, created_at, updated_at FROM %i WHERE code = %s LIMIT 1',
            hw_affiliates_links_table(),
            $code
        ), ARRAY_A));
    }
}

if (!function_exists('hw_affiliate_get_link_by_user')) {
    /** @return array{id:int,user_id:int,code:string,status:string,tier:string,platform:string,channel_url:string,clicks_count:int,signups_count:int,conversions_count:int,created_at:string,updated_at:string}|null */
    function hw_affiliate_get_link_by_user(int $user_id): ?array {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !hw_affiliates_tables_ready()) {
            return null;
        }
        global $wpdb;
        return hw_affiliate_cast_link_row($wpdb->get_row($wpdb->prepare(
            'SELECT id, user_id, code, status, tier, platform, channel_url, clicks_count, signups_count, conversions_count, created_at, updated_at FROM %i WHERE user_id = %d LIMIT 1',
            hw_affiliates_links_table(),
            $user_id
        ), ARRAY_A));
    }
}

if (!function_exists('hw_affiliate_get_link_by_id')) {
    /** @return array{id:int,user_id:int,code:string,status:string,tier:string,platform:string,channel_url:string,clicks_count:int,signups_count:int,conversions_count:int,created_at:string,updated_at:string}|null */
    function hw_affiliate_get_link_by_id(int $link_id): ?array {
        $link_id = absint($link_id);
        if ($link_id <= 0 || !hw_affiliates_tables_ready()) {
            return null;
        }
        global $wpdb;
        return hw_affiliate_cast_link_row($wpdb->get_row($wpdb->prepare(
            'SELECT id, user_id, code, status, tier, platform, channel_url, clicks_count, signups_count, conversions_count, created_at, updated_at FROM %i WHERE id = %d LIMIT 1',
            hw_affiliates_links_table(),
            $link_id
        ), ARRAY_A));
    }
}

if (!function_exists('hw_affiliate_suggest_code')) {
    function hw_affiliate_suggest_code(int $user_id): string {
        $user_id = absint($user_id);
        $user = $user_id > 0 ? get_userdata($user_id) : false;
        $raw = $user ? (string) ($user->user_nicename ?: ($user->user_login ?: '')) : '';
        $base = trim((string) preg_replace('/[-_]{2,}/', '-', (string) preg_replace('/[^a-z0-9_-]+/', '-', strtolower($raw))), '-_');
        if (strlen($base) > 18) {
            $base = trim(substr($base, 0, 18), '-_');
        }
        if (strlen($base) < 3) {
            $base = 'creator-' . ($user_id > 0 ? $user_id : 1);
        }
        if (empty(hw_affiliate_validate_code($base)['ok'])) {
            $base = 'hw-' . substr($base, 0, 15);
            if (strlen($base) < 3) {
                $base = 'creator-' . ($user_id > 0 ? $user_id : 1);
            }
        }
        return substr($base, 0, 24);
    }
}

if (!function_exists('hw_affiliate_generate_unique_code')) {
    function hw_affiliate_generate_unique_code(int $user_id): string {
        $base = hw_affiliate_suggest_code($user_id);
        $valid = hw_affiliate_validate_code($base);
        if (!empty($valid['ok']) && hw_affiliate_get_link_by_code($valid['code']) === null) {
            return $valid['code'];
        }
        $prefix = substr(trim($base, '-_'), 0, 18);
        if (strlen($prefix) < 2) {
            $prefix = 'hw';
        }
        for ($i = 0; $i < 16; $i++) {
            $candidate = $prefix . '-' . strtolower(substr(bin2hex(random_bytes(3)), 0, 4));
            $check = hw_affiliate_validate_code($candidate);
            if (!empty($check['ok']) && hw_affiliate_get_link_by_code($check['code']) === null) {
                return $check['code'];
            }
        }
        return 'u' . absint($user_id) . '-' . strtolower(substr(bin2hex(random_bytes(4)), 0, 6));
    }
}

/* -------------------------------------------------------------------------
 * HMAC-Signed Attribution Cookie & ?ref=<code> Capture
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliate_cookie_secret')) {
    function hw_affiliate_cookie_secret(): string {
        $salt = function_exists('wp_salt')
            ? (string) wp_salt('auth')
            : (defined('AUTH_SALT') ? (string) AUTH_SALT : 'hw_affiliate_cookie_fallback');
        return (string) apply_filters('hw_affiliate_cookie_secret', hash('sha256', 'hw_aff_ref_hmac_v1|' . $salt));
    }
}

if (!function_exists('hw_affiliate_sign_cookie')) {
    /** Format: <code>.<ts>.<hmac_sha256> */
    function hw_affiliate_sign_cookie(string $code, int $ts = 0): string {
        $code = hw_affiliate_normalize_code($code);
        $ts = $ts > 0 ? $ts : time();
        $payload = $code . '.' . $ts;
        return $payload . '.' . hash_hmac('sha256', $payload, hw_affiliate_cookie_secret());
    }
}

if (!function_exists('hw_affiliate_parse_cookie')) {
    /** @return array{code:string,ts:int}|null */
    function hw_affiliate_parse_cookie(string $raw, int $now = 0): ?array {
        $parts = explode('.', trim($raw));
        if (count($parts) !== 3) {
            return null;
        }
        [$code_raw, $ts_str, $sig] = $parts;
        $code = hw_affiliate_normalize_code($code_raw);
        if (!preg_match('/^[a-z0-9_-]{3,24}$/', $code) || $ts_str === '' || !ctype_digit($ts_str) || !preg_match('/^[a-f0-9]{64}$/', $sig)) {
            return null;
        }
        $ts = (int) $ts_str;
        $now = $now > 0 ? $now : time();
        if ($ts <= 0 || $ts > ($now + 300) || ($now - $ts) > (HW_AFF_COOKIE_DAYS * DAY_IN_SECONDS)) {
            return null;
        }
        $expected = hash_hmac('sha256', $code . '.' . $ts_str, hw_affiliate_cookie_secret());
        return hash_equals($expected, $sig) ? ['code' => $code, 'ts' => $ts] : null;
    }
}

if (!function_exists('hw_affiliate_read_cookie_raw')) {
    function hw_affiliate_read_cookie_raw(): string {
        if (!isset($_COOKIE[HW_AFF_COOKIE_NAME]) || is_array($_COOKIE[HW_AFF_COOKIE_NAME])) {
            return '';
        }
        return sanitize_text_field(wp_unslash((string) $_COOKIE[HW_AFF_COOKIE_NAME]));
    }
}

if (!function_exists('hw_affiliate_client_ip')) {
    function hw_affiliate_client_ip(): string {
        if (!isset($_SERVER['REMOTE_ADDR']) || is_array($_SERVER['REMOTE_ADDR'])) {
            return 'unknown';
        }
        $ip = trim(sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])));
        return $ip !== '' ? $ip : 'unknown';
    }
}

if (!function_exists('hw_affiliate_set_cookie_value')) {
    function hw_affiliate_set_cookie_value(string $cookie_val, int $expires): void {
        if (!headers_sent()) {
            setcookie(HW_AFF_COOKIE_NAME, $cookie_val, [
                'expires' => $expires,
                'path' => (defined('COOKIEPATH') && COOKIEPATH) ? COOKIEPATH : '/',
                'domain' => defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '',
                'secure' => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE[HW_AFF_COOKIE_NAME] = $cookie_val;
    }
}

if (!function_exists('hw_affiliate_process_ref_visit')) {
    /**
     * @param string $raw_code
     * @param array{current_user_id?:int,existing_cookie?:string,ip?:string,now?:int,send_cookie?:bool} $opts
     * @return array{tracked:bool,cookie_set:bool,click_counted:bool,reason:string,code:string,cookie_value?:string}
     */
    function hw_affiliate_process_ref_visit(string $raw_code, array $opts = []): array {
        $code = hw_affiliate_normalize_code($raw_code);
        if (!preg_match('/^[a-z0-9_-]{3,24}$/', $code)) {
            return ['tracked' => false, 'cookie_set' => false, 'click_counted' => false, 'reason' => 'invalid_code', 'code' => ''];
        }
        if (!hw_affiliates_tables_ready()) {
            return ['tracked' => false, 'cookie_set' => false, 'click_counted' => false, 'reason' => 'tables_missing', 'code' => $code];
        }
        $link = hw_affiliate_get_link_by_code($code);
        if ($link === null || $link['status'] !== 'active') {
            return ['tracked' => false, 'cookie_set' => false, 'click_counted' => false, 'reason' => 'inactive_or_unknown', 'code' => $code];
        }

        $current_user_id = array_key_exists('current_user_id', $opts)
            ? absint($opts['current_user_id'])
            : (is_user_logged_in() ? get_current_user_id() : 0);
        if ($current_user_id > 0 && $current_user_id === $link['user_id']) {
            return ['tracked' => false, 'cookie_set' => false, 'click_counted' => false, 'reason' => 'self_click', 'code' => $code];
        }

        $now = !empty($opts['now']) ? (int) $opts['now'] : time();
        $existing_raw = array_key_exists('existing_cookie', $opts) ? (string) $opts['existing_cookie'] : hw_affiliate_read_cookie_raw();
        $preserve_existing = false;
        if ($existing_raw !== '') {
            $parsed_existing = hw_affiliate_parse_cookie($existing_raw, $now);
            if ($parsed_existing !== null) {
                $existing_link = hw_affiliate_get_link_by_code($parsed_existing['code']);
                if ($existing_link !== null && $existing_link['status'] === 'active' && ($current_user_id <= 0 || $current_user_id !== $existing_link['user_id'])) {
                    $preserve_existing = true;
                }
            }
        }

        $cookie_set = false;
        $cookie_val = '';
        if (!$preserve_existing) {
            $cookie_val = hw_affiliate_sign_cookie($link['code'], $now);
            if (!array_key_exists('send_cookie', $opts) || (bool) $opts['send_cookie']) {
                hw_affiliate_set_cookie_value($cookie_val, $now + (HW_AFF_COOKIE_DAYS * DAY_IN_SECONDS));
            }
            $cookie_set = true;
        }

        $ip = array_key_exists('ip', $opts) ? (string) $opts['ip'] : hw_affiliate_client_ip();
        $dedupe_key = 'hw_aff_clk_' . substr(hash('sha256', $link['id'] . '|' . $ip . '|' . hw_affiliate_cookie_secret()), 0, 24);
        $click_counted = false;
        if (!get_transient($dedupe_key)) {
            set_transient($dedupe_key, 1, HOUR_IN_SECONDS);
            global $wpdb;
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE %i SET clicks_count = clicks_count + 1, updated_at = %s WHERE id = %d AND status = 'active'",
                hw_affiliates_links_table(),
                gmdate('Y-m-d H:i:s', $now),
                $link['id']
            ));
            $click_counted = ($updated !== false && (int) $updated > 0);
        }

        return [
            'tracked' => true,
            'cookie_set' => $cookie_set,
            'click_counted' => $click_counted,
            'reason' => $preserve_existing ? 'first_touch_preserved' : 'captured',
            'code' => $link['code'],
            'cookie_value' => $cookie_val,
        ];
    }
}

if (!function_exists('hw_affiliate_capture_ref_visit')) {
    function hw_affiliate_capture_ref_visit(): void {
        if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg' || is_admin()) {
            return;
        }
        if ((function_exists('wp_doing_ajax') && wp_doing_ajax()) || (defined('REST_REQUEST') && REST_REQUEST) || (function_exists('wp_doing_cron') && wp_doing_cron())) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public inbound referral query parameter
        if (!isset($_GET['ref']) || is_array($_GET['ref'])) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public inbound referral query parameter
        $raw_ref = sanitize_text_field(wp_unslash((string) $_GET['ref']));
        if ($raw_ref !== '') {
            hw_affiliate_process_ref_visit($raw_ref);
        }
    }
}
add_action('init', 'hw_affiliate_capture_ref_visit', 5);

require_once __DIR__ . '/HearthWriteAffiliatesLedger.php';
require_once __DIR__ . '/HearthWriteAffiliatesHandlers.php';
