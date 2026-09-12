# Dual-track RPG progression (Wanderer + Emberwright)

Public identity at `/profile/` (`[hearthwrite_profile]`). Two **independent** XP pools and tier ladders; badges level in families (Bronze → Silver → Gold → Ember).

## Tracks

| Track | Public name | Meta | Engine |
|-------|-------------|------|--------|
| `reader` | **Wanderer** | `hw_reader_xp`, `hw_reader_tier_slug`, streak meta | `HearthWriteReaderMilestones.php` |
| `author` | **Emberwright** | `hw_author_xp`, `hw_author_tier_slug` (existing) | `HearthWriteAuthorMilestones.php` |

Shared: `HearthWriteProgression.php` (`hw_progression_grant_xp`, badge catalog, `hw_user_badges` table). UI: `HearthWriteProfile.php` + `CSS/HearthWriteProfile.css` + `JS/HearthWriteProfile.js`. Progression **v2 visuals** (dual seals, circular metal medals, cream stroke motifs in `assets/progression/icons/`, quests): `HearthWriteProgressionRender.php` + `CSS/HearthWriteProgression.css` — toggled via `hw_progression_visual_v2_enabled()` filter or `HW_PROGRESSION_VISUAL_V2` constant (default on). Badge metals escalate motion: Bronze shine → Silver halo → Gold breath → Ember flame pulse (lightning deferred).

## Reader tiers

Kindling → Pathfinder → Hearthguest → Lorebound → Chronicle Keeper (XP bands mirror author).

## Author tiers

Unchanged: Ember Spark → Rising Flame → Established Hearth → Hearthbound → Legend of the Ember.

## Badge families

Catalog in `hw_progression_badge_catalog()`. Each family has tiers 1–4 with thresholds + bonus XP. Awards land in `{prefix}hw_user_badges` (`user_id`, `track`, `family`, `tier`, unique). Legacy `hw_author_milestones_json` migrates once via `hw_progression_migrate_author_json`.

**Integrity:** Community reputation (`hw_community_reputation`) stays a **trust** signal for review weight — shown on profile as “Commons trust”, never as RPG level.

## Earn paths (capped)

Daily caps: reader 250 XP, author 400 XP (`hw_progression_daily_cap`). Grants are idempotent when `ref` is set; logged in `{prefix}hw_progression_log`.

| Event | Action | Track |
|-------|--------|-------|
| Chapter complete (new) | `hw_tracking_chapter_completed` | Reader + streak |
| Shelf status change | `hw_reader_status_changed` | Reader |
| New review | `hw_review_submitted` | Reader |
| Community reply | `hw_community_after_reply` | Reader (+ author recalc) |
| Community react | `hw_community_after_react` | Reader quest |
| Chapter publish | `transition_post_status` | Author micro-XP + quest |
| Weekly Prompt submit / vote / placement / streak | `hw_arena_progress_*` | Reader (`arena_*` reasons) |

## Domain hooks (unification contract)

Emitters write authoritative stores first, then fire hooks. **Consumers must not re-detect the same action.**

| Hook | Emitter | May touch |
|------|---------|-----------|
| `hw_tracking_chapter_completed` | Tracking1 | XP, streaks, quests |
| `hw_reader_status_changed` | CoreSystems | XP, quests |
| `hw_review_submitted` | CoreSystems | XP, badges |
| `hw_interaction_event` | CoreSystems | Discovery, aggregates |
| `hw_community_after_reply` / `_react` | Community | XP, Trust, quests |
| `hw_chapter_comment_created` | ChapterDiscussion | Quests (daily chapter comment) |
| `hw_chapter_comment_voted` | ChapterDiscussion | *(none)* |
| `hw_chapter_liked` | CoreSystems | *(none)* |
| `hw_arena_submission_published` | ArenaProgress | Quests (Weekly Prompt response) |
| `hw_interaction_event` (follow) | CoreSystems | Quests (weekly follow story) |
| `hw_progression_xp_granted` | Progression | Activity cache bust |
| `hw_progression_badge_awarded` | Progression | Activity cache bust + progression badge notification |

**SoT:** XP totals = `hw_progression_grant_xp` log + user meta (`hw_reader_xp` / `hw_author_xp`). Badges = `{prefix}hw_user_badges`. Legacy `hw_author_milestones_json` is read-only after migration; new unlocks go to badge table only.

**Streak naming:** Reader **read-day streak** (`hw_reader_streak_*`). Author **publish-week cadence** stored in `hw_author_streak_days` (week count, not calendar days). Weekly Prompt **prompt-week streak** (`hw_prompt_streak_*`).

**Repair:** `tools/hw-snapshot-progression-state.php` snapshots state; `--reconcile` runs idempotent behavior backfill via `hw_progression_reconcile_behavior_xp`.

**Commons Trust quality (Phase 4):** Self-votes excluded from trust upvote counts; reciprocal vote pairs damped. Preview: `tools/hw-audit-trust-scores.php` (`--recalc` to apply). Chapter comment upvotes are **not** trust inputs.

**Activity feed:** `hw_profile_activity_feed()` in Profile.php composes timeline from progression log, badges, notifications (self only), community, publishes, Weekly Prompts — 60s transient cache (`hw_prof_act_v3_*`). Profile **Overview** (4 items) and **Activity tab** (30 items, filter chips, timestamps) share `hw_profile_render_activity_items()`. Public viewers do not see notifications or behavior-reconcile XP rows.

**Weekly Prompt badge families:** `reader_prompts`, `reader_prompt_votes`, `reader_prompt_streak`, `reader_prompt_place` — see [`writing-arena.md`](writing-arena.md).

## Quests (self view)

**Daily:** read a chapter, react in community, leave a chapter comment, post in community.

**Weekly:** finish a story, publish a chapter, leave a rating, submit a Weekly Prompt response, follow a story.

State in user meta `hw_progression_quests`. Quest completion grants XP via idempotent `quest_{id}` refs. User-created quests: gated by `hw_progression_user_created_quests_enabled` filter (**off by default**).

## Profile surface

- Dual seals + circular medal badge wall + quest aside (v2) on **Progress** tab
- Featured showcase uses compact circular medals when v2 is on
- Motifs: `hw_progression_render_icon()` → `assets/progression/icons/motif-*.svg` (metal-tinted via CSS `currentColor`)
- **Display modes:** `hw_profile_display_mode` user meta (`reader` | `author`) — self can switch via profile UI; public visitors see the selected layout
- Reader view: journey stats, Wanderer seal, currently reading (opt-in), Library tab (self), no Stories tab
- Author view: catalog stats, dual seals, story shelf, Stories tab
- Story hero author links use `hw_profile_url_for_user()`
- Unlock toasts via `hw_progression_pending_unlocks` (consumed on self profile view)

Studio sidebar: Emberwright seal + circular medal milestone wall (same motifs/metals as profile Progress). Data from `hw_author_milestones_panel_rows()` / `hw_progression_badge_wall_rows()`.

Mockups: `assets/design-kit-v2/mockups/PROFILE_MOCKUPS.md`. Badge seal drafts: `assets/progression/mockups/` (`preview.html`, `BADGE_MOCKUPS.md`, `effects-demo.html`).
