<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class MembershipsAdvanceChaptersTest extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when('__')->returnArg(1);
        Functions\when('sanitize_key')->alias(static function ($s): string {
            return strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $s));
        });
        Functions\when('sanitize_text_field')->alias(static function ($s): string {
            return trim((string) $s);
        });
        Functions\when('sanitize_textarea_field')->alias(static function ($s): string {
            return trim((string) $s);
        });
        Functions\when('absint')->alias(static function ($v): int {
            return abs((int) $v);
        });
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteMonetizationFees.php';
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteAdvanceChapters.php';
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteStripeElementsCreator.php';
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_membership_split_90_10_without_absorb_fee(): void {
        Functions\when('apply_filters')->alias(static function ($hook, $val) {
            return $val;
        });
        $split = hw_creator_membership_split(1000, 1000, false);
        $this->assertSame(900, $split['creator']);
        $this->assertSame(100, $split['platform']);
        $this->assertSame(0, $split['fee_embers']);
        $this->assertGreaterThan(1000, $split['total_cents']);
    }

    public function test_membership_split_90_10_with_absorb_fee(): void {
        Functions\when('apply_filters')->alias(static function ($hook, $val) {
            return $val;
        });
        $split = hw_creator_membership_split(1000, 1000, true);
        $this->assertSame(1000, $split['total_cents']);
        $this->assertSame(100, $split['platform']);
        $this->assertGreaterThan(0, $split['fee_embers']);
        $this->assertSame(900 - $split['fee_embers'], $split['creator']);
    }

    public function test_release_date_is_one_way_immutable_once_gated_or_published(): void {
        $existing = '2027-02-01 12:00:00';

        $earlier = hw_advance_chapter_validate_release_date($existing, '2027-01-20 12:00:00', true);
        $this->assertTrue($earlier['ok']);
        $this->assertSame('2027-01-20 12:00:00', $earlier['release']);

        $later = hw_advance_chapter_validate_release_date($existing, '2027-02-15 12:00:00', true);
        $this->assertFalse($later['ok']);

        $cleared = hw_advance_chapter_validate_release_date($existing, '', true);
        $this->assertFalse($cleared['ok']);

        $initial = hw_advance_chapter_validate_release_date('', '2027-02-01 12:00:00', true);
        $this->assertTrue($initial['ok']);

        $invalid = hw_advance_chapter_validate_release_date('', 'not-a-date', false);
        $this->assertFalse($invalid['ok']);
    }

    public function test_invoice_paid_webhook_credits_90_percent_and_is_idempotent_on_replay(): void {
        $seen = [];
        $writes = [];
        Functions\when('apply_filters')->alias(static function ($hook, $val) {
            return $val;
        });
        Functions\when('current_time')->justReturn('2026-12-26 12:00:00');
        Functions\when('hw_ledger_write')->alias(static function (array $entry) use (&$seen, &$writes): array {
            $k = (string) ($entry['key'] ?? '');
            if (isset($seen[$k])) {
                return ['ok' => true, 'duplicate' => true];
            }
            $seen[$k] = true;
            $writes[] = $entry;
            return ['ok' => true, 'duplicate' => false];
        });
        Functions\when('hw_author_membership_upsert_stripe')->justReturn(true);
        Functions\when('hw_author_membership_find_by_stripe_sub')->justReturn(null);

        $payload = [
            'data' => [
                'object' => [
                    'id' => 'in_test_001',
                    'subscription' => 'sub_test_am_1',
                    'subscription_details' => [
                        'metadata' => [
                            'kind' => 'author_membership',
                            'user_id' => '42',
                            'author_id' => '7',
                            'tier_slug' => 'patron',
                            'embers_per_month' => '1000',
                            'price_cents' => '1000',
                            'absorb_fee' => '0',
                        ],
                    ],
                    'lines' => [
                        'data' => [
                            ['period' => ['end' => 1800000000]],
                        ],
                    ],
                ],
            ],
        ];

        $first = hw_stripe_creator_webhook_event(false, $payload, 'invoice.paid');
        $replay = hw_stripe_creator_webhook_event(false, $payload, 'invoice.paid');

        $this->assertTrue($first);
        $this->assertTrue($replay);
        $this->assertCount(1, $writes, 'Webhook replay must not double-credit');
        $this->assertSame(7, $writes[0]['account_id']);
        $this->assertSame('embers', $writes[0]['account_type']);
        $this->assertSame('membership_credit', $writes[0]['entry_type']);
        $this->assertSame(900, $writes[0]['amount']);
        $this->assertTrue(!empty($writes[0]['meta']['hard']));
        $this->assertSame('stripe:am_inv:in_test_001', $writes[0]['key']);
    }

    public function test_tip_payment_intent_succeeded_credits_90_percent_idempotently(): void {
        $seen = [];
        $writes = [];
        Functions\when('apply_filters')->alias(static function ($hook, $val) {
            return $val;
        });
        Functions\when('hw_ledger_write')->alias(static function (array $entry) use (&$seen, &$writes): array {
            $k = (string) ($entry['key'] ?? '');
            if (isset($seen[$k])) {
                return ['ok' => true, 'duplicate' => true];
            }
            $seen[$k] = true;
            $writes[] = $entry;
            return ['ok' => true, 'duplicate' => false];
        });

        $payload = [
            'data' => [
                'object' => [
                    'id' => 'pi_tip_999',
                    'status' => 'succeeded',
                    'metadata' => [
                        'kind' => 'author_tip',
                        'user_id' => '55',
                        'author_id' => '9',
                        'story_id' => '123',
                        'ember_amount' => '500',
                        'note' => 'Great chapter!',
                    ],
                ],
            ],
        ];

        $this->assertTrue(hw_stripe_creator_webhook_event(false, $payload, 'payment_intent.succeeded'));
        $this->assertTrue(hw_stripe_creator_webhook_event(false, $payload, 'payment_intent.succeeded'));
        $this->assertCount(1, $writes);
        $this->assertSame(9, $writes[0]['account_id']);
        $this->assertSame('embers', $writes[0]['account_type']);
        $this->assertSame('tip_credit', $writes[0]['entry_type']);
        $this->assertSame(450, $writes[0]['amount']);
        $this->assertTrue(!empty($writes[0]['meta']['hard']));
        $this->assertSame('stripe:tip_pi:pi_tip_999', $writes[0]['key']);
    }

    public function test_subscription_deleted_and_payment_failed_update_status(): void {
        $updates = [];
        Functions\when('hw_author_membership_find_by_stripe_sub')->justReturn([
            'author_id' => 7,
            'member_user_id' => 42,
        ]);
        Functions\when('hw_author_membership_update_stripe_status')->alias(
            static function (string $sub_id, string $status, ?bool $cancel) use (&$updates): bool {
                $updates[] = [$sub_id, $status, $cancel];
                return true;
            }
        );

        $this->assertTrue(hw_stripe_creator_webhook_event(false, [
            'data' => ['object' => ['id' => 'sub_abc', 'metadata' => ['kind' => 'author_membership']]],
        ], 'customer.subscription.deleted'));

        $this->assertTrue(hw_stripe_creator_webhook_event(false, [
            'data' => ['object' => ['subscription' => 'sub_abc', 'subscription_details' => ['metadata' => ['kind' => 'author_membership']]]],
        ], 'invoice.payment_failed'));

        $this->assertSame([
            ['sub_abc', 'canceled', false],
            ['sub_abc', 'past_due', null],
        ], $updates);
    }
    public function test_tier_builder_parses_both_json_string_and_array(): void {
        $json = json_encode([['slug' => 'patron', 'title' => 'Patron', 'embers' => 500, 'price_cents' => 500, 'absorb_fee' => true]]);
        $fromJson = hw_author_membership_parse_tiers_input($json);
        $this->assertCount(1, $fromJson);
        $this->assertSame('Patron', $fromJson[0]['title']);

        $fromArr = hw_author_membership_parse_tiers_input([['slug' => 'vip', 'title' => 'VIP', 'embers' => 1000]]);
        $this->assertCount(1, $fromArr);
        $this->assertSame('VIP', $fromArr[0]['title']);
    }
}
