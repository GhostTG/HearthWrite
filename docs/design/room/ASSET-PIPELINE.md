# HearthWrite — Asset pipeline (the reusable system for Room art)

> Status: source of truth for the generator, updated P0-09 (2026-10-12). Moved from `docs/design/room/assets/pipeline/` to `design/assets/pipeline/`. Written by Grok Bot from the working Home v2 build (`/workspace/hearthwrite-mockups/src9`, mockups in `/workspace/hearthwrite-mockups/out9`, reviewed copies in `docs/design/room/assets/home/home-v2-*.jpg`). The runner is `design/assets/pipeline/run.sh`.
> Companions: `HEARTHWRITE-DESIGN-ARCHITECTURE.md` (tokens, packs, Oct 11 principle revision), `ROLLOUT-CHECKLIST.md` (§3A asset-set gate + per-page DoD), `STORY-PAGE-SPEC.md`.

**One-line summary:** a *generator* (Python) turns **tokens + geometry + a shared filter library** into **inline SVG partials and one tokens CSS file**. Pages only ever consume the built files, and every colour in them is a CSS variable, so Day/Dusk/Night and the four packs recolour art without regenerating it. A QA gate (`./run.sh qa`) blocks any asset that is too heavy, has a hard-coded colour, animates under reduced motion, or fails contrast.

**Locked inputs (Tre):** CSS/SVG/geometric art only — Blender allowed **only** for small hero props rendered from geometry (raster, so each one needs Tre's explicit approval); Home keeps its scene and props; scene pages = Day/Dusk/Night, others = Day/Dark; packs ember/cinder/midnight/parchment recolour scenes through CSS variables; quiet chrome, content first; Cormorant Garamond headings; AA contrast.

---

## 1. Asset taxonomy and tiers

### 1.1 Tiers

| Tier | What | Format | Needs Tre approval? |
|---|---|---|---|
| **T0** | Pure CSS (gradients, borders, `color-mix`, box-shadow) | CSS in theme | no |
| **T1** | Procedural SVG, flat colour + gradients, no filters | inline SVG partial | no |
| **T2** | Procedural SVG using the **shared filter/light library** (§5): texture, rim light, foil, bloom, soft shadow | inline SVG partial + one `hw-defs` sprite per page | no |
| **T3** | **Blender hero prop**, rendered once from geometry (no painted/AI art), transparent | WebP (+AVIF), ≤ 640 px wide | **yes, per prop** (it is raster) |

Rule of thumb: start at T0, go up only when the mockup needs it. A T3 prop must have a T2/T1 fallback so the page still works if the file is missing (the Home mockup ships `home-v2-dusk-no-blender-fallback.jpg` to prove this). T3 props are positioned inside the SVG scene as `<image data-hw-prop="blender">`, tinted per pack/time by `filter: var(--hw-prop-filter)`.

### 1.2 Asset classes (what exists, tier, budget)

Budgets are enforced by `design/assets/pipeline/py/budgets.json`. "Measured" = from the Home v2 build on Oct 11.

| Class | Examples | Tier | Budget | Measured | Use when |
|---|---|---|---|---|---|
| **Covers** | procedural book cover, linen + foil + rim | T2 (`hero`/`shelf`/`thumb` variants) | shelf: ≤ 2.5 KB gzip, ≤ 8 KB raw, ≤ 12 filter refs · hero: ≤ 4 KB gzip, ≤ 12 KB raw, ≤ 16 filter refs | shelf 0.9 KB gzip avg (max 1.2), 6 KB raw max, 27 covers | story/shelf/card covers; `thumb` for lists > 12 items |
| **Spines** | varied-texture book spines, bookends, stacked books | T1–T2 | included in the scene budget | — | shelves, libraries |
| **Props** | lamp, hourglass, mantel clock, coals, door, plant, candle | T2 (SVG) / T3 (Blender) | SVG prop ≤ 6 KB gzip · raster ≤ 40 KB webp / 25 KB avif, ≤ 640 px, **max 1 raster prop per page, ≤ 40 KB total** | hourglass: **pure SVG** (Blender hourglass dropped, Tre Oct 11); bookstack 8 KB webp (AVIF ≈ 6 KB) | scene pages only. T3 only for the one prop that carries the hero: the **book stack (approved, Tre Oct 11)**, always with an SVG fallback (`flat_stack`) |
| **Scene layers** | wall, window+sky, fireplace, bookcase, desk, floor, light shafts, dust | T2 | scene partial ≤ 45 KB gzip, ≤ 450 KB raw, ≤ 70 filter refs, ≤ 3 500 elements | Home: 31.9 KB gzip, 300 KB raw, 64 refs, 2 730 elements | `scene` atmosphere pages only |
| **Textures / filters** | linen, paper, wood, stone, plaster, leather, tooth | T2 (`hw-defs`) | hw-defs ≤ 3 KB gzip, ≤ 14 KB raw | 1.6 KB gzip, 9.2 KB raw | any SVG; one copy per page |
| **Icons** | nav, controls, status | T0/T1 | ≤ 0.6 KB each, `currentColor`, 24 px grid | — | everywhere (sprite) |
| **Plaques / paper objects** | weekly-prompt note, ticket, tags (bookplate superseded on Home by the LOCKED hover-light + preview modal) | T0 + `hw-f-paper` | ≤ 1.5 KB gzip each; text stays **live HTML**, never baked into SVG | — | scene pages and cards |
| **Light effects** | lamp bloom, window shaft, fire glow, dust motes, vignette, top light | T1–T2 | part of scene budget; static only, no SMIL/CSS animation inside static art | — | scene pages; `tint-only` pages get one glow (T0 radial-gradient) |

### 1.3 What each atmosphere level may use

| Atmosphere | Allowed asset classes |
|---|---|
| `none` | T0 only (flat `--hw-pg-bg`, one glow if the page has a cover hero), icons |
| `tint-only` | T0 + a ≤ 64 px mark (T1), covers, icons, plaques |
| `scene` | everything above + scene layers, props, light effects, 1 T3 prop, ≤ 40 KB per page |

---

## 2. Repo / folder structure

Source and build output are separate. Built files are committed (the theme must serve without a build step), but are **never hand-edited**; each carries a generated-header comment and a version hash in `manifest.json`.

```
design/assets/                          # SOURCE (not shipped)
  README.md                             # caption table, plus a pointer to the mockups in docs/design/room/assets/
  pipeline/                             # generators + runner (this folder; see below)
    run.sh  README.md  .gitignore
    py/        hw_tokens.py  hw_filters.py  hw_covers.py  hw_scene.py  covers.py  geo.py  booklib.py
               build_home_v2.py  build_phone.py  render_all.py  dist_build.py
               qa_assets.py  contrast_probe.py  shot9.py  bl_post.py  budgets.json  svgo.config.mjs
    blender/   bl_common.py  bl_bookstack.py  bl_lamp.py      # bl_hourglass.py removed (hourglass is pure SVG)
    templates/ ASSET-SET-BRIEF.md  PAGE-IMPLEMENTATION-PROMPT.md  REVIEW-CHECKLIST.md
    build/     # gitignored: dist/ html/ renders/ out/
  sets/<set-id>/                        # one folder per asset set: brief + approved mockup + notes
    set1-shared-kit/  set2-covers/  set3-home-scene/  set4-<page>/

theme/assets/room/                      # BUILT (shipped; kadence-child)
  dist/
    room-tokens.css                     # generated scene tokens: :root[data-hw-room][data-hw-theme][data-hw-time]
    hw-defs.svg                         # shared filters / gradients (one include per page)
    partials/scene-home.svg  scene-login.svg  scene-library-wall.svg  scene-prompt-band.svg
    covers/<nn>-<kind>-<slug>.svg       # fixtures + the cover generator output for demo/Storybook (live covers are generated by PHP, see §3.4)
    props/bookstack.webp .avif          # the only raster prop (approved); hourglass is SVG in the scene partial
    manifest.json                       # {version, files:{raw, svgo, gzip}}
```

**Naming:** `hw-f-<name>` filters, `hw-g-<name>` gradients, `hw-c-<name>` clip paths, `hw-p-<name>` reusable paths (all in `hw-defs`); `--hw-room-*` scene tokens, `--hw-pg-*` page tokens, `--hw-spine-N`, numeric light intensities `--hw-lamp`, `--hw-fire`, … ; files `scene-<page>.svg`, `<prop>.{webp,avif}`; one asset set = one folder under `sets/`.

**Versioning:** `manifest.json.version` = first 10 hex of the SHA-1 of the built SVGs. The PHP include appends `?v=<version>` to the raster props and logs it in the PR. Bump rules: token/filter change = minor (all pages re-screenshot), geometry change = patch (that set only). Never rename an `id` once shipped; add a new one.

**Scene tokens vs page tokens (P0-10; plan §9.5 #25 and #27).** Scene tokens (`--hw-room-*`, numeric intensities such as `--hw-lamp` / `--hw-fire`, and `--hw-spine-0`…`--hw-spine-11`) are generated into `wp-content/themes/kadence-child/assets/room/dist/room-tokens.css` by `HW_DIST=<theme>/assets/room/dist bash design/assets/pipeline/run.sh tokens`. The file's header says do not edit. `manifest.json` in that folder carries a 10-hex SHA-1 of the stylesheet as `version`. Page tokens (`--hw-pg-*`) stay hand-authored in `frontend/src/tokens/room.css` and its mirror `CSS/HearthWriteRoomTokens.css`. They are not part of this generated sheet.

Selectors are `:root[data-hw-room="1"][data-hw-theme="…"][data-hw-time="…"]`. The boot puts those attributes on `<html>` and the class `hw-room` on `<body>`, so a `.hw-room[data-hw-theme][data-hw-time]` rule never matches. `kchw-hw-room-scene-tokens` is enqueued from `HearthWriteRoom.php` only when the current scene surface (`home`, `auth`, `library`, `weekly-prompt`) is enabled, with `manifest.json`'s `version` as the query string. Flag-off and non-scene pages do not request the file. There is no `.min.css` sibling; the theme's minified-asset filter serves this generated file as-is.

**Integration in the theme (for Cursor):** `hw_room_partial($name)` reads `dist/partials/<name>.svg`, caches it with `wp_cache` keyed by `manifest.json` `version`, and echoes it inline with `aria-hidden="true"`. It prints `hw-defs.svg` once per request (`svg[data-hw-defs]`). Both no-op unless `hw_room_ui_enabled()` is true. Scene variables resolve from the `<html>` attributes above. React mounts the same sprite through `RoomDefs`. Page tokens stay `kchw-hw-room-tokens` (`HearthWriteRoomTokens.css`).

---

## 3. Generator workflow (exact commands)

All commands run from `design/assets/pipeline/`. `./run.sh` has no `make` dependency. Output goes to `build/` (gitignored). Tokens, `qa-budget` and `python3 py/dist_build.py --no-svgo` need Python 3.10 or newer and nothing else. `HW_FONTS` and `BLENDER` are environment-only: render targets error when `HW_FONTS` is unset, and Blender targets error when `BLENDER` is unset. `run.sh` pins `SVGO` to `npx --yes svgo@3.3.5` (latest SVGO 3; the config uses the SVGO 3 `preset-default` override API). Screenshot QA reads `HW_CHROME`, defaulting to `/usr/bin/google-chrome`.

```bash
cd design/assets/pipeline
./run.sh setup        # mkdirs, copies the 7 font files (HW_FONTS=…/fonts) into build/html/fonts
./run.sh tokens       # python3 py/hw_tokens.py -> $HW_DIST/room-tokens.css + manifest.json   (Time × Pack variables)
./run.sh kit          # tokens + hw-defs + scene partial + 27 covers -> svgo -> manifest.json   (~12 s)
./run.sh blender      # Blender 4.5 Cycles -> transparent PNG -> bl_post.py -> webp + avif       (SMP=160 default; SMP=24 for look-dev)
./run.sh mockups      # builds every Home v2 page variant and screenshots it with Chrome        (~25 s)
./run.sh qa           # budgets, svgo pixel diff, raster budget, perf, contrast × 3 times + 3 packs
./run.sh all          # kit + mockups + qa   (measured 78 s with SMP=40, Blender included)
```

### 3.1 SVG path (T1/T2)

1. **Tokens:** `./run.sh tokens` writes `$HW_DIST/room-tokens.css` (12 blocks = 3 times × 4 packs; gzip under 9,000 B) and `manifest.json`. A relative `HW_DIST` is resolved from the caller's working directory. `python3 py/hw_tokens.py` with `HW_DIST` unset still writes `py/room-tokens.css` for mockup builds.
2. **Shared defs:** `hw_filters.hw_defs()` returns one `<svg class="hw-defs">` with every filter/gradient (§5).
3. **Geometry:** `hw_scene.desktop_scene()` / `hw_covers.enhanced(kind, id, title, author, palette, tier)` emit SVG strings that reference only `var(--hw-*)`, `color-mix(in srgb, var(--hw-…) NN%, …)` and `url(#hw-f-*)`.
4. **Optimise:** `dist_build.py` runs `$SVGO --config py/svgo.config.mjs in.svg -o out.min.svg`. `run.sh` sets `SVGO` to `npx --yes svgo@3.3.5`. The config keeps `id`s, `var()`/`color-mix()` and explicit width/height (the default preset strips them). `qa diff` proves the minified scene renders within 0.008 % of the raw one (limit 0.3 %).
5. **Assemble:** inline as a partial (scene, covers) or as one sprite (`hw-defs.svg`, icons). Never `<img src=x.svg>` for anything that needs CSS variables (variables do not cross the `<img>` boundary).

Inkscape is for one-off geometry (boolean path ops for silhouettes, `object-to-path` for text outlines); output goes back through the Python generator as path data, never as a hand-edited dist file:
```bash
NO_AT_BRIDGE=1 inkscape in.svg --actions="select-all:all;object-to-path;export-filename:out.svg;export-do"
```
`resvg` (Node) is for non-filter previews/thumbnails only; **it does not match Chrome for lighting filters**, so Chrome is the reference renderer for every QA screenshot.

### 3.2 Blender path (T3, hero props only)

```bash
OUT=$PWD/build/renders/bookstack.png SMP=160 "$BLENDER" -b -P blender/bl_bookstack.py
python3 py/bl_post.py build/renders/bookstack.png build/html/blender/bookstack 640   # trim alpha, ≤640 px, writes .webp + .avif
```
- Use **Blender 4.5 portable** (OIDN denoise works); the apt 4.3 build crashes on denoise.
- Geometry only (lathes, extrusions, bevels, procedural materials). No image textures, no painted art. Transparent background (`film_transparent`), neutral-warm world light, exposure ≈ −0.9 so the PNG is a *mid-tone prop* that the page lights via `--hw-prop-filter` (brightness/saturate/hue-rotate per time & pack).
- `look-dev`: `SMP=24` ≈ seconds; final: `SMP=160` ≈ 1–2 min per prop on this box (book test: 50 s at 1200² / 160 spp).
- Output must pass `./run.sh qa-raster` (1 prop, ≤ 40 KB per page; also ≤ 25 KB avif and ≤ 640 px wide). The page markup uses `<image href="…webp">` with the SVG shadow ellipse underneath; AVIF via `<picture>` when the prop is outside the SVG.

### 3.3 Mockup build (not shipped)

`build_home_v2.py <day|dusk|night> <pack> <desktop|phone|hero> [svg|blender]` → one self-contained HTML; `shot9.py page.html out.png [width] [scale]` → Chrome screenshot with fonts verified. `render_all.py` produces the five Home v2 deliverables.

### 3.4 Covers in production

The generator in `py/covers.py` + `hw_covers.py` is the reference implementation. In production the cover must be produced from live story data (`hw_cover_palette`, title, author). **DECIDED (Tre, Oct 11): port `covers.py` + `hw_covers.py` to PHP** (~2 days, exact same output, server-cached per story, regenerated when the palette changes). Not chosen: publish-time Node/Python render into story meta. Until the port lands, covers in PRs are the static fixtures.

---

## 4. Palette / tokens contract

**Assets never contain colours they did not get from a variable.** Three sources feed them:

| Layer | Variables | Set by | Scope |
|---|---|---|---|
| **Time of day** (Day/Dusk/Night; non-scene pages: Day/Dark) | `--hw-room-sky0..3`, `hill0..2`, `wall-a/b`, `wood`, `wood-hi`, `stone-a/b`, `floor-a/b`, `desk-*`, `glow`, `shaft-col`, `haze`, `paper`, `lamp-hi/mid` + **intensities** `--hw-lamp`, `--hw-fire`, `--hw-shaft`, `--hw-stars`, `--hw-moon`, `--hw-sun`, `--hw-vig`, `--hw-vig-o`, `--hw-topf-o`, `--hw-haze-o`, `--hw-motes`, `--hw-glass-a/b`, `--hw-pat-o`, `--hw-spmix` | `data-hw-time` on `<html>` (`:root`), with `data-hw-room="1"` | scene |
| **Pack seed** (ember/cinder/midnight/parchment) | the same `--hw-room-*` names, **recomputed in OKLCH** from per-pack seeds (hue, chroma multiplier, lightness multiplier per colour kind: structure / light / sky / paper) + `--hw-room-flame-0..4`, `--hw-room-fg0/1`, `--hw-spine-0..11`, `--hw-prop-filter` | `data-hw-theme` on `<html>` (`:root`). `body` carries class `hw-room` and is not the token selector | scene |
| **Page / story** | `--hw-pg-bg`, `--hw-pg-tint`, `--hw-pg-accent`, `--hw-pg-text` (+ derived) per `STORY-PAGE-SPEC.md` §4.3 | page palette provider (S1.5) | page |
| **Text/chrome on scene pages** | `--hw-room-ink / ink2 / ink3 / accent / accent-ink / cta / page` | tokens generator, verified ≥ 4.5:1 | Home etc. |

- **Source of truth:** `py/hw_tokens.py` (`TIME`, `PACKS`, `recolor()`, `block()`); its output `room-tokens.css` is generated, never hand-edited. Hex values exist **only** in that file (and in the neutral allow-list, below).
- **Why OKLCH:** a pack changes hue/chroma while keeping each colour's lightness, so parchment/cinder/midnight keep the same contrast hierarchy as ember without per-pack hand-tuning. Per-pack lightness tweaks (e.g. parchment `×1.8`) live in the seed.
- **Scene markup rule:** `fill="var(--hw-room-wall-a)"`, or for blends `color-mix(in srgb, var(--hw-room-wood) 60%, var(--hw-room-near))`. Intensities go through `opacity="var(--hw-lamp)"`/`style="opacity:var(--hw-fire)"`. Verified working in Chrome; **Safari/Firefox must be smoke-tested before Phase 1B** (`color-mix()` ≥ Safari 16.2, Firefox 113).
- **Per-story cover palette:** today the generator bakes a story's 3–5 colours as literals *inside that cover* (covers are art and may carry their own palette; allow-list rule in §6). **Set 2 target:** covers read `var(--cv-0..4, <fallback>)` so one cover SVG recolours per story and the story page's `--hw-pg-*` is computed from the same five values (clamped for contrast per `STORY-PAGE-SPEC.md` §4.3a).
- **Allowed literal hex in scene/cover partials** (`budgets.json → allowed_literal_hex`): black/white primitives, celestial bodies (moon/sun), paper-object chrome and gold foil. Everything else must be a variable. The QA gate fails on any other hex.
- **Contrast:** text sits in HTML (never in the SVG). `contrast_probe.py` renders the page with text made transparent, measures the worst background luminance under each `[data-probe]` element, and compares to the text colour. Gate: ≥ 4.5:1 body, ≥ 3:1 large text. Current Home v2: min 4.68 (ember Day/Dusk/Night), 4.85 cinder, 4.85 midnight, 4.85 parchment (after the parchment `ink2` was lightened from `#e0d2b0` to `#efe4c6`; before it the hero subtitle measured 4.19). The probe treats text ≥ 24 px as large (3:1 floor); **our own rule is 4.5:1 for everything except true display headings**, so review any value between 3 and 4.5 manually.

---

## 5. Shared filter / light library (`hw-defs`)

Defined once in `py/hw_filters.py`, included **once per page** (`hw-defs.svg`, 1.6 KB gzip). All use `color-interpolation-filters="sRGB"`; colour comes from blend modes against the element's CSS-variable fill, so the filters themselves are colour-neutral.

| id | Kind | What it does | Typical use | Cost |
|---|---|---|---|---|
| `hw-f-linen` / `hw-f-linen-spec` | material | crossed fractal noise → diffuse (or specular) lighting = woven cloth | cover boards (soft-light, 70 %) | medium |
| `hw-f-tooth` | material | fine grey grain | paper/cover tooth (overlay 28 %) | low |
| `hw-f-paper` | material | fibrous paper grain | notes, bookplates, page surfaces | low |
| `hw-f-wood` | material | stretched noise + lighting + grain mask | desk, shelves, mantel | medium |
| `hw-f-stone` | material | low-frequency noise + strong diffuse | fireplace, hearth | medium |
| `hw-f-plaster` | material | very soft diffuse | walls | low |
| `hw-f-leather` | material | pebbled noise lighting | spines, bindings | medium |
| `hw-f-rim` / `hw-f-rim-fine` | edge light | blurred alpha → specular → clipped to shape = bevel highlight (`-fine` for ≤ 100 px objects: it stops "white paper border" on shelf covers) | cover/object edges | medium |
| `hw-f-foil` (+ `hw-g-foil`, `hw-g-foil2`) | metal | noise-modulated gold gradient | cover titles, plaques | medium |
| `hw-f-emboss` | edge | inner shadow/highlight | stamped marks | low |
| `hw-f-blur1/2/4/8/16/30/50` | atmosphere | Gaussian blur at fixed radii (use one `<g filter>` around many layers instead of one per layer) | glows, haze, shadows | scales with area |
| `hw-f-bloom` | light | blur + screen add | lamp/fire halo | medium |
| `hw-f-soft-shadow` / `hw-f-contact-shadow` | shadow | offset blurred alpha, tight vs wide | props on surfaces | low |
| `hw-f-flame-wobble` | effect | small displacement | flame silhouette (static frame) | low |
| `hw-g-spine`, `hw-g-vig`, `hw-g-key`, `hw-g-sweep`, `hw-g-roundx`, `hw-g-shade-down` | gradients | spine roundness, vignette, key-light, sheen sweep, cylinder shade, top-down shade | covers, spines, scene | free |
| `hw-c-board`, `hw-p-board` | geometry | cover board rounded rect (clip + reusable path) | covers | free |

**Light model (all scene art follows it):** key light upper-left (window / lamp), fire from below-left, cool rim light from the window at Dusk/Night. Spill from lamp/window/fire is a screen-blended radial gradient whose opacity is the `--hw-lamp` / `--hw-shaft` / `--hw-fire` variable, so it appears and dims with time of day. Dust motes are static dots at `--hw-motes` opacity.

**Adding a filter:** put it in `FILTERS`, document it in this table, add a QA fixture (a rect using it in `qa diff`), and note its cost class. Rule: **no filter on an area > 600 × 600 px unless it is a blur on a flat shape**; combine layers under one filtered `<g>` rather than filtering each (that change alone cut Home from 79 to 64 filter refs).

---

## 6. QA gate for assets

Run `./run.sh qa` (exit code 1 on any failure; wire into CI). It chains:

| Check | Command | Pass condition | Home v2 result |
|---|---|---|---|
| Size / filters / elements | `qa_assets.py budget` | per-class limits from `budgets.json` (gzip, raw, filter refs, elements) | scene 31.9 KB gzip (≤ 45), 64 refs (≤ 70), 2 730 elements (≤ 3 500); defs 1.6 KB; covers max 1.2 KB gzip |
| **No hex** | same | zero literal hex outside the allow-list; ≥ 200 `var(--hw-*)` refs in a scene | 0 literals; 3 832 var refs |
| **No animation in static art** | same | no `<animate>` / CSS animation in partials | pass |
| svgo safety | `qa_assets.py diff` | svgo'd render within 0.3 % mean pixel diff of raw | 0.008 % |
| Raster budget | `qa_assets.py raster` | 1 prop, ≤ 40 KB per page (≤ 40 KB webp, ≤ 25 KB avif, ≤ 640 px) | 25 KB total, 2 props (measured before the 1-prop limit; the book stack is the only approved prop) |
| Page perf | `qa_assets.py perf page.html` | LCP ≤ 2.5 s, DOM nodes ≤ 5 000, filtered elements ≤ 200, **0 running animations under `prefers-reduced-motion`** | LCP 0.35 s (file://, indicative), **4 734 nodes, 178 filtered elements** (near the limit, see risks), 0 animations |
| Contrast | `contrast_probe.py page.html [w] [--min 4.5]` | worst-case contrast of every `[data-probe]` text vs the rendered background ≥ min | 4.68 / 4.85 / 4.85 / 4.85 (ember / cinder / midnight / parchment) |

**Perf notes:** SVG filters are rasterised by the browser; cost scales with filtered *area*, so (a) hero covers get the full stack, shelf covers a reduced stack (`tier='shelf'` drops tooth/sheen/sweep), thumbnails only weave + vignette; (b) Home's lower shelf rows should use `content-visibility:auto; contain-intrinsic-size` so they are not painted until scrolled near (not yet implemented or measured; the LCP above is a desktop-headless file:// number, so **measure on real hardware**); (c) in `prefers-reduced-motion` / `prefers-reduced-transparency` / save-data, drop `hw-f-bloom` and `mix-blend` layers to the flat fallback.

**Real-device gate (not automated):** Tre smokes Home on his phone (390) and on a mid-range Android before an asset set is called done. **Lighthouse mobile ≥ 80 and ≤ 5 points worse than legacy** (checklist §5) is measured on `develop` staging, not file://.

**Review checklist** (copy into the PR: `design/assets/pipeline/templates/REVIEW-CHECKLIST.md`): look (reads as the mockup at 100 % and 50 %, consistent light, no hard rims, ≥ 3 depth layers, nothing busier than the approved mockup) · tokens (no hex, recolours in all packs, time modes pass) · perf (budgets, filter limits) · a11y (decorative `aria-hidden`, text ≥ 4.5:1, reduced-motion static, forced-colors fallback) · raster (Tre approved, size limits, page works without it).

---

## 7. Per-page application workflow

For every page R1…R36 in `ROLLOUT-CHECKLIST.md`. Who does what: **G** = Grok Bot (mockups, specs, asset generators, QA runs, screenshot review) · **C** = Cursor cloud agent / Code N Dev (theme PHP/CSS/JS implementation, one PR per page) · **T** = Tre (decisions, sign-off, device smoke).

| # | Step | Output | Who | `none` page | `tint-only` page | `scene` page |
|---|---|---|---|---|---|---|
| 1 | **Mockup** (skip for PATTERN-DERIVED pages) | PNGs at 1440 + phone 390@2×, states; Day + Dark (scene: Day/Dusk/Night + 3 packs) | G (+T review) | 1–2 h | 2–3 h | 4–8 h (a full re-light is the cost) |
| 2 | **Lock** | sign-off recorded in tracker (`Mockup locked`) | T | 10 min | 10 min | 20 min |
| 3 | **Spec** | `docs/design/room/<PAGE>-SPEC.md`: layout, variable contract, states, DoD, mapping to existing files | G | 1–2 h | 1–2 h | 2–3 h |
| 4 | **Assets** | new asset set (only if the page needs art not in a built set): brief → generator → `./run.sh all` → built files in `theme/assets/room/dist` | G | — | 0–1 h (reuse) | 3–8 h per new scene partial; 0.5 h per new T3 prop (+ Tre approval) |
| 5 | **Implementation prompt** | filled `PAGE-IMPLEMENTATION-PROMPT.md` with the spec, mockup, built assets, atmosphere level, DoD | G | 20 min | 20 min | 30 min |
| 6 | **Implement** | PR on `develop` behind the `hw-room` flag | C (~1 mid-tier cloud agent run + 1–2 fix rounds) | 0.5–2 d | 1–3 d | 2–5 d |
| 7 | **Verify** | Playwright matrix screenshots (G0.7 harness) vs mockup, contrast probe, axe, `./run.sh qa` if assets changed, flag-off zero diff; written diff list | G (+C fixes) | 1 h | 1–2 h | 2–3 h |
| 8 | **Smoke + sign-off** | phone + desktop on `develop`; tracker → `Smoked` | T | 15 min | 20 min | 30 min |

Totals per page (calendar, one page in flight): `none` ≈ 1–3 days, `tint-only` ≈ 2–4 days, `scene` ≈ 4–8 days (Home is the XL: new scene kit S1.9 + shelves, plan 2 weeks). Grok Bot's own hands-on time per page is ~3–6 h for `none`/`tint-only` and ~10–18 h for a new `scene`. These are estimates, not measurements, except step 4/7 tooling times (`./run.sh kit` 12 s, `mockups` 25 s, `qa` ~35 s, Blender 1–2 min/prop).

**Parallelism:** while C implements page N, G does steps 1–5 for page N+1. Never have two scene pages' asset sets in flight at once (they share the scene kit).

**Per-page definition of "assets done":** the page's §5 DoD items on atmosphere, tokens, contrast, perf and screenshots are ticked, and `./run.sh qa` is green on the commit that changes any asset.

---

## 8. Prioritised build order of asset sets

Gate: no page PR may consume an asset set that is not `Built + QA green + Tre-approved` (new ROLLOUT-CHECKLIST §3A).

### Set 1 — Shared kit *(unblocks every page; ~2–3 days of Grok Bot time)*
- [ ] Tokens generator promoted from mockup: `room-tokens.css` for the full 4 packs × (Day/Dusk/Night) with `--hw-pg-*` mapping (S1.5)
- [x] `hw-defs` library finalised: materials, rim/foil/bloom/shadow, gradients (this doc §5) + fixtures (P1A-01). The sprite carries `data-hw-defs="1"`.
- [x] Paper-object kit: note, ticket, tag (bookplate optional; superseded on Home) (T0 + `hw-f-paper`), text live HTML (P1A-01, `partials/paper-*.svg`)
- [ ] Buttons / chips / tabs visuals for `none`/`tint-only` pages (T0, no filters) — specified with S1.3 (P1A-03)
- [x] Icons: nav, controls and status stay in `hw_icon()` and `frontend/src/primitives/iconPaths.ts` (`currentColor`, 24 px grid). No second icon sprite (P1A-01).
- [ ] Light effects: lamp bloom, window shaft, vignette, dust motes as reusable partial snippets
- [ ] QA gate wired to CI; `budgets.json` reviewed by Tre
- **Exit:** `./run.sh qa` green; Storybook/fixture page shows each piece in 4 packs × Day/Dark.

### Set 2 — Covers + spines *(needed by Home, Story, Explore, Library, Collections; ~2 days + PHP port)*
- [ ] Cover generator hardened: 3 tiers (`hero`/`shelf`/`thumb`), variables `--cv-0..4` instead of baked palette
- [ ] 12 cover kinds (kinds in `covers.py`) + monogram/fallback cover for stories without art; typography fits 1–3 line titles, long names
- [ ] Spine kit: textures (leather/linen/paper), bands, labels, bookends, stacks; pack-recolourable via `--hw-spine-N`
- [ ] Implement the production path: **PHP port of the cover generator (decided, §3.4)**
- [ ] Fixture set: greyscale cover, very bright, very dark, no cover, 3-line title (G0.7 fixtures)
- **Exit:** a story's cover renders identically in PHP output and in the mockup generator (pixel diff < 0.3 %).

### Set 3 — Home scene *(R3 + S1.9 scene kit; ~1–1.5 weeks)*
- [x] Prototype built and QA-green: `scene-home.svg` (31.9 KB gzip), tokens for 12 renders, 1 Blender prop (book stack; hourglass is SVG) (this doc's mockups)
- [ ] Tre signs off Home v2 Day/Dusk/Night + pack proof (this deliverable) (Blender book stack approved, hourglass dropped: Tre Oct 11)
- [x] Split the scene into reusable **kit layers**: wall, floor, window+shaft, shelf, fire, desk, lamp, hourglass, dust, foreground (P1A-14). Incense and the corner plant stay inside the hourglass and foreground layers. Login/Library/Prompt call the same functions with their own geometry.
- [ ] Perf pass (decided): shelf rows 2–3 render lazily (`content-visibility`) with the cheaper `thumb`/`shelf` cover tier; measure, filter budget ≤ 160 on real devices
- [x] Phone scene (390) built from the same layers (not a crop) (P1A-14, `scene-home-phone.svg`)
- **Exit:** 12 renders (3 times × 4 packs) pass contrast ≥ 4.5:1; reduced-motion fallback; Tre smoke.

### Set 4 — Per-page atmosphere assets, by atmosphere level *(only after Sets 1–3)*
Order follows the rollout order, cheapest first:
- [ ] **4a `none` pages** (Story, Reader body, Feed, Messages, Notifications, Studio, Settings…): no asset set — T0 page tint + glow from S1.5. *Cost: 0.*
- [x] **4b `tint-only` marks** (P1A-11): six ≤ 64 px T1 partials (`mark-vessel`, `mark-lamp`, `mark-shelf`, `mark-door`, `mark-hearth`, `mark-desk`). `mark-shelf` is the empty hairline shelf. `mark-hearth` is the cold coals mark. Page adoption stays with P1B-18, P3-07 and P4-19.
- [ ] **4c `scene` pages, reusing Set 3 layers:** Login threshold (door + warm light, one screen tall) → Library shelf wall → Weekly Prompt desk band (window + small hourglass top-right). *~2–3 days each; no new T3 props unless approved.*
- [ ] **4d** optional seasonal / cosmetic scene accents (post-launch)

---

## 9. Risks and open questions for Tre

**Risks (so far):**
1. **Home render cost.** The enhanced Home has 4 734 DOM nodes and 178 filtered elements — inside the budgets I set (5 000 / 200) but not by much; low-end phones may struggle. Mitigation is listed in Set 3 (lazy shelves, `thumb` tier for rows ≥ 2, flat fallbacks); needs a real-device test.
2. **`color-mix()` + CSS variables inside SVG** work in current Chrome (verified); Safari/Firefox are untested here. **Decided (Tre, Oct 11): support floor Safari 16.2+ / Firefox 113+, no precomputed fallback block.** Graceful degradation: on older browsers an unsupported `color-mix()` makes that declaration invalid and the property falls back to its inherited/initial value, so some scene tints and glass/tint surfaces lose their colour blending (plain tokens still apply); text colours use plain `var(--hw-*)` tokens and stay legible. Declare the floor in browserslist/docs and test one older Safari at the end of Phase 1A.
3. **Contrast margins are thin everywhere** (min 4.68–4.85 against the 4.5 floor). Any change to wall or glow tokens must re-run `./run.sh qa`; the small "This week" label is the tightest probe (4.60 in parchment).
4. **Covers must exist in PHP/production**, not just in Python (§3.4). Until decided, the scene looks good in mockups but the cover generator is a dependency outside the theme.
5. **File-based QA is indicative.** LCP and perf numbers are headless on this box over `file://`; they do not replace Lighthouse on staging.

**Open questions for Tre:** none remain for this document.
1. **Blender props** — **RESOLVED (Tre, Oct 11):** the **hourglass raster is dropped** (pure SVG, redrawn with a flat base plate on the sill, contact line, soft shadow and reflection); the **Blender book stack is approved** (recommended option) and keeps an SVG fallback.
2. **Is Home v2 the look?** Final visual sign-off on the re-render is tracked in `ROLLOUT-CHECKLIST.md` (sign-offs list), not as an asset question.
3. **Cover production path** — **RESOLVED (Tre, Oct 11):** port to PHP.
4. **`color-mix()` floor** — **RESOLVED (Tre, Oct 11):** Safari 16.2+ / Firefox 113+, no precomputed fallback; graceful degradation documented in Risk 2.
5. **Shelf rows below the fold** — **RESOLVED (Tre, Oct 11):** rows 2–3 render lazily (`content-visibility`) with the cheaper cover tier.

## Scene layering rule (added Oct 11)
Floor detail (grid lines, wood grain, rug) is drawn once, directly after the base floor and **before** anything that stands on it (bookcase, fireplace + hearth slab, desk, props). Never draw floor lines after objects. Objects that sit on the floor get a slab/foot with a front-edge highlight and a blurred contact shadow (see `hearth slab` in `hw_scene.py`). Check at Day/Dusk/Night, phone and all packs with a zoom crop of the hearth base.

## Shelf interaction assets (LOCKED Oct 11)
Hover/focus = brass picture-light fixture + light cone (SVG, T0, one gradient, no filter) + sibling dim; click = **story preview modal** (dialog ≥ 721 px, bottom sheet ≤ 720 px) with the cover on a lit ledge (hero-tier cover, `hw-f-rim`, brass/wood tokens only). No First-lines strip; actions are Read / Continue, Add to shelf, **Follow**, Share. Generator: `design/assets/pipeline/py/build_modal.py` + `render_modal.py` (`./run.sh modal`); mockups `modal-dusk/day/phone-dusk`, `shelf-hover-dusk`. Spec: `SHELF-DETAIL-OPTIONS.md` § MODAL-SPEC. Budget: the modal is rendered on demand (one hero cover, one `backdrop-filter` scrim); nothing is added to the shelf's initial weight.
