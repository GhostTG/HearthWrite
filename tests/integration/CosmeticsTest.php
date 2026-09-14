<?php

/**
 * Profile cosmetics: purchase, ownership, equip, earn-once.
 */
final class CosmeticsTest extends HearthwriteTestCase {

    /** @var int */
    private $user_id;

    public function set_up() {
        parent::set_up();
        $this->user_id = (int) self::factory()->user->create();
        $this->become_user($this->user_id);
        if (function_exists('hw_cosmetics_install')) {
            delete_option('hw_cosmetics_db_v');
            delete_option('hw_cosmetics_seed_v');
            hw_cosmetics_install();
        }
    }

    public function test_seed_catalog_includes_purchase_and_earned_items() {
        $shop = hw_cosmetics_shop_list([]);
        $this->assertNotEmpty($shop);
        $slugs = array_column($shop, 'slug');
        $this->assertContains('border-ember-rim', $slugs);
        $this->assertContains('badge-spark-reader', $slugs);
    }

    public function test_wisp_purchase_grants_inventory() {
        $item = hw_cosmetics_get_item_by_slug('border-ember-rim');
        $this->assertNotNull($item);
        $price = (int) $item['price'];
        $this->assertGreaterThan(0, $price);

        if (function_exists('hw_wisps_grant')) {
            hw_wisps_grant($this->user_id, $price + 10, 'test_seed', hw_ledger_key(['test', 'cosmetic_wisp', $this->user_id]));
        } else {
            $this->markTestSkipped('Wisps grant unavailable');
        }

        $result = hw_cosmetics_purchase($this->user_id, (int) $item['id']);
        $this->assertTrue($result['ok'], $result['message'] ?? '');
        $this->assertTrue(hw_cosmetics_user_owns($this->user_id, (int) $item['id']));

        $again = hw_cosmetics_purchase($this->user_id, (int) $item['id']);
        $this->assertFalse($again['ok']);
    }

    public function test_cannot_equip_unowned_item() {
        $item = hw_cosmetics_get_item_by_slug('border-gilded-ember');
        $this->assertNotNull($item);
        $result = hw_cosmetics_equip($this->user_id, (int) $item['id']);
        $this->assertFalse($result['ok']);
    }

    public function test_equip_after_grant() {
        $item = hw_cosmetics_get_item_by_slug('uname-ember-glow');
        $this->assertNotNull($item);
        $grant = hw_cosmetics_grant($this->user_id, (int) $item['id'], 'grant');
        $this->assertTrue($grant['ok']);
        $equip = hw_cosmetics_equip($this->user_id, (int) $item['id']);
        $this->assertTrue($equip['ok']);
        $map = hw_cosmetics_equipped_map($this->user_id);
        $this->assertArrayHasKey('username_effect', $map);
        $this->assertSame((int) $item['id'], (int) $map['username_effect']['id']);
    }

    public function test_earn_rule_grants_once_on_chapter_complete_count() {
        $item = hw_cosmetics_get_item_by_slug('badge-spark-reader');
        $this->assertNotNull($item);
        $this->assertFalse(hw_cosmetics_user_owns($this->user_id, (int) $item['id']));

        update_user_meta($this->user_id, 'hw_cosmetic_chapters_complete', 5);
        $results = hw_cosmetics_earn_evaluate($this->user_id, 'chapter_complete_count', ['count' => 5]);
        $this->assertNotEmpty($results);
        $this->assertTrue(hw_cosmetics_user_owns($this->user_id, (int) $item['id']));

        $again = hw_cosmetics_earn_evaluate($this->user_id, 'chapter_complete_count', ['count' => 5]);
        $this->assertTrue(hw_cosmetics_user_owns($this->user_id, (int) $item['id']));
        foreach ($again as $row) {
            $this->assertTrue($row['ok']);
        }
    }

    public function test_author_tied_not_purchasable() {
        $item = hw_cosmetics_get_item_by_slug('badge-creator-hearth');
        $this->assertNotNull($item);
        $this->assertFalse(hw_cosmetics_item_purchasable($item));
        $buy = hw_cosmetics_purchase($this->user_id, (int) $item['id']);
        $this->assertFalse($buy['ok']);
    }

    public function test_showcase_requires_ownership() {
        $item = hw_cosmetics_get_item_by_slug('theme-night-desk');
        $this->assertNotNull($item);
        $fail = hw_cosmetics_showcase_set($this->user_id, [(int) $item['id']]);
        $this->assertFalse($fail['ok']);
        hw_cosmetics_grant($this->user_id, (int) $item['id'], 'grant');
        $ok = hw_cosmetics_showcase_set($this->user_id, [(int) $item['id']]);
        $this->assertTrue($ok['ok']);
        $this->assertCount(1, hw_cosmetics_showcase_get($this->user_id));
    }

    public function test_failed_grant_after_spend_refunds_wisps() {
        $item = hw_cosmetics_get_item_by_slug('border-ember-rim');
        $this->assertNotNull($item);
        $price = 15;
        if (!function_exists('hw_wisps_grant') || !function_exists('hw_cosmetics_refund_spend')) {
            $this->markTestSkipped('Refund helper unavailable');
        }
        hw_wisps_grant($this->user_id, 20, 'test_seed', hw_ledger_key(['test', 'cosmetic_refund_seed', $this->user_id]));
        $before = (int) hw_wisps_balance($this->user_id);
        $refund = hw_cosmetics_refund_spend(
            $this->user_id,
            'site_currency',
            $price,
            $item,
            hw_ledger_key(['test', 'cosmetic_spend_ref', $this->user_id])
        );
        $this->assertTrue($refund['ok']);
        $this->assertSame($before + $price, (int) hw_wisps_balance($this->user_id));
    }
}
