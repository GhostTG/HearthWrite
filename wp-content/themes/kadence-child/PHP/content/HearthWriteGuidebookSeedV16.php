<?php
/**
 * Guidebook v16 — Comprehensive, mechanism-accurate article bodies.
 *
 * Covers concrete inner workings across Studio (Solo Studio, Craft Studies, Story Manager,
 * Atlas, Anti-Piracy), Jobs Board (escrow, standing, disputes, quarantine), Social
 * (Communities, Feed, Follows/Friends/DMs/Blocking, Weekly Prompts, Chapter Discussion),
 * Progression (Hearthside/Hearthwright XP, Seals, Streaks & Graces), and Monetization
 * (Embers, Wisps, Tips, Boosts, Cosmetics, Payouts).
 *
 * @package Kadence_Child
 */
if (!defined('ABSPATH')) {
    exit;
}

return static function (callable $topic, callable $section): array {
    return [

        /* ==================================================================
         * THE COMMONS — JOBS BOARD, TRUST, COMMUNITIES, SOCIAL, DMS, PROMPTS
         * ================================================================== */

        'job-board' => '
<p>The <strong>Job Board</strong> (also called <strong>Callings</strong>) connects writers and readers for concrete, scoped craft tasks—such as beta reads, chapter feedback, shelf shares, and welcoming new members—with clear verification rules and escrow protection.</p>

<h2>Two kinds of jobs</h2>
<ul>
<li><strong>Official Jobs (Platform):</strong> Seven built-in tasks maintained by HearthWrite (reading, chapter notes, community replies, follows, Weekly Prompt entries, and publishing chapters). They verify automatically when you complete the action and pay <strong>Wisps</strong> (10–80 Wisps each, capped at <strong>150 Wisps per week</strong>).</li>
<li><strong>Peer Jobs (Community):</strong> Posted by authors and community members using four structured templates: <strong>Beta Read</strong>, <strong>Chapter Feedback</strong>, <strong>Welcome Member</strong>, and <strong>Shelf Share</strong>. Peer jobs pay in hard <strong>Embers</strong> (100 Embers ≈ $1.00) held in escrow.</li>
</ul>
<p><strong>What is banned:</strong> Requiring public star ratings, public story-page reviews, or engagement farming (paid comments, votes, or follows) is strictly prohibited.</p>

<h2>How a Peer Job transaction works (step by step)</h2>
<ol>
<li><strong>Posting &amp; eligibility:</strong> To post a peer job, you need a verified email, an account at least <strong>7 days old</strong>, and clean poster standing. You set a title (4+ characters), a clear brief (12+ characters), the number of slots, and a reward of <strong>5 to 200 Embers per slot</strong>. Posters have budget limits of <strong>500 Embers per day</strong> and <strong>2,000 Embers per week</strong>. Jobs stay open for <strong>14 days</strong>.</li>
<li><strong>Escrow hold &amp; listing fee:</strong> When you publish the job, HearthWrite immediately locks <code>reward × slots</code> from your Ember balance into escrow, plus a non-refundable <strong>2-Ember listing fee</strong>. You cannot spend escrowed Embers elsewhere while the job is active.</li>
<li><strong>Claiming a slot:</strong> Eligible members claim an open slot directly (there is no bidding or separate application queue). Claiming a job paying 5+ Embers requires a verified email and a 7-day account age. You cannot claim your own job.</li>
<li><strong>Discovery Score Quarantine:</strong> The moment a claim opens—and for <strong>24 hours after</strong> it settles—any reads or reviews by the claimer on that story are automatically quarantined from organic discovery rankings and public weighted ratings. Paid jobs can never buy rank.</li>
<li><strong>Submitting work:</strong> The claimer delivers their feedback or proof of completion (minimum <strong>40 characters</strong> of evidence). The claim moves to <em>Pending Settlement</em> and starts a <strong>72-hour review clock</strong>.</li>
<li><strong>Approval, auto-release &amp; payout split:</strong> If the poster clicks <strong>Accept</strong>—or if <strong>72 hours pass with no response</strong>—escrow releases automatically (<em>silence pays the claimer</em>). The claimer receives <strong>85%</strong> of the slot reward in hard Embers, and HearthWrite retains a <strong>15% platform fee</strong>.</li>
</ol>

<h2>Rejections, cancellations &amp; disputes</h2>
<ul>
<li><strong>Rejecting a submission:</strong> Posters must pick one of four structured reasons (<em>off-topic</em>, <em>below minimum length</em>, <em>wrong scope</em>, or <em>abuse/spam</em>). A rejection refunds that slot’s Embers back to the poster, reopens the slot, and records a rejection on both the poster’s and claimer’s standing counters.</li>
<li><strong>Cancelling an open job:</strong> Cancelling refunds all <em>unclaimed</em> slots back to the poster. Slots that are already claimed or awaiting review keep their escrowed funds and continue to settlement. The 2-Ember listing fee is never refunded.</li>
<li><strong>Disputes:</strong> Either party can open a dispute on a rejected, pending, or settled claim (<em>unfair rejection</em>, <em>non-payment</em>, <em>abuse</em>, or <em>other</em>). If a claim stays stuck more than <strong>24 hours past</strong> its 72-hour deadline, the system opens a non-payment dispute automatically. Staff can force-pay the claimer, force-refund the poster, dismiss, or apply standing sanctions.</li>
<li><strong>Reciprocal collusion guard:</strong> To prevent circular Ember farming, the system blocks settlement if the exact same pair of users have already settled <strong>2 or more</strong> mutual payouts within a rolling <strong>14-day window</strong>.</li>
</ul>

<h2>Trust, standing &amp; slot limits</h2>
<p>Your automated Job Board limits scale with your <a href="' . $topic('commons-trust') . '">Community Trust</a> (earned through helpful participation across Communities, comments, and reviews) and your Job Board accept/reject ratio:</p>
<ul>
<li><strong>Max slots per posted job:</strong> Starts at <strong>5 slots</strong>, rising to <strong>6</strong> at 100 Trust and <strong>8</strong> at 300 Trust (hard cap 10). High poster rejection rates throttle your cap down (3 slots at 20%+ rejects, 2 at 30%+, 1 at 45%+). Posters with <strong>55%+ rejections</strong> across 8 or more decisions are blocked from posting.</li>
<li><strong>Active concurrent claims:</strong> Starts at <strong>2 active jobs</strong> at once, rising by +1 at 50, 200, and 500 Trust (up to <strong>5</strong>). High claimer rejection rates reduce your cap down to 1–2.</li>
<li><strong>Daily claim limit:</strong> Starts at <strong>5 claims/day</strong>, rising to <strong>8</strong> at 100 Trust and <strong>10</strong> at 300 Trust (capped at 3 if your reject rate reaches 40%+).</li>
<li><strong>Showing your craft:</strong> While <a href="' . $topic('solo-studio-and-craft-studies') . '">Craft Studies</a> and Solo Studio do not directly change automated Job Board numbers, toggling your verified <strong>Hexagon Craft Proof seals</strong> public on your profile lets posters verify your editing, continuity, and dialogue skill at a glance.</li>
</ul>
<p>Completing your first settled Peer Job as a poster and your first as a claimer each grant a one-time <strong>+25 Hearthwright (Author) XP</strong> bonus.</p>',

        'commons-trust' => '
<p><strong>Community Trust</strong> (also called Commons Trust) measures how constructively you participate across HearthWrite. Unlike XP or cosmetics, Trust controls real platform guardrails—such as Job Board slot limits and review weight.</p>

<h2>What builds Community Trust</h2>
<ul>
<li><strong>Community posts &amp; replies:</strong> Net helpful upvotes on discussions and replies inside <a href="' . $topic('community-features') . '">Communities</a>.</li>
<li><strong>Chapter comments:</strong> Net upvotes on chapter and inline paragraph comments (weighted 2×).</li>
<li><strong>Reviews &amp; suggestions:</strong> Helpful votes on story reviews and constructive suggestions.</li>
<li><strong>Consistency &amp; participation:</strong> Account standing and steady non-spam participation.</li>
</ul>
<p>Trust is tracked per scope and globally (clamped between <strong>0 and 5,000</strong>).</p>

<h2>What Community Trust actually affects</h2>
<ul>
<li><strong>Job Board capacity:</strong> Higher Trust expands your maximum slots per posted job (5 → 8+), concurrent active claims (2 → 5), and daily claim cap (5 → 10).</li>
<li><strong>Review weight:</strong> Combined with how much of a story you actually read, Trust helps modulate your reviewer weight (bounded between <strong>0.25× and 2.0×</strong>) inside the Bayesian public rating engine.</li>
</ul>

<h2>What never buys Trust</h2>
<p>You cannot buy Community Trust with <strong>Embers</strong>, <strong>Wisps</strong>, Tips, Boosts, or Cosmetics. Reading/writing XP and badge levels are also strictly separate from Trust.</p>',

        'community-features' => '
<p><strong>Communities</strong> (<a href="' . $topic('social-activity') . '">paired with the Social Feed</a>) are dedicated spaces for genres, writing circles, reader clubs, and individual serials.</p>

<h2>Creating, joining &amp; inviting</h2>
<ul>
<li><strong>Browse &amp; Mine:</strong> The Communities directory shows the top 100 active communities by member count alongside a <strong>Mine</strong> view of every room you have joined.</li>
<li><strong>Create a community:</strong> Any eligible member can start a community with custom rules, banner/cover art, and icon. Authors can also link a dedicated community room directly to a published story.</li>
<li><strong>Invites:</strong> Owners and authorized moderators can invite members by username; invitees can accept or decline from their notifications or Communities tab.</li>
</ul>

<h2>Inside a community room</h2>
<ul>
<li><strong>Discussion:</strong> Create posts, sort by <strong>Hot</strong> or <strong>New</strong>, vote (+1 / -1), and reply in threaded comments. Helpful votes feed your <a href="' . $topic('commons-trust') . '">Community Trust</a>.</li>
<li><strong>Prompts:</strong> Community leaders can post room-specific writing prompts; member responses publish cleanly into the room feed.</li>
<li><strong>Events:</strong> Schedule, run, or close community reading sprints, Q&amp;As, and live watch/read events.</li>
</ul>

<h2>Roles &amp; moderation tools</h2>
<p>Every community uses a three-tier hierarchy: <strong>Owner &gt; Moderator &gt; Member</strong>. Actions only apply to members strictly below your rank (never yourself or a peer).</p>
<ul>
<li><strong>Owner defaults:</strong> Edit community settings, manage roles, kick/ban members, and transfer ownership (ownership transfer is never delegable).</li>
<li><strong>Moderator defaults:</strong> Invite members, moderate posts/comments, manage prompts, and manage events. Owners can customize moderator permissions per community or per moderator.</li>
<li><strong>Moderation actions:</strong> Soft-delete/archive posts, hide comments, kick a member, permanently ban them from the room, or apply a <strong>timed community mute</strong> (blocks posting and commenting in that single room until the timer expires).</li>
</ul>',

        'social-activity' => '
<p>The <strong>Social Feed</strong> (at <strong>Social</strong> in the main navigation) brings together posts from people you follow, communities you belong to, and topic recommendations in one place.</p>

<h2>Three feed tabs</h2>
<ul>
<li><strong>For You:</strong> A blended stream combining people you follow, communities you joined, followed topics, story updates, and recommended posts. Each card labels why it appeared (for example, <em>Following</em>, <em>Community</em>, or <em>Topic</em>).</li>
<li><strong>Following:</strong> Posts strictly from members you follow.</li>
<li><strong>Communities:</strong> Posts strictly from communities where you hold an active membership.</li>
</ul>

<h2>Posting &amp; interacting</h2>
<p>Use the inline composer at the top of the feed to publish a quick status, thought, or community update. Voting on posts and leaving thoughtful replies earns activity XP (<strong>+6 Hearthside XP</strong> per community post, capped at 12/day) and feeds <a href="' . $topic('commons-trust') . '">Community Trust</a>. The side rail surfaces active <a href="' . $topic('weekly-prompt') . '">Weekly Prompts</a> so you can jump straight into writing or voting.</p>',

        'friends-messages-and-blocking' => '
<p>HearthWrite separates content follows from personal friendships and private messages so you control exactly who can reach you.</p>

<h2>Four distinct relationships</h2>
<ul>
<li><strong>Story Follow:</strong> Tracks a serial for new-chapter alerts and Library updates.</li>
<li><strong>Member Follow:</strong> One-way follow of a reader or author to see their posts in your Social Feed. Does not require approval.</li>
<li><strong>Topic Follow:</strong> Follows a genre or theme to surface related posts and discussions.</li>
<li><strong>Friends:</strong> A mutual, opt-in connection (send a friend request; the other person accepts). By default, <strong>Friends</strong> is the gate for starting new Direct Messages.</li>
</ul>
<p>To initiate follows, friend requests, or messages, your account must have a verified email and not be paused or pending deletion.</p>

<h2>Direct Messages (DMs)</h2>
<ul>
<li><strong>Message limit:</strong> Up to <strong>2,000 characters</strong> per message.</li>
<li><strong>Privacy controls:</strong> In Account Settings, choose who can start a new conversation with you: <strong>Everyone</strong>, <strong>Followers</strong>, <strong>People you follow</strong>, <strong>Friends</strong> (default), or <strong>Nobody</strong>.</li>
<li><strong>Existing conversations:</strong> If you tighten your DM privacy later, existing threads remain readable and replyable unless either person blocks the other.</li>
</ul>

<h2>Blocking vs. muting</h2>
<ul>
<li><strong>Blocking a user:</strong> Blocking is <strong>bidirectional</strong> and sitewide. Once blocked, neither account can follow the other, send friend requests, send or reply to DMs, vote on each other’s Weekly Prompt entries, or send Wallet transfers.</li>
<li><strong>Muting:</strong> HearthWrite does not use a sitewide “mute user” list. Muting works in two focused places: (1) per-story notification cadence in your Library (<strong>Instant</strong>, <strong>Digest</strong>, or <strong>Mute</strong>), and (2) temporary <strong>community timeouts</strong> applied by community moderators inside a single room.</li>
</ul>',

        'weekly-prompt' => '
<p><strong>Weekly Prompts</strong> give the whole community one shared creative invitation every week. Write a short piece, read fellow entries, and spend your vote budget to lift your favorites.</p>

<h2>How each week runs</h2>
<ul>
<li><strong>Weekly rotation:</strong> One prompt is active at a time and rotates automatically on a 7-day cycle.</li>
<li><strong>One entry per user:</strong> You may submit one prompt-native entry per prompt (entries are stored separately from your main Story catalog so they never clutter your published serials). Drafts autosave every ~2 seconds while you write.</li>
<li><strong>Frozen on publish:</strong> Once you click <strong>Publish</strong>, your title and body lock so every voter judges the exact same text.</li>
</ul>

<h2>Voting &amp; discussion</h2>
<ul>
<li><strong>Vote budget:</strong> Signed-in members receive <strong>5 votes per prompt</strong>. You cannot vote for your own entry (or entries from blocked accounts). Unvoting frees that vote slot back to your budget before the prompt closes.</li>
<li><strong>Readers welcome:</strong> You do not have to submit an entry in order to vote.</li>
<li><strong>Entry comments:</strong> Every published entry automatically gets its own discussion thread, and the entry’s author can moderate comments on their thread.</li>
</ul>

<h2>XP, Wisps &amp; streaks</h2>
<ul>
<li><strong>Submitting:</strong> Earns <strong>+40 Hearthwright XP</strong> and extends your <strong>Prompt Streak</strong> (weeks without a scheduled prompt never break your streak).</li>
<li><strong>Voting:</strong> Earns <strong>+3 Hearthside XP</strong> per vote (capped at 15 XP/day, credited at close).</li>
<li><strong>Placements &amp; applause:</strong> When a prompt closes with at least 5 entries and 5 eligible voters, top placements earn lifetime Author XP (<strong>+200 / +120 / +60 XP</strong>) and <strong>Wisps</strong> (<strong>+30 / +20 / +10</strong>), plus <strong>+10 XP</strong> per 5 eligible votes received and streak milestones at 3, 10, and 25 prompts.</li>
</ul>',

        'chapter-discussion' => '
<p>Every published chapter includes built-in discussion tools so readers can react right where a moment lands—without leaving the reader.</p>

<h2>How chapter interactions work</h2>
<ul>
<li><strong>Chapter comments &amp; threaded replies:</strong> Post a general reaction at the bottom of the chapter or reply directly inside a thread.</li>
<li><strong>Inline paragraph comments:</strong> Highlight or select a specific paragraph to attach a comment anchored to that paragraph (preserving up to 180 characters of context quote).</li>
<li><strong>Comment votes:</strong> Upvote or downvote comments. Net upvotes on your chapter comments feed your <a href="' . $topic('commons-trust') . '">Community Trust</a> (weighted 2×) and earn <strong>+4 Hearthside XP</strong> per comment (up to 12 XP/day).</li>
<li><strong>Emoji reactions &amp; polls:</strong> Leave one quick emoji reaction per chapter, and vote in author-created chapter polls when attached.</li>
</ul>',

        /* ==================================================================
         * THE WORKSHOP — SOLO STUDIO, CRAFT STUDIES, STORY MANAGER, ANTI-PIRACY
         * ================================================================== */

        'solo-studio-and-craft-studies' => '
<p>Inside Writing Studio, <strong>Solo Studio</strong> and <strong>Craft Studies</strong> give you two distinct ways to sharpen your writing: private daily craft exercises and verifiable craft proof drills.</p>

<h2>Solo Studio (6 private writing exercises)</h2>
<p>Solo Studio is your low-pressure practice desk. Every exercise saves privately to your account and can be exported in one click into a <strong>Draft Chapter</strong> or a <strong>Story Manager Note</strong>:</p>
<ul>
<li><strong>Word Match:</strong> Six curated literary-term rounds (presence, undercurrent, cadence, fracture, atmosphere, anchor) that synthesize a reusable Definition Card for a character, place, thread, or story.</li>
<li><strong>Scene Remix:</strong> Rewrite a passage through five craft lenses—cut 35% of words, shift to close first-person, strip adjectives, layer hidden hostility, or rewrite through physical action beats.</li>
<li><strong>Tough Spot:</strong> Draw a human-authored pressure card and write how your character reacts under stress.</li>
<li><strong>Tighten Up:</strong> Trim a passage down under a live word-ceiling budget bar.</li>
<li><strong>Back &amp; Forth:</strong> Write a 2–3 message epistolary exchange focused on contrasting two characters’ voices.</li>
<li><strong>Writing Sprint:</strong> A timed drafting canvas with optional <strong>Forward-Only mode</strong> (locks Backspace and Delete so you keep moving), live WPM sampling every 10 seconds, typing streak tracking, and an end-of-sprint telemetry summary (total words, average WPM, peak WPM, and longest streak).</li>
</ul>
<p><strong>Solo Studio XP &amp; rules:</strong> Outputs must be meaningful to earn XP (at least <strong>30 words</strong> for prose exercises, or <strong>4+ rounds</strong> for Word Match). Completing each exercise the first time awards <strong>+10 Hearthwright lifetime XP</strong> (once per exercise), plus <strong>+8 Hearthwright activity XP</strong> once per week.</p>

<h2>Craft Studies (verifiable drills &amp; manuscript proofs)</h2>
<p>Craft Studies are structured checks that award verifiable <strong>Hexagon Craft Proof seals</strong> (4 tiers: Bronze, Silver, Gold, Ember):</p>
<ul>
<li><strong>Tier A — 15 Craft Drills:</strong> Five craft families—<strong>Point of View</strong>, <strong>Plot Continuity</strong>, <strong>Sharp Editing</strong>, <strong>Natural Dialogue</strong>, and <strong>Rhythm &amp; Flow</strong>—with 3 deterministic drills per family (2 questions per drill, 2/2 required to pass).</li>
<li><strong>Tier B — Automated Manuscript Proofs:</strong> Earned automatically from your published work on HearthWrite:
  <ul>
  <li><em>Arc Proof (Sharp Editing):</em> Publish <strong>5+ chapters</strong> of at least <strong>500 words each</strong> in a single story.</li>
  <li><em>Completed Story Proof (Rhythm &amp; Flow):</em> Publish <strong>8+ chapters</strong> (500+ words each) totaling at least <strong>15,000 words</strong> in a single story.</li>
  </ul>
</li>
</ul>
<p>Each unique drill or proof passed awards <strong>+25 Hearthwright lifetime XP</strong> (ignoring the daily cap; retakes are logged for practice with no duplicate XP). You can toggle each piece of Craft Proof <strong>public or private</strong> on your profile.</p>

<h2>How Solo Studio &amp; Craft Studies relate to the Job Board</h2>
<p>Solo Studio is strictly private practice and never writes to Craft Proofs or Trust. Craft Studies give you public, server-verified <strong>Craft Proof seals</strong> on your profile—which helps Job Board posters evaluate your editing and continuity skill—while automated <a href="' . $topic('job-board') . '">Job Board</a> slot limits and claim caps are governed separately by your <a href="' . $topic('commons-trust') . '">Community Trust</a> and Job Board accept/reject history.</p>',

        'story-manager-and-atlas' => '
<p><strong>Story Manager</strong> is your three-pane workspace for drafting, organizing world lore, mapping timelines, building interactive atlases, and importing or exporting manuscripts.</p>

<h2>Three-pane workspace</h2>
<ul>
<li><strong>Left rail:</strong> Switch between <strong>Manuscript</strong> (ordered acts/volumes/chapters), <strong>Index</strong> (your Story Bible for Characters, Locations, Threads, World notes, and Outlines), and <strong>Boards</strong> (visual Outline, Timeline, and Map).</li>
<li><strong>Center surface:</strong> Rich-text chapter editor with formatting bar, live autosave, Zen distraction-free mode, and typed <strong>@mentions</strong> that link directly to your Index entries.</li>
<li><strong>Right inspector:</strong> View and edit metadata, linked entities, continuity checks, Story Bible health (highlighting orphaned characters or unresolved threads), and live <a href="' . $topic('writing-insights') . '">Writing Insights</a> for pacing, vocabulary, readability, and POV.</li>
</ul>

<h2>Timeline &amp; Atlas Maps</h2>
<ul>
<li><strong>Timeline:</strong> Order events along a story-relative axis using points, spans, lanes, and chapter markers—with automated continuity checks for timeline conflicts.</li>
<li><strong>Atlas Workstation:</strong> Build interactive 2D and 3D world maps, regional terrain, cities, or floorplans with climate/river generators, travel-time &amp; distance measurement tools, custom pins, regions, and temporal focus filters. Maps stay private until you choose to expose a reader-facing Atlas view.</li>
</ul>

<h2>Importing &amp; exporting manuscripts</h2>
<ul>
<li><strong>File import:</strong> Upload <code>.docx</code>, <code>.epub</code>, <code>.odt</code>, <code>.rtf</code>, <code>.txt</code>, or <code>.md</code> files; detected chapters save cleanly as drafts for review.</li>
<li><strong>URL import:</strong> Bring existing serials over from 11 supported web-fiction platforms (including Royal Road, ScribbleHub, AO3, Wattpad, Inkitt, Tapas, Webnovel, and generic chapter URLs) via chunked draft import.</li>
<li><strong>Export anytime:</strong> Export all chapters, published only, or drafts as <strong>Markdown (.md)</strong>, <strong>Plain Text (.txt)</strong>, <strong>Print-ready HTML (.html)</strong>, or a native <strong>EPUB (.epub)</strong> ebook—paired with an 8-point Story Health checklist.</li>
</ul>',

        'writing-insights' => '
<p><strong>Writing Insights</strong> lives in the right inspector of the Story Manager editor. Everything runs locally in your browser as you draft—no prose is sent to external services, and highlights never modify your saved chapter text.</p>

<h2>Overview metrics</h2>
<ul>
<li><strong>Word count &amp; reading time:</strong> Live chapter length and estimated reading time in minutes (shown at the top of Overview).</li>
<li><strong>Grade (Readability):</strong> Estimates the U.S. school grade level needed to read the chapter comfortably (Flesch–Kincaid), based on average words per sentence and syllables per word. Reading ease bands appear underneath:
  <ul>
  <li><em>Easy:</em> Fast, conversational pacing (typical for punchy dialogue and action chapters).</li>
  <li><em>Standard:</em> The sweet spot for most web serials and commercial fiction (roughly grades 6–9).</li>
  <li><em>Dense:</em> Longer sentences and multi-syllable vocabulary (common in epic fantasy, worldbuilding, or literary prose).</li>
  <li><em>Academic:</em> Very heavy syntax—worth scanning for run-on sentences if that wasn’t your goal.</li>
  </ul>
</li>
<li><strong>Vocab (Lexical diversity):</strong> The percentage of <em>unique words</em> out of your total word count, alongside the raw unique word count underneath. Very short drafts naturally show a high percentage (since few words have had a chance to repeat); on full chapters, a sharp drop usually points to overused verbs or scene nouns.</li>
<li><strong>Dialogue:</strong> The share of chapter words inside quotation marks versus narration. Click the <strong>Dialogue</strong> card to highlight every spoken passage in the editor.</li>
<li><strong>Avg para:</strong> Average words per paragraph (plus total paragraph count). Web and mobile readers scan most easily around <strong>35–75 words</strong> per paragraph.</li>
<li><strong>Edit-pass deltas:</strong> Once you start revising, small pill chips appear under Overview comparing your current draft against how it looked when you opened the chapter (for example, <code>+140w</code> or <code>-3 passive</code>).</li>
</ul>

<h2>Craft highlights</h2>
<p>Click any toggle in <strong>Craft</strong> to highlight every match directly inside your chapter and step forward or backward through them with the top match bar:</p>
<ul>
<li><strong>Passive voice:</strong> Spots forms of “be” paired with a past participle (such as <em>was struck</em> or <em>were broken</em>), while filtering out common descriptive adjectives like <em>tired</em> or <em>ready</em>. Passive voice isn’t forbidden—use it when the target matters more than the actor—but trimming accidental passive phrasing sharpens action.</li>
<li><strong>Adverbs:</strong> Flags <code>-ly</code> modifiers (excluding everyday non-adverbs like <em>early</em>, <em>friendly</em>, or <em>lonely</em>). Handy for spotting places where one stronger verb can replace a weak verb plus an adverb.</li>
<li><strong>Filter words:</strong> Highlights perception verbs (<em>saw, felt, heard, noticed, realized, wondered, seemed, appeared, knew, thought, watched, looked</em>) that place a narrator pane between the reader and the scene. Removing extra filter words pulls the reader straight into close POV.</li>
<li><strong>Walls of text:</strong> Flags paragraphs longer than <strong>110 words</strong> so you can break dense blocks for phone and browser readability.</li>
<li><strong>Said-bookisms:</strong> Flags ornate dialogue tags (<em>barked, proclaimed, retorted, hissed, thundered</em>) sitting next to quotes, while leaving invisible tags (<em>said, asked, replied, answered, told</em>) and action beats alone.</li>
<li><strong>Punctuation:</strong> Tracks expressive punctuation—<strong>em dashes (—)</strong>, <strong>semicolons (;)</strong>, <strong>exclamations (!)</strong>, <strong>ellipses (…)</strong>, and <strong>parentheses ()</strong>. Click the main toggle or any individual mark chip to inspect its rhythm across the chapter.</li>
</ul>

<h2>Sentence Rhythm</h2>
<p><strong>Sentence Rhythm</strong> visualizes your chapter’s pacing from sentence to sentence:</p>
<ul>
<li><strong>Cadence bars:</strong> Each slim vertical bar represents one sentence in order (showing up to the latest 40 sentences). Taller bars mean longer sentences.</li>
<li><strong>Length bands:</strong> Bars and footer counts group every sentence into four lengths: <strong>≤8w</strong> (short punchy beats), <strong>9–20w</strong> (standard narrative stride), <strong>21–34w</strong> (flowing descriptive sentences), and <strong>35w+</strong> (extended sentences worth checking for breathability).</li>
<li><strong>Pacing label:</strong> Summarizes how much your sentence lengths vary—<strong>Monotone</strong> (very uniform lengths or fewer than 3 sentences), <strong>Steady</strong>, <strong>Varied</strong>, or <strong>Dynamic</strong>.</li>
</ul>

<h2>Point of View (POV)</h2>
<p><strong>Point of View</strong> checks narrative consistency by tallying which pronoun family leads each narration sentence:</p>
<ul>
<li><strong>1st person:</strong> <em>I, me, my, we, us, our</em>.</li>
<li><strong>2nd person:</strong> <em>you, your, yourself</em>.</li>
<li><strong>3rd person:</strong> <em>he, him, his, she, her, they, them, their</em>.</li>
</ul>
<p>Quoted dialogue is excluded whenever a sentence also has narration, so characters saying “I” or “you” inside speech won’t distort a third-person chapter. If one perspective accounts for at least <strong>60%</strong> of pronoun-bearing sentences, it appears as your dominant POV; otherwise it reads <strong>Mixed POV</strong> (useful for catching accidental head-hopping or tense/pronoun slips).</p>

<h2>Repetition &amp; Openers</h2>
<ul>
<li><strong>Word echoes:</strong> Meaningful words repeated within <strong>25 words</strong> of each other (ignoring common filler words like <em>the</em>, <em>and</em>, or <em>said</em>).</li>
<li><strong>Repeated phrases:</strong> Two-to-six-word phrases appearing twice or more inside the chapter.</li>
<li><strong>Top words:</strong> Your most frequent content words across the chapter, giving a quick thematic snapshot.</li>
<li><strong>Openers:</strong> Words or two-word pairs that begin multiple sentences—great for catching runs of sentences all starting with <em>He</em>, <em>She</em>, or <em>The</em>.</li>
</ul>

<h2>Index &amp; Watch List</h2>
<ul>
<li><strong>Unlinked entries:</strong> Finds characters, locations, or lore entries from your Story Manager <strong>Index</strong> mentioned in your prose without an <code>@</code>-link yet. Click any row to highlight mentions, or click <strong>Link</strong> to attach the entry in one click.</li>
<li><strong>Near-miss spellings:</strong> Catches words that are one or two letters off from an Index entry name so subtle character or place typos never slip into a published chapter.</li>
<li><strong>Watch list:</strong> Add your own personal crutch words or pet phrases (for example, <em>suddenly</em> or <em>shrugged</em>). Your list saves locally in your browser and highlights matches in any chapter you edit.</li>
</ul>',

        'reader-anti-piracy' => '
<p>HearthWrite protects published chapters with layered technical safeguards designed to deter automated scraping without getting in the way of normal reading.</p>

<h2>Layered chapter protections</h2>
<ul>
<li><strong>Forensic reader watermarks:</strong> Rendered chapter HTML weaves an invisible zero-width Unicode signature (encoding reader/session and chapter IDs) into the prose. If a chapter is copied and reposted elsewhere, administrators can decode the exact source via the built-in Watermark Decoder.</li>
<li><strong>Per-request scraper decoys:</strong> Every chapter render injects a randomized, screen-reader-hidden decoy notice that normal readers never see, but naive scrapers capture into pirated copies.</li>
<li><strong>Feed &amp; API teaser redaction:</strong> Public RSS feeds are trimmed to <strong>35 words</strong> and public REST chapter payloads are capped at a <strong>28-word teaser</strong> for non-editors so full prose cannot be harvested through feeds.</li>
<li><strong>Velocity &amp; bot blocks:</strong> Burst reading above <strong>35 chapters in 60 seconds</strong> triggers rate limiting; automated scraper user-agents and cross-site API probes are blocked; hidden canary links trap aggressive scraper IPs for 24 hours; and copy/drag/print deterrence runs client-side.</li>
</ul>',

        /* ==================================================================
         * THE HEARTH — PROFILE, XP TRACKS, SEALS, STREAKS & GRACES
         * ================================================================== */

        'your-profile' => '
<p>Your <strong>Profile</strong> is your customizable home on HearthWrite, with separate <strong>Reader</strong> and <strong>Author</strong> views that both you and visitors can switch between.</p>

<h2>Customize modal (Identity, Borders &amp; Banner)</h2>
<p>Click <strong>Customize</strong> in your profile header to update your look and identity:</p>
<ul>
<li><strong>Identity:</strong> Upload a custom profile picture, edit your bio, set what you are currently writing, and add an optional pinned quote.</li>
<li><strong>Borders:</strong> Pick and equip any owned <a href="' . $topic('cosmetics-and-flair') . '">Avatar Frame</a> (or choose <em>None</em>). Your equipped avatar and border appear on your profile hero, in community comments, and in the top-right navigation bar.</li>
<li><strong>Banner:</strong> Upload custom banner art and adjust its vertical focal position.</li>
</ul>

<h2>Inline Edit Layout mode (drag-and-drop boxes)</h2>
<p>Click <strong>Edit layout</strong> right next to Customize to rearrange your profile directly on the page—no modal required:</p>
<ul>
<li><strong>Drag &amp; drop:</strong> Grab any box handle (<code>⋮⋮</code>) and drag it to reorder your layout, or use the quick <strong>← / →</strong> nudge buttons.</li>
<li><strong>Hide or show boxes:</strong> Toggle visibility on any box per mode. Hidden boxes stay invisible to visitors and reappear dimmed whenever you open Edit Layout so you can restore them anytime.</li>
<li><strong>Independent Reader &amp; Author layouts:</strong> Reader boxes (Featured spotlight, Read streak, Top genres, Favorite stories, Pinned quote, Seals, Currently reading) and Author boxes (Featured work, Writing streak, Latest chapter, Published works, Author’s note, Seals, Weekly Prompt entries) save their own separate orders.</li>
</ul>',

        'wanderer-and-emberwright' => '
<p>HearthWrite tracks your progress along two completely separate XP paths—<strong>Hearthside</strong> (for readers) and <strong>Hearthwright</strong> (for authors). Points never mix between tracks, and neither track affects story rankings or Trust.</p>

<h2>Tier ladders (both tracks)</h2>
<ul>
<li><strong>Hearthside (Reader · 200 activity XP/day cap):</strong> <em>First Light</em> (0–999) → <em>Page Turner</em> (1,000–2,999) → <em>Fireside Reader</em> (3,000–6,999) → <em>Archivist</em> (7,000–14,999) → <em>Keeper of Volumes</em> (15,000+).</li>
<li><strong>Hearthwright (Author · 250 activity XP/day cap):</strong> <em>Draftsman</em> (0–999) → <em>Storyteller</em> (1,000–2,999) → <em>Chronicler</em> (3,000–6,999) → <em>Pressmaster</em> (7,000–14,999) → <em>Master of the Hearth</em> (15,000+).</li>
</ul>
<p>The Paths UI unlocks automatically after you finish <strong>3 chapters</strong>, publish your first story, or opt in from Settings. Once you have held a tier for more than <strong>7 days</strong>, reversals will never demote your displayed tier.</p>

<h2>Exact XP awards</h2>
<ul>
<li><strong>Reader activity (counts toward 200/day cap):</strong> Finish chapter <strong>+10 XP</strong> (120/day cap), first read of the day <strong>+10 XP</strong>, finish a story <strong>+30 XP</strong> (60/day cap), full review <strong>+25 XP</strong> (or +5 stars-only; 50/day cap), chapter comment <strong>+4 XP</strong> (12/day cap), community post <strong>+6 XP</strong> (12/day cap), Weekly Prompt vote <strong>+3 XP</strong> (15/day cap, credited at close).</li>
<li><strong>Author activity (counts toward 250/day cap):</strong> Publish chapter <strong>+30 XP</strong> (90/day cap), daily writing goal <strong>+15 XP</strong>, weekly Solo Studio exercise <strong>+8 XP</strong>, Weekly Prompt submission <strong>+40 XP</strong>.</li>
<li><strong>Lifetime milestones (ignore daily caps):</strong> Craft Study pass <strong>+25 XP</strong>, first completion of each Solo Studio exercise <strong>+10 XP</strong>, first settled Peer Job as poster or claimer <strong>+25 XP</strong> each, Weekly Prompt placements (<strong>+200 / +120 / +60 XP</strong>), prompt vote milestones (<strong>+10 XP</strong> per 5 votes), prompt streaks (<strong>+25 / +50 / +100 XP</strong> at 3/10/25), plus Seal unlocks and Daily/Weekly goal bonuses (+5 to +20 XP).</li>
</ul>',

        'tiered-badges' => '
<p><strong>Seals</strong> (formerly badges) recognize sustained reading, writing, and community milestones. Instead of cluttering your profile with dozens of one-off stickers, each Seal belongs to a family that climbs through four metals as you pass higher thresholds:</p>
<ul>
<li><strong>Tier 1 — Bronze:</strong> Unlocks lifetime XP + <strong>10 Wisps</strong>.</li>
<li><strong>Tier 2 — Silver:</strong> Unlocks lifetime XP + <strong>20 Wisps</strong>.</li>
<li><strong>Tier 3 — Gold:</strong> Unlocks lifetime XP + <strong>40 Wisps</strong>.</li>
<li><strong>Tier 4 — Ember:</strong> Unlocks lifetime XP + <strong>80 Wisps</strong>.</li>
</ul>
<p>There are <strong>17 Seal families</strong> in total—6 on the Hearthside (Reader) track (such as Chapter Path at 10/50/200/1,000 chapters, Story Closer, Ember Streak, Thoughtful Critic, and Commons Voice) and 11 on the Hearthwright (Author) track (such as Serial Cadence, Gathered Flames, Publish Rhythm, Worldsmith, Daily Hearth, and Weekly Prompt honors). Earned Seals are never auto-revoked, and you can showcase your favorites on your profile.</p>',

        'streaks-and-graces' => '
<p>Streaks reward steady habits without punishing real life. HearthWrite tracks three independent streaks in your local timezone (your timezone can be changed once every <strong>7 days</strong>):</p>
<ul>
<li><strong>Read Streak (Hearthside):</strong> Complete at least one qualified chapter read on a calendar day.</li>
<li><strong>Write Streak (Hearthwright):</strong> Meet your daily writing word goal in Studio (default <strong>500 words/day</strong>, adjustable from 100 to 5,000; single paste capped at 2,000 words) or publish a qualified chapter.</li>
<li><strong>Prompt Streak:</strong> Submit an entry to consecutive scheduled Weekly Prompts. Weeks without a prompt never break it. Prompt streaks do not use freezes.</li>
</ul>

<h2>Earned Graces (free automatic freezes)</h2>
<ul>
<li>Every <strong>7 consecutive real (non-frozen) days</strong> on a Read or Write streak earns <strong>+1 free Grace</strong>.</li>
<li>You can bank up to <strong>2 Graces</strong> per streak type at a time.</li>
<li><strong>Auto-Bridge:</strong> If you miss exactly <strong>1 day</strong>, your banked Grace automatically bridges the gap the next time you read or write. Graces never bridge two missed days in a row, never apply retroactively after a break, and add 0 streak days, 0 XP, and 0 Wisps.</li>
</ul>

<h2>Optional Freeze purchases</h2>
<p>If your streak is at least <strong>3 days</strong> long and you want extra buffer, you can buy up to <strong>2 Freezes per calendar month</strong> (shared across Read and Write streaks):</p>
<ul>
<li><strong>1st purchase in a month:</strong> 100 Wisps or 50 Embers.</li>
<li><strong>2nd purchase in a month:</strong> 200 Wisps or 100 Embers.</li>
</ul>',

        /* ==================================================================
         * THE LEDGER — EMBERS, WISPS, SUPPORTING AUTHORS, BOOSTS, COSMETICS
         * ================================================================== */

        'embers-and-hearthcoin' => '
<p><strong>Embers</strong> are HearthWrite’s cash-backed currency (100 Embers ≈ $1.00). They live on an append-only ledger in your Wallet and power creator support, Job Board escrow, ad placements, and Ember-priced cosmetics.</p>

<h2>Buying Embers</h2>
<p>Embers are purchased in four packs from your Wallet: <strong>Spark</strong> (500 Embers · $4.99), <strong>Kindling</strong> (1,000 Embers · $9.99), <strong>Hearthfire</strong> (2,500 Embers · $24.99), and <strong>Bonfire</strong> (5,000 Embers · $49.99).</p>

<h2>What Embers can be used for</h2>
<ul>
<li><strong>Author Tips:</strong> Send direct support on any story (<strong>90% to creator / 10% platform</strong>).</li>
<li><strong>Job Board Peer Stakes:</strong> Fund escrow for beta reads, chapter feedback, and other peer callings (<strong>85% to claimer / 15% platform</strong>, plus a 2-Ember listing fee).</li>
<li><strong>Story Boosts / Ad Placements:</strong> Bid for labeled sponsored showcase placements.</li>
<li><strong>Peer Ember Gifts:</strong> Send Embers directly to another member (<strong>5% platform fee</strong>; recipient receives 95%).</li>
<li><strong>Cosmetics &amp; Streak Freezes:</strong> Unlock Ember-priced cosmetics or optional streak freezes (50 / 100 Embers).</li>
</ul>

<h2>Creator payouts (cash-out)</h2>
<p>HearthWrite takes <strong>0% extra percentage cut</strong> when creators cash out earned Embers via Stripe Connect:</p>
<ul>
<li><strong>$50+ (5,000+ Embers):</strong> Free monthly payout.</li>
<li><strong>$20–$49.99 (2,000–4,999 Embers):</strong> Eligible for early on-demand withdrawal with a flat <strong>$2.50</strong> Stripe pass-through fee.</li>
</ul>',

        'wisps' => '
<p><strong>Wisps</strong> are HearthWrite’s free, earned currency for reading, writing, and participating. Wisps can never be bought with real money and can never be cashed out.</p>

<h2>How to earn Wisps</h2>
<p>Earning Wisps requires a verified email and an account at least <strong>72 hours old</strong>. Daily activity earns are softly capped at <strong>25 Wisps/day</strong>:</p>
<ul>
<li><strong>Daily habits:</strong> First qualified read or daily writing goal (<strong>+5 Wisps</strong>), completing all Daily Goals (<strong>+5 Wisps</strong>), completing all Weekly Goals (<strong>+20 Wisps</strong>).</li>
<li><strong>Milestones &amp; prompts:</strong> Unlocking Seal tiers (<strong>+10 / +20 / +40 / +80 Wisps</strong> from Bronze to Ember) and Weekly Prompt placements (<strong>+30 / +20 / +10 Wisps</strong>).</li>
<li><strong>Official Job Board tasks:</strong> Platform callings pay <strong>10–80 Wisps</strong> each (capped at <strong>150 Wisps/week</strong>).</li>
</ul>

<h2>What Wisps can be used for</h2>
<ul>
<li><strong>Cosmetics:</strong> Unlock Wisp-priced visual flair in the Cosmetics shop.</li>
<li><strong>Streak Freezes:</strong> Purchase optional streak buffer (100 Wisps for 1st monthly freeze, 200 for 2nd).</li>
<li><strong>Peer Wisp transfers:</strong> Send Wisps 1:1 with <strong>0% fee</strong> (irreversible; requires 14-day account age, 72-hour hold on newly earned Wisps, max 100/day sent and 200/day received).</li>
</ul>',

        'supporting-authors' => '
<p>HearthWrite lets readers support writers directly while keeping organic discovery completely fair.</p>

<h2>Live ways to support authors</h2>
<ul>
<li><strong>Ember Tips:</strong> Tip any story (except your own) using Embers, with an optional note up to <strong>280 characters</strong>. Creators keep <strong>90%</strong> (10% platform fee).</li>
<li><strong>Community Story Boosts:</strong> Sponsor labeled showcase placements for a story you love through the <a href="' . $topic('boosts-and-ad-campaigns') . '">Story Boosts</a> marketplace.</li>
<li><strong>Non-monetary support:</strong> Following, finishing chapters, leaving thoughtful reviews, and participating in chapter discussions all strengthen a story’s organic signals for free.</li>
</ul>

<h2>Upcoming creator monetization (not yet enabled)</h2>
<ul>
<li><strong>Advance Chapters &amp; Author Memberships:</strong> Built in code (80/20 split on single-chapter early access that always unlocks for free on its public release date; 90/10 split on up to 3 monthly author membership tiers) and currently gated off until enabled sitewide.</li>
<li><strong>HearthWrite Premium:</strong> Planned optional subscription for ad-reduced reading and monthly stipends; currently marked Coming Soon.</li>
</ul>

<h2>Hard fairness firewall</h2>
<p>Spending Embers, tipping, boosting, or subscribing <strong>never</strong> increases organic discovery rankings, weighted review scores, or Community Trust.</p>',

        'cosmetics-and-flair' => '
<p><strong>Cosmetics</strong> let you personalize your profile, avatar, and reading space without ever affecting gameplay, discovery, or Trust.</p>

<h2>Pure flair guarantee</h2>
<p>No cosmetic—free or paid—ever unlocks reading access, boosts story rankings, adds XP, or increases review weight or Community Trust.</p>

<h2>Modular slots &amp; free borders</h2>
<ul>
<li><strong>12 modular categories:</strong> Avatar frames, profile banners, theme packs, shelf materials, wall textures, window scenes, ledge props, chapter reader dividers, reader paper, typing effects, username effects, and action effects.</li>
<li><strong>Free starter borders:</strong> Claim free sculpted profile borders directly on the <strong>Cosmetics</strong> page (click <strong>Claim</strong>, then equip from Inventory or from your Profile’s <strong>Customize → Borders</strong> tab).</li>
<li><strong>Where your border appears:</strong> Your equipped avatar frame displays on your Profile hero, beside your comments and community posts, and in the top-right global navigation bar.</li>
<li><strong>Packs vs. individual frames:</strong> Equipping an individual avatar frame overrides a theme pack’s default frame; unequipping it cleanly falls back to your pack or bare avatar.</li>
</ul>',

        'boosts-and-ad-campaigns' => '
<p><strong>Story Boosts</strong> (the Story Ad Marketplace) let authors and fans sponsor labeled promotional slots using <strong>Embers</strong>—without touching organic rankings.</p>

<h2>Four placement tiers</h2>
<p>Campaigns are billed per unique daily impression against your Ember budget (base minimums are for 7 days; 14-day campaigns are 1.8× and 30-day campaigns are 3.5×):</p>
<ul>
<li><strong>Search Boost (Explore · Bronze):</strong> Minimum <strong>250 Embers / 7d</strong> (5 Embers per unique impression).</li>
<li><strong>In-Feed Card (Explore &amp; Collections · Silver):</strong> Minimum <strong>500 Embers / 7d</strong> (12 Embers per unique impression).</li>
<li><strong>Genre Rail (Explore · Silver):</strong> Minimum <strong>500 Embers / 7d</strong> (12 Embers per unique impression).</li>
<li><strong>Homepage Featured (Home · Gold):</strong> Minimum <strong>1,500 Embers / 7d</strong> (25 Embers per unique impression; the organic featured story always stays first).</li>
</ul>

<h2>Transparency &amp; organic protection</h2>
<ul>
<li>Every boosted placement is clearly labeled as sponsored.</li>
<li><strong>30% organic reserve:</strong> At least 30% of every promotional rotation is reserved for organic stories.</li>
<li><strong>Zero ranking crossover:</strong> Boosted impressions never write to organic discovery scores or Trending/Popular snapshots.</li>
</ul>',
    ];
};
