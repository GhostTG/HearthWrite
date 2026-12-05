# Shelf story-detail options (Home / Library shelves)

> ## SUPERSEDED for live H3 (Tre, 2026-11-30 smoke)
> Live Home / Explore / Collections H3 covers use the shared `Book` hover (blurb + Follow + optional WTR pin), cover lift + rank fade, and **click/tap → story permalink**. The card preview modal is removed. Room design docs below remain the Oct 11 decision record until Room redesign revisits them.

> ## DECISION LOCKED (Tre, Oct 11, 2026) — historical
> **SUPERSEDED (Tre, Dec 2026 — M1c):** Small-card preview is the molded-clay **M1c** modal (`frontend/src/shared/story-modal/`). Hover = plain lift only (no text overlay / `hw-exr__overlay`). Click opens M1c (Start/Continue + Want to Read; no Follow). Phone = fitted modal, not the bottom-sheet Dialog. Historical Room MODAL-SPEC below is archive.
>
> **Shelf story details = hover/focus state from option C (book lifts 12 px, rest of the row dims to ~50 %, brass picture-light on the book, no text and no plaque) + a click-to-open story preview modal.** Details:
> 1. **Phone:** the modal becomes a **bottom sheet** and **replaces** today's "navigate to the story page" on ≤ 720 px (modal stays on ≥ 721 px, as Hidden Gems does today). Applies to every shelf.
> 2. **No "First lines" strip** in the modal or the sheet (removed from the mockups).
> 3. **Follow, not Like:** the action row is **Read / Continue · Add to shelf · Follow · Share**, plus "View story page →" and close ✕. Follow uses the site's existing follow semantics (label **Follow** → **Following**, `aria-pressed`); there is no Like/favourite story action. Share exists. (Chapter-level likes on the chapter list are a different thing and are unchanged.) **[VERIFY]** the existing follow endpoint/state and reuse it; do not add a new one.
> 4. Options A, B and the engraved plaque of C are **not** being built; "Pull & bookplate" (the older reveal) and the hanging bookplate in the Home v2 renders are superseded. Sections below are kept as the decision record.
> Current mockups: `modal-dusk.png`, `modal-day.png` (Day shows the *Following* state), `modal-phone-dusk.png`, `shelf-hover-dusk.png`.


> Draft for Tre, Oct 11 2026 · not pushed. Mockups (dusk, 1440 crop): `shelf-detail-A.png`, `-B.png`, `-C.png`; Day side by side: `shelf-detail-compare-day.png` (all in `/workspace/hearthwrite-mockups/out9/`, JPG copies in `assets/home/`). Generator: `design/assets/pipeline/py/build_shelf_detail.py` (`./run.sh shelf-detail`).
> Context: today's Home v2 uses a pulled-forward book with a paper bookplate hanging under the rail (see `home-v2-dusk.jpg`, "The Gilded Hour"). These are three genuinely different ways to show a story's details, all in the Room language (brass, paper, lamp light), none sideways-expanding, none Quibble-like. Same content in each: genre/status, number, title, author, 2-line synopsis, rating/readers/chapters, Read + Add to shelf.

## A — Reading nook (details on the shelf's back panel)
The selected book eases out, tilts ~4° and is shown ~1.4× larger in a lit recess of the shelf. Details are typeset on the back panel beside it under a brass title plate; Read / Add to shelf chips sit under the text. Two or three neighbours slide aside (row scrolls).
- **Interaction:** hover/focus opens (180 ms ease; instant with reduced motion); ←/→ moves between spines, Enter opens, Esc closes. Phone: tap opens the same nook as a bottom sheet (cover above, text below).
- **Performance:** the heaviest. Needs a *larger cover* (hero tier, ~4 KB gzip, ~16 filter refs) and a layout shift in the row (reserve the nook's width up-front, or the row jumps). One extra inset-shadow surface.
- **Accessibility:** best text: large, live HTML on a solid dark panel (contrast 5.5:1 Day, ≥ 4.5 Dusk; title on brass is large text, 4.2:1). Real region with a heading; no hover-only content if Enter works.
- **Phone:** natural fit for a bottom sheet; desktop is the harder part (row reflow).
- **Implementation cost:** **high** (≈ 3–5 days): row reflow/scroll logic, hero cover tier, panel component, focus management.
- **Feel:** richest, "library with a reading alcove". Most visual weight; risks competing with the covers.

## B — Catalog-card tab (index card on a brass pull)
A brass pointer lowers from the shelf lip under the book's spine and an index card (typewriter face, red header rule, ruled lines) slides down on a brass frame with a pull knob. The book stays put (faint lamp glow); nothing else moves.
- **Interaction:** hover/focus slides the card (140 ms); Enter pins it, Tab reaches Read, Esc releases. Phone: card becomes a bottom sheet with the same typeset.
- **Performance:** the lightest. No layout shift (card is out of flow below the rail), shelf covers stay on the cheap tier; paper filter on one small element. Adds one self-hosted font (Courier Prime, 71 KB; 2 weights 145 KB, preload only if kept).
- **Accessibility:** good if the card is real text; typewriter at 12.5 px on paper is the weakest legibility (contrast 4.8:1; keep ≥ 13 px, consider Lora instead of the typewriter face for body copy). Needs `aria-describedby` from the spine button, and must not cover the next shelf's title/row (it drops ~190 px; give rows ≥ 210 px of clear space or flip it up on the last row).
- **Phone:** card → bottom sheet; the "pointer to the spine" idea is lost on phone (fine).
- **Implementation cost:** **low–medium** (≈ 2 days): absolutely positioned card, one component, one font.
- **Feel:** most distinct from today and the quietest; very "library". The typewriter face is a new voice in a Cormorant/Lora system.

## C — Picture-light + engraved plaque
A brass picture-light fades up over the chosen book; the book lifts ~12 px, the rest of the row dims to ~50 %, and an engraved brass plaque (title, author, genre, stats) plus two chips appear on the shelf edge below.
- **Interaction:** hover/focus = light on (instant under reduced motion), Esc restores. Phone: first tap lights the book and shows a compact plaque + chips under the rail, second tap opens the story.
- **Performance:** light. Dimming is a `filter: brightness()` on ~8 sibling books (or one overlay layer; prefer the overlay: a single rgba rect with `mix-blend-mode`, no per-book filters); plaque is a gradient + text; no new fonts.
- **Accessibility:** strongest contrast (dark engraved text on brass: 5.5:1 Day and Dusk). The dim state must not drop below 3:1 for non-focused titles (they are decorative while another book has focus; keep them readable at ~60 %, not 50 %). Plaque is plain text.
- **Phone:** two-tap pattern is familiar and simple; dim state is cheap.
- **Implementation cost:** **low** (≈ 1.5–2 days): state class on the row, one overlay, one plaque component.
- **Feel:** dramatic and "museum"; makes the shelf feel lit and intentional. The plaque is long and wide, so it needs a clear zone under the rail like B.

## Comparison

| | A Nook | B Card tab | C Light + plaque |
|---|---|---|---|
| Distinct from today's hanging note | yes | yes | yes |
| Layout shift | yes (reserve) | none | none |
| Page weight / filter cost | highest (hero cover) | lowest | low |
| New assets | nook surface, hero covers | typewriter font, brass frame | picture-light SVG, plaque |
| Text legibility | best | weakest (monospace) | best |
| Phone behaviour | bottom sheet | bottom sheet | two-tap, compact plaque |
| Implementation | high, 3–5 d | low–medium, ~2 d | low, ~1.5–2 d |
| Risk | row reflow, competes with covers | extra font, tight vertical space | dimming reads as "disabled" if overdone |

## Recommendation
**C (picture-light + engraved plaque)**, with one borrowed idea from B: keep the details off the book (plaque below the rail, nothing moves sideways) but let the plaque use a real index-card layout on phone sheets only. C is the cheapest to build, has the strongest contrast, no layout shift, works with the shared brass/lamp vocabulary already on Home (the lamp on the shelf, the bookplate), and the dimming makes the interaction legible without new chrome. If Tre wants the most distinctive and quiet option and accepts one extra font, **B** is the runner-up. **A** is the most atmospheric but the most expensive and the only one that risks layout shift; I would not build it first.

Caveats: all three are static mockups. Hover, focus, tap and keyboard behaviour is described, not prototyped. The existing hanging bookplate stays in the Home v2 renders until Tre chooses.

---

# MODAL-SPEC — on-click story preview modal (Tre's alternative, Oct 11)

Mockups (in `/workspace/hearthwrite-mockups/out9/`, JPG copies in `assets/home/`): `modal-dusk.png`, `modal-day.png` (1440×900 viewport crops), `shelf-hover-dusk.png` (hover/focus state), `modal-phone-dusk.png` (390@2x bottom sheet). Generator: `design/assets/pipeline/py/build_modal.py` + `render_modal.py` (`./run.sh modal`).

## What it is
Two linked states, nothing else on the shelf changes:
1. **Hover / focus (light, no text):** the book lifts 12 px with a faint lamp glow, a brass picture-light fades up over it, the rest of the row dims to ~50 % (including the shelf lamp's light).
2. **Click / Enter (modal):** the Home scene stays behind, dimmed and blurred (scrim + `backdrop-filter: blur(9px)`). A Room-surface panel (plaster + brass hairline, 22 px radius) holds a **lit ledge** on the left (cover standing on a small wood ledge under a picture-light, rim light on the spine edge, enhanced hero-tier cover) and the **typeset details** on the right: genre / status / age chips, title (Cormorant 62 px), author, rating · chapters · readers · last updated, mood tags, 3–4 line synopsis, and actions: **Read** (or **Continue · Ch. N** when there is progress), **Add to shelf**, **Follow / Following**, **Share**, **View story page →**, and a close ✕ (44 px target).
Deliberately not Quibble's card and not the sideways-expanding card: the book is shown *standing in the room's own light*, not as a flat tile, and the panel is a single calm surface with no cover-colour takeover.

## Existing behaviour and the change
Today (per Tre's note) Hidden Gems opens a modal on laptop (**≥ 721 px**) and **navigates to the story page on phone (≤ 720 px)**. Proposed: keep the modal on ≥ 721 px for **all** shelves (Popular, Hidden Gems, Fresh, and the Library/Explore grids), and on **≤ 720 px open a bottom sheet** instead of navigating. Same content, same component, different container: the sheet shows a small lit niche + cover beside the title, a 4-up stat row, tags, a 3-line clamped synopsis, and a full-width **Read**. The "View story page →" link is the way to the full page. This phone behaviour change (navigation → sheet) is **approved (LOCKED)**; keep a flag so it can fall back to navigation.

## Interaction
- **Open:** click / Enter / Space on a shelf book (books are `<button>`s or `<a role="button">` with `aria-haspopup="dialog"`). Hover/focus state is purely visual and never opens anything. Touch devices skip hover: first tap opens.
- **Close:** ✕, Esc, scrim click, (phone) swipe down on the grabber or sheet header. Browser Back also closes if we push a history state (`#preview=<id>`), so Back never leaves Home unexpectedly.
- **Focus:** on open, focus moves to the dialog heading (`tabindex="-1"`) or the primary action; **focus trap** inside (Tab / Shift+Tab cycle: ✕ → Read → Add to shelf → Follow → Share → View story page); on close focus **returns to the originating book**. Prefer the native `<dialog>` with `showModal()` (gives trap, Esc and inert background for free); polyfill only if needed.
- **Scroll lock:** `overflow:hidden` on `<html>` while open with `scrollbar-gutter: stable` (no layout jump); the sheet scrolls internally if content exceeds the viewport (small phones / large text).
- **Reduced motion:** no lift, no fade, no sheet slide; state changes are instant (the glow/dim remain as static styling). Default motion: 180 ms scrim + panel fade/translate 8 px, sheet slide 240 ms; light-up 160 ms.

## Accessibility
- `role="dialog"` (or `<dialog>`), `aria-modal="true"`, `aria-labelledby` → the title; `aria-describedby` → the synopsis. Close button has a text label ("Close preview"). Chips and tags are plain text; Follow is a toggle button (`aria-pressed`, label changes Follow ↔ Following, the icon is decorative); Share is an icon button with `aria-label`.
- Contrast: all modal text passes AA in Day and Dusk (probe min 4.7:1 Dusk; Day 5.3:1+ for the link, primary text higher). Title and stats are large text. Light-on-dark on the panel is a solid surface, not text over the scene.
- Do not rely on hover for any information. The dim state is decorative; non-focused books remain readable (keep dim ≥ 45–50 % brightness) and still focusable.
- Targets ≥ 44 px (✕ and icon buttons 44–50 px). Announce Follow and Add-to-shelf results through a polite live region.

## Performance
- The modal markup is **rendered on demand** (one per page, content swapped from the book's data; or `<template>` cloned) so the shelf pays nothing until click. Cover in the modal reuses the **hero tier** cover SVG only when opened (~4 KB gzip, ~16 filter refs, on one element); no new raster.
- `backdrop-filter` is the only costly effect: use it on one full-viewport scrim, not per element; provide a flat-colour fallback for `prefers-reduced-transparency` / low-power. Hover state is two cheap class toggles (a transform + a filter on siblings; prefer a single overlay element with a gradient over per-book `filter: brightness()` when the row has many books).
- Synopsis, stats and tags are text from the existing story summary payload; no new endpoint. Preload nothing; prefetch the story-page route on `pointerenter` of "View story page" only.
- Fonts: no new fonts (Cormorant + body + UI already loaded).

## Code reuse notes
- **Existing modal logic:** reuse the Hidden Gems modal's open/close state, data fetch and analytics hooks; replace its markup/CSS with this Room panel and generalise from "Hidden Gems" to any shelf (`data-story-id`, one controller on the shelves container with event delegation).
- **Tokens:** panel, ledge, light and chips use only `--hw-room-*` variables, so all four packs and Day/Dusk/Night recolour for free (checked in the generator; `build_modal.py` has no hex except black shadows).
- **Shared pieces:** `hw_covers.enhanced(... tier="hero")` for the ledge cover; `.rail`/ledge wood from the shelf tokens; brass gradient and picture-light fixture reused from option C; `.btn` (primary CTA) and `.icon-btn` styles from Home.
- **Phone:** same data and component, container swapped by a `matchMedia('(max-width:720px)')` listener; keep the 721 px breakpoint to stay consistent with the current behaviour.

## Where this differs from option C (picture-light + engraved plaque)
| | C | Modal |
|---|---|---|
| Where details appear | on the shelf edge, in place | in a dialog over a dimmed scene |
| Trigger | hover/focus/tap *is* the detail | hover/focus is a light cue only; **click** opens details |
| Info capacity | title, author, genre, 1 stat line, 2 chips | full set: synopsis, 4 stats, tags, 4 actions (Read, Add to shelf, Follow, Share), story-page link |
| Layout risk | needs clear space under the rail | none (overlay) |
| Keyboard / SR | live text, no trap | dialog semantics, focus trap, return focus (more to build, standard pattern) |
| Phone | two-tap plaque | bottom sheet (replaces today's navigate) |
| Cost | ~1.5–2 d | ~3 d (dialog + focus + sheet + history), less if the existing modal is reused |
| Weak point | little room for synopsis; the plaque is dense | one more click than C; blur cost on low-end phones |

**Recommendation (now LOCKED, see banner):** hover/focus state from C (lift, dim, picture-light, no text) + this modal as the detail view; phone = bottom sheet; no first-lines strip; Follow instead of Like. Build order: hover state → modal (desktop) → bottom sheet (phone; keep a flag to fall back to navigation) → wire Follow/Share/Add to shelf to the existing handlers.

**Resolved (Tre, Oct 11):** (1) phone navigate → bottom sheet: **yes**; (2) First lines strip: **no**; (3) Like/Share: **Share exists; the site uses Follow**, so Like is replaced by Follow. No open questions remain for this feature, other than the **[VERIFY]** of the existing follow control.
