# Hearthwrite — Migration Status (WPCode → Child Theme Files)

## Current `kadence-child` tree (filesystem)

```
kadence-child/
├── functions.php          ← only enqueues parent style (no Hearthwrite requires)
├── style.css              ← child theme header (Template: kadence)
├── CSS/
│   ├── HearthWriteChapterReader.css
│   ├── HearthWriteCollectionArchive.css
│   ├── HearthWriteCollections.css
│   ├── HearthWriteExplore.css
│   ├── HearthWriteHomepage.css
│   └── HearthWriteStoryPageCSS.css
├── JS/
│   ├── HearthWriteChapterReader.js
│   ├── HearthWriteCollectionArchive.js
│   ├── HearthWriteCollections.js
│   ├── HearthWriteExplore.js
│   └── HearthWriteStoryFrontendJS.js
└── PHP/
    ├── HearthWriteCoreSystems.php
    ├── HearthWriteIconsPack.php
    ├── HearthWriteMetricsEngine.php
    ├── HearthWriteRankingBenchmarks.php
    ├── HearthWriteStoryHeroShortcode.php
    └── HearthWriteTracking1.php
```

**Also related (parent theme duplicates):**

- `kadence/js/HearthWriteChapterReader.js`
- `kadence/css/HearthWriteChapterReader.css`

---

## File-driven vs WPCode-driven (honest status)

| Area | File-backed in repo? | Loaded by committed `functions.php`? | Typical live driver today |
|------|----------------------|----------------------------------------|---------------------------|
| Core systems, explore, collections, AJAX | Yes (`HearthWriteCoreSystems.php`) | **Yes** (`functions.php` bootstrap) | Deactivate duplicate WPCode PHP that pastes the same code |
| Story hero + chapter REST + reader enqueue | Yes (`HearthWriteStoryHeroShortcode.php`) | **Yes** (`functions.php` after Icons + Core) | Deactivate duplicate WPCode PHP that pastes the same code |
| Tracking + chapter inline JS | Yes (`HearthWriteTracking1.php`) | **No** | WPCode / unknown loader |
| Metrics engine | Yes (`HearthWriteMetricsEngine.php`) | **No** | WPCode / unknown loader |
| Icons | Yes (`HearthWriteIconsPack.php`) | **No** | WPCode / unknown loader |
| Frontend static JS/CSS | Yes (`JS/`, `CSS/`) | **No** | Enqueued only if PHP modules run |

---

## Migration goal

**End state:** All Hearthwrite PHP is required from **`kadence-child/functions.php`** (or a single `hearthwrite-load.php` required there). WPCode holds **zero** duplicated Hearthwrite PHP, or only tiny glue that calls public APIs.

**Why:** Eliminates load-order surprises and duplicate `function_exists` forks (see `PROJECT_STATE.md` lesson).

---

## Recommended migration order

1. **Bootstrap shell** — add a documented `require_once` list to `functions.php` in dependency order, for example:
   - `HearthWriteIconsPack.php` (icons before hero/shortcodes that call `hw_icon()` early)
   - `HearthWriteCoreSystems.php` (pulls ranking benchmarks internally)
   - `HearthWriteMetricsEngine.php`
   - `HearthWriteTracking1.php`
   - `HearthWriteStoryHeroShortcode.php`  
   *Validate on staging: no `Cannot redeclare function` errors.*
2. **Deactivate overlapping WPCode PHP snippets** one by one, verifying explore, collections, story hero, chapter pages, and login merge.
3. **Normalize disk paths** — rename `CSS`/`JS` to lowercase **or** update PHP strings to match production case-sensitive paths (see `KNOWN_ISSUES.md`).
4. **Remove parent theme duplicates** or stop editing them — pick **child** (or parent) as the single canonical location for chapter reader assets.
5. **Cron / schedule fix** — ensure `fifteen_minutes` is registered before `wp_schedule_event` runs (hook priority adjustment), then re-save cron.
6. **SQL merge fix** — qualify ambiguous columns in `hw_merge_reader_identity()` tracking upserts; retest guest → login flow with `WP_DEBUG_LOG`.

---

## Cache & versioning conventions (as implemented today)

| Asset / system | Versioning mechanism |
|----------------|---------------------|
| Core AJAX bridge `hw-core-data` | `HW_CORE_VERSION` (`1.0.0`) |
| Scalable tables | Option `hw_scalable_storage_version` / constant `HW_SCALABLE_STORAGE_VERSION` |
| Tracking tables | Option `hw_tracking_storage_version` |
| Chapter tracking inline script | `HW_CHAPTER_TRACKING_VERSION` (`1.1.0`) |
| Chapter reader JS (registered URL) | Fixed string `2026_05_08_reader_phase1_clean_3` in `HearthWriteStoryHeroShortcode.php` |
| Explore / collections inline files | `filemtime()` on disk path when file exists; fallback `HW_CORE_VERSION` |
| Homepage / collections snapshots | Constants `HW_HOME_SNAPSHOT_VERSION`, `HW_COLLECTIONS_SNAPSHOT_VERSION` |
| Metrics | `HW_METRICS_VERSION`; `HW_METRICS_REALTIME_RECALC` flag |

**Convention going forward:** prefer **`filemtime`** or explicit **semver constants** per deploy for any user-facing JS/CSS; avoid long-lived fixed strings unless intentional “cache bust this exact build”.

---

## Debugging workflow (post-migration)

1. Confirm **which file** defines a function: search `function hw_` across `kadence-child/PHP/`.
2. Add **temporary** `error_log` at top of suspected module with file path (remove after).
3. Watch `wp-content/debug.log` during reproduce; correlate with **URL**, **user guest vs logged-in**, and **query vars** (`hw_collection_slug`, etc.).
4. For REST, hit `/wp-json/hw/v1/explore/stories` and `/wp-json/hearthwrite/v1/chapter-reader/{id}` directly.
5. For permalinks, visit **Settings → Permalinks** (save) after route changes, in addition to code-driven flushes.

---

## Architectural rules (migration phase)

- Do **not** edit the same logic in WPCode and theme during migration; **move then delete**.
- After each move, run **smoke tests**: story hero shortcode page, chapter singular, explore page, one `/collections/{slug}/` URL, login as guest-with-key then merge.
- Keep this documentation updated when WPCode snippet inventory changes.
