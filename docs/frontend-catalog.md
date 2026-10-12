# Hearthwrite frontend catalog

Human index of tokens, type, theme packs, components, sections, and DTOs. Storybook (`cd frontend && npm run storybook`) is the visual index. Machine index: [`frontend/src/catalog/index.ts`](../frontend/src/catalog/index.ts).

Architecture and flags: [`frontend-architecture.md`](frontend-architecture.md). PHP token names stay aligned with [`css-system.md`](css-system.md).

Room page palette (flag on only): the token group below. Design handoff: [The Room](design/room/README.md).

## Token groups

New CSS variables must join a group or they do not ship. Hex lives only in token/theme files.

| Group | File | Examples |
|-------|------|----------|
| Color / canvas | `frontend/src/tokens/color.css` | `--hw-bg`, `--hw-surface`, `--hw-elevated`, `--hw-surface-1/2/3`, `--hw-hairline`, `--hw-text`, `--hw-accent`, `--hw-accent-hover/press/ink/tint/ring`, `--hw-control-*`, `--hw-ambient-ember`, `--hw-ambient-cream`, `--hw-texture-opacity`, `--hw-border-soft`, `--hw-success`, `--hw-warning`, `--hw-error`, `--hw-genre-*` |
| Atmosphere | `frontend/src/tokens/atmosphere.css` | `.hw-atmosphere-canvas`, `.hw-atmosphere-zone--*`, `.hw-motif-ring`, `.hw-motif-flow`, `.hw-motif-ghost` |
| Typography | `frontend/src/tokens/typography.css` | `--hw-font-display` (Playfair), `--hw-font-body` (Lora), `--hw-font-ui` (DM Sans), `--hw-font-heading-room` (Cormorant Garamond, Lora Italic fallback; only while `html[data-hw-room="1"]`), `--hw-type-xs` … `--hw-type-hero`. Faces ship from PHP `HearthWriteFonts.css` (self-hosted); islands must not `@import` Google Fonts. |
| Space | `frontend/src/tokens/space.css` | `--hw-space-2xs` … `--hw-space-3xl` |
| Radius | `frontend/src/tokens/radius.css` | `--hw-radius-sm` … `--hw-radius-2xl`, `--hw-radius-pill`, `--hw-radius-control` (10px actions) |
| Shadow | `frontend/src/tokens/shadow.css` | `--hw-shadow-sm/md/lg`, `--hw-shadow-fire` |
| Motion | `frontend/src/tokens/motion.css` | `--hw-duration-fast`, `--hw-ease-out` |
| Layout | `frontend/src/tokens/layout.css` | `--hw-stage-*`, `--hw-bp-*`, `--hw-phone-top-h` / `--hw-phone-tab-h` / `--hw-phone-pad` (phone cut only), `--hw-section-gap`, `--hw-grid-gap`, `--hw-card-min`, `--hw-card-rail-min`, `--hw-card-aspect`, `--hw-measure*`, `--hw-page-pad`, `--hw-ad-rail`. Flag off, the phone cut sets `--hw-phone-tab-h` to `calc(3.4rem + env(safe-area-inset-bottom, 0px))`. Under `html[data-hw-room="1"]` that token is `calc(4rem + env(safe-area-inset-bottom, 0px))`, the same value as the theme (P1A-05). `--hw-phone-top-h` stays 56px. |
| Room page palette | `frontend/src/tokens/room.css` (PHP mirror `CSS/HearthWriteRoomTokens.css`) | `--hw-pg-bg`, `--hw-pg-tint`, `--hw-pg-accent`, `--hw-pg-on-accent`, `--hw-pg-text` and their `-rgb` twins; `--hw-pg-muted`, `--hw-pg-faint`, `--hw-pg-ghost`, `--hw-pg-line`, `--hw-pg-line-soft`, `--hw-pg-surf`, `--hw-pg-glow`, `--hw-pg-focus`. Type: `--hw-pg-font-display` → `--hw-font-heading-room`, plus `--hw-pg-font-body` / `--hw-pg-font-ui` and the page type steps. Motion `--hw-pg-dur-*` (zeroed when `data-hw-fx="off"` or reduced motion). Z-index `--hw-pg-z-nav` 50, `--hw-pg-z-reader` 60, `--hw-pg-z-sheet` 70, `--hw-pg-z-toast` 80. Sticky top `--hw-pg-sticky-top` → `--hw-global-nav-h`. Nav height alias `--hw-nav-h` → `--hw-global-nav-h`. Five looks under `html[data-hw-room="1"]` (D1). Hex only in the two token files. |
| Phone layouts | `frontend/src/phone/phone-layouts.css` | Recomposition at `max-width: 720px` for Home, Explore, Collections, Library, and social hubs. Not loaded as a separate island. |

`Text` chooses the type step (`hero` \| `title` \| `body` \| `meta` \| `label`, plus Room `display` \| `subtitle` \| `kicker`). Room steps use `--hw-pg-type-*` and apply under `html[data-hw-room="1"]`.

Breakpoint px constants for Storybook/tests: [`frontend/src/tokens/breakpoints.ts`](../frontend/src/tokens/breakpoints.ts) (`HW_BREAKPOINTS`, `HW_VIEWPORT_PRESETS`). Keep in sync with `--hw-bp-*`.

### Layout contract (desktop-first fluid)

| Primitive | Role |
|-----------|------|
| **Stage** | Page max-width + horizontal pad; density `wide` \| `content` \| `cozy` \| `rail`; optional `adAware` for ≥1680 ad-rail cap. `variant="room"` is a `.hw-pg-root` (optional one `.hw-pg-glow`, optional sanitized palette override) and paints only under `html[data-hw-room="1"]` |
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
| Dialog | primitive | Room overlay (`Dialog.tsx`, `dialog.css`, `usePreviewHash`). Renders only while `html[data-hw-room="1"]`. ≥721 px: native `<dialog>` via `showModal()`. ≤720 px (`useMediaMax(720)`): bottom sheet, grabber, swipe-to-close. Esc, scrim click, and Back (`#preview=<id>` through `history.pushState`) close it and return focus to the opener. Scroll lock is `scrollbar-gutter: stable` plus `overflow: hidden` on `html.hw-overlay-open`. Z-index `--hw-pg-z-sheet` (70). Reduced motion and `data-hw-fx="off"`: no slide. Reduced transparency: no scrim blur. Name from `aria-labelledby`. The public action in preview copy is Follow, not Like. `PhoneSheet` stays the legacy phone sheet. Home preview content is P1B-13. |
| Toast, useToast | feedback | Mirrors PHP `hwToast`; `useToast({ preferGlobal })` delegates to the site host when present. Used by Messages + Communities (replaces one-off toast hosts). Room on: `toast.css` paints the same quiet surface as the PHP overlay block (page background, hairline, no blur, toast above sheets). Flag off keeps the ink-inverted toast. |
| DiscoveryGrid | primitive | Fluid discovery columns |
| StoryCard | composite | density `default` \| `compact` \| `ranked`; layout `rail` \| `grid`; hover cover blurb from `excerpt` (story hook / `hw_story_subtitle`, via `hw_story_card_excerpt()`); optional cover `progress` (Continue). Room on: `room-cards.css` frames the cover (2:3, hairline, shadow), clamps the title, imprints a missing cover, and names the cover `Cover of {title}`. `is_dummy` renders a `Vessel` slot. `--hw-card-tint` is PHP-only (`hw_cover_palette`); the card DTO has no palette field. |
| PromoCard | composite | Sponsored / internal promo cell for DiscoveryGrid. Room on: the same cover frame; the sponsored (or variant) badge stays visible. |
| Rail, HeroSlide, CinematicHeroSlide, GenreChip, PromptBand, ContinueCard, FeaturedStoryStackCard | composite | Built from primitives + tokens. Room on: GenreChip uses the tag-chip skin; Continue and featured dummy cards render a `Vessel` slot. |
| BookSpine, StoryCover, ShelfScene, Vessel, EmberCore | visual object | Procedural books + shelf + empty vessels + streak ember ([`visual-object-system.md`](visual-object-system.md)). Room on: hairline and shadow on the object. Book spines recolour from `--hw-spine-0` through `--hw-spine-11` (pack and time). The slot is read from the title; nothing is written. Flag off keeps the genre dye. StoryCover art alt and accessible name are `Cover of {title}`; a cover with no art keeps the title imprint. `Vessel` takes `tone` (`empty` \| `error`) and an optional Set 4b `mark` (`vessel`, `lamp`, `shelf`, `door`, `hearth`, `desk`). The mark is the 64 px partial, `aria-hidden`. One sentence, one action. Error uses `role="alert"`. A decorative vessel inside a named card slot omits that role. Flag off keeps the geometric motif and does not show the mark. |
| RoomDefs | visual | Shared `hw-defs` sprite. Imports the built `assets/room/dist/hw-defs.svg?raw` and mounts it only while `html[data-hw-room="1"]`. One sprite per page. Paper shapes are `hw_room_partial()` / the same dist partials; their words stay HTML. Icons stay `hw_icon()` and `iconPaths.ts`. |

## Section ids (homepage)

| Id | JSON key | Component |
|----|----------|-----------|
| `home.evening-desk` | `continue_items` + `reading_ritual` + `prompt` | `EveningDesk` — hearth-table desk (no brand intro): Open on the table, Coals, Invitation, Also on the table as story cards |
| `home.popular` | `popular` (falls back to `trending`) | `PopularRail` — centered collections-style horizontal popular rail on the first viewport |
| `home.gems` | `hidden_gems` | `HiddenGems` — large selected cover + thumb row + details/CTA; cycles selection |
| `home.trending` | `trending` | Legacy `TrendingRail` (not mounted when PopularRail is used) |
| `home.genre-heatmap` | `genres` | `GenreHeatmap` — treemap; cell fill is Collections `GenreStageArt` |
| `home.popular-tags` | `popular_tags` | `PopularTags` — multi-row chips with story counts from `story_tag` |
| `home.spine_shelf` | `GET hw/v1/home/spine` | `StorySpineShelf` (below mid-row) |
| `home.latest` | `latest` / `followed_updates` | `LatestUpdates` (All / Following; preview dummy rows allowed) |
| `home.cta` | `cta` | `CommunityCta` |
| `home.hero` | `hero_slides` | Legacy `CoverflowHero` (not mounted on Evening Desk home) |
| `home.continue` | `continue` / `continue_items` | Legacy `ContinueSection` (folded into Evening Desk) |
| `home.prompt` | `prompt` | Legacy `WeeklyPromptPanel` (folded into Evening Desk weekly prompt) |
| `home.discovery` | `genres` | Legacy `GenreExplorer` (replaced by GenreDrawers on home) |
| `home.streak` | `reading_ritual` | Legacy `ReadingStreakSection` (folded into Evening Desk daily streak) |

React shell stage matches Collections cinematic width (`~2360px` via `--hw-home-stage`).

## Section ids (collections)

| Id | JSON key | Component |
|----|----------|-----------|
| `collections.want_to_read` | `want_to_read` | `WantToReadCarousel` |
| `collections.best_story` | `best_story` / `period_boards.*.best_story` | `BestStoryPanel` |
| `collections.popular` | `popular` / `period_boards.*.popular` | `PopularRankList` |
| `collections.shelves` | `shelves` | `CollectionsShelves` (4 category rails) |
| `collections.phone` | shelves + period boards | Phone only (`max-width: 720px`): Want to Read hero stays (swipe, no arrows). Lists below become a two-column directory; a list opens vertical story cards; a card opens a detail modal. Genres are not part of this page. |

## Section ids (explore)

| Id | JSON key | Component |
|----|----------|-----------|
| `explore.filters` | `filters` | `ExploreToolbar` |
| `explore.results` | `items` | `ExploreResults` |

Phone (≤720, P-DISCOVER): one vertical stream. Title, subtitle, search with Filters on the same row, lane chips, Sort plus result count, then cover-left cards. ⋮ adds the story to an existing reader list. A tap opens a preview modal with the description and an Open story CTA. Not a shelf rail.

## Section ids (library)

| Id | JSON key | Component |
|----|----------|-----------|
| `library.continue` | `continue_items` | `LibraryApp` (`ContinueCard`) |
| `library.shelves` | `shelves` | `LibraryApp` (`DiscoveryGrid` + `StoryCard`) |
| `library.history` | `history` | `LibraryApp` |
| `library.lists` | `lists` | `LibraryApp` (`Rail` + `StoryCard`, read-only) |

## Section ids (story manager)

Authoring island on Manage story (`?hw_dashboard=manage&story_id=`, `shell=embedded`) and Focus write (`/studio/write/?story_id=`, `shell=focus`). Same Vite island `story-manager`; PHP boot passes `shell`, `focusUrl`, `manageUrl`, `focusEnabled`. Expand/modal UI removed — Open focus CTA on manage only. On Manage the Studio sidebar scrolls with the page; Focus hides Studio rails + global header bulk. Focus chrome: Exit→manage, story/chapter title, save state; collapsible Binder (volumes/arcs/chapters + reorder + New chapter; Full structure opens ChaptersView); Records/Codex drawer (entities/notes). Focus product overhaul (not old SM + fullscreen): one section strip (Structure / Outline / Map / Records / Details); Structure is a full-width planning canvas (volumes/arcs/chapters with guided empty CTAs); Writing uses paper manuscript ~65�75ch; Binder ~240�280px collapsible; Records/Codex overlay drawer. Manage keeps its own nav. Anti-triple: Binder is chapter tree only. Phone ≤720: Binder/Sections/Codex sheets. Tokens stay the ivory/`--hw-*` catalog. Analytics stay on Studio Analytics. Opening a chapter hides the story header and nav. Flag: `HW_STORY_MANAGER_FOCUS` (default on; filter `hw_story_manager_focus_enabled`; QA `?hw_sm_focus=0|1`).

| Section id | Data | Component |
|------------|------|-----------|
| `storyManager.overview` | create actions, publication, attention, recent work. Structure counts sit on the header action row | `Overview` |
| `storyManager.chapters` | volume and arc groups with drag targets, release rhythm, import, chapter rows | `ChaptersView`, `ImportPanel` |
| `storyManager.manuscript` | chapter HTML via `hw_ad_chapter_*`; document formatting bar | `ChapterEditor`, `FormatBar` |
| `storyManager.outline` | `outline_stage` / `outline_item` entities | `OutlineView` |
| `storyManager.map` | links between chapters, entities, and notes; timeline axis where beats, notes, and outline items are placed in story time | `StoryMapView` |
| `storyManager.records` | characters, locations, world entries, notes, plot threads | `Records` |
| `storyManager.details` | reader-facing title, synopsis, cover, genres, searchable tags, rating, publication | `DetailsView` |
| `storyManager.focus` | Focus product overhaul: Exit?manage; Structure/Outline/Map/Records/Details strip; full-width Structure planning canvas (volumes/arcs/chapters + guided empty); Binder ~240�280px; paper manuscript ~65�75ch + FormatBar; Codex overlay; phone sheets | `StoryManagerApp` (focus shell) |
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
