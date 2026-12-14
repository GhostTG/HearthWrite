# Hearthwrite — Migration Status (WPCode → Child Theme Files)

## Current loader (committed `functions.php`)

Control flag: `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` (define in `wp-config.php`).

| Area | File-backed? | Loaded by `functions.php`? | Notes |
|------|--------------|----------------------------|-------|
| Icons | Yes | Yes when flag true; else via Core fallback | |
| Core / explore / collections / AJAX | Yes | Flag true **or** fallback if `hw_table_name` missing | Deactivate pasted WPCode Core |
| Ratings | Yes | Flag true **or** Core fallback | |
| Chapter discussion | Yes | Always if symbols missing | |
| Story hero + chapter REST | Yes | Flag true **or** hero fallback | |
| Tracking | Yes | Flag true **or** tracking fallback | |
| Metrics | Yes | Flag true only (or WPCode) | |
| Global nav | Yes | Always | |
| Author dashboard | Yes | Always | |
| Frontend CSS/JS | Yes (`CSS/`, `JS/`) | Enqueued by PHP modules | Path case must match disk |

## Child tree (representative)

```
kadence-child/
├── functions.php          ← loader + fallbacks + enqueues
├── style.css
├── CSS/                   ← uppercase on disk (canonical)
├── JS/
├── PHP/                   ← HearthWrite*.php modules
├── tests/import/
└── tools/                 ← ad-hoc CLI diagnostics
```

Parent may still contain `kadence/js|css/HearthWriteChapterReader.*` — **child is canonical**.

## Migration goal

**End state:** All HearthWrite PHP required from child `functions.php` with flag **true**. WPCode holds zero pasted duplicates (or thin requires only).

## Remaining checklist

1. ~~Bootstrap shell in `functions.php`~~ — present (flag + fallbacks).
2. ~~Local cutover~~ — `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=true`; overlapping PHP snippets **draft** (2026-08-21). Optional: delete drafts for clarity.
3. Path-case: PHP strings must match `CSS/` / `JS/` (CI `--ci` gate).
4. Do not edit parent theme reader copies.
5. Cron: register host ping (`infra/bin/hw-cron-ping.*`) so snapshots / `future` chapters run on quiet hosts.
6. Merge SQL: qualified columns + discussion tables (platform hardening).
7. Keep `ACTIVE_SNIPPETS.md` inventory current after WPCode changes.
8. Prod/staging: same loader flag; `drift --ci` clean of **active** pastes before flip.

## Cache & versioning (as implemented)

| Asset / system | Mechanism |
|----------------|-----------|
| Core AJAX `hw-core-data` | `HW_CORE_VERSION` |
| Scalable / tracking tables | Version options + `dbDelta` |
| Explore / collections files | Prefer `filemtime()` |
| Homepage / collections snapshots | Snapshot version constants |
| Chapter reader JS | Version string / filemtime in hero module |

Prefer `filemtime` or semver constants for user-facing assets.

## Debugging workflow

1. Confirm which file defines a function under `kadence-child/PHP/`.
2. Check whether WPCode also pastes the same symbol (`hw-infra.php drift`).
3. Watch `wp-content/debug.log`.
4. REST: `/wp-json/hw/v1/explore/stories`, `/wp-json/hearthwrite/v1/chapter-reader/{id}`.
5. Platform checks: see `docs/backend-platform.md`.

_Last updated: 2026-08-21._
