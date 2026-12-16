<?php

use Brain\Monkey\Functions;

/**
 * Pure verification for Gamification Phase 4 Solo Writing Studio (MVP 6),
 * Piece Distiller Definition Card synthesis, anti-spam gate, and LDS firewall.
 */
final class StudioActivitiesTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteStudioActivities.php');
    }


    protected function set_up() {
        parent::set_up();
        Functions\when('sanitize_key')->alias(static function ($value) {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $value));
        });
        Functions\when('__')->returnArg(1);
    }

    public function test_mvp_six_catalog_excludes_ai_case_files(): void {
        $cat = hw_studio_activity_catalog();
        $this->assertSame(6, count($cat));
        foreach (['piece_distiller', 'remix_room', 'character_crucible', 'cut_room', 'epistolary_desk', 'flow_sprint'] as $slug) {
            $this->assertTrue(isset($cat[$slug]));
        }
        $this->assertFalse(isset($cat['case_files']));
    }

    public function test_piece_distiller_synthesizes_six_round_definition_card(): void {
        $rounds = hw_studio_distiller_rounds();
        $this->assertSame(6, count($rounds));

        $card = hw_studio_build_distiller_card('Mara Vance', 'character', [
            'presence' => 'Guarded',
            'undercurrent' => 'Old guilt',
            'cadence' => 'Clipped',
            'fracture' => 'Split loyalty',
            'atmosphere' => 'Salt & iron',
            'anchor' => 'Inherited key',
        ]);
        $this->assertSame('Mara Vance (Character)', $card['title']);
        $this->assertSame(6, $card['rounds_completed']);
        $this->assertStringContainsString('Presence: Guarded', $card['summary']);
        $this->assertStringContainsString('Anchor: Inherited key', $card['summary']);
    }

    public function test_meaningful_output_gate_blocks_empty_spam(): void {
        $this->assertFalse(hw_studio_output_is_meaningful('piece_distiller', ['picks' => ['presence' => 'Guarded']]));
        $this->assertTrue(hw_studio_output_is_meaningful('piece_distiller', [
            'picks' => ['presence' => 'Guarded', 'undercurrent' => 'Old guilt', 'cadence' => 'Clipped', 'fracture' => 'Split loyalty'],
        ]));

        $this->assertFalse(hw_studio_output_is_meaningful('flow_sprint', ['text' => 'Too short to count.']));
        $long = implode(' ', array_fill(0, 35, 'hearth'));
        $this->assertTrue(hw_studio_output_is_meaningful('flow_sprint', ['text' => $long]));
    }

    public function test_gam_lds_firewall_studio_never_grants_lds_evidence(): void {
        $src = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteStudioActivities.php'
        );
        $this->assertStringNotContainsString('hw_lds_evidence', $src);
        $this->assertStringNotContainsString('hw_embers_spend', $src);
        $this->assertStringNotContainsString('hw_wisps_spend', $src);
    }
}
