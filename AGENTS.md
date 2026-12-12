# Hearthwrite

WordPress web-serial platform (Kadence child theme + Pods + custom PHP/JS).

## Branches

`main` is what the hoster deploys; closed-beta testers see it after a promote. `develop` is local XAMPP feature work and is never live until promoted. Promote steps: [`docs/closed-beta-promote.md`](docs/closed-beta-promote.md). The former working branch `pre-market-launch-snapshot` is legacy (freeze `a2f8e36`); do not use it for new work.

| Bot | Role |
|-----|------|
| Code N Dev | Feature coding and pushes |
| Engineering Q&A | Diagnosis, plans, promote safety questions |
| Daily Briefing | Summaries of `develop` vs beta deltas |

## Engineering docs (`docs/`)

Read relevant files before implementing or debugging.

| Doc | Topic |
|-----|--------|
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
| [docs/author-dashboard.md](docs/author-dashboard.md) | Author dashboard |
| [docs/writing-tree.md](docs/writing-tree.md) | Writing tree |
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
| `~/hw-design/room/README.md` | Room redesign, outside git on Tre's Linux PC |

Also: root `PROJECT_STATE.md`, `ARCHITECTURE.md`, `ACTIVE_SNIPPETS.md`, `KNOWN_ISSUES.md`, `MIGRATION_STATUS.md`.

Room redesign (flag off unless `HW_ROOM_UI` / `?hw_room=1` / `hw_room_beta`): `~/hw-design/room/README.md`, `~/hw-design/room/IMPLEMENTATION-PLAN.md`, and `~/hw-design/room/STORY-PAGE-SPEC.md` (outside git on Tre's Linux PC). The story page on that flag is Band A; see [docs/story-page-system.md](docs/story-page-system.md).

Design handoff moved out of this repo; on Tre's Linux PC it is `~/hw-design` (formerly docs/design).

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

**Room (attach by file glob or @-mention):**

- [Hearthwrite-Room-Design.mdc](.cursor/rules/Hearthwrite-Room-Design.mdc) — Room design direction (subordinate to Design Precedence)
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

**UI precedence:** [Hearthwrite-Design-Precedence.mdc](.cursor/rules/Hearthwrite-Design-Precedence.mdc) — brand/CSS locks beat generic frontend skill defaults.

## Subagents (`.cursor/agents/`)

Delegate for focused reviews (Task tool):

| Agent | When |
|-------|------|
| [hearthwrite-architecture-reviewer](.cursor/agents/hearthwrite-architecture-reviewer.md) | Scalability, tables/AJAX, duplicate systems, large PHP changes |
| [hearthwrite-ui-consistency-reviewer](.cursor/agents/hearthwrite-ui-consistency-reviewer.md) | Ember/parchment UI, spacing, contrast, responsive CSS |

## Code

`wp-content/themes/kadence-child/` — `PHP/`, `functions.php`, `CSS/`, `JS/`  
`frontend/` — Vite/React catalog and islands (see [`docs/frontend-architecture.md`](docs/frontend-architecture.md))
