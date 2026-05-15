# Hearthwrite — Project State

**Environment:** WordPress on local XAMPP (`WordPressWebsite` under `htdocs`).  
**Theme stack:** Parent **Kadence** + **Kadence Child** (`wp-content/themes/kadence-child`).  
**CMS plugins present in tree:** **Pods** (`wp-content/plugins/pods`), **WPCode** (marketed as *Insert Headers and Footers* — folder `wp-content/plugins/insert-headers-and-footers`), Kadence ecosystem plugins, security (Wordfence), etc.

## Hearthwrite code location

All first-party Hearthwrite PHP/JS/CSS for this project currently lives under the child theme:

- `wp-content/themes/kadence-child/PHP/` — backend, shortcodes, REST, AJAX, snapshots, taxonomies
- `wp-content/themes/kadence-child/JS/` — browser scripts (collections, explore, chapter reader, story frontend)
- `wp-content/themes/kadence-child/CSS/` — stylesheets (note **uppercase** directory names on disk)

**Duplicate assets:** The parent Kadence theme also contains `js/HearthWriteChapterReader.js` and `css/HearthWriteChapterReader.css`. Chapter reader resolution logic prefers the **active stylesheet (child)** first, then parent, but path strings use lowercase `js/` and `css/` segments (see `ARCHITECTURE.md` / `KNOWN_ISSUES.md`).

## Child theme bootstrap (critical)

`kadence-child/functions.php` (repository state) **only** enqueues the parent stylesheet. It does **not** `require_once` any `HearthWrite*.php` files.

A workspace-wide search shows **no** other theme/plugin file `require`/`include` of `HearthWriteCoreSystems.php` or sibling modules. Therefore, for Hearthwrite PHP to run, it must be loaded by **WPCode snippets** (or another out-of-tree mechanism), not by the committed child `functions.php` alone.

## Architectural lesson (authoritative)

The project suffered **debugging instability from duplicate sources of truth**: the same behaviors and helpers existed both in **WPCode-managed PHP** and in **file-based theme PHP**. Edits in one place did not affect the other; logs and breakpoints pointed at the wrong copy.

**Long-term direction:** consolidate on a **single file-based architecture** in `kadence-child` (and minimal, non-duplicative WPCode if any).

## Runtime evidence

`wp-content/debug.log` on this machine shows Hearthwrite chapter tracking, explore/collections-adjacent cron messages, reader enqueue diagnostics, SQL errors on guest→user merge, and historical PHP parse noise. Use that log as a ground-truth complement to static code reading when diagnosing “why did production do X?”

## Documentation set

| File | Role |
|------|------|
| `ARCHITECTURE.md` | Systems map, data layer, APIs, permalinks |
| `ACTIVE_SNIPPETS.md` | WPCode reality (DB-backed; how to verify) |
| `KNOWN_ISSUES.md` | Log-backed and code-identified problems |
| `MIGRATION_STATUS.md` | File vs snippet migration checklist |
| `PROJECT_STATE.md` | This file — snapshot of project context |

_Last reviewed against repository filesystem and `wp-content/debug.log` patterns — 2026-05-11._
