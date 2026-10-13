# The Room — Implementation plan

**Status:** draft for Tre's review · 2026-10-11 · planner pass (no code changed, nothing committed)
**Base:** `develop` at `77fc4ed` (#122, "docs: add The Room design handoff for Cursor")
**Live status:** [PROGRESS.md](PROGRESS.md) is the tracker the orchestrator updates. This file changes only when the plan changes.

How to read this file:
- §0 gives the one-page summary and §0.2 the slice index.
- An agent working one slice reads that slice's block in §3, plus only the inputs the block lists.
- §4–§7 define how slices are routed, prompted, verified and released.
- §9 lists risks, open items and every contradiction found between the docs and the tree.

Markers:
- **[VERIFY]**: could not be confirmed from this checkout. The slice that touches it confirms it first.
- **[ASSUMPTION]**: the planner's default. Tre may veto it.
- **D#**: a new decision Tre must make (§9.2).
- **O#**: an open item carried in from Tre (§9.1).

---

## 0. Executive summary

**What this is.** This is the order of work for shipping The Room (the Oct 11 direction) behind a flag, one small PR per slice. Nothing changes for anyone while the flag is off.

**Shape.**
- **105 slices in 7 phases:** Phase 0 Foundations (16), 1A Shared kit and asset sets (16), 1B Flagship pages (19), 2 Discovery and library (9), 3 Social and economy (11), 4 Writer tools and utility pages (21), 5 Default-on and cleanup (13).
- **Coverage:** every checklist ID maps to at least one slice (§3.9). That covers G0.1–G0.10, S1.1–S1.9, A1–A4, R1–R36 and C1–C4.
- **Three extra slices** carry no checklist ID. They exist only to remove risk:
  - P0-03, the live-copy audit
  - P1B-01, the story legacy-CSS audit
  - P1B-19, the phone-smoke fix bundle
- **Sizes:** no slice is larger than M. Every checklist item sized L or XL has been split.

**Critical path.**
1. Phase 0 foundations, in this order:
   - flag (P0-05)
   - time, scheme and pack boot (P0-06)
   - page tokens (P0-08)
   - harness (P0-13, P0-14)
   - flag-off baselines (P0-16)
2. Shared kit (P1A-02 to P1A-11).
3. Story page (P1B-02 to P1B-08).
4. Home (P1B-11 to P1B-15). Home also waits on Tre's Home v2 sign-off (O3) and on the cover and scene sets (P1A-12 to P1A-16).

**Calendar.** This is ROLLOUT §8, re-cut to these slices. Tre's review and phone-smoke time binds the schedule more than agent time does.

| Phase | Duration |
|---|---|
| 0 | ≈ 2 weeks |
| 1A | ≈ 1.5 weeks |
| 1B | ≈ 5–6 weeks |
| 2 | ≈ 4 weeks |
| 3 | ≈ 5 weeks |
| 4 | ≈ 5–6 weeks |
| 5 | ≈ 1 week, after a soak period |

**How it runs.**
1. The orchestrator (§5.1) picks the next ready slice from PROGRESS.md.
2. A Tier B cloud agent implements it (§5.2).
3. A verifier on Tre's machine runs the matrix against XAMPP (§5.3).
4. A reviewer reads the diff, checklist and evidence (§5.4). Only slices marked risky get a Tier A review.
5. Tre squash-merges into `develop`.

The fix limit is two rounds per tier, then the slice escalates one tier. After two escalations, stop and ask Tre.

**What the tree changed in the plan.** These are the biggest findings; the full list is in §9.5.
1. **Deploys.** Deploy Droplet deploys only `main`, to production, and there is no staging. The brief's "phone smoke on live before `main`" can't happen as written. O1 was accepted on 2026-10-12: dark launch (option A) plus LAN smoke (option C); only Tre flips the flag (§7.3, §9.1).
2. **Cinder.** Cinder isn't a separate pack in code; it's folded into Ember dark. Midnight and Parchment have light twins. D1 was accepted on 2026-10-12: Cinder is its own pack only under the Room (§9.2).
3. **Home preview modal.** It needs follow state, status and chapter count, and no current endpoint returns them. `hw_toggle_interaction` is a toggle, so without the initial state, pressing Follow could unfollow (D3).
4. **Scene tokens.** The generated scene-token selectors (`.hw-room[data-hw-theme][data-hw-time]`) can't match the boot. The boot puts those attributes on `<html>` and the class on `<body>`. P0-10 fixes the selectors.
5. **Legacy CSS.** It carries 4,179 `!important` declarations: story 937, community 883, profile 622. Every page slice guards the legacy rules in the same PR, and the story page gets an audit slice first.
6. **Pipeline.** It needs Python ≥ 3.12, Linux paths, Chrome at a fixed path and Blender, so it can't run on Tre's machine today. P0-09 rehomes it and makes it portable.
7. **Matrix.** The visual matrix needs a running WordPress, and only Tre's XAMPP qualifies. Verification therefore runs locally and implementation runs in the cloud.

**Answered 2026-10-12.** O1, D1, D2, D5 and D6 are accepted (§9.1, §9.2). O3 Home v2 was accepted the same day. O2, D3 and D4 stay open, and the story Day drafts and compact bar in O3 stay open; those still block the slices named there. D7–D9 keep their defaults unless Tre objects.

---

## 0.2 Slice index

Size: S ≤ 1 day, M 2–4 days (human-equivalent, brief §4.3).

"Impl / Review" gives the tier and where each runs:
- A, B, C = model tiers (§4.1)
- cloud = Cursor cloud agent
- local = Cursor chat on Tre's machine

Blocking open items and decisions are shown in brackets.

| ID | Slice | Maps | Depends on | Size | Impl / Review |
|---|---|---|---|---|---|
| **Phase 0 — Foundations** | | | | | |
| P0-01 | Precedence and Room-rule amendment (isolated) | G0.1 | — [D5] | S | A local / Tre |
| P0-02 | Bundle docs into the repo, plus doc corrections | G0.2, G0.9 | — | S | C local / B |
| P0-03 | Live-copy and environment audit | G0.10 (pre) | — | S | C local + Tre / Tre |
| P0-04 | Cormorant Garamond fonts | G0.3 | — [D6] | S | C cloud / B |
| P0-05 | Room flag core | G0.5 | — | M | B cloud / B |
| P0-06 | Time, scheme and pack boot | G0.5 | P0-05 [D1] | M | B cloud / A |
| P0-07 | Lamp control and nav switch | G0.5, R30 (part) | P0-06 [D2] | M | B cloud / B |
| P0-08 | Page palette tokens `--hw-pg-*` | G0.4 | P0-01, P0-05 [D1] | M | B cloud / A |
| P0-09 | Pipeline rehome and portability | G0 (brief Phase 0); prereq A1–A3 | P0-02 | S | B cloud / B |
| P0-10 | Scene tokens into dist | G0.4 | P0-06, P0-09 | S | B cloud / B |
| P0-11 | Cover palette algorithm and fixtures | G0.6 | — [D5] | M | B cloud / A |
| P0-12 | Cover palette hooks and backfill | G0.6 | P0-11 | S | B cloud / B |
| P0-13 | Matrix harness core | G0.7 | P0-06 | M | B cloud / B |
| P0-14 | Probes (axe, contrast, perf) and fixtures | G0.7 | P0-13 | M | B cloud / B |
| P0-15 | Guard rails, frontend CI and asset CI | G0.8 | P0-08, P0-09 | M | B cloud / A |
| P0-16 | Flag-off baselines and drift | G0.10 | P0-03, P0-13, P0-14 | S | C local + Tre / Tre |
| **Phase 1A — Shared kit and asset sets** | | | | | |
| P1A-01 | Set 1: `hw-defs`, paper objects, icons, `hw_room_partial()` | A1 | P0-05, P0-09, P0-10 | M | B cloud / B |
| P1A-02 | Page palette provider and utilities | S1.5 | P0-08, P0-15, P0-16 | M | B cloud / B |
| P1A-03 | Controls kit | S1.3 | P0-08, P0-15, P0-16 | M | B cloud / B |
| P1A-04 | Global nav: desktop | S1.1 | P1A-02, P1A-03, P0-04, P0-07 | M | B cloud / A |
| P1A-05 | Global nav: phone bars | S1.1 | P1A-04 | M | B cloud / B |
| P1A-06 | Footer | S1.2 | P1A-02 | S | B cloud / B |
| P1A-07 | Cards and cover frame | S1.4 | P1A-03, P0-12 | M | B cloud / A |
| P1A-08 | Overlay primitive (dialog and bottom sheet) | S1.6 | P1A-03 | M | B cloud / A |
| P1A-09 | PHP overlays, menus and toasts | S1.6 | P1A-03 | M | B cloud / B |
| P1A-10 | Forms and validation | S1.7 | P1A-03 | S | B cloud / B |
| P1A-11 | Empty, loading and error states (+ Set 4b marks) | S1.8, A4 | P1A-01, P1A-03 | S | B cloud / B |
| P1A-12 | Cover generator: PHP port | A2 | P0-09 | M | B cloud / A |
| P1A-13 | Cover delivery and spine kit | A2 | P0-10, P1A-07, P1A-12 [D4] | M | B cloud / B |
| P1A-14 | Scene kit layers (generator) | S1.9, A3 | P1A-01 [O3] | M | B Grok Bot or cloud / A |
| P1A-15 | Scene kit render (React and PHP) | S1.9, A3 | P1A-02, P1A-14 | M | B cloud / A |
| P1A-16 | Book-stack prop and SVG fallback | A3 | P1A-14 | S | C Grok Bot + B cloud / B |
| **Phase 1B — Flagship pages** | | | | | |
| P1B-01 | Story legacy-CSS audit (no code) | R1 | P0-03, P0-16 | S | B cloud / B |
| P1B-02 | Story: Room shell, palette, hero | R1 | P0-12, P1A-02…P1A-11, P1B-01 | M | B cloud / A |
| P1B-03 | Story: tab bar, Chapters, rail, Share and Follow | R1 | P1B-02 [D8] | M | B cloud / B |
| P1B-04 | Story: Overview and Stats | R1 | P1B-03 | M | B cloud / B |
| P1B-05 | Story: Reviews, Art and their modals | R1 | P1B-04 | M | B cloud / B |
| P1B-06 | Story: Community tab, Boost and Trust | R1 | P1B-05 | M | B cloud / B |
| P1B-07 | Story: compact bar and phone pinned bar | R1 | P1B-06 | M | B cloud / A |
| P1B-08 | Story: Day pass, full matrix and docs | R1 | P1B-07 [O3: story sign-offs] | S | B cloud / B |
| P1B-09 | Reader: title opener and chrome | R2 | P0-03, P1A-04, P1A-05, P1A-09 [O2] | M | B cloud / B |
| P1B-10 | Reader: discussion, DF and mobile | R2 | P1B-09 | M | B cloud / B |
| P1B-11 | Home: scene hero | R3 | P1A-04, P1A-07, P1A-15, P1A-16 [O3] | M | B cloud / A |
| P1B-12 | Home: shelves, hover-light, lazy rows | R3 | P1A-13, P1B-11 | M | B cloud / B |
| P1B-13 | Home: preview modal and actions | R3 | P1A-08, P1B-12 [D3, D9] | M | B cloud / A |
| P1B-14 | Home: phone sheet and phone scene | R3 | P1B-13 | M | B cloud / B |
| P1B-15 | Home: 12-look matrix, perf, wide stage | R3 | P1B-14 | S | B cloud / B |
| P1B-16 | Auth: login, register, lost password (threshold scene) | R4, A4 | P1A-10, P1A-15 [O2] | M | B cloud / B |
| P1B-17 | Onboarding steps | R4 | P1B-16 | S | B cloud / B |
| P1B-18 | 404 and shared empty/error adoption | R5, A4 | P1A-11 | S | B cloud / B |
| P1B-19 | Phone-smoke fix bundle (flagship) | DoD R1–R5 | P1B-08, P1B-10, P1B-15, P1B-17, P1B-18 | S | B cloud / B |
| **Phase 2 — Discovery and library** | | | | | |
| P2-01 | Explore: toolbar and filters | R6 | P1A-03, P1A-07, P1A-08 [O2] | M | B cloud / B |
| P2-02 | Explore: results, PromoCards, phone stream | R6 | P2-01 | M | B cloud / B |
| P2-03 | Collections: WTR, Best Story, rank list (+ R10 check) | R7, R10 | P1A-07 [O2] | M | B cloud / B |
| P2-04 | Collections: shelves, phone directory, detail modal | R7 | P1A-08, P2-03 | M | B cloud / B |
| P2-05 | Collection archive | R8 | P2-03 | S | B cloud / B |
| P2-06 | Library: shelf-wall scene, Continue, shelves | R9, A4 | P1A-15, P1B-12, P1B-13 [O2] | M | B cloud / A |
| P2-07 | Library: history, lists, empty, phone | R9 | P2-06 | S | B cloud / B |
| P2-08 | Weekly Prompt: desk band and prompt block | R11, A4 | P1A-03, P1A-15 [O2] | M | B cloud / B |
| P2-09 | Weekly Prompt: write, leaderboard, archive | R11 | P1A-10, P2-08 | M | B cloud / B |
| **Phase 3 — Social and economy** | | | | | |
| P3-01 | Communities: discovery | R12 | P1A-07, P1A-08 [O2] | M | B cloud / B |
| P3-02 | Communities: room view and PHP board | R12 | P1B-06, P3-01 | M | B cloud / A |
| P3-03 | Feed and post focus | R13 | P3-01 | M | B cloud / B |
| P3-04 | Messages | R14 | P3-01 | M | B cloud / B |
| P3-05 | Notifications | R15 | P3-01 | S | C→B cloud / B |
| P3-06 | Profile: header, stats, stories | R16 | P1A-02, P1A-07 [O2] | M | B cloud / B |
| P3-07 | Profile: Customize Hearth, Progress, cosmetics regression | R16, A4 | P1A-11, P3-06 | M | B cloud / A |
| P3-08 | Jobs Board | R17 | P2-02 | M | B cloud / B |
| P3-09 | Shop / cosmetics | R18 | P1A-07 [O2] | M | B cloud / B |
| P3-10 | Wallet and Embers | R19 | P1A-03, P1A-09 | M | B cloud / B |
| P3-11 | Premium | R20 | P1A-03 | S | C→B cloud / B |
| **Phase 4 — Writer tools and utility pages** | | | | | |
| P4-01 | Studio: shell frame | R21 | P1A-03, P1A-04, P1A-11 [O2] | M | B cloud / A |
| P4-02 | Studio: Overview | R21 | P4-01 | M | B cloud / B |
| P4-03 | Studio: phone and matrix | R21 | P4-02 | S | B cloud / B |
| P4-04 | Studio: Stories | R22 | P4-01 | M | B cloud / B |
| P4-05 | Studio: Analytics and Audience | R23 | P1B-04, P4-01 | M | B cloud / B |
| P4-06 | Studio: Almanac | R23 | P4-05 | S | B cloud / B |
| P4-07 | Studio: Chapters | R24 | P4-01 | M | B cloud / B |
| P4-08 | Studio: Community and Art queue | R25 | P1B-05, P4-01 | M | B cloud / B |
| P4-09 | Studio: Monetization | R26 | P4-01 | M | B cloud / B |
| P4-10 | Studio: Create Story and import | R27 | P1A-10, P4-01 | M | B cloud / B |
| P4-11 | Story Manager: shell and panels | R28 | P4-01 [O2] | M | B cloud / A |
| P4-12 | Story Manager: views and editor chrome | R28 | P4-11 | M | B cloud / B |
| P4-13 | Story Manager: phone sheets and matrix | R28 | P4-12 | S | B cloud / B |
| P4-14 | Focus write: desktop chrome | R29 | P4-13 [O2] | M | B cloud / B |
| P4-15 | Focus write: phone and matrix | R29 | P4-14 | S | B cloud / B |
| P4-16 | Settings and Appearance | R30 | P0-07, P1A-03, P1A-10 [O2] | M | B cloud / B |
| P4-17 | Guidebook and Help | R31 | P1A-02, P1A-03 | M | B cloud / B |
| P4-18 | Suggestions | R32 | P1A-03 | S | C→B cloud / B |
| P4-19 | Launch / marketing pages | R33, A4 | P4-17 | S | C→B cloud / B |
| P4-20 | Legal | R34 | P4-17 | S | C→B cloud / B |
| P4-21 | Verify only: emails and admin | R35, R36 | P4-16 | S | C local / B |
| **Phase 5 — Default-on and cleanup** | | | | | |
| P5-01 | Default on (keep `?hw_room=0` for one release) | C1 | Gate P4 | S | C local + Tre / A |
| P5-02 | Delete legacy: shared kit, nav, phone bars, footer | C2 | P5-01 + soak | M | B cloud / B |
| P5-03 | Delete legacy: story page | C2 | P5-01 + soak | M | B cloud / A |
| P5-04 | Delete legacy: reader | C2 | P5-01 + soak | S | B cloud / B |
| P5-05 | Delete legacy: home, auth, 404 | C2 | P5-01 + soak | M | B cloud / B |
| P5-06 | Delete legacy: explore, collections, archive, library | C2 | P5-01 + soak | M | B cloud / B |
| P5-07 | Delete legacy: weekly prompt, jobs | C2 | P5-01 + soak | S | B cloud / B |
| P5-08 | Delete legacy: communities, feed, messages, notifications | C2 | P5-01 + soak | M | B cloud / B |
| P5-09 | Delete legacy: profile, shop, wallet, premium | C2 | P5-01 + soak | M | B cloud / B |
| P5-10 | Delete legacy: studio, story manager, focus | C2 | P5-01 + soak | M | B cloud / B |
| P5-11 | Delete legacy: settings, guidebook, suggestions, launch, legal | C2 | P5-01 + soak | S | B cloud / B |
| P5-12 | Docs and rules merge | C3 | P5-02…P5-11 | S | A local / Tre |
| P5-13 | Retire unused tokens and assets | C4 | P5-12 | S | B cloud / B |

---

## 1. Objective, locked decisions, non-goals (brief §4.1)

**Objective.** Ship the Oct 11 Room direction to every user-facing surface in the ROLLOUT §1 inventory, without changing behaviour or data.
- **Content is the hero.** Each page gets only the atmosphere its level allows (none, tint-only, or scene).
- **Packs and times.** All four packs (ember, cinder, midnight, parchment) recolour the Room. Scene pages also change with time of day (Day, Dusk, Night). Non-scene pages use one Day look and one Dark look.
- **Flag-off is a zero diff.** While the flag is off, every page is pixel-identical to today.

**Locked decisions** (Tre). These are carried in and not reopened:
- **Art:** CSS, SVG and geometric only; no AI art.
- **Hourglass:** the Blender version is dropped; the hourglass is pure SVG.
- **Blender book stack:** approved, with an SVG fallback. It is the only raster prop: one per page, 40 KB maximum.
- **Cover generator:** ported to PHP.
- **`color-mix()`:** floor is Safari 16.2+ and Firefox 113+, with no precomputed fallback.
- **Home shelves:** rows 2–3 render lazily with the cheaper cover tier.
- **Packs:** all four from day one.
- **Lamp control:** Auto, Day, Dusk, Night.
- **Non-scene pages:** collapse to Day and Dark.
- **Shelf detail:**
  - hover-light, plus a click-to-open preview modal
  - a bottom sheet on phones
  - Follow, not Like
  - no first-lines strip

**Contract stance.** No change to AJAX actions, `hw_story_nonce`, REST routes, meta keys, shortcodes or JSON-LD.
- The only new keys are `hw_cover_palette` (post meta), `hw_room_time` (user meta and cookie) and `hw_room_beta` (user meta).
- Anything else that is additive needs a D-item approval first. This covers a new DTO field, a new POST field or a new response key (D2, D3).

**Non-goals.**
- No new features.
- No data or schema changes beyond the three keys.
- No AI or painted art, and no Recraft for the Room.
- No redesign of wp-admin (R36 is verify-only).
- No HTML email (R35 is a no-op; see §9.5 #13).
- No per-story Mood, ambient audio or seasonal rooms.
- No user-facing Effects control unless Tre asks for one (D7).
- No Room styling for the `?hw_ui=php` fallbacks of React hubs [ASSUMPTION A-07].
- No change to the chapter reader's own reading-theme system. The nav switch's existing reader sync is kept (§9.5 #33).

---

## 2. Repo, environment and where things land (brief §4.2)

### 2.1 Verified tree facts that shape the plan

**Repo and deploy**
- **Repo root is the WordPress root.** The repo holds `wp-content/` and ignores `/wp-admin/`.
- **Deploy Droplet** (`.github/workflows/deploy-droplet.yml`):
  - Runs on a push to `main`, or by dispatch, with `if: github.ref == 'refs/heads/main'`.
  - Fast-forwards `/var/www/hearthwrite`, rsyncs the Vite build into `kadence-child/app/`, and smoke-checks `hearthwrite.com`.
  - Only `main` reaches production. `develop` runs only on Tre's XAMPP: `C:\xampp\htdocs\WordPressWebsite`, served at `http://localhost/WordPressWebsite`.
  - The whole repo is checked out at the web root, so `docs/`, `infra/` and `design/` exist on the server too. Whether they are web-reachable is [VERIFY] in P0-03.
- **CI today:**
  - `infra-static.yml`: PHP 8.2 `php -l`, `hw-infra.php drift --ci --json`, PHPCS with ratchet, PHPStan, secret scan.
  - `php-tests.yml`: PHPUnit unit and integration, on MySQL 8.
  - `infra-browser-smoke.yml`: dispatch, nightly, or PRs touching `infra/browser/**`. Needs the `HW_BASE_URL` secret.
  - There is no frontend CI.

**Module loading and assets**
- **PHP modules load through guarded calls**, for example `if (!function_exists('hw_ui_theme_catalog')) { kchw_hw_require_child_php('HearthWriteUiTheme.php'); }` (`functions.php:284–286`).
  - If a WPCode snippet defines the same function first, the child module is silently skipped. That is why the live-copy check (§2.4) matters.
  - The loader flag `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` defaults to false in code (`functions.php:24–25`).
- **Asset serving:**
  - `kchw_hw_child_asset_ver()` busts the cache using the mtime of the `.min` sibling (`functions.php:1075–1090`).
  - `kchw_hw_serve_minified_asset()` swaps in `.min.css` or `.min.js` when that file exists, and otherwise serves the source (`:1109–1132`).
  - `npm run minify:theme` (`frontend/scripts/minify-theme.mjs`) regenerates every `.min.*` under `CSS/` and `JS/` on every run.
- **Base CSS chain:** `kchw-hw-design-tokens` → `kchw-hw-frontend-tokens` → `kchw-hw-theme-packs` → `kchw-hw-controls` (`functions.php:1274–1305`).

**Theme state**
- **Theme state lives in `PHP/HearthWriteUiTheme.php`:**
  - Packs: ember, midnight, parchment. `cinder` is sanitized to `ember` and saved as ember plus dark.
  - Meta: `hw_ui_theme`, `hw_ui_scheme`. Guest cookies: `hw_ui_theme_guest`, `hw_ui_scheme_guest`.
  - QA parameter: `?hw_theme=`.
  - `language_attributes` at priority 20 stamps `data-hw-theme` and `data-hw-scheme` on `<html>`.
  - A `#hw-ivory-hub-canvas` early-paint style is printed for ember + light on React hubs.
  - AJAX: `hw_ui_theme_save` with `hw_story_nonce`.
- **Theme toggle:** `JS/HearthWriteGlobalNav.js:30–110` toggles light and dark for any pack. It writes the guest cookies or calls the AJAX save, and syncs the reader through `HearthWriteChapterReader.setThemeFromSiteScheme()`.

**Feature flags and tests**
- **React flag precedent:** `hw_react_ui_qa_mode()` and `hw_react_flag_enabled()` (`PHP/HearthWriteCoreFoundation.php:1340–1381`). The order is QA parameter (admins, or any logged-in user under `WP_DEBUG`), then the constant, then the filter with default true. The Room flag copies this shape but defaults to **false**.
- **Tests:**
  - `phpunit-unit.xml.dist` runs `tests/unit/*Test.php` with WordPress mocked (2 tests today).
  - `phpunit-integration.xml.dist` runs `tests/integration`.
  - `infra/browser/` uses Playwright with projects desktop (1440×900), tablet (768×1024) and mobile (390×844), plus an `auth:admin` storage-state script.
  - `/infra/browser/test-results/`, `/infra/browser/playwright-report/` and `/infra/reports/` are all gitignored.

**Frontend**
- **Build:** Vite with 9 island inputs, output to `kadence-child/app/` (gitignored, built at deploy).
- **Storybook:** 10 with the a11y addon in `test: "todo"` mode. `THEME_PACKS` and `applyThemePack` are used only by Storybook (`frontend/src/theme/index.ts`, `.storybook/preview.tsx`).

**Story hero** (`PHP/HearthWriteStoryHeroRender.php`):
- `section.hw-story-page.hw-story-page--quiet-stage[data-hw-story-root]` (lines 137–143).
- Continue is `<a class="hw-primary-btn">` inside `.hw-action-row` (lines 214–221).
- Follow is `data-hw-action="toggle-interaction" data-type="follow"` (lines 225–238).
- Tabs are `nav.hw-tabs[data-hw-tabs]` (line 626), with panels from line 659.

**Pipeline** (`design/assets/pipeline/`; moved from `docs/design/room/assets/pipeline/` in P0-09)
- Standard-library Python for tokens, budget and dist. Python 3.10 or newer: the f-string backslashes in `covers.py` and `build_home_v2.py` were lifted out of the expressions in P0-09.
- `HW_CHROME` defaults to `/usr/bin/google-chrome`. `HW_FONTS` and `BLENDER` are environment-only. `run.sh` pins `SVGO` to `npx --yes svgo@3.3.5`.
- `hw_tokens.token_css()` emits `.hw-room[data-hw-theme="…"][data-hw-time="…"]` selectors (line 126). P0-10 changes that selector.

### 2.2 Where things land

| What | Where | State |
|---|---|---|
| Specs, plan, tracker, audits | `docs/design/room/` (`audits/` added by P1B-01) | exists; bundle committed in #123; doc corrections are P0-02 |
| Mockups (JPG only) | `docs/design/room/assets/{home,story-v3A}/`, `docs/design/room/assets/*.jpg` | exists (45 JPG files, 11.6 MB) |
| Generators, budgets, templates | `design/assets/pipeline/`, moved from `docs/design/room/assets/pipeline/` by P0-09 (matches ASSET-PIPELINE §2) | moved |
| Asset-set briefs | `design/assets/sets/<set-id>/` | set1–set3 `brief.md` copies landed in P0-09; later slices fill the fields |
| Built assets (committed, never hand-edited) | `wp-content/themes/kadence-child/assets/room/dist/`: `room-tokens.css`, `hw-defs.svg`, `partials/`, `covers/`, `props/`, `manifest.json` | planned (P0-10, then 1A) |
| Room PHP | `PHP/HearthWriteRoom.php` (flag, boot, enqueue, `hw_room_partial()`), `PHP/HearthWriteCoverPalette.php`, `PHP/HearthWriteRoomCovers.php` | planned |
| Room CSS for PHP surfaces | `CSS/HearthWriteRoomTokens.css` (page tokens), `CSS/HearthWriteRoom.css` (shared kit), `CSS/HearthWriteRoom<Surface>.css` per PHP surface; each enqueued only when that surface is on | planned [ASSUMPTION A-03] |
| Room React | `frontend/src/tokens/room.css`; `frontend/src/visual/room/`; Room blocks inside primitive/component CSS; section-level `room/*.css` loaded through a flag-gated dynamic import | planned [ASSUMPTION A-04] |
| Runtime cover cache | `wp-content/uploads/hw-room-covers/` (not in git) | planned [ASSUMPTION A-09] |
| Harness | `infra/browser/tests/room-*.spec.js`, `infra/browser/helpers/room-*.js`, new `room-*` projects in `infra/browser/playwright.config.js` | planned |
| Fixtures | `infra/bin/hw-room-fixtures.php` (refuses to run off localhost), `tests/fixtures/covers/`, `tests/fixtures/room-covers/` | planned |
| Guards and CI | `frontend/scripts/check-room-guards.mjs`, `frontend/scripts/room-token-contrast.mjs`, `.github/workflows/frontend-ci.yml`, `.github/workflows/room-assets-qa.yml` | planned |
| Local baselines and evidence | `infra/reports/room-baselines/<base-sha>/`, `infra/reports/room-evidence/<slice-id>/` (gitignored through `/infra/reports/`) | planned |

**Why the generators move out of `docs/`.** The brief puts the rehome in Phase 0, and ASSET-PIPELINE §2 already names `design/assets/` as the source location. A neutral top-level `design/` keeps generator code out of the documentation tree. Built output still goes only to the theme.

### 2.3 Branches, PRs, agents

- **Branches.** `develop` is the trunk. Each slice gets one branch, `room/<slice-id>-<slug>` (for example `room/p0-05-flag-core`), with a PR into `develop`.
  - Tre squash-merges, and the branch is deleted afterwards.
  - This replaces both `room/r1-story` (ROLLOUT §6) and `feat/room-<page>` (template).
  - There is no long-lived Room branch and no stacked branches. A slice starts only when all of its dependencies are merged.
- **`main`.** It changes only through `docs/closed-beta-promote.md`; §7.3 explains how promotes interact with the flag.
- **PR conventions.**
  - Title: `Room <slice-id>: <name>`.
  - Body: the evidence block from §5.2.
  - Size: about 600 changed lines at most. Generated `.min.*` files, `assets/room/dist/` and fixtures don't count.
- **Who runs where.**
  - **Cursor cloud agents** implement (Tier B or C).
  - **Local Cursor chat on Tre's machine** handles anything that needs XAMPP, untracked local files (P0-02), or output from production access.
  - **Code N Dev** pushes when a local run has to commit.
  - **Grok Bot** runs the design-side toolchain, including Blender; it does not push [ASSUMPTION A-12].

### 2.4 Confirming which copy is live (WPCode vs child-theme PHP)

Do this before editing PHP that has, or once had, a WPCode twin: story hero, shortcode or frontend JS, story page CSS, tracking, metrics, icons, core systems. P0-03 records the result for each environment in PROGRESS.md §Environment; afterwards, re-run it only if a promote changed snippets.

1. **Loader flag.** `wp-config.php` defines `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` as `true`. The code default is false (`functions.php:24–25`).
2. **Drift with WordPress loaded.** Run this from the site root:
   - XAMPP: `C:\xampp\php\php.exe infra\bin\hw-infra.php drift --ci`
   - Server: `php infra/bin/hw-infra.php drift --ci`

   `child_loader_flag` must PASS, and `wpcode_overlap` must PASS. Overlap means no **active** snippet defines `hw_table_name`, `hw_icon`, `hw_story_hero_shortcode`, `hw_ajax_track_chapter_open` or `hw_calculate_story_metrics` (`infra/checks/architecture/DriftCheck.php`). Without WordPress loaded, these checks report SKIP, which doesn't count.
3. **CSS and JS snippets.** Drift doesn't check these.
   - List active WPCode snippets of type CSS or JS, using `php wp-content/themes/kadence-child/tools/hw-wpcode-inventory.php` [VERIFY usage] or wp-admin's "Active" filter.
   - Record any that target `.hw-story-page`, `.hw-chapter-reader`, `.hw-global-nav`, `.hw-tabs` or `.hw-hero`. #445 "Story Page CSS v2" is the known suspect.
4. **Story pages.** Confirm snippet #434 is still the hero snippet on that environment. Its output is stripped only on singular stories (`functions.php:1661–1669`).
5. **If anything is active and overlapping,** the slice stops and reports it. Tre deactivates the snippet, or the slice accounts for it explicitly.

### 2.5 Local toolchain (read-only probe, 2026-10-11)

**Available**
- PHP 8.2.12 at `C:\xampp\php\php.exe`, with `gd` and `mbstring`. Imagick and intl are not loaded.
- Python 3.11.3 through `py` (PIL and numpy installed; Python Playwright is not). Note that `python` itself is the Microsoft Store stub.
- Git Bash at `C:\Program Files\Git\bin\bash.exe`.
- Node and Chrome.
- The graphify CLI is installed.

**Missing**
- Blender.
- Python ≥ 3.12.
- Font `.ttf` files for the pipeline.
- `graphify-out/`. Agents run `graphify update .` in their own checkout before exploring.

**Consequence.** On Windows, the pipeline's tokens, budget and dist modes can run after P0-09. Renders and Blender stay with Grok Bot or Linux CI.

---

## 3. Phases and slices (brief §4.3)

### 3.0 Conventions

- **Block fields.** Every slice block has ten fields: Maps, Goal, Files / areas, Inputs, Acceptance, Tests / evidence, Depends on (and what it can run in parallel with), Estimate, Runner, Risks.
- **Universal acceptance.** Every slice except the verify-only ones must also meet U1–U8:
  - **U1:** flag-off is a zero diff on the slice's routes (§6.6).
  - **U2:** `cd frontend && npm ci && npm run lint && npm run build` passes.
  - **U3:** theme CSS/JS edits ship their regenerated `.min.*` siblings, and no other output of the minify run.
  - **U4:** PHP edits pass CI (`infra-static.yml`, `php-tests.yml`).
  - **U5:** there is no contract change beyond §1.
  - **U6:** the slice's row in PROGRESS.md is updated in the same PR.
  - **U7:** any affected engineering doc is updated: `docs/css-system.md`, `docs/frontend-catalog.md`, or the surface's own doc.
  - **U8:** from P0-15 onwards, `node frontend/scripts/check-room-guards.mjs` passes.
- **Test tiers and tags.** T1, T2 and T3 are the matrix tiers in §6.2. Test tags are `@room-<surface>`.
- **"The kit"** means P1A-02 through P1A-11.
- **Starting order.**
  - Within a phase, a slice can start once its dependencies are merged.
  - The first slices of phase N also need the gate for phase N−1 (§7.2), unless Tre waives it in PROGRESS.md.
  - Audit and verify-only slices are exempt from the gate.
- **Estimates.** These are given three ways:
  - Size, using the brief's scale.
  - Agent runs: one run plus at most two fix rounds, unless stated otherwise.
  - Human touch points: minutes of Tre's time.

### 3.1 Phase 0 — Foundations

**Exit gate G-P0.**
- Flag-off is a zero diff on every route in `infra/browser/helpers/room-routes.js`.
- With `?hw_room=1`, the harness is green on the self-test page (`/privacy/` [ASSUMPTION A-06]).
- On localhost, LCP and CLS are advisory (recorded, not a fail). A production-like run with those budgets enforced is a follow-up, not a blocker for this gate.
- Tre has approved P0-01.
- PROGRESS.md §Environment is filled in.

#### P0-01 · Precedence and Room-rule amendment (isolated)
- **Maps:** G0.1. This slice also adds the Room rules and `context-routing` to the Engineering-Docs index.
- **Goal:** Make the always-on brand lock and the landed Room rule agree with the Oct 11 decisions. The change applies **to Room surfaces only**, so no later slice has to stop on a rule conflict.
- **Files / areas:** No code.
  - `.cursor/rules/Hearthwrite-Design-Precedence.mdc`: append one scoped section, "Room surfaces (flag on)". Every existing lock stays word-for-word.
  - `.cursor/rules/Hearthwrite-Room-Design.mdc`: replace the superseded bullets listed in §8.3.
  - `.cursor/rules/Hearthwrite-Engineering-Docs.mdc`: add index rows for Room-Design, Room-Rollout, Room-Assets, Room-Verification and context-routing.
  - `docs/design/room/PROGRESS.md`: update the row.

  Only this slice and P5-12 may edit the first two files.
- **Inputs:**
  - §8.3, which has the amendment text ready to paste
  - PLANNING-BRIEF §2
  - the architecture doc's "Oct 11 revision" table
  - the SHELF-DETAIL-OPTIONS banner
  - Tre's answer to D5
- **Acceptance:**
  1. Flag-off locks are unchanged, and the new text is one scoped section.
  2. Every item in the §8.3 checklist is covered.
  3. `rg -n -i "bookplate|flyleaf|wisps only|port geometry" .cursor/rules` finds nothing outside a dated "superseded" note.
  4. Tre approves the wording in the PR.
  5. No other files change.
- **Tests / evidence:** The reviewer diffs the change against §8.3. The `rg` output goes in the PR.
- **Depends on:** None, but it needs D5. It can run in parallel with P0-02 through P0-05 and P0-11.
- **Estimate:** S.
  - Tier A drafts it in one run.
  - Tre spends 20–30 minutes on the wording.
  - Tier C commits it.
- **Runner:**
  - Tier A drafts it in local Cursor chat.
  - Tre approves it.
  - It is committed through Code N Dev.

  Review: Tre.
- **Risks:**
  - Accidentally loosening a flag-off lock. Mitigation: add only the one scoped section.
  - Rule text drifting away from the docs. P5-12 merges them back.

#### P0-02 · Bundle docs into the repo, plus doc corrections
- **Maps:** G0.2. It also records that G0.9 is done.
- **Goal:** Commit the Oct 11 bundle and this planning pass, so that every agent reads tracked files. Fix the mechanical doc errors listed in §9.5.
- **Files / areas:**
  - **Commit** every untracked or modified file under `docs/design/room/` in `C:\Users\Tre\hr-room-plan`:
    - The bundle docs: ASSET-PIPELINE, HANDOFF-TO-CODE-N-DEV, PLANNING-BRIEF, ROLLOUT-CHECKLIST, SHELF-DETAIL-OPTIONS, STORY-PAGE-SPEC.
    - The planning files: README, IMPLEMENTATION-PLAN, PROGRESS.
    - The asset folders and notes: `assets/home/`, `assets/story-v3A/`, `assets/pipeline/` (moved to `design/assets/pipeline/` by P0-09), `assets/README-bundle.md`.
    - The real edits to HEARTHWRITE-DESIGN-ARCHITECTURE, PAGE-REDESIGN-PLAN and `assets/README.md`.
  - **Also commit** `.cursor/rules/Hearthwrite-Room-{Rollout,Assets,Verification}.mdc`.
  - **Correct the doc text** (text only, no code):
    - Change `.png` mockup references to `.jpg` in the architecture doc, PAGE-REDESIGN-PLAN and `assets/README.md`, and restore the links in `assets/README.md`.
    - Put a banner at the top of PAGE-REDESIGN-PLAN.md and each `prompts/*.md`: "Superseded where it conflicts — see IMPLEMENTATION-PLAN".
    - Set the raster limit to "1 prop, ≤ 40 KB per page" in ASSET-PIPELINE §1.3, §3.2 and §6, ROLLOUT §3A and `templates/REVIEW-CHECKLIST.md`.
    - Add the D6 budget note to architecture §5.6 and ROLLOUT S1.9.
    - In ROLLOUT:
      - R3 → "hover-light + preview modal (SHELF-DETAIL-OPTIONS)".
      - R10 → "retired; 301 to Collections".
      - R27 → key `create-story`.
      - R35 → "no-op; all mail is plain text".
      - §7 → Cinder is already in the release checklist.
      - §6 → branch naming follows §2.3 of this plan.
    - In STORY-PAGE-SPEC:
      - `--hw-nav-h` → `--hw-global-nav-h`.
      - `data-hw-action="continue"` → `a.hw-primary-btn` inside `.hw-action-row`.
      - `hw_hero_get_reviews()` → the existing review helpers (§9.5 #11).
  - **Leave unstaged** the 18 snippet files whose only change is CRLF line endings.
- **Inputs:**
  - the doc-only rows of §9.5
  - `git status` in `C:\Users\Tre\hr-room-plan`
- **Acceptance:**
  - `git diff --ignore-cr-at-eol --stat` shows no file whose only change is line endings.
  - Every README link resolves.
  - `rg -n "\.png\b" docs/design/room --glob "*.md"` returns only intentional references.
  - No code files and no other rule files change.
- **Tests / evidence:** `git diff --stat` and the `rg` output go in the PR.
- **Depends on:** None. It can run in parallel with P0-01 and P0-03 through P0-05.
- **Estimate:** S. One run; 10–15 minutes of Tre's time.
- **Runner:** Tier C, run **locally**, because the untracked files exist only on Tre's machine. It commits through Code N Dev. Review: Tier B.
- **Risks:**
  - 12.3 MB of JPGs enter git history. They enter once, and the repo has no LFS.
  - The bundle reaches the production disk through the deploy. P0-03 checks whether it is web-reachable.

#### P0-03 · Live-copy and environment audit (no code)
- **Maps:** This is a prerequisite for G0.10. It resolves the production [VERIFY] items and feeds O1.
- **Goal:** Record which copies are live in each environment, and how production differs from XAMPP, before any Room PHP or CSS reaches `main`.
- **Files / areas:** Only `docs/design/room/PROGRESS.md` §Environment.
- **Inputs:**
  - §2.4 of this plan
  - `docs/ops-runbook.md` (sections "Staging parity" and "Code gate")
  - `docs/closed-beta-promote.md`
- **Steps:** Tre does the server steps over SSH, about 30 minutes. The agent prepares the checklist and records the results.
  1. On the server, in `/var/www/hearthwrite`:
     - `php infra/bin/hw-infra.php drift --ci --json`: record `child_loader_flag` and `wpcode_overlap`.
     - `php wp-content/themes/kadence-child/tools/hw-wpcode-inventory.php` [VERIFY usage]: record the status of #432–#445, #568 and #574–#589, including the CSS/JS snippets.
  2. `grep -nE "KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP|SCRIPT_DEBUG|WP_DEBUG|HW_ROOM" wp-config.php`.
  3. `php -v`, then `php -m | grep -Ei "gd|imagick|intl"`.
  4. Check for a page cache or CDN: `curl -sI https://hearthwrite.com/` and look for `cache`, `cf-`, `x-cache` and `age`. This decides whether time stamps rendered on the server are safe.
  5. Check that `curl -sI https://hearthwrite.com/docs/design/room/README.md` returns 403 or 404. Do the same for `/infra/bin/hw-infra.php`.
  6. Confirm the launch pages exist: `/creators/`, `/migrate-from-royal-road/`, `/originality/`, `/how-rankings-work/`.
  7. On XAMPP:
     - `git -C C:\xampp\htdocs\WordPressWebsite remote -v` and `git -C … status -sb`: confirm the site is a working copy of GhostTG/HearthWrite.
     - Record its `wp-config.php` flags.
  8. Confirm the XAMPP version of steps 1–3: `C:\xampp\php\php.exe infra\bin\hw-infra.php drift --ci`.
- **Acceptance:**
  - All eight rows are filled in and dated.
  - Any active snippet that overlaps a file a Room slice will touch is filed as a blocker on P1B-02 (story) or P1B-09 (reader).
  - The page-cache result is recorded against risk R-24.
- **Tests / evidence:** Command outputs pasted, with secrets redacted.
- **Depends on:** None. It can run in parallel with everything else in Phase 0.
- **Estimate:** S. One Tier C run, plus 30–45 minutes of Tre's time.
- **Runner:** Tier C in local Cursor chat; Tre runs SSH. Review: Tre.
- **Risks:**
  - Only Tre has production access.
  - Drift checks report SKIP when WordPress isn't loaded, so both steps 1 and 8 must run from the site root.

#### P0-04 · Cormorant Garamond fonts
- **Maps:** G0.3.
- **Goal:** Self-host Cormorant Garamond in three faces (500, 600, Italic 400) with Latin and Latin-Ext subsets, using `font-display: swap`. A browser fetches them only after a Room page uses them.
- **Files / areas:**
  - `wp-content/themes/kadence-child/assets/fonts/` — the new WOFF2 files, following the existing hashed naming pattern [VERIFY pattern], plus `OFL-CormorantGaramond.txt` [ASSUMPTION A-10].
  - `wp-content/themes/kadence-child/CSS/HearthWriteFonts.css` and `.min.css` — `@font-face` rules with `unicode-range`.
  - `frontend/src/tokens/typography.css` — define `--hw-font-heading-room`; nothing uses it until P0-08.
  - `docs/css-system.md` — the fonts list.
- **Inputs:**
  - G0.3
  - D6 (the font byte budget)
  - the OFL source files from the official Cormorant release (a download, not an install)
- **Acceptance:**
  - Pages with the flag off request no new fonts.
  - The total WOFF2 size is recorded against D6.
  - A Storybook specimen renders all three faces.
  - Nothing preloads them yet; P0-05 does that, gated by the flag.
- **Tests / evidence:** Check the T3 network panel on `/` and one story page with the flag off: no Cormorant requests. Run `npm run build`.
- **Depends on:** None, but it needs D6. It can run in parallel.
- **Estimate:** S. One run; 5 minutes of Tre's time.
- **Runner:** Tier C cloud agent. Review: Tier B.
- **Risks:** The Latin-Ext subsets add weight (D6).

#### P0-05 · Room flag core
- **Maps:** G0.5, part a.
- **Goal:** One server-side source of truth for "is the Room on, for this request and this surface". It stamps `<html>` and `<body>` only when the Room is on, and is a strict no-op otherwise.
- **Files / areas:**
  - **NEW** `wp-content/themes/kadence-child/PHP/HearthWriteRoom.php`:
    - **`hw_room_ui_qa_allowed()`** returns true for:
      - users with `manage_options`
      - any logged-in user when `WP_DEBUG` is true
      - any visitor when `defined('HW_ROOM_QA_ANY_VISITOR') && HW_ROOM_QA_ANY_VISITOR`. This is local-only and lets the harness render guest states [ASSUMPTION A-05].
    - **`hw_room_ui_enabled()`** is cached per request and returns false in wp-admin unless `wp_doing_ajax()`. It checks, in order:
      1. `?hw_room=1|0`, if QA is allowed
      2. the `HW_ROOM_UI` constant
      3. the current user's `hw_room_beta` meta
      4. `apply_filters('hw_room_ui_enabled', false)`
    - **`hw_room_surface_enabled(string $surface)`** returns `hw_room_ui_enabled()` AND `apply_filters('hw_room_surface_enabled', hw_room_surface_default($surface), $surface)`. By default every surface is on; when the optional `HW_ROOM_SURFACES` constant (a comma list) is defined, only listed surfaces are on. This supports the ramp [ASSUMPTION A-08].
    - **`language_attributes`** at priority 21 (after UiTheme's 20) appends `data-hw-room="1"` only when the Room is on.
    - **`body_class`** adds `hw-room` only when the Room is on.
    - **`wp_enqueue_scripts`** at priority 11 enqueues `kchw-hw-room-tokens`, depending on `kchw-hw-controls`, only when the Room is on.
    - **`wp_head`** at priority 1 adds `<link rel="preload">` for Cormorant 600 Latin, only when the Room is on and the file is readable.
  - **NEW** `CSS/HearthWriteRoomTokens.css` and `.min.css`: a header comment plus an empty `html[data-hw-room="1"]{}` block, filled in by P0-08.
  - **EDIT** `functions.php` after line 286: `if (!function_exists('hw_room_ui_enabled')) { kchw_hw_require_child_php('HearthWriteRoom.php'); }`.
  - **NEW** `tests/unit/RoomFlagTest.php`.
  - **Docs:**
    - `docs/frontend-architecture.md` — add a row for `HW_ROOM_UI` to the flags table
    - `docs/css-system.md` — the Room attribute and class
- **Inputs:**
  - ROLLOUT G0.5
  - architecture §8.4 (flag layers)
  - `hw_react_flag_enabled()` (`HearthWriteCoreFoundation.php:1340–1381`) as the pattern
- **Acceptance:**
  1. **Flag off** (no constant, no QA parameter, no beta meta): page source for `/`, one story and one chapter is byte-identical to before, after stripping nonces and version strings. No new requests.
  2. **`?hw_room=1` as an admin:**
     - `<html>` has `data-hw-room="1"`, and `<body>` has `hw-room`.
     - `kchw-hw-room-tokens` loads after `kchw-hw-controls`.
  3. **Overrides:** `?hw_room=0` beats `HW_ROOM_UI=true`. A guest's `?hw_room=1` is ignored unless the local QA constant is set. wp-admin is never stamped.
  4. **Unit tests** cover:
     - the precedence of QA parameter, constant, meta and filter
     - surface defaults
     - the `HW_ROOM_SURFACES` parsing
- **Tests / evidence:**
  - `vendor/bin/phpunit -c phpunit-unit.xml.dist --filter RoomFlag`.
  - T3 smoke on XAMPP: three pages, flag on and off.
  - A diff of the page source, pasted into the PR.
- **Depends on:** None. It can run in parallel with P0-01 through P0-04 and P0-11.
- **Estimate:** M. One run plus at most two fixes; Tre spends 15 minutes on review and 10 on XAMPP.
- **Runner:** Tier B cloud agent. Verify: local Tier C. Review: Tier B.
- **Risks:**
  - UiTheme's `language_attributes` regex also rewrites attributes. Room runs after it, appends only, and never duplicates an attribute.
  - A guarded `require` means a stale WPCode copy can't define `hw_room_*`, because none exists.

#### P0-06 · Time, scheme and pack boot
- **Maps:** G0.5, part b.
- **Goal:** With the Room on, the first paint already shows the right time, scheme and pack. Ember is light by Day and dark at Dusk and Night. The other packs are dark (D1). The server boots from the `hw_tz` cookie, a tiny inline head script corrects it before paint, and `data-hw-fx` is set as well.
- **Files / areas:**
  - **EDIT** `PHP/HearthWriteRoom.php`:
    - **`hw_room_time_pref()`** returns `auto`, `day`, `dusk` or `night`. It reads, in order:
      1. QA `?hw_room_time=` (when QA is allowed)
      2. user meta `hw_room_time` (logged-in users)
      3. the `hw_room_time` cookie (guests)
      4. `auto`
    - **`hw_room_resolve_time($pref, int $hour)`** is pure. Bounds come from `apply_filters('hw_room_time_bounds', ['day' => 6, 'dusk' => 17, 'night' => 21])`: 6–16 is day, 17–20 dusk, and everything else night, with hour 5 counting as dusk [ASSUMPTION A-11; tunable].
    - **Server hour** comes from the `hw_tz` cookie, validated against `timezone_identifiers_list()`. A first-time guest boots as `dusk`.
    - **`hw_room_pack_current()`** wraps `hw_ui_theme_current()`. When the Room is on, it returns `cinder` if the stored, guest or QA value is `cinder` (D1).
    - **`hw_room_scheme_for($pack, $time)`** returns:
      - for ember: light by day, dark at dusk and night
      - for cinder, midnight and parchment: dark (D1)
    - **`language_attributes`** at priority 21, only when the Room is on:
      - replaces `data-hw-scheme`
      - re-stamps `data-hw-theme="cinder"` when it applies
      - adds `data-hw-time` on scene surfaces only
      - adds `data-hw-fx` as `full`, or the QA value from `?hw_fx=off|lite|full`
    - **`wp_head`** at priority 0, only when the Room is on, prints an inline script of about 15 lines. It:
      - re-resolves `auto` from the local hour
      - writes the `hw_tz` cookie (1 year, SameSite=Lax, Secure on https)
      - sets `data-hw-fx="lite"` when any of these hold: `prefers-reduced-motion`, `prefers-reduced-transparency`, `prefers-contrast: more`, `navigator.connection.saveData`, `deviceMemory ≤ 2`, or `hardwareConcurrency ≤ 2`
      - removes `#hw-ivory-hub-canvas` when the resolved scheme is dark
      - re-runs on a `pageshow` event that is `persisted`
  - **EDIT** `PHP/HearthWriteUiTheme.php`: no behaviour change while the flag is off. Add a Room-aware read helper only if `hw_room_pack_current()` can't wrap the existing functions [VERIFY while implementing].
  - **NEW** `tests/unit/RoomTimeTest.php`:
    - the hour boundaries 4, 5, 6, 16, 17, 20, 21
    - preference overrides
    - the pack-to-scheme map
    - rejection of an invalid `hw_tz`
  - **Docs:** `docs/css-system.md`, covering the attributes, the scheme map and the QA parameters.
- **Inputs:**
  - architecture §3.3 and §8.4
  - STORY-PAGE-SPEC §6 (non-scene pages read only the scheme)
  - D1
- **Acceptance:**
  1. With Lamp on Auto and network throttled to Slow 3G, there is no wrong-scheme flash for:
     - a guest's first visit at 10:00 local, which boots as dusk and must correct to day before first paint
     - a logged-in user with Lamp set to Night
  2. Ember Day keeps the ivory early-paint canvas; a dark scheme removes it.
  3. Non-scene pages never carry `data-hw-time`.
  4. The reader's own theme is unchanged.
  5. With the flag off, the page source is byte-identical (no inline script, no new attributes).
  6. Unit tests pass.
- **Tests / evidence:**
  - Unit tests.
  - T3 on `/`, a story page and `/privacy/`, at the matrix QA URLs.
  - One Playwright check reading `document.documentElement.dataset` after load and at `domcontentloaded`.
- **Depends on:** P0-05, and needs D1.
- **Estimate:** M. One run plus at most two fixes; Tre spends 20 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A** (boot order, caching and the security of cookie parsing).
- **Risks:**
  - A full-page cache would freeze server-rendered time (R-24, P0-03).
  - Two `wp_head` priority-0 callbacks run in load order: UiTheme first, then Room. The script runs after the ivory style and removes it when needed.

#### P0-07 · Lamp control and nav switch
- **Maps:** G0.5, part c. Also the control half of R30 (P4-16 does the page skin).
- **Goal:** With the Room on, users choose Auto, Day, Dusk or Night in two places: Settings › Appearance, and the nav switch, which cycles through the options and shows an "A" badge for Auto. Guests use a cookie; signed-in users use meta. Cinder is selectable. With the flag off, the switch behaves exactly as it does today.
- **Files / areas:**
  - **`PHP/HearthWriteUiTheme.php`** — in `hw_ui_theme_save`, accept an optional `room_time` field (`auto|day|dusk|night`) and store it in `hw_room_time` meta. When the request says the Room is on, store `cinder` as typed, with scheme `dark`. Flag-off reads still fold it to ember dark, so nothing changes visually.
    - The response gains a `room_time` key (D2).
    - Nonce `hw_story_nonce` and the registry limit (`HearthWriteAjaxRegistry.php:321`) are unchanged.
  - **`PHP/HearthWriteSettings.php`** — inside the Appearance section, only when the Room is on: a Lamp segmented control, a Cinder option, and the helper line "Dusk and Night change the room scenes; other pages use one dark look" [VERIFY section anchor].
  - **`JS/HearthWriteSettings.js`** and `.min.js` — post `room_time` next to `theme`; the existing call is at line 98.
  - **`PHP/HearthWriteGlobalNav.php`** — around line 913 (`data-hw-theme-mode`), only when the Room is on: the badge element and `aria-label` text.
  - **`JS/HearthWriteGlobalNav.js`** and `.min.js`, lines 30–110 — when `html[data-hw-room="1"]` is set:
    - cycle Auto → Day → Dusk → Night
    - write the `hw_room_time` cookie for guests, or post `room_time` for users
    - update `data-hw-time` and `data-hw-scheme` live
    - keep calling `setThemeFromSiteScheme(resolvedScheme)`
  - **`CSS/HearthWriteGlobalNav.css`** and `.min.css` — badge style scoped to `body.hw-room`.
  - **Docs:**
    - `docs/ajax-endpoints.md` — the optional field and response key on `hw_ui_theme_save`
    - `docs/account-settings.md`
- **Inputs:**
  - the Oct 11 decisions (Lamp)
  - architecture §3.4
  - D2 and D7
- **Acceptance:**
  1. With the flag off, the switch toggles light and dark with the same cookies and the same AJAX payload; verify by diffing the request in DevTools.
  2. With the flag on:
     - The cycle works for a guest (cookie) and a user (meta) and survives a reload.
     - Settings and nav stay in sync.
     - Keyboard operation works, with a polite `aria-live` label announcement.
     - The reader sync still fires on chapter pages.
  3. The nonce and the action name are unchanged.
- **Tests / evidence:**
  - T3 on `/`, a chapter page and `/settings/`, as a guest and as a signed-in user.
  - Network log screenshots with the flag on and off.
  - `rg -n "hw_ui_theme_save" wp-content/themes/kadence-child --glob "!*.min.*"` showing that no new action names appear.
- **Depends on:** P0-06, and needs D2.
- **Estimate:** M. One run plus at most two fixes; Tre spends 15 minutes on review and 10 on XAMPP.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:**
  - The nav JS (952 lines), PHP and CSS are edited again in P1A-04 and P1A-05. Land this slice first and keep the edit small.
  - The response gains a key: an additive contract change that needs D2.

#### P0-08 · Page palette tokens (`--hw-pg-*`)
- **Maps:** G0.4, part a.
- **Goal:** Define the hand-authored page-token contract for 4 packs × Day/Dark, mirrored in React and PHP. It exists only under `html[data-hw-room="1"]`.
- **Files / areas:**
  - **NEW** `frontend/src/tokens/room.css`, imported last in `frontend/src/tokens/index.css`.
  - **EDIT** `wp-content/themes/kadence-child/CSS/HearthWriteRoomTokens.css` and `.min.css` — the PHP mirror.
  - **Tokens defined**, each pack × scheme block keyed on `html[data-hw-room="1"][data-hw-theme=…][data-hw-scheme=…]`:
    - base colours: `--hw-pg-bg`, `--hw-pg-tint`, `--hw-pg-accent`, `--hw-pg-on-accent`, `--hw-pg-text`, plus their `-rgb` twins
    - derived colours: `--hw-pg-muted`, `--hw-pg-faint` (alpha ≥ .55 on dark, ≥ .66 on day), `--hw-pg-ghost`, `--hw-pg-line`, `--hw-pg-line-soft`, `--hw-pg-surf`, `--hw-pg-glow`
    - Room type scale tokens: Cormorant headings with a Lora Italic fallback
    - motion tokens, zeroed under `[data-hw-fx="off"]`
    - z-index tokens: nav 50, reader pill 60, sheets 70, toasts 80 (architecture §4.1)
    - Ember Day uses `#8f4027` for accent text on ivory (architecture §2.5)
  - **EDIT** `frontend/src/theme/index.ts` — add `cinder` to `THEME_PACKS`, add a `ThemeScheme` type, and make `applyThemePack()` stop folding cinder when `room` is true. Only Storybook uses these, which has been verified.
  - **EDIT** `frontend/.storybook/preview.tsx` — globals for pack ×4, scheme, room on/off and time.
  - **NEW** `frontend/src/tokens/RoomTokens.stories.tsx` — a swatch table with contrast numbers.
  - **NEW** `frontend/scripts/room-token-contrast.mjs` — no dependencies; parses both token files and prints the contrast table.
  - **Docs:** `docs/css-system.md` and `docs/frontend-catalog.md`, adding a "Room page palette" token group.
- **Inputs:**
  - `docs/design/room/assets/snippets/room.tokens.css` (the reference)
  - STORY-PAGE-SPEC §4 (pack defaults)
  - the architecture doc §2.1 and §2.5
  - D1
- **Acceptance:**
  1. Hex values appear only in these two token files.
  2. The contrast script shows, for each of the 8 pack × scheme combos (or the 5 used ones per D1):
     - text on bg ≥ 7:1 (target; 4.5:1 is the minimum)
     - muted and faint text ≥ 4.5:1
     - accent on bg ≥ 4.5:1
     - on-accent on accent ≥ 4.5:1
     - focus ring ≥ 3:1
  3. With the flag off, the computed styles of sample nodes are unchanged.
  4. No legacy token name is redefined. Specifically, the `!important`-pinned `--hw-accent-strong` family (`HearthWriteThemePacks.css:624–630`) is left alone.
  5. The React and PHP `--hw-pg-*` declarations are identical. The P0-15 guard checks this from then on.
- **Tests / evidence:**
  - `node frontend/scripts/room-token-contrast.mjs` output pasted into the PR.
  - Storybook build.
  - T3, flag on and off.
- **Depends on:** P0-01, which must land first because it defines the contract, and P0-05. Needs D1.
- **Estimate:** M. One run plus at most two fixes; Tre spends 20 minutes checking swatches.
- **Runner:** Tier B cloud agent. Review: **Tier A**, because the token contract feeds every later slice.
- **Risks:**
  - The two mirror files can drift apart, as `packs.css` and `ThemePacks.css` do today. The P0-15 guard catches it.
  - Contrast margins are thin, at 4.60–4.85 (R-09).

#### P0-09 · Pipeline rehome and portability
- **Maps:** The brief's Phase 0 item "pipeline rehome". It is a prerequisite for A1–A3.
- **Goal:** Move the generators to `design/assets/pipeline/` and make them runnable in two places:
  - on Linux CI, for every mode
  - on Tre's Windows machine through Git Bash, for the tokens, budget and dist modes
- **Files / areas:**
  - **Move** (moved by this slice): `git mv docs/design/room/assets/pipeline design/assets/pipeline` — the whole folder: `run.sh`, `py/`, `blender/`, `templates/`, `budgets.json`, `svgo.config.mjs`, `.gitignore`.
  - **NEW** `design/assets/README.md` — the caption table plus a pointer to the mockups in `docs/design/room/assets/`.
  - **NEW** `design/assets/sets/set1-shared-kit/`, `set2-covers/` and `set3-home-scene/`, each with a brief copied from `templates/ASSET-SET-BRIEF.md`.
  - **EDIT** `py/covers.py:43`, plus any other f-string with a backslash in an expression, so the code runs on Python 3.10 or newer.
  - **EDIT** `py/qa_assets.py`, `py/shot9.py`, `py/shot_clip.py` and `py/contrast_probe.py` — read the Chrome path from `HW_CHROME`, defaulting to `/usr/bin/google-chrome`.
  - **EDIT** `run.sh`:
    - make `HW_FONTS` and `BLENDER` environment-only, with clear errors when they're missing
    - pin `SVGO` to `npx --yes svgo@<pinned>` [VERIFY version]
  - **Path updates** in:
    - the docs: ASSET-PIPELINE, HANDOFF, ROLLOUT, README
    - the globs of the three new Room rules
- **Inputs:**
  - ASSET-PIPELINE §2 and §3
  - §2.5 of this plan (the toolchain facts)
- **Acceptance:**
  1. `bash design/assets/pipeline/run.sh tokens` and `qa-budget` run under Python 3.11 in Git Bash and under Python 3.12 on Linux.
  2. `HW_DIST=<tmp> python3 py/dist_build.py --no-svgo` produces the same output as before the move. Only `manifest.json` times may differ.
  3. `rg -n "docs/design/room/assets/pipeline"` finds no references outside a "moved" note.
  4. `build/` stays gitignored.
- **Tests / evidence:** Outputs from both runs. A diff of `dist/` before and after the move (no differences).
- **Depends on:** P0-02, which commits the folder first.
- **Estimate:** S. One run; 10 minutes of Tre's time.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:**
  - `qa_assets.py` render and diff modes still need Linux with Playwright and PIL, so they run in CI or with Grok Bot only.
  - Editing the new Room rules' globs is allowed. They are not the precedence rule or the Room-Design rule.

#### P0-10 · Scene tokens into dist
- **Maps:** G0.4, part b.
- **Goal:** Generate `--hw-room-*`, the intensity variables and `--hw-spine-N` for 4 packs × 3 times, and serve them only on scene surfaces.
- **Files / areas:**
  - **EDIT** `design/assets/pipeline/py/hw_tokens.py:126` — change the selector to `:root[data-hw-room="1"][data-hw-theme="{p}"][data-hw-time="{t}"]`. Today's `.hw-room[…]` can't match: the boot puts the attributes on `<html>` and the class on `<body>`.
  - **NEW** `wp-content/themes/kadence-child/assets/room/dist/room-tokens.css` and `manifest.json`, produced by `HW_DIST=wp-content/themes/kadence-child/assets/room/dist bash design/assets/pipeline/run.sh tokens` [VERIFY that the target writes to `HW_DIST`]. The generated header says "do not edit".
  - **EDIT** `PHP/HearthWriteRoom.php`:
    - add `hw_room_scene_surfaces()`, returning `['home', 'auth', 'library', 'weekly-prompt']`
    - enqueue `kchw-hw-room-scene-tokens`, versioned with `manifest.json`'s `version`, only when one of those surfaces is enabled
  - **Docs:**
    - an ASSET-PIPELINE §2 note: scene tokens are generated in `dist/`, and page tokens live in `room.css`. This resolves §9.5 #25.
    - `docs/css-system.md`
- **Inputs:**
  - ASSET-PIPELINE §2 and §4
  - `budgets.json`
  - architecture §3.3
- **Acceptance:**
  1. There are 12 blocks, and the gzip size is under 9,000 B (`qa_assets.py budget`).
  2. On `/?hw_room=1&hw_room_time=night`, `getComputedStyle(document.documentElement).getPropertyValue('--hw-room-wall')` resolves to a value [VERIFY var name].
  3. Non-scene pages and flag-off pages don't request the file.
- **Tests / evidence:** The budget output. One Playwright evaluate call.
- **Depends on:** P0-06 (the time attribute) and P0-09.
- **Estimate:** S. One run; 5 minutes of Tre's time.
- **Runner:** Tier B cloud agent, on Linux with Python 3.12. Review: Tier B.
- **Risks:** Generated selectors and the boot can drift apart again. P0-13 adds a permanent check.

#### P0-11 · Cover palette algorithm and fixtures
- **Maps:** G0.6, part a.
- **Goal:** Write a deterministic, pure-PHP function that turns a cover image into the `hw_cover_palette` v2 array, with every contrast guard applied. It is not wired to any hooks yet.
- **Files / areas:**
  - **NEW** `PHP/HearthWriteCoverPalette.php`:
    - `hw_cover_palette_compute($attachment_id_or_path): array`
    - pure helpers: `hw_cp_srgb_to_oklch()`, `hw_cp_oklch_to_srgb()`, `hw_cp_contrast()`, `hw_cp_kmeans(array $px, int $k = 4)`, `hw_cp_clamp_tint()`, `hw_cp_accent_walk()`, `hw_cp_pack_fallback(string $pack)`
    - imaging: a GD downscale to 64 px, with Imagick used only if loaded
    - clamps:
      - tint: L 38–55 %, C ≥ .06
      - `bg_dark`: L 10–13 %, C ≤ .03
      - `bg_light`: L 96–97 %, C ≤ .015
    - accents and on-accents for `ember_dark`, `ember_light`, `cinder`, `midnight`, `parchment`
    - guards:
      - text ≥ 7:1
      - accent ≥ 4.5:1 against both bg and glow
      - on-accent ≥ 4.5:1
      - if a guard fails, fall back to the pack value
    - hue guard and purple policy via `apply_filters('hw_cover_palette_hue_policy', …)` (D5)
    - a `functions.php` require guarded by `function_exists`
  - **NEW** `tests/unit/CoverPaletteTest.php`.
  - **NEW** `tests/fixtures/covers/make-fixtures.php` — generates seven deterministic 96×144 PNGs with GD: teal, crimson, violet, greyscale, very bright, very dark and two-tone. A missing cover is handled as a separate test case.
  - **Golden colour-math values** from the Python `hw_tokens.to_oklch` / `contrast`, for parity.
- **Inputs:**
  - STORY-PAGE-SPEC §4.3
  - architecture §8.4
  - D5
- **Acceptance:**
  1. The output is deterministic for every fixture.
  2. Every guard holds for every fixture against all 5 pack keys; the tests assert the contrast values.
  3. The violet fixture follows D5.
  4. Computing one cover takes under 150 ms on XAMPP [ASSUMPTION].
  5. PHPStan and PHPCS pass, with no new ratchet errors.
- **Tests / evidence:** PHPUnit output and a table of fixture results in the PR.
- **Depends on:** None, but needs D5. It can run in parallel with P0-01 through P0-08.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A**, for correctness of the colour maths.
- **Risks:**
  - GD on production is [VERIFY] (P0-03).
  - k-means can be unstable. Fix that with seeded initial centroids, sorted by population.

#### P0-12 · Cover palette hooks and backfill
- **Maps:** G0.6, part b.
- **Goal:** Compute and store `hw_cover_palette` whenever a story cover changes, and backfill existing stories. The current JS sampler stays as the fallback.
- **Files / areas:**
  - **EDIT** `PHP/HearthWriteCoverPalette.php`:
    - Watch `added_post_meta`, `updated_post_meta` and `deleted_post_meta` for `_thumbnail_id` on post type `story`. The cover is the featured image (`HearthWriteHomepage.php:195`).
    - On a change, schedule `wp_schedule_single_event(time() + 5, 'hw_cover_palette_compute_event', [$story_id])`.
    - The handler writes the JSON v2 meta.
    - Register WP-CLI `wp hearthwrite room palette-backfill [--batch=50] [--dry-run]`, following the `WP_CLI::add_command('hearthwrite …')` pattern (`HearthWriteRatings.php:991`).
  - **EDIT** `JS/HearthWriteStoryFrontendJS.js` and `.min.js` — skip the sampler when the hero carries `data-hw-palette="meta"`. That attribute is stamped by P1B-02, so this slice only adds the guard.
  - **Docs:**
    - `docs/pods-schema.md` or `docs/database-schema.md` — the `hw_cover_palette` meta
    - `docs/story-page-system.md`
- **Inputs:** STORY-PAGE-SPEC §4.3 and §9.
- **Acceptance:**
  1. Changing a cover on XAMPP writes the meta within one cron tick.
  2. The backfill dry run lists N stories, and a real run fills them.
  3. With no meta, the sampler still runs as it does today.
  4. Pages with the flag off are unchanged.
- **Tests / evidence:** WP-CLI output on XAMPP. A unit test for the scheduling guard.
- **Depends on:** P0-11.
- **Estimate:** S. One run; 10 minutes of Tre's time.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:**
  - WP-Cron depends on traffic. The backfill covers that.
  - The meta key is approved, so this is not a contract change.

#### P0-13 · Matrix harness core
- **Maps:** G0.7, part a.
- **Goal:** One command renders any route across pack × time × breakpoint, with the Room on or off, using the existing Playwright setup.
- **Files / areas:**
  - **EDIT** `infra/browser/playwright.config.js` — add the projects `room-360` (360×780), `room-390` (390×844, touch), `room-768`, `room-1024` (1024×768), `room-1440` (1440×900), `room-1920` and `room-2560`. They use `testMatch: /room-.*\.spec\.js/`. The existing desktop, tablet and mobile projects are untouched.
  - **NEW** `infra/browser/helpers/room-matrix.js`:
    - the five looks: E-Day, E-Dark, Cinder, Midnight, Parchment
    - scene combinations: pack × day/dusk/night
    - the tiers in §6.2
    - a URL builder for `?hw_room=1&hw_theme=…&hw_room_time=…&hw_fx=off`
    - guest cookies (`hw_ui_theme_guest`, `hw_ui_scheme_guest`, `hw_room_time`)
  - **NEW** `infra/browser/helpers/room-routes.js` — the route inventory from ROLLOUT §1, merged with `infra/config/urls.local.json`.
  - **NEW** `infra/browser/tests/room-matrix.spec.js`. For each run it:
    - checks the viewport (`window.innerWidth` matches the project)
    - checks the stamps (`dataset.hwRoom`, `hwTheme`, `hwScheme`, `hwTime`)
    - checks for overflow at 360 and 390 (`scrollWidth <= innerWidth`)
    - collects console errors
    - writes screenshots and `summary.json` to `infra/reports/room-evidence/<slice-id>/`
  - **EDIT** `infra/browser/package.json` — add the scripts `test:room` and `test:room:baseline:capture` / `test:room:baseline` (§6.6).
  - **EDIT** `infra/browser/README.md`.
- **Inputs:**
  - ROLLOUT §7
  - the Visual-Verification rule
  - `infra/browser/helpers/site-urls.js`
- **Acceptance:**
  1. `npm run test:room -- --grep @room-blank` passes on `/privacy/` for all five looks at 390 and 1440.
  2. The viewport assertion fails loudly if the emulated size didn't apply.
  3. Each run writes `summary.json`.
  4. The existing `test:smoke` suite is unaffected.
- **Tests / evidence:** The verifier's run on XAMPP, with `summary.json` pasted into the PR.
- **Depends on:** P0-06, for the QA parameters.
- **Estimate:** M. One run plus at most two fixes; Tre spends 15 minutes.
- **Runner:** The Tier B cloud agent writes it, and the local Tier C verifier runs it. Review: Tier B.
- **Risks:**
  - Snapshots are platform-specific (win32), so baselines stay local (§6.6).
  - Admin storage state comes from `npm run auth:admin`.

#### P0-14 · Probes (axe, contrast, perf) and fixtures
- **Maps:** G0.7, part b.
- **Goal:** Add the automatic accessibility, contrast and performance numbers, plus repeatable fixture content, to every matrix run.
- **Files / areas:**
  - **NEW** `infra/browser/helpers/room-probes.js`:
    - **Axe:** `@axe-core/playwright` [ASSUMPTION A-13: a new dev dependency in `infra/browser` only]. Fails on any serious or critical issue.
    - **Contrast:** for each text node in a sample set, it reads computed colours and computes the WCAG ratio over the composited background. The background includes `--hw-pg-glow`, sampled at named points in a single evaluate call, never a raster sweep.
    - **Focus ring:** ≥ 3:1.
    - **Perf:** LCP and CLS through `PerformanceObserver`, the DOM node count, and the number of elements with `filter` or `backdrop-filter`.
    - **Reduced motion and transparency:** `emulateMedia` checks that there are no running animations (`document.getAnimations()`).
  - **NEW** `infra/bin/hw-room-fixtures.php`:
    - It refuses to run unless `WP_DEBUG` is true, the host is localhost, and `--yes` is passed.
    - It seeds: stories with the P0-11 covers; one with no cover; one with a very long title; one with 0 chapters; one with 400 chapters; one with no reviews; an author; a reader with progress; a collection; a community; and users with cosmetic frames and badges.
    - It reuses `PHP/HearthWriteAuthorDashboardDemoSeed.php` where that fits [VERIFY].
  - **EDIT** `room-matrix.spec.js` — call the probes, and write minimum contrast, axe counts, LCP, CLS, nodes and filtered elements into `summary.json`.
- **Inputs:**
  - PLANNING-BRIEF §4.6
  - ROLLOUT §5
  - `budgets.json` (page limits)
- **Acceptance:**
  1. On `/privacy/`, all five looks give numbers in `summary.json`.
  2. A deliberately low-contrast test node fails the probe.
  3. The fixtures script is idempotent and refuses to run on non-local hosts.
- **Tests / evidence:** `summary.json`, plus the deliberate-failure output.
- **Depends on:** P0-13.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent; local verifier. Review: Tier B.
- **Risks:**
  - Contrast over gradients is approximate, so it samples the worst named point.
  - The new dev dependency needs `npm ci` in `infra/browser`, which isn't an install on Tre's machine until the verifier runs it.
  - **Gating scope (2026-10-12, Tre).** Contrast, focus, axe, reduced motion and reduced transparency gate on Room surfaces only: `[data-hw-room-root]`, `.hw-room-root`, `[data-hw-room-owned]`, `.hw-room-owned`, and their descendants. `html[data-hw-room]` and `body.hw-room` are the page stamp, not a surface. Flag-on pages with no surface pass those probes. Thresholds on a surface are unchanged. Legacy misses are listed in PROGRESS.md. Fixture self-tests have no `data-hw-room` and still scan the whole document. DOM count and the filtered-element budget stay page-wide and always fail the run.
  - **Local perf (2026-10-12, Tre).** LCP (≤ 2500 ms) and CLS (≤ 0.05) are advisory when the page host is localhost, 127.0.0.1, or ::1: the harness warns and records the numbers, and does not fail. `ROOM_PERF_MODE=advisory` forces that mode. `ROOM_PERF_MODE=enforced` fails the run, including on localhost. Staging and production enforce both budgets. The production-like run is a G-P0 follow-up. See `docs/perf/SITE-SPEED-PLAN.md`.

#### P0-15 · Guard rails, frontend CI and asset CI
- **Maps:** G0.8.
- **Goal:** CI rejects any hex outside the token files, stale `.min` files, mirror drift and unapproved contract changes on every PR.
- **Files / areas:**
  - **NEW** `frontend/scripts/check-room-guards.mjs` — no dependencies; compares against `origin/develop` with `git diff -U0`. Modes:
    - **`--hex`:** added lines containing `#[0-9a-f]{3,8}`, outside an allow-list. The allow-list covers `frontend/src/tokens/**`, `frontend/src/theme/packs.css`, `CSS/HearthWriteDesignTokens.css`, `CSS/HearthWriteThemePacks.css`, `CSS/HearthWriteRoomTokens.css`, `assets/room/dist/**` and the `budgets.json` literal list.
    - **`--min`:** re-minifies each changed `CSS/*.css` and `JS/*.js` in memory, using the options exported from `minify-theme.mjs`, and fails if the committed `.min` differs.
    - **`--mirror`:** checks that the `--hw-pg-*` declarations in `room.css` and `HearthWriteRoomTokens.css` are equal.
    - **`--contracts`:** fails on added or removed lines matching `wp_ajax_`, `register_rest_route`, `add_shortcode` or `_meta( … 'hw_` outside the approved keys, unless the PR body carries `room-contract-approved: D#`.
    - **`--guards`:** report only. Flags legacy CSS files that changed without `:not(.hw-room` guards.
  - **EDIT** `frontend/scripts/minify-theme.mjs` — export the shared esbuild options. The output is unchanged.
  - **NEW** `.github/workflows/frontend-ci.yml`:
    - triggers on PRs to `develop` that touch `frontend/**`, `wp-content/themes/kadence-child/{CSS,JS}/**` or `design/assets/**`
    - Node 20, `npm ci`, `lint`, `build`, then the guards with `--all`
    - `npm run test:storybook:a11y` after `npx playwright install --with-deps chromium`, in CI only
  - **NEW** `.github/workflows/room-assets-qa.yml`:
    - on `design/assets/**` and `assets/room/dist/**`: Python 3.12, then `dist_build.py` into a temp folder
    - `qa_assets.py budget`
    - fail if the committed `dist/` differs from the rebuild, ignoring manifest timestamps
  - **EDIT** `frontend/.storybook/preview.tsx` — no change for existing stories. Room stories set `parameters.a11y.test = 'error'`.
- **Inputs:**
  - ROLLOUT §5 (build hygiene)
  - architecture §6
  - D6
- **Acceptance:**
  1. A seeded bad PR (a hex in a section CSS file, a stale `.min`, a new `wp_ajax_`) fails each mode.
  2. A clean PR passes in under 6 minutes.
  3. Existing workflows are unchanged.
- **Tests / evidence:** CI links for the bad and the clean run.
- **Depends on:** P0-08 (for the mirror mode) and P0-09 (pipeline paths).
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A**. False positives or negatives here hit every later slice.
- **Risks:**
  - Actions minutes: keep the triggers path-filtered.
  - The contracts mode is a heuristic, so the reviewer remains the backstop.

#### P0-16 · Flag-off baselines and drift
- **Maps:** G0.10.
- **Goal:** Prove the foundations changed nothing for users while the flag is off, and set up the per-PR baseline protocol (§6.6).
- **Files / areas:** Only the PROGRESS.md row and §Environment. The baselines live in `infra/reports/room-baselines/<sha>/`, which is gitignored.
- **Inputs:**
  - §6.6
  - `room-routes.js`
  - the fixtures from P0-14
- **Steps:**
  1. On XAMPP at the `develop` commit before P0-05, run `npm run test:room:baseline:capture`. These baselines cover every route × {390, 1440} × the 5 looks, rendered through cookies with the flag off.
  2. At `develop` HEAD after P0-15, run `npm run test:room:baseline`.
  3. Run `C:\xampp\php\php.exe infra\bin\hw-infra.php drift --ci` and `… test`.
- **Acceptance:**
  - Every route gives a pixel-diff ratio of 0.002 or less.
  - Drift passes.
  - The results and both commit SHAs are recorded.
- **Tests / evidence:** The summary table in PROGRESS.md and a comment on the PR.
- **Depends on:** P0-03, P0-13 and P0-14 (and in practice all of Phase 0).
- **Estimate:** S. One local run; Tre spends 30 minutes reviewing outliers.
- **Runner:** Tier C local verifier, with Tre. Review: Tre.
- **Risks:**
  - Dynamic content such as dates, counts and ads makes diffs noisy. Mask it with `[data-hw-dynamic]` selectors listed in `room-matrix.js` [ASSUMPTION].
  - The pre-P0-05 commit must be checked out on XAMPP. That's a local action, allowed in that slice.

### 3.2 Phase 1A — Shared kit and asset sets

**Exit gate G-P1A.**
- P1A-01 through P1A-16 are merged.
- The kit has T1 shots on `/privacy/`, one story page and `/settings/`.
- Sets 1–3 passed the asset gate in ASSET-PIPELINE §5.
- The `color-mix()` smoke is done on one older Safari (16.2–16.4) and on Firefox 113+, by Tre or the verifier.
- Tre has approved.

#### P1A-01 · Set 1: `hw-defs`, paper objects, icons, `hw_room_partial()`
- **Maps:** A1.
- **Goal:** Built SVG defs and paper-object partials, consumed only through one PHP helper and one React component.
- **Files / areas:**
  - **Generator:** `design/assets/pipeline/py/hw_filters.py` and `dist_build.py`. They emit `dist/hw-defs.svg` and `dist/partials/paper-*.svg` [VERIFY which generator owns the paper objects].
  - **Built output:** `assets/room/dist/manifest.json`.
  - **`PHP/HearthWriteRoom.php`:**
    - `hw_room_partial(string $name, array $opts = [])` reads `dist/partials/<name>.svg`, caches it with `wp_cache` keyed by the manifest version, and echoes it inline with `aria-hidden="true"`.
    - `hw_room_defs_once()` prints the defs only once per request.
  - **NEW** `frontend/src/visual/room/RoomDefs.tsx`, plus a story. It imports `hw-defs.svg?raw` from the theme's `dist/` [ASSUMPTION A-04: Vite resolves the path, with `server.fs.allow` added for dev].
  - **Icons** go through the existing icon systems, `hw_icon()` and `frontend/src/primitives/iconPaths.ts`. There is no second icon system.
  - **NEW** brief: `design/assets/sets/set1-shared-kit/brief.md`.
- **Inputs:**
  - ASSET-PIPELINE §2 and §5
  - `budgets.json` (`hw-defs` is ≤ 3 KB gzip, ≤ 14 filters)
  - architecture §5
- **Acceptance:**
  - The budget passes.
  - There are no literal hex values outside the allow-list.
  - `document.querySelectorAll('svg[data-hw-defs]').length === 1` on a page that uses two partials.
  - The defs only print when the Room is on.
  - The asset-set exit checklist is ticked.
- **Tests / evidence:** `qa_assets.py budget` (in CI). The Storybook story. T3 on `/privacy/`.
- **Depends on:** P0-05, P0-09, P0-10.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent (Linux). Review: Tier B.
- **Risks:**
  - SVG id collisions. Mitigation: use the `hw-f-`, `hw-g-`, `hw-c-` and `hw-p-` prefixes.
  - Inline SVG weight. Mitigation: include defs only where a partial needs them.

#### P1A-02 · Page palette provider and utilities
- **Maps:** S1.5.
- **Goal:** One mechanism for a page root to own `--hw-pg-*`, either from pack defaults or from an override such as the story cover. Plus the shared glow, hairline, section-head and type utilities.
- **Files / areas:**
  - **NEW** `CSS/HearthWriteRoom.css` and `.min.css`.
    - Handle `kchw-hw-room`, enqueued after `kchw-hw-room-tokens` from `HearthWriteRoom.php`.
    - Utilities: `.hw-pg-root`, `.hw-pg-glow` (one radial gradient), `.hw-pg-hairline`, `.hw-pg-section-head`, and the Room type classes.
  - **`PHP/HearthWriteRoom.php`:** `hw_room_pg_style_attr(array $palette, string $pack): string`. It returns a sanitized inline `style` containing only `--hw-pg-*` values.
  - **React:**
    - a `room` variant in `frontend/src/primitives/Stage.tsx` and its CSS, plus Room type variants in `Text.tsx`
    - **NEW** `frontend/src/primitives/SectionHead.tsx`, unless an equivalent already exists [VERIFY]
    - stories covering 4 packs × 2 schemes
- **Inputs:**
  - architecture §2 and §8.6
  - STORY-PAGE-SPEC §4
  - the token contract from P0-08
- **Acceptance:**
  - The variables switch with pack and scheme.
  - An inline value on the page root overrides the pack default.
  - There is one glow layer.
  - Storybook a11y passes in error mode.
  - The flag-off diff is zero.
- **Tests / evidence:** Storybook. T2 on `/privacy/`.
- **Depends on:** P0-08, P0-15, P0-16.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** A second palette mechanism appearing later. The rule forbids it.

#### P1A-03 · Controls kit
- **Maps:** S1.3.
- **Goal:** Room skins for the shared controls: buttons, chips, segmented controls, underline tabs, toggles and the focus ring. Pages reuse these and never fork them.
- **Files / areas:**
  - `CSS/HearthWriteRoom.css`: a controls block scoped to `body.hw-room`, covering `.hw-btn`, `.hw-chip`, segmented, `.hw-tabs`, toggles and focus.
  - `CSS/HearthWriteControls.css` and `.min.css`: add `:not(.hw-room)` guards, but only where a legacy rule wins.
  - React primitives `Button`, `IconButton`, `Chip` and `Segmented`: a CSS block under `html[data-hw-room="1"]`.
  - Stories covering each variant × state × pack × scheme.
- **Inputs:**
  - architecture §4
  - STORY-PAGE-SPEC §5
  - ROLLOUT S1.3
- **Acceptance:**
  - All states (hover, focus-visible, active, disabled, loading) work in every pack and scheme.
  - Phone touch targets are at least 44 px.
  - The focus ring is at least 3:1.
  - There is no hex outside the token files.
- **Tests / evidence:** Storybook a11y. T2 on `/settings/`.
- **Depends on:** P0-08, P0-15, P0-16.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** `HearthWriteControls.css` is shared by every page, so guards must be narrow.

#### P1A-04 · Global nav: desktop
- **Maps:** S1.1, part a.
- **Goal:** A Room nav bar that is frosted on scene pages and solid elsewhere. The current labels and destinations stay [ASSUMPTION A-14].
- **Files / areas:**
  - `PHP/HearthWriteGlobalNav.php`: CSS-first. Add a Room-only markup branch only if CSS alone can't do it.
  - `CSS/HearthWriteGlobalNav.css` and `.min.css`: `:not(.hw-room)` guards. This file has 164 `!important`.
  - `CSS/HearthWriteRoom.css`: the nav block.
  - `frontend/src/tokens/room.css` and `CSS/HearthWriteRoomTokens.css`: the alias `--hw-nav-h: var(--hw-global-nav-h)`.
- **Inputs:**
  - ROLLOUT S1.1
  - the nav in the Home v2 mockups (`assets/home/home-v2-*.jpg`)
  - architecture §4.1 (z-index 50)
- **Acceptance:**
  - Sticky behaviour and the menus are unchanged.
  - The scene variant blurs only when `data-hw-fx="full"`.
  - Keyboard order is unchanged.
  - T1 at 1024, 1440 and 1920 on `/`, one story page and `/explore/`.
- **Tests / evidence:** T1 shots. The flag-off baseline.
- **Depends on:** P1A-02, P1A-03, P0-04, P0-07.
- **Estimate:** M. One run plus at most two fixes; Tre spends 15 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A**, because this is a global surface.
- **Risks:**
  - The legacy `!important` declarations.
  - Mockup labels that differ from the current nav. Keep the current labels unless Tre says otherwise.

#### P1A-05 · Global nav: phone bars
- **Maps:** S1.1, part b.
- **Goal:** Room top bar and tab bar on phones, with one tab-bar height for both PHP and React pages while the Room is on.
- **Files / areas:**
  - `CSS/HearthWritePhone.css` and `.min.css`: guards. This file has 249 `!important`.
  - `CSS/HearthWriteRoom.css`: the phone block.
  - `frontend/src/phone/*.css`: Room blocks.
  - Under `html[data-hw-room="1"]` only, React's `--hw-phone-tab-h` becomes `calc(4rem + env(safe-area-inset-bottom, 0px))`, matching the theme value. Today React uses 3.4rem [ASSUMPTION A-15].
- **Inputs:**
  - ROLLOUT S1.1
  - `assets/home/home-v2-phone-dusk.jpg`
  - `assets/story-v3A/story-v3A-phone.jpg`
- **Acceptance:**
  - No overflow at 360 or 390.
  - Safe areas are respected.
  - The tab bar is the same height on `/` (React) and on a story page (PHP).
  - Nothing is hidden behind the bar.
- **Tests / evidence:** T1 at 360 and 390 on `/`, one story page, `/library/` and `/settings/`.
- **Depends on:** P1A-04.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Real-device differences. These go into the P1B-19 phone smoke.

#### P1A-06 · Footer
- **Maps:** S1.2.
- **Goal:** A footer with a hairline top, a centred wordmark line and a row of links. Scene pages also get a `hw-footer--mantel` hook, with its art supplied by P1A-15.
- **Files / areas:**
  - `PHP/HearthWriteLegal.php`, lines 363–372 (`hw-legal-footer`): add a wordmark line in a Room-only branch.
  - `PHP/HearthWritePublicBranding.php`, lines 213–214: the `kadence_footer_html` output buffer. Read it only; confirm what it rewrites [VERIFY].
  - `CSS/HearthWriteLegal.css` and `.min.css`: guards.
  - `CSS/HearthWriteRoom.css`: the footer block.
- **Inputs:** ROLLOUT S1.2; the footer in the Home v2 mockups.
- **Acceptance:**
  - The links and their order are unchanged.
  - The footer wraps cleanly at 360.
  - It works in Day and Dark.
- **Tests / evidence:** T2 on `/privacy/` and `/`.
- **Depends on:** P1A-02.
- **Estimate:** S. One run; Tre spends 5 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** The output buffer may also rewrite the footer for branding.

#### P1A-07 · Cards and cover frame
- **Maps:** S1.4.
- **Goal:** Room skins for StoryCard, PromoCard, StoryCover, BookSpine, progress, avatar and tag chip, plus the PHP card markup. Under the Room, empty or dummy slots never render as books.
- **Files / areas:**
  - React:
    - `frontend/src/components/StoryCard.tsx` and its CSS
    - `PromoCard.tsx` and its CSS
    - `frontend/src/visual/StoryCover.tsx` and `story-cover.css`
    - `BookSpine.tsx` and `book-spine.css`
    - the avatar, progress and chip components [VERIFY names]
  - `CSS/HearthWriteRoom.css`: a cards block for PHP surfaces.
  - The Room path of `frontend/src/lib/fillHomeCardSlots.ts`, `fillExplore*` and `insertPromoSlots`: items with `is_dummy` render as Vessel slots.
  - The tint ring uses `hw_cover_palette` on PHP surfaces only, because the DTO has no palette and none is added [ASSUMPTION A-16].
- **Inputs:**
  - ROLLOUT S1.4
  - `docs/visual-object-system.md`
  - the Design-Precedence occupancy lock
- **Acceptance:**
  - All states pass.
  - Long titles clamp.
  - A story with no cover shows its title imprint.
  - It works in every pack and scheme.
  - No fake books.
  - Storybook a11y passes.
- **Tests / evidence:** Storybook. T2 on `/` and `/explore/`, using the fixtures.
- **Depends on:** P1A-03 and P0-12.
- **Estimate:** M. One run plus at most two fixes; Tre spends 15 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A**, because these are shared everywhere and carry the occupancy rule.
- **Risks:** The Explore dummy and pad modes (`HW_EXPLORE_VISUAL_DUMMY`, `?hw_explore_dummy=1`, `HW_EXPLORE_PAD_EMPTY`, `?hw_explore_pad=1`) must render vessels under the Room.

#### P1A-08 · Overlay primitive (dialog and bottom sheet)
- **Maps:** S1.6, part a.
- **Goal:** One React overlay primitive, used by the Home preview modal and every later modal.
  - At ≥ 721 px it is a native `<dialog>` opened with `showModal()`.
  - At ≤ 720 px it is a bottom sheet with a grabber and swipe-to-close.
- **Files / areas:**
  - **NEW** `frontend/src/primitives/Dialog.tsx`, `dialog.css` and `Dialog.stories.tsx`:
    - uses `useMediaMax(720)` from `frontend/src/lib/useSwipeNav.ts`
    - returns focus to the opener
    - closes on Esc and on a backdrop click
    - locks scroll using `scrollbar-gutter: stable`
    - z-index 70
    - with reduced motion, no slide
  - **NEW** `frontend/src/lib/usePreviewHash.ts`: `#preview=<id>` through `history.pushState`, so Back closes the overlay.
  - Reuse `frontend/src/phone/PhoneSheet.tsx` if that is cleaner [VERIFY its API].
  - Docs: `docs/frontend-catalog.md`.
- **Inputs:** SHELF-DETAIL-OPTIONS (MODAL-SPEC); the `modal-*.jpg` mockups.
- **Acceptance:**
  - Tab stays inside the overlay.
  - Esc closes it and focus returns to the opener.
  - The name comes from `aria-labelledby`.
  - Back closes it and restores scroll.
  - Swipe-to-close works at 390.
  - There is no layout shift on open.
  - Storybook a11y passes in error mode.
- **Tests / evidence:** Storybook interaction tests (`npm run test:storybook`).
- **Depends on:** P1A-03.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A**, for the accessibility and history behaviour.
- **Risks:** Three existing modal implementations remain while the flag is off. They are consolidated under the Room in P1B-13.

#### P1A-09 · PHP overlays, menus and toasts
- **Maps:** S1.6, part b.
- **Goal:** Room skins for the existing PHP modals, the `hwConfirm` sheet, body dropdowns, nav menus and toasts. No JS logic changes.
- **Files / areas:**
  - `CSS/HearthWriteRoom.css`: an overlay block.
  - Guards in the source CSS of each component [VERIFY class names with `rg "hw-modal|hwConfirm|hw-body-dropdown|hw-toast"`].
  - The React Toast CSS gets a Room block [VERIFY].
- **Inputs:** architecture §4.1 (z-index); ROLLOUT S1.6.
- **Acceptance:**
  - On a story page, the cover modal and the status menu work.
  - On `/settings/`, the confirm dialog works.
  - A toast appears when triggered.
  - With reduced transparency, there is no blur.
  - The z-index order holds.
- **Tests / evidence:** T2 on one story page and `/settings/`.
- **Depends on:** P1A-03.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Story-specific modals are finished in P1B-05.

#### P1A-10 · Forms and validation
- **Maps:** S1.7.
- **Goal:** Room skins for inputs, selects, text areas, checkboxes, radios, errors and helper text.
- **Files / areas:**
  - `CSS/HearthWriteRoom.css`: a forms block.
  - Guards in `CSS/HearthWriteControls.css`, `HearthWriteAuth.css` and `HearthWriteSettings.css`, only where needed.
  - React form primitives, if they exist [VERIFY].
- **Inputs:** ROLLOUT S1.7.
- **Acceptance:**
  - Error, valid and disabled states work.
  - Every input has an associated label.
  - The layout survives 200% zoom.
  - Autofill shows no white flash in dark schemes (`:-webkit-autofill`).
- **Tests / evidence:** T2 on `/login/` and `/settings/`.
- **Depends on:** P1A-03.
- **Estimate:** S. One run; Tre spends 5 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Autofill colours differ across browsers.

#### P1A-11 · Empty, loading and error states (+ Set 4b marks)
- **Maps:** S1.8, plus the tint-only marks in A4b.
- **Goal:** Shared Vessel, skeleton and error states, and the 64 px tint-only marks.
- **Files / areas:**
  - React: `frontend/src/visual/Vessel.tsx` and `vessel.css`, plus the skeleton primitive [VERIFY].
  - The PHP empty-state classes [VERIFY with `rg "hw-empty"`].
  - `dist/partials/mark-*.svg`, built by the pipeline from the Set 4b brief.
- **Inputs:** `docs/visual-object-system.md`; ROLLOUT S1.8 and §3A.
- **Acceptance:**
  - No fake books anywhere.
  - Skeletons are static under reduced motion.
  - Marks are at most 64 px, `aria-hidden` and within budget.
- **Tests / evidence:** Storybook. T3 on `/library/` with an empty fixture user.
- **Depends on:** P1A-01 and P1A-03.
- **Estimate:** S. One run; Tre spends 5 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** None beyond the occupancy rule.

#### P1A-12 · Cover generator: PHP port
- **Maps:** A2, part a.
- **Goal:** Port the Python cover generator to PHP. PHP output must match the Python reference's golden files.
- **Files / areas:**
  - **NEW** `PHP/HearthWriteRoomCovers.php`:
    - `hw_room_cover_svg(int $story_id, string $tier = 'shelf', array $opts = [])`, where `tier` is `shelf` or `hero`.
    - Inputs: title, genre, a seed from the story id, and the pack.
    - Colour comes from `hw_cover_palette` when present, and from the genre palette otherwise.
  - **EDIT** `design/assets/pipeline/py/covers.py` and `hw_covers.py`: use an explicit PRNG (mulberry32 or xorshift32) in place of `random`, and round floats to fixed decimals.
  - **NEW** `design/assets/pipeline/py/golden_covers.py`: writes golden files to `tests/fixtures/room-covers/*.svg`, with the inputs in `inputs.json`.
  - **NEW** `tests/unit/RoomCoversTest.php`.
- **Inputs:**
  - ASSET-PIPELINE §3.4
  - `budgets.json`: shelf ≤ 2.5 KB gzip / 8 KB raw / 12 filter refs; hero ≤ 4 / 12 / 16
- **Acceptance:**
  - At least 12 golden inputs match, spread across genres × tiers × packs.
  - Budgets pass.
  - Output is deterministic.
  - No hex appears outside the allow-listed `--cv-*` defaults.
- **Tests / evidence:** PHPUnit. `qa_assets.py budget` run on the golden SVGs.
- **Depends on:** P0-09.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A**, for parity.
- **Risks:** PHP and Python format floats differently. Fixed rounding in both handles this.

#### P1A-13 · Cover delivery and spine kit
- **Maps:** A2, part b.
- **Goal:** Generated covers replace the external placeholder under the Room, and spines recolour per pack and time.
- **Files / areas:**
  - **`PHP/HearthWriteRoomCovers.php`:**
    - a file cache at `uploads/hw-room-covers/<id>-<tier>-<pack>-<ver>.svg`
    - `hw_room_cover_url()`
    - cache invalidation when the palette or the title changes
  - **`PHP/HearthWriteHomepage.php:196`:** under `hw_room_surface_enabled('home')`, the no-cover fallback becomes `hw_room_cover_url($id, 'shelf')`, replacing `via.placeholder.com` (D4).
  - **Other producers of the same fallback** [VERIFY with `rg "via.placeholder.com"`].
  - **React:** `frontend/src/visual/BookSpine.tsx` and `book-spine.css` read `--hw-spine-N`.
- **Inputs:** ASSET-PIPELINE §3.4; D4.
- **Acceptance:**
  - No requests to `via.placeholder.com` under the Room.
  - The SVG is served with the right content type and cache headers.
  - Spines recolour.
  - With the flag off, the fallback is unchanged. Today's external request stays, as zero diff requires.
- **Tests / evidence:** T2 on `/` with the no-cover fixture. A network log.
- **Depends on:** P0-10, P1A-07, P1A-12. Needs D4.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:**
  - The uploads directory may not be writable. Fall back to inline SVG.
  - Cache growth. Prune old `<ver>` files.

#### P1A-14 · Scene kit layers (generator)
- **Maps:** S1.9, part a; A3, part a.
- **Goal:** Generator output for the Home scene, split into layers, with a phone variant and the reserved text areas recorded in the manifest.
- **Files / areas:**
  - `design/assets/pipeline/py/hw_scene.py`: split `desktop_scene()` into layers: wall, window/shaft, lamp, fire, shelf frame, desk, and the SVG hourglass where it is used.
  - `dist_build.py`: emit `partials/scene-home.svg`, `scene-home-phone.svg` and any layer partials, plus `manifest.json` `reserved`.
  - `budgets.json`: per-layer entries [ASSUMPTION A-17].
  - `design/assets/sets/set3-home-scene/brief.md`.
- **Inputs:**
  - `assets/home/home-v2-*.jpg`
  - ASSET-PIPELINE §5 and §6
  - O3 (Home v2 sign-off)
- **Acceptance:**
  - `scene-home` stays within ≤ 45 KB gzip, ≤ 450 KB raw, ≤ 70 filter refs and ≤ 3,500 elements (D6).
  - The reserved text areas are clear of busy art (`qa_assets.py diff`).
  - CI asset QA passes.
  - Tre signs the Set 3 brief.
- **Tests / evidence:** CI artifacts. Grok Bot's comparison against the mockup.
- **Depends on:** P1A-01. Needs O3.
- **Estimate:** M. One run plus at most two fixes; Tre spends 20 minutes on the sign-off.
- **Runner:** Grok Bot (renders and compares), with a Tier B cloud agent for the code. Review: **Tier A**.
- **Risks:** Render cost on real devices (R-08).

#### P1A-15 · Scene kit render (React and PHP)
- **Maps:** S1.9, part b; A3, part b.
- **Goal:** One React component and one PHP helper that render a built scene, static first. The flame is the only default animation.
- **Files / areas:**
  - **NEW** `frontend/src/visual/room/RoomScene.tsx`, `room-scene.css` and stories:
    - props: `scene`, `layers`, `reserved`
    - the partial is inlined through `?raw`
    - fixed aspect box
    - `aria-hidden`
    - `fx` set to `lite` or `off` gives a static scene
  - `frontend/src/visual/index.ts`: add the export.
  - **`PHP/HearthWriteRoom.php`:** `hw_room_scene(string $scene, array $opts = [])`, for PHP scene pages (auth, weekly prompt).
  - **Intensity variables:** `--hw-lamp`, `--hw-fire` and `--hw-shaft`, set per time.
- **Inputs:** ROLLOUT S1.9; architecture §5.
- **Acceptance:**
  - Storybook renders every pack × time combination.
  - The wrapper is at most 400 React nodes, not counting the inline SVG.
  - No layout shift.
  - Reduced motion means no animation.
  - The number of filtered elements stays within the page budget.
- **Tests / evidence:** Storybook. A geometry check on reserved areas (Storybook interaction test).
- **Depends on:** P1A-02 and P1A-14.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A**.
- **Risks:** The `?raw` import of files outside `frontend/` (A-04).

#### P1A-16 · Book-stack prop and SVG fallback
- **Maps:** A3, part c.
- **Goal:** The single approved raster prop, plus its SVG fallback, wired through `<picture>`.
- **Files / areas:**
  - `assets/room/dist/props/bookstack.webp` (≤ 40 KB, ≤ 640 px) and `bookstack.avif` (≤ 25 KB). Grok Bot renders both with `bash run.sh blender`, using `blender/bl_bookstack.py` and `py/bl_post.py`.
  - The fallback: `partials/prop-bookstack.svg`.
  - `manifest.json`.
  - The `<picture>` element inside RoomScene and `hw_room_scene()`:
    - explicit `width` and `height`
    - `decoding="async"`
    - the SVG is used under `fx=off` or save-data
- **Inputs:**
  - the Oct 11 approval
  - `assets/home/home-v2-dusk-no-blender-fallback.jpg`
- **Acceptance:**
  - `qa_assets.py raster` passes: size, dimensions, one prop per page, 40 KB in total.
  - The fallback path matches its mockup.
  - Tre's approval is recorded against the final render.
- **Tests / evidence:** Raster QA output. T3 on `/` with `?hw_fx=off`.
- **Depends on:** P1A-14.
- **Estimate:** S. Grok Bot spends one render; one cloud run commits it; Tre spends 5 minutes.
- **Runner:** Grok Bot (Tier C) renders, and a Tier B cloud agent wires it. Review: Tier B.
- **Risks:**
  - If the render goes over 40 KB, ship the SVG only and tell Tre.
  - `bl_lamp.py` is **not** approved; the lamp stays SVG.

### 3.3 Phase 1B — Flagship pages

**Exit gate G-P1B.**
- R1–R5 slices are merged.
- Evidence is recorded:
  - T1 for R1, R2 and R3 (Home: 12 automated, 6 reviewed)
  - T2 for R4
  - T3 for R5
- Tre has run Lighthouse on live for story, home and reader (§6.3).
- Tre's real-phone smokes are done, and P1B-19 is merged.

Every R1 slice works in the order of STORY-PAGE-SPEC §11.

#### P1B-01 · Story legacy-CSS audit (no code)
- **Maps:** R1, preparation.
- **Goal:** Catalogue every legacy rule that will fight the Room story CSS, and group them into one guard batch per R1 slice.
- **Files / areas:** **NEW** `docs/design/room/audits/R1-story-css-audit.md` only.
- **Inputs:**
  - the P0-03 results (is WPCode #445 active?)
  - `CSS/HearthWriteStoryPageCSS.css` (165 KB, 937 `!important`), read in ranges per region
  - the story selectors in `CSS/HearthWriteCommunity.css`
  - STORY-PAGE-SPEC §3–§9
- **Acceptance:** For each batch (hero, tabs and chapters, overview and stats, reviews and art, community, compact bar), list:
  - each conflicting selector as `file:line`
  - the Room selector it fights
  - the guard strategy
  - the `!important` count

  Every WPCode CSS overlap is listed too.
- **Tests / evidence:** None; this is a document.
- **Depends on:** P0-03 and P0-16. It is exempt from the phase gate.
- **Estimate:** S. One read-only run; Tre spends 5 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** The file is large. Read it only in ranges, and never in full.

#### P1B-02 · Story: Room shell, palette, hero
- **Maps:** R1, part a.
- **Goal:** Under `hw-story-page--room`:
  - one background and one glow
  - the page palette from `hw_cover_palette`
  - the direction-A hero with a 360 px cover
  - the hero-tier procedural cover when there is no cover image
- **Files / areas:**
  - **`PHP/HearthWriteStoryHeroRender.php`** (lines 137–221), only when `hw_room_surface_enabled('story')`:
    - add the class `hw-story-page--room`
    - add `data-hw-palette="meta"`
    - add the inline `--hw-pg-*` from `hw_room_pg_style_attr()`
    - make the hero markup changes in a Room-only branch
  - **NEW** `CSS/HearthWriteRoomStory.css` and `.min.css`, enqueued from `HearthWriteRoom.php` after `kchw-hw-story-page`.
  - **`CSS/HearthWriteStoryPageCSS.css`** and `.min.css`: the "hero" guard batch.
  - **`JS/HearthWriteStoryFrontendJS.js`** and `.min.js`: confirm the sampler skip.
- **Inputs:**
  - STORY-PAGE-SPEC §3.1, §4, §5 and §9
  - `assets/story-v3A/story-v3A-chapters.jpg` and `story-v3A-phone.jpg`
  - the audit
- **Acceptance:**
  - No atmosphere beyond one background and one glow.
  - Continue, Follow, status and list menus behave as before, with the same `data-hw-action` values and `hw_story_nonce`.
  - The JSON-LD is byte-identical.
  - T2 passes.
- **Tests / evidence:**
  - T2: 5 looks × 390 and 1440.
  - A diff of the JSON-LD.
  - The flag-off baseline.
- **Depends on:** P0-12, P1A-02 through P1A-11, P1B-01.
- **Estimate:** M. One run plus at most two fixes; Tre spends 20 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A**.
- **Risks:**
  - R-01 (precedence).
  - A WPCode #445 overlap (P0-03).

#### P1B-03 · Story: tab bar, Chapters, rail, Share and Follow
- **Maps:** R1, part b.
- **Goal:** Add the sticky underline tabs, the Chapters list and the rail. Share and Follow go in the tab-bar cluster; Like is never added.
- **Files / areas:**
  - **`PHP/HearthWriteStoryHeroRender.php`:** the tabs (line 626), the Chapters panel (line 919 onwards) and the rail.
  - **`CSS/HearthWriteRoomStory.css`.**
  - **`CSS/HearthWriteStoryPageCSS.css`:** the "tabs and chapters" guard batch.
  - **`JS/HearthWriteStoryFrontendJS.js`** and `.min.js`: the Share handler (D8). It uses `navigator.share`, with a copy-link fallback and a toast.
  - **Follow in the cluster:** reuse the same `data-hw-action="toggle-interaction" data-type="follow"` button [VERIFY that the JS updates every matching button].
- **Inputs:**
  - STORY-PAGE-SPEC §3.2 and §7
  - `assets/story-v3A/story-v3A-chapters.jpg`
  - D8
- **Acceptance:**
  - Tab switching (`.hw-tab-panel[data-panel]`) and the chapter sort menu are unchanged.
  - Share works on desktop (copy) and on phone (native share).
  - Follow state stays consistent.
- **Tests / evidence:** T2, plus a keyboard walk.
- **Depends on:** P1B-02. Needs D8.
- **Estimate:** M. One run plus at most two fixes; Tre spends 15 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Duplicate Follow buttons drifting out of sync.

#### P1B-04 · Story: Overview and Stats
- **Maps:** R1, part c.
- **Goal:** The Overview and Stats panels in Room style. Data and helpers are unchanged.
- **Files / areas:**
  - The panels at lines 659 onwards and 792 onwards of `HearthWriteStoryHeroRender.php`, in the Room branch only.
  - `CSS/HearthWriteRoomStory.css`.
  - The "overview and stats" guard batch.
- **Inputs:** STORY-PAGE-SPEC §3.3; `assets/story-v3A/story-v3A-tab-overview.jpg` and `story-v3A-tab-stats.jpg`.
- **Acceptance:**
  - Numbers match the flag-off page.
  - Empty states use the kit.
  - T2 passes.
- **Tests / evidence:** T2 with the empty-story fixture.
- **Depends on:** P1B-03.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Chart JS, if any [VERIFY].

#### P1B-05 · Story: Reviews, Art and their modals
- **Maps:** R1, part d.
- **Goal:** Room style for:
  - the Reviews tab: filter, sort, vote, write, rating modal
  - the Art tab: `hw_story_art_render_tab`, lightbox, submit
  - the story cover modal
- **Files / areas:**
  - Panels at line 1192 onwards and line 1645 onwards, plus the modals at lines 501–540 and 1523 onwards.
  - `PHP/HearthWriteStoryArt.php`, for the lightbox and submit markup [VERIFY classes].
  - `CSS/HearthWriteRoomStory.css`.
  - The "reviews and art" guard batch.
- **Inputs:** STORY-PAGE-SPEC §3.4 and §3.5; the `story-v3A-tab-reviews.jpg` and `story-v3A-tab-art.jpg` mockups.
- **Acceptance:**
  - Every review action works.
  - Modals have a focus trap and return focus.
  - T2 passes.
- **Tests / evidence:** T2 with the empty-reviews fixture. A scripted keyboard walk.
- **Depends on:** P1B-04.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** The size of the modal markup.

#### P1B-06 · Story: Community tab, Boost and Trust
- **Maps:** R1, part e.
- **Goal:** The Community tab (`hw_community_render_topics_panel`) and the Boost and Trust overlays, in Room style, scoped to the story page.
- **Files / areas:**
  - The panel at line 1655 onwards.
  - `CSS/HearthWriteCommunity.css`: guards for selectors that apply on story pages only. This file has 883 `!important`.
  - The Boost and Trust CSS [VERIFY file names].
  - `CSS/HearthWriteRoomStory.css`.
- **Inputs:** STORY-PAGE-SPEC §3.6; `story-v3A-tab-community.jpg`.
- **Acceptance:**
  - The community pages themselves are unchanged; their own baseline must hold.
  - T2 passes on the story page.
- **Tests / evidence:** T2 on the story page. A flag-off baseline on `/communities/`.
- **Depends on:** P1B-05.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Guards leaking onto community pages.

#### P1B-07 · Story: compact bar and phone pinned bar
- **Maps:** R1, part f.
- **Goal:**
  - **Desktop:** a 64 px compact bar under the nav, appearing once `.hw-action-row` leaves the viewport.
  - **Phone:** a 56 px pinned bar plus the safe area, sitting above the tab bar.
- **Files / areas:**
  - **`PHP/HearthWriteStoryHeroRender.php`:** Room-only compact bar markup, rendered server-side with `hidden` and `inert`. It reuses the Continue href.
  - **`JS/HearthWriteStoryFrontendJS.js`** and `.min.js`: an IntersectionObserver that toggles `hidden` and `inert`.
  - **`CSS/HearthWriteRoomStory.css`:**
    - the compact bar sits at `top: var(--hw-global-nav-h)`
    - the phone bar sits at `bottom: var(--hw-phone-tab-h)`
- **Inputs:** STORY-PAGE-SPEC §3.7 and §10; O3 (compact-bar mockup sign-off).
- **Acceptance:**
  - The bar's reveal causes no layout shift (CLS 0).
  - The hidden bar can't be tabbed into.
  - Nothing overlaps at 360 or 390.
  - Reduced motion means no slide.
- **Tests / evidence:** T2, plus a scroll script with CLS measured.
- **Depends on:** P1B-06.
- **Estimate:** M. One run plus at most two fixes; Tre spends 15 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A**.
- **Risks:** The phone tab-bar height (P1A-05).

#### P1B-08 · Story: Day pass, full matrix and docs
- **Maps:** R1, part g.
- **Goal:** Tune the Ember Day look, run the full T1 matrix and update the docs.
- **Files / areas:**
  - `CSS/HearthWriteRoomStory.css`: Day tweaks only.
  - `docs/story-page-system.md`.
- **Inputs:** `assets/story-v3A/story-v3A-day-chapters.jpg` and `story-v3A-day-phone.jpg`; O3 (story Day sign-off).
- **Acceptance:**
  - T1: 5 looks × 390, 768, 1440 and 1920.
  - Contrast is at least 4.5:1 everywhere, measured over the glow.
  - Axe reports nothing serious or critical.
  - Docs are updated.
- **Tests / evidence:** T1 `summary.json`. Lighthouse is queued for Tre (§6.3).
- **Depends on:** P1B-07. Needs O3.
- **Estimate:** S. One run; Tre spends 30 minutes reviewing the matrix.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Thin contrast margins (R-09).

#### P1B-09 · Reader: title opener and chrome
- **Maps:** R2, part a.
- **Goal:** A tint-only title opener, plus the Room reader chrome (pill and bars). The reader's body text, fonts and reading preferences are unchanged.
- **Files / areas:**
  - `PHP/HearthWriteChapterReaderRender.php`: the Room-only class `hw-chapter-reader--room` and the opener band.
  - **NEW** `CSS/HearthWriteRoomReader.css` and `.min.css`.
  - `CSS/HearthWriteChapterReader.css` and `.min.css`: guards. This file has 81 `!important`.
  - Read `PHP/HearthWriteReaderPrefs.php` only.
- **Inputs:**
  - O2 (the Reader mockup is missing; the `round2-reader-geo-*.jpg` files are superseded)
  - ROLLOUT R2
  - the P0-03 results for the reader's WPCode twins
- **Acceptance:**
  - The tracking AJAX (`hw_ajax_track_chapter_open`) is unchanged.
  - The reader's own theme still applies; the nav sync still works (P0-07).
  - The pill sits at z-index 60.
  - T1 passes.
- **Tests / evidence:** T1, plus the existing `npm run test:phase2`.
- **Depends on:** P0-03, P1A-04, P1A-05, P1A-09. Needs O2.
- **Estimate:** M. One run plus at most two fixes; Tre spends 15 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Reader theme versus site scheme (§9.5 #33).

#### P1B-10 · Reader: discussion, DF and mobile
- **Maps:** R2, part b.
- **Goal:** Room style for chapter discussion, distraction-free mode [VERIFY name] and the phone reader.
- **Files / areas:**
  - `PHP/HearthWriteChapterDiscussion.php`.
  - `JS/HearthWriteChapterDiscussionReader.js`: no logic changes.
  - `CSS/HearthWriteRoomReader.css`.
- **Inputs:** ROLLOUT R2; O2.
- **Acceptance:**
  - Posting, liking and threading in the discussion work.
  - No overflow at 360.
  - Axe is clean.
- **Tests / evidence:** T1 at 360 and 390, and T2 on desktop.
- **Depends on:** P1B-09.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Discussion CSS is shared with Community [VERIFY].

#### P1B-11 · Home: scene hero
- **Maps:** R3, part a.
- **Goal:** The first view of Home becomes the room scene. EveningDesk content sits in the reserved areas, and the Continue book appears only when the reader has progress.
- **Files / areas:**
  - `frontend/src/sections/home/HomeApp.tsx`: the Room branch.
  - **NEW** `frontend/src/sections/home/room/home-room.css`.
  - `frontend/src/islands/home/main.tsx`: before rendering, await a dynamic import of the Room CSS, gated by the flag (A-04).
  - `CSS/HearthWriteHomepageReactShell.css` and `.min.css`: guards.
  - The container class in `templates/home-react-shell.php` [VERIFY path].
- **Inputs:**
  - `assets/home/home-v2-dusk.jpg`, `-day.jpg`, `-night.jpg` and `-packs.jpg`
  - O3
- **Acceptance:**
  - The reserved areas hold.
  - The DOM is at most 5,000 nodes and at most 200 elements are filtered.
  - No layout shift.
  - No fake books.
- **Tests / evidence:** T2, plus the perf numbers.
- **Depends on:** P1A-04, P1A-07, P1A-15, P1A-16. Needs O3.
- **Estimate:** M. One run plus at most two fixes; Tre spends 20 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A**.
- **Risks:** Render cost (R-08).

#### P1B-12 · Home: shelves, hover-light, lazy rows
- **Maps:** R3, part b.
- **Goal:**
  - Home rows become shelves.
  - Hover or focus lifts a book 12 px, dims the row to 50% through one overlay, and turns on a brass picture-light.
  - Rows 2–3 mount lazily, using shelf-tier covers.
- **Files / areas:**
  - The Room paths of `PopularRail.tsx`, `StorySpineShelf.tsx`, `LatestUpdates.tsx` and `HiddenGems.tsx`, using the mapping table in the PR, plus their Room CSS.
  - An IntersectionObserver mount for rows 2–3.
  - `fetchSpine` is unchanged.
- **Inputs:**
  - `assets/home/shelf-hover-dusk.jpg`
  - SHELF-DETAIL-OPTIONS
  - `budgets.json`
- **Acceptance:**
  - Hover-light is CSS-only.
  - Keyboard focus gets the same light.
  - Lazy rows cause no layout shift.
  - DOM and filter budgets hold.
- **Tests / evidence:** T2 and perf.
- **Depends on:** P1A-13 and P1B-11.
- **Estimate:** M. One run plus at most two fixes; Tre spends 15 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Hover lift causing layout shift. Mitigation: use transforms only.

#### P1B-13 · Home: preview modal and actions
- **Maps:** R3, part c.
- **Goal:** Clicking or pressing Enter on a shelf book opens the preview modal. Its actions:
  - Read or Continue
  - Add to shelf
  - Follow or Following (`aria-pressed`)
  - Share
  - "View story page →"
  - ✕ (44 px)

  Under the Room it replaces the three existing modals. With the flag off they stay as they are.
- **Files / areas:**
  - **NEW** `frontend/src/sections/home/StoryPreview.tsx`, built on `primitives/Dialog`.
  - Wiring from `PopularRail.tsx`, `StorySpineShelf.tsx` and `GenreSpineShowcase.tsx`, Room path only.
  - Data comes from `fetchSpineDetail(restSpine, id, restNonce)`, plus the D3 fields.
  - Follow calls `hw_toggle_interaction` (`type=follow`) with `ajaxUrl` and `nonce` from `getWpBootstrap()`.
  - Add to shelf uses the existing reader-status action [VERIFY the name in `docs/ajax-endpoints.md`].
  - `#preview=<id>`.
- **Inputs:**
  - SHELF-DETAIL-OPTIONS (MODAL-SPEC)
  - `assets/home/modal-day.jpg` and `modal-dusk.jpg`
  - D3 and D9
- **Acceptance:**
  - Follow never inverts state: the initial state comes from D3.
  - Every action works for both a guest and a user.
  - Back closes the modal.
  - Focus returns to the book.
  - With the flag off, the existing modals are unchanged.
- **Tests / evidence:** T2, a keyboard walk, and the network calls.
- **Depends on:** P1A-08 and P1B-12. Needs D3 and D9.
- **Estimate:** M. One run plus at most two fixes; Tre spends 20 minutes.
- **Runner:** Tier B cloud agent. Review: **Tier A**, because of the contract and the toggle semantics.
- **Risks:** R-19 (toggle without initial state).

#### P1B-14 · Home: phone sheet and phone scene
- **Maps:** R3, part d.
- **Goal:** The phone bottom sheet and the phone scene.
- **Files / areas:**
  - `StoryPreview.tsx`, sheet mode.
  - The `scene-home-phone` partial.
  - `home-room.css`, phone rules.
- **Inputs:** `assets/home/home-v2-phone-dusk.jpg` and `modal-phone-dusk.jpg`.
- **Acceptance:**
  - Swipe-to-close works.
  - No overflow at 360 or 390.
  - The sheet clears the tab bar.
  - Reduced motion is respected.
- **Tests / evidence:** T1 at 360 and 390.
- **Depends on:** P1B-13.
- **Estimate:** M. One run plus at most two fixes; Tre spends 10 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Real-device gestures (P1B-19).

#### P1B-15 · Home: 12-look matrix, perf, wide stage
- **Maps:** R3, part e.
- **Goal:** Run the full Home matrix and the performance pass, and handle the 1920 and 2560 stage.
- **Files / areas:**
  - `home-room.css`: wide-stage rules.
  - `docs/homepage-architecture.md`.
- **Inputs:** ROLLOUT §7; `budgets.json`.
- **Acceptance:**
  - 12 automated looks (4 packs × 3 times) and 6 human-reviewed.
  - DOM is at most 5,000 nodes; at most 200 elements are filtered.
  - LCP is at most 2.5 s on XAMPP, as an indication.
  - Contrast is at least 4.5:1, including "This week" on parchment, which is 4.60 today.
- **Tests / evidence:** T1 at 390, 768, 1440, 1920 and 2560. `summary.json`. Lighthouse queued for Tre.
- **Depends on:** P1B-14.
- **Estimate:** S. One run; Tre spends 30 minutes reviewing.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Thin contrast margins (R-09).

#### P1B-16 · Auth: login, register, lost password (threshold scene)
- **Maps:** R4, part a; A4c, the login scene.
- **Goal:** Room auth pages with a threshold or door scene band. Shortcodes and nonces are unchanged.
- **Files / areas:**
  - `PHP/HearthWriteAuth.php`: `hw_room_scene('threshold')` when `hw_room_surface_enabled('auth')`.
  - `CSS/HearthWriteAuth.css` and `.min.css`: guards.
  - **NEW** `CSS/HearthWriteRoomAuth.css`.
  - The Set 4c brief in `design/assets/sets/set4-login/` and the generated partial.
- **Inputs:**
  - O2: is `assets/pages-login.jpg` acceptable as the Login mockup? [VERIFY with Tre]
  - ROLLOUT R4
- **Acceptance:**
  - `hearthwrite_login` and `hearthwrite_register` work, with the same errors and redirects.
  - The scene stays within budget.
  - T2 passes.
- **Tests / evidence:** T2 as a guest (with the local QA constant).
- **Depends on:** P1A-10 and P1A-15. Needs O2.
- **Estimate:** M. One run plus at most two fixes; Tre spends 15 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** Guest QA needs A-05.

#### P1B-17 · Onboarding steps
- **Maps:** R4, part b.
- **Goal:** Tint-only Room style for creator onboarding and genre onboarding.
- **Files / areas:**
  - `PHP/HearthWriteCreatorOnboarding.php` and `PHP/HearthWriteProfileGenreOnboarding.php`, plus their CSS [VERIFY files].
  - `CSS/HearthWriteRoom.css`.
- **Inputs:** ROLLOUT R4.
- **Acceptance:**
  - Each step and its validation works.
  - T2 passes.
- **Tests / evidence:** T2.
- **Depends on:** P1B-16.
- **Estimate:** S. One run; Tre spends 5 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** None noted.

#### P1B-18 · 404 and shared empty/error adoption
- **Maps:** R5; A4b, the 404 mark.
- **Goal:**
  - A tint-only Room 404.
  - Island error and empty branches adopt the kit's Vessel.
- **Files / areas:**
  - `CSS/HearthWriteRoom.css`: a 404 block for the Kadence 404 template with body class `hw-error-page` (`functions.php:937–939`).
  - The error and empty branches of the home, explore, collections, library, communities, feed, messages and notifications islands [VERIFY each].
- **Inputs:** ROLLOUT R5.
- **Acceptance:**
  - No fake content.
  - Axe is clean.
  - T3 passes.
- **Tests / evidence:** T3 on `/does-not-exist/` and on forced island errors (mocked fetch).
- **Depends on:** P1A-11.
- **Estimate:** S. One run; Tre spends 5 minutes.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** None noted.

#### P1B-19 · Phone-smoke fix bundle (flagship)
- **Maps:** the mobile part of the DoD for R1–R5.
- **Goal:** Fix what Tre's real-phone smokes on live (`?hw_room=1`) find in R1–R5.
- **Files / areas:** Room-scoped CSS only, in the Room files of the affected surfaces.
- **Inputs:** Tre's smoke notes in PROGRESS.md.
- **Acceptance:**
  - Every smoke note is closed or deferred with Tre's OK.
  - Each surface is marked "Smoked" in PROGRESS.md.
- **Tests / evidence:** T1 at 360 and 390 on the affected surfaces.
- **Depends on:** P1B-08, P1B-10, P1B-15, P1B-17, P1B-18, plus a promote (§7.3).
- **Estimate:** S. One run; Tre spends 30 minutes smoking and 10 minutes reviewing.
- **Runner:** Tier B cloud agent. Review: Tier B.
- **Risks:** If the fixes exceed 600 lines, split them per surface.

### 3.4 Phase 2 — Discovery and library

**Exit gate G-P2.**
- P2-01 through P2-09 are merged.
- T1 evidence for each page, with the atmosphere level as set in ROLLOUT §1a: Explore and Collections are tint-only; Library and Weekly Prompt are scene.
- Tre has smoked each page on live.

Each block lists Maps, Depends on, Size and Runner on its first line. Goal, Files, Inputs, Acceptance, Tests and Risks follow. U1–U8 apply to every slice.

#### P2-01 · Explore: toolbar and filters
**Maps** R6 a · **Depends on** P1A-03, P1A-07, P1A-08 [O2: Explore mockup] · **Size** M · **Runner** B cloud / B review
- **Goal:** Room toolbar, filter chips and the filter sheet (phone).
- **Files:** Room blocks under `frontend/src/sections/explore/` [VERIFY dir], `frontend/src/islands/explore/main.tsx` (gated Room CSS import), and guards in `CSS/HearthWriteExploreReactShell.css` and `.min`.
- **Inputs:**
  - ROLLOUT R6
  - O2 (Explore mockup)
  - `assets/pages-explore.jpg` (round 2; reference only)
- **Acceptance:**
  - Filters and URL state are unchanged.
  - `HearthwriteExplore` (with `hw_story_nonce`) is untouched.
  - The phone sheet uses `Dialog`.
- **Tests:** T1. The flag-off baseline on `/explore/`, including `?hw_explore_dummy=1` and `?hw_explore_pad=1`.
- **Risks:** Under the Room, dummy and pad modes must render vessels, not books (R-27).

#### P2-02 · Explore: results, PromoCards, phone stream
**Maps** R6 b · **Depends on** P2-01 · **Size** M · **Runner** B cloud / B review
- **Goal:** Results grid, PromoCards and the phone stream, using the kit cards.
- **Files:** Explore sections (Room path) and Explore Room CSS.
- **Inputs:** ROLLOUT R6; O2.
- **Acceptance:** Pagination and infinite load are unchanged; empty results use the kit Vessel; no overflow at 360.
- **Tests:** T1.
- **Risks:** The `insertPromoSlots` occupancy rules.

#### P2-03 · Collections: WTR, Best Story, rank list (+ R10 check)
**Maps** R7 a, R10 · **Depends on** P1A-07 [O2: Collections mockup] · **Size** M · **Runner** B cloud / B review
- **Goal:** Room style for the WTR block, Best Story and the rank list. Confirm the retired Rankings route still redirects.
- **Files:** `frontend/src/sections/collections/` [VERIFY] and guards in `CSS/HearthWriteCollectionsReactShell.css` and `CSS/HearthWriteCollections.css` (49 `!important`).
- **Inputs:**
  - ROLLOUT R7 and R10
  - `PHP/HearthWriteRankings.php:403–465`
  - O2
- **Acceptance:**
  - `/rankings/` still returns 301 to the Collections rankings URL (`hw_rankings_redirect_to_collections`).
  - The `[hearthwrite_rankings]` output is unchanged.
  - Rank numbers match flag-off.
- **Tests:** T1, plus `curl -sI http://localhost/WordPressWebsite/rankings/` in the evidence.
- **Risks:** None; R10 is verify-only.

#### P2-04 · Collections: shelves, phone directory, detail modal
**Maps** R7 b · **Depends on** P1A-08, P2-03 · **Size** M · **Runner** B cloud / B review
- **Goal:** Collection shelves, the phone directory, and the collection detail modal built on `Dialog`.
- **Files:** The Collections sections (Room path).
- **Inputs:** ROLLOUT R7.
- **Acceptance:** Modal accessibility as in P1A-08; directory search unchanged.
- **Tests:** T1.
- **Risks:** A modal duplicating StoryPreview. Reuse it when the content is a story.

#### P2-05 · Collection archive
**Maps** R8 · **Depends on** P2-03 · **Size** S · **Runner** B cloud / B review
- **Goal:** Room style for the PHP archive route (`hw_collection_slug`).
- **Files:** **NEW** `CSS/HearthWriteRoomCollectionArchive.css`, guards in `CSS/HearthWriteCollectionArchive.css`, and `JS/HearthWriteCollectionArchive.js` (markup hooks only, if needed).
- **Inputs:** ROLLOUT R8.
- **Acceptance:** Paging and sorting unchanged; tint-only.
- **Tests:** T2.
- **Risks:** Client-rendered cards must use the kit classes.

#### P2-06 · Library: shelf-wall scene, Continue, shelves
**Maps** R9 a, A4c · **Depends on** P1A-15, P1B-12, P1B-13 [O2: Library mockup] · **Size** M · **Runner** B cloud / **A** review
- **Goal:** The Library scene (shelf wall), the Continue row and the shelves, reusing the hover-light behaviour and the preview modal.
- **Files:**
  - Library sections (Room path) and `frontend/src/islands/library/main.tsx`
  - guards in `CSS/HearthWriteLibraryReactShell.css`
  - the Set 4c brief in `design/assets/sets/set4-library/` and `partials/scene-library-wall.svg`
- **Inputs:** ROLLOUT R9; ASSET-PIPELINE §6; O2.
- **Acceptance:**
  - The scene stays within budget.
  - Only real user books appear; empty shelves are vessels.
  - The preview modal behaves as on Home.
- **Tests:** T1, plus the empty-library fixture.
- **Risks:** Render cost (R-08).

#### P2-07 · Library: history, lists, empty, phone
**Maps** R9 b · **Depends on** P2-06 · **Size** S · **Runner** B cloud / B review
- **Goal:** Reading history, custom lists, the empty state and the phone layout.
- **Files:** Library sections (Room path).
- **Inputs:** ROLLOUT R9.
- **Acceptance:** List actions use the existing AJAX; no overflow at 360.
- **Tests:** T1 at 360 and 390.
- **Risks:** None noted.

#### P2-08 · Weekly Prompt: desk band and prompt block
**Maps** R11 a, A4c · **Depends on** P1A-03, P1A-15 [O2: Weekly Prompt mockup] · **Size** M · **Runner** B cloud / B review
- **Goal:** The desk-band scene with a small SVG hourglass at the top right, and the prompt block.
- **Files:**
  - `PHP/HearthWriteArenaRender.php` (calls `hw_room_scene('prompt-band')`)
  - guards in `CSS/HearthWriteArena.css` (61 `!important`)
  - **NEW** `CSS/HearthWriteRoomArena.css`
  - the Set 4c brief and `partials/scene-prompt-band.svg`
- **Inputs:** ROLLOUT R11; `assets/pages-weekly-prompt.jpg` (reference); O2.
- **Acceptance:** The hourglass is SVG, with no raster; the countdown logic is unchanged.
- **Tests:** T1.
- **Risks:** None noted.

#### P2-09 · Weekly Prompt: write, leaderboard, archive
**Maps** R11 b · **Depends on** P1A-10, P2-08 · **Size** M · **Runner** B cloud / B review
- **Goal:** The submission form, the leaderboard and the archive.
- **Files:** `PHP/HearthWriteArenaRender.php` (Room classes), Room Arena CSS, and Arena guards.
- **Inputs:** ROLLOUT R11.
- **Acceptance:** Submission and voting AJAX are unchanged; form states come from the kit.
- **Tests:** T1, as a writer user and as a guest.
- **Risks:** None noted.

### 3.5 Phase 3 — Social and economy

**Exit gate G-P3.**
- P3-01 through P3-11 are merged, with T1/T2 evidence.
- The cosmetics regression is clean (§6.3).
- Tre has smoked these pages on live.

#### P3-01 · Communities: discovery
**Maps** R12 a · **Depends on** P1A-07, P1A-08 [O2: Communities mockup] · **Size** M · **Runner** B cloud / B review
- **Goal:** Tint-only Room style for the community discovery hub.
- **Files:** `frontend/src/sections/communities/` [VERIFY] (Room path), `islands/communities/main.tsx`, and guards in `CSS/HearthWriteSocialReactShell.css`.
- **Inputs:** ROLLOUT R12; `docs/social-system.md`.
- **Acceptance:** Join/leave use the existing endpoints; T1 passes.
- **Tests:** T1.
- **Risks:** None noted.

#### P3-02 · Communities: room view and PHP board
**Maps** R12 b · **Depends on** P1B-06, P3-01 · **Size** M · **Runner** B cloud / **A** review
- **Goal:** The community room view and the PHP board, in Room style.
- **Files:**
  - `PHP/HearthWriteCommunityRender.php` (Room classes)
  - guards in `CSS/HearthWriteCommunity.css` (883 `!important`)
  - **NEW** `CSS/HearthWriteRoomCommunity.css`
- **Inputs:** ROLLOUT R12; the P1B-06 guard notes.
- **Acceptance:**
  - Posting, moderation and topic follow are unchanged.
  - The story-page community tab baseline still holds.
- **Tests:** T1, plus the story-page baseline.
- **Risks:** R-01; a guard collision with P1B-06.

#### P3-03 · Feed and post focus
**Maps** R13 · **Depends on** P3-01 · **Size** M · **Runner** B cloud / B review
- **Goal:** Feed and post-focus views.
- **Files:** Feed sections (Room path), `islands/feed/main.tsx`, and `SocialReactShell` guards.
- **Inputs:** ROLLOUT R13.
- **Acceptance:** Infinite scroll and reactions are unchanged.
- **Tests:** T1.
- **Risks:** None noted.

#### P3-04 · Messages
**Maps** R14 · **Depends on** P3-01 · **Size** M · **Runner** B cloud / B review
- **Goal:** Room style for message lists and threads.
- **Files:** Messages sections (Room path) and guards in `CSS/HearthWriteMessages.css`.
- **Inputs:** ROLLOUT R14; `docs/social-messaging-system.md`.
- **Acceptance:** Send and receive work; blocked-user states render.
- **Tests:** T1. The existing `messages.spec.js` passes.
- **Risks:** None noted.

#### P3-05 · Notifications
**Maps** R15 · **Depends on** P3-01 · **Size** S · **Runner** C→B cloud / B review
- **Goal:** Notifications list in Room style, derived from P3-04.
- **Files:** Notifications sections (Room path) and guards in `CSS/HearthWriteNotifications.css`.
- **Inputs:** ROLLOUT R15.
- **Acceptance:** Mark-read works; the empty state comes from the kit.
- **Tests:** T2.
- **Risks:** None noted.

#### P3-06 · Profile: header, stats, stories
**Maps** R16 a · **Depends on** P1A-02, P1A-07 [O2: Profile mockup] · **Size** M · **Runner** B cloud / B review
- **Goal:** The profile header, stats and stories in Room style. Cosmetic frames and badges render exactly as they do with the flag off.
- **Files:**
  - `PHP/HearthWriteProfileRender.php`, `PHP/HearthWriteProfileBanner.php`
  - guards in `CSS/HearthWriteProfile.css` (622 `!important`, 224 KB)
  - **NEW** `CSS/HearthWriteRoomProfile.css`
- **Inputs:** ROLLOUT R16; O2.
- **Acceptance:** No cosmetic regression (§6.3); T1 passes.
- **Tests:** T1, plus crops of the cosmetics fixture.
- **Risks:** R-01; the size of the profile CSS.

#### P3-07 · Profile: Customize Hearth, Progress, cosmetics regression
**Maps** R16 b, A4b · **Depends on** P1A-11, P3-06 · **Size** M · **Runner** B cloud / **A** review
- **Goal:** Customize Hearth, the Progress tracks and the coals mark (Set 4b).
- **Files:** `PHP/HearthWriteProfileHearth.php`, `PHP/HearthWriteProgressionRender.php`, `CSS/HearthWriteProgression.css` (guards), and the Room Profile CSS.
- **Inputs:** ROLLOUT R16; `docs/progression-system.md`.
- **Acceptance:** XP and tier displays are unchanged; cosmetic crops show no diff.
- **Tests:** T1 and the cosmetics regression.
- **Risks:** Cosmetics belong to the user, so any change is a regression.

#### P3-08 · Jobs Board
**Maps** R17 · **Depends on** P2-02 · **Size** M · **Runner** B cloud / B review
- **Goal:** The Jobs Board, reusing the Explore list pattern.
- **Files:**
  - `PHP/HearthWriteQuestBoardRender.php` [VERIFY name]
  - guards in `CSS/HearthWriteQuestBoard.css` (85)
  - **NEW** `CSS/HearthWriteRoomQuestBoard.css`
- **Inputs:** ROLLOUT R17; `docs/quest-board-system.md`.
- **Acceptance:** The escrow and Wisps/Embers labels are unchanged; T1 passes.
- **Tests:** T1.
- **Risks:** Dual-wallet wording (§9.5 #17).

#### P3-09 · Shop / cosmetics
**Maps** R18 · **Depends on** P1A-07 [O2: Shop mockup] · **Size** M · **Runner** B cloud / B review
- **Goal:** The shop shell in Room style. The cosmetic previews themselves are unchanged.
- **Files:**
  - `PHP/HearthWriteCosmeticsRender.php`
  - guards in `CSS/HearthWriteCosmetics.css` and `HearthWriteCosmeticPacks.css` (116)
  - **NEW** `CSS/HearthWriteRoomCosmetics.css`
- **Inputs:** ROLLOUT R18; O2.
- **Acceptance:** Purchase and equip flows are unchanged; previews show no diff.
- **Tests:** T1 and the cosmetics regression.
- **Risks:** None noted.

#### P3-10 · Wallet and Embers
**Maps** R19 · **Depends on** P1A-03, P1A-09 · **Size** M · **Runner** B cloud / B review
- **Goal:** `/wallet/` in Room style, showing both currencies (Embers and Wisps).
- **Files:** guards in `CSS/HearthWriteWallet.css` and `CSS/HearthWriteEmbers.css`, a **NEW** `CSS/HearthWriteRoomWallet.css`, and `PHP/HearthWriteWallet.php` (classes only).
- **Inputs:** ROLLOUT R19; `docs/monetization-system.md`.
- **Acceptance:** Stripe flows are unchanged; balances match flag-off.
- **Tests:** T2.
- **Risks:** Money surfaces. The reviewer checks that no logic changed.

#### P3-11 · Premium
**Maps** R20 · **Depends on** P1A-03 · **Size** S · **Runner** C→B cloud / B review
- **Goal:** `/premium/` (`[hearthwrite_premium]`) in Room style.
- **Files:** guards in `CSS/HearthWritePremium.css` and the Room CSS block.
- **Inputs:** ROLLOUT R20.
- **Acceptance:** CTAs and prices are unchanged.
- **Tests:** T2.
- **Risks:** None noted.

### 3.6 Phase 4 — Writer tools and utility pages

**Exit gate G-P4.**
- P4-01 through P4-21 are merged.
- Every R page is "Smoked" in PROGRESS.md.
- Lighthouse has been run for the remaining hubs.

#### P4-01 · Studio: shell frame
**Maps** R21 a · **Depends on** P1A-03, P1A-04, P1A-11 [O2: Studio shell mockup] · **Size** M · **Runner** B cloud / **A** review
- **Goal:** The Studio frame, sidebar and header in Room style (none level: tool chrome only).
- **Files:** `PHP/HearthWriteAuthorDashboard.php` (classes), guards in `CSS/HearthWriteAuthorDashboard.css` (178), and a **NEW** `CSS/HearthWriteRoomStudio.css`.
- **Inputs:** ROLLOUT R21; `docs/author-dashboard.md`; O2.
- **Acceptance:** Every `?hw_dashboard=` key still routes; T2 passes.
- **Tests:** T2 across all dashboard keys.
- **Risks:** The shared shell touches every Studio tab.

#### P4-02 · Studio: Overview
**Maps** R21 b · **Depends on** P4-01 · **Size** M · **Runner** B cloud / B review
- **Goal:** The Overview tab in Room style.
- **Files:** `PHP/HearthWriteAuthorDashboardOverviewData.php`, `OverviewExtended.php` and `OverviewRender.php` (classes only), and the Room Studio CSS.
- **Inputs:** ROLLOUT R21.
- **Acceptance:** Numbers match flag-off.
- **Tests:** T2.
- **Risks:** None noted.

#### P4-03 · Studio: phone and matrix
**Maps** R21 c · **Depends on** P4-02 · **Size** S · **Runner** B cloud / B review
- **Goal:** The phone Studio shell, and the T1 matrix for the shell.
- **Files:** Room Studio CSS.
- **Inputs:** ROLLOUT R21.
- **Acceptance:** No overflow at 360; the sidebar becomes a sheet.
- **Tests:** T1.
- **Risks:** None noted.

#### P4-04 · Studio: Stories
**Maps** R22 · **Depends on** P4-01 · **Size** M · **Runner** B cloud / B review
- **Goal:** `?hw_dashboard=stories` in Room style.
- **Files:** guards in `CSS/HearthWriteAuthorDashboardLibrary.css`; `PHP/HearthWriteAuthorDashboardStoriesCover.php`, `StoriesData.php` and `StoriesRender.php` (classes).
- **Inputs:** ROLLOUT R22.
- **Acceptance:** Story actions are unchanged.
- **Tests:** T2.
- **Risks:** None noted.

#### P4-05 · Studio: Analytics and Audience
**Maps** R23 a · **Depends on** P1B-04, P4-01 · **Size** M · **Runner** B cloud / B review
- **Goal:** `?hw_dashboard=analytics` with its `hw_analytics_tab` sub-tabs (audience, retention, reception, …).
- **Files:** guards in `CSS/HearthWriteAuthorDashboardAnalytics.css` and `HearthWriteAuthorDashboardAudience.css`; chart colours via tokens.
- **Inputs:** ROLLOUT R23. Audience is a sub-tab, not an `hw_dashboard` key (§9.5 #14).
- **Acceptance:** Charts use `--hw-pg-*`; data is unchanged.
- **Tests:** T2.
- **Risks:** Hard-coded chart colours in JS [VERIFY].

#### P4-06 · Studio: Almanac
**Maps** R23 b · **Depends on** P4-05 · **Size** S · **Runner** B cloud / B review
- **Goal:** `?hw_dashboard=almanac` in Room style.
- **Files:** The almanac CSS [VERIFY file] and the Room Studio CSS.
- **Inputs:** ROLLOUT R23.
- **Acceptance:** Content is unchanged.
- **Tests:** T2.
- **Risks:** None noted.

#### P4-07 · Studio: Chapters
**Maps** R24 · **Depends on** P4-01 · **Size** M · **Runner** B cloud / B review
- **Goal:** `?hw_dashboard=chapters` in Room style.
- **Files:** guards in `CSS/HearthWriteAuthorDashboardChapters.css`; `PHP/HearthWriteAuthorDashboardChapters*.php` (classes).
- **Inputs:** ROLLOUT R24.
- **Acceptance:** Reorder, publish and schedule work.
- **Tests:** T2.
- **Risks:** None noted.

#### P4-08 · Studio: Community and Art queue
**Maps** R25 · **Depends on** P1B-05, P4-01 · **Size** M · **Runner** B cloud / B review
- **Goal:** `?hw_dashboard=community` and the art queue [VERIFY its key].
- **Files:** guards in `CSS/HearthWriteAuthorDashboardCommunity.css` and `HearthWriteAuthorDashboardArt.css`; `PHP/HearthWriteAuthorDashboardCommunity.php` and `Art.php` (classes).
- **Inputs:** ROLLOUT R25.
- **Acceptance:** Approve/reject actions are unchanged.
- **Tests:** T2.
- **Risks:** None noted.

#### P4-09 · Studio: Monetization
**Maps** R26 · **Depends on** P4-01 · **Size** M · **Runner** B cloud / B review
- **Goal:** `?hw_dashboard=monetization` in Room style.
- **Files:** guards in `CSS/HearthWriteAuthorDashboardMonetization.css`; `PHP/HearthWriteAuthorDashboardMonetization.php` (classes).
- **Inputs:** ROLLOUT R26; `docs/monetization-system.md`.
- **Acceptance:** Payout and support data are unchanged.
- **Tests:** T2.
- **Risks:** A money surface.

#### P4-10 · Studio: Create Story and import
**Maps** R27 · **Depends on** P1A-10, P4-01 · **Size** M · **Runner** B cloud / B review
- **Goal:** `?hw_dashboard=create-story` and the import flow.
- **Files:** guards in `CSS/HearthWriteCreateStory.css` (46); `PHP/HearthWriteAuthorDashboardCreateStory*.php` and `ImportData.php` (classes).
- **Inputs:** ROLLOUT R27 (the key is `create-story`, not `create`).
- **Acceptance:** Create and import work; validation comes from the kit.
- **Tests:** T2. `import-studio.spec.js` passes.
- **Risks:** None noted.

#### P4-11 · Story Manager: shell and panels
**Maps** R28 a · **Depends on** P4-01 [O2: Manage/Focus mockup] · **Size** M · **Runner** B cloud / **A** review
- **Goal:** The `?hw_dashboard=manage&story_id=` shell, in both the focus and non-focus variants (`HW_STORY_MANAGER_FOCUS`).
- **Files:**
  - story-manager island sections (Room path)
  - guards in `CSS/HearthWriteAuthorDashboardManage.css` and `CSS/HearthWriteStoryFocus.css`
  - `PHP/HearthWriteStoryManager.php` (classes)
- **Inputs:** ROLLOUT R28; O2.
- **Acceptance:** Both variants render; panels are unchanged functionally.
- **Tests:** T2, with focus on and off.
- **Risks:** Two variants double the matrix.

#### P4-12 · Story Manager: views and editor chrome
**Maps** R28 b · **Depends on** P4-11 · **Size** M · **Runner** B cloud / B review
- **Goal:** The manager views and the Tiptap editor chrome. The editor content styles are unchanged.
- **Files:** Story-manager sections (Room path).
- **Inputs:** ROLLOUT R28.
- **Acceptance:** Saving works; no editor regressions.
- **Tests:** T2, plus a save round-trip.
- **Risks:** None noted.

#### P4-13 · Story Manager: phone sheets and matrix
**Maps** R28 c · **Depends on** P4-12 · **Size** S · **Runner** B cloud / B review
- **Goal:** Phone sheets (using `Dialog`) and the T1 matrix.
- **Files:** Story-manager Room CSS.
- **Inputs:** ROLLOUT R28.
- **Acceptance:** No overflow at 360.
- **Tests:** T1.
- **Risks:** None noted.

#### P4-14 · Focus write: desktop chrome
**Maps** R29 a · **Depends on** P4-13 [O2] · **Size** M · **Runner** B cloud / B review
- **Goal:** `/studio/write/?story_id=` [VERIFY route] desktop chrome: toolbar, word count and save state.
- **Files:** Focus-write sections or PHP [VERIFY owner] and the Room CSS.
- **Inputs:** ROLLOUT R29.
- **Acceptance:** The writing surface is unchanged; autosave works.
- **Tests:** T2.
- **Risks:** Owner unknown until verified.

#### P4-15 · Focus write: phone and matrix
**Maps** R29 b · **Depends on** P4-14 · **Size** S · **Runner** B cloud / B review
- **Goal:** Phone focus write and its matrix.
- **Files:** Room CSS.
- **Inputs:** ROLLOUT R29.
- **Acceptance:** The keyboard doesn't cover the toolbar (`visualViewport`).
- **Tests:** T1 at 360 and 390, plus a real-phone smoke.
- **Risks:** Mobile keyboards.

#### P4-16 · Settings and Appearance
**Maps** R30 · **Depends on** P0-07, P1A-03, P1A-10 [O2: Settings › Appearance mockup] · **Size** M · **Runner** B cloud / B review
- **Goal:** The `/settings/` skin, plus the final Appearance layout around the P0-07 controls (Lamp, packs and the Cinder swatch).
- **Files:**
  - `PHP/HearthWriteSettings.php` (classes and layout)
  - guards in `CSS/HearthWriteSettings.css`
  - **NEW** `CSS/HearthWriteRoomSettings.css`
- **Inputs:** ROLLOUT R30; `docs/account-settings.md`; O2.
- **Acceptance:** Every settings save path is unchanged; pause/delete flows render.
- **Tests:** T1.
- **Risks:** None noted.

#### P4-17 · Guidebook and Help
**Maps** R31 · **Depends on** P1A-02, P1A-03 · **Size** M · **Runner** B cloud / B review
- **Goal:** `/guidebook/` and `/help/` in Room style (none level, editorial).
- **Files:** `PHP/HearthWriteGuidebook*.php` and `templates/guidebook-shell.php` [VERIFY path] (classes), guards in `CSS/HearthWriteGuidebook.css`, and a **NEW** `CSS/HearthWriteRoomGuidebook.css`.
- **Inputs:** ROLLOUT R31; `docs/guidebook-system.md`.
- **Acceptance:** Search and navigation are unchanged.
- **Tests:** T2.
- **Risks:** None noted.

#### P4-18 · Suggestions
**Maps** R32 · **Depends on** P1A-03 · **Size** S · **Runner** C→B cloud / B review
- **Goal:** `/suggestions/` in Room style.
- **Files:** guards in `CSS/HearthWriteSuggestions.css` (230 `!important`) and a Room CSS block.
- **Inputs:** ROLLOUT R32.
- **Acceptance:** Voting is unchanged.
- **Tests:** T2.
- **Risks:** `!important` density.

#### P4-19 · Launch / marketing pages
**Maps** R33, A4b · **Depends on** P4-17 · **Size** S · **Runner** C→B cloud / B review
- **Goal:** The pages seeded by `PHP/HearthWriteLaunchPages.php` (`/creators/`, `/migrate-from-royal-road/`, `/originality/`, `/how-rankings-work/`), tint-only, with marks.
- **Files:** guards in `CSS/HearthWriteFeaturePromo.css` and a Room CSS block.
- **Inputs:** ROLLOUT R33; the P0-03 route check.
- **Acceptance:** Copy and links are unchanged.
- **Tests:** T2.
- **Risks:** None noted.

#### P4-20 · Legal
**Maps** R34 · **Depends on** P4-17 · **Size** S · **Runner** C→B cloud / B review
- **Goal:** `/privacy/` and `/terms/` in Room style. The content (`docs/legal/*`) is unchanged.
- **Files:** guards in `CSS/HearthWriteLegal.css` and a Room CSS block.
- **Inputs:** ROLLOUT R34.
- **Acceptance:** Text is byte-identical.
- **Tests:** T2.
- **Risks:** None noted.

#### P4-21 · Verify only: emails and admin
**Maps** R35, R36 · **Depends on** P4-16 · **Size** S · **Runner** C local / B review
- **Goal:** Confirm the Room touches neither email nor wp-admin.
- **Files:** None; a PROGRESS.md note only.
- **Inputs:** §9.5 #13; the R36 entries.
- **Acceptance:**
  - `rg -n "wp_mail_content_type|text/html" wp-content/themes/kadence-child/PHP` finds nothing new.
  - The four `wp_mail()` callers are unchanged (`Settings.php:421`, `Notifications.php:454`, `Community.php:1367`, `AccountSafety.php:265`).
  - wp-admin (`ArenaAdmin`, `ModerationAdmin`) carries no `data-hw-room` attribute.
- **Tests:** Two curls and one admin page load.
- **Risks:** None.

### 3.7 Phase 5 — Default-on and cleanup

Phase 5 starts only after G-P4.

**Deletion slices (P5-02 to P5-11).**
- They remove the legacy branches and the `:not(.hw-room)` guards for one surface group each.
- The `?hw_ui=php` fallbacks stay.
- They are mostly deletions, so the ~600-line cap counts only non-deletion lines.
- Each is one squash commit, so it can be reverted cleanly.

**Soak.** At least 2 weeks of default-on with no P1 regressions before the first deletion merges [ASSUMPTION A-18].

#### P5-01 · Default on (keep `?hw_room=0` for one release)
**Maps** C1 · **Depends on** G-P4 · **Size** S · **Runner** C local + Tre / **A** review
- **Goal:** Change the default of `hw_room_ui_enabled` to true.
- **Files:** `PHP/HearthWriteRoom.php`: the filter default changes. `?hw_room=0` and `HW_ROOM_UI=false` stay as kill switches.
- **Inputs:** §7.3 and §7.4.
- **Acceptance:**
  - Every user sees the Room after the promote.
  - `define('HW_ROOM_UI', false)` in `wp-config.php` turns it off with no deploy.
- **Tests:** Full T1 on XAMPP. Tre's live smoke.
- **Risks:** This is the one global switch. Only Tre flips it (O1).

#### P5-02 · Delete legacy: shared kit, nav, phone bars, footer
**Maps** C2 · **Depends on** P5-01 + soak · **Size** M · **Runner** B cloud / B review
- **Goal:** Remove the legacy look of the shared chrome, now that the Room is the default.
- **Inputs:** The `:not(.hw-room)` guards added in P1A-03 through P1A-11 (`rg ":not\(\.hw-room\)"` over these files); a flag-on baseline captured before the PR; §7.4.
- **Files:** `GlobalNav.css`, `Phone.css`, `Controls.css`, `Legal.css` (footer) and the toast CSS: remove the legacy rules and the guards.
- **Acceptance:** The flag-on baseline shows zero diff before and after.
- **Tests:** T1 flag-on baselines (§6.6, with the roles reversed).
- **Risks:** R-29 (bad deletion; recovery in §7.4).

#### P5-03 · Delete legacy: story page
**Maps** C2 · **Depends on** P5-01 + soak · **Size** M · **Runner** B cloud / **A** review
- **Goal:** Remove the legacy story-page look and the non-Room render branches.
- **Inputs:** `docs/design/room/audits/R1-story-css-audit.md` (P1B-01); the guards added in P1B-02 through P1B-08; a flag-on baseline captured before the PR; §7.4.
- **Files:**
  - `StoryPageCSS.css`, which is the bulk of its 937 `!important`
  - the non-Room branches in `StoryHeroRender.php`
  - the sampler fallback, which stays only if any stories still lack palettes
  - `--hw-story-void`
- **Acceptance:** Flag-on zero diff; the JSON-LD is unchanged.
- **Tests:** T1.
- **Risks:** R-29.

#### P5-04 · Delete legacy: reader
**Maps** C2 · **Depends on** P5-01 + soak · **Size** S · **Runner** B cloud / B review
- **Goal:** Remove the legacy reader chrome, keeping the reader's own reading themes.
- **Inputs:** The guards added in P1B-09 and P1B-10; a flag-on baseline captured before the PR; §7.4.
- **Files:** `ChapterReader.css` legacy rules and the non-Room branches.
- **Acceptance:** Flag-on zero diff; tracking is unchanged.
- **Tests:** T1, plus `test:phase2`.
- **Risks:** R-29.

#### P5-05 · Delete legacy: home, auth, 404
**Maps** C2 · **Depends on** P5-01 + soak · **Size** M · **Runner** B cloud / B review
- **Goal:** Remove the legacy Home, auth and 404 looks and the old shelf modals.
- **Inputs:** The guards and flag branches added in P1B-11 through P1B-18; a flag-on baseline captured before the PR; §7.4.
- **Files:**
  - the legacy Home modals (PopularRail, StorySpineShelf, GenreSpineShowcase): React hub only
  - `HomepageReactShell.css`
  - `Auth.css` legacy rules
- **Acceptance:** Flag-on zero diff.
- **Tests:** T1.
- **Risks:** R-29.

#### P5-06 · Delete legacy: explore, collections, archive, library
**Maps** C2 · **Depends on** P5-01 + soak · **Size** M · **Runner** B cloud / B review
- **Goal:** Remove the legacy discovery and library looks.
- **Inputs:** The guards and flag branches added in P2-01 through P2-07; a flag-on baseline captured before the PR; §7.4.
- **Files:** The Explore, Collections and Library React-shell CSS, `CollectionArchive.css`, and the legacy section CSS.
- **Acceptance:** Flag-on zero diff.
- **Tests:** T1.
- **Risks:** R-29.

#### P5-07 · Delete legacy: weekly prompt, jobs
**Maps** C2 · **Depends on** P5-01 + soak · **Size** S · **Runner** B cloud / B review
- **Goal:** Remove the legacy Weekly Prompt and Jobs Board looks.
- **Inputs:** The guards added in P2-08, P2-09 and P3-08; a flag-on baseline captured before the PR; §7.4.
- **Files:** `Arena.css` and `QuestBoard.css` legacy rules.
- **Acceptance:** Flag-on zero diff.
- **Tests:** T1.
- **Risks:** R-29.

#### P5-08 · Delete legacy: communities, feed, messages, notifications
**Maps** C2 · **Depends on** P5-01 + soak · **Size** M · **Runner** B cloud / B review
- **Goal:** Remove the legacy social looks.
- **Inputs:** The guards added in P3-01 through P3-05 (and P1B-06 for the story Community tab); a flag-on baseline captured before the PR; §7.4.
- **Files:** `Community.css` (883 `!important`), `SocialReactShell.css`, `Messages.css` and `Notifications.css` legacy rules.
- **Acceptance:** Flag-on zero diff.
- **Tests:** T1.
- **Risks:** R-29.

#### P5-09 · Delete legacy: profile, shop, wallet, premium
**Maps** C2 · **Depends on** P5-01 + soak · **Size** M · **Runner** B cloud / B review
- **Goal:** Remove the legacy profile and economy looks without touching cosmetics rendering.
- **Inputs:** The guards added in P3-06, P3-07 and P3-09 through P3-11; the P3-07 cosmetics regression set; a flag-on baseline captured before the PR; §7.4.
- **Files:** `Profile.css` (622), the Cosmetics CSS, `Wallet.css`, `Embers.css` and `Premium.css` legacy rules.
- **Acceptance:** Flag-on zero diff; the cosmetics regression is clean.
- **Tests:** T1.
- **Risks:** R-29.

#### P5-10 · Delete legacy: studio, story manager, focus
**Maps** C2 · **Depends on** P5-01 + soak · **Size** M · **Runner** B cloud / B review
- **Goal:** Remove the legacy writer-tool looks.
- **Inputs:** The guards added in P4-01 through P4-15; a flag-on baseline captured before the PR; §7.4.
- **Files:** The `AuthorDashboard*.css` legacy rules, `StoryFocus.css` and `CreateStory.css`.
- **Acceptance:** Flag-on zero diff.
- **Tests:** T1.
- **Risks:** R-29.

#### P5-11 · Delete legacy: settings, guidebook, suggestions, launch, legal
**Maps** C2 · **Depends on** P5-01 + soak · **Size** S · **Runner** B cloud / B review
- **Goal:** Remove the legacy looks of the utility pages.
- **Inputs:** The guards added in P4-16 through P4-20; a flag-on baseline captured before the PR; §7.4.
- **Files:** `Settings.css`, `Guidebook.css`, `Suggestions.css`, `FeaturePromo.css` and `Legal.css` legacy rules.
- **Acceptance:** Flag-on zero diff.
- **Tests:** T1.
- **Risks:** R-29.

#### P5-12 · Docs and rules merge
**Maps** C3 · **Depends on** P5-02 through P5-11 · **Size** S · **Runner** A local / Tre review
- **Goal:** Make the Room the normal way the system works.
- **Inputs:** §8.3 (the P0-01 amendment as merged); the Room sections added to engineering docs during Phases 0–4; PROGRESS.md's decisions log.
- **Files:**
  - Fold the Room sections into `docs/css-system.md`, `docs/frontend-catalog.md`, `docs/story-page-system.md` and `docs/homepage-architecture.md`.
  - Retire `prompts/` and PAGE-REDESIGN-PLAN.
  - Amend `Hearthwrite-Design-Precedence.mdc` and `Hearthwrite-Room-Design.mdc`. Any change to the precedence rule here needs **separate** approval from Tre.
- **Acceptance:** No doc describes the legacy look as current.
- **Tests:** The reviewer reads the change.
- **Risks:** Rule churn.

#### P5-13 · Retire unused tokens and assets
**Maps** C4 · **Depends on** P5-12 · **Size** S · **Runner** B cloud / B review
- **Goal:** Remove tokens and assets that nothing uses any more.
- **Inputs:** A usage scan of each token and partial over `wp-content/themes/kadence-child/`, `frontend/src/` and the P0-03 WPCode snippet list; `manifest.json`.
- **Files:**
  - Unused legacy tokens in `DesignTokens.css`, `ThemePacks.css` and `packs.css`.
  - Unused `dist/` partials.
  - The `docs/design/room/assets/` reference snippets, kept or archived as Tre decides.
- **Acceptance:** `check-room-guards.mjs` passes, and the CSS reports no unused-variable warnings [VERIFY tool].
- **Tests:** T1.
- **Risks:** Removing a token that a WPCode snippet still uses (P0-03 list).

### 3.8 Dependency overview

```mermaid
flowchart LR
  subgraph P0[Phase 0]
    P0_05[P0-05 flag] --> P0_06[P0-06 boot] --> P0_07[P0-07 Lamp]
    P0_01[P0-01 precedence] --> P0_08[P0-08 page tokens]
    P0_05 --> P0_08
    P0_02[P0-02 docs] --> P0_09[P0-09 pipeline] --> P0_10[P0-10 scene tokens]
    P0_06 --> P0_10
    P0_11[P0-11 palette] --> P0_12[P0-12 hooks]
    P0_06 --> P0_13[P0-13 harness] --> P0_14[P0-14 probes] --> P0_16[P0-16 baselines]
    P0_08 --> P0_15[P0-15 guards + CI]
    P0_09 --> P0_15
    P0_03[P0-03 audit] --> P0_16
  end
  P0 --> K[1A kit P1A-02..11]
  P0_10 --> S[1A sets P1A-01, 12..16]
  K --> ST[1B Story P1B-01..08]
  K --> RD[1B Reader P1B-09..10]
  S --> HM[1B Home P1B-11..15]
  K --> HM
  K --> AU[1B Auth / 404 P1B-16..18]
  ST & RD & HM & AU --> FX[P1B-19 phone fixes]
  FX --> P2[Phase 2] --> P3[Phase 3] --> P4[Phase 4] --> P5[Phase 5]
```

**Parallel lanes in Phase 0** (no two lanes touch the same file):
- **Boot:** P0-05 → P0-06 → P0-07.
- **Tokens:** P0-01 → P0-08 → P0-15.
- **Pipeline:** P0-02 → P0-09 → P0-10.
- **Palette:** P0-11 → P0-12.
- **Harness:** P0-13 → P0-14 → P0-16.
- **Standalone:** P0-03 and P0-04.

**Parallel lanes in Phase 1A:**
- **Kit:** P1A-02/P1A-03 first, then P1A-04 through P1A-11, which can mostly run in parallel. P1A-04 → P1A-05 is sequential, and P1A-07, P1A-09 and P1A-10 share `HearthWriteRoom.css` blocks, so merge them in order to avoid conflicts.
- **Sets:** P1A-01 → P1A-14 → P1A-15/P1A-16, alongside P1A-12 → P1A-13.

**No cycles.** Every dependency points to a slice that is lower in its own lane. The tracker (§11) lists each dependency explicitly, so the orchestrator can check this mechanically.

### 3.9 Coverage: checklist ID → slices

| ID | Slices | ID | Slices |
|---|---|---|---|
| G0.1 | P0-01 | R12 | P3-01, P3-02 |
| G0.2 | P0-02 | R13 | P3-03 |
| G0.3 | P0-04 | R14 | P3-04 |
| G0.4 | P0-08, P0-10 | R15 | P3-05 |
| G0.5 | P0-05, P0-06, P0-07 | R16 | P3-06, P3-07 |
| G0.6 | P0-11, P0-12 | R17 | P3-08 |
| G0.7 | P0-13, P0-14 | R18 | P3-09 |
| G0.8 | P0-15 | R19 | P3-10 |
| G0.9 | done; recorded in P0-02 | R20 | P3-11 |
| G0.10 | P0-16 (with P0-03) | R21 | P4-01, P4-02, P4-03 |
| S1.1 | P1A-04, P1A-05 | R22 | P4-04 |
| S1.2 | P1A-06 | R23 | P4-05, P4-06 |
| S1.3 | P1A-03 | R24 | P4-07 |
| S1.4 | P1A-07 | R25 | P4-08 |
| S1.5 | P1A-02 | R26 | P4-09 |
| S1.6 | P1A-08, P1A-09 | R27 | P4-10 |
| S1.7 | P1A-10 | R28 | P4-11, P4-12, P4-13 |
| S1.8 | P1A-11 | R29 | P4-14, P4-15 |
| S1.9 | P1A-14, P1A-15 | R30 | P0-07 (control), P4-16 (page) |
| A1 | P1A-01 (pipeline prerequisite P0-09) | R31 | P4-17 |
| A2 | P1A-12, P1A-13 | R32 | P4-18 |
| A3 | P1A-14, P1A-15, P1A-16 | R33 | P4-19 |
| A4 | A4a: no work · A4b: P1A-11, P1B-18, P3-07, P4-19 · A4c: P1B-16, P2-06, P2-08 | R34 | P4-20 |
| R1 | P1B-01 … P1B-08 | R35 | P4-21 (verify only) |
| R2 | P1B-09, P1B-10 | R36 | P4-21 (verify only) |
| R3 | P1B-11 … P1B-15 | C1 | P5-01 |
| R4 | P1B-16, P1B-17 | C2 | P5-02 … P5-11 |
| R5 | P1B-18 | C3 | P5-12 |
| R6 | P2-01, P2-02 | C4 | P5-13 |
| R7 | P2-03, P2-04 | R10 | P2-03 (verify only: retired page) |
| R8 | P2-05 | R11 | P2-08, P2-09 |
| R9 | P2-06, P2-07 | | |

---

## 4. Model routing (brief §4.4)

### 4.1 Tiers

These are capabilities, not vendors. The mapping to current model names is in Appendix A and goes stale.

| Tier | Capability | Used for |
|---|---|---|
| **A** | frontier reasoning | planning, spec and rule wording, reviews of risky slices, escalations |
| **B** | strong coding | most implementation |
| **C** | fast and cheap | mechanical edits, docs, running scripts, collecting evidence |

### 4.2 Routing table

| Job type | Tier | Where it runs | Why | Cost tip | Escalate when |
|---|---|---|---|---|---|
| **Architecture and planning** (this plan, phase re-plans) | A | local Cursor chat | Needs reasoning across many docs and contradiction-finding | Once per phase. Give it PROGRESS.md plus the phase section only. | It is already the top tier, so stop and ask Tre |
| **Spec and rule amendments**, including the precedence rule (P0-01, P5-12) | A drafts; Tre approves | local Cursor chat | Brand-lock wording has outsized impact | One run, then Tre edits the wording directly | Tre rejects twice: Tre writes it |
| **PHP and WordPress server work** (flag, boot, palette compute, cover port, WP-CLI) | B | Cursor cloud agent | Well specified and test-backed | Pass the file list and tests; no repo-wide exploration | Two failed fix rounds: A |
| **Live-copy, WPCode and production checks** (P0-03) | C, with Tre | local Cursor chat; Tre runs SSH | Needs production access | Checklist only | Any anomaly: A assesses the impact |
| **CSS/SVG implementation per page** (PHP and React) | B | Cursor cloud agent | Spec, mockup and kit make it well defined | Reuse the kit; one surface per run | Two rounds, or a legacy precedence fight: A |
| **Pattern-derived pages** (Notifications, Premium, Suggestions, Launch, Legal) | C, then B | Cursor cloud agent | They copy an existing Room pattern | Start on Tier C | One failed round: B |
| **Scene and asset scripts** (Python generators, SVG filters) | B | Grok Bot (full toolchain) or a cloud agent (Python 3.12, no Blender) | Generator code with budgets | Run `qa-budget` before asking for review | A budget breach after two rounds: A |
| **Blender render** (book stack only) | C | Grok Bot | It has Blender 4.5 | One render from the approved scene file | Over 40 KB after two tries: ship the SVG only and tell Tre |
| **QA harness and tests** (Playwright, probes, guard scripts) | B | A cloud agent writes them; the local verifier runs them | Determinism needs care | Reuse `playwright.config.js`; no dependencies beyond §0.2 | Flake rate above 2% after two rounds: A |
| **Visual verification** (run the matrix, collect evidence) | C (B to diagnose failures) | local Cursor chat on Tre's machine against XAMPP | Needs WordPress and Chrome. Images may not reach the model, so numbers come first | Run only the slice's tag; downscale screenshots to ≤ 1200 px | Two attempts disagree: stop and tell Tre images aren't rendering (Visual-Verification rule) |
| **Review** (diff, checklist, evidence) | A for slices marked risky, B for the rest | local Cursor chat, which reads the local evidence; Grok Bot for comparing screenshots against mockups | Catches precedence and contract mistakes | Pass the diff, the slice block and `summary.json`; never the repo | Reviewer and implementer disagree twice: Tre |
| **Docs and tracker upkeep** | C | inside each slice's PR; the orchestrator keeps PROGRESS.md | Cheap | No separate PRs for status changes | — |
| **Release and rollback steps** | C runbook; Tre executes | local Cursor chat, with Tre | Promotes and flag flips are Tre-only | Follow the §7 commands exactly | Anything unexpected: stop |

### 4.3 Review loop and stop rule

**The loop.**
1. The implementer (Tier B, cloud) opens a draft PR with the evidence block filled in for everything it can run.
2. The verifier (local) runs the matrix and baselines and posts the summary table as a PR comment.
3. The reviewer (Tier A or B, as the slice specifies) reads the diff, the slice block, the checklist (§5.4) and the evidence, and replies PASS or a list of findings.
4. Tre smoke-tests on XAMPP when the slice is on the critical path, then squash-merges.

**The stop rule.**
- At most two fix rounds per tier, then escalate one tier: C → B → A.
- After two escalations, stop and ask Tre with a one-paragraph summary and one question.
- Stop at once on any of these:
  - a conflict with an always-on rule
  - a contract change outside §1
  - an unanswered blocking D or O item
  - a file outside the slice's Files list

**Automatic fails.** The reviewer rejects without discussion on any of these:
- scenery beyond the page's atmosphere level
- hex outside the token files
- any flag-off diff
- a contract change
- text contrast below 4.5:1 or non-text below 3:1
- a `budgets.json` breach
- `!important` added to beat a legacy rule instead of guarding it
- fake or dummy books under the Room

### 4.4 Cost controls

- **Context.** The implementer gets only the slice block and its listed inputs. Orient with `graphify query` once the graph is built (`graphify update .`). Read in ranges; never read a whole file over 400 lines (Context-Economy rule). Don't re-read regions you already have.
- **Tier A** is used only for P0-01 and P5-12, and for the reviews marked **A** in §0.2: 18 slices in total.
- **Verification** runs by tag:
  - T3 for plumbing slices
  - T2 for middle slices
  - T1 for each page's final slice and at phase exit
- **Batching.** S-sized pattern pages may share one run when the combined diff stays under 600 lines (Notifications with Messages, Legal with Launch) [ASSUMPTION A-20].
- **Infrastructure flakes.** When infrastructure flakes, the verifier fixes the harness. It does not re-run the implementer.
- **Run budget.** The budget is one implementation run plus two fix rounds per slice, logged in the PROGRESS.md run log. If a phase uses more than 1.5× its budget, re-plan with Tier A before continuing.
- **CI minutes.** The new workflows are path-filtered (P0-15).

### 4.5 Grok Bot assumptions [ASSUMPTION A-12]

**Grok Bot can:**
- run the design-side toolchain: Linux, Blender 4.5, Chrome, svgo and the fonts under `/workspace/...`
- render the book-stack prop
- run `./run.sh all` and the QA targets
- draft geometric mockups (no AI art)
- compare screenshots against mockups
- review when asked

**Grok Bot doesn't:**
- commit to GhostTG/HearthWrite. It hands files to Code N Dev or a cloud agent, which commits them in the slice's PR.

**Where ROLLOUT §6 says "Grok Bot reviews":** Grok Bot is the *place*. The reviewer's tier still follows §0.2.

---

## 5. Prompts (brief §4.5)

The prompts are pasteable as-is. Fill in `<<…>>` fields only.

### 5.1 Master orchestrator prompt

```text
You are the Room rollout orchestrator for HearthWrite (repo GhostTG/HearthWrite, trunk develop).
Plan: docs/design/room/IMPLEMENTATION-PLAN.md. Tracker: docs/design/room/PROGRESS.md.
Rules: @Hearthwrite-Room-Rollout @Hearthwrite-Room-Assets @Hearthwrite-Room-Verification plus all always-on rules.
You do not write product code.

Each turn:
1. Read PROGRESS.md (status, open items, environment). Read only the plan sections you need:
   §0.2 for the index, §3 for the one slice you pick.
2. Pick the next slice: the lowest-numbered slice whose status is "Ready" — every "Depends on" slice is
   Merged or later, no blocking D#/O# item is open, and its phase gate (§7.2) is met or waived by Tre.
   Prefer slices in an idle parallel lane (§3.8). If none qualifies, report exactly what blocks and stop.
3. Hand off: fill the per-slice template (§5.2) with that slice block verbatim and start the runner named
   in its Runner field (Tier B/C implementation = Cursor cloud agent). Attach only the slice's Inputs.
4. Track: set the PROGRESS.md row to "In PR #<n>" with the link; log tier, runs, fix rounds in the run log.
5. Verify and review: when the implementer reports done, give the PR to the verifier (§5.3, local on Tre's
   machine), then to the reviewer (§5.4) at the tier in §0.2. Pass only diff + slice block + evidence.
6. Stop rules: max 2 fix rounds per tier, then escalate one tier; after two escalations, or on any rule
   conflict, contract change, unanswered D#/O#, or file outside the slice: stop and ask Tre — one
   paragraph, one question.
7. Never merge, push to main, promote, flip HW_ROOM_UI / hw_room_beta, or edit
   Hearthwrite-Design-Precedence.mdc / Hearthwrite-Room-Design.mdc (only slice P0-01 and P5-12 may).
8. After Tre merges: "Merged". After Tre's phone smoke on live: "Smoked". After the page's last slice is
   smoked: mark the page Done in README.md's status table.
Reply each turn with: slice chosen (or blocker), what you started, links, and the next action Tre must take.
```

### 5.2 Per-slice implementation template

This is derived from `templates/PAGE-IMPLEMENTATION-PROMPT.md`, which P0-09 moves to `design/assets/pipeline/templates/`.

```text
# Room slice <<SLICE_ID>> — <<SLICE_NAME>>   (Cursor cloud agent · one PR)

Repo GhostTG/HearthWrite · base develop · branch room/<<slice-id-lowercase>>-<<slug>> · open a DRAFT PR
into develop titled "Room <<SLICE_ID>>: <<SLICE_NAME>>". No other branches. Do not merge.

Rules: @Hearthwrite-Room-Rollout @Hearthwrite-Room-Assets @Hearthwrite-Room-Verification and every always-on
rule. If anything below conflicts with an always-on rule, stop and report — do not edit rules.

Read first, and only these:
- docs/design/room/IMPLEMENTATION-PLAN.md — the block for <<SLICE_ID>> (pasted below) and §3.0
- <<INPUTS: spec sections, mockup paths, asset-set brief, audit file>>
Orientation: run `graphify update .` then `graphify query "<<SURFACE>>"` before Read/Grep; read files in
ranges, never a whole file over 400 lines.

Slice block (verbatim from the plan):
<<PASTE THE SLICE BLOCK>>

Atmosphere level for this surface: <<none | tint-only | scene | n/a>>. Nothing beyond it.
Flag: new behaviour only behind hw_room_ui_enabled() / hw_room_surface_enabled('<<SURFACE>>') (PHP) or
html[data-hw-room="1"] / body.hw-room (CSS/JS). Flag-off must be a zero diff.

Do:
1. Map the inputs to the existing markup/classes before editing; list the mapping in the PR.
2. Make the smallest change set. Guard any legacy rule that fights the Room with :not(.hw-room) (or the
   page class) in this PR. Never add !important to win.
3. Colour only via var(--hw-pg-*), var(--hw-room-*), existing var(--hw-*)/var(--hw-fe-*). Built assets only
   from wp-content/themes/kadence-child/assets/room/dist/ (never hand-edit them).
4. Cover hover, focus-visible, active, disabled, empty, loading, error; 360/390/768/1024/1440; reduced
   motion = static; keyboard order unchanged.
Don't: add JS animation beyond one compositor-only transform; add raster (except the approved prop);
change AJAX actions, nonces, REST routes, meta keys, shortcodes or JSON-LD; touch files outside the list.

Before marking ready:
- cd frontend && npm ci && npm run lint && npm run build
- theme CSS/JS changed: cd frontend && npm run minify:theme — commit only the .min siblings of files you
  changed
- node frontend/scripts/check-room-guards.mjs --all   (after P0-15 lands)
- PHP changed: vendor/bin/phpunit -c phpunit-unit.xml.dist (CI also runs infra-static and php-tests)
- assets changed: cd design/assets/pipeline && bash run.sh qa-budget
- update the PROGRESS.md row for <<SLICE_ID>>

PR body: what changed · file→region mapping · commands run with results · acceptance checklist (from the
block, each ticked or explained) · DoD §7.1 checklist · "Needs verifier: npm run test:room -- --grep
@room-<<SURFACE>>" · open questions for Tre.
Stop rule: after 2 failed fix rounds, report what fails and stop.
```

### 5.3 Verifier prompt

Run this in local Cursor chat on Tre's machine.

```text
Verify Room PR #<<N>> (slice <<SLICE_ID>>, tag @room-<<SURFACE>>, tier <<T1|T2|T3>>) against local XAMPP.
Do not edit product code. Follow @Hearthwrite-Room-Verification and Hearthwrite-Visual-Verification.

Site: C:\xampp\htdocs\WordPressWebsite (http://localhost/WordPressWebsite) [confirm in PROGRESS §Environment].
1. Base capture (flag off):
   git -C C:\xampp\htdocs\WordPressWebsite fetch origin
   git -C C:\xampp\htdocs\WordPressWebsite checkout --detach <<BASE_SHA>>
   cd C:\xampp\htdocs\WordPressWebsite\frontend; npm ci; npm run build
   cd ..\infra\browser; npm ci; $env:HW_BASE_URL="http://localhost/WordPressWebsite"
   $env:HW_ROOM_BASE_SHA="<<BASE_SHA>>"; npm run test:room:baseline:capture -- --grep "@room-<<SURFACE>>"
2. Head:
   cd C:\xampp\htdocs\WordPressWebsite; gh pr checkout <<N>> --detach
   cd frontend; npm ci; npm run build
   cd ..\infra\browser; npm run test:room:baseline -- --grep "@room-<<SURFACE>>"
   npm run test:room -- --grep "@room-<<SURFACE>>"
3. cd C:\xampp\htdocs\WordPressWebsite; C:\xampp\php\php.exe infra\bin\hw-infra.php drift --ci
   (PHP changed) C:\xampp\php\php.exe infra\bin\hw-infra.php test
4. From infra\reports\room-evidence\<<SLICE_ID>>\summary.json post a PR comment (gh pr comment <<N>>
   --body-file <file>) with: looks × breakpoints run, flag-off max diff ratio, min text contrast (and where),
   min non-text contrast, axe serious/critical counts, overflow at 360/390, console errors, LCP/CLS/DOM
   nodes/filtered elements, PASS/FAIL per acceptance item.
5. List the screenshot paths for the human-review set (downscaled ≤ 1200 px).
If two attempts disagree or screenshots don't render for you, stop and tell Tre plainly. No PowerShell pixel
loops, no raster sweeps.
Finally: git -C C:\xampp\htdocs\WordPressWebsite checkout --detach origin/develop (leave XAMPP on develop).
```

### 5.4 Reviewer prompt

Use Tier A for slices marked A in §0.2, and Tier B otherwise.

```text
Review Room PR #<<N>> (slice <<SLICE_ID>>). Inputs: the diff, the slice block below, the verifier's comment,
and the screenshots in infra\reports\room-evidence\<<SLICE_ID>>\ (if you can see images). Do not explore the
repo beyond files in the diff. Reply PASS, or a numbered list of findings with file:line and the fix.

Slice block: <<PASTE>>

Check, in order:
1. Automatic fails (plan §4.3): scenery beyond level; hex outside token files; flag-off diff; contract change
   (AJAX action, nonce, REST route, meta key outside hw_cover_palette/hw_room_time/hw_room_beta, shortcode,
   JSON-LD); contrast < 4.5:1 text / < 3:1 non-text; budget breach; !important added to win; fake books.
2. Scope: every changed file is in the slice's Files list; ≤ ~600 changed lines excluding .min/dist/fixtures.
3. Guards: each legacy rule the Room overrides is guarded with :not(.hw-room)/page class in this PR; the
   generated .min siblings match their sources.
4. Acceptance items: each one evidenced (verifier table, test output, or code reference).
5. Brand: Hearthwrite-Design-Precedence (+ its Room section once P0-01 lands); tokens → primitives →
   components → sections for React; one paint owner per surface.
6. A11y: focus-visible, keyboard order, aria for dialogs/toggles, reduced motion/transparency, 200% zoom.
7. Docs: engineering docs and PROGRESS.md row updated.
```

---

## 6. Verification protocol (brief §4.6)

### 6.1 Who runs what, where

| Role | Runs | Where | Can't do |
|---|---|---|---|
| Implementer (Tier B, cloud) | lint, build, minify, guards, PHPUnit unit, the pipeline's `qa-budget`, Storybook tests | cloud VM (no WordPress) | the matrix, baselines, drift with WordPress loaded |
| CI | `infra-static.yml`, `php-tests.yml`, `frontend-ci.yml` (from P0-15), `room-assets-qa.yml` (from P0-15) | GitHub Actions | anything that needs a running site |
| Verifier (Tier C, local) | matrix, probes, flag-off baselines, drift, `hw-infra.php test` | Tre's machine against XAMPP (§5.3) | production checks |
| Reviewer (Tier A or B) | reads the diff and evidence | local Cursor chat | — |
| Tre | XAMPP spot check; real-phone smoke on live; Lighthouse on live; production drift and WPCode check (P0-03); merges and flag flips | phone, Chrome DevTools, SSH | — |

### 6.2 Matrix tiers

**Looks.**
- **Non-scene pages** have 5 looks: E-Day, E-Dark, Cinder, Midnight, Parchment. Cinder depends on D1.
- **Scene pages** combine 4 packs × Day, Dusk and Night.

**Tiers.**

| Tier | Used for | Combos | Breakpoints | Human-reviewed |
|---|---|---|---|---|
| T1 | each page's final slice; flagship slices; phase exits | non-scene: 5 looks · Home: 12 · other scene pages: 6 (ember × 3 times, plus cinder dusk, midnight night and parchment day) | 390, 768, 1440; also 1920 and 2560 for Home and hubs | Home 6, other scene pages 6, non-scene 5 |
| T2 | middle slices | non-scene: 5 looks · scene: the T1 set of 6 | 390, 1440 | 2–3 |
| T3 | plumbing slices | E-Day, E-Dark, Midnight | 390, 1440 | 1 |

**Always included.**
- An overflow check at 360 and 390.
- The flag-off baseline for every route the slice touches.

### 6.3 Checks, thresholds, commands

| Check | Threshold | Command or tool | Who |
|---|---|---|---|
| Lint and build | pass | `cd frontend && npm ci && npm run lint && npm run build` | implementer, CI |
| `.min` hygiene | only siblings of changed files; none stale | `npm run minify:theme`; `node frontend/scripts/check-room-guards.mjs --min` | implementer, CI |
| Hex, mirror, contracts | 0 violations | `check-room-guards.mjs --hex --mirror --contracts` | implementer, CI |
| PHP quality | CI green; no new ratchet errors | `infra-static.yml`, `php-tests.yml`; locally `C:\xampp\php\php.exe infra\bin\hw-infra.php test` | CI, verifier |
| Asset budgets | `budgets.json` | `bash design/assets/pipeline/run.sh qa-budget`; CI `room-assets-qa.yml` | implementer, CI |
| Flag-off zero diff | max diff ratio ≤ 0.002 per screenshot, dynamic regions masked | `npm run test:room:baseline` (§6.6) | verifier |
| Screenshots per tier | all rendered; viewport asserted | `npm run test:room -- --grep @room-<surface>` | verifier |
| Text contrast, over glow | ≥ 4.5:1 minimum; body ≥ 7:1 target (reported); faint alpha ≥ .55 dark / .66 day | `room-probes.js` (in the matrix) | verifier |
| Non-text and focus contrast | ≥ 3:1 | `room-probes.js` | verifier |
| Axe | 0 serious, 0 critical | `@axe-core/playwright` (in the matrix); Storybook a11y with `test: 'error'` on Room stories | verifier, CI |
| Overflow | `scrollWidth ≤ innerWidth` at 360 and 390 | matrix | verifier |
| Keyboard | focus visible; dialog traps and returns focus; Tab order unchanged | scripted walk in the matrix; Tre spot-checks | verifier, Tre |
| Reduced motion, transparency, save-data | no running animations; no blur under reduced transparency; the SVG prop under save-data or `fx=off` | `emulateMedia`, `?hw_fx=off` | verifier |
| 200% zoom | no clipped text or controls | `document.documentElement.style.fontSize='200%'` at 1440, then a check for overflow or clipping | verifier |
| Perf, indicative | LCP ≤ 2.5 s; CLS ≤ 0.05; DOM ≤ 5,000; filtered elements ≤ 200; added CSS/JS ≤ +20 KB gzip per page [ASSUMPTION A-21]. On localhost, LCP and CLS are advisory (`ROOM_PERF_MODE`, default advisory): warn and record, do not fail. Enforced on any other host. DOM and filter budgets always fail. | `room-probes.js` | verifier |
| Perf, real | Lighthouse mobile ≥ 80 and at most 5 points below legacy | Chrome DevTools Lighthouse on live: `?hw_room=1` vs `?hw_room=0`, as an admin | Tre, at page completion and phase exit |
| Cosmetics regression | frame, badge and username-effect boxes: diff ≤ 0.002, flag on vs off | crops of the fixture users in the matrix | verifier |
| Data contracts | no change outside §1 | `C:\xampp\php\php.exe infra\bin\hw-ajax-inventory.php` diffed before and after; `check-room-guards.mjs --contracts`; reviewer | verifier, reviewer |
| Drift | PASS | `hw-infra.php drift --ci` (XAMPP; server before promotes) | verifier, Tre |
| Older browsers | renders; `color-mix()` works | one Safari 16.2–16.4 device or cloud browser, plus Firefox 113+ | Tre or verifier, at G-P1A and G-P1B |
| Real phone | no layout or gesture defects | Tre's phone on live, with `?hw_room=1` | Tre |

### 6.4 Per-phase verification

| Gate | What must be verified |
|---|---|
| **G-P0** | flag-off zero diff on every route; `@room-blank` green; drift PASS on XAMPP and the server (P0-03); CI workflows green |
| **G-P1A** | T1 for the kit on `/privacy/`, one story page and `/settings/`; Sets 1–3 exit checklists; older-browser smoke |
| **G-P1B** | T1 for R1–R3, T2 for R4, T3 for R5; Lighthouse on live for story, home and reader; Tre's phone smokes; P1B-19 merged |
| **G-P2, G-P3, G-P4** | T1 for each page's last slice; Lighthouse per hub; phone smokes; cosmetics regression (P3) |
| **Phase 5** | before each deletion slice, flag-on baselines are captured and compared afterwards (roles reversed); full T1 after P5-01 |

### 6.5 Where evidence lives

**Nothing binary goes into git.**

| Where | What |
|---|---|
| PR body | the implementer's command results and acceptance checklist |
| PR comment | the verifier's summary table |
| `infra/reports/room-evidence/<slice-id>/` | screenshots and `summary.json` (gitignored through `/infra/reports/`, kept locally) |
| `infra/reports/room-baselines/<base-sha>/` | the per-PR flag-off baselines |
| PROGRESS.md | status, PR link, a one-line evidence summary, smoke notes, Lighthouse numbers, the phase-gate log |

### 6.6 Baseline protocol (flag-off zero diff)

Baselines are captured per PR from the PR's base commit, not committed. Two reasons:
- Snapshots are platform-specific (win32) and large.
- The rest of `develop` keeps moving, so committed baselines would drift.

**Steps:**
1. **Capture.** At the base SHA with the flag off, run `npm run test:room:baseline:capture`. P0-13 points `snapshotPathTemplate` at `infra/reports/room-baselines/${HW_ROOM_BASE_SHA}/…`. Two flag-off modes are captured:
   - a guest, with the pack set by cookie
   - an admin, with `?hw_room=0`
2. **Compare.** At the PR head, run `npm run test:room:baseline` against the same SHA. Thresholds:
   - `maxDiffPixelRatio` 0.002
   - regions listed in `room-matrix.js` `DYNAMIC_MASKS` are masked: dates, counts, ads, avatars
3. **Phase exit.** G-P0 compares the commit before P0-05 with `develop` HEAD, as in P0-16.
4. **Phase 5.** The roles reverse: capture the flag-on screenshots before the deletion and compare after it.

---

## 7. Definition of done, release, rollback (brief §4.7)

### 7.1 Definition of done

**A slice is done when** all of these hold:
- U1–U8 (§3.0) pass.
- Every acceptance item in its block is evidenced.
- The verifier's table shows PASS.
- The reviewer has passed it.
- Tre has squash-merged it.
- PROGRESS.md says "Merged".

**A page is done when** all of these hold:
- All of its slices are merged.
- The final slice has T1 evidence, at the tier §6.2 sets for that page.
- The ROLLOUT §5 DoD holds:
  - tokens only, with guards in place
  - the atmosphere level respected
  - packs and schemes all work
  - accessibility: 7:1 body target, 4.5:1 minimum, faint text ≥ .55, non-text ≥ 3:1 over glow, axe 0, keyboard, reduced motion, 200% zoom
  - performance targets met
  - contracts unchanged
  - every state handled
  - docs updated
  - build hygiene
  - cosmetics regression clean
- Tre has smoked it on a real phone on live, so it is "Smoked".
- Lighthouse has been recorded wherever §6.3 requires it.

**A phase is done when** its gate (§7.2) is met and Tre has signed it off in PROGRESS.md.

### 7.2 Phase gates

| Gate | Condition |
|---|---|
| G-P0 | §3.1, plus P0-01 approved and §Environment complete |
| G-P1A | §3.2 |
| G-P1B | §3.3 |
| G-P2 | §3.4 |
| G-P3 | §3.5 |
| G-P4 | §3.6, and every R page is "Smoked" |
| G-P5 | soak complete (A-18), all deletion slices merged, P5-12 and P5-13 merged |

Audit and verify-only slices may start before their phase gate.

### 7.3 Release

**The reality.** `develop` exists only on XAMPP. Deploy Droplet deploys only `main`, to hearthwrite.com (`.github/workflows/deploy-droplet.yml`). There is no staging environment, so the brief's "main only after Tre's phone smoke against live" can't run in that order. Tre accepted O1 on 2026-10-12: option A (dark launch, flag off) plus option C (LAN smoke). Only Tre flips the flag. The options:

| Option | How | Cost | Risk |
|---|---|---|---|
| **A, dark launch** (planner default) | Slices merge to `develop` with the flag off and are verified on XAMPP. Promote `develop` → `main` with `HW_ROOM_UI` undefined, per `docs/closed-beta-promote.md` (gate, PR, Deploy Droplet, migrate dry-run/apply, smoke). Tre smokes on his phone at `https://hearthwrite.com/<page>?hw_room=1` as an admin. | none | `main` carries flag-gated code that isn't released yet; the flag-off baselines limit the exposure |
| **B, staging** | A second vhost or droplet deployed from `develop`, with its own copy of the database. Phone smoke and Lighthouse happen there, before the promote. | infrastructure and database-sync effort; a new workflow (its own slice) | parity drift between staging and production |
| **C, LAN smoke** | XAMPP is reachable from Tre's phone over the LAN, through a local `WP_HOME` / `WP_SITEURL` switch in `wp-config.php`. | low | not "live": different PHP, database and network |

**Chosen (O1, 2026-10-12).** Use A for the real smoke, plus C for earlier catches. **Only Tre** flips the flag.

**The flag ramp**, under option A:

| Stage | Who sees the Room | How | Entry criteria | Who flips |
|---|---|---|---|---|
| **L0 local** | agents and Tre on XAMPP | `?hw_room=1` (admin, or `WP_DEBUG`), or `HW_ROOM_UI` in the local `wp-config.php` | slice merged | verifier |
| **L1 admins on live** | admins | `?hw_room=1` on hearthwrite.com | promote done; drift PASS on the server; flag-off baselines green | Tre (by using the parameter) |
| **L2 beta** | the listed beta users | On the server, `wp user meta update <id> hw_room_beta 1` [ASSUMPTION A-19]. Optionally, `HW_ROOM_SURFACES` lists only the surfaces that have been Smoked. | G-P1B; Lighthouse within 5 points of legacy; no P1 regressions for 1 week at L1. Rehearse a rollback once at the start of L2: set `HW_ROOM_UI=false`, confirm, then remove it. | Tre (O1) |
| **L3 everyone** | everyone | P5-01 (filter default becomes true), then a promote | G-P4; L2 ran ≥ 2 weeks with no P1 regressions | Tre only |

**What a promote must include** (`docs/closed-beta-promote.md`):
- `C:\xampp\php\php.exe infra\bin\hw-infra.php drift --ci` and `… test` on XAMPP
- the PR from `develop` to `main`
- Deploy Droplet
- `migrate --dry-run`, then `migrate --apply` (no Room migrations are expected)
- a smoke check of hearthwrite.com and the `home-*.css` asset
- Tre's L1 smoke of the surfaces that changed

### 7.4 Rollback

Work down this list and stop at the first step that fixes the problem.

1. **Flag off: seconds, no deploy.**
   - **One user:** `wp user meta delete <id> hw_room_beta`.
   - **One surface:** remove it from `HW_ROOM_SURFACES` in `wp-config.php`.
   - **Everyone:** `define('HW_ROOM_UI', false);` in `wp-config.php`. The constant beats both the beta meta and the filter.
   - Admins confirm with `?hw_room=0`.
2. **Revert: minutes.**
   - On a branch from `develop`, revert the slice's squash commit with a PR running `git revert <sha>`.
   - If the revert conflicts in `.min.*`, take either side, run `cd frontend && npm run minify:theme`, and commit the regenerated files.
   - Then promote.
3. **Cache-bust.** After a revert:
   - Theme CSS/JS gets a new `?ver`, because the deploy's git checkout rewrites the `.min` files and their mtime changes (`kchw_hw_child_asset_ver`).
   - React `app/` files are hashed by Vite.
   - `assets/room/dist/` is versioned by `manifest.json`.
   - The `wp_cache` keys for partials include the manifest version.
   - If PHP changes don't appear, reset OPcache using the ops-runbook procedure [VERIFY which tool].
4. **Re-baseline.** On XAMPP, compare the reverted `develop` against the capture taken before the slice (§6.6). Run `drift --ci`, then Tre does a phone check.
5. **A bad Phase 5 deletion.** Once legacy CSS is deleted, turning the flag off shows broken legacy pages, so **revert; don't flip the flag**.
   - Each deletion slice is one squash commit for one surface group, so the revert restores both the legacy rules and their guards.
   - This is why deletions start only after the soak (A-18) and go one surface group at a time.
6. **Data.** There are no migrations. `hw_cover_palette`, `hw_room_time` and `hw_room_beta` can stay. They're harmless when the flag is off.

---

## 8. Rule and notes files (brief §4.8)

### 8.1 Files

| File | Purpose | Attaches when | `alwaysApply` |
|---|---|---|---|
| `.cursor/rules/Hearthwrite-Room-Rollout.mdc` (new) | How to work one slice: scope, the flag-off rule, guards, PR transport, evidence, stop rules | globs: the Room docs and Room-only code paths; it can also be requested by description or @-mention | false |
| `.cursor/rules/Hearthwrite-Room-Assets.mdc` (new) | Art policy, tiers T0–T3, budgets, colour only through tokens, consuming built assets, the cover port, Blender approval | globs: the pipeline, `design/assets/`, `dist/`, `frontend/src/visual/**`, Room token and CSS files, Room PHP | false |
| `.cursor/rules/Hearthwrite-Room-Verification.mdc` (new) | Matrix, probes, baselines, evidence, who runs what, image-blindness handling | globs: `infra/browser/**`, the Room guard scripts, the Room workflows, PROGRESS.md | false |
| `docs/design/room/PROGRESS.md` (new) | The tracker the orchestrator updates: one row per slice, environment, decisions, open items, run log, phase-gate log | — | — |
| `docs/design/room/README.md` (rewritten) | Index of documents with their status, the phase status table, how to start | — | — |

**How they relate to the existing rules.**
- The three new rules are **subordinate** to every always-on rule, and especially to `Hearthwrite-Design-Precedence.mdc`.
- Until P0-01 merges, the Phase 0 note in `Hearthwrite-Room-Design.mdc` also binds.
- When a new rule disagrees with an always-on rule, the agent stops and reports. It never resolves the conflict by editing a rule.
- The new rules restate nothing that the always-on rules already say: Recraft and AI art, visual verification, context economy, graphify. They point to those rules instead.

### 8.2 Outlines

These are the contents of the files created in this pass.

- **Room-Rollout:**
  - scope and precedence
  - one slice = one PR (branch name, Files list, line cap, dependencies merged)
  - flag-off zero diff (PHP helpers, CSS hooks, guards, no `!important`, legacy tokens left alone)
  - contracts (approved keys; D-items for anything else; reuse of existing handlers)
  - atmosphere levels
  - build hygiene (commands, `.min` policy)
  - PROGRESS.md upkeep
  - stop rules and automatic fails
- **Room-Assets:**
  - art policy (CSS, SVG and geometric only; no Recraft for the Room)
  - tiers T0–T3, and T3 approval
  - the one approved raster prop, with its limits and fallback
  - colour only through the token families
  - source vs built paths; never hand-edit `dist/`
  - `budgets.json` as the enforcement source
  - scene rules (static first, reserved areas, `aria-hidden`, flame as the only default animation)
  - occupancy
  - the PHP cover port and golden tests
  - toolchain facts
- **Room-Verification:**
  - roles and where each runs
  - matrix looks and tiers, and the QA URL format
  - thresholds
  - the baseline protocol
  - evidence locations
  - image-blindness handling (numbers first; downscale; stop after two disagreeing attempts)
  - Lighthouse and phone smokes are Tre's

### 8.3 Text for the P0-01 precedence amendment

Do not apply this here; P0-01 applies it.

**Append to `.cursor/rules/Hearthwrite-Design-Precedence.mdc`:**

```markdown
## Room surfaces (only when the Room flag is on)

When `html[data-hw-room="1"]` / `body.hw-room` is present (docs/design/room/IMPLEMENTATION-PLAN.md), the
lines below replace the matching locks above for that surface. Flag-off surfaces keep every lock above.

- Default look: Ember by Day stays warm ivory. Ember at Dusk/Night uses the evening dark scheme chosen by
  local time; the Lamp control (Auto / Day / Dusk / Night) overrides. Non-scene pages use only Day or Dark.
- Packs: ember, cinder, midnight and parchment all recolour Room surfaces; scene pages also vary by time.
- Atmosphere is per page — none / tint-only / scene (ROLLOUT §1a). Content is the hero. The story page is
  "none": one background, one glow.
- Paper objects (notes, bookplates, catalog cards, tickets) are allowed as flat scene objects on scene pages
  only. Torn parchment, wax seals and watercolor remain banned as UI chrome.
- Type: Cormorant Garamond headings (500/600, Italic 400) with Lora Italic fallback; body type unchanged.
- Art: CSS/SVG/geometric only; no AI or painted art, no Recraft for the Room. One approved Blender raster
  prop (book stack, ≤ 40 KB, ≤ 640 px, SVG fallback); any other raster prop needs Tre's approval.
- Cover-derived colour (`hw_cover_palette`) is content colour, clamped for contrast. Hues 280–330° are chroma-capped (OKLCH C ≤ 0.04), including the moon glow, so the page never reads purple. (D5, accepted by Tre 2026-10-12.)
- Colour only through tokens: `--hw-pg-*` (page), `--hw-room-*` (scene), existing `--hw-*` / `--hw-fe-*`.
- Shelf interaction: hover-light plus a click preview modal (bottom sheet on phones); Follow, not Like.
- The occupancy lock above is unchanged.
```

**Edits to `.cursor/rules/Hearthwrite-Room-Design.mdc`.** Each line replaces superseded text:
1. "Shelf reveal is pull and bookplate … Touch opens the Flyleaf sheet" → hover-light plus a click preview modal, with a bottom sheet on phones (SHELF-DETAIL-OPTIONS, LOCKED).
2. "No generated art … raster" → tiers T0–T3, with one approved raster prop (book stack) and an SVG fallback. The hourglass is SVG.
3. "Port geometry, not the Python" → generated assets come from the pipeline, and the cover generator is ported to PHP and checked against golden files.
4. Resolved decision 3 (Cormorant for italic accents only) → Cormorant headings 500/600 plus Italic 400, with Lora Italic as the fallback.
5. "Wisps only. No other currency in new UI." → no new currencies. Embers (hard) and Wisps (soft) display as they do today (`docs/monetization-system.md`).
6. "Surfaces stay `--hw-*`/`--hw-fe-*`; the room layer only adds `--hw-room-*` and `--hw-lamp-*`" → also `--hw-pg-*` (the page palette contract).
7. Resolved decision 4 (acceptance is 4 × 3 × 6 key pages) → non-scene pages collapse to Day and Dark. The matrix tiers are in IMPLEMENTATION-PLAN §6.2.
8. "Source of truth" → IMPLEMENTATION-PLAN, STORY-PAGE-SPEC, SHELF-DETAIL-OPTIONS, ROLLOUT-CHECKLIST and ASSET-PIPELINE. PAGE-REDESIGN-PLAN and `prompts/` are superseded where they conflict.
9. Remove the Phase 0 note once the precedence section has landed.

**Edits to `.cursor/rules/Hearthwrite-Engineering-Docs.mdc`.** Add §2 table rows for `Hearthwrite-Room-Design`, `Hearthwrite-Room-Rollout`, `Hearthwrite-Room-Assets`, `Hearthwrite-Room-Verification` and `context-routing`.

**Checklist for P0-01 acceptance.** The amendment must cover:
- the ivory Day / evening scheme under ember
- atmosphere per page
- paper objects
- Cormorant headings
- one raster prop
- cover tint and purple (D5)
- the `--hw-pg-*` contract
- the Day/Dark collapse and the matrix
- hover-light plus modal
- dual-wallet wording
- the PHP cover port
- the Engineering-Docs index

---

## 9. Risks, assumptions, open items (brief §4.9)

### 9.1 Open items carried in from Tre

These come from Tre's message, quoted exactly: "live Deploy Droplet target and who flips the flag, order of the missing mockups, Tre's final visual sign-off on Home v2." They are expanded with brief §6.

**Accepted by Tre, 2026-10-12:** O1 — dark launch (option A, flag off), LAN smoke (option C), and only Tre flips the flag. O3 Home v2 was accepted the same day. O2 stays open. The story Day drafts and the compact bar in O3 stay open.

| # | Open item | What the tree shows | Planner proposal | Blocks | Needed by | Status |
|---|---|---|---|---|---|
| **O1** | **Live Deploy Droplet target, and who flips the flag.** Brief §6.1 also asks whether staging exists for Lighthouse. | `deploy-droplet.yml` deploys only `main`, to production (`/var/www/hearthwrite`). `develop` exists only on XAMPP. There is no staging. | Option A (dark launch) plus option C (LAN smoke); §7.3. Only Tre flips the flag. Lighthouse runs on live as an admin with `?hw_room=1`. | the "Smoked" state for every page; ramp stages L1–L3; P0-03's server rows | before week 1 | **Accepted 2026-10-12** |
| **O2** | **Order of the missing mockups.** Brief §6.2 lists Reader, Explore, Collections, Login, Library, Profile, Weekly Prompt, Studio shell, Settings › Appearance, Shop. | Only Story (v3A) and Home v2 have mockups in the bundle. | Follow the critical path: 1 Reader (P1B-09) · 2 Login (P1B-16) · 3 Explore (P2-01) · 4 Collections (P2-03) · 5 Library (P2-06) · 6 Weekly Prompt (P2-08) · 7 Profile (P3-06) · 8 Communities hub, room and feed (P3-01) · 9 Shop (P3-09) · 10 Studio shell (P4-01) · 11 Story Manager and Focus (P4-11, P4-14) · 12 Settings › Appearance (P4-16). Items 8 and 11 aren't on the brief's list [ASSUMPTION: they need one too]. Grok Bot drafts them in parallel, geometric only. | every slice marked [O2] | Reader by Phase 1B week 2 | Open |
| **O3** | **Tre's final visual sign-off on Home v2.** Brief §6.3 adds the story-page Day drafts and the compact sticky-bar mockup. The Home pack-variant proof has been delivered as `assets/home/home-v2-packs.jpg`. | — | Sign off on Home v2 before P1A-14 starts. Sign off on the story Day drafts and the compact bar before P1B-07 and P1B-08. | P1A-14, P1B-07, P1B-08, P1B-11 | P1A-14 starts in Phase 1A week 1 | Home v2 accepted 2026-10-12. Story Day drafts and the compact bar stay open |

### 9.2 New decisions found by this pass (D1–D9)

**Accepted by Tre, 2026-10-12:** D1, D2, D5 and D6, each as the recommendation in the table. D3 and D4 stay open and still block the slices named. For D7–D9, the recommendation applies unless Tre objects.

| # | Decision | Recommendation | Alternatives | Blocks | Status |
|---|---|---|---|---|
| **D1** | **Pack and scheme mapping under the Room.** "Four packs from day one" is locked, but the tree folds Cinder into Ember dark, and Midnight and Parchment have light twins. | A Room-only un-fold. The Room path stores and reads `cinder`; the legacy sanitizer keeps folding it into Ember dark, so flag-off is unchanged. Under the Room, Ember is light by Day and dark at Dusk and Night. Cinder, Midnight and Parchment are always dark, and their light twins appear only with the flag off. | Un-fold Cinder everywhere, which changes what legacy users see. Or ship three packs, which contradicts the locked decision. | P0-06, P0-08, the P0-13 looks | **Accepted 2026-10-12.** Cinder is its own pack only under the Room. |
| **D2** | **How the Lamp setting is sent and stored.** | Add an optional `room_time` field (`auto`, `day`, `dusk` or `night`) to the existing `hw_ui_theme_save` action, and a `room_time` key to its response. Store it in `hw_room_time` user meta; guests use a cookie. Nothing is removed, and the nonce is unchanged. | A new AJAX action, which adds surface area. | P0-07 | **Accepted 2026-10-12.** `room_time` via the existing theme-save action. |
| **D3** | **The fields the preview modal needs.** | Add read-only fields to the spine-detail REST response used by `fetchSpineDetail`: `following` for the current user, `status`, `chapter_count`, and `progress` for logged-in users. The fields are additive, and the cache is keyed per user only for `following` and `progress`. | A second request when the modal opens, which adds latency. Or drop Follow from the modal, which contradicts a locked decision. | P1B-13 | Open |
| **D4** | **How procedural covers are delivered.** | Under the Room, the no-cover fallback becomes `hw_room_cover_url($id, $tier)`, a cached SVG in `uploads/hw-room-covers/`. It replaces `via.placeholder.com`. Flag-off is unchanged. | Inline SVG per card (heavier HTML). Or keep the placeholder. | P1A-13 | Open |
| **D5** | **Purple.** The brand bans purple, but cover-derived tints can be violet, and the night scene's moon glow is lavender `#cdb8ff` (§9.5 #53). | Cap the chroma of hues 280–330° (OKLCH C ≤ 0.04) so they read as grey-mauve. The policy is filterable, and the P0-01 wording is in §8.3. Swap the moon glow for a cool-neutral token. | Shift those tints to the nearest allowed hue. Or exempt content colour from the ban. | P0-01, P0-11, P1A-14 | **Accepted 2026-10-12.** Chroma cap, including the moon glow. |
| **D6** | **Byte budgets.** Architecture §5.6 allows ≤ 2 WOFF2 files totalling ≤ 40 KB, and ≤ 18 KB gzip and ≤ 450 nodes per scene variant. `budgets.json` says 45 KB gzip and 3,500 elements, measured on Home v2. The Oct 11 lock asks for three Cormorant faces with Latin-Ext. | Make `budgets.json` authoritative for scenes. For fonts, use three faces with Latin preloaded under the flag and Latin-Ext through `unicode-range`. Cap the Latin set at 90 KB [ASSUMPTION; P0-04 measures it]. | Drop Latin-Ext. Use a variable font. Or trim the scenes to the 18 KB budget (redrawing Home v2). | P0-04, P0-15, P1A-14 | **Accepted 2026-10-12.** `budgets.json` for scenes, and three Cormorant faces under the flag. The 90 KB Latin cap stays an assumption for P0-04 to measure. |
| **D7** | **Effects control.** The architecture docs and the old prompts include a user-facing Effects toggle; the Oct 11 decisions mention only the Lamp. | No user-facing control. `data-hw-fx` is set automatically from reduced motion, reduced transparency, contrast preference, save-data and device memory, with `?hw_fx=off` for QA. | Add an Effects row to Settings › Appearance. | P0-07 scope, P4-16 | Default applies unless Tre objects |
| **D8** | **Share needs JavaScript.** STORY-PAGE-SPEC allows no new JS beyond the compact-bar observer and the tab switcher, but Share has no handler. | A delegated handler of about 30 lines in `HearthWriteStoryFrontendJS.js`: `navigator.share`, with a copy-link fallback and a toast. No endpoint. | Make Share a plain link with no handler. | P1B-03 | Default applies unless Tre objects |
| **D9** | **Where the preview modal is used.** | Under the Room, every Home shelf or rail that opens a story uses the single preview: PopularRail, StorySpineShelf and GenreSpineShowcase. HiddenGems keeps its inline feature panel [ASSUMPTION]. On phones it opens as a bottom sheet (locked). | Also convert HiddenGems. | P1B-13 | Default applies unless Tre objects |

### 9.3 Risk register

Each item is labelled risk, assumption or open item, and has an owner. Owners are Tre, the orchestrator, the implementer, the verifier, the reviewer or CI.

| ID | Type | Risk | Mitigation | Owner |
|---|---|---|---|---|
| R-01 | risk | **Legacy CSS fights the Room.** The legacy CSS has 4,179 `!important` declarations, `!important`-pinned pack tokens and WPCode CSS such as #445. | Guards ship in the same PR; P1B-01 audits the story page first; legacy tokens are never redefined; any `!important` added to win is an automatic fail; P0-03 checks the snippets. | implementer, reviewer |
| R-02 | risk | **Merge conflicts in `.min.*`** (two conflicted last time). | Commit only the siblings of changed sources; on conflict, take either side and run `npm run minify:theme`; merge slices that share `HearthWriteRoom.css` in order. | implementer |
| R-03 | risk | **A stale `.min`.** Production prefers the `.min` file (`kchw_hw_serve_minified_asset`), so an edited source without a fresh `.min` ships the old code. | The `check-room-guards.mjs --min` check in CI (P0-15). | CI |
| R-04 | risk | **WPCode snippets drift from repo files.** A twin snippet defining the same function silently wins. | P0-03 inventory; the §2.4 procedure; `drift --ci` before every promote. | Tre, verifier |
| R-05 | open item | **Loader flag on production.** The docs disagree with each other (§9.5 #3). If production runs WPCode copies, it might never load the Room PHP. | P0-03 records the production value. P0-05 checks that its guarded require runs whatever the flag is [VERIFY at `functions.php:262–301`]. | Tre, implementer |
| R-06 | risk | **`color-mix()` support.** The floor is Safari 16.2+ and Firefox 113+, with no fallback (accepted by Tre). Only Chrome has been verified. | Smoke one Safari 16.2–16.4 browser and one Firefox at G-P1A and G-P1B; degradation is documented in ASSET-PIPELINE §9. | Tre, verifier |
| R-07 | risk | **The cover generator exists only in Python.** The PHP port's output could drift from it. | An explicit PRNG; golden-file parity tests; Tier A review of P1A-12. | implementer, reviewer |
| R-08 | risk | **Home render cost.** Home has 4,734 DOM nodes and 178 filtered elements against budgets of 5,000 and 200. Real devices are untested. | Lazy rows 2–3 on the cheaper tier; `data-hw-fx=lite` heuristics; the perf probe; Tre's phone and a low-end Android at P1B-15. | verifier, Tre |
| R-09 | risk | **Thin contrast margins.** The minimum is 4.68–4.85 per pack against 4.5; the "This week" label is 4.60 on Parchment. | Contrast probe on every token, glow or wall change; fail below 4.5; P0-08 lightens tokens where needed. | verifier |
| R-10 | open item | **Missing mockups** (O2). | Grok Bot drafts them in the O2 order; slices stay blocked until Tre approves. | Tre |
| R-11 | risk | **Credit and cost overrun.** | §4.4 controls; the run log; re-plan with Tier A at 1.5× a phase's budget. | orchestrator |
| R-12 | risk | **Tre's time** for smokes, reviews and merges sets the schedule. | Batch smokes, one session per promote; keep the human-review sets small; "Smoked" is tracked separately from "Merged" so work continues. | Tre, orchestrator |
| R-13 | open item | **No staging; the only live smoke is production** (O1). | Dark launch with the flag off; the admin-only QA parameter; flag-off baselines before each promote. | Tre |
| R-14 | risk | **Only Tre's XAMPP can run the matrix**, and its data differs from production. | Seed data with `hw-room-fixtures.php`; record the environment in PROGRESS.md. | verifier |
| R-15 | risk | **Baseline drift and flakes**: fonts, animation, dynamic data. | `?hw_fx=off`, masks, a fonts-ready wait, capture per PR from the base SHA; a flake rate above 2% escalates. | verifier |
| R-16 | risk | **The pipeline toolchain isn't portable** (Python ≥ 3.12, Linux paths, Chrome, Blender). | P0-09; CI runs the pipeline on Ubuntu; Grok Bot renders. | implementer |
| R-17 | risk | **The legacy fallback calls `via.placeholder.com`**, an external request that breaks if the service goes down. | Room surfaces fix it (D4). Fixing it for legacy is out of scope; Tre may file it separately. | Tre |
| R-18 | risk | **The Cinder un-fold could change what legacy users with `cinder` stored see.** | A Room-only un-fold (D1); a fixture user with `cinder` stored in the baselines. | implementer, reviewer |
| R-19 | risk | **Follow without an initial state** could unfollow from the preview. | D3 fields; the button stays disabled until the state is known; Tier A review. | implementer, reviewer |
| R-20 | risk | **Reader sync.** The nav switch syncs the reader's theme, so the Room scheme could change a reader's chosen reading theme. | Keep the existing sync (§1); P1B-09 tests the reader theme with the flag on and off. | implementer |
| R-21 | risk | **Phone tokens drift**: `--hw-phone-tab-h` is 4rem in PHP and 3.4rem in React. | P1A-05 unifies them under the Room (A-15); overlap and overflow checks at 360 and 390. | implementer |
| R-22 | risk | **An ivory flash on first paint** (`#hw-ivory-hub-canvas`) before the dark scheme applies. | P0-06's inline head script runs before paint and removes the canvas when the scheme is dark; a throttled-load check. | implementer, verifier |
| R-23 | risk | **Storybook a11y runs in `todo` mode**, so violations don't fail. | P0-15 sets `test: 'error'` for Room stories; axe in the matrix. | implementer |
| R-24 | risk | **A page cache or CDN on production** would freeze server-rendered time, scheme and flag state, and could cache `?hw_room=1` responses. | The inline script re-resolves time on the client; QA-parameter responses send `nocache_headers()` [ASSUMPTION]; P0-03 identifies the cache layer. | Tre, implementer |
| R-25 | risk | **No frontend CI today.** | P0-15 adds `frontend-ci.yml`. | implementer |
| R-26 | risk | **Lost or leaked evidence.** Playwright wipes `test-results/`, and binaries could be committed by accident. | Evidence goes in the gitignored `infra/reports/room-evidence/`; the reviewer rejects binaries. | verifier, reviewer |
| R-27 | risk | **Occupancy.** Dummy or pad modes could render fake books under the Room. | Vessels only; an automatic fail; empty-shelf fixtures. | reviewer |
| R-28 | assumption | **`?hw_ui=php` fallbacks stay legacy-styled under the Room** (A-07), which gives a mixed look if the fallback triggers. | Accept it for now; record it in the docs; Phase 5 decides. | Tre |
| R-29 | risk | **A bad Phase 5 deletion.** After deletion, turning the flag off no longer restores the old look. | The soak (A-18); one deletion slice per surface group; flag-on baselines before and after; the revert path in §7.4. | implementer, Tre |
| R-30 | risk | **`docs/`, `design/` and `infra/` may be web-reachable on production**, because the whole repo lands in the web root. | P0-03 checks HTTP access; Tre adds deny rules in the server config if they are. | Tre |
| R-31 | risk | **No code graph and no vault notes**, so agents explore expensively or guess at decisions. | `graphify update .` at the start of a slice; decisions are logged in PROGRESS.md; Tre may add vault notes. | orchestrator |
| R-32 | risk | **The two page-token files drift apart** (`room.css` and `HearthWriteRoomTokens.css`). | The `--mirror` guard (P0-15). | CI |
| R-33 | risk | **Font weight and swap shift.** Latin-Ext adds weight (D6), and swapping to Cormorant can shift headings. | Preload only under the flag; `font-display: swap` with metric overrides [ASSUMPTION]; the CLS probe. | implementer |

### 9.4 Assumptions

Tre may veto any of these. Each is used in the slice named.

| ID | Assumption | Used in |
|---|---|---|
| A-01 | `develop@77fc4ed` plus the untracked Oct 11 bundle is the complete Room state. No other Room work is in flight on other branches. | P0-02 |
| A-02 | Tre is the only person who merges, promotes, flips flags or edits the server's `wp-config.php`. Evidence stays on Tre's machine. | §2.3, §7 |
| A-03 | Each PHP surface gets its own Room CSS file (`CSS/HearthWriteRoom<Surface>.css`), enqueued only when that surface is on. Legacy files receive only `:not(.hw-room)` guards. | §2.2, Phase 1B–4 |
| A-04 | Vite can import from the theme's `assets/room/dist/` with `?raw` (adding `server.fs.allow` for dev), and React islands may load Room CSS through a flag-gated dynamic import. | P1A-01, P1A-15, P1B-11 |
| A-05 | A local-only `HW_ROOM_QA_ANY_VISITOR` constant lets the harness render guest states. It is never defined on production. | P0-05, P1B-16 |
| A-06 | `/privacy/` is stable enough to serve as the harness self-test page. | P0-13, G-P0 |
| A-07 | The `?hw_ui=php` fallbacks of React hubs get no Room styling. | §1, R-28 |
| A-08 | An optional `HW_ROOM_SURFACES` allow-list constant supports the ramp. | P0-05, §7.3 |
| A-09 | The runtime cover cache lives in `wp-content/uploads/hw-room-covers/`, and uploads are writable on production [VERIFY in P0-03]. | P1A-13 |
| A-10 | The Cormorant WOFF2 files follow the theme's font naming, with an OFL licence file in `assets/fonts/`. | P0-04 |
| A-11 | Time bounds: day is 6–16, dusk 17–20 plus hour 5, and night otherwise. They can be tuned through `hw_room_time_bounds`. | P0-06 |
| A-12 | Grok Bot's capabilities are as described in §4.5. | §4 |
| A-13 | `@axe-core/playwright` is added as a dev dependency in `infra/browser` only, by P0-14. Nothing is installed in this pass. | P0-14 |
| A-14 | The Room nav keeps today's labels and destinations. | P1A-04 |
| A-15 | Under the Room, React's `--hw-phone-tab-h` takes the theme's `4rem` plus the safe area. | P1A-05 |
| A-16 | The card tint ring uses `hw_cover_palette` on PHP surfaces only. The React DTO is unchanged. | P1A-07 |
| A-17 | `budgets.json` gains an entry per scene layer. | P1A-14 |
| A-18 | The soak is at least 2 weeks with the Room on by default and no P1 regressions before the first deletion. | Phase 5 |
| A-19 | WP-CLI is available on the production server for `wp user meta update` [VERIFY in P0-03]. If not, use the user-edit screen. | §7.3 |
| A-20 | S-sized pattern pages may share one run when the combined diff stays under 600 lines. | §4.4 |
| A-21 | Added CSS and JS stay within +20 KB gzip per page. This comes from ROLLOUT §5, which itself marks it [ASSUMPTION]. | §6.3 |

### 9.5 Contradictions between the docs and the tree

The plan cites these items by number. "Fix in" names the slice that corrects it; P0-02 handles the doc-text corrections.

**P0-02 (2026-10-12)** corrected the doc text for #1 and #2 (ROLLOUT §6 branch names and the O1 release path), #7, #9, #11, #12, #13, #15 (the `create-story` key), #23, #29, #37, #38, #39, #40, #42 (superseded banners) and #48. Still open for their later slices: #14 (R23 audience sub-tab, P4-05), #18 (favourite note), #22 (`hw_room_partial()`, P1A-01), and the art-queue half of #15 (P4-08).

| # | Docs say | Tree (or another doc) says | Resolution | Fix in |
|---|---|---|---|---|
| **Release, environment, loader** | | | | |
| 1 | Brief §4.7 and ROLLOUT §6: deploy `develop` to a live dev or staging target, smoke there, then `main`. | `deploy-droplet.yml` deploys `main` only, to production. `develop` exists only on XAMPP. There is no staging. | O1; §7.3 options | plan; P0-02 (ROLLOUT §6) |
| 2 | ROLLOUT A6: check the live Room link "after Deploy Droplet". | The same document's flow merges to `develop` and smoke-tests before `main`. Visiting production implies `main`. | same as #1 | P0-02 |
| 3 | `docs/wordpress-architecture.md:27` and `docs/story-page-system.md:345`: the loader flag defaults to false so production can run WPCode, and `true` is a debugging aid. | `docs/ops-runbook.md:5`, `release-quality-checklist.md:132` (verified 2026-09-05) and `launch-readiness.md:13`: `true` in `wp-config.php` is the standard. The code default is false (`functions.php:24–25`). | P0-03 records the production value | P0-03 |
| 4 | ROLLOUT §7: the matrix runs per PR. | The only browser CI is `infra-browser-smoke.yml`. It needs an `HW_BASE_URL` secret pointing at a reachable site and is skipped without one [VERIFY whether it is set]. | The matrix runs locally (§6.1) | — |
| **Packs, schemes, tokens** | | | | |
| 5 | Room docs and `docs/css-system.md`: Cinder is a fourth, always-dark pack. | The catalog lists ember, midnight and parchment. The sanitizer folds `cinder` into Ember dark. The `data-hw-theme="cinder"` CSS is dead. | D1 | P0-06, P0-08 |
| 6 | Room docs: the non-Ember packs are always dark. | Midnight and Parchment have light twins in the CSS and the nav switch. | D1: the Room forces dark; flag-off keeps the twins | P0-06 |
| 7 | ROLLOUT §7: the theme-pack matrix "needs Cinder added". | `docs/release-quality-checklist.md:265` already lists ember, cinder, midnight and parchment as signed off. | Stale text | P0-02 |
| 8 | Architecture and ROLLOUT assume a React theme list covering four packs and three times. | `THEME_PACKS` exists only in Storybook, and its toolbar has no time, scheme or fx controls. | Storybook globals | P0-08 |
| 9 | STORY-PAGE-SPEC and architecture use `--hw-nav-h`. | The variable is `--hw-global-nav-h` (68, 64 or 56 px). | Use the tree's name | P0-02 |
| 10 | `Hearthwrite-Room-Design.mdc`: surfaces use `--hw-*` and `--hw-fe-*`; the Room adds only `--hw-room-*` and `--hw-lamp-*`. | The Oct 11 design adds the `--hw-pg-*` page family. | §8.3 amendment | P0-01 |
| **Story page and Studio** | | | | |
| 11 | STORY-PAGE-SPEC uses `hw_hero_get_reviews()`. | The function doesn't exist. Review data comes from the existing review helpers. | Spec text | P0-02 |
| 12 | STORY-PAGE-SPEC: Continue is a `data-hw-action="continue"` action. | It is a styled anchor, `a.hw-primary-btn` inside `.hw-action-row` (`HearthWriteStoryHeroRender.php:210–241`). | Restyle the anchor | P0-02, P1B-02 |
| 13 | ROLLOUT R35: restyle the HTML emails. | No mail call sets an HTML content type; all mail is plain text. | R35 is a no-op | P0-02, P4-21 |
| 14 | ROLLOUT R23: `hw_dashboard=analytics\|audience\|almanac`. | Audience is a sub-tab of analytics (`hw_analytics_tab`), not an `hw_dashboard` key. | Map it to the sub-tab | P0-02, P4-05 |
| 15 | ROLLOUT R27 uses `hw_dashboard=create`; ROLLOUT §4 lists `art` as a known key. | The keys are almanac, analytics, chapters, community, create-story, manage, monetization and stories. There is no `create` key and no `art` key. | Use `create-story`; the art queue's route is [VERIFY] | P0-02, P4-08, P4-10 |
| 16 | The story mockups show LIKE and SHARE in the hero. | The hero has Follow (`data-hw-action="toggle-interaction" data-type="follow"`) and no Share. Locked: Follow replaces Like, and Share stays. | Follow stays; Share is added (D8) | P1B-03 |
| 17 | `Hearthwrite-Room-Design.mdc`: "Wisps only. No other currency in new UI." | `docs/monetization-system.md` and the tree run a dual wallet: Embers (hard) and Wisps (soft). | "No new currencies"; show both as today | P0-01, P3-10 |
| 18 | The shelf and story docs say no Like or favourite action exists. | `hw_toggle_interaction` also supports `type=favorite`, though no UI exposes it. | No change; note it in the docs | P0-02 |
| 19 | STORY-PAGE-SPEC: no new JS beyond the compact-bar observer and the tab switcher. | Share needs a handler. | D8 | P1B-03 |
| 20 | Architecture §3.4 and the old prompts include a user-facing Effects toggle. | The Oct 11 decisions list only the Lamp. | D7 | P0-07 |
| **Home and shelves** | | | | |
| 21 | Spec and Tre's note: reuse "the" shelf modal; HiddenGems opens a modal on larger screens. | There are three separate implementations. PopularRail opens a modal at every width, StorySpineShelf has its own modal, and HiddenGems is an inline panel. None carries status, chapter count, follow state or progress. | D3, D9; one `StoryPreview` | P1B-13 |
| 22 | Architecture §8 (line 805) names the PHP helpers `hw_room_plaque()` and `hw_room_paper()`. | ASSET-PIPELINE uses a single `hw_room_partial($name)`. | Use `hw_room_partial()` | P1A-01, P0-02 |
| 23 | ROLLOUT R3 "What changes" still describes the Pull & bookplate card. | The locked interaction directly above it, and the Home v2 mockups, use hover-light plus a modal. | Stale text | P0-02 |
| 24 | `Hearthwrite-Room-Design.mdc`: shelf reveal is pull and bookplate; touch opens the Flyleaf sheet. | Locked: hover-light plus a click preview modal, with a bottom sheet on phones. | §8.3 | P0-01 |
| 25 | Architecture: scene tokens are hand-copied into CSS. | ASSET-PIPELINE: generated tokens are the source of truth. | Page tokens are hand-authored (`room.css` plus its mirror); scene tokens are generated into `dist/` | P0-08, P0-10 |
| 26 | `hw_tokens.py:126` emits `.hw-room[data-hw-theme=…][data-hw-time=…]`. | The boot puts those attributes on `<html>` and the class on `<body>`, so the selector never matches. | `:root[data-hw-room="1"][data-hw-theme=…][data-hw-time=…]` | P0-10 |
| 27 | ASSET-PIPELINE's `hw_room_partial` integration note uses the same `.hw-room[…]` selector. | as #26 | Doc note | P0-10 |
| 28 | The docs describe a procedural fallback when a story has no cover. | `HearthWriteHomepage.php:196` falls back to `https://via.placeholder.com/480x720?text=Hearthwrite`. | D4 | P1A-13 |
| **Art, assets, fonts** | | | | |
| 29 | ASSET-PIPELINE §1.3, §3.2 and §6, `templates/REVIEW-CHECKLIST.md`, and ROLLOUT line 235: ≤ 3 raster props, ≤ 90 KB. | The locked decision, `budgets.json` and ROLLOUT line 775: 1 prop, ≤ 40 KB per page. | `budgets.json` wins | P0-02 |
| 30 | `Hearthwrite-Room-Design.mdc`: no generated art and no raster. | The Blender book stack is approved (tier T3, one prop). | §8.3 | P0-01 |
| 31 | `Hearthwrite-Room-Design.mdc`: "Port geometry, not the Python". | Locked: the cover generator is ported to PHP. | §8.3 | P0-01 |
| 32 | The pipeline ships `bl_lamp.py`. | Only the book stack is approved. The lamp stays SVG and the hourglass is dropped. | Not approved; marked unused | P0-09 |
| 33 | The docs say the chapter reader keeps its own reading theme. | The nav theme switch syncs the reader's theme through a theme-setting function. | Keep the sync (§1); test it | P1B-09 |
| 34 | Architecture §5.6 allows ≤ 2 WOFF2 files (Cormorant italic 400/500, Latin) ≤ 40 KB; Room-Design decision 3 says Cormorant is for italic accents only and display type is Playfair. | Oct 11 lock: Cormorant headings 500/600 plus Italic 400, Latin and Latin-Ext. | D6; §8.3 | P0-01, P0-04 |
| 35 | `run.sh` setup copies TTF names from `HW_FONTS`. | The theme ships hashed WOFF2 names, and Cormorant isn't in the theme yet. | Make the font paths configurable | P0-09 |
| 36 | The pipeline docs assume `/workspace/...` paths, a fixed Chrome path and Blender. | `covers.py:43` needs Python ≥ 3.12 (a PEP 701 f-string). `run.sh` doesn't run on Tre's Windows machine. | Make it portable | P0-09 |
| 37 | The architecture doc's mockup sections and `assets/README.md` reference `.png`. This regressed from the #122 version. | The repo contains only `.jpg`, so the README links are broken. | Fix the references | P0-02 |
| 38 | STORY-PAGE-SPEC and the asset notes cite `assets/story-v3A/src/…` and `assets/home/src/` as the recipe sources. | Those folders don't exist; the sources are in `design/assets/pipeline/` (moved from `docs/design/room/assets/pipeline/` by P0-09). | Fix the paths | P0-02 |
| 39 | Architecture §5.6: ≤ 18 KB gzip and ≤ 450 nodes per scene variant; Room JS ≤ 18 KB per island. | `budgets.json`: scene-home 45 KB gzip and 3,500 elements (measured on Home v2). | D6 | P0-02 |
| **Process and docs** | | | | |
| 40 | ROLLOUT uses branches like `room/r1-…`; `templates/PAGE-IMPLEMENTATION-PROMPT.md:3` uses `feat/room-<page>`. | The brief allows only the transport branch a PR needs. | `room/<slice-id>-<slug>` (§2.3) | P0-02, P0-09 |
| 41 | ROLLOUT A6: "review by Grok Bot". | Brief: a Tier A reviewer for risky slices. | Grok Bot is where the review runs, and the tier is the model (§4.5) | — |
| 42 | README (#122) and the phase tables in PAGE-REDESIGN-PLAN and the architecture doc use Phases 0–5 with their own contents. | ROLLOUT uses different phase contents. | The plan's phases are 0, 1A, 1B and 2–5. The README is rewritten and the old prompts get superseded banners. | P0-02 |
| 43 | README (#122), PAGE-REDESIGN-PLAN:310 and architecture:818 put Guidebook in Phase 3. | ROLLOUT:60 (R31) puts it in Phase 4. | Phase 4 (P4-17) | P0-02 |
| 44 | `Hearthwrite-Engineering-Docs.mdc` §2 lists the active rules. | It has no rows for `Hearthwrite-Room-Design.mdc` or `context-routing.mdc`. | Add the rows | P0-01 |
| 45 | `Hearthwrite-Room-Design.mdc` decision 4: acceptance is 4 packs × 3 times × 6 pages. | Locked: non-scene pages collapse to Day and Dark. | §6.2 tiers | P0-01 |
| 46 | ROLLOUT S1.1 treats the phone bars as a single height. | `--hw-phone-tab-h` is `4rem` in the theme and `3.4rem` in React. | A-15 | P1A-05 |
| 47 | ROLLOUT tiers use 390, 768 and 1440, plus 1920 and 2560. | The brief asks for 360, 390, 768, 1024 and 1440. | 360 is added for overflow only; 1024 is a project for spot checks | P0-13 |
| 48 | ROLLOUT R10 and the specs still list a Rankings page and shortcode. | Rankings is retired, with a 301 to Collections. | Verify only | P0-02, P2-03 |
| 49 | ROLLOUT §5: axe must report 0 serious or critical issues. | Storybook a11y is set to `test: 'todo'`, which doesn't fail. | Enforce it on Room stories | P0-15 |
| 50 | ROLLOUT §5 build hygiene assumes lint and build gates. | There is no frontend CI workflow. | `frontend-ci.yml` | P0-15 |
| 51 | The matrix needs 360–2560 px. | `playwright.config.js` has three projects: desktop, tablet and mobile. | `room-*` projects | P0-13 |
| 52 | The docs don't say where evidence goes. | Playwright wipes `test-results/` on every run (`.gitignore:69–70`). | `infra/reports/room-evidence/` | P0-13 |
| 53 | Brand lock: avoid purple and neon (Precedence, Recraft-Visuals). | `budgets.json` allows the literal `#cdb8ff`, a lavender used as the night-window moon glow (`hw_scene.py:145`, `geo.py:109`; alpha .5 fading to 0). | Tre confirms it under D5, or P1A-14 swaps it for a cool-neutral token | P1A-14 |

### 9.6 [VERIFY] log

**Resolved in this pass:**

| Item | Answer | Where |
|---|---|---|
| Test harness | Playwright in `infra/browser`, with three projects | `infra/browser/playwright.config.js` |
| Footer source | Kadence `kadence_footer_html`, plus `HearthWritePublicBranding.php:213–214` and `HearthWriteLegal.php:363–372` | theme PHP |
| The site's follow control | `hw_toggle_interaction` with `type=follow` | `HearthWriteStoryHeroRender.php:210–241`; `docs/ajax-endpoints.md` |
| Rankings | Retired, with a 301 to Collections | theme PHP |
| Story Manager focus | `HW_STORY_MANAGER_FOCUS` and `CSS/HearthWriteStoryFocus.css` both exist | theme |
| Launch page slugs | `creators`, `migrate-from-royal-road`, `originality`, `how-rankings-work` | theme PHP |
| Email format | Plain text; no HTML content type is set | theme PHP |
| Built-asset path | `wp-content/themes/kadence-child/assets/room/dist/` (planned; `assets/` exists) | tree |
| Deploy target | `main` only, to production `/var/www/hearthwrite` | `.github/workflows/deploy-droplet.yml` |
| Token files | `frontend/src/tokens/`, `frontend/src/theme/packs.css`, `CSS/HearthWriteDesignTokens.css` and `CSS/HearthWriteThemePacks.css` all exist | tree |
| PHP lint and test | `infra-static.yml`, `php-tests.yml`, `vendor/bin/phpunit -c phpunit-unit.xml.dist`, `hw-infra.php test` | `.github/workflows/`, `infra/bin/` |
| Image library on XAMPP | GD is available; Imagick isn't | local PHP |
| Helper names | `hw_story_art_tab_enabled` (StoryArt:76), `hw_story_art_render_tab` (:695), `hw_community_render_topics_panel` (CommunityRender:309), `hw_hero_get_chapters` (StoryHeroShortcode:337). `hw_hero_get_reviews` doesn't exist. | theme PHP |
| Nav height | `--hw-global-nav-h`: 68, 64 or 56 px | theme CSS |
| Phone tokens | `--hw-phone-top-h` is 56 px; `--hw-phone-tab-h` is 4rem in PHP and 3.4rem in React | theme CSS, `frontend/` |
| Studio keys | almanac, analytics, chapters, community, create-story, manage, monetization, stories. Audience is a sub-tab. | theme PHP |
| `THEME_PACKS` | Storybook only | `frontend/` |
| Cover source | The featured image (`get_the_post_thumbnail_url(…, 'large')`) | `HearthWriteHomepage.php:189–196` |
| Nav theme markup | `data-hw-theme-mode` | `HearthWriteGlobalNav.php:913` |
| `.min` fallback | The source file is served when no `.min` exists | `functions.php:1067–1132` |
| Module loading | A guarded `function_exists` check, then `kchw_hw_require_child_php` | `functions.php:284–286` |
| WP-CLI pattern | `WP_CLI::add_command('hearthwrite …')` | `Ratings.php:991`, `InfraWpCli.php:31–43` |
| Home bootstrap | `restSpine`, `ajaxUrl`, `nonce`, `restNonce`, and others, with a `HearthwriteCore` fallback | `frontend/src/islands/home/bootstrap.ts` |
| Report and test output folders | gitignored | `.gitignore:69–70`, `/infra/reports/` |
| Browser smoke CI | Needs the `HW_BASE_URL` secret; skipped without it | `infra-browser-smoke.yml:6, 24–26` |

**Still open.** The slice named resolves each one before it relies on the answer.

| Item | Resolved by |
|---|---|
| The production loader-flag value; WPCode PHP, CSS and JS snippet statuses, including #445 | P0-03 |
| GD or Imagick on production; whether uploads are writable (A-09); WP-CLI on production (A-19) | P0-03 |
| Page cache or CDN on production (R-24) | P0-03 |
| Whether `/docs/`, `/design/` and `/infra/` are web-reachable on production (R-30) | P0-03 |
| Whether the XAMPP site is a git working copy (§5.3 assumes so) | P0-03 |
| Usage of `tools/hw-wpcode-inventory.php`; the OPcache reset procedure (§7.4) | P0-03 |
| The font file naming pattern | P0-04 |
| The svgo version to pin; the `run.sh tokens` output path | P0-09, P0-10 |
| The name of the `--hw-room-wall` variable | P0-10 |
| Whether the generator covers the paper objects | P1A-01 |
| Class names for overlays, toasts and empty states | P1A-09, P1A-11 |
| Other producers of the `via.placeholder.com` fallback | P1A-13 |
| A Safari 16.2–16.4 smoke of `color-mix()` | G-P1A |
| Whether StoryFrontendJS updates every follow button | P1B-03 |
| Boost and Trust CSS file names | P1B-06 |
| The template paths `templates/home-react-shell.php` and `templates/guidebook-shell.php` | P1B-11, P4-17 |
| The reader-status AJAX action name ("Add to shelf") | P1B-13 |
| The Explore and Collections section folders | P2-01, P2-03 |
| The QuestBoardRender name | P3-08 |
| The Almanac CSS file | P4-06 |
| The art-queue key or route | P4-08 |
| The Focus-write route and its owner | P4-14 |

### 9.7 Vault and graph misses

- **Vault.** The Obsidian vault (`D:\HearthWrite Intelligence`) has 4 notes. Searches on the Room topics returned **no relevant notes**: flag, packs and Cinder, deploy and staging, cover palette, precedence. Every decision here therefore comes from the bundle docs, Tre's Oct 11 message and the tree. Tre may want to add notes for the O1 and D1–D9 answers once they're made.
- **Code graph.** `graphify-out/` doesn't exist in this checkout, though the CLI is installed. This pass could write only under `docs/design/room/`, so the graph wasn't built. The first slice in any session runs `graphify update .` (AST only, no API cost).

---

## 10. First week (Mon Oct 12 – Fri Oct 16, 2026)

**Goal for the week:** most of Phase 0 merged on `develop`, with nothing visible to anyone while the flag is off. G-P0 lands around Fri Oct 23, matching the ≈ 2-week Phase 0 estimate.

| Day | Agent work (lane ‖ lane) | Tre | Tre's time |
|---|---|---|---|
| **Sun Oct 11** | — | Read §0 and §9.1–§9.2. Answer **O1, D1, D2, D5, D6**. Accept or veto the defaults for D3, D4 and D7–D9. | 30 min |
| **Mon Oct 12** | **P0-02**: commit the bundle, this plan and the rules, plus the doc fixes (C, local). **P0-01**: draft the precedence amendment (A, local; needs D5). **P0-03**: the live-copy audit (C, local, with Tre). | Merge P0-02. Review the P0-01 wording. Run the P0-03 server checks over SSH and wp-admin. | 75 min |
| **Tue Oct 13** | **P0-05** flag core (B, cloud) ‖ **P0-04** fonts (C, cloud; needs D6) ‖ **P0-11** cover palette (B, cloud; needs D5). | Merge P0-01. Check the font specimen. | 15 min |
| **Wed Oct 14** | **P0-06** boot (after P0-05) ‖ **P0-09** pipeline rehome (after P0-02) ‖ **P0-08** page tokens (after P0-01 and P0-05). Tier A review of P0-11. | Merge P0-05 and P0-04. Load XAMPP `/privacy/?hw_room=1` and check the `<html>` attributes. | 20 min |
| **Thu Oct 15** | **P0-07** Lamp ‖ **P0-10** scene tokens ‖ **P0-13** harness ‖ **P0-15** guards and CI ‖ **P0-12** palette hooks. Tier A reviews of P0-06 and P0-08. | Merge P0-06, P0-08, P0-09 and P0-11. Check the P0-08 swatches. | 40 min |
| **Fri Oct 16** | **P0-14** probes (after P0-13). **P0-16** prep: capture the flag-off baseline at the commit before P0-05 (P0-16 finishes Mon Oct 19). Tier A review of P0-15. | Merge whatever has passed. Do the XAMPP smoke with the flag on and off (`/privacy/`, one story page). Hold the weekly checkpoint in PROGRESS.md. | 45 min |

**Tre's time this week:** about 3.5–4 hours.

**Human touch points:**
- the decisions on Sunday
- the P0-01 wording (Tre owns it)
- the P0-03 server checks, which only Tre can run
- every merge
- the Friday smoke

**Nothing is promoted to `main` in week 1.** The first promote comes after G-P0, when the flag-off baselines are green. It is the dark launch of the flag plumbing (option A).

**Expected state at the end of Friday:**

| State | Slices |
|---|---|
| Merged | P0-01, P0-02, P0-03, P0-04, P0-05, P0-06, P0-08, P0-09, P0-11 |
| In review | P0-07, P0-10, P0-12, P0-13, P0-15 |
| In progress | P0-14 |
| Scheduled | P0-16 |

If the answers to D1, D2, D5 or D6 slip, the slices that depend on them slip day for day. P0-02, P0-03, P0-05 and P0-09 don't depend on them.

---

## 11. Progress tracker (initial snapshot)

**Live status is kept in [PROGRESS.md](PROGRESS.md).** This table is the snapshot as of 2026-10-11 and doesn't change.

**Status meanings:**
- **Ready:** every dependency is merged and nothing blocks it.
- **Needs Tre:** waiting on the decision named.
- **Waiting:** a dependency isn't merged yet.

| ID | Slice | Depends on | Needs | Initial status |
|---|---|---|---|---|
| P0-01 | Precedence and Room-rule amendment | — | D5 | Needs Tre (D5) |
| P0-02 | Bundle docs and doc corrections | — | — | Ready |
| P0-03 | Live-copy and environment audit | — | — | Ready |
| P0-04 | Cormorant Garamond fonts | — | D6 | Needs Tre (D6) |
| P0-05 | Room flag core | — | — | Ready |
| P0-06 | Time, scheme and pack boot | P0-05 | D1 | Waiting |
| P0-07 | Lamp control and nav switch | P0-06 | D2 | Waiting |
| P0-08 | Page palette tokens | P0-01, P0-05 | D1 | Waiting |
| P0-09 | Pipeline rehome and portability | P0-02 | — | Waiting |
| P0-10 | Scene tokens into dist | P0-06, P0-09 | — | Waiting |
| P0-11 | Cover palette algorithm and fixtures | — | D5 | Needs Tre (D5) |
| P0-12 | Cover palette hooks and backfill | P0-11 | — | Waiting |
| P0-13 | Matrix harness core | P0-06 | — | Waiting |
| P0-14 | Probes and fixtures | P0-13 | — | Waiting |
| P0-15 | Guard rails, frontend CI, asset CI | P0-08, P0-09 | — | Waiting |
| P0-16 | Flag-off baselines and drift | P0-03, P0-13, P0-14 | — | Waiting |
| P1A-01 | Set 1: defs, paper objects, icons, partial | P0-05, P0-09, P0-10 | — | Waiting |
| P1A-02 | Page palette provider and utilities | P0-08, P0-15, P0-16 | — | Waiting |
| P1A-03 | Controls kit | P0-08, P0-15, P0-16 | — | Waiting |
| P1A-04 | Global nav: desktop | P1A-02, P1A-03, P0-04, P0-07 | — | Waiting |
| P1A-05 | Global nav: phone bars | P1A-04 | — | Waiting |
| P1A-06 | Footer | P1A-02 | — | Waiting |
| P1A-07 | Cards and cover frame | P1A-03, P0-12 | — | Waiting |
| P1A-08 | Overlay primitive | P1A-03 | — | Waiting |
| P1A-09 | PHP overlays, menus, toasts | P1A-03 | — | Waiting |
| P1A-10 | Forms and validation | P1A-03 | — | Waiting |
| P1A-11 | Empty, loading, error states | P1A-01, P1A-03 | — | Waiting |
| P1A-12 | Cover generator: PHP port | P0-09 | — | Waiting |
| P1A-13 | Cover delivery and spine kit | P0-10, P1A-07, P1A-12 | D4 | Waiting |
| P1A-14 | Scene kit layers | P1A-01 | O3 | Waiting |
| P1A-15 | Scene kit render | P1A-02, P1A-14 | — | Waiting |
| P1A-16 | Book-stack prop and SVG fallback | P1A-14 | — | Waiting |
| P1B-01 | Story legacy-CSS audit | P0-03, P0-16 | — | Waiting |
| P1B-02 | Story: shell, palette, hero | P0-12, P1A-02…P1A-11, P1B-01 | — | Waiting |
| P1B-03 | Story: tabs, Chapters, rail, Share, Follow | P1B-02 | D8 | Waiting |
| P1B-04 | Story: Overview and Stats | P1B-03 | — | Waiting |
| P1B-05 | Story: Reviews, Art, modals | P1B-04 | — | Waiting |
| P1B-06 | Story: Community, Boost, Trust | P1B-05 | — | Waiting |
| P1B-07 | Story: compact bar, phone pinned bar | P1B-06 | O3 | Waiting |
| P1B-08 | Story: Day pass, full matrix, docs | P1B-07 | O3 | Waiting |
| P1B-09 | Reader: title opener and chrome | P0-03, P1A-04, P1A-05, P1A-09 | O2 | Waiting |
| P1B-10 | Reader: discussion, DF, mobile | P1B-09 | — | Waiting |
| P1B-11 | Home: scene hero | P1A-04, P1A-07, P1A-15, P1A-16 | O3 | Waiting |
| P1B-12 | Home: shelves, hover-light, lazy rows | P1A-13, P1B-11 | — | Waiting |
| P1B-13 | Home: preview modal and actions | P1A-08, P1B-12 | D3, D9 | Waiting |
| P1B-14 | Home: phone sheet and phone scene | P1B-13 | — | Waiting |
| P1B-15 | Home: 12-look matrix, perf, wide stage | P1B-14 | — | Waiting |
| P1B-16 | Auth: login, register, lost password | P1A-10, P1A-15 | O2 | Waiting |
| P1B-17 | Onboarding steps | P1B-16 | — | Waiting |
| P1B-18 | 404 and shared empty/error adoption | P1A-11 | — | Waiting |
| P1B-19 | Phone-smoke fix bundle | P1B-08, P1B-10, P1B-15, P1B-17, P1B-18 | — | Waiting |
| P2-01 | Explore: toolbar and filters | P1A-03, P1A-07, P1A-08 | O2 | Waiting |
| P2-02 | Explore: results, PromoCards, phone | P2-01 | — | Waiting |
| P2-03 | Collections: WTR, Best Story, rank list | P1A-07 | O2 | Waiting |
| P2-04 | Collections: shelves, directory, modal | P1A-08, P2-03 | — | Waiting |
| P2-05 | Collection archive | P2-03 | — | Waiting |
| P2-06 | Library: shelf-wall, Continue, shelves | P1A-15, P1B-12, P1B-13 | O2 | Waiting |
| P2-07 | Library: history, lists, empty, phone | P2-06 | — | Waiting |
| P2-08 | Weekly Prompt: desk band, prompt block | P1A-03, P1A-15 | O2 | Waiting |
| P2-09 | Weekly Prompt: write, leaderboard, archive | P1A-10, P2-08 | — | Waiting |
| P3-01 | Communities: discovery | P1A-07, P1A-08 | O2 | Waiting |
| P3-02 | Communities: room view, PHP board | P1B-06, P3-01 | — | Waiting |
| P3-03 | Feed and post focus | P3-01 | — | Waiting |
| P3-04 | Messages | P3-01 | — | Waiting |
| P3-05 | Notifications | P3-01 | — | Waiting |
| P3-06 | Profile: header, stats, stories | P1A-02, P1A-07 | O2 | Waiting |
| P3-07 | Profile: Customize Hearth, Progress, cosmetics | P1A-11, P3-06 | — | Waiting |
| P3-08 | Jobs Board | P2-02 | — | Waiting |
| P3-09 | Shop / cosmetics | P1A-07 | O2 | Waiting |
| P3-10 | Wallet and Embers | P1A-03, P1A-09 | — | Waiting |
| P3-11 | Premium | P1A-03 | — | Waiting |
| P4-01 | Studio: shell frame | P1A-03, P1A-04, P1A-11 | O2 | Waiting |
| P4-02 | Studio: Overview | P4-01 | — | Waiting |
| P4-03 | Studio: phone and matrix | P4-02 | — | Waiting |
| P4-04 | Studio: Stories | P4-01 | — | Waiting |
| P4-05 | Studio: Analytics and Audience | P1B-04, P4-01 | — | Waiting |
| P4-06 | Studio: Almanac | P4-05 | — | Waiting |
| P4-07 | Studio: Chapters | P4-01 | — | Waiting |
| P4-08 | Studio: Community and Art queue | P1B-05, P4-01 | — | Waiting |
| P4-09 | Studio: Monetization | P4-01 | — | Waiting |
| P4-10 | Studio: Create Story and import | P1A-10, P4-01 | — | Waiting |
| P4-11 | Story Manager: shell and panels | P4-01 | O2 | Waiting |
| P4-12 | Story Manager: views, editor chrome | P4-11 | — | Waiting |
| P4-13 | Story Manager: phone sheets, matrix | P4-12 | — | Waiting |
| P4-14 | Focus write: desktop chrome | P4-13 | O2 | Waiting |
| P4-15 | Focus write: phone and matrix | P4-14 | — | Waiting |
| P4-16 | Settings and Appearance | P0-07, P1A-03, P1A-10 | O2 | Waiting |
| P4-17 | Guidebook and Help | P1A-02, P1A-03 | — | Waiting |
| P4-18 | Suggestions | P1A-03 | — | Waiting |
| P4-19 | Launch / marketing pages | P4-17 | — | Waiting |
| P4-20 | Legal | P4-17 | — | Waiting |
| P4-21 | Verify only: emails and admin | P4-16 | — | Waiting |
| P5-01 | Default on | Gate P4 | — | Waiting |
| P5-02 | Delete legacy: kit, nav, phone bars, footer | P5-01 + soak | — | Waiting |
| P5-03 | Delete legacy: story page | P5-01 + soak | — | Waiting |
| P5-04 | Delete legacy: reader | P5-01 + soak | — | Waiting |
| P5-05 | Delete legacy: home, auth, 404 | P5-01 + soak | — | Waiting |
| P5-06 | Delete legacy: explore, collections, archive, library | P5-01 + soak | — | Waiting |
| P5-07 | Delete legacy: weekly prompt, jobs | P5-01 + soak | — | Waiting |
| P5-08 | Delete legacy: communities, feed, messages, notifications | P5-01 + soak | — | Waiting |
| P5-09 | Delete legacy: profile, shop, wallet, premium | P5-01 + soak | — | Waiting |
| P5-10 | Delete legacy: studio, story manager, focus | P5-01 + soak | — | Waiting |
| P5-11 | Delete legacy: settings, guidebook, suggestions, launch, legal | P5-01 + soak | — | Waiting |
| P5-12 | Docs and rules merge | P5-02…P5-11 | — | Waiting |
| P5-13 | Retire unused tokens and assets | P5-12 | — | Waiting |

**Totals:** 105 slices. 3 are Ready (P0-02, P0-03, P0-05), 3 need a decision from Tre (P0-01, P0-04, P0-11), and 99 are Waiting.

---

## Appendix A. Example tier mapping (perishable)

This is how the tiers mapped to the models available in this Cursor environment on 2026-10-11. Re-check it at every phase start. The plan itself routes by tier only (§4).

| Tier | Example models | Notes |
|---|---|---|
| A | Claude Opus 5.5 (max), GPT-5.6 Sol | P0-01, P5-12, reviews marked A, escalations, phase re-plans |
| B | Claude Sonnet 5.5 (high), Composer 2.5, GPT-5.6 Sol (medium) | Implementation by cloud agents and B reviews |
| C | Gemini 3.8 Flash, Grok 4.7 (fast), Composer 2.5 (fast) | Pattern pages to start, docs, running the verifier, evidence tables |
| Grok Bot | runs outside Cursor | A *place*: design toolchain, Blender, mockup drafts, screenshot comparison. Its review tier still follows §0.2. |
