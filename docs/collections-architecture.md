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
| Trending | `CollectionsTrending` (`.hw-coll-trending`) — one 448px tray, radius 22: **756 / 48 / 540** at the 1344px column (lead | gutter | ranks 2–5). #1 is a 268×402 cover, title, author, genre pill, blurb, Views + chapters, Start reading + Follow. The #1 numeral is an 80×76 deboss well at the bottom-right of the lead (16px from the panel’s right edge, 16px above the shelf). Rows are 112px with a 38×46 deboss well, 64×96 cover, title, author, one stats line, Follow. One kit plank is flush to the tray (9px top, 3px lip, face in the remaining plank height, chamfer off on this tray only). | Frontend displays up to **5** from `h3.trending` (PHP still hydrates up to `HW_COLLECTIONS_H3_TRENDING_MAX` = **8**), `h3.trending_href` |
| Shelf rails | `RailSection` + `ShelfRail` — Home rail vars (156px / 24px gap), `Caps stats` (CapStats); Popular uses `Book rank` | `h3.sections[]` where `type === 'rail'` (Popular, Most Readers/Views, Bingeable, Critically Acclaimed, Hidden Gems, Consistently Updated). Strongest Fans stays on its archive page only (Batch 2 hub lock). |
| Stat leaders | `LeadersRow` | `sections[]` where `type === 'leaders'` — up to **four** distinct single-card segments from `hw_collections_h3_build_leaders_row()` (`HW_COLLECTIONS_H3_LEADERS_TARGET` = 4). Primary slots: Most Boosted, Most Followed, Highest Rated, Most Recommended; real-data fallbacks fill gaps when a primary has no eligible story after probe skips and ID de-dupe. Fewer than four eligible stories → fewer segments (or the row is omitted if none). One shared kit `Plank` inside `.leaders-track` (see leaders plank lock below). No-image covers use `H3_CLOTH_FALLBACK` (not Home hash cloth). |
| Genre spotlight | `GenreSpotlightH3` | `h3.genre_spotlight` — featured cover uses `Book overlay={false}` (see interaction locks); side-rail cards keep overlays |

Rails require at least `HW_COLLECTIONS_H3_RAIL_MIN` (4) real stories. The stat leaders row is inserted after **Critically Acclaimed** (or before Hidden Gems if that rail is empty).

### Interaction + layout locks (cinematic Collections, stacked after Explore)

| Lock | Rule |
|------|------|
| Content width | Same as Home/Explore: `--h3-hero-cap: 1440px`, `--h3-edge: 48px` → **1344px** plank (`html.hw-h3-home` + `tokens/h3-home.css`). Phone ≤720 uses `--h3-edge: 16px`. |
| Breakpoints | **1180 / 720** only (replaces 1560 / 1100 / 767). |
| Surfaces | **Batch 2 clay** via `h3-home.css` → Batch 1 `--room` / `--surface` / `--well` / `--raised` / `--recess`. Section gap clay-dense. Trending is one raised tray; the rank list is a recessed well on the right. Logged-out Want to Read prompt uses clay well/paper. No page title, Best Story panel, time-range switch, or streak. |
| Trending #1 | 268×402 kit cover (real image or cloth fallback). No hover reveal, no rank tab, no numeral above the title. The #1 deboss sits in the bottom-right of the lead and does not cover the title or buttons. |
| Trending ranks | Rows **2–5** only. Each numeral is a debossed well (38×46, 30px Cormorant), not a corner tab. Light-theme row numerals stay the frozen cream-on-tan mix. Hover paints the row (ember wash, cover lift, Follow fill). |
| Shared kit | Rank tab, CapStats, plank, rails, button shine — reuse `shared/h3/` exactly; no page copies. |
| Leaders columns | Desktop: four side by side, equal card boxes (header min-height matches the 32px See all pill, including when a segment has no href). **≤1180 and ≤720: 2-up**. Phone covers **70px**; title + See all stack. |
| Leaders plank | Each leader card carries the shared `.cplank` at the card width. No width sync to another shelf. |
| Genre spotlight feature | Featured cover uses `Book overlay={false}`. Side-rail cards keep overlays. Internals otherwise unchanged. |
| Want to Read | `WantToReadShelf` after Trending. Payload `want_to_read: { count, items, ids, view_all_url }` is **per-reader and uncached** (null when logged out). Logged-out → login prompt; logged-in empty → section hidden. **26px × remove** top-left **visible at rest**; shared-kit check pin top-right (already saved — not a filled orange bookmark toggle). No rank tabs. View all → Library `?shelf=want_to_read`. Cover +/check on rails. Trending uses Follow only (no Want to Read pin on the lead). |

**Genre spotlight (9c, `spot8a`):** Desktop (**≥1181px**) uses a **5fr / 7fr** feature / rail row, gap 38px, top-aligned. Feature is a **cover | text CSS grid** (no overlap). The feature cover top and plank top match the rail covers and rail plank (13px track padding, 156×234 cover). Copy stays inside that cover band so it does not drop the shelf. Rail covers are **156px**. ResizeObserver sets `--spot-vis` so paging lands on a cover edge. Active genre prefers snapshot choice when it has ≥6 stories after probe/`[LOCAL TEST]` filters; otherwise the richest genre. ≤1180: compact cover+copy row; sticky header uses `scroll-margin-top`.

Leader cards reserve a dedicated column for the existing kit cover without inheriting shelf-track padding. In narrow phone cards, details move below the cover rather than getting squeezed or covered; the two-up grid and cover artwork, size, and interactions stay unchanged. Long leader, trending, shared cover, and genre-feature titles truncate within two lines; genre-feature copy no longer has a three-line title exception. The scoped Ember-light wash preserves dark/other theme packs.

**Trending:** Semantic `.hw-coll-trending`. Desktop tray is **448px** tall inside the 1344px column: lead **756**, gutter **48**, list **540**. The plank chamfer is turned off on this tray only (a shared square prop would grow every island’s gzip budget). It hangs 12px below the tray so the next section’s 30px margin starts at the shelf bottom. PHP still returns up to **8**; the island shows **5**. Styles in `collections-h3-trending.css`. The 756/540 split scales with the column; `.hw-h3` clips horizontal overflow below the desktop column.

## Shared shelf primitives

Home, Collections, and Explore share shelf chrome and interaction from `frontend/src/shared/h3/` (P0b / P1 — #189 / #180). `shelf.tsx` is also re-exported for legacy imports at `sections/home/h3/h3ShelfPrimitives.tsx`:

- **`ShelfRail`** — horizontal track, arrow paging, pointer drag, keyboard nav (card host is `.books`, not `.rail-track`).
- **`Book`**, **`Caps`**, **`Sh` / `Sh3`**, **`Lnk`**, **`H3ShelfProvider`** — cover sizing, preview modal hook, follow boot. Optional `Book wtrPin` mounts shared **`WantToReadPin`** (+/check, top-right) via `WantToReadKitProvider`.
- **`WantToReadPin` / `WantToReadKitProvider`** — Collections membership toggle (`hw_set_reader_status`); not used as a second Follow.
- **`Plank`**, ThemeDots, FollowPill, spine, and shared CSS — `frontend/src/shared/h3/` (`h3-tokens.css`, `h3-components.css`).

Collections imports `home-h3.css` for reader tokens and nav chrome; layout/trending skins live in `collections-h3-layout.css`, `collections-h3-v8.css`, `collections-h3-trending.css`. Cover shelves use the shared `.shelf.clay-rail` well (same component as Home). Section actions are the shared clay pill (`.sh .lnk`, `--clay-press`). Collections ports the locked clay source in `docs/design/clay-handoff/source/pages/w1-pages_collections/`. Explore keeps layout-only rules in `explore-shelf.css` (continuous `--h3-bg` canvas; no e7 paint fork).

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