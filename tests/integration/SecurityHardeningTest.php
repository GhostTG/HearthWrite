<?php

/**
 * Secret handling and payload redaction.
 */
final class SecurityHardeningTest extends HearthwriteTestCase {

    public function test_secret_reads_constant_not_option() {
        if (!defined('HW_SECURITY_TEST_SECRET')) {
            define('HW_SECURITY_TEST_SECRET', 'from-constant');
        }
        update_option('HW_SECURITY_TEST_SECRET', 'from-option');
        $this->assertSame('from-constant', hw_secret('HW_SECURITY_TEST_SECRET'));
        delete_option('HW_SECURITY_TEST_SECRET');
    }

    public function test_secret_rejects_option_style_names() {
        $this->assertSame('', hw_secret('not a name'));
        $this->assertSame('', hw_secret('hw-stripe-secret-key'));
    }

    public function test_publishable_key_is_client_safe_secret_is_not() {
        $this->assertTrue(hw_secret_is_client_safe('HW_STRIPE_PUBLISHABLE_KEY'));
        $this->assertFalse(hw_secret_is_client_safe('HW_STRIPE_SECRET_KEY'));
        $this->assertFalse(hw_secret_is_client_safe('HW_SUPABASE_ANON_KEY'));
        $this->assertFalse(hw_secret_is_client_safe('SUPABASE_SERVICE_ROLE_KEY'));
    }

    public function test_redact_payload_strips_secret_keys_and_stripe_sk() {
        $clean = hw_security_redact_payload([
            'ok' => true,
            'api_secret' => 'should-not-leak',
            'supabase' => ['url' => 'https://example.supabase.co'],
            'note' => 'prefix sk_live_abcdefghijklmnopqrstuvwxyz and done',
        ]);
        $this->assertTrue($clean['ok']);
        $this->assertArrayNotHasKey('api_secret', $clean);
        $this->assertArrayNotHasKey('supabase', $clean);
        $this->assertStringNotContainsString('sk_live_', $clean['note']);
        $this->assertStringContainsString('[redacted]', $clean['note']);
    }

    public function test_supabase_public_config_is_empty() {
        $this->assertSame([], hw_supabase_public_config());
    }

    public function test_request_helpers_sanitize() {
        $src = [
            'id' => '42abc',
            'tag' => 'General!!!',
            'title' => "  hello \n <b>x</b>  ",
        ];
        $this->assertSame(42, hw_request_absint('id', $src));
        $this->assertSame('general', hw_request_key('tag', $src));
        $this->assertSame('hello x', hw_request_text('title', 80, $src));
    }
}
