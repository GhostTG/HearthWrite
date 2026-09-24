# Communities visual mockups

## Preferred direction (v2 — `*-b`)

Watercolor **art** + polished **UI**. Large hub hero kept. Aged/rugged parchment listings rejected.

| File | Surface |
|------|---------|
| `mockup-communities-hub-b.png` | Hub — watercolor reading-room hero; circular Your hearths; clean charcoal genre cards |
| `mockup-communities-story-tab-b.png` | Story Community — watercolor banner; glass pulse chips; vertical polished topic panels; modern composer |
| `mockup-communities-thread-b.png` | Thread — matte OP/reply panels + ember rail; no torn parchment |

PNG previews also under `png-preview/`.

## Rejected direction (v1 — `*-a`)

`mockup-communities-*-a.webp` — fantasy parchment / deckled / brass-frame look. Keep only as contrast reference.

## Art rules carried forward

See `.cursor/rules/Hearthwrite-Recraft-Visuals.mdc`:

- Watercolor-first for generated imagery site-wide
- Less high fantasy in atmospheres
- Polished product UI for lists/cards/composers (not aged paper)

## Story tab (compact) — shipped wiring

| File | Note |
|------|------|
| Compact story Community | **No illustration plate** — `hw-community__hero--quiet` charcoal glass header only |
| `assets/communities/hw-room-wash-*.webp` | Full story/genre **space** pages still use wash banners via `hw_community_story_banner_url()` |
| `assets/communities/hw-communities-hero-wash.webp` | **Retired** from live story tab heroes — do not rewire |

Compact story Community uses `hw-community--polished hw-community--compact` glass chrome (pulse chips, topic panels, composer) over a quiet ember void header.

## Implementable assets (still usable)

| File | Note |
|------|------|
| `assets/communities/hw-communities-hub-atmosphere.webp` | May regenerate later toward softer watercolor / less fantasy hall |

## Shipped visual v3 (mockup-b contract)

- Full-bleed cinematic hub hero (`hw-communities-hero-study.webp`) — prefer wash plates when regenerating
- Your hearths as cover rings
- Horizontal genre chips (no left Discord rail)
- 2-column room cards with distinct watercolor banners (`hw-room-wash-*.webp`)
- Story/space heroes use wash room art; pulse as metric cards

Assets: `assets/communities/`
