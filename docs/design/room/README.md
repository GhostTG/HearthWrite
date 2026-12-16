# The Room — design and rollout docs

> [!WARNING]
> **Retired 2026-12-14.** The Room code was removed (Wave 1C, Tre-approved): `HearthWriteRoom*.php`, `HearthWriteRoom*.css`, `assets/room/`, `frontend/src/**/room/`, `lib/roomUi.ts`, `check-room-guards.mjs`, the Room unit tests and the `room-*` Playwright matrix. Clay is the only visual system. Everything below is historical.

The Room is the Oct 11 HearthWrite redesign. It ships behind a flag, one small PR per slice. With the flag off, nothing changes for anyone.

**Status (2026-10-12):** O1, D1, D2, D5 and D6 are accepted. O2, O3, D3 and D4 stay open. Live status is in [PROGRESS.md](PROGRESS.md).

## Start here

- **Tre:**
  1. Read [IMPLEMENTATION-PLAN.md](IMPLEMENTATION-PLAN.md) §0 (one page).
  2. Read §9.1–§9.2 (open items and decisions).
  3. O1, D1, D2, D5 and D6 were accepted on 2026-10-12. O2, O3, D3 and D4 are still open.
- **Orchestrator:** paste plan §5.1 into a new chat. It reads PROGRESS.md and picks the next ready slice.
- **Agent working one slice:** read only that slice's block in plan §3 and the inputs it lists. The Room rules below attach automatically by glob, or you can @-mention them.

## Phase status

| Phase | Slices | Status | Gate |
|---|---|---|---|
| Planning | — | Draft ready for Tre | plan reviewed |
| 0 Foundations | 16 | P0-02 in progress | G-P0 |
| 1A Shared kit and asset sets | 16 | Not started | G-P1A |
| 1B Flagship pages (story, reader, home, auth, 404) | 19 | Not started | G-P1B |
| 2 Discovery and library | 9 | Not started | G-P2 |
| 3 Social and economy | 11 | Not started | G-P3 |
| 4 Writer tools and utility pages | 21 | Not started | G-P4 |
| 5 Default-on and cleanup | 13 | Not started | G-P5 |

The orchestrator updates this table when a phase gate is signed off in PROGRESS.md.

### Pages

A page is **Done** when all of its slices are merged and Tre has smoked it on a real phone on live (plan §7.1).

| Page | Slices | Done |
|---|---|---|
| Story (R1) | P1B-01 … P1B-08 | — |
| Reader (R2) | P1B-09, P1B-10 | — |
| Home (R3) | P1B-11 … P1B-15 | — |
| Auth and onboarding (R4) | P1B-16, P1B-17 | — |
| 404 (R5) | P1B-18 | — |
| Explore (R6) | P2-01, P2-02 | — |
| Collections and archive (R7, R8, R10) | P2-03 … P2-05 | — |
| Library (R9) | P2-06, P2-07 | — |
| Weekly Prompt (R11) | P2-08, P2-09 | — |
| Communities, feed, messages, notifications (R12–R15) | P3-01 … P3-05 | — |
| Profile (R16) | P3-06, P3-07 | — |
| Jobs Board, Shop, Wallet, Premium (R17–R20) | P3-08 … P3-11 | — |
| Studio (R21–R27) | P4-01 … P4-10 | — |
| Story Manager and Focus (R28, R29) | P4-11 … P4-15 | — |
| Settings, Guidebook, Suggestions, Launch, Legal (R30–R34) | P4-16 … P4-20 | — |
| Emails and admin, verify only (R35, R36) | P4-21 | — |

## Document index

**Status meanings:**
- **Current:** follow it.
- **Reference:** background; follow it only where a Current doc points to it.
- **Superseded:** don't follow it where it conflicts with a Current doc.

| Document | What it is | Status |
|---|---|---|
| [IMPLEMENTATION-PLAN.md](IMPLEMENTATION-PLAN.md) | Order of work: 105 slices, routing, prompts, verification, release, rollback, risks, contradictions | **Current** |
| [PROGRESS.md](PROGRESS.md) | Live tracker: slice status, environment, decisions, open items, run and smoke logs | **Current** |
| [STORY-PAGE-SPEC.md](STORY-PAGE-SPEC.md) | Story page (R1) spec, matching the v3A mockups | **Current**. P0-02 corrected the names in plan §9.5 #9, #11 and #12. |
| [SHELF-DETAIL-OPTIONS.md](SHELF-DETAIL-OPTIONS.md) | Shelf interaction: hover-light plus a click preview modal | **Current** (locked) |
| [ROLLOUT-CHECKLIST.md](ROLLOUT-CHECKLIST.md) | Checklist IDs (G0, S1, A, R, C), per-page "what changes", the DoD in §5 | **Current**. The plan maps every ID to slices. P0-02 corrected the stale lines (§9.5). |
| [ASSET-PIPELINE.md](ASSET-PIPELINE.md) | Asset tiers T0–T3, budgets, the generator pipeline, `color-mix()` degradation (§9) | **Current**. Raster limit is 1 prop, ≤ 40 KB per page. |
| [HEARTHWRITE-DESIGN-ARCHITECTURE.md](HEARTHWRITE-DESIGN-ARCHITECTURE.md) | Design architecture | **Current** from the Oct 11 revision. Older sections are **Reference**. §5.6 carries the D6 note (accepted 2026-10-12). |
| [HANDOFF-TO-CODE-N-DEV.md](HANDOFF-TO-CODE-N-DEV.md) | The Oct 11 handoff letter and reading order | Reference |
| [PLANNING-BRIEF.md](PLANNING-BRIEF.md) | The brief that produced the plan | Reference |
| [PAGE-REDESIGN-PLAN.md](PAGE-REDESIGN-PLAN.md) | The earlier page-by-page plan | **Superseded** where it conflicts with the plan |
| [prompts/](prompts/) | The earlier per-phase prompts (`00-master`, `phase-0` … `phase-5`, `review`) | **Superseded**. Use plan §5. |
| [design/assets/pipeline/](../../../design/assets/pipeline/) | Python, Blender and shell generators; `budgets.json`; QA scripts | **Current**. Moved from `docs/design/room/assets/pipeline/` in P0-09. Python 3.10 or newer. |
| [design/assets/pipeline/templates/](../../../design/assets/pipeline/templates/) | ASSET-SET-BRIEF, PAGE-IMPLEMENTATION-PROMPT, REVIEW-CHECKLIST | ASSET-SET-BRIEF is Current. PAGE-IMPLEMENTATION-PROMPT is superseded by plan §5.2. REVIEW-CHECKLIST is Current (raster limit corrected). |
| [design/assets/README.md](../../../design/assets/README.md) | Caption table for the mockups, plus the pipeline and set index | **Current** (P0-09). Mockup JPGs stay in [assets/](assets/). |
| [assets/home/](assets/home/) | Home v2 mockups (day, dusk, night, packs, phone, dusk without Blender), modal and hover studies, shelf-detail A/B/C | **Current**. Waiting on Tre's final sign-off (O3). |
| [assets/story-v3A/](assets/story-v3A/) | Story v3A mockups: tabs, day, phone, theme variants | **Current** (locked) |
| `assets/pages-*.jpg` | Early concepts for Collections, Explore, Login and Weekly Prompt, plus a phone Flyleaf sheet | Reference. These are not approved mockups (O2). The Flyleaf sheet is superseded. |
| `assets/round2-*.jpg`, `assets/shelf-card-*.jpg` | Round-2 geometry studies and the Pull & bookplate shelf cards | **Superseded** by the Oct 11 direction |
| [assets/snippets/](assets/snippets/) | CSS and Python reference snippets | Reference. `book3d-pull.css`, `bookplate.css` and `flyleaf.css` are **superseded**. |
| [assets/README.md](assets/README.md), [assets/README-bundle.md](assets/README-bundle.md) | Asset notes | Reference. JPG links restored in P0-02. |

## Rules

| Rule | Scope | Notes |
|---|---|---|
| `.cursor/rules/Hearthwrite-Design-Precedence.mdc` | always on | The brand locks. Only slice P0-01 amends it, with a "Room surfaces" section (plan §8.3). |
| `.cursor/rules/Hearthwrite-Room-Design.mdc` | glob: `frontend/src/**`, theme | The Room direction. Several lines are superseded by the Oct 11 decisions; P0-01 edits them (plan §8.3). **Until then, its Phase 0 note binds.** |
| `.cursor/rules/Hearthwrite-Room-Rollout.mdc` | glob: Room docs and code | How to work a slice: scope, the flag-off rule, guards, PR transport, stop rules |
| `.cursor/rules/Hearthwrite-Room-Assets.mdc` | glob: pipeline, `dist/`, visual and token files | Art policy, tiers, budgets, colour only through tokens, the cover port |
| `.cursor/rules/Hearthwrite-Room-Verification.mdc` | glob: `infra/browser/**`, Room CI, PROGRESS.md | Matrix, probes, baselines, evidence, who runs what |

The three Room rules are subordinate to every always-on rule. When a Room rule and an always-on rule disagree, the agent stops and reports the conflict; it doesn't edit either rule.

## Decisions and open items

- **Locked decisions:** plan §1, and PROGRESS.md › Decisions log.
- **Open items from Tre (O1–O3):** plan §9.1.
  - O1: accepted 2026-10-12 — dark launch, flag off, LAN smoke, only Tre flips the flag
  - O2: order of the missing mockups (open)
  - O3: final visual sign-off on Home v2 (open)
- **New decisions (D1–D9):** plan §9.2. D1, D2, D5 and D6 were accepted on 2026-10-12. D3 and D4 stay open. D7–D9 keep their defaults unless Tre objects.
- **Contradictions between the docs and the tree:** plan §9.5 (53 items).

## Working a slice (summary)

The full procedure is in plan §2.3 and §5.

1. The orchestrator picks a **Ready** slice from PROGRESS.md.
2. A cloud agent implements it on `room/<slice-id>-<slug>` and opens a draft PR into `develop`. The prompt is plan §5.2.
3. The verifier runs the matrix and the flag-off baselines on Tre's XAMPP and posts the numbers (plan §5.3).
4. The reviewer checks the diff, the slice block and the evidence (plan §5.4).
5. Tre squash-merges. After the next promote, Tre smokes it on a phone on live with `?hw_room=1`.
