<?php
/**
 * Seed / refresh Guidebook articles (shipped features + Lexicon).
 * Pass $force_update=true to rewrite body/meta for existing slugs.
 *
 * Voice rules: plain English, one idea per page, no jargon, no “obvious”
 * engineering asides. Prefer “you can…” over formula dumps.
 */
if (!defined('ABSPATH')) {
    exit;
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
        $studio = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('studio', '/studio/') : home_url('/studio/');
        $profile = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('profile', '/profile/') : home_url('/profile/');
        $rankings = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('collections', '/collections/') : home_url('/collections/');
        $settings = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('settings', '/settings/') : home_url('/settings/');
        $notif = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('notifications', '/notifications/') : home_url('/notifications/');
        $messages = function_exists('hw_messages_url') ? hw_messages_url() : home_url('/messages/');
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

        return [

            /* ========== LEXICON — orientation ========== */
            [
                'slug' => 'lexicon-how-to-read-scores',
                'title' => 'How Scores Work (Simple Version)',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'What those 0–100 numbers are trying to tell you.',
                'menu_order' => 5,
                'body' => '<p>HearthWrite uses a handful of scores so shelves can answer different questions — “hot this week,” “quietly excellent,” “easy to binge,” and so on.</p>
<p>Each score is a number from 0 to 100 on a story. New stories often look quiet on purpose. A tiny audience can make any number look dramatic, so early scores stay muted until more people actually read.</p>
<p>Open any term below when a shelf or button name feels unfamiliar. You do not need the formulas to enjoy the site.</p>
<ul>
<li><a href="' . $topic('what-is-momentum') . '">Momentum</a> — heat right now</li>
<li><a href="' . $topic('popular') . '">Popular</a> — broad reach + solid ratings</li>
<li><a href="' . $topic('hidden-gem') . '">Hidden Gem</a> — loved without being huge yet</li>
<li><a href="' . $topic('bingeable') . '">Bingeable</a> — people keep reading once they start</li>
<li><a href="' . $topic('critically-acclaimed') . '">Critically Acclaimed</a> — strong ratings and “I’d recommend this”</li>
<li><a href="' . $topic('consistency') . '">Consistency</a> — steady chapter updates</li>
</ul>
<p>Authors also see <a href="' . $topic('fan-score') . '">Fan Score</a> in Studio (how devoted the audience is). Community names show a separate <a href="' . $topic('dedication') . '">Dedication</a> badge for that reader on that story.</p>',
            ],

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
                'body' => '<p><strong>Momentum</strong> is “is anyone reading this <em>lately</em>?” Think of it as this week’s buzz — opens, new readers, finishes, follows, and reviews from roughly the last seven days.</p>
<p>A story can have huge lifetime totals and still show low Momentum after a quiet week. That is expected.</p>
<p>Brand-new stories often look soft here. The site waits for real recent readers before letting the number climb, so one lucky day does not look like a permanent trend.</p>
<p><strong>Authors:</strong> if Momentum is low after you publish, check whether chapters are actually being opened, then keep a steady schedule. A viral day matters less than readers coming back.</p>',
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
                'body' => '<p><strong>Critically Acclaimed</strong> highlights stories people rate well and would recommend to a friend.</p>
<p>A handful of glowing early reviews will not instantly crown a story. The site waits until there is enough feedback so one excited group cannot rewrite the shelf overnight.</p>
<p>Look for it on Collections and ranking boards that care about praise — not on “most opens this week.”</p>',
            ],
            [
                'slug' => 'what-is-a-fan',
                'title' => 'What Is a Fan?',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Someone who stuck around — not everyone who opened chapter one.',
                'menu_order' => 20,
                'body' => '<p>On HearthWrite, a <strong>fan</strong> is a reader who showed real interest — usually by following the story or putting it on a list — not someone who only peeked at the first chapter.</p>
<p>That matters because authors and shelves care about commitment, not raw page hits.</p>
<ul>
<li><strong>Reader</strong> — opened chapters.</li>
<li><strong>Fan</strong> — followed or listed the story (committed).</li>
<li><strong>Strong fan</strong> — crossed a higher “this person really cares” bar. Authors see how many of those they have in Studio.</li>
</ul>
<p>Your Library status (Currently Reading, Want to Read, Finished…) is for <em>you</em>. Following is the public “keep me updated” signal.</p>',
            ],
            [
                'slug' => 'follow',
                'title' => 'Follow',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => '“Keep me with this serial.”',
                'menu_order' => 81,
                'body' => '<p><strong>Follow</strong> means you want updates and you are investing in the story. Followed stories can notify you when new chapters land (if you leave that preference on).</p>
<p>Follow counts also help the site understand which stories have a real audience — not just casual browsers.</p>
<p>Following is not the same as Favorite, and it is not the same as setting a Library status.</p>',
            ],
            [
                'slug' => 'favorite',
                'title' => 'Favorite',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'A personal “I love this” bookmark.',
                'menu_order' => 82,
                'body' => '<p><strong>Favorite</strong> is your heart-mark for a story you especially care about. It is separate from Follow.</p>
<p>Use Follow when you want to keep up with new chapters. Use Favorite when you want a quick personal shortlist of favorites.</p>',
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
                'body' => '<p>Library statuses organize <em>your</em> reading life: currently reading, want to read, finished, and similar labels.</p>
<p>They help you find things again. They are not the same as Follow (public commitment) or Favorite (personal heart).</p>',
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
                'body' => '<p><strong>Continue Reading</strong> remembers the chapter you were on and offers a one-tap return.</p>
<p>It is personal progress — not a ranking score and not a public badge.</p>',
            ],
            [
                'slug' => 'chapter-likes',
                'title' => 'Chapter Likes',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'A quick “this chapter landed” while you read.',
                'menu_order' => 85,
                'body' => '<p>Inside the chapter reader you can like a chapter. Story pages may show heart counts on the chapter list.</p>
<p>Likes are about that chapter. They are not the same as following the whole story, and they are not one of the big shelf scores like Momentum or Popular.</p>',
            ],
            [
                'slug' => 'unique-readers',
                'title' => 'Unique Readers',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'How many distinct people engaged — not how many times a page loaded.',
                'menu_order' => 70,
                'body' => '<p><strong>Unique readers</strong> counts distinct people who engaged with the story.</p>
<p>One person refreshing chapter one ten times still counts as one unique reader. Authors use this to tell “real audience size” apart from raw clicks.</p>',
            ],
            [
                'slug' => 'views-and-opens',
                'title' => 'Views & Opens',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'How often chapters were opened.',
                'menu_order' => 71,
                'body' => '<p><strong>Views</strong> (or opens) count chapter open events. The same reader can open many times.</p>
<p>High views with low unique readers usually means a small group rereading or refreshing — useful context, not the same as a huge audience.</p>',
            ],
            [
                'slug' => 'bounce-rate',
                'title' => 'Bounce Rate',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'People who leave after barely starting.',
                'menu_order' => 72,
                'body' => '<p><strong>Bounce</strong> means a reader left after only shallow contact — they did not settle in.</p>
<p>High bounce with weak early retention often points at the opening chapters: hook, clarity, or first-impression friction — not at shelf ranking.</p>',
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
                'body' => '<p><strong>Community Trust</strong> is your standing from participating in communities — thoughtful posts, helpful votes, good citizenship.</p>
<p>It can influence how much weight the site gives your reviews over time. It is <em>not</em> your Wanderer level, not Dedication on a story, and not Fan Score in Studio.</p>',
            ],
            [
                'slug' => 'fan-score-vs-fandom',
                'title' => 'Fan Score vs Dedication',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Two different ideas that people mix up.',
                'menu_order' => 30,
                'body' => '<p>Easy split:</p>
<ul>
<li><strong><a href="' . $topic('fan-score') . '">Fan Score</a></strong> — for authors, in Studio. “How devoted is this story’s audience overall?”</li>
<li><strong><a href="' . $topic('dedication') . '">Dedication</a></strong> — beside someone’s name in a story’s community. “How devoted is <em>this reader</em> to <em>this</em> story?”</li>
</ul>
<p>They never share a label on purpose. If you only remember one thing: Fan Score is the story; Dedication is the person.</p>',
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
                'body' => '<p>Authors: Fan Score is built from a few pieces. The two you will hear most are:</p>
<ul>
<li><strong><a href="' . $topic('fan-loyalty') . '">Fan Loyalty</a></strong> — do readers stay and finish?</li>
<li><strong><a href="' . $topic('fan-strength') . '">Fan Strength</a></strong> — when people show up, how hard do they commit?</li>
</ul>
<p>Each has its own page. Open those when a Studio chart mentions them.</p>',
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
                'body' => '<p>Three shelves people mix up:</p>
<ul>
<li><strong><a href="' . $topic('hidden-gem') . '">Hidden Gem</a></strong> — excellent with a smaller crowd.</li>
<li><strong><a href="' . $topic('bingeable') . '">Bingeable</a></strong> — once people start, they keep going.</li>
<li><strong><a href="' . $topic('critically-acclaimed') . '">Critically Acclaimed</a></strong> — strong ratings and recommendations.</li>
</ul>
<p>None of these simply mean “most clicks.” Popular is the “lots of people know this” cousin; Momentum is “hot this week.”</p>',
            ],
            [
                'slug' => 'popular-vs-rising',
                'title' => 'Popular vs Consistency',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Fame versus a steady publishing rhythm.',
                'menu_order' => 55,
                'body' => '<p><strong><a href="' . $topic('popular') . '">Popular</a></strong> is about reach and solid ratings across the catalog — the “lots of people know this, and it holds up” shelf.</p>
<p><strong><a href="' . $topic('consistency') . '">Consistency</a></strong> is about showing up on a reliable chapter schedule.</p>
<p>A story can be Consistent without being Popular yet, and Popular without updating every week. They answer different questions.</p>',
            ],
            [
                'slug' => 'confidence-and-snapshots',
                'title' => 'Why Scores Change Slowly',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Quiet early numbers, and shelves that rebuild on a schedule.',
                'menu_order' => 60,
                'body' => '<p>Two calming facts:</p>
<ul>
<li><strong><a href="' . $topic('confidence') . '">Confidence</a></strong> — small audiences keep scores muted so noise does not look like destiny.</li>
<li><strong><a href="' . $topic('snapshots') . '">Snapshots</a></strong> — homepage and Collections shelves refresh on a schedule, so a shelf can look unchanged for a little while even after you publish.</li>
</ul>
<p>If something looks “stuck,” wait for the next refresh before assuming anything is broken.</p>',
            ],
            [
                'slug' => 'retention-bounce-uniques',
                'title' => 'Audience Size Words',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'Uniques, views, bounce — quick pointers.',
                'menu_order' => 73,
                'body' => '<p>Authors often see these side by side:</p>
<ul>
<li><a href="' . $topic('unique-readers') . '">Unique readers</a></li>
<li><a href="' . $topic('views-and-opens') . '">Views &amp; opens</a></li>
<li><a href="' . $topic('bounce-rate') . '">Bounce rate</a></li>
<li><a href="' . $topic('retention') . '">Retention</a> and <a href="' . $topic('drop-off') . '">Drop-off</a></li>
</ul>
<p>Each page is short on purpose.</p>',
            ],
            [
                'slug' => 'follow-favorite-library-status',
                'title' => 'Follow, Favorite & Library',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Three buttons, three jobs.',
                'menu_order' => 80,
                'body' => '<p>Quick map:</p>
<ul>
<li><a href="' . $topic('follow') . '">Follow</a> — keep me with this serial.</li>
<li><a href="' . $topic('favorite') . '">Favorite</a> — personal heart bookmark.</li>
<li><a href="' . $topic('library-status') . '">Library status</a> — organize your shelf.</li>
<li><a href="' . $topic('continue-reading') . '">Continue Reading</a> — resume progress.</li>
</ul>
<p>Mixing these up is the most common reader confusion — and it is normal. Use whichever matches what you meant.</p>',
            ],
            [
                'slug' => 'wanderer-and-emberwright',
                'title' => 'Wanderer & Emberwright',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Two progress tracks on your profile: reading and writing.',
                'menu_order' => 90,
                'feature_url' => $profile,
                'feature_label' => 'Open Profile',
                'body' => '<p>Your profile has two paths that never share points:</p>
<ul>
<li><strong>Wanderer</strong> — grows as you read, shelf, rate, join communities, and keep reading streaks. Tiers climb from Kindling toward Chronicle Keeper.</li>
<li><strong>Emberwright</strong> — grows as you publish and gather an audience. Empty until you light a story; then it climbs the author ladder.</li>
</ul>
<p>Badges level up in families (bronze through ember metals). Community Trust is still separate — that is community citizenship, not your RPG level.</p>',
            ],
            [
                'slug' => 'tiered-badges',
                'title' => 'Badges',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Achievements that rank up as you keep going.',
                'menu_order' => 95,
                'feature_url' => $profile,
                'feature_label' => 'Open Profile',
                'body' => '<p>Badges come in families. Hit a higher goal and the same badge climbs to a brighter metal — it is not a one-and-done sticker.</p>
<p>You can pin a few favorites on your profile showcase.</p>
<p>Story hero badges (like Hidden Gem on a story page) celebrate the <em>story</em>. Your personal badge wall celebrates <em>you</em>. Different shelves.</p>',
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
                'body' => '<p>HearthWrite is for web serials — stories that grow one chapter at a time.</p>
<p>Readers follow along, rate what they love, talk in communities, and find new books on shelves that answer different moods (trending, hidden gems, binge-friendly, and more).</p>
<p>Authors publish from Writing Studio, see how readers stick around, and grow an audience without needing a separate “blog theme.”</p>
<p>New here? Start with <a href="' . $topic('getting-started') . '">Getting Started</a>. Curious about a word on a shelf? Open <a href="' . $section('the-lexicon') . '">The Lexicon</a>.</p>',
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
                'body' => '<p><strong>If you came to read:</strong> open Explore or Collections, pick a story that fits your mood, and sign in so progress and follows stick to you. Your Library keeps Continue Reading and shelf labels in one place.</p>
<p><strong>If you came to write:</strong> open Writing Studio → Create Story (or import). Publish a chapter when you are ready. Early numbers in Studio often look quiet — that is normal until real readers arrive.</p>
<p>When Studio shows N/A, it means “not enough data yet,” not “your story is broken.”</p>',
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
                'body' => '<p>Everything about your account lives under Settings:</p>
<ul>
<li><strong>Appearance</strong> — how the site looks while you are signed in.</li>
<li><strong>Account</strong> — password and email. Confirm your email if you want to import stories or post peer jobs.</li>
<li><strong>Privacy</strong> — who can see your profile, and whether Explore hides mature or adult titles for you.</li>
<li><strong>Notifications</strong> — what reaches your inbox and email.</li>
<li><strong>Data &amp; safety</strong> — download a copy of your data, pause for a while, or schedule leaving.</li>
</ul>
<p>Public profile cosmetics (banner, theme accents) live on your Profile under Customize Hearth. Studio → Settings simply links you here.</p>',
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
                'body' => '<p><strong>Pause</strong> if you need quiet. Your stories stay online, but discovery promotion and digests calm down until you come back.</p>
<p><strong>Delete</strong> waits about two weeks so you can change your mind. Before it runs, choose what happens to your writing:</p>
<ul>
<li><strong>Keep stories up (recommended)</strong> — readers keep their bookmarks; the byline becomes “Former author.”</li>
<li><strong>Unpublish everything</strong> — stories leave public view before the account goes.</li>
</ul>
<p>You can cancel deletion any time during the waiting period.</p>',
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
                'body' => '<p>Choose who can open your public profile: everyone, signed-in members only, or just you. Stories you publish still have their own links.</p>
<p>You can hide reading activity so visitors do not see your continue-reading cues.</p>
<p>Mature and Explicit filters change what Explore suggests for you. Opening a link someone sent you still works — these settings are about browsing comfort, not erasing the web.</p>',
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
                'body' => '<p>Turn categories on or off: new chapters, community replies, reports, Weekly Prompts, badges, Job Board, and a couple of email options.</p>
<p>Change them in Settings or from the Notifications page — they stay in sync. The inbox is where alerts land; Settings is where you decide what is allowed through.</p>',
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
                'body' => '<p>Your profile is your public hearth: bio, showcase badges, Wanderer and Emberwright seals, and (if you write) the stories you have published.</p>
<p>Customize Hearth lets you tweak banner, accents, and frame. Site-wide color packs live in Settings → Appearance.</p>
<p>Privacy settings can limit who sees the profile shell. Your stories keep their own pages either way.</p>',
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
                'body' => '<p>The Notifications page is your feed of what happened while you were away — new chapters from followed stories, community replies, arena and badge moments, Job Board updates.</p>
<p>Filter by type, mark everything read when you are caught up, and adjust preferences if it feels noisy.</p>',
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
                'body' => '<p><strong>Follow member</strong> is one-way — you stay updated on someone without needing their approval. It is separate from following a <em>story</em>.</p>
<p><strong>Friends</strong> are mutual. Send a request from their profile; they accept or decline. Friends can message each other when your DM settings allow it.</p>
<p>See incoming requests on your profile People tab or in Messages.</p>',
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
                'body' => '<p>Messages are private threads between you and one other member. Open <strong>Messages</strong> from the Social menu or the chat icon in the header.</p>
<p>Start a chat from someone’s profile with the Message button when their settings allow it.</p>
<p>New message alerts also appear in Notifications — tap through to the thread.</p>',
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
                'body' => '<p>In Settings → Privacy, choose:</p>
<ul>
<li><strong>Everyone signed in</strong> — any member can message you unless you block them</li>
<li><strong>Friends only</strong> — mutual friends can start new threads (default)</li>
<li><strong>Nobody</strong> — no new conversations; existing threads stay readable</li>
</ul>
<p>Blocking always overrides these rules.</p>',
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
                'body' => '<p>Block from someone’s profile. Blocked members cannot message you, send friend requests, or post on your guestbook.</p>
<p>Manage your blocked list in Settings → Privacy. Unblock anytime.</p>',
            ],

            /* ========== LIBRARY ========== */
            [
                'slug' => 'finding-stories',
                'title' => 'Finding Stories',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'Explore to filter. Collections to browse moods.',
                'menu_order' => 10,
                'feature_url' => $explore,
                'feature_label' => 'Open Explore',
                'body' => '<p><strong>Explore</strong> is the toolbox: genre, tags, length, status, and sorts like Momentum or Hidden Gem. Use it when you know what you want.</p>
<p><strong>Collections</strong> is the curated room — shelves like Trending, Hidden Gems, or Critically Acclaimed already arranged for you. Leaderboard-style shelves live there too.</p>
<p>Header search is for quick title or author hits.</p>
<p>If a sort name is unfamiliar, tap it in <a href="' . $section('the-lexicon') . '">The Lexicon</a>.</p>',
            ],
            [
                'slug' => 'using-explore',
                'title' => 'Using Explore',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'Filters and sorts, without the mystery.',
                'menu_order' => 12,
                'feature_url' => $explore,
                'feature_label' => 'Open Explore',
                'body' => '<p>Start with a genre or tag if you have a craving. Add length or status if you want something short, ongoing, or complete.</p>
<p>Then pick a sort that matches your mood:</p>
<ul>
<li>Want something lively right now → Momentum</li>
<li>Want a steady updater → Consistency</li>
<li>Want a quiet standout → Hidden Gem</li>
<li>Want something easy to sink into → Bingeable</li>
</ul>
<p>Your mature/adult filters in Settings change what appears for you here.</p>',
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
                'body' => '<p>Collections gathers stories into themed shelves — trending heat, hidden gems, binge-friendly reads, critical favorites, steady updaters, and more.</p>
<p>Shelves refresh on a schedule, so they can lag a little behind a brand-new chapter. That keeps browsing fast.</p>
<p>Leaderboard-style shelves (popular, momentum, and the rest) live here too — there is no separate Rankings page.</p>',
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
                'body' => '<p>Ranked shelves on Collections answer one question at a time — Momentum, Popular, Hidden Gem, Consistency, and the rest.</p>
<p>They use the same snapshot scores as Explore sorts. Browse moods on Collections; filter precisely on Explore.</p>',
            ],
            [
                'slug' => 'reading-a-story',
                'title' => 'Reading a Story',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'From the story page into the chapter reader.',
                'menu_order' => 20,
                'body' => '<p>A story page shows the cover, synopsis, ratings, chapter list, reviews, and community tabs.</p>
<p>Open a chapter to enter the reader — that is where you like chapters, leave discussion, and adjust reading comfort (font size, theme, and so on).</p>
<p>When you rate a story you can score overall quality plus categories like characters, world, writing, and pacing. Early reviews matter, but the site does not let a tiny sample pretend to be final judgment.</p>',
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
                'body' => '<p>Library is your personal shelf. Continue Reading brings you back mid-story. Statuses and custom lists keep want-to-reads and finished books tidy.</p>
<p>Follow and Favorite still live on the story — Library is where you organize the journey for yourself.</p>',
            ],
            [
                'slug' => 'ratings-and-reviews',
                'title' => 'Ratings & Reviews',
                'section' => 'the-library',
                'audience' => 'everyone',
                'subtitle' => 'Stars, written thoughts, and “would you recommend this?”',
                'menu_order' => 40,
                'body' => '<p>Leave stars (overall and by category) and, if you want, a written review. Mark whether you would recommend the story — that feeds Critically Acclaimed shelves.</p>
<p>Other readers can mark reviews helpful. Over time, trusted community voices can carry a bit more weight.</p>
<p>Authors see the roll-up in Studio under Reception — counts, averages, and how recommendations are trending.</p>',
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
                'body' => '<p>The public Guidebook explains the whole site. The <strong>Author’s Almanac</strong> sits inside Writing Studio and keeps author-focused definitions close while you work.</p>
<p>Two shelves inside it:</p>
<ul>
<li><strong>Analytics Pulse</strong> — what Fan Score, Momentum, Retention, and friends mean.</li>
<li><strong>Studio Desk</strong> — create, import, schedule, and manage.</li>
</ul>
<p>On Analytics charts, dotted terms open the matching Almanac page. Reader how-tos stay in the main Guidebook on purpose.</p>',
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
                'body' => '<p><strong>Fan Score</strong> asks: how devoted is this story’s audience? It is a 0–100 number in Writing Studio — not star ratings, and not the Dedication badge next to a commenter’s name.</p>
<p>It blends loyalty (do they stay?), strength (how hard do they commit?), community energy, and how many of your readers clear a “strong fan” bar.</p>
<p>Bands like Emerging or Devoted are friendly labels on that number. Open Reception for the live breakdown.</p>',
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
                'body' => '<p><strong>Fan Loyalty</strong> is about stickiness — completion, time spent, and whether people keep showing up after they follow.</p>
<p>It feeds Fan Score. With a tiny audience it stays soft so a couple of superfans cannot make the story look like a movement yet.</p>',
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
                'body' => '<p><strong>Fan Strength</strong> looks at intensity: follow rate, reviews, completion, ratings, time spent — relative to how big the crowd is.</p>
<p>High strength with low reach means a fierce core. Low strength with high reach means many light browsers. It is another ingredient in Fan Score.</p>',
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
                'body' => '<p><strong>Strong-fan share</strong> is simply: among people who found you, how many cleared the “strong fan” bar?</p>
<p>Until you have roughly ten unique readers, Studio may show N/A. Grow the room first — density on an empty floor is not a useful signal.</p>',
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
                'body' => '<p><strong>Dedication</strong> shows how invested a particular reader is in your particular story. You will see it next to names in the story community and chapter discussion.</p>
<p>Tiers climb from New Reader through Kindling, Ember, Hearthbound, and Chronicle.</p>
<p>Use it to recognize regulars. For the story-wide devotion number, use Fan Score in Analytics instead.</p>',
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
                'body' => '<p>In Studio, <strong>Momentum</strong> is your “are we heating up?” chip — recent opens, readers, finishes, follows, and reviews.</p>
<p>A quiet week cools it even after a big month. New stories stay muted until recent readers look real.</p>
<p>Popular is broader fame. Consistency is update rhythm. Momentum is the near-term pulse.</p>',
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
                'body' => '<p><strong>Retention</strong> asks whether people continue past the early chapters — for example, how many who start reach chapter three.</p>
<p>Soft retention with high bounce usually means the opening needs love: clarity, hook, pacing. It is not a shelf ranking problem.</p>
<p>Drop-off tells you <em>where</em> people leave mid-chapter; Retention tells you whether they stay in the serial at all.</p>',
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
                'body' => '<p><strong>Drop-off</strong> points at chapters where people exit before finishing.</p>
<p>Use it to spot length spikes, confusing turns, or openings that lose people mid-page. Pair it with Retention for the bigger “do they stay with the serial?” story.</p>',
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
                'body' => '<p><strong>Bingeable</strong> celebrates session depth — chapters per sitting, finishing the story, and early stickiness.</p>
<p>It is not fame. A beloved short serial can score well here with a modest audience. Thin data stays muted until more readers arrive.</p>
<p>Collections and Rankings surface it; Retention shows the reading behavior underneath.</p>',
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
                'body' => '<p><strong>Story Health</strong> is the Overview pulse: Momentum, Retention, Fan Score, and publishing checklist items (cover, blurb, cadence) rolled into a readable status.</p>
<p>Follow the next-action hint when Health is soft. It is guidance for you — not a public shelf score readers browse.</p>',
            ],
            [
                'slug' => 'consistency',
                'title' => 'Consistency',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Do you show up on a steady schedule?',
                'menu_order' => 40,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p><strong>Consistency</strong> rewards a reliable chapter rhythm. Readers and shelves use it when they want “authors who keep the fire lit.”</p>
<p>It is the public cadence score on Rankings, Collections, and Explore. A long silence cools it even if older chapters still earn love.</p>',
            ],
            [
                'slug' => 'popular',
                'title' => 'Popular',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Broad reach plus ratings that hold up.',
                'menu_order' => 42,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p><strong>Popular</strong> blends how many people know the story with how well it is rated.</p>
<p>It refreshes with homepage and Collections jobs, so it can lag a day behind live reading. Momentum is the “this week” cousin if you need something more immediate.</p>',
            ],
            [
                'slug' => 'hidden-gem',
                'title' => 'Hidden Gem',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Strong love without needing a mega-audience.',
                'menu_order' => 44,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p><strong>Hidden Gem</strong> lifts stories with strong ratings and early stickiness while they are still relatively undiscovered.</p>
<p>Once a title is already huge, it is less “hidden.” Small samples stay quiet until enough unique readers make the compliment trustworthy.</p>',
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
                'body' => '<p><strong>Confidence</strong> is the site’s way of saying “wait for a real sample.” Early numbers stay muted so a handful of readers cannot look like a movement.</p>
<p>If Fan Score, Momentum, or Hidden Gem feel stuck near the floor after you launch, grow unique readers first. Quiet early charts are usually confidence — not a broken dashboard.</p>',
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
                'body' => '<p><strong>Snapshots</strong> are scheduled rebuilds of homepage and Collections shelves. They keep browsing fast.</p>
<p>If a shelf looks unchanged right after you publish, give it a refresh cycle. Scores still update in the background; the pretty lists catch up on their own clock.</p>',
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
                'body' => '<p>Handy map:</p>
<ul>
<li>Trending → Momentum</li>
<li>Popular → Popular</li>
<li>Hidden Gems → Hidden Gem</li>
<li>Binge → Bingeable</li>
<li>Critically loved → Critically Acclaimed</li>
<li>Steady updaters → Consistency</li>
</ul>
<p>Explore sorts and Rankings read the same family. One language across the site.</p>',
            ],
            [
                'slug' => 'discovery-and-shelves',
                'title' => 'How Discovery Fits Together',
                'section' => 'the-almanac',
                'audience' => 'everyone',
                'subtitle' => 'Reading → scores → shelves.',
                'menu_order' => 18,
                'body' => '<p>In everyday language:</p>
<ol>
<li>People read, follow, rate, and finish chapters.</li>
<li>Those actions refresh story scores like Momentum and Hidden Gem.</li>
<li>Scheduled jobs rebuild homepage and Collections shelves from those scores.</li>
<li>Explore and Rankings read the same numbers — they do not invent a second ranking system.</li>
</ol>
<p>That is why Lexicon words matter: the UI labels are just friendly names for the same ideas.</p>',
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
                'body' => '<p>Create Story walks you through the basics: title, synopsis, genres, tags, cover, and content warnings.</p>
<p>Publishing health will nudge you if something important is missing before you push hard for discovery.</p>
<p>Do not wait for impressive scores on day one. Write the next chapter; scores follow readers, and readers follow a story worth returning to.</p>',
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
                'body' => '<p>Import helps you move a serial you already wrote elsewhere into HearthWrite.</p>
<p>URL import has dedicated adapters for Royal Road, Scribble Hub, Archive of Our Own, Wattpad, Inkitt, Tapas novels, FanFiction.net, WebNovel, SpaceBattles, and Sufficient Velocity. Patreon and locked “Read more” pages usually need export or paste — HearthWrite will say so instead of silently importing a teaser.</p>
<p>Afterward, check chapter order, titles, and draft versus published status. Confirm your email in Settings first — imports need a verified address.</p>
<p>Ownership checks exist so readers can trust that imported work belongs here. Follow the prompts if the site asks you to verify.</p>',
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
                'body' => '<p>Hearthwrite treats originality as infrastructure — not marketing copy. Readers need to trust that published work belongs to the person claiming it.</p>
<ul>
<li><strong>Certified import</strong> — Dedicated URL adapters (Royal Road, Scribble Hub, AO3, Wattpad, and more) ask you to verify ownership before discovery treats the story as settled. Patreon and locked pages need export or paste.</li>
<li><strong>Fingerprints</strong> — duplicate or stolen-work signals can pause discovery until the conflict is resolved.</li>
<li><strong>Publish gates</strong> — young accounts and unfinished trust checks may block or warn before a hard launch push.</li>
</ul>
<p>Manage’s launch checklist surfaces trust gates for each story. The public <a href="' . esc_url(home_url('/originality/')) . '">Originality &amp; Import</a> page summarizes the same rules for visitors.</p>',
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
                'body' => '<p>Chapters live under each story — open Stories, then manage chapters for that serial.</p>
<p>Draft when you are still shaping. Publish when ready. Schedule if you want a release to land later. Reorder if the sequence needs a fix.</p>
<p>Steady updates keep Momentum healthier than long silences with a giant backlog.</p>',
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
                'body' => '<p>Manage is the hub for a single story: cover and status at a glance, publishing health, and doors into Chapters, Analytics, and Community.</p>
<p>Start here when you are unsure where a tool lives — it beats hunting disconnected screens.</p>',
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
                'body' => '<p>Writing Studio is where authors work. Overview shows the pulse across your serials. Stories lists what you own. Analytics goes deep on one story. Community and Manage stay story-scoped.</p>
<p>Emberwright tiers reward healthy publishing habits. They are separate from public shelves, but they celebrate the same good instincts: cadence, readers, and conversation.</p>
<p>N/A means “not enough calibrated data yet.” Demo stories are for layout preview only.</p>',
            ],
            [
                'slug' => 'understanding-analytics',
                'title' => 'Studio Analytics',
                'section' => 'the-ledger',
                'audience' => 'author',
                'subtitle' => 'Overview, Readers, Retention, Reception.',
                'menu_order' => 20,
                'feature_url' => $analytics,
                'feature_label' => 'Open Analytics',
                'body' => '<p>Four tabs, four jobs:</p>
<ul>
<li><strong>Overview</strong> — Story Health, Momentum, Fan Score, a few key numbers, one chart, one suggested next step.</li>
<li><strong>Readers</strong> — who is here (followers, new versus returning).</li>
<li><strong>Retention</strong> — do people keep reading, and where do they leave?</li>
<li><strong>Reception</strong> — ratings, reviews, engagement, Fan Score breakdown.</li>
</ul>
<p>Hover dotted terms to open Almanac definitions. Empty cards stay hidden when there is nothing real to show.</p>',
            ],
            [
                'slug' => 'supporting-authors',
                'title' => 'Supporting Authors',
                'section' => 'the-ledger',
                'audience' => 'everyone',
                'subtitle' => 'Optional tip links — platform payments are still growing.',
                'menu_order' => 30,
                'body' => '<p>Authors may share an external tip or support link on their story. That sends you off-site to whatever tool they use.</p>
<p>Built-in paid chapters and platform checkout are still on the roadmap. Soft Embers on the Job Board are a separate fun currency for callings — not a tip jar.</p>',
            ],
            [
                'slug' => 'embers-and-hearthcoin',
                'title' => 'Embers',
                'section' => 'the-ledger',
                'audience' => 'everyone',
                'subtitle' => 'Hard currency bought for marketplace spend.',
                'menu_order' => 35,
                'feature_url' => home_url('/wallet/#buy'),
                'feature_label' => 'Open Wallet',
                'body' => '<p><strong>Embers</strong> are HearthWrite’s hard currency. You buy them with real money and spend them on tips, Jobs stakes, and marketplace placements.</p>
<p>They are separate from <strong>Wisps</strong>, the soft currency you earn by reading and showing up. Neither currency buys rankings, Trust, or organic discovery.</p>
<p>Peer Embers transfers may include a small platform fee so the recipient receives a little less than you send.</p>',
            ],
            [
                'slug' => 'wisps',
                'title' => 'Wisps',
                'section' => 'the-ledger',
                'audience' => 'everyone',
                'subtitle' => 'Soft currency you earn through reading and presence.',
                'menu_order' => 36,
                'feature_url' => home_url('/wallet/#balances'),
                'feature_label' => 'Open Wallet',
                'body' => '<p><strong>Wisps</strong> are HearthWrite’s soft currency. You earn them by reading, visiting, and engaging — up to a daily earn room shown in your Wallet.</p>
<p>Spend Wisps on overlay visibility boosts (never organic rankings) or send them to another member with no platform fee. Transfers are final, so confirm the username before you send.</p>
<ul>
<li>Open chapters and keep reading to earn</li>
<li>Check your daily earn room on Wallet → Balances</li>
<li>Use soft boosts or peer sends from Wallet → Send</li>
</ul>
<p>Want the hard currency for marketplace spend? That is <a href="' . esc_url($topic('embers-and-hearthcoin')) . '">Embers</a>.</p>',
            ],

            /* ========== COMMONS ========== */
            [
                'slug' => 'community-features',
                'title' => 'Communities',
                'section' => 'the-commons',
                'audience' => 'community',
                'subtitle' => 'Talk about a story — or hang out in genre rooms.',
                'menu_order' => 10,
                'feature_url' => $communities,
                'feature_label' => 'Open Communities',
                'body' => '<p>Every story can have a community: topics, replies, votes, and reactions. Genre rooms on the Communities hub work the same way for broader chats.</p>
<p>Next to names in a <em>story</em> community you will see <strong>Dedication</strong> — how devoted that reader is to that serial. It is a badge for the conversation, not the author’s Studio Fan Score.</p>
<p>Authors handle reports from Studio → Community. Chapter Discussion under a chapter is a lighter, chapter-local chat — related, but not the same room.</p>
<p>Want a weekly writing challenge instead? That is <a href="' . $topic('weekly-prompt') . '">Weekly Prompts</a>.</p>',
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
                'body' => '<p>Every week there is a fresh invitation on Weekly Prompts. Write a response, submit when you are ready, then spend your votes cheering other writers.</p>
<p>Published entries freeze for that week so voting stays fair. One entry per person per week. Word limits and theme notes live on the hub.</p>
<p>When the week closes, placements and badges can land on your Wanderer path. Past weeks stay in the Archive. Streaks and prompt stats show on your Profile when you have played.</p>',
            ],
            [
                'slug' => 'job-board',
                'title' => 'Job Board',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'Callings between writers and readers — with Embers on the line.',
                'menu_order' => 20,
                'feature_url' => $jobs,
                'feature_label' => 'Open Job Board',
                'body' => '<p>The Job Board (also called Callings) is where people post short favors — feedback, promo swaps, and similar help — and others claim them.</p>
<p>Official callings come from the hearth. Peer callings are posted by members: the poster stakes Embers, sets how many people can claim, and reviews the work. Claimers submit evidence; posters accept or reject. Unused stakes can auto-release if a job sits too long.</p>
<p>Standing matters. Frequent unfair rejects or over-claiming can limit how much you can post or take on. Confirm your email before posting peer jobs.</p>
<p>Open My Jobs to track what you posted and what you claimed.</p>',
            ],
            [
                'slug' => 'chapter-discussion',
                'title' => 'Chapter Discussion',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'Talk about the chapter you are in.',
                'menu_order' => 25,
                'body' => '<p>While reading, Chapter Discussion lets you react in the moment — comments tied to that chapter.</p>
<p>For longer threads about the whole serial, use the story’s Community tab. Same hearth, different rooms.</p>',
            ],
        ];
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
