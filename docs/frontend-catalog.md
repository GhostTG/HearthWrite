# Hearthwrite frontend catalog

Human index of tokens, type, theme packs, components, sections, and DTOs. Storybook (`cd frontend && npm run storybook`) is the visual index. Machine index: [`frontend/src/catalog/index.ts`](../frontend/src/catalog/index.ts).

Architecture and flags: [`frontend-architecture.md`](frontend-architecture.md). PHP token names stay aligned with [`css-system.md`](css-system.md).

Room page palette (flag on only): the token group below. Design handoff: [The Room](design/room/README.md).

## Token groups

New CSS variables must join a group or they do not ship. Hex lives only in token/theme files.

**H3 renovated pages (Home / Explore / Collections — Batch 2 clay):** page surfaces remount onto Batch 1 clay via `frontend/src/tokens/h3-home.css` (`--h3-*` → `--room` / `--surface` / `--well` / `--cbtn` / …). Shared kit: `frontend/src/shared/h3/` (`h3-components.css`, shelf, CapStats, spine, `.cfol` Follow, ThemeDots) plus clay components (`.cbtn.pri`, `.lib-slab`, `.md-well`). Layout CSS: `home-cinematic.css`, `home-cinematic-rails.css`, collections `collections-h3-*.css`, `explore-shelf.css` / `explore-filter-panel.css`. Covers use `object-fit: cover`. Explore ports the clay source from `docs/design/clay-handoff/source/pages/w1-pages_explore/`. Profile ports the clay source from the p2d reader and author mockups. Library ports the clay source from the l1 mockup. Jobs ports the clay source from the jobs d2 mockup. Hand-drawn **r15c** marks: `frontend/src/shared/hw-icons/` (`HwPackIcon`).

**PR #329 polish:** shared H3/modal/hero story titles truncate at no more than two lines (existing one-line ellipsis surfaces remain valid). Story descriptions in previews and the public story are upright, not italic; bylines and manuscript emphasis are unchanged. Explore's filter tray is capped at 940px with denser columns. Explore and Collections have scoped Ember-light accent washes, not sitewide canvas or theme-pack replacements. Studio Settings uses whole linked rows; Wallet removes only the redundant Spendable currency labels.

| Group | File | Examples |
|-------|------|----------|
| Color / canvas | `frontend/src/tokens/color.css` | `--hw-bg`, `--hw-surface`, `--hw-elevated`, `--hw-surface-1/2/3`, `--hw-hairline`, `--hw-text`, `--hw-accent`, `--hw-accent-hover/press/ink/tint/ring`, `--hw-control-*`, `--hw-ambient-ember`, `--hw-ambient-cream`, `--hw-texture-opacity`, `--hw-border-soft`, `--hw-success`, `--hw-warning`, `--hw-error`, `--hw-genre-*` |
| Atmosphere | `frontend/src/tokens/atmosphere.css` | `.hw-atmosphere-canvas`, `.hw-atmosphere-zone--*`, `.hw-motif-ring`, `.hw-motif-flow`, `.hw-motif-ghost` |
| Typography | `frontend/src/tokens/typography.css` | `--hw-font-display` (Cormorant Garamond), `--hw-font-body` (Lora), `--hw-font-ui` (DM Sans), `--hw-font-heading-room` (Cormorant; Room flag), `--hw-type-xs` … `--hw-type-hero`, `--hw-story-card-title`. Faces ship from PHP `HearthWriteFonts.css` (self-hosted); islands must not `@import` Google Fonts. |
| Clay | `frontend/src/tokens/clay.css` | Sitewide clay dark/light sets mirrored for islands (`--surface`, `--well`, `--cbtn`, `--pri-shine`, `--ok`…`--flame`, `--raised`/`--recess`). Selected via `html[data-theme]`. Components: `.lib-slab`, `.md-well`, `.lib-seg`, `.lib-tabs`, `.cbtn.pri`, `.cfol` (bookmark Follow), `.foot.cfoot`. |
| Space | `frontend/src/tokens/space.css` | `--hw-space-2xs` … `--hw-space-3xl` |
| Radius | `frontend/src/tokens/radius.css` | `--hw-radius-sm` … `--hw-radius-2xl`, `--hw-radius-pill`, `--hw-radius-control` (10px actions) |
| Shadow | `frontend/src/tokens/shadow.css` | `--hw-shadow-sm/md/lg`, `--hw-shadow-fire` |
| Motion | `frontend/src/tokens/motion.css` | `--hw-duration-fast`, `--hw-ease-out` |
| Layout | `frontend/src/tokens/layout.css` | **`--hw-layout-cap` / `--hw-layout-content-max` / `--hw-layout-edge` / `--hw-layout-content`** (Explore and other hubs: 1344@1440, max 2464). **Home** overrides with `--home-col` max 1344 (tray 1382). `--hw-stage-*` (aliases of layout content), `--hw-bp-*`, `--hw-phone-top-h` / `--hw-phone-tab-h` / `--hw-phone-pad` (phone cut only), `--hw-section-gap`, `--hw-grid-gap`, `--hw-card-min`, `--hw-card-rail-min`, `--hw-card-aspect`, `--hw-measure*`, `--hw-page-pad` (= layout edge), `--hw-ad-rail`. Flag off, the phone cut sets `--hw-phone-tab-h` to `calc(3.4rem + env(safe-area-inset-bottom, 0px))`. Under `html[data-hw-room="1"]` that token is `calc(4rem + env(safe-area-inset-bottom, 0px))`, the same value as the theme (P1A-05). `--hw-phone-top-h` stays 56px. |
| Room page palette | `frontend/src/tokens/room.css` (PHP mirror `CSS/HearthWriteRoomTokens.css`) | `--hw-pg-bg`, `--hw-pg-tint`, `--hw-pg-accent`, `--hw-pg-on-accent`, `--hw-pg-text` and their `-rgb` twins; `--hw-pg-muted`, `--hw-pg-faint`, `--hw-pg-ghost`, `--hw-pg-line`, `--hw-pg-line-soft`, `--hw-pg-surf`, `--hw-pg-glow`, `--hw-pg-focus`. Type: `--hw-pg-font-display` → `--hw-font-heading-room`, plus `--hw-pg-font-body` / `--hw-pg-font-ui` and the page type steps. Motion `--hw-pg-dur-*` (zeroed when `data-hw-fx="off"` or reduced motion). Z-index `--hw-pg-z-nav` 50, `--hw-pg-z-reader` 60, `--hw-pg-z-sheet` 70, `--hw-pg-z-toast` 80. Sticky top `--hw-pg-sticky-top` → `--hw-global-nav-h`. Nav height alias `--hw-nav-h` → `--hw-global-nav-h`. Five looks under `html[data-hw-room="1"]` (D1). Hex only in the two token files. |
| Phone layouts | `frontend/src/phone/phone-layouts.css` | Recomposition at `max-width: 720px` for Home, Explore, Collections, Library, and social hubs. Not loaded as a separate island. |

`Text` chooses the type step (`hero` \| `title` \| `body` \| `meta` \| `label`, plus Room `display` \| `subtitle` \| `kicker`). Room steps use `--hw-pg-type-*` and apply under `html[data-hw-room="1"]`.

Breakpoint px constants for Storybook/tests: [`frontend/src/tokens/breakpoints.ts`](../frontend/src/tokens/breakpoints.ts) (`HW_BREAKPOINTS`, `HW_VIEWPORT_PRESETS`). Keep in sync with `--hw-bp-*`.

### Layout contract (desktop-first fluid)

| Primitive | Role |
|-----------|------|
| **Stage** | Page max-width; all densities resolve to `--hw-layout-content` (Home plank); optional `adAware` for ≥1680 ad-rail cap. `variant="room"` is a `.hw-pg-root` (optional one `.hw-pg-glow`, optional sanitized palette override) and paints only under `html[data-hw-room="1"]` |
| **SectionHead** | Room section pattern: kicker, title, meta. Classes `.hw-pg-section-head` and the page type steps |
| **DiscoveryGrid** | `auto-fill` + `minmax(var(--hw-card-min), 1fr)` — columns grow with viewport; cards stay bounded |
| **Rail** | Horizontal scroll strip using `--hw-card-rail-min` (not a fixed column count) |
| **PromoCard** | Same grid cell as StoryCard; labeled sponsored / internal / arena / etc. Optional `adHtml` / `adSlot` for network creative inside the cover frame |
| **insertPromoSlots** | Controlled (non-random) insertion into discovery item lists — Explore results + Collections first shelf |

**Immersive ads:** Third-party (`variant: external`) only in Explore/Collections PromoCards. Not in chapter reader, homepage hero, or story chrome. Reader Premium omits external units server-side.

Genre tokens are **not** remapped by theme packs.

Reader-only `--hw-reader-*` wait until Wave 5; they belong on the reader root, not `:root`.

## Theme packs

`ember` (default `:root` — warm ivory editorial canvas, not fantasy parchment), `midnight`, `parchment` — remaps of the same `--hw-*` names under `html[data-hw-theme]`. Same contract as [`HearthWriteThemePacks.css`](../wp-content/themes/kadence-child/CSS/HearthWriteThemePacks.css). Storybook toolbar switches packs, scheme, Room on/off and time. `cinder` is in that toolbar; `applyThemePack()` folds it to ember dark unless the Room flag is on (D1). Default light React canvas uses `--hw-home-canvas-bg` (ivory + soft ambient pools) plus optional paper grain via `.hw-atmosphere-canvas`.

## Components

| Name | Kind | Notes |
|------|------|--------|
| Text, Button, IconButton, Chip, Segmented, Surface, Stack, Cluster, Icon, Stage, SectionHead, Skeleton | primitive | Controls kit v2: primary/secondary/quiet/danger (+ ghost alias); chips invert when selected; `Icon` names align with PHP `hw_icon()` (chevron-*, send, reply, heart, …); Stage owns page width; SectionHead is the Room section pattern; no product copy. Room on (`html[data-hw-room="1"]`): `room-controls.css` reskins Button, IconButton, Chip and Segmented from `--hw-pg-*` (accent pill, outline, underline tabs, Follow toggle). `Skeleton` is the Room loading placeholder (lines, optional block). Its sheen stops under reduced motion and `data-hw-fx="off"`. Flag off leaves the kit v2 rules in force. There is no Field primitive. Room forms are the `.hw-input` / `.hw-field` classes (plus auth and settings field classes) in `HearthWriteRoom.css`, shown in `Primitives/Room forms`. |
| Dialog | primitive | Room overlay shell (`Dialog.tsx`, `dialog.css`, `usePreviewHash`). Renders only while `html[data-hw-room="1"]`. Kept for future Room sheets; **story preview is M1c**, not this Dialog. |
| StoryModalM1c | shared | Single story preview (`frontend/src/shared/story-modal/` + `tokens/hw-clay-modal.css`). Molded-clay split modal (`--hw-clay-*`): recessed cover well (object-fit contain), title/author/genre chip with always-on `genre-*` pack mark (~18px, adventure fallback), flat CapStats row, `badge-*` strip (only keys with a shipped pack SVG; max 4 shown; `+N` counts remaining earned keys), 3–5 line blurb, equal orange Start/Continue + Want to Read (white text), View story page link. Close via X / Esc / div scrim (`--hw-clay-scrim`, z above global nav); focus trap + restore; body scroll lock. Phone: fitted compact card (not a bottom sheet). No Follow. |
| Toast, useToast | feedback | Mirrors PHP `hwToast`; `useToast({ preferGlobal })` delegates to the site host when present. Used by Messages + Communities (replaces one-off toast hosts). Room on: `toast.css` paints the same quiet surface as the PHP overlay block (page background, hairline, no blur, toast above sheets). Flag off keeps the ink-inverted toast. |
| DiscoveryGrid | primitive | Fluid discovery columns |
| StoryCard | composite | density `default` \| `compact` \| `ranked`; layout `rail` \| `grid`; hover blurb overlay removed (`hoverReveal` defaults off — plain lift). `onActivate` opens M1c on Popular desk. Optional cover `progress` (Continue). Title is one line (`white-space: nowrap` + ellipsis) at `--hw-story-card-title`, with a native `title` tooltip for the full name. Room on: `room-cards.css` frames the cover (2:3, hairline, shadow), keeps the same one-line title clamp, imprints a missing cover, and names the cover `Cover of {title}`. `is_dummy` renders a `Vessel` slot. `--hw-card-tint` is PHP-only (`hw_cover_palette`); the card DTO has no palette field. |
| PromoCard | composite | Sponsored / internal promo cell for DiscoveryGrid. Room on: the same cover frame; the sponsored (or variant) badge stays visible. |
| Rail, HeroSlide, CinematicHeroSlide, GenreChip, PromptBand, ContinueCard, FeaturedStoryStackCard | composite | Built from primitives + tokens. Room on: GenreChip uses the tag-chip skin; Continue and featured dummy cards render a `Vessel` slot. |
| BookSpine, StoryCover, ShelfScene, Vessel, EmberCore | visual object | Procedural books + shelf + empty vessels + streak ember ([`visual-object-system.md`](visual-object-system.md)). Room on: hairline and shadow on the object. Book spines recolour from `--hw-spine-0` through `--hw-spine-11` (pack and time). The slot is read from the title; nothing is written. Flag off keeps the genre dye. StoryCover art alt and accessible name are `Cover of {title}`; a cover with no art keeps the title imprint. `Vessel` takes `tone` (`empty` \| `error`) and an optional Set 4b `mark` (`vessel`, `lamp`, `shelf`, `door`, `hearth`, `desk`). The mark is the 64 px partial, `aria-hidden`. One sentence, one action. Error uses `role="alert"`. A decorative vessel inside a named card slot omits that role. Flag off keeps the geometric motif and does not show the mark. |
| Pane, Inspector, TreeRow, Popover, CommandPalette, FieldSet, CanvasSurface | shared | Story Manager desk kit in `frontend/src/shared/h3/` (`desk-kit.css`, stories `DeskKit.stories.tsx`). Clay tokens (`--surface`, `--well`, `--raised`) plus `--hw-btn-*` and `--hw-r-*`. Pane collapses and resizes from the edge control and arrow keys. Inspector is title plus collapsible groups. Command palette is a shell with no shortcut hints. Colour is four swatches (`accent`, `ok`, `gold`, `info`), not a free picker. Canvas pans, zooms, and nudges. The live desk mounts Pane, Inspector, Field set, and Command palette. Canvas stays for the map batch. The palette has no shortcut glyphs. |
| RoomDefs | visual | Shared `hw-defs` sprite. Imports the built `assets/room/dist/hw-defs.svg?raw` and mounts it only while `html[data-hw-room="1"]`. One sprite per page. Paper shapes are `hw_room_partial()` / the same dist partials; their words stay HTML. Icons stay `hw_icon()` and `iconPaths.ts`. |

## Section ids (homepage)

Current paint is **H3** (`HomeApp` → `HomeH3`, `data-hw-homepage="react-h3"`). Section components are functions in `frontend/src/sections/home/h3/HomeH3.tsx` and `HeroCinematic.tsx`, not the older Evening Desk / r14 / O3 sections. Those files may still be in the tree; they are not mounted.

| Id | JSON key | Component |
|----|----------|-----------|
| `home.h3.hero` | `h3.hero`, `h3.hero_meta` (`chapter_count`, `status`), `reading_ritual` | `HeroCinematic` — S hero; **flat streak**; Write-sheen primary CTA; phone ≤720; **6** spines at 1181–1439 / **7** at 1440; above 1440 rail-fit packed (9@1920 / 10@2560), cover+spines scale, text takes leftover; counter `cur+1 / n` with `n = min(stories, spineCap)` |
| `home.h3.new` | `new_this_week`, `promos` | `NewThisWeek` — height-locked covers (234px, width from the image) + CapStats + Sponsored ad card at slot 6 |
| `home.h3.trending` | `trending` / `popular` fallback | `FaceRail` — ranks when trending is dense; else unranked Popular |
| `home.h3.updates` | `prompt`, `followed_updates` + `latest` | `PromptUpdatesSplit` — equal-height `.cin-split` (~1/3·2/3): shared titles + Following/All `.seg`; solid prompt (`--hw-rp-accent`); dense updates (`CoverFace`, CapStats, compact ago, Follow, `WantToReadPin`; subtle row hover; stacks ≤1180) |
| `home.h3.shelf` | `h3.stories`, `h3.order` | `StoryShelf` — sort date / readers / genre |
| `home.h3.footer` | theme `.foot.cfoot` | `hw_clay_footer_html()` — not a React mount |
| `shared.h3` | — | `frontend/src/shared/h3/` — shelf, CapStats, spine, follow-pill (plain cover lift; no hover-reveal overlay) |
| `shared.story-modal` | CardDTO + optional `h3.hero_meta` | M1c story preview — `StoryModalProvider` / `StoryModalM1c` |
| `shared.hw-icons` | SVG pack under `shared/hw-icons/svg` | `HwPackIcon` — r15c genre / CapStats / story badges (as-is; no recolour) |

**Cap** / **Caps** (`shared/h3/shelf.tsx`): under-cover caption is title (one-line ellipsis) + **CapStats** only — no author byline. Keep bylines on lead/hero detail blocks and Trending list rows. **CapStats**: Votes only when real `votes` &gt; 0 (`stat-votes` up-arrow, never rating); Rating only when real rating &gt; 0; Views + Chapters always (incl. 0). Weekly Prompt hub rows also pass words + comments (comments/`stat-comments` only when a real reply count &gt; 0). Icons 16px `contain`; values 13px. **Hover badges:** one row; numbered ~40px tall / others ~32px tall; width from cropped viewBox aspect; overflow `+N`.

`h3` is added by `hw_home_h3_extend_payload()`. Palette tokens are `--hw-rp-*` (`dark`, `ember`, `light`, `sepia`). Desktop zoom fits the hero and New this week into the first screen above 1180px. See [`homepage-architecture.md`](homepage-architecture.md).

## Section ids (collections)

Default hub: **H3 clay** in `frontend/src/sections/collections/h3/CollectionsH3.tsx` (`data-hw-collections="h3-9c"`). Room reading-chair path removed from `CollectionsApp`. Sitewide theme is dark/light via the clay nav switch; Ember/Sepia stay reader-only. CSS: `collections-h3-*.css` restained to clay raised/recessed wells.

| Id | JSON key | Component |
|----|----------|-----------|
| `collections.h3.trending` | `h3.trending` | `CollectionsTrending` — 448px tray, 756/48/540; #1 lead + bottom-right deboss; ranks 2–5 wells; Trending-scoped square plank |
| `collections.h3.rails` | `h3.sections[]` type `rail` | `RailSection` — H3 shelf band + shared `Book wtrPin` (+/check) |
| `collections.want_to_read` | `want_to_read` | `WantToReadShelf` — × remove; pins on rails/Trending via kit |
| `collections.h3.leaders` | `h3.sections[]` type `leaders` | `LeadersRow` — up to four desktop columns; plank syncs to Critically Acclaimed visible kit edges |
| `collections.h3.genre` | `h3.genre_spotlight` | `GenreSpotlightH3` — serif tabs; feature `overlay={false}`; kit-sized genre rail |

Legacy Want to Read / period board components are removed from the default mount path.

## Section ids (explore)

Default Explore (Room flag off) is the **shelf wall** in `frontend/src/sections/explore/shelf/ExploreShelf.tsx` (`data-hw-explore="react"`). It is a search and filter tool: a cover wall, not a discovery essay. Shelf paint (covers, plank, bookmark Follow, primary buttons) comes from `frontend/src/shared/h3/` and `CSS/tokens/` — the e7 token fork is gone (#180). Layout-only rules live in `explore-shelf.css`; `.hw-e7-w` uses `--h3-plank-w` / `--hw-layout-content` (**48px** edge; **1344 at 1440**, fluid above). `exploreFitRow()` keeps **8 columns** through the 1344 content band and grows columns on ultrawide so covers stay ~147–160px; narrower widths still use the fitShelfGap path. The promo row under the wall (`.hw-e7-promos`) does not follow `--cols`: the real promo cards share the shelf width as equal flat `--well` trays (one column below 720px). Lane-ordered results show the shared Home rank tab (`.rk` / `.rk.top` on the cover; no caption rank; uncapped). Every caption mounts shared `CapStats` (Rating only when real data &gt; 0, then Views + Chapters). D1/S1 page surfaces and rank tokens come from `frontend/src/tokens/h3-home.css` (also scoped to `html.hw-e7-explore`). Palette boot: `html.hw-e7-explore` via `hw_reader_palette_boot`. Page canvas is one continuous `--h3-bg` surface (`.hw-explore-app` stage pad zeroed; legacy `.hw-e7-glow` / `.hw-e7-grain` hard-hidden). Nav/chip ink follows `--h3-text` / `--h3-muted` — do not remap `--hw-fe-bg`. Playwright: `infra/browser/tests/nav-brand-theme-dots.spec.js` (PNG pixel continuous-canvas + desktop tabbar hide).

| Id | JSON key | Component |
|----|----------|-----------|
| `explore.shelf` | `hw/v1/explore/stories` items | `ExploreShelf` — Option A title-inline hero: compact 42px (`--hw-btn-h`) search field + Filters + Search on one row with the Explore title; lanes + story count directly under; `activeChips` tokens (+N more; draft while modal open; skips default any/all/none), Filters badge (same skip), Enter-only search, full URL sync, sort/per-page/pager, 8-col cover wall + shared Cap (title + CapStats; no author; Rating omitted when 0) + rank tabs. Cover click opens M1c |
| `explore.filters` | `hw/v1/explore/filters` + `stories?count_only=1` | `ExploreFilterPanel` — centered modal over a full-page dimmed backdrop (covers nav; z-index above clay nav). Panel D groups; `N active` badge; live `count_only` “N stories match”; Reset all / Show N stories footer. Focus trap, Esc, backdrop click, body scroll lock. At ≤720 the modal stacks/scrolls with a pinned footer (not a dropdown or full-screen sheet) |
| ~~`explore.room`~~ | — | Deleted in Batch 2 — Explore always mounts `ExploreShelf` |

Small-card cover hover is plain lift + WTR pin. Cover/title click opens **M1c** (shared story preview). Explore captions use shared `Cap` (title + CapStats only; no author; Rating omitted when 0). A story with no cover paints the title on a cloth face. Phone (≤720) uses the same shelf component with the phone layout (`forcePhone`), not the older cover-left stream. Explore stays a search-and-filter tool — no curated lists in the hero.

Explore and Collections add a restrained local accent wash to the default light Ember pack; other theme packs retain their own colors.

## Section ids (library)

Clay L1 (Batch 3): Currently reading slab + shelf tab slab + My lists. Shared `CapStats` / Batch 1 `.lib-*` / `.cbtn`.

| Id | JSON key | Component |
|----|----------|-----------|
| `library.continue` | `continue_items` | `LibraryReadingSlab` (Currently reading carousel) |
| `library.shelves` | `shelves` | `LibraryShelfSlab` (Want to Read / Finished / On hold / Dropped tabs + cover ledge) |
| `library.history` | `history` | `LibraryShelfSlab` (History tab) |
| `library.lists` | `lists` | `LibraryListsSlab` (My lists + create) |

## Section ids (story manager)

Authoring island on Manage story (`?hw_dashboard=manage&story_id=`, `shell=embedded`) and Focus write (`/studio/write/?story_id=`, `shell=focus`). Same Vite island `story-manager`; PHP boot passes `shell`, `focusUrl`, `manageUrl`, `focusEnabled`. Expand/modal UI removed — Open focus CTA on manage only. On Manage the Studio sidebar scrolls with the page; Focus hides Studio rails + global header bulk. Focus chrome: Exit→manage, story/chapter title, save state; collapsible Binder (volumes/arcs/chapters + reorder + New chapter); rail with Manuscript, Codex, and Boards. Home stays on the Studio page. Write, Outline, Timeline, Map, and Pieces leave that page for the full-screen desk at `/studio/write/`, one store and a three-pane shell: mode bar, rail, center surface, inspector. Home is the Studio nav plus a full-width story card, the chapter list, the publish checklist, and the release rhythm. The Story menu keeps View story, Full-screen desk, and the exits. Story details and Import are actions on Home. Pieces groups every chapter, note, character, place, thread, and world category with a count, and opens one to read and edit. An old `utility=library` link opens Pieces. Codex entries open in the inspector from the rail. Search opens chapters, codex entries, and notes. The shortcuts sheet lists keys in words. Map shows an empty state until the map data layer. Rail and inspector widths persist per story in local storage. The URL stores `mode` (`home` for the overview), `chapter_id`, `entry`, and `utility`. The focus shell opens both panes. The embedded shell starts with the inspector closed so Home still fits beside the Studio sidebar; opening it is remembered per story. The inspector edits chapter summary, purpose, notes, links, and timeline events, plus the selected entry or marker, without changing mode. Phone keeps the manuscript as a sheet and opens the inspector as a sheet from Notes. Tokens stay the ivory/`--hw-*` catalog. Analytics stay on Studio Analytics. Opening a chapter hides the story header and nav. Flag: `HW_STORY_MANAGER_FOCUS` (default on; filter `hw_story_manager_focus_enabled`; QA `?hw_sm_focus=0|1`).

| Section id | Data | Component |
|------------|------|-----------|
| `storyManager.overview` | create actions, publication, attention, recent work. Structure counts sit on the header action row | `Overview` |
| `storyManager.chapters` | chapter rows and release rhythm on Home; import is a search command | `Overview`, `ImportPanel` |
| `storyManager.manuscript` | chapter HTML via `hw_ad_chapter_*`; document formatting bar | `ChapterEditor`, `FormatBar` |
| `storyManager.outline` | `outline_stage` / `outline_item` entities | `OutlineView` |
| `storyManager.map` | Map mode: several maps per story, image or sketch base, pins and regions on a 0–100 frame. A pin links to a location with role `pin_of`. A timeline event links to a location with role `placed`. The desk timeline is `TimelineBoard` inside `StoryMapView`, one row per codex shelf. | `MapView`, `StoryMapView` |
| `storyManager.codex` | characters, places, threads, lore, notes, world categories | `DeskRail` |
| `storyManager.details` | reader-facing title, synopsis, cover, genres, searchable tags, rating, publication | `DetailsView` |
| `storyManager.focus` | Same desk as embedded: Home, Write, Outline, Timeline, Map, Pieces; manuscript rail and inspector stay mounted; Exit to Studio stays in the Story menu | `StoryManagerApp` (focus shell) |
| `storyManager.shells` | boot `shell`: embedded or focus (`data-shell`; legacy modal→focus) | `StoryManagerApp`, `hw_story_manager_render_root` |

## Section ids (communities)

| Id | JSON key | Component |
|----|----------|-----------|
| `communities.discovery` | `GET hw/v1/social/communities` | `DiscoveryView` — hall of hearths: search-first header, featured occupancy rail, compact club list |
| `communities.room` | `GET hw/v1/social/communities/{id}` | `CommunityRoomView` — stacked identity (banner + row, no overlap), discussion/prompts/events, rules rail |
| `social.post` | `GET hw/v1/social/posts/{id}` | `PostFocusView` — single post + full thread (`?hw_post=`) |

`CommunityDTO` includes `last_active_at` (latest visible post, else `updated_at`).

## DTOs

`CardDTO` matches PHP `hw_home_get_story_card_data()`:

`id`, `title`, `url`, `cover`, `author`, `genre`, `rating`, `readers`, `views`, `excerpt`

Optional: `genres`, `tags`, `recommend_percent`, `last_chapter`, `chapter_url`, `updated_label`, `is_dummy`, `published_at`, `genre_bucket` (spine detail).

`SpineIndexDTO` (`GET hw/v1/home/spine`): `id`, `title`, `url`, `genre`, `genre_slug`, `genre_bucket`, `published_at`, `published_ts`, `readers`.

Also: `HeroSlideDTO`, `CinematicHeroSlideDTO`, `PromptDTO`, `GenreTileDTO`, `ContinueDTO`, `ReadingRitualDTO`, `HomePayload`, `LibraryPayload`, `LibraryShelfDTO`, `LibraryListDTO` in [`frontend/src/types/`](../frontend/src/types/). New fields go on the DTO + this doc, not into an island file.
