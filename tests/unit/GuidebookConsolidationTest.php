<?php

/**
 * Guidebook consolidation: retired launch redirects, Explore N&N score sort,
 * and seed copy no longer pointing at removed public pages/shortcodes.
 */
final class GuidebookConsolidationTest extends HearthwriteUnitTestCase {

    private static function theme_php(string $basename): string {
        $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/' . $basename;
        if (!is_readable($path)) {
            self::fail('Module not readable: ' . $basename);
        }
        return (string) file_get_contents($path);
    }

    public function test_retired_launch_redirect_map_targets_guidebook_topics() {
        $src = self::theme_php('HearthWriteLaunchPages.php');
        $this->assertStringContainsString("function hw_launch_retired_slug_redirects()", $src);
        $this->assertStringContainsString("'how-rankings-work'", $src);
        $this->assertStringContainsString("'migrate-from-royal-road'", $src);
        $this->assertStringContainsString('how-discovery-decides', $src);
        $this->assertStringContainsString('importing-a-story', $src);
        $this->assertStringContainsString("add_action('template_redirect', 'hw_launch_retired_slug_redirect', 0)", $src);
    }

    public function test_retired_launch_shortcodes_and_auto_create_removed() {
        $src = self::theme_php('HearthWriteLaunchPages.php');
        $this->assertStringNotContainsString("add_shortcode('hearthwrite_rankings_methodology'", $src);
        $this->assertStringNotContainsString("add_shortcode('hearthwrite_migrate_rr'", $src);
        $this->assertStringNotContainsString("'how-rankings-work' => [", $src);
        $this->assertStringNotContainsString("'migrate-from-royal-road' => [", $src);
        $this->assertStringContainsString("'originality' => [", $src);
        $this->assertStringContainsString("add_shortcode('hearthwrite_originality'", $src);
    }

    public function test_explore_new_noteworthy_uses_score_meta() {
        $src = self::theme_php('HearthWriteExplore.php');
        $this->assertMatchesRegularExpression(
            "/'new'\\s*=>\\s*\\[[^\\]]*meta_key'\\s*=>\\s*'hw_new_noteworthy_score'/s",
            $src
        );
        $this->assertStringContainsString('hw_new_noteworthy_shelf_max_age_days', $src);
        $this->assertStringNotContainsString("'new' => ['orderby' => 'date', 'order' => 'DESC']", $src);
    }

    public function test_guidebook_seed_drops_retired_public_page_links() {
        $src = self::theme_php('HearthWriteGuidebookSeed.php');
        $this->assertStringNotContainsString('/how-rankings-work/', $src);
        $this->assertStringNotContainsString('Short public page', $src);
        $this->assertStringNotContainsString('Public summary page', $src);
        $this->assertStringContainsString("'slug' => 'how-discovery-decides'", $src);
        $this->assertStringContainsString("'slug' => 'new-noteworthy'", $src);
        $this->assertStringContainsString("'slug' => 'strongest-fans'", $src);
        $this->assertStringContainsString('~55-day half-life', $src);
        $this->assertStringContainsString('paid Embers', $src);
    }

    public function test_shared_new_noteworthy_age_helper_exists() {
        $src = self::theme_php('HearthWriteRankings.php');
        $this->assertStringContainsString('function hw_new_noteworthy_shelf_max_age_days()', $src);
        $this->assertStringContainsString('not publish cadence', $src);
    }
}
