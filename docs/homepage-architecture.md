# Hearthwrite homepage and discovery architecture

Engineering reference for the **snapshot-driven homepage**, how it stays decoupled from **live ranking queries**, and how it relates to **collections / Explore** snapshots. Primary implementation: [`HearthWriteHomeSnapshot.php`](../wp-content/themes/kadence-child/PHP/HearthWriteHomeSnapshot.php) (snapshot builder), [`HearthWriteHomepage.php`](../wp-content/themes/kadence-child/PHP/HearthWriteHomepage.php) (`[hearthwrite_homepage]`, `hw_homepage_shortcode`). Supporting ranking helpers: [`HearthWriteRankingBenchmarks.php`](../wp-content/themes/kadence-child/PHP/HearthWriteRankingBenchmarks.php). Presentation: [`HearthWriteHomepage.css`](../wp-content/themes/kadence-child/CSS/HearthWriteHomepage.css) (child theme `functions.php` enqueues `kchw-hw-homepage`; legacy inline path may still exist in `hw_homepage_enqueue_assets()`).

---

## Homepage philosophy

1. **Offline-first lists:** The homepage does **not** run `ORDER BY` discovery queries on every page view. It reads a precomputed option, **`hw_home_snapshot_v1`**, containing story ID lists and metadata computed on a schedule.
2. **Thin render path:** Request-time work is mostly `get_post_meta` / card hydration for a **small capped set** of IDs (e.g. 6–8 stories per rail), not full-catalog scans.
3. **Separation of concerns:** **Tracking / interaction systems** maintain rolling metrics on stories (`hw_momentum_score`, `hw_recent_unique_reader_count_7d`, etc.). The **snapshot builder** consumes those fields, applies **gates** and **ranking composites**, and persists **curated ID lists**.
4. **Presentation stays off the snapshot write path:** The H3 hero is a spine carousel of real stories (recent opens, then featured / popular / trending). Dev-only dummy cards may appear in the JSON; they never write the snapshot, and H3 does not paint them.
5. **Collections is parallel:** Explore / collections pages use **`hw_collections_snapshot_v1`**, rebuilt on its **own** cron hook—not the homepage option.

---

## Snapshot architecture

| Artifact | Storage | Purpose |
|----------|---------|---------|
| **`hw_home_snapshot_v1`** | Option `HW_HOME_SNAPSHOT_OPTION` | Canonical homepage payload: IDs, limits, norms, featured id, flags, `generated_at`. |
| **`hw_featured_config`** | Option `HW_HOME_FEATURED_CONFIG_OPTION` | Manual featured story list + `manual_single` / `manual_rotation` + `current_index`. |
| **Build lock** | Option `hw_lock_home_snapshot` (autoload off) | Atomic build mutex, 5-minute TTL. `hw_build_lock_acquire('home_snapshot')`. |
| **Diagnostics** | Transient `hw_home_last_snapshot_diagnostics` | Per-story gate diagnostics, environment, low-data flags (admin / ops). |
| **Last manual rebuild** | Transient `hw_home_last_rebuild_result` | Result of forced admin rebuild (short TTL). |

**Collections (separate):**

| Artifact | Storage |
|----------|---------|
| `hw_collections_snapshot_v1` | Option `HW_COLLECTIONS_SNAPSHOT_OPTION` |
| Lock / cron | `hw_lock_collections_snapshot` (option), `hw_collections_rebuild_snapshot_event` |
| Admin UI | Tools → **HW Collections snapshot** |

---

## Rendering flow

1. Page contains shortcode **`[hearthwrite_homepage]`**.
2. `hw_homepage_shortcode()` runs:
   - `hw_homepage_enqueue_assets()` — registers empty handle, inlines **file contents** of the homepage stylesheet on disk (see theme `css/` / `CSS/` path note above).
   - `hw_home_get_snapshot()` — loads `hw_home_snapshot_v1`.
   - For each section: `hw_home_get_snapshot_section_ids('trending_ids' | …)` → `hw_home_hydrate_snapshot_ids($ids, $limit)` — turns IDs into card arrays via `hw_home_get_story_card_data()` (published stories only).
3. **Featured hero ID** comes from `snapshot['featured_id']` (set during snapshot build), not a separate query.
4. **Continue reading** uses **live** reader state (`hw_reader_interactions` + `chapter_progress`, fallbacks to featured/recent) — intentional UX personalization outside the static lists.
5. **Platform stats** row uses `hw_home_get_platform_stats_row()` — **cached transient** (`hw_home_platform_stats_v2`, 15 minutes); not part of `hw_home_snapshot_v1`.

`body_class` adds `hw-homepage-bleed` when the singular page content includes `[hearthwrite_homepage]` (`hw_homepage_is_bleed_page`).

---

## Homepage sections (as implemented)

React island (`frontend/src/sections/home/HomeApp.tsx` → `HomeH3`, flag `HW_HOMEPAGE_REACT`). Approved and on `develop` as of 2026-11-18 (PRs #165 and #166). `HomeApp` mounts only H3. Earlier Evening Desk, r14, and O3 layouts are not mounted.

Paint: `HomeH3.tsx` / `HeroH3.tsx` plus layout in `sections/home/h3/home-h3.css`. Shared shelf, controls, and captions live in `frontend/src/shared/h3/` (`h3-tokens.css`, `h3-components.css`, spine, follow-pill — P0b #189). Explore (#180) and Collections consume the same kit. Colours and buttons come from `CSS/tokens/` (`--hw-rp-*`, `--hw-btn-*`, `--hw-r-*`) via `hw_enqueue_design_tokens()`. **Sitewide** `html[data-hw-palette]` / `data-theme` is **dark | light** only (day/night switch on the wood plank nav; persisted as `hw:sitePalette` / `hw_ui_scheme`). Ember and Sepia remain **chapter-reader settings** (`hw:readerTheme`, plus Sepia paper on `hw:roomReader:v1`) — not site chrome. Hero box is **465px** with pager `.hnav` **12px** under the plank and **64px** to “New this week” (`.sec` / `.sec.first`). With the wood nav in-flow, `.hstage` top is **24px** (not the old 92/96 overlay offset) so that leftover sits inside the hero box. Type is DM Sans (UI), Cormorant Garamond (display), and Lora (serif). Gradients and glows on this page are intentional (wall glow, grain, palette glow tokens; wood plank matches shelf `--hw-rp-w*`).

| Order | Section | Data | What it paints |
|-------|---------|------|----------------|
| 1 | Hero spine carousel | `h3.hero` + `h3.hero_meta` + `reading_ritual` | Up to 10 stories: the reader's recent opens first (max 5), then featured / popular / trending / most-read. Opened books show chapter, percent, and minutes left. Streak sits on the hero. |
| 2 | New this week | `new_this_week` + `prompt` | Cover row (up to 6 on desktop) and the Weekly Prompt card. Captions are title, author, and reader count. |
| 3 | Trio | `latest` / `followed_updates`, `most_boosted`, `rising_writers` | Latest updates (All / Following, 4 rows), Most boosted (5 rows), Rising writers. |
| 4 | Genre stacks | `h3.genres` | “What’s burning right now?” — a cover on a stack of cloth flats. Caption is real view and story counts. Links to Explore. Not drawers or cabinets. |
| 5 | Quick reads | `quick_reads` | Shortest stories by `hw_story_word_count_cached`, under the O3 word cap. |
| 6 | Author Collections | `h3.authors` | Sets of at least two stories by one author. Spines open the same way as the Story shelf. Follow is a member follow (`hw_social_follow_toggle`). |
| 7 | Story shelf | `h3.stories` / `h3.order` | Spine row. Sorts: date, readers, genre. Click opens the cover in the row. |
| 8 | Footer | `h3.footer` | About, Guidelines, Help, Privacy, Terms. |

On desktop wider than 1180px the page sets CSS `zoom` so the hero and the New this week captions end just above the fold (zoom stays between 1 and 1.8, and the layout width stays at least 1240px). Below that width there is no zoom. At scroll 0 the global nav has no fill, border, shadow, or backdrop blur, so `.wallglow` and `.grain` show through it (`html.hw-h3-home`). Past 8px (`html.hw-h3-scrolled`) the existing scroll vignette fades in and hide-on-scroll still tucks the bar. The Room scene frost (`blur(16px) saturate(1.2)`) stays on other Room pages.

**Payload.** `GET hw/v1/home` is still `hw_home_build_public_payload()`. `hw_home_h3_extend_payload()` in [`HearthWriteHomeH3.php`](../wp-content/themes/kadence-child/PHP/HearthWriteHomeH3.php) adds `h3` (story rows, hero ids, genre stacks, author sets, follow state, footer). By default the full `hw_home_o3_extend_payload()` path is **off** (`apply_filters('hw_home_extend_o3_payload', false)`); H3 still receives slim list keys via `hw_home_h3_attach_legacy_list_keys()` (`new_this_week`, `quick_reads`, `rising_writers`). `most_boosted` and probe filtering still use r14 helpers. Opt in to the legacy O3 payload (genre tile stats, prompt entries, featured opening, `has_current_book`) with `add_filter('hw_home_extend_o3_payload', '__return_true')`. `HearthWriteHomeO3.php` lazy-loads on first H3 home request. Story rows include `hw_spine_public` when the story has a cover, otherwise a cloth colour from the slug. H3 drops dummy cards (`is_dummy` or a non-positive id) and does not invent counts: Most boosted uses real ember totals and fills the rest of the five rows with real stories at 0 boosts.

**Locks the H3 paint follows.** Section headers are the title only. Art is CSS, SVG, and real covers. Cover hover (genre, excerpt, View more, Follow) stays inside the cover. Story Follow is `hw_toggle_interaction` with `type=follow`. A cover click opens `ExploreRoomModal` (the Room attribute is set only while that modal is open). Empty lists render nothing; they are not filled with fake books.

> Snapshot still builds trending, popular, and hidden-gem ID lists for Explore, Collections, and the hero pool. Reading streak (`reading_ritual`) counts consecutive **active days** (homepage visit, login, or chapter complete) via `hw_reader_streak_touch`, with Mon–Sun `week_marks` from the day log. `flags.preview_fill` may still pad list arrays on local/dev; H3 does not paint those dummies.

The live homepage is the H3 island (`frontend/src/sections/home/h3/HomeH3.tsx`), not the Evening Desk table above. Current rails, in order: hero, **Trending** (trending cards, falling back to new-this-week when that list is empty, plus the weekly prompt at the end of the row; prompt stack ~180px so carousel `--sg` stays near the other face-out shelves; next `snav` sits on the cover-rail edge, not over the prompt), **Recently updated** (horizontal shelf, All / Following), **Top genres**, Quick reads, Author Collections, Story shelf. Each rail scrolls sideways through the rest of its list and stops on a whole card. Side buttons sit on both ends. There is no scrollbar and the wheel is left to the page. The side buttons turn a whole page of cards (the first clipped card becomes the left edge), mouse click-and-drag is the secondary navigator and settles on a card, and touch / trackpad swipe scroll natively. Do not put `content-visibility: auto` on the shelf sections: it measured about 42 ms per scroll frame against about 7 ms without. The home REST payload is prefetched from `wp_head` (`window.__hwHomePayloadPromise`) so it overlaps the bundle download. Covers sit on the plank; titles and authors sit under it. Every face-out list (Trending, Recently updated, Quick reads) uses one cover size, `COVER_W` (144 px, 2:3) with the shared `SHELF_VARS` gap and padding; genre stacks, author sets and story-shelf spines scale from the same step. The Weekly prompt stays stuck to the right of Trending while that row scrolls. Under a story card the caption is title and author; rating and reads show in the cover hover. Author Collections keeps one cover per set: choosing a spine returns that set's other cover to a spine, and the row does not shift left. **Iteration 2 (hero polish, 2026-11).** Approved mockup `home-2-hero.html`. Title, author, the two CTAs, and the reading streak share one `.ibx` block on the hero plank (54px display title scaling, clearer secondary button edge, larger streak labels and day dots, firmer spine contact shadows). The bloom opacity is reduced (`.hbd` 0.48 dark, 0.32 light/sepia) so the title stays crisp; cover-anchored glow geometry from PR #172 is unchanged. Hero width stays capped at 1440px. Shelf rails below use the same outer width as the hero plank via sitewide `--hw-layout-content` (aliased as `--h3-plank-w`) with `--hw-layout-edge` / `--h3-edge` 72px (desktop), 40px (≤1180px), 16px (phone): **1296px** at 1920 and 1600, **1296px** at 1440, **1222px** at 1366, **1136px** at 1280, **358px** at 390. Explore, Collections, Library, and other hubs share this token — do not remount per-page stage widths.

The hero cover glow hugs the featured cover. The bloom and the wall wash are children of the cover container (`.hrow .disp`), centred with `left`/`top: 50%` and `translate(-50%, -50%)`, so they follow the cover at every width, including under 1600px and on the phone. The bloom is 121.36% of the cover width (the old 250px on a 206px cover) at aspect 250/370, blurred 22px. The wash box is 252.43% of the cover width (the old 520×480 ellipse) with the same colour stops: an inner ellipse at 36.54% × 43.75% fading out by 60%, and an outer ellipse at 50% × 50% fading out by 56%. The cover shadow stays `0 0 28px -8px` in the palette glow colour. Because the wash is only as large as the cover, it does not run down the rails. Story preview modals use an ember paper skin (Hearth or Ledger), not the midnight blue accent. Homepage backdrop trials live in [`tools/archive/design-kit-mockups/homepage-backdrops.html`](../tools/archive/design-kit-mockups/homepage-backdrops.html) and are not on the live page.

---

## Featured system

**Config** (`hw_home_get_featured_config()`):

- `mode`: `manual_single` | `manual_rotation`
- `story_ids`: admin-curated list of story IDs
- `current_index`: cursor for rotation

**Selection** (`hw_home_select_featured_id($eligible_story_ids)`):

- Filters configured IDs to **published** stories present in the current catalog query.
- **`manual_rotation`:** picks `valid_ids[index]`, then increments `current_index` (modulo) and **persists** via `hw_home_save_featured_config` **each snapshot build** — so rotation advances on cron, not on every page hit.
- **`manual_single`:** first valid ID.

**Fallback featured id in snapshot:** If selection yields `0`, snapshot uses first available: **trending[0]** → **popular[0]** → **recent[0]**.

**Hero integration:** `hw_home_build_hero_slides` always tries **Featured Story** label first using `hw_home_get_story_card_data(featured_id)` where `featured_id` in snapshot is the resolved featured id from build.

---

## Ranking separation

**Where scores come from**

- **Discovery / momentum / hidden gem** scores (`hw_momentum_score`, `hw_hidden_gem_score`, …) are **maintained by tracking + metrics pipelines** (e.g. `hw_tracking_recalc_discovery` in [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php)), not recomputed from scratch inside the homepage render.

**What the snapshot build adds**

- **`hw_popularity_score`** is (re)written for **every published story** during `hw_home_build_snapshot_v1()` using `hw_home_compute_popularity_score()` — blending unique readers, follows, and rating confidence, optionally via `hw_ranking_popularity_from_benchmarks()` when benchmark packs exist.
- **Benchmark pack:** `hw_ranking_build_benchmark_pack($rows)` builds site-wide sort vectors; `hw_ranking_composite_for_metric_slug()` supplies normalized composites for:
  - **Trending:** metric slug **`momentum`** (after activity + momentum gates).
  - **Popular:** **`popularity_stored`** (after popularity + reader/rating gates).
  - **Hidden gems:** **`hidden_gem`**.
- **Persistence side effects:** `hw_ranking_persist_site_benchmarks_option`, `hw_ranking_sync_discovery_transient_from_profiles`, `hw_ranking_persist_story_percentile_meta` — keep site percentile context aligned (feeds discovery UI / other consumers).

**Gates (business rules in snapshot builder)**

- **Trending:** `hw_recent_unique_reader_count_7d >= 5` **OR** `hw_recent_open_count_7d >= 10`, **and** `hw_momentum_score > 0`.
- **Popular:** `hw_story_unique_reader_count >= 25` **and** `rating_count >= 5`, **and** computed popularity &gt; 0.

---

## Refresh cadence

| Job | Schedule | Function |
|-----|----------|----------|
| Homepage snapshot | **Every 15 minutes** | `hw_home_rebuild_snapshot_event` → `hw_home_cron_rebuild_snapshot()` → `hw_home_build_snapshot_v1(false)` |
| Collections snapshot | **Every 15 minutes** (offset +120s on schedule registration) | `hw_collections_rebuild_snapshot_event` → `hw_collections_build_snapshot_v1(false)` |

Custom cron interval: `fifteen_minutes` registered via `hw_home_add_cron_intervals`.

**Manual:** Administrators can POST `admin_post_hw_home_rebuild_snapshot` (nonce `hw_home_rebuild_snapshot`) to force `hw_home_build_snapshot_v1(true)`.

**Locking:** If `_lock` transient is set and `force` is false, build returns `['status' => 'locked']` quickly.

---

## Caching strategy

| Layer | Mechanism |
|-------|-----------|
| **Homepage lists** | `get_option('hw_home_snapshot_v1')` — effectively the “cache” for rails. Hydrate primes post meta + term caches for the ID batch. |
| **Chapter catalog** | Story meta `hw_story_chapter_ids`, `hw_story_published_chapter_count`, `hw_latest_chapter_id`, `hw_first_chapter_id` — written on chapter save; homepage/explore/reader prefer these over per-request `WP_Query`. |
| **Platform stats** | `get_transient('hw_home_platform_stats_v2')` — **15 minutes**; SQL sums counts (can be relatively heavy; intentionally not per-request). |
| **Discovery benchmarks** | Transient `hw_discovery_benchmarks` (from tracking module, ~30 min refresh) + sync from ranking profiles during snapshot. |
| **Page / CDN** | Standard WordPress / host caching applies; **continue reading** and **personalized** bits may differ by user/guest cookie. |

---

## Discovery systems (relationship)

1. **Event-driven meta:** Reads, interactions, and tracking events update story post meta used as **inputs** to gates and scores.
2. **Snapshot output:** Homepage (and collections) snapshots **consume** that meta once per interval and output **ordered ID lists**.
3. **Explore shortcode** (`[hearthwrite_explore]`) and **collections** page use separate query/UI patterns. Legacy Collections hub (`[hearthwrite_collections]`) shows **Critically Acclaimed**, **Hidden Gems**, and **Genre Spotlight** from `hw_collections_snapshot_v1`. When `HW_COLLECTIONS_REACT` / `hw_collections_react_enabled()` is on, the shortcode mounts the **H3 9c** React hub (Trending equal halves up to 8 with #1 no-hover + larger ember numeral, leaders row targeting up to four desktop columns with kit-plank sync, genre spotlight feature no-hover) via `GET hw/v1/collections` → `h3` — see [`collections-architecture.md`](collections-architecture.md) and [`frontend-architecture.md`](frontend-architecture.md). Ranking lanes formerly under Collections “More Ways to Discover” (Popular, Bingeable, New & Noteworthy, Trending, etc.) are **Explore suggested lanes** that set `sort_by` via the existing Explore REST map. Inactive collections genre panels wrap inner HTML in `<template data-hw-genre-lazy>` so covers are not decoded until the tab is shown. Explore REST (`hw_explore_rest_get_stories`) batches story meta and reader-status lookups.
4. **Low-data / dev fallbacks:** `HW_HOME_LOW_DATA_MODE`, `HW_HOME_SNAPSHOT_LOW_DATA_MODE`, `HW_HOME_POPULAR_LOW_DATA_MODE`, or `local|development` + `WP_DEBUG` enable **relaxed trending/popular/hidden-gem fallbacks** inside `hw_home_build_snapshot_v1` so empty rails are unlikely on small datasets.

---

## Homepage data flow

```mermaid
flowchart TB
  subgraph offline [Snapshot build ~15 min]
    A[All published story IDs]
    B[Load meta into rows]
    C[Benchmark pack + popularity score write]
    D[Gate + sort: trending popular hidden recent]
    E[Featured selection + fallbacks]
    F[update_option hw_home_snapshot_v1]
  end
  subgraph online [Page request]
    G[hw_home_get_snapshot]
    H[hydrate IDs to cards limit 6-8]
    I[Render shortcode HTML]
  end
  A --> B --> C --> D --> E --> F
  F --> G --> H --> I
```

**Hydration** never recomputes global ranks; it only loads **per-story** fields needed for cards (`hw_home_get_story_card_data`).

---

## Snapshot generation flow (`hw_home_build_snapshot_v1`)

1. Acquire lock transient (unless `force`).
2. `WP_Query` all published **story** IDs (`fields => ids`, meta/term cache off).
3. For each story, read compact meta into `$rows` (uniques, follows, ratings, momentum, recent counters, `last_updated`, modified time → `recent_ts`).
4. Optionally extend rows via `hw_ranking_extend_story_row_benchmark_fields`.
5. Build **pre-popularity** benchmark pack; compute **fallback** p90 norms (`hw_tracking_percentile`) for unique/follow.
6. Compute **`hw_popularity_score`** per story, store on post (`update_post_meta`).
7. Build **post-popularity** benchmark pack; persist site benchmarks / discovery transient sync / per-story percentile meta when helpers exist.
8. Build candidate arrays:
   - **Trending:** gated + `hw_ranking_composite_for_metric_slug('momentum', …)` sort.
   - **Popular:** gated + `popularity_stored` composite sort.
   - **Hidden gems:** `hw_hidden_gem_score > 0`, composite sort.
   - **Recent:** sort by `recent_ts` descending (all stories).
9. Apply **low-data fallbacks** if lists empty and mode allows.
10. Resolve **featured_id** (`hw_home_select_featured_id`, then trending/popular/recent fallback).
11. Compute **`random_story_id`** from random pick in merged pool of lists.
12. Write **`hw_home_snapshot_v1`**; store **diagnostics** transient (includes per-story gate explanations); log if `hw_home_debug_logs`.
13. Release lock in `finally`.

---

## Important functions

| Function | Role |
|----------|------|
| `hw_home_build_snapshot_v1($force)` | Full homepage snapshot rebuild. |
| `hw_home_get_snapshot()` / `.get_snapshot_section_ids()` | Read `hw_home_snapshot_v1`. |
| `hw_home_get_featured_story_id()` | `featured_id` from snapshot. |
| `hw_home_select_featured_id()` / `_get_featured_config()` / `_save_featured_config()` | Curated + rotating featured. |
| `hw_home_compute_popularity_score()` | Popularity scalar for gates + `hw_popularity_score` meta. |
| `hw_home_hydrate_snapshot_ids()` / `hw_home_get_story_card_data()` | ID → card DTO. |
| `hw_home_build_hero_slides()` | Carousel composition + dummy slides in preview. |
| `hw_home_get_continue_reading_card()` | Personalized rail **only** when this reader has `chapter_progress`. |
| `hw_home_get_platform_stats_row()` | Transient-cached aggregate stats. |
| `hw_home_schedule_snapshot_rebuild()` / `hw_home_cron_rebuild_snapshot()` | Cron wiring. |
| `hw_homepage_shortcode()` | Full page assembly. |
| `hw_collections_build_snapshot_v1()` | **Separate** discovery snapshot for collections UI. |

---

## Important transients / options

| Key | Type | Role |
|-----|------|------|
| `hw_home_snapshot_v1` | **option** | Homepage snapshot payload. |
| `hw_featured_config` | **option** | Featured rotation config. |
| `hw_lock_home_snapshot` | **option** (autoload off) | Build mutex. Was a transient; the check-then-set pattern could not exclude concurrent builders. See `HearthWriteBuildLock.php`. |
| `hw_home_last_snapshot_diagnostics` | transient | Rich diagnostics (~10 min). |
| `hw_home_last_rebuild_result` | transient | Admin rebuild output. |
| `hw_home_platform_stats_v2` | transient | Platform stats row (15 min). |
| `hw_collections_snapshot_v1` | **option** | Collections / explore shelves. |
| `hw_discovery_benchmarks` | transient (from tracking) | Percentile baselines synced during build. |

---

## Important meta fields (snapshot inputs / outputs)

**Inputs (examples):** `hw_story_unique_reader_count`, `follow_count`, `rating_weighted`, `rating_count`, `hw_momentum_score`, `hw_recent_unique_reader_count_7d`, `hw_recent_open_count_7d`, `hw_hidden_gem_score`, `last_updated`, plus modified time for `recent_ts`.

**Written during snapshot:** `hw_popularity_score` (per story).

**Also used in hero/rows:** `total_views`, genre terms, cover, excerpt (via `hw_home_get_story_card_data`). When the Room home surface is on and a story has no featured image, that cover is `hw_room_cover_url($id, 'shelf')`, a cached procedural SVG. Flag off keeps the external placeholder.

---

## Dependencies

- **WordPress:** Options API, transients, cron, `WP_Query`, shortcodes.
- **Theme assets:** `HearthWriteHomepage.css` under the child theme; enqueue builds `dirname(__DIR__) . '/css/HearthWriteHomepage.css'` from `PHP/` (repository folder is often `CSS/`; verify path case on Linux deploys).
- **Ranking module:** `hw_ranking_*` functions from `HearthWriteRankingBenchmarks.php`.
- **Tracking:** Discovery scores and recent-window meta populated by [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php); homepage gates assume that pipeline is healthy.
- **Loader:** Homepage PHP loads from child `HearthWriteCoreSystems.php` → `HearthWriteHomeSnapshot.php` + `HearthWriteHomepage.php`. PHP carousel HTML (`HearthWriteHomepageRender.php`) loads only when React is off (`hw_homepage_load_php_render()`).

---

## Architectural principles

1. **No expensive realtime aggregates on read:** Rails read precomputed ID lists.
2. **Single writer for homepage lists:** Snapshot build is the authority; avoid ad-hoc patches to `hw_home_snapshot_v1` in themes without going through `hw_home_build_snapshot_v1`.
3. **Explicit gates** for trending vs popular keep semantics understandable and debuggable (`snapshot_diagnostics`).
4. **Featured is editorial, not purely algorithmic** — algorithm only fills gaps when curated picks are empty.
5. **Collections ≠ Homepage** — separate option, separate cron, separate admin tool; avoids coupling Explore experimentation to home.

---

## Scalability considerations

- **Snapshot build is O(n)** over all published stories: loads meta, may **update_post_meta** (`hw_popularity_score`) for each — acceptable at moderate catalog sizes; monitor option size and cron duration for very large sites.
- **ID lists** in `hw_home_snapshot_v1` may grow large (full ranked trending/popular/recent arrays). The UI only hydrates a **prefix**; consider **hard-capping** stored array lengths in a future change if `wp_options` size becomes an issue.
- **Latest Updates render:** Uses stored `hw_latest_chapter_id` (fallback query on miss). Display count is still small.
- **Platform stats:** Uses a **SUM over postmeta join** — cached 15 minutes; still potentially heavy on huge installs.

---

## Future extensibility considerations

- **New rails:** Add candidate arrays in `hw_home_build_snapshot_v1`, extend snapshot schema, hydrate in `hw_homepage_shortcode`, render section + CSS in `HearthWriteHomepage.css`.
- **Filters:** `hw_home_debug_logs`, `hw_home_weekly_prompt_url`, `hw_home_weekly_prompt_participants` (Arena still filters the URL/participants for other consumers; the v11 band reads `hw_arena_get_homepage_card()` directly), `hw_home_enable_carousel_placeholders` (dummy cards; default on only for local/development + `WP_DEBUG` or `HW_HOME_LOW_DATA_MODE`).
- **A/B ranking:** Swap `hw_ranking_composite_for_metric_slug` inputs or gate thresholds behind filters/constants.
- **Stronger personalization:** Keep list IDs global in snapshot; layer **per-reader reordering** in PHP or JS using lightweight signals (risk: cache fragmentation).
- **Reduce option bloat:** Persist only **top-K** IDs per list while keeping diagnostics in a separate store or logging pipeline.

---

## Related documentation

- [`tracking-system.md`](tracking-system.md) — metrics feeding `hw_momentum_score`, recent windows, discovery recomputation.
- [`interaction-system.md`](interaction-system.md) — reader keys, interactions used for continue reading.
- [`ARCHITECTURE.md`](../ARCHITECTURE.md) — platform overview.

---

*Last reviewed 2026-11-18 against `HearthWriteHomeSnapshot.php`, `HearthWriteHomepage.php`, `HearthWriteHomepageReact.php`, `HearthWriteHomeH3.php`, and `frontend/src/sections/home/h3/`.*

## React island (default on)

`[hearthwrite_homepage]` mounts `#hw-home-root` when `hw_homepage_react_enabled()` is true (default). Kill switch: `define('HW_HOMEPAGE_REACT', false)`. QA: `?hw_ui=php` (PHP fallback) or `?hw_ui=react`. Data comes from `GET /wp-json/hw/v1/home` (`hw_home_build_public_payload()`), which reuses snapshot hydrate helpers — **no live ranking queries** — then `hw_home_h3_extend_payload()`.

**Assembled stack:** the H3 order in the sections table above. The homepage shell calls `hw_enqueue_design_tokens()` and `hw_reader_palette_boot('hw-h3-home', …)` before first paint (`HearthWriteDesignTokens.php`). See [`frontend-catalog.md`](frontend-catalog.md), [`frontend-architecture.md`](frontend-architecture.md), [`css-system.md`](css-system.md). PHP markup remains the fallback in `HearthWriteHomepageRender.php` (lazy); do not delete it until after a soak.

On local/dev (`flags.preview_fill`), the JSON may still pad featured, continue, latest, and followed with named dummy serials. Dummy IDs are negative and are never written to `hw_home_snapshot_v1`. H3 filters them out before paint. Production does not pad.
