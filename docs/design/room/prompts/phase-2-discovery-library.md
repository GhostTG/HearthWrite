> **Superseded where it conflicts — see [IMPLEMENTATION-PLAN](../IMPLEMENTATION-PLAN.md).**

# Phase 2 — Discovery and library

Paste this file once per page. One PR per page (§8.5, §9.2 "P2 / P3 / P4 pages"). Architecture §8.3.

Also load `docs/design/room/prompts/00-master.md` and `.cursor/rules/Hearthwrite-Room-Design.mdc`.
Read: §0.2a, §4, §6 for the page you are building, §8.4–§8.6.
Brief: `docs/design/room/HEARTHWRITE-DESIGN-ARCHITECTURE.md`. Page plan: `docs/design/room/PAGE-REDESIGN-PLAN.md`.

Pages in this phase, in any order after Phase 0, each behind the same flag:

- Explore (the library stacks) — §6 Explore. Mock-up: `docs/design/room/assets/pages-explore.jpg`.
- Collections (the curator's hall) — §6 Collections. Mock-up: `docs/design/room/assets/pages-collections.jpg`.
- Library (your shelves) — §6 Library.
- Weekly Prompt hub/write — §6 Weekly Prompt. Mock-up: `docs/design/room/assets/pages-weekly-prompt.jpg`. The hourglass is a background prop in a reserved column and never sits behind text.

ShelfReveal is the pull-and-bookplate pattern wherever books appear (§4.5). Do not introduce a new card style.

Hard constraints if the master prompt is not in the session: CSS/SVG/type only; no generated art; no sideways-expanding card; tokens-only colors; occupancy; Wisps only; data contracts unchanged; `:not` scoping in the same PR.

---

Implement the page <NAME> from §6 using only shared components from §4. Do not introduce a new card style. Provide: layout at 390/768/1280/1440, light behavior for day/dusk/night, empty states, acceptance checks from §6, screenshots. Keep data contracts unchanged. One PR.

Replace <NAME> with one of: Explore, Collections, Library, Weekly Prompt.
