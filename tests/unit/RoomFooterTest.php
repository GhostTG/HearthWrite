<?php

use Brain\Monkey\Functions;

/**
 * Site footer is the clay strip on both sides of the room flag.
 */
final class RoomFooterTest extends HearthwriteUnitTestCase {

    /** @var bool */
    private static $legal_loaded = false;

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteRoom.php');
    }

    protected function tear_down() {
        if (function_exists('hw_room_reset_request_cache')) {
            hw_room_reset_request_cache();
        }
        parent::tear_down();
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_flag_off_is_the_clay_footer(): void {
        $this->load_legal();
        $GLOBALS['hw_room_ui_enabled_cache'] = false;

        $html = $this->render_footer();

        $this->assertClayFooter($html);
        $this->assertStringNotContainsString('hw-legal-footer', $html);
        $this->assertStringNotContainsString('hw-footer', $html);
        $this->assertStringNotContainsString('support@hearthwrite.com', $html);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_flag_on_is_the_same_clay_footer(): void {
        $this->load_legal();
        $GLOBALS['hw_room_ui_enabled_cache'] = false;
        $off = $this->render_footer();

        $GLOBALS['hw_room_ui_enabled_cache'] = true;
        $on = $this->render_footer();

        $this->assertSame($off, $on);
        $this->assertClayFooter($on);
        $this->assertStringNotContainsString('hw-footer--mantel', $on);
        $this->assertStringNotContainsString('data-hw-room-owned', $on);
    }

    public function test_room_flag_still_routes_to_the_clay_footer(): void {
        $source = file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/HearthWriteLegal.php');
        $this->assertIsString($source);
        $fn = strpos($source, 'function hw_legal_footer_html');
        $this->assertIsInt($fn);
        $body = substr($source, $fn, 500);
        $this->assertStringContainsString('hw_room_ui_enabled()', $body);
        $this->assertStringContainsString('hw_clay_footer_html()', $body);
        $room = strpos($body, 'hw_room_ui_enabled()');
        $clay = strpos($body, 'hw_clay_footer_html()');
        $this->assertIsInt($room);
        $this->assertIsInt($clay);
        $this->assertLessThan($clay, $room);
        $this->assertStringNotContainsString('hw-legal-footer', $body);
        $this->assertStringNotContainsString('hw-footer--mantel', $body);
    }

    private function load_legal(): void {
        Functions\when('esc_html__')->returnArg(1);
        Functions\when('esc_attr__')->returnArg(1);
        Functions\when('esc_html')->returnArg(1);
        Functions\when('esc_attr')->returnArg(1);
        Functions\when('esc_url')->returnArg(1);
        Functions\when('home_url')->returnArg(1);
        if (self::$legal_loaded) {
            return;
        }
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        Functions\when('add_' . 'shortcode')->justReturn(true);
        self::require_module('HearthWriteLegal.php');
        self::$legal_loaded = true;
    }

    private function render_footer(): string {
        ob_start();
        hw_legal_footer_html();
        return (string) ob_get_clean();
    }

    private function assertClayFooter(string $html): void {
        $this->assertStringContainsString('class="foot cfoot"', $html);
        $this->assertStringContainsString('class="flogo"', $html);
        $this->assertStringContainsString('Hearthwrite', $html);
        $this->assertStringContainsString('fill="var(--cbtn)"', $html);
        $this->assertStringContainsString('href="/about/"', $html);
        $this->assertStringContainsString('href="/guidelines/"', $html);
        $this->assertStringContainsString('href="/guidebook/"', $html);
        $this->assertStringContainsString('href="/privacy/"', $html);
        $this->assertStringContainsString('href="/terms/"', $html);
        $about = strpos($html, '>About<');
        $guidelines = strpos($html, '>Guidelines<');
        $help = strpos($html, '>Help<');
        $privacy = strpos($html, '>Privacy<');
        $terms = strpos($html, '>Terms<');
        $this->assertIsInt($about);
        $this->assertIsInt($guidelines);
        $this->assertIsInt($help);
        $this->assertIsInt($privacy);
        $this->assertIsInt($terms);
        $this->assertLessThan($guidelines, $about);
        $this->assertLessThan($help, $guidelines);
        $this->assertLessThan($privacy, $help);
        $this->assertLessThan($terms, $privacy);
        $this->assertStringContainsString('©', $html);
    }
}
