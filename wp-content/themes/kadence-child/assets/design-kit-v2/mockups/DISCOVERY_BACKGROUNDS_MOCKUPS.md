# Discovery page background mockups

Hearth Wash atmosphere concepts for **Discovery** destinations: Explore, Collections, Rankings.

Each page gets **two** background directions that extend the **homepage** canvas (ember radial + charcoal gradient) and D2 quiet hearth room language (`hw-hearth-quiet-atmosphere.png`).

## How to view (pick one)

1. **PNG gallery (easiest)** — double-click this file in File Explorer:
   `wp-content\themes\kadence-child\assets\design-kit-v2\mockups\png-preview\discovery-backgrounds.html`

2. **With XAMPP running** — paste in your browser:
   http://localhost/WordPressWebsite/wp-content/themes/kadence-child/assets/design-kit-v2/mockups/png-preview/discovery-backgrounds.html

3. **Full comps** (background + UI wireframe) — same folder pattern, file `discovery-backgrounds\index.html`

Markdown links to `.html` files do **not** open in Cursor’s preview — use File Explorer or a browser.

---

## Explore

### A · Window Wander
![Explore A — Window Wander](./discovery-backgrounds/mockup-discovery-explore-bg-a-window-wander.png)

Rain window left, shelves right — outward discovery mood.

### B · Lantern Study
![Explore B — Lantern Study](./discovery-backgrounds/mockup-discovery-explore-bg-b-lantern-study.png)

Warm desk lantern, maps & open books — search-first mood.

---

## Collections

### A · Curated Shelves
![Collections A — Curated Shelves](./discovery-backgrounds/mockup-discovery-collections-bg-a-curated-shelves.png)

Symmetrical shelves flanking a dark center aisle for card rails.

### B · Gallery Alcove
![Collections B — Gallery Alcove](./discovery-backgrounds/mockup-discovery-collections-bg-b-gallery-alcove.png)

Arch alcove + floor lanterns — curated gallery feel.

---

## Rankings

### A · Podium Hearth
![Rankings A — Podium Hearth](./discovery-backgrounds/mockup-discovery-rankings-bg-a-podium-hearth.png)

Hall perspective, hearth back-light, leaf sprays at margins.

### B · Rain Mantle
![Rankings B — Rain Mantle](./discovery-backgrounds/mockup-discovery-rankings-bg-b-rain-mantle.png)

Window rain + mantle candles — quieter standings mood.

---

## Layer stack (each HTML comp)

1. Atmosphere PNG plate (`mockup-discovery-*.png`)
2. Homepage ember canvas overlay (42% opacity)
3. Center + edge veil for UI readability
4. Grain tile (`hw-home-watercolor-grain-ember-v13c.webp` @ 6%)
5. Simplified glass UI wireframe for that page

## Production notes

- Generated 2026-08-27 with Cursor image gen (homepage / rankings ref plates). Recraft was at 0 credits — regenerate production WEBP plates via Recraft `recraftv4_1_pro_raster` + `docs/art-direction.md` prompt pack when credits return.
- Promote winners to `assets/backgrounds/` or page-specific folders (`assets/rankings/`, etc.) and wire behind feature flags per page (`HW_*_HEARTH_WASH`).
- Art direction: [`docs/art-direction.md`](../../../../../../docs/art-direction.md)
