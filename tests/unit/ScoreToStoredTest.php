<?php

/**
 * hw_score_to_stored() is the single clamp used before any ranking score is
 * written to post meta. Every discovery score depends on it staying 0-100.
 */
final class ScoreToStoredTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteHelpers.php');
    }

    public function test_clamps_to_upper_bound() {
        $this->assertSame(100.0, hw_score_to_stored(150));
        $this->assertSame(100.0, hw_score_to_stored(100.004));
    }

    public function test_clamps_to_lower_bound() {
        $this->assertSame(0.0, hw_score_to_stored(-1));
        $this->assertSame(0.0, hw_score_to_stored(-0.001));
    }

    public function test_rounds_to_two_decimals() {
        $this->assertSame(42.35, hw_score_to_stored(42.3456));
        $this->assertSame(42.34, hw_score_to_stored(42.3449));
    }

    public function test_non_finite_and_non_numeric_become_zero() {
        $this->assertSame(0.0, hw_score_to_stored(NAN));
        $this->assertSame(0.0, hw_score_to_stored(INF * -1));
        $this->assertSame(0.0, hw_score_to_stored('not a number'));
        $this->assertSame(0.0, hw_score_to_stored(null));
    }

    public function test_infinity_clamps_high() {
        // INF is not finite, so it is zeroed before clamping.
        $this->assertSame(0.0, hw_score_to_stored(INF));
    }
}
