<?php
/**
 * Dark-Launched Communities v2: Reading Clubs & Spoiler-Veiled Checkpoint Buddy Reads.
 *
 * All AJAX handlers fail closed with HTTP 404 (`feature_disabled`) unless
 * `hw_communities_v2_expansion_enabled()` returns true.
 * Tables (Schema v29): hw_community_reading_clubs, hw_community_club_checkpoints.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

defined('HW_SOCIAL_READING_CLUBS_DB_VERSION') || define('HW_SOCIAL_READING_CLUBS_DB_VERSION', '1.0.0');

if (!function_exists('hw_social_reading_clubs_table')) {
    function hw_social_reading_clubs_table(string $suffix): string {
        if (function_exists('hw_social_v2_table')) return (string) hw_social_v2_table($suffix);
        if (function_exists('hw_table_name')) return (string) hw_table_name($suffix);
        global $wpdb;
        $prefix = (isset($wpdb) && is_object($wpdb) && isset($wpdb->prefix)) ? (string) $wpdb->prefix : 'wp_';
        return $prefix . ltrim($suffix, '_');
    }
}

if (!function_exists('hw_social_reading_clubs_table_exists')) {
    function hw_social_reading_clubs_table_exists(string $table): bool {
        if ($table === '') return false;
        if (function_exists('hw_table_exists')) return (bool) hw_table_exists($table);
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return false;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }
}

if (!function_exists('hw_social_reading_clubs_now_mysql')) {
    function hw_social_reading_clubs_now_mysql(): string {
        if (function_exists('hw_now_mysql')) return (string) hw_now_mysql();
        return function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('hw_social_reading_clubs_feature_enabled')) {
    function hw_social_reading_clubs_feature_enabled(): bool {
        if (!function_exists('hw_communities_v2_expansion_enabled')) {
            $react = __DIR__ . '/HearthWriteSocialReact.php';
            if (is_readable($react)) require_once $react;
        }
        return function_exists('hw_communities_v2_expansion_enabled') && hw_communities_v2_expansion_enabled();
    }
}

if (!function_exists('hw_social_reading_clubs_ensure_social_core')) {
    function hw_social_reading_clubs_ensure_social_core(): void {
        if (!function_exists('hw_social_community_user_can')) {
            $core = __DIR__ . '/HearthWriteSocialCore.php';
            if (is_readable($core)) require_once $core;
        }
    }
}

if (!function_exists('hw_social_reading_clubs_install')) {
    /** Installed via hw_schema_installers() and migration 0029. */
    function hw_social_reading_clubs_install(): void {
        if ((string) get_option('hw_social_reading_clubs_db_v', '') === HW_SOCIAL_READING_CLUBS_DB_VERSION) return;
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $clubs = hw_social_reading_clubs_table('hw_community_reading_clubs');
        $checkpoints = hw_social_reading_clubs_table('hw_community_club_checkpoints');

        dbDelta("CREATE TABLE {$clubs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            community_id BIGINT UNSIGNED NOT NULL,
            story_id BIGINT UNSIGNED NOT NULL,
            creator_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            title VARCHAR(191) NOT NULL,
            description TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            starts_at DATETIME NULL,
            ends_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_community_status (community_id, status),
            KEY idx_story_id (story_id),
            KEY idx_community_created (community_id, created_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$checkpoints} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            club_id BIGINT UNSIGNED NOT NULL,
            community_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(191) NOT NULL,
            prompt_body TEXT NULL,
            target_chapter_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            target_chapter_num INT UNSIGNED NOT NULL DEFAULT 0,
            discussion_post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            sort_order INT UNSIGNED NOT NULL DEFAULT 0,
            opens_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_club_order (club_id, sort_order, target_chapter_num),
            KEY idx_community_club (community_id, club_id)
        ) {$charset};");

        update_option('hw_social_reading_clubs_db_v', HW_SOCIAL_READING_CLUBS_DB_VERSION, false);
    }
}

if (!function_exists('hw_social_club_reader_key')) {
    function hw_social_club_reader_key(int $user_id = 0, string $reader_key = ''): string {
        $reader_key = trim($reader_key);
        if ($reader_key !== '') return sanitize_text_field($reader_key);
        if ($user_id > 0) return 'user_' . $user_id;
        if (function_exists('hw_current_user_or_guest_key')) return sanitize_text_field((string) hw_current_user_or_guest_key());
        if (function_exists('is_user_logged_in') && is_user_logged_in() && function_exists('get_current_user_id')) {
            $uid = (int) get_current_user_id();
            return $uid > 0 ? ('user_' . $uid) : '';
        }
        return '';
    }
}

if (!function_exists('hw_social_club_published_chapter_orders')) {
    /** @return array<int,int> Published chapter_id => 1-based ordinal chapter number. */
    function hw_social_club_published_chapter_orders(int $story_id): array {
        if ($story_id <= 0) return [];
        $map = [];
        $ord = 0;
        if (function_exists('hw_story_get_chapter_meta_rows')) {
            foreach ((array) hw_story_get_chapter_meta_rows($story_id) as $row) {
                $cid = absint($row['ID'] ?? 0);
                if ($cid > 0) $map[$cid] = ++$ord;
            }
            return $map;
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || empty($wpdb->posts) || empty($wpdb->postmeta)) return [];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $ids = (array) $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'story' AND pm.meta_value = %s
             WHERE p.post_type = 'chapter' AND p.post_status = 'publish' AND p.post_password = ''
             ORDER BY p.menu_order ASC, p.post_date ASC, p.ID ASC",
            (string) $story_id
        ));
        foreach ($ids as $cid) {
            $cid = absint($cid);
            if ($cid > 0) $map[$cid] = ++$ord;
        }
        return $map;
    }
}

if (!function_exists('hw_social_club_reader_progress')) {
    /** @return array{completed_chapter_ids:list<int>,max_chapter_num:int,chapter_orders:array<int,int>} */
    function hw_social_club_reader_progress(int $story_id, int $user_id = 0, string $reader_key = ''): array {
        $story_id = absint($story_id);
        $orders = hw_social_club_published_chapter_orders($story_id);
        $rk = hw_social_club_reader_key($user_id, $reader_key);
        if ($story_id <= 0 || $rk === '') {
            return ['completed_chapter_ids' => [], 'max_chapter_num' => 0, 'chapter_orders' => $orders];
        }

        $ids = [];
        if (function_exists('hw_get_reader_completed_chapter_ids')) {
            $ids = array_merge($ids, array_map('absint', (array) hw_get_reader_completed_chapter_ids($story_id, $rk)));
        }

        global $wpdb;
        if (isset($wpdb) && is_object($wpdb)) {
            $marks_tbl = function_exists('hw_tracking_table') ? (string) hw_tracking_table('hw_tracking_marks') : hw_social_reading_clubs_table('hw_tracking_marks');
            if (hw_social_reading_clubs_table_exists($marks_tbl)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $from_marks = (array) $wpdb->get_col($wpdb->prepare(
                    'SELECT DISTINCT chapter_id FROM %i WHERE story_id = %d AND reader_key = %s AND mark_type = %s AND chapter_id > 0',
                    $marks_tbl, $story_id, $rk, 'hw_chapter_completed_reader_keys'
                ));
                $ids = array_merge($ids, array_map('absint', $from_marks));
            }
            $state_tbl = function_exists('hw_tracking_table') ? (string) hw_tracking_table('hw_tracking_state') : hw_social_reading_clubs_table('hw_tracking_state');
            if (hw_social_reading_clubs_table_exists($state_tbl)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $from_state = (array) $wpdb->get_col($wpdb->prepare(
                    'SELECT DISTINCT chapter_id FROM %i WHERE story_id = %d AND reader_key = %s AND completed = 1 AND chapter_id > 0',
                    $state_tbl, $story_id, $rk
                ));
                $ids = array_merge($ids, array_map('absint', $from_state));
            }
        }

        $completed = array_values(array_unique(array_filter($ids)));
        $max_num = 0;
        foreach ($completed as $cid) {
            if (isset($orders[$cid])) $max_num = max($max_num, (int) $orders[$cid]);
        }
        if ($max_num === 0 && $orders === [] && $completed !== []) {
            $max_num = count($completed);
        }
        return ['completed_chapter_ids' => $completed, 'max_chapter_num' => $max_num, 'chapter_orders' => $orders];
    }
}

if (!function_exists('hw_social_club_checkpoint_is_unlocked')) {
    /**
     * Pure spoiler-veil evaluator for a single reading-club checkpoint.
     *
     * @param array<string,mixed> $checkpoint
     * @param list<int>           $completed_ids
     * @param array<int,int>      $chapter_orders
     */
    function hw_social_club_checkpoint_is_unlocked(array $checkpoint, array $completed_ids, int $max_chapter_num, array $chapter_orders = []): bool {
        $target_id = absint($checkpoint['target_chapter_id'] ?? 0);
        $target_num = absint($checkpoint['target_chapter_num'] ?? 0);
        if ($target_id <= 0 && $target_num <= 0) return true;
        if ($target_id > 0 && in_array($target_id, $completed_ids, true)) return true;
        if ($target_num <= 0 && $target_id > 0 && isset($chapter_orders[$target_id])) {
            $target_num = (int) $chapter_orders[$target_id];
        }
        return $target_num > 0 && $max_chapter_num >= $target_num;
    }
}

if (!function_exists('hw_social_club_checkpoint_dto')) {
    /**
     * @param array<string,mixed> $row
     * @param list<int>           $completed_ids
     * @param array<int,int>      $chapter_orders
     * @return array<string,mixed>
     */
    function hw_social_club_checkpoint_dto(array $row, array $completed_ids = [], int $max_chapter_num = 0, array $chapter_orders = []): array {
        return [
            'id' => absint($row['id'] ?? 0),
            'club_id' => absint($row['club_id'] ?? 0),
            'community_id' => absint($row['community_id'] ?? 0),
            'title' => (string) ($row['title'] ?? ''),
            'prompt_body' => (string) ($row['prompt_body'] ?? ''),
            'target_chapter_id' => absint($row['target_chapter_id'] ?? 0),
            'target_chapter_num' => absint($row['target_chapter_num'] ?? 0),
            'discussion_post_id' => absint($row['discussion_post_id'] ?? 0),
            'sort_order' => absint($row['sort_order'] ?? 0),
            'opens_at' => $row['opens_at'] ?? null,
            'unlocked_by_progress' => hw_social_club_checkpoint_is_unlocked($row, $completed_ids, $max_chapter_num, $chapter_orders),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_social_reading_club_dto')) {
    /**
     * @param array<string,mixed>       $row
     * @param list<array<string,mixed>> $checkpoints
     * @return array<string,mixed>
     */
    function hw_social_reading_club_dto(array $row, array $checkpoints = []): array {
        $story_id = absint($row['story_id'] ?? 0);
        return [
            'id' => absint($row['id'] ?? 0),
            'community_id' => absint($row['community_id'] ?? 0),
            'story_id' => $story_id,
            'story_title' => ($story_id > 0 && function_exists('get_the_title')) ? (string) get_the_title($story_id) : '',
            'story_url' => ($story_id > 0 && function_exists('get_permalink')) ? (string) get_permalink($story_id) : '',
            'creator_id' => absint($row['creator_id'] ?? 0),
            'title' => (string) ($row['title'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'status' => (string) ($row['status'] ?? 'active'),
            'starts_at' => $row['starts_at'] ?? null,
            'ends_at' => $row['ends_at'] ?? null,
            'checkpoints' => $checkpoints,
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_social_reading_clubs_list')) {
    /** @return list<array<string,mixed>> */
    function hw_social_reading_clubs_list(int $community_id, int $viewer_id = 0, int $limit = 20, string $reader_key = ''): array {
        $community_id = absint($community_id);
        $limit = min(50, max(1, absint($limit)));
        if ($community_id <= 0) return [];
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return [];
        $clubs_tbl = hw_social_reading_clubs_table('hw_community_reading_clubs');
        $cp_tbl = hw_social_reading_clubs_table('hw_community_club_checkpoints');
        if (!hw_social_reading_clubs_table_exists($clubs_tbl)) return [];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE community_id = %d AND status IN ('active','completed') ORDER BY FIELD(status,'active','completed'), created_at DESC LIMIT %d",
            $clubs_tbl, $community_id, $limit
        ), ARRAY_A);
        if ($rows === []) return [];

        $club_ids = array_values(array_filter(array_map(static fn($r) => absint($r['id'] ?? 0), $rows)));
        $cp_by_club = [];
        if ($club_ids !== [] && hw_social_reading_clubs_table_exists($cp_tbl)) {
            $placeholders = implode(',', array_fill(0, count($club_ids), '%d'));
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $cp_rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE club_id IN ({$placeholders}) ORDER BY sort_order ASC, target_chapter_num ASC, id ASC",
                array_merge([$cp_tbl], $club_ids)
            ), ARRAY_A);
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            foreach ($cp_rows as $cp) {
                if (is_array($cp) && absint($cp['club_id'] ?? 0) > 0) {
                    $cp_by_club[absint($cp['club_id'])][] = $cp;
                }
            }
        }

        $progress_cache = [];
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $club_id = absint($row['id'] ?? 0);
            $story_id = absint($row['story_id'] ?? 0);
            if (!isset($progress_cache[$story_id])) {
                $progress_cache[$story_id] = hw_social_club_reader_progress($story_id, $viewer_id, $reader_key);
            }
            $prog = $progress_cache[$story_id];
            $annotated = [];
            foreach ($cp_by_club[$club_id] ?? [] as $cp) {
                $annotated[] = hw_social_club_checkpoint_dto($cp, $prog['completed_chapter_ids'], $prog['max_chapter_num'], $prog['chapter_orders']);
            }
            $out[] = hw_social_reading_club_dto($row, $annotated);
        }
        return $out;
    }
}

if (!function_exists('hw_social_reading_club_save')) {
    /**
     * Create or update a community reading club (requires `manage_events` and published `story`).
     *
     * @param array<string,mixed> $args
     * @return array<string,mixed>|WP_Error
     */
    function hw_social_reading_club_save(int $community_id, int $user_id, array $args) {
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if ($community_id <= 0 || $user_id <= 0) return new WP_Error('invalid', 'Invalid community or user.', ['status' => 400]);
        hw_social_reading_clubs_ensure_social_core();
        if (!function_exists('hw_social_community_user_can') || !hw_social_community_user_can($community_id, $user_id, 'manage_events')) {
            return new WP_Error('forbidden', 'Not allowed to manage reading clubs.', ['status' => 403]);
        }

        $story_id = absint($args['story_id'] ?? 0);
        $story = ($story_id > 0 && function_exists('get_post')) ? get_post($story_id) : null;
        if (!is_object($story) || (string) ($story->post_type ?? '') !== 'story' || (string) ($story->post_status ?? '') !== 'publish') {
            return new WP_Error('invalid_story', 'Reading club requires a published story.', ['status' => 400]);
        }

        $title = sanitize_text_field((string) ($args['title'] ?? ''));
        if ($title === '' || (function_exists('mb_strlen') ? mb_strlen($title) : strlen($title)) < 3) {
            return new WP_Error('invalid_title', 'Club title must be at least 3 characters.', ['status' => 400]);
        }
        $title = function_exists('mb_substr') ? mb_substr($title, 0, 191) : substr($title, 0, 191);
        $description = sanitize_textarea_field((string) ($args['description'] ?? ''));
        $status = sanitize_key((string) ($args['status'] ?? 'active'));
        if (!in_array($status, ['active', 'completed', 'archived'], true)) $status = 'active';
        $starts_at = !empty($args['starts_at']) ? sanitize_text_field((string) $args['starts_at']) : null;
        $ends_at = !empty($args['ends_at']) ? sanitize_text_field((string) $args['ends_at']) : null;
        $now = hw_social_reading_clubs_now_mysql();

        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return new WP_Error('db_unavailable', 'Database unavailable.', ['status' => 500]);
        $table = hw_social_reading_clubs_table('hw_community_reading_clubs');
        $club_id = absint($args['id'] ?? 0);

        if ($club_id > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $existing = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d AND community_id = %d LIMIT 1', $table, $club_id, $community_id), ARRAY_A);
            if (!is_array($existing)) return new WP_Error('missing', 'Reading club not found.', ['status' => 404]);
            $patch = [
                'story_id' => $story_id, 'title' => $title, 'description' => $description,
                'status' => $status, 'starts_at' => $starts_at, 'ends_at' => $ends_at, 'updated_at' => $now,
            ];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update($table, $patch, ['id' => $club_id], ['%d', '%s', '%s', '%s', '%s', '%s', '%s'], ['%d']);
            return hw_social_reading_club_dto(array_merge($existing, $patch));
        }

        $row = [
            'community_id' => $community_id, 'story_id' => $story_id, 'creator_id' => $user_id,
            'title' => $title, 'description' => $description, 'status' => $status,
            'starts_at' => $starts_at, 'ends_at' => $ends_at, 'created_at' => $now, 'updated_at' => $now,
        ];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert($table, $row, ['%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s']);
        if (!$ok) return new WP_Error('db_error', 'Could not save reading club.', ['status' => 500]);
        $row['id'] = (int) $wpdb->insert_id;
        return hw_social_reading_club_dto($row);
    }
}

if (!function_exists('hw_social_club_checkpoint_save')) {
    /**
     * Create or update a buddy-read checkpoint inside a community reading club.
     *
     * @param array<string,mixed> $args
     * @return array<string,mixed>|WP_Error
     */
    function hw_social_club_checkpoint_save(int $community_id, int $club_id, int $user_id, array $args) {
        $community_id = absint($community_id);
        $club_id = absint($club_id);
        $user_id = absint($user_id);
        if ($community_id <= 0 || $club_id <= 0 || $user_id <= 0) return new WP_Error('invalid', 'Invalid checkpoint target.', ['status' => 400]);
        hw_social_reading_clubs_ensure_social_core();
        if (!function_exists('hw_social_community_user_can') || !hw_social_community_user_can($community_id, $user_id, 'manage_events')) {
            return new WP_Error('forbidden', 'Not allowed to manage reading club checkpoints.', ['status' => 403]);
        }

        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return new WP_Error('db_unavailable', 'Database unavailable.', ['status' => 500]);
        $clubs_tbl = hw_social_reading_clubs_table('hw_community_reading_clubs');
        $cp_tbl = hw_social_reading_clubs_table('hw_community_club_checkpoints');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $club = $wpdb->get_row($wpdb->prepare('SELECT id, story_id FROM %i WHERE id = %d AND community_id = %d LIMIT 1', $clubs_tbl, $club_id, $community_id), ARRAY_A);
        if (!is_array($club)) return new WP_Error('missing_club', 'Reading club not found.', ['status' => 404]);

        $title = sanitize_text_field((string) ($args['title'] ?? ''));
        if ($title === '' || (function_exists('mb_strlen') ? mb_strlen($title) : strlen($title)) < 2) {
            return new WP_Error('invalid_title', 'Checkpoint title must be at least 2 characters.', ['status' => 400]);
        }
        $title = function_exists('mb_substr') ? mb_substr($title, 0, 191) : substr($title, 0, 191);
        $prompt_body = sanitize_textarea_field((string) ($args['prompt_body'] ?? ''));
        $target_chapter_id = absint($args['target_chapter_id'] ?? 0);
        $target_chapter_num = absint($args['target_chapter_num'] ?? 0);
        $discussion_post_id = absint($args['discussion_post_id'] ?? 0);
        $sort_order = absint($args['sort_order'] ?? 0);
        $opens_at = !empty($args['opens_at']) ? sanitize_text_field((string) $args['opens_at']) : null;
        $now = hw_social_reading_clubs_now_mysql();

        if ($target_chapter_id > 0 && function_exists('get_post')) {
            $ch = get_post($target_chapter_id);
            if (!is_object($ch) || (string) ($ch->post_type ?? '') !== 'chapter') {
                return new WP_Error('invalid_chapter', 'Invalid target chapter.', ['status' => 400]);
            }
            $ch_story = function_exists('get_post_meta') ? absint(get_post_meta($target_chapter_id, 'story', true)) : 0;
            if ($ch_story > 0 && $ch_story !== absint($club['story_id'] ?? 0)) {
                return new WP_Error('invalid_chapter', 'Target chapter does not belong to the club story.', ['status' => 400]);
            }
        }

        $cp_id = absint($args['id'] ?? 0);
        if ($cp_id > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $existing = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d AND club_id = %d AND community_id = %d LIMIT 1', $cp_tbl, $cp_id, $club_id, $community_id), ARRAY_A);
            if (!is_array($existing)) return new WP_Error('missing_checkpoint', 'Checkpoint not found.', ['status' => 404]);
            $patch = [
                'title' => $title, 'prompt_body' => $prompt_body, 'target_chapter_id' => $target_chapter_id,
                'target_chapter_num' => $target_chapter_num, 'discussion_post_id' => $discussion_post_id,
                'sort_order' => $sort_order, 'opens_at' => $opens_at, 'updated_at' => $now,
            ];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update($cp_tbl, $patch, ['id' => $cp_id], ['%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s'], ['%d']);
            return hw_social_club_checkpoint_dto(array_merge($existing, $patch));
        }

        $row = [
            'club_id' => $club_id, 'community_id' => $community_id, 'title' => $title,
            'prompt_body' => $prompt_body, 'target_chapter_id' => $target_chapter_id,
            'target_chapter_num' => $target_chapter_num, 'discussion_post_id' => $discussion_post_id,
            'sort_order' => $sort_order, 'opens_at' => $opens_at, 'created_at' => $now, 'updated_at' => $now,
        ];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert($cp_tbl, $row, ['%d', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s']);
        if (!$ok) return new WP_Error('db_error', 'Could not save checkpoint.', ['status' => 500]);
        $row['id'] = (int) $wpdb->insert_id;
        return hw_social_club_checkpoint_dto($row);
    }
}

if (!function_exists('hw_ajax_community_club_list')) {
    function hw_ajax_community_club_list(): void {
        if (!hw_social_reading_clubs_feature_enabled()) {
            wp_send_json_error(['code' => 'feature_disabled', 'message' => 'Not available.'], 404);
            return;
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        $community_id = isset($_REQUEST['community_id']) ? absint(wp_unslash((string) $_REQUEST['community_id'])) : 0;
        if ($community_id <= 0) {
            wp_send_json_error(['code' => 'invalid_community', 'message' => 'Invalid community.'], 400);
            return;
        }
        $limit = isset($_REQUEST['limit']) ? absint(wp_unslash((string) $_REQUEST['limit'])) : 20;
        $viewer_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        wp_send_json_success(['community_id' => $community_id, 'clubs' => hw_social_reading_clubs_list($community_id, $viewer_id, $limit)]);
    }
}

if (!function_exists('hw_ajax_community_club_save')) {
    function hw_ajax_community_club_save(): void {
        if (!hw_social_reading_clubs_feature_enabled()) {
            wp_send_json_error(['code' => 'feature_disabled', 'message' => 'Not available.'], 404);
            return;
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => 'Login required.'], 401);
            return;
        }
        $community_id = isset($_POST['community_id']) ? absint(wp_unslash((string) $_POST['community_id'])) : 0;
        $res = hw_social_reading_club_save($community_id, (int) get_current_user_id(), [
            'id' => isset($_POST['id']) ? absint(wp_unslash((string) $_POST['id'])) : 0,
            'story_id' => isset($_POST['story_id']) ? absint(wp_unslash((string) $_POST['story_id'])) : 0,
            'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '',
            'description' => isset($_POST['description']) ? sanitize_textarea_field(wp_unslash((string) $_POST['description'])) : '',
            'status' => isset($_POST['status']) ? sanitize_key(wp_unslash((string) $_POST['status'])) : 'active',
            'starts_at' => isset($_POST['starts_at']) ? sanitize_text_field(wp_unslash((string) $_POST['starts_at'])) : '',
            'ends_at' => isset($_POST['ends_at']) ? sanitize_text_field(wp_unslash((string) $_POST['ends_at'])) : '',
        ]);
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            $status = (is_array($data) && isset($data['status'])) ? (int) $data['status'] : 400;
            wp_send_json_error(['code' => $res->get_error_code(), 'message' => $res->get_error_message()], $status);
            return;
        }
        wp_send_json_success(['club' => $res]);
    }
}

if (!function_exists('hw_ajax_community_club_checkpoint_save')) {
    function hw_ajax_community_club_checkpoint_save(): void {
        if (!hw_social_reading_clubs_feature_enabled()) {
            wp_send_json_error(['code' => 'feature_disabled', 'message' => 'Not available.'], 404);
            return;
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => 'Login required.'], 401);
            return;
        }
        $community_id = isset($_POST['community_id']) ? absint(wp_unslash((string) $_POST['community_id'])) : 0;
        $club_id = isset($_POST['club_id']) ? absint(wp_unslash((string) $_POST['club_id'])) : 0;
        $res = hw_social_club_checkpoint_save($community_id, $club_id, (int) get_current_user_id(), [
            'id' => isset($_POST['id']) ? absint(wp_unslash((string) $_POST['id'])) : 0,
            'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '',
            'prompt_body' => isset($_POST['prompt_body']) ? sanitize_textarea_field(wp_unslash((string) $_POST['prompt_body'])) : '',
            'target_chapter_id' => isset($_POST['target_chapter_id']) ? absint(wp_unslash((string) $_POST['target_chapter_id'])) : 0,
            'target_chapter_num' => isset($_POST['target_chapter_num']) ? absint(wp_unslash((string) $_POST['target_chapter_num'])) : 0,
            'discussion_post_id' => isset($_POST['discussion_post_id']) ? absint(wp_unslash((string) $_POST['discussion_post_id'])) : 0,
            'sort_order' => isset($_POST['sort_order']) ? absint(wp_unslash((string) $_POST['sort_order'])) : 0,
            'opens_at' => isset($_POST['opens_at']) ? sanitize_text_field(wp_unslash((string) $_POST['opens_at'])) : '',
        ]);
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            $status = (is_array($data) && isset($data['status'])) ? (int) $data['status'] : 400;
            wp_send_json_error(['code' => $res->get_error_code(), 'message' => $res->get_error_message()], $status);
            return;
        }
        wp_send_json_success(['checkpoint' => $res]);
    }
}

if (function_exists('add_action')) {
    add_action('wp_ajax_hw_community_club_list', 'hw_ajax_community_club_list');
    add_action('wp_ajax_nopriv_hw_community_club_list', 'hw_ajax_community_club_list');
    add_action('wp_ajax_hw_community_club_save', 'hw_ajax_community_club_save');
    add_action('wp_ajax_hw_community_club_checkpoint_save', 'hw_ajax_community_club_checkpoint_save');
}
