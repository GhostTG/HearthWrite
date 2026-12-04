> **Superseded where it conflicts — see [IMPLEMENTATION-PLAN](../IMPLEMENTATION-PLAN.md).**

# Review prompt

Paste after any Room PR. Source: architecture §9.2. Brief path updated to this repo.

Also load `.cursor/rules/Hearthwrite-Room-Design.mdc`. Resolved decisions in §0.2a override stale `[DECISION NEEDED]` lines in §0.2.

---

Review this PR against docs/design/room/HEARTHWRITE-DESIGN-ARCHITECTURE.md: occupancy rule, no raster art, no sideways-expanding card, tokens-only colors, :not scoping, budgets §5.6, a11y §8.7, reduced motion, rollback. Also check §0.2a: all four packs (ember, cinder, midnight, parchment), paper objects only as flat scene objects, pull-and-bookplate shelf reveal, time-of-day default with Lamp override. List violations with file:line and propose minimal fixes. If the PR edits Hearthwrite-Design-Precedence.mdc, confirm it is the approved Phase 0 amendment (ivory by day, evening scheme by time of day, under pack ember) and nothing broader.
