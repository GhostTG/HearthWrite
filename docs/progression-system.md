# Dual-track RPG progression (Wanderer + Emberwright)

Public identity at `/profile/` (`[hearthwrite_profile]`). Two **independent** XP pools and tier ladders; badges level in families (Bronze → Silver → Gold → Ember).

## Tracks

| Track | Public name | Meta | Engine |
|-------|-------------|------|--------|
| `reader` | **Wanderer** | `hw_reader_xp`, `hw_reader_tier_slug`, streak meta | `HearthWriteReaderMilestones.php` |
| `author` | **Emberwright** | `hw_author_xp`, `hw_author_tier_slug` (existing) | `HearthWriteAuthorMilestones.php` |

Shared: `HearthWriteProgression.php` (`hw_progression_grant_xp`, badge catalog, `hw_user_badges` table). UI: `HearthWriteProfile.php` + `CSS/HearthWriteProfile.css` + `JS/HearthWriteProfile.js`. Nav titles/avatars/URLs: `HearthWriteProfileHelpers.php` (always loaded). The profile **page** module is lazy-loaded. Profile shell uses the ivory `--hw-fe-*` frontend token pack (same as nav / Weekly Prompts / Guidebook / Suggestions); cinema hero type stays light on banner art. Progression **v2 icons** (cream stroke motifs in `assets/progression/icons/`): `HearthWriteProgressionIcons.php` (always). **Seals / medals / quests**: `HearthWriteProgressionRender.php` (lazy on `/profile/` and `/studio/`) + `CSS/HearthWriteProgression.css` — toggled via `hw_progression_visual_v2_enabled()` filter or `HW_PROGRESSION_VISUAL_V2` constant (default on). Badge metals escalate motion: Bronze shine → Silver halo → Gold breath → Ember flame pulse (lightning deferred).

## Reader tiers

Kindling → Pathfinder → Hearthguest → Lorebound → Chronicle Keeper (XP bands mirror author).

## Author tiers

Unchanged: Ember Spark → Rising Flame → Established Hearth → Hearthbound → Legend of the Ember.

## Badge families

Catalog in `hw_progression_badge_catalog()`. Each family has tiers 1–4 with thresholds + bonus XP. Awards land in `{prefix}hw_user_badges` (`user_id`, `track`, `family`, `tier`, unique). Legacy `hw_author_milestones_json` migrates once via `hw_progression_migrate_author_json`.

**Integrity:** Community reputation (`hw_community_reputation`) stays a **trust** signal for review weight — shown on profile as “Commons trust”, never as RPG level. Score uses **net** votes (ups − downs) across community boards, Suggestions, reviews, and chapter comments, plus slight account-age and Weekly Prompt participation bonuses. See [`social-system.md`](social-system.md).

## Earn paths (capped)

Daily caps: reader 250 XP, author 400 XP (`hw_progression_daily_cap`). Grants are idempotent when `ref` is set; logged in `{prefix}hw_progression_log` with **UNIQUE** `(user_id, reason, ref_key)` (DB v2). Empty refs are auto-generated so uniqueness always applies; callers that need idempotency must pass a stable `ref`.

**Anti-stacking (2026-08):** Base action XP is primary. Personal Progress goals that share a verb pay a **small bonus** only (`hw_progression_quest_xp_catalog`). Official Jobs Board work pays **Wisps**, not XP. Surfaces: Progress = “Daily/Weekly goals”; Jobs Board = official Wisps + peer Embers (legacy “Callings”).

**Wisps (soft currency):** Progression earn paths may grant Wisps via `hw_wisps_*` helpers — never Embers. Embers are hard currency from purchases only. See [`monetization-system.md`](monetization-system.md).

| Event | Action | Track |
|-------|--------|-------|
| Chapter complete (new) | `hw_tracking_chapter_completed` | Reader + streak (+ Progress bonus) |
| Shelf status change | `hw_reader_status_changed` | Reader |
| New review | `hw_review_submitted` | Reader (+ Progress bonus) |
| Community reply | `hw_community_after_reply` | Reader (+ author recalc) |
| Community react | `hw_community_after_react` | Reader quest bonus |
| Chapter comment | `hw_chapter_comment_created` | Reader base + daily goal bonus |
| Chapter publish | `transition_post_status` | Author micro-XP + weekly goal bonus |
| Weekly Prompt submit / vote / placement / streak | `hw_arena_progress_*` | Reader (`arena_*` reasons); Progress goal bonus if Arena XP already paid |
| Calling settle | `calling_complete` | Official jobs grant Wisps (`hw_wisps_grant`); peer jobs grant Embers escrow only |

## Progressive disclosure

Paths UI unlocks after **3 chapter completes**, any published story, or `hw_rpg_opt_in` user meta (`hw_progression_paths_unlocked`). AJAX: `hw_progression_opt_in`.

## Quests (self view) — “Daily / Weekly goals”

**Daily:** read a chapter, react in community, leave a chapter comment, post in community.

**Weekly:** finish a story, publish a chapter, leave a **review**, submit a Weekly Prompt response, follow a story.

State in user meta `hw_progression_quests`. Goal completion grants XP via idempotent `quest_{id}` refs (bonus amounts when base XP already exists). User-created quests: gated by `hw_progression_user_created_quests_enabled` filter (**off by default**).

**Streaks:** Reader = calendar **days**; author seal shows **publish weeks** (meta key `hw_author_streak_days` is legacy naming); Arena = prompt-week streak.

**Author XP SoT:** event log only. `hw_author_legacy_behavior_xp_estimate()` (alias `hw_author_milestones_compute_xp`) is repair/estimate only — see `tools/hw-snapshot-progression-state.php`.

Profile Progress aside shows **daily cap remaining** for Wanderer (and Emberwright when earned today).

## Domain hooks (unification contract)

Emitters write authoritative stores first, then fire hooks. **Consumers must not re-detect the same action.**

| Hook | Emitter | May touch |
|------|---------|-----------|
| `hw_tracking_chapter_completed` | Tracking1 | XP, streaks, quests |
| `hw_reader_status_changed` | CoreSystems | XP, quests |
| `hw_review_submitted` | CoreSystems | XP, badges |
| `hw_interaction_event` | CoreSystems | Discovery, aggregates |
| `hw_community_after_reply` / `_react` | Community | XP, Trust, quests |
| `hw_chapter_comment_created` | ChapterDiscussion | Base XP + daily goal |
| `hw_chapter_comment_voted` | ChapterDiscussion | *(none)* |
| `hw_chapter_liked` | CoreSystems | *(none)* |
| `hw_arena_submission_published` | ArenaProgress | Weekly goal (+ Arena XP path) |
| `hw_interaction_event` (follow) | CoreSystems | Weekly follow goal |
| `hw_progression_xp_granted` | Progression | Activity cache bust |
| `hw_progression_badge_awarded` | Progression | Activity cache bust + progression badge notification |

**SoT:** XP totals = `hw_progression_grant_xp` log + user meta (`hw_reader_xp` / `hw_author_xp`). Badges = `{prefix}hw_user_badges`. Legacy `hw_author_milestones_json` is read-only after migration; new unlocks go to badge table only.

**Repair:** `tools/hw-snapshot-progression-state.php` snapshots state; `--reconcile` runs idempotent behavior backfill via `hw_progression_reconcile_behavior_xp`.

**Commons Trust quality (Phase 4):** Self-votes excluded from trust upvote counts; reciprocal vote pairs damped. Preview: `tools/hw-audit-trust-scores.php` (`--recalc` to apply). Chapter comment upvotes are **not** trust inputs.

**Activity feed:** `hw_profile_activity_feed()` in Profile.php composes timeline from progression log, badges, notifications (self only), community, publishes, Weekly Prompts — 60s transient cache (`hw_prof_act_v3_*`). Profile **Overview** (4 items) and **Activity tab** (30 items, filter chips, timestamps) share `hw_profile_render_activity_items()`. Public viewers do not see notifications or behavior-reconcile XP rows.

**Weekly Prompt badge families:** `reader_prompts`, `reader_prompt_votes`, `reader_prompt_streak`, `reader_prompt_place` — see [`weekly-prompt.md`](weekly-prompt.md).

**Quest Board / Callings:** Separate table-backed jobs — see [`quest-board-system.md`](quest-board-system.md). Do not overload `hw_progression_quests` for peer posts. Calling XP settles via `hw_progression_grant_xp()` and is dampened when the matching Progress goal is already complete.

## Profile surface

- Progress tab: clickable path seal opens a control modal (gated until Paths unlock)
  - **Reader display mode:** Wanderer only
  - **Author display mode:** Emberwright only
- Path modal: clickable rank ladder (completed / current / locked previews) + in-progress / unlocked / locked badge lanes
- Featured showcase uses compact circular medals when v2 is on (Overview)
- Daily/Weekly goals + Commons trust remain in the Progress aside (self view)

Studio sidebar: Emberwright seal + circular medal milestone wall (same motifs/metals as profile Progress). Data from `hw_author_milestones_panel_rows()` / `hw_progression_badge_wall_rows()`.

Profile mockup boards left the theme tree with the design-kit archive (`assets/design-kit-v2/mockups/README.md`). Badge seal drafts stay in `assets/progression/mockups/` (`preview.html`, `BADGE_MOCKUPS.md`, `effects-demo.html`).
