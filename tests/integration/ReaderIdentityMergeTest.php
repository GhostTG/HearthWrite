<?php

/**
 * Locks guest-to-account identity merge.
 *
 * Two things are being protected here.
 *
 * The first is data loss. A same-table `INSERT ... SELECT` in MySQL silently
 * selects zero rows unless the source is wrapped in a derived table, and the
 * merge deletes the guest rows immediately afterwards. That combination once
 * destroyed real reader data. Every assertion that a row survived a merge is
 * guarding that bug, not just checking arithmetic.
 *
 * The second is coverage. Seven reader-keyed tables were never merged at all,
 * so signing up quietly cost the reader their lists, notifications, origins and
 * signal history. The registry closed that, and these tests keep it closed.
 */
final class ReaderIdentityMergeTest extends HearthwriteTestCase {

    /** @var string */
    private $guest = '';

    /** @var string */
    private $user_key;

    /** @var int */
    private $user_id;

    /** @var int */
    private $story_id;

    public function set_up() {
        parent::set_up();
        $this->guest = $this->guest_key('merge_src');
        $this->user_id = (int) self::factory()->user->create();
        $this->user_key = 'user_' . $this->user_id;
        $this->story_id = $this->make_story();
    }

    /**
     * @param string $suffix
     * @param array<string,mixed> $row
     */
    private function seed($suffix, array $row, $resolver = 'table') {
        global $wpdb;
        $table = $resolver === 'tracking' ? hw_tracking_table($suffix) : hw_table_name($suffix);
        $wpdb->insert($table, $row);
        return (int) $wpdb->insert_id;
    }

    /**
     * @param string $suffix
     * @return array<string,mixed>|null
     */
    private function row($suffix, array $where, $resolver = 'table') {
        global $wpdb;
        $table = $resolver === 'tracking' ? hw_tracking_table($suffix) : hw_table_name($suffix);

        $clauses = [];
        $values = [];
        foreach ($where as $column => $value) {
            $column = preg_replace('/[^a-z0-9_]/i', '', (string) $column);
            $clauses[] = "`{$column}` = %s";
            $values[] = $value;
        }

        $sql = "SELECT * FROM `{$table}` WHERE " . implode(' AND ', $clauses) . ' LIMIT 1';
        return $wpdb->get_row($wpdb->prepare($sql, $values), ARRAY_A);
    }

    private function merge() {
        return hw_merge_reader_identity($this->guest, $this->user_key);
    }

    public function test_registry_covers_every_reader_keyed_table() {
        global $wpdb;

        $registered = hw_reader_keyed_stores();
        $prefix = $wpdb->prefix . 'hw_';

        $tables = (array) $wpdb->get_col($wpdb->prepare(
            'SELECT DISTINCT TABLE_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = %s AND TABLE_NAME LIKE %s',
            'reader_key',
            $wpdb->esc_like($prefix) . '%'
        ));

        $this->assertNotEmpty($tables, 'schema probe found no reader-keyed tables');

        $missing = [];
        foreach ($tables as $table) {
            $suffix = substr((string) $table, strlen($wpdb->prefix));
            if (!isset($registered[$suffix])) {
                $missing[] = $suffix;
            }
        }

        $this->assertSame([], $missing, 'reader-keyed tables absent from hw_reader_keyed_stores()');
    }

    public function test_every_descriptor_is_well_formed() {
        foreach (hw_reader_keyed_stores() as $name => $store) {
            $this->assertContains(
                $store['strategy'],
                ['upsert', 'insert_ignore', 'reassign', 'callback', 'via'],
                "{$name} has an unknown strategy"
            );
            $this->assertContains($store['resolver'], ['table', 'tracking'], "{$name} has an unknown resolver");

            if ($store['strategy'] === 'callback') {
                $this->assertTrue(function_exists($store['callback']), "{$name} callback is missing");
            }
            if ($store['strategy'] === 'via') {
                $this->assertArrayHasKey($store['via'], hw_reader_keyed_stores(), "{$name} points at an unknown store");
            }
            foreach ($store['merge'] as $column => $op) {
                $this->assertContains(
                    $op,
                    ['newer', 'positive', 'greatest', 'least', 'sum'],
                    "{$name}.{$column} uses an unknown merge op"
                );
            }
        }
    }

    /**
     * The regression that motivated the derived-table wrapper: a guest row with
     * no matching user row must survive, not vanish.
     */
    public function test_guest_only_rows_are_carried_over_not_destroyed() {
        $this->seed('hw_reader_interactions', [
            'story_id' => $this->story_id,
            'reader_key' => $this->guest,
            'interaction_type' => 'follow',
            'interaction_value' => 1,
            'user_id' => 0,
        ]);

        $this->merge();

        $this->assertSame(0, $this->count_reader_rows('hw_reader_interactions', $this->guest));
        $moved = $this->row('hw_reader_interactions', [
            'reader_key' => $this->user_key,
            'story_id' => $this->story_id,
        ]);
        $this->assertNotNull($moved, 'guest interaction was deleted instead of merged');
        $this->assertSame('follow', $moved['interaction_type']);
        $this->assertSame($this->user_id, (int) $moved['user_id'], 'merged row should be stamped with the account');
    }

    public function test_colliding_rows_upsert_instead_of_erroring() {
        foreach ([$this->guest, $this->user_key] as $key) {
            $this->seed('hw_reader_interactions', [
                'story_id' => $this->story_id,
                'reader_key' => $key,
                'interaction_type' => 'favorite',
                'interaction_value' => $key === $this->guest ? 5 : 1,
                'user_id' => 0,
            ]);
        }

        $this->merge();

        $this->assertSame(0, $this->count_reader_rows('hw_reader_interactions', $this->guest));
        $this->assertSame(1, $this->count_reader_rows('hw_reader_interactions', $this->user_key));

        $row = $this->row('hw_reader_interactions', [
            'reader_key' => $this->user_key,
            'interaction_type' => 'favorite',
        ]);
        $this->assertSame(5, (int) $row['interaction_value'], 'the guest value should win');
    }

    /**
     * Reading as a guest then logging in must never move a reader backwards.
     */
    public function test_progress_takes_the_high_water_mark() {
        $chapter_id = $this->make_chapter($this->story_id);

        $this->seed('hw_tracking_state', [
            'story_id' => $this->story_id,
            'chapter_id' => $chapter_id,
            'reader_key' => $this->user_key,
            'active_seconds' => 30,
            'milestone_reached' => 25,
            'completed' => 0,
        ], 'tracking');

        $this->seed('hw_tracking_state', [
            'story_id' => $this->story_id,
            'chapter_id' => $chapter_id,
            'reader_key' => $this->guest,
            'active_seconds' => 900,
            'milestone_reached' => 100,
            'completed' => 1,
        ], 'tracking');

        $this->merge();

        $row = $this->row('hw_tracking_state', [
            'reader_key' => $this->user_key,
            'chapter_id' => $chapter_id,
        ], 'tracking');

        $this->assertSame(900, (int) $row['active_seconds']);
        $this->assertSame(100, (int) $row['milestone_reached']);
        $this->assertSame(1, (int) $row['completed']);
    }

    public function test_progress_is_not_lowered_when_the_account_is_further_along() {
        $chapter_id = $this->make_chapter($this->story_id);

        $this->seed('hw_tracking_state', [
            'story_id' => $this->story_id,
            'chapter_id' => $chapter_id,
            'reader_key' => $this->user_key,
            'active_seconds' => 900,
            'milestone_reached' => 100,
            'completed' => 1,
        ], 'tracking');

        $this->seed('hw_tracking_state', [
            'story_id' => $this->story_id,
            'chapter_id' => $chapter_id,
            'reader_key' => $this->guest,
            'active_seconds' => 5,
            'milestone_reached' => 10,
            'completed' => 0,
        ], 'tracking');

        $this->merge();

        $row = $this->row('hw_tracking_state', [
            'reader_key' => $this->user_key,
            'chapter_id' => $chapter_id,
        ], 'tracking');

        $this->assertSame(900, (int) $row['active_seconds'], 'a stale guest session must not reset progress');
        $this->assertSame(1, (int) $row['completed']);
    }

    public function test_marks_are_deduplicated_rather_than_duplicated() {
        $chapter_id = $this->make_chapter($this->story_id);

        foreach ([$this->guest, $this->user_key] as $key) {
            $this->seed('hw_tracking_marks', [
                'story_id' => $this->story_id,
                'chapter_id' => $chapter_id,
                'reader_key' => $key,
                'mark_type' => 'opened',
            ], 'tracking');
        }
        $this->seed('hw_tracking_marks', [
            'story_id' => $this->story_id,
            'chapter_id' => $chapter_id,
            'reader_key' => $this->guest,
            'mark_type' => 'completed',
        ], 'tracking');

        $this->merge();

        global $wpdb;
        $table = hw_tracking_table('hw_tracking_marks');
        $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$table}` WHERE reader_key = %s",
            $this->guest
        )));
        $this->assertSame(2, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$table}` WHERE reader_key = %s",
            $this->user_key
        )), 'opened should dedupe, completed should carry over');
    }

    public function test_append_only_logs_are_reassigned_wholesale() {
        for ($i = 0; $i < 3; $i++) {
            $this->seed('hw_tracking_events', [
                'story_id' => $this->story_id,
                'reader_key' => $this->guest,
                'event_type' => 'open',
            ], 'tracking');
        }

        $this->merge();

        global $wpdb;
        $table = hw_tracking_table('hw_tracking_events');
        $this->assertSame(3, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$table}` WHERE reader_key = %s",
            $this->user_key
        )));
    }

    public function test_notifications_follow_the_reader() {
        $this->seed('hw_notifications', [
            'reader_key' => $this->guest,
            'type' => 'chapter_published',
            'story_id' => $this->story_id,
        ]);

        $this->merge();

        $this->assertSame(0, $this->count_reader_rows('hw_notifications', $this->guest));
        $this->assertSame(1, $this->count_reader_rows('hw_notifications', $this->user_key));
    }

    public function test_signal_counts_are_summed_and_first_seen_is_preserved() {
        // The unique key on the signal tables includes user_id, so this only
        // folds if the guest row is stamped on the way in. Rows written while
        // logged in already carry the account id; guest rows carry 0.
        $seeds = [
            [$this->user_key, $this->user_id, 4, '2026-02-01 00:00:00'],
            [$this->guest, 0, 7, '2026-01-01 00:00:00'],
        ];
        foreach ($seeds as $seed) {
            $this->seed('hw_reader_geo_signals', [
                'story_id' => $this->story_id,
                'reader_key' => $seed[0],
                'user_id' => $seed[1],
                'country_code' => 'US',
                'signal_count' => $seed[2],
                'first_seen_at' => $seed[3],
                'last_seen_at' => $seed[3],
            ]);
        }

        $this->merge();

        $row = $this->row('hw_reader_geo_signals', [
            'reader_key' => $this->user_key,
            'country_code' => 'US',
        ]);

        $this->assertNotNull($row);
        $this->assertSame(11, (int) $row['signal_count'], 'both halves came from the same person');
        $this->assertSame('2026-01-01 00:00:00', $row['first_seen_at'], 'earliest sighting wins');
        $this->assertSame('2026-02-01 00:00:00', $row['last_seen_at'], 'latest sighting wins');
    }

    public function test_guest_only_signals_are_carried_over() {
        $this->seed('hw_reader_device_signals', [
            'story_id' => $this->story_id,
            'reader_key' => $this->guest,
            'user_id' => 0,
            'device_type' => 'mobile',
            'signal_count' => 3,
        ]);

        $this->merge();

        $row = $this->row('hw_reader_device_signals', [
            'reader_key' => $this->user_key,
            'device_type' => 'mobile',
        ]);
        $this->assertNotNull($row, 'guest device signal was dropped');
        $this->assertSame(3, (int) $row['signal_count']);
        $this->assertSame($this->user_id, (int) $row['user_id']);
    }

    /**
     * Origin is first-touch attribution: the account's own origin, if it has
     * one, is not overwritten by a later guest visit.
     */
    public function test_reader_origin_does_not_overwrite_an_existing_one() {
        $this->seed('hw_tracking_reader_origins', [
            'story_id' => $this->story_id,
            'reader_key' => $this->user_key,
            'source_category' => 'search',
        ], 'tracking');
        $this->seed('hw_tracking_reader_origins', [
            'story_id' => $this->story_id,
            'reader_key' => $this->guest,
            'source_category' => 'social',
        ], 'tracking');

        $this->merge();

        $row = $this->row('hw_tracking_reader_origins', [
            'reader_key' => $this->user_key,
            'story_id' => $this->story_id,
        ], 'tracking');
        $this->assertSame('search', $row['source_category']);
    }

    public function test_reader_origin_is_adopted_when_the_account_has_none() {
        $this->seed('hw_tracking_reader_origins', [
            'story_id' => $this->story_id,
            'reader_key' => $this->guest,
            'source_category' => 'social',
        ], 'tracking');

        $this->merge();

        $row = $this->row('hw_tracking_reader_origins', [
            'reader_key' => $this->user_key,
            'story_id' => $this->story_id,
        ], 'tracking');
        $this->assertNotNull($row, 'guest origin was dropped');
        $this->assertSame('social', $row['source_category']);
    }

    public function test_reading_lists_move_across_with_their_items() {
        $list_id = $this->seed('hw_reader_lists', [
            'reader_key' => $this->guest,
            'label' => 'Bedtime',
        ]);
        $this->seed('hw_reader_list_items', ['list_id' => $list_id, 'story_id' => $this->story_id]);

        $this->merge();

        $this->assertSame(0, $this->count_reader_rows('hw_reader_lists', $this->guest));
        $moved = $this->row('hw_reader_lists', ['reader_key' => $this->user_key, 'label' => 'Bedtime']);
        $this->assertNotNull($moved);
        $this->assertSame($list_id, (int) $moved['id'], 'the list should move, not be recreated');

        $item = $this->row('hw_reader_list_items', ['list_id' => $list_id, 'story_id' => $this->story_id]);
        $this->assertNotNull($item, 'list items must follow their list');
    }

    public function test_same_named_lists_fold_together_without_duplicating() {
        $other_story = $this->make_story(['post_title' => 'Second Story']);

        $user_list = $this->seed('hw_reader_lists', ['reader_key' => $this->user_key, 'label' => 'Favorites']);
        $this->seed('hw_reader_list_items', ['list_id' => $user_list, 'story_id' => $this->story_id]);

        $guest_list = $this->seed('hw_reader_lists', ['reader_key' => $this->guest, 'label' => 'Favorites']);
        $this->seed('hw_reader_list_items', ['list_id' => $guest_list, 'story_id' => $this->story_id]);
        $this->seed('hw_reader_list_items', ['list_id' => $guest_list, 'story_id' => $other_story]);

        $this->merge();

        global $wpdb;
        $lists = hw_table_name('hw_reader_lists');
        $items = hw_table_name('hw_reader_list_items');

        $this->assertSame(1, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$lists}` WHERE reader_key = %s AND label = %s",
            $this->user_key,
            'Favorites'
        )), 'the reader must not end up with two shelves of the same name');

        $this->assertSame(2, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$items}` WHERE list_id = %d",
            $user_list
        )), 'the shared story should dedupe and the new one should arrive');

        $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$items}` WHERE list_id = %d",
            $guest_list
        )), 'orphaned items left behind');
    }

    public function test_comments_are_reassigned_and_attributed() {
        $chapter_id = $this->make_chapter($this->story_id);
        $this->seed('hw_chapter_comments', [
            'chapter_id' => $chapter_id,
            'story_id' => $this->story_id,
            'user_id' => 0,
            'reader_key' => $this->guest,
            'content' => 'Read this as a guest.',
            'status' => 'approved',
        ]);

        $this->merge();

        $row = $this->row('hw_chapter_comments', ['reader_key' => $this->user_key]);
        $this->assertNotNull($row);
        $this->assertSame($this->user_id, (int) $row['user_id'], 'the comment should now be attributed');
    }

    public function test_merge_is_idempotent() {
        $this->seed('hw_reader_interactions', [
            'story_id' => $this->story_id,
            'reader_key' => $this->guest,
            'interaction_type' => 'follow',
            'interaction_value' => 1,
            'user_id' => 0,
        ]);

        $first = $this->merge();
        $second = $this->merge();

        $this->assertGreaterThan(0, $first['merged']);
        $this->assertSame(0, $second['merged'], 'a second merge has nothing left to move');
        $this->assertSame(1, $this->count_reader_rows('hw_reader_interactions', $this->user_key));
    }

    public function test_merge_refuses_degenerate_keys() {
        $this->assertSame(['merged' => 0], hw_merge_reader_identity('', $this->user_key));
        $this->assertSame(['merged' => 0], hw_merge_reader_identity($this->guest, ''));
        $this->assertSame(['merged' => 0], hw_merge_reader_identity($this->guest, $this->guest));
    }

    public function test_login_merges_the_cookie_identity() {
        $this->seed('hw_reader_interactions', [
            'story_id' => $this->story_id,
            'reader_key' => $this->guest,
            'interaction_type' => 'follow',
            'interaction_value' => 1,
            'user_id' => 0,
        ]);

        $_COOKIE['hw_guest_key'] = $this->guest;
        $user = get_user_by('id', $this->user_id);
        hw_merge_guest_identity_on_login($user->user_login, $user);

        $this->assertSame(1, $this->count_reader_rows('hw_reader_interactions', $this->user_key));
    }
}
