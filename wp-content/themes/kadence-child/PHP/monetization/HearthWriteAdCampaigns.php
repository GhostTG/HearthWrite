<?php
/**
 * Story ad campaigns — author self-bids and community sponsor pools.
 *
 * Embers only. Paid placement never writes organic discovery scores.
 * 30% of each promo rotation stays organic (platform / internal cards).
 *
 * @package Kadence_Child
 * @see docs/monetization-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_campaign_placements')) {
    /**
     * Tiered v1 inventory. Amounts are Embers for a 7-day flight.
     *
     * @return array<string,array<string,mixed>>
     */
    function hw_ad_campaign_placements() {
        $rows = [
            'in_feed_card' => [
                'label' => __('In-feed discovery card', 'default'),
                'help' => __('Native card in Explore and Collections, styled like a shelf story.', 'default'),
                'slot_key' => 'in_feed_card',
                'tier' => 'silver',
                'surfaces' => ['explore', 'collections'],
                'min_budget_7d' => 500,
                'impression_cost' => 12,
            ],
            'genre_rail' => [
                'label' => __('Genre rail boost', 'default'),
                'help' => __('Prefers Explore results when a genre filter is on; otherwise in-feed.', 'default'),
                'slot_key' => 'genre_rail',
                'tier' => 'silver',
                'surfaces' => ['explore'],
                'min_budget_7d' => 500,
                'impression_cost' => 12,
            ],
            'search_boost' => [
                'label' => __('Search boost', 'default'),
                'help' => __('Raises the story in Explore search/filter results as a sponsored card.', 'default'),
                'slot_key' => 'search_boost',
                'tier' => 'bronze',
                'surfaces' => ['explore'],
                'min_budget_7d' => 250,
                'impression_cost' => 5,
            ],
            'homepage_featured' => [
                'label' => __('Homepage featured', 'default'),
                'help' => __('One sponsored slide in the homepage hero. Organic featured stays first.', 'default'),
                'slot_key' => 'homepage_featured',
                'tier' => 'gold',
                'surfaces' => ['home'],
                'min_budget_7d' => 1500,
                'impression_cost' => 25,
            ],
        ];
        return (array) apply_filters('hw_ad_campaign_placements', $rows);
    }
}

if (!function_exists('hw_ad_campaign_duration_multiplier')) {
    /**
     * @param int $days
     */
    function hw_ad_campaign_duration_multiplier($days) {
        $days = (int) $days;
        if ($days >= 30) {
            return 3.5;
        }
        if ($days >= 14) {
            return 1.8;
        }
        return 1.0;
    }
}

if (!function_exists('hw_ad_campaign_min_budget')) {
    /**
     * @param string $placement
     * @param int    $days
     */
    function hw_ad_campaign_min_budget($placement, $days = 7) {
        $catalog = hw_ad_campaign_placements();
        $placement = sanitize_key($placement);
        if (!isset($catalog[$placement])) {
            return 0;
        }
        $base = (int) ($catalog[$placement]['min_budget_7d'] ?? 0);
        return max(1, (int) ceil($base * hw_ad_campaign_duration_multiplier($days)));
    }
}

if (!function_exists('hw_ad_campaigns_seed_slots')) {
    function hw_ad_campaigns_seed_slots() {
        if (!function_exists('hw_marketplace_table') || get_option('hw_ad_slots_seeded_v1', '') === '1') return;
        global $wpdb;
        $tbl = hw_marketplace_table('hw_ad_slots');
        $exists_tbl = function_exists('hw_table_exists') ? hw_table_exists($tbl) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
        if (!$exists_tbl) return;
        $now = current_time('mysql');
        foreach (hw_ad_campaign_placements() as $placement => $spec) {
            $key = sanitize_key((string) ($spec['slot_key'] ?? $placement));
            $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE slot_key = %s LIMIT 1", $tbl, $key));
            if ($exists > 0) continue;
            $wpdb->insert($tbl, [
                'slot_key' => $key, 'placement' => $placement, 'tier' => sanitize_key((string) ($spec['tier'] ?? 'bronze')),
                'organic_reserve_bps' => 3000, 'status' => 'active', 'meta_json' => wp_json_encode(['surfaces' => $spec['surfaces'] ?? []]),
                'created_at' => $now, 'updated_at' => $now,
            ], ['%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s']);
        }
        update_option('hw_ad_slots_seeded_v1', '1', true);
    }
}

add_action('init', static function () {
    if (function_exists('hw_marketplace_install_tables')) {
        hw_marketplace_install_tables();
    }
    hw_ad_campaigns_seed_slots();
}, 25);

if (!function_exists('hw_ad_campaign_slot_id')) {
    /**
     * @param string $placement
     */
    function hw_ad_campaign_slot_id($placement) {
        global $wpdb;
        if (!function_exists('hw_marketplace_table')) {
            return 0;
        }
        $tbl = hw_marketplace_table('hw_ad_slots');
        $placement = sanitize_key($placement);
        $id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE slot_key = %s OR placement = %s LIMIT 1",
            $tbl,
            $placement,
            $placement
        ));
        return $id;
    }
}

if (!function_exists('hw_ad_campaign_decode_meta')) {
    /**
     * @param mixed $raw
     * @return array<string,mixed>
     */
    function hw_ad_campaign_decode_meta($raw) {
        if (is_array($raw)) {
            return $raw;
        }
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('hw_ad_campaign_write_platform_fee')) {
    /**
     * @param int                  $amount
     * @param string               $key
     * @param array<string,mixed>  $meta
     */
    function hw_ad_campaign_write_platform_fee($amount, $key, array $meta = []) {
        $amount = (int) $amount;
        if ($amount <= 0 || !function_exists('hw_ledger_write')) {
            return;
        }
        hw_ledger_write([
            'account_type' => 'platform',
            'account_id' => function_exists('hw_monetization_platform_account_id')
                ? hw_monetization_platform_account_id()
                : 0,
            'entry_type' => 'platform_fee',
            'amount' => $amount,
            'currency' => defined('HW_EMBERS_CURRENCY') ? HW_EMBERS_CURRENCY : 'EMB',
            'key' => $key,
            'meta' => $meta,
        ]);
    }
}

if (!function_exists('hw_ad_campaign_user_can_promote_story')) {
    /**
     * @param int $story_id
     * @param int $user_id
     */
    function hw_ad_campaign_user_can_promote_story($story_id, $user_id = 0) {
        $story_id = absint($story_id);
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        if ($story_id <= 0 || $user_id <= 0 || get_post_type($story_id) !== 'story') {
            return false;
        }
        if (get_post_status($story_id) !== 'publish') {
            return false;
        }
        if (user_can($user_id, 'edit_post', $story_id)) {
            return true;
        }
        return (int) get_post_field('post_author', $story_id) === $user_id;
    }
}

if (!function_exists('hw_ad_campaign_story_is_boostable')) {
    /**
     * Published stories anyone may contribute to.
     *
     * @param int $story_id
     */
    function hw_ad_campaign_story_is_boostable($story_id) {
        $story_id = absint($story_id);
        return $story_id > 0
            && get_post_type($story_id) === 'story'
            && get_post_status($story_id) === 'publish';
    }
}

if (!function_exists('hw_ad_campaign_create')) {
    /**
     * Author self-bid. Debits Embers up front; 70% funds delivery, 30% platform.
     *
     * @param int                  $user_id
     * @param int                  $story_id
     * @param string               $placement
     * @param int                  $days
     * @param int                  $budget
     * @return array{ok:bool,message:string,campaign?:array<string,mixed>,balance?:int}
     */
    function hw_ad_campaign_create($user_id, $story_id, $placement, $days, $budget) {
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
        $min = hw_ad_campaign_min_budget($placement, $days);
        if ($budget < $min) {
            return [
                'ok' => false,
                'message' => sprintf(
                    /* translators: %s: Ember amount */
                    __('Minimum budget for this flight is %s Embers.', 'default'),
                    number_format_i18n($min)
                ),
            ];
        }
        if (!function_exists('hw_embers_spend') || !function_exists('hw_monetization_split_amount')) {
            return ['ok' => false, 'message' => __('Embers unavailable.', 'default')];
        }

        $slot_id = hw_ad_campaign_slot_id($placement);
        if ($slot_id <= 0) {
            hw_ad_campaigns_seed_slots();
            $slot_id = hw_ad_campaign_slot_id($placement);
        }
        if ($slot_id <= 0) {
            return ['ok' => false, 'message' => __('Ad inventory is not ready yet.', 'default')];
        }

        $bps = function_exists('hw_monetization_fee_bps_ads') ? hw_monetization_fee_bps_ads() : 3000;
        $split = hw_monetization_split_amount($budget, $bps);
        $working = (int) $split['creator'];
        if ($working <= 0) {
            return ['ok' => false, 'message' => __('Budget too small after platform share.', 'default')];
        }

        $nonce = function_exists('hw_ledger_key')
            ? hw_ledger_key(['ad', 'campaign', $user_id, $story_id, $placement, $budget, time()])
            : ('ad_campaign_' . $user_id . '_' . $story_id . '_' . wp_generate_password(8, false));

        $debit = hw_embers_spend($user_id, $budget, 'ad_campaign', $nonce . '_debit', [
            'stream' => 'ads',
            'story_id' => $story_id,
            'placement' => $placement,
            'hard' => true,
        ]);
        if (empty($debit['ok'])) {
            $have = (int) ($debit['balance'] ?? 0);
            return [
                'ok' => false,
                'message' => sprintf(
                    /* translators: 1: required Embers, 2: current balance */
                    __('You need %1$s Embers for this flight. You have %2$s. Buy Embers, then try again.', 'default'),
                    number_format_i18n($budget),
                    number_format_i18n($have)
                ),
                'balance' => $have,
            ];
        }

        hw_ad_campaign_write_platform_fee((int) $split['platform'], $nonce . '_platform_fee', [
            'stream' => 'ads',
            'story_id' => $story_id,
            'hard' => true,
        ]);

        global $wpdb;
        $bids = hw_marketplace_table('hw_ad_bids');
        $now = current_time('mysql');
        $end = gmdate('Y-m-d H:i:s', time() + ($days * DAY_IN_SECONDS));
        $meta = [
            'source' => 'author',
            'placement' => $placement,
            'tier' => $catalog[$placement]['tier'],
            'days' => $days,
            'gross_embers' => $budget,
            'remaining_embers' => $working,
            'fee_bps' => $bps,
            'impression_cost' => function_exists('hw_ad_campaign_effective_impression_cost') ? hw_ad_campaign_effective_impression_cost((int) ($catalog[$placement]['impression_cost'] ?? 10), $user_id) : (int) ($catalog[$placement]['impression_cost'] ?? 10),
        ];
        $inserted = $wpdb->insert(
            $bids,
            [
                'slot_id' => $slot_id,
                'bidder_id' => $user_id,
                'story_id' => $story_id,
                'amount_embers' => $working,
                'status' => 'open',
                'period_start' => $now,
                'period_end' => $end,
                'idempotency_key' => $nonce,
                'meta_json' => wp_json_encode($meta),
                'created_at' => $now,
            ],
            ['%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s']
        );
        if (!$inserted) {
            if (function_exists('hw_embers_ledger_write')) {
                hw_embers_ledger_write($user_id, 'escrow_refund', $budget, $nonce . '_rollback', [
                    'stream' => 'ads',
                    'hard' => true,
                    'reason' => 'campaign_insert_failed',
                ]);
            }
            return ['ok' => false, 'message' => __('Could not start the campaign.', 'default')];
        }

        $campaign = hw_ad_campaign_row_to_dto((array) $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM %i WHERE id = %d", $bids, (int) $wpdb->insert_id),
            ARRAY_A
        ));

        return [
            'ok' => true,
            'message' => __('Campaign is live.', 'default'),
            'campaign' => $campaign,
            'balance' => function_exists('hw_embers_balance') ? hw_embers_balance($user_id) : 0,
        ];
    }
}

if (!function_exists('hw_ad_campaign_row_to_dto')) {
    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    function hw_ad_campaign_row_to_dto(array $row) {
        if ($row === []) {
            return [];
        }
        $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
        $story_id = (int) ($row['story_id'] ?? 0);
        $status = sanitize_key((string) ($row['status'] ?? ''));
        $end = (string) ($row['period_end'] ?? '');
        $remaining = (int) ($meta['remaining_embers'] ?? $row['amount_embers'] ?? 0);
        if ($status === 'open' && $end !== '' && strtotime($end) < time()) {
            $status = 'ended';
        }
        if ($status === 'open' && $remaining <= 0) {
            $status = 'spent';
        }
        $catalog = hw_ad_campaign_placements();
        $placement = sanitize_key((string) ($meta['placement'] ?? ''));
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
            'budget_embers' => (int) ($row['amount_embers'] ?? 0),
            'gross_embers' => (int) ($meta['gross_embers'] ?? $row['amount_embers'] ?? 0),
            'remaining_embers' => $remaining,
            'impressions' => (int) ($meta['impressions'] ?? 0),
            'clicks' => (int) ($meta['clicks'] ?? 0),
            'days' => (int) ($meta['days'] ?? 0),
            'period_start' => (string) ($row['period_start'] ?? ''),
            'period_end' => $end,
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_ad_campaign_list_for_user')) {
    /**
     * @param int $user_id
     * @return array<int,array<string,mixed>>
     */
    function hw_ad_campaign_list_for_user($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('hw_marketplace_table')) {
            return [];
        }
        $bids = hw_marketplace_table('hw_ad_bids');
        if (!(function_exists('hw_table_exists') ? hw_table_exists($bids) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $bids)) === $bids))) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE bidder_id = %d ORDER BY id DESC LIMIT 50",
            $bids,
            $user_id
        ), ARRAY_A);
        $out = [];
        foreach ((array) $rows as $row) {
            $dto = hw_ad_campaign_row_to_dto((array) $row);
            if (($dto['source'] ?? '') === 'community') {
                continue;
            }
            $out[] = $dto;
        }
        return $out;
    }
}

if (!function_exists('hw_ad_campaign_set_status')) {
    /**
     * Pause, resume, or cancel. Cancel refunds remaining working budget.
     *
     * @param int    $user_id
     * @param int    $campaign_id
     * @param string $action pause|resume|cancel
     * @return array{ok:bool,message:string,campaign?:array<string,mixed>,balance?:int}
     */
    function hw_ad_campaign_set_status($user_id, $campaign_id, $action) {
        global $wpdb;
        $user_id = absint($user_id);
        $campaign_id = absint($campaign_id);
        $action = sanitize_key($action);
        if ($user_id <= 0 || $campaign_id <= 0 || !in_array($action, ['pause', 'resume', 'cancel'], true)) {
            return ['ok' => false, 'message' => __('Invalid campaign action.', 'default')];
        }
        $bids = hw_marketplace_table('hw_ad_bids');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE id = %d AND bidder_id = %d LIMIT 1",
            $bids,
            $campaign_id,
            $user_id
        ), ARRAY_A);
        if (!is_array($row)) {
            return ['ok' => false, 'message' => __('Campaign not found.', 'default')];
        }
        $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
        if (($meta['source'] ?? 'author') === 'community') {
            return ['ok' => false, 'message' => __('Community campaigns cannot be paused here.', 'default')];
        }
        $status = sanitize_key((string) ($row['status'] ?? ''));
        $remaining = (int) ($meta['remaining_embers'] ?? $row['amount_embers'] ?? 0);
        $next = $status;
        if ($action === 'pause') {
            if ($status !== 'open') {
                return ['ok' => false, 'message' => __('Only live campaigns can be paused.', 'default')];
            }
            $next = 'paused';
        } elseif ($action === 'resume') {
            if ($status !== 'paused') {
                return ['ok' => false, 'message' => __('Only paused campaigns can resume.', 'default')];
            }
            $end = (string) ($row['period_end'] ?? '');
            if ($remaining <= 0 || ($end !== '' && strtotime($end) < time())) {
                return ['ok' => false, 'message' => __('This campaign has no remaining flight.', 'default')];
            }
            $next = 'open';
        } else {
            if (!in_array($status, ['open', 'paused'], true)) {
                return ['ok' => false, 'message' => __('This campaign cannot be cancelled.', 'default')];
            }
            $next = 'cancelled';
            if ($remaining > 0 && function_exists('hw_embers_ledger_write')) {
                $key = function_exists('hw_ledger_key')
                    ? hw_ledger_key(['ad', 'refund', $campaign_id, $user_id])
                    : ('ad_refund_' . $campaign_id);
                hw_embers_ledger_write($user_id, 'escrow_refund', $remaining, $key, [
                    'stream' => 'ads',
                    'hard' => true,
                    'reason' => 'campaign_cancel',
                    'campaign_id' => $campaign_id,
                ]);
                $meta['remaining_embers'] = 0;
            }
        }

        $wpdb->update(
            $bids,
            [
                'status' => $next,
                'meta_json' => wp_json_encode($meta),
            ],
            ['id' => $campaign_id],
            ['%s', '%s'],
            ['%d']
        );
        $fresh = (array) $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $bids, $campaign_id), ARRAY_A);
        return [
            'ok' => true,
            'message' => $action === 'cancel'
                ? __('Campaign cancelled. Unused Embers returned to your wallet.', 'default')
                : ($action === 'pause' ? __('Campaign paused.', 'default') : __('Campaign resumed.', 'default')),
            'campaign' => hw_ad_campaign_row_to_dto($fresh),
            'balance' => function_exists('hw_embers_balance') ? hw_embers_balance($user_id) : 0,
        ];
    }
}

if (!function_exists('hw_ad_campaign_community_pool')) {
    /**
     * @param int $story_id
     * @return array<string,mixed>
     */
    function hw_ad_campaign_community_pool($story_id) {
        global $wpdb;
        $story_id = absint($story_id);
        $empty = [
            'story_id' => $story_id,
            'budget_embers' => 0,
            'spent_embers' => 0,
            'remaining_embers' => 0,
            'status' => 'empty',
            'contributors' => 0,
        ];
        if ($story_id <= 0 || !function_exists('hw_marketplace_table')) {
            return $empty;
        }
        $pools = hw_marketplace_table('hw_ad_sponsor_pools');
        if (!(function_exists('hw_table_exists') ? hw_table_exists($pools) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pools)) === $pools))) {
            return $empty;
        }
        $key = 'story_' . $story_id;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE pool_key = %s OR story_id = %d LIMIT 1",
            $pools,
            $key,
            $story_id
        ), ARRAY_A);
        if (!is_array($row)) {
            return $empty;
        }
        $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
        $budget = (int) ($row['budget_embers'] ?? 0);
        $spent = (int) ($row['spent_embers'] ?? 0);
        return [
            'story_id' => $story_id,
            'pool_id' => (int) ($row['id'] ?? 0),
            'budget_embers' => $budget,
            'spent_embers' => $spent,
            'remaining_embers' => max(0, $budget - $spent),
            'status' => sanitize_key((string) ($row['status'] ?? 'active')),
            'contributors' => (int) ($meta['contributors'] ?? 0),
        ];
    }
}

if (!function_exists('hw_ad_campaign_contribute')) {
    /**
     * Community (or author) Embers toward a story's visibility pool.
     *
     * @param int $from_user_id
     * @param int $story_id
     * @param int $amount
     * @return array{ok:bool,message:string,pool?:array<string,mixed>,balance?:int}
     */
    function hw_ad_campaign_contribute($from_user_id, $story_id, $amount) {
        global $wpdb;
        $from_user_id = absint($from_user_id);
        $story_id = absint($story_id);
        $amount = max(0, (int) $amount);
        $min = (int) apply_filters('hw_ad_campaign_contribute_min', 25);
        if ($from_user_id <= 0 || $story_id <= 0 || $amount < $min) {
            return [
                'ok' => false,
                'message' => sprintf(
                    /* translators: %s: Ember amount */
                    __('Contribute at least %s Embers.', 'default'),
                    number_format_i18n($min)
                ),
            ];
        }
        if (!hw_ad_campaign_story_is_boostable($story_id)) {
            return ['ok' => false, 'message' => __('That story cannot be boosted.', 'default')];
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
            'stream' => 'ads',
            'story_id' => $story_id,
            'hard' => true,
            'source' => 'community',
        ]);
        if (empty($debit['ok'])) {
            $have = (int) ($debit['balance'] ?? 0);
            return [
                'ok' => false,
                'message' => sprintf(
                    /* translators: 1: required Embers, 2: current balance */
                    __('You need %1$s Embers to contribute. You have %2$s.', 'default'),
                    number_format_i18n($amount),
                    number_format_i18n($have)
                ),
                'balance' => $have,
            ];
        }
        hw_ad_campaign_write_platform_fee((int) $split['platform'], $key . '_platform_fee', [
            'stream' => 'ads',
            'story_id' => $story_id,
            'hard' => true,
        ]);

        $pools = hw_marketplace_table('hw_ad_sponsor_pools');
        $pool_key = 'story_' . $story_id;
        $now = current_time('mysql');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE pool_key = %s LIMIT 1",
            $pools,
            $pool_key
        ), ARRAY_A);
        $owner_id = (int) get_post_field('post_author', $story_id);
        if (!is_array($row)) {
            $meta = ['contributors' => 1, 'story_id' => $story_id];
            $wpdb->insert(
                $pools,
                [
                    'pool_key' => $pool_key,
                    'owner_id' => $owner_id,
                    'story_id' => $story_id,
                    'budget_embers' => $working,
                    'spent_embers' => 0,
                    'status' => 'active',
                    'meta_json' => wp_json_encode($meta),
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s']
            );
        } else {
            $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
            $meta['contributors'] = (int) ($meta['contributors'] ?? 0) + 1;
            $wpdb->update(
                $pools,
                [
                    'budget_embers' => (int) $row['budget_embers'] + $working,
                    'status' => 'active',
                    'story_id' => $story_id,
                    'meta_json' => wp_json_encode($meta),
                    'updated_at' => $now,
                ],
                ['id' => (int) $row['id']],
                ['%d', '%s', '%d', '%s', '%s'],
                ['%d']
            );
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
    /**
     * Keep one open in-feed bid funded by the community pool.
     *
     * @param int $story_id
     * @param int $add_working
     */
    function hw_ad_campaign_ensure_community_bid($story_id, $add_working) {
        global $wpdb;
        $story_id = absint($story_id);
        $add_working = max(0, (int) $add_working);
        if ($story_id <= 0 || $add_working <= 0) {
            return;
        }
        $slot_id = hw_ad_campaign_slot_id('in_feed_card');
        if ($slot_id <= 0) {
            hw_ad_campaigns_seed_slots();
            $slot_id = hw_ad_campaign_slot_id('in_feed_card');
        }
        $bids = hw_marketplace_table('hw_ad_bids');
        $owner_id = (int) get_post_field('post_author', $story_id);
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE story_id = %d AND status IN ('open','paused') AND meta_json LIKE %s ORDER BY id DESC LIMIT 1",
            $bids,
            $story_id,
            '%"source":"community"%'
        ), ARRAY_A);
        $now = current_time('mysql');
        $end = gmdate('Y-m-d H:i:s', time() + (14 * DAY_IN_SECONDS));
        $spec = hw_ad_campaign_placements()['in_feed_card'];
        if (is_array($row)) {
            $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
            $meta['remaining_embers'] = (int) ($meta['remaining_embers'] ?? 0) + $add_working;
            $meta['gross_embers'] = (int) ($meta['gross_embers'] ?? 0) + $add_working;
            $wpdb->update(
                $bids,
                [
                    'amount_embers' => (int) $row['amount_embers'] + $add_working,
                    'status' => 'open',
                    'period_end' => $end,
                    'meta_json' => wp_json_encode($meta),
                ],
                ['id' => (int) $row['id']],
                ['%d', '%s', '%s', '%s'],
                ['%d']
            );
            return;
        }
        $idem = function_exists('hw_ledger_key')
            ? hw_ledger_key(['ad', 'community_bid', $story_id, time()])
            : ('ad_community_bid_' . $story_id . '_' . wp_generate_password(6, false));
        $wpdb->insert(
            $bids,
            [
                'slot_id' => $slot_id,
                'bidder_id' => $owner_id,
                'story_id' => $story_id,
                'amount_embers' => $add_working,
                'status' => 'open',
                'period_start' => $now,
                'period_end' => $end,
                'idempotency_key' => $idem,
                'meta_json' => wp_json_encode([
                    'source' => 'community',
                    'placement' => 'in_feed_card',
                    'tier' => $spec['tier'] ?? 'silver',
                    'remaining_embers' => $add_working,
                    'gross_embers' => $add_working,
                    'impression_cost' => (int) ($spec['impression_cost'] ?? 12),
                    'impressions' => 0,
                    'clicks' => 0,
                ]),
                'created_at' => $now,
            ],
            ['%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s']
        );
    }
}

if (!function_exists('hw_ad_campaign_active_for_surface')) {
    /**
     * @param string $surface explore|collections|home
     * @param int    $limit
     * @return array<int,array<string,mixed>>
     */
    function hw_ad_campaign_active_for_surface($surface, $limit = 2) {
        global $wpdb;
        $surface = sanitize_key($surface);
        $limit = max(1, min(4, (int) $limit));
        if (!function_exists('hw_marketplace_table')) {
            return [];
        }
        $bids = hw_marketplace_table('hw_ad_bids');
        if (!(function_exists('hw_table_exists') ? hw_table_exists($bids) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $bids)) === $bids))) {
            return [];
        }
        $now = current_time('mysql');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i
             WHERE status = 'open'
               AND (period_start IS NULL OR period_start <= %s)
               AND (period_end IS NULL OR period_end >= %s)
             ORDER BY amount_embers DESC
             LIMIT 24",
            $bids,
            $now,
            $now
        ), ARRAY_A);
        $out = [];
        foreach ((array) $rows as $row) {
            $dto = hw_ad_campaign_row_to_dto((array) $row);
            if (($dto['status'] ?? '') !== 'open' || (int) $dto['remaining_embers'] <= 0) {
                continue;
            }
            $placement = (string) $dto['placement'];
            $spec = hw_ad_campaign_placements()[$placement] ?? null;
            $surfaces = is_array($spec) ? (array) ($spec['surfaces'] ?? []) : [];
            if ($surfaces && !in_array($surface, $surfaces, true)) {
                continue;
            }
            if (get_post_status((int) $dto['story_id']) !== 'publish') {
                continue;
            }
            $out[] = array_merge($dto, ['_row' => $row]);
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_ad_campaign_record_impression')) {
    /**
     * Unique-ish delivery bill: one charge per viewer per bid per day.
     *
     * @param array<string,mixed> $campaign
     * @param int                 $viewer_id
     */
    function hw_ad_campaign_record_impression(array $campaign, $viewer_id = 0) {
        global $wpdb;
        $bid_id = (int) ($campaign['id'] ?? 0);
        if ($bid_id <= 0 || !function_exists('hw_marketplace_table')) {
            return;
        }
        $viewer_id = absint($viewer_id);
        $impressions = hw_marketplace_table('hw_ad_impressions');
        $day = current_time('Y-m-d');
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE bid_id = %d AND viewer_id = %d AND DATE(created_at) = %s LIMIT 1",
            $impressions,
            $bid_id,
            $viewer_id,
            $day
        ));
        if ($exists > 0) {
            return;
        }
        $slot_id = (int) ($campaign['_row']['slot_id'] ?? 0);
        $wpdb->insert(
            $impressions,
            [
                'bid_id' => $bid_id,
                'slot_id' => $slot_id,
                'viewer_id' => $viewer_id,
                'event_type' => 'impression',
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%d', '%d', '%s', '%s']
        );

        $bids = hw_marketplace_table('hw_ad_bids');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $bids, $bid_id), ARRAY_A);
        if (!is_array($row)) {
            return;
        }
        $meta = hw_ad_campaign_decode_meta($row['meta_json'] ?? '');
        $cost = max(1, (int) ($meta['impression_cost'] ?? 10));
        $remaining = max(0, (int) ($meta['remaining_embers'] ?? $row['amount_embers']) - $cost);
        $meta['remaining_embers'] = $remaining;
        $meta['impressions'] = (int) ($meta['impressions'] ?? 0) + 1;
        $status = $remaining <= 0 ? 'spent' : (string) $row['status'];
        $wpdb->update(
            $bids,
            [
                'status' => $status,
                'meta_json' => wp_json_encode($meta),
            ],
            ['id' => $bid_id],
            ['%s', '%s'],
            ['%d']
        );

        if (($meta['source'] ?? '') === 'community') {
            $story_id = (int) $row['story_id'];
            $pools = hw_marketplace_table('hw_ad_sponsor_pools');
            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET spent_embers = spent_embers + %d, updated_at = %s WHERE story_id = %d OR pool_key = %s",
                $pools,
                $cost,
                current_time('mysql'),
                $story_id,
                'story_' . $story_id
            ));
        }
    }
}

if (!function_exists('hw_ad_campaign_promo_dto')) {
    /**
     * @param array<string,mixed> $campaign
     * @return array<string,mixed>
     */
    function hw_ad_campaign_promo_dto(array $campaign) {
        $story_id = (int) ($campaign['story_id'] ?? 0);
        $title = (string) ($campaign['story_title'] ?? get_the_title($story_id));
        $url = (string) ($campaign['story_url'] ?? get_permalink($story_id));
        $cover = get_the_post_thumbnail_url($story_id, 'medium_large');
        $excerpt = wp_trim_words(wp_strip_all_tags((string) get_post_field('post_excerpt', $story_id)), 22);
        if ($excerpt === '') {
            $excerpt = wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $story_id)), 22);
        }
        $label = (($campaign['source'] ?? '') === 'community')
            ? __('Community boosted', 'default')
            : __('Promoted story', 'default');
        return [
            'id' => 'ad-campaign-' . (int) $campaign['id'],
            'title' => $title,
            'url' => $url,
            'cover' => $cover ? (string) $cover : '',
            'excerpt' => $excerpt,
            'variant' => 'story',
            'cta_label' => __('Read now', 'default'),
            'sponsor_label' => $label,
            'campaign_id' => (int) $campaign['id'],
        ];
    }
}

if (!function_exists('hw_ad_campaigns_mix_promos')) {
    /**
     * Keep at least 30% of promo slots organic.
     *
     * @param array<int,array<string,mixed>> $promos
     * @param string                         $surface
     * @return array<int,array<string,mixed>>
     */
    function hw_ad_campaigns_mix_promos($promos, $surface = 'explore') {
        $promos = is_array($promos) ? $promos : [];
        $surface = sanitize_key((string) $surface);
        $organic_count = count($promos);
        $paid_cap = $organic_count <= 0 ? 1 : (int) floor(($organic_count + 1) * 0.7);
        $paid_cap = max(1, min(2, $paid_cap));
        $paid = hw_ad_campaign_active_for_surface($surface, $paid_cap);
        if ($paid === []) {
            return $promos;
        }
        $viewer = get_current_user_id();
        $injected = [];
        foreach ($paid as $campaign) {
            hw_ad_campaign_record_impression($campaign, $viewer);
            $injected[] = hw_ad_campaign_promo_dto($campaign);
        }
        return array_merge($injected, $promos);
    }
}

add_filter('hw_discovery_grid_promos', 'hw_ad_campaigns_mix_promos', 25, 2);

if (!function_exists('hw_ad_campaigns_mix_home_hero')) {
    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    function hw_ad_campaigns_mix_home_hero($payload) {
        if (!is_array($payload) || empty($payload['hero_slides']) || !is_array($payload['hero_slides'])) {
            return $payload;
        }
        $paid = hw_ad_campaign_active_for_surface('home', 1);
        if ($paid === []) {
            return $payload;
        }
        $campaign = $paid[0];
        $story_id = (int) $campaign['story_id'];
        $card = function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($story_id) : null;
        if (!is_array($card) || empty($card['id'])) {
            return $payload;
        }
        hw_ad_campaign_record_impression($campaign, get_current_user_id());
        $slide = [
            'story' => $card,
            'label' => __('Sponsored', 'default'),
            'status' => (string) get_post_meta($story_id, 'story_status', true),
            'chapter_count' => function_exists('hw_home_get_story_chapter_count')
                ? hw_home_get_story_chapter_count($story_id)
                : 0,
            'read_now_url' => (string) ($card['chapter_url'] ?? $card['url'] ?? get_permalink($story_id)),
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
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Login required.', 'default')], 401);
        }
    }
}

add_action('wp_ajax_hw_ad_campaign_create', static function () {
    hw_ad_campaign_ajax_guard();
    $user_id = get_current_user_id();
    $result = hw_ad_campaign_create(
        $user_id,
        isset($_POST['story_id']) ? absint($_POST['story_id']) : 0,
        isset($_POST['placement']) ? sanitize_key(wp_unslash((string) $_POST['placement'])) : '',
        isset($_POST['days']) ? absint($_POST['days']) : 7,
        isset($_POST['budget']) ? absint($_POST['budget']) : 0
    );
    if (empty($result['ok'])) {
        wp_send_json_error($result, 400);
    }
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
    if (empty($result['ok'])) {
        wp_send_json_error($result, 400);
    }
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
    if (empty($result['ok'])) {
        wp_send_json_error($result, 400);
    }
    wp_send_json_success($result);
});

if (!function_exists('hw_ad_campaign_boost_panel_html')) {
    /**
     * Story-page community boost control.
     *
     * @param int $story_id
     */
    function hw_ad_campaign_boost_panel_html($story_id) {
        $story_id = absint($story_id);
        if (!hw_ad_campaign_story_is_boostable($story_id)) {
            return '';
        }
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
                            <span class="hw-story-ember-modal__bal" data-hw-boost-balance>
                                <?php
                                echo esc_html(
                                    sprintf(
                                        /* translators: %s: user Ember balance */
                                        __('%s Embers', 'default'),
                                        number_format_i18n($balance)
                                    )
                                );
                                ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <button type="button" data-hw-action="close-boost-modal" aria-label="<?php esc_attr_e('Close', 'default'); ?>"><?php echo function_exists('hw_story_hero_safe_icon') ? hw_story_hero_safe_icon('close') : '×'; ?></button>
                </div>
                <div class="hw-story-boost__panel hw-story-ember-modal__body">
                    <p class="hw-story-boost__lead hw-story-ember-modal__lead">
                        <?php esc_html_e("Contribute Embers to boost this story's visibility! Paid placement never buys organic rankings or Community Trust.", 'default'); ?>
                    </p>
                    <div class="hw-story-ember-modal__tray" data-hw-story-boost-pool>
                        <div class="hw-story-ember-modal__stat">
                            <span><?php esc_html_e('Hearth pool', 'default'); ?></span>
                            <strong data-hw-boost-pool-left><?php echo esc_html(sprintf(__('%s Embers left', 'default'), number_format_i18n((int) $pool['remaining_embers']))); ?></strong>
                        </div>
                        <div class="hw-story-ember-modal__stat">
                            <span><?php esc_html_e('Supporters', 'default'); ?></span>
                            <strong data-hw-boost-pool-supporters><?php echo esc_html(number_format_i18n((int) $pool['contributors'])); ?></strong>
                        </div>
                    </div>
                    <?php if ($logged_in) : ?>
                        <form class="hw-story-boost__form hw-story-ember-modal__form" data-hw-story-boost-form>
                            <div class="hw-story-ember-modal__presets" role="group" aria-label="<?php esc_attr_e('Quick Ember amounts', 'default'); ?>">
                                <?php foreach ($presets as $preset) : ?>
                                    <?php if ($preset < $min) { continue; } ?>
                                    <button type="button" class="hw-story-ember-modal__preset<?php echo $preset === $default_amt ? ' is-selected' : ''; ?>" data-hw-ember-preset="<?php echo esc_attr((string) $preset); ?>"><?php echo esc_html(number_format_i18n($preset)); ?></button>
                                <?php endforeach; ?>
                            </div>
                            <label class="hw-story-ember-modal__field">
                                <span class="hw-story-ember-modal__field-top">
                                    <span><?php esc_html_e('Embers', 'default'); ?></span>
                                    <em class="hw-story-ember-modal__usd" data-hw-ember-usd><?php echo esc_html(sprintf('≈ $%s', number_format($default_amt / 100, 2))); ?></em>
                                </span>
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

add_action('wp_enqueue_scripts', static function () {
    if (!is_singular('story')) {
        return;
    }
    $dir = trailingslashit(get_stylesheet_directory());
    $uri = trailingslashit(get_stylesheet_directory_uri());
    $css = $dir . 'CSS/HearthWriteStoryBoost.css';
    $js = $dir . 'JS/HearthWriteStoryBoost.js';
    if (is_readable($css)) {
        wp_enqueue_style(
            'kchw-hw-story-boost',
            $uri . 'CSS/HearthWriteStoryBoost.css',
            [],
            (string) filemtime($css)
        );
    }
    if (is_readable($js)) {
        wp_enqueue_script(
            'kchw-hw-story-boost',
            $uri . 'JS/HearthWriteStoryBoost.js',
            [],
            (string) filemtime($js),
            true
        );
    }
}, 40);
