<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;

final class AiTrustAndDefenseTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        Monkey\setUp();
        Functions\when('add_filter')->justReturn(true);
        Functions\when('add_action')->justReturn(true);
        self::require_module('HearthWriteSeoCanonicalRss.php');
        self::require_module('HearthWriteAntiPiracy.php');
        self::require_module('HearthWriteStoryTrust.php');
        self::require_module('HearthWriteStoryHeroParts.php');
        Monkey\tearDown();
    }

    public function test_robots_txt_disallows_all_major_ai_bots_and_keeps_search_engines(): void {
        $base = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
        $out = hw_seo_filter_robots_txt($base, true);

        $expected_bots = [
            'GPTBot',
            'ChatGPT-User',
            'OAI-SearchBot',
            'CCBot',
            'ClaudeBot',
            'Claude-Web',
            'anthropic-ai',
            'Google-Extended',
            'Bytespider',
            'Applebot-Extended',
            'PerplexityBot',
            'Amazonbot',
            'Meta-ExternalAgent',
            'Diffbot',
            'Cohere-ai',
        ];
        foreach ($expected_bots as $bot) {
            $this->assertStringContainsString("User-agent: {$bot}\nDisallow: /story/\nDisallow: /chapter/", $out);
        }

        // Googlebot and Bingbot must not be disallowed.
        $this->assertStringNotContainsString('User-agent: Googlebot', $out);
        $this->assertStringNotContainsString('User-agent: Bingbot', $out);

        // Idempotent on second call.
        $this->assertSame($out, hw_seo_filter_robots_txt($out, true));
    }

    public function test_anti_piracy_chapter_headers_wp_robots_and_tdmrep(): void {
        $this->assertSame(
            'noarchive, noai, noimageai, max-snippet:160',
            hw_anti_piracy_chapter_robots_header()
        );

        Functions\when('is_admin')->justReturn(false);
        Functions\when('is_singular')->alias(static function ($type = '') {
            return $type === 'chapter';
        });

        $robots = hw_anti_piracy_filter_wp_robots(['max-image-preview' => 'large']);
        $this->assertTrue($robots['noarchive']);
        $this->assertTrue($robots['noai']);
        $this->assertTrue($robots['noimageai']);
        $this->assertSame('160', $robots['max-snippet']);

        $tdm = hw_anti_piracy_tdmrep_payload();
        $this->assertCount(2, $tdm);
        $this->assertSame('/story/', $tdm[0]['location']);
        $this->assertSame(1, $tdm[0]['tdm-reservation']);
        $this->assertSame('/chapter/', $tdm[1]['location']);
        $this->assertSame(1, $tdm[1]['tdm-reservation']);

        Functions\when('home_url')->justReturn('https://hearthwrite.test/WordPressWebsite/');
        $this->assertTrue(hw_anti_piracy_is_tdmrep_request('/.well-known/tdmrep.json'));
        $this->assertTrue(hw_anti_piracy_is_tdmrep_request('/WordPressWebsite/.well-known/tdmrep.json'));
        $this->assertFalse(hw_anti_piracy_is_tdmrep_request('/story/my-novel/'));
    }

    public function test_anti_piracy_blocks_ai_crawler_uas_but_allows_search_and_browsers(): void {
        $blocked = [
            'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.0; +https://openai.com/gptbot)',
            'ChatGPT-User/1.0',
            'OAI-SearchBot/1.0',
            'CCBot/2.0 (https://commoncrawl.org/faq/)',
            'ClaudeBot/1.0',
            'Claude-Web/1.0',
            'anthropic-ai',
            'Google-Extended',
            'Bytespider',
            'Applebot-Extended/0.1',
            'PerplexityBot/1.0',
            'Amazonbot/0.1',
            'Meta-ExternalAgent/1.1',
            'Diffbot/0.1',
            'Cohere-ai',
        ];
        foreach ($blocked as $ua) {
            $this->assertTrue(hw_anti_piracy_is_scraper_ua($ua), "Expected AI UA to be blocked: {$ua}");
        }

        $allowed = [
            'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/125.0.0.0 Safari/537.36',
        ];
        foreach ($allowed as $ua) {
            $this->assertFalse(hw_anti_piracy_is_scraper_ua($ua), "Expected UA to be allowed: {$ua}");
        }
    }

    public function test_ai_disclosure_normalization_and_labels(): void {
        Functions\when('sanitize_key')->alias(static function ($v) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v));
        });
        Functions\when('__')->returnArg(1);

        $this->assertSame('human_written', hw_story_ai_disclosure_normalize(''));
        $this->assertSame('human_written', hw_story_ai_disclosure_normalize('unknown_value'));
        $this->assertSame('ai_assisted_editing', hw_story_ai_disclosure_normalize('ai_assisted_editing'));
        $this->assertSame('ai_generated', hw_story_ai_disclosure_normalize('ai_generated'));

        $this->assertSame('Human Written', hw_story_ai_disclosure_label('human_written'));
        $this->assertSame('AI-Assisted Editing', hw_story_ai_disclosure_label('ai_assisted_editing'));
        $this->assertSame('AI-Generated', hw_story_ai_disclosure_label('ai_generated'));
    }

    public function test_chapter_provenance_and_story_human_verified_evaluator(): void {
        Functions\when('sanitize_key')->alias(static fn($v) => preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)));
        Functions\when('__')->returnArg(1);

        // Single-shot paste (1 session) fails.
        $this->assertFalse(hw_story_trust_evaluate_chapter_provenance(1, [2400], false));
        // Repeated saves with 0 word deltas fail.
        $this->assertFalse(hw_story_trust_evaluate_chapter_provenance(3, [2400, 0, 0], false));
        // Imported chapter fails even with multiple sessions.
        $this->assertFalse(hw_story_trust_evaluate_chapter_provenance(4, [300, 450, 200, -50], true));
        // Native incremental authoring across >= 2 sessions passes.
        $this->assertTrue(hw_story_trust_evaluate_chapter_provenance(2, [350, 420], false));
        $this->assertTrue(hw_story_trust_evaluate_chapter_provenance(3, [500, 300, -40], false));

        // Story-level evaluator: >= 75% verified, non-imported, human_written, >= 1 published chapter.
        $pass_exact = hw_story_evaluate_human_verified([
            'is_imported' => false,
            'ai_disclosure' => 'human_written',
            'published_chapters' => 4,
            'verified_chapters' => 3,
        ]);
        $this->assertTrue($pass_exact['verified']);
        $this->assertSame(0.75, $pass_exact['ratio']);

        $fail_ratio = hw_story_evaluate_human_verified([
            'is_imported' => false,
            'ai_disclosure' => 'human_written',
            'published_chapters' => 3,
            'verified_chapters' => 2,
        ]);
        $this->assertFalse($fail_ratio['verified']);
        $this->assertContains('insufficient_native_chapter_ratio', $fail_ratio['reasons']);

        $fail_import = hw_story_evaluate_human_verified([
            'is_imported' => true,
            'ai_disclosure' => 'human_written',
            'published_chapters' => 4,
            'verified_chapters' => 4,
        ]);
        $this->assertFalse($fail_import['verified']);
        $this->assertContains('story_is_imported', $fail_import['reasons']);

        $fail_ai = hw_story_evaluate_human_verified([
            'is_imported' => false,
            'ai_disclosure' => 'ai_assisted_editing',
            'published_chapters' => 4,
            'verified_chapters' => 4,
        ]);
        $this->assertFalse($fail_ai['verified']);
        $this->assertContains('ai_disclosure_not_human_written', $fail_ai['reasons']);

        $fail_empty = hw_story_evaluate_human_verified([
            'is_imported' => false,
            'ai_disclosure' => 'human_written',
            'published_chapters' => 0,
            'verified_chapters' => 0,
        ]);
        $this->assertFalse($fail_empty['verified']);
        $this->assertContains('no_published_chapters', $fail_empty['reasons']);
    }

    public function test_story_hero_trust_badges_render_disclosure_and_conditional_human_verified(): void {
        Functions\when('absint')->alias(static fn($v) => abs((int) $v));
        Functions\when('sanitize_key')->alias(static fn($v) => preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)));
        Functions\when('esc_attr')->returnArg(1);
        Functions\when('esc_html')->returnArg(1);
        Functions\when('esc_html__')->returnArg(1);
        Functions\when('__')->returnArg(1);

        Functions\when('get_post_meta')->alias(static function ($id, $key) {
            if ((int) $id === 101) {
                if ($key === 'hw_story_ai_disclosure') return 'human_written';
                if ($key === 'hw_story_human_verified') return '1';
                return '';
            }
            if ((int) $id === 102) {
                if ($key === 'hw_story_ai_disclosure') return 'ai_assisted_editing';
                if ($key === 'hw_story_human_verified') return '1';
                return '';
            }
            return '';
        });

        $verified_html = hw_story_hero_trust_badges_html(101);
        $this->assertStringContainsString('data-hw-ai-disclosure="human_written"', $verified_html);
        $this->assertStringContainsString('Human Written', $verified_html);
        $this->assertStringContainsString('data-hw-human-verified="1"', $verified_html);
        $this->assertStringContainsString('Human Verified', $verified_html);

        $assisted_html = hw_story_hero_trust_badges_html(102);
        $this->assertStringContainsString('data-hw-ai-disclosure="ai_assisted_editing"', $assisted_html);
        $this->assertStringContainsString('AI-Assisted Editing', $assisted_html);
        $this->assertStringNotContainsString('data-hw-human-verified="1"', $assisted_html);
    }
}
