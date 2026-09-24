<?php

/**
 * Locks the ledger write rules.
 *
 * The ledger is append-only and every balance is a SUM over it, so a bad write
 * is not a display bug — it is the balance. Two defects motivated this suite,
 * both of which passed casual testing:
 *
 *   - `idempotency_key` is `NOT NULL DEFAULT ''` under a UNIQUE index, so the
 *     first keyless write in the table's life succeeded and every keyless write
 *     after it failed forever with a duplicate-entry error, reported as an
 *     indistinguishable `false`.
 *   - The spend path read the balance, decided, then inserted. Two concurrent
 *     spends both read a sufficient balance and both wrote, and
 *     `hw_embers_balance()` clamps negatives to zero, so the overspend
 *     presented as an empty wallet rather than an error.
 */
final class LedgerTest extends HearthwriteTestCase {

    /** @var int */
    private $user_id;

    public function set_up() {
        parent::set_up();
        $this->user_id = (int) self::factory()->user->create();
        $this->become_user($this->user_id);
        remove_all_filters('hw_embers_enabled');
        remove_all_filters('hw_embers_daily_earn_cap');
    }

    public function tear_down() {
        remove_all_filters('hw_embers_enabled');
        remove_all_filters('hw_embers_daily_earn_cap');
        parent::tear_down();
    }

    /**
     * @return int
     */
    private function ledger_rows() {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . hw_ledger_table() . ' WHERE account_id = %d',
            $this->user_id
        ));
    }

    private function credit($amount, $suffix = 'seed') {
        return hw_ledger_write([
            'account_id' => $this->user_id,
            'entry_type' => 'grant',
            'amount' => $amount,
            'key' => hw_ledger_key(['test', 'credit', $this->user_id, $suffix]),
        ]);
    }

    /* --------------------------------------------------------------------
       Keys
    -------------------------------------------------------------------- */

    public function test_a_write_without_a_key_is_refused() {
        $result = hw_ledger_write([
            'account_id' => $this->user_id,
            'entry_type' => 'grant',
            'amount' => 10,
            'key' => '',
        ]);

        $this->assertFalse($result['ok']);
        $this->assertSame('missing_idempotency_key', $result['error']);
        $this->assertSame(0, $this->ledger_rows(), 'Nothing should have been written.');
    }

    public function test_the_empty_key_row_that_used_to_poison_the_table_cannot_be_created() {
        global $wpdb;

        hw_ledger_write(['account_id' => $this->user_id, 'entry_type' => 'grant', 'amount' => 1, 'key' => '']);

        // One such row makes every later keyless write fail on the UNIQUE
        // index, for the lifetime of the install.
        $this->assertSame(
            0,
            (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . hw_ledger_table() . " WHERE idempotency_key = ''")
        );
    }

    public function test_a_repeated_key_is_a_duplicate_not_a_failure() {
        $key = hw_ledger_key(['test', 'once', $this->user_id]);

        $first = hw_ledger_write(['account_id' => $this->user_id, 'entry_type' => 'grant', 'amount' => 10, 'key' => $key]);
        $second = hw_ledger_write(['account_id' => $this->user_id, 'entry_type' => 'grant', 'amount' => 10, 'key' => $key]);

        $this->assertTrue($first['ok']);
        $this->assertFalse($first['duplicate']);

        // Reporting this as a failure is what made a double-submitted grant
        // surface an error to the caller whose entry had in fact been recorded.
        $this->assertTrue($second['ok']);
        $this->assertTrue($second['duplicate']);
        $this->assertSame($first['entry_id'], $second['entry_id']);

        $this->assertSame(1, $this->ledger_rows());
        $this->assertSame(10, hw_ledger_raw_balance($this->user_id));
    }

    public function test_keys_are_deterministic_and_order_dependent() {
        $this->assertSame(
            hw_ledger_key(['emb', 'grant', 7]),
            hw_ledger_key(['emb', 'grant', 7])
        );
        $this->assertNotSame(
            hw_ledger_key(['emb', 'grant', 7]),
            hw_ledger_key(['emb', 7, 'grant'])
        );
    }

    public function test_a_long_key_is_truncated_but_stays_distinct() {
        $a = hw_ledger_key(['emb', str_repeat('a', 300), 'x']);
        $b = hw_ledger_key(['emb', str_repeat('a', 300), 'y']);

        // The column is VARCHAR(191); a plain substr would collapse these two
        // into one key and silently dedupe unrelated events.
        $this->assertLessThanOrEqual(191, strlen($a));
        $this->assertNotSame($a, $b);
    }

    /* --------------------------------------------------------------------
       Zero and invalid amounts
    -------------------------------------------------------------------- */

    public function test_a_zero_amount_entry_is_refused() {
        $result = hw_ledger_write([
            'account_id' => $this->user_id,
            'entry_type' => 'grant',
            'amount' => 0,
            'key' => hw_ledger_key(['test', 'zero', $this->user_id]),
        ]);

        $this->assertFalse($result['ok']);
        $this->assertSame('zero_amount', $result['error']);
    }

    public function test_an_entry_for_no_account_is_refused() {
        $result = hw_ledger_write([
            'account_id' => 0,
            'entry_type' => 'grant',
            'amount' => 5,
            'key' => hw_ledger_key(['test', 'noaccount']),
        ]);

        $this->assertFalse($result['ok']);
        $this->assertSame('invalid_account', $result['error']);
    }

    /* --------------------------------------------------------------------
       Debits
    -------------------------------------------------------------------- */

    public function test_a_debit_within_the_balance_succeeds() {
        $this->credit(20);

        $result = hw_ledger_debit([
            'account_id' => $this->user_id,
            'amount' => 8,
            'key' => hw_ledger_key(['test', 'debit', $this->user_id, 1]),
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame(12, hw_ledger_raw_balance($this->user_id));
    }

    public function test_a_debit_beyond_the_balance_is_refused_and_writes_nothing() {
        $this->credit(5);

        $result = hw_ledger_debit([
            'account_id' => $this->user_id,
            'amount' => 50,
            'key' => hw_ledger_key(['test', 'overdraw', $this->user_id]),
        ]);

        $this->assertFalse($result['ok']);
        $this->assertSame('insufficient_funds', $result['error']);
        $this->assertSame(5, hw_ledger_raw_balance($this->user_id));
        $this->assertSame(1, $this->ledger_rows());
    }

    public function test_repeated_debits_cannot_drive_the_balance_negative() {
        $this->credit(10);

        $outcomes = [];
        for ($i = 1; $i <= 4; $i++) {
            $outcomes[] = hw_ledger_debit([
                'account_id' => $this->user_id,
                'amount' => 8,
                'key' => hw_ledger_key(['test', 'drain', $this->user_id, $i]),
            ]);
        }

        $succeeded = array_values(array_filter($outcomes, static function ($o) {
            return !empty($o['ok']);
        }));

        $this->assertCount(1, $succeeded, 'Only the first 8 fits inside a balance of 10.');

        // The old read-then-write path left this at -22.
        $this->assertSame(2, hw_ledger_raw_balance($this->user_id));
    }

    public function test_a_debit_is_idempotent_on_its_key() {
        $this->credit(20);
        $key = hw_ledger_key(['test', 'idem_debit', $this->user_id]);

        $first = hw_ledger_debit(['account_id' => $this->user_id, 'amount' => 5, 'key' => $key]);
        $replay = hw_ledger_debit(['account_id' => $this->user_id, 'amount' => 5, 'key' => $key]);

        $this->assertTrue($first['ok']);
        $this->assertTrue($replay['ok']);
        $this->assertTrue($replay['duplicate']);
        $this->assertSame(15, hw_ledger_raw_balance($this->user_id), 'The replay must not debit again.');
    }

    public function test_a_debit_without_a_key_is_refused() {
        $this->credit(20);

        $result = hw_ledger_debit(['account_id' => $this->user_id, 'amount' => 5, 'key' => '']);

        $this->assertFalse($result['ok']);
        $this->assertSame('missing_idempotency_key', $result['error']);
        $this->assertSame(20, hw_ledger_raw_balance($this->user_id));
    }

    /* --------------------------------------------------------------------
       Balances
    -------------------------------------------------------------------- */

    public function test_the_raw_balance_exposes_a_deficit_the_display_balance_hides() {
        global $wpdb;

        // Written past the guard on purpose, to represent a ledger that was
        // already corrupted by the old read-then-write spend path.
        $wpdb->insert(hw_ledger_table(), [
            'account_type' => 'embers',
            'account_id' => $this->user_id,
            'entry_type' => 'spend',
            'amount_cents' => 30,
            'currency' => 'EMB',
            'idempotency_key' => hw_ledger_key(['test', 'deficit', $this->user_id]),
            'created_at' => current_time('mysql'),
        ]);

        $this->assertSame(-30, hw_ledger_raw_balance($this->user_id));

        // Clamped for display. This is exactly why reconciliation cannot use it.
        $this->assertSame(0, hw_embers_balance($this->user_id));
    }

    public function test_entry_types_move_the_balance_in_the_documented_direction() {
        $moves = [
            'grant' => 100,
            'escrow_refund' => 10,
            'escrow_release' => 10,
            'escrow_hold' => -20,
            'spend' => -5,
            'listing_fee' => -2,
        ];

        foreach ($moves as $type => $_expected) {
            hw_ledger_write([
                'account_id' => $this->user_id,
                'entry_type' => $type,
                'amount' => abs($moves[$type]),
                'key' => hw_ledger_key(['test', 'dir', $this->user_id, $type]),
            ]);
        }

        $this->assertSame(array_sum($moves), hw_ledger_raw_balance($this->user_id));
    }

    public function test_an_unknown_entry_type_moves_no_currency() {
        $this->credit(10);

        hw_ledger_write([
            'account_id' => $this->user_id,
            'entry_type' => 'some_new_thing',
            'amount' => 500,
            'key' => hw_ledger_key(['test', 'unknown', $this->user_id]),
        ]);

        // A string nobody taught the balance about must not mint currency.
        $this->assertSame(10, hw_ledger_raw_balance($this->user_id));
    }

    /* --------------------------------------------------------------------
       Embers wrappers
    -------------------------------------------------------------------- */

    public function test_embers_spend_reports_insufficient_funds_rather_than_overdrawing() {
        hw_embers_grant($this->user_id, 4, 'test', hw_ledger_key(['test', 'grant4', $this->user_id]));

        $result = hw_embers_spend($this->user_id, 10, 'test', hw_ledger_key(['test', 'spend10', $this->user_id]));

        $this->assertFalse($result['ok']);
        $this->assertSame(4, hw_ledger_raw_balance($this->user_id));
    }

    public function test_two_gifts_racing_on_one_observed_balance_only_spend_once() {
        hw_embers_grant($this->user_id, 50, 'test', hw_ledger_key(['test', 'grant50', $this->user_id]));
        $before = hw_embers_balance($this->user_id);

        // A double-clicked gift is two requests that both read the balance
        // before either has written, so both derive the same key. That is the
        // case this protects against — reproduced here by deriving the key from
        // the one balance both requests would have seen. Calling the gift twice
        // in sequence would not reproduce it: the second call reads the already
        // reduced balance and is a genuinely different gift.
        $shared_key = hw_ledger_key(['emb_hearth_gift', $this->user_id, 'bal', $before, 'amt', 5]);

        $first = hw_embers_spend($this->user_id, 5, 'hearth_gift', $shared_key);
        $second = hw_embers_spend($this->user_id, 5, 'hearth_gift', $shared_key);

        $this->assertTrue($first['ok']);
        $this->assertTrue($second['ok']);
        $this->assertTrue(!empty($second['duplicate']));
        $this->assertSame($before - 5, hw_embers_balance($this->user_id));
    }

    public function test_the_gift_key_is_derived_from_the_observed_balance() {
        // Hearth gifts spend Wisps. The key is anchored to the balance both
        // requests would have observed, so a double-submit cannot mint a second spend.
        hw_wisps_grant($this->user_id, 50, 'test', hw_ledger_key(['test', 'grantkey', $this->user_id]));
        $before = hw_wisps_balance($this->user_id);

        hw_embers_gift_hearth($this->user_id, 5);

        global $wpdb;
        $key = (string) $wpdb->get_var($wpdb->prepare(
            'SELECT idempotency_key FROM ' . hw_ledger_table()
            . " WHERE account_id = %d AND entry_type = 'spend' ORDER BY id DESC LIMIT 1",
            $this->user_id
        ));

        // Locks the anchor. A random suffix here would satisfy the UNIQUE index
        // while providing no protection at all.
        $this->assertSame(
            hw_ledger_key(['wsp_hearth_gift', $this->user_id, 'bal', $before, 'amt', 5]),
            $key
        );
    }

    public function test_a_later_deliberate_gift_still_goes_through() {
        hw_wisps_grant($this->user_id, 50, 'test', hw_ledger_key(['test', 'grant50b', $this->user_id]));

        hw_embers_gift_hearth($this->user_id, 5);
        $second = hw_embers_gift_hearth($this->user_id, 7);

        // A different amount against a lowered balance is a different key, so
        // repeat gifting is still possible.
        $this->assertTrue($second['ok']);
        $this->assertEmpty($second['duplicate'] ?? false);
        $this->assertSame(38, hw_wisps_balance($this->user_id));
    }

    public function test_a_refired_xp_hook_does_not_mint_embers_twice() {
        // The hook carries the post-grant running XP total, which increments
        // once per real grant, so a re-fire is detectable.
        hw_embers_on_xp_granted($this->user_id, 'wanderer', 20, 'chapter_complete', 120);
        $after_first = hw_ledger_raw_balance($this->user_id);

        hw_embers_on_xp_granted($this->user_id, 'wanderer', 20, 'chapter_complete', 120);

        $this->assertSame($after_first, hw_ledger_raw_balance($this->user_id));
        $this->assertGreaterThan(0, $after_first);
    }

    public function test_a_genuinely_new_xp_grant_does_pay_out() {
        hw_embers_on_xp_granted($this->user_id, 'wanderer', 20, 'chapter_complete', 120);
        $after_first = hw_ledger_raw_balance($this->user_id);

        hw_embers_on_xp_granted($this->user_id, 'wanderer', 20, 'chapter_complete', 140);

        $this->assertGreaterThan($after_first, hw_ledger_raw_balance($this->user_id));
    }

    public function test_writes_stop_when_embers_are_disabled() {
        add_filter('hw_embers_enabled', '__return_false');

        $result = hw_embers_ledger_write($this->user_id, 'grant', 10, hw_ledger_key(['test', 'off', $this->user_id]));

        $this->assertFalse($result['ok']);
        $this->assertSame('embers_disabled', $result['error']);
        $this->assertSame(0, $this->ledger_rows());
    }
}
