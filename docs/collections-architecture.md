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
| Trending | `CollectionsTrending` (`.hw-coll-trending`) — cinematic **7fr / 5fr** split: #1 lead (280px 2:3 cover, clamp to 360 above 1440, corner rank tab `.rk.top`, title/author/synopsis, Genre/Length/Readers facts, CapStats, Start reading + Follow; no big numeral) + ranks **2–5** list (56px thumbs ≤1920; scales with fluid width above 1920, CapStats, Follow text) | Frontend displays up to **5** from `h3.trending` (PHP still hydrates up to `HW_COLLECTIONS_H3_TRENDING_MAX` = **8**), `h3.trending_href` |
| Shelf rails | `RailSection` + `ShelfRail` — Home rail vars (156px / 24px gap), `Caps stats` (CapStats); Popular uses `Book rank` | `h3.sections[]` where `type === 'rail'` (Popular, Most Readers/Views, Bingeable, Critically Acclaimed, Hidden Gems, Consistently Updated, **Strongest Fans** via `strongest_fandom_ids`) |
| Stat leaders | `LeadersRow` | `sections[]` where `type === 'leaders'` — up to **four** distinct single-card segments from `hw_collections_h3_build_leaders_row()` (`HW_COLLECTIONS_H3_LEADERS_TARGET` = 4). Primary slots: Most Boosted, Most Followed, Highest Rated, Most Recommended; real-data fallbacks fill gaps when a primary has no eligible story after probe skips and ID de-dupe. Fewer than four eligible stories → fewer segments (or the row is omitted if none). One shared kit `Plank` inside `.leaders-track` (see leaders plank lock below). No-image covers use `H3_CLOTH_FALLBACK` (not Home hash cloth). |
| Genre spotlight | `GenreSpotlightH3` | `h3.genre_spotlight` — featured cover uses `Book overlay={false}` (see interaction locks); side-rail cards keep overlays |

Rails require at least `HW_COLLECTIONS_H3_RAIL_MIN` (4) real stories. The stat leaders row is inserted after **Critically Acclaimed** (or before Hidden Gems if that rail is empty).

### Interaction + layout locks (cinematic Collections, stacked after Explore)

| Lock | Rule |
|------|------|
| Content width | Same as Home/Explore: `--h3-hero-cap: 1440px`, `--h3-edge: 48px` → **1344px** plank (`html.hw-h3-home` + `tokens/h3-home.css`). Phone ≤720 uses `--h3-edge: 16px`. |
| Breakpoints | **1180 / 720** only (replaces 1560 / 1100 / 767). |
| Surfaces | D1 Espresso / S1 Deep Flame via `h3-home.css` (same as Home/Explore). Section gap **48px**. No solid boxed card fills (`--h3-card2` / mockup solids) — trending rows use `--h3-line` (text@10%); logged-out Want to Read prompt uses `--h3-prompt-fill` / `--h3-prompt-paper`; WTR count chip uses CapStats faint ink + 10% fill/ring. BUILD-SPEC mockup hex is not authoritative. |
| Trending #1 hover | Lead cover uses `Book overlay={false}` — **no** detail reveal (copy already beside it). Keeps Hover A lift + ember cast; resting cover is ring-only (no cast shadow). |
| Trending ranks | Shared corner tab `.bk .rk` / `.rk.top` (kit from Explore #203). Big numerals `.hw-coll-trending__rn` removed. Frontend list is ranks **2–5**. Above **1920**: thumbs / title / CapStats / Follow scale with fluid content width and the four rows fill the lead cover height; **≤1920** stays dense/pixel-identical. |
| Shared kit | Rank tab, CapStats, plank, rails, button shine — reuse `shared/h3/` exactly; no page copies. |
| Leaders columns | Desktop: four side by side. **≤1180 and ≤720: 2-up**. Phone covers **70px**; title + See all stack. |
| Leaders plank | `.leaders-track` width/left margin sync to Critically Acclaimed’s **visible** plank (`.rail-track > .plank` ∩ `.rail` / `.ssclip` / `.aclip`). |
| Genre spotlight feature | Featured cover uses `Book overlay={false}`. Side-rail cards keep overlays. Internals otherwise unchanged. |
| Want to Read | `WantToReadShelf` after Trending. Payload `want_to_read: { count, items, ids, view_all_url }` is **per-reader and uncached** (null when logged out). Logged-out → login prompt; logged-in empty → section hidden. Shelf × remove (top-left) + shared-kit **check** pin (top-right; already saved). No rank tabs on the shelf. View all → Library `?shelf=want_to_read`. Cover **+/check** also on rails + Trending **lead only** (not list thumbs — too narrow vs rank). Follow stays overlay `.fo` (bottom). Logged-out + → `loginUrl`. |

**Genre spotlight (9c, `spot8a`):** Desktop (**≥1181px**) uses a **~40% feature / ~60% rail** row. Feature is a **cover | text CSS grid** (no overlap). Rail covers stay **kit-sized** (`--kit: 110px`) and the rail viewport width is locked to `N` whole covers where `N = floor(avail / (kit + gap))` (ResizeObserver sets `--spot-vis`; never crop a cover). Arrow paging snaps by whole covers. Plank width is sitewide `--hw-layout-content` (Home optic). Active genre prefers snapshot choice when it has ≥6 stories after probe/`[LOCAL TEST]` filters; otherwise the richest genre. ≤1180: compact cover+copy row; sticky header uses `scroll-margin-top`.

**Trending:** Semantic `.hw-coll-trending`. Desktop **7fr / 5fr** with 48px gap; ResizeObserver matches list height to the #1 cover (disabled ≤720 and for the dense 1441–1920 band; re-enabled above 1920 so scaled rows fill the lead). PHP still returns up to **8**; the island shows **5**. Styles in `collections-h3-trending.css`. Dead tra/trb/trc / unused picker B–C CSS removed from `collections-h3-v8.css`.

## Shared shelf primitives

Home, Collections, and Explore share shelf chrome and interaction from `frontend/src/shared/h3/` (P0b / P1 — #189 / #180). `shelf.tsx` is also re-exported for legacy imports at `sections/home/h3/h3ShelfPrimitives.tsx`:

- **`ShelfRail`** — horizontal track, arrow paging, pointer drag, keyboard nav (card host is `.books`, not `.rail-track`).
- **`Book`**, **`Caps`**, **`Sh` / `Sh3`**, **`Lnk`**, **`H3ShelfProvider`** — cover sizing, preview modal hook, follow boot. Optional `Book wtrPin` mounts shared **`WantToReadPin`** (+/check, top-right) via `WantToReadKitProvider`.
- **`WantToReadPin` / `WantToReadKitProvider`** — Collections membership toggle (`hw_set_reader_status`); not used as a second Follow.
- **`Plank`**, ThemeDots, FollowPill, spine, and shared CSS — `frontend/src/shared/h3/` (`h3-tokens.css`, `h3-components.css`).

Collections imports `home-h3.css` for reader tokens and nav chrome; layout/trending skins live in `collections-h3-layout.css`, `collections-h3-v8.css`, `collections-h3-trending.css`. Explore keeps layout-only rules in `explore-shelf.css` (continuous `--h3-bg` canvas; no e7 paint fork).

## Collection archive pages (`/collections/{slug}/`)

Shared PHP template: `hw_collection_archive_render()` in `PHP/HearthWriteCollections.php` (all shelves — Trending, Strongest Fans, Critically Acclaimed, etc.).

| Rule | Behavior |
|------|----------|
| Header | Title only (`hw-collection-archive__head` → `<h2>`). No on-page caption/`description` from the config map. Meta description for SEO still comes from `HearthWriteSeoTitles.php` (title-based sentence). |
| Covers | `hw_collection_archive_apply_kit_covers()` strips `via.placeholder.com` / generic-book URLs and empty uploads; cards use the shared cloth imprint (`hw_home_h3_cloth` / same colours as hub `H3_CLOTH_FALLBACK`). Never crop a cover (`object-fit: cover` on real images only). Archive routes call `hw_enqueue_design_tokens()` + `hw_reader_palette_boot('hw-h3-home', …)` so reader palette / cloth paint matches renovated hubs. |
| Ranks 1–3 | File medals (`rank-gold/silver/bronze.svg`) only when the asset is readable. Those SVGs were removed from `assets/icons/recraft-genres-ranks/`; `hw_icon_asset_url()` returns empty → `hw_home_card_rank_markup()` falls back to the numeric kit badge (`.hw-home-card-rank--top`). |

Config keys are `snapshot_key`, `title`, `explanation` (ops/docs only). Source guard: `tests/unit/CollectionArchiveFixesTest.php`.

## Room flag

**H3 9c is the shipped hub** for all visitors and logged-in readers. Per-user `hw_room_beta` still ramps Room on other surfaces (home, library, …) but does **not** switch Collections to `CollectionsRoom`. QA or global rollout uses `?hw_room=1` (when allowed) or `define('HW_ROOM_UI', true)` to paint the legacy Room reading-chair hub (`docs/design/room/README.md`).

## Docs and ops

- Stat labels on cards: [stats-taxonomy.md](stats-taxonomy.md) § Collections H3.
- Build island assets: `npm run build` in `frontend/`.
- Local smoke: `infra/browser/tests/h3-shelf-nav.spec.js`, `infra/browser/tests/collections-9c-spotlight-leaders.spec.js` (spotlight + leaders), `infra/browser/tests/collections-trending-halves.spec.js` (equal halves at 1440/1600/1920; #1 numeral size), `infra/browser/tests/collections-no-hero-hover.spec.js` (#1 + spotlight feature no overlay), `infra/browser/tests/collections-kit-plank.spec.js` (leaders visible plank edges match Critically Acclaimed at 1920/1600/1440/1366/390; four desktop segments in view). Shot scripts: `infra/browser/shoot-collections-trending.mjs` → `C:\Users\Tre\hw-trending-12b`; `infra/browser/shoot-collections-hover-v3.mjs` → `C:\Users\Tre\hw-collections-hover` (`*-v3.png`, `plank-measures-v3.json`).