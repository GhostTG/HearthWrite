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
        $summary = hw_embers_wallet_summary($this->poster_id);
        $this->assertSame($reward * $slots, (int) ($summary['escrow_held'] ?? -1));
        $this->assertSame(1, (int) ($summary['escrow_jobs'] ?? -1));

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
}
