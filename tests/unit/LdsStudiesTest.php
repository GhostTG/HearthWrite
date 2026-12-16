<?php

use Brain\Monkey\Functions;

/**
 * Pure verification for Gamification v4 Phase 3 LDS Craft Studies:
 * 15 seeded Tier A drills, deterministic grading, and gam_lds_firewall checks.
 */
final class LdsStudiesTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteLdsStudies.php');
    }


    protected function set_up() {
        parent::set_up();
        Functions\when('sanitize_key')->alias(static function ($value) {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $value));
        });
    }

    public function test_catalog_has_fifteen_drills_across_five_families(): void {
        $catalog = hw_lds_drill_catalog();
        $this->assertSame(15, count($catalog));

        $by_family = [];
        foreach ($catalog as $slug => $d) {
            $this->assertSame($slug, $d['slug']);
            $this->assertGreaterThan(0, count($d['questions']));
            $by_family[$d['family']] = ($by_family[$d['family']] ?? 0) + 1;
        }
        foreach (['lds_pov', 'lds_continuity', 'lds_revision', 'lds_dialogue', 'lds_form'] as $fam) {
            $this->assertSame(3, $by_family[$fam] ?? 0);
        }
    }

    public function test_deterministic_grading_passes_on_correct_and_fails_on_wrong(): void {
        $pass = hw_lds_grade_study('pov_head_hop_1', ['q1' => 1, 'q2' => 1]);
        $this->assertTrue($pass['ok']);
        $this->assertTrue($pass['passed']);
        $this->assertSame(2, $pass['score']);
        $this->assertSame('lds_pov', $pass['family']);

        $fail = hw_lds_grade_study('pov_head_hop_1', ['q1' => 0, 'q2' => 0]);
        $this->assertTrue($fail['ok']);
        $this->assertFalse($fail['passed']);
        $this->assertSame(0, $fail['score']);
        $this->assertSame(2, count($fail['feedback']));

        $unknown = hw_lds_grade_study('does_not_exist', []);
        $this->assertFalse($unknown['ok']);
        $this->assertSame('unknown_study', $unknown['error']);
    }

    public function test_gam_lds_firewall_no_jobs_or_paid_shortcuts(): void {
        $src = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteLdsStudies.php'
        );
        $this->assertStringNotContainsString('hw_embers_spend', $src);
        $this->assertStringNotContainsString('hw_wisps_spend', $src);
        $this->assertStringNotContainsString('JobsBoard', $src);
    }
}
