# HearthWrite ops runbook (platform)

## Pre-launch / before deploy checklist

1. `define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', true);` in `wp-config.php`
2. `php infra/bin/hw-infra.php drift --ci` — no **active** WPCode pasted duplicates; path_case clean
3. `php infra/bin/hw-infra.php report` — overall not **FAIL**
4. `php infra/bin/hw-backup-verify.php --create` then verify; copy off-site (see below)
5. `php infra/bin/hw-infra.php test` — code quality gate not **FAIL** (see below)
6. `php wp-content/themes/kadence-child/tools/hw-test-import-suite.php` — exit 0 when touching import
7. Refresh WPCode table: `php wp-content/themes/kadence-child/tools/hw-wpcode-inventory.php`
8. `php infra/bin/hw-uptime-check.php` — critical paths not 5xx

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

## Snapshot staleness and rebuild locks

Snapshot staleness is a silent failure. Nothing on the request path rebuilds a
snapshot — the homepage and Collections read `hw_home_snapshot_v1` /
`hw_collections_snapshot_v1` and render whatever is there — so a dead cron looks
like a quiet site, not an outage.

`hw-infra.php health` now alarms on it. Thresholds scale off the schedule the
rebuild is actually registered on rather than a fixed hour count:

| Age | Status | Meaning |
|-----|--------|---------|
| under 4 intervals (1h at 15m) | PASS | normal |
| over 4 intervals | WARNING | rebuilds are being missed |
| over 24 intervals (6h at 15m) | **FAIL** | the pipeline is stopped, not late |
| option absent | **FAIL** | never built; rails render empty |

`snapshot_lock_home` / `snapshot_lock_collections` report the build mutex, so a
late snapshot can be told apart from a wedged builder:

| Report | Meaning |
|--------|---------|
| `no rebuild in progress` | idle |
| `rebuild in progress` | a build is running normally |
| `running for … longer than one interval` | investigate; the build may be stuck |
| `left an expired lock` | a build died mid-run. Self-heals via takeover; repeats mean builds are crashing |

The mutex is `hw_build_lock_acquire()` in
[`HearthWriteBuildLock.php`](../wp-content/themes/kadence-child/PHP/HearthWriteBuildLock.php),
an `INSERT IGNORE` against the unique index on `wp_options.option_name`. It
replaced a `get_transient()`/`set_transient()` pair, which was check-then-set
and could not exclude two concurrent builders. Concurrency mattered here
because both builders advance the featured-story rotation index.

A forced admin rebuild no longer bypasses the lock. Previously it did, and its
`finally` then deleted the lock the running build still held. If an admin
rebuild reports `locked`, a build is genuinely in flight — wait and retry.

## Structured logs

`hw_log($level, $channel, $message, $context)` in
[`HearthWriteObservability.php`](../wp-content/themes/kadence-child/PHP/HearthWriteObservability.php)
is the logging channel. Levels are `debug`, `info`, `warning`, `error`,
`critical`; the threshold is `debug` under `WP_DEBUG` and `warning` otherwise,
overridable with the `hw_log_min_level` filter.

Records are JSON lines in `infra/reports/hw-log.jsonl`, rotated at 8 MB with one
generation kept. One request's records share a `request_id`.

```bash
# Errors only, most recent last:
Get-Content infra\reports\hw-log.jsonl | Select-String '"level":"error"'
```

Sinks subscribe to the `hw_log_record` action. To ship elsewhere, remove the
bundled file sink and add your own:

```php
remove_action('hw_log_record', 'hw_log_file_sink');
add_action('hw_log_record', 'my_remote_sink');
```

The log deliberately omits client IP and query strings; it accumulates, and
request-identifying data in it would be a liability. Existing wrappers
(`hw_home_log`, `hw_collections_log`, `hw_integrity_log`,
`hw_tracking_debug_log`) keep their names and gates and route here. New logging
should call `hw_log()` rather than `error_log()`.

### Slow-request sampling

Off by default. Enable per-host, then read the `perf` channel:

```php
define('HW_SLOW_REQUEST_SAMPLE_RATE', 0.05); // 5% of requests
```

Filters: `hw_slow_request_sample_rate`, `hw_slow_request_query_budget`
(default 200), `hw_slow_request_ms_budget` (default 2000). A sampled request
over either budget logs one `warning` on the `perf` channel at shutdown.

Per-query detail requires `define('SAVEQUERIES', true)` in `wp-config.php` —
wpdb has already discarded the queries by the time a theme module loads, so
this cannot be turned on from the theme. Without it the record still carries the
query count and duration, which is usually enough to identify the URL at fault.
Leave `SAVEQUERIES` off in production; it retains every query in memory.

## Private paths

The repo root is the web root, and WordPress only rewrites requests for paths
that do **not** exist on disk. Every developer file is therefore a candidate
URL. Before this was fixed, `infra/backups/` served a browsable listing of
database dumps, `infra/config/urls.local.json` and every `infra/reports/` file
were readable, and `tests/wp-tests-config.php` and `vendor/autoload.php` were
executed on request.

Denials live in `infra/.htaccess`, `tests/.htaccess`, `vendor/.htaccess`, and a
`FilesMatch` block in the root `.htaccess`. The `private_paths` check in
`hw-infra.php health` fetches each one and **FAILS** if any returns 2xx.

These are Apache `.htaccess` files. They do nothing under nginx or with
`AllowOverride None`. On such a host, deny `/infra/`, `/tests/`, and `/vendor/`
in the server config, or place the repo root below the web root — then confirm
with the `private_paths` check.

## Rate limits

Shared helper: `PHP/HearthWriteRateLimit.php` (`hw_rate_limit_allow` / `hw_rate_limit_fail_json`).  
AJAX: every registered `hw_*` action is limited pre-dispatch (`HearthWriteAjaxRegistry.php`).  
REST: `hw/v1` and `hearthwrite/v1` reads are limited in `HearthWriteSecurity.php` (browse 600/min, default 480/min, social 240/min; filter `hw_security_rest_rate_limit`).
Publish gates: `hw_publish_gate_story` / `hw_publish_gate_chapter`.  
Catalog: `docs/ajax-endpoints.md` (Security → Rate-limit coverage) and [`security.md`](security.md).

## Database integrity (read-only)

```bash
C:\xampp\php\php.exe infra\bin\hw-infra.php integrity
```

Repair remains manual: WP admin `admin-post.php?action=hw_repair_integrity` (capability-gated). Never from CI.

## Schema migrations

Tables are no longer installed from 19 `init` hooks. Schema work is gated by
`HW_SCHEMA_VERSION` / the `hw_schema_version` option. See
[`infra/migrations/README.md`](../infra/migrations/README.md).

```bash
C:\xampp\php\php.exe infra\bin\hw-infra.php migrate --dry-run
C:\xampp\php\php.exe infra\bin\hw-infra.php migrate --apply
```

Default is dry-run. `--apply` is required to change the database. Auto-migrate
on a live request is still on by default so a host without a deploy step does
not serve a site whose tables do not exist.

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

Interaction CPT retirement — report, migrate, then flip the write flag. The flag
only moves on a clean two-way verification, so running with `--disable-cpt-writes`
on a dirty install is safe: it reports and leaves the flag alone.

```bash
C:\xampp\php\php.exe infra\bin\hw-interactions-backfill.php
C:\xampp\php\php.exe infra\bin\hw-interactions-backfill.php --migrate --disable-cpt-writes
# rollback, re-enables the CPT write for every type:
C:\xampp\php\php.exe infra\bin\hw-interactions-backfill.php --enable-cpt-writes
```

Ledger and escrow reconciliation — run before any monetization release, and
before turning `hw_paid_chapters_enabled` on. Read-only; writes a report to
`infra/reports/ledger-reconcile.json`.

```bash
C:\xampp\php\php.exe infra\bin\hw-ledger-reconcile.php
```

It fails on a negative balance, an empty or duplicated idempotency key, an
escrow without its ledger hold, a settled escrow missing its counterpart, an
orphan escrow, paid chapters enabled without a grant path, or a webhook endpoint
that accepts an unsigned request. A non-zero `unverifiable_keys` count is a
finding, not a failure: those rows are correct but carry random keys, so a
replay cannot be distinguished from a real event. See
[`monetization-system.md`](monetization-system.md) § Money-path invariants.

### Stripe go-live checklist

1. Run `hw-ledger-reconcile.php` and clear failures.
2. Define in `wp-config.php` (never options): `HW_STRIPE_PUBLISHABLE_KEY`, `HW_STRIPE_SECRET_KEY`, `HW_STRIPE_WEBHOOK_SECRET`. Env vars with the same names are also accepted.
3. Map Price IDs: option `hw_stripe_subscription_price_ids` (`reader_premium`, `author_premium`) and `hw_stripe_ember_price_ids` / `hw_ember_packs`. Ember packs can also checkout via inline `price_data` when Price IDs are empty.
4. Point Stripe webhook to `POST /wp-json/hearthwrite/v1/payments/webhook/stripe` for `checkout.session.completed`, `invoice.paid`, `customer.subscription.updated|deleted`.
5. Smoke `/wallet/` (buy pack → cancel URL) and `/premium/` (subscribe → cancel URL) in test mode.
6. Optional Connect: Wallet → Payouts onboarding; confirm Express account links.
7. Local QA without Stripe: `define('HW_EMBERS_TEST_CHECKOUT', true);` credits packs instantly (no card). Auto-disabled once live Stripe keys are present — remove before production.

Critical smoke paths should include **wallet** once the page exists.

Parity gate:

```bash
C:\xampp\php\php.exe infra\bin\hw-staging-checklist.php
```

## Uptime / 5xx probe

Critical smoke paths (see `infra/config/urls.local.json.example`): home, explore, collections, communities, guidebook, suggestions, studio, premium, originality, Guidebook import + discovery topics. Legacy `/rankings/` redirects to Collections. Legacy `/how-rankings-work/` → `/guidebook/topic/how-discovery-decides/`; `/migrate-from-royal-road/` → `/guidebook/topic/importing-a-story/`.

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

## Code quality gate (pre-merge)

One command runs PHPUnit (unit + integration), PHPStan, PHPCS errors, and the PHPCS ratchet:

```bash
C:\xampp\php\php.exe infra\bin\hw-infra.php test
```

Deliberately **not** part of `all`/`report` — it takes a couple of minutes, while `report` is the fast daily probe. Writes `infra/reports/code-quality.json`.

First run needs the throwaway test database:

```bash
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS hearthwrite_tests DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php composer.phar install
```

Full setup, suite layout, and how to write tests: [`tests/README.md`](../tests/README.md).

Gate meanings:

| Check | Rule |
|-------|------|
| `phpunit_unit` / `phpunit_integration` | must pass; integration WARNs (not FAILs) if the test DB is unreachable |
| `phpstan` | no errors above `phpstan-baseline.neon` |
| `phpcs_errors` | error-severity findings held at **zero** |
| `phpcs_ratchet` | per-sniff warning counts in `infra/baselines/phpcs-ratchet.json` may shrink, never grow |

The warning backlog is real (unescaped output, unsanitized input, interpolated identifiers). Lock in a cleanup with `php infra\bin\hw-phpcs-ratchet.php --update`.

CI: `.github/workflows/infra-static.yml` (PHPCS + ratchet + PHPStan) and `.github/workflows/php-tests.yml` (both PHPUnit suites against a MySQL service; fetches WordPress core, since core is gitignored here).

Clay checks on every pull request into `develop`: `.github/workflows/clay-checks.yml` (`style-lint`, `bundle-budget`, `visual-clay`). Counts may shrink, never grow. They are not branch-protection requirements. Contract: [`ci-clay-checks.md`](ci-clay-checks.md).

## Import suite

```bash
C:\xampp\php\php.exe wp-content\themes\kadence-child\tools\hw-test-import-suite.php
C:\xampp\php\php.exe wp-content\themes\kadence-child\tools\hw-test-import-suite.php --live-smoke
```

Live smoke needs `HW_IMPORT_LIVE_RR_URL` / `HW_IMPORT_LIVE_SH_URL`, or copy `tests/import/live-urls.local.json.example` → `live-urls.local.json`. Studio UI: `cd infra/browser && npm run test:smoke -- --grep @import`.

## WP-CLI (if installed)

```bash
wp hearthwrite report
```

## Parked tooling (do not build yet)

Dead-code product reports, link crawler, asset duplicate auditor, new recommendation engines, full Lighthouse CI, CoreSystems extraction.

## Related

- [`launch-readiness.md`](launch-readiness.md) — shipped feature phases 0–6
- [`release-quality-checklist.md`](release-quality-checklist.md) — ongoing QA program (reader, author, release gate)
- [`closed-beta-promote.md`](closed-beta-promote.md) — promote `develop` → `main` for closed beta


## Scale Ops: Redis Object Cache (`object-cache.php`)

Install the WordPress Redis Object Cache drop-in (`wp-content/object-cache.php`) and configure `wp-config.php` before production traffic:

```php
define('WP_REDIS_HOST', '127.0.0.1');
define('WP_REDIS_PORT', 6379);
define('WP_REDIS_DATABASE', 0);
define('WP_REDIS_PREFIX', 'hw_prod_');
define('WP_REDIS_TIMEOUT', 1);
define('WP_REDIS_READ_TIMEOUT', 1);
define('WP_CACHE_KEY_SALT', 'hearthwrite.com:');
```

Verify and flush after schema or cache-key migrations:
```bash
wp redis status
wp cache flush
```

## Scale Ops: System Cron (`DISABLE_WP_CRON`)

Disable visitor-triggered pseudo-cron in `wp-config.php`:
```php
define('DISABLE_WP_CRON', true);
```

Run due events from a dedicated system cron (`/etc/cron.d/hearthwrite-wp-cron`) every minute:
```cron
* * * * * www-data /usr/local/bin/wp --path=/var/www/hearthwrite cron event run --due-now >/dev/null 2>&1
```

## Marketing Binaries CDN Offload (DigitalOcean Spaces / Cloudflare R2)

The 94 MB affiliate/marketing media pack in `wp-content/themes/kadence-child/assets/marketing/` supports a configurable CDN base URL with automatic local fallback:

1. Upload assets with `infra/bin/upload-marketing-cdn.sh`:
   ```bash
   CDN_BUCKET=hearthwrite-media CDN_ENDPOINT=https://<account>.r2.cloudflarestorage.com ./infra/bin/upload-marketing-cdn.sh --dry-run
   CDN_BUCKET=hearthwrite-media CDN_ENDPOINT=https://<account>.r2.cloudflarestorage.com ./infra/bin/upload-marketing-cdn.sh
   ```
2. Verify public HTTPS delivery of `hearthwrite-broll-master-1080p.mp4`, `hearthwrite-affiliate-kit.zip`, and `hearthwrite-broll-poster.webp`.
3. Configure the CDN base URL in `wp-config.php` (or option `hw_marketing_cdn_base_url`):
   ```php
   define('HW_MARKETING_CDN_BASE_URL', 'https://cdn.hearthwrite.com/marketing/');
   ```
4. When `HW_MARKETING_CDN_BASE_URL` is unset, `hw_marketing_cdn_base_url()` falls back seamlessly to local `assets/marketing/`. Only after CDN delivery is verified should binaries be removed from the repo and `.git` repacked.
