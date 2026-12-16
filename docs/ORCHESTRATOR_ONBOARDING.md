# HearthWrite: Orchestrator Onboarding (for Google Antimatter)

Prepared 2026-12-12 (America/New_York) by Engineering Q&A (Grok Bot) for Tre. Self-contained: you should not need access to Grok Bot, Grok Canvases or Grok memory to start. Everything below was verified on Tre's CachyOS PC and on GitHub (GhostTG/HearthWrite) on 2026-12-12 unless marked **(reported, not verified)** or **(from Tre's earlier decisions)**. If a source disagrees with this file, say so to Tre and ask; do not silently pick one. Companion file: `TRANSITION_READINESS.md` (what must be exported or fixed before the cutover).

---

## 0. Who you work for, and your role

- **Tre** (owner, student at Suffolk Community College, New York, timezone America/New_York). He makes every lock, palette, button, merge-to-main and deploy decision. He prefers clear answers with context and tradeoffs, answers to the question he actually asked (never a status report in place of an answer), and short messages.
- **You (orchestrator):** route work, make decisions inside the locks, relay concise results to Tre. Do not do heavy coding yourself. Batch Tre's mockup feedback into **one note per review round** to the builder instead of many small fix requests.
- **Previous orchestration (Grok Bot):** three bots: *Engineering Q&A* (direction, diagnosis, reviews, specs), *Code N Dev* (feature coding, pushes to develop), *Daily Briefing* (summaries of develop vs beta). Tre's goal is to fold this into one Antimatter orchestrator; keep the ownership split in spirit: **direction/review is separate from build**, and Tre decides locks.
- **Cost pressure is real.** As of 2026-12-12 Tre's weekly Grok Bot usage was at 88.3% (resets Mon 2026-12-14 1:39 AM ET) and Cursor on-demand was at its cap ($55.11/$55) **(reported by Code N Dev)**. Route heavy work to the cheapest engine that fits (section 7).

## 1. The project in one paragraph

HearthWrite is a WordPress web-serial platform (readers, authors, communities, studio, story manager, wallet, guidebook). Stack: WordPress + Parent **Kadence** + **Kadence Child** theme (`kadence-child`, PHP/CSS/JS) + Pods + a **Vite/React** frontend in `frontend/` whose build output goes to the **gitignored** `wp-content/themes/kadence-child/app/`. Repo: https://github.com/GhostTG/HearthWrite (public since 2026-12-01; default branch is **`main`**, see the trap in section 3).

## 2. Where things live (verified 2026-12-12)

### Tre's PC (CachyOS, hostname CachyT, user `tre`; Ryzen 5 3600, 16 GB RAM, RTX 2060 Super 8 GB VRAM)
| Item | Location / state |
|---|---|
| Primary repo checkout | `~/dev/HearthWrite` (since 2026-12-07; **shallow clone**: only 7 commits of history locally; `git fetch --unshallow` if you need blame/history) |
| Local site | http://localhost/WordPressWebsite (301 to trailing slash; Apache 2.4.71, PHP 8.5.13, MariaDB 12.3.4; httpd and mariadb are active and enabled at boot) |
| After pulling develop | `cd frontend && npm run build` (kadence-child/app/ is gitignored, a pull alone does not refresh the UI) |
| Mockup pipeline + logs (**outside git**) | `~/hw-work/` (329 entries, ~11 GB; 31 git worktrees hang off the repo from here). Story Manager mockups: `~/hw-work/sm-mock/` (sources a/b/c/d.html, kit.css, tokens.css, render.mjs, PROGRESS.md, RESULT.md, prompts r3–r7, final frames in `out/`) |
| Design handoff (**outside git**) | `~/hw-design/` (40 MB; `clay-handoff/` and `room/`). Still also in the repo at `docs/design/` until PR #289 merges |
| Setup scripts | `~/dev/hw-setup/setup-stack-and-db.sh`, `fix-httpd-protecthome.sh` |
| Portable stick | `E:\HearthWrite-Portable` (DESKTOP-QMPJ44E) / `D:\HearthWrite-Portable` (T-Dawg_Laptop), synced with `GIT-pull-develop.bat` + `npm run build`, **separate MySQL**. Not inspected today (not reachable from the PC) |
| Locked Story Manager mockups | 25 PNGs in `~/hw-work/sm-mock/out/` (copy also on Grok's box at `/workspace/sm-mock/out/`): 01–04 overview ×4 themes, 05–08 transition, 09–12 Write, 13–16 Map, 17–20 phone 390 dark, 21–24 Timeline ×4, 25 Timeline phone |

### Tool versions on the PC (verified)
git 2.56.1 · gh 2.107.0 (logged in as GhostTG, scopes gist/read:org/repo/workflow) · node v22.23.5 · npm 12.2.3 · php 8.5.13 · composer 2.11.4 · wp-cli 3.0.1 · mariadb 12.3.4 · python 3.14.10 · ollama 0.40.21 (only `qwen3.5:9b`, 6.6 GB) · GitHub Copilot CLI 1.0.125 · Cursor agent CLI `agent` / `cursor-agent` 2026.12.10 (the `cursor` launcher says no IDE installed; use `agent`) · graphify 0.9.128.
Not present: `~/.ssh` (no SSH keys on the PC: see readiness doc), `crontab`, `CLAUDE.md`, `hard/LOCKED.md` (never existed on disk: the locks are in this file).

### Secrets: existence and location only (never copy values)
- `wp-config.php` in the repo root holds local DB credentials; it is gitignored. Per-environment wp-config files stay separate; never overwrite one environment's with another's.
- `COPILOT_GITHUB_TOKEN`: Tre's Copilot token. It is an env var on the Grok Bot box. **Not set in the PC shell** today. Whoever runs Copilot from the PC has to supply it by Tre's own method. Never print it; pass `--secret-env-vars=COPILOT_GITHUB_TOKEN`.
- `gh` credentials live in the PC keyring (`~/.config/gh`). Production SSH/deploy secrets live in GitHub Actions secrets (not inspected).
- Cloudflare account **Weldont.bjones06** (domain hearthwrite.com, email routing for support@hearthwrite.com). Ignore or delete the accidental empty Support@Hearthwrite.com Cloudflare account.

## 3. Branches, merges and the **main** trap

- **`develop`** = integration trunk. CI-green PRs that match a locked spec auto-merge into develop. Anything with a spec deviation, an unlocked design choice, a risky change or a failing check goes to **Tre first**.
- **`main`** = what the hoster deploys. **Never push, merge or touch Deploy / the live DigitalOcean droplet (143.244.175.36, WordPress at `/var/www/hearthwrite`) without Tre's explicit go-ahead.** Deploys are build-in-CI: GitHub Actions `HearthWrite Deploy Droplet` runs on **every push to main**, builds Vite, and SSH-syncs the repo plus `kadence-child/app/`. Never import a local DB dump onto live or the beta DB.
- Rulesets: **Protect Main** (PR required, no force-push, no delete) and **Protect Develop** (no force-push, no delete; no PR required). No CI check is a *required* status check on either.
- **Trap, already sprung once:** the repository default branch is `main`, so GitHub Copilot's coding agent opens PRs against **main**. On 2026-12-11 6:48 PM ET PR **#329** (Copilot, "Complete Story Manager, Index, and Guidebook repairs") was merged into main by GhostTG, which triggered Deploy Droplet (it failed at the smoke step: "Droplet homepage smoke returned HTTP 403"). Always check the PR **base** on any Copilot PR. See the readiness doc for the open decision.
- Promote path (Tre-gated): build on develop → gate with `docs/ops-runbook.md` (`drift --ci`, report, backup) → PR develop into main → deploy main → on the hoster run `hw-infra.php migrate --dry-run` then `--apply` → smoke test. Keep per-env wp-config separate. Closed-beta steps: `docs/closed-beta-promote.md`.
- Bare vs Demo mode: invitees see **bare** (honest emptiness is acceptable; do **not** count pre-launch emptiness—few stories, no users—as a design failure; separate population issues from design and code issues). **demo** is admin-only populated showcase (`hw_demo_state` On/Off). Closed beta uses open `/register/` (Subscriber role).
- Today develop (origin) tip = `701c00c6` (#328, 2026-12-10 10:04 PM ET). develop is 356 commits ahead of main and 2 behind (main has #329 and release commit #120).
- Branch hygiene: 148 local branches, 31 worktrees under `~/hw-work`, 10 stashes. Do not delete any without asking (several are unpushed, see readiness doc).

## 4. Design system (the rules you must enforce)

> **Read this first: three generations of design docs exist and the newest wins.** (1) The Nov-26 *Visual Guidelines* Page (H3 homepage, shelf/plank system) is **stale in places**. (2) The **Clay redesign** (locked 2026-12-01/02, built Dec 2–8 as batches 1–8+, PRs #236–#314) is what is on develop now; its docs are `docs/design/clay-handoff/` (README, IMPLEMENTATION-PLAN, 8 batch briefs, locked shots, reader tokens). (3) The **Story Manager overhaul** (locked 2026-12-08, mockups 01–25) is the newest. When in doubt: newest lock, then ask Tre. The Visual Guidelines Page is exported in `canvas-export/visual-guidelines.txt` as **history/reference**, not as the final word.

### 4.1 Locks that hold across everything
- **Palette:** accent `#b85c3a`; primary buttons use the shine `#c17052` → `#b85c3a` with **white** text; dark-mode links `#cd8a6e`. Colours and button shape/size are **tokens** (`--hw-rp-*` theme tokens, `--hw-btn-*` button tokens in the Guidelines; clay tokens in `frontend/src/tokens/clay.css` etc.): palette and button experiments go in the token files, never on one page. No hex, literal rgb()/rgba() or literal radii in component/page CSS (CI ratchets enforce this: `docs/ci-clay-checks.md`).
- **Fonts, exactly three:** Cormorant Garamond (titles/display), Lora (reading, italic bylines/prose accents), DM Sans (UI). No fourth family.
- **Themes:** official sitewide themes are **Dark and Light only** (Tre, 2026-11-27); a day/night switch with sun/moon SVGs. **Ember and Sepia are reader-only**, except the Story Manager desk/editor, which has all four. The "walnut" clay ground (`--room` / `--hw-rp-bg` / `--h3-bg`) is the shared page ground sitewide (Tre, 2026-12-06).
- **Never:** drawers, cabinets, card catalogues, captions/ledes/kickers/eyebrows/taglines under titles, scenes (hearths, bells, lanterns, illustrated hero scenes), pinned paper, AI-generated art (only if Tre explicitly asks; CSS/SVG by default, story covers are the only images), placeholder covers or invented stats/copy.
- **Gradients:** the old "no gradients, solid fills only" rule is formally *retired* in the design skill but the clay handoff still says "no gradients". Treat as: gradients only on the primary button shine and warm material/light, **never** as a boxed/clipped panel behind content. Tre called a contained cover glow "cheap" (2026-12-10); the accepted treatment is a soft, **unclipped** radial glow plus a soft drop shadow, with no container background, border or outline. Ask before adding any new gradient.
- **Follow, never Like** (Follow symbol is a bookmark icon; chapter likes are the only exception).
- **Explanations live only in the Guidebook.** No helper text in UI. Titles only.
- **No keyboard-shortcut hints anywhere:** no "Ctrl K", no "⌘", no "Esc" hints (Tre, Dec 2026). *Repo gap: see section 9, ShortcutsSheet.tsx still lists them.*
- **Uniformity (locked):** every page uses the shared kit as-is: no page copies, no page-scoped restyles. A new need becomes a **variant in the shared kit**, reviewed and approved by Tre.
- **Dense pages**, built in CSS/SVG; hover overlays stay inside covers; one cover ratio (2:3); reuse the existing Explore story card/hover rather than designing new ones; the hero story card has no hover effect.
- **Redesigns:** first repackage the live page **1:1** (every stat, chart, graphic, control, checked against an inventory of the live code). Cleanup and removals come afterwards, with Tre.
- **Revisions:** change **only what Tre names**; leave the approved layout intact. (Tre rejected Studio v2 for unrequested additions: full-width chart, side bars, tints, sparklines.)
- **Structural inspiration** from other products (Steam, Letterboxd) is fine if composed in HearthWrite's own style.
- **Clay implementation rule (2026-12-06):** copy each page's locked mockup source CSS directly; never reinterpret from screenshots. "Match the locked mockup exactly. Change nothing not in the shot."
- Pre-launch emptiness is not a design failure (see Bare vs Demo).

### 4.2 Mockup delivery rules for Tre
- Default: **desktop 1440, dark only**, each mockup sent as **its own full-size image** (never contact sheets or grids). Never send mobile/390 or light versions unless asked. Exception: Story Manager, where Tre explicitly asked for dark, ember, light, sepia plus phone (done, locked).
- Lightweight mockups that reflect what the stack can really build (HTML/CSS/SVG rendered with Playwright), not heavy pipelines and not image generators.
- Do not send more than one review round of feedback to the builder at a time (batch it).

### 4.3 Design skill: **hearthwrite-design** (folded in; original in `export/skills/`)
- *Workflow:* pull real UI references first (Refero or similar) before inventing anything new; read the Guidelines; for a page change audit against Home in all themes + phone, map sections to shelf arrangements, mock from the kit and tokens, self-review, Tre picks, build brief, build, compare side by side and list mismatches.
- *Locked (Tre only):* layout/visual architecture (H3 structure: sticky header, ≤1 hero plank, full-width shelf sections, ≤1 trio, shared footer), the shelf system and its variants, shared component set, typography, scenes/assets rules, spacing/radius scale for non-buttons, and the rules in section 4.1.
- *Flexible (Tre is experimenting):* theme colour tokens (one file per theme + base) and button tokens (radius, height, padding, border, fill, hover). Offer options as token-value sets for all themes applied sitewide, score each pass/fail against the locks, and say whether it is tokens-only (flexible) or structural (needs Tre). Never change a locked item to make an option work.
- *Retired, do not revive:* warm-ivory default look and "charcoal+cream+ember / Cinder", S1 Deep Flame / D1 Espresso, Nov 5 palette drafts, Pillar Era, Copper Ridge, IBM Plex / Playfair / Source Serif, the "Room" direction (flag variants, paper objects, raster props), fixed 48px buttons, Hearth Wash watercolour, "no gradients, solid fills only".
- *Anti-patterns:* page-specific copies of shared parts, hard-coded colours/radii, a second shelf system, kickers/taglines under titles, Like/heart wording, drawers or catalogues, random mid-section glows, overlays spilling outside covers, placeholder covers, sparse layouts, stock SaaS chrome.
- Don't decide an open design decision yourself: keep what develop shows and ask Tre. If a source conflicts with the newest lock, report it and propose the doc fix.
- *Ownership:* the orchestrator owns creative direction and reviews; the build engine owns implementation on branches off develop (never main/Deploy); Tre owns every lock.

### 4.4 Design skill: **homepage-design-principles** (folded in; use before any home/dashboard mockup)
1. **Tasks first, graphics last.** Rank tasks (resume, progress, discover, activity, long tail); visual weight follows rank. Logged-in homes are resume-first (continue module top-left). Prefer standard patterns; novelty goes into craft/identity, not layout.
2. **One focal point:** largest image and largest non-logo type in the first viewport, ≥1.5× the area of any other module; quiet the neighbours; one primary CTA per viewport (solid), outlines for secondary, text links for tertiary; 8px-blur squint test shows three levels.
3. **Grid:** one 12-column grid (24–32px gutters, max width), ≤2 structural columns (main + optional 320–480px rail); align inside modules to 2–3 lines; don't stretch to fill (leftover becomes margin/rail).
4. **Rhythm/density:** spacing scale with ≥25% steps (4/8/12/16/24/32/48/64/96), no one-offs; within-group gap ≤ half the between-group gap; no hole larger than the module's largest content block; first viewport shows 3–5 complete modules with the next title visible; content fills ≥70% of each box; equal section gaps.
5. **Scanning:** consistent section title style, F-pattern (focal top-left), list rows start with the distinguishing word.
6. **Sequencing:** resume → progress → curated → ranked → long tail; adjacent sections never look identical; vary presentation by job; static sections, not auto-rotating carousels; scrollers show a partly visible next item.
7. **Covers/cards:** one ratio (2:3), ≤3 size tiers (hero ≈220–280px at 1440+, standard ≈140–180, thumb 40–64; hero ≥1.5× standard); covers ≤≈35% of first viewport; card test (remove border/background/radius; if nothing is lost, it should not be a card); ≤2 container styles, never nested.
8. **Type/colour:** ≤6 type sizes, ≤3 text colours, 2–3 weights per viewport; body ≥16px, meta ≥12px, tracked all-caps ≥0.06em; contrast ≥4.5:1; accent ≤10% of area with ≤1 solid accent block; section titles 18–28px modest, the focal title the largest. (HearthWrite's own locked faces override the "plain sans" advice here.)
9. **Identity:** 3–5 repeated signatures, house art edge-anchored, ≤≈15% of viewport; identity test (hide logo, still recognisably this product); editorial test.
10. **Iteration discipline:** iterate from the best-rated version, change ≤2 variables per round, lock grid/tokens/section order before exploring, turn every verdict into a running feedback-log rule, always compare side by side with the live page at the same viewport plus 100% crops.
- **Pre-send checklist (all must pass, otherwise fix before sending to Tre):** ranked tasks and matching weight; squint test; focal ≥1.5×; exactly one solid primary CTA; 12-col grid; ≤2 columns; 3–5 modules with next title visible; no internal holes, ≥70% fill; spacing from scale; no overlaps/clipped text/truncated titles/orphans; section order resume→…→long tail; no two adjacent identical sections; cover ratio/tier rules; ≤35% cover area; card test; ≤6 sizes/≤3 colours/≤3 weights, body ≥16, meta ≥12, contrast ≥4.5; accent ≤10%; no decorative font swaps, side stripes or emoji icons; identity + editorial tests; house art rules; every past verdict in the feedback log passes; derived from best-rated version with ≤2 changed variables; side-by-side with live and 100% crops reviewed; the report honestly lists fixed and remaining failures.

## 5. Story Manager overhaul (locked by Tre 2026-12-08; mockups approved 2026-12-10/11)

Frames: `~/hw-work/sm-mock/out/01…25` (see section 2). Plan Page (Grok Canvas, exported to `canvas-export/story-manager-plan.txt`): "Studio Story Manager overhaul plan", canvas id d8603b6f-e671-472f-8d52-984d3702a468.
- **Entry:** the Story Manager **overview stays embedded** (same width as other Studio pages) with a hero card: cover (soft **unclipped** glow, no boxed gradient), title, author, tags, description (**no separate Brief**), inline stats, and an **"Open in editor"** button that zoom-expands into the full-page desk. "Back to overview" leaves the desk (no Esc hint shown).
- **Desk (Studio only):** full-page **three-pane** layout: left rail (Manuscript, Codex [now labelled **Index**], Boards), centre surface, right inspector. Both embedded and full desks are kept.
- **Modes:** Home, Write, Outline, Timeline, Map. Story brief goes on Home. Typed **@-mentions only** in v1.
- **Timeline:** story-relative ordered axis (Day 1, Year 3, Act II; no real calendar), points and spans, character/place lanes, chapter markers, selected-event inspector (title, when, linked chapters, codex links, "show on map" toggle). Locked demo events: Lamp on the steps (12), Door forced (30–44), Ship is sighted (48–66), Road north (74), Telegram (92).
- **Map:** base is an image upload or a sketch, **5 MB cap**; custom user pin colours (full colour picker + saved presets: user content data, not theme tokens); regions; **not visible to readers**.
- **7 new shared-kit parts** approved. No keyboard-shortcut hints.
- All four themes (dark, ember, light, sepia) plus phone for this surface only.
- **Build status:** merged to develop: #315 (batch 3, desk kit, hides /contests/ and /for-authors/ with noindex), #316–#322 (persistent three-pane desk, inspector editing, codex rail/search, maps/pins/placed events, phone sheet layout, full-screen desk), #323–#328 (clay regression fixes and Story Manager corrections). Not merged to develop: **#329's fixes** (merged to main only; being ported in a local branch, section 6).

## 6. Current work in flight (verified 2026-12-12 ~5:20 AM ET)

- **PC checkout is NOT on develop and NOT clean.** Branch `integrate/pr-329-develop` (no upstream, never pushed), HEAD `ed577ad0` "Port PR #329 fixes onto the current develop desk" (one commit ahead of origin/develop `701c00c6`), plus **51 modified files and 1 untracked file** (`docs/pr-329-request-checklist.md`), i.e. an uncommitted follow-up. Do **not** reset, clean, checkout over, or stash this.
- The checklist reports **25 of 28 requested items complete, 3 partial**; a "contracts" Clay guard run against origin/develop reports **15 findings** (Index-category AJAX/meta contract, Guidebook metadata migration/test literals). No waiver was used. **Tre's contract approval is needed before a PR can be opened.** Eight Guidebook article bodies were rewritten (backed up under the builder's session files, not in git).
- Deferred in #329: map controls, regions and map-time filtering (the checklist says map items are complete locally, the PR text said deferred; re-check at integration time).
- Open PRs on GitHub: **#290** (retire room flag, 128 files, **conflicting + frontend check failing**), **#289** (move `docs/design` out of the repo; **assets check failing**, needs rebase after #290), **#288** (retire PHP hub fallbacks and `hw_ui` switch; conflicting + frontend check failing). #288/#290 await Tre's **contract-guard approval**. Older open PRs #179 (dirty), #170, #113, #108 (October, stale: candidates to close). Open issues: #210, #211, #212, #241, #243, #245 (Copilot issue tracking, mostly already shipped via clay batches: candidates to close).
- Merged recently (all into develop unless noted): clay batches 1–11 (#236, #255–#281 area, #282–#313), CI guards #314 (route manifest, retired-token lint, route-wide visual-clay at 1440/1920/2560; **not required**), Story Manager #315–#328, **#329 into main**.

## 7. Orchestration and execution engines

**Rule of thumb:** the orchestrator only routes, decides and relays. Heavy work goes to the cheapest engine that fits and each task gets one complete brief (self-contained prompt), not a chat. Ask for **one summary at the end**, not streamed updates.

| Engine | Where | Use for |
|---|---|---|
| Ollama `qwen3.5:9b` (6.6 GB, fits the 8 GB GPU) | PC | mechanical tasks: file moves, simple grep-and-patch, boilerplate |
| GitHub Copilot Pro+ (7,000 AI credits/mo, 1 credit = $0.01, resets 00:00 UTC on the 1st, no rollover; Actions minutes billed separately) | PC / box CLI `copilot` | fixes, reviews, second opinions. Model tiers in `export/copilot-MODEL-GUIDE.md` (cheap default: fusion standard; workhorse: gpt-6.2-sol; heavy: claude-opus-5.5, start at a 150 credit cap). Always add `--secret-env-vars=COPILOT_GITHUB_TOKEN`. **Copilot coding-agent PRs default to main: re-base to develop before reviewing.** |
| Cursor agent CLI (`agent`) on the PC | PC | big mockup ports and full build batches, run from a single brief; uses Tre's Cursor included usage (pace about 3.3%/day; ~55% implementation, 20% review, 15% planning/diagnosis, 10% buffer). **Cursor on-demand balance is a reserve: ask Tre before spending past half of it** (it was reserved for Grok Bot; revisit after the move). Output pattern used so far: `~/hw-work/<job>-run.sh` + `-prompt.txt` + `-agent.log` + `-RESULT.md` |
| Cursor cloud agents | cloud | allowed for implementation when credits exist |

Merge policy for builders: branch off develop only, PR into develop, include "Replaces / deleted" section (`no-buildup` rule), 1440 dark+light evidence for visual changes, stop and ask on deviations.

## 8. Repo map and docs (verified)

- `AGENTS.md` (root, last touched 2026-12-09): the repo's instruction file, with a docs index, 16 Cursor rules (`.cursor/rules/*.mdc`: core engineering, CSS, WordPress architecture, design precedence, Recraft-visuals, visual verification, context economy, docs freshness, no-buildup, graphify, context-routing, plus 4 Room rules), skills (`.cursor/skills`, `.agents/skills`, `.devin/skills`), subagents (`.cursor/agents`). **It is stale** (see section 10): still says develop is "local XAMPP", still names the Grok bots, does not mention clay, Story Manager, the PC move, the Copilot flow, or this file.
- Engineering docs index: `docs/` (about 55 files). Most relevant: `HEARTHWRITE_SYSTEM_OVERVIEW.md`, `wordpress-architecture.md`, `frontend-architecture.md`, `frontend-catalog.md`, `css-system.md`, `ops-runbook.md`, `closed-beta-promote.md`, `ci-clay-checks.md`, `guidebook-system.md`, `weekly-prompt.md`, `story-page-system.md`, `monetization-system.md`, `gamification.md`, `security.md`, plus the new `pr-329-request-checklist.md` (untracked). Root: `PROJECT_STATE.md` and `KNOWN_ISSUES.md` (both stale, Sep 2026), `ARCHITECTURE.md`, `MIGRATION_STATUS.md`.
- Frontend: `frontend/` (Vite, React islands, 8 deps/23 devDeps; scripts: dev, **build = tsc -b && vite build**, lint, preview, minify:theme, storybook, build-storybook, test:storybook). Shared kit `frontend/src/shared/h3/`; tokens `frontend/src/tokens/` (clay.css, color.css, radius.css, shadow.css, space.css, typography.css, motion.css, layout.css, hw-clay-modal.css); Story Manager `frontend/src/sections/story-manager/` (DeskLayout, DeskRail, DeskSearch, deskStore, views/{Overview, MapView, StoryMapView, TimelineBoard, StoryPieces…}, inspector/*).
- CI workflows (`.github/workflows/`): buildup-guardrails, clay-checks, deploy-droplet, frontend-ci, import-live-smoke, import-public-domain, infra-browser-smoke, infra-static, php-tests, room-assets-qa (deleted by #290 if it merges).
- Infra CLI: `infra/bin/hw-infra.php` (`drift --ci`, health, backup, `migrate --dry-run|--apply` on the hoster).
- Weekly Prompts (CPT `hw_weekly_prompt`, locked): W1 The Last Message, W2 The Thing They Left Behind, W3 An Ordinary Day, W4 The Wrong Door.
- Monetization: wallet at `/wallet/`, Premium at `/premium/`, Stripe; currencies Embers and Wisps.

## 9. Known bugs, gaps and pending Tre decisions (consolidated)

**Tre decisions needed**
1. **PR #329 landed on main (Copilot PR, merged 2026-12-11 6:48 PM ET) and Deploy Droplet failed with a 403 smoke result.** Is the live droplet half-updated? What should happen to main (revert, or promote develop)? And switch the repo default branch to develop / add a base-branch guard so Copilot PRs target develop?
2. **Contract-guard approvals:** #288, #290 (and the 15 contract findings for the #329 port). #289 needs a rebase after #290.
3. Whether to keep the local #329 port as one PR into develop after approval.
4. Profile footer-quote field was removed without approval (#311 era). Keep removed or restore?
5. Wisps **escrow tray** (#286 shows it; check it is on the tray everywhere), reader-onboarding **Tags step is links, not pickable tags** (#306), imported classics date hiding, Collections gaps. Tre has not been briefed on these yet.
6. Close or keep stale PRs #179, #170, #113, #108 and stale issues #210–#245.
7. Hidden pages: /contests/ and /for-authors/ are hidden (noindex) until they have content (Tre, this week; confirm date).

**Reported by the builder on #311–#328 (not independently re-verified; check against develop before acting)**
- #328: Pieces sidebar shows the "Filter" label twice; map persistence only verified with faked/intercepted saves, not a real DB save.
- #326: Home chapter-row divider lines vs Manuscript rows; Pieces Codex Lore panel; map-region dashed blocks; duplicate "Label" after upload (check which #328 fixed).
- #324/#313: chapter reader stays dark in light mode; uppercase micro-labels on Explore CTAs and Jobs balance; dark Story Manager chapter titles / light flash on "Open in editor".
- #311/#312: Profile Hours/Full stats/View all/list-follow/Join omitted; `show_location` save writes 0 when absent (guard blocks the fix); collection single page designed from the clay kit without a mockup.
- **Verified today:** `frontend/src/sections/story-manager/ShortcutsSheet.tsx` still lists "Command K or Ctrl K", "Command S or Ctrl S", etc. and the desk binds those keys (`deskHotkeys.ts`). That contradicts Tre's no-shortcut-hints lock (the mockups removed Ctrl K and Esc hints; the code still shows them). Ask Tre whether the shortcuts sheet itself should go.
- #329 partials: Guidebook rewrite only 8 of 80 articles (rest untouched, by design), italics removal and two-line title clamp not browser-verified on every inactive layout.

## 10. Known stale sources (do not trust blindly)

| Source | Problem |
|---|---|
| `AGENTS.md`, `PROJECT_STATE.md` (reviewed 2026-09-24), `KNOWN_ISSUES.md` (Sep 14), `docs/ops-runbook.md` (22 XAMPP mentions), `docs/closed-beta-promote.md` | Windows/XAMPP wording; PC is now Linux; no clay, no Story Manager overhaul; Grok bots named as roles |
| Visual Guidelines Page (Nov 26) | Pre-clay; lists four sitewide themes (now two); H3 shelf/plank system; "open decisions" mostly closed. Use section 4.1 of this file as the current locks |
| `hearthwrite-design` skill text | Points at the Guidelines Page as the single source of truth; its Retired list is accurate |
| `docs/design/clay-handoff` README standing locks | Says "no gradients" (partly superseded) and says "never touch main" (still valid) |
| Memory facts dated before 2026-12-02 on themes/Room | Superseded by clay |

## 11. First-week checklist for you

1. Read, in this order: this file → `docs/design/clay-handoff/README.md` and `IMPLEMENTATION-PLAN.md` (or `~/hw-design`) → `docs/frontend-catalog.md` → `docs/ops-runbook.md` → `export/grok-memory-export.md` (full memory dump) → `canvas-export/story-manager-plan.txt` and `canvas-export/regression-lean-down-plan.txt`.
2. Run on the PC: `git -C ~/dev/HearthWrite status` (don't change anything), `gh pr list`, `curl -sI http://localhost/WordPressWebsite/`.
3. Ask Tre the three open questions in section 9 items 1–2 before doing anything with main or the contract guards.
4. Propose, don't commit, the refresh of `AGENTS.md` / `PROJECT_STATE.md` (`docs/ORCHESTRATOR_ONBOARDING.md` can be this file).
5. Keep messages to Tre short; answer the exact question first.
