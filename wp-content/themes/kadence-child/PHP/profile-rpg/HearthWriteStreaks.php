<?php
/**
 * Gamification v4 — Daily Streaks, Earned Graces & Freezes Engine.
 *
 * Kinds: 'read' (Wanderer), 'write' (Emberwright), 'prompt' (Weekly Prompt).
 * Rules (locked in gamification_v4_spec.md §4):
 * - Earned grace: +1 freeze every 7 consecutive real (non-frozen) streak days.
 * - Bank cap: max 2 freezes banked per streak kind across all sources.
 * - Auto-bridge: automatically bridges 1 missed day on next real activity; never bridges 2
 *   consecutive missed days, never adds XP/Wisps/badges, never retroactive.
 * - Optional purchase (opens at current >= 3): max 2/calendar month shared across currencies & kinds.
 *   1st in month: 100 Wisps or 50 Embers | 2nd in month: 200 Wisps or 100 Embers | 3rd+: blocked.
 * - Only allowed paid currency debit reason: 'streak_freeze_purchase'.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_STREAK_GRACE_INTERVAL')) {
    define('HW_STREAK_GRACE_INTERVAL', 7);
}
if (!defined('HW_STREAK_MAX_FREEZES')) {
    define('HW_STREAK_MAX_FREEZES', 2);
}
if (!defined('HW_STREAK_BUY_MIN_DAYS')) {
    define('HW_STREAK_BUY_MIN_DAYS', 3);
}
if (!defined('HW_STREAK_BUY_MONTHLY_CAP')) {
    define('HW_STREAK_BUY_MONTHLY_CAP', 2);
}
if (!defined('HW_STREAK_TZ_LOCKOUT_SECONDS')) {
    define('HW_STREAK_TZ_LOCKOUT_SECONDS', 604800);
}

/* ============================================================
   PURE MATH KERNEL (ZERO DB / WP SIDE EFFECTS — UNIT TESTABLE)
============================================================ */

if (!function_exists('hw_streak_freeze_price')) {
    /**
     * Price for next streak freeze purchase in the current calendar month.
     *
     * @param int    $purchases_this_month 0, 1, or >=2
     * @param string $currency             'wisps' | 'embers'
     * @return int|null Null when monthly cap is reached or currency is invalid.
     */
    function hw_streak_freeze_price($purchases_this_month, $currency) {
        $count = max(0, (int) $purchases_this_month);
        if ($count >= HW_STREAK_BUY_MONTHLY_CAP) {
            return null;
        }
        $currency = strtolower(trim((string) $currency));
        $table = [
            'wisps' => [100, 200],
            'embers' => [50, 100],
        ];
        if (!isset($table[$currency][$count])) {
            return null;
        }
        return (int) $table[$currency][$count];
    }
}

if (!function_exists('hw_streak_compute_tick')) {
    /**
     * Compute the next streak state when a real qualifying activity occurs on $today.
     *
     * @param array{
     *   current?:int,
     *   longest?:int,
     *   real_days_since_grace?:int,
     *   last_day?:string,
     *   last_frozen_day?:string,
     *   freezes?:int,
     *   freezes_earned_total?:int
     * } $state
     * @param string $today        YYYY-MM-DD
     * @param string $yesterday    YYYY-MM-DD
     * @param string $two_days_ago YYYY-MM-DD
     * @return array{
     *   state:array{current:int,longest:int,real_days_since_grace:int,last_day:string,last_frozen_day:string,freezes:int,freezes_earned_total:int},
     *   changed:bool,
     *   freeze_consumed:bool,
     *   grace_earned:bool,
     *   reset:bool
     * }
     */
    function hw_streak_compute_tick(array $state, $today, $yesterday, $two_days_ago) {
        $current = max(0, (int) ($state['current'] ?? 0));
        $longest = max(0, (int) ($state['longest'] ?? 0));
        $since_grace = max(0, (int) ($state['real_days_since_grace'] ?? 0));
        $last_day = (string) ($state['last_day'] ?? '');
        $last_frozen = (string) ($state['last_frozen_day'] ?? '');
        $freezes = max(0, min(HW_STREAK_MAX_FREEZES, (int) ($state['freezes'] ?? 0)));
        $earned_total = max(0, (int) ($state['freezes_earned_total'] ?? 0));

        // Idempotent on same day.
        if ($last_day === $today) {
            return [
                'state' => [
                    'current' => max(1, $current),
                    'longest' => max($longest, max(1, $current)),
                    'real_days_since_grace' => $since_grace,
                    'last_day' => $last_day,
                    'last_frozen_day' => $last_frozen,
                    'freezes' => $freezes,
                    'freezes_earned_total' => $earned_total,
                ],
                'changed' => false,
                'freeze_consumed' => false,
                'grace_earned' => false,
                'reset' => false,
            ];
        }

        $freeze_consumed = false;
        $grace_earned = false;
        $reset = false;

        if ($last_day === $yesterday && $current > 0) {
            $current += 1;
            $since_grace += 1;
        } elseif (
            $last_day === $two_days_ago
            && $current > 0
            && $freezes > 0
            && $last_frozen !== $two_days_ago
        ) {
            // Auto-bridge 1 missed day ($yesterday). Frozen day adds 0 streak days / 0 XP.
            $freezes -= 1;
            $last_frozen = $yesterday;
            $freeze_consumed = true;
            $current += 1;
            $since_grace += 1;
        } else {
            if ($current > 0) {
                $reset = true;
            }
            $current = 1;
            $since_grace = 1;
        }

        // Earned grace: +1 freeze every 7 consecutive real (non-frozen) days, capped at 2 banked.
        if ($since_grace >= HW_STREAK_GRACE_INTERVAL) {
            $since_grace -= HW_STREAK_GRACE_INTERVAL;
            $earned_total += 1;
            if ($freezes < HW_STREAK_MAX_FREEZES) {
                $freezes += 1;
                $grace_earned = true;
            }
        }

        $longest = max($longest, $current);

        return [
            'state' => [
                'current' => $current,
                'longest' => $longest,
                'real_days_since_grace' => $since_grace,
                'last_day' => $today,
                'last_frozen_day' => $last_frozen,
                'freezes' => $freezes,
                'freezes_earned_total' => $earned_total,
            ],
            'changed' => true,
            'freeze_consumed' => $freeze_consumed,
            'grace_earned' => $grace_earned,
            'reset' => $reset,
        ];
    }
}

/* ============================================================
   USER TIMEZONE & LOCAL DAY KEYS (7-DAY LOCKOUT)
============================================================ */

if (!function_exists('hw_gam_user_timezone')) {
    /**
     * @return DateTimeZone
     * @param mixed $user_id
     */
    function hw_gam_user_timezone($user_id) {
        $user_id = absint($user_id);
        if ($user_id > 0 && function_exists('get_user_meta')) {
            $tz_str = trim((string) get_user_meta($user_id, 'hw_tz', true));
            if ($tz_str !== '') {
                try {
                    return new DateTimeZone($tz_str);
                } catch (Exception $e) {
                    // Fall through to site timezone.
                }
            }
        }
        if (function_exists('wp_timezone')) {
            return wp_timezone();
        }
        return new DateTimeZone('UTC');
    }
}

if (!function_exists('hw_gam_user_day_key')) {
    /**
     * Local YYYY-MM-DD for $user_id with optional day offset (e.g. -1 for yesterday).
     * @param mixed $offset_days
     * @param mixed $user_id
     * @return mixed
     */
    function hw_gam_user_day_key($user_id, $offset_days = 0) {
        try {
            $tz = hw_gam_user_timezone($user_id);
            $dt = new DateTimeImmutable('now', $tz);
            if ((int) $offset_days !== 0) {
                $sign = (int) $offset_days > 0 ? '+' : '';
                $dt = $dt->modify($sign . (int) $offset_days . ' days');
            }
            return $dt->format('Y-m-d');
        } catch (Exception $e) {
            $ts = time() + ((int) $offset_days * 86400);
            return gmdate('Y-m-d', $ts);
        }
    }
}

if (!function_exists('hw_gam_set_user_timezone')) {
    /**
     * Set user's local timezone with 7-day lockout to prevent day-boundary gaming.
     *
     * @return array{ok:bool,tz:string,message:string}
     * @param mixed $tz_name
     * @param mixed $user_id
     */
    function hw_gam_set_user_timezone($user_id, $tz_name) {
        $user_id = absint($user_id);
        $tz_name = trim((string) $tz_name);
        if ($user_id <= 0 || $tz_name === '') {
            return ['ok' => false, 'tz' => '', 'message' => __('Invalid timezone.', 'default')];
        }
        try {
            $tz = new DateTimeZone($tz_name);
        } catch (Exception $e) {
            return ['ok' => false, 'tz' => '', 'message' => __('Unrecognized timezone.', 'default')];
        }
        $last_changed = (int) get_user_meta($user_id, 'hw_tz_changed_at', true);
        if ($last_changed > 0 && (time() - $last_changed) < HW_STREAK_TZ_LOCKOUT_SECONDS) {
            return ['ok' => false, 'tz' => (string) get_user_meta($user_id, 'hw_tz', true), 'message' => __('Timezone can only be changed once every 7 days.', 'default')];
        }
        update_user_meta($user_id, 'hw_tz', $tz->getName());
        update_user_meta($user_id, 'hw_tz_changed_at', time());
        return ['ok' => true, 'tz' => $tz->getName(), 'message' => ''];
    }
}

/* ============================================================
   STREAK STORAGE, READ-ONLY STATUS & TOUCH
============================================================ */

if (!function_exists('hw_streak_allowed_kinds')) {
    /** @return list<string> */
    function hw_streak_allowed_kinds() {
        return ['read', 'write', 'prompt'];
    }
}

if (!function_exists('hw_streak_read_row')) {
    /**
     * Read-only fetch of a user's streak row (with legacy read-meta fallback, zero writes).
     *
     * @return array{current:int,longest:int,real_days_since_grace:int,last_day:string,last_frozen_day:string,freezes:int,freezes_earned_total:int}
     * @param mixed $kind
     * @param mixed $user_id
     */
    function hw_streak_read_row($user_id, $kind) {
        $user_id = absint($user_id);
        $kind = sanitize_key((string) $kind);
        $empty = [
            'current' => 0,
            'longest' => 0,
            'real_days_since_grace' => 0,
            'last_day' => '',
            'last_frozen_day' => '',
            'freezes' => 0,
            'freezes_earned_total' => 0,
        ];
        if ($user_id <= 0 || !in_array($kind, hw_streak_allowed_kinds(), true)) {
            return $empty;
        }

        global $wpdb;
        $tbl = function_exists('hw_streaks_table') ? hw_streaks_table() : ($wpdb->prefix . 'hw_streaks');
        $has_tbl = isset($wpdb) && (function_exists('hw_table_exists')
            ? hw_table_exists($tbl)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl));
        if ($has_tbl) {
            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT current, longest, real_days_since_grace, last_day, last_frozen_day, freezes, freezes_earned_total
                 FROM %i WHERE user_id=%d AND kind=%s LIMIT 1',
                $tbl,
                $user_id,
                $kind
            ), ARRAY_A);
            if (is_array($row)) {
                return [
                    'current' => max(0, (int) $row['current']),
                    'longest' => max(0, (int) $row['longest']),
                    'real_days_since_grace' => max(0, (int) $row['real_days_since_grace']),
                    'last_day' => (string) $row['last_day'],
                    'last_frozen_day' => (string) $row['last_frozen_day'],
                    'freezes' => max(0, min(HW_STREAK_MAX_FREEZES, (int) $row['freezes'])),
                    'freezes_earned_total' => max(0, (int) $row['freezes_earned_total']),
                ];
            }
        }

        // Legacy fallback for 'read' streak before first v4 write (zero DB writes on read).
        if ($kind === 'read') {
            $cur = max(0, (int) get_user_meta($user_id, 'hw_reader_streak_days', true));
            $longest = max($cur, (int) get_user_meta($user_id, 'hw_reader_streak_longest', true));
            $last = (string) get_user_meta($user_id, 'hw_reader_streak_last_day', true);
            return [
                'current' => $cur,
                'longest' => $longest,
                'real_days_since_grace' => $cur % HW_STREAK_GRACE_INTERVAL,
                'last_day' => $last,
                'last_frozen_day' => '',
                'freezes' => 0,
                'freezes_earned_total' => 0,
            ];
        }

        return $empty;
    }
}

if (!function_exists('hw_streak_monthly_purchases_count')) {
    /**
     * Count freeze purchases in $month_key (YYYY-MM) shared across all currencies and kinds.
     * @param mixed $month_key
     * @param mixed $user_id
     * @return mixed
     */
    function hw_streak_monthly_purchases_count($user_id, $month_key = '') {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        $month = $month_key !== '' ? $month_key : substr(hw_gam_user_day_key($user_id), 0, 7);
        global $wpdb;
        $tbl = function_exists('hw_streak_freeze_purchases_table')
            ? hw_streak_freeze_purchases_table()
            : ($wpdb->prefix . 'hw_streak_freeze_purchases');
        $has_tbl = isset($wpdb) && (function_exists('hw_table_exists')
            ? hw_table_exists($tbl)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl));
        if (!$has_tbl) {
            return 0;
        }
        return max(0, (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE user_id=%d AND month_key=%s',
            $tbl,
            $user_id,
            $month
        )));
    }
}

if (!function_exists('hw_streak_get_status')) {
    /**
     * Read-only streak & freeze summary for Profile / Studio UI. Zero DB writes.
     *
     * @return array<string, mixed>
     * @param mixed $kind
     * @param mixed $user_id
     */
    function hw_streak_get_status($user_id, $kind = 'read') {
        $user_id = absint($user_id);
        $kind = sanitize_key((string) $kind);
        $row = hw_streak_read_row($user_id, $kind);

        $today = hw_gam_user_day_key($user_id, 0);
        $yesterday = hw_gam_user_day_key($user_id, -1);
        $two_days_ago = hw_gam_user_day_key($user_id, -2);

        $active_current = $row['current'];
        $bridge_ready = false;
        if ($row['last_day'] !== '' && $row['last_day'] !== $today && $row['last_day'] !== $yesterday) {
            if ($row['last_day'] === $two_days_ago && $row['freezes'] > 0 && $row['last_frozen_day'] !== $two_days_ago) {
                $bridge_ready = true;
            } else {
                $active_current = 0;
            }
        }

        $monthly_used = hw_streak_monthly_purchases_count($user_id);
        $wisps_price = hw_streak_freeze_price($monthly_used, 'wisps');
        $embers_price = hw_streak_freeze_price($monthly_used, 'embers');
        $can_buy = in_array($kind, ['read', 'write'], true)
            && $active_current >= HW_STREAK_BUY_MIN_DAYS
            && $row['freezes'] < HW_STREAK_MAX_FREEZES
            && $monthly_used < HW_STREAK_BUY_MONTHLY_CAP;

        return [
            'kind' => $kind,
            'current' => $active_current,
            'longest' => $row['longest'],
            'freezes' => $row['freezes'],
            'max_freezes' => HW_STREAK_MAX_FREEZES,
            'freezes_earned_total' => $row['freezes_earned_total'],
            'next_grace_in' => max(1, HW_STREAK_GRACE_INTERVAL - ($row['real_days_since_grace'] % HW_STREAK_GRACE_INTERVAL)),
            'bridge_ready' => $bridge_ready,
            'can_buy_freeze' => $can_buy,
            'monthly_purchases_used' => $monthly_used,
            'monthly_purchases_cap' => HW_STREAK_BUY_MONTHLY_CAP,
            'next_prices' => [
                'wisps' => $wisps_price,
                'embers' => $embers_price,
            ],
            'last_day' => $row['last_day'],
        ];
    }
}

if (!function_exists('hw_streak_touch')) {
    /**
     * Record a real qualifying activity day for $kind ('read' | 'write' | 'prompt').
     * Never call from login, Home, or Profile render.
     *
     * @return array{current:int,longest:int,freezes:int,changed:bool,freeze_consumed:bool,grace_earned:bool}
     * @param mixed $kind
     * @param mixed $user_id
     */
    function hw_streak_touch($user_id, $kind = 'read') {
        $user_id = absint($user_id);
        $kind = sanitize_key((string) $kind);
        if ($user_id <= 0 || !in_array($kind, hw_streak_allowed_kinds(), true)) {
            return ['current' => 0, 'longest' => 0, 'freezes' => 0, 'changed' => false, 'freeze_consumed' => false, 'grace_earned' => false];
        }

        $today = hw_gam_user_day_key($user_id, 0);
        $yesterday = hw_gam_user_day_key($user_id, -1);
        $two_days_ago = hw_gam_user_day_key($user_id, -2);

        $before = hw_streak_read_row($user_id, $kind);
        $res = hw_streak_compute_tick($before, $today, $yesterday, $two_days_ago);
        $next = $res['state'];

        global $wpdb;
        $tbl = function_exists('hw_streaks_table') ? hw_streaks_table() : ($wpdb->prefix . 'hw_streaks');
        $has_tbl = isset($wpdb) && (function_exists('hw_table_exists')
            ? hw_table_exists($tbl)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl));
        if ($has_tbl) {
            $wpdb->replace(
                $tbl,
                [
                    'user_id' => $user_id,
                    'kind' => $kind,
                    'current' => $next['current'],
                    'longest' => $next['longest'],
                    'real_days_since_grace' => $next['real_days_since_grace'],
                    'last_day' => $next['last_day'],
                    'last_frozen_day' => $next['last_frozen_day'],
                    'freezes' => $next['freezes'],
                    'freezes_earned_total' => $next['freezes_earned_total'],
                    'updated_at' => current_time('mysql'),
                ],
                ['%d', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%s']
            );
        }

        // Mirror 'read' streak into legacy user meta so Homepage strip & existing tests stay in sync.
        if ($kind === 'read') {
            update_user_meta($user_id, 'hw_reader_streak_days', $next['current']);
            update_user_meta($user_id, 'hw_reader_streak_longest', $next['longest']);
            update_user_meta($user_id, 'hw_reader_streak_last_day', $next['last_day']);

            $log = get_user_meta($user_id, 'hw_reader_streak_day_log', true);
            $log = is_array($log) ? $log : [];
            $log[] = $today;
            $log = array_values(array_unique(array_filter(array_map('strval', $log))));
            rsort($log);
            update_user_meta($user_id, 'hw_reader_streak_day_log', array_slice($log, 0, 60));
        }

        if ($res['changed']) {
            do_action('hw_streak_touched', $user_id, $kind, $next, $res);
        }

        return [
            'current' => $next['current'],
            'longest' => $next['longest'],
            'freezes' => $next['freezes'],
            'changed' => $res['changed'],
            'freeze_consumed' => $res['freeze_consumed'],
            'grace_earned' => $res['grace_earned'],
        ];
    }
}

/* ============================================================
   OPTIONAL STREAK FREEZE PURCHASE (ONLY PAID GAM TOUCHPOINT)
============================================================ */

if (!function_exists('hw_streak_buy_freeze')) {
    /**
     * Purchase 1 streak freeze for 'read' or 'write' using Wisps (100/200) or Embers (50/100).
     * Shared monthly cap of 2 across all currencies and kinds; opens at current >= 3; max 2 banked.
     *
     * @return array{ok:bool,message:string,status?:array<string,mixed>,spent?:int,currency?:string}
     * @param mixed $currency
     * @param mixed $kind
     * @param mixed $user_id
     */
    function hw_streak_buy_freeze($user_id, $kind, $currency) {
        $user_id = absint($user_id);
        $kind = sanitize_key((string) $kind);
        $currency = strtolower(sanitize_key((string) $currency));

        if ($user_id <= 0 || !in_array($kind, ['read', 'write'], true)) {
            return ['ok' => false, 'message' => __('Invalid streak kind.', 'default')];
        }
        if (!in_array($currency, ['wisps', 'embers'], true)) {
            return ['ok' => false, 'message' => __('Choose Wisps or Embers.', 'default')];
        }

        $status = hw_streak_get_status($user_id, $kind);
        if ((int) $status['current'] < HW_STREAK_BUY_MIN_DAYS) {
            return ['ok' => false, 'message' => __('Reach a 3-day streak before banking a freeze.', 'default'), 'status' => $status];
        }
        if ((int) $status['freezes'] >= HW_STREAK_MAX_FREEZES) {
            return ['ok' => false, 'message' => __('Freeze bank is already full (2 / 2).', 'default'), 'status' => $status];
        }

        $month_key = substr(hw_gam_user_day_key($user_id), 0, 7);
        $monthly_used = hw_streak_monthly_purchases_count($user_id, $month_key);
        $price = hw_streak_freeze_price($monthly_used, $currency);
        if ($price === null) {
            return ['ok' => false, 'message' => __('Monthly freeze purchase limit reached (2 / month).', 'default'), 'status' => $status];
        }

        $ref = sprintf('sfreeze_%d_%s_%s_%d_%s', $user_id, $kind, $month_key, $monthly_used + 1, substr(md5(uniqid('', true)), 0, 8));
        $meta = ['kind' => $kind, 'month_key' => $month_key, 'slot' => $monthly_used + 1];

        // Only allowed paid currency debit reason in gamification: 'streak_freeze_purchase'.
        if ($currency === 'wisps') {
            if (!function_exists('hw_wisps_spend')) {
                return ['ok' => false, 'message' => __('Wisps wallet unavailable.', 'default')];
            }
            $debit = hw_wisps_spend($user_id, $price, 'streak_freeze_purchase', $ref, $meta);
        } else {
            if (!function_exists('hw_embers_spend')) {
                return ['ok' => false, 'message' => __('Embers wallet unavailable.', 'default')];
            }
            $debit = hw_embers_spend($user_id, $price, 'streak_freeze_purchase', $ref, $meta);
        }

        if (empty($debit['ok'])) {
            return [
                'ok' => false,
                'message' => (string) ($debit['message'] ?? __('Insufficient balance.', 'default')),
                'status' => $status,
            ];
        }

        global $wpdb;
        $p_tbl = function_exists('hw_streak_freeze_purchases_table')
            ? hw_streak_freeze_purchases_table()
            : ($wpdb->prefix . 'hw_streak_freeze_purchases');
        $s_tbl = function_exists('hw_streaks_table')
            ? hw_streaks_table()
            : ($wpdb->prefix . 'hw_streaks');

        $row = hw_streak_read_row($user_id, $kind);
        $new_freezes = min(HW_STREAK_MAX_FREEZES, (int) $row['freezes'] + 1);

        $ins_purchase = $wpdb->insert(
            $p_tbl,
            [
                'user_id' => $user_id,
                'kind' => $kind,
                'month_key' => $month_key,
                'currency' => $currency,
                'amount' => $price,
                'ref_key' => $ref,
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%s', '%s', '%s', '%d', '%s', '%s']
        );

        $ins_streak = $ins_purchase !== false ? $wpdb->replace(
            $s_tbl,
            [
                'user_id' => $user_id,
                'kind' => $kind,
                'current' => $row['current'],
                'longest' => $row['longest'],
                'real_days_since_grace' => $row['real_days_since_grace'],
                'last_day' => $row['last_day'],
                'last_frozen_day' => $row['last_frozen_day'],
                'freezes' => $new_freezes,
                'freezes_earned_total' => $row['freezes_earned_total'],
                'updated_at' => current_time('mysql'),
            ],
            ['%d', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%s']
        ) : false;

        if ($ins_purchase === false || $ins_streak === false) {
            // Rollback currency debit on storage failure.
            if ($currency === 'wisps' && function_exists('hw_wisps_grant')) {
                hw_wisps_grant($user_id, $price, 'streak_freeze_rollback', $ref . '_rollback', $meta);
            } elseif ($currency === 'embers' && function_exists('hw_embers_grant')) {
                hw_embers_grant($user_id, $price, 'streak_freeze_rollback', $ref . '_rollback');
            }
            return ['ok' => false, 'message' => __('Could not bank freeze; balance refunded.', 'default')];
        }

        return [
            'ok' => true,
            'message' => __('Streak freeze banked.', 'default'),
            'spent' => $price,
            'currency' => $currency,
            'status' => hw_streak_get_status($user_id, $kind),
        ];
    }
}

/* ============================================================
   AJAX ENDPOINTS (REGISTERED IN HearthWriteAjaxRegistry.php)
============================================================ */

if (function_exists('add_action')) {
add_action('wp_ajax_hw_streak_buy_freeze', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_progression_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $uid = get_current_user_id();
    $kind = isset($_POST['kind']) ? sanitize_key(wp_unslash($_POST['kind'])) : 'read';
    $currency = isset($_POST['currency']) ? sanitize_key(wp_unslash($_POST['currency'])) : 'wisps';

    $result = hw_streak_buy_freeze($uid, $kind, $currency);
    if (empty($result['ok'])) {
        wp_send_json_error($result, 400);
    }
    $result['wisps_balance'] = function_exists('hw_wisps_balance') ? hw_wisps_balance($uid) : 0;
    $result['embers_balance'] = function_exists('hw_embers_balance') ? hw_embers_balance($uid) : 0;
    wp_send_json_success($result);
});

add_action('wp_ajax_hw_streak_set_timezone', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_progression_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $tz = isset($_POST['timezone']) ? sanitize_text_field(wp_unslash($_POST['timezone'])) : '';
    $res = hw_gam_set_user_timezone(get_current_user_id(), $tz);
    if (empty($res['ok'])) {
        wp_send_json_error($res, 400);
    }
    wp_send_json_success($res);
});
}

/* ============================================================
   STREAK-AT-RISK EVENING NUDGE CRON (3 HOURS BEFORE MIDNIGHT)
============================================================ */

if (!function_exists('hw_streak_is_evening_nudge_window')) {
    /**
     * Pure check: whether $local_now falls inside the user's evening nudge hour (default 21:00 = 3h before midnight).
     */
    function hw_streak_is_evening_nudge_window(DateTimeInterface $local_now, int $nudge_hour = 21): bool {
        return ((int) $local_now->format('G')) === max(0, min(23, $nudge_hour));
    }
}

if (!function_exists('hw_streak_run_evening_nudges')) {
    /**
     * Notify users with >= 5-day active streaks who have not ticked today when it is ~3h before midnight in their hw_tz.
     *
     * @return int Number of notifications dispatched.
     */
    function hw_streak_run_evening_nudges(): int {
        global $wpdb;
        if (!isset($wpdb) || !function_exists('hw_notifications_insert')) {
            return 0;
        }
        $tbl = function_exists('hw_streaks_table') ? hw_streaks_table() : ($wpdb->prefix . 'hw_streaks');
        $has_tbl = function_exists('hw_table_exists')
            ? hw_table_exists($tbl)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
        if (!$has_tbl) {
            return 0;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id, kind, current, last_day, freezes
             FROM %i
             WHERE current >= 5 AND kind IN ('read','write')
             ORDER BY current DESC
             LIMIT 300",
            $tbl
        ), ARRAY_A);
        if (!is_array($rows) || empty($rows)) {
            return 0;
        }

        $nudge_hour = (int) apply_filters('hw_streak_nudge_hour', 21);
        $sent = 0;
        foreach ($rows as $row) {
            $uid = absint($row['user_id'] ?? 0);
            $kind = sanitize_key((string) ($row['kind'] ?? 'read'));
            $current = (int) ($row['current'] ?? 0);
            $last_day = (string) ($row['last_day'] ?? '');
            $freezes = (int) ($row['freezes'] ?? 0);
            if ($uid <= 0 || $current < 5 || !in_array($kind, ['read', 'write'], true)) {
                continue;
            }
            if (function_exists('hw_progression_is_quiet_mode') && hw_progression_is_quiet_mode($uid)) {
                continue;
            }
            try {
                $tz = hw_gam_user_timezone($uid);
                $local_now = new DateTimeImmutable('now', $tz);
            } catch (Exception $e) {
                continue;
            }
            if (!hw_streak_is_evening_nudge_window($local_now, $nudge_hour)) {
                continue;
            }
            $today = $local_now->format('Y-m-d');
            $yesterday = $local_now->modify('-1 day')->format('Y-m-d');
            if ($last_day === $today || $last_day !== $yesterday) {
                continue;
            }
            $sent_key = 'hw_streak_nudge_sent_' . $kind;
            if ((string) get_user_meta($uid, $sent_key, true) === $today) {
                continue;
            }
            update_user_meta($uid, $sent_key, $today);
            $is_write = ($kind === 'write');
            $title = $is_write
                ? sprintf(__('Keep your %d-day writing streak alive tonight', 'default'), $current)
                : sprintf(__('Keep your %d-day reading streak alive tonight', 'default'), $current);
            $url = $is_write ? home_url('/studio/') : home_url('/library/');
            hw_notifications_insert('user_' . $uid, 'progression_badge', 0, 0, [
                'title' => $title,
                'url' => $url,
                'kind' => $kind,
                'streak_days' => $current,
                'freezes' => $freezes,
                'nudge' => 'streak_at_risk',
            ]);
            $sent++;
        }
        return $sent;
    }
}

if (function_exists('add_action')) {
    add_action('hw_streak_evening_nudge_cron', 'hw_streak_run_evening_nudges');
    add_action('init', static function () {
        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_event') && !wp_next_scheduled('hw_streak_evening_nudge_cron')) {
            wp_schedule_event(time() + 300, 'hourly', 'hw_streak_evening_nudge_cron');
        }
    }, 30);
}
