<?php

/**
 * Profile / Studio / nav progression surfaces must not write on render.
 */
final class GamReadOnlyRenderTest extends HearthwriteTestCase {

    /** @var int */
    private $user_id;

    /** @var int */
    private $writes;

    public function set_up() {
        parent::set_up();
        $this->user_id = (int) self::factory()->user->create();
        update_user_meta($this->user_id, 'hw_reader_xp', 42);
        update_user_meta($this->user_id, 'hw_author_xp', 77);
        update_user_meta($this->user_id, 'hw_reader_tier_slug', 'kindling');
        update_user_meta($this->user_id, 'hw_author_tier_slug', 'ember-spark');
        $this->writes = 0;
    }

    private function start_write_counter(): void {
        $this->writes = 0;
        add_filter('query', [$this, 'count_write_query']);
    }

    private function stop_write_counter(): void {
        remove_filter('query', [$this, 'count_write_query']);
    }

    /**
     * @param string $sql
     * @return string
     */
    public function count_write_query($sql) {
        if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', (string) $sql)) {
            $this->writes++;
        }
        return $sql;
    }

    public function test_reader_tier_card_is_read_only(): void {
        $this->assertTrue(function_exists('hw_reader_milestones_tier_card'));
        $xp_before = (int) get_user_meta($this->user_id, 'hw_reader_xp', true);
        $this->start_write_counter();
        $card = hw_reader_milestones_tier_card($this->user_id);
        $this->stop_write_counter();

        $this->assertSame(42, (int) ($card['xp'] ?? 0));
        $this->assertSame($xp_before, (int) get_user_meta($this->user_id, 'hw_reader_xp', true));
        $this->assertSame(0, $this->writes);
    }

    public function test_author_tier_card_is_read_only(): void {
        $this->assertTrue(function_exists('hw_author_milestones_tier_card'));
        $xp_before = (int) get_user_meta($this->user_id, 'hw_author_xp', true);
        $this->start_write_counter();
        $card = hw_author_milestones_tier_card($this->user_id);
        $this->stop_write_counter();

        $this->assertSame(77, (int) ($card['xp'] ?? 0));
        $this->assertSame($xp_before, (int) get_user_meta($this->user_id, 'hw_author_xp', true));
        $this->assertSame(0, $this->writes);
    }

    public function test_nav_progression_title_is_read_only(): void {
        $this->assertTrue(function_exists('hw_profile_progression_title_data'));
        update_user_meta($this->user_id, 'hw_profile_show_progression_title', '1');
        $this->start_write_counter();
        $title = hw_profile_progression_title_data($this->user_id);
        $this->stop_write_counter();

        $this->assertNotNull($title);
        $this->assertSame(0, $this->writes);
    }

    public function test_calling_xp_dampener_is_gone(): void {
        $this->assertFalse(function_exists('hw_progression_calling_xp_amount'));
        $this->assertFalse(function_exists('hw_progression_calling_verb_map'));
    }

    public function test_profile_rpg_shortcode_is_read_only_and_preserves_pending_unlocks(): void {
        $this->assertTrue(function_exists('hw_profile_rpg_shortcode'));
        $this->become_user($this->user_id);
        update_user_meta($this->user_id, 'hw_reader_genre_prefs', ['fantasy']);
        update_user_meta($this->user_id, 'hw_progression_pending_unlocks', [[
            'type' => 'badge',
            'family' => 'reader_chapters',
            'tier' => 1,
            'title' => 'Chapter Path',
            'metal' => 'Bronze',
            'track' => 'reader',
            'at' => time(),
        ]]);

        $this->start_write_counter();
        $html = hw_profile_rpg_shortcode(['user' => $this->user_id]);
        $this->stop_write_counter();

        $this->assertSame(0, $this->writes, 'Profile GET render must perform zero DB writes (no daily visit grant or pending unlock wipe).');
        $still_pending = get_user_meta($this->user_id, 'hw_progression_pending_unlocks', true);
        $this->assertIsArray($still_pending);
        $this->assertCount(1, $still_pending, 'Pending badge unlocks must remain intact until POST ack.');
        $this->assertStringContainsString('Chapter Path', $html);
        $this->assertStringNotContainsString('data-pending="[]"', $html);
    }
}
