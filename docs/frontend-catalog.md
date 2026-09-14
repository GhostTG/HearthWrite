# Hearthwrite frontend catalog

Human index of tokens, type, theme packs, components, sections, and DTOs. Storybook (`cd frontend && npm run storybook`) is the visual index. Machine index: [`frontend/src/catalog/index.ts`](../frontend/src/catalog/index.ts).

Architecture and flags: [`frontend-architecture.md`](frontend-architecture.md). PHP token names stay aligned with [`css-system.md`](css-system.md).

## Token groups

New CSS variables must join a group or they do not ship. Hex lives only in token/theme files.

| Group | File | Examples |
|-------|------|----------|
| Color / canvas | `frontend/src/tokens/color.css` | `--hw-bg`, `--hw-surface`, `--hw-elevated`, `--hw-text`, `--hw-accent`, `--hw-ambient-ember`, `--hw-ambient-cream`, `--hw-texture-opacity`, `--hw-border-soft`, `--hw-success`, `--hw-warning`, `--hw-error`, `--hw-genre-*` |
| Atmosphere | `frontend/src/tokens/atmosphere.css` | `.hw-atmosphere-canvas`, `.hw-atmosphere-zone--*`, `.hw-motif-ring`, `.hw-motif-flow`, `.hw-motif-ghost` |
| Typography | `frontend/src/tokens/typography.css` | `--hw-font-display` (Playfair), `--hw-font-body` (Lora), `--hw-font-ui` (DM Sans), `--hw-type-xs` … `--hw-type-hero`. Faces ship from PHP `HearthWriteFonts.css` (self-hosted); islands must not `@import` Google Fonts. |
| Space | `frontend/src/tokens/space.css` | `--hw-space-2xs` … `--hw-space-3xl` |
| Radius | `frontend/src/tokens/radius.css` | `--hw-radius-sm` … `--hw-radius-2xl`, `--hw-radius-pill` |
| Shadow | `frontend/src/tokens/shadow.css` | `--hw-shadow-sm/md/lg`, `--hw-shadow-fire` |
| Motion | `frontend/src/tokens/motion.css` | `--hw-duration-fast`, `--hw-ease-out` |
| Layout | `frontend/src/tokens/layout.css` | `--hw-stage-*`, `--hw-bp-*`, `--hw-section-gap`, `--hw-grid-gap`, `--hw-card-min`, `--hw-card-rail-min`, `--hw-card-aspect`, `--hw-measure*`, `--hw-page-pad`, `--hw-ad-rail` |

`Text` is the only component that chooses a type step (`hero` \| `title` \| `body` \| `meta` \| `label`).

Breakpoint px constants for Storybook/tests: [`frontend/src/tokens/breakpoints.ts`](../frontend/src/tokens/breakpoints.ts) (`HW_BREAKPOINTS`, `HW_VIEWPORT_PRESETS`). Keep in sync with `--hw-bp-*`.

### Layout contract (desktop-first fluid)

| Primitive | Role |
|-----------|------|
| **Stage** | Page max-width + horizontal pad; density `wide` \| `content` \| `cozy` \| `rail`; optional `adAware` for ≥1680 ad-rail cap |
| **DiscoveryGrid** | `auto-fill` + `minmax(var(--hw-card-min), 1fr)` — columns grow with viewport; cards stay bounded |
| **Rail** | Horizontal scroll strip using `--hw-card-rail-min` (not a fixed column count) |
| **PromoCard** | Same grid cell as StoryCard; labeled sponsored / internal / arena / etc. Optional `adHtml` / `adSlot` for network creative inside the cover frame |
| **insertPromoSlots** | Controlled (non-random) insertion into discovery item lists — Explore results + Collections first shelf |

**Immersive ads:** Third-party (`variant: external`) only in Explore/Collections PromoCards. Not in chapter reader, homepage hero, or story chrome. Reader Premium omits external units server-side.

Genre tokens are **not** remapped by theme packs.

Reader-only `--hw-reader-*` wait until Wave 5; they belong on the reader root, not `:root`.

## Theme packs

`ember` (default `:root` — warm ivory editorial canvas, not fantasy parchment), `midnight`, `parchment` — remaps of the same `--hw-*` names under `html[data-hw-theme]`. Same contract as [`HearthWriteThemePacks.css`](../wp-content/themes/kadence-child/CSS/HearthWriteThemePacks.css). Storybook toolbar switches packs. Default light React canvas uses `--hw-home-canvas-bg` (ivory + soft ambient pools) plus optional paper grain via `.hw-atmosphere-canvas`.

## Components

| Name | Kind | Notes |
|------|------|--------|
| Text, Button, Surface, Stack, Cluster, Icon, Stage | primitive | Stage owns page width; no product copy |
| DiscoveryGrid | primitive | Fluid discovery columns |
| StoryCard | composite | density `default` \| `compact` \| `ranked`; layout `rail` \| `grid`; hover cover blurb from `excerpt` |
| PromoCard | composite | Sponsored / internal promo cell for DiscoveryGrid |
| Rail, HeroSlide, CinematicHeroSlide, GenreChip, PromptBand, ContinueCard, FeaturedStoryStackCard | composite | Built from primitives + tokens |
| BookSpine, ShelfScene | visual object | Procedural spine-facing books + composed shelf ([`visual-object-system.md`](visual-object-system.md)) |

## Section ids (homepage)

| Id | JSON key | Component |
|----|----------|-----------|
| `home.hero` | `hero_slides` | `CoverflowHero` (central card + side peeks) |
| `home.continue` | `continue` / `continue_items` | `ContinueSection` (square covers; first viewport with prompt) |
| `home.prompt` | `prompt` | `WeeklyPromptPanel` (first viewport with continue) |
| `home.spine_shelf` | `GET hw/v1/home/spine` | `StorySpineShelf` (virtualized BookSpine shelf; above CTA) |
| `home.cta` | `cta` | `CommunityCta` |
| `home.discovery` | `genres` | `GenrePosterRow` / Explore Genres (showcase-art tiles; below fold, left of latest) |
| `home.latest` | `latest` / `followed_updates` | `LatestUpdates` (All / Following; below fold, right of genres) |
| `home.streak` | `reading_ritual` | `ReadingStreakSection` (not mounted on coverflow home) |
| `home.featured` | `featured_stories` | `FeaturedStoriesSection` (On the shelf) |
| `home.prompt` | `prompt` | `WeeklyPromptPromo` |
| `home.genres` | `genres` | `GenreMarquee` (alternate chip row) |
| `home.continue` | `continue` / `continue_items` | `ContinueSection` (Pick back up) |
| `home.latest` | `latest` / `followed_updates` | `LatestUpdates` (Fresh pages) |
| `home.trending` | `trending` | Not mounted on homepage (`TrendingRail` kept for later) |
| `home.gems` | `hidden_gems` | `HiddenGemsRail` (Quiet finds) |
| `home.spine_shelf` | `GET hw/v1/home/spine` | `StorySpineShelf` (virtualized BookSpine shelf; above CTA) |
| `home.cta` | `cta` | `CommunityCta` |

React shell stage matches Collections cinematic width (`~2360px` via `--hw-home-stage`).

## Section ids (collections)

| Id | JSON key | Component |
|----|----------|-----------|
| `collections.want_to_read` | `want_to_read` | `WantToReadCarousel` |
| `collections.best_story` | `best_story` / `period_boards.*.best_story` | `BestStoryPanel` |
| `collections.popular` | `popular` / `period_boards.*.popular` | `PopularRankList` |
| `collections.shelves` | `shelves` | `CollectionsShelves` (4 category rails) |
| `collections.genre_spotlight` | `genre_spotlight` | `GenreSpotlight` |

## Section ids (explore)

| Id | JSON key | Component |
|----|----------|-----------|
| `explore.filters` | `filters` | `ExploreToolbar` |
| `explore.results` | `items` | `ExploreResults` |

## Section ids (library)

| Id | JSON key | Component |
|----|----------|-----------|
| `library.continue` | `continue_items` | `LibraryApp` (`ContinueCard`) |
| `library.shelves` | `shelves` | `LibraryApp` (`DiscoveryGrid` + `StoryCard`) |
| `library.history` | `history` | `LibraryApp` |
| `library.lists` | `lists` | `LibraryApp` (`Rail` + `StoryCard`, read-only) |

Later (not shipped): `story.hero`, `reader.stream`.

## DTOs

`CardDTO` matches PHP `hw_home_get_story_card_data()`:

`id`, `title`, `url`, `cover`, `author`, `genre`, `rating`, `readers`, `views`, `excerpt`

Optional: `genres`, `tags`, `recommend_percent`, `last_chapter`, `chapter_url`, `updated_label`, `is_dummy`, `published_at`, `genre_bucket` (spine detail).

`SpineIndexDTO` (`GET hw/v1/home/spine`): `id`, `title`, `url`, `genre`, `genre_slug`, `genre_bucket`, `published_at`, `published_ts`, `readers`.

Also: `HeroSlideDTO`, `CinematicHeroSlideDTO`, `PromptDTO`, `GenreTileDTO`, `ContinueDTO`, `ReadingRitualDTO`, `HomePayload`, `LibraryPayload`, `LibraryShelfDTO`, `LibraryListDTO` in [`frontend/src/types/`](../frontend/src/types/). New fields go on the DTO + this doc, not into an island file.
