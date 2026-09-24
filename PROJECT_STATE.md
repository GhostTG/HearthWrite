# Hearthwrite — Project State

**Environment:** WordPress on local XAMPP (`WordPressWebsite` under `htdocs`).  
**Theme stack:** Parent **Kadence** + **Kadence Child** (`wp-content/themes/kadence-child`).  
**CMS plugins present in tree:** **Pods**, **WPCode** (`insert-headers-and-footers`), Kadence ecosystem, Wordfence, etc.

## Closed beta branches

| Branch | Role |
|--------|------|
| `main` | What the hoster deploys. Closed-beta testers see this after a promote. |
| `develop` | Local XAMPP feature work at `C:\xampp\htdocs\WordPressWebsite`. Never live until promoted to `main`. |

Freeze point: `a2f8e3601e7b244bad481039ed7b81ec5ae280c0` (`a2f8e36`, "Snapshot: commit accumulated working-tree changes") on the former working branch `pre-market-launch-snapshot`. After `main` and `develop` exist, treat `pre-market-launch-snapshot` as legacy. Do not use it for new work.

Promote path: [`docs/closed-beta-promote.md`](docs/closed-beta-promote.md).

_Last reviewed: 2026-09-24._

## Hearthwrite code location

All first-party Hearthwrite PHP/JS/CSS lives under the child theme:

- `wp-content/themes/kadence-child/PHP/` — backend, shortcodes, REST, AJAX, snapshots
- `wp-content/themes/kadence-child/JS/` — browser scripts
- `wp-content/themes/kadence-child/CSS/` — stylesheets (uppercase directory names on disk)

**Canonical chapter-reader assets:** child `JS/HearthWriteChapterReader.js` and `CSS/HearthWriteChapterReader.css`. Parent Kadence may still contain copies — do not edit those as source of truth.

## Child theme bootstrap (critical) — current reality

[`kadence-child/functions.php`](wp-content/themes/kadence-child/functions.php) is the loader control plane:

| Mode | Behavior |
|------|----------|
| `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` **true** | Loads Icons → Core → Ratings → Discussion → Hero → Tracking → Metrics from `PHP/` |
| Flag **false** (default if undefined) | Assumes WPCode may own overlapping PHP; **fallback** bootstraps still `require_once` Core/Hero/Tracking/Discussion when those functions are missing |
| Always | Global Nav + Author Dashboard from child theme |

Steady-state goal: flag **true**, zero pasted duplicate WPCode PHP. See [`docs/backend-platform.md`](docs/backend-platform.md).

**Local status (2026-08-21):** flag is **true** in `wp-config.php`; overlapping Core/Hero/Tracking/Metrics/Icons WPCode snippets are **draft**. Ops: `infra/bin/hw-infra.php` (`--ci`), cron ping, uptime check, backup off-site example — see [`docs/ops-runbook.md`](docs/ops-runbook.md).

## Architectural lesson (authoritative)

Duplicate sources of truth (WPCode paste + theme files) caused debugging instability. Prefer **one file-based loader** in the child theme.

## Runtime evidence

`wp-content/debug.log` may show tracking, cron, reader enqueue, and historical merge SQL noise. Use it as ground truth alongside code.

## Documentation set

| File | Role |
|------|------|
| `ARCHITECTURE.md` | Systems map, data layer, APIs |
| `ACTIVE_SNIPPETS.md` | WPCode reality (DB-backed) |
| `KNOWN_ISSUES.md` | Log/code-backed issues |
| `MIGRATION_STATUS.md` | File vs snippet migration |
| `PROJECT_STATE.md` | This file |
| `docs/backend-platform.md` | Platform contract + how to run infra |
| `docs/engineering-infrastructure-audit.md` | Infra inventory / gaps |
| `docs/ops-runbook.md` | Deploy checklist, cron, backups, smoke |
| `docs/closed-beta-promote.md` | Closed beta: `develop` → `main` promote |

_Last reviewed against repository filesystem — 2026-09-24._
