<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;

final class Phase7ReadinessFunnelRoiTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        Monkey\setUp();
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        self::require_module('HearthWriteMonetizationReconcile.php');
        self::require_module('HearthWriteAdCampaignsDelivery.php');
        self::require_module('HearthWriteAuthorDashboardAnalyticsQueries.php');
        Monkey\tearDown();
    }

    public function test_golive_readiness_passes_when_all_production_checks_are_green(): void {
        Functions\when('sanitize_key')->alias(static fn($v) => preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)));

        $report = hw_monetization_evaluate_golive_readiness([
            'stripe_publishable_key' => 'pk_live_abc123',
            'stripe_secret_key' => 'sk_live_def456',
            'stripe_webhook_secret' => 'whsec_xyz789',
            'test_checkout_active' => false,
            'subscription_prices' => [
                'reader_premium' => 'price_reader_1',
                'author_premium' => 'price_author_1',
            ],
            'ember_prices' => [
                'pack_500' => 'price_e1',
                'pack_1200' => 'price_e2',
                'pack_2500' => 'price_e3',
                'pack_6000' => 'price_e4',
            ],
            'ledger_report' => ['status' => 'pass', 'findings' => []],
            'paid_chapters_enabled' => true,
            'premium_launch_enabled' => true,
            'creator_email_dispatch_enabled' => true,
            'ads_txt_present' => true,
            'latest_ad_period_status' => 'settled',
        ]);

        $this->assertSame('pass', $report['status']);
        $this->assertSame(5, $report['counts']['pass']);
        $this->assertSame(0, $report['counts']['warn']);
        $this->assertSame(0, $report['counts']['fail']);
        $this->assertSame('php infra/bin/hw-ledger-reconcile.php', $report['cli_command']);
    }

    public function test_golive_readiness_warns_on_test_keys_and_fails_on_test_checkout_or_missing_prices(): void {
        Functions\when('sanitize_key')->alias(static fn($v) => preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)));

        $warn_report = hw_monetization_evaluate_golive_readiness([
            'stripe_publishable_key' => 'pk_test_123',
            'stripe_secret_key' => 'sk_test_456',
            'stripe_webhook_secret' => 'whsec_test',
            'test_checkout_active' => false,
            'subscription_prices' => ['reader_premium' => 'price_r', 'author_premium' => 'price_a'],
            'ember_prices' => ['a' => 'p1', 'b' => 'p2', 'c' => 'p3', 'd' => 'p4'],
            'ledger_report' => ['status' => 'pass', 'findings' => []],
            'paid_chapters_enabled' => false,
            'premium_launch_enabled' => false,
            'creator_email_dispatch_enabled' => false,
            'ads_txt_present' => false,
            'latest_ad_period_status' => 'none',
        ]);
        $this->assertSame('warn', $warn_report['status']);
        $this->assertSame(0, $warn_report['counts']['fail']);
        $this->assertSame(3, $warn_report['counts']['warn']);

        $fail_report = hw_monetization_evaluate_golive_readiness([
            'stripe_publishable_key' => 'pk_live_123',
            'stripe_secret_key' => 'sk_live_456',
            'stripe_webhook_secret' => 'whsec_live',
            'test_checkout_active' => true,
            'subscription_prices' => ['reader_premium' => 'price_r'],
            'ember_prices' => ['a' => 'p1', 'b' => 'p2'],
            'ledger_report' => ['status' => 'fail', 'findings' => ['negative balance on account 4']],
            'ads_txt_present' => true,
            'latest_ad_period_status' => 'failed',
        ]);
        $this->assertSame('fail', $fail_report['status']);
        $this->assertSame(4, $fail_report['counts']['fail']);
    }

    public function test_scroll_depth_funnel_enforces_low_sample_gate_and_monotonic_percents(): void {
        $this->assertNull(hw_ad_analytics_build_scroll_funnel(0, 0, 0, 0, 0));
        $this->assertNull(hw_ad_analytics_build_scroll_funnel(9, 8, 7, 6, 5));

        $funnel = hw_ad_analytics_build_scroll_funnel(40, 32, 24, 18, 12);
        $this->assertIsArray($funnel);
        $this->assertSame(40, $funnel['opens']);
        $this->assertSame(80, $funnel['p25']);
        $this->assertSame(60, $funnel['p50']);
        $this->assertSame(45, $funnel['p75']);
        $this->assertSame(30, $funnel['complete']);

        // Clamps non-monotonic noisy milestone counts cleanly.
        $clamped = hw_ad_analytics_build_scroll_funnel(20, 10, 14, 12, 16);
        $this->assertIsArray($clamped);
        $this->assertSame(50, $clamped['p25']);
        $this->assertSame(50, $clamped['p50']);
        $this->assertSame(50, $clamped['p75']);
        $this->assertSame(50, $clamped['complete']);
    }

    public function test_ad_campaign_roi_metrics_calculation(): void {
        $roi = hw_ad_campaign_compute_roi_metrics([
            'impressions' => 2000,
            'clicks' => 50,
            'attributed_opens' => 38,
            'attributed_follows' => 10,
            'spent_embers' => 440,
        ]);
        $this->assertSame(2000, $roi['impressions']);
        $this->assertSame(50, $roi['clicks']);
        $this->assertSame(2.5, $roi['ctr']);
        $this->assertSame(38, $roi['attributed_opens']);
        $this->assertSame(10, $roi['attributed_follows']);
        $this->assertSame(44.0, $roi['cost_per_follow_embers']);

        $zero = hw_ad_campaign_compute_roi_metrics([
            'impressions' => 0,
            'clicks' => 0,
            'attributed_opens' => 0,
            'attributed_follows' => 0,
            'spent_embers' => 100,
        ]);
        $this->assertSame(0.0, $zero['ctr']);
        $this->assertNull($zero['cost_per_follow_embers']);
    }
}
