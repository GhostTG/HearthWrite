# Dual-track progression (Wanderer + Emberwright)

> Rules, numbers, anti-abuse and migration: **[`gamification.md`](gamification.md)** (single source of truth).
> This page covers wiring: files, tables, hooks, surfaces.

Public identity at `/profile/` (`[hearthwrite_profile]`). Two **independent** XP pools and tier ladders. Badges level in families (Bronze → Silver → Gold → Ember).

## Separation (do not break)
- **Commons Trust** is the only public reputation. It never reads XP, tiers or badges. XP never reads Trust.
- Discovery, rankings, Collections, Explore, review weighting and Job Board standing **never** read XP, tiers or badges (DriftCheck `gam_firewall`).
- Embers can never buy XP, tiers, badges, Trust, votes or rank. Wisps are earned from milestones and spent on cosmetics/overlays.
- **Only paid progression touchpoint:** streak freezes, bought with Wisps or Embers (bank max 2, 2 purchases/month shared, see `gamification.md` §4.4). A freeze bridges one missed day and never adds a streak day, XP, badge or tier. DriftCheck `gam_paid_touchpoint` guards it.
- XP numbers are private. Only the tier title is public, and users can opt out (`hw_profile_show_progression_title`).

## Tracks
| Track | Public name | Totals | Engine |
|---|---|---|---|
| `reader` | **Wanderer** | `hw_progression_totals` (mirror meta `hw_reader_xp`, `hw_reader_tier_slug`) | `HearthWriteReaderMilestones.php` (tiers, signals) |
| `author` | **Emberwright** | `hw_progression_totals` (mirror meta `hw_author_xp`, `hw_author_tier_slug`) | `HearthWriteAuthorMilestones.php` (tiers, signals) |

Shared: `HearthWriteProgression.php`: `hw_gam_award()` (the only write path; `hw_progression_grant_xp()` is a wrapper), award table `hw_gam_award_table()`, badge catalog `hw_progression_badge_catalog()`.
UI: `HearthWriteProfile*.php`, `HearthWriteProgressionRender.php` (lazy on `/profile/`, `/studio/`), icons in `HearthWriteProgressionIcons.php`.

## Tables
| Table | Purpose | Keys |
|---|---|---|
| `{prefix}hw_progression_log` (DB v3) | Award ledger: every grant, cap, reversal | UNIQUE `(user_id, reason, ref_key)`; `(user_id, day_key, track)`; `(source_type, source_id)` |
| `{prefix}hw_progression_totals` | Hot XP counter + today's activity XP | PK `(user_id, track)` |
| `{prefix}hw_user_badges` | Badge tiers | UNIQUE `(user_id, family, tier)` |
| `{prefix}hw_streaks` | read / write / prompt streaks + freeze bank | PK `(user_id, kind)` |
| `{prefix}hw_streak_freeze_purchases` | Freeze purchases (Wisps or Embers) | UNIQUE `(user_id, month_key, n)` |
| `{prefix}hw_gam_admin_log`, `hw_gam_daily_stats` | Admin audit, daily metrics | |

Write path: eligibility → transaction (lock totals row → insert log → update totals) → commit → mirror meta → `hw_progression_xp_granted`. Badge insert and badge XP happen in one transaction. Badge XP is `lifetime` class and is never cut by the daily cap.

## Tiers
Wanderer: Kindling 0 → Pathfinder 1,000 → Hearthguest 3,000 → Lorebound 7,000 → Chronicle Keeper 15,000.
Emberwright: Ember Spark 0 → Rising Flame 1,000 → Established Hearth 3,000 → Hearthbound 7,000 → Legend of the Ember 15,000.

## Domain hooks (unification contract)
Emitters write authoritative stores first, then fire hooks. **Consumers must not re-detect the same action.** Gamification consumes only *qualified* events (see `gamification.md` §1.2).

| Hook | Emitter | Gamification use |
|---|---|---|
| `hw_tracking_chapter_completed` | Tracking1 | → `hw_gam_qualified_read()` check → `read_chapter`, `read_day`, streak, goal |
| `hw_reader_status_changed` | CoreSystems | `completed` → qualified completion check → `finish_story` |
| `hw_review_submitted` | CoreFoundation | qualified review → `review`, goal |
| `hw_community_after_reply` | Community | qualified post → `community_post`, goal |
| `hw_chapter_comment_created` | ChapterDiscussion | qualified comment → `chapter_comment`, goal |
| `transition_post_status` (chapter) | WP core | qualified publish → `chapter_publish`, goal, streak day; unpublish < 24 h → reversal |
| `hw_story_manager_words_saved` (NEW) | StoryManager | writing goal / write streak |
| `hw_arena_submission_published` / prompt close | ArenaProgress | `prompt_submit`; at close: votes, placements, prompt streak |
| `hw_content_removed` (NEW) | Moderation | reversal by `source_type/source_id` |
| `hw_progression_xp_granted` | Progression | Activity cache bust, Wisps milestone grants (no drip) |
| `hw_progression_badge_awarded` | Progression | Notification, cosmetic earn rules, Wisps tier grant |
| `hw_community_after_react`, `hw_chapter_comment_voted`, `hw_chapter_liked` | — | *(none)* |

## Read-only surfaces
Profile, Studio sidebar, nav title and Home read the totals, badges and streaks tables only. **No `*_recalc()` on render.** Badges are evaluated on write hooks and by the nightly cron `hw_gam_nightly`.

## Progressive disclosure
The Paths UI unlocks after **3 qualified reads**, any story with a published chapter, or `hw_rpg_opt_in` (AJAX `hw_progression_opt_in`).

## Goals (self view): "Daily goals" / "Weekly goals"
Daily: Read a chapter · Comment on a chapter · Post in community · Write today (authors).
Weekly: Finish a story · Leave a review · Publish a chapter · Weekly Prompt · Follow a story.
State is read from the ledger (`reason=goal_{id}`, `ref={period_key}`), in the user's timezone.

## Streaks
Reading (qualified-read days), Writing (daily word goal or qualified publish), Weekly Prompt (consecutive scheduled prompts). The current value is computed on read, so it decays to 0 after a missed day unless a freeze covers it. Freezes are earned (1 per 7 real days) or bought, with at most 2 banked. The Weekly Prompt streak has no freezes. The default daily writing goal is **500 words** (100–5,000).

## Profile surface
- Progress tab: path seal opens the control modal (gated until Paths unlock). Reader display mode = Wanderer; author display mode = Emberwright.
- Path modal: rank ladder plus in-progress / unlocked / locked badge lanes.
- Daily/Weekly goals, daily XP meter and Commons Trust stay in the Progress aside (self view). Other users see the tier title only, and only if `hw_profile_show_progression_title` is not `0`.
- UI copy: titles only (no blurbs).

## Admin / repair
`wp hw gam …` (ledger, rebuild, reverse, badge grant/revoke, reset-user, flags, audit, migrate-v3). Tools → Gamification screen. Legacy `tools/hw-snapshot-progression-state.php` remains for snapshots. `--reconcile` behavior backfill is **retired** after v3 (replaced by `rebuild`).

## Retired (v3)
`hw_progression_calling_xp_amount()` + `hw_progression_calling_verb_map()` dampening (jobs pay Wisps). The legacy `hw_author_milestones_json` evaluator. The `hw_cosmetic_chapters_complete` counter. Meta `hw_author_streak_days` (now `hw_author_publish_weeks`, lifetime). Login- and Home-visit streak touches. The Wisps drip per XP grant.

Mockups: `tools/archive/progression-mockups/`, `tools/archive/design-kit-mockups/`.
