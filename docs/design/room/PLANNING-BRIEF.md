# PLANNING BRIEF for Code N Dev — author the HearthWrite Room implementation plan

> From: Grok Bot (design side) · For: Code N Dev, working locally in Cursor for Tre · Date: Oct 11, 2026
> Self-contained. Nothing here has been pushed. **You write the plan; this brief says what it must contain and how good it has to be.**
> **Run the planning pass on the strongest reasoning model available in Cursor (max / thinking mode), in a fresh chat, with the files in §3 attached** (the handoff bundle `handoff-bundle.zip`, unzipped into the repo's `docs/design/room/` or attached directly). Do not run it on a fast/cheap model: the plan has to hold many interacting constraints (4 packs × time × page atmosphere × legacy CSS precedence) at once. Implementation and review work is routed later by the plan itself.

---

## 1. Objective

Roll the **Room design direction** out across the entire HearthWrite site (WordPress, `kadence-child` theme + React islands in `frontend/`), one reviewable PR at a time, so that: the story page and every other page adopt the new quiet, content-first look; Home keeps its illustrated room scene; four theme packs recolour everything; the flag-off site never changes; and the work is cheap to execute (cloud agents for implementation, the strongest model only where reasoning matters).

**Deliverable of this pass:** `docs/design/room/IMPLEMENTATION-PLAN.md` (plus the Cursor rule/notes files listed in §4.8), reviewed by Tre before any implementation starts.

## 2. Locked decisions (do not reopen; cite them)

| # | Decision (Tre, Oct 11) | Where it is written |
|---|---|---|
| 1 | **Content is the hero.** Chrome is simple and quiet everywhere. Headings are **Cormorant Garamond**. AA contrast (body target 7:1, minimum 4.5:1). | ARCHITECTURE §principles + Oct 11 revision; ROLLOUT §1 |
| 2 | **Atmosphere is decided per page**: `none` / `tint-only` / `scene`. Story page = `none` ("story page does not need it"). **Home keeps its room scene and props** (hourglass small top-right, streak coals, mantel, door, lamp, window, desk, shelves; the shelf reveal is now the **LOCKED** hover/focus light (lift 12 px, row dims, picture-light, no text) + **click preview modal**, phone = bottom sheet, no First-lines strip, **Follow** (not Like) — see `SHELF-DETAIL-OPTIONS.md`; not a sideways-expanding card, and the hanging bookplate is superseded). All proposed levels in ROLLOUT §1a were approved. | ROLLOUT §1a, §10 |
| 3 | **Lighting:** `scene` pages (Home, Login, Library shelf wall, Weekly Prompt desk band) have **Day / Dusk / Night**. All other pages collapse to **Day and Dark**. Lamp control in Settings > Appearance keeps **four options: Auto / Day / Dusk / Night** (helper text: Dusk/Night change the room scenes; other pages use one dark look). | ROLLOUT §10 items 8, 12 |
| 4 | **Four packs from day one** — ember, cinder, midnight, parchment. Packs **recolour the Home scene** through CSS variables (no hex inside scene components). On the story page, ember keeps the full story-tinted background; cinder/midnight/parchment keep their own background and the cover tints **the glow only**. | ROLLOUT §10 items 4, 9 |
| 5 | **Story page** is direction A (quiet editorial): cover left, one story-tinted continuous background, slim right rail; **full hero above all six tabs** (Chapters, Overview, Stats, Reviews, Art, Community); **accent changes per story** (cover-derived, clamped for AA, falls back to pack accent; also in the other packs, clamped against each pack's background); **compact sticky bar** (cover thumb + title + Continue, 64 px) once the hero's action row scrolls away; pinned bottom Continue bar on phone. | STORY-PAGE-SPEC.md |
| 6 | **Art is CSS / SVG / geometric only. No AI-generated or painted imagery.** Blender is allowed **only** for small hero props rendered from geometry (raster, ≤ 40 KB webp, ≤ 640 px, ≤ 1 per page) and **each one needs Tre's approval** (Home v2: the Blender hourglass is **dropped** — pure SVG; the Blender **book stack is approved**, keep an SVG fallback; budget 1 raster prop / 40 KB per page). | ASSET-PIPELINE §1 |
| 7 | **Assets consume only CSS variables** (`--hw-pg-*`, `--hw-room-*`, `--hw-spine-*`, intensity vars). No hex outside the token files; no hex in `islands/`. | ASSET-PIPELINE §4, ROLLOUT §5 |
| 8 | **Data contracts do not change** (AJAX actions, nonces, REST routes, meta keys, shortcodes, JSON-LD). Only additive keys: `hw_cover_palette`, `hw_room_time`, `hw_room_beta`. | ROLLOUT §1 rule 9 |

## 3. Source material to read (in this order)

All paths are inside the handoff bundle (`handoff-bundle/`), originally `/workspace/hearthwrite-design/`.

1. `HEARTHWRITE-DESIGN-ARCHITECTURE.md` — tokens, packs, flag, time-of-day model; read the **Oct 11 principle revision** at the top first.
2. `ROLLOUT-CHECKLIST.md` — **the backbone**: page inventory R1–R36, shared kit S1.1–S1.9, Phase 0 gate G0.1–G0.10, new §3A asset-set gate, Definition of Done (§5), PR-slicing guide (§6), global QA matrix (§7), calendar (§8), review prompt (§9), resolved/open questions (§10).
3. `ASSET-PIPELINE.md` — asset tiers, folder layout, generator commands, token contract, shared filter library, QA gate, per-page workflow with time estimates, asset-set build order.
4. `STORY-PAGE-SPEC.md` — the one fully locked page spec (use it as the model for how a page spec reads).
4a. `SHELF-DETAIL-OPTIONS.md` — **LOCKED** shelf interaction for Home (hover-light + click preview modal, phone bottom sheet, Follow action); read the banner and § MODAL-SPEC.
5. `PAGE-REDESIGN-PLAN.md` — older, heavier per-page ideas; **superseded where it conflicts with 1–4**.
6. Mockups (JPG, same folder tree): `assets/home/home-v2-{day,dusk,night,phone-dusk,packs}.jpg` (Home v2, current), `assets/home/home-day.jpg` (earlier draft), `assets/story-v3A/*` (story locked dark + day drafts, 6 tabs + phone), `assets/pages-*.jpg`, `assets/round2-*.jpg`, `assets/shelf-card-*.jpg` (older concepts; see `assets/README.md` for which are superseded).
7. `assets/pipeline/` — working generators, QA gate, Blender scripts, templates (`ASSET-SET-BRIEF.md`, `PAGE-IMPLEMENTATION-PROMPT.md`, `REVIEW-CHECKLIST.md`) and `run.sh`. Run `./run.sh all` once to see the QA output you will be asking agents to reproduce.
8. In the **repo** (not in the bundle; read them with Cursor): `.cursor/rules/Hearthwrite-Design-Precedence.mdc` (always-on rule), `.cursor/rules/Hearthwrite-Room-Design*` (if present on `develop`), `docs/frontend-catalog.md`, `docs/css-system.md`, `docs/story-page-system.md`, `docs/homepage-architecture.md`, `docs/release-quality-checklist.md`, `docs/design/room/` (anything already landed), `kadence-child/` file tree, `frontend/` (islands, tokens, Storybook), `infra/bin/hw-infra.php`, CI workflows. **Verify every `[VERIFY]` marker in the checklist against the real tree** and list corrections.

## 4. What the plan must contain

Write one self-contained Markdown document. Required sections, in this order:

### 4.1 Objective, locked decisions, non-goals
Short; link back to the docs above. State non-goals explicitly (no new features, no data changes, no AI art, no admin-only surfaces R36).

### 4.2 Repo layout and where things land
- Repo: **GhostTG/HearthWrite**, trunk **`develop`**; `main` only after Tre's phone smoke against live (after the Deploy Droplet runs).
- Docs land in `docs/design/room/` (copy the bundle docs there in the Phase 0 docs slice; link from `docs/design/room/README.md` and `docs/frontend-catalog.md`).
- Built assets land in `theme/assets/room/dist/` [VERIFY actual theme path: `kadence-child/...`]; generator source stays under `design/assets/pipeline/` (or the location you recommend, with justification).
- **Branch policy:** one PR per slice, targeting `develop`. **No long-lived or extra short-lived branches** beyond the transport branch a PR needs. Cloud agents implement (Tre's credit preference); local Cursor chat is for planning/review/fixups.
- Where the WPCode-snippet copies of story PHP may be live in production: say how to confirm which copy is live **before** editing (checklist flags this).

### 4.3 Phases and slices
Use the phase structure of the rollout (Phase 0 gate → Phase 1A shared kit → Phase 1B flagship pages → Phase 2 discovery/library → Phase 3 social/economy → Phase 4 writer tools/account → Phase 5 cleanup). Break every phase into **PR-sized slices**. Seed list (rename, split, merge or reorder as you judge best, but justify changes; **every R/S/G item in the checklist must map to at least one slice**):

- **Phase 0 (gate):** precedence-rule amendment (the **only** slice allowed to edit `Hearthwrite-Design-Precedence.mdc` / Room rule) · docs into repo · fonts self-host (Cormorant Garamond + Lora Italic fallback) · token layer (`--hw-pg-*`, `--hw-room-*`, 4 packs × Day/Dark, scene vars × Day/Dusk/Night) · feature flag + boot (`HW_ROOM_UI`, `?hw_room=`, `data-hw-room/time/scheme`) · time-of-day/scheme provider + Lamp control (Auto/Day/Dusk/Night) + Day/Dark collapse for non-scene pages · cover palette compute (`hw_cover_palette`, hooks, WP-CLI backfill, fixtures) · QA matrix harness (Playwright: pack × time × breakpoint, axe, contrast probe, overflow, baselines) · guard rails (hex lint, `:not()` scoping check) · flag-off baselines + drift check.
- **Phase 1A (shared kit):** asset-pipeline promotion (QA gate in CI, `budgets.json`) · filter/light library + paper objects + icon sprite (Set 1) · controls kit (buttons, chips, tabs, badges, inputs) · cards + cover frame · global nav (+ phone bar, Lamp switch, wallet chip) · footer · overlays · forms · empty/loading/error states · **covers generator ported to PHP with procedural cover tiers** (hero/shelf/thumb, `--cv-*` palette vars; or the publish-time render alternative — recommend one) · spine kit · **scene kit** (split `scene-home` into reusable layers: wall, window+sky, fireplace, bookcase, desk, floor, lamp, hourglass, dust, incense).
- **Phase 1B (flagship):** **Home** (scene, shelves with hover-light + preview modal/bottom sheet (LOCKED), 12 renders, phone scene) · **Story page** (hero + background, six tabs, per-story accent, compact sticky bar, phone pinned bar; split into several slices) · **Reader** · Login/Register/onboarding (scene) · 404/empty/offline.
- **Phase 2:** Explore · Collections hub + archive · Library (shelf-wall scene) · Rankings · Weekly Prompt (desk-band scene).
- **Phase 3:** Communities · Feed · Messages · Notifications · Profile · Jobs · Shop · Wallet · Premium.
- **Phase 4:** Studio shell + tabs · Story Manager · Create Story · Focus write · Settings/Account (Appearance) · Guidebook/Help · Suggestions · Launch/marketing · emails (only if verified in scope).
- **Phase 5:** flip default, delete legacy CSS, merge docs, retire dead assets.

**For EACH slice give exactly these fields** (a table or consistent block; machine-readable enough that an agent can be handed one slice verbatim):

| Field | Requirement |
|---|---|
| ID + name | stable ID (e.g. `P0-03`), matches checklist IDs where applicable |
| Goal | one sentence, outcome not activity |
| Files / areas | concrete paths (verified against the tree) and the CSS/PHP/JS layers touched; call out `*.min.*` regeneration (`npm run minify:theme`) |
| Inputs | links to mockup/spec/asset set/token contract it consumes |
| Acceptance criteria | testable, observable; include atmosphere level, tokens-only, flag-off zero diff, a11y numbers |
| Tests / screenshots required | which matrix tier (5 for non-scene, 12 for scene), breakpoints, probes, Storybook, unit tests; where the evidence is attached |
| Dependencies | slice IDs that must be merged first; parallelisable slices flagged |
| Estimate | S ≤ 1 d · M 2–4 d · L 1–2 w · XL 2+ w (as in the checklist) **and** expected agent runs + human touch points |
| Runner | which routing tier/place (see §4.4) |
| Risk notes | legacy rule conflicts, cache, WPCode copy, mobile quirks |

**Sizing rule:** a slice is one PR that one cloud agent run can finish with ≤ 2 fix rounds, reviewable in under ~30 minutes. If it isn't, split it. XL items (Home, Studio shell, Story Manager) must be split into several slices. Order within a phase must respect dependencies and the checklist's rollout order; page PRs must not start before Phase 0 and the shared-kit slices they depend on are merged and Tre-approved.

### 4.4 Model routing table (by TIER, not by vendor model name)
Define three tiers abstractly so Tre can map them to whatever models are current:

- **Tier A — frontier reasoning** (strongest model, max/thinking mode): slow, expensive, best at multi-constraint reasoning.
- **Tier B — strong coding** (strong mid/top coding model): reliable multi-file implementation, follows specs.
- **Tier C — fast/cheap** (small/fast model): mechanical edits, formatting, lint fixes, summaries.

Produce a table with **one row per job type**: architecture/planning · spec amendments (incl. precedence rule) · PHP/WordPress server work (flag, boot, palette compute, cover generator port, WPCode check) · CSS/SVG implementation per page · scene/asset generation scripts (Python, Blender, SVG filters) · QA harness/tests (Playwright, axe, contrast probe, baselines) · visual verification & review (screenshot vs mockup) · docs/tracker upkeep · release/rollback steps. Columns: **recommended tier · where it runs** (Cursor cloud agent / local Cursor chat / Grok Bot / Code N Dev) · **why** · **cost-control tip** · **escalation trigger** (when to retry on a stronger tier).

Also include:
- **Review loop:** implementer (cloud agent, Tier B) → verifier (runs the matrix, attaches screenshots, fills the checklist; may be Tier B/C with screenshots or Grok Bot) → reviewer (Tier A, reads the diff against spec + ROLLOUT §1/§5 using the §9 review prompt; **only the diff + checklist + screenshots**, not the whole repo) → Tre smokes. Define the **stop rule** (max 2 fix rounds per tier, then escalate one tier; two escalations ⇒ stop and ask Tre) and what counts as an automatic fail (scenery beyond the page's level, hex outside tokens, flag-off diff, data-contract change, contrast < 4.5, budget breach).
- **Cost controls:** attach only the slice's inputs; reuse the per-slice prompt template; cache rule files in `.cursor/rules` rather than re-pasting docs; batch pattern-derived pages; run Tier A once per phase for plan/precedence/review of risky slices; pre-compute screenshots locally to avoid agent loops; cap agent turns; prefer deterministic scripts (`./run.sh qa`, Playwright) over model judgement.
- State assumptions about which tasks Grok Bot (mockups, specs, asset generators, QA runs, screenshot review) can take off Cursor.

### 4.5 Ready-to-paste Cursor prompts
Include (a) a **master orchestrator prompt** (how to pick the next slice from the plan's tracker, which docs to load, how to hand it to a cloud agent, how to record evidence, when to stop and ask Tre) and (b) a **per-slice prompt template** built from `assets/pipeline/templates/PAGE-IMPLEMENTATION-PROMPT.md` (fill-in fields: slice ID, branch/PR transport, atmosphere level, inputs, acceptance, evidence, definition of done). Both must be pasteable without editing except the marked fields.

### 4.6 Verification protocol
Specify per slice and per phase: screenshots per **pack × time × breakpoint** (non-scene pages: 4 packs + ember Day/Dark = 5 looks; scene pages: ember Day/Dusk/Night + 3 dark packs = 12 renders; breakpoints 360/390/768/1024/1440), contrast probe over glow areas, axe 0 serious/critical, horizontal overflow at 360/390, keyboard walk, reduced-motion/transparency/save-data fallbacks, flag-off zero-diff baselines, asset QA (`./run.sh qa`: size, filter refs, DOM nodes ≤ 5 000, filtered elements ≤ 200, no hex, raster budget), Lighthouse mobile ≥ 80 and ≤ 5 points worse than legacy, CLS ≤ 0.05 regression, cosmetics regression (frames/badges/username effects), data-contract diff. Say who runs what and where evidence is stored in the PR.

### 4.7 Definition of done, release / rollout, rollback
- Page DoD = ROLLOUT §5 + the page's own list; phase DoD = all its slices Smoked.
- **Release strategy:** everything ships behind the `hw-room` flag (global + per-surface + per-user beta); merge to `develop`; Deploy Droplet to the live dev/staging target [VERIFY exact name]; **Tre smokes on his phone against live**; only then `main`. Define the flag ramp (admins → beta users → all), the criteria for each step and who flips it.
- **Rollback:** flag off (instant, no deploy) → revert the slice PR → restore from the flag-off baseline; cache-bust rules; what to do if a minified bundle was regenerated by the slice; how to recover from a bad Phase 5 deletion.

### 4.8 Cursor rules and notes files to create
List exact files and their content outline, at least: `.cursor/rules/Hearthwrite-Room-Rollout.mdc` (how to work a slice, links to the plan, flag-off rule), `.cursor/rules/Hearthwrite-Room-Assets.mdc` (tokens-only, tiers, budgets, no AI art, Blender approval), `.cursor/rules/Hearthwrite-Room-Verification.mdc` (matrix, evidence), `docs/design/room/README.md` (index + status tracker), `docs/design/room/IMPLEMENTATION-PLAN.md`, `docs/design/room/PROGRESS.md` (tracker the orchestrator updates). **Do not modify the always-on precedence rule outside the Phase 0 precedence slice**; the new rules must say they are scoped (globs) so they do not conflict with it.

### 4.9 Risks, assumptions, open items
At least: legacy CSS precedence/specificity fights; `*.min.*` merge conflicts (two conflicted last time and were rebuilt with `npm run minify:theme`); WPCode snippet drift vs repo files; `color-mix()` floor Safari 16.2+/Firefox 113+ accepted by Tre with no fallback (only Chrome verified here; test one older Safari); Home render cost (4 734 DOM nodes / 178 filtered elements vs budgets 5 000 / 200; needs a real-device test); contrast margins are thin (4.68–4.85 vs 4.5); cover generator exists only in Python today (PHP port decided); only Story has a locked mockup (others need mockups before their slices); credit/cost; Tre's availability for phone smokes; anything you find in the tree that contradicts the docs. Label each as risk / assumption / open item with an owner.

## 5. Constraints (hard)

1. **No AI-generated or painted art.** Procedural SVG/CSS/geometric only; Blender hero props only with Tre's per-prop approval, under budget, with SVG fallback.
2. **`develop` is the trunk.** One PR per slice. No extra long-lived or short-lived branches beyond the transport branch a PR needs.
3. **Cloud agents are preferred for implementation** (Tre's credit preference); use the strongest model only where reasoning matters (this planning pass, risky reviews).
4. **Do not edit the always-on precedence rule** (`.cursor/rules/Hearthwrite-Design-Precedence.mdc`) or the Room rule except in the Phase 0 precedence-amendment slice.
5. **Flag-off must be pixel-identical.** Legacy rules that conflict are scoped with `:not(.hw-room)` (or page class) in the **same PR**.
6. No hex outside token/pack files; no hex in `islands/`; data contracts unchanged; occupancy rule (no fake content) and ad rules stay.
7. Nothing is pushed by design-side tools; **you** (and cloud agents) are the only ones who commit. Do not merge anything or change shared settings without Tre's go-ahead.
8. Mark every guess as `[VERIFY]` or `[ASSUMPTION]`; do not invent file paths — check the tree.

*Resolved, no longer open (Tre, Oct 11): shelf story details = hover-light + click preview modal; phone bottom sheet replaces navigate; no First-lines strip; Follow replaces Like (Share stays). Only verify the site's existing follow control in the repo.*

## 6. Open items to confirm with Tre (put them in the plan's §4.9 and ask Tre before Phase 1A starts)

*Resolved by Tre, Oct 11 (no longer open; carry them into the plan as decisions): (a) **Blender hourglass dropped** (pure SVG), **book stack approved** with SVG fallback; (b) **cover generator → PHP port**; (c) **`color-mix()` floor Safari 16.2+ / Firefox 113+**, no precomputed fallback, graceful degradation documented in ASSET-PIPELINE §9; (d) **Home shelf rows 2–3 lazy** with the cheaper cover tier.*

1. Which **live target** the Deploy Droplet updates and who may flip the flag; whether staging exists for Lighthouse.
2. Mockups still needed before their slices (Reader, Explore, Collections, Login, Library, Profile, Weekly Prompt, Studio shell, Settings > Appearance, Shop) — Grok Bot can produce them in parallel; confirm priority order.
3. Sign-offs still open (final visual sign-off on the re-rendered Home v2 included): story page Day drafts; compact sticky bar mockup; Home pack-variant proof (now delivered, see `home-v2-packs.jpg`).

## 7. Quality bar for the plan itself (check before showing Tre)

- [ ] Every checklist ID (G0.1–G0.10, S1.1–S1.9, A1–A4, R1–R36, C1–C4) maps to ≥ 1 slice; no slice has an unmapped dependency; no dependency cycles.
- [ ] Each slice has all ten fields of §4.3 and fits the sizing rule; XL items are split.
- [ ] The first 10 slices are **fully detailed** (file-level); later phases may be less detailed but must carry the same fields.
- [ ] Routing table covers every job type with tier, place, rationale, cost tip and escalation trigger; **no vendor model names hard-coded** (a short "example mapping" appendix is fine and marked as perishable).
- [ ] Prompts are pasteable; rule files listed with outlines; precedence-rule edit isolated to its slice.
- [ ] Verification protocol and rollback are concrete (commands, thresholds, owners).
- [ ] All `[VERIFY]` items resolved or listed; contradictions between docs and the tree are listed.
- [ ] A one-page **"first week" schedule** and a progress tracker table (one row per slice) at the end.
- [ ] Length: as long as needed to be unambiguous, but front-load a 1-page executive summary and the slice index.

## 8. Ready-to-paste planning-pass prompt (use on the strongest reasoning model, new chat)

```
You are the lead planner for the HearthWrite "Room" redesign rollout (repo GhostTG/HearthWrite, trunk `develop`).
Read, in order: PLANNING-BRIEF.md, SHELF-DETAIL-OPTIONS.md (banner + MODAL-SPEC), HEARTHWRITE-DESIGN-ARCHITECTURE.md (Oct 11 revision first), ROLLOUT-CHECKLIST.md, ASSET-PIPELINE.md, STORY-PAGE-SPEC.md, PAGE-REDESIGN-PLAN.md (superseded where it conflicts), the mockups listed in the brief, and assets/pipeline/. Then inspect the real repo tree (.cursor/rules, docs/, kadence-child/, frontend/, infra/, CI) and resolve every [VERIFY] marker.
Produce docs/design/room/IMPLEMENTATION-PLAN.md exactly as specified in PLANNING-BRIEF.md §4 and satisfying the quality bar in §7. Obey the hard constraints in §5 (no AI art; develop trunk; one PR per slice; no extra branches; cloud agents preferred; do not edit the precedence rule outside the Phase 0 slice).
Think carefully about dependency order, slice sizing, legacy-CSS precedence risks and cost. Where a decision belongs to Tre, list it as an open item instead of deciding. Output the plan as a single Markdown file plus the list of Cursor rule/notes files with outlines. Do not implement anything and do not push.
```
