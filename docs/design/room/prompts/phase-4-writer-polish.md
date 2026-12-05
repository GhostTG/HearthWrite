> **Superseded where it conflicts — see [IMPLEMENTATION-PLAN](../IMPLEMENTATION-PLAN.md).**

# Phase 4 — Writer tools and polish

Paste this file once per slice. One PR per page or per cleanup (§8.5). Architecture §8.3. §9.2 supplies the page template. The flag-default and legacy-cleanup work is §8.5 P4-last, which has no separate §9 prompt.

Also load `docs/design/room/prompts/00-master.md` and `.cursor/rules/Hearthwrite-Room-Design.mdc`.
Read: §0.2a, §4, §6 Studio / Story Manager and Settings / Account, §7, §8.3–§8.6.
Brief: `docs/design/room/HEARTHWRITE-DESIGN-ARCHITECTURE.md`.

Slices:

- Studio / Story Manager re-skin — §6 Studio / Story Manager.
- Settings polish — §6 Settings / Account. Lamp and Effects controls already exist from Phase 0; this slice is the room skin, not a second control system.
- Per-story Mood (4b) — optional. §0.2a says it stays a later phase. Skip it unless Tre asks. The reader must keep working without it.
- View Transitions and motion polish — §7. Enhancement only. Fallback is instant navigation.
- P4-last — flip the flag default on, remove legacy CSS, delete `:not` guards, merge the normative parts of this brief into `docs/css-system.md`, `docs/visual-object-system.md`, and `docs/frontend-catalog.md` (§8.5). Do not create a parallel DESIGN_SYSTEM.md.

Hard constraints if the master prompt is not in the session: CSS/SVG/type only; no generated art; no sideways-expanding card; tokens-only colors; occupancy; Wisps only; reduced motion; rollback until the flag actually defaults on.

---

Implement the page <NAME> from §6 using only shared components from §4. Do not introduce a new card style. Provide: layout at 390/768/1280/1440, light behavior for day/dusk/night, empty states, acceptance checks from §6, screenshots. Keep data contracts unchanged. One PR.

Replace <NAME> with one of: Studio, Settings. For P4-last, do not use this page template; follow the P4-last row in §8.5 only.
