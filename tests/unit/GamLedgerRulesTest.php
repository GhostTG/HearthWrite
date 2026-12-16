<?php

use Brain\Monkey\Functions;

/**
 * Pure rules verification for Gamification v4 ledger catalog, class separation,
 * daily track/reason caps, and 7-day anti-demotion grace window.
 */
final class GamLedgerRulesTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteProgression.php');
    }

    protected function set_up() {
        parent::set_up();
        Functions\when('sanitize_key')->alias(static function ($value) {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $value));
        });
    }

    public function test_daily_track_caps_match_v4_spec(): void {
        $this->assertSame(200, hw_progression_daily_cap('reader'));
        $this->assertSame(250, hw_progression_daily_cap('author'));
    }

    public function test_award_class_separation_activity_vs_lifetime(): void {
        $read = hw_gam_classify_award('read_chapter');
        $this->assertSame('activity', $read['class']);
        $this->assertSame(120, $read['daily_cap']);

        $publish = hw_gam_classify_award('chapter_publish');
        $this->assertSame('activity', $publish['class']);
        $this->assertSame(90, $publish['daily_cap']);

        $badge = hw_gam_classify_award('badge_reader_chapters');
        $this->assertSame('lifetime', $badge['class']);
        $this->assertSame(0, $badge['daily_cap']);

        $lds = hw_gam_classify_award('craft_study_pass');
        $this->assertSame('lifetime', $lds['class']);
        $this->assertSame(0, $lds['daily_cap']);

        $studioFirst = hw_gam_classify_award('studio_activity_first');
        $this->assertSame('lifetime', $studioFirst['class']);

        $studioWeekly = hw_gam_classify_award('studio_activity_weekly');
        $this->assertSame('activity', $studioWeekly['class']);
        $this->assertSame(8, $studioWeekly['daily_cap']);
    }

    public function test_anti_demotion_grace_window_is_seven_days(): void {
        $now = 1765700000;
        // Displayed for 3 days -> may demote on reversal
        $this->assertFalse(hw_gam_should_preserve_tier(3, 2, $now - (3 * 86400), $now, false));
        // Displayed for 8 days -> preserved on normal reversal
        $this->assertTrue(hw_gam_should_preserve_tier(3, 2, $now - (8 * 86400), $now, false));
        // Fraud reset (force_demote = true) -> always demotes
        $this->assertFalse(hw_gam_should_preserve_tier(3, 2, $now - (30 * 86400), $now, true));
        // Promotion -> never preserved as old tier
        $this->assertFalse(hw_gam_should_preserve_tier(2, 3, $now - (30 * 86400), $now, false));
    }

    public function test_paid_touchpoint_firewall_in_streaks_module(): void {
        $src = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteStreaks.php'
        );
        preg_match_all('/hw_(?:wisps|embers)_spend\s*\([^;]+;/', $src, $matches);
        $this->assertNotEmpty($matches[0]);
        foreach ($matches[0] as $call) {
            $this->assertStringContainsString("'streak_freeze_purchase'", $call);
        }
    }
}
