# HearthWrite ops runbook (platform)

## Pre-launch / before deploy checklist

1. `define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', true);` in `wp-config.php`
2. `php infra/bin/hw-infra.php drift --ci` — no **active** WPCode pasted duplicates; path_case clean
3. `php infra/bin/hw-infra.php report` — overall not **FAIL**
4. `php infra/bin/hw-backup-verify.php --create` then verify; copy off-site (see below)
5. `php wp-content/themes/kadence-child/tools/hw-test-import-suite.php` — exit 0 when touching import
6. Refresh WPCode table: `php wp-content/themes/kadence-child/tools/hw-wpcode-inventory.php`
7. `php infra/bin/hw-uptime-check.php` — critical paths not 5xx

## Daily / before deploy

```bash
C:\xampp\php\php.exe infra\bin\hw-infra.php report
C:\xampp\php\php.exe infra\bin\hw-uptime-check.php
```

Review `infra/reports/central-health.txt`. Investigate **FAIL** before shipping. **WARNING** needs triage but need not block (except `--ci` path_case / active pastes).

## Architecture drift

```bash
C:\xampp\php\php.exe infra\bin\hw-infra.php drift
C:\xampp\php\php.exe infra\bin\hw-infra.php drift --ci
```

`--ci` elevates lowercase `css`/`js` path literals and active WPCode paste overlaps to **FAIL** (deploy gate). Draft pasted duplicates are still **WARNING** only.

If active WPCode pastes duplicate `hw_*` functions: deactivate the snippet in wp-admin (human only). Prefer `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=true`.

## WP-Cron (snapshots + scheduled chapters)

Traffic-driven WP-Cron stalls on quiet XAMPP. Ping every 5–15 minutes:

```powershell
powershell -File infra\bin\hw-cron-ping.ps1
# One-time register (Windows Task Scheduler, every 5 minutes, hidden window):
powershell -ExecutionPolicy Bypass -File infra\bin\hw-cron-register-task.ps1
```

The registered task runs `powershell.exe -WindowStyle Hidden … hw-cron-ping.ps1`. Re-run the register script after pulling updates so an older visible-window action is replaced.
```bash
chmod +x infra/bin/hw-cron-ping.sh
# crontab: */5 * * * * /path/to/repo/infra/bin/hw-cron-ping.sh
```

Optional production posture: `define('DISABLE_WP_CRON', true);` in `wp-config.php` **and** keep the system cron ping. Verify with `php infra/bin/hw-infra.php perf` (`cron_home` / `cron_collections` / `cron_host_mode`).

Local status (2026-08-21): Task `HearthWrite-WP-Cron` registered; `fifteen_minutes` + home/collections snapshot hooks **PASS** via `hw-infra.php perf`.

## Rate limits

Shared helper: `PHP/HearthWriteRateLimit.php` (`hw_rate_limit_allow` / `hw_rate_limit_fail_json`).  
Applied to: follow/favorite toggle, review submit/vote, custom list create, chapter comments/votes/likes/emoji, community writes, chapter save/import, support URL.  
Publish gates: `hw_publish_gate_story` / `hw_publish_gate_chapter`.  
Catalog: `docs/ajax-endpoints.md` (Security → Rate-limit coverage).

## Database integrity (read-only)

```bash
C:\xampp\php\php.exe infra\bin\hw-infra.php integrity
```

Repair remains manual: WP admin `admin-post.php?action=hw_repair_integrity` (capability-gated). Never from CI.

## Backups (local + off-site)

```bash
C:\xampp\php\php.exe infra\bin\hw-backup-verify.php --create
C:\xampp\php\php.exe infra\bin\hw-backup-verify.php
```

Dumps land in `infra/backups/` (gitignored). This is not off-site DR.

Off-site copy (Windows): copy `infra/bin/hw-backup-offsite.ps1.example` → `hw-backup-offsite.ps1`, set `OffsiteDir`, schedule nightly. After first restore to a throwaway DB, note the date here:

- Last local dump verified: **2026-08-21** (`infra/backups/hw-db-*.sql` via `hw-backup-verify.php --create`)
- Last restore drill: **2026-08-21** (`php infra/bin/hw-backup-restore-drill.php` — 78 tables imported into throwaway DB, then dropped)

```bash
C:\xampp\php\php.exe infra\bin\hw-backup-restore-drill.php
# optional: --keep leaves the throwaway DB for inspection
```

Guest→login merge smoke:

```bash
C:\xampp\php\php.exe infra\bin\hw-merge-smoke.php
```

Parity gate:

```bash
C:\xampp\php\php.exe infra\bin\hw-staging-checklist.php
```

## Uptime / 5xx probe

```bash
C:\xampp\php\php.exe infra\bin\hw-uptime-check.php
```

Uses `infra/config/urls.local.json` paths. Exit 1 on connection failure or HTTP ≥ 500. Schedule locally or wire to host monitoring.

## Browser smoke

```bash
cd infra\browser
npm install
npx playwright install chromium
npm run test:smoke
```

CI: `.github/workflows/infra-browser-smoke.yml` (manual + nightly). Set GitHub secret `HW_BASE_URL` to a reachable staging/prod base URL. Set `sample_story_id` / `sample_chapter_id` in `urls.local.json` for deeper smoke.

## Staging parity

Staging should match prod on: PHP 8.2, `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=true`, same child theme commit, WPCode overlapping PHP **draft**. Cutover smoke before flipping prod.

Run `php infra/bin/hw-staging-checklist.php` for artifact presence. Then manually:

1. Same loader flag on staging and prod
2. `php infra/bin/hw-infra.php drift --ci` — no **active** WPCode pastes
3. Guest→login merge smoke: as guest follow/favorite a story + leave a chapter comment, log in, confirm rows merge to `user_{id}`
4. Snapshot freshness: `php infra/bin/hw-infra.php perf`

## Import suite

```bash
C:\xampp\php\php.exe wp-content\themes\kadence-child\tools\hw-test-import-suite.php
```

## WP-CLI (if installed)

```bash
wp hearthwrite report
```

## Parked tooling (do not build yet)

Dead-code product reports, link crawler, asset duplicate auditor, new recommendation engines, full Lighthouse CI, CoreSystems extraction.
