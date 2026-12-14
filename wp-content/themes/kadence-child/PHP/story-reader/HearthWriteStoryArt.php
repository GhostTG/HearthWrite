<?php
/**
 * Story page Art tab — fan submissions, screening, author approval.
 *
 * Public rows live only in hw_story_art_tab (created on explicit approve).
 * hw_art_submissions keeps full history, including declined/removed/held.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_STORY_ART_DB_VERSION')) {
    define('HW_STORY_ART_DB_VERSION', '1.1.0');
}

if (!defined('HW_STORY_ART_ARCHIVE_DAYS')) {
    define('HW_STORY_ART_ARCHIVE_DAYS', 75);
}

if (!function_exists('hw_story_art_table')) {
    function hw_story_art_table($suffix) {
        global $wpdb;
        $suffix = sanitize_key((string) $suffix);
        return $wpdb->prefix . $suffix;
    }
}

if (!function_exists('hw_story_art_install')) {
    function hw_story_art_install() {
        if (get_option('hw_story_art_db_v') === HW_STORY_ART_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $sub = hw_story_art_table('hw_art_submissions');
        $tab = hw_story_art_table('hw_story_art_tab');
        dbDelta("CREATE TABLE {$sub} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            story_id BIGINT UNSIGNED NOT NULL,
            submitter_id BIGINT UNSIGNED NOT NULL,
            image_ref BIGINT UNSIGNED NOT NULL DEFAULT 0,
            caption TEXT NULL,
            is_nsfw TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'pending',
            screen_status VARCHAR(24) NOT NULL DEFAULT 'pass',
            screen_reason VARCHAR(191) NOT NULL DEFAULT '',
            license_agreed_at DATETIME NULL,
            submitted_at DATETIME NOT NULL,
            reviewed_at DATETIME NULL,
            reviewed_by BIGINT UNSIGNED NULL,
            PRIMARY KEY (id),
            KEY idx_story_status (story_id, status, submitted_at),
            KEY idx_submitter (submitter_id, submitted_at),
            KEY idx_pending_age (status, submitted_at)
        ) {$charset};");
        dbDelta("CREATE TABLE {$tab} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            submission_id BIGINT UNSIGNED NOT NULL,
            story_id BIGINT UNSIGNED NOT NULL,
            display_order BIGINT NOT NULL DEFAULT 0,
            featured TINYINT(1) NOT NULL DEFAULT 0,
            published_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_submission (submission_id),
            KEY idx_story_order (story_id, display_order),
            KEY idx_story_published (story_id, published_at)
        ) {$charset};");
        update_option('hw_story_art_db_v', HW_STORY_ART_DB_VERSION, false);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_story_art_tab_enabled')) {
    function hw_story_art_tab_enabled() {
        return (bool) apply_filters('hw_story_art_tab_enabled', true);
    }
}

if (!function_exists('hw_story_art_is_author')) {
    function hw_story_art_is_author($story_id, $user_id = 0) {
        $story_id = absint($story_id);
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        if ($story_id <= 0 || $user_id <= 0) {
            return false;
        }
        if (user_can($user_id, 'manage_options')) {
            return true;
        }
        return (int) get_post_field('post_author', $story_id) === $user_id;
    }
}

if (!function_exists('hw_story_art_license_copy')) {
    /**
     * Plain-language license shown at submit time.
     *
     * @return list<string>
     */
    function hw_story_art_license_copy() {
        return [
            __('You keep ownership of your artwork.', 'default'),
            __('If the author approves it, you grant the author and Hearthwrite a license to display it on this story’s Art tab only.', 'default'),
            __('Approval is display permission only — it does not transfer ownership or grant any other rights.', 'default'),
            __('You can remove an approved piece from this story at any time from the Art tab.', 'default'),
        ];
    }
}

if (!function_exists('hw_story_art_can_submit')) {
    /**
     * @return array{ok:bool,message:string}
     */
    function hw_story_art_can_submit($user_id, $story_id) {
        $user_id = absint($user_id);
        $story_id = absint($story_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'message' => __('Sign in to submit artwork.', 'default')];
        }
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return ['ok' => false, 'message' => __('Invalid story.', 'default')];
        }
        if (function_exists('hw_account_email_is_verified') && !hw_account_email_is_verified($user_id)) {
            return ['ok' => false, 'message' => __('Confirm your email before submitting artwork.', 'default')];
        }
        if (function_exists('hw_calling_account_age_ok')) {
            $age = hw_calling_account_age_ok($user_id, 'art_submit');
            if (empty($age['ok'])) {
                $days = (int) apply_filters('hw_calling_min_account_age_days', 7, $user_id, 'art_submit');
                return [
                    'ok' => false,
                    'message' => sprintf(
                        /* translators: %d: days */
                        __('Accounts must be at least %d days old to submit story art.', 'default'),
                        max(1, $days)
                    ),
                ];
            }
        }
        if (function_exists('hw_story_art_is_banned') && hw_story_art_is_banned($story_id, $user_id)) {
            return [
                'ok' => false,
                'message' => __('You cannot submit artwork to this story.', 'default'),
            ];
        }
        return ['ok' => true, 'message' => ''];
    }
}

if (!function_exists('hw_story_art_banned_ids')) {
    /**
     * Story-scoped art bans (post meta) — stops further Art tab submissions only.
     *
     * @return list<int>
     */
    function hw_story_art_banned_ids($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return [];
        }
        $raw = get_post_meta($story_id, 'hw_story_art_banned', true);
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('absint', $raw))));
    }
}

if (!function_exists('hw_story_art_is_banned')) {
    function hw_story_art_is_banned($story_id, $user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        return in_array($user_id, hw_story_art_banned_ids($story_id), true);
    }
}

if (!function_exists('hw_story_art_ban_user')) {
    /**
     * @return bool
     */
    function hw_story_art_ban_user($story_id, $user_id, $actor_id = 0) {
        $story_id = absint($story_id);
        $user_id = absint($user_id);
        $actor_id = absint($actor_id) ?: get_current_user_id();
        if ($story_id <= 0 || $user_id <= 0 || !hw_story_art_is_author($story_id, $actor_id)) {
            return false;
        }
        if ((int) get_post_field('post_author', $story_id) === $user_id) {
            return false;
        }
        $ids = hw_story_art_banned_ids($story_id);
        if (!in_array($user_id, $ids, true)) {
            $ids[] = $user_id;
            update_post_meta($story_id, 'hw_story_art_banned', $ids);
        }
        return true;
    }
}

if (!function_exists('hw_story_art_unban_user')) {
    function hw_story_art_unban_user($story_id, $user_id, $actor_id = 0) {
        $story_id = absint($story_id);
        $user_id = absint($user_id);
        $actor_id = absint($actor_id) ?: get_current_user_id();
        if ($story_id <= 0 || $user_id <= 0 || !hw_story_art_is_author($story_id, $actor_id)) {
            return false;
        }
        $ids = array_values(array_filter(
            hw_story_art_banned_ids($story_id),
            static function ($id) use ($user_id) {
                return (int) $id !== $user_id;
            }
        ));
        update_post_meta($story_id, 'hw_story_art_banned', $ids);
        return true;
    }
}

if (!function_exists('hw_story_art_report_submitter')) {
    /**
     * Log an author report against a submission/submitter via community reports.
     *
     * @return bool
     */
    function hw_story_art_report_submitter($submission_id, $actor_id, $reason) {
        global $wpdb;
        $row = hw_story_art_get_submission($submission_id);
        if (!$row) {
            return false;
        }
        $actor_id = absint($actor_id);
        $story_id = (int) $row['story_id'];
        if (!hw_story_art_is_author($story_id, $actor_id)) {
            return false;
        }
        $reason = sanitize_text_field((string) $reason);
        if ($reason === '') {
            return false;
        }
        if (!function_exists('hw_community_table')) {
            return false;
        }
        $submitter = (int) $row['submitter_id'];
        $note = sprintf(
            /* translators: 1: user id, 2: story id, 3: reason */
            __('Art submitter #%1$d on story #%2$d: %3$s', 'default'),
            $submitter,
            $story_id,
            $reason
        );
        $wpdb->insert(
            hw_community_table('hw_community_reports'),
            [
                'target_type' => 'art_sub',
                'target_id' => (int) $row['id'],
                'reporter_user_id' => $actor_id,
                'reason' => substr($note, 0, 191),
                'status' => 'open',
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%d', '%d', '%s', '%s', '%s']
        );
        return (int) $wpdb->insert_id > 0;
    }
}

if (!function_exists('hw_story_art_submit_quota_ok')) {
    /**
     * Per-user per-story daily cap (queue-flooding).
     *
     * @return array{ok:bool,message:string}
     */
    function hw_story_art_submit_quota_ok($user_id, $story_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $story_id = absint($story_id);
        $max = max(1, (int) apply_filters('hw_story_art_daily_per_story', 3, $user_id, $story_id));
        $table = hw_story_art_table('hw_art_submissions');
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i
             WHERE submitter_id=%d AND story_id=%d AND submitted_at >= (NOW() - INTERVAL 1 DAY)",
            $table,
            $user_id,
            $story_id
        ));
        if ($count >= $max) {
            return [
                'ok' => false,
                'message' => sprintf(
                    /* translators: %d: submissions */
                    __('You can submit at most %d artworks to this story per day.', 'default'),
                    $max
                ),
            ];
        }
        return ['ok' => true, 'message' => ''];
    }
}

if (!function_exists('hw_story_art_screen_file')) {
    /**
     * Automated screening before the author queue.
     * Delegates to shared hw_media_screen_file() (HearthWriteMediaScreening.php).
     *
     * @return array{pass:bool,flagged:bool,held:bool,reason:string,provider:string}
     */
    function hw_story_art_screen_file($file_path) {
        if (!function_exists('hw_media_screen_file')) {
            $path = function_exists('kchw_hw_resolve_php_path')
                ? kchw_hw_resolve_php_path('HearthWriteMediaScreening.php')
                : dirname(__DIR__) . '/core/HearthWriteMediaScreening.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_media_screen_file')) {
            return [
                'pass' => false,
                'flagged' => false,
                'held' => true,
                'reason' => 'screening_unavailable',
                'provider' => 'none',
            ];
        }
        return hw_media_screen_file((string) $file_path, 'story_art');
    }
}

if (!function_exists('hw_story_art_screen_remote')) {
    /**
     * @deprecated Use hw_media_screen_remote().
     */
    function hw_story_art_screen_remote($file_path, $url, $api_user, $api_secret, $models) {
        if (!function_exists('hw_media_screen_remote')) {
            $path = function_exists('kchw_hw_resolve_php_path')
                ? kchw_hw_resolve_php_path('HearthWriteMediaScreening.php')
                : dirname(__DIR__) . '/core/HearthWriteMediaScreening.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_media_screen_remote')) {
            return [
                'pass' => false,
                'flagged' => false,
                'held' => true,
                'reason' => 'provider_unavailable',
                'provider' => 'remote',
            ];
        }
        return hw_media_screen_remote($file_path, $url, $api_user, $api_secret, $models, 'story_art');
    }
}

if (!function_exists('hw_story_art_notify_cadence')) {
    /** @return 'immediate'|'digest' */
    function hw_story_art_notify_cadence($user_id) {
        $raw = sanitize_key((string) get_user_meta(absint($user_id), 'hw_art_notify_cadence', true));
        return $raw === 'digest' ? 'digest' : 'immediate';
    }
}

if (!function_exists('hw_story_art_notify_author')) {
    function hw_story_art_notify_author($story_id, $submission_id, $kind = 'pending') {
        $story_id = absint($story_id);
        $author_id = (int) get_post_field('post_author', $story_id);
        if ($author_id <= 0 || !function_exists('hw_notifications_insert')) {
            return;
        }
        $key = 'user_' . $author_id;
        $type = $kind === 'pending' ? 'story_art_pending' : 'story_art_decision';
        if ($kind === 'pending' && hw_story_art_notify_cadence($author_id) === 'digest') {
            $pending = (int) get_user_meta($author_id, 'hw_art_digest_pending', true);
            update_user_meta($author_id, 'hw_art_digest_pending', $pending + 1);
            return;
        }
        $studio = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('art')
            : home_url('/studio/');
        $permalink = $story_id > 0 ? (string) get_permalink($story_id) : $studio;
        hw_notifications_insert($key, $type, $story_id, 0, [
            'submission_id' => absint($submission_id),
            'kind' => $kind,
            'story_title' => $story_id > 0 ? (string) get_the_title($story_id) : '',
            'title' => __('New artwork to review', 'default'),
            'url' => $permalink !== '' ? $permalink . '#art' : $studio,
        ]);
    }
}

if (!function_exists('hw_story_art_notify_submitter')) {
    function hw_story_art_notify_submitter($submitter_id, $story_id, $submission_id, $kind) {
        $submitter_id = absint($submitter_id);
        if ($submitter_id <= 0 || !function_exists('hw_notifications_insert')) {
            return;
        }
        $kind = sanitize_key((string) $kind);
        $permalink = absint($story_id) > 0 ? (string) get_permalink(absint($story_id)) : '';
        $title = $kind === 'approved'
            ? __('Your artwork was approved', 'default')
            : __('Your artwork was declined', 'default');
        hw_notifications_insert('user_' . $submitter_id, 'story_art_decision', absint($story_id), 0, [
            'submission_id' => absint($submission_id),
            'kind' => $kind,
            'story_title' => absint($story_id) > 0 ? (string) get_the_title(absint($story_id)) : '',
            'title' => $title,
            'url' => $permalink !== '' ? $permalink . '#art' : '',
        ]);
    }
}

if (!function_exists('hw_story_art_get_submission')) {
    /** @return array<string,mixed>|null */
    function hw_story_art_get_submission($id) {
        global $wpdb;
        $id = absint($id);
        if ($id <= 0) {
            return null;
        }
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE id=%d',
            hw_story_art_table('hw_art_submissions'),
            $id
        ), ARRAY_A);
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_story_art_public_rows')) {
    /**
     * Approved gallery, newest approval first.
     *
     * @return list<array<string,mixed>>
     */
    function hw_story_art_public_rows($story_id, $limit = 60) {
        global $wpdb;
        $story_id = absint($story_id);
        $limit = max(1, min(120, (int) $limit));
        if ($story_id <= 0) {
            return [];
        }
        $tab = hw_story_art_table('hw_story_art_tab');
        $sub = hw_story_art_table('hw_art_submissions');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT t.id AS tab_id, t.submission_id, t.story_id, t.published_at, t.display_order,
                    s.submitter_id, s.image_ref, s.caption, s.is_nsfw
             FROM %i t
             INNER JOIN %i s ON s.id = t.submission_id
             WHERE t.story_id=%d AND s.status='approved'
             ORDER BY t.published_at DESC, t.id DESC
             LIMIT %d",
            $tab,
            $sub,
            $story_id,
            $limit
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_story_art_pending_rows')) {
    /**
     * Author queue: screened-pass pending only.
     *
     * @return list<array<string,mixed>>
     */
    function hw_story_art_pending_rows($story_id, $limit = 40) {
        global $wpdb;
        $story_id = absint($story_id);
        $limit = max(1, min(100, (int) $limit));
        $table = hw_story_art_table('hw_art_submissions');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i
             WHERE story_id=%d AND status='pending' AND screen_status='pass'
             ORDER BY submitted_at ASC
             LIMIT %d",
            $table,
            $story_id,
            $limit
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_story_art_pending_for_author')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_story_art_pending_for_author($user_id, $limit = 50) {
        global $wpdb;
        $user_id = absint($user_id);
        $limit = max(1, min(100, (int) $limit));
        if ($user_id <= 0) {
            return [];
        }
        $ids = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => 100,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        $ids = array_map('intval', $ids ?: []);
        if (!$ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $table = hw_story_art_table('hw_art_submissions');
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i
                 WHERE story_id IN ({$placeholders}) AND status = %s AND screen_status = %s
                 ORDER BY submitted_at ASC
                 LIMIT %d",
                array_merge([$table], $ids, ['pending', 'pass', (int) $limit])
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_story_art_approve')) {
    function hw_story_art_approve($submission_id, $reviewer_id) {
        global $wpdb;
        $row = hw_story_art_get_submission($submission_id);
        if (!$row || (string) $row['status'] !== 'pending' || (string) $row['screen_status'] !== 'pass') {
            return false;
        }
        $now = current_time('mysql');
        $sub_t = hw_story_art_table('hw_art_submissions');
        $tab_t = hw_story_art_table('hw_story_art_tab');
        $updated = $wpdb->update(
            $sub_t,
            [
                'status' => 'approved',
                'reviewed_at' => $now,
                'reviewed_by' => absint($reviewer_id),
            ],
            ['id' => (int) $row['id']],
            ['%s', '%s', '%d'],
            ['%d']
        );
        if ($updated === false) {
            return false;
        }
        $wpdb->insert(
            $tab_t,
            [
                'submission_id' => (int) $row['id'],
                'story_id' => (int) $row['story_id'],
                'display_order' => time(),
                'featured' => 0,
                'published_at' => $now,
            ],
            ['%d', '%d', '%d', '%d', '%s']
        );
        hw_story_art_notify_submitter((int) $row['submitter_id'], (int) $row['story_id'], (int) $row['id'], 'approved');
        return true;
    }
}

if (!function_exists('hw_story_art_decline')) {
    function hw_story_art_decline($submission_id, $reviewer_id) {
        global $wpdb;
        $row = hw_story_art_get_submission($submission_id);
        if (!$row || (string) $row['status'] !== 'pending') {
            return false;
        }
        $wpdb->update(
            hw_story_art_table('hw_art_submissions'),
            [
                'status' => 'declined',
                'reviewed_at' => current_time('mysql'),
                'reviewed_by' => absint($reviewer_id),
            ],
            ['id' => (int) $row['id']],
            ['%s', '%s', '%d'],
            ['%d']
        );
        hw_story_art_notify_submitter((int) $row['submitter_id'], (int) $row['story_id'], (int) $row['id'], 'declined');
        return true;
    }
}

if (!function_exists('hw_story_art_remove')) {
    /**
     * Submitter self-remove or author unpublish.
     */
    function hw_story_art_remove($submission_id, $actor_id) {
        global $wpdb;
        $row = hw_story_art_get_submission($submission_id);
        if (!$row || (string) $row['status'] !== 'approved') {
            return false;
        }
        $actor_id = absint($actor_id);
        $is_submitter = (int) $row['submitter_id'] === $actor_id;
        $is_author = hw_story_art_is_author((int) $row['story_id'], $actor_id);
        if (!$is_submitter && !$is_author) {
            return false;
        }
        $wpdb->update(
            hw_story_art_table('hw_art_submissions'),
            [
                'status' => 'removed',
                'reviewed_at' => current_time('mysql'),
                'reviewed_by' => $actor_id,
            ],
            ['id' => (int) $row['id']],
            ['%s', '%s', '%d'],
            ['%d']
        );
        $wpdb->delete(
            hw_story_art_table('hw_story_art_tab'),
            ['submission_id' => (int) $row['id']],
            ['%d']
        );
        return true;
    }
}

if (!function_exists('hw_story_art_unpublish_tab')) {
    function hw_story_art_unpublish_tab($tab_id, $actor_id) {
        global $wpdb;
        $tab_id = absint($tab_id);
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT submission_id FROM %i WHERE id=%d',
            hw_story_art_table('hw_story_art_tab'),
            $tab_id
        ), ARRAY_A);
        if (!$row) {
            return false;
        }
        return hw_story_art_remove((int) $row['submission_id'], $actor_id);
    }
}

if (!function_exists('hw_story_art_cron_bootstrap')) {
    function hw_story_art_cron_bootstrap() {
        if (!wp_next_scheduled('hw_story_art_daily_tick')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'hw_story_art_daily_tick');
        }
    }
}
add_action('init', 'hw_story_art_cron_bootstrap', 20);

if (!function_exists('hw_story_art_daily_tick')) {
    function hw_story_art_daily_tick() {
        global $wpdb;
        $days = max(30, (int) apply_filters('hw_story_art_archive_days', HW_STORY_ART_ARCHIVE_DAYS));
        $table = hw_story_art_table('hw_art_submissions');
        $wpdb->query($wpdb->prepare(
            "UPDATE %i
             SET status='auto_archived', reviewed_at=NOW()
             WHERE status='pending' AND screen_status='pass'
               AND submitted_at < (NOW() - INTERVAL %d DAY)",
            $table,
            $days
        ));

        if (!function_exists('hw_notifications_insert')) {
            return;
        }
        $users = $wpdb->get_col(
            "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key='hw_art_digest_pending' AND CAST(meta_value AS UNSIGNED) > 0"
        );
        foreach ((array) $users as $uid) {
            $uid = absint($uid);
            if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only($uid)) {
                // Nobody can sign in to review; drop the counter instead of notifying.
                delete_user_meta($uid, 'hw_art_digest_pending');
                continue;
            }
            $n = (int) get_user_meta($uid, 'hw_art_digest_pending', true);
            if ($n <= 0) {
                continue;
            }
            $studio = function_exists('hw_author_dashboard_panel_url')
                ? hw_author_dashboard_panel_url('art')
                : home_url('/studio/');
            hw_notifications_insert('user_' . $uid, 'story_art_pending', 0, 0, [
                'digest' => 1,
                'count' => $n,
                'title' => sprintf(
                    /* translators: %d: pending count */
                    _n('%d artwork waiting for review', '%d artworks waiting for review', $n, 'default'),
                    $n
                ),
                'url' => $studio,
            ]);
            delete_user_meta($uid, 'hw_art_digest_pending');
        }
    }
}
add_action('hw_story_art_daily_tick', 'hw_story_art_daily_tick');

if (!function_exists('hw_story_art_render_tab')) {
    function hw_story_art_render_tab($story_id) {
        $story_id = absint($story_id);
        $uid = get_current_user_id();
        $is_author = hw_story_art_is_author($story_id, $uid);
        $public = hw_story_art_public_rows($story_id);
        $pending = $is_author ? hw_story_art_pending_rows($story_id) : [];
        $gate = hw_story_art_can_submit($uid, $story_id);
        $license = hw_story_art_license_copy();
        ob_start();
        ?>
        <div class="hw-story-art" data-hw-story-art data-story-id="<?php echo esc_attr((string) $story_id); ?>">
            <?php if ($is_author) : ?>
                <div class="hw-card hw-story-art__queue">
                    <div class="hw-story-art__queue-head">
                        <h3><?php esc_html_e('Review queue', 'default'); ?></h3>
                        <label class="hw-story-art__cadence">
                            <span><?php esc_html_e('Notify me', 'default'); ?></span>
                            <select data-hw-art-cadence>
                                <option value="immediate" <?php selected(hw_story_art_notify_cadence($uid), 'immediate'); ?>><?php esc_html_e('On each submission', 'default'); ?></option>
                                <option value="digest" <?php selected(hw_story_art_notify_cadence($uid), 'digest'); ?>><?php esc_html_e('Daily digest', 'default'); ?></option>
                            </select>
                        </label>
                    </div>
                    <p class="hw-story-art__lede"><?php esc_html_e('Approve or decline submissions here. Use Stop submissions on a piece to block that member from sending more art to this story.', 'default'); ?></p>
                    <?php if (!$pending) : ?>
                        <p class="hw-empty"><?php esc_html_e('No pending submissions.', 'default'); ?></p>
                    <?php else : ?>
                        <ul class="hw-story-art__queue-list">
                            <?php foreach ($pending as $row) :
                                echo hw_story_art_render_queue_item($row); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="hw-story-art__head">
                <h2 class="hw-story-panel__title"><?php esc_html_e('Fan art', 'default'); ?></h2>
                <button type="button" class="cbtn hw-story-art__submit-btn" data-hw-action="open-art-submit-modal">
                    <?php esc_html_e('Submit art', 'default'); ?>
                </button>
            </div>

            <div class="hw-story-art__gallery">
                <?php if (!$public) : ?>
                    <p class="hw-empty"><?php esc_html_e('Nothing approved yet.', 'default'); ?></p>
                <?php else : ?>
                    <ul class="hw-story-art__grid">
                        <?php foreach ($public as $row) :
                            echo hw_story_art_render_public_item($row, $uid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="hw-review-modal" data-hw-art-submit-modal aria-hidden="true">
                <div class="hw-review-modal-backdrop" data-hw-action="close-art-submit-modal"></div>
                <div class="hw-review-modal-panel hw-story-detail-modal-panel">
                    <div class="hw-review-modal-head">
                        <h2><?php esc_html_e('Submit artwork', 'default'); ?></h2>
                        <button type="button" data-hw-action="close-art-submit-modal" aria-label="<?php echo esc_attr__('Close', 'default'); ?>">
                            <?php echo function_exists('hw_story_hero_safe_icon') ? hw_story_hero_safe_icon('close') : '×'; ?>
                        </button>
                    </div>
                    <div class="hw-story-detail-modal-body hw-story-art__submit">
                        <?php if ($uid <= 0) : ?>
                            <p><?php esc_html_e('Sign in to submit artwork for this story.', 'default'); ?></p>
                        <?php elseif (empty($gate['ok'])) : ?>
                            <p class="hw-story-art__gate"><?php echo esc_html($gate['message']); ?></p>
                        <?php else : ?>
                            <form class="hw-story-art__form" data-hw-art-form enctype="multipart/form-data">
                                <label class="hw-story-art__file">
                                    <span><?php esc_html_e('Image (JPG, PNG, or WebP, 8MB max)', 'default'); ?></span>
                                    <input type="file" name="artwork" accept="image/jpeg,image/png,image/webp" required>
                                </label>
                                <label class="hw-story-art__caption">
                                    <span><?php esc_html_e('Caption (optional)', 'default'); ?></span>
                                    <textarea name="caption" maxlength="280" rows="2" placeholder="<?php echo esc_attr__('A short note for readers', 'default'); ?>"></textarea>
                                </label>
                                <label class="hw-story-art__agree hw-story-art__nsfw">
                                    <input type="checkbox" name="is_nsfw" value="1">
                                    <span><?php esc_html_e('Mark as NSFW — blur this image on the Art board until viewers click to reveal it.', 'default'); ?></span>
                                </label>
                                <fieldset class="hw-story-art__license">
                                    <legend><?php esc_html_e('Rights & display license', 'default'); ?></legend>
                                    <ul>
                                        <?php foreach ($license as $line) : ?>
                                            <li><?php echo esc_html($line); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                    <label class="hw-story-art__agree">
                                        <input type="checkbox" name="license_agreed" value="1" required>
                                        <span><?php esc_html_e('I have read this and agree.', 'default'); ?></span>
                                    </label>
                                </fieldset>
                                <button class="hw-primary-btn" type="submit"><?php esc_html_e('Submit for review', 'default'); ?></button>
                                <p class="hw-form-message" data-hw-art-message></p>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php
            $banned_ids = $is_author ? hw_story_art_banned_ids($story_id) : [];
            if ($is_author && $banned_ids) :
                ?>
                <div class="hw-card hw-story-art__bans">
                    <h3><?php esc_html_e('Blocked from Art', 'default'); ?></h3>
                    <p class="hw-story-art__lede"><?php esc_html_e('These members cannot submit more artwork to this story.', 'default'); ?></p>
                    <ul class="hw-story-art__ban-list">
                        <?php foreach ($banned_ids as $banned_id) :
                            $bu = get_userdata($banned_id);
                            $bname = $bu ? $bu->display_name : __('Unknown', 'default');
                            $burl = function_exists('hw_profile_url_for_user') ? hw_profile_url_for_user($banned_id) : '';
                            ?>
                            <li class="hw-story-art__ban-item">
                                <span>
                                    <?php if ($burl) : ?>
                                        <a href="<?php echo esc_url($burl); ?>"><?php echo esc_html($bname); ?></a>
                                    <?php else : ?>
                                        <?php echo esc_html($bname); ?>
                                    <?php endif; ?>
                                </span>
                                <button type="button" class="hw-story-art__btn" data-hw-action="art-unban-user" data-story-id="<?php echo esc_attr((string) $story_id); ?>" data-submitter-id="<?php echo esc_attr((string) $banned_id); ?>"><?php esc_html_e('Allow again', 'default'); ?></button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="hw-story-art__lightbox" data-hw-art-lightbox aria-hidden="true">
                <div class="hw-story-art__lightbox-backdrop" data-hw-action="art-close-lightbox"></div>
                <div class="hw-story-art__lightbox-panel" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Artwork preview', 'default'); ?>">
                    <button type="button" class="hw-story-art__lightbox-close" data-hw-action="art-close-lightbox" aria-label="<?php echo esc_attr__('Close', 'default'); ?>">×</button>
                    <img class="hw-story-art__lightbox-image" data-hw-art-lightbox-img alt="">
                    <p class="hw-story-art__lightbox-caption" data-hw-art-lightbox-caption hidden></p>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_story_art_render_queue_item')) {
    function hw_story_art_render_queue_item(array $row) {
        $id = (int) ($row['id'] ?? 0);
        $story_id = (int) ($row['story_id'] ?? 0);
        $submitter = absint($row['submitter_id'] ?? 0);
        $user = $submitter ? get_userdata($submitter) : null;
        $name = $user ? $user->display_name : __('Unknown', 'default');
        $profile = function_exists('hw_profile_url_for_user') ? hw_profile_url_for_user($submitter) : '';
        $thumb = $row['image_ref'] ? wp_get_attachment_image((int) $row['image_ref'], 'medium', false, ['class' => 'hw-story-art__thumb']) : '';
        $banned = $story_id > 0 && $submitter > 0 && hw_story_art_is_banned($story_id, $submitter);
        $is_nsfw = !empty($row['is_nsfw']);
        ob_start();
        ?>
        <li class="hw-story-art__queue-item" data-submission-id="<?php echo esc_attr((string) $id); ?>" data-submitter-id="<?php echo esc_attr((string) $submitter); ?>" data-story-id="<?php echo esc_attr((string) $story_id); ?>">
            <div class="hw-story-art__queue-media"><?php echo $thumb; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
            <div class="hw-story-art__queue-meta">
                <p class="hw-story-art__who">
                    <?php if ($profile) : ?>
                        <a href="<?php echo esc_url($profile); ?>"><?php echo esc_html($name); ?></a>
                    <?php else : ?>
                        <?php echo esc_html($name); ?>
                    <?php endif; ?>
                    <?php if ($is_nsfw) : ?>
                        <span class="hw-story-art__nsfw-badge"><?php esc_html_e('NSFW', 'default'); ?></span>
                    <?php endif; ?>
                    <time datetime="<?php echo esc_attr((string) ($row['submitted_at'] ?? '')); ?>"><?php echo esc_html((string) ($row['submitted_at'] ?? '')); ?></time>
                </p>
                <?php if (!empty($row['caption'])) : ?>
                    <p class="hw-story-art__caption"><?php echo esc_html((string) $row['caption']); ?></p>
                <?php endif; ?>
                <div class="hw-story-art__actions">
                    <button type="button" class="hw-primary-btn" data-hw-action="art-approve" data-submission-id="<?php echo esc_attr((string) $id); ?>"><?php esc_html_e('Approve', 'default'); ?></button>
                    <button type="button" class="hw-story-art__btn" data-hw-action="art-decline" data-submission-id="<?php echo esc_attr((string) $id); ?>"><?php esc_html_e('Decline', 'default'); ?></button>
                    <button type="button" class="hw-story-art__btn" data-hw-action="art-report-user" data-submission-id="<?php echo esc_attr((string) $id); ?>" data-submitter-id="<?php echo esc_attr((string) $submitter); ?>"><?php esc_html_e('Report user', 'default'); ?></button>
                    <?php if (!$banned) : ?>
                        <button type="button" class="hw-story-art__btn hw-story-art__btn--danger" data-hw-action="art-ban-user" data-submission-id="<?php echo esc_attr((string) $id); ?>" data-story-id="<?php echo esc_attr((string) $story_id); ?>" data-submitter-id="<?php echo esc_attr((string) $submitter); ?>"><?php esc_html_e('Stop submissions', 'default'); ?></button>
                    <?php else : ?>
                        <span class="hw-story-art__gate"><?php esc_html_e('Already blocked from this story’s Art tab.', 'default'); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </li>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_story_art_render_public_item')) {
    function hw_story_art_render_public_item(array $row, $viewer_id) {
        $tab_id = (int) ($row['tab_id'] ?? 0);
        $submission_id = (int) ($row['submission_id'] ?? 0);
        $submitter = absint($row['submitter_id'] ?? 0);
        $user = $submitter ? get_userdata($submitter) : null;
        $name = $user ? $user->display_name : __('Unknown', 'default');
        $profile = function_exists('hw_profile_url_for_user') ? hw_profile_url_for_user($submitter) : '';
        $attachment_id = absint($row['image_ref'] ?? 0);
        $img = $attachment_id ? wp_get_attachment_image($attachment_id, 'large', false, ['class' => 'hw-story-art__image']) : '';
        $full_url = $attachment_id ? (string) wp_get_attachment_image_url($attachment_id, 'full') : '';
        if ($full_url === '' && $attachment_id) {
            $full_url = (string) wp_get_attachment_url($attachment_id);
        }
        $caption = isset($row['caption']) ? (string) $row['caption'] : '';
        $story_id = (int) ($row['story_id'] ?? 0);
        $is_author = $viewer_id > 0 && hw_story_art_is_author($story_id, $viewer_id);
        $can_remove = $viewer_id > 0 && ($submitter === (int) $viewer_id || $is_author);
        $is_nsfw = !empty($row['is_nsfw']);
        $blur_for_viewer = $is_nsfw && !$is_author && $submitter !== (int) $viewer_id;
        $show_menu = $viewer_id > 0;
        ob_start();
        ?>
        <li class="hw-story-art__item<?php echo $blur_for_viewer ? ' is-nsfw' : ''; ?>" data-tab-id="<?php echo esc_attr((string) $tab_id); ?>" data-submission-id="<?php echo esc_attr((string) $submission_id); ?>" data-submitter-id="<?php echo esc_attr((string) $submitter); ?>" data-story-id="<?php echo esc_attr((string) $story_id); ?>"<?php echo $is_nsfw ? ' data-nsfw="1"' : ''; ?>>
            <figure class="hw-story-art__figure">
                <?php if ($blur_for_viewer) : ?>
                    <div
                        class="hw-story-art__nsfw-wrap is-blurred"
                        data-hw-art-nsfw
                        data-full-src="<?php echo esc_url($full_url); ?>"
                        data-caption="<?php echo esc_attr($caption); ?>"
                    >
                        <?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <button type="button" class="hw-story-art__nsfw-reveal" data-hw-action="art-reveal-nsfw">
                            <?php esc_html_e('NSFW — click to reveal', 'default'); ?>
                        </button>
                    </div>
                <?php else : ?>
                    <button
                        type="button"
                        class="hw-story-art__open"
                        data-hw-action="art-open-lightbox"
                        data-full-src="<?php echo esc_url($full_url); ?>"
                        data-caption="<?php echo esc_attr($caption); ?>"
                        aria-label="<?php echo esc_attr__('View larger artwork', 'default'); ?>"
                    >
                        <?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </button>
                    <?php if ($is_nsfw) : ?>
                        <span class="hw-story-art__nsfw-badge"><?php esc_html_e('NSFW', 'default'); ?></span>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($show_menu) : ?>
                    <div class="hw-story-art__menu">
                        <button
                            type="button"
                            class="hw-story-art__menu-toggle"
                            data-hw-action="art-menu-toggle"
                            aria-expanded="false"
                            aria-haspopup="true"
                            aria-label="<?php echo esc_attr__('Artwork options', 'default'); ?>"
                        >
                            <span aria-hidden="true">⋯</span>
                        </button>
                        <div class="hw-story-art__menu-panel" hidden role="menu">
                            <?php if ($viewer_id > 0) : ?>
                                <button type="button" role="menuitem" class="hw-story-art__menu-item" data-hw-action="art-report" data-tab-id="<?php echo esc_attr((string) $tab_id); ?>"><?php esc_html_e('Report', 'default'); ?></button>
                            <?php endif; ?>
                            <?php if ($is_author && $submitter > 0) : ?>
                                <button type="button" role="menuitem" class="hw-story-art__menu-item" data-hw-action="art-report-user" data-submission-id="<?php echo esc_attr((string) $submission_id); ?>" data-submitter-id="<?php echo esc_attr((string) $submitter); ?>" data-story-id="<?php echo esc_attr((string) $story_id); ?>"><?php esc_html_e('Report user', 'default'); ?></button>
                            <?php endif; ?>
                            <?php if ($can_remove) : ?>
                                <button type="button" role="menuitem" class="hw-story-art__menu-item hw-story-art__menu-item--danger" data-hw-action="art-remove" data-submission-id="<?php echo esc_attr((string) $submission_id); ?>"><?php esc_html_e('Remove', 'default'); ?></button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <figcaption>
                    <?php if ($caption !== '') : ?>
                        <span class="hw-story-art__caption"><?php echo esc_html($caption); ?></span>
                    <?php endif; ?>
                    <span class="hw-story-art__by">
                        <?php esc_html_e('Art by', 'default'); ?>
                        <?php if ($profile) : ?>
                            <a href="<?php echo esc_url($profile); ?>"><?php echo esc_html($name); ?></a>
                        <?php else : ?>
                            <?php echo esc_html($name); ?>
                        <?php endif; ?>
                    </span>
                </figcaption>
            </figure>
        </li>
        <?php
        return (string) ob_get_clean();
    }
}

add_action('wp_ajax_hw_story_art_submit', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $uid = get_current_user_id();
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($uid)) {
        wp_send_json_error(['message' => __('Your account cannot submit art right now.', 'default')], 403);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $gate = hw_story_art_can_submit($uid, $story_id);
    if (empty($gate['ok'])) {
        wp_send_json_error(['message' => $gate['message']], 403);
    }
    $quota = hw_story_art_submit_quota_ok($uid, $story_id);
    if (empty($quota['ok'])) {
        wp_send_json_error(['message' => $quota['message']], 429);
    }
    $agreed = isset($_POST['license_agreed']) && sanitize_key(wp_unslash((string) $_POST['license_agreed'])) === '1';
    if (!$agreed) {
        wp_send_json_error(['message' => __('You must agree to the display license.', 'default')], 400);
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- upload validated via is_uploaded_file, hw_story_art_screen_file, and media_handle_upload.
    if (empty($_FILES['artwork']) || !isset($_FILES['artwork']['tmp_name']) || !is_uploaded_file($_FILES['artwork']['tmp_name'])) {
        wp_send_json_error(['message' => __('No image received.', 'default')], 400);
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- upload array validated below and handled by media_handle_upload.
    $file = $_FILES['artwork'];
    if ((int) ($file['size'] ?? 0) > 8 * 1024 * 1024) {
        wp_send_json_error(['message' => __('Image must be 8MB or smaller.', 'default')], 400);
    }
    $screen = hw_story_art_screen_file((string) $file['tmp_name']);
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $attachment_id = media_handle_upload('artwork', $story_id);
    if (is_wp_error($attachment_id)) {
        wp_send_json_error(['message' => $attachment_id->get_error_message()], 400);
    }
    $caption = isset($_POST['caption']) ? sanitize_textarea_field(wp_unslash((string) $_POST['caption'])) : '';
    if (strlen($caption) > 280) {
        $caption = substr($caption, 0, 280);
    }
    $pattern = function_exists('hw_moderation_scan_text')
        ? hw_moderation_scan_text($caption)
        : ['flagged' => false, 'reason' => '', 'matches' => []];
    $is_nsfw = isset($_POST['is_nsfw']) && sanitize_key(wp_unslash((string) $_POST['is_nsfw'])) === '1' ? 1 : 0;
    $status = 'pending';
    $screen_status = 'pass';
    $screen_reason = sanitize_text_field((string) ($screen['reason'] ?? ''));
    $screen_failed = !empty($screen['flagged']) || !empty($screen['held']) || empty($screen['pass']);
    if ($screen_failed || !empty($pattern['flagged'])) {
        $status = 'held';
        if ($screen_failed) {
            $screen_status = !empty($screen['flagged']) ? 'flagged' : 'held';
        } else {
            $screen_status = 'held';
            $screen_reason = sanitize_text_field((string) ($pattern['reason'] ?? 'pattern'));
        }
    }
    global $wpdb;
    $wpdb->insert(
        hw_story_art_table('hw_art_submissions'),
        [
            'story_id' => $story_id,
            'submitter_id' => $uid,
            'image_ref' => (int) $attachment_id,
            'caption' => $caption,
            'is_nsfw' => $is_nsfw,
            'status' => $status,
            'screen_status' => $screen_status,
            'screen_reason' => $screen_reason,
            'license_agreed_at' => current_time('mysql'),
            'submitted_at' => current_time('mysql'),
        ],
        ['%d', '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s']
    );
    $id = (int) $wpdb->insert_id;
    $thumb = (string) wp_get_attachment_image_url((int) $attachment_id, 'medium');
    $preview = [
        'title' => sprintf(/* translators: %d: story id */ __('Story art #%d', 'default'), $story_id),
        'excerpt' => $caption,
        'thumb' => $thumb,
        'url' => (string) get_permalink($story_id),
    ];
    if ($status === 'held' && function_exists('hw_moderation_enqueue_screening')) {
        if ($screen_failed) {
            hw_moderation_enqueue_screening('story_art', 'art_sub:' . $id, $uid, $screen, $preview, [
                'submission_id' => $id,
                'story_id' => $story_id,
                'attachment_id' => (int) $attachment_id,
            ]);
        }
        if (!empty($pattern['flagged']) && function_exists('hw_moderation_enqueue_pattern')) {
            hw_moderation_enqueue_pattern('story_art', 'art_sub:' . $id, $uid, $pattern, $preview, [
                'submission_id' => $id,
                'story_id' => $story_id,
            ]);
        }
        if (function_exists('hw_moderation_hold_attachment')) {
            hw_moderation_hold_attachment((int) $attachment_id, $screen_reason);
        }
    }
    if ($status === 'pending') {
        hw_story_art_notify_author($story_id, $id, 'pending');
        wp_send_json_success([
            'ok' => true,
            'message' => __('Submitted. The author will review it privately.', 'default'),
        ]);
    }
    wp_send_json_success([
        'ok' => true,
        'message' => __('Submitted for platform review. It will not appear in the author’s queue.', 'default'),
        'held' => true,
    ]);
});

add_action('wp_ajax_hw_story_art_review', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $uid = get_current_user_id();
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $decision = isset($_POST['decision']) ? sanitize_key(wp_unslash((string) $_POST['decision'])) : '';
    $row = hw_story_art_get_submission($submission_id);
    if (!$row) {
        wp_send_json_error(['message' => __('Missing submission', 'default')], 404);
    }
    if (!hw_story_art_is_author((int) $row['story_id'], $uid)) {
        wp_send_json_error(['message' => __('Forbidden', 'default')], 403);
    }
    if ($decision === 'approve') {
        if (!hw_story_art_approve($submission_id, $uid)) {
            wp_send_json_error(['message' => __('Could not approve.', 'default')], 400);
        }
        wp_send_json_success(['ok' => true, 'status' => 'approved']);
    }
    if ($decision === 'decline') {
        if (!hw_story_art_decline($submission_id, $uid)) {
            wp_send_json_error(['message' => __('Could not decline.', 'default')], 400);
        }
        wp_send_json_success(['ok' => true, 'status' => 'declined']);
    }
    wp_send_json_error(['message' => __('Invalid decision', 'default')], 400);
});

add_action('wp_ajax_hw_story_art_remove', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $uid = get_current_user_id();
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    if (!hw_story_art_remove($submission_id, $uid)) {
        wp_send_json_error(['message' => __('Could not remove.', 'default')], 400);
    }
    wp_send_json_success(['ok' => true]);
});

add_action('wp_ajax_hw_story_art_notify_pref', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $cadence = isset($_POST['cadence']) ? sanitize_key(wp_unslash((string) $_POST['cadence'])) : 'immediate';
    if (!in_array($cadence, ['immediate', 'digest'], true)) {
        wp_send_json_error(['message' => __('Invalid cadence', 'default')], 400);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if ($story_id > 0 && !hw_story_art_is_author($story_id)) {
        wp_send_json_error(['message' => __('Forbidden', 'default')], 403);
    }
    update_user_meta(get_current_user_id(), 'hw_art_notify_cadence', $cadence);
    wp_send_json_success(['ok' => true, 'cadence' => $cadence]);
});

add_action('wp_ajax_hw_story_art_mod', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $uid = get_current_user_id();
    $mod = isset($_POST['mod']) ? sanitize_key(wp_unslash((string) $_POST['mod'])) : '';
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    $reason = isset($_POST['reason']) ? sanitize_text_field(wp_unslash((string) $_POST['reason'])) : '';
    $decline = isset($_POST['decline']) && sanitize_key(wp_unslash((string) $_POST['decline'])) === '1';

    if ($submission_id > 0) {
        $row = hw_story_art_get_submission($submission_id);
        if (!$row) {
            wp_send_json_error(['message' => __('Missing submission', 'default')], 404);
        }
        $story_id = (int) $row['story_id'];
        if ($user_id <= 0) {
            $user_id = (int) $row['submitter_id'];
        }
    }

    if ($story_id <= 0 || !hw_story_art_is_author($story_id, $uid)) {
        wp_send_json_error(['message' => __('Forbidden', 'default')], 403);
    }

    if ($mod === 'report_user') {
        if ($submission_id <= 0 || $reason === '') {
            wp_send_json_error(['message' => __('Reason required.', 'default')], 400);
        }
        if (!hw_story_art_report_submitter($submission_id, $uid, $reason)) {
            wp_send_json_error(['message' => __('Could not file report.', 'default')], 400);
        }
        if ($decline && (string) ($row['status'] ?? '') === 'pending') {
            hw_story_art_decline($submission_id, $uid);
        }
        wp_send_json_success(['ok' => true, 'reported' => true]);
    }

    if ($mod === 'ban_user') {
        if ($user_id <= 0) {
            wp_send_json_error(['message' => __('Missing user', 'default')], 400);
        }
        if (!hw_story_art_ban_user($story_id, $user_id, $uid)) {
            wp_send_json_error(['message' => __('Could not block user.', 'default')], 400);
        }
        if ($submission_id > 0 && $decline && isset($row) && (string) ($row['status'] ?? '') === 'pending') {
            hw_story_art_decline($submission_id, $uid);
        }
        if ($reason !== '' && $submission_id > 0) {
            hw_story_art_report_submitter($submission_id, $uid, $reason);
        }
        wp_send_json_success(['ok' => true, 'banned' => true]);
    }

    if ($mod === 'unban_user') {
        if ($user_id <= 0) {
            wp_send_json_error(['message' => __('Missing user', 'default')], 400);
        }
        if (!hw_story_art_unban_user($story_id, $user_id, $uid)) {
            wp_send_json_error(['message' => __('Could not restore access.', 'default')], 400);
        }
        wp_send_json_success(['ok' => true, 'banned' => false]);
    }

    wp_send_json_error(['message' => __('Invalid moderation action', 'default')], 400);
});
