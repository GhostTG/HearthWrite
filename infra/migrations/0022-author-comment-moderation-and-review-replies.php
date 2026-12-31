<?php
/**
 * 0022 — Author chapter-comment moderation, story comment mutes, and author review replies.
 *
 * Updates:
 * - hw_chapter_comments: adds is_pinned, moderated_by, moderated_at, idx_chapter_pinned
 * - hw_story_comment_mutes: new per-story commenter mute table
 * - hw_story_reviews: adds author_reply_html, author_reply_at, author_reply_by
 */

return [
    'label' => 'Author chapter-comment moderation, story mutes & review replies',
    'up' => static function () {
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        if (!function_exists('hw_chapter_discussion_install_tables') && is_readable($theme . '/story-reader/HearthWriteChapterDiscussion.php')) {
            require_once $theme . '/story-reader/HearthWriteChapterDiscussion.php';
        }
        if (!function_exists('hw_review_store_install') && is_readable($theme . '/story-reader/HearthWriteReviewStore.php')) {
            require_once $theme . '/story-reader/HearthWriteReviewStore.php';
        }

        $ran = [];
        if (function_exists('hw_chapter_discussion_install_tables')) {
            delete_option('hw_chapter_discussion_db_v');
            hw_chapter_discussion_install_tables();
            $ran[] = 'hw_chapter_discussion_install_tables';
        }
        if (function_exists('hw_review_store_install')) {
            delete_option('hw_review_store_version');
            hw_review_store_install();
            $ran[] = 'hw_review_store_install';
        }

        return [
            'installers' => $ran,
            'tables' => ['hw_chapter_comments', 'hw_story_comment_mutes', 'hw_story_reviews'],
        ];
    },
];
