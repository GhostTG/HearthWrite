<?php

use Brain\Monkey\Functions;

/**
 * Cover palette v2: OKLCH parity with hw_tokens.py, D5 chroma cap, contrast guards.
 */
final class CoverPaletteTest extends HearthwriteUnitTestCase {

    /** @var array<string,string> */
    private static $covers = [];

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteCoverPalette.php');
        require_once dirname(__DIR__) . '/fixtures/covers/make-fixtures.php';
        self::$covers = hw_cp_make_fixtures(sys_get_temp_dir() . '/hw-cp-p0-11');
    }

    public function test_oklch_matches_hw_tokens_golden_values(): void {
        $golden = [
            '#e8b266' => [0.797617, 0.112869, 74.3832],
            '#8f5410' => [0.503450, 0.108609, 62.6162],
            '#f6f0e2' => [0.956020, 0.019625, 87.5137],
            '#fff6e8' => [0.976382, 0.020841, 79.0971],
            '#cdb8ff' => [0.825002, 0.100393, 297.7373],
            '#6a3a9a' => [0.455686, 0.152269, 303.9959],
            '#9a2030' => [0.452463, 0.156643, 19.6035],
            '#1a7a78' => [0.527196, 0.083579, 192.7674],
        ];
        foreach ($golden as $hex => $expected) {
            $ok = hw_cp_srgb_to_oklch($hex);
            $this->assertNotNull($ok);
            $this->assertEqualsWithDelta($expected[0], $ok[0], 0.00002, $hex . ' L');
            $this->assertEqualsWithDelta($expected[1], $ok[1], 0.00002, $hex . ' C');
            $this->assertEqualsWithDelta($expected[2], $ok[2], 0.02, $hex . ' h');
            $this->assertSame($hex, hw_cp_oklch_to_srgb($ok[0], $ok[1], $ok[2]));
        }
    }

    public function test_contrast_matches_story_spec_checks(): void {
        $this->assertEqualsWithDelta(9.488, hw_cp_contrast('#e8b266', '#0a181a'), 0.01);
        $this->assertEqualsWithDelta(5.367, hw_cp_contrast('#8f5410', '#f6f0e2'), 0.01);
        $this->assertEqualsWithDelta(5.692, hw_cp_contrast('#fff6e8', '#8f5410'), 0.01);
        $this->assertGreaterThan(9.4, hw_cp_contrast('#e8b266', '#0a181a'));
        $this->assertGreaterThan(4.5, hw_cp_contrast('#8f5410', '#f6f0e2'));
        $this->assertGreaterThan(4.5, hw_cp_contrast('#fff6e8', '#8f5410'));
    }

    public function test_pack_fallbacks_satisfy_the_guards(): void {
        foreach (hw_cp_pack_keys() as $key) {
            $pack = hw_cp_pack_fallback($key);
            $glow = hw_cp_mix($pack['bg'], $pack['tint'], 0.14);
            $this->assertGreaterThanOrEqual(7.0, hw_cp_contrast($pack['text'], $pack['bg']), $key . ' text');
            $this->assertGreaterThanOrEqual(4.5, hw_cp_contrast($pack['accent'], $pack['bg']), $key . ' accent');
            $this->assertGreaterThanOrEqual(4.5, hw_cp_contrast($pack['accent'], $glow), $key . ' glow');
            $this->assertGreaterThanOrEqual(4.5, hw_cp_contrast($pack['on_accent'], $pack['accent']), $key . ' on-accent');
        }
    }

    public function test_d5_caps_violet_and_the_moon_glow(): void {
        $moon = hw_cp_srgb_to_oklch('#cdb8ff');
        $this->assertNotNull($moon);
        $this->assertGreaterThan(0.04, $moon[1]);
        $capped = hw_cp_srgb_to_oklch(hw_cp_moon_glow());
        $this->assertNotNull($capped);
        $this->assertLessThanOrEqual(0.04, $capped[1]);
        $this->assertGreaterThanOrEqual(280.0, $capped[2]);
        $this->assertLessThanOrEqual(330.0, $capped[2]);
        $this->assertNotSame('#cdb8ff', hw_cp_moon_glow());

        $violet = hw_cover_palette_compute(self::$covers['violet']);
        $this->assertNotNull($violet['tint']);
        $this->assertNotNull($violet['hue']);
        $this->assertGreaterThanOrEqual(280, $violet['hue']);
        $this->assertLessThanOrEqual(330, $violet['hue']);
        $this->assertNotNull($violet['chroma']);
        $this->assertLessThanOrEqual(0.04, $violet['chroma']);
        foreach (hw_cp_pack_keys() as $key) {
            $this->assertNull($violet['accents'][$key], $key);
            $this->assertNull($violet['on_accents'][$key], $key);
        }
    }

    public function test_hue_policy_filter_can_change_the_cap(): void {
        Functions\when('apply_filters')->alias(static function ($hook, $policy) {
            if ($hook !== 'hw_cover_palette_hue_policy') {
                return $policy;
            }
            $policy['bands'][0]['max_chroma'] = 0.0;
            return $policy;
        });
        $capped = hw_cp_srgb_to_oklch(hw_cp_policy_color('#6a3a9a'));
        $this->assertNotNull($capped);
        $this->assertEqualsWithDelta(0.0, $capped[1], 0.0001);
    }

    public function test_missing_cover_is_all_pack_fallbacks(): void {
        $missing = hw_cover_palette_compute(sys_get_temp_dir() . '/hw-cp-no-such-cover.png');
        $this->assertSame(2, $missing['v']);
        $this->assertNull($missing['tint']);
        $this->assertNull($missing['hue']);
        $this->assertNull($missing['bg_dark']);
        $this->assertNull($missing['bg_light']);
        foreach (hw_cp_pack_keys() as $key) {
            $this->assertNull($missing['accents'][$key]);
        }
        $this->assertNull(hw_cover_palette_compute(0)['tint']);
    }

    public function test_greyscale_has_no_tint_and_chromatic_fixtures_do(): void {
        $grey = hw_cover_palette_compute(self::$covers['greyscale']);
        $this->assertNull($grey['tint']);
        $this->assertNull($grey['accents']['ember_dark']);

        $dark = hw_cover_palette_compute(self::$covers['very-dark']);
        $this->assertNotNull($dark['tint']);
        $this->assertNotNull($dark['chroma']);
        $this->assertGreaterThanOrEqual(0.06, $dark['chroma']);

        $bright = hw_cover_palette_compute(self::$covers['very-bright']);
        $this->assertNotNull($bright['tint']);
        $ok = hw_cp_srgb_to_oklch($bright['tint']);
        $this->assertNotNull($ok);
        $this->assertGreaterThanOrEqual(0.38, $ok[0]);
        $this->assertLessThanOrEqual(0.55, $ok[0]);

        $crimson = hw_cover_palette_compute(self::$covers['crimson']);
        $this->assertNotNull($crimson['accent_hue']);
        $this->assertGreaterThan(32, $crimson['accent_hue']);
        $this->assertLessThan(50, $crimson['accent_hue']);
    }

    public function test_fixtures_are_deterministic_guarded_and_fast(): void {
        foreach (self::$covers as $name => $path) {
            $started = microtime(true);
            $once = hw_cover_palette_compute($path);
            $elapsed = microtime(true) - $started;
            $twice = hw_cover_palette_compute($path);
            $this->assertSame($once, $twice, $name);
            $this->assertLessThan(0.15, $elapsed, $name . ' took ' . $elapsed);
            $this->assertFixtureGuards($name, $once);
        }
    }

    public function test_two_tone_uses_a_second_cluster_for_the_accent(): void {
        $palette = hw_cover_palette_compute(self::$covers['two-tone']);
        $this->assertNotNull($palette['hue']);
        $this->assertNotNull($palette['accent_hue']);
        $delta = abs($palette['hue'] - $palette['accent_hue']);
        $delta = min($delta, 360 - $delta);
        $this->assertGreaterThan(30, $delta);
    }

    public function test_kmeans_is_seeded_and_sorted_by_population(): void {
        $px = [];
        for ($i = 0; $i < 30; $i++) {
            $px[] = [0.40, 0.02, 0.01];
        }
        for ($i = 0; $i < 10; $i++) {
            $px[] = [0.70, -0.04, 0.08];
        }
        $a = hw_cp_kmeans($px, 2);
        $b = hw_cp_kmeans(array_reverse($px), 2);
        $this->assertCount(2, $a);
        $this->assertSame($a, $b);
        $this->assertGreaterThan($a[1][3], $a[0][3]);
        $this->assertEqualsWithDelta(0.40, $a[0][0], 0.02);
    }

    public function test_thumbnail_meta_on_a_story_schedules_one_event(): void {
        Functions\when('get_post_type')->justReturn('story');
        Functions\when('wp_next_scheduled')->justReturn(false);
        $scheduled = null;
        Functions\when('wp_schedule_single_event')->alias(static function ($when, $hook, $args) use (&$scheduled) {
            $scheduled = [$when, $hook, $args];
            return true;
        });

        hw_cp_on_cover_meta_changed(9, 42, '_thumbnail_id', 100);

        $this->assertIsArray($scheduled);
        $this->assertEqualsWithDelta(time() + 5, $scheduled[0], 2);
        $this->assertSame('hw_cover_palette_compute_event', $scheduled[1]);
        $this->assertSame([42], $scheduled[2]);
    }

    public function test_a_pending_event_is_not_scheduled_again(): void {
        Functions\when('get_post_type')->justReturn('story');
        Functions\when('wp_next_scheduled')->justReturn(time() + 3);
        Functions\expect('wp_schedule_single_event')->never();

        hw_cp_on_cover_meta_changed(9, 42, '_thumbnail_id', 100);
        $this->assertFalse(hw_cp_schedule_palette(42));
    }

    public function test_palette_meta_itself_does_not_schedule(): void {
        Functions\expect('wp_schedule_single_event')->never();
        Functions\expect('get_post_type')->never();

        hw_cp_on_cover_meta_changed(1, 42, 'hw_cover_palette', '{}');
        $this->assertFalse(hw_cp_cover_meta_targets_story(42, 'hw_cover_palette'));
    }

    public function test_a_non_story_thumbnail_does_not_schedule(): void {
        Functions\when('get_post_type')->justReturn('post');
        Functions\expect('wp_schedule_single_event')->never();

        hw_cp_on_cover_meta_changed([4, 5], 77, '_thumbnail_id', '');
        $this->assertFalse(hw_cp_cover_meta_targets_story(77, '_thumbnail_id'));
    }

    public function test_missing_cover_writes_empty_v2_meta(): void {
        Functions\when('get_post_type')->justReturn('story');
        Functions\when('get_post_thumbnail_id')->justReturn(0);
        Functions\when('get_post_meta')->justReturn('');
        $written = null;
        Functions\when('update_post_meta')->alias(static function ($id, $key, $value) use (&$written) {
            $written = [$id, $key, $value];
            return true;
        });

        hw_cover_palette_run_scheduled('42');

        $this->assertNotNull($written);
        $this->assertSame(42, $written[0]);
        $this->assertSame('hw_cover_palette', $written[1]);
        $decoded = json_decode((string) $written[2], true);
        $this->assertIsArray($decoded);
        $this->assertSame(2, $decoded['v']);
        $this->assertNull($decoded['tint']);
        $this->assertNull($decoded['accents']['ember_dark']);
    }

    public function test_backfill_dry_run_lists_stories_and_writes_nothing(): void {
        Functions\expect('update_post_meta')->never();
        Functions\expect('get_post_thumbnail_id')->never();

        $result = hw_cover_palette_backfill_ids([11, 0, '12'], false);

        $this->assertTrue($result['dry_run']);
        $this->assertSame([11, 12], $result['listed']);
        $this->assertSame(0, $result['written']);
    }

    public function test_backfill_execute_writes_and_live_host_is_production(): void {
        Functions\when('get_post_type')->justReturn('story');
        Functions\when('get_post_thumbnail_id')->justReturn(0);
        Functions\when('get_post_meta')->justReturn('');
        $writes = 0;
        Functions\when('update_post_meta')->alias(static function () use (&$writes) {
            $writes++;
            return true;
        });

        $result = hw_cover_palette_backfill_ids([3], true);

        $this->assertFalse($result['dry_run']);
        $this->assertSame(1, $result['written']);
        $this->assertSame(1, $writes);
        $this->assertTrue(hw_cp_backfill_is_production('https://hearthwrite.com/'));
        $this->assertTrue(hw_cp_backfill_is_production('https://www.hearthwrite.com/a'));
        $this->assertFalse(hw_cp_backfill_is_production('http://localhost/WordPressWebsite/'));
        $this->assertFalse(hw_cp_backfill_is_production(''));
    }

    /**
     * @param array{v:int,hue:?int,chroma:?float,tint:?string,bg_dark:?string,bg_light:?string,accent_hue:?int,accents:array<string,?string>,on_accents:array<string,?string>} $palette
     */
    private function assertFixtureGuards(string $name, array $palette): void {
        $this->assertSame(2, $palette['v'], $name);
        foreach (hw_cp_pack_keys() as $key) {
            $pack = hw_cp_pack_fallback($key);
            if ($key === 'ember_dark') {
                $bg = $palette['bg_dark'] ?? $pack['bg'];
            } elseif ($key === 'ember_light') {
                $bg = $palette['bg_light'] ?? $pack['bg'];
            } else {
                $bg = $pack['bg'];
            }
            $tint = $palette['tint'] ?? $pack['tint'];
            $accent = $palette['accents'][$key] ?? $pack['accent'];
            $on = $palette['on_accents'][$key] ?? $pack['on_accent'];
            $where = $name . '/' . $key;
            $this->assertGreaterThanOrEqual(7.0, hw_cp_contrast($pack['text'], $bg), $where . ' text ' . hw_cp_contrast($pack['text'], $bg));
            $this->assertGreaterThanOrEqual(4.5, hw_cp_contrast($accent, $bg), $where . ' accent');
            $this->assertGreaterThanOrEqual(4.5, hw_cp_contrast($accent, hw_cp_mix($bg, $tint, 0.14)), $where . ' glow');
            $this->assertGreaterThanOrEqual(4.5, hw_cp_contrast($on, $accent), $where . ' on-accent');
        }
    }
}
