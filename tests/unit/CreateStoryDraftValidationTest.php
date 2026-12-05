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
        ], true);
        $too_long = hw_cs_sanitize_identity_payload([
            'title' => 'Draft story',
            'synopsis' => str_repeat('a', 2001),
        ], true);

        $this->assertSame([], $valid['errors']);
        $this->assertSame(2000, mb_strlen($valid['data']['synopsis']));
        $this->assertArrayHasKey('synopsis', $too_long['errors']);
    }

    public function test_import_draft_details_keep_the_existing_primary_genre(): void {
        Functions\when('sanitize_text_field')->returnArg(1);
        Functions\when('sanitize_textarea_field')->returnArg(1);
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
        ];

        try {
            $details = hw_import_validate_draft_details([]);
        } finally {
            $_POST = $previous_post;
        }

        $this->assertSame('Imported story', $details['title']);
        $this->assertSame(2000, strlen($details['description']));
        $this->assertSame(7, $details['primary_genre']);
    }
}
