<?php
/**
 * Monetization fee basis points (platform share).
 *
 * @see docs/monetization-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_monetization_fee_bps_ads')) {
    /** Story ad marketplace — platform share (default 30%). */
    function hw_monetization_fee_bps_ads() {
        return max(0, min(10000, (int) apply_filters('hw_monetization_fee_bps_ads', 3000)));
    }
}

if (!function_exists('hw_monetization_fee_bps_featured')) {
    /** Featured placement (ads / artist) — platform share (default 30%). */
    function hw_monetization_fee_bps_featured() {
        return max(0, min(10000, (int) apply_filters('hw_monetization_fee_bps_featured', 3000)));
    }
}

if (!function_exists('hw_monetization_fee_bps_artist_sales')) {
    /** Artist marketplace sales — platform share (default 20%). */
    function hw_monetization_fee_bps_artist_sales() {
        return max(0, min(10000, (int) apply_filters('hw_monetization_fee_bps_artist_sales', 2000)));
    }
}

if (!function_exists('hw_monetization_fee_bps_jobs')) {
    /** Jobs Board payout — platform share (10% for Author Premium, default 15%). */
    /**
     * @param int $user_id
     * @return int
     */
    function hw_monetization_fee_bps_jobs($user_id = 0) {
        $user_id = absint($user_id);
        $default = 1500;
        if ($user_id > 0 && function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($user_id)) {
            $default = 1000;
        }
        return max(0, min(10000, (int) apply_filters('hw_monetization_fee_bps_jobs', $default, $user_id)));
    }
}

if (!function_exists('hw_monetization_fee_bps_tips')) {
    /** Tips — platform share (default 10%; v3.4). */
    function hw_monetization_fee_bps_tips() {
        return max(0, min(10000, (int) apply_filters('hw_monetization_fee_bps_tips', 1000)));
    }
}

if (!function_exists('hw_monetization_fee_bps_advance_chapters')) {
    /** Advance / early-access chapters — platform share (default 20%; v3.4). */
    /** @return int */
    function hw_monetization_fee_bps_advance_chapters() {
        return max(0, min(10000, (int) apply_filters('hw_monetization_fee_bps_advance_chapters', 2000)));
    }
}

if (!function_exists('hw_monetization_fee_bps_author_memberships')) {
    /** Author memberships — platform share (default 10%; v3.4). */
    /** @return int */
    function hw_monetization_fee_bps_author_memberships() {
        return max(0, min(10000, (int) apply_filters('hw_monetization_fee_bps_author_memberships', 1000)));
    }
}

if (!function_exists('hw_monetization_fee_bps_payout')) {
    /**
     * Creator Stripe percentage cash-out cut (default 0%; v3.4).
     * Earned Embers carry no second percentage cut on withdrawal.
     */
    function hw_monetization_fee_bps_payout() {
        return max(0, min(10000, (int) apply_filters('hw_monetization_fee_bps_payout', 0)));
    }
}

if (!function_exists('hw_monetization_fee_bps_peer_embers')) {
    /**
     * Peer Ember gift fee (default 5%). Cash-backed transfers need a buffer
     * before recipients can withdraw to Stripe.
     */
    function hw_monetization_fee_bps_peer_embers() {
        return max(0, min(10000, (int) apply_filters('hw_monetization_fee_bps_peer_embers', 500)));
    }
}

if (!function_exists('hw_stripe_payout_min_embers')) {
    /**
     * Minimum Embers for a creator cash-out (early/on-demand withdrawal).
     * Default 2,000 = $20 at 1¢/Ember (v3.4).
     */
    function hw_stripe_payout_min_embers($user_id = 0) {
        return max(1, (int) apply_filters('hw_stripe_payout_min_embers', 2000, absint($user_id)));
    }
}

if (!function_exists('hw_stripe_payout_free_monthly_min_embers')) {
    /**
     * Minimum Embers for a free monthly payout (platform absorbs Stripe Connect fee).
     * Default 5,000 = $50 at 1¢/Ember (v3.4).
     */
    /**
     * @param int $user_id
     * @return int
     */
    function hw_stripe_payout_free_monthly_min_embers($user_id = 0) {
        return max(1, (int) apply_filters('hw_stripe_payout_free_monthly_min_embers', 5000, absint($user_id)));
    }
}

if (!function_exists('hw_stripe_payout_early_fee_cents')) {
    /**
     * Flat Stripe Connect pass-through fee (cents) for early withdrawals
     * between payout_min ($20) and free_monthly_min ($50). Default 250 = $2.50 (v3.4).
     */
    /**
     * @param int $user_id
     * @return int
     */
    function hw_stripe_payout_early_fee_cents($user_id = 0) {
        return max(0, (int) apply_filters('hw_stripe_payout_early_fee_cents', 250, absint($user_id)));
    }
}

if (!function_exists('hw_monetization_payout_net_cents')) {
    /**
     * Compute creator net payout cents after any percentage cut and early-withdrawal flat fee.
     *
     * @param int $gross_cents
     * @param int $amount_embers
     * @param int $user_id
     * @return array{creator:int,platform_bps_cents:int,early_fee_cents:int,total_fee_cents:int,gross_cents:int,bps:int}
     */
    function hw_monetization_payout_net_cents($gross_cents, $amount_embers, $user_id = 0) {
        $gross_cents = max(0, (int) $gross_cents);
        $amount_embers = max(0, (int) $amount_embers);
        $bps = hw_monetization_fee_bps_payout();
        $split = hw_monetization_split_amount($gross_cents, $bps);
        $bps_fee = (int) $split['platform'];
        $after_bps = (int) $split['creator'];
        $free_min = hw_stripe_payout_free_monthly_min_embers($user_id);
        $early_fee = ($amount_embers > 0 && $amount_embers < $free_min)
            ? hw_stripe_payout_early_fee_cents($user_id)
            : 0;
        if ($early_fee > $after_bps) {
            $early_fee = $after_bps;
        }
        $creator = max(0, $after_bps - $early_fee);
        return [
            'creator' => $creator,
            'platform_bps_cents' => $bps_fee,
            'early_fee_cents' => $early_fee,
            'total_fee_cents' => $bps_fee + $early_fee,
            'gross_cents' => $gross_cents,
            'bps' => $bps,
        ];
    }
}

if (!function_exists('hw_monetization_buyer_fee_cents')) {
    /**
     * Buyer-paid card processing fee added on top of listed price (Principle 9, v3.4).
     * Default: ceil(listed_cents * 2.9%) + 30 cents.
     */
    /**
     * @param int $listed_cents
     * @return int
     */
    function hw_monetization_buyer_fee_cents($listed_cents) {
        $listed_cents = max(0, (int) $listed_cents);
        if ($listed_cents <= 0) {
            return 0;
        }
        $pct = (float) apply_filters('hw_monetization_buyer_fee_pct', 2.9);
        $fixed = max(0, (int) apply_filters('hw_monetization_buyer_fee_fixed_cents', 30));
        $fee = (int) ceil(($listed_cents * max(0.0, $pct)) / 100.0) + $fixed;
        return max(0, (int) apply_filters('hw_monetization_buyer_fee_cents', $fee, $listed_cents));
    }
}

if (!function_exists('hw_monetization_split_amount')) {
    /**
     * Split a gross amount into creator credit and platform fee.
     *
     * @param int $gross
     * @param int $platform_bps
     * @return array{creator:int,platform:int,gross:int,bps:int}
     */
    function hw_monetization_split_amount($gross, $platform_bps) {
        $gross = max(0, (int) $gross);
        $platform_bps = max(0, min(10000, (int) $platform_bps));
        $platform = (int) floor(($gross * $platform_bps) / 10000);
        if ($platform > $gross) {
            $platform = $gross;
        }
        return [
            'creator' => $gross - $platform,
            'platform' => $platform,
            'gross' => $gross,
            'bps' => $platform_bps,
        ];
    }
}

if (!function_exists('hw_monetization_platform_account_id')) {
    /** Synthetic ledger account for platform fee credits. */
    function hw_monetization_platform_account_id() {
        return (int) apply_filters('hw_monetization_platform_account_id', 0);
    }
}

if (!function_exists('hw_monetization_tip_embers')) {
    /**
     * Tip an author from hard Embers (90/10 default; v3.4).
     *
     * @return array{ok:bool,message:string,split?:array{creator:int,platform:int,gross:int,bps:int},balance?:int}
     */
    function hw_monetization_tip_embers($from_user_id, $to_user_id, $amount, $ref = '', array $meta = []) {
        $from_user_id = absint($from_user_id);
        $to_user_id = absint($to_user_id);
        $amount = max(0, (int) $amount);
        if ($from_user_id <= 0 || $to_user_id <= 0 || $amount <= 0 || $from_user_id === $to_user_id) {
            return ['ok' => false, 'message' => __('Invalid tip.', 'default')];
        }
        if (!function_exists('hw_embers_spend') || !function_exists('hw_embers_ledger_write')) {
            return ['ok' => false, 'message' => __('Embers unavailable.', 'default')];
        }
        $split = hw_monetization_split_amount($amount, hw_monetization_fee_bps_tips());
        $ref = $ref !== '' ? $ref : (function_exists('hw_ledger_key')
            ? hw_ledger_key(['tip', $from_user_id, $to_user_id, $amount, 'nd', wp_generate_password(8, false)])
            : ('tip_' . $from_user_id . '_' . $to_user_id . '_' . time()));
        $meta = array_merge($meta, [
            'stream' => 'tips',
            'to_user_id' => $to_user_id,
            'fee_bps' => (int) $split['bps'],
            'hard' => true,
        ]);

        $debit = hw_embers_spend($from_user_id, $amount, 'tip', $ref . '_debit');
        if (empty($debit['ok'])) {
            return [
                'ok' => false,
                'message' => (string) ($debit['message'] ?? __('Insufficient Embers.', 'default')),
                'balance' => (int) ($debit['balance'] ?? 0),
            ];
        }

        if ((int) $split['creator'] > 0) {
            $credit = hw_embers_ledger_write($to_user_id, 'tip_credit', (int) $split['creator'], $ref . '_credit', $meta);
            if (empty($credit['ok'])) {
                return ['ok' => false, 'message' => __('Tip credit failed.', 'default'), 'split' => $split];
            }
        }
        if ((int) $split['platform'] > 0 && function_exists('hw_ledger_write')) {
            hw_ledger_write([
                'account_type' => 'platform',
                'account_id' => hw_monetization_platform_account_id(),
                'entry_type' => 'platform_fee',
                'amount' => (int) $split['platform'],
                'currency' => defined('HW_EMBERS_CURRENCY') ? HW_EMBERS_CURRENCY : 'EMB',
                'key' => $ref . '_platform_fee',
                'meta' => $meta,
            ]);
        }

        return [
            'ok' => true,
            'message' => '',
            'split' => $split,
            'balance' => function_exists('hw_embers_balance') ? hw_embers_balance($from_user_id) : 0,
        ];
    }
}
