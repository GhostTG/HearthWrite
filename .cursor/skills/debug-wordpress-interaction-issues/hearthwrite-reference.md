# Hearthwrite interaction reference

Use during steps 5–8. Read only when debugging this project.

## Config objects (localized to JS)

| Object | Typical pages | Key fields |
|--------|---------------|------------|
| `HearthwriteCore` | Story | `ajaxUrl`, `nonce` |
| `HearthWriteChapterReader` | Chapter | `ajaxUrl`, `likeNonce`, `discussionNonce`, `discussionActions` |
| `HearthwriteExplore` | Explore | `ajaxUrl`, `nonce`, REST endpoints |
| `HearthwriteChapter` | Chapter tracking | `ajaxUrl`, `nonce` |

Enqueued from `wp-content/themes/kadence-child/functions.php` and PHP system files.

## Common AJAX actions

| Action | PHP file (approx.) |
|--------|-------------------|
| `hw_toggle_interaction` | HearthWriteCoreSystems.php |
| `hw_set_reader_status` | HearthWriteCoreSystems.php |
| `hw_track_story_view` | HearthWriteCoreSystems.php |
| `hw_submit_review` | HearthWriteCoreSystems.php |
| `hw_toggle_chapter_like` | HearthWriteCoreSystems.php |
| `hw_get_custom_lists` / `hw_create_custom_list` / `hw_toggle_custom_list_story` | HearthWriteCoreSystems.php |
| `hw_get_chapter_comments` / `hw_submit_chapter_comment` / `hw_vote_chapter_comment` | HearthWriteChapterDiscussion.php |
| `hw_get_chapter_emoji_reactions` / `hw_set_chapter_emoji_reaction` | HearthWriteChapterDiscussion.php |
| `hw_track_chapter_open` / `hw_track_scroll_milestone` / `hw_complete_chapter` / `hw_track_chapter_time` | HearthWriteTracking1.php |
| `hw_recalculate_story_metrics` | HearthWriteMetricsEngine.php |

## JS entry points

| File | Domain |
|------|--------|
| `JS/HearthWriteStoryFrontendJS.js` | Story page interactions |
| `JS/HearthWriteChapterReader.js` | Chapter reader, likes, emoji |
| `JS/HearthWriteChapterDiscussionReader.js` | Discussion UI |
| `JS/HearthWriteExplore.js` | Explore grid / filters |
| `JS/HearthWriteCollections.js` | Collections hub |

## Nonce checklist

- [ ] PHP: `check_ajax_referer('hw_story_nonce', 'nonce')`
- [ ] JS POST includes `nonce: <from localized object>`
- [ ] Property name in JS matches what PHP reads (`nonce`, not `security` unless handler expects that)
- [ ] `wp_ajax_nopriv_*` registered if guests must use the action

## Duplicate script hazard

Chapter reader: child theme dequeues `hw-chapter-reader` (WPCode) and enqueues `kchw-hw-chapter-reader`. If both run or handlers bind twice, see step 9.

## Debug logging

Chapter tracking and related systems may write via `hw_tracking_debug_log` when `WP_DEBUG` or tracking debug is enabled. Check logs before adding new `error_log` calls.
