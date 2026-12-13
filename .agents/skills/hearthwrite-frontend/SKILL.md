---
name: hearthwrite-frontend
description: >-
  Actionable Vite, React, TypeScript, and Clay CSS development rules for
  HearthWrite islands. Enforces design tokens, 3-font lock, .hw-h3 specificity
  scoping, shared H3 reuse, Dark/Light parity, and local build sync. Activate
  before editing frontend/src/ files.
---

# HearthWrite Vite / React / Clay CSS Development

## 1. Mandatory Companion Skills
- Always activate `~/.gemini/config/skills/hearthwrite-design/SKILL.md` before any UI, CSS, token, or component edit.
- Also activate `~/.gemini/config/skills/homepage-design-principles/SKILL.md` for Home, Logged-in Home, or Dashboard work.

## 2. Clay Design System & CSS Locks
- **Tokens only (`frontend/src/tokens/`):** Zero raw hex (`#...`), `rgb()`, or `rgba()` in component/page CSS. Use `var(--surface)`, `var(--well)`, `var(--control)`, `var(--ledge)`, `var(--ledge-edge)`, `var(--clay-recess)`, `var(--raised)`, `var(--recess)`, `var(--text)`, `var(--muted)`, `var(--faint)`, `var(--clink)`, `var(--cbtn)`, `var(--gold)`, and `color-mix(in srgb, ...)`.
- **Fonts (3 only):** `var(--disp)` (`Cormorant Garamond`), `var(--acc)` (`Lora`), `var(--ui)` (`DM Sans`).
- **Themes:** Dark and Light only sitewide (Ember and Sepia only in Chapter Reader and Story Manager desk). Check Light-mode contrast explicitly (e.g., `--gold` is bright on light clay `--well`; override via a scoped custom property like `color-mix(in srgb, var(--clink) 78%, var(--text))` under `html[data-theme="light"]`).
- **Specificity against Kadence / `.hw-h3 *` resets:** Scope section rules under their wrapper (e.g., `.hw-h3 .hct .hct-stage`, `.hw-h3 .hct button.hct-tab`) so global `*` or `button` resets cannot zero out padding/margins on the live WordPress page.
- **Prohibited UI elements:** Never add shortcut hints (`Ctrl K`/`⌘`/`Esc`), helper kickers/taglines, Like/heart wording (use Follow + bookmark icon except chapter likes), boxed/clipped cover glows (unclipped radial glow + drop shadow only), or page-scoped forks of `frontend/src/shared/h3/`.

## 3. Architecture & Build Sync
- Reuse `frontend/src/shared/h3/` (`CoverFace`, `CapStats`, `ShelfRail`, `Book`), `frontend/src/shared/story-modal/` (`useStoryModal`, `openStoryPreview`), and `frontend/src/shared/hw-icons/` (`HwPackIcon`, `genrePackIconOrFallback`).
- Never leave dead CSS/components behind (`no-buildup`); include a `Replaces / deleted` list in your summary.
- `wp-content/themes/kadence-child/app/` is gitignored. After editing `frontend/src/` or pulling `develop`, always run:
  ```bash
  cd /home/tre/dev/HearthWrite/frontend && npx tsc --noEmit && npx eslint <changed-files> && npm run build
  ```
- Then run `/home/tre/.local/bin/hw-quality-gate --quick` (`style-lint`, `retired-tokens`, `route-manifest`).
