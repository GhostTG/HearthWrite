# HearthWrite infra CLI

Diagnostic-only tooling. Never hooks into front-end requests. Never auto-deletes data or disables WPCode.

## Commands

```bash
php infra/bin/hw-infra.php health
php infra/bin/hw-infra.php drift
php infra/bin/hw-infra.php drift --ci
php infra/bin/hw-infra.php integrity
php infra/bin/hw-infra.php perf
php infra/bin/hw-infra.php report
php infra/bin/hw-infra.php all --json
php infra/bin/hw-uptime-check.php
php infra/bin/hw-backup-verify.php --create
```

## Cron / backups

| Script | Purpose |
|--------|---------|
| `bin/hw-cron-ping.ps1` / `.sh` | Hit `wp-cron.php` on a schedule |
| `bin/hw-cron-register-task.ps1` | Register Windows Task Scheduler ping (every 5m) |
| `bin/hw-backup-offsite.ps1.example` | Copy local dump to an off-machine folder |
| `bin/hw-backup-restore-drill.php` | Import latest dump into throwaway DB, verify, drop |
| `bin/hw-merge-smoke.php` | Guest→login merge smoke (interactions + discussion) |
| `bin/hw-sync-smoke-urls.php` | Fill `sample_story_id` / `sample_chapter_id` in urls.local.json |
| `bin/hw-staging-checklist.php` | Artifact/parity gate for staging→prod |
| `bin/hw-uptime-check.php` | HTTP uptime / 5xx probe |

## Config

Copy `config/urls.local.json.example` to `config/urls.local.json` and set `base_url`, sample IDs.

## Reports

Written to `infra/reports/` (gitignored).

## Docs

See [docs/backend-platform.md](../docs/backend-platform.md) and [docs/ops-runbook.md](../docs/ops-runbook.md).
