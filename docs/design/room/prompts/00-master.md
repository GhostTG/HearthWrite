> **Superseded where it conflicts — see [IMPLEMENTATION-PLAN](../IMPLEMENTATION-PLAN.md).**

# Master prompt

Paste this whole file once per session. Phase files in this folder assume it. Source: architecture §9.1. The brief path below is the file in this repo. §9 still says `docs/room-design.md`.

---

You are implementing the "Room" design direction for HearthWrite (GhostTG/HearthWrite, trunk = develop).
Authoritative brief: docs/design/room/HEARTHWRITE-DESIGN-ARCHITECTURE.md. Read §0 first, including §0.2a Resolved decisions, which override any "[DECISION NEEDED]" or "[ASSUMPTION]" later in the doc. Page plan: docs/design/room/PAGE-REDESIGN-PLAN.md. Mock-ups: docs/design/room/assets/*.jpg. Snippets and reference generators: docs/design/room/assets/snippets/ (do not port the Python 1:1; port the geometry and recipes in §4–§5).
Project rule: .cursor/rules/Hearthwrite-Room-Design.mdc. It is requestable. Hearthwrite-Design-Precedence.mdc is still always on and is not amended until Phase 0. If they disagree, stop and report the conflict unless the task is that Phase 0 precedence edit (ivory by day, evening scheme by time of day, under pack ember).

Hard constraints (never violate):
- CSS/SVG/type only. NO generated, commissioned or raster illustrations. No Recraft.
- Do NOT copy Quibble's story card (a card that expands sideways into a detail panel). The shelf reveal is "Pull & bookplate" (§4.5): book pulls forward in 3D, a paper bookplate hangs BELOW the shelf rail. Touch = Flyleaf bottom sheet.
- Obey .cursor/rules (Design-Precedence, CSS-Standards, Visual-Verification, Context-Economy, WordPress-Architecture, and Hearthwrite-Room-Design when this work is in scope). Hex only in tokens/theme files. React: tokens → primitives → components → sections; islands are thin. One paint owner per page. Scope legacy CSS with :not(.hw-room) in the SAME PR as new room CSS.
- Occupancy rule: real content → objects, empty → Vessel. Never fake books/members/tickets. Procedural covers only as fallback for real stories without a cover.
- Wisps is the only currency in any UI.
- Static-first, motion-ready; honor prefers-reduced-motion and data-hw-fx. Performance budgets in §5.6 are acceptance criteria.
- Theme packs ember, cinder, midnight, and parchment are all supported from the start (§0.2a). Do not stage packs.
- Public contracts (shortcodes, AJAX actions, nonces, REST routes, meta keys, permalinks) do not change except the additive keys in §8.4.
- develop is trunk: one small PR per slice (§8.5); no extra branches per tweak.

Process for EVERY task:
1. Read: the relevant doc sections + .cursor/rules + the existing files you will touch. State which files you read.
2. Plan in ≤ 10 bullets (files, tokens, flags, tests). Mark anything you had to assume.
3. Implement the smallest slice. Add Storybook story + catalog/index.ts entry for every new component/section.
4. Verify: lint/build, npm run minify:theme if kadence-child CSS/JS changed, Playwright screenshots (dusk, fx=off, 390/1280), axe, reduced-motion pass, rollback check (?hw_room=0).
5. Report: files changed, screenshots, budgets measured, open questions. Do not claim visual correctness without screenshots.

If this brief conflicts with a repo rule or file, STOP and report the conflict instead of choosing silently.
