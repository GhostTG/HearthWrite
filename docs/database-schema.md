# Hearthwrite custom database architecture

Engineering reference for **first-party MySQL tables** created by the Hearthwrite child theme (and how they relate to **post meta**, **Pods**, and **high-volume read paths**). All physical table names use the WordPress prefix: `{wp_prefix}{suffix}` (e.g. `wp_hw_tracking_marks`).

**Primary sources**

| Area | File |
|------|------|
| Scalable interactions, votes, likes, reader lists | [`HearthWriteCoreSystems.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCoreSystems.php) |
| Chapter read tracking | [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php) |
| Chapter discussion | [`HearthWriteChapterDiscussion.php`](../wp-content/themes/kadence-child/PHP/HearthWriteChapterDiscussion.php) |

Related narrative docs: [`tracking-system.md`](tracking-system.md), [`interaction-system.md`](interaction-system.md), [`discovery-ranking.md`](discovery-ranking.md).

---

## Data ownership philosophy

1. **Facts in tables:** Per-reader facts that must scale (follows, list membership, review votes, chapter likes, tracking marks, session rows) live in **custom tables** with explicit uniqueness constraints.
2. **Rollups in post meta:** Counts, rates, and discovery scores on `story` / `chapter` (and sometimes on `story_interaction` review posts) are **denormalized** for fast reads and ranking—updated incrementally when tables change or when tracking handlers run.
3. **Pods / CPT as documents:** Many “interaction records” still exist as **`story_interaction`** posts (e.g. published reviews) with Pods-style meta; the **`hw_reader_interactions`** table stores the **scalable pointer** (`interaction_post_id`) plus enough data to count and dedupe without loading posts.
4. **Incremental updates:** Prefer **upserts** (`ON DUPLICATE KEY UPDATE`), **`INSERT IGNORE`** (marks), and **bounded recount jobs** over full-table rescans on every request.

---

## Incremental update philosophy

| Pattern | Where | Why |
|---------|--------|-----|
| `INSERT IGNORE` | `hw_tracking_marks` | Idempotent “first time only” facts per reader. |
| `ON DUPLICATE KEY UPDATE` | `hw_reader_interactions`, `hw_review_votes` | One row per logical key; value changes flip in place. |
| `INSERT` + rolling `COUNT(*)` | `hw_tracking_events` + meta refresh | Append event, then recompute 7d counters into story meta. |
| `UPDATE` current session row | `hw_tracking_sessions` | Single active session row mutated per ping. |
| Recount from table → meta | `hw_recount_review_votes_from_table`, `hw_recount_chapter_likes_from_table`, `hw_chapter_discussion_recount_comment_votes` | Repair / consistency; O(children) not full site. |

---

## Table inventory (Hearthwrite-owned)

| Suffix | Role |
|--------|------|
| `hw_tracking_marks` | Idempotent reader “marks” (retention, uniques, bounces, …). |
| `hw_tracking_state` | Per reader × chapter engagement state (dwell, milestones, bounce flag). |
| `hw_tracking_sessions` | Reader session stats per `session_id` (chapters opened, seconds). |
| `hw_tracking_events` | Append-only opens/completions + follow/review event stream. |
| `hw_reader_interactions` | Scalable story interactions (follow, favorite, reader_status, …). |
| `hw_review_votes` | Up/down votes on **review** posts (`story_interaction` type `review`). |
| `hw_chapter_likes` | Per reader heart/like on a **chapter**. |
| `hw_reader_lists` | Custom shelf headers per reader. |
| `hw_reader_list_items` | Story membership in a list. |
| `hw_chapter_comments` | Threaded chapter discussion comments. |
| `hw_chapter_comment_votes` | Up/down per reader on a **comment**. |
| `hw_chapter_emoji_reactions` | One allowed emoji reaction per reader per chapter. |
| `hw_notifications` | In-app notifications (e.g. follow → chapter publish fanout). |
| `hw_community_topics` | Story/genre community discussion topics (score / up / down / status / **tag**). |
| `hw_community_replies` | Replies under community topics (score / up / down / status). |
| `hw_community_votes` | Reddit-style up/down votes on topics/replies. |
| `hw_community_reactions` | Emoji reactions on topics/replies. |
| `hw_community_reputation` | Per-user **per-community** reputation rows (`user_id` + `scope_type` + `scope_id`). Profile total is user meta `hw_community_reputation` (sum). |
| `hw_community_reports` | User reports on topics/replies (`status`: open/…). |
| `hw_community_members` | Community membership (`scope_type` + `scope_id` + `user_id`). |
| `hw_user_badges` | Dual-track RPG badge awards (`user_id`, `track`, `family`, `tier`). See [`progression-system.md`](progression-system.md). |
| `hw_progression_log` | Idempotent XP grant log (`user_id`, `track`, `amount`, `reason`, `ref_key`). |
| `hw_prompt_submissions` | Weekly Prompt responses (draft/published/hidden) per weekly prompt — UNIQUE(`user_id`,`prompt_id`). |
| `hw_prompt_votes` | Logged-in votes on Weekly Prompt submissions — UNIQUE(`submission_id`,`user_id`). |
| `hw_prompt_event_log` | Idempotent Arena award keys (submit/vote/placement/streak). |
| `hw_prompt_reports` | Weekly Prompt entry reports (open / resolved / dismissed). |
| `hw_trust_reports` | Stolen-work reports on stories (evidence URL, notes, status). |

---

## Global conventions

- **`reader_key`:** Stable string, typically `user_{id}` or `guest_{uuid}` (see `hw_current_user_or_guest_key()` / `hw_tracking_reader_key()`).
- **`story_id` / `chapter_id`:** WordPress post IDs; FKs are **logical** (not declared in SQL).
- **Install gates:** Tables are created via `dbDelta` on `init` when version options mismatch (see [Important options](#important-options-and-transients)).

---

## `hw_tracking_marks`

### Purpose

Stores **deduplicated boolean facts** per reader: first chapter open, retention bucket reached, bounce counted, etc. **`hw_tracking_mark()`** uses `INSERT IGNORE` so the same logical event never double-increments counters.

### Important columns

| Column | Notes |
|--------|--------|
| `story_id`, `chapter_id` | Either may be 0 depending on `mark_type`. |
| `reader_key` | Reader identity. |
| `mark_type` | Sanitized key naming the fact (e.g. retention / unique / bounce buckets). |
| `created_at` | First-seen timestamp. |

### Relationships

- **Story / chapter posts:** Targets of aggregation; marks do not store counts themselves.
- **Post meta:** Successful inserts trigger `hw_tracking_inc()` on the appropriate post meta counters.

### Unique keys / indexes

- **UNIQUE** `uniq_mark` **`(mark_type, story_id, chapter_id, reader_key)`**
- **KEY** `idx_story_mark` `(story_id, mark_type, created_at)`
- **KEY** `idx_chapter_mark` `(chapter_id, mark_type, created_at)`
- **KEY** `idx_story_reader` `(story_id, reader_key)`

### Write patterns

- **Insert-only** (`INSERT IGNORE`).
- No updates; “truth” is existence of row.

### Aggregation behavior

- Drives **incremental** integer meta (`hw_retention_chapter_*_count`, `hw_chapter_unique_reader_count`, bounce counts, …).

### Retention / scaling

- **Grows with** readers × relevant mark types × chapters (for chapter-scoped marks).
- **No automatic purge** in core code—long-term archival would be an operational add-on.
- Indexes support **per-story** sweeps; avoid unscoped table scans.

### Install / version

- Created in `hw_tracking_install_tables()` when `hw_tracking_storage_version` ≠ `1.0.0`.

---

## `hw_tracking_state`

### Purpose

**Per reader × chapter** engagement row: when the chapter was opened, active seconds, highest scroll milestone, completion, bounce counted, return flags, last read/completion timestamps.

### Important columns

| Column | Notes |
|--------|--------|
| `story_id`, `chapter_id`, `reader_key` | Composite logical key. |
| `opened_at`, `last_opened_at` | First / last open times. |
| `active_seconds` | Accumulated dwell from time pings. |
| `milestone_reached` | Highest scroll milestone (25–90). |
| `completed` | Chapter completed flag. |
| `bounce_counted` | Prevents double bounce attribution. |
| `return_24h`, `return_3d`, `return_7d` | Return window flags. |
| `updated_at` | Last mutation. |

### Relationships

- **`chapter_progress` interaction (Pods):** Open/time/milestone/complete paths use `hw_get_reader_progress_interaction()` for meta like `hw_current_session_id`; state table mirrors granular per-chapter behavior.
- **Bounce:** `hw_tracking_refresh_bounce()` reads all state rows for a reader on a story.

### Unique keys / indexes

- **UNIQUE** `uniq_state` **`(story_id, chapter_id, reader_key)`**
- Keys on story/reader/chapter/updated_at (see install SQL).

### Write patterns

- **`hw_tracking_state_upsert()`** — insert row or update by `id`.
- Bounce workflow may update **multiple** chapter rows for one reader.

### Aggregation behavior

- Feeds **bounce rates** on chapter/story meta when bounce marks succeed.
- Supports **return** and **engagement** subsystems linked from tracking handlers.

### Retention / scaling

- **Upper bound ~** unique (story, chapter, reader) triples that have ever had state—can grow large on popular stories.
- Consider **partitioning/archival** only under extreme scale (not implemented).

---

## `hw_tracking_sessions`

### Purpose

Tracks **logical reading sessions** (`session_id` from client storage or server-generated). Accumulates `chapters_opened` and `seconds_spent` per session row; rolls **story-level** meta averages (`hw_avg_chapters_per_session`, `hw_avg_session_seconds`, `hw_total_sessions`).

### Important columns

| Column | Notes |
|--------|--------|
| `story_id`, `reader_key`, `session_id` | Unique composite. |
| `started_at`, `last_activity_at` | Session boundaries. |
| `chapters_opened`, `seconds_spent` | Counters within session. |

### Relationships

- **`chapter_progress` post meta:** `hw_current_session_id`, `hw_last_session_activity_at`, `hw_session_started_at` updated alongside this table.

### Unique keys / indexes

- **UNIQUE** `uniq_session` **`(story_id, reader_key, session_id)`**
- **KEY** `idx_story_activity` `(story_id, last_activity_at)`
- **KEY** `idx_reader_activity` `(reader_key, last_activity_at)`

### Write patterns

- **Read row** → if idle &gt; `HW_TRACKING_SESSION_TIMEOUT` (1800s), **new** `session_id` inserted (additional row).
- **UPDATE** same row for ongoing activity.

### Aggregation behavior

- Increments story meta totals and recomputes **averages** after changes.

### Retention / scaling

- **Many rows** over time (new session after timeout). No TTL purge in code.
- **Hot story** ⇒ many session rows; index on `(story_id, last_activity_at)` supports pruning strategies if added later.

---

## `hw_tracking_events`

### Purpose

**Append-only** event log at story scope: chapter **opens** and **completions** (and **follow** / **review** via `hw_tracking_record_recent_story_event`). Used for **rolling 7-day** counts and follow/review frequency meta.

### Important columns

| Column | Notes |
|--------|--------|
| `story_id`, `chapter_id` | Chapter id often 0 for story-level events. |
| `reader_key` | Who triggered the event. |
| `event_type` | e.g. `open`, `completion`, `follow`, `review`. |
| `event_value` | Integer payload (often 0). |
| `session_id` | Optional association. |
| `created_at` | Event time. |

### Relationships

- **Post meta:** `hw_recent_open_count_7d`, `hw_recent_unique_reader_count_7d`, `hw_recent_completion_count_7d`, `hw_recent_{event}_count_{24h|3d|7d}` updated after inserts.
- **Discovery:** Feeds `hw_tracking_recalc_discovery()` inputs (recent activity).

### Unique keys / indexes

- **PRIMARY KEY** `id`
- **KEY** `idx_story_event_time` `(story_id, event_type, created_at)` — supports rolling windows.
- **KEY** `idx_chapter_event_time`, `idx_story_reader_time`

### Write patterns

- **`INSERT`** (no dedupe)—each qualifying open/completion adds a row.
- Follow/review path inserts then **COUNT(*)** for 24h/3d/7d windows.

### Aggregation behavior

- **Windowed aggregation** via SQL `DATE_SUB` queries on write path (not deferred batch).

### Retention / scaling

- **Highest growth table** risk: every open/completion creates rows.
- **No retention policy** in application code—operational DB maintenance (partition, archive, TTL) may be required at large scale.
- Indexes align with time-scoped queries per `story_id`.

### Install / version

- Same tracking install as marks/state/sessions.

---

## `hw_reader_interactions`

### Purpose

**Scalable replacement** for counting/deduping story interactions that were historically `story_interaction` CPT rows. One row per **`(story_id, reader_key, interaction_type)`**.

### Important columns

| Column | Notes |
|--------|--------|
| `interaction_type` | e.g. `follow`, `favorite`, `reader_status`, … |
| `interaction_value` | e.g. shelf name for `reader_status`. |
| `interaction_post_id` | Optional link to legacy CPT id. |
| `user_id` | Logged-in user when written. |
| `created_at`, `updated_at` | Timestamps. |

### Relationships

- **`story` post meta:** Aggregates like `follow_count`, `favorite_count`, reader status buckets—recomputed from table + legacy repair paths.
- **`story_interaction` CPT:** Backfill (`hw_backfill_scalable_storage_once`) copies rows from published interaction posts; `hw_find_interaction` reads table first, falls back to WP_Query.

### Unique keys / indexes

- **UNIQUE** `uniq_story_reader_type` **`(story_id, reader_key, interaction_type)`**
- **KEY** `idx_story_type`, `idx_story_reader`, `idx_created`

### Write patterns

- **`hw_db_upsert_interaction`** — `INSERT … ON DUPLICATE KEY UPDATE` for value / post id / user id.

### Aggregation behavior

- **`hw_db_count_interactions`** for meta rollups.
- **Dedupe tooling:** `hw_dedupe_follow_interactions`, `hw_dedupe_interaction_rows_by_type` remove extra rows violating unique semantics.

### Retention / scaling

- **Bounded** by unique (story × reader × type)—much smaller than event logs.
- Safe index use for per-story maintenance.

### Install / version

- `hw_install_scalable_tables()` when `hw_scalable_storage_version` ≠ `HW_CORE`’s `HW_SCALABLE_STORAGE_VERSION`.
- **`hw_scalable_storage_backfilled`** option gates one-time CPT → table migration.

---

## `hw_review_votes`

### Purpose

Stores **per reader** vote on a **review** (the review is a `story_interaction` post; `review_id` = post ID).

### Important columns

| Column | Notes |
|--------|--------|
| `review_id` | Target post ID. |
| `reader_key` | Voter. |
| `vote_value` | Typically **1** / **-1** (up/down). |
| `user_id`, `created_at`, `updated_at` | Audit + upsert. |

### Relationships

- **Review post meta:** `hw_review_upvote_count`, `hw_review_downvote_count`, `hw_review_net_score` via `hw_recount_review_votes_from_table()`.

### Unique keys / indexes

- **UNIQUE** `uniq_review_reader` **`(review_id, reader_key)`**
- **KEY** `idx_review_vote` `(review_id, vote_value)`
- **KEY** `idx_created`

### Write patterns

- **`hw_db_set_review_vote`** — `ON DUPLICATE KEY UPDATE` to change vote.
- **`hw_db_delete_review_vote`** for explicit removal.

### Aggregation behavior

- Recount pushes aggregates to **review post meta** (not story meta).

### Retention / scaling

- Grows with reviews × voters; manageable with standard B-tree indexes on `review_id`.

---

## `hw_chapter_likes`

### Purpose

At most **one like per reader per chapter** (heart on chapter end).

### Important columns

| Column | Notes |
|--------|--------|
| `chapter_id`, `reader_key` | Unique pair. |
| `user_id`, `created_at`, `updated_at` | Audit. |

### Relationships

- **Chapter meta:** `hw_chapter_like_count` maintained on toggle and via `hw_recount_chapter_likes_from_table()`.

### Unique keys / indexes

- **UNIQUE** `uniq_chapter_reader` **`(chapter_id, reader_key)`**
- **KEY** `idx_chapter`, `idx_created`

### Write patterns

- **`INSERT IGNORE`** on like; **`DELETE`** on unlike.
- AJAX toggles also adjust meta incrementally.

### Aggregation behavior

- Count = `COUNT(*)` by `chapter_id` on recount.

### Retention / scaling

- Bounded by chapters × engaged readers; moderate size.

---

## `hw_reader_lists`

### Purpose

**Custom reader lists** (“shelves”): header row per list owned by a `reader_key`.

### Important columns

| Column | Notes |
|--------|--------|
| `reader_key` | Owner. |
| `label` | Display name. |
| `created_at`, `updated_at` | Lifecycle. |

### Relationships

- **`hw_reader_list_items`:** `list_id` → this table’s `id`.
- **`story` meta:** `hw_custom_list_add_count` incremented when a story is newly added to a list (toggle on).

### Unique keys / indexes

- **PRIMARY KEY** `id`
- **KEY** `idx_reader` `(reader_key)`
- **KEY** `idx_created`

### Write patterns

- **`INSERT`** on create; updates to label (if any) would use `wpdb->update` elsewhere.

### Aggregation behavior

- List payloads built with **JOIN**-less two-query pattern in `hw_get_user_custom_lists()`.

### Retention / scaling

- Per reader list count is low; **items** table dominates size.

### Note on legacy option helper

`hw_custom_lists_option_key()` exists for **md5(reader_key)** keyed options—the **active** implementation is **table-backed**; the option helper may be vestigial for migration/compatibility.

---

## `hw_reader_list_items`

### Purpose

**Membership** of stories in a custom list.

### Important columns

| Column | Notes |
|--------|--------|
| `list_id` | FK → `hw_reader_lists.id`. |
| `story_id` | Story in list. |
| `created_at` | Added time. |

### Relationships

- **Stories:** `story_id` references `post` ID.
- **Access control:** `hw_toggle_story_in_custom_list` verifies `list_id` belongs to current `reader_key`.

### Unique keys / indexes

- **UNIQUE** `uniq_list_story` **`(list_id, story_id)`**
- **KEY** `idx_story`, `idx_created`

### Write patterns

- **Toggle:** `DELETE` if exists else `INSERT`.
- No update-in-place needed.

### Aggregation behavior

- Returns sorted story id arrays for UI.

### Retention / scaling

- Grows with list usage; `story_id` index supports “which lists contain this story?” if queried.

---

## `hw_chapter_comments`

### Purpose

Threaded **discussion** on a chapter (distinct from WordPress `comments` core table).

### Important columns

| Column | Notes |
|--------|--------|
| `chapter_id`, `story_id` | Denormalized story for listing by story. |
| `user_id`, `reader_key` | Author identity. |
| `parent_id` | 0 = top-level. |
| `content` | `LONGTEXT`. |
| `up_count`, `down_count` | Denormalized tallies from vote table. |
| `status` | e.g. `approved`. |
| `created_at`, `updated_at` | Timestamps. |

### Relationships

- **`hw_chapter_comment_votes`:** `comment_id` → toggles counts via recount.
- **Fan profile:** Aggregates comments per reader for display scoring (see discussion module).

### Unique keys / indexes

- **KEY** `idx_chapter_created` `(chapter_id, created_at)`
- **KEY** `idx_story_created` `(story_id, created_at)`
- **KEY** `idx_parent`, `idx_user`, `idx_reader`

### Write patterns

- Insert on post; moderation could flip `status`.

### Aggregation behavior

- **`hw_chapter_discussion_recount_comment_votes`** updates `up_count` / `down_count` on this table.

### Retention / scaling

- **Content-heavy**; growth tied to community activity.
- Indexes favor **chapter** and **story** ordered reads.

### Install / version

- `hw_chapter_discussion_install_tables()` when `hw_chapter_discussion_db_v` ≠ `HW_CHAPTER_DISCUSSION_DB_VERSION`.

---

## `hw_chapter_comment_votes`

### Purpose

**Per reader** up/down vote on a **discussion comment** (not the same as `hw_review_votes`).

### Important columns

| Column | Notes |
|--------|--------|
| `comment_id`, `chapter_id` | Targets. |
| `reader_key`, `user_id` | Voter. |
| `vote` | **1** / **-1** style. |
| `created_at`, `updated_at` | Audit. |

### Relationships

- **`hw_chapter_comments`:** recount updates parent comment counts.

### Unique keys / indexes

- **UNIQUE** `uniq_comment_reader` **`(comment_id, reader_key)`** (prefix length 120 on key)
- **KEY** `idx_comment`, `idx_chapter`

### Write patterns

- Upsert-style updates expected from AJAX handlers (see discussion vote endpoints).

### Aggregation behavior

- **`hw_chapter_discussion_recount_comment_votes($comment_id)`** runs `COUNT(*)` by vote sign.

### Retention / scaling

- Grows with comments × voters; smaller than `hw_tracking_events` in typical deployments.

---

## `hw_chapter_emoji_reactions`

### Purpose

**One reaction emoji per reader per chapter** from an allow-list (`hw_chapter_discussion_allowed_emojis()`).

### Important columns

| Column | Notes |
|--------|--------|
| `chapter_id`, `story_id` | Denormalized. |
| `reader_key`, `user_id` | Who reacted. |
| `emoji` | Selected emoji string. |
| `created_at`, `updated_at` | Lifecycle. |

### Relationships

- **Payload aggregation:** `GROUP BY emoji` for counts; `reader_key` lookup for “mine”.

### Unique keys / indexes

- **UNIQUE** `uniq_chapter_reader` **`(chapter_id, reader_key)`**
- **KEY** `chapter_id`, `story_id`, `emoji`

### Write patterns

- **Same emoji again ⇒ delete row** (toggle off).
- **Different emoji ⇒ UPDATE** row.
- **No row ⇒ INSERT**.

### Aggregation behavior

- Counts derived from `COUNT(*) GROUP BY emoji` at read time.

### Retention / scaling

- Bounded by chapters × reacting readers (one row max per pair).

---

## Interaction between tables

```mermaid
flowchart TB
  subgraph tracking [Read path analytics]
    M[hw_tracking_marks]
    S[hw_tracking_state]
    SE[hw_tracking_sessions]
    E[hw_tracking_events]
  end
  subgraph social [Social / shelves]
    I[hw_reader_interactions]
    RV[hw_review_votes]
    CL[hw_chapter_likes]
    L[hw_reader_lists]
    LI[hw_reader_list_items]
  end
  subgraph discuss [Chapter discussion]
    CC[hw_chapter_comments]
    CV[hw_chapter_comment_votes]
    EM[hw_chapter_emoji_reactions]
  end
  PM[(post meta on story/chapter/review)]
  E --> PM
  M --> PM
  I --> PM
  RV --> PM
  CL --> PM
  CV --> CC
  L --> LI
```

- **Tracking** tables feed **story/chapter meta** and discovery (`hw_tracking_recalc_discovery`).
- **`hw_reader_interactions`** aligns with **Pods `story_interaction`** records for reviews and progress in some code paths.
- **Discussion** tables are self-contained except for **chapter/story** IDs and optional joins to **`hw_chapter_likes`** for fan scoring.

---

## Relationship to post meta

| Meta area | Source |
|-----------|--------|
| Read counts, retention, bounce, session totals | Tracking marks/state/sessions/events |
| `follow_count`, shelf counts, reader status | `hw_reader_interactions` (+ recount) |
| Review vote tallies | `hw_review_votes` |
| `hw_chapter_like_count` | `hw_chapter_likes` |
| Discovery scores (`hw_momentum_score`, …) | `hw_tracking_recalc_discovery` reading meta + events |
| Comment scores | `hw_chapter_comments` + `hw_chapter_comment_votes` |

**Philosophy:** Tables hold **row-level truth** for interactions; meta holds **precomputed scalars** for loops, shortcodes, and ranking snapshots.

---

## Relationship to Pods

Hearthwrite uses **Pods** (and custom post types) for rich content types:

- **`story`**, **`chapter`**, **`story_interaction`** CPTs carry editorial + commerce fields.
- **`chapter_progress`** and other interaction types may be represented as **`story_interaction`** posts with Pods meta (`last_read_chapter_id`, session fields, etc.).
- **Scalable tables** intentionally **mirror** a subset of that reality (`reader_key`, `story_id`) so listing pages do not require `WP_Query` over 10⁵ interaction posts.

**Pods-managed extended tables** (Pods’ own `wp_pods_*` structures) are **not** duplicated here—this document covers **Hearthwrite’s** `hw_*` tables only.

---

## Important options and transients

| Key | Type | Role |
|-----|------|------|
| `hw_scalable_storage_version` | option | Gates `hw_install_scalable_tables`. |
| `hw_scalable_storage_backfilled` | option | One-time CPT → table backfill done. |
| `hw_tracking_storage_version` | option | Gates tracking table install (`1.0.0`). |
| `hw_chapter_discussion_db_v` | option | Chapter discussion schema version. |
| `hw_follow_dedupe_v1_done` | option | Follow dedupe migration ran. |
| `hw_last_integrity_repair_result` | transient | Recent admin integrity repair output. |
| `hw_discovery_benchmarks` | transient | Site percentiles (see discovery doc). |
| `hw_ranking_site_benchmarks_v1` | option | Snapshot-written metric profiles. |

---

## Important write flows

| Flow | Tables touched | Meta / side effects |
|------|----------------|----------------------|
| Chapter open | marks, state, sessions, events | Open counts, uniques, recent 7d, bounce check, discovery |
| Scroll milestone | marks, state, sessions | Scroll counts, progression |
| Chapter complete | marks, state, sessions, events | Completions, recent 7d, discovery |
| Chapter time ping | state, sessions | Active seconds, averages |
| Follow / review event | events | `hw_recent_*` counts, discovery |
| Toggle follow/favorite/status | `hw_reader_interactions` | `follow_count`, etc. |
| Review vote | `hw_review_votes` | Review post vote meta |
| Chapter like | `hw_chapter_likes` | `hw_chapter_like_count` |
| Custom list toggle | `hw_reader_list_items` | optional `hw_custom_list_add_count` on story |
| Discussion comment / vote / emoji | comments / comment_votes / emoji | counts on comment row |
| Guest → user login | interactions, votes, likes, tracking\*, discussion\* | `hw_merge_reader_identity`; updates `reader_key` everywhere listed |

\* **`hw_tracking_events`** receives `UPDATE reader_key`; marks use `INSERT IGNORE` merge for guest→user.  
\* **Discussion:** `hw_chapter_comments` (UPDATE), `hw_chapter_comment_votes` / `hw_chapter_emoji_reactions` (upsert then delete guest rows).

---

## Reader identity merge (`hw_merge_reader_identity`)

On `wp_login`, guest cookie keys are merged into `user_{id}` keys for:

- `hw_reader_interactions`, `hw_review_votes`, `hw_chapter_likes`
- `hw_tracking_marks` (INSERT IGNORE copy), `hw_tracking_state` (GREATEST merge), `hw_tracking_sessions` (GREATEST merge)
- `hw_tracking_events` (bulk `UPDATE reader_key`)
- `hw_chapter_comments`, `hw_chapter_comment_votes`, `hw_chapter_emoji_reactions`
- Legacy `story_interaction` post meta `hw_reader_key`

Operators should understand **marks** may retain duplicate logical facts under old keys if merge semantics and mark uniqueness interact—`INSERT IGNORE` merge path is designed to **avoid** duplicate mark rows for the same composite key.

---

## Operational pitfalls (engineering)

1. **`hw_tracking_events` growth:** Plan archival or partitioning for high-traffic catalogs.
2. **Windowed aggregates on write:** Recent 7d meta uses **live COUNT** queries—already indexed per `story_id`, but spikes on viral stories still cost DB time.
3. **Guest merge coverage:** Discussion tables are included in `hw_merge_reader_identity` (2026-08-20). Re-verify if a stale WPCode Core paste is still active.

---

## Related documentation

- [`tracking-system.md`](tracking-system.md) — AJAX endpoints, marks, sessions.
- [`interaction-system.md`](interaction-system.md) — reader keys, interaction types, AJAX.
- [`discovery-ranking.md`](discovery-ranking.md) — how meta feeds ranking.

---

*Last reviewed against `HearthWriteCoreSystems.php`, `HearthWriteTracking1.php`, and `HearthWriteChapterDiscussion.php` install schemas and write helpers.*
