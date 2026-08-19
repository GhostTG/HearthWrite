# Hearthwrite WordPress architecture

Engineering reference for **how Hearthwrite sits on WordPress**: loading strategy (child theme vs WPCode), hooks, shortcodes, AJAX, Pods, and operational boundaries. For product-level overview see [`HEARTHWRITE_SYSTEM_OVERVIEW.md`](HEARTHWRITE_SYSTEM_OVERVIEW.md).

---

## WordPress philosophy

1. **WordPress as CMS + runtime** — Content types (`story`, `chapter`, `story_interaction`, …), taxonomies, options/transients, cron, and `admin-ajax.php` are first-class. Hearthwrite **extends** them rather than replacing the admin or front controller.
2. **Kadence as presentation shell** — The **Kadence child theme** owns `functions.php`, static assets, and optional `PHP/*.php` modules. Story/chapter pages use **full-bleed CSS** to neutralize Kadence container widths where immersion requires it.
3. **Incremental extension** — New behavior is added via **hooks** (actions/filters), **shortcodes**, and **REST** routes; large refactors are avoided in favor of table-backed or snapshot-backed scaling (see [`homepage-architecture.md`](homepage-architecture.md), [`discovery-ranking.md`](discovery-ranking.md)).
4. **Backward compatibility** — Shortcode tags, AJAX `action` names, meta keys, and Pods field names are treated as **public contracts** unless a versioned migration is planned.

---

## WPCode usage

WPCode runs **eval’d PHP snippets** in production for some teams (large hero snippet, core snippet). That creates constraints:

| Risk | Mitigation in repo |
|------|---------------------|
| Duplicate `function` definitions | `function_exists()` guards on every major entry; **never** load child `PHP/*.php` and WPCode copies of the same file without coordination. |
| Snippet load order | Documented in [`functions.php`](../wp-content/themes/kadence-child/functions.php): **Core** (tables, AJAX, guest key) → **Icons** (`hw_icon` only) → **Story Hero** (needs icons). |
| Silent eval failure (large hero) | `kchw_hw_bootstrap_hearthwrite_hero_php` loads `HearthWriteStoryHeroShortcode.php` from disk if `hw_chapter_layout_v1_render` is missing. |
| Duplicate front-end JS | `wp_print_scripts` / filters strip WPCode handles when child theme enqueues **`kchw-hw-*`** equivalents (e.g. explore, collections, chapter reader). `wpcode_snippet_output` filter **blank snippet 434** on singular `story` when child serves story JS. |

**`KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP`** (default `false` in `functions.php`): set **`true`** in `wp-config.php` to load all Hearthwrite PHP from **`kadence-child/PHP/`** instead of WPCode—useful when debugging snippet conflicts.

---

## Shortcode architecture

| Tag | Callback (typical) | Defined in |
|-----|-------------------|------------|
| `hearthwrite_homepage` | `hw_homepage_shortcode` | `HearthWriteCoreSystems.php` |
| `hearthwrite_explore` | `hw_explore_shortcode` | `HearthWriteCoreSystems.php` |
| `hearthwrite_collections` | `hw_collections_shortcode` | `HearthWriteCoreSystems.php` |
| `hearthwrite_collection_archive` | `hw_collection_archive_shortcode` | `HearthWriteCoreSystems.php` |
| `hw_custom_library` | `hw_custom_library_shortcode` | `HearthWriteCoreSystems.php` |
| `hearthwrite_story_hero` | `hw_story_hero_shortcode` | `HearthWriteStoryHeroShortcode.php` — **re-registered** on `wp_loaded` in `functions.php` |
| `hw_story_tracking_debug` | `hw_tracking_debug_metrics_shortcode` | `HearthWriteTracking1.php` |
| `hw_metrics_debug` | `hw_metrics_debug_shortcode` | `HearthWriteMetricsEngine.php` |

**Content filters (non-shortcode entry):**

- `hw_auto_render_story_hero` — prepends hero on singular `story` when `[hearthwrite_story_hero]` is absent.
- `hw_chapter_layout_v1_filter_content` — wraps singular `chapter` content in reader layout v1.

**Organization principle:** Discovery/home/collections live in **Core Systems** (one large integration file); **story/chapter presentation** lives in **Story Hero**; **read analytics** shortcodes/debug live next to **Tracking** / **Metrics**.

---

## AJAX architecture

**Transport:** `admin-ajax.php` with `action` parameter; handlers registered for both **`wp_ajax_{action}`** and **`wp_ajax_nopriv_{action}`** where guests are supported.

**Pattern:**

1. **`check_ajax_referer('hw_story_nonce', 'nonce')`** at the top of handlers (shared nonce name for most reader/story endpoints).
2. **`wp_send_json_success` / `wp_send_json_error`** (or legacy `hw_json_*` helpers) for structured responses.
3. **Sanitize inputs** — `absint`, `sanitize_text_field`, `sanitize_key`, `wp_kses_post` for review bodies, etc.
4. **Business logic** in PHP — JS sends minimal fields; counts and caps enforced server-side.

**Ownership split:**

| Domain | File | Examples |
|--------|------|----------|
| **Interactions & library** | `HearthWriteCoreSystems.php` | `hw_toggle_interaction`, `hw_set_reader_status`, `hw_submit_review`, `hw_vote_review`, `hw_toggle_chapter_like`, custom lists |
| **Chapter read tracking** | `HearthWriteTracking1.php` | `hw_track_chapter_open`, `hw_track_scroll_milestone`, `hw_complete_chapter`, `hw_track_chapter_time` |
| **Chapter discussion** | `HearthWriteChapterDiscussion.php` | comments, comment votes, emoji |
| **Metrics (admin-ish)** | `HearthWriteMetricsEngine.php` | `hw_recalculate_story_metrics` |

**Admin POST (non-AJAX):** `admin_post_hw_repair_integrity`, `admin_post_hw_home_rebuild_snapshot`, `admin_post_hw_collections_rebuild_snapshot`, explore backfill actions — use **`check_admin_referer`** / capability checks in their respective handlers.

---

## Enqueue systems

**Child theme** (`functions.php`, priority **100** on `wp_enqueue_scripts`):

- **Conditional CSS/JS** by queried post content (`has_shortcode`) or route (`hw_collection_slug`) or `is_singular('story'|'chapter')`.
- **Cache busting** — `filemtime` via `kchw_hw_child_asset_ver()`.
- **Shims** — When CoreSystems is not loaded (WPCode-only PHP), **`window.HearthwriteCore`** is inlined before story JS with `{ ajaxUrl, nonce }`.
- **Dequeue/deregister** — Avoid double-loading WPCode handles when child owns the same behavior (`wp_print_scripts` / `wp_print_styles` at priority 0).

**PHP-owned enqueues** (inside modules):

- `hw_chapter_reader_enqueue_frontend_script` in `HearthWriteStoryHeroShortcode.php` (priority 19) for alternate reader bootstrap.
- Inline **chapter tracking** script on empty handle `hw-chapter-tracking` (`HearthWriteTracking1.php`).

---

## Pods integration

- **Pods** supplies CPTs/fields used across the platform (`story`, `chapter`, `story_interaction`, taxonomies like `genre`, `story_tag`, `story_status`) — see system overview.
- **PHP** references Pods-shaped meta (`interaction_story`, `interaction_type`, `chapter_progress` fields, etc.) via **`get_post_meta` / `update_post_meta`** and `WP_Query` on `story_interaction`.
- **Scalable tables** (`hw_reader_interactions`, …) **mirror** high-volume interaction rows while **preserving** CPT records where editorial or legacy workflows need posts (e.g. reviews).
- **Helper bridge:** `hw_get_or_create_interaction`, `hw_find_interaction` (Core Systems) abstract “table first, CPT fallback” for reader-facing code; Tracking depends on these for **`chapter_progress`**.

---

## Child theme structure

```
kadence-child/
  functions.php          # Bootstrap flags, enqueues, shortcode re-registration, WPCode conflict guards
  style.css              # Child theme header (minimal; heavy UI in CSS/)
  PHP/
    HearthWriteCoreSystems.php       # Tables, interactions, AJAX, homepage/collections/explore shortcodes
    HearthWriteTracking1.php         # Tracking tables, chapter AJAX, inline tracking bootstrap
    HearthWriteRankingBenchmarks.php # Snapshot ranking helpers (required from Core when readable)
    HearthWriteStoryHeroShortcode.php# Story hero, chapter layout v1, REST chapter-reader payload
    HearthWriteChapterDiscussion.php
    HearthWriteMetricsEngine.php
    HearthWriteIconsPack.php
  CSS/   HearthWrite*.css
  JS/    HearthWrite*.js
  tools/ # Diagnostics, WPCode migration helpers
```

**Convention:** New **table-backed** or **AJAX** features that belong to “platform core” default to **Core Systems** unless they are strictly analytics events (then **Tracking**).

---

## Helper function philosophy

- **`function_exists` guards** — Allow safe double-inclusion and WPCode/child coexistence during migrations.
- **Single-purpose helpers** — `hw_table_name`, `hw_current_user_or_guest_key`, `hw_score_to_stored`, `hw_find_interaction`, `hw_tracking_table`, `hw_chapter_get_story_id` — avoid copy-paste SQL or key logic in shortcodes.
- **JSON responses** — Consistent shapes for AJAX consumers (`active`, counts, `lists`, etc.).
- **Filters for extension** — Ranking, persistence, and discovery use `apply_filters` (documented in ranking/home docs) instead of forking Core.

---

## Modularity philosophy

| Module | Responsibility |
|--------|----------------|
| **Core Systems** | Persistence primitives, interaction CRUD, scalable tables, story/social AJAX, discovery **surfaces** that share aggregates (explore, homepage snapshot builders). |
| **Tracking** | Event tables, marks, sessions, chapter open/milestone/complete/time, **inline client bootstrap**, `hw_tracking_recalc_discovery`. |
| **Ranking benchmarks** | Pure functions + options/transient sync; no direct AJAX. |
| **Story Hero** | Shortcode + chapter layout + REST payload for reader stream. |
| **Chapter Discussion** | DB tables + AJAX only for discussion. |
| **Metrics engine** | Fan/community score recalcs; optional AJAX/debug. |

**Dependency direction:** Tracking **may call** Core helpers and ranking readers; Core **should not** call deep tracking internals except through public functions (`hw_tracking_recalc_discovery`, `hw_get_reader_progress_interaction`).

---

## Reusable system philosophy

- **One nonce family** for reader-facing AJAX simplifies front-end config (`hw_story_nonce`).
- **One reader key** concept (`user_{id}` / `guest_{uuid}`) shared across interactions, tracking, and merge-on-login.
- **Snapshot options** for expensive lists (`hw_home_snapshot_v1`, collections snapshot) — reuse ranking pack builders.
- **REST + AJAX split** — Public chapter HTML payload via **REST** (`hearthwrite/v1/chapter-reader/{id}`); Explore listing via **`hw/v1/explore/stories`** (batched meta + reader status); mutations via **AJAX** with nonces.

---

## Security considerations

1. **Nonces** — `check_ajax_referer` on all public AJAX handlers; admin actions use **`check_admin_referer`** + **`current_user_can`** where appropriate.
2. **Capabilities** — Snapshot rebuilds, integrity repair, metrics debug restricted to administrators.
3. **REST** — Chapter reader GET uses **`permission_callback` => `__return_true`** for published content; payload must stay **sanitized** (`wp_kses_post` on HTML)—do not leak draft or private fields.
4. **SQL** — Prefer `$wpdb->prepare` for dynamic values; table-backed marks use **`INSERT IGNORE`** for idempotency.
5. **Cookies** — Guest keys HttpOnly considerations delegated to WP cookie API; merge-on-login reduces orphaned guest rows.

---

## Nonce systems

| Nonce action | Typical consumer |
|--------------|------------------|
| `hw_story_nonce` | Story page JS, chapter reader (`likeNonce` / `discussionNonce`), tracking inline script (`HearthwriteChapter`), most `hw_*` AJAX handlers. |

Admin-only flows use dedicated nonce names in their `admin_post_*` handlers (see Core Systems near `hw_repair_integrity`, homepage rebuild).

---

## Scalability considerations

- **Options table** — Large snapshots and WPCode option payloads can approach `max_allowed_packet`; monitor option sizes (see [`database-schema.md`](database-schema.md)).
- **AJAX hot paths** — Chapter tracking fires on scroll/time; keep handlers **O(1)** per request (marks, meta bumps), not full-catalog queries.
- **Cron** — Homepage/collections snapshots every 15 minutes; tracking benchmark hourly—plan DB load under peak editorial.
- **Object cache** — If Redis/Memcached is added, verify transients and option writes behave as expected for snapshot locks.

---

## Deployment considerations

1. **WPCode vs child PHP** — Document which snippets are authoritative in prod; use **`KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP`** for staging parity when debugging.
2. **Asset pipeline** — Child theme ships **versioned** CSS/JS via `filemtime`; clear CDN/host cache on deploy.
3. **Case-sensitive paths** — Linux servers: `CSS/` vs `css/` in PHP paths must match disk (see [`homepage-architecture.md`](homepage-architecture.md) note).
4. **DB migrations** — `dbDelta` gated by options `hw_scalable_storage_version`, `hw_tracking_storage_version`, `hw_chapter_discussion_db_v`; bump constants to apply schema changes once per environment.
5. **Snippet 434** — Story front-end duplicate suppression is intentional; re-enable only if child enqueue is removed.

---

## Backward compatibility philosophy

- **Preserve shortcodes** — Old pages embedding `[hearthwrite_*]` must keep working; new names are additive.
- **Preserve AJAX action strings** — Mobile apps or cached JS may hardcode `action=`; version new APIs under new action names if payloads break.
- **Preserve meta keys** — Pods and legacy reports depend on stable keys (`rating_weighted`, `hw_momentum_score`, …).
- **Dual storage** — Table + CPT for interactions during migration; `hw_find_interaction` hides the transition from UI code.

---

## Core Systems vs Tracking (summary)

| Aspect | **HearthWriteCoreSystems** | **HearthWriteTracking1** |
|--------|---------------------------|---------------------------|
| **Primary role** | Interactions, reviews, lists, likes, votes, homepage/collections/explore, integrity repair, **table install** for `hw_reader_*` | Read **events**, marks, sessions, **chapter** AJAX, **inline** scroll/time client, `hw_tracking_recalc_discovery` |
| **Tables** | `hw_reader_interactions`, `hw_review_votes`, `hw_chapter_likes`, reader lists | `hw_tracking_marks`, `state`, `sessions`, `events` |
| **Typical caller** | Story page buttons, integrity tools | Chapter singular page |
| **Discovery output** | Consumes meta; snapshot builders write `hw_popularity_score` etc. | **Writes** momentum/hidden/binge and recent-window meta from events |

They meet at **`hw_tracking_recalc_discovery($story_id)`** (called after opens/completes/social events) and shared helpers (`hw_get_or_create_interaction`, reader keys).

---

## Related documentation

- [`interaction-system.md`](interaction-system.md) — reader keys, interaction types, AJAX field maps.
- [`tracking-system.md`](tracking-system.md) — tracking tables and handlers.
- [`database-schema.md`](database-schema.md) — custom tables and options.
- [`story-page-system.md`](story-page-system.md) / [`chapter-reader.md`](chapter-reader.md) — front-end entry points.
- [`ARCHITECTURE.md`](../ARCHITECTURE.md) — if present at repo root.

---

*Last reviewed against `functions.php`, `HearthWriteCoreSystems.php` (shortcodes, AJAX, admin_post), `HearthWriteTracking1.php` (AJAX, inline script), and `HearthWriteChapterDiscussion.php` (AJAX).*
