<?php

if (!defined('ABSPATH')) {
    exit;
}

return static function (callable $topic, callable $section): array {
    return [
    'lexicon-how-to-read-scores' => '<p>HearthWrite uses a handful of scores so shelves can answer different questions — “hot this week,” “quietly excellent,” “easy to binge,” and so on.</p>
<p>Each score is a number from 0 to 100 on a story. Behind the scenes, the site watches what readers actually do: open chapters, stick around, follow, finish, rate, and recommend. Those actions refresh the scores. Scheduled jobs then rebuild homepage and Collections shelves from the latest numbers — so a shelf can look unchanged for a little while after you publish.</p>
<p>New stories often look quiet on purpose. A tiny audience can make a ratio look dramatic, so some scores are reduced when there is little reading data. That “wait for a real sample” idea is called <a href="' . $topic('confidence') . '">Confidence</a>.</p>
<p>Open any term below when a shelf or button name feels unfamiliar. You do not need the formulas to enjoy the site — but if you want the longer walkthrough, start with <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a> and <a href="' . $topic('how-ratings-work') . '">How Ratings Work</a>.</p>
<ul>
<li><a href="' . $topic('what-is-momentum') . '">Momentum</a> — heat right now (recent week)</li>
<li><a href="' . $topic('popular') . '">Popular</a> — readership, follows, and ratings</li>
<li><a href="' . $topic('hidden-gem') . '">Hidden Gem</a> — ratings and early retention, with a smaller-reach boost</li>
<li><a href="' . $topic('bingeable') . '">Bingeable</a> — people keep reading once they start</li>
<li><a href="' . $topic('critically-acclaimed') . '">Critically Acclaimed</a> — strong ratings and “I’d recommend this”</li>
<li><a href="' . $topic('consistency') . '">Consistently Updated</a> — recent updates plus ongoing reader activity</li>
<li><a href="' . $topic('new-noteworthy') . '">New &amp; Noteworthy</a> — newer stories already earning readers</li>
<li><a href="' . $topic('strongest-fans') . '">Strongest Fans</a> — devoted readership strength</li>
</ul>
<p>Authors also see <a href="' . $topic('fan-score') . '">Fan Score</a> in Studio (how devoted the audience is). Community names show a separate <a href="' . $topic('dedication') . '">Dedication</a> badge for that reader on that story. Neither of those is the same as star ratings on the story page.</p>
<p>Public boards and Explore sorts read the same score family. There is no secret second ranking system. The Guidebook is the only educational center for these mechanics — start with <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>.</p>',
    'how-ratings-work' => '<p>When you rate a story, you are not only leaving a souvenir for the author. Your stars feed the story’s public score, Critically Acclaimed shelves, and parts of Popular and Hidden Gem.</p>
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
    'what-is-momentum' => '<p><strong>Momentum</strong> is “is anyone reading this <em>lately</em>?” Think of it as this week’s buzz.</p>
<p><strong>What feeds it</strong> (roughly the last seven days):</p>
<ul>
<li>Chapter opens</li>
<li>Distinct readers who opened a chapter, including returning readers</li>
<li>Chapter finishes / completions</li>
<li>New follows</li>
<li>New reviews</li>
</ul>
<p>Opens and new readers matter most; finishes, follows, and reviews still count. Huge lifetime totals do not rescue a quiet week — Momentum cools when recent activity cools.</p>
<p>Brand-new stories often look soft here. The site waits for real recent readers before letting the number climb, so one lucky day does not look like a permanent trend. Trending rails usually also require a modest amount of recent activity before a title can appear at all.</p>
<p><strong>Authors:</strong> if Momentum is low after you publish, check whether chapters are actually being opened, then keep writing. A viral day matters less than readers coming back. Popular is broader fame; Consistently Updated is recent updates plus ongoing reader activity; Momentum is the near-term pulse.</p>',
    'critically-acclaimed' => '<p><strong>Critically Acclaimed</strong> highlights stories people rate well and would recommend to a friend.</p>
<p><strong>What feeds it</strong></p>
<ul>
<li>The story’s public rating score (the weighted stars, not a raw one-star pile-up).</li>
<li>How many ratings exist — a handful of glowing early reviews will not instantly crown a story.</li>
<li>The share of raters who marked “I’d recommend this.”</li>
</ul>
<p>Roughly half the signal is quality-with-enough-sample; the rest is recommend percent. That is why leaving a thoughtful recommend mark matters as much as the stars themselves.</p>
<p>Look for it on Collections and ranking boards that care about praise — not on “most opens this week.” For how stars become the public score, see <a href="' . $topic('how-ratings-work') . '">How Ratings Work</a>.</p>',
    'what-is-a-fan' => '<p>On HearthWrite, a <strong>fan</strong> is a reader who showed real interest — usually by following the story or putting it on a list — not someone who only peeked at the first chapter.</p>
<p>That matters because authors and shelves care about commitment, not raw page hits.</p>
<ul>
<li><strong>Reader</strong> — opened chapters.</li>
<li><strong>Fan</strong> — followed or listed the story (committed).</li>
<li><strong>Strong fan</strong> — crossed a higher “this person really cares” bar. Authors see how many of those they have in Studio.</li>
</ul>
<p>Your Library status (Currently Reading, Want to Read, Finished…) is for <em>you</em>. Following is the public “keep me updated” signal.</p>',
    'follow' => '<p><strong>Follow</strong> means you want updates and you are investing in the story. Followed stories can notify you when new chapters land (if you leave that preference on).</p>
<p>Follow counts also help the site understand which stories have a real audience — not just casual browsers.</p>
<p>Following is not the same as Favorite, and it is not the same as setting a Library status.</p>',
    'favorite' => '<p><strong>Favorite</strong> is your heart-mark for a story you especially care about. It is separate from Follow.</p>
<p>Use Follow when you want to keep up with new chapters. Use Favorite when you want a quick personal shortlist of favorites.</p>',
    'library-status' => '<p>Library statuses organize <em>your</em> reading life: currently reading, want to read, finished, and similar labels.</p>
<p>They help you find things again. They are not the same as Follow (public commitment) or Favorite (personal heart).</p>',
    'continue-reading' => '<p><strong>Continue Reading</strong> remembers the chapter you were on and offers a one-tap return.</p>
<p>It is personal progress — not a ranking score and not a public badge.</p>',
    'chapter-likes' => '<p>Inside the chapter reader you can like a chapter. Story pages may show heart counts on the chapter list.</p>
<p>Likes are about that chapter. They are not the same as following the whole story, and they are not one of the big shelf scores like Momentum or Popular.</p>',
    'unique-readers' => '<p><strong>Unique readers</strong> counts distinct people who engaged with the story.</p>
<p>One person refreshing chapter one ten times still counts as one unique reader. Authors use this to tell “real audience size” apart from raw clicks.</p>',
    'views-and-opens' => '<p><strong>Views</strong> (or opens) count chapter open events. The same reader can open many times.</p>
<p>High views with low unique readers usually means a small group rereading or refreshing — useful context, not the same as a huge audience.</p>',
    'bounce-rate' => '<p><strong>Bounce</strong> means a reader left after only shallow contact — they did not settle in.</p>
<p>High bounce with weak early retention often points at the opening chapters: hook, clarity, or first-impression friction — not at shelf ranking.</p>',
    'commons-trust' => '<p><strong>Community Trust</strong> (Commons Trust) is your standing from participating thoughtfully across the site — helpful votes on community posts and replies, Suggestions, and reviews, plus a little credit for account age and Weekly Prompt participation.</p>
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
    'fan-score-vs-fandom' => '<p>Easy split:</p>
<ul>
<li><strong><a href="' . $topic('fan-score') . '">Fan Score</a></strong> — for authors, in Studio. “How devoted is this story’s audience overall?”</li>
<li><strong><a href="' . $topic('dedication') . '">Dedication</a></strong> — beside someone’s name in a story’s community. “How devoted is <em>this reader</em> to <em>this</em> story?”</li>
</ul>
<p>They never share a label on purpose. If you only remember one thing: Fan Score is the story; Dedication is the person.</p>',
    'fan-strength-and-loyalty' => '<p>Authors: Fan Score is built from a few pieces. The two you will hear most are:</p>
<ul>
<li><strong><a href="' . $topic('fan-loyalty') . '">Fan Loyalty</a></strong> — do readers stay and finish?</li>
<li><strong><a href="' . $topic('fan-strength') . '">Fan Strength</a></strong> — when people show up, how hard do they commit?</li>
</ul>
<p>Each has its own page. Open those when a Studio chart mentions them.</p>',
    'hidden-gem-bingeable-acclaim' => '<p>Three shelves people mix up:</p>
<ul>
<li><strong><a href="' . $topic('hidden-gem') . '">Hidden Gem</a></strong> — ratings and early retention, with a smaller-reach boost.</li>
<li><strong><a href="' . $topic('bingeable') . '">Bingeable</a></strong> — once people start, they keep going.</li>
<li><strong><a href="' . $topic('critically-acclaimed') . '">Critically Acclaimed</a></strong> — strong ratings and recommendations.</li>
</ul>
<p>None of these simply mean “most clicks.” Popular is the “lots of people know this” cousin; Momentum is “hot this week.”</p>',
    'popular-vs-rising' => '<p><strong><a href="' . $topic('popular') . '">Popular</a></strong> is about reach and solid ratings across the catalog — the “lots of people know this, and it holds up” shelf.</p>
<p><strong><a href="' . $topic('consistency') . '">Consistently Updated</a></strong> is about how recently the story was updated and whether readers are still opening and finishing chapters relative to its audience — not how often the author promises to publish.</p>
<p>A story can look Consistently Updated without being Popular yet, and Popular without a fresh update this month. They answer different questions.</p>',
    'confidence-and-snapshots' => '<p>Two calming facts:</p>
<ul>
<li><strong><a href="' . $topic('confidence') . '">Confidence</a></strong> — small audiences or quiet recent weeks reduce certain scores. Lifetime audience confidence and recent-activity confidence apply to different scores.</li>
<li><strong><a href="' . $topic('snapshots') . '">Snapshots</a></strong> — homepage and Collections shelves refresh on a schedule, so a shelf can look unchanged for a little while even after you publish.</li>
</ul>
<p>If something looks “stuck,” wait for the next refresh before assuming anything is broken. Explore lanes can feel fresher because they filter live score meta. Full pipeline: <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>.</p>',
    'retention-bounce-uniques' => '<p>Authors often see these side by side:</p>
<ul>
<li><a href="' . $topic('unique-readers') . '">Unique readers</a></li>
<li><a href="' . $topic('views-and-opens') . '">Views &amp; opens</a></li>
<li><a href="' . $topic('bounce-rate') . '">Bounce rate</a></li>
<li><a href="' . $topic('retention') . '">Retention</a> and <a href="' . $topic('drop-off') . '">Drop-off</a></li>
</ul>
<p>Each page is short on purpose.</p>',
    'follow-favorite-library-status' => '<p>Quick map:</p>
<ul>
<li><a href="' . $topic('follow') . '">Follow</a> — keep me with this serial.</li>
<li><a href="' . $topic('favorite') . '">Favorite</a> — personal heart bookmark.</li>
<li><a href="' . $topic('library-status') . '">Library status</a> — organize your shelf.</li>
<li><a href="' . $topic('continue-reading') . '">Continue Reading</a> — resume progress.</li>
</ul>
<p>Mixing these up is the most common reader confusion — and it is normal. Use whichever matches what you meant.</p>',
    'wanderer-and-emberwright' => '<p>Your profile has two paths that never share points:</p>
<ul>
<li><strong>Wanderer</strong> — grows as you read, shelf, rate, join communities, keep reading streaks, and play Weekly Prompts. Tiers climb from Kindling toward Chronicle Keeper.</li>
<li><strong>Emberwright</strong> — grows as you publish and gather an audience. Empty until you light a story; then it climbs the author ladder (Ember Spark → Rising Flame → Established Hearth → Hearthbound → Legend of the Ember).</li>
</ul>
<p><strong>How XP arrives</strong></p>
<p>Actions grant XP with daily caps (so grinding all night does not empty the ladder overnight). Many grants are one-time per chapter, review, or prompt so refreshing a page does not farm points. Daily and weekly <a href="' . $topic('daily-and-weekly-goals') . '">Progress goals</a> pay a small bonus on top of the base action — they do not replace it.</p>
<p>Official Job Board work pays <strong>Wisps</strong>, not XP. Peer jobs settle Embers between members. Community Trust stays a separate citizenship score.</p>
<p>The Paths UI unlocks after a few chapter completes, any published story, or an explicit opt-in — so new accounts are not buried in RPG chrome on day one.</p>
<p>Badges level up in families (bronze through ember metals). Story hero badges celebrate the <em>story</em>; your personal badge wall celebrates <em>you</em>.</p>',
    'tiered-badges' => '<p>Badges come in families. Hit a higher goal and the same badge climbs to a brighter metal — it is not a one-and-done sticker.</p>
<p>Families cover reading habits, publishing milestones, Weekly Prompt participation (responses, votes, streaks, placements), and more. You can pin a few favorites on your profile showcase.</p>
<p>Story hero badges (like Hidden Gem on a story page) celebrate the <em>story</em>. Your personal badge wall celebrates <em>you</em>. Different shelves.</p>',
    'daily-and-weekly-goals' => '<p>On your Profile Progress tab, <strong>Daily</strong> and <strong>Weekly</strong> goals nudge healthy habits. Completing them grants a small XP bonus (on top of the XP you already earn from the action itself).</p>
<p><strong>Typical daily goals</strong> — read a chapter, react in a community, leave a chapter comment, post in a community.</p>
<p><strong>Typical weekly goals</strong> — finish a story, publish a chapter, leave a review, submit a Weekly Prompt response, follow a story.</p>
<p>These are personal Progress goals. The <a href="' . $topic('job-board') . '">Job Board</a> is separate: official callings pay Wisps; peer callings stake Embers. Goals never buy Trust, ratings weight, or organic shelf scores.</p>',
    'what-is-hearthwrite' => '<p>I created HearthWrite as a passion project to foster community. I want Hearthwrite to be a home for everyone. It\'s a place where any author can share any story, and every reader can find the one that fits them.</p>
<p>I\'m not (yet) an author myself, but I\'ve been reading web serials for years, and I\'ve often been disappointed by the platforms that host them. Too often, authors are left without the tools they need to succeed, and readers have to dig to find stories they\'ll love. I wanted to change that.</p>
<p>So I set out on a mission: to build a platform that gives authors everything they need to bring the story of their dreams to life, and to share it with readers who will appreciate the beauty they\'ve put into their worlds.</p>
<p>Whether you\'re here to write, to read, or just to have a look around, I\'m glad you\'re here. I hope you enjoy what I\'ve built. Have a good time!</p>
<h2>What makes HearthWrite different</h2>
<dl class="hw-gb-dl">
<dt>Fair monetization.</dt>
<dd>Authors keep 70% of the ad revenue from the ads on their own chapter pages. On Royal Road and Wattpad, ad revenue goes entirely to the platform.</dd>
<dt>Community crowdfunding for discovery.</dt>
<dd>Love a story? You and other readers can pool Embers to boost its visibility. Your contributions fund a clearly labeled sponsored card in discovery, so readers can lift up the stories they believe in.</dd>
<dt>Atlas map generators in 2D and 3D.</dt>
<dd>Generate Regional Worlds, Cities, Floorplans, Caves, and Solar Systems from a seed, then sculpt, stamp, and label them yourself. Switch any map between a 2D cartography view, a 3D view, and a street-level 3D view, and share a spoiler-safe version with readers that only reveals what they\'ve read so far.</dd>
<dt>Bring your story with you.</dt>
<dd>Import a serial you\'ve already written from Royal Road, Scribble Hub, Wattpad, WebNovel, Tapas, AO3, and more, or bring it in from a URL or a file. We check ownership through unique tokens on your profile so we can keep stolen work to a minimum.</dd>
<dt>The Job Board.</dt>
<dd>Authors can post paid jobs for real help, like beta reads and chapter craft notes, with the Embers held safely until the work is accepted.</dd>
<dt>Protection for your writing.</dt>
<dd>Every chapter carries an invisible watermark tied to the reader who opened it, along with copy deterrence, hidden decoy notices for scrapers, and limits on bulk downloading.</dd>
</dl>',
    'getting-started' => '<p><strong>If you came to read:</strong> open Home, Explore, or Collections; pick a story that fits your mood; and sign in so progress and follows stick to you. Your Library keeps Continue Reading and shelf labels in one place. Rate thoughtfully when a story earns it — that feeds fair discovery.</p>
<p><strong>If you came to write:</strong> open Writing Studio → Create Story (or import). Publish a chapter when you are ready. Early numbers in Studio often look quiet — that is Confidence at work until real readers arrive.</p>
<p><strong>If you came to hang out:</strong> join a Community, skim Social, or try this week’s Weekly Prompt.</p>
<p>When Studio shows N/A, it means “not enough data yet,” not “your story is broken.”</p>',
    'account-settings' => '<p>Everything about your account lives under Settings:</p>
<ul>
<li><strong>Appearance</strong> — how the site looks while you are signed in.</li>
<li><strong>Account</strong> — password and email. Confirm your email if you want to import stories or post peer jobs.</li>
<li><strong>Privacy</strong> — who can see your profile, and whether Explore hides mature or adult titles for you.</li>
<li><strong>Notifications</strong> — what reaches your inbox and email.</li>
<li><strong>Data &amp; safety</strong> — download a copy of your data, pause for a while, or schedule leaving.</li>
</ul>
<p>Public profile cosmetics (banner, theme accents) live on your Profile under Customize Hearth. Studio → Settings simply links you here.</p>',
    'pausing-and-deleting' => '<p><strong>Pause</strong> if you need quiet. Your stories stay online, but discovery promotion and digests calm down until you come back.</p>
<p><strong>Delete</strong> waits about two weeks so you can change your mind. Before it runs, choose what happens to your writing:</p>
<ul>
<li><strong>Keep stories up (recommended)</strong> — readers keep their bookmarks; the byline becomes “Former author.”</li>
<li><strong>Unpublish everything</strong> — stories leave public view before the account goes.</li>
</ul>
<p>You can cancel deletion any time during the waiting period.</p>',
    'privacy-and-content-prefs' => '<p>Choose who can open your public profile: everyone, signed-in members only, or just you. Stories you publish still have their own links.</p>
<p>You can hide reading activity so visitors do not see your continue-reading cues.</p>
<p>Mature and Explicit filters change what Explore suggests for you. Opening a link someone sent you still works — these settings are about browsing comfort, not erasing the web.</p>',
    'notification-preferences' => '<p>Turn categories on or off: new chapters, community replies, reports, Weekly Prompts, badges, Job Board, and a couple of email options.</p>
<p>Change them in Settings or from the Notifications page — they stay in sync. The inbox is where alerts land; Settings is where you decide what is allowed through.</p>',
    'your-profile' => '<p>Your profile is your public hearth: bio, showcase badges, Wanderer and Emberwright seals, and (if you write) the stories you have published.</p>
<p>Customize Hearth lets you tweak banner, accents, and frame. Site-wide color packs live in Settings → Appearance.</p>
<p>Privacy settings can limit who sees the profile shell. Your stories keep their own pages either way.</p>',
    'notifications-inbox' => '<p>The Notifications page is your feed of what happened while you were away — new chapters from followed stories, community replies, Weekly Prompt moments, badges, Job Board updates, and friend or message alerts.</p>
<p>Filter by type, mark everything read when you are caught up, and adjust preferences if it feels noisy. Preferences in Settings stay in sync with this inbox.</p>',
    'member-follows-and-friends' => '<p><strong>Follow member</strong> is one-way — you stay updated on someone without needing their approval. It is separate from following a <em>story</em>.</p>
<p><strong>Friends</strong> are mutual. Send a request from their profile; they accept or decline. Friends can message each other when your DM settings allow it.</p>
<p>See incoming requests on your profile People tab or in Messages.</p>',
    'direct-messages' => '<p>Messages are private threads between you and one other member. Open <strong>Messages</strong> from the Social menu or the chat icon in the header.</p>
<p>Start a chat from someone’s profile with the Message button when their settings allow it.</p>
<p>New message alerts also appear in Notifications — tap through to the thread.</p>',
    'dm-privacy' => '<p>In Settings → Privacy, choose:</p>
<ul>
<li><strong>Everyone signed in</strong> — any member can message you unless you block them</li>
<li><strong>Friends only</strong> — mutual friends can start new threads (default)</li>
<li><strong>Nobody</strong> — no new conversations; existing threads stay readable</li>
</ul>
<p>Blocking always overrides these rules.</p>',
    'blocking-members' => '<p>Block from someone’s profile. Blocked members cannot message you, send friend requests, or post on your guestbook.</p>
<p>Manage your blocked list in Settings → Privacy. Unblock anytime.</p>',
    'finding-stories' => '<p><strong>Home</strong> surfaces Continue Reading, trending heat, genre doorways, Weekly Prompt invitations, and other living rails — a starting hearth, not a full catalog.</p>
<p><strong>Explore</strong> is the toolbox: genre, tags, length, status, ranking lanes (Momentum, Hidden Gem, and friends), plus catalog sorts like title or word count. Use it when you know what you want.</p>
<p><strong>Collections</strong> is the curated room — shelves like Trending, Hidden Gems, Critically Acclaimed, and binge-friendly lists already arranged for you. Leaderboard-style shelves live there too.</p>
<p>Header search is for quick title or author hits. The <a href="' . $topic('social-activity') . '">Social feed</a> is for people and posts, not story discovery.</p>
<p>If a sort name is unfamiliar, open <a href="' . $section('the-lexicon') . '">The Lexicon</a> or <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>.</p>',
    'using-explore' => '<p>Explore filters the public story catalog. Search narrows titles and text; genres, tags, content rating, story status, and length narrow the remaining matches. Open Filters to combine them, then apply your changes.</p>
<h2>Ranking lanes and catalog sorting</h2>
<p>A ranking lane orders eligible matches by a discovery score. Leave Sort by empty to retain that score order. Choosing a catalog sort such as title, word count, or chapter count replaces the ordering; the ascending/descending control changes its direction. A lane is not a guarantee that every matching story has enough evidence to rank.</p>
<h2>What the lanes measure</h2>
<ul>
<li><strong>Trending:</strong> Momentum from the last seven days of reader activity: chapter opens, unique readers, completions, follows, and reviews. Publishing a chapter does not itself supply that activity.</li>
<li><strong>Consistently Updated:</strong> update recency combined with recent reading and completion activity relative to audience size. It does not measure whether the author follows a regular publishing schedule.</li>
<li><strong>Hidden Gems:</strong> ratings and early retention with a smaller-reach boost. Very small samples reduce the score; being obscure alone is not enough.</li>
<li><strong>Bingeable:</strong> how many chapters readers finish in a sitting, story completion, and whether readers continue past the opening chapters. It is not a word-count filter.</li>
<li><strong>Critically Acclaimed:</strong> ratings and recommendations, with sample checks. Use it to compare reception rather than recent traffic.</li>
<li><strong>Popular:</strong> readership and reception across a broader audience, with rating-count checks. It answers a different question from this week’s Momentum.</li>
</ul>
<h2>When a story is missing</h2>
<p>Clear filters to check whether a genre, length, status, or content-rating choice excluded it. Your mature/adult preferences in Settings can also limit results. A new story may be public but still lack the reader evidence needed for a ranked lane. See <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a> for each score’s inputs and eligibility rules.</p>',
    'using-collections' => '<p>Collections is a set of preselected catalog shelves. Unlike Explore, it starts with a shelf’s ranking criteria rather than your own filters. Open a shelf’s See all link when available to browse more than the titles shown on the hub.</p>
<p>Shelves refresh on a <a href="' . $topic('snapshots') . '">snapshot</a> schedule, so they can lag a little behind a brand-new chapter. That keeps browsing fast and fair.</p>
<p>Handy shelf → score map:</p>
<ul>
<li>Trending → <a href="' . $topic('what-is-momentum') . '">Momentum</a></li>
<li>Popular → <a href="' . $topic('popular') . '">Popular</a></li>
<li>Hidden Gems → <a href="' . $topic('hidden-gem') . '">Hidden Gem</a></li>
<li>Bingeable → <a href="' . $topic('bingeable') . '">Bingeable</a></li>
<li>Critically Acclaimed → <a href="' . $topic('critically-acclaimed') . '">Critically Acclaimed</a></li>
<li>Consistently Updated → <a href="' . $topic('consistency') . '">Consistently Updated</a></li>
<li>New &amp; Noteworthy → <a href="' . $topic('new-noteworthy') . '">New &amp; Noteworthy</a></li>
<li>Strongest Fans → <a href="' . $topic('strongest-fans') . '">Strongest Fans</a></li>
<li>Most Readers / Most Views / Highest Rated / Most Followed / Most Recommended — ordered by the named readership, reception, or follow measure rather than Momentum</li>
<li>Most Boosted — paid Embers, not organic heat</li>
</ul>
<p>Leaderboard-style shelves live here too — there is no separate Rankings page. Explore filters the same score family with more precision. Full criteria: <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>.</p>',
    'using-rankings' => '<p>Ranked shelves on Collections answer one question at a time — Trending, Popular, Hidden Gems, Consistently Updated, New &amp; Noteworthy, and the rest.</p>
<p>They use the same snapshot scores as Explore lanes. Browse moods on Collections; filter precisely on Explore. Scores stay quiet early on purpose (<a href="' . $topic('confidence') . '">Confidence</a>), and shelves rebuild on a clock (<a href="' . $topic('snapshots') . '">Snapshots</a>).</p>
<p>Deep dive: <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>.</p>',
    'reading-a-story' => '<p>A story page shows the cover, synopsis, public rating, chapter list, reviews, Art (when the author shares it), and community tabs.</p>
<p>Open a chapter to enter the reader — that is where you like chapters, leave chapter discussion, and adjust reading comfort (font size, theme, and so on). Progress is remembered for Continue Reading when you are signed in (or via a guest key until you merge into an account).</p>
<p>When you rate a story you can score overall quality plus categories like characters, world, writing, and pacing, plus a recommend mark. Early reviews matter, but the site does not let a tiny sample pretend to be final judgment — see <a href="' . $topic('how-ratings-work') . '">How Ratings Work</a>.</p>
<p>Follow keeps you with the serial. Favorite is a personal heart. Library status organizes <em>your</em> shelf. Chapter likes celebrate a single chapter. Different buttons, different jobs.</p>',
    'continue-reading-and-library' => '<p>Use Want to Read on a story card to save a book for later. In Library, change its reading status or put it in a custom list. These are personal organization tools; saving a story does not subscribe you to its chapter notifications.</p>
<h2>Resume reading</h2>
<p>Continue Reading uses remembered chapter progress, not the last story you added to a list. Open its resume action to return to the reader. Sign in to keep your account’s progress available across devices; a guest’s remembered progress stays associated with the guest browser until it is merged into an account.</p>
<h2>Follow, Favorite, and Library</h2>
<p>Follow subscribes you to the serial’s updates. Favorite marks a story you like. A Library status records your own reading plan. You can use these independently. Profile privacy can hide reading activity from visitors without removing entries from your own Library.</p>',
    'ratings-and-reviews' => '<p>On a story page, open the review tools to leave:</p>
<ul>
<li><strong>Overall</strong> stars (1–5) — required for your rating to count toward the public score.</li>
<li>Optional category stars — story, characters, worldbuilding, writing, pacing.</li>
<li><strong>Recommend?</strong> — yes or no; this feeds Critically Acclaimed.</li>
<li>Optional written review — other readers can mark it helpful.</li>
</ul>
<p>You get one review per story; editing replaces the previous version. Guests can rate while browsing; signing in merges that progress into your account.</p>
<p>The public score on the story is a <em>weighted, sample-aware</em> roll-up — not a raw average. Progress in the story, review quality, Commons Trust, and anti-spam checks all shape how much your review moves the needle. Full walkthrough: <a href="' . $topic('how-ratings-work') . '">How Ratings Work</a>.</p>
<p>Authors see counts, averages, recommend trends, and Fan Score context under Studio → Reception.</p>',
    'authors-almanac' => '<p>The public Guidebook explains the whole site. The <strong>Author’s Almanac</strong> sits inside Writing Studio and keeps author-focused definitions close while you work.</p>
<p>Two shelves inside it:</p>
<ul>
<li><strong>Analytics Pulse</strong> — what Fan Score, Momentum, Retention, and friends mean.</li>
<li><strong>Studio Desk</strong> — create, import, schedule, and manage.</li>
</ul>
<p>On Analytics charts, dotted terms open the matching Almanac page. Reader how-tos stay in the main Guidebook on purpose.</p>',
    'fan-score' => '<p><strong>Fan Score</strong> asks: how devoted is this story’s audience? It is a 0–100 number in Writing Studio — not star ratings, and not the Dedication badge next to a commenter’s name.</p>
<p><strong>What blends into it</strong></p>
<ul>
<li><a href="' . $topic('fan-loyalty') . '">Fan Loyalty</a> — do readers stay and finish?</li>
<li><a href="' . $topic('fan-strength') . '">Fan Strength</a> — when people show up, how hard do they commit?</li>
<li>Community energy around the story</li>
<li><a href="' . $topic('strong-fan-share') . '">Strong-fan share</a> — what portion of readers clear a higher commitment bar</li>
</ul>
<p>Bands like Emerging or Devoted are friendly labels on that number. Small audiences keep the score soft so a couple of superfans cannot look like a movement yet. Open Reception for the live breakdown.</p>',
    'fan-loyalty' => '<p><strong>Fan Loyalty</strong> is about stickiness — completion, time spent, and whether people keep showing up after they follow.</p>
<p>It feeds Fan Score. With a tiny audience it stays soft so a couple of superfans cannot make the story look like a movement yet.</p>',
    'fan-strength' => '<p><strong>Fan Strength</strong> looks at intensity: follow rate, reviews, completion, ratings, time spent — relative to how big the crowd is.</p>
<p>High strength with low reach means a fierce core. Low strength with high reach means many light browsers. It is another ingredient in Fan Score.</p>',
    'strong-fan-share' => '<p><strong>Strong-fan share</strong> is simply: among people who found you, how many cleared the “strong fan” bar?</p>
<p>Until you have roughly ten unique readers, Studio may show N/A. Grow the room first — density on an empty floor is not a useful signal.</p>',
    'dedication' => '<p><strong>Dedication</strong> shows how invested a particular reader is in your particular story. You will see it next to names in the story community and chapter discussion.</p>
<p>Tiers climb from New Reader through Kindling, Ember, Hearthbound, and Chronicle.</p>
<p>Use it to recognize regulars. For the story-wide devotion number, use Fan Score in Analytics instead.</p>',
    'momentum' => '<p><strong>Momentum</strong> measures recent reading activity over the last seven days: chapter opens, distinct chapter readers, completions, follows, and reviews. Returning readers count in the recent-reader measure; it is not limited to people discovering the story for the first time.</p>
<p>The score falls when that recent activity falls, even if lifetime views are high. Recent-reader Confidence reduces it when there is little evidence. Publishing a chapter or setting a release rhythm does not itself add reader activity, and a positive score does not guarantee a Trending placement.</p>
<p>In Studio Analytics, compare the selected story’s recent opens and completions with its release dates before treating a low number as a publishing failure. Popular measures broader reach and reception. Consistently Updated combines update recency with ongoing reading activity; it does not measure publishing cadence.</p>',
    'retention' => '<p><strong>Retention</strong> asks whether people continue past the early chapters — for example, how many who start reach chapter three.</p>
<p>Soft retention with high bounce usually means the opening needs love: clarity, hook, pacing. It is not a shelf ranking problem.</p>
<p>Drop-off tells you <em>where</em> people leave mid-chapter; Retention tells you whether they stay in the serial at all.</p>',
    'drop-off' => '<p><strong>Drop-off</strong> points at chapters where people exit before finishing.</p>
<p>Use it to spot length spikes, confusing turns, or openings that lose people mid-page. Pair it with Retention for the bigger “do they stay with the serial?” story.</p>',
    'bingeable' => '<p><strong>Bingeable</strong> celebrates session depth — how many chapters people read in a sitting, whether they finish the story, and early stickiness (for example, reaching chapter three).</p>
<p><strong>What feeds it (in plain terms)</strong></p>
<ul>
<li>Average chapters per reading session (the biggest slice)</li>
<li>Story completion rate</li>
<li>Early retention past the opening chapters</li>
</ul>
<p>It is not fame. A beloved short serial can score well here with a modest audience. Thin data stays muted (Confidence) until more unique readers arrive. Collections and Explore surface it; Retention shows the reading behavior underneath.</p>',
    'story-health' => '<p><strong>Story Health</strong> is the Overview pulse: Momentum, Retention, Fan Score, and publishing checklist items (cover, blurb, cadence) rolled into a readable status.</p>
<p>Follow the next-action hint when Health is soft. It is guidance for you — not a public shelf score readers browse, and not something money can buy.</p>',
    'popular' => '<p><strong>Popular</strong> blends readership, follows, and ratings, generally comparing a story with the rest of the catalog. Reach and follows together contribute more than ratings; a high score does not guarantee strong ratings.</p>
<p><strong>What feeds it</strong></p>
<ul>
<li>Unique reader reach (biggest slice)</li>
<li>Follows</li>
<li>Rating quality — the public rating score tempered by how many ratings exist</li>
<li>A smaller contribution from the star score, scaled by the number of ratings</li>
</ul>
<p>When catalog comparisons are unavailable, a fallback calculation uses the same kinds of ingredients. The homepage Most Popular rail normally requires at least 25 unique readers and five ratings, with an exception for classics; it also requires a score above zero. Other shelves may have different rules. Popularity refreshes with homepage and Collections snapshots, so it can lag behind reading activity.</p>',
    'hidden-gem' => '<p><strong>Hidden Gem</strong> combines ratings, early retention, and a boost for smaller readership. It is a discovery signal, not a guarantee that every listed story is highly rated or little-known.</p>
<p><strong>What feeds it</strong></p>
<ul>
<li>Public rating quality</li>
<li>Early retention, measured by readers reaching chapter three</li>
<li>A smaller-reach boost that fades as lifetime unique readers grow</li>
</ul>
<p>The smaller-reach boost reaches zero at 5,000 lifetime unique readers; it is not a cutoff for the whole score. Audience Confidence also scales the score down for small readership, so a story can have a smaller-reach boost and still be muted. A positive score alone does not promise a shelf placement.</p>',
    'confidence' => '<p><strong>Confidence</strong> reduces certain scores when there is little readership data. It scales a score gradually rather than holding it at zero until a fixed audience arrives.</p>
<p>Discovery uses two readership measures:</p>
<ul>
<li><strong>Audience confidence</strong> — lifetime unique readers compared with a site readership benchmark. It scales Hidden Gem and Bingeable.</li>
<li><strong>Recent-activity confidence</strong> — distinct chapter readers in the last seven days compared with a recent-readership benchmark. It scales Momentum, including when those readers have visited before.</li>
</ul>
<p>When a site benchmark is unavailable, the site uses a fallback based on the story’s own reader count. Popular uses separate rating-count checks, and Fan Score has its own ingredients. A low score can have several causes; Confidence is not the only explanation.</p>',
    'snapshots' => '<p><strong>Snapshots</strong> are scheduled rebuilds of homepage and Collections shelves. They keep browsing fast and stop the catalog from re-querying every counter on every page view.</p>
<p>If a shelf looks unchanged right after you publish, give it a refresh cycle. Story scores still update in the background as people read; the pretty lists catch up on their own clock. Explore lanes generally read live score meta with your filters — they can feel fresher than a snapshot shelf.</p>',
    'collections' => '<p>Handy map:</p>
<ul>
<li>Trending → Momentum</li>
<li>Popular → Popular</li>
<li>Hidden Gems → Hidden Gem</li>
<li>Bingeable → Bingeable</li>
<li>Critically Acclaimed → Critically Acclaimed</li>
<li>Consistently Updated → Consistently Updated (update recency + recent activity, not cadence)</li>
<li>New &amp; Noteworthy → New &amp; Noteworthy</li>
<li>Strongest Fans → Strongest Fans</li>
<li>Most Boosted → paid Embers</li>
</ul>
<p>Explore lanes and ranked shelves read the same family. One language across the site. Process deep-dive: <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a>.</p>',
    'discovery-and-shelves' => '<p>In everyday language:</p>
<ol>
<li>People read, follow, rate, recommend, and finish chapters.</li>
<li>Those actions refresh story scores like Momentum, Hidden Gem, Bingeable, Critically Acclaimed, Consistently Updated, New &amp; Noteworthy, Strongest Fans, and Popular — each with its own ingredients and Confidence damping.</li>
<li>Scheduled snapshot jobs rebuild homepage and Collections shelves from those scores (and apply eligibility gates so low-evidence stories stay off primary rails).</li>
<li>Explore lanes read the same numbers with filters you choose — they do not invent a second ranking system.</li>
</ol>
<p>Ratings have their own path into that world — see <a href="' . $topic('how-ratings-work') . '">How Ratings Work</a>. Lexicon words are just friendly names for the same ideas. The Guidebook article <a href="' . $topic('how-discovery-decides') . '">How Discovery Decides</a> is the public deep-dive.</p>',
    'creating-a-story' => '<p>Write opens Create Story if you have not created a story yet; once you have one, it opens Writing Studio. Create Story saves the public identity of the serial: title, synopsis, cover, genres, tags, and content rating. It does not publish a chapter for you.</p>
<h2>Before readers can find it</h2>
<p>Story readiness requires a title and synopsis. Discovery also needs a cover, a content rating, and at least one live chapter with a body. Draft chapters do not satisfy that requirement. Check the story’s publishing checklist for missing fields and trust checks instead of assuming that saving the form makes it discoverable.</p>
<h2>What to do after creation</h2>
<p>Open Manage from Studio’s story list. Add a chapter on Story Home, write it, and confirm the save indicator before publishing or scheduling it. Use Story details to change the synopsis or cover later without recreating the story.</p>',
    'importing-a-story' => '<p>Import helps you move a serial you already wrote elsewhere into HearthWrite.</p>
<p>URL import has dedicated adapters for Royal Road, Scribble Hub, Archive of Our Own, Wattpad, Inkitt, Tapas novels, FanFiction.net, WebNovel, SpaceBattles, and Sufficient Velocity. Patreon and locked “Read more” pages usually need export or paste — HearthWrite will say so instead of silently importing a teaser.</p>
<p>Review the imported chapter titles, order, and text before committing. You must attest that you have the rights to the work. Confirm your email in Settings first — imports need a verified address.</p>
<p>Imported chapters are drafts. Complete any ownership verification prompted by the site before publishing them; a successful import alone does not publish them.</p>',
    'originality' => '<p>Hearthwrite treats originality as infrastructure — not marketing copy. Readers need to trust that published work belongs to the person claiming it.</p>
<ul>
<li><strong>Certified import</strong> — Dedicated URL adapters (Royal Road, Scribble Hub, AO3, Wattpad, and more) ask you to verify ownership before discovery treats the story as settled. Patreon and locked pages need export or paste.</li>
<li><strong>Fingerprints</strong> — duplicate or stolen-work signals can pause discovery until the conflict is resolved.</li>
<li><strong>Publish gates</strong> — young accounts and unfinished trust checks may block or warn before a hard launch push.</li>
</ul>
<p>Manage’s launch checklist surfaces trust gates for each story. The public <a href="' . esc_url(home_url('/originality/')) . '">Originality &amp; Import</a> page summarizes the same rules for visitors.</p>',
    'creating-and-scheduling-chapters' => '<h2>Draft and save</h2><p>Add chapter on Story Home creates a draft. Select it or choose Open in editor to write. Changes save while you work; wait for the save indicator to confirm them before leaving. A failed save is not a published change.</p>
<h2>Choose a release</h2><p>Publish releases a ready chapter now. Set a date on its release control in Story Home for an individual future release. Release rhythm configures recurring releases; review the proposed dates before applying them. A chapter needs a title and body, and publishing checks may require additional story or account readiness.</p>
<h2>Structure is not a release schedule</h2><p>Drag a chapter handle to change its order or move it into a volume or arc, including an empty group. The shaded row half marks before or after; a highlighted group heading means membership in that group. Moving a chapter does not change its manuscript or release date.</p>
<p>Publishing regularly does not itself generate Momentum. That score measures recent reader activity; Consistently Updated also includes reading activity, not a cadence streak.</p>',
    'managing-a-story' => '<h2>Choose the right workspace</h2>
<p>Every Story Editor tab includes a quick guide modal on first visit (reopen anytime with the <strong>?</strong> button in the top bar).</p>
<ul><li><strong>Home and Outline:</strong> organize chapters into volumes and arcs. Drag chapter handles onto a group heading to move into that group, even if it has no chapters. Review real Chapter Word Rhythm, Plot Thread Weave, and Compact/Medium/Large card scales.</li>
<li><strong>Write (Manuscript):</strong> write chapter text on a full-width canvas with Word/Docs-style formatting — headings (H1–H4), bold, italic, underline, strikethrough, superscript, subscript, inline code, warm highlights, alignment, block indentation, lists, quotes, scene breaks, typographic symbols, and the <strong>Aa</strong> typography menu (font family, size, line spacing, and book first-line indent). Use <code>@</code> mentions to link Story Bible entries, Find &amp; Replace, Typewriter mode, Focus mode, and Chapter/Reference/Snapshots in the right sidebar.</li>
<li><strong>Pieces (Story Bible):</strong> selecting any character, location, plot thread, or world entry opens a finished read-only sheet first. Click <strong>Edit</strong> to modify traits, portraits, custom fields, or relationships. Switch between List, Relationship Web, and Cross-Ref Audit, or filter by category.</li>
<li><strong>Index:</strong> keep Characters, Places, and Notes, or add a typed custom category such as Heroes. Category membership organizes existing records; removing a category does not delete its records.</li></ul>
<h2>Chronology and the Book Pacing Map</h2>
<p>In Timeline, add a point for one moment or a span for an interval on the story-relative T0–T100 axis. Drag an event to change its time or lane; drag a span’s ends to resize it. Add row makes a typed Index category that can serve as its own lane alongside Characters, Places, and Notes.</p>
<p>The Book Pacing Map plots event starts and their density, not chapter release dates. In Chapter or Micro zoom, drag its viewport window to move through the book. Link events to chapters to anchor chapter ticks, and use Triggers event or Follows event in the inspector to record causal order.</p>
<h2>Build an Atlas map &amp; Submap family trees</h2>
<p>New Map offers Image Upload (JPG, PNG, or WebP up to 5 MB), Floorplan, City &amp; Transit, Regional World, Dungeon/Cavern, and Orbital/Star Sector. Maps are organized in a collapsible <strong>Map Family Tree</strong> in the left rail, matching your Manuscript structure.</p>
<p>To create a nested submap on any parent map, use <strong>+ Submap</strong> in the toolbar or map tree, or <strong>right-click any spot on the map</strong> (or hover a spot and press <strong>M</strong>) to drop a linked portal pin and immediately generate a City, Floorplan, or other child map at that exact location. Use breadcrumbs or the Map Family Tree to jump between parent and child maps.</p>
<p>In Edit mode, sculpt terrain or place roads, walls, buildings, and stamps in 2D, inspect in 3D, or toggle Studio Tools for layer visibility and opacity. Link pins to Index places so Timeline events placed there appear on the map.</p>
<h2>Temporal Mode</h2>
<p>Turn on Temporal for a map to play or scrub T0–T100, or select an event dot to jump to its time. In a marker’s Temporal State, set inclusive lifespan bounds. At the selected time, move the marker or change its keyframe colour, label, or visibility, then select Save Keyframe before seeking again. A marker holds up to 24 removable keyframes; pins glide between saved positions, while regions change at the saved times.</p>
<p>Choose a character to trace their linked events up to the playhead, using the pin’s position at each event. Compare holds the current time as T1 and draws dashed ghosts while you scrub T2. On desktop, Split shows Atlas and Timeline together with one playhead.</p>
<h2>Continuity Radar</h2>
<p>Open Continuity in the Timeline or Map inspector. It flags overlapping events that link the same character at different places, events that start outside a linked marker’s lifespan, causes that start after their effects, and events placed at an Index location with no pin on any map. Select a finding to open its event or marker and move the playhead to the relevant tick. These checks use saved links and times, not chapter text, and never change your records.</p>
<h2>Changes that affect readers</h2><p>Planning records and maps are author-only. Change the public synopsis and cover in Story details; manage actual release dates in Home or Release rhythm. Confirm saves before leaving. Analytics and Community remain separate Studio sections.</p>',
    'author-dashboard' => '<p>Writing Studio separates account-wide work from an individual story. Stories lists your serials; Manage opens one story’s writing and planning desk. Analytics requires a selected story, while Community handles your community memberships and story discussion boards.</p>
<h2>Settings shortcuts</h2><p>Click an Account or Studio settings row to open that feature. Customize Profile opens the public author-profile editor. Changing profile settings does not change a story’s synopsis, cover, or chapter release dates.</p>
<h2>Reading the dashboard</h2><p>N/A means the dashboard has no calibrated value to show, not a score of zero. Small audiences can leave metrics incomplete even when people are reading. Public discovery shelves use their own ranking and eligibility rules; an author progression tier is not a paid or guaranteed shelf placement.</p>',
    'understanding-analytics' => '<p>Choose a story in Analytics, then use its five tabs:</p>
<ul>
<li><strong>Overview</strong> — Story Health, Momentum, Fan Score, a few key numbers, one chart, one suggested next step.</li>
<li><strong>Audience</strong> — who is here (followers, new versus returning).</li>
<li><strong>Retention</strong> — where readers stick with the story, drop off, or return.</li>
<li><strong>Chapters</strong> — chapter-by-chapter opens, completion, drop-off, and engagement.</li>
<li><strong>Reception</strong> — ratings, reviews, engagement, Fan Score breakdown.</li>
</ul>
<p>Hover a dotted term for a short explanation; click it for its Almanac definition. Small samples can limit what the charts show.</p>',
    'supporting-authors' => '<p>Ways to support writers on HearthWrite:</p>
<ul>
<li><strong>Read, follow, rate, and review</strong> — still the strongest organic help.</li>
<li><strong>Embers</strong> — hard currency from your Wallet for tips and marketplace spend when those tools are available on a story or author.</li>
<li><strong>External tip links</strong> — some authors still share an off-site support link on their story.</li>
<li><strong>Job Board</strong> — peer callings stake Embers for concrete help (feedback, promo swaps, and similar).</li>
</ul>
<p>Embers and Wisps never buy Trust, XP tiers, Weekly Prompt votes, review weight, or organic discovery scores. Soft Wisps can only buy optional visibility overlays and cosmetics — not a place on Trending.</p>
<p>Premium membership and paid chapters are expanding; when a gate exists on a chapter, the reader UI will say so clearly.</p>
<aside class="hw-gb-note"><p><strong>Fan fiction.</strong> Fan fiction is excluded from HearthWrite’s monetization scheme because authors do not hold full commercial rights to the material.</p></aside>',
    'embers-and-hearthcoin' => '<p><strong>Embers</strong> are HearthWrite’s hard currency. You buy them with real money and spend them on tips, Jobs stakes, ad marketplace placements, and other cash-backed features as they open.</p>
<p>They are separate from <strong>Wisps</strong>, the soft currency you earn by reading and showing up. Neither currency buys rankings, Trust, review weight, or organic discovery.</p>
<p>Peer Embers transfers may include a small platform fee so the recipient receives a little less than you send. Manage balances in Wallet.</p>',
    'wisps' => '<p><strong>Wisps</strong> are HearthWrite’s soft currency. You earn them by reading, visiting, Progress habits, and official Job Board callings — up to a daily earn room shown in your Wallet.</p>
<p>Spend Wisps on overlay visibility boosts (never organic rankings) or cosmetics, or send them to another member with no platform fee. Transfers are final, so confirm the username before you send.</p>
<ul>
<li>Open chapters and keep reading to earn</li>
<li>Check your daily earn room on Wallet → Balances</li>
<li>Use soft boosts or peer sends from Wallet → Send</li>
</ul>
<p>Want the hard currency for marketplace spend? That is <a href="' . esc_url($topic('embers-and-hearthcoin')) . '">Embers</a>.</p>',
    'community-features' => '<p>Communities are where conversation lives.</p>
<ul>
<li><strong>Story communities</strong> — topics, replies, votes, and reactions tied to a serial. Next to names you will see <a href="' . $topic('dedication') . '">Dedication</a> for that reader on that story.</li>
<li><strong>First-class clubs</strong> on the Communities hub — genre hearths and member clubs with Discussion, Prompts, and Events tabs. Join to see room posts in your Social feed.</li>
<li><strong>Chapter Discussion</strong> — lighter, chapter-local chat while you read (see its own page).</li>
</ul>
<p>Roles matter in clubs: owners and moderators can keep rooms healthy (timeouts, deleting posts). Authors handle reports from Studio → Community for their story boards.</p>
<p>Votes and thoughtful participation feed <a href="' . $topic('commons-trust') . '">Commons Trust</a>. Want people and posts in one stream? That is <a href="' . $topic('social-activity') . '">Social</a>. Want a weekly writing challenge? <a href="' . $topic('weekly-prompt') . '">Weekly Prompts</a>.</p>',
    'social-activity' => '<p><strong>Social</strong> is the activity hearth at Social in the nav — posts from members you follow, communities you joined, and a For You mix when the site has enough signal.</p>
<p>Tabs typically include For You, Following, and Communities. Clicking a post opens a focus view with comments and appreciations (the ember react). Member follows are one-way; Friends are mutual and unlock easier messaging when privacy allows.</p>
<p>Social is for people and posts. Story discovery still lives on Home, Explore, and Collections. Side nav keeps Communities, Messages, and Profile one hop away.</p>
<p>Create a community from the Communities hub when you want a lasting club — story discussion boards remain available on each serial for chapter-by-chapter talk.</p>',
    'weekly-prompt' => '<p>Every week there is a fresh invitation on Weekly Prompts. Write a response, submit when you are ready, then spend your votes cheering other writers.</p>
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
    'job-board' => '<p>The Job Board (also called Callings) is where people post short favors — feedback, promo swaps, and similar help — and others claim them.</p>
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
    'chapter-discussion' => '<p>While reading, Chapter Discussion lets you react in the moment — comments, votes, and light reactions tied to that chapter.</p>
<p>Leaving a chapter comment can count toward daily Progress goals and Wanderer XP. Comment upvotes are conversation feedback; they do not feed Commons Trust (community and review votes do).</p>
<p>For longer threads about the whole serial, use the story’s Community tab. For clubs and genre rooms, use <a href="' . $topic('community-features') . '">Communities</a>. Same hearth, different rooms.</p>',
    'reporting-content' => '<p>If something breaks the rules — spam, harassment, stolen work, unsafe media — use the Report control on the post, review, Weekly Prompt entry, or job.</p>
<p>Reports land in the operator moderation queue along with automated screening hits (covers, avatars, art) and pattern flags (promo floods, star-solicitation spam). Phase 1 is a flat report weight: every sincere report counts; there is no “super reporter” override yet.</p>
<p>You will not see a public courtroom. Moderators review privately. Blocking a member (Settings → Privacy) stops DMs, friend requests, and guestbook contact immediately while reports are handled.</p>
<p>Authors can also manage story-community reports from Studio → Community.</p>',
];
};
