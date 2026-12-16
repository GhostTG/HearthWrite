> **Superseded where it conflicts — see [IMPLEMENTATION-PLAN](../IMPLEMENTATION-PLAN.md).**

# Phase 1 — Flagship

Paste this file's header plus ONE slice. Architecture §8.3 and §9.2 (P1-A, P1-B). §8.5 rows P1-1 through P1-6.

Also load `docs/design/room/prompts/00-master.md` and `.cursor/rules/Hearthwrite-Room-Design.mdc`.
Read: §0.2a, §3, §4.5, §5, §6 (Home, Story page, Reader, Login / Register, Footer / global nav, Error / empty / 404), §7.2, §8.4–§8.6.
Brief: `docs/design/room/HEARTHWRITE-DESIGN-ARCHITECTURE.md`. Mock-ups: `docs/design/room/assets/`. Reference generators: `docs/design/room/assets/snippets/reference/` (port geometry, not the Python 1:1).

Phase exit (§8.3): Tre phone smoke on hearthwrite.com with `?hw_room=1`; perf budgets met; legacy CSS scoped out. Pages: Home (RoomScene), story page, reader (title page + pill), login/register (door), global nav + mantel footer, empty/404 states.

Hard constraints if the master prompt is not in the session: CSS/SVG/type only; no generated art; pull and bookplate, not Quibble's sideways card; hex only in tokens; occupancy; Wisps only; `:not(.hw-room)` in the same PR; flag off still renders the old page.

---

## Slice P1-A — RoomScene + Home (§9.2, PRs P1-1 and P1-2)

Implement P1-1 and P1-2 as two PRs if the diff will not stay small. Port geo.py/rooms.py parts to frontend/src/visual/room/parts/*.tsx using CSS variables for all colors (§5.2). Source files: docs/design/room/assets/snippets/reference/geo.py and rooms.py. Build RoomScene variants desktop/tablet/phone with the typed anchor table. HomeApp renders RoomHome when the flag is on, else the existing EveningDesk. Overlay HTML objects using percent anchors. Animations per §5.4 (flame CSS, EmberField reuse, lamp breathing), honoring fx tiers. Add Playwright geometry test: no text overlaps hourglass/lamp-hot rects. Keep REST hw/v1/home unchanged. Empty Continue → Vessel (no fake books).
Mock-ups: docs/design/room/assets/round2-home-room-geo.jpg, docs/design/room/assets/round2-home-phone-geo.jpg, docs/design/room/assets/round2-lighting-system-geo.jpg. docs/design/room/assets/round2-home-shelves-geo.jpg still shows the rejected sideways card; shelf reveal reference is docs/design/room/assets/shelf-card-hero.jpg.

---

## Slice P1-B — Story + Reader + Auth (§9.2, PRs P1-3, P1-4, P1-5)

Implement P1-3, P1-4, P1-5 as separate PRs per §6 specs (story, reader, auth). Scope legacy rules with :not(.hw-story-page--room) / :not(.hw-room) in the same PRs. Cover palette: server-side once, cache in post meta hw_cover_palette, clamp contrast. Reader: title page, scroll-up pill, DF X unchanged behavior, one chrome owner. Auth: door scene, progressive enhancement, reduced motion.
Mock-ups: docs/design/room/assets/round2-story-geo-top.jpg, docs/design/room/assets/round2-story-geo-toc.jpg, docs/design/room/assets/round2-reader-geo-opening.jpg, docs/design/room/assets/round2-reader-geo-body.jpg, docs/design/room/assets/pages-login.jpg.
Per-story Mood is not this phase (§0.2a). The reader works without it.

---

## After phone smoke — P1-6

§8.5 P1-6 is bundled fixes from Tre's phone pass. No §9 prompt. Do not start it until that pass exists.
