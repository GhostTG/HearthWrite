> **Superseded where it conflicts — see [IMPLEMENTATION-PLAN](../IMPLEMENTATION-PLAN.md).**

# Phase 3 — Social and economy

Paste this file once per page. One PR per page (§8.5, §9.2 "P2 / P3 / P4 pages"). Architecture §8.3. Cosmetics regression suite stays green (§8.6).

Also load `docs/design/room/prompts/00-master.md` and `.cursor/rules/Hearthwrite-Room-Design.mdc`.
Read: §0.2a, §3.4, §4, §6 for the page you are building, §8.4–§8.6.
Brief: `docs/design/room/HEARTHWRITE-DESIGN-ARCHITECTURE.md`. Page plan: `docs/design/room/PAGE-REDESIGN-PLAN.md`.

Pages in this phase:

- Jobs Board (the notice board) — §6 Jobs Board. Tickets. Wisps only.
- Community, messages, notifications (the common hall) — §6 Community.
- Profile (your hearth) — §6 Profile. Cosmetic frames, badges, and username effects keep rendering inside notes and plaques (§3.4).
- Shop / cosmetics — §6 Shop / cosmetics. Wisps only. No new currency.
- Guidebook / Support — §6 Support / Guidebook.

Hard constraints if the master prompt is not in the session: CSS/SVG/type only; no generated art; no sideways-expanding card; tokens-only colors; occupancy; Wisps only; data contracts unchanged except the additive keys in §8.4; `:not` scoping in the same PR.

---

Implement the page <NAME> from §6 using only shared components from §4. Do not introduce a new card style. Provide: layout at 390/768/1280/1440, light behavior for day/dusk/night, empty states, acceptance checks from §6, screenshots. Keep data contracts unchanged. One PR.

Replace <NAME> with one of: Jobs Board, Community, Profile, Shop, Guidebook.
