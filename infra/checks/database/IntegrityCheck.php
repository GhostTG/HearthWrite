<?php
/**
 * Read-only database integrity auditor. Never calls hw_run_integrity_repair.
 */
function hw_infra_run_integrity(HwInfra_Report $report, array $opts = []): HwInfra_Report {
    if (!HwInfra_Bootstrap::loadWordPress()) {
        $report->addCheck('database_integrity', HwInfra_Status::SKIP, 'requires WordPress');
        return $report;
    }
    global $wpdb;

    $story_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='story' AND post_status IN ('publish','draft','private')");
    $chapter_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='chapter' AND post_status IN ('publish','draft','private')");
    $report->addCheck('stories', HwInfra_Status::PASS, (string) $story_count);
    $report->addCheck('chapters', HwInfra_Status::PASS, (string) $chapter_count);

    // Chapters without valid story meta
    $orphan_chapters = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->posts} c
         LEFT JOIN {$wpdb->postmeta} m ON m.post_id=c.ID AND m.meta_key='story'
         LEFT JOIN {$wpdb->posts} s ON s.ID=CAST(m.meta_value AS UNSIGNED) AND s.post_type='story'
         WHERE c.post_type='chapter' AND c.post_status IN ('publish','draft','private')
           AND (m.meta_value IS NULL OR m.meta_value='' OR s.ID IS NULL)"
    );
    $report->addCheck(
        'orphaned_chapters',
        $orphan_chapters > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS,
        (string) $orphan_chapters
    );
    if ($orphan_chapters > 0) {
        $samples = $wpdb->get_col(
            "SELECT c.ID FROM {$wpdb->posts} c
             LEFT JOIN {$wpdb->postmeta} m ON m.post_id=c.ID AND m.meta_key='story'
             LEFT JOIN {$wpdb->posts} s ON s.ID=CAST(m.meta_value AS UNSIGNED) AND s.post_type='story'
             WHERE c.post_type='chapter' AND c.post_status IN ('publish','draft','private')
               AND (m.meta_value IS NULL OR m.meta_value='' OR s.ID IS NULL)
             LIMIT 10"
        );
        $report->addFinding(HwInfra_Status::WARNING, 'Orphaned chapters (sample IDs)', implode(', ', $samples ?: []));
    }

    // Stories with missing author (post_author = 0)
    $no_author = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='story' AND post_status='publish' AND post_author=0"
    );
    $report->addCheck(
        'stories_without_authors',
        $no_author > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS,
        (string) $no_author
    );

    // Orphan hw_* rows (bounded)
    $tables = [];
    if (function_exists('hw_table_name')) {
        $tables = [
            'hw_reader_interactions' => 'story_id',
            'hw_chapter_likes' => 'chapter_id',
            'hw_reader_list_items' => 'story_id',
        ];
    }
    $orphan_rows = 0;
    foreach ($tables as $suffix => $col) {
        $tbl = hw_table_name($suffix);
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            continue;
        }
        $post_type = $col === 'chapter_id' ? 'chapter' : 'story';
        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i t
                 LEFT JOIN {$wpdb->posts} p ON p.ID = t.%i
                 WHERE p.ID IS NULL OR p.post_type <> %s
                 LIMIT 5000",
                $tbl,
                $col,
                $post_type
            )
        );
        // MySQL COUNT ignores LIMIT; use subquery for sample bound
        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT t.%i FROM %i t
                    LEFT JOIN {$wpdb->posts} p ON p.ID = t.%i
                    WHERE p.ID IS NULL OR p.post_type <> %s
                    LIMIT 5000
                 ) x",
                $col,
                $tbl,
                $col,
                $post_type
            )
        );
        if ($count > 0) {
            $orphan_rows += $count;
            $report->addFinding(HwInfra_Status::WARNING, "Orphan rows in {$suffix}", (string) $count);
        }
    }
    $report->addCheck(
        'orphan_hw_rows',
        $orphan_rows > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS,
        (string) $orphan_rows
    );

    // List items without list header
    if (function_exists('hw_table_name')) {
        $items = hw_table_name('hw_reader_list_items');
        $lists = hw_table_name('hw_reader_lists');
        if (
            $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $items)) === $items
            && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lists)) === $lists
        ) {
            $bad = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*) FROM (
                        SELECT i.id FROM %i i
                        LEFT JOIN %i l ON l.id = i.list_id
                        WHERE l.id IS NULL
                        LIMIT 5000
                     ) x',
                    $items,
                    $lists
                )
            );
            $report->addCheck(
                'list_items_without_list',
                $bad > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS,
                (string) $bad
            );
        }
    }

    $report->addCheck('mutation', HwInfra_Status::PASS, 'read-only — integrity repair NOT invoked');
    return $report;
}
