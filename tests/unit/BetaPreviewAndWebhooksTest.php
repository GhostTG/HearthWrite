<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;

if (!class_exists('WP_Error')) {
    class WP_Error {
        public string $code;
        public string $message;
        /** @var mixed */
        public $data;
        /** @param mixed $data */
        public function __construct(string $code = '', string $message = '', $data = '') {
            $this->code = $code;
            $this->message = $message;
            $this->data = $data;
        }
        public function get_error_code(): string { return $this->code; }
        public function get_error_message(): string { return $this->message; }
    }
}

final class BetaPreviewAndWebhooksTest extends HearthwriteUnitTestCase {
    public static function set_up_before_class(): void {
        parent::set_up_before_class();
        Monkey\setUp();
        Functions\when('add_filter')->justReturn(true);
        Functions\when('add_action')->justReturn(true);
        self::require_module('HearthWriteAuthorWebhooks.php');
        self::require_module('HearthWriteBetaPreview.php');
        Monkey\tearDown();
    }

    public function set_up(): void {
        parent::set_up();
        Functions\when('__')->returnArg();
        Functions\when('wp_parse_url')->alias(static fn (string $url) => parse_url($url));
    }

    public function test_discord_webhook_validation_enforces_https_and_allowlist(): void {
        $this->assertTrue(hw_author_webhook_validate_url('https://discord.com/api/webhooks/123456789/abcDEF_09-xyz', 'discord'));
        $this->assertTrue(hw_author_webhook_validate_url('https://discordapp.com/api/webhooks/987654321/token_123', 'discord'));

        $this->assertInstanceOf(WP_Error::class, hw_author_webhook_validate_url('http://discord.com/api/webhooks/123/abc', 'discord'));
        $this->assertInstanceOf(WP_Error::class, hw_author_webhook_validate_url('https://evil.example/api/webhooks/123/abc', 'discord'));
        $this->assertInstanceOf(WP_Error::class, hw_author_webhook_validate_url('https://discord.com/api/v10/channels/123', 'discord'));
    }

    public function test_custom_webhook_validation_blocks_ssrf_targets(): void {
        $this->assertInstanceOf(WP_Error::class, hw_author_webhook_validate_url('https://127.0.0.1/hook', 'custom'));
        $this->assertInstanceOf(WP_Error::class, hw_author_webhook_validate_url('https://10.0.0.5/hook', 'custom'));
        $this->assertInstanceOf(WP_Error::class, hw_author_webhook_validate_url('https://169.254.169.254/latest/meta-data/', 'custom'));
        $this->assertInstanceOf(WP_Error::class, hw_author_webhook_validate_url('https://192.168.1.10/hook', 'custom'));
        $this->assertInstanceOf(WP_Error::class, hw_author_webhook_validate_url('https://localhost/hook', 'custom'));

        $privateResolver = static fn (string $host): array => ['10.20.30.40'];
        $this->assertInstanceOf(WP_Error::class, hw_author_webhook_validate_url('https://hooks.example.com/events', 'custom', $privateResolver));

        $publicResolver = static fn (string $host): array => ['93.184.216.34'];
        $this->assertTrue(hw_author_webhook_validate_url('https://hooks.example.com/events', 'custom', $publicResolver));
    }

    public function test_hmac_signature_and_paragraph_numbering(): void {
        $sig = hw_author_webhook_sign_payload('{"event":"chapter.published"}', 'supersecret');
        $this->assertStringStartsWith('sha256=', $sig);
        $this->assertSame(71, strlen($sig));

        $numbered = hw_beta_number_paragraphs('<p>First.</p><p aria-hidden="true">Decoy</p><p>Second.</p>');
        $this->assertSame(2, $numbered['count']);
        $this->assertStringContainsString('data-hw-beta-para="1"', $numbered['html']);
        $this->assertStringContainsString('data-hw-beta-para="2"', $numbered['html']);
        $this->assertStringNotContainsString('aria-hidden="true" data-hw-beta-para', $numbered['html']);
    }
}
