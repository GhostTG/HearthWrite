<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class FoundingCohortTest extends TestCase {
    public static function setUpBeforeClass(): void {
        Monkey\setUp();
        Functions\when('add_shortcode')->justReturn(true);
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        require_once __DIR__ . '/../../wp-content/themes/kadence-child/PHP/monetization/HearthWriteFoundingCohort.php';
        Monkey\tearDown();
    }

    public function testSeatSummaryCapsAt100(): void {
        $s0 = hw_founding_seat_summary(0);
        $this->assertSame(100, $s0['remaining']);
        $this->assertFalse($s0['is_full']);

        $s42 = hw_founding_seat_summary(42);
        $this->assertSame(58, $s42['remaining']);
        $this->assertFalse($s42['is_full']);

        $s105 = hw_founding_seat_summary(105);
        $this->assertSame(100, $s105['claimed']);
        $this->assertSame(0, $s105['remaining']);
        $this->assertTrue($s105['is_full']);
    }

    public function testQualificationPassesWith5000WordsOr3SubstantiveChapters(): void {
        $byWords = hw_founding_evaluate_metrics([
            'published_words' => 5000,
            'substantive_chapters' => 1,
            'good_standing' => true,
            'originality_ok' => true,
        ]);
        $this->assertTrue($byWords['qualified']);

        $byChapters = hw_founding_evaluate_metrics([
            'published_words' => 2400,
            'substantive_chapters' => 3,
            'good_standing' => true,
            'originality_ok' => true,
        ]);
        $this->assertTrue($byChapters['qualified']);
    }

    public function testQualificationRejectsFanficOrBadStandingOrAlreadyGranted(): void {
        $badStanding = hw_founding_evaluate_metrics([
            'published_words' => 8000,
            'substantive_chapters' => 5,
            'good_standing' => false,
            'originality_ok' => true,
        ]);
        $this->assertFalse($badStanding['qualified']);
        $this->assertContains('not_in_good_standing', $badStanding['reasons']);

        $nonOriginal = hw_founding_evaluate_metrics([
            'published_words' => 8000,
            'substantive_chapters' => 5,
            'good_standing' => true,
            'originality_ok' => false,
        ]);
        $this->assertFalse($nonOriginal['qualified']);
        $this->assertContains('originality_check_failed', $nonOriginal['reasons']);

        $already = hw_founding_evaluate_metrics([
            'published_words' => 8000,
            'substantive_chapters' => 5,
            'good_standing' => true,
            'originality_ok' => true,
            'already_granted' => true,
        ]);
        $this->assertFalse($already['qualified']);
        $this->assertContains('already_granted', $already['reasons']);

        $aiStory = hw_founding_evaluate_metrics([
            'published_words' => 8000,
            'substantive_chapters' => 5,
            'good_standing' => true,
            'originality_ok' => true,
            'human_written_ok' => false,
        ]);
        $this->assertFalse($aiStory['qualified']);
        $this->assertContains('ai_disclosure_not_human_written', $aiStory['reasons']);
    }
}
