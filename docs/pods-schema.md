# Hearthwrite Pods schema and post meta

Engineering reference for **Pods-backed content types**, **taxonomies**, and **post meta** that Hearthwrite reads and writes. Pods UI defines most CPTs and fields; PHP uses standard WordPress APIs (`get_post_meta`, `update_post_meta`, `get_the_terms`, `WP_Query`) against the same keys—**Pods field API names are the meta keys** unless noted.

**Primary code:** [`HearthWriteCoreSystems.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCoreSystems.php), [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php), [`HearthWriteStoryHeroShortcode.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStoryHeroShortcode.php), [`HearthWriteMetricsEngine.php`](../wp-content/themes/kadence-child/PHP/HearthWriteMetricsEngine.php).

**Related docs:** [`interaction-system.md`](interaction-system.md), [`tracking-system.md`](tracking-system.md), [`database-schema.md`](database-schema.md), [`discovery-ranking.md`](discovery-ranking.md), [`wordpress-architecture.md`](wordpress-architecture.md).

---

## Important Pods (content types)

| Post type | Role | Typical parent / link |
|-----------|------|------------------------|
| **`story`** | Canonical serial; discovery, homepage, hero, aggregates. | — |
| **`chapter`** | Serialized chapter; belongs to one story via **`story`** relationship meta. | Logical parent via meta (not always `post_parent`). |
| **`story_interaction`** | Legacy per-reader “document” for follow/favorite/status/view and **`chapter_progress`** (still CPT-written). **Reviews are not CPT-backed anymore** — see `hw_story_reviews` in [`interaction-system.md`](interaction-system.md). | Linked to story via **`interaction_story`**; type via **`interaction_type`**. |

**Also used in PHP (may mirror or extend Pods):**

| Post type | Role |
|-----------|------|
| **`story_volume`** | Optional top-level grouping; registered in [`HearthWriteStoryStructure.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStoryStructure.php) with meta **`volume_story`**, **`volume_number`**, **`volume_description`**. |
| **`story_arc`** | Nested arc inside a volume; meta **`arc_volume_id`**, **`arc_story`**, **`arc_number`**, **`arc_description`**. |

If `story_volume` / `story_arc` are also defined in Pods, avoid conflicting field slugs or duplicate registration.

---

## Important taxonomies

| Taxonomy | Attached to | Usage |
|----------|-------------|--------|
| **`genre`** | `story` (Pods) | Explore filters, collections genre spotlight, hero labels. Core may **seed terms** idempotently via **`hw_genre_ensure_core_terms()`** in Core Systems. |
| **`story_tag`** | `story` | Multi-faceted tags; **term meta** drives explore “chip” categories (`hw_story_tag_category`, assignment method, ambiguity flags). |
| **`story_status`** | `story` | Explore REST filter when taxonomy exists. |
| **`story_category`** | `story` | Registered in Core Systems (`register_taxonomy('story_category', ['story'], …)`) for editorial/browse grouping alongside Pods. |

**Term meta (`story_tag`):** `hw_story_tag_category`, `hw_story_tag_assignment_method`, `hw_story_tag_ambiguous`, `hw_story_tag_candidate_categories`, `hw_story_tag_needs_review`, `hw_story_tag_processed_version`, `hw_story_tag_category_locked` — used by `hw_story_tag_*` maintenance and explore filter schema.

---

## Naming conventions

1. **Pods relationship / pick fields → short meta keys:** e.g. **`story`** on `chapter` (parent story ID). May arrive as scalar or single-element array—PHP often normalizes with `absint` / `reset()`.
2. **`interaction_*` prefix** on **`story_interaction`:** Core linkage and type (`interaction_story`, `interaction_type`, `interaction_reader_status`, `interaction_rating_*`, `interaction_review`, `interaction_recommend`).
3. **`hw_*` prefix:** System-owned caches, scores, flags, and analytics not authored in the classic Pods “editorial” sense (e.g. `hw_last_updated_ts`, `hw_momentum_score`, `hw_metrics_dirty`).
4. **Legacy rating keys without `hw_`:** `rating_weighted`, `rating_count`, `rating_*_average`, `recommend_percent`, `rating_subcategory_composite` — **stable public shape** for templates and APIs; do not rename casually.
5. **Countable aggregates:** `*_count`, `*_rate` on `story` / `chapter` for denormalized counters.

---

## Field groups (logical, not Pods UI names)

### Story (`story`)

| Area | Meta keys (representative) |
|------|----------------------------|
| **Editorial / display** | `last_updated` (string, human/scheduling), `story_status` (string used in homepage hero copy when present—**not** always the same as `story_status` **taxonomy** slugs), `hw_story_is_short_story` |
| **Freshness / explore sort** | `hw_last_updated_ts` (Unix), `hw_updates_per_week` |
| **Social / shelf counts** | `follow_count`, `favorite_count`, `want_to_read_count`, `currently_reading_count`, `on_hold_count`, `dropped_count`, `completed_count` |
| **Ratings (aggregates)** | `rating_count`, `rating_weighted`, `hw_rating_overall_sum`, `hw_rating_{label}_sum`, `hw_rating_{label}_count` for `story|characters|worldbuilding|writing|pacing`, `rating_{label}_average`, `rating_subcategory_composite`, `recommend_percent`, `recommend_count`, `not_recommend_count` |
| **Traffic** | `total_views`, `hw_story_unique_reader_count`, `hw_custom_list_add_count` |
| **Tracking / engagement inputs** | `hw_story_completed_reader_count`, `hw_total_time_spent_seconds`, `hw_chapter_open_count` (if used at story level—prefer chapter meta for opens), retention `hw_retention_chapter_{1,2,3,5,10}_count` + `_rate`, bounce `hw_story_bounce_count`, return `hw_return_{24h,3d,7d}_count` + `_rate`, `hw_avg_chapters_per_session`, `hw_avg_session_seconds`, `hw_total_sessions`, session totals |
| **Recent windows (7d / 24h / 3d)** | `hw_recent_{open,unique_reader,completion,follow,review}_count_*` as written by `hw_tracking_recent()` / related paths |
| **Discovery scores (stored 0–100 scale)** | `hw_momentum_score`, `hw_momentum_base_score`, `hw_hidden_gem_score`, `hw_hidden_gem_base_score`, `hw_bingeability_score`, `hw_bingeability_base_score`, `hw_unique_reader_confidence`, `hw_recent_activity_confidence`, `hw_critical_score`, `hw_rising_score`, `hw_fandom_score`, `hw_consistency_score`, `hw_new_noteworthy_score`, `hw_popularity_score` (often snapshot-owned), conversion rates `hw_follow_conversion_rate`, `hw_review_conversion_rate`, `hw_story_completion_rate` |
| **Community / metrics engine** | `hw_fan_strength_score`, `hw_fan_loyalty_score`, `hw_avg_fan_strength`, `hw_avg_fan_loyalty`, `hw_community_activity_score`, `hw_fan_counter`, `hw_metrics_last_calculated`, `hw_metrics_dirty` |
| **Caches** | `hw_story_word_count_cached` (hero / time estimates), `hw_story_chapter_ids` (ordered published chapter IDs), `hw_story_published_chapter_count`, `hw_latest_chapter_id`, `hw_first_chapter_id` |

**Taxonomies on story:** `genre`, `story_tag`, `story_status`, `story_category` — used for explore, collections, and display.

### Chapter (`chapter`)

| Area | Meta keys |
|------|-----------|
| **Relationship** | **`story`** — required for tracking, hero, and integrity; may be Pods relationship field. |
| **Ordering / UX** | **`chapter_number`** (display ordering string/number), **`hw_chapter_word_count`** (materialized on chapter save; used by TOC minutes and reader totals) |
| **Engagement** | `hw_chapter_open_count`, `hw_chapter_unique_reader_count`, `hw_chapter_completion_count`, `hw_chapter_bounce_count`, `hw_total_time_spent_seconds`, **`hw_chapter_like_count`** (denormalized from `hw_chapter_likes` table) |
| **Volume** | Chapters associate via **`chapter_volume_id`** (canonical write key; legacy read keys: `chapter_volume`, `volume_id`, `volume`). |
| **Arc** | Chapters associate via **`chapter_arc_id`**; must belong to the arc’s parent volume when set. |

Chapter **discussion** lives in **custom tables**, not Pods (`hw_chapter_comments`, etc.)—see [`database-schema.md`](database-schema.md).

### `story_interaction` (by `interaction_type`)

| Type | Key meta |
|------|----------|
| **`follow`**, **`favorite`** | Minimal; row in `hw_reader_interactions` + optional CPT id. |
| **`reader_status`** | `interaction_reader_status` (`want_to_read`, `currently_reading`, `on_hold`, `dropped`, `completed`). |
| **`view`** | Created for view uniqueness flows. |
| **`review`** | **Legacy / hold only.** Live reviews write to **`hw_story_reviews`**. Old CPT rows may retain `interaction_rating_*`, `interaction_recommend`, `interaction_review`, helpfulness meta — do not treat CPT as the write path. |
| **`chapter_progress`** | `interaction_story`, `last_read_chapter_id`, `last_completed_chapter_id`, `last_completed_at`, **`completed_chapters`** (legacy array—see deprecated), session helpers `hw_current_session_id`, `hw_last_session_activity_at`, `hw_session_started_at`. **Only type that still requires CPT writes** (`hw_interactions_cpt_types()`). |
| **Fan row** (hero queries by `fan_strength_score`) | Per-post `fan_strength_score` (and related) on specific `story_interaction` posts used for fan leaderboard UI; story-level rollups use `hw_fan_*` on **`story`**. |

**Common on all interaction posts:** `interaction_story`, `interaction_type`, **`hw_reader_key`**, optionally `hw_user_id`.

---

## Relationships (ER-style, logical)

```
story (1) ──< chapter          [meta: chapter.story → story.ID]
story (1) ──< story_interaction [meta: interaction_story → story.ID]
story (N) ──< genre, story_tag, story_status, story_category [taxonomies]
chapter (N) ──? story_volume   [meta: chapter_volume_id]
chapter (N) ──? story_arc      [meta: chapter_arc_id → arc_volume_id]
story_volume (1) ──< story_arc [meta: arc_volume_id]
story_interaction (chapter_progress) ──> tracking tables + marks [reader_key, story_id, chapter_id]
```

**Custom tables** reference the same integer IDs: `story_id`, `chapter_id`. Review IDs are **`hw_story_reviews.id`** (may be ≥ `HW_REVIEW_ID_BASE` for synthetic handles); legacy CPT review post IDs may still appear in old vote rows.

---

## Interaction between Pods and custom tables

| Concept | Pods / CPT | Custom table |
|---------|------------|--------------|
| Follow / favorite / status / view | `story_interaction` + meta (legacy hold) | **`hw_reader_interactions`** (unique per story + reader + type); `interaction_post_id` may link CPT. |
| Review (text + stars) | Legacy CPT hold only | **`hw_story_reviews`** (SoT write path) |
| Review helpfulness | — | **`hw_review_votes`** (`review_id` → review row / legacy CPT id) |
| Chapter heart | — | **`hw_chapter_likes`** → `hw_chapter_like_count` on chapter |
| Lists | — | **`hw_reader_lists`**, **`hw_reader_list_items`** |
| Read tracking | `chapter_progress` meta (session, last read) | **`hw_tracking_*`** tables; marks drive meta counters |

**Resolution:** `hw_find_interaction()` is **table-first**, then CPT/meta fallback and **backfill** into the table (`hw_db_upsert_interaction`). See [`interaction-system.md`](interaction-system.md).

---

## Read/write flow

1. **Authoring** — Editors use WordPress + Pods for story/chapter bodies, taxonomies, and many scalar fields.
2. **Reader actions** — AJAX updates **tables** and **interaction post meta** together where a CPT row exists; aggregates on **`story`** / **`chapter`** / review posts update in the same request or via recalc hooks.
3. **Tracking** — Client events hit `admin-ajax`; PHP upserts **`hw_tracking_*`** rows and increments **post meta** counters on story/chapter; `hw_tracking_recalc_discovery()` writes **discovery meta** on `story`.
4. **Snapshots** — Cron/admin jobs read many stories’ meta + benchmarks, write **`hw_home_snapshot_v1`**, collections snapshots, and may refresh **`hw_popularity_score`**.
5. **Metrics engine** — Scans fan-related interaction posts / aggregates, writes **`hw_fan_*`** and related fields on **`story`**, sets `hw_metrics_dirty` when appropriate.

**Read path for frontends:** Prefer **precomputed meta** on `story` for cards and rankings; avoid per-request full-table scans.

---

## Compatibility considerations

1. **`story` meta vs `story_status` taxonomy** — Homepage hero reads **`story_status` post meta** for a display string with fallback `'Published'`. Explore filtering uses the **`story_status` taxonomy** when registered. Keep slugs/labels aligned editorially to avoid confusion.
2. **`story` relationship on chapter** — Always normalize array-shaped Pods exports before `absint`.
3. **Do not rename meta** consumed by JS localized objects, REST explore payloads, or snapshot JSON without a coordinated migration.
4. **Table + CPT dual writes** — Removing only the CPT or only the table row breaks `hw_find_interaction`; use platform AJAX or repair tools.
5. **Guest → user merge** — Updates **`hw_reader_key`** on interaction posts and rows across tables; custom code must respect `hw_merge_reader_identity` patterns.

---

## Deprecated / legacy fields

| Item | Status |
|------|--------|
| **`completed_chapters`** (array on `chapter_progress` interaction) | **Legacy**; tracking completion prefers **`hw_tracking_marks`** (`hw_chapter_completed_reader_keys`) with fallback to this meta for hero progress in some paths. Prefer marks + `last_completed_chapter_id`. |
| **CPT-only interactions** (no `hw_reader_interactions` row) | **Legacy**; backfilled on read; dedupe/repair tools exist (`hw_dedupe_legacy_interaction_posts`, integrity repair). |
| **Duplicate follow/favorite CPTs** | **Invalid state**; one-off dedupe jobs and `hw_dedupe_interaction_rows_by_type` correct counts. |

Treat any **undocumented meta** found only in old exports as **unknown** until traced in PHP.

---

## Future extensibility

1. **New `interaction_type` values** — Define allowed type in PHP validators, add table row semantics, decide if a CPT is required for rich text, and extend **`hw_interaction_event`** consumers (tracking, metrics).
2. **New discovery dimensions** — Add base + confidence pair if using the same dampening model; register slug in **`hw_ranking_benchmark_metric_slugs()`** / composites; document in [`discovery-ranking.md`](discovery-ranking.md).
3. **New story_tag categories** — Extend `hw_story_tag_category_defs()` and seed maps; bump taxonomy version options carefully to trigger reprocessing.
4. **Pods field additions** — Prefer **`hw_*`** for machine-generated scores/caches to separate from author-edited Pods fields; avoid overloading editorial fields for analytics.
5. **High-volume data** — New per-reader high-churn facts should default to **custom tables** with denormalized counters on posts, not new per-reader CPTs.

---

## Quick reference: interaction-related meta

| Key | Post type | Notes |
|-----|-----------|--------|
| `interaction_story` | `story_interaction` | Parent story ID |
| `interaction_type` | `story_interaction` | `follow`, `favorite`, `reader_status`, `view`, `review`, `chapter_progress`, … |
| `interaction_reader_status` | `story_interaction` | Shelf slug |
| `interaction_rating_*`, `interaction_review`, `interaction_recommend` | `story_interaction` | Review payload |
| `hw_reader_key` | `story_interaction` | `user_{id}` / `guest_{uuid}` |
| `last_read_chapter_id`, `last_completed_chapter_id`, `last_completed_at` | `chapter_progress` | Progress |
| `fan_strength_score` | `story_interaction` | Per-fan row; distinct from story rollup `hw_fan_strength_score` |

---

## Cover palette meta (not a Pods field)

`hw_cover_palette` is story post meta written by `HearthWriteCoverPalette.php` (JSON, version 2). It is not a Pods field and must not be renamed in the Pods UI. Shape, hooks, and the dry-run WP-CLI backfill are in [`database-schema.md`](database-schema.md) and [`story-page-system.md`](story-page-system.md).

## Quick reference: tracking / analytics meta (story)

See [`tracking-system.md`](tracking-system.md) and [`discovery-ranking.md`](discovery-ranking.md) for full lists. Minimum set to recognize in DB dumps:

- **Uniques / opens / completions:** `hw_story_unique_reader_count`, `hw_recent_unique_reader_count_7d`, `hw_recent_open_count_7d`, `hw_recent_completion_count_7d`, …
- **Retention / bounce / return:** `hw_retention_chapter_*`, `hw_story_bounce_count`, `hw_return_*`
- **Discovery:** `hw_momentum_score`, `hw_hidden_gem_score`, `hw_bingeability_score`, `hw_popularity_score`, `hw_fandom_score`, …
- **Metrics:** `hw_fan_strength_score`, `hw_community_activity_score`, `hw_metrics_last_calculated`, `hw_metrics_dirty`

---

*This document reflects PHP usage in the child theme; the live Pods field group labels in wp-admin may differ slightly—**verify slugs against the Pods “Storage” / field names** when adding fields.*
