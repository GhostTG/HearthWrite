# Weekly Prompt

First-class weekly writing contest on HearthWrite. Submissions are **prompt-native** (title + body in custom tables), not Story/Chapter CPTs.

**Naming:** The product surface is **Weekly Prompt** (hub page, nav item **Weekly Prompts**, admin CPT). Do not call this feature "Writing Arena" in copy or docs — that name is reserved for the separate Creators landing at `/creators/`. Technical IDs still use the legacy `hw_arena_*` / `writing-arena` prefix for continuity (functions, AJAX, URL slug, CSS classes, shortcodes).

## Surfaces

| Surface | Path / entry |
|---------|----------------|
| Hub | `/writing-arena/` — shortcode `[hearthwrite_writing_arena]` (alias `[hearthwrite_weekly_prompt]`) |
| Write | `/writing-arena/?hw_arena_view=write` |
| Leaderboard | `/writing-arena/?hw_arena_view=leaderboard` (`hw_arena_lb=alltime` optional) |
| Entry reader | `/writing-arena/?hw_arena_view=entry&hw_arena_entry={id}` |
| Archive week | `/writing-arena/?hw_arena_view=archive&hw_arena_prompt={id}` |
| Nav | Global nav **Weekly Prompts** (slug key still `contests`) |
| Homepage | Card from `hw_arena_get_homepage_card()` (transient `hw_arena_home_card_v4`). Body is the prompt post’s excerpt, or its content if the excerpt is empty: tags and shortcodes stripped, whitespace collapsed, trimmed to 60 words (`hw_arena_card_body`). H3 shows that text on the Weekly Prompt card and links **View prompt** to the arena hub while a prompt is active (`has_active` → `url`), and to that prompt’s arena archive (`prompt_url`) when the latest one is closed. The H3 card does not render a Submit button. Submit stays on the arena write view, and only while a prompt is active. |
| Profile | Weekly Prompt strip (streak / responses / votes / best streak) when the user has activity |
| Guidebook | Article slug `weekly-prompt` (Commons) — refreshed with guidebook seed v13 |
| Admin | CPT **Weekly Prompts** (`hw_weekly_prompt`) · **Submissions** queue · **Settings** |

## Lifecycle

Statuses on prompt meta `hw_prompt_status`: `draft` → `scheduled` → `active` → `closed` → `archived`.

- Cron: `hw_arena_hourly_tick` activates due schedules (ordered by `hw_prompt_starts_at`; skips already-expired schedules), closes expired actives, archives aged closed.
- Only **one** `active` prompt at a time (`hw_arena_activate_prompt` closes others).
- On activate: `hw_arena_notify_prompt_live()` in-app notifies prior publishers + community-digest / `hw_arena_prompt_alerts` opt-ins (capped; once per prompt).
- On close: leaderboard JSON → `hw_prompt_leaderboard_json`, placement XP/badges (when points enabled), feature top 3.

## Contest integrity (Wave 1)

- **Frozen publish:** once `status=published`, title/body cannot be edited (save draft / resubmit rejected).
- **Vote budget:** `votes_per_user_per_prompt` (default **5**); unvoting frees a slot. `0` = unlimited.
- **Submit to vote:** `require_published_to_vote` (default **false**) — optional gate; leave off so readers can vote without writing.

## Entry comments

Published entries get a **comments thread** on the entry reader, reusing the community reply/vote/react stack:

- Scope: `hw_community_topics.scope_type = prompt_entry`, `scope_id = hw_prompt_submissions.id`
- Canonical topic auto-created on publish (`hw_arena_ensure_entry_discussion_topic`)
- UI: comments-only panel under the entry (no multi-topic board / create-topic composer)
- AJAX: existing `hw_community_create_reply` / vote / react / report with `hw_story_nonce`
- Contest votes stay on `hw_arena_vote` — separate from community upvotes
- Entry author can moderate the thread (`hw_community_can_moderate` for `prompt_entry`)

## Ops / moderation (Wave 2)

- DB **`1.1.0`:** UNIQUE(`user_id`,`prompt_id`) on submissions; `hw_prompt_reports` table.
- Admin **Submissions** queue: hide / restore / feature; open reports → hide+resolve or dismiss.
- Front **Report** on entry reader (`hw_arena_report`).
- Publish gates: excess links + near-duplicate body check.
- Prompt metabox uses `datetime-local`; **Settings** page edits `hw_arena_config`.
- `hw_prompt_points_enabled` honored for XP grants (badges/placements still evaluate).

## Habit loop (Wave 3)

- Profile Weekly Prompt strip wired to `hw_arena_user_progress_summary()`.
- Hub: response sort (`votes` / `recent`), pagination, Guidebook tips — **soft-nav** (no full reload) via `hw_arena_fragment`.
- Section tabs (Hub / Write / Leaderboard / Archive), archive weeks, and entry deep-links soft-navigate in-page; History API keeps URLs shareable.
- Sidebar: compact **Your Weekly Prompts** stats panel; **Leaderboard** (This week + All time tabs) above Past prompts.
- Write: draft autosave (~2.2s), inline status errors (no `alert()` for save/submit/word range).
- Leaderboard: AJAX refresh on vote + ~45s poll while the card is present.

## Tables

Prefix via `hw_table_name()`:

- `hw_prompt_submissions` — draft/published/hidden entries; UNIQUE(`user_id`,`prompt_id`)
- `hw_prompt_votes` — UNIQUE(`submission_id`,`user_id`), logged-in only
- `hw_prompt_event_log` — idempotent awards UNIQUE(user, event_key, ref_key)
- `hw_prompt_reports` — open/resolved/dismissed entry reports

## AJAX (`hw_arena_nonce`)

| Action | Auth | Notes |
|--------|------|-------|
| `hw_arena_save_draft` | logged-in | rate `arena_save_draft`; fails if entry frozen |
| `hw_arena_submit` | logged-in | word limits + spam checks; redirects to entry URL |
| `hw_arena_vote` | logged-in | no self-vote; budget; active window |
| `hw_arena_fragment` | public | Soft-nav HTML body for tabs / sort / archive / entry (`view`, `sort`, `page`, `prompt_id`, `entry_id`) |
| `hw_arena_leaderboard` | public | `scope=week` (active prompt entries) or `scope=alltime` (writers by total votes received); transient-cached |
| `hw_arena_report` | logged-in | rate `arena_report` |
| `hw_arena_admin_mod` | `edit_posts` | hide / unhide / feature / resolve reports |

## Progression

Reader-track XP via `hw_progression_grant_xp` (reasons `arena_submit`, `arena_vote_cast`, `arena_votes_received`, `arena_placement`, `arena_streak`) when the prompt has **points enabled**.

Badge families: `reader_prompts`, `reader_prompt_votes`, `reader_prompt_streak`, `reader_prompt_place`.

User meta streaks: `hw_prompt_streak_current`, `hw_prompt_streak_longest`, `hw_prompt_streak_last_week_key`.

Config option: `hw_arena_config` (JSON merge over defaults in `hw_arena_default_config()`), editable under Weekly Prompts → Settings.

**Quest Board:** Competition-adjacent Callings may **point** at the active Weekly Prompt; the board does not run contests or Weekly Prompt votes. See [`quest-board-system.md`](quest-board-system.md).

## Modules

Always loaded: `HearthWriteArena.php` (CPT, tables, cron, `hw_arena_url`), `HearthWriteArenaData.php` (homepage card, submissions, votes, leaderboard), `HearthWriteArenaProgress.php` (XP, notify, profile/nav summary).

Lazy-loaded:

| File | When |
|------|------|
| `HearthWriteArenaRender.php` | Weekly Prompt hub (`/writing-arena/`, also `weekly-prompt` slug) and pages with `[hearthwrite_writing_arena]` / `[hearthwrite_weekly_prompt]` |
| `HearthWriteArenaAjax.php` | Hub page + `hw_arena_*` admin-ajax |
| `HearthWriteArenaAdmin.php` | wp-admin screens (not `admin-ajax.php`) |

Front CSS/JS: `CSS/HearthWriteArena.css`, `JS/HearthWriteArena.js` (enqueued by the shortcode).

**Visual:** Hub uses warm ivory editorial via `--hw-fe-*` ([`HearthWriteFrontendTokens.css`](../wp-content/themes/kadence-child/CSS/HearthWriteFrontendTokens.css)), same pack as global nav / React discovery. Layout uses the cinematic stage ladder (`--hw-stage-content`, `--hw-stage-pad`).

**Phone (≤720, P-PROMPT-HUB):** Compact “Weekly Prompt” chrome + sticky Hub/Write/Leaderboard/Archive pills (≥44px). The **invitation card is the first-screen composition** (theme/week, prompt title H2, body, meta chips, primary CTA ≥48px) with the constructed hourglass as in-card object art. **Your week** streak strip sits under the invite; Rules / Leaderboard / Past become collapsible sheets. Responses stay a dense vertical letter stack with Vote thumb-first and Top votes/Newest on one row. Write collapses the duplicate prompt hero into a sticky chip and docks Save/Submit above `--hw-phone-tab-h`. Empty active week keeps the invite shell plus a soft archive teaser.

**Batch J (2026-10):** Write no longer repeats the prompt title — the hero shows the plain “Weekly Prompt” title band on every tab, and the phone sticky chip carries the prompt **body** only (kicker + body + deadline). The phone hourglass is a small top-right background prop (absolute, z 0, behind the title/lede, which clear it). Desktop Write keeps the prompt title once, in the panel prompt block.

**Desktop (≥721):** Cinematic right-anchored hourglass on `.hw-arena__hero` (invite art hidden); 2-column main + aside unchanged in spirit (sheet chrome collapses to static panels). Sand phase: mid-week while more than a day remains, last-day sand otherwise (`hw_arena_render_header_hourglass()`).

Draft SVG art comps are not live. The design-kit mockup notes that used to live beside the theme were removed from the tree; recover them from git history if needed ([`assets/design-kit-v2/mockups/README.md`](../wp-content/themes/kadence-child/assets/design-kit-v2/mockups/README.md)).

## Smoke / seed

```bash
C:\xampp\php\php.exe infra\bin\hw-arena-smoke.php
C:\xampp\php\php.exe infra\bin\hw-arena-seed-prompt.php
```

Guidebook refresh (Weekly Prompt article): visit Guidebook as admin after `hw_guidebook_seeded_v7`, or clear that option and load Guidebook.

## Growth Phase 2 (Wave 4 — not shipped)

Multi-season contests, guest voting, promote entry → Story/Chapter, email fanout, Studio analytics panel.

## Overhaul waves

See git history / prior wave notes in this file’s changelog if needed. Product name is **Weekly Prompt**; keep `hw_arena_*` internals stable.
