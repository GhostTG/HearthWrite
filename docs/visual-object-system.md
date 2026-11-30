# Hearthwrite visual object system

Procedural 2.5D object rendering for the Vite frontend. Physical metaphors (books, shelves, and later embers / badges / bookmarks) are composed from **layers**, not flat UI rectangles with gradients.

Related: [`frontend-architecture.md`](frontend-architecture.md), [`frontend-catalog.md`](frontend-catalog.md), [`css-system.md`](css-system.md).

## Occupancy rule (hybrid identity)

**Filled slots are objects. Empty slots are geometric vessels.**

| Slot | Paint |
|------|--------|
| Real story, genre, or reader ritual | Object-first: layered book, shelf plank, seal, ember |
| Dummy pad, missing Continue/Latest, leftover canvas, panel chrome | Geometric vessel: ivory frame, type, CSS/SVG shapes |

Do **not** invent fake books, dummy catalog titles, or Recraft art to occupy empty space. Home ([`HomeApp.tsx`](../frontend/src/sections/home/HomeApp.tsx) / Evening Desk) is the first consumer of this rule. Explore / Collections / Library copy it later. Under the Room (`html[data-hw-room="1"]`), dummy rows from `fillHomeCardSlots`, `fillExploreCardSlots`, and `insertPromoSlots` render as `Vessel` slots (`Open slot`). While the flag is off, those helpers keep the existing preview books.

**Evening Desk** maps objects as: continue covers are flat catalog art (no 2.5D book model on this surface); continue copy leftover hosts an additive geometric night-window vignette with incense (`ContinueNightWindow` — quarter-oval arch clipped by the card edge); streak heat → `EmberCore` plus a seven-day rail; empty continue → `Vessel`; spine row → `BookSpine` via `StorySpineShelf`. Genre drawers use color-masked glyphs. Weekly prompt uses CSS/SVG door geometry, not a filled illustration.

Containers that are already geometric stay geometric: Weekly Prompt door SVG, Community CTA lattice.

## Goals

- Responsive, performant, data-driven, accessible, themeable
- Prefer CSS / SVG / transforms / custom properties over raster art
- Deterministic variation (same story id → same look)
- Genre dye + shared material language (not five unrelated art styles)

## Folder

```
frontend/src/visual/
  tokens/object.css     geometry, light, shelf wood tokens
  materials.css         cloth | hardback | paperback | vintage | minimal
  lighting.css          highlight / AO / contact-shadow utilities
  deriveBookPresentation.ts
  types.ts
  BookSpine.tsx         spine-facing book object
  StoryCover.tsx        cover-facing book object
  Vessel.tsx            geometric empty-slot chrome
  EmberCore.tsx         layered streak ember
  GenreSeal.tsx         dimensional genre token
  ShelfScene.tsx        composed shelf chrome
  book-spine.css
  story-cover.css
  vessel.css
  ember-core.css
  genre-seal.css
  shelf-scene.css
  BookSpine.stories.tsx
  index.ts
```

Object tokens are also pulled in via [`frontend/src/tokens/index.css`](../frontend/src/tokens/index.css).

## Layer contract

Every physical object should map to:

```
OBJECT
├── geometry          size, thickness, radius, transform
├── dimensional edges binding ridges, top bevel, page peek
├── surface/material  cloth / paper / wood recipes over a dye
├── lighting          key highlight, ambient occlusion, contact shadow
├── imprint           typography printed onto the object
└── interaction       hover lift, focus ring (respect reduced motion)
```

Do **not** treat “gradients + box-shadow + border-radius” as a finished object.

## BookSpine (POC)

Spine-facing book used by homepage [`StorySpineShelf`](../frontend/src/sections/home/StorySpineShelf.tsx).

### Data → presentation

```ts
deriveBookPresentation({
  id: story.id,
  title: story.title,
  dye: genreColorToken(bucket), // genre = base dye only
})
```

`hashStoryId(id)` seeds material, binding, ornament, type treatment, width, thickness, height bias, lean, wear, and shadow intensity. Height still scales with title length for readability.

`layoutSpineOffsets(presentations, gap, pad)` builds cumulative `left` positions for variable-width virtualization.

### DOM budget

One interactive root + layered spans:

`shadow` → `pages` (+ stack) → `body` (`grain`, `cylinder`, `bevel`) → `ridge` → `headband` / `footband` → `highlight` → `ao` → `ornament` → `imprint` → optional genre icon.

Binding bands use `::after` on the cylinder layer. Surface noise is an SVG data-URI (no raster textures). Prefer CSS/SVG over Recraft rasters unless a surface needs painted materials.

Genre icons can sit on the spine foot via `genreIconSrc` (homepage Story shelf restores genre marks). Hover lift and sort `left` transitions are enabled; honor `prefers-reduced-motion`.

### Materials

| Material   | Silhouette cue                          |
|------------|-----------------------------------------|
| cloth      | mid thickness, soft fabric grain        |
| hardback   | thicker, stronger edge, wider page peek |
| paperback  | thinner, flatter, shorter bias          |
| vintage    | wear overlays, desaturated dye          |
| minimal    | restrained surface, quiet ornament      |

## StoryCover

Cover-facing book object. Reuses `deriveBookPresentation` dye/material; thickness peeks on the right, page block on the left, imprint or cover image on the face. Home Continue uses catalog `StoryCard` (same as Explore/Collections), not this object.

## Vessel

Empty-slot chrome: framed ivory panel, grain, geometric motif. Used for dummy hero peeks, no-Continue, no-Latest, zero-streak. Not a dashed fake cover.

While the Room flag is on, the same component is the shared empty and error state. `mark` swaps the motif for a Set 4b partial (`mark-vessel`, `mark-lamp`, `mark-shelf`, `mark-door`, `mark-hearth`, `mark-desk`): 64 px, `aria-hidden`, token colour only. The shelf mark is empty rails. None of the marks draw a book. `tone="error"` is `role="alert"` plus one sentence and one action. Loading is `Skeleton`, and its sheen is static under reduced motion and `data-hw-fx="off"`. Flag off does not show the mark.

## EmberCore

Layered ember for Reading Streak when `streak_days > 0`. Geometry + irregular glow; heat scales with days. Zero streak uses Vessel.

## ShelfScene

Composed shelf (not a boxed panel):

- contact AO under books
- plank top (grain + edge highlight)
- plank front
- underside shadow

No back-panel “container” — the shelf sits on the page canvas. Scroll ownership stays with the section scroller.

## Performance

- Virtualize long shelves (overscan window); do not mount every spine in the DOM
- Prefer static visual complexity; no continuous shimmer
- Honor `prefers-reduced-motion` (disable lift transforms)
- Avoid deep trees and expensive filters on every spine

## Where Home and Explore paint

H3 (`frontend/src/sections/home/h3/` plus `frontend/src/shared/h3/`) and the Explore shelf wall (`frontend/src/sections/explore/shelf/`) do **not** mount `BookSpine` / `ShelfScene`. They draw procedural spine/cover DOM backed by `hw_spine_public` and reader token compositing (`--hw-rp-grad-*`, `--hw-r-*` radii). Shelf vs hero plank CSS is split: `.hw-h3 .shelf .plank` for rails, `.hw-h3 .hero.cin .xfront .plank` for the cinematic featured row.

- A story with a cover uses `hw_spine_public` on Home and the cover image on Explore.
- A story without a cover uses a cloth face (CSS colour from the slug on Home; title on a cloth block on Explore). That cloth is a fallback for a real story, not a fake book.
- H3 drops `is_dummy` cards. Empty sections render nothing.
- Genre stacks on Home are covers and cloth flats. They are not the genre-seal component and they are not drawers.

`BookSpine`, `StoryCover`, `ShelfScene`, `Vessel`, and `EmberCore` stay the shared kit for the other islands and for Storybook. Room-on recolour rules in the catalog still apply when those components mount under `html[data-hw-room="1"]`.

## Roadmap

The shared kit above is what Storybook and the other islands mount. Home’s live shelf is the H3 paint in the previous section, not `ShelfScene`.

| Kind        | Intent                                      |
|-------------|---------------------------------------------|
| badge       | Dimensional token / insignia                |
| bookmark    | Paper fold + edge shadow                    |
| manuscript  | Page depth + grain                          |

Reuse `visual/` tokens and the layer contract; do not invent one-off skins in islands.

## Storybook

`Visual/BookSpine` → Material gallery + Shelf composition. Cover, vessel, ember, and genre seal live on Home.
