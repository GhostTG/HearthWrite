# Hearthwrite

WordPress web-serial platform (Kadence child theme + Pods + custom PHP/JS + Vite/React islands).

Read first: [`hard/LOCKED.md`](hard/LOCKED.md) and [`docs/ORCHESTRATOR_ONBOARDING.md`](docs/ORCHESTRATOR_ONBOARDING.md). Copilot: [`.github/copilot-instructions.md`](.github/copilot-instructions.md).

## Branches and machine

`develop` is the integration trunk and the **only** base branch for pull requests. `main` is what the hoster deploys; closed-beta testers see it after a promote. Never open a PR against `main` or `Deploy`. The GitHub default branch is `main`, so Copilot coding-agent PRs often target `main` — always check the base. Promote steps: [`docs/closed-beta-promote.md`](docs/closed-beta-promote.md). The former working branch `pre-market-launch-snapshot` is legacy (freeze `a2f8e36`); do not use it for new work.

Tre decides every lock, palette, button, merge-to-main, and deploy. The orchestrator routes work and reviews. Builders implement on branches off `develop`. Previous Grok Bot roles (Code N Dev, Engineering Q&A, Daily Briefing) are historical; keep direction/review separate from build.

**Local machine (CachyOS, Dec 2026):** primary clone `~/dev/HearthWrite`. Feature work happens in `~/hw-work/` git worktrees off `origin/develop`. Local site: `http://localhost/WordPressWebsite/` (Apache, PHP, MariaDB). After pulling `develop`, run `cd frontend && npm run build` (`kadence-child/app/` is gitignored). Mockups and job logs live outside git in `~/hw-work/`. Design handoff copies also live in `~/hw-design/`. Do not treat the old Windows/XAMPP paths as current.

## Current product state (2026-12-12)

- Active visual system: **clay** (`docs/design/clay-handoff/`, tokens in `frontend/src/tokens/`). The Nov-26 Visual Guidelines are stale in places.
- Story Manager overhaul is locked (mockups 01–25). Desk kit and three-pane desk are on `develop` through #328.
- PR #329 (Story Manager / Index / Guidebook repairs) was merged into **`main`**, not `develop`. Porting that work onto `develop` needs Tre's contract-guard review.
- Open clay-era PRs that still need Tre: #288, #289, #290.

## Engineering docs (`docs/`)

Read relevant files before implementing or debugging.

| Doc | Topic |
|-----|--------|
| [docs/ORCHESTRATOR_ONBOARDING.md](docs/ORCHESTRATOR_ONBOARDING.md) | Orchestrator onboarding (Antimatter / current locks) |
| [hard/LOCKED.md](hard/LOCKED.md) | Locked design, Story Manager, and operational rules |
| [docs/HEARTHWRITE_SYSTEM_OVERVIEW.md](docs/HEARTHWRITE_SYSTEM_OVERVIEW.md) | Overview |
| [docs/wordpress-architecture.md](docs/wordpress-architecture.md) | Architecture |
| [docs/database-schema.md](docs/database-schema.md) | Custom tables |
| [docs/pods-schema.md](docs/pods-schema.md) | Pods / meta |
| [docs/ajax-endpoints.md](docs/ajax-endpoints.md) | AJAX |
| [docs/interaction-system.md](docs/interaction-system.md) | Interactions |
| [docs/tracking-system.md](docs/tracking-system.md) | Tracking |
| [docs/discovery-ranking.md](docs/discovery-ranking.md) | Discovery |
| [docs/homepage-architecture.md](docs/homepage-architecture.md) | Homepage |
| [docs/collections-architecture.md](docs/collections-architecture.md) | Collections H3 hub (9c), payload, ShelfRail |
| [docs/story-page-system.md](docs/story-page-system.md) | Story page |
| [docs/chapter-reader.md](docs/chapter-reader.md) | Chapter reader |
| [docs/css-system.md](docs/css-system.md) | CSS |
| [docs/frontend-architecture.md](docs/frontend-architecture.md) | React islands, Vite bridge, flags |
| [docs/frontend-catalog.md](docs/frontend-catalog.md) | Tokens, type, sections, DTOs |
| [docs/visual-object-system.md](docs/visual-object-system.md) | Procedural 2.5D books/shelf object system |
| [docs/monetization-system.md](docs/monetization-system.md) | Monetization (Wallet `/wallet/`, Premium `/premium/`, Stripe, immersive ads) |
| [docs/cosmetics-architecture.md](docs/cosmetics-architecture.md) | Cosmetics v3 packaged shop architecture (11 categories + Grand Bundles), Profile Canvas Sandbox & implementation plan |
| [docs/author-dashboard.md](docs/author-dashboard.md) | Author dashboard |
| [docs/writing-tree.md](docs/writing-tree.md) | Writing tree |
| [docs/atlas-roadmap.md](docs/atlas-roadmap.md) | Story Manager Atlas 5-phase post-launch cartography roadmap |
| [docs/future-roadmap.md](docs/future-roadmap.md) | Roadmap (planned only) |
| [docs/backend-platform.md](docs/backend-platform.md) | Loader contract, infra CLI, performance rules |
| [docs/engineering-infrastructure-audit.md](docs/engineering-infrastructure-audit.md) | Infra inventory, gaps, unsafe automation |
| [docs/architecture/CODE-ORGANIZATION-AUDIT.md](docs/architecture/CODE-ORGANIZATION-AUDIT.md) | Repo layout, dead code evidence, duplication, giants (read-only audit) |
| [docs/architecture/CLEANUP-PLAN.md](docs/architecture/CLEANUP-PLAN.md) | Phased cleanup PRs, pixel verification, uniformity P1–P4 deps |
| [docs/discovery-event-catalog.md](docs/discovery-event-catalog.md) | Existing analytics/discovery signal map |
| [docs/stats-taxonomy.md](docs/stats-taxonomy.md) | L0/L1/L2 stats; public score family |
| [docs/ops-runbook.md](docs/ops-runbook.md) | How to run health, drift, backups, smoke |
| [docs/closed-beta-promote.md](docs/closed-beta-promote.md) | Closed beta: `develop` → `main` promote |
| [docs/release-quality-checklist.md](docs/release-quality-checklist.md) | Launch QA: reader polish, author journey, release gate |
| [docs/guidebook-system.md](docs/guidebook-system.md) | User Guidebook CPT, hub, seed |
| [docs/weekly-prompt.md](docs/weekly-prompt.md) | Weekly Prompt |
| [docs/gamification.md](docs/gamification.md) | Gamification v3 rules (awards, streaks, badges, abuse, migration) |
| [docs/progression-system.md](docs/progression-system.md) | Dual-track RPG profile wiring (points to gamification.md for rules) |
| [docs/quest-board-system.md](docs/quest-board-system.md) | Quest Board / Callings |
| [docs/social-messaging-system.md](docs/social-messaging-system.md) | Friends, blocks, DMs |
| [docs/social-system.md](docs/social-system.md) | First-class communities, posts, feeds, social React islands |
| [docs/account-settings.md](docs/account-settings.md) | Settings hub: account, privacy, pause/delete |
| [docs/moderation-system.md](docs/moderation-system.md) | Phase 1 moderation: screening, queue, reports |
| [docs/security.md](docs/security.md) | Secrets, rate limits, sanitization, Supabase lockout |
| [docs/ci-clay-checks.md](docs/ci-clay-checks.md) | Clay CI ratchets (style-lint, bundle budget, visual) |
| [docs/design/clay-handoff/README.md](docs/design/clay-handoff/README.md) | Active clay theme handoff |
| [docs/design/room/README.md](docs/design/room/README.md) | Room redesign (retired; code removed 2026-12-14, docs kept as history) |

Also: root `ARCHITECTURE.md`; archived legacy snapshots in [`docs/archive/`](docs/archive/README.md) (`docs/archive/PROJECT_STATE.md`, `docs/archive/ACTIVE_SNIPPETS.md`, `docs/archive/KNOWN_ISSUES.md`, `docs/archive/MIGRATION_STATUS.md`).

Clay is the live visual system. The Room stack (flag, PHP, CSS, assets, React, guards, matrix tests) was removed on 2026-12-14; its docs and `.cursor/rules/Hearthwrite-Room-*` stay as history only. Do not revive Room as the site look.

## Rules (`.cursor/rules/`)

All 16 rule files. **Always on:**

- [Hearthwrite-Core-Engineering-Standards.mdc](.cursor/rules/Hearthwrite-Core-Engineering-Standards.mdc) — scale, stability, incremental edits
- [WordPress-Architecture-Standards.mdc](.cursor/rules/WordPress-Architecture-Standards.mdc) — shortcodes, AJAX, tables, Pods, helpers
- [Hearthwrite-CSS-Standards.mdc](.cursor/rules/Hearthwrite-CSS-Standards.mdc) — scoped CSS, theme, responsiveness
- [Hearthwrite-Design-Precedence.mdc](.cursor/rules/Hearthwrite-Design-Precedence.mdc) — brand locks beat generic frontend/UI skills
- [Hearthwrite-Recraft-Visuals.mdc](.cursor/rules/Hearthwrite-Recraft-Visuals.mdc) — CSS/geometric mockups by default; Recraft only when explicitly requested
- [Hearthwrite-Visual-Verification.mdc](.cursor/rules/Hearthwrite-Visual-Verification.mdc) — verify UI without pixel-sampling workarounds
- [Hearthwrite-Context-Economy.mdc](.cursor/rules/Hearthwrite-Context-Economy.mdc) — ranged reads, no self-destructive revert loops
- [Hearthwrite-Engineering-Docs.mdc](.cursor/rules/Hearthwrite-Engineering-Docs.mdc) — master index (docs + skills + subagents)
- [Hearthwrite-Docs-Freshness.mdc](.cursor/rules/Hearthwrite-Docs-Freshness.mdc) — update `docs/`, the local graph, and vault decisions in the same change
- [graphify.mdc](.cursor/rules/graphify.mdc) — use the graph; if it is missing or older than 7 days and the CLI is installed, run `graphify update .` first
- [context-routing.mdc](.cursor/rules/context-routing.mdc) — graph (refresh with `graphify update .` when the CLI exists and the graph is stale) for *where*, Obsidian vault (if connected) for *why*; else `rg` + `docs/`
- [no-buildup.mdc](.cursor/rules/no-buildup.mdc) — replace don’t layer; CI ratchets; PR **Replaces / deleted** section

**Room (historical; the code they govern was removed 2026-12-14):**

- [Hearthwrite-Room-Design.mdc](.cursor/rules/Hearthwrite-Room-Design.mdc) — Room design direction (subordinate to Design Precedence; clay supersedes Room as the live look)
- [Hearthwrite-Room-Rollout.mdc](.cursor/rules/Hearthwrite-Room-Rollout.mdc) — one Room slice: scope, flag-off zero diff, guards, PR evidence
- [Hearthwrite-Room-Assets.mdc](.cursor/rules/Hearthwrite-Room-Assets.mdc) — Room art tiers, budgets, token colour, pipeline assets
- [Hearthwrite-Room-Verification.mdc](.cursor/rules/Hearthwrite-Room-Verification.mdc) — Room matrix, probes, flag-off baselines, evidence

## Skills (`.cursor/skills/`)

Read the skill file when the task matches:

| Skill | When |
|-------|------|
| [debug-wordpress-interaction-issues](.cursor/skills/debug-wordpress-interaction-issues/SKILL.md) | AJAX/clicks/nonces/persistence failures |
| [review-ui-regressions](.cursor/skills/review-ui-regressions/SKILL.md) | CSS/UI diffs and visual regressions |
| [frontend-design](.agents/skills/frontend-design/SKILL.md) | UI craft — subordinate to Hearthwrite design precedence |
| [frontend-design-review](.agents/skills/frontend-design-review/SKILL.md) | Design review — judge against Hearthwrite system |
| `ui-ux-kit` (user skill) | Broad design workflow — adapt to existing brand docs |

Supporting reference: [hearthwrite-reference.md](.cursor/skills/debug-wordpress-interaction-issues/hearthwrite-reference.md)

**UI precedence:** [`hard/LOCKED.md`](hard/LOCKED.md) and [Hearthwrite-Design-Precedence.mdc](.cursor/rules/Hearthwrite-Design-Precedence.mdc) — brand/CSS locks beat generic frontend skill defaults. Clay tokens beat the Nov-26 Guidelines where they disagree.

## Antigravity Orchestration (`.agents/`)

Reusable multi-agent configuration for ongoing HearthWrite development (reconciled with global `hearthwrite-orchestrator` rules and 4-tier `resource-routing`):

- **Specialist subagents (`.agents/agents/`):**
  - `hw-architect` — read-only technical architecture, `graphify`/vault research, contract impact & planning
  - `hw-frontend` — Vite/React/TypeScript & Clay token CSS builder (`frontend/src/**`)
  - `hw-backend` — WordPress/Kadence-child PHP, Pods, custom tables & AJAX/REST builder
  - `hw-security-auditor` — read-only DB query, nonce, capability, escaping & contract-guard auditor
  - `hw-qa-reviewer` — read-only test/gate runner, diff review & Playwright visual QA reviewer
- **Project skills (`.agents/skills/`):** `hearthwrite-architecture`, `hearthwrite-wordpress`, `hearthwrite-frontend`, `hearthwrite-testing`, `hearthwrite-git-worktrees`, `hearthwrite-code-review`, `hearthwrite-security-audit` (plus global `hearthwrite-design`, `homepage-design-principles`, `resource-routing`).
- **Native `run_workflow` scripts (`.agents/workflows/`):** `feature_implement.py`, `bug_diagnose.py`, `release_readiness.py`.

## Subagents (`.cursor/agents/` — legacy reference)

Delegate for focused reviews (Task tool):

| Agent | When |
|-------|------|
| [hearthwrite-architecture-reviewer](.cursor/agents/hearthwrite-architecture-reviewer.md) | Scalability, tables/AJAX, duplicate systems, large PHP changes |
| [hearthwrite-ui-consistency-reviewer](.cursor/agents/hearthwrite-ui-consistency-reviewer.md) | Clay/token UI, spacing, contrast, responsive CSS |

## Code

`wp-content/themes/kadence-child/` — `PHP/`, `functions.php`, `CSS/`, `JS/`  
`frontend/` — Vite/React catalog and islands (see [`docs/frontend-architecture.md`](docs/frontend-architecture.md))  
`frontend/src/tokens/` — clay and shared tokens  
`frontend/src/sections/story-manager/` — Story Manager desk
