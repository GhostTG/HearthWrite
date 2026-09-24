# Hearthwrite — Known Issues

Issues below are grounded in **repository code** and/or **`wp-content/debug.log`** on this project. Items are not speculative features.

---

## 1. Dual source of truth (WPCode vs theme files)

**Symptom:** Fixes in `kadence-child/PHP/*.php` do not change runtime; or logs reference unexpected paths.

**Cause:** WPCode can paste overlapping PHP while child theme also defines the same symbols.

**Mitigation (2026-08-20):** Canonical loader list in `functions.php` (`kchw_hw_canonical_php_modules`); set `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=true`; run `php infra/bin/hw-infra.php drift`; deactivate overlapping WPCode pastes manually. See `docs/backend-platform.md`.

---

## 2. Chapter reader asset path confusion

**Log evidence (`debug.log`, 2026-05-09):**  
`[HW Reader Enqueue]` reported `js_path=...\plugins\insert-headers-and-footers\js\HearthWriteChapterReader.js` with `file_exists=no`.

**Mitigation:** Child theme is canonical. `hw_chapter_reader_resolve_js_asset()` tries `JS/` then `js/`. Do not point assets at the WPCode plugin folder.

---

## 3. Filesystem path case: `CSS/` / `JS/` vs `css/` / `js/`

On disk under `kadence-child`, directories are **`CSS`** and **`JS`** (uppercase).

**Mitigation (2026-08-20):** CoreSystems enqueue paths and chapter-reader resolvers prefer uppercase. Drift check flags remaining lowercase `DIRECTORY_SEPARATOR . 'css'` literals. Linux hosts should use uppercase paths only.

---

## 4. Guest → user merge SQL — FIXED in theme (re-verified 2026-08-21)

**Was:** MySQL 8 ambiguous columns in `hw_merge_reader_identity()` upserts; same-table `INSERT…SELECT` could insert 0 rows then `DELETE` guest data (data loss on login merge).

**Fix:** Qualify `ON DUPLICATE KEY UPDATE` columns with table name; wrap same-table selects in derived `_hw_merge_src`. Discussion tables included.

**Verify:** `php infra/bin/hw-merge-smoke.php` (PASS required before deploy).

---

## 5. Cron: `fifteen_minutes` schedule ordering — FIXED in theme

**Was:** Snapshot schedule on `init` before custom interval registered.

**Fix (2026-08-20):** `cron_schedules` filter priority 1; snapshot schedule on `init` priority 20. Confirm with `php infra/bin/hw-infra.php perf` (`cron_fifteen_minutes`, `cron_home`).

---

## 6. Duplicate `hw_score_to_stored` definitions — RESOLVED

**Resolved:** Sole definition lives in `HearthWriteHelpers.php` (guarded by `function_exists`). Other modules call it only. Re-open only if drift reports a second definition.

---

## 7. Parent theme duplicate chapter reader files

`kadence/js|css/HearthWriteChapterReader.*` may exist beside child copies. **Child is canonical** — do not edit parent copies.

---

## 8. Historical / transient errors observed in logs

- **PHP parse errors** on IconsPack (2026-05-09) — confirm with `php -l` on deploy host.
- **PHP Deprecated:** `htmlspecialchars(): Passing null` — guestbook name/body now cast to string before `esc_html`; remaining risk is third-party/Kadence.
- **Fatal:** max execution time — correlate with snapshot/cron.

---

## 9. `debug.log` retention

`wp-content/debug.log` is a **runtime** artifact; rotate or scrub PII before sharing.

_Last updated: 2026-09-13 (cosmetics refund + SEO/perf pass)._
