# Hearthwrite

WordPress web-serial platform (Kadence child theme + Pods + custom PHP/JS).

## Engineering docs (`docs/`)

Read relevant files before implementing or debugging (16 markdown files).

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
| [docs/story-page-system.md](docs/story-page-system.md) | Story page |
| [docs/chapter-reader.md](docs/chapter-reader.md) | Chapter reader |
| [docs/css-system.md](docs/css-system.md) | CSS |
| [docs/monetization-system.md](docs/monetization-system.md) | Monetization |
| [docs/author-dashboard.md](docs/author-dashboard.md) | Author dashboard |
| [docs/writing-tree.md](docs/writing-tree.md) | Writing tree |
| [docs/future-roadmap.md](docs/future-roadmap.md) | Roadmap (planned only) |

## Rules (`.cursor/rules/`)

Always follow:

- [Hearthwrite-Core-Engineering-Standards.mdc](.cursor/rules/Hearthwrite-Core-Engineering-Standards.mdc)
- [WordPress-Architecture-Standards.mdc](.cursor/rules/WordPress-Architecture-Standards.mdc)
- [Hearthwrite-CSS-Standards.mdc](.cursor/rules/Hearthwrite-CSS-Standards.mdc)
- [Hearthwrite-Engineering-Docs.mdc](.cursor/rules/Hearthwrite-Engineering-Docs.mdc) — master index (docs + skills + subagents)

## Skills (`.cursor/skills/`)

Read the skill file when the task matches:

| Skill | When |
|-------|------|
| [debug-wordpress-interaction-issues](.cursor/skills/debug-wordpress-interaction-issues/SKILL.md) | AJAX/clicks/nonces/persistence failures |
| [review-ui-regressions](.cursor/skills/review-ui-regressions/SKILL.md) | CSS/UI diffs and visual regressions |

Supporting reference: [hearthwrite-reference.md](.cursor/skills/debug-wordpress-interaction-issues/hearthwrite-reference.md)

## Subagents (`.cursor/agents/`)

Delegate for focused reviews (Task tool):

| Agent | When |
|-------|------|
| [hearthwrite-architecture-reviewer](.cursor/agents/hearthwrite-architecture-reviewer.md) | Scalability, tables/AJAX, duplicate systems, large PHP changes |
| [hearthwrite-ui-consistency-reviewer](.cursor/agents/hearthwrite-ui-consistency-reviewer.md) | Ember/parchment UI, spacing, contrast, responsive CSS |

## Code

`wp-content/themes/kadence-child/` — `PHP/`, `functions.php`, `CSS/`, `JS/`
