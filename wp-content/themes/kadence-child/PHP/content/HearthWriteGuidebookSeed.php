<?php
/**
 * Seed / refresh Guidebook articles (shipped features + Lexicon).
 * Pass $force_update=true to rewrite body/meta for existing slugs.
 *
 * Voice rules: plain English, human host tone, short sentences.
 * Prefer “you can…” and everyday words. Explain how outcomes are decided
 * in plain language (what feeds a score, what waits for a bigger sample)
 * without dumping engineering keys or raw formulas. Link Lexicon terms
 * instead of repeating every definition on every page.
 */
if (!defined('ABSPATH')) {
    exit;
}

$hw_gb_seed_discovery = __DIR__ . '/HearthWriteGuidebookSeedDiscovery.php';
if (is_readable($hw_gb_seed_discovery)) {
    require_once $hw_gb_seed_discovery;
}

if (!function_exists('hw_guidebook_seed_defs')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_guidebook_seed_defs() {
        $explore = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('explore', '/explore/') : home_url('/explore/');
        $collections = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('collections', '/collections/') : home_url('/collections/');
        $library = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('library', '/library/') : home_url('/library/');
        $communities = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('communities', '/communities/') : home_url('/communities/');
        $social = function_exists('hw_feed_page_url') ? hw_feed_page_url() : home_url('/social/');
        $studio = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('studio', '/studio/') : home_url('/studio/');
        $profile = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('profile', '/profile/') : home_url('/profile/');
        $rankings = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('collections', '/collections/') : home_url('/collections/');
        $settings = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('settings', '/settings/') : home_url('/settings/');
        $notif = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('notifications', '/notifications/') : home_url('/notifications/');
        $messages = function_exists('hw_messages_url') ? hw_messages_url() : home_url('/messages/');
        $wallet = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('wallet', '/wallet/') : home_url('/wallet/');
        $create = function_exists('hw_author_dashboard_create_story_url')
            ? hw_author_dashboard_create_story_url()
            : add_query_arg(['hw_dashboard' => 'create-story'], $studio);
        $analytics = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('analytics')
            : add_query_arg(['hw_dashboard' => 'analytics'], $studio);
        $analytics_retention = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('analytics', ['hw_analytics_tab' => 'retention'])
            : add_query_arg(['hw_dashboard' => 'analytics', 'hw_analytics_tab' => 'retention'], $studio);
        $analytics_reception = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('analytics', ['hw_analytics_tab' => 'reception'])
            : add_query_arg(['hw_dashboard' => 'analytics', 'hw_analytics_tab' => 'reception'], $studio);
        $arena = function_exists('hw_arena_url') ? hw_arena_url() : home_url('/writing-arena/');
        $jobs = function_exists('hw_quest_board_url') ? hw_quest_board_url() : home_url('/job-board/');
        $topic = static function ($slug) {
            $slug = sanitize_title((string) $slug);
            if (function_exists('hw_guidebook_topic_url')) {
                return hw_guidebook_topic_url($slug);
            }
            return home_url('/guidebook/topic/' . $slug . '/');
        };
        $section = static function ($slug) {
            $term = get_term_by('slug', sanitize_title((string) $slug), defined('HW_GUIDE_SECTION_TAX') ? HW_GUIDE_SECTION_TAX : 'hw_guide_section');
            if ($term && !is_wp_error($term)) {
                $link = get_term_link($term);
                if (!is_wp_error($link)) {
                    return $link;
                }
            }
            return home_url('/guidebook/section/' . sanitize_title((string) $slug) . '/');
        };

        $bodies_loader = require __DIR__ . '/HearthWriteGuidebookSeedBodies.php';
        $bodies = $bodies_loader($topic, $section);
        $v16_path = __DIR__ . '/HearthWriteGuidebookSeedV16.php';
        if (is_readable($v16_path)) {
            $v16_loader = require $v16_path;
            if (is_callable($v16_loader)) {
                $bodies = array_merge($bodies, (array) $v16_loader($topic, $section));
            }
        }
        $cosmetics_url = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('cosmetics', '/cosmetics/') : home_url('/cosmetics/');
        $craft_studies_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('craft-studies')
            : add_query_arg(['hw_dashboard' => 'craft-studies'], $studio);
        $articles = [

            /* ========== LEXICON — orientation ========== */
            [
                'slug' => 'lexicon-how-to-read-scores',
                'title' => 'How Scores Work (Simple Version)',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'What those 0–100 numbers are trying to tell you — and how they get there.',
                'menu_order' => 5,
                'body' => $bodies['lexicon-how-to-read-scores'],
            ],

            /* ========== LEXICON — process deep-dives ========== */
            [
                'slug' => 'how-ratings-work',
                'title' => 'How Ratings Work',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Stars, recommendations, helpful votes — and why the public score is not a raw average.',
                'menu_order' => 8,
                'body' => $bodies['how-ratings-work'],
            ],
            /* how-discovery-decides → HearthWriteGuidebookSeedDiscovery.php */

            /* ========== LEXICON — one term each ========== */
            [
                'slug' => 'what-is-momentum',
                'title' => 'Momentum',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Is this story getting attention this week?',
                'menu_order' => 10,
                'feature_url' => $explore,
                'feature_label' => 'Browse by Momentum',
                'body' => $bodies['what-is-momentum'],
            ],
            [
                'slug' => 'critically-acclaimed',
                'title' => 'Critically Acclaimed',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Readers rate it highly and say they’d recommend it.',
                'menu_order' => 12,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => $bodies['critically-acclaimed'],
            ],
            [
                'slug' => 'what-is-a-fan',
                'title' => 'What Is a Fan?',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Someone who stuck around — not everyone who opened chapter one.',
                'menu_order' => 20,
                'body' => $bodies['what-is-a-fan'],
            ],
            [
                'slug' => 'follow',
                'title' => 'Follow',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => '“Keep me with this serial.”',
                'menu_order' => 81,
                'body' => $bodies['follow'],
            ],
            [
                'slug' => 'favorite',
                'title' => 'Favorite',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'A personal “I love this” bookmark.',
                'menu_order' => 82,
                'body' => $bodies['favorite'],
            ],
            [
                'slug' => 'library-status',
                'title' => 'Library Status',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Currently Reading, Want to Read, Finished — your shelf labels.',
                'menu_order' => 83,
                'feature_url' => $library,
                'feature_label' => 'Open Library',
                'body' => $bodies['library-status'],
            ],
            [
                'slug' => 'continue-reading',
                'title' => 'Continue Reading',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Pick up where you left off.',
                'menu_order' => 84,
                'feature_url' => $library,
                'feature_label' => 'Open Library',
                'body' => $bodies['continue-reading'],
            ],
            [
                'slug' => 'chapter-likes',
                'title' => 'Chapter Likes',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'A quick “this chapter landed” while you read.',
                'menu_order' => 85,
                'body' => $bodies['chapter-likes'],
            ],
            [
                'slug' => 'unique-readers',
                'title' => 'Unique Readers',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'How many distinct people engaged — not how many times a page loaded.',
                'menu_order' => 70,
                'body' => $bodies['unique-readers'],
            ],
            [
                'slug' => 'views-and-opens',
                'title' => 'Views & Opens',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'How often chapters were opened.',
                'menu_order' => 71,
                'body' => $bodies['views-and-opens'],
            ],
            [
                'slug' => 'bounce-rate',
                'title' => 'Bounce Rate',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'People who leave after barely starting.',
                'menu_order' => 72,
                'body' => $bodies['bounce-rate'],
            ],
            [
                'slug' => 'commons-trust',
                'title' => 'Community Trust',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'Reputation from community participation across the site.',
                'menu_order' => 35,
                'feature_url' => $communities,
                'feature_label' => 'Open Communities',
                'body' => $bodies['commons-trust'],
            ],
            [
                'slug' => 'fan-score-vs-fandom',
                'title' => 'Fan Score vs Dedication',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Two different ideas that people mix up.',
                'menu_order' => 30,
                'body' => $bodies['fan-score-vs-fandom'],
            ],
            [
                'slug' => 'fan-strength-and-loyalty',
                'title' => 'Fan Strength & Fan Loyalty',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'Two building blocks of Fan Score.',
                'menu_order' => 40,
                'feature_url' => $analytics_reception,
                'feature_label' => 'Open Reception',
                'body' => $bodies['fan-strength-and-loyalty'],
            ],
            [
                'slug' => 'hidden-gem-bingeable-acclaim',
                'title' => 'Quality Shelves at a Glance',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Hidden Gem, Bingeable, and Critically Acclaimed — three different compliments.',
                'menu_order' => 50,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => $bodies['hidden-gem-bingeable-acclaim'],
            ],
            [
                'slug' => 'popular-vs-rising',
                'title' => 'Popular vs Consistency',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Fame versus recent updates and ongoing reader activity.',
                'menu_order' => 55,
                'body' => $bodies['popular-vs-rising'],
            ],
            [
                'slug' => 'confidence-and-snapshots',
                'title' => 'Why Scores Change Slowly',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Quiet early numbers, and shelves that rebuild on a schedule.',
                'menu_order' => 60,
                'body' => $bodies['confidence-and-snapshots'],
            ],
            [
                'slug' => 'retention-bounce-uniques',
                'title' => 'Audience Size Words',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'Uniques, views, bounce — quick pointers.',
                'menu_order' => 73,
                'body' => $bodies['retention-bounce-uniques'],
            ],
            [
                'slug' => 'follow-favorite-library-status',
                'title' => 'Follow, Favorite & Library',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Three buttons, three jobs.',
                'menu_order' => 80,
                'body' => $bodies['follow-favorite-library-status'],
            ],
            [
                'slug' => 'wanderer-and-emberwright',
                'title' => 'Hearthside & Hearthwright XP',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Two separate XP tracks (Reader and Author), daily caps, and tier ladders.',
                'menu_order' => 90,
                'feature_url' => $profile,
                'feature_label' => 'Open Profile',
                'body' => $bodies['wanderer-and-emberwright'],
            ],
            [
                'slug' => 'tiered-badges',
                'title' => 'Seals & Tiers',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => '17 Seal families climbing from Bronze to Ember with Wisp rewards.',
                'menu_order' => 95,
                'feature_url' => $profile,
                'feature_label' => 'Open Profile',
                'body' => $bodies['tiered-badges'],
            ],
            [
                'slug' => 'daily-and-weekly-goals',
                'title' => 'Daily & Weekly Goals',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Small Progress goals that gently nudge habits — not a second Job Board.',
                'menu_order' => 48,
                'feature_url' => $profile,
                'feature_label' => 'Open Profile',
                'body' => $bodies['daily-and-weekly-goals'],
            ],

            /* ========== HEARTH ========== */
            [
                'slug' => 'what-is-hearthwrite',
                'title' => 'What Is HearthWrite?',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'A home for long stories told chapter by chapter.',
                'menu_order' => 10,
                'feature_url' => $explore,
                'feature_label' => 'Explore stories',
                'body' => $bodies['what-is-hearthwrite'],
            ],
            [
                'slug' => 'getting-started',
                'title' => 'Getting Started',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Five minutes to feel at home.',
                'menu_order' => 20,
                'feature_url' => $explore,
                'feature_label' => 'Start exploring',
                'body' => $bodies['getting-started'],
            ],
            [
                'slug' => 'account-settings',
                'title' => 'Settings',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Password, email, privacy, notifications, and leaving gently.',
                'menu_order' => 35,
                'feature_url' => $settings,
                'feature_label' => 'Open Settings',
                'body' => $bodies['account-settings'],
            ],
            [
                'slug' => 'pausing-and-deleting',
                'title' => 'Pause or Leave',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Take a break — or leave on your terms.',
                'menu_order' => 36,
                'feature_url' => $settings . '#safety',
                'feature_label' => 'Data & safety',
                'body' => $bodies['pausing-and-deleting'],
            ],
            [
                'slug' => 'privacy-and-content-prefs',
                'title' => 'Privacy & Content Filters',
                'section' => 'the-hearth',
                'audience' => 'reader',
                'subtitle' => 'Who sees your profile, and what Explore shows you.',
                'menu_order' => 37,
                'feature_url' => $settings . '#privacy',
                'feature_label' => 'Privacy settings',
                'body' => $bodies['privacy-and-content-prefs'],
            ],
            [
                'slug' => 'notification-preferences',
                'title' => 'Notification Preferences',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Choose what pings you — and what stays quiet.',
                'menu_order' => 38,
                'feature_url' => $settings . '#notifications',
                'feature_label' => 'Notification settings',
                'body' => $bodies['notification-preferences'],
            ],
            [
                'slug' => 'your-profile',
                'title' => 'Your Profile',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'How people meet you on HearthWrite.',
                'menu_order' => 40,
                'feature_url' => $profile,
                'feature_label' => 'Open Profile',
                'body' => $bodies['your-profile'],
            ],
            [
                'slug' => 'notifications-inbox',
                'title' => 'Your Inbox',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Chapter alerts, replies, badges, and job updates in one place.',
                'menu_order' => 42,
                'feature_url' => $notif,
                'feature_label' => 'Open Notifications',
                'body' => $bodies['notifications-inbox'],
            ],
            [
                'slug' => 'member-follows-and-friends',
                'title' => 'Follows & Friends',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Two ways to connect with other readers and authors.',
                'menu_order' => 43,
                'feature_url' => $profile,
                'feature_label' => 'Open Profile',
                'body' => $bodies['member-follows-and-friends'],
            ],
            [
                'slug' => 'direct-messages',
                'title' => 'Direct Messages',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Private 1:1 conversations.',
                'menu_order' => 44,
                'feature_url' => $messages,
                'feature_label' => 'Open Messages',
                'body' => $bodies['direct-messages'],
            ],
            [
                'slug' => 'dm-privacy',
                'title' => 'Who Can Message You',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Control who can start a private conversation.',
                'menu_order' => 45,
                'feature_url' => $settings . '#privacy',
                'feature_label' => 'Privacy settings',
                'body' => $bodies['dm-privacy'],
            ],
            [
                'slug' => 'blocking-members',
                'title' => 'Blocking',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Stop contact when you need to.',
                'menu_order' => 46,
                'feature_url' => $settings . '#privacy',
                'feature_label' => 'Blocked list',
                'body' => $bodies['blocking-members'],
            ],
            [
                'slug' => 'streaks-and-graces',
                'title' => 'Streaks, Graces & Freezes',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Read, Write, and Prompt streaks, earned Graces, auto-bridging, and optional freezes.',
                'menu_order' => 48,
                'feature_url' => $profile,
                'feature_label' => 'Open Profile',
                'body' => $bodies['streaks-and-graces'],
            ],

            /* ========== LIBRARY ========== */
            [
                'slug' => 'finding-stories',
                'title' => 'Finding Stories',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'Home for moods, Explore to filter, Collections for curated shelves.',
                'menu_order' => 10,
                'feature_url' => $explore,
                'feature_label' => 'Open Explore',
                'body' => $bodies['finding-stories'],
            ],
            [
                'slug' => 'using-explore',
                'title' => 'Using Explore',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'Lanes, sorts, and filters — without the mystery.',
                'menu_order' => 12,
                'feature_url' => $explore,
                'feature_label' => 'Open Explore',
                'body' => $bodies['using-explore'],
            ],
            [
                'slug' => 'using-collections',
                'title' => 'Using Collections',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'Ready-made shelves for different moods.',
                'menu_order' => 14,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => $bodies['using-collections'],
            ],
            [
                'slug' => 'using-rankings',
                'title' => 'Ranked shelves',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'How discovery scores show up on Collections.',
                'menu_order' => 16,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => $bodies['using-rankings'],
            ],
            [
                'slug' => 'reading-a-story',
                'title' => 'Reading a Story',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'From the story page into the chapter reader.',
                'menu_order' => 20,
                'body' => $bodies['reading-a-story'],
            ],
            [
                'slug' => 'continue-reading-and-library',
                'title' => 'Your Library',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'Continue Reading, statuses, and personal lists.',
                'menu_order' => 30,
                'feature_url' => $library,
                'feature_label' => 'Open Library',
                'body' => $bodies['continue-reading-and-library'],
            ],
            [
                'slug' => 'ratings-and-reviews',
                'title' => 'Ratings & Reviews',
                'section' => 'the-library',
                'audience' => 'everyone',
                'subtitle' => 'Stars, written thoughts, and “would you recommend this?”',
                'menu_order' => 40,
                'body' => $bodies['ratings-and-reviews'],
            ],

            /* ========== ALMANAC (Studio + discovery literacy) ========== */
            [
                'slug' => 'authors-almanac',
                'title' => 'Author’s Almanac',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Short definitions for Studio tools — inside Writing Studio.',
                'menu_order' => 5,
                'feature_url' => add_query_arg(['hw_dashboard' => 'almanac'], $studio),
                'feature_label' => 'Open Almanac',
                'body' => $bodies['authors-almanac'],
            ],
            [
                'slug' => 'fan-score',
                'title' => 'Fan Score',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'How devoted your audience feels — for authors, in Studio.',
                'menu_order' => 20,
                'feature_url' => $analytics_reception,
                'feature_label' => 'Open Reception',
                'body' => $bodies['fan-score'],
            ],
            [
                'slug' => 'fan-loyalty',
                'title' => 'Fan Loyalty',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Do readers stay and finish?',
                'menu_order' => 22,
                'feature_url' => $analytics_reception,
                'feature_label' => 'Open Reception',
                'body' => $bodies['fan-loyalty'],
            ],
            [
                'slug' => 'fan-strength',
                'title' => 'Fan Strength',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'When people show up, how hard do they commit?',
                'menu_order' => 24,
                'feature_url' => $analytics_reception,
                'feature_label' => 'Open Reception',
                'body' => $bodies['fan-strength'],
            ],
            [
                'slug' => 'strong-fan-share',
                'title' => 'Strong-Fan Share',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'What portion of your readers are truly committed?',
                'menu_order' => 26,
                'feature_url' => $analytics_reception,
                'feature_label' => 'Open Reception',
                'body' => $bodies['strong-fan-share'],
            ],
            [
                'slug' => 'dedication',
                'title' => 'Dedication',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'The badge beside a reader’s name in your story’s community.',
                'menu_order' => 28,
                'feature_url' => $communities,
                'feature_label' => 'Open Communities',
                'body' => $bodies['dedication'],
            ],
            [
                'slug' => 'momentum',
                'title' => 'Momentum',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'This week’s reading heat — for authors.',
                'menu_order' => 30,
                'feature_url' => $analytics,
                'feature_label' => 'Open Analytics',
                'body' => $bodies['momentum'],
            ],
            [
                'slug' => 'retention',
                'title' => 'Retention',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Do readers keep going after they start?',
                'menu_order' => 32,
                'feature_url' => $analytics_retention,
                'feature_label' => 'Open Retention',
                'body' => $bodies['retention'],
            ],
            [
                'slug' => 'drop-off',
                'title' => 'Drop-off',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Where readers leave a chapter unfinished.',
                'menu_order' => 34,
                'feature_url' => $analytics_retention,
                'feature_label' => 'Open Retention',
                'body' => $bodies['drop-off'],
            ],
            [
                'slug' => 'bingeable',
                'title' => 'Bingeable',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Once they start a sitting, do they keep going?',
                'menu_order' => 36,
                'feature_url' => $analytics_retention,
                'feature_label' => 'Open Retention',
                'body' => $bodies['bingeable'],
            ],
            [
                'slug' => 'story-health',
                'title' => 'Story Health',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'A coaching headline — not a public trophy.',
                'menu_order' => 38,
                'feature_url' => $analytics,
                'feature_label' => 'Open Analytics',
                'body' => $bodies['story-health'],
            ],
            /* consistency / new-noteworthy / strongest-fans → HearthWriteGuidebookSeedDiscovery.php */
            [
                'slug' => 'popular',
                'title' => 'Popular',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Readership, follows, and ratings together.',
                'menu_order' => 42,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => $bodies['popular'],
            ],
            [
                'slug' => 'hidden-gem',
                'title' => 'Hidden Gem',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Ratings and early retention, with a smaller-reach boost.',
                'menu_order' => 44,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => $bodies['hidden-gem'],
            ],
            [
                'slug' => 'confidence',
                'title' => 'Confidence',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Why new stories look quiet on purpose.',
                'menu_order' => 46,
                'feature_url' => $analytics,
                'feature_label' => 'Open Analytics',
                'body' => $bodies['confidence'],
            ],
            [
                'slug' => 'snapshots',
                'title' => 'Snapshots',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Why shelves do not reshuffle every second.',
                'menu_order' => 48,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => $bodies['snapshots'],
            ],
            [
                'slug' => 'collections',
                'title' => 'How Collections Shelves Map',
                'section' => 'the-almanac',
                'audience' => 'everyone',
                'subtitle' => 'Which shelf listens to which score.',
                'menu_order' => 50,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => $bodies['collections'],
            ],
            [
                'slug' => 'discovery-and-shelves',
                'title' => 'How Discovery Fits Together',
                'section' => 'the-almanac',
                'audience' => 'everyone',
                'subtitle' => 'Reading → scores → shelves.',
                'menu_order' => 18,
                'body' => $bodies['discovery-and-shelves'],
            ],

            /* ========== WORKSHOP ========== */
            [
                'slug' => 'creating-a-story',
                'title' => 'Creating a Story',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'Title, synopsis, cover, tags — then chapters.',
                'menu_order' => 10,
                'feature_url' => $create,
                'feature_label' => 'Create a story',
                'body' => $bodies['creating-a-story'],
            ],
            [
                'slug' => 'importing-a-story',
                'title' => 'Importing a Story',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'Bring an existing serial over, then tidy it.',
                'menu_order' => 20,
                'feature_url' => $create,
                'feature_label' => 'Open Create Story',
                'body' => $bodies['importing-a-story'],
            ],
            [
                'slug' => 'originality',
                'title' => 'Originality & Import Trust',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'Ownership checks, fingerprints, and publish gates.',
                'menu_order' => 25,
                'feature_url' => home_url('/originality/'),
                'feature_label' => 'Originality page',
                'body' => $bodies['originality'],
            ],
            [
                'slug' => 'creating-and-scheduling-chapters',
                'title' => 'Chapters & Scheduling',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'Draft, publish, or schedule from the story’s chapter tools.',
                'menu_order' => 30,
                'feature_url' => $studio,
                'feature_label' => 'Open Writing Studio',
                'body' => $bodies['creating-and-scheduling-chapters'],
            ],
            [
                'slug' => 'managing-a-story',
                'title' => 'Managing a Story',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'One home base for a serial.',
                'menu_order' => 40,
                'feature_url' => $studio,
                'feature_label' => 'Go to Stories',
                'body' => $bodies['managing-a-story'],
            ],
            [
                'slug' => 'solo-studio-and-craft-studies',
                'title' => 'Solo Studio & Craft Studies',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'Six private writing exercises, 15 verifiable craft drills, manuscript proofs, and how they relate to Trust.',
                'menu_order' => 45,
                'feature_url' => $craft_studies_url,
                'feature_label' => 'Open Craft Studies',
                'body' => $bodies['solo-studio-and-craft-studies'],
            ],
            [
                'slug' => 'story-manager-and-atlas',
                'title' => 'Story Manager, Index & Atlas Maps',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'Three-pane writing desk, Story Bible, timelines, 2D/3D Atlas maps, and import/export.',
                'menu_order' => 50,
                'feature_url' => $studio,
                'feature_label' => 'Open Studio',
                'body' => $bodies['story-manager-and-atlas'],
            ],
            [
                'slug' => 'writing-insights',
                'title' => 'Writing Insights (Readability, Rhythm & POV)',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'What Grade, Vocab, Craft highlights, Sentence Rhythm, Point of View, Echoes, and Watch List measure.',
                'menu_order' => 52,
                'feature_url' => $studio,
                'feature_label' => 'Open Studio',
                'body' => $bodies['writing-insights'],
            ],
            [
                'slug' => 'reader-anti-piracy',
                'title' => 'Anti-Piracy & Chapter Protection',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'Forensic watermarks, scraper decoys, feed redaction, and bot rate limits.',
                'menu_order' => 55,
                'feature_url' => $studio,
                'feature_label' => 'Open Studio',
                'body' => $bodies['reader-anti-piracy'],
            ],

            /* ========== LEDGER ========== */
            [
                'slug' => 'author-dashboard',
                'title' => 'Writing Studio',
                'section' => 'the-ledger',
                'audience' => 'author',
                'subtitle' => 'Overview, stories, analytics, community — your author desk.',
                'menu_order' => 10,
                'feature_url' => $studio,
                'feature_label' => 'Open Studio',
                'body' => $bodies['author-dashboard'],
            ],
            [
                'slug' => 'understanding-analytics',
                'title' => 'Studio Analytics',
                'section' => 'the-ledger',
                'audience' => 'author',
                'subtitle' => 'Overview, Audience, Retention, Chapters, Reception.',
                'menu_order' => 20,
                'feature_url' => $analytics,
                'feature_label' => 'Open Analytics',
                'body' => $bodies['understanding-analytics'],
            ],
            [
                'slug' => 'supporting-authors',
                'title' => 'Supporting Authors',
                'section' => 'the-ledger',
                'audience' => 'everyone',
                'subtitle' => 'Tips, Embers, and what money never buys.',
                'menu_order' => 30,
                'feature_url' => $wallet,
                'feature_label' => 'Open Wallet',
                'body' => $bodies['supporting-authors'],
            ],
            [
                'slug' => 'embers-and-hearthcoin',
                'title' => 'Embers',
                'section' => 'the-ledger',
                'audience' => 'everyone',
                'subtitle' => 'Hard currency bought for marketplace spend.',
                'menu_order' => 35,
                'feature_url' => $wallet . '#buy',
                'feature_label' => 'Open Wallet',
                'body' => $bodies['embers-and-hearthcoin'],
            ],
            [
                'slug' => 'wisps',
                'title' => 'Wisps',
                'section' => 'the-ledger',
                'audience' => 'everyone',
                'subtitle' => 'Free earned currency, daily caps, peer transfers, and what Wisps buy.',
                'menu_order' => 36,
                'feature_url' => $wallet . '#balances',
                'feature_label' => 'Open Wallet',
                'body' => $bodies['wisps'],
            ],
            [
                'slug' => 'cosmetics-and-flair',
                'title' => 'Cosmetics, Borders & Profile Flair',
                'section' => 'the-ledger',
                'audience' => 'everyone',
                'subtitle' => '12 modular slots, free starter borders, and the pure-flair guarantee.',
                'menu_order' => 40,
                'feature_url' => $cosmetics_url,
                'feature_label' => 'Open Cosmetics',
                'body' => $bodies['cosmetics-and-flair'],
            ],
            [
                'slug' => 'boosts-and-ad-campaigns',
                'title' => 'Story Boosts & Ad Placements',
                'section' => 'the-ledger',
                'audience' => 'everyone',
                'subtitle' => 'Four sponsored placement tiers, 30% organic reserve, and the ranking firewall.',
                'menu_order' => 45,
                'feature_url' => $wallet,
                'feature_label' => 'Open Wallet',
                'body' => $bodies['boosts-and-ad-campaigns'],
            ],

            /* ========== COMMONS ========== */
            [
                'slug' => 'community-features',
                'title' => 'Communities',
                'section' => 'the-commons',
                'audience' => 'community',
                'subtitle' => 'Story boards, genre hearths, and club rooms.',
                'menu_order' => 10,
                'feature_url' => $communities,
                'feature_label' => 'Open Communities',
                'body' => $bodies['community-features'],
            ],
            [
                'slug' => 'social-activity',
                'title' => 'Social Feed',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'For You, Following, and Communities streams plus inline posting.',
                'menu_order' => 12,
                'feature_url' => $social,
                'feature_label' => 'Open Social',
                'body' => $bodies['social-activity'],
            ],
            [
                'slug' => 'friends-messages-and-blocking',
                'title' => 'Follows, Friends, Messages & Blocking',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'How relationships, DM privacy policies, bidirectional blocking, and muting work.',
                'menu_order' => 14,
                'feature_url' => $messages,
                'feature_label' => 'Open Messages',
                'body' => $bodies['friends-messages-and-blocking'],
            ],
            [
                'slug' => 'weekly-prompt',
                'title' => 'Weekly Prompts',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'One creative invitation each week. Write, vote, celebrate.',
                'menu_order' => 15,
                'feature_url' => $arena,
                'feature_label' => 'Open Weekly Prompts',
                'body' => $bodies['weekly-prompt'],
            ],
            [
                'slug' => 'job-board',
                'title' => 'Job Board',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'Official & peer jobs, Ember escrow, 72-hour auto-release, disputes, and Trust limits.',
                'menu_order' => 20,
                'feature_url' => $jobs,
                'feature_label' => 'Open Job Board',
                'body' => $bodies['job-board'],
            ],
            [
                'slug' => 'chapter-discussion',
                'title' => 'Chapter Discussion',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'Talk about the chapter you are in.',
                'menu_order' => 25,
                'body' => $bodies['chapter-discussion'],
            ],
            [
                'slug' => 'reporting-content',
                'title' => 'Reporting & Safety',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'How to flag problems — and what happens next.',
                'menu_order' => 30,
                'feature_url' => $settings . '#safety',
                'feature_label' => 'Data & safety',
                'body' => $bodies['reporting-content'],
            ],
        ];

        if (function_exists('hw_guidebook_seed_discovery_articles')) {
            $articles = array_merge(
                $articles,
                hw_guidebook_seed_discovery_articles($topic, $section, $collections, $explore)
            );
        }
        return $articles;
    }
}

if (!function_exists('hw_guidebook_migrate_v14')) {
    /**
     * Update only exact, unedited v13 seed definitions. False requests a retry
     * after a WordPress write error; missing and edited articles are skipped.
     */
    /** @param array<string, list<string>>|null $reviewed_baselines */
    function hw_guidebook_migrate_v14(?array $reviewed_baselines = null): bool {
        // SHA-256 of the complete v13 definitions, with the site root replaced
        // by https://hw-seed.invalid/. The second hash is the local v13 variant.
        $baselines = [
            'lexicon-how-to-read-scores' => ['e2aa86facab3f85aede3fdc2a9cdd307d561f3f7e5cc6111a2d5a64a059611a2', 'da2059cfa906c6829e563de886b9c8684359321cbabb7f72db8424a6908d1faf'],
            'how-discovery-decides' => ['4f7952bb027b8c6ce54a7bf63dde2d665fef2fd5911ba4a2343d5ca1560eb5b6', 'c473f73d55d378bf798a1dd6fb33cc263281924ebb9ab8cb52d76550eb55a6e2'],
            'what-is-momentum' => ['5b0de0c593a854157df83ba6b6bba33d198c978b43beda06800de1e62c46fef0', '73489b343a9dfa5ae9a7546ee209c8671d93998ebed7676090739a042d7ce696'],
            'hidden-gem-bingeable-acclaim' => ['1fe383bbf674bded261f17240c53215da74096c42ba81374dfa9092d4849a360', '0579730fb773099c06a69982ea5d63fbcab1a87705e199b7824ebf3274a34290'],
            'popular-vs-rising' => ['6a760bf826354e107f2b70e41e880f8ebeff6ec59f74fa7e069279ec8c74ca40', 'b595aadee82c1bc0b136170d4f1eb3bb56adc6ada3c8ffcb57840e170b2e22c7'],
            'confidence-and-snapshots' => ['2190e7a1d7a942b25b40e98123c8b9c10841f3c091073d2681dcbb6673b8cb3d', '79d255b3b1d11f1a25ad60405a9dec808097e127cdfda392befed885c7518928'],
            'using-explore' => ['797fe06ef1540b718b6eba1605cf0bebd270343ddd19a2ffdf278cf4221375f7'],
            'using-rankings' => ['04218a39dc30e7996109cb3cfbb9ff9dc922eb999002ce9f50b7203d088e60cf'],
            'momentum' => ['06da3e93c02758bc9b20e9ae5ccb36468fbb14fea5262bdaef00800bacc4dae3', '537ab0ec55dce2c04b53157fe9b6c8129f3be4e820a925e69fbba558925ff30b'],
            'popular' => ['f86c85204c42500cbada2a5a597b8e66d166e3c635a1bef7157d6a29c26b66c8', '8fb9338a4b2089d1046f0991601e6d2db396d5d18d6dab3ee374cca197cffcfd'],
            'hidden-gem' => ['e996535fc155e1a24909a2dfd14ed0d7fa128a8498c06cbd6c8eda31f2ee8f70', '9aaf3dd0d1e15e277b0709e5bffd7014ebc1f4e4151104bcfacd0d92f791ab57'],
            'confidence' => ['a7fab947b79dafd5aa41376867b008e1eb14888b02aa7391d6bdb5348721a7f8', 'b836dec1d1ab0d81dfafa1b5b459c5e635e0d9550a60d5ec5bf523925dbfbaca'],
            'discovery-and-shelves' => ['c9a4ebbcb072799797f4ee9a9a116a7b3c3fd1c70605f0ea823d755a58226685', '16eb09f7eb0aa84222e95b306520d9de2b88c6441e57dc91c5d423e21981dccc'],
            'creating-a-story' => ['87ba65d07ad7e626faaf93b97c549630cf6384185ed72553b6a55ffbeeda6f34'],
            'importing-a-story' => ['bcf93375fdec50a8cea12cd99ae9e51b9755960dae0f70d687df9f847b1c8cd1'],
            'creating-and-scheduling-chapters' => ['d10c6bd033bd1f6108663edbdae4a0cdc0fcc2da07b7e9cdcfc101ec7dc6ef64'],
            'managing-a-story' => ['ba3f86c53ee1876ecf01fd3b9305a4c4d6e7d9bd5780dffa1d07674aa4310cf2'],
            'author-dashboard' => ['cb05742cca8d0ebc13091a40ff66bd4a410472a892abcd9cdd01e9821eeab171'],
            'understanding-analytics' => ['2282bf967010f803d3d594773e31a22c3c61ec6c90487542368c523be2ef3da5'],
        ];
        if ($reviewed_baselines !== null) {
            $baselines = $reviewed_baselines;
        }
        if (!taxonomy_exists(HW_GUIDE_SECTION_TAX) || !taxonomy_exists(HW_GUIDE_TAG_TAX) || !post_type_exists(HW_GUIDE_CPT)) {
            return false;
        }
        $root = home_url('/');
        $marker = 'https://hw-seed.invalid/';
        if (!$root || $root === $marker) {
            return false;
        }
        $ok = true;
        foreach (hw_guidebook_seed_defs() as $def) {
            $slug = (string) $def['slug'];
            if (!isset($baselines[$slug])) {
                continue;
            }
            $post = get_page_by_path($slug, OBJECT, HW_GUIDE_CPT);
            if (!$post instanceof WP_Post || $post->post_status !== 'publish' || $post->post_name !== $slug || (int) $post->post_parent !== 0 || $post->post_password !== '') {
                continue;
            }
            $sections = wp_get_object_terms($post->ID, HW_GUIDE_SECTION_TAX, ['fields' => 'slugs']);
            $tags = wp_get_object_terms($post->ID, HW_GUIDE_TAG_TAX, ['fields' => 'ids']);
            if (is_wp_error($sections) || is_wp_error($tags)) {
                $ok = false;
                continue;
            }
            if (count($sections) !== 1 || $tags) {
                continue;
            }
            $meta = get_post_meta($post->ID);
            $allowed = ['_edit_lock', '_edit_last', 'hw_guide_audience', 'hw_guide_subtitle', 'hw_guide_feature_url', 'hw_guide_feature_label'];
            if (array_diff(array_keys($meta), $allowed)
                || !isset($meta['hw_guide_audience'], $meta['hw_guide_subtitle'])
                || count($meta['hw_guide_audience']) !== 1 || count($meta['hw_guide_subtitle']) !== 1
                || (isset($meta['hw_guide_feature_url']) && count($meta['hw_guide_feature_url']) !== 1)
                || (isset($meta['hw_guide_feature_label']) && count($meta['hw_guide_feature_label']) !== 1)) {
                continue;
            }
            $stored = [
                'slug' => $post->post_name,
                'title' => $post->post_title,
                'section' => $sections[0],
                'audience' => $meta['hw_guide_audience'][0],
                'subtitle' => $meta['hw_guide_subtitle'][0],
                'menu_order' => (int) $post->menu_order,
            ];
            // The seeded excerpt and subtitle are identical; compare both.
            if ($post->post_excerpt !== $stored['subtitle']) {
                continue;
            }
            if (isset($meta['hw_guide_feature_url'])) {
                $stored['feature_url'] = $meta['hw_guide_feature_url'][0];
            }
            if (isset($meta['hw_guide_feature_label'])) {
                $stored['feature_label'] = $meta['hw_guide_feature_label'][0];
            }
            $stored['body'] = $post->post_content;
            $json = json_encode($stored, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false || strpos($json, $marker) !== false) {
                continue;
            }
            $fingerprint = hash('sha256', str_replace($root, $marker, $json));
            if (!in_array($fingerprint, $baselines[$slug], true)) {
                continue;
            }
            $subtitle = sanitize_text_field((string) ($def['subtitle'] ?? ''));
            if ($post->post_content === (string) $def['body'] && $post->post_excerpt === $subtitle) {
                continue;
            }
            $result = wp_update_post(wp_slash([
                'ID' => $post->ID,
                'post_content' => (string) $def['body'],
                'post_excerpt' => (string) ($def['subtitle'] ?? ''),
            ]), true);
            if (is_wp_error($result) || !$result) {
                $ok = false;
                continue;
            }
            if ($stored['subtitle'] !== $subtitle) {
                update_post_meta($post->ID, 'hw_guide_subtitle', wp_slash($subtitle));
                if (get_post_meta($post->ID, 'hw_guide_subtitle', true) !== $subtitle) {
                    $ok = false;
                }
            }
        }
        return $ok;
    }
}

if (!function_exists('hw_guidebook_migrate_reviewed_copy')) {
    /** Explicit repair of unchanged shipped copy; never a force refresh or an admin hook. */
    function hw_guidebook_migrate_reviewed_copy(): bool {
        return hw_guidebook_migrate_v14([
            'using-explore' => ['60a1bdd6fc183893b8c472161782acd8a187215532b35dc201b45a6a5858cbdb'],
            'using-collections' => ['d6f21e4a064cc6c1b02c4e30281f3accb156e60201747137bc68a1469d7e6cb1'],
            'continue-reading-and-library' => ['01bf1ed12ce860ce414f952765344425ffbff2f595eff4d0c7f2fcd01d79bda6'],
            'creating-a-story' => ['13585b751f20c0a08b0802c44b122b9c402b42b6057fb3d0e08c4a782431a615'],
            'creating-and-scheduling-chapters' => ['ec33537b29670892b6343f51442d3d86aeb143835fb2f1dbf72d47dc1af946dc'],
            'managing-a-story' => ['8f3727ad7a9a36ea363ae40f376611ab80bfe1b9aba12cf6ece750bfdecc4b82'],
            'author-dashboard' => ['7b29668fd564f6684ae6642d14017d02dd819b2b50f34bb5518f520e21afdd7d'],
        ]);
    }
}

if (!function_exists('hw_guidebook_seed_core_articles')) {
    /**
     * @param bool $force_update Refresh body/meta for existing slugs.
     * @return int Number of posts created or updated.
     */
    function hw_guidebook_seed_core_articles($force_update = false) {
        if (!taxonomy_exists(HW_GUIDE_SECTION_TAX) || !post_type_exists(HW_GUIDE_CPT)) {
            return 0;
        }
        hw_guidebook_ensure_sections();
        $count = 0;
        foreach (hw_guidebook_seed_defs() as $def) {
            $slug = sanitize_title((string) $def['slug']);
            $existing = get_page_by_path($slug, OBJECT, HW_GUIDE_CPT);
            $payload = [
                'post_type' => HW_GUIDE_CPT,
                'post_status' => 'publish',
                'post_title' => (string) $def['title'],
                'post_name' => $slug,
                'post_content' => (string) $def['body'],
                'post_excerpt' => (string) ($def['subtitle'] ?? ''),
                'menu_order' => (int) ($def['menu_order'] ?? 0),
            ];

            if ($existing instanceof WP_Post) {
                if (!$force_update) {
                    continue;
                }
                $payload['ID'] = (int) $existing->ID;
                $id = wp_update_post($payload, true);
            } else {
                $id = wp_insert_post($payload, true);
            }

            if (is_wp_error($id) || !$id) {
                continue;
            }
            wp_set_object_terms((int) $id, [(string) $def['section']], HW_GUIDE_SECTION_TAX, false);
            update_post_meta((int) $id, 'hw_guide_audience', sanitize_key((string) ($def['audience'] ?? 'everyone')));
            update_post_meta((int) $id, 'hw_guide_subtitle', sanitize_text_field((string) ($def['subtitle'] ?? '')));
            if (!empty($def['feature_url'])) {
                update_post_meta((int) $id, 'hw_guide_feature_url', esc_url_raw((string) $def['feature_url']));
            } else {
                delete_post_meta((int) $id, 'hw_guide_feature_url');
            }
            if (!empty($def['feature_label'])) {
                update_post_meta((int) $id, 'hw_guide_feature_label', sanitize_text_field((string) ($def['feature_label'])));
            } else {
                delete_post_meta((int) $id, 'hw_guide_feature_label');
            }
            $count++;
        }
        return $count;
    }
}
