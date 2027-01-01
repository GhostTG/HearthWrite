<?php

use Brain\Monkey\Functions;

final class CreateStoryDraftValidationTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteAuthorDashboardCreateStoryData.php');
    }

    public function test_description_accepts_up_to_two_thousand_characters(): void {
        Functions\when('sanitize_key')->alias(static function ($value) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value));
        });
        Functions\when('sanitize_text_field')->returnArg(1);
        Functions\when('sanitize_textarea_field')->returnArg(1);
        Functions\when('sanitize_file_name')->returnArg(1);
        Functions\when('esc_url_raw')->returnArg(1);
        Functions\when('absint')->alias(static function ($value) {
            return abs((int) $value);
        });
        Functions\when('__')->returnArg(1);

        $payload = [
            'title' => 'Draft story',
            'description' => str_repeat('a', 2000),
            'subtitle' => 'A story hook',
            'content_rating' => 'teen',
            'primary_genre' => 1,
        ];

        $valid = hw_cs_validate_story_payload($payload);
        $too_long = hw_cs_validate_story_payload(array_merge($payload, [
            'description' => str_repeat('a', 2001),
        ]));

        $this->assertTrue($valid['ok']);
        $this->assertSame(2000, mb_strlen($valid['data']['description']));
        $this->assertFalse($too_long['ok']);
        $this->assertArrayHasKey('description', $too_long['errors']);
    }

    public function test_relaxed_draft_does_not_require_hook_or_content_rating(): void {
        Functions\when('sanitize_key')->alias(static function ($value) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value));
        });
        Functions\when('sanitize_text_field')->returnArg(1);
        Functions\when('sanitize_textarea_field')->returnArg(1);
        Functions\when('absint')->alias(static function ($value) {
            return abs((int) $value);
        });
        Functions\when('__')->returnArg(1);

        $valid = hw_cs_sanitize_identity_payload([
            'title' => 'Draft story',
            'synopsis' => str_repeat('a', 2000),
            'subtitle' => '',
            'content_rating' => '',
        ], true, true);
        $too_long = hw_cs_sanitize_identity_payload([
            'title' => 'Draft story',
            'synopsis' => str_repeat('a', 2001),
        ], true);

        $this->assertSame([], $valid['errors']);
        $this->assertSame(2000, mb_strlen($valid['data']['synopsis']));
        $this->assertArrayHasKey('synopsis', $too_long['errors']);
    }

    public function test_normal_draft_requires_hook_and_content_rating(): void {
        Functions\when('sanitize_key')->alias(static function ($value) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value));
        });
        Functions\when('sanitize_text_field')->returnArg(1);
        Functions\when('sanitize_textarea_field')->returnArg(1);
        Functions\when('__')->returnArg(1);

        $missing = hw_cs_sanitize_identity_payload([
            'title' => 'Draft story',
            'synopsis' => 'Description',
            'context' => 'onboarding',
        ], true);
        $complete = hw_cs_sanitize_identity_payload([
            'title' => 'Draft story',
            'subtitle' => 'A story hook',
            'synopsis' => 'Description',
            'content_rating' => 'teen',
        ], true);

        $this->assertArrayHasKey('subtitle', $missing['errors']);
        $this->assertArrayHasKey('content_rating', $missing['errors']);
        $this->assertSame([], $complete['errors']);
    }

    public function test_create_story_validation_relaxes_only_onboarding_drafts(): void {
        Functions\when('sanitize_key')->alias(static function ($value) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value));
        });
        Functions\when('sanitize_text_field')->returnArg(1);
        Functions\when('sanitize_textarea_field')->returnArg(1);
        Functions\when('sanitize_file_name')->returnArg(1);
        Functions\when('esc_url_raw')->returnArg(1);
        Functions\when('absint')->alias(static function ($value) {
            return abs((int) $value);
        });
        Functions\when('__')->returnArg(1);

        $draft = [
            'title' => 'Draft story',
            'description' => 'Description',
            'primary_genre' => 1,
        ];
        $normal = hw_cs_validate_story_payload($draft);
        $unverified_context = hw_cs_validate_story_payload(array_merge($draft, ['context' => 'onboarding']));
        $onboarding = hw_cs_validate_story_payload($draft, true);
        $onboarding_with_details = hw_cs_validate_story_payload(array_merge($draft, [
            'subtitle' => 'A story hook',
            'content_rating' => 'teen',
        ]), true);

        $this->assertFalse($normal['ok']);
        $this->assertArrayHasKey('subtitle', $normal['errors']);
        $this->assertArrayHasKey('content_rating', $normal['errors']);
        $this->assertFalse($unverified_context['ok']);
        $this->assertTrue($onboarding['ok']);
        $this->assertTrue($onboarding_with_details['ok']);
        $this->assertSame('A story hook', $onboarding_with_details['data']['subtitle']);
        $this->assertSame('teen', $onboarding_with_details['data']['content_rating']);
    }

    public function test_review_and_launch_keeps_hook_and_rating_as_gaps(): void {
        Functions\when('sanitize_key')->alias(static function ($value) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value));
        });
        Functions\when('sanitize_text_field')->returnArg(1);
        Functions\when('sanitize_textarea_field')->returnArg(1);
        Functions\when('get_user_meta')->justReturn([
            'title' => 'Draft story',
            'synopsis' => 'Description',
        ]);
        Functions\when('taxonomy_exists')->justReturn(false);
        Functions\when('__')->returnArg(1);

        $gaps = hw_cs_wizard_completion_gaps(0, 7);
        $gap_keys = array_column($gaps, 'key');

        $this->assertContains('subtitle', $gap_keys);
        $this->assertContains('content_rating', $gap_keys);
    }

    public function test_import_draft_details_keep_the_existing_primary_genre(): void {
        Functions\when('sanitize_text_field')->returnArg(1);
        Functions\when('sanitize_textarea_field')->returnArg(1);
        Functions\when('sanitize_key')->alias(static function ($value) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value));
        });
        Functions\when('wp_unslash')->returnArg(1);
        Functions\when('absint')->alias(static function ($value) {
            return abs((int) $value);
        });
        Functions\when('taxonomy_exists')->justReturn(true);
        Functions\when('get_terms')->justReturn([(object) ['term_id' => 7, 'name' => 'Fantasy', 'slug' => 'fantasy']]);
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('get_term')->justReturn((object) ['term_id' => 7]);

        $previous_post = $_POST;
        $_POST = [
            'title' => 'Imported story',
            'description' => str_repeat('a', 2000),
            'primary_genre' => '7',
            'subtitle' => 'Imported hook',
            'content_rating' => 'teen',
        ];

        try {
            $details = hw_import_validate_draft_details([]);
        } finally {
            $_POST = $previous_post;
        }

        $this->assertSame('Imported story', $details['title']);
        $this->assertSame(2000, strlen($details['description']));
        $this->assertSame(7, $details['primary_genre']);
        $this->assertSame('Imported hook', $details['subtitle']);
        $this->assertSame('teen', $details['content_rating']);
    }

    public function test_onboarding_import_draft_allows_optional_hook_and_rating(): void {
        Functions\when('sanitize_text_field')->returnArg(1);
        Functions\when('sanitize_textarea_field')->returnArg(1);
        Functions\when('sanitize_key')->alias(static function ($value) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value));
        });
        Functions\when('wp_unslash')->returnArg(1);
        Functions\when('wp_verify_nonce')->alias(static function ($nonce, $action) {
            return $nonce === 'valid-onboarding-nonce' && $action === 'hw_cs_onboarding_draft' ? 1 : false;
        });
        Functions\when('absint')->alias(static function ($value) {
            return abs((int) $value);
        });
        Functions\when('taxonomy_exists')->justReturn(true);
        Functions\when('get_terms')->justReturn([(object) ['term_id' => 7, 'name' => 'Fantasy', 'slug' => 'fantasy']]);
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('get_term')->justReturn((object) ['term_id' => 7]);

        $previous_post = $_POST;
        $_POST = [
            'title' => 'Imported story',
            'description' => 'Description',
            'primary_genre' => '7',
            'context' => 'onboarding',
            'onboarding_nonce' => 'valid-onboarding-nonce',
        ];

        try {
            $without_optional_fields = hw_import_validate_draft_details([]);
            $_POST['subtitle'] = str_repeat('é', 160);
            $_POST['content_rating'] = 'teen';
            $with_optional_fields = hw_import_validate_draft_details([]);
        } finally {
            $_POST = $previous_post;
        }

        $this->assertSame('', $without_optional_fields['subtitle']);
        $this->assertSame('', $without_optional_fields['content_rating']);
        $this->assertSame(str_repeat('é', 160), $with_optional_fields['subtitle']);
        $this->assertSame('teen', $with_optional_fields['content_rating']);
        $this->assertFalse(hw_cs_is_onboarding_draft_request(['context' => 'onboarding']));
        $this->assertTrue(hw_cs_is_onboarding_draft_request([
            'context' => 'onboarding',
            'onboarding_nonce' => 'valid-onboarding-nonce',
        ]));
    }

    public function test_ai_disclosure_validation_defaults_to_human_written_and_accepts_valid_modes(): void {
        Functions\when('sanitize_key')->alias(static function ($value) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value));
        });
        Functions\when('sanitize_text_field')->returnArg(1);
        Functions\when('sanitize_textarea_field')->returnArg(1);
        Functions\when('sanitize_file_name')->returnArg(1);
        Functions\when('esc_url_raw')->returnArg(1);
        Functions\when('absint')->alias(static function ($value) {
            return abs((int) $value);
        });
        Functions\when('__')->returnArg(1);

        $base = [
            'title' => 'Draft story',
            'description' => 'Description',
            'subtitle' => 'Hook',
            'content_rating' => 'teen',
            'primary_genre' => 1,
        ];

        $defaulted = hw_cs_validate_story_payload($base);
        $invalid = hw_cs_validate_story_payload(array_merge($base, ['ai_disclosure' => 'bogus']));
        $assisted = hw_cs_validate_story_payload(array_merge($base, ['ai_disclosure' => 'ai_assisted_editing']));
        $generated = hw_cs_validate_story_payload(array_merge($base, ['ai_disclosure' => 'ai_generated']));

        $this->assertSame('human_written', $defaulted['data']['ai_disclosure']);
        $this->assertSame('human_written', $invalid['data']['ai_disclosure']);
        $this->assertSame('ai_assisted_editing', $assisted['data']['ai_disclosure']);
        $this->assertSame('ai_generated', $generated['data']['ai_disclosure']);
    }
}
