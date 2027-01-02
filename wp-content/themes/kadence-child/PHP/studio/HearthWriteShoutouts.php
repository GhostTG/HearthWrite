<?php
/**
 * Native Author Shout-Out Swaps:
 * - Mutual-consent bilateral swaps between two published stories
 * - HMAC-signed click & Chapter 1 start attribution (?hw_so=&hw_so_dir=&hw_so_sig=)
 * - Hard Discovery Quarantine: writes ONLY to hw_author_shoutouts (zero organic discovery or XP/gamification writes)
 * - Compact Clay render helper (.hw-shoutout-card)
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

defined('HW_SHOUTOUTS_DB_VERSION') || define('HW_SHOUTOUTS_DB_VERSION', '1.0.0');
defined('HW_SHOUTOUTS_COOKIE_ATTR') || define('HW_SHOUTOUTS_COOKIE_ATTR', 'hw_so_attr');
defined('HW_SHOUTOUTS_COOKIE_SEEN') || define('HW_SHOUTOUTS_COOKIE_SEEN', 'hw_so_seen');

if (!function_exists('hw_shoutouts_table')) {
    function hw_shoutouts_table(): string {
        if (function_exists('hw_table_name')) {
            return hw_table_name('hw_author_shoutouts');
        }
        global $wpdb;
        return ((is_object($wpdb) && isset($wpdb->prefix)) ? (string) $wpdb->prefix : 'wp_') . 'hw_author_shoutouts';
    }
}

if (!function_exists('hw_shoutouts_now_mysql')) {
    function hw_shoutouts_now_mysql(): string {
        if (function_exists('hw_now_mysql')) {
            return (string) hw_now_mysql();
        }
        return function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('hw_shoutouts_install')) {
    /** Installed via hw_schema_installers(); see HearthWriteSchema.php. */
    function hw_shoutouts_install(): void {
        if (get_option('hw_shoutouts_db_v', '') === HW_SHOUTOUTS_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = hw_shoutouts_table();
        $charset = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            requester_story_id BIGINT UNSIGNED NOT NULL,
            target_story_id BIGINT UNSIGNED NOT NULL,
            requester_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            target_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            placement VARCHAR(24) NOT NULL DEFAULT 'chapter_footer',
            pitch_line VARCHAR(180) NOT NULL DEFAULT '',
            clicks_a_to_b INT UNSIGNED NOT NULL DEFAULT 0,
            ch1_starts_a_to_b INT UNSIGNED NOT NULL DEFAULT 0,
            clicks_b_to_a INT UNSIGNED NOT NULL DEFAULT 0,
            ch1_starts_b_to_a INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            accepted_at DATETIME NULL,
            ended_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_pair (requester_story_id, target_story_id),
            KEY idx_status (status),
            KEY idx_req (requester_story_id, status),
            KEY idx_tgt (target_story_id, status)
        ) {$charset};");

        update_option('hw_shoutouts_db_v', HW_SHOUTOUTS_DB_VERSION, false);
    }
}

if (!function_exists('hw_shoutouts_table_ready')) {
    function hw_shoutouts_table_ready(): bool {
        global $wpdb;
        if (!is_object($wpdb)) {
            return false;
        }
        $table = hw_shoutouts_table();
        return function_exists('hw_table_exists')
            ? (bool) hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
    }
}

if (!function_exists('hw_shoutout_user_can_manage_story')) {
    function hw_shoutout_user_can_manage_story(int $story_id, int $user_id = 0): bool {
        $story_id = absint($story_id);
        $user_id = $user_id > 0 ? absint($user_id) : (function_exists('get_current_user_id') ? absint(get_current_user_id()) : 0);
        if ($story_id <= 0 || $user_id <= 0) {
            return false;
        }
        if (function_exists('hw_story_user_can')) {
            return (bool) hw_story_user_can($story_id, $user_id, 'manage_shoutouts');
        }
        $post = function_exists('get_post') ? get_post($story_id) : null;
        if (!$post || !isset($post->post_type) || (string) $post->post_type !== 'story') {
            return false;
        }
        if ((int) ($post->post_author ?? 0) === $user_id) {
            return true;
        }
        if (function_exists('hw_story_user_can_publish') && hw_story_user_can_publish($story_id, $user_id)) {
            return true;
        }
        return function_exists('user_can') && (bool) user_can($user_id, 'edit_others_posts');
    }
}

if (!function_exists('hw_shoutout_sanitize_pitch')) {
    function hw_shoutout_sanitize_pitch(string $raw): string {
        $stripped = function_exists('wp_strip_all_tags') ? wp_strip_all_tags($raw, true) : strip_tags($raw);
        $clean = function_exists('sanitize_text_field') ? sanitize_text_field($stripped) : trim($stripped);
        $clean = (string) preg_replace('/\s+/u', ' ', trim($clean));
        return function_exists('mb_substr') ? (string) mb_substr($clean, 0, 180, 'UTF-8') : substr($clean, 0, 180);
    }
}

if (!function_exists('hw_shoutout_sanitize_placement')) {
    function hw_shoutout_sanitize_placement(string $raw): string {
        $key = sanitize_key($raw);
        return in_array($key, ['chapter_footer', 'story_tab', 'both'], true) ? $key : 'chapter_footer';
    }
}

if (!function_exists('hw_shoutout_emit_notification')) {
    /** @param array<string,mixed> $payload */
    function hw_shoutout_emit_notification(int $user_id, string $type, int $story_id, array $payload = []): void {
        if ($user_id > 0 && function_exists('hw_notifications_insert')) {
            hw_notifications_insert('user_' . $user_id, $type, $story_id, 0, $payload);
        }
    }
}

if (!function_exists('hw_shoutout_hmac_secret')) {
    function hw_shoutout_hmac_secret(): string {
        $salt = function_exists('wp_salt') ? (string) wp_salt('auth') : '';
        if ($salt !== '') {
            return $salt;
        }
        if (defined('AUTH_SALT') && (string) AUTH_SALT !== '') {
            return (string) AUTH_SALT;
        }
        return (defined('AUTH_KEY') && (string) AUTH_KEY !== '') ? (string) AUTH_KEY : 'hw-shoutout-local-dev-salt';
    }
}

if (!function_exists('hw_shoutout_sign_params')) {
    function hw_shoutout_sign_params(int $shoutout_id, string $dir): string {
        $shoutout_id = absint($shoutout_id);
        $dir = sanitize_key($dir);
        return ($shoutout_id > 0 && in_array($dir, ['ab', 'ba'], true))
            ? substr(hash_hmac('sha256', 'hw_so|' . $shoutout_id . '|' . $dir, hw_shoutout_hmac_secret()), 0, 24)
            : '';
    }
}

if (!function_exists('hw_shoutout_verify_signature')) {
    function hw_shoutout_verify_signature(int $shoutout_id, string $dir, string $sig): bool {
        $sig = strtolower(trim($sig));
        $expected = preg_match('/^[a-f0-9]{24}$/', $sig) ? hw_shoutout_sign_params($shoutout_id, $dir) : '';
        return $expected !== '' && hash_equals($expected, $sig);
    }
}

if (!function_exists('hw_shoutout_build_signed_url')) {
    function hw_shoutout_build_signed_url(string $base_url, int $shoutout_id, string $dir): string {
        $sig = hw_shoutout_sign_params($shoutout_id, $dir);
        if ($base_url === '' || $sig === '') {
            return $base_url;
        }
        $params = ['hw_so' => absint($shoutout_id), 'hw_so_dir' => sanitize_key($dir), 'hw_so_sig' => $sig];
        return function_exists('add_query_arg')
            ? (string) add_query_arg($params, $base_url)
            : $base_url . (str_contains($base_url, '?') ? '&' : '?') . http_build_query($params);
    }
}

if (!function_exists('hw_shoutout_sign_cookie')) {
    function hw_shoutout_sign_cookie(int $shoutout_id, string $dir, int $target_story_id, int $expires_ts): string {
        $shoutout_id = absint($shoutout_id);
        $target_story_id = absint($target_story_id);
        $dir = sanitize_key($dir);
        if ($shoutout_id <= 0 || $target_story_id <= 0 || !in_array($dir, ['ab', 'ba'], true)) {
            return '';
        }
        $body = $shoutout_id . '|' . $dir . '|' . $target_story_id . '|' . $expires_ts;
        return $body . '|' . substr(hash_hmac('sha256', 'hw_so_cookie|' . $body, hw_shoutout_hmac_secret()), 0, 24);
    }
}

if (!function_exists('hw_shoutout_parse_cookie')) {
    /** @return array{shoutout_id:int,dir:string,target_story_id:int,expires_ts:int}|null */
    function hw_shoutout_parse_cookie(string $raw, ?int $now_ts = null): ?array {
        $parts = explode('|', trim($raw));
        if (count($parts) !== 5) {
            return null;
        }
        $shoutout_id = absint($parts[0]);
        $dir = sanitize_key($parts[1]);
        $target_story_id = absint($parts[2]);
        $expires_ts = (int) $parts[3];
        $mac = strtolower(trim($parts[4]));
        if ($shoutout_id <= 0 || $target_story_id <= 0 || !in_array($dir, ['ab', 'ba'], true) || $expires_ts <= ($now_ts ?? time())) {
            return null;
        }
        $body = $shoutout_id . '|' . $dir . '|' . $target_story_id . '|' . $expires_ts;
        $expected = substr(hash_hmac('sha256', 'hw_so_cookie|' . $body, hw_shoutout_hmac_secret()), 0, 24);
        return hash_equals($expected, $mac)
            ? ['shoutout_id' => $shoutout_id, 'dir' => $dir, 'target_story_id' => $target_story_id, 'expires_ts' => $expires_ts]
            : null;
    }
}

if (!function_exists('hw_shoutout_create_invite')) {
    /** @return array<string,mixed>|WP_Error */
    function hw_shoutout_create_invite(int $requester_user_id, int $requester_story_id, int $target_story_id, string $pitch_line = '', string $placement = 'chapter_footer') {
        $requester_user_id = absint($requester_user_id);
        $requester_story_id = absint($requester_story_id);
        $target_story_id = absint($target_story_id);
        if ($requester_story_id <= 0 || $target_story_id <= 0) {
            return new WP_Error('invalid_story', __('Select both your story and a partner story.', 'default'), ['status' => 400]);
        }
        if ($requester_story_id === $target_story_id) {
            return new WP_Error('self_swap', __('A story cannot swap a shout-out with itself.', 'default'), ['status' => 400]);
        }
        if (!hw_shoutout_user_can_manage_story($requester_story_id, $requester_user_id)) {
            return new WP_Error('forbidden', __('You do not have permission to manage shout-outs for this story.', 'default'), ['status' => 403]);
        }
        $target_post = function_exists('get_post') ? get_post($target_story_id) : null;
        if (!$target_post || (string) ($target_post->post_type ?? '') !== 'story' || (string) ($target_post->post_status ?? '') !== 'publish') {
            return new WP_Error('invalid_target', __('Partner story must be published.', 'default'), ['status' => 400]);
        }
        if (!hw_shoutouts_table_ready()) {
            return new WP_Error('storage_unavailable', __('Shout-outs storage is not ready yet.', 'default'), ['status' => 503]);
        }

        global $wpdb;
        $table = hw_shoutouts_table();
        $clean_pitch = hw_shoutout_sanitize_pitch($pitch_line);
        $clean_placement = hw_shoutout_sanitize_placement($placement);
        $target_user_id = absint((int) ($target_post->post_author ?? 0));
        $now = hw_shoutouts_now_mysql();

        $existing = $wpdb->get_row($wpdb->prepare(
            'SELECT id, requester_story_id, status FROM %i WHERE (requester_story_id = %d AND target_story_id = %d) OR (requester_story_id = %d AND target_story_id = %d) LIMIT 1',
            $table, $requester_story_id, $target_story_id, $target_story_id, $requester_story_id
        ), ARRAY_A);

        $id = 0;
        if (is_array($existing)) {
            if (in_array((string) ($existing['status'] ?? ''), ['pending', 'active'], true)) {
                return new WP_Error('already_exists', __('A shout-out swap between these stories is already pending or active.', 'default'), ['status' => 409]);
            }
            if ((int) ($existing['requester_story_id'] ?? 0) === $requester_story_id) {
                $id = (int) ($existing['id'] ?? 0);
                $wpdb->update($table, ['requester_user_id' => $requester_user_id, 'target_user_id' => $target_user_id, 'status' => 'pending', 'placement' => $clean_placement, 'pitch_line' => $clean_pitch, 'created_at' => $now, 'accepted_at' => null, 'ended_at' => null], ['id' => $id], ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s'], ['%d']);
            }
        }
        if ($id <= 0) {
            $ok = $wpdb->insert($table, ['requester_story_id' => $requester_story_id, 'target_story_id' => $target_story_id, 'requester_user_id' => $requester_user_id, 'target_user_id' => $target_user_id, 'status' => 'pending', 'placement' => $clean_placement, 'pitch_line' => $clean_pitch, 'clicks_a_to_b' => 0, 'ch1_starts_a_to_b' => 0, 'clicks_b_to_a' => 0, 'ch1_starts_b_to_a' => 0, 'created_at' => $now, 'accepted_at' => null, 'ended_at' => null], ['%d', '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s']);
            if ($ok === false) {
                return new WP_Error('db_error', __('Could not create shout-out invite.', 'default'), ['status' => 500]);
            }
            $id = (int) $wpdb->insert_id;
        }
        if ($target_user_id > 0 && $target_user_id !== $requester_user_id) {
            hw_shoutout_emit_notification($target_user_id, 'shoutout_invite', $target_story_id, ['shoutout_id' => $id, 'requester_story_id' => $requester_story_id, 'target_story_id' => $target_story_id, 'pitch_line' => $clean_pitch]);
        }
        return ['id' => $id, 'requester_story_id' => $requester_story_id, 'target_story_id' => $target_story_id, 'requester_user_id' => $requester_user_id, 'target_user_id' => $target_user_id, 'status' => 'pending', 'placement' => $clean_placement, 'pitch_line' => $clean_pitch, 'created_at' => $now];
    }
}

if (!function_exists('hw_shoutout_respond_invite')) {
    /** @return array<string,mixed>|WP_Error */
    function hw_shoutout_respond_invite(int $actor_user_id, int $shoutout_id, string $decision) {
        $actor_user_id = absint($actor_user_id);
        $shoutout_id = absint($shoutout_id);
        $decision = sanitize_key($decision);
        if ($shoutout_id <= 0 || !in_array($decision, ['accept', 'decline'], true)) {
            return new WP_Error('invalid_request', __('Invalid shout-out response.', 'default'), ['status' => 400]);
        }
        if (!hw_shoutouts_table_ready()) {
            return new WP_Error('storage_unavailable', __('Shout-outs storage is not ready yet.', 'default'), ['status' => 503]);
        }
        global $wpdb;
        $table = hw_shoutouts_table();
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $shoutout_id), ARRAY_A);
        if (!is_array($row)) {
            return new WP_Error('not_found', __('Shout-out invite not found.', 'default'), ['status' => 404]);
        }
        if ((string) ($row['status'] ?? '') !== 'pending') {
            return new WP_Error('invalid_state', __('Only pending shout-out invites can be answered.', 'default'), ['status' => 409]);
        }
        $target_story_id = (int) ($row['target_story_id'] ?? 0);
        if (!hw_shoutout_user_can_manage_story($target_story_id, $actor_user_id)) {
            return new WP_Error('forbidden', __('Only the invited story owner can respond.', 'default'), ['status' => 403]);
        }

        $now = hw_shoutouts_now_mysql();
        if ($decision === 'accept') {
            $wpdb->update($table, ['status' => 'active', 'accepted_at' => $now, 'ended_at' => null], ['id' => $shoutout_id], ['%s', '%s', '%s'], ['%d']);
            $req_uid = (int) ($row['requester_user_id'] ?? 0);
            if ($req_uid > 0 && $req_uid !== $actor_user_id) {
                hw_shoutout_emit_notification($req_uid, 'shoutout_accepted', (int) ($row['requester_story_id'] ?? 0), ['shoutout_id' => $shoutout_id, 'requester_story_id' => (int) ($row['requester_story_id'] ?? 0), 'target_story_id' => $target_story_id]);
            }
            return ['id' => $shoutout_id, 'status' => 'active', 'accepted_at' => $now, 'ended_at' => null];
        }
        $wpdb->update($table, ['status' => 'declined', 'ended_at' => $now], ['id' => $shoutout_id], ['%s', '%s'], ['%d']);
        return ['id' => $shoutout_id, 'status' => 'declined', 'accepted_at' => null, 'ended_at' => $now];
    }
}

if (!function_exists('hw_shoutout_end_swap')) {
    /** @return array<string,mixed>|WP_Error */
    function hw_shoutout_end_swap(int $actor_user_id, int $shoutout_id) {
        $actor_user_id = absint($actor_user_id);
        $shoutout_id = absint($shoutout_id);
        if ($shoutout_id <= 0) {
            return new WP_Error('invalid_request', __('Invalid shout-out ID.', 'default'), ['status' => 400]);
        }
        if (!hw_shoutouts_table_ready()) {
            return new WP_Error('storage_unavailable', __('Shout-outs storage is not ready yet.', 'default'), ['status' => 503]);
        }
        global $wpdb;
        $table = hw_shoutouts_table();
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $shoutout_id), ARRAY_A);
        if (!is_array($row)) {
            return new WP_Error('not_found', __('Shout-out swap not found.', 'default'), ['status' => 404]);
        }
        if (!hw_shoutout_user_can_manage_story((int) ($row['requester_story_id'] ?? 0), $actor_user_id) && !hw_shoutout_user_can_manage_story((int) ($row['target_story_id'] ?? 0), $actor_user_id)) {
            return new WP_Error('forbidden', __('You do not have permission to end this shout-out.', 'default'), ['status' => 403]);
        }
        if (!in_array((string) ($row['status'] ?? ''), ['pending', 'active'], true)) {
            return new WP_Error('invalid_state', __('This shout-out swap is already closed.', 'default'), ['status' => 409]);
        }
        $now = hw_shoutouts_now_mysql();
        $wpdb->update($table, ['status' => 'ended', 'ended_at' => $now], ['id' => $shoutout_id], ['%s', '%s'], ['%d']);
        return ['id' => $shoutout_id, 'status' => 'ended', 'ended_at' => $now];
    }
}

if (!function_exists('hw_shoutout_list_for_story')) {
    /** @return array<string,mixed>|WP_Error */
    function hw_shoutout_list_for_story(int $actor_user_id, int $story_id) {
        $story_id = absint($story_id);
        if (!hw_shoutout_user_can_manage_story($story_id, $actor_user_id)) {
            return new WP_Error('forbidden', __('You do not have permission to view shout-outs for this story.', 'default'), ['status' => 403]);
        }
        if (!hw_shoutouts_table_ready()) {
            return ['story_id' => $story_id, 'swaps' => []];
        }
        global $wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE requester_story_id = %d OR target_story_id = %d ORDER BY created_at DESC LIMIT 100',
            hw_shoutouts_table(), $story_id, $story_id
        ), ARRAY_A);

        $swaps = [];
        foreach ($rows as $row) {
            $is_req = ((int) ($row['requester_story_id'] ?? 0) === $story_id);
            $partner_id = $is_req ? (int) ($row['target_story_id'] ?? 0) : (int) ($row['requester_story_id'] ?? 0);
            $swaps[] = [
                'id' => (int) ($row['id'] ?? 0),
                'direction' => $is_req ? 'outgoing' : 'incoming',
                'requester_story_id' => (int) ($row['requester_story_id'] ?? 0),
                'target_story_id' => (int) ($row['target_story_id'] ?? 0),
                'partner_story_id' => $partner_id,
                'partner_title' => function_exists('get_the_title') ? (string) get_the_title($partner_id) : '',
                'partner_url' => function_exists('get_permalink') ? (string) get_permalink($partner_id) : '',
                'status' => (string) ($row['status'] ?? 'pending'),
                'placement' => (string) ($row['placement'] ?? 'chapter_footer'),
                'pitch_line' => (string) ($row['pitch_line'] ?? ''),
                'clicks_sent' => $is_req ? (int) ($row['clicks_a_to_b'] ?? 0) : (int) ($row['clicks_b_to_a'] ?? 0),
                'ch1_starts_sent' => $is_req ? (int) ($row['ch1_starts_a_to_b'] ?? 0) : (int) ($row['ch1_starts_b_to_a'] ?? 0),
                'clicks_received' => $is_req ? (int) ($row['clicks_b_to_a'] ?? 0) : (int) ($row['clicks_a_to_b'] ?? 0),
                'ch1_starts_received' => $is_req ? (int) ($row['ch1_starts_b_to_a'] ?? 0) : (int) ($row['ch1_starts_a_to_b'] ?? 0),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'accepted_at' => !empty($row['accepted_at']) ? (string) $row['accepted_at'] : null,
                'ended_at' => !empty($row['ended_at']) ? (string) $row['ended_at'] : null,
            ];
        }
        return ['story_id' => $story_id, 'swaps' => $swaps];
    }
}

if (!function_exists('hw_shoutout_record_click')) {
    /** Quarantine: increments clicks_* ONLY on hw_author_shoutouts (zero discovery writes). */
    function hw_shoutout_record_click(int $shoutout_id, string $dir, string $sig, int $current_story_id = 0): array {
        $shoutout_id = absint($shoutout_id);
        $dir = sanitize_key($dir);
        if (!hw_shoutout_verify_signature($shoutout_id, $dir, $sig)) {
            return ['recorded' => false, 'reason' => 'invalid_signature'];
        }
        if (!hw_shoutouts_table_ready()) {
            return ['recorded' => false, 'reason' => 'storage_unavailable'];
        }
        global $wpdb;
        $table = hw_shoutouts_table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT id, requester_story_id, target_story_id, status FROM %i WHERE id = %d AND status = 'active' LIMIT 1", $table, $shoutout_id), ARRAY_A);
        if (!is_array($row)) {
            return ['recorded' => false, 'reason' => 'inactive_or_missing'];
        }
        $expected_target = ($dir === 'ab') ? (int) ($row['target_story_id'] ?? 0) : (int) ($row['requester_story_id'] ?? 0);
        if ($current_story_id > 0 && $expected_target !== $current_story_id) {
            return ['recorded' => false, 'reason' => 'story_mismatch'];
        }
        if ($dir === 'ab') {
            $wpdb->query($wpdb->prepare("UPDATE %i SET clicks_a_to_b = clicks_a_to_b + 1 WHERE id = %d AND status = 'active'", $table, $shoutout_id));
        } else {
            $wpdb->query($wpdb->prepare("UPDATE %i SET clicks_b_to_a = clicks_b_to_a + 1 WHERE id = %d AND status = 'active'", $table, $shoutout_id));
        }
        $ttl = defined('DAY_IN_SECONDS') ? (7 * (int) DAY_IN_SECONDS) : (7 * 86400);
        return ['recorded' => true, 'cookie_value' => hw_shoutout_sign_cookie($shoutout_id, $dir, $expected_target, time() + $ttl), 'target_story_id' => $expected_target, 'dir' => $dir];
    }
}

if (!function_exists('hw_shoutout_is_first_chapter')) {
    function hw_shoutout_is_first_chapter(int $story_id, int $chapter_id): bool {
        if ($story_id <= 0 || $chapter_id <= 0) {
            return false;
        }
        $num = function_exists('get_post_meta') ? (int) get_post_meta($chapter_id, 'chapter_number', true) : 0;
        if ($num === 1 || $num > 1) {
            return $num === 1;
        }
        if (function_exists('hw_ad_chapter_list_for_story')) {
            foreach ((array) hw_ad_chapter_list_for_story($story_id) as $item) {
                if ((string) ($item['status'] ?? '') === 'publish') {
                    return (int) ($item['id'] ?? 0) === $chapter_id;
                }
            }
        }
        return false;
    }
}

if (!function_exists('hw_shoutout_record_ch1_start')) {
    /** @return array{recorded:bool,reason?:string,seen_cookie?:string} */
    function hw_shoutout_record_ch1_start(int $story_id, int $chapter_id, string $attr_cookie, string $seen_cookie = ''): array {
        $parsed = hw_shoutout_parse_cookie($attr_cookie);
        if ($parsed === null) {
            return ['recorded' => false, 'reason' => 'invalid_cookie'];
        }
        if ($parsed['target_story_id'] !== absint($story_id)) {
            return ['recorded' => false, 'reason' => 'story_mismatch'];
        }
        if (!hw_shoutout_is_first_chapter($story_id, $chapter_id)) {
            return ['recorded' => false, 'reason' => 'not_chapter_one'];
        }
        $token = $parsed['shoutout_id'] . ':' . $parsed['dir'];
        $seen = array_values(array_filter(explode(',', sanitize_text_field($seen_cookie))));
        if (in_array($token, $seen, true)) {
            return ['recorded' => false, 'reason' => 'already_counted'];
        }
        if (!hw_shoutouts_table_ready()) {
            return ['recorded' => false, 'reason' => 'storage_unavailable'];
        }
        global $wpdb;
        if ($parsed['dir'] === 'ab') {
            $wpdb->query($wpdb->prepare("UPDATE %i SET ch1_starts_a_to_b = ch1_starts_a_to_b + 1 WHERE id = %d AND status = 'active'", hw_shoutouts_table(), $parsed['shoutout_id']));
        } else {
            $wpdb->query($wpdb->prepare("UPDATE %i SET ch1_starts_b_to_a = ch1_starts_b_to_a + 1 WHERE id = %d AND status = 'active'", hw_shoutouts_table(), $parsed['shoutout_id']));
        }
        $seen[] = $token;
        return ['recorded' => true, 'seen_cookie' => implode(',', array_slice(array_values(array_unique($seen)), -20))];
    }
}

if (!function_exists('hw_shoutout_set_cookie')) {
    function hw_shoutout_set_cookie(string $name, string $value, int $expires): void {
        if (!headers_sent()) {
            setcookie($name, $value, ['expires' => $expires, 'path' => (defined('COOKIEPATH') && COOKIEPATH) ? (string) COOKIEPATH : '/', 'domain' => defined('COOKIE_DOMAIN') ? (string) COOKIE_DOMAIN : '', 'secure' => function_exists('is_ssl') && is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
        }
    }
}

if (!function_exists('hw_shoutout_handle_template_redirect')) {
    function hw_shoutout_handle_template_redirect(): void {
        if ((function_exists('is_admin') && is_admin()) || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
            return;
        }
        $ttl = defined('DAY_IN_SECONDS') ? (7 * (int) DAY_IN_SECONDS) : (7 * 86400);
        if (function_exists('is_singular') && is_singular('story')) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified via HMAC signature.
            $so_id = isset($_GET['hw_so']) ? absint(wp_unslash((string) $_GET['hw_so'])) : 0;
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified via HMAC signature.
            $so_dir = isset($_GET['hw_so_dir']) ? sanitize_key(wp_unslash((string) $_GET['hw_so_dir'])) : '';
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified via HMAC signature.
            $so_sig = isset($_GET['hw_so_sig']) ? sanitize_text_field(wp_unslash((string) $_GET['hw_so_sig'])) : '';
            if ($so_id > 0 && $so_dir !== '' && $so_sig !== '') {
                $res = hw_shoutout_record_click($so_id, $so_dir, $so_sig, function_exists('get_queried_object_id') ? absint(get_queried_object_id()) : 0);
                if (!empty($res['recorded']) && !empty($res['cookie_value'])) {
                    hw_shoutout_set_cookie(HW_SHOUTOUTS_COOKIE_ATTR, (string) $res['cookie_value'], time() + $ttl);
                }
            }
            return;
        }
        if (function_exists('is_singular') && is_singular('chapter')) {
            $attr = isset($_COOKIE[HW_SHOUTOUTS_COOKIE_ATTR]) ? sanitize_text_field(wp_unslash((string) $_COOKIE[HW_SHOUTOUTS_COOKIE_ATTR])) : '';
            if ($attr === '') {
                return;
            }
            $chapter_id = function_exists('get_queried_object_id') ? absint(get_queried_object_id()) : 0;
            $story_id = $chapter_id > 0 ? absint(get_post_meta($chapter_id, 'story', true)) : 0;
            $seen = isset($_COOKIE[HW_SHOUTOUTS_COOKIE_SEEN]) ? sanitize_text_field(wp_unslash((string) $_COOKIE[HW_SHOUTOUTS_COOKIE_SEEN])) : '';
            $res = hw_shoutout_record_ch1_start($story_id, $chapter_id, $attr, $seen);
            if (!empty($res['recorded'])) {
                hw_shoutout_set_cookie(HW_SHOUTOUTS_COOKIE_SEEN, (string) ($res['seen_cookie'] ?? ''), time() + $ttl);
                hw_shoutout_set_cookie(HW_SHOUTOUTS_COOKIE_ATTR, '', time() - 3600);
            }
        }
    }
}
if (function_exists('add_action')) {
    add_action('template_redirect', 'hw_shoutout_handle_template_redirect', 20);
}

if (!function_exists('hw_shoutout_render_card_html')) {
    /** Compact Clay slab labeled "Author recommends" (strictly escaped, zero inline hex). */
    function hw_shoutout_render_card_html(int $story_id, string $placement = 'chapter_footer'): string {
        $story_id = absint($story_id);
        $placement = hw_shoutout_sanitize_placement($placement);
        if ($story_id <= 0 || !hw_shoutouts_table_ready()) {
            return '';
        }
        global $wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT id, requester_story_id, target_story_id, pitch_line FROM %i WHERE status = 'active' AND (requester_story_id = %d OR target_story_id = %d) AND (placement = %s OR placement = 'both') ORDER BY accepted_at DESC, id DESC LIMIT 3",
            hw_shoutouts_table(), $story_id, $story_id, $placement
        ), ARRAY_A);
        if ($rows === []) {
            return '';
        }

        $items_html = '';
        foreach ($rows as $row) {
            $is_req = ((int) ($row['requester_story_id'] ?? 0) === $story_id);
            $partner_id = $is_req ? (int) ($row['target_story_id'] ?? 0) : (int) ($row['requester_story_id'] ?? 0);
            if ($partner_id <= 0 || (function_exists('get_post_status') && get_post_status($partner_id) !== 'publish')) {
                continue;
            }
            $signed_url = hw_shoutout_build_signed_url(function_exists('get_permalink') ? (string) get_permalink($partner_id) : '', (int) ($row['id'] ?? 0), $is_req ? 'ab' : 'ba');
            $title = function_exists('get_the_title') ? (string) get_the_title($partner_id) : '';
            $author_id = function_exists('get_post_field') ? (int) get_post_field('post_author', $partner_id) : 0;
            $author_name = ($author_id > 0 && function_exists('get_the_author_meta')) ? (string) get_the_author_meta('display_name', $author_id) : '';
            $cover_url = function_exists('get_the_post_thumbnail_url') ? (string) get_the_post_thumbnail_url($partner_id, 'medium') : '';
            $pitch = hw_shoutout_sanitize_pitch((string) ($row['pitch_line'] ?? ''));

            $cover_html = $cover_url !== '' ? '<img class="hw-shoutout-card__cover" src="' . esc_url($cover_url) . '" alt="' . esc_attr($title) . '" loading="lazy" decoding="async" />' : '';
            $byline_html = $author_name !== '' ? '<span class="hw-shoutout-card__byline">' . esc_html($author_name) . '</span>' : '';
            $pitch_html = $pitch !== '' ? '<p class="hw-shoutout-card__pitch">' . esc_html($pitch) . '</p>' : '';

            $items_html .= '<a class="hw-shoutout-card__item" href="' . esc_url($signed_url) . '">' . $cover_html
                . '<div class="hw-shoutout-card__body"><strong class="hw-shoutout-card__title">' . esc_html($title) . '</strong>'
                . $byline_html . $pitch_html . '</div></a>';
        }
        if ($items_html === '') {
            return '';
        }
        return '<aside class="hw-shoutout-card hw-shoutout-card--' . esc_attr($placement) . '" aria-label="' . esc_attr__('Author recommends', 'default') . '">'
            . '<div class="hw-shoutout-card__label">' . esc_html__('Author recommends', 'default') . '</div>'
            . '<div class="hw-shoutout-card__list">' . $items_html . '</div></aside>';
    }
}

if (!function_exists('hw_shoutout_send_json_result')) {
    /** @param array<string,mixed>|WP_Error $res */
    function hw_shoutout_send_json_result($res): void {
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            wp_send_json_error(['code' => $res->get_error_code(), 'message' => $res->get_error_message()], (is_array($data) && isset($data['status'])) ? (int) $data['status'] : 400);
        }
        wp_send_json_success($res);
    }
}

if (!function_exists('hw_ajax_shoutout_invite')) {
    function hw_ajax_shoutout_invite(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please log in to continue.', 'default')], 401);
        }
        hw_shoutout_send_json_result(hw_shoutout_create_invite($uid, isset($_POST['requester_story_id']) ? absint(wp_unslash($_POST['requester_story_id'])) : 0, isset($_POST['target_story_id']) ? absint(wp_unslash($_POST['target_story_id'])) : 0, isset($_POST['pitch_line']) ? sanitize_text_field(wp_unslash((string) $_POST['pitch_line'])) : '', isset($_POST['placement']) ? sanitize_key(wp_unslash((string) $_POST['placement'])) : 'chapter_footer'));
    }
}

if (!function_exists('hw_ajax_shoutout_respond')) {
    function hw_ajax_shoutout_respond(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please log in to continue.', 'default')], 401);
        }
        hw_shoutout_send_json_result(hw_shoutout_respond_invite($uid, isset($_POST['shoutout_id']) ? absint(wp_unslash($_POST['shoutout_id'])) : 0, isset($_POST['decision']) ? sanitize_key(wp_unslash((string) $_POST['decision'])) : ''));
    }
}

if (!function_exists('hw_ajax_shoutout_end')) {
    function hw_ajax_shoutout_end(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please log in to continue.', 'default')], 401);
        }
        hw_shoutout_send_json_result(hw_shoutout_end_swap($uid, isset($_POST['shoutout_id']) ? absint(wp_unslash($_POST['shoutout_id'])) : 0));
    }
}

if (!function_exists('hw_ajax_shoutout_list')) {
    function hw_ajax_shoutout_list(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please log in to continue.', 'default')], 401);
        }
        hw_shoutout_send_json_result(hw_shoutout_list_for_story($uid, isset($_REQUEST['story_id']) ? absint(wp_unslash($_REQUEST['story_id'])) : 0));
    }
}

if (function_exists('add_action')) {
    add_action('wp_ajax_hw_shoutout_invite', 'hw_ajax_shoutout_invite');
    add_action('wp_ajax_hw_shoutout_respond', 'hw_ajax_shoutout_respond');
    add_action('wp_ajax_hw_shoutout_end', 'hw_ajax_shoutout_end');
    add_action('wp_ajax_hw_shoutout_list', 'hw_ajax_shoutout_list');
}
