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
}
