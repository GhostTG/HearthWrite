<?php

use Brain\Monkey\Functions;

/**
 * Room card tint, cover name, and empty-slot vessel.
 * Flag off prints nothing and leaves the title unchanged.
 */
final class RoomCardsTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteRoom.php');
    }

    protected function tear_down() {
        unset($GLOBALS['hw_room_ui_enabled_cache']);
        parent::tear_down();
    }

    public function test_tint_parser_accepts_css_hex_and_rejects_junk(): void {
        $mark = '#';
        $short = $mark . 'AbC';
        $six = $mark . 'C4A574';
        $eight = $mark . 'C4A574FF';

        $this->assertSame(strtolower($short), hw_room_card_tint_from_palette(['tint' => $short]));
        $this->assertSame(strtolower($six), hw_room_card_tint_from_palette('{"v":2,"tint":"' . $six . '"}'));
        $this->assertSame(strtolower($eight), hw_room_card_tint_from_palette(['tint' => $eight]));

        $this->assertSame('', hw_room_card_tint_from_palette(['tint' => 'red']));
        $this->assertSame('', hw_room_card_tint_from_palette(['tint' => $mark . 'ab']));
        $this->assertSame('', hw_room_card_tint_from_palette(['tint' => $mark . 'abcd']));
        $this->assertSame('', hw_room_card_tint_from_palette(['tint' => $mark . 'abcde']));
        $this->assertSame('', hw_room_card_tint_from_palette('not-json'));
        $this->assertSame('', hw_room_card_tint_from_palette(null));
        $this->assertSame('', hw_room_card_tint_from_palette(['missing' => $six]));
    }

    public function test_flag_off_keeps_title_and_prints_no_vessel(): void {
        $GLOBALS['hw_room_ui_enabled_cache'] = false;

        $this->assertSame('Lantern', hw_room_cover_alt('Lantern'));
        $this->assertSame('', hw_room_card_tint_value(12));

        ob_start();
        $printed = hw_room_render_card_vessel();
        $html = ob_get_clean();

        $this->assertFalse($printed);
        $this->assertSame('', $html);
    }

    public function test_flag_on_reads_palette_and_prints_a_vessel(): void {
        $GLOBALS['hw_room_ui_enabled_cache'] = true;
        $mark = '#';
        $tint = $mark . 'C4A574';
        Functions\when('get_post_meta')->justReturn('{"v":2,"tint":"' . $tint . '"}');

        $this->assertSame(strtolower($tint), hw_room_card_tint_value(9));
        $this->assertSame('', hw_room_card_tint_value(0));
        $this->assertSame('Cover of Lantern', hw_room_cover_alt('Lantern'));

        ob_start();
        $printed = hw_room_render_card_vessel();
        $html = (string) ob_get_clean();

        $this->assertTrue($printed);
        $this->assertStringContainsString('hw-card-vessel', $html);
        $this->assertStringNotContainsString('Emberlight', $html);
        $this->assertStringNotContainsString('Story slot', $html);
    }
}
