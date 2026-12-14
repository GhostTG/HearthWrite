<?php

/**
 * Empty Contests and For authors pages stay in WordPress and stay out of
 * navigation, menus, the sitemap, and indexed results.
 */
final class HoldingPagesTest extends HearthwriteUnitTestCase {

    public function test_holding_pages_are_hidden_without_deletion(): void {
        $seo = (string) file_get_contents(self::resolve_module('HearthWriteSeoTitles.php'));
        $hold = (string) file_get_contents(self::resolve_module('HearthWriteHoldingPages.php'));
        $this->assertStringContainsString("'contests', 'for-authors'", $seo);
        $this->assertStringContainsString('HearthWriteHoldingPages.php', $seo);
        $this->assertStringContainsString("return ['contests', 'for-authors'];", $hold);
        $this->assertStringContainsString("add_filter('wp_sitemaps_posts_query_args'", $hold);
        $this->assertStringContainsString("add_filter('wp_nav_menu_objects'", $hold);
        $this->assertStringContainsString("add_filter('the_content'", $hold);
        $this->assertStringNotContainsString('wp_delete_post', $hold);
    }
}
