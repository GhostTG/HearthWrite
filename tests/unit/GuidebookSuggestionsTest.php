<?php

use Brain\Monkey\Functions;

/**
 * Unit tests for System 8: Guidebook, Suggestions Board, Contextual Help & Changelog.
 */
final class GuidebookSuggestionsTest extends HearthwriteUnitTestCase {

    private static function theme_dir(): string {
        return dirname(__DIR__, 2) . '/wp-content/themes/kadence-child';
    }

    private static function read_theme_file(string $rel): string {
        $path = self::theme_dir() . '/' . ltrim($rel, '/\\');
        if (!is_readable($path)) {
            self::fail('File not readable: ' . $rel);
        }
        return (string) file_get_contents($path);
    }

    private function stubCommonWpHelpers(): void {
        Functions\stubs([
            '__' => static function ($text) {
                return (string) $text;
            },
            'sanitize_key' => static function ($key) {
                return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key));
            },
            'sanitize_text_field' => static function ($str) {
                return trim(strip_tags((string) $str));
            },
            'wp_strip_all_tags' => static function ($str) {
                return trim(strip_tags((string) $str));
            },
            'esc_html' => static function ($str) {
                return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
            },
            'absint' => static function ($v) {
                return abs((int) $v);
            },
            'add_action' => static function () {},
            'add_filter' => static function () {},
            'add_shortcode' => static function () {},
            'apply_filters' => static function ($tag, $value) {
                return $value;
            },
        ]);
    }

    public function test_suggestions_capability_and_statuses(): void {
        $src = self::read_theme_file('PHP/social/HearthWriteSuggestions.php');
        $api = self::read_theme_file('PHP/social/HearthWriteSuggestionsApi.php');
        $combined = $src . "\n" . $api;
        $this->assertStringContainsString("edit_others_posts", $combined);
        $this->assertStringNotContainsString("current_user_can('manage_options')", $combined);
        $this->assertStringNotContainsString('dbDelta(', $combined);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS', $src);
        $this->assertStringContainsString("'under_review'", $src);
        $this->assertStringContainsString("'planned'", $src);
        $this->assertStringContainsString("'in_progress'", $src);
        $this->assertStringContainsString("'shipped'", $src);
        $this->assertStringContainsString("'declined'", $src);
        $this->assertStringContainsString("'merged'", $src);
        $this->assertStringContainsString("register_rest_route('hw/v1', '/suggestions'", $api);
        $this->assertStringContainsString("wp_ajax_hw_suggestions_merge", $src);
        $this->assertStringContainsString("hw_notifications_insert", $api);
    }

    public function test_suggestions_roadmap_notification_idempotency(): void {
        $this->stubCommonWpHelpers();
        self::require_module('HearthWriteSuggestions.php');

        $statuses = hw_suggestions_roadmap_statuses();
        $this->assertSame(
            ['under_review', 'planned', 'in_progress', 'shipped', 'declined', 'merged'],
            array_keys($statuses)
        );

        $this->assertSame('under_review', hw_suggestions_normalize_roadmap_status(''));
        $this->assertSame('under_review', hw_suggestions_normalize_roadmap_status('open'));
        $this->assertSame('merged', hw_suggestions_normalize_roadmap_status('merged'));
        $this->assertSame('', hw_suggestions_normalize_roadmap_status('unknown_status', false));

        // Transition into planned/in_progress/shipped notifies only once per status.
        $this->assertTrue(hw_suggestions_should_notify_status('planned', 'under_review', ''));
        $this->assertFalse(hw_suggestions_should_notify_status('planned', 'planned', ''));
        $this->assertFalse(hw_suggestions_should_notify_status('planned', 'in_progress', 'planned'));
        $this->assertTrue(hw_suggestions_should_notify_status('in_progress', 'planned', 'planned'));
        $this->assertTrue(hw_suggestions_should_notify_status('shipped', 'in_progress', 'planned,in_progress'));
        $this->assertFalse(hw_suggestions_should_notify_status('shipped', 'in_progress', 'planned,in_progress,shipped'));
        $this->assertFalse(hw_suggestions_should_notify_status('declined', 'under_review', ''));
        $this->assertFalse(hw_suggestions_should_notify_status('merged', 'under_review', ''));

        $this->assertSame('planned', hw_suggestions_append_notified_status('', 'planned'));
        $this->assertSame('planned', hw_suggestions_append_notified_status('planned', 'planned'));
        $this->assertSame('planned,shipped', hw_suggestions_append_notified_status('planned', 'shipped'));
    }

    public function test_community_author_edit_and_delete_policy(): void {
        $this->stubCommonWpHelpers();
        self::require_module('HearthWriteCommunityAjax.php');

        $now = 1700000000;
        $recent = date('Y-m-d H:i:s', $now - 600);   // 10 min ago (inside 30m window)
        $old = date('Y-m-d H:i:s', $now - 7200);     // 2 hrs ago (outside 30m window)

        // Topic with 0 replies is editable anytime by its author.
        $this->assertTrue(hw_community_can_author_modify_topic(
            ['author_user_id' => 7, 'reply_count' => 0, 'created_at' => $old],
            7,
            $now
        ));
        // Topic with replies is editable inside the window, locked outside.
        $this->assertTrue(hw_community_can_author_modify_topic(
            ['author_user_id' => 7, 'reply_count' => 4, 'created_at' => $recent],
            7,
            $now
        ));
        $this->assertFalse(hw_community_can_author_modify_topic(
            ['author_user_id' => 7, 'reply_count' => 4, 'created_at' => $old],
            7,
            $now
        ));
        // Non-authors can never modify via author policy.
        $this->assertFalse(hw_community_can_author_modify_topic(
            ['author_user_id' => 7, 'reply_count' => 0, 'created_at' => $recent],
            99,
            $now
        ));

        // Reply policy: no children => editable anytime; with children => only within edit window.
        $this->assertTrue(hw_community_can_author_modify_reply(
            ['author_user_id' => 11, 'created_at' => $old],
            11,
            false,
            $now
        ));
        $this->assertTrue(hw_community_can_author_modify_reply(
            ['author_user_id' => 11, 'created_at' => $recent],
            11,
            true,
            $now
        ));
        $this->assertFalse(hw_community_can_author_modify_reply(
            ['author_user_id' => 11, 'created_at' => $old],
            11,
            true,
            $now
        ));
        $this->assertFalse(hw_community_can_author_modify_reply(
            ['author_user_id' => 11, 'created_at' => $recent],
            12,
            false,
            $now
        ));
    }

    public function test_community_render_and_js_hygiene(): void {
        $render = self::read_theme_file('PHP/social/HearthWriteCommunityRender.php');
        $this->assertStringNotContainsString('<script>', $render);
        $this->assertStringNotContainsString('window.prompt(', $render);
        $this->assertStringNotContainsString("hw_suggestions_list_topics(\$sort, '', 40)", $render);
        $this->assertStringContainsString('hw_suggestions_query_topics', $render);
        $this->assertStringContainsString('hw_community_enqueue_board_script', $render);
        $this->assertStringContainsString('data-hw-community-report-modal', $render);
        $this->assertStringContainsString('data-hw-suggestions-similar', $render);
        $this->assertStringContainsString('data-hw-suggestions-pagination', $render);
        $this->assertStringContainsString('hw_suggestions_render_staff_controls', $render);
        $this->assertStringContainsString('hw-suggestions__staff-note', $render);
        $this->assertStringContainsString('data-hw-sug-status-badge', $render);

        $board_js = self::read_theme_file('JS/HearthWriteCommunityBoard.js');
        $this->assertStringNotContainsString('window.prompt(', $board_js);
        $this->assertStringContainsString('hw_community_report', $board_js);
        $this->assertStringContainsString('hw_community_edit_topic', $board_js);
        $this->assertStringContainsString('hw_community_delete_topic', $board_js);
        $this->assertStringContainsString('hw_community_edit_reply', $board_js);
        $this->assertStringContainsString('hw_community_delete_reply', $board_js);
        $this->assertStringContainsString('hw_suggestions_set_roadmap_status', $board_js);
        $this->assertStringContainsString('hw_suggestions_merge', $board_js);

        $sug_js = self::read_theme_file('JS/HearthWriteSuggestions.js');
        $this->assertSame(1, substr_count($sug_js, 'function setPressed('), 'Duplicate setPressed() must be removed');
        $this->assertStringContainsString('exclude_merged', $sug_js);
        $this->assertStringContainsString('data-hw-suggestions-similar', $sug_js);
        $this->assertStringContainsString('data-hw-suggestions-pagination', $sug_js);
    }

    public function test_guidebook_highlight_audience_and_terminology_helpers(): void {
        $this->stubCommonWpHelpers();
        self::require_module('HearthWriteGuidebook.php');

        // Safe highlight snippet escapes XSS and wraps query matches in <mark>.
        $dirty = '<script>alert(1)</script> Readers earn Wanderer XP when finishing chapters in their Library.';
        $snippet = hw_guidebook_build_highlight_snippet($dirty, 'Wanderer', 60);
        $this->assertStringNotContainsString('<script>', $snippet);
        $this->assertStringContainsString('<mark>Wanderer</mark>', $snippet);

        // Body-only match far down the document slices around the hit with leading ellipsis.
        $long_body = str_repeat('Chapter drafting basics. ', 30) . 'Unique forensic watermark details live here.';
        $far_snippet = hw_guidebook_build_highlight_snippet($long_body, 'watermark', 40);
        $this->assertStringStartsWith('…', $far_snippet);
        $this->assertStringContainsString('<mark>watermark</mark>', $far_snippet);

        // Audience filter semantics.
        $this->assertTrue(hw_guidebook_audience_matches('author', 'everyone'));
        $this->assertTrue(hw_guidebook_audience_matches('reader', 'everyone'));
        $this->assertTrue(hw_guidebook_audience_matches('reader', 'reader'));
        $this->assertTrue(hw_guidebook_audience_matches('everyone', 'reader'));
        $this->assertFalse(hw_guidebook_audience_matches('author', 'reader'));
        $this->assertTrue(hw_guidebook_audience_matches('author', 'author'));
        $this->assertFalse(hw_guidebook_audience_matches('reader', 'author'));
        $this->assertFalse(hw_guidebook_audience_matches('everyone', 'author'));

        // Track terminology standardization.
        $this->assertSame(
            'Wanderer and Emberwright XP tracks',
            hw_guidebook_normalize_track_terminology('Hearthside and Hearthwright XP tracks')
        );
    }

    public function test_guidebook_search_no_get_option_writes_and_seed_hygiene(): void {
        $gb = self::read_theme_file('PHP/content/HearthWriteGuidebook.php');
        $gb_search = self::read_theme_file('PHP/content/HearthWriteGuidebookSearch.php');
        $gb_render = self::read_theme_file('PHP/content/HearthWriteGuidebookRender.php');
        $gb_js = self::read_theme_file('JS/HearthWriteGuidebook.js');
        $seed = self::read_theme_file('PHP/content/HearthWriteGuidebookSeed.php');
        $seed_v16 = self::read_theme_file('PHP/content/HearthWriteGuidebookSeedV16.php');
        $seed_runner = self::read_theme_file('PHP/content/HearthWriteGuidebookSeedRunner.php');

        // Never write hw_guidebook_search_log to wp_options on GET, and never add unregistered dbDelta().
        $this->assertStringNotContainsString("update_option('hw_guidebook_search_log'", $gb_render);
        $this->assertStringNotContainsString("update_option('hw_guidebook_search_log'", $gb);
        $this->assertStringNotContainsString("update_option('hw_guidebook_search_log'", $gb_search);
        $this->assertStringNotContainsString('dbDelta(', $gb);
        $this->assertStringNotContainsString('dbDelta(', $gb_search);

        // REST endpoints + misses table + WP-Admin screen + Help Drawer + Changelog include.
        $this->assertStringContainsString("'/guidebook/search'", $gb_search);
        $this->assertStringContainsString("'/guidebook/search-log'", $gb_search);
        $this->assertStringContainsString("'/guidebook/article/(?P<slug>[a-z0-9-]+)'", $gb_search);
        $this->assertStringContainsString("'/guidebook/helpful'", $gb_search);
        $this->assertStringContainsString('hw_guidebook_search_misses', $gb_search);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS', $gb_search);
        $this->assertStringContainsString('Top Unanswered Searches', $gb_search);
        $this->assertStringContainsString('data-hw-help-drawer="1"', $gb);
        $this->assertStringContainsString("require_once __DIR__ . '/HearthWriteGuidebookSearch.php';", $gb);
        $this->assertStringContainsString("require_once __DIR__ . '/HearthWriteChangelog.php';", $gb);

        // Audience pills + helpfulness footer across render/search partials.
        $this->assertStringContainsString('data-hw-gb-audience-bar', $gb_render);
        $this->assertStringContainsString('hw_guidebook_render_helpful_section', $gb_render);
        $this->assertStringContainsString('Was this helpful?', $gb_search);
        $this->assertStringContainsString('Open Support', $gb_search);
        $this->assertStringContainsString('Suggest an edit', $gb_search);

        // JS regression fix: does NOT immediately call apply(input.value on load, uses REST endpoints + Help Drawer.
        $this->assertStringNotContainsString("apply(input.value || '', { syncUrl: false })", $gb_js);
        $this->assertStringContainsString("'/search'", $gb_js);
        $this->assertStringContainsString("'/search-log'", $gb_js);
        $this->assertStringContainsString("'/helpful'", $gb_js);
        $this->assertStringContainsString('hw-gb-drawer', $gb_js);

        // Track copy standardized in seed files.
        $this->assertDoesNotMatchRegularExpression('/Hearthside|Hearthwright/i', $seed);
        $this->assertDoesNotMatchRegularExpression('/Hearthside|Hearthwright/i', $seed_v16);

        // Seed tags populated via runner.
        $this->assertStringContainsString('hw_guidebook_default_tags_for_slug', $seed_runner);
        $this->assertStringContainsString('hw_guidebook_backfill_missing_tags', $seed_runner);
        require_once self::theme_dir() . '/PHP/content/HearthWriteGuidebookSeedRunner.php';
        $this->assertContains('import', hw_guidebook_default_tags_for_slug('importing-a-story', 'the-workshop'));
        $this->assertContains('wanderer', hw_guidebook_default_tags_for_slug('wanderer-and-emberwright', 'the-lexicon'));
    }

    public function test_contextual_help_wired_in_almanac_and_onboardings(): void {
        $almanac = self::read_theme_file('PHP/studio/HearthWriteStudioAlmanac.php');
        $creator = self::read_theme_file('PHP/studio/HearthWriteCreatorOnboarding.php');
        $reader = self::read_theme_file('PHP/story-reader/HearthWriteReaderOnboardingRender.php');

        $this->assertStringContainsString('data-hw-help-drawer="1"', $almanac);
        $this->assertStringContainsString('hw_almanac_contextual_help_strip', $almanac);

        $this->assertStringContainsString('authors-almanac', $creator);
        $this->assertStringContainsString('importing-a-story', $creator);
        $this->assertStringContainsString('hw_guidebook_learn_more_link', $creator);

        $this->assertStringContainsString('Reader Guidebook', $reader);
        $this->assertStringContainsString('using-explore', $reader);
        $this->assertStringContainsString('continue-reading-and-library', $reader);
    }

    public function test_changelog_helpers_and_unread_detection(): void {
        $this->stubCommonWpHelpers();
        require_once self::theme_dir() . '/PHP/content/HearthWriteChangelog.php';

        $this->assertSame([12, 45, 99], hw_changelog_parse_suggestion_ids('12, #45 12, 99, 0'));
        $this->assertSame([], hw_changelog_parse_suggestion_ids(''));

        $this->assertFalse(hw_changelog_has_unread(1, 0, 0));
        $this->assertTrue(hw_changelog_has_unread(1, 1700000500, 1700000100));
        $this->assertFalse(hw_changelog_has_unread(1, 1700000500, 1700000500));
        $this->assertFalse(hw_changelog_has_unread(1, 1700000500, 1700000900));

        $src = self::read_theme_file('PHP/content/HearthWriteChangelog.php');
        $this->assertStringContainsString("define('HW_CHANGELOG_CPT', 'hw_changelog')", $src);
        $this->assertStringContainsString("add_shortcode('hearthwrite_changelog'", $src);
        $this->assertStringContainsString('hw_changelog_shipped_suggestions', $src);
        // Zero GET-time DB writes: shortcode must not call hw_changelog_mark_seen() directly, and must ack via POST.
        $this->assertMatchesRegularExpression('/function hw_changelog_shortcode\([^)]*\)\s*\{(?:(?!hw_changelog_mark_seen\().)*?data-hw-changelog-seen-url/s', $src);

        // Suggestions security: guest viewer===0 must never get OR author_user_id = 0, and merged source cannot re-merge.
        $api = self::read_theme_file('PHP/social/HearthWriteSuggestionsApi.php');
        $this->assertStringContainsString("'source_merged'", $api);
        $this->assertStringContainsString('if ($viewer > 0)', $api);
    }

    public function test_clay_css_files_have_no_raw_hex_or_rgba_literals(): void {
        $clay_sheets = [
            'CSS/HearthWriteGuidebook.css',
            'CSS/HearthWriteSuggestions.css',
            'CSS/HearthWriteStudioAlmanac.css',
        ];
        foreach ($clay_sheets as $sheet) {
            $css = self::read_theme_file($sheet);
            // Strip CSS comments before scanning.
            $clean = (string) preg_replace('/\/\*[\s\S]*?\*\//', '', $css);
            $this->assertDoesNotMatchRegularExpression(
                '/#[0-9a-fA-F]{3,8}\b|rgba?\s*\(/i',
                $clean,
                "Raw hex or rgb/rgba color literal found in {$sheet}"
            );
        }
    }
}
