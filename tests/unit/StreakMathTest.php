<?php

/**
 * Pure math verification for Gamification v4 daily streaks, earned graces,
 * automatic 1-day freeze bridges, and monthly freeze purchase pricing.
 */
final class StreakMathTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteStreaks.php');
    }

    public function test_same_day_tick_is_idempotent(): void {
        $state = [
            'current' => 4,
            'longest' => 6,
            'real_days_since_grace' => 4,
            'last_day' => '2026-12-14',
            'last_frozen_day' => '',
            'freezes' => 1,
            'freezes_earned_total' => 1,
        ];
        $res = hw_streak_compute_tick($state, '2026-12-14', '2026-12-13', '2026-12-12');
        $this->assertFalse($res['changed']);
        $this->assertSame(4, $res['state']['current']);
        $this->assertSame(1, $res['state']['freezes']);
    }

    public function test_seven_consecutive_real_days_earns_grace_capped_at_two(): void {
        $state = [
            'current' => 6,
            'longest' => 6,
            'real_days_since_grace' => 6,
            'last_day' => '2026-12-13',
            'last_frozen_day' => '',
            'freezes' => 0,
            'freezes_earned_total' => 0,
        ];
        $res = hw_streak_compute_tick($state, '2026-12-14', '2026-12-13', '2026-12-12');
        $this->assertTrue($res['changed']);
        $this->assertTrue($res['grace_earned']);
        $this->assertSame(7, $res['state']['current']);
        $this->assertSame(1, $res['state']['freezes']);
        $this->assertSame(0, $res['state']['real_days_since_grace']);

        // Bank cap: at 2 banked freezes, earning another grace does not exceed 2.
        $full = [
            'current' => 20,
            'longest' => 20,
            'real_days_since_grace' => 6,
            'last_day' => '2026-12-13',
            'last_frozen_day' => '',
            'freezes' => 2,
            'freezes_earned_total' => 2,
        ];
        $resFull = hw_streak_compute_tick($full, '2026-12-14', '2026-12-13', '2026-12-12');
        $this->assertFalse($resFull['grace_earned']);
        $this->assertSame(2, $resFull['state']['freezes']);
        $this->assertSame(3, $resFull['state']['freezes_earned_total']);
    }

    public function test_one_missed_day_auto_bridges_with_freeze_without_adding_frozen_day(): void {
        $state = [
            'current' => 5,
            'longest' => 5,
            'real_days_since_grace' => 5,
            'last_day' => '2026-12-12',
            'last_frozen_day' => '',
            'freezes' => 1,
            'freezes_earned_total' => 1,
        ];
        $res = hw_streak_compute_tick($state, '2026-12-14', '2026-12-13', '2026-12-12');
        $this->assertTrue($res['changed']);
        $this->assertTrue($res['freeze_consumed']);
        $this->assertFalse($res['reset']);
        $this->assertSame(6, $res['state']['current']);
        $this->assertSame(0, $res['state']['freezes']);
        $this->assertSame('2026-12-13', $res['state']['last_frozen_day']);
    }

    public function test_two_missed_days_cannot_bridge_and_resets_streak(): void {
        $state = [
            'current' => 12,
            'longest' => 12,
            'real_days_since_grace' => 5,
            'last_day' => '2026-12-11',
            'last_frozen_day' => '',
            'freezes' => 2,
            'freezes_earned_total' => 2,
        ];
        $res = hw_streak_compute_tick($state, '2026-12-14', '2026-12-13', '2026-12-12');
        $this->assertTrue($res['reset']);
        $this->assertFalse($res['freeze_consumed']);
        $this->assertSame(1, $res['state']['current']);
        $this->assertSame(12, $res['state']['longest']);
        $this->assertSame(2, $res['state']['freezes']);
    }

    public function test_freeze_purchase_pricing_and_monthly_cap(): void {
        $this->assertSame(100, hw_streak_freeze_price(0, 'wisps'));
        $this->assertSame(200, hw_streak_freeze_price(1, 'wisps'));
        $this->assertNull(hw_streak_freeze_price(2, 'wisps'));

        $this->assertSame(50, hw_streak_freeze_price(0, 'embers'));
        $this->assertSame(100, hw_streak_freeze_price(1, 'embers'));
        $this->assertNull(hw_streak_freeze_price(2, 'embers'));

        $this->assertNull(hw_streak_freeze_price(0, 'gold'));
    }
}
