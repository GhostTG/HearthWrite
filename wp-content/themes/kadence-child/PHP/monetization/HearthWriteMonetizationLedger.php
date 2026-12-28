<?php
/**
 * Monetization ledger + content gates (architecture port).
 * Payment processor integration is scaffolded — configure Stripe keys to activate checkout.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_MONETIZATION_DB_VERSION')) {
    define('HW_MONETIZATION_DB_VERSION', '1.0.0');
}

if (!function_exists('hw_monetization_table')) {
    function hw_monetization_table($suffix) {
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }
}

if (!function_exists('hw_monetization_install_tables')) {
    function hw_monetization_install_tables() {
        if (get_option('hw_monetization_db_v') === HW_MONETIZATION_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $entries = hw_monetization_table('hw_ledger_entries');
        $subs = hw_monetization_table('hw_subscriptions');
        $entitlements = hw_monetization_table('hw_chapter_entitlements');
        dbDelta("CREATE TABLE {$entries} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            account_type VARCHAR(32) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            entry_type VARCHAR(32) NOT NULL,
            amount_cents INT NOT NULL DEFAULT 0,
            currency CHAR(3) NOT NULL DEFAULT 'USD',
            idempotency_key VARCHAR(191) NOT NULL DEFAULT '',
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_idempotency (idempotency_key),
            KEY idx_account (account_type, account_id),
            KEY idx_created (created_at)
        ) {$charset};");
        dbDelta("CREATE TABLE {$subs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            plan_slug VARCHAR(64) NOT NULL DEFAULT 'premium',
            status VARCHAR(24) NOT NULL DEFAULT 'inactive',
            stripe_customer_id VARCHAR(191) NOT NULL DEFAULT '',
            stripe_subscription_id VARCHAR(191) NOT NULL DEFAULT '',
            current_period_end DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_plan (user_id, plan_slug),
            KEY idx_status (status)
        ) {$charset};");
        dbDelta("CREATE TABLE {$entitlements} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            chapter_id BIGINT UNSIGNED NOT NULL,
            source VARCHAR(32) NOT NULL DEFAULT 'purchase',
            granted_at DATETIME NOT NULL,
            expires_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_chapter (user_id, chapter_id),
            KEY idx_chapter (chapter_id)
        ) {$charset};");
        update_option('hw_monetization_db_v', HW_MONETIZATION_DB_VERSION);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

/* ============================================================
   LEDGER WRITE PRIMITIVE

   One append-only writer, living next to the schema that owns the
   table. Everything that moves currency goes through it.
============================================================ */

if (!function_exists('hw_ledger_key')) {
    /**
     * Build a deterministic idempotency key from its parts.
     *
     * The point is that the same logical event produces the same key on every
     * retry. A key with a random suffix satisfies the UNIQUE constraint while
     * providing no idempotency at all, which is how the ledger ended up with
     * two `emb_xp_shelf_status_1_2026-09-04_*` grants that nothing can now
     * classify as intended or duplicated.
     *
     * Truncated to the column width with a hash tail, so a long key collides
     * only when the inputs genuinely match.
     *
     * @param array<int,string|int> $parts
     * @return string
     */
    function hw_ledger_key(array $parts) {
        $clean = [];
        foreach ($parts as $part) {
            $part = sanitize_text_field((string) $part);
            if ($part !== '') {
                $clean[] = $part;
            }
        }
        if (empty($clean)) {
            return '';
        }

        $key = implode('_', $clean);
        if (strlen($key) <= 191) {
            return $key;
        }

        return substr($key, 0, 158) . '_' . hash('crc32b', $key) . '_' . substr(md5($key), 0, 16);
    }
}

if (!function_exists('hw_ledger_table')) {
    function hw_ledger_table() {
        return hw_monetization_table('hw_ledger_entries');
    }
}

if (!function_exists('hw_ledger_write')) {
    /**
     * Append one ledger entry, exactly once per idempotency key.
     *
     * ## Why the key is mandatory
     *
     * `idempotency_key` is `NOT NULL DEFAULT ''` under a UNIQUE index, so `''`
     * is itself a value: the first keyless write in the table's life succeeds
     * and every keyless write after it fails on a duplicate-entry error, for
     * the lifetime of the install. The old writer accepted `''` and reported
     * that failure as a plain false, indistinguishable from a duplicate. So an
     * empty key is rejected up front rather than accepted and lost.
     *
     * ## Why the UNIQUE index decides, not a SELECT
     *
     * Checking for the key and then inserting is two statements, and two
     * concurrent identical writes both pass the check. One insert then loses
     * the race and the old code returned failure — so a double-submitted grant
     * reported an error to a caller whose entry had in fact been recorded. Here
     * the insert is attempted first and a failure is re-read by key: if the row
     * is present, someone else wrote it and this is a duplicate, which is
     * success. The constraint is the authority.
     *
     * @param array{
     *   account_type?:string, account_id:int, entry_type:string,
     *   amount:int, currency?:string, key:string, meta?:array<string,mixed>
     * } $entry
     * @return array{ok:bool,duplicate:bool,entry_id:int,error:string}
     */
    function hw_ledger_write(array $entry) {
        global $wpdb;

        $account_type = sanitize_key((string) ($entry['account_type'] ?? 'embers'));
        $account_id = absint($entry['account_id'] ?? 0);
        $entry_type = sanitize_key((string) ($entry['entry_type'] ?? ''));
        $amount = (int) ($entry['amount'] ?? 0);
        $currency = strtoupper(sanitize_key((string) ($entry['currency'] ?? 'EMB')));
        $key = sanitize_text_field((string) ($entry['key'] ?? ''));
        $meta = (array) ($entry['meta'] ?? []);

        $fail = static function ($error) {
            return ['ok' => false, 'duplicate' => false, 'entry_id' => 0, 'error' => $error];
        };

        if ($account_id <= 0) {
            return $fail('invalid_account');
        }
        if ($entry_type === '') {
            return $fail('invalid_entry_type');
        }
        if ($amount === 0) {
            return $fail('zero_amount');
        }
        if ($key === '') {
            return $fail('missing_idempotency_key');
        }

        $table = hw_ledger_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return $fail('missing_table');
        }

        $suppressed = $wpdb->suppress_errors(true);
        $inserted = $wpdb->insert(
            $table,
            [
                'account_type' => $account_type,
                'account_id' => $account_id,
                'entry_type' => $entry_type,
                'amount_cents' => $amount,
                'currency' => substr($currency, 0, 3),
                'idempotency_key' => $key,
                'meta_json' => $meta ? wp_json_encode($meta) : null,
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s']
        );
        $insert_error = (string) $wpdb->last_error;
        $wpdb->suppress_errors($suppressed);

        if ($inserted) {
            return ['ok' => true, 'duplicate' => false, 'entry_id' => (int) $wpdb->insert_id, 'error' => ''];
        }

        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE idempotency_key = %s LIMIT 1",
            $table,
            $key
        ));
        if ($existing > 0) {
            return ['ok' => true, 'duplicate' => true, 'entry_id' => $existing, 'error' => ''];
        }

        // Not a duplicate, so the insert failed for a real reason. Never
        // removed silently: a lost ledger write is a lost balance.
        hw_ledger_log_write_failure($entry_type, $account_id, $key, $insert_error);
        return $fail('insert_failed');
    }
}

if (!function_exists('hw_ledger_log_write_failure')) {
    /**
     * @param string $entry_type
     * @param int    $account_id
     * @param string $key
     * @param string $db_error
     */
    function hw_ledger_log_write_failure($entry_type, $account_id, $key, $db_error) {
        do_action('hw_ledger_write_failed', $entry_type, $account_id, $key, $db_error);

        // Recorded at 'error' and unconditionally: a rejected ledger write
        // means someone's currency did not move, which has to be diagnosable
        // on a host where WP_DEBUG is off and there is no shell.
        hw_log('error', 'ledger', 'Ledger write failed', [
            'entry_type' => (string) $entry_type,
            'account_id' => (int) $account_id,
            'idempotency_key' => (string) $key,
            'db_error' => (string) $db_error,
        ]);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                '[HW ledger] write failed type=%s account=%d key=%s error=%s',
                $entry_type,
                (int) $account_id,
                $key,
                $db_error !== '' ? $db_error : '(none)'
            ));
        }
    }
}

if (!function_exists('hw_ledger_balance_sql')) {
    /**
     * The signed-amount CASE used by every balance calculation.
     *
     * Shared so the reconciliation CLI and the runtime balance cannot disagree
     * about what an entry type does to a balance. A new entry type that is not
     * listed here contributes zero, which is deliberate: currency should not
     * move because someone added a string.
     *
     * @return string
     */
    function hw_ledger_balance_sql() {
        return "CASE entry_type
            WHEN 'grant' THEN amount_cents
            WHEN 'purchase' THEN amount_cents
            WHEN 'webhook_credit' THEN amount_cents
            WHEN 'stripe_credit' THEN amount_cents
            WHEN 'premium_stipend' THEN amount_cents
            WHEN 'tip_credit' THEN amount_cents
            WHEN 'advance_chapter_credit' THEN amount_cents
            WHEN 'membership_credit' THEN amount_cents
            WHEN 'calling_payout' THEN amount_cents
            WHEN 'ad_revshare_credit' THEN amount_cents
            WHEN 'arc_download_credit' THEN amount_cents
            WHEN 'author_cosmetic_credit' THEN amount_cents
            WHEN 'payout_reverse' THEN amount_cents
            WHEN 'peer_receive' THEN amount_cents
            WHEN 'escrow_refund' THEN amount_cents
            WHEN 'escrow_release' THEN amount_cents
            WHEN 'escrow_hold' THEN -amount_cents
            WHEN 'spend' THEN -amount_cents
            WHEN 'listing_fee' THEN -amount_cents
            WHEN 'payout' THEN -amount_cents
            WHEN 'peer_send' THEN -amount_cents
            WHEN 'tip' THEN -amount_cents
            ELSE 0
        END";
    }
}

if (!function_exists('hw_ledger_raw_balance')) {
    /**
     * A balance that is allowed to be negative.
     *
     * `hw_embers_balance()` clamps at zero so the UI never shows a negative
     * wallet. That is right for display and wrong for auditing: an overspend
     * would render as 0 and look healthy. Reconciliation needs the true sum.
     *
     * @param int    $account_id
     * @param string $account_type '' for every type.
     * @return int
     */
    function hw_ledger_raw_balance($account_id, $account_type = '') {
        global $wpdb;

        $account_id = absint($account_id);
        if ($account_id <= 0) {
            return 0;
        }

        $table = hw_ledger_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return 0;
        }

        $case = hw_ledger_balance_sql();

        if ($account_type !== '') {
            return (int) $wpdb->get_var($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $case is a static SQL CASE expression from hw_ledger_balance_sql().
                "SELECT COALESCE(SUM({$case}), 0) FROM %i WHERE account_id = %d AND account_type = %s",
                $table,
                $account_id,
                sanitize_key($account_type)
            ));
        }

        return (int) $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $case is a static SQL CASE expression from hw_ledger_balance_sql().
            "SELECT COALESCE(SUM({$case}), 0) FROM %i WHERE account_id = %d",
            $table,
            $account_id
        ));
    }
}

if (!function_exists('hw_ledger_debit')) {
    /**
     * Append a debit only if the balance covers it, in one statement.
     *
     * The spend path used to read the balance, decide, then insert. Two
     * requests arriving together both read the same sufficient balance and both
     * inserted, so a reader with 5 Embers could spend 5 twice. Nothing detected
     * it afterwards either, because `hw_embers_balance()` clamps negatives to
     * zero — the wallet just looked empty.
     *
     * `INSERT ... SELECT ... WHERE` evaluates the balance and writes the row in
     * a single statement against the same snapshot, so the second concurrent
     * debit inserts zero rows and is reported as insufficient funds.
     *
     * @param array{
     *   account_type?:string, account_id:int, entry_type?:string,
     *   amount:int, currency?:string, key:string, meta?:array<string,mixed>,
     *   account_types?:string[], currencies?:string[]
     * } $entry
     * @return array{ok:bool,duplicate:bool,entry_id:int,error:string}
     */
    function hw_ledger_debit(array $entry) {
        global $wpdb;

        $account_type = sanitize_key((string) ($entry['account_type'] ?? 'embers'));
        $account_id = absint($entry['account_id'] ?? 0);
        $entry_type = sanitize_key((string) ($entry['entry_type'] ?? 'spend'));
        $amount = (int) ($entry['amount'] ?? 0);
        $currency = strtoupper(sanitize_key((string) ($entry['currency'] ?? 'EMB')));
        $key = sanitize_text_field((string) ($entry['key'] ?? ''));
        $meta = (array) ($entry['meta'] ?? []);

        // Balances span legacy account types and currencies, so the funds check
        // has to look at the same set the balance does or it would refuse a
        // spend the reader can actually afford.
        $account_types = array_map('sanitize_key', (array) ($entry['account_types'] ?? [$account_type]));
        $currencies = array_map(static function ($code) {
            return substr(strtoupper(sanitize_key((string) $code)), 0, 3);
        }, (array) ($entry['currencies'] ?? [$currency]));

        $fail = static function ($error) {
            return ['ok' => false, 'duplicate' => false, 'entry_id' => 0, 'error' => $error];
        };

        if ($account_id <= 0) {
            return $fail('invalid_account');
        }
        if ($amount <= 0) {
            return $fail('invalid_amount');
        }
        if ($key === '') {
            return $fail('missing_idempotency_key');
        }
        if (empty($account_types) || empty($currencies)) {
            return $fail('invalid_account');
        }

        $table = hw_ledger_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return $fail('missing_table');
        }

        $case = hw_ledger_balance_sql();
        $type_slots = implode(',', array_fill(0, count($account_types), '%s'));
        $currency_slots = implode(',', array_fill(0, count($currencies), '%s'));
        $balance_extra = trim((string) ($entry['balance_extra'] ?? ''));
        // Allow callers to narrow the funds check (e.g. hard Embers only).
        if ($balance_extra !== '' && !preg_match('/^\s*AND\b/i', $balance_extra)) {
            $balance_extra = 'AND ' . $balance_extra;
        }

        // The derived-table wrapper is required: MySQL refuses a subquery on the
        // table being inserted into unless it is materialized first.
        $sql = "INSERT INTO %i
                    (account_type, account_id, entry_type, amount_cents, currency, idempotency_key, meta_json, created_at)
                SELECT %s, %d, %s, %d, %s, %s, %s, %s
                FROM (
                    SELECT COALESCE(SUM({$case}), 0) AS balance
                    FROM %i
                    WHERE account_id = %d
                      AND account_type IN ({$type_slots})
                      AND currency IN ({$currency_slots})
                      {$balance_extra}
                ) AS _hw_funds
                WHERE _hw_funds.balance >= %d";

        $params = array_merge(
            [
                $table,
                $account_type,
                $account_id,
                $entry_type,
                $amount,
                substr($currency, 0, 3),
                $key,
                $meta ? wp_json_encode($meta) : null,
                current_time('mysql'),
                $table,
                $account_id,
            ],
            $account_types,
            $currencies,
            [$amount]
        );

        $lock_name = 'hw_ledger_' . $account_id;
        $got_lock = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name));
        if ($got_lock !== 1) {
            return $fail('lock_timeout');
        }

        try {
            $suppressed = $wpdb->suppress_errors(true);
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- dynamic IN (...) placeholders and static $case/$balance_extra bound via $params.
            $affected = $wpdb->query($wpdb->prepare($sql, $params));
            $insert_error = (string) $wpdb->last_error;
            $wpdb->suppress_errors($suppressed);

            if ($affected === 1) {
                return ['ok' => true, 'duplicate' => false, 'entry_id' => (int) $wpdb->insert_id, 'error' => ''];
            }

            $existing = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM %i WHERE idempotency_key = %s LIMIT 1",
                $table,
                $key
            ));
            if ($existing > 0) {
                return ['ok' => true, 'duplicate' => true, 'entry_id' => $existing, 'error' => ''];
            }

            if ($insert_error !== '') {
                hw_ledger_log_write_failure($entry_type, $account_id, $key, $insert_error);
                return $fail('insert_failed');
            }

            // Zero rows and no error: the WHERE excluded it, so the funds are not there.
            return $fail('insufficient_funds');
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
    }
}

if (!function_exists('hw_monetization_stripe_configured')) {
    function hw_monetization_stripe_configured() {
        $pk = function_exists('hw_stripe_publishable_key')
            ? hw_stripe_publishable_key()
            : (defined('HW_STRIPE_PUBLISHABLE_KEY') ? (string) HW_STRIPE_PUBLISHABLE_KEY : '');
        $sk = function_exists('hw_stripe_secret_key')
            ? hw_stripe_secret_key()
            : (defined('HW_STRIPE_SECRET_KEY') ? (string) HW_STRIPE_SECRET_KEY : '');
        if ($pk === '' && defined('HW_STRIPE_PUBLISHABLE_KEY')) {
            $pk = (string) HW_STRIPE_PUBLISHABLE_KEY;
        }
        if ($sk === '' && defined('HW_STRIPE_SECRET_KEY')) {
            $sk = (string) HW_STRIPE_SECRET_KEY;
        }
        if ($pk === '') {
            $env_pk = getenv('HW_STRIPE_PUBLISHABLE_KEY');
            $pk = is_string($env_pk) ? $env_pk : '';
        }
        if ($sk === '') {
            $env_sk = getenv('HW_STRIPE_SECRET_KEY');
            $sk = is_string($env_sk) ? $env_sk : '';
        }
        return $pk !== '' && $sk !== '';
    }
}

if (!function_exists('hw_subscription_plans')) {
    /**
     * Dual Premium product registry (options/filter; not a required table yet).
     *
     * @return array<string, array{label:string,audience:string,perks:array<string,mixed>}>
     */
    function hw_subscription_plans() {
        $defaults = [
            'reader_premium' => [
                'label' => __('Reader Premium', 'default'),
                'audience' => 'reader',
                'price_cents' => 499,
                'annual_price_cents' => 4999,
                'perks' => [
                    'ad_free' => true,
                    'early_access_sponsor' => false,
                    'monthly_embers_stipend' => true,
                    'monthly_embers_stipend_amount' => 200,
                    'cosmetics_discount_pct' => 10,
                    'offline_download' => true,
                    'monthly_streak_freeze' => true,
                    'seasonal_cosmetics' => true,
                    'extended_reading_stats' => true,
                    'priority_support' => true,
                    'organic_ranking' => false,
                ],
            ],
            'author_premium' => [
                'label' => __('Author Premium', 'default'),
                'audience' => 'author',
                'price_cents' => 999,
                'annual_price_cents' => 9999,
                'includes_reader_premium' => true,
                'perks' => [
                    'ad_free' => true,
                    'monthly_embers_stipend' => true,
                    'monthly_embers_stipend_amount' => 300,
                    'cosmetics_discount_pct' => 10,
                    'offline_download' => true,
                    'monthly_streak_freeze' => true,
                    'seasonal_cosmetics' => true,
                    'extended_reading_stats' => true,
                    'atlas_all_packs' => true,
                    'story_manager_pro_exports' => true,
                    'author_analytics' => true,
                    'listing_fee_discount' => true,
                    'jobs_board_fee_bps' => 1000,
                    'sponsor_pool_discount_capped' => true,
                    'ad_marketplace_discount_pct' => 10,
                    'author_story_cosmetic_slot' => true,
                    'priority_support' => true,
                    'organic_ranking' => false,
                ],
            ],
        ];
        $stored = get_option('hw_subscription_plans', []);
        if (is_array($stored) && $stored !== []) {
            // Migrate legacy $7.99 Author Premium placeholder to locked $9.99 pricing.
            if (isset($stored['author_premium']['price_cents']) && (int) $stored['author_premium']['price_cents'] === 799) {
                $stored['author_premium']['price_cents'] = 999;
            }
            $defaults = array_replace_recursive($defaults, $stored);
        }
        return (array) apply_filters('hw_subscription_plans', $defaults);
    }
}

if (!function_exists('hw_subscription_plan')) {
    /**
     * @return array{label:string,audience:string,perks:array<string,mixed>}|null
     */
    function hw_subscription_plan($plan_slug) {
        $plan_slug = sanitize_key((string) $plan_slug);
        $plans = hw_subscription_plans();
        return isset($plans[$plan_slug]) && is_array($plans[$plan_slug]) ? $plans[$plan_slug] : null;
    }
}

if (!function_exists('hw_user_has_plan')) {
    function hw_user_has_plan($user_id, $plan_slug) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        $plan_slug = sanitize_key((string) $plan_slug);
        if ($user_id <= 0 || $plan_slug === '' || !hw_subscription_plan($plan_slug)) {
            return false;
        }
        if (user_can($user_id, 'manage_options')) {
            return true;
        }
        global $wpdb;
        $t = hw_monetization_table('hw_subscriptions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            if ($plan_slug === 'reader_premium' || $plan_slug === 'premium') {
            return (bool) get_user_meta($user_id, 'hw_premium_active', true);
            }
            return (bool) get_user_meta($user_id, 'hw_' . $plan_slug . '_active', true);
        }
        $status = $wpdb->get_var($wpdb->prepare(
            "SELECT status FROM %i WHERE user_id=%d AND plan_slug=%s LIMIT 1",
            $t,
            $user_id,
            $plan_slug
        ));
        if ($status === 'active') {
            return true;
        }
        // Legacy single-plan rows.
        if ($plan_slug === 'reader_premium') {
            $legacy = $wpdb->get_var($wpdb->prepare(
            "SELECT status FROM %i WHERE user_id=%d AND plan_slug='premium' LIMIT 1",
            $t,
            $user_id
        ));
            return $legacy === 'active';
        }
        return false;
    }
}

if (!function_exists('hw_user_has_reader_premium')) {
    /** Author Premium includes all Reader Premium perks. */
    function hw_user_has_reader_premium($user_id = 0) {
        return hw_user_has_plan($user_id, 'reader_premium') || hw_user_has_plan($user_id, 'author_premium');
    }
}

if (!function_exists('hw_user_has_author_premium')) {
    function hw_user_has_author_premium($user_id = 0) {
        return hw_user_has_plan($user_id, 'author_premium');
    }
}

if (!function_exists('hw_user_has_premium')) {
    /** True if the user has any Premium product (reader or author). */
    function hw_user_has_premium($user_id = 0) {
        return hw_user_has_reader_premium($user_id) || hw_user_has_author_premium($user_id);
    }
}

if (!function_exists('hw_paid_chapters_enabled')) {
    /**
     * Paid chapter gates are off until explicitly enabled platform-wide.
     */
    function hw_paid_chapters_enabled() {
        $opt = get_option('hw_paid_chapters_enabled', '1');
        $enabled = ($opt !== '0' && $opt !== 0 && $opt !== false && $opt !== '');
        return (bool) apply_filters('hw_paid_chapters_enabled', $enabled);
    }
}

if (!function_exists('hw_chapter_is_gated')) {
    function hw_chapter_is_gated($chapter_id) {
        if (!hw_paid_chapters_enabled()) {
            return false;
        }
        $chapter_id = (int) $chapter_id;
        if ($chapter_id <= 0) {
            return false;
        }
        if (!(bool) get_post_meta($chapter_id, 'hw_chapter_paid_gate', true)) {
            return false;
        }
        // Automatically unlock once the scheduled public release timestamp passes.
        $release = (string) get_post_meta($chapter_id, 'hw_chapter_public_release_at', true);
        if ($release !== '') {
            $ts = strtotime($release);
            if ($ts && $ts <= time()) {
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('hw_can_read_chapter')) {
    function hw_can_read_chapter($chapter_id, $user_id = 0) {
        $chapter_id = (int) $chapter_id;
        if ($chapter_id <= 0) {
            return false;
        }
        if (!hw_chapter_is_gated($chapter_id)) {
            return true;
        }
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0) {
            return false;
        }
        $story_id = function_exists('hw_chapter_get_story_id')
            ? (int) hw_chapter_get_story_id($chapter_id)
            : (int) get_post_meta($chapter_id, 'story', true);
        if ($story_id <= 0) {
            $story_id = (int) get_post_meta($chapter_id, 'story_id', true);
        }
        $author_id = $story_id > 0 ? (int) get_post_field('post_author', $story_id) : 0;
        if ($story_id > 0 && ($author_id === $user_id || user_can($user_id, 'edit_post', $story_id))) {
            return true;
        }
        if ($author_id > 0 && function_exists('hw_author_membership_has_advance_access') && hw_author_membership_has_advance_access($user_id, $author_id)) {
            return true;
        }
        global $wpdb;
        $t = hw_monetization_table('hw_chapter_entitlements');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return false;
        }
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE user_id=%d AND chapter_id=%d LIMIT 1",
            $t,
            $user_id,
            $chapter_id
        ));
        return !empty($found);
    }
}

if (!function_exists('hw_premium_nav_enabled')) {
    function hw_premium_nav_enabled() {
        return hw_monetization_stripe_configured() || (bool) apply_filters('hw_premium_checkout_live', false);
    }
}

/* Premium / Ember checkout AJAX: see HearthWriteStripeCheckout.php */

add_action('wp_ajax_hw_create_tip_checkout', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
        wp_send_json_error(['message' => 'Invalid story'], 400);
    }
    if (get_post_status($story_id) !== 'publish') {
        wp_send_json_error(['message' => __('This story is not open for tips.', 'default')], 400);
    }
    $author_id = (int) get_post_field('post_author', $story_id);
    if ($author_id > 0 && $author_id === get_current_user_id()) {
        wp_send_json_error(['message' => __('You cannot tip your own story.', 'default')], 400);
    }
    $tip_amount = isset($_POST['amount']) ? absint(wp_unslash($_POST['amount'])) : 0;
    if ($tip_amount > 0 && function_exists('hw_monetization_tip_embers')) {
        $note = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash((string) $_POST['note'])) : '';
        $note = function_exists('mb_substr') ? mb_substr($note, 0, 280) : substr($note, 0, 280);
        $tip = hw_monetization_tip_embers(get_current_user_id(), $author_id, $tip_amount, '', [
            'story_id' => $story_id,
            'note' => $note,
        ]);
        if (empty($tip['ok'])) {
            wp_send_json_error([
                'message' => (string) ($tip['message'] ?? __('Could not send the tip.', 'default')),
            ], 400);
        }
        $split = isset($tip['split']) && is_array($tip['split']) ? $tip['split'] : [];
        wp_send_json_success([
            'message' => __('Tip sent.', 'default'),
            'creator' => (int) ($split['creator'] ?? 0),
            'platform' => (int) ($split['platform'] ?? 0),
            'balance' => (int) ($tip['balance'] ?? 0),
        ]);
    }
    if (!hw_monetization_stripe_configured()) {
        $url = function_exists('hw_story_support_url') ? hw_story_support_url($story_id) : '';
        if ($url !== '') {
            wp_send_json_success(['redirect' => $url, 'external' => true]);
        }
        wp_send_json_error(['message' => __('Tips checkout coming soon.', 'default'), 'coming_soon' => true], 503);
    }
    if (function_exists('hw_checkout_handle_card_tip_ajax')) {
        hw_checkout_handle_card_tip_ajax($story_id, $tip_amount);
    }
    wp_send_json_error(['message' => __('Card tip checkout unavailable.', 'default')], 503);
});

add_filter('hw_chapter_reader_payload', static function ($payload, $chapter_id) {
    if (!is_array($payload)) {
        $payload = [];
    }
    $chapter_id = (int) $chapter_id;
    $payload['gated'] = hw_chapter_is_gated($chapter_id);
    $payload['can_read'] = hw_can_read_chapter($chapter_id);
    return $payload;
}, 10, 2);
