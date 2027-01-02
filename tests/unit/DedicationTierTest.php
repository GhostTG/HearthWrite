<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

/**
 * Unit tests for Wave 1C:
 * - Dedication Tier D7 locked taxonomy & boundary mapping
 * - Gamification firewall compliance on HearthWriteChapterDiscussion.php
 * - Chapter comment pagination helper bounds & metadata
 * - Story review pagination query, sorting, filtering, Load More rendering & AJAX registry
 *
 * @package HearthWrite
 */
final class DedicationTierTest extends HearthwriteUnitTestCase {

    protected function set_up(): void {
        parent::set_up();

        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('sanitize_text_field')->returnArg();
        Functions\when('sanitize_key')->alias(static function ($key): string {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key) ?? '');
        });
        Functions\when('sanitize_html_class')->alias(static function ($cls): string {
            return preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $cls) ?? '';
        });
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('wp_unslash')->returnArg();
        Functions\when('wp_kses_post')->returnArg();
        Functions\when('wpautop')->alias(static fn($s): string => '<p>' . trim((string) $s) . '</p>');
        Functions\when('number_format_i18n')->alias(static fn($n): string => number_format((float) $n));
        Functions\when('is_user_logged_in')->justReturn(false);
        Functions\when('get_the_author_meta')->alias(static fn($f, $uid): string => 'Reader #' . (int) $uid);
        Functions\when('get_avatar_url')->justReturn('');
        Functions\when('hw_hero_clean_score')->alias(static fn($v, $d = 1): string => number_format((float) $v, (int) $d));
        Functions\when('hw_hero_star_text')->alias(static fn($v): string => '★★★★★');
        Functions\when('hw_hero_user_chapters_read_for_story')->justReturn(0);
        Functions\when('hw_find_review_vote')->justReturn(0);
    }

    private function themePhp(string $rel): string {
        return dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/' . $rel;
    }

    public function test_dedication_tier_d7_boundaries_and_labels(): void {
        require_once $this->themePhp('story-reader/HearthWriteChapterDiscussion.php');

        $cases = [
            [-5, 'new-reader', 'New Reader'],
            [0, 'new-reader', 'New Reader'],
            [14, 'new-reader', 'New Reader'],
            [15, 'regular', 'Regular'],
            [39, 'regular', 'Regular'],
            [40, 'devoted', 'Devoted'],
            [59, 'devoted', 'Devoted'],
            [60, 'hearthsworn', 'Hearthsworn'],
            [79, 'hearthsworn', 'Hearthsworn'],
            [80, 'chronicler', 'Chronicler'],
            [100, 'chronicler', 'Chronicler'],
        ];

        foreach ($cases as [$score, $expectedSlug, $expectedLabel]) {
            $tier = hw_reader_dedication_tier_from_score($score);
            $this->assertSame($expectedSlug, $tier['slug'], "Score {$score} slug mismatch");
            $this->assertSame($expectedLabel, $tier['label'], "Score {$score} label mismatch");
        }
    }

    public function test_chapter_discussion_has_no_legacy_tier_names_or_xp_reads(): void {
        $path = $this->themePhp('story-reader/HearthWriteChapterDiscussion.php');
        $src = (string) file_get_contents($path);

        // No old tier slugs/labels remain.
        foreach (["'kindling'", "'ember'", "'hearthbound'", "'chronicle'", "'Kindling'", "'Ember'", "'Hearthbound'", "'Chronicle'"] as $legacy) {
            $this->assertStringNotContainsString($legacy, $src, "Legacy tier reference {$legacy} must be removed");
        }

        // Strict gam_firewall isolation: never read XP/badges/streaks.
        foreach (['hw_reader_xp', 'hw_author_xp', 'hw_reader_tier_slug', 'hw_author_tier_slug', 'hw_user_badges', 'hw_streaks', 'hw_gam_award('] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $src, "HearthWriteChapterDiscussion.php must not reference {$forbidden}");
        }
    }

    public function test_chapter_comment_pagination_params_and_meta(): void {
        require_once $this->themePhp('story-reader/HearthWriteChapterDiscussion.php');

        // Defaults: page=1, per_page=25
        $def = hw_chapter_discussion_pagination_params(0, 0);
        $this->assertSame(1, $def['page']);
        $this->assertSame(25, $def['per_page']);
        $this->assertSame(0, $def['offset']);

        // Max per_page clamped at 50
        $clamped = hw_chapter_discussion_pagination_params(3, 999);
        $this->assertSame(3, $clamped['page']);
        $this->assertSame(50, $clamped['per_page']);
        $this->assertSame(100, $clamped['offset']);

        // Has more on page 1 of 60 top-level comments
        $m1 = hw_chapter_discussion_pagination_meta(1, 25, 25, 60);
        $this->assertTrue($m1['has_more']);
        $this->assertSame(2, $m1['next_page']);
        $this->assertSame(60, $m1['total_top_level']);

        // Final page (page 3 of 60 -> offset 50 + 10 = 60)
        $m3 = hw_chapter_discussion_pagination_meta(3, 25, 10, 60);
        $this->assertFalse($m3['has_more']);
        $this->assertNull($m3['next_page']);
        $this->assertSame(60, $m3['total_top_level']);
    }

    public function test_story_reviews_pagination_sort_filter_and_load_more_button(): void {
        $fakeCards = [];
        for ($i = 1; $i <= 14; $i++) {
            $fakeCards[] = [
                'review_id' => 100 + $i,
                'overall' => $i <= 4 ? 2.0 : 5.0,
                'text' => ($i % 2 === 0) ? "Written review #{$i}" : '',
                'author_reply_html' => '',
                'author_reply_date_label' => '',
                'net_score' => $i * 3,
                'user_id' => 200 + $i,
                'updated_at' => sprintf('2026-12-%02d 12:00:00', $i),
                'date_label' => sprintf('Dec %d, 2026', $i),
            ];
        }

        Functions\when('hw_review_cards')->alias(static fn($sid, $limit = 10, $order = 'recent') => array_slice($fakeCards, 0, $limit));
        Functions\when('hw_review_store_star_counts')->justReturn([]);

        require_once $this->themePhp('story-reader/HearthWriteStoryClayTabs.php');

        // Default page 1 (per_page 10) of 14 reviews -> has_more = true, next_page = 2
        $p1 = hw_story_clay_query_reviews(42, 1, 10, 'helpful', 'all');
        $this->assertCount(10, $p1['cards']);
        $this->assertSame(14, $p1['total']);
        $this->assertTrue($p1['has_more']);
        $this->assertSame(2, $p1['next_page']);
        $this->assertSame(114, $p1['cards'][0]['review_id']); // highest net_score first

        // Page 2 -> remaining 4 cards, has_more = false
        $p2 = hw_story_clay_query_reviews(42, 2, 10, 'helpful', 'all');
        $this->assertCount(4, $p2['cards']);
        $this->assertFalse($p2['has_more']);
        $this->assertNull($p2['next_page']);

        // per_page clamped at max 25
        $clamped = hw_story_clay_query_reviews(42, 1, 99, 'critical', 'all');
        $this->assertSame(25, $clamped['per_page']);
        $this->assertSame(2.0, (float) $clamped['cards'][0]['overall']);

        // Filter written -> 7 cards (even numbers 2..14)
        $written = hw_story_clay_query_reviews(42, 1, 10, 'recent', 'written');
        $this->assertSame(7, $written['total']);
        $this->assertFalse($written['has_more']);
        $this->assertSame(114, $written['cards'][0]['review_id']);

        // Panel renders Load more reviews button when total > 10 (not hidden)
        $panelHtml = hw_story_clay_reviews_panel(42, [
            'rating' => 4.5,
            'rating_count' => 14,
            'bar_rows' => [],
        ]);
        $this->assertStringContainsString('data-hw-action="load-more-reviews"', $panelHtml);
        $this->assertStringContainsString('Load more reviews', $panelHtml);
        $this->assertStringContainsString('data-hw-reviews-more>', $panelHtml);
        $this->assertStringContainsString('data-review-id="114"', $panelHtml);
    }

    public function test_story_reviews_ajax_registered_in_registry(): void {
        require_once $this->themePhp('core/HearthWriteAjaxRegistry.php');
        hw_ajax_registry_flush_cache();

        $desc = hw_ajax_descriptor('hw_get_story_reviews');
        $this->assertNotNull($desc);
        $this->assertFalse($desc['mutating']);
        $this->assertSame('guest', $desc['auth']);
        $this->assertSame('hw_story_nonce', $desc['nonce']);
        $this->assertSame(120, $desc['limit']);
    }
}
