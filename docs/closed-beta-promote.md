# Closed beta promote (`develop` → `main`)

How a change on local `develop` becomes what closed-beta testers see. Health checks, backups, migrations, and smoke stay in [`ops-runbook.md`](ops-runbook.md). This page is only the branch path and the env rules around it.

## Branches

| Branch | Role |
|--------|------|
| `main` | What the hoster deploys. Closed-beta testers see this after a promote. |
| `develop` | Local XAMPP feature work at `C:\xampp\htdocs\WordPressWebsite`. Never live until promoted. |

Freeze point: `a2f8e3601e7b244bad481039ed7b81ec5ae280c0` (`a2f8e36`, "Snapshot: commit accumulated working-tree changes") on the former working branch `pre-market-launch-snapshot`.

After `main` and `develop` exist, treat `pre-market-launch-snapshot` as legacy. Do not use it for new work.

## Promote

1. Land feature work on `develop`. Pull requests are preferred.
2. Gate on the [pre-launch / before deploy checklist](ops-runbook.md#pre-launch-before-deploy-checklist): `php infra/bin/hw-infra.php drift --ci`, `report`, backup, and `test` as appropriate for the change.
3. Open a pull request from `develop` into `main`. Merge when the gate is clean and the diff is the one you mean to ship.
4. Merging into `main` runs [Deploy droplet](../.github/workflows/deploy-droplet.yml): fast-forward `/var/www/hearthwrite` to that commit (with an idempotent `safe.directory` entry for that path), rsync the CI-built Vite bundle into `wp-content/themes/kadence-child/app/` (gitignored, so a git pull does not update island CSS/JS), then make WordPress writable by `www-data` for dashboard updates. That covers core too: `wp-admin`, `wp-includes`, and all of `wp-content` (`www-data:www-data`, directories `755`, files `644`), plus root core files (`index.php`, `xmlrpc.php`, `license.txt`, `readme.html`, `wp-*.php`) except `wp-config.php`. The repo directory stays `root:www-data` mode `2775` so root can still fast-forward. `.git`, `wp-config.php`, `infra/`, `frontend/`, `docs/`, `tools/`, and `vendor/` are left untouched. Re-run from Actions → HearthWrite Deploy Droplet → Run workflow (branch `main`). Check **Permissions only** to re-apply that ownership without a Vite rebuild, git fast-forward, or rsync.
5. On the hoster database, review a dry run, then apply:

   ```bash
   php infra/bin/hw-infra.php migrate --dry-run
   php infra/bin/hw-infra.php migrate --apply
   ```

   Schema rules: [Schema migrations](ops-runbook.md#schema-migrations) and [`infra/migrations/README.md`](../infra/migrations/README.md). `--apply` is what changes the database.
6. Smoke the deployed tip with the checks already in the ops runbook: [`hw-uptime-check.php`](ops-runbook.md#uptime-5xx-probe), [`hw-staging-checklist.php`](ops-runbook.md#staging-parity), and [browser smoke](ops-runbook.md#browser-smoke).
7. Keep each environment’s `wp-config.php` on that environment. See [Environments](#environments) below.

Local daily commands use `C:\xampp\php\php.exe` (see [Daily / before deploy](ops-runbook.md#daily-before-deploy)). On the hoster, `php` on `PATH` is enough.

## Environments

`wp-config.php` is gitignored. Each machine keeps its own copy. Names of constants are documented in `wp-config-sample.php` and [`security.md`](security.md).

- Never copy hoster secrets into the local XAMPP config, or local secrets into the hoster config.
- Do not casually overwrite the beta database with a local dump. A local dump is a local backup (`infra/backups/`, see [Backups](ops-runbook.md#backups-local-off-site)), not a promote artifact.
- Schema on the hoster moves forward with `migrate --dry-run` then `migrate --apply` against that database.

## Related

- [`ops-runbook.md`](ops-runbook.md) — drift, report, backup, migrate, uptime, staging, browser smoke
- [`security.md`](security.md) — where secrets live
- [`PROJECT_STATE.md`](../PROJECT_STATE.md) — branch model and freeze SHA
