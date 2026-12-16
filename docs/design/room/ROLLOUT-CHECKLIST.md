# HearthWrite — Rollout checklist: apply the new design direction to every page (quiet by default; atmosphere is decided per page)

> Status: draft for Tre's review (2026-10-11, updated the same evening with Tre's answers to the six open questions — see §10, "Resolved by Tre, Oct 11"). Not pushed. Companion to `STORY-PAGE-SPEC.md` (locked), `HEARTHWRITE-DESIGN-ARCHITECTURE.md` (tokens, packs, flag) and `PAGE-REDESIGN-PLAN.md` (per-page ideas, older/heavier).
> Page inventory derived from `docs/frontend-catalog.md`, `docs/story-page-system.md`, `docs/css-system.md`, `docs/author-dashboard.md`, `docs/monetization-system.md`, `docs/social-messaging-system.md`, `docs/release-quality-checklist.md` and the `kadence-child` file tree on `develop` (2026-10-11). **[VERIFY]** marks routes/files inferred from names.

**How to use:** work top to bottom. Tick boxes in the PR that does the work. Update the tracker table below in the same PR (one line per page). A page is *done* only when its Definition of Done (§5) is fully ticked, Tre has smoked it on `develop`, and the tracker says `Shipped`.

## 0. Progress tracker

Status values: `Not started` · `Mockup needed` · `Mockup locked` · `In PR #n` · `On develop` (smoke pending) · `Smoked` (Tre OK) · `Live` (on main + deployed).
Atmosphere values (per page, see §1a): `none` (no scenery, no props; story-page style) · `tint-only` (page tint + one soft glow, no scene) · `scene` (an SVG room scene / props are allowed in a defined region). **✔** = decided by Tre (every level first proposed here was approved by Tre, Oct 11, so all rows are ✔).
Mockup values: **LOCKED** (approved by Tre) · **NEEDS MOCKUP** · **PATTERN-DERIVED** (built from the shared kit and a locked sibling; reviewed from PR screenshots, no separate mockup) · **N/A**.

| ID | Page / item | Phase | Order | Effort | Mockup | Atmosphere | Status | PR |
|---|---|---|---|---|---|---|---|---|
| G0 | Phase 0 gate (precedence rule, fonts, tokens, flag, palette compute, test harness) | 0 | — | L | — | — | Not started |  |
| S1.1 | Global nav (+ phone top bar / tab bar, Lamp switch, wallet chip) | 1A | 1 | M | PATTERN-DERIVED | — | Not started | |
| S1.2 | Footer (hairline default; mantel variant on `scene` pages) | 1A | 2 | M | PATTERN-DERIVED | — | Not started | |
| S1.3 | Controls kit v2 (buttons, chips, segmented, tabs, badges, inputs) | 1A | 3 | M | PATTERN-DERIVED | — | Not started | |
| S1.4 | Cards and cover frame (StoryCard, PromoCard, cover object, progress bar, avatar, tag chip) | 1A | 4 | M | PATTERN-DERIVED | — | Not started | |
| S1.5 | Page palette provider (`--hw-pg-*`) + glow + hairline/section-header/type utilities | 1A | 5 | M | PATTERN-DERIVED | — | Not started | |
| S1.6 | Overlays (modal, bottom sheet, dropdown, toast, lightbox) | 1A | 6 | M | PATTERN-DERIVED | — | Not started | |
| S1.7 | Forms and validation (inputs, selects, textareas, errors) | 1A | 7 | M | PATTERN-DERIVED | — | Not started | |
| S1.8 | Empty / loading / error states (`EmptyState` / `Vessel`) | 1A | 8 | M | PATTERN-DERIVED | — | Not started | |
| S1.9 | Scene kit (scene region + props: lamp, hourglass, coals, mantel, door). Only pages with Atmosphere = `scene` use it | 1A | 9 | L | DRAFT (home-day) + round-2 | — | Not started | |
| A1 | **Asset Set 1 — shared kit** (tokens CSS, `hw-defs` filter/light library, paper objects, icons, QA gate) — see `ASSET-PIPELINE.md` §8 | 1A | 0 | M | PROTOTYPE built (`design/assets/pipeline`) | — | Not started | |
| A2 | **Asset Set 2 — covers + spines** (3 tiers, `--cv-*` palette vars, production path decision) | 1A | 0 | M | PROTOTYPE built | — | Not started | |
| A3 | **Asset Set 3 — Home scene kit** (= S1.9 art; split into reusable layers) | 1A | 0 | L | Home v2 mockups DRAFT (`assets/home/home-v2-*.jpg`) — needs Tre sign-off | scene ✔ | Mockup draft | |
| A4 | **Asset Set 4 — per-page atmosphere assets** (by level: 4a none = nothing, 4b tint-only marks, 4c scene pages reusing Set 3) | 2–4 | — | S–L | per page | per page | Not started | |
| R1 | Story page + 6 tabs (Chapters, Overview, Stats, Reviews, Art, Community) | 1B | 1 | L | LOCKED (dark) · day = DRAFT | none ✔ | Mockup locked | |
| R2 | Chapter reader (+ distraction-free mode, + mobile) | 1B | 2 | L | NEEDS MOCKUP | none / tint-only ✔ | Mockup needed | |
| R3 | Home | 1B | 3 | XL | DRAFT (day only) | scene ✔ | Mockup draft — needs dusk/night versions, pack-variant proof + Tre sign-off | |
| R4 | Login / Register / Lost password / onboarding | 1B | 4 | M | NEEDS MOCKUP | scene ✔ | Mockup needed | |
| R5 | 404, empty, and offline / "could not load" states | 1B | 5 | S | PATTERN-DERIVED | tint-only ✔ | Not started | |
| R6 | Explore | 2 | 1 | L | LOCKED (r6c, night) · day = untuned | scene ✔ (window header + side bookcases) | `On develop` (smoke pending) | Room flag only; flag-off unchanged |
| R7 | Collections hub | 2 | 2 | L | LOCKED (r6b) | scene ✔ (reading-chair hero + side vignettes) | `On develop` (smoke pending) | Room flag only; flag-off unchanged |
| R8 | Collection archive | 2 | 3 | M | PATTERN-DERIVED | tint-only ✔ | Not started | |
| R9 | Library | 2 | 4 | M | NEEDS MOCKUP | scene ✔ (shelves only) | Mockup needed | |
| R10 | Rankings / leaderboards | 2 | 5 | M | N/A | n/a | Retired; 301 to Collections | |
| R11 | Weekly Prompt (hub / write / leaderboard / archive) | 2 | 6 | L | NEEDS MOCKUP | scene ✔ (desk band) | Mockup needed | |
| R12 | Communities (discovery + room) | 3 | 1 | L | NEEDS MOCKUP | tint-only ✔ | Mockup needed | |
| R13 | Social feed + post focus | 3 | 2 | M | PATTERN-DERIVED | none ✔ | Not started | |
| R14 | Messages | 3 | 3 | M | PATTERN-DERIVED | none ✔ | Not started | |
| R15 | Notifications | 3 | 4 | S | PATTERN-DERIVED | none ✔ | Not started | |
| R16 | Profile (public + own, banner, Customize Hearth, Progress) | 3 | 5 | L | NEEDS MOCKUP | tint-only ✔ | Mockup needed | |
| R17 | Jobs Board | 3 | 6 | M | PATTERN-DERIVED | none ✔ | Not started | |
| R18 | Shop / cosmetics | 3 | 7 | M | NEEDS MOCKUP | tint-only ✔ | Mockup needed | |
| R19 | Wallet + Embers purchase | 3 | 8 | M | PATTERN-DERIVED | none ✔ | Not started | |
| R20 | Premium | 3 | 9 | S | PATTERN-DERIVED | tint-only ✔ | Not started | |
| R21 | Studio shell + Overview | 4 | 1 | XL | NEEDS MOCKUP | none ✔ | Mockup needed | |
| R22 | Studio: Stories (creator library) | 4 | 2 | M | PATTERN-DERIVED | none ✔ | Not started | |
| R23 | Studio: Analytics, Audience, Almanac | 4 | 3 | L | PATTERN-DERIVED | none ✔ | Not started | |
| R24 | Studio: Chapters | 4 | 4 | M | PATTERN-DERIVED | none ✔ | Not started | |
| R25 | Studio: Community + Art queue | 4 | 5 | M | PATTERN-DERIVED | none ✔ | Not started | |
| R26 | Studio: Monetization | 4 | 6 | M | PATTERN-DERIVED | none ✔ | Not started | |
| R27 | Studio: Create Story + import | 4 | 7 | M | PATTERN-DERIVED | none ✔ | Not started | |
| R28 | Story Manager (Manage story) | 4 | 8 | XL | NEEDS MOCKUP | none ✔ | Mockup needed | |
| R29 | Focus write | 4 | 9 | L | PATTERN-DERIVED | none ✔ | Not started | |
| R30 | Settings / Account (incl. Appearance) | 4 | 10 | M | NEEDS MOCKUP | none ✔ | Mockup needed | |
| R31 | Guidebook + Help | 4 | 11 | M | PATTERN-DERIVED | none ✔ | Not started | |
| R32 | Suggestions | 4 | 12 | S | PATTERN-DERIVED | none ✔ | Not started | |
| R33 | Launch / marketing pages | 4 | 13 | S | PATTERN-DERIVED | tint-only ✔ | Not started | |
| R34 | Legal (Privacy, Terms) | 4 | 14 | S | PATTERN-DERIVED | none ✔ | Not started | |
| R35 | Transactional emails | 4 | 15 | S | N/A | N/A | No-op; all mail is plain text | |
| R36 | Admin-facing (wp-admin, Arena admin, Moderation admin, login logo) | 4 | 16 | S | OUT OF SCOPE | N/A | Not started | |
| C1–C4 | Phase 5 cleanup (flip default, delete legacy, merge docs, retire dead assets) | 5 | — | M | — | — | Not started | |

**Mockup queue (what Tre needs to see next, in this order)**

| # | Mockup | Why this order |
|---|---|---|
| 1 | **Home** — *draft day exists* (`assets/home/home-day.jpg`: scene kept, ivory-day lighting, shelves; the shelf reveal is now the LOCKED hover-light + click preview modal, see `SHELF-DETAIL-OPTIONS.md`). **Update Oct 11:** Home v2 (Day, Dusk, Night, phone, and the pack proof in cinder/midnight/parchment) now exists in `assets/home/home-v2-*.jpg` (generated by `design/assets/pipeline`). **Still needed:** Tre sign-off and a decision on the two Blender props | Highest traffic, sets the tone for every discovery page. Scene is **kept** (Tre, Oct 11), so this is now a lighting/polish exercise, not a yes/no question |
| 2 | **Story page, Day (ivory) variant** — *draft exists* (`assets/story-v3A/story-v3A-day-chapters.jpg`, `story-v3A-day-phone.jpg`, teal story). **Still needed:** Tre sign-off; the other five tabs in Day are not mocked (pattern-derived from this one) | Story is locked; Day draft proves the light scheme and the per-story clamped accent |
| 3 | **Reader** (title opener, chrome, DF, discussion; light + dark) | Second flagship page after the story |
| 4 | **Explore** (+ phone stream) | Defines the grid + toolbar used by Collections, Library, Jobs |
| 5 | **Collections hub** | Rank list + carousel patterns |
| 6 | **Login/Register** | Small, first impression for new users |
| 7 | **Library** | Personal shelf pattern |
| 8 | **Profile** | Identity-heavy; cosmetics must still read |
| 9 | **Weekly Prompt** | Typography-led page |
| 10 | **Communities/feed** (one sheet) | Social list pattern |
| 11 | **Studio shell + Overview**, then **Manage/Focus** (one sheet each) | Writer tools, last |
| 12 | **Settings > Appearance** (pack picker + Lamp) | Only new UI in Settings |
| 13 | **Shop** | Cosmetics preview layout |
| 14 | **Pack variants — Home scene is required (Tre, Oct 11):** Home hero recoloured in cinder / midnight / parchment (+ ember Dusk and Night); optionally the story page in the same three packs (glow-only tint) | Visual proof the four packs work from the start and that the scene is recoloured by pack tokens, not only the chrome. **Do it with the Home dusk/night mockups (#1), before the scene kit S1.9 is built** |

Every other page is pattern-derived: no mockup, but the PR must attach screenshots for review.

## 1. The rules every page follows (read once)

1. **Content is the hero.** Covers, titles and text lead. Chrome stays quiet everywhere. **How much atmosphere a page gets is a per-page decision** (`none` / `tint-only` / `scene`, §1a). The story page is `none`; Home is `scene`. A scene or prop never sits behind text that has to be read, and a `none` page never gets scenery by drift.
2. **One continuous background** per page: `--hw-pg-bg` with at most **one** soft glow (`--hw-pg-glow`) on `none` / `tint-only` pages; a `scene` page has the scene region plus the same continuous background below it. No seam between header and body (the Home mockup blends the room into the shelf wall with a fade, no hard edge).
3. **Hairline dividers**, generous whitespace, strong type (Cormorant Garamond display, Lora body; Lora Italic fallback). Boxed cards only where a box has a job (Continue card, modals, inputs).
4. **Theming only through variables**: `--hw-pg-bg / --hw-pg-tint / --hw-pg-accent / --hw-pg-text` (+ derived), set per story (from the cover) and per pack. On the story page the **accent also changes per story** (clamped for contrast); in ember the cover tints the whole background, in cinder / midnight / parchment it tints the **glow only** (the pack keeps its base background). Contract: `STORY-PAGE-SPEC.md` §4.
5. **Four packs from day one** (ember, cinder, midnight, parchment). Time of day picks the default scheme (ember: Day = ivory, Dusk/Night = Dark; the other packs are always dark), overridden by the Auto/Day/Dusk/Night control and the light/dark switch. **Pages without a scene (`none` / `tint-only`) have two looks only, Day and Dark** (Dusk and Night collapse into Dark); `scene` pages keep three lightings (Day / Dusk / Night). On scene pages the scene colours come from the active pack's tokens in every pack (S1.9).
6. **CSS/SVG/geometric only.** No generated or raster illustration. Paper objects (notes, tickets, bookplates) are allowed but not required; none are used on the story page.
7. **Scenery is a per-page decision, not a global ban.** Pages marked `scene` in the tracker (Home confirmed by Tre; others proposed) may use an SVG room scene and props (lamp, Weekly Prompt hourglass, streak coals, mantel, door). Pages marked `none` or `tint-only` may not. Props are **kept** (Tre, Oct 11). The Weekly Prompt hourglass stays a small background prop: top-right, scaled down, out of flow, never occluding text.
8. Existing binding rules stay: no hex in `islands/`; one paint owner per page; legacy CSS scoped out with `:not(.hw-room)` / `:not(.hw-story-page--room)` **in the same PR**; occupancy rule (no fake content); ad rules; genre colours are never remapped; chapter light reader is separate from site packs.
9. Data contracts, AJAX actions, nonces, shortcodes, route names and meta keys do not change (additive keys only: `hw_cover_palette`, `hw_room_time`, `hw_room_beta`).

### 1a. Atmosphere level per page (decided by Tre or proposed here)

| Level | Allowed | Not allowed |
|---|---|---|
| **none** | flat `--hw-pg-bg`; the single soft cover glow where the page has a cover hero (this is how the story page is built) | any scenery, props, illustration, parallax, grain over text |
| **tint-only** | `--hw-pg-bg` + one soft tint glow (cover / pack accent); small non-scenic marks (a ≤ 64px vessel, a hairline shelf rule) | scenes, furniture, lighting rigs, animated props |
| **scene** | an SVG room scene in a defined region (hero zone, header band or shelf wall) with reserved rects for text; time-of-day lighting; props | scenery behind running text; scene motion that ignores `prefers-reduced-motion`; more than one scene region per page |

**Decided by Tre (Oct 11):** story page = `none` ("story page does not need it"); Home = `scene` ("the homepage retains the scenery"); props are kept. **All proposed levels below were approved by Tre (Oct 11) — ✔ resolved.** The reader is `none` for the body and `tint-only` for the chapter title opener.

**Approved levels and rationale — ✔ resolved by Tre, Oct 11** (change the tracker column and this table together if a level ever changes):

| Page(s) | Proposed | Why |
|---|---|---|
| R2 Reader | `none` for the body; `tint-only` for the chapter title opener | Long-form reading; nothing may compete with the text. Reader keeps its own light / sepia / dark theme |
| R4 Login / Register | `scene` (compact threshold: door + warm light, one screen tall) | First impression; short page, no running text, the old door idea is kept as a prop |
| R5 404 / empty states | `tint-only` | Needs personality but must stay tiny and fast; a ≤ 64px vessel mark is enough |
| R6 Explore | `scene` limited to a **window header + side bookcases** (r6c, approved); no lamp over the grid | Tre approved r6c; the grid itself stays plain so the covers are the colour |
| R8 Collection archive | `tint-only` | Dense grids and lists; the covers are the colour. R10 Rankings is retired; 301 to Collections |
| R7 Collections hub | `scene` — reading-chair hero (wingback + linen-shade floor lamp) on one plaster wall, asymmetric side vignettes (r6b, approved) | Tre approved r6b; the shelves stay covers-first on wood ledges, the lamps light the wall |
| R9 Library | `scene` limited to a **shelf wall** (wood rail + alcove as on Home, no furniture) | It is literally the reader's shelves; reuses the Home shelf components |
| R11 Weekly Prompt | `scene` limited to a **desk band** in the header (window, hourglass at top-right, scaled down, out of flow) | The prompt is timed; the hourglass prop is kept, and the prompt text sits in a clear zone |
| R12 Communities | `tint-only` | Lists and conversations |
| R13 Feed, R14 Messages, R15 Notifications, R17 Jobs, R19 Wallet | `none` | Utility surfaces |
| R16 Profile | `tint-only` (+ streak coals as a small mark in the progress strip) | Identity page; cosmetics (frames, atmosphere) are scoped to the profile shell and must not fight a scene |
| R18 Shop, R20 Premium | `tint-only` | Cosmetic previews carry the colour |
| R21–R29 Studio, R28 Manage, R29 Focus write | `none` (a small lamp mark in the shell is allowed) | Work surfaces |
| R30 Settings, R31 Guidebook, R32 Suggestions, R34 Legal | `none` | Forms and reading pages |
| R33 Launch / marketing | `tint-only` | Marketing may add one hero accent later; start restrained |

**Lighting rule (Tre, Oct 11):** `scene` pages (Home, Login, Library shelf wall, Weekly Prompt desk band) keep **three lightings: Day / Dusk / Night**. `none` and `tint-only` pages have only **two looks: Day and Dark** — Dusk and Night are the same Dark scheme there, with no separate dusk-vs-night tokens.

`scene` pages share one scene kit (S1.9) so props and lighting stay consistent. Every scene page also needs a quiet fallback for `prefers-reduced-motion`, `prefers-reduced-transparency`, and low-power / save-data (static scene, no animated flame).

## 2. Phase 0 — Gate (nothing visual ships until every box is ticked)

Exit criterion: **flag OFF ⇒ zero visual diff on every live page** (Playwright baseline compare), and the matrix harness runs green on a blank test page.

- [ ] **G0.1 Precedence-rule amendment.** Edit `.cursor/rules/Hearthwrite-Design-Precedence.mdc` and `Hearthwrite-Room-Design`: record the Oct 11 principle (content is the hero, one continuous tinted background, **atmosphere is decided per page**: story page `none`, Home `scene`, others per the tracker; props are kept), time-of-day default + user override, four packs from the start, paper objects allowed (not chrome), Cormorant Garamond + Lora Italic fallback. The always-on precedence rule and the Room rule must not disagree. (Needs Tre's approval of the wording.)
- [ ] **G0.2 Docs in the repo.** After Tre's review, copy `STORY-PAGE-SPEC.md`, `ROLLOUT-CHECKLIST.md`, `assets/story-v3A/` and `assets/home/` into `docs/design/room/` and link them from `docs/design/room/README.md` and `docs/frontend-catalog.md`. Old heavy-scene guidance is superseded for pages whose Atmosphere is `none` / `tint-only`; it stays valid (as updated here) for `scene` pages (see the revision note at the top of `HEARTHWRITE-DESIGN-ARCHITECTURE.md`).
- [ ] **G0.3 Fonts.** Self-host Cormorant Garamond (500, 600, Italic 400; Latin + Latin-Ext subset) in `CSS/HearthWriteFonts.css` + `frontend/src/tokens/typography.css`; verify Lora Italic fallback renders if the file is missing; `font-display: swap`; preload only the display weight; no Google Fonts `@import`. Lining numerals for stats (Lora).
- [ ] **G0.4 Tokens.** `frontend/src/tokens/room.css` + PHP mirror `CSS/HearthWriteRoomTokens.css`: `--hw-pg-*` contract and derived alphas (faint floor .55), glow recipe, hairline tokens, type scale, motion tokens, per-pack adapters for **all four packs × light/dark**; **scheme tokens exist for Day and Dark only** (no separate Dusk/Night surface tokens); `--hw-room-*` **scene palette tokens exist per pack × {day, dusk, night}** and are used by `scene` pages only (S1.9) (`frontend/src/theme/packs.css` ⇄ `CSS/HearthWriteThemePacks.css`). Add the token group to `docs/frontend-catalog.md` and `docs/css-system.md`. Hex only in these files. Run `npm run minify:theme`.
- [ ] **G0.5 Flag + boot.** `HW_ROOM_UI` (global), `?hw_room=1|0` (admins; any logged-in user under `WP_DEBUG`), per-surface filter `hw_room_surface_enabled`, user meta `hw_room_beta`; stamp `data-hw-room`, `data-hw-time` (`day|dusk|night`, read by scene pages) and `data-hw-scheme` (`light|dark`, read by every other page; `dusk` and `night` both resolve to `dark`) before first paint; Settings > Appearance **Lamp** (Auto/Day/Dusk/Night, meta/cookie `hw_room_time`; helper text: "Dusk and Night change the room scenes; other pages use one dark look") and the nav light/dark switch generalised; `hw_tz` cookie for server boot; reduced-motion/transparency/contrast handling.
- [ ] **G0.6 Cover palette.** `hw_cover_palette` compute (OKLCH clustering, clamps, contrast guards, pack fallback), hooks on publish/cover change, WP-CLI backfill, unit tests with teal, crimson, violet, greyscale, very bright, very dark, and no-cover fixtures. (`STORY-PAGE-SPEC.md` §4.3.)
- [ ] **G0.7 Test harness.** Playwright spec in `infra/browser/` [VERIFY] that loads each page with `?hw_room=1&hw_theme={pack}&hw_room_time={time}&hw_fx=off` at the breakpoints in §7, takes screenshots, runs axe, runs a contrast probe (text over glow, not only flat bg), checks horizontal overflow at 360/390, and compares to committed baselines (0.2% diff). Fixture stories: teal-like, warm-red, violet, greyscale cover, no cover, 3-line title, 500 chapters, empty story. Fixture users: guest, reader with progress, reader without, author, admin.
- [ ] **G0.8 Guard rails.** CI check (stylelint/grep) failing on hex outside token/pack files in `islands/` and new CSS blocks, and on new room selectors without a `:not()` guard on the conflicting legacy rule (PR checklist if automation is not feasible).
- [x] **G0.9 Open questions answered and recorded** — Resolved by Tre, Oct 11 (home scene, story accent, hero on all tabs, pack-bg tinting, day-variant mockup, props). The four follow-up questions were answered the same day (see §10, items 7–10); only sign-offs remain (§10 items 11–12 resolved the last two questions).
- [ ] **G0.10 Baselines for flag-off.** Commit flag-off screenshots of all pages (the "zero diff" reference) and run `php infra/bin/hw-infra.php drift --ci`.

## 3. Phase 1A — Shared shell and kit (before any page)

Everything below is flagged, and ships behind `hw-room`. Pages must not start until S1.1–S1.5 are on `develop` (pages with Atmosphere = `scene` also need S1.9).

### S1.1 Global nav (+ phone top bar / tab bar, Lamp switch, wallet chip)
- **Files:** `PHP/HearthWriteGlobalNav.php`, `CSS/HearthWriteGlobalNav.css`, JS; `--hw-phone-top-h`, `--hw-phone-tab-h`
- **Depends on:** G0.4, G0.5
- **What changes:** Quiet, flat bar on `--hw-pg-bg` with a hairline bottom on `none` / `tint-only` pages; on `scene` pages (Home) the bar may be frosted over the scene (see `assets/home/home-day.jpg`). Wordmark in Cormorant. Auto/Day/Dusk/Night control in the account menu and the existing light/dark switch. Offsets for sticky page chrome exposed as `--hw-nav-h`.
- **Mockup:** PATTERN-DERIVED (from the locked story page A).
- **Extra DoD:** Nav never overlaps headings on scroll (document z-index + sticky offsets); admin-bar offset; wallet chip (Embers + Wisps) unchanged; phone top bar height token unchanged.
- [ ] Implemented · [ ] Storybook (where React) · [ ] Matrix Tier 1 shots attached · [ ] DoD (§5) · [ ] `docs/css-system.md` / `frontend-catalog.md` updated

### S1.2 Footer (hairline default; mantel variant on `scene` pages)
- **Files:** Kadence `get_footer()` + theme footer CSS [VERIFY file]
- **Depends on:** G0.4
- **What changes:** Hairline top, centred wordmark line + link row (as in the story mockup). Takes `--hw-pg-bg`. The mantel footer is **kept as an optional variant for `scene` pages** only (it is a prop); every other page uses the hairline footer.
- **Mockup:** PATTERN-DERIVED (from the locked story page A).
- **Extra DoD:** Footer shares the page background (no seam); links reachable at 390 with the pinned story bar; legal links present.
- [ ] Implemented · [ ] Storybook (where React) · [ ] Matrix Tier 1 shots attached · [ ] DoD (§5) · [ ] `docs/css-system.md` / `frontend-catalog.md` updated

### S1.3 Controls kit v2 (buttons, chips, segmented, tabs, badges, inputs)
- **Files:** `CSS/HearthWriteControls.css` (`.hw-btn .hw-chip .hw-seg .hw-tabs .hw-badge .hw-input`); React primitives `Button, Chip, Segmented, IconButton`
- **Depends on:** G0.4
- **What changes:** Primary = accent pill, outline = 1px ring, text button; tabs = minimal underline (as story tab nav); one focus ring; 44px touch targets on phone. Kit is changed once, pages must not fork it.
- **Mockup:** PATTERN-DERIVED (from the locked story page A).
- **Extra DoD:** Storybook story per variant × pack × scheme; focus ring ≥ 3:1 on all packs; no per-page overrides of kit rules.
- [ ] Implemented · [ ] Storybook (where React) · [ ] Matrix Tier 1 shots attached · [ ] DoD (§5) · [ ] `docs/css-system.md` / `frontend-catalog.md` updated

### S1.4 Cards and cover frame (StoryCard, PromoCard, cover object, progress bar, avatar, tag chip)
- **Files:** React `StoryCard`, `PromoCard`, `StoryCover`, `BookSpine`; PHP card renderers
- **Depends on:** G0.4, G0.6
- **What changes:** Cover stays the hero: 2:3, hairline ring, soft shadow, optional tint ring from the cover palette. Metadata quiet. Hover blurb preserved. Procedural cover only as a fallback for stories without a cover.
- **Mockup:** PATTERN-DERIVED (from the locked story page A).
- **Extra DoD:** Occupancy rule: no fake books/dummy catalog titles; sponsored cards labelled; `alt` = "Cover of {title}".
- [ ] Implemented · [ ] Storybook (where React) · [ ] Matrix Tier 1 shots attached · [ ] DoD (§5) · [ ] `docs/css-system.md` / `frontend-catalog.md` updated

### S1.5 Page palette provider (`--hw-pg-*`) + glow + hairline/section-header/type utilities
- **Files:** `frontend/src/tokens/room.css`, `CSS/HearthWriteRoomTokens.css`; contract in `STORY-PAGE-SPEC.md` §4
- **Depends on:** G0.4
- **What changes:** Every page root sets `--hw-pg-*` from its pack (story overrides from the cover). One glow utility (`.hw-pg-glow`), one section-header pattern, hairline utilities, type scale (display / title / body / meta / label).
- **Mockup:** PATTERN-DERIVED (from the locked story page A).
- **Extra DoD:** Pages consume only `--hw-pg-*`/`--hw-*`; zero hex in components; on `none` / `tint-only` pages the glow is the only atmosphere layer (`scene` pages add the S1.9 scene region).
- [ ] Implemented · [ ] Storybook (where React) · [ ] Matrix Tier 1 shots attached · [ ] DoD (§5) · [ ] `docs/css-system.md` / `frontend-catalog.md` updated

### S1.6 Overlays (modal, bottom sheet, dropdown, toast, lightbox)
- **Files:** `hw-body-dropdown`, `hwToast`, modal portals, React `Toast`
- **Depends on:** S1.3
- **What changes:** Quiet surfaces on `--hw-pg-bg` + hairline; bottom sheet for phone detail views (Flyleaf/Preview) without paper textures.
- **Mockup:** PATTERN-DERIVED (from the locked story page A).
- **Extra DoD:** Focus trap + restore; `hw-modal-open` body lock; escape closes; z-index map documented. Must support the LOCKED Home **story preview modal** (≥ 721 px dialog, ≤ 720 px bottom sheet with grabber + swipe-down close) from one component.
- [ ] Implemented · [ ] Storybook (where React) · [ ] Matrix Tier 1 shots attached · [ ] DoD (§5) · [ ] `docs/css-system.md` / `frontend-catalog.md` updated

### S1.7 Forms and validation (inputs, selects, textareas, errors)
- **Files:** `.hw-input`, auth/settings forms
- **Depends on:** S1.3
- **What changes:** Underline/ring inputs on tint, inline error text with icon, helper text; consistent across auth, settings, studio.
- **Mockup:** PATTERN-DERIVED (from the locked story page A).
- **Extra DoD:** Errors not colour-only; autofill styling doesn't break contrast; labels always visible.
- [ ] Implemented · [ ] Storybook (where React) · [ ] Matrix Tier 1 shots attached · [ ] DoD (§5) · [ ] `docs/css-system.md` / `frontend-catalog.md` updated

### S1.8 Empty / loading / error states (`EmptyState` / `Vessel`)
- **Files:** React `Vessel`, PHP fallbacks
- **Depends on:** S1.3
- **What changes:** One line of text + one action; geometric vessel allowed as a small mark (≤ 64px), no scene. No fake content.
- **Mockup:** PATTERN-DERIVED (from the locked story page A).
- **Extra DoD:** Every list/panel in every page has an empty and an error state.
- [ ] Implemented · [ ] Storybook (where React) · [ ] Matrix Tier 1 shots attached · [ ] DoD (§5) · [ ] `docs/css-system.md` / `frontend-catalog.md` updated

### S1.9 Scene kit (scene region + props), used only by pages whose Atmosphere is `scene`
- **Files:** `frontend/src/visual/room/*` (RoomScene, parts: window, lamp, hourglass, coals, mantel, door, desk, shelves), `CSS/HearthWriteRoomTokens.css` scene palettes (`--hw-room-*`); source recipes in `assets/snippets/` and the round-2 generators (`geo.py`, `rooms.py`)
- **Depends on:** G0.4, G0.5, S1.5
- **What changes:** Port the room layers as typed SVG parts with CSS-variable colours; scene palettes for Day / Dusk / Night (the Day palette is the one in `assets/home/home-day.jpg`: ivory wall, sunlit window, quiet frosted chrome); **the scene is recoloured by pack (Tre, Oct 11): cinder, midnight and parchment recolour the Home scene — wall, wood, stone, floor, desk, lamp/fire light, window sky and glow all come from CSS variables derived from the active pack's tokens, not only the chrome around the scene.** Implementation rule: `--hw-room-*` = f(pack seed tokens, time); no hex inside the scene components; one small scene seed per pack (wall, wood, stone, light colour, sky hue shift) plus the time lighting parameters. Midnight = cool silver light and blue-grey walls; parchment = pale brass and warm paper walls; cinder = clay on deep brown; ember = the current look; reserved rects so no text overlaps the hourglass or the lamp's hot zone; static-first with the flame as the only default animation. **Props are kept** (Tre, Oct 11): hourglass (small, top-right on Weekly Prompt, out of flow), lamp, streak coals, mantel, door.
- **Mockup:** DRAFT — `assets/home/home-day.jpg` (Day, ember). **Needed: a pack-variant proof mockup** (Home hero, same composition, in cinder / midnight / parchment at least at Dusk; plus ember Dusk and Night). `assets/round2-home-room-geo.jpg` (Dusk, older: shows the sideways shelf card that was rejected, use for the room only).
- **Extra DoD:** **Pack-variant proof required:** the Home scene in all four packs × Day/Dusk/Night (12 renders) with text-over-scene contrast ≥ 4.5:1 measured in each, and a proof mockup (below) before the kit is built. Scene never behind running text; Playwright geometry test for reserved rects; static fallback under reduced motion / save-data; scene region is one inline SVG (≤ 400 nodes) per page.
- **Budgets (D6, accepted by Tre 2026-10-12):** `budgets.json` is authoritative for scenes (scene-home ≤ 45 KB gzip, ≤ 3,500 elements). That supersedes architecture §5.6's ≤ 18 KB gzip / ≤ 450 node figures, and the "≤ 400 nodes" figure in the Extra DoD above where they disagree. Fonts: three Cormorant Garamond faces (500, 600, Italic 400), loaded only when the Room flag is on — Latin preloaded, Latin-Ext via `unicode-range`.
- [ ] Implemented · [ ] Storybook · [ ] Matrix Tier 1 shots attached · [ ] DoD (§5) · [ ] `docs/css-system.md` / `frontend-catalog.md` updated

## 3A. Asset-set gate (Phase 1A, runs in parallel with the shared kit; **no page PR may consume art that has not passed this gate**)

Full system, commands, budgets and build order: **[`ASSET-PIPELINE.md`](ASSET-PIPELINE.md)** (generators + runner in `design/assets/pipeline/`; run `./run.sh qa`).

**Gate (per asset set, tick in the PR that builds/changes the set):**
- [ ] Brief filled (`design/assets/pipeline/templates/ASSET-SET-BRIEF.md`, copied to `design/assets/sets/<set-id>/brief.md`): atmosphere level served, pages that consume it, tier (T0–T3), CSS vars it reads.
- [ ] Mockup of the set approved by Tre (Home v2 = Set 3's mockup; recorded in the tracker).
- [ ] Built from the generator (never hand-edited): `./run.sh kit` output copied to `theme/assets/room/dist/`, `manifest.json` version recorded in the PR.
- [ ] `./run.sh qa` green: size / filter refs / element budgets, **zero literal hex** outside the allow-list, svgo render diff < 0.3 %, raster budget, no animation in static art, perf (DOM ≤ 5 000, filtered elements ≤ 200, LCP ≤ 2.5 s), contrast probe ≥ 4.5:1 for all packs and times of the page's tier.
- [ ] Recolours correctly in cinder / midnight / parchment and Day / Dusk / Night (scene pages) or Day / Dark (others) — screenshots attached.
- [ ] **Any Blender (T3) prop is called out in the PR and approved by Tre**, has an SVG fallback, and fits 1 prop, ≤ 40 KB per page (≤ 40 KB webp, ≤ 640 px wide).
- [ ] Reduced-motion, reduced-transparency and save-data fallbacks defined; decorative SVG `aria-hidden`.
- [ ] `assets/README.md` caption rows added; `ASSET-PIPELINE.md` §5 table updated if a filter was added.

**Build order (checklist; details in `ASSET-PIPELINE.md` §8):**
- [ ] **Set 1** shared kit — tokens, filter/light library, paper objects, icons, QA gate in CI
- [ ] **Set 2** covers + spines — tiers, `--cv-*` palette vars, production path = **PHP port (decided Oct 11)**
- [ ] **Set 3** Home scene kit (Blender props decided Oct 11: hourglass = pure SVG, book stack approved with SVG fallback; needs Tre's final visual sign-off on Home v2)
- [ ] **Set 4** per-page atmosphere assets: 4a none (no assets) → 4b tint-only marks → 4c scene pages (Login → Library wall → Weekly Prompt band)

**Per-page asset steps** (mockup → spec → assets → implementation prompt → verify): see `ASSET-PIPELINE.md` §7; the prompt template is `design/assets/pipeline/templates/PAGE-IMPLEMENTATION-PROMPT.md`.

## 4. Phases 1B–4 — Pages

Order inside a phase is the recommended build order. **Phase 1B** starts after 1A; the story page can start as soon as S1.1–S1.5 and G0.6 are done because its mockup and spec are locked. Studio `hw_dashboard` keys other than `stories`, `manage`, `art`, `almanac` are inferred from CSS file names **[VERIFY]**.

### Phase 1B Flagship pages

#### R1 Story page + 6 tabs (Chapters, Overview, Stats, Reviews, Art, Community)
- **Phase / order / effort:** 1B / 1 / L
- **Route / files:** `singular story` · `PHP/HearthWriteStoryHeroRender.php`, `StoryHeroShortcode.php`, `CSS/HearthWriteStoryPageCSS.css`, `JS/HearthWriteStoryFrontendJS.js`, `PHP/HearthWriteStoryArt.php`
- **Depends on:** S1.1–S1.8, G0.6
- **Mockup status:** LOCKED — direction A, 6 tabs + phone (dark). Day (ivory) **draft exists** (`story-v3A-day-chapters.jpg`, `story-v3A-day-phone.jpg`), awaiting Tre sign-off; other tabs in Day are pattern-derived
- **Atmosphere:** none ✔ (Tre) — the page needs no scenery; one soft cover-tint glow behind the cover is part of the spec, not scenery.
- **What changes:** Everything: follow `STORY-PAGE-SPEC.md` (full spec + acceptance checklist). Per Tre (Oct 11): accent colour changes per story (clamped), the full hero shows above all six tabs, ember = story-tinted background, other packs = tinted glow only. Includes the story-adjacent overlays: rating/review modal, cover zoom, art lightbox + submit modal, Boost, Trust.
- **Test matrix:** Tier 1 (see §7)
- **Page-specific DoD:** STORY-PAGE-SPEC §10 is the page DoD. `[hearthwrite_story_hero]` contract and AJAX/nonce unchanged.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r1-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R2 Chapter reader (+ distraction-free mode, + mobile)
- **Phase / order / effort:** 1B / 2 / L
- **Route / files:** `singular chapter` · `PHP/HearthWriteChapterReaderRender.php`, `CSS/HearthWriteChapterReader.css`, `JS/HearthWriteChapterReader.js`, `PHP/HearthWriteChapterDiscussion.php`, `HearthWriteReaderPrefs.php`
- **Depends on:** S1.1, S1.3, S1.5, S1.6
- **Mockup status:** NEEDS MOCKUP — the round-2 reader mockups show a scene behind the reader; the reader is a reading page (`none` / `tint-only`), so redo it quiet
- **Atmosphere:** none for the body, tint-only for the title opener ✔ — reading page.
- **What changes:** Quiet title opener (chapter number + title in Cormorant on the page tint, no scene), reader chrome stays minimal (mobile: X appears on scroll-up, DF toolbar from #121 kept), discussion panel restyled with the shared list pattern. Reader keeps its own light/dark/sepia theme (separate from site packs). Per-story Mood stays out of scope.
- **Test matrix:** Tier 1 (see §7)
- **Page-specific DoD:** Reading prefs persist; 90% scroll completion tracking and chapter AJAX unchanged; **no ads in the reader**; DF mode and mobile scroll-up chrome verified; long chapters (≥ 20k words) scroll smoothly.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r2-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R3 Home
- **Phase / order / effort:** 1B / 3 / XL
- **Route / files:** `/` · React island `home` (`HomeApp.tsx`: EveningDesk, PopularRail, HiddenGems, GenreHeatmap, PopularTags, StorySpineShelf, LatestUpdates, CommunityCta), `CSS/HearthWriteHomepageReactShell.css`, `PHP/templates/home-react-shell.php`
- **Depends on:** S1.1–S1.8; shelf/cover components
- **Mockup status:** DRAFT (day only) — `assets/home/home-day.jpg` (1440, full page). **Needs a dusk and a night version, a pack-variant proof (cinder / midnight / parchment) and Tre sign-off.** The round-2 Home mockups remain valid for the room itself, but their sideways-expanding shelf card is rejected, and "Pull & bookplate" is **superseded** by the LOCKED shelf interaction below
- **Shelf interaction (LOCKED, Tre Oct 11; full spec: `SHELF-DETAIL-OPTIONS.md` § MODAL-SPEC):** hover/focus = book lifts 12 px, the rest of the row dims to ~50 %, brass picture-light on the book, **no text, no plaque**; click/Enter opens a **story preview modal** (≥ 721 px) with the cover on a lit ledge, details typeset on the right, actions **Read / Continue · Add to shelf · Follow/Following · Share**, "View story page →", close ✕. **Phone (≤ 720): bottom sheet replaces navigate-to-story.** **No "First lines" strip. Follow, not Like.** Dialog semantics, focus trap, Esc, return focus, scroll lock, reduced motion. Reuse the existing Hidden Gems modal logic and the site's existing follow control **[VERIFY]**. Mockups: `assets/home/modal-dusk.jpg`, `modal-day.jpg`, `modal-phone-dusk.jpg`, `shelf-hover-dusk.jpg`. The hanging bookplate in the Home v2 renders is superseded (shows in the current renders only as a placeholder).
- **Atmosphere:** scene ✔ (Tre: "the homepage retains the scenery") — the room scene stays above the fold; shelves below sit on the same continuous wall with a fade between them (no seam). Props kept: lamp, hourglass on the sill, streak coals, mantel.
- **What changes:** Keep section order and data (`hw_home_snapshot_v1`, `GET hw/v1/home/spine`). **Keep the room scene** (decided by Tre, Oct 11): window, shelves, desk, lamp, hourglass, streak coals, mantel and the pinned Weekly Prompt note all stay, lit by time of day, **and recoloured by pack** (cinder, midnight and parchment recolour the scene itself via CSS variables, not only the chrome; see S1.9). Keep it elegant: content (the Continue book, covers, titles) is still the hero, the scene sits behind and around it, no text over busy scene art, and the room hands over to the shelves with a fade (no seam). Shelves below use hover-light + preview modal (SHELF-DETAIL-OPTIONS); section headers are plain type.
- **Test matrix:** Tier 1 (see §7)
- **Page-specific DoD:** `#hw-home-root` hydrates; ad rules (no external ads in hero); phone 390 no horizontal overflow; wide stage (~2360px) checked at 1920 and 2560; snapshot data contract unchanged; Hidden Gems / popular tags fit-cap behaviour preserved.
- [ ] Shelf interaction built to the LOCKED spec (hover-light, preview modal, phone bottom sheet, Follow action; no First lines) · [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r3-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R4 Login / Register / Lost password / onboarding
- **Phase / order / effort:** 1B / 4 / M
- **Route / files:** `/login/`, `/register/`, `/login/?action=lostpassword`, `/login/?registered=1` · `PHP/HearthWriteAuth.php`, `CSS/HearthWriteAuth.css`; `HearthWriteCreatorOnboarding.php`, `HearthWriteProfileGenreOnboarding.php`
- **Depends on:** S1.3, S1.7
- **Mockup status:** NEEDS MOCKUP — the old door-scene login mockup (`assets/pages-login.jpg`) is a valid starting point if Tre confirms `scene`; keep it compact
- **Atmosphere:** scene ✔ — compact threshold/door, one screen tall, no running text over the art.
- **What changes:** Single-column form on the page background (door/threshold scene band above it if `scene` is confirmed), wordmark above, forms kit, clear error states; onboarding steps (creator, genre picks) as simple stepped pages with a progress line.
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** Autofill + password manager friendly; rate-limit and verification messages styled; redirect flows (`?registered=1`) intact; no layout shift when errors appear.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r4-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R5 404, empty, and offline / "could not load" states
- **Phase / order / effort:** 1B / 5 / S
- **Route / files:** Kadence 404 template; per-island empty states
- **Depends on:** S1.8
- **Mockup status:** PATTERN-DERIVED — built from S1.8, reviewed in the PR
- **Atmosphere:** tint-only ✔ — plus a ≤ 64px vessel mark.
- **What changes:** One shared 404 (heading, one line, search + Home link), shared empty/error component reused by islands.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Every island's error branch renders the shared component.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r5-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

### Phase 2 Discovery & library

#### R6 Explore
- **Phase / order / effort:** 2 / 1 / L
- **Route / files:** `/explore/` · island `explore` (`ExploreApp.tsx`, `ExploreToolbar`, `ExploreResults`), `CSS/HearthWriteExploreReactShell.css`, PHP fallback `HearthWriteExploreRender.php` (`?hw_ui=php`)
- **Depends on:** S1.4, S1.3
- **Mockup status:** LOCKED — r6c (`room-mockups/out/explore-r6c-*`), Tre: "lets implement this design" + Maturity filter
- **Atmosphere:** scene ✔ (changed from tint-only) — moonlit window header between full-height side bookcases (`dist/partials/explore-stacks.svg`); covers carry colour in the grid.
- **What changes:** Toolbar (search, lanes, filters, sort) as quiet controls; `DiscoveryGrid` of `StoryCard`; PromoCards stay labelled; filters keyboard-focusable. Phone P-DISCOVER vertical stream with ⋮ list-add and preview modal preserved.
- **Test matrix:** Tier 1 (see §7)
- **Page-specific DoD:** `insertPromoSlots` placement unchanged; 8-up grid at wide widths keeps working; ad rules (external ads only in Explore/Collections PromoCards).
- [x] Mockup approved (r6c) · [ ] PR opened (built straight on `develop`, no branch) · [ ] Page DoD §5 ticked · [x] Matrix screenshots attached (`room-mockups/out/explore-build-*`) · [ ] Tre phone smoke on `develop` · [x] Tracker updated
- **Built (room flag on):** `frontend/src/sections/explore/room/` (ExploreRoom, ExploreRoomFilters, explore-room.css). Grid 6/5/4/3/2 columns at ≥1200/1024/768/560/phone; rank ribbons; paper hover card with Read + Follow; filters modal (desktop) / bottom sheet (phone). New server-side filters: Maturity (`content_rating`, ANDed with the reader's content settings, explicit stays hidden for guests), Language (`language`), Updated within (`updated_within`). Chapters range not added. In-grid PromoCards kept; no 160×600 side ads. Bookcases hidden below 1024.

#### R7 Collections hub
- **Phase / order / effort:** 2 / 2 / L
- **Route / files:** `/collections/` · island `collections` (default **H3 9c** `CollectionsH3`; legacy Room hub `CollectionsRoom` when flag allows), `CSS/HearthWriteCollectionsReactShell.css`
- **Depends on:** S1.4
- **Mockup status:** LOCKED - r6b "Reading Chair" (`room-mockups/out/collections-r6b-*`), Tre approved 23 Oct 2026
- **Atmosphere:** tint-only ✔ — curated shelves are covers and type.
- **What changes:** Keep sections; the old heavy shelf/hall scenery is not carried over (`tint-only`); quiet rank list, Want-to-Read carousel as covers on the page tint. Phone directory + vertical cards + detail modal preserved.
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** Period switch (Daily/…) and WTR above-the-fold behaviour from #113 preserved; guest bookmark behaviour preserved.
- [x] Mockup approved (r6b) · [ ] PR opened (built straight on `develop`, no branch) · [ ] Page DoD 5 ticked · [x] Matrix screenshots attached (`room-mockups/out/collections-build-*`) · [ ] Tre phone smoke on `develop` · [x] Tracker updated
- **Built (room flag on):** `frontend/src/sections/collections/room/` (CollectionsRoom.tsx, collections-room.css); art from `design/assets/pipeline/py/collections_room.py` + `collections_props.py` (9 partials: hero, side-l, side-r, their `-lt` light layers, floor, wall, phone). Sections: greeting in the hero; Want to Read (7 covers + "more saved" tile, real shelf, empty state for guests); the board (Best Story on a lamplit lectern with stats + Read / Follow / Save, Popular 10 in two columns, Daily/Weekly/All Time); curated shelves of 8 on wood ledges with rank ribbons and View all; Genre spotlight. Promos only on the first shelf via `insertPromoSlots`; no 160x600 side ads. Side vignettes hidden below 1024; phone uses the r6b phone band with sideways-scrolling shelves (replaces `CollectionsPhone` under the flag). Bookmark controls only for logged-in readers.

#### R8 Collection archive
- **Phase / order / effort:** 2 / 3 / M
- **Route / files:** `/collections/{slug}/` · `CSS/HearthWriteCollectionArchive.css`, `JS/HearthWriteCollectionArchive.js` (PHP)
- **Depends on:** R7
- **Mockup status:** PATTERN-DERIVED — from R7 list + card pattern
- **Atmosphere:** tint-only ✔ — same as R7.
- **What changes:** Same header, list and card pattern as the hub.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Pagination/filters intact.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r8-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R9 Library
- **Phase / order / effort:** 2 / 4 / M
- **Route / files:** `/library/` · island `library` (`LibraryApp.tsx`: continue, shelves, history, lists), `CSS/HearthWriteLibraryReactShell.css`
- **Depends on:** S1.4
- **Mockup status:** NEEDS MOCKUP
- **Atmosphere:** scene ✔ limited to a shelf wall (wood rail + alcove, as on Home) — reader's own shelves.
- **What changes:** Continue first, shelves as `DiscoveryGrid`, history and lists as quiet rows/rails. If `scene` (shelf wall) is confirmed, reuse the Home shelf components (wood rail, alcove, hover-light + preview modal); otherwise the shelf line is a hairline. No furniture either way.
- **Test matrix:** Tier 1 (see §7)
- **Page-specific DoD:** Status shelves (want to read, reading, …) intact; empty library states.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r9-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R10 Rankings / leaderboards
- **Phase / order / effort:** 2 / 5 / M
- **Route / files:** `PHP/HearthWriteRankings.php`, `HearthWriteRankingBenchmarks.php` [VERIFY route/template]
- **Depends on:** R7
- **Mockup status:** N/A — the page is retired
- **Atmosphere:** n/a
- **What changes:** Retired; 301 to Collections. Verify the redirect only. Do not restyle a Rankings page.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Rank medal normalisation scripts untouched; tie handling.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r10-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R11 Weekly Prompt (hub / write / leaderboard / archive)
- **Phase / order / effort:** 2 / 6 / L
- **Route / files:** `/writing-arena/` · `PHP/HearthWriteArenaRender.php`, `CSS/HearthWriteArena.css`
- **Depends on:** S1.3, S1.4
- **Mockup status:** NEEDS MOCKUP — the old weekly-prompt mockup (`assets/pages-weekly-prompt.jpg`) is a valid starting point for the desk band; the quiet type-led layout below it applies
- **Atmosphere:** scene ✔ limited to a header desk band; hourglass kept as a small prop at top-right, scaled down, out of flow, never occluding text.
- **What changes:** Prompt as a large typographic block, response list + leaderboard as rows. **The hourglass prop is kept** (Tre, Oct 11) as a small background prop: top-right, scaled down, out of flow, never occluding text; the countdown is also text.
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** Write form autosave/validation intact; countdown accessible (text, not only graphic).
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r11-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

### Phase 3 Social & economy

#### R12 Communities (discovery + room)
- **Phase / order / effort:** 3 / 1 / L
- **Route / files:** `/communities/` · island `communities` (`DiscoveryView`, `CommunityRoomView`), `CSS/HearthWriteCommunity.css`, `HearthWriteCommunityRender.php`
- **Depends on:** S1.4, S1.6
- **Mockup status:** NEEDS MOCKUP — one mockup for the social hub (communities + feed) is enough
- **Atmosphere:** tint-only ✔
- **What changes:** Search-first header, occupancy list, room view with banner + row + discussion/prompts/events + rules rail, restyled with the shared list pattern. Avatars stay palette-clamped.
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** Cosmetic frames / badges / username effects render unchanged in lists (visual regression).
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r12-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R13 Social feed + post focus
- **Phase / order / effort:** 3 / 2 / M
- **Route / files:** `/social/`, `?hw_post=` · islands `feed`, `social` (`PostFocusView`), `CSS/HearthWriteSocialReactShell.css`
- **Depends on:** R12
- **Mockup status:** PATTERN-DERIVED — from the R12 mockup
- **Atmosphere:** none ✔
- **What changes:** Same list pattern; composer as a quiet input.
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** Following / For you tabs; reply threads; reporting menus keyboard-accessible.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r13-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R14 Messages
- **Phase / order / effort:** 3 / 3 / M
- **Route / files:** `/messages/` · island `messages`, `CSS/HearthWriteMessages.css`
- **Depends on:** R12
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** none ✔
- **What changes:** Two-pane list/thread on the page tint; bubbles with hairline vs accent-tint fill, not heavy cards.
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** Empty inbox, unread state, send errors; phone single-pane navigation.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r14-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R15 Notifications
- **Phase / order / effort:** 3 / 4 / S
- **Route / files:** `/notifications/` · island `notifications`, `CSS/HearthWriteNotifications.css`
- **Depends on:** R12
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** none ✔
- **What changes:** Quiet list with unread dot + hairlines.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Unread count in nav matches list.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r15-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R16 Profile (public + own, banner, Customize Hearth, Progress)
- **Phase / order / effort:** 3 / 5 / L
- **Route / files:** `/profile/` · `PHP/HearthWriteProfileRender.php`, `CSS/HearthWriteProfile.css`, `HearthWriteProfileBanner.php`, `HearthWriteProfileHearth.php`, `HearthWriteProgression*.php` + `CSS/HearthWriteProgression.css`
- **Depends on:** S1.4, S1.5
- **Mockup status:** NEEDS MOCKUP — high identity page
- **Atmosphere:** tint-only ✔ — streak coals kept as a small mark in the progress strip; cosmetic atmosphere stays scoped to the profile shell.
- **What changes:** Header with avatar/frame, name, bio, stats strip; stories as covers; progress/streak as quiet numerals with the streak coals kept as a small mark. Cosmetic atmosphere stays scoped to `.hw-profile-shell` and must not set page-level vars.
- **Test matrix:** Tier 1 (see §7)
- **Page-specific DoD:** Cosmetic packs (frames, badges, username effects, atmosphere) regression-tested; profile shell theme meta independent of site pack; author archive/"View" links resolve to `/profile/` (PR #119).
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r16-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R17 Jobs Board
- **Phase / order / effort:** 3 / 6 / M
- **Route / files:** `/job-board/` · `PHP/HearthWriteQuestBoardRender.php`, `CSS/HearthWriteQuestBoard.css`
- **Depends on:** R6 list pattern
- **Mockup status:** PATTERN-DERIVED — a mockup only if the list pattern doesn't fit
- **Atmosphere:** none ✔
- **What changes:** Posting rows with price/escrow in quiet numerals; header from #113 reconciled; filters as chips.
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** Escrow/fee copy unchanged; Embers cash stakes clearly labelled.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r17-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R18 Shop / cosmetics
- **Phase / order / effort:** 3 / 7 / M
- **Route / files:** `/cosmetics/` · `PHP/HearthWriteCosmeticsRender.php`, `CSS/HearthWriteCosmetics*.css`, `HearthWriteCosmeticPacks.css`
- **Depends on:** S1.4
- **Mockup status:** NEEDS MOCKUP
- **Atmosphere:** tint-only ✔
- **What changes:** Item grid + preview panel; economy pricing from the cosmetics brief preserved; site UI packs stay in Settings.
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** Wisps balance read API; purchase confirm flow; previews not recoloured by the page palette.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r18-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R19 Wallet + Embers purchase
- **Phase / order / effort:** 3 / 8 / M
- **Route / files:** `/wallet/` · `CSS/HearthWriteWallet.css`, `HearthWriteEmbers.css`, `PHP/HearthWriteWallet.php`
- **Depends on:** S1.3, S1.6
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** none ✔
- **What changes:** Two-balance header (Embers / Wisps) in quiet numerals, ledger as table rows, transfer flow with the finality ToS modal.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Money flows unchanged; no colour-only distinction between Embers and Wisps.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r19-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R20 Premium
- **Phase / order / effort:** 3 / 9 / S
- **Route / files:** `/premium/` · `CSS/HearthWritePremium.css`, `PHP/HearthWritePremium.php`
- **Depends on:** S1.3
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** tint-only ✔
- **What changes:** Plan comparison as two columns with hairlines; perks never imply ranking boosts.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Copy unchanged; checkout shell unchanged.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r20-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

### Phase 4 Writer tools, account & support

#### R21 Studio shell + Overview
- **Phase / order / effort:** 4 / 1 / XL
- **Route / files:** `/studio/` · `PHP/HearthWriteAuthorDashboard.php`, `CSS/HearthWriteAuthorDashboard.css`, `AuthorDashboardOverview*.php`
- **Depends on:** S1.x
- **Mockup status:** NEEDS MOCKUP — one mockup for shell + overview
- **Atmosphere:** none ✔ — a small lamp mark in the shell is allowed.
- **What changes:** Sidebar + content on the page tint, KPI strip (Readers, Follows, Fan Score, Earnings) in quiet numerals, attention list. Motion minimal.
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** `--hw-ad-*` tokens wired to `--hw-*`; demo seed unaffected; sidebar scroll behaviour on Manage.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r21-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R22 Studio: Stories (creator library)
- **Phase / order / effort:** 4 / 2 / M
- **Route / files:** `hw_dashboard=stories` · `CSS/HearthWriteAuthorDashboardLibrary.css`, `AuthorDashboardStories*.php`
- **Depends on:** R21
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** none ✔
- **What changes:** Covers grid with a quiet health indicator (text + small mark), Manage · View actions.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Health state not colour-only; cover upload path unchanged.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r22-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R23 Studio: Analytics, Audience, Almanac
- **Phase / order / effort:** 4 / 3 / L
- **Route / files:** `hw_dashboard=analytics|audience|almanac` · `CSS/HearthWriteAuthorDashboardAnalytics.css`, `…Audience.css`, `HearthWriteStudioAlmanac.css`
- **Depends on:** R21
- **Mockup status:** PATTERN-DERIVED — charts follow the Story Stats tab pattern
- **Atmosphere:** none ✔
- **What changes:** Same numeral strip + area chart pattern as the story Stats tab; tabs minimal underline.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Charts have text summaries; metric definitions (Fan Score etc.) unchanged.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r23-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R24 Studio: Chapters
- **Phase / order / effort:** 4 / 4 / M
- **Route / files:** `hw_dashboard=chapters` · `CSS/HearthWriteAuthorDashboardChapters.css`
- **Depends on:** R21
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** none ✔
- **What changes:** Structure rail (volumes/arcs) + chapter rows; drag targets keep visible affordances.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Drag-and-drop keyboard alternative; volume/arc assignment intact.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r24-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R25 Studio: Community + Art queue
- **Phase / order / effort:** 4 / 5 / M
- **Route / files:** `hw_dashboard=community|art` · `…Community.css`, `…Art.css`
- **Depends on:** R21
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** none ✔
- **What changes:** Lists with approve/decline actions; same art tile pattern as the story Art tab.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Moderation actions unchanged; NSFW blur preserved.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r25-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R26 Studio: Monetization
- **Phase / order / effort:** 4 / 6 / M
- **Route / files:** `hw_dashboard=monetization` · `CSS/HearthWriteAuthorDashboardMonetization.css`
- **Depends on:** R21
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** none ✔
- **What changes:** KPI strip, earnings chart, payouts table, campaigns.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Stripe Connect payout UI unchanged; amounts always text.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r26-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R27 Studio: Create Story + import
- **Phase / order / effort:** 4 / 7 / M
- **Route / files:** `hw_dashboard=create-story` · `CSS/HearthWriteAuthorDashboardCreateStory.css`, import UI
- **Depends on:** R21, S1.7
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** none ✔
- **What changes:** Stepped form (chooser → details → import review) with the progress line.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Rights attestation + ownership verify gates intact; import review chrome.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r27-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R28 Story Manager (Manage story)
- **Phase / order / effort:** 4 / 8 / XL
- **Route / files:** `?hw_dashboard=manage&story_id=` · island `story-manager` (`StoryManagerApp`, shell `embedded`), `CSS/HearthWriteStoryFocus.css` [VERIFY]
- **Depends on:** R21
- **Mockup status:** NEEDS MOCKUP — one mockup for Manage + Focus
- **Atmosphere:** none ✔
- **What changes:** Re-skin with tokens only; tabs/sections as minimal underline; panels with hairlines; phone sheets (Binder/Sections/Codex).
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** Chapter editor unaffected (manuscript paper surface ~65–75ch stays); autosave state visible; `HW_STORY_MANAGER_FOCUS` flag.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r28-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R29 Focus write
- **Phase / order / effort:** 4 / 9 / L
- **Route / files:** `/studio/write/?story_id=` · same island, shell `focus`
- **Depends on:** R28
- **Mockup status:** PATTERN-DERIVED — covered by the R28 mockup
- **Atmosphere:** none ✔
- **What changes:** Binder + manuscript + Records drawer using the shared tokens; chrome hidden by default.
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** Exit→manage; save state; keyboard shortcuts; nothing reads the page glow behind the manuscript.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r29-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R30 Settings / Account (incl. Appearance)
- **Phase / order / effort:** 4 / 10 / M
- **Route / files:** `/settings/` (`#appearance`) · `PHP/HearthWriteSettings.php`, `CSS/HearthWriteSettings.css`, `HearthWriteUiTheme.php`
- **Depends on:** S1.3, G0.5
- **Mockup status:** NEEDS MOCKUP — the Appearance panel (Lamp Auto/Day/Dusk/Night + 4 packs) is the only new UI
- **Atmosphere:** none ✔
- **What changes:** Hub with section nav + forms; Appearance panel with pack picker (all four packs) and the Lamp control.
- **Test matrix:** Tier 2 (see §7)
- **Page-specific DoD:** Pack picker previews use real pack tokens; guest cookie behaviour (`hw_ui_theme_guest`: ember/cinder) documented.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r30-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R31 Guidebook + Help
- **Phase / order / effort:** 4 / 11 / M
- **Route / files:** `/guidebook/`, `/help/` · `PHP/HearthWriteGuidebook*.php`, `CSS/HearthWriteGuidebook.css`, `templates/guidebook-shell.php`
- **Depends on:** S1.x
- **Mockup status:** PATTERN-DERIVED — reading-page pattern (like Overview prose)
- **Atmosphere:** none ✔
- **What changes:** Long-form reading layout (700px measure, Cormorant headings, Lora body), side contents list.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Almanac CPT content renders unchanged; anchor links.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r31-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R32 Suggestions
- **Phase / order / effort:** 4 / 12 / S
- **Route / files:** `/suggestions/` · `CSS/HearthWriteSuggestions.css`
- **Depends on:** S1.3
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** none ✔
- **What changes:** Form + list rows.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Vote/triage states.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r32-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R33 Launch / marketing pages
- **Phase / order / effort:** 4 / 13 / S
- **Route / files:** `PHP/HearthWriteLaunchPages.php` (`originality` + 301s for retired migrate/rankings slugs → Guidebook) [VERIFY routes], `HearthWriteFeaturePromo.css`
- **Depends on:** R31
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** tint-only ✔
- **What changes:** Reading-page pattern with one CTA.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Copy unchanged; SEO titles intact (`HearthWriteSeoTitles.php`).
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r33-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R34 Legal (Privacy, Terms)
- **Phase / order / effort:** 4 / 14 / S
- **Route / files:** `/privacy/`, `/terms/` · `CSS/HearthWriteLegal.css`, `docs/legal/*`
- **Depends on:** R31
- **Mockup status:** PATTERN-DERIVED
- **Atmosphere:** none ✔
- **What changes:** Reading-page pattern.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Text unchanged byte-for-byte; contrast AAA for body.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r34-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R35 Transactional emails
- **Phase / order / effort:** 4 / 15 / S
- **Route / files:** `wp_mail` calls. No mail call sets an HTML content type.
- **Depends on:** —
- **Mockup status:** N/A
- **Atmosphere:** n/a
- **What changes:** No-op; all mail is plain text.
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Email-client safe (no CSS variables; inline hex is allowed here only).
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r35-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

#### R36 Admin-facing (wp-admin, Arena admin, Moderation admin, login logo)
- **Phase / order / effort:** 4 / 16 / S
- **Route / files:** `PHP/HearthWriteArenaAdmin.php`, `HearthWriteModerationAdmin.php`, wp-admin
- **Depends on:** —
- **Mockup status:** OUT OF SCOPE
- **Atmosphere:** n/a
- **What changes:** No redesign. Only verify nothing breaks (user profile screens, plugin updater permissions are separate work).
- **Test matrix:** Tier 3 (see §7)
- **Page-specific DoD:** Admin-only pages still function with flag on.
- [ ] Mockup approved (or pattern reviewed) · [ ] PR opened (`room/r36-…`) · [ ] Page DoD §5 ticked · [ ] Matrix screenshots attached · [ ] Tre phone smoke on `develop` · [ ] Tracker updated

### Phase 5 — Flip default and clean up (only after every page above is `Smoked`)

- [ ] **C1** Default `HW_ROOM_UI` to ON; keep `?hw_room=0` for one release as the rollback.
- [ ] **C2** Delete legacy CSS blocks and the `:not(.hw-room)` / `:not(.hw-story-page--room)` guards in one cleanup PR per surface; delete dead dye-void/scene code. Do **not** delete PHP HTML fallbacks (`?hw_ui=php`) until the migration owner says the soak is over (release-quality checklist).
- [ ] **C3** Merge the normative parts into `docs/css-system.md`, `docs/frontend-catalog.md`, `docs/visual-object-system.md`, `docs/story-page-system.md`; update `.cursor/rules`; keep the design docs as history or delete.
- [ ] **C4** Retire unused room/scene tokens and assets (`--hw-room-*` scene palettes, snippets nobody references).

## 5. Definition of Done (copy into every PR description)

A page/PR is done only when all of these are true:

- [ ] **Tokens only.** No hex, no one-off font sizes, no one-off spacing outside token files; colours via `--hw-pg-*` / `--hw-*`. Genre colours untouched.
- [ ] **No legacy hex / no legacy paint.** Legacy rules that conflict are scoped with `:not(.hw-room)` (or the page-specific class) in this same PR; the page has one paint owner; `?hw_room=0` still renders the old page correctly.
- [ ] **Atmosphere check.** The page matches its tracker level (§1a): `none` = no scenery or props; `tint-only` = one background + one glow; `scene` = one scene region with reserved text zones and a static fallback. In every case: hairline dividers, content is the hero, no seam between sections. Compare with the story page (`none`) or the Home day mockup (`scene`) if unsure.
- [ ] **Mobile ≤ 720 verified** on a real phone (Tre smoke) and at 360/390 emulation: no horizontal overflow, 44px targets, sheets/modals usable, sticky elements don't collide with the phone top/tab bars.
- [ ] **Light / dark / pack verified.** Tier from §7: pages without a scene = ember Day + Dark, cinder, midnight, parchment; scene pages = ember Day/Dusk/Night + the dark packs (recoloured scene); screenshots attached; no flash of wrong scheme on first paint.
- [ ] **A11y contrast.** Body ≥ 7:1 target (≥ 4.5:1 minimum), secondary text ≥ 4.5:1 (faint alpha ≥ .55), non-text/focus ≥ 3:1, probed over the glow; axe 0 serious/critical; keyboard walk-through; visible focus; reduced-motion run; 200% zoom.
- [ ] **Perf budget.** Lighthouse mobile ≥ 80 and not worse than the legacy page by > 5 points; added CSS ≤ +20 KB gzip per page **[ASSUMPTION]**; no CLS regression (> 0.05); no new render-blocking font/CSS; filters/blur limited to sticky chrome.
- [ ] **Data contracts unchanged.** AJAX actions, nonces, REST routes, meta keys, shortcodes, JSON-LD.
- [ ] **States covered.** Empty, loading, error, guest, logged-in, author where relevant; no fake content.
- [ ] **Docs updated.** `docs/css-system.md` (tokens/rules), `docs/frontend-catalog.md` (components/sections), plus the page's own doc (`docs/story-page-system.md`, `docs/homepage-architecture.md`, `docs/weekly-prompt.md`, …) and this tracker.
- [ ] **Screenshots in the PR.** Mockup vs. built, the matrix tier from §7, phone shots, and a before/after.
- [ ] **Build hygiene.** `cd frontend && npm run lint && npm run build`; `npm run minify:theme` after theme CSS/JS edits (`.min.*` committed); `php infra/bin/hw-infra.php drift --ci`; Storybook entry for new React components.
- [ ] **Cosmetics regression** (any page that renders usernames/avatars/frames): frames, badges and username effects render unchanged.

## 6. PR-slicing guide

- **Base:** `develop` (trunk). Branch naming follows [IMPLEMENTATION-PLAN](IMPLEMENTATION-PLAN.md) §2.3: `room/<slice-id>-<slug>`, one PR into `develop`. The `room/r1-story` examples in the §4 checkboxes are the old names. Shared work goes in its own slice PRs first. Tweaks after review go on the same PR/branch, no extra branches per tweak.
- **Size:** ≤ ~600 changed lines excluding generated `.min.*` and baselines. If a page is bigger, split by layer, never by half-page: (1) tokens/markup, (2) styles, (3) states/phone, (4) matrix fixes. The story page is split by tab pairs (see `STORY-PAGE-SPEC.md` §11).
- **Flag:** every PR ships behind `hw-room` (per-surface filter `hw_room_surface_enabled`). Flag OFF must be a zero diff.
- **Order of merge:** G0.x → S1.1–S1.5 → S1.6–S1.8 → R1 (story) → R2 (reader) → R3 (home, after its mockup) → R4/R5 → Phase 2 → Phase 3 → Phase 4 → Phase 5.
- **Who:** planning, mockups and per-PR review (against this file and screenshots) by Grok Bot; bulk implementation by Code N Dev / a cloud agent with a mid-tier coding model, one PR per page with the page's section from §4, the spec, and §5 attached.
- **Verification before asking Tre:** run the matrix harness on XAMPP and attach screenshots. Earlier phone catches use LAN smoke (plan §7.3 option C). A live phone check is after a promote, at `https://hearthwrite.com/<page>?hw_room=1` as an admin, with the flag still off.
- **Release:** O1, accepted by Tre 2026-10-12. Dark launch (plan §7.3 option A): merge to `develop` with the flag off, verify on XAMPP, then promote `develop` → `main` with `HW_ROOM_UI` undefined. LAN smoke (option C) catches issues earlier. Only Tre flips the flag. Never ship a page to `main` with unticked DoD boxes.
- **Commit hygiene:** squash-merge into `develop`, tracker updated in the same PR, no unrelated drive-by edits, no pushes of generated assets without the `.min.*` rebuild.

PR description template:

```
## Page: R? <name>   Phase: ?   Mockup: <file or pattern>
### What changed (1–5 bullets)
### Flag / rollback: hw-room, ?hw_room=0 verified
### DoD (§5): paste the list, tick each
### Matrix Tier ? screenshots: <attach>
### Docs updated: css-system.md / frontend-catalog.md / <page doc> / tracker
### Open questions for Tre:
```

## 7. Global QA matrix

**Palettes — two looks for pages without a scene, three lightings for scene pages (Tre, Oct 11).** Packs: ember, cinder, midnight, parchment. cinder/midnight/parchment are always dark; only ember changes light/dark with time.

- **Pages without a scene (Atmosphere `none` / `tint-only`)** have **two looks: Day and Dark** (Dusk and Night are the same Dark scheme there). Distinct looks to review: **E-Day, E-Dark, Cinder, Midnight, Parchment = 5** (was 6). Automated runs: **5** (was 12): ember × {Day, Dark} + the three dark packs once.
- **Scene pages (Atmosphere `scene`: Home, Login, Library shelf wall, Weekly Prompt desk band)** keep **Day / Dusk / Night lighting**, and the scene is recoloured by pack. **Home:** full matrix, 4 packs × 3 times = **12 automated runs**, 6 reviewed by a human (ember × 3, plus cinder, midnight and parchment at Dusk). **Other scene pages:** ember × {Day, Dusk, Night} + each dark pack at Dusk = **6 runs**.
- Dusk and Night render identically on non-scene pages by design; the harness does not run both there. [Decided by Tre, Oct 11.]

**Breakpoints:** 360 and 390 (phone ≤ 720), 768 (tablet), 1024, 1440 (desktop), 1920 (wide), 2560 (Home / hubs with the wide stage).

**URL params:** `?hw_room=1&hw_theme={ember|cinder|midnight|parchment}&hw_room_time={day|dusk|night}&hw_fx=off` (admins, or any logged-in user under `WP_DEBUG`). On non-scene pages run only `day` and `dusk` (`night` resolves to the same Dark scheme). Rollback check: `?hw_room=0`.

| Tier | Pages | Combos | Breakpoints | Cadence |
|---|---|---|---|---|
| **1** (full) | **Scene:** Home (R3: 12 automated, 6 reviewed), Library (R9: 6). **No scene:** Explore (R6), Story chapters + one other tab (R1), Reader (R2), Profile (R16): **5 each** (E-Day, E-Dark, Cinder, Midnight, Parchment) | see left | 390, 768, 1440 (+1920/2560 for Home, Explore) | every PR touching the page + weekly |
| **2** | **Scene:** Weekly Prompt, Auth (6 runs each: ember Day/Dusk/Night + 3 dark packs at Dusk). **No scene:** Collections, Communities/feed/messages, Jobs, Shop, Settings, Studio shell, Story Manager | scene: 6 · no scene: E-Day, E-Dark, Cinder, Midnight, Parchment (5) | 390, 1440 | every PR touching the page |
| **3** | everything else (archive, rankings, notifications, wallet, premium, studio panels, guidebook, legal, 404) | E-Day, E-Dark, one dark pack (rotate) = 3 | 390, 1440 | PR + before Phase 5 |

**Checks per screenshot:** contrast probe (text over glow and flat bg), axe, horizontal-overflow check at 360/390, console errors, font loaded (Cormorant present, not fallback), no layout shift on theme switch, focus ring visible on first tabbable control.

**Story palettes (story page, cards, covers):** teal-like, warm red, violet, **greyscale**, **very bright**, **no cover**.

**User states:** guest, reader (no progress), reader (progress), author, admin; premium on/off for ad-free surfaces.

**Behaviour checks:** reduced motion on; 200% zoom; keyboard only; slow 3G emulation for first paint (no wrong-scheme flash); `?hw_ui=php` fallback pages still load; chapter reader light/sepia/dark (own theme) unaffected by site pack.

**Existing commands to run (from `docs/release-quality-checklist.md`):** `php infra/bin/hw-infra.php drift --ci`, `cd infra/browser && npm run test:smoke && npm run test:phase2`, Storybook a11y (`npm run test:storybook:a11y`). Cinder is already in the release checklist (`docs/release-quality-checklist.md` lists ember, cinder, midnight and parchment).

## 8. Suggested calendar (effort only, one engineer + review)

| Phase | Rough effort | Notes |
|---|---|---|
| 0 | ~1.5–2 weeks | tokens, fonts, palette compute, harness are the long poles |
| 1A | ~1–1.5 weeks | nav, footer, controls kit, cards |
| 1B | ~5–6 weeks | story (L), reader (L), home (XL, gated by mockup), auth (M), 404 (S) |
| 2 | ~4 weeks | Explore, Collections, Library, Prompt |
| 3 | ~5 weeks | most pages are pattern-derived once Explore/communities patterns land |
| 4 | ~5–6 weeks | studio is wide but mostly token re-skin |
| 5 | ~1 week | cleanup + docs |

(Totals are the sum of the effort legend in the architecture doc: S ≤ 1 d · M 2–4 d · L 1–2 w · XL 2+ w. Treat as order-of-magnitude.)

## 9. Per-PR review prompt (for the strong-model review pass)

> Review this PR against `STORY-PAGE-SPEC.md` (if story) and `ROLLOUT-CHECKLIST.md` §1 and §5. Fail it if: scenery, props, illustration or parallax appear that the page's Atmosphere level (§1a) does not allow; there is more than one background layer or glow (outside a `scene` region); boxed cards appear where hairlines belong; hex appears outside token/pack files; a conflicting legacy rule lacks `:not()`; flag-off differs from baseline; contrast probes or the phone ≤ 720 check are missing; data contracts changed; docs or tracker not updated. Report as a checklist with file:line evidence.

## 10. Open questions for Tre

### Resolved by Tre, Oct 11

1. **Home scene — KEEP.** "The homepage retains the scenery." Scenery is a **per-page** decision: the story page needs none, other pages need it more or less (§1a). A draft Day mockup of Home exists (`assets/home/home-day.jpg`).
2. **Story accent — changes per story.** Primary button, tab underline, current-row bar and other accents derive from the cover palette via `--hw-pg-accent`, clamped for contrast, falling back to the pack accent (`STORY-PAGE-SPEC.md` §4.3a).
3. **Hero on every tab — full hero above all six tabs.** No per-tab compacting. (The compact sticky bar after the hero scrolls away was decided later the same day: item 10.)
4. **Pack vs story background.** Ember keeps the full story-tinted background exactly as in mockup A. Cinder, midnight and parchment keep their own base background; the cover tints **the glow only**.
5. **Day (ivory) mockups — wanted.** Drafts made: story page Chapters (1440) and phone, and Home (1440, full page). See the tracker mockup queue.
6. **Props — kept** (Weekly Prompt hourglass, coals, mantel, door). The earlier "drop the props" assumption is withdrawn. The hourglass stays a small background prop (top-right, scaled down, out of flow, never occluding text).

7. **Atmosphere table — approved** for all pages (§1a). Resolved by Tre, Oct 11.
8. **Dusk vs Night — collapsed for pages without a scene** (Day + Dark only); scene pages keep Day / Dusk / Night. Resolved by Tre, Oct 11. QA matrix reduced accordingly (§7).
9. **Scene colours per pack — cinder, midnight and parchment RECOLOUR the Home scene** (scene palette driven by pack tokens, not only the chrome). Requires the scene seed tokens in G0.4/S1.9 and a **pack-variant proof mockup** (queue #14, now needed before the scene kit). Resolved by Tre, Oct 11.
10. **Story compact sticky bar — decided: yes.** Cover thumbnail + title + Continue once the hero scrolls away (`STORY-PAGE-SPEC.md` §3.2a). Resolved by Tre, Oct 11.
11. **Per-story accent applies in cinder, midnight and parchment too**, clamped against each pack's own background (`STORY-PAGE-SPEC.md` §4.3a/§4.4). Resolved by Tre, Oct 11.
12. **Lamp control keeps four options** (Auto / Day / Dusk / Night) with the helper text "Dusk and Night change the room scenes; other pages use one dark look". Resolved by Tre, Oct 11.

### Still open: sign-offs only (no open design questions)

1. Tre's sign-off on the Home Day draft (`assets/home/home-day.jpg`) and the story-page Day drafts (`story-v3A-day-chapters.jpg`, `story-v3A-day-phone.jpg`). Also: Tre sign-off on Home v2 (`assets/home/home-v2-*.jpg`) and (the Blender props are decided: hourglass dropped/pure SVG, book stack approved; see `ASSET-PIPELINE.md` §9).
2. Tre's sign-off on the new mockups still to be made: Home dusk/night, the Home pack-variant proof (cinder / midnight / parchment), and the story compact sticky bar + phone bottom bar with thumbnail.


### Resolved by Tre, Oct 11 (asset pipeline items)
- **Blender props:** hourglass raster **dropped** (pure SVG on the sill: flat base plate overlapping the sill, contact line, soft shadow, reflection); **book stack approved** (keep an SVG fallback). Raster budget is now 1 prop / 40 KB per page.
- **Cover generator:** **port to PHP** (exact output, server-cached).
- **`color-mix()` floor:** **Safari 16.2+ / Firefox 113+**, no precomputed fallback; document graceful degradation.
- **Home shelf rows 2–3:** render **lazily** (`content-visibility`) with the cheaper cover tier.
