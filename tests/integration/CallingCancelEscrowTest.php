<?php

/**
 * Peer cancel refunds only unused escrow slots after a partial claim.
 */
final class CallingCancelEscrowTest extends HearthwriteTestCase {

    /** @var int */
    private $poster_id;

    /** @var int */
    private $claimer_id;

    /** @var int */
    private $story_id;

    public function set_up() {
        parent::set_up();
        if (function_exists('hw_monetization_install_tables')) {
            hw_monetization_install_tables();
        }
        if (function_exists('hw_hearthcoin_install_tables')) {
            delete_option('hw_hearthcoin_db_v');
            hw_hearthcoin_install_tables();
        }
        if (function_exists('hw_calling_store_install_tables')) {
            delete_option('hw_calling_store_db_v');
            hw_calling_store_install_tables();
        }

        add_filter('hw_calling_peer_posting_enabled', '__return_true');
        add_filter('hw_calling_min_account_age_days', '__return_zero');
        add_filter('hw_calling_bot_gate_required', '__return_false');

        $this->poster_id = (int) self::factory()->user->create([
            'user_registered' => gmdate('Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS),
        ]);
        $this->claimer_id = (int) self::factory()->user->create([
            'user_registered' => gmdate('Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS),
        ]);
        $this->become_user($this->poster_id);
        $this->story_id = $this->make_story(['post_author' => $this->poster_id]);
        if (function_exists('hw_account_email_mark_verified')) {
            hw_account_email_mark_verified($this->poster_id);
            hw_account_email_mark_verified($this->claimer_id);
        } else {
            update_user_meta($this->poster_id, 'hw_email_verified', '1');
            update_user_meta($this->claimer_id, 'hw_email_verified', '1');
        }

        $grant = hw_hearthcoin_grant($this->poster_id, 500, 'test_seed', 'cancel_escrow_seed_' . $this->poster_id);
        $this->assertTrue(!empty($grant['ok']), 'poster seed grant failed');
    }

    public function tear_down() {
        remove_all_filters('hw_calling_peer_posting_enabled');
        remove_all_filters('hw_calling_min_account_age_days');
        remove_all_filters('hw_calling_bot_gate_required');
        parent::tear_down();
    }

    public function test_cancel_after_partial_claim_refunds_unused_slots_only() {
        $this->become_user($this->poster_id);
        $reward = 10;
        $slots = 3;
        $fee = function_exists('hw_hearthcoin_listing_fee') ? hw_hearthcoin_listing_fee($this->poster_id) : 2;

        $created = hw_calling_create_peer($this->poster_id, [
            'template_key' => 'beta_read',
            'title' => 'Need beta eyes please',
            'brief' => 'Read chapters one through three and leave notes.',
            'reward_coins' => $reward,
            'story_id' => $this->story_id,
            'slots' => $slots,
        ]);
        $this->assertTrue(!empty($created['ok']), $created['message'] ?? 'create failed');
        $calling_id = (int) ($created['calling_id'] ?? 0);
        $this->assertGreaterThan(0, $calling_id);

        $balance_after_post = hw_hearthcoin_balance($this->poster_id);
        $expected_after_post = 500 - ($reward * $slots) - $fee;
        $this->assertSame($expected_after_post, $balance_after_post);

        $held = hw_hearthcoin_escrow_held_summary($this->poster_id);
        $this->assertSame($reward * $slots, $held['amount']);
        $this->assertSame(1, $held['jobs']);
        $this->assertSame(0, $held['wisps']);
        $this->assertSame(0, $held['wisps_jobs']);
        $summary = hw_embers_wallet_summary($this->poster_id);
        $this->assertSame($reward * $slots, (int) ($summary['escrow_held'] ?? -1));
        $this->assertSame(1, (int) ($summary['escrow_jobs'] ?? -1));
        $this->assertSame(0, (int) ($summary['escrow_wisps_held'] ?? -1));
        $this->assertSame(0, (int) ($summary['escrow_wisps_jobs'] ?? -1));

        $this->become_user($this->claimer_id);
        $claim = hw_calling_claim_peer($this->claimer_id, $calling_id);
        $this->assertTrue(!empty($claim['ok']), $claim['message'] ?? 'claim failed');

        $this->become_user($this->poster_id);
        $cancel = hw_calling_cancel_peer_calling($calling_id, $this->poster_id);
        $this->assertTrue(!empty($cancel['ok']), $cancel['message'] ?? 'cancel failed');
        $this->assertSame(2, (int) ($cancel['refunded'] ?? 0));

        $balance_after_cancel = hw_hearthcoin_balance($this->poster_id);
        $this->assertSame($expected_after_post + ($reward * 2), $balance_after_cancel);

        $held_after = hw_hearthcoin_escrow_held_summary($this->poster_id);
        $this->assertSame($reward, $held_after['amount']);
        $this->assertSame(1, $held_after['jobs']);

        $calling = hw_calling_get($calling_id);
        $this->assertSame('cancelled', (string) ($calling['status'] ?? ''));
    }

    public function test_held_summary_classifies_wisps_and_ignores_unmatched_holds(): void {
        global $wpdb;
        $poster = $this->poster_id;
        $escrows = $wpdb->prefix . 'hw_hearthcoin_escrows';
        $now = current_time('mysql');

        $insert_escrow = static function ($key, $amount, $meta) use ($wpdb, $escrows, $poster, $now) {
            $wpdb->insert(
                $escrows,
                [
                    'calling_id' => 0,
                    'poster_id' => $poster,
                    'claimer_id' => 0,
                    'amount' => $amount,
                    'status' => 'held',
                    'idempotency_key' => $key,
                    'meta_json' => wp_json_encode($meta),
                    'created_at' => $now,
                ],
                ['%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s']
            );
            return (int) $wpdb->insert_id;
        };
        $insert_hold = static function ($key, $currency, $account, $amount) use ($poster) {
            return hw_ledger_write([
                'account_type' => $account,
                'account_id' => $poster,
                'entry_type' => 'escrow_hold',
                'amount' => -1 * $amount,
                'currency' => $currency,
                'key' => $key . '_hold',
            ]);
        };

        $wsp_key = 'test_wsp_hold_' . $poster;
        $this->assertGreaterThan(0, $insert_escrow($wsp_key, 10, [
            'pool' => 1,
            'per_slot' => 5,
            'slots' => 2,
            'released_slots' => 0,
            'refunded_slots' => 0,
        ]));
        $wsp = $insert_hold($wsp_key, 'WSP', 'wisps', 10);
        $this->assertTrue(!empty($wsp['ok']), $wsp['error'] !== '' ? $wsp['error'] : 'wisp hold failed');

        $emb_key = 'test_emb_hold_' . $poster;
        $this->assertGreaterThan(0, $insert_escrow($emb_key, 7, ['pool' => 0]));
        $emb = $insert_hold($emb_key, 'EMB', 'embers', 7);
        $this->assertTrue(!empty($emb['ok']), $emb['error'] !== '' ? $emb['error'] : 'ember hold failed');

        $this->assertGreaterThan(0, $insert_escrow('test_orphan_hold_' . $poster, 99, []));

        $hcn_key = 'test_hcn_hold_' . $poster;
        $this->assertGreaterThan(0, $insert_escrow($hcn_key, 4, []));
        $hcn = $insert_hold($hcn_key, 'HCN', 'hearthcoin', 4);
        $this->assertTrue(!empty($hcn['ok']), $hcn['error'] !== '' ? $hcn['error'] : 'hcn hold failed');

        $held = hw_hearthcoin_escrow_held_summary($poster);
        $this->assertSame(7, $held['amount']);
        $this->assertSame(1, $held['jobs']);
        $this->assertSame(10, $held['wisps']);
        $this->assertSame(1, $held['wisps_jobs']);

        $summary = hw_embers_wallet_summary($poster);
        $this->assertSame(7, (int) ($summary['escrow_held'] ?? -1));
        $this->assertSame(1, (int) ($summary['escrow_jobs'] ?? -1));
        $this->assertSame(10, (int) ($summary['escrow_wisps_held'] ?? -1));
        $this->assertSame(1, (int) ($summary['escrow_wisps_jobs'] ?? -1));
    }
}
