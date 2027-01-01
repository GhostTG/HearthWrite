<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class AuthorTiedCosmeticsTest extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when('absint')->alias(static function ($v): int {
            return abs((int) $v);
        });
        Functions\when('sanitize_key')->alias(static function ($s): string {
            return strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $s));
        });
        Functions\when('sanitize_text_field')->alias(static function ($s): string {
            return trim((string) $s);
        });
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteAuthorCosmetics.php';
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteStripeCheckout.php';
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_70_30_split_math(): void {
        $split = hw_author_cosmetic_split(1000);
        $this->assertSame(700, $split['creator']);
        $this->assertSame(300, $split['platform']);
        $this->assertSame(3000, $split['bps']);

        $discounted = hw_author_cosmetic_split(270);
        $this->assertSame(189, $discounted['creator']);
        $this->assertSame(81, $discounted['platform']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_author_cosmetic_credit_is_atomic_and_idempotent(): void {
        $seen = [];
        $writes = [];
        Functions\when('hw_ledger_write')->alias(static function (array $entry) use (&$seen, &$writes): array {
            $k = (string) ($entry['key'] ?? '');
            if (isset($seen[$k])) {
                return ['ok' => true, 'duplicate' => true];
            }
            $seen[$k] = true;
            $writes[] = $entry;
            return ['ok' => true, 'duplicate' => false];
        });

        $item = [
            'id' => 77,
            'slug' => 'story-crest',
            'meta_json' => '{"tied_author_id":14,"tied_story_id":99}',
        ];

        $first = hw_author_cosmetic_credit_split(50, $item, 500, 'cosmetic_50_77');
        $replay = hw_author_cosmetic_credit_split(50, $item, 500, 'cosmetic_50_77');

        $this->assertTrue($first['ok']);
        $this->assertSame(350, $first['credited']);
        $this->assertTrue($replay['ok']);
        $this->assertSame(0, $replay['credited']);
        $this->assertCount(1, $writes);
        $this->assertSame(14, $writes[0]['account_id']);
        $this->assertSame('embers', $writes[0]['account_type']);
        $this->assertSame('author_cosmetic_credit', $writes[0]['entry_type']);
        $this->assertSame(350, $writes[0]['amount']);
        $this->assertSame('cosmetic_split:cosmetic_50_77', $writes[0]['key']);
        $this->assertTrue((bool) ($writes[0]['meta']['hard'] ?? false));
        $this->assertSame('cosmetics', (string) ($writes[0]['meta']['stream'] ?? ''));

        // Self-purchase does not credit
        $self = hw_author_cosmetic_credit_split(14, $item, 500, 'cosmetic_14_77');
        $this->assertSame('self_purchase', $self['skipped']);
        $this->assertCount(1, $writes);
    }

    public function test_author_cosmetic_category_normalizes_legacy_to_v3(): void {
        $this->assertSame('avatar_frame', hw_author_cosmetic_normalize_category('frame'));
        $this->assertSame('avatar_frame', hw_author_cosmetic_normalize_category('avatar_frame'));
        $this->assertSame('nameplate_kit', hw_author_cosmetic_normalize_category('title'));
        $this->assertSame('nameplate_kit', hw_author_cosmetic_normalize_category('nameplate_kit'));
        $this->assertSame('profile_backdrop', hw_author_cosmetic_normalize_category('backdrop'));
        $this->assertSame('profile_backdrop', hw_author_cosmetic_normalize_category('profile_backdrop'));
        $this->assertSame('badge', hw_author_cosmetic_normalize_category('badge'));
        $this->assertSame('avatar_frame', hw_author_cosmetic_normalize_category('invalid-cat'));
    }

    public function test_author_cosmetic_asset_url_validator_blocks_external_and_non_png_webp(): void {
        Functions\when('__')->returnArg(1);
        Functions\when('esc_url_raw')->alias(static fn($u): string => trim((string) $u));
        Functions\when('wp_upload_dir')->justReturn(['baseurl' => 'https://hearthwrite.test/wp-content/uploads']);

        $this->assertTrue(hw_author_cosmetic_validate_asset_url('')['ok']);
        $this->assertTrue(hw_author_cosmetic_validate_asset_url('https://hearthwrite.test/wp-content/uploads/2026/12/frame.png')['ok']);
        $this->assertTrue(hw_author_cosmetic_validate_asset_url('https://hearthwrite.test/wp-content/uploads/2026/12/frame.webp')['ok']);

        $this->assertFalse(hw_author_cosmetic_validate_asset_url('https://evil.example/pixel.png')['ok']);
        $this->assertFalse(hw_author_cosmetic_validate_asset_url('https://hearthwrite.test/wp-content/uploads/2026/12/xss.svg')['ok']);
        $this->assertFalse(hw_author_cosmetic_validate_asset_url('https://hearthwrite.test/wp-content/uploads/../secret.png')['ok']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_author_cosmetic_slot_lookup_prevents_numeric_prefix_collision(): void {
        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        Functions\when('hw_cosmetics_table')->alias(static fn($n): string => 'wp_' . $n);
        $capturedSql = '';
        $GLOBALS['wpdb'] = new class($capturedSql) {
            public string $sqlRef;
            public function __construct(string &$ref) {
                $this->sqlRef = &$ref;
            }
            public function prepare($query, ...$args) {
                $this->sqlRef = vsprintf(str_replace(['%i', '%s', '%d'], ['%s', "'%s'", '%d'], $query), $args);
                return $this->sqlRef;
            }
            public function get_var($sql) {
                return 'wp_hw_cosmetic_items';
            }
            public function get_results($sql, $output = ARRAY_A) {
                return [
                    ['id' => 10, 'is_active' => 1, 'meta_json' => '{"tied_author_id":10,"approval_status":"approved"}'],
                    ['id' => 12, 'is_active' => 1, 'meta_json' => '{"tied_author_id":1,"approval_status":"approved"}'],
                ];
            }
        };
        try {
            $slot = hw_author_cosmetic_get_slot(1);
            $this->assertIsArray($slot);
            $this->assertSame(12, $slot['id']);
            $this->assertStringContainsString('"tied_author_id":1,', $capturedSql);
            $this->assertStringContainsString('"tied_author_id":1}', $capturedSql);
        } finally {
            unset($GLOBALS['wpdb']);
        }
    }

    public function test_author_cosmetic_credit_is_withdrawable_while_purchased_packs_are_not(): void {
        $rows = [
            ['entry_type' => 'purchase', 'amount_cents' => 2500, 'meta_json' => '{"hard":true}'],
            ['entry_type' => 'author_cosmetic_credit', 'amount_cents' => 350, 'meta_json' => ''],
        ];
        $this->assertSame(350, hw_stripe_compute_withdrawable_from_rows($rows));
    }
}
