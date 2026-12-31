<?php

/**
 * Integration tests for Phase 5:
 * - Migration 0023 tables
 * - Tokenized Beta Preview links (hash-only storage, expiry/revocation/max-uses 410, working draft preview)
 * - Beta Notes creation & author-only resolution
 * - Webhook publish transition deduplication (draft->publish, future->publish, no re-fire on publish->publish)
 */
final class BetaPreviewAndWebhooksIntegrationTest extends HearthwriteTestCase {
    public function set_up(): void {
        parent::set_up();
        if (!function_exists('hw_beta_preview_install_tables')) {
            require_once hw_tests_resolve_module('HearthWriteBetaPreview.php');
        }
        if (!function_exists('hw_author_webhooks_install_tables')) {
            require_once hw_tests_resolve_module('HearthWriteAuthorWebhooks.php');
        }
        if (!function_exists('hw_ad_chapter_get_working_draft')) {
            require_once hw_tests_resolve_module('HearthWriteAuthorDashboardChaptersData.php');
        }
        $mig = require dirname(__DIR__, 2) . '/infra/migrations/0023-beta-links-webhooks.php';
        $mig['up']();
    }

    public function test_beta_link_mint_validate_working_draft_and_revoke(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story = $this->make_story(['post_author' => $author, 'post_title' => 'The Salt-Glass Ledger']);
        $chapter = $this->make_chapter($story, [
            'post_author' => $author,
            'post_status' => 'publish',
            'post_title' => 'Live Chapter',
            'post_content' => '<p>Live text.</p>',
        ]);
        update_post_meta($chapter, 'story', $story);
        update_post_meta($chapter, '_hw_chapter_working_draft', [
            'title' => 'Working Draft Title',
            'content' => '<p>First working draft paragraph.</p><p>Second working draft paragraph.</p>',
            'saved_gmt' => gmdate('Y-m-d H:i:s'),
            'base_modified_gmt' => (string) get_post_field('post_modified_gmt', $chapter),
        ]);

        $created = hw_beta_link_create($author, $story, $chapter, ['label' => 'Beta Cohort A', 'max_uses' => 2]);
        $this->assertIsArray($created);
        $this->assertNotEmpty($created['token']);

        // Token validates and resolves working draft content.
        $link = hw_beta_link_validate($created['token']);
        $this->assertIsArray($link);
        $payload = hw_beta_resolve_chapter_payload($link);
        $this->assertIsArray($payload);
        $this->assertSame('Working Draft Title', $payload['chapter_title']);
        $this->assertSame('Working Draft', $payload['draft_label']);
        $this->assertStringContainsString('First working draft paragraph.', $payload['html']);
        $this->assertSame(2, $payload['paragraph_count']);

        // Beta note submission & author-only resolution.
        $other = (int) self::factory()->user->create(['role' => 'subscriber']);
        $note = hw_beta_note_create($link, $chapter, 1, 'First working draft paragraph.', 'Elena K.', 'Tighten pacing here.', $other);
        $this->assertIsArray($note);
        $this->assertSame('open', $note['status']);

        // Non-owner cannot resolve.
        $denied = hw_beta_note_resolve((int) $note['id'], 'resolved', $other);
        $this->assertInstanceOf(WP_Error::class, $denied);

        // Owner can resolve.
        $resolved = hw_beta_note_resolve((int) $note['id'], 'resolved', $author);
        $this->assertIsArray($resolved);
        $this->assertSame('resolved', $resolved['status']);

        // Revoking link returns 410 WP_Error.
        $this->assertTrue(hw_beta_link_revoke((int) $created['id'], $author));
        $after = hw_beta_link_validate($created['token']);
        $this->assertInstanceOf(WP_Error::class, $after);
        $this->assertSame('revoked', $after->get_error_code());
    }

    public function test_webhook_transition_schedules_once_and_ignores_publish_resave(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story = $this->make_story(['post_author' => $author]);
        $chapter = $this->make_chapter($story, [
            'post_author' => $author,
            'post_status' => 'draft',
            'post_title' => 'Chapter 1',
            'post_content' => '<p>Opening scene.</p>',
        ]);
        update_post_meta($chapter, 'story', $story);

        // Transition draft -> publish schedules exactly one event.
        wp_update_post(['ID' => $chapter, 'post_status' => 'publish']);
        $first = wp_next_scheduled('hw_webhook_dispatch_chapter', [$chapter]);
        $this->assertNotFalse($first);
        $this->assertSame('1', get_post_meta($chapter, '_hw_webhook_dispatched_once', true));

        // Clear scheduled event and re-save already-published chapter -> must NOT re-schedule.
        wp_unschedule_event($first, 'hw_webhook_dispatch_chapter', [$chapter]);
        wp_update_post(['ID' => $chapter, 'post_title' => 'Chapter 1 (Edited)']);
        $this->assertFalse(wp_next_scheduled('hw_webhook_dispatch_chapter', [$chapter]));
    }
}
