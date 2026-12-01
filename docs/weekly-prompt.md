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
| Homepage | Card from `hw_arena_get_homepage_card()` (transient `hw_arena_home_card_v5`). Body is the prompt post’s excerpt, or its content if the excerpt is empty: tags and shortcodes stripped, whitespace collapsed, trimmed to 60 words (`hw_arena_card_body`). Active cards include theme, countdown (`time_remaining`), and `participants` (submission count). Closed/archive cards still expose real theme + submission count, with `time_remaining` = **Past prompt** (no invented countdown). Cinematic Home places the prompt in the left column of `.cin-split` (~1/3) under a shared **Weekly prompt** title: solid card (`--h3-prompt-band` → `--hw-rp-accent`, locked terracotta `#b85c3a` in dark) with those chips when present, title, body, **Write to this prompt** / **View prompt** (no hourglass). Right column is dense Latest updates (Following/All). Submit still happens only on the arena write view. |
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

Amounts, gates and caps live in [`gamification.md`](gamification.md) §2.2. Awards go through `hw_gam_award()` when the prompt has **points enabled**:

| Reason | Track | When |
|---|---|---|
| `prompt_submit` | Emberwright (moved from Wanderer, decided D4) | Entry published (≥ `min_words`) |
| `prompt_vote` | Wanderer | At close, for each vote still active (≤ vote budget); voter must be eligible |
| `prompt_votes_received` | Emberwright | At close, per 5 **eligible** votes |
| `prompt_placement` | Emberwright | At close; prompt needs ≥ 5 published entries and ≥ 5 eligible voters |
| `prompt_streak` | Emberwright | Streak 3 / 10 / 25 |

**Eligible voter:** account ≥ 7 days, verified email, ≥ 1 qualified read, not the entry author, no block either way. Toggling a vote never pays XP; only votes active at close count.

**Streak:** consecutive **scheduled prompts** (ordered by `hw_prompt_starts_at`), not ISO weeks. A week with no prompt never breaks a streak. Stored in `hw_streaks` (`kind=prompt`); the old meta `hw_prompt_streak_*` is seeded at migration and then retired.

Badge families: `author_prompts`, `author_prompt_votes`, `author_prompt_streak`, `author_prompt_place` (renamed from `reader_prompt*` with the track move). Existing rows are migrated, not duplicated.

Reversal: a disqualified or hidden entry reverses `prompt_submit` and removes it from close-time awards.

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

Front CSS/JS: Vite island `weekly-prompt` (shared H3 kit + `frontend/src/sections/weekly-prompt/weekly-prompt.css`), plus slim `CSS/HearthWriteArena.css` for write/entry/archive/leaderboard-tab chrome, and `JS/HearthWriteArena.js` (enqueued by the shortcode). Palette boot: `hw_reader_palette_boot('hw-h3-home', …)` so D1/S1 tokens resolve via `hw:sitePalette`. Body class `hw-arena-page`: island CSS paints `html`/`body` with `--h3-bg` and clears Kadence `#wrapper` / `.content-bg` (and siblings) to transparent so the D1 Espresso / S1 page canvas shows through — same contract as Home/Explore H3.

**Visual (mockup B, no hourglass):** Hub is an H3 page (`.hw-h3.wp2`) — title + Hub/Write/Leaderboard/Archive seg (active pill via shared `.seg ….on`), tall `.pband` invitation, Responses as a **one-post-per-row list** (rank tab | title + Featured + byline + 3-line excerpt + CapStats | Vote/Read). CapStats uses shared glyphs: votes/`stat-votes` (Vote-pill up-arrow, not rating), words/`stat-chapters`, and comments/`stat-comments` only when a real reply count exists; zeros omitted. Sidebar cards (Your week = three bordered number tiles + vote pips, Leaderboard ranked rows, What counts, Past prompts). No hourglass prop, no drawers, no lede under the page title. Soft-nav + vote AJAX unchanged (`hw_arena_fragment`, `hw_arena_vote`).

**Phone (≤720):** Same composition reordered (invite → Your week → Responses → Leaderboard → rules → past). Seg tabs stretch full width. Response rows keep rank + body; Vote/Read wrap under the body. Write still collapses the duplicate prompt into a sticky chip and docks Save/Submit above `--hw-phone-tab-h`.

**Desktop (≥721):** Two columns (main + sticky 380px aside); response grid is 3-up (2-up ≤1180). Shared H3 tokens only (`--h3-*` / `--hw-*`); no page-local hex.

Approved reference: Tre mockup B (`wp2b-nohg`) — one post per row, hourglass removed.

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
