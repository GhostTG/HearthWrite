# HearthWrite Backend Platform

Living contract for runtime loading, scale patterns, and engineering checks.  
Related: [engineering-infrastructure-audit.md](engineering-infrastructure-audit.md), root `PROJECT_STATE.md`, `MIGRATION_STATUS.md`.

## Platform contract

1. **One loader** — Prefer child-theme PHP as canonical. Set in `wp-config.php`:
   ```php
   define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', true);
   ```
   Then deactivate WPCode snippets that **paste** duplicate HearthWrite PHP (thin `require_once` of theme paths is OK). Pre-migration snippet snapshots live in [`archive/wpcode-snapshots/`](../archive/wpcode-snapshots/README.md), never under the theme's `PHP/`.
2. **Tables for facts, meta for rollups, snapshots for lists** — Do not add uncached full-catalog `WP_Query` on hot front-end paths.
3. **Reader identity** — every `hw_*` table with a `reader_key` column is declared in `hw_reader_keyed_stores()`; `hw_merge_reader_identity()` walks that registry rather than naming tables inline. See [interaction-system.md](interaction-system.md#reader-keyed-store-registry).
4. **Assets** — Disk paths must match PHP strings (case-sensitive on Linux). Child theme owns chapter-reader CSS/JS.
5. **Ops off-request** — Health/drift/integrity/perf probes run via CLI/CI only; never block page render.
6. **No buildup** — CI `buildup-guardrails` ratchets line caps (800 default), asset size (500 KB), version-suffix paths, hex literals, and unused exports. See [CLEANUP-PLAN.md](architecture/CLEANUP-PLAN.md) Phase 0 and `infra/scripts/buildup/`.

## Canonical PHP load order

When `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` is true (`functions.php`):

1. `HearthWriteIconsPack.php` (`hw_icon`)
2. `HearthWriteCoreSystems.php` (thin loader → Foundation + discovery modules; guard `hw_table_name` in Foundation). It loads `HearthWriteObservability.php` first so `hw_log()` exists for every module below it, then `HearthWriteBuildLock.php` ahead of the snapshot builders that take its mutex. `HearthWriteSecurity.php` loads after RateLimit so REST/AJAX share the same bucket helper.
3. `HearthWriteRatings.php`
4. `HearthWriteChapterDiscussion.php`
5. `HearthWriteStoryHeroShortcode.php`
6. `HearthWriteTracking1.php`
7. `HearthWriteMetricsEngine.php`

Always loaded from child (independent of the flag):

- `HearthWriteGlobalNav.php`
- `HearthWriteAccountSafety.php` (email verify, content prefs, account status/privacy/orphan display)
- `HearthWriteProfileHelpers.php` (profile URLs, avatars, nav titles)
- `HearthWriteAuth.php` — branded `/login/` + `/register/`, `login_url` / `register_url` / `lostpassword_url` filters, guest `wp-login.php` redirect, post-register auto-login. CSS still enqueues only on the auth pages and on `?hw_welcome=1`. Page bootstrap runs only when the request path is `/login/` or `/register/`.

Lazy-loaded from child (not parsed on every front request):

- `HearthWriteAuthorDashboard.php` (+ its includes) — `/studio/`, `hw_ad_` / `hw_cs_` / `hw_import_` AJAX, `hearthwrite/v1/analytics`
- `HearthWriteSettings.php` — `/settings/`, `hw_settings_*` AJAX, pending-delete cron
- `HearthWriteProfile.php` + Banner + Hearth — `/profile/`, `hw_profile_*` / `hw_save_reader_genres` AJAX
- `HearthWriteArenaRender.php` / `HearthWriteArenaAjax.php` / `HearthWriteArenaAdmin.php` — Weekly Prompt hub (`/writing-arena/`), `hw_arena_*` AJAX, wp-admin (Data + Progress stay always-loaded with `HearthWriteArena.php`)
- `HearthWriteGuidebookSeed.php` — admin seed bootstrap (`hw_guidebook_load_seed()`) and `tools/hw-gb-seed-refresh.php`
- `HearthWriteGuidebookRender.php` — `/guidebook/` hub HTML, search, enqueue (`hw_guidebook_load_render()`). CPT + URLs stay in `HearthWriteGuidebook.php`
- `HearthWriteQuestBoardRender.php` — `/job-board/` and `hw_calling_claim` (quarantine + settle hooks stay in `HearthWriteQuestBoard.php`; CallingStore stays always-loaded)
- Rankings scoring helpers stay in `HearthWriteRankings.php` (the retired podium board was removed).
- `HearthWriteProgressionRender.php` — `/profile/` and `/studio/` (icons stay in `HearthWriteProgressionIcons.php`)
- `HearthWriteHomepageRender.php` — PHP homepage carousel HTML; loaded only when homepage React is off (`hw_homepage_load_php_render()`). Payload + React island stay in `HearthWriteHomepage.php`
- `HearthWriteExploreRender.php` — PHP Explore filter chrome; loaded only when Explore React is off (`hw_explore_load_php_render()`). REST stays in `HearthWriteExplore.php`
- `HearthWriteCollectionsRender.php` — PHP Collections hub carousels; loaded only when Collections React is off (`hw_collections_load_php_render()`). Snapshot helpers + archive stay in `HearthWriteCollections.php`
- `HearthWriteLibraryRender.php` — PHP library hero/shelf HTML; loaded only when Library React is off (`hw_library_load_php_render()`). Continue/shelf data + REST stay in `HearthWriteLibrary.php`
- `HearthWriteCommunityRender.php` — PHP board HTML (story Community tab, `?hw_space=` rooms, Suggestions); loaded via `hw_community_load_php_render()`. Tables, reputation, AJAX, and URLs stay in `HearthWriteCommunity.php`. React `/communities/` hub does not parse this file.
- `HearthWriteMessagesRender.php` — PHP messages inbox HTML; loaded only when Messages React is off (`hw_messages_load_php_render()`). Tables, `hw_dm_*` helpers, and AJAX stay in `HearthWriteMessages.php`
- `HearthWriteNotificationsRender.php` — PHP inbox HTML, prefs form, and activity cards; loaded on PHP `/notifications/` fallback, `/profile/`, and `/settings/` (`hw_notifications_load_php_render()`). Insert/fanout/prefs storage and AJAX stay in `HearthWriteNotifications.php`
- `HearthWriteStoryHeroRender.php` — story hero + chapter layout HTML; loaded on `/story/`, `/chapter/`, and `hearthwrite/v1/chapter-reader` (`hw_story_hero_load_php_render()`). Word-count catalog, REST registration, and reader enqueue stay in `HearthWriteStoryHeroShortcode.php`
- `HearthWriteSocialCore.php` + `HearthWriteSocialPosts.php` + `HearthWriteSocialApi.php` — first-class communities/posts/feed REST and `hw_social_*` writes; loaded on `/communities/`, `/social/`, `hw/v1/social/*` (`kchw_hw_load_social_v2()`). Flags/shells stay in `HearthWriteSocialReact.php`; member follow stays in `HearthWriteSocialGraph.php`

Fallback bootstraps (when flag is false) still load Core/Hero/Tracking/Discussion if WPCode did not define them.

## Cutover checklist (WPCode → child)

1. Staging: set `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` true.
2. Smoke: homepage, explore, story, chapter, collections, studio, login merge.
3. Run `php infra/bin/hw-infra.php drift` — resolve reported overlaps.
4. Deactivate overlapping WPCode PHP in wp-admin (do not auto-disable).
5. Flush opcode cache if used; retest.
6. Leave the flag **true** as steady state.

Status: complete. The flag is true, `drift` reports zero active pasted duplicates, and the last `*.wpcode-snippet.php` file has been moved out of the theme. `drift` FAILs if one reappears under `PHP/`.

## How to run checks

From repo root (XAMPP PHP on PATH):

```bash
php infra/bin/hw-infra.php health
php infra/bin/hw-infra.php drift
php infra/bin/hw-infra.php drift --ci
php infra/bin/hw-infra.php integrity
php infra/bin/hw-infra.php perf
php infra/bin/hw-infra.php migrate --dry-run
php infra/bin/hw-infra.php migrate --apply
php infra/bin/hw-infra.php report
php infra/bin/hw-uptime-check.php
```

`--ci` fails the process on path_case warnings and active WPCode paste overlaps (GitHub Actions + pre-deploy).

`drift` also enforces the registries that replaced per-call-site convention. Each of these is a FAIL, not a warning:

| Rule | Fails when |
|------|-----------|
| `ajax_registry_coverage` | A `wp_ajax_*` action is missing from `hw_ajax_action_registry()`, a handler stops verifying a nonce, or the declared auth disagrees with the `nopriv` registration |
| `discovery_ingest_coverage` | A writer in `hw_discovery_ingest_writers()` no longer consults the quarantine gate |
| `reader_store_coverage` | A table with a `reader_key` column is missing from `hw_reader_keyed_stores()`, so its rows would be stranded on the guest key after login |
| `wpcode_snapshots` | A `*.wpcode-snippet.php` file reappears under the theme's `PHP/` |
| `module_size` | A module under `PHP/` passes 2,500 lines (WARN at 2,000). Split it with [`hw-split-module.php`](../infra/bin/hw-split-module.php), locating seams with [`hw-module-map.php`](../infra/bin/hw-module-map.php); see [`module-split-plan-phase2.md`](module-split-plan-phase2.md) |
| `interaction_cpt_retired` | A new `'post_type' => 'story_interaction'` query appears outside the reasoned allowlist. The CPT is no longer written for retired types, so such a query returns historical rows only — correct-looking in dev, undercounting in production. WARNs when an allowlist entry stops matching, since a stale entry pre-authorizes the next regression |
| `schema_installer_coverage` | A function that calls `dbDelta` is missing from `hw_schema_installers()`, or a registered installer is still hooked directly on `init` |
| `schema_manifest` | `HW_SCHEMA_VERSION` has no matching `infra/migrations/NNNN-*.php` file |

Config: copy `infra/config/urls.local.json.example` → `infra/config/urls.local.json` (gitignored).

Code quality gate (PHPUnit + PHPStan + PHPCS) — pre-merge, not part of `all`:

```bash
php composer.phar install
php infra/bin/hw-infra.php test
```

Setup and suite layout: [`tests/README.md`](../tests/README.md).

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

Artifacts write to `infra/reports/` (gitignored, and denied over HTTP by
`infra/.htaccess` — the reports enumerate table names, story IDs, and absolute
server paths). Humans decide mutations; automation does not delete data, disable
WPCode, or ALTER schema.

The structured log shares that directory: `infra/reports/hw-log.jsonl`, written
by `hw_log()`. See [`ops-runbook.md`](ops-runbook.md) § Structured logs.

Performance rules

- Homepage / collections lists: **snapshot-backed**. Never rebuilt on the
  request path; rebuilds are cron-only and hold an atomic mutex
  (`hw_build_lock_acquire()`).
- Interactions at scale: **`hw_*` tables** with uniqueness keys.
- Discovery scores: **materialized meta**, not full-table rank on each request.
- Query-budget probes (`hw-infra.php perf`) warn on regressions vs `infra/baselines/query-budgets.json`.
- Snapshot staleness is a **health FAIL** past 24 rebuild intervals; a stale
  snapshot renders empty rails rather than erroring, so nothing else notices.
- Slow-request sampling is available behind `HW_SLOW_REQUEST_SAMPLE_RATE`
  (default off).

### Concurrency primitives

Two atomic patterns are in use, both letting a UNIQUE index arbitrate rather
than a read followed by a write:

| Need | Primitive |
|------|-----------|
| One builder at a time | `hw_build_lock_acquire()` — `INSERT IGNORE` on `wp_options.option_name` |
| One handler per webhook event | `hw_payment_event_claim()` — `INSERT` on `uniq_provider_event` |
| No double-spend | `hw_ledger_debit()` — insert guarded by `WHERE balance >= amount` |

Prefer these over `get_transient()`-then-`set_transient()`, which is
check-then-set and does not exclude a concurrent caller.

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
