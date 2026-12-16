# Custom Table EXPLAIN & Composite Index Audit (Phase 4C)

**Status:** Read-only audit & additive migration proposal (pending Tre's approval)  
**Scope:** HearthWrite custom `hw_*` tables (`HW_SCHEMA_VERSION = 8`)  
**Audited sources:** `docs/database-schema.md`, `HearthWriteSchema.php`, `HearthWriteCoreStorage.php`, `HearthWriteSocialSchema.php`, `HearthWriteSocialPosts.php`, `HearthWriteCommunitiesBrowseData.php`, `HearthWriteNotifications.php`, `HearthWriteNotificationsRender.php`, `HearthWriteTracking1.php`, `HearthWriteExploreQuery.php`, `HearthWriteHomepageData.php`, `HearthWriteReviewStore.php`, `HearthWriteReaderStores.php`, `HearthWriteMessages.php`, `HearthWriteSocialGraph.php`, `HearthWriteChapterDiscussion.php`.

> **Note on `hw_reader_progress` & Explore:** Reader progress is stored across `hw_reader_interactions` (`interaction_type = 'chapter_progress'`) and `hw_tracking_state` (per reader × chapter). `HearthWriteExploreQuery.php` queries WordPress core `wp_posts`/`wp_postmeta` (with correlated-subquery `ORDER BY` in `hw_explore_meta_sort_clauses`) and hydrates shelf statuses from `hw_reader_interactions` via `hw_db_get_reader_statuses_for_stories` (audited in Q3 below).

---

## Executive Summary

| Severity | Finding | Table(s) | Impact |
|---|---|---|---|
| **P0 — Critical** | `WHERE user_a = %d OR user_b = %d` has no index on `user_b` → **full table scan on every logged-in page load** (global nav DM badge + `/messages/` inbox) | `hw_dm_conversations` | Eliminates `type=ALL` scan on every authenticated request |
| **P0 — Critical** | Login identity merge (`hw_reader_store_merge`) runs `WHERE reader_key = %s` with **no leading `reader_key` index** on the highest-growth append-only table (`hw_tracking_events`) + 4 other reader-keyed stores → **full-table locking scan on `wp_login`** | `hw_tracking_events`, `hw_tracking_marks`, `hw_story_reviews`, `hw_chapter_likes`, `hw_review_votes` | Eliminates `type=ALL` row/gap-locking scans during login |
| **P0 — Critical** | `hw_social_post_comments` has **no index on `author_id`**; `hw_social_recalc_community_reputation` joins on `c.author_id = %d` on every comment & vote | `hw_social_post_comments` | Eliminates full comment table scan on every social write |
| **P1 — High** | `hw_notifications` indexes use prefix `reader_key(120)` → blocks covering `COUNT(*)` (`Using index`) on every page load and forces **`Using filesort`** on `ORDER BY created_at DESC` | `hw_notifications` | Index-only unread badge + filesort-free inbox/dropdown |
| **P1 — High** | `hw_social_posts` indexes omit `status` from `(audience, created_at)`, `(community_id, created_at)`, and `(author_id, created_at)` → clustered lookups on every feed/room query | `hw_social_posts` | Eliminates post-filtering & enables covering counts |
| **P1 — High** | `hw_reader_interactions` homepage rails (`ORDER BY updated_at DESC`) and Explore batch lookup (`story_id IN (...)`) lack `updated_at`/`story_id` after `(reader_key, interaction_type)` | `hw_reader_interactions` | Eliminates `Using filesort` on homepage + tight probes on Explore |
| **P1 — High** | `hw_tracking_events` 7-day `COUNT(DISTINCT reader_key)` runs on **every chapter open** and hits clustered table for every event row | `hw_tracking_events` | Covering index-only scan on chapter-open write path |
| **P2 — Medium** | `hw_story_reviews` story/user listings force **`Using filesort`** on `updated_at DESC`; star histogram reads `LONGTEXT review_html` pages | `hw_story_reviews` | Eliminates filesort on story reviews & covering star breakdown |
| **P2 — Medium** | `hw_chapter_comments` omits `status` from `(chapter_id, created_at)` | `hw_chapter_comments` | Covering `COUNT(*)` & avoids `LONGTEXT` reads for hidden rows |

---

## Top 20 Hot Queries Catalog (Declared Indexes vs. Expected `EXPLAIN`)

| # | Table | Call Site | Exact Predicate (`WHERE` / `JOIN`) + `ORDER BY` / `GROUP BY` | Declared Index Used | Expected `EXPLAIN` & Verdict |
|---|---|---|---|---|---|
| **Q1** | `hw_reader_interactions` | `hw_db_get_interaction` (`HearthWriteCoreStorage.php:201`) | `WHERE story_id=%d AND interaction_type=%s AND reader_key=%s LIMIT 1` | `uniq_story_reader_type (story_id, reader_key, interaction_type)` | `const` — **Well-indexed** |
| **Q2** | `hw_reader_interactions` | `hw_db_count_interactions` (`HearthWriteCoreStorage.php:308, 317`) | `WHERE story_id=%d AND interaction_type=%s [AND interaction_value=%s]` | `idx_story_type (story_id, interaction_type)` | `ref`, `Using index` when `$value === null` (**Well-indexed**); `Using where` table lookups when filtering `interaction_value` (**Suboptimal**) |
| **Q3** | `hw_reader_interactions` | `hw_db_get_reader_statuses_for_stories` (`HearthWriteCoreStorage.php:225`) | `WHERE reader_key=%s AND interaction_type=%s AND story_id IN (...)` | `idx_reader_type (reader_key, interaction_type)` | `ref` + `Using where` — scans all shelved stories for reader instead of probing 24 Explore IDs (**Suboptimal**) |
| **Q4** | `hw_reader_interactions` | `hw_home_reader_affinity_story_ids` & `hw_home_reader_followed_story_ids` (`HearthWriteHomepageData.php:188, 424`) | `WHERE reader_key=%s AND interaction_type [IN (...) \| ='follow'] ORDER BY updated_at DESC LIMIT 40` | `idx_reader_type (reader_key, interaction_type)` | `range`/`ref` + **`Using filesort`** on every homepage load (**Missing composite**) |
| **Q5** | `hw_reader_interactions` | `hw_notifications_fanout_chapter_publish` (`HearthWriteNotifications.php:398`) | `SELECT reader_key WHERE story_id=%d AND interaction_type='follow' LIMIT 2000` | `idx_story_type (story_id, interaction_type)` | `ref` (write-infrequent chapter publish; acceptable) — **Well-indexed** |
| **Q6** | `hw_tracking_state` | `hw_tracking_state_row`, `hw_tracking_refresh_bounce`, `hw_get_reader_completed_chapter_ids` (`HearthWriteTracking1.php:842, 861, 933, 970`) | `WHERE story_id=%d AND chapter_id=%d AND reader_key=%s`; `WHERE story_id=%d AND reader_key=%s [AND completed=1]` | `uniq_state (story_id, chapter_id, reader_key)` / `idx_story_reader (story_id, reader_key)` | `const` / `ref` — **Well-indexed** |
| **Q7** | `hw_tracking_sessions` | `hw_tracking_session` (`HearthWriteTracking1.php:811, 831`) | `WHERE story_id=%d AND reader_key=%s AND session_id=%s` | `uniq_session (story_id, reader_key, session_id)` | `const` — **Well-indexed** |
| **Q8** | `hw_tracking_events` | `hw_tracking_recent` & `hw_tracking_record_recent_story_event` (`HearthWriteTracking1.php:529-531, 792-794`) | `COUNT(*)` and `COUNT(DISTINCT reader_key)` `WHERE story_id=%d AND event_type=%s AND created_at >= DATE_SUB(...)` | `idx_story_event_time (story_id, event_type, created_at)` | `range` + `Using index` for `COUNT(*)` (**Well-indexed**); clustered table lookups for `COUNT(DISTINCT reader_key)` on every chapter open (**Suboptimal**) |
| **Q9** | `hw_tracking_events` | `hw_reader_store_merge` (`HearthWriteReaderStores.php:185, 384`) | `UPDATE wp_hw_tracking_events SET reader_key=%s WHERE reader_key=%s` | **None** (no index leads with `reader_key`) | **`type=ALL` full table scan + locks on `wp_login`** (**Missing index — P0**) |
| **Q10** | `hw_tracking_marks` | `hw_tracking_mark` (`HearthWriteTracking1.php:511`) & `hw_reader_store_merge` (`HearthWriteReaderStores.php:151, 415`) | `INSERT IGNORE` (hits `uniq_mark`); login merge: `SELECT ... WHERE reader_key=%s` & `DELETE WHERE reader_key=%s` | `uniq_mark` (write OK); **None** for `WHERE reader_key=%s` | Write **Well-indexed**; login merge **`type=ALL` full table scan** (**Missing index — P0**) |
| **Q11** | `hw_social_posts` | `hw_social_feed_build` (`HearthWriteSocialPosts.php:855, 876, 902, 921`) | `WHERE status='visible' AND audience='public' ORDER BY created_at DESC LIMIT 20`; `INNER JOIN` on `community_id`/`author_id` + `status='visible' ORDER BY created_at DESC` | `status_created` or `audience_created` or `community_created` | `ref` + `Using where` (table lookups to check missing filter column) or `Using filesort` on joins (**Missing composite**) |
| **Q12** | `hw_social_posts` | `hw_social_community_room_payload` (`HearthWriteSocialPosts.php:1056, 1139`), `hw_social_user_posts_list` (`:968`), `hw_communities_browse_activity` (`HearthWriteCommunitiesBrowseData.php:128`) | `WHERE community_id=%d AND status='visible' ORDER BY created_at DESC LIMIT 30`; `COUNT(*) WHERE community_id=%d AND status='visible'`; `WHERE author_id=%d AND status='visible' ORDER BY created_at DESC` | `community_created (community_id, created_at)` / `author_created (author_id, created_at)` | `ref` + `Using where` (reads hidden rows + prevents covering `COUNT(*)`) (**Missing composite**) |
| **Q13** | `hw_social_post_comments` | `hw_social_post_comments_list` (`HearthWriteSocialPosts.php:713`) & `hw_social_recalc_community_reputation` (`:590`) | `WHERE post_id=%d AND status='visible' ORDER BY created_at ASC LIMIT 80`; `INNER JOIN ... WHERE c.author_id=%d AND p.community_id=%d AND c.status='visible'` | `post_created (post_id, created_at)` (omits `status`); **None on `author_id`** | Post list: `ref` + `Using where`; Reputation recalc: **`type=ALL` on comments** (**Missing index — P0**) |
| **Q14** | `hw_notifications` | `hw_notifications_unread_count` (`HearthWriteNotifications.php:467`) & mark-read (`:819`) | `SELECT COUNT(*) WHERE reader_key=%s AND read_at IS NULL` (every logged-in page load) | `idx_reader_unread (reader_key(120), read_at)` | `ref` + **`Using where` (NOT covering)** due to `(120)` prefix on `reader_key` (**Suboptimal — P1**) |
| **Q15** | `hw_notifications` | `hw_notifications_list_recent` (`HearthWriteNotifications.php:493`) & inbox (`HearthWriteNotificationsRender.php:508`) | `SELECT * WHERE reader_key=%s ORDER BY created_at DESC LIMIT %d` | `idx_reader_created (reader_key(120), created_at)` | `ref` + **`Using filesort`** because prefix index on col 1 breaks col 2 sort order (**Suboptimal — P1**) |
| **Q16** | `hw_story_reviews` | `hw_review_get` (`:172`), `hw_review_find` (`:316`), `hw_review_store_rows_for_story` (`:480, 491`), `hw_review_store_rows_for_user` (`:518`) | Point lookups by `review_id` / `(story_id, reader_key)`; Lists: `WHERE story_id=%d ORDER BY updated_at DESC`; `ORDER BY net_score DESC, updated_at DESC`; `WHERE user_id=%d ORDER BY updated_at DESC` | `uniq_review_id`, `uniq_story_reader` (OK); `idx_story`, `idx_story_score`, `idx_user` (missing `updated_at`) | Point lookups **Well-indexed**; all 3 list queries incur **`Using filesort`** (**Missing composite — P2**) |
| **Q17** | `hw_story_reviews` | `hw_review_store_star_counts` (`HearthWriteReviewStore.php:710`) & `hw_reader_store_merge_reviews` (`HearthWriteReaderStores.php:544`) | `GROUP BY ROUND(rating_overall) WHERE story_id=%d AND rating_overall > 0`; Login merge: `WHERE reader_key=%s` | `idx_story (story_id)`; **None** for `reader_key` | Star count reads full `LONGTEXT` rows; login merge **`type=ALL` full table scan** (**Missing index — P0/P2**) |
| **Q18** | `hw_dm_conversations` | `hw_dm_threads_for_user` (`HearthWriteMessages.php:474`) & `hw_dm_unread_count_for_user` (`:423`) | `WHERE user_a=%d OR user_b=%d ORDER BY last_message_at DESC LIMIT 40`; `JOIN` on `(c.user_a=%d OR c.user_b=%d)` (runs on **every logged-in page load**) | `uniq_pair (user_a, user_b)`, `idx_last (last_message_at)` — **no index on `user_b`** | **`type=ALL` full table scan** + **`Using filesort`** on every authenticated request (**Missing index — P0**) |
| **Q19** | `hw_dm_messages` | `hw_dm_messages_list` (`HearthWriteMessages.php:330, 339`), `hw_dm_mark_read` (`:379`), `hw_dm_thread_unread_count` (`:456`) | `WHERE conversation_id=%d [AND id < %d] ORDER BY id DESC LIMIT 40`; `COUNT(*) WHERE conversation_id=%d AND sender_id <> %d AND id > %d` | `idx_conv_id (conversation_id, id)` | Pagination & `MAX(id)` **Well-indexed**; unread `COUNT(*)` fetches rows to check `sender_id` (**Minor suboptimal**) |
| **Q20** | `hw_chapter_comments` | `hw_chapter_discussion_comment_count` (`HearthWriteChapterDiscussion.php:112`) | `SELECT COUNT(*) WHERE chapter_id=%d AND status='approved'` | `idx_chapter_created (chapter_id, created_at)` | `ref` + `Using where` (table lookups on `LONGTEXT` rows to verify `status`) (**Missing composite — P2**) |

---

## 1. Already Well-Indexed Hot Queries (No Action Needed)

These hot paths already achieve optimal `const` / `eq_ref` / `range` index access and should **not** be over-indexed:

- **`hw_reader_interactions` point lookups & upserts** (`hw_db_get_interaction`, `hw_db_upsert_interaction`, `hw_db_delete_interaction`): exact match on `uniq_story_reader_type (story_id, reader_key, interaction_type)`.
- **`hw_tracking_state` per-chapter state & bounce checks** (`hw_tracking_state_row`, `hw_tracking_refresh_bounce`, `hw_get_reader_opened_chapter_ids`, `hw_get_reader_completed_chapter_ids`): exact matches on `uniq_state (story_id, chapter_id, reader_key)` and `idx_story_reader (story_id, reader_key)` (plus `idx_reader_completed` added in migration `0008`).
- **`hw_tracking_sessions` active session lookup/update** (`hw_tracking_session`): exact match on `uniq_session (story_id, reader_key, session_id)`.
- **`hw_tracking_events` 24h/3d/7d `COUNT(*)`** (`hw_tracking_record_recent_story_event`, `hw_tracking_recent`): index-only range scan on `idx_story_event_time (story_id, event_type, created_at)`.
- **`hw_dm_messages` thread pagination & `MAX(id)`** (`hw_dm_messages_list`, `hw_dm_mark_read`): exact match on `idx_conv_id (conversation_id, id)` with backward index scan.
- **`hw_dm_read_state` cursor lookup** (`hw_dm_mark_read`, `hw_dm_thread_unread_count`): exact match on `uniq_conv_user (conversation_id, user_id)`.
- **`hw_story_reviews` handle & per-reader lookups** (`hw_review_get`, `hw_review_find`): exact matches on `uniq_review_id (review_id)` and `uniq_story_reader (story_id, reader_key)`.
- **`hw_social_appreciations` & `hw_social_votes` point checks** (`hw_social_has_appreciation`, `hw_social_vote_mine`): exact matches on `target_user (target_type, target_id, user_id)`.
- **`hw_reader_source_signals`, `hw_reader_device_signals`, `hw_reader_geo_signals` chapter-open checks** (`hw_tracking_capture_reader_signals`): `WHERE story_id=%d AND reader_key=%s AND <signal_col>=%s` uses the `(story_id, reader_key)` leftmost prefix of `uniq_story_*_reader`, narrowing to 1–3 rows per reader/story; adding extra write-path indexes here is unnecessary.

---

## 2. Missing & Suboptimal Composite Indexes (Exact DDL & Expected Speedup)

> All `ALTER TABLE` statements below are **strictly additive** (zero dropped keys, zero column changes). Substitute `{wp_prefix}` with `$wpdb->prefix` (e.g., `wp_`).

### P0 — Critical (Eliminates Full Table Scans on Auth / Login / Social Writes)

1. **`hw_dm_conversations`** — Eliminates `type=ALL` full table scan on **every logged-in page load** (`hw_global_nav_dm_unread_count`) and `/messages/` inbox (`hw_dm_threads_for_user`):
   ```sql
   ALTER TABLE {wp_prefix}hw_dm_conversations
     ADD INDEX idx_user_a_last (user_a, last_message_at),
     ADD INDEX idx_user_b_last (user_b, last_message_at);
   ```
   - **Expected speedup:** Replaces O(N) full-table scan across all site DM conversations with O(log N + k) `index_merge` (`union(idx_user_a_last, idx_user_b_last)`) — **10×–100× faster** at 10k+ conversations.

2. **`hw_tracking_events`** — Eliminates full-table-scan locking `UPDATE` on `wp_login` (`hw_reader_store_merge`) AND makes 7-day `COUNT(DISTINCT reader_key)` index-only on **every chapter open**:
   ```sql
   ALTER TABLE {wp_prefix}hw_tracking_events
     ADD INDEX idx_reader_key (reader_key),
     ADD INDEX idx_story_event_time_reader (story_id, event_type, created_at, reader_key);
   ```
   - **Expected speedup:** Login merge drops from O(N) full scan over the largest append-only table (potentially millions of rows) to O(log N + k) (**100×–1000× faster**, eliminates lock contention). Chapter-open 7d unique count becomes a covering index scan (**3×–10× faster** on popular stories).

3. **`hw_social_post_comments`** — Eliminates full comment table scan during `hw_social_recalc_community_reputation` (fired on every comment & vote) and covers visible comment listing:
   ```sql
   ALTER TABLE {wp_prefix}hw_social_post_comments
     ADD INDEX idx_author_status_post (author_id, status, post_id),
     ADD INDEX idx_post_status_created (post_id, status, created_at);
   ```
   - **Expected speedup:** Reputation recalc drops from O(N) full table scan to covering index lookup (**20×–100× faster**); comment thread load avoids reading hidden/archived rows.

4. **Remaining `wp_login` Identity-Merge Tables (`hw_tracking_marks`, `hw_story_reviews`, `hw_chapter_likes`, `hw_review_votes`)** — Eliminates `type=ALL` scans during `hw_reader_store_merge` (`HearthWriteReaderStores.php`):
   ```sql
   ALTER TABLE {wp_prefix}hw_tracking_marks ADD INDEX idx_reader_key (reader_key);
   ALTER TABLE {wp_prefix}hw_story_reviews ADD INDEX idx_reader_key (reader_key);
   ALTER TABLE {wp_prefix}hw_chapter_likes ADD INDEX idx_reader_key (reader_key);
   ALTER TABLE {wp_prefix}hw_review_votes ADD INDEX idx_reader_key (reader_key);
   ```
   - **Expected speedup:** Converts 4 full table scans per guest→user login into O(log N + k) index seeks (**10×–500× faster** as tables grow).

### P1 — High (Eliminates Filesorts & Non-Covering Scans on Global Nav, Homepage, Social Feed, Explore)

5. **`hw_notifications`** — Replaces prefix-index penalty (`reader_key(120)`) on global nav unread badge (every logged-in page load) and inbox/dropdown ordering:
   ```sql
   ALTER TABLE {wp_prefix}hw_notifications
     ADD INDEX idx_reader_full_unread (reader_key, read_at),
     ADD INDEX idx_reader_full_created (reader_key, created_at);
   ```
   - **Why:** `VARCHAR(191)` fits within InnoDB's 767/3072-byte key limit in `utf8mb4` without truncation. Full-column indexing turns `COUNT(*) WHERE reader_key=%s AND read_at IS NULL` into `Using index` (zero clustered table lookups) and eliminates `Using filesort` on `ORDER BY created_at DESC LIMIT 8`.
   - **Expected speedup:** **3×–10× faster** on heavy notification users; removes PK I/O from every authenticated request.

6. **`hw_reader_interactions`** — Eliminates `Using filesort` on logged-in Homepage rails, accelerates Explore 24-card shelf hydration, and covers per-value status counts:
   ```sql
   ALTER TABLE {wp_prefix}hw_reader_interactions
     ADD INDEX idx_reader_type_updated_story (reader_key, interaction_type, updated_at, story_id),
     ADD INDEX idx_reader_type_story (reader_key, interaction_type, story_id),
     ADD INDEX idx_story_type_value (story_id, interaction_type, interaction_value);
   ```
   - **Expected speedup:** Homepage affinity/followed rails become index-only (`Using index`) without filesort (**3×–8× faster**); Explore shelf-status batch lookup probes exact `(reader_key, type, story_id)` keys instead of scanning all a reader's shelved stories.

7. **`hw_social_posts`** — Aligns Social Feed (`For You`, `Following`, `Communities`), Community Room, Profile Posts tab, and 7-day community activity counts with `status = 'visible'`:
   ```sql
   ALTER TABLE {wp_prefix}hw_social_posts
     ADD INDEX idx_status_audience_created (status, audience, created_at),
     ADD INDEX idx_community_status_created (community_id, status, created_at),
     ADD INDEX idx_author_status_created (author_id, status, created_at);
   ```
   - **Expected speedup:** Eliminates post-filtering table lookups on feed pagination and makes Community Room `COUNT(*)` and 7-day browse activity counts index-only (**3×–15× faster**).

### P2 — Medium (Story Reviews, DM Unread Covering, Chapter Comments)

8. **`hw_story_reviews`** — Eliminates `Using filesort` on story & profile review lists and makes star-rating histogram index-only:
   ```sql
   ALTER TABLE {wp_prefix}hw_story_reviews
     ADD INDEX idx_story_updated (story_id, updated_at),
     ADD INDEX idx_story_score_updated (story_id, net_score, updated_at),
     ADD INDEX idx_user_updated (user_id, updated_at),
     ADD INDEX idx_story_rating (story_id, rating_overall);
   ```
   - **Expected speedup:** Eliminates `Using filesort` on `hw_review_store_rows_for_story` and `hw_review_store_rows_for_user`; `hw_review_store_star_counts` avoids scanning `LONGTEXT review_html` pages (**3×–10× faster** on high-review stories).

9. **`hw_dm_messages`** — Makes unread DM `COUNT(*)` (`hw_dm_unread_count_for_user`, `hw_dm_thread_unread_count`) index-only:
   ```sql
   ALTER TABLE {wp_prefix}hw_dm_messages
     ADD INDEX idx_conv_id_sender (conversation_id, id, sender_id);
   ```
   - **Expected speedup:** Avoids reading message `TEXT body` pages during global-nav unread badge calculation (**2×–5× faster**).

10. **`hw_chapter_comments`** — Covers approved comment counts and thread reads without touching `LONGTEXT content` for unapproved/hidden rows:
    ```sql
    ALTER TABLE {wp_prefix}hw_chapter_comments
      ADD INDEX idx_chapter_status_created (chapter_id, status, created_at);
    ```
    - **Expected speedup:** `hw_chapter_discussion_comment_count` becomes `Using index` (**2×–5× faster**).

---

## 3. Ready-to-Review Additive Migration Proposal (`infra/migrations/0009-perf-composite-indexes.php`)

> **Do NOT apply without Tre's approval.** Per `infra/migrations/README.md`, when approved:
> 1. Create `infra/migrations/0009-perf-composite-indexes.php` using the code below.
> 2. Mirror the new `KEY` declarations in each owning module's `CREATE TABLE` DDL (`HearthWriteMessages.php`, `HearthWriteTracking1.php`, `HearthWriteSocialSchema.php`, `HearthWriteNotifications.php`, `HearthWriteCoreStorage.php`, `HearthWriteReviewStore.php`, `HearthWriteChapterDiscussion.php`) so fresh installs match migrated DBs.
> 3. Bump `HW_SCHEMA_VERSION` from `8` to `9` in `HearthWriteSchema.php`.
> 4. Verify with `php infra/bin/hw-infra.php migrate --dry-run` and `php infra/bin/hw-infra.php drift --ci`, then run `--apply`.

```php
<?php
/**
 * 0009 — Performance composite indexes (Phase 4C audit).
 *
 * Strictly additive, idempotent index additions across hot custom hw_* tables:
 * - hw_dm_conversations:   idx_user_a_last, idx_user_b_last
 * - hw_dm_messages:        idx_conv_id_sender
 * - hw_tracking_events:    idx_reader_key, idx_story_event_time_reader
 * - hw_tracking_marks:     idx_reader_key
 * - hw_social_posts:       idx_status_audience_created, idx_community_status_created, idx_author_status_created
 * - hw_social_post_comments: idx_author_status_post, idx_post_status_created
 * - hw_notifications:      idx_reader_full_unread, idx_reader_full_created
 * - hw_reader_interactions: idx_reader_type_updated_story, idx_reader_type_story, idx_story_type_value
 * - hw_story_reviews:      idx_reader_key, idx_story_updated, idx_story_score_updated, idx_user_updated, idx_story_rating
 * - hw_chapter_likes:      idx_reader_key
 * - hw_review_votes:       idx_reader_key
 * - hw_chapter_comments:   idx_chapter_status_created
 *
 * No columns modified; no existing indexes dropped. Safe to re-run.
 * @see docs/architecture/db-index-audit.md
 */

return [
    'label' => 'Phase 4C performance composite indexes',
    'up' => static function () {
        global $wpdb;

        $specs = [
            // P0 — DM inbox & global-nav unread badge
            ['hw_dm_conversations',     'idx_user_a_last',               '(user_a, last_message_at)'],
            ['hw_dm_conversations',     'idx_user_b_last',               '(user_b, last_message_at)'],

            // P0 — Tracking event 7d unique readers + wp_login merge
            ['hw_tracking_events',      'idx_reader_key',                '(reader_key)'],
            ['hw_tracking_events',      'idx_story_event_time_reader',   '(story_id, event_type, created_at, reader_key)'],
            ['hw_tracking_marks',       'idx_reader_key',                '(reader_key)'],

            // P0 — Social reputation recalc + comment listing
            ['hw_social_post_comments', 'idx_author_status_post',        '(author_id, status, post_id)'],
            ['hw_social_post_comments', 'idx_post_status_created',       '(post_id, status, created_at)'],

            // P0 — Remaining wp_login identity merge tables
            ['hw_story_reviews',        'idx_reader_key',                '(reader_key)'],
            ['hw_chapter_likes',        'idx_reader_key',                '(reader_key)'],
            ['hw_review_votes',         'idx_reader_key',                '(reader_key)'],

            // P1 — Notifications full-column covering/sort indexes
            ['hw_notifications',        'idx_reader_full_unread',        '(reader_key, read_at)'],
            ['hw_notifications',        'idx_reader_full_created',       '(reader_key, created_at)'],

            // P1 — Reader interactions homepage rails, Explore hydration, value counts
            ['hw_reader_interactions',  'idx_reader_type_updated_story', '(reader_key, interaction_type, updated_at, story_id)'],
            ['hw_reader_interactions',  'idx_reader_type_story',         '(reader_key, interaction_type, story_id)'],
            ['hw_reader_interactions',  'idx_story_type_value',          '(story_id, interaction_type, interaction_value)'],

            // P1 — Social feeds, community room, profile posts
            ['hw_social_posts',         'idx_status_audience_created',   '(status, audience, created_at)'],
            ['hw_social_posts',         'idx_community_status_created',  '(community_id, status, created_at)'],
            ['hw_social_posts',         'idx_author_status_created',     '(author_id, status, created_at)'],

            // P2 — Story reviews sorting & covering star histogram
            ['hw_story_reviews',        'idx_story_updated',             '(story_id, updated_at)'],
            ['hw_story_reviews',        'idx_story_score_updated',       '(story_id, net_score, updated_at)'],
            ['hw_story_reviews',        'idx_user_updated',              '(user_id, updated_at)'],
            ['hw_story_reviews',        'idx_story_rating',              '(story_id, rating_overall)'],

            // P2 — DM unread covering + chapter comment counts
            ['hw_dm_messages',          'idx_conv_id_sender',            '(conversation_id, id, sender_id)'],
            ['hw_chapter_comments',     'idx_chapter_status_created',    '(chapter_id, status, created_at)'],
        ];

        $added = [];
        $skipped = [];

        foreach ($specs as [$suffix, $index_name, $cols_sql]) {
            $table = $wpdb->prefix . $suffix;

            // Skip tables that have not been lazily installed yet.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
                $skipped[] = "{$suffix}.{$index_name} (table absent)";
                continue;
            }

            // Idempotency: skip if index already exists.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $exists = $wpdb->get_results(
                $wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name = %s', $table, $index_name),
                ARRAY_A
            );
            if (!empty($exists)) {
                $skipped[] = "{$suffix}.{$index_name} (exists)";
                continue;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $ok = $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD INDEX %i {$cols_sql}", $table, $index_name));
            if ($ok === false) {
                throw new RuntimeException(sprintf(
                    'Failed adding index %s.%s: %s',
                    $table,
                    $index_name,
                    (string) $wpdb->last_error
                ));
            }
            $added[] = "{$suffix}.{$index_name}";
        }

        return [
            'added' => $added,
            'skipped' => $skipped,
        ];
    },
];
```

---

## 4. Verification Plan (Post-Approval)

Once Tre approves and applies `0009-perf-composite-indexes.php` on local MariaDB:

1. Run `EXPLAIN` on Q4, Q8, Q9, Q11, Q12, Q13, Q14, Q15, Q16, Q18 before/after and confirm:
   - `hw_dm_conversations` shifts from `type=ALL` to `index_merge` (`idx_user_a_last, idx_user_b_last`).
   - `hw_tracking_events` login merge shifts from `type=ALL` to `ref` (`idx_reader_key`); 7d unique count shows `Using index`.
   - `hw_notifications` unread count shows `Using index`; recent list drops `Using filesort`.
   - `hw_reader_interactions` homepage rails drop `Using filesort` and show `Using index`.
   - `hw_social_post_comments` reputation query shifts from `type=ALL` to `ref` + `Using index`.
2. Run `php infra/bin/hw-infra.php drift --ci` to confirm installer DDL parity and `HW_SCHEMA_VERSION = 9`.
3. Optionally, in a follow-up cleanup PR after verifying the new full-column `hw_notifications` indexes in production, drop the superseded prefix indexes `idx_reader_created (reader_key(120), created_at)` and `idx_reader_unread (reader_key(120), read_at)` to reclaim write overhead.
