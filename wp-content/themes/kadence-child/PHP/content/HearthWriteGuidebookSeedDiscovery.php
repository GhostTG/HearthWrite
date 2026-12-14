<?php
/**
 * Guidebook discovery Lexicon / Almanac seed articles.
 * Loaded only from HearthWriteGuidebookSeed.php (admin/CLI seed path).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_guidebook_seed_discovery_articles')) {
    /**
     * Discovery education articles (shelf criteria). Merged into hw_guidebook_seed_defs().
     *
     * @param callable(string):string $topic
     * @param callable(string):string $section
     * @return list<array<string,mixed>>
     */
    function hw_guidebook_seed_discovery_articles($topic, $section, string $collections, string $explore): array {
        unset($section, $explore);
        return [
            [
                'slug' => 'how-discovery-decides',
                'title' => 'How Discovery Decides',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'From reading habits to shelves — what each board actually counts.',
                'menu_order' => 9,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p>Discovery on HearthWrite is a pipeline, not a popularity contest you can tip in one afternoon.</p>
<ol>
<li><strong>People read.</strong> Opens, unique readers, finishes, follows, reviews, and recommendations accumulate on each story.</li>
<li><strong>Scores refresh.</strong> Reading activity updates scores such as Momentum and Hidden Gems. Popular is calculated when homepage or Collections snapshots rebuild.</li>
<li><strong>Confidence reduces noise.</strong> Momentum is scaled by recent unique readers; Hidden Gems and Bingeable are scaled by lifetime unique readers. Other scores use their own rules.</li>
<li><strong>Snapshots rebuild shelves.</strong> Homepage and Collections lists refresh on a schedule. Explore filters stored scores, which can refresh at a different time. Some ranked lists also compare each score against the catalog, so the order need not match Explore.</li>
<li><strong>Eligibility gates apply.</strong> Some rails also require minimum recent readers, unique readers, or rating counts before a title can appear — even if a raw score is nonzero.</li>
</ol>
<p>Money never rewrites organic scores. <strong>Most Boosted</strong> is the paid exception on Collections: it ranks stories by Embers put into sponsor/boost pools — not by organic reading. Wisps overlay placement does not change Momentum, Popular, or the other organic scores.</p>
<p><strong>Score shelves (what is counted)</strong></p>
<ul>
<li><a href="' . $topic('what-is-momentum') . '">Trending</a> — Momentum over the last 7 days: chapter opens, unique readers, completions, follows, and reviews. Rails usually also need a small recent-activity gate before a title appears.</li>
<li><a href="' . $topic('popular') . '">Popular</a> — catalog-relative blend of unique readers, follows, and rating quality (written when homepage/Collections snapshots rebuild). Popular rails also expect minimum audience and rating counts.</li>
<li><a href="' . $topic('hidden-gem') . '">Hidden Gems</a> — rating quality + early retention, with an underdog bonus that fades as absolute reach grows. Damped until the audience sample is real.</li>
<li><a href="' . $topic('bingeable') . '">Bingeable</a> — average chapters per sitting, story completion rate, and early retention (past the opening chapters). Damped until unique readership is real.</li>
<li><a href="' . $topic('critically-acclaimed') . '">Critically Acclaimed</a> — weighted public rating (with a sample-size check) plus the share of raters who marked “I’d recommend this.”</li>
<li><a href="' . $topic('consistency') . '">Consistently Updated</a> — <em>not</em> publish cadence. About 55% is how recently the story was last updated (recency fades with a ~55-day half-life). About 45% is recent opens and completions relative to audience size.</li>
<li><a href="' . $topic('new-noteworthy') . '">New &amp; Noteworthy</a> — publish-age fade over about 150 days, multiplied by recent unique readers, Momentum, and a small ratings term. Collections and Explore skip titles older than the shared age gate (90 days); thin-list fallback uses the same 90-day limit.</li>
<li><a href="' . $topic('strongest-fans') . '">Strongest Fans</a> — devoted-readership strength: fan strength, fan loyalty, community activity, strong-fan count, follows/favorites relative to audience, recommend rate, 7-day return rate, and completion rate.</li>
</ul>
<p><strong>Leader / counter shelves</strong> (plain tallies or paid boosts — not the organic score family above)</p>
<ul>
<li><strong>Most Readers</strong> — lifetime unique readers.</li>
<li><strong>Most Views</strong> — lifetime total views.</li>
<li><strong>Highest Rated</strong> — weighted public rating score.</li>
<li><strong>Most Followed</strong> — follow count.</li>
<li><strong>Most Recommended</strong> — recommend percent (share of raters who would recommend).</li>
<li><strong>Most Boosted</strong> — paid Embers in sponsor/boost pools (budget or spent, whichever is higher), not organic heat.</li>
</ul>
<p>An internal “Rising” number still exists as Momentum × the same 150-day newness fade used by New &amp; Noteworthy. Public shelves use Consistently Updated and New &amp; Noteworthy instead of a Rising board.</p>
<p>For browsing tips, see <a href="' . $topic('using-collections') . '">Using Collections</a> and <a href="' . $topic('using-explore') . '">Using Explore</a>. Authors: <a href="' . $topic('discovery-and-shelves') . '">How Discovery Fits Together</a> in the Almanac stays close while you work in Studio.</p>',
            ],
            [
                'slug' => 'consistency',
                'title' => 'Consistently Updated',
                'section' => 'the-almanac',
                'audience' => 'author',
                'subtitle' => 'Recent updates plus readers still showing up — not a publish calendar.',
                'menu_order' => 40,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p><strong>Consistently Updated</strong> (Consistency score) is <em>not</em> “how often you promise chapters.” It answers: was this story updated recently, and are people still opening and finishing chapters relative to its audience?</p>
<p><strong>What feeds it</strong></p>
<ul>
<li>About 55% — how recently the story was last updated. Freshness fades with a roughly 55-day half-life (a long silence cools the score even if older chapters still earn love).</li>
<li>About 45% — recent opens and completions relative to audience size.</li>
</ul>
<p>It is the public score behind the Consistently Updated shelf on Collections and the Consistency lane on Explore — separate from Momentum (this week’s reading heat) and Popular (broad reach).</p>',
            ],
            [
                'slug' => 'new-noteworthy',
                'title' => 'New & Noteworthy',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'Newer stories that are already earning real readers.',
                'menu_order' => 41,
                'feature_url' => $collections,
                'feature_label' => 'Browse Collections',
                'body' => '<p><strong>New &amp; Noteworthy</strong> lifts fresher stories that already have early traction — not every brand-new publish date.</p>
<p><strong>What feeds it</strong></p>
<ul>
<li>A publish-age fade that reaches zero around 150 days after publish.</li>
<li>Recent unique readers (7-day window).</li>
<li>Current Momentum.</li>
<li>A smaller ratings-count term.</li>
</ul>
<p>Collections’ New &amp; Noteworthy shelf and Explore’s New &amp; Noteworthy lane both skip titles older than the shared age gate (90 days). If the primary list is thin, fallback fill still stays inside that same 90-day window. The score’s publish-age fade still reaches zero around 150 days, but shelves never show titles past 90 days. Full pipeline: <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>.</p>',
            ],
            [
                'slug' => 'strongest-fans',
                'title' => 'Strongest Fans',
                'section' => 'the-lexicon',
                'audience' => 'everyone',
                'subtitle' => 'How devoted the readership is — not raw traffic.',
                'menu_order' => 42,
                'feature_url' => home_url('/collections/strongest-fans/'),
                'feature_label' => 'Strongest Fans shelf',
                'body' => '<p><strong>Strongest Fans</strong> ranks stories by devoted-readership strength, not by who got the most clicks this week.</p>
<p><strong>What feeds it</strong> (combined into one score)</p>
<ul>
<li>Fan strength and fan loyalty (Studio building blocks of audience devotion)</li>
<li>Community activity around the story</li>
<li>Strong-fan count</li>
<li>Follows and favorites relative to audience size</li>
<li>Recommend rate</li>
<li>7-day return rate</li>
<li>Story completion rate</li>
</ul>
<p>It is separate from <a href="' . $topic('fan-score') . '">Fan Score</a> in Studio (author-facing) and from <a href="' . $topic('dedication') . '">Dedication</a> badges on individual readers. See <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a> for how it sits next to the other shelves.</p>',
            ],
        ];
    }
}
