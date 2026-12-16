# Story page spec — direction A "Quiet Editorial" (LOCKED, 2026-10-11; updated with Tre's answers, Oct 11)

> Status: **locked by Tre** after the story-page review. Supersedes the "Story page" sections of `HEARTHWRITE-DESIGN-ARCHITECTURE.md` (§6.1) and `PAGE-REDESIGN-PLAN.md`.
> Audience: an AI coding agent (Cursor / Code N Dev) implementing the story page. Concept mockups are in `assets/story-v3A/` (example content only).
> **Scope of the "no scenery" rule:** it applies to **the story page only** (a per-page decision by Tre: "story page does not need it"). Other pages decide their own atmosphere level in `ROLLOUT-CHECKLIST.md` §1a; Home keeps its room scene and props are kept.
> **[VERIFY]** = read the file in the repo before relying on the name. **[ASSUMPTION]** = proposed here, not yet confirmed by Tre.

## 0. The one-paragraph brief

The story page is a **quiet editorial page**: the cover, the title and the text are the hero. Chrome and atmosphere stay quiet. There is **one continuous story-tinted background colour with a soft glow behind the cover** and no seam between the hero and the content. Dividers are hairlines, whitespace is generous, type does the work. Everything is themed through CSS variables, per story (derived from the cover, **including the accent colour**) and per pack (fallback). **On this page:** no scenery, no illustration, no expanding cards. The **full hero shows above every one of the six tabs**. In the ember pack the whole background takes the story tint (as in the mockups); in cinder, midnight and parchment the cover tints **the glow only** and the pack keeps its own base background (§4.4).

## 1. Locked decisions and rejected ideas

**Locked**
- CSS/SVG/geometric only. No AI or raster illustration, no commissioned art.
- Direction **A**: cover left at 360px; title / synopsis / stat strip / actions in the column beside it; sticky minimal-underline tab nav; two-column body (chapter list + slim right rail).
- One continuous background (`--hw-pg-bg`) with a single soft radial glow of the story tint. The hero and the content sit on the same surface.
- **Accent changes per story** (primary button, active tab underline, current-row bar, progress fill, links) — derived from the cover, contrast-clamped, falling back to the pack accent (§4.3a). *Resolved by Tre, Oct 11.*
- **Full hero above every tab** (all six). The hero does not shrink or change per tab. *Resolved by Tre, Oct 11.*
- **Ember = full story-tinted background; cinder / midnight / parchment = tinted glow only** (§4.4). *Resolved by Tre, Oct 11.*
- **Scenery rule is page-scoped:** no scenery on the story page (Atmosphere = `none`); this says nothing about other pages. *Resolved by Tre, Oct 11.*
- Four site packs from the start (ember, cinder, midnight, parchment). Time of day picks the default scheme, with the light/dark override (see §4.4).
- Cormorant Garamond for display and italic accents (Lora Italic fallback), Lora for body, UI sans for labels. Paper objects are allowed in principle but **this page uses none** (the author note is a flat quote with a 2px accent rule).

**Rejected — do not build, do not "improve toward"** (each was shown to Tre and refused)
| Rejected | Why |
|---|---|
| Full-page scenery **on the story page** (moon, ridges, pines, lantern road, fireflies, campfire) | "Too much, takes away from the story." (Page-scoped: Home keeps its scene; props are kept elsewhere.) |
| Centered cover-forward layout (direction B): big centered cover, title beneath, single narrow column | Needs more scrolling; Tre chose A. |
| Cover/story card that expands sideways | Earlier explicit rejection; shelf reveal is "Pull & bookplate" and only applies to shelves. |
| A visible seam or different background between hero and content (two-halves look) | "Rough transition." One continuous surface only. |
| Chapters drawn as a lit road / arches for volumes / glowing path | Scenery by another name. Chapters are typographic rows. |
| Content panels as translucent cards tinted by the story, lantern light spilling onto elements | Chrome competing with content. Use hairlines, not boxes (the only boxed element is the Continue card). |
| Decorative grain over the whole page at visible strength | Mockup grain is `opacity .045`; keep it off or imperceptible. Never over text. |
| Per-tab hero changes (swapping or shrinking the hero on some tabs), parallax, scroll-linked scene motion | The hero is identical on all six tabs (Tre). Motion stays minimal (§8). |
| Fake content: placeholder books, invented reviews/topics/art when data is empty | Occupancy rule (`docs/visual-object-system.md`): empty = honest empty state. |

## 2. Mockups (reference, not pixel contract)

All 1440px unless noted. Example content, dark scheme (ember), teal story palette. Open the files in `assets/story-v3A/`.

| Screen | File |
|---|---|
| Chapters (default tab) | [story-v3A-chapters.jpg](assets/story-v3A/story-v3A-chapters.jpg) |
| Overview | [story-v3A-tab-overview.jpg](assets/story-v3A/story-v3A-tab-overview.jpg) |
| Stats | [story-v3A-tab-stats.jpg](assets/story-v3A/story-v3A-tab-stats.jpg) |
| Reviews | [story-v3A-tab-reviews.jpg](assets/story-v3A/story-v3A-tab-reviews.jpg) |
| Art | [story-v3A-tab-art.jpg](assets/story-v3A/story-v3A-tab-art.jpg) |
| Community | [story-v3A-tab-community.jpg](assets/story-v3A/story-v3A-tab-community.jpg) |
| Phone (390px, 2x) | [story-v3A-phone.jpg](assets/story-v3A/story-v3A-phone.jpg) |
| **Day (ivory) — Chapters, 1440** (draft) | [story-v3A-day-chapters.jpg](assets/story-v3A/story-v3A-day-chapters.jpg) |
| **Day (ivory) — phone, 390 @2x** (draft) | [story-v3A-day-phone.jpg](assets/story-v3A/story-v3A-day-phone.jpg) |
| Same page in teal / crimson / violet | [story-v3-theme-variants.jpg](assets/story-v3A/story-v3-theme-variants.jpg) |

The JPG mockups are in `assets/story-v3A/`. `assets/story-v3A/src/` is not in the repo; generators that shipped are in `design/assets/pipeline/` (moved from `docs/design/room/assets/pipeline/` in P0-09; plan §9.5 #38). §13 is the old recipe, kept as history.

**Known gaps in the mockups (do not read them as spec)**
- The Day (ivory) variant is mocked **for the Chapters tab and the phone only** (draft, teal story; needs Tre's sign-off). The other five tabs in Day follow the same token swap (§4.4) and are not separately mocked.
- The Day mockup uses the ember pack and a teal story; cinder/midnight/parchment (glow-only tinting) are not mocked yet.
- Mockups show the dark scheme with the **full story-tinted background**; that is the ember behaviour. In the other three packs the background is the pack's own (§4.4).
- The tab bar is drawn at rest; the stuck state and the **compact sticky bar (§3.2a, decided)** are specified here, not shown.
- The phone mockup has only the hero Continue; the pinned bottom bar is specified in §5.
- The theme-variants image changes colour only, not layout.
- Mockup text sizes use fixed px at 1440; production uses fluid clamps (§3.1).
- The Chapters mockup omits the existing chapter **search**; keep it (§3.4).
- Art filters, review "Reply", and "Readers also read" are mockup ideas that may not have data behind them. Render only if data exists (§6).

## 3. Layout (desktop ≥ 1100px)

Page = global nav (existing, restyled in Phase 1) → hero → sticky tab nav → tab panel → footer. The hero and the tab nav are shared by all six tabs (the tab panels switch client-side; **the full hero is shown above every tab and does not change or shrink per tab**, per Tre).

### 3.1 Grid and type scale

| Token / measure | Mockup value (1440 wide) | Production rule |
|---|---|---|
| Content width | 1200px | `min(var(--hw-story-measure, 1200px), 100% - 2 * var(--hw-page-pad))` [VERIFY `--hw-stage-*`/`--hw-page-pad`]; keep `.hw-story-page--quiet-stage` stage logic (`min(1500px, 62.5vw)` cap) only if it does not shrink the 360px cover below 260px |
| Hero grid | `360px 1fr`, column-gap 96px, padding 64px 0 76px, items aligned to the bottom edge of the cover | `grid-template-columns: var(--hw-story-cover-w) 1fr`; `--hw-story-cover-w: clamp(260px, 25vw, 360px)`; gap `clamp(40px, 6.7vw, 96px)` |
| Title (h1) | Cormorant Garamond 500, 92px/.96, tracking -.012em | `clamp(48px, 6.4vw, 92px)`; long titles wrap to max 3 lines; reduce one step at > 40 characters |
| Byline | Cormorant italic 27px, muted; author name upright 600 | `clamp(20px, 1.9vw, 27px)` |
| Kicker (genre · status · type) | UI sans 11px, caps, +.2em, accent | above h1, `·` separators in faint |
| Synopsis | Lora 17.5px/1.75, max 640px, text at ~.82 alpha | 3–5 lines; clamp to 6 lines with "Read more" inline expander (keeps existing excerpt behaviour **[VERIFY]**) |
| Genre/tag line | UI sans 12px, `·` separated, faint | tags are links (existing `story_tag`/genre archives) |
| Stat strip | 4 cells, hairline top and bottom, max-width 660px; number Lora 27px/500 (lining numerals), label caps 10px | cells: Rating (★ + count of ratings), Chapters, Words, Readers. Hide a cell with no data; never print `0` placeholders |
| Actions | Continue (primary pill, 50px) · Add to shelf (outline pill) · **Follow / Following** (icon + label toggle, `aria-pressed`; the site uses Follow, not Like/favourite; reuse the existing follow control) · Share (text buttons). Icon row in the story mockups: person-plus = Follow, bookmark = Add to shelf, share. **Mockup note:** the story hero mockups still show a heart/Like icon; read it as Follow (not re-rendered); then a one-line progress row: 220px 2px bar + "Chapter 7 of 48 · 14% · about 9 h left" | Continue label = `Start reading` when no progress, `Continue · Chapter N` otherwise, `Read again` when complete. Keeps `data-hw-action` contract. Progress row only when the reader has progress |
| Tab nav | 64px high, hairline above and below, tabs left, Share + Follow right | sticky, §3.2 |
| Body | two columns `1fr 320px`, gap 88px, padding 64px 0 120px | `grid-template-columns: minmax(0,1fr) var(--hw-story-rail-w, 320px)` |

Vertical rhythm: 8px base, section gaps 64/72px desktop, 48px tablet, 40px phone. Never nest boxed cards; sections are separated by whitespace and hairlines.

### 3.2 Sticky tab nav (minimal underline)

- Six tabs in this order (existing panel keys): **Chapters** (default, shows chapter count), Overview, Stats, Reviews (count), Art (count), Community (count). Counts are quiet 11px numerals. A tab with a disabled feature (`hw_story_art_tab_enabled` false) is not rendered.
- Style: caps UI sans 12px +.16em; inactive faint, active `--hw-pg-text` with a 2px `--hw-pg-accent` underline sitting on the bottom hairline. No pills, no boxes, no icons.
- Right cluster: `Share` (text) and `Follow` (accent text; becomes `Following` + check state). These are the existing hero actions, not new endpoints.
- **Sticky**: `position: sticky; top: var(--hw-global-nav-h)` (68, 64 or 56 px). **[VERIFY admin-bar offset]**. At rest it is transparent. Once stuck (IntersectionObserver on a 1px sentinel above it, **not** a scroll listener) it gets `background: rgba(var(--hw-pg-bg-rgb), .88)` + `backdrop-filter: blur(12px) saturate(1.1)`; with `prefers-reduced-transparency`, `prefers-contrast: more` or no `backdrop-filter` support it is solid `--hw-pg-bg`. Bottom hairline stays.
- **Hero on every tab; compact sticky bar on scroll only.** The full hero renders above all six tabs and nothing about it changes when the tab changes. The only condensing is the **compact sticky bar** (§3.2a) that appears once the hero has scrolled away. **Decided by Tre, Oct 11.**
- Keyboard: this is a `role="tablist"` pattern (§7).
- Switching tabs: toggle `is-active` on the matching `section.hw-tab-panel[data-panel]` (existing); update `location.hash`; if the tab nav is stuck, scroll the panel top to just under it (`scroll-margin-top`), otherwise do not scroll.

### 3.3 Body: Chapters tab (default)

**Left column**
- Section header row: `Chapters` (Cormorant 44px) + right-aligned sort: `Oldest · Newest · Most loved` (caps 11px; active has 1px accent underline). Keep the existing **search** as a magnifier icon button at the far right that expands an inline field (existing `search` behaviour **[VERIFY]**).
- **Volumes** (existing `story_volume`): header row = `VOLUME I` kicker (accent) + volume title (Cormorant 32px) + right-aligned meta (`Chapters 1–16 · complete · 6 of 16 read`), then a 2px hairline progress bar for the reader's progress in that volume. Volumes are plain headers, not arches/tabs. If the story has a single implicit volume, omit the header. If the existing UI uses volume tabs for very long stories, keep a text switcher in the header row; it must not render as a card.
- **Chapter row** (grid `62px 1fr auto`, 19px vertical padding, 1px `--hw-pg-line-soft` bottom border): number (Lora 14px, faint, zero-padded) · title (Cormorant 25px/500) · meta cluster right-aligned (date, `N min`, heart + like count; the heart is the existing `toggle-chapter-like` button, ≥ 44px hit area via padding). Whole row is one link to the chapter; the like button is a separate control inside it (stop propagation).
- Rows load 10 per volume with `Show N more chapters` (text button with underline hairline). Do not virtualise before 500 chapters **[ASSUMPTION]**; the existing code renders all.
- **Current row**: accent-tinted gradient wash from the left (`rgba(accent, .09) → 0`), 2px accent bar on the left edge, bleeds 22px into the gutter, title weight 600, `RESUME · 14%` label and a 160px progress hairline under the title.
- **Early-access volume**: header gets an `Early access` pill (1px accent outline, caps 10px); its rows are collapsed into one dimmed row with lock icon and the unlock rule text ("Sixteen chapters, free on Sundays"). Never show the real titles of locked chapters unless the author allows it **[VERIFY existing rule]**.

**Right rail** (`aside`, sticky only if shorter than viewport; otherwise static)
1. **Continue card** — the only boxed element on the page: 14px radius, 1px `--hw-pg-line`, faint vertical gradient of text colour at .05 → .02. Label `Continue reading`, chapter title (Cormorant 32px), line `Chapter 7 · 11 min · picks up at 14%` (Lora italic 13.5px), 2px progress bar, full-width primary button. No progress → `Start reading` with chapter 1.
2. **Next chapter** — `Saturday, 8 pm` + `Chapter 29 · in 5 days`. Only when the author has a schedule; otherwise omitted.
3. **Latest** — latest chapter title, posted date, hearts.
4. **Author** — 46px initial/avatar circle (tint at .55, hairline ring) + name (Cormorant 19px 600) + `14 stories · 38k followers` + `Follow`. Author link → `/profile/…` (PR #119 behaviour; not the WP author archive).

Blocks 2–4 are separated by hairlines (`1px --hw-pg-line-soft`, 30px padding), no boxes.

### 3.4 Other tabs (layouts follow the mockups)

All use the same hero + tab nav, a section heading in Cormorant 44px, and the same two-column body unless stated.

**Overview** — `story-v3A-tab-overview.jpg`
- Left (max 700px): `About this story`; first paragraph is the lead (Cormorant 22px/1.65, full text colour), then Lora 18.5px/1.85 body at ~.84 alpha. **Author note**: `A NOTE FROM THE AUTHOR` kicker + italic Cormorant 24px quote with a 2px accent left rule (flat, no paper texture). Updates cadence + content notes as plain paragraphs. Below: `Readers also read` — 4 covers in a row (2:3, hairline ring, title Cormorant 21px + author), only if the recommendation source returns ≥ 3 stories **[VERIFY data source]**.
- Right rail: **Details** (`dl` rows with hairline between: Status, Updates, Started, Last chapter, Language, Word count, Reading time, Rating), **Tags** (outline chips: 1px ring, 12px sans, pill), **Author** block (same as Chapters rail). Existing **achievements** and **top fans** have no mockup: render them in the rail as plain text lists under Details with hairlines (no medals, no badges as boxes) **[ASSUMPTION]**. The old `.hw-about-stat` tiles are retired; their numbers live in Details and the Stats tab.

**Stats** — `story-v3A-tab-stats.jpg`
- Full width. Four "big numeral" cells in a hairline-bordered strip (Readers, Bookmarks, Chapter likes, Avg read-through; Lora 58px numeral with accent unit, caps label, accent delta line like `+318 this week`).
- `Readers per chapter`: one SVG area chart (accent line, accent→transparent fill, 4–5 hairline gridlines, 5 x-axis labels, one highlighted point). It is a plain area chart, not a "ridge silhouette". Two-column row below: `Rating breakdown` (5→1 bars, 4px, % right) and `Most-read chapters` (top 4 bars, count right).
- Only render metrics the story actually has. Percentile copy from the current Stats panel becomes one-line captions under a number. The chart needs an accessible summary and a data table (§7).

**Reviews** — `story-v3A-tab-reviews.jpg`
- Left column 320px, sticky (`top` = nav + tab nav + 24px): `READER RATING` kicker, score numeral (Lora 104px), 5 stars (accent, with `aria-label`), `2,318 ratings · 318 written reviews`, breakdown bars, outline button `Write a review` (opens the existing review modal; `View full breakdown` link stays reachable).
- Right: **Featured review** pull-quote (italic Cormorant 40px/1.25, hairline under) — one quote; the existing featured carousel may rotate up to 3 with a 8s crossfade, paused on hover/focus, static under reduced motion. Then `All reviews` with sort (`Helpful · Newest · Critical`). Review item: 38px initial circle, name (Cormorant 19px 600), stars, right-aligned `date · read to Ch. N`; title (Cormorant 28px); body (Lora 16.5px/1.8, max 660px); footer `♥ 142 found this helpful` (the existing `vote-review` button) — **drop `Reply`** unless a reply feature exists. Load more via a text button (the query is capped at 10; do not raise the cap).

**Art** — `story-v3A-tab-art.jpg`
- Heading `Fan art` + outline button `Submit art` (existing `data-hw-art-submit-modal`). Optional filter row (`All N · Characters · Maps · Scenes …`) **only if the submission model has categories** [VERIFY `HearthWriteStoryArt.php`]; otherwise omit.
- Gallery: **CSS multi-column masonry** (`column-count: 3`, gap 28px; 2 at ≤ 900px; 1 at ≤ 480px). The mockup used three flex columns and came out uneven; use `columns` + `break-inside: avoid`. Tiles: 6px radius, hairline ring, caption (Cormorant 21px) + credit/hearts (12px sans). Keep: lightbox on click, NSFW blur + click-to-reveal, the `⋯` menu (Report / Report user / Remove) as a real button with menu semantics.
- Empty state: one line of text + the Submit button. No sample art.

**Community** — `story-v3A-tab-community.jpg`
- Left: `Community` + sort (`Active · New · Top`) **[VERIFY: current panel is `hw_community_render_topics_panel()`; keep its data and sorts, restyle only]**. Topic row (grid `48px 1fr auto`): initial circle, title (Cormorant 27px; `Pinned` pill in accent outline), meta (`Started by X · last reply 2h ago`), reply count numeral (Lora 25px) + `replies`.
- Right rail: `JOIN IN` block (`Talk about it with 12.4k readers`, `Threads are spoiler-tagged by chapter.`, full-width primary `Start a thread`), `From the author` (latest author post), `Community guidelines` (2 lines). No campfire, no illustration.

### 3.2a Compact sticky bar (DECIDED by Tre, Oct 11)

Once the hero has scrolled away, the stuck tab bar gains the story's identity and the Continue action, so the reader never has to scroll back up to continue.

| Aspect | Spec |
|---|---|
| **What it is** | The existing stuck tab bar with two extra clusters: left = cover thumbnail + title; right = the Continue button (replaces `Share` / `Follow` while the bar is compact). The six tabs stay in the middle. One bar, not a second bar. |
| **Appear threshold** | When the hero's **action row** (the Continue / Add to shelf row) has fully left the viewport above the sticky offset (`top: var(--hw-global-nav-h)`). One IntersectionObserver on the action row (`rootMargin: calc(-1 * var(--hw-global-nav-h)) 0px 0px 0px`, threshold 0); `isIntersecting === false` and the row is above the viewport ⇒ compact. Never a scroll listener. It appears exactly when the hero's own Continue is no longer visible, so there is never a duplicate Continue on screen. |
| **Disappear** | As soon as the action row intersects again (scrolling back up). No hysteresis needed (the observer fires once per crossing). |
| **Height** | **64px, identical to the tab bar at rest**, so nothing shifts when it appears (CLS 0). Cover thumbnail 28×42px (2:3, 3px radius, hairline ring); title Cormorant 20px/500, one line, ellipsis, max-width 320px; Continue pill 40px high (min 150px), accent fill, label `Continue · Ch. 7` / `Start reading` / `Read again`. |
| **Transition** | Opacity 0→1 and 4px translateY, 160ms `--hw-ease-out`, with the stuck background. Under `prefers-reduced-motion` it appears instantly with no movement. |
| **Rendering** | Server-rendered once, inside the tab bar, with `hidden` + `inert` while the hero is visible; the observer toggles a class and removes `hidden`/`inert`. Continue is the hero's existing anchor, `a.hw-primary-btn` inside `.hw-action-row` (`HearthWriteStoryHeroRender.php`). Restyle that anchor; reuse its href and progress logic. It is not a `data-hw-action="continue"` control. Do not duplicate nonces or ids (use a class, not the hero anchor's `id`). |
| **Content states** | No progress → `Start reading` (chapter 1). Complete → `Read again`. No chapters published → no Continue; thumbnail + title only. No cover → the placeholder cover at thumbnail size. Long titles ellipsise (full title in `title`). Locked/early-access chapters never become the target. |
| **A11y** | Thumbnail `alt=""` (decorative; the title is adjacent). Title is plain text in a `span`, **not** a heading (the page has one `h1`). The cluster is not focusable; only the Continue button is, with the accessible name `Continue reading {title}, chapter 7` (or `Start reading {title}`). While hidden it is `inert`/`aria-hidden` so it is not in the tab order or the accessibility tree. Appearing does **not** move focus and is **not** announced (no live region). Contrast: same tokens as the hero (title ≥ 7:1, Continue label on accent ≥ 4.5:1, accent ≥ 4.5:1 on the stuck bar background, probed on all 5 backgrounds). Focus ring as elsewhere. Pointer target ≥ 40px (desktop), 44px (touch). |
| **Responsive** | ≥ 1100px: thumbnail + title + tabs + Continue. 721–1099px: thumbnail only (title hidden), tabs scroll if they do not fit, Continue shows the short label. |
| **Phone (≤ 720px)** | The top tab bar is unchanged (no thumbnail/title: no room). The **pinned bottom Continue bar (§5.1) is the compact bar on phone** and gains a 32×48 cover thumbnail on its left (thumbnail + two lines of text + Continue pill). Same appear rule (hero action row off-screen), same hide rules (footer, modal, keyboard). |
| **Tab switching** | Unchanged: `scroll-margin-top` accounts for nav + bar (64px constant). |
| **Not mocked yet** | Specified here only. Add to the next story mockup pass (stuck state at 1440, phone bottom bar with thumbnail). |
| **Tests** | Playwright: scroll past the action row ⇒ bar compact (Continue visible once on screen); scroll to top ⇒ `hidden`/`inert` restored; Tab key never lands on a hidden Continue; no CLS; axe clean; reduced-motion run; phone: bottom bar shows with thumbnail and clears the phone tab bar and safe area. |

## 4. Tokens and the variable contract

### 4.1 Naming

The mockups use short names (`--bg --tint --accent --text`). In production these must not collide with Kadence/WP globals, so they carry a prefix: **`--hw-pg-*`** ("page palette"). The same contract is used by every page in the rollout (`ROLLOUT-CHECKLIST.md` S1.5): a page that has no story colour sets `--hw-pg-*` from the pack; the story page overrides them from the cover. **[ASSUMPTION: prefix `--hw-pg-`; rename in one place if Tre prefers]**

| Variable | Mockup | Meaning | Source |
|---|---|---|---|
| `--hw-pg-bg` | `--bg` | the single page background (also painted on `body`, nav and footer so there is no seam) | cover-derived; fallback pack bg |
| `--hw-pg-tint` | `--tint` | glow/ring colour: radial glow behind the cover, avatar circles (at .5), cover shadow glow | cover-derived; fallback pack accent |
| `--hw-pg-accent` | `--accent` | primary button, active underline, links, current-row bar, progress fill | **cover-derived per story** (§4.3a), clamped for contrast; falls back to the pack accent when no cover / greyscale / a guard fails |
| `--hw-pg-on-accent` | `--on-accent` | text/icon on accent fill | computed: whichever of near-black / near-white passes ≥ 4.5:1 against the final accent (Day mockup: `#fff6e8` on a burnt amber) |
| `--hw-pg-text` | `--text` | body/headline colour | cover-hue-nudged only slightly; fallback pack text |
| `--hw-pg-bg-rgb`, `--hw-pg-tint-rgb`, `--hw-pg-accent-rgb`, `--hw-pg-text-rgb` | `--tint-rgb`, `--accent-rgb`, `--text-rgb` | comma-separated channels for `rgba()` | same as colour |

Derived, computed once from the above (declared in the token file, never per component):

| Variable | Value | Use |
|---|---|---|
| `--hw-pg-muted` | `rgba(text-rgb, .66)` dark · `rgba(text-rgb, .80)` Day | secondary text |
| `--hw-pg-faint` | `rgba(text-rgb, .58)` dark · `rgba(text-rgb, .68)` Day | labels, meta, inactive tabs. **Floor .55 on dark schemes, .66 on the Day scheme** (dark ink on ivory needs a higher alpha to reach 4.5:1) |
| `--hw-pg-ghost` | `rgba(text-rgb, .32)` | decorative only (separators, `·`); never carries meaning |
| `--hw-pg-line` | `rgba(text-rgb, .12)` dark · `.16` Day | hairlines that matter (tab bar bottom, strip borders, Continue card) |
| `--hw-pg-line-soft` | `rgba(text-rgb, .07)` dark · `.09` Day | row dividers |
| `--hw-pg-surf` | `rgba(text-rgb, .035)` | rare quiet fill (Continue card start) |
| `--hw-pg-glow` | `radial-gradient(48% 52% at 24% 30%, tint .42, tint .14 55%, transparent) , radial-gradient(40% 40% at 86% 4%, tint .20, transparent)` | the single soft glow, painted on `.hw-story-page::before` (absolute, `height: min(1150px, 130vh)`, `pointer-events:none`) |

**Mockup correction:** the mockup's faint text (`.42` alpha) measures 3.5:1 against the teal bg, which fails WCAG AA for 10–12px labels. Production floor for any text that carries meaning is `.55` (5.2:1 on the teal palette). `.42` or lower is decorative only. Probe contrast over the glow region, not only over flat `--hw-pg-bg`.

### 4.2 Fonts

`--hw-pg-font-display: "Cormorant Garamond", "Lora", Georgia, serif` (italic via Cormorant Italic, falling back to Lora Italic); `--hw-pg-font-body: var(--hw-font-body)` (Lora); `--hw-pg-font-ui: var(--hw-font-ui)` (DM Sans in the repo; the mockup used Inter). Numerals: Lora lining figures (`font-variant-numeric: lining-nums`) because Cormorant's old-style numerals read poorly at stat sizes. Self-host Cormorant (2 weights: 500 and 600, plus Italic 400) in `HearthWriteFonts.css`, `font-display: swap`, subset to Latin + Latin-Ext.

### 4.3 How the cover palette is derived

1. **When:** server-side on publish, on cover change, and by a one-off backfill. Store post meta `hw_cover_palette` (JSON, versioned: `{"v":2,"hue":183,"chroma":0.09,"tint":"#…","bg_dark":"#…","bg_light":"#…","accent_hue":72,"accents":{"ember_dark":"#…","ember_light":"#…","cinder":"#…","midnight":"#…","parchment":"#…"},"on_accents":{…same keys…}}` — each accent is already clamped against **that pack/scheme's own background**, or `null` to mean "use the pack accent"). Stories with no meta use the JS sampler that already exists in `HearthWriteStoryFrontendJS.js` (it sets `--hw-story-void` and friends today) as the fallback, mapped onto `--hw-pg-*`. Emit values as an inline `style` on `.hw-story-page` **and** mirror `--hw-pg-bg` onto `body` (the current code already syncs void/bg/ink to `body` for nav and footer) so there is no first-paint flash.
2. **Algorithm** (OKLCH; gd or Imagick on a 64px downscale, k-means with k=4, ignore pixels with L < 8% or L > 95% or chroma < .02):
   - `tint`: the cluster with the highest `chroma × population`, then clamp **L to 38–55%** and **chroma to ≥ .06** (if none reaches .06 the cover is near-greyscale: use the pack's tint, per the current "black-and-white covers dye a cool ink void" rule).
   - `bg_dark`: tint hue, **L 10–13%, chroma ≤ .03**. `bg_light`: tint hue, **L 96–97%, chroma ≤ .015**.
   - `text`: pack text, untouched in v1 (hue-nudging is out of scope).
   - `accent`: **derived per story** from the cover (Tre, Oct 11) by the procedure in §4.3a, once per pack/scheme background. The pack accent is the fallback.
3. **Hard guards** (run at write time and again in a PHPUnit/Playwright probe): text on bg ≥ 7:1 (body); accent ≥ 4.5:1 against the background it will sit on **and** against the glow-lightened background; `on-accent` ≥ 4.5:1 against the accent; if any guard fails, drop that value to the pack fallback; never fail the page.
4. **Never** blur or tile the cover image into the background. The background is flat colour plus the one radial glow.

### 4.3a Per-story accent: derivation, clamping, fallback

*Resolved by Tre, Oct 11: the accent colour changes with the story.* The same variable (`--hw-pg-accent`) drives the primary button, the active tab underline, the current-row bar and wash, progress fills, links and focus ring on the story page. Chrome outside the story page (global nav, footer) keeps the pack accent.

**Derivation (server side, in the same job as the tint; OKLCH):**
1. From the 4 k-means clusters, pick the **accent source** = the cluster that is *not* the tint cluster and has the highest `chroma × population × lightness-contrast-vs-tint`; if there is none (monochrome cover) use the tint cluster with its hue rotated by 0°. Take its hue `h` and chroma `c`.
2. For each target background `B` (ember dark, ember light, cinder, midnight, parchment): start at `L = 0.78` for dark backgrounds, `L = 0.45` for light; set `C = clamp(c, 0.09, 0.16)`; **walk L** (±0.01 steps, toward lighter on dark, darker on light) until **both** hold: (a) contrast(accent, `B`) ≥ **4.5:1** (and ≥ 4.5:1 against `B` lightened by the glow, i.e. `B` mixed 14% with the tint), and (b) contrast(`on-accent`, accent) ≥ **4.5:1** where `on-accent` is near-black (`L .16`) or near-white (`L .97`, whichever passes). Cap at ±0.20 L from the start; if the cap is hit, **reject** and use the pack accent.
3. Reduce chroma by 0.01 steps if the colour falls outside sRGB; never go below C = 0.06 (below that the "accent" is grey: use the pack accent).
4. Hue guard: if the accent hue is within ±12° of the pack's **error/danger** hue (red, ~25°) *and* C > 0.12, shift it +20° so a story button never reads as a destructive action. Genre colours (`--hw-genre-*`) are unaffected.
5. Store the results in `hw_cover_palette.accents` / `on_accents` (§4.3).

**Mockup check (teal story):** dark accent `#e8b266` on `#0a181a` = 9.5:1; Day accent `#8f5410` on `#f6f0e2` = 5.37:1 and `#fff6e8` on that accent = 5.69:1 (both AA). The Day accent is the same hue family as the dark one, darkened until it passes; this is the pattern the algorithm reproduces.

**Fallback order:** story meta present and every guard passed → derived accent; otherwise the JS sampler fallback (same clamp function, run client-side on a 64px canvas) → otherwise the pack accent. The variable is always defined (never unset) so a missing value cannot leave the button invisible. A story author never picks the accent (no custom colour field in v1), so the guard stack is the only protection.

**Test fixtures:** teal, warm red, violet, very bright yellow, very dark navy, greyscale, no cover. The probe asserts the four contrasts above in all 5 backgrounds and fails the build when any is < 4.5.

### 4.4 Pack and scheme fallbacks

Time of day picks the scheme for the ember pack: **Day = light/ivory, Dark = everything else.** The story page is a page without a scene, so it has **two looks only, Day and Dark** — Dusk and Night are the same Dark scheme here (Tre, Oct 11; no separate dusk/night tokens). Cinder, midnight and parchment are always dark (architecture doc §3.3). The user's Auto/Day/Dusk/Night switch overrides (Dusk and Night both select Dark on this page). The story page reads `html[data-hw-theme]` and `html[data-hw-scheme]`; it adds no new switch.

| Pack | Scheme | `--hw-pg-bg` fallback | `--hw-pg-tint` fallback | `--hw-pg-accent` | `--hw-pg-text` |
|---|---|---|---|---|---|
| ember | light (Day) | cover-derived `bg_light` (flat ivory tinted toward the story; Day mockup `#f6f0e2`) | cover tint at glow strength ~.27 / .09 (not the dark .42 / .14) | cover-derived (§4.3a); pack clay if none | near-black ink (mockup `#1a2a2b`) |
| ember | dark (Dusk and Night, one look) | cover-derived `bg_dark` (as in mockup A) | cover tint at .42 / .14 | cover-derived | cream |
| cinder | dark | **pack's own** deep brown void (cover does not recolour it) | cover tint, glow only | cover-derived accent, clamped against the cinder bg | cream |
| midnight | dark | **pack's own** near-black charcoal | cover tint, glow only | cover-derived accent, clamped against the midnight bg | cool cream |
| parchment | dark | **pack's own** warm dark charcoal | cover tint, glow only | cover-derived accent, clamped against the parchment bg | warm cream |

Rules:
- **Ember (default pack): the cover tints the whole background** — the full story-tinted `--hw-pg-bg` exactly as drawn in mockup A (dark) and in the Day draft (light). This is the behaviour of every mockup in `assets/story-v3A/`. *Resolved by Tre, Oct 11.*
- **Cinder, midnight, parchment: cover tint = glow only.** `--hw-pg-bg` is the pack's own base colour (`bg_dark` / `bg_light` from the palette are **ignored** in these packs). The single glow is still painted behind the cover with the cover tint, at a slightly lower strength (**~.32 / .10**, because the pack base is not hue-matched to the cover) so the page still reads as "this story" without the pack losing its identity. Everything else (hairlines, text, structure tokens) is the pack's. *Resolved by Tre, Oct 11.*
- The accent is per story in **all** packs, including cinder, midnight and parchment (§4.3a), clamped against whichever background is in effect (the pack's own base background in those three). *Resolved by Tre, Oct 11.*
- A pack's structure tokens (card face, nav, genre chips) stay unmodified in every pack.
- **Light scheme (Day, ember only) — recipe from the draft mockup (`story-v3A-day-chapters.jpg`):** `bg_light` flat ivory (`#f6f0e2`); glow = `radial-gradient(48% 52% at 24% 30%, tint .27, tint .09 55%, transparent)` plus a faint top-right one at .09; text `#1a2a2b` (dark ink, rgb channels `26,42,43`); muted `.80`, faint `.68`, hairlines `.16 / .09`; accent = darkened story accent (`#8f5410` for teal) with `#fff6e8` button text; cover shadow = soft neutral (`0 30px 50px -22px rgba(40,30,10,.45)`) plus a *faint* tint halo (`0 0 70px -24px tint .38`); Continue card = white at .55 with a soft shadow; current-row wash accent at .12; locked rows opacity .7 (not .55, which fails on ivory); grain is inverted (dark noise) at ≤ .05 and never over text; tab bar stays transparent at rest (no band). All text in the Day draft measures ≥ 4.5:1 (body ink 12:1+, faint ≈ 5.0:1 (4.8:1 over the glow), accent text 5.4:1).
- Use values from token files only. Hex appears nowhere in components, nowhere in `HearthWriteStoryPageCSS.css` outside the pack/token block.
- Genre chips keep `--hw-genre-*` (never remapped).

## 5. Phone layout (≤ 720px; tablet 721–1099 in §5.1)

`story-v3A-phone.jpg` (390px wide, shot at 2x).

Order, top to bottom, all on `--hw-pg-bg` with the glow anchored behind the cover (`24% 30%` becomes `30% 18%`, height 720px):
1. Global phone nav (existing; `--hw-phone-top-h`).
2. **Cover, left-aligned, 176px wide** (not centered, not full-bleed), 34px below the nav. Rim shadow + tint ring as desktop.
3. Kicker (11px caps accent), title (`clamp(40px, 13.8vw, 54px)` Cormorant 500/.96), byline (22px italic), synopsis (15.5px/1.7, clamp 4 lines + "Read more"), genre line (12px).
4. Stat strip: 4 cells, number Lora 21px, label 8px caps (no wrap).
5. **Full-width primary `Continue · Chapter N` (52px high)**, full-width outline `Add to shelf` beneath (Follow / Share move into a `⋯` overflow row on phone).
6. Progress row (full-width bar + one line of text).
7. **Tab nav**: horizontally scrolling (no scrollbar), 54px high, hairlines, active underline; 26px gaps; a right-edge fade mask (`mask-image: linear-gradient(90deg,#000 80%,transparent)`); active tab auto-scrolls into view on switch. `Share/Follow` are not in the phone tab bar; `Follow` lives in the Author block.
8. Chapters: `Chapters` heading (34px), volumes stack, rows grid `44px 1fr` with the meta line (date · min · hearts) under the title, 16px vertical padding, 44px min tap height. The current row bleeds to the screen edges. The right rail's content stacks **after** the chapter list in this order: Next chapter, Latest, Author (the Continue card is not repeated: the hero button and the pinned bar cover it).
9. Footer.

### 5.1 Pinned bottom Continue bar (new on phone; not in the mockup)

- Appears when the hero Continue button has scrolled out of view (IntersectionObserver on the hero action row) and disappears when the footer enters view or a modal/sheet/keyboard is open (`body.hw-modal-open`, `visualViewport` shrink).
- 56px high + `env(safe-area-inset-bottom)`; sits at `bottom: calc(var(--hw-phone-tab-h, 0px) + env(safe-area-inset-bottom))` so it never covers the phone tab bar **[VERIFY whether the story page shows `--hw-phone-tab-h`]**. Background `rgba(var(--hw-pg-bg-rgb), .92)` + blur 12px (solid when unsupported), 1px `--hw-pg-line` top hairline.
- **This bar is the phone version of the compact sticky bar (§3.2a, decided).** It carries a 32×48px cover thumbnail (`alt=""`) on the left, then the text and pill below.
- Content: left, two lines (`Chapter 7` caps 10px faint; chapter title Cormorant 18px, ellipsis); right, accent pill `Continue` (44px high, min 108px wide). The whole bar is one link; the pill is the visual affordance.
- Reserve space: `.hw-story-page { padding-bottom: calc(56px + env(safe-area-inset-bottom)) }` on phone only while the bar exists, so the footer never hides behind it.
- Guests and readers with no progress also get the bar, with the label `Start reading` and chapter 1: after scrolling, it is the main CTA for everyone.

### 5.2 Tablet 721–1099px

Same structure as desktop with: cover `260px`, title 64px, gap 48px; the body collapses to one column at ≤ 1023px with the rail content **above** the list for the Continue card only (Continue card first, then chapters), and Next/Latest/Author **below** the list. Tab bar keeps Share/Follow on the right (it fits at 768). Art masonry 2 columns.

## 6. States

### 6.1 Chapter states (Chapters tab)

| State | Row treatment | Notes |
|---|---|---|
| **unread** | number faint, title full text colour, meta faint | default |
| **read** | title muted (`--hw-pg-muted`), number at .6 opacity, 13px accent check at .8 after the title | source: `hw_tracking_marks` (completed keys), fallback `completed_chapters` meta |
| **current** (the Continue target) | accent wash, 2px left bar, bold title, `RESUME · NN%` label, 160px progress hairline | exactly one per story; absent for new readers (then chapter 1 gets a quiet `START` label instead, no wash) |
| **early-access / locked** | the volume gets an `Early access` pill; its rows are one collapsed dim row (opacity .55) with a lock icon and the unlock rule | not clickable; the row exposes `aria-disabled="true"` and its text states why it is locked |
| **upcoming/scheduled** | not shown in the list (the rail's Next chapter covers it) | |
| **new** (posted < 7 days) | a small `NEW` caps label in accent after the title; no dot, no glow | optional [ASSUMPTION] |

State is never colour-only: read has a check icon + text for AT, current has a text label, locked has an icon and text.

### 6.2 Page and tab states

| Situation | Rendering |
|---|---|
| First paint (before palette JS/meta) | Server inline `--hw-pg-*` from meta, else pack fallback. No transition on first paint. |
| Guest, no progress | `Start reading` replaces Continue; progress row hidden; Continue card says `Start reading · Chapter 1`. |
| Story with no cover | The existing placeholder cover (ember tokens) + pack fallback palette (no derived tint). |
| Chapters empty (author published none) | `Chapters` heading + one line "The first chapter hasn't been posted yet." + Follow button; Continue/Start buttons hidden; stat strip hides chapter/words cells. |
| Reviews empty | Score column shows `No ratings yet`; right column: one line + `Write a review`. |
| Art empty | One line + `Submit art` (when the viewer is eligible, else the eligibility rule in one line). |
| Community empty | One line + `Start a thread`. |
| Stats with too little data | Replace numerals/charts with one line: "Stats appear once the story has at least N readers." (N from existing thresholds **[VERIFY]**). |
| Loading | Panels are server-rendered, so no tab skeletons. Only **custom lists** (menu) and **load more** show a text `Loading…` with `aria-busy`. No shimmer. |
| Error (AJAX fails) | Existing `hwToast` for actions; inline retry text for list loads. |
| Offline / `?hw_room=0` | The legacy page (flag off) must still render unchanged. |

## 7. Accessibility

- Landmarks: `header` (hero, `h1` = title only once), `nav aria-label="Story sections"` for the tabs, `main` unchanged, `aside aria-label="Story details"` for the rail.
- **Tabs pattern**: `role="tablist"` with `role="tab"`, `aria-selected`, `aria-controls`; `role="tabpanel"` with `aria-labelledby`; roving tabindex; Left/Right/Home/End move and activate; the hash updates. Existing `data-hw-tabs` JS is the single owner of this logic; extend it, do not fork.
- Contrast: body/headline text ≥ 7:1, secondary text ≥ 4.5:1 (`--hw-pg-faint` ≥ .55 alpha), accent text/underline ≥ 3:1 for non-text and ≥ 4.5:1 for text, Continue label on accent ≥ 4.5:1 — verified in ember Day + Dark and the three dark packs (5 looks) × per-story palettes (incl. a very light-hue and a near-grey cover), probing **over the glow**.
- Focus: visible `:focus-visible` ring (2px `--hw-pg-accent`, 2px offset), ≥ 3:1 against both bg and glow. Never `outline: none` without a replacement.
- Targets ≥ 44×44px on phone (chapter rows, chapter-like buttons and the Follow toggle via padding, tabs 54px high, pinned bar pill 44px).
- Stars: `role="img"` + `aria-label="4.6 out of 5, 2,318 ratings"`. Progress bars: `role="progressbar"` with `aria-valuenow` and a text equivalent next to it. Chapter row link text includes the chapter number and title; the like button has `aria-pressed` + `aria-label="Like chapter 7"`.
- Chart: `<figure>` with `<figcaption>` summary ("Readers per chapter fall from 12.4k at chapter 1 to 6.1k at chapter 48") and a visually-hidden `<table>` of the data; decorative SVG `aria-hidden`.
- Covers: `alt="Cover of {title}"`. Decorative glows are CSS, not images.
- Reduced motion: no transitions on tab switch, glow is static, featured-review rotation off. Zoom to 200% without horizontal scroll; the 2-column body collapses on narrow *CSS px* (not just device width).
- Modals (ratings, art submit, cover zoom, lightbox) trap focus and return it (existing behaviour; do not regress).

## 8. Motion (minimal)

Tokens from `frontend/src/tokens/motion.css` (`--hw-duration-fast`, `--hw-ease-out`). Everything below is ≤ 200ms and removed under `prefers-reduced-motion`.

| What | Motion |
|---|---|
| Tab switch | Panel opacity 0→1 over 140ms; no slide; underline moves instantly (or 160ms transform) |
| Row hover (desktop only) | title colour to full text, row background `rgba(text-rgb,.03)`; no translate |
| Buttons | existing Controls kit press/hover; no glow pulses |
| Stuck tab bar | background fades in 160ms |
| Pinned Continue bar (phone) | translateY 100% → 0, 180ms; hides instantly |
| Progress bars | width set on render, no count-up |
| Shared-element transition cover → reader | **not part of this spec** (arch §7.2 view transitions are Phase 4) |

Forbidden: parallax, scroll-linked glow movement, flame/lantern flicker, floating particles, hover tilt on the cover, shimmer skeletons.

## 9. Mapping to existing code **[VERIFY paths before editing]**

All under `wp-content/themes/kadence-child/` unless noted. Production may run PHP from WPCode snippets (`KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` default `false`; `archive/wpcode-snapshots/` has an old snapshot). Confirm which copy is live before touching `HearthWriteStoryHeroRender.php`, and sync per `docs/story-page-system.md` ("WPCode vs child theme loading").

| Concern | File / selector | Change |
|---|---|---|
| Server HTML for hero, tabs, panels | `PHP/HearthWriteStoryHeroRender.php` (`hw_story_hero_shortcode_html`); helpers `PHP/HearthWriteStoryHeroShortcode.php` | Add class `hw-story-page--room` on `<section class="hw-story-page hw-story-page--quiet-stage" data-hw-story-root data-story-id>` when `hw_room_ui_enabled()` (flag from arch §8.4). Reorder/rename hero markup to the §3.1 grid (cover column, info column: kicker, h1, byline, synopsis, tags, stat strip, actions, progress). Drop `.hw-hero-bg` dye-void layer when `--room`. Keep `data-hw-action` attributes, nonces, JSON-LD, shortcode contract (`[hearthwrite_story_hero]`), `.hw-tabs[data-hw-tabs]` + `.hw-tab-panel[data-panel]` ids (`chapters, overview, stats, reviews, art, community`). |
| Cover palette | new `PHP/HearthWriteCoverPalette.php` [new file] + `HearthWriteAuthorDashboardStoriesCover.php` (cover change hook) [VERIFY] | compute + save `hw_cover_palette` (§4.3); emit inline vars. WP-CLI backfill command. |
| Palette fallback in JS | `JS/HearthWriteStoryFrontendJS.js` (cover sampler that sets `--hw-story-void`, `--hw-bg*`, `--hw-flame*`, `--hw-gold*`, `--hw-text*`) | When `--room`: write `--hw-pg-*` instead; stop writing `--hw-flame*`/`--hw-gold*` on `.hw-story-page`; keep body sync. Add IntersectionObserver for stuck tab bar and pinned bar. Tab ARIA/keyboard in the existing tab handler. |
| Styles | `CSS/HearthWriteStoryPageCSS.css` (+ `.min.css` via `cd frontend && npm run minify:theme`) | New block `/* STORY ROOM A */` scoped `.hw-story-page--room …`; legacy rules that fight it get `:not(.hw-story-page--room)` **in the same PR** (CSS Standards rule). Retire under `--room`: dye-void hero, `.hw-about-stat` tiles, glass cards, chapter-grid card styling, hero action dock. |
| Tokens | `frontend/src/tokens/room.css` [new, arch §2.1] + `CSS/HearthWriteRoomTokens.css` PHP mirror; pack adapters in `CSS/HearthWriteThemePacks.css` ⇄ `frontend/src/theme/packs.css` | Declare `--hw-pg-*` with pack fallbacks (§4.4). Hex only here. |
| Fonts | `CSS/HearthWriteFonts.css`, `frontend/src/tokens/typography.css` | Cormorant 500/600 + Italic. |
| Controls | `CSS/HearthWriteControls.css` (`.hw-btn`, `.hw-chip`, `.hw-tabs`, `.hw-badge`) | Do **not** fork. Story tab nav restyle is scoped `.hw-story-page--room .hw-tabs`; the shared kit changes belong to Phase 1 (S1.3). |
| Art tab | `PHP/HearthWriteStoryArt.php` (`hw_story_art_render_tab`) | Markup for columns masonry; keep AJAX + moderation; no new endpoints. |
| Community tab | `hw_community_render_topics_panel()` | Restyle rows; data unchanged. |
| Reviews | `PHP/HearthWriteReviewStore.php` (`hw_review_cards()`, called from `HearthWriteStoryHeroRender.php`) | Markup only; keep the 10-item cap + load more. `hw_hero_get_reviews()` does not exist. |
| Chapter list | `hw_hero_get_chapters`, `HearthWriteStoryStructure.php` (volumes/arcs) | Markup only; one state class per row (`is-read/is-current/is-locked`). |
| Boost / trust / ads mocks | `HearthWriteStoryBoost.css`, `HearthWriteStoryTrust.css`, `HearthWriteStoryAdsMock.css` | Not restyled in this spec; check they don't break on `--room` (no external ads in the story chrome per ad rules). |
| Docs to update when shipped | `docs/story-page-system.md`, `docs/css-system.md`, `docs/frontend-catalog.md` | Replace "Quiet Stage / dye-void" prose with this spec's structure; add `--hw-pg-*` token group. |

## 10. Acceptance checklist (story page)

**Design fidelity**
- [ ] Layout matches the locked A mockups at 1440, 1280, 1024, 768, 390 (screenshots attached to the PR, side by side with the mockup PNG).
- [ ] One continuous background: no visible seam between hero and content at any scroll position or width; nav, footer and `body` share `--hw-pg-bg`.
- [ ] Only one glow layer exists in the DOM/CSS; no scenery, no illustration, no parallax, no grain over text (this is the story page only; other pages follow their own Atmosphere level).
- [ ] Compact sticky bar (§3.2a): appears when the hero action row leaves the viewport, hidden + `inert` otherwise, 64px (CLS 0), one Continue on screen at a time; phone bottom bar carries the cover thumbnail.
- [ ] The hero is the **full hero on all six tabs** and is byte-identical across tabs (screenshot diff of the hero region between tabs = 0).
- [ ] Accent: a teal, a crimson and a violet story show different button/underline colours; the guard probe passes (≥ 4.5:1 accent vs bg and on-accent vs accent) in ember dark/light, cinder, midnight, parchment; greyscale and no-cover fall back to the pack accent.
- [ ] Ember shows the full story-tinted background; cinder, midnight and parchment keep their own base background with the glow only (screenshots of the same story in all four packs).
- [ ] Cover is 2:3, ≥ 260px wide on desktop, left-aligned; phone cover 176px left-aligned.
- [ ] Only the Continue card is a boxed surface; everything else is whitespace + hairlines.
- [ ] All six tabs match their mockups; hero is identical across tabs.

**Tokens and code**
- [ ] No hex or one-off font sizes in the story CSS outside the token/pack block; all colours via `--hw-pg-*` / `--hw-*`.
- [ ] Legacy rules scoped out with `:not(.hw-story-page--room)` in the same PR; `?hw_room=0` shows the legacy page unchanged.
- [ ] `hw_cover_palette` computed on publish/cover change and backfilled; guards fall back to pack values; unit test covers dark, light, greyscale and very bright covers.
- [ ] Data contracts unchanged: AJAX actions + nonces, `data-hw-action`, `[hearthwrite_story_hero]`, JSON-LD, tab hash keys.
- [ ] `npm run minify:theme` run; `.min.*` committed.

**States**
- [ ] read / current / unread / early-access / locked verified with real data; empty and error states for each tab.
- [ ] Guest and logged-in with and without progress.

**Responsive**
- [ ] ≤ 720 verified on a real phone (Tre smoke) and 390/360 emulation: tabs scroll with fade, pinned Continue bar shows/hides correctly, bar clears the phone tab bar and safe area, no horizontal overflow.

**Pack × time × palette**
- [ ] ember Day + Dark and cinder/midnight/parchment (5 looks; no separate dusk/night), each with 3 story palettes (teal-like, warm red, violet) plus no-cover and greyscale-cover: screenshots + contrast probe pass (see ROLLOUT-CHECKLIST QA matrix). The Day screenshot is compared side by side with `story-v3A-day-chapters.jpg`.

**A11y and perf**
- [ ] axe: 0 serious/critical; keyboard tab pattern; focus ring visible; reduced-motion run; 200% zoom OK.
- [ ] Lighthouse mobile ≥ 80 (no regression vs. the legacy page); story CSS added ≤ +20 KB gzip **[ASSUMPTION budget]**; no new blocking requests (fonts `swap`).
- [ ] Docs updated (§9 last row); concept mockups linked in the PR.

## 11. Implementation order inside the story PR(s)

1. Tokens + `--hw-pg-*` + pack fallbacks (Phase 0/1 shared; no visual change).
2. `hw_cover_palette` compute + backfill + guards (no visual change).
3. Markup + CSS for hero, tab nav (sticky), Chapters tab, rail — flagged.
4. Remaining five tabs (one PR per two tabs is fine; ≤ ~600 changed lines excluding `.min.*`).
5. Phone: layout + pinned bar.
6. Light-scheme pass after the Day mockup is approved.
7. Pack × time × palette matrix run; fix; Tre phone smoke on `develop` with `?hw_room=1`.

## 12. Open items specific to this page

**Resolved by Tre, Oct 11**
1. ~~Day (ivory) mockup for the story page~~ — **wanted; draft made** (Chapters 1440 + phone). Needs Tre's sign-off; other tabs in Day are pattern-derived.
2. ~~Per-story accent vs pack accent for the primary button~~ — **per story**, clamped, pack accent as fallback (§4.3a).
3. ~~Does the hero stay on every tab or compact to a slim bar on non-Chapters tabs?~~ — **full hero above every tab** (§3, §3.2).
4. ~~Whether a cover-derived `bg` should be applied in cinder/midnight/parchment or only the glow~~ — **glow only** there; ember keeps the full story-tinted background (§4.4).
5. ~~Props and scenery elsewhere~~ — the no-scenery rule is **story-page-only**; props are kept site-wide; Home keeps its scene.

6. ~~Sticky compact bar after the hero scrolls away~~ — **decided: yes** (§3.2a). Resolved by Tre, Oct 11.
7. ~~Dusk vs Night on this page~~ — **collapsed**; the story page has Day and Dark only. Resolved by Tre, Oct 11.

8. ~~Per-story accent in cinder/midnight/parchment~~ — **applies in every pack**, clamped against each pack's background. Resolved by Tre, Oct 11.

**Still open (this page): sign-offs only**
1. The compact sticky bar and the phone bottom bar with thumbnail are not mocked yet; add them to the next story mockup pass.

## 13. Lightweight mockup build recipe (for future mockups)

The paths in this section (`assets/story-v3A/src/`, `day.py`, `build.py`) are not in the repo. Generators that shipped are in `design/assets/pipeline/` (moved from `docs/design/room/assets/pipeline/` in P0-09; plan §9.5 #38). The steps below are the old recipe, kept as history.

Goal: a believable mockup in minutes, with no heavy generator pipeline.

1. One shared stylesheet (`assets/story-v3A/src/story6.css`): `:root` palette variables (`--bg --tint --accent --text` + `-rgb`), fonts via `@font-face` from `src/fonts/`, then the page CSS.
2. `build.py` has small Python functions that return HTML strings (`nav()`, `heroA()`, `tabs()`, `chapters_list()`, `rail()`, one function per tab) and a `page(name, palette, body, W)` that writes a self-contained `name.html`. Example content lives in a `STORIES` dict; palettes in `PALS`. Covers come from `covers.py` (a handful of SVG templates: lantern, sunburst, constellation, monogram, arch, leaf, deco); replace with a real cover `<img>` when you have one.
3. Render with `shot.py` (Playwright + Chrome): `python3 shot.py story-v3A-chapters 1440`, phone: `python3 shot.py story-v3A-phone 390 2`. Look at the PNG, fix the CSS, re-render. A full set (page + 5 tabs + phone + palette variants) is a few minutes.
3a. **Day variant:** `assets/story-v3A/src/day.py` imports `build.py`, adds a `day` palette (`bg #f6f0e2`, `text #1a2a2b`, `accent #8f5410`, `on #fff6e8`) and a ~15-line CSS override block (alpha tokens, glow strength, grain invert, card shadow), then calls the same builders: `python3 day.py && python3 shot.py story-v3A-day-chapters 1440 && python3 shot.py story-v3A-day-phone 390 2`.
4. Convert to JPG q88 for docs: `PIL.Image.open(png).convert('RGB').save(jpg, quality=88)`.
5. Rules for mockups: example content only, label "Concept mockup · example content", no hex in production code copied from mockups (map to tokens), keep the same palette variable names so a mockup can be re-themed by editing 5 values.
