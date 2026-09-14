# Hearthwrite dead-code & drift audit

**Date:** 2026-08-28  
**Environment:** Local XAMPP (`c:\xampp\php\php.exe`)  
**Commands run:**

```bash
c:\xampp\php\php.exe infra/bin/hw-infra.php all --json
c:\xampp\php\php.exe infra/bin/hw-infra.php drift --ci --json
c:\xampp\php\php.exe infra/bin/hw-merge-smoke.php
```

---

## Infra summary

| Check | Status | Notes |
|-------|--------|-------|
| PHP lint (70 files) | **PASS** | All `kadence-child/PHP/*.php` except `.wpcode-snippet.php` |
| WordPress + DB | **PASS** | `wp-load` OK |
| DB integrity | **PASS** | 7 stories, 12 chapters, 0 orphans |
| Merge smoke | **PASS** | Guest→user merge on interactions, likes, comments |
| Snapshots (home/collections) | **PASS** | Fresh (~0h) |
| Cron fifteen_minutes | **PASS** | Registered + scheduled |
| Homepage query budget | **PASS** | 54 queries / 178ms (budget 250) |
| Explore query budget | **PASS** | 0 queries / 2ms (shortcode probe) |
| REST explore diagnostic | **WARNING** | Internal HTTP 401 (auth-gated; expected) |
| Architecture drift | **WARNING** | See below |
| Child loader flag | **PASS** | `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=true` |

**Overall:** `warning` (drift + REST diagnostic only — not a production outage signal).

---

## Drift findings (actionable)

### 1. WPCode draft duplicates (delete when ready)

Five **draft** WPCode snippets still contain pasted copies of child-theme symbols:

| WPCode ID | Symbol guard | Child canonical file |
|-----------|--------------|----------------------|
| #432 | `hw_table_name` | `HearthWriteCoreSystems.php` |
| #433 | `hw_story_hero_shortcode` | `HearthWriteStoryHeroShortcode.php` |
| #441 | `hw_ajax_track_chapter_open` | `HearthWriteTracking1.php` |
| #443 | `hw_calculate_story_metrics` | `HearthWriteMetricsEngine.php` |
| #444 | `hw_icon` | `HearthWriteIconsPack.php` |

**Action:** Delete draft snippets (or strip pasted PHP) after confirming drift clean on staging. Child theme is already canonical locally.

### 2. Duplicate shortcode `hearthwrite_profile`

| File | Handler |
|------|---------|
| `HearthWriteCommunity.php:3278` | `hw_profile_shortcode` (legacy community profile) |
| `HearthWriteProfile.php:2335–2339` | `hw_profile_rpg_shortcode` (RPG profile — **wins on `init`**) |

Profile explicitly removes Community’s registration on `init`. Runtime is correct; drift check still flags both files.

**Action:** Remove `add_shortcode('hearthwrite_profile', …)` from `HearthWriteCommunity.php` and delete `hw_profile_shortcode` once RPG profile is confirmed everywhere.

### 3. False-positive “duplicate functions”

Drift regex matches **inline JavaScript** function names inside PHP heredocs:

- `function post` — `HearthWriteCommunity.php`, `HearthWriteAuthorDashboardCommunity.php`, `HearthWriteTracking1.php`
- `function loop` — `HearthWriteCoreSystems.php` (homepage inline JS), `HearthWriteProfile.php`

**Action:** Improve `DriftCheck.php` to skip matches inside `<script>` blocks or `<<<` heredocs (infra hygiene, not product bug).

### 4. `hw_score_to_stored`

Previously duplicated; **now only in** `HearthWriteHelpers.php`. Drift no longer reports it.

---

## Dead / legacy code candidates

Confidence: **High** = safe to remove after verification | **Medium** = compat layer | **Low** = still referenced

| Item | Confidence | Evidence | Recommended action |
|------|------------|----------|-------------------|
| `HearthWriteStoryHeroShortcode.wpcode-snippet.php` (~2,918 lines) | **High** | Not loaded by `functions.php`; CI lint skips; only `tools/hw-sync-wpcode-story-hero.php` reads it | Move to `tools/archive/` or delete after WPCode #433 draft deleted |
| `hw_toggle_review_upvote` AJAX | **Removed** (2026-08-28) | Was legacy; `hw_vote_review` is canonical |
| `hw_find_review_upvote()` | **High** | Only used by legacy upvote handler | Remove with upvote AJAX |
| WPCode fallback bootstraps in `functions.php` | **Medium** | Lines 76–141; no-op when child flag true | Keep until all envs migrated; then delete |
| Inline Core asset enqueues (`hw-explore`, `hw-homepage-style`, `hw-collections`) | **Medium** | `file_get_contents` in CoreSystems; `functions.php` dequeues when `kchw-hw-*` wins | Remove from Core after split; single enqueue owner |
| `kchw_hw_render_side_pillars_markup` | **Low** | Off by default (`HW_SIDE_PILLARS` false) | Keep until Hearth Wash fully replaces legacy pillars |
| `hw_custom_library` shortcode | **Low** | Used inside `HearthWriteLibrary.php` | Keep; consider merging into Library module |
| Parent theme `kadence/js|css/HearthWriteChapterReader.*` | **Medium** | Child dequeues/deregisters | Delete parent copies when safe |
| `tools/hw-*.php` (55 scripts) | **High** (archive) | Dev-only; not runtime | Add `tools/README.md` index; archive one-offs older than 6 months |
| `HearthWriteAuthorDashboardDemoSeed.php` | **Low** | Loaded from AuthorDashboard always | Gate behind `HW_AUTHOR_DASHBOARD_LOW_DATA_MODE` lazy load |

---

## Dual asset pipeline (not dead, but wasteful)

| Surface | CoreSystems handle | Child theme handle | Dequeue shim |
|---------|-------------------|-------------------|--------------|
| Explore | `hw-explore` (inline) | `kchw-hw-explore` | `functions.php` `wp_print_scripts` |
| Homepage | `hw-homepage-style` (inline) | `kchw-hw-homepage` | `functions.php` `wp_print_styles` |
| Collections | `hw-collections` (inline) | `kchw-hw-collections` | `functions.php` `wp_print_scripts` |

Explore page may still **read CSS/JS from disk into memory** in Core before dequeue discards it.

---

## Eager PHP loading (optimization debt, not dead code)

These modules parse on **every** front-end request (when child loader flag is true):

- Full `HearthWriteAuthorDashboard.php` cluster (~15k LOC via unconditional `require_once` at file bottom)
- `HearthWriteArena.php` + 5 submodules
- `HearthWriteCommunity.php` (3,411 lines)
- `HearthWriteCoreSystems.php` (8,792 lines)
- `HearthWriteStoryHeroShortcode.php` (3,336 lines)

**Not dead** — all register hooks — but **candidates for lazy bootstrap** (see `docs/core-systems-split-plan.md`).

---

## AJAX surface not in `docs/ajax-endpoints.md`

Documented core set is complete for interactions/tracking/discussion. **Missing from docs** (live in code):

| Module | Sample actions |
|--------|----------------|
| Community | `hw_community_join`, `hw_community_create_topic`, `hw_community_vote`, … |
| Profile | 6 handlers |
| Embers | `hw_embers_wallet`, `hw_embers_gift_hearth` |
| CallingStore | `hw_calling_post_peer`, `hw_hearthcoin_wallet` |
| QuestBoard | `hw_calling_claim` |
| Arena | 8 handlers in `HearthWriteArenaAjax.php` |
| Author dashboard | 20+ in create-story/chapters |
| Global nav | 2 |
| Reader prefs | `hw_save_reader_prefs`, `hw_get_reader_prefs` |

**Action:** Extend `docs/ajax-endpoints.md` or add CI grep that fails when new `wp_ajax_` lacks doc entry.

---

## Recommended cleanup order

1. ~~Delete WPCode draft snippets (#432, #433, #441, #443, #444)~~ — ops task on the WP install; child theme is already canonical
2. ~~Remove Community `hearthwrite_profile` shortcode~~ — done; comment at `HearthWriteCommunity.php` points at Profile
3. ~~Remove `hw_toggle_review_upvote` + `hw_find_review_upvote`~~ **Done**
4. ~~Archive `*.wpcode-snippet.php`~~ **Done** (`archive/wpcode-snapshots/`; drift FAILs if they return under `PHP/`)
5. Strip inline enqueues from Explore/Collections/Homepage modules (follow-up)
6. Lazy-load Author Dashboard + Arena clusters
7. ~~Tune drift check false positives (`post`/`loop` in JS)~~ — DriftCheck already strips `<script>` before symbol scan
8. ~~AJAX surface missing from docs~~ — registry + `hw-ajax-inventory.php --write-docs` covers all 140 actions
9. Schema installer registry now generated into `docs/database-schema.md` via `hw-schema-inventory.php --write-docs`

**Phase 4 status (2026-09):** docs generators + WPCode archive + profile shortcode ownership are done.
Remaining medium-confidence items (inline Core enqueues, lazy Author Dashboard) stay as follow-ups.
