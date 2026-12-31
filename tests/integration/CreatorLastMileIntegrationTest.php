<?php

/**
 * Integration tests for Phase 1A Creator Last-Mile wiring:
 * - Hearth Recs / Mutual Swaps UI contract alignment
 * - KU Stubbed Volumes single source of truth (`hw_volume_stub_info` + legacy fallback)
 * - Reader Digest cadence (`hw_email_chapter_digest`) + opt-in Subscriber CSV export (`hw_allow_author_email_export`)
 * - Unified Author Announcements (gated WP-Cron email fan-out + HMAC unsubscribe)
 * - Retirement of duplicate AJAX handlers (`no-buildup`)
 */
final class CreatorLastMileIntegrationTest extends HearthwriteTestCase {

    /** @var int */
    private $author_id;

    /** @var int */
    private $story_a;

    /** @var int */
    private $story_b;

    public static function set_up_before_class() {
        parent::set_up_before_class();
        $theme_php = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        foreach ([
            '/story-reader/HearthWriteStoryStructure.php',
            '/story-reader/HearthWriteStubbedVolumes.php',
            '/discovery/HearthWriteStoryRecs.php',
            '/social/HearthWriteChapterDigest.php',
            '/studio/HearthWriteCreatorLastMile.php',
            '/studio/HearthWriteCreatorLastMileUi.php',
        ] as $rel) {
            $path = $theme_php . $rel;
            if (is_file($path)) {
                require_once $path;
            }
        }
    }

    public function set_up() {
        parent::set_up();
        $this->author_id = (int) self::factory()->user->create(['role' => 'author']);
        $this->story_a = $this->make_story(['post_author' => $this->author_id, 'post_title' => 'Alpha Story']);
        $this->story_b = $this->make_story(['post_author' => $this->author_id, 'post_title' => 'Beta Story']);
        delete_option('hw_creator_email_dispatch_enabled');
        delete_option(HW_AUTHOR_ANNOUNCEMENT_EMAIL_QUEUE_OPTION);
    }

    public function tear_down() {
        delete_option('hw_creator_email_dispatch_enabled');
        delete_option(HW_AUTHOR_ANNOUNCEMENT_EMAIL_QUEUE_OPTION);
        parent::tear_down();
    }

    public function test_duplicate_ajax_handlers_are_retired() {
        $this->assertFalse(has_action('wp_ajax_hw_story_set_volume_stub'));
        $this->assertFalse(has_action('wp_ajax_hw_reader_set_digest_cadence'));
        $this->assertFalse(has_action('wp_ajax_hw_author_send_announcement'));

        $this->assertNotFalse(has_action('wp_ajax_hw_story_volume_set_stub'));
        $this->assertNotFalse(has_action('wp_ajax_hw_save_chapter_digest_pref'));
        $this->assertNotFalse(has_action('wp_ajax_hw_author_announcement_publish'));
        $this->assertNotFalse(has_action('wp_ajax_hw_author_export_subscribers_csv'));
    }

    public function test_hearth_recs_ui_matches_story_recs_contract() {
        $this->become_user($this->author_id);
        $partner_author = (int) self::factory()->user->create(['role' => 'author']);
        $partner_story = $this->make_story(['post_author' => $partner_author, 'post_title' => 'Partner Tale']);

        if (function_exists('hw_story_recs_install')) {
            hw_story_recs_install();
        }
        $saved = hw_story_recs_save($this->story_a, $partner_story, $this->author_id, 'Great read!', false);
        $this->assertTrue(!empty($saved['ok']));

        // Create an incoming swap request targeting author_id.
        $swap_saved = hw_story_recs_save($partner_story, $this->story_b, $partner_author, 'Swap?', true);
        $this->assertTrue(!empty($swap_saved['ok']));

        $html = hw_creator_ui_hearth_recs_panel([
            'stories' => [
                ['id' => $this->story_a, 'title' => 'Alpha Story'],
                ['id' => $this->story_b, 'title' => 'Beta Story'],
            ],
        ]);

        $this->assertStringContainsString('name="from_story_id"', $html);
        $this->assertStringContainsString('name="to_story_id"', $html);
        $this->assertStringContainsString('name="request_mutual"', $html);
        $this->assertStringContainsString('data-from-story="' . $this->story_a . '"', $html);
        $this->assertStringContainsString('data-to-story="' . $partner_story . '"', $html);
        $this->assertStringContainsString('data-hw-clm-swap-decision="accept"', $html);
        $this->assertStringContainsString('data-hw-clm-swap-decision="decline"', $html);
        $this->assertStringNotContainsString('name="source_story_id"', $html);
        $this->assertStringNotContainsString('name="target_story_id"', $html);
        $this->assertStringNotContainsString('data-hw-clm-swap-decide=', $html);
    }

    public function test_stubbed_volume_single_source_of_truth_and_zero_samples() {
        $vol_id = (int) wp_insert_post([
            'post_type' => 'story_volume',
            'post_status' => 'publish',
            'post_title' => 'Book One',
            'post_author' => $this->author_id,
        ]);
        update_post_meta($vol_id, 'volume_story', $this->story_a);
        update_post_meta($vol_id, 'volume_number', 1);
        update_post_meta($vol_id, 'hw_volume_stubbed', '1');
        update_post_meta($vol_id, 'hw_volume_sample_chapters', 0);
        update_post_meta($vol_id, 'hw_volume_store_url', 'https://www.amazon.com/dp/B000TEST01');
        update_post_meta($vol_id, 'hw_volume_store_label', 'Read on KU');

        $info = hw_volume_stub_info($vol_id);
        $this->assertTrue($info['stubbed']);
        $this->assertSame(0, $info['sample_chapters']);
        $this->assertSame('https://www.amazon.com/dp/B000TEST01', $info['store_url']);
        $this->assertSame('Read on KU', $info['store_label']);

        // TOC badge works with real volume post ID, volume number, and 0 (any volume).
        $badge_by_id = hw_story_toc_stub_badge_html($this->story_a, $vol_id);
        $badge_by_num = hw_story_toc_stub_badge_html($this->story_a, 1);
        $badge_any = hw_story_toc_stub_badge_html($this->story_a, 0);
        $this->assertStringContainsString('https://www.amazon.com/dp/B000TEST01', $badge_by_id);
        $this->assertStringContainsString('https://www.amazon.com/dp/B000TEST01', $badge_by_num);
        $this->assertStringContainsString('https://www.amazon.com/dp/B000TEST01', $badge_any);

        // Read-only legacy fallback still works for stories with legacy meta only.
        update_post_meta($this->story_b, 'hw_story_stubbed_volumes', [
            1 => ['stubbed' => true, 'retail_url' => 'https://example.com/legacy-vol1', 'updated_at' => current_time('mysql')],
        ]);
        $legacy_badge = hw_story_toc_stub_badge_html($this->story_b, 1);
        $this->assertStringContainsString('https://example.com/legacy-vol1', $legacy_badge);

        // Chapter tools panel lists real story_volume post ID and new fields.
        $this->become_user($this->author_id);
        $panel = hw_creator_ui_chapter_tools_panel($this->story_a, $this->author_id);
        $this->assertStringContainsString('value="' . $vol_id . '"', $panel);
        $this->assertStringContainsString('name="sample_chapters"', $panel);
        $this->assertStringContainsString('name="store_label"', $panel);
        $this->assertStringContainsString('name="store_url"', $panel);
    }

    public function test_subscriber_csv_export_deduplicates_and_respects_email_opt_in() {
        global $wpdb;
        $reader_opt_in = (int) self::factory()->user->create([
            'role' => 'subscriber',
            'display_name' => 'Opted In Reader',
            'user_email' => 'optin@example.test',
        ]);
        $reader_private = (int) self::factory()->user->create([
            'role' => 'subscriber',
            'display_name' => 'Private Reader',
            'user_email' => 'private@example.test',
        ]);

        update_user_meta($reader_opt_in, 'hw_email_chapter_digest', 'daily');
        update_user_meta($reader_opt_in, 'hw_allow_author_email_export', '1');
        update_user_meta($reader_private, 'hw_email_chapter_digest', 'weekly');
        // hw_allow_author_email_export intentionally omitted (defaults to '0').

        $inter_table = function_exists('hw_table_name')
            ? hw_table_name('hw_reader_interactions')
            : ($wpdb->prefix . 'hw_reader_interactions');

        // Opted-in reader follows BOTH stories — must be deduplicated to 1 row.
        foreach ([$this->story_a, $this->story_b] as $sid) {
            $wpdb->insert($inter_table, [
                'reader_key' => 'user_' . $reader_opt_in,
                'story_id' => $sid,
                'interaction_type' => 'follow',
                'created_at' => current_time('mysql'),
            ]);
        }
        $wpdb->insert($inter_table, [
            'reader_key' => 'user_' . $reader_private,
            'story_id' => $this->story_a,
            'interaction_type' => 'follow',
            'created_at' => current_time('mysql'),
        ]);

        $res = hw_author_build_subscribers_csv($this->author_id);
        $this->assertSame(2, $res['count']);
        $this->assertSame(['user_id', 'display_name', 'email', 'digest_cadence'], $res['rows'][0]);

        $by_id = [];
        foreach (array_slice($res['rows'], 1) as $row) {
            $by_id[(int) $row[0]] = $row;
        }
        $this->assertSame('optin@example.test', $by_id[$reader_opt_in][2]);
        $this->assertSame('daily', $by_id[$reader_opt_in][3]);
        $this->assertSame('', $by_id[$reader_private][2], 'Non-opted-in follower email must be empty.');
        $this->assertSame('weekly', $by_id[$reader_private][3]);
    }

    public function test_announcement_email_fanout_is_gated_and_respects_opt_in() {
        $reader_on = (int) self::factory()->user->create([
            'role' => 'subscriber',
            'user_email' => 'digest-on@example.test',
        ]);
        $reader_off = (int) self::factory()->user->create([
            'role' => 'subscriber',
            'user_email' => 'digest-off@example.test',
        ]);
        update_user_meta($reader_on, 'hw_email_chapter_digest', 'weekly');
        update_user_meta($reader_off, 'hw_email_chapter_digest', 'off');

        // Dispatch OFF by default -> queues 0 emails, UI pill shows Email paused.
        $this->assertFalse(hw_creator_email_dispatch_enabled());
        $queued_off = hw_author_announcement_enqueue_email_batch(
            $this->author_id,
            $this->story_a,
            'Launch',
            'Book 2 is live.',
            'https://example.test/story/alpha/',
            [$reader_on, $reader_off]
        );
        $this->assertSame(0, $queued_off);

        $this->become_user($this->author_id);
        $ui_paused = hw_creator_ui_audience_mail_panel($this->author_id);
        $this->assertStringContainsString('Email paused', $ui_paused);

        // Enable dispatch -> queues ONLY opted-in reader, processes batch with HMAC unsubscribe link.
        update_option('hw_creator_email_dispatch_enabled', '1');
        $ui_active = hw_creator_ui_audience_mail_panel($this->author_id);
        $this->assertStringContainsString('Email active', $ui_active);

        $queued_on = hw_author_announcement_enqueue_email_batch(
            $this->author_id,
            $this->story_a,
            'Launch',
            'Book 2 is live.',
            'https://example.test/story/alpha/',
            [$reader_on, $reader_off]
        );
        $this->assertSame(1, $queued_on);

        $captured = [];
        $intercept = static function ($null, $atts) use (&$captured) {
            $captured[] = $atts;
            return true;
        };
        add_filter('pre_wp_mail', $intercept, 10, 2);
        try {
            $sent = hw_author_announcement_process_email_batch(50);
        } finally {
            remove_filter('pre_wp_mail', $intercept, 10);
        }

        $this->assertSame(1, $sent);
        $this->assertCount(1, $captured);
        $this->assertSame('digest-on@example.test', $captured[0]['to']);
        $this->assertStringContainsString('hw_unsub_digest=1', (string) $captured[0]['message']);
        $this->assertStringContainsString('sig=' . hw_chapter_digest_unsub_sig($reader_on), (string) $captured[0]['message']);
    }
}
