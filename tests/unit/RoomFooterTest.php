<?php

use Brain\Monkey\Functions;

/**
 * Room footer markup: flag-off matches the legal row; flag-on adds the wordmark.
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
    public function test_flag_off_is_the_legal_row_only(): void {
        $this->load_legal();
        $GLOBALS['hw_room_ui_enabled_cache'] = false;

        $html = $this->render_footer();

        $this->assertSame($this->legacy_footer(), $html);
        $this->assertStringNotContainsString('hw-footer', $html);
        $this->assertStringNotContainsString('Hearthwrite', $html);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_flag_on_adds_wordmark_and_keeps_link_order(): void {
        $this->load_legal();
        $GLOBALS['hw_room_ui_enabled_cache'] = true;

        $html = $this->render_footer();

        $this->assertStringContainsString('data-hw-room-owned="footer"', $html);
        $this->assertStringContainsString('class="hw-footer"', $html);
        $this->assertStringNotContainsString('hw-footer--mantel', $html);
        $this->assertStringContainsString('<p class="hw-footer__wordmark">Hearthwrite</p>', $html);
        $this->assertStringContainsString($this->legacy_links(), $html);
        $terms = strpos($html, 'Terms of Service');
        $privacy = strpos($html, 'Privacy Policy');
        $email = strpos($html, 'support@hearthwrite.com');
        $this->assertIsInt($terms);
        $this->assertIsInt($privacy);
        $this->assertIsInt($email);
        $this->assertLessThan($privacy, $terms);
        $this->assertLessThan($email, $privacy);
    }

    public function test_mantel_hook_is_gated_on_the_scene_request(): void {
        $source = file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/HearthWriteLegal.php');
        $this->assertIsString($source);
        $this->assertStringContainsString("hw_room_is_scene_request()", $source);
        $this->assertStringContainsString('hw-footer--mantel', $source);
        $room = strpos($source, 'hw_room_ui_enabled()');
        $mantel = strpos($source, 'hw-footer--mantel');
        $this->assertIsInt($room);
        $this->assertIsInt($mantel);
        $this->assertLessThan($mantel, $room);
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

    private function legacy_links(): string {
        return '<a class="hw-legal-footer__link" href="/terms/">Terms of Service</a>'
            . '<span class="hw-legal-footer__sep" aria-hidden="true">&middot;</span>'
            . '<a class="hw-legal-footer__link" href="/privacy/">Privacy Policy</a>'
            . '<span class="hw-legal-footer__sep" aria-hidden="true">&middot;</span>'
            . '<a class="hw-legal-footer__link" href="mailto:support@hearthwrite.com">support@hearthwrite.com</a>';
    }

    private function legacy_footer(): string {
        return '<nav class="hw-legal-footer" aria-label="Legal">' . $this->legacy_links() . '</nav>';
    }
}
