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

/* -------------------------------------------------------------------------
 * Signup Attribution (user_register hook)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliate_attribute_signup')) {
    /** @return array{attributed:bool,reason:string,affiliate_user_id:int,link_id:int,code:string} */
    function hw_affiliate_attribute_signup(int $new_user_id, string $raw_cookie = '', int $now = 0): array {
        $new_user_id = absint($new_user_id);
        $none = static fn(string $reason): array => [
            'attributed' => false, 'reason' => $reason, 'affiliate_user_id' => 0, 'link_id' => 0, 'code' => '',
        ];
        if ($new_user_id <= 0) {
            return $none('invalid_user');
        }
        if (!hw_affiliates_tables_ready()) {
            return $none('tables_missing');
        }
        if ((int) get_user_meta($new_user_id, '_hw_referred_by', true) > 0) {
            return $none('already_attributed');
        }
        $cookie = $raw_cookie !== '' ? $raw_cookie : hw_affiliate_read_cookie_raw();
        if ($cookie === '') {
            return $none('no_cookie');
        }
        $now = $now > 0 ? $now : time();
        $parsed = hw_affiliate_parse_cookie($cookie, $now);
        if ($parsed === null) {
            return $none('invalid_cookie');
        }
        $link = hw_affiliate_get_link_by_code($parsed['code']);
        if ($link === null || $link['status'] !== 'active') {
            return $none('inactive_or_unknown');
        }
        if (hw_affiliate_is_self_referral($link['user_id'], $new_user_id)) {
            return $none('self_referral_blocked');
        }

        update_user_meta($new_user_id, '_hw_referred_by', $link['user_id']);
        update_user_meta($new_user_id, '_hw_referred_link_id', $link['id']);
        update_user_meta($new_user_id, '_hw_referred_code', $link['code']);
        update_user_meta($new_user_id, '_hw_referred_at', $now);

        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET signups_count = signups_count + 1, updated_at = %s WHERE id = %d AND status = 'active'",
            hw_affiliates_links_table(),
            gmdate('Y-m-d H:i:s', $now),
            $link['id']
        ));

        return [
            'attributed' => true,
            'reason' => 'attributed',
            'affiliate_user_id' => $link['user_id'],
            'link_id' => $link['id'],
            'code' => $link['code'],
        ];
    }
}

if (!function_exists('hw_affiliate_on_user_register')) {
    function hw_affiliate_on_user_register(int $user_id): void {
        hw_affiliate_attribute_signup($user_id);
    }
}
add_action('user_register', 'hw_affiliate_on_user_register', 10, 1);

/* -------------------------------------------------------------------------
 * Commission Engine, Auto-Tier Graduation, Maturation & Refund Voiding
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliate_commission_rate_bps')) {
    function hw_affiliate_commission_rate_bps(string $event_type, string $tier = 'standard'): int {
        $is_partner = ($tier === 'partner');
        if ($event_type === 'reader_premium') {
            return $is_partner ? 2500 : 2000;
        }
        if ($event_type === 'author_premium') {
            return $is_partner ? 3000 : 2500;
        }
        return $event_type === 'ember_pack' ? 1000 : 0;
    }
}

if (!function_exists('hw_affiliate_calculate_commission_cents')) {
    function hw_affiliate_calculate_commission_cents(int $gross_cents, int $rate_bps): int {
        if ($gross_cents <= 0 || $rate_bps <= 0) {
            return 0;
        }
        return max(0, min($gross_cents, (int) round(($gross_cents * $rate_bps) / 10000)));
    }
}

if (!function_exists('hw_affiliate_normalize_event_id')) {
    function hw_affiliate_normalize_event_id(string $raw): string {
        $clean = trim(sanitize_text_field($raw));
        if ($clean === '' || strlen($clean) <= 128) {
            return $clean;
        }
        return substr($clean, 0, 95) . '_' . substr(hash('sha256', $clean), 0, 32);
    }
}

if (!function_exists('hw_affiliate_sync_link_conversions_and_tier')) {
    /** @return array{conversions_count:int,tier:string,promoted:bool} */
    function hw_affiliate_sync_link_conversions_and_tier(int $link_id, int $now = 0): array {
        $link_id = absint($link_id);
        $link = $link_id > 0 ? hw_affiliate_get_link_by_id($link_id) : null;
        if ($link === null) {
            return ['conversions_count' => 0, 'tier' => 'standard', 'promoted' => false];
        }
        global $wpdb;
        $now = $now > 0 ? $now : time();
        $distinct = max(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT referred_user_id) FROM %i WHERE link_id = %d AND status != 'voided'",
            hw_affiliates_commissions_table(),
            $link_id
        )));
        $tier = $link['tier'];
        $promoted = false;
        if (
            $link['status'] === 'active'
            && $tier === 'standard'
            && (string) get_user_meta($link['user_id'], '_hw_aff_tier_pinned', true) !== 'standard'
            && $distinct >= hw_affiliate_partner_threshold()
        ) {
            $tier = 'partner';
            $promoted = true;
        }
        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET conversions_count = %d, tier = %s, updated_at = %s WHERE id = %d',
            hw_affiliates_links_table(),
            $distinct,
            $tier,
            gmdate('Y-m-d H:i:s', $now),
            $link_id
        ));
        return ['conversions_count' => $distinct, 'tier' => $tier, 'promoted' => $promoted];
    }
}

if (!function_exists('hw_affiliate_tx_lookup_key')) {
    function hw_affiliate_tx_lookup_key(string $ref): string {
        return 'hw_aff_tx_' . substr(hash('sha256', trim($ref)), 0, 24);
    }
}

if (!function_exists('hw_affiliate_record_commission')) {
    /**
     * @param array{referred_user_id:int,event_type:string,provider_event_id:string,gross_cents:int,secondary_refs?:list<string>,now?:int} $args
     * @return array{ok:bool,duplicate:bool,commission_id:int,commission_cents:int,rate_bps:int,reason:string}
     */
    function hw_affiliate_record_commission(array $args): array {
        $fail = static fn(string $reason): array => [
            'ok' => false, 'duplicate' => false, 'commission_id' => 0, 'commission_cents' => 0, 'rate_bps' => 0, 'reason' => $reason,
        ];
        if (!hw_affiliates_tables_ready()) {
            return $fail('tables_missing');
        }
        $referred_user_id = absint($args['referred_user_id'] ?? 0);
        $event_type = sanitize_key((string) ($args['event_type'] ?? ''));
        $provider_event_id = hw_affiliate_normalize_event_id((string) ($args['provider_event_id'] ?? ''));
        $gross_cents = absint($args['gross_cents'] ?? 0);
        $now = !empty($args['now']) ? (int) $args['now'] : time();

        if ($referred_user_id <= 0 || $gross_cents <= 0 || $provider_event_id === '') {
            return $fail('invalid_input');
        }
        if (!in_array($event_type, ['reader_premium', 'author_premium', 'ember_pack'], true)) {
            return $fail('unsupported_event_type');
        }

        $affiliate_user_id = absint(get_user_meta($referred_user_id, '_hw_referred_by', true));
        $referred_at = (int) get_user_meta($referred_user_id, '_hw_referred_at', true);
        if ($affiliate_user_id <= 0 || $referred_at <= 0) {
            return $fail('not_referred');
        }
        if (hw_affiliate_is_self_referral($affiliate_user_id, $referred_user_id)) {
            return $fail('self_referral_blocked');
        }

        $link_id = absint(get_user_meta($referred_user_id, '_hw_referred_link_id', true));
        $link = $link_id > 0 ? hw_affiliate_get_link_by_id($link_id) : null;
        if ($link === null || $link['user_id'] !== $affiliate_user_id) {
            $link = hw_affiliate_get_link_by_user($affiliate_user_id);
        }
        if ($link === null || $link['status'] !== 'active') {
            return $fail('affiliate_inactive');
        }

        if ($event_type === 'reader_premium' || $event_type === 'author_premium') {
            if ($now < ($referred_at - 60) || ($now - $referred_at) > (HW_AFF_SUB_WINDOW_DAYS * DAY_IN_SECONDS)) {
                return $fail('window_expired');
            }
        }

        $rate_bps = hw_affiliate_commission_rate_bps($event_type, $link['tier']);
        $commission_cents = hw_affiliate_calculate_commission_cents($gross_cents, $rate_bps);
        if ($rate_bps <= 0 || $commission_cents <= 0) {
            return $fail('zero_commission');
        }

        global $wpdb;
        $table = hw_affiliates_commissions_table();
        $secondary_refs = isset($args['secondary_refs']) && is_array($args['secondary_refs']) ? $args['secondary_refs'] : [];
        $cache_secondary_refs = static function (int $cid) use ($secondary_refs): void {
            if ($cid <= 0) {
                return;
            }
            foreach ($secondary_refs as $sref) {
                $clean = trim(sanitize_text_field((string) $sref));
                if ($clean !== '') {
                    set_transient(hw_affiliate_tx_lookup_key($clean), $cid, 45 * DAY_IN_SECONDS);
                }
            }
        };
        $ember_lock = '';
        if ($event_type === 'ember_pack') {
            $ember_lock = 'hw_aff_emb_' . $referred_user_id;
            if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $ember_lock)) !== 1) {
                return $fail('lock_timeout');
            }
        }

        try {
            if ($event_type === 'ember_pack') {
                $existing_event = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE provider_event_id = %s LIMIT 1', $table, $provider_event_id));
                if ($existing_event > 0) {
                    $cache_secondary_refs($existing_event);
                    return ['ok' => true, 'duplicate' => true, 'commission_id' => $existing_event, 'commission_cents' => 0, 'rate_bps' => $rate_bps, 'reason' => 'duplicate'];
                }
                $prior_ember = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM %i WHERE referred_user_id = %d AND event_type = 'ember_pack' AND status != 'voided' LIMIT 1",
                    $table,
                    $referred_user_id
                ));
                if ($prior_ember > 0) {
                    return $fail('ember_bonus_already_awarded');
                }
            }

            $suppressed = $wpdb->suppress_errors(true);
            $inserted = $wpdb->insert(
                $table,
                [
                    'affiliate_user_id' => $affiliate_user_id,
                    'referred_user_id' => $referred_user_id,
                    'link_id' => $link['id'],
                    'event_type' => $event_type,
                    'provider_event_id' => $provider_event_id,
                    'gross_cents' => $gross_cents,
                    'rate_bps' => $rate_bps,
                    'commission_cents' => $commission_cents,
                    'status' => 'pending',
                    'available_at' => gmdate('Y-m-d H:i:s', $now + (HW_AFF_HOLD_DAYS * DAY_IN_SECONDS)),
                    'paid_at' => null,
                    'payout_ref' => '',
                    'created_at' => gmdate('Y-m-d H:i:s', $now),
                ],
                ['%d', '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s']
            );
            $wpdb->suppress_errors($suppressed);

            if (!$inserted) {
                $existing = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE provider_event_id = %s LIMIT 1', $table, $provider_event_id));
                if ($existing > 0) {
                    $cache_secondary_refs($existing);
                    return ['ok' => true, 'duplicate' => true, 'commission_id' => $existing, 'commission_cents' => 0, 'rate_bps' => $rate_bps, 'reason' => 'duplicate'];
                }
                return $fail('insert_failed');
            }

            $commission_id = (int) $wpdb->insert_id;
            $cache_secondary_refs($commission_id);

            hw_affiliate_sync_link_conversions_and_tier($link['id'], $now);

            return [
                'ok' => true,
                'duplicate' => false,
                'commission_id' => $commission_id,
                'commission_cents' => $commission_cents,
                'rate_bps' => $rate_bps,
                'reason' => 'recorded',
            ];
        } finally {
            if ($ember_lock !== '') {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $ember_lock));
            }
        }
    }
}

if (!function_exists('hw_affiliate_promote_mature_commissions')) {
    function hw_affiliate_promote_mature_commissions(int $affiliate_user_id = 0, ?string $now_utc = null): int {
        if (!hw_affiliates_tables_ready()) {
            return 0;
        }
        global $wpdb;
        $table = hw_affiliates_commissions_table();
        $affiliate_user_id = absint($affiliate_user_id);

        if ($now_utc !== null && $now_utc !== '') {
            $res = $affiliate_user_id > 0
                ? $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'payable' WHERE affiliate_user_id = %d AND status = 'pending' AND available_at <= %s", $table, $affiliate_user_id, $now_utc))
                : $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'payable' WHERE status = 'pending' AND available_at <= %s", $table, $now_utc));
            return $res === false ? 0 : (int) $res;
        }

        $res = $affiliate_user_id > 0
            ? $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'payable' WHERE affiliate_user_id = %d AND status = 'pending' AND available_at <= UTC_TIMESTAMP()", $table, $affiliate_user_id))
            : $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'payable' WHERE status = 'pending' AND available_at <= UTC_TIMESTAMP()", $table));
        return $res === false ? 0 : (int) $res;
    }
}

if (!function_exists('hw_affiliate_void_commissions_for_refs')) {
    /**
     * Void matching pending commissions for refunded/disputed provider references.
     *
     * @param list<string> $refs
     */
    function hw_affiliate_void_commissions_for_refs(array $refs): int {
        if (!hw_affiliates_tables_ready() || $refs === []) {
            return 0;
        }
        $candidates = [];
        $ids = [];
        foreach ($refs as $ref) {
            $clean = trim(sanitize_text_field((string) $ref));
            if ($clean === '') {
                continue;
            }
            $candidates[] = hw_affiliate_normalize_event_id($clean);
            if (strpos($clean, 'pi_') === 0) {
                $candidates[] = hw_affiliate_normalize_event_id('stripe:pi:' . $clean);
            } elseif (strpos($clean, 'in_') === 0) {
                $candidates[] = hw_affiliate_normalize_event_id('stripe:inv:' . $clean);
            } elseif (strpos($clean, 'ch_') === 0) {
                $candidates[] = hw_affiliate_normalize_event_id('stripe:ch:' . $clean);
            } elseif (strpos($clean, 'evt_') === 0) {
                $candidates[] = hw_affiliate_normalize_event_id('stripe:' . $clean);
                $candidates[] = hw_affiliate_normalize_event_id('stripe:evt:' . $clean);
            }
            $mapped_id = (int) get_transient(hw_affiliate_tx_lookup_key($clean));
            if ($mapped_id > 0) {
                $ids[] = $mapped_id;
            }
        }
        $candidates = array_values(array_unique(array_filter($candidates)));
        $ids = array_values(array_unique($ids));
        if ($candidates === [] && $ids === []) {
            return 0;
        }

        global $wpdb;
        $table = hw_affiliates_commissions_table();
        $matched_rows = [];

        if ($candidates !== []) {
            $placeholders = implode(',', array_fill(0, count($candidates), '%s'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- dynamic IN (...) placeholders bound via array_merge
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, link_id FROM %i WHERE (status = 'pending' OR (status = 'payable' AND payout_ref = '')) AND provider_event_id IN ({$placeholders})",
                    array_merge([$table], $candidates)
                ),
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            foreach ((array) $rows as $row) {
                if (is_array($row) && !empty($row['id'])) {
                    $matched_rows[(int) $row['id']] = (int) ($row['link_id'] ?? 0);
                }
            }
        }

        if ($ids !== []) {
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- dynamic IN (...) placeholders bound via array_merge
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, link_id FROM %i WHERE (status = 'pending' OR (status = 'payable' AND payout_ref = '')) AND id IN ({$placeholders})",
                    array_merge([$table], $ids)
                ),
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            foreach ((array) $rows as $row) {
                if (is_array($row) && !empty($row['id'])) {
                    $matched_rows[(int) $row['id']] = (int) ($row['link_id'] ?? 0);
                }
            }
        }

        if ($matched_rows === []) {
            return 0;
        }

        $void_ids = array_keys($matched_rows);
        $placeholders = implode(',', array_fill(0, count($void_ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- dynamic IN (...) placeholders bound via array_merge
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET status = 'voided' WHERE (status = 'pending' OR (status = 'payable' AND payout_ref = '')) AND id IN ({$placeholders})",
                array_merge([$table], $void_ids)
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

        foreach (array_unique(array_values($matched_rows)) as $link_id) {
            hw_affiliate_sync_link_conversions_and_tier((int) $link_id);
        }

        return $updated === false ? 0 : (int) $updated;
    }
}

/* -------------------------------------------------------------------------
 * Stripe Fulfillment & Refund/Dispute Hook Listeners
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliate_on_ember_pack_fulfilled')) {
    /** @param array<string,mixed> $ctx */
    function hw_affiliate_on_ember_pack_fulfilled(array $ctx): void {
        $user_id = absint($ctx['user_id'] ?? 0);
        $gross_cents = absint($ctx['gross_cents'] ?? 0);
        $provider_event_id = sanitize_text_field((string) ($ctx['provider_event_id'] ?? ''));
        if ($user_id <= 0 || $gross_cents <= 0 || $provider_event_id === '') {
            return;
        }
        $secondary = [];
        foreach (['payment_intent_id', 'charge_id', 'session_id', 'event_id'] as $key) {
            if (!empty($ctx[$key])) {
                $secondary[] = (string) $ctx[$key];
            }
        }
        hw_affiliate_record_commission([
            'referred_user_id' => $user_id,
            'event_type' => 'ember_pack',
            'provider_event_id' => $provider_event_id,
            'gross_cents' => $gross_cents,
            'secondary_refs' => $secondary,
        ]);
    }
}
add_action('hw_stripe_ember_pack_fulfilled', 'hw_affiliate_on_ember_pack_fulfilled', 10, 1);

if (!function_exists('hw_affiliate_on_subscription_paid')) {
    /** @param array<string,mixed> $ctx */
    function hw_affiliate_on_subscription_paid(array $ctx): void {
        $user_id = absint($ctx['user_id'] ?? 0);
        $plan_slug = sanitize_key((string) ($ctx['plan_slug'] ?? ''));
        if ($plan_slug === 'premium') {
            $plan_slug = 'reader_premium';
        }
        $gross_cents = absint($ctx['gross_cents'] ?? 0);
        $provider_event_id = sanitize_text_field((string) ($ctx['provider_event_id'] ?? ''));
        if ($user_id <= 0 || $gross_cents <= 0 || $provider_event_id === '' || !in_array($plan_slug, ['reader_premium', 'author_premium'], true)) {
            return;
        }
        $secondary = [];
        foreach (['invoice_id', 'payment_intent_id', 'charge_id', 'event_id'] as $key) {
            if (!empty($ctx[$key])) {
                $secondary[] = (string) $ctx[$key];
            }
        }
        hw_affiliate_record_commission([
            'referred_user_id' => $user_id,
            'event_type' => $plan_slug,
            'provider_event_id' => $provider_event_id,
            'gross_cents' => $gross_cents,
            'secondary_refs' => $secondary,
        ]);
    }
}
add_action('hw_stripe_subscription_paid', 'hw_affiliate_on_subscription_paid', 10, 1);

if (!function_exists('hw_affiliate_on_stripe_risk_event')) {
    /** @param array<string,mixed> $object */
    function hw_affiliate_on_stripe_risk_event(string $type, array $object, string $event_id = ''): void {
        if (!in_array($type, ['charge.refunded', 'charge.dispute.created'], true)) {
            return;
        }
        $refs = [];
        foreach (['id', 'charge', 'payment_intent', 'invoice'] as $field) {
            if (!empty($object[$field]) && is_string($object[$field])) {
                $refs[] = $object[$field];
            }
        }
        $meta = isset($object['metadata']) && is_array($object['metadata']) ? $object['metadata'] : [];
        foreach (['provider_event_id', 'invoice_id', 'payment_intent_id', 'event_id'] as $mfield) {
            if (!empty($meta[$mfield]) && is_string($meta[$mfield])) {
                $refs[] = $meta[$mfield];
            }
        }
        if ($refs !== []) {
            hw_affiliate_void_commissions_for_refs($refs);
        }
    }
}
add_action('hw_stripe_risk_event', 'hw_affiliate_on_stripe_risk_event', 10, 3);

/* -------------------------------------------------------------------------
 * Dashboard State, Self-Serve Link Creation, Profile Update & Payouts
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliate_commission_totals_for_user')) {
    /** @return array{pending_cents:int,payable_cents:int,paid_cents:int} */
    function hw_affiliate_commission_totals_for_user(int $affiliate_user_id): array {
        $out = ['pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];
        if ($affiliate_user_id <= 0 || !hw_affiliates_tables_ready()) {
            return $out;
        }
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT status, COALESCE(SUM(commission_cents), 0) AS total_cents
             FROM %i WHERE affiliate_user_id = %d AND status IN ('pending', 'payable', 'paid') GROUP BY status",
            hw_affiliates_commissions_table(),
            $affiliate_user_id
        ), ARRAY_A);
        foreach ((array) $rows as $row) {
            $st = (string) ($row['status'] ?? '');
            $val = max(0, (int) ($row['total_cents'] ?? 0));
            if (isset($out[$st . '_cents'])) {
                $out[$st . '_cents'] = $val;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_affiliate_connect_summary')) {
    /** @return array{configured:bool,account_id:string,onboarded:bool,charges_enabled:bool,payouts_enabled:bool,details_submitted:bool,message:string} */
    function hw_affiliate_connect_summary(int $user_id): array {
        $configured = function_exists('hw_stripe_connect_configured') && hw_stripe_connect_configured();
        if (function_exists('hw_stripe_connect_status_summary')) {
            $summary = hw_stripe_connect_status_summary($user_id);
            return [
                'configured' => $configured,
                'account_id' => (string) ($summary['account_id'] ?? ''),
                'onboarded' => !empty($summary['onboarded']),
                'charges_enabled' => !empty($summary['charges_enabled']),
                'payouts_enabled' => !empty($summary['payouts_enabled']),
                'details_submitted' => !empty($summary['details_submitted']),
                'message' => (string) ($summary['message'] ?? ''),
            ];
        }
        return [
            'configured' => false, 'account_id' => '', 'onboarded' => false,
            'charges_enabled' => false, 'payouts_enabled' => false, 'details_submitted' => false,
            'message' => __('Stripe Connect payouts are not configured in this environment yet.', 'default'),
        ];
    }
}

if (!function_exists('hw_affiliate_get_dashboard_state')) {
    /** @return array<string,mixed> */
    function hw_affiliate_get_dashboard_state(int $user_id = 0): array {
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        $threshold = hw_affiliate_partner_threshold();
        $min_payout = hw_affiliate_payout_min_cents();
        $link = $user_id > 0 ? hw_affiliate_get_link_by_user($user_id) : null;
        if ($link !== null) {
            hw_affiliate_promote_mature_commissions($user_id);
        }
        $totals = $link !== null
            ? hw_affiliate_commission_totals_for_user($user_id)
            : ['pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];
        $tier = $link !== null ? $link['tier'] : 'standard';
        $status = $link !== null ? $link['status'] : 'none';
        $connect = $user_id > 0 ? hw_affiliate_connect_summary($user_id) : [
            'configured' => false, 'account_id' => '', 'onboarded' => false,
            'charges_enabled' => false, 'payouts_enabled' => false, 'details_submitted' => false, 'message' => '',
        ];

        return [
            'has_link' => $link !== null,
            'link' => $link !== null ? [
                'id' => $link['id'], 'user_id' => $link['user_id'], 'code' => $link['code'],
                'status' => $link['status'], 'tier' => $link['tier'],
                'platform' => $link['platform'], 'channel_url' => $link['channel_url'],
                'created_at' => $link['created_at'], 'updated_at' => $link['updated_at'],
            ] : null,
            'code' => $link !== null ? $link['code'] : '',
            'referral_url' => $link !== null ? hw_affiliate_build_url($link['code'], '/') : '',
            'targets' => [
                'home' => home_url('/'),
                'founding' => home_url('/founding-authors/'),
                'explore' => home_url('/explore/'),
                'premium' => home_url('/premium/'),
            ],
            'status' => $status,
            'tier' => $tier,
            'rates' => [
                'reader_pct' => $tier === 'partner' ? 25 : 20,
                'author_pct' => $tier === 'partner' ? 30 : 25,
                'ember_bonus_pct' => 10,
            ],
            'stats' => [
                'clicks' => $link !== null ? $link['clicks_count'] : 0,
                'signups' => $link !== null ? $link['signups_count'] : 0,
                'conversions' => $link !== null ? $link['conversions_count'] : 0,
                'pending_cents' => $totals['pending_cents'],
                'payable_cents' => $totals['payable_cents'],
                'paid_cents' => $totals['paid_cents'],
                'tier' => $tier,
                'status' => $status,
                'partner_threshold' => $threshold,
                'payout_min_cents' => $min_payout,
            ],
            'platform' => $link !== null ? $link['platform'] : '',
            'channel_url' => $link !== null ? $link['channel_url'] : '',
            'suggested_code' => ($link === null && $user_id > 0) ? hw_affiliate_suggest_code($user_id) : '',
            'allowed_platforms' => hw_affiliate_allowed_platforms(),
            'stripe_connect' => $connect,
            'can_request_payout' => $link !== null
                && $status === 'active'
                && $totals['payable_cents'] >= $min_payout
                && !empty($connect['configured'])
                && !empty($connect['payouts_enabled']),
        ];
    }
}

if (!function_exists('hw_affiliate_create_link_for_user')) {
    /** @return array{ok:bool,created?:bool,status_code:int,code?:string,message:string,state?:array<string,mixed>} */
    function hw_affiliate_create_link_for_user(int $user_id, string $custom_code = '', string $platform = '', string $channel_url = ''): array {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !get_userdata($user_id)) {
            return ['ok' => false, 'status_code' => 401, 'code' => 'login_required', 'message' => __('Please sign in to create an affiliate link.', 'default')];
        }
        if (!hw_affiliates_tables_ready(true)) {
            return ['ok' => false, 'status_code' => 503, 'code' => 'tables_unavailable', 'message' => __('Affiliate system is initializing. Please try again shortly.', 'default')];
        }
        $existing = hw_affiliate_get_link_by_user($user_id);
        if ($existing !== null) {
            if ($existing['status'] !== 'active') {
                return [
                    'ok' => false, 'status_code' => 403, 'code' => 'suspended',
                    'message' => __('Your affiliate link is currently suspended. Contact support for details.', 'default'),
                    'state' => hw_affiliate_get_dashboard_state($user_id),
                ];
            }
            return [
                'ok' => true, 'created' => false, 'status_code' => 200,
                'message' => __('Your affiliate link is already active.', 'default'),
                'state' => hw_affiliate_get_dashboard_state($user_id),
            ];
        }

        $plat_res = hw_affiliate_validate_platform($platform);
        if (empty($plat_res['ok'])) {
            return ['ok' => false, 'status_code' => 400, 'code' => 'invalid_platform', 'message' => __('Please choose a valid platform option.', 'default')];
        }
        $url_res = hw_affiliate_validate_channel_url($channel_url);
        if (empty($url_res['ok'])) {
            return ['ok' => false, 'status_code' => 400, 'code' => 'invalid_url', 'message' => __('Please enter a valid http(s) channel or site URL.', 'default')];
        }

        $custom_trimmed = trim($custom_code);
        if ($custom_trimmed !== '') {
            $code_res = hw_affiliate_validate_code($custom_trimmed);
            if (empty($code_res['ok'])) {
                $err = $code_res['error'];
                $msg = $err === 'reserved_code'
                    ? __('That handle is reserved. Please pick another handle.', 'default')
                    : __('Handle must be 3–24 characters using letters, numbers, hyphens, or underscores.', 'default');
                return ['ok' => false, 'status_code' => 400, 'code' => $err, 'message' => $msg];
            }
            $code = $code_res['code'];
            if (hw_affiliate_get_link_by_code($code) !== null) {
                return ['ok' => false, 'status_code' => 409, 'code' => 'code_taken', 'message' => __('That referral handle is already taken. Try another.', 'default')];
            }
        } else {
            $code = hw_affiliate_generate_unique_code($user_id);
        }

        global $wpdb;
        $now_mysql = gmdate('Y-m-d H:i:s');
        $suppressed = $wpdb->suppress_errors(true);
        $inserted = $wpdb->insert(
            hw_affiliates_links_table(),
            [
                'user_id' => $user_id, 'code' => $code, 'status' => 'active', 'tier' => 'standard',
                'platform' => $plat_res['platform'], 'channel_url' => $url_res['url'],
                'clicks_count' => 0, 'signups_count' => 0, 'conversions_count' => 0,
                'created_at' => $now_mysql, 'updated_at' => $now_mysql,
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s']
        );
        $wpdb->suppress_errors($suppressed);

        if (!$inserted) {
            if (hw_affiliate_get_link_by_user($user_id) !== null) {
                return ['ok' => true, 'created' => false, 'status_code' => 200, 'message' => __('Your affiliate link is live.', 'default'), 'state' => hw_affiliate_get_dashboard_state($user_id)];
            }
            if (hw_affiliate_get_link_by_code($code) !== null) {
                return ['ok' => false, 'status_code' => 409, 'code' => 'code_taken', 'message' => __('That referral handle is already taken. Try another.', 'default')];
            }
            return ['ok' => false, 'status_code' => 500, 'code' => 'create_failed', 'message' => __('Could not create your affiliate link right now. Please try again.', 'default')];
        }

        return [
            'ok' => true, 'created' => true, 'status_code' => 200,
            'message' => __('Your affiliate link is live.', 'default'),
            'state' => hw_affiliate_get_dashboard_state($user_id),
        ];
    }
}

if (!function_exists('hw_affiliate_update_profile_for_user')) {
    /** @return array{ok:bool,status_code:int,code?:string,message:string,state?:array<string,mixed>} */
    function hw_affiliate_update_profile_for_user(int $user_id, string $platform = '', string $channel_url = ''): array {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'status_code' => 401, 'code' => 'login_required', 'message' => __('Please sign in to continue.', 'default')];
        }
        $link = hw_affiliate_get_link_by_user($user_id);
        if ($link === null) {
            return ['ok' => false, 'status_code' => 404, 'code' => 'no_link', 'message' => __('Generate your affiliate link first.', 'default')];
        }
        if ($link['status'] !== 'active') {
            return ['ok' => false, 'status_code' => 403, 'code' => 'suspended', 'message' => __('Your affiliate link is currently suspended.', 'default')];
        }
        $plat_res = hw_affiliate_validate_platform($platform);
        if (empty($plat_res['ok'])) {
            return ['ok' => false, 'status_code' => 400, 'code' => 'invalid_platform', 'message' => __('Please choose a valid platform option.', 'default')];
        }
        $url_res = hw_affiliate_validate_channel_url($channel_url);
        if (empty($url_res['ok'])) {
            return ['ok' => false, 'status_code' => 400, 'code' => 'invalid_url', 'message' => __('Please enter a valid http(s) channel or site URL.', 'default')];
        }

        global $wpdb;
        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET platform = %s, channel_url = %s, updated_at = %s WHERE id = %d AND user_id = %d',
            hw_affiliates_links_table(),
            $plat_res['platform'],
            $url_res['url'],
            gmdate('Y-m-d H:i:s'),
            $link['id'],
            $user_id
        ));

        return ['ok' => true, 'status_code' => 200, 'message' => __('Channel details saved.', 'default'), 'state' => hw_affiliate_get_dashboard_state($user_id)];
    }
}

if (!function_exists('hw_affiliate_request_payout_for_user')) {
    /** @return array{ok:bool,status_code:int,code?:string,message:string,transfer_id?:string,amount_cents?:int,state?:array<string,mixed>} */
    function hw_affiliate_request_payout_for_user(int $user_id): array {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'status_code' => 401, 'code' => 'login_required', 'message' => __('Please sign in to request a payout.', 'default')];
        }
        if (!hw_affiliates_tables_ready()) {
            return ['ok' => false, 'status_code' => 503, 'code' => 'tables_unavailable', 'message' => __('Affiliate payouts are temporarily unavailable.', 'default')];
        }

        global $wpdb;
        $lock_name = 'hw_aff_payout_' . $user_id;
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name)) !== 1) {
            return ['ok' => false, 'status_code' => 429, 'code' => 'lock_timeout', 'message' => __('Another payout request is already in progress. Please wait a moment.', 'default')];
        }

        $comms_table = hw_affiliates_commissions_table();
        $batch_ref = '';
        $release_reservation = static function (string $ref) use ($wpdb, $comms_table, $user_id): void {
            if ($ref !== '') {
                $wpdb->query($wpdb->prepare(
                    "UPDATE %i SET payout_ref = '' WHERE affiliate_user_id = %d AND status = 'payable' AND payout_ref = %s",
                    $comms_table,
                    $user_id,
                    $ref
                ));
            }
        };

        try {
            hw_affiliate_promote_mature_commissions($user_id);

            $link = hw_affiliate_get_link_by_user($user_id);
            if ($link === null) {
                return ['ok' => false, 'status_code' => 404, 'code' => 'no_link', 'message' => __('No affiliate link found for your account.', 'default')];
            }
            if ($link['status'] !== 'active') {
                return ['ok' => false, 'status_code' => 403, 'code' => 'suspended', 'message' => __('Payouts are disabled while your affiliate link is suspended.', 'default')];
            }

            $min_cents = hw_affiliate_payout_min_cents();
            $available_cents = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(commission_cents), 0) FROM %i WHERE affiliate_user_id = %d AND status = 'payable' AND payout_ref = ''",
                $comms_table,
                $user_id
            ));
            if ($available_cents < $min_cents) {
                return [
                    'ok' => false, 'status_code' => 400, 'code' => 'below_minimum',
                    'message' => sprintf(__('Minimum payout is %s in cleared payable balance.', 'default'), hw_affiliate_format_cents($min_cents)),
                ];
            }

            $connect = hw_affiliate_connect_summary($user_id);
            if (empty($connect['configured'])) {
                return [
                    'ok' => false, 'status_code' => 503, 'code' => 'connect_disabled',
                    'message' => __('Stripe Connect payouts are not configured in this environment yet. Your earned commissions remain tracked and ready once enabled.', 'default'),
                ];
            }
            if (empty($connect['payouts_enabled']) || $connect['account_id'] === '') {
                return ['ok' => false, 'status_code' => 400, 'code' => 'not_onboarded', 'message' => __('Finish Stripe Connect onboarding before requesting a payout.', 'default')];
            }

            $batch_ref = 'pending:aff:' . $user_id . ':' . gmdate('YmdHis') . ':' . bin2hex(random_bytes(4));
            $reserved_rows = $wpdb->query($wpdb->prepare(
                "UPDATE %i SET payout_ref = %s WHERE affiliate_user_id = %d AND status = 'payable' AND payout_ref = ''",
                $comms_table,
                $batch_ref,
                $user_id
            ));
            if ($reserved_rows === false || (int) $reserved_rows <= 0) {
                $batch_ref = '';
                return ['ok' => false, 'status_code' => 400, 'code' => 'below_minimum', 'message' => __('No eligible payable commissions were available to reserve.', 'default')];
            }

            $reserved_cents = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(commission_cents), 0) FROM %i WHERE affiliate_user_id = %d AND status = 'payable' AND payout_ref = %s",
                $comms_table,
                $user_id,
                $batch_ref
            ));
            if ($reserved_cents < $min_cents) {
                $release_reservation($batch_ref);
                $batch_ref = '';
                return [
                    'ok' => false, 'status_code' => 400, 'code' => 'below_minimum',
                    'message' => sprintf(__('Minimum payout is %s in cleared payable balance.', 'default'), hw_affiliate_format_cents($min_cents)),
                ];
            }

            $transfer_payload = [
                'amount' => $reserved_cents,
                'currency' => 'usd',
                'destination' => $connect['account_id'],
                'metadata' => [
                    'hw_kind' => 'affiliate_payout',
                    'user_id' => (string) $user_id,
                    'link_id' => (string) $link['id'],
                    'code' => $link['code'],
                    'batch_ref' => $batch_ref,
                ],
            ];

            $transfer = apply_filters('hw_affiliate_execute_stripe_transfer', null, $transfer_payload, $batch_ref);
            if (!is_array($transfer)) {
                $transfer = function_exists('hw_stripe_api_request')
                    ? hw_stripe_api_request('POST', 'transfers', $transfer_payload, $batch_ref)
                    : ['ok' => false, 'error' => 'stripe_unavailable', 'data' => []];
            }

            $transfer_id = sanitize_text_field((string) ($transfer['data']['id'] ?? ''));
            if (empty($transfer['ok']) || $transfer_id === '') {
                $release_reservation($batch_ref);
                $batch_ref = '';
                return ['ok' => false, 'status_code' => 502, 'code' => 'transfer_failed', 'message' => __('Stripe transfer could not be completed right now. Your payable balance has been restored.', 'default')];
            }

            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET status = 'paid', paid_at = %s, payout_ref = %s WHERE affiliate_user_id = %d AND status = 'payable' AND payout_ref = %s",
                $comms_table,
                gmdate('Y-m-d H:i:s'),
                $transfer_id,
                $user_id,
                $batch_ref
            ));
            $batch_ref = '';

            return [
                'ok' => true,
                'status_code' => 200,
                'transfer_id' => $transfer_id,
                'amount_cents' => $reserved_cents,
                'message' => sprintf(__('Payout of %s initiated to your connected Stripe account.', 'default'), hw_affiliate_format_cents($reserved_cents)),
                'state' => hw_affiliate_get_dashboard_state($user_id),
            ];
        } catch (Throwable $e) {
            $release_reservation($batch_ref);
            $batch_ref = '';
            return ['ok' => false, 'status_code' => 500, 'code' => 'transfer_failed', 'message' => __('Could not complete payout right now. Please try again.', 'default')];
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
    }
}

/* -------------------------------------------------------------------------
 * AJAX Endpoints (Logged-in ONLY, verified via hw_affiliate_self_nonce)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_ajax_affiliate_create_link')) {
    function hw_ajax_affiliate_create_link(): void {
        if (!check_ajax_referer(HW_AFF_NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(['code' => 'bad_nonce', 'message' => __('Session expired. Please reload and try again.', 'default')], 403);
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please sign in to continue.', 'default')], 401);
        }
        $uid = get_current_user_id();
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('aff_create_' . $uid, 10, 300)) {
            wp_send_json_error(['code' => 'rate_limited', 'message' => __('Too many requests. Please try again shortly.', 'default')], 429);
        }

        $custom_code = isset($_POST['custom_code']) ? sanitize_text_field(wp_unslash((string) $_POST['custom_code'])) : '';
        $platform = isset($_POST['platform']) ? sanitize_text_field(wp_unslash((string) $_POST['platform'])) : '';
        $channel_url = isset($_POST['channel_url']) ? sanitize_text_field(wp_unslash((string) $_POST['channel_url'])) : '';

        $res = hw_affiliate_create_link_for_user($uid, $custom_code, $platform, $channel_url);
        if (empty($res['ok'])) {
            $payload = ['code' => (string) ($res['code'] ?? 'create_failed'), 'message' => (string) ($res['message'] ?? __('Could not create affiliate link.', 'default'))];
            if (isset($res['state'])) {
                $payload['state'] = $res['state'];
            }
            wp_send_json_error($payload, (int) ($res['status_code'] ?? 400));
        }
        wp_send_json_success(['created' => !empty($res['created']), 'message' => (string) $res['message'], 'state' => $res['state'] ?? hw_affiliate_get_dashboard_state($uid)]);
    }
}
add_action('wp_ajax_hw_affiliate_create_link', 'hw_ajax_affiliate_create_link');

if (!function_exists('hw_ajax_affiliate_update_profile')) {
    function hw_ajax_affiliate_update_profile(): void {
        if (!check_ajax_referer(HW_AFF_NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(['code' => 'bad_nonce', 'message' => __('Session expired. Please reload and try again.', 'default')], 403);
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please sign in to continue.', 'default')], 401);
        }
        $uid = get_current_user_id();
        $platform = isset($_POST['platform']) ? sanitize_text_field(wp_unslash((string) $_POST['platform'])) : '';
        $channel_url = isset($_POST['channel_url']) ? sanitize_text_field(wp_unslash((string) $_POST['channel_url'])) : '';

        $res = hw_affiliate_update_profile_for_user($uid, $platform, $channel_url);
        if (empty($res['ok'])) {
            wp_send_json_error(['code' => (string) ($res['code'] ?? 'update_failed'), 'message' => (string) ($res['message'] ?? __('Could not save channel details.', 'default'))], (int) ($res['status_code'] ?? 400));
        }
        wp_send_json_success(['message' => (string) $res['message'], 'state' => $res['state'] ?? hw_affiliate_get_dashboard_state($uid)]);
    }
}
add_action('wp_ajax_hw_affiliate_update_profile', 'hw_ajax_affiliate_update_profile');

if (!function_exists('hw_ajax_affiliate_connect_stripe')) {
    function hw_ajax_affiliate_connect_stripe(): void {
        if (!check_ajax_referer(HW_AFF_NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(['code' => 'bad_nonce', 'message' => __('Session expired. Please reload and try again.', 'default')], 403);
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please sign in to continue.', 'default')], 401);
        }
        $uid = get_current_user_id();
        $link = hw_affiliate_get_link_by_user($uid);
        if ($link === null) {
            wp_send_json_error(['code' => 'no_link', 'message' => __('Generate your affiliate link first.', 'default')], 404);
        }
        if ($link['status'] !== 'active') {
            wp_send_json_error(['code' => 'suspended', 'message' => __('Your affiliate link is currently suspended.', 'default')], 403);
        }
        if (!function_exists('hw_stripe_connect_configured') || !hw_stripe_connect_configured() || !function_exists('hw_stripe_connect_onboard_link')) {
            wp_send_json_error(['code' => 'connect_disabled', 'message' => __('Stripe Connect payouts are not configured in this environment yet. Your earned commissions remain tracked and ready once enabled.', 'default')], 503);
        }
        $res = hw_stripe_connect_onboard_link($uid, home_url('/affiliates/#affiliate-hub'));
        if (empty($res['ok']) || empty($res['url'])) {
            $code = ((string) ($res['error'] ?? '')) === 'connect_disabled' ? 'connect_disabled' : 'link_failed';
            wp_send_json_error([
                'code' => $code,
                'message' => $code === 'connect_disabled'
                    ? __('Stripe Connect payouts are not configured in this environment yet.', 'default')
                    : __('Could not start Stripe Connect onboarding right now. Please try again.', 'default'),
            ], $code === 'connect_disabled' ? 503 : 502);
        }
        wp_send_json_success(['url' => esc_url_raw((string) $res['url']), 'message' => __('Redirecting to Stripe Connect onboarding...', 'default')]);
    }
}
add_action('wp_ajax_hw_affiliate_connect_stripe', 'hw_ajax_affiliate_connect_stripe');

if (!function_exists('hw_ajax_affiliate_request_payout')) {
    function hw_ajax_affiliate_request_payout(): void {
        if (!check_ajax_referer(HW_AFF_NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(['code' => 'bad_nonce', 'message' => __('Session expired. Please reload and try again.', 'default')], 403);
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please sign in to continue.', 'default')], 401);
        }
        $uid = get_current_user_id();
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('aff_payout_' . $uid, 3, 300)) {
            wp_send_json_error(['code' => 'rate_limited', 'message' => __('Too many payout requests. Please try again shortly.', 'default')], 429);
        }
        $res = hw_affiliate_request_payout_for_user($uid);
        if (empty($res['ok'])) {
            wp_send_json_error(['code' => (string) ($res['code'] ?? 'payout_failed'), 'message' => (string) ($res['message'] ?? __('Payout could not be completed.', 'default'))], (int) ($res['status_code'] ?? 400));
        }
        wp_send_json_success([
            'transfer_id' => (string) ($res['transfer_id'] ?? ''),
            'amount_cents' => (int) ($res['amount_cents'] ?? 0),
            'message' => (string) $res['message'],
            'state' => $res['state'] ?? hw_affiliate_get_dashboard_state($uid),
        ]);
    }
}
add_action('wp_ajax_hw_affiliate_request_payout', 'hw_ajax_affiliate_request_payout');

/* -------------------------------------------------------------------------
 * WP Admin Affiliates Manager (manage_options + WP Nonces)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliates_admin_menu')) {
    function hw_affiliates_admin_menu(): void {
        add_menu_page(
            __('HearthWrite Affiliates', 'default'),
            __('Affiliates', 'default'),
            'manage_options',
            'hw-affiliates',
            'hw_affiliates_admin_render_page',
            'dashicons-megaphone',
            58
        );
    }
}
add_action('admin_menu', 'hw_affiliates_admin_menu');

if (!function_exists('hw_affiliates_admin_toggle_tier')) {
    function hw_affiliates_admin_toggle_tier(int $link_id): ?string {
        $link = hw_affiliate_get_link_by_id($link_id);
        if ($link === null) {
            return null;
        }
        $next_tier = $link['tier'] === 'partner' ? 'standard' : 'partner';
        global $wpdb;
        $wpdb->query($wpdb->prepare('UPDATE %i SET tier = %s, updated_at = %s WHERE id = %d', hw_affiliates_links_table(), $next_tier, gmdate('Y-m-d H:i:s'), $link['id']));
        update_user_meta($link['user_id'], '_hw_aff_tier_pinned', $next_tier);
        return $next_tier;
    }
}

if (!function_exists('hw_affiliates_admin_toggle_status')) {
    function hw_affiliates_admin_toggle_status(int $link_id): ?string {
        $link = hw_affiliate_get_link_by_id($link_id);
        if ($link === null) {
            return null;
        }
        $next_status = $link['status'] === 'active' ? 'suspended' : 'active';
        global $wpdb;
        $wpdb->query($wpdb->prepare('UPDATE %i SET status = %s, updated_at = %s WHERE id = %d', hw_affiliates_links_table(), $next_status, gmdate('Y-m-d H:i:s'), $link['id']));
        return $next_status;
    }
}

if (!function_exists('hw_affiliates_admin_handle_post')) {
    function hw_affiliates_admin_handle_post(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage affiliates.', 'default'), 403);
        }
        check_admin_referer('hw_affiliates_admin_action', '_wpnonce');

        $op = isset($_POST['hw_aff_op']) ? sanitize_key(wp_unslash((string) $_POST['hw_aff_op'])) : '';
        $link_id = isset($_POST['link_id']) ? absint($_POST['link_id']) : 0;
        $notice = 'unknown';

        if ($op === 'toggle_tier' && $link_id > 0) {
            $next = hw_affiliates_admin_toggle_tier($link_id);
            $notice = $next !== null ? ('tier_' . $next) : 'not_found';
        } elseif ($op === 'toggle_status' && $link_id > 0) {
            $next = hw_affiliates_admin_toggle_status($link_id);
            $notice = $next !== null ? ('status_' . $next) : 'not_found';
        } elseif ($op === 'promote_mature') {
            $notice = 'promoted_' . max(0, hw_affiliate_promote_mature_commissions(0));
        }

        wp_safe_redirect(add_query_arg(['page' => 'hw-affiliates', 'hw_aff_notice' => $notice], admin_url('admin.php')));
        exit;
    }
}
add_action('admin_post_hw_affiliates_admin_action', 'hw_affiliates_admin_handle_post');

if (!function_exists('hw_affiliates_admin_render_page')) {
    function hw_affiliates_admin_render_page(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to view this page.', 'default'), 403);
        }

        $tables_ok = hw_affiliates_tables_ready(true);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only admin filter & notice query params
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash((string) $_GET['s'])) : '';
        $filter_status = isset($_GET['status']) ? sanitize_key(wp_unslash((string) $_GET['status'])) : '';
        $filter_tier = isset($_GET['tier']) ? sanitize_key(wp_unslash((string) $_GET['tier'])) : '';
        $notice = isset($_GET['hw_aff_notice']) ? sanitize_key(wp_unslash((string) $_GET['hw_aff_notice'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $links = [];
        $totals_by_user = [];
        $summary = ['total' => 0, 'active' => 0, 'partner' => 0, 'clicks' => 0, 'signups' => 0, 'conversions' => 0, 'pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];

        if ($tables_ok) {
            global $wpdb;
            $links_table = hw_affiliates_links_table();
            $where = ['1=1'];
            $params = [$links_table];
            if (in_array($filter_status, ['active', 'suspended'], true)) {
                $where[] = 'status = %s';
                $params[] = $filter_status;
            }
            if (in_array($filter_tier, ['standard', 'partner'], true)) {
                $where[] = 'tier = %s';
                $params[] = $filter_tier;
            }
            if ($search !== '') {
                $like = '%' . $wpdb->esc_like($search) . '%';
                $where[] = '(code LIKE %s OR platform LIKE %s OR channel_url LIKE %s)';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }
            $where_sql = implode(' AND ', $where);
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- static allowlisted filter fragments bound via $params
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, user_id, code, status, tier, platform, channel_url, clicks_count, signups_count, conversions_count, created_at, updated_at
                     FROM %i WHERE {$where_sql} ORDER BY conversions_count DESC, created_at DESC LIMIT 200",
                    $params
                ),
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            foreach ((array) $rows as $row) {
                $cast = hw_affiliate_cast_link_row($row);
                if ($cast !== null) {
                    $links[] = $cast;
                }
            }

            $agg_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT affiliate_user_id, status, COALESCE(SUM(commission_cents), 0) AS total_cents
                 FROM %i WHERE status IN ('pending', 'payable', 'paid') GROUP BY affiliate_user_id, status",
                hw_affiliates_commissions_table()
            ), ARRAY_A);
            foreach ((array) $agg_rows as $ar) {
                $auid = (int) ($ar['affiliate_user_id'] ?? 0);
                $st = (string) ($ar['status'] ?? '');
                if (!isset($totals_by_user[$auid])) {
                    $totals_by_user[$auid] = ['pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];
                }
                if (isset($totals_by_user[$auid][$st . '_cents'])) {
                    $totals_by_user[$auid][$st . '_cents'] = max(0, (int) ($ar['total_cents'] ?? 0));
                }
            }

            foreach ($links as $l) {
                $summary['total']++;
                $summary['active'] += $l['status'] === 'active' ? 1 : 0;
                $summary['partner'] += $l['tier'] === 'partner' ? 1 : 0;
                $summary['clicks'] += $l['clicks_count'];
                $summary['signups'] += $l['signups_count'];
                $summary['conversions'] += $l['conversions_count'];
                $u_tot = $totals_by_user[$l['user_id']] ?? ['pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];
                $summary['pending_cents'] += $u_tot['pending_cents'];
                $summary['payable_cents'] += $u_tot['payable_cents'];
                $summary['paid_cents'] += $u_tot['paid_cents'];
            }
        }

        $action_url = admin_url('admin-post.php');
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e('HearthWrite Affiliates', 'default'); ?></h1>
            <form method="post" action="<?php echo esc_url($action_url); ?>" style="display:inline-block;margin-left:12px;">
                <?php wp_nonce_field('hw_affiliates_admin_action', '_wpnonce'); ?>
                <input type="hidden" name="action" value="hw_affiliates_admin_action" />
                <input type="hidden" name="hw_aff_op" value="promote_mature" />
                <button type="submit" class="page-title-action"><?php esc_html_e('Mature Cleared Commissions (30d)', 'default'); ?></button>
            </form>
            <hr class="wp-header-end" />

            <?php if ($notice !== '') : ?>
                <div class="notice notice-success is-dismissible"><p><?php
                if ($notice === 'tier_partner') {
                    esc_html_e('Affiliate promoted to Partner tier (25% / 30%).', 'default');
                } elseif ($notice === 'tier_standard') {
                    esc_html_e('Affiliate set to Standard tier (20% / 25%) and pinned.', 'default');
                } elseif ($notice === 'status_suspended') {
                    esc_html_e('Affiliate link suspended. Tracking and payouts are disabled.', 'default');
                } elseif ($notice === 'status_active') {
                    esc_html_e('Affiliate link reactivated.', 'default');
                } elseif (strpos($notice, 'promoted_') === 0) {
                    echo esc_html(sprintf(__('Matured %d commission row(s) to payable.', 'default'), (int) substr($notice, 9)));
                } else {
                    esc_html_e('Affiliate record updated.', 'default');
                }
                ?></p></div>
            <?php endif; ?>

            <div style="display:flex;flex-wrap:wrap;gap:12px;margin:16px 0;">
                <div class="card" style="margin:0;padding:12px 16px;min-width:140px;"><strong><?php esc_html_e('Affiliates', 'default'); ?></strong><div style="font-size:20px;margin-top:4px;"><?php echo esc_html((string) $summary['total']); ?> <small>(<?php echo esc_html((string) $summary['partner']); ?> Partner)</small></div></div>
                <div class="card" style="margin:0;padding:12px 16px;min-width:140px;"><strong><?php esc_html_e('Clicks / Signups / Conv.', 'default'); ?></strong><div style="font-size:20px;margin-top:4px;"><?php echo esc_html(sprintf('%d / %d / %d', $summary['clicks'], $summary['signups'], $summary['conversions'])); ?></div></div>
                <div class="card" style="margin:0;padding:12px 16px;min-width:140px;"><strong><?php esc_html_e('Pending (30d Hold)', 'default'); ?></strong><div style="font-size:20px;margin-top:4px;"><?php echo esc_html(hw_affiliate_format_cents($summary['pending_cents'])); ?></div></div>
                <div class="card" style="margin:0;padding:12px 16px;min-width:140px;"><strong><?php esc_html_e('Payable', 'default'); ?></strong><div style="font-size:20px;margin-top:4px;"><?php echo esc_html(hw_affiliate_format_cents($summary['payable_cents'])); ?></div></div>
                <div class="card" style="margin:0;padding:12px 16px;min-width:140px;"><strong><?php esc_html_e('Total Paid', 'default'); ?></strong><div style="font-size:20px;margin-top:4px;"><?php echo esc_html(hw_affiliate_format_cents($summary['paid_cents'])); ?></div></div>
            </div>

            <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" style="margin-bottom:14px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <input type="hidden" name="page" value="hw-affiliates" />
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Filter by code, platform, or URL...', 'default'); ?>" />
                <select name="status">
                    <option value=""><?php esc_html_e('All statuses', 'default'); ?></option>
                    <option value="active" <?php selected($filter_status, 'active'); ?>><?php esc_html_e('Active', 'default'); ?></option>
                    <option value="suspended" <?php selected($filter_status, 'suspended'); ?>><?php esc_html_e('Suspended', 'default'); ?></option>
                </select>
                <select name="tier">
                    <option value=""><?php esc_html_e('All tiers', 'default'); ?></option>
                    <option value="standard" <?php selected($filter_tier, 'standard'); ?>><?php esc_html_e('Standard (20%/25%)', 'default'); ?></option>
                    <option value="partner" <?php selected($filter_tier, 'partner'); ?>><?php esc_html_e('Partner (25%/30%)', 'default'); ?></option>
                </select>
                <button type="submit" class="button"><?php esc_html_e('Filter', 'default'); ?></button>
            </form>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Code', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('User', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Platform / URL', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Clicks', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Signups', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Conv.', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Pending / Payable / Paid', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Tier', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Status', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Actions', 'default'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($links === []) : ?>
                        <tr><td colspan="10"><?php esc_html_e('No affiliate links found yet.', 'default'); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ($links as $l) :
                            $u = get_userdata($l['user_id']);
                            $u_name = $u ? (string) ($u->display_name ?: $u->user_login) : ('#' . $l['user_id']);
                            $u_email = $u ? (string) $u->user_email : '';
                            $t = $totals_by_user[$l['user_id']] ?? ['pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];
                            ?>
                            <tr>
                                <td><strong><code><?php echo esc_html($l['code']); ?></code></strong><br /><small><a href="<?php echo esc_url(hw_affiliate_build_url($l['code'], '/')); ?>" target="_blank" rel="noopener noreferrer">?ref=<?php echo esc_html($l['code']); ?></a></small></td>
                                <td><strong><?php echo esc_html($u_name); ?></strong><?php if ($u_email !== '') : ?><br /><small><?php echo esc_html($u_email); ?></small><?php endif; ?></td>
                                <td>
                                    <?php if ($l['platform'] !== '') : ?><div><?php echo esc_html($l['platform']); ?></div><?php endif; ?>
                                    <?php if ($l['channel_url'] !== '') : ?><a href="<?php echo esc_url($l['channel_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($l['channel_url']); ?></a><?php elseif ($l['platform'] === '') : ?><span>—</span><?php endif; ?>
                                </td>
                                <td><?php echo esc_html(number_format_i18n($l['clicks_count'])); ?></td>
                                <td><?php echo esc_html(number_format_i18n($l['signups_count'])); ?></td>
                                <td><?php echo esc_html(number_format_i18n($l['conversions_count'])); ?></td>
                                <td><?php echo esc_html(hw_affiliate_format_cents($t['pending_cents'])); ?> / <strong><?php echo esc_html(hw_affiliate_format_cents($t['payable_cents'])); ?></strong> / <?php echo esc_html(hw_affiliate_format_cents($t['paid_cents'])); ?></td>
                                <td><?php echo $l['tier'] === 'partner' ? esc_html__('Partner (25%/30%)', 'default') : esc_html__('Standard (20%/25%)', 'default'); ?></td>
                                <td><?php echo $l['status'] === 'active' ? esc_html__('Active', 'default') : esc_html__('Suspended', 'default'); ?></td>
                                <td>
                                    <form method="post" action="<?php echo esc_url($action_url); ?>" style="display:inline-block;margin:0 4px 4px 0;">
                                        <?php wp_nonce_field('hw_affiliates_admin_action', '_wpnonce'); ?>
                                        <input type="hidden" name="action" value="hw_affiliates_admin_action" />
                                        <input type="hidden" name="hw_aff_op" value="toggle_tier" />
                                        <input type="hidden" name="link_id" value="<?php echo esc_attr((string) $l['id']); ?>" />
                                        <button type="submit" class="button button-small"><?php echo $l['tier'] === 'partner' ? esc_html__('Set Standard', 'default') : esc_html__('Promote Partner', 'default'); ?></button>
                                    </form>
                                    <form method="post" action="<?php echo esc_url($action_url); ?>" style="display:inline-block;margin:0;">
                                        <?php wp_nonce_field('hw_affiliates_admin_action', '_wpnonce'); ?>
                                        <input type="hidden" name="action" value="hw_affiliates_admin_action" />
                                        <input type="hidden" name="hw_aff_op" value="toggle_status" />
                                        <input type="hidden" name="link_id" value="<?php echo esc_attr((string) $l['id']); ?>" />
                                        <button type="submit" class="button button-small"><?php echo $l['status'] === 'active' ? esc_html__('Suspend', 'default') : esc_html__('Reactivate', 'default'); ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
