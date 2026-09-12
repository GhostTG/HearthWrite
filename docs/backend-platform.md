# HearthWrite Backend Platform

Living contract for runtime loading, scale patterns, and engineering checks.  
Related: [engineering-infrastructure-audit.md](engineering-infrastructure-audit.md), root `PROJECT_STATE.md`, `MIGRATION_STATUS.md`.

## Platform contract

1. **One loader** — Prefer child-theme PHP as canonical. Set in `wp-config.php`:
   ```php
   define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', true);
   ```
   Then deactivate WPCode snippets that **paste** duplicate HearthWrite PHP (thin `require_once` of theme paths is OK).
2. **Tables for facts, meta for rollups, snapshots for lists** — Do not add uncached full-catalog `WP_Query` on hot front-end paths.
3. **Reader identity** — `hw_merge_reader_identity()` must cover all `hw_*` reader-keyed tables (including chapter discussion).
4. **Assets** — Disk paths must match PHP strings (case-sensitive on Linux). Child theme owns chapter-reader CSS/JS.
5. **Ops off-request** — Health/drift/integrity/perf probes run via CLI/CI only; never block page render.

## Canonical PHP load order

When `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` is true (`functions.php`):

1. `HearthWriteIconsPack.php` (`hw_icon`)
2. `HearthWriteCoreSystems.php` (`hw_table_name`, AJAX, snapshots, explore)
3. `HearthWriteRatings.php`
4. `HearthWriteChapterDiscussion.php`
5. `HearthWriteStoryHeroShortcode.php`
6. `HearthWriteTracking1.php`
7. `HearthWriteMetricsEngine.php`

Always loaded from child (independent of the flag):

- `HearthWriteGlobalNav.php`
- `HearthWriteAuthorDashboard.php` (+ its includes)

Fallback bootstraps (when flag is false) still load Core/Hero/Tracking/Discussion if WPCode did not define them.

## Cutover checklist (WPCode → child)

1. Staging: set `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` true.
2. Smoke: homepage, explore, story, chapter, collections, studio, login merge.
3. Run `php infra/bin/hw-infra.php drift` — resolve reported overlaps.
4. Deactivate overlapping WPCode PHP in wp-admin (do not auto-disable).
5. Flush opcode cache if used; retest.
6. Leave the flag **true** as steady state.

## How to run checks

From repo root (XAMPP PHP on PATH):

```bash
php infra/bin/hw-infra.php health
php infra/bin/hw-infra.php drift
php infra/bin/hw-infra.php drift --ci
php infra/bin/hw-infra.php integrity
php infra/bin/hw-infra.php perf
php infra/bin/hw-infra.php report
php infra/bin/hw-uptime-check.php
```

`--ci` fails the process on path_case warnings and active WPCode paste overlaps (GitHub Actions + pre-deploy).

Config: copy `infra/config/urls.local.json.example` → `infra/config/urls.local.json` (gitignored).

Import suite (existing):

```bash
php wp-content/themes/kadence-child/tools/hw-test-import-suite.php
```

Browser smoke / visual (Tier 2):

```bash
cd infra/browser && npm install && npx playwright test
```

## Status meanings

| Level | Meaning | CI |
|-------|---------|-----|
| **pass** | OK | green |
| **warning** | Review soon; site may still work | non-blocking unless configured |
| **fail** | Fundamentally broken or dangerous drift | blocking for lint/drift |

## Reports

Artifacts write to `infra/reports/` (gitignored). Humans decide mutations; automation does not delete data, disable WPCode, or ALTER schema.

Performance rules

- Homepage / collections lists: **snapshot-backed**.
- Interactions at scale: **`hw_*` tables** with uniqueness keys.
- Discovery scores: **materialized meta**, not full-table rank on each request.
- Query-budget probes (`hw-infra.php perf`) warn on regressions vs `infra/baselines/query-budgets.json`.

## Ops extras

| Tool | Command |
|------|---------|
| Central report | `php infra/bin/hw-infra.php report` |
| Drift deploy gate | `php infra/bin/hw-infra.php drift --ci` |
| Backup verify | `php infra/bin/hw-backup-verify.php` / `--create` |
| Restore drill | `php infra/bin/hw-backup-restore-drill.php` |
| Merge smoke | `php infra/bin/hw-merge-smoke.php` |
| Off-site backup example | `infra/bin/hw-backup-offsite.ps1.example` |
| WP-Cron ping | `infra/bin/hw-cron-ping.ps1` / `hw-cron-ping.sh` / `hw-cron-register-task.ps1` |
| Uptime probe | `php infra/bin/hw-uptime-check.php` |
| Staging checklist | `php infra/bin/hw-staging-checklist.php` |
| Browser smoke | `cd infra/browser && npm run test:smoke` |
| WP-CLI | `wp hearthwrite report` |
| Event catalog | `docs/discovery-event-catalog.md` |
| Ops runbook | `docs/ops-runbook.md` |

## Agent boundary

- **Design agent:** CSS, tokens, artwork, presentation.
- **Platform / this branch:** loaders, data integrity, infra CLI, CI, smoke/visual detection.
- Design breakage → report via smoke/visual; do not revert design commits from this stream.
