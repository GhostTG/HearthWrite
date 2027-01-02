<?php
/**
 * Dark-Launched Communities v2: Community Writing Sprints ("Hearth Sprints").
 *
 * All AJAX handlers fail closed with HTTP 404 (`feature_disabled`) unless
 * `hw_communities_v2_expansion_enabled()` returns true.
 * Strictly isolated from progression, awards, and streak ledgers.
 * Tables (Schema v29): hw_community_sprints, hw_community_sprint_entries.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

defined('HW_SOCIAL_SPRINTS_DB_VERSION') || define('HW_SOCIAL_SPRINTS_DB_VERSION', '1.0.0');
defined('HW_SOCIAL_SPRINT_DEBRIEF_SECONDS') || define('HW_SOCIAL_SPRINT_DEBRIEF_SECONDS', 600);
defined('HW_SOCIAL_SPRINT_MAX_DELTA_WORDS') || define('HW_SOCIAL_SPRINT_MAX_DELTA_WORDS', 15000);

if (!function_exists('hw_social_sprints_allowed_durations')) {
    /** @return list<int> */
    function hw_social_sprints_allowed_durations(): array {
        return [15, 20, 30];
    }
}

if (!function_exists('hw_social_sprints_table')) {
    function hw_social_sprints_table(string $suffix): string {
        if (function_exists('hw_social_v2_table')) return (string) hw_social_v2_table($suffix);
        if (function_exists('hw_table_name')) return (string) hw_table_name($suffix);
        global $wpdb;
        $prefix = (isset($wpdb) && is_object($wpdb) && isset($wpdb->prefix)) ? (string) $wpdb->prefix : 'wp_';
        return $prefix . ltrim($suffix, '_');
    }
}

if (!function_exists('hw_social_sprints_table_exists')) {
    function hw_social_sprints_table_exists(string $table): bool {
        if ($table === '') return false;
        if (function_exists('hw_table_exists')) return (bool) hw_table_exists($table);
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return false;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }
}

if (!function_exists('hw_social_sprints_now_ts')) {
    function hw_social_sprints_now_ts(): int {
        return function_exists('current_time') ? (int) current_time('timestamp') : time();
    }
}

if (!function_exists('hw_social_sprints_format_mysql')) {
    function hw_social_sprints_format_mysql(int $ts): string {
        return gmdate('Y-m-d H:i:s', $ts);
    }
}

if (!function_exists('hw_social_sprints_parse_mysql')) {
    function hw_social_sprints_parse_mysql(string $dt): int {
        $dt = trim($dt);
        if ($dt === '' || $dt === '0000-00-00 00:00:00') return 0;
        $ts = strtotime($dt . ' UTC');
        return $ts !== false ? (int) $ts : 0;
    }
}

if (!function_exists('hw_social_sprints_feature_enabled')) {
    function hw_social_sprints_feature_enabled(): bool {
        if (!function_exists('hw_communities_v2_expansion_enabled')) {
            $react = __DIR__ . '/HearthWriteSocialReact.php';
            if (is_readable($react)) require_once $react;
        }
        return function_exists('hw_communities_v2_expansion_enabled') && hw_communities_v2_expansion_enabled();
    }
}

if (!function_exists('hw_social_sprints_ensure_social_core')) {
    function hw_social_sprints_ensure_social_core(): void {
        if (!function_exists('hw_social_membership_get')) {
            $core = __DIR__ . '/HearthWriteSocialCore.php';
            if (is_readable($core)) require_once $core;
        }
    }
}

if (!function_exists('hw_social_sprints_install')) {
    /** Installed via hw_schema_installers() and migration 0029. */
    function hw_social_sprints_install(): void {
        if ((string) get_option('hw_social_sprints_db_v', '') === HW_SOCIAL_SPRINTS_DB_VERSION) return;
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $sprints = hw_social_sprints_table('hw_community_sprints');
        $entries = hw_social_sprints_table('hw_community_sprint_entries');

        dbDelta("CREATE TABLE {$sprints} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            community_id BIGINT UNSIGNED NOT NULL,
            host_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(191) NOT NULL,
            prompt_note VARCHAR(500) NOT NULL DEFAULT '',
            duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 20,
            status VARCHAR(20) NOT NULL DEFAULT 'lobby',
            starts_at DATETIME NOT NULL,
            ends_at DATETIME NOT NULL,
            participant_count INT UNSIGNED NOT NULL DEFAULT 0,
            total_words INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_community_status (community_id, status, starts_at),
            KEY idx_community_created (community_id, created_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$entries} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            sprint_id BIGINT UNSIGNED NOT NULL,
            community_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            start_words INT UNSIGNED NOT NULL DEFAULT 0,
            end_words INT UNSIGNED NOT NULL DEFAULT 0,
            words_written INT UNSIGNED NOT NULL DEFAULT 0,
            note VARCHAR(280) NOT NULL DEFAULT '',
            joined_at DATETIME NOT NULL,
            logged_at DATETIME NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_sprint_user (sprint_id, user_id),
            KEY idx_sprint_words (sprint_id, words_written),
            KEY idx_user_sprint (user_id, sprint_id)
        ) {$charset};");

        update_option('hw_social_sprints_db_v', HW_SOCIAL_SPRINTS_DB_VERSION, false);
    }
}

if (!function_exists('hw_social_sprint_resolve_state')) {
    /**
     * Resolve lifecycle state: lobby -> running -> debrief (10m after ends_at) -> ended.
     *
     * @param array<string,mixed> $sprint
     */
    function hw_social_sprint_resolve_state(array $sprint, ?int $now_ts = null): string {
        if (sanitize_key((string) ($sprint['status'] ?? '')) === 'cancelled') return 'cancelled';
        $now = $now_ts !== null ? $now_ts : hw_social_sprints_now_ts();
        $starts_ts = hw_social_sprints_parse_mysql((string) ($sprint['starts_at'] ?? ''));
        $ends_ts = hw_social_sprints_parse_mysql((string) ($sprint['ends_at'] ?? ''));
        if ($starts_ts > 0 && $now < $starts_ts) return 'lobby';
        if ($ends_ts > 0 && $now < $ends_ts) return 'running';
        if ($ends_ts > 0 && $now < ($ends_ts + HW_SOCIAL_SPRINT_DEBRIEF_SECONDS)) return 'debrief';
        return 'ended';
    }
}

if (!function_exists('hw_social_sprint_compute_delta')) {
    /** Word-count delta: max(0, end_words - start_words), clamped <= 15000. */
    function hw_social_sprint_compute_delta(int $start_words, int $end_words): int {
        $delta = max(0, max(0, $end_words) - max(0, $start_words));
        return min(HW_SOCIAL_SPRINT_MAX_DELTA_WORDS, $delta);
    }
}

if (!function_exists('hw_social_sprint_user_is_active_member')) {
    function hw_social_sprint_user_is_active_member(int $community_id, int $user_id): bool {
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if ($community_id <= 0 || $user_id <= 0) return false;
        hw_social_sprints_ensure_social_core();
        if (function_exists('hw_social_membership_get')) {
            $m = hw_social_membership_get($community_id, $user_id);
            return is_array($m) && (string) ($m['status'] ?? '') === 'active';
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return false;
        $tbl = hw_social_sprints_table('hw_community_memberships');
        if (!hw_social_sprints_table_exists($tbl)) return false;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $status = $wpdb->get_var($wpdb->prepare('SELECT status FROM %i WHERE community_id = %d AND user_id = %d LIMIT 1', $tbl, $community_id, $user_id));
        return (string) $status === 'active';
    }
}

if (!function_exists('hw_social_sprint_entry_dto')) {
    /** @param array<string,mixed> $row @return array<string,mixed> */
    function hw_social_sprint_entry_dto(array $row): array {
        $uid = absint($row['user_id'] ?? 0);
        return [
            'id' => absint($row['id'] ?? 0),
            'sprint_id' => absint($row['sprint_id'] ?? 0),
            'community_id' => absint($row['community_id'] ?? 0),
            'user_id' => $uid,
            'user' => ($uid > 0 && function_exists('hw_social_user_card')) ? hw_social_user_card($uid) : null,
            'story_id' => absint($row['story_id'] ?? 0),
            'start_words' => absint($row['start_words'] ?? 0),
            'end_words' => absint($row['end_words'] ?? 0),
            'words_written' => absint($row['words_written'] ?? 0),
            'note' => (string) ($row['note'] ?? ''),
            'joined_at' => (string) ($row['joined_at'] ?? ''),
            'logged_at' => $row['logged_at'] ?? null,
        ];
    }
}

if (!function_exists('hw_social_sprint_dto')) {
    /** @param array<string,mixed> $row @param list<array<string,mixed>> $entries @return array<string,mixed> */
    function hw_social_sprint_dto(array $row, array $entries = [], int $viewer_id = 0, ?int $now_ts = null): array {
        $now = $now_ts !== null ? $now_ts : hw_social_sprints_now_ts();
        $state = hw_social_sprint_resolve_state($row, $now);
        $starts_ts = hw_social_sprints_parse_mysql((string) ($row['starts_at'] ?? ''));
        $ends_ts = hw_social_sprints_parse_mysql((string) ($row['ends_at'] ?? ''));
        $remaining = 0;
        if ($state === 'lobby' && $starts_ts > $now) {
            $remaining = $starts_ts - $now;
        } elseif ($state === 'running' && $ends_ts > $now) {
            $remaining = $ends_ts - $now;
        } elseif ($state === 'debrief' && ($ends_ts + HW_SOCIAL_SPRINT_DEBRIEF_SECONDS) > $now) {
            $remaining = ($ends_ts + HW_SOCIAL_SPRINT_DEBRIEF_SECONDS) - $now;
        }

        $my_entry = null;
        if ($viewer_id > 0) {
            foreach ($entries as $e) {
                if ((int) ($e['user_id'] ?? 0) === $viewer_id) {
                    $my_entry = $e;
                    break;
                }
            }
        }
        $host_id = absint($row['host_id'] ?? 0);
        return [
            'id' => absint($row['id'] ?? 0),
            'community_id' => absint($row['community_id'] ?? 0),
            'host_id' => $host_id,
            'host' => ($host_id > 0 && function_exists('hw_social_user_card')) ? hw_social_user_card($host_id) : null,
            'title' => (string) ($row['title'] ?? ''),
            'prompt_note' => (string) ($row['prompt_note'] ?? ''),
            'duration_minutes' => absint($row['duration_minutes'] ?? 20),
            'state' => $state,
            'starts_at' => (string) ($row['starts_at'] ?? ''),
            'ends_at' => (string) ($row['ends_at'] ?? ''),
            'remaining_seconds' => $remaining,
            'participant_count' => absint($row['participant_count'] ?? count($entries)),
            'total_words' => absint($row['total_words'] ?? 0),
            'joined' => $my_entry !== null,
            'my_entry' => $my_entry,
            'entries' => $entries,
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_social_sprint_recalc_totals')) {
    function hw_social_sprint_recalc_totals(int $sprint_id): void {
        global $wpdb;
        if ($sprint_id <= 0 || !isset($wpdb) || !is_object($wpdb)) return;
        $sprints_tbl = hw_social_sprints_table('hw_community_sprints');
        $entries_tbl = hw_social_sprints_table('hw_community_sprint_entries');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $agg = $wpdb->get_row($wpdb->prepare(
            'SELECT COUNT(*) AS participants, COALESCE(SUM(words_written), 0) AS total_words FROM %i WHERE sprint_id = %d',
            $entries_tbl, $sprint_id
        ), ARRAY_A);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $sprints_tbl,
            [
                'participant_count' => is_array($agg) ? absint($agg['participants'] ?? 0) : 0,
                'total_words' => is_array($agg) ? absint($agg['total_words'] ?? 0) : 0,
                'updated_at' => hw_social_sprints_format_mysql(hw_social_sprints_now_ts()),
            ],
            ['id' => $sprint_id],
            ['%d', '%d', '%s'],
            ['%d']
        );
    }
}

if (!function_exists('hw_social_sprints_list')) {
    /** @return list<array<string,mixed>> */
    function hw_social_sprints_list(int $community_id, int $viewer_id = 0, int $limit = 15, ?int $now_ts = null): array {
        $community_id = absint($community_id);
        $limit = min(50, max(1, absint($limit)));
        if ($community_id <= 0) return [];
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return [];
        $sprints_tbl = hw_social_sprints_table('hw_community_sprints');
        $entries_tbl = hw_social_sprints_table('hw_community_sprint_entries');
        if (!hw_social_sprints_table_exists($sprints_tbl)) return [];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE community_id = %d AND status != 'cancelled' ORDER BY starts_at DESC, id DESC LIMIT %d",
            $sprints_tbl, $community_id, $limit
        ), ARRAY_A);
        if ($rows === []) return [];

        $sprint_ids = array_values(array_filter(array_map(static fn($r) => absint($r['id'] ?? 0), $rows)));
        $entries_by_sprint = [];
        if ($sprint_ids !== [] && hw_social_sprints_table_exists($entries_tbl)) {
            $placeholders = implode(',', array_fill(0, count($sprint_ids), '%d'));
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $entry_rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE sprint_id IN ({$placeholders}) ORDER BY words_written DESC, joined_at ASC",
                array_merge([$entries_tbl], $sprint_ids)
            ), ARRAY_A);
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            foreach ($entry_rows as $er) {
                if (is_array($er) && absint($er['sprint_id'] ?? 0) > 0) {
                    $entries_by_sprint[absint($er['sprint_id'])][] = hw_social_sprint_entry_dto($er);
                }
            }
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $sid = absint($row['id'] ?? 0);
            $out[] = hw_social_sprint_dto($row, $entries_by_sprint[$sid] ?? [], $viewer_id, $now_ts);
        }
        return $out;
    }
}

if (!function_exists('hw_social_sprint_start')) {
    /**
     * Start a new Hearth Sprint (15 / 20 / 30 min) for active community members.
     *
     * @param array<string,mixed> $args
     * @return array<string,mixed>|WP_Error
     */
    function hw_social_sprint_start(int $community_id, int $user_id, array $args, ?int $now_ts = null) {
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if ($community_id <= 0 || $user_id <= 0) return new WP_Error('invalid', 'Invalid community or user.', ['status' => 400]);
        if (!hw_social_sprint_user_is_active_member($community_id, $user_id)) {
            return new WP_Error('forbidden', 'Join the community to start a sprint.', ['status' => 403]);
        }

        $duration = absint($args['duration_minutes'] ?? 20);
        if (!in_array($duration, hw_social_sprints_allowed_durations(), true)) {
            return new WP_Error('invalid_duration', 'Sprint duration must be 15, 20, or 30 minutes.', ['status' => 400]);
        }
        $delay_minutes = min(15, max(0, absint($args['delay_minutes'] ?? 0)));
        $title = sanitize_text_field((string) ($args['title'] ?? ''));
        if ($title === '') $title = sprintf('%d-Minute Hearth Sprint', $duration);
        $title = function_exists('mb_substr') ? mb_substr($title, 0, 191) : substr($title, 0, 191);
        $prompt_note = sanitize_textarea_field((string) ($args['prompt_note'] ?? ''));
        $prompt_note = function_exists('mb_substr') ? mb_substr($prompt_note, 0, 500) : substr($prompt_note, 0, 500);

        $now = $now_ts !== null ? $now_ts : hw_social_sprints_now_ts();
        $starts_ts = $now + ($delay_minutes * 60);
        $ends_ts = $starts_ts + ($duration * 60);
        $now_mysql = hw_social_sprints_format_mysql($now);

        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return new WP_Error('db_unavailable', 'Database unavailable.', ['status' => 500]);
        $sprints_tbl = hw_social_sprints_table('hw_community_sprints');
        $entries_tbl = hw_social_sprints_table('hw_community_sprint_entries');

        $sprint_row = [
            'community_id' => $community_id, 'host_id' => $user_id, 'title' => $title, 'prompt_note' => $prompt_note,
            'duration_minutes' => $duration, 'status' => $delay_minutes > 0 ? 'lobby' : 'running',
            'starts_at' => hw_social_sprints_format_mysql($starts_ts), 'ends_at' => hw_social_sprints_format_mysql($ends_ts),
            'participant_count' => 1, 'total_words' => 0, 'created_at' => $now_mysql, 'updated_at' => $now_mysql,
        ];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert($sprints_tbl, $sprint_row, ['%d', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s']);
        if (!$ok) return new WP_Error('db_error', 'Could not start sprint.', ['status' => 500]);
        $sprint_id = (int) $wpdb->insert_id;
        $sprint_row['id'] = $sprint_id;

        $start_words = max(0, absint($args['start_words'] ?? 0));
        $entry_row = [
            'sprint_id' => $sprint_id, 'community_id' => $community_id, 'user_id' => $user_id,
            'story_id' => absint($args['story_id'] ?? 0), 'start_words' => $start_words, 'end_words' => $start_words,
            'words_written' => 0, 'note' => '', 'joined_at' => $now_mysql, 'logged_at' => null, 'updated_at' => $now_mysql,
        ];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert($entries_tbl, $entry_row, ['%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s']);
        $entry_row['id'] = (int) $wpdb->insert_id;

        return hw_social_sprint_dto($sprint_row, [hw_social_sprint_entry_dto($entry_row)], $user_id, $now);
    }
}

if (!function_exists('hw_social_sprint_join')) {
    /**
     * Join an active (lobby or running) community sprint.
     *
     * @param array<string,mixed> $args
     * @return array<string,mixed>|WP_Error
     */
    function hw_social_sprint_join(int $sprint_id, int $user_id, array $args = [], ?int $now_ts = null) {
        $sprint_id = absint($sprint_id);
        $user_id = absint($user_id);
        if ($sprint_id <= 0 || $user_id <= 0) return new WP_Error('invalid', 'Invalid sprint or user.', ['status' => 400]);
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return new WP_Error('db_unavailable', 'Database unavailable.', ['status' => 500]);
        $sprints_tbl = hw_social_sprints_table('hw_community_sprints');
        $entries_tbl = hw_social_sprints_table('hw_community_sprint_entries');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $sprint = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', $sprints_tbl, $sprint_id), ARRAY_A);
        if (!is_array($sprint)) return new WP_Error('missing_sprint', 'Sprint not found.', ['status' => 404]);

        $community_id = absint($sprint['community_id'] ?? 0);
        if (!hw_social_sprint_user_is_active_member($community_id, $user_id)) {
            return new WP_Error('forbidden', 'Join the community to participate in sprints.', ['status' => 403]);
        }
        $now = $now_ts !== null ? $now_ts : hw_social_sprints_now_ts();
        $state = hw_social_sprint_resolve_state($sprint, $now);
        if (!in_array($state, ['lobby', 'running'], true)) {
            return new WP_Error('sprint_closed', 'This sprint is no longer accepting new participants.', ['status' => 400]);
        }

        $start_words = max(0, absint($args['start_words'] ?? 0));
        $story_id = absint($args['story_id'] ?? 0);
        $now_mysql = hw_social_sprints_format_mysql($now);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $existing = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE sprint_id = %d AND user_id = %d LIMIT 1', $entries_tbl, $sprint_id, $user_id), ARRAY_A);

        if (is_array($existing)) {
            $patch = ['story_id' => $story_id > 0 ? $story_id : absint($existing['story_id'] ?? 0), 'start_words' => $start_words, 'updated_at' => $now_mysql];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update($entries_tbl, $patch, ['id' => absint($existing['id'] ?? 0)], ['%d', '%d', '%s'], ['%d']);
            $entry = array_merge($existing, $patch);
        } else {
            $entry = [
                'sprint_id' => $sprint_id, 'community_id' => $community_id, 'user_id' => $user_id, 'story_id' => $story_id,
                'start_words' => $start_words, 'end_words' => $start_words, 'words_written' => 0, 'note' => '',
                'joined_at' => $now_mysql, 'logged_at' => null, 'updated_at' => $now_mysql,
            ];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert($entries_tbl, $entry, ['%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s']);
            $entry['id'] = (int) $wpdb->insert_id;
        }
        hw_social_sprint_recalc_totals($sprint_id);
        return ['sprint_id' => $sprint_id, 'state' => $state, 'entry' => hw_social_sprint_entry_dto($entry)];
    }
}

if (!function_exists('hw_social_sprint_log')) {
    /**
     * Log ending word count during running or debrief; clamps delta to [0, 15000].
     *
     * @param array<string,mixed> $args
     * @return array<string,mixed>|WP_Error
     */
    function hw_social_sprint_log(int $sprint_id, int $user_id, array $args, ?int $now_ts = null) {
        $sprint_id = absint($sprint_id);
        $user_id = absint($user_id);
        if ($sprint_id <= 0 || $user_id <= 0) return new WP_Error('invalid', 'Invalid sprint or user.', ['status' => 400]);
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return new WP_Error('db_unavailable', 'Database unavailable.', ['status' => 500]);
        $sprints_tbl = hw_social_sprints_table('hw_community_sprints');
        $entries_tbl = hw_social_sprints_table('hw_community_sprint_entries');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $sprint = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', $sprints_tbl, $sprint_id), ARRAY_A);
        if (!is_array($sprint)) return new WP_Error('missing_sprint', 'Sprint not found.', ['status' => 404]);

        $community_id = absint($sprint['community_id'] ?? 0);
        if (!hw_social_sprint_user_is_active_member($community_id, $user_id)) {
            return new WP_Error('forbidden', 'Join the community to log sprint words.', ['status' => 403]);
        }
        $now = $now_ts !== null ? $now_ts : hw_social_sprints_now_ts();
        $state = hw_social_sprint_resolve_state($sprint, $now);
        if (!in_array($state, ['running', 'debrief'], true)) {
            return new WP_Error('invalid_state', 'Word counts can only be logged while running or in debrief.', ['status' => 400]);
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $existing = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE sprint_id = %d AND user_id = %d LIMIT 1', $entries_tbl, $sprint_id, $user_id), ARRAY_A);
        $start_words = array_key_exists('start_words', $args)
            ? max(0, (int) $args['start_words'])
            : (is_array($existing) ? absint($existing['start_words'] ?? 0) : 0);
        $end_words = max(0, (int) ($args['end_words'] ?? 0));
        $delta = hw_social_sprint_compute_delta($start_words, $end_words);
        $note = sanitize_text_field((string) ($args['note'] ?? ''));
        $note = function_exists('mb_substr') ? mb_substr($note, 0, 280) : substr($note, 0, 280);
        $story_id = absint($args['story_id'] ?? (is_array($existing) ? ($existing['story_id'] ?? 0) : 0));
        $now_mysql = hw_social_sprints_format_mysql($now);

        if (is_array($existing)) {
            $patch = [
                'story_id' => $story_id, 'start_words' => $start_words, 'end_words' => $end_words,
                'words_written' => $delta, 'note' => $note, 'logged_at' => $now_mysql, 'updated_at' => $now_mysql,
            ];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update($entries_tbl, $patch, ['id' => absint($existing['id'] ?? 0)], ['%d', '%d', '%d', '%d', '%s', '%s', '%s'], ['%d']);
            $entry = array_merge($existing, $patch);
        } else {
            $entry = [
                'sprint_id' => $sprint_id, 'community_id' => $community_id, 'user_id' => $user_id, 'story_id' => $story_id,
                'start_words' => $start_words, 'end_words' => $end_words, 'words_written' => $delta, 'note' => $note,
                'joined_at' => $now_mysql, 'logged_at' => $now_mysql, 'updated_at' => $now_mysql,
            ];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert($entries_tbl, $entry, ['%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s']);
            $entry['id'] = (int) $wpdb->insert_id;
        }
        hw_social_sprint_recalc_totals($sprint_id);
        return ['sprint_id' => $sprint_id, 'state' => $state, 'words_written' => $delta, 'entry' => hw_social_sprint_entry_dto($entry)];
    }
}

if (!function_exists('hw_ajax_community_sprint_list')) {
    function hw_ajax_community_sprint_list(): void {
        if (!hw_social_sprints_feature_enabled()) {
            wp_send_json_error(['code' => 'feature_disabled', 'message' => 'Not available.'], 404);
            return;
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        $community_id = isset($_REQUEST['community_id']) ? absint(wp_unslash((string) $_REQUEST['community_id'])) : 0;
        if ($community_id <= 0) {
            wp_send_json_error(['code' => 'invalid_community', 'message' => 'Invalid community.'], 400);
            return;
        }
        $limit = isset($_REQUEST['limit']) ? absint(wp_unslash((string) $_REQUEST['limit'])) : 15;
        $viewer_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        wp_send_json_success(['community_id' => $community_id, 'sprints' => hw_social_sprints_list($community_id, $viewer_id, $limit)]);
    }
}

if (!function_exists('hw_ajax_community_sprint_start')) {
    function hw_ajax_community_sprint_start(): void {
        if (!hw_social_sprints_feature_enabled()) {
            wp_send_json_error(['code' => 'feature_disabled', 'message' => 'Not available.'], 404);
            return;
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => 'Login required.'], 401);
            return;
        }
        $community_id = isset($_POST['community_id']) ? absint(wp_unslash((string) $_POST['community_id'])) : 0;
        $res = hw_social_sprint_start($community_id, (int) get_current_user_id(), [
            'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '',
            'prompt_note' => isset($_POST['prompt_note']) ? sanitize_textarea_field(wp_unslash((string) $_POST['prompt_note'])) : '',
            'duration_minutes' => isset($_POST['duration_minutes']) ? absint(wp_unslash((string) $_POST['duration_minutes'])) : 20,
            'delay_minutes' => isset($_POST['delay_minutes']) ? absint(wp_unslash((string) $_POST['delay_minutes'])) : 0,
            'start_words' => isset($_POST['start_words']) ? absint(wp_unslash((string) $_POST['start_words'])) : 0,
            'story_id' => isset($_POST['story_id']) ? absint(wp_unslash((string) $_POST['story_id'])) : 0,
        ]);
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            $status = (is_array($data) && isset($data['status'])) ? (int) $data['status'] : 400;
            wp_send_json_error(['code' => $res->get_error_code(), 'message' => $res->get_error_message()], $status);
            return;
        }
        wp_send_json_success(['sprint' => $res]);
    }
}

if (!function_exists('hw_ajax_community_sprint_join')) {
    function hw_ajax_community_sprint_join(): void {
        if (!hw_social_sprints_feature_enabled()) {
            wp_send_json_error(['code' => 'feature_disabled', 'message' => 'Not available.'], 404);
            return;
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => 'Login required.'], 401);
            return;
        }
        $sprint_id = isset($_POST['sprint_id']) ? absint(wp_unslash((string) $_POST['sprint_id'])) : 0;
        $res = hw_social_sprint_join($sprint_id, (int) get_current_user_id(), [
            'start_words' => isset($_POST['start_words']) ? absint(wp_unslash((string) $_POST['start_words'])) : 0,
            'story_id' => isset($_POST['story_id']) ? absint(wp_unslash((string) $_POST['story_id'])) : 0,
        ]);
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            $status = (is_array($data) && isset($data['status'])) ? (int) $data['status'] : 400;
            wp_send_json_error(['code' => $res->get_error_code(), 'message' => $res->get_error_message()], $status);
            return;
        }
        wp_send_json_success($res);
    }
}

if (!function_exists('hw_ajax_community_sprint_log')) {
    function hw_ajax_community_sprint_log(): void {
        if (!hw_social_sprints_feature_enabled()) {
            wp_send_json_error(['code' => 'feature_disabled', 'message' => 'Not available.'], 404);
            return;
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => 'Login required.'], 401);
            return;
        }
        $sprint_id = isset($_POST['sprint_id']) ? absint(wp_unslash((string) $_POST['sprint_id'])) : 0;
        $args = [
            'end_words' => isset($_POST['end_words']) ? absint(wp_unslash((string) $_POST['end_words'])) : 0,
            'note' => isset($_POST['note']) ? sanitize_textarea_field(wp_unslash((string) $_POST['note'])) : '',
            'story_id' => isset($_POST['story_id']) ? absint(wp_unslash((string) $_POST['story_id'])) : 0,
        ];
        if (isset($_POST['start_words']) && '' !== sanitize_text_field(wp_unslash((string) $_POST['start_words']))) {
            $args['start_words'] = absint(wp_unslash((string) $_POST['start_words']));
        }
        $res = hw_social_sprint_log($sprint_id, (int) get_current_user_id(), $args);
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            $status = (is_array($data) && isset($data['status'])) ? (int) $data['status'] : 400;
            wp_send_json_error(['code' => $res->get_error_code(), 'message' => $res->get_error_message()], $status);
            return;
        }
        wp_send_json_success($res);
    }
}

if (function_exists('add_action')) {
    add_action('wp_ajax_hw_community_sprint_list', 'hw_ajax_community_sprint_list');
    add_action('wp_ajax_nopriv_hw_community_sprint_list', 'hw_ajax_community_sprint_list');
    add_action('wp_ajax_hw_community_sprint_start', 'hw_ajax_community_sprint_start');
    add_action('wp_ajax_hw_community_sprint_join', 'hw_ajax_community_sprint_join');
    add_action('wp_ajax_hw_community_sprint_log', 'hw_ajax_community_sprint_log');
}
