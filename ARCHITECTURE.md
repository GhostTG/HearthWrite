# Hearthwrite — Architecture

This document reflects **what exists in the codebase** under `wp-content/themes/kadence-child`. Loading/boot order depends on how PHP entrypoints are wired (see `PROJECT_STATE.md`).

---

## 1. Module layout (PHP)

| File | Responsibility |
|------|----------------|
| `PHP/HearthWriteCoreSystems.php` | **Thin loader** — requires Foundation + discovery modules below. |
| `PHP/HearthWriteCoreFoundation.php` | Scalable tables, reader identity, core AJAX (follow, status, reviews, lists, likes), integrity repair. |
| `PHP/HearthWriteDiscoveryConstants.php` | Snapshot option keys / version constants. |
| `PHP/HearthWriteDiscoveryHelpers.php` | Shared chapter row helpers (latest/first published chapter). |
| `PHP/HearthWriteDiscoveryTaxonomy.php` | Genre seed, `story_category`, `story_tag`, update-frequency sync. |
| `PHP/HearthWriteExplore.php` | Explore REST (`hw/v1`), admin tools, `[hearthwrite_explore]`. |
| `PHP/HearthWriteHomeSnapshot.php` | Homepage snapshot builder + cron. |
| `PHP/HearthWriteCollectionsSnapshot.php` | Collections snapshot builder + cron. |
| `PHP/HearthWriteCollections.php` | `[hearthwrite_collections]`, collection archive routes. |
| `PHP/HearthWriteHomepage.php` | `[hearthwrite_homepage]` render + bleed chrome. |
| `PHP/HearthWriteRankingBenchmarks.php` | Site-wide ranking distributions / percentile helpers used by snapshot and discovery-related scoring; documents optional percentile post meta keys. |
| `PHP/HearthWriteMetricsEngine.php` | Story-level composite metrics (Fan Strength, Fan Loyalty, Community Activity, Hidden Gem, etc.) from post meta + `story_interaction` queries. |
| `PHP/HearthWriteTracking1.php` | Chapter/session tracking tables, AJAX-backed progress, aggregates into post meta; inline bootstrapped JS for chapter views. |
| `PHP/HearthWriteStoryHeroShortcode.php` | `[hearthwrite_story_hero]`, chapter layout shell, **REST** `hearthwrite/v1/chapter-reader/{id}`, chapter reader script enqueue + asset resolution helpers, `HW_HERO_VERSION`. |
| `PHP/HearthWriteIconsPack.php` | `hw_icon()` registry + optional `wp_head` inline SVG CSS. |

There is **no** `require` chain from `HearthWriteCoreSystems.php` into Metrics, Tracking, Story Hero, or Icons — those are separate compilation units loaded by `functions.php` unless a loader combines them.

---

## 2. Post types & content model (from code references)

- **`story`** — primary content; aggregates and discovery meta live here.
- **`chapter`** — belongs to a story via post meta `story` (Pods-style relationship meta); permalink-based reading.
- **`story_interaction`** — legacy/interaction posts (reviews, follows, favorites, reader_status, chapter_progress, etc.) with meta keys such as `interaction_story`, `interaction_type`, `hw_reader_key`.

---

## 3. Custom database tables

**Scalable storage** (`hw_install_scalable_tables` on `init`, version `hw_scalable_storage_version` / `HW_SCALABLE_STORAGE_VERSION`):

- `{prefix}hw_reader_interactions`
- `{prefix}hw_review_votes`
- `{prefix}hw_chapter_likes`
- `{prefix}hw_reader_lists`
- `{prefix}hw_reader_list_items`

**Tracking** (`hw_tracking_install_tables` in `HearthWriteTracking1.php`, option `hw_tracking_storage_version`):

- `{prefix}hw_tracking_marks`
- `{prefix}hw_tracking_state`
- `{prefix}hw_tracking_sessions`
- `{prefix}hw_tracking_events`

Guest→logged-in merge for scalable + tracking tables is implemented in `hw_merge_reader_identity()` inside `HearthWriteCoreFoundation.php` (invoked on `wp_login`).

---

## 4. REST API

| Namespace | Route (pattern) | Purpose |
|-----------|-------------------|---------|
| `hearthwrite/v1` | `/chapter-reader/(?P<chapter_id>\d+)` | Payload for chapter reader UI: HTML content, TOC, prev/next, counts (public `permission_callback`). Registered in `HearthWriteStoryHeroShortcode.php`. |
| `hw/v1` | `/home` | Hydrated homepage JSON (snapshot IDs + cards, continue, prompt, genres). No ranking SQL. `HearthWriteHomepage.php`. |
| `hw/v1` | `/explore/stories` | Filtered/paginated story discovery JSON. |
| `hw/v1` | `/explore/filters` | Filter metadata (genres from `genre` taxonomy when registered, story categories, etc.). |

Frontend explore script reads endpoints from `rest_url()` into `HearthwriteExplore` localized data (`HearthWriteExplore.php` / `functions.php`).

---

## 5. AJAX surface (admin-ajax)

All use nonce `hw_story_nonce` where `check_ajax_referer('hw_story_nonce', 'nonce')` is applied in `HearthWriteCoreFoundation.php` (non-exhaustive list):

- `hw_toggle_interaction`, `hw_set_reader_status`, `hw_track_story_view`, `hw_submit_review`
- `hw_get_custom_lists`, `hw_create_custom_list`, `hw_toggle_custom_list_story`
- `hw_toggle_chapter_like`, `hw_toggle_review_upvote`, `hw_vote_review`

**Global frontend bridge:** `hw_enqueue_core_frontend_data` registers an empty `hw-core-data` script and localizes `HearthwriteCore` with `ajaxUrl` + `nonce` (`HW_CORE_VERSION`) on PHP story/chapter/profile and PHP social rooms. React-owned hubs (including Library) skip it; `?hw_ui=php` on `/library/` still uses the PHP library surface.

Chapter tracking uses a separate localized object `HearthwriteChapter` from `hw_enqueue_chapter_tracking_script()` in `HearthWriteTracking1.php`.

---

## 6. Shortcodes (public UI entrypoints)

Defined across Foundation + discovery modules unless noted:

- `[hearthwrite_homepage]` — marketing/home shell; uses `HearthWriteHomepage.css`; snapshot-driven sections.
- `[hearthwrite_collections]` — collections hub; carousels / tabs; depends on homepage styles + collections assets.
- `[hearthwrite_collection_archive]` — parameterized archive views.
- `[hearthwrite_explore]` — full explore UI shell; loads inline CSS/JS from theme files into handles `hw-explore-style` / `hw-explore`.
- `[hearthwrite_library]` — reader library; React island when `HW_LIBRARY_REACT` (`GET hw/v1/library`); PHP HTML fallback via `?hw_ui=php`.
- `[hw_custom_library]` — custom lists UI (same file, earlier section).

`HearthWriteStoryHeroShortcode.php`:

- `[hearthwrite_story_hero]` — story hero / tabs / reviews / chapters UI; emits inline CSS/JS blocks and expects `HearthwriteCore` for fetches.

---

## 7. Chapter reader architecture

1. **Singular `chapter`** template hits WordPress theme as usual.
2. **REST** supplies JSON for progressive enhancement (`hearthwrite/v1/chapter-reader/...`).
3. **`hw_chapter_reader_enqueue_frontend_script`** (priority 19) registers `hw-chapter-reader` from `hw_chapter_reader_resolve_js_asset()` — child `js/HearthWriteChapterReader.js` first, else parent.
4. **Script version** is currently a fixed string `2026_05_08_reader_phase1_clean_3` in PHP (not `filemtime` for this asset).
5. **Localized config:** `HearthWriteChapterReader` object includes `restBase`, labels, `icons` via `hw_icon()` when available.

Parallel **measurement** path: `HearthWriteTracking1.php` enqueues inline chapter tracking JS on singular chapters with `HW_CHAPTER_TRACKING_VERSION`.

---

## 8. Collections & explore

### Collections

- **Snapshot-driven** carousels and limits (`HW_COLLECTIONS_SNAPSHOT_VERSION`, cron hook `HW_COLLECTIONS_SNAPSHOT_CRON_HOOK`, lock key constants in PHP).
- **Cron scheduling** also uses custom interval name `fifteen_minutes` (see `KNOWN_ISSUES.md`).
- **Pretty routes:** `add_rewrite_rule` for `^collections/([^/]+)/?` … query vars `hw_collection_slug`, `hwca_page`; `template_redirect` renders archive without a normal WP page for that path.
- **Rewrite flush guard:** option `hw_collection_archive_rewrite_version` (code uses version string `'2'`).
- **Slug map:** `hw_collections_route_slug_map()` maps short slugs to canonical segment names (e.g. `popular` → `most-popular`).

### Explore

- **Detection:** `hw_explore_is_page()` true when singular page content contains shortcode `hearthwrite_explore`.
- **Base URL discovery:** scans published pages for that shortcode; fallback `home_url('/explore/')`.
- **Data:** client calls `hw/v1/explore/stories` + `filters`; server builds `WP_Query` with meta/tax filters (genre `taxonomy_exists('genre')`, `story_category`, word count meta `hw_story_word_count_cached`, rating, update frequency meta, story tag category term meta, etc.).

---

## 9. Discovery & ranking

- **Live discovery:** Explore REST handlers + meta/tax queries (`hw_explore_*` in `HearthWriteExplore.php`).
- **Offline / snapshot ranking:** Homepage and collections snapshot builders call into ranking benchmark helpers to normalize scores; percentile compression via `hw_ranking_compress_percentile_blend` and related helpers in `HearthWriteRankingBenchmarks.php`.
- **Stored scores:** Many `hw_*_score` and `hw_percentile_*` style fields referenced in ranking and snapshot code paths; clamping helper `hw_score_to_stored()` is **duplicated** (guarded by `function_exists`) across several PHP files — anti-pattern risk when versions diverge.

---

## 10. Taxonomies & Pods dependency

- Code assumes a **`genre`** taxonomy compatible with Pods (“Pods `genre` taxonomy” in docblock). `hw_genre_ensure_core_terms()` no-ops with error `genre_taxonomy_missing` if `taxonomy_exists('genre')` is false.
- **`story_category`** is registered in PHP for `story` post type (Original / Fanfiction seed terms); REST-enabled; rewrite slug `story-category`.
- **`story_tag`** — extensive machinery for assigning each tag to a high-level **category bucket** via term meta (`hw_story_tag_category`, assignment method, ambiguity flags) and scheduled audits.

Pods plugin **is installed** in this project’s `plugins` directory; CPT/taxonomy **definitions** themselves are not duplicated inside the theme files reviewed.

---

## 11. Permalinks & routing requirements

- Flush rewrite rules after changing collection rules; code triggers flush when `hw_collection_archive_rewrite_version` changes.
- **`redirect_canonical`** is disabled for collection archive requests to avoid WordPress “helpfully” redirecting custom paths away.
- **Explore** needs a real published **Page** containing `[hearthwrite_explore]` for `hw_explore_base_url()` to resolve to the correct permalink (otherwise fallback `/explore/` must exist as a valid route).

---

## 12. Frontend architecture (concrete patterns)

- **Inline assets:** Explore and collections often `file_get_contents` CSS/JS from disk and `wp_add_inline_style` / `wp_add_inline_script` into registered empty handles (bypasses separate `.asset.php` dependency maps).
- **Versioning:** Explore/homepage/collection scripts frequently use `filemtime` on disk paths when enqueuing; chapter reader uses a **fixed** version string.
- **Story page:** Large inline `<style>` / `<script>` sections inside shortcode output in `HearthWriteStoryHeroShortcode.php` plus `HearthWriteStoryFrontendJS.js` for modular behaviors targeting `[data-hw-story-root]`.
- **Icons:** `hw_icon()` stroke SVG paths; chapter reader consumes a small subset via localized config.

---

## 13. Administrative / maintenance hooks

Examples (non-exhaustive):

- `admin_post_hw_repair_integrity` — integrity repair pipeline.
- `admin_post_hw_home_rebuild_snapshot`, `admin_post_hw_collections_rebuild_snapshot`, explore backfill actions.
- Admin menus for snapshot diagnostics / rebuild controls in `HearthWriteExplore.php`, `HearthWriteHomeSnapshot.php`, `HearthWriteCollectionsSnapshot.php`.

---

## 14. Architectural rules going forward

1. **Single source of truth per behavior** — no duplicate PHP copies in WPCode and theme for the same hooks.
2. **Explicit bootstrap** — `functions.php` (or one `hearthwrite-bootstrap.php`) should `require_once` predictable module order; avoid “mystery snippet” loading.
3. **Align filesystem paths** — use one convention (`css/` vs `CSS/`) and lowercase **URL** segments for cross-platform deploys.
4. **Version bumps** — when fixing JS/CSS, bump `filemtime`-eligible files or intentional version constants so caches invalidate.
5. **SQL ON DUPLICATE clauses** — qualify column names if MySQL reports ambiguity (see `KNOWN_ISSUES.md`).
