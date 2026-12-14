# Hearthwrite — Known Issues

Issues below are grounded in **repository code**, **`wp-content/debug.log`**, and the 2026-12-12 transition audit. Items are not speculative features. Current locks: [`hard/LOCKED.md`](hard/LOCKED.md). Orchestrator brief: [`docs/ORCHESTRATOR_ONBOARDING.md`](docs/ORCHESTRATOR_ONBOARDING.md).

The local machine is CachyOS. Primary clone: `~/dev/HearthWrite`. Worktrees: `~/hw-work/`. Local site: `http://localhost/WordPressWebsite/`.

---

## Current (2026-12-12)

### A. PR #329 landed on `main`

Copilot coding-agent PR #329 was merged into `main` on 2026-12-11 because the GitHub default branch is `main`. Deploy Droplet then failed at homepage smoke (HTTP 403). `develop` does not yet contain that port. Tre must decide live-site health, whether to revert or promote, and whether to change the default branch / add a base-branch guard. Do not touch `main` or Deploy until Tre answers.

### B. Contract-guard approvals still open

`frontend/scripts/check-room-guards.mjs --contracts` fails closed without a Tre waiver. Open PRs #288 and #290 need contract-guard approval. The #329 port onto `develop` reports 15 contract findings (Index-category AJAX/meta and Guidebook metadata migration/test literals). Do not add `room-contract-approved` markers.

### C. Story Manager shortcut hints vs lock

Tre locked "no keyboard-shortcut hints anywhere" (no Ctrl K, no ⌘, no Esc hints). `frontend/src/sections/story-manager/ShortcutsSheet.tsx` still listed Command/Ctrl chords and Escape on `develop` as of 2026-12-12. Desk hotkeys themselves remain in `deskHotkeys.ts`. Whether the shortcuts sheet should stay is a Tre decision; the visible hints contradict the lock.

### D. Reported Story Manager / clay gaps (re-verify on `develop`)

Builder reports, not all independently re-verified: Pieces sidebar "Filter" label twice; map persistence checked with intercepted saves; Home chapter-row dividers vs Manuscript rows; Pieces Codex/Index Lore panel; map-region dashed blocks; duplicate "Label" after upload; chapter reader stays dark in light mode; uppercase micro-labels on Explore CTAs and Jobs balance; dark Story Manager chapter titles / light flash on "Open in editor"; Profile Hours/Full stats/View all/list-follow/Join omitted; `show_location` save writes 0 when absent (guard blocks the fix); collection single page designed from the clay kit without a mockup.

### E. Product decisions waiting on Tre

Profile footer-quote field removed without approval (#311 era). Wisps escrow tray completeness (#286). Reader-onboarding Tags step shows links, not pickable tags (#306). Imported classics date hiding. Collections gaps. Hidden `/contests/` and `/for-authors/` (noindex) until they have content. Guidebook rewrite on the #329 port covered 8 of 80 articles by design.

### F. Stale PRs and issues

Open PRs #179, #170, #113, #108 and issues #210, #211, #212, #241, #243, #245 are candidates to close or rebase. #289 needs a rebase after #290; clay handoff must exist outside git first (`~/hw-design/`).

### G. Instruction freshness

`docs/ops-runbook.md` and `docs/closed-beta-promote.md` still contain Windows/XAMPP command examples. The PC is Linux. Use system `php`, `~/dev/HearthWrite`, and `~/hw-work/`.

---

## Historical / still-valid engineering issues

## 1. Dual source of truth (WPCode vs theme files)

**Symptom:** Fixes in `kadence-child/PHP/*.php` do not change runtime; or logs reference unexpected paths.

**Cause:** WPCode can paste overlapping PHP while child theme also defines the same symbols.

**Mitigation (2026-08-20):** Canonical loader list in `functions.php` (`kchw_hw_canonical_php_modules`); set `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=true`; run `php infra/bin/hw-infra.php drift`; deactivate overlapping WPCode pastes manually. See `docs/backend-platform.md`.

---

## 2. Chapter reader asset path confusion

**Log evidence (`debug.log`, 2026-05-09, captured on the former Windows host):**  
`[HW Reader Enqueue]` reported a WPCode plugin `HearthWriteChapterReader.js` path with `file_exists=no`.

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

_Last updated: 2026-12-12 (CachyOS transition refresh; historical items retained)._
