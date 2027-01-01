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
        $this->seed_fixture_catalog();
    }

    /**
     * The production seeder ships no starter items: the legacy catalog was
     * purged on 2026-12-15 (f0022623) and v2 items arrive as collections are
     * approved. These contracts (purchase, ownership, equip, earn-once,
     * showcase, refund) are catalog-independent, so the test owns its items:
     * the former starter rows, inserted into the test database only.
     */
    private function seed_fixture_catalog(): void {
        global $wpdb;
        $items_tbl = hw_cosmetics_table('hw_cosmetic_items');
        $rules_tbl = hw_cosmetics_table('hw_cosmetic_earn_rules');
        $now = current_time('mysql');
        $items = [
            ['border-ember-rim', 'Ember Rim', 'border', 'common', 'purchase', 'site_currency', 40, 'soft', 'purchased', 'ember-rim', null, 10],
            ['border-gilded-ember', 'Gilded Ember', 'border', 'rare', 'purchase', 'real_money', 25, 'hard', 'purchased', 'gilded-ember', null, 20],
            ['badge-spark-reader', 'Spark Reader', 'badge', 'uncommon', 'earned', 'none', 0, 'earned', 'earned', 'spark-reader', null, 30],
            ['badge-creator-hearth', 'Creator Hearth', 'badge', 'rare', 'author_tied', 'none', 0, 'creator', 'creator', 'creator-hearth', wp_json_encode(['any_author' => true]), 40],
            ['uname-ember-glow', 'Ember Glow', 'username_effect', 'common', 'purchase', 'site_currency', 30, 'soft', 'purchased', 'ember-glow', null, 50],
            ['theme-night-desk', 'Night Desk', 'theme', 'uncommon', 'purchase', 'real_money', 40, 'hard', 'purchased', 'night', null, 60],
        ];
        $ids = [];
        foreach ($items as $row) {
            list($slug, $name, $category, $rarity, $source, $currency, $price, $tier, $badge, $asset, $meta, $sort) = $row;
            $existing = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE slug = %s LIMIT 1', $items_tbl, $slug));
            if ($existing > 0) {
                $ids[$slug] = $existing;
                continue;
            }
            $wpdb->insert($items_tbl, [
                'slug' => $slug,
                'name' => $name,
                'category' => $category,
                'rarity' => $rarity,
                'source_type' => $source,
                'currency_type' => $currency,
                'price' => $price,
                'tier' => $tier,
                'acquisition_badge' => $badge,
                'asset_key' => $asset,
                'meta_json' => $meta,
                'is_active' => 1,
                'sort_order' => $sort,
                'created_at' => $now,
            ]);
            $ids[$slug] = (int) $wpdb->insert_id;
        }
        $rules = [
            ['chapters_read_5_spark', 'chapter_complete_count', 5, 'badge-spark-reader', null],
            ['follow_any_creator_hearth', 'author_follow', 1, 'badge-creator-hearth', wp_json_encode(['any_author' => true])],
        ];
        foreach ($rules as $rule) {
            list($key, $milestone, $threshold, $slug, $meta) = $rule;
            if ((int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE rule_key = %s LIMIT 1', $rules_tbl, $key)) > 0) {
                continue;
            }
            $wpdb->insert($rules_tbl, [
                'rule_key' => $key,
                'milestone_type' => $milestone,
                'threshold' => $threshold,
                'item_id' => (int) $ids[$slug],
                'meta_json' => $meta,
                'is_active' => 1,
                'created_at' => $now,
            ]);
        }
    }

    public function test_production_seeder_adds_no_legacy_items(): void {
        global $wpdb;
        $items_tbl = hw_cosmetics_table('hw_cosmetic_items');
        $wpdb->query($wpdb->prepare('DELETE FROM %i', $items_tbl));
        delete_option('hw_cosmetics_seed_v');
        hw_cosmetics_seed_catalog();

        // 14 avatar frames + 7 v3 archetype kits (49) + 5 legendary collections (35) + 1 founding collection (7) = 105
        $this->assertSame(105, (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $items_tbl)));
        $this->assertSame(15, (int) get_option('hw_cosmetics_seed_v'));

        $item = hw_cosmetics_get_item_by_slug('cathedral-rose-mosaic');
        $this->assertNotNull($item);
        $this->assertSame('none', $item['currency_type']);
        $this->assertSame('assets/cosmetics/frames/cathedral-rose-mosaic.webp', $item['meta']['asset_path'] ?? '');
        $this->assertNotEmpty($item['frame_url']);

        $backdrop = hw_cosmetics_get_item_by_slug('backdrop-celestial-astrolabe');
        $this->assertNotNull($backdrop);
        $this->assertSame('profile_backdrop', $backdrop['category']);

        // Simulate prior off-by-one insert corruption (meta_json='0') and verify re-seed repairs it.
        $wpdb->update($items_tbl, ['meta_json' => '0', 'currency_type' => '0'], ['id' => (int) $item['id']]);
        hw_cosmetics_seed_catalog(true);
        $repaired = hw_cosmetics_get_item_by_slug('cathedral-rose-mosaic');
        $this->assertSame('assets/cosmetics/frames/cathedral-rose-mosaic.webp', $repaired['meta']['asset_path'] ?? '');
        $this->assertNotEmpty($repaired['frame_url']);
        $this->assertSame('none', $repaired['currency_type']);
    }

    public function test_v3_part_toggles_and_tile_style_overrides(): void {
        $cats = hw_cosmetics_categories();
        $this->assertContains('container_style', $cats);
        $this->assertContains('interaction_fx', $cats);
        $this->assertNotContains('action_fx', $cats);

        $bad = hw_cosmetics_toggle_part($this->user_id, 'interaction_fx', 'not_a_part', false);
        $this->assertFalse($bad['ok']);

        $ok = hw_cosmetics_toggle_part($this->user_id, 'interaction_fx', 'typing_fx', false);
        $this->assertTrue($ok['ok']);
        $prefs = hw_cosmetics_part_prefs_get($this->user_id);
        $this->assertFalse($prefs['parts']['interaction_fx']['typing_fx']);

        $tile_item = hw_cosmetics_get_item_by_slug('container-pastel-cliffs');
        $this->assertNotNull($tile_item);
        // Unowned Wisp-priced container style must be rejected until owned.
        $unowned = hw_cosmetics_set_tile_style($this->user_id, 'favorites', (int) $tile_item['id']);
        $this->assertFalse($unowned['ok']);
        hw_cosmetics_grant($this->user_id, (int) $tile_item['id'], 'test_setup');
        $set = hw_cosmetics_set_tile_style($this->user_id, 'favorites', (int) $tile_item['id']);
        $this->assertTrue($set['ok']);
        $prefs2 = hw_cosmetics_part_prefs_get($this->user_id);
        $this->assertSame((int) $tile_item['id'], (int) ($prefs2['tiles']['favorites'] ?? 0));

        $bad_box = hw_cosmetics_set_tile_style($this->user_id, 'evil_box', (int) $tile_item['id']);
        $this->assertFalse($bad_box['ok']);

        $cleared = hw_cosmetics_set_tile_style($this->user_id, 'favorites', 0);
        $this->assertTrue($cleared['ok']);
        $this->assertArrayNotHasKey('favorites', hw_cosmetics_part_prefs_get($this->user_id)['tiles']);
    }

    public function test_shop_lists_purchase_and_earned_items(): void {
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

    public function test_cosmetics_video_and_alpha_video_media_resolver(): void {
        $theme_uri = trailingslashit((string) get_stylesheet_directory_uri());
        $theme_dir = trailingslashit((string) get_stylesheet_directory());

        // 1. Existing backdrop MP4 sibling (first-hearth.webp -> first-hearth.mp4)
        $fh_webp = $theme_uri . 'assets/cosmetics/backdrops/first-hearth.webp?v=123';
        $sources = hw_cosmetics_resolve_media_sources($fh_webp, false);
        if (is_readable($theme_dir . 'assets/cosmetics/backdrops/first-hearth.mp4')) {
            $this->assertTrue($sources['has_video']);
            $this->assertStringContainsString('first-hearth.mp4', $sources['mp4']);
            $tag = hw_cosmetics_render_media_tag($fh_webp, [
                'alpha' => false,
                'class' => 'steam-bg-media',
                'video_class' => 'steam-bg-media--video',
                'width' => 1920,
                'height' => 1080,
            ]);
            $this->assertStringContainsString('<video ', $tag);
            $this->assertStringContainsString('type="video/mp4"', $tag);
            $this->assertStringContainsString('poster=', $tag);
            $this->assertStringContainsString('data-hw-cos-video="1"', $tag);
        }

        // 2. Fallback to <img> when no video siblings exist
        $fallback_url = $theme_uri . 'assets/cosmetics/frames/cathedral-rose-mosaic.webp';
        $fallback_tag = hw_cosmetics_render_media_tag($fallback_url, [
            'alpha' => true,
            'class' => 'hw-cosmetic-frame__img',
            'width' => 160,
            'height' => 160,
        ]);
        $this->assertStringStartsWith('<img ', $fallback_tag);
        $this->assertStringContainsString('cathedral-rose-mosaic.webp', $fallback_tag);

        // 3. Alpha video frame resolution (.mov hvc1 + .webm vp9) with temporary fixtures
        $tmp_base = $theme_dir . 'assets/cosmetics/frames/_phpunit-alpha-probe';
        $tmp_files = [$tmp_base . '.webp', $tmp_base . '.webm', $tmp_base . '.mov'];
        try {
            foreach ($tmp_files as $f) {
                file_put_contents($f, 'probe');
            }
            $probe_url = $theme_uri . 'assets/cosmetics/frames/_phpunit-alpha-probe.webp';
            $alpha_src = hw_cosmetics_resolve_media_sources($probe_url, true);
            $this->assertTrue($alpha_src['has_video']);
            $this->assertStringContainsString('_phpunit-alpha-probe.mov', $alpha_src['mov']);
            $this->assertStringContainsString('_phpunit-alpha-probe.webm', $alpha_src['webm']);

            $alpha_tag = hw_cosmetics_render_media_tag($probe_url, [
                'alpha' => true,
                'class' => 'hw-cosmetic-frame__img',
                'hover_play' => true,
            ]);
            $this->assertStringContainsString('<video ', $alpha_tag);
            $this->assertStringContainsString('data-hw-cos-alpha="1"', $alpha_tag);
            $this->assertStringContainsString('data-hw-cos-hover-play="1"', $alpha_tag);
            $this->assertStringNotContainsString(' autoplay ', $alpha_tag);
            $this->assertStringContainsString('codecs="hvc1"', $alpha_tag);
            $this->assertStringContainsString('codecs="vp9"', $alpha_tag);
        } finally {
            foreach ($tmp_files as $f) {
                if (file_exists($f)) {
                    @unlink($f);
                }
            }
        }
    }
}
