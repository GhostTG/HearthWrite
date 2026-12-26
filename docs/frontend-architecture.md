# Hearthwrite frontend architecture

WordPress remains the CMS, auth, snapshots, and write path. The Vite app in [`frontend/`](../frontend/) is a **catalogued presentation layer** mounted into shortcodes as islands.

Related: [`frontend-catalog.md`](frontend-catalog.md), [`homepage-architecture.md`](homepage-architecture.md), [`css-system.md`](css-system.md).

## Rules

- Same origin. Dev Vite proxies `/wp-json` and `/wp-admin/admin-ajax.php` to XAMPP (`http://localhost/WordPressWebsite`). Production build is enqueued from the child theme `app/` folder.
- One write path: existing PHP AJAX handlers (`hw_story_nonce`). Do not reimplement interactions in React.
- Snapshot lists stay snapshot-backed. `GET hw/v1/home` hydrates IDs only.
- Shortcode tags, AJAX actions, permalinks, and meta keys stay public contracts.
- Global nav stays PHP (sitewide chrome + auth/search AJAX). Chrome is **`wnav wnav--c`** clay bar (`CSS/tokens/hw-nav-clay.css` + `hw-nav-clay-dd.css` + `HearthWriteGlobalNav-glue.css`; clay tokens in `hw-clay.css`). IA: Explore, Collections, Library, Communities, More (`<a class="has-menu">` + hanging card — not a `<button>`; wordmark is Home). Tools: recessed search (submits to `/explore/?search=`), Write (primary shine, white text), day/night switch (dark/light only), notifications, account. Active link is a raised clay control; sticky flush to the viewport top (admin bar aware); hide-on-scroll-down / show-on-scroll-up via `is-nav-*` + transform. Public footer on every front page is the theme clay strip `.foot.cfoot` (`hw_legal_footer_html()`). Home does not mount a second footer. React mounts **inside** the shortcode, not as the document — **except** when the React homepage shell is active (see below).
- **Phone (`max-width: 767px` for bar collapse / hanging sheet; tab bar still cuts at 720)** uses that same clay bar plus a bottom tab bar. The hamburger opens a hanging `.wnav-sheet` (not a drawer; close X is a single ring) with the same primary order (Home → Explore → Collections → Library → Communities → Write) and More secondary list without Communities. The chapter reader hides the tab bar on phone and keeps the shared clay nav on desktop. List-then-detail (messages, communities) is a phone view of the same island, not a second route. Phone UI is a different composition, not a column stack of the desktop scene: `usePhone()` branches in section components, shared pieces live in `frontend/src/phone/` (`PhoneRail`, `PhoneRow`, `PhoneSheet`, `PhoneAction`), and `phone-layouts.css` only covers chrome spacing. Desktop at **≥721px** keeps the header layout and **hard-hides** `.hw-phone-tabbar` / Studio FAB / hump (glue kill-switch). Touch targets on phone are at least 44px. One primary action per screen, cleared of the tab bar.
- Islands compose **catalog sections**. They do not own palettes, type, or card skins. No hex or one-off `font-size` in island files.
- **One paint owner per page.** If a React flag is on, that surface’s legacy PHP CSS/JS must not enqueue. New UI for a React hub goes in `frontend/` (tokens → primitives → components → sections → island). Do not add card skins or hex to PHP CSS for Home / Explore / Collections / Library / social hubs.
- Discovery and social React flags are **on by default**. PHP HTML fallbacks stay until the local soak window ends (**2026-09-08**; logged-in walk 2026-09-05). Disable with `define('HW_*_REACT', false)` or QA `?hw_ui=php` (admins / `WP_DEBUG` logged-in). Do not delete fallback presentation yet.
- Author Dashboard PHP is lazy-loaded (`kchw_hw_load_author_dashboard()` in `functions.php`) on `/studio/`, matching `hw_ad_` / `hw_cs_` / `hw_import_` AJAX, and `hearthwrite/v1/analytics` REST — not on every front request.
- Settings hub PHP (`HearthWriteSettings.php`) is lazy-loaded on `/settings/`, `hw_settings_*` AJAX, and the pending-delete cron. Sitewide status/privacy/orphan checks stay in [`HearthWriteAccountSafety.php`](../wp-content/themes/kadence-child/PHP/HearthWriteAccountSafety.php).
- RPG profile page PHP is lazy-loaded on `/profile/` and `hw_profile_*` / `hw_save_reader_genres` AJAX. Nav URLs, avatars, and progression titles stay in [`HearthWriteProfileHelpers.php`](../wp-content/themes/kadence-child/PHP/HearthWriteProfileHelpers.php).
- Weekly Prompt keeps `HearthWriteArena.php` + Data + Progress always loaded (homepage card, cron XP, profile/nav stats). Hub UI (`HearthWriteArenaRender.php`), AJAX, and admin screens load on `/writing-arena/`, `hw_arena_*` AJAX, and wp-admin. Hub paint is the Vite CSS island `weekly-prompt` (shared H3 kit + mockup-B layout); markup and soft-nav stay PHP.
- Guidebook article seed (`HearthWriteGuidebookSeed.php`) loads on admin seed bootstrap and the CLI refresh tool — not on every front request. Hub HTML (`HearthWriteGuidebookRender.php`) loads on `/guidebook/`. CPT, `/help/` redirect, and topic URLs stay in `HearthWriteGuidebook.php`.
- Job Board keeps quarantine, catalog, claim/settle hooks, and URLs in `HearthWriteQuestBoard.php`. Hub UI (`HearthWriteQuestBoardRender.php`) loads on `/job-board/` and `hw_calling_claim`. CallingStore stays always-loaded so discovery quarantine still sees peer claims.
- Rankings scoring helpers (`hw_rankings_category_defs`, `hw_rankings_resolve_ids_for_category`) stay always-loaded for Collections React. `/rankings/` still 301s to Collections.
- Progression icons (`HearthWriteProgressionIcons.php`) stay always-loaded. Seals/medals/path panels (`HearthWriteProgressionRender.php`) load on `/profile/` and `/studio/`.
- Collection **archive** uses Homepage CSS (cards) + `HearthWriteCollectionArchive.css`. It does **not** enqueue the Collections hub sheet/JS.
- PHP fallback HTML for React-owned hubs is lazy-loaded (`hw_*_load_php_render()`): [`HearthWriteHomepageRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteHomepageRender.php), [`HearthWriteExploreRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteExploreRender.php), [`HearthWriteCollectionsRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCollectionsRender.php), [`HearthWriteLibraryRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteLibraryRender.php). Default-on React never parses those files. Payload/REST/archive stay always-loaded. Do not delete the fallback HTML until after a soak.
- Community board HTML (`HearthWriteCommunityRender.php`) is lazy-loaded via `hw_community_load_php_render()` on `/story/`, `/suggestions/`, and `?hw_space=` PHP rooms. Tables, reputation, AJAX, and `hw_community_space_url` stay always-loaded in [`HearthWriteCommunity.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCommunity.php). The React communities hub does **not** parse the board HTML. Do not strip Community CSS from `is_singular('story')`.
- Messages PHP inbox HTML (`HearthWriteMessagesRender.php`) loads only when Messages React is off (`hw_messages_load_php_render()`). `hw_dm_*` helpers, tables, and AJAX stay in [`HearthWriteMessages.php`](../wp-content/themes/kadence-child/PHP/HearthWriteMessages.php). Profile may still enqueue Messages CSS for PHP profile chrome.
- Notifications PHP chrome (`HearthWriteNotificationsRender.php`) loads via `hw_notifications_load_php_render()` on the PHP `/notifications/` fallback, `/profile/` activity cards, and `/settings/` prefs form. Insert/fanout/prefs storage and AJAX stay in [`HearthWriteNotifications.php`](../wp-content/themes/kadence-child/PHP/HearthWriteNotifications.php). The React notifications hub does **not** parse this file.
- Story/chapter presentation HTML (`HearthWriteStoryHeroRender.php`) loads via `hw_story_hero_load_php_render()` on singular `story` / `chapter` and the `hearthwrite/v1/chapter-reader` REST callback. Word-count catalog helpers, `save_post_chapter` hooks, REST **registration**, and reader JS enqueue stay in [`HearthWriteStoryHeroShortcode.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStoryHeroShortcode.php). Homepage and Explore do **not** parse the hero HTML. This is not a Story React island.
- First-class social v2 (`HearthWriteSocialCore.php`, `HearthWriteSocialPosts.php`, `HearthWriteSocialApi.php`) is lazy-loaded (`kchw_hw_load_social_v2()` in `functions.php`) on `/communities/`, `/social/`, `hw/v1/social/*` REST, and `hw_social_*` write AJAX (not member follow). React flags and shells stay in [`HearthWriteSocialReact.php`](../wp-content/themes/kadence-child/PHP/HearthWriteSocialReact.php). Member follow/friends/blocks stay in [`HearthWriteSocialGraph.php`](../wp-content/themes/kadence-child/PHP/HearthWriteSocialGraph.php). Story Community tab and `?hw_space=` rooms do **not** parse social v2.
- `HearthwriteCore` (`hw_enqueue_core_frontend_data`) is skipped on React-owned hubs (islands already localize `hw_story_nonce`). It still loads on story, chapter, profile, PHP social rooms (`?hw_space=`), and other PHP surfaces.

## One paint owner (leftover enqueue)

When a React island owns the page, skip the corresponding PHP sheets. Explore/Collections React must **not** pull [`HearthWriteHomepage.css`](../wp-content/themes/kadence-child/CSS/HearthWriteHomepage.css) (that leak was the dual-token jumble). `kchw_hw_side_panels_active()` is false for React Home / Explore / Collections hubs; collection **archive** still uses Homepage CSS.

| React flag | Skip | Keep |
|------------|------|------|
| `HW_HOMEPAGE_REACT` | `HearthWriteHomepage.css`, side-panel/hearth-flanks markup | Shell CSS + island |
| `HW_EXPLORE_REACT` | Homepage CSS, `HearthWriteExplore.css` / `.js` | Explore React shell + island |
| `HW_COLLECTIONS_REACT` | Homepage CSS, Collections hub CSS/JS on the hub | Collections React shell + island; archive still uses Homepage CSS + `HearthWriteCollectionArchive.css` (not the hub sheet) |
| `HW_COMMUNITIES_REACT` | `HearthWriteCommunity.css` + explore JS on the hub | Story Community tab; `?hw_space=` PHP rooms |
| `HW_MESSAGES_REACT` | Messages PHP CSS/JS on `/messages/` | Profile may still enqueue Messages CSS for PHP profile chrome |
| `HW_NOTIFICATIONS_REACT` | Notifications PHP CSS/JS on `/notifications/` | — |
| `HW_LIBRARY_REACT` | `HearthWriteLibrary.css` / `.js` on `/library/` | PHP HTML fallback (`?hw_ui=php`); custom-list **writes** stay AJAX |

Do not strip Community CSS from `is_singular('story')`.

## Folder layout

```
frontend/src/
  tokens/       grouped CSS variables + tokens.ts
  theme/        ember | midnight | parchment remaps only
  primitives/   Text, Button, Surface, Stack, Cluster, Icon
  components/   StoryCard, Rail, HeroSlide, GenreChip, PromptBand, ContinueCard
  visual/       procedural 2.5D object system (BookSpine, ShelfScene, materials)
  sections/     one file per section id (home.hero, …)
  islands/      thin mounts (home/main.tsx)
  types/        DTOs matching REST JSON
  catalog/      machine-readable index
  mocks/        Storybook / vite-dev payloads
```

Object rendering conventions: [`visual-object-system.md`](visual-object-system.md).

## Feature flags

Shared helper for React islands: `hw_react_flag_enabled()` in [`HearthWriteCoreFoundation.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCoreFoundation.php). Order: `?hw_ui=php|react` (QA) → `HW_*_REACT` constant if defined → `apply_filters(..., true)`. `HW_ROOM_UI` is not a React island flag and does not use that helper.

| Flag | Default | Notes |
|------|---------|--------|
| `HW_ROOM_UI` | **off** | `hw_room_ui_enabled()` in [`HearthWriteRoom.php`](../wp-content/themes/kadence-child/PHP/HearthWriteRoom.php). Order: `?hw_room=1\|0` (QA) → `HW_ROOM_UI` if defined → user meta `hw_room_beta` → `apply_filters('hw_room_ui_enabled', false)`. When on, stamps `html[data-hw-room="1"]` and body class `hw-room`, and enqueues `kchw-hw-room-tokens` via `hw_room_request_paint_enabled()` (hub pages excluded when enablement is `hw_room_beta` only — see below). Per-surface: `hw_room_surface_enabled()`. QA: `manage_options`, any logged-in user when `WP_DEBUG`, or any visitor when local `HW_ROOM_QA_ANY_VISITOR` is true. `?hw_room=0` beats the constant. wp-admin is never stamped. Optional `HW_ROOM_SURFACES` comma list limits surfaces. **Shipped hubs:** `/collections/` and `/explore/` always mount clay H3 / Explore shelf (Batch 2). Room Explore/Collections mounts were removed; `HW_ROOM_UI` no longer swaps those hubs. Explore REST lists also skip probe / `[LOCAL TEST]` stories via `hw_explore_skip_story()` (same as `hw_home_o3_skip_story`). |
| `HW_HOMEPAGE_REACT` | **on** | `hw_homepage_react_enabled()` |
| `HW_COLLECTIONS_REACT` | **on** | `hw_collections_react_enabled()` |
| `HW_EXPLORE_REACT` | **on** | `hw_explore_react_enabled()` |
| `HW_COMMUNITIES_REACT` | **on** | `hw_communities_react_enabled()` |
| `HW_FEED_REACT` | **on** | `hw_feed_react_enabled()`; `[hearthwrite_feed]` · `/social/` (not `/` or `/feed/`) |
| `HW_MESSAGES_REACT` | **on** | `hw_messages_react_enabled()` |
| `HW_NOTIFICATIONS_REACT` | **on** | `hw_notifications_react_enabled()` |
| `HW_LIBRARY_REACT` | **on** | `hw_library_react_enabled()`; `[hearthwrite_library]` · `/library/` |
| Kill switch | — | `define('HW_*_REACT', false)` in `wp-config.php` |
| QA | — | `?hw_ui=php` forces PHP fallback; `?hw_ui=react` forces the island. `manage_options`, or any logged-in user when `WP_DEBUG` |

When the homepage flag is on, `[hearthwrite_homepage]` outputs `#hw-home-root` and does not load `HearthWriteHomepageRender.php`. PHP carousel HTML stays as the fallback (`?hw_ui=php` or constant `false`) via `hw_homepage_load_php_render()`. Do not delete that presentation until after a staging soak.

When the collections flag is on, `[hearthwrite_collections]` mounts `#hw-collections-root` and does not load hub carousel HTML (`HearthWriteCollectionsRender.php`). Collection **archive** (`/collections/{slug}/`) stays PHP in `HearthWriteCollections.php`. On the Collections page itself, `hw_collections_react_shell_active()` swaps in `PHP/templates/collections-react-shell.php` (global nav + H3 shell only) so Kadence entry titles never paint. The default hub is **Collections H3 9c** (`CollectionsH3.tsx`): Trending (`CollectionsTrending` / `.hw-coll-trending` — 448px tray, 756/48/540, #1 bottom-right deboss, ranks **2–5**, Trending-scoped square plank), full-width H3 shelf rails at Home cover size (156px) with CapStats (Popular ranked), a stat **leaders** row (up to four distinct desktop columns; 2-up ≤1180; `.leaders-track` syncs to Critically Acclaimed’s **visible** kit plank), Hidden Gems, Consistently Updated, and serif-tab Genre spotlight (`spot8a`; featured cover also `overlay={false}`). Content width matches Home/Explore (1344). Rails reuse `frontend/src/shared/h3/shelf.tsx` exactly (no page copies). Leaders use one shared kit `Plank`; no-image covers use `H3_CLOTH_FALLBACK`. Want to Read (`WantToReadShelf`) sits under Trending from the uncached `want_to_read` REST field (`count` / `items` / `ids` / `view_all_url`); View all deep-links Library `?shelf=want_to_read`. Shared-kit `Book wtrPin` / `WantToReadPin` puts +/check top-right on rails and Trending covers (Follow stays overlay `.fo`). Want to Read shelf uses the 26px × remove only (no second pin toggle). Batch 2 removed the Room Collections mount. See [`collections-architecture.md`](collections-architecture.md) § Interaction + layout locks.

When the Explore flag is on, `[hearthwrite_explore]` mounts `#hw-explore-root` and does not load PHP filter chrome (`HearthWriteExploreRender.php`). Explore REST stays in `HearthWriteExplore.php` (`count_only` in `HearthWriteExploreCount.php`). `hw_explore_react_shell_active()` swaps in `PHP/templates/explore-react-shell.php`. Architecture stays **search, filters, and live paginated results** (`hw/v1/explore/filters`, `hw/v1/explore/stories` with `card` CardDTO, no `card_html`). Probe / `[LOCAL TEST]` titles are excluded at query level (`hw_explore_probe_where` / `posts_where`) and again via `hw_explore_skip_story()` (same patterns as Home O3 / `hw_home_o3_skip_story`); Explore loads the O3 helpers through `hw_home_require_o3_module()` when needed so REST never leaks probe posts. Card DTOs clear `cover` when there is no real upload (`hw_spine_cover_attachment`) and may include `cloth` so shelves paint the typeset cloth fallback instead of grey `via.placeholder` / Room synthetic images. Card DTOs also carry `chapters` (published chapter count) for shared `CapStats`. The default paint is the shelf wall (`ExploreShelf` on the shared H3 kit: 1344px / 8-col grid, Home `.rk` rank tabs on lane sorts, title + `CapStats` captions with no author) plus a **centered filter modal** (`ExploreFilterPanel` portaled over a full-page dimmed backdrop that covers the clay nav). The Option A hero is title-inline: Explore + compact **42px** (`--hw-btn-h`) search field + Filters + Search on one row; lanes and the story count sit directly underneath. On phone (≤720) the same modal stacks to one column and scrolls with a pinned footer — not a dropdown and not a full-screen sheet. Focus trap, Esc, backdrop click, and body scroll lock apply on every viewport. Genre chips keep single-line labels (Science Fiction does not wrap). Tokens from `activeChips()` (draft while the modal is open; default `any`/`all`/`none` never become chips), Filters `N active` badge (`aria-controls="hw-explore-panel"`), Enter/Search only (no search-as-you-type). Live match count uses the same stories route with `count_only=1` (`fetchExploreCount`, 250ms debounce + session memo; PHP returns `{ total, preview }` with a 5-minute `count:` transient). Small-card cover click opens shared **M1c** (`StoryModalProvider` / `StoryModalM1c` in `frontend/src/shared/story-modal/`); hover is plain lift + WTR pin (Hearth scrim blurb and Room `hw-exr__overlay` hover-reveal removed). `readExploreQueryFromUrl` / `syncExploreQueryToUrl` cover every stories-API field; Apply and chip removes `pushState`, lane/sort/page `replaceState`; legacy `?tag=` still hydrates via `placeTagSlugsInCategories`. Reserved URL keys include `match` / `genres` / `theme` (aliases map into genre match mode and genres); default tokens `any` / `all` / `none` never hydrate into chips or the Filters badge count. Batch 2 deleted the ExploreRoom mount — Explore always paints `ExploreShelf`. The Explore shell enqueues reader tokens and sets `html[data-hw-palette]` the same way Home does. Catalog sections: `explore.shelf`, `explore.filters`.

When social React flags are on, communities / feed / messages / notifications use `PHP/templates/social-react-shell.php` and islands `communities`, `feed`, `messages`, `notifications`. REST: `hw/v1/social/*`. The communities shell is **off** for `?hw_space=` story/genre rooms so PHP board HTML can paint. See [`social-system.md`](social-system.md).

When the Library flag is on, `[hearthwrite_library]` mounts `#hw-library-root` and does not load PHP shelf HTML (`HearthWriteLibraryRender.php`). `hw_library_react_shell_active()` swaps in `PHP/templates/library-react-shell.php`. Batch 3 paints **clay L1** (`LibraryApp` + `LibraryReadingSlab` / `LibraryShelfSlab` / `LibraryListsSlab`): title + shelved count, Currently reading carousel, then a tab slab (Want to Read default → Finished / On hold / Dropped / History / My lists) with cover grid + CapStats (no author). Reuses Batch 1 `.lib-slab` / `.lib-tabs` / `.cbtn`. Data: `GET hw/v1/library` (`continue_items`, status `shelves` as CardDTOs, `history`, read-only `lists`). Custom-list create/toggle stay existing AJAX (`hw_create_custom_list`, `hw_toggle_custom_list_story`); shelf remove uses `hw_set_reader_status` with `none`. Catalog sections: `library.continue`, `library.shelves`, `library.history`, `library.lists`.

### React homepage page shell

When `hw_homepage_react_enabled()` is true **and** the front page contains `[hearthwrite_homepage]`, `hw_homepage_react_shell_active()` swaps in [`PHP/templates/home-react-shell.php`](../wp-content/themes/kadence-child/PHP/templates/home-react-shell.php) via `template_include`.

The shell renders:

1. Kadence `get_header()` (Hearthwrite global nav via `kadence_before_header`)
2. `<main id="hw-home-react-main" class="hw-home-react-shell">` with `#hw-home-root` only
3. Kadence `get_footer()`

Body classes: `hw-homepage-react`, `hw-homepage-react-shell`, `hw-hide-entry-title`, `content-style-unboxed`.

Assets enqueue on `wp_enqueue_scripts` through `hw_homepage_prepare_react_island_assets()` (boot inline script + Vite island). Shell layout CSS: [`HearthWriteHomepageReactShell.css`](../wp-content/themes/kadence-child/CSS/HearthWriteHomepageReactShell.css). Live H3 Home uses `--home-col` / `--h3-plank-w` capped at **1344** (tray 1382). Other hubs keep sitewide `--hw-layout-content` (viewport − 2×48, max 2464).

The shortcode path (island inside Kadence content column) remains as a fallback when the shell is off; `frontend/src/index.css` keeps legacy `100vw` breakout rules scoped to `body.hw-homepage-react:not(.hw-homepage-react-shell)`.

## REST

`GET /wp-json/hw/v1/home` — public, cookie-aware (continue-reading uses the current guest/user). Built by `hw_home_build_public_payload()` in [`HearthWriteHomepage.php`](../wp-content/themes/kadence-child/PHP/HearthWriteHomepage.php). **No** `card_html`. **No** ranking SQL. Home `wp_head` prefetches this URL with `credentials` **and** `_wpnonce` / `X-WP-Nonce` (preload href includes `_wpnonce` so Chromium cannot reuse a guest body for the signed-in fetch).

JSON keys include `hero_slides`, `prompt`, `genres`, `continue`, `continue_items`, `latest`, `followed_updates`, `trending`, `popular`, `hidden_gems`, `most_boosted`, `new_this_week`, `quick_reads`, `rising_writers`, `reading_ritual`, `flags`, `cta`, and `h3` (hero ids, per-story rows, genre stacks, author sets, follow map, footer). H3 is the mounted homepage. See [`homepage-architecture.md`](homepage-architecture.md).

Dummy/SVG hero slides are omitted unless `WP_DEBUG`.

On local/development, `GET hw/v1/home` also sets `flags.preview_fill` and may pad `featured_stories`, `continue_items`, `latest`, and `followed_updates` with presentation-only dummy cards (negative IDs, `is_dummy: true`). Dummy rows never write the snapshot. H3 drops them before paint.

`GET /wp-json/hw/v1/collections` — public. Built by `hw_collections_build_public_payload()` in [`HearthWriteCollectionsReact.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCollectionsReact.php) with section assembly in [`HearthWriteCollectionsH3.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCollectionsH3.php). Payload: `h3` (`trending` up to `HW_COLLECTIONS_H3_TRENDING_MAX` = **8** from `hw_collections_snapshot_v1` `trending_ids` with Explore hydrate backfill, ordered `sections` rails/leaders, `genre_spotlight`), mirrored top-level `genre_spotlight`, `flags.layout` = `h3_9c`. Snapshot lists (`popular_ids`, `bingeable_ids`, …) hydrate via `hw_home_hydrate_snapshot_ids`; Explore sorts (`most_readers`, `most_views`, `highest_rated`, `most_followed`) via `hw_explore_query_stories`; Most Boosted via `hw_home_r14_most_boosted`. Probe / `[LOCAL TEST]` rows skip via `hw_collections_h3_skip_card()`. Rails with fewer than four real stories are omitted; the leaders row targets up to four distinct segments (`HW_COLLECTIONS_H3_LEADERS_TARGET`) and is omitted when empty. Desktop leaders stay four columns side-by-side with the painted plank edges matched to Critically Acclaimed (not the max-content track). No dummy padding on H3 rails.

`GET /wp-json/hw/v1/library` — public, cookie-aware continue + shelves + history + custom lists. Built by `hw_library_build_public_payload()` in [`HearthWriteLibraryReact.php`](../wp-content/themes/kadence-child/PHP/HearthWriteLibraryReact.php). Payload: `continue_items` (ContinueDTO via `hw_home_build_continue_card`), `shelves` (Reading / Want to read / Finished / On hold / Dropped as CardDTOs), `history`, `lists` (title + CardDTOs, read-only), `explore_url`, `flags`. **No** `card_html`. Mutations stay PHP AJAX.

Explore:

- `GET hw/v1/explore/filters` — shared taxonomy schema; 5-minute object-cache transient + `Cache-Control: public, max-age=300`.
- `GET hw/v1/explore/stories` — guest responses advertise `Cache-Control: public, max-age=60`; logged-in responses are `private, no-store` because Want-to-Read is personalized. Cover click/tap navigates to the story page (no card preview modal). The Room `?preview={story_id}` one-story payload remains available for other surfaces that still need a chapter opening, but H3 Home / Explore / Collections no longer mount a card modal on it.
- Mutating registry actions that opted into REST (e.g. Want-to-Read) live at `POST hearthwrite/v1/ajax/{action}` via `HearthWriteAjaxRestBridge.php`; admin-ajax aliases remain. Islands use `postRegistryAction()`.

## H3 shared kit (P0 / P0b / P1)

Renovated discovery hubs — **Home (cinematic #200/#201), Collections, and Explore** — share `frontend/src/shared/h3/` (`h3-tokens.css`, `h3-components.css`, `shelf.tsx` including CapStats + cover hover, `spine.tsx`, `follow-pill.tsx`, ThemeDots). Hand-drawn r15c marks live in `frontend/src/shared/hw-icons/` (`HwPackIcon`). Home paint: `HeroCinematic.tsx` + `HomeH3.tsx` with layout CSS `home-h3.css` / `home-cinematic.css` / `home-cinematic-rails.css` and D1/S1 overrides in `frontend/src/tokens/h3-home.css`. CapStats: Rating only when &gt; 0; Views + Chapters always. Reader palettes enqueue from `CSS/tokens/` through `HearthWriteDesignTokens.php` (`hw_enqueue_design_tokens()` — one stylesheet per token file, `filemtime` versions; P0b). Islands import layout CSS only; shelf plank/cover/spine paint is never page-scoped. Hero plank rules live on `.hw-h3 .hero.cin .xfront .plank`; shelf planks on `.hw-h3 .shelf .plank`. Under-plank cast is `.plank::after` (vertical wash + ~56px L/R mask). Shelf planks are `position: sticky` sized to `--h3-rail-visible` (rail `clientWidth`) so ends are the visible content edges — not an overflow clip mid-track. Story shelf (`.shelf.ssh`) clips mid-scroll spines to those plank ends with vertically expanded `clip-path` plus solid `.shelf-band` end shade curtains (no glow/gradient blob); face-out shelves keep `.shelf` `overflow` + `clip-path: inset(0)`. Side arrows (`.snav`) overlay the rail so the plank spans the same L/R as `.W`. Carousel `--sg` is distributed via `fitShelfGap` so page 0 shows a whole number of covers (never crop a cover under the track edge). Shared `SHELF_VARS` keeps `--pin` at `30px` (≤ `--sg`) so the pad floor cannot inflate gaps past the kit spacing. Home Trending keeps the weekly prompt at the **end of the row** (shelf-band aside); the prompt stack is ~180px so the rail stays wide enough for kit `--sg` parity with Recently updated. Under-cover captions (`.cap .t`, `.hw-e7-cap .t`) and StoryCard titles share a one-line ellipsis clamp. Shared `CapStats` and cover rank tabs (`.rk`) live in `shared/h3/` (`shelf.tsx` + `h3-components.css`) so Home and Explore paint the same row. Explore rows lock to 8 columns at ≥1181px content width (24px gap; covers sized to the 1344px plank); below that, `exploreFitRow()` / `fitShelfGap` keep whole covers. Partial last rows stay left-aligned. Explore no longer forks e7 paint tokens (#180); `explore-shelf.css` is layout + continuous `--h3-bg` canvas only; `.hw-e7-w` / `.hw-e7-shelf-rail` use `--h3-plank-w` (48px edge).

## Vite bridge

- Dev: `cd frontend && npm run dev` (mock homepage) or `npm run storybook`.
- Prod: `cd frontend && npm run build` writes hashed assets + manifest to `wp-content/themes/kadence-child/app/` (gitignored).
- PHP: [`HearthWriteFrontendAssets.php`](../wp-content/themes/kadence-child/PHP/HearthWriteFrontendAssets.php) reads the Vite manifest and enqueues `type="module"` JS plus CSS. Island scripts have no `?ver=` query: the filename hash is the cache key, and a query string would load the entry a second time when a lazy chunk imports it.

Bootstrap objects:

- `window.HearthwriteHome` (`restHome`, `restUrl`, `ajaxUrl`, `nonce`, URL helpers)
- `window.HearthwriteCollections` (`restCollections`, `ajaxUrl`, `nonce`, `exploreUrl`, `libraryUrl`, `popularUrl`)
- `window.HearthwriteExplore` (`restStories`, `restFilters`, `ajaxUrl`, `nonce`, `restNonce`, `defaultSort`)
- `window.HearthwriteLibrary` (`restLibrary`, `ajaxUrl`, `nonce`, `restNonce`, `exploreUrl`)
- `window.HearthwriteStoryManager` (`ajaxUrl`, chapter nonce, `storyManagerNonce`, `storyNonce`, `storyId`) on Manage story when the Story Manager flag is on

Fetch with `credentials: 'include'`.

Vite entries: `home`, `collections`, `explore`, `communities`, `feed`, `messages`, `notifications`, `library`, `story-manager`, `studio-shelf`.

`studio-shelf` is the Studio face-out shelf. PHP prints `{ mode, stories }` into the mount, and Stories may add `status` for the first filter. Caption counts use `document.documentElement.lang`, which WordPress sets from the same locale as `number_format_i18n`. The island renders the shared H3 shelf kit (`Book`, `Cap`, `Plank`). `mode: "top"` is Overview: one row fitted to the column, readers and follows. `mode: "wall"` is Stories: as many 156px covers as fit, each row on its own plank, with readers, rating, and chapters. The production build copies those kit modules (`studio-copy` on the module id) and resolves the story modal to `storyModalStub.ts` for this entry, so covers navigate to Manage and the island stays inside its gzip budget. Sharing the kit outright splits the icons chunk and grows the other island budgets.

Story Manager is a flagged island on `/studio/?hw_dashboard=manage&story_id=`. Home stays on Manage and contains the story card, manuscript binder, publish checklist, release rhythm, Story details, and Import. The full-screen desk is `/studio/write/`, with Home, Write, Outline, Timeline, Map, and Pieces modes and a Manuscript, Index, and Boards rail. Search combines `hw_story_manager_search` with loaded chapters, entries, and notes. The URL keeps `mode`, `chapter_id`, `entry`, and `utility`; legacy `mode=records` opens Home with the Index rail and `utility=library` opens Pieces.

Pieces uses a search and segmented category filter over chapters, notes, and Index entries. Notes open in Note Studio, which accepts plain text and formatted HTML; pins are stored per story in the current browser. Entries open in a dossier, and semantic tags persist as `attrs.feature_tag` and `attrs.feature_tag_swatch`. The Pieces header and Index footer open the same lazy-loaded creation dialog. The right pane shows connections rather than a second editing form for a Pieces selection. Its appearance graph counts stored chapter links in both directions, including `appears` links synced from manuscript mentions. Other modes keep the quick-edit inspector.

Map mode stores `map` and `map_marker` rows. A pin links to a location with `pin_of`; an event links to a location with `placed`. Overlapping timeline items in one lane stack on separate lines. `hw_ad_chapter_save` with `meta_only=1` updates summary and purpose without changing manuscript text. A manuscript save retains `data-hw-mention` spans, and the public reader and author preview show the entry's current name as plain text. Word counts follow PHP's `str_word_count`, including a hyphen or apostrophe inside a word. Release rhythm dates unpublished chapters. Saves patch the returned record or links; bootstrap refreshes on conflicts, after import, and after release rhythm. Writes remain on admin-ajax (`hw_ad_chapter_*` for the manuscript and `hw_story_manager_*` for planning records and reader-facing details).

## Later waves (after a default-on soak)

Homepage / Explore / Collections / Library / social hubs are **default-on**. Logged-in soak walk ran **2026-09-05**; keep PHP HTML fallbacks through **2026-09-08**. Do **not** start a Story island yet.

1. **Story page** — needs a story payload GET first; mutations stay on AJAX; keep permalink SSR / JSON-LD.
2. **Chapter reader** — keep PHP first chapter + REST stream + AJAX tracking; React may own chrome later.
3. **Studio, settings, monetization** — last. Quest / Guidebook stay PHP ivory.

## Review gate

No island PR without a catalog entry (token group, component, or section id) and a Storybook story. UI review checks islands against the catalog, not neighboring PHP CSS.

`RoomDefs` (`frontend/src/visual/room/RoomDefs.tsx`) imports `assets/room/dist/hw-defs.svg?raw` and renders it only when `data-hw-room="1"`. Vite dev allows that theme path (`server.fs.allow` includes the repo root). Islands do not import it until a later slice mounts it, so a flag-off build does not ship the sprite.

## Room frontend CI

Pull requests into `develop` that touch `frontend/**`, the child theme `CSS/` or `JS/` directories, or `design/assets/**` run [`.github/workflows/frontend-ci.yml`](../.github/workflows/frontend-ci.yml): Node 20, `npm ci`, the ESLint ratchet, `npm run build`, and `node frontend/scripts/check-room-guards.mjs --all`.

`npm run lint` is already red on `develop` (60 errors in 35 files, 2026-10-12). The workflow does not use that command as a failing gate, because it would fail every pull request for files the change did not touch. `node frontend/scripts/eslint-ratchet.mjs` fails only when a per-file, per-rule error count grows past [`frontend/eslint-baseline.json`](../frontend/eslint-baseline.json), or a file outside the baseline reports errors. The backlog may shrink. Lock a lower count with `node frontend/scripts/eslint-ratchet.mjs --update` after a real cleanup.

The guard script rejects new hex outside the token allow-list, stale theme `.min` siblings, drift between the two `--hw-pg-*` mirrors, and unapproved contract edits. Generated `.min.css` and `.min.js` siblings are not hex-scanned: a one-line minify would otherwise report every legacy colour in the file. `--min` still checks that the sibling matches its source, and the source is scanned. Legacy CSS edits without a `:not(.hw-room` guard are reported and do not fail the run. Asset rebuilds for `design/assets/**` and `assets/room/dist/**` run in [`.github/workflows/room-assets-qa.yml`](../.github/workflows/room-assets-qa.yml) (`dist_build.py --no-svgo`, then the budget gate). P0-10 committed scene tokens only, so CI requires each committed dist file to match that rebuild and does not require the covers and scene partial to be committed yet.

Clay checks (style lint, per-island gzip budget, clay shot comparison) run on every pull request into `develop` from [`.github/workflows/clay-checks.yml`](../.github/workflows/clay-checks.yml). They are separate jobs and do not change the ESLint, buildup, or room-guard baselines. Contract: [`ci-clay-checks.md`](ci-clay-checks.md).

Storybook keeps `parameters.a11y.test = "todo"` for existing stories. A Room story fails the accessibility run when its title has a `Room` segment or it is tagged `room`. The two current token specimens (`Tokens/Room page palette`, `Tokens/Room heading font`) stay on the default. `npm run test:storybook:a11y` is not a CI gate: on 2026-10-12 it already fails for `Primitives/Gallery` and `Components/StoryCard` Default (axe color-contrast, about 4.2:1 and 3.4:1). Those files are outside this slice.


## Wave 4B Bundle & Fallback Retirement (Dec 2026)

- **Lazy `reader-atlas` island:** `frontend/src/islands/reader-atlas/main.tsx` dynamically imports `react`, `react-dom/client`, and `./ReaderAtlasApp` only when a reader clicks the Story Lore tab (`[data-tab="lore"]`) or the Chapter Reader Atlas drawer (`[data-hw-rd-open="atlas"]`). First-load JS dropped from 336 KB gz to ~2.1 KB gz (~245 KB gz moved into lazy chunks).
- **React-free `weekly-prompt` island:** `frontend/src/islands/weekly-prompt/main.ts` binds `bindCinematicViewport()` via pure DOM (`src/shared/h3/cinematicViewportDom.ts`), shrinking first-load JS from 60 KB gz to ~0.48 KB gz.
- **Retired `?hw_ui=php` hub fallbacks (2,501 LOC deleted):** Removed `HearthWriteHomepageRender.php`, `HearthWriteExploreRender.php`, `HearthWriteCollectionsRender.php`, `HearthWriteLibraryRender.php`, and `HearthWriteMessagesRender.php` after verifying all 5 routes (`/`, `/explore/`, `/collections/`, `/library/`, `/messages/`) render cleanly through their React islands.
