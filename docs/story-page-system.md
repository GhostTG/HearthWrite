# Hearthwrite story page architecture

Engineering reference for the **singular `story` experience**: hero shell, tabbed panels, chapter TOC, reviews, stats, and client-side interaction wiring. The story **reading** experience on singular `chapter` is a separate stack (chapter reader + discussion).

| Concern | Primary implementation |
|---------|-------------------------|
| Hero + tabs + server HTML | [`HearthWriteStoryHeroRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStoryHeroRender.php) (`hw_story_hero_shortcode_html`); helpers in [`HearthWriteStoryHeroShortcode.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStoryHeroShortcode.php) |
| Story interactions (AJAX) | [`HearthWriteCoreSystems.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCoreSystems.php) |
| Story / chapter assets | [`functions.php`](../wp-content/themes/kadence-child/functions.php) (`HearthWriteStoryPageCSS.css`, `HearthWriteStoryFrontendJS.js`) |
| Chapter read + discussion | [`HearthWriteChapterReader.js`](../wp-content/themes/kadence-child/JS/HearthWriteChapterReader.js), [`HearthWriteChapterDiscussion.php`](../wp-content/themes/kadence-child/PHP/HearthWriteChapterDiscussion.php) |

Related docs: [`interaction-system.md`](interaction-system.md), [`tracking-system.md`](tracking-system.md), [`database-schema.md`](database-schema.md).

---

## Story page philosophy

1. **Server-first shell:** The story landing page is mostly **PHP-rendered HTML** from `hw_story_hero_shortcode()` so SEO and first paint do not depend on a heavy JS bootstrap.
2. **Progressive enhancement:** `HearthWriteStoryFrontendJS.js` attaches to `[data-hw-story-root]` and uses **`fetch` + `FormData`** to `admin-ajax.php` for toggles, lists, reviews, and chapter likes. If `window.HearthwriteCore` is missing, AJAX paths fail gracefully (guard in JS).
3. **Single root contract:** All interactive UI lives under **`.hw-story-page`** with **`data-hw-story-root`** and **`data-story-id`** so one script instance can scope queries and POST the correct `story_id`.
4. **Table-backed reviews:** Written reviews + star ratings live in **`hw_story_reviews`** (via `hw_review_upsert` / `hw_interaction_type_homes()`). The `story_interaction` CPT is **retired for reviews** — only `chapter_progress` still requires CPT writes. Helpfulness votes stay in **`hw_review_votes`**. See [`interaction-system.md`](interaction-system.md).
5. **Tracking-backed progress bar:** “Chapters completed” for the progress ring prefers **`hw_tracking_marks`** (`mark_type = hw_chapter_completed_reader_keys`) and falls back to **`completed_chapters`** meta on the `chapter_progress` interaction when marks are unavailable.
6. **Separation from chapter reader:** The story page **lists** chapters and handles social/reviews; the **chapter** template runs the inline reader, scroll tracking, and per-chapter discussion (different CSS/JS enqueue in `functions.php`).

---

## Hero architecture

### Shortcode and auto-injection

- **Shortcode:** `[hearthwrite_story_hero]` → `hw_story_hero_shortcode` (thin loader in [`HearthWriteStoryHeroShortcode.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStoryHeroShortcode.php); HTML in `hw_story_hero_shortcode_html`). Registered in [`functions.php`](../wp-content/themes/kadence-child/functions.php) on `wp_loaded` priority 1.
- **Optional `id`:** Defaults to **`get_the_ID()`** when omitted; must resolve to `post_type === 'story'`.
- **Auto-hero:** `hw_auto_render_story_hero` filters `the_content` at priority **20** on singular `story` main query when the post body **does not** already contain the shortcode—so editors can omit the shortcode and still get the full layout.

### Clay S5 (current paint)

The story page is the clay **S5** remount. It replaces both Quiet Stage and the Room story composition; the two sections below are historical and describe markup that no longer renders. Room story assets (`HearthWriteRoomStory.css/.js`, `HearthWriteRoomStoryBand.css/.js`) are deleted, and the `hw_room_story_*` enqueue hooks are permanent no-ops (no soft-disable flag).

- **Render:** `hw_story_hero_shortcode_html()` in `HearthWriteStoryHeroRender.php` emits `.hw-story-page.hw-story-page--clay`. The shortcode, `data-hw-story-root`, `data-story-id`, `hw_story_nonce` and all `data-hw-action` hooks are unchanged. About, Stats and Reviews panels render from `HearthWriteStoryClayTabs.php`; the genre-based Related rail from `HearthWriteStoryRelated.php` (`hw_story_related_ids()`, 15 min transient, no fake stats).
- **Hero:** one raised `.lib-slab`. Cover sits in a recessed `.md-well`. CapStats (views, chapters, then a star and a one-decimal rating) sit outside that well, directly under it. The title’s top lines up with the cover image; the author name sits tight under the title. Genre links are plain icon + name (no chip). Status is sentence case. The blurb is roman. Guest: `Start reading` + a compact `+ Want to Read`, then a recessed tool row for Share / Add to list / Report / Follow. An empty reader status and `none` are unset, so the secondary CTA is `+ Want to Read` (same label as the story modal). Saved statuses keep their own labels. Reader (has progress): `Continue · Ch. N`, Follow (`.cfol`, bookmark), `Chapter X of Y` progress bar. Pack achievements from `hw_home_pack_badge_keys()` are not in the hero.
- **Support:** Boost and Tip sit in `.hw-story-support` under the hero as two raised action cards (icon, title, and a call to action). Each opens a dialog (`.hw-review-modal`, same backdrop, close, and Escape path as the cover modal) that holds the existing lead, pool, amount field, messages, and login / Buy Embers links. They are not inline disclosures and not text links in the tool row. An empty reader status uses a compact `+ Want to Read` control beside Start reading. Pack achievement names in About are visually hidden until hover or keyboard focus; the name stays in the accessibility tree.
- **Tabs (order):** Contents, Reviews, About, Stats, Art, Community. Contents shows at most 20 rows per page (pager in `JS/HearthWriteStoryClay.js`), PART groups, date, reading time and chapter likes (`toggle-chapter-like`). About is the Author's Note plus a Details rail (no synopsis, no schedule block). Community is the clay S5 thread list (`HearthWriteStoryClayCommunity.php`) over live `hw_community_list_topics` data — Active/New/Top sorts client-side; “From the author” is omitted (no live field). Reviews prefer a 5→1 histogram from `hw_review_store_star_counts()` when overall ratings exist; otherwise category bars.
- **CSS:** `CSS/HearthWriteStoryPageCSS.css` (handle `kchw-hw-story-page`) is only an `@import` list of `HearthWriteStoryClayPage.css`, `...Overlays.css`, `...Contents.css`, `...About.css` (About, Stats, Art, Community paint) and `...Reviews.css`. Clay tokens only; no hex outside `CSS/tokens/`. The hero (`header.hw-story-hero.lib-slab`) is a raised tray: the Kadence header reset excludes `.hw-story-hero`, and the cover sits at the start of the tray with a 28px column gap.
- **JS:** `HearthWriteStoryFrontendJS.js` still owns tabs, sorting, menus, reviews, likes, and the story dialogs (cover, Boost, Tip). `HearthWriteStoryClay.js` adds the contents pager, Share, the Tip submit hook, and Community Active/New/Top reorder. `hwApplyCoverDye` is skipped on clay pages.

### Which hero is on screen

Two paints exist. Only one runs for a given request.

| Flag | Hero |
|------|------|
| Room **off** (default: `hw_room_ui_enabled()` is false unless `?hw_room=1`, `HW_ROOM_UI`, or user meta `hw_room_beta`) | **Quiet Stage**, described below. The hero is a content-sized dye-void stage. It is not forced to the viewport height. |
| Room **on** | [`HearthWriteRoomStory.php`](../wp-content/themes/kadence-child/PHP/HearthWriteRoomStory.php) composes the Room story page. **Band A** is on unless `hw_room_story_band` is filtered off (`HearthWriteRoomStoryBand.php`, class `hw-story-page--band`). |

**Band A (Room on).** A full-width band sits directly under the global nav: title, author, chips, Continue, Follow, reader status, Add to list / Share / Report, and progress. The cover hangs from the band into a left column (`--hw-b-left: 300px`, cover width 260px). Below that, three columns: Figures / Author / Top fans; About plus Contents, Reviews, Art, Stats, Community; Rating / Achievements / Support. On a phone, a Details tab holds the side columns. The continue chapter (chapter 1 for a new reader) is inlined under the story as a real reader stream (`data-hw-chapter-layout-v1`, `data-hw-reader-embed="story"`). Scrolling morphs the band into a 58px reader bar (`HearthWriteRoomStoryBand.js`). The Room story shell is `min-height: 100vh`. The band itself is content height, not a separate `100vh` block. Its background is a cover-derived tint (`hw_room_story_band_tint`: hue kept, saturation capped, lightness set so cream text reads), falling back to `--hw-sb-tint`. Day/Dark colours are the S1 / D1 tokens; type on the band is IBM Plex Sans and IBM Plex Serif. Turning the band filter off leaves the earlier Room r5 layout.

### Layout regions

- **`<section class="hw-story-page hw-story-page--quiet-stage" data-hw-story-root data-story-id="…">`** wraps everything when the Room flag is off.
- **Hero (`.hw-hero.hw-hero--dye-void`):** Cover (zoom modal) as a 2:3 object in `.hw-cover-column` (Quiet Stage cover uses fluid `clamp(148px, 8.2vw, 210px)` — full size only on ultrawide). **Dye-void** geometric atmosphere on `.hw-hero-bg`. The cover stays an object; `HearthWriteStoryFrontendJS.js` samples it and sets `--hw-story-void`, `--hw-bg*`, `--hw-flame*`, `--hw-gold*`, and cream `--hw-text*` on `.hw-story-page`, and syncs void/bg/ink onto `body` so footer/nav chrome match (no ivory flash). CSS first-paint defaults on `body.single-story` are already dark charcoal + cream ink before JS runs. Black-and-white covers dye a cool ink void instead of ember. The placeholder image keeps the ember tokens. Under the Room story surface, a story with no featured image uses `hw_room_cover_url($id, 'hero')` instead of that external placeholder. Flag off still uses the placeholder, and the sampler still skips it. Title, author, genre/tag pills, synopsis, **Read** CTA plus compact **action dock**. Score column is typographic; **View full breakdown** under the score opens the existing rating modal (no persistent rating rail beside tabs).
- **Stage scale:** Quiet Stage caps the column at `min(1500px, 62.5vw)` and fluid-scales hero chrome so **1920 and below** keep ultrawide-like proportions (more gutter, smaller cover/title) instead of a zoomed full plate.
- **Progress:** percent + time-left estimate from `hw_story_word_count_cached` ÷ 225 wpm.
- **Ledger (`.hw-story-ledger`):** Views, followers, reviews (`rating_count`), chapters, words, avg words/chapter, updated date.
- **Stage (`.hw-story-stage`):** Full content-width tab column (Chapters default). About is the author’s note, then pack achievements under that note, then the details rail (tags live on the rail). Art submit is a CTA bar that opens a modal (`data-hw-art-submit-modal`).
- **Hero badges:** the visible strip is pack artwork from `hw_home_pack_badge_keys()` (real story meta only). Chapter like hearts in Contents are filled only when the current user has liked that chapter.
- **Featured reviews carousel** (when data exists): lives in the Reviews tab.

### Story polish CSS

Chapter-grid, review-card, and quiet glass polish lives in **`HearthWriteStoryPageCSS.css`** (POLISH PASS), scoped under `.hw-story-page`. About metrics use **`.hw-about-stat`** tiles; progress / chapter fills are solid ember gradients without shimmer. The shortcode no longer inlines `#hw-inline-polish-v2`.

### Icons dependency

`hw_story_hero_safe_icon()` calls **`hw_icon()`** when the Icons Pack loads first; otherwise logs once and returns empty string. **`functions.php`** documents load order: Core → Icons → Story Hero when using child PHP; WPCode deployments must preserve that order.

Genre links (`hw_pack_icon_html()` in `HearthWriteIconsPack.php`) and cover/related `CapStats` (`hw_story_clay_icon()` / `hw_story_clay_capstats_html()` in `HearthWriteStoryRelated.php`) share the unified **Editorial Nib & Wash** SVG family (`assets/hw-icons/` + `frontend/src/shared/hw-icons/svg/`, inline `currentColor`, crescent moon for Horror) and the sitewide **Rating · Views · Chapters** order.

---

## Tab system

### Markup

- **Nav:** `<nav class="hw-tabs" data-hw-tabs>` with buttons targeting panels (implementation detail in CSS/JS—panels use `data-panel`).
- **Panels:** `<div class="hw-tab-panels">` containing `<section class="hw-tab-panel …" data-panel="…">`.
- **Default active:** `chapters` panel has **`is-active`** in PHP. Hash keys (`#overview`, `#art`, …) still open that tab on load.

### Panel keys

| `data-panel` | Role |
|----------------|------|
| `overview` | Author notes, metric tiles (`.hw-about-stat`), achievements, tags, and “top fans” when populated. |
| `stats` | Discovery / engagement metrics, charts, percentile-flavored copy. |
| `chapters` | TOC: search, sort controls, optional **volume** tabs, chapter rows with like + link. |
| `reviews` | Review list, filter/sort, compose modal, vote buttons. |
| `art` | **Shipped** — fan submissions, author review queue, approved gallery (`hw_story_art_tab_enabled`, default on). |
| `community` | **Shipped** — compact topics panel via `hw_community_render_topics_panel()`. |

### Loading behavior

- **No lazy HTTP tab fetch:** All tab HTML is **rendered in the initial shortcode output**. Switching tabs is **client-side** (class toggles / visibility)—no per-tab REST loads in the current story frontend bundle.
- **Exception:** **Custom lists** populate via **`hw_get_custom_lists`** when the list UI initializes (`renderCustomLists()` in `HearthWriteStoryFrontendJS.js`).
- **Hash tabs:** `#art` (and other panel keys) open that tab on load.

---

## Art tab (fan submissions)

Fan artwork is **never auto-published**. Code: [`HearthWriteStoryArt.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStoryArt.php). Studio queue: [`HearthWriteAuthorDashboardArt.php`](../wp-content/themes/kadence-child/PHP/HearthWriteAuthorDashboardArt.php).

| Step | Behavior |
|------|----------|
| Submit | Logged-in, email verified, 7-day account age (`hw_calling_account_age_ok` with `art_submit`). License checkbox logged as `license_agreed_at`. Optional **NSFW** self-tag (`is_nsfw`). Caption ≤280. Rate: registry 8/300s + 3/story/day. |
| Screening | Remote Sightengine-compatible hook via `HW_ART_MODERATION_URL` / `HW_ART_MODERATION_API_USER` / `HW_ART_MODERATION_API_SECRET`. Flagged never enters the author queue (`status=held`, `screen_status=flagged`). Local PHP cannot detect CSAM. Without a provider, `hw_story_art_allow_unscreened` is true only when `WP_DEBUG`; production holds as `held`. NSFW self-tag is a viewer warning only — it does not replace screening. |
| Author queue | `status=pending` + `screen_status=pass` only. Approve writes `hw_story_art_tab`; decline stays private. Immediate vs daily digest (`hw_art_notify_cadence`). Pending older than 75 days → `auto_archived` (submitter not notified). Authors can **Report user** and **Stop submissions** (story meta `hw_story_art_banned`) from the **review queue**. |
| Public tab | Quiet Stage: a compact **Share artwork** CTA bar opens `data-hw-art-submit-modal` (same form as before). Below it, a single **Art** gallery of approved rows (newest `published_at` first), attributed to the submitter. Click opens a larger lightbox. Authors (and logged-in viewers) get a corner **⋯** menu: Report / Report user (author) / Remove. NSFW pieces are blurred for other viewers until click-to-reveal (author/submitter see clear). |
| Deferred | Approve-with-edit, bulk actions, featured surfacing, jobs-board merge, XP. |

AJAX (`hw_story_nonce`): `hw_story_art_submit`, `hw_story_art_review`, `hw_story_art_remove`, `hw_story_art_notify_pref`, `hw_story_art_mod` (report/ban/unban).

---

## Review system

### Data model

- Each reader’s review is a row in **`hw_story_reviews`** (one per `reader_key` × story) with rating dimensions, recommend flag, and review HTML. Legacy CPT hold IDs may still appear for old rows.
- **Helpfulness:** `hw_ajax_vote_review` writes **`hw_review_votes`** (`vote_value` ±1) and updates denormalized helpfulness counts on the review row / story aggregates. Story hero UI uses **`hw_vote_review`** only.

### Story hero listing

- `hw_hero_get_reviews($story_id)` — `WP_Query` for up to **10** recent reviews (not full catalog).
- Cards expose **`data-review-*`** attributes for client sort/filter (score, date, helpful, written flag).

### Submit flow

- Modal form: star sliders (`data-hw-star-slider`), optional advanced dimensions, textarea `interaction_review`, recommend toggle.
- **`hw_ajax_submit_review`** — upserts **`hw_story_reviews`** via `hw_review_upsert()`, adjusts story rating aggregates, fires `hw_metrics_after_interaction_change` when present.

### Client-side list behavior

- **`HearthWriteStoryFrontendJS.js`:** `sortAndFilterReviews()` mirrors the small inline script on `DOMContentLoaded` (filter/sort). Both reorder DOM nodes; keep behavior in sync if editing one path.

---

## TOC system (Chapters tab)

### Server output

- **`hw_hero_get_chapters($story_id)`** — `WP_Query` chapters by `story` meta, **orderby date ASC** (initial order).
- **Volumes:** `hw_story_get_volumes` + per-chapter `chapter_volume_id` / `chapter_arc_id` produce grouped markup (`data-hw-toc-volumes`, `data-hw-volume-group`, `data-hw-arc-group`, `data-hw-arc-chapter-list`) when volumes exist; otherwise a flat **`[data-hw-chapter-list]`** list. The public name is the volume title (`hw_story_volume_public_name`). "Volume N" is only the fallback when that title is empty.
- Each **`.hw-chapter-item`** carries **`data-*`** for client sort/search: `data-date`, `data-title`, `data-number`, `data-likes`, read-state classes.

### Client behavior (`HearthWriteStoryFrontendJS.js`)

- **`sortChapters()`** — reorders nodes in the DOM; supports `asc` / `desc` / `chapter-asc` / `chapter-desc` / `title` / `likes`.
- **`[data-hw-chapter-search]`** — filters by title substring (case-insensitive).
- **Volume tabs** — `setupTocVolumeTabs()` shows/hides volume groups then re-sorts within visible groups (including arc sub-lists when `data-arc-grouped="1"`).

### Chapter likes

- Buttons use **`data-hw-action="toggle-chapter-like"`** with chapter id.
- **`hw_ajax_toggle_chapter_like`** — `INSERT IGNORE` / `DELETE` on **`hw_chapter_likes`**, returns count; hero UI should update `data-likes` if displayed (sort uses it).

---

## Stats system

- **Stats tab** renders from **story post meta** populated by tracking + metrics + snapshot-adjacent systems: unique readers, follow/favorite counts, completion, bounce, return rates, fan scores, momentum/hidden gem/bingeability, etc.
- **Benchmark context:** `hw_hero_build_achievements()` still reads **`get_transient('hw_discovery_benchmarks')`** when called. The clay hero does not call it.
- **No live aggregate SQL** on story page view for the tab—numbers are **denormalized meta** (see [`discovery-ranking.md`](discovery-ranking.md)).

---

## Progress systems

| Signal | Source on story page |
|--------|------------------------|
| **Read URL** | `hw_get_continue_reading_url($story_id)` (chapter progress interaction + chapter query fallback). |
| **Last read chapter id** | `hw_get_last_read_chapter_id` for badges in TOC when implemented in markup. |
| **Progress %** | `hw_hero_reader_completed_chapters_for_story` ÷ chapter count × 100. |
| **Completed chapter count** | **Primary:** SQL `COUNT(DISTINCT chapter_id)` on `hw_tracking_marks` for `hw_chapter_completed_reader_keys` for this reader. **Fallback:** `completed_chapters` array meta on `chapter_progress` interaction. |
| **Time remaining** | `hw_story_word_count_cached` (recomputed on chapter save via the chapter catalog) × (100 − progress%) / reading speed assumption. |

**Logged-in vs guest:** Progress uses **`hw_tracking_reader_key()`** when available so it aligns with chapter completion marks from the reader.

---

## Community / discussion systems

Three separate talk products — do not conflate:

| Channel | Job | Code |
|---------|-----|------|
| **Community** (story tab + `/communities/`) | Long-form story/genre topics | Data/AJAX in [`HearthWriteCommunity.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCommunity.php); board HTML in [`HearthWriteCommunityRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCommunityRender.php) (`hw_community_render_topics_panel`, compact pulse on story tab). Full rooms use a right rail for capped members + room rules (`hw_community_list_members` / `hw_community_rules`); polished charcoal panels in `HearthWriteCommunity.css` |
| **Discussion** (chapter reader) | Chapter-local comments | [`HearthWriteChapterDiscussion.php`](../wp-content/themes/kadence-child/PHP/HearthWriteChapterDiscussion.php) + reader JS |
| **Reviews** (story tab) | Ratings + written judgment | Ratings / review AJAX |

Story tab Community is live (not a placeholder). Chapter Discussion stays chapter-scoped. Visual language: polished product UI (not aged parchment).

---

## Reader state systems

| State | Storage | Story surface |
|-------|---------|----------------|
| **Follow / favorite** | `story_interaction` CPT + **`hw_reader_interactions`** row | Hero buttons; counts from meta. |
| **Reader shelf** | `story_interaction` + table row `reader_status` | Dropdown + `hw_set_reader_status`. |
| **Chapter progress** | `story_interaction` type `chapter_progress` | Continue reading URL; optional fallback for completed set. |
| **Guest → user** | `hw_merge_reader_identity` on login | Merges table rows + tracking; story hero reads new key on next load. |

**`hw_find_interaction()`** prefers the **table** row (`hw_db_get_interaction`) then falls back to **`WP_Query`** on `story_interaction` for legacy rows—hero buttons rely on this.

---

## Interaction buttons (`data-hw-action`)

Handled centrally in **`HearthWriteStoryFrontendJS.js`** (delegated clicks inside `[data-hw-story-root]` and portaled modals):

| Action | AJAX `action` | Notes |
|--------|----------------|--------|
| `toggle-interaction` | `hw_toggle_interaction` | `type`: `follow` \| `favorite`. |
| `set-reader-status` | `hw_set_reader_status` | `status`: `want_to_read` … `none`. |
| `toggle-chapter-like` | `hw_toggle_chapter_like` | `chapter_id`. |
| `vote-review` | `hw_vote_review` | `review_id`, `value` ±1. |
| `toggle-custom-list-story` | `hw_toggle_custom_list_story` | `list_id`. |
| Custom list create / fetch | `hw_create_custom_list`, `hw_get_custom_lists` | From list menu UI. |
| Modals / dropdowns | (no AJAX) | Cover + review modals moved to `body` for stacking context. |

All authenticated and **nopriv** handlers use **`check_ajax_referer('hw_story_nonce', 'nonce')`**.

---

## Data flow (high level)

```mermaid
flowchart TB
  subgraph server [PHP shortcode]
    H[hw_story_hero_shortcode]
    M[Post meta + WP_Query chapters/reviews]
    T[hw_reader_interactions via hw_find_interaction]
  end
  subgraph browser [Story frontend JS]
    J[HearthWriteStoryFrontendJS]
    F[fetch admin-ajax.php]
  end
  subgraph wp [WordPress]
    A[AJAX handlers CoreSystems]
    DB[(hw_* tables + postmeta)]
    CPT[story_interaction posts]
  end
  H --> M
  H --> T
  J --> F --> A --> DB
  A --> CPT
```

---

## Frontend behavior (summary)

- **Tabs:** Click handlers toggle `is-active` on tab buttons and matching panels (see JS—single source for tab logic).
- **Dropdowns:** Positioned fixed under trigger; reparented to `document.body` with **`hw-body-dropdown`** for overflow escape.
- **Modals:** Review + cover modals portaled to `body`, **`hw-modal-open`** on body while open.
- **Stars:** `data-hw-star-slider` syncs hidden inputs for review submit payload.
- **Story view:** Initial track call if present in JS (`hw_track_story_view`) for total/unique view meta.
- **Cover dye:** `hwApplyCoverDye()` samples `img.hw-cover` and sets `--hw-story-void` and the related tokens. It skips that sample only when the hero has `data-hw-palette="meta"`. Nothing stamps that attribute yet (P1B-02), so the sampler still runs. Server-side `hw_cover_palette` is story meta (see [`database-schema.md`](database-schema.md)); it is not read by the page in this slice.

---

## Backend rendering

- **One function output:** `hw_story_hero_shortcode` builds the entire `.hw-story-page` tree (hero + tabs + modals + inline assets).
- **Heavy queries:** Chapter list and review list capped or bounded (`reviews` query `posts_per_page` = 10 in `hw_hero_get_reviews`—note: “all reviews” UX may need pagination if extended).
- **Word count:** `hw_story_word_count_cached` plus per-chapter `hw_chapter_word_count` and ordered `hw_story_chapter_ids` refreshed on chapter save (`hw_story_refresh_chapter_catalog`); hero/TOC/reader minutes use meta instead of scanning `post_content`.

---

## AJAX dependencies

| `action` | Handler | Used on story page |
|----------|---------|-------------------|
| `hw_toggle_interaction` | `hw_ajax_toggle_interaction` | Follow / favorite |
| `hw_set_reader_status` | `hw_ajax_set_reader_status` | Shelf |
| `hw_track_story_view` | `hw_ajax_track_story_view` | Views (if wired in JS) |
| `hw_submit_review` | `hw_ajax_submit_review` | Review modal submit |
| `hw_vote_review` | `hw_ajax_vote_review` | Helpful votes |
| `hw_toggle_chapter_like` | `hw_ajax_toggle_chapter_like` | TOC hearts |
| `hw_get_custom_lists` | `hw_ajax_get_custom_lists` | List picker |
| `hw_create_custom_list` | `hw_ajax_create_custom_list` | New list |
| `hw_toggle_custom_list_story` | `hw_ajax_toggle_custom_list_story` | Add/remove story in list |

**Shared nonce:** `hw_story_nonce` in POST as `nonce`, mirrored in `window.HearthwriteCore` from `functions.php` inline merge.

---

## Important shortcodes

| Tag | Callback | Notes |
|-----|----------|--------|
| `hearthwrite_story_hero` | `hw_story_hero_shortcode` | Primary story UI. |
| *(chapter layout v1)* | `hw_chapter_layout_v1_render` (same file) | **Chapter** cinematic shell—not the story CPT page. |

---

## Important functions

| Function | Role |
|----------|------|
| `hw_story_hero_shortcode` | Full story page markup. |
| `hw_auto_render_story_hero` | Prepends hero when shortcode absent. |
| `hw_hero_get_story_id` | Resolves story id from atts / global post. |
| `hw_hero_get_chapters` / `hw_hero_get_reviews` | Queries backing lists. |
| `hw_hero_reader_completed_chapters_for_story` | Progress count (marks + fallback). |
| `hw_hero_build_achievements` | Still defined. The clay page does not call it. Pack artwork from `hw_home_pack_badge_keys()` renders under the author’s note in About (`hw_story_clay_achievements_html`). |
| `hw_find_interaction` / `hw_create_interaction` / `hw_db_upsert_interaction` | Reader state + scalability (Core Systems). |
| `hw_get_continue_reading_url` / `hw_get_last_read_chapter_id` | Progress deep links (Tracking1). |
| `hw_story_art_render_tab` / `hw_story_art_submit` handlers | Art tab gallery, queue, license submit, screening. |
| `hw_chapter_reader_resolve_*` | Asset path resolution when hero also loads reader snippets from WPCode. |

---

## Important CSS systems

| Asset | Enqueued when | Notes |
|-------|----------------|--------|
| [`HearthWriteStoryPageCSS.css`](../wp-content/themes/kadence-child/CSS/HearthWriteStoryPageCSS.css) | `is_singular('story')` | Main story chrome, tabs, cards, variables (`--hw-gold`, etc.), including polish-pass chapter/review rules. |
| *(not on story CPT)* | `HearthWriteChapterReader.css` | Chapter reader only. |

---

## Dependencies

- **WordPress:** shortcodes, `the_content` filter, `WP_Query`, AJAX API, post meta, transients.
- **Pods / CPT:** `story`, `chapter`, `story_interaction`, `story_volume`, taxonomies `genre`, `story_tag`, `story_status`.
- **Child theme JS:** `HearthWriteStoryFrontendJS.js` requires **`HearthwriteCore`** (inlined in `functions.php` when CoreSystems is not loaded—minimal `{ ajaxUrl, nonce }`).
- **Optional:** `hw_icon()` from Icons Pack; WPCode snippet ordering per `functions.php` comments.

---

## Architectural principles

1. **Do not duplicate interaction business rules in JS** — buttons send minimal payloads; authoritative toggles live in PHP + tables.
2. **Preserve shortcode contract** — `[hearthwrite_story_hero]` remains the explicit integration point for non-auto pages.
3. **Table + CPT dual write** where `hw_db_upsert_interaction` mirrors reader status for counts without scanning all interaction posts.
4. **Scoped CSS** — prefer `.hw-story-page` descendants; avoid global `body` overrides except modal open state already namespaced.

---

## UI consistency principles

- **Ember / parchment palette** — story CSS uses dark warm surfaces, gold accents, serif display for titles.
- **Iconography** — single `hw_icon` system for hero, chapter reader, homepage for visual parity.
- **Motion** — short pulse classes (`hw-action-pulse`, `hw-action-pulse-inline`) for feedback; keep subtle per Hearthwrite CSS standards.

---

## Scalability considerations

1. **Chapter query loads all published chapters** for the story into the TOC—acceptable for typical serial lengths; very long works may need virtualized lists or pagination in a future iteration.
2. **Review query default limit (10)** in `hw_hero_get_reviews` may not match “show all reviews” UX; increasing it raises HTML weight and DOM sort cost.
3. **Progress SQL** in `hw_hero_reader_completed_chapters_for_story` runs a **`COUNT(DISTINCT chapter_id)`** over marks—indexed, but still O(chapters) parameter list; monitor on huge backlists.
4. **Inline CSS/JS size** in shortcode increases TTFB/HTML payload—prefer migrating stable rules into `HearthWriteStoryPageCSS.css` when polish stabilizes.
5. **Dual review sort implementations** (inline script + main JS)—risk of drift; consolidate if extending filters.

---

## WPCode vs child theme loading

[`functions.php`](../wp-content/themes/kadence-child/functions.php) defines **`KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP`** (default `false`) so production can run PHP from WPCode snippets without duplicate function definitions. **`kchw_hw_bootstrap_hearthwrite_hero_php`** loads `HearthWriteStoryHeroShortcode.php` from disk when the hero helpers are missing. Hero/chapter HTML is lazy in `HearthWriteStoryHeroRender.php`. **`wpcode_snippet_output` filter** strips snippet **434** on singular story when the child theme serves story JS to avoid duplicates.

---

## Related documentation

- [`interaction-system.md`](interaction-system.md) — reader keys, interaction types, review vote schema.
- [`tracking-system.md`](tracking-system.md) — marks, progress, chapter AJAX (not on story CPT but feeds progress bar).
- [`database-schema.md`](database-schema.md) — `hw_reader_interactions`, `hw_review_votes`, `hw_chapter_likes`.

---

*Last reviewed against `HearthWriteStoryHeroRender.php` (shortcode HTML, tabs, inline polish), `HearthWriteStoryHeroShortcode.php` (helpers + loader), `HearthWriteStoryFrontendJS.js` (TOC/sort/reviews/actions), `functions.php` (enqueue + HearthwriteCore shim), and `HearthWriteCoreSystems.php` (AJAX action names).*
