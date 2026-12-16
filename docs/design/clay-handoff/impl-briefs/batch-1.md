# Batch 1 — Shared tokens and components

Paste this whole file to Code N Dev. Implement only this batch. Repo: GhostTG/HearthWrite (`develop`). Mockups: `docs/design/clay-handoff/shots/`. Use included usage, not on-demand.

## Scope

Land the clay design system so later page batches can reuse it instead of restyling in place.

- Color tokens (walnut surfaces/wells, accent `#b85c3a`, semantic `--ok --bad --info --gold --ember --flame`), type (Cormorant Garamond, Lora, DM Sans), raised `lib-slab` / recessed `md-well`, 28–32px pills (`lib-seg`, Follow, chips), primary `.cbtn.pri` shine `#c17052`→`#b85c3a` with **white** text, dark links `#cd8a6e`.
- Global public nav and footer (W1c clay nav from `shiny-home/r6/`, not the old wood nav).
- Studio shell primitives: left Studio rail, page header (`lib-top`), tab slabs (`lib-tabs`) — visual only; do not rebuild every Studio page here.
- Follow = bookmark icon, never Like. No gradients, captions, drawers, or scenes.

Out of scope: any full page, group chats, new components that are not in the locked shots.

## Files (live)

Start from, and extend rather than fork:

- `wp-content/themes/kadence-child/PHP/HearthWriteDesignTokens.php`, `HearthWriteUiTheme.php`, `HearthWriteFrontendAssets.php`, `HearthWriteGlobalNav.php`, `HearthWritePublicBranding.php`, `HearthWriteIconsPack.php`
- Theme CSS already used by Home / Studio (search for `--hw-`, `--surface`, `--well`, `--cbtn`, `.cbtn`, `.lib-slab`)
- Shared frontend if present under `frontend/src/` (icon packs, design tokens)

Mockup sources of truth for the system (do not implement the pages themselves in this batch):

- `shiny-home/r6/shared.css`, `shiny-home/r6/w1c.css`
- `w1-pages/hard/studio3.css`, `studio4.css`, `studio-pages/studio-v5.css`, `studio-pages/studio-parity.css`, `studio-pages/studio-v8.css`

## Shots to match (chrome and components only)

Use these as the visual contract for nav, footer, cards, pills and buttons:

- `docs/design/clay-handoff/shots/shiny-home/r6/shots/w1c-dark-1440.jpg` and `w1c-light-1440.jpg` (nav, footer, pills, shelves)
- `docs/design/clay-handoff/shots/w1-pages/hard/studio-pages/shots-v8/studio-analytics-v8-overview-dark-full.jpg` (Studio header, rail, clay cards, primary buttons)
- `docs/design/clay-handoff/shots/w1-pages/library/shots/l1-dark-1440.jpg` (title row, slabs, tabs, segments)

## Acceptance

- Dark and light token sets both exist and are used by existing Home light. No raw hex drift from the locked values above.
- A primary clay button in dark and light has white text and the shine, not a gradient fill.
- Follow control is a bookmark, not a heart or a Like label.
- No new gradients, captions under headings, drawer chrome, or illustrated scenes introduced in shared CSS.
- Desktop 1440: existing Home and Library pages must not regress `scrollWidth` or clip the nav.
- Document the token and component names in the PR so later batches can point at them.

## Carried decisions

- Guidebook is the only place for long explanations; shared UI should not add helper captions under titles.
- Chart defaults (for later batches): plain line or bars + axes; area fill only when the live chart is an area chart, flat low-opacity, no gradient.
- Group chats remain deferred; do not add group-thread components here.
