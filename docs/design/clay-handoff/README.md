# HearthWrite clay build: handoff to GitHub Copilot

> **Repo location:** everything lives in `docs/design/clay-handoff/`. The locked mockup shots are in `shots/`, as JPGs, with the same sub-paths the briefs use. Where a brief gives a bare relative path like `easy/shots/x.jpg` or `hard/...`, look under `shots/w1-pages/`. The token and mockup CSS for reference is in `reader-tokens/`. Mockup CSS is a visual reference only; implement with the theme's real tokens from PR #236.

Written 2026-12-02 by Engineering Q&A (Grok Bot), while Grok Bot usage recovers (on-demand resets Fri Dec 4, 2:36 PM ET).
Repo: GhostTG/HearthWrite. Work branch base: `develop`. WordPress theme: `wp-content/themes/kadence-child/`, plus the React island under `frontend/src/`.

## 1. Where things stand
- Every page of the clay redesign is mocked up and locked by Tre: public site, the easy and medium batches, Communities and Messages, Studio and Analytics v8, Story Manager v3, Focus Write v3 and the Almanac.
- The full plan is `IMPLEMENTATION-PLAN.md`: the inventory of locked pages, the live-repo map, the standing locks and the batch list. There is one self-contained brief per batch in `impl-briefs/batch-1.md` through `batch-8.md`.
- **Batch 1 (shared tokens and components): MERGED** in PR #236, squash commit `3e703c14`, with all CI green. It added:
  - the clay dark and light token sets and the three fonts;
  - the raised and recessed panels, the pills, and the shine primary button;
  - the clay global nav and footer, with the old wood nav CSS deleted;
  - the Studio rail, header and tab frame;
  - Follow as a bookmark icon everywhere.

  The PR body lists every token and component name. Reuse them and don't fork them. There is an empty slot for a future "true dark" token block, and nothing is built in it yet.
- **Batch 2 (Home, Explore and its filters modal, Collections, Story modal): HANDED to Code N Dev at 12:59 PM ET on 12/2.** Check GitHub for an open or merged PR touching these pages before starting, so the work isn't duplicated. If a PR is open, continue on it rather than opening a new one.
- **Batches 3–8: not started.** Do them in order, one PR per batch:
  3. Story page S5, Library L1 and the Reader R5e themes (Ember, Dark, Light and Sepia).
  4. Site pages, the Guidebook and Weekly Prompt.
  5. Notifications, Profile P2d, reader and author onboarding, Feed, Wallet, Premium, Jobs and Cosmetics.
  6. Communities browse, the community room and the Messages DM thread. **Group chats are deferred: don't build the group thread.**
  7. Studio, Analytics v8 and the Almanac, plus these fixes: Almanac CSS and hover hints not attached, and the "How shelves work" link that opens "Entry not found".
  8. Story Manager v3 and Focus Write v3, plus these fixes: Timeline "Open record" goes nowhere, mount the Relationships view, add a live entry to the create form, and delete the unused `ChaptersView`.

## 2. Standing design locks (every batch)
- Accent `#b85c3a`. Primary buttons use the shine `#c17052`→`#b85c3a` with **white** text. Dark-mode links are `#cd8a6e`.
- Fonts: Cormorant Garamond for display, Lora for reading, DM Sans for UI.
- **No** gradients, captions under headings, drawers or cabinets, pinned paper or illustrated scenes. Solid fills, CSS and SVG only, dense layouts.
- Follow, never Like (a bookmark icon). Chapter likes are the only exception.
- The Guidebook is the only place for explanatory copy. Don't add helper text to UI.
- Charts are modern, with labelled axes and a clean fit in a rounded container. Each status (Surging, Strong, Rising, Quiet) gets its own pill colour. No decorative extras.
- Story Manager uses the slimmed Studio look: about 30px controls, 28–30px tree rows, and at most one filled button per section.
- Match the locked mockup exactly. **Change nothing that isn't in the shot.** Repackage every live stat, chart and control 1:1, and don't drop features.
- **Home page background (Tre, round 6):** the Home canvas is the W1c room (`--room` / `--h3-bg`). The older “keep the reader ground” note is retired for Home. Trays, wells, and planks use the clay tokens (`--surface`, `--well`, `--ledge`, `--raised`, `--recess`) on that ground. Walnut (`--room` via `--hw-rp-bg` and `--h3-bg`) is now the shared page ground, not a Home-only override. Chapter-reader dark and sepia stay on the R5e locks in `tokens/hw-reader-clay.css`. Ember reader follows the site walnut set.
- **Home clay round 8:** the hero tray stays raised (`--clay-highlight` + `--clay-shadow`). New this week, Trending, and Story shelf wells are recessed (`--well` + `--clay-recess`). Shared planks are a 12px board (`--ledge-edge` top, `--ledge-shade` front, `--clay-plank` contact). `--clay-press` no longer includes `--raised`. Latest updates replaces the row Follow pill with a Read later button on the existing Want to Read action, and shows the real chapter-relative date.
- Verify at desktop 1440, in dark and light, side by side with the shot. No horizontal overflow and no clipping.

## 3. Carried product decisions
- Onboarding: the first story is a draft. Title, description and **genre (required)** are needed, and hook and content rating move to the "Before you publish" checklist. Onboarding never publishes. Import offers everything the code supports (DOCX, EPUB, TXT, MD, paste and URL).
- Reader onboarding has no Weekly Prompt or New chapters toggles. Its preferences are built around preferred tags.
- Feed: the panel is called "Prompts" and shows the weekly prompt plus community prompts.
- The Story Manager Overview has a compact Import chapters section for the formats the live importer supports: `.txt`, `.docx`, `.epub`, paste and URL.

## 4. Open questions — answered by Tre (Batch 3)

| # | Question | Tre's answer |
|---|---|---|
| 1 | Studio home version: v3, v4 or v5? | **v3** |
| 2 | Lock other Studio pages (Stories, Community, Art, Monetization, Settings)? | **Yes** — `hard/studio-pages/shots-v3/` |
| 3 | Profile P2d or p2e? | **P2d** |
| 4 | Story Manager Records: "Find a record…" search + "Open all notes" link? | **Build as drawn** |
| 5 | Focus Write: dark / site theme vs live ivory? | **Follow the site theme** (not live ivory) |
| 6 | Dark-only mockup pages in light mode? | **Use shared light tokens** (no separate designs) |
| 7 | Nav: Home link vs Communities? | **Primary nav gets a `Home` link labeled `Home` (first item)**; wordmark/logo links to Home. Keep every other existing nav link (including Communities). Implemented in Batch 3. |

Also confirmed with Tre for this PR:
- **Group chats stay deferred** (DM only in Batch 6).
- **True dark preview** (README §6) is **out of scope** for code — mockup-only, not shipped.

Questions 1–5 still gate batches 5, 7 and 8 implementation; the answers above are the lock.

## 5. Process rules
- Open PRs into `develop`. A CI-green PR that matches the locked spec may merge to develop. Anything that deviates from the spec, involves an unlocked design choice, carries risk or fails a check goes to Tre first.
- Never touch `main` or Deploy without Tre's explicit go-ahead.
- Budget: use Copilot credits and the included Cursor usage. Don't use the Cursor on-demand balance, which is reserved for Grok Bot.
- Tre's local test site is XAMPP (`http://localhost/WordPressWebsite`). Take 1440 dark and light shots of each changed page for his sign-off.

## 6. Side item: the true dark preview (approved for Copilot credits)
Tre wants to see the Reader's "true dark" theme extended to another page.
- Take the tokens from `w1-pages/reader/r2/r5e.css` (see `BRIEF-R5E.md` and `build_r5e.py`) and apply them to Home W1c r6 (`shiny-home/r6/`). Swap only the backgrounds, surfaces, borders, text and shadows. Keep the layout and the `#b85c3a` accent identical, with no gradients.
- Output two desktop 1440 full-page shots: the true dark version and the current dark version, for comparison. No mobile shots.
- Check contrast.
- This is a mockup only, not code in the repo.

## 7. File map (on Grok Bot's computer, under docs/design/clay-handoff/shots/)
| What | Where |
|---|---|
| Plan and briefs | `IMPLEMENTATION-PLAN.md`, `impl-briefs/` |
| Home | `shiny-home/r6/` (shots `w1c-*-1440.jpg`) |
| Library | `w1-pages/library/` |
| Reader | `w1-pages/reader/r2/` |
| Hard pages (Communities, Messages, Studio) | `w1-pages/hard/shots/`, `hard/studio-pages/shots-v8/` (Analytics v8) |
| Story Manager v3 and Focus Write v3 | `w1-pages/hard/set-b/shots-v3/` (builder `build_sm3.py`, `setb3.css`) |
| Almanac | `w1-pages/hard/set-b/shots-v1/almanac*` |
| Parity inventories | `w1-pages/hard/set-b/SET-B-PARITY.md`, `hard/ANALYTICS-PARITY.md` |

## 8. This bundle
The shots are copied as JPEGs under `shots/`, with the same relative paths as in the briefs. They're relative to `docs/design/clay-handoff/shots/`, and `.jpg` becomes `.jpg`. `reader-tokens/` holds the Reader R5e CSS and the Home r6 CSS for the true dark preview.
