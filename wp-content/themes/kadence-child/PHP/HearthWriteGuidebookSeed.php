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
        $how_rankings = home_url('/how-rankings-work/');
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

        return [

            /* ========== LEXICON — orientation ========== */
            [
                'slug' => 'lexicon-how-to-read-scores',
                'title' => 'How Scores Work (Simple Version)',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'What those 0–100 numbers are trying to tell you — and how they get there.',
                'menu_order' => 5,
                'body' => '<p>HearthWrite uses a handful of scores so shelves can answer different questions — “hot this week,” “quietly excellent,” “easy to binge,” and so on.</p>
<p>Each score is a number from 0 to 100 on a story. Behind the scenes, the site watches what readers actually do: open chapters, stick around, follow, finish, rate, and recommend. Those actions refresh the scores. Scheduled jobs then rebuild homepage and Collections shelves from the latest numbers — so a shelf can look unchanged for a little while after you publish.</p>
<p>New stories often look quiet on purpose. A tiny audience can make a ratio look dramatic, so some scores are reduced when there is little reading data. That “wait for a real sample” idea is called <a href="' . $topic('confidence') . '">Confidence</a>.</p>
<p>Open any term below when a shelf or button name feels unfamiliar. You do not need the formulas to enjoy the site — but if you want the longer walkthrough, start with <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a> and <a href="' . $topic('how-ratings-work') . '">How Ratings Work</a>.</p>
<ul>
<li><a href="' . $topic('what-is-momentum') . '">Momentum</a> — heat right now (recent week)</li>
<li><a href="' . $topic('popular') . '">Popular</a> — readership, follows, and ratings</li>
<li><a href="' . $topic('hidden-gem') . '">Hidden Gem</a> — ratings and early retention, with a smaller-reach boost</li>
<li><a href="' . $topic('bingeable') . '">Bingeable</a> — people keep reading once they start</li>
<li><a href="' . $topic('critically-acclaimed') . '">Critically Acclaimed</a> — strong ratings and “I’d recommend this”</li>
<li><a href="' . $topic('consistency') . '">Consistency</a> — steady chapter updates</li>
</ul>
<p>Authors also see <a href="' . $topic('fan-score') . '">Fan Score</a> in Studio (how devoted the audience is). Community names show a separate <a href="' . $topic('dedication') . '">Dedication</a> badge for that reader on that story. Neither of those is the same as star ratings on the story page.</p>
<p>Public boards and Explore sorts read the same score family. There is no secret second ranking system. For a short public summary, see also <a href="' . esc_url($how_rankings) . '">How Rankings Work</a>.</p>',
            ],

            /* ========== LEXICON — process deep-dives ========== */
            [
                'slug' => 'how-ratings-work',
                'title' => 'How Ratings Work',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Stars, recommendations, helpful votes — and why the public score is not a raw average.',
                'menu_order' => 8,
                'body' => '<p>When you rate a story, you are not only leaving a souvenir for the author. Your stars feed the story’s public score, Critically Acclaimed shelves, and parts of Popular and Hidden Gem.</p>
<p><strong>What you can leave</strong></p>
<ul>
<li>An <strong>overall</strong> score from 1 to 5 (required for the rating to count).</li>
<li>Optional category scores: story, characters, worldbuilding, writing, and pacing.</li>
<li>A yes/no on <strong>would you recommend this?</strong></li>
<li>An optional written review.</li>
</ul>
<p>One review per person per story. You can revise it later; the latest version replaces the old one.</p>
<p><strong>How the public score is built</strong></p>
<p>The number you see on a story is not a simple average of every overall star. The site:</p>
<ol>
<li>Ignores empty or invalid overall scores.</li>
<li>Gives each review a <em>weight</em> — readers who have actually progressed in the story, leave thoughtful reviews, and have solid Commons Trust tend to count a bit more; spammy or barely-started reviews count less.</li>
<li>Blends the weighted average toward the sitewide typical rating until enough weighted feedback arrives. Early glowing reviews alone cannot crown a brand-new title overnight.</li>
</ol>
<p>Category averages are tracked separately so Reception in Studio can show where praise or friction concentrates. Recommend yes/no rolls into a recommend percent used by Critically Acclaimed.</p>
<p><strong>Helpful votes</strong></p>
<p>Other readers can mark a review up or down. Helpfulness shapes how trustworthy a reviewer’s voice becomes over time — it does not delete stars, and it does not let anyone buy a higher score.</p>
<p>Authors see the roll-up under Studio → Analytics → Reception. For the short how-to on leaving a review, see <a href="' . $topic('ratings-and-reviews') . '">Ratings &amp; Reviews</a>.</p>',
            ],
            [
                'slug' => 'how-discovery-decides',
                'title' => 'How Discovery Decides',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'From reading habits to shelves — the path a story takes to be found.',
                'menu_order' => 9,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p>Discovery on HearthWrite is a pipeline, not a popularity contest you can tip in one afternoon.</p>
<ol>
<li><strong>People read.</strong> Opens, unique readers, finishes, follows, reviews, and recommendations accumulate on each story.</li>
<li><strong>Scores refresh.</strong> Different scores use different signals. Reading activity updates scores such as Momentum and Hidden Gem; Popular is calculated when homepage or Collections snapshots are built.</li>
<li><strong>Confidence reduces noise.</strong> Momentum is adjusted for recent unique readers; Hidden Gem and Bingeable are adjusted for lifetime unique readers. Other scores have their own rules.</li>
<li><strong>Snapshots rebuild shelves.</strong> Homepage and Collections lists refresh on a schedule. Explore filters and sorts stored scores, which may themselves be waiting for an update. Some ranked lists also consider how a score compares with other stories, so list order is not always just the displayed number.</li>
<li><strong>Eligibility gates apply.</strong> Some rails require minimum recent activity, lifetime readers, or rating counts before a title can appear — even if its score is above zero. Other shelves can use different rules.</li>
</ol>
<p>Money, Wisps, and Embers never buy organic scores. Overlay boosts (when you spend Wisps) can add optional visibility chrome; they do not rewrite Momentum or Popular.</p>
<p>Quick map of the main public scores:</p>
<ul>
<li><a href="' . $topic('what-is-momentum') . '">Momentum</a> — this week’s activity (opens, distinct readers, chapter finishes, follows, reviews).</li>
<li><a href="' . $topic('popular') . '">Popular</a> — reach, follows, and rating quality compared with the catalog.</li>
<li><a href="' . $topic('hidden-gem') . '">Hidden Gem</a> — ratings and early retention, with a boost for smaller reach.</li>
<li><a href="' . $topic('bingeable') . '">Bingeable</a> — chapters per sitting, completion, early retention.</li>
<li><a href="' . $topic('critically-acclaimed') . '">Critically Acclaimed</a> — ratings + recommend percent, with a sample-size check.</li>
<li><a href="' . $topic('consistency') . '">Consistency</a> — steady chapter publishing rhythm.</li>
</ul>
<p>For shelf-by-shelf browsing tips, see <a href="' . $topic('using-collections') . '">Using Collections</a> and <a href="' . $topic('using-explore') . '">Using Explore</a>. Authors: <a href="' . $topic('discovery-and-shelves') . '">How Discovery Fits Together</a> in the Almanac stays close while you work in Studio.</p>',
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
                'body' => '<p><strong>Momentum</strong> is “is anyone reading this <em>lately</em>?” Think of it as this week’s buzz.</p>
<p><strong>What feeds it</strong> (roughly the last seven days):</p>
<ul>
<li>Chapter opens</li>
<li>Distinct readers who opened a chapter, including returning readers</li>
<li>Chapter finishes / completions</li>
<li>New follows</li>
<li>New reviews</li>
</ul>
<p>Opens and distinct readers have the largest shares; finishes, follows, and reviews still count. Huge lifetime totals do not rescue a quiet week — Momentum cools when recent activity cools.</p>
<p>Recent-reader Confidence scales the score down when few distinct readers have opened chapters in the last seven days. It can still rise with a small audience; there is no single reader threshold before it starts. The homepage Trending rail normally has a separate minimum-activity requirement, with an exception for classics.</p>
<p><strong>Authors:</strong> if Momentum is low after you publish, check whether chapters are actually being opened. Recent activity matters more than lifetime totals. Popular is broader reach; Consistency is update rhythm; Momentum is the near-term pulse.</p>',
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
<p><strong>What feeds it</strong></p>
<ul>
<li>The story’s public rating score (the weighted stars, not a raw one-star pile-up).</li>
<li>How many ratings exist — a handful of glowing early reviews will not instantly crown a story.</li>
<li>The share of raters who marked “I’d recommend this.”</li>
</ul>
<p>Roughly half the signal is quality-with-enough-sample; the rest is recommend percent. That is why leaving a thoughtful recommend mark matters as much as the stars themselves.</p>
<p>Look for it on Collections and ranking boards that care about praise — not on “most opens this week.” For how stars become the public score, see <a href="' . $topic('how-ratings-work') . '">How Ratings Work</a>.</p>',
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
                'body' => '<p><strong>Community Trust</strong> (Commons Trust) is your standing from participating thoughtfully across the site — helpful votes on community posts and replies, Suggestions, and reviews, plus a little credit for account age and Weekly Prompt participation.</p>
<p><strong>What it does</strong></p>
<ul>
<li>It can influence how much weight your <em>story reviews</em> carry when the public rating score is calculated.</li>
<li>It shows on your profile as a trust signal — not as an RPG level.</li>
</ul>
<p><strong>What it is not</strong></p>
<ul>
<li>Not Wanderer or Emberwright XP.</li>
<li>Not Dedication on a story community name.</li>
<li>Not Fan Score in Studio.</li>
<li>Not something Embers or Wisps can buy.</li>
</ul>
<p>Self-votes do not count. Trading reciprocal “you upvote me, I upvote you” pairs are dampened. Chapter comment upvotes are conversation feedback — they do not feed Trust.</p>',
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
<li><strong><a href="' . $topic('hidden-gem') . '">Hidden Gem</a></strong> — ratings and early retention, with a smaller-reach boost.</li>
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
                'body' => '<p><strong><a href="' . $topic('popular') . '">Popular</a></strong> blends readership, follows, and ratings, compared with the catalog.</p>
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
<li><strong><a href="' . $topic('confidence') . '">Confidence</a></strong> — small audiences or quiet recent weeks reduce certain scores. Lifetime audience confidence and recent-activity confidence apply to different scores.</li>
<li><strong><a href="' . $topic('snapshots') . '">Snapshots</a></strong> — homepage and Collections shelves refresh on a schedule, so a shelf can look unchanged for a little while even after you publish.</li>
</ul>
<p>If something looks “stuck,” wait for the next refresh before assuming anything is broken. Explore lanes can feel fresher because they filter live score meta. Full pipeline: <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>.</p>',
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
<li><strong>Wanderer</strong> — grows as you read, shelf, rate, join communities, keep reading streaks, and play Weekly Prompts. Tiers climb from Kindling toward Chronicle Keeper.</li>
<li><strong>Emberwright</strong> — grows as you publish and gather an audience. Empty until you light a story; then it climbs the author ladder (Ember Spark → Rising Flame → Established Hearth → Hearthbound → Legend of the Ember).</li>
</ul>
<p><strong>How XP arrives</strong></p>
<p>Actions grant XP with daily caps (so grinding all night does not empty the ladder overnight). Many grants are one-time per chapter, review, or prompt so refreshing a page does not farm points. Daily and weekly <a href="' . $topic('daily-and-weekly-goals') . '">Progress goals</a> pay a small bonus on top of the base action — they do not replace it.</p>
<p>Official Job Board work pays <strong>Wisps</strong>, not XP. Peer jobs settle Embers between members. Community Trust stays a separate citizenship score.</p>
<p>The Paths UI unlocks after a few chapter completes, any published story, or an explicit opt-in — so new accounts are not buried in RPG chrome on day one.</p>
<p>Badges level up in families (bronze through ember metals). Story hero badges celebrate the <em>story</em>; your personal badge wall celebrates <em>you</em>.</p>',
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
<p>Families cover reading habits, publishing milestones, Weekly Prompt participation (responses, votes, streaks, placements), and more. You can pin a few favorites on your profile showcase.</p>
<p>Story hero badges (like Hidden Gem on a story page) celebrate the <em>story</em>. Your personal badge wall celebrates <em>you</em>. Different shelves.</p>',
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
                'body' => '<p>On your Profile Progress tab, <strong>Daily</strong> and <strong>Weekly</strong> goals nudge healthy habits. Completing them grants a small XP bonus (on top of the XP you already earn from the action itself).</p>
<p><strong>Typical daily goals</strong> — read a chapter, react in a community, leave a chapter comment, post in a community.</p>
<p><strong>Typical weekly goals</strong> — finish a story, publish a chapter, leave a review, submit a Weekly Prompt response, follow a story.</p>
<p>These are personal Progress goals. The <a href="' . $topic('job-board') . '">Job Board</a> is separate: official callings pay Wisps; peer callings stake Embers. Goals never buy Trust, ratings weight, or organic shelf scores.</p>',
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
<p>Readers follow along, rate what they love, talk in Communities and Social, play Weekly Prompts, and find new books on shelves that answer different moods (trending, hidden gems, binge-friendly, and more).</p>
<p>Authors publish from Writing Studio, see how readers stick around, and grow an audience without needing a separate “blog theme.”</p>
<p>Scores and shelves come from real reading habits — not from buying a place on the board. Curious how that works? Start with <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a> and <a href="' . $topic('how-ratings-work') . '">How Ratings Work</a>.</p>
<p>New here? Open <a href="' . $topic('getting-started') . '">Getting Started</a>. Curious about a word on a shelf? Open <a href="' . $section('the-lexicon') . '">The Lexicon</a>.</p>',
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
                'body' => '<p><strong>If you came to read:</strong> open Home, Explore, or Collections; pick a story that fits your mood; and sign in so progress and follows stick to you. Your Library keeps Continue Reading and shelf labels in one place. Rate thoughtfully when a story earns it — that feeds fair discovery.</p>
<p><strong>If you came to write:</strong> open Writing Studio → Create Story (or import). Publish a chapter when you are ready. Early numbers in Studio often look quiet — that is Confidence at work until real readers arrive.</p>
<p><strong>If you came to hang out:</strong> join a Community, skim Social, or try this week’s Weekly Prompt.</p>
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
                'body' => '<p>The Notifications page is your feed of what happened while you were away — new chapters from followed stories, community replies, Weekly Prompt moments, badges, Job Board updates, and friend or message alerts.</p>
<p>Filter by type, mark everything read when you are caught up, and adjust preferences if it feels noisy. Preferences in Settings stay in sync with this inbox.</p>',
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
                'subtitle' => 'Home for moods, Explore to filter, Collections for curated shelves.',
                'menu_order' => 10,
                'feature_url' => $explore,
                'feature_label' => 'Open Explore',
                'body' => '<p><strong>Home</strong> surfaces Continue Reading, trending heat, genre doorways, Weekly Prompt invitations, and other living rails — a starting hearth, not a full catalog.</p>
<p><strong>Explore</strong> is the toolbox: genre, tags, length, status, ranking lanes (Momentum, Hidden Gem, and friends), plus catalog sorts like title or word count. Use it when you know what you want.</p>
<p><strong>Collections</strong> is the curated room — shelves like Trending, Hidden Gems, Critically Acclaimed, and binge-friendly lists already arranged for you. Leaderboard-style shelves live there too.</p>
<p>Header search is for quick title or author hits. The <a href="' . $topic('social-activity') . '">Social feed</a> is for people and posts, not story discovery.</p>
<p>If a sort name is unfamiliar, open <a href="' . $section('the-lexicon') . '">The Lexicon</a> or <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>.</p>',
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
                'body' => '<p>Start with a genre or tag if you have a craving. Add length or status if you want something short, ongoing, or complete.</p>
<p><strong>Ranking lanes</strong> (under search) pick which discovery question to ask first — Trending, Consistency, Popular, Hidden Gems, Bingeable, Critically Acclaimed, and similar. Leave Sort by empty to keep the active lane’s ranking order.</p>
<p><strong>Sort by</strong> is separate: catalog sorts like title, word count, or chapter count, with an ascending/descending toggle. Lane and Sort by can combine — mood first, then tidy the list.</p>
<p>Mood cheat sheet:</p>
<ul>
<li>Want something lively right now → Trending (Momentum)</li>
<li>Want a steady updater → Consistency</li>
<li>Want a quiet standout → Hidden Gems</li>
<li>Want something easy to sink into → Bingeable</li>
<li>Want praise and recommendations → Critically Acclaimed / Acclaim</li>
<li>Want broad reach that still holds up → Popular</li>
</ul>
<p>Your mature/adult filters in Settings change what appears for you here. Scores behind the lanes are explained in <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>.</p>',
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
                'body' => '<p>Collections gathers stories into themed shelves — trending heat, hidden gems, binge-friendly reads, critical favorites, steady updaters, popular titles, and more.</p>
<p>Shelves refresh on a <a href="' . $topic('snapshots') . '">snapshot</a> schedule, so they can lag a little behind a brand-new chapter. That keeps browsing fast and fair.</p>
<p>Handy shelf → score map:</p>
<ul>
<li>Trending → <a href="' . $topic('what-is-momentum') . '">Momentum</a></li>
<li>Popular → <a href="' . $topic('popular') . '">Popular</a></li>
<li>Hidden Gems → <a href="' . $topic('hidden-gem') . '">Hidden Gem</a></li>
<li>Binge → <a href="' . $topic('bingeable') . '">Bingeable</a></li>
<li>Critically loved → <a href="' . $topic('critically-acclaimed') . '">Critically Acclaimed</a></li>
<li>Steady updaters → <a href="' . $topic('consistency') . '">Consistency</a></li>
</ul>
<p>Leaderboard-style shelves live here too — there is no separate Rankings page. Explore filters the same score family with more precision.</p>',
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
<p>Collections shelves are rebuilt on a schedule; Explore filters stored scores and can be fresher. Some ranked lists also compare scores across the catalog, so their order need not match Explore. Some scores are reduced when readership is small (<a href="' . $topic('confidence') . '">Confidence</a>); see <a href="' . $topic('snapshots') . '">Snapshots</a> for shelf refreshes.</p>
<p>Deep dive: <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>. Short public page: <a href="' . esc_url($how_rankings) . '">How Rankings Work</a>.</p>',
            ],
            [
                'slug' => 'reading-a-story',
                'title' => 'Reading a Story',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'From the story page into the chapter reader.',
                'menu_order' => 20,
                'body' => '<p>A story page shows the cover, synopsis, public rating, chapter list, reviews, Art (when the author shares it), and community tabs.</p>
<p>Open a chapter to enter the reader — that is where you like chapters, leave chapter discussion, and adjust reading comfort (font size, theme, and so on). Progress is remembered for Continue Reading when you are signed in (or via a guest key until you merge into an account).</p>
<p>When you rate a story you can score overall quality plus categories like characters, world, writing, and pacing, plus a recommend mark. Early reviews matter, but the site does not let a tiny sample pretend to be final judgment — see <a href="' . $topic('how-ratings-work') . '">How Ratings Work</a>.</p>
<p>Follow keeps you with the serial. Favorite is a personal heart. Library status organizes <em>your</em> shelf. Chapter likes celebrate a single chapter. Different buttons, different jobs.</p>',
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
                'body' => '<p>Library is your personal shelf. Continue Reading brings you back mid-story — the same habit Home surfaces on the Evening Desk / continue rail when you have open books.</p>
<p>Statuses (Currently Reading, Want to Read, Finished, and similar) and custom lists keep want-to-reads and finished books tidy. Changing a status can also nudge Wanderer Progress goals.</p>
<p>Follow and Favorite still live on the story — Library is where you organize the journey for yourself. Privacy settings can hide reading activity from visitors to your profile without removing your own Library.</p>',
            ],
            [
                'slug' => 'ratings-and-reviews',
                'title' => 'Ratings & Reviews',
                'section' => 'the-library',
                'audience' => 'everyone',
                'subtitle' => 'Stars, written thoughts, and “would you recommend this?”',
                'menu_order' => 40,
                'body' => '<p>On a story page, open the review tools to leave:</p>
<ul>
<li><strong>Overall</strong> stars (1–5) — required for your rating to count toward the public score.</li>
<li>Optional category stars — story, characters, worldbuilding, writing, pacing.</li>
<li><strong>Recommend?</strong> — yes or no; this feeds Critically Acclaimed.</li>
<li>Optional written review — other readers can mark it helpful.</li>
</ul>
<p>You get one review per story; editing replaces the previous version. Guests can rate while browsing; signing in merges that progress into your account.</p>
<p>The public score on the story is a <em>weighted, sample-aware</em> roll-up — not a raw average. Progress in the story, review quality, Commons Trust, and anti-spam checks all shape how much your review moves the needle. Full walkthrough: <a href="' . $topic('how-ratings-work') . '">How Ratings Work</a>.</p>
<p>Authors see counts, averages, recommend trends, and Fan Score context under Studio → Reception.</p>',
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
<p><strong>What blends into it</strong></p>
<ul>
<li><a href="' . $topic('fan-loyalty') . '">Fan Loyalty</a> — do readers stay and finish?</li>
<li><a href="' . $topic('fan-strength') . '">Fan Strength</a> — when people show up, how hard do they commit?</li>
<li>Community energy around the story</li>
<li><a href="' . $topic('strong-fan-share') . '">Strong-fan share</a> — what portion of readers clear a higher commitment bar</li>
</ul>
<p>Bands like Emerging or Devoted are friendly labels on that number. Small audiences keep the score soft so a couple of superfans cannot look like a movement yet. Open Reception for the live breakdown.</p>',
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
<p>It counts distinct readers who opened a chapter in the last seven days, including returning readers. A quiet week cools it even after a big month. Recent-reader Confidence reduces the score when that audience is small.</p>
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
                'body' => '<p><strong>Bingeable</strong> celebrates session depth — how many chapters people read in a sitting, whether they finish the story, and early stickiness (for example, reaching chapter three).</p>
<p><strong>What feeds it (in plain terms)</strong></p>
<ul>
<li>Average chapters per reading session (the biggest slice)</li>
<li>Story completion rate</li>
<li>Early retention past the opening chapters</li>
</ul>
<p>It is not fame. A beloved short serial can score well here with a modest audience. Thin data stays muted (Confidence) until more unique readers arrive. Collections and Explore surface it; Retention shows the reading behavior underneath.</p>',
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
<p>Follow the next-action hint when Health is soft. It is guidance for you — not a public shelf score readers browse, and not something money can buy.</p>',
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
<p>It looks at how regularly you publish and how recently you updated. A long silence cools it even if older chapters still earn love. It is the public cadence score on Collections and Explore — separate from Momentum (this week’s reading heat) and Popular (broad reach).</p>',
            ],
            [
                'slug' => 'popular',
                'title' => 'Popular',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Readership, follows, and ratings together.',
                'menu_order' => 42,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p><strong>Popular</strong> blends readership, follows, and ratings, generally comparing a story with the rest of the catalog. Reach and follows together contribute more than ratings; a high score does not guarantee strong ratings.</p>
<p><strong>What feeds it</strong></p>
<ul>
<li>Unique reader reach (biggest slice)</li>
<li>Follows</li>
<li>Rating quality — the public rating score tempered by how many ratings exist</li>
<li>A smaller contribution from the star score, scaled by the number of ratings</li>
</ul>
<p>When catalog comparisons are unavailable, a fallback calculation uses the same kinds of ingredients. The homepage Most Popular rail normally requires at least 25 unique readers and five ratings, with an exception for classics; it also requires a score above zero. Other shelves may have different rules. Popularity refreshes with homepage and Collections snapshots, so it can lag behind reading activity.</p>',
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
                'body' => '<p><strong>Hidden Gem</strong> combines ratings, early retention, and a boost for smaller readership. It is a discovery signal, not a guarantee that every listed story is highly rated or little-known.</p>
<p><strong>What feeds it</strong></p>
<ul>
<li>Public rating quality</li>
<li>Early retention, measured by readers reaching chapter three</li>
<li>A smaller-reach boost that fades as lifetime unique readers grow</li>
</ul>
<p>The smaller-reach boost reaches zero at 5,000 lifetime unique readers; it is not a cutoff for the whole score. Audience Confidence also scales the score down for small readership, so a story can have a smaller-reach boost and still be muted. A positive score alone does not promise a shelf placement.</p>',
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
                'body' => '<p><strong>Confidence</strong> reduces certain scores when there is little readership data. It scales a score gradually rather than holding it at zero until a fixed audience arrives.</p>
<p>Discovery uses two readership measures:</p>
<ul>
<li><strong>Audience confidence</strong> — lifetime unique readers compared with a site readership benchmark. It scales Hidden Gem and Bingeable.</li>
<li><strong>Recent-activity confidence</strong> — distinct chapter readers in the last seven days compared with a recent-readership benchmark. It scales Momentum, including when those readers have visited before.</li>
</ul>
<p>When a site benchmark is unavailable, the site uses a fallback based on the story’s own reader count. Popular uses separate rating-count checks, and Fan Score has its own ingredients. A low score can have several causes; Confidence is not the only explanation.</p>',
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
                'body' => '<p><strong>Snapshots</strong> are scheduled rebuilds of homepage and Collections shelves. They keep browsing fast and stop the catalog from re-querying every counter on every page view.</p>
<p>If a shelf looks unchanged right after you publish, give it a refresh cycle. Story scores still update in the background as people read; the pretty lists catch up on their own clock. Explore lanes generally read live score meta with your filters — they can feel fresher than a snapshot shelf.</p>',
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
<p>Explore lanes and ranked shelves read the same family. One language across the site. Process deep-dive: <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>.</p>',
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
<li>People read, follow, rate, recommend, and finish chapters.</li>
<li>Those actions feed different scores. Momentum, Hidden Gem, and Bingeable use readership Confidence; Popular is calculated during snapshot builds and uses separate rating-count checks.</li>
<li>Scheduled snapshot jobs rebuild homepage and Collections shelves from those scores (and apply eligibility gates so low-evidence stories stay off primary rails).</li>
<li>Explore lanes read the same numbers with filters you choose — they do not invent a second ranking system.</li>
</ol>
<p>Ratings have their own path into that world — see <a href="' . $topic('how-ratings-work') . '">How Ratings Work</a>. Lexicon words are just friendly names for the same ideas. Public summary page: <a href="' . esc_url($how_rankings) . '">How Rankings Work</a>.</p>',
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
                'body' => '<p>In Writing Studio, choose Create Story and fill in the title, synopsis, genres, tags, cover, and content warnings.</p>
<p>A title and synopsis are needed for story readiness. For discovery, the story also needs a cover, a content rating, and at least one live chapter with a body. Open the story from Stories to write and publish a chapter.</p>',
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
<p>Review the imported chapter titles, order, and text before committing. You must attest that you have the rights to the work. Confirm your email in Settings first — imports need a verified address.</p>
<p>Imported chapters are drafts. Complete any ownership verification prompted by the site before publishing them; a successful import alone does not publish them.</p>',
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
                'body' => '<p>In Studio → Stories, open Manage on the story. Choose Add chapter, enter a title, and write in the chapter editor. Changes save as you work; check the save indicator.</p>
<p>Use Publish when the chapter is ready. To schedule, open Story → Release rhythm for a repeating cadence, or set a date on a chapter in Overview’s structure. Drag chapters in the binder to reorder them.</p>
<p>A chapter needs a title and body to publish. Scheduling and a steady cadence do not by themselves guarantee Momentum: that score follows recent reader activity.</p>',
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
                'body' => '<p>In Studio → Stories, choose Manage on a story to open its desk. Overview shows its structure; select a chapter in the binder to write, or use Add chapter to start one.</p>
<p>Use Story → Story details to edit the story, Release rhythm to manage recurring releases, or Import chapters to add existing work. Analytics and Community are separate Studio sections.</p>',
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
                'body' => '<p>Writing Studio is where authors work. Overview shows the pulse across your serials. Stories lists what you own; choose Manage on a story to open its desk. Analytics goes deep on one story, and Community connects authors with communities and story discussion boards.</p>
<p>Emberwright tiers reward healthy publishing habits. They are separate from public shelves, but they celebrate the same good instincts: cadence, readers, and conversation.</p>
<p>N/A means “not enough calibrated data yet.” Demo stories are for layout preview only.</p>',
            ],
            [
                'slug' => 'understanding-analytics',
                'title' => 'Studio Analytics',
                'section' => 'the-ledger',
                'audience' => 'author',
                'subtitle' => 'Overview, Readers, Reading, Chapters, Reception.',
                'menu_order' => 20,
                'feature_url' => $analytics,
                'feature_label' => 'Open Analytics',
                'body' => '<p>Choose a story in Analytics, then use its five tabs:</p>
<ul>
<li><strong>Overview</strong> — Story Health, Momentum, Fan Score, a few key numbers, one chart, one suggested next step.</li>
<li><strong>Readers</strong> — who is here (followers, new versus returning).</li>
<li><strong>Reading</strong> — retention, drop-off, and reading sessions.</li>
<li><strong>Chapters</strong> — chapter-by-chapter opens, completion, drop-off, and engagement.</li>
<li><strong>Reception</strong> — ratings, reviews, engagement, Fan Score breakdown.</li>
</ul>
<p>Hover a dotted term for a short explanation; click it for its Almanac definition. Small samples can limit what the charts show.</p>',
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
                'body' => '<p>Ways to support writers on HearthWrite:</p>
<ul>
<li><strong>Read, follow, rate, and review</strong> — still the strongest organic help.</li>
<li><strong>Embers</strong> — hard currency from your Wallet for tips and marketplace spend when those tools are available on a story or author.</li>
<li><strong>External tip links</strong> — some authors still share an off-site support link on their story.</li>
<li><strong>Job Board</strong> — peer callings stake Embers for concrete help (feedback, promo swaps, and similar).</li>
</ul>
<p>Embers and Wisps never buy Trust, XP tiers, Weekly Prompt votes, review weight, or organic discovery scores. Soft Wisps can only buy optional visibility overlays and cosmetics — not a place on Trending.</p>
<p>Premium membership and paid chapters are expanding; when a gate exists on a chapter, the reader UI will say so clearly.</p>',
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
                'body' => '<p><strong>Embers</strong> are HearthWrite’s hard currency. You buy them with real money and spend them on tips, Jobs stakes, ad marketplace placements, and other cash-backed features as they open.</p>
<p>They are separate from <strong>Wisps</strong>, the soft currency you earn by reading and showing up. Neither currency buys rankings, Trust, review weight, or organic discovery.</p>
<p>Peer Embers transfers may include a small platform fee so the recipient receives a little less than you send. Manage balances in Wallet.</p>',
            ],
            [
                'slug' => 'wisps',
                'title' => 'Wisps',
                'section' => 'the-ledger',
                'audience' => 'everyone',
                'subtitle' => 'Soft currency you earn through reading and presence.',
                'menu_order' => 36,
                'feature_url' => $wallet . '#balances',
                'feature_label' => 'Open Wallet',
                'body' => '<p><strong>Wisps</strong> are HearthWrite’s soft currency. You earn them by reading, visiting, Progress habits, and official Job Board callings — up to a daily earn room shown in your Wallet.</p>
<p>Spend Wisps on overlay visibility boosts (never organic rankings) or cosmetics, or send them to another member with no platform fee. Transfers are final, so confirm the username before you send.</p>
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
                'subtitle' => 'Story boards, genre hearths, and club rooms.',
                'menu_order' => 10,
                'feature_url' => $communities,
                'feature_label' => 'Open Communities',
                'body' => '<p>Communities are where conversation lives.</p>
<ul>
<li><strong>Story communities</strong> — topics, replies, votes, and reactions tied to a serial. Next to names you will see <a href="' . $topic('dedication') . '">Dedication</a> for that reader on that story.</li>
<li><strong>First-class clubs</strong> on the Communities hub — genre hearths and member clubs with Discussion, Prompts, and Events tabs. Join to see room posts in your Social feed.</li>
<li><strong>Chapter Discussion</strong> — lighter, chapter-local chat while you read (see its own page).</li>
</ul>
<p>Roles matter in clubs: owners and moderators can keep rooms healthy (timeouts, deleting posts). Authors handle reports from Studio → Community for their story boards.</p>
<p>Votes and thoughtful participation feed <a href="' . $topic('commons-trust') . '">Commons Trust</a>. Want people and posts in one stream? That is <a href="' . $topic('social-activity') . '">Social</a>. Want a weekly writing challenge? <a href="' . $topic('weekly-prompt') . '">Weekly Prompts</a>.</p>',
            ],
            [
                'slug' => 'social-activity',
                'title' => 'Social Feed',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'Activity from people and communities you care about.',
                'menu_order' => 12,
                'feature_url' => $social,
                'feature_label' => 'Open Social',
                'body' => '<p><strong>Social</strong> is the activity hearth at Social in the nav — posts from members you follow, communities you joined, and a For You mix when the site has enough signal.</p>
<p>Tabs typically include For You, Following, and Communities. Clicking a post opens a focus view with comments and appreciations (the ember react). Member follows are one-way; Friends are mutual and unlock easier messaging when privacy allows.</p>
<p>Social is for people and posts. Story discovery still lives on Home, Explore, and Collections. Side nav keeps Communities, Messages, and Profile one hop away.</p>
<p>Create a community from the Communities hub when you want a lasting club — story discussion boards remain available on each serial for chapter-by-chapter talk.</p>',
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
<p><strong>How a week runs</strong></p>
<ol>
<li>A prompt becomes <strong>active</strong> (only one live week at a time).</li>
<li>You draft and submit one entry for that week within the word limits.</li>
<li>Published entries <strong>freeze</strong> — title and body cannot be edited — so voting stays fair.</li>
<li>You get a limited vote budget (usually five votes per week; unvoting frees a slot). Contest votes are separate from community upvotes on entry comments.</li>
<li>When the week <strong>closes</strong>, leaderboard placements settle; badges and Wanderer XP can land when points are enabled.</li>
<li>Past weeks stay in the Archive; streaks and stats show on your Profile when you have played.</li>
</ol>
<p>You can usually vote without submitting, unless a week’s settings say otherwise. Entry comments use the community reply stack under each piece. Report tools exist when something breaks the rules.</p>
<p>Weekly Prompt XP and badges feed Wanderer — not Emberwright. Official Jobs still pay Wisps, not prompt votes.</p>',
            ],
            [
                'slug' => 'job-board',
                'title' => 'Job Board',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'Callings between writers and readers — with Embers or Wisps on the line.',
                'menu_order' => 20,
                'feature_url' => $jobs,
                'feature_label' => 'Open Job Board',
                'body' => '<p>The Job Board (also called Callings) is where people post short favors — feedback, promo swaps, and similar help — and others claim them.</p>
<p><strong>Official callings</strong> come from the hearth and pay <strong>Wisps</strong> when you complete them. They do not grant Wanderer XP (Progress goals handle habit XP separately).</p>
<p><strong>Peer callings</strong> are posted by members:</p>
<ol>
<li>The poster stakes <strong>Embers</strong> and sets how many people can claim.</li>
<li>Claimers do the work and submit evidence.</li>
<li>The poster accepts (Embers release to the claimer) or rejects.</li>
<li>Unused stakes can auto-release if a job sits too long.</li>
</ol>
<p>Standing matters. Frequent unfair rejects or over-claiming can limit how much you can post or take on. Confirm your email before posting peer jobs. Open My Jobs to track what you posted and what you claimed.</p>
<p>Jobs never buy organic rankings, Trust, or review weight.</p>',
            ],
            [
                'slug' => 'chapter-discussion',
                'title' => 'Chapter Discussion',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'Talk about the chapter you are in.',
                'menu_order' => 25,
                'body' => '<p>While reading, Chapter Discussion lets you react in the moment — comments, votes, and light reactions tied to that chapter.</p>
<p>Leaving a chapter comment can count toward daily Progress goals and Wanderer XP. Comment upvotes are conversation feedback; they do not feed Commons Trust (community and review votes do).</p>
<p>For longer threads about the whole serial, use the story’s Community tab. For clubs and genre rooms, use <a href="' . $topic('community-features') . '">Communities</a>. Same hearth, different rooms.</p>',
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
                'body' => '<p>If something breaks the rules — spam, harassment, stolen work, unsafe media — use the Report control on the post, review, Weekly Prompt entry, or job.</p>
<p>Reports land in the operator moderation queue along with automated screening hits (covers, avatars, art) and pattern flags (promo floods, star-solicitation spam). Phase 1 is a flat report weight: every sincere report counts; there is no “super reporter” override yet.</p>
<p>You will not see a public courtroom. Moderators review privately. Blocking a member (Settings → Privacy) stops DMs, friend requests, and guestbook contact immediately while reports are handled.</p>
<p>Authors can also manage story-community reports from Studio → Community.</p>',
            ],
        ];
    }
}

if (!function_exists('hw_guidebook_migrate_v14')) {
    /**
     * Update only exact, unedited v13 seed definitions. False requests a retry
     * after a WordPress write error; missing and edited articles are skipped.
     */
    function hw_guidebook_migrate_v14() {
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
