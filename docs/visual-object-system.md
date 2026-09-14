# Hearthwrite visual object system

Procedural 2.5D object rendering for the Vite frontend. Physical metaphors (books, shelves, and later embers / badges / bookmarks) are composed from **layers**, not flat UI rectangles with gradients.

Related: [`frontend-architecture.md`](frontend-architecture.md), [`frontend-catalog.md`](frontend-catalog.md), [`art-direction.md`](art-direction.md).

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
  ShelfScene.tsx        composed shelf chrome
  book-spine.css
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

One interactive root + layered spans (shadow, body, pages, highlight, ornament, imprint). Binding / bevel use `::before` / `::after` on the body.

Genre icons can sit on the spine foot via `genreIconSrc` (homepage Story shelf restores genre marks). Hover lift and sort `left` transitions are enabled; honor `prefers-reduced-motion`.

### Materials

| Material   | Silhouette cue                          |
|------------|-----------------------------------------|
| cloth      | mid thickness, soft fabric grain        |
| hardback   | thicker, stronger edge, wider page peek |
| paperback  | thinner, flatter, shorter bias          |
| vintage    | wear overlays, desaturated dye          |
| minimal    | restrained surface, quiet ornament      |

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

## Roadmap (not in this POC)

| Kind        | Intent                                      |
|-------------|---------------------------------------------|
| book-cover  | Cover-facing `StoryBook` migration          |
| ember       | Layered core + irregular glow               |
| badge       | Dimensional token / insignia                |
| bookmark    | Paper fold + edge shadow                    |
| manuscript  | Page depth + grain                          |

Reuse `visual/` tokens and the layer contract; do not invent one-off skins in islands.

## Storybook

`Visual/BookSpine` → Material gallery + Shelf composition.
