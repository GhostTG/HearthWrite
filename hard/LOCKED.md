# HearthWrite locked rules

Consolidated 2026-12-12 from `docs/ORCHESTRATOR_ONBOARDING.md`, the Antimatter transition readiness audit, and the exported skills `hearthwrite-design` and `homepage-design-principles` (reconciled 2026-12-26 for the Web & CSS Art Standard). Only Tre changes a lock. If two sources disagree, keep what current `develop` shows, report the conflict to Tre, and do not silently pick one.

## Precedence (newest lock wins)

Four generations of design docs exist. The newest lock wins.

1. **Nov-26 Visual Guidelines** (H3 homepage, shelf/plank system, four sitewide themes, "open decisions"). **Stale in places.** History and reference only. Do not treat that page as the current source of truth.
2. **Clay redesign**, locked 2026-12-01/02 and built Dec 2–8 (PRs #236–#314). This is the active site theme on `develop`. Docs: `docs/design/clay-handoff/` (README, IMPLEMENTATION-PLAN, batch briefs, locked shots, reader tokens). Tokens live in `frontend/src/tokens/` (`clay.css` and the rest of the token set).
3. **Story Manager overhaul**, locked 2026-12-08, mockups 01–25 approved 2026-12-10/11. Newest surface lock for Studio desk. Frames live outside git at `~/hw-work/sm-mock/out/`.
4. **Web & CSS Art Standard**, reconciled 2026-12-26. Supersedes the pre-Dec-15 blanket *"Never: scenes"* prohibition for HearthWrite's locked, purposeful craft vignettes while preserving every Clay, anti-slop, token, Dark/Light parity, and motion lock.

The exported `hearthwrite-design` skill still names the Nov-26 Guidelines Page as its single source of truth. **That pointer is superseded.** Clay handoff plus this file plus `docs/ORCHESTRATOR_ONBOARDING.md` are the current locks. The skill's Retired list is still accurate. The clay README standing lock "no gradients" is partly superseded (see Gradients below). "Never touch `main`" in that README is still valid.

When in doubt: newest lock, then ask Tre.

## Operational locks

- **`develop` is the only base branch for pull requests.** Never open, retarget, or merge a PR into `main` or `Deploy`. The GitHub default branch is `main`, so Copilot coding-agent PRs often target `main`. Always check the PR base. PR #329 landed on `main` on 2026-12-11 and triggered Deploy Droplet.
- **`main` is what the hoster deploys.** Never push, merge, or touch Deploy / the live DigitalOcean droplet without Tre's explicit go-ahead. Never import a local DB dump onto live or the beta DB.
- Promote path is Tre-gated: `develop` → `docs/ops-runbook.md` gate → PR `develop` into `main` → deploy `main`. See `docs/closed-beta-promote.md`.
- Work in `~/hw-work/` git worktrees branched off `origin/develop`. Do not edit `~/dev/HearthWrite` as a working tree for new tasks. That checkout is the primary clone; keep it on `develop` when idle.
- After pulling `develop`, run `cd frontend && npm run build`. `kadence-child/app/` is gitignored; a pull alone does not refresh the UI.
- Local site: `http://localhost/WordPressWebsite/` on CachyOS (Apache, PHP, MariaDB). Primary clone: `~/dev/HearthWrite`.
- CI-green PRs that match a locked spec may merge into `develop`. Spec deviation, an unlocked design choice, a risky change, or a failing check goes to Tre first.
- Every PR body must include a **Replaces / deleted** section (`no-buildup` rule).
- **Do not add `room-contract-approved` markers or waivers.** Do not work around `frontend/scripts/check-room-guards.mjs`. Contract findings go to Tre for approve/reject.
- **Do not raise CI caps, ratchets, or baselines.** Do not regenerate baselines to make a check pass.
- Never force-push, rewrite history, or use `git stash` unless Tre asks.
- Do not edit or seed database data as part of ordinary feature work. Integration tests use the test database, never the site DB.
- Do not delete local branches, worktrees, or stashes without asking Tre.
- Bare vs Demo: invitees see **bare** (honest emptiness is acceptable). **demo** is admin-only (`hw_demo_state`). Pre-launch emptiness is not a design failure.

## Design locks (sitewide, clay is current)

### Palette, tokens, type

- Accent `#b85c3a`. Primary buttons use the shine `#c17052` → `#b85c3a` with **white** text. Dark-mode links `#cd8a6e`.
- Colours and button shape/size are **tokens** (`--hw-rp-*`, `--hw-btn-*`, clay tokens). Palette and button experiments go in the token files, never on one page.
- No hex, literal `rgb()`/`rgba()`, or literal radii in component/page CSS. CI ratchets enforce this (`docs/ci-clay-checks.md`).
- Fonts, exactly three: **Cormorant Garamond** (titles/display), **Lora** (reading, italic bylines/prose accents), **DM Sans** (UI). No fourth family.
- Official sitewide themes are **Dark and Light only** (Tre, 2026-11-27), with a day/night switch (sun/moon SVGs). **Ember and Sepia are reader-only**, except the Story Manager desk/editor, which has all four.
- The walnut clay ground (`--room` / `--hw-rp-bg` / `--h3-bg`) is the shared page ground sitewide (Tre, 2026-12-06).

### Never

- Drawers, cabinets, card catalogues, pinned paper.
- Captions, ledes, kickers, eyebrows, or taglines under titles.
- Hyperrealistic glossy 3D CGI, generic AI raster illustrations inside UI or Hero windows, or unapproved decorative scenes outside HearthWrite's locked craft vignettes (see **Web & CSS Art Standard** below).
- Cover-overlapping decorative clutter (shelf corners, vines, brackets, or props must never obscure story covers or titles).
- AI-generated art unless Tre explicitly asks. UI craft defaults to sculpted CSS/SVG, procedural materials/shaders, or Tre-approved Blender 5.3 NPR bookplates; story covers and approved craft/cosmetic plates are the only raster media.
- Placeholder covers, invented stats, or invented copy.
- Keyboard-shortcut hints anywhere: no "Ctrl K", no "⌘", no "Esc" hints (Tre, Dec 2026).
- Helper text in UI. Explanations live only in the Guidebook. Titles only.
- Like wording. **Follow, never Like.** Follow uses a bookmark icon. Chapter likes are the only exception.

### Web & CSS Art Standard (2026-12-26)

Reconciles the stale Dec 1–12 *"Never: scenes (hearths, bells, lanterns, illustrated hero scenes)"* ban with HearthWrite's intentional craft direction shipped Dec 14–26:

- **Permitted purposeful craft vignettes:**
  - Homepage Hero Alcove window and prop vignette (`HeroWindowAlcove.tsx`).
  - Architectural shelf trims, material planks, and under-ledge corbels (`HomeShelfSceneOverlay.tsx`, `CSS/tokens/hw-clay.css`) — strictly non-overlapping with book covers and titles.
  - Library Study Niche (`LibraryStudyNiche.tsx`).
  - Solo Studio heirloom instruments (`StudioInstruments.tsx`).
  - Satin-Heirloom 3D SVG badges (`BadgeSeal.tsx` / `badgeSvgEngine.ts`).
  - Cosmetics v3 Room Atmosphere kits and Profile Sandbox pieces (e.g. `first-hearth` Founding Author bundle, custom shelf and container archetypes).
- **Two approved high-craft visual languages** (never mix with glossy 3D CGI or generic AI raster art):
  1. **Sculpted Tactile Vector / Procedural Material:** Satin-Heirloom inline SVG + Phong lighting (`feDiffuseLighting` / `feSpecularLighting` with `<fePointLight>` / `<feSpotLight>`) + optical refraction (`feDisplacementMap`) + `oklch()` / `@property` material tokens + lightweight raw WebGL2 GLSL micro-shaders or offscreen Canvas2D procedural texture bakes where appropriate.
  2. **Blender 5.3 Stylized NPR Bookplate:** Stylized non-photorealistic rendering (`ShaderToRGB` — zero glossy BSDF plastic — + procedural shadow ink cross-hatching + Anisotropic `Kuwahara` oil brushwork + `Freestyle` walnut ink contours), exported as crisp 2× transparent `.webp` plates optionally layered with lightweight CSS/SVG/micro-shader live FX.
- **Hard hygiene locks (always enforced):**
  - **Anti-slop:** NEVER hyperrealistic glossy 3D CGI, NEVER generic AI raster illustrations inside UI or Hero windows, NEVER cover-overlapping decorative clutter, NEVER drawers, cabinets, card catalogues, or pinned paper.
  - **Token & CI compliance:** NEVER raw hex or `rgb()`/`rgba()` in component CSS — keep material stops, `oklch()` palettes, and `@property` definitions in token stylesheets (`CSS/tokens/hw-clay.css`, `frontend/src/tokens/`, `assets/cosmetics/archetypes.css`) and reference only `var(...)` / `color-mix(...)` in component CSS (`docs/ci-clay-checks.md`).
  - **Parity & motion safety:** ALWAYS ship full Dark/Light parity (including daylight-appropriate light-mode treatments where needed) and honor `@media (prefers-reduced-motion: reduce)` plus `html[data-hw-motion="reduced"]`, with offscreen `IntersectionObserver` pausing and crisp static fallback frames for shaders and animated WebPs.

### Gradients

The old "no gradients, solid fills only" rule is formally retired in the design skill. The clay handoff still says "no gradients". Current lock:

- Gradients only on the primary button shine and warm material/light.
- Never a boxed or clipped panel behind content.
- A contained cover glow was called "cheap" (Tre, 2026-12-10). The accepted treatment is a soft, **unclipped** radial glow plus a soft drop shadow, with no container background, border, or outline.
- Ask Tre before adding any new gradient.

### Layout and craft

- **Uniformity:** every page uses the shared kit as-is. No page copies, no page-scoped restyles. A new need becomes a **variant in the shared kit**, reviewed and approved by Tre.
- Dense pages, built in CSS/SVG. Hover overlays stay inside covers. One cover ratio (2:3). Reuse the existing Explore story card/hover. The hero story card has no hover effect.
- Redesigns: first repackage the live page **1:1** (every stat, chart, graphic, control, checked against an inventory of the live code). Cleanup and removals come afterwards, with Tre.
- Revisions: change **only what Tre names**. Leave the approved layout intact.
- Structural inspiration from other products is fine if composed in HearthWrite's own style.
- Clay implementation: copy each page's locked mockup source CSS directly. Never reinterpret from screenshots. Match the locked mockup exactly. Change nothing not in the shot.
- Charts: labelled axes, clean fit in a rounded container, one pill colour per status. No decorative extras.

### Mockup delivery for Tre

- Default: desktop **1440, dark only**. Each mockup is its own full-size image. Never contact sheets or grids. Never send mobile/390 or light versions unless asked.
- Exception: Story Manager, where Tre asked for dark, ember, light, sepia plus phone (done, locked).
- Lightweight HTML/CSS/SVG mockups rendered with Playwright. Not heavy pipelines and not image generators.
- Batch Tre's mockup feedback into **one note per review round**.

## Story Manager locks (Tre, 2026-12-08; mockups 01–25)

- Overview stays **embedded** (same width as other Studio pages) with a hero card: cover (soft **unclipped** glow, no boxed gradient), title, author, tags, description (**no separate Brief**), inline stats, and **Open in editor**, which zoom-expands into the full-page desk. **Back to overview** leaves the desk. No Esc hint is shown.
- Desk (Studio only): full-page **three-pane** layout. Left rail: Manuscript, Index (formerly Codex), Boards. Centre surface. Right inspector. Both embedded and full desks are kept.
- Modes: Home, Write, Outline, Timeline, Map. Story brief goes on Home. Typed **@-mentions only** in v1.
- Timeline: story-relative ordered axis (Day 1, Year 3, Act II; no real calendar), points and spans, character/place lanes, chapter markers, selected-event inspector (title, when, linked chapters, Index links, "show on map"). Locked demo events: Lamp on the steps (12), Door forced (30–44), Ship is sighted (48–66), Road north (74), Telegram (92).
- Map: base is an image upload or a sketch, **5 MB cap**. Custom user pin colours (full colour picker + saved presets; user content, not theme tokens). Regions. Not visible to readers.
- Seven new shared-kit parts were approved. No keyboard-shortcut hints.
- All four themes (dark, ember, light, sepia) plus phone apply to this surface only.

## hearthwrite-design (folded skill, clay-corrected)

Use for any UI, visual, palette, button, mockup, review, or build brief that touches how a page looks.

**Workflow:** pull real UI references first; read the current locks (this file, clay handoff, onboarding); for a page change audit against Home in the official themes, map sections to shelf arrangements, mock from the kit and tokens, self-review, Tre picks, build brief, build, compare side by side and list mismatches.

**Locked (Tre only):** layout/visual architecture (H3 structure: sticky header, at most one hero plank, full-width shelf sections, at most one trio, shared footer), the shelf system and its variants, shared component set, typography, scenes/assets rules, spacing/radius scale for non-buttons, and the rules above.

**Flexible (Tre is experimenting):** theme colour tokens (one file per theme + base) and button tokens (radius, height, padding, border, fill, hover). Offer options as token-value sets applied sitewide, score each pass/fail against the locks, and say whether the change is tokens-only (flexible) or structural (needs Tre). Never change a locked item to make an option work.

**Retired, do not revive:** warm-ivory default look and "charcoal+cream+ember / Cinder"; S1 Deep Flame / D1 Espresso; Nov 5 palette drafts; Pillar Era; Copper Ridge; IBM Plex / Playfair / Source Serif; the Room direction (flag variants, paper objects, raster props); fixed 48px buttons; Hearth Wash watercolour; "no gradients, solid fills only".

**Anti-patterns:** page-specific copies of shared parts, hard-coded colours/radii, a second shelf system, kickers/taglines under titles, Like/heart wording, drawers or catalogues, random mid-section glows, overlays spilling outside covers, cover-overlapping shelf clutter, glossy 3D CGI or generic AI raster art, placeholder covers, sparse layouts, stock SaaS chrome.

Do not decide an open design decision. Keep what `develop` shows and ask Tre.

**Ownership:** the orchestrator owns creative direction and reviews. The build engine owns implementation on branches off `develop` (never `main` / Deploy). Tre owns every lock.

## homepage-design-principles (before any home/dashboard mockup)

Use before designing, critiquing, or sending a homepage, logged-in home, or dashboard mockup. HearthWrite's locked faces override the generic "plain sans" advice in item 8.

1. **Tasks first, graphics last.** Rank tasks (resume, progress, discover, activity, long tail). Visual weight follows rank. Logged-in homes are resume-first (continue module top-left). Prefer standard patterns; novelty goes into craft/identity, not layout.
2. **One focal point:** largest image and largest non-logo type in the first viewport, at least 1.5× the area of any other module. Quiet the neighbours. One primary CTA per viewport (solid); outlines for secondary; text links for tertiary. An 8px-blur squint test shows three levels.
3. **Grid:** one 12-column grid (24–32px gutters, max width), at most two structural columns (main + optional 320–480px rail). Align inside modules to 2–3 lines. Do not stretch to fill; leftover becomes margin/rail.
4. **Rhythm/density:** spacing scale with at least 25% steps (4/8/12/16/24/32/48/64/96), no one-offs. Within-group gap at most half the between-group gap. No hole larger than the module's largest content block. First viewport shows 3–5 complete modules with the next title visible. Content fills at least 70% of each box. Equal section gaps.
5. **Scanning:** consistent section title style, F-pattern (focal top-left), list rows start with the distinguishing word.
6. **Sequencing:** resume → progress → curated → ranked → long tail. Adjacent sections never look identical. Static sections, not auto-rotating carousels. Scrollers show a partly visible next item.
7. **Covers/cards:** one ratio (2:3), at most three size tiers (hero ≈220–280px at 1440+, standard ≈140–180, thumb 40–64; hero at least 1.5× standard). Covers at most ≈35% of first viewport. Card test: remove border/background/radius; if nothing is lost, it should not be a card. At most two container styles, never nested.
8. **Type/colour:** at most 6 type sizes, 3 text colours, 2–3 weights per viewport. Body ≥16px, meta ≥12px, tracked all-caps ≥0.06em. Contrast ≥4.5:1. Accent ≤10% of area with at most one solid accent block. Section titles 18–28px modest; the focal title is the largest. HearthWrite faces: Cormorant Garamond, Lora, DM Sans.
9. **Identity:** 3–5 repeated signatures, house art edge-anchored, at most ≈15% of viewport. Identity test (hide logo, still recognisably this product). Editorial test.
10. **Iteration discipline:** iterate from the best-rated version, change at most two variables per round, lock grid/tokens/section order before exploring, turn every verdict into a running feedback-log rule, always compare side by side with the live page at the same viewport plus 100% crops.

**Pre-send checklist (all must pass):** ranked tasks and matching weight; squint test; focal ≥1.5×; exactly one solid primary CTA; 12-col grid; ≤2 columns; 3–5 modules with next title visible; no internal holes, ≥70% fill; spacing from scale; no overlaps/clipped text/truncated titles/orphans; section order resume→…→long tail; no two adjacent identical sections; cover ratio/tier rules; ≤35% cover area; card test; ≤6 sizes/≤3 colours/≤3 weights, body ≥16, meta ≥12, contrast ≥4.5; accent ≤10%; no decorative font swaps, side stripes or emoji icons; identity + editorial tests; house art rules; every past verdict in the feedback log passes; derived from best-rated version with ≤2 changed variables; side-by-side with live and 100% crops reviewed; the report honestly lists fixed and remaining failures.
