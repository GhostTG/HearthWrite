# The Room — design handoff

Design brief for the Room direction. It is not shipped product behavior and it does not change theme or React code. The source of truth is [HEARTHWRITE-DESIGN-ARCHITECTURE.md](HEARTHWRITE-DESIGN-ARCHITECTURE.md). The page plan is [PAGE-REDESIGN-PLAN.md](PAGE-REDESIGN-PLAN.md). Mock-ups and the generators that produced them are in [assets/](assets/README.md).

## How to use this in Cursor

1. Open [HEARTHWRITE-DESIGN-ARCHITECTURE.md](HEARTHWRITE-DESIGN-ARCHITECTURE.md) and read §0 before any implementation.
2. @-mention the project rule `Hearthwrite-Room-Design` (`.cursor/rules/Hearthwrite-Room-Design.mdc`). It is requestable and glob-attached. It is not always on.
3. Paste [prompts/00-master.md](prompts/00-master.md) once per session, then paste one phase file from [prompts/](prompts/). Paste one slice inside a phase file. Each slice is one small PR into `develop`.

`Hearthwrite-Design-Precedence.mdc` stays the always-on brand lock until Phase 0 amends it. That amendment is approved and not part of this handoff: ivory by day, evening scheme by time of day, under pack ember. See the note in the Room rule.

## Phases

Status is unchecked until the matching code lands. Exit criteria are in architecture §8.3.

- [ ] **0 — Foundations** — [prompts/phase-0-foundations.md](prompts/phase-0-foundations.md). Flag off in production. Tokens, flag, time/fx boot, Lamp and Effects controls, all four packs, cover/book/shelf/reveal, nav skin, harness.
- [ ] **1 — Flagship** — [prompts/phase-1-flagship.md](prompts/phase-1-flagship.md). Home, story page, reader, login/register, global nav, mantel footer, empty/404.
- [ ] **2 — Discovery and library** — [prompts/phase-2-discovery-library.md](prompts/phase-2-discovery-library.md). Explore, Collections, Library, Weekly Prompt.
- [ ] **3 — Social and economy** — [prompts/phase-3-social-economy.md](prompts/phase-3-social-economy.md). Jobs Board, community/messages/notifications, profile, shop, guidebook/support.
- [ ] **4 — Writer tools and polish** — [prompts/phase-4-writer-polish.md](prompts/phase-4-writer-polish.md). Studio, settings, optional per-story Mood, view transitions, flag default on, legacy cleanup.
- [ ] **5 — Optional** — [prompts/phase-5-optional.md](prompts/phase-5-optional.md). Ambient audio and seasonal rooms. Out of scope for now.

After a PR, [prompts/review.md](prompts/review.md) is the review paste.

## Resolved decisions (Tre, 2026-10-10)

From architecture §0.2a. These override leftover `[DECISION NEEDED]` / `[ASSUMPTION]` lines in §0.2 and the open-decisions paragraph in the page plan.

1. Time of day sets the default scheme (Day = ivory, Dusk/Night = dark). Light/dark override is the Lamp control: Auto / Day / Dusk / Night. Amend `Hearthwrite-Design-Precedence.mdc` in Phase 0.
2. Paper objects (notes, bookplates, catalog cards, tickets) are flat scene objects. The parchment and wax-seal ban still applies to UI chrome.
3. Self-host Cormorant Garamond (2 weights, subset) for italic accents, or fall back to Lora Italic.
4. All four packs (ember, cinder, midnight, parchment) are in Phase 0, with a pack × time × page contrast matrix. Do not stage packs.
5. Per-story Mood stays an optional later phase.

## Open items

- Precedence file is unchanged. Always-on ivory-default guidance and this direction disagree until the Phase 0 amendment.
- Architecture §0.2 and `PAGE-REDESIGN-PLAN.md` still describe items 1–4 as open. §0.2a wins.
- Architecture §8.5 and §9 still say `docs/room-design.md` and `docs/room-design-assets/`. The files live in this folder. The prompts use these paths.
- `[VERIFY]` markers remain (token paths, Safari gradient stops, cover-palette tooling, PHP lint commands). Time-of-day boundaries in §3.3 are still marked as tunable.
- `assets/round2-home-shelves-geo.jpg` still shows the rejected sideways card. Shelf reveal reference is `assets/shelf-card-hero.jpg`.
- Mock-up shelves use invented titles as concept art. Production occupancy still forbids fake books.
