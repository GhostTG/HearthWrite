# Hearthwrite homepage and discovery architecture

Engineering reference for the **snapshot-driven homepage**, how it stays decoupled from **live ranking queries**, and how it relates to **collections / Explore** snapshots. Primary implementation: [`HearthWriteCoreSystems.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCoreSystems.php) (shortcode `[hearthwrite_homepage]`, `hw_home_build_snapshot_v1`, `hw_homepage_shortcode`). Supporting ranking helpers: [`HearthWriteRankingBenchmarks.php`](../wp-content/themes/kadence-child/PHP/HearthWriteRankingBenchmarks.php). Presentation: [`HearthWriteHomepage.css`](../wp-content/themes/kadence-child/CSS/HearthWriteHomepage.css) (inlined by `hw_homepage_enqueue_assets()`, which resolves `kadence-child/css/HearthWriteHomepage.css` relative to the theme root—case may matter on Linux hosts vs `CSS/`).

---

## Homepage philosophy

1. **Offline-first lists:** The homepage does **not** run `ORDER BY` discovery queries on every page view. It reads a precomputed option, **`hw_home_snapshot_v1`**, containing story ID lists and metadata computed on a schedule.
2. **Thin render path:** Request-time work is mostly `get_post_meta` / card hydration for a **small capped set** of IDs (e.g. 6–8 stories per rail), not full-catalog scans.
3. **Separation of concerns:** **Tracking / interaction systems** maintain rolling metrics on stories (`hw_momentum_score`, `hw_recent_unique_reader_count_7d`, etc.). The **snapshot builder** consumes those fields, applies **gates** and **ranking composites**, and persists **curated ID lists**.
4. **Cinematic UX without binding rank to paint:** The hero carousel composes slides from snapshot-backed stories (featured, trending, popular, …) plus **presentation-only** fallbacks in dev / low-data modes—dummy slides never write the snapshot.
5. **Collections is parallel:** Explore / collections pages use **`hw_collections_snapshot_v1`**, rebuilt on its **own** cron hook—not the homepage option.

---

## Snapshot architecture

| Artifact | Storage | Purpose |
|----------|---------|---------|
| **`hw_home_snapshot_v1`** | Option `HW_HOME_SNAPSHOT_OPTION` | Canonical homepage payload: IDs, limits, norms, featured id, flags, `generated_at`. |
| **`hw_featured_config`** | Option `HW_HOME_FEATURED_CONFIG_OPTION` | Manual featured story list + `manual_single` / `manual_rotation` + `current_index`. |
| **Build lock** | Transient `hw_home_snapshot_build_lock` | Prevents overlapping builds (~5 minutes). |
| **Diagnostics** | Transient `hw_home_last_snapshot_diagnostics` | Per-story gate diagnostics, environment, low-data flags (admin / ops). |
| **Last manual rebuild** | Transient `hw_home_last_rebuild_result` | Result of forced admin rebuild (short TTL). |

**Collections (separate):**

| Artifact | Storage |
|----------|---------|
| `hw_collections_snapshot_v1` | Option `HW_COLLECTIONS_SNAPSHOT_OPTION` |
| Lock / cron | `hw_collections_snapshot_build_lock`, `hw_collections_rebuild_snapshot_event` |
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

| Section | Data source | Notes |
|---------|-------------|--------|
| **Cinematic featured carousel** | `hw_home_build_hero_slides()` | Slide order: **Featured** → **Trending** (hydrated) → **Popular** (hydrated). In low-data / dev preview, may add hidden gems, recent, random, and **SVG dummy slides** (visual only). |
| **Platform stats** | Transient-backed aggregate query | Sum of `hw_story_unique_reader_count` across stories, chapter counts, etc. |
| **Continue reading / Weekly prompt** | Reader-specific + filters | Prompt URL from `hw_home_weekly_prompt_url` filter or page slug heuristics. |
| **Trending This Week** | `snapshot['trending_ids']` | Hydrate limit **6**; ranked strip (1…n). Shows low-data note if `trending_low_data`. |
| **Most Popular** | `snapshot['popular_ids']` | Hydrate limit **6**; uses `popular_low_data` flag for dev note. |
| **Latest Updates** | `snapshot['recent_ids']` | Hydrate limit **6**, pad to **5** rows with **placeholders** in dev/low-data (`hw_home_pad_recent_rows`). Each row calls `hw_home_render_latest_update_row()` → **`hw_home_get_latest_published_chapter_row()`** (reads `hw_latest_chapter_id` meta; queries only on cache miss). |
| **Hidden Gems** | `snapshot['hidden_gem_ids']` | Up to **8** cards; tabbed detail panel. |
| **Random Story** | `snapshot['random_story_id']` + shuffle pool JSON | Pool built only from **already-hydrated** snapshot rows (`hw_home_build_random_shuffle_pool`) — **no extra ranking queries** on shuffle. |
| **Admin footer** (capability) | Rebuild link + diagnostics | `admin_post` `hw_home_rebuild_snapshot`. |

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
3. **Explore shortcode** (`[hearthwrite_explore]`) and **collections** page use separate query/UI patterns; collections snapshot powers `[hearthwrite_collections]` style shelves (`critically_acclaimed_ids`, `rising_ids`, `trending_ids`, genre spotlight, …). Inactive collections genre panels wrap inner HTML in `<template data-hw-genre-lazy>` so covers are not decoded until the tab is shown. Explore REST (`hw_explore_rest_get_stories`) batches story meta and reader-status lookups.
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
| `hw_home_get_continue_reading_card()` | Personalized rail (DB + interactions). |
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
| `hw_home_snapshot_build_lock` | transient | Build mutex. |
| `hw_home_last_snapshot_diagnostics` | transient | Rich diagnostics (~10 min). |
| `hw_home_last_rebuild_result` | transient | Admin rebuild output. |
| `hw_home_platform_stats_v2` | transient | Platform stats row (15 min). |
| `hw_collections_snapshot_v1` | **option** | Collections / explore shelves. |
| `hw_discovery_benchmarks` | transient (from tracking) | Percentile baselines synced during build. |

---

## Important meta fields (snapshot inputs / outputs)

**Inputs (examples):** `hw_story_unique_reader_count`, `follow_count`, `rating_weighted`, `rating_count`, `hw_momentum_score`, `hw_recent_unique_reader_count_7d`, `hw_recent_open_count_7d`, `hw_hidden_gem_score`, `last_updated`, plus modified time for `recent_ts`.

**Written during snapshot:** `hw_popularity_score` (per story).

**Also used in hero/rows:** `total_views`, genre terms, cover, excerpt (via `hw_home_get_story_card_data`).

---

## Dependencies

- **WordPress:** Options API, transients, cron, `WP_Query`, shortcodes.
- **Theme assets:** `HearthWriteHomepage.css` under the child theme; enqueue builds `dirname(__DIR__) . '/css/HearthWriteHomepage.css'` from `PHP/` (repository folder is often `CSS/`; verify path case on Linux deploys).
- **Ranking module:** `hw_ranking_*` functions from `HearthWriteRankingBenchmarks.php`.
- **Tracking:** Discovery scores and recent-window meta populated by [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php); homepage gates assume that pipeline is healthy.
- **Loader:** Homepage PHP may run from **child** `HearthWriteCoreSystems.php` or **WPCode** eval; operational teams use reflection-based source hints in admin tooling.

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
- **Filters:** `hw_home_debug_logs`, `hw_home_weekly_prompt_url`, `hw_home_weekly_prompt_participants`, `hw_home_enable_carousel_placeholders`, and low-data constants allow environment-specific behavior without fork.
- **A/B ranking:** Swap `hw_ranking_composite_for_metric_slug` inputs or gate thresholds behind filters/constants.
- **Stronger personalization:** Keep list IDs global in snapshot; layer **per-reader reordering** in PHP or JS using lightweight signals (risk: cache fragmentation).
- **Reduce option bloat:** Persist only **top-K** IDs per list while keeping diagnostics in a separate store or logging pipeline.

---

## Related documentation

- [`tracking-system.md`](tracking-system.md) — metrics feeding `hw_momentum_score`, recent windows, discovery recomputation.
- [`interaction-system.md`](interaction-system.md) — reader keys, interactions used for continue reading.
- [`ARCHITECTURE.md`](../ARCHITECTURE.md) — platform overview.

---

*Last reviewed against `HearthWriteCoreSystems.php` (`hw_home_build_snapshot_v1`, `hw_homepage_shortcode`, cron registration) and ranking helpers.*
