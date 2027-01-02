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
    define('HW_REVIEW_STORE_VERSION', '1.2.0');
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
            author_reply_html TEXT NULL,
            author_reply_at DATETIME NULL,
            author_reply_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            upvote_count INT UNSIGNED NOT NULL DEFAULT 0,
            downvote_count INT UNSIGNED NOT NULL DEFAULT 0,
            net_score INT NOT NULL DEFAULT 0,
            discovery_quarantined TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_review_id (review_id),
            UNIQUE KEY uniq_story_reader (story_id, reader_key),
            KEY idx_post (interaction_post_id),
            KEY idx_reader_key (reader_key),
            KEY idx_story_updated (story_id, updated_at),
            KEY idx_story_score_updated (story_id, net_score, updated_at),
            KEY idx_user_updated (user_id, updated_at),
            KEY idx_story_rating (story_id, rating_overall),
            KEY idx_story_quarantined (story_id, discovery_quarantined)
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
            'hw_author_reply_html' => 'author_reply_html',
            'hw_author_reply_at' => 'author_reply_at',
            'hw_author_reply_by' => 'author_reply_by',
            'hw_review_upvote_count' => 'upvote_count',
            'hw_review_downvote_count' => 'downvote_count',
            'hw_review_net_score' => 'net_score',
            'hw_calling_score_quarantined' => 'discovery_quarantined',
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
            'author_reply_html' => (string) get_post_meta($post_id, 'hw_author_reply_html', true),
            'author_reply_at' => (string) get_post_meta($post_id, 'hw_author_reply_at', true),
            'author_reply_by' => (int) get_post_meta($post_id, 'hw_author_reply_by', true),
            'upvote_count' => (int) get_post_meta($post_id, 'hw_review_upvote_count', true),
            'downvote_count' => (int) get_post_meta($post_id, 'hw_review_downvote_count', true),
            'net_score' => (int) get_post_meta($post_id, 'hw_review_net_score', true),
            'discovery_quarantined' => in_array(get_post_meta($post_id, 'hw_calling_score_quarantined', true), ['1', 1, true, 'true'], true) ? 1 : 0,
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

        $resolved_user_id = 0;
        if (!empty($data['user_id'])) {
            $resolved_user_id = (int) $data['user_id'];
        } elseif (!empty($existing['user_id'])) {
            $resolved_user_id = (int) $existing['user_id'];
        } elseif (function_exists('is_user_logged_in') && is_user_logged_in()) {
            $resolved_user_id = (int) get_current_user_id();
        } elseif (strpos($reader_key, 'user_') === 0) {
            $resolved_user_id = absint(substr($reader_key, 5));
        }

        $has_explicit_quarantine = array_key_exists('discovery_quarantined', $data);
        $explicit_quarantine_val = $has_explicit_quarantine
            ? (in_array($data['discovery_quarantined'], [1, '1', true, 'true'], true) ? 1 : 0)
            : null;
        $is_admin = function_exists('current_user_can') && current_user_can('manage_options');
        $auto_quarantined = (
            function_exists('hw_discovery_ingest_allowed')
            && $resolved_user_id > 0
            && $story_id > 0
            && !hw_discovery_ingest_allowed($resolved_user_id, $story_id, 'review_submit')
        ) ? 1 : 0;

        if (!empty($existing)) {
            $was_quarantined = (int) ($existing['discovery_quarantined'] ?? 0) === 1;
            if ($has_explicit_quarantine) {
                if ($explicit_quarantine_val === 1) {
                    $data['discovery_quarantined'] = 1;
                } else {
                    // Sticky quarantine: keep 1 unless explicitly cleared by an administrator.
                    $data['discovery_quarantined'] = ($was_quarantined && !$is_admin) ? 1 : 0;
                }
            } else {
                $data['discovery_quarantined'] = ($was_quarantined || $auto_quarantined === 1) ? 1 : 0;
            }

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

        $data['discovery_quarantined'] = $has_explicit_quarantine
            ? (int) $explicit_quarantine_val
            : $auto_quarantined;

        $insert = array_merge([
            'review_id' => 0,
            'story_id' => $story_id,
            'reader_key' => $reader_key,
            'user_id' => is_user_logged_in() ? (int) get_current_user_id() : 0,
            'interaction_post_id' => (int) $legacy_post_id,
            'recommend' => -1,
            'discovery_quarantined' => 0,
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

if (!function_exists('hw_review_store_set_quarantined')) {
    /**
     * Persist discovery_quarantined on hw_story_reviews for a review handle
     * and clear the request-scoped hw_review_get() cache.
     *
     * @param int  $review_id
     * @param bool $quarantined
     * @return bool
     */
    function hw_review_store_set_quarantined(int $review_id, bool $quarantined): bool {
        global $wpdb;

        $review_id = absint($review_id);
        if ($review_id <= 0) {
            return false;
        }

        $updated = $wpdb->update(
            hw_review_store_table(),
            ['discovery_quarantined' => $quarantined ? 1 : 0],
            ['review_id' => $review_id],
            ['%d'],
            ['%d']
        );

        hw_review_get($review_id, true);
        return $updated !== false;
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
                'author_reply_html' => (string) ($row['author_reply_html'] ?? ''),
                'author_reply_at' => (string) ($row['author_reply_at'] ?? ''),
                'author_reply_by' => (int) ($row['author_reply_by'] ?? 0),
                'author_reply_date_label' => hw_review_date_label((string) ($row['author_reply_at'] ?? '')),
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
                 WHERE story_id = %d AND rating_overall > 0 AND discovery_quarantined = 0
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

if (!function_exists('hw_review_user_can_manage_story_reviews')) {
    /**
     * Story owner (post_author === user_id) or editors/admins (edit_others_posts).
     *
     * @param int $story_id
     * @param int $user_id
     * @return bool
     */
    function hw_review_user_can_manage_story_reviews(int $story_id, int $user_id): bool {
        $story_id = absint($story_id);
        $user_id = absint($user_id);
        if ($story_id <= 0 || $user_id <= 0) {
            return false;
        }
        if (function_exists('user_can') && user_can($user_id, 'edit_others_posts')) {
            return true;
        }
        $post = get_post($story_id);
        if (!$post || !isset($post->post_type) || (string) $post->post_type !== 'story') {
            return false;
        }
        return (int) ($post->post_author ?? 0) === $user_id;
    }
}

if (!function_exists('hw_review_save_author_reply')) {
    /**
     * Save, edit, or delete the story author's single reply on a review.
     *
     * @param int    $review_id
     * @param int    $actor_id
     * @param string $reply_raw
     * @param bool   $delete
     * @return array<string,mixed>
     */
    function hw_review_save_author_reply(int $review_id, int $actor_id, string $reply_raw = '', bool $delete = false): array {
        $review_id = absint($review_id);
        $actor_id = absint($actor_id);
        if ($review_id <= 0 || $actor_id <= 0) {
            return ['ok' => false, 'status' => 400, 'code' => 'invalid_review', 'message' => 'Invalid review.'];
        }

        $row = hw_review_get($review_id, true);
        if (empty($row)) {
            return ['ok' => false, 'status' => 404, 'code' => 'not_found', 'message' => 'Review not found.'];
        }
        $story_id = (int) ($row['story_id'] ?? 0);
        if (!hw_review_user_can_manage_story_reviews($story_id, $actor_id)) {
            return ['ok' => false, 'status' => 403, 'code' => 'forbidden', 'message' => 'Only the story author can reply to reviews.'];
        }
        if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($actor_id)) {
            return ['ok' => false, 'status' => 403, 'code' => 'ugc_banned', 'message' => 'Your account is restricted from posting responses.'];
        }

        global $wpdb;
        $table = hw_review_store_table();

        if ($delete) {
            $updated = $wpdb->update(
                $table,
                [
                    'author_reply_html' => null,
                    'author_reply_at' => null,
                    'author_reply_by' => 0,
                ],
                ['review_id' => $review_id]
            );
            if ($updated === false) {
                return ['ok' => false, 'status' => 500, 'code' => 'db_error', 'message' => 'Could not delete response.'];
            }
            if (!hw_review_is_store_handle($review_id) && get_post_type($review_id) === 'story_interaction') {
                delete_post_meta($review_id, 'hw_author_reply_html');
                delete_post_meta($review_id, 'hw_author_reply_at');
                delete_post_meta($review_id, 'hw_author_reply_by');
            }
            hw_review_get($review_id, true);
            return [
                'ok' => true,
                'review_id' => $review_id,
                'story_id' => $story_id,
                'deleted' => true,
                'author_reply_html' => '',
                'author_reply_at' => '',
                'author_reply_by' => 0,
                'date_label' => '',
            ];
        }

        $clean = trim(wp_kses_post($reply_raw));
        $plain = trim(wp_strip_all_tags($clean));
        if ($plain === '') {
            return ['ok' => false, 'status' => 400, 'code' => 'empty_reply', 'message' => 'Response cannot be empty.'];
        }
        if (mb_strlen($plain) > 1500) {
            return ['ok' => false, 'status' => 400, 'code' => 'reply_too_long', 'message' => 'Response must be 1,500 characters or fewer.'];
        }

        $had_reply = trim((string) ($row['author_reply_html'] ?? '')) !== '';
        $now = function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql');

        $updated = $wpdb->update(
            $table,
            [
                'author_reply_html' => $clean,
                'author_reply_at' => $now,
                'author_reply_by' => $actor_id,
            ],
            ['review_id' => $review_id],
            ['%s', '%s', '%d'],
            ['%d']
        );
        if ($updated === false) {
            return ['ok' => false, 'status' => 500, 'code' => 'db_error', 'message' => 'Could not save response.'];
        }
        if (!hw_review_is_store_handle($review_id) && get_post_type($review_id) === 'story_interaction') {
            update_post_meta($review_id, 'hw_author_reply_html', $clean);
            update_post_meta($review_id, 'hw_author_reply_at', $now);
            update_post_meta($review_id, 'hw_author_reply_by', $actor_id);
        }
        hw_review_get($review_id, true);

        $reviewer_uid = (int) ($row['user_id'] ?? 0);
        if (
            !$had_reply
            && $reviewer_uid > 0
            && $reviewer_uid !== $actor_id
            && function_exists('hw_notifications_insert')
        ) {
            hw_notifications_insert(
                'user_' . $reviewer_uid,
                'review_author_reply',
                $story_id,
                0,
                [
                    'review_id' => $review_id,
                    'author_id' => $actor_id,
                    'author_name' => (string) get_the_author_meta('display_name', $actor_id),
                    'story_title' => (string) get_the_title($story_id),
                    'excerpt' => wp_html_excerpt($plain, 120, '…'),
                ]
            );
        }

        return [
            'ok' => true,
            'review_id' => $review_id,
            'story_id' => $story_id,
            'deleted' => false,
            'author_reply_html' => $clean,
            'author_reply_at' => $now,
            'author_reply_by' => $actor_id,
            'date_label' => hw_review_date_label($now),
        ];
    }
}

if (!function_exists('hw_review_dispute_bomb')) {
    /**
     * Enqueue a review_bomb_dispute item into hw_moderation_queue with automatic diagnostic meta_json.
     *
     * @param int    $review_id
     * @param int    $actor_id
     * @param string $reason
     * @return array<string,mixed>
     */
    function hw_review_dispute_bomb(int $review_id, int $actor_id, string $reason = ''): array {
        $review_id = absint($review_id);
        $actor_id = absint($actor_id);
        if ($review_id <= 0 || $actor_id <= 0) {
            return ['ok' => false, 'status' => 400, 'code' => 'invalid_review', 'message' => 'Invalid review.'];
        }

        $row = hw_review_get($review_id, true);
        if (empty($row)) {
            return ['ok' => false, 'status' => 404, 'code' => 'not_found', 'message' => 'Review not found.'];
        }
        $story_id = (int) ($row['story_id'] ?? 0);
        if (!hw_review_user_can_manage_story_reviews($story_id, $actor_id)) {
            return ['ok' => false, 'status' => 403, 'code' => 'forbidden', 'message' => 'Only the story author can dispute reviews.'];
        }
        if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($actor_id)) {
            return ['ok' => false, 'status' => 403, 'code' => 'ugc_banned', 'message' => 'Your account is restricted from submitting disputes.'];
        }
        if (!function_exists('hw_moderation_enqueue')) {
            return ['ok' => false, 'status' => 503, 'code' => 'moderation_unavailable', 'message' => 'Moderation queue is unavailable.'];
        }

        $reviewer_uid = (int) ($row['user_id'] ?? 0);
        $reader_key = (string) ($row['reader_key'] ?? '');
        $progress_ratio = function_exists('hw_get_user_story_progress_ratio')
            ? round((float) hw_get_user_story_progress_ratio($reviewer_uid, $story_id, $reader_key), 4)
            : 0.0;
        $trust_score = function_exists('hw_get_reviewer_trust_score')
            ? round((float) hw_get_reviewer_trust_score($reviewer_uid), 4)
            : 1.0;

        $account_age_days = null;
        if ($reviewer_uid > 0 && function_exists('get_userdata')) {
            $user = get_userdata($reviewer_uid);
            if ($user && !empty($user->user_registered)) {
                $reg_ts = strtotime((string) $user->user_registered);
                if ($reg_ts !== false) {
                    $account_age_days = (int) max(0, floor((time() - $reg_ts) / DAY_IN_SECONDS));
                }
            }
        }

        $content_ref = 'review:' . $review_id;
        global $wpdb;
        if (function_exists('hw_moderation_table')) {
            $queue_t = hw_moderation_table('hw_moderation_queue');
            $existing = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM %i WHERE status = 'open' AND source = %s AND content_ref = %s LIMIT 1",
                $queue_t,
                'review_bomb_dispute',
                $content_ref
            ));
            if ($existing > 0) {
                return [
                    'ok' => true,
                    'queue_id' => $existing,
                    'already_open' => true,
                    'review_id' => $review_id,
                ];
            }
        }

        $meta = [
            'story_id' => $story_id,
            'review_id' => $review_id,
            'rating_overall' => (float) ($row['rating_overall'] ?? 0),
            'progress_ratio' => $progress_ratio,
            'reviewer_trust_score' => $trust_score,
            'account_age_days' => $account_age_days,
        ];

        $clean_reason = mb_substr(trim(sanitize_text_field($reason)), 0, 191);
        if ($clean_reason === '') {
            $clean_reason = 'Suspected review bombing';
        }

        $queue_id = (int) hw_moderation_enqueue([
            'source' => 'review_bomb_dispute',
            'content_type' => 'story_review',
            'content_ref' => $content_ref,
            'subject_user_id' => $reviewer_uid,
            'reporter_user_id' => $actor_id,
            'weight' => ($progress_ratio <= 0.05 || $trust_score < 0.85) ? 3 : 2,
            'reason' => $clean_reason,
            'preview' => [
                'story_id' => $story_id,
                'story_title' => (string) get_the_title($story_id),
                'rating_overall' => (float) ($row['rating_overall'] ?? 0),
                'excerpt' => wp_html_excerpt(wp_strip_all_tags((string) ($row['review_html'] ?? '')), 180, '…'),
            ],
            'meta' => $meta,
        ]);

        if ($queue_id <= 0) {
            return ['ok' => false, 'status' => 500, 'code' => 'enqueue_failed', 'message' => 'Could not submit dispute.'];
        }

        return [
            'ok' => true,
            'queue_id' => $queue_id,
            'already_open' => false,
            'review_id' => $review_id,
            'meta' => $meta,
        ];
    }
}

function hw_ajax_author_reply_review() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('author_reply_review', 15, 60);
    }
    $review_id = isset($_POST['review_id']) ? absint($_POST['review_id']) : 0;
    $delete = isset($_POST['delete']) && sanitize_text_field((string) wp_unslash($_POST['delete'])) === '1';
    $reply_raw = isset($_POST['reply'])
        ? wp_kses_post(wp_unslash((string) $_POST['reply']))
        : (isset($_POST['reply_html']) ? wp_kses_post(wp_unslash((string) $_POST['reply_html'])) : '');

    $res = hw_review_save_author_reply($review_id, (int) get_current_user_id(), $reply_raw, $delete);
    if (empty($res['ok'])) {
        wp_send_json_error(
            ['message' => (string) ($res['message'] ?? 'Could not save response.'), 'code' => (string) ($res['code'] ?? 'error')],
            (int) ($res['status'] ?? 400)
        );
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_author_reply_review', 'hw_ajax_author_reply_review');

function hw_ajax_author_dispute_review() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('author_dispute_review', 10, 300);
    }
    $review_id = isset($_POST['review_id']) ? absint($_POST['review_id']) : 0;
    $reason = isset($_POST['reason']) ? sanitize_text_field((string) wp_unslash($_POST['reason'])) : '';

    $res = hw_review_dispute_bomb($review_id, (int) get_current_user_id(), $reason);
    if (empty($res['ok'])) {
        wp_send_json_error(
            ['message' => (string) ($res['message'] ?? 'Could not submit dispute.'), 'code' => (string) ($res['code'] ?? 'error')],
            (int) ($res['status'] ?? 400)
        );
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_author_dispute_review', 'hw_ajax_author_dispute_review');
