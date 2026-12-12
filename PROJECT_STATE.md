# Hearthwrite — Project State

**Environment:** WordPress on Tre's CachyOS PC. Local site `http://localhost/WordPressWebsite/` (Apache 2.4, PHP 8.5, MariaDB). Primary clone: `~/dev/HearthWrite`. Feature work: `~/hw-work/` git worktrees off `origin/develop`.  
**Theme stack:** Parent **Kadence** + **Kadence Child** (`wp-content/themes/kadence-child`) + Vite/React islands in `frontend/`. Build output goes to gitignored `wp-content/themes/kadence-child/app/`. After pulling `develop`, run `cd frontend && npm run build`.  
**CMS plugins present in tree:** **Pods**, **WPCode** (`insert-headers-and-footers`), Kadence ecosystem, Wordfence, etc.

Locks: [`hard/LOCKED.md`](hard/LOCKED.md). Orchestrator brief: [`docs/ORCHESTRATOR_ONBOARDING.md`](docs/ORCHESTRATOR_ONBOARDING.md).

## Closed beta branches

| Branch | Role |
|--------|------|
| `main` | What the hoster deploys. Closed-beta testers see this after a promote. Never the PR base. |
| `develop` | Integration trunk. All PRs target `develop`. Local work happens in `~/hw-work/` worktrees. Never live until promoted to `main`. |

GitHub default branch is `main`. Copilot coding-agent PRs often target `main`; always retarget to `develop` before review. A push to `main` runs HearthWrite Deploy Droplet.

Freeze point: `a2f8e3601e7b244bad481039ed7b81ec5ae280c0` (`a2f8e36`, "Snapshot: commit accumulated working-tree changes") on the former working branch `pre-market-launch-snapshot`. Treat `pre-market-launch-snapshot` as legacy. Do not use it for new work.

Promote path: [`docs/closed-beta-promote.md`](docs/closed-beta-promote.md). Never touch Deploy or the live droplet without Tre's explicit go-ahead.

_Last reviewed: 2026-12-12._

## Current product (Dec 2026)

- **Clay** is the active site theme (locked 2026-12-01/02, built Dec 2–8). Docs: `docs/design/clay-handoff/`. Tokens: `frontend/src/tokens/`. Official sitewide themes: Dark and Light. Ember and Sepia are reader-only, except Story Manager desk/editor (all four).
- **Story Manager overhaul** is locked (2026-12-08; mockups 01–25). Develop includes the desk kit and three-pane desk through PR #328 (`701c00c6`).
- **PR #329** ("Complete Story Manager, Index, and Guidebook repairs") was merged into `main` on 2026-12-11. Deploy Droplet failed at homepage smoke (HTTP 403). Porting #329 onto `develop` is a separate Tre-gated contract-guard review. Do not add `room-contract-approved` waivers.
- Open PRs that still need Tre: #288 (PHP hub fallbacks), #289 (move `docs/design` out of the repo), #290 (retire room flag).
- Bare vs Demo: invitees see bare. Demo is admin-only (`hw_demo_state`).

## Hearthwrite code location

All first-party Hearthwrite PHP/JS/CSS lives under the child theme:

- `wp-content/themes/kadence-child/PHP/` — backend, shortcodes, REST, AJAX, snapshots
- `wp-content/themes/kadence-child/JS/` — browser scripts
- `wp-content/themes/kadence-child/CSS/` — stylesheets (uppercase directory names on disk)
- `frontend/` — Vite/React islands, shared kit `frontend/src/shared/h3/`, Story Manager `frontend/src/sections/story-manager/`

**Canonical chapter-reader assets:** child `JS/HearthWriteChapterReader.js` and `CSS/HearthWriteChapterReader.css`. Parent Kadence may still contain copies — do not edit those as source of truth.

## Child theme bootstrap (critical) — current reality

[`kadence-child/functions.php`](wp-content/themes/kadence-child/functions.php) is the loader control plane:

| Mode | Behavior |
|------|----------|
| `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` **true** | Loads Icons → Core → Ratings → Discussion → Hero → Tracking → Metrics from `PHP/` |
| Flag **false** (default if undefined) | Assumes WPCode may own overlapping PHP; **fallback** bootstraps still `require_once` Core/Hero/Tracking/Discussion when those functions are missing |
| Always | Global Nav + Author Dashboard from child theme |

Steady-state goal: flag **true**, zero pasted duplicate WPCode PHP. See [`docs/backend-platform.md`](docs/backend-platform.md).

**Local status:** flag is **true** in `wp-config.php`; overlapping Core/Hero/Tracking/Metrics/Icons WPCode snippets are **draft**. Ops: `infra/bin/hw-infra.php` (`--ci`), cron ping, uptime check, backup off-site example — see [`docs/ops-runbook.md`](docs/ops-runbook.md). Use the system `php` on CachyOS, not a Windows XAMPP binary.

## Architectural lesson (authoritative)

Duplicate sources of truth (WPCode paste + theme files) caused debugging instability. Prefer **one file-based loader** in the child theme.

## Runtime evidence

`wp-content/debug.log` may show tracking, cron, reader enqueue, and historical merge SQL noise. Use it as ground truth alongside code.

## Documentation set

| File | Role |
|------|------|
| `hard/LOCKED.md` | Locked design, Story Manager, and operational rules |
| `docs/ORCHESTRATOR_ONBOARDING.md` | Orchestrator onboarding |
| `ARCHITECTURE.md` | Systems map, data layer, APIs |
| `ACTIVE_SNIPPETS.md` | WPCode reality (DB-backed) |
| `KNOWN_ISSUES.md` | Log/code-backed issues plus current Dec 2026 gaps |
| `MIGRATION_STATUS.md` | File vs snippet migration |
| `PROJECT_STATE.md` | This file |
| `docs/backend-platform.md` | Platform contract + how to run infra |
| `docs/engineering-infrastructure-audit.md` | Infra inventory / gaps |
| `docs/ops-runbook.md` | Deploy checklist, cron, backups, smoke |
| `docs/closed-beta-promote.md` | Closed beta: `develop` → `main` promote |
| `docs/design/clay-handoff/README.md` | Active clay handoff |

_Last reviewed against repository filesystem and the 2026-12-12 transition pack — 2026-12-12._
