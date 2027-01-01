<?php

use Brain\Monkey\Functions;

/**
 * Unit verification for System 10 Dual-Track RPG / Progression hardening:
 * - Role-personalized rotating daily/weekly quests (pure readers never get publish_chapter)
 * - Non-destructive pending unlock peek & selective POST ack
 * - Evening streak-at-risk nudge window math
 * - Commons Trust isolation from Weekly Prompt popularity
 * - Wanderer / Emberwright naming, Legendary bundle profile mapping, and public-only Craft Studies leaderboard
 */
final class ProgressionHardeningTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteProgression.php');
        self::require_module('HearthWriteStreaks.php');
        self::require_module('HearthWriteCommunityReputation.php');
    }

    protected function set_up() {
        parent::set_up();
        Functions\when('sanitize_key')->alias(static function ($value) {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $value));
        });
        Functions\when('__')->returnArg(1);
        Functions\when('absint')->alias(static function ($v) {
            return abs((int) $v);
        });
    }

    public function test_pure_reader_rotating_quests_never_include_publish_chapter(): void {
        for ($d = 1; $d <= 14; $d++) {
            $day = sprintf('2026-12-%02d', $d);
            $week = sprintf('2026%02d', 40 + $d);
            $sel = hw_progression_select_rotating_quests('reader', $day, $week);
            $this->assertContains('read_chapter', $sel['daily']);
            $this->assertCount(3, $sel['daily']);
            $this->assertCount(4, $sel['weekly']);
            $this->assertNotContains('publish_chapter', $sel['daily']);
            $this->assertNotContains('publish_chapter', $sel['weekly']);
            $this->assertNotContains('craft_study', $sel['weekly']);
        }
    }

    public function test_active_author_rotating_quests_include_publish_and_rotate_across_weeks(): void {
        $w1 = hw_progression_select_rotating_quests('author', '2026-12-01', '202649');
        $w2 = hw_progression_select_rotating_quests('author', '2026-12-08', '202650');
        $this->assertContains('publish_chapter', $w1['weekly']);
        $this->assertContains('publish_chapter', $w2['weekly']);
        $this->assertCount(3, $w1['daily']);
        $this->assertCount(4, $w1['weekly']);
        $this->assertNotSame($w1['weekly'], $w2['weekly']);
    }

    public function test_pending_unlocks_peek_is_non_destructive_and_ack_is_selective(): void {
        $store = [
            'hw_progression_pending_unlocks' => [
                ['type' => 'badge', 'family' => 'reader_chapters', 'tier' => 1, 'title' => 'Chapter Path', 'metal' => 'Bronze', 'track' => 'reader', 'at' => 100],
                ['type' => 'rank_up', 'family' => 'rank_author', 'tier' => 2, 'title' => 'Storyteller', 'metal' => 'Emberwright Rank', 'track' => 'author', 'at' => 101],
            ],
        ];
        Functions\when('get_user_meta')->alias(static function ($uid, $key, $single = false) use (&$store) {
            unset($uid, $single);
            return $store[$key] ?? '';
        });
        Functions\when('update_user_meta')->alias(static function ($uid, $key, $val) use (&$store) {
            unset($uid);
            $store[$key] = $val;
            return true;
        });
        Functions\when('delete_user_meta')->alias(static function ($uid, $key) use (&$store) {
            unset($uid);
            unset($store[$key]);
            return true;
        });

        $peek1 = hw_progression_peek_pending_unlocks(42);
        $peek2 = hw_progression_peek_pending_unlocks(42);
        $this->assertCount(2, $peek1);
        $this->assertCount(2, $peek2);
        $this->assertSame('Wanderer', $peek1[0]['track_label']);
        $this->assertSame('Emberwright', $peek1[1]['track_label']);

        $remaining = hw_progression_ack_pending_unlocks(42, [$peek1[0]['key']]);
        $this->assertCount(1, $remaining);
        $this->assertSame('rank_up:rank_author:2', $remaining[0]['key']);

        $afterAll = hw_progression_ack_pending_unlocks(42, []);
        $this->assertSame([], $afterAll);
        $this->assertArrayNotHasKey('hw_progression_pending_unlocks', $store);
    }

    public function test_evening_streak_nudge_window_matches_three_hours_before_midnight(): void {
        $tz = new DateTimeZone('America/New_York');
        $this->assertFalse(hw_streak_is_evening_nudge_window(new DateTimeImmutable('2026-12-14 20:59:59', $tz)));
        $this->assertTrue(hw_streak_is_evening_nudge_window(new DateTimeImmutable('2026-12-14 21:00:00', $tz)));
        $this->assertTrue(hw_streak_is_evening_nudge_window(new DateTimeImmutable('2026-12-14 21:45:00', $tz)));
        $this->assertFalse(hw_streak_is_evening_nudge_window(new DateTimeImmutable('2026-12-14 22:00:00', $tz)));
    }

    public function test_arena_participation_bonus_is_isolated_from_commons_trust(): void {
        $this->assertSame(0, hw_community_trust_arena_participation_bonus(123));
    }

    public function test_profile_render_maps_five_legendary_bundles_and_has_no_get_writes(): void {
        $root = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        $profile_src = (string) file_get_contents($root . '/profile-rpg/HearthWriteProfileRender.php');
        foreach (['sakura-shrine', 'astral-orrery', 'neon-signal-1989', 'tiffany-conservatory', 'kintsugi-ink-ember'] as $pack) {
            $this->assertStringContainsString("'" . $pack . "'", $profile_src);
        }
        $this->assertStringNotContainsString('hw_embers_try_daily_visit_grant(', $profile_src);
        $this->assertStringNotContainsString('hw_progression_consume_pending_unlocks(', $profile_src);
        $this->assertStringNotContainsString('data-pending="[]"', $profile_src);
        $this->assertStringNotContainsString('Hearthside', $profile_src);
        $this->assertStringNotContainsString('Hearthwright', $profile_src);
    }

    public function test_lds_leaderboard_filters_is_public_and_honors_opt_out(): void {
        $root = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        $lds_src = (string) file_get_contents($root . '/profile-rpg/HearthWriteLdsStudiesHandlers.php');
        $this->assertStringContainsString('WHERE is_public = 1', $lds_src);
        $this->assertStringContainsString('hw_progression_is_leaderboard_opted_out', $lds_src);
        $this->assertStringContainsString('wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP)', $lds_src);

        $studio_src = (string) file_get_contents($root . '/profile-rpg/HearthWriteStudioActivitiesHandlers.php');
        $this->assertStringContainsString('hw_progression_is_leaderboard_opted_out', $studio_src);
        $this->assertStringContainsString('wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP)', $studio_src);
    }

    public function test_progression_render_standardized_to_wanderer_and_emberwright(): void {
        $root = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        $render_src = (string) file_get_contents($root . '/profile-rpg/HearthWriteProgressionRender.php');
        $this->assertStringNotContainsString('Hearthside', $render_src);
        $this->assertStringNotContainsString('Hearthwright', $render_src);
        $this->assertStringContainsString('querySelectorAll', $render_src);
    }
}
