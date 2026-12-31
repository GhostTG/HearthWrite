<?php
/**
 * Story ad campaigns — author self-bids and community sponsor pools.
 *
 * Embers only. Paid placement never writes organic discovery scores.
 * 30% of each promo rotation stays organic (platform / internal cards).
 * Delivery, CPM math, tokens, viewability billing, targeting, pacing,
 * attribution, REST routes, and hourly expiry live in HearthWriteAdCampaignsDelivery.php.
 *
 * @package Kadence_Child
 * @see docs/monetization-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteAdCampaignsDelivery.php';

if (!function_exists('hw_ad_campaign_placements')) {
    /**
     * Tiered inventory with realistic CPM (Embers per 1,000 viewable impressions).
     * 1 Ember = 1,000 micro-Embers, so cpm_embers === cost_micro_per_imp.
     *
     * @return array<string,array<string,mixed>>
     */
    function hw_ad_campaign_placements() {
        $rows = [
            'in_feed_card' => [
                'label' => __('In-feed discovery card', 'default'),
                'help' => __('Native card in Explore and Collections, styled like a shelf story.', 'default'),
                'slot_key' => 'in_feed_card', 'tier' => 'silver', 'surfaces' => ['explore', 'collections'],
                'min_budget_7d' => 500, 'cpm_embers' => 220, 'cost_micro_per_imp' => 220, 'impression_cost' => 220,
            ],
            'genre_rail' => [
                'label' => __('Genre rail boost', 'default'),
                'help' => __('Targets Explore results matching your genre; falls back to in-feed.', 'default'),
                'slot_key' => 'genre_rail', 'tier' => 'silver', 'surfaces' => ['explore'],
                'min_budget_7d' => 500, 'cpm_embers' => 280, 'cost_micro_per_imp' => 280, 'impression_cost' => 280,
            ],
            'search_boost' => [
                'label' => __('Search boost', 'default'),
                'help' => __('Targets Explore search queries and matching story tags.', 'default'),
                'slot_key' => 'search_boost', 'tier' => 'bronze', 'surfaces' => ['explore'],
                'min_budget_7d' => 250, 'cpm_embers' => 150, 'cost_micro_per_imp' => 150, 'impression_cost' => 150,
            ],
            'homepage_featured' => [
                'label' => __('Homepage featured', 'default'),
                'help' => __('One sponsored slide in the homepage hero. Organic featured stays first.', 'default'),
                'slot_key' => 'homepage_featured', 'tier' => 'gold', 'surfaces' => ['home'],
                'min_budget_7d' => 1500, 'cpm_embers' => 500, 'cost_micro_per_imp' => 500, 'impression_cost' => 500,
            ],
        ];
        return (array) apply_filters('hw_ad_campaign_placements', $rows);
    }
}

if (!function_exists('hw_ad_campaign_duration_multiplier')) {
    function hw_ad_campaign_duration_multiplier($days) {
        $days = (int) $days;
        if ($days >= 30) { return 3.5; }
        if ($days >= 14) { return 1.8; }
        return 1.0;
    }
}

if (!function_exists('hw_ad_campaign_min_budget')) {
    function hw_ad_campaign_min_budget($placement, $days = 7) {
        $catalog = hw_ad_campaign_placements();
        $placement = sanitize_key($placement);
        if (!isset($catalog[$placement])) { return 0; }
        return max(1, (int) ceil(((int) ($catalog[$placement]['min_budget_7d'] ?? 0)) * hw_ad_campaign_duration_multiplier($days)));
    }
}

if (!function_exists('hw_ad_campaigns_seed_slots')) {
    function hw_ad_campaigns_seed_slots() {
        if (!function_exists('hw_marketplace_table') || get_option('hw_ad_slots_seeded_v1', '') === '1') { return; }
        global $wpdb;
        $tbl = hw_marketplace_table('hw_ad_slots');
        $exists_tbl = function_exists('hw_table_exists') ? hw_table_exists($tbl) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
        if (!$exists_tbl) { return; }
        $now = gmdate('Y-m-d H:i:s');
        foreach (hw_ad_campaign_placements() as $placement => $spec) {
            $key = sanitize_key((string) ($spec['slot_key'] ?? $placement));
            if ((int) $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE slot_key = %s LIMIT 1", $tbl, $key)) > 0) { continue; }
            $wpdb->insert($tbl, [
                'slot_key' => $key, 'placement' => $placement, 'tier' => sanitize_key((string) ($spec['tier'] ?? 'bronze')),
                'organic_reserve_bps' => 3000, 'status' => 'active', 'meta_json' => wp_json_encode(['surfaces' => $spec['surfaces'] ?? []]),
                'created_at' => $now, 'updated_at' => $now,
            ], ['%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s']);
        }
        update_option('hw_ad_slots_seeded_v1', '1', true);
    }
}

if (function_exists('add_action')) {
    add_action('init', static function () {
        if (function_exists('hw_marketplace_install_tables')) { hw_marketplace_install_tables(); }
        hw_ad_campaigns_seed_slots();
    }, 25);
}

if (!function_exists('hw_ad_campaign_slot_id')) {
    function hw_ad_campaign_slot_id($placement) {
        global $wpdb;
        if (!function_exists('hw_marketplace_table')) { return 0; }
        $placement = sanitize_key($placement);
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE slot_key = %s OR placement = %s LIMIT 1",
            hw_marketplace_table('hw_ad_slots'), $placement, $placement
        ));
    }
}

if (!function_exists('hw_ad_campaign_decode_meta')) {
    /** @param mixed $raw @return array<string,mixed> */
    function hw_ad_campaign_decode_meta($raw) {
        if (is_array($raw)) { return $raw; }
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('hw_ad_campaign_write_platform_fee')) {
    /** @param array<string,mixed> $meta */
    function hw_ad_campaign_write_platform_fee($amount, $key, array $meta = []) {
        $amount = (int) $amount;
        if ($amount <= 0 || !function_exists('hw_ledger_write')) { return; }
        hw_ledger_write([
            'account_type' => 'platform',
            'account_id' => function_exists('hw_monetization_platform_account_id') ? hw_monetization_platform_account_id() : 0,
            'entry_type' => 'platform_fee',
            'amount' => $amount,
            'currency' => defined('HW_EMBERS_CURRENCY') ? HW_EMBERS_CURRENCY : 'EMB',
            'key' => $key,
            'meta' => $meta,
        ]);
    }
}

if (!function_exists('hw_ad_campaign_user_can_promote_story')) {
    function hw_ad_campaign_user_can_promote_story($story_id, $user_id = 0) {
        $story_id = absint($story_id);
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        if ($story_id <= 0 || $user_id <= 0 || get_post_type($story_id) !== 'story' || get_post_status($story_id) !== 'publish') {
            return false;
        }
        return user_can($user_id, 'edit_post', $story_id) || (int) get_post_field('post_author', $story_id) === $user_id;
    }
}

if (!function_exists('hw_ad_campaign_story_is_boostable')) {
    function hw_ad_campaign_story_is_boostable($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || get_post_type($story_id) !== 'story' || get_post_status($story_id) !== 'publish') {
            return false;
        }
        return hw_ad_story_is_ad_eligible($story_id);
    }
}

if (!function_exists('hw_ad_normalize_slug_list')) {
    /** @param mixed $raw @return list<string> */
    function hw_ad_normalize_slug_list($raw, int $max = 8): array {
        $items = is_array($raw) ? $raw : (is_string($raw) ? explode(',', $raw) : []);
        $out = [];
        foreach ($items as $item) {
            $slug = sanitize_key((string) $item);
            if ($slug !== '' && !in_array($slug, $out, true)) {
                $out[] = $slug;
                if (count($out) >= $max) { break; }
            }
        }
        return $out;
    }
}

if (!function_exists('hw_ad_story_is_ad_eligible')) {
    /** Public story promos require discovery eligibility and strictly exclude Explicit stories. */
    function hw_ad_story_is_ad_eligible(int $story_id): bool {
        $story_id = absint($story_id);
        if ($story_id <= 0) { return false; }
        if (function_exists('get_post_type') && get_post_type($story_id) !== 'story') { return false; }
        if (function_exists('get_post_status') && get_post_status($story_id) !== 'publish') { return false; }
        $rating = function_exists('get_post_meta') ? sanitize_key((string) get_post_meta($story_id, 'hw_story_content_rating', true)) : '';
        if ($rating === 'explicit') { return false; }
        if (function_exists('hw_story_discovery_eligible_bool') && !hw_story_discovery_eligible_bool($story_id)) { return false; }
        return (bool) (function_exists('apply_filters') ? apply_filters('hw_ad_story_is_ad_eligible', true, $story_id) : true);
    }
}

if (!function_exists('hw_ad_story_allowed_for_viewer')) {
    function hw_ad_story_allowed_for_viewer(int $story_id, int $viewer_id = 0): bool {
        if (!hw_ad_story_is_ad_eligible($story_id)) { return false; }
        $viewer_id = $viewer_id > 0 ? absint($viewer_id) : (function_exists('get_current_user_id') ? absint(get_current_user_id()) : 0);
        if ($viewer_id > 0 && function_exists('get_post_field') && (int) get_post_field('post_author', $story_id) === $viewer_id) {
            return false;
        }
        if (function_exists('get_post_meta') && function_exists('hw_account_content_blocked_ratings')) {
            $rating = sanitize_key((string) get_post_meta($story_id, 'hw_story_content_rating', true));
            if ($rating !== '' && in_array($rating, (array) hw_account_content_blocked_ratings($viewer_id), true)) {
                return false;
            }
        }
        $reader_key = $viewer_id > 0 ? ('user_' . $viewer_id) : (function_exists('hw_peek_user_or_guest_key') ? (string) hw_peek_user_or_guest_key() : '');
        if ($reader_key !== '') {
            if (function_exists('hw_db_get_interaction') && hw_db_get_interaction($story_id, 'follow', $reader_key)) { return false; }
            if (function_exists('hw_reader_status_value') && hw_reader_status_value($story_id, $reader_key) === 'dropped') { return false; }
        }
        return true;
    }
}

if (!function_exists('hw_ad_campaign_create')) {
    /**
     * Author self-bid. Debits Embers up front; 70% funds delivery, 30% platform.
     *
     * @param array<string,mixed> $options Optional: hook, start_at, target_genres, target_tags, target_keywords.
     * @return array{ok:bool,message:string,campaign?:array<string,mixed>,balance?:int,code?:string,needed?:int,shortfall?:int}
     */
    function hw_ad_campaign_create($user_id, $story_id, $placement, $days, $budget, array $options = []) {
        $user_id = absint($user_id);
        $story_id = absint($story_id);
        $placement = sanitize_key($placement);
        $days = (int) $days;
        $budget = max(0, (int) $budget);
        $catalog = hw_ad_campaign_placements();

        if ($user_id <= 0 || $story_id <= 0 || !isset($catalog[$placement])) {
            return ['ok' => false, 'message' => __('Choose a published story and a placement.', 'default')];
        }
        if (!in_array($days, [7, 14, 30], true)) {
            return ['ok' => false, 'message' => __('Campaigns run 7, 14, or 30 days.', 'default')];
        }
        if (!hw_ad_campaign_user_can_promote_story($story_id, $user_id)) {
            return ['ok' => false, 'message' => __('You can only promote your published stories.', 'default')];
        }
        $rating = function_exists('get_post_meta') ? sanitize_key((string) get_post_meta($story_id, 'hw_story_content_rating', true)) : '';
        if ($rating === 'explicit') {
            return ['ok' => false, 'message' => __('Explicit stories cannot run public discovery promotions.', 'default')];
        }
        if (!hw_ad_story_is_ad_eligible($story_id)) {
            return ['ok' => false, 'message' => __('This story is not eligible for public promotions yet (add a cover, synopsis, content rating, and at least one published chapter).', 'default')];
        }
        $min = hw_ad_campaign_min_budget($placement, $days);
        if ($budget < $min) {
            return ['ok' => false, 'message' => sprintf(__('Minimum budget for this flight is %s Embers.', 'default'), number_format_i18n($min))];
        }
        if (!function_exists('hw_embers_spend') || !function_exists('hw_monetization_split_amount')) {
            return ['ok' => false, 'message' => __('Embers unavailable.', 'default')];
        }

        hw_ad_campaigns_ensure_v12_columns();
        $slot_id = hw_ad_campaign_slot_id($placement);
        if ($slot_id <= 0) { hw_ad_campaigns_seed_slots(); $slot_id = hw_ad_campaign_slot_id($placement); }
        if ($slot_id <= 0) { return ['ok' => false, 'message' => __('Ad inventory is not ready yet.', 'default')]; }

        $bps = function_exists('hw_monetization_fee_bps_ads') ? hw_monetization_fee_bps_ads() : 3000;
        $split = hw_monetization_split_amount($budget, $bps);
        $working = (int) $split['creator'];
        if ($working <= 0) { return ['ok' => false, 'message' => __('Budget too small after platform share.', 'default')]; }

        $nonce = function_exists('hw_ledger_key')
            ? hw_ledger_key(['ad', 'campaign', $user_id, $story_id, $placement, $budget, time()])
            : ('ad_campaign_' . $user_id . '_' . $story_id . '_' . wp_generate_password(8, false));

        $debit = hw_embers_spend($user_id, $budget, 'ad_campaign', $nonce . '_debit', [
            'stream' => 'ads', 'story_id' => $story_id, 'placement' => $placement, 'hard' => true,
        ]);
        if (empty($debit['ok'])) {
            $have = (int) ($debit['balance'] ?? 0);
            return [
                'ok' => false, 'code' => 'insufficient_embers', 'needed' => $budget, 'shortfall' => max(0, $budget - $have), 'balance' => $have,
                'message' => sprintf(__('You need %1$s Embers for this flight. You have %2$s. Buy Embers, then try again.', 'default'), number_format_i18n($budget), number_format_i18n($have)),
            ];
        }
        hw_ad_campaign_write_platform_fee((int) $split['platform'], $nonce . '_platform_fee', ['stream' => 'ads', 'story_id' => $story_id, 'hard' => true]);

        $now_ts = time();
        $start_ts = $now_ts;
        $raw_start = trim((string) ($options['start_at'] ?? ''));
        if ($raw_start !== '') {
            $parsed = strtotime($raw_start . (preg_match('/[Zz]|[+\-]\d{2}:?\d{2}$/', $raw_start) ? '' : ' UTC'));
            if ($parsed !== false && $parsed > $now_ts + 60) { $start_ts = min($parsed, $now_ts + (90 * DAY_IN_SECONDS)); }
        }
        $now_mysql = gmdate('Y-m-d H:i:s', $now_ts);
        $start_mysql = gmdate('Y-m-d H:i:s', $start_ts);
        $end_mysql = gmdate('Y-m-d H:i:s', $start_ts + ($days * DAY_IN_SECONDS));

        $hook_raw = trim(sanitize_text_field(wp_strip_all_tags((string) ($options['hook'] ?? ''))));
        $hook = function_exists('mb_substr') ? mb_substr($hook_raw, 0, 140) : substr($hook_raw, 0, 140);
        $kw_raw = trim(sanitize_text_field((string) ($options['target_keywords'] ?? '')));
        $target_keywords = function_exists('mb_substr') ? mb_substr($kw_raw, 0, 140) : substr($kw_raw, 0, 140);

        $base_cpm = (int) ($catalog[$placement]['cpm_embers'] ?? $catalog[$placement]['cost_micro_per_imp'] ?? 220);
        $eff_cpm = hw_ad_campaign_effective_cpm($base_cpm, $user_id);
        $working_micro = $working * HW_AD_MICRO_PER_EMBER;

        global $wpdb;
        $bids = hw_marketplace_table('hw_ad_bids');
        $meta = [
            'source' => 'author', 'placement' => $placement, 'tier' => $catalog[$placement]['tier'], 'days' => $days,
            'gross_embers' => $budget, 'remaining_embers' => $working, 'micro_initialized' => true, 'fee_bps' => $bps,
            'base_cpm_embers' => $base_cpm, 'cpm_embers' => $eff_cpm, 'cost_micro_per_imp' => $eff_cpm, 'impression_cost' => $eff_cpm,
            'hook' => $hook, 'target_genres' => hw_ad_normalize_slug_list($options['target_genres'] ?? [], 5),
            'target_tags' => hw_ad_normalize_slug_list($options['target_tags'] ?? [], 8), 'target_keywords' => $target_keywords,
            'impressions' => 0, 'clicks' => 0,
        ];
        $inserted = $wpdb->insert($bids, [
            'slot_id' => $slot_id, 'bidder_id' => $user_id, 'story_id' => $story_id, 'amount_embers' => $working,
            'remaining_micro_embers' => $working_micro, 'impressions' => 0, 'clicks' => 0, 'attributed_follows' => 0, 'attributed_reads' => 0,
            'status' => 'open', 'period_start' => $start_mysql, 'period_end' => $end_mysql, 'idempotency_key' => $nonce,
            'meta_json' => wp_json_encode($meta), 'created_at' => $now_mysql,
        ], ['%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s']);
        if (!$inserted) {
            if (function_exists('hw_embers_ledger_write')) {
                hw_embers_ledger_write($user_id, 'escrow_refund', $budget, $nonce . '_rollback', ['stream' => 'ads', 'hard' => true, 'reason' => 'campaign_insert_failed']);
            }
            return ['ok' => false, 'message' => __('Could not start the campaign.', 'default')];
        }

        $campaign = hw_ad_campaign_row_to_dto((array) $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $bids, (int) $wpdb->insert_id), ARRAY_A));
        return [
            'ok' => true,
            'message' => (($campaign['status'] ?? '') === 'scheduled') ? __('Campaign scheduled.', 'default') : __('Campaign is live.', 'default'),
            'campaign' => $campaign,
            'balance' => function_exists('hw_embers_balance') ? hw_embers_balance($user_id) : 0,
        ];
    }
}

if (!function_exists('hw_ad_campaign_topup')) {
    /**
     * Add Embers to an open, paused, or spent (still in-flight) author campaign.
     *
     * @return array{ok:bool,message:string,campaign?:array<string,mixed>,balance?:int,code?:string,needed?:int,shortfall?:int}
     */
    function hw_ad_campaign_topup(int $user_id, int $campaign_id, int $add_budget): array {
        global $wpdb;
        $user_id = absint($user_id);
        $campaign_id = absint($campaign_id);
        $add_budget = max(0, $add_budget);
        $min = max(25, (int) apply_filters('hw_ad_campaign_topup_min', 50));
        if ($user_id <= 0 || $campaign_id <= 0 || $add_budget < $min) {
            return ['ok' => false, 'message' => sprintf(__('Minimum top-up is %s Embers.', 'default'), number_format_i18n($min))];
        }
        if (!function_exists('hw_embers_spend') || !function_exists('hw_monetization_split_amount')) {
            return ['ok' => false, 'message' => __('Embers unavailable.', 'default')];
        }
        hw_ad_campaigns_ensure_v12_columns();
        $bids = hw_marketplace_table('hw_ad_bids');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d AND bidder_id = %d LIMIT 1", $bids, $campaign_id, $user_id), ARRAY_A);
        if (!is_array($row)) { return ['ok' => false, 'message' => __('Campaign not found.', 'default')]; }
        $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
        if (($meta['source'] ?? 'author') === 'community') {
            return ['ok' => false, 'message' => __('Community campaigns use the story boost pool.', 'default')];
        }
        $status = sanitize_key((string) ($row['status'] ?? ''));
        $end = (string) ($row['period_end'] ?? '');
        if (!in_array($status, ['open', 'paused', 'spent'], true) || ($end !== '' && strtotime($end . ' UTC') < time())) {
            return ['ok' => false, 'message' => __('This campaign can no longer be topped up.', 'default')];
        }

        $bps = function_exists('hw_monetization_fee_bps_ads') ? hw_monetization_fee_bps_ads() : 3000;
        $split = hw_monetization_split_amount($add_budget, $bps);
        $working = (int) $split['creator'];
        if ($working <= 0) { return ['ok' => false, 'message' => __('Top-up amount too small.', 'default')]; }

        $nonce = function_exists('hw_ledger_key')
            ? hw_ledger_key(['ad', 'topup', $campaign_id, $user_id, $add_budget, time()])
            : ('ad_topup_' . $campaign_id . '_' . wp_generate_password(8, false));
        $debit = hw_embers_spend($user_id, $add_budget, 'ad_campaign_topup', $nonce . '_debit', [
            'stream' => 'ads', 'campaign_id' => $campaign_id, 'story_id' => (int) ($row['story_id'] ?? 0), 'hard' => true,
        ]);
        if (empty($debit['ok'])) {
            $have = (int) ($debit['balance'] ?? 0);
            return [
                'ok' => false, 'code' => 'insufficient_embers', 'needed' => $add_budget, 'shortfall' => max(0, $add_budget - $have), 'balance' => $have,
                'message' => sprintf(__('You need %1$s Embers to top up. You have %2$s.', 'default'), number_format_i18n($add_budget), number_format_i18n($have)),
            ];
        }
        hw_ad_campaign_write_platform_fee((int) $split['platform'], $nonce . '_platform_fee', [
            'stream' => 'ads', 'campaign_id' => $campaign_id, 'story_id' => (int) ($row['story_id'] ?? 0), 'hard' => true,
        ]);

        $add_micro = $working * HW_AD_MICRO_PER_EMBER;
        if ((int) ($row['remaining_micro_embers'] ?? 0) === 0 && empty($meta['micro_initialized'])) {
            $seed = hw_ad_campaign_row_remaining_micro($row, $meta);
            if ($seed > 0) {
                $wpdb->query($wpdb->prepare(
                    "UPDATE %i SET remaining_micro_embers = %d WHERE id = %d AND remaining_micro_embers = 0",
                    $bids, $seed, $campaign_id
                ));
            }
        }
        $next_status = $status === 'spent' ? 'open' : $status;
        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET amount_embers = amount_embers + %d, remaining_micro_embers = remaining_micro_embers + %d, status = %s WHERE id = %d",
            $bids, $working, $add_micro, $next_status, $campaign_id
        ));

        $fresh = (array) $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $bids, $campaign_id), ARRAY_A);
        $meta['gross_embers'] = (int) ($meta['gross_embers'] ?? $row['amount_embers'] ?? 0) + $add_budget;
        $meta['remaining_embers'] = (int) floor(((int) ($fresh['remaining_micro_embers'] ?? 0)) / HW_AD_MICRO_PER_EMBER);
        $meta['micro_initialized'] = true;
        $wpdb->update($bids, ['meta_json' => wp_json_encode($meta)], ['id' => $campaign_id], ['%s'], ['%d']);
        $fresh['meta_json'] = wp_json_encode($meta);

        return [
            'ok' => true, 'message' => __('Campaign budget topped up.', 'default'),
            'campaign' => hw_ad_campaign_row_to_dto($fresh),
            'balance' => function_exists('hw_embers_balance') ? hw_embers_balance($user_id) : 0,
        ];
    }
}

if (!function_exists('hw_ad_campaign_row_to_dto')) {
    /** @param array<string,mixed> $row @return array<string,mixed> */
    function hw_ad_campaign_row_to_dto(array $row) {
        if ($row === []) { return []; }
        $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
        $story_id = (int) ($row['story_id'] ?? 0);
        $status = sanitize_key((string) ($row['status'] ?? ''));
        $start = (string) ($row['period_start'] ?? '');
        $end = (string) ($row['period_end'] ?? '');
        $cost_micro = hw_ad_campaign_row_cost_micro($row, $meta);
        $rem_micro = hw_ad_campaign_row_remaining_micro($row, $meta);
        $remaining = (int) floor($rem_micro / HW_AD_MICRO_PER_EMBER);
        $now_ts = time();
        if ($status === 'open' && $end !== '' && strtotime($end . ' UTC') < $now_ts) {
            $status = 'ended';
        } elseif ($status === 'open' && $rem_micro < $cost_micro) {
            $status = 'spent';
        } elseif ($status === 'open' && $start !== '' && strtotime($start . ' UTC') > $now_ts) {
            $status = 'scheduled';
        }
        $catalog = hw_ad_campaign_placements();
        $placement = sanitize_key((string) ($meta['placement'] ?? ''));
        $budget_embers = (int) ($row['amount_embers'] ?? 0);
        $gross_embers = (int) ($meta['gross_embers'] ?? $budget_embers);
        $impressions = hw_ad_campaign_row_impressions($row, $meta);
        $clicks = hw_ad_campaign_row_clicks($row, $meta);
        $spent_embers = max(0, $budget_embers - $remaining);
        return [
            'id' => (int) ($row['id'] ?? 0),
            'story_id' => $story_id,
            'story_title' => $story_id > 0 ? get_the_title($story_id) : '',
            'story_url' => $story_id > 0 ? get_permalink($story_id) : '',
            'placement' => $placement,
            'placement_label' => (string) ($catalog[$placement]['label'] ?? $placement),
            'tier' => (string) ($meta['tier'] ?? ''),
            'source' => (string) ($meta['source'] ?? 'author'),
            'status' => $status,
            'budget_embers' => $budget_embers,
            'gross_embers' => $gross_embers,
            'remaining_embers' => $remaining,
            'remaining_micro_embers' => $rem_micro,
            'spent_embers' => $spent_embers,
            'cpm_embers' => $cost_micro,
            'base_cpm_embers' => (int) ($meta['base_cpm_embers'] ?? $catalog[$placement]['cpm_embers'] ?? $cost_micro),
            'cost_micro_per_imp' => $cost_micro,
            'estimated_impressions' => hw_ad_campaign_estimated_impressions($budget_embers, $cost_micro),
            'impressions' => $impressions,
            'clicks' => $clicks,
            'ctr' => $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0,
            'cpc_embers' => $clicks > 0 ? round($spent_embers / $clicks, 2) : 0.0,
            'attributed_follows' => max(0, (int) ($row['attributed_follows'] ?? 0)),
            'attributed_reads' => max(0, (int) ($row['attributed_reads'] ?? 0)),
            'hook' => (string) ($meta['hook'] ?? ''),
            'target_genres' => hw_ad_normalize_slug_list($meta['target_genres'] ?? [], 5),
            'target_tags' => hw_ad_normalize_slug_list($meta['target_tags'] ?? [], 8),
            'target_keywords' => (string) ($meta['target_keywords'] ?? ''),
            'days' => (int) ($meta['days'] ?? 0),
            'period_start' => $start,
            'period_end' => $end,
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_ad_campaign_list_for_user')) {
    /** @return array<int,array<string,mixed>> */
    function hw_ad_campaign_list_for_user($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('hw_marketplace_table')) { return []; }
        $bids = hw_marketplace_table('hw_ad_bids');
        if (!(function_exists('hw_table_exists') ? hw_table_exists($bids) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $bids)) === $bids))) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE bidder_id = %d ORDER BY id DESC LIMIT 50", $bids, $user_id), ARRAY_A);
        $out = [];
        foreach ((array) $rows as $row) {
            $dto = hw_ad_campaign_row_to_dto((array) $row);
            if (($dto['source'] ?? '') !== 'community') { $out[] = $dto; }
        }
        return $out;
    }
}

if (!function_exists('hw_ad_campaign_set_status')) {
    /**
     * Pause, resume, or cancel. Cancel refunds 100% gross if 0 impressions; else unspent working Embers.
     *
     * @return array{ok:bool,message:string,campaign?:array<string,mixed>,balance?:int,refunded_embers?:int}
     */
    function hw_ad_campaign_set_status($user_id, $campaign_id, $action) {
        global $wpdb;
        $user_id = absint($user_id);
        $campaign_id = absint($campaign_id);
        $action = sanitize_key($action);
        if ($user_id <= 0 || $campaign_id <= 0 || !in_array($action, ['pause', 'resume', 'cancel'], true)) {
            return ['ok' => false, 'message' => __('Invalid campaign action.', 'default')];
        }
        hw_ad_campaigns_ensure_v12_columns();
        $bids = hw_marketplace_table('hw_ad_bids');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d AND bidder_id = %d LIMIT 1", $bids, $campaign_id, $user_id), ARRAY_A);
        if (!is_array($row)) { return ['ok' => false, 'message' => __('Campaign not found.', 'default')]; }
        $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
        if (($meta['source'] ?? 'author') === 'community') {
            return ['ok' => false, 'message' => __('Community campaigns cannot be paused here.', 'default')];
        }
        $status = sanitize_key((string) ($row['status'] ?? ''));
        $cost_micro = hw_ad_campaign_row_cost_micro($row, $meta);
        $rem_micro = hw_ad_campaign_row_remaining_micro($row, $meta);
        $impressions = hw_ad_campaign_row_impressions($row, $meta);
        $gross = max(0, (int) ($meta['gross_embers'] ?? $row['amount_embers'] ?? 0));

        if ($action === 'cancel') {
            if (!in_array($status, ['open', 'paused'], true)) {
                return ['ok' => false, 'message' => __('This campaign cannot be cancelled.', 'default')];
            }
            $refund = $impressions === 0 ? $gross : max(0, (int) floor($rem_micro / HW_AD_MICRO_PER_EMBER));
            $meta['remaining_embers'] = 0;
            $meta['micro_initialized'] = true;
            $meta['cancel_refund_embers'] = $refund;
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE %i SET status = 'cancelled', remaining_micro_embers = 0, meta_json = %s WHERE id = %d AND status IN ('open', 'paused')",
                $bids, wp_json_encode($meta), $campaign_id
            ));
            if ((int) $updated < 1) { return ['ok' => false, 'message' => __('This campaign was already updated.', 'default')]; }
            if ($refund > 0 && function_exists('hw_embers_ledger_write')) {
                $key = function_exists('hw_ledger_key') ? hw_ledger_key(['ad', 'refund', $campaign_id, $user_id]) : ('ad_refund_' . $campaign_id);
                hw_embers_ledger_write($user_id, 'escrow_refund', $refund, $key, [
                    'stream' => 'ads', 'hard' => true,
                    'reason' => $impressions === 0 ? 'campaign_cancel_full' : 'campaign_cancel',
                    'campaign_id' => $campaign_id,
                ]);
            }
            $fresh = (array) $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $bids, $campaign_id), ARRAY_A);
            return [
                'ok' => true,
                'message' => $impressions === 0
                    ? __('Campaign cancelled before delivery. 100% of your Embers were returned to your wallet.', 'default')
                    : __('Campaign cancelled. Unused Embers returned to your wallet.', 'default'),
                'refunded_embers' => $refund,
                'campaign' => hw_ad_campaign_row_to_dto($fresh),
                'balance' => function_exists('hw_embers_balance') ? hw_embers_balance($user_id) : 0,
            ];
        }

        if ($action === 'pause') {
            if ($status !== 'open') { return ['ok' => false, 'message' => __('Only live or scheduled campaigns can be paused.', 'default')]; }
            $next = 'paused';
        } else {
            if ($status !== 'paused') { return ['ok' => false, 'message' => __('Only paused campaigns can resume.', 'default')]; }
            $end = (string) ($row['period_end'] ?? '');
            if ($rem_micro < $cost_micro || ($end !== '' && strtotime($end . ' UTC') < time())) {
                return ['ok' => false, 'message' => __('This campaign has no remaining flight.', 'default')];
            }
            $next = 'open';
        }

        $wpdb->update($bids, ['status' => $next, 'meta_json' => wp_json_encode($meta)], ['id' => $campaign_id], ['%s', '%s'], ['%d']);
        $fresh = (array) $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $bids, $campaign_id), ARRAY_A);
        return [
            'ok' => true,
            'message' => $action === 'pause' ? __('Campaign paused.', 'default') : __('Campaign resumed.', 'default'),
            'campaign' => hw_ad_campaign_row_to_dto($fresh),
            'balance' => function_exists('hw_embers_balance') ? hw_embers_balance($user_id) : 0,
        ];
    }
}

if (!function_exists('hw_ad_campaign_community_pool')) {
    /** @return array<string,mixed> */
    function hw_ad_campaign_community_pool($story_id) {
        global $wpdb;
        $story_id = absint($story_id);
        $empty = ['story_id' => $story_id, 'budget_embers' => 0, 'spent_embers' => 0, 'remaining_embers' => 0, 'status' => 'empty', 'contributors' => 0];
        if ($story_id <= 0 || !function_exists('hw_marketplace_table')) { return $empty; }
        $pools = hw_marketplace_table('hw_ad_sponsor_pools');
        if (!(function_exists('hw_table_exists') ? hw_table_exists($pools) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pools)) === $pools))) {
            return $empty;
        }
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE pool_key = %s OR story_id = %d LIMIT 1", $pools, 'story_' . $story_id, $story_id), ARRAY_A);
        if (!is_array($row)) { return $empty; }
        $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
        $budget = (int) ($row['budget_embers'] ?? 0);
        $spent = (int) ($row['spent_embers'] ?? 0);
        return [
            'story_id' => $story_id, 'pool_id' => (int) ($row['id'] ?? 0), 'budget_embers' => $budget, 'spent_embers' => $spent,
            'remaining_embers' => max(0, $budget - $spent), 'status' => sanitize_key((string) ($row['status'] ?? 'active')),
            'contributors' => (int) ($meta['contributors'] ?? 0),
        ];
    }
}

if (!function_exists('hw_ad_campaign_contribute')) {
    /** @return array{ok:bool,message:string,pool?:array<string,mixed>,balance?:int,code?:string,needed?:int,shortfall?:int} */
    function hw_ad_campaign_contribute($from_user_id, $story_id, $amount) {
        global $wpdb;
        $from_user_id = absint($from_user_id);
        $story_id = absint($story_id);
        $amount = max(0, (int) $amount);
        $min = (int) apply_filters('hw_ad_campaign_contribute_min', 25);
        if ($from_user_id <= 0 || $story_id <= 0 || $amount < $min) {
            return ['ok' => false, 'message' => sprintf(__('Contribute at least %s Embers.', 'default'), number_format_i18n($min))];
        }
        if (!hw_ad_campaign_story_is_boostable($story_id)) {
            $rating = function_exists('get_post_meta') ? sanitize_key((string) get_post_meta($story_id, 'hw_story_content_rating', true)) : '';
            if ($rating === 'explicit') {
                return ['ok' => false, 'message' => __('Explicit stories cannot be boosted into public discovery feeds.', 'default')];
            }
            return ['ok' => false, 'message' => __('This story is not eligible for public discovery boosts yet.', 'default')];
        }
        if (!function_exists('hw_embers_spend') || !function_exists('hw_monetization_split_amount')) {
            return ['ok' => false, 'message' => __('Embers unavailable.', 'default')];
        }

        $bps = function_exists('hw_monetization_fee_bps_ads') ? hw_monetization_fee_bps_ads() : 3000;
        $split = hw_monetization_split_amount($amount, $bps);
        $working = (int) $split['creator'];
        $key = function_exists('hw_ledger_key')
            ? hw_ledger_key(['ad', 'community', $from_user_id, $story_id, $amount, time()])
            : ('ad_community_' . $from_user_id . '_' . $story_id . '_' . wp_generate_password(8, false));

        $debit = hw_embers_spend($from_user_id, $amount, 'ad_community', $key . '_debit', [
            'stream' => 'ads', 'story_id' => $story_id, 'hard' => true, 'source' => 'community',
        ]);
        if (empty($debit['ok'])) {
            $have = (int) ($debit['balance'] ?? 0);
            return [
                'ok' => false, 'code' => 'insufficient_embers', 'needed' => $amount, 'shortfall' => max(0, $amount - $have), 'balance' => $have,
                'message' => sprintf(__('You need %1$s Embers to contribute. You have %2$s.', 'default'), number_format_i18n($amount), number_format_i18n($have)),
            ];
        }
        hw_ad_campaign_write_platform_fee((int) $split['platform'], $key . '_platform_fee', ['stream' => 'ads', 'story_id' => $story_id, 'hard' => true]);

        $pools = hw_marketplace_table('hw_ad_sponsor_pools');
        $pool_key = 'story_' . $story_id;
        $now = gmdate('Y-m-d H:i:s');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE pool_key = %s LIMIT 1", $pools, $pool_key), ARRAY_A);
        $owner_id = (int) get_post_field('post_author', $story_id);
        if (!is_array($row)) {
            $wpdb->insert($pools, [
                'pool_key' => $pool_key, 'owner_id' => $owner_id, 'story_id' => $story_id, 'budget_embers' => $working, 'spent_embers' => 0,
                'status' => 'active', 'meta_json' => wp_json_encode(['contributors' => 1, 'story_id' => $story_id]), 'created_at' => $now, 'updated_at' => $now,
            ], ['%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s']);
        } else {
            $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
            $meta['contributors'] = (int) ($meta['contributors'] ?? 0) + 1;
            $wpdb->update($pools, [
                'budget_embers' => (int) $row['budget_embers'] + $working, 'status' => 'active', 'story_id' => $story_id,
                'meta_json' => wp_json_encode($meta), 'updated_at' => $now,
            ], ['id' => (int) $row['id']], ['%d', '%s', '%d', '%s', '%s'], ['%d']);
        }
        hw_ad_campaign_ensure_community_bid($story_id, $working);

        return [
            'ok' => true,
            'message' => __('Thank you — this story’s hearth just burned a little brighter.', 'default'),
            'pool' => hw_ad_campaign_community_pool($story_id),
            'balance' => function_exists('hw_embers_balance') ? hw_embers_balance($from_user_id) : 0,
        ];
    }
}

if (!function_exists('hw_ad_campaign_ensure_community_bid')) {
    function hw_ad_campaign_ensure_community_bid($story_id, $add_working) {
        global $wpdb;
        $story_id = absint($story_id);
        $add_working = max(0, (int) $add_working);
        if ($story_id <= 0 || $add_working <= 0) { return; }
        $slot_id = hw_ad_campaign_slot_id('in_feed_card');
        if ($slot_id <= 0) { hw_ad_campaigns_seed_slots(); $slot_id = hw_ad_campaign_slot_id('in_feed_card'); }
        hw_ad_campaigns_ensure_v12_columns();
        $bids = hw_marketplace_table('hw_ad_bids');
        $owner_id = (int) get_post_field('post_author', $story_id);
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE story_id = %d AND status IN ('open','paused') AND meta_json LIKE %s ORDER BY id DESC LIMIT 1",
            $bids, $story_id, '%"source":"community"%'
        ), ARRAY_A);
        $now = gmdate('Y-m-d H:i:s');
        $end = gmdate('Y-m-d H:i:s', time() + (14 * DAY_IN_SECONDS));
        $spec = hw_ad_campaign_placements()['in_feed_card'];
        $cpm = (int) ($spec['cpm_embers'] ?? 220);
        $add_micro = $add_working * HW_AD_MICRO_PER_EMBER;
        if (is_array($row)) {
            $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
            $new_micro = hw_ad_campaign_row_remaining_micro($row, $meta) + $add_micro;
            $meta['remaining_embers'] = (int) floor($new_micro / HW_AD_MICRO_PER_EMBER);
            $meta['gross_embers'] = (int) ($meta['gross_embers'] ?? 0) + $add_working;
            $meta['micro_initialized'] = true;
            $meta['cpm_embers'] = $cpm;
            $meta['cost_micro_per_imp'] = $cpm;
            $wpdb->update($bids, [
                'amount_embers' => (int) $row['amount_embers'] + $add_working, 'remaining_micro_embers' => $new_micro,
                'status' => 'open', 'period_end' => $end, 'meta_json' => wp_json_encode($meta),
            ], ['id' => (int) $row['id']], ['%d', '%d', '%s', '%s', '%s'], ['%d']);
            return;
        }
        $idem = function_exists('hw_ledger_key') ? hw_ledger_key(['ad', 'community_bid', $story_id, time()]) : ('ad_community_bid_' . $story_id . '_' . wp_generate_password(6, false));
        $wpdb->insert($bids, [
            'slot_id' => $slot_id, 'bidder_id' => $owner_id, 'story_id' => $story_id, 'amount_embers' => $add_working,
            'remaining_micro_embers' => $add_micro, 'impressions' => 0, 'clicks' => 0, 'attributed_follows' => 0, 'attributed_reads' => 0,
            'status' => 'open', 'period_start' => $now, 'period_end' => $end, 'idempotency_key' => $idem,
            'meta_json' => wp_json_encode([
                'source' => 'community', 'placement' => 'in_feed_card', 'tier' => $spec['tier'] ?? 'silver',
                'remaining_embers' => $add_working, 'gross_embers' => $add_working, 'micro_initialized' => true,
                'cpm_embers' => $cpm, 'cost_micro_per_imp' => $cpm, 'impression_cost' => $cpm, 'impressions' => 0, 'clicks' => 0,
            ]),
            'created_at' => $now,
        ], ['%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s']);
    }
}

if (!function_exists('hw_ad_campaign_active_for_surface')) {
    /**
     * Select active, eligible, frequency-capped, targeted campaigns using even daily pacing
     * and weighted random rotation. Never bills impressions.
     *
     * @param array<string,mixed> $context Optional: genre, tags, search.
     * @return array<int,array<string,mixed>>
     */
    function hw_ad_campaign_active_for_surface($surface, $limit = 2, array $context = []) {
        global $wpdb;
        $surface = sanitize_key($surface);
        $limit = max(1, min(4, (int) $limit));
        $viewer_id = function_exists('get_current_user_id') ? absint(get_current_user_id()) : 0;
        if ($viewer_id > 0 && function_exists('hw_user_has_reader_premium') && hw_user_has_reader_premium($viewer_id)) {
            return [];
        }
        if (!function_exists('hw_marketplace_table') || !is_object($wpdb)) { return []; }
        hw_ad_campaigns_ensure_v12_columns();
        $bids = hw_marketplace_table('hw_ad_bids');
        if (!(function_exists('hw_table_exists') ? hw_table_exists($bids) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $bids)) === $bids))) {
            return [];
        }
        $now = gmdate('Y-m-d H:i:s');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE status = 'open' AND (period_start IS NULL OR period_start <= %s) AND (period_end IS NULL OR period_end >= %s)
             ORDER BY remaining_micro_embers DESC, amount_embers DESC, id DESC LIMIT 40",
            $bids, $now, $now
        ), ARRAY_A);
        if (!is_array($rows) || $rows === []) { return []; }

        $bid_ids = array_map(static fn($r) => (int) ($r['id'] ?? 0), $rows);
        $viewer_key = hw_ad_viewer_key($viewer_id);
        $viewer_counts = hw_ad_impressions_today_map($bid_ids, $viewer_key);
        $today_totals = hw_ad_impressions_today_map($bid_ids);
        $freq_cap = max(1, (int) apply_filters('hw_ad_daily_freq_cap', HW_AD_DAILY_FREQ_CAP));
        $placements = hw_ad_campaign_placements();

        $candidates = [];
        foreach ($rows as $row) {
            $dto = hw_ad_campaign_row_to_dto((array) $row);
            $bid_id = (int) ($dto['id'] ?? 0);
            $story_id = (int) ($dto['story_id'] ?? 0);
            if (($dto['status'] ?? '') !== 'open' || (int) $dto['remaining_micro_embers'] < (int) $dto['cost_micro_per_imp']) { continue; }
            $spec = $placements[(string) $dto['placement']] ?? null;
            $surfaces = is_array($spec) ? (array) ($spec['surfaces'] ?? []) : [];
            if ($surfaces && !in_array($surface, $surfaces, true)) { continue; }
            if (!hw_ad_story_allowed_for_viewer($story_id, $viewer_id)) { continue; }
            if (($viewer_counts[$bid_id] ?? 0) >= $freq_cap) { continue; }
            $relevance = hw_ad_campaign_relevance_score($dto, $context);
            if ($relevance <= 0.0) { continue; }
            $pacing = hw_ad_campaign_daily_pacing_weight($dto, (int) ($today_totals[$bid_id] ?? 0));
            $candidates[] = array_merge($dto, ['_row' => $row, '_weight' => $pacing['weight'] * $relevance, '_throttled' => $pacing['throttled']]);
        }
        return $candidates === [] ? [] : hw_ad_campaign_weighted_pick($candidates, $limit);
    }
}

if (!function_exists('hw_ad_campaign_promo_dto')) {
    /** @param array<string,mixed> $campaign @return array<string,mixed> */
    function hw_ad_campaign_promo_dto(array $campaign, $surface = 'explore', $viewer_key = '') {
        $story_id = (int) ($campaign['story_id'] ?? 0);
        $bid_id = (int) ($campaign['id'] ?? 0);
        $slot_id = (int) ($campaign['_row']['slot_id'] ?? 0);
        $surface = sanitize_key((string) $surface);
        $vk = $viewer_key !== '' ? (string) $viewer_key : hw_ad_viewer_key();
        $title = (string) ($campaign['story_title'] ?? get_the_title($story_id));
        $url = (string) ($campaign['story_url'] ?? get_permalink($story_id));
        $cover = get_the_post_thumbnail_url($story_id, 'medium_large');
        $hook = trim((string) ($campaign['hook'] ?? ''));
        $excerpt = $hook !== '' ? $hook : wp_trim_words(wp_strip_all_tags((string) get_post_field('post_excerpt', $story_id)), 22);
        if ($excerpt === '') { $excerpt = wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $story_id)), 22); }
        $label = (($campaign['source'] ?? '') === 'community') ? __('Community boosted', 'default') : __('Promoted story', 'default');

        $tok = ['bid_id' => $bid_id, 'slot_id' => $slot_id, 'story_id' => $story_id, 'surface' => $surface, 'viewer_key' => $vk];
        $imp_token = hw_ad_sign_token(array_merge($tok, ['kind' => 'imp']));
        $click_token = hw_ad_sign_token(array_merge($tok, ['kind' => 'click']));
        return [
            'id' => 'ad-campaign-' . $bid_id, 'title' => $title, 'url' => $url,
            'click_url' => function_exists('add_query_arg')
                ? add_query_arg('hw_promo_bid', (string) $bid_id, add_query_arg('hw_ad_click', $click_token, $url))
                : $url,
            'cover' => $cover ? (string) $cover : '', 'excerpt' => $excerpt, 'hook' => $hook,
            'variant' => 'story', 'cta_label' => __('Read now', 'default'), 'sponsor_label' => $label,
            'campaign_id' => $bid_id, 'story_id' => $story_id, 'surface' => $surface,
            'imp_token' => $imp_token, 'click_token' => $click_token,
        ];
    }
}

if (!function_exists('hw_ad_campaigns_mix_promos')) {
    /**
     * Keep at least 30% of promo slots organic. Never bills impressions server-side.
     *
     * @param array<int,array<string,mixed>> $promos
     * @param array<string,mixed>            $context
     * @return array<int,array<string,mixed>>
     */
    function hw_ad_campaigns_mix_promos($promos, $surface = 'explore', array $context = []) {
        $promos = is_array($promos) ? $promos : [];
        $surface = sanitize_key((string) $surface);
        $organic_count = count($promos);
        $paid_cap = max(1, min(2, $organic_count <= 0 ? 1 : (int) floor(($organic_count + 1) * 0.7)));
        $paid = hw_ad_campaign_active_for_surface($surface, $paid_cap, $context);
        if ($paid === []) { return $promos; }
        $vk = hw_ad_viewer_key();
        $injected = [];
        foreach ($paid as $campaign) { $injected[] = hw_ad_campaign_promo_dto($campaign, $surface, $vk); }
        return array_merge($injected, $promos);
    }
}

if (function_exists('add_filter')) {
    add_filter('hw_discovery_grid_promos', 'hw_ad_campaigns_mix_promos', 25, 3);
}

if (!function_exists('hw_ad_campaigns_mix_home_hero')) {
    /**
     * Inject sponsored hero slide carrying signed viewability/click tokens (no server billing).
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    function hw_ad_campaigns_mix_home_hero($payload) {
        if (!is_array($payload) || empty($payload['hero_slides']) || !is_array($payload['hero_slides'])) { return $payload; }
        $paid = hw_ad_campaign_active_for_surface('home', 1);
        if ($paid === []) { return $payload; }
        $campaign = $paid[0];
        $story_id = (int) $campaign['story_id'];
        $card = function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($story_id) : null;
        if (!is_array($card) || empty($card['id'])) { return $payload; }
        $tok = [
            'bid_id' => (int) ($campaign['id'] ?? 0), 'slot_id' => (int) ($campaign['_row']['slot_id'] ?? 0),
            'story_id' => $story_id, 'surface' => 'home', 'viewer_key' => hw_ad_viewer_key(),
        ];
        $slide = [
            'story' => $card, 'label' => __('Sponsored', 'default'),
            'status' => (string) get_post_meta($story_id, 'story_status', true),
            'chapter_count' => function_exists('hw_home_get_story_chapter_count') ? hw_home_get_story_chapter_count($story_id) : 0,
            'read_now_url' => (string) ($card['chapter_url'] ?? $card['url'] ?? get_permalink($story_id)),
            'campaign_id' => (int) ($campaign['id'] ?? 0), 'surface' => 'home', 'hook' => (string) ($campaign['hook'] ?? ''),
            'imp_token' => hw_ad_sign_token(array_merge($tok, ['kind' => 'imp'])),
            'click_token' => hw_ad_sign_token(array_merge($tok, ['kind' => 'click'])),
        ];
        $slides = array_values($payload['hero_slides']);
        array_splice($slides, min(1, count($slides)), 0, [$slide]);
        $payload['hero_slides'] = array_slice($slides, 0, 5);
        return $payload;
    }
}

if (!function_exists('hw_ad_campaign_ajax_guard')) {
    function hw_ad_campaign_ajax_guard() {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) { wp_send_json_error(['message' => __('Login required.', 'default')], 401); }
    }
}

if (function_exists('add_action')) {
    add_action('wp_ajax_hw_ad_campaign_create', static function () {
        hw_ad_campaign_ajax_guard();
        $user_id = get_current_user_id();
        $options = [
            'hook' => isset($_POST['hook']) ? sanitize_text_field(wp_unslash((string) $_POST['hook'])) : '',
            'start_at' => isset($_POST['start_at']) ? sanitize_text_field(wp_unslash((string) $_POST['start_at'])) : '',
            'target_genres' => isset($_POST['target_genres'])
                ? (is_array($_POST['target_genres']) ? array_map('sanitize_key', wp_unslash($_POST['target_genres'])) : sanitize_text_field(wp_unslash((string) $_POST['target_genres'])))
                : [],
            'target_tags' => isset($_POST['target_tags'])
                ? (is_array($_POST['target_tags']) ? array_map('sanitize_key', wp_unslash($_POST['target_tags'])) : sanitize_text_field(wp_unslash((string) $_POST['target_tags'])))
                : [],
            'target_keywords' => isset($_POST['target_keywords']) ? sanitize_text_field(wp_unslash((string) $_POST['target_keywords'])) : '',
        ];
        $result = hw_ad_campaign_create(
            $user_id,
            isset($_POST['story_id']) ? absint($_POST['story_id']) : 0,
            isset($_POST['placement']) ? sanitize_key(wp_unslash((string) $_POST['placement'])) : '',
            isset($_POST['days']) ? absint($_POST['days']) : 7,
            isset($_POST['budget']) ? absint($_POST['budget']) : 0,
            $options
        );
        if (empty($result['ok'])) { wp_send_json_error($result, 400); }
        $result['campaigns'] = hw_ad_campaign_list_for_user($user_id);
        wp_send_json_success($result);
    });

    add_action('wp_ajax_hw_ad_campaign_update', static function () {
        hw_ad_campaign_ajax_guard();
        $user_id = get_current_user_id();
        $result = hw_ad_campaign_set_status(
            $user_id,
            isset($_POST['campaign_id']) ? absint($_POST['campaign_id']) : 0,
            isset($_POST['campaign_action']) ? sanitize_key(wp_unslash((string) $_POST['campaign_action'])) : ''
        );
        if (empty($result['ok'])) { wp_send_json_error($result, 400); }
        $result['campaigns'] = hw_ad_campaign_list_for_user($user_id);
        wp_send_json_success($result);
    });

    add_action('wp_ajax_hw_ad_campaign_topup', static function () {
        hw_ad_campaign_ajax_guard();
        $user_id = get_current_user_id();
        $cid = isset($_POST['campaign_id']) ? absint($_POST['campaign_id']) : 0;
        $amt = isset($_POST['amount'])
            ? absint($_POST['amount'])
            : (isset($_POST['budget']) ? absint($_POST['budget']) : (isset($_POST['add_budget']) ? absint($_POST['add_budget']) : 0));
        $result = hw_ad_campaign_topup($user_id, $cid, $amt);
        if (empty($result['ok'])) { wp_send_json_error($result, 400); }
        $result['campaigns'] = hw_ad_campaign_list_for_user($user_id);
        wp_send_json_success($result);
    });

    add_action('wp_ajax_hw_ad_campaign_contribute', static function () {
        hw_ad_campaign_ajax_guard();
        $result = hw_ad_campaign_contribute(
            get_current_user_id(),
            isset($_POST['story_id']) ? absint($_POST['story_id']) : 0,
            isset($_POST['amount']) ? absint($_POST['amount']) : 0
        );
        if (empty($result['ok'])) { wp_send_json_error($result, 400); }
        wp_send_json_success($result);
    });
}

if (!function_exists('hw_ad_campaign_boost_panel_html')) {
    function hw_ad_campaign_boost_panel_html($story_id) {
        $story_id = absint($story_id);
        if (!hw_ad_campaign_story_is_boostable($story_id)) { return ''; }
        $pool = hw_ad_campaign_community_pool($story_id);
        $logged_in = is_user_logged_in();
        $user_id = $logged_in ? get_current_user_id() : 0;
        $balance = ($logged_in && function_exists('hw_embers_balance')) ? (int) hw_embers_balance($user_id) : 0;
        $wallet = home_url('/wallet/#buy');
        $min = (int) apply_filters('hw_ad_campaign_contribute_min', 25);
        $presets = [25, 50, 100, 250, 500];
        $default_amt = max($min, 50);
        ob_start();
        ?>
        <div class="hw-review-modal hw-story-boost hw-story-ember-modal" data-hw-boost-modal data-hw-story-boost data-story-id="<?php echo esc_attr((string) $story_id); ?>" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>" aria-hidden="true">
            <div class="hw-review-modal-backdrop" data-hw-action="close-boost-modal"></div>
            <div class="hw-review-modal-panel hw-story-ember-modal__panel" role="dialog" aria-modal="true" aria-labelledby="hw-story-boost-title">
                <div class="hw-review-modal-head hw-story-ember-modal__head">
                    <div class="hw-story-ember-modal__title-wrap">
                        <h2 id="hw-story-boost-title"><?php esc_html_e('Boost', 'default'); ?></h2>
                        <?php if ($logged_in) : ?>
                            <span class="hw-story-ember-modal__bal" data-hw-boost-balance><?php echo esc_html(sprintf(__('%s Embers', 'default'), number_format_i18n($balance))); ?></span>
                        <?php endif; ?>
                    </div>
                    <button type="button" data-hw-action="close-boost-modal" aria-label="<?php esc_attr_e('Close', 'default'); ?>"><?php echo function_exists('hw_story_hero_safe_icon') ? hw_story_hero_safe_icon('close') : '×'; ?></button>
                </div>
                <div class="hw-story-boost__panel hw-story-ember-modal__body">
                    <p class="hw-story-boost__lead hw-story-ember-modal__lead"><?php esc_html_e("Contribute Embers to boost this story's visibility! Paid placement never buys organic rankings or Community Trust.", 'default'); ?></p>
                    <div class="hw-story-ember-modal__tray" data-hw-story-boost-pool>
                        <div class="hw-story-ember-modal__stat"><span><?php esc_html_e('Hearth pool', 'default'); ?></span><strong data-hw-boost-pool-left><?php echo esc_html(sprintf(__('%s Embers left', 'default'), number_format_i18n((int) $pool['remaining_embers']))); ?></strong></div>
                        <div class="hw-story-ember-modal__stat"><span><?php esc_html_e('Supporters', 'default'); ?></span><strong data-hw-boost-pool-supporters><?php echo esc_html(number_format_i18n((int) $pool['contributors'])); ?></strong></div>
                    </div>
                    <?php if ($logged_in) : ?>
                        <form class="hw-story-boost__form hw-story-ember-modal__form" data-hw-story-boost-form>
                            <div class="hw-story-ember-modal__presets" role="group" aria-label="<?php esc_attr_e('Quick Ember amounts', 'default'); ?>">
                                <?php foreach ($presets as $preset) : if ($preset < $min) { continue; } ?>
                                    <button type="button" class="hw-story-ember-modal__preset<?php echo $preset === $default_amt ? ' is-selected' : ''; ?>" data-hw-ember-preset="<?php echo esc_attr((string) $preset); ?>"><?php echo esc_html(number_format_i18n($preset)); ?></button>
                                <?php endforeach; ?>
                            </div>
                            <label class="hw-story-ember-modal__field">
                                <span class="hw-story-ember-modal__field-top"><span><?php esc_html_e('Embers', 'default'); ?></span><em class="hw-story-ember-modal__usd" data-hw-ember-usd><?php echo esc_html(sprintf('≈ $%s', number_format($default_amt / 100, 2))); ?></em></span>
                                <span class="hw-story-ember-modal__input-wrap">
                                    <input type="number" name="amount" min="<?php echo esc_attr((string) $min); ?>" step="25" value="<?php echo esc_attr((string) $default_amt); ?>" required />
                                    <span class="hw-story-ember-modal__unit" aria-hidden="true"><?php esc_html_e('EMB', 'default'); ?></span>
                                </span>
                            </label>
                            <div class="hw-story-ember-modal__actions">
                                <button type="submit" class="hw-story-boost__submit hw-story-ember-modal__submit"><?php esc_html_e('Boost story', 'default'); ?></button>
                                <a class="hw-story-ember-modal__wallet" href="<?php echo esc_url($wallet); ?>"><?php esc_html_e('Buy Embers', 'default'); ?></a>
                            </div>
                            <p class="hw-story-boost__msg hw-story-ember-modal__msg" data-hw-story-boost-msg hidden></p>
                        </form>
                    <?php else : ?>
                        <div class="hw-story-ember-modal__actions">
                            <a class="hw-story-ember-modal__submit" href="<?php echo esc_url(wp_login_url(get_permalink($story_id))); ?>"><?php esc_html_e('Log in to boost', 'default'); ?></a>
                            <a class="hw-story-ember-modal__wallet" href="<?php echo esc_url($wallet); ?>"><?php esc_html_e('Buy Embers', 'default'); ?></a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (function_exists('add_action')) {
    add_action('wp_enqueue_scripts', static function () {
        if (!is_singular('story')) { return; }
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $css = $dir . 'CSS/HearthWriteStoryBoost.css';
        $js = $dir . 'JS/HearthWriteStoryBoost.js';
        if (is_readable($css)) { wp_enqueue_style('kchw-hw-story-boost', $uri . 'CSS/HearthWriteStoryBoost.css', [], (string) filemtime($css)); }
        if (is_readable($js)) { wp_enqueue_script('kchw-hw-story-boost', $uri . 'JS/HearthWriteStoryBoost.js', [], (string) filemtime($js), true); }
    }, 40);
}
