<?php
/**
 * 0015 — Performance composite indexes (Phase 4C audit).
 *
 * Strictly additive: adds all 24 P0/P1/P2 composite indexes documented in
 * docs/architecture/db-index-audit.md across 12 custom hw_* tables.
 * Idempotent: skips missing tables and already-present indexes.
 */

return [
    'label' => 'Phase 4C performance composite indexes (24 indexes across 12 tables)',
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

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
                $skipped[] = "{$suffix}.{$index_name} (table absent)";
                continue;
            }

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
