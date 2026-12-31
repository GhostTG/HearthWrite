<?php
/**
 * Wave 2B — 70% Net Chapter Ad Revenue Share.
 *
 * - Counts only qualified chapter_top / chapter_bottom views (deduped per reader/chapter/day;
 *   excludes Premium readers, bots, author self-views, and browse_native/home_native).
 * - WP Admin monthly AdSense net-revenue settlement UI with pro-rata 70% preview and
 *   idempotent adrev:{ym}:{author_id} credits into embers (ad_revshare_credit).
 * - Studio -> Monetization summary card for qualified impressions & settled earnings.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_CHAPTER_AD_REVSHARE_DB_VERSION')) {
    define('HW_CHAPTER_AD_REVSHARE_DB_VERSION', '1.0.0');
}

if (!function_exists('hw_chapter_ad_impressions_table')) {
    function hw_chapter_ad_impressions_table(): string {
        global $wpdb;
        return function_exists('hw_table_name')
            ? hw_table_name('hw_chapter_ad_impressions')
            : ($wpdb->prefix . 'hw_chapter_ad_impressions');
    }
}

if (!function_exists('hw_ad_revenue_periods_table')) {
    function hw_ad_revenue_periods_table(): string {
        global $wpdb;
        return function_exists('hw_table_name')
            ? hw_table_name('hw_ad_revenue_periods')
            : ($wpdb->prefix . 'hw_ad_revenue_periods');
    }
}

if (!function_exists('hw_chapter_ad_revshare_install')) {
    function hw_chapter_ad_revshare_install(): void {
        global $wpdb;
        if (get_option('hw_chapter_ad_revshare_db_version') === HW_CHAPTER_AD_REVSHARE_DB_VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $imp_table = hw_chapter_ad_impressions_table();
        $per_table = hw_ad_revenue_periods_table();

        dbDelta("CREATE TABLE {$imp_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            date_ymd CHAR(10) NOT NULL,
            story_id BIGINT UNSIGNED NOT NULL,
            author_id BIGINT UNSIGNED NOT NULL,
            slot_key VARCHAR(24) NOT NULL,
            qualified_views BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_day_story_slot (date_ymd, story_id, slot_key),
            KEY idx_author_date (author_id, date_ymd),
            KEY idx_date_slot (date_ymd, slot_key)
        ) {$charset}");

        dbDelta("CREATE TABLE {$per_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            period_ym CHAR(7) NOT NULL,
            net_adsense_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
            author_pool_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
            total_qualified_views BIGINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'draft',
            settled_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_period_ym (period_ym)
        ) {$charset}");

        update_option('hw_chapter_ad_revshare_db_version', HW_CHAPTER_AD_REVSHARE_DB_VERSION, false);
    }
}

if (!function_exists('hw_chapter_ad_is_bot_ua')) {
    function hw_chapter_ad_is_bot_ua(string $ua): bool {
        $ua = trim($ua);
        if ($ua === '') {
            return true;
        }
        return (bool) preg_match(
            '/(bot|crawl|spider|slurp|mediapartners|facebookexternalhit|bingpreview|headlesschrome|phantomjs|python-requests|curl|wget|scrapy|go-http-client|lighthouse|pagespeed)/i',
            $ua
        );
    }
}

if (!function_exists('hw_chapter_ad_impression_is_qualified')) {
    /**
     * Only chapter_top / chapter_bottom views from non-Premium, non-bot, non-self readers qualify.
     */
    function hw_chapter_ad_impression_is_qualified(
        string $slot_key,
        int $reader_user_id,
        int $author_id,
        bool $is_premium,
        string $user_agent
    ): bool {
        if (!in_array($slot_key, ['chapter_top', 'chapter_bottom'], true)) {
            return false;
        }
        if ($is_premium) {
            return false;
        }
        if ($author_id <= 0 || ($reader_user_id > 0 && $reader_user_id === $author_id)) {
            return false;
        }
        if (hw_chapter_ad_is_bot_ua($user_agent)) {
            return false;
        }
        return true;
    }
}

if (!function_exists('hw_chapter_ad_record_qualified_view')) {
    /**
     * Record a deduped (per reader/chapter/slot/day) qualified chapter ad impression.
     */
    function hw_chapter_ad_record_qualified_view(string $slot_key, int $chapter_id): bool {
        if ($chapter_id <= 0 || !in_array($slot_key, ['chapter_top', 'chapter_bottom'], true)) {
            return false;
        }
        global $wpdb;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return false;
        }
        $story_id = function_exists('hw_chapter_get_story_id')
            ? (int) hw_chapter_get_story_id($chapter_id)
            : (int) get_post_meta($chapter_id, 'story', true);
        if ($story_id <= 0) {
            return false;
        }
        $author_id = (int) get_post_field('post_author', $story_id);
        $reader_uid = get_current_user_id();
        $is_premium = $reader_uid > 0 && function_exists('hw_user_has_reader_premium') && hw_user_has_reader_premium($reader_uid);
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT'])) : '';

        if (!hw_chapter_ad_impression_is_qualified($slot_key, $reader_uid, $author_id, $is_premium, $ua)) {
            return false;
        }

        $date_ymd = gmdate('Y-m-d');
        $guest_key = function_exists('hw_current_user_or_guest_key') ? (string) hw_current_user_or_guest_key() : md5($ua);
        $reader_key = $reader_uid > 0 ? ('u:' . $reader_uid) : ('g:' . $guest_key);

        $dedupe_key = 'hw_cad_' . md5($date_ymd . '|' . $chapter_id . '|' . $slot_key . '|' . $reader_key);
        if (get_transient($dedupe_key) !== false) {
            return false;
        }
        set_transient($dedupe_key, 1, DAY_IN_SECONDS);

        global $wpdb;
        $table = hw_chapter_ad_impressions_table();
        if (!is_object($wpdb) || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return false;
        }
        $res = $wpdb->query($wpdb->prepare(
            "INSERT INTO %i (date_ymd, story_id, author_id, slot_key, qualified_views)
             VALUES (%s, %d, %d, %s, 1)
             ON DUPLICATE KEY UPDATE qualified_views = qualified_views + 1",
            $table,
            $date_ymd,
            $story_id,
            $author_id,
            $slot_key
        ));
        return $res !== false;
    }
}

if (!function_exists('hw_chapter_ad_record_fill_view')) {
    /**
     * Client-side AdSense fill hook: records a qualified chapter view ONLY when the
     * ad unit actually filled (excluding ad-blocked or unfilled frames).
     *
     * @return array{ok:bool,recorded:bool,reason:string}
     */
    function hw_chapter_ad_record_fill_view(string $slot_key, int $chapter_id, bool $filled = true): array {
        $slot_key = sanitize_key($slot_key);
        $chapter_id = absint($chapter_id);
        if (!$filled) {
            return ['ok' => true, 'recorded' => false, 'reason' => 'unfilled'];
        }
        if ($chapter_id <= 0 || !in_array($slot_key, ['chapter_top', 'chapter_bottom'], true)) {
            return ['ok' => false, 'recorded' => false, 'reason' => 'invalid_args'];
        }
        if (function_exists('get_post_type') && get_post_type($chapter_id) !== 'chapter') {
            return ['ok' => false, 'recorded' => false, 'reason' => 'invalid_chapter'];
        }
        if (function_exists('get_post_status') && get_post_status($chapter_id) !== 'publish') {
            return ['ok' => false, 'recorded' => false, 'reason' => 'unpublished'];
        }
        $recorded = hw_chapter_ad_record_qualified_view($slot_key, $chapter_id);
        return [
            'ok' => true,
            'recorded' => $recorded,
            'reason' => $recorded ? 'recorded' : 'deduped_or_unqualified',
        ];
    }
}

if (function_exists('add_action')) {
    add_action('rest_api_init', static function () {
        if (!function_exists('register_rest_route')) {
            return;
        }
        register_rest_route('hw/v1', '/ads/chapter-fill', [
            'methods' => 'POST',
            'permission_callback' => '__return_true',
            'args' => [
                'slot_key' => [
                    'required' => true,
                    'sanitize_callback' => 'sanitize_key',
                ],
                'chapter_id' => [
                    'required' => true,
                    'sanitize_callback' => 'absint',
                ],
                'filled' => [
                    'required' => false,
                    'default' => true,
                ],
            ],
            'callback' => static function ($request) {
                $slot_key = sanitize_key((string) $request->get_param('slot_key'));
                $chapter_id = absint($request->get_param('chapter_id'));
                $filled_raw = $request->get_param('filled');
                $filled = ($filled_raw === null) ? true : filter_var($filled_raw, FILTER_VALIDATE_BOOLEAN);
                $res = hw_chapter_ad_record_fill_view($slot_key, $chapter_id, (bool) $filled);
                return new WP_REST_Response($res, !empty($res['ok']) ? 200 : 400);
            },
        ]);
    });
}

if (!function_exists('hw_ad_revshare_calculate_shares')) {
    /**
     * Pro-rata 70% net chapter ad revenue share math.
     *
     * @param int             $net_adsense_cents Net AdSense revenue for the month in USD cents.
     * @param array<int,int>  $author_views      Map of author_id => qualified_views.
     * @return array{
     *   net_adsense_cents:int,
     *   author_pool_cents:int,
     *   platform_cents:int,
     *   total_views:int,
     *   shares:list<array{author_id:int,views:int,share_pct:float,cents:int,embers:int}>
     * }
     */
    function hw_ad_revshare_calculate_shares(int $net_adsense_cents, array $author_views): array {
        $net_adsense_cents = max(0, $net_adsense_cents);
        $author_pool_cents = (int) floor(($net_adsense_cents * 70) / 100);
        $platform_cents = $net_adsense_cents - $author_pool_cents;
        $unit = function_exists('hw_ember_cents') ? max(1, (int) hw_ember_cents()) : 1;

        $clean = [];
        $total_views = 0;
        foreach ($author_views as $aid => $views) {
            $aid = absint($aid);
            $v = max(0, (int) $views);
            if ($aid > 0 && $v > 0) {
                $clean[$aid] = ($clean[$aid] ?? 0) + $v;
                $total_views += $v;
            }
        }
        arsort($clean);

        $shares = [];
        if ($total_views > 0 && $author_pool_cents > 0) {
            foreach ($clean as $aid => $v) {
                $cents = (int) floor(($author_pool_cents * $v) / $total_views);
                $embers = (int) floor($cents / $unit);
                $shares[] = [
                    'author_id' => $aid,
                    'views' => $v,
                    'share_pct' => round(($v / $total_views) * 100, 2),
                    'cents' => $cents,
                    'embers' => $embers,
                ];
            }
        }

        return [
            'net_adsense_cents' => $net_adsense_cents,
            'author_pool_cents' => $author_pool_cents,
            'platform_cents' => $platform_cents,
            'total_views' => $total_views,
            'shares' => $shares,
        ];
    }
}

if (!function_exists('hw_ad_revshare_period_views')) {
    /**
     * Aggregate qualified chapter_top/chapter_bottom views per author for a YYYY-MM period.
     *
     * @return array<int,int>
     */
    function hw_ad_revshare_period_views(string $period_ym): array {
        if (!preg_match('/^\d{4}-\d{2}$/', $period_ym)) {
            return [];
        }
        global $wpdb;
        $table = hw_chapter_ad_impressions_table();
        if (!is_object($wpdb) || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT author_id, SUM(qualified_views) AS views
             FROM %i
             WHERE date_ymd LIKE %s AND slot_key IN ('chapter_top', 'chapter_bottom')
             GROUP BY author_id",
            $table,
            $period_ym . '-%'
        ), ARRAY_A);
        $out = [];
        foreach ((array) $rows as $row) {
            $aid = absint($row['author_id'] ?? 0);
            $v = max(0, (int) ($row['views'] ?? 0));
            if ($aid > 0 && $v > 0) {
                $out[$aid] = $v;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_ad_revshare_settle_period')) {
    /**
     * Preview or idempotently settle a monthly AdSense net-revenue period (70% author pool).
     *
     * @param array<int,int>|null $override_views Optional map for unit testing.
     * @return array<string,mixed>
     */
    function hw_ad_revshare_settle_period(string $period_ym, int $net_adsense_cents, bool $dry_run = false, ?array $override_views = null): array {
        if (!preg_match('/^\d{4}-\d{2}$/', $period_ym)) {
            return ['ok' => false, 'error' => 'invalid_period'];
        }
        if ($net_adsense_cents < 0) {
            return ['ok' => false, 'error' => 'invalid_amount'];
        }
        $views_map = $override_views !== null ? $override_views : hw_ad_revshare_period_views($period_ym);
        $calc = hw_ad_revshare_calculate_shares($net_adsense_cents, $views_map);

        if ($dry_run) {
            return array_merge(['ok' => true, 'dry_run' => true, 'period_ym' => $period_ym], $calc);
        }
        if (!function_exists('hw_ledger_write')) {
            return ['ok' => false, 'error' => 'ledger_unavailable'];
        }

        global $wpdb;
        $lock_name = 'hw_adrev_settle_' . $period_ym;
        $got_lock = is_object($wpdb) && method_exists($wpdb, 'get_var')
            ? (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock_name))
            : 1;
        try {
            $credited_authors = 0;
            $credited_embers = 0;
            $duplicates = 0;
            foreach ($calc['shares'] as $row) {
                if ($row['embers'] <= 0) {
                    continue;
                }
                $key = 'adrev:' . $period_ym . ':' . $row['author_id'];
                $w = hw_ledger_write([
                    'account_id' => $row['author_id'],
                    'account_type' => 'embers',
                    'currency' => 'EMB',
                    'amount' => $row['embers'],
                    'entry_type' => 'ad_revshare_credit',
                    'key' => $key,
                    'meta' => [
                        'hard' => true,
                        'period_ym' => $period_ym,
                        'qualified_views' => $row['views'],
                        'total_qualified_views' => $calc['total_views'],
                        'share_pct' => $row['share_pct'],
                        'net_adsense_cents' => $calc['net_adsense_cents'],
                        'author_pool_cents' => $calc['author_pool_cents'],
                    ],
                ]);
                if (!empty($w['ok'])) {
                    if (!empty($w['duplicate'])) {
                        $duplicates++;
                    } else {
                        $credited_authors++;
                        $credited_embers += $row['embers'];
                    }
                }
            }

            if (is_object($wpdb) && method_exists($wpdb, 'query')) {
                $per_table = hw_ad_revenue_periods_table();
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $per_table)) === $per_table) {
                    $now = current_time('mysql');
                    $wpdb->query($wpdb->prepare(
                        "INSERT INTO %i (period_ym, net_adsense_cents, author_pool_cents, total_qualified_views, status, settled_at, created_at, updated_at)
                         VALUES (%s, %d, %d, %d, 'settled', %s, %s, %s)
                         ON DUPLICATE KEY UPDATE
                            net_adsense_cents = VALUES(net_adsense_cents),
                            author_pool_cents = VALUES(author_pool_cents),
                            total_qualified_views = VALUES(total_qualified_views),
                            status = 'settled',
                            settled_at = VALUES(settled_at),
                            updated_at = VALUES(updated_at)",
                        $per_table,
                        $period_ym,
                        $calc['net_adsense_cents'],
                        $calc['author_pool_cents'],
                        $calc['total_views'],
                        $now,
                        $now,
                        $now
                    ));
                }
            }

            return array_merge([
                'ok' => true,
                'dry_run' => false,
                'period_ym' => $period_ym,
                'credited_authors' => $credited_authors,
                'credited_embers' => $credited_embers,
                'duplicates' => $duplicates,
            ], $calc);
        } finally {
            if ($got_lock === 1 && is_object($wpdb) && method_exists($wpdb, 'get_var')) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
            }
        }
    }
}

if (!function_exists('hw_studio_ad_revshare_summary')) {
    /**
     * Author's monthly qualified chapter ad impressions and settled ad_revshare_credit earnings.
     *
     * @return array{month_views:int,prev_month_views:int,month_settled_embers:int,lifetime_settled_embers:int}
     */
    function hw_studio_ad_revshare_summary(int $author_id): array {
        $out = [
            'month_views' => 0,
            'prev_month_views' => 0,
            'month_settled_embers' => 0,
            'lifetime_settled_embers' => 0,
        ];
        if ($author_id <= 0) {
            return $out;
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return $out;
        }
        $ym = gmdate('Y-m');
        $prev_ym = gmdate('Y-m', (int) strtotime('first day of last month'));
        $imp_table = hw_chapter_ad_impressions_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $imp_table)) === $imp_table) {
            $out['month_views'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(qualified_views), 0) FROM %i WHERE author_id = %d AND date_ymd LIKE %s",
                $imp_table,
                $author_id,
                $ym . '-%'
            ));
            $out['prev_month_views'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(qualified_views), 0) FROM %i WHERE author_id = %d AND date_ymd LIKE %s",
                $imp_table,
                $author_id,
                $prev_ym . '-%'
            ));
        }
        if (function_exists('hw_monetization_table')) {
            $led = hw_monetization_table('hw_ledger_entries');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $led)) === $led) {
                $out['lifetime_settled_embers'] = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(amount_cents), 0) FROM %i WHERE account_id = %d AND account_type IN ('embers', 'ember_payable') AND entry_type = 'ad_revshare_credit'",
                    $led,
                    $author_id
                ));
                $out['month_settled_embers'] = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(amount_cents), 0) FROM %i WHERE account_id = %d AND account_type IN ('embers', 'ember_payable') AND entry_type = 'ad_revshare_credit' AND created_at >= %s",
                    $led,
                    $author_id,
                    $ym . '-01 00:00:00'
                ));
            }
        }
        return $out;
    }
}

if (!function_exists('hw_studio_ad_revshare_card_html')) {
    function hw_studio_ad_revshare_card_html(int $author_id): string {
        $s = hw_studio_ad_revshare_summary($author_id);
        if (!function_exists('hw_mono_open') || !function_exists('hw_mono_close')) {
            return '';
        }
        $html = hw_mono_open(__('Chapter Ad Revenue Share (70%)', 'default'));
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Qualified chapter views (this month)', 'default') . '</span><b>' . esc_html(number_format_i18n($s['month_views'])) . '</b></div>';
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Qualified chapter views (last month)', 'default') . '</span><b>' . esc_html(number_format_i18n($s['prev_month_views'])) . '</b></div>';
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Settled ad share (this month)', 'default') . '</span><b>' . esc_html(number_format_i18n($s['month_settled_embers'])) . '</b></div>';
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Settled ad share (lifetime)', 'default') . '</span><b>' . esc_html(number_format_i18n($s['lifetime_settled_embers'])) . '</b></div>';
        return $html . hw_mono_close();
    }
}

/* ============================================================
   WP ADMIN: MONTHLY ADSENSE NET-REVENUE SETTLEMENT UI
============================================================ */

add_action('admin_menu', static function () {
    add_submenu_page(
        'options-general.php',
        __('Chapter Ad Revenue Share', 'default'),
        __('Ad Revenue Share', 'default'),
        'manage_options',
        'hw-ad-revshare',
        'hw_ad_revshare_admin_page'
    );
});

if (!function_exists('hw_ad_revshare_admin_page')) {
    function hw_ad_revshare_admin_page(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized.', 'default'));
        }
        $default_ym = gmdate('Y-m', (int) strtotime('first day of last month'));
        $period_ym = $default_ym;
        $net_dollars = '';
        $result = null;

        if (isset($_POST['hw_adrev_action'], $_POST['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['_wpnonce'])), 'hw_adrev_settle')) {
            $action = sanitize_key(wp_unslash((string) $_POST['hw_adrev_action']));
            $period_ym = sanitize_text_field(wp_unslash((string) ($_POST['period_ym'] ?? $default_ym)));
            $net_dollars = sanitize_text_field(wp_unslash((string) ($_POST['net_adsense_dollars'] ?? '0')));
            $net_cents = (int) round(max(0.0, (float) $net_dollars) * 100);
            $result = hw_ad_revshare_settle_period($period_ym, $net_cents, $action !== 'settle');
        }

        global $wpdb;
        $per_table = hw_ad_revenue_periods_table();
        $history = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $per_table)) === $per_table)
            ? (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY period_ym DESC LIMIT 24', $per_table), ARRAY_A)
            : [];
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('HearthWrite · Chapter Ad Revenue Share (70% Net)', 'default'); ?></h1>
            <form method="post">
                <?php wp_nonce_field('hw_adrev_settle'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="hw-adrev-ym"><?php esc_html_e('Period (YYYY-MM)', 'default'); ?></label></th>
                        <td><input id="hw-adrev-ym" type="text" name="period_ym" value="<?php echo esc_attr($period_ym); ?>" pattern="\d{4}-\d{2}" required></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="hw-adrev-usd"><?php esc_html_e('Net AdSense Revenue (USD)', 'default'); ?></label></th>
                        <td><input id="hw-adrev-usd" type="number" name="net_adsense_dollars" step="0.01" min="0" value="<?php echo esc_attr($net_dollars); ?>" required></td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="submit" name="hw_adrev_action" value="preview" class="button"><?php esc_html_e('Preview 70% Shares', 'default'); ?></button>
                    <button type="submit" name="hw_adrev_action" value="settle" class="button button-primary"><?php esc_html_e('Settle & Credit Authors', 'default'); ?></button>
                </p>
            </form>

            <?php if (is_array($result) && !empty($result['ok'])) : ?>
                <div class="notice notice-<?php echo !empty($result['dry_run']) ? 'info' : 'success'; ?>">
                    <p>
                        <?php
                        echo esc_html(sprintf(
                            '%s · Period %s · Net $%s · 70%% Author Pool $%s · %s qualified views',
                            !empty($result['dry_run']) ? 'Preview' : 'Settled',
                            (string) ($result['period_ym'] ?? ''),
                            number_format(((int) ($result['net_adsense_cents'] ?? 0)) / 100, 2),
                            number_format(((int) ($result['author_pool_cents'] ?? 0)) / 100, 2),
                            number_format_i18n((int) ($result['total_views'] ?? 0))
                        ));
                        ?>
                    </p>
                </div>
                <?php if (!empty($result['shares'])) : ?>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Author', 'default'); ?></th>
                                <th><?php esc_html_e('Qualified Views', 'default'); ?></th>
                                <th><?php esc_html_e('Share %', 'default'); ?></th>
                                <th><?php esc_html_e('Embers Credit', 'default'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ((array) $result['shares'] as $s) : ?>
                                <tr>
                                    <td><?php echo esc_html((string) get_the_author_meta('display_name', (int) $s['author_id']) . ' (#' . (int) $s['author_id'] . ')'); ?></td>
                                    <td><?php echo esc_html(number_format_i18n((int) $s['views'])); ?></td>
                                    <td><?php echo esc_html(number_format((float) $s['share_pct'], 2) . '%'); ?></td>
                                    <td><?php echo esc_html(number_format_i18n((int) $s['embers'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            <?php endif; ?>

            <h2><?php esc_html_e('Settlement History', 'default'); ?></h2>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Period', 'default'); ?></th>
                        <th><?php esc_html_e('Net AdSense', 'default'); ?></th>
                        <th><?php esc_html_e('70% Author Pool', 'default'); ?></th>
                        <th><?php esc_html_e('Qualified Views', 'default'); ?></th>
                        <th><?php esc_html_e('Status', 'default'); ?></th>
                        <th><?php esc_html_e('Settled At', 'default'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($history === []) : ?>
                        <tr><td colspan="6"><?php esc_html_e('No periods settled yet.', 'default'); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ($history as $h) : ?>
                            <tr>
                                <td><?php echo esc_html((string) ($h['period_ym'] ?? '')); ?></td>
                                <td><?php echo esc_html('$' . number_format(((int) ($h['net_adsense_cents'] ?? 0)) / 100, 2)); ?></td>
                                <td><?php echo esc_html('$' . number_format(((int) ($h['author_pool_cents'] ?? 0)) / 100, 2)); ?></td>
                                <td><?php echo esc_html(number_format_i18n((int) ($h['total_qualified_views'] ?? 0))); ?></td>
                                <td><?php echo esc_html((string) ($h['status'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($h['settled_at'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
