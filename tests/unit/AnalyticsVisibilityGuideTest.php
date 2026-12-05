<?php

use Brain\Monkey\Functions;

final class AnalyticsVisibilityGuideTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteAuthorDashboardAnalyticsCharts.php');
    }

    public function test_shelves_link_uses_the_discovery_guide(): void {
        Functions\when('sanitize_key')->returnArg(1);
        Functions\when('__')->returnArg(1);
        Functions\when('esc_html')->returnArg(1);
        Functions\when('esc_url')->returnArg(1);
        Functions\when('esc_html_e')->alias(static function ($text) {
            echo $text;
        });
        Functions\when('home_url')->returnArg(1);
        Functions\when('hw_author_dashboard_icon')->justReturn('');
        Functions\expect('hw_guidebook_topic_url')
            ->once()
            ->with('how-discovery-decides')
            ->andReturn('/guidebook/topic/how-discovery-decides/');

        $html = hw_ad_analytics_render_visibility_card([]);

        $this->assertStringContainsString('href="/guidebook/topic/how-discovery-decides/"', $html);
        $this->assertStringContainsString('How shelves work', $html);
        $this->assertStringNotContainsString('discovery-and-shelves', $html);
    }
}
