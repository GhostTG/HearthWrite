# Handoff to Code N Dev (1 page)

**Why you're getting this:** Tre wants you to author the implementation plan for the HearthWrite *Room* redesign using the **strongest reasoning model in Cursor**, then route the work to cheaper models/cloud agents. Design side (Grok Bot) has finished the direction, mockups, specs, rollout checklist and asset pipeline. Nothing has been pushed.

**Start here:** `PLANNING-BRIEF.md` (what to produce, the quality bar, constraints, open items, and a ready-to-paste planning prompt).

## What to create locally, in this order
1. Unzip `handoff-bundle.zip` (or use `handoff-bundle/`) into the repo at `docs/design/room/` (on a PR branch targeting `develop`; docs-only first).
2. Run the planning pass (brief §8 prompt) on the strongest model, new chat, bundle attached → `docs/design/room/IMPLEMENTATION-PLAN.md`.
3. Create the rule/notes files the plan lists (expected: `.cursor/rules/Hearthwrite-Room-Rollout.mdc`, `…-Assets.mdc`, `…-Verification.mdc`, `docs/design/room/README.md`, `PROGRESS.md`).
4. Show Tre the plan + open items; only then start Phase 0 slices (cloud agents, one PR each).

## Files to import (inside the bundle)
| Path | What |
|---|---|
| `PLANNING-BRIEF.md`, `HANDOFF-TO-CODE-N-DEV.md` | this handoff |
| `HEARTHWRITE-DESIGN-ARCHITECTURE.md` | tokens, packs, flag; Oct 11 principle revision |
| `ROLLOUT-CHECKLIST.md` | page inventory R1–R36, Phase 0 gate, §3A asset gate, DoD, QA matrix |
| `ASSET-PIPELINE.md` | asset tiers, generators, budgets, QA gate, build order |
| `STORY-PAGE-SPEC.md` | locked story page spec |
| `SHELF-DETAIL-OPTIONS.md` | **LOCKED** Home shelf interaction (hover-light + preview modal, phone bottom sheet, no first lines, Follow not Like) |
| `PAGE-REDESIGN-PLAN.md` | older per-page ideas (superseded where they conflict) |
| `assets/home/home-v2-*.jpg` | Home v2 day/dusk/night/phone/packs (current) · `home-day.jpg` earlier draft |
| `assets/story-v3A/*.jpg` | story page A, dark + day drafts, six tabs + phone |
| `assets/*.jpg`, `assets/README.md`, `assets/snippets/` | older concepts + CSS/SVG snippets |
| `assets/pipeline/` | generators, Blender scripts, QA gate, templates, `run.sh`. **Moved** in P0-09 to `design/assets/pipeline/` (this row is the Oct 11 bundle path). Tokens, budget and dist run on Python 3.10+; Blender stays environment-only. |

## Confirm with Tre
*(Resolved Oct 11, not open: shelf details = hover-light + click modal; phone bottom sheet; no first lines; Follow replaces Like. Just verify the site's existing follow control in the repo.)*
*Resolved by Tre, Oct 11: Blender hourglass dropped (pure SVG), book stack approved with SVG fallback; cover generator → PHP port; `color-mix()` floor Safari 16.2+/Firefox 113+ (no fallback); Home shelf rows 2–3 lazy with the cheaper cover tier.*

Still open: live target for the Deploy Droplet and who flips the flag; priority order for the missing mockups (Reader, Explore, Collections, Login, Library, Profile, Weekly Prompt…).

## Do NOT
- Use or generate AI/painted art (CSS/SVG/geometric only; Blender hero props only with Tre's per-prop approval).
- Create extra branches (develop is trunk; one PR per slice; a transport branch only where a PR needs one).
- Edit `.cursor/rules/Hearthwrite-Design-Precedence.mdc` or the Room rule outside the Phase 0 precedence-amendment slice.
- Change data contracts (AJAX actions, nonces, REST routes, meta keys, shortcodes) or let flag-off pages change visually.
- Put hex outside token files, or add scenery beyond a page's Atmosphere level.
- Push, merge or flip flags without Tre's go-ahead.
