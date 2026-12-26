<?php
/**
 * Table-backed store for review documents.
 *
 * This is the table home reviews never had. Follows, favorites, shelf status,
 * views and lists were migrated to hw_reader_interactions long ago; reviews were
 * not, because a review is a document — six ratings, a recommend flag, HTML body
 * and denormalised vote tallies — and hw_reader_interactions has one
 * interaction_value column. So reviews stayed on the story_interaction CPT as
 * post meta, and that single hold-out is what kept the whole dual model alive.
 *
 * ## The review handle
 *
 * A review's public identifier is `review_id`. It appears in
 * hw_review_votes.review_id, in the `review_id` POST parameter of
 * hw_vote_review, and in data attributes in rendered markup. It used to be a
 * story_interaction post ID.
 *
 * Rather than renumber it — which would have meant a destructive migration of
 * hw_review_votes and a client contract change — `review_id` is a column here,
 * distinct from the surrogate `id`:
 *
 *   - Backfilled reviews keep their original CPT post ID as `review_id`.
 *   - New reviews get `HW_REVIEW_ID_BASE + id`, a range post IDs cannot reach.
 *
 * Handles are therefore stable and globally unique across both eras, existing
 * votes keep resolving, and hw_review_field() can serve a handle from either
 * storage. That last property is what makes the read-only hold in Phase 2.2
 * possible: reads move to the store first, writes stop later, and legacy CPT
 * reviews stay readable throughout.
 *
 * @see docs/interaction-system.md
 * @see infra/bin/hw-interactions-backfill.php
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_REVIEW_STORE_VERSION')) {
    /**
     * Bump to re-run dbDelta. Phase 3 replaces this with versioned migrations.
     */
    define('HW_REVIEW_STORE_VERSION', '1.0.0');
}

if (!defined('HW_REVIEW_ID_BASE')) {
    /**
     * Floor for store-issued review handles. Above any plausible post ID, so a
     * handle identifies its own storage without a lookup.
     */
    define('HW_REVIEW_ID_BASE', 1000000000);
}

if (!function_exists('hw_review_store_table')) {
    function hw_review_store_table() {
        return hw_table_name('hw_story_reviews');
    }
}

if (!function_exists('hw_review_store_install')) {
    function hw_review_store_install() {
        global $wpdb;

        if (get_option('hw_review_store_version') === HW_REVIEW_STORE_VERSION) {
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = hw_review_store_table();
        $charset = $wpdb->get_charset_collate();

        // recommend is -1 for "not answered" so an unanswered review is not
        // counted as a no. The CPT stored '' for the same state.
        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            review_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            story_id BIGINT UNSIGNED NOT NULL,
            reader_key VARCHAR(191) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            interaction_post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            rating_overall DECIMAL(3,1) NOT NULL DEFAULT 0.0,
            rating_story DECIMAL(3,1) NOT NULL DEFAULT 0.0,
            rating_characters DECIMAL(3,1) NOT NULL DEFAULT 0.0,
            rating_worldbuilding DECIMAL(3,1) NOT NULL DEFAULT 0.0,
            rating_writing DECIMAL(3,1) NOT NULL DEFAULT 0.0,
            rating_pacing DECIMAL(3,1) NOT NULL DEFAULT 0.0,
            recommend TINYINT NOT NULL DEFAULT -1,
            review_html LONGTEXT NULL,
            upvote_count INT UNSIGNED NOT NULL DEFAULT 0,
            downvote_count INT UNSIGNED NOT NULL DEFAULT 0,
            net_score INT NOT NULL DEFAULT 0,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_review_id (review_id),
            UNIQUE KEY uniq_story_reader (story_id, reader_key),
            KEY idx_story (story_id),
            KEY idx_user (user_id),
            KEY idx_post (interaction_post_id),
            KEY idx_story_score (story_id, net_score),
            KEY idx_reader_key (reader_key),
            KEY idx_story_updated (story_id, updated_at),
            KEY idx_story_score_updated (story_id, net_score, updated_at),
            KEY idx_user_updated (user_id, updated_at),
            KEY idx_story_rating (story_id, rating_overall)
        ) {$charset}");

        update_option('hw_review_store_version', HW_REVIEW_STORE_VERSION, false);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_review_store_columns')) {
    /**
     * Legacy CPT meta key => store column.
     *
     * The map is the compatibility layer. Read sites keep naming the meta keys
     * they always named, and hw_review_field() resolves them against whichever
     * backend holds the review.
     *
     * @return array<string,string>
     */
    function hw_review_store_columns() {
        return [
            'interaction_rating_overall' => 'rating_overall',
            'interaction_rating_story' => 'rating_story',
            'interaction_rating_characters' => 'rating_characters',
            'interaction_rating_worldbuilding' => 'rating_worldbuilding',
            'interaction_rating_writing' => 'rating_writing',
            'interaction_rating_pacing' => 'rating_pacing',
            'interaction_recommend' => 'recommend',
            'interaction_review' => 'review_html',
            'hw_review_upvote_count' => 'upvote_count',
            'hw_review_downvote_count' => 'downvote_count',
            'hw_review_net_score' => 'net_score',
            'hw_user_id' => 'user_id',
            'hw_reader_key' => 'reader_key',
            'interaction_story' => 'story_id',
        ];
    }
}

if (!function_exists('hw_review_is_store_handle')) {
    /**
     * @param int $review_id
     * @return bool True when the handle was issued by this store.
     */
    function hw_review_is_store_handle($review_id) {
        return (int) $review_id >= HW_REVIEW_ID_BASE;
    }
}

if (!function_exists('hw_review_get')) {
    /**
     * Resolve a review handle to its row, from either backend.
     *
     * @param int  $review_id
     * @param bool $flush Skip the request-scoped cache.
     * @return array<string,mixed>|null
     */
    function hw_review_get($review_id, $flush = false) {
        global $wpdb;

        $review_id = (int) $review_id;
        if ($review_id <= 0) {
            return null;
        }

        static $cache = [];
        if (!$flush && array_key_exists($review_id, $cache)) {
            return $cache[$review_id];
        }

        $table = hw_review_store_table();
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM %i WHERE review_id = %d LIMIT 1", $table, $review_id),
            ARRAY_A
        );

        if (empty($row) && !hw_review_is_store_handle($review_id)) {
            $row = hw_review_row_from_cpt($review_id);
        }

        $cache[$review_id] = $row ?: null;
        return $cache[$review_id];
    }
}

if (!function_exists('hw_review_row_from_cpt')) {
    /**
     * Read a legacy CPT review into store shape.
     *
     * Kept for the read-only hold: reviews written before the backfill, or by a
     * release still writing the CPT, must stay readable.
     *
     * @param int $post_id
     * @return array<string,mixed>|null
     */
    function hw_review_row_from_cpt($post_id) {
        $post_id = (int) $post_id;
        if ($post_id <= 0 || get_post_type($post_id) !== 'story_interaction') {
            return null;
        }
        // 'rating' is the type the oldest reviews were written under, before
        // the rename. Same meta, same meaning — see hw_interaction_type_homes().
        if (!in_array((string) get_post_meta($post_id, 'interaction_type', true), ['review', 'rating'], true)) {
            return null;
        }

        $recommend = get_post_meta($post_id, 'interaction_recommend', true);
        $post = get_post($post_id);

        return [
            'id' => 0,
            'review_id' => $post_id,
            'story_id' => (int) get_post_meta($post_id, 'interaction_story', true),
            'reader_key' => (string) get_post_meta($post_id, 'hw_reader_key', true),
            'user_id' => (int) get_post_meta($post_id, 'hw_user_id', true),
            'interaction_post_id' => $post_id,
            'rating_overall' => (float) get_post_meta($post_id, 'interaction_rating_overall', true),
            'rating_story' => (float) get_post_meta($post_id, 'interaction_rating_story', true),
            'rating_characters' => (float) get_post_meta($post_id, 'interaction_rating_characters', true),
            'rating_worldbuilding' => (float) get_post_meta($post_id, 'interaction_rating_worldbuilding', true),
            'rating_writing' => (float) get_post_meta($post_id, 'interaction_rating_writing', true),
            'rating_pacing' => (float) get_post_meta($post_id, 'interaction_rating_pacing', true),
            'recommend' => hw_review_normalize_recommend($recommend),
            'review_html' => (string) get_post_meta($post_id, 'interaction_review', true),
            'upvote_count' => (int) get_post_meta($post_id, 'hw_review_upvote_count', true),
            'downvote_count' => (int) get_post_meta($post_id, 'hw_review_downvote_count', true),
            'net_score' => (int) get_post_meta($post_id, 'hw_review_net_score', true),
            'created_at' => $post ? (string) $post->post_date : '',
            'updated_at' => $post ? (string) $post->post_modified : '',
        ];
    }
}

if (!function_exists('hw_review_normalize_recommend')) {
    /**
     * @param mixed $raw
     * @return int 1 yes, 0 no, -1 not answered.
     */
    function hw_review_normalize_recommend($raw) {
        if ($raw === '' || $raw === null) {
            return -1;
        }
        if ($raw === '1' || $raw === 1 || $raw === true || $raw === 'yes') {
            return 1;
        }
        if ((int) $raw === -1) {
            return -1;
        }
        return 0;
    }
}

if (!function_exists('hw_review_field')) {
    /**
     * Read one field of a review by its legacy meta key name.
     *
     * Drop-in for `get_post_meta($review_id, $key, true)` on review posts, and
     * the reason the migration did not have to rewrite every read site's shape.
     * Returns values in the legacy representation, including `''` for an
     * unanswered recommend, so callers comparing against `''` still work.
     *
     * @param int    $review_id
     * @param string $meta_key
     * @return mixed
     */
    function hw_review_field($review_id, $meta_key) {
        $row = hw_review_get($review_id);
        if (empty($row)) {
            return '';
        }

        // Synthesized, not stored: the store holds nothing but reviews, so the
        // column would be constant. A call site that guards on the type — and
        // several do, since the CPT mixed all types in one post type — must not
        // see '' and conclude a store review is not a review.
        if ($meta_key === 'interaction_type') {
            return 'review';
        }

        $columns = hw_review_store_columns();
        if (!isset($columns[$meta_key])) {
            // Not a review field. Legacy handles can still answer from meta.
            return hw_review_is_store_handle($review_id)
                ? ''
                : get_post_meta((int) $review_id, $meta_key, true);
        }

        $value = $row[$columns[$meta_key]] ?? '';

        if ($meta_key === 'interaction_recommend') {
            $recommend = (int) $value;
            return $recommend < 0 ? '' : (string) $recommend;
        }

        return $value;
    }
}

if (!function_exists('hw_review_find')) {
    /**
     * @param int    $story_id
     * @param string $reader_key
     * @return array<string,mixed>|null
     */
    function hw_review_find($story_id, $reader_key) {
        global $wpdb;

        $story_id = (int) $story_id;
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($story_id <= 0 || $reader_key === '') {
            return null;
        }

        $table = hw_review_store_table();
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE story_id = %d AND reader_key = %s LIMIT 1",
                $table,
                $story_id,
                $reader_key
            ),
            ARRAY_A
        );

        return $row ?: null;
    }
}

if (!function_exists('hw_review_upsert')) {
    /**
     * Create or update a reader's review of a story.
     *
     * Only the fields present in $fields are written, because the submit
     * handler accepts partial updates: a reader can change one rating without
     * resubmitting the body.
     *
     * @param int                  $story_id
     * @param string               $reader_key
     * @param array<string,mixed>  $fields  Keyed by legacy meta key or column.
     * @param int                  $legacy_post_id Existing CPT post to link.
     * @return int The review handle, or 0 on failure.
     */
    function hw_review_upsert($story_id, $reader_key, array $fields, $legacy_post_id = 0) {
        global $wpdb;

        $story_id = (int) $story_id;
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($story_id <= 0 || $reader_key === '') {
            return 0;
        }

        $table = hw_review_store_table();
        $columns = hw_review_store_columns();
        $now = hw_now_mysql();

        $data = [];
        foreach ($fields as $key => $value) {
            $column = $columns[$key] ?? (in_array($key, $columns, true) ? $key : '');
            if ($column === '' || in_array($column, ['story_id', 'reader_key'], true)) {
                continue;
            }
            $data[$column] = $value;
        }

        if (isset($data['recommend'])) {
            $data['recommend'] = hw_review_normalize_recommend($data['recommend']);
        }
        if (isset($data['review_html'])) {
            $data['review_html'] = wp_kses_post((string) $data['review_html']);
        }
        foreach (['rating_overall', 'rating_story', 'rating_characters', 'rating_worldbuilding', 'rating_writing', 'rating_pacing'] as $rating) {
            if (isset($data[$rating])) {
                $data[$rating] = (float) $data[$rating];
            }
        }

        $existing = hw_review_find($story_id, $reader_key);

        if (!empty($existing)) {
            $data['updated_at'] = $now;
            if ($legacy_post_id > 0 && (int) ($existing['interaction_post_id'] ?? 0) === 0) {
                $data['interaction_post_id'] = (int) $legacy_post_id;
            }
            if (empty($data['user_id']) && is_user_logged_in()) {
                $data['user_id'] = (int) get_current_user_id();
            }
            $wpdb->update($table, $data, ['id' => (int) $existing['id']]);
            hw_review_get((int) $existing['review_id'], true);
            return (int) $existing['review_id'];
        }

        $insert = array_merge([
            'review_id' => 0,
            'story_id' => $story_id,
            'reader_key' => $reader_key,
            'user_id' => is_user_logged_in() ? (int) get_current_user_id() : 0,
            'interaction_post_id' => (int) $legacy_post_id,
            'recommend' => -1,
            'created_at' => $now,
            'updated_at' => $now,
        ], $data);

        if (!$wpdb->insert($table, $insert)) {
            return 0;
        }

        $id = (int) $wpdb->insert_id;

        // A backfilled review keeps the CPT post ID it was already known by, so
        // existing hw_review_votes rows and rendered markup keep resolving.
        $handle = $legacy_post_id > 0 ? (int) $legacy_post_id : HW_REVIEW_ID_BASE + $id;
        $wpdb->update($table, ['review_id' => $handle], ['id' => $id]);

        hw_review_get($handle, true);
        return $handle;
    }
}

if (!function_exists('hw_review_delete')) {
    /**
     * @param int $review_id
     * @return bool
     */
    function hw_review_delete($review_id) {
        global $wpdb;

        $review_id = (int) $review_id;
        if ($review_id <= 0) {
            return false;
        }

        $deleted = (int) $wpdb->delete(hw_review_store_table(), ['review_id' => $review_id], ['%d']);
        hw_review_get($review_id, true);
        return $deleted > 0;
    }
}

if (!function_exists('hw_review_store_story_ids')) {
    /**
     * Review handles for a story, from the store only.
     *
     * @param int $story_id
     * @return int[]
     */
    function hw_review_store_story_ids($story_id) {
        global $wpdb;

        $story_id = (int) $story_id;
        if ($story_id <= 0) {
            return [];
        }

        $table = hw_review_store_table();
        return array_map('intval', (array) $wpdb->get_col(
            $wpdb->prepare("SELECT review_id FROM %i WHERE story_id = %d", $table, $story_id)
        ));
    }
}

if (!function_exists('hw_review_store_rows_for_story')) {
    /**
     * @param int    $story_id
     * @param int    $limit
     * @param string $order 'recent' or 'score'
     * @return array<int,array<string,mixed>>
     */
    function hw_review_store_rows_for_story($story_id, $limit = 10, $order = 'recent') {
        global $wpdb;

        $story_id = (int) $story_id;
        $limit = max(1, (int) $limit);
        if ($story_id <= 0) {
            return [];
        }

        $table = hw_review_store_table();

        if ($order === 'score') {
            return (array) $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE story_id = %d ORDER BY net_score DESC, updated_at DESC LIMIT %d',
                    $table,
                    $story_id,
                    $limit
                ),
                ARRAY_A
            );
        }

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE story_id = %d ORDER BY updated_at DESC LIMIT %d',
                $table,
                $story_id,
                $limit
            ),
            ARRAY_A
        );
    }
}

if (!function_exists('hw_review_store_rows_for_user')) {
    /**
     * @param int $user_id
     * @param int $limit
     * @return array<int,array<string,mixed>>
     */
    function hw_review_store_rows_for_user($user_id, $limit = 200) {
        global $wpdb;

        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return [];
        }

        $table = hw_review_store_table();
        return (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE user_id = %d ORDER BY updated_at DESC LIMIT %d",
                $table,
                $user_id,
                max(1, (int) $limit)
            ),
            ARRAY_A
        );
    }
}

if (!function_exists('hw_review_store_set_vote_counts')) {
    /**
     * @param int $review_id
     * @param int $up
     * @param int $down
     * @return bool
     */
    function hw_review_store_set_vote_counts($review_id, $up, $down) {
        global $wpdb;

        $review_id = (int) $review_id;
        if ($review_id <= 0) {
            return false;
        }

        $up = max(0, (int) $up);
        $down = max(0, (int) $down);

        $updated = $wpdb->update(
            hw_review_store_table(),
            [
                'upvote_count' => $up,
                'downvote_count' => $down,
                'net_score' => $up - $down,
                'updated_at' => hw_now_mysql(),
            ],
            ['review_id' => $review_id]
        );

        hw_review_get($review_id, true);
        return $updated !== false && $updated > 0;
    }
}

if (!function_exists('hw_review_store_all_ids')) {
    /**
     * @return int[]
     */
    function hw_review_store_all_ids() {
        global $wpdb;

        $table = hw_review_store_table();
        return array_map('intval', (array) $wpdb->get_col($wpdb->prepare('SELECT review_id FROM %i', $table)));
    }
}

if (!function_exists('hw_review_set_vote_counts')) {
    /**
     * Persist recounted vote tallies to whichever backend holds the review.
     *
     * Legacy CPT reviews keep their meta updated so the read-only hold stays
     * consistent: a review that has not been backfilled still shows the right
     * score.
     *
     * @param int $review_id
     * @param int $up
     * @param int $down
     * @return bool
     */
    function hw_review_set_vote_counts($review_id, $up, $down) {
        $review_id = (int) $review_id;
        if ($review_id <= 0) {
            return false;
        }

        $up = max(0, (int) $up);
        $down = max(0, (int) $down);

        $stored = hw_review_store_set_vote_counts($review_id, $up, $down);

        if (!hw_review_is_store_handle($review_id) && get_post_type($review_id) === 'story_interaction') {
            update_post_meta($review_id, 'hw_review_upvote_count', $up);
            update_post_meta($review_id, 'hw_review_downvote_count', $down);
            update_post_meta($review_id, 'hw_review_net_score', $up - $down);
            hw_review_get($review_id, true);
            return true;
        }

        return $stored;
    }
}

if (!function_exists('hw_review_date_label')) {
    /**
     * @param string $mysql_date
     * @return string
     */
    function hw_review_date_label($mysql_date) {
        $mysql_date = trim((string) $mysql_date);
        if ($mysql_date === '' || $mysql_date === '0000-00-00 00:00:00') {
            return '';
        }
        $ts = strtotime($mysql_date);
        return $ts ? (string) date_i18n(get_option('date_format'), $ts) : '';
    }
}

if (!function_exists('hw_review_cards')) {
    /**
     * Reviews for a story, normalised for rendering.
     *
     * Replaces the WP_Query that the reviews tab, the featured carousel and the
     * studio reception panel each looped with `the_post()`. Reviews are rows
     * now, so there is no post to set up: callers iterate arrays and read the
     * author from the row rather than from the global post. Legacy CPT reviews
     * are folded in for the read-only hold.
     *
     * @param int    $story_id
     * @param int    $limit
     * @param string $order 'recent' or 'score'
     * @return array<int,array<string,mixed>>
     */
    function hw_review_cards($story_id, $limit = 10, $order = 'recent') {
        $story_id = (int) $story_id;
        $limit = max(1, (int) $limit);
        if ($story_id <= 0 || !function_exists('hw_review_all_handles')) {
            return [];
        }

        $cards = [];
        foreach (hw_review_all_handles($story_id) as $review_id) {
            $row = hw_review_get($review_id);
            if (empty($row)) {
                continue;
            }

            $overall = (float) ($row['rating_overall'] ?? 0);
            // A blank subrating falls back to the overall score, matching what
            // hw_hero_review_subrating() did on the meta-backed path.
            $sub = static function ($value) use ($overall) {
                return ((float) $value) > 0 ? (float) $value : $overall;
            };

            $cards[] = [
                'review_id' => (int) $review_id,
                'overall' => $overall,
                'story' => $sub($row['rating_story'] ?? 0),
                'characters' => $sub($row['rating_characters'] ?? 0),
                'worldbuilding' => $sub($row['rating_worldbuilding'] ?? 0),
                'writing' => $sub($row['rating_writing'] ?? 0),
                'pacing' => $sub($row['rating_pacing'] ?? 0),
                'text' => (string) ($row['review_html'] ?? ''),
                'net_score' => (int) ($row['net_score'] ?? 0),
                'user_id' => (int) ($row['user_id'] ?? 0),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
                'date_label' => hw_review_date_label((string) ($row['created_at'] ?? '')),
            ];
        }

        if ($order === 'score') {
            usort($cards, static function ($a, $b) {
                return [$b['net_score'], $b['updated_at']] <=> [$a['net_score'], $a['updated_at']];
            });
        } else {
            usort($cards, static function ($a, $b) {
                return strcmp((string) $b['updated_at'], (string) $a['updated_at']);
            });
        }

        return array_slice($cards, 0, $limit);
    }
}

if (!function_exists('hw_review_store_star_counts')) {
    /**
     * Per-star (5→1) counts from live review-store overall ratings.
     * Buckets ROUND(rating_overall); rows with overall ≤ 0 are skipped.
     *
     * @param int $story_id
     * @return array<int,int> Map 5..1 => count when any ratings exist; empty array otherwise.
     */
    function hw_review_store_star_counts($story_id) {
        global $wpdb;

        $story_id = (int) $story_id;
        if ($story_id <= 0 || !function_exists('hw_review_store_table')) {
            return [];
        }

        $table = hw_review_store_table();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT ROUND(rating_overall) AS stars, COUNT(*) AS c
                 FROM %i
                 WHERE story_id = %d AND rating_overall > 0
                 GROUP BY ROUND(rating_overall)',
                $table,
                $story_id
            ),
            ARRAY_A
        );

        $out = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $any = false;
        foreach ($rows ?: [] as $row) {
            $stars = (int) ($row['stars'] ?? 0);
            $count = (int) ($row['c'] ?? 0);
            if ($stars < 1 || $stars > 5 || $count <= 0) {
                continue;
            }
            $out[$stars] = $count;
            $any = true;
        }

        return $any ? $out : [];
    }
}

if (!function_exists('hw_review_store_count')) {
    /**
     * @param int $story_id 0 for sitewide.
     * @return int
     */
    function hw_review_store_count($story_id = 0) {
        global $wpdb;

        $table = hw_review_store_table();
        $story_id = (int) $story_id;

        if ($story_id > 0) {
            return (int) $wpdb->get_var(
                $wpdb->prepare("SELECT COUNT(*) FROM %i WHERE story_id = %d", $table, $story_id)
            );
        }

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table));
    }
}
