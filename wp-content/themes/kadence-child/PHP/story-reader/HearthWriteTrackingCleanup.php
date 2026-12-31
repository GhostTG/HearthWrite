<?php
/**
 * Unique-reader recount, story-owner exclusion, and self-reader cleanup.
 * Loaded after HearthWriteTracking1.php (needs hw_tracking_table / mark helpers).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_tracking_story_owner_reader_keys')) {
    /**
     * Reader keys that must never count as unique readers of this story.
     *
     * @param int $story_id
     * @return list<string>
     */
    function hw_tracking_story_owner_reader_keys($story_id) {
        $story_id = absint($story_id);
        $keys = [];
        if ($story_id <= 0) {
            return $keys;
        }
        $author_id = (int) get_post_field('post_author', $story_id);
        if ($author_id > 0) {
            $keys[] = 'user_' . $author_id;
        }
        /**
         * @param list<string> $keys
         * @param int          $story_id
         */
        $keys = apply_filters('hw_tracking_story_owner_reader_keys', $keys, $story_id);
        $out = [];
        foreach ((array) $keys as $key) {
            $key = sanitize_text_field((string) $key);
            if ($key !== '') {
                $out[$key] = true;
            }
        }
        return array_keys($out);
    }
}

if (!function_exists('hw_tracking_reader_is_story_owner')) {
    /**
     * @param int    $story_id
     * @param string $reader_key
     */
    function hw_tracking_reader_is_story_owner($story_id, $reader_key): bool {
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($reader_key === '') {
            return false;
        }
        return in_array($reader_key, hw_tracking_story_owner_reader_keys($story_id), true);
    }
}

if (!function_exists('hw_tracking_list_unique_mark_keys')) {
    /**
     * Distinct non-owner reader_key values for a mark type.
     *
     * @param string       $column
     * @param int          $id
     * @param string       $mark_type
     * @param list<string> $exclude_keys
     * @return list<string>
     */
    function hw_tracking_list_unique_mark_keys($column, $id, $mark_type, array $exclude_keys = []): array {
        global $wpdb;
        $id = absint($id);
        $mark_type = sanitize_key((string) $mark_type);
        if ($id <= 0 || $mark_type === '' || !function_exists('hw_tracking_table')) {
            return [];
        }
        $marks = hw_tracking_table('hw_tracking_marks');
        if ($column === 'chapter_id') {
            $keys = $wpdb->get_col($wpdb->prepare(
                'SELECT DISTINCT reader_key FROM %i WHERE chapter_id = %d AND mark_type = %s AND reader_key <> \'\'',
                $marks,
                $id,
                $mark_type
            ));
        } else {
            $keys = $wpdb->get_col($wpdb->prepare(
                'SELECT DISTINCT reader_key FROM %i WHERE story_id = %d AND mark_type = %s AND reader_key <> \'\'',
                $marks,
                $id,
                $mark_type
            ));
        }
        if (!is_array($keys) || !$keys) {
            return [];
        }
        if ($exclude_keys) {
            $skip = array_fill_keys($exclude_keys, true);
            $keys = array_values(array_filter($keys, static function ($key) use ($skip) {
                return !isset($skip[(string) $key]);
            }));
        }
        return array_values(array_map('strval', $keys));
    }
}

if (!function_exists('hw_tracking_count_unique_mark_keys')) {
    /**
     * Distinct reader_key values for a mark type, excluding story owners.
     *
     * @param string               $column   story_id|chapter_id
     * @param int                  $id
     * @param string               $mark_type
     * @param list<string>         $exclude_keys
     */
    function hw_tracking_count_unique_mark_keys($column, $id, $mark_type, array $exclude_keys = []): int {
        return count(hw_tracking_list_unique_mark_keys($column, $id, $mark_type, $exclude_keys));
    }
}

if (!function_exists('hw_tracking_recount_story_unique_readers')) {
    /**
     * Sync unique-reader meta from marks. Story owners are excluded.
     *
     * @param int  $story_id
     * @param bool $deep When true, also rebuild per-chapter unique counts.
     * @return array{story_unique:int,chapters:array<int,int>}
     */
    function hw_tracking_recount_story_unique_readers($story_id, $deep = false) {
        global $wpdb;
        $story_id = absint($story_id);
        $out = ['story_unique' => 0, 'chapters' => []];
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return $out;
        }
        $owners = hw_tracking_story_owner_reader_keys($story_id);
        $story_keys = hw_tracking_list_unique_mark_keys(
            'story_id',
            $story_id,
            'hw_story_unique_reader_keys',
            $owners
        );
        $story_unique = count($story_keys);
        $weighted_unique = 0.0;
        foreach ($story_keys as $rk) {
            $weighted_unique += function_exists('hw_tracking_reader_weight') ? hw_tracking_reader_weight($rk) : 1.0;
        }
        update_post_meta($story_id, 'hw_story_unique_reader_count', max(0, $story_unique));
        update_post_meta($story_id, 'hw_story_weighted_unique_readers', round(max(0.0, $weighted_unique), 2));
        $out['story_unique'] = max(0, $story_unique);

        if ($deep) {
            $chapter_ids = get_posts([
                'post_type' => 'chapter',
                'post_status' => 'any',
                'posts_per_page' => -1,
                'fields' => 'ids',
                'meta_query' => [
                    [
                        'key' => 'story',
                        'value' => $story_id,
                        'compare' => '=',
                    ],
                ],
            ]);
            foreach ((array) $chapter_ids as $chapter_id) {
                $chapter_id = absint($chapter_id);
                if ($chapter_id <= 0) {
                    continue;
                }
                $chapter_unique = hw_tracking_count_unique_mark_keys(
                    'chapter_id',
                    $chapter_id,
                    'hw_chapter_unique_reader_keys',
                    $owners
                );
                update_post_meta($chapter_id, 'hw_chapter_unique_reader_count', max(0, $chapter_unique));
                $out['chapters'][$chapter_id] = max(0, $chapter_unique);
            }
        }

        $events = hw_tracking_table('hw_tracking_events');
        $when = hw_tracking_t2m(hw_tracking_now());
        if (!empty($owners)) {
            $placeholders = implode(',', array_fill(0, count($owners), '%s'));
            $params = array_merge([$events, $story_id, 'open', $when], $owners);
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQL.NotPrepared
            $recent_keys = (array) $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT reader_key FROM %i
                 WHERE story_id = %d AND event_type = %s
                   AND created_at >= DATE_SUB(%s, INTERVAL 7 DAY)
                   AND reader_key <> ''
                   AND reader_key NOT IN ($placeholders)",
                ...$params
            ));
            // phpcs:enable
        } else {
            $recent_keys = (array) $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT reader_key FROM %i
                 WHERE story_id = %d AND event_type = %s
                   AND created_at >= DATE_SUB(%s, INTERVAL 7 DAY)
                   AND reader_key <> ''",
                $events,
                $story_id,
                'open',
                $when
            ));
        }
        $open_unique = count($recent_keys);
        $recent_weighted = 0.0;
        foreach ($recent_keys as $rk) {
            $recent_weighted += function_exists('hw_tracking_reader_weight') ? hw_tracking_reader_weight((string) $rk) : 1.0;
        }
        update_post_meta($story_id, 'hw_recent_unique_reader_count_7d', max(0, $open_unique));
        update_post_meta($story_id, 'hw_recent_weighted_unique_7d', round(max(0.0, $recent_weighted), 2));

        return $out;
    }
}

if (!function_exists('hw_tracking_count_owner_marks')) {
    /**
     * @param string       $column story_id|chapter_id
     * @param int          $id
     * @param string       $mark_type
     * @param list<string> $owners
     */
    function hw_tracking_count_owner_marks($column, $id, $mark_type, array $owners): int {
        global $wpdb;
        $id = absint($id);
        $mark_type = sanitize_key((string) $mark_type);
        if ($id <= 0 || !$owners || !function_exists('hw_tracking_table')) {
            return 0;
        }
        $marks = hw_tracking_table('hw_tracking_marks');
        $total = 0;
        foreach ($owners as $owner_key) {
            $owner_key = sanitize_text_field((string) $owner_key);
            if ($owner_key === '') {
                continue;
            }
            if ($column === 'chapter_id') {
                $total += (int) $wpdb->get_var($wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE chapter_id = %d AND mark_type = %s AND reader_key = %s',
                    $marks,
                    $id,
                    $mark_type,
                    $owner_key
                ));
            } else {
                $total += (int) $wpdb->get_var($wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE story_id = %d AND mark_type = %s AND reader_key = %s',
                    $marks,
                    $id,
                    $mark_type,
                    $owner_key
                ));
            }
        }
        return $total;
    }
}

if (!function_exists('hw_tracking_delete_owner_marks')) {
    /**
     * @param string       $column story_id|chapter_id
     * @param int          $id
     * @param string       $mark_type
     * @param list<string> $owners
     */
    function hw_tracking_delete_owner_marks($column, $id, $mark_type, array $owners): int {
        global $wpdb;
        $id = absint($id);
        $column = ($column === 'chapter_id') ? 'chapter_id' : 'story_id';
        $mark_type = sanitize_key((string) $mark_type);
        if ($id <= 0 || !$owners || !function_exists('hw_tracking_table')) {
            return 0;
        }
        $marks = hw_tracking_table('hw_tracking_marks');
        $deleted = 0;
        foreach ($owners as $owner_key) {
            $owner_key = sanitize_text_field((string) $owner_key);
            if ($owner_key === '') {
                continue;
            }
            $ok = $wpdb->delete(
                $marks,
                [
                    $column => $id,
                    'mark_type' => $mark_type,
                    'reader_key' => $owner_key,
                ],
                ['%d', '%s', '%s']
            );
            if ($ok !== false) {
                $deleted += (int) $ok;
            }
        }
        return $deleted;
    }
}

if (!function_exists('hw_tracking_cleanup_self_readers')) {
    /**
     * Idempotent, batched removal of author self-reader unique marks.
     * Does NOT run on page load. Prefer: `wp hw tracking cleanup-self-readers`.
     *
     * @param array{dry_run?:bool,batch?:int,force?:bool,logger?:callable} $args
     * @return array{status:string,deleted:int,stories:int,recounted:int,remaining:int,dry_run:bool,skipped:bool,message:string}
     */
    function hw_tracking_cleanup_self_readers(array $args = []) {
        global $wpdb;
        $dry_run = !empty($args['dry_run']);
        $force = !empty($args['force']);
        $batch = max(1, min(500, (int) ($args['batch'] ?? 100)));
        $logger = isset($args['logger']) && is_callable($args['logger']) ? $args['logger'] : null;
        $option = 'hw_tracking_self_reader_cleanup_v';
        $version = 1;

        $log = static function ($msg) use ($logger) {
            if ($logger) {
                call_user_func($logger, (string) $msg);
            }
            if (function_exists('hw_log')) {
                hw_log('info', 'tracking', (string) $msg);
            }
        };

        if (!$force && (int) get_option($option, 0) >= $version) {
            $log('Self-reader cleanup already at version ' . $version . '; pass force=1 to re-scan.');
            return [
                'status' => 'ok',
                'deleted' => 0,
                'stories' => 0,
                'recounted' => 0,
                'remaining' => 0,
                'dry_run' => $dry_run,
                'skipped' => true,
                'message' => 'already complete',
            ];
        }

        if (!function_exists('hw_tracking_table_exists') || !hw_tracking_table_exists('hw_tracking_marks')) {
            return [
                'status' => 'error',
                'deleted' => 0,
                'stories' => 0,
                'recounted' => 0,
                'remaining' => 0,
                'dry_run' => $dry_run,
                'skipped' => false,
                'message' => 'hw_tracking_marks missing',
            ];
        }

        $marks = hw_tracking_table('hw_tracking_marks');
        $deleted = 0;
        $stories_touched = [];
        $offset = 0;

        while (true) {
            $story_ids = get_posts([
                'post_type' => 'story',
                'post_status' => 'any',
                'posts_per_page' => $batch,
                'offset' => $offset,
                'fields' => 'ids',
                'orderby' => 'ID',
                'order' => 'ASC',
                'no_found_rows' => true,
            ]);
            if (empty($story_ids)) {
                break;
            }
            $offset += count($story_ids);

            foreach ($story_ids as $story_id) {
                $story_id = absint($story_id);
                $owners = hw_tracking_story_owner_reader_keys($story_id);
                if (!$owners) {
                    continue;
                }

                $story_count = hw_tracking_count_owner_marks(
                    'story_id',
                    $story_id,
                    'hw_story_unique_reader_keys',
                    $owners
                );

                $chapter_ids = get_posts([
                    'post_type' => 'chapter',
                    'post_status' => 'any',
                    'posts_per_page' => -1,
                    'fields' => 'ids',
                    'meta_query' => [
                        [
                            'key' => 'story',
                            'value' => $story_id,
                            'compare' => '=',
                        ],
                    ],
                    'no_found_rows' => true,
                ]);
                $chapter_count = 0;
                foreach ((array) $chapter_ids as $chapter_id) {
                    $chapter_count += hw_tracking_count_owner_marks(
                        'chapter_id',
                        absint($chapter_id),
                        'hw_chapter_unique_reader_keys',
                        $owners
                    );
                }

                $row_total = $story_count + $chapter_count;
                if ($row_total <= 0) {
                    continue;
                }
                $stories_touched[$story_id] = true;
                $log(sprintf(
                    'story %d: %d story-mark(s), %d chapter-mark(s)%s',
                    $story_id,
                    $story_count,
                    $chapter_count,
                    $dry_run ? ' (dry-run)' : ''
                ));

                if ($dry_run) {
                    $deleted += $row_total;
                    continue;
                }

                $deleted += hw_tracking_delete_owner_marks(
                    'story_id',
                    $story_id,
                    'hw_story_unique_reader_keys',
                    $owners
                );
                foreach ((array) $chapter_ids as $chapter_id) {
                    $deleted += hw_tracking_delete_owner_marks(
                        'chapter_id',
                        absint($chapter_id),
                        'hw_chapter_unique_reader_keys',
                        $owners
                    );
                }

                hw_tracking_recount_story_unique_readers($story_id, true);
            }
        }

        $remaining = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i m
             INNER JOIN %i p ON p.ID = m.story_id AND p.post_type = %s
             WHERE m.mark_type = %s
               AND m.reader_key = CONCAT(%s, p.post_author)",
            $marks,
            $wpdb->posts,
            'story',
            'hw_story_unique_reader_keys',
            'user_'
        ));

        if (!$dry_run && $remaining === 0) {
            update_option($option, $version, false);
        }

        $message = sprintf(
            'deleted=%d stories=%d recounted=%d remaining=%d',
            $deleted,
            count($stories_touched),
            $dry_run ? 0 : count($stories_touched),
            $remaining
        );
        $log('Self-reader cleanup finished: ' . $message);

        return [
            'status' => 'ok',
            'deleted' => $deleted,
            'stories' => count($stories_touched),
            'recounted' => $dry_run ? 0 : count($stories_touched),
            'remaining' => $remaining,
            'dry_run' => $dry_run,
            'skipped' => false,
            'message' => $message,
        ];
    }
}

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    /**
     * Remove author self-reader unique marks, then recount.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Count and log without deleting.
     *
     * [--batch=<n>]
     * : Stories per page (default 100).
     *
     * [--force]
     * : Re-run even when hw_tracking_self_reader_cleanup_v is set.
     *
     * ## EXAMPLES
     *
     *     wp hw tracking cleanup-self-readers --dry-run
     *     wp hw tracking cleanup-self-readers --batch=50
     */
    WP_CLI::add_command('hw tracking cleanup-self-readers', static function ($args, $assoc) {
        $result = hw_tracking_cleanup_self_readers([
            'dry_run' => !empty($assoc['dry-run']),
            'batch' => isset($assoc['batch']) ? (int) $assoc['batch'] : 100,
            'force' => !empty($assoc['force']),
            'logger' => static function ($msg) {
                WP_CLI::log($msg);
            },
        ]);
        if (($result['status'] ?? '') !== 'ok') {
            WP_CLI::error((string) ($result['message'] ?? 'cleanup failed'));
        }
        WP_CLI::success(wp_json_encode($result));
    });
}
