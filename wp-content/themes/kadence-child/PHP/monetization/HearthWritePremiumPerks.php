<?php
/**
 * Wave 3A — Premium 13/13 Perk Enforcement (Reader Premium & Author Premium).
 *
 * - Reader Premium: 1 free Streak Freeze/month (2-bank cap), quarterly subscriber cosmetic
 *   grant hook, unlimited custom shelves (vs 5 free), offline bulk-chapter saving entitlement,
 *   and extended reading stats panel.
 * - Author Premium: 10% Studio Ad Marketplace bid discount (30% organic reserve preserved),
 *   Pro typeset EPUB/PDF/DOCX export with embedded Atlas maps, deep retention drop-off gate
 *   (core Pulse stays free), and W2D's 1 Author-Tied Cosmetic slot.
 *
 * Auto-grant cron stays behind site option 'hw_premium_auto_grants_enabled' (default '0').
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_FREE_CUSTOM_LIST_CAP')) {
    define('HW_FREE_CUSTOM_LIST_CAP', 5);
}

if (!function_exists('hw_premium_auto_grants_enabled')) {
    function hw_premium_auto_grants_enabled(): bool {
        return function_exists('get_option') && (string) get_option('hw_premium_auto_grants_enabled', '0') === '1';
    }
}

if (!function_exists('hw_premium_custom_shelf_cap')) {
    /**
     * Free users may create up to 5 custom shelves; Reader/Author Premium get unlimited (0).
     */
    function hw_premium_custom_shelf_cap(int $user_id = 0): int {
        $uid = $user_id > 0 ? $user_id : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
        if ($uid > 0 && function_exists('hw_user_has_reader_premium') && hw_user_has_reader_premium($uid)) {
            return 0;
        }
        return HW_FREE_CUSTOM_LIST_CAP;
    }
}

if (!function_exists('hw_user_can_offline_bulk_save')) {
    function hw_user_can_offline_bulk_save(int $user_id = 0): bool {
        $uid = $user_id > 0 ? $user_id : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
        return $uid > 0 && function_exists('hw_user_has_reader_premium') && hw_user_has_reader_premium($uid);
    }
}

if (!function_exists('hw_user_can_extended_reading_stats')) {
    function hw_user_can_extended_reading_stats(int $user_id = 0): bool {
        $uid = $user_id > 0 ? $user_id : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
        return $uid > 0 && function_exists('hw_user_has_reader_premium') && hw_user_has_reader_premium($uid);
    }
}

if (!function_exists('hw_user_can_pro_export')) {
    function hw_user_can_pro_export(int $user_id = 0): bool {
        $uid = $user_id > 0 ? $user_id : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
        return $uid > 0 && function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($uid);
    }
}

if (!function_exists('hw_user_can_deep_retention')) {
    /**
     * Deep audience drop-off & retention tab requires Author Premium; core Pulse remains free.
     */
    function hw_user_can_deep_retention(int $user_id = 0): bool {
        $uid = $user_id > 0 ? $user_id : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
        return $uid > 0 && function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($uid);
    }
}

if (!function_exists('hw_ad_campaign_effective_impression_cost')) {
    /**
     * Author Premium receives 10% off Studio Ad Marketplace impression costs
     * while preserving the 30% organic reserve on every placement.
     */
    function hw_ad_campaign_effective_impression_cost(int $base_cost, int $user_id): int {
        $base = max(1, $base_cost);
        if ($user_id > 0 && function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($user_id)) {
            return max(1, (int) round($base * 0.90));
        }
        return $base;
    }
}

if (!function_exists('hw_premium_apply_monthly_freeze_to_state')) {
    /**
     * Pure helper: grant +1 monthly Streak Freeze respecting the 2-bank cap (HW_STREAK_MAX_FREEZES)
     * and idempotency per YYYY-MM.
     *
     * @param array<string,mixed> $state
     * @return array{granted:bool,reason:string,state:array<string,mixed>}
     */
    function hw_premium_apply_monthly_freeze_to_state(array $state, string $last_granted_ym, string $current_ym, int $max_freezes = 2): array {
        $ym = preg_match('/^[0-9]{4}-[0-9]{2}$/', $current_ym) ? $current_ym : gmdate('Y-m');
        if ($last_granted_ym === $ym) {
            return ['granted' => false, 'reason' => 'already_granted', 'state' => $state];
        }
        $cur = max(0, (int) ($state['freezes'] ?? 0));
        if ($cur >= $max_freezes) {
            return ['granted' => false, 'reason' => 'bank_full', 'state' => $state];
        }
        $state['freezes'] = min($max_freezes, $cur + 1);
        $state['freezes_earned_total'] = max(0, (int) ($state['freezes_earned_total'] ?? 0)) + 1;
        return ['granted' => true, 'reason' => 'granted', 'state' => $state];
    }
}

if (!function_exists('hw_premium_grant_monthly_streak_freeze')) {
    /**
     * Grant 1 monthly Streak Freeze to an active Reader/Author Premium user (respects 2-bank cap).
     *
     * @return array{granted:bool,reason:string,freezes?:int}
     */
    function hw_premium_grant_monthly_streak_freeze(int $user_id, string $ym = ''): array {
        if ($user_id <= 0 || !function_exists('hw_user_has_reader_premium') || !hw_user_has_reader_premium($user_id)) {
            return ['granted' => false, 'reason' => 'not_premium'];
        }
        $current_ym = $ym !== '' ? $ym : gmdate('Y-m');
        $last_ym = (string) get_user_meta($user_id, 'hw_premium_freeze_granted_ym', true);
        $meta_key = 'hw_streak_reading';
        $raw = get_user_meta($user_id, $meta_key, true);
        $state = is_array($raw) ? $raw : ['current' => 0, 'longest' => 0, 'freezes' => 0, 'freezes_earned_total' => 0];
        $cap = defined('HW_STREAK_MAX_FREEZES') ? (int) HW_STREAK_MAX_FREEZES : 2;
        $res = hw_premium_apply_monthly_freeze_to_state($state, $last_ym, $current_ym, $cap);
        if (!empty($res['granted'])) {
            update_user_meta($user_id, $meta_key, $res['state']);
            update_user_meta($user_id, 'hw_premium_freeze_granted_ym', $current_ym);
        }
        return [
            'granted' => !empty($res['granted']),
            'reason' => (string) $res['reason'],
            'freezes' => (int) ($res['state']['freezes'] ?? 0),
        ];
    }
}

if (!function_exists('hw_premium_current_quarter_key')) {
    function hw_premium_current_quarter_key(?int $ts = null): string {
        $t = $ts !== null ? $ts : time();
        $y = gmdate('Y', $t);
        $q = (int) ceil(((int) gmdate('n', $t)) / 3);
        return $y . '-Q' . $q;
    }
}

if (!function_exists('hw_premium_grant_quarterly_cosmetic')) {
    /**
     * Quarterly subscriber-exclusive cosmetic grant hook (idempotent per YYYY-Q#).
     *
     * @return array{granted:bool,reason:string,quarter:string,item_id?:int}
     */
    function hw_premium_grant_quarterly_cosmetic(int $user_id, string $quarter = ''): array {
        $q = $quarter !== '' ? $quarter : hw_premium_current_quarter_key();
        if ($user_id <= 0 || !function_exists('hw_user_has_reader_premium') || !hw_user_has_reader_premium($user_id)) {
            return ['granted' => false, 'reason' => 'not_premium', 'quarter' => $q];
        }
        $last_q = (string) get_user_meta($user_id, 'hw_premium_cosmetic_granted_q', true);
        if ($last_q === $q) {
            return ['granted' => false, 'reason' => 'already_granted', 'quarter' => $q];
        }
        $item_id = (int) apply_filters('hw_premium_quarterly_cosmetic_item_id', 0, $q, $user_id);
        if ($item_id > 0 && function_exists('hw_cosmetics_grant_item')) {
            hw_cosmetics_grant_item($user_id, $item_id, 'premium_quarterly:' . $q);
        }
        update_user_meta($user_id, 'hw_premium_cosmetic_granted_q', $q);
        do_action('hw_premium_quarterly_cosmetic_granted', $user_id, $q, $item_id);
        return ['granted' => true, 'reason' => 'granted', 'quarter' => $q, 'item_id' => $item_id];
    }
}

if (!function_exists('hw_premium_extended_reading_stats')) {
    /**
     * Compute extended reading stats for Reader Premium members.
     *
     * @return array<string,mixed>
     */
    function hw_premium_extended_reading_stats(int $user_id): array {
        if ($user_id <= 0 || !hw_user_can_extended_reading_stats($user_id)) {
            return ['entitled' => false];
        }
        $streak = get_user_meta($user_id, 'hw_streak_reading', true);
        $streak = is_array($streak) ? $streak : [];
        $lists = function_exists('hw_get_user_custom_lists') ? hw_get_user_custom_lists() : [];
        return [
            'entitled' => true,
            'current_streak' => (int) ($streak['current'] ?? 0),
            'longest_streak' => (int) ($streak['longest'] ?? 0),
            'freezes_banked' => (int) ($streak['freezes'] ?? 0),
            'custom_shelves_count' => is_array($lists) ? count($lists) : 0,
            'custom_shelves_cap' => 0,
            'offline_bulk_save' => true,
        ];
    }
}

if (function_exists('add_action')) {
    add_action('hw_premium_monthly_perks_cron', static function () {
        if (!hw_premium_auto_grants_enabled()) {
            return;
        }
        global $wpdb;
        if (!is_object($wpdb) || !function_exists('hw_table_name')) {
            return;
        }
        $subs = hw_table_name('hw_subscriptions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $subs)) !== $subs) {
            return;
        }
        $uids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT user_id FROM %i WHERE status IN ('active','trialing') LIMIT 500",
            $subs
        ));
        if (!is_array($uids)) {
            return;
        }
        foreach ($uids as $uid) {
            hw_premium_grant_monthly_streak_freeze((int) $uid);
            hw_premium_grant_quarterly_cosmetic((int) $uid);
        }
    });
}
