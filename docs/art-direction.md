# Hearthwrite art direction — RETIRED (Hearth Wash)

> **Status: retired.** Hearth Wash is **not** a current palette lock or design direction.
> Do **not** use this doc to drive new mockups, redesigns, or Recraft defaults.
> Active visual guidance: geometric/CSS mockups, ivory hubs + charcoal/cream/ember palette — see [`.cursor/rules/Hearthwrite-Design-Precedence.mdc`](../.cursor/rules/Hearthwrite-Design-Precedence.mdc), [`css-system.md`](css-system.md), [`.cursor/rules/Hearthwrite-Recraft-Visuals.mdc`](../.cursor/rules/Hearthwrite-Recraft-Visuals.mdc).
>
> Content below is **historical** (legacy assets, flags, old Recraft prompts). Keep for archaeology only.
> Paths under `assets/design-kit-v2/mockups/` in this doc are historical. That bulk is no longer in the theme tree; see [`assets/design-kit-v2/mockups/README.md`](../wp-content/themes/kadence-child/assets/design-kit-v2/mockups/README.md).

Canonical **illustration / atmosphere** language ~~for the product~~ (retired). Complements [`docs/css-system.md`](css-system.md) (tokens, CSS) and [`.cursor/rules/Hearthwrite-Recraft-Visuals.mdc`](../.cursor/rules/Hearthwrite-Recraft-Visuals.mdc) (CSS/geometric mockups by default; Recraft only when explicitly requested).

**House style name:** Ink-wash hearth watercolor (**Hearth Wash**) — **retired**

**North star:** Watercolor builds the room. Glass builds the product. Ember lights both.

---

## 1. Brief (lock this)

### What Hearthwrite looks like

Hearthwrite is a **cozy contemporary reading world** rendered as **dark watercolor / ink wash**, with soft pigment blooms and warm ember light, sitting **behind** modern product UI.

**Two canvas layers (do not conflate):**
- **Atmosphere / illustration:** charcoal void paper + cream highlights + ember amber (this brief).
- **Default hub / React product chrome:** warm ivory editorial canvas (`#F7F3ED` / `--hw-fe-*`) — see [`css-system.md`](css-system.md) and [`frontend-catalog.md`](frontend-catalog.md). Dark charcoal glass packs remain available for immersive story/chapter surfaces and theme packs.

Art style (this doc) answers: *what textures and pictures live in the empty space?* Product tokens for hubs answer: *what is the default interactive surface?*

### Medium

| Use | Medium |
|-----|--------|
| Page atmosphere, heroes, banners, ornaments | Soft **watercolor / ink-wash** on dark charcoal paper |
| Cards, lists, composers, tabs, buttons | **Modern product UI** — matte charcoal / glass, soft radii, clean borders |
| Full-page cohesion | Subtle **paper grain + pigment veil** over the void |

### Palette (art)

| Role | Feel | Notes |
|------|------|--------|
| Charcoal paper | `#0c0a09`–`#140a05` | Canvas; dark center for UI readability |
| Cream | `#fff4e8` / soft parchment light | Highlights on pages, window panes, mist |
| Ember amber | `#c45a22`–`#f97316` | Hearth glow, firelight, CTA heat in art |
| Cool rain | muted grey-blue | Window / weather only — never purple |
| Sage / olive | muted botanicals | Leaf sprays, shelf greens — desaturated |

Avoid: purple, neon orange, bright white fills, gold foil chrome, saturated fantasy primaries.

### Motif vocabulary (allowed)

- Rain-streaked windows, dusk streets beyond glass  
- Wooden bookshelves, stacked / open books  
- Hearth / fireplace glow (ember, not dragon fire)  
- Soft candlelight, study desks, armchairs  
- Muted botanical leaf sprays (watercolor, not brass frames)  
- Gentle pigment drips / blooms at edges (atmosphere only)

Motifs may change by page (café, library, rainy night) — **medium and palette stay fixed**.

### Explicitly out of style

- Marble Ionic columns, Greco-Roman architecture  
- Dragons, owls-as-heraldry, armor, runes, high fantasy chrome  
- Torn parchment, deckled paper, wax seals as **UI chrome**  
- Brass filigree frames, laurel medals as CSS stand-ins  
- Photoreal room photos as primary backgrounds  
- Competing line-art “sketch” worlds that fight the wash  

Legacy pillar / fantasy line-art assets in `assets/backgrounds/` are **retired for live composition** unless a surface explicitly needs them; prefer Hearth Wash plates.

### Layer stack (every major page)

Compose surfaces in this order (bottom → top):

1. **Void** — token charcoal / ember radial (`--hw-canvas-bg` / shell backgrounds)  
2. **Atmosphere plate** — Recraft watercolor room (soft, darker where UI sits)  
3. **Grain veil** — tileable or soft full-bleed charcoal paper + pigment noise (~4–12% opacity)  
4. **Glass UI** — existing cards / panels (tokens); no parchment texture on interactive chrome  
5. **Optional ornaments** — transparent botanical sprays at margins / hero flanks only  

Do **not** texture buttons, inputs, or list rows as aged paper. Intricacy lives in layers 2–3 and sparse 5.

### Typography & UI (unchanged contract)

- Display: Playfair (or existing `--hw-font-display`)  
- Body / reading: Lora  
- Dense UI: DM Sans / `--hw-font-ui`  
- Ember CTAs, cream text, low-alpha gold borders — see `docs/css-system.md`  

### Page rules

| Surface | Atmosphere expectation |
|---------|------------------------|
| Homepage | Full-bleed wash behind welcome → shelf → prompt → mid-row → Rising; grain continuous on all breakpoints (quiet crop below 1280px) |
| Rankings | Wash + optional leaf sprays around podium; glass standings |
| Library / Collections / Explore | Shared grain + lighter wash so shelves stay primary |
| Communities / Arena / Guidebook | Same medium; motif may shift (hearth / desk / window) |
| Chapter reader | Prefer quiet void + grain; heavy illustration competes with text |

### Acceptance checklist (art / polish)

- [ ] Same medium as Hearth Wash (watercolor / ink-wash), not a new illustration genre  
- [ ] UI remains modern glass; wash does not become parchment cards  
- [ ] Center / content band dark enough for cream text contrast  
- [ ] No dragons / columns / brass / purple  
- [ ] New assets saved under theme paths below and referenced from CSS/PHP, not left only on Recraft CDN  

---

## 2. Recraft prompt pack

Use **Recraft MCP (`user-recraft`)** for these assets. Prefer **`recraftv4_1_pro_raster`** (or `recraftv4_1_raster` if Pro unavailable). For full-page **UI mockups** that must preserve layout, prefer **`image_edit`** with a current mockup/screenshot as input (e.g. `nano_banana_pro` when available) rather than pure text generation.

**Do not** pass `input_style: digital_illustration` to `recraftv4_1_pro` — it rejects that combo. Omit `input_style` for Pro raster, or use a custom style ID only if already trained on Hearth Wash refs.

### Shared negative block (append to every prompt)

```text
No website UI, no cards, no navigation, no logos, no readable fake text, no people faces as heroes.
No dragons, no armor, no runes, no marble Ionic columns, no Greco-Roman architecture,
no brass filigree, no gold foil frames, no wax seals, no torn parchment, no deckled paper UI,
no purple, no neon orange, no photoreal photography, no hard fantasy concept art.
Soft watercolor / ink-wash on dark charcoal paper only. Contemporary cozy reading mood.
```

### Asset A — Wide atmosphere plate

| | |
|--|--|
| **Filename** | `hw-hearth-wash-atmosphere-wide.webp` (or `.png`) |
| **Save to** | `wp-content/themes/kadence-child/assets/backgrounds/` |
| **Size** | `16:9` |
| **Role** | Shared page field / hero band for Home, Rankings, Library |

**Prompt:**

```text
Atmospheric watercolor painting only. Widescreen cozy contemporary reading room at dusk on dark charcoal paper. Soft pigment blooms and ink-wash edges. Left: rain-streaked window, cool muted grey-blue dusk. Right: warm hearth glow, wooden bookshelves, stacked books, ember amber firelight. Center darker and quieter so UI can sit on top. Cream highlights on glass and book edges. Painterly watercolor / ink-wash, translucent layers, gentle splatters. Not photoreal. Palette: charcoal, cream, ember amber, muted sage.
```

+ shared negative block.

### Asset B — Tall atmosphere plate

| | |
|--|--|
| **Filename** | `hw-hearth-wash-atmosphere-tall.webp` |
| **Save to** | `assets/backgrounds/` |
| **Size** | `2:3` |
| **Role** | Long scroll pages, mobile, full-page mockup backdrops |

**Prompt:**

```text
Atmospheric watercolor painting only, tall portrait. Dark charcoal paper wash of a cozy contemporary reading room at night. Soft pigment blooms. Left: rain-streaked window and cool grey-blue street light. Right: hearth, bookshelves, open books catching ember amber firelight. Vertical composition; middle band darker for overlay UI. Ink-wash drips allowed at the bottom edge only as atmosphere. Contemporary cozy, not medieval.
```

+ shared negative block.

### Asset C — Grain veil (tile or soft full-bleed)

| | |
|--|--|
| **Filename** | `hw-hearth-wash-grain-veil.webp` |
| **Save to** | `assets/backgrounds/` |
| **Size** | `1:1` (tile) or `16:9` (soft full-bleed) |
| **Role** | Site-wide intricacy at 4–12% opacity; CSS `background-image` repeat or cover |

**Prompt (tile):**

```text
Seamless tileable texture only. Dark charcoal paper tooth with very subtle watercolor pigment speckles and soft warm ember dust. Fine grain, almost invisible pattern, no objects, no room, no window, no fireplace, no text, no vignette. Even lighting so it tiles without seams. Moody, quiet, printable paper feel.
```

**Prompt (soft full-bleed alternative):**

```text
Full-bleed abstract texture only. Soft charcoal paper grain with faint watercolor blooms and tiny ember speckles. No objects, no furniture, no people. Dark, quiet, suitable as a low-opacity website overlay.
```

+ shared negative block (skip “no furniture” conflicts — already object-free).

### Asset D — Botanical overlay LEFT

| | |
|--|--|
| **Filename** | `hw-hearth-wash-leaf-spray-left.png` |
| **Save to** | `assets/backgrounds/` or `assets/rankings/` |
| **Size** | `1:1` or `2:3` |
| **Post** | Run `remove_background` → keep transparent PNG |

**Prompt:**

```text
Isolated watercolor botanical leaf spray only, facing left / leaning left. Long lanceolate leaves, muted olive and sage with soft ember-amber tips. Thin brown stem. Soft pigment bleeds, not botanical diagram. Dark or plain field for knockout. No frame, no vase, no text, no UI.
```

Then: `remove_background` on the result.

### Asset E — Botanical overlay RIGHT

| | |
|--|--|
| **Filename** | `hw-hearth-wash-leaf-spray-right.png` |
| **Save to** | same as D |
| **Size** | same as D |
| **Post** | `remove_background` |

**Prompt:**

```text
Isolated watercolor botanical leaf spray only, facing right / leaning right. Mirror energy of a left spray: muted olive, sage, charcoal stems, soft ember-amber leaf tips. Soft watercolor bleeds. Plain field for knockout. No frame, no vase, no text, no UI.
```

Then: `remove_background`.

### Asset F (optional) — Ember bloom radial

| | |
|--|--|
| **Filename** | `hw-hearth-wash-ember-bloom.webp` |
| **Save to** | `assets/backgrounds/` |
| **Size** | `1:1` |
| **Role** | Soft radial under heroes / primary CTAs (CSS mask or low-opacity bg) |

**Prompt:**

```text
Abstract soft radial watercolor bloom only. Center warm ember amber (#f97316 / #c45a22) fading to transparent charcoal. Gentle pigment clouds, no hard circle, no objects, no text. Suitable as a website glow overlay.
```

### Mockup polish (layout-locked)

When polishing an existing page **without** changing architecture:

1. Upload current mockup or clean screenshot via `request_upload_url`.  
2. `image_edit` with instruction: keep exact section order; replace only background — remove columns/fantasy line-art; apply Hearth Wash rainy-window / hearth / shelves; UI stays glass charcoal + cream + ember.  
3. Save under `assets/design-kit-v2/mockups/` as `mockup-<page>-hearth-wash-vN.png`.  
4. Convert Recraft WEBP-in-PNG to real PNG before relying on local preview tools.

### Existing seeds (reuse / evolve, don’t fork styles)

| Asset | Path | Notes |
|-------|------|--------|
| Home wash tall/wide v12 | `assets/backgrounds/hw-home-atmosphere-watercolor-v12-*.png` | Good Hearth Wash direction |
| Home v13 variants | `assets/backgrounds/hw-home-atmosphere-watercolor-v13*.webp` | Prefer these if stronger ember |
| Grain experiment | `assets/backgrounds/hw-home-watercolor-grain-ember-v13c.webp` | Candidate for Asset C (dark/ember surfaces) |
| Rankings leaf | `assets/rankings/hw-rk-leaf-spray-v2.png` | Evolve into D/E pair |
| Rankings hero | `assets/design-kit-v2/mockups/hw-rk-hero-atmosphere-v2.png` | Align to pack naming when promoting |
| Home mockup v12 | `assets/design-kit-v2/mockups/mockup-homepage-v12-watercolor-fullpage.png` | Layout-locked target look |

### CSS compose reminder

- Atmosphere: `background-image` on shell / `::before`, `background-size: cover`, dark scrim if needed.  
- Grain: separate layer, `opacity: 0.04–0.12`, `pointer-events: none`.  
- Leaf sprays: absolute / decorative `img` or pseudo, never clip interactive hit targets.  
- Prefer `filemtime` cache-bust when inlining homepage CSS.

### Homepage live atmosphere (reversible)

| Layer | Default | Control |
|-------|---------|---------|
| **D2 Quiet hearth flanks** (shelves L / fireplace R) | **On** for `[hearthwrite_homepage]` bleed | `HW_HOME_HEARTH_FLANKS` / `hw_homepage_hearth_flanks_enabled` |
| Full Hearth Wash plate | Off | `HW_HOME_HEARTH_WASH` / `hw_homepage_hearth_wash_enabled` |
| Legacy PNG pillars | Off | `HW_SIDE_PILLARS` / `hw_side_pillars_enabled` |

D2 Quiet assets: `assets/backgrounds/hw-hearth-quiet-atmosphere.png` (full-bleed room plate: shelves L / hearth R). Markup: `kchw_hw_render_hearth_flanks_markup()`; body class `hw-hearth-flanks-home`; paint in `HearthWriteSidePanels.css` (plate + center veil + grain + soft ember bloom). Below `1280px` the plate stays, cropped toward the hearth glow — it is not hidden. Full wash, when enabled, replaces Quiet atmosphere.

**Compose note (full wash):** Cinematic **full-bleed plate** + soft center veil + long-dissolve side boosts. Prefer `assets/backgrounds/hw-hearth-wash-hero-v15.png`. Markup: `kchw_hw_render_hearth_wash_flanks_markup()`.

---

## 3. Relationship to other docs

| Doc / rule | Role |
|------------|------|
| `docs/css-system.md` | Tokens, CSS files, spacing — **not** illustration medium |
| `Hearthwrite-Recraft-Visuals.mdc` | CSS/geometric by default; Recraft only on explicit ask |
| `Hearthwrite-CSS-Standards.mdc` | Scoped CSS, no bright white, additive polish |
| This file | **Retired** — historical Hearth Wash notes only; not a style lock |

“Embers on parchment” in CSS docs means **color / warmth of the void and text**, not “make every panel look like aged paper.” Interactive chrome stays glass; parchment warmth lives in cream type and soft panel tints.
