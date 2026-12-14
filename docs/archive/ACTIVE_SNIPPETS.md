# Hearthwrite — WPCode / Snippet State

## Important limitation

WPCode stores **active/inactive snippet code in the WordPress database**, not in this Git tree. Treat **WPCode → Code Snippets** in wp-admin as the activation source of truth. Run `php infra/bin/hw-infra.php drift` (with WP loaded) for an automated overlap inventory.

## Evidence WPCode can still interfere

1. Plugin folder: `wp-content/plugins/insert-headers-and-footers`.
2. Historical `debug.log` paths under the plugin for chapter-reader JS that do not exist on disk.
3. Large “everywhere” PHP snippets can fail silently; child fallbacks in `functions.php` then load theme files.

## Manual inventory table (keep updated)

Generated via `php wp-content/themes/kadence-child/tools/hw-wpcode-inventory.php` — **2026-08-21**.  
Runtime: `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=true` (set in local `wp-config.php`). All overlapping PHP snippets below are **draft** (safe). Do not re-publish pasted duplicates.

| ID | Title | Status | Overlaps theme file? | Last verified |
|----|-------|--------|----------------------|---------------|
| 432 | HearthWrite Core Systems | draft | hw_table_name → CoreSystems | 2026-08-21 |
| 433 | Hearthwrite Story Hero Shortcode 2.0 | draft | hw_story_hero_shortcode → StoryHero | 2026-08-21 |
| 434 | Hearthwrite Story Frontend JS | draft | — (asset; prefer child enqueue) | 2026-08-21 |
| 441 | Hearthwrite Tracking 1 | draft | hw_ajax_track_chapter_open → Tracking1 | 2026-08-21 |
| 443 | Hearthwrite Metrics Engine | draft | hw_calculate_story_metrics → MetricsEngine | 2026-08-21 |
| 444 | HearthWrite Icons Pack | draft | hw_icon → IconsPack | 2026-08-21 |
| 445 | Hearthwrite Story Page CSS v2 | draft | — | 2026-08-21 |
| 568 | HearthWrite Homepage | draft | — | 2026-08-21 |
| 574–589 | Collections / Explore / Reader CSS+JS / Ranking | draft | — prefer child theme files | 2026-08-21 |

**Human action (optional cleanup):** delete or keep draft for history; never set overlapping PHP snippets to publish while child loader is true.

## What `functions.php` loads today

**When `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` is true:**

- `HearthWriteIconsPack.php`
- `HearthWriteCoreSystems.php`
- `HearthWriteRatings.php`
- `HearthWriteChapterDiscussion.php`
- `HearthWriteStoryHeroShortcode.php`
- `HearthWriteTracking1.php`
- `HearthWriteMetricsEngine.php`

**Always from child:**

- `HearthWriteGlobalNav.php`
- `HearthWriteAuthorDashboard.php`

**Fallback when flag is false** (if symbols missing): Core (+ Icons), Hero, Tracking, Discussion.

Deactivate any WPCode snippet that **pastes** duplicate definitions of those modules. Thin `require_once` of the same theme paths is acceptable glue.

## Duplicate-definition hazard

Guarded helpers (e.g. `hw_score_to_stored`) appear in multiple PHP files. Whichever loads first wins. WPCode + theme both defining hooks → load-order bugs.

## Snippet hygiene checklist

1. Prefer zero duplicated HearthWrite PHP in WPCode once child loader is canonical.
2. No asset paths under `plugins/insert-headers-and-footers/` for HearthWrite JS/CSS.
3. After deactivating a snippet: flush opcode cache; smoke story, chapter, explore, collections, login merge.
4. Re-run architecture drift check.

## CSS / JS in WPCode

If WPCode attaches snippet-owned assets, document handles/URLs in the table above. Prefer child `CSS/` and `JS/` enqueue from theme PHP.
