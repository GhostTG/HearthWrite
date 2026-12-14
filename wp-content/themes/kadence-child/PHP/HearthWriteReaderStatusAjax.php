<?php
/**
 * Reader-status AJAX (Want to Read / Currently Reading / …).
 * Extracted from HearthWriteCoreFoundation.php to keep that file under its line cap.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ajax_set_reader_status')) {
    function hw_ajax_set_reader_status(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');

        $story_id = hw_get_story_id_from_request();
        $status = isset($_POST['status']) ? sanitize_text_field(wp_unslash((string) $_POST['status'])) : '';

        $allowed = ['want_to_read', 'currently_reading', 'on_hold', 'dropped', 'completed', 'none'];

        if (!$story_id) {
            hw_json_fail('Invalid story.');
        }
        if (!in_array($status, $allowed, true)) {
            hw_json_fail('Invalid reader status.');
        }

        $reader_key = hw_current_user_or_guest_key();
        $old_status = hw_reader_status_value($story_id, $reader_key);

        // Shelf status is the reader's own; the per-status public tallies are gated.
        $scored = !function_exists('hw_discovery_ingest_current_allowed')
            || hw_discovery_ingest_current_allowed($story_id, 'reader_status');

        if ($status === 'none') {
            // hw_remove_interaction normally decrements via apply_removal_effects.
            // Legacy CPT rows can omit interaction_reader_status meta, so the count
            // never moves — patch that miss when $old_status was known and scored.
            $old_key = ($old_status !== '' && $scored) ? ($old_status . '_count') : '';
            $count_before = $old_key !== '' ? hw_get_int_meta($story_id, $old_key) : null;
            hw_remove_interaction($story_id, 'reader_status', $reader_key);
            if ($old_key !== '' && $count_before !== null && hw_get_int_meta($story_id, $old_key) === $count_before) {
                hw_set_int_meta($story_id, $old_key, $count_before - 1);
            }
        } else {
            $existing_row = hw_db_get_interaction($story_id, 'reader_status', $reader_key);
            $interaction_id = (int) ($existing_row['interaction_post_id'] ?? 0);
            if (empty($existing_row)) {
                $interaction_id = hw_create_interaction($story_id, 'reader_status', $reader_key);
            }
            if ($interaction_id > 0) {
                update_post_meta($interaction_id, 'interaction_reader_status', $status);
            }
            hw_db_upsert_interaction($story_id, 'reader_status', $reader_key, $status, (int) $interaction_id);
            if ($old_status !== $status && $scored) {
                if ($old_status !== '') {
                    $old_key = $old_status . '_count';
                    hw_set_int_meta($story_id, $old_key, hw_get_int_meta($story_id, $old_key) - 1);
                }
                $new_key = $status . '_count';
                hw_set_int_meta($story_id, $new_key, hw_get_int_meta($story_id, $new_key) + 1);
            }
        }

        /**
         * @param int    $story_id
         * @param string $status
         * @param string $old_status
         * @param string $reader_key
         */
        do_action('hw_reader_status_changed', (int) $story_id, (string) $status, (string) $old_status, (string) $reader_key);

        hw_json_success([
            'status' => $status,
            'want_to_read_count' => hw_get_int_meta($story_id, 'want_to_read_count'),
            'currently_reading_count' => hw_get_int_meta($story_id, 'currently_reading_count'),
            'on_hold_count' => hw_get_int_meta($story_id, 'on_hold_count'),
            'dropped_count' => hw_get_int_meta($story_id, 'dropped_count'),
            'completed_count' => hw_get_int_meta($story_id, 'completed_count'),
        ]);
    }
}

add_action('wp_ajax_hw_set_reader_status', 'hw_ajax_set_reader_status');
add_action('wp_ajax_nopriv_hw_set_reader_status', 'hw_ajax_set_reader_status');
