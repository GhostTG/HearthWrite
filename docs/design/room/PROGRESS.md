# The Room — Progress

This is the live tracker for [IMPLEMENTATION-PLAN.md](IMPLEMENTATION-PLAN.md). The plan holds the order of work and the slice definitions; this file holds where each slice stands.

**Last updated:** 2026-10-13 · P1A-15 scene kit render. O1, D1, D2, D5 and D6 accepted. O3 Home v2 accepted 2026-10-12; story Day drafts and the compact bar stay open. O2, D3 and D4 stay open.
**Phase:** Phase 0 in progress (P0-02). The bundle, plan and Room rules landed in #123.

---

## How to update this file

| Who | Edits | When |
|---|---|---|
| Implementer | its own row in the slice tracker: status "In PR #n", with the PR link | in the slice's own PR |
| Verifier | nothing here; posts the evidence table as a PR comment | — |
| Orchestrator | post-merge states (Merged, Smoked, Live), the run log, the environment table, phase gates | in the next slice PR it opens. No status-only PRs are needed. |
| Tre | sign-offs, decision answers, the smoke and Lighthouse log, flag-ramp entries | directly, or by telling the orchestrator |

**Rules for edits:**
- Keep one line per slice and change only the cells you own.
- If two PRs change neighbouring rows, git may report a conflict. Keep both rows' new values.
- Evidence files stay in `infra/reports/room-evidence/<slice-id>/`, which is local and gitignored. This file carries only a one-line summary and the PR link.

**Status legend:**

| Status | Meaning |
|---|---|
| Waiting | a dependency isn't merged yet |
| Needs Tre (D#/O#) | blocked on that decision or open item |
| Ready | every dependency is merged and nothing blocks it; the orchestrator may start it |
| In PR #n | the implementer is working, or the draft PR is open |
| Verifying | the verifier is running the matrix on XAMPP |
| Changes requested | the verifier or reviewer found issues. Note the fix round: r1 or r2. |
| Merged | squash-merged into `develop` by Tre |
| Smoked | Tre has checked it on a real phone on live (after a promote, with `?hw_room=1`) |
| Live | visible to users (beta or everyone) through the flag ramp |
| Done (verify-only) | a verify-only slice whose check passed with no code change |

---

## Phase status

| Phase | Slices | Gate | Status | Tre sign-off |
|---|---|---|---|---|
| Planning | — | plan reviewed | Draft ready for Tre | — |
| 0 Foundations | 16 | G-P0 | P0-02 in progress | — |
| 1A Shared kit and asset sets | 16 | G-P1A | Not started | — |
| 1B Flagship pages | 19 | G-P1B | Not started | — |
| 2 Discovery and library | 9 | G-P2 | Not started | — |
| 3 Social and economy | 11 | G-P3 | Not started | — |
| 4 Writer tools and utility pages | 21 | G-P4 | Not started | — |
| 5 Default-on and cleanup | 13 | G-P5 | Not started | — |

### Phase gate checklist

Full conditions are in plan §3 (each phase header) and §7.2.

- [x] **G-P0:** met on `d97ec6cc` (2026-10-12), with local LCP/CLS deferred to a production-like run (follow-up).
  - P0-01 approved and merged
  - flag-off zero diff on the harness routes (P0-16): 28/28 vs `724d4bd1`
  - `@room-blank` / `@room-boot` green for contrast, focus, axe, and blur
  - drift PASS on XAMPP; server drift is a warning only (stale `docs/ajax-endpoints.md`)
  - CI workflows green
  - the Environment table below complete

**G-P0 call (Tre, 2026-10-12).** Met on `d97ec6cc`. Flag-off baselines vs `724d4bd1` were 28/28. Flag-on was 42 pass and 26 fail; every failure was LCP between 2540 ms and 12900 ms, and 3 story looks also had CLS 0.06. Contrast, focus, axe, and blur all passed. LCP (≤ 2500 ms) and CLS (≤ 0.05) are advisory on localhost after this change, and enforced on any other host. Follow-up: run the same matrix on a production-like URL with `ROOM_PERF_MODE=enforced` (the default off localhost) and hold those two budgets. The speed work is `docs/perf/SITE-SPEED-PLAN.md`.

Still tracked, and not reopening this gate: server `drift --ci` warns because live `docs/ajax-endpoints.md` predates #129 (other checks pass, schema 7/7); the OPcache reset procedure; launch-page HEAD checks; XAMPP `wp-config.php` flags; flag-off coverage is the harness routes, not every path in `room-routes.js`. HTTP reachability (R-30) is PASS (403).

- [ ] **G-P1A:**
  - Sets 1–3 meet their exit checklists
  - T1 of the kit on `/privacy/`, one story page and `/settings/`
  - the older-Safari `color-mix()` smoke
- [ ] **G-P1B:**
  - R1–R5 at their tiers
  - Lighthouse on live for story, home and reader
  - Tre's phone smokes
  - P1B-19 merged
- [ ] **G-P2:** every Phase 2 page Smoked, with Lighthouse for each hub.
- [ ] **G-P3:** every Phase 3 page Smoked, and the cosmetics regression green.
- [ ] **G-P4:** every R page Smoked.
- [ ] **G-P5:**
  - the soak complete (A-18)
  - deletion slices merged
  - P5-12 and P5-13 merged

---

## Environment (P0-03 fills this in)

| Item | XAMPP (`develop`) | Production (`main`) |
|---|---|---|
| Site path / URL | Portable XAMPP on Tre's stick: `D:\HearthWrite-Portable\xampp\htdocs\WordPressWebsite` · `http://localhost/WordPressWebsite` (2026-10-12) | `/var/www/hearthwrite` · `https://hearthwrite.com` |
| Git working copy? Which branch? | yes; Tre's local branches (WIP on `local/*`); P0-16 checked out 724d4bd1 and 79e27e61 detached, then restored (2026-10-12) | deployed by Deploy Droplet from `main` |
| PHP version | 8.2.12 (portable XAMPP) | 8.3.6 CLI, OPcache on (2026-10-12) |
| GD / Imagick | GD yes · Imagick no (2026-10-11) | `gd` and `intl` present; imagick absent (2026-10-12) |
| `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` | | `true` (2026-10-12) |
| `SCRIPT_DEBUG` / `WP_DEBUG` | | `WP_DEBUG=false`; `SCRIPT_DEBUG` not set (2026-10-12) |
| `HW_ROOM_UI` / `HW_ROOM_SURFACES` / `HW_ROOM_QA_ANY_VISITOR` | not defined | Confirmed absent: no `HW_ROOM` constant (2026-10-12). `HW_ROOM_QA_ANY_VISITOR` must stay undefined. |
| WPCode #432–#445, #568, #574–#589 (PHP, CSS, JS) active? | | Only snippets 105 and 106, both draft; no overlaps. #432–#445, #568 and #574–#589 are not in the inventory. #445 is not active (2026-10-12). |
| Snippet #434 still the hero snippet? | | Not present. The inventory is only #105 and #106 (2026-10-12). |
| Page cache / CDN | | Cloudflare in front of hearthwrite.com, confirmed (2026-10-12). R-24: a cached HTML response can freeze server-rendered time, scheme and `?hw_room=1`. |
| WP-CLI available | | 2.12.0 at `/usr/local/bin/wp` (2026-10-12) (A-19) |
| Uploads writable (for `hw-room-covers/`) | | `uploads_ok` (2026-10-12) (A-09) |
| `/docs/`, `/design/`, `/infra/` reachable over HTTP | n/a | PASS (2026-10-12, from outside). `https://hearthwrite.com/docs/`, `/design/`, `/infra/`, `/docs/ajax-endpoints.md` and `/infra/bin/hw-infra.php` all return 403 (blocked). |
| OPcache reset procedure | | OPcache is on for the 8.3.6 CLI build (2026-10-12). Reset procedure [VERIFY]. |
| Node / npm | Node v24.19.0 | n/a |
| Python (pipeline needs ≥ 3.12) | `py -3.11` only; the `python` command is the Store stub (2026-10-11) | n/a |
| Playwright browsers installed (`infra/browser`) | No Chrome; harness runs with `PLAYWRIGHT_CHANNEL=msedge` (system Edge); admin state from `infra/bin/hw-playwright-auth.php` (2026-10-12) | n/a |
| Fixture seed run (`infra/bin/hw-room-fixtures.php`) | not yet (P0-14) | never |
| MariaDB | | 10.11.14 (2026-10-12) |
| OS | | Ubuntu kernel 6.8 (2026-10-12) |
| `hw-infra.php drift --ci` | PASS (PR #139, 2026-10-12) | WARNING overall: `docs/ajax-endpoints.md` is stale on live (live predates #129). All other drift checks pass. Schema applied 7/7 (2026-10-12). |

**Differences, XAMPP vs live (2026-10-12).** PHP is 8.2.12 on XAMPP and 8.3.6 CLI on live. Imagick is absent in both places. Live also has `gd` and `intl`. XAMPP drift is PASS. Live drift is a warning only because `docs/ajax-endpoints.md` on the server is older than #129.

**Still open for P0-03.** The OPcache reset procedure. Launch page `/originality/` and Guidebook topics for import/discovery (retired migrate/rankings 301s) were not checked in that pass. XAMPP `wp-config.php` flags (`KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP`, `SCRIPT_DEBUG`, `WP_DEBUG`) were not in the P0-16 report. HTTP reachability (R-30) is PASS: the five paths above return 403. No active snippet overlaps a Room file, so nothing is filed against P1B-02 or P1B-09.

### Legacy probe findings (not a Phase 0 gate)

Recorded from the flag-on harness on XAMPP (PR #139, 2026-10-12). `@room-blank` and `@room-boot` failed 42 of 59 tests on pre-Room chrome while `?hw_room=1` was set. 17 passed (flag-off checks and the `@room-probes` fixtures). Tre approved scoping the gating probes to Room surfaces. These issues stay tracked so the slice that owns each surface fixes them when it marks a Room root. Thresholds on a marked surface do not change.

| Issue | Where it showed up | Fix when |
|---|---|---|
| Text contrast about 2.07:1 | Terms of Service, support email, View Job Board, and Write links (footer and nav) | The slice that skins that chrome (nav P1A-04 / P1A-05, footer P1A-06, jobs P3-08) |
| Focus ring missing or too faint | Legacy focusables. Nav links use `:focus-visible` with a low-alpha outline, and several controls set `outline: none`. | The same slices, once their markup is a Room surface |
| `prefers-reduced-transparency` still blurs | Legacy frosted chrome (`backdrop-filter: blur` on the nav flyout and other shells) | The slice that owns that chrome |
| One critical axe failure per page | `aria-allowed-attr` and `button-name` (an unnamed button) | The slice that owns that control |
| Room nav forced transparent | `HearthWriteAuth.css`, `HearthWriteAuthorDashboard.css`, `HearthWriteCollections.css`, `HearthWriteQuestBoard.css`, and `HearthWriteSettings.css` set `background: transparent !important` on `.hw-global-nav`. P1A-04 leaves them. The bar stays at z-index 12000. The focus probe owns the header. | The page slice that owns that stylesheet |

**Gating contract.** Probes throw for contrast, focus, axe, reduced motion and reduced transparency only inside `[data-hw-room-root]`, `.hw-room-root`, `[data-hw-room-owned]` or `.hw-room-owned`. `html[data-hw-room="1"]` and `body.hw-room` are the page stamp, not a surface. `[data-hw-room-time]` on the legacy lamp stays out of scope until the nav slice marks it. A marked surface with no measurable text fails. Page budgets (LCP, CLS, DOM nodes, filtered-element count) stay page-wide. Fixture self-tests have no `data-hw-room` and still scan the whole document.

A later Room slice must mark the UI it paints. Unmarked UI is not gated.

---

## Decisions log

### Locked (do not reopen)

| Date | Decision |
|---|---|
| 2026-10-10 | Default look follows the time of day: Day is ivory, Dusk and Night are dark. Paper objects are allowed as scene objects. Per-story Mood comes later. See `Hearthwrite-Room-Design.mdc`; parts are superseded below. |
| 2026-10-11 | CSS/SVG/geometric art only; no AI art. |
| 2026-10-11 | The Blender hourglass is **dropped** in favour of a pure SVG hourglass. The Blender book stack is **approved**, with an SVG fallback: one raster prop, ≤ 40 KB per page. |
| 2026-10-11 | The cover generator is ported to PHP. |
| 2026-10-11 | The `color-mix()` floor is Safari 16.2+ and Firefox 113+, with no precomputed fallback. |
| 2026-10-11 | Home shelf rows 2–3 render lazily, using the cheaper cover tier. |
| 2026-10-11 | Four packs from day one. The Lamp control is Auto / Day / Dusk / Night. Non-scene pages collapse to Day and Dark. |
| 2026-10-11 | Shelf detail: hover-light plus a click preview modal, as a bottom sheet on phones. Follow, not Like (Share stays). No first-lines strip. |
| 2026-10-12 | **O1.** Dark launch (option A): the flag stays off, slices merge to `develop` and are verified on XAMPP, then promote with `HW_ROOM_UI` undefined. LAN smoke (option C) for earlier catches. Only Tre flips the flag. |
| 2026-10-12 | **D1.** Cinder is its own pack only under the Room. The legacy sanitizer still folds `cinder` into Ember dark, so flag-off is unchanged. Under the Room, Ember is light by Day and dark at Dusk and Night. Cinder, Midnight and Parchment are always dark; their light twins appear only with the flag off. |
| 2026-10-12 | **D2.** Lamp transport is an optional `room_time` field (`auto`, `day`, `dusk`, `night`) on the existing `hw_ui_theme_save` action, plus a `room_time` key on its response. Store it in `hw_room_time` user meta; guests use a cookie. The nonce is unchanged. |
| 2026-10-12 | **D5.** Cap the chroma of hues 280–330° (OKLCH C ≤ 0.04), including cover tints, so they read as grey-mauve. Swap the moon glow (`#cdb8ff`) for a cool-neutral token. |
| 2026-10-12 | **D6.** `budgets.json` is authoritative for scenes. Three Cormorant Garamond faces (500, 600, Italic 400) load only when the Room flag is on: Latin preloaded, Latin-Ext via `unicode-range`. |
| 2026-12-04 | **D10.** Batch 5 reads existing meta keys; contracts guard waived. Tre 2026-12-04. |

### Awaiting Tre

Plan §9.2 has the details and alternatives for each.

| # | Decision | Planner recommendation | Blocks | Answer | Date |
|---|---|---|---|---|---|
| D3 | Preview state fields | Additive `following`, `status`, `chapter_count` and `progress` on the spine-detail response | P1B-13 | | |
| D4 | Procedural cover delivery | `hw_room_cover_url()` replaces `via.placeholder.com` on Room surfaces | P1A-13 | | |
| D7 | Effects control | None user-facing; `data-hw-fx` set automatically (the default applies unless Tre objects) | P0-07, P4-16 | | |
| D8 | Share handler JS | A ~30-line delegated handler in StoryFrontendJS (the default applies unless Tre objects) | P1B-03 | | |
| D9 | Preview scope | Every Home shelf or rail that opens a story; HiddenGems keeps its panel (the default applies unless Tre objects) | P1B-13 | | |

---

## Open items (carried in from Tre)

| # | Item | Planner proposal (plan §9.1) | Blocks | Status |
|---|---|---|---|---|
| O1 | Live Deploy Droplet target, and who flips the flag | Option A (dark launch, flag off) plus option C (LAN smoke); only Tre flips the flag | "Smoked" states; ramp L1–L3 | Accepted 2026-10-12 |
| O2 | Order of the missing mockups | Reader → Login → Explore → Collections → Library → Weekly Prompt → Profile → Communities → Shop → Studio shell → Story Manager / Focus → Settings › Appearance | every slice marked [O2] | Open |
| O3 | Tre's final visual sign-off on Home v2, plus the story Day drafts and the compact-bar mockup | Home v2 before P1A-14; the story items before P1B-07 | P1A-14, P1B-07, P1B-08, P1B-11 | Home v2 accepted 2026-10-12. Story Day drafts and the compact bar stay open |

---

## Slice tracker

The columns:
- **Runner** is implementation tier and place / review tier (plan §0.2).
- **Evidence** is a one-line summary from the verifier's comment.
- **Smoked** is the date of Tre's real-phone check on live.

| ID | Slice | Depends on | Needs | Runner | Status | PR | Evidence | Smoked |
|---|---|---|---|---|---|---|---|---|
| P0-01 | Precedence and Room-rule amendment | — | — | A local / Tre | In PR #124 | https://github.com/GhostTG/HearthWrite/pull/124 | Tre wording applied; rg empty | |
| P0-02 | Bundle docs and doc corrections | — | — | C local / B | In PR #125 | https://github.com/GhostTG/HearthWrite/pull/125 | Docs-only; README links 52/52; no code | |
| P0-03 | Live-copy and environment audit | — | — | C local + Tre / Tre | In PR #140 | https://github.com/GhostTG/HearthWrite/pull/140 | Live 2026-10-12: PHP 8.3.6 vs XAMPP 8.2.12; gd+intl, no imagick; loader true; WP_DEBUG false; no HW_ROOM constant; Cloudflare; WP-CLI 2.12.0; uploads_ok; WPCode 105+106 draft only, no overlap. Drift warning: stale ajax-endpoints.md (predates #129); other checks pass; schema 7/7. HTTP reachability PASS (403 on /docs/, /design/, /infra/, /docs/ajax-endpoints.md, /infra/bin/hw-infra.php). OPcache reset, launch pages, and XAMPP wp-config flags still open | |
| P0-04 | Cormorant Garamond fonts | — | — | C cloud / B | In PR #128 | https://github.com/GhostTG/HearthWrite/pull/128 | Latin 71.3 KB; flag-off requests no Cormorant (implementer) | |
| P0-05 | Room flag core | — | — | B cloud / B | In PR #126 | https://github.com/GhostTG/HearthWrite/pull/126 | | |
| P0-06 | Time, scheme and pack boot | P0-05 | — | B cloud / A | In PR #133 | https://github.com/GhostTG/HearthWrite/pull/133 | Unit 35/35; node vm guest 10:00 corrects to day; flag-off source unchanged | |
| P0-07 | Lamp control and nav switch | P0-06 | — | B cloud / B | In PR #137 | https://github.com/GhostTG/HearthWrite/pull/137 | Unit 64/64; RoomLamp 6/6; flag-off payload locked; T3 needs verifier | |
| P0-08 | Page palette tokens `--hw-pg-*` | P0-01, P0-05 | — | B cloud / A | In PR #132 | https://github.com/GhostTG/HearthWrite/pull/132 | Contrast PASS on five D1 looks; mirrors identical | |
| P0-09 | Pipeline rehome and portability | P0-02 | — | B cloud / B | In PR #131 | https://github.com/GhostTG/HearthWrite/pull/131 | tokens + qa-budget PASS on 3.11 and 3.12; dist diff empty (implementer) | |
| P0-10 | Scene tokens into dist | P0-06, P0-09 | — | B cloud / B | In PR #134 | https://github.com/GhostTG/HearthWrite/pull/134 | 12 blocks, gzip 3646 B; night ember `--hw-room-wall-a` `#192033` on html | |
| P0-11 | Cover palette algorithm and fixtures | — | — | B cloud / A | In PR #127 | https://github.com/GhostTG/HearthWrite/pull/127 | | |
| P0-12 | Cover palette hooks and backfill | P0-11 | — | B cloud / B | In PR #130 | https://github.com/GhostTG/HearthWrite/pull/130 | Schedule guard + dry-run unit tests; sampler skips only data-hw-palette=meta; backfill not executed | |
| P0-13 | Matrix harness core | P0-06 | — | B cloud / B | In PR #135 | https://github.com/GhostTG/HearthWrite/pull/135 | Stub: @room-blank 18/18, @room-boot 36/36; XAMPP verifier still required | |
| P0-14 | Probes and fixtures | P0-13 | — | B cloud / B | In PR #138 | https://github.com/GhostTG/HearthWrite/pull/138 | Self-check ok. Gating probes scoped to Room surfaces (Tre 2026-10-12); legacy chrome tracked below and is not a gate. XAMPP /privacy/ re-run and a live seed still required | |
| P0-15 | Guard rails, frontend CI, asset CI | P0-08, P0-09 | — | B cloud / A | In PR #136 | https://github.com/GhostTG/HearthWrite/pull/136 | Guards self-test PASS; lint ratchet (60 pre-existing, not a failing gate) | |
| P0-16 | Flag-off baselines and drift | P0-03, P0-13, P0-14 | — | C local + Tre / Tre | In PR #141 | https://github.com/GhostTG/HearthWrite/pull/141 | On d97ec6cc: flag-off 28/28 vs 724d4bd1. Flag-on 42 pass / 26 fail, all LCP 2540–12900 ms (3 story CLS 0.06); contrast, focus, axe, blur pass. LCP/CLS advisory on localhost, enforced otherwise. G-P0 met with a production-like perf follow-up. #139 squash-merged as 1dd132f2 | |
| P1A-01 | Set 1: defs, paper objects, icons, partial | P0-05, P0-09, P0-10 | — | B cloud / B | In PR #142 | https://github.com/GhostTG/HearthWrite/pull/142 | Budget PASS; unit 82/82; story 2/2; one defs sprite, flag-off empty (implementer). T3 @room-blank not run | |
| P1A-02 | Page palette provider and utilities | P0-08, P0-15, P0-16 | — | B cloud / B | In PR #145 | https://github.com/GhostTG/HearthWrite/pull/145 | Unit palette sanitizer; Storybook a11y on the page-palette stories. Ember Day paint uses the page token; cover-compute fallback literal stays in HearthWriteCoverPalette.php (out of slice). | |
| P1A-03 | Controls kit | P0-08, P0-15, P0-16 | — | B cloud / B | In PR #143 | https://github.com/GhostTG/HearthWrite/pull/143 | Guards PASS; RoomFlag 32/32; Storybook 6/6; flag-off sheet not enqueued. T2 /settings/ needs verifier | |
| P1A-04 | Global nav: desktop | P1A-02, P1A-03, P0-04, P0-07 | — | B cloud / A | In PR #152 | https://github.com/GhostTG/HearthWrite/pull/152 | Rebased on 7cafcfd5. Guards PASS; unit 104/104 (1395); Storybook nav 3/3; build PASS. z-index stays 12000. Probe owns the header. T1 @room-nav needs verifier | |
| P1A-05 | Global nav: phone bars | P1A-04 | — | B cloud / B | In PR #154 | https://github.com/GhostTG/HearthWrite/pull/154 | Rebased on 504054b1. Guards PASS; unit 104/104 (1395); Storybook phone 3/3; ratchet PASS; build PASS. Dock hump kept. z-index 12000/12010. Tab height 4rem + safe area. T1 @room-nav needs verifier | |
| P1A-06 | Footer | P1A-02 | — | B cloud / B | In PR #149 | https://github.com/GhostTG/HearthWrite/pull/149 | Guards PASS; unit 101/101; ratchet PASS; flag-off legal row locked. T2 /privacy/ and / needs verifier | |
| P1A-07 | Cards and cover frame | P1A-03, P0-12 | — | B cloud / A | In PR #151 | https://github.com/GhostTG/HearthWrite/pull/151 | Rebased on 1d9379e7. Guards PASS; unit 104/104 (RoomCards 3/3); build PASS; Storybook 3/3; flag-off selectors do not match. T2 / and /explore/ needs verifier | |
| P1A-08 | Overlay primitive | P1A-03 | — | B cloud / A | In PR #150 | https://github.com/GhostTG/HearthWrite/pull/150 | Guards PASS; unit 83/83; Storybook 6/6; flag-off renders nothing; no production dialog.css. Page route needs verifier (P1B-13) | |
| P1A-09 | PHP overlays, menus, toasts | P1A-03 | — | B cloud / B | In PR #148 | https://github.com/GhostTG/HearthWrite/pull/148 | Guards PASS; unit 97/97 (1289); Storybook 6/6; ratchet 60; build PASS. T2 story + /settings/ needs verifier | |
| P1A-10 | Forms and validation | P1A-03 | — | B cloud / B | In PR #147 | https://github.com/GhostTG/HearthWrite/pull/147 | Guards PASS; unit 98/98; Storybook 6/6; flag-off marks absent. T2 /login/ and /settings/ needs verifier | |
| P1A-11 | Empty, loading, error states | P1A-01, P1A-03 | — | B cloud / B | In PR #146 | https://github.com/GhostTG/HearthWrite/pull/146 | Guards PASS; unit 84/84; Storybook 9/9; qa-budget PASS. T3 /library/ needs verifier | |
| P1A-12 | Cover generator: PHP port | P0-09 | — | B cloud / A | In PR #144 | https://github.com/GhostTG/HearthWrite/pull/144 | PHPUnit 12/12 golden match; qa_assets budget PASS; guards PASS | |
| P1A-13 | Cover delivery and spine kit | P0-10, P1A-07, P1A-12 | D4 | B cloud / B | In PR #153 | https://github.com/GhostTG/HearthWrite/pull/153 | Guards PASS; unit 108/108; ratchet 60; build PASS; Storybook 4/4. T2 / no-cover needs verifier | |
| P1A-14 | Scene kit layers | P1A-01 | O3 | B Grok Bot or cloud / A | In PR #155 | https://github.com/GhostTG/HearthWrite/pull/155 | Layers + phone scene; qa-budget PASS; reserved rects clear of window, hourglass, lamp shade, firebox. O3 sign-off still open | |
| P1A-15 | Scene kit render | P1A-02, P1A-14 | — | B cloud / A | In PR | | Guards PASS; unit 113/113 (RoomScene 5/5); Storybook 4/4 (12 looks, reserved geometry, flame, flag-off); build PASS; ESLint ratchet 60, new files clean. Home chunk omits the scene. Matrix 390/1440: 20 passed, 36 skipped, 22 failed on the guest QA gate (no admin storage); flag-off boot passed | |
| P1A-16 | Book-stack prop and SVG fallback | P1A-14 | — | C Grok Bot + B cloud / B | In PR #157 | https://github.com/GhostTG/HearthWrite/pull/157 | Guards PASS; unit 115/115 (1498); Storybook RoomScene 4/4; build PASS; ESLint ratchet 60, new files clean. qa budget PASS; qa raster PASS (0 props). SVG only: Blender is not installed, so no webp/avif. Home chunk omits the prop. Matrix 390/1440: 20 passed, 36 skipped, 22 failed on the guest QA gate (no admin storage); flag-off boot passed. Tre's raster sign-off stays open. | |
| P1B-01 | Story legacy-CSS audit | P0-03, P0-16 | — | B cloud / B | In PR #158 | https://github.com/GhostTG/HearthWrite/pull/158 | Docs-only. 269 story-file conflict rules (906 !important); community tab 112 (381); Trust portal 9. #445 inactive. | |
| P1B-02 | Story: shell, palette, hero | P0-12, P1A-02…P1A-11, P1B-01 | — | B cloud / A | Waiting | | | |
| P1B-03 | Story: tabs, Chapters, rail, Share, Follow | P1B-02 | D8 | B cloud / B | Waiting | | | |
| P1B-04 | Story: Overview and Stats | P1B-03 | — | B cloud / B | Waiting | | | |
| P1B-05 | Story: Reviews, Art, modals | P1B-04 | — | B cloud / B | Waiting | | | |
| P1B-06 | Story: Community, Boost, Trust | P1B-05 | — | B cloud / B | Waiting | | | |
| P1B-07 | Story: compact bar, phone pinned bar | P1B-06 | O3 | B cloud / A | Waiting | | | |
| P1B-08 | Story: Day pass, full matrix, docs | P1B-07 | O3 | B cloud / B | Waiting | | | |
| P1B-09 | Reader: title opener and chrome | P0-03, P1A-04, P1A-05, P1A-09 | O2 | B cloud / B | Waiting | | | |
| P1B-10 | Reader: discussion, DF, mobile | P1B-09 | — | B cloud / B | Waiting | | | |
| P1B-11 | Home: scene hero | P1A-04, P1A-07, P1A-15, P1A-16 | O3 | B cloud / A | In PR #159 | https://github.com/GhostTG/HearthWrite/pull/159 | Guards PASS; unit 115/115 (1498); Storybook HomeRoom 3/3 (reserved geometry, empty desk, flag-off) and RoomScene 4/4; build PASS; ESLint ratchet 60, new files clean. Scene is an async chunk; the home chunk does not import it. Island in Storybook: 4027 nodes, 92 filtered. Matrix 231 passed, 392 skipped, 42 failed on the guest QA gate (no admin storage). XAMPP is a separate develop checkout at 84e8a8e9 with data-hw-room=1, so this branch was not what that matrix loaded. | |
| P1B-11b | Home cleanup: dark palette, hero height, layering, desk book | P1B-11 | — | B cloud / A | In PR #160 | https://github.com/GhostTG/HearthWrite/pull/160 | Guards PASS. Cover palette and scene unit tests 24/24 (546). Storybook HomeRoom 3/3 (hero under half the viewport, Continue button unclipped, flag-off unchanged). Frontend build PASS. ESLint on the touched Home files clean; the repo ratchet is still 60 pre-existing errors. XAMPP serves a different checkout, so the four fold sizes were not measured on this branch. | |
| P1B-11d | Home scene full-width banner | P1B-11c | — | B cloud / A | In PR #162 | https://github.com/GhostTG/HearthWrite/pull/162 | Banner stretches wall and floor; props stay proportional. Popular row sweep 1200–1920 stable for room on and off. Build PASS. Guest `?hw_room=0` still paints the room while the local mu-plugin forces the flag on. | |
| P1B-11e | Home hero matches the approved cinematic mockup | P1B-11d | — | B cloud / A | In PR #163 | https://github.com/GhostTG/HearthWrite/pull/163 | Build PASS. Desktop 1366/1440/1920 unchanged. Phone 390: book seated on the desk beside the lamp and open book; desk in the stage; Weekly Prompt title uses the heading token. |
| P1B-11f | Home hero full-bleed | P1B-11e | — | B cloud / A | In PR #164 | https://github.com/GhostTG/HearthWrite/pull/164 | Wall, floor, wainscot and light continue past the 1440 frame. Flag-on only. Build PASS. Guards PASS. Guest screenshots at 1366, 1440, 1920 and 390, Day and Night. | |
| P1B-12 | Home: shelves, hover-light, lazy rows | P1A-13, P1B-11 | — | B cloud / B | Waiting | | | |
| P1B-13 | Home: preview modal and actions | P1A-08, P1B-12 | D3, D9 | B cloud / A | Waiting | | | |
| P1B-14 | Home: phone sheet and phone scene | P1B-13 | — | B cloud / B | Waiting | | | |
| P1B-15 | Home: 12-look matrix, perf, wide stage | P1B-14 | — | B cloud / B | Waiting | | | |
| P1B-16 | Auth: login, register, lost password | P1A-10, P1A-15 | O2 | B cloud / B | Waiting | | | |
| P1B-17 | Onboarding steps | P1B-16 | — | B cloud / B | Waiting | | | |
| P1B-18 | 404 and shared empty/error adoption | P1A-11 | — | B cloud / B | Waiting | | | |
| P1B-19 | Phone-smoke fix bundle | P1B-08, P1B-10, P1B-15, P1B-17, P1B-18 | — | B cloud / B | Waiting | | | |
| P2-01 | Explore: toolbar and filters | P1A-03, P1A-07, P1A-08 | O2 | B cloud / B | Waiting | | | |
| P2-02 | Explore: results, PromoCards, phone | P2-01 | — | B cloud / B | Waiting | | | |
| P2-03 | Collections: WTR, Best Story, rank list | P1A-07 | O2 | B cloud / B | Waiting | | | |
| P2-04 | Collections: shelves, directory, modal | P1A-08, P2-03 | — | B cloud / B | Waiting | | | |
| P2-05 | Collection archive | P2-03 | — | B cloud / B | Waiting | | | |
| P2-06 | Library: shelf-wall, Continue, shelves | P1A-15, P1B-12, P1B-13 | O2 | B cloud / A | Waiting | | | |
| P2-07 | Library: history, lists, empty, phone | P2-06 | — | B cloud / B | Waiting | | | |
| P2-08 | Weekly Prompt: desk band, prompt block | P1A-03, P1A-15 | O2 | B cloud / B | Waiting | | | |
| P2-09 | Weekly Prompt: write, leaderboard, archive | P1A-10, P2-08 | — | B cloud / B | Waiting | | | |
| P3-01 | Communities: discovery | P1A-07, P1A-08 | O2 | B cloud / B | Waiting | | | |
| P3-02 | Communities: room view, PHP board | P1B-06, P3-01 | — | B cloud / A | Waiting | | | |
| P3-03 | Feed and post focus | P3-01 | — | B cloud / B | Waiting | | | |
| P3-04 | Messages | P3-01 | — | B cloud / B | Waiting | | | |
| P3-05 | Notifications | P3-01 | — | C→B cloud / B | Waiting | | | |
| P3-06 | Profile: header, stats, stories | P1A-02, P1A-07 | O2 | B cloud / B | Waiting | | | |
| P3-07 | Profile: Customize Hearth, Progress, cosmetics | P1A-11, P3-06 | — | B cloud / A | Waiting | | | |
| P3-08 | Jobs Board | P2-02 | — | B cloud / B | Waiting | | | |
| P3-09 | Shop / cosmetics | P1A-07 | O2 | B cloud / B | Waiting | | | |
| P3-10 | Wallet and Embers | P1A-03, P1A-09 | — | B cloud / B | Waiting | | | |
| P3-11 | Premium | P1A-03 | — | C→B cloud / B | Waiting | | | |
| P4-01 | Studio: shell frame | P1A-03, P1A-04, P1A-11 | O2 | B cloud / A | Waiting | | | |
| P4-02 | Studio: Overview | P4-01 | — | B cloud / B | Waiting | | | |
| P4-03 | Studio: phone and matrix | P4-02 | — | B cloud / B | Waiting | | | |
| P4-04 | Studio: Stories | P4-01 | — | B cloud / B | Waiting | | | |
| P4-05 | Studio: Analytics and Audience | P1B-04, P4-01 | — | B cloud / B | Waiting | | | |
| P4-06 | Studio: Almanac | P4-05 | — | B cloud / B | Waiting | | | |
| P4-07 | Studio: Chapters | P4-01 | — | B cloud / B | Waiting | | | |
| P4-08 | Studio: Community and Art queue | P1B-05, P4-01 | — | B cloud / B | Waiting | | | |
| P4-09 | Studio: Monetization | P4-01 | — | B cloud / B | Waiting | | | |
| P4-10 | Studio: Create Story and import | P1A-10, P4-01 | — | B cloud / B | Waiting | | | |
| P4-11 | Story Manager: shell and panels | P4-01 | O2 | B cloud / A | Waiting | | | |
| P4-12 | Story Manager: views, editor chrome | P4-11 | — | B cloud / B | Waiting | | | |
| P4-13 | Story Manager: phone sheets, matrix | P4-12 | — | B cloud / B | Waiting | | | |
| P4-14 | Focus write: desktop chrome | P4-13 | O2 | B cloud / B | Waiting | | | |
| P4-15 | Focus write: phone and matrix | P4-14 | — | B cloud / B | Waiting | | | |
| P4-16 | Settings and Appearance | P0-07, P1A-03, P1A-10 | O2 | B cloud / B | Waiting | | | |
| P4-17 | Guidebook and Help | P1A-02, P1A-03 | — | B cloud / B | Waiting | | | |
| P4-18 | Suggestions | P1A-03 | — | C→B cloud / B | Waiting | | | |
| P4-19 | Launch / marketing pages | P4-17 | — | C→B cloud / B | Waiting | | | |
| P4-20 | Legal | P4-17 | — | C→B cloud / B | Waiting | | | |
| P4-21 | Verify only: emails and admin | P4-16 | — | C local / B | Waiting | | | |
| P5-01 | Default on (keep `?hw_room=0` one release) | Gate P4 | — | C local + Tre / A | Waiting | | | |
| P5-02 | Delete legacy: kit, nav, phone bars, footer | P5-01 + soak | — | B cloud / B | Waiting | | | |
| P5-03 | Delete legacy: story page | P5-01 + soak | — | B cloud / A | Waiting | | | |
| P5-04 | Delete legacy: reader | P5-01 + soak | — | B cloud / B | Waiting | | | |
| P5-05 | Delete legacy: home, auth, 404 | P5-01 + soak | — | B cloud / B | Waiting | | | |
| P5-06 | Delete legacy: explore, collections, archive, library | P5-01 + soak | — | B cloud / B | Waiting | | | |
| P5-07 | Delete legacy: weekly prompt, jobs | P5-01 + soak | — | B cloud / B | Waiting | | | |
| P5-08 | Delete legacy: communities, feed, messages, notifications | P5-01 + soak | — | B cloud / B | Waiting | | | |
| P5-09 | Delete legacy: profile, shop, wallet, premium | P5-01 + soak | — | B cloud / B | Waiting | | | |
| P5-10 | Delete legacy: studio, story manager, focus | P5-01 + soak | — | B cloud / B | Waiting | | | |
| P5-11 | Delete legacy: settings, guidebook, suggestions, launch, legal | P5-01 + soak | — | B cloud / B | Waiting | | | |
| P5-12 | Docs and rules merge | P5-02…P5-11 | — | A local / Tre | Waiting | | | |
| P5-13 | Retire unused tokens and assets | P5-12 | — | B cloud / B | Waiting | | | |

---

## Run log

There is one row per implementation, verification or review run. The orchestrator fills it in (plan §4.4).

| Date | Slice | Role | Tier | Runs | Fix round | Escalated? | Notes |
|---|---|---|---|---|---|---|---|
| 2026-10-11 | — | planning | A | 1 | — | — | IMPLEMENTATION-PLAN, PROGRESS, README and three Room rules drafted; nothing committed |
| 2026-10-12 | P0-02 | implementer | C | 1 | — | — | Doc corrections and the accepted O1/D1/D2/D5/D6 record. Draft PR #125. Bundle, plan and rules were already on develop (#123). |
| 2026-10-12 | P0-16 | verifier | C | 1 | — | — | Baselines 724d4bd1 vs 79e27e61 on XAMPP: 28/28 flag-off pass; drift PASS; flag-on probes fail on legacy chrome (42 tests), for Phase 1 styling or probe scoping. PR #139, squash-merged as 1dd132f2. |
| 2026-10-12 | P0-03 | implementer | C | 1 | — | — | Live audit recorded from Tre. HTTP reachability PASS (403 on /docs/, /design/, /infra/, ajax-endpoints.md, hw-infra.php). Gating probes scoped to Room surfaces. `@room-probes` 14/14 on the agent VM (Chrome, room-390). XAMPP `@room-blank` not re-run. Flag stays off. PR #140. |
| 2026-10-12 | P0-16 | verifier | C | 1 | — | — | XAMPP on d97ec6cc: flag-off 28/28 vs 724d4bd1. Flag-on 42 pass, 26 fail. Every fail is LCP 2540–12900 ms; 3 story looks also CLS 0.06. Contrast, focus, axe, and blur passed. Tre: G-P0 met, LCP/CLS advisory on localhost, enforced on a production-like run (follow-up). |

---

## Smoke and Lighthouse log

Tre fills this in (plan §6.3, §7.3).

| Date | Env | Page | Look | Device | Result | Lighthouse legacy → Room | Notes |
|---|---|---|---|---|---|---|---|
| | | | | | | | |

---

## Flag ramp log

Only Tre flips the flag (plan §7.3).

| Date | Stage (L0–L3) | Change | By | Rollback rehearsed? | Notes |
|---|---|---|---|---|---|
| | | | | | |
