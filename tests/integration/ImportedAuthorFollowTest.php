<?php

/**
 * Imported authors are followable. The toggle used to reject every
 * attribution-only account, so a Follow pill on an imported byline
 * returned "Not allowed" and wrote nothing. Orphans stay rejected.
 */
final class ImportedAuthorFollowTest extends HearthwriteTestCase {

    public function set_up() {
        parent::set_up();
        delete_option('hw_social_graph_db_v');
        hw_social_graph_install();
    }

    public function test_following_an_imported_author_persists_and_toggles_off(): void {
        $reader = (int) self::factory()->user->create();
        $author = (int) self::factory()->user->create();
        $this->assertTrue(hw_account_mark_imported_author($author, 'classic'));
        $this->assertTrue(hw_account_is_imported_author($author));
        $this->assertFalse(hw_social_user_exists($author));

        $on = hw_user_follow_toggle($reader, $author);
        $this->assertTrue($on['ok'], $on['error'] ?? '');
        $this->assertTrue($on['following']);
        $this->assertTrue(hw_user_is_following($reader, $author));

        $off = hw_user_follow_toggle($reader, $author);
        $this->assertTrue($off['ok'], $off['error'] ?? '');
        $this->assertFalse($off['following']);
        $this->assertFalse(hw_user_is_following($reader, $author));
    }

    public function test_orphan_author_follow_is_rejected(): void {
        $reader = (int) self::factory()->user->create();
        $orphan = (int) self::factory()->user->create();
        $orphan_key = 'hw_is_orphan_author';
        update_user_meta($orphan, $orphan_key, '1');

        $result = hw_user_follow_toggle($reader, $orphan);
        $this->assertFalse($result['ok']);
        $this->assertFalse(hw_user_is_following($reader, $orphan));
    }

    public function test_home_payload_marks_imported_authors_followable(): void {
        $author = (int) self::factory()->user->create();
        hw_account_mark_imported_author($author, 'classic');

        $state = hw_home_h3_follow_state([$author]);
        $this->assertArrayHasKey($author, $state);
        $this->assertTrue($state[$author]['followable']);
        $this->assertFalse($state[$author]['following']);
    }
}
