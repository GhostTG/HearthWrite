<?php

use Brain\Monkey;
use Brain\Monkey\Functions;

/**
 * Pure-unit security tests for Google OAuth signup/login helpers.
 */
final class AuthGoogleTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        if (!class_exists('WP_User')) {
            eval('class WP_User { public $ID = 0; public $user_login = ""; public function __construct($id = 0, $login = "") { $this->ID = (int) $id; $this->user_login = (string) $login; } }');
        }
        Monkey\setUp();
        Functions\when('add_action')->justReturn(true);
        self::require_module('HearthWriteSecurity.php');
        self::require_module('HearthWriteAuthGoogle.php');
        Monkey\tearDown();
    }

    protected function tear_down() {
        unset($_COOKIE['hw_gpending'], $_COOKIE['hw_gstate']);
        putenv('HW_GOOGLE_CLIENT_ID');
        putenv('HW_GOOGLE_CLIENT_SECRET');
        parent::tear_down();
    }

    public function test_secret_catalog_and_redaction_cover_google_oauth(): void {
        $catalog = hw_secret_catalog();
        $this->assertArrayHasKey('HW_GOOGLE_CLIENT_ID', $catalog);
        $this->assertArrayHasKey('HW_GOOGLE_CLIENT_SECRET', $catalog);
        $this->assertFalse($catalog['HW_GOOGLE_CLIENT_ID']['client']);
        $this->assertFalse($catalog['HW_GOOGLE_CLIENT_SECRET']['client']);

        $redacted = hw_security_redact_payload('token GOCSPX-abcDEF1234567890_xyz');
        $this->assertStringNotContainsString('GOCSPX-abcDEF1234567890_xyz', (string) $redacted);
    }

    public function test_configured_and_button_markup_never_leak_client_secret(): void {
        $this->assertFalse(hw_auth_google_configured());
        $this->assertSame('', hw_auth_google_button_markup('login'));

        putenv('HW_GOOGLE_CLIENT_ID=test-client-id.apps.googleusercontent.com');
        putenv('HW_GOOGLE_CLIENT_SECRET=GOCSPX-super-secret-value-12345');
        $this->assertTrue(hw_auth_google_configured());

        Functions\when('admin_url')->alias(static fn($p = '') => 'https://hearthwrite.test/wp-admin/' . ltrim((string) $p, '/'));
        Functions\when('add_query_arg')->alias(static fn($args, $url) => $url . '?' . http_build_query((array) $args));
        Functions\when('wp_validate_redirect')->alias(static fn($u, $fb = '') => str_starts_with((string) $u, 'https://hearthwrite.test/') ? (string) $u : (string) $fb);
        Functions\when('__')->returnArg();
        Functions\when('esc_url')->returnArg();
        Functions\when('esc_html')->returnArg();

        $html = hw_auth_google_button_markup('register', 'https://hearthwrite.test/library/');
        $this->assertStringContainsString('hw_google_start', $html);
        $this->assertStringNotContainsString('GOCSPX-super-secret-value-12345', $html);
    }

    public function test_start_url_strips_external_open_redirect_and_normalizes_intent(): void {
        Functions\when('admin_url')->alias(static fn($p = '') => 'https://hearthwrite.test/wp-admin/' . ltrim((string) $p, '/'));
        Functions\when('add_query_arg')->alias(static fn($args, $url) => $url . '?' . http_build_query((array) $args));
        Functions\when('wp_validate_redirect')->alias(static fn($u, $fb = '') => str_starts_with((string) $u, 'https://hearthwrite.test/') ? (string) $u : (string) $fb);

        $evil = hw_auth_google_start_url('admin', 'https://evil.example/phish');
        $this->assertStringContainsString('intent=register', $evil);
        $this->assertStringNotContainsString('evil.example', $evil);
        $this->assertStringNotContainsString('redirect_to', $evil);

        $safe = hw_auth_google_start_url('login', 'https://hearthwrite.test/explore/');
        $this->assertStringContainsString('intent=login', $safe);
        $this->assertStringContainsString('redirect_to=', $safe);
    }

    public function test_pkce_challenge_matches_rfc7636_s256(): void {
        // RFC 7636 Appendix B test vector.
        $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
        $this->assertSame('E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', hw_auth_google_pkce_challenge($verifier));
    }

    public function test_validate_profile_enforces_strict_boolean_email_verified(): void {
        Functions\when('sanitize_text_field')->alias(static fn($v) => trim((string) $v));
        Functions\when('sanitize_email')->alias(static fn($v) => trim((string) $v));
        Functions\when('is_email')->alias(static fn($v) => (bool) filter_var($v, FILTER_VALIDATE_EMAIL));

        // String "false" must NOT pass!
        $this->assertNull(hw_auth_google_validate_profile([
            'sub' => '1001',
            'email' => 'reader@gmail.com',
            'email_verified' => 'false',
            'name' => 'Reader',
        ]));
        $this->assertNull(hw_auth_google_validate_profile([
            'sub' => '1001',
            'email' => 'reader@gmail.com',
            'email_verified' => false,
        ]));
        $this->assertNull(hw_auth_google_validate_profile([
            'sub' => '',
            'email' => 'reader@gmail.com',
            'email_verified' => true,
        ]));

        $valid = hw_auth_google_validate_profile([
            'sub' => '1001',
            'email' => 'reader@gmail.com',
            'email_verified' => true,
            'name' => 'Aurelia',
        ]);
        $this->assertSame(['sub' => '1001', 'email' => 'reader@gmail.com', 'name' => 'Aurelia'], $valid);
    }

    public function test_pending_get_rejects_malformed_cookie_and_hashes_valid_token(): void {
        Functions\when('wp_unslash')->returnArg();
        Functions\when('sanitize_text_field')->returnArg();

        $_COOKIE['hw_gpending'] = 'not-valid-hex-token!';
        Functions\expect('get_transient')->never();
        $empty = hw_auth_google_pending_get();
        $this->assertNull($empty);

        $token = str_repeat('a', 48);
        $_COOKIE['hw_gpending'] = $token;
        $expected_key = 'hw_gpending_' . hash('sha256', $token);
        Functions\expect('get_transient')->once()->with($expected_key)->andReturn([
            'sub' => 'sub-42',
            'email' => 'writer@gmail.com',
            'name' => 'Writer',
            'suggested_username' => 'writer',
            'redirect_to' => '/studio/',
        ]);
        $pending = hw_auth_google_pending_get();
        $this->assertIsArray($pending);
        $this->assertSame('sub-42', $pending['sub']);
        $this->assertSame('writer@gmail.com', $pending['email']);
    }

    public function test_validate_username_rejects_drift_reserved_and_taken_names(): void {
        Functions\when('sanitize_user')->alias(static fn($u, $strict = false) => preg_replace('/[^a-zA-Z0-9_\-.@ ]/', '', (string) $u));
        Functions\when('validate_username')->alias(static fn($u) => preg_match('/^[a-zA-Z0-9_\-]+$/', (string) $u) === 1);
        Functions\when('apply_filters')->alias(static fn($tag, $val) => $val);
        Functions\when('username_exists')->alias(static fn($u) => $u === 'taken_user');

        $this->assertFalse(hw_auth_google_validate_username('ab')['ok']);
        $this->assertFalse(hw_auth_google_validate_username('admin')['ok']);
        $this->assertFalse(hw_auth_google_validate_username('HearthWrite')['ok']);
        $this->assertFalse(hw_auth_google_validate_username('bad<script>name')['ok']);
        $this->assertFalse(hw_auth_google_validate_username('taken_user')['ok']);

        $ok = hw_auth_google_validate_username('ember_scribe');
        $this->assertTrue($ok['ok']);
        $this->assertSame('ember_scribe', $ok['username']);
    }

    public function test_can_autolink_blocks_privileged_and_sub_mismatch_and_rotates_unverified(): void {
        $admin = new WP_User(1, 'admin');
        Functions\when('user_can')->alias(static fn($u, $cap) => $u->ID === 1 && $cap === 'manage_options');
        Functions\when('get_user_meta')->alias(static function ($uid, $key) {
            if ($uid === 2 && $key === 'hw_google_sub') {
                return 'different-sub-999';
            }
            if ($uid === 3 && $key === 'hw_google_sub') {
                return '';
            }
            if ($uid === 3 && $key === 'hw_email_verified') {
                return '';
            }
            if ($uid === 4 && $key === 'hw_google_sub') {
                return '';
            }
            if ($uid === 4 && $key === 'hw_email_verified') {
                return '1';
            }
            return '';
        });

        // Privileged user blocked from silent auto-link.
        $r_admin = hw_auth_google_can_autolink_user($admin, 'sub-1');
        $this->assertFalse($r_admin['ok']);
        $this->assertSame('privileged', $r_admin['reason']);

        // Existing different Google sub cannot be overwritten.
        $mismatch = new WP_User(2, 'linked_user');
        $r_mismatch = hw_auth_google_can_autolink_user($mismatch, 'sub-new');
        $this->assertFalse($r_mismatch['ok']);
        $this->assertSame('sub_mismatch', $r_mismatch['reason']);

        // Unverified local account triggers password rotation + session revocation.
        $unverified = new WP_User(3, 'pre_registered');
        $r_unverified = hw_auth_google_can_autolink_user($unverified, 'sub-3');
        $this->assertTrue($r_unverified['ok']);
        $this->assertTrue($r_unverified['rotate_password']);

        // Verified local account links cleanly without password rotation.
        $verified = new WP_User(4, 'verified_reader');
        $r_verified = hw_auth_google_can_autolink_user($verified, 'sub-4');
        $this->assertTrue($r_verified['ok']);
        $this->assertFalse($r_verified['rotate_password']);
    }

    public function test_suggest_username_handles_collisions_and_short_names(): void {
        Functions\when('sanitize_user')->alias(static fn($u) => (string) $u);
        Functions\when('username_exists')->alias(static fn($u) => in_array($u, ['jane-doe', 'jane-doe-2'], true));
        Functions\when('wp_rand')->justReturn(4242);

        $this->assertSame('jane-doe-3', hw_auth_google_suggest_username('Jane Doe!', 'jane@gmail.com'));
        $this->assertSame('reader', hw_auth_google_suggest_username('!!', 'a@b.co'));
    }
}
