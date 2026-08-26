<?php
/**
 * Seed / refresh Guidebook articles (shipped features + Lexicon).
 * Pass $force_update=true to rewrite body/meta for existing slugs (v2 refresh).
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

        return [
            /* ========== LEXICON ========== */
            [
                'slug' => 'lexicon-how-to-read-scores',
                'title' => 'How to Read Scores on HearthWrite',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Five public 0–100 scores plus Consistency, and why small stories look “quiet”.',
                'menu_order' => 5,
                'body' => '<p>Most surfaces show a small <strong>public score family</strong> — not every raw counter. Each score is stored on the story as a 0–100 value and refreshed when tracking or snapshot jobs run. Lists rarely sort on the raw number alone; they often blend the score with how the story ranks <em>relative to the whole catalog</em>.</p>
<p class="hw-gb-note"><strong>What this means for you:</strong> a “72 Momentum” on a brand-new story is not comparable to a “72” on a catalog veteran until confidence catches up. Tiny samples are deliberately dampened.</p>
<dl class="hw-gb-dl">
<dt>Momentum</dt><dd>Recent reading heat (roughly last 7 days of opens, uniques, completions, follows, reviews).</dd>
<dt>Popular</dt><dd>Catalog reach + rating quality blend — written during homepage/collections snapshots, not the live tracking pass.</dd>
<dt>Hidden Gem</dt><dd>Strong ratings/retention while absolute reach stays relatively low.</dd>
<dt>Bingeable</dt><dd>Session depth + completion + early retention (do readers keep going?).</dd>
<dt>Critically Acclaimed</dt><dd>Weighted star quality plus how often readers mark recommend.</dd>
<dt>Consistency</dt><dd>Reliable update cadence and publishing rhythm — how steadily a serial keeps releasing chapters. Surfaced on rankings, Collections, and Explore (replacing public Rising).</dd>
</dl>
<p>Author Studio also shows deeper Reflect facts and a story-level <strong>Fan Score</strong> devotion composite. Community posts show per-reader <strong>Dedication</strong> badges — see those Lexicon entries. Legacy “Strongest Fans” shelves redirect to Trending; <code>hw_fandom_score</code> may still be computed internally.</p>',
            ],
            [
                'slug' => 'what-is-momentum',
                'title' => 'What is Momentum?',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'The heat of the last week — not lifetime fame.',
                'menu_order' => 10,
                'feature_url' => $explore,
                'feature_label' => 'Sort Explore by Momentum',
                'body' => '<p><strong>Momentum</strong> answers: “Is this story getting readership <em>right now</em>?” It is the backbone of Trending-style shelves.</p>
<p>The base blend weights recent (≈7-day) channels: opens, unique readers, completions, follows, and reviews. Caps inside the formula stop any single spike from running away. The final stored Momentum is then multiplied by a <strong>recent-activity confidence</strong> factor: until your recent unique readers approach the site’s typical strong band, the score stays deliberately muted.</p>
<p class="hw-gb-note"><strong>Common misconception:</strong> Momentum is not “total views ever.” A quiet week after a viral month will cool Momentum even if lifetime stats look huge.</p>
<p><strong>Consistency</strong> is the public cadence score for rankings and Collections. <strong>Rising</strong> (<code>hw_rising_score</code>) may still be computed for benchmarks but is no longer a public shelf name.</p>
<h3>For authors</h3>
<p>In Studio Analytics, Momentum is the hero “is this heating up?” chip. If it is low after you publish: check that chapters are actually being opened (Tracking), then protect cadence — Almanac Consistency and the Reading tab’s session depth matter more than chasing a viral day. Confidence dampening keeps early Momentum muted on purpose.</p>',
            ],
            [
                'slug' => 'what-is-a-fan',
                'title' => 'What is a Fan?',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Fans are commitment signals — not every unique reader.',
                'menu_order' => 20,
                'body' => '<p>On HearthWrite, a <strong>fan</strong> is a reader who left a commitment signal — not someone who merely opened chapter one.</p>
<p>Audience analytics treat fans as unique readers with interactions such as <strong>follow</strong> or <strong>list add</strong> in a time range. Legacy favorite rows still count as following where migration mapped them.</p>
<dl class="hw-gb-dl">
<dt>Reader</dt><dd>Someone who opened chapters (unique reader counters).</dd>
<dt>Fan</dt><dd>Reader with commitment (follow / list).</dd>
<dt>Strong Fans (counter)</dt><dd>Story meta <code>hw_fan_counter</code> / <code>hw_strong_fan_count</code> — how many readers cleared a “strong fan” threshold. Their share of unique readers feeds Studio Fan Score.</dd>
<dt>Dedication badge</dt><dd>Per-reader tier on story community / chapter discussion (New Reader → Kindling → Ember → Hearthbound → Chronicle) — not the story Fan Score.</dd>
</dl>
<p class="hw-gb-note">Following is the high-intent shelf action. Library reading status (Currently Reading, Want to Read, Completed…) organizes <em>your</em> shelf — related to loyalty scoring but not the same as “fan.”</p>',
            ],
            [
                'slug' => 'fan-score-vs-fandom',
                'title' => 'Fan Score vs Dedication',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'Quick contrast — full definitions live in Almanac.',
                'menu_order' => 30,
                'feature_url' => add_query_arg(['hw_dashboard' => 'almanac'], $studio),
                'feature_label' => 'Open Author’s Almanac',
                'body' => '<p>Need the definition of one concept? Open Studio → Almanac and tap <strong>Fan Score</strong>, <strong>Dedication</strong>, <strong>Fan Loyalty</strong>, <strong>Fan Strength</strong>, or <strong>Strong-fan share</strong> — each has its own page.</p>
<p class="hw-gb-note"><strong>Fan Score</strong> = story-level devotion in Studio. <strong>Dedication</strong> = per-reader community badge. <strong>Commons trust</strong> = platform reputation (review weight). They must not share a UI name.</p>',
            ],
            [
                'slug' => 'fan-strength-and-loyalty',
                'title' => 'Fan Strength & Fan Loyalty',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'See Almanac for each definition.',
                'menu_order' => 40,
                'feature_url' => add_query_arg(['hw_dashboard' => 'almanac'], $studio),
                'feature_label' => 'Open Author’s Almanac',
                'body' => '<p>Studio Almanac defines <strong>Fan Strength</strong> and <strong>Fan Loyalty</strong> on separate pages. Both are 0–100 inputs to Fan Score — Strength is intensity relative to reach; Loyalty is stickiness (stay and finish).</p>',
            ],
            [
                'slug' => 'hidden-gem-bingeable-acclaim',
                'title' => 'Hidden Gem, Bingeable & Critically Acclaimed',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Quality and depth shelves — not “most opens.”',
                'menu_order' => 50,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<dl class="hw-gb-dl">
<dt>Hidden Gem</dt><dd>Rewards strong weighted ratings and chapter-3 retention while penalizing huge absolute reach. Underdogs with quality rise; already-massive hits are less “hidden.” Confidence scales with lifetime unique readers.</dd>
<dt>Bingeable</dt><dd>Blends average chapters per session, story completion rate, and chapter-3 retention. It asks whether sessions go deep and whether readers finish — not whether the title is famous.</dd>
<dt>Critically Acclaimed</dt><dd>Weighted stars tempered by review-count confidence, plus recommend percent. A few glowing early reviews do not equal a locked “acclaim” trophy.</dd>
</dl>
<p>Popular is the reach-heavy cousin (snapshot-owned). Momentum is the recency cousin. These three are the “how good / how deep / how praised” set.</p>',
            ],
            [
                'slug' => 'popular-vs-rising',
                'title' => 'Popular vs Consistency',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Lifetime fame versus steady publishing rhythm.',
                'menu_order' => 55,
                'body' => '<p><strong>Popular</strong> is rebuilt during homepage/collections snapshot jobs. It blends percentile ranks for unique readers, follows, and rating quality (with confidence from rating count), then compresses the top end so one mega-hit does not permanently flatten the scale.</p>
<p><strong>Consistency</strong> rewards reliable update cadence — the public replacement for Rising on rankings, Collections, and Explore. Rising meta may still exist for internal benchmarks.</p>
<p class="hw-gb-note">If Popular looks stale for a day, wait for the snapshot — it is not recalculated on every chapter open.</p>',
            ],
            [
                'slug' => 'confidence-and-snapshots',
                'title' => 'Confidence Dampening & Snapshots',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'See Almanac → Confidence and Snapshots.',
                'menu_order' => 60,
                'feature_url' => add_query_arg(['hw_dashboard' => 'almanac'], $studio),
                'feature_label' => 'Open Author’s Almanac',
                'body' => '<p>Studio Almanac defines <strong>Confidence</strong> and <strong>Snapshots</strong> on separate pages. Short version: new stories stay muted on purpose; shelves rebuild from snapshot jobs, not live full-catalog SQL.</p>',
            ],
            [
                'slug' => 'retention-bounce-uniques',
                'title' => 'Retention, Bounce, Uniques & Views',
                'section' => 'the-lexicon',
                'audience' => 'author',
                'subtitle' => 'Roundup — Almanac has Retention and Drop-off alone.',
                'menu_order' => 70,
                'feature_url' => add_query_arg(['hw_dashboard' => 'almanac'], $studio),
                'feature_label' => 'Open Author’s Almanac',
                'body' => '<p>For single definitions used in Studio, open Almanac → <strong>Retention</strong> or <strong>Drop-off</strong>.</p>
<dl class="hw-gb-dl">
<dt>Unique readers</dt><dd>Distinct reader identities who engaged the story (not raw hit counts).</dd>
<dt>Views / opens</dt><dd>Chapter open events — one reader can open many times.</dd>
<dt>Bounce rate</dt><dd>Readers who leave after shallow contact — high bounce with low retention is a cold open problem.</dd>
<dt>Avg chapters / session</dt><dd>How deep a typical sitting goes — core bingeability input.</dd>
</dl>',
            ],
            [
                'slug' => 'follow-favorite-library-status',
                'title' => 'Follow, Favorite & Library Status',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Three different reader intents that feed different systems.',
                'menu_order' => 80,
                'body' => '<dl class="hw-gb-dl">
<dt>Follow</dt><dd>High-intent “keep me with this serial.” Feeds follow counts, conversion rates, fandom, and fan definitions.</dd>
<dt>Favorite</dt><dd>Separate high-intent bookmark/heart for the story — not the same toggle as Follow.</dd>
<dt>Library / reading status</dt><dd>Currently Reading, Want to Read, Completed, and related states organize <em>your</em> Library and inform loyalty/completion style metrics.</dd>
<dt>Continue Reading</dt><dd>Progress from chapter tracking — where you left off — not a discovery score.</dd>
</dl>
<p>Chapter likes inside the reader are chapter-local engagement; they are not the public discovery family.</p>',
            ],

            /* ========== HEARTH ========== */
            [
                'slug' => 'what-is-hearthwrite',
                'title' => 'What is HearthWrite?',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'A web-serial hearth: chapters, discovery scores, and community — not a generic blog.',
                'menu_order' => 10,
                'feature_url' => $explore,
                'feature_label' => 'Explore stories',
                'body' => '<p>HearthWrite is built for long-form serials. Authors publish chapter by chapter; readers follow progress, rate with multi-axis scores, discuss in story communities, and resurface through score-driven shelves.</p>
<p>What makes it different from a plain reading site: discovery is <strong>score-materialized</strong> (Momentum, Popular, Hidden Gem, Bingeable, Acclaim, Consistency), author Studio exposes Fan Score / Reflect facts, community shows Dedication badges, and Collections/homepage consume <strong>snapshots</strong> so ranking stays scalable.</p>
<p>Start with <em>The Lexicon</em> if you want the non-obvious vocabulary; use Workshop/Ledger guides when you are publishing.</p>',
            ],
            [
                'slug' => 'getting-started',
                'title' => 'Getting Started',
                'section' => 'the-hearth',
                'audience' => 'everyone',
                'subtitle' => 'Account, Explore, and the first scores that will stay quiet.',
                'menu_order' => 20,
                'feature_url' => $explore,
                'feature_label' => 'Start exploring',
                'body' => '<p><strong>Readers:</strong> Explore and Collections surface different intents (filter vs ranked shelves). Sign in so Continue Reading, Follow, ratings, and Library statuses persist to your identity.</p>
<p><strong>Authors:</strong> Writing Studio → Create Story (or import). Early Momentum and Fan Score will look muted — confidence dampening is intentional until you have real readership. That is not a bug.</p>
<p>When a metric shows N/A in Studio, the platform is refusing to invent a number. Demo catalog stories exist for layout preview only.</p>',
            ],

            /* ========== LIBRARY ========== */
            [
                'slug' => 'finding-stories',
                'title' => 'Finding Stories',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'Explore sorts map to the public score family.',
                'menu_order' => 10,
                'feature_url' => $explore,
                'feature_label' => 'Open Explore',
                'body' => '<p>Explore filters (genre, tags, status, length, rating) combine with sorts that read stored meta: Momentum, Consistency, Popularity, Hidden Gem, Bingeability, Acclaim/Critical — plus catalog sorts. Legacy Rising / Fandom sorts are retired from public UI.</p>
<p>Collections is the curated shelf room rebuilt from the collections snapshot (Critically Acclaimed, Consistency, Hidden Gems, Trending, etc.). It is the same discovery language as the homepage rails, not a separate invented ranking world.</p>
<p>Header search is for quick title/author hits; use Explore when you care which <em>score family</em> is driving the order.</p>',
            ],
            [
                'slug' => 'reading-a-story',
                'title' => 'Reading a Story',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'TOC hearts are counts; likes happen in the chapter reader.',
                'menu_order' => 20,
                'body' => '<p>Story pages carry cover, synopsis, public ratings, tabs (chapters, reviews, community…), and discovery-facing fan metrics where enabled.</p>
<p>The table of contents shows chapter hearts as <strong>counts</strong> — liking is an action inside the immersive chapter reader, which also tracks progress, discussion, and reading tools.</p>
<p>Multi-axis ratings (story, characters, worldbuilding, writing, pacing) feed the confidence-aware public score — early sparse reviews do not instantly crown Acclaim.</p>',
            ],
            [
                'slug' => 'continue-reading-and-library',
                'title' => 'Continue Reading & Library',
                'section' => 'the-library',
                'audience' => 'reader',
                'subtitle' => 'Progress and status are personal systems, not shelf scores.',
                'menu_order' => 30,
                'feature_url' => $library,
                'feature_label' => 'Open Library',
                'body' => '<p>Library gathers Continue Reading, statuses, and custom lists. Progress comes from chapter tracking marks/sessions.</p>
<p>Statuses help you organize; Follow/Favorite are separate public commitment signals that feed fan definitions and discovery inputs. Mixing them up is the most common reader confusion.</p>',
            ],
            [
                'slug' => 'ratings-and-reviews',
                'title' => 'Ratings & Reviews',
                'section' => 'the-library',
                'audience' => 'everyone',
                'subtitle' => 'Weighted stars, recommend rate, and review helpfulness.',
                'menu_order' => 40,
                'body' => '<p>Reviews can include overall + category stars and written text. Public story scores use confidence-adjusted weighting so thin early samples do not dominate.</p>
<p><strong>Recommend percent</strong> feeds Critically Acclaimed. Helpful votes on reviews are peer signal; community reputation can influence review trust over time.</p>
<p>Author Reflect surfaces rating count, weighted rating, recommend percent, and conversion rates — see the Lexicon for definitions.</p>',
            ],

            /* ========== ALMANAC ========== */
            [
                'slug' => 'authors-almanac',
                'title' => 'Author’s Almanac (Studio)',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Studio literacy for Analytics + Desk — not the public Guidebook.',
                'menu_order' => 5,
                'feature_url' => add_query_arg(['hw_dashboard' => 'almanac'], $studio),
                'feature_label' => 'Open Author’s Almanac',
                'body' => '<p>The public <strong>Guidebook</strong> (main nav) covers reading, Library, communities, and platform language for everyone. The <strong>Author’s Almanac</strong> lives inside Writing Studio and only surfaces author guides that explain <em>Studio tools</em>.</p>
<ul>
<li><strong>Analytics Pulse</strong> — one definition page per Studio concept (Fan Score, Momentum, Retention…).</li>
<li><strong>Studio Desk</strong> — create, import, schedule chapters, and manage stories.</li>
<li>Same <code>hw_guide</code> articles — Almanac filters; it does not fork a second wiki.</li>
<li>Analytics dotted terms hover for a one-line blurb and open that term’s definition.</li>
</ul>
<p class="hw-gb-note">Reader how-tos and everyone Lexicon roundups stay in the Guidebook hub — they are intentionally omitted from Almanac.</p>',
            ],

            /* ========== ALMANAC PULSE DEFINITIONS (one concept each) ========== */
            [
                'slug' => 'fan-score',
                'title' => 'Fan Score',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Story-level devotion 0–100 in Studio — not a star rating.',
                'menu_order' => 20,
                'feature_url' => $analytics_reception,
                'feature_label' => 'Open Reception',
                'body' => '<p><strong>Fan Score</strong> is a 0–100 devotion composite for the selected story in Writing Studio. It answers: “How devoted is this audience?” — not “How many stars did reviewers leave?”</p>
<p>Typical weight mix:</p>
<ul>
<li>~35% Fan Loyalty</li>
<li>~30% Fan Strength</li>
<li>~20% Community engagement</li>
<li>~15% Strong-fan share</li>
</ul>
<p>Readable bands (e.g. Emerging → Loyal → Devoted → Cult Following) are labels on that number. See Reception → Fan Score drivers for the live breakdown.</p>
<p class="hw-gb-note"><strong>Not the same as Dedication.</strong> Dedication is a per-reader badge on community posts. Fan Score is story-level and author-facing only.</p>',
            ],
            [
                'slug' => 'fan-loyalty',
                'title' => 'Fan Loyalty',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'How sticky your audience is — stay and finish.',
                'menu_order' => 22,
                'feature_url' => $analytics_reception,
                'feature_label' => 'Open Reception',
                'body' => '<p><strong>Fan Loyalty</strong> is a 0–100 Studio metric: do readers stick with the story and finish?</p>
<p>It draws on completion behavior, completed-status share, time spent, and follow rate. Loyalty cares more about “do they stay?” than “did they click Follow once?”</p>
<p>It is an <em>input</em> to Fan Score (roughly the largest weight). Small reader bases are softened so a handful of superfans cannot inflate loyalty forever without a real audience.</p>',
            ],
            [
                'slug' => 'fan-strength',
                'title' => 'Fan Strength',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'How intensely readers commit relative to reach.',
                'menu_order' => 24,
                'feature_url' => $analytics_reception,
                'feature_label' => 'Open Reception',
                'body' => '<p><strong>Fan Strength</strong> is a 0–100 Studio metric: how hard the people who show up convert — even if the crowd is still small.</p>
<p>It blends intensity signals such as follow rate, review rate, completion rate, rating quality, and time spent. High strength with low reach means a dense core; low strength with high reach means many light browsers.</p>
<p>It is an <em>input</em> to Fan Score. Like Loyalty, it is dampened when the reader base is tiny.</p>',
            ],
            [
                'slug' => 'strong-fan-share',
                'title' => 'Strong-fan share',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Strong fans ÷ unique readers — gated until you have enough readers.',
                'menu_order' => 26,
                'feature_url' => $analytics_reception,
                'feature_label' => 'Open Reception',
                'body' => '<p><strong>Strong-fan share</strong> is the share of unique readers who clear the platform’s “strong fan” threshold (commitment signals beyond a casual open).</p>
<p>Formula shape: strong fans ÷ unique readers. It feeds Fan Score (~15%). Until you have roughly ~10 unique readers, the share is treated as unavailable so early noise does not dominate.</p>
<p class="hw-gb-note">If Studio shows N/A here, grow unique readers first — do not chase loyalty density on an empty room.</p>',
            ],
            [
                'slug' => 'dedication',
                'title' => 'Dedication',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Per-reader loyalty badge on community — never labeled Fan Score.',
                'menu_order' => 28,
                'feature_url' => $communities,
                'feature_label' => 'Open Communities',
                'body' => '<p><strong>Dedication</strong> is a <em>reader × story</em> badge shown on story-community topics/replies and chapter discussion chrome.</p>
<p>Tiers: New Reader → Kindling → Ember → Hearthbound → Chronicle. An optional tooltip may show a 0–100 dedication score for that reader — it is never labeled “Fan Score.”</p>
<p class="hw-gb-note">Use Dedication to see who is posting in your community. Use Fan Score to judge story-level devotion in Analytics.</p>',
            ],
            [
                'slug' => 'momentum',
                'title' => 'Momentum',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Recent reading heat (~7 days) — backbone of Trending.',
                'menu_order' => 30,
                'feature_url' => $analytics,
                'feature_label' => 'Open Analytics',
                'body' => '<p><strong>Momentum</strong> answers: “Is this story getting readership <em>right now</em>?” It is a 0–100 score built from roughly the last week of opens, unique readers, completions, follows, and reviews.</p>
<p>Caps inside the formula stop a single spike from running away. Recent-activity <strong>confidence</strong> then mutes the score until your recent uniques approach a healthy band — so brand-new stories look quiet on purpose.</p>
<p class="hw-gb-note"><strong>Not lifetime fame.</strong> A quiet week after a viral month cools Momentum even if lifetime totals look huge. Popular is the reach/fame cousin; Consistency is cadence.</p>',
            ],
            [
                'slug' => 'retention',
                'title' => 'Retention',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Whether readers continue past early chapters.',
                'menu_order' => 32,
                'feature_url' => $analytics_retention,
                'feature_label' => 'Open Retention',
                'body' => '<p><strong>Retention</strong> measures how many readers keep going after they start — especially early-serial stickiness (for example, the share who reach chapter 3).</p>
<p>In Studio it surfaces on the Retention tab (curves, funnel depth, length bands when sample allows). Low retention with high bounce usually points at a cold open or early-chapter friction — not at shelf ranking.</p>
<p class="hw-gb-note">Retention is about continuing; Drop-off is about <em>where</em> people leave a chapter unfinished.</p>',
            ],
            [
                'slug' => 'drop-off',
                'title' => 'Drop-off',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Where readers leave without completing a chapter.',
                'menu_order' => 34,
                'feature_url' => $analytics_retention,
                'feature_label' => 'Open Retention',
                'body' => '<p><strong>Drop-off</strong> highlights chapters (or points) where readers leave without completing. Studio ranks weak completion — not “least liked.”</p>
<p>Use it to find structural exits: cliff fights, length spikes, or openings that lose people mid-chapter. Pair with Retention for the overall stay-rate story.</p>',
            ],
            [
                'slug' => 'bingeable',
                'title' => 'Bingeable',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Session depth and continuation — do readers keep going?',
                'menu_order' => 36,
                'feature_url' => $analytics_retention,
                'feature_label' => 'Open Retention',
                'body' => '<p><strong>Bingeable</strong> is a 0–100 public score about session depth: average chapters per sitting, story completion rate, and early retention.</p>
<p>It asks whether readers keep going once they start a session — not whether the title is famous. Confidence from unique-reader volume keeps thin samples muted.</p>
<p>Collections “Binge” shelves and Rankings use this score; Studio Retention shows the session/continuation facts underneath.</p>',
            ],
            [
                'slug' => 'story-health',
                'title' => 'Story Health',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Pulse status plus publishing checklist signals.',
                'menu_order' => 38,
                'feature_url' => $analytics,
                'feature_label' => 'Open Analytics',
                'body' => '<p><strong>Story Health</strong> is the Analytics Overview pulse: a readable status built from Momentum, Retention, Fan Score, and publishing checklist signals (cover, blurb, chapter cadence, and similar readiness items).</p>
<p>It is a coaching headline — not a public shelf score. When Health is soft, follow the next-action hint (often Retention or publishing hygiene) rather than chasing every KPI at once.</p>',
            ],
            [
                'slug' => 'consistency',
                'title' => 'Consistency',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Update cadence score — public replacement for Rising.',
                'menu_order' => 40,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p><strong>Consistency</strong> rewards reliable chapter update rhythm. It is the public cadence score on Rankings, Collections, and Explore — the replacement for public “Rising.”</p>
<p>Rising meta may still exist for internal benchmarks, but authors should treat Consistency as the cadence signal readers and shelves see.</p>',
            ],
            [
                'slug' => 'popular',
                'title' => 'Popular',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Catalog reach + rating quality from snapshot jobs.',
                'menu_order' => 42,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p><strong>Popular</strong> is a 0–100 reach-and-quality blend rebuilt during homepage/Collections <strong>snapshot</strong> jobs — not on every chapter open.</p>
<p>It mixes percentile ranks for unique readers, follows, and rating quality (with confidence from rating count), then softens the top end so one mega-hit does not flatten the scale forever.</p>
<p class="hw-gb-note">If Popular looks a day stale, wait for the snapshot. Momentum is the “this week” cousin.</p>',
            ],
            [
                'slug' => 'hidden-gem',
                'title' => 'Hidden Gem',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Strong quality/retention with relatively lower absolute reach.',
                'menu_order' => 44,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p><strong>Hidden Gem</strong> rewards strong weighted ratings and early retention while penalizing huge absolute reach. Underdogs with quality rise; already-massive hits are less “hidden.”</p>
<p>Confidence scales with lifetime unique readers so tiny samples stay quiet. It is a public L2 score (Collections / Rankings), separate from Studio Fan Score.</p>',
            ],
            [
                'slug' => 'confidence',
                'title' => 'Confidence',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Why new stories look muted until readership grows.',
                'menu_order' => 46,
                'feature_url' => $analytics,
                'feature_label' => 'Open Analytics',
                'body' => '<p><strong>Confidence</strong> dampening multiplies discovery-style scores by how your readership compares to site baselines. Small samples stay deliberately quiet.</p>
<p>Momentum uses recent-activity confidence; Hidden Gem and Bingeable lean on unique-reader confidence. N/A or muted early numbers are usually confidence — not a broken dashboard.</p>',
            ],
            [
                'slug' => 'snapshots',
                'title' => 'Snapshots',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Precomputed shelves — not live full-catalog SQL on every visit.',
                'menu_order' => 48,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p><strong>Snapshots</strong> precompute homepage and Collections shelves so browsing stays fast. Scores materialize to post meta when jobs run; lists read those fields instead of scanning every table on each page view.</p>
<p>Gates still apply (recent activity, minimum uniques/ratings, score &gt; 0). If a shelf looks unchanged for a short while, wait for the next snapshot rebuild.</p>',
            ],
            [
                'slug' => 'collections',
                'title' => 'Collections Shelves',
                'section' => 'the-almanac',
                'audience' => 'everyone',
                'subtitle' => 'Snapshot shelves mapped to the public score family.',
                'menu_order' => 50,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p>Each shelf maps to a score (Trending ← Momentum, Popular ← Popular, Hidden Gems ← Hidden Gem, Binge ← Bingeable, Critically loved ← Acclaim, Consistency ← Consistency). Legacy Strongest Fans / Rising shelf URLs redirect. Lists rebuild on a schedule from ranking/discovery scores — not a live full-catalog recompute on every visit.</p>
<p>“View Full Rankings” deepens a shelf when that archive exists. Contests/Rankings nav destinations may grow later; Collections + Explore sorts are the live discovery pair today.</p>',
            ],
            [
                'slug' => 'discovery-and-shelves',
                'title' => 'How Discovery Actually Works',
                'section' => 'the-almanac',
                'audience' => 'everyone',
                'subtitle' => 'Materialized scores → benchmarks → snapshot lists.',
                'menu_order' => 20,
                'body' => '<p>Pipeline in plain language:</p>
<ol>
<li>Reader events update tracking facts (opens, uniques, follows…).</li>
<li><code>hw_tracking_recalc_discovery</code> writes Momentum, Hidden Gem, Bingeable, Acclaim, Consistency, and related meta (with confidence). Fandom/Rising may still be written for internal use.</li>
<li>Snapshot jobs write Popularity and assemble homepage/Collections rails using site benchmarks and eligibility gates.</li>
<li>Explore sorts read the same meta keys — they do not invent new formulas at query time.</li>
</ol>
<p>That is why the Lexicon matters: the UI labels are thin wrappers over this machinery. Authors who need decision-oriented copy should open the <strong>Author’s Almanac</strong> in Studio.</p>',
            ],

            /* ========== WORKSHOP ========== */
            [
                'slug' => 'creating-a-story',
                'title' => 'Creating a Story',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'Draft → metadata → publish health — scores come later.',
                'menu_order' => 10,
                'feature_url' => $create,
                'feature_label' => 'Create a story',
                'body' => '<p>Create Story walks title, synopsis, genres, tags, cover, warnings. Publishing health flags missing pieces before you push hard for discovery.</p>
<p>Do not expect Momentum or Fan Score to look impressive on day one — confidence waits for readers. Focus on chapter cadence and retention; discovery scores are lagging indicators.</p>',
            ],
            [
                'slug' => 'importing-a-story',
                'title' => 'Importing an Existing Story',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'Import is a jump-start — still verify order and status.',
                'menu_order' => 20,
                'feature_url' => $create,
                'feature_label' => 'Open Create Story',
                'body' => '<p>Supported formats appear in the Create Story import path. After import, verify chapter order, titles, and draft vs publish. Imported backlog can create bingeability opportunities once readers arrive — but scores still need live reading evidence.</p>',
            ],
            [
                'slug' => 'creating-and-scheduling-chapters',
                'title' => 'Creating & Scheduling Chapters',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'Chapters are story-scoped; cadence feeds Momentum.',
                'menu_order' => 30,
                'feature_url' => $studio,
                'feature_label' => 'Open Writing Studio',
                'body' => '<p>Manage chapters from Stories → Add Chapter / Manage — there is no global chapters dump. Draft, publish, or schedule; reorder when the serial sequence changes.</p>
<p>Consistent updates keep recent-activity channels alive (the fuel for Momentum). Long silence cools heat even if lifetime stats stay large.</p>',
            ],
            [
                'slug' => 'managing-a-story',
                'title' => 'Managing a Story',
                'section' => 'the-workshop',
                'audience' => 'author',
                'subtitle' => 'Manage hub: chapters, analytics, community, health.',
                'menu_order' => 40,
                'feature_url' => $studio,
                'feature_label' => 'Go to Stories',
                'body' => '<p>Manage is the single-serial home base: cover/status snapshots, publishing health, and links into Chapters, Analytics, and Community. Use it instead of hunting disconnected screens.</p>',
            ],

            /* ========== LEDGER ========== */
            [
                'slug' => 'author-dashboard',
                'title' => 'Understanding Writing Studio',
                'section' => 'the-ledger',
                'audience' => 'author',
                'subtitle' => 'Overview pulse, Fan Score, tiers — and what N/A means.',
                'menu_order' => 10,
                'feature_url' => $studio,
                'feature_label' => 'Open Studio',
                'body' => '<p>Overview surfaces KPIs, Momentum-style chips, Fan Score, and publishing insights. Stories, Analytics, Community, and Manage/Chapters are story-scoped.</p>
<p>Author tiers/milestones reward publishing cadence, readers, follows, ratings, and community participation — orthogonal to discovery shelves but related to healthy serial habits.</p>
<p>N/A means insufficient calibrated data. Demo stories are for preview chrome only.</p>',
            ],
            [
                'slug' => 'understanding-analytics',
                'title' => 'Understanding Analytics',
                'section' => 'the-ledger',
                'audience' => 'author',
                'subtitle' => 'Overview · Readers · Reading · Chapters · Reception — Pulse first.',
                'menu_order' => 20,
                'feature_url' => $analytics,
                'feature_label' => 'Open Analytics',
                'body' => '<p>Studio Analytics collapses to four tabs:</p>
<ul>
<li><strong>Overview (Pulse)</strong> — Story Health, Momentum, Fan Score, a few KPIs, one chart, one next action, real discovery placements.</li>
<li><strong>Readers</strong> — who is here (followers, new vs returning, composition).</li>
<li><strong>Retention</strong> — retention curve, funnel, drop-off by completion, session duration/continuation, update timing, length bands when sample allows.</li>
<li><strong>Reception</strong> — ratings/reviews, engagement counts, expandable Fan Score breakdown.</li>
</ul>
<p>Score vocabulary (Fan Score, Momentum, Drop-off…) lives in Almanac Pulse — one definition page per term. Cards without real backing stay out of the DOM.</p>',
            ],
            [
                'slug' => 'supporting-authors',
                'title' => 'Supporting Authors',
                'section' => 'the-ledger',
                'audience' => 'everyone',
                'subtitle' => 'External support URL only — no platform paywall yet.',
                'menu_order' => 30,
                'body' => '<p>Stories may expose an optional external support/tip link controlled by the author. There is no built-in paid-chapter checkout or platform currency yet. When that ships, this entry will expand; until then, treat support as off-platform.</p>',
            ],

            /* ========== COMMONS ========== */
            [
                'slug' => 'community-features',
                'title' => 'Community Features',
                'section' => 'the-commons',
                'audience' => 'community',
                'subtitle' => 'Topics, votes, reputation — and how it touches reviews.',
                'menu_order' => 10,
                'feature_url' => $communities,
                'feature_label' => 'Open Communities',
                'body' => '<p>Story communities (and genre rooms on the Communities hub) use topics, nested replies, votes, and reactions. Per-community reputation rolls into a profile total that can inform review trust.</p>
<p>On <strong>story</strong> communities, authors and readers see <strong>Dedication</strong> badges beside names (Kindling → Chronicle) — reader devotion for that serial, not Studio Fan Score. <strong>Commons trust</strong> (profile community reputation) weights reviews — it is not Dedication. Authors moderate reports from Studio → Community (heat + report queue). Chapter comments remain a separate chapter-local <strong>Discussion</strong> system.</p>
<p>For the weekly writing contest, see <a href="' . esc_url($arena) . '">Weekly Prompts</a> — a separate surface from story communities.</p>',
            ],
            [
                'slug' => 'weekly-prompt',
                'title' => 'Weekly Prompts',
                'section' => 'the-commons',
                'audience' => 'everyone',
                'subtitle' => 'One invitation a week — write, freeze, vote, earn Wanderer XP.',
                'menu_order' => 15,
                'feature_url' => $arena,
                'feature_label' => 'Open Weekly Prompts',
                'body' => '<p><strong>Weekly Prompts</strong> (nav: Weekly Prompts) hosts a single live invitation each week. Responses live on the Weekly Prompts hub — they are not Story or Chapter posts.</p>
<ol>
<li><strong>Read</strong> the week’s invitation on the hub.</li>
<li><strong>Write</strong> a draft (autosaved), then <strong>Submit</strong>. Published text freezes for that week.</li>
<li><strong>Vote</strong> on other writers within your weekly budget (you can move votes).</li>
<li>When the week closes, placements and badges resolve on the Wanderer (reader) track when points are enabled.</li>
</ol>
<p>One published entry per writer per week. Word limits and “answer the prompt” rules are listed on the hub. Spoilers or mature themes belong in your title. Report abusive entries from the entry page.</p>
<p class="hw-gb-note">Streaks and Weekly Prompt stats also appear on your Profile when you have published or received votes. Past weeks live under Archive.</p>',
            ],
            [
                'slug' => 'wanderer-and-emberwright',
                'title' => 'Wanderer & Emberwright',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Two RPG tracks on your profile — reading vs publishing — that never share XP.',
                'menu_order' => 40,
                'feature_url' => $profile,
                'feature_label' => 'Open Profile',
                'body' => '<p>Your <strong>Profile</strong> shows two seals:</p>
<dl class="hw-gb-dl">
<dt>Wanderer</dt><dd>Reader track. XP from finishing chapters, shelf actions, ratings, community participation, and reading streaks. Tiers: Kindling → Pathfinder → Hearthguest → Lorebound → Chronicle Keeper.</dd>
<dt>Emberwright</dt><dd>Author track. XP from publishing and audience signals (same ladder Studio already uses: Ember Spark → Legend of the Ember). Empty until you light a story.</dd>
</dl>
<p>Badges level in <strong>families</strong> (Bronze → Silver → Gold → Ember). Commons reputation is still a trust score for reviews — it is <em>not</em> your RPG level.</p>
<p>Daily and weekly quests appear on your own profile only. Caps prevent farming; genuine engagement is what counts.</p>',
            ],
            [
                'slug' => 'tiered-badges',
                'title' => 'Tiered Badges',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Badge families that rank up — not one-and-done stickers.',
                'menu_order' => 45,
                'body' => '<p>Each badge family (Chapter Path, Serial Cadence, Ember Streak, …) has up to four tiers. Hitting a higher threshold unlocks the next metal and grants bonus XP on that track. Pin up to six earned badges on your showcase.</p>
<p>Story discovery badges on the story hero (Hidden Gem, Rising Flame, …) remain story achievements — they are not the same as your personal badge inventory.</p>',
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
                update_post_meta((int) $id, 'hw_guide_feature_label', sanitize_text_field((string) $def['feature_label']));
            } else {
                delete_post_meta((int) $id, 'hw_guide_feature_label');
            }
            $count++;
        }
        return $count;
    }
}
