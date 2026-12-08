# Module split plan — Phase 2

**Status:** Done. Executed layout is recorded below; the planned cut lines are kept for provenance.
**Template:** [`core-systems-split-plan.md`](core-systems-split-plan.md), which took an 8,792-line monolith to nine modules with no contract changes.
**Goal:** Same as before — thin, focused modules without touching a single shortcode name, AJAX action, REST route, option key, or meta key.

---

## Why these files

`HearthWriteCoreSystems.php` was done earlier. These were what remained above or
near the ceiling:

| File | Lines before | Cut into |
|------|------:|----------|
| `HearthWriteProfile.php` | 3,495 | 4 |
| `HearthWriteCommunity.php` | 2,270 | 3 |
| `HearthWriteStoryHeroRender.php` | 2,303 | 2 |
| `HearthWriteHomepage.php` | 2,172 | 3 |
| `HearthWriteAuthorDashboardAnalyticsRender.php` | 2,134 | 2 |
| `HearthWriteAuthorDashboardCreateStoryData.php` | 2,096 | 2 |

Only `HearthWriteProfile.php` broke the 2,500-line ceiling. The others were cut
because each contained two or more unrelated concerns that happened to share a
file, and because a file at 2,000 lines is one feature away from breaking the
ceiling anyway. Cutting them then was cheap; cutting them under deadline is not.

The ceiling itself is the durable part: the `module_size` rule in
[`DriftCheck.php`](../infra/checks/architecture/DriftCheck.php) FAILs above 2,500
lines and WARNs above 2,000, so no module can quietly regrow.

---

## Contracts that must not move

Nothing below changed name, signature, or behavior. Only the file it lives in
changed.

| Contract | Owner after split |
|----------|-------------------|
| `hearthwrite_profile` shortcode callback | `HearthWriteProfileRender.php` |
| `add_shortcode('hearthwrite_profile', …)` on `init` 20 | `HearthWriteProfile.php` |
| `hearthwrite_story_community`, `hearthwrite_communities` | `HearthWriteCommunity.php` |
| All 8 `hw_community_*` AJAX actions | `HearthWriteCommunityAjax.php` |
| All 7 `hw_profile_*` plus `hw_save_reader_genres` AJAX actions | `HearthWriteProfileAjax.php` |
| All 12 `hw_import_*` AJAX actions | `HearthWriteAuthorDashboardImportData.php` |
| `hw_chapter_layout_v1_render` and the chapter reader payload | `HearthWriteChapterReaderRender.php` |
| `hearthwrite/v1` home route and island payload | `HearthWriteHomepageReact.php` |
| `HW_COMMUNITY_DIGEST_CRON` weekly digest | `HearthWriteCommunity.php` |
| `hw_community_install()` on `init` 15 and both backfills | `HearthWriteCommunity.php` |

The AJAX action names are additionally pinned by `hw_ajax_action_registry()` and
the `ajax_registry_coverage` drift rule, so a handler that fails to load during a
split shows up as a FAIL rather than a silent 500.

---

## Executed layout

Cuts were made with [`hw-split-module.php`](../infra/bin/hw-split-module.php),
using seams located by [`hw-module-map.php`](../infra/bin/hw-module-map.php).
Ranges are 1-based inclusive, against the file as it stood before its own cut.

### A — `HearthWriteProfile.php` (3,495 → 1,629)

| File | Range moved | Lines now | Content |
|------|-------------|----------:|---------|
| `HearthWriteProfile.php` | — | 1,629 | Library/author/reader stat queries, showcase slots, hero stat catalog, activity feed, badge and seal renderers, enqueue, body class, shortcode registration |
| `HearthWriteProfileRender.php` | 1529–2766 | 1,254 | `hw_profile_rpg_shortcode()` |
| `HearthWriteProfileGenreOnboarding.php` | 2868–3201 | 349 | Reader genre preferences, force-preview hatch, first-run picker (later replaced by the full-page Welcome flow) |
| `HearthWriteProfileAjax.php` | 3203–3495 | 309 | The seven `wp_ajax_hw_profile_*` closures plus `hw_save_reader_genres` |

`hw_profile_rpg_shortcode` is a single 1,238-line function. It was not split;
doing so means restructuring the profile page markup, which is a design change,
not a file move. It stays whole inside Render.

The plan called for a separate `HearthWriteProfileData.php` with the base file
retired. The base was kept as the data module instead: it is what
`kchw_hw_load_profile()` and five other modules already name, and renaming it
would have churned every reference for no structural gain.

**Bug found while mapping.** The `add_action('init', …)` at what was line 2864
registered the shortcode and then never closed — its `}, 20);` sat at line 3212,
so the closure swallowed 346 lines. Three functions
(`hw_profile_reader_genre_prefs`, `hw_profile_genre_onboarding_force_preview`,
`hw_profile_render_genre_onboarding`) were therefore only *defined* once `init`
fired at priority 20, and `wp_ajax_hw_save_reader_genres` was only registered
from inside that closure. Closing the closure after the `add_shortcode()` call
makes all four load with the file, which is what the indentation always claimed.
This is why the split was worth doing: the defect was invisible at 3,495 lines.

Load order in `functions.php` is Profile → Render → GenreOnboarding → Ajax,
before `HearthWriteProfileBanner.php` and `HearthWriteProfileHearth.php`.

### B — `HearthWriteCommunity.php` (2,270 → 1,457)

| File | Range moved | Lines now | Content |
|------|-------------|----------:|---------|
| `HearthWriteCommunity.php` | — | 1,457 | Table resolver, art/reaction/tag catalogs, `hw_community_install()`, both backfills, enqueue, membership, topic and reply queries, space pulse, shortcodes, page ensure, weekly digest |
| `HearthWriteCommunityReputation.php` | 427–848 | 438 | Scope and total reputation, the trust policy that discounts reciprocal upvote rings, scope recalculation |
| `HearthWriteCommunityAjax.php` | 1708–2098 | 408 | The eight `wp_ajax_hw_community_*` handlers |

A two-way cut rather than the planned four-way. The reputation engine and the
AJAX handlers are the two blocks that stand alone; the remaining split the plan
proposed (`Data` versus `Pages`) would have separated `hw_community_join()` from
the shortcode that calls it without either half dropping below what the ceiling
already allows.

`hw_profile_resolve_user_id()` and `hw_profile_get_bio()` are Profile concerns
living in Community for historical reasons. They stay in the base file:
relocating them into the Profile cluster changes *when* they load, because
Profile is lazily required and Community is not. That is a behavior change
disguised as a cleanup, so it is left as a follow-up.

### C — `HearthWriteStoryHeroRender.php` (2,303 → 1,712)

| File | Range moved | Lines now | Content |
|------|-------------|----------:|---------|
| `HearthWriteStoryHeroRender.php` | — | 1,712 | `hw_story_hero_shortcode_html()` and its inline reader JS |
| `HearthWriteChapterReaderRender.php` | 1713–2303 | 608 | `hw_chapter_layout_v1_get_story_id`, `…_get_toc_rows`, discussion section, `hw_chapter_layout_v1_render`, `hw_chapter_reader_payload_for_id` |

The story hero and the chapter reader are different pages that ended up in one
file. The chapter reader half is also what `hearthwrite/v1/chapter-reader`
serves, so separating it makes the REST path's dependencies legible.

`hw_story_hero_load_php_render()` in `HearthWriteStoryHeroShortcode.php` now
requires both modules, each behind its own sentinel, so `/story/`, `/chapter/`,
and the REST callback all get the full pair.

### D — `HearthWriteHomepage.php` (2,172 → 1,539)

Not in the original list. It was inside the new WARN band, and a rule that
permanently warns is a rule people learn to ignore.

| File | Range moved | Lines now | Content |
|------|-------------|----------:|---------|
| `HearthWriteHomepage.php` | — | 1,539 | Snapshot hydration, discovery pools, affinity, rails, card and row renderers, shortcode |
| `HearthWriteHomepagePlaceholders.php` | 961–1123, 1354–1590 | 418 | Low-data filler: sparse-catalog detection, placeholder rows and cards, dummy story catalog, hero dummy slides |
| `HearthWriteHomepageReact.php` | 1940–2172 | 248 | Public JSON payload, island asset prep, shell markup, `rest_api_init` route |

Keeping the placeholders apart matters beyond line count: nothing in that file
can be mistaken for ranked discovery data, and every entry point is gated by
`hw_home_dev_placeholders_allowed()`.

### E — `HearthWriteAuthorDashboardAnalyticsRender.php` (2,134 → 1,158)

| File | Range moved | Lines now | Content |
|------|-------------|----------:|---------|
| `HearthWriteAuthorDashboardAnalyticsCharts.php` | 9–968 | 976 | Sparklines, axis ticks, SVG line chart and funnel, heatmap cells, star buckets, and the row builders for chapter performance, drop-off, ledger, sessions, update timing, length bands |
| `HearthWriteAuthorDashboardAnalyticsRender.php` | — | 1,158 | Ledger panel, workspace tab dispatch, `hw_author_dashboard_render_analytics()` |

Clean seam: everything above the cut produces markup fragments or data rows and
holds no page state; everything below assembles panels.

### F — `HearthWriteAuthorDashboardCreateStoryData.php` (2,096 → 1,021)

| File | Range moved | Lines now | Content |
|------|-------------|----------:|---------|
| `HearthWriteAuthorDashboardCreateStoryData.php` | — | 1,021 | Wizard: genre and tag catalogs, payload validation, cover upload, story creation, identity wizard state, the six `hw_cs_ajax_*` step handlers |
| `HearthWriteAuthorDashboardImportData.php` | 1011–2065 | 1,075 | Import pipeline: parsers, temp dir, auth gate, upload/paste/URL parsing, chunk fetch, commit, duplicate detection, verification, publish gate, metrics |

Seam at `hw_import_ensure_parsers()`. The create-story wizard and the manuscript
importer share a page but no functions.

---

## Tooling notes

`hw-module-map.php` exists because PowerShell's `Select-String` and PHP disagree
about line numbers on some of these files, and the first attempt at the
StoryHeroRender cut used PowerShell's numbers, landed 11 lines off, and split a
function in half. Locate seams with the PHP mapper, not the shell.

`hw-split-module.php` normalises the header file's line endings to the module's,
because otherwise the new file is born with mixed EOLs and PHPCS's
`Internal.LineEndings.Mixed` fires. Four files were created that way before the
tool was fixed; they were normalised and the ratchet baseline dropped from 1,075
to 1,074 findings.

---

## Results

| Metric | Before | After |
|--------|-------:|------:|
| Modules under `PHP/` | 108 | 120 |
| Largest module | 3,495 | 1,850 |
| Modules over 2,500 lines | 1 | 0 |
| Modules over 2,000 lines | 6 | 0 |

`HearthWriteCoreFoundation.php` at 1,850 lines is now the largest and sits inside
the WARN band's headroom without tripping it.

- [x] Every module under 2,500 lines
- [x] `DriftCheck` `module_size` rule added and passing
- [x] `drift` `duplicate_functions` still 0 — a botched cut duplicates symbols
- [x] `ajax_registry_coverage` still 140/140 — a dropped handler shows up here
- [x] `hw-infra.php test` green
- [x] No shortcode, AJAX action, REST route, option, or meta key renamed

### Follow-ups this surfaced

- `HearthWriteChapterReaderRender.php` renders a `hw-toc-item__structure` span
  from `$r['structure_label']`, a key `hw_chapter_layout_v1_get_toc_rows()` never
  sets. Dead branch; baselined, not removed, pending a decision on whether arc
  labels are still wanted in the table of contents.
- `hw_profile_resolve_user_id()` and `hw_profile_get_bio()` still live in
  `HearthWriteCommunity.php`. Moving them requires making Profile's lazy load
  eager, or making these two lazy.
