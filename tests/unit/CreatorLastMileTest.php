<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class CreatorLastMileTest extends TestCase {
    public static function setUpBeforeClass(): void {
        require_once __DIR__ . '/../../wp-content/themes/kadence-child/PHP/studio/HearthWriteCreatorLastMile.php';
    }

    public function testEmailDispatchDefaultsOff(): void {
        \Brain\Monkey\Functions\when('get_option')->justReturn('0');
    $this->assertFalse(hw_creator_email_dispatch_enabled());
    }

    public function testDigestCadenceSanitizer(): void {
        $this->assertSame('off', hw_reader_sanitize_digest_cadence('OFF'));
        $this->assertSame('instant', hw_reader_sanitize_digest_cadence('instant'));
        $this->assertSame('weekly', hw_reader_sanitize_digest_cadence('invalid_value'));
    }

    public function testCrossPostHtmlIncludesReaderAtlasCallout(): void {
        $html = hw_creator_build_crosspost_html('The Lantern Ferry', 'https://hearthwrite.test/story/lantern/', 'Chapter 1', '<p>Hello</p>');
        $this->assertStringContainsString('<h3>Chapter 1</h3>', $html);
        $this->assertStringContainsString('Interactive Reader Atlas', $html);
        $this->assertStringContainsString('https://hearthwrite.test/story/lantern/', $html);
    }

    public function testCommunitiesStaysHiddenPerDecision(): void {
        $nav = (string) file_get_contents(__DIR__ . '/../../wp-content/themes/kadence-child/PHP/core/HearthWriteGlobalNav.php');
        $this->assertStringContainsString('function hw_communities_visible()', $nav);
        $this->assertStringContainsString('return false;', $nav);
    }
}
