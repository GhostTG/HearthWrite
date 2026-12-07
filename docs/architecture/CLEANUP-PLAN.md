# Code organization cleanup plan

**Date:** 2026-11-26  
**Companion:** [CODE-ORGANIZATION-AUDIT.md](./CODE-ORGANIZATION-AUDIT.md)  
**Policy:** One small PR per phase into `develop`. **No database deletes.** Flag-off Room must remain zero-diff on shipped hubs until Tre approves Room P4-last.

**Uniformity program (H3 shared kit)** — coordinate with in-flight work:

| Uniformity phase | Owner / branch | This plan |
|------------------|----------------|-----------|
| **P0** | Shipped — `HearthWriteReaderPalettes.css`, `CSS/tokens/`, `HearthWriteDesignTokens.php` | Do not regress |
| **P0b** | Shipped #189 — tokens-only kit enqueue, lint ratchet 68, cascade dedupe, spine/follow extract | Do not regress |
| **P1** | Shipped #180 — Explore → `shared/h3`, continuous canvas, desktop tabbar hide, probe query filter | Explore shelf paint fork retired; class rename `hw-e7-explore` → `hw-h3-explore` still optional |
| **P2** | Planned — collapse remaining `e7` class names into shared kit; single theme dots | Phases 3–4 below depend on P2 |
| **P3** | Planned — retire redundant `--hw-fe-*` overrides on H3 hubs where `--hw-rp-*` suffices | Phase 5 |
| **P4** | Planned — delete legacy section components + PHP payload extensions | Phases 6–8 |

**Room program** (`~/hw-design/room/`, outside git on Tre's Linux PC, P1–P4-last) is **orthogonal**. Cleanup phases **must not** flip `HW_ROOM_UI` default or delete Room assets until Room §8.5 P4-last + Tre sign-off.

---

## Visual verification contract (every phase)

**Goal:** Pixel-stable shipped UI (Room flag **off**, default React hubs). Compare before/after screenshots.

### Environment

- Local XAMPP site (not `C:\hw-work\audit` alone — build + deploy to browsable site).
- User **`hw_shot_test`** (ID **43**) for logged-in shots only — do not use other accounts.

### Surfaces

| Route | Flag / shell |
|-------|----------------|
| `/` | `HW_HOMEPAGE_REACT` on, Room off |
| `/explore/` | Explore shelf (`hw-e7`), not Room |
| `/collections/` | H3 9c |
| Sample story permalink | singular `story` |
| Sample chapter permalink | singular `chapter` (reader) |

### Viewports and themes

| Viewport | Themes (`data-hw-palette`) |
|----------|----------------------------|
| **1440×900** | `dark`, `ember`, `light`, `sepia` |
| **390×844** | same four (hide phone tab bar in shots if comparing chrome only — see `shoot-coll9c-fix.mjs`) |

### Auth matrix

- **Logged out** — guest palette boot from `hw_reader_palette_boot`.  
- **Logged in** — `hw_shot_test` / storage state from `infra/browser/shoot-coll9c-fix.mjs` (`loginShotUser`).

### Commands (baseline capture)

```powershell
cd C:\xampp\htdocs\WordPressWebsite\frontend
npm run build
```

```powershell
cd C:\xampp\htdocs\WordPressWebsite\infra\browser
$env:HW_SHOT_SITE = "http://localhost/WordPressWebsite"
$env:HW_SHOT_USER = "hw_shot_test"
$env:HW_SHOT_PASS = "hw_shot_test"
node shoot-coll9c-fix.mjs
```

Extend the shoot script or add `infra/browser/shoot-h3-matrix.mjs` for Home, Explore, story, reader (same env vars). **Diff** PNGs in `HW_COLL9C_FIX_OUT` (or per-phase folder) with `magick compare` or manual overlay.

### Automated guards

```powershell
cd C:\xampp\htdocs\WordPressWebsite\infra\browser
npx playwright test tests/h3-shelf-nav.spec.js
npx playwright test tests/phase2-reader.spec.js --project=desktop
```

Room matrix **only** when a phase touches Room flag paths (expect flag-off zero-diff otherwise):

```powershell
$env:HW_ROOM = "0"
npx playwright test tests/room-matrix.spec.js --project=room-390 --project=room-1440
```

### Docs per PR

Update the smallest doc slice proving contracts unchanged (`frontend-architecture.md`, `collections-architecture.md`, `css-system.md`, or this folder). Run `graphify update .` when PHP/TS paths change.

---

## Phase list (risk ↑ payoff ↑)

| Phase | Risk | Payoff | Blocks |
|------:|------|--------|--------|
| 0 | Low | CI green + buildup ratchets | Before **4 / 6 / 7 / 10** |
| 1 | Low | Docs truth, catalog honesty | — |
| 2 | Low | Asset weight | — |
| 3 | Low | Dead TS (post-P1) | **Uniformity P1** |
| 4 | Low | Dead PHP payload | P3 optional |
| 5 | Medium | Token/CSS drift | **Uniformity P2** |
| 6 | Medium | Enqueue CPU | — |
| 7 | Medium | File splits (readability) | — |
| 8 | High | Room fork reduction | **Room P4-last**, Tre |
| 9 | High | Typography / Playfair | **Tre decision** (visual) |
| 10 | High | Giant profile/story CSS | Long-running |

---

## Phase 0 — Guardrails + CI green (**before phases 4 / 6 / 7 / 10**)

**Branch:** `cursor/cleanup-phase0-guardrails-44c1`.

| Area | Deliverable |
|------|-------------|
| **CI fix — phpunit** | `RoomFlagTest` / `RoomTimeTest` mock `hw_collections_react_shell_active` + `hw_explore_react_shell_active` (Room hub surface probe). **Root cause:** `hw_room_shipped_hub_request_surface()` added without unit stubs → Brain Monkey `MissingFunctionExpectations`. |
| **CI fix — PHPStan** | Return types on `hw_collections_h3_skip_card()` / `hw_collections_h3_enrich_card()` in `HearthWriteCollectionsH3.php`. |
| **CI fix — ESLint ratchet** | Baseline was `70` at Phase 0; P0b (#189) brought the ratchet back to **68**. |
| **Buildup ratchets** | `infra/scripts/buildup/*` + `infra/baselines/buildup-baselines.json` (108 line caps, 7 frozen large assets, hex + ts-prune growth). |
| **PR hygiene** | `.github/pull_request_template.md` + workflow check for **Replaces / deleted** section. |
| **Agent rule** | `.cursor/rules/no-buildup.mdc` |

**Verify:** `node infra/scripts/buildup/check-buildup.mjs`, `vendor/bin/phpunit`, `php infra/bin/hw-infra.php drift --ci`, `frontend` lint ratchet + build.

---

## Phase 0 (original) — Audit docs only

Superseded by audit PR #179: `docs/architecture/CODE-ORGANIZATION-AUDIT.md`, `CLEANUP-PLAN.md`, `AGENTS.md`.

---

## Phase 1 — Catalog and doc drift (no runtime)

**Status:** PR branch `cursor/cleanup-phase1-catalog-44c1` (stacked on audit docs #179).

**Intent:** Remove false registry entries; fix docs still pointing at `h3ShelfPrimitives` in home.

| Action | Files |
|--------|-------|
| Remove or mark deprecated `collections.shelves` in catalog | `frontend/src/catalog/index.ts` |
| Update shelf import path in docs | `docs/collections-architecture.md`, `docs/frontend-catalog.md` |
| Add `docs/architecture/README.md` one-liner index | new |

**Verify:** `npm run lint` in `frontend/`; no visual change.

**Depends:** None. Safe alongside Collections login fix PR.

---

## Phase 2 — Asset hygiene (no visual on hubs)

**Status:** branch `cursor/cleanup-phase2-assets-44c1`.

**Intent:** Stop shipping design explorations as production assets.

| Action | Files |
|--------|-------|
| Move or gitignore mockup HTML/SVG | `assets/design-kit-v2/mockups/*`, `assets/progression/mockups/*` → `tools/archive/design-kit-mockups/` or `~/hw-design/archive/` (outside git on Tre's Linux PC) |
| Document atmosphere PNG pair | note in `docs/css-system.md`; optional WebP regen (**Tre decision** if visuals change) |

**Verify:** Grep enqueued URLs — mockups must not be referenced from PHP `wp_enqueue_*`. Hub pixel matrix unchanged.

---

## Phase 3 — Delete unmounted React variants

**⚠️ Wait for Uniformity P1 merge** (`feat/explore-shared-shelf`) before touching Explore shelf internals.

| Delete / archive | Proof |
|------------------|-------|
| `CollectionsShelves.tsx` + catalog entry + CSS hooks | Not in `CollectionsApp` |
| `content-r14/` (TS + CSS) | Not imported from `HomeApp` |
| `EveningDesk.tsx` if still unreferenced | `rg EveningDesk frontend` |
| `collections-h3-v8.css` if v9c is sole layout | `CollectionsH3.tsx` `data-layout="v9c"` only |

**Keep:** `StoryCard`, Room components behind flag, `BookshelfRow` (Library).

**Verify:** Full pixel matrix + `h3-shelf-nav` + Explore REST smoke. **No visual change** on flag-off hubs.

**Docs:** `frontend-catalog.md`, remove r14 from `eslint-baseline.json` entries.

---

## Phase 4 — Trim PHP payload builders (API-compatible)

**Intent:** Stop building O3/r14 payloads on every home request.

| Action | Files |
|--------|-------|
| Gate `hw_home_o3_extend_payload` behind filter default **off** or remove call | `HearthWriteHomepageReact.php` |
| Remove `HearthWriteHomeO3.php` from eager CoreSystems list when no consumer | `HearthWriteCoreSystems.php` |
| Same for `HearthWriteHomeContentR14.php` if no REST field | CoreSystems |

**Verify:** `GET hw/v1/home` JSON schema unchanged for fields H3 uses; pixel matrix. Watch query count on homepage (infra `hw-infra.php` budget).

**Note:** No DB data deleted — only stops extra PHP work.

---

## Phase 5 — Palette unification (Uniformity P2–P3)

**Intent:** One reader token source on hubs; reduce `e7` / `--hw-fe-*` duplication.

| Action | Files |
|--------|-------|
| Explore shelf imports `shared/h3` CSS only | **Done in #180** — `explore-shelf.css` / `ExploreShelf.tsx` |
| Replace hardcoded cloth hex in TS with `var(--hw-rp-*)` | `readerThemeSwatches.ts`, `shared/h3/shelf.tsx` |
| Narrow `html.hw-e7-explore` → `html.hw-h3-explore` (**visual: class rename only if pixel-identical**) | Explore shell PHP boot class — still open |

**Verify:** Pixel matrix all four themes × 2 viewports × 2 auth states on **Explore + Collections + Home**.

**Depends:** Uniformity P2/P3 complete on branch.

---

## Phase 6 — Enqueue and dual-pipeline cleanup

| Action | Files |
|--------|-------|
| Remove CoreSystems inline read when `kchw-hw-*` registered | `HearthWriteCoreSystems.php`, `functions.php` dequeues |
| Extract `functions.php` enqueue block to `HearthWriteEnqueue.php` | `functions.php` |
| Confirm React flags skip `HearthWriteHomepage.css` on Explore/Collections | `functions.php` 1340–1356 |

**Verify:** Network tab — Explore React page must not load `HearthWriteExplore.css`. Pixel matrix unchanged.

---

## Phase 7 — Giant file splits (behavior-neutral)

Split only along responsibility lines; **no selector renames** in the same PR as moves.

| File | Split into |
|------|------------|
| `HearthWriteGlobalNav.css` | `GlobalNav.layout.css`, `GlobalNav.menus.css`, `GlobalNav.phone.css` imported from one enqueue handle |
| `HearthWriteRoom.php` | `HearthWriteRoomFlags.php`, `HearthWriteRoomPartials.php` |
| `explore-room.css` | Keep behind Room flag; split toolbar / results / modal |

**Verify:** Pixel matrix + CSS file size lint (optional CI). Room flag-off unchanged.

---

## Phase 8 — Room hub fork retirement (**Tre + Room P4-last**)

**Visual / product decision.** Do not start until Room default flip is approved.

| Action | Notes |
|--------|-------|
| Remove `CollectionsRoom` / `ExploreRoom` default branches when Room ships | Changes flag-on paint only if H3/e7 remain default |
| Delete PHP `hw_room_partial` stacks in react shells | `templates/*-react-shell.php` |
| Archive `room-wall.css`, `explore-room.css`, evening desk | Large line win |

**Verify:** Room matrix Playwright + H3 pixel matrix with `HW_ROOM=0`.

---

## Phase 9 — Typography consolidation (**Tre decision**)

**Visual change likely.**

| Action | Evidence |
|--------|----------|
| Remove Playfair from non-story marketing surfaces | 338 Playfair matches — mostly legacy CSS |
| Drop IBM Plex if Cormorant/DM Sans cover Room band | 6 files |
| Update `HearthWriteFonts.css` + trim unused woff2 | Enqueue audit |

**Verify:** Explicit Tre approval on story + hub typography; reader unchanged unless requested.

---

## Phase 10 — Profile / story CSS modularization

Long horizon; split `HearthWriteProfile.css` (6,656 lines) and `HearthWriteStoryPageCSS.css` (5,885 lines) using Room audit batches (`~/hw-design/room/audits/R1-story-css-audit.md`, outside git on Tre's Linux PC) as guard templates.

**Verify:** Story/reader pixel checks; author dashboard smoke.

---

## Coordination notes

| Active work | Plan adjustment |
|-------------|-----------------|
| `feat/explore-shared-shelf` | Pause Phase 3 Explore edits and Phase 5 until merged; rebase cleanup PRs |
| Collections/Explore logged-in fix | Avoid `CollectionsApp.tsx`, login shell PHP in Phases 3–6 |
| Room agents | No Phase 8 until IMPLEMENTATION-PLAN P4-last |

**Deleting DB data** is **never** part of any phase (per Tre).

---

## Target tree (end state)

```mermaid
flowchart TB
  subgraph wp [WordPress kadence-child]
    PHP[PHP modules lazy-loaded]
    Tokens[CSS/tokens hw-rp]
    Shell[templates react shells]
    App[app Vite manifest]
  end
  subgraph fe [frontend/src]
    Islands[islands mounts]
    Shared[shared/h3 kit]
    Sections[sections hub apps]
    Visual[visual objects]
  end
  Islands --> App
  Sections --> Shared
  Sections --> Visual
  PHP --> Shell
  Shell --> Islands
  Tokens --> Shell
```

---

*Phases 0–1 are safe immediately. Phases 3+ respect uniformity P1–P4 ordering. Room retirement is phase 8+ only with Tre sign-off.*