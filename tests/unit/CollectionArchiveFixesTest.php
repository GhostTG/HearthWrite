<?php

/**
 * Shared collection archive chrome: kit cloth covers, no placeholder.com,
 * missing rank medals fall back to numeric badges, title-only headers.
 */
final class CollectionArchiveFixesTest extends HearthwriteUnitTestCase {

    private static function theme_file(string $rel): string {
        $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/' . $rel;
        if (!is_readable($path)) {
            self::fail('Not readable: ' . $rel);
        }
        return (string) file_get_contents($path);
    }

    public function test_archive_config_has_no_description_caption(): void {
        $src = self::theme_file('PHP/discovery/HearthWriteCollections.php');
        $this->assertStringContainsString('function hw_collection_archive_config_map()', $src);
        $this->assertStringNotContainsString("'description' =>", $src);
        $this->assertStringNotContainsString('$cfg[\'description\']', $src);
        $this->assertStringContainsString('class="lib-top hw-collection-archive__head"', $src);
        $this->assertStringContainsString('function hw_collection_archive_apply_kit_covers', $src);
        $this->assertStringContainsString('via.placeholder.com', $src);
        $this->assertStringContainsString("\$story['cover'] = ''", $src);
        $this->assertStringContainsString('hw_home_h3_cloth', $src);
        $this->assertStringContainsString('hw_enqueue_design_tokens', $src);
        $this->assertStringNotContainsString('hw_reader_palette_boot(', $src);
        $boot = self::theme_file('PHP/core/HearthWriteDesignTokens.php');
        $this->assertStringContainsString('function hw_reader_palette_boot_front', $boot);
        $this->assertStringContainsString('hw_collection_archive_is_request', $boot);
        $this->assertStringContainsString("'hw-h3-home'", $boot);
        $this->assertStringContainsString('if(site==="light"||site==="dark"){t=site;}', $boot);
    }

    public function test_archive_template_is_title_only(): void {
        $src = self::theme_file('PHP/discovery/HearthWriteCollections.php');
        $this->assertMatchesRegularExpression(
            '/hw-collection-archive__head[\s\S]{0,240}<h1 class="lib-h1">[\s\S]{0,160}<\/h1>/',
            $src
        );
        $this->assertStringNotContainsString(
            '<p><?php echo esc_html((string) $cfg[\'description\']); ?></p>',
            $src
        );
    }

    public function test_icon_asset_url_requires_readable_file(): void {
        $src = self::theme_file('PHP/core/HearthWriteIconsPack.php');
        $this->assertStringContainsString('function hw_icon_asset_url', $src);
        $this->assertStringContainsString('is_readable($path)', $src);
        $this->assertStringContainsString('rank-gold', $src);
    }

    public function test_rank_markup_falls_back_when_medal_missing(): void {
        $src = self::theme_file('PHP/discovery/HearthWriteHomepage.php');
        $this->assertStringContainsString('function hw_home_card_rank_markup', $src);
        $this->assertStringContainsString('hw-home-card-rank--top', $src);
        $this->assertStringContainsString("\$medal !== ''", $src);
    }

    public function test_empty_cover_renders_cloth_imprint_not_placeholder_img(): void {
        $src = self::theme_file('PHP/discovery/HearthWriteHomepage.php');
        $this->assertStringContainsString('function hw_home_card_cloth_style', $src);
        $this->assertStringContainsString('hw-home-card-imprint', $src);
        $this->assertStringContainsString('--hw-cloth-bg', $src);
        $this->assertStringContainsString("if (\$cover_url === ''):", $src);
        $legacy_cloth = "'" . '#' . '4a3428' . "'";
        $this->assertStringNotContainsString($legacy_cloth, $src);
        // Archive path must not keep emitting via.placeholder as the rendered cover.
        $collections = self::theme_file('PHP/discovery/HearthWriteCollections.php');
        $this->assertStringContainsString('hw_collection_archive_apply_kit_covers($stories)', $collections);
        $this->assertStringNotContainsString($legacy_cloth, $collections);
    }
}
