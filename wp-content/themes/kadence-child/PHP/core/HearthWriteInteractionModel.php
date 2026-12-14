<?php
/**
 * Storage policy for reader interactions, and the backend-agnostic removal path.
 *
 * ## The dual model
 *
 * An interaction has been written twice for years: once as a story_interaction
 * CPT post with meta, once as a row in hw_reader_interactions. The table is what
 * counts and dedupes; the CPT was the document, and the handle every caller
 * passed around.
 *
 * Most interaction types are not documents. A follow, a favorite, a view and a
 * list membership are existence facts — the table row says everything there is
 * to say. A shelf status carries one value, which the table already stores in
 * interaction_value. Those five stopped needing the CPT the day the table
 * landed; they kept writing it because nothing said to stop.
 *
 * Two types are genuinely documents:
 *
 *   - `review` — six ratings, a recommend flag, an HTML body, vote tallies.
 *     Now table-backed by hw_story_reviews. Retired from the CPT.
 *   - `chapter_progress` — last-read and last-completed chapter, time spent,
 *     session identifiers. Still CPT-only. hw_tracking_state is keyed per
 *     chapter, not per reader-story, so it is not a drop-in home; giving
 *     progress its own table is a separate migration.
 *
 * So `hw_interactions_cpt_types()` is the honest boundary rather than a single
 * global switch: the retirement is per type, and the one type that still needs
 * the CPT says so out loud instead of holding the whole model hostage.
 *
 * ## Rollout
 *
 * `hw_interactions_cpt_writes` is unset until
 * [`hw-interactions-backfill.php`](../../../../infra/bin/hw-interactions-backfill.php)
 * verifies row counts in both directions, at which point it writes '0'. Unset
 * means "keep writing", so an un-migrated install is never silently degraded.
 * Reads keep their CPT fallback for one release after the flip.
 *
 * @see docs/interaction-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_interactions_cpt_types')) {
    /**
     * Interaction types that still require a story_interaction post.
     *
     * @return string[]
     */
    function hw_interactions_cpt_types() {
        /**
         * @param string[] $types
         */
        return (array) apply_filters('hw_interactions_cpt_types', ['chapter_progress']);
    }
}

if (!function_exists('hw_interaction_type_homes')) {
    /**
     * Where each interaction type actually lives once the CPT is gone.
     *
     * Not every type lands in hw_reader_interactions, which is the trap the
     * first pass at the backfill fell into: it counted every retired type
     * against that one table and reported gaps for three types that were never
     * meant to be there. `chapter_like` is keyed on a chapter, and the review
     * votes are keyed on a review, so they have their own tables and carry no
     * story id at all.
     *
     * `rating` is a legacy alias for `review` — the oldest reviews were written
     * under that type, with the same sub-rating and body meta, before the type
     * was renamed. They are reviews and belong in the review store.
     *
     * `key` names the meta field the row is keyed on, so a verifier can tell a
     * row that is missing from an unattributable row that never had an owner.
     *
     * @return array<string,array{table:string,key:string,note?:string}>
     */
    function hw_interaction_type_homes() {
        $homes = [
            'follow' => ['table' => 'hw_reader_interactions', 'key' => 'interaction_story'],
            'favorite' => ['table' => 'hw_reader_interactions', 'key' => 'interaction_story'],
            'reader_status' => ['table' => 'hw_reader_interactions', 'key' => 'interaction_story'],
            'view' => ['table' => 'hw_reader_interactions', 'key' => 'interaction_story'],
            'list' => ['table' => 'hw_reader_interactions', 'key' => 'interaction_story'],
            'review' => ['table' => 'hw_story_reviews', 'key' => 'interaction_story'],
            'rating' => [
                'table' => 'hw_story_reviews',
                'key' => 'interaction_story',
                'note' => 'legacy alias for review',
            ],
            'chapter_like' => ['table' => 'hw_chapter_likes', 'key' => 'chapter_id'],
            'review_upvote' => [
                'table' => 'hw_review_votes',
                'key' => 'review_id',
                'note' => 'superseded by review_vote, which carries vote_value',
            ],
            'review_vote' => ['table' => 'hw_review_votes', 'key' => 'review_id'],
        ];

        foreach (hw_interactions_cpt_types() as $type) {
            $homes[$type] = ['table' => '', 'key' => 'interaction_story', 'note' => 'still CPT-only'];
        }

        /**
         * @param array<string,array{table:string,key:string,note?:string}> $homes
         */
        return (array) apply_filters('hw_interaction_type_homes', $homes);
    }
}

if (!function_exists('hw_interactions_cpt_writes_enabled')) {
    /**
     * @param string $type Interaction type. '' asks whether any type still writes.
     * @return bool
     */
    function hw_interactions_cpt_writes_enabled($type = '') {
        $option = get_option('hw_interactions_cpt_writes', '');
        // Unset means the backfill has not verified yet: keep both writes.
        $globally_on = $option === '' || $option === '1';

        $type = sanitize_text_field((string) $type);
        $enabled = $globally_on || ($type !== '' && in_array($type, hw_interactions_cpt_types(), true));

        /**
         * @param bool   $enabled
         * @param string $type
         */
        return (bool) apply_filters('hw_interactions_cpt_writes_enabled', $enabled, $type);
    }
}

if (!function_exists('hw_interaction_apply_removal_effects')) {
    /**
     * Side effects of an interaction going away, independent of storage.
     *
     * Extracted from hw_emit_interaction_removed_event() so the table-only
     * removal path produces identical behavior. If these ever diverge, an
     * unfollow stops decrementing a counter on one path only, and the bug is
     * invisible until someone audits the totals.
     *
     * @param int    $story_id
     * @param string $type
     * @param int    $handle   Review/interaction handle for downstream consumers.
     * @param string $status   Shelf status, for the reader_status decrement.
     */
    function hw_interaction_apply_removal_effects($story_id, $type, $handle = 0, $status = '') {
        $story_id = (int) $story_id;
        $type = sanitize_text_field((string) $type);
        if ($story_id <= 0 || $type === '') {
            return;
        }

        if ($type === 'reader_status') {
            $status = sanitize_text_field((string) $status);
            if ($status !== '') {
                hw_set_int_meta($story_id, $status . '_count', hw_get_int_meta($story_id, $status . '_count') - 1);
            }
        } elseif ($type === 'review') {
            if (function_exists('hw_ratings_after_review_changed')) {
                hw_ratings_after_review_changed($story_id, (int) $handle);
            }
        }

        do_action('hw_interaction_event', $story_id, $type, 'removed', (int) $handle);
    }
}

if (!function_exists('hw_remove_interaction')) {
    /**
     * Remove a reader's interaction with a story, whichever backend holds it.
     *
     * Callers used to run `wp_delete_post($post_id, true)` and rely on the
     * before_delete_post hook to clean up the table row. With the CPT retired
     * for a type there is no post to delete, so this is the entry point: it
     * deletes the post when one exists — keeping the existing hook chain intact
     * for legacy rows — and otherwise clears the table row and applies the same
     * effects directly.
     *
     * @param int    $story_id
     * @param string $type
     * @param string $reader_key
     * @return bool True when something was removed.
     */
    function hw_remove_interaction($story_id, $type, $reader_key = '') {
        $story_id = (int) $story_id;
        $type = sanitize_text_field((string) $type);
        $reader_key = sanitize_text_field((string) ($reader_key ?: hw_current_user_or_guest_key()));

        if ($story_id <= 0 || $type === '' || $reader_key === '') {
            return false;
        }

        $row = hw_db_get_interaction($story_id, $type, $reader_key);
        $post_id = (int) ($row['interaction_post_id'] ?? 0);

        if ($post_id > 0 && get_post_type($post_id) === 'story_interaction') {
            // before_delete_post → hw_emit_interaction_removed_event handles the
            // table row and the effects. Do not duplicate them here.
            return (bool) wp_delete_post($post_id, true);
        }

        if ($type === 'review') {
            $review = hw_review_find($story_id, $reader_key);
            $handle = (int) ($review['review_id'] ?? 0);
            hw_review_delete($handle);
            hw_db_delete_interaction($story_id, $type, $reader_key);
            hw_interaction_apply_removal_effects($story_id, $type, $handle);
            return true;
        }

        if (empty($row)) {
            return false;
        }

        $status = $type === 'reader_status' ? (string) ($row['interaction_value'] ?? '') : '';
        hw_db_delete_interaction($story_id, $type, $reader_key);
        hw_interaction_apply_removal_effects($story_id, $type, 0, $status);

        return true;
    }
}

if (!function_exists('hw_reader_status_value')) {
    /**
     * A reader's shelf status for a story, read from the table.
     *
     * The old path resolved the CPT post through hw_find_interaction() and read
     * `interaction_reader_status` meta, which meant two queries and a post
     * lookup to read a value the table already had in interaction_value.
     *
     * @param int    $story_id
     * @param string $reader_key
     * @return string '' when unset.
     */
    function hw_reader_status_value($story_id, $reader_key = '') {
        $story_id = (int) $story_id;
        $reader_key = sanitize_text_field((string) ($reader_key ?: hw_current_user_or_guest_key()));
        if ($story_id <= 0 || $reader_key === '') {
            return '';
        }

        $row = hw_db_get_interaction($story_id, 'reader_status', $reader_key);
        $value = sanitize_text_field((string) ($row['interaction_value'] ?? ''));

        if ($value === '' && !empty($row['interaction_post_id'])) {
            // Legacy row written before interaction_value was populated.
            $value = sanitize_text_field((string) get_post_meta((int) $row['interaction_post_id'], 'interaction_reader_status', true));
        }

        return $value;
    }
}
