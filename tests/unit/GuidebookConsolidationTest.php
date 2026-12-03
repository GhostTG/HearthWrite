<?php

/**
 * Guidebook consolidation + Strongest Fans wiring + N&N 90-day gate.
 */
final class GuidebookConsolidationTest extends HearthwriteUnitTestCase {

    private static function theme_php(string $basename): string {
        $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/' . $basename;
        if (!is_readable($path)) {
            self::fail('Module not readable: ' . $basename);
        }
        return (string) file_get_contents($path);
    }

    public function test_retired_launch_redirect_map_targets_guidebook_topics(): void {
        $src = self::theme_php('HearthWriteLaunchPages.php');
        $this->assertStringContainsString("function hw_launch_retired_slug_redirects()", $src);
        $this->assertStringContainsString("'how-rankings-work'", $src);
        $this->assertStringContainsString("'migrate-from-royal-road'", $src);
        $this->assertStringContainsString('how-discovery-decides', $src);
        $this->assertStringContainsString('importing-a-story', $src);
        $this->assertStringContainsString("add_action('template_redirect', 'hw_launch_retired_slug_redirect', 0)", $src);
    }

    public function test_retired_launch_shortcodes_and_auto_create_removed(): void {
        $src = self::theme_php('HearthWriteLaunchPages.php');
        $this->assertStringNotContainsString("add_shortcode('hearthwrite_rankings_methodology'", $src);
        $this->assertStringNotContainsString("add_shortcode('hearthwrite_migrate_rr'", $src);
        $this->assertStringNotContainsString("'how-rankings-work' => [", $src);
        $this->assertStringNotContainsString("'migrate-from-royal-road' => [", $src);
        $this->assertStringContainsString("'originality' => [", $src);
        $this->assertStringContainsString("add_shortcode('hearthwrite_originality'", $src);
    }

    public function test_explore_new_noteworthy_uses_score_meta(): void {
        $src = self::theme_php('HearthWriteExplore.php');
        $this->assertStringContainsString("'meta_key' => 'hw_new_noteworthy_score'", $src);
        $this->assertStringContainsString('hw_explore_apply_new_noteworthy_age_gate', $src);
        $this->assertStringNotContainsString("'new' => ['orderby' => 'date', 'order' => 'DESC']", $src);
    }

    public function test_guidebook_seed_drops_retired_public_page_links(): void {
        $src = self::theme_php('HearthWriteGuidebookSeed.php');
        $discovery = self::theme_php('HearthWriteGuidebookSeedDiscovery.php');
        $this->assertStringNotContainsString('/how-rankings-work/', $src);
        $this->assertStringNotContainsString('/how-rankings-work/', $discovery);
        $this->assertStringNotContainsString('Short public page', $src . $discovery);
        $this->assertStringNotContainsString('Public summary page', $src . $discovery);
        $this->assertStringContainsString('HearthWriteGuidebookSeedDiscovery.php', $src);
        $this->assertStringContainsString("'slug' => 'how-discovery-decides'", $discovery);
        $this->assertStringContainsString("'slug' => 'new-noteworthy'", $discovery);
        $this->assertStringContainsString("'slug' => 'strongest-fans'", $discovery);
        $this->assertStringContainsString('~55-day half-life', $discovery);
        $this->assertStringContainsString('paid Embers', $discovery);
        $this->assertStringContainsString('90 days', $discovery);
        $this->assertStringNotContainsString('365 days', $discovery);
        $this->assertStringNotContainsString('120 days', $discovery);
    }

    public function test_shared_new_noteworthy_age_helper_is_ninety_days(): void {
        $src = self::theme_php('HearthWriteDiscoveryHelpers.php');
        $this->assertStringContainsString('function hw_new_noteworthy_shelf_max_age_days()', $src);
        $this->assertStringContainsString("apply_filters('hw_new_noteworthy_shelf_max_age_days', 90)", $src);
        $this->assertStringNotContainsString("apply_filters('hw_new_noteworthy_shelf_max_age_days', 120)", $src);
        $this->assertStringContainsString('function hw_explore_apply_new_noteworthy_age_gate', $src);
        $rankings = self::theme_php('HearthWriteRankings.php');
        $this->assertStringContainsString('not publish cadence', $rankings);
    }

    public function test_new_noteworthy_fallback_uses_shared_max_age_not_365(): void {
        $src = self::theme_php('HearthWriteCollectionsSnapshot.php');
        $this->assertStringContainsString('hw_new_noteworthy_shelf_max_age_days', $src);
        $this->assertStringNotContainsString('if ($age > 365)', $src);
        $this->assertStringNotContainsString('(365 - $age) / 365', $src);
    }

    public function test_strongest_fans_snapshot_key_wired_on_archive_and_hub(): void {
        $archive = self::theme_php('HearthWriteCollections.php');
        $this->assertStringContainsString("'strongest-fans' => [", $archive);
        $this->assertStringContainsString("'snapshot_key' => 'strongest_fandom_ids'", $archive);
        $this->assertStringContainsString("'fandom' => 'strongest-fans'", $archive);
        $this->assertStringNotContainsString("'fandom' => 'trending'", $archive);

        $react = self::theme_php('HearthWriteCollectionsReact.php');
        $this->assertStringContainsString("'id' => 'strongest_fans'", $react);
        $this->assertMatchesRegularExpression(
            "/'id'\\s*=>\\s*'strongest_fans'[\\s\\S]{0,400}'snapshot_key'\\s*=>\\s*'strongest_fandom_ids'/",
            $react
        );

        // Batch 2 locked Collections hub omits Strongest Fans (archive + React registry stay wired).
        $h3 = self::theme_php('HearthWriteCollectionsH3.php');
        $this->assertStringNotContainsString("\$def('strongest_fans'", $h3);
        $this->assertStringContainsString('Strongest Fans stays on its archive page', $h3);

        $rankings = self::theme_php('HearthWriteRankings.php');
        $this->assertStringContainsString("'id' => 'fandom'", $rankings);
        $this->assertStringContainsString("'snapshot_keys' => ['strongest_fandom_ids']", $rankings);
    }

    public function test_guidebook_seed_bump_v15(): void {
        $src = self::theme_php('HearthWriteGuidebook.php');
        $this->assertStringContainsString("hw_guidebook_seeded_v15", $src);
    }

    public function test_retired_redirect_avoids_raw_server_input(): void {
        $src = self::theme_php('HearthWriteLaunchPages.php');
        $this->assertStringContainsString('is_page($slug)', $src);
        $this->assertStringNotContainsString('REQUEST_URI', $src);
        $this->assertStringNotContainsString("\$_SERVER[", $src);
    }
}
