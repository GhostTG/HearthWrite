# HearthWrite Design Architecture — "The Room"

> Version 1.0 · written 2026-10-10 · audience: an AI coding agent (Cursor, strong model) plus Code N Dev reviewing PRs.
> Owner decisions come from Tre. Anything marked **[ASSUMPTION]** was inferred and needs confirmation; **[VERIFY]** means "read the file/behaviour in the repo before relying on it". The repo was inspected remotely (`GhostTG/HearthWrite`, branch `develop`) by reading the file tree and the docs/tokens named in §8; implementation files were **not** opened line-by-line.

## Design principle revision (Oct 11, updated with Tre's answers) — READ FIRST

Tre reviewed the story-page redesign and **rejected heavy scenery on the story page** (full-page landscape, moon, road, pines) as "too much, takes away from the story", and **rejected the centered cover-forward layout**. He locked direction **A "Quiet Editorial"** (see `STORY-PAGE-SPEC.md`). He then clarified (Oct 11, evening) that this is **not a site-wide ban on scenery**: *"The homepage retains the scenery… Some pages need scenery more than others — the story page does not need it."* Props (Weekly Prompt hourglass, coals, mantel, door) are **kept**.

The principle going forward:

- **Chrome is quiet everywhere; the content (cover, title, text) is the hero on every page.**
- **Atmosphere is decided per page** and recorded in the Atmosphere column of `ROLLOUT-CHECKLIST.md` (§0, §1a): `none` (story page, utility/reading pages), `tint-only` (one soft glow, no scene), or `scene` (an SVG room scene in a defined region: **Home is `scene`**, confirmed). Other pages carry a proposed level for Tre to confirm.
- **One continuous background colour with no seam between sections** on every page, including `scene` pages (the Home day mockup fades the room into the shelf wall).
- **Hairline dividers, generous whitespace, strong typography** (Cormorant Garamond display, Lora body; Lora Italic fallback).
- **Theming through CSS variables** per story (from the cover) and per pack: the `--hw-pg-bg / --hw-pg-tint / --hw-pg-accent / --hw-pg-text` contract in `STORY-PAGE-SPEC.md` §4. On the story page the accent also changes per story (clamped for contrast); ember takes the full story-tinted background, the other packs take the glow only.
- Still locked: CSS/SVG/geometric only; four packs from the start; time-of-day default with a light/dark override; paper objects allowed (not as chrome); the Weekly Prompt hourglass is a small background prop (top-right, scaled down, out of flow, never occluding text).

**What this changes in this document** (the old "everything becomes a scene" and the first Oct 11 "no scenery anywhere" readings are both replaced by the per-page rule):

| Section | Status |
|---|---|
| §1 "grand room" vision and non-goals wording | Applies to pages whose Atmosphere is `scene` (Home confirmed; Login, Library shelf wall, Weekly Prompt desk band proposed). Not a site-wide look. |
| §5 SVG room system (layer stack, compositions, animation, flame) | **Valid for `scene` pages** (Home first). Do not build scenes for `none` / `tint-only` pages. Mockups: `assets/home/home-day.jpg` (Day, current), `assets/round2-home-room-geo.jpg` (Dusk, older). |
| §3 Light system (lamp, shafts, haze, fire, vignette, time-of-day scene palettes) | **Kept for `scene` pages** (Day / Dusk / Night lighting; the Day palette is in `home-day.jpg`). Elsewhere reduced to scheme selection (ember Day = light; Dusk/Night = dark; other packs dark) + one soft glow. |
| §4 components: RoomScene, Mantel footer, Hourglass, Lamp, Door, Streak Coals, Title-page opener scene parts | **Kept** for `scene` pages (props are kept). Not used on `none` / `tint-only` pages. Book object + procedural cover **fallback**, shelf reveal (A "Pull & bookplate"; shelves only), Plaque/Paper where content needs them, Buttons/Inputs, EmptyState/Vessel apply everywhere. |
| §6 per-page "room metaphor" and layout concepts (e.g. Curator's Hall, Notice Board) | Superseded by the per-page entries in `ROLLOUT-CHECKLIST.md`; read a page's metaphor as live guidance only if its Atmosphere is `scene`. Story page: `STORY-PAGE-SPEC.md` ("The Book Opens" is retired). |
| §6.1 Story page spec | **Replaced** by `STORY-PAGE-SPEC.md`. |
| §7 Motion (shared-element transitions, micro-interactions catalogue) | Keep minimal. Scene motion (flame flicker, light drift) is allowed only inside a `scene` region, static under reduced motion; no parallax anywhere unless a page entry says so. Cover→story→reader transition stays an optional late-phase item. |
| §8.3 phased build order | Replaced by the phases in `ROLLOUT-CHECKLIST.md` (0 gate, 1A shell incl. S1.9 scene kit, 1B flagship pages, 2–4, 5 cleanup). Flag, PR slicing and verification rules in §8.4–§8.7 still apply. |
| §9 prompts | Add: "follow STORY-PAGE-SPEC.md and ROLLOUT-CHECKLIST.md; respect the page's Atmosphere level (§1a); do not add scenery to `none` / `tint-only` pages". |

Unchanged and still binding: §0.1 existing rules, §0.2a resolved decisions, §2 token and font plumbing (add the `--hw-pg-*` contract), §3.3 time-of-day *logic*, §3.4 packs/cosmetics interaction, §8.4 flag + scoping strategy, §8.6 verification, §8.7 accessibility. Mock-ups in `assets/` named `round2-*`, `pages-*`, `shelf-card-*` document the older heavy direction: use them for room/prop details (Home, Login, Weekly Prompt, Library shelves) and for the cover and shelf-card objects; do **not** copy their page layouts onto `none` pages, and do not use the sideways-expanding card in `round2-home-shelves-geo` (rejected). **Day (ivory) mockups now exist:** `assets/home/home-day.jpg` and `assets/story-v3A/story-v3A-day-*.jpg` (drafts).

**Resolved by Tre, Oct 11 (later the same day):** all Atmosphere levels approved · pages without a scene have **Day + Dark only** (no separate Dusk/Night); scene pages keep Day/Dusk/Night · cinder, midnight and parchment **recolour the Home scene** from pack tokens (pack-variant proof mockup needed) · story page gets the compact sticky bar · Home keeps its scene · story accent per story · full hero above every story tab · cinder/midnight/parchment tint the glow only (ember keeps the full tinted background) · Day mockups wanted · props kept. See `ROLLOUT-CHECKLIST.md` §10.

---

## How to use this document

1. Read §0 (precedence + conflicts) first. It lists where this design collides with existing repo rules and what must be decided before coding.
2. Build in the order of §8.3 (phases). Each phase has a ready prompt in §9.
3. Every PR must satisfy the checklist in §8.6.
4. Mock-ups referenced by relative path live in `assets/` next to this file. Reference source (Python generators that produced the mock-ups) lives in `assets/snippets/reference/`. **Do not port the Python 1:1; port the geometry and recipes** (§4–§5).

Contents: 0 Precedence & open decisions · 1 Vision, principles, non-goals · 2 Design tokens · 3 Light system · 4 Component library · 5 SVG room system · 6 Page specs · 7 Motion & transitions · 8 Implementation plan (repo mapping, phases, PR slicing, verification, risks) · 9 Prompts · Appendix A snippet index.

---

## 0. Precedence and open decisions (read first)

The repo already has strong rules. This design must work **inside** them, or change them explicitly with Tre's approval.

### 0.1 Existing rules that stay binding
| Rule (source) | What it means for this work |
|---|---|
| No AI-generated illustrations; geometric CSS/SVG by default (`.cursor/rules/Hearthwrite-Design-Precedence.mdc`, `Hearthwrite-Recraft-Visuals.mdc`) | Matches Tre's brief. Everything here is CSS/SVG/type. No raster art, no Recraft assets. |
| React: tokens → primitives → components → sections; **no hex or one-off font-size in `islands/`**; hex only in token/theme files (`docs/frontend-catalog.md`) | All colors below live in `frontend/src/tokens/room.css` and the theme packs. Components use `var(--hw-*)`. |
| One paint owner per page; legacy PHP CSS must not fight new CSS; ship redesigns behind a feature class and scope legacy rules with `:not(.…)` (`Hearthwrite-CSS-Standards.mdc`) | Flag class `hw-room` (body) + `data-hw-room="1"` (html). See §8.4. |
| Occupancy rule: filled slots are objects, empty slots are geometric vessels; **never fill empty space with fake books or dummy catalog titles** (`docs/visual-object-system.md`) | Procedural covers are a **fallback for real stories without a cover**, not decoration. Empty shelves show a Vessel. The mock-up shelves show invented titles only because they are concept art. |
| Theme packs remap `--hw-*` and `--hw-fe-*` under `html[data-hw-theme]`; genre colors are never remapped (`docs/css-system.md`) | The room layer is built on those tokens (§2.1, §3.4). |
| Self-hosted fonts (`HearthWriteFonts.css`): Playfair, Lora, DM Sans, Source Serif 4 | Mock-ups used Playfair + Cormorant Garamond + EB Garamond + Inter. See §2.3 for the mapping and the one optional new font. |
| Do **not** create a parallel `DESIGN_SYSTEM.md` | This file is a **handoff brief**. When Phase 0 ships, merge its normative parts into `docs/css-system.md`, `docs/visual-object-system.md` and `docs/frontend-catalog.md` (§8.5) and keep this file as history, or delete it. |
| After editing theme CSS/JS under `kadence-child`, run `npm run minify:theme` in `frontend/` | Mandatory step in §8.6. |
| Wisps-only economy (Tre's lock) | Shop, rewards and tickets show Wisps only. No other currency in any new UI. |
| `develop` is the trunk; small PRs; no extra branches per tweak; Code N Dev executes | §8.5. |

### 0.2a RESOLVED DECISIONS (Tre, 2026-10-10) — these override any "[DECISION NEEDED]" / "[ASSUMPTION]" below
1. **Default look:** time of day sets the scheme by default (Day = ivory, Dusk/Night = dark scheme). Users can override at any time with the existing light/dark buttons (Lamp control: Auto / Day / Dusk / Night). Update `Hearthwrite-Design-Precedence.mdc` accordingly in Phase 0 (Tre approved the rule change).
2. **Paper objects** (notes, bookplates, catalog cards, tickets) are allowed as flat scene objects; the "no parchment / wax seals" ban still applies to UI chrome.
3. **Font:** self-host Cormorant Garamond (2 weights, subset) for italic accents; fall back to Lora Italic if it cannot be installed.
4. **Theme packs:** ALL FOUR packs (ember, cinder, midnight, parchment) must be supported from the start. Phase 0 acceptance includes the pack x time x page matrix (4 x 3 x 6 key pages) with contrast probes; do not stage packs.
5. **Per-story Mood** remains an optional later phase.

### 0.2 Conflicts that need Tre's decision before Phase 1 **[DECISION NEEDED]**
1. **Default look.** `Hearthwrite-Design-Precedence.mdc` says the default for Home/Explore/Collections/nav is **warm ivory ("Ember")** and charcoal is only the **Cinder** pack. The approved round-2 mock-ups are dark (dusk/night) with a lit room. Proposed resolution (used throughout this doc): the Room keeps the pack system. Under pack **ember**, *time of day* chooses the scheme: Day = existing ivory, Dusk/Night = the existing `data-hw-scheme="dark"` palette (already defined in `frontend/src/theme/packs.css`). Other packs stay as they are. This needs the precedence rule edited to say "Ember default, evening scheme by time of day when the Room flag is on". **Do not change that rule until Tre approves.**
2. **"Not parchment / not wax seals" rule vs. paper notes and the bookplate.** The precedence file bans torn parchment, wax seals and watercolor as *chrome*. Paper notes, bookplates, catalog cards and tickets are **objects in the scene**, not UI chrome, and are drawn flat (no torn edges, no wax). Keep them geometric: straight edges, one folded corner, soft shadow. **[ASSUMPTION]** Tre accepts this reading; confirm.
3. **New font.** Cormorant Garamond (italic accents/subtitles) is new. Everything else maps to existing faces. Decide: self-host Cormorant (≈2 weights, subset) or fall back to Lora Italic.
4. **Per-story Mood (author-chosen ambience).** Needs a field in Story Manager Details and a meta key. It is Phase 4b and optional; the reader works without it.

---

## 1. Vision, principles, non-goals

**Vision.** HearthWrite is a place, not a feed. One lamp lights every page. Books are physical objects on shelves; prompts are notes on a desk; jobs are tickets on a board. The reader is the quietest, deepest room in the house. The look is **geometric and handmade by code**: flat shapes, gradients, light, grain and type.

**Principles**
1. **One lamp.** Every glow, shadow, vignette and highlight derives from the single `--hw-lamp` state (§3). No decorative glow without a light source.
2. **Objects over cards.** Books, notes, tickets, plaques, drawers. Maximum 7 object types site-wide (§4). A new card style needs a new object justification.
3. **Content-first depth.** Depth (layers, parallax, light) is applied to backgrounds and objects, never to reading text. Text sits on calm surfaces with ≥ 4.5:1 contrast (≥ 7:1 for reading prose).
4. **Static-first, motion-ready.** Every screen is complete as a still. Motion (flame, embers, lamp breathing, shared-element transitions) is an enhancement that can be removed without losing information (`prefers-reduced-motion`, `data-hw-fx="off"`).
5. **Occupancy honesty.** Real content → objects; no content → Vessel. Never fake books/members/tickets.
6. **Theme-pack compatible.** Surfaces use `--hw-*`/`--hw-fe-*`; the room layer only adds `--hw-room-*` and `--hw-lamp-*` tokens.
7. **Incremental and reversible.** Everything ships behind the room flag; legacy and room CSS never fight (`:not(.hw-room)`).
8. **Performance is a feature.** Budgets in §5.6 are acceptance criteria.

**Explicit NON-goals**
- ❌ No generated or commissioned illustrations, no raster art, no photo textures, no Recraft. (Textures are SVG `feTurbulence` or CSS gradients.)
- ❌ **Do not copy Quibble's story card** (a card that expands sideways in place into a detail panel). The shelf reveal is the **pull-and-bookplate** (§4.5): the book moves toward the viewer and a label hangs *below* the rail. Concept B (floating catalog card beside the book) is **not adopted** because it is structurally too close to Quibble's side panel.
- ❌ No torn parchment edges, wax seals, watercolor washes (existing rule).
- ❌ No new currency or HearthCoin UI. Wisps only.
- ❌ No autoplay audio. (Ambient sound, if ever added, is opt-in, Phase 5+, out of scope.)
- ❌ No full-site WebGL/canvas. SVG + CSS (+ tiny JS) only.
- ❌ No re-implementing PHP write paths in React; AJAX/REST contracts are public contracts.
- ❌ No `!important` in new rules except where overriding Kadence is unavoidable and documented.

---

## 2. Design tokens

### 2.1 Where tokens live **[VERIFY paths]**
| Layer | File | Notes |
|---|---|---|
| React tokens (new) | `frontend/src/tokens/room.css`, imported from `frontend/src/tokens/index.css` | New token group **Room** → add a row to `docs/frontend-catalog.md` "Token groups". Hex lives only here. |
| PHP mirror (new) | `wp-content/themes/kadence-child/CSS/HearthWriteRoomTokens.css` (+ `.min.css` via `npm run minify:theme`) | Enqueued after `kchw-hw-controls`; handle `kchw-hw-room-tokens`; only when `hw_room_ui_enabled()`. |
| Object tokens (extend) | `frontend/src/visual/tokens/object.css` | Already has `--hw-object-*`, `--hw-book-*`, `--hw-shelf-plank-*`. Reuse; add the 3D book depth `--hw-book-depth: 18px` and pull params. |
| Pack remaps | `frontend/src/theme/packs.css` ⇄ `CSS/HearthWriteThemePacks.css` | Add the three pack adapters at the end of `room.tokens.css` (lamp colour). Do not duplicate surfaces. |
| Fonts | `CSS/HearthWriteFonts.css`, `frontend/src/tokens/typography.css` | See §2.3. |

The **complete token sheet** is in `assets/snippets/room.tokens.css` (copy verbatim into `frontend/src/tokens/room.css`). Summary of what it defines:

- **Light parameters** (`--hw-lamp`, `--hw-fire`, `--hw-shaft`, `--hw-haze-o`, `--hw-vignette`, `--hw-grain-o`, `--hw-lamp-rgb`, cone/pool stops, key-light direction).
- **Scene palettes** per time of day (`day` | `dusk` | `night`): wall, pattern, wood, stone, floor, desk, silhouette ink, paper, shaft, haze, sky stops, hills, star/moon/sun visibility. Values are the exact values used in the round-2 mock-ups.
- **Chrome over scenes**: ink voids, cream text ladder, glass gradient + blur, accent colors.
- **Paper objects** and **brass** colors.
- **Type, space, radii, shadow/glow recipes, rail wood, motion durations** (below).
- **FX tiers**: `data-hw-fx="full|lite|off"`.

### 2.2 Time-of-day palette table (reference values)
| Token | Day | Dusk | Night |
|---|---|---|---|
| wall a / b | `#f0dfbc` / `#d6bc92` | `#2e2018` / `#150d0a` | `#192033` / `#0b0e18` |
| wood / wood-hi | `#8a5a38` / `#e8b87a` | `#4a2d1b` / `#b07a44` | `#2e1f1a` / `#7a5a50` |
| desk top | `#c58e58` | `#6a3f26` | `#3e2a20` |
| silhouette ink (`near`) | `#35241a` | `#060403` | `#020203` |
| sky 0→1 | `#8fbfd2 → #f9cb86` | `#150f38 → #e68a4c` | `#04050d → #2f4d80` |
| shaft | `#ffd98a` .95 | `#5fb4bc` .9 | `#7fc4d0` 1.1 |
| lamp / fire | 0 / 0.1 | 1 / 1 | 1.1 / 1.15 |
| vignette α | 0.12 | 0.35 | 0.45 |

### 2.3 Typography mapping (mock-up → production) **[ASSUMPTION]**
| Role | Mock-up face | Production token | Note |
|---|---|---|---|
| Display / titles | Playfair Display 600–700 | `--hw-font-display` (Playfair — already self-hosted) | identical |
| Italic subtitle, chapter label | Cormorant Garamond italic/500 | `--hw-room-font-accent` → Cormorant (new, optional) → fallback Lora italic | add 2 subsetted WOFF2 (italic 400/500) to `assets/fonts/` + `HearthWriteFonts.css` |
| Reading prose, synopsis | EB Garamond 400 | `--hw-font-body` (Lora) | keep Lora (existing reader contract); the mock-up serif is similar in tone. Do **not** swap the reader font. |
| UI labels, buttons | Inter 500–700 caps | `--hw-font-ui` (DM Sans) | caps tracking 0.07–0.2em |
| Typewriter (catalog card, concept B only) | Courier Prime | not adopted | concept B rejected |

Type steps are exposed through the existing `Text` component (`hero | title | body | meta | label`); extend `Text` with `variant="display" | "subtitle" | "kicker"` instead of adding font-size anywhere else.

### 2.4 Motion tokens
Durations/easings are defined in `room.tokens.css`. Rules: UI feedback ≤ 280ms; reveal choreography ≤ 460ms total; ambient loops ≥ 2.4s; nothing animates `filter: blur()` on large areas; only `transform` and `opacity` animate (plus `background-position` on a single grain layer if ever needed). All durations collapse to `0.01ms` under `prefers-reduced-motion: reduce` or `data-hw-fx="off"`.

### 2.5 Contrast reference (computed during this work)
| Pair | Ratio | Verdict |
|---|---|---|
| cream `#f3e8d2` on ink-1 `#1c1410` | 14.9 | AA/AAA |
| cream-dim (α .62) on ink-1 | 6.3 | AA |
| cream-faint (α .38) on ink-1 | 3.2 | **fails for text** — decorative only; use α ≥ .55 (5.3) for readable meta |
| amber `#f2b45a` on ink-1 | 9.9 | AA/AAA |
| paper ink `#2a1608` on paper `#f3e3bf` | 13.6 | AAA |
| paper kicker `#a24a2a` on `#fbf1da` | 5.3 | AA |
| paper secondary `#6a4a2e` on `#efdbb0` | 5.9 | AA |
| light CTA text `#fff3e0` on `#b0502a` | 4.8 | AA; on gradient top `#d9764a` it is **2.9 — fail**: use a flat `#b0502a`→`#a64f30` fill or dark ink `#2a1608` on amber (9.4) |
| existing Ember accent `#b85c3a` on ivory `#f7f3ed` | 4.1 | **fails AA for normal text** (existing site issue) — use `--hw-accent-strong` `#8f4027` for text-size accent copy in the Room |

---

## 3. Light system specification

### 3.1 Model
One light source — **the lamp** — exists on every page, drawn in the scene when a scene exists and implied by gradients otherwise. State is a handful of CSS custom properties set on `<html>`; components never compute light themselves.

```
html[data-hw-room="1"]            feature flag (server-stamped)
     [data-hw-time="day|dusk|night"]   resolved scene time (server-stamped, client-corrected)
     [data-hw-fx="full|lite|off"]      effects tier (client, persisted)
     [data-hw-theme="ember|cinder|midnight|parchment"]  existing
     [data-hw-scheme="light|dark"]     existing (used by ember pack)
```
Derived custom properties (set by CSS from the attributes above; JS only sets attributes):

| Property | Meaning | Consumers |
|---|---|---|
| `--hw-lamp` | 0..1.2 lamp intensity | `RoomScene` lamp layer opacity, `Book` rim light, nav flame icon, CTA glow alpha, `Lamp` pool alpha |
| `--hw-fire` | 0..1.2 | fireplace glow/flame scale, coals |
| `--hw-shaft` | window shaft intensity | scene shaft layer, story-page backdrop wash |
| `--hw-haze-o`, `--hw-vignette`, `--hw-grain-o` | atmosphere | scene haze, global `::after` vignette, grain overlay |
| `--hw-lamp-rgb` | lamp colour channels | every `rgba(var(--hw-lamp-rgb), a)` glow |

### 3.2 Recipes (how glow/shadow/vignette/grain derive from the lamp)
- **Glow around an object** = `drop-shadow(0 0 40px rgba(var(--hw-lamp-rgb), calc(.38 * var(--hw-lamp))))` — alpha is multiplied by `--hw-lamp`, so day mode (0) removes glows automatically. *Do not* use `calc()` inside the `rgba()` alpha for Safari < 16.4; instead provide `--hw-lamp-a-38: calc(.38 * var(--hw-lamp))` helper tokens **[VERIFY support]**.
- **Contact shadow** = `radial-gradient(closest-side, rgba(0,0,0,.75), transparent)` ellipse 12px tall under each book; independent of lamp.
- **Rail light** = 1px top highlight gradient `rgba(255,220,160,.2) → rgba(255,226,170,.95) 80% → #fff2d0` on the rail's `::before`, plus a warm pool ellipse (`.bgl`, screen blend) under each book: alpha `.4 * --hw-lamp` at dusk.
- **Lamp cone** (scene only) = polygon from lamp head fanning to the desk with linear gradient (`--hw-lamp-cone-top` → `--hw-lamp-cone-mid` → transparent), blurred 8px (SVG `feGaussianBlur`, static, never animated).
- **Vignette** = fixed `radial-gradient(120% 100% at 50% 45%, transparent 55%, rgba(0,0,0,var(--hw-vignette)))`, `pointer-events:none`, `z-index` above content but below modals/nav.
- **Grain** = one fixed full-viewport element using the `feTurbulence` data-URI in `assets/snippets/grain.css`, `opacity: var(--hw-grain-o)`, `mix-blend-mode: normal`. Static. Hidden when `fx=off`.
- **Cover-derived tint** (story page): the cover's dominant hue is mixed at 12–22% into wall tokens locally on the page (`--hw-room-wall-a: color-mix(in srgb, var(--cover-hue) 18%, var(--hw-room-wall-a))`), never into text colors.

### 3.3 Time-of-day logic
```
resolveTime(userPref, now, pack):
  if userPref in {day,dusk,night}: return userPref
  # auto
  h = local hour (0-23) from browser Intl timeZone
  if 6 <= h < 17: day
  if 17 <= h < 21 (or h==5): dusk      # dusk covers 5:00–5:59 as "dawn" using dusk palette
  else: night
```
- **Scene vs non-scene pages (Tre, Oct 11).** `data-hw-time` keeps three values (`day|dusk|night`) and is read **only by pages whose Atmosphere is `scene`** (Home, Login, Library shelf wall, Weekly Prompt desk band). Every other page reads `data-hw-scheme` (`light|dark`): `day` ⇒ light, `dusk` and `night` ⇒ **the same dark scheme**. So pages with Atmosphere `none` / `tint-only` have **two looks, Day and Dark**, and no separate dusk-vs-night tokens exist for page surfaces. The scene palettes (`--hw-room-*`) are the only place Dusk and Night differ.
- **Boundaries** are tokens in JS (`ROOM_TIME_BOUNDS = {dayStart:6, duskStart:17, nightStart:21}`) **[ASSUMPTION]**; tune after Tre sees it.
- **Server boot**: PHP stamps `data-hw-time` using the *user's last known* time (cookie `hw_tz` offset) or `dusk` for first-time guests, to avoid a flash; a 12-line inline script in `<head>` corrects it before first paint using the browser clock.
- **User override** (Settings > Appearance, and the nav switch): `auto | day | dusk | night`, stored in user meta `hw_room_time` (logged in) and cookie `hw_room_time` (guests). Nav switch cycles Auto → Day → Dusk → Night; **Auto** shows a small "A" badge.
- **Pack interaction** (§0.2): if pack = `ember`: `day` ⇒ `data-hw-scheme="light"` (ivory), `dusk|night` ⇒ `data-hw-scheme="dark"`. If pack ∈ {cinder, midnight, parchment}: scheme is always dark; `data-hw-time` still changes the **scene** (sky, shaft, lamp/fire intensity) and, per Tre (Oct 11), **the scene itself is recoloured by the pack** (see §3.4); page surfaces stay the pack's.
- **`prefers-color-scheme`**: used only as the *initial auto hint when there is no stored preference and no local-time basis* (e.g., SSR with no cookie): `dark` ⇒ `dusk`, `light` ⇒ `day`. Once the browser clock is available, local time wins. An explicit user pref always wins.
- **`prefers-reduced-motion: reduce`**: forces `--hw-dur-*` ⇒ 0, stops flame/ember/breathing, disables the time crossfade (hard switch) and View Transitions (§7). Parallax off.
- **`prefers-reduced-transparency` / `prefers-contrast: more`** **[VERIFY support]**: set `--hw-room-glass-blur: 0`, replace glass with solid `--hw-room-ink-2`, raise `--hw-room-text-dim` to α .8.
- **Save-Data / low memory**: `navigator.connection.saveData || navigator.deviceMemory <= 2 || navigator.hardwareConcurrency <= 2` ⇒ `data-hw-fx="lite"`.
- **Reader exception**: the reader always uses the *deep* scheme (`night` palette values for chrome) unless the reader's own light theme is on; it never uses `day` room surfaces.

### 3.4 Interaction with cosmetics, profile themes and packs
| Thing | Rule |
|---|---|
| UI theme pack (`ember|cinder|midnight|parchment`) | Chooses **surfaces** (`--hw-*`, `--hw-fe-*`) **and recolours the scene** (Tre, Oct 11): `--hw-room-*` (wall, pattern, wood, stone, floor, desk, rail, silhouette ink, paper, haze, sky tint, glow) and `--hw-lamp-*` are derived from the active pack's tokens plus the time lighting parameters (`--hw-room-*` = f(pack seed, time)). Each pack defines one small **scene seed** (wall, wood, stone, light colour, sky hue shift): midnight = cold silver light and blue-grey walls, parchment = pale brass and warm paper walls, cinder = clay on deep brown, ember = the current look. No hex inside scene components. The Home scene must be proven in all 4 packs × Day/Dusk/Night (contrast of text over the scene ≥ 4.5:1 in each) before it ships; a pack-variant proof mockup comes first. |
| Cosmetic packs (frame, badge, username effect, profile atmosphere; meta `hw_cosmetic_pack`) | Stay scoped to avatars/usernames and `.hw-profile-shell`. A cosmetic atmosphere may set `--hw-room-accent` and `--hw-room-glow` **inside `.hw-profile-shell` only**. It must not set `--hw-lamp`, `--hw-room-wall-*` or `data-hw-time`. Frames and username effects keep rendering unchanged inside notes/plaques (visual regression test, §8.6). |
| Profile shell theme (`hw_profile_theme`/accent/frame meta) | Unchanged; independent of site pack. |
| Chapter reader light theme | Separate concern (existing rule). Reader light = paper reader; it ignores `data-hw-time=day` room surfaces. |
| Genre colors (`--hw-genre-*`) | Never remapped; they are the *dye* for procedural covers (§4.2). |
| Ads | Ad rules unchanged (never in reader/hero/story chrome). Sponsored discovery cells are rendered as a Book with a "Sponsored" Plaque. |

---

## 4. Component library specification

**Conventions.** Each component lives in `frontend/src/visual/` (objects) or `frontend/src/components/` (composites) with a sibling `.css`, a Storybook story (review gate), and a `catalog/index.ts` entry. Hex is forbidden in component CSS. PHP surfaces (story page, reader, arena, studio, auth, settings) get **the same markup and class names** via small PHP partials + `HearthWriteRoom*.css` (no React). Class prefix: `hw-room-*` for new objects; keep existing `hw-btn`, `hw-chip`, `hw-seg`, `hw-input`.

Object inventory (max 7 object types): **Book**, **Shelf**, **Paper** (note, bookplate, flyleaf, sheet, catalog), **Ticket**, **Plaque** (brass), **Ribbon**, **Coals/Lamp** (light objects). Plus chrome: FrostedNav/Pill, Buttons/Inputs, EmptyState, Mantel footer.

### 4.1 FrostedNav (global chrome) — PHP-owned
- **Spec.** Floating bar: `top:20px; left/right:40px; height:62px; radius var(--hw-room-r-nav)`, background `--hw-room-glass`, `backdrop-filter: blur(var(--hw-room-glass-blur)) saturate(1.2)`, inset top highlight + outer shadow = `--hw-room-shadow-nav`. Wordmark = flame glyph (SVG teardrop, `drop-shadow(0 0 8px rgba(var(--hw-lamp-rgb),.8))`) + "Hearthwrite" Playfair 27px. Links caps 12.5px/.07em; active = cream + text-shadow glow; right cluster: Write (amber caps), search icon button 40px, avatar 40px with amber radial.
- **Files.** `PHP/HearthWriteGlobalNav.php`, `CSS/HearthWriteGlobalNav.css`, `JS/HearthWriteGlobalNav.js` (+ `.min`). Phone: keep slim top bar + bottom tab bar (44px targets); the bar goes solid (`--hw-room-ink-2`) on phones.
- **Fallbacks.** `@supports not (backdrop-filter: blur(1px))` or `fx=off` ⇒ solid `--hw-room-ink-2` at .94 α.
- **Rules.** One owner of z-index: nav 50, reader pill 60, sheets 70, toasts 80. The reader hides the site nav entirely (fixes the breadcrumb/nav collision).
- **Accept.** Never covers headings after scroll (add `scroll-margin-top: 96px` to anchored headings); keyboard skip link; focus ring `--hw-room-focus`.

### 4.2 Book object + procedural cover generator
**Book** (cover-facing, used on shelves, story page, flyleaf, library) extends the existing `StoryCover`/`BookSpine` (see `docs/visual-object-system.md`; keep `deriveBookPresentation` for spine/dye).

```
<a class="hw-room-book" data-kind="img|proc" style="--w:120px;--h:196px;--lean:0deg">
  <span class="shadow"/>                 contact shadow ellipse (12px)
  <span class="box">                     preserve-3d; transform set by state
    <span class="front">                 cover face (translateZ(var(--hw-book-depth)))
       <svg|img/>                         procedural cover SVG OR real cover <img>
       <i class="spine-shade"/> <i class="top-edge"/> <i class="sheen"/>
    </span>
    <span class="spine3"/>               left face: spine title (vertical), dye gradient, lit overlay
    <span class="pages"/>                right face: page-edge stripes
  </span>
</a>
```
- **Geometry.** Default 120×196 (2:3.0–3.4 height ratio 1.48–1.7 × width; deterministic jitter from story hash). Depth 36px (`--hw-book-depth: 18px` each side of centre). `--lean` ∈ {0, ±3°, ±4°} for ≤ 1 in 6 books (seeded).
- **Faces.** `front` has `border-radius: var(--hw-room-r-book)`, `box-shadow: var(--hw-room-shadow-book-rest)`, left spine shade (8% width gradient `rgba(0,0,0,.6) → rgba(0,0,0,.12) 55% → rgba(255,255,255,.22) 78% → rgba(0,0,0,.35)`), top-edge highlight, right-side sheen `linear-gradient(100deg, transparent 45%, rgba(255,215,150,.2))`.
- **Spine face** (visible only when pulled): width 36px, dye gradient from the cover's primary hue (dark→darker), vertical title in Playfair 700 12px, two gold bands at 10% / 90%, `lit` overlay `linear-gradient(90deg, rgba(255,190,100,.55), transparent)` with `mix-blend-mode: screen` (alpha × `--hw-lamp`; day mode: 0.2 floor).
- **Real cover vs procedural.** If `CardDTO.cover` is present: `<img loading="lazy" decoding="async" width height>` inside the same frame. If absent or load error: procedural cover. **Never** generate procedural covers for non-story slots (occupancy rule). Genre dye remains `--hw-genre-*`.
- **DOM/perf budget.** ≤ 9 elements per book + cover. Procedural SVG ≤ 60 nodes, ≤ 2 filters (use none on mobile except the cloth grain on the **active** book). Virtualize shelves > 24 books (existing `fetchSpine`/virtual window in `StorySpineShelf`).

**Procedural cover generator contract** (port `assets/snippets/reference/covers.py` → `frontend/src/visual/covers/`):
```ts
export type CoverKind = 'lantern'|'sunburst'|'deco'|'monogram'|'constellation'|'split'|'bauhaus'|'moonwave'|'skyline'|'leaf'|'arch'|'tri';
export interface CoverInput { id: number|string; title: string; author: string; genreBucket?: string; }
export interface CoverPalette { bg?:string; bg2?:string; c0?:string; c1?:string; c2?:string; c3?:string; c4?:string;
  gold?:string; ac?:string; lf?:string; lf2?:string; ring?:string; w?:string; bd?:string; m?:string; cs?:string[] }
export interface CoverSpec { kind: CoverKind; palette: CoverPalette; titleLines: string[]; author: string }
export function deriveCoverSpec(input: CoverInput): CoverSpec;           // pure, deterministic (hash(id))
export function renderCoverSvg(spec: CoverSpec, uid: string, opts?: { body?: boolean }): string; // viewBox 0 0 200 300, width/height 100%
```
- **Rules.** `uid` must be unique per rendered cover (SVG gradient/filter ids collide otherwise — `useId()`). `body:false` omits type (used for blurred backdrops). Output is a string of SVG markup; no external fonts except `font-family` references to Display/Accent/UI tokens; text is escaped (`&amp;`).
- **Kind selection (proposed; tune with Tre).** `kind = KIND_BY_GENRE[genreBucket][hash(id) % n]`, falling back to `hash(id) % 12`. Affinities: fantasy → sunburst, arch, lantern, moonwave; sci-fi → constellation, skyline, bauhaus; romance → leaf, monogram, split; mystery/thriller → deco, skyline, tri; horror → tri, moonwave, deco; contemporary/literary → split, bauhaus, monogram; historical → deco, monogram, lantern; comedy/adventure/action → bauhaus, sunburst, tri.
- **Palette.** Start from the genre dye (`--hw-genre-*` resolved at build/run time) → derive 3 steps (L −20%, base, +18%) + accent from the pack gold; clamp title color for ≥ 4.5:1 against the cover's lower band. Palettes in the mock-ups (see `LIB` in `booklib.py`) are the reference outputs.
- **Title layout.** Break on words into ≤ 3 lines of ≤ 14 chars; font-size = clamp(15, 200/longestLine*1.15, 26) in viewBox units; author in 7.5px caps tracked .32em.
- **The 12 generators** (parameters = palette keys): `lantern` (teal mountains + lantern; fixed palette), `sunburst` (c1 c2 c3; radial rays + arch sun), `deco` (bg bg2 gold; fans + concentric arcs), `monogram` (bg gold, `m` letter), `constellation` (bg bg2 ac; star polylines), `split` (c1 c2 ac; diagonal split + disc), `bauhaus` (bg c1–c4; circles/quarters), `moonwave` (bg bg2 w ac; moon + wave bands), `skyline` (bg bg2 bd; city blocks + windows), `leaf` (bg lf lf2 ring; radial leaves), `arch` (bg + `cs[4]`; nested arch doors), `tri` (`cs[4]`; triangle tessellation + lower band).
- **Accept.** 1000 random ids render without id collisions; each kind has a Storybook story × 3 palettes; snapshot test per kind; a11y: parent link carries the accessible name, SVG is `aria-hidden`.

### 4.3 Shelf + rail
- **Spec.** `Shelf` = alcove (inset dark gradient `--hw-room-alcove`, radius 6px, `inset 0 0 60px rgba(0,0,0,.5)`) + books row + **rail** (20px tall wood, `--hw-room-rail`, top highlight, grain `feTurbulence` at `baseFrequency=".006 .45"` multiplied .5, shadow `--hw-room-shadow-rail`). Rail snippet: `assets/snippets/shelf-rail.css`.
- **Row layout.** Books bottom-aligned on the rail with gap 14–20px (seeded jitter); title block above the alcove (Playfair 38px + italic subtitle + "See all ›" caps amber). Horizontal scroll with scroll-snap on touch; native scrollbar hidden (`scrollbar-width: none`) with arrow buttons on `hover:hover` devices (fixes the native-scrollbar critique).
- **Grid mode** (Explore/Library): multiple rows share one continuous wall; each row's rail is generated per row; row height = tallest book + `--hw-room-label-zone`.
- **Lamp pool.** Optional `Lamp` (prop on a shelf end: articulated lamp silhouette) on at most **one** shelf per viewport; otherwise only the warm rail pool ellipses.
- **Extends** existing `ShelfScene` (`frontend/src/visual/ShelfScene.tsx`, plank/AO tokens `--hw-shelf-plank-*`): reuse its plank tokens in ember-day mode; in dusk/night use `--hw-room-rail`.
- **Accept.** No horizontal page scroll; keyboard focus order = visual order; reduced motion removes parallax and the entrance stagger.

### 4.4 Streak Coals
Replaces the streak card. `EmberCore` (existing) generalized: N logs (= streak days up to 7 shown, remainder as a numeral), glow intensity ∝ `min(days/14, 1)`; zero streak ⇒ cold hearth Vessel ("No fire yet — read tonight"). Flame is the `teardrop()` layered path (§5.3). Text alternative: "Reading streak: 5 days" always visible as a caption (Cormorant italic 18px amber, never relies on color).

### 4.5 **Shelf card reveal — chosen concept: A "Pull & bookplate"** (replaces any expand-sideways card)
> **SUPERSEDED (Tre, Oct 11):** the shelf reveal is now the hover/focus light (lift 12 px, row dims, picture-light, no text) + a click-to-open story preview modal (phone: bottom sheet; no first-lines; Follow not Like). See `SHELF-DETAIL-OPTIONS.md` § MODAL-SPEC. The text below is kept as history; do not build the bookplate.
Visuals: `assets/shelf-card-hero.jpg`, states `assets/shelf-card-states.jpg`, comparison `assets/shelf-card-compare.jpg`, phone sheet `assets/pages-phone-flyleaf-sheet.jpg`. CSS reference: `assets/snippets/book3d-pull.css`, `assets/snippets/bookplate.css`.

**Behavior (pointer, `@media (hover: hover) and (pointer: fine)`):**
| State | Trigger | Visual | Timing |
|---|---|---|---|
| rest | — | upright, contact shadow, warm rail pool | — |
| hover | pointer stays ≥ 120ms (`--hw-dur-intent`) | `.box` transform `translateZ(80px) translateY(-8px) rotateY(30deg) scale(1.06)` (perspective 1100px on stage, origin 50% 100%); spine face lit; floor glow ellipse; neighbours ease aside (−6/−12 px left, +10/+16 px right) and dim to `brightness(.82)`; bookplate drops from the rail | 280ms lift (`--hw-ease-room`), plate fades/drops 180ms after lift starts |
| focus-visible | keyboard focus | same pose as hover **immediately** + 2px amber ring (`--hw-room-focus`) + key hint chip "Enter · open · ← → browse" | 0 delay |
| pressed | pointer down / Enter keydown | book pushes back: `translateZ(34px) translateY(2px) rotateY(12deg) scale(.99)`; plate stays | 90ms |
| release | click/Enter | navigate to story (View Transition: cover → story cover, §7) | ≤ 420ms |

**Bookplate anatomy** (hangs from the rail, width 318px, `top: rail.bottom + 16px`, centered on the book then clamped to the shelf): brass holder strip (15px, gradient `--hw-room-brass-0..2`, two screw heads) + paper (kicker "GENRE · STATUS" + catalog number, title Playfair 700 25px, author Cormorant italic 17px, diamond rule, 3-line clamped synopsis EB/Lora 14.5px, footer "4.7 ★ · 18k readers · 42 ch." + decorative "Read" pill). Folded bottom-right corner (14px), `rotate(-.5deg)`, `--hw-room-shadow-plate`.
- **Space.** Reserve `--hw-room-label-zone` (190px) under each shelf rail, or let the plate overlay the next shelf heading on dense pages (z-index below nav).
- **A11y.** The book is a single `<a href=story>` with `aria-label="Title, by Author. Genre. Ongoing. 4.7 stars."` and `aria-describedby` → a visually-hidden synopsis that is **always in the DOM**. The plate is `aria-hidden="true"`, `pointer-events:auto` (it lives inside the same `<a>`, so hovering the plate keeps the reveal and clicking it opens the story). No interactive elements inside the plate (so no nested-interactive issues). Shelf container: `role="group" aria-label="Popular this week"`; **roving tabindex** (Left/Right move focus between books, Home/End, Tab leaves the shelf). `Esc` hides the plate but keeps focus.
- **Touch / coarse pointer.** No hover state. First tap on a book opens the **Flyleaf bottom sheet** (concept C's visual language: endpaper-patterned header strip using the cover palette, paper body with jacket-flap typography, drop-cap synopsis, meta row, **Begin reading** primary, **+ Shelf** secondary, **Open story page** link). Sheet = existing `PhoneSheet` (role="dialog", `aria-modal`, focus trap, swipe-down or X to close, `Esc`). Pull-forward pose is *not* used on touch except a 120ms `scale(1.04)` press cue.
- **Desktop click** goes straight to the story page; the Flyleaf sheet is also used for Library "quick look" and Explore result preview (desktop optional, Phase 2).
- **Reduced motion.** No 3D pull. Hover/focus shows the plate instantly and applies a 2px lift (`translateY(-2px)`) + ring; plate fades in 120ms (opacity only) or instantly if `fx=off`.
- **Perf.** One 3D transform per revealed book (promote with `will-change: transform` only on pointer-enter, remove on leave). Neighbour shifts are `transform` only. Plate is one absolutely positioned element; `filter: drop-shadow` allowed on it (small area).
- **Accept.** No layout shift (CLS 0) on reveal; reveal never triggers while scrolling (`pointermove` velocity gate); works with 200% zoom; screenshot tests for rest/hover/focus/pressed (fx full, time dusk).

### 4.6 Paper objects
**PaperNote** (prompt, pinned note, suggestion): 232px wide, gradient `--hw-room-paper-a → -b`, bottom-right fold (22px, `clip-path`), pin (18px radial terracotta), rotate 2.2°, shadow `drop-shadow(0 18px 18px rgba(0,0,0,.55))`. Content: kicker (10px caps terracotta), Playfair 700 25px title, rule, Cormorant italic "ends in …", CTA pill. **Occlusion rule:** a note never overlaps the hourglass prop or a headline; scenes reserve a rect for it (§5.2).
**Flyleaf** (sheet/panel, concept C): two-page spread desktop panel (580×330) or single-page sheet on phones; left page = endpaper pattern (diamond lattice from cover palette, 34px tile) + ex-libris label; right page = jacket-flap text.
**Catalog card/Paper sheet**: used for Weekly Prompt write surface and Guidebook articles (paper-on-wall). Straight edges, no torn edges.

### 4.7 Ticket
Perforated ticket (existing strongest object on the Jobs Board): two stock colors (official = amber, community = teal), notch cut-outs via radial-gradient masks, dashed tear line, stub with reward in **Wisps**. States: rest, hover (lift 2px + shadow), claimed (stamped "CLAIMED"). Keep claim modal.

### 4.8 Plaque (brass)
Small brass nameplate used for rank numerals, genre labels, section markers, stats, shop prices (Wisps). Brass gradient (`--hw-room-brass-0..2`), engraved text = dark `#3a2410` with 1px light bottom shadow; radius 3px; 2 screws optional. Text contrast ≥ 4.5:1 (check engraved text on brass: `#3a2410` on `#c79448` ≈ 5.2 **[VERIFY]**).

### 4.9 Bookmark ribbon
Vertical ribbon (width 22px, notched bottom), terracotta gradient (`#d9764a → #b0502a`), number/label in Playfair 10px cream; hangs from the top of tabs/contents; marks progress ("you are here") in Contents and "next stack" in pagination. Animation: 6° sway only on page enter, once.

### 4.10 Contents list (story page chapters)
Typeset rows: chapter number (Cormorant caps, tracked), title (Lora/Playfair 19px), dotted leader, read-time (caps 11px, dim ≥ .62). Dates/hearts/word counts de-emphasized in a right-aligned meta column (hidden < 720px). Volume/arc headings use an ornament (diamond + hairline). Row height ≥ 44px; progress ribbon on the last read chapter; locked chapters show a small brass lock plaque (no color-only cue). Badge number must equal label number.

### 4.11 Title-page opener (reader)
`<header class="hw-room-titlepage">`: chapter label (Cormorant 15px caps, tracking .5em, amber), title (Playfair 600, `--hw-room-type-h1`, centered, `text-shadow --hw-room-glow-text`), diamond divider with hairlines (130px), first paragraph with **drop cap** (Playfair 600 112px/.82 desktop, gold gradient fill `#fff0c0 → #f2b45a 55% → #c8643c`; **minimum 3 lines tall**, `initial-letter: 3` where supported with float fallback). Behind: concentric rings + soft radial glow (static SVG/CSS), ridge silhouette at the bottom. No animation required.

### 4.12 Reader chrome pill + Mood chip
**Pill**: centered top 20px, height 46px, radius 99px, glass; contents: back-to-story, chapter n/N, progress %, settings. Appears on **scroll-up**, hides on scroll-down after 80px, always visible at top of page; `transform: translate(-50%, -140%) ↔ 0` 200ms. **Distraction-free** (shipped in #121): only an **X** (red on press) appears on scroll-up. **Mood chip** (bottom center, 38px): "Mood: Candle" + icon; author-chosen ambience (candle, rain, forest, city night) = tint + very slow ambient layer (opacity-only, off by default under reduced motion); Phase 4b. **Progress thread**: 3px top bar, gradient `#c8643c → #f2b45a`, glow dot at the end (`box-shadow 0 0 14px 4px rgba(242,180,90,.9)`).

### 4.13 Buttons / inputs (room skin of Controls kit v2)
Do **not** create new button recipes; extend `hw-btn`: add `--glow` modifier for the hero CTA: amber radial `radial-gradient(120% 160% at 50% 0%, #ffd896, #f2b45a 45%, #d98a38)`, ink `#2a1608`, shadow `--hw-room-glow-cta` (alpha × lamp). Ghost: `rgba(255,235,200,.06)` fill, 1px inset `rgba(255,220,170,.22)`. Inputs: 40px, hairline, focus ring `--hw-room-focus`; autofill background override to `--hw-room-ink-2`. One primary per view.

### 4.14 Empty states / Vessel (room set)
Standard component `EmptyState({scene: 'unlit-lamp'|'empty-shelf'|'closed-door'|'cold-hearth'|'empty-desk', title, body, action})`. Scenes are 160×120 SVGs (geometric). Always one sentence + one action. Replaces "0 members", "No tickets match", blank error pages. Extends existing `Vessel`.

### 4.15 Mantel footer, Hourglass prop, Lamp, Door
- **Mantel footer**: wood rail (`--hw-room-rail`) with 3–5 silhouettes (candle, vase, frame) in `--hw-room-near`; link columns above; legal row below. Static.
- **Hourglass** (`hourglass()` in `geo.py`): decorative SVG, ≤ 90 nodes, sand glow ∝ lamp; **kept** (Tre, Oct 11). On the Weekly Prompt page it is a small background prop: **top-right, scaled down, out of flow, never occluding text** (reserved column). On Home it sits on the window sill as part of the scene.
- **Lamp** (`lamp()` in `geo.py`): articulated banker lamp silhouette + cone/pool layers; props: `x, y, scale, face(deg)`, `on` (defaults to `--hw-lamp`).
- **Door** (login): arch frame, two panels, brass handle, light spill polygon; opens by `scaleX` of panels (decorative, 420ms).

---

## 5. The SVG room system

### 5.1 Layer stack (back → front) — each layer is a `<g data-layer>` inside **one** inline `<svg>`
| # | Layer | Contents | Static/animated |
|---|---|---|---|
| L0 | **wall** | gradient wall (`wall-a → wall-b`), 56px diamond lattice pattern (`pattern`, α .07–.10), baseboard, floor | static |
| L1 | **window** | arched window (frame, mullions), sky gradient (4 stops), hills ×3, stars, moon, sun | static; sky crossfade on time change |
| L2 | **furniture** | bookshelf unit, fireplace (`fireplace()` incl. andirons, mantel, stone), mantel items, desk (`desk()`), rug, chair/seat | static |
| L3 | **light** | haze, window **shaft**, lamp **cone + pool** (screen blend), fire glow, candle glows | opacity-animated only (breathing) |
| L4 | **props & foreground** | open book on desk (`open_book()`), hourglass, plant (`plant_fg()`), foreground near-silhouettes (`--hw-room-near`), flames (animated group) | flame group animated |
| — | **overlays (HTML/CSS)** | vignette, grain, EmberField (HTML), text/CTA/note/book objects | static / CSS |

HTML objects (continue book, note, coals caption) are **positioned over the SVG using percentages of the scene box**, not pixels, so recompositions only change the SVG viewBox crop + anchor table.

### 5.2 Composition from parts, anchors and reserved rects
Production port of `assets/snippets/reference/geo.py` + `rooms.py`: each function returns SVG markup given `(uid, palette, geometry)`. Replace the Python `MODES` dict with **CSS variables**: `fill="var(--hw-room-wall-a)"` so one SVG serves all times of day (no re-render on time change). Gradients with `stop-color: var(...)` work as `style="stop-color:var(--hw-room-sky-0)"` **[VERIFY Safari]**; fallback: generate per-time `<linearGradient>` sets and switch via `opacity` of 3 groups (cheap: 3 × 4 stops).

The scene exports a typed **anchor table** consumed by HTML overlays:
```ts
type Anchors = { desk:{x:number;y:number;w:number}, note:{x:number;y:number;w:number}, headline:{x:number;y:number;w:number;h:number},
                 hourglass:{x:number;y:number;w:number;h:number}, coals:{x:number;y:number}, cta:{x:number;y:number} } // percentages of scene box
```
**Reserved rects** (no HTML text may overlap the hourglass rect or the lamp cone's hottest 30%): enforced by a Playwright geometry test that reads anchors + `getBoundingClientRect()`.

### 5.3 Responsive recompositions
| Variant | Breakpoint | viewBox | Composition |
|---|---|---|---|
| `desktop` | ≥ 1181px | 1440×760 (aspect 1.9; min-height 560px, max 78vh) | window left-center, shelf unit left, fireplace right, desk center-front, lamp right of desk, headline top-left in the dark wall zone |
| `tablet` | 721–1180px | 1024×720 | drop shelf unit; window + fireplace + desk; headline above window |
| `phone` | ≤ 720px | 390×760 portrait | window top (crop), desk with book centre, coals bottom-left, note bottom-right; hourglass hidden unless Weekly Prompt page; no parallax |
Variants are **separate SVG compositions from the same part functions** (as `home-phone-geo` was in the mock-up), selected by `usePhone()` / a CSS `container-type` switch; never one SVG scaled down.

### 5.4 Animation (what moves, how)
| Effect | Preferred technique | Spec | Perf notes |
|---|---|---|---|
| **Flame flicker** | CSS keyframes on `<g class="flame">` (transform only) | 3–5 flames, each `animation: hw-flicker var(--hw-dur-flicker) ease-in-out infinite alternate; animation-delay: -Ns` (jitter 2.4–3.6s). Keyframes: `scale(1,1) skewX(0)` → `scale(.97,1.04) skewX(1.5deg)` → `scale(1.02,.98) skewX(-1deg)`. Transform-origin = flame base (`transform-box: fill-box; transform-origin: 50% 100%`). | only the flame group rasterizes; keep **blur filter on a separate static underlay**, not on the animated shapes |
| **Ember drift** | existing `EmberField` (HTML spans) | 12–24 particles (`desktop`), 8 (`lite`), 0 (`off`); each `translateY(-120%)` + `opacity` loop 9–16s, staggered negative delays; spawn bounded to the fire/lamp region; **behind content, above scene**; `will-change: transform, opacity` | `contain: strict` on the field; paused when tab hidden (`document.hidden`) and when off-screen (IntersectionObserver) |
| **Lamp breathing** | CSS opacity keyframes on the light layer | `opacity: .94 ↔ 1` over `--hw-dur-breathe` (6s) `ease-in-out infinite alternate` | single composited layer; disabled in `lite`/`off` |
| **Time crossfade** | CSS transition on three stacked sky/palette groups | `opacity` 600ms when `data-hw-time` changes (only on user action); none on page load | |
| **Parallax (optional, desktop `full` only)** | rAF scroll handler writing one CSS var `--hw-scroll` | L1 moves 0.15×, L2 0.3×, L4 0.5× via `translate3d`; clamp to ±24px; off on touch & reduced motion | passive listener, 1 var write per frame, no layout reads |
| **SMIL** (`<animate>`) | **Avoid** | Not covered by `prefers-reduced-motion`; if used for a 1-off glint, call `svg.pauseAnimations()` when reduced | |
| **JS canvas/WebGL** | **Out of scope** | | |

### 5.5 Flame path (excerpt; full in `assets/snippets/teardrop-flame.py`)
`teardrop(cx, by, h, w, lean)` returns a closed cubic path (base at `by`, tip at `by-h`); a flame = 7 stacked teardrops from dark red `#9a2f1c` through `#dd6a2c`, `#e8a24a`, `#f6c466` to core `#fff0cf` (scales .34–1.0 of height, lean ±14), plus a screen-blended blurred glow underlay (`#e8743a` α .55 blur 16; `#f2b45a` α .5 blur 8).

### 5.6 Performance budgets (acceptance criteria)

> **D6, accepted by Tre 2026-10-12.** For scenes, [`budgets.json`](../../../design/assets/pipeline/py/budgets.json) is authoritative (scene-home ≤ 45 KB gzip, ≤ 3,500 elements). The "Room SVG markup" row below is historical. Fonts are three Cormorant Garamond faces (500, 600, and Italic 400), loaded only when the Room flag is on: Latin preloaded, Latin-Ext through `unicode-range`. The two-face font row below is historical.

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

**Auto-tier script** (inline, 20 lines): sets `data-hw-fx` from `matchMedia('(prefers-reduced-motion: reduce)')`, Save-Data, `deviceMemory`, `hardwareConcurrency`, and a one-time 300ms rAF probe (<40 fps ⇒ `lite`); user override in Settings > Appearance ("Effects: Full / Lite / Off").

---

## 6. Page-by-page specs

Every page type on the live site. Effort S ≤ 1d, M 2–4d, L 1–2w, XL 2w+. All pages: flag-gated, tokens-only colors, shelf/reveal/EmptyState reuse, `prefers-reduced-motion` honored, data contracts unchanged.

### 6.0 Overview table

| Page | Route / files | Room / metaphor | Phase | Effort | Dependencies |
|---|---|---|---|---|---|
| **Home** | / (React island `home`, `HomeApp.tsx` Evening Desk) | The Room | 1 | XL | Phase 0 complete; RoomScene art parts; Weekly Prompt payload; ShelfReveal |
| **Explore** | /explore/ (island `explore`, `ExploreApp.tsx`) | The Library Stacks | 2 | L | Shelf grid mode; ShelfReveal; Chip/Segmented room skin |
| **Collections** | /collections/ (island `collections`; archive `/collections/{slug}/` stays PHP) | The Curator's Hall | 2 | L | Plaque, Shelf; cover-derived palette util (`deriveCoverPalette`) |
| **Story page** | `singular story` (PHP `HearthWriteStoryHeroRender.php`, CSS `HearthWriteStoryPageCSS.css`; not a React island) | The Book Opens | 1 | L | Cover palette derivation (server-side at publish or client canvas sample); Contents + Ribbon components; PHP enqueue scoping `:not(.hw-story-page--room)` |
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

### 6.1 Specs

#### Home
- **Mock-up:** `assets/round2-home-room-geo.jpg (+ round2-home-phone-geo.jpg)`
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

#### Story page
> **SUPERSEDED (Oct 11):** the locked story page is direction A "Quiet Editorial" — see `STORY-PAGE-SPEC.md`. The concept below ("The Book Opens", cover-palette backdrop with rim glow, ribbon, contents list) is idea history only.

- **Mock-up:** `assets/round2-story-geo-top.jpg, round2-story-geo-toc.jpg`
- **Route / files:** `singular story` (PHP `HearthWriteStoryHeroRender.php`, CSS `HearthWriteStoryPageCSS.css`; not a React island)
- **Room / metaphor:** **The Book Opens** — the cover has been picked off the shelf and set under the lamp.
- **Layout concept:** Cover-derived backdrop (palette, not blurred photo), large cover object with rim glow (min 260px wide desktop), display-serif title, logline, one primary Read button + Add to shelf. Tabs (Chapters / About / Reviews / Community / Art) under a ribbon. Chapters tab = typeset contents (title, ornament, dotted leader, read-time) with bookmark ribbon on progress; metadata (dates, hearts) quiet and right-aligned.
- **Shared components:** FrostedNav, Book (cover face, large), Ribbon, Contents, Mood chip, Buttons, Plaque (stats), Tabs
- **Keeps:** Quiet Stage structure and `.hw-story-page--quiet-stage` content width, all tabs, JSON-LD/SSR, AJAX actions and nonces, ratings modal.
- **Changes:** Retire dye-void hero in favor of cover-palette backdrop (flag `hw-story-page--room`); dense table-of-contents rows -> contents list; small cover -> large cover object.
- **Light (day/dusk/night):** Always lit by the lamp placed top-left of the cover; palette from cover overrides wall hues only (not text colors). Day mode lightens the backdrop mix, keeps cover shadow.
- **Mobile:** Stacked: cover 62% width centered, title, sticky Read above tab bar, tabs scroll horizontally, contents list full width.
- **Effort:** L · **Phase:** 1 · **Dependencies:** Cover palette derivation (server-side at publish or client canvas sample); Contents + Ribbon components; PHP enqueue scoping `:not(.hw-story-page--room)`
- **Acceptance criteria:**
  - [ ] Backdrop palette computed deterministically per story (cached in post meta `hw_cover_palette`).
  - [ ] Title/kicker text contrast >= 4.5:1 on every palette (clamp lightness).
  - [ ] Contents row height >= 44px touch, chapter badge number always equals label number.
  - [ ] Legacy hero CSS does not apply when `--room` class present (verified by DOM + screenshot).
  - [ ] JSON-LD unchanged.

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

## 7. Motion and transitions

### 7.1 Principles
Moving between pages should feel like moving between rooms: the **cover** is the continuous object (shelf → story → reader). Everything else cross-fades. Motion is an enhancement; all pages work with it off.

### 7.2 Shared-element transition: cover → story → reader
WordPress pages are **multi-page (MPA)**, so use **cross-document View Transitions** (`@view-transition { navigation: auto; }`) **[VERIFY browser support at build time: Chromium 126+ and Safari 18.2+ at time of writing; Firefox lacks it → graceful fallback]**. Home/Explore/Library islands that change URL without navigation (filters) may use same-document `document.startViewTransition()`.

```css
/* theme CSS, only when html[data-hw-room="1"] and motion allowed */
@media (prefers-reduced-motion: no-preference) {
  html[data-hw-room="1"][data-hw-fx="full"] { view-transition-name: none; }
  @view-transition { navigation: auto; }
  ::view-transition-old(root), ::view-transition-new(root) { animation-duration: var(--hw-dur-page); animation-timing-function: var(--hw-ease-room); }
  ::view-transition-group(hw-cover) { animation-duration: var(--hw-dur-page); animation-timing-function: var(--hw-ease-room); }
  ::view-transition-old(hw-cover), ::view-transition-new(hw-cover) { height: 100%; object-fit: cover; }
}
```
```js
// Naming: only ONE element per page may own a given view-transition-name at capture time.
// On the shelf: set the name on the clicked book's cover just before navigation.
addEventListener('pageswap', (e) => {              // leaving page
  if (!e.viewTransition) return;
  const to = new URL(e.activation.entry.url);
  const link = document.querySelector(`[data-hw-story-link][href="${to.pathname}"] .front`);
  if (link) link.style.viewTransitionName = 'hw-cover';
});
addEventListener('pagereveal', (e) => {             // arriving page
  if (!e.viewTransition) return;
  const cover = document.querySelector('.hw-story-page .hw-cover, .hw-room-titlepage [data-cover]');
  if (cover) cover.style.viewTransitionName = 'hw-cover';
});
```
- **Story → Reader:** the cover shrinks into the chapter title page's small cover medallion (or simply cross-fades if absent); `hw-chapter-title` shared name on the title.
- **Fallback (no support / reduced motion / fx=off / back-forward from bfcache):** instant navigation, no animation. Do not delay navigation to run a custom animation (never `preventDefault` on links).
- **Budget:** whole transition ≤ 420ms (`--hw-dur-page`); must not block first paint of the new page; if the new page isn't ready in 400ms the browser aborts — acceptable.
- **A11y:** focus moves to the page's `<h1>`/main landmark as usual; no focus loss.
- **Login door:** on successful auth, play the 420ms door-open on the client **while** the redirect request is in flight; navigation is never held longer than 300ms.

### 7.3 Catalogue of micro-interactions
| Interaction | Spec |
|---|---|
| Shelf reveal | §4.5 |
| Book moves between library shelves | translateX/Y path 300ms, then settles; reduced = instant |
| Ribbon sway | one 6° sway on appear |
| Time-of-day switch | 600ms crossfade (user-triggered only) |
| Chrome pill | 200ms translate on scroll-up |
| Toggle feedback | existing `hw-action-pop` (< 250ms) |
| Hover on CTA | glow alpha +15%, 180ms |

All keyframes live in one file `frontend/src/tokens/room-motion.css` guarded by `@media (prefers-reduced-motion: no-preference)` and `html:not([data-hw-fx="off"])`.

---

## 8. Implementation plan against the actual repo

### 8.1 Repo map (what exists today; **[VERIFY]** names before editing)
```
frontend/                      Vite + React 19-style islands (home, explore, collections, library, communities, feed, messages, notifications, story-manager)
  src/tokens/*.css, tokens.ts  token groups (color, atmosphere, typography, space, radius, shadow, motion, layout)   ← add room.css, room-motion.css
  src/theme/packs.css          ember/cinder/midnight/parchment remaps (html[data-hw-theme])
  src/primitives/              Button, Chip, Segmented, Surface, Stack, Cluster, Icon, Stage, Text
  src/components/              StoryCard, Rail, BookshelfRow, EmberField, PromptBand, ContinueCard, Toast ...
  src/visual/                  BookSpine, StoryCover, ShelfScene, Vessel, EmberCore, GenreSeal, lighting.css, materials.css, tokens/object.css, deriveBookPresentation.ts
  src/sections/<page>/         HomeApp (EveningDesk, PopularRail, HiddenGems, GenreDrawers, StorySpineShelf…), Explore*, Collections*, Library*, communities/, messages/, notifications/, story-manager/
  src/phone/                   PhoneSheet, PhoneRail, PhoneRow, usePhone, phone-layouts.css
  src/catalog/index.ts, *.stories.tsx   machine index + Storybook (review gate)
wp-content/themes/kadence-child/
  CSS/HearthWrite*.css (+ .min.css), JS/HearthWrite*.js (+ .min.js)   per-surface sheets
  PHP/HearthWrite*.php         lazy-loaded modules; templates/*-react-shell.php
  PHP/HearthWriteUiTheme.php   hw_ui_theme_* + boot of data-hw-theme (language_attributes)
  PHP/HearthWriteFrontendAssets.php   Vite manifest → enqueue
  app/                         built Vite output (gitignored)
docs/ css-system.md, frontend-architecture.md, frontend-catalog.md, visual-object-system.md, homepage-architecture.md, weekly-prompt.md, chapter-reader.md, story-page-system.md …
.cursor/rules/*.mdc            design precedence, CSS standards, visual verification, context routing
infra/browser/tests/*.spec.js  Playwright smoke tests
.github/workflows/deploy-droplet.yml  deploy
```

### 8.2 Where each piece goes
| Piece | Location | Owner type |
|---|---|---|
| Room tokens | `frontend/src/tokens/room.css` + `CSS/HearthWriteRoomTokens.css` | CSS (both) |
| Flag + time boot | new `PHP/HearthWriteRoom.php`: `hw_room_ui_enabled()` (pattern of `hw_react_flag_enabled()`: `?hw_room=1|0` QA → `HW_ROOM_UI` const → `apply_filters('hw_room_ui_enabled', false)`), `hw_room_time_pref()`, language_attributes filter adding `data-hw-room`, `data-hw-time`, `data-hw-fx`; `body_class` adds `hw-room`. Mirror the existing `hw_ui_theme` boot in `HearthWriteUiTheme.php`. | PHP |
| Lamp control UI | Settings > Appearance (`HearthWriteSettings.php`) + nav switch (`HearthWriteGlobalNav.*`) | PHP/JS |
| Covers lib | `frontend/src/visual/covers/*.ts` + `ProceduralCover.tsx` | React |
| Book / Shelf / ShelfReveal / Flyleaf | `frontend/src/visual/Book.tsx`, `ShelfRow.tsx`, `ShelfReveal.tsx`, `FlyleafSheet.tsx` (+ `.css`) — extend `StoryCover`, `ShelfScene`, `phone/PhoneSheet` | React |
| RoomScene + parts | `frontend/src/visual/room/` (`RoomScene.tsx`, `parts/*.tsx` ported from `geo.py`, `anchors.ts`, variants) | React |
| Coals, PaperNote, Ticket, Plaque, Ribbon, EmptyState | `frontend/src/visual/` / `components/` | React |
| PHP equivalents (story page, reader, arena, studio, auth, settings, guidebook, shop) | `CSS/HearthWriteRoom.css` (shared objects: plaque, paper, ribbon, titlepage, ticket) + small PHP partial helpers `hw_room_plaque()`, `hw_room_paper()` in `HearthWriteRoom.php` | PHP/CSS |
| Reader title page, pill | `PHP/HearthWriteChapterReaderRender.php`, `CSS/HearthWriteChapterReader.css`, `JS/HearthWriteChapterReader.js` | PHP/JS |
| Story page backdrop + contents | `PHP/HearthWriteStoryHeroRender.php`, `CSS/HearthWriteStoryPageCSS.css` (scope legacy with `:not(.hw-story-page--room)`) | PHP/CSS |
| Cover palette | at publish/cover change compute dominant+accent hues server-side (GD/Imagick if available **[VERIFY]**) → post meta `hw_cover_palette` (JSON); fallback = genre dye. Avoid per-request image work (query-budget baseline in `infra/baselines/query-budgets.json`). | PHP |
| View transitions | `JS/HearthWriteRoomTransitions.js` (tiny), CSS in `HearthWriteRoom.css` | JS |
| Docs merge | `docs/css-system.md`, `docs/visual-object-system.md`, `docs/frontend-catalog.md` | docs |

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

### 8.5 PR slicing (small PRs into `develop`; Code N Dev executes; no extra branches per tweak)
| PR | Title | Content | Visible on live? |
|---|---|---|---|
| P0-1 | docs: Room design brief | add this doc as `docs/room-design.md`; update Design-Precedence rule **only after Tre approves §0.2** | no |
| P0-2 | tokens + flag + time/fx boot | `room.css`, PHP mirror, `HearthWriteRoom.php`, boot attrs, QA params | no (flag off) |
| P0-3 | Settings: Lamp + Effects | Appearance panel controls, nav switch generalization | only in Settings (flag on) |
| P0-4 | covers lib | TS generators + Storybook + snapshot tests | no |
| P0-5 | Book + Shelf + ShelfReveal + Flyleaf | Storybook only; a11y tests | no |
| P0-6 | FrostedNav skin + EmptyState + Mantel | flagged | no |
| P0-7 | visual/perf harness | Playwright specs, baselines, budget script | CI only |
| P1-1 | RoomScene parts + desktop variant | Storybook | no |
| P1-2 | Home RoomHome | flagged section swap, phone variant | `?hw_room=1` |
| P1-3 | Story page `--room` | PHP/CSS + palette meta | `?hw_room=1` |
| P1-4 | Reader title page + pill | PHP/JS/CSS | `?hw_room=1` |
| P1-5 | Auth door | PHP/CSS | `?hw_room=1` |
| P1-6 | Phone smoke fixes | bundled fixes from Tre's phone pass | — |
| P2-… P4-… | one PR per page from §6 | each ≤ ~600 changed lines excluding generated min files | flagged |
| P4-last | Flip default + cleanup | remove legacy CSS, delete `:not` guards, merge docs | yes |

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

### 8.7 Accessibility requirements (summary)
Contrast per §2.5; text over scenes only in zones with guaranteed ≥ 4.5:1 (measure on all three times); focus ring `--hw-room-focus` (≥ 3:1 against any background; never removed); every object has a text alternative (name, state, numbers — never color-only); keyboard model for shelves (roving tabindex); sheets trap focus and restore it; motion is optional (§3.3); zoom 200% without horizontal scroll; touch targets ≥ 44px; `lang`, landmarks, headings order preserved; decorative SVG `aria-hidden`; alt text for real covers = "Cover of {title}".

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

---

## 9. Prompts for running this in Cursor with a stronger model

### 9.1 Master prompt (paste once per session, or pin as a rule)
```
You are implementing the "Room" design direction for HearthWrite (GhostTG/HearthWrite, trunk = develop).
Authoritative brief: docs/room-design.md (= HEARTHWRITE-DESIGN-ARCHITECTURE.md). Mock-ups: docs/design/room/assets/*.jpg.

Hard constraints (never violate):
- CSS/SVG/type only. NO generated, commissioned or raster illustrations. No Recraft.
- Do NOT copy Quibble's story card (a card that expands sideways into a detail panel). The shelf reveal is "Pull & bookplate" (§4.5): book pulls forward in 3D, a paper bookplate hangs BELOW the shelf rail. Touch = Flyleaf bottom sheet.
- Obey .cursor/rules (Design-Precedence, CSS-Standards, Visual-Verification, Context-Economy, WordPress-Architecture). Hex only in tokens/theme files. React: tokens → primitives → components → sections; islands are thin. One paint owner per page. Scope legacy CSS with :not(.hw-room) in the SAME PR as new room CSS.
- Occupancy rule: real content → objects, empty → Vessel. Never fake books/members/tickets. Procedural covers only as fallback for real stories without a cover.
- Wisps is the only currency in any UI.
- Static-first, motion-ready; honor prefers-reduced-motion and data-hw-fx. Performance budgets in §5.6 are acceptance criteria.
- Public contracts (shortcodes, AJAX actions, nonces, REST routes, meta keys, permalinks) do not change except the additive keys in §8.4.
- develop is trunk: one small PR per slice (§8.5); no extra branches per tweak.

Process for EVERY task:
1. Read: the relevant doc sections + .cursor/rules + the existing files you will touch. State which files you read.
2. Plan in ≤ 10 bullets (files, tokens, flags, tests). Mark anything you had to assume.
3. Implement the smallest slice. Add Storybook story + catalog/index.ts entry for every new component/section.
4. Verify: lint/build, npm run minify:theme if kadence-child CSS/JS changed, Playwright screenshots (dusk, fx=off, 390/1280), axe, reduced-motion pass, rollback check (?hw_room=0).
5. Report: files changed, screenshots, budgets measured, open questions. Do not claim visual correctness without screenshots.

If this brief conflicts with a repo rule or file, STOP and report the conflict instead of choosing silently.
```

### 9.2 Phase prompts
**P0-A tokens + flag + time/fx boot**
```
Implement PR P0-2 from docs/room-design.md §8.5.
1) Create frontend/src/tokens/room.css from assets/snippets/room.tokens.css (verbatim values), import it in tokens/index.css, add a row to docs/frontend-catalog.md token groups.
2) Create wp-content/themes/kadence-child/CSS/HearthWriteRoomTokens.css (mirror) enqueued after kchw-hw-controls only when hw_room_ui_enabled().
3) Create PHP/HearthWriteRoom.php: hw_room_ui_enabled() following hw_react_flag_enabled() (QA ?hw_room=1|0 for admins or WP_DEBUG logged-in; const HW_ROOM_UI; filter), hw_room_time_pref(), language_attributes filter stamping data-hw-room, data-hw-time (from cookie hw_room_time or 'dusk'), data-hw-fx='full'. Mirror how HearthWriteUiTheme.php stamps data-hw-theme (read it first). Add an inline <head> script that resolves auto time from the browser clock and the auto fx tier (§3.3, §5.6) before first paint.
4) body_class 'hw-room' when enabled. Register user meta hw_room_time (auto|day|dusk|night) with sanitize.
5) Tests: PHPUnit for sanitize + flag precedence; Playwright asserts html attributes with ?hw_room=1 and absence with ?hw_room=0 on /, /explore/, a story, a chapter.
Do not change any visible styling. Flag off must produce byte-identical HTML except nothing.
```
**P0-B covers + Book + Shelf + ShelfReveal + Flyleaf**
```
Implement PRs P0-4 and P0-5. Port assets/snippets/reference/covers.py to TypeScript under frontend/src/visual/covers/ with the contract in §4.2 (deriveCoverSpec, renderCoverSvg, 12 kinds, unique uid, escape text). Then build Book.tsx (extends StoryCover; real-cover <img> path and procedural path), ShelfRow.tsx (alcove + rail + roving tabindex per §4.5), ShelfReveal (Pull & bookplate: CSS from assets/snippets/book3d-pull.css and bookplate.css; hover-capable pointers only), FlyleafSheet.tsx using phone/PhoneSheet. Provide Storybook stories: 12 kinds × 3 palettes, shelf (rest/hover/focus/pressed forced via args), reduced-motion story, coarse-pointer story. Add vitest for deriveCoverSpec determinism and id uniqueness, and an axe test for ShelfRow.
Acceptance: §4.2 and §4.5 accept lists; zero CLS on reveal.
```
**P0-C chrome**
```
Implement PR P0-6: room skin for global nav (PHP) and mantel footer + EmptyState (React + PHP partial). Follow §4.1, §4.14, §4.15. Reader must hide the site nav (single chrome owner). Provide solid fallback for no backdrop-filter / fx=off. Update HearthWriteGlobalNav.css/.js and run npm run minify:theme.
```
**P0-D harness**
```
Implement PR P0-7: Playwright visual + perf harness in infra/browser/tests (room-visual.spec.js): URL matrix, ?hw_room=1&hw_room_time=...&hw_fx=off, deterministic fonts, 0.2% diff, budgets script (DOM nodes, filter count, JS size). Document how to update baselines.
```
**P1-A RoomScene + Home**
```
Implement P1-1 and P1-2. Port geo.py/rooms.py parts to frontend/src/visual/room/parts/*.tsx using CSS variables for all colors (§5.2). Build RoomScene variants desktop/tablet/phone with the typed anchor table. HomeApp renders RoomHome when the flag is on, else the existing EveningDesk. Overlay HTML objects using percent anchors. Animations per §5.4 (flame CSS, EmberField reuse, lamp breathing), honoring fx tiers. Add Playwright geometry test: no text overlaps hourglass/lamp-hot rects. Keep REST hw/v1/home unchanged. Empty Continue → Vessel (no fake books).
```
**P1-B Story + Reader + Auth**
```
Implement P1-3, P1-4, P1-5 per §6 specs (story, reader, auth). Scope legacy rules with :not(.hw-story-page--room) / :not(.hw-room) in the same PRs. Cover palette: server-side once, cache in post meta hw_cover_palette, clamp contrast. Reader: title page, scroll-up pill, DF X unchanged behavior, one chrome owner. Auth: door scene, progressive enhancement, reduced motion.
```
**P2 / P3 / P4 pages**
```
Implement the page <NAME> from §6 using only shared components from §4. Do not introduce a new card style. Provide: layout at 390/768/1280/1440, light behavior for day/dusk/night, empty states, acceptance checks from §6, screenshots. Keep data contracts unchanged. One PR.
```
**Review prompt (after any PR)**
```
Review this PR against docs/room-design.md: occupancy rule, no raster art, no sideways-expanding card, tokens-only colors, :not scoping, budgets §5.6, a11y §8.7, reduced motion, rollback. List violations with file:line and propose minimal fixes.
```

---

## Appendix A — Snippet and asset index
| File | What |
|---|---|
| `assets/snippets/room.tokens.css` | complete token sheet (§2) |
| `assets/snippets/teardrop-flame.py` | `teardrop()` + `flame()` (flame path, §5.5) |
| `assets/snippets/cover-generator-pattern.py` | cover generator skeleton + `sunburst` kind |
| `assets/snippets/shelf-rail.css` | wood-grain rail, alcove, book faces |
| `assets/snippets/book3d-pull.css` | 3D book box + pull transforms |
| `assets/snippets/bookplate.css` | bookplate (holder + paper) |
| `assets/snippets/flyleaf.css` | flyleaf spread/sheet |
| `assets/snippets/frosted-nav-glow-btn.css` | nav, CTA glow, ghost button, pinned note |
| `assets/snippets/grain.css` | film grain + vignette |
| `assets/snippets/reference/` | full Python sources of the mock-ups (`covers.py`, `geo.py`, `rooms.py`, `booklib.py`, `build_cards.py`, CSS) — reference only |
| `assets/*.jpg` | mock-ups: `shelf-card-hero`, `shelf-card-states`, `shelf-card-compare`, `shelf-card-a/b/c`, round-2 home/story/reader/phone/lighting (see list in `assets/README.md`) |
