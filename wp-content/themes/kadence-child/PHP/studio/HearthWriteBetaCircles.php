<?php
/**
 * Persistent Beta Circles, Redline Note Resolution & Jobs Board Critique Packet Bridge:
 * - Named per-story beta circles + member roster + credit_opt_in toggle
 * - Watermarked /beta/{token}/ sharing to circle members with in-app beta_draft_shared notifications
 * - Safe ALTER TABLE redline columns on hw_beta_notes (note_kind, suggested_text, resolution_state)
 * - Unified redline + Jobs Board (beta_read / critique_packet) feedback reader
 * - Quiet Clay credit footer helper (.hw-beta-credits)
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

defined('HW_BETA_CIRCLES_DB_VERSION') || define('HW_BETA_CIRCLES_DB_VERSION', '1.0.0');
defined('HW_BETA_CIRCLE_MAX_MEMBERS') || define('HW_BETA_CIRCLE_MAX_MEMBERS', 50);

if (!function_exists('hw_beta_circles_table')) {
    function hw_beta_circles_table(string $suffix): string {
        if (function_exists('hw_table_name')) {
            return hw_table_name($suffix);
        }
        global $wpdb;
        return ((is_object($wpdb) && isset($wpdb->prefix)) ? (string) $wpdb->prefix : 'wp_') . $suffix;
    }
}

if (!function_exists('hw_beta_circles_now_mysql')) {
    function hw_beta_circles_now_mysql(): string {
        if (function_exists('hw_now_mysql')) {
            return (string) hw_now_mysql();
        }
        return function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('hw_beta_circles_table_ready')) {
    function hw_beta_circles_table_ready(string $suffix): bool {
        global $wpdb;
        if (!is_object($wpdb)) {
            return false;
        }
        $table = hw_beta_circles_table($suffix);
        return function_exists('hw_table_exists')
            ? (bool) hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
    }
}

if (!function_exists('hw_beta_circles_install')) {
    /** Installed via hw_schema_installers(); see HearthWriteSchema.php. */
    function hw_beta_circles_install(): void {
        if (get_option('hw_beta_circles_db_v', '') === HW_BETA_CIRCLES_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $circles_table = hw_beta_circles_table('hw_beta_circles');
        $members_table = hw_beta_circles_table('hw_beta_circle_members');

        dbDelta("CREATE TABLE {$circles_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            story_id BIGINT UNSIGNED NOT NULL,
            author_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            name VARCHAR(120) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_story (story_id),
            KEY idx_author (author_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$members_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            circle_id BIGINT UNSIGNED NOT NULL,
            story_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            credit_opt_in TINYINT(1) NOT NULL DEFAULT 0,
            added_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_circle_user (circle_id, user_id),
            KEY idx_story_credit (story_id, credit_opt_in),
            KEY idx_user (user_id)
        ) {$charset};");

        hw_beta_circles_ensure_redline_columns();
        update_option('hw_beta_circles_db_v', HW_BETA_CIRCLES_DB_VERSION, false);
    }
}

if (!function_exists('hw_beta_circles_ensure_redline_columns')) {
    /** @return list<string> Added column names. */
    function hw_beta_circles_ensure_redline_columns(): array {
        global $wpdb;
        if (!is_object($wpdb)) {
            return [];
        }
        $notes_table = hw_beta_circles_table('hw_beta_notes');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $notes_table)) !== $notes_table) {
            return [];
        }

        $columns = [
            'note_kind' => "ADD COLUMN note_kind VARCHAR(20) NOT NULL DEFAULT 'comment'",
            'suggested_text' => 'ADD COLUMN suggested_text TEXT NULL',
            'resolution_state' => "ADD COLUMN resolution_state VARCHAR(20) NOT NULL DEFAULT 'open'",
        ];
        $added = [];
        foreach ($columns as $col => $alter_clause) {
            if (empty($wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $notes_table, $col)))) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- static allowlisted DDL on prefix-owned table.
                $wpdb->query("ALTER TABLE {$notes_table} {$alter_clause}");
                $added[] = $col;
            }
        }
        return $added;
    }
}

if (!function_exists('hw_beta_circle_user_can_manage_story')) {
    function hw_beta_circle_user_can_manage_story(int $story_id, int $user_id = 0): bool {
        $story_id = absint($story_id);
        $user_id = $user_id > 0 ? absint($user_id) : (function_exists('get_current_user_id') ? absint(get_current_user_id()) : 0);
        if ($story_id <= 0 || $user_id <= 0) {
            return false;
        }
        if (function_exists('hw_story_user_can')) {
            return (bool) hw_story_user_can($story_id, $user_id, 'edit_drafts');
        }
        if (function_exists('hw_story_user_can_edit_drafts') && hw_story_user_can_edit_drafts($story_id, $user_id)) {
            return true;
        }
        $post = function_exists('get_post') ? get_post($story_id) : null;
        if (!$post || !isset($post->post_type) || (string) $post->post_type !== 'story') {
            return false;
        }
        return ((int) ($post->post_author ?? 0) === $user_id) || (function_exists('user_can') && (bool) user_can($user_id, 'edit_others_posts'));
    }
}

if (!function_exists('hw_beta_circle_resolve_user_id')) {
    /** @param mixed $identifier */
    function hw_beta_circle_resolve_user_id($identifier): int {
        if (is_int($identifier) || (is_string($identifier) && ctype_digit(trim($identifier)))) {
            $uid = absint($identifier);
            if ($uid <= 0) {
                return 0;
            }
            if (function_exists('get_user_by')) {
                $u = get_user_by('id', $uid);
                return ($u && isset($u->ID)) ? absint($u->ID) : 0;
            }
            return $uid;
        }
        $login = sanitize_text_field((string) $identifier);
        if ($login === '' || !function_exists('get_user_by')) {
            return 0;
        }
        $u = get_user_by('login', $login) ?: get_user_by('slug', sanitize_title($login));
        return ($u && isset($u->ID)) ? absint($u->ID) : 0;
    }
}

if (!function_exists('hw_beta_circle_list_members')) {
    /** @return list<array<string,mixed>> */
    function hw_beta_circle_list_members(int $circle_id): array {
        $circle_id = absint($circle_id);
        if ($circle_id <= 0 || !hw_beta_circles_table_ready('hw_beta_circle_members')) {
            return [];
        }
        global $wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            'SELECT id, circle_id, story_id, user_id, credit_opt_in, added_at FROM %i WHERE circle_id = %d ORDER BY added_at ASC, id ASC LIMIT %d',
            hw_beta_circles_table('hw_beta_circle_members'),
            $circle_id,
            HW_BETA_CIRCLE_MAX_MEMBERS
        ), ARRAY_A);

        $out = [];
        foreach ($rows as $row) {
            $uid = absint($row['user_id'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $u = function_exists('get_userdata') ? get_userdata($uid) : null;
            $out[] = [
                'id' => absint($row['id'] ?? 0),
                'user_id' => $uid,
                'user_login' => ($u && isset($u->user_login)) ? (string) $u->user_login : '',
                'display_name' => ($u && isset($u->display_name)) ? (string) $u->display_name : ('User #' . $uid),
                'credit_opt_in' => !empty($row['credit_opt_in']),
                'added_at' => (string) ($row['added_at'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_beta_circle_save_data')) {
    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>|WP_Error
     */
    function hw_beta_circle_save_data(int $actor_id, int $story_id, array $payload) {
        $actor_id = absint($actor_id);
        $story_id = absint($story_id);
        if (!hw_beta_circle_user_can_manage_story($story_id, $actor_id)) {
            return new WP_Error('forbidden', __('You do not have permission to manage beta circles for this story.', 'default'), ['status' => 403]);
        }
        if (!hw_beta_circles_table_ready('hw_beta_circles') || !hw_beta_circles_table_ready('hw_beta_circle_members')) {
            return new WP_Error('storage_unavailable', __('Beta circles storage is not ready yet.', 'default'), ['status' => 503]);
        }

        global $wpdb;
        $circles_table = hw_beta_circles_table('hw_beta_circles');
        $members_table = hw_beta_circles_table('hw_beta_circle_members');
        $circle_id = absint($payload['circle_id'] ?? 0);
        $raw_name = sanitize_text_field((string) ($payload['name'] ?? ''));
        $name = function_exists('mb_substr') ? (string) mb_substr(trim($raw_name), 0, 120, 'UTF-8') : substr(trim($raw_name), 0, 120);
        $name = $name !== '' ? $name : __('Beta Circle', 'default');
        $now = hw_beta_circles_now_mysql();

        if ($circle_id > 0) {
            $existing = $wpdb->get_row($wpdb->prepare('SELECT id FROM %i WHERE id = %d AND story_id = %d LIMIT 1', $circles_table, $circle_id, $story_id), ARRAY_A);
            if (!is_array($existing)) {
                return new WP_Error('not_found', __('Beta circle not found for this story.', 'default'), ['status' => 404]);
            }
            $wpdb->update($circles_table, ['name' => $name, 'updated_at' => $now], ['id' => $circle_id], ['%s', '%s'], ['%d']);
        } else {
            $ok = $wpdb->insert(
                $circles_table,
                ['story_id' => $story_id, 'author_id' => $actor_id, 'name' => $name, 'created_at' => $now, 'updated_at' => $now],
                ['%d', '%d', '%s', '%s', '%s']
            );
            if ($ok === false) {
                return new WP_Error('db_error', __('Could not create beta circle.', 'default'), ['status' => 500]);
            }
            $circle_id = (int) $wpdb->insert_id;
        }

        foreach ((array) ($payload['remove_user_ids'] ?? []) as $rem_raw) {
            $rem_uid = absint($rem_raw);
            if ($rem_uid > 0) {
                $wpdb->delete($members_table, ['circle_id' => $circle_id, 'user_id' => $rem_uid], ['%d', '%d']);
            }
        }

        $incoming = is_array($payload['add_members'] ?? null)
            ? $payload['add_members']
            : (is_array($payload['members'] ?? null) ? $payload['members'] : []);
        $processed = 0;
        foreach ($incoming as $entry) {
            if ($processed >= HW_BETA_CIRCLE_MAX_MEMBERS) {
                break;
            }
            $ident = is_array($entry) ? ($entry['user_id'] ?? ($entry['login'] ?? ($entry['user_login'] ?? ''))) : $entry;
            $credit = (is_array($entry) && !empty($entry['credit_opt_in'])) ? 1 : 0;
            $member_uid = hw_beta_circle_resolve_user_id($ident);
            if ($member_uid <= 0) {
                continue;
            }
            $processed++;
            $existing_id = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE circle_id = %d AND user_id = %d LIMIT 1', $members_table, $circle_id, $member_uid));
            if ($existing_id) {
                $wpdb->update($members_table, ['credit_opt_in' => $credit], ['id' => (int) $existing_id], ['%d'], ['%d']);
            } else {
                $wpdb->insert($members_table, ['circle_id' => $circle_id, 'story_id' => $story_id, 'user_id' => $member_uid, 'credit_opt_in' => $credit, 'added_at' => $now], ['%d', '%d', '%d', '%d', '%s']);
            }
        }

        if (!empty($payload['toggle_user_id'])) {
            $toggle_uid = absint($payload['toggle_user_id']);
            if ($toggle_uid > 0) {
                $wpdb->update($members_table, ['credit_opt_in' => !empty($payload['credit_opt_in']) ? 1 : 0], ['circle_id' => $circle_id, 'user_id' => $toggle_uid], ['%d'], ['%d', '%d']);
            }
        }

        return ['circle_id' => $circle_id, 'story_id' => $story_id, 'name' => $name, 'updated_at' => $now, 'members' => hw_beta_circle_list_members($circle_id)];
    }
}

if (!function_exists('hw_beta_circle_share_chapter')) {
    /**
     * @param array<string,mixed> $opts
     * @return array<string,mixed>|WP_Error
     */
    function hw_beta_circle_share_chapter(int $actor_id, int $circle_id, int $story_id, int $chapter_id, array $opts = []) {
        $actor_id = absint($actor_id);
        $circle_id = absint($circle_id);
        $story_id = absint($story_id);
        $chapter_id = absint($chapter_id);

        if (!hw_beta_circle_user_can_manage_story($story_id, $actor_id)) {
            return new WP_Error('forbidden', __('You do not have permission to share drafts for this story.', 'default'), ['status' => 403]);
        }
        $chapter = function_exists('get_post') ? get_post($chapter_id) : null;
        $ch_story = ($chapter_id > 0 && function_exists('get_post_meta')) ? (int) get_post_meta($chapter_id, 'story', true) : 0;
        if (!$chapter || (string) ($chapter->post_type ?? '') !== 'chapter' || $ch_story !== $story_id) {
            return new WP_Error('invalid_chapter', __('Invalid chapter for this story.', 'default'), ['status' => 400]);
        }
        if (!hw_beta_circles_table_ready('hw_beta_circles')) {
            return new WP_Error('storage_unavailable', __('Beta circles storage is not ready yet.', 'default'), ['status' => 503]);
        }

        global $wpdb;
        $circle = $wpdb->get_row($wpdb->prepare('SELECT id, story_id, name FROM %i WHERE id = %d AND story_id = %d LIMIT 1', hw_beta_circles_table('hw_beta_circles'), $circle_id, $story_id), ARRAY_A);
        if (!is_array($circle)) {
            return new WP_Error('not_found', __('Beta circle not found.', 'default'), ['status' => 404]);
        }

        $members = hw_beta_circle_list_members($circle_id);
        if ($members === []) {
            return new WP_Error('empty_circle', __('Add at least one beta reader to this circle before sharing.', 'default'), ['status' => 400]);
        }
        if (!function_exists('hw_beta_link_create') && is_readable(__DIR__ . '/HearthWriteBetaPreview.php')) {
            require_once __DIR__ . '/HearthWriteBetaPreview.php';
        }
        if (!function_exists('hw_beta_link_create')) {
            return new WP_Error('preview_unavailable', __('Beta preview link generator is unavailable.', 'default'), ['status' => 503]);
        }

        $expires_days = max(1, min(30, (int) ($opts['expires_days'] ?? 14)));
        $circle_name = (string) ($circle['name'] ?? __('Beta Circle', 'default'));
        $story_title = function_exists('get_the_title') ? (string) get_the_title($story_id) : '';
        $chapter_title = function_exists('get_the_title') ? (string) get_the_title($chapter_id) : '';

        $shares = [];
        foreach ($members as $member) {
            $member_uid = absint($member['user_id'] ?? 0);
            if ($member_uid <= 0) {
                continue;
            }
            $link = hw_beta_link_create($actor_id, $story_id, $chapter_id, [
                'label' => $circle_name . ' · ' . (string) ($member['display_name'] ?? ('Reader #' . $member_uid)),
                'allow_notes' => true,
                'expires_days' => $expires_days,
            ]);
            if (is_wp_error($link) || !is_array($link)) {
                continue;
            }
            $beta_url = (string) ($link['url'] ?? '');
            if (function_exists('hw_notifications_insert')) {
                hw_notifications_insert('user_' . $member_uid, 'beta_draft_shared', $story_id, $chapter_id, [
                    'circle_id' => $circle_id,
                    'circle_name' => $circle_name,
                    'story_id' => $story_id,
                    'chapter_id' => $chapter_id,
                    'story_title' => $story_title,
                    'chapter_title' => $chapter_title,
                    'beta_url' => $beta_url,
                ]);
            }
            $shares[] = ['user_id' => $member_uid, 'display_name' => (string) ($member['display_name'] ?? ''), 'link_id' => absint($link['id'] ?? 0), 'url' => $beta_url, 'expires_at' => $link['expires_at'] ?? null];
        }

        return ['circle_id' => $circle_id, 'story_id' => $story_id, 'chapter_id' => $chapter_id, 'shared_count' => count($shares), 'shares' => $shares];
    }
}

if (!function_exists('hw_beta_redline_list_for_chapter')) {
    /** @return array<string,mixed>|WP_Error */
    function hw_beta_redline_list_for_chapter(int $actor_id, int $story_id, int $chapter_id = 0) {
        $actor_id = absint($actor_id);
        $story_id = absint($story_id);
        $chapter_id = absint($chapter_id);
        if (!hw_beta_circle_user_can_manage_story($story_id, $actor_id)) {
            return new WP_Error('forbidden', __('You do not have permission to view redlines for this story.', 'default'), ['status' => 403]);
        }

        global $wpdb;
        $notes = [];
        $counts = ['open' => 0, 'accepted' => 0, 'dismissed' => 0, 'packets' => 0];

        if (hw_beta_circles_table_ready('hw_beta_notes')) {
            $notes_table = hw_beta_circles_table('hw_beta_notes');
            $rows = $chapter_id > 0
                ? (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE story_id = %d AND chapter_id = %d ORDER BY paragraph_index ASC, created_at DESC LIMIT 200', $notes_table, $story_id, $chapter_id), ARRAY_A)
                : (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE story_id = %d ORDER BY chapter_id ASC, paragraph_index ASC, created_at DESC LIMIT 200', $notes_table, $story_id), ARRAY_A);

            foreach ($rows as $r) {
                $res_state = sanitize_key((string) ($r['resolution_state'] ?? 'open'));
                $res_state = in_array($res_state, ['open', 'accepted', 'dismissed'], true) ? $res_state : 'open';
                $note_kind = sanitize_key((string) ($r['note_kind'] ?? 'comment'));
                $note_kind = in_array($note_kind, ['comment', 'redline', 'suggestion'], true) ? $note_kind : 'comment';
                $counts[$res_state]++;
                $notes[] = [
                    'id' => absint($r['id'] ?? 0),
                    'link_id' => absint($r['link_id'] ?? 0),
                    'story_id' => absint($r['story_id'] ?? 0),
                    'chapter_id' => absint($r['chapter_id'] ?? 0),
                    'paragraph_index' => (int) ($r['paragraph_index'] ?? -1),
                    'paragraph_quote' => (string) ($r['paragraph_quote'] ?? ''),
                    'reviewer_user_id' => absint($r['reviewer_user_id'] ?? 0),
                    'reviewer_name' => (string) ($r['reviewer_name'] ?? ''),
                    'note_text' => (string) ($r['note_text'] ?? ''),
                    'note_kind' => $note_kind,
                    'suggested_text' => (isset($r['suggested_text']) && $r['suggested_text'] !== null) ? (string) $r['suggested_text'] : null,
                    'resolution_state' => $res_state,
                    'status' => (string) ($r['status'] ?? 'open'),
                    'created_at' => (string) ($r['created_at'] ?? ''),
                    'resolved_at' => !empty($r['resolved_at']) ? (string) $r['resolved_at'] : null,
                ];
            }
        }

        $job_packets = [];
        if (hw_beta_circles_table_ready('hw_callings') && hw_beta_circles_table_ready('hw_calling_claims')) {
            $claims_tbl = hw_beta_circles_table('hw_calling_claims');
            $callings_tbl = hw_beta_circles_table('hw_callings');
            $packet_rows = $chapter_id > 0
                ? (array) $wpdb->get_results($wpdb->prepare(
                    "SELECT cl.id AS claim_id, cl.calling_id, cl.claimer_id, cl.status AS claim_status, cl.evidence_json, cl.settled_at, cl.updated_at, c.template_key, c.title, c.story_id, c.chapter_id
                     FROM %i cl INNER JOIN %i c ON c.id = cl.calling_id
                     WHERE c.story_id = %d AND (c.chapter_id = %d OR c.chapter_id = 0)
                       AND c.template_key IN ('beta_read', 'critique_packet')
                       AND cl.status IN ('submitted', 'pending_settle', 'settled', 'accepted')
                     ORDER BY cl.updated_at DESC LIMIT 50",
                    $claims_tbl,
                    $callings_tbl,
                    $story_id,
                    $chapter_id
                ), ARRAY_A)
                : (array) $wpdb->get_results($wpdb->prepare(
                    "SELECT cl.id AS claim_id, cl.calling_id, cl.claimer_id, cl.status AS claim_status, cl.evidence_json, cl.settled_at, cl.updated_at, c.template_key, c.title, c.story_id, c.chapter_id
                     FROM %i cl INNER JOIN %i c ON c.id = cl.calling_id
                     WHERE c.story_id = %d AND c.template_key IN ('beta_read', 'critique_packet')
                       AND cl.status IN ('submitted', 'pending_settle', 'settled', 'accepted')
                     ORDER BY cl.updated_at DESC LIMIT 50",
                    $claims_tbl,
                    $callings_tbl,
                    $story_id
                ), ARRAY_A);

            foreach ($packet_rows as $pr) {
                $evidence = json_decode((string) ($pr['evidence_json'] ?? ''), true);
                $claimer_id = absint($pr['claimer_id'] ?? 0);
                $u = ($claimer_id > 0 && function_exists('get_userdata')) ? get_userdata($claimer_id) : null;
                $job_packets[] = [
                    'claim_id' => absint($pr['claim_id'] ?? 0),
                    'calling_id' => absint($pr['calling_id'] ?? 0),
                    'template_key' => sanitize_key((string) ($pr['template_key'] ?? '')),
                    'title' => (string) ($pr['title'] ?? ''),
                    'story_id' => absint($pr['story_id'] ?? 0),
                    'chapter_id' => absint($pr['chapter_id'] ?? 0),
                    'claimer_id' => $claimer_id,
                    'claimer_name' => ($u && isset($u->display_name)) ? (string) $u->display_name : ('Reader #' . $claimer_id),
                    'status' => sanitize_key((string) ($pr['claim_status'] ?? '')),
                    'summary_text' => is_array($evidence) ? (string) ($evidence['text'] ?? '') : '',
                    'settled_at' => !empty($pr['settled_at']) ? (string) $pr['settled_at'] : null,
                    'updated_at' => (string) ($pr['updated_at'] ?? ''),
                ];
            }
        }
        $counts['packets'] = count($job_packets);

        return ['story_id' => $story_id, 'chapter_id' => $chapter_id, 'notes' => $notes, 'job_packets' => $job_packets, 'counts' => $counts];
    }
}

if (!function_exists('hw_beta_note_resolve_redline_state')) {
    /** @return array<string,mixed>|WP_Error */
    function hw_beta_note_resolve_redline_state(int $actor_id, int $note_id, string $resolution_state) {
        $actor_id = absint($actor_id);
        $note_id = absint($note_id);
        $resolution_state = sanitize_key($resolution_state);
        if ($note_id <= 0 || !in_array($resolution_state, ['accepted', 'dismissed'], true)) {
            return new WP_Error('invalid_state', __('Resolution state must be accepted or dismissed.', 'default'), ['status' => 400]);
        }
        if (!hw_beta_circles_table_ready('hw_beta_notes')) {
            return new WP_Error('storage_unavailable', __('Beta notes storage is not ready yet.', 'default'), ['status' => 503]);
        }

        global $wpdb;
        $notes_table = hw_beta_circles_table('hw_beta_notes');
        $row = $wpdb->get_row($wpdb->prepare('SELECT id, story_id, chapter_id FROM %i WHERE id = %d LIMIT 1', $notes_table, $note_id), ARRAY_A);
        if (!is_array($row)) {
            return new WP_Error('not_found', __('Beta note not found.', 'default'), ['status' => 404]);
        }
        $story_id = absint($row['story_id'] ?? 0);
        if (!hw_beta_circle_user_can_manage_story($story_id, $actor_id)) {
            return new WP_Error('forbidden', __('You do not have permission to resolve redlines for this story.', 'default'), ['status' => 403]);
        }

        $now = hw_beta_circles_now_mysql();
        $wpdb->update($notes_table, ['resolution_state' => $resolution_state, 'status' => 'resolved', 'resolved_at' => $now], ['id' => $note_id], ['%s', '%s', '%s'], ['%d']);
        return ['id' => $note_id, 'story_id' => $story_id, 'chapter_id' => absint($row['chapter_id'] ?? 0), 'resolution_state' => $resolution_state, 'status' => 'resolved', 'resolved_at' => $now];
    }
}

if (!function_exists('hw_beta_circle_credit_footer_html')) {
    /** Quiet Clay credit line of credit_opt_in = 1 beta readers (omitted when empty). */
    function hw_beta_circle_credit_footer_html(int $story_id): string {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !hw_beta_circles_table_ready('hw_beta_circle_members')) {
            return '';
        }

        global $wpdb;
        $user_ids = (array) $wpdb->get_col($wpdb->prepare(
            'SELECT DISTINCT user_id FROM %i WHERE story_id = %d AND credit_opt_in = 1 ORDER BY added_at ASC LIMIT 25',
            hw_beta_circles_table('hw_beta_circle_members'),
            $story_id
        ));
        if ($user_ids === []) {
            return '';
        }

        $names = [];
        foreach ($user_ids as $uid_raw) {
            $uid = absint($uid_raw);
            if ($uid <= 0) {
                continue;
            }
            $name = '';
            if (function_exists('get_userdata')) {
                $u = get_userdata($uid);
                $name = ($u && !empty($u->display_name)) ? trim((string) $u->display_name) : '';
            } elseif (function_exists('get_the_author_meta')) {
                $name = trim((string) get_the_author_meta('display_name', $uid));
            }
            if ($name !== '') {
                $names[] = esc_html($name);
            }
        }
        if ($names === []) {
            return '';
        }

        return '<footer class="hw-beta-credits" aria-label="' . esc_attr__('Beta reader credits', 'default') . '">'
            . '<span class="hw-beta-credits__label">' . esc_html__('Beta read by', 'default') . '</span> '
            . '<span class="hw-beta-credits__names">' . implode(', ', $names) . '</span></footer>';
    }
}

if (!function_exists('hw_beta_circles_send_json_result')) {
    /** @param array<string,mixed>|WP_Error $res */
    function hw_beta_circles_send_json_result($res): void {
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            wp_send_json_error(['code' => $res->get_error_code(), 'message' => $res->get_error_message()], (is_array($data) && isset($data['status'])) ? (int) $data['status'] : 400);
        }
        wp_send_json_success($res);
    }
}

if (!function_exists('hw_ajax_beta_circle_save')) {
    function hw_ajax_beta_circle_save(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please log in to continue.', 'default')], 401);
        }
        $story_id = isset($_POST['story_id']) ? absint(wp_unslash($_POST['story_id'])) : 0;
        $payload = [
            'circle_id' => isset($_POST['circle_id']) ? absint(wp_unslash($_POST['circle_id'])) : 0,
            'name' => isset($_POST['name']) ? sanitize_text_field(wp_unslash((string) $_POST['name'])) : '',
        ];
        foreach (['members', 'add_members', 'remove_user_ids'] as $arr_key) {
            if (isset($_POST[$arr_key])) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON or nested array sanitized per-field inside hw_beta_circle_save_data().
                $raw = wp_unslash($_POST[$arr_key]);
                $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
                if (is_array($decoded)) {
                    $payload[$arr_key] = $decoded;
                }
            }
        }
        if (isset($_POST['toggle_user_id'])) {
            $payload['toggle_user_id'] = absint(wp_unslash($_POST['toggle_user_id']));
            $payload['credit_opt_in'] = !empty($_POST['credit_opt_in']);
        }
        hw_beta_circles_send_json_result(hw_beta_circle_save_data($uid, $story_id, $payload));
    }
}

if (!function_exists('hw_ajax_beta_circle_share')) {
    function hw_ajax_beta_circle_share(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please log in to continue.', 'default')], 401);
        }
        hw_beta_circles_send_json_result(hw_beta_circle_share_chapter(
            $uid,
            isset($_POST['circle_id']) ? absint(wp_unslash($_POST['circle_id'])) : 0,
            isset($_POST['story_id']) ? absint(wp_unslash($_POST['story_id'])) : 0,
            isset($_POST['chapter_id']) ? absint(wp_unslash($_POST['chapter_id'])) : 0,
            ['expires_days' => isset($_POST['expires_days']) ? absint(wp_unslash($_POST['expires_days'])) : 14]
        ));
    }
}

if (!function_exists('hw_ajax_beta_redline_list')) {
    function hw_ajax_beta_redline_list(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please log in to continue.', 'default')], 401);
        }
        hw_beta_circles_send_json_result(hw_beta_redline_list_for_chapter(
            $uid,
            isset($_REQUEST['story_id']) ? absint(wp_unslash($_REQUEST['story_id'])) : 0,
            isset($_REQUEST['chapter_id']) ? absint(wp_unslash($_REQUEST['chapter_id'])) : 0
        ));
    }
}

if (!function_exists('hw_ajax_beta_note_resolve_redline')) {
    function hw_ajax_beta_note_resolve_redline(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please log in to continue.', 'default')], 401);
        }
        hw_beta_circles_send_json_result(hw_beta_note_resolve_redline_state(
            $uid,
            isset($_POST['note_id']) ? absint(wp_unslash($_POST['note_id'])) : 0,
            isset($_POST['resolution_state']) ? sanitize_key(wp_unslash((string) $_POST['resolution_state'])) : ''
        ));
    }
}

if (function_exists('add_action')) {
    add_action('wp_ajax_hw_beta_circle_save', 'hw_ajax_beta_circle_save');
    add_action('wp_ajax_hw_beta_circle_share', 'hw_ajax_beta_circle_share');
    add_action('wp_ajax_hw_beta_redline_list', 'hw_ajax_beta_redline_list');
    add_action('wp_ajax_hw_beta_note_resolve_redline', 'hw_ajax_beta_note_resolve_redline');
}
