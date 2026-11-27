# Code organization audit (read-only)

**Date:** 2026-11-26 (post-merge refresh 2026-11-26 after #189 / #180)  
**Base:** `origin/develop` @ `87d96ef1` (Explore shared shelf #180 on shared H3 kit P0b #189)  
**Worktree:** docs pass under `C:\hw-work\docs-180` (not the live XAMPP checkout)  
**Graph:** `graphify update .` run on DESKTOP (graphify-out gitignored)

**Uniformity status:** P0 / P0b / P1 **shipped** (Home + Collections + Explore on `frontend/src/shared/h3` + `CSS/tokens/`). Remaining: optional `hw-e7-explore` class rename and legacy section deletion (P2–P4).

---

## Executive summary

Hearthwrite is organized as **WordPress child theme (PHP/CSS/JS/assets)** plus a **Vite React catalog** (`frontend/`). Shipped discovery hubs are **H3 / e7 shelf walls** with reader palettes (`--hw-rp-*` via `CSS/tokens/`). A parallel **Room** stack (PHP + `frontend/src/visual/room` + `sections/*/room`) is flag-off by default and still carries illustrated scene assets and large CSS forks. The highest maintenance cost is **dual paint paths** (H3 vs Room vs legacy PHP fallbacks), **megabyte CSS/PHP files**, **three palette/token layers**, and **orphaned variant code** (O3/r14 shelves, `CollectionsShelves`, home room rails not mounted from `HomeApp`).

---

## 1. Repo layout

### Top-level (git-tracked)

| Path | Files | Bytes | Notes |
|------|------:|------:|-------|
| `frontend/` | 447 | 14.7 MB | Vite app; islands mount from built `kadence-child/app/` (gitignored) |
| `wp-content/themes/kadence-child/PHP/` | 187 | 5.2 MB | Business logic, REST, render, Room |
| `wp-content/themes/kadence-child/CSS/` | 131 | 4.2 MB | 68 source + 60 `.min.css` pairs |
| `wp-content/themes/kadence-child/JS/` | 76 | 1.3 MB | Global + feature scripts |
| `wp-content/themes/kadence-child/assets/` | 151 | 32.1 MB | Dominates theme size |
| `wp-content/themes/kadence-child/app/` | — | — | **Build output**; `.gitignore` line 76 |
| `wp-content/plugins/` | — | — | **Not in repo** (host/XAMPP only) |
| `infra/` | 77 | 440 KB | Playwright, `hw-infra.php`, browser shots |
| `tools/` | 22 | 139 KB | Dev/CLI scripts |
| `docs/` | 132+ | 13.2 MB | Large (Room plans, audits) |
| **kadence-child total** | **651** | **43.1 MB** | |

### `frontend/src` boundaries

| Directory | Files | Responsibility |
|-----------|------:|----------------|
| `sections/` | 180 | Page paint (home, explore, collections, …) |
| `components/` | 55 | Shared composites (`StoryCard`, `BookshelfRow`, …) |
| `shared/h3/` | 7 | **Uniformity kit** (shelf, tokens CSS, theme dots) — post #178 |
| `visual/` | 29 | Procedural objects + `visual/room/` scene kit |
| `tokens/` | 15 | React `--hw-fe-*`, layout, **plus** `room.css` duplicate of PHP |
| `islands/` | 27 | WP mount entrypoints only |
| `catalog/` | 2 | Section registry (`collections.shelves`, etc.) |

**Unclear / duplicated responsibility**

| Issue | Evidence |
|-------|----------|
| **Three “room” trees** | `visual/room/` (primitives), `sections/{home,explore,collections}/room/` (hub paint), `tokens/room.css` + `CSS/HearthWriteRoomTokens.css` |
| **`shared/h3` vs `sections/home/h3`** | Kit lives in `shared/h3/`; `h3ShelfPrimitives.tsx` is a thin re-export. Explore P1 (#180) consumes the kit; home section still holds page layout |
| **`shared/h3` vs `tokens/`** | Reader colours: `kadence-child/CSS/tokens/*.css` + enqueue via `hw_enqueue_design_tokens()`; layout chrome: `shared/h3/h3-*.css`; React global: `frontend/src/tokens/color.css` (`--hw-fe-*`) |
| **Home variant sprawl** | `sections/home/`: 80+ files at section root plus `h3/`, `room/`, `content-r14/`, `o3/`; `HomeApp.tsx` only mounts `HomeH3` |
| **Explore fork** | Default `ExploreShelf` on shared H3 kit (layout class `hw-e7-*` remains); `ExploreRoom` when `data-hw-room="1"` (`explore-room.css` still large) |
| **Collections fork** | Default `CollectionsH3`; `CollectionsRoom` when Room allowed (`collections-room.css`, PHP partials in react shell) |

### PHP loader hotspot

`HearthWriteCoreSystems.php` eager-loads discovery modules on most requests (Explore, Collections, Home snapshot, **HearthWriteHomeO3.php**, **HearthWriteHomeContentR14.php**, DesignTokens, HomeH3). See [§4](#4-oversized-files).

---

## 2. Dead and legacy code

Evidence: `rg` import/reference scan, `graphify query`, `docs/audit-dead-code-2026-08.md` (still largely valid).

### High confidence — unmounted React

| Item | Proof unused on default path | Path |
|------|------------------------------|------|
| **`CollectionsShelves`** | Not imported by `CollectionsApp.tsx`; only `catalog/index.ts` + CSS selector | `frontend/src/sections/collections/CollectionsShelves.tsx` |
| **`ContentHome` (r14)** | `HomeApp` → `HomeH3` only; `main.tsx` comment references r14 but does not import | `frontend/src/sections/home/content-r14/*` (~4.6k CSS) |
| **`EveningDesk`** | No import from `HomeApp` or islands | `frontend/src/sections/home/EveningDesk.tsx` |
| **Home Room rails** | `RoomPopularRail`, `RoomWall`, `room-wall.css` (2,742 lines), etc. — not in `HomeApp`; Storybook / Room flag only | `frontend/src/sections/home/Room*.tsx`, `room-*.css` |
| **`BookshelfRow`** | Used by `LibraryApp` only; not Collections/Explore H3 | `frontend/src/components/BookshelfRow.tsx` |

### High confidence — stale catalog registry

```text
frontend/src/catalog/index.ts → collections.shelves → CollectionsShelves
```

No runtime composer mounts section ids from this catalog on Collections today (H3 is a single app component).

### Medium — PHP payload still built but UI retired

| Item | Evidence |
|------|----------|
| **`hw_home_o3_extend_payload`** | Called from `HearthWriteHomepageReact.php` lines 176–177; no TS consumer for `o3` in `HomeApp` |
| **`HearthWriteHomeContentR14.php`** | Loaded in CoreSystems; r14 React not mounted |
| **Legacy PHP Explore/Collections** | Still in tree for `?hw_ui=php` soak; default React on (see `frontend-architecture.md`) |

### Room / illustrated legacy (flag-off; not dead until Tre cuts Room)

| Surface | Size signal | Notes |
|---------|-------------|-------|
| `PHP/HearthWriteRoom.php` | 2,202 lines; 402 `hw_room` matches | Enablement: `?hw_room=`, `HW_ROOM_UI`, `hw_room_beta` |
| **Logged-in Room on Explore/Collections** | `hw_room_hub_room_paint_allowed()` — **beta meta does not** paint shipped hubs; only `query`/`constant` | Lines 93–110 `HearthWriteRoom.php`; documented in `frontend-architecture.md` |
| **PHP react shells** | `collections-react-shell.php` calls `hw_room_partial()` for wall/hero SVG stacks when surface enabled | Parallel to `CollectionsRoom.tsx` |
| **Scene assets** | `assets/room/dist/*`, pipeline SVG partials; `assets/design-kit-v2/mockups/` (11 HTML, shipped in repo) |
| **Home evening/room CSS** | `evening-desk.css` 1,742; `explore-room.css` 3,093 | Room-only paint |

### Backup / mockup leftovers

| Pattern | Count |
|---------|------:|
| `*.bak` | **0** |
| `round-*` paths | **0** |
| `mockup` in path under theme `assets/` | **18** |

### Prior audit (still actionable)

See `docs/audit-dead-code-2026-08.md`: WPCode draft duplicates, `hearthwrite_profile` double registration, dual enqueue handles (Core inline vs `kchw-hw-*`), eager AuthorDashboard/Community parse on every request.

---

## 3. Duplication

### Palette / theme systems (four layers)

| Layer | Location | Selector / contract |
|-------|----------|---------------------|
| **Reader palettes (H3 uniformity P0)** | `CSS/HearthWriteReaderPalettes.css` → `CSS/tokens/hw-theme-*.css` | `html[data-hw-palette]` → `--hw-rp-*`, `--hw-btn-*` |
| **Classic ember void** | `CSS/HearthWriteDesignTokens.css` | `:root` `--hw-*` for story/void surfaces |
| **Ivory hub chrome** | `CSS/HearthWriteFrontendTokens.css` | `--hw-fe-*` on nav + PHP hubs |
| **React token pack** | `frontend/src/tokens/*.css` + `tokens.ts` | Should mirror PHP; islands import via Vite |
| **Reader swatches in TS** | `frontend/src/tokens/readerThemeSwatches.ts` | Cloth fallback colours for H3 shelf (must stay in sync with `--hw-rp-cloth-*`) |
| **Room** | `HearthWriteRoomTokens.css` ≈ `frontend/src/tokens/room.css` | `html[data-hw-room="1"]` only |

**Drift risk (reduced):** Explore shelf paint now comes from `shared/h3` + `--hw-rp-*` / `--h3-*` (#180). Remaining `hw-e7-*` / `--e7-*` names are layout hooks and optional rename targets (Uniformity P2).

### CSS duplication patterns

| Pattern | Evidence |
|---------|----------|
| **Shelf / book chrome** | `shared/h3/h3-components.css`, `sections/home/h3/home-h3.css`, `collections-h3-*.css`, `explore-shelf.css`, legacy `HearthWriteHomepage.css` card rules |
| **Hex literals** | 48+ files still contain raw hex (e.g. orange ember and ivory fills in theme CSS + some TS-adjacent CSS) despite token files |
| **min.css pairs** | 60 minified siblings — safe for production, but doubles grep/review surface |
| **Global nav** | `HearthWriteGlobalNav.css` 3,111 lines + React shell overrides in `home-h3.css` / `explore-shelf.css` |

### PHP / TS helper overlap

| Concern | PHP | TS |
|---------|-----|-----|
| Explore query / URL state | `HearthWriteExplore.php` | `islands/explore/fetchExplore.ts`, `readExploreQueryFromUrl` |
| Card DTO shaping | REST builders in PHP | `types/card.ts`, shelf components |
| Room flag | `hw_room_ui_enabled()` stamps `data-hw-room` | `lib/roomUi.ts` reads attribute |
| O3 list builders | `hw_home_o3_*` still extends REST | Unused in `HomeH3` |

---

## 4. Oversized files

### PHP > 1,500 lines (`kadence-child`)

| Lines | File | Suggested split axis |
|------:|------|----------------------|
| 2,202 | `PHP/HearthWriteRoom.php` | Flag/enablement; partials; cover SVG; per-surface enqueue |
| 2,031 | `PHP/HearthWriteExplore.php` | REST query; filters schema; legacy shortcode render |
| 1,889 | `PHP/HearthWriteAuthorDashboard.php` | Lazy islands already partial — split tab renderers |
| 1,692 | `PHP/HearthWriteCoreFoundation.php` | Interaction merges vs identity |
| 1,662 | `PHP/HearthWriteHomepage.php` | Snapshot vs shortcode vs side panels |
| 1,620 | `PHP/HearthWriteAuthorDashboardAnalyticsData.php` | Queries vs DTO formatters |
| 1,581 | `PHP/HearthWriteProfile.php` | RPG vs legacy community |
| 1,574 | `functions.php` | Enqueue block vs boot — extract enqueue registry |
| 1,505 | `PHP/HearthWriteQuestBoardRender.php` | Hub render vs calling cards |

### CSS > 1,000 lines (selected)

**Theme**

| Lines | File |
|------:|------|
| 6,656 | `CSS/HearthWriteProfile.css` |
| 5,885 | `CSS/HearthWriteStoryPageCSS.css` |
| 4,629 | `CSS/HearthWriteAuthorDashboard.css` |
| 3,993 | `CSS/HearthWriteCommunity.css` |
| 3,560 | `CSS/HearthWriteHomepage.css` |
| 3,204 | `CSS/HearthWriteChapterReader.css` |
| 3,111 | `CSS/HearthWriteGlobalNav.css` |

**Frontend**

| Lines | File |
|------:|------|
| 4,502 | `sections/story-manager/story-manager.css` |
| 3,093 | `sections/explore/room/explore-room.css` |
| 2,742 | `sections/home/room-wall.css` |
| 2,223 | `sections/home/room-lower.css` |
| 2,107 | `sections/home/content-r14/content-home.css` |
| 1,848 | `sections/communities/communities-app.css` |
| 1,193 | `sections/collections/h3/collections-h3-v8.css` |

Split recipe (generic): **tokens → layout shell → components → per-section overrides → Room `:not()` guards**; never split by breakpoint alone.

---

## 5. Assets

**Scope:** 130 raster/font files under `kadence-child/assets/` (png/svg/webp/woff2 scan).

| Finding | Detail |
|---------|--------|
| **Duplicates (SHA256)** | **0** byte-identical pairs among scanned extensions |
| **Oversized (>500 KB)** | 7 files ≈ **22.9 MB** total — two ~6 MB `hw-hearth-quiet-atmosphere*.png`, `atmosphere-ember-firelight.webp` 4 MB, quest-board promos, almanac hero, profile frame |
| **Mockups in production tree** | `assets/design-kit-v2/mockups/*.html`, `assets/progression/mockups/*` |
| **Room pipeline** | `assets/room/dist/` — generated; do not hand-edit |
| **Fonts** | `HearthWriteFonts.css`: **Playfair** still declared + referenced in 338 matches repo-wide; **Cormorant** for Room; **IBM Plex** in `HearthWriteRoomStoryBand.css`, `HearthWriteHomepageReactShell.css`, `explore-room.css` (6 files, 41 matches) — largely Room/shell specific |
| **Naming** | Mix of `hw-*`, `qb-*`, design-kit-v2 paths; no single asset taxonomy doc |

Unused asset proof is **hard without runtime URL map**; candidates for phase-2 audit: mockup HTML, duplicate atmosphere PNG pair (different hashes, likely visual twin).

---

## 6. Naming and conventions

### Prefix inventory

| Prefix | Meaning today | Example |
|--------|---------------|---------|
| `hw-` | Global BEM / data attributes | `data-hw-palette`, `.hw-global-nav` |
| `h3-` / `hw-h3` | Approved home/collections shelf era | `data-hw-collections="h3-9c"`, `html.hw-h3-home` |
| `e7-` / `hw-e7` | Explore shelf wall (pre-uniformity) | `html.hw-e7-explore`, `explore-shelf.css` |
| `r14` / `content-r14` | Retired home content experiment | `content-home.css`, PHP `HearthWriteHomeContentR14.php` |
| `o3` | Retired home lists payload | `hw_home_o3_*` PHP still in REST |
| Room | `data-hw-room`, `--hw-pg-*`, `--hw-room-*` | Scene vs page tokens |

### Proposed convention (target state)

1. **Data attributes** — `data-hw-{surface}` for layout generation (`h3`, `explore-shelf`) until Explore P1 renames to shared kit.  
2. **CSS tokens** — single reader contract: `--hw-rp-*` (palettes), `--hw-btn-*`, `--hw-r-*` from `CSS/tokens/` only on hub pages.  
3. **Legacy layout ids** — retire `e7`, `o3`, `r14` class namespaces after uniformity P2–P3; keep `hw-room` isolated for flag-on.  
4. **Files** — `HearthWrite{Feature}.php` / `.css` for PHP surfaces; React `sections/{feature}/{variant}/`; shared paint in `frontend/src/shared/{kit}/`.  
5. **Version suffixes** — stop accumulating `v8`/`v9` CSS files; use layout flag in one sheet or `data-layout` attr only.

---

## 7. Build and enqueue

### Vite → WordPress bridge

| Piece | Path / behavior |
|-------|-----------------|
| Build | `npm run build` in `frontend/` → `kadence-child/app/` + manifest |
| Loader | `PHP/HearthWriteFrontendAssets.php` — `hw_frontend_enqueue_island($island)` reads manifest, registers module JS, chunks CSS with dep `kchw-hw-design-tokens` |
| Islands | `src/islands/{home,explore,collections,...}/main.tsx` |

### Global front enqueue (`functions.php` ~1273–1516)

**Every front request (non-admin):**

- `kchw-hw-design-tokens`, `kchw-hw-frontend-tokens`, `kchw-hw-theme-packs`, `kchw-hw-controls`
- `kchw-hw-toast` JS
- Kadence palette inline remap (ember flame)
- Conditional: homepage/explore/collections **legacy** CSS when React flag off or shortcode without react
- Story/chapter CSS when singular

**Global nav:** `HearthWriteGlobalNav.php` enqueues `kchw-hw-global-nav` (+ phone CSS) on hubs — intentional sitewide cost.

**React hubs** add shell CSS (`HearthWrite*ReactShell.css`) + `hw-reader-palettes` via `HearthWriteDesignTokens.php` on Home/Explore/Collections.

### Likely overweight on unrelated pages

| Asset | Why |
|-------|-----|
| `HearthWriteFrontendTokens.css` + `HearthWriteThemePacks.css` + `HearthWriteControls.css` | All pages — required for nav chrome |
| `HearthWriteCosmeticsFlair.css` | Many social/profile routes — verify narrow enqueue |
| Legacy **Homepage.css** pulled into **Explore/Collections PHP fallback** and collection archive — React path should skip (documented in `frontend-architecture.md`; drift if flags misconfigured) |

### Dual pipeline waste (from 2026-08 audit)

CoreSystems may still inline-read Explore/Homepage/Collections assets before child dequeues — CPU on disk read even when React wins.

---

## 8. Target folder structure (diagram)

See [CLEANUP-PLAN.md](./CLEANUP-PLAN.md) § “Target tree” for the phased migration picture. End state:

```text
WordPressWebsite/
├── docs/
│   └── architecture/          # Audits, ADRs, cleanup plans (this folder)
├── frontend/
│   └── src/
│       ├── catalog/           # Section registry (trim dead ids)
│       ├── islands/           # Mount only — no paint
│       ├── shared/
│       │   └── h3/            # Single shelf + theme kit (Home, Collections, Explore)
│       ├── tokens/            # React mirrors of CSS/tokens (no hex in sections)
│       ├── visual/            # Objects + room primitives (flag-gated)
│       └── sections/
│           └── {hub}/
│               ├── HubApp.tsx # One app; variant via props/flag
│               └── h3/        # Layout-only CSS
├── infra/                     # Playwright, hw-infra, shot scripts
├── tools/                     # Indexed dev CLIs
└── wp-content/themes/kadence-child/
    ├── CSS/
    │   ├── tokens/            # Reader palettes (source of truth)
    │   └── HearthWrite*.css   # PHP-owned surfaces only
    ├── JS/
    ├── PHP/
    │   ├── HearthWrite*.{php}
    │   └── templates/         # React shells only
    ├── assets/
    │   ├── fonts/
    │   └── {feature}/         # No mockup HTML in CDN path after cleanup
    └── app/                   # Vite build output (gitignored)
```

---

## 9. Cross-references

| Doc | Use |
|-----|-----|
| [frontend-architecture.md](../frontend-architecture.md) | Flags, one paint owner, Room beta vs shipped hubs |
| [css-system.md](../css-system.md) | Stylesheet map, Room boot |
| [collections-architecture.md](../collections-architecture.md) | H3 9c (update shelf import path after P1) |
| [audit-dead-code-2026-08.md](../audit-dead-code-2026-08.md) | WPCode drift, eager PHP |
| [design/room/IMPLEMENTATION-PLAN.md](../design/room/IMPLEMENTATION-PLAN.md) | Room P1–P4 (separate from H3 uniformity) |

---

*Read-only audit. Implementation tracked in [CLEANUP-PLAN.md](./CLEANUP-PLAN.md).*