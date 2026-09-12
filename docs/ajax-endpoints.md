# Hearthwrite AJAX endpoints

Engineering reference for **all `admin-ajax.php` actions** registered by the Hearthwrite child theme. Chapter HTML streaming uses **REST** (`hearthwrite/v1/chapter-reader/{id}`) — not covered here; see [`chapter-reader.md`](chapter-reader.md).

**Primary sources**

| Module | File |
|--------|------|
| Interactions, reviews, lists, likes, story view | [`HearthWriteCoreSystems.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCoreSystems.php) |
| Chapter read tracking | [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php) |
| Chapter discussion + emoji | [`HearthWriteChapterDiscussion.php`](../wp-content/themes/kadence-child/PHP/HearthWriteChapterDiscussion.php) |
| Fan/community metrics recalc | [`HearthWriteMetricsEngine.php`](../wp-content/themes/kadence-child/PHP/HearthWriteMetricsEngine.php) |

Related: [`interaction-system.md`](interaction-system.md), [`tracking-system.md`](tracking-system.md), [`database-schema.md`](database-schema.md), [`pods-schema.md`](pods-schema.md).

---

## Transport and conventions

| Item | Value |
|------|--------|
| **URL** | `admin_url('admin-ajax.php')` — localized as `HearthwriteCore.ajaxUrl`, `HearthwriteChapter.ajaxUrl`, or `HearthWriteChapterReader.ajaxUrl` |
| **Method** | `POST` |
| **Body** | `application/x-www-form-urlencoded` or `multipart/form-data` (`FormData`) |
| **Action param** | `action` = handler name (e.g. `hw_toggle_interaction`) |
| **Nonce** | Almost all endpoints: `nonce` verified with `check_ajax_referer('hw_story_nonce', 'nonce')` |
| **Guest support** | Every handler below registers **`wp_ajax_nopriv_*`** — logged-out readers work via **`hw_guest_key`** cookie |

### Standard JSON envelope

WordPress helpers produce:

```json
{ "success": true, "data": { } }
```

```json
{ "success": false, "data": { "message": "Human-readable error" } }
```

Core interaction handlers sometimes use **`hw_json_success()` / `hw_json_fail()`** — same shape. Failed nonce checks return **`-1`** or **`403`** before the handler runs (WordPress default).

### Reader identity

| Function | Behavior |
|----------|----------|
| `hw_current_user_or_guest_key()` | Logged-in → `user_{id}`; else persistent `guest_{uuid}` cookie |
| `hw_tracking_reader_key()` | Alias of above when Core is loaded |
| `hw_lists_reader_key()` | Same for custom lists |

Login merge: `hw_merge_guest_identity_on_login` re-keys table rows and meta from `guest_*` → `user_{id}`.

### Frontend config objects

| Object | Enqueued when | Fields |
|--------|---------------|--------|
| **`HearthwriteCore`** | Story pages (`hw_enqueue_core_frontend_data` or `functions.php` inline) | `ajaxUrl`, `nonce` |
| **`HearthwriteChapter`** | Singular `chapter` (inline tracking script) | `ajaxUrl`, `nonce`, `chapterId`, `storyId`, `autoCompleteDelaySeconds`, … |
| **`HearthWriteChapterReader`** | Chapter reader JS (`functions.php` / hero) | `ajaxUrl`, `likeNonce`, `discussionNonce`, `discussionActions`, `restBase`, … |

---

## Endpoint index

| Action | Module | Guest | Primary UI |
|--------|--------|-------|------------|
| `hw_toggle_interaction` | Core | Yes | Story hero — follow / favorite |
| `hw_set_reader_status` | Core | Yes | Story hero — shelf status |
| `hw_track_story_view` | Core | Yes | Story page load |
| `hw_submit_review` | Core | Yes | Story hero — review modal |
| `hw_get_custom_lists` | Core | Yes | Story hero — “Add to list” |
| `hw_create_custom_list` | Core | Yes | Story hero — new list |
| `hw_toggle_custom_list_story` | Core | Yes | Story hero — list membership |
| `hw_toggle_chapter_like` | Core | Yes | Story chapter list + chapter reader |
| `hw_toggle_review_upvote` | Core | Yes | Legacy upvote-only API (prefer `hw_vote_review`) |
| `hw_vote_review` | Core | Yes | Story hero — review ↑/↓ |
| `hw_track_chapter_open` | Tracking | Yes | Singular chapter inline tracker |
| `hw_track_scroll_milestone` | Tracking | Yes | Chapter scroll milestones |
| `hw_complete_chapter` | Tracking | Yes | Chapter completion |
| `hw_track_chapter_time` | Tracking | Yes | Chapter dwell pings |
| `hw_get_chapter_comments` | Discussion | Yes | Chapter reader discussion |
| `hw_submit_chapter_comment` | Discussion | Yes | Chapter reader discussion |
| `hw_vote_chapter_comment` | Discussion | Yes | Chapter reader discussion |
| `hw_get_chapter_emoji_reactions` | Discussion | Yes | Chapter reader emoji bar |
| `hw_set_chapter_emoji_reaction` | Discussion | Yes | Chapter reader emoji bar |
| `hw_recalculate_story_metrics` | Metrics | Yes* | Debug / manual recalc |

\*Registered for guests; treat as **operator-only** in production (see scaling/security).

---

## Interactions: follow and favorite

### `hw_toggle_interaction`

| | |
|--|--|
| **Purpose** | Toggle **follow** or **favorite** for the current reader on a story. |
| **Request flow** | Browser → `admin-ajax.php` → nonce → resolve story → `hw_find_interaction` → delete CPT or `hw_create_interaction` → recount aggregate → JSON. |
| **POST fields** | `action`, `nonce`, **`story_id`** (required), **`type`** = `follow` \| `favorite` |
| **Nonce** | `hw_story_nonce` |
| **Auth** | Guest + logged-in; keyed by `hw_current_user_or_guest_key()` |
| **Success `data`** | `active` (bool), `type`, `follow_count`, `favorite_count` |
| **Frontend** | [`HearthWriteStoryFrontendJS.js`](../wp-content/themes/kadence-child/JS/HearthWriteStoryFrontendJS.js) — `post("hw_toggle_interaction", { type })`; auto-includes `story_id` from `[data-hw-story-root]` |
| **Helpers** | `hw_find_interaction`, `hw_create_interaction`, `hw_db_count_interactions`, `hw_get_story_id_from_request` |
| **Writes** | **`hw_reader_interactions`** upsert/delete via CPT lifecycle; **`story_interaction`** CPT; story meta **`follow_count`** / **`favorite_count`**; on create → `do_action('hw_interaction_event', …, 'added', …)` → tracking may insert **`hw_tracking_events`** for `follow` |
| **Scaling** | O(1) per request; `hw_db_count_interactions` COUNT on toggle — acceptable at story scale; avoid hammering without debounce on UI |

---

## Reader status

### `hw_set_reader_status`

| | |
|--|--|
| **Purpose** | Set or clear the reader’s **shelf status** (Want to Read, Currently Reading, etc.). |
| **Request flow** | Nonce → story → validate status → find/create/delete `reader_status` interaction → update CPT meta + table row → adjust `{status}_count` meta → JSON. |
| **POST fields** | `action`, `nonce`, **`story_id`**, **`status`** = `want_to_read` \| `currently_reading` \| `on_hold` \| `dropped` \| `completed` \| **`none`** (clears) |
| **Nonce** | `hw_story_nonce` |
| **Auth** | Guest + logged-in |
| **Success `data`** | `status`, `want_to_read_count`, `currently_reading_count`, `on_hold_count`, `dropped_count`, `completed_count` |
| **Frontend** | Story frontend — `data-hw-action="set-reader-status"` → `post("hw_set_reader_status", { status })` |
| **Helpers** | `hw_find_interaction`, `hw_create_interaction`, `hw_db_upsert_interaction` |
| **Writes** | CPT `interaction_reader_status`; table row with **`interaction_value`** = status slug; incremental story meta `*_count`; delete path uses `wp_delete_post` → `hw_emit_interaction_removed_event` |
| **Scaling** | O(1); status histogram is denormalized — use `hw_recalculate_reader_status_counts` for repair, not per page view |

---

## Story view tracking

### `hw_track_story_view`

| | |
|--|--|
| **Purpose** | Increment **total_views**; optionally **unique_views** + create **`view`** interaction once per browser per story (cookie-gated). |
| **Request flow** | Nonce → story → bump `total_views` → if cookie `hw_viewed_story_{id}` absent, set cookie, bump `unique_views`, maybe `hw_create_interaction(..., 'view')` → JSON. |
| **POST fields** | `action`, `nonce`, **`story_id`** |
| **Nonce** | `hw_story_nonce` |
| **Auth** | Guest + logged-in |
| **Success `data`** | `total_views`, `unique_views` |
| **Frontend** | Story frontend — `post("hw_track_story_view")` on load (fire-and-forget) |
| **Helpers** | `hw_get_int_meta`, `hw_set_int_meta`, `hw_find_interaction`, `hw_create_interaction` |
| **Writes** | Story meta only (+ optional `story_interaction` + table row for first unique view per cookie) |
| **Scaling** | Called once per story page load per session; cookie prevents duplicate unique inflation from same browser |

---

## Reviews and ratings

### `hw_submit_review`

| | |
|--|--|
| **Purpose** | Create or update the reader’s **single review** per story (star fields, recommend, text). |
| **Request flow** | Nonce → story → `hw_find_interaction(..., 'review')` or create → update CPT meta from POST → delta-update story rating aggregates → JSON. |
| **POST fields** | `action`, `nonce`, **`story_id`**, optional: **`interaction_rating_overall`**, **`interaction_rating_story`**, **`interaction_rating_characters`**, **`interaction_rating_worldbuilding`**, **`interaction_rating_writing`**, **`interaction_rating_pacing`** (0–5), **`interaction_recommend`** (`1` / other), **`interaction_review`** (HTML, kses’d) |
| **Nonce** | `hw_story_nonce` |
| **Auth** | Guest + logged-in (one review row per `reader_key`) |
| **Success `data`** | `rating_count`, `rating_weighted`, `rating_subcategory_composite`, `recommend_count`, `not_recommend_count`, `recommend_percent` |
| **Frontend** | Story frontend — review form sets `action=hw_submit_review` on submit |
| **Helpers** | `hw_clean_rating`, `hw_is_valid_rating_value`, `hw_find_interaction`, `hw_create_interaction` |
| **Writes** | **`story_interaction`** review CPT meta; **`hw_reader_interactions`**; story meta `rating_*`, `hw_rating_*_sum/count`, `recommend_*`; **first** create fires `hw_interaction_event` → tracking event type **`review`** |
| **Scaling** | Edit path updates aggregates incrementally (no full review scan); avoid submitting on every star hover — debounce in UI |

### `hw_vote_review`

| | |
|--|--|
| **Purpose** | Set **upvote (+1)**, **downvote (-1)**, or **clear** vote on a review post. |
| **Request flow** | Nonce → validate review CPT → read existing vote row → insert/update/delete in **`hw_review_votes`** → adjust review meta counts → JSON. |
| **POST fields** | `action`, `nonce`, **`review_id`**, **`vote_value`** = `1` \| `-1` (same value again = clear) |
| **Nonce** | `hw_story_nonce` |
| **Auth** | Guest + logged-in |
| **Success `data`** | `review_id`, `active` (current vote: `1`, `-1`, or `0`), `upvotes`, `downvotes`, `net_score` |
| **Frontend** | Story frontend — `data-hw-action="vote-review"` with `data-vote-value` |
| **Helpers** | `hw_db_get_review_vote`, `hw_db_set_review_vote`, `hw_db_delete_review_vote` |
| **Writes** | Table **`hw_review_votes`**; review meta `hw_review_upvote_count`, `hw_review_downvote_count`, `hw_review_net_score` |
| **Scaling** | O(1); UNIQUE `(review_id, reader_key)` |

### `hw_toggle_review_upvote`

| | |
|--|--|
| **Purpose** | **Legacy** binary upvote toggle (no downvote). Prefer **`hw_vote_review`** in new UI. |
| **POST fields** | `action`, `nonce`, **`review_id`** |
| **Success `data`** | `active`, `review_id`, `upvote_count`, `upvotes`, `downvotes`, `net_score` |
| **Writes** | Same table/meta as `hw_vote_review` |
| **Frontend** | Story frontend maps `toggle-review-upvote` to vote flow in some builds — verify which action is sent before changing handler |

---

## Custom reader lists

### `hw_get_custom_lists`

| | |
|--|--|
| **Purpose** | List all custom shelves for the current reader; flag whether a **story** is on each list. |
| **POST fields** | `action`, `nonce`, optional **`story_id`** |
| **Success `data`** | `lists[]` — each: `id` (`list_{n}`), `label`, `stories`, `active`, `count` |
| **Frontend** | Story frontend — menus call on open / refresh |
| **Helpers** | `hw_get_user_custom_lists`, `hw_lists_reader_key` |
| **Writes** | Read-only |
| **Scaling** | One query per list header + items; fine for typical list counts |

### `hw_create_custom_list`

| | |
|--|--|
| **Purpose** | Create a new named list for the reader. |
| **POST fields** | `action`, `nonce`, **`name`** (non-empty) |
| **Success `data`** | `list` object |
| **Writes** | **`hw_reader_lists`** INSERT |
| **Errors** | Empty name; insert failure |

### `hw_toggle_custom_list_story`

| | |
|--|--|
| **Purpose** | Add or remove a story from a list. |
| **POST fields** | `action`, `nonce`, **`story_id`**, **`list_id`** (e.g. `list_12` or `12`) |
| **Success `data`** | `active`, `list`, `count` |
| **Helpers** | `hw_toggle_story_in_custom_list`, `hw_parse_custom_list_id` |
| **Writes** | **`hw_reader_list_items`** INSERT/DELETE; story meta **`hw_custom_list_add_count`** incremented on add only |
| **Scaling** | O(1) per toggle |

---

## Chapter likes

### `hw_toggle_chapter_like`

| | |
|--|--|
| **Purpose** | Toggle **heart/like** on a chapter (table-backed, not `story_interaction`). |
| **POST fields** | `action`, `nonce`, **`chapter_id`** |
| **Success `data`** | `active`, `chapter_id`, `like_count` |
| **Frontend** | Story frontend (`toggle-chapter-like`); chapter reader (`postToggleChapterLike` — uses `likeNonce` / `HearthwriteCore.nonce`) |
| **Helpers** | `hw_db_get_chapter_like`, `hw_db_insert_chapter_like`, `hw_db_delete_chapter_like` |
| **Writes** | **`hw_chapter_likes`**; chapter meta **`hw_chapter_like_count`** |
| **Scaling** | O(1); UNIQUE `(chapter_id, reader_key)` |

---

## Chapter read tracking

Handlers in [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php). Client: inline script on handle **`hw-chapter-tracking`** → global **`HearthwriteChapter`** (singular `chapter` pages).

Shared POST fields (all tracking actions):

| Field | Required | Notes |
|-------|----------|--------|
| `action` | Yes | See per-action below |
| `nonce` | Yes | `hw_story_nonce` |
| `chapter_id` | Yes | Must be published `chapter` |
| `story_id` | No | Logged/debug; server resolves via `hw_chapter_get_story_id()` |
| `session_id` | Recommended | Client session from `localStorage` (`hw_story_session_{storyId}`) |

**Auth:** `hw_tracking_reader_key()` (guest cookie or user).

**Side effect (hot path):** Most successful tracking calls run **`hw_tracking_recalc_discovery($story_id)`** — writes many discovery meta keys; see [`discovery-ranking.md`](discovery-ranking.md).

### `hw_track_chapter_open`

| | |
|--|--|
| **Purpose** | Record chapter open: progress meta, session, uniques, retention, recent opens, bounce refresh. |
| **Extra POST** | `session_id` |
| **Requires** | `chapter_progress` interaction ideal but not mandatory — open counts still increment without `$pid` |
| **Success `data`** | `chapter_id`, `story_id`, `open_count`, `chapter_unique_reader_count`, `story_unique_reader_count`, `chapter_order` |
| **Helpers** | `hw_get_reader_progress_interaction`, `hw_tracking_unique`, `hw_tracking_retention`, `hw_tracking_recent`, `hw_tracking_session`, `hw_tracking_eng_touch_open` |
| **Writes** | Chapter meta `hw_chapter_open_count`; marks **`hw_tracking_marks`**; state **`hw_tracking_state`**; progress meta `last_read_chapter_id`, `last_read_at`; story/chapter unique counters; **`hw_tracking_recalc_discovery`** |
| **Scaling** | **High volume** — one call per chapter view; marks use `INSERT IGNORE`; discovery recalc is the main cost — consider throttling recalc in extreme scale |

### `hw_track_scroll_milestone`

| | |
|--|--|
| **Purpose** | Record scroll depth **25 / 50 / 75 / 90**; at 90 may complete chapter. |
| **Extra POST** | **`milestone`** (25\|50\|75\|90), `session_id` |
| **Requires** | Valid **`chapter_progress`** interaction — errors if missing |
| **Success `data`** | `chapter_id`, `story_id`, `milestone`, `counted`, `completed` |
| **Writes** | Marks per milestone; chapter/story scroll count meta; state milestone; may call **`hw_tracking_complete`** at 90 |
| **Scaling** | Up to 4 calls per chapter per reader (idempotent marks); client debounces via `milestoneSent` flags |

### `hw_complete_chapter`

| | |
|--|--|
| **Purpose** | Explicit completion (also triggered from milestone 90 / auto-complete timer). |
| **Extra POST** | `session_id` |
| **Success `data`** | `chapter_id`, `story_id`, `completed` (true), `counted_now` (first-time completion flag) |
| **Writes** | Progress meta `last_completed_chapter_id`, `last_completed_at`; completion marks; **`hw_tracking_recent(..., 'completion')`**; discovery recalc |
| **Scaling** | Idempotent completion marks — safe to retry |

### `hw_track_chapter_time`

| | |
|--|--|
| **Purpose** | Accumulate **active read seconds** (client batches; server caps per request). |
| **Extra POST** | **`seconds`** (1–300), `session_id` |
| **Success `data`** | `chapter_id`, `story_id`, `seconds_added` |
| **Writes** | Progress meta `total_time_spent_seconds`, `last_time_ping_at`; state `active_seconds`; session row; chapter + story `hw_total_time_spent_seconds`; discovery recalc |
| **Scaling** | Client flushes every **15s** pending + interval; **max 300s** per request prevents abuse; use `keepalive` fetches on unload |

---

## Chapter discussion and reactions

Handlers in [`HearthWriteChapterDiscussion.php`](../wp-content/themes/kadence-child/PHP/HearthWriteChapterDiscussion.php). Client: [`HearthWriteChapterReader.js`](../wp-content/themes/kadence-child/JS/HearthWriteChapterReader.js) via `discussionNonce` / `discussionActions`.

### `hw_get_chapter_comments`

| | |
|--|--|
| **Purpose** | Load approved threaded comments for a chapter. |
| **POST fields** | `action`, `nonce`, **`chapter_id`** |
| **Success `data`** | `comments[]` — `id`, `parent_id`, `content`, `up_count`, `down_count`, `score`, `created_at`, `my_vote`, `author` |
| **Writes** | Read-only (`hw_chapter_comments`, join votes for `my_vote`) |
| **Scaling** | Full thread per chapter — consider pagination if threads grow large (not implemented) |

### `hw_submit_chapter_comment`

| | |
|--|--|
| **Purpose** | Post top-level comment or reply. |
| **POST fields** | `action`, `nonce`, **`chapter_id`**, **`story_id`** (validated against chapter), optional **`parent_id`**, **`content`** (max 5000 chars) |
| **Rate limit** | Transient `hw_cd_submit_{md5(reader_key)}` — max **9** submits per 60s |
| **Success `data`** | `comment` object (new row) |
| **Writes** | **`hw_chapter_comments`** INSERT (`status=approved`) |
| **Scaling** | Burst limiter reduces spam; guests allowed |

### `hw_vote_chapter_comment`

| | |
|--|--|
| **Purpose** | Up/down vote on a comment; same vote again clears. |
| **POST fields** | `action`, `nonce`, **`comment_id`**, **`chapter_id`**, **`vote_value`** = `1` \| `-1` |
| **Success `data`** | `comment_id`, `active`, `my_vote`, `upvotes`, `downvotes`, `net_score`, `score` |
| **Helpers** | `hw_chapter_discussion_recount_comment_votes` |
| **Writes** | **`hw_chapter_comment_votes`**; updates denormalized `up_count` / `down_count` on comment row |

### `hw_get_chapter_emoji_reactions`

| | |
|--|--|
| **Purpose** | Fetch emoji counts + current reader’s reaction. |
| **POST fields** | `action`, `nonce`, **`chapter_id`** |
| **Success `data`** | `counts[]` (`emoji`, `count`), `mine` (string or empty) |
| **Writes** | Read-only (`hw_chapter_emoji_reactions`) |

### `hw_set_chapter_emoji_reaction`

| | |
|--|--|
| **Purpose** | Set, change, or **toggle off** (same emoji again) the reader’s single chapter reaction. |
| **POST fields** | `action`, `nonce`, **`chapter_id`**, **`story_id`**, **`emoji`** (must be in `hw_chapter_discussion_allowed_emojis()`) |
| **Success `data`** | Same shape as get (full payload refresh) |
| **Writes** | **`hw_chapter_emoji_reactions`** — UNIQUE `(chapter_id, reader_key)` |
| **Frontend** | Must stay in sync with `discussionEmojiCatalog()` in JS |
| **Scaling** | O(1); one row per reader per chapter |

---

## Metrics (admin / debug)

### `hw_recalculate_story_metrics`

| | |
|--|--|
| **Purpose** | Run **`hw_calculate_story_metrics($story_id)`** — fan strength, loyalty, community activity, etc. |
| **POST fields** | `action`, `nonce`, **`story_id`** |
| **Success `data`** | Metrics array (`fan_strength`, `fan_loyalty`, `avg_fan_strength`, `avg_fan_loyalty`, `community_activity`, `hidden_gem`, …) |
| **Writes** | Story meta `hw_fan_strength_score`, `hw_fan_loyalty_score`, `hw_avg_fan_*`, `hw_community_activity_score`, `hw_metrics_last_calculated`, `hw_fan_counter` |
| **Auth note** | Registered for **nopriv** but has **no capability check** — restrict via environment or remove nopriv in production if exposed |
| **Scaling** | Scans interaction aggregates for one story — avoid public abuse; default path sets **`hw_metrics_dirty`** on interaction events unless `HW_METRICS_REALTIME_RECALC` |

---

## Cross-cutting hooks

| Hook | When | Consumers |
|------|------|-----------|
| **`hw_interaction_event`** | `hw_create_interaction` (`added`) or CPT delete (`removed`) | Tracking: `hw_tracking_handle_interaction_event` → `hw_tracking_events` for types in filter default **`follow`**, **`review`**; `hw_tracking_recalc_discovery`; metrics dirty/recalc |

Review **edits** via `hw_submit_review` do **not** re-fire this hook (only first CPT creation does).

---

## Error and debugging checklist

| Symptom | Likely cause |
|---------|----------------|
| Response `-1` / 403 | Bad or missing **`nonce`**; stale cached page |
| `HearthwriteCore missing` | Story JS loaded without localize / inline shim |
| `Could not load reader progress` | `hw_track_scroll_milestone` without prior `chapter_progress` row |
| `Invalid time amount` | `seconds` ≤ 0 or > 300 on `hw_track_chapter_time` |
| Duplicate follow counts | Run integrity repair / dedupe — see `hw_run_integrity_repair` |
| Emoji mismatch | PHP allowlist ≠ JS `discussionEmojiCatalog()` |

---

## Security summary

1. **Shared nonce** `hw_story_nonce` — rotate by invalidating cached HTML when rotating secrets is not enough; all enqueues must use the same action name.
2. **No CAPTCHA** on discussion — rate limit transient only on comment submit.
3. **Guest write** — All reader endpoints accept guests; identity is cookie-based.
4. **Sanitization** — IDs `absint`; ratings bounded; review HTML `wp_kses_post`; comments `sanitize_textarea_field`.
5. **Metrics AJAX** — Treat as sensitive if nopriv remains enabled.

### Rate-limit coverage (`hw_rate_limit_*`)

Shared helper: [`PHP/HearthWriteRateLimit.php`](../wp-content/themes/kadence-child/PHP/HearthWriteRateLimit.php).

| Action / bucket | Endpoint area | Covered? |
|-----------------|---------------|----------|
| `toggle_interaction` | follow / favorite | yes |
| `submit_review` | reviews | yes |
| `create_list` | custom lists | yes |
| `chapter_comment` | chapter discussion | yes |
| `chapter_comment_vote` | chapter comment votes | yes |
| `chapter_like` | chapter likes | yes |
| `chapter_emoji` | chapter emoji reactions | yes |
| `review_upvote` / `vote_review` | review votes | yes |
| `community_*` | topic / reply / vote / react / report | yes |
| `profile_save` | profile RPG save | yes |
| `save_support_url` | monetization scaffold | yes |
| `ad_chapter_*` | studio chapter save/import | yes |
| `hw_import_parse_url` / `hw_import_fetch_url_chunk` | Create Story URL import | yes (6/hour · 20/min) |
| `ad_chapter_import_chunk` | Chapters panel URL body chunks | yes |
| `ad_community_report` | studio community | yes |
| `arena_save_draft` / `arena_submit` / `arena_vote` | Weekly Prompts | yes |
| chapter track / open | tracking | **no** (high volume; server idempotent) |
| story view | view tracking | **no** |

---

## Weekly Prompts

| Action | Auth | Nonce | Notes |
|--------|------|-------|-------|
| `hw_arena_save_draft` | Logged-in | `hw_arena_nonce` | Draft save; fails if published/frozen |
| `hw_arena_submit` | Logged-in | `hw_arena_nonce` | Publish response; word + spam gates |
| `hw_arena_vote` | Logged-in | `hw_arena_nonce` | Toggle vote; budget; no self-vote |
| `hw_arena_leaderboard` | Public | `hw_arena_nonce` | Transient-cached ranks |
| `hw_arena_report` | Logged-in | `hw_arena_nonce` | Report published entry |
| `hw_arena_admin_mod` | `edit_posts` | `hw_arena_nonce` | Hide / restore / feature / resolve reports |

See [`writing-arena.md`](writing-arena.md).

---

## Scaling summary

| Area | Risk | Mitigation in code |
|------|------|---------------------|
| Chapter tracking | Many requests per read | Idempotent marks; seconds cap 300; client batching 15s |
| `hw_tracking_recalc_discovery` | Heavy meta write per event | Runs on most tracking + some interactions; snapshot reads avoid this on browse |
| Review submit | Aggregate math per save | Incremental deltas, not full recount |
| Discussion load | Unbounded comment list | Operational moderation; future pagination |
| Story view | Per page load | Cookie dedupes unique views |
| Table growth | `hw_tracking_*`, votes, likes | Indexes on story/reader; archival not built-in |

---

## Launch roadmap endpoints (Waves 1–5)

| Action | Auth | Nonce | Notes |
|--------|------|-------|-------|
| `hw_ad_chapters_*` (list/get/save/reorder/delete) | Logged-in author | `hw_ad_chapters` | Chapter studio CRUD; save accepts optional `volume_id` / `arc_id` |
| `hw_ad_structure_list` | Story author | `hw_ad_chapters` | Nested volume → arc → chapter tree for studio rail |
| `hw_ad_volume_save` / `hw_ad_volume_delete` | Story author | `hw_ad_chapters` | Create/update/delete `story_volume`; delete moves chapters to Uncollected |
| `hw_ad_arc_save` / `hw_ad_arc_delete` | Story author | `hw_ad_chapters` | Create/update/delete `story_arc` under a volume |
| `hw_ad_chapter_assign_structure` | Story author | `hw_ad_chapters` | Set `chapter_volume_id` / `chapter_arc_id` on a chapter |
| `hw_notifications_mark_read` | Logged-in | `hw_story_nonce` | Marks all unread for `user_{id}` |
| `hw_notifications_save_prefs` | Logged-in | `hw_story_nonce` | Save in-app + email notification toggles (`prefs` JSON or per-key POST fields) |
| `hw_save_support_url` | Logged-in author | `hw_story_nonce` | Meta `hw_support_url` only — no payments |
| `hw_community_create_topic` | Logged-in | `hw_story_nonce` | Story/genre community topic (`tag` optional); **platform** suggestions via `scope_type=platform`, `scope_id=0` |
| `hw_community_create_reply` | Logged-in | `hw_story_nonce` | Reply to community topic (optional `parent_reply_id`) |
| `hw_community_vote` | Logged-in | `hw_story_nonce` | Up/down vote topic or reply |
| `hw_community_react` | Logged-in | `hw_story_nonce` | Toggle emoji reaction |
| `hw_community_report` | Logged-in | `hw_story_nonce` | Report topic/reply |
| `hw_community_join` | Logged-in (nopriv returns login) | `hw_story_nonce` | Join/leave community (`scope_type`, `scope_id`, optional `leave`) |
| `hw_community_list_members` | Public | `hw_story_nonce` | Paginated member roster (`limit`≤50, `offset`≤500); returns `members`, `total`, `has_more` |
| `hw_community_moderate` | Story author / admin | `hw_story_nonce` | Soft-hide or unhide topic/reply |
| `hw_ad_community_report_resolve` | Story author / admin | `hw_ad_community` | Studio: dismiss or hide+resolve report |
| `hw_profile_save` | Logged-in | `hw_story_nonce` | Save bio + digest opt-in (legacy) |
| `hw_profile_save_featured` | Logged-in | `hw_story_nonce` | Save bio, digest, showcase toggles, and featured badge pins (RPG profile) |
| `hw_profile_set_display_mode` | Logged-in | `hw_story_nonce` | Switch public profile display between `reader` and `author` |

### Create Story / Chapters import (URL)

| Action | Auth | Nonce | Notes |
|--------|------|-------|-------|
| `hw_import_parse_url` | Logged-in | `hw_create_story` | Story/TOC URL → session; certified RR/SH or best-effort generic; bodies may be pending |
| `hw_import_fetch_url_chunk` | Logged-in | `hw_create_story` | Fill next N chapter bodies on Create Story import session |
| `hw_import_parse_paste` / `hw_import_upload_file` | Logged-in | `hw_create_story` | Existing paste/file path (unchanged) |
| `hw_import_attest_rights` | Logged-in | `hw_create_story` | Rights attestation on import session |
| `hw_import_start_verification` / `hw_import_check_verification` | Logged-in | `hw_create_story` | Token challenge against evidence URL |
| `hw_import_check_publish_gate` | Story author | `hw_create_story` | Recompute ownership/discovery gate for a story |
| `hw_import_commit_draft` | Logged-in | `hw_create_story` | Create draft story + chapter drafts; persists provenance + verification meta |
| `hw_ad_chapter_import_parse` | Story author | `hw_ad_chapters` | Accepts `url` **or** paste/file; same adapter core |
| `hw_ad_chapter_import_fetch_chunk` | Story author | `hw_ad_chapters` | Chunked body fill for chapter-panel URL imports |
| `hw_ad_chapter_import_commit` | Story author | `hw_ad_chapters` | Append drafts; stamps fingerprints + story provenance when missing |
| `hw_story_reverify_start` / `hw_story_reverify_check` | Story author | `hw_ad_chapters` or `hw_story_nonce` | Post-commit ownership re-verify from Manage/Chapters |
| `hw_story_trust_report` | Public (logged-in preferred) | `hw_story_nonce` | Report stolen work with evidence URL |
| `hw_story_trust_staff_lookup` | `edit_others_posts` | `hw_story_nonce` | Lookup by source URL / content hash / title |

Shared module: `PHP/HearthWriteImportUrl.php`. Validator: `hw_import_validate_result($parsed, 'certified'|'best_effort')`. Trust: `PHP/HearthWriteStoryTrust.php`.

**REST:** `GET hearthwrite/v1/library/continue` — continue-reading items for current reader key (guest/user).

*Last reviewed against registered `wp_ajax_*` / `wp_ajax_nopriv_*` handlers in child theme PHP (22+ actions). REST chapter-reader documented separately.*
