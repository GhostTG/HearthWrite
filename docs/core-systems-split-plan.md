# CoreSystems split plan

**Status:** **Complete** (2026-08-29) — loader + 9 modules shipped.  
**Loader:** `HearthWriteCoreSystems.php` (39 lines)  
**Goal:** Thin loader + focused modules without changing shortcodes, AJAX names, REST routes, or option keys.

**Verified:** 2026-08-29 via `hw-infra.php all` — 79 PHP files lint OK, snapshots/cron PASS, homepage 54 queries/22ms.

---

## Why split

1. **Maintainability** — interactions, explore REST, homepage snapshot, collections, and homepage render are unrelated concerns in one file.
2. **Explore code is physically split today** — REST/query logic (lines ~2636–3701) is separated from explore UI/enqueue (lines ~5988–6409) by collections code.
3. **Loader contract** — `kchw_hw_canonical_php_modules()` guards on `hw_table_name`; that guard must remain on the **loader** file or first included module.

---

## Target module map

```
HearthWriteCoreSystems.php          ← thin loader (~80 lines) + hw_table_name if needed
├── HearthWriteCoreFoundation.php   ← lines 1–1970 (minus moved requires)
├── HearthWriteDiscoveryTaxonomy.php ← lines 1971–2635
├── HearthWriteExplore.php          ← lines 2636–3701 + 5988–6409
├── HearthWriteHomeSnapshot.php     ← lines 3702–4186 + 6411–6451 (cron)
├── HearthWriteCollectionsSnapshot.php ← lines 4187–5045
├── HearthWriteCollections.php      ← lines 5050–5987 (hub + archive route)
└── HearthWriteHomepage.php         ← lines 6460–8792 (+ shortcode at 8792)
```

**Existing requires at top of CoreSystems (keep on loader or Foundation):**

- `HearthWriteHelpers.php`
- `HearthWriteRankingBenchmarks.php` (homepage/collections snapshots)
- `HearthWriteRateLimit.php`
- `HearthWriteStoryTrust.php`
- `HearthWriteRatings.php` (also in canonical list — ensure no double-require)

---

## Exact cut lines (1-based, inclusive)

Copy line ranges from current `HearthWriteCoreSystems.php` **before** editing. Line numbers refer to file as of 2026-08-28.

### Module A — `HearthWriteCoreFoundation.php`

| Range | Content |
|-------|---------|
| **34–1970** | `hw_table_name` through `hw_vote_review` AJAX hooks |
| Includes | Scalable tables, interactions DB, merge identity, all core AJAX, custom lists, chapter likes, review votes |

**Do not move:** Lines 1–33 (ABSPATH, constants, requires) → stay on loader.

**Section headers inside A:**

| Line | Section |
|------|---------|
| 167 | Scalable storage helpers |
| 894 | Legacy CPT interaction bridge |
| 1020 | Aggregate recalculation |
| 1149 | Follow helpers |
| 1220 | Reader status AJAX |
| 1277 | Story view tracking |
| 1315 | Reviews |
| 1408 | `hw_enqueue_core_frontend_data` (sitewide) |
| 1425 | Admin integrity repair |
| 1504–1730 | Custom reader lists |
| 1764–1893 | Chapter likes + legacy review upvote |
| 1893–1970 | `hw_vote_review` |

### Module B — `HearthWriteDiscoveryTaxonomy.php`

| Range | Content |
|-------|---------|
| **1971–2635** | Snapshot constants block start + genre seed + `story_category` / `story_tag` taxonomies |

**Note:** Lines 1975–2004 are shared snapshot **constants** used by home + collections. Options:

- **Recommended:** Move constants to a tiny `HearthWriteDiscoveryConstants.php` included by B, D, E, G.
- **Minimal change:** Duplicate `if (!defined(...))` guards in each consumer (already pattern in file).

**Key functions:** `hw_genre_ensure_core_terms`, `hw_register_story_category_taxonomy`, `hw_story_tag_category_defs`, etc.

### Module C — `HearthWriteExplore.php`

| Range | Content |
|-------|---------|
| **2636–3701** | Explore query, REST (`hw/v1/explore/*` at 3357–3380), admin backfill screens |
| **5988–6409** | `hw_explore_polish_enabled` through `add_shortcode('hearthwrite_explore', …)` |

**Merge note:** Between 3701 and 5988 sits homepage snapshot + collections snapshot + collections UI — explore UI was appended after collections.

**Key exports:**

- REST: `hw/v1/explore/stories`, `/filters`, `/diagnostic`
- Shortcode: `hearthwrite_explore`
- Enqueue: `hw_explore_enqueue_assets()` — **remove inline `file_get_contents`** during split; rely on `functions.php` `kchw-hw-explore` only

### Module D — `HearthWriteHomeSnapshot.php`

| Range | Content |
|-------|---------|
| **3702–4186** | `hw_home_debug_enabled` through end of `hw_collections_build_snapshot_v1` **exclusive** |

Actually **3702–4186** ends at start of `hw_collections_get_snapshot`. Verify line 4187:

- **3702–4186** = `hw_home_*` snapshot builder only (`hw_home_build_snapshot_v1`, featured config, popularity scoring)
- **6411–6451** = Cron interval + `hw_home_schedule_snapshot_rebuild`, `hw_home_cron_rebuild_snapshot`, admin rebuild

| Range | Content |
|-------|---------|
| **6411–6451** | Home snapshot cron + `admin_post_hw_home_rebuild_snapshot` |

### Module E — `HearthWriteCollectionsSnapshot.php`

| Range | Content |
|-------|---------|
| **4187–5045** | `hw_collections_get_snapshot` through collections admin screen (ends before collections page shortcode section) |

Includes `hw_collections_build_snapshot_v1`, cron `hw_collections_cron_rebuild_snapshot`, admin UI.

| Range | Content |
|-------|---------|
| **6429–6434** | `hw_collections_schedule_snapshot_rebuild` (cron registration) |

### Module F — `HearthWriteCollections.php`

| Range | Content |
|-------|---------|
| **5050–5987** | `hw_collections_is_bleed_page` through `hw_collection_archive_template_controller` (before explore polish helpers) |

**Shortcodes:**

- `hearthwrite_collections` (line 5663)
- `hearthwrite_collection_archive` (line 5939)

**Routes:** `hw_collection_archive_register_routes` (init 5088), rewrite flush 5155.

**Enqueue:** `hw_collections_enqueue_assets`, `hw_collection_archive_enqueue_assets` — dedupe with `functions.php` during split.

### Module G — `HearthWriteHomepage.php`

| Range | Content |
|-------|---------|
| **6460–8792** | `hw_homepage_is_bleed_page` through `hw_homepage_shortcode` + `add_shortcode('hearthwrite_homepage', …)` |

Includes bleed helpers, Hearth Wash/flank URL builders, card renderers, full homepage shortcode HTML + inline JS.

**Enqueue:** `hw_homepage_enqueue_assets` (6594) — dedupe with `functions.php` `kchw-hw-homepage`.

---

## Thin loader sketch

```php
<?php
// HearthWriteCoreSystems.php — loader only
if (!defined('ABSPATH')) exit;

if (!defined('HW_CORE_VERSION')) define('HW_CORE_VERSION', '1.0.0');
if (!defined('HW_SCALABLE_STORAGE_VERSION')) define('HW_SCALABLE_STORAGE_VERSION', '1.0.0');

$dir = __DIR__;
foreach ([
    'HearthWriteHelpers.php',
    'HearthWriteRankingBenchmarks.php',
    'HearthWriteRateLimit.php',
    'HearthWriteStoryTrust.php',
    'HearthWriteCoreFoundation.php',
    'HearthWriteDiscoveryTaxonomy.php',
    'HearthWriteExplore.php',
    'HearthWriteHomeSnapshot.php',
    'HearthWriteCollectionsSnapshot.php',
    'HearthWriteCollections.php',
    'HearthWriteHomepage.php',
] as $basename) {
    $path = $dir . '/' . $basename;
    if (is_readable($path)) {
        require_once $path;
    }
}

// Guard for kchw_hw_canonical_php_modules — hw_table_name must exist
if (!function_exists('hw_table_name')) {
    function hw_table_name($suffix) { /* … or require Foundation first */ }
}
```

**Better:** Keep `hw_table_name` in `HearthWriteCoreFoundation.php` line 34+ and list Foundation first; canonical guard `hw_table_name` unchanged.

---

## Phased rollout (minimize regressions)

### Phase 0 — Prep (no behavior change)

1. Run `hw-infra.php all` + import suite + Playwright smoke — baseline PASS.
2. Add grep test: every `add_shortcode('hearthwrite_*'` path documented in `docs/`.
3. Snapshot git tag.

### Phase 1 — Extract Foundation (lowest risk)

1. Cut lines **34–1970** → `HearthWriteCoreFoundation.php`
2. CoreSystems `require_once` Foundation
3. Run merge smoke + smoke tests
4. **Estimated effort:** 2–4 hours

### Phase 2 — Extract Explore (highest value)

1. Cut **2636–3701** and **5988–6409** → `HearthWriteExplore.php`
2. Remove `file_get_contents` explore enqueue; keep `functions.php` as sole explore assets
3. Test `/explore/` filters + REST `hw/v1/explore/stories`
4. **Estimated effort:** 4–6 hours

### Phase 3 — Snapshots

1. Extract B (taxonomy), D (home snapshot), E (collections snapshot)
2. Run `hw-infra.php perf` — snapshot age + cron
3. Manual: homepage sections, collections hub

### Phase 4 — UI modules

1. Extract F (collections UI), G (homepage render)
2. Remove remaining inline CSS/JS enqueues from extracted files
3. Delete dequeue shims in `functions.php` once Core no longer registers `hw-*` handles

### Phase 5 — Loader cleanup

1. Update `ARCHITECTURE.md`, `docs/wordpress-architecture.md`, `docs/homepage-architecture.md` paths
2. Delete empty legacy sections from old monolith (file should be ~40 lines)
3. Optional: add `DriftCheck` allowlist for intentional Community→Profile shortcode handoff until Community registration removed

---

## Dependency graph (include order)

```
Helpers, RankingBenchmarks, RateLimit, StoryTrust
        ↓
CoreFoundation  (hw_table_name, interactions, AJAX)
        ↓
DiscoveryTaxonomy  (genre, story_category, story_tag)
        ↓
    ┌───┴───┬───────────────┐
    ↓       ↓               ↓
Explore  HomeSnapshot  CollectionsSnapshot
    ↓       └───────┬───────┘
    ↓               ↓
    ↓         Collections (UI)
    ↓               ↓
    └───────→ Homepage (render; uses snapshot helpers from D)
```

**Ratings.php:** Loaded both from canonical list and Foundation require — dedupe to one path during split.

---

## What not to change (contracts)

| Contract | Owner after split |
|----------|-------------------|
| `hw_story_nonce` AJAX | Foundation |
| `HearthwriteCore` localize | Foundation (`hw_enqueue_core_frontend_data`) |
| `hw/v1/explore/*` REST | Explore |
| Options `hw_home_snapshot_v1`, `hw_collections_snapshot_v1` | HomeSnapshot / CollectionsSnapshot |
| Shortcodes `hearthwrite_homepage`, `_explore`, `_collections`, `_collection_archive` | Homepage / Explore / Collections |
| `hw_merge_reader_identity` | Foundation |
| Table installs `hw_scalable_storage_version` | Foundation |

---

## Success criteria

- [x] `php infra/bin/hw-infra.php all` → no new FAILs
- [x] `php infra/bin/hw-merge-smoke.php` → PASS
- [ ] Playwright `@smoke` green (run locally when URLs configured)
- [x] `hw-infra.php drift` → WPCode drafts removed
- [ ] No `file_get_contents` asset inlining in PHP modules (follow-up: rely on `functions.php` disk enqueue only)
- [x] Largest file &lt; 2,500 lines (`HearthWriteHomepage.php` ~2,200; was 8,792 monolith)

---

## Related follow-ups (outside Core split)

1. Lazy-load `HearthWriteAuthorDashboard.php` submodules (studio-only)
2. Lazy-load Arena cluster (arena page + AJAX only)
3. Remove `hearthwrite_profile` from Community.php
4. Explore REST caching layer (separate perf initiative)
