# Hearthwrite interaction system

Engineering reference for story-scoped reader actions (follow, favorite, status, reviews), scalable keyed storage, custom reader lists, chapter likes, review votes, and chapter-level discussion reactions. Primary implementation: [`HearthWriteCoreSystems.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCoreSystems.php). Per-chapter discussion (comments, comment votes, emoji reactions): [`HearthWriteChapterDiscussion.php`](../wp-content/themes/kadence-child/PHP/HearthWriteChapterDiscussion.php).

---

## System purpose

1. **Represent a reader’s relationship to a story** with a stable `reader_key` (`user_{id}` or `guest_{uuid}` from `hw_current_user_or_guest_key()`).
2. **Persist interaction state** in normalized SQL tables — `hw_reader_interactions` for existence and uniqueness, `hw_story_reviews` for review documents — with the `story_interaction` CPT **retired** for every type except `chapter_progress`.
3. **Expose consistent AJAX** for the story hero and related UI, all gated by `hw_story_nonce`.
4. **Maintain denormalized aggregates** on the story (and some chapter/review) posts so frontends and discovery code avoid `COUNT(*)` on every page load.
5. **Emit lifecycle hooks** (`hw_interaction_event`) so tracking, metrics, and discovery can react without tight coupling to each AJAX handler.
6. **Merge guest identity into logged-in users** so rows keyed by `guest_*` collapse into `user_{id}` across every reader-keyed table, driven by the `hw_reader_keyed_stores()` registry.

---

## Architecture overview

| Layer | Role |
|-------|------|
| **`{prefix}hw_reader_interactions`** | One row per `(story_id, reader_key, interaction_type)`; optional `interaction_value` (e.g. reader status slug); `interaction_post_id` points at a legacy CPT post when one exists. |
| **`{prefix}hw_story_reviews`** | One row per `(story_id, reader_key)`. Six ratings, recommend tri-state, HTML body, vote tallies. See [`HearthWriteReviewStore.php`](../wp-content/themes/kadence-child/PHP/HearthWriteReviewStore.php). |
| **`story_interaction` CPT** | **Read-only for one release**, then archived. Still written for `chapter_progress` only. |

### Storage homes per type

`hw_interaction_type_homes()` in [`HearthWriteInteractionModel.php`](../wp-content/themes/kadence-child/PHP/HearthWriteInteractionModel.php) is the source of truth. Not every type lands in `hw_reader_interactions`:

| Type | Table | Keyed on |
|------|-------|----------|
| `follow`, `favorite`, `reader_status`, `view`, `list` | `hw_reader_interactions` | `interaction_story` |
| `review`, and its legacy alias `rating` | `hw_story_reviews` | `interaction_story` |
| `chapter_like` | `hw_chapter_likes` | `chapter_id` |
| `review_vote`, and its predecessor `review_upvote` | `hw_review_votes` | `review_id` |
| `chapter_progress` | *(none — still CPT)* | `interaction_story` |

`chapter_progress` is the one type with no table home: `hw_tracking_state` is keyed per chapter, not per reader-story, so giving progress a table is a separate migration rather than a drop-in.

**Resolution order:** `hw_find_interaction()` reads the table first; if a row exists with `interaction_post_id`, returns that ID. Otherwise it falls back to a meta-query for legacy CPT-only rows and **backfills** the table via `hw_db_upsert_interaction()`.

**Creation path:** `hw_create_interaction()` always upserts the table row, and writes a CPT post only when `hw_interactions_cpt_writes_enabled($type)` says so.

**Deletion path:** `hw_remove_interaction()` is the entry point. When a legacy post exists it runs `wp_delete_post()`, which fires `hw_emit_interaction_removed_event()` on `before_delete_post` as it always did. With no post it clears the table row and calls `hw_interaction_apply_removal_effects()` directly — the same counter decrements and the same `hw_interaction_event` `'removed'`. Both paths are asserted equivalent in `tests/integration/InteractionModelTest.php`, because the old code removed things *by side effect* and a table-only removal would otherwise have silently left counters untouched.

### Review handles

`review_id` is a public handle: it appears in `hw_review_votes` rows and in rendered markup. A migrated review therefore **keeps the CPT post ID it was already known by**, and store-issued handles start at `HW_REVIEW_ID_BASE` (1,000,000,000) so they can never collide with a future post ID. `hw_review_field($handle, $legacy_meta_key)` is the compatibility seam: read sites keep naming the meta keys they always named and it resolves against whichever backend holds the review.

### Retirement rollout

1. `hw_interactions_cpt_writes` is **unset** until verified. Unset means "keep writing", so an install that never ran the backfill is never silently degraded.
2. [`infra/bin/hw-interactions-backfill.php`](../infra/bin/hw-interactions-backfill.php) migrates legacy reviews and verifies in both directions — every CPT review present in the store field-for-field, and every store row's legacy link resolving to a real review post. It writes `'0'` only on a clean pass.
3. Reads keep their CPT fallback for one release.
4. The `interaction_cpt_retired` drift rule fails on any new `'post_type' => 'story_interaction'` query outside a reasoned allowlist, and warns when an allowlist entry stops matching.

**Unattributable legacy rows:** ten CPT rows written before `hw_reader_key` existed have no reader identity, so no reader-keyed table can hold them and no reader-keyed read path has ever seen them. The backfill reports them under `unattributable` rather than failing on data that cannot be repaired.

```mermaid
flowchart TB
  subgraph ui [Frontend]
    H[Story hero / lists / chapter reader]
  end
  subgraph ajax [admin-ajax.php]
    A1[hw_toggle_interaction]
    A2[hw_set_reader_status]
    A3[hw_submit_review]
    A4[hw_toggle_chapter_like]
    A5[hw_vote_review]
    A6[List handlers]
    A7[Discussion handlers]
  end
  subgraph core [Core PHP]
    T[hw_reader_interactions]
    P[story_interaction CPT + post meta]
    M[Story/chapter meta aggregates]
  end
  subgraph hooks [Hooks]
    E[hw_interaction_event]
  end
  H --> ajax
  A1 --> T
  A1 --> P
  A3 --> P
  A3 --> M
  A1 --> M
  T <--> P
  P --> E
```

---

## Supported interactions

Types stored in `interaction_type` / CPT `interaction_type` meta (most toggles use the table unique key `(story_id, reader_key, interaction_type)`):

| Type | `interaction_value` | CPT meta highlights |
|------|----------------------|----------------------|
| `follow` | empty | — |
| `favorite` | empty | — |
| `reader_status` | `want_to_read`, `currently_reading`, `on_hold`, `dropped`, `completed` | `interaction_reader_status` |
| `view` | empty | Created with story view uniqueness flow |
| `review` | empty | Ratings, text, recommend flag |
| `chapter_progress` | empty | `last_read_chapter_id`, timestamps, session fields (used with chapter tracking) |

**Not** stored as `story_interaction` rows:

- **Chapter likes** → `hw_chapter_likes` + `hw_chapter_like_count` on chapter.
- **Review votes** → `hw_review_votes` + vote counts on review CPT.
- **Custom lists** → `hw_reader_lists` / `hw_reader_list_items`.
- **Chapter emoji reactions** → `hw_chapter_emoji_reactions` (one reaction per reader per chapter).
- **Chapter comments & comment votes** → `hw_chapter_comments`, `hw_chapter_comment_votes`.

---

## Request flow (typical AJAX)

1. Browser builds `FormData` with `action`, `nonce` (`HearthwriteCore.nonce` or reader-localized nonce), and ids (`story_id`, `chapter_id`, `review_id`, …).
2. `check_ajax_referer('hw_story_nonce', 'nonce')` on almost all handlers.
3. Server resolves `reader_key` via `hw_current_user_or_guest_key()` (or `hw_lists_reader_key()` for lists — same backing cookie/user convention).
4. Mutate table and/or CPT; update integer / float post meta aggregates.
5. Return `wp_send_json_success` / `hw_json_success` payload for UI to update counts and active states.

---

## Frontend behavior

- **Global config:** `HearthwriteCore` (`ajaxUrl`, `nonce`) via `hw_enqueue_core_frontend_data()` on PHP surfaces that still use it (story, chapter, profile, PHP library fallback, PHP social rooms). React hubs skip this script and localize `hw_story_nonce` on their own bootstrap objects.
- **Story page:** `HearthWriteStoryFrontendJS.js` binds hero controls; calls `hw_toggle_interaction`, `hw_set_reader_status`, `hw_get_custom_lists`, `hw_toggle_custom_list_story`, `hw_track_story_view`, review submit, etc.
- **Chapter reader:** Uses the same nonce family for likes and discussion; emoji catalog must match `hw_chapter_discussion_allowed_emojis()` in PHP and `discussionEmojiCatalog()` in JS (see comment in `HearthWriteChapterDiscussion.php`).
- **Optimistic UI:** Handlers return refreshed counts; clients should reconcile on `success` payloads.

---

## Backend behavior (by feature)

### Follows and favorites

- **AJAX:** `hw_toggle_interaction` with `type` = `follow` | `favorite`.
- If interaction exists: `wp_delete_post($id, true)` (triggers removal hook + table delete).
- Else: `hw_create_interaction()` → CPT + row + **`hw_interaction_event` `added`**.
- **Aggregates:** `follow_count` / `favorite_count` reset via `hw_db_count_interactions()` from the table.

### Reader status

- **AJAX:** `hw_set_reader_status` with `status` in allowed set or `none`.
- `none` deletes the CPT (and thus row via `before_delete_post`).
- Otherwise upserts CPT meta `interaction_reader_status` and **`hw_db_upsert_interaction(..., $status, ...)`** so `interaction_value` matches status.
- **Aggregates:** `{status}_count` meta adjusted incrementally; full recount available via `hw_recalculate_reader_status_counts()`.

### Reviews

- **AJAX:** `hw_submit_review` — one review interaction per reader per story (table uniqueness).
- Updates CPT meta for star fields, recommend, body text.
- **Incremental story aggregates:** `rating_count`, `hw_rating_*_sum` / `_count`, `rating_*_average`, `rating_weighted`, `recommend_count`, `not_recommend_count`, `recommend_percent` — updated by deltas, not full table scan.
- **Note:** Editing an existing review does **not** re-fire `hw_interaction_event` for `review`; the event fires on **first** `hw_create_interaction` for that type.

### Review votes

- **Storage:** `hw_review_votes` with `UNIQUE(review_id, reader_key)`, `vote_value` ∈ `{1, -1}`.
- **AJAX:** `hw_vote_review` (explicit up/down; clicking same value clears vote).
- **Aggregates:** On the **review** CPT: `hw_review_upvote_count`, `hw_review_downvote_count`, `hw_review_net_score`.

### Chapter reactions (emoji)

> **Disabled by design (2026):** Chapter emoji AJAX handlers are stubbed. Communities use `hw_community_reacts` instead. Do not re-enable without an explicit product decision — parallel reaction systems confuse UX and docs.

- **Table:** `hw_chapter_emoji_reactions` — **one row per reader per chapter** (`UNIQUE(chapter_id, reader_key)`); changing emoji updates row; picking same emoji again **removes** reaction (toggle off).
- **AJAX:** `hw_get_chapter_emoji_reactions`, `hw_set_chapter_emoji_reaction` (`chapter_id`, `story_id`, `emoji` validated against allowlist) — **stubbed; returns empty/no-op until re-enabled.**

### Chapter likes

- **Table:** `hw_chapter_likes` — `UNIQUE(chapter_id, reader_key)`.
- **AJAX:** `hw_toggle_chapter_like`.
- **Aggregate:** `hw_chapter_like_count` on chapter post (incremental on successful insert/delete).

### Reader lists (“Add to list”)

- **Tables:** `hw_reader_lists` (per `reader_key`), `hw_reader_list_items` (`UNIQUE(list_id, story_id)`).
- **Key:** `hw_lists_reader_key()` — same as `hw_current_user_or_guest_key()` when available.
- **AJAX:** `hw_get_custom_lists` (optional `story_id` to flag `active`), `hw_create_custom_list`, `hw_toggle_custom_list_story`.
- **Story meta:** `hw_custom_list_add_count` incremented when a story is added to a list (not decremented on remove in current code).

### Interaction events

```php
do_action('hw_interaction_event', int $story_id, string $type, string $change, int $interaction_post_id);
```

- `$change`: `added` | `removed`.
- **Consumers (example):** `hw_tracking_handle_interaction_event` in [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php) records discovery-related events for allowed types (`follow`, `review` by filter) and calls `hw_tracking_recalc_discovery()`.

### Interaction synchronization (table ↔ CPT ↔ legacy)

- **`hw_backfill_scalable_storage_once`:** One-time migration from CPT-only rows into `hw_reader_interactions` for reader-facing types; then recounts aggregates.
- **`hw_find_interaction`:** Backfills table from CPT when legacy-only data exists.
- **`hw_run_integrity_repair` / dedupe helpers:** Reconcile duplicate rows (`hw_dedupe_interaction_rows_by_type`, follow-specific dedupe, legacy duplicate CPT deletion).
- **Login merge:** `hw_merge_reader_identity($guest_key, $user_key)` walks the `hw_reader_keyed_stores()` registry in [`PHP/HearthWriteReaderStores.php`](../wp-content/themes/kadence-child/PHP/HearthWriteReaderStores.php), merging every reader-keyed table plus legacy `hw_reader_key` post meta. See [Reader-keyed store registry](#reader-keyed-store-registry) below.

---

## Reader-keyed store registry

Anything a reader does before signing up is stored against a `guest_*` key. On
`wp_login`, `hw_merge_reader_identity()` moves it to `user_{id}`. That used to be
eleven hand-written SQL blocks covering ten of the seventeen reader-keyed tables;
the other seven — reading lists, list items, notifications, reader origins, and
the geo/device/source signal tables — were never merged, so signing up quietly
cost the reader that history.

`hw_reader_keyed_stores()` is now the single description of what merges and how.
Each descriptor names a strategy:

| Strategy | Behavior | Used for |
|----------|----------|----------|
| `upsert` | `INSERT ... SELECT` with `ON DUPLICATE KEY UPDATE` per the descriptor's `merge` rules, then delete the guest rows | Tables with a unique key that includes the reader |
| `insert_ignore` | Keep whichever row already exists | First-touch facts: tracking marks, reader origins |
| `reassign` | Plain `UPDATE` of `reader_key` | Tables with no unique constraint on the reader: comments, notifications, the event log |
| `callback` | Bespoke logic | Reading lists, where same-labelled lists fold instead of duplicating |
| `via` | Merged as a side effect of another store | List items, which are keyed by `list_id` |

Per-column `merge` operations are `newer`, `positive`, `greatest`, `least` and
`sum`. `greatest` is what keeps reading progress a high-water mark, so finishing
a chapter as a guest and then logging in never moves the reader backwards.

**Do not unwrap the derived table.** Every generated statement reads through
`FROM (SELECT ... ) AS _hw_merge_src`. MySQL will not read and write the same
table in one statement, and it fails silently: the `SELECT` returns zero rows,
the `INSERT` does nothing, and the `DELETE` that follows destroys the guest's
data. That bug shipped once already.

Coverage is enforced rather than trusted:

- `php infra/bin/hw-infra.php drift` FAILs when a table with a `reader_key`
  column is absent from the registry.
- [`infra/bin/hw-merge-smoke.php`](../infra/bin/hw-merge-smoke.php) seeds a guest
  row and a colliding account row in every registered store, merges, and asserts
  the outcome. It uses synthetic identities and post ids throughout, so it is
  safe to run against production.
- [`tests/integration/ReaderIdentityMergeTest.php`](../tests/integration/ReaderIdentityMergeTest.php)
  locks the merge semantics, including the data-loss regression.

---

## AJAX handlers (summary)

| Action | Auth | Purpose |
|--------|------|---------|
| `hw_toggle_interaction` | nopriv | Follow / favorite toggle |
| `hw_set_reader_status` | nopriv | Shelf status |
| `hw_track_story_view` | nopriv | View counts + optional `view` interaction |
| `hw_submit_review` | nopriv | Review + rating aggregates |
| `hw_get_custom_lists` | nopriv | List library + `active` for story |
| `hw_create_custom_list` | nopriv | New list row |
| `hw_toggle_custom_list_story` | nopriv | Add/remove story in list |
| `hw_toggle_chapter_like` | nopriv | Chapter like |
| `hw_vote_review` | nopriv | Review ↑ / ↓ / clear |
| `hw_get_chapter_comments` | nopriv | Discussion thread |
| `hw_submit_chapter_comment` | nopriv | New comment / reply |
| `hw_vote_chapter_comment` | nopriv | Comment score |
| `hw_delete_chapter_comment` | nopriv | Soft-delete own comment |
| `hw_get_chapter_emoji_reactions` | nopriv | Emoji counts + mine |
| `hw_set_chapter_emoji_reaction` | nopriv | Set/clear chapter emoji |

All use `hw_story_nonce` unless you introduce a parallel handler (keep nonce names consistent across enqueue points).

---

## Important helper functions

| Function | Purpose |
|----------|---------|
| `hw_current_user_or_guest_key()` | Canonical reader id + guest cookie |
| `hw_find_interaction()` | Resolve CPT id; table-first + legacy backfill |
| `hw_create_interaction()` | CPT + row + `hw_interaction_event` added |
| `hw_get_or_create_interaction()` | Idempotent get/create for types like `chapter_progress` |
| `hw_db_get/upsert/delete_interaction()` | SQL CRUD |
| `hw_db_count_interactions()` | COUNT with optional `interaction_value` filter |
| `hw_db_get/set/delete_review_vote()` | Review voting |
| `hw_db_get/insert/delete_chapter_like()` | Likes |
| `hw_get_user_custom_lists()` / `hw_toggle_story_in_custom_list()` | Lists |
| `hw_recalculate_basic_aggregates()` | `follow_count`, `favorite_count` from table |
| `hw_recalculate_reader_status_counts()` | Rebuild status histogram from table |
| `hw_recalculate_rating_aggregates()` | Full pass over review CPTs for a story |
| `hw_recount_review_votes_from_table()` / `hw_recount_chapter_likes_from_table()` | Repair meta from tables |
| `hw_merge_reader_identity()` | Guest → user consolidation |
| `hw_emit_interaction_removed_event()` | Table delete + aggregate fix + event |

---

## Important database tables

| Table | Unique / intent |
|-------|-----------------|
| `hw_reader_interactions` | `UNIQUE(story_id, reader_key, interaction_type)` |
| `hw_review_votes` | `UNIQUE(review_id, reader_key)` |
| `hw_chapter_likes` | `UNIQUE(chapter_id, reader_key)` |
| `hw_reader_lists` | Per reader; label + timestamps |
| `hw_reader_list_items` | `UNIQUE(list_id, story_id)` |
| `hw_chapter_comments` | Threaded comments |
| `hw_chapter_comment_votes` | `UNIQUE(comment_id, reader_key)` |
| `hw_chapter_emoji_reactions` | `UNIQUE(chapter_id, reader_key)` — one emoji per reader per chapter |

Schema versions: `hw_scalable_storage_version`, `hw_chapter_discussion_db_v`.

---

## Important interaction types

- **Social / shelf:** `follow`, `favorite`, `reader_status`, `view`.
- **Content:** `review` (per-reader single row in table).
- **Progress:** `chapter_progress` (paired with tracking in `HearthWriteTracking1.php`).

---

## Data flow (aggregates)

```mermaid
flowchart LR
  subgraph writes [Writes]
    W1[Toggle follow]
    W2[Submit review]
    W3[Vote review]
  end
  subgraph tables [Tables / CPT]
    T1[hw_reader_interactions]
    T2[story_interaction]
    T3[hw_review_votes]
  end
  subgraph meta [Story / entity meta]
    M1[follow_count, favorite_count]
    M2[rating_weighted, rating_count, ...]
    M3[review vote fields on review CPT]
  end
  W1 --> T1
  W1 --> M1
  W2 --> T2
  W2 --> M2
  W3 --> T3
  W3 --> M3
  T1 -.->|hw_find backfill| T2
```

---

## Incremental aggregation behavior

| Feature | Strategy |
|---------|-----------|
| Follow / favorite | On toggle: `COUNT(*)` from table for that type (cheap single-story count). |
| Reader status | On change: ±1 on prior/new `{status}_count` meta; repair path recounts from table. |
| Review stars / recommend | Delta update on sums and counts from old vs new field values on the interaction CPT. |
| Chapter like | ±1 on `hw_chapter_like_count` when insert/delete succeeds. |
| Review vote | Recompute up/down from transition of this reader’s vote + stored meta on review. |
| Lists | No per-story list count maintained globally; `hw_custom_list_add_count` only bumps on add. |

Full **O(n)** over reviews for a story is isolated to **repair** paths (`hw_recalculate_rating_aggregates`, integrity tools), not per-request hot paths.

---

## Caching considerations

- **No dedicated object-cache layer** in core interaction code; truth is DB + post meta.
- **UI reads** typically use story meta (`follow_count`, `rating_weighted`, …) populated incrementally — safe for page caches **if** cached pages are user-agnostic or personalized fragments load counts via JS.
- **Guest cookie** (`hw_guest_key`) must be set before POST; ensure full-page cache does not serve nonce-stale HTML without refresh.
- **Emoji allowlist** is server-authoritative; client catalog drift causes failed saves.

---

## Dependencies

- WordPress: `admin-ajax.php`, CPT API, post meta, `dbDelta`, cookies.
- **Loader discipline:** Same as rest of Hearthwrite — avoid defining core helpers twice (WPCode vs `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP`). See [`functions.php`](../wp-content/themes/kadence-child/functions.php).
- **Tracking:** `HearthWriteTracking1.php` subscribes to `hw_interaction_event` for discovery inputs.
- **Chapter parent / story id:** `hw_chapter_discussion_story_id_for_chapter()` uses `post_parent` or `story_id` meta — chapters must be wired consistently.

---

## Important field names

### Story post meta (selection)

- `follow_count`, `favorite_count`
- `want_to_read_count`, `currently_reading_count`, `on_hold_count`, `dropped_count`, `completed_count`
- `total_views`, `unique_views`
- `rating_count`, `rating_weighted`, `hw_rating_overall_sum`, `hw_rating_{category}_{sum,count}`, `rating_{category}_average`, `rating_subcategory_composite`
- `recommend_count`, `not_recommend_count`, `recommend_percent`
- `hw_custom_list_add_count` (weak signal; not decremented on remove)

### Interaction CPT meta

- `interaction_story`, `interaction_type`, `hw_reader_key`, `hw_user_id`
- `interaction_reader_status`
- `interaction_rating_*`, `interaction_recommend`, `interaction_review`
- Progress / tracking-related fields consumed by [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php) (`last_read_chapter_id`, etc.)

### Review CPT (vote tallies)

- `hw_review_upvote_count`, `hw_review_downvote_count`, `hw_review_net_score`

### Chapter

- `hw_chapter_like_count`

---

## Architectural principles

1. **Scalable storage first:** Canonical uniqueness and counts come from **`hw_reader_interactions`** keyed by `reader_key`.
2. **Documents get tables, not posts:** A review is a document, so it has `hw_story_reviews`. Types that are existence facts — follow, favorite, view, list — never needed a document and no longer write one. `hw_interaction_type_homes()` records the boundary per type instead of one global switch, so the single type that still needs the CPT says so out loud rather than holding the whole model hostage.
3. **One AJAX nonce family** (`hw_story_nonce`) for story + chapter actions to reduce auth bugs.
4. **Separation of event handling:** Use `hw_interaction_event` for downstream metrics rather than hard-wiring tracking inside every handler.
5. **Guest merge:** All reader-keyed tables participate in identity merge on login, and coverage is enforced by a drift rule rather than left to convention.
6. **Integrity tooling:** Dedupe and recount functions exist; run after imports or bug fixes.

---

## Scalability considerations

- **Interaction table:** Indexed on `(story_id, interaction_type)` and `(story_id, reader_key)` — suitable for per-story workflows; global analytics should batch or sample.
- **Review recount:** `hw_recalculate_rating_aggregates` loads all review interactions for one story — acceptable per-story repair; avoid hammering it site-wide in a tight loop without batching.
- **List queries:** `hw_get_user_custom_lists` does one list query + one IN query for items — linear in list count per reader, not per platform story count.
- **Chapter discussion:** Indexes on `(chapter_id, created_at)` and comment votes by `comment_id`; emoji grouped counts query scales with distinct emojis per chapter, not readers.

---

## Known limitations

1. **`hw_interaction_event` for reviews** fires only when the interaction CPT is **created**, not on every edit — downstream “review activity” metrics that only listen for `added` miss edits unless separately triggered.
2. **`hw_custom_list_add_count`** increments on add but is **not decremented** when a story is removed from lists — interpret as “historical adds” not membership.
3. **Legacy dual storage:** Mis-sync between a deleted CPT post and an orphan table row is possible if code bypasses `hw_remove_interaction()`; use `hw_run_integrity_repair` patterns for cleanup. Narrowing every release as the CPT reads retire.
4. **`chapter_progress` is still CPT-only.** It is the last type without a table home, so `hw_hero_user_chapters_read_for_story()` still runs a three-clause meta query per reader per story. Giving progress its own table is the follow-on migration.
5. **Ten unattributable legacy rows** (see rollout above) are unreachable from every reader-keyed read path and will be dropped when the CPT is archived.
6. **Emoji reactions:** Disabled by design; table exists but UI/AJAX stubbed.
7. **Nopriv AJAX:** Guest-accessible endpoints must keep strict validation (story/chapter ids, nonce, allowlists). Rate limiting is enforced centrally by `hw_ajax_action_registry()`, not per handler.

---

## Chapter discussion hooks (Phase 1)

Fired **after** successful DB writes in `HearthWriteChapterDiscussion.php`:

```php
do_action('hw_chapter_comment_created', $comment_id, $chapter_id, $story_id, $user_id, $reader_key, $context);
do_action('hw_chapter_comment_voted', $comment_id, $chapter_id, $story_id, $reader_key, $vote_value, $context);
```

Chapter likes (CoreSystems, on like only):

```php
do_action('hw_chapter_liked', $chapter_id, $story_id, $reader_key, $context);
```

Phase 1: emitters only — no XP, Trust, or quest listeners on these hooks.

---

## Dedication badge (reader × story)

**Not** Studio Fan Score. Formula in `hw_chapter_discussion_reader_fan_profile()`:

`round(0.50×activity + 0.35×progress + 0.15×patronage)` where:

- **activity** — comments, votes, likes, reviews, story-community replies on that serial
- **progress** — chapter completion marks vs published chapter count (or shelf `completed`)
- **patronage** — follow/favorite on that story

Tiers via `hw_reader_dedication_tier_from_score()`. See [`stats-taxonomy.md`](stats-taxonomy.md).

---

## Related documentation

- [`tracking-system.md`](tracking-system.md) — chapter open/complete/time, marks, discovery recalc
- [`ARCHITECTURE.md`](../ARCHITECTURE.md) — platform map

---

*Last reviewed against `HearthWriteCoreSystems.php` and `HearthWriteChapterDiscussion.php` in the kadence-child theme.*
