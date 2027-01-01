<?php

use Brain\Monkey;
use Brain\Monkey\Functions;

/**
 * Unit tests for System 1: Library progress (>200 chapters & floor rounding),
 * weekly stats delta & canonical Reader Path tiers, unified chapter notification
 * delivery rules, and custom list / bookmark / reader-hook invariants.
 */
final class LibraryProgressAndListsTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class(): void {
        parent::set_up_before_class();
        Monkey\setUp();
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        Functions\when('add_shortcode')->justReturn(true);
        self::require_module('HearthWriteProgress.php');
        self::require_module('HearthWriteLibrary.php');
        $stats_path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteLibraryStats.php';
        require_once $stats_path;
        $bm_path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReaderBookmarks.php';
        require_once $bm_path;
        self::require_module('HearthWriteReaderMilestones.php');
        $notif_h_path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/social/HearthWriteNotificationsHandlers.php';
        require_once $notif_h_path;
        Monkey\tearDown();
    }

    protected function set_up(): void {
        parent::set_up();
        Functions\when('absint')->alias(static function ($v) {
            return abs((int) $v);
        });
        Functions\when('sanitize_key')->alias(static function ($v) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v));
        });
        Functions\when('__')->returnArg(1);
    }

    public function test_progress_supports_over_200_chapters_with_floor_rounding(): void {
        $ids = range(1001, 1250); // 250 chapters

        // Chapter 220 opened (frac = 0.0): floor((219 / 250) * 100) = floor(87.6) = 87%
        $mid = hw_library_compute_progress_from_ids(1220, $ids, 0.0);
        $this->assertSame(87, $mid['progress_pct']);
        $this->assertSame(220, $mid['chapters_read']);
        $this->assertSame(250, $mid['total_chapters']);
        $this->assertSame(30, $mid['unread_chapters']);
        $this->assertSame(1221, $mid['next_unread_id']);

        // Opening final chapter 250 must NOT prematurely report 100%.
        $final_open = hw_library_compute_progress_from_ids(1250, $ids, 0.0);
        $this->assertSame(99, $final_open['progress_pct']);
        $this->assertSame(0, $final_open['unread_chapters']);
        $this->assertSame(0, $final_open['next_unread_id']);

        // Completing final chapter 250 (frac = 1.0) reports 100%.
        $final_done = hw_library_compute_progress_from_ids(1250, $ids, 1.0);
        $this->assertSame(100, $final_done['progress_pct']);
        $this->assertSame(0, $final_done['unread_chapters']);
    }

    public function test_progress_handles_small_serial_and_zero_chapters(): void {
        $empty = hw_library_compute_progress_from_ids(0, []);
        $this->assertSame(0, $empty['progress_pct']);
        $this->assertSame(0, $empty['total_chapters']);

        // 10-chapter story, chapter 10 opened -> 90%, half read -> 95%, completed -> 100%.
        $ten = range(1, 10);
        $this->assertSame(90, hw_library_compute_progress_from_ids(10, $ten, 0.0)['progress_pct']);
        $this->assertSame(95, hw_library_compute_progress_from_ids(10, $ten, 0.5)['progress_pct']);
        $this->assertSame(100, hw_library_compute_progress_from_ids(10, $ten, 1.0)['progress_pct']);

        // Chapter 1 not yet opened -> 0% and all 10 unread.
        $unstarted = hw_library_compute_progress_from_ids(0, $ten, 0.0);
        $this->assertSame(0, $unstarted['progress_pct']);
        $this->assertSame(10, $unstarted['unread_chapters']);
        $this->assertSame(1, $unstarted['next_unread_id']);
    }

    public function test_weekly_minutes_delta_pct_math(): void {
        $this->assertNull(hw_library_compute_minutes_delta_pct(0, 0));
        $this->assertSame(100, hw_library_compute_minutes_delta_pct(45, 0));
        $this->assertSame(50, hw_library_compute_minutes_delta_pct(90, 60));
        $this->assertSame(-25, hw_library_compute_minutes_delta_pct(45, 60));
        $this->assertSame(0, hw_library_compute_minutes_delta_pct(60, 60));
    }

    public function test_reader_path_uses_canonical_hw_reader_tier_from_xp(): void {
        $t1 = hw_library_build_reader_path_from_xp(250, 3, 0);
        $this->assertSame('First Light', $t1['rank_name']);
        $this->assertSame('Page Turner', $t1['next_rank_name']);
        $this->assertSame(750, $t1['xp_to_next']);
        $this->assertSame('Wanderer · Tier I', $t1['tier_label']);

        $t3 = hw_library_build_reader_path_from_xp(3500, 12, 2);
        $this->assertSame('Fireside Reader', $t3['rank_name']);
        $this->assertSame('Archivist', $t3['next_rank_name']);
        $this->assertSame(3500, $t3['xp_to_next']);
        $this->assertSame('Wanderer · Tier III', $t3['tier_label']);

        $t5 = hw_library_build_reader_path_from_xp(20000, 25, 10);
        $this->assertSame('Keeper of Volumes', $t5['rank_name']);
        $this->assertSame(0, $t5['xp_to_next']);
        $this->assertSame('Wanderer · Tier V', $t5['tier_label']);
    }

    public function test_unified_story_notification_delivery_truth_table(): void {
        // Per-story mute blocks both in-app and email even when global email & digest are enabled.
        $muted = hw_notifications_resolve_story_delivery(42, 99, [
            'story_cadence' => 'mute',
            'email_enabled' => true,
            'digest_cadence' => 'daily',
        ]);
        $this->assertFalse($muted['inapp']);
        $this->assertSame('none', $muted['email_mode']);

        // Per-story digest routes to weekly digest (or daily if user chose daily), never instant.
        $story_digest = hw_notifications_resolve_story_delivery(42, 99, [
            'story_cadence' => 'digest',
            'email_enabled' => true,
            'digest_cadence' => 'off',
        ]);
        $this->assertFalse($story_digest['inapp']);
        $this->assertSame('weekly', $story_digest['email_mode']);

        // Per-story instant + global weekly digest -> in-app instant + weekly email ONLY (no duplicate instant email).
        $no_dup = hw_notifications_resolve_story_delivery(42, 99, [
            'story_cadence' => 'instant',
            'email_enabled' => true,
            'digest_cadence' => 'weekly',
        ]);
        $this->assertTrue($no_dup['inapp']);
        $this->assertSame('weekly', $no_dup['email_mode']);

        // Per-story instant + global digest off + email on -> instant in-app + instant email.
        $instant = hw_notifications_resolve_story_delivery(42, 99, [
            'story_cadence' => 'instant',
            'email_enabled' => true,
            'digest_cadence' => 'off',
        ]);
        $this->assertTrue($instant['inapp']);
        $this->assertSame('instant', $instant['email_mode']);

        // Global email disabled -> in-app instant only, no email.
        $email_off = hw_notifications_resolve_story_delivery(42, 99, [
            'story_cadence' => 'instant',
            'email_enabled' => false,
            'digest_cadence' => 'weekly',
        ]);
        $this->assertTrue($email_off['inapp']);
        $this->assertSame('none', $email_off['email_mode']);
    }

    public function test_library_lists_bookmarks_and_notifications_contracts(): void {
        $lib = (string) file_get_contents(self::resolve_module('HearthWriteLibrary.php'));
        $lib_react = (string) file_get_contents(self::resolve_module('HearthWriteLibraryReact.php'));
        $lib_stats = (string) file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteLibraryStats.php');
        $lists = (string) file_get_contents(self::resolve_module('HearthWriteCoreCustomLists.php'));
        $stores = (string) file_get_contents(self::resolve_module('HearthWriteReaderStores.php'));
        $reader = (string) file_get_contents(self::resolve_module('HearthWriteChapterReaderRender.php'));
        $notifs = (string) file_get_contents(self::resolve_module('HearthWriteNotifications.php'));
        $notif_h = (string) file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/social/HearthWriteNotificationsHandlers.php');
        $social_api = (string) file_get_contents(self::resolve_module('HearthWriteSocialApi.php'));

        // No 200-chapter cap in library progress meta; no LIMIT 500 in weekly stats.
        $this->assertStringNotContainsString("'posts_per_page' => 200", $lib);
        $this->assertStringNotContainsString('LIMIT 500', $lib_stats);

        // Private Cache-Control + <head> prefetch on /library/.
        $this->assertStringContainsString('private, no-store', $lib_react);
        $this->assertStringContainsString('__hwLibraryPrefetch', $lib_react);

        // Custom lists delete, reorder, position column, and guest merge preserving note.
        $this->assertStringContainsString('hw_ajax_delete_custom_list', $lists);
        $this->assertStringContainsString("'/lists/delete'", $lists);
        $this->assertStringContainsString("'/lists/reorder'", $lists);
        $this->assertStringContainsString('ADD COLUMN position', $lists);
        $this->assertStringContainsString('ON DUPLICATE KEY UPDATE note=', $stores);
        $this->assertStringContainsString('bookmark_saved_at', $stores);

        // Chapter reader preserves Atlas embed + wires reader_kit + pin mentions + bookmarks.
        $this->assertStringContainsString('hw_chapter_atlas_map_embed_html', $reader);
        $this->assertStringContainsString('hw_cosmetics_reader_kit_context', $reader);
        $this->assertStringContainsString('hw_reader_atlas_linkify_pin_mentions', $reader);
        $this->assertStringContainsString('HearthWriteReaderBookmarks.php', $reader);

        // Async chunked chapter fanout (no 500-follower cutoff) + Weekly Prompt types.
        $this->assertStringContainsString('hw_notifications_enqueue_chapter_fanout', $notif_h);
        $this->assertStringContainsString('hw_chapter_digest_unsub_url', $notif_h);
        $this->assertStringNotContainsString('if ($n >= 500)', $notif_h);
        $this->assertStringContainsString("'arena_streak'", $notifs);
        $this->assertStringContainsString("'arena_vote_received'", $notifs);
        $this->assertStringContainsString("'arena_draft_deadline'", $notifs);
        $this->assertStringContainsString("'arena_streak' => 'system'", $social_api);
        $this->assertStringContainsString("'arena_vote_received' => 'system'", $social_api);
        $this->assertStringContainsString("'arena_draft_deadline' => 'system'", $social_api);

        // Bookmarks use atomic ON DUPLICATE KEY UPDATE (no concurrent SELECT/INSERT race).
        $bm_src = (string) file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReaderBookmarks.php');
        $this->assertStringContainsString('ON DUPLICATE KEY UPDATE', $bm_src);
        $this->assertStringContainsString('hw_reader_bookmark_chapter_belongs_to_story', $bm_src);
    }

    public function test_bookmark_rejects_unpublished_or_mismatched_story_chapter(): void {
        Functions\when('get_post_type')->alias(static function ($id) {
            return in_array((int) $id, [10, 11], true) ? 'story' : 'chapter';
        });
        Functions\when('get_post_status')->alias(static function ($id) {
            return (int) $id === 202 ? 'draft' : 'publish';
        });
        Functions\when('get_post_meta')->alias(static function ($id, $key) {
            if ($key !== 'story') {
                return '';
            }
            if ((int) $id === 201) {
                return 10;
            }
            if ((int) $id === 202) {
                return 10; // draft chapter of story 10
            }
            if ((int) $id === 203) {
                return 11; // published chapter of different story 11
            }
            return 0;
        });

        $this->assertTrue(hw_reader_bookmark_chapter_belongs_to_story(201, 10));
        $this->assertFalse(hw_reader_bookmark_chapter_belongs_to_story(202, 10));
        $this->assertFalse(hw_reader_bookmark_chapter_belongs_to_story(203, 10));
    }
}
