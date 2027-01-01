<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;

/**
 * Pure-unit tests for System 6 (HearthCoin: Embers + Wisps) A+ hardening:
 * 1. ember_payable -> embers unification & idempotent migration
 * 2. hw_stripe_request_payout() debits entry_type='payout' & decrements withdrawable balance
 * 3. hw_payment_event_claim() retry SQL uses valid `error` column & Connect URL uses `hw_mono_tab=payouts`
 * 4. Automated charge.dispute.created / charge.refunded FIFO unspent clawback, freeze & 14-day self-serve refund
 * 5. Duplicate-free activity summary, full entry_type labels, premium_stipend, sign negation, CSV safety, 50-Wisp welcome gift
 */
final class EconomyLedgerHardeningTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }
        if (!defined('HOUR_IN_SECONDS')) {
            define('HOUR_IN_SECONDS', 3600);
        }
        Monkey\setUp();
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        Functions\when('add_shortcode')->justReturn(true);
        self::require_module('HearthWriteMonetizationLedger.php');
        self::require_module('HearthWriteMonetizationFees.php');
        self::require_module('HearthWritePaymentWebhooks.php');
        self::require_module('HearthWriteStripeCheckout.php');
        self::require_module('HearthWriteStripeElements.php');
        self::require_module('HearthWriteEmbers.php');
        self::require_module('HearthWriteWisps.php');
        self::require_module('HearthWriteWallet.php');
        Monkey\tearDown();
    }

    protected function set_up() {
        parent::set_up();
        Functions\when('__')->returnArg(1);
        Functions\when('absint')->alias(static fn ($v): int => abs((int) $v));
        Functions\when('sanitize_key')->alias(static fn ($s): string => strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $s)));
        Functions\when('sanitize_text_field')->alias(static fn ($s): string => trim((string) $s));
        Functions\when('wp_json_encode')->alias(static fn ($v): string => (string) json_encode($v));
        Functions\when('apply_filters')->alias(static fn ($hook, $val) => $val);
        Functions\when('current_time')->alias(static fn ($type = 'mysql') => $type === 'timestamp' ? 1800000000 : '2026-12-28 12:00:00');
    }

    public function test_ledger_balance_sql_and_hard_types_include_unified_credit_and_clawback_types(): void {
        $sql = hw_ledger_balance_sql();
        foreach (['author_cosmetic_credit', 'cosmetic_split', 'arc_download_credit', 'ad_revshare_credit', 'premium_stipend'] as $credit) {
            $this->assertStringContainsString("WHEN '{$credit}' THEN amount_cents", $sql);
        }
        foreach (['payout', 'peer_send', 'tip', 'refund_clawback', 'dispute_clawback', 'pack_refund'] as $debit) {
            $this->assertStringContainsString("WHEN '{$debit}' THEN -amount_cents", $sql);
            $this->assertTrue(hw_ledger_is_debit_entry_type($debit), "{$debit} must be classified as debit");
        }
        $this->assertContains('cosmetic_split', hw_stripe_withdrawable_entry_types());
        $this->assertContains('author_cosmetic_credit', hw_stripe_withdrawable_entry_types());
    }

    public function test_ledger_write_normalizes_legacy_ember_payable_to_embers_with_hard_meta(): void {
        global $wpdb;
        $captured = [];
        $wpdb = new class($captured) {
            public string $prefix = 'wp_';
            public int $insert_id = 42;
            public string $last_error = '';
            /** @var array<int,array<string,mixed>> */
            public array $captured;
            /** @param array<int,array<string,mixed>> $ref */
            public function __construct(&$ref) { $this->captured = &$ref; }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_var($sql) { return 'wp_hw_ledger_entries'; }
            public function suppress_errors($v = true) { return false; }
            public function insert($table, $data, $format = null) {
                $this->captured[] = $data;
                return 1;
            }
        };

        $res = hw_ledger_write([
            'account_type' => 'ember_payable',
            'account_id' => 19,
            'entry_type' => 'arc_download_credit',
            'amount' => 450,
            'currency' => 'EMB',
            'key' => 'arc:test_1',
            'meta' => ['product_id' => 3],
        ]);

        $this->assertTrue($res['ok']);
        $this->assertCount(1, $captured);
        $this->assertSame('embers', $captured[0]['account_type']);
        $this->assertSame('EMB', $captured[0]['currency']);
        $meta = json_decode((string) $captured[0]['meta_json'], true);
        $this->assertTrue(!empty($meta['hard']));
    }

    public function test_migrate_ember_payable_rows_updates_account_type_and_hard_flag(): void {
        global $wpdb;
        $updates = [];
        $wpdb = new class($updates) {
            public string $prefix = 'wp_';
            public int $select_calls = 0;
            /** @var array<int,array<string,mixed>> */
            public array $updates;
            /** @param array<int,array<string,mixed>> $ref */
            public function __construct(&$ref) { $this->updates = &$ref; }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_var($sql) { return 'wp_hw_ledger_entries'; }
            public function get_results($sql, $output = ARRAY_A) {
                $this->select_calls++;
                if ($this->select_calls === 1) {
                    return [
                        ['id' => 101, 'meta_json' => '{"product_id":7}'],
                        ['id' => 102, 'meta_json' => null],
                    ];
                }
                return [];
            }
            public function update($table, $data, $where) {
                $this->updates[] = ['data' => $data, 'where' => $where];
                return 1;
            }
        };

        $res = hw_monetization_migrate_ember_payable_rows();
        $this->assertTrue($res['ok']);
        $this->assertSame(2, $res['migrated']);
        $this->assertCount(2, $updates);
        $this->assertSame('embers', $updates[0]['data']['account_type']);
        $this->assertSame('EMB', $updates[0]['data']['currency']);
        $m0 = json_decode((string) $updates[0]['data']['meta_json'], true);
        $this->assertTrue(!empty($m0['hard']));
        $this->assertSame('ember_payable', $m0['migrated_from']);
    }

    public function test_request_payout_writes_payout_entry_type_and_decrements_withdrawable(): void {
        $ledger_rows = [
            ['id' => 1, 'entry_type' => 'tip_credit', 'amount_cents' => 3000, 'meta_json' => '{"hard":true}'],
        ];
        $debited_entries = [];

        Functions\when('get_user_meta')->alias(static function ($uid, $key, $single = false) {
            if ($key === 'hw_embers_frozen') {
                return '';
            }
            if ($key === 'hw_stripe_connect_account_id') {
                return 'acct_test_123';
            }
            return '';
        });
        Functions\when('hw_stripe_secret_key')->justReturn('sk_test_123');
        Functions\when('hw_stripe_publishable_key')->justReturn('pk_test_123');
        Functions\when('hw_stripe_api_request')->alias(static function ($method, $path, $body = []) {
            if ($method === 'GET' && strpos($path, 'accounts/') === 0) {
                return ['ok' => true, 'status' => 200, 'data' => ['details_submitted' => true, 'payouts_enabled' => true, 'charges_enabled' => true], 'error' => ''];
            }
            if ($method === 'POST' && $path === 'transfers') {
                return ['ok' => true, 'status' => 200, 'data' => ['id' => 'tr_test_999'], 'error' => ''];
            }
            return ['ok' => false, 'status' => 500, 'data' => [], 'error' => 'unexpected'];
        });
        Functions\when('hw_ledger_debit')->alias(static function (array $entry) use (&$ledger_rows, &$debited_entries) {
            $debited_entries[] = $entry;
            $ledger_rows[] = [
                'id' => count($ledger_rows) + 1,
                'entry_type' => $entry['entry_type'],
                'amount_cents' => $entry['amount'],
                'meta_json' => json_encode($entry['meta'] ?? []),
            ];
            return ['ok' => true, 'duplicate' => false, 'entry_id' => count($ledger_rows), 'error' => ''];
        });
        Functions\when('hw_embers_balance')->justReturn(1000);

        global $wpdb;
        $wpdb = new class($ledger_rows) {
            public string $prefix = 'wp_';
            /** @var array<int,array<string,mixed>> */
            public array $rows;
            /** @param array<int,array<string,mixed>> $ref */
            public function __construct(&$ref) { $this->rows = &$ref; }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_var($sql) { return 'wp_hw_ledger_entries'; }
            public function get_results($sql, $output = ARRAY_A) { return $this->rows; }
        };

        $this->assertSame(3000, hw_stripe_withdrawable_embers(7));

        $payout = hw_stripe_request_payout(7, 2000, ['idempotency_key' => 'payout:test:7']);
        $this->assertTrue($payout['ok']);
        $this->assertSame('tr_test_999', $payout['transfer_id']);
        $this->assertCount(1, $debited_entries);
        $this->assertSame('payout', $debited_entries[0]['entry_type'], 'Payout must debit entry_type=payout, not spend');

        // Withdrawable balance strictly decreased from 3000 to 1000!
        $this->assertSame(1000, hw_stripe_withdrawable_embers(7));
    }

    public function test_payment_event_claim_reclaims_failed_event_with_valid_error_column(): void {
        global $wpdb;
        $queries = [];
        $wpdb = new class($queries) {
            public string $prefix = 'wp_';
            public int $insert_id = 0;
            /** @var list<string> */
            public array $queries;
            /** @param list<string> $ref */
            public function __construct(&$ref) { $this->queries = &$ref; }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_var($sql) { return 'wp_hw_payment_events'; }
            public function suppress_errors($v = true) { return false; }
            public function insert($table, $data, $format = null) { return false; }
            public function get_row($sql, $output = ARRAY_A) {
                return ['id' => 88, 'status' => 'failed'];
            }
            public function query($sql) {
                $this->queries[] = $sql;
                return 1;
            }
        };

        $claim = hw_payment_event_claim('stripe', 'evt_retry_1', 'payment_intent.succeeded', str_repeat('a', 64));
        $this->assertTrue($claim['claimed']);
        $this->assertSame(88, $claim['row_id']);
        $this->assertSame('received', $claim['status']);
        $this->assertNotEmpty($queries);
        $this->assertStringNotContainsString('error_note', $queries[0]);
        $this->assertStringContainsString('error = NULL', $queries[0]);
    }

    public function test_connect_onboard_link_uses_hw_mono_tab_payouts(): void {
        $captured_link_body = null;
        Functions\when('get_user_meta')->justReturn('acct_connect_1');
        Functions\when('hw_stripe_secret_key')->justReturn('sk_test_123');
        Functions\when('hw_stripe_publishable_key')->justReturn('pk_test_123');
        Functions\when('hw_author_dashboard_panel_url')->justReturn('https://example.test/studio/?hw_dashboard=monetization');
        Functions\when('add_query_arg')->alias(static function ($k, $v, $url): string {
            $sep = strpos($url, '?') === false ? '?' : '&';
            return $url . $sep . $k . '=' . $v;
        });
        Functions\when('hw_stripe_api_request')->alias(static function ($method, $path, $body = []) use (&$captured_link_body) {
            if ($path === 'account_links') {
                $captured_link_body = $body;
                return ['ok' => true, 'status' => 200, 'data' => ['url' => 'https://connect.stripe.com/setup/test'], 'error' => ''];
            }
            return ['ok' => false, 'status' => 500, 'data' => [], 'error' => 'bad'];
        });

        $res = hw_stripe_connect_onboard_link(5);
        $this->assertTrue($res['ok']);
        $this->assertIsArray($captured_link_body);
        $this->assertStringContainsString('hw_mono_tab=payouts', (string) $captured_link_body['return_url']);
        $this->assertStringNotContainsString('&mono_tab=payouts', (string) $captured_link_body['return_url']);
    }

    public function test_fifo_unspent_and_dispute_clawback_freeze_without_touching_creator_earnings(): void {
        // User bought 1000 Embers (id 10), earned 500 tip_credit (id 11), spent 600 Embers (id 12).
        // FIFO unspent from purchase #10 = 1000 - 600 = 400 Embers (creator earnings untouched!).
        $purchase = ['id' => 10, 'account_id' => 33, 'entry_type' => 'purchase', 'amount_cents' => 1000, 'idempotency_key' => 'stripe:pi:pi_disp_1', 'meta_json' => '{"hard":true,"listed_cents":999,"payment_intent":"pi_disp_1"}', 'created_at' => '2026-12-27 10:00:00'];
        $rows = [
            $purchase,
            ['id' => 11, 'account_id' => 33, 'entry_type' => 'tip_credit', 'amount_cents' => 500, 'meta_json' => '{"hard":true}'],
            ['id' => 12, 'account_id' => 33, 'entry_type' => 'spend', 'amount_cents' => 600, 'meta_json' => '{"hard":true,"reason":"cosmetic_purchase"}'],
        ];
        $this->assertSame(400, hw_embers_compute_unspent_for_purchase($purchase, $rows));

        $meta_store = [];
        $debited = [];
        $alerts = [];

        global $wpdb;
        $wpdb = new class($purchase, $rows) {
            public string $prefix = 'wp_';
            /** @var array<string,mixed> */
            public array $purchase;
            /** @var list<array<string,mixed>> */
            public array $rows;
            public function __construct(array $p, array $r) { $this->purchase = $p; $this->rows = $r; }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_var($sql) { return 'wp_hw_ledger_entries'; }
            public function get_row($sql, $output = ARRAY_A) { return $this->purchase; }
            public function get_results($sql, $output = ARRAY_A) { return $this->rows; }
        };

        Functions\when('get_user_meta')->alias(static fn ($uid, $k, $s = false) => $meta_store[$uid][$k] ?? '');
        Functions\when('update_user_meta')->alias(static function ($uid, $k, $v) use (&$meta_store) {
            $meta_store[$uid][$k] = $v;
            return true;
        });
        Functions\when('hw_embers_balance')->justReturn(900); // 400 unspent + 500 earned
        Functions\when('hw_ledger_debit')->alias(static function (array $entry) use (&$debited) {
            $debited[] = $entry;
            return ['ok' => true, 'duplicate' => false, 'entry_id' => 99, 'error' => ''];
        });
        Functions\when('do_action')->alias(static function ($hook, ...$args) use (&$alerts) {
            if ($hook === 'hw_monetization_admin_alert') {
                $alerts[] = $args;
            }
        });
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('get_option')->justReturn('admin@example.test');
        Functions\when('wp_mail')->justReturn(true);
        Functions\when('sanitize_email')->returnArg(1);

        $res = hw_stripe_handle_risk_event('charge.dispute.created', [
            'id' => 'dp_test_1',
            'charge' => 'ch_disp_1',
            'payment_intent' => 'pi_disp_1',
            'amount' => 999,
        ], 'evt_disp_1');

        $this->assertTrue($res['ok']);
        $this->assertSame(400, $res['clawed_back'], 'Must only claw back 400 unspent purchased Embers');
        $this->assertSame(600, $res['deficit'], 'Already-spent 600 Embers recorded as deficit debt');
        $this->assertTrue($res['frozen'], 'Disputed buyer account must be frozen');
        $this->assertSame('dispute_clawback', $debited[0]['entry_type']);
        $this->assertSame(400, $debited[0]['amount']);
        $this->assertSame('1', $meta_store[33]['hw_embers_frozen']);
        $this->assertSame(600, $meta_store[33]['hw_embers_deficit_debt']);
        $this->assertNotEmpty($alerts, 'Admin alert must fire on dispute');
    }

    public function test_wisps_recent_activity_excludes_hard_embers_and_labels_plus_stipend_work(): void {
        global $wpdb;
        $captured_sql = [];
        $wpdb = new class($captured_sql) {
            public string $prefix = 'wp_';
            /** @var list<string> */
            public array $sql;
            /** @param list<string> $ref */
            public function __construct(&$ref) { $this->sql = &$ref; }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_var($sql) { return 'wp_hw_ledger_entries'; }
            public function get_results($sql, $output = ARRAY_A) {
                $this->sql[] = $sql;
                return [
                    ['id' => 50, 'entry_type' => 'grant', 'amount_cents' => 50, 'meta_json' => '{"reason":"welcome_gift","kind":"soft"}', 'created_at' => '2026-12-28 10:00:00'],
                ];
            }
        };

        $wisp_rows = hw_wisps_recent_activity(12, 8);
        $this->assertCount(1, $wisp_rows);
        $this->assertSame('Welcome gift', $wisp_rows[0]['label']);
        $this->assertSame(50, $wisp_rows[0]['amount']);
        $this->assertStringContainsString("AND NOT (account_type = 'embers'", $captured_sql[0], 'Wisps activity query must exclude hard Embers rows');

        // Stipend writes entry_type = premium_stipend (not purchase!)
        $written = [];
        Functions\when('hw_subscription_plan')->justReturn(['perks' => ['monthly_embers_stipend_amount' => 200]]);
        Functions\when('hw_embers_ledger_write')->alias(static function ($uid, $type, $amt, $ref, $meta) use (&$written) {
            $written[] = compact('uid', 'type', 'amt', 'ref', 'meta');
            return ['ok' => true, 'duplicate' => false, 'entry_id' => 77, 'error' => ''];
        });
        $this->assertTrue(hw_checkout_credit_reader_stipend(12, 'in_stipend_1', 'sub_1', 'reader_premium'));
        $this->assertSame('premium_stipend', $written[0]['type']);
        $this->assertSame(200, $written[0]['amt']);

        // Activity label coverage & sign negation via hw_wallet_format_ledger_row()
        $this->assertSame('Monthly Premium Ember stipend', hw_embers_activity_label('premium_stipend'));
        $this->assertSame('Story cosmetic earnings (70%)', hw_embers_activity_label('cosmetic_split'));
        $this->assertSame('Story cosmetic earnings (70%)', hw_embers_activity_label('author_cosmetic_credit'));
        $this->assertSame('Chapter ad revenue share', hw_embers_activity_label('ad_revshare_credit'));
        $this->assertSame('Completed arc EPUB earnings', hw_embers_activity_label('arc_download_credit'));
        $this->assertSame('Creator payout', hw_embers_activity_label('payout'));
        $this->assertSame('Purchased cosmetic', hw_embers_activity_label('spend', ['reason' => 'cosmetic_purchase']));

        $payout_dto = hw_wallet_format_ledger_row([
            'id' => 91,
            'account_type' => 'embers',
            'currency' => 'EMB',
            'entry_type' => 'payout',
            'amount_cents' => 2000,
            'meta_json' => '{"hard":true}',
            'created_at' => '2026-12-28 11:00:00',
            'idempotency_key' => 'payout:1',
        ]);
        $this->assertSame(-2000, $payout_dto['amount']);
        $this->assertSame('embers', $payout_dto['currency']);
        $this->assertSame('Creator payout', $payout_dto['label']);

        // CSV formula injection defense
        $this->assertSame("'=SUM(A1:A2)", hw_wallet_csv_safe_cell('=SUM(A1:A2)'));
        $csv = hw_wallet_ledger_build_csv([$payout_dto]);
        $this->assertStringContainsString('Creator payout', $csv);
        $this->assertStringContainsString('-2000', $csv);
    }

    public function test_welcome_gift_grants_50_wisps_with_deterministic_key(): void {
        $writes = [];
        Functions\when('hw_wisps_ledger_write')->alias(static function ($uid, $type, $amt, $ref, $meta) use (&$writes) {
            $writes[] = compact('uid', 'type', 'amt', 'ref', 'meta');
            return ['ok' => true, 'duplicate' => false, 'entry_id' => 1, 'error' => ''];
        });
        Functions\when('hw_wisps_balance')->justReturn(50);

        $res = hw_wisps_grant_welcome_gift(404);
        $this->assertTrue($res['ok']);
        $this->assertSame(50, $res['granted']);
        $this->assertCount(1, $writes);
        $this->assertSame('wsp_welcome_404', $writes[0]['ref']);
        $this->assertSame('welcome_gift', $writes[0]['meta']['reason']);
    }

    public function test_14_day_unspent_pack_refund_enforces_window_fifo_and_refunds_listed_cents_only(): void {
        $now = strtotime('2026-12-28 12:00:00');
        $rows = [
            // Expired (>14 days old) — must NOT be eligible
            ['id' => 1, 'account_id' => 77, 'entry_type' => 'purchase', 'amount_cents' => 500, 'idempotency_key' => 'stripe:pi:pi_old', 'meta_json' => '{"hard":true,"pack_id":"ember_500","listed_cents":499,"payment_intent":"pi_old"}', 'created_at' => '2026-12-01 10:00:00'],
            // Recent & completely unspent — eligible
            ['id' => 2, 'account_id' => 77, 'entry_type' => 'purchase', 'amount_cents' => 1000, 'idempotency_key' => 'stripe:pi:pi_fresh', 'meta_json' => '{"hard":true,"pack_id":"ember_1000","listed_cents":999,"buyer_fee_cents":59,"payment_intent":"pi_fresh"}', 'created_at' => '2026-12-26 10:00:00'],
        ];

        global $wpdb;
        $wpdb = new class($rows) {
            public string $prefix = 'wp_';
            /** @var list<array<string,mixed>> */
            public array $rows;
            public function __construct(array $r) { $this->rows = $r; }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_var($sql) {
                if (strpos((string) $sql, 'GET_LOCK') !== false || strpos((string) $sql, 'RELEASE_LOCK') !== false) {
                    return 1;
                }
                return 'wp_hw_ledger_entries';
            }
            public function get_results($sql, $output = ARRAY_A) { return $this->rows; }
        };

        Functions\when('get_user_meta')->justReturn('');
        Functions\when('hw_embers_balance')->justReturn(1500);
        Functions\when('number_format_i18n')->alias(static fn ($n) => number_format((float) $n));

        $eligible = hw_embers_refundable_packs(77, $now);
        $this->assertCount(1, $eligible);
        $this->assertSame(2, $eligible[0]['entry_id']);
        $this->assertSame(999, $eligible[0]['listed_cents']);

        $stripe_refund_body = null;
        $debited = null;
        Functions\when('current_time')->alias(static fn ($type = 'mysql') => $type === 'timestamp' ? $now : '2026-12-28 12:00:00');
        Functions\when('hw_ledger_debit')->alias(static function (array $e) use (&$debited) {
            $debited = $e;
            return ['ok' => true, 'duplicate' => false, 'entry_id' => 501, 'error' => ''];
        });
        Functions\when('hw_stripe_api_request')->alias(static function ($method, $path, $body = []) use (&$stripe_refund_body) {
            $stripe_refund_body = $body;
            return ['ok' => true, 'status' => 200, 'data' => ['id' => 're_test_1'], 'error' => ''];
        });
        Functions\when('hw_embers_wallet_summary')->justReturn(['balance' => 500, 'wisps' => 0]);

        $refund = hw_embers_refund_unspent_pack(77, 2);
        $this->assertTrue($refund['ok']);
        $this->assertSame(1000, $refund['refunded_embers']);
        $this->assertSame(999, $refund['refunded_cents']);
        $this->assertSame('pack_refund', $debited['entry_type']);
        $this->assertSame(999, $stripe_refund_body['amount'], 'Must refund listed_cents only (buyer fee is non-refundable)');
        $this->assertSame('self_serve_14d_refund', $stripe_refund_body['metadata']['hw_source']);
    }

    public function test_ledger_write_failed_alert_listener_notifies_admins(): void {
        $emailed = [];
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('get_option')->alias(static fn ($k, $d = '') => $k === 'admin_email' ? 'ops@example.test' : $d);
        Functions\when('sanitize_email')->returnArg(1);
        Functions\when('home_url')->justReturn('https://hearthwrite.test/');
        Functions\when('do_action')->justReturn(null);
        Functions\when('wp_mail')->alias(static function ($to, $subj, $body) use (&$emailed) {
            $emailed[] = compact('to', 'subj', 'body');
            return true;
        });

        hw_ledger_on_write_failed_alert('payout', 19, 'payout:19:abc', 'Deadlock found');
        $this->assertCount(1, $emailed);
        $this->assertSame('ops@example.test', $emailed[0]['to']);
        $this->assertStringContainsString('Ledger write failed', $emailed[0]['subj']);
        $this->assertStringContainsString('Deadlock found', $emailed[0]['body']);
    }

    public function test_charge_refunded_replay_and_multi_partial_refunds_never_falsely_freeze(): void {
        $purchase = [
            'id' => 20,
            'account_id' => 55,
            'entry_type' => 'purchase',
            'amount_cents' => 1000,
            'idempotency_key' => 'stripe:pi:pi_part_1',
            'meta_json' => '{"hard":true,"listed_cents":1000,"payment_intent":"pi_part_1"}',
            'created_at' => '2026-12-27 10:00:00',
        ];
        $rows = [$purchase];
        $meta_store = [];
        $debited_keys = [];

        global $wpdb;
        $wpdb = new class($purchase, $rows) {
            public string $prefix = 'wp_';
            /** @var array<string,mixed> */
            public array $purchase;
            /** @var list<array<string,mixed>> */
            public array $rows;
            /** @param list<array<string,mixed>> $ref */
            public function __construct(array $p, array &$ref) {
                $this->purchase = $p;
                $this->rows = &$ref;
            }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_var($sql) { return 'wp_hw_ledger_entries'; }
            public function get_row($sql, $output = ARRAY_A) { return $this->purchase; }
            public function get_results($sql, $output = ARRAY_A) { return $this->rows; }
        };

        Functions\when('get_user_meta')->alias(static fn ($uid, $k, $s = false) => $meta_store[$uid][$k] ?? '');
        Functions\when('update_user_meta')->alias(static function ($uid, $k, $v) use (&$meta_store) {
            $meta_store[$uid][$k] = $v;
            return true;
        });
        Functions\when('hw_embers_balance')->alias(static function () use (&$rows) {
            $bal = 0;
            foreach ($rows as $r) {
                $t = (string) ($r['entry_type'] ?? '');
                $a = (int) ($r['amount_cents'] ?? 0);
                $bal += hw_ledger_is_debit_entry_type($t) ? -$a : $a;
            }
            return max(0, $bal);
        });
        Functions\when('hw_ledger_debit')->alias(static function (array $entry) use (&$rows, &$debited_keys) {
            if (in_array($entry['key'], $debited_keys, true)) {
                return ['ok' => true, 'duplicate' => true, 'entry_id' => 900, 'error' => ''];
            }
            $debited_keys[] = $entry['key'];
            $rows[] = [
                'id' => count($rows) + 20,
                'account_id' => $entry['account_id'],
                'entry_type' => $entry['entry_type'],
                'amount_cents' => $entry['amount'],
                'idempotency_key' => $entry['key'],
                'meta_json' => json_encode($entry['meta'] ?? []),
            ];
            return ['ok' => true, 'duplicate' => false, 'entry_id' => count($rows) + 19, 'error' => ''];
        });
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('get_option')->justReturn('admin@example.test');
        Functions\when('wp_mail')->justReturn(true);
        Functions\when('sanitize_email')->returnArg(1);
        Functions\when('do_action')->justReturn(null);

        // Partial refund #1 (500 of 1000 cents)
        $r1 = hw_stripe_handle_risk_event('charge.refunded', [
            'id' => 'ch_part_1',
            'payment_intent' => 'pi_part_1',
            'amount' => 1000,
            'amount_refunded' => 500,
        ], 'evt_part_1');
        $this->assertTrue($r1['ok']);
        $this->assertSame(500, $r1['clawed_back']);
        $this->assertSame(0, $r1['deficit']);
        $this->assertFalse($r1['frozen']);

        // Partial refund #2 (cumulative 1000 of 1000 cents on SAME charge ch_part_1)
        $r2 = hw_stripe_handle_risk_event('charge.refunded', [
            'id' => 'ch_part_1',
            'payment_intent' => 'pi_part_1',
            'amount' => 1000,
            'amount_refunded' => 1000,
        ], 'evt_part_2');
        $this->assertTrue($r2['ok']);
        $this->assertSame(500, $r2['clawed_back'], 'Second partial refund must claw back only remaining 500');
        $this->assertSame(0, $r2['deficit']);
        $this->assertFalse($r2['frozen']);
        $this->assertCount(2, $debited_keys);
        $this->assertNotSame($debited_keys[0], $debited_keys[1], 'Distinct partial refund events must not collide on idempotency key');

        // Replay of full refund (or duplicate delivery with new event id) must NOT record deficit or freeze!
        $replay = hw_stripe_handle_risk_event('charge.refunded', [
            'id' => 'ch_part_1',
            'payment_intent' => 'pi_part_1',
            'amount' => 1000,
            'amount_refunded' => 1000,
        ], 'evt_part_2_replay');
        $this->assertTrue($replay['ok']);
        $this->assertSame('already_reversed', $replay['handled']);
        $this->assertSame(0, $replay['clawed_back']);
        $this->assertSame(0, $replay['deficit']);
        $this->assertFalse($replay['frozen']);
        $this->assertEmpty($meta_store[55]['hw_embers_frozen'] ?? '');
        $this->assertEmpty($meta_store[55]['hw_embers_deficit_debt'] ?? 0);
    }

    public function test_failed_self_serve_refund_restores_eligibility_and_retries_cleanly(): void {
        $now = strtotime('2026-12-28 12:00:00');
        $rows = [
            [
                'id' => 30,
                'account_id' => 88,
                'entry_type' => 'purchase',
                'amount_cents' => 500,
                'idempotency_key' => 'stripe:pi:pi_retry_pack',
                'meta_json' => '{"hard":true,"pack_id":"ember_500","listed_cents":499,"payment_intent":"pi_retry_pack"}',
                'created_at' => '2026-12-26 10:00:00',
            ],
        ];
        $stripe_calls = [];
        $debit_keys = [];

        global $wpdb;
        $wpdb = new class($rows) {
            public string $prefix = 'wp_';
            /** @var list<array<string,mixed>> */
            public array $rows;
            /** @param list<array<string,mixed>> $ref */
            public function __construct(array &$ref) { $this->rows = &$ref; }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_var($sql) {
                if (strpos((string) $sql, 'GET_LOCK') !== false || strpos((string) $sql, 'RELEASE_LOCK') !== false) {
                    return 1;
                }
                return 'wp_hw_ledger_entries';
            }
            public function get_results($sql, $output = ARRAY_A) { return $this->rows; }
        };

        Functions\when('get_user_meta')->justReturn('');
        Functions\when('current_time')->alias(static fn ($type = 'mysql') => $type === 'timestamp' ? $now : '2026-12-28 12:00:00');
        Functions\when('number_format_i18n')->alias(static fn ($n) => number_format((float) $n));
        Functions\when('hw_embers_balance')->justReturn(500);
        Functions\when('hw_embers_wallet_summary')->justReturn(['balance' => 0, 'wisps' => 0]);
        Functions\when('hw_ledger_debit')->alias(static function (array $e) use (&$rows, &$debit_keys) {
            $debit_keys[] = $e['key'];
            $rows[] = [
                'id' => count($rows) + 30,
                'account_id' => $e['account_id'],
                'entry_type' => $e['entry_type'],
                'amount_cents' => $e['amount'],
                'idempotency_key' => $e['key'],
                'meta_json' => json_encode($e['meta'] ?? []),
            ];
            return ['ok' => true, 'duplicate' => false, 'entry_id' => count($rows) + 29, 'error' => ''];
        });
        Functions\when('hw_embers_ledger_write')->alias(static function ($uid, $type, $amt, $ref, $meta) use (&$rows) {
            $rows[] = [
                'id' => count($rows) + 30,
                'account_id' => $uid,
                'entry_type' => $type,
                'amount_cents' => $amt,
                'idempotency_key' => $ref,
                'meta_json' => json_encode($meta),
            ];
            return ['ok' => true, 'duplicate' => false, 'entry_id' => count($rows) + 29, 'error' => ''];
        });
        Functions\when('hw_stripe_api_request')->alias(static function ($method, $path, $body = [], $idem = '') use (&$stripe_calls) {
            $stripe_calls[] = $idem;
            if (count($stripe_calls) === 1) {
                return ['ok' => false, 'status' => 502, 'data' => [], 'error' => 'transient_network'];
            }
            return ['ok' => true, 'status' => 200, 'data' => ['id' => 're_retry_ok'], 'error' => ''];
        });

        // Attempt 1 fails on Stripe -> rolls back with pack_refund_reverse carrying purchase_entry_id
        $first = hw_embers_refund_unspent_pack(88, 30);
        $this->assertFalse($first['ok']);
        $this->assertSame('transient_network', $first['error']);

        // Pack MUST still compute 500 unspent & remain eligible for retry!
        $this->assertSame(500, hw_embers_compute_unspent_for_purchase($rows[0], $rows));
        $eligible = hw_embers_refundable_packs(88, $now);
        $this->assertCount(1, $eligible);

        // Attempt 2 uses a fresh attempt key and succeeds!
        $second = hw_embers_refund_unspent_pack(88, 30);
        $this->assertTrue($second['ok']);
        $this->assertSame('re_retry_ok', $second['refund_id']);
        $this->assertSame(['pack_refund:30', 'pack_refund:30:a2'], $debit_keys);
        $this->assertSame(['hw_pack_refund_30', 'hw_pack_refund_30_a2'], $stripe_calls);
    }

    public function test_embers_legacy_account_types_dual_reads_ember_payable_pre_migration(): void {
        $types = hw_embers_legacy_account_types();
        $this->assertContains('embers', $types);
        $this->assertContains('ember_payable', $types);
        $this->assertStringContainsString("account_type = 'ember_payable'", hw_ledger_hard_ember_sql());
    }
}
