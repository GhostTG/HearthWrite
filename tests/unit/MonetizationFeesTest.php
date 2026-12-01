<?php

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

final class MonetizationFeesTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteMonetizationFees.php');
    }

    /**
     * @dataProvider split_cases
     */
    public function test_splits_amount(
        int $gross,
        int $bps,
        int $expected_gross,
        int $expected_bps,
        int $expected_creator,
        int $expected_platform
    ): void {
        $split = hw_monetization_split_amount($gross, $bps);

        $this->assertSame([
            'creator' => $expected_creator,
            'platform' => $expected_platform,
            'gross' => $expected_gross,
            'bps' => $expected_bps,
        ], $split);
        $this->assertLessThanOrEqual($split['gross'], $split['platform']);
        $this->assertSame($split['gross'], $split['creator'] + $split['platform']);
    }

    /**
     * @return array<string, array{int, int, int, int, int, int}>
     */
    public static function split_cases(): array {
        return [
            'zero gross' => [0, 2000, 0, 2000, 0, 0],
            'negative gross' => [-1000, 2000, 0, 2000, 0, 0],
            'even split calculation' => [1000, 2000, 1000, 2000, 800, 200],
            'fractional platform share stays with creator' => [1003, 2000, 1003, 2000, 803, 200],
            'bps below minimum' => [1000, -1, 1000, 0, 1000, 0],
            'bps above maximum' => [1000, 10001, 1000, 10000, 0, 1000],
        ];
    }

    /**
     * @dataProvider fee_defaults
     */
    public function test_fee_defaults_and_filtered_bounds(string $helper, int $default): void {
        Filters\expectApplied($helper)
            ->times(4)
            ->with($default)
            ->andReturn($default, 4250, -1, 10001);

        $this->assertSame($default, $helper(), 'Default fee');
        $this->assertSame(4250, $helper(), 'In-range override');
        $this->assertSame(0, $helper(), 'Below-minimum override');
        $this->assertSame(10000, $helper(), 'Above-maximum override');
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function fee_defaults(): array {
        return [
            'ads' => ['hw_monetization_fee_bps_ads', 3000],
            'featured' => ['hw_monetization_fee_bps_featured', 3000],
            'artist sales' => ['hw_monetization_fee_bps_artist_sales', 2000],
            'jobs' => ['hw_monetization_fee_bps_jobs', 1500],
            'tips' => ['hw_monetization_fee_bps_tips', 2000],
            'payout' => ['hw_monetization_fee_bps_payout', 500],
            'peer embers' => ['hw_monetization_fee_bps_peer_embers', 500],
        ];
    }

    public function test_stripe_payout_minimum_defaults_to_2500_embers(): void {
        Functions\expect('absint')->once()->with(0)->andReturn(0);
        Filters\expectApplied('hw_stripe_payout_min_embers')
            ->once()
            ->with(2500, 0)
            ->andReturnFirstArg();

        $this->assertSame(2500, hw_stripe_payout_min_embers());
    }
}
