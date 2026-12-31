<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class CosmeticsV3Test extends TestCase {
    private static string $themeDir;

    public static function setUpBeforeClass(): void {
        self::$themeDir = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child';
    }

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when('__')->returnArg(1);
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('sanitize_key')->alias(static fn($s): string => strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $s)));
        Functions\when('sanitize_html_class')->alias(static fn($s): string => (string) preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $s));
        Functions\when('esc_attr')->alias(static fn($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'));
        Functions\when('esc_url')->alias(static fn($s): string => (string) $s);
        Functions\when('esc_url_raw')->alias(static fn($s): string => (string) $s);
        Functions\when('trailingslashit')->alias(static fn($s): string => rtrim((string) $s, '/\\') . '/');
        Functions\when('get_stylesheet_directory_uri')->justReturn('https://hearthwrite.test/wp-content/themes/kadence-child');
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        Functions\when('add_shortcode')->justReturn(true);

        require_once self::$themeDir . '/PHP/profile-rpg/HearthWriteCosmeticsExtras.php';
        require_once self::$themeDir . '/PHP/profile-rpg/HearthWriteCosmeticPacks.php';
        require_once self::$themeDir . '/PHP/profile-rpg/HearthWriteCosmeticsLoadout.php';
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_pack_proration_subtracts_owned_pieces_with_20pct_floor_and_premium_discount(): void {
        // No owned pieces, no premium
        $base = hw_cosmetics_compute_prorated_pack_price(1500, 0, false);
        $this->assertSame(1500, $base['catalog_price']);
        $this->assertSame(1500, $base['prorated_price']);
        $this->assertSame(1500, $base['final_price']);
        $this->assertFalse($base['is_prorated']);
        $this->assertFalse($base['premium_discount']);

        // Owned 600 Embers of pieces -> 900 prorated; with 10% Premium -> 810
        $partial = hw_cosmetics_compute_prorated_pack_price(1500, 600, true);
        $this->assertSame(900, $partial['prorated_price']);
        $this->assertSame(810, $partial['final_price']);
        $this->assertTrue($partial['is_prorated']);
        $this->assertTrue($partial['premium_discount']);

        // Owned >= 100% of bundle price -> 20% minimum floor (300 Embers)
        $floored = hw_cosmetics_compute_prorated_pack_price(1500, 2200, false);
        $this->assertSame(300, $floored['prorated_price']);
        $this->assertSame(300, $floored['final_price']);
        $this->assertTrue($floored['is_prorated']);
    }

    public function test_paid_wisp_and_legendary_packs_are_not_owned_by_default(): void {
        $catalog = hw_cosmetic_packs_catalog();

        $legendary = [
            'sakura-shrine',
            'astral-orrery',
            'neon-signal-1989',
            'tiffany-conservatory',
            'kintsugi-ink-ember',
        ];
        foreach ($legendary as $pid) {
            $this->assertArrayHasKey($pid, $catalog);
            $this->assertSame('real_money', $catalog[$pid]['currency_type'] ?? null, "Legendary {$pid} must use real_money (Embers)");
            $this->assertSame(1500, (int) ($catalog[$pid]['price'] ?? 0), "Legendary {$pid} must cost 1500 Embers");
            $this->assertFalse((bool) ($catalog[$pid]['owned_by_default'] ?? true), "Legendary {$pid} must not be owned_by_default");
        }

        $wispPacks = [
            'cozy-meadow' => 3200,
            'pastel-cliffs' => 3200,
            'botanical-herbarium' => 3200,
            'pixel-dusk' => 6000,
            'celestial-astrolabe' => 6000,
            'neon-outrun' => 6000,
            'gothic-ash' => 6000,
        ];
        foreach ($wispPacks as $pid => $expectedPrice) {
            $this->assertArrayHasKey($pid, $catalog);
            $this->assertSame('site_currency', $catalog[$pid]['currency_type'] ?? null, "Wisp pack {$pid} must use site_currency (Wisps)");
            $this->assertSame($expectedPrice, (int) ($catalog[$pid]['price'] ?? 0), "Wisp pack {$pid} price mismatch");
            $this->assertFalse((bool) ($catalog[$pid]['owned_by_default'] ?? true), "Wisp pack {$pid} must not be owned_by_default");
        }
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_reader_kit_context_returns_empty_for_guest_and_live_classes_for_equipped_user(): void {
        Functions\when('get_current_user_id')->justReturn(0);
        $guest = hw_cosmetics_reader_kit_context(0);
        $this->assertFalse($guest['active']);
        $this->assertSame('', $guest['wrapper_class']);
        $this->assertSame('', $guest['divider_html']);

        Functions\when('hw_cosmetics_equipped_map')->justReturn([
            'reader_kit' => [
                'slug' => 'sakura-shrine-reader-kit',
                'name' => 'Sakura Reader Kit',
                'image_url' => 'https://hearthwrite.test/dividers/sakura.svg',
                'meta' => ['style' => 'sakura', 'pixel_art' => true],
            ],
        ]);
        $active = hw_cosmetics_reader_kit_context(42);
        $this->assertTrue($active['active']);
        $this->assertSame('sakura', $active['style']);
        $this->assertStringContainsString('hw-has-reader-kit', $active['wrapper_class']);
        $this->assertStringContainsString('hw-reader-kit--sakura', $active['wrapper_class']);
        $this->assertStringContainsString('data-hw-reader-kit="sakura"', $active['wrapper_attrs']);
        $this->assertStringContainsString('hw-rd-kit-divider--sakura', $active['divider_html']);
        $this->assertStringContainsString('is-pixel', $active['divider_html']);
    }

    public function test_loadout_slot_defs_expose_v3_categories(): void {
        $groups = hw_cosmetics_loadout_slot_defs();
        $slotKeys = [];
        foreach ($groups as $g) {
            foreach ((array) ($g['slots'] ?? []) as $slot) {
                $slotKeys[] = (string) ($slot['key'] ?? '');
            }
        }
        foreach (['theme_pack', 'avatar_frame', 'nameplate_kit', 'profile_backdrop', 'container_style', 'shelf_style', 'spotlight_fx', 'interaction_fx', 'reader_kit'] as $required) {
            $this->assertContains($required, $slotKeys, "Missing v3 loadout slot {$required}");
        }
    }

    public function test_cosmetics_regressions_and_legendary_pack_css_tokens(): void {
        $cosmeticsPhp = (string) file_get_contents(self::$themeDir . '/PHP/profile-rpg/HearthWriteCosmetics.php');
        $perksPhp = (string) file_get_contents(self::$themeDir . '/PHP/monetization/HearthWritePremiumPerks.php');
        $ajaxPhp = (string) file_get_contents(self::$themeDir . '/PHP/profile-rpg/HearthWriteCosmeticsAjax.php');
        $packsCss = (string) file_get_contents(self::$themeDir . '/CSS/HearthWriteCosmeticPacks.css');
        $packsV3Css = (string) file_get_contents(self::$themeDir . '/CSS/HearthWriteCosmeticPacksV3.css');

        $this->assertStringNotContainsString('hw_cosmetics_grant_item', $cosmeticsPhp);
        $this->assertStringNotContainsString('hw_cosmetics_grant_item', $perksPhp);
        $this->assertStringContainsString('hw_cosmetics_refund_spend($user_id, $currency, $charge_price', $cosmeticsPhp);
        $this->assertStringContainsString("wp_ajax_nopriv_hw_cosmetics_shop", $ajaxPhp);
        $this->assertStringContainsString("wp_ajax_hw_cosmetics_gift", $ajaxPhp);

        $this->assertStringContainsString("HearthWriteCosmeticPacksV3.css", $packsCss);
        foreach (['sakura-shrine', 'astral-orrery', 'neon-signal-1989', 'tiffany-conservatory', 'kintsugi-ink-ember'] as $packId) {
            $this->assertStringContainsString('.hw-cosmetic-pack--' . $packId, $packsV3Css);
        }
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $packsV3Css, 'HearthWriteCosmeticPacksV3.css must not contain raw hex literals');
        $this->assertDoesNotMatchRegularExpression('/rgba?\s*\(/i', $packsV3Css, 'HearthWriteCosmeticPacksV3.css must not contain raw rgb()/rgba() literals');
        $this->assertStringNotContainsString('--hw-fe-', $packsV3Css, 'HearthWriteCosmeticPacksV3.css must not use retired --hw-fe-* tokens');
    }
}
