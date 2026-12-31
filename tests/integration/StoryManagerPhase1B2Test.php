<?php

/**
 * Phase 1B + Phase 2:
 * - Draft-vs-live working buffer for published chapters
 * - LitRPG Callout/Spoiler KSES preservation
 * - Server-side OOXML DOCX export
 */
final class StoryManagerPhase1B2Test extends HearthwriteTestCase {
    public function set_up(): void {
        parent::set_up();
        if (!function_exists('hw_ad_chapter_list_for_story')) {
            require_once hw_tests_resolve_module('HearthWriteAuthorDashboardChaptersData.php');
        }
        if (!function_exists('hw_story_manager_install')) {
            require_once hw_tests_resolve_module('HearthWriteStoryManager.php');
        }
        if (!function_exists('hw_user_is_creator')) {
            require_once hw_tests_resolve_module('HearthWriteGlobalNav.php');
        }
        delete_option('hw_story_manager_db_v');
        hw_story_manager_install();
    }

    public function test_published_chapter_autosave_buffers_working_draft_and_publish_snapshots_live(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story = $this->make_story(['post_author' => $author]);
        $chapter = $this->make_chapter($story, [
            'post_author' => $author,
            'post_status' => 'publish',
            'post_title' => 'Live Title',
            'post_content' => '<p>Live paragraph text.</p>',
        ]);
        update_post_meta($chapter, 'story', $story);
        $base_mod = (string) get_post_field('post_modified_gmt', $chapter);

        $_POST['nonce'] = wp_create_nonce('hw_ad_chapters');
        $_REQUEST['nonce'] = $_POST['nonce'];
        $_POST['story_id'] = $story;
        $_POST['chapter_id'] = $chapter;
        $_POST['title'] = 'Edited Draft Title';
        $_POST['content'] = '<p>Updated draft text.</p>';
        $_POST['status'] = 'publish';
        $_POST['autosave'] = '1';
        $_POST['base_modified_gmt'] = $base_mod;

        $throw = static function () {
            return static function ($message) {
                throw new WPDieException((string) $message);
            };
        };
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $throw);
        ob_start();
        try {
            hw_ad_ajax_chapter_save();
        } catch (WPDieException $e) {
            // Expected wp_send_json_success termination.
        } finally {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            remove_filter('wp_die_ajax_handler', $throw);
            remove_filter('wp_doing_ajax', '__return_true');
            unset(
                $_POST['nonce'],
                $_REQUEST['nonce'],
                $_POST['story_id'],
                $_POST['chapter_id'],
                $_POST['title'],
                $_POST['content'],
                $_POST['status'],
                $_POST['autosave'],
                $_POST['base_modified_gmt']
            );
        }

        // Live chapter stays untouched while working draft is stored in meta.
        $this->assertSame('<p>Live paragraph text.</p>', (string) get_post_field('post_content', $chapter));
        $draft = hw_ad_chapter_get_working_draft($chapter);
        $this->assertIsArray($draft);
        $this->assertSame('Edited Draft Title', $draft['title']);
        $this->assertStringContainsString('Updated draft text.', $draft['content']);

        // Promote working draft -> creates snapshot of live version, updates live, clears buffer.
        $promoted = hw_ad_chapter_publish_working_draft($chapter, $story);
        $this->assertIsArray($promoted);
        $this->assertSame('<p>Updated draft text.</p>', (string) get_post_field('post_content', $chapter));
        $this->assertSame('Edited Draft Title', (string) get_post_field('post_title', $chapter));
        $this->assertNull(hw_ad_chapter_get_working_draft($chapter));

        $snapshots = get_post_meta($chapter, '_hw_chapter_snapshots', true);
        $this->assertIsArray($snapshots);
        $this->assertNotEmpty($snapshots);
        $this->assertSame('<p>Live paragraph text.</p>', $snapshots[0]['content']);
    }

    public function test_discard_working_draft_clears_meta_and_keeps_live_intact(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story = $this->make_story(['post_author' => $author]);
        $chapter = $this->make_chapter($story, [
            'post_author' => $author,
            'post_status' => 'publish',
            'post_title' => 'Original Live',
            'post_content' => '<p>Original body.</p>',
        ]);
        update_post_meta($chapter, 'story', $story);
        update_post_meta($chapter, '_hw_chapter_working_draft', [
            'title' => 'Temp Draft',
            'content' => '<p>Temp body.</p>',
            'saved_gmt' => gmdate('Y-m-d H:i:s'),
            'base_modified_gmt' => (string) get_post_field('post_modified_gmt', $chapter),
        ]);

        $res = hw_ad_chapter_discard_working_draft($chapter, $story);
        $this->assertIsArray($res);
        $this->assertNull(hw_ad_chapter_get_working_draft($chapter));
        $this->assertSame('<p>Original body.</p>', (string) get_post_field('post_content', $chapter));
    }

    public function test_kses_preserves_callout_and_spoiler_blocks(): void {
        $html = '<aside class="hw-chapter-callout" data-hw-callout="system"><p>Level 2</p></aside>'
            . '<details class="hw-chapter-spoiler"><summary>Secret</summary><p>Hidden lore</p></details>'
            . '<script>alert(1)</script>';
        $clean = hw_story_manager_kses_chapter($html);
        $this->assertStringContainsString('data-hw-callout="system"', $clean);
        $this->assertStringContainsString('class="hw-chapter-callout"', $clean);
        $this->assertStringContainsString('<details class="hw-chapter-spoiler">', $clean);
        $this->assertStringContainsString('<summary>Secret</summary>', $clean);
        $this->assertStringNotContainsString('<script', $clean);
    }

    public function test_docx_export_builds_valid_ooxml_archive_and_strips_mentions(): void {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive extension not available.');
        }
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story = $this->make_story(['post_author' => $author, 'post_title' => 'Ash & Iron']);
        $chapter = $this->make_chapter($story, [
            'post_author' => $author,
            'post_status' => 'publish',
            'post_title' => 'Chapter One',
            'post_content' => '<p>Hello <span class="hw-mention" data-hw-mention="999" data-hw-kind="character">@Mara</span>!</p>'
                . '<aside class="hw-chapter-callout" data-hw-callout="system"><p>Skill gained.</p></aside>',
        ]);
        update_post_meta($chapter, 'story', $story);

        $path = hw_story_export_build_docx($story, 'published');
        $this->assertIsString($path);
        $this->assertFileExists($path);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true);
        foreach (['[Content_Types].xml', '_rels/.rels', 'word/_rels/document.xml.rels', 'word/styles.xml', 'word/document.xml'] as $entry) {
            $this->assertNotFalse($zip->locateName($entry), 'Missing DOCX entry: ' . $entry);
        }
        $docXml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($path);

        $this->assertStringContainsString('Ash &amp; Iron', $docXml);
        $this->assertStringContainsString('Chapter One', $docXml);
        $this->assertStringContainsString('Mara', $docXml);
        $this->assertStringNotContainsString('data-hw-mention', $docXml);
        $this->assertStringContainsString('[SYSTEM]', $docXml);
    }
}
