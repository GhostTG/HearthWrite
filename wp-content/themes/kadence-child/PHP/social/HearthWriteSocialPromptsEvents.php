<?php
/**
 * Social v2 prompts & events — community prompt/event DTOs, listings, mutations, responses.
 * Loaded by HearthWriteSocialCore.php. @see docs/social-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_social_community_prompt_dto')) {
    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    function hw_social_community_prompt_dto(array $row) {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'community_id' => (int) ($row['community_id'] ?? 0),
            'author_id' => (int) ($row['author_id'] ?? 0),
            'author' => function_exists('hw_social_user_card')
                ? hw_social_user_card((int) ($row['author_id'] ?? 0))
                : null,
            'title' => (string) ($row['title'] ?? ''),
            'body' => (string) ($row['body'] ?? ''),
            'status' => (string) ($row['status'] ?? 'open'),
            'opens_at' => $row['opens_at'] ?? null,
            'closes_at' => $row['closes_at'] ?? null,
            'response_count' => (int) ($row['response_count'] ?? 0),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_social_community_event_dto')) {
    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    function hw_social_community_event_dto(array $row) {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'community_id' => (int) ($row['community_id'] ?? 0),
            'author_id' => (int) ($row['author_id'] ?? 0),
            'author' => function_exists('hw_social_user_card')
                ? hw_social_user_card((int) ($row['author_id'] ?? 0))
                : null,
            'title' => (string) ($row['title'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'location_url' => (string) ($row['location_url'] ?? ''),
            'starts_at' => (string) ($row['starts_at'] ?? ''),
            'ends_at' => $row['ends_at'] ?? null,
            'status' => (string) ($row['status'] ?? 'scheduled'),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_social_community_prompts_list')) {
    /**
     * @return array<int, array<string,mixed>>
     * @param mixed $community_id
     * @param mixed $limit
     */
    function hw_social_community_prompts_list($community_id, $limit = 30) {
        global $wpdb;
        $community_id = absint($community_id);
        $limit = min(50, max(1, absint($limit)));
        if ($community_id <= 0) {
            return [];
        }
        $table = hw_social_v2_table('hw_community_prompts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE community_id = %d AND status IN ('open','closed') ORDER BY FIELD(status,'open','closed'), created_at DESC LIMIT %d",
                $table,
                $community_id,
                $limit
            ),
            ARRAY_A
        );
        $out = [];
        foreach ((array) $rows as $row) {
            $out[] = hw_social_community_prompt_dto($row);
        }
        return $out;
    }
}

if (!function_exists('hw_social_community_events_list')) {
    /**
     * @return array<int, array<string,mixed>>
     * @param mixed $community_id
     * @param mixed $limit
     */
    function hw_social_community_events_list($community_id, $limit = 30) {
        global $wpdb;
        $community_id = absint($community_id);
        $limit = min(50, max(1, absint($limit)));
        if ($community_id <= 0) {
            return [];
        }
        $table = hw_social_v2_table('hw_community_events');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE community_id = %d AND status IN ('scheduled','ended','cancelled') ORDER BY FIELD(status,'scheduled','ended','cancelled'), starts_at ASC LIMIT %d",
                $table,
                $community_id,
                $limit
            ),
            ARRAY_A
        );
        $out = [];
        foreach ((array) $rows as $row) {
            $out[] = hw_social_community_event_dto($row);
        }
        return $out;
    }
}

if (!function_exists('hw_social_community_prompt_save')) {
    /**
     * @param array{id?:int,title:string,body:string,opens_at?:string,closes_at?:string,status?:string} $args
     * @return int|WP_Error prompt id
     * @param mixed $community_id
     * @param mixed $user_id
     */
    function hw_social_community_prompt_save($community_id, $user_id, array $args) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if (!hw_social_community_user_can($community_id, $user_id, 'manage_prompts')) {
            return new WP_Error('forbidden', 'Not allowed to manage prompts.');
        }
        $title = sanitize_text_field((string) ($args['title'] ?? ''));
        $body = sanitize_textarea_field((string) ($args['body'] ?? ''));
        if ($title === '' || mb_strlen($title) < 3) {
            return new WP_Error('title', 'Prompt title must be at least 3 characters.');
        }
        if ($body === '') {
            return new WP_Error('body', 'Prompt body is required.');
        }
        $status = sanitize_key((string) ($args['status'] ?? 'open'));
        if (!in_array($status, ['open', 'closed', 'archived'], true)) {
            $status = 'open';
        }
        $opens_at = !empty($args['opens_at']) ? sanitize_text_field((string) $args['opens_at']) : null;
        $closes_at = !empty($args['closes_at']) ? sanitize_text_field((string) $args['closes_at']) : null;
        $now = current_time('mysql');
        $table = hw_social_v2_table('hw_community_prompts');
        $id = absint($args['id'] ?? 0);
        if ($id > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d AND community_id = %d", $table, $id, $community_id), ARRAY_A);
            if (!$existing) {
                return new WP_Error('missing', 'Prompt not found.');
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update(
                $table,
                [
                    'title' => $title,
                    'body' => $body,
                    'status' => $status,
                    'opens_at' => $opens_at,
                    'closes_at' => $closes_at,
                    'updated_at' => $now,
                ],
                ['id' => $id],
                ['%s', '%s', '%s', '%s', '%s', '%s'],
                ['%d']
            );
            return $id;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert(
            $table,
            [
                'community_id' => $community_id,
                'author_id' => $user_id,
                'title' => $title,
                'body' => $body,
                'status' => $status,
                'opens_at' => $opens_at,
                'closes_at' => $closes_at,
                'response_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s']
        );
        if (!$ok) {
            return new WP_Error('db', 'Could not save prompt.');
        }
        return (int) $wpdb->insert_id;
    }
}

if (!function_exists('hw_social_community_prompt_set_status')) {
    /**
     * @return true|WP_Error
     * @param mixed $community_id
     * @param mixed $prompt_id
     * @param mixed $status
     * @param mixed $user_id
     */
    function hw_social_community_prompt_set_status($community_id, $user_id, $prompt_id, $status) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        $prompt_id = absint($prompt_id);
        $status = sanitize_key((string) $status);
        if (!in_array($status, ['open', 'closed', 'archived'], true)) {
            return new WP_Error('invalid', 'Invalid prompt status.');
        }
        if (!hw_social_community_user_can($community_id, $user_id, 'manage_prompts')) {
            return new WP_Error('forbidden', 'Not allowed to manage prompts.');
        }
        $table = hw_social_v2_table('hw_community_prompts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row($wpdb->prepare("SELECT id FROM %i WHERE id = %d AND community_id = %d", $table, $prompt_id, $community_id), ARRAY_A);
        if (!$row) {
            return new WP_Error('missing', 'Prompt not found.');
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $table,
            ['status' => $status, 'updated_at' => current_time('mysql')],
            ['id' => $prompt_id],
            ['%s', '%s'],
            ['%d']
        );
        return true;
    }
}

if (!function_exists('hw_social_community_event_save')) {
    /**
     * @param array{id?:int,title:string,description?:string,location_url?:string,starts_at:string,ends_at?:string,status?:string} $args
     * @return int|WP_Error
     * @param mixed $community_id
     * @param mixed $user_id
     */
    function hw_social_community_event_save($community_id, $user_id, array $args) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if (!hw_social_community_user_can($community_id, $user_id, 'manage_events')) {
            return new WP_Error('forbidden', 'Not allowed to manage events.');
        }
        $title = sanitize_text_field((string) ($args['title'] ?? ''));
        if ($title === '' || mb_strlen($title) < 3) {
            return new WP_Error('title', 'Event title must be at least 3 characters.');
        }
        $starts_at = sanitize_text_field((string) ($args['starts_at'] ?? ''));
        if ($starts_at === '') {
            return new WP_Error('starts_at', 'Start time is required.');
        }
        $ends_at = !empty($args['ends_at']) ? sanitize_text_field((string) $args['ends_at']) : null;
        $status = sanitize_key((string) ($args['status'] ?? 'scheduled'));
        if (!in_array($status, ['scheduled', 'cancelled', 'ended'], true)) {
            $status = 'scheduled';
        }
        $now = current_time('mysql');
        $table = hw_social_v2_table('hw_community_events');
        $id = absint($args['id'] ?? 0);
        $payload = [
            'title' => $title,
            'description' => sanitize_textarea_field((string) ($args['description'] ?? '')),
            'location_url' => esc_url_raw((string) ($args['location_url'] ?? '')),
            'starts_at' => $starts_at,
            'ends_at' => $ends_at,
            'status' => $status,
            'updated_at' => $now,
        ];
        if ($id > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d AND community_id = %d", $table, $id, $community_id), ARRAY_A);
            if (!$existing) {
                return new WP_Error('missing', 'Event not found.');
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update($table, $payload, ['id' => $id], ['%s', '%s', '%s', '%s', '%s', '%s', '%s'], ['%d']);
            return $id;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert(
            $table,
            [
                'community_id' => $community_id,
                'author_id' => $user_id,
                'title' => $payload['title'],
                'description' => $payload['description'],
                'location_url' => $payload['location_url'],
                'starts_at' => $payload['starts_at'],
                'ends_at' => $payload['ends_at'],
                'status' => $payload['status'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );
        if (!$ok) {
            return new WP_Error('db', 'Could not save event.');
        }
        return (int) $wpdb->insert_id;
    }
}

if (!function_exists('hw_social_community_event_set_status')) {
    /**
     * @return true|WP_Error
     * @param mixed $community_id
     * @param mixed $event_id
     * @param mixed $status
     * @param mixed $user_id
     */
    function hw_social_community_event_set_status($community_id, $user_id, $event_id, $status) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        $event_id = absint($event_id);
        $status = sanitize_key((string) $status);
        if (!in_array($status, ['scheduled', 'cancelled', 'ended'], true)) {
            return new WP_Error('invalid', 'Invalid event status.');
        }
        if (!hw_social_community_user_can($community_id, $user_id, 'manage_events')) {
            return new WP_Error('forbidden', 'Not allowed to manage events.');
        }
        $table = hw_social_v2_table('hw_community_events');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row($wpdb->prepare("SELECT id FROM %i WHERE id = %d AND community_id = %d", $table, $event_id, $community_id), ARRAY_A);
        if (!$row) {
            return new WP_Error('missing', 'Event not found.');
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $table,
            ['status' => $status, 'updated_at' => current_time('mysql')],
            ['id' => $event_id],
            ['%s', '%s'],
            ['%d']
        );
        return true;
    }
}

if (!function_exists('hw_social_community_prompt_respond')) {
    /**
     * Member response → community post linked to prompt.
     *
     * @return int|WP_Error post id
     * @param mixed $body
     * @param mixed $community_id
     * @param mixed $prompt_id
     * @param mixed $user_id
     */
    function hw_social_community_prompt_respond($community_id, $user_id, $prompt_id, $body) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        $prompt_id = absint($prompt_id);
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return new WP_Error('forbidden', 'Join the community to respond.');
        }
        $table = hw_social_v2_table('hw_community_prompts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $prompt = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM %i WHERE id = %d AND community_id = %d LIMIT 1", $table, $prompt_id, $community_id),
            ARRAY_A
        );
        if (!$prompt || ($prompt['status'] ?? '') !== 'open') {
            return new WP_Error('closed', 'This prompt is not open for responses.');
        }
        if (!function_exists('hw_social_post_create')) {
            return new WP_Error('unavailable', 'Posts unavailable.');
        }
        $post_id = hw_social_post_create($user_id, [
            'body' => $body,
            'post_type' => 'prompt_response',
            'audience' => 'community',
            'community_id' => $community_id,
            'media' => [
                'prompt_id' => $prompt_id,
                'prompt_title' => (string) ($prompt['title'] ?? ''),
            ],
        ]);
        if (is_wp_error($post_id)) {
            return $post_id;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET response_count = response_count + 1, updated_at = %s WHERE id = %d",
                $table,
                current_time('mysql'),
                $prompt_id
            )
        );
        return (int) $post_id;
    }
}
