<?php
/**
 * 0019 — Drop redundant duplicate and leftmost-prefix indexes across hw_* tables.
 *
 * Removes 26 non-unique indexes that are strictly covered by an existing UNIQUE
 * or wider composite index with identical leading column order and equal or
 * wider prefix length (including legacy prefix indexes superseded by Migration
 * 0015). Idempotent: checks INFORMATION_SCHEMA.STATISTICS for both the target
 * non-unique index and its surviving covering index before every DROP INDEX.
 */

return [
    'label' => 'Drop 26 redundant duplicate and leftmost-prefix indexes across 21 hw_* tables',
    'up' => static function () {
        global $wpdb;

        // [table_suffix, drop_index, covering_surviving_index]
        $specs = [
            // Exact duplicates of UNIQUE indexes
            ['hw_progression_log',         'user_reason_ref',      'uniq_user_reason_ref'],
            ['hw_prompt_submissions',      'idx_user_prompt',      'uniq_user_prompt'],

            // Superseded prefix indexes (covered by Migration 0015 full-column indexes)
            ['hw_notifications',           'idx_reader_created',   'idx_reader_full_created'],
            ['hw_notifications',           'idx_reader_unread',    'idx_reader_full_unread'],

            // Redundant leftmost prefixes covered by Migration 0015 composites
            ['hw_dm_messages',             'idx_conv_id',          'idx_conv_id_sender'],
            ['hw_reader_interactions',     'idx_story_type',       'idx_story_type_value'],
            ['hw_reader_interactions',     'idx_reader_type',      'idx_reader_type_story'],
            ['hw_story_reviews',           'idx_user',             'idx_user_updated'],
            ['hw_story_reviews',           'idx_story_score',      'idx_story_score_updated'],
            ['hw_tracking_events',         'idx_story_event_time', 'idx_story_event_time_reader'],

            // Redundant leftmost prefixes covered by existing UNIQUE indexes
            ['hw_chapter_comment_votes',   'idx_comment',          'uniq_comment_reader'],
            ['hw_chapter_emoji_reactions', 'idx_chapter',          'uniq_chapter_reader'],
            ['hw_chapter_likes',           'idx_chapter',          'uniq_chapter_reader'],
            ['hw_community_members',       'idx_scope',            'uniq_member'],
            ['hw_community_reactions',     'idx_target',           'uniq_reaction'],
            ['hw_community_votes',         'idx_target',           'uniq_vote'],
            ['hw_cosmetic_inventory',      'idx_user',             'uniq_user_item'],
            ['hw_cosmetic_showcase',       'idx_user',             'uniq_user_slot'],
            ['hw_prompt_event_log',        'idx_user',             'uniq_user_event_ref'],
            ['hw_prompt_votes',            'idx_submission',       'uniq_submission_user'],
            ['hw_reader_device_signals',   'idx_story',            'uniq_story_device_reader'],
            ['hw_reader_geo_signals',      'idx_story',            'uniq_story_geo_reader'],
            ['hw_reader_interactions',     'idx_story_reader',     'uniq_story_reader_type'],
            ['hw_reader_source_signals',   'idx_story',            'uniq_story_source_reader'],
            ['hw_story_manager_links',     'idx_story_from',       'uniq_link'],
            ['hw_story_reviews',           'idx_story',            'uniq_story_reader'],
        ];

        $dropped = [];
        $skipped = [];

        foreach ($specs as [$suffix, $drop_index, $covering_index]) {
            $table = $wpdb->prefix . $suffix;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
                $skipped[] = "{$suffix}.{$drop_index} (table absent)";
                continue;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT INDEX_NAME, MIN(NON_UNIQUE) AS non_unique
                     FROM INFORMATION_SCHEMA.STATISTICS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME IN (%s, %s)
                     GROUP BY INDEX_NAME',
                    $table,
                    $drop_index,
                    $covering_index
                ),
                ARRAY_A
            );

            $present = [];
            foreach ((array) $rows as $row) {
                $present[(string) ($row['INDEX_NAME'] ?? '')] = (int) ($row['non_unique'] ?? 1);
            }

            if (!array_key_exists($drop_index, $present)) {
                $skipped[] = "{$suffix}.{$drop_index} (absent)";
                continue;
            }

            // Safety guard: never drop a UNIQUE index or drop without verified surviving cover.
            if ($present[$drop_index] === 0) {
                $skipped[] = "{$suffix}.{$drop_index} (skipped: unique)";
                continue;
            }
            if (!array_key_exists($covering_index, $present)) {
                $skipped[] = "{$suffix}.{$drop_index} (skipped: covering {$covering_index} absent)";
                continue;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $ok = $wpdb->query($wpdb->prepare('ALTER TABLE %i DROP INDEX %i', $table, $drop_index));
            if ($ok === false) {
                throw new RuntimeException(sprintf(
                    'Failed dropping index %s.%s: %s',
                    $table,
                    $drop_index,
                    (string) $wpdb->last_error
                ));
            }
            $dropped[] = "{$suffix}.{$drop_index} (covered by {$covering_index})";
        }

        return [
            'dropped' => $dropped,
            'skipped' => $skipped,
        ];
    },
];
