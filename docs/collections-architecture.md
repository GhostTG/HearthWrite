# Collections hub architecture (React H3)

Related: [homepage-architecture.md](homepage-architecture.md), [discovery-ranking.md](discovery-ranking.md), [frontend-architecture.md](frontend-architecture.md), [stats-taxonomy.md](stats-taxonomy.md).

## Route and shell

| Piece | Location |
|-------|----------|
| WP page | `/collections/` (`[hearthwrite_collections]` shortcode when React flag on) |
| Template | `wp-content/themes/kadence-child/PHP/templates/collections-react-shell.php` |
| Body classes | `hw-collections-react`, `hw-collections-react-shell`, `hw-homepage-react-shell`, `hw-collections-page` |
| Island mount | `#hw-collections-root` via `HearthWriteCollectionsReact.php` |
| Default layout | **H3 9c** — `CollectionsH3.tsx` (`data-layout="v9c"`) |

The shell renders global nav only; Kadence entry titles are suppressed. Collections sets `html.hw-h3-home` and reader `data-hw-palette` (same ThemeDots as Home H3) so nav chrome tokens match the page canvas.

## Payload

| Source | Details |
|--------|---------|
| REST | `GET /wp-json/hw/v1/collections` → `h3` + per-reader `want_to_read` (null when logged out) |
| Builder | `hw_collections_build_h3_payload()` in `PHP/HearthWriteCollectionsH3.php`; Want to Read via `hw_collections_react_want_to_read_cards()` in `HearthWriteCollectionsReact.php` (not snapshot-cached) |
| Snapshot | `hw_collections_get_snapshot()` (trending/popular/genre ids, same tables as homepage snapshot) |
| Boot | `loginUrl` / `registerUrl` / `libraryUrl` / `loggedIn` on `window.HearthwriteCollections` |
| Explore sorts | Rails such as Most Readers / Most Views call `hw_collections_h3_ids_explore_sort()` → `hw_explore_query_stories()` + `hw_rankings_board_filter_ids()` |
| Genre spotlight | `hw_collections_react_build_genre_spotlight()` in `HearthWriteCollectionsReact.php` |

**Probe / local test exclusion** (no DB deletes): hydrated cards skip via `hw_collections_h3_skip_card()` — uses `hw_home_o3_skip_story()` / `hw_home_r14_is_probe_story()` when those helpers are loaded, plus a self-contained title match for `/[LOCAL TEST]|delete me|probe/i`. Genre spotlight story lists also pass through `hw_home_r14_filter_cards()` when that helper exists. Trending uses `hw_collections_h3_hydrate_trending()` to backfill from Explore trending sort when snapshot rows are skipped.

## H3 9c sections (frontend)

| Section | Component / markup | Data |
|---------|-------------------|------|
| Live Collections Hero | `CollectionsTrending` (`.ch-shell`) — top header row (`.ch-head`) pairing `Collections` with a horizontal board switcher pill bar (`.ch-nav`) and `See all <Board> →` link. Below it sits a full-width `1344px` sunken clay stage (`.ch-stage`) displaying **only the top 4 stories**: left `#1` feature (`236×354` cover with soft unclipped radial glow, open gilded **`👑 No. 1 · <Genre>`** lockup, blurb, stat row, `Start reading` + `Follow`), and right spacious 3-up brass shelf plank (`#2–#4`, full-bleed 2:3 covers + Want to Read pins + titles & stats). | `h3.hero_boards[]` (defaulting to **`Popular`**, plus **`Breakout`**, **`Completed`**, **`Strongest Fans`**, `Most Boosted`, `Bingeable`, `Hidden Gems`, `Consistently Updated`, `Most Shelved`; Hero renders the top **4** stories `#1–#4`). Falls back to `h3.trending` if `hero_boards` is absent. |
| Genre spotlight | `GenreSpotlightH3` (`.gs-spot-sec`) — elevated directly below Hero. Locked **04 Continuous Mantel Spread**: genre pill tabs + `All <Genre> →` in header, one sunken clay well with a continuous brass plank holding the oversized `#1` pick (`Spotlight` tag + real 7d growth if `> 0`, title, author, blurb, stats row with right-aligned **`Open story →`**) shoulder-to-shoulder with 4 companion covers. No `Read`/`Follow` buttons and no repeated lower genre label; clicking any story redirects straight to the story page. | `h3.genre_spotlight` |
| Shelf rails | `RailSection` + `ShelfRail` — Home rail vars (`156px` / `24px` gap), `Cap stats` (CapStats) + `WantToReadPin` via shared `HubWantToReadProvider`. `Strongest Fans` displays real `Fan <score>` (`hw_fandom_score`) under captions. | `h3.sections[]` where `type === 'rail'` in locked order: **`Strongest Fans`**, **`Hidden Gems`**, **`Critically Acclaimed`**, **`Bingeable`**, **`Consistently Updated`**. |

Rails require at least `HW_COLLECTIONS_H3_RAIL_MIN` (4) real stories. Singular `LeadersRow` cards (`hw_collections_h3_build_leaders_row`), `WantToReadShelf` (moved to Library only; cover pins stay wired via `HubWantToReadProvider`), and duplicate `Trending` / `Most Views` / `Most Readers` / `Popular` rails were removed from the hub.

### Interaction + layout locks (Collections H3 hub)

| Lock | Rule |
|------|------|
| Content width | Same as Home: `--gx: max(48px, calc((100vw - 1344px) / 2))` → **1344px** column. |
| Breakpoints | **1260 / 960 / 720 / 640** for responsive Hero + Spotlight collapse. |
| Surfaces | Locked **W1c walnut** dark and light clay tokens via `h3-home.css` → `hw-clay.css` (`--room`, `--well`, `--control`, `--tray-bg`, `--ledge`, `--ledge-edge`). |
| Live Hero (Mockup B — Top 4) | Horizontal `Collections` header + pill switcher bar above full-width `1344px` `.ch-stage`. Left `#1` `236×354` cover tightly aligned to naturally spaced copy + open gilded Crown `No. 1` lockup off the cover art. Right single 3-up brass plank holds `#2–#4` only (no `#5–#7` row beneath). |
| Genre spotlight 04 | Continuous brass plank inside `.gs-well`. No `Read` or `Follow` buttons, no repeated genre label below the shelf, and **`Open story →`** right-aligned on `#1`'s stats row. Direct link navigation to story pages. |
| Shared kit | `Book`, `Cap`, `CapStats`, `Plank`, `ShelfRail`, `HubWantToReadProvider`, `CrownIcon`, `OpenBookIcon` — shared from `frontend/src/shared/h3/`. |

## Shared shelf primitives

Home, Collections, and Explore share shelf chrome and interaction from `frontend/src/shared/h3/` (`shelf.tsx`, `icons.tsx`, `hubWantToRead.tsx`, `h3-tokens.css`, `h3-components.css`). Collections imports `home-h3.css` for reader tokens and nav chrome; page layout and Spotlight 04 live in `collections-h3-layout.css`, and the tightened live Hero lives in `collections-h3-trending.css` (`collections-h3-spot8a.css`, `collections-h3-v8.css`, `want-to-read-shelf.css`, `WantToReadShelf.tsx`, `WantToReadProvider.tsx`, and `wantToReadShelfContext.ts` were deleted).

## Collection archive pages (`/collections/{slug}/`)

Shared PHP template: `hw_collection_archive_render()` in `PHP/HearthWriteCollections.php` (all shelves — Trending, Strongest Fans, Critically Acclaimed, etc.).

| Rule | Behavior |
|------|----------|
| Header | Title only (`hw-collection-archive__head` → `<h1 class="lib-h1">`, Cormorant). No on-page caption/`description` from the config map. Meta description for SEO still comes from `HearthWriteSeoTitles.php` (title-based sentence). |
| Frame | `CSS/HearthWriteCollectionArchive.css` only (homepage card CSS is not loaded). Shared 1344px clay frame via `--gx`. Search and sort sit in one `lib-slab` tray and still GET the same `q` / `sort` query. When the feature promo strip is active, the archive padding-top includes `--hw-feature-promo-h` so the title clears it. |
| Covers | Cover-forward cards on a solid `--ledge` plank. `hw_collection_archive_apply_kit_covers()` strips `via.placeholder.com` / generic-book URLs and empty uploads. A real cover image uses `object-fit: contain` (never cropped). An empty cover is a clay well painted with the story's `hw_home_h3_cloth` colour (`--hw-cloth-bg`). Title and author come from `hw_home_get_story_card_data()`. Archive routes call `hw_enqueue_design_tokens()`. |
| Ranks | Default sort shows the snapshot rank as a number on the cover. Non-default sorts omit the rank. |

Config keys are `snapshot_key`, `title`, `explanation` (ops/docs only). Source guard: `tests/unit/CollectionArchiveFixesTest.php`.

## Room flag

**H3 clay is the shipped hub** for all visitors and logged-in readers (Batch 2). The Room reading-chair Collections mount is removed; `HW_ROOM_UI` / `hw_room_beta` no longer swap `/collections/`.

## Docs and ops

- Stat labels on cards: [stats-taxonomy.md](stats-taxonomy.md) § Collections H3.
- Build island assets: `npm run build` in `frontend/`.
- Local smoke: `infra/browser/tests/h3-shelf-nav.spec.js`, `infra/browser/tests/collections-9c-spotlight-leaders.spec.js` (spotlight + leaders), `infra/browser/tests/collections-trending-halves.spec.js` (756/48/540 tray at 1440/1920/2560), `infra/browser/tests/collections-no-hero-hover.spec.js` (#1 + spotlight feature no overlay), `infra/browser/tests/collections-kit-plank.spec.js` (leaders visible plank edges match Critically Acclaimed at 1920/1600/1440/1366/390; four desktop segments in view). Shot scripts: `infra/browser/shoot-collections-trending.mjs` → `C:\Users\Tre\hw-trending-12b`; `infra/browser/shoot-collections-hover-v3.mjs` → `C:\Users\Tre\hw-collections-hover` (`*-v3.png`, `plank-measures-v3.json`).