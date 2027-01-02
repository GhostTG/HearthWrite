# HearthWrite Atlas — Master Development Roadmap

**Status:** Launch Atlas + Story Manager Master Plan + Full Sequential Atlas Upgrades (A → B → C) shipped on `develop`:
- **Upgrade A (Cartographic Realism & Worker Engine):** Off-main-thread 50k-droplet Web Worker erosion (`worldWorker.ts`, `worldWorkerClient.ts`), organic domain-warped biome transitions, hand-inked vector stamp library (`worldStamps.ts`: peaks, volcanoes, mesas, pine/broadleaf/palm/deadwood, swamps, citadels, ruins, ports, lighthouses), and curved cartography typography (`worldTypography.ts` + SVG `<textPath>` arc-curve slider on map labels).
- **Upgrade B (Author Brushes & Border Snap):** Interactive drag-scatter Stamp Brush (`worldSculpt.ts`, `AtlasSurface.tsx`), Terrain Eyedropper, Biome Airbrush, Coastline/River/Ridge Smart Political Border Snap (`snapVertexToGeography`), and full Undo/Redo stack.
- **Upgrade C (Manuscript Intelligence & Reader Integration):** 1-Click `Promote to Story Bible` in `PinInspector.tsx`, multi-scale Child Map drill-down, Live Spoiler-Safe Reader Atlas on Story Page, and inline chapter-gated `Atlas` sheet directly inside the Chapter Reader dock (`HearthWriteReaderChrome.php`).
- **Upgrade D (Level 4 Pure-Code 2D Atlas Overhaul — Dec 2026):** 100% pure-code Canvas 2D + WebGL2 normal-mapped lighting (`atlasLevel4Compositor.ts`, `atlasWebGL2Lighting.ts`, `atlasAutoTile.ts`), 280 upgraded 3/4 procedural assets (7 categories × 40 in `tier3Assets/`), unified height-splatted Environment & Cavern renderer (`environmentSim.ts`, `renderEnvironment.ts`), wall-contained 3/4 Floorplan interiors (`floorplanSim.ts`, `renderFloorplan.ts`), RimWorld-tier 3/4 City & Settlement renderer with continuous Voronoi cobbles and quay-anchored piers (`renderCity.ts`), terrain-harmonized stylized World relief (`renderWorld.ts`), and depth-sorted low-angle 3/4 cinematic Solar System orrery (`renderGenres.ts`).
- **Upgrade E (3D Solar System & Planetary Globe GLSL + HDR Bloom Overhaul — Dec 2026):** Lightweight 4-mip selective HDR bloom + ACES tone-mapping composer (`three/spaceBloom.ts`), shared 100% pure-code GLSL procedural space kit (`three/spaceShaders.ts`), procedural nebula/Milky Way/multi-spectral star skybox, 8 GPU procedural planet archetypes (`terran`, `ecumenopolis`, `arid`, `oceanic`, `volcanic`, `ice`, `gas`, `rock`) with analytical 3D heightfield normal mapping, ocean specular glint, terminator-gated HDR night city webs & magma rifts, altitude cloud shadow projection, sun-directional Rayleigh/Mie atmosphere halos, analytical two-way planet/ring shadows, cratered normal-mapped moons, 3D orbital ring stations + space elevator tethers + Fantasy rotating brass celestial astrolabes (`three/buildThreePlanet.ts`), full 3D style parity (`standard`, `binary` with tidal plasma bridge, `singularity` relativistic Black Hole with Doppler-beamed accretion disk/lensing arches/polar jets, `frontier` 3D Jump Gates) + boiling convective plasma stars with 3D prominence loops & 720-rock instanced displaced asteroid belts (`three/buildThreeOrbital.ts`), interactive Sun Elevation + Sun Azimuth terminator controls (`Atlas3DCanvas.tsx`), and lazy extraction of 3D builder ops (`three/buildThreeBuilderOps.ts`, cutting `reader-atlas` first-load JS by ~147 KB gzipped).
- **Upgrade F (Waves 0–3 Atlas Full-Stack Ceiling Pass — Jan 2027):** Comprehensive 4-wave upgrade across sprites, 2D, 3D, UX, and PHP backend: (1) v4.5 crisp-studio sprite bible unification across all 3,859 sprites (`unify-atlas-sprite-bible.py` & `repack-pixel-atlases.py`: 276→0 baked drop shadows, 276→0 soft-3D Gen B renders, 57 genre-authentic road/lava/bridge/crystal/evergreen repaints, 96k→0 ghost pixels, normalized `[0..1]` anchors & `shadowKind`, exact `0.50×` crisp mobile sheets `< 497 KB`, and 28 same-genre sprite rewires + 4 broken brush fixes); (2) organic 9-morphology 2D pixel cities (`pixelTileMapCityLayout.ts`) unified 1:1 with `atlasPresetExtract.ts` & `clear_zone`, Painter's wall↔sprite Y-sort, linearized sRGB pixel-crisp WebGL2 lighting + live point emitters on Cities/Env/Caverns, DPR-scaled pooled Floorplans, scaled World erosion + unified lake↔river Priority-Flood + pooled zero-GC sculpt buffers + dual-lane fast/hi-res workers, and ~15k LOC dead/eager code purge (`tier3Assets` lazy fallback + tree-shaken `three-vendor`); (3) standalone unscoped `atlas-3d.css` fixing Reader 3D layout, recoverable WebGL context loss, spherical `(lat, lon)` globe pins/geodesic routes/regions + horizon occlusion, MSAA + 3-tap tangent normals + Rayleigh/Mie scattering, animated Keplerian orrery, interactive `THREE.Raycaster` 3D pin authoring, GPU quality tiering, lazy 5-genre 3D PBR (`atlasPbrTextures.ts` / `buildThreeCity.ts`), and all 9 missing 3D builder ops; (4) bounded 50-step Undo/Redo + queued saves, `<768px` mobile Edit drawers, server-side pack update enforcement + idempotent prorated Embers spend + SQL-transactional batch save + cached/rate-limited Reader AJAX, `Reveal at chapter` + `[[map:slug]]` Chapter Editor inserter, travel-time continuity warnings, parent→child geo inheritance, keyframed region border morphing, live procedural `ShowOnMap` previews, and true vector **SVG export** (`atlasExportSvg.ts`) + async 4K PNG / `__hwCapture3D` WebGL snapshot export.
- **Upgrade G (Visual-First Wall Kits, Edge-Preserving Sprite Polish & 2D City Art Direction — Jan 2027):** Visual-first pass verified live in Playwright across all 5 city genres (`contemporary`, `fantasy`, `historical`, `scifi`, `postApoc`): (1) built 24 new lossless modular wall & welded corner sprites (`tools/hw-build-genre-wall-kits.mjs` + `repack-pixel-atlases.py --inject`, bringing total atlas inventory to **3,883 sprites**): `historical` dressed limestone & red-brick bastions (`h15-bastion-wall-*`/`corner-*`), `scifi` armored titanium & glowing cyan hard-light shield walls (`s15-energy-wall-*`/`corner-*`, enabled on Sci-Fi fortresses via `allowMedievalWalls`), and `postApoc` corrugated scrap/barbed-wire walls & watchtowers (`p15-scrap-wall-*`/`corner-*`), wired via data-driven `MODULAR_WALL_KITS` in `pixelTileMapAutoTile.ts`; (2) restored all 12 Wave-3-mangled sprites (`p20`, `p22`, `p24`, `i70`, 8 `d101*`) from `3a32393ab` and executed edge-preserving 1px/2px salt-and-pepper despeckle (`frontend/scripts/clean-atlas-sprites.py`, `363,669` speckle pixels removed across `3,265` hero sprites with line/silhouette/LED guards and `0` semi-alpha residuals); (3) eliminated runtime fractional nearest-neighbor pixel shredding (`CRISP_PIXEL_SCALE_THRESHOLD: 0.5 → 0.95`), added genre-authentic urban lot dressing (parking lots with stall lines, landscaped fenced yards, plazas, cobble courtyards, sci-fi deck pads, smooth waterfront promenades), enforced a `<= 4`-tile duplicate building exclusion radius, locked grid buildings strictly orthogonal (zero 45° rotated buildings), aligned vehicles to lanes with zero intersection spawns, and added genre-native bridge decks (`drawGenreBridgeTile`).
**North Star:** Build the single best map creation and spatial storytelling suite for fiction authors — surpassing Azgaar's (simulation), Watabou's (organic cities), and Wonderdraft (illustrated craft), while leveraging HearthWrite's unique unfair advantage: **native bidirectional integration with the manuscript, Story Bible, timeline, and live reader experience.**

---

## Launch Baseline (Shipped on `develop`)

HearthWrite owns 100% of its pure-TypeScript procedural cartography & authoring stack with zero third-party map library or iframe dependencies:
- **Regional World engine:** `frontend/src/sections/story-manager/views/atlas/worldSim.ts`, `worldErosion.ts`, `worldSculpt.ts`, `renderWorld.ts`, `worldSim.test.ts` (recursive domain-warped tectonic fractals, 12k-droplet hydraulic erosion, priority-flood inland lakes, 4 themes, 60fps fractal sculpting with Terrain Eyedropper & fine river brush, guarded by 48-map automated geometry invariants).
- **City engine:** `frontend/src/sections/story-manager/views/atlas/voronoi.ts` + `renderCity.ts` (4 regional palettes, wide scale/density variance, rotated asymmetric urban footprints, `River Port`, `Walled Old Town`, `Coastal Bay`, `Crossroads Town`, `Canal City`).
- **Cave & Solar System engines:** `frontend/src/sections/story-manager/views/atlas/renderGenres.ts` (native 960×600 karst/flagstone caverns with MST + loop tunnels & optional subterranean rivers; multi-class single/binary star systems with 3–9 planets, rings, moons, and belts). Retired legacy `Floorplan`, `Battlefield`, `Star Sector`, and standalone `Metro & Transit` presets.
- **Cartography Authoring Toolkit:** `mapMarkers.ts`, `AtlasMarks.tsx`, `PinInspector.tsx`, `useAtlasGestures.ts` (8 SVG pin glyphs, custom color wheel, curved Catmull-Rom routes with inline midpoint distance/travel badges, styled/rotatable draggable labels, `Image Upload` full parity).
- **Live Spoiler-Safe Reader Atlas:** `wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReaderAtlas.php` + `frontend/src/islands/reader-atlas/` (`hw_reader_atlas_payload` AJAX endpoint with server-side chapter-gated spoiler stripping, mounted conditionally on `/story/<slug>/` whenever a map has `reader_visible === '1'`).

---

## Phase 1 — Cartographic Realism, WebGL Acceleration & Map Typography
**Goal:** Make every 1-click generated world map look like a commissioned book-frontispiece plate, rendering at 60fps even at 2K/4K zoom.

- **Droplet Hydraulic Erosion:** Run 25,000–60,000 raindrop particles across the heightfield inside a **Web Worker** (`atlasWorker.ts`) to carve realistic river canyons, alluvial fans, scree slopes, and glacial valleys with zero UI jank.
- **Priority-Flood Watersheds & True Inland Lakes:** Replace heuristic gradient tracing with priority-flood depression filling + flow accumulation so rivers naturally pool into lakes, spill over basins, merge into multi-order dendritic watersheds, and fan into coastal deltas.
- **4 Distinct Cartographic Themes:** `Painted Biomes`, `Parchment & Ink` (upgraded with cross-hatched sea coasts & compass ornaments), `Political Atlas` (muted relief + watercolor kingdom fills & frontier borders), and `Night / Starlit Vellum` (deep walnut-indigo sea + warm copper/gold ink).
- **Curved Procedural Typography Engine:** Collision-avoidant curved italic serif labels along mountain ranges, oceans, bays, and winding rivers (toggleable and editable).
- **Rich Vector Stamp Library:** Hand-inked vector stamps for peaks, volcanoes, mesas, pine/broadleaf/palm/dead-wood forests, swamps, ruins, lighthouses, ports, and citadels — tint-harmonized automatically to the active theme.
- **High-DPI Tile-Cached / WebGL2 Viewport:** Progressive draft (`<150ms`) → crisp 2K render (`<600ms`), staying razor-sharp at 400% zoom.

---

## Phase 2 — Interactive Sculpting & Non-Destructive Author Brushes
**Goal:** Give authors Wonderdraft-level creative control over any generated (or blank) map without forcing them to learn Photoshop.

- **Landmass Brush (`Raise / Lower / Smooth / Roughen`):** Paint new islands, widen straits, or sculpt peninsulas directly on the procedural heightfield with live coastline, shelf, and coastal-ring recomputation.
- **River & Lake Carver:** Click-drag from mountain to sea to carve custom meandering rivers (with automatic riparian valleys) or click-hold to pool inland lakes.
- **Biome & Climate Painter:** Soft airbrush to paint desert, tundra, jungle, or blighted wasteland directly onto any region.
- **Mountain / Forest / Settlement Stamp Brush:** Drag to scatter organically scaled, Y-sorted mountain ranges or woodland groves with automatic collision spacing.
- **Smart Political Border Snap:** Optionally snap Region polygon vertices cleanly to nearby coastlines, rivers, or mountain ridges so kingdom borders follow natural geography.
- **Lean Delta Persistence:** Store author sculpting edits as a compact quantized delta layered over the deterministic `seed` (`<30 KB` per map), supporting full **Undo / Redo** plus "Reset to Seed."

---

## Phase 3 — Next-Gen Cities, Multi-Floor Buildings & New Genre Generators
**Goal:** Ensure every scale and every fiction genre (fantasy, historical, sci-fi, urban, mystery) has a flagship-grade generator.

- **Voronoi City Engine v3:** Add `Hilltop Citadel` (concentric elevation terraces + switchback roads), `Canal City` (interlocking waterways + footbridges), `Ruined / Besieged City`, distinct procedural landmarks (cathedrals, amphitheaters, aqueducts, harbor breakwaters, star-fort bastions, inner keeps), arterial vs. alley street hierarchy, and auto-named wards.
- **Multi-Floor Architecture Engine v3:** Vertically aligned exterior footprints, load-bearing walls, and spiral staircases across `Floor -1 → Floor 0 → Floor 1 → Floor 2`, plus architectural archetypes (`Keep / Castle`, `Manor House`, `Tavern / Inn`, `Temple / Cathedral`, `Starship Deck`, `Modern Floorplan`).
- **New Genre-Specific Generators:**
  - **Cavern & Dungeon:** Cellular automata caves + carved stone chambers + subterranean rivers + elevation chasms.
  - **Metro & Transit Map:** Octilinear (45°/90°) force-directed transit lines, interchange hubs, river crossings, and zone rings.
  - **Solar System & Orbital:** Logarithmic orbital rings, moons, asteroid belts, Lagrange stations, and transfer-orbit arcs.
  - **Battlefield & Tactical:** Elevation contour hills, treelines, bridges, formation arrows, and sightline overlays.

---

## Phase 4 — Manuscript Intelligence (HearthWrite's Unfair Advantage)
**Goal:** Turn the Atlas from a static image into an active spatial co-pilot wired to the manuscript, Story Bible, and Timeline.

- **Seamless Multi-Scale Drill-Down:** World → Region → City → Floorplan hierarchy where child Voronoi cities automatically inherit coastline/river orientation from their parent World map.
- **1-Click Promote to Story Bible:** Click any generated landform, kingdom, river, or city district to mint a linked Story Piece with auto-populated geography notes.
- **Terrain-Aware Travel-Time Calculator:** Compute realistic travel duration between pins by mode (`On Foot`, `Horseback`, `Wagon`, `Sailing Ship`, `Airship`, `FTL Jump`) weighted by elevation slope, mountain passes, roads, and rivers.
- **Automated Timeline Continuity Warnings:** Cross-reference character pin locations across chapters with Timeline timestamps to flag impossible travel in the Continuity Radar.
- **Animated Temporal Worldbuilding:** Keyframe Region polygons across chapters so scrubbing the Temporal bar morphs borders, frontlines, or blights live alongside chapter-synced character trails.

---

## Phase 5 — Reader-Facing Interactive Atlas & Print-Ready Publishing
**Goal:** Turn author maps into a signature HearthWrite reader feature and print-ready publishing asset.

- **Spoiler-Safe Reader Maps:** Optional "Share Atlas with Readers" toggle on Story Page & Chapter Reader that automatically reveals only pins, routes, regions, and temporal state up to the reader's current chapter.
- **Inline Chapter Map Popover:** Clicking a linked place name inside a chapter opens a lightweight Clay popover pinpointing that location on the story's Atlas.
- **300 DPI Print & KDP Spread Export:** High-resolution PNG and vector SVG export with optional title cartouche, scale bar, compass rose, 1-click grayscale ink-engraving preset for paperback interiors, and automatic two-page book-gutter safe-zone preview.

---

## Engineering Guardrails (Every Phase)

1. **Visual Regression Suite:** Deterministic seed fixtures verified in headless Chromium (`960×600` + `1440×900` dark/light) before every `develop` merge.
2. **Performance Budgets:** World preview `<150ms`; full high-DPI World render `<600ms` (off-main-thread Worker); Voronoi City & BSP Floorplan `<25ms`; 60fps pan/zoom at 400%.
3. **Zero-Bloat UI:** Keep the default Map canvas serene and sunken-clay minimalist; tuck advanced sculpting/simulation controls into contextual Studio drawers.
4. **Backward Compatibility:** Persist all new generator parameters in `map.attrs` with safe fallbacks so existing author maps never shift or break.
