<?php

/**
 * Automated Gamification v4 Four-Pillar Separation Firewall Suite:
 * 1. gam_firewall: Discovery / Rankings / Ratings / CallingStanding never read XP, badges, streaks, or call hw_gam_*.
 * 2. gam_lds_firewall: Calling/Jobs, Monetization, and Solo Studio never write to hw_lds_evidence.
 * 3. gam_paid_touchpoint: Only allowed Embers/Wisps spend reason inside gamification modules is 'streak_freeze_purchase'.
 */
final class GamFirewallTest extends HearthwriteUnitTestCase {

    private function phpRoot(): string {
        return dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
    }

    public function test_gam_firewall_discovery_and_calling_isolated_from_xp_and_badges(): void {
        $root = $this->phpRoot();
        $files = array_merge(
            glob($root . '/discovery/*.php') ?: [],
            glob($root . '/content/HearthWriteCalling*.php') ?: [],
            [
                $root . '/story-reader/HearthWriteRatings.php',
                $root . '/story-reader/HearthWriteReviewStore.php',
            ]
        );
        $this->assertNotEmpty($files);

        $forbidden = [
            'hw_reader_xp',
            'hw_author_xp',
            'hw_reader_tier_slug',
            'hw_author_tier_slug',
            'hw_user_badges',
            'hw_streaks',
            'hw_gam_award(',
        ];

        foreach ($files as $path) {
            $this->assertFileIsReadable($path, 'Expected firewall-checked file to exist and be readable: ' . $path);
            $src = (string) file_get_contents($path);
            foreach ($forbidden as $token) {
                $this->assertStringNotContainsString(
                    $token,
                    $src,
                    basename($path) . ' must not reference ' . $token
                );
            }
        }
    }

    public function test_gam_lds_firewall_jobs_monetization_and_studio_cannot_write_lds_evidence(): void {
        $root = $this->phpRoot();
        $files = array_merge(
            glob($root . '/content/HearthWriteCalling*.php') ?: [],
            glob($root . '/monetization/*.php') ?: [],
            [
                $root . '/profile-rpg/HearthWriteStudioActivities.php',
                $root . '/profile-rpg/HearthWriteStudioActivitiesHandlers.php',
            ]
        );
        $this->assertNotEmpty($files);

        foreach ($files as $path) {
            $this->assertFileIsReadable($path, 'Expected LDS firewall file to exist and be readable: ' . $path);
            $src = (string) file_get_contents($path);
            $this->assertStringNotContainsString(
                'hw_lds_evidence',
                $src,
                basename($path) . ' must not touch hw_lds_evidence'
            );
        }
    }

    public function test_gam_paid_touchpoint_only_allows_streak_freeze_purchase(): void {
        $root = $this->phpRoot();
        $files = [
            $root . '/profile-rpg/HearthWriteProgression.php',
            $root . '/profile-rpg/HearthWriteProgressionRuntime.php',
            $root . '/profile-rpg/HearthWriteProgressionIcons.php',
            $root . '/profile-rpg/HearthWriteProgressionRender.php',
            $root . '/profile-rpg/HearthWriteStreaks.php',
            $root . '/profile-rpg/HearthWriteLdsStudies.php',
            $root . '/profile-rpg/HearthWriteLdsStudiesHandlers.php',
            $root . '/profile-rpg/HearthWriteStudioActivities.php',
            $root . '/profile-rpg/HearthWriteStudioActivitiesHandlers.php',
        ];

        foreach ($files as $path) {
            $this->assertFileIsReadable($path, 'Expected paid-touchpoint file to exist and be readable: ' . $path);
            $src = (string) file_get_contents($path);
            preg_match_all('/hw_(?:wisps|embers)_spend\s*\([^;]+;/', $src, $matches);
            foreach ($matches[0] as $call) {
                $this->assertStringContainsString(
                    "'streak_freeze_purchase'",
                    $call,
                    basename($path) . ' has unauthorized spend call: ' . $call
                );
            }
        }
    }
}
