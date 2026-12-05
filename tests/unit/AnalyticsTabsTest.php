<?php

use Brain\Monkey\Functions;

final class AnalyticsTabsTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteAuthorDashboardAnalyticsData.php');
    }

    public function test_five_tabs_keep_legacy_urls_and_use_current_labels(): void {
        Functions\when('sanitize_key')->returnArg(1);
        Functions\when('__')->returnArg(1);

        $tabs = hw_ad_analytics_tab_definitions('audience');

        $this->assertSame(
            ['Overview', 'Audience', 'Retention', 'Chapters', 'Reception'],
            array_column($tabs, 'label')
        );
        $this->assertSame(['overview', 'readers', 'retention', 'chapters', 'reception'], array_column($tabs, 'slug'));
        $this->assertTrue($tabs[1]['active']);
        $this->assertSame('retention', hw_ad_analytics_normalize_tab_slug('reading'));
        $this->assertSame('retention', hw_ad_analytics_normalize_tab_slug('engagement'));
        $this->assertSame('chapters', hw_ad_analytics_normalize_tab_slug('content-performance'));
    }
}
