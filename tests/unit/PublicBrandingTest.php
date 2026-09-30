<?php

/**
 * Footer credit stripping is a pure string transform. Kadence echoes the
 * credit with no content filter, so the same helper has to clean both the
 * theme-mod placeholder and the rendered footer HTML.
 */
final class PublicBrandingTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWritePublicBranding.php');
    }

    public function test_default_placeholder_drops_theme_credit_only(): void {
        $clean = hw_public_branding_strip_credit_text('{copyright} {year} {site-title} {theme-credit}');
        $this->assertStringNotContainsString('{theme-credit}', $clean);
        $this->assertStringContainsString('{copyright}', $clean);
        $this->assertStringContainsString('{year}', $clean);
        $this->assertStringContainsString('{site-title}', $clean);
    }

    public function test_live_footer_markup_keeps_copyright_and_drops_kadence_credit(): void {
        $html = '<div class="footer-html inner-link-style-normal"><div class="footer-html-inner"><p>&copy; 2026 Hearthwrite - WordPress Theme by <a href="https://www.kadencewp.com/" rel="nofollow noopener">Kadence WP</a></p>' . "\n</div></div>";
        $clean = hw_public_branding_strip_credit_text($html);

        $this->assertStringContainsString('&copy; 2026 Hearthwrite', $clean);
        $this->assertStringNotContainsString('kadencewp.com', $clean);
        $this->assertStringNotContainsString('Kadence WP', $clean);
        $this->assertStringNotContainsString('WordPress Theme by', $clean);
        $this->assertStringNotContainsString('<a ', $clean);
    }

    public function test_powered_by_wordpress_anchor_is_removed(): void {
        $html = '<p>Hearthwrite. Powered by <a href="https://wordpress.org/">WordPress</a></p>';
        $clean = hw_public_branding_strip_credit_text($html);
        $this->assertStringNotContainsString('wordpress.org', $clean);
        $this->assertStringNotContainsString('Powered by', $clean);
        $this->assertStringContainsString('Hearthwrite.', $clean);
    }

    public function test_unrelated_footer_copy_is_unchanged(): void {
        $html = '<p>Stories from the hearth.</p>';
        $this->assertSame($html, hw_public_branding_strip_credit_text($html));
        $this->assertSame(
            '<p>Powered by the community.</p>',
            hw_public_branding_strip_credit_text('<p>Powered by the community.</p>')
        );
    }

    public function test_non_string_values_pass_through(): void {
        $this->assertNull(hw_public_branding_strip_credit_text(null));
        $this->assertSame('', hw_public_branding_strip_credit_text(''));
    }

    public function test_credit_only_theme_mod_falls_back_to_copyright_line(): void {
        $this->assertSame(
            '{copyright} {year} {site-title}',
            hw_public_branding_filter_footer_html_mod('{theme-credit}')
        );
    }

    public function test_unset_theme_mod_is_left_unset(): void {
        $this->assertNull(hw_public_branding_filter_footer_html_mod(null));
        $this->assertSame('', hw_public_branding_filter_footer_html_mod(''));
    }

    public function test_kadence_defaults_lose_theme_credit(): void {
        $defaults = hw_public_branding_filter_kadence_defaults([
            'footer_html_content' => '{copyright} {year} {site-title} {theme-credit}',
            'content_width' => ['size' => 1290],
        ]);
        $this->assertIsArray($defaults);
        $this->assertSame('{copyright} {year} {site-title}', $defaults['footer_html_content']);
        $this->assertSame(['size' => 1290], $defaults['content_width']);
    }
}
