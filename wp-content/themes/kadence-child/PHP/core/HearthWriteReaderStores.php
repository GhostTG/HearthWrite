<?php
/**
 * Declarative registry of every table keyed by a reader identity, plus the
 * generic merge engine that walks it.
 *
 * Why this exists: hw_merge_reader_identity() was eleven near-identical hand
 * written SQL blocks. Ten of the seventeen reader-keyed tables were covered.
 * The other seven — reader lists, list items, notifications, reader origins and
 * the three signal tables — silently kept pointing at the guest key after
 * login, so the reader lost them. Worse, the duplication is where the last real
 * bug lived: a same-table INSERT...SELECT that returned zero rows, followed by a
 * DELETE that permanently dropped the guest's data.
 *
 * Every merge now goes through hw_reader_store_merge(), so the derived-table
 * workaround for that bug is written once and cannot be forgotten by the next
 * table someone adds.
 *
 * Descriptor fields:
 *
 *   table     string  Logical table name, without the wpdb prefix.
 *   resolver  string  'table' for hw_table_name(), 'tracking' for
 *                     hw_tracking_table(). Both exist; they are not the same.
 *   strategy  string  How guest rows are folded into user rows:
 *                       upsert        INSERT...SELECT ... ON DUPLICATE KEY
 *                                     UPDATE using `merge`, then DELETE guest.
 *                       insert_ignore Keep whichever row already exists.
 *                                     For first-touch facts.
 *                       reassign      Plain UPDATE of reader_key. For tables
 *                                     with no unique constraint on the reader.
 *                       via           Merged as a side effect of another store;
 *                                     listed so coverage checks can see it.
 *   merge     array   column => op, applied only by `upsert`:
 *                       newer     take the guest row's value
 *                       positive  take the guest row's value when > 0
 *                       greatest  MAX of both
 *                       least     MIN of both, NULL-safe
 *                       sum       add the two
 *   stamp_user_id bool Set user_id from the destination key when it is a real
 *                     account. Rows owned by a user should say so.
 *   note      string  Why this store behaves the way it does.
 *
 * Coverage is enforced, not assumed: `hw-infra.php drift` FAILs when a table
 * with a reader_key column is absent here, and hw-merge-smoke.php seeds and
 * asserts every entry.
 *
 * @see docs/interaction-system.md
 * @see infra/bin/hw-merge-smoke.php
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_reader_keyed_stores')) {
    /**
     * @return array<string,array<string,mixed>>
     */
    function hw_reader_keyed_stores() {
        $stores = [
            'hw_reader_interactions' => [
                'resolver' => 'table',
                'strategy' => 'upsert',
                'stamp_user_id' => true,
                'merge' => [
                    'interaction_value' => 'newer',
                    'interaction_post_id' => 'positive',
                    'user_id' => 'positive',
                    'updated_at' => 'newer',
                ],
            ],

            'hw_review_votes' => [
                'resolver' => 'table',
                'strategy' => 'upsert',
                'stamp_user_id' => true,
                'merge' => [
                    'vote_value' => 'newer',
                    'user_id' => 'positive',
                    'updated_at' => 'newer',
                ],
            ],

            'hw_story_reviews' => [
                'resolver' => 'table',
                'strategy' => 'callback',
                'callback' => 'hw_reader_store_merge_reviews',
                'stamp_user_id' => true,
                'note' => 'A guest who reviews then signs up keeps the review. '
                    . 'review_id is unique and also referenced by hw_review_votes, '
                    . 'so merge cannot INSERT...SELECT the guest row: that collides '
                    . 'with the still-live guest handle. Reassign when the account '
                    . 'has no review; otherwise copy ratings onto the account row '
                    . 'and drop the guest (account review_id wins).',
                'merge' => [
                    'rating_overall' => 'newer',
                    'rating_story' => 'newer',
                    'rating_characters' => 'newer',
                    'rating_worldbuilding' => 'newer',
                    'rating_writing' => 'newer',
                    'rating_pacing' => 'newer',
                    'recommend' => 'newer',
                    'review_html' => 'newer',
                    'upvote_count' => 'greatest',
                    'downvote_count' => 'greatest',
                    'net_score' => 'greatest',
                    'interaction_post_id' => 'positive',
                    'user_id' => 'positive',
                    'updated_at' => 'newer',
                ],
            ],

            'hw_chapter_likes' => [
                'resolver' => 'table',
                'strategy' => 'upsert',
                'stamp_user_id' => true,
                'merge' => [
                    'user_id' => 'positive',
                    'updated_at' => 'newer',
                ],
            ],

            'hw_chapter_comments' => [
                'resolver' => 'table',
                'strategy' => 'reassign',
                'stamp_user_id' => true,
                'note' => 'No unique key on the reader; a reader may leave many comments.',
            ],

            'hw_chapter_comment_votes' => [
                'resolver' => 'table',
                'strategy' => 'upsert',
                'stamp_user_id' => true,
                'merge' => [
                    'vote' => 'newer',
                    'user_id' => 'positive',
                    'updated_at' => 'newer',
                ],
            ],

            'hw_chapter_emoji_reactions' => [
                'resolver' => 'table',
                'strategy' => 'upsert',
                'stamp_user_id' => true,
                'merge' => [
                    'emoji' => 'newer',
                    'user_id' => 'positive',
                    'updated_at' => 'newer',
                ],
            ],

            'hw_chapter_poll_votes' => [
                'resolver' => 'table',
                'strategy' => 'upsert',
                'stamp_user_id' => true,
                'merge' => [
                    'option_index' => 'newer',
                    'user_id' => 'positive',
                    'updated_at' => 'newer',
                ],
            ],

            'hw_tracking_marks' => [
                'resolver' => 'tracking',
                'strategy' => 'insert_ignore',
                'note' => 'A mark is a fact that happened once; re-marking is meaningless.',
            ],

            'hw_tracking_state' => [
                'resolver' => 'tracking',
                'strategy' => 'upsert',
                'merge' => [
                    'active_seconds' => 'greatest',
                    'milestone_reached' => 'greatest',
                    'completed' => 'greatest',
                    'bounce_counted' => 'greatest',
                    'last_read_at' => 'greatest',
                    'last_completed_at' => 'greatest',
                    'return_24h' => 'greatest',
                    'return_3d' => 'greatest',
                    'return_7d' => 'greatest',
                    'bookmark_scroll_y' => 'bookmark_newer',
                    'bookmark_para_idx' => 'bookmark_newer',
                    'bookmark_saved_at' => 'greatest',
                    'updated_at' => 'newer',
                ],
                'note' => 'Progress is a high-water mark: reading as a guest then logging in must never move a reader backwards. Saved scroll bookmarks merge by newest bookmark_saved_at.',
            ],

            'hw_tracking_sessions' => [
                'resolver' => 'tracking',
                'strategy' => 'upsert',
                'merge' => [
                    'last_activity_at' => 'greatest',
                    'chapters_opened' => 'greatest',
                    'seconds_spent' => 'greatest',
                ],
            ],

            'hw_tracking_events' => [
                'resolver' => 'tracking',
                'strategy' => 'reassign',
                'note' => 'Append-only log; every row is its own event.',
            ],

            /* --- Stores that were silently missed before the registry. --- */

            'hw_tracking_reader_origins' => [
                'resolver' => 'tracking',
                'strategy' => 'insert_ignore',
                'note' => 'First-touch attribution. The guest visit is the true origin, so it only lands when the user has none.',
            ],

            'hw_tracking_session_attribution' => [
                'resolver' => 'table',
                'strategy' => 'reassign',
                'note' => 'Keyed by session_id; reassigning reader_key preserves guest UTM/promo attribution through login.',
            ],

            'hw_reader_geo_signals' => [
                'resolver' => 'table',
                'strategy' => 'upsert',
                'stamp_user_id' => true,
                'merge' => [
                    'first_seen_at' => 'least',
                    'last_seen_at' => 'greatest',
                    'signal_count' => 'sum',
                ],
                'note' => 'Counts are additive: the same reader produced both halves.',
            ],

            'hw_reader_device_signals' => [
                'resolver' => 'table',
                'strategy' => 'upsert',
                'stamp_user_id' => true,
                'merge' => [
                    'first_seen_at' => 'least',
                    'last_seen_at' => 'greatest',
                    'signal_count' => 'sum',
                ],
            ],

            'hw_reader_source_signals' => [
                'resolver' => 'table',
                'strategy' => 'upsert',
                'stamp_user_id' => true,
                'merge' => [
                    'first_seen_at' => 'least',
                    'last_seen_at' => 'greatest',
                    'signal_count' => 'sum',
                ],
            ],

            'hw_notifications' => [
                'resolver' => 'table',
                'strategy' => 'reassign',
                'note' => 'Read state travels with the row; a notification earned as a guest is still owed.',
            ],

            'hw_reader_lists' => [
                'resolver' => 'table',
                'strategy' => 'callback',
                'callback' => 'hw_reader_store_merge_lists',
                'note' => 'Label collisions must fold rather than duplicate, so the reader does not end up with two shelves named "Favorites".',
            ],

            'hw_reader_list_items' => [
                'resolver' => 'table',
                'strategy' => 'via',
                'via' => 'hw_reader_lists',
                'key' => 'list_id',
                'note' => 'Keyed by list_id, not reader_key; it moves when its parent list moves.',
            ],
        ];

        foreach ($stores as $table => $descriptor) {
            $stores[$table]['table'] = $table;
            $stores[$table]['key'] = $descriptor['key'] ?? 'reader_key';
            $stores[$table]['merge'] = $descriptor['merge'] ?? [];
            $stores[$table]['stamp_user_id'] = !empty($descriptor['stamp_user_id']);
        }

        /**
         * Register a reader-keyed table so identity merge covers it.
         *
         * @param array<string,array<string,mixed>> $stores
         */
        return (array) apply_filters('hw_reader_keyed_stores', $stores);
    }
}

if (!function_exists('hw_reader_store_table')) {
    /**
     * Resolve a descriptor to a real, existing table name.
     *
     * @param array<string,mixed> $store
     * @return string Empty when the table is not installed.
     */
    function hw_reader_store_table(array $store) {
        global $wpdb;

        $name = '';
        if (($store['resolver'] ?? 'table') === 'tracking' && function_exists('hw_tracking_table')) {
            $name = (string) hw_tracking_table($store['table']);
        } elseif (function_exists('hw_table_name')) {
            $name = (string) hw_table_name($store['table']);
        }
        if ($name === '') {
            return '';
        }

        static $exists = [];
        if (!isset($exists[$name])) {
            $exists[$name] = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name)) === $name);
        }

        return $exists[$name] ? $name : '';
    }
}

if (!function_exists('hw_reader_store_columns')) {
    /**
     * Column names for a table, minus the auto-increment id.
     *
     * @return list<string>
     */
    function hw_reader_store_columns($table) {
        global $wpdb;

        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }

        $columns = (array) $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $table));
        $cache[$table] = array_values(array_filter(
            array_map('strval', $columns),
            static function ($column) {
                return $column !== 'id';
            }
        ));

        return $cache[$table];
    }
}

if (!function_exists('hw_reader_store_merge')) {
    /**
     * Fold one store's rows from $from_key into $to_key.
     *
     * The `upsert` and `insert_ignore` paths both read through a derived table:
     *
     *     INSERT INTO t (...) SELECT ... FROM (SELECT ... FROM t WHERE ...) AS _hw_merge_src
     *
     * The wrapper is load-bearing. MySQL refuses to read and write the same
     * table in one statement, and the failure mode is silent — the SELECT
     * returns zero rows, the INSERT is a no-op, and the DELETE that follows
     * destroys the guest's data. That bug shipped once. Do not unwrap this.
     *
     * @param array<string,mixed> $store
     * @param string $from_key
     * @param string $to_key
     * @return int Rows moved.
     */
    function hw_reader_store_merge(array $store, $from_key, $to_key) {
        global $wpdb;

        $strategy = (string) ($store['strategy'] ?? 'upsert');
        if ($strategy === 'via') {
            return 0;
        }

        $table = hw_reader_store_table($store);
        if ($table === '') {
            return 0;
        }

        if ($strategy === 'callback') {
            $callback = (string) ($store['callback'] ?? '');
            return function_exists($callback) ? (int) $callback($table, $from_key, $to_key) : 0;
        }

        $key = (string) $store['key'];
        $columns = hw_reader_store_columns($table);
        if (!in_array($key, $columns, true)) {
            return 0;
        }

        $user_id = hw_reader_store_user_id($to_key);
        $stamp = !empty($store['stamp_user_id']) && $user_id > 0 && in_array('user_id', $columns, true);

        if ($strategy === 'reassign') {
            if ($stamp) {
                $wpdb->query($wpdb->prepare(
                    'UPDATE %i SET %i = %s, user_id = %d WHERE %i = %s',
                    $table,
                    $key,
                    $to_key,
                    $user_id,
                    $key,
                    $from_key
                ));
            } else {
                $wpdb->query($wpdb->prepare(
                    'UPDATE %i SET %i = %s WHERE %i = %s',
                    $table,
                    $key,
                    $to_key,
                    $key,
                    $from_key
                ));
            }
            return (int) $wpdb->rows_affected;
        }

        // Build the projection: every column carried across, with the reader key
        // rewritten to the destination and user_id stamped where asked.
        $select = [];
        $params = [];
        foreach ($columns as $column) {
            if ($column === $key) {
                $select[] = '%s';
                $params[] = $to_key;
            } elseif ($stamp && $column === 'user_id') {
                $select[] = '%d';
                $params[] = $user_id;
            } else {
                $select[] = $column;
            }
        }

        $inner = array_values(array_diff($columns, [$key]));
        $verb = $strategy === 'insert_ignore' ? 'INSERT IGNORE' : 'INSERT';

        $sql = sprintf(
            '%s INTO %s (%s) SELECT %s FROM (SELECT %s FROM %s WHERE %s=%%s) AS _hw_merge_src',
            $verb,
            $table,
            implode(',', $columns),
            implode(',', $select),
            implode(',', $inner),
            $table,
            $key
        );
        $params[] = $from_key;

        $merge_rules = array_intersect_key((array) $store['merge'], array_flip($columns));
        $on_duplicate = hw_reader_store_on_duplicate($table, $merge_rules);
        if ($strategy === 'upsert' && $on_duplicate !== '') {
            $sql .= ' ON DUPLICATE KEY UPDATE ' . $on_duplicate;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query($wpdb->prepare($sql, $params));

        return (int) $wpdb->delete($table, [$key => $from_key], ['%s']);
    }
}

if (!function_exists('hw_reader_store_on_duplicate')) {
    /**
     * Render the ON DUPLICATE KEY UPDATE clause for a store's merge rules.
     *
     * @param array<string,string> $merge
     * @return string
     */
    function hw_reader_store_on_duplicate($table, array $merge) {
        $parts = [];

        foreach ($merge as $column => $op) {
            switch ($op) {
                case 'greatest':
                    // GREATEST() returns NULL if any argument is NULL, which
                    // would wipe a real value with an absent one, so both sides
                    // get a floor. The floor has to match the column's type:
                    // GREATEST(25, '1970-01-01 00:00:00') compares as strings
                    // and yields '25' over '100'.
                    $floor = hw_reader_store_column_floor($table, $column);
                    $parts[] = sprintf(
                        '%1$s=GREATEST(COALESCE(%2$s.%1$s,%3$s),COALESCE(VALUES(%1$s),%3$s))',
                        $column,
                        $table,
                        $floor
                    );
                    break;
                case 'least':
                    $parts[] = sprintf(
                        '%1$s=LEAST(COALESCE(%2$s.%1$s,VALUES(%1$s)),COALESCE(VALUES(%1$s),%2$s.%1$s))',
                        $column,
                        $table
                    );
                    break;
                case 'sum':
                    $parts[] = sprintf('%1$s=COALESCE(%2$s.%1$s,0)+COALESCE(VALUES(%1$s),0)', $column, $table);
                    break;
                case 'positive':
                    $parts[] = sprintf('%1$s=IF(VALUES(%1$s)>0,VALUES(%1$s),%2$s.%1$s)', $column, $table);
                    break;
                case 'bookmark_newer':
                    $parts[] = sprintf(
                        "%1\$s=IF(VALUES(bookmark_saved_at) IS NOT NULL AND COALESCE(VALUES(bookmark_saved_at),'1970-01-01 00:00:00')>=COALESCE(%2\$s.bookmark_saved_at,'1970-01-01 00:00:00'),VALUES(%1\$s),%2\$s.%1\$s)",
                        $column,
                        $table
                    );
                    break;
                case 'newer':
                default:
                    $parts[] = sprintf('%1$s=VALUES(%1$s)', $column);
                    break;
            }
        }

        return implode(',', $parts);
    }
}

if (!function_exists('hw_reader_store_column_floor')) {
    /**
     * The "absent" value to substitute for NULL in a GREATEST() comparison,
     * typed to match the column so MySQL does not fall back to string ordering.
     *
     * @return string SQL literal.
     */
    function hw_reader_store_column_floor($table, $column) {
        global $wpdb;

        static $types = [];
        if (!isset($types[$table])) {
            $types[$table] = [];
            foreach ((array) $wpdb->get_results($wpdb->prepare('SHOW COLUMNS FROM %i', $table), ARRAY_A) as $row) {
                $types[$table][(string) $row['Field']] = strtolower((string) $row['Type']);
            }
        }

        $type = $types[$table][$column] ?? '';
        if (strpos($type, 'date') !== false || strpos($type, 'time') !== false) {
            return "'1970-01-01 00:00:00'";
        }

        return '0';
    }
}

if (!function_exists('hw_reader_store_user_id')) {
    /**
     * Account id behind a reader key, or 0 for a guest.
     *
     * @param string $reader_key
     * @return int
     */
    function hw_reader_store_user_id($reader_key) {
        return preg_match('/^user_(\d+)$/', (string) $reader_key, $m) ? (int) $m[1] : 0;
    }
}

if (!function_exists('hw_reader_store_merge_reviews')) {
    /**
     * Fold guest reviews into the account without colliding on uniq_review_id.
     *
     * @return int Reviews moved or folded.
     */
    function hw_reader_store_merge_reviews($table, $from_key, $to_key) {
        global $wpdb;

        $from_key = sanitize_text_field((string) $from_key);
        $to_key = sanitize_text_field((string) $to_key);
        $user_id = hw_reader_store_user_id($to_key);
        $stores = function_exists('hw_reader_keyed_stores') ? hw_reader_keyed_stores() : [];
        $merge = (array) ($stores['hw_story_reviews']['merge'] ?? []);

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $guest_rows = (array) $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM %i WHERE reader_key=%s", $table, $from_key),
            ARRAY_A
        );
        if (!$guest_rows) {
            return 0;
        }

        $moved = 0;
        foreach ($guest_rows as $guest) {
            $story_id = (int) ($guest['story_id'] ?? 0);
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM %i WHERE story_id=%d AND reader_key=%s LIMIT 1",
                    $table,
                    $story_id,
                    $to_key
                ),
                ARRAY_A
            );

            if ($existing) {
                $update = [];
                foreach ($merge as $column => $op) {
                    if (!array_key_exists($column, $guest) || !array_key_exists($column, $existing)) {
                        continue;
                    }
                    $g = $guest[$column];
                    $u = $existing[$column];
                    switch ($op) {
                        case 'greatest':
                            $update[$column] = max((int) $u, (int) $g);
                            break;
                        case 'positive':
                            $update[$column] = ((int) $g > 0) ? $g : $u;
                            break;
                        case 'newer':
                        default:
                            $update[$column] = $g;
                            break;
                    }
                }
                if ($user_id > 0 && array_key_exists('user_id', $existing)) {
                    $update['user_id'] = $user_id;
                }
                if ($update) {
                    $wpdb->update($table, $update, ['id' => (int) $existing['id']]);
                }
                $wpdb->delete($table, ['id' => (int) $guest['id']], ['%d']);
            } else {
                $update = ['reader_key' => $to_key];
                if ($user_id > 0) {
                    $update['user_id'] = $user_id;
                }
                $wpdb->update($table, $update, ['id' => (int) $guest['id']]);
            }
            $moved++;
        }

        return $moved;
    }
}

if (!function_exists('hw_reader_store_merge_lists')) {
    /**
     * Fold guest reading lists into the user's, matching on label.
     *
     * Reassigning reader_key would be one statement, but a guest who made
     * "Favorites" before signing up would end up with two shelves of that name
     * and no way to tell them apart. Same-labelled lists merge their items;
     * everything else moves across untouched.
     *
     * @return int Lists moved or folded.
     */
    function hw_reader_store_merge_lists($table, $from_key, $to_key) {
        global $wpdb;

        $items = function_exists('hw_table_name') ? (string) hw_table_name('hw_reader_list_items') : '';
        $has_items = $items !== ''
            && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $items)) === $items;

        $list_cols = hw_reader_store_columns($table);
        $has_desc = in_array('description', $list_cols, true);
        $select_list_cols = $has_desc ? 'id,label,description' : 'id,label';
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Static allowlisted column list.
        $guest_lists = (array) $wpdb->get_results(
            $wpdb->prepare("SELECT {$select_list_cols} FROM %i WHERE reader_key=%s", $table, $from_key),
            ARRAY_A
        );
        // phpcs:enable
        if (!$guest_lists) {
            return 0;
        }

        $item_cols = $has_items ? hw_reader_store_columns($items) : [];
        $has_note = in_array('note', $item_cols, true);
        $has_pos = in_array('position', $item_cols, true);

        $moved = 0;
        foreach ($guest_lists as $list) {
            $guest_id = (int) $list['id'];
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Static allowlisted column list.
            $target_row = $wpdb->get_row($wpdb->prepare(
                "SELECT {$select_list_cols} FROM %i WHERE reader_key=%s AND label=%s LIMIT 1",
                $table,
                $to_key,
                (string) $list['label']
            ), ARRAY_A);
            // phpcs:enable
            $target_id = (int) ($target_row['id'] ?? 0);

            if ($target_id <= 0) {
                $wpdb->update($table, ['reader_key' => $to_key], ['id' => $guest_id], ['%s'], ['%d']);
                $moved++;
                continue;
            }

            if ($has_desc && trim((string) ($target_row['description'] ?? '')) === '' && trim((string) ($list['description'] ?? '')) !== '') {
                $wpdb->update(
                    $table,
                    ['description' => (string) $list['description']],
                    ['id' => $target_id],
                    ['%s'],
                    ['%d']
                );
            }

            if ($has_items) {
                // Same derived-table rule as everywhere else: this reads and
                // writes hw_reader_list_items in one statement while preserving
                // per-story rec notes and item ordering positions.
                $extra_cols = [];
                if ($has_note) {
                    $extra_cols[] = 'note';
                }
                if ($has_pos) {
                    $extra_cols[] = 'position';
                }
                $col_suffix = $extra_cols !== [] ? (',' . implode(',', $extra_cols)) : '';
                if ($has_note) {
                    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Static allowlisted column suffix.
                    $wpdb->query($wpdb->prepare(
                        "INSERT INTO %i (list_id,story_id,created_at{$col_suffix})
                         SELECT %d,story_id,created_at{$col_suffix} FROM (
                           SELECT story_id,created_at{$col_suffix} FROM %i WHERE list_id=%d
                         ) AS _hw_merge_src
                         ON DUPLICATE KEY UPDATE note=IF(COALESCE(note,'')='', VALUES(note), note)",
                        $items,
                        $target_id,
                        $items,
                        $guest_id
                    ));
                    // phpcs:enable
                } else {
                    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Static allowlisted column suffix.
                    $wpdb->query($wpdb->prepare(
                        "INSERT IGNORE INTO %i (list_id,story_id,created_at{$col_suffix})
                         SELECT %d,story_id,created_at{$col_suffix} FROM (
                           SELECT story_id,created_at{$col_suffix} FROM %i WHERE list_id=%d
                         ) AS _hw_merge_src",
                        $items,
                        $target_id,
                        $items,
                        $guest_id
                    ));
                    // phpcs:enable
                }
                $wpdb->delete($items, ['list_id' => $guest_id], ['%d']);
            }

            $wpdb->delete($table, ['id' => $guest_id], ['%d']);
            $moved++;
        }

        return $moved;
    }
}
