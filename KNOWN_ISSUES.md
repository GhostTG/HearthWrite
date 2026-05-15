# Hearthwrite — Known Issues

Issues below are grounded in **repository code** and/or **`wp-content/debug.log`** on this project. Items are not speculative features.

---

## 1. Dual source of truth (WPCode vs theme files)

**Symptom:** Fixes in `kadence-child/PHP/*.php` do not change runtime; or logs reference unexpected paths.

**Cause:** Hearthwrite PHP is not bootstrapped from committed `functions.php`; WPCode snippets can load **different** copies or partial copies.

**Mitigation:** Single loader in theme; deactivate overlapping snippets; document in `ACTIVE_SNIPPETS.md`.

---

## 2. Chapter reader asset path confusion

**Log evidence (`debug.log`, 2026-05-09):**  
`[HW Reader Enqueue]` reported `js_path=...\plugins\insert-headers-and-footers\js\HearthWriteChapterReader.js` with `file_exists=no`, while still registering that URL.

**Theme intent:** `hw_chapter_reader_resolve_js_asset()` resolves under **child** `js/HearthWriteChapterReader.js` (then parent `js/...`). See `HearthWriteStoryHeroShortcode.php`.

**Impact:** Browsers may request a **404** script while the rest of the page renders; progressive reader features silently fail.

---

## 3. Filesystem path case: `CSS/` / `JS/` vs `css/` / `js/`

On disk under `kadence-child`, directories are **`CSS`** and **`JS`** (uppercase).

`HearthWriteCoreSystems.php` builds paths like:

- `dirname(__DIR__) . '/css/HearthWriteCollections.css'`
- `... '/js/HearthWriteExplore.js'`

**Windows (typical XAMPP):** case-insensitive — `file_exists` often succeeds.  
**Linux production:** case-sensitive — **inline asset reads can fail**, empty CSS/JS injected, silent UI breakage.

Same pattern affects `hw_chapter_reader_resolve_theme_asset_path('css/HearthWriteChapterReader.css')`.

---

## 4. Guest → user merge SQL (ambiguous columns)

**Log evidence (`debug.log`, 2026-05-09):** MySQL errors on `hw_merge_reader_identity` upserts into `wp_hw_tracking_state` and `wp_hw_tracking_sessions`:

- `Column 'active_seconds' in field list is ambiguous`
- `Column 'last_activity_at' in field list is ambiguous`

**Code location:** `hw_merge_reader_identity()` in `HearthWriteCoreSystems.php` — `ON DUPLICATE KEY UPDATE` clauses reference columns like `active_seconds` without table qualifier; MySQL 8+ can reject as ambiguous vs `VALUES(active_seconds)`.

**Impact:** Incomplete merge of anonymous tracking into logged-in user rows.

---

## 5. Cron: `fifteen_minutes` schedule ordering

**Log evidence (`debug.log`, 2026-05-01):**  
`Cron reschedule event error for hook: hw_home_rebuild_snapshot_event ... invalid_schedule ... "schedule":"fifteen_minutes"`

**Code:** `hw_home_schedule_snapshot_rebuild()` schedules on `init` **before** `hw_home_add_cron_intervals` registers the custom schedule via `cron_schedules` filter (same `init` priority default).

**Impact:** Intermittent failure to register recurring snapshot rebuild until hook order changes or schedule already exists from a prior correct registration.

---

## 6. Duplicate `hw_score_to_stored` definitions

Multiple PHP modules define the same function behind `function_exists`. If implementations ever diverge, ranking/clamping becomes **non-deterministic** based on include order.

---

## 7. Parent theme duplicate chapter reader files

`kadence/js/HearthWriteChapterReader.js` and `kadence/css/HearthWriteChapterReader.css` exist **in addition** to child copies. Risk: editing one copy while runtime serves the other.

---

## 8. Historical / transient errors observed in logs

- **PHP parse errors** on `HearthWriteIconsPack.php` (2026-05-09) — repeated “Unmatched `}`” lines. Current file in workspace ends cleanly; treat as **editor drift / deploy mismatch** if it recurs; confirm with syntax check on deploy host.
- **PHP Deprecated:** `htmlspecialchars(): Passing null` from core `formatting.php` (2026-04-30) — likely upstream data returning null into escaping; trace with stack if recurring.
- **Fatal:** max execution time 120s (2026-05-02) — generic; correlate with snapshot/cron or heavy admin screen.

---

## 9. `debug.log` retention

`wp-content/debug.log` is a **runtime** artifact; rotate or scrub PII before sharing. It is nonetheless valuable for proving which code path executed (e.g. reader enqueue path).
