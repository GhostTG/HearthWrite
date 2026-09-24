# HearthWrite Engineering Infrastructure Audit

**Date:** 2026-08-20  
**Branch context:** `infra/backend-platform`  
**Scope:** Inventory of automated quality systems vs gaps. Visual redesign tooling is out of scope.

## Verdict

Strong **docs + ad-hoc CLI diagnostics + product analytics/ranking**. Weak **automated quality gates** (no CI historically, almost no formal tests beyond import). Dual WPCode vs child-theme loading remains the primary architectural risk.

## Existing automated systems

| Area | Status | Paths |
|------|--------|-------|
| Ad-hoc CLI tools | Many (~50) | `wp-content/themes/kadence-child/tools/hw-*.php` |
| Import test suite | Formal | `tools/hw-test-import-suite.php`, `tests/import/` |
| Explore diagnostics | REST + admin | `hw/v1/explore/diagnostic` in CoreSystems |
| Snapshot diagnostics | Transients | Homepage + collections last-build JSON |
| Integrity repair | **Mutating** admin | `hw_run_integrity_repair` — not for CI |
| Ratings WP-CLI | Present | `HearthWriteRatings.php` |
| Platform infra CLI | Added under this program | `infra/` (see `docs/backend-platform.md`) |

## Existing tests

- **Import suite only** (parser / publish gate / endpoint smoke). Exit codes 0/1/2; `--json`.
- No PHPUnit, Jest, Playwright (until Tier 2 of platform hardening).

## Existing CI/CD

- Historically **none** (no `.github/workflows`).
- Platform hardening adds static lint + drift workflow.

## Monitoring

- `WP_DEBUG` → `wp-content/debug.log` with `[HW …]` prefixes.
- Wordfence present at runtime (not first-party).
- No APM / Sentry / uptime product in-repo.

## Documentation systems

| Layer | Files |
|-------|-------|
| Root state | `ARCHITECTURE.md`, `ACTIVE_SNIPPETS.md`, `KNOWN_ISSUES.md`, `MIGRATION_STATUS.md`, `PROJECT_STATE.md` |
| Engineering docs | `docs/*.md` (16+) |
| Agent routing | `AGENTS.md`, `.cursor/rules`, skills, subagents |

## Sources of truth (conflicts)

1. **WPCode DB snippets** vs **`kadence-child/PHP/*.php`** — same symbols can load twice if both active.
2. **`functions.php` fallbacks** load Core/Hero/Tracking when WPCode fails or is absent.
3. **`KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP`** — when `true`, child PHP is canonical for the full module set.
4. Parent theme still holds duplicate chapter-reader assets; **child theme is canonical**.
5. Disk dirs are `CSS/` / `JS/` (uppercase); some PHP historically used `css/` / `js/`.

## Architectural risks

- Dual source of truth → wrong-file debugging.
- Case-sensitive production paths → silent empty CSS/JS.
- Guest→user merge SQL ambiguity (MySQL 8) — **FIXED** (see KNOWN_ISSUES); verify with `hw-merge-smoke.php`.
- Cron `fifteen_minutes` registration order → stale snapshots — **FIXED** (see KNOWN_ISSUES).
- Discussion tables identity merge — **FIXED** (included in `hw_merge_reader_identity` / keyed-store registry).
- `tools/` sprawl without a single entrypoint (addressed by `infra/`).

## Discovery / analytics (already present — do not reinvent)

- `hw_tracking_events`, marks, sessions
- Metrics engine + ranking benchmarks
- Rising / hidden gem / momentum scores
- See `docs/discovery-ranking.md`, `docs/tracking-system.md`

## Unsafe to automate

- Auto-delete orphans or unused assets
- Auto-disable WPCode snippets
- Calling `hw_run_integrity_repair` from CI
- Asset overwrite tools (`hw-clean-rank-medals*`, pillar remappers) without human approval
- Schema `ALTER` without review
- Fighting / reverting visual redesign agent commits

## Recommended infrastructure (this program)

1. Canonical child-theme loader + drift detection  
2. Path-case hygiene  
3. Merge + cron correctness fixes  
4. Lean health / drift / DB integrity CLI  
5. Query-budget + snapshot freshness probes  
6. Thin smoke + visual baselines  
7. Ops: WP-CLI wrappers, backup verify, secret scan  

## Parked (low ROI until Tier 1–2 stable)

Dead-code product reports, link crawler, asset duplicate auditor, new recommendation engines, full Lighthouse matrix, penetration testing, CoreSystems extraction.
