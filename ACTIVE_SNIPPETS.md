# Hearthwrite — WPCode / Snippet State

## Important limitation

WPCode (plugin directory: `wp-content/plugins/insert-headers-and-footers`) stores **active/inactive snippet code and settings in the WordPress database**, not in this Git/workspace tree. There is **no** exported snippet manifest in the repo that lists toggles.

Therefore this file cannot honestly enumerate “Snippet #7 ON / OFF” from files alone. Treat **WPCode → Code Snippets** in wp-admin as the source of truth for activation.

---

## Evidence that WPCode is driving (or duplicating) Hearthwrite

1. **Plugin present:** `insert-headers-and-footers` contains WPCode branding in `uninstall.php` and WPCode-specific options/table cleanup.
2. **Cache artifacts:** `wp-content/uploads/wpcode/cache/` exists (library/docs JSON caches).
3. **`debug.log` (2026-05-09):** Reader enqueue diagnostics reference  
   `.../wp-content/plugins/insert-headers-and-footers/js/HearthWriteChapterReader.js`  
   with `file_exists=no` — indicating a **snippet or customization expected the reader script inside the plugin folder**, which is **not** where the canonical theme files live (`kadence-child/JS/...` or parent `kadence/js/...`).

---

## What to record manually (recommended)

For each WPCode PHP snippet that touches Hearthwrite, log:

| Column | Notes |
|--------|------|
| Title | Human name in WPCode |
| Auto-insert location | e.g. “Run Everywhere”, “Frontend only” |
| Active? | Yes / No |
| Overlaps theme file? | Path of canonical theme module |
| Last verified date | |

Keep this table **in Git** (update this markdown when you change WPCode) so Cursor sessions stay aligned.

---

## Systems that *only* exist as theme files today (repository)

These have **no** auto-loader in `kadence-child/functions.php` in the committed tree — if they run, something external (typically WPCode `require` / pasted PHP) loads them:

- `PHP/HearthWriteCoreSystems.php`
- `PHP/HearthWriteStoryHeroShortcode.php`
- `PHP/HearthWriteTracking1.php`
- `PHP/HearthWriteMetricsEngine.php`
- `PHP/HearthWriteRankingBenchmarks.php` (normally required from Core Systems when present)
- `PHP/HearthWriteIconsPack.php`

**Update:** `functions.php` now `require_once`s **IconsPack**, **CoreSystems**, and **HearthWriteStoryHeroShortcode** from the child theme at bootstrap. Deactivate any WPCode snippet that **pastes** duplicate definitions from those files (not a thin `require_once` of the same paths). Remaining modules above are still optional via WPCode until migrated the same way.

---

## Duplicate-definition pattern (snippet vs file hazard)

Several files define the same guarded helper, e.g. `hw_score_to_stored()` inside:

- `HearthWriteCoreSystems.php`
- `HearthWriteMetricsEngine.php`
- `HearthWriteTracking1.php`
- `HearthWriteStoryHeroShortcode.php` (via chapter reader / shared utilities region)

Whichever copy loads **first** wins. If WPCode and theme both define overlapping functions or hooks, **load order** determines behavior — a primary cause of “it works on my machine” debugging pain.

---

## Snippet hygiene checklist

1. **One loader snippet** (or zero, if everything moves to `functions.php`) that `require_once` the theme PHP files in a documented order — not multiple snippets each defining hooks.
2. **No asset paths under `plugins/insert-headers-and-footers/`** unless you intentionally ship files there; prefer `get_stylesheet_directory()` / `get_stylesheet_directory_uri()`.
3. After deactivating a snippet that duplicated theme code, **flush opcode cache** (if any) and retest `story`, `chapter`, explore page, and `/collections/{slug}/`.

---

## CSS / JS “snippet files” inside WPCode

WPCode supports attaching snippet-owned assets. This repo does not include their exports. If used, document URLs/handles here the same way as PHP snippets.
