# Weak pages mockups — Sep 2026

Design audit + draft comps for the weakest live surfaces vs polished React hubs (Home / Explore / Collections / Library / social).

**Open:** [`index.html`](./index.html) locally in a browser.

## Audit (quick)

| Surface | Live state | Frictionless | Craft | Why it’s weak |
|---------|------------|--------------|-------|---------------|
| `/migrate-from-royal-road/` (+ originality / rankings methodology) | Bare shortcode prose, **no CSS** | CTA is faint links | F | Empty field, no brand hero, no atmosphere |
| `/premium/` | Thin ivory pricing | Manage billing first / disabled | D | Generic SaaS cards; fails brand-as-hero |
| `/writing-arena/` (Weekly Prompt hub) | Ivory hub, empty state | Dead-end when no prompt | C− | Large quiet void; invitation not the composition |

**Not in this set (mid / OK):** Studio overview, Settings, Wallet — denser but already on `--hw-fe-*` with clearer hierarchy. Quest Board already has mockups under `quest-board/`.

Obsidian Intelligence MCP was **not available** this session — no vault notes consulted. Treat as a vault miss if decisions already live there.

## Deliverables

| File | Role |
|------|------|
| `01-premium.html` | Interactive Premium marketing draft |
| `02-migrate.html` | Interactive Migrate / trust landing draft |
| `03-weekly-prompt.html` | Interactive Weekly Prompt **active** hub |
| `mockup-*-hearth-v1.png` | Raster comps (Cursor-generated) |
| `mockup-shared.css` | Ivory editorial tokens for the HTML set |

## Design locks (applied)

- Warm ivory canvas (`#F7F3ED`), charcoal ink, ember `#B85C3A`
- Playfair + DM Sans / Lora
- Modern matte panels — **not** torn parchment / wax seals as chrome
- One composition in the first viewport; singular primary CTA

## Recraft follow-up

Recraft API returned **0 credits**. When topped up:

1. Generate Hearth Wash atmosphere plates for Migrate hero + Premium hero band (`docs/art-direction.md` Asset A).
2. Optional `image_edit` on the PNGs here to lock layout and swap in real wash art.
3. Save plates under `assets/backgrounds/` and wire from theme CSS when implementing.

## Implementation order (suggested)

1. Launch trust pages (Migrate / Originality / Methodology) — highest craft gap, small surface.
2. Premium marketing pass — revenue / trust messaging.
3. Weekly Prompt active + empty-state invitation card.
