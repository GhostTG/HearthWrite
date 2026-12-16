> **Superseded where it conflicts — see [IMPLEMENTATION-PLAN](../IMPLEMENTATION-PLAN.md).**

# Phase 0 — Foundations

Paste this file's header plus ONE slice. Do not combine slices into one PR. Architecture §8.3 exit criteria and §8.5 rows P0-2 through P0-7. §9.2 is the source of the four slices below. There is no §9 prompt for §8.5 P0-3 (Settings Lamp + Effects); that row is called out at the bottom.

Also load `docs/design/room/prompts/00-master.md` and `.cursor/rules/Hearthwrite-Room-Design.mdc`.
Read: §0 (including §0.2a), §2, §3.3, §3.4, §4.1, §4.2, §4.5, §4.14, §4.15, §5.6, §8.3–§8.6.
Brief: `docs/design/room/HEARTHWRITE-DESIGN-ARCHITECTURE.md`. Snippets: `docs/design/room/assets/snippets/`.

Phase exit (§8.3): Storybook shows every component in 3 times × 4 packs; visual baselines committed; flag off means zero diff on live pages. Packs are ember, cinder, midnight, parchment (§0.2a). The Phase 0 precedence amendment (ivory by day, evening scheme by time of day, under pack ember) is its own edit to `Hearthwrite-Design-Precedence.mdc` and was not done in the handoff PR.

Hard constraints if the master prompt is not in the session: CSS/SVG/type only; no generated art; shelf reveal is pull and bookplate, not Quibble's sideways card; hex only in token/theme files; occupancy (no fake books); Wisps only; flag off changes nothing visible; one small PR.

---

## Slice P0-A — tokens + flag + time/fx boot (§9.2, PR P0-2)

Implement PR P0-2 from docs/design/room/HEARTHWRITE-DESIGN-ARCHITECTURE.md §8.5.
1) Create frontend/src/tokens/room.css from docs/design/room/assets/snippets/room.tokens.css (verbatim values), import it in tokens/index.css, add a row to docs/frontend-catalog.md token groups.
2) Create wp-content/themes/kadence-child/CSS/HearthWriteRoomTokens.css (mirror) enqueued after kchw-hw-controls only when hw_room_ui_enabled().
3) Create PHP/HearthWriteRoom.php: hw_room_ui_enabled() following hw_react_flag_enabled() (QA ?hw_room=1|0 for admins or WP_DEBUG logged-in; const HW_ROOM_UI; filter), hw_room_time_pref(), language_attributes filter stamping data-hw-room, data-hw-time (from cookie hw_room_time or 'dusk'), data-hw-fx='full'. Mirror how HearthWriteUiTheme.php stamps data-hw-theme (read it first). Add an inline <head> script that resolves auto time from the browser clock and the auto fx tier (§3.3, §5.6) before first paint.
4) body_class 'hw-room' when enabled. Register user meta hw_room_time (auto|day|dusk|night) with sanitize.
5) Tests: PHPUnit for sanitize + flag precedence; Playwright asserts html attributes with ?hw_room=1 and absence with ?hw_room=0 on /, /explore/, a story, a chapter.
Do not change any visible styling. Flag off must produce byte-identical HTML except nothing.
Resolved decisions §0.2a apply: all four packs get adapters in this foundations work (do not stage packs). Time of day is the default scheme; light/dark override is the Lamp control. Do not edit Hearthwrite-Design-Precedence.mdc in this slice unless the task is explicitly that Phase 0 amendment.

---

## Slice P0-B — covers + Book + Shelf + ShelfReveal + Flyleaf (§9.2, PRs P0-4 and P0-5)

Implement PRs P0-4 and P0-5 as two separate PRs, not one. Port docs/design/room/assets/snippets/reference/covers.py to TypeScript under frontend/src/visual/covers/ with the contract in §4.2 (deriveCoverSpec, renderCoverSvg, 12 kinds, unique uid, escape text). Then build Book.tsx (extends StoryCover; real-cover <img> path and procedural path), ShelfRow.tsx (alcove + rail + roving tabindex per §4.5), ShelfReveal (Pull & bookplate: CSS from docs/design/room/assets/snippets/book3d-pull.css and bookplate.css; hover-capable pointers only), FlyleafSheet.tsx using phone/PhoneSheet. Provide Storybook stories: 12 kinds × 3 palettes, shelf (rest/hover/focus/pressed forced via args), reduced-motion story, coarse-pointer story. Add vitest for deriveCoverSpec determinism and id uniqueness, and an axe test for ShelfRow.
Acceptance: §4.2 and §4.5 accept lists; zero CLS on reveal. Do not copy Quibble's sideways-expanding card. Concept B is not adopted.

---

## Slice P0-C — chrome (§9.2, PR P0-6)

Implement PR P0-6: room skin for global nav (PHP) and mantel footer + EmptyState (React + PHP partial). Follow §4.1, §4.14, §4.15. Reader must hide the site nav (single chrome owner). Provide solid fallback for no backdrop-filter / fx=off. Update HearthWriteGlobalNav.css/.js and run npm run minify:theme. Paper notes and bookplates are flat scene objects (§0.2a); do not introduce torn parchment or wax-seal chrome.

---

## Slice P0-D — harness (§9.2, PR P0-7)

Implement PR P0-7: Playwright visual + perf harness in infra/browser/tests (room-visual.spec.js): URL matrix, ?hw_room=1&hw_room_time=...&hw_fx=off, deterministic fonts, 0.2% diff, budgets script (DOM nodes, filter count, JS size). Document how to update baselines. Include the §0.2a pack × time × 6 key pages contrast matrix (4 × 3 × 6) in the harness plan even if the weekly run is not every PR (§8.6).

---

## Not extracted from §9 — Settings Lamp (PR P0-3)

§8.5 P0-3 is "Settings: Lamp + Effects" (Appearance panel controls, nav switch generalization). §9 has no prompt for it. When you reach it, keep the master constraints and implement only that §8.5 row. Lamp values are auto | day | dusk | night (§3.3, §0.2a). Do not fold it into P0-A.
