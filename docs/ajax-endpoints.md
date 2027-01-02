# Hearthwrite AJAX endpoints

Engineering reference for **all `admin-ajax.php` actions** registered by the Hearthwrite child theme. Chapter HTML streaming uses **REST** (`hearthwrite/v1/chapter-reader/{id}`) — not covered here; see [`chapter-reader.md`](chapter-reader.md).

**Primary sources**

| Module | File |
|--------|------|
| Interactions, reviews, lists, likes, story view | [`HearthWriteCoreFoundation.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCoreFoundation.php) |
| Explore REST + React shortcode | [`HearthWriteExplore.php`](../wp-content/themes/kadence-child/PHP/HearthWriteExplore.php) (PHP grid: `HearthWriteExploreRender.php`) |
| Homepage / collections snapshots | [`HearthWriteHomeSnapshot.php`](../wp-content/themes/kadence-child/PHP/HearthWriteHomeSnapshot.php), [`HearthWriteCollectionsSnapshot.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCollectionsSnapshot.php) |

**REST (related):** `GET hw/v1/home` — hydrated homepage payload for the React island (`hw_home_build_public_payload()` in [`HearthWriteHomepage.php`](../wp-content/themes/kadence-child/PHP/HearthWriteHomepage.php)). See [`frontend-architecture.md`](frontend-architecture.md). Explore listing: `GET hw/v1/explore/stories`. Same route with `?count_only=1&preview_n=12`: cheap `{ total, preview:[{id,title,cover,cloth}] }` for the filter panel (5-minute `count:` transient; no cards/promos). Room flag on, same route with `?preview={story_id}`: one-story Room detail payload (plain-text chapter opening, no list query) — do not reuse `preview` for count. The shipped small-card story preview is **M1c** (`StoryModalM1c`), which hydrates from the list `CardDTO` (+ Home `h3.hero_meta` for Continue vs Start); it does not require this query. Library: `GET hw/v1/library`. Chapter stream: `GET hearthwrite/v1/chapter-reader/{id}`.
| Chapter read tracking | [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php) |
| Chapter discussion (emoji stubbed) | [`HearthWriteChapterDiscussion.php`](../wp-content/themes/kadence-child/PHP/HearthWriteChapterDiscussion.php) |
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
| **Nonce** | Default: `nonce` verified with `check_ajax_referer('hw_story_nonce', 'nonce')`. **Exceptions:** Weekly Prompts uses `hw_arena_nonce`; Jobs Board uses `hw_quest_board`; some Studio/create flows use dedicated nonces (`hw_create_story`, `hw_ad_*`, etc.) — see per-action docs below. |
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
| **`HearthwriteCore`** | PHP story/chapter/profile/library and PHP social rooms (`hw_enqueue_core_frontend_data`); skipped on React-owned hubs | `ajaxUrl`, `nonce` |
| **`HearthwriteChapter`** | Singular `chapter` (inline tracking script) | `ajaxUrl`, `nonce`, `chapterId`, `storyId`, `autoCompleteDelaySeconds`, … |
| **`HearthWriteChapterReader`** | Chapter reader JS (`functions.php` / hero) | `ajaxUrl`, `likeNonce`, `discussionNonce`, `discussionActions`, `restBase`, … |

---

## Endpoint index

| Action | Module | Guest | Primary UI |
|--------|--------|-------|------------|
| `hw_toggle_interaction` | Core | Yes | Story hero — follow / favorite |
| `hw_set_reader_status` | Core | Yes | Story hero — shelf status |
| `hw_track_story_view` | Core | Yes | Story page load |
| `hw_submit_review` | Core | No (login) | Story hero — review modal |
| `hw_get_custom_lists` | Core | Yes | Story hero — “Add to list” |
| `hw_create_custom_list` | Core | Yes | Story hero — new list |
| `hw_toggle_custom_list_story` | Core | Yes | Story hero — list membership |
| `hw_toggle_chapter_like` | Core (Foundation) | Yes | Story chapter list + chapter reader |
| `hw_vote_review` | Core (Foundation) | Yes | Story hero — review ↑/↓ |
| `hw_track_chapter_open` | Tracking | Yes | Singular chapter inline tracker |
| `hw_track_scroll_milestone` | Tracking | Yes | Chapter scroll milestones |
| `hw_complete_chapter` | Tracking | Yes | Chapter completion |
| `hw_track_chapter_time` | Tracking | Yes | Chapter dwell pings |
| `hw_get_chapter_comments` | Discussion | Yes | Chapter reader discussion |
| `hw_submit_chapter_comment` | Discussion | Yes | Chapter reader discussion |
| `hw_vote_chapter_comment` | Discussion | Yes | Chapter reader discussion |
| `hw_delete_chapter_comment` | Discussion | Yes | Soft-delete own chapter comment |
| `hw_get_chapter_emoji_reactions` | Discussion | Yes | Stubbed — chapter emoji retired |
| `hw_set_chapter_emoji_reaction` | Discussion | Yes | Stubbed — chapter emoji retired |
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
| **Frontend** | Story hero: [`HearthWriteStoryFrontendJS.js`](../wp-content/themes/kadence-child/JS/HearthWriteStoryFrontendJS.js) — `post("hw_toggle_interaction", { type })`; auto-includes `story_id` from `[data-hw-story-root]`. Home H3 and the Explore shelf call the same action from React via `postRegistryAction` with `type=follow` (Follow, not a like). Author Follow on the H3 homepage is the separate member action `hw_social_follow_toggle`. |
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
| **Frontend** | Story frontend — `data-hw-action="set-reader-status"` → `post("hw_set_reader_status", { status })`; Collections Want to Read × remove uses `status: "none"` via `postRegistryAction` |
| **Helpers** | `hw_find_interaction`, `hw_create_interaction`, `hw_db_upsert_interaction`, `hw_remove_interaction` |
| **Handler file** | `HearthWriteReaderStatusAjax.php` (loaded after CoreFoundation) |
| **Writes** | CPT `interaction_reader_status`; table row with **`interaction_value`** = status slug; incremental story meta `*_count`; delete path uses `wp_delete_post` → `hw_emit_interaction_removed_event`. Clearing with `none` relies on `hw_remove_interaction` / removal effects; if a legacy CPT omits `interaction_reader_status` meta so the count does not move, the AJAX arm patches `{old_status}_count` when scored. |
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
| **Request flow** | Nonce → story → `hw_review_upsert()` / table row for `reader_key` → update rating aggregates → JSON. |
| **POST fields** | `action`, `nonce`, **`story_id`**, optional: **`interaction_rating_overall`**, **`interaction_rating_story`**, **`interaction_rating_characters`**, **`interaction_rating_worldbuilding`**, **`interaction_rating_writing`**, **`interaction_rating_pacing`** (0–5), **`interaction_recommend`** (`1` / other), **`interaction_review`** (HTML, kses’d) |
| **Nonce** | `hw_story_nonce` |
| **Auth** | **Login only.** Guests are rejected. Story authors (and filterable co-authors) cannot review their own story. |
| **Success `data`** | `rating_count`, `rating_weighted`, `rating_subcategory_composite`, `recommend_count`, `not_recommend_count`, `recommend_percent` |
| **Frontend** | Story frontend — review form sets `action=hw_submit_review` on submit |
| **Writes** | **`hw_story_reviews`** (SoT); story meta `rating_*` / recommend aggregates; first create may fire `hw_interaction_event` → tracking event type **`review`**. CPT is not the write path. |
| **Helpers** | `hw_review_upsert`, `hw_clean_rating`, `hw_is_valid_rating_value` |
| **Scaling** | Edit path updates aggregates incrementally (no full review scan); avoid submitting on every star hover — debounce in UI |

### `hw_vote_review`

| | |
|--|--|
| **Purpose** | Set **upvote (+1)**, **downvote (-1)**, or **clear** vote on a review. |
| **Request flow** | Nonce → validate review id (`hw_story_reviews` / legacy handle) → insert/update/delete in **`hw_review_votes`** → adjust helpfulness counts → JSON. |
| **POST fields** | `action`, `nonce`, **`review_id`**, **`vote_value`** = `1` \| `-1` (same value again = clear) |
| **Nonce** | `hw_story_nonce` |
| **Auth** | Guest + logged-in |
| **Success `data`** | `review_id`, `active` (current vote: `1`, `-1`, or `0`), `upvotes`, `downvotes`, `net_score` |
| **Frontend** | Story frontend — `data-hw-action="vote-review"` with `data-vote-value` |
| **Helpers** | `hw_db_get_review_vote`, `hw_db_set_review_vote`, `hw_db_delete_review_vote` |
| **Writes** | Table **`hw_review_votes`**; review meta `hw_review_upvote_count`, `hw_review_downvote_count`, `hw_review_net_score` |
| **Scaling** | O(1); UNIQUE `(review_id, reader_key)` |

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
| **Success `data`** | `comments[]` — `id`, `parent_id`, `content`, `up_count`, `down_count`, `score`, `created_at`, `my_vote`, `is_mine`, `author_user_id`, `author` |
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

### `hw_delete_chapter_comment`

| | |
|--|--|
| **Purpose** | Soft-delete own chapter comment (`status=deleted`). Guests match via `reader_key`. |
| **POST fields** | `action`, `nonce`, **`comment_id`**, **`chapter_id`** |
| **Success `data`** | `comment_id`, `deleted`, `comment_count` |
| **Writes** | **`hw_chapter_comments`** UPDATE `status` |

### `hw_get_chapter_emoji_reactions` (stubbed)

| | |
|--|--|
| **Purpose** | Legacy endpoint — returns empty success payload. Chapter emoji UI is retired. |
| **POST fields** | `action`, `nonce`, **`chapter_id`** |
| **Writes** | None (no-op read) |

### `hw_set_chapter_emoji_reaction` (stubbed)

| | |
|--|--|
| **Purpose** | Legacy endpoint — returns error `"Chapter emoji reactions are no longer available."` |
| **POST fields** | `action`, `nonce`, **`chapter_id`**, **`story_id`**, **`emoji`** |
| **Writes** | None |
| **Note** | Table `hw_chapter_emoji_reactions` may retain historical rows. See [`interaction-system.md`](interaction-system.md). |

---

## Metrics (admin / debug)

### `hw_recalculate_story_metrics`

| | |
|--|--|
| **Purpose** | Run **`hw_calculate_story_metrics($story_id)`** — fan strength, loyalty, community activity, etc. |
| **POST fields** | `action`, `nonce`, **`story_id`** |
| **Success `data`** | Metrics array (`fan_strength`, `fan_loyalty`, `avg_fan_strength`, `avg_fan_loyalty`, `community_activity`, `hidden_gem`, …) |
| **Writes** | Story meta `hw_fan_strength_score`, `hw_fan_loyalty_score`, `hw_avg_fan_*`, `hw_community_activity_score`, `hw_metrics_last_calculated`, `hw_fan_counter` |
| **Auth note** | Logged-in only, and requires **`edit_post`** on the target story. The `wp_ajax_nopriv_` registration was removed — any visitor could previously rewrite a story's metrics with only the shared page nonce |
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
2. **No CAPTCHA** on discussion — rate limits are the only throttle on comment submit.
3. **Guest write** — Reader endpoints accept guests by design; identity is cookie-based. Which actions those are is declared, not implied: `auth => 'guest'` in the registry, cross-checked against the `wp_ajax_nopriv_` registration by drift.
4. **Sanitization** — IDs `absint`; ratings bounded; review HTML `wp_kses_post`; comments `sanitize_textarea_field`.
5. **Rate limits are structural** — enforced pre-dispatch from the registry, so a new endpoint is limited by default rather than by remembering to call `hw_rate_limit_fail_json()`.
6. **REST is opt-in** — mark `'rest' => true` on a registry entry to also expose
   `POST /wp-json/hearthwrite/v1/ajax/{action}` via `HearthWriteAjaxRestBridge.php`.
   Admin-ajax stays registered. Explore Want-to-Read and notifications mark-read
   are the first dual-stack actions; islands call `postRegistryAction()` which
   prefers REST and falls back to admin-ajax.

## Guard registry and rate-limit coverage

Sitewide secret handling and REST rate limits: [`security.md`](security.md).

Every action below is enforced **before dispatch** by `hw_ajax_registry_guard()` in
[`PHP/HearthWriteAjaxRegistry.php`](../wp-content/themes/kadence-child/PHP/HearthWriteAjaxRegistry.php),
which hooks `admin_init` — `admin-ajax.php` fires that before `wp_ajax_{action}`.
The guard resolves the descriptor for `$_REQUEST['action']` and applies:

- **Auth.** `guest` passes anyone through; `login` rejects logged-out callers with
  `login_required`; `cap:<capability>` rejects with `forbidden`.
- **Rate limit.** A per-reader bucket via `hw_rate_limit_allow()` in
  [`PHP/HearthWriteRateLimit.php`](../wp-content/themes/kadence-child/PHP/HearthWriteRateLimit.php),
  rejecting with `rate_limited` and a `retry_after`.

Handlers keep their own `check_ajax_referer()` calls and any tighter internal
limits; the guard is an outer envelope, not a replacement. Nonces are *not*
re-verified centrally, because all 140 handlers already verify inline and the
`ajax_registry_coverage` drift rule fails the build if one stops.

Coverage is structural rather than remembered. `php infra/bin/hw-infra.php drift`
FAILs when a `wp_ajax_*` action is missing from the registry, when a handler drops
its nonce check, or when the registry's declared auth disagrees with whether the
action is actually registered `wp_ajax_nopriv_`.
[`tests/integration/AjaxRegistryTest.php`](../tests/integration/AjaxRegistryTest.php)
asserts the guard actually blocks at runtime.

Regenerate the table below with `php infra/bin/hw-ajax-inventory.php --write-docs`.

<!-- BEGIN ajax-coverage -->

<!-- GENERATED by `php infra/bin/hw-ajax-inventory.php --write-docs` — do not edit by hand -->

336 actions, all guarded before dispatch by `hw_ajax_registry_guard()`. 35 accept guests; 82 also rate-limit themselves inside the handler.

| Action | Auth | Kind | Guard limit | Own limit | Nonce | Handler |
|--------|------|------|-------------|-----------|-------|---------|
| `hw_ad_arc_delete` | login | write | 20/60s | — | yes | `hw_ad_ajax_arc_delete` |
| `hw_ad_arc_save` | login | write | 30/60s | — | yes | `hw_ad_ajax_arc_save` |
| `hw_ad_audience_data` | login | read | 60/60s | — | yes | `hw_ad_ajax_audience_data` |
| `hw_ad_campaign_contribute` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_ad_campaign_create` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_ad_campaign_topup` | login | write | 15/300s | — | yes | `(closure)` |
| `hw_ad_campaign_update` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_ad_chapter_assign_structure` | login | write | 30/60s | — | yes | `hw_ad_ajax_chapter_assign_structure` |
| `hw_ad_chapter_delete` | login | write | 20/60s | — | yes | `hw_ad_ajax_chapter_delete` |
| `hw_ad_chapter_discard_working_draft` | login | write | 30/60s | — | yes | `hw_ad_ajax_chapter_discard_working_draft` |
| `hw_ad_chapter_duplicate` | login | write | 20/60s | — | yes | `hw_ad_ajax_chapter_duplicate` |
| `hw_ad_chapter_get` | login | read | 120/60s | — | yes | `hw_ad_ajax_chapter_get` |
| `hw_ad_chapter_import_commit` | login | write | 10/300s | yes | yes | `hw_ad_ajax_chapter_import_commit` |
| `hw_ad_chapter_import_fetch_chunk` | login | write | 60/60s | yes | yes | `hw_ad_ajax_chapter_import_fetch_chunk` |
| `hw_ad_chapter_import_parse` | login | write | 20/60s | yes | yes | `hw_ad_ajax_chapter_import_parse` |
| `hw_ad_chapter_list` | login | read | 120/60s | — | yes | `hw_ad_ajax_chapter_list` |
| `hw_ad_chapter_publish_working_draft` | login | write | 30/60s | — | yes | `hw_ad_ajax_chapter_publish_working_draft` |
| `hw_ad_chapter_release` | login | write | 30/60s | — | yes | `hw_ad_ajax_chapter_release` |
| `hw_ad_chapter_reorder` | login | write | 30/60s | — | yes | `hw_ad_ajax_chapter_reorder` |
| `hw_ad_chapter_save` | login | write | 60/60s | yes | yes | `hw_ad_ajax_chapter_save` |
| `hw_ad_community_open_story_room` | login | write | 20/60s | yes | yes | `(closure)` |
| `hw_ad_community_report_resolve` | login | write | 30/60s | yes | yes | `(closure)` |
| `hw_ad_create_story_save_draft` | login | write | 60/60s | — | yes | `hw_cs_ajax_save_draft` |
| `hw_ad_structure_list` | login | read | 120/60s | — | yes | `hw_ad_ajax_structure_list` |
| `hw_ad_volume_delete` | login | write | 20/60s | — | yes | `hw_ad_ajax_volume_delete` |
| `hw_ad_volume_save` | login | write | 30/60s | — | yes | `hw_ad_ajax_volume_save` |
| `hw_affiliate_connect_stripe` | login | write | 10/300s | — | yes | `hw_ajax_affiliate_connect_stripe` |
| `hw_affiliate_create_link` | login | write | 10/300s | yes | yes | `hw_ajax_affiliate_create_link` |
| `hw_affiliate_request_payout` | login | write | 5/300s | yes | yes | `hw_ajax_affiliate_request_payout` |
| `hw_affiliate_update_profile` | login | write | 20/300s | — | yes | `hw_ajax_affiliate_update_profile` |
| `hw_arc_download_epub` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_arc_purchase_embers` | login | write | 15/60s | — | yes | `(closure)` |
| `hw_arc_recap_save` | login | write | 30/3600s | — | yes | `hw_reader_codex_ajax_arc_recap_save` |
| `hw_arc_save_product` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_arena_admin_mod` | `cap:edit_others_posts` | write | 30/60s | yes | yes | `(closure)` |
| `hw_arena_edit_submission` | login | write | 20/300s | yes | yes | `(closure)` |
| `hw_arena_expand_to_serial` | login | write | 5/300s | yes | yes | `(closure)` |
| `hw_arena_fragment` | guest | read | 180/60s | yes | yes | `(closure)` |
| `hw_arena_leaderboard` | guest | read | 120/60s | — | yes | `(closure)` |
| `hw_arena_promote_to_story` | login | write | 5/3600s | yes | yes | `hw_arena_ajax_promote_to_story` |
| `hw_arena_report` | login | write | 10/300s | yes | yes | `(closure)` |
| `hw_arena_save_draft` | login | write | 60/60s | yes | yes | `(closure)` |
| `hw_arena_submit` | login | write | 10/300s | yes | yes | `(closure)` |
| `hw_arena_toggle_prompt_alerts` | login | write | 30/60s | yes | yes | `(closure)` |
| `hw_arena_vote` | login | write | 60/60s | yes | yes | `(closure)` |
| `hw_arena_withdraw_submission` | login | write | 10/300s | yes | yes | `(closure)` |
| `hw_author_announcement_publish` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_author_cosmetic_manage` | login | write | 20/300s | — | yes | `(closure)` |
| `hw_author_cosmetic_submit` | login | write | 10/60s | — | yes | `(closure)` |
| `hw_author_cosmetic_upload` | login | write | 15/300s | — | yes | `(closure)` |
| `hw_author_dispute_review` | login | write | 10/300s | yes | yes | `hw_ajax_author_dispute_review` |
| `hw_author_export_optin_emails` | login | read | 10/300s | — | yes | `(closure)` |
| `hw_author_export_subscribers_csv` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_author_membership_save_tiers` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_author_membership_story_chapters` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_author_membership_subscribe` | login | write | 15/60s | — | yes | `(closure)` |
| `hw_author_milestone_thank_you` | login | write | 5/3600s | — | yes | `hw_ajax_author_milestone_thank_you` |
| `hw_author_moderate_chapter_comment` | login | write | 30/60s | yes | yes | `hw_ajax_author_moderate_chapter_comment` |
| `hw_author_mute_story_commenter` | login | write | 20/60s | yes | yes | `hw_ajax_author_mute_story_commenter` |
| `hw_author_pin_chapter_comment` | login | write | 30/60s | yes | yes | `hw_ajax_author_pin_chapter_comment` |
| `hw_author_reply_review` | login | write | 20/60s | yes | yes | `hw_ajax_author_reply_review` |
| `hw_author_webhook_delete` | login | write | 20/60s | — | yes | `hw_author_ajax_webhook_delete` |
| `hw_author_webhook_save` | login | write | 15/300s | yes | yes | `hw_author_ajax_webhook_save` |
| `hw_author_webhook_test` | login | write | 10/300s | yes | yes | `hw_author_ajax_webhook_test` |
| `hw_beta_circle_save` | login | write | 30/3600s | — | yes | `hw_ajax_beta_circle_save` |
| `hw_beta_circle_share` | login | write | 20/3600s | — | yes | `hw_ajax_beta_circle_share` |
| `hw_beta_link_create` | login | write | 15/300s | yes | yes | `hw_beta_ajax_link_create` |
| `hw_beta_link_list` | login | read | 60/60s | — | yes | `hw_beta_ajax_link_list` |
| `hw_beta_link_revoke` | login | write | 20/60s | — | yes | `hw_beta_ajax_link_revoke` |
| `hw_beta_note_resolve` | login | write | 30/60s | — | yes | `hw_beta_ajax_note_resolve` |
| `hw_beta_note_resolve_redline` | login | write | 60/60s | — | yes | `hw_ajax_beta_note_resolve_redline` |
| `hw_beta_note_submit` | guest | write | 20/60s | yes | yes | `hw_beta_ajax_note_submit` |
| `hw_beta_redline_list` | login | read | 60/60s | — | yes | `hw_ajax_beta_redline_list` |
| `hw_calling_accept_peer` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_calling_cancel_peer` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_calling_claim` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_calling_claim_peer` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_calling_open_dispute` | login | write | 8/600s | — | yes | `(closure)` |
| `hw_calling_post_peer` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_calling_reject_peer` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_calling_resolve_dispute` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_calling_story_sample` | login | read | 60/60s | — | yes | `(closure)` |
| `hw_calling_submit_peer` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_chapter_set_advance_gate` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_chapter_set_atlas_map` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_checkout_confirm` | login | write | 15/60s | — | yes | `(closure)` |
| `hw_checkout_create` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_collab_invite` | login | write | 15/300s | yes | yes | `hw_ajax_collab_invite` |
| `hw_collab_remove` | login | write | 20/60s | yes | yes | `hw_ajax_collab_remove` |
| `hw_collab_respond` | login | write | 20/60s | yes | yes | `hw_ajax_collab_respond` |
| `hw_collab_update_split` | login | write | 15/300s | yes | yes | `hw_ajax_collab_update_split` |
| `hw_community_club_checkpoint_save` | login | write | 40/3600s | — | yes | `hw_ajax_community_club_checkpoint_save` |
| `hw_community_club_list` | guest | read | 120/60s | — | yes | `hw_ajax_community_club_list` |
| `hw_community_club_save` | login | write | 20/3600s | — | yes | `hw_ajax_community_club_save` |
| `hw_community_create_reply` | login | write | 20/60s | yes | yes | `(closure)` |
| `hw_community_create_topic` | login | write | 10/300s | yes | yes | `(closure)` |
| `hw_community_delete_reply` | login | write | 15/60s | yes | yes | `(closure)` |
| `hw_community_delete_topic` | login | write | 15/60s | yes | yes | `(closure)` |
| `hw_community_edit_reply` | login | write | 20/60s | yes | yes | `(closure)` |
| `hw_community_edit_topic` | login | write | 20/60s | yes | yes | `(closure)` |
| `hw_community_join` | guest | write | 30/60s | yes | yes | `(closure)` |
| `hw_community_list_members` | guest | read | 120/60s | yes | yes | `hw_community_ajax_list_members` |
| `hw_community_moderate` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_community_react` | login | write | 60/60s | yes | yes | `(closure)` |
| `hw_community_report` | login | write | 10/300s | yes | yes | `(closure)` |
| `hw_community_sprint_join` | login | write | 60/60s | — | yes | `hw_ajax_community_sprint_join` |
| `hw_community_sprint_list` | guest | read | 120/60s | — | yes | `hw_ajax_community_sprint_list` |
| `hw_community_sprint_log` | login | write | 60/60s | — | yes | `hw_ajax_community_sprint_log` |
| `hw_community_sprint_start` | login | write | 15/3600s | — | yes | `hw_ajax_community_sprint_start` |
| `hw_community_vote` | login | write | 60/60s | yes | yes | `(closure)` |
| `hw_complete_chapter` | guest | write | 60/60s | — | yes | `hw_ajax_complete_chapter` |
| `hw_connect_onboard` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_connect_status` | login | read | 30/60s | — | yes | `(closure)` |
| `hw_cosmetics_equip` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_cosmetics_equip_pack` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_cosmetics_gift` | login | write | 20/300s | — | yes | `(closure)` |
| `hw_cosmetics_inventory` | login | read | 60/60s | — | yes | `(closure)` |
| `hw_cosmetics_loadout` | login | read | 120/60s | — | yes | `(closure)` |
| `hw_cosmetics_purchase` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_cosmetics_purchase_pack` | login | write | 15/300s | — | yes | `(closure)` |
| `hw_cosmetics_set_tile_style` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_cosmetics_shop` | guest | read | 60/60s | — | yes | `hw_cosmetics_ajax_shop_handler` |
| `hw_cosmetics_showcase_set` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_cosmetics_toggle_part` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_cosmetics_unequip` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_create_billing_portal` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_create_custom_list` | guest | write | 20/60s | yes | yes | `hw_ajax_create_custom_list` |
| `hw_create_embers_checkout` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_create_premium_checkout` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_create_tip_checkout` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_cs_branding_next_step` | login | write | 60/60s | — | yes | `hw_cs_ajax_branding_next_step` |
| `hw_cs_genre_next_step` | login | write | 60/60s | — | yes | `hw_cs_ajax_genre_next_step` |
| `hw_cs_identity_autosave` | login | write | 120/60s | — | yes | `hw_cs_ajax_identity_autosave` |
| `hw_cs_identity_next_step` | login | write | 60/60s | — | yes | `hw_cs_ajax_identity_next_step` |
| `hw_cs_identity_save_draft` | login | write | 60/60s | — | yes | `hw_cs_ajax_identity_save_draft` |
| `hw_cs_monetization_save` | login | write | 30/60s | — | yes | `hw_cs_ajax_monetization_save` |
| `hw_cs_reader_experience_save` | login | write | 30/60s | — | yes | `hw_cs_ajax_reader_experience_save` |
| `hw_cursor_fx_save` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_delete_chapter_comment` | guest | write | 20/60s | yes | yes | `hw_ajax_delete_chapter_comment` |
| `hw_delete_custom_list` | guest | write | 20/300s | yes | yes | `hw_ajax_delete_custom_list` |
| `hw_dm_delete` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_dm_edit` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_dm_mark_read` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_dm_messages` | login | read | 120/60s | — | yes | `(closure)` |
| `hw_dm_send` | login | write | 30/60s | yes | yes | `(closure)` |
| `hw_dm_start` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_dm_threads` | login | read | 120/60s | — | yes | `(closure)` |
| `hw_dm_unread_count` | login | read | 120/60s | — | yes | `(closure)` |
| `hw_embers_dev_grant` | `cap:manage_options` | write | 10/60s | — | yes | `(closure)` |
| `hw_embers_gift_hearth` | login | write | 10/60s | — | yes | `(closure)` |
| `hw_embers_transfer` | login | write | 10/60s | — | yes | `(closure)` |
| `hw_embers_wallet` | login | read | 60/60s | — | yes | `(closure)` |
| `hw_friend_list` | login | read | 120/60s | — | yes | `(closure)` |
| `hw_friend_remove` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_friend_request_cancel` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_friend_request_respond` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_friend_request_send` | login | write | 20/60s | yes | yes | `(closure)` |
| `hw_friend_requests_list` | login | read | 120/60s | — | yes | `(closure)` |
| `hw_get_chapter_comments` | guest | read | 120/60s | — | yes | `hw_ajax_get_chapter_comments` |
| `hw_get_chapter_emoji_reactions` | guest | read | 120/60s | — | yes | `hw_ajax_get_chapter_emoji_reactions` |
| `hw_get_custom_lists` | guest | read | 120/60s | — | yes | `hw_ajax_get_custom_lists` |
| `hw_get_reader_prefs` | login | read | 120/60s | — | yes | `(closure)` |
| `hw_get_story_reviews` | guest | read | 120/60s | — | yes | `hw_ajax_get_story_reviews` |
| `hw_hearthcoin_wallet` | login | read | 60/60s | — | yes | `(closure)` |
| `hw_import_attest_rights` | login | write | 10/300s | — | yes | `hw_import_ajax_attest_rights` |
| `hw_import_check_duplicate` | login | read | 30/60s | — | yes | `hw_import_ajax_check_duplicate` |
| `hw_import_check_publish_gate` | login | read | 30/60s | — | yes | `hw_import_ajax_check_publish_gate` |
| `hw_import_check_verification` | login | read | 30/60s | — | yes | `hw_import_ajax_check_verification` |
| `hw_import_commit_draft` | login | write | 5/300s | — | yes | `hw_import_ajax_commit_draft` |
| `hw_import_fetch_url_chunk` | login | write | 60/60s | yes | yes | `hw_import_ajax_fetch_url_chunk` |
| `hw_import_metrics_summary` | login | read | 60/60s | — | yes | `hw_import_ajax_metrics_summary` |
| `hw_import_parse_paste` | login | write | 20/60s | — | yes | `hw_import_ajax_parse_paste` |
| `hw_import_parse_url` | login | write | 20/60s | yes | yes | `hw_import_ajax_parse_url` |
| `hw_import_save_review` | login | write | 30/60s | — | yes | `hw_import_ajax_save_review` |
| `hw_import_start_verification` | login | write | 10/300s | — | yes | `hw_import_ajax_start_verification` |
| `hw_import_sync_new_chapters` | login | write | 10/300s | — | yes | `hw_import_ajax_sync_new_chapters` |
| `hw_import_upload_file` | login | write | 10/300s | — | yes | `hw_import_ajax_upload_file` |
| `hw_lds_submit_attempt` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_lds_sync_manuscript_proofs` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_lds_toggle_evidence_public` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_moderation_report` | login | write | 8/300s | yes | yes | `(closure)` |
| `hw_moderation_resolve` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_moderation_resolve_appeal` | `cap:manage_options` | write | 60/60s | — | yes | `(closure)` |
| `hw_moderation_resolve_bulk` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_moderation_submit_appeal` | login | write | 5/3600s | yes | yes | `(closure)` |
| `hw_nav_search_preview` | guest | read | 120/60s | — | yes | `hw_ajax_nav_search_preview` |
| `hw_notifications_mark_read` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_notifications_save_prefs` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_profile_guestbook_delete` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_profile_guestbook_post` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_profile_remove_avatar` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_profile_remove_banner` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_profile_save` | login | write | 30/60s | yes | yes | `(closure)` |
| `hw_profile_save_featured` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_profile_save_layout` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_profile_save_selected_stats` | login | write | 30/60s | yes | yes | `(closure)` |
| `hw_profile_set_display_mode` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_profile_upload_avatar` | login | write | 10/300s | yes | yes | `(closure)` |
| `hw_profile_upload_banner` | login | write | 10/300s | yes | yes | `(closure)` |
| `hw_progression_ack_unlocks` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_progression_claim_weekly_chest` | login | write | 15/60s | — | yes | `(closure)` |
| `hw_progression_daily_visit` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_progression_opt_in` | login | write | 10/60s | — | yes | `(closure)` |
| `hw_public_shelves_for_story` | guest | read | 120/60s | — | yes | `hw_ajax_public_shelves_for_story` |
| `hw_reader_atlas_payload` | guest | read | 120/60s | yes | yes | `hw_ajax_reader_atlas_payload` |
| `hw_reader_codex_payload` | guest | read | 120/60s | — | yes | `hw_reader_codex_ajax_payload` |
| `hw_reader_toggle_author_email_optin` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_recalculate_story_metrics` | login | write | 10/300s | — | yes | `hw_ajax_recalculate_story_metrics` |
| `hw_refund_unspent_pack` | login | write | 5/300s | — | yes | `(closure)` |
| `hw_request_payout` | login | write | 5/300s | — | yes | `(closure)` |
| `hw_save_chapter_digest_pref` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_save_reader_genres` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_save_reader_prefs` | login | write | 60/60s | yes | yes | `(closure)` |
| `hw_save_support_url` | login | write | 20/60s | yes | yes | `(closure)` |
| `hw_save_taste_neighbors_pref` | login | write | 20/3600s | — | yes | `hw_ajax_save_taste_neighbors_pref` |
| `hw_series_assign_story` | login | write | 30/60s | yes | yes | `hw_ajax_series_assign_story` |
| `hw_series_delete` | login | write | 10/300s | yes | yes | `hw_ajax_series_delete` |
| `hw_series_follow_toggle` | login | write | 30/60s | yes | yes | `hw_ajax_series_follow_toggle` |
| `hw_series_reorder` | login | write | 30/60s | yes | yes | `hw_ajax_series_reorder` |
| `hw_series_save` | login | write | 20/60s | yes | yes | `hw_ajax_series_save` |
| `hw_set_chapter_emoji_reaction` | guest | write | 60/60s | — | yes | `hw_ajax_set_chapter_emoji_reaction` |
| `hw_set_reader_status` | guest | write | 60/60s | — | yes | `hw_ajax_set_reader_status` |
| `hw_settings_cancel_delete` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_settings_change_password` | login | write | 5/900s | yes | yes | `(closure)` |
| `hw_settings_export_data` | login | write | 3/3600s | yes | yes | `(closure)` |
| `hw_settings_pause_account` | login | write | 5/300s | — | yes | `(closure)` |
| `hw_settings_request_delete` | login | write | 5/300s | yes | yes | `(closure)` |
| `hw_settings_request_email_change` | login | write | 5/900s | yes | yes | `(closure)` |
| `hw_settings_resend_email_verify` | login | write | 5/900s | yes | yes | `(closure)` |
| `hw_settings_save_content_prefs` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_settings_save_privacy` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_settings_save_progression_prefs` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_settings_unpause_account` | login | write | 5/300s | — | yes | `(closure)` |
| `hw_shoutout_end` | login | write | 30/3600s | — | yes | `hw_ajax_shoutout_end` |
| `hw_shoutout_invite` | login | write | 20/3600s | — | yes | `hw_ajax_shoutout_invite` |
| `hw_shoutout_list` | login | read | 60/60s | — | yes | `hw_ajax_shoutout_list` |
| `hw_shoutout_respond` | login | write | 30/3600s | — | yes | `hw_ajax_shoutout_respond` |
| `hw_social_appreciate` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_social_comment_delete` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_social_community_create` | login | write | 5/3600s | — | yes | `(closure)` |
| `hw_social_community_event_save` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_social_community_event_set_status` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_social_community_invite` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_social_community_invite_respond` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_social_community_join` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_social_community_moderate_member` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_social_community_prompt_respond` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_social_community_prompt_save` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_social_community_prompt_set_status` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_social_community_set_caps` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_social_community_set_role` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_social_community_transfer` | login | write | 5/300s | — | yes | `(closure)` |
| `hw_social_community_update` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_social_follow_list` | login | read | 120/60s | — | yes | `(closure)` |
| `hw_social_follow_toggle` | login | write | 60/60s | yes | yes | `(closure)` |
| `hw_social_post_comment` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_social_post_create` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_social_post_delete` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_social_topic_follow` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_social_vote` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_story_art_mod` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_story_art_notify_pref` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_story_art_remove` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_story_art_review` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_story_art_submit` | login | write | 8/300s | — | yes | `(closure)` |
| `hw_story_export_download` | login | read | 20/60s | — | yes | `(closure)` |
| `hw_story_generate_typographic_cover` | login | write | 12/60s | — | yes | `(closure)` |
| `hw_story_manager_atlas_pack_purchase` | login | write | 15/300s | — | yes | `hw_story_manager_ajax_atlas_pack_purchase` |
| `hw_story_manager_bootstrap` | login | read | 60/60s | — | yes | `hw_story_manager_ajax_bootstrap` |
| `hw_story_manager_brief_save` | login | write | 60/60s | — | yes | `hw_story_manager_ajax_brief_save` |
| `hw_story_manager_chapter_craft_save` | login | write | 60/60s | — | yes | `hw_story_manager_ajax_chapter_craft_save` |
| `hw_story_manager_chapter_goal_save` | login | write | 60/60s | — | yes | `hw_story_manager_ajax_chapter_goal_save` |
| `hw_story_manager_details_save` | login | write | 60/60s | — | yes | `hw_story_manager_ajax_details_save` |
| `hw_story_manager_entity_batch_save` | login | write | 30/60s | — | yes | `hw_story_manager_ajax_entity_batch_save` |
| `hw_story_manager_entity_delete` | login | write | 30/60s | — | yes | `hw_story_manager_ajax_entity_delete` |
| `hw_story_manager_entity_get` | login | read | 120/60s | — | yes | `hw_story_manager_ajax_entity_get` |
| `hw_story_manager_entity_list` | login | read | 120/60s | — | yes | `hw_story_manager_ajax_entity_list` |
| `hw_story_manager_entity_save` | login | write | 60/60s | — | yes | `hw_story_manager_ajax_entity_save` |
| `hw_story_manager_export_data` | login | read | 30/60s | — | yes | `hw_story_manager_ajax_export_data` |
| `hw_story_manager_guide_seen` | login | write | 30/60s | — | yes | `hw_story_manager_ajax_guide_seen` |
| `hw_story_manager_index_category` | login | write | 30/60s | — | yes | `hw_story_manager_ajax_index_category` |
| `hw_story_manager_link_set` | login | write | 60/60s | — | yes | `hw_story_manager_ajax_link_set` |
| `hw_story_manager_link_unset` | login | write | 60/60s | — | yes | `hw_story_manager_ajax_link_unset` |
| `hw_story_manager_media_upload` | login | write | 30/60s | — | yes | `hw_story_manager_ajax_media_upload` |
| `hw_story_manager_note_delete` | login | write | 30/60s | — | yes | `hw_story_manager_ajax_note_delete` |
| `hw_story_manager_note_get` | login | read | 120/60s | — | yes | `hw_story_manager_ajax_note_get` |
| `hw_story_manager_note_list` | login | read | 120/60s | — | yes | `hw_story_manager_ajax_note_list` |
| `hw_story_manager_note_save` | login | write | 60/60s | — | yes | `hw_story_manager_ajax_note_save` |
| `hw_story_manager_outline_meta` | login | read | 60/60s | — | yes | `hw_story_manager_ajax_outline_meta` |
| `hw_story_manager_preview` | login | read | 60/60s | — | yes | `hw_story_manager_ajax_preview` |
| `hw_story_manager_search` | login | read | 60/60s | — | yes | `hw_story_manager_ajax_search` |
| `hw_story_manager_snapshot_delete` | login | write | 30/60s | — | yes | `hw_story_manager_ajax_snapshot_delete` |
| `hw_story_manager_snapshot_list` | login | read | 120/60s | — | yes | `hw_story_manager_ajax_snapshot_list` |
| `hw_story_manager_snapshot_save` | login | write | 60/60s | — | yes | `hw_story_manager_ajax_snapshot_save` |
| `hw_story_manager_upload_image` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_story_manager_world_category` | login | write | 30/60s | — | yes | `hw_story_manager_ajax_world_category` |
| `hw_story_rec_remove` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_story_rec_respond_swap` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_story_rec_save` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_story_rec_search` | login | write | 60/60s | — | yes | `hw_ajax_story_rec_search` |
| `hw_story_reverify_check` | login | read | 60/60s | yes | yes | `hw_story_trust_ajax_reverify_check` |
| `hw_story_reverify_start` | login | write | 10/300s | yes | yes | `hw_story_trust_ajax_reverify_start` |
| `hw_story_trust_report` | guest | write | 10/300s | yes | yes | `hw_story_trust_ajax_report` |
| `hw_story_trust_staff_lookup` | `cap:edit_others_posts` | read | 60/60s | — | yes | `hw_story_trust_ajax_staff_lookup` |
| `hw_story_volume_set_stub` | login | write | 20/60s | — | yes | `(closure)` |
| `hw_streak_buy_freeze` | login | write | 10/300s | — | yes | `(closure)` |
| `hw_streak_set_timezone` | login | write | 5/300s | — | yes | `(closure)` |
| `hw_studio_activity_delete` | login | write | 30/300s | — | yes | `(closure)` |
| `hw_studio_activity_export` | login | write | 20/300s | — | yes | `(closure)` |
| `hw_studio_activity_save` | login | write | 30/300s | — | yes | `(closure)` |
| `hw_studio_story_excerpt` | login | read | 60/60s | — | yes | `(closure)` |
| `hw_submit_chapter_comment` | guest | write | 10/300s | yes | yes | `hw_ajax_submit_chapter_comment` |
| `hw_submit_review` | login | write | 10/300s | yes | yes | `hw_ajax_submit_review` |
| `hw_suggestions_merge` | `cap:edit_others_posts` | write | 20/60s | yes | yes | `(closure)` |
| `hw_suggestions_set_roadmap_status` | `cap:edit_others_posts` | write | 30/60s | yes | yes | `(closure)` |
| `hw_support_submit` | guest | write | 5/600s | yes | yes | `hw_support_handle_submit` |
| `hw_toggle_chapter_like` | guest | write | 60/60s | yes | yes | `hw_ajax_toggle_chapter_like` |
| `hw_toggle_custom_list_story` | guest | write | 60/60s | — | yes | `hw_ajax_toggle_custom_list_story` |
| `hw_toggle_interaction` | guest | write | 60/60s | yes | yes | `hw_ajax_toggle_interaction` |
| `hw_toggle_list_follow` | login | write | 60/60s | — | yes | `hw_ajax_toggle_list_follow` |
| `hw_track_chapter_dropoff` | guest | write | 120/60s | — | yes | `hw_ajax_track_chapter_dropoff` |
| `hw_track_chapter_open` | guest | write | 60/60s | — | yes | `hw_ajax_track_chapter_open` |
| `hw_track_chapter_time` | guest | write | 120/60s | — | yes | `hw_ajax_track_chapter_time` |
| `hw_track_scroll_milestone` | guest | write | 120/60s | — | yes | `hw_ajax_track_scroll_milestone` |
| `hw_track_story_view` | guest | write | 120/60s | — | yes | `hw_ajax_track_story_view` |
| `hw_ui_theme_parts_save` | login | write | 60/60s | — | yes | `(closure)` |
| `hw_ui_theme_save` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_unlock_advance_chapter` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_user_block_list` | login | read | 120/60s | — | yes | `(closure)` |
| `hw_user_block_toggle` | login | write | 30/60s | — | yes | `(closure)` |
| `hw_vote_chapter_comment` | guest | write | 60/60s | yes | yes | `hw_ajax_vote_chapter_comment` |
| `hw_vote_review` | guest | write | 60/60s | yes | yes | `hw_ajax_vote_review` |
| `hw_wallet_ledger` | login | read | 30/60s | — | yes | `(closure)` |
| `hw_wallet_ledger_csv` | login | read | 10/300s | — | yes | `(closure)` |
| `hw_wisps_lookup_user` | login | read | 60/60s | — | yes | `(closure)` |
| `hw_wisps_transfer` | login | write | 10/60s | — | yes | `(closure)` |

<!-- END ajax-coverage -->

---

## Weekly Prompts

| Action | Auth | Nonce | Notes |
|--------|------|-------|-------|
| `hw_arena_save_draft` | Logged-in | `hw_arena_nonce` | Draft save; fails if published/frozen |
| `hw_arena_submit` | Logged-in | `hw_arena_nonce` | Publish response; word + spam gates |
| `hw_arena_vote` | Logged-in | `hw_arena_nonce` | Toggle vote; budget; no self-vote |
| `hw_arena_fragment` | Public | `hw_arena_nonce` | Soft-nav HTML for hub/write/leaderboard/archive/entry |
| `hw_arena_leaderboard` | Public | `hw_arena_nonce` | Transient-cached ranks |
| `hw_arena_report` | Logged-in | `hw_arena_nonce` | Report published entry |
| `hw_arena_admin_mod` | `edit_posts` | `hw_arena_nonce` | Hide / restore / feature / resolve reports |

## Quest Board / Callings

| Action | Auth | Nonce | Notes |
|--------|------|-------|-------|
| `hw_calling_claim` | Logged-in | `hw_quest_board` | Claim a platform calling; handler in `HearthWriteQuestBoardRender.php` (lazy); settles later via domain hooks → XP |
| `hw_calling_claim_peer` | Logged-in | `hw_quest_board` | Claim a peer calling row (`calling_id`); settle via `hw_calling_settle_peer_claim()` |
| `hw_calling_post_peer` | Logged-in | `hw_quest_board` | Post peer calling + escrow pool (requires `hw_calling_peer_posting_enabled`; redirects to `?calling=peer_{id}`) |
| `hw_calling_cancel_peer` | Logged-in | `hw_quest_board` | Poster cancels open peer job; refunds **unclaimed** escrow slots only |
| `hw_calling_submit_peer` | Logged-in | `hw_quest_board` | Claimer submits evidence text for poster review |
| `hw_calling_accept_peer` | Logged-in | `hw_quest_board` | Poster accepts submission → escrow release to claimer |
| `hw_calling_reject_peer` | Logged-in | `hw_quest_board` | Poster rejects; slot reopens; sets `quarantine_until` cooldown |
| `hw_calling_open_dispute` | Logged-in | `hw_quest_board` | Party opens row in `hw_calling_disputes` after reject / stuck settle |
| `hw_calling_resolve_dispute` | Admin | `hw_quest_board` | force_pay / force_refund / dismiss / sanction |
| `hw_hearthcoin_wallet` | Logged-in | `hw_quest_board` | Embers wallet summary (balance, poster budgets, `escrow_held`, `escrow_jobs`, `escrow_wisps_held`, `escrow_wisps_jobs`) |
| `hw_embers_wallet` | Logged-in | `hw_story_nonce` | Embers / Wisps wallet summary, including `escrow_held`, `escrow_jobs`, `escrow_wisps_held`, and `escrow_wisps_jobs` (profile refresh). Wisps escrow is the remainder of open holds whose ledger row is `WSP` / `wisps`. |
| `hw_wisps_lookup_user` | Logged-in | `hw_story_nonce` | Resolve recipient by username for peer Wisp transfer (avatar + confirm panel) |
| `hw_wisps_transfer` | Logged-in | `hw_story_nonce` | Peer Wisp transfer (requires ToS checkbox; final; blocks mutual-blocked users) |
| `hw_embers_gift_hearth` | Logged-in | `hw_story_nonce` | Deprecated — returns 410; replaced by `hw_wisps_transfer` |
| `hw_embers_dev_grant` | Admin + `WP_DEBUG` | `hw_quest_board` | Dev-only test Ember grant |
| `hw_hearthcoin_dev_grant` | Admin + `WP_DEBUG` | `hw_quest_board` | Dev-only test coin grant (legacy alias) |

See [`quest-board-system.md`](quest-board-system.md).

See [`weekly-prompt.md`](weekly-prompt.md).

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
| `hw_ad_community_open_story_room` | Story author / editor | `hw_ad_community` | Studio: ensure linked React Communities room + redirect URL |
| `hw_ad_campaign_create` | Logged-in story author | `hw_story_nonce` | Studio promotions: start Embers campaign (story, placement, days, budget) |
| `hw_ad_campaign_update` | Logged-in campaign owner | `hw_story_nonce` | Pause / resume / cancel; cancel refunds unused delivery Embers |
| `hw_ad_campaign_contribute` | Logged-in | `hw_story_nonce` | Community hearth: add Embers to a published story’s visibility pool |
| `hw_profile_save` | Logged-in | `hw_story_nonce` | Save bio + digest opt-in (legacy) |
| `hw_profile_save_featured` | Logged-in | `hw_story_nonce` | Save bio, digest, showcase toggles, featured badge pins, profile banner settings, profile shell cosmetics (`theme` / `accent` / `frame`), and equipped cosmetic pack (`cosmetic_pack` → meta `hw_cosmetic_pack`) |
| `hw_ui_theme_save` | Logged-in | `hw_story_nonce` | Save sitewide UI theme pack (`theme` → meta `hw_ui_theme`; allowlisted). Settings → Appearance, and the nav light/dark switch. Guests do not call this action; their nav switch writes cookie `hw_ui_theme_guest` (`ember` or `cinder` only). **Room on (D2):** optional `room_time` (`auto`, `day`, `dusk`, `night`) is stored in user meta `hw_room_time`, and the success payload gains `room_time`. Invalid values are ignored and do not clear a stored preference. `theme=cinder` is stored as `cinder` with scheme `dark`. The same action, nonce, and registry limit (30/60s) are used. **Room off:** `room_time` is ignored and omitted from the response; `cinder` still folds to ember + dark. Guests still do not call this action; with the Room on, their nav switch writes cookie `hw_room_time`. |
| `hw_cursor_fx_save` | Logged-in | `hw_story_nonce` | Save interactive cursor particle scope (`scope` ∈ `off\|activities\|studio\|everywhere` → meta `hw_cursor_fx_scope`, default `activities`; stamped on `<html data-hw-cursor-fx>`). |
| `hw_settings_change_password` | Logged-in | `hw_story_nonce` | Change password (`current_password`, `new_password`, `confirm_password`); re-issues auth cookie; rate-limited; audited |
| `hw_settings_request_email_change` | Logged-in | `hw_story_nonce` | Queue email change (`email`, `password`); confirmation link `?hw_confirm_email=&uid=`; rate-limited |
| `hw_settings_resend_email_verify` | Logged-in | `hw_story_nonce` | Resend `?hw_verify_email=` link; rate-limited |
| `hw_settings_save_privacy` | Logged-in | `hw_story_nonce` | Profile visibility `public\|registered\|private` + `hide_reading` + `dm_policy` (`everyone\|followers\|following\|friends\|nobody`) |
| `hw_settings_save_content_prefs` | Logged-in | `hw_story_nonce` | Mature/explicit Explore prefs (`show_mature`, `show_explicit`, `blur_mature_covers`) |
| `hw_settings_pause_account` / `hw_settings_unpause_account` | Logged-in | `hw_story_nonce` | Pause/resume (`hw_account_status`); paused authors leave discovery |
| `hw_settings_request_delete` | Logged-in (non-admin) | `hw_story_nonce` | Schedule deletion after cool-off; `stories=keep\|unpublish` (default keep); confirm `DELETE` + password; rate-limited |
| `hw_settings_cancel_delete` | Logged-in | `hw_story_nonce` | Cancel pending deletion |
| `hw_settings_export_data` | Logged-in | `hw_story_nonce` | JSON export of account basics + story list; rate-limited |
| `hw_profile_upload_banner` | Logged-in | `hw_story_nonce` | Upload custom profile cinema banner (multipart `banner`) |
| `hw_profile_remove_banner` | Logged-in | `hw_story_nonce` | Remove custom uploaded banner |
| `hw_profile_upload_avatar` | Logged-in | `hw_story_nonce` | Upload profile avatar (multipart `avatar`) |
| `hw_profile_remove_avatar` | Logged-in | `hw_story_nonce` | Remove custom profile avatar |
| `hw_profile_set_display_mode` | Logged-in | `hw_story_nonce` | Switch public profile display between `reader` and `author` |
| `hw_progression_opt_in` | Logged-in | `hw_story_nonce` | Unlock Hearth Paths UI early (`hw_rpg_opt_in`) |

### Self-serve affiliates (`/affiliates/#affiliate-hub`)

Module: [`HearthWriteAffiliates.php`](../wp-content/themes/kadence-child/PHP/monetization/HearthWriteAffiliates.php). Replaces the retired `hw_affiliate_apply` guest application handler. All actions require login (no `wp_ajax_nopriv_*`), POST field `nonce` verified against `hw_affiliate_self_nonce`, and return the standard `{ success, data }` envelope.

| Action | Auth | Nonce | POST params | Success `data` / notes |
|--------|------|-------|-------------|------------------------|
| `hw_affiliate_create_link` | Logged-in | `hw_affiliate_self_nonce` | optional `custom_code` (`[a-z0-9_-]{3,24}`, reserved words blocked), optional `platform`, optional `channel_url` | `{ created, message, state }` — creates or returns the member's permanent `?ref=<code>` link immediately |
| `hw_affiliate_update_profile` | Logged-in | `hw_affiliate_self_nonce` | `platform` (allowlisted or empty), `channel_url` (`http(s)://` or empty) | `{ message, state }` — updates optional channel metadata on an active link |
| `hw_affiliate_connect_stripe` | Logged-in | `hw_affiliate_self_nonce` | — | `{ url, message }` — returns Stripe Connect Express onboarding URL (or `503 connect_disabled` if unconfigured) |
| `hw_affiliate_request_payout` | Logged-in | `hw_affiliate_self_nonce` | — | `{ transfer_id, amount_cents, message, state }` — promotes mature commissions, enforces `active` status, `$50` (`5000` cents) minimum, `payouts_enabled`, and concurrency lock guard |

### Create Story / Chapters import (URL)

| Action | Auth | Nonce | Notes |
|--------|------|-------|-------|
| `hw_import_parse_url` | Logged-in | `hw_create_story` | Story/TOC URL → session; dedicated adapters (RR/SH/AO3/Wattpad/…) or best-effort generic; bodies may be pending |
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
| `hw_story_trust_report` | Public (logged-in preferred) | `hw_story_nonce` | Report a story with `reason` (+ evidence URL required for `stolen_work`) |
| `hw_story_trust_staff_lookup` | `edit_others_posts` | `hw_story_nonce` | Lookup by source URL / content hash / title |

Shared module: `PHP/HearthWriteImportUrl.php`. Validator: `hw_import_validate_result($parsed, 'certified'|'best_effort')`. Trust: `PHP/HearthWriteStoryTrust.php`.

---

## Social graph & direct messages

Module: `HearthWriteSocialGraph.php`, `HearthWriteMessages.php`. See [`social-messaging-system.md`](social-messaging-system.md).

| Action | Auth | Nonce | Notes |
|--------|------|-------|-------|
| `hw_social_follow_toggle` | Logged-in | `hw_story_nonce` | `user_id` — member follow/unfollow; rate-limited |
| `hw_social_follow_list` | Logged-in | `hw_story_nonce` | `user_id`, `mode=followers\|following`, `page` |
| `hw_friend_request_send` | Logged-in | `hw_story_nonce` | `user_id`; notifies recipient |
| `hw_friend_request_respond` | Logged-in | `hw_story_nonce` | `user_id`, `accept=1\|0` |
| `hw_friend_request_cancel` | Logged-in | `hw_story_nonce` | Cancel outgoing pending request |
| `hw_friend_remove` | Logged-in | `hw_story_nonce` | Unfriend |
| `hw_friend_list` | Logged-in | `hw_story_nonce` | Paginated friends for profile |
| `hw_friend_requests_list` | Logged-in | `hw_story_nonce` | Incoming + outgoing pending |
| `hw_user_block_toggle` | Logged-in | `hw_story_nonce` | Block/unblock; audited |
| `hw_user_block_list` | Logged-in | `hw_story_nonce` | Settings blocked roster |
| `hw_profile_guestbook_post` | Logged-in | `hw_story_nonce` | Public wall note; blocked users rejected |
| `hw_profile_guestbook_delete` | Logged-in | `hw_story_nonce` | Profile owner removes note |
| `hw_dm_send` | Logged-in | `hw_story_nonce` | `conversation_id` or `user_id` + `body`; rate-limited |
| `hw_dm_threads` | Logged-in | `hw_story_nonce` | Thread list + unread counts |
| `hw_dm_messages` | Logged-in | `hw_story_nonce` | `conversation_id`, optional `before_id` cursor |
| `hw_dm_mark_read` | Logged-in | `hw_story_nonce` | Update read cursor |
| `hw_dm_unread_count` | Logged-in | `hw_story_nonce` | Nav badge polling |
| `hw_dm_start` | Logged-in | `hw_story_nonce` | Open-or-create thread if policy allows |

## Social v2 — communities, posts, feed

Module: `HearthWriteSocialCore.php`, `HearthWriteSocialPosts.php`, `HearthWriteSocialApi.php` (lazy via `kchw_hw_load_social_v2()`). See [`social-system.md`](social-system.md).

| Action | Auth | Nonce | Notes |
|--------|------|-------|-------|
| `hw_social_community_create` | Logged-in | `hw_story_nonce` | `name`, `description`, `category_key`, optional `rules`, optional file fields `cover` and `icon` (JPG/PNG/WebP/GIF, 4MB) |
| `hw_social_community_join` | Logged-in | `hw_story_nonce` | `community_id`; `leave=1` to leave |
| `hw_social_community_invite` | Logged-in (`invite` cap) | `hw_story_nonce` | `community_id`, `invitee_id` or `invitee_login` |
| `hw_social_community_invite_respond` | Logged-in | `hw_story_nonce` | `invite_id`, `accept=1\|0` |
| `hw_social_community_update` | Logged-in (`edit_settings`) | `hw_story_nonce` | `community_id`, optional `name`, `description`, `category_key`, `rules`, optional file fields `cover` and `icon` |
| `hw_social_community_set_role` | Logged-in (`manage_roles`) | `hw_story_nonce` | `community_id`, `user_id`, `role=member\|moderator` (target must be lower rank; not self) |
| `hw_social_community_set_caps` | Logged-in (`manage_roles`) | `hw_story_nonce` | `community_id`, optional `moderator_caps` JSON, optional `user_id` + `caps` JSON |
| `hw_social_community_transfer` | Owner | `hw_story_nonce` | `community_id`, `new_owner_id` |
| `hw_social_community_moderate_member` | Logged-in | `hw_story_nonce` | `community_id`, `user_id`, `mode=kick\|ban\|timeout\|untimeout`; kick/ban need `kick_ban`; timeout/untimeout need `moderate_posts` + lower rank; timeout also `duration_minutes` (10–10080) |
| `hw_social_community_prompt_save` | Logged-in (`manage_prompts`) | `hw_story_nonce` | `community_id`, `title`, `body`, optional `prompt_id`, `status`, `opens_at`, `closes_at` |
| `hw_social_community_prompt_set_status` | Logged-in (`manage_prompts`) | `hw_story_nonce` | `community_id`, `prompt_id`, `status` |
| `hw_social_community_prompt_respond` | Active member | `hw_story_nonce` | `community_id`, `prompt_id`, `body` |
| `hw_social_community_event_save` | Logged-in (`manage_events`) | `hw_story_nonce` | `community_id`, `title`, `starts_at`, optional `event_id`, `description`, `location_url`, `ends_at`, `status` |
| `hw_social_community_event_set_status` | Logged-in (`manage_events`) | `hw_story_nonce` | `community_id`, `event_id`, `status` |
| `hw_social_post_create` | Logged-in | `hw_story_nonce` | `body`, `post_type`, `audience`, optional `community_id`, `tags` |
| `hw_social_post_delete` | Logged-in | `hw_story_nonce` | Soft-hide or archive (`mode=delete\|archive`); author or `moderate_posts` |
| `hw_social_comment_delete` | Logged-in | `hw_story_nonce` | Soft-hide comment (`comment_id`); author or `moderate_posts` |
| `hw_social_post_comment` | Logged-in | `hw_story_nonce` | `post_id`, `body`, optional `parent_id` |
| `hw_social_vote` | Logged-in | `hw_story_nonce` | `target_type=post\|comment`, `target_id`, `vote=1\|-1`; Commons Trust |
| `hw_social_appreciate` | Logged-in | `hw_story_nonce` | Legacy toggle; prefer `hw_social_vote` |
| `hw_social_topic_follow` | Logged-in | `hw_story_nonce` | `term_id` toggle |

**REST (read):** `GET hw/v1/social/communities`, `GET hw/v1/social/communities/{id}`, `GET hw/v1/social/posts/{id}`, `GET hw/v1/social/feed?tab=`, `GET hw/v1/social/messages`, `GET hw/v1/social/notifications`.

**REST:** `GET hearthwrite/v1/library/continue` — continue-reading items for current reader key (guest/user).

*Last reviewed against registered `wp_ajax_*` / `wp_ajax_nopriv_*` handlers in child theme PHP (**183** actions guarded by `hw_ajax_registry_guard()`). REST chapter-reader documented separately.*
