> **Superseded where it conflicts — see [IMPLEMENTATION-PLAN](IMPLEMENTATION-PLAN.md).**

# HearthWrite — Page-by-page redesign plan ("The Room")

Companion to `HEARTHWRITE-DESIGN-ARCHITECTURE.md` (the build brief). Written 2026-10-10. Same constraints: CSS/SVG/geometric only (no generated or commissioned art), static-first/motion-ready, Wisps-only economy, Weekly Prompt hourglass is a small background prop (top-right, scaled down, out of flow) that never sits behind text, `develop` is trunk, genuine page redesigns grounded in peer patterns (not regression cleanup).

> **Revision (Oct 11, updated with Tre's answers):** the principle in `HEARTHWRITE-DESIGN-ARCHITECTURE.md` ("Design principle revision") applies. Chrome is quiet and content is the hero on every page, but **atmosphere is a per-page decision** (`none` / `tint-only` / `scene`, recorded in the Atmosphere column of `ROLLOUT-CHECKLIST.md`). The story page is `none` (no scenery); **Home keeps its room scene**; props (hourglass, coals, mantel, door) are kept. Where a page below describes shelves, rooms, props, mantels or doors, read it as live guidance **if that page's Atmosphere is `scene`**, otherwise as idea history. Page-by-page rollout and Definition of Done: `ROLLOUT-CHECKLIST.md`.

**Precedent Tre flagged:** adopting the Room direction means *every* page is redesigned. This plan prices that honestly: 17 page types, **2 XL, 7 L, 7 M, 1 S** of work, most of it cheap *after* Phase 0 because every page reuses the same 7 object types.

**Shelf card decision (SUPERSEDED Oct 11 by the locked hover-light + click preview modal, see `SHELF-DETAIL-OPTIONS.md`):** the shelf reveal is **A "Pull & bookplate"** (book pulls forward in 3D, paper bookplate hangs under the rail; on touch it opens a Flyleaf bottom sheet). Not the sideways-expanding card. See `assets/shelf-card-hero.jpg`, `assets/shelf-card-compare.jpg`.

**Open decisions before Phase 1** (details in the architecture doc §0.2): (1) Ember ivory default vs dark Room (proposed: ember pack keeps ivory by day, uses its existing dark scheme at dusk/night); (2) paper/bookplate objects vs the "no parchment chrome" rule (proposed: allowed as scene objects, flat and straight-edged); (3) new italic font (Cormorant) vs Lora italic; (4) per-story Mood field.

## Peer patterns this plan borrows (principles, not copies)
- **Quibble / streaming apps:** cover-derived color for story pages; art-led mood; app-like shell with continuous navigation (here: View Transitions). *Not* copied: the sideways-expanding card.
- **Kindle/Apple Books/Libby:** bookshelf as the library metaphor; chapter title pages; calm reader chrome that appears on demand.
- **Letterboxd/Goodreads shelves:** status shelves as the personal library model.
- **Games with a "home base" (e.g. cozy sims):** one room that reflects your progress (streak coals, continue book).

## Overview

| Page | Route / files | Room / metaphor | Phase | Effort | Dependencies |
|---|---|---|---|---|---|
| **Home** | / (React island `home`, `HomeApp.tsx` Evening Desk) | The Room | 1 | XL | Phase 0 complete; RoomScene art parts; Weekly Prompt payload; ShelfReveal |
| **Explore** | /explore/ (island `explore`, `ExploreApp.tsx`) | The Library Stacks | 2 | L | Shelf grid mode; ShelfReveal; Chip/Segmented room skin |
| **Collections** | /collections/ (island `collections`; archive `/collections/{slug}/` stays PHP) | The Curator's Hall | 2 | L | Plaque, Shelf; cover-derived palette util (`deriveCoverPalette`) |
| **Story page** | `singular story` (PHP `HearthWriteStoryHeroRender.php`, CSS `HearthWriteStoryPageCSS.css`; not a React island) | **LOCKED: Quiet Editorial (A)** — see `STORY-PAGE-SPEC.md` | 1 | L | Cover palette derivation (server-side at publish or client canvas sample); Contents + Ribbon components; PHP enqueue scoping `:not(.hw-story-page--room)` |
| **Reader (+ distraction-free)** | `singular chapter` (PHP `HearthWriteChapterReaderRender.php`/`HearthWriteChapterReader.css/js`) | The Page | 1 | L | Reader JS owns chrome state; no extra deps beyond tokens; per-story mood needs an author control in Story Manager Details (Phase 4) |
| **Weekly Prompt (hub / write / leaderboard / archive)** | `/writing-arena/` (PHP `HearthWriteArenaRender.php`, CSS `HearthWriteArena.css`) | The Writing Desk | 2 | L | RoomScene desk variant; Hourglass part (exists in geo.py) |
| **Jobs Board** | `/job-board/` (PHP `HearthWriteQuestBoardRender.php`) | The Notice Board | 3 | M | Ticket component; Phase 0 tokens |
| **Community (circles, rooms, messages, notifications)** | `/communities/`, `/social/`, `/messages/`, `/notifications/` (islands `communities`, `feed`, `messages`, `notifications`) | The Common Hall | 3 | L | Plaque, PaperNote; avatar palette clamp util |
| **Profile** | `/profile/` (PHP `HearthWriteProfileRender.php`, `HearthWriteProfile.css`) | Your Hearth | 3 | L | Cosmetic interaction rules (Phase 0 doc), Coals |
| **Library** | `/library/` (island `library`, `LibraryApp.tsx`) | Your Shelves | 2 | M | Shelf; ShelfReveal |
| **Studio / Story Manager (writer tools)** | `/studio/` PHP dashboard + island `story-manager` (`/studio/write/` focus shell) | The Scriptorium | 4 | XL | All prior phases; motion minimal |
| **Shop / cosmetics** | `/cosmetics/` (PHP `HearthWriteCosmeticsRender.php`) | The Curio Cabinet | 3 | M | Mantel preview component; Wisps balance read API (`HearthWriteWisps.php`) |
| **Settings / Account** | `/settings/` (PHP `HearthWriteSettings.php`) | The Study Drawers | 4 | M | Light system provider |
| **Login / Register / onboarding** | `/login/`, `/register/` (PHP `HearthWriteAuth.php`) | The Threshold | 1 | M | Door scene part; Inputs room skin |
| **Support / Guidebook** | `/guidebook/`, `/help/`, `/suggestions/`, launch pages (migrate-from-royal-road, originality, how-rankings-work) | The Reference Room | 3 | M | Paper sheet; Contents |
| **Error / empty / 404 pages** | 404 template, empty states across islands, offline/“could not load” states | The Dim Room | 1 | S | Phase 0 |
| **Footer / global nav** | PHP `HearthWriteGlobalNav.php` + CSS/JS; footer in Kadence `get_footer()` | Frosted chrome + The Mantel | 1 | M | Phase 0 tokens |

## Page specs

#### Home — **scene KEPT (Tre, Oct 11)**; Atmosphere = `scene`
- **Mock-up:** **`assets/home/home-day.jpg`** (Day, draft, current: room scene kept, fades into shelves, Pull & bookplate reveal) · older Dusk: `assets/round2-home-room-geo.jpg (+ round2-home-phone-geo.jpg)` (its shelf mockup shows the rejected sideways card). **Status: draft day only; needs dusk/night versions and Tre sign-off.**
- **Route / files:** / (React island `home`, `HomeApp.tsx` Evening Desk)
- **Room / metaphor:** **The Room** — a lit hearth room. Continue-reading book on the desk, streak coals in the fireplace, Weekly Prompt note pinned by the hourglass, discovery rails are shelves on the wall.
- **Layout concept:** Hero = layered SVG room (RoomScene, 5 layers) filling the first viewport under the frosted nav; greeting + one primary action over the dark zone of the wall. Below the fold, rails become wall-mounted shelves (Shelf + Book + ShelfReveal) separated by wall wash, not cards-on-canvas. Order: Room → Popular shelf → Hidden gems shelf → Genre drawers (existing `GenreDrawers`, re-skinned as a drawer cabinet) → Latest updates (ledger list) → Community CTA (chairs around hearth Plaque) → footer mantel.
- **Shared components:** RoomScene, Lamp, FrostedNav, Book, Shelf, ShelfReveal, Coals, PaperNote, Hourglass prop, Plaque, Vessel/EmptyState, Mantel footer, Buttons
- **Keeps:** Evening Desk data (`continue_items`, `reading_ritual`, `prompt`), Popular/Hidden gems/Latest sections and REST payload, genre drawers, occupancy rule, promo slots (insertPromoSlots).
- **Changes:** Evening Desk cards -> one composed scene. Rails -> shelves. Streak card -> coals. Weekly prompt card -> pinned note. Empty Continue = unlit lamp + empty desk (Vessel), never fake books.
- **Light (day/dusk/night):** Day: ivory wall, sun shaft through arched window, lamp off, fire low. Dusk (default evening): lamp + fire on, teal moon shaft. Night: lamp 1.1, fire 1.15, stars. Auto by local time; override in Settings > Appearance.
- **Mobile:** Separate portrait recomposition (`RoomScene variant="phone"`): window top, desk with book centre, coals bottom-left, note bottom-right. Shelves become 3-up horizontal scroll rails with tap -> flyleaf sheet. Parallax disabled.
- **Effort:** XL · **Phase:** 1 · **Dependencies:** Phase 0 complete; RoomScene art parts; Weekly Prompt payload; ShelfReveal
- **Acceptance criteria:**
  - [ ] First paint shows the room scene with no layout shift (reserve height with aspect-ratio).
  - [ ] Continue book is a real story cover (or procedural fallback) and links to the chapter URL.
  - [ ] Streak coals reflect `streak_days`; zero streak renders unlit fireplace + Vessel copy.
  - [ ] No more than 2 animated layers (flame, embers); lamp breathing paused when tab hidden.
  - [ ] Lighthouse mobile perf >= 80 on mid-tier Android profile; LCP element is the room SVG or hero text, < 2.5s.
  - [ ] All three time modes render; manual override persists in user meta / cookie.
  - [ ] Existing REST contract `hw/v1/home` unchanged.

#### Explore
- **Mock-up:** `assets/pages-explore.jpg`
- **Route / files:** /explore/ (island `explore`, `ExploreApp.tsx`)
- **Room / metaphor:** **The Library Stacks** — tall bookcases in aisles; filters are the aisle signs and a brass catalog drawer.
- **Layout concept:** Left/top: aisle-sign filter rail (genre, status, length, sort) styled as a brass plaque row + a card-catalog drawer for advanced filters (replaces modal). Results: fluid grid of Books on continuous shelves (rows separated by rails, auto-fill columns via `--hw-card-min`). Result count and sort sit on a shelf-end label. Pagination = "next stack" bookmark ribbon.
- **Shared components:** FrostedNav, Shelf (grid mode), Book, ShelfReveal, Plaque, Chip/Segmented (room skin), Ribbon, Vessel (no results)
- **Keeps:** `hw/v1/explore/filters` + `/stories` contracts, URL state, promo insertion, phone filter sheet.
- **Changes:** Card grid -> shelves-with-books; filter toolbar -> aisle signs; filters modal -> drawer; empty results -> "nothing on this shelf" vessel.
- **Light (day/dusk/night):** Dusk/night: wall wash + per-shelf lamp pool on first shelf only. Day: ivory wall, wood shelves with warm rim light. Lamp does not follow cursor.
- **Mobile:** One-column "stack" list: cover-left rows on a single continuous shelf rail; Filters = bottom sheet (existing `PhoneSheet`); tap row -> flyleaf sheet.
- **Effort:** L · **Phase:** 2 · **Dependencies:** Shelf grid mode; ShelfReveal; Chip/Segmented room skin
- **Acceptance criteria:**
  - [ ] Grid reflows 2-8 columns without book overlap at 360-2560px.
  - [ ] Hover/focus reveals bookplate without row reflow; keyboard arrows move between books.
  - [ ] Filter state in URL; back button restores scroll + filters.
  - [ ] Sponsored cells are labeled and styled as a book with a visible "Sponsored" plaque.
  - [ ] Axe: no critical violations; focus ring visible on every interactive book.

#### Collections
- **Mock-up:** `assets/pages-collections.jpg`
- **Route / files:** /collections/ (island `collections`; archive `/collections/{slug}/` stays PHP)
- **Room / metaphor:** **The Curator's Hall** — display cases and a brass ranking board.
- **Layout concept:** Want-to-Read coverflow -> glass display case row with the lamp spotlight (reuse lift concept B sparingly here as the one editorial exception). Best Story -> large case with Flyleaf-style jacket text. Popular ranks 1-16 -> brass numbered plaques on a long shelf. Genre spotlight -> tabbed drawer fronts. Shelves (Consistently Updated, Trending, Hidden gems, Critically acclaimed) -> four labeled shelves.
- **Shared components:** Shelf, Book, Plaque, Flyleaf panel, ShelfReveal, Segmented, Lamp spotlight (variant)
- **Keeps:** `hw/v1/collections` payload, period boards (daily/weekly/all-time), genre spotlight, phone directory pattern.
- **Changes:** Ivory magazine stage -> lit hall; rank numerals become brass plaques; Best Story panel gets cover-derived backdrop.
- **Light (day/dusk/night):** Same as Home, but lamp is a ceiling spot over the Best Story case.
- **Mobile:** Existing stacked magazine kept (coverflow, best story, numbered ranks) re-skinned; lists open as vertical sheets.
- **Effort:** L · **Phase:** 2 · **Dependencies:** Plaque, Shelf; cover-derived palette util (`deriveCoverPalette`)
- **Acceptance criteria:**
  - [ ] Rank numbers 1..N rendered even when data is sparse (no "starts at 2").
  - [ ] Best Story backdrop derives from cover palette with contrast-safe text (>= 4.5:1).
  - [ ] Period switch does not reload; no CLS.

#### Story page — **LOCKED: direction A "Quiet Editorial"** (revised Oct 11)
> The full implementable spec is **[STORY-PAGE-SPEC.md](STORY-PAGE-SPEC.md)**. It supersedes the earlier "The Book Opens" concept, the `round2-story-geo-*` mock-ups, and the cover-forward / scenery / expanding-card ideas (all rejected by Tre). Mock-ups: `assets/story-v3A/`. The rollout order and Definition of Done for every page are in **[ROLLOUT-CHECKLIST.md](ROLLOUT-CHECKLIST.md)**.

- **Mock-up:** `assets/story-v3A/story-v3A-chapters.jpg` (+ `-tab-overview/-stats/-reviews/-art/-community.jpg`, `-phone.jpg`, `story-v3-theme-variants.jpg`; Day drafts: `story-v3A-day-chapters.jpg`, `story-v3A-day-phone.jpg`)
- **Route / files:** `singular story` (PHP `HearthWriteStoryHeroRender.php`, CSS `HearthWriteStoryPageCSS.css`, JS `HearthWriteStoryFrontendJS.js`; not a React island)
- **Summary:** cover left (360px) with title / synopsis / stat strip / actions beside it; one continuous story-tinted background with one soft glow (no seam, no scenery); sticky minimal-underline tab nav (Chapters default, Overview, Stats, Reviews, Art, Community); two-column body with a typographic chapter list and a slim right rail (Continue card, next chapter, latest, author). Phone: stacked, full-width Continue, scrolling tabs, pinned bottom Continue bar.
- **Keeps:** `.hw-story-page--quiet-stage` structure, all six tabs and their `data-panel` keys, JSON-LD/SSR, AJAX actions and nonces, ratings modal.
- **Changes:** retire the dye-void hero, `.hw-about-stat` tiles and glass cards behind flag class `hw-story-page--room`; palette from the cover via `hw_cover_palette` into `--hw-pg-*` variables with per-pack fallbacks.
- **Effort:** L · **Phase:** 1B · **Dependencies:** Phase 0 gate (tokens, fonts, cover-palette compute), shared shell S1.1–S1.5.
- **Acceptance:** see STORY-PAGE-SPEC §10.

#### Reader (+ distraction-free)
- **Mock-up:** `assets/round2-reader-geo-opening.jpg, round2-reader-geo-body.jpg`
- **Route / files:** `singular chapter` (PHP `HearthWriteChapterReaderRender.php`/`HearthWriteChapterReader.css/js`)
- **Room / metaphor:** **The Page** — night reading; the lamp narrows to the page.
- **Layout concept:** Title-page opener per chapter (chapter label, display title, ornament divider, drop-cap first paragraph). Prose column on `--hw-measure` with reader prefs (font scale, line height, width) unchanged. Chrome = one frosted pill (progress, TOC, settings) that appears on scroll-up; slim progress thread at the very top. Mood chip bottom-center (author-chosen ambience, optional). Distraction-free: pill reduced to a single X (already shipped #121), appears only on scroll-up.
- **Shared components:** TitlePage, ReaderPill, Mood chip, Ribbon (progress), Lamp (deep-night variant), Buttons
- **Keeps:** Reader tokens `--hw-reader-*`, PHP first chapter + REST stream, tracking AJAX, discussion/tools chrome (charcoal glass `--hw-disc-*`), light reader theme as separate concern, ads rules (none in reader).
- **Changes:** Header bar -> pill; chapter heading block -> title page; breadcrumb/nav collision fixed by single chrome owner.
- **Light (day/dusk/night):** Deepest mode regardless of time unless reader theme = light; ambience dims all chrome to 0.6 opacity after 3s idle. Day = light reader theme (paper), not ivory room.
- **Mobile:** Pill collapses to X + progress dot; tap center toggles chrome; title page uses 12vw display clamp; mood chip hidden in DF.
- **Effort:** L · **Phase:** 1 · **Dependencies:** Reader JS owns chrome state; no extra deps beyond tokens; per-story mood needs an author control in Story Manager Details (Phase 4)
- **Acceptance criteria:**
  - [ ] Chrome never overlaps site nav (site nav hidden in reader, one owner).
  - [ ] Scroll-up reveals pill in <= 200ms; scroll-down hides; no layout shift.
  - [ ] Reader prefs persisted exactly as today.
  - [ ] Reduced motion: no fade timers, chrome toggles instantly via tap.
  - [ ] Reading column contrast >= 7:1 for body text in all reader themes.

#### Weekly Prompt (hub / write / leaderboard / archive)
- **Mock-up:** `assets/pages-weekly-prompt.jpg`
- **Route / files:** `/writing-arena/` (PHP `HearthWriteArenaRender.php`, CSS `HearthWriteArena.css`)
- **Room / metaphor:** **The Writing Desk** — a desk by the window; the hourglass is a background prop that never sits behind text.
- **Layout concept:** Hub: desk scene at top (window, hourglass at far right on the desk edge, pinned PaperNote with prompt text in the clear zone). Below: sections as desk-drawer panels — Write (paper sheet editor), Entries (stack of Notes), Leaderboard (brass plaques on the mantel), Archive (card-catalog drawers by week). Write: full-width paper sheet with lamp pool; timer shown as the hourglass (decorative) plus text countdown.
- **Shared components:** RoomScene (desk variant), Hourglass prop, PaperNote, Plaque, Ticket (rewards), Buttons, Contents list (archive)
- **Keeps:** Arena data/AJAX (`hw_arena_*`), Wisps rewards only (no other currency), entry rules, weekly cron, homepage card payload.
- **Changes:** Ivory hub chrome -> room desk; hourglass illustration moves to background; leaderboard rows -> plaques.
- **Light (day/dusk/night):** Window carries the day/dusk/night sky so the prompt feels timed. Hourglass sand glows by lamp. Night: moonlit desk.
- **Mobile:** Desk scene crops to hourglass + note; sections stack; write screen is a full-screen paper sheet with sticky Submit.
- **Effort:** L · **Phase:** 2 · **Dependencies:** RoomScene desk variant; Hourglass part (exists in geo.py)
- **Acceptance criteria:**
  - [ ] Hourglass SVG occupies a reserved column; text boxes never overlap it at 320-2560px (visual test).
  - [ ] Timer text meets contrast; countdown announced via aria-live=off (no spam), final minute polite.
  - [ ] Submit/rewards use Wisps only.

#### Jobs Board
- **Route / files:** `/job-board/` (PHP `HearthWriteQuestBoardRender.php`)
- **Room / metaphor:** **The Notice Board** — perforated tickets pinned to cork-less dark wood.
- **Layout concept:** Board panel with tickets in masonry-lite columns; Ticket component (already the strongest object in the audit) becomes the system ticket. Filters as pinned index tabs. Empty state: an empty board with a single lit pin.
- **Shared components:** Ticket, Plaque, Chip, Vessel, Buttons
- **Keeps:** Claim/settle flows, quarantine, catalog, URLs, payouts in Wisps.
- **Changes:** Header collision fixed; board gets wall + shelf lighting; official vs community jobs get distinct ticket stock colors.
- **Light (day/dusk/night):** Board is lit by lamp from above-left; tickets cast soft shadows.
- **Mobile:** Single column tickets, filters as horizontal tabs.
- **Effort:** M · **Phase:** 3 · **Dependencies:** Ticket component; Phase 0 tokens
- **Acceptance criteria:**
  - [ ] Ticket keyboard focus + Enter claims flow opens existing modal.
  - [ ] No "No tickets match" flash on first load (skeleton).

#### Community (circles, rooms, messages, notifications)
- **Route / files:** `/communities/`, `/social/`, `/messages/`, `/notifications/` (islands `communities`, `feed`, `messages`, `notifications`)
- **Room / metaphor:** **The Common Hall** — chairs around hearths for circles; **The Letter Room** for messages.
- **Layout concept:** Communities hub: hall of hearths — each circle a small hearth Plaque with occupancy embers (members count as lit logs, not "0 members" text), featured rail on a mantel. Room view: banner contained, discussion as paper notes on a board; rules in a side plaque. Messages: letters on a desk (thread list = stack of envelopes; thread = ruled paper). Notifications: a tray of small notes.
- **Shared components:** Plaque, PaperNote, Chip, Buttons, Avatar (frame cosmetics preserved), Vessel
- **Keeps:** `hw/v1/social/*` REST, composer/toast patterns, phone list-then-detail, cosmetic frames/badges/username effects.
- **Changes:** Letter-tile avatars (saturated) -> palette-clamped tiles using `--hw-room-*` hues; empty communities -> "cold hearth" vessel.
- **Light (day/dusk/night):** Cool teal moon shaft toward messages (night letters); circles use warm pool.
- **Mobile:** Existing phone segment/list-then-detail retained, re-skinned.
- **Effort:** L · **Phase:** 3 · **Dependencies:** Plaque, PaperNote; avatar palette clamp util
- **Acceptance criteria:**
  - [ ] Cosmetic frames/username effects render unchanged inside notes (visual regression).
  - [ ] Occupancy rule: empty circle shows geometric vessel, not fake members.

#### Profile
- **Route / files:** `/profile/` (PHP `HearthWriteProfileRender.php`, `HearthWriteProfile.css`)
- **Room / metaphor:** **Your Hearth** — a personal mantel with a trophy shelf and a reading chair.
- **Layout concept:** Header = mantel: avatar frame centered, display name, title, streak coals. Tabs (Overview, Progress, Shelves, Activity) as drawer fronts. Progress medals/seals on a trophy shelf using Book/Shelf lighting; reader vs author modes switch the shelf contents. Customize Hearth (cosmetics) previews live in the mantel scene.
- **Shared components:** Mantel, Coals, Shelf, Plaque, Badges (existing progression icons), Tabs, Buttons
- **Keeps:** Cosmetic packs (frame, badge, username effect, atmosphere), `hw_profile_*` AJAX, progression v2, admin View links.
- **Changes:** Ivory hub -> mantel scene; profile theme atmosphere composes with room lighting (see theme interaction).
- **Light (day/dusk/night):** Lamp always on for profile owner view ("your lamp"); public view uses the viewer time-of-day.
- **Mobile:** Mantel crops to avatar + coals; tabs scroll; shelves become 2-up grid.
- **Effort:** L · **Phase:** 3 · **Dependencies:** Cosmetic interaction rules (Phase 0 doc), Coals
- **Acceptance criteria:**
  - [ ] Profile atmosphere packs still apply and never break contrast.
  - [ ] Public profile of a user without cosmetics looks complete (no empty slots).

#### Library
- **Route / files:** `/library/` (island `library`, `LibraryApp.tsx`)
- **Room / metaphor:** **Your Shelves** — a personal bookcase: Reading / Want to read / Finished / On hold / Dropped.
- **Layout concept:** Continue strip = books lying on the desk (ContinueCard re-skinned with progress ribbon); five labeled shelves (one per status) as Shelf rows; History as a ledger list; Custom lists as labeled drawers.
- **Shared components:** Shelf, Book, ShelfReveal, Ribbon, Plaque, Vessel, Contents (history)
- **Keeps:** `hw/v1/library` payload, custom-list AJAX, phone sticky segments.
- **Changes:** DiscoveryGrid + StoryCard -> Shelf + Book; shelf marks.
- **Light (day/dusk/night):** Home lighting; "Reading" shelf gets the lamp pool.
- **Mobile:** Sticky shelf segments + cover grid retained; book tap -> flyleaf sheet with Continue.
- **Effort:** M · **Phase:** 2 · **Dependencies:** Shelf; ShelfReveal
- **Acceptance criteria:**
  - [ ] Moving a story between shelves animates book sliding (<= 300ms, reduced motion = instant).
  - [ ] Empty shelf shows Vessel, no placeholder books.

#### Studio / Story Manager (writer tools)
- **Route / files:** `/studio/` PHP dashboard + island `story-manager` (`/studio/write/` focus shell)
- **Room / metaphor:** **The Scriptorium** — a quiet workshop; the room recedes to a single lamp.
- **Layout concept:** Dashboard: calm desk, no scene art; the lamp, wood rails, paper sheets for the manuscript, plaques for KPIs. Focus write shell: manuscript on paper sheet (65-75ch), binder as a side drawer, records drawer. Analytics stays chart-led (no decoration over data).
- **Shared components:** Lamp (no scene), Paper sheet, Plaque, Buttons/Inputs, Ribbon, Drawer panel
- **Keeps:** All AJAX/REST, story manager flags (`HW_STORY_MANAGER_FOCUS`), import flows, monetization screens, ledger.
- **Changes:** Token + chrome re-skin only in Phase 4a; per-story Mood control added in Details (Phase 4b).
- **Light (day/dusk/night):** Auto time-of-day but capped at dusk (never bright day) for writing comfort unless user chooses Day.
- **Mobile:** Existing sheets for Binder/Sections/Codex retained.
- **Effort:** XL · **Phase:** 4 · **Dependencies:** All prior phases; motion minimal
- **Acceptance criteria:**
  - [ ] No new motion in editing surfaces; only focus rings and save-state transitions.
  - [ ] Editor input latency unchanged (profile typing in long chapters).
  - [ ] Charts retain accessible colors.

#### Shop / cosmetics
- **Route / files:** `/cosmetics/` (PHP `HearthWriteCosmeticsRender.php`)
- **Room / metaphor:** **The Curio Cabinet** — glass cabinet of frames, badges, packs; price shown in Wisps only.
- **Layout concept:** Cabinet grid of glass-front cells (Plaque + preview); selecting an item opens a flyleaf-style panel with live preview on the mantel. Wisps balance shown as a small lantern jar in the header. No other currencies or prices.
- **Shared components:** Plaque, Flyleaf panel, Mantel preview, Buttons, Chip
- **Keeps:** Cosmetics AJAX/earn rules, pack catalog, previews (`theme.png` stays shop-only).
- **Changes:** Grid of cards -> cabinet; preview in context.
- **Light (day/dusk/night):** Cabinet lit from inside (inner glow), outside lamp on.
- **Mobile:** Two-column cabinet, bottom sheet preview.
- **Effort:** M · **Phase:** 3 · **Dependencies:** Mantel preview component; Wisps balance read API (`HearthWriteWisps.php`)
- **Acceptance criteria:**
  - [ ] Only Wisps are displayed anywhere on the page.
  - [ ] Purchase confirm uses `hwConfirm`; errors via `hwToast`.

#### Settings / Account
- **Route / files:** `/settings/` (PHP `HearthWriteSettings.php`)
- **Room / metaphor:** **The Study Drawers** — calm, utilitarian, still lit.
- **Layout concept:** Two-column drawers (nav left, panel right). Appearance panel hosts the Lamp control: Auto / Day / Dusk / Night + UI theme pack + reduced motion note + effects (Full / Lite / Off).
- **Shared components:** Drawer panel, Segmented, Inputs, Toast
- **Keeps:** All settings tabs, pack picker, notification prefs, account deletion flow.
- **Changes:** Adds Lamp + Effects controls; token re-skin.
- **Light (day/dusk/night):** Dusk-capped like Studio.
- **Mobile:** Existing single column.
- **Effort:** M · **Phase:** 4 · **Dependencies:** Light system provider
- **Acceptance criteria:**
  - [ ] Lamp setting persists in user meta `hw_room_time` (auto|day|dusk|night) and guest cookie `hw_room_time`.
  - [ ] Changing it updates `data-hw-time` live without reload.

#### Login / Register / onboarding
- **Mock-up:** `assets/pages-login.jpg`
- **Route / files:** `/login/`, `/register/` (PHP `HearthWriteAuth.php`)
- **Room / metaphor:** **The Threshold** — a lit door at dusk; signing in opens it.
- **Layout concept:** Centered arched door SVG (frame, panels, brass handle, light spilling from the crack). Form sits in a paper plaque on the door or beside it. On success, door opens (scale/opacity) into Home room. Onboarding: "pick your seat and lamp" = choose genres (existing genre onboarding) as books taken from a shelf into your bag.
- **Shared components:** Door scene, Plaque, Inputs, Buttons, Lamp
- **Keeps:** Auth AJAX, welcome flash (`?hw_welcome=1`), validation, genre onboarding data.
- **Changes:** White card -> door scene; no marketing copy added.
- **Light (day/dusk/night):** Evening always for first impression? No: follows time-of-day; at night the door glows warm.
- **Mobile:** Door crops to arch top; form below.
- **Effort:** M · **Phase:** 1 · **Dependencies:** Door scene part; Inputs room skin
- **Acceptance criteria:**
  - [ ] Form works with JS disabled (progressive).
  - [ ] Door-open transition is purely decorative, skipped under reduced motion, never delays navigation > 300ms.
  - [ ] Autofill styling legible in all modes.

#### Support / Guidebook
- **Route / files:** `/guidebook/`, `/help/`, `/suggestions/`, launch pages (migrate-from-royal-road, originality, how-rankings-work)
- **Room / metaphor:** **The Reference Room** — card catalogue drawers and a reading lamp.
- **Layout concept:** Guidebook: topics as catalogue drawers (grid of labeled drawer fronts), article as paper page with ribbon TOC. Suggestions: pinned notes with vote ticks. Launch pages: single paper sheet with ornament.
- **Shared components:** Drawer panel, PaperNote, Ribbon, Contents, Buttons
- **Keeps:** Guidebook CPT, seed, search; suggestions AJAX.
- **Changes:** Ivory article chrome -> paper on dark wall (day = ivory).
- **Light (day/dusk/night):** Reading-friendly: lamp pool over article.
- **Mobile:** Drawers become list; article full width.
- **Effort:** M · **Phase:** 3 · **Dependencies:** Paper sheet; Contents
- **Acceptance criteria:**
  - [ ] Article body contrast >= 7:1; headings anchor-linkable; TOC keyboard navigable.

#### Error / empty / 404 pages
- **Route / files:** 404 template, empty states across islands, offline/“could not load” states
- **Room / metaphor:** **The Dim Room** — the lamp has gone out; one action relights it.
- **Layout concept:** EmptyState component: small geometric scene (unlit lamp, empty shelf, closed door, cold hearth) + one sentence + one primary action. 404: dark room, lamp off; button "Light the lamp" returns home with a brief lamp-on transition. Load failure (home first-load): inline retry with unlit lamp, never a blank page.
- **Shared components:** EmptyState / Vessel, Lamp, Buttons
- **Keeps:** Occupancy rule (vessels, not fake content), existing error messages semantic.
- **Changes:** Standardizes every empty/error state to one component.
- **Light (day/dusk/night):** Always one step darker than current mode.
- **Mobile:** Same, smaller scene.
- **Effort:** S · **Phase:** 1 · **Dependencies:** Phase 0
- **Acceptance criteria:**
  - [ ] Each state has a heading, one action, and an accessible name.
  - [ ] No state shows raw HTML entities or "0 members"-style dead numbers.

#### Footer / global nav
- **Route / files:** PHP `HearthWriteGlobalNav.php` + CSS/JS; footer in Kadence `get_footer()`
- **Room / metaphor:** **Frosted chrome + The Mantel** — nav is a frosted glass bar; footer is the mantel with a row of candles/links.
- **Layout concept:** Nav: floating frosted bar (blur 22px, 62px, radius 20px) with wordmark flame, links, Write, search, avatar; becomes opaque pill on scroll on phones. Footer: mantel strip (wood rail + small silhouettes) with link columns above it.
- **Shared components:** FrostedNav, Mantel, Buttons, Avatar
- **Keeps:** PHP ownership of nav, auth/search AJAX, bottom tab bar on phone, nav theme switch -> becomes Lamp switch.
- **Changes:** Light/dark switch generalizes to Lamp (Auto/Day/Dusk/Night); breadcrumb collision resolved by making reader hide site nav.
- **Light (day/dusk/night):** Nav glass tint follows `--hw-room-glass`; flame icon brightness follows lamp.
- **Mobile:** Slim top bar + bottom tab bar kept (44px targets).
- **Effort:** M · **Phase:** 1 · **Dependencies:** Phase 0 tokens
- **Acceptance criteria:**
  - [ ] Nav never overlaps page headings on scroll (z-index + sticky offsets documented).
  - [ ] Backdrop-filter falls back to solid surface when unsupported or fx=off.
  - [ ] Keyboard: skip link, focus order, visible focus.


---

## Build order

### 8.3 Phased build order
| Phase | Scope | Exit criteria |
|---|---|---|
| **0 — Foundations** (flag OFF in prod) | tokens (`room.css`), flag + time/fx boot, Settings Lamp + Effects controls, pack adapters, `ProceduralCover` lib, `Book`, `ShelfRow`, `ShelfReveal`, `FlyleafSheet`, `FrostedNav` skin, `EmptyState`, Plaque/Paper/Ribbon, Storybook coverage, Playwright visual harness, perf harness | Storybook shows every component in 3 times × 4 packs; visual baselines committed; flag off ⇒ zero diff on live pages |
| **1 — Flagship** | Home (RoomScene), Story page, Reader (title page + pill), Login/Register (door), global nav + mantel footer, empty/404 states | Tre phone smoke on hearthwrite.com with `?hw_room=1`; perf budgets met; legacy CSS scoped out |
| **2 — Discovery & library** | Explore (stacks), Collections (hall), Library (your shelves), Weekly Prompt hub/write | each behind the same flag; ShelfReveal everywhere books appear |
| **3 — Social & economy** | Jobs Board, Community/messages/notifications, Profile, Shop, Guidebook/Support | cosmetics regression suite green |
| **4 — Writer tools & polish** | Studio/Story Manager re-skin, Settings polish, per-story Mood (4b), View Transitions, motion polish, retire legacy CSS | flag defaults ON; legacy selectors deleted in a cleanup PR |
| **5 — Optional** | ambient audio (opt-in), more room variants (seasonal) | out of scope for now |

Effort legend: S ≤ 1 day · M 2–4 days · L 1–2 weeks · XL 2+ weeks (for one engineer + review).


## Performance budgets (mobile CPU/GPU, SVG filter cost, reduced motion)

### 5.6 Performance budgets (acceptance criteria)
| Budget | Target |
|---|---|
| Room SVG markup | ≤ 70 KB uncompressed / ≤ 18 KB gzip per variant; ≤ 450 DOM nodes (desktop), ≤ 300 (phone) |
| SVG filters | ≤ 6 distinct blur filters, **all static** (applied to non-animated groups); max blur radius 30; no `feTurbulence` on anything > 400×400 px except the one pre-rendered grain data-URI; no filter on animated elements |
| Animated layers | ≤ 2 composited animated layers on screen (flame group, light layer) + ember field; 0 in reduced-motion/off |
| Blend modes | `mix-blend-mode: screen` only on ≤ 6 elements in the scene; replace with plain alpha gradients in `lite`/`off` |
| backdrop-filter | ≤ 1 visible per viewport (the nav / pill); never on scrolling lists |
| Mobile CPU/GPU | mid-tier Android (Moto G Power class) sustains ≥ 50 fps scrolling Home with `full`; auto-fallback to `lite` when `deviceMemory ≤ 2`, `hardwareConcurrency ≤ 2`, `saveData`; GPU memory < 60 MB for the home room |
| Web Vitals (mobile, 4G) | LCP < 2.5s, INP < 200ms, CLS < 0.05 (reserve scene height via `aspect-ratio`) |
| JS | Room/Shelf code ≤ 18 KB gzip added to each island chunk; covers lib ≤ 8 KB gzip; code-split scene by variant |
| Fonts | ≤ 2 additional WOFF2 (Cormorant italic 400/500 subset Latin) ≤ 40 KB total; `font-display: swap` |
| Images | 0 raster images added. Existing real covers lazy-loaded |


Reduced motion: `prefers-reduced-motion: reduce` and `data-hw-fx="off"` disable flame/ember/breathing/parallax/View Transitions/3D pull; hover reveal becomes an opacity-only plate with a 2px lift.

## Accessibility

### 8.7 Accessibility requirements (summary)
Contrast per §2.5; text over scenes only in zones with guaranteed ≥ 4.5:1 (measure on all three times); focus ring `--hw-room-focus` (≥ 3:1 against any background; never removed); every object has a text alternative (name, state, numbers — never color-only); keyboard model for shelves (roving tabindex); sheets trap focus and restore it; motion is optional (§3.3); zoom 200% without horizontal scroll; touch targets ≥ 44px; `lang`, landmarks, headings order preserved; decorative SVG `aria-hidden`; alt text for real covers = "Cover of {title}".


## Migration strategy (WP/Kadence + Vite)

### 8.4 Migration strategy: ship incrementally behind a flag without breaking pages
1. **Flag layers.** `HW_ROOM_UI` (global kill/enable) → `?hw_room=1|0` QA (admins, or any logged-in user when `WP_DEBUG`, same rule as `?hw_ui=`) → per-user opt-in meta `hw_room_beta` for Tre + testers → percentage/default-on at Phase 4. Per-surface sub-flags via filter `apply_filters('hw_room_surface_enabled', true, $surface)` so Home can ship before Explore.
2. **Dual-class scoping.** Room CSS is written under `html[data-hw-room="1"] …` / `.hw-room …`. Legacy rules that would conflict get `:not(.hw-room)` (or `:not(.hw-story-page--room)`) — **in the same PR that introduces the room rule** (CSS Standards requirement). Never layer new layout over old `!important` hacks.
3. **One paint owner.** Home/Explore/Collections/Library stay React-owned: add the room sections as new components selected by the flag (`HomeApp` renders `RoomHome` vs `EveningDesk`); legacy section CSS is not enqueued when the room is on (follow the `HW_*_REACT` enqueue pattern).
4. **PHP surfaces** (story, reader, arena, studio, auth, settings, guidebook): add a body class and a new stylesheet loaded **only when the flag is on**; keep the old stylesheet loaded when off.
5. **Data contracts untouched.** No REST/AJAX/nonce/meta key changes except additive: `hw_room_time` (user meta), `hw_room_beta`, `hw_cover_palette` (post meta), optional `hw_story_mood`.
6. **Theme packs & cosmetics.** See §3.4. Add a Playwright matrix: pack × time × 6 key pages (smoke screenshots + contrast probe).
7. **Rollback.** Flag off = old site; no DB migration required. Keep legacy CSS until Phase 4 cleanup PR.
8. **Cache.** The time attribute is client-corrected, so page caching (if any) stays valid; never vary cache by time of day. `hw_room_time` pref is applied by cookie + inline boot script, not by cache key.
9. **Minify step.** After any `kadence-child` CSS/JS edit: `cd frontend && npm run minify:theme` (WordPress serves `.min.*` when `SCRIPT_DEBUG` is off).


## Verification

### 8.6 Verification checklist (every PR)
1. `cd frontend && npm run lint && npm run build` (and `npm run minify:theme` for theme edits); PHP: `composer` phpcs/phpstan per `.github/workflows/php-tests.yml` **[VERIFY commands]**.
2. Storybook story + `catalog/index.ts` entry for each new component/section (review gate).
3. **Visual regression**: Playwright (`infra/browser`) screenshots with `?hw_room=1&hw_room_time=dusk&hw_fx=off` (animations frozen, grain off, fonts loaded) at 390, 768, 1280, 1440 px; diff threshold 0.2%; baselines committed; matrix pack × time for key pages weekly.
4. **A11y**: axe on every changed page (0 serious/critical); keyboard walk-through; contrast probe on text over scene; reduced-motion run.
5. **Perf**: Lighthouse mobile ≥ 80, budgets in §5.6, DOM node counts, `fx=lite` verified.
6. **Cosmetics regression**: profile frame, badge, username effect render inside notes/plaques unchanged.
7. **Phone smoke on live** (Tre's workflow): after Code N Dev deploys, open `https://hearthwrite.com/?hw_room=1` on a phone; check Home, a story, reader (scroll-up chrome, DF X), login; report with screenshots.
8. **Occupancy audit**: grep that no component renders placeholder books/members when data is empty.
9. **Rollback test**: `?hw_room=0` still renders the old page correctly.


## Risks

### 8.8 Risks
| Risk | Impact | Mitigation |
|---|---|---|
| Existing rule conflict (ivory default) | rework | decide §0.2 first; Ember pack day=ivory keeps default intact |
| Scene art quality/maintainability | looks amateur if parts are crude | port `geo.py` parts faithfully; Storybook gallery; Tre review gates per scene |
| Mobile performance | jank on low-end phones | budgets §5.6, `lite` auto-tier, static-first |
| Legacy CSS fights | regressions | `:not()` scoping in same PR, one paint owner, visual regression |
| Story palette extraction cost | slow publish / wrong colors | server-side once, cache in meta, fallback to genre dye, clamp contrast |
| Scope (every page redesigned) | long tail | phased plan; flagship first; later pages reuse objects so cost drops |
| View Transitions support | inconsistent feel | pure enhancement; fallback is instant nav |
| Procedural covers mistaken for fake content | trust | only as cover fallback; label nothing; occupancy rule enforced by test |
| Ads/promo cells in shelves | policy | Sponsored plaque; no ads in reader/story chrome |
| Time-of-day surprising users (suddenly bright/dark) | annoyance | Auto badge, easy override, 600ms crossfade, no change mid-session unless user toggles or reloads |
| Font weight cost | LCP | subset, 2 files, swap |
| Dark-ember mismatch with Cinder | two near-identical dark looks | decide whether dusk/night under Ember should simply *be* Cinder values (recommended: reuse Cinder tokens for surfaces; Room only adds scene/light) |


