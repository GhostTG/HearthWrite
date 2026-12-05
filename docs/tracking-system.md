# Hearthwrite tracking system

Engineering reference for readership analytics, chapter completion, session metrics, and discovery scoring. Primary implementation lives in the child theme PHP file [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php). Story-page view increments are handled separately in [`HearthWriteCoreSystems.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCoreSystems.php).

---

## System purpose

1. **Attribute reads to a stable reader identity** (`reader_key`: logged-in `user_{id}` or cookie-backed `guest_{uuid}` via `hw_tracking_reader_key()`, delegating to `hw_current_user_or_guest_key()` when present).
2. **Record chapter-level engagement** opens, dwell time, scroll milestones (25% / 50% / 75% / 90%), and completion, backed by custom tables plus post meta aggregates.
3. **Maintain per-reader progress** on the `chapter_progress` interaction (Pods/interaction layer): last read chapter, timestamps, session id, total time.
4. **Roll up story-level metrics** unique readers, retention by chapter index, bounce, return windows, session averages, and recent 7-day activity for dashboards and hero UI.
5. **Feed discovery ranking** by updating derived scores (`hw_hidden_gem_score`, `hw_bingeability_score`, `hw_momentum_score`, etc.) through `hw_tracking_recalc_discovery()`.
6. **Support social/event signals** (follow, review) via `hw_tracking_events` and `hw_tracking_record_recent_story_event()` on the `hw_interaction_event` action.

---

## Tracking flow (high level)

```mermaid
flowchart LR
  subgraph client [Browser]
    A[Story page JS]
    B[Chapter inline tracking JS]
  end
  subgraph ajax [admin-ajax.php]
    V[hw_track_story_view]
    O[hw_track_chapter_open]
    M[hw_track_scroll_milestone]
    C[hw_complete_chapter]
    T[hw_track_chapter_time]
  end
  subgraph storage [Storage]
    TM[(hw_tracking_marks)]
    TS[(hw_tracking_state)]
    SE[(hw_tracking_sessions)]
    EV[(hw_tracking_events)]
    PM[Post meta on story/chapter]
    PI[chapter_progress interaction]
  end
  A --> V
  B --> O
  B --> M
  B --> C
  B --> T
  O --> TM
  O --> PM
  O --> PI
  M --> TM
  M --> PM
  C --> TM
  T --> PI
  T --> SE
  O --> SE
  V --> PM
```

- **Story views**: first-party totals and cookie-gated “unique” views + optional `view` interaction (Core Systems).
- **Chapter reads**: inline script on singular `chapter` posts posts opens, milestones, completions, and time deltas; server writes marks, state, sessions, and meta, then may call `hw_tracking_recalc_discovery()`.

---

## AJAX flow

All chapter endpoints verify `check_ajax_referer('hw_story_nonce', 'nonce')` and accept `story_id`, `chapter_id`, and usually `session_id` from the client.

| Action | Handler | Logged-in / guest |
|--------|---------|-------------------|
| `hw_track_story_view` | `hw_ajax_track_story_view()` (Core Systems) | `wp_ajax` + `wp_ajax_nopriv` |
| `hw_track_chapter_open` | `hw_ajax_track_chapter_open()` | both |
| `hw_track_scroll_milestone` | `hw_ajax_track_scroll_milestone()` | both |
| `hw_complete_chapter` | `hw_ajax_complete_chapter()` | both |
| `hw_track_chapter_time` | `hw_ajax_track_chapter_time()` | both |

**Typical POST fields (chapter tracking)**

- `action` — one of the above  
- `nonce` — `wp_create_nonce('hw_story_nonce')`  
- `chapter_id`, `story_id`  
- `session_id` — client-generated id (localStorage session), echoed to `hw_tracking_session()`  
- `milestone` — `25`, `50`, `75`, or `90` (milestone only)  
- `seconds` — `1–300` (time ping only)

**Story view POST** (Core Systems): `nonce`, `story_id`; `total_views` / `unique_views` post meta updated; optional `view` interaction and cookie `hw_viewed_story_{id}` for client-side uniqueness hint.

---

## Important PHP functions

### Schema and identity

| Function | Role |
|----------|------|
| `hw_tracking_install_tables()` | `dbDelta` for all `hw_*` tracking tables; gated by option `hw_tracking_storage_version` |
| `hw_tracking_table($suffix)` | Returns `$wpdb->prefix . $suffix` |
| `hw_tracking_reader_key()` | Canonical reader string for row keys and marks |
| `hw_chapter_get_story_id($chapter_id)` | Resolves story from chapter via `story` meta |
| `hw_get_reader_progress_interaction($story_id)` | Ensures/fetches `chapter_progress` interaction for session + meta updates |
| `hw_get_last_read_chapter_id()` / `hw_get_continue_reading_url()` | Reader-facing resume URLs |

### Marks and aggregations

| Function | Role |
|----------|------|
| `hw_tracking_mark($id, $map_key, $key, $ts)` | **INSERT IGNORE** into `hw_tracking_marks` for idempotent per-reader facts (`mark_type` + composite unique key) |
| `hw_tracking_unique()` | First-seen reader for chapter + story; increments `hw_chapter_unique_reader_count`, `hw_story_unique_reader_count`. **Skips the story author** (and filterable co-author keys) — no unique-reader marks for self-reads. |
| `hw_tracking_recount_story_unique_readers()` | Rebuilds story (and optionally chapter) unique meta from `hw_tracking_marks`, **excluding story-owner reader keys**; refreshes `hw_recent_unique_reader_count_7d`. Used after identity merge and to correct meta drift. |
| `hw_tracking_cleanup_self_readers()` | Idempotent, batched, version-gated (`hw_tracking_self_reader_cleanup_v`) removal of existing author self-reader unique marks, then recount. **Not** run on page load. WP-CLI: `wp hw tracking cleanup-self-readers [--dry-run] [--batch=100] [--force]`. |
| `hw_tracking_retention()` | Marks retention buckets for chapter order 1/2/3/5/10; updates `hw_retention_chapter_*_rate` |
| `hw_tracking_return()` | Marks 24h / 3d / 7d returns from prior `last_read_at` |
| `hw_tracking_milestone()` | Scroll milestone marks + `hw_scroll_*_count` / `hw_story_scroll_*_count` |
| `hw_tracking_complete()` | Completion marks, `hw_chapter_completion_count`, story completed reader count, `hw_tracking_recent(..., 'completion')` |
| `hw_tracking_refresh_bounce()` | After delay, flags bounce if low engagement (`HW_TRACKING_BOUNCE_DELAY`, low `active_seconds` / milestone / completed) |
| `hw_tracking_recent()` | Inserts `open` / `completion` rows into events and refreshes `hw_recent_*_7d` meta |
| `hw_tracking_session()` | Upserts `hw_tracking_sessions`, rolls idle timeout (`HW_TRACKING_SESSION_TIMEOUT`), updates `hw_avg_chapters_per_session`, `hw_avg_session_seconds` on story |

### Discovery and benchmarks

| Function | Role |
|----------|------|
| `hw_tracking_recalc_discovery($story_id)` | Recomputes discovery-related post meta scores from counts, rates, and benchmark transients |
| `hw_tracking_get_discovery_benchmarks()` / `hw_tracking_recompute_discovery_benchmarks()` | Site-wide percentile baselines in transient `hw_discovery_benchmarks` (hourly cron) |
| `hw_tracking_handle_interaction_event()` | Listens on `hw_interaction_event`; records filtered event types, triggers recalc |
| `hw_tracking_percentile()` | Numeric percentile helper for benchmarks |

### Debug / admin

| Function | Role |
|----------|------|
| `hw_tracking_debug_log()` | gated by `HW_TRACKING_DEBUG_REQUEST_LOGS` and filter `hw_tracking_debug_request_logs` |
| `[hw_story_tracking_debug]` | Shortcode dumping story meta for admins |

---

## Important database tables

Prefix: `{wp_prefix}` (e.g. `wp_hw_tracking_marks`).

### `hw_tracking_marks`

Idempotent “this reader did X once” facts.

- **Columns**: `story_id`, `chapter_id`, `reader_key`, `mark_type`, `created_at`
- **Unique**: `(mark_type, story_id, chapter_id, reader_key)` — duplicate inserts ignored
- **Examples of `mark_type`**: `hw_chapter_unique_reader_keys`, `hw_story_unique_reader_keys`, `hw_chapter_completed_reader_keys`, `hw_story_completed_reader_keys`, `hw_chapter_milestone_{25|50|75|90}_reader_keys`, retention keys, bounce keys, return keys (see `hw_tracking_mark()` call sites)

### `hw_tracking_state`

Per reader × story × **chapter** engagement row (analytics grain).

- Notable columns: `opened_at`, `last_opened_at`, `active_seconds`, `milestone_reached`, `completed`, `bounce_counted`, `last_read_at`, `last_completed_at`, `return_24h`, `return_3d`, `return_7d`, `updated_at`
- Indexes include **`idx_reader_completed` `(reader_key, completed)`** (schema gen 8 / tracking v1.3.0) for milestone signal queries.

### `hw_tracking_sessions`

Per reader × story × `session_id`: `started_at`, `last_activity_at`, `chapters_opened`, `seconds_spent`

### `hw_tracking_events`

Append-only events: `event_type` such as `open`, `completion`, plus discovery types (`follow`, `review`) when allowed by filter `hw_tracking_discovery_event_types`.

---

## Frontend behavior

### Story page (`HearthWriteStoryFrontendJS.js`)

On story hero / story root load, calls `post("hw_track_story_view")` with core nonce and `story_id` (Core Systems).

### Chapter singular pages (`hw_enqueue_chapter_tracking_script()` in Tracking1)

Registers empty handle `hw-chapter-tracking`, localizes `HearthwriteChapter` with `ajaxUrl`, `nonce`, `chapterId`, `storyId`, word count, and `autoCompleteDelaySeconds`, then injects **inline** script:

- **Session**: `localStorage` key `hw_story_session_{storyId}`; 30-minute inactivity rollover (aligns conceptually with `HW_TRACKING_SESSION_TIMEOUT`).
- **On load**: `hw_track_chapter_open` with `session_id`.
- **Scroll**: `requestAnimationFrame`-throttled; document scroll ratio drives milestones 25–90%; at 90%, also triggers `hw_complete_chapter` once.
- **Short chapters**: if `scrollHeight` is small (`hasMeaningfulScroll()`), auto-complete after `autoCompleteDelaySeconds` (derived from estimated read time × 0.7, min 10s).
- **Time**: every 5s while visible + focused, accumulates seconds; flushes to `hw_track_chapter_time` when pending ≥ 15s (also on `visibilitychange` hidden / `beforeunload`).

> **Note:** The streaming chapter reader (`HearthWriteChapterReader.js`) implements separate UI progress and **localStorage** bookmark behavior; server-side completion for streamed chapters still depends on this inline tracker **on initial chapter load** or any future parity if multi-chapter SPA tracking is added.

---

## Completion tracking behavior

1. **Scroll path**: Hitting 90% scroll fires `hw_track_scroll_milestone` with `milestone=90`, which calls `hw_tracking_complete()` when the milestone path says `mil>=90` inside milestone handler; `hw_ajax_complete_chapter` forces milestone 90 then `hw_tracking_complete()`.
2. **`hw_tracking_complete()`**: Sets interaction meta `last_completed_chapter_id`, `last_completed_at`; uses marks so each reader counts once per chapter/story for completion tallies; records `completion` recent event; syncs engineering engagement row via `hw_tracking_eng_complete()`.
3. **Hero progress**: `hw_hero_reader_completed_chapters_for_story()` counts distinct chapters in `hw_tracking_marks` where `mark_type = hw_chapter_completed_reader_keys` for the current reader, with fallback to legacy `completed_chapters` array on the progress interaction.

---

## Dependencies

- **WordPress**: `admin-ajax.php`, post meta, `dbDelta`, cookies, nonces.
- **HearthWrite core**: `hw_current_user_or_guest_key()`, `hw_get_or_create_interaction()`, `hw_find_interaction()`, `hw_create_interaction()`, chapter `story` meta, `chapter_progress` interaction type.
- **Guest → user merge**: `hw_merge_reader_identity()` in Core Systems rewrites `reader_key` across `hw_tracking_marks`, `hw_tracking_state`, `hw_tracking_sessions`, and `hw_tracking_events` when a guest logs in.
- **Metrics / ranking**: `hw_metrics_after_interaction_change()`, optional `hw_ranking_site_metric_percentile_value()` inside `hw_tracking_recalc_discovery()`.
- **Loader**: Tracking PHP is typically deployed via **WPCode** (see [`ACTIVE_SNIPPETS.md`](../ACTIVE_SNIPPETS.md)); the child theme file is the source of truth in-repo. Avoid defining the same functions in two loaders.

---

## Important field names

### Story post meta (non-exhaustive)

- Counts / rates: `hw_story_unique_reader_count`, `hw_story_completed_reader_count`, `hw_story_completion_rate`, `hw_story_bounce_count`, `hw_story_bounce_rate`
- Scroll funnel: `hw_story_scroll_25_count`, `hw_story_scroll_50_count`, `hw_story_scroll_75_count`, `hw_story_scroll_90_count`
- Retention: `hw_retention_chapter_{1|2|3|5|10}_count`, `hw_retention_chapter_{n}_rate`
- Returns: `hw_return_{24h|3d|7d}_count`, `hw_return_{24h|3d|7d}_rate`
- Sessions: `hw_total_sessions`, `hw_total_session_seconds`, `hw_total_session_chapters_opened`, `hw_avg_chapters_per_session`, `hw_avg_session_seconds`
- Recent windows: `hw_recent_open_count_7d`, `hw_recent_unique_reader_count_7d`, `hw_recent_completion_count_7d`, `hw_recent_follow_count_7d`, `hw_recent_review_count_7d`, `hw_recent_{event}_count_{24h|3d|7d}`
- Discovery outputs: `hw_hidden_gem_score`, `hw_bingeability_score`, `hw_momentum_score`, `hw_unique_reader_confidence`, `hw_recent_activity_confidence`, `hw_critical_score`, `hw_rising_score`, `hw_fandom_score`, `hw_consistency_score`, `hw_new_noteworthy_score`, …
- Views (story page): `total_views`, `unique_views` (Core Systems)

### Chapter post meta

- `hw_chapter_open_count`, `hw_chapter_unique_reader_count`, `hw_chapter_completion_count`, `hw_chapter_bounce_count`, `hw_chapter_bounce_rate`, `hw_total_time_spent_seconds`, milestone counts `hw_scroll_{25|50|75|90}_count`

### Progress interaction (`chapter_progress`)

- `last_read_chapter_id`, `last_read_at`, `last_completed_chapter_id`, `last_completed_at`, `total_time_spent_seconds`, `last_time_ping_at`, `hw_current_session_id`, `hw_last_session_activity_at`, `hw_session_started_at`

### Options / transients

- `hw_tracking_storage_version` — schema version lock for `dbDelta`  
- Transient `hw_discovery_benchmarks` — percentile snapshot for normalization  

### Constants (Tracking1)

- `HW_CHAPTER_TRACKING_VERSION` — script version  
- `HW_TRACKING_SESSION_TIMEOUT` — 1800 (seconds) server session split  
- `HW_TRACKING_BOUNCE_DELAY` — 60 (seconds) before bounce evaluation  
- `HW_TRACKING_DEBUG_INTERACTION_EVENTS`, `HW_TRACKING_DEBUG_REQUEST_LOGS` — debug switches  

---

## Architectural principles

1. **Table-backed, bounded writes**: Heavy deduplication uses `hw_tracking_marks` and **INSERT IGNORE**, not unbounded per-request aggregates over raw logs.
2. **Avoid expensive realtime aggregates**: Story-level meta is updated incrementally on events; site benchmarks use a scheduled/transient cache (`hw_discovery_benchmarks`).
3. **Stable reader_key**: All rows key off the same guest/user identity helpers as the rest of HearthWrite; merge on login keeps history.
4. **Nonce-verified AJAX**: Chapter tracking actions require `hw_story_nonce`; story view uses the same nonce family from the core bundle.
5. **Separation of concerns**: Tracking1 owns chapter/table analytics; Core Systems owns generic story view counts and JSON helpers; discovery scores are recalculated in one place (`hw_tracking_recalc_discovery`) to avoid duplicate ranking logic.
6. **Interaction layer for “continue reading”**: Progress pointers live on Pods-backed interactions as well as marks, so URL generation and admin tooling stay consistent.

---

## Related documentation

- [`ARCHITECTURE.md`](../ARCHITECTURE.md) — high-level map including tracking  
- [`.cursor/skills/debug-wordpress-interaction-issues/SKILL.md`](../.cursor/skills/debug-wordpress-interaction-issues/SKILL.md) — debugging AJAX and chapter actions  

---

*Last reviewed against codebase paths under `wp-content/themes/kadence-child/PHP/` and Core Systems story-view AJAX.*
