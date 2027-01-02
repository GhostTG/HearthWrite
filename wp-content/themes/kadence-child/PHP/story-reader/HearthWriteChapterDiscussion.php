<?php
/**
 * Per-chapter discussion: comments, votes, emoji reactions (custom tables + AJAX).
 * Loaded after HearthWriteCoreSystems.php (uses hw_table_name, hw_current_user_or_guest_key).
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_CHAPTER_DISCUSSION_DB_VERSION')) {
    define('HW_CHAPTER_DISCUSSION_DB_VERSION', '1.3.0');
}

/**
 * Install / upgrade chapter discussion tables (dbDelta).
 */
function hw_chapter_discussion_install_tables() {
    $installed = get_option('hw_chapter_discussion_db_v', '');
    if ($installed === HW_CHAPTER_DISCUSSION_DB_VERSION) {
        return;
    }

    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset = $wpdb->get_charset_collate();
    $comments = hw_table_name('hw_chapter_comments');
    $votes = hw_table_name('hw_chapter_comment_votes');
    $emoji = hw_table_name('hw_chapter_emoji_reactions');
    $polls = hw_table_name('hw_chapter_poll_votes');
    $mutes = hw_table_name('hw_story_comment_mutes');

    $sql_comments = "CREATE TABLE {$comments} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        chapter_id BIGINT UNSIGNED NOT NULL,
        story_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reader_key VARCHAR(191) NOT NULL,
        parent_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        paragraph_index INT NOT NULL DEFAULT -1,
        paragraph_quote VARCHAR(180) NOT NULL DEFAULT '',
        content LONGTEXT NOT NULL,
        up_count INT UNSIGNED NOT NULL DEFAULT 0,
        down_count INT UNSIGNED NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'approved',
        is_pinned TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
        moderated_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        moderated_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        PRIMARY KEY (id),
        KEY idx_chapter_created (chapter_id, created_at),
        KEY idx_chapter_para (chapter_id, paragraph_index),
        KEY idx_story_created (story_id, created_at),
        KEY idx_parent (parent_id),
        KEY idx_user (user_id),
        KEY idx_reader (reader_key(64)),
        KEY idx_chapter_status_created (chapter_id, status, created_at),
        KEY idx_chapter_pinned (chapter_id, is_pinned, created_at)
    ) {$charset};";

    $sql_votes = "CREATE TABLE {$votes} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        comment_id BIGINT UNSIGNED NOT NULL,
        chapter_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reader_key VARCHAR(191) NOT NULL,
        vote TINYINT NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_comment_reader (comment_id, reader_key(120)),
        KEY idx_chapter (chapter_id)
    ) {$charset};";

    $sql_emoji = "CREATE TABLE {$emoji} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        chapter_id BIGINT UNSIGNED NOT NULL,
        story_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reader_key VARCHAR(191) NOT NULL,
        emoji VARCHAR(32) NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_chapter_reader (chapter_id, reader_key(120)),
        KEY idx_story (story_id),
        KEY idx_emoji (emoji(16))
    ) {$charset};";

    $sql_polls = "CREATE TABLE {$polls} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        chapter_id BIGINT UNSIGNED NOT NULL,
        story_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reader_key VARCHAR(191) NOT NULL,
        option_index TINYINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_poll_reader (chapter_id, reader_key(120)),
        KEY idx_chapter_opt (chapter_id, option_index)
    ) {$charset};";

    $sql_mutes = "CREATE TABLE {$mutes} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        story_id BIGINT UNSIGNED NOT NULL,
        muted_user_id BIGINT UNSIGNED NOT NULL,
        muted_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reason VARCHAR(160) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_story_muted (story_id, muted_user_id),
        KEY idx_muted_user (muted_user_id)
    ) {$charset};";

    dbDelta($sql_comments);
    dbDelta($sql_votes);
    dbDelta($sql_emoji);
    dbDelta($sql_polls);
    dbDelta($sql_mutes);

    update_option('hw_chapter_discussion_db_v', HW_CHAPTER_DISCUSSION_DB_VERSION, false);
}

if (!function_exists('hw_chapter_discussion_ensure_para_columns')) {
    /**
     * Runtime safety check ensuring paragraph_index and paragraph_quote exist on hw_chapter_comments.
     * @return void
     */
    function hw_chapter_discussion_ensure_para_columns() {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        if (function_exists('hw_schema_is_current') && hw_schema_is_current()) {
            return;
        }
        if (get_option('hw_chapter_discussion_db_v', '') === HW_CHAPTER_DISCUSSION_DB_VERSION) {
            return;
        }
        hw_chapter_discussion_install_tables();
        global $wpdb;
        $table = hw_table_name('hw_chapter_comments');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            hw_chapter_discussion_install_tables();
            return;
        }
        $has_idx = (bool) $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, 'paragraph_index'));
        if (!$has_idx) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query($wpdb->prepare(
                "ALTER TABLE %i ADD COLUMN paragraph_index INT NOT NULL DEFAULT -1 AFTER parent_id, ADD COLUMN paragraph_quote VARCHAR(180) NOT NULL DEFAULT '' AFTER paragraph_index",
                $table
            ));
        }
    }
}

if (!function_exists('hw_chapter_discussion_paragraph_counts')) {
    /**
     * Return approved comment counts keyed by 0-based paragraph_index for a chapter.
     *
     * @param int $chapter_id
     * @return array<int,int>
     */
    function hw_chapter_discussion_paragraph_counts($chapter_id) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0 || !function_exists('hw_table_name')) {
            return [];
        }
        hw_chapter_discussion_ensure_para_columns();
        global $wpdb;
        $table = hw_table_name('hw_chapter_comments');
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT paragraph_index, COUNT(*) AS c FROM %i WHERE chapter_id = %d AND status = 'approved' AND paragraph_index >= 0 GROUP BY paragraph_index",
                $table,
                $chapter_id
            ),
            ARRAY_A
        );
        $out = [];
        foreach ((array) $rows as $r) {
            $pidx = (int) ($r['paragraph_index'] ?? -1);
            $cnt = (int) ($r['c'] ?? 0);
            if ($pidx >= 0 && $cnt > 0) {
                $out[$pidx] = $cnt;
            }
        }
        return $out;
    }
}

// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_chapter_discussion_comment_count')) {
    /**
     * Approved comments in the chapter discussion table (not WP core comments).
     *
     * @param int $chapter_id
     * @return int
     */
    function hw_chapter_discussion_comment_count($chapter_id) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0) {
            return 0;
        }
        global $wpdb;
        if (!function_exists('hw_table_name')) {
            return 0;
        }
        $table = hw_table_name('hw_chapter_comments');
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE chapter_id = %d AND status = 'approved'",
                $table,
                $chapter_id
            )
        );
    }
}

/**
 * @return int
 */
function hw_chapter_discussion_story_id_for_chapter($chapter_id) {
    $chapter_id = (int) $chapter_id;
    if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter') {
        return 0;
    }
    $parent = (int) wp_get_post_parent_id($chapter_id);
    if ($parent > 0 && get_post_type($parent) === 'story') {
        return $parent;
    }
    $meta = (int) get_post_meta($chapter_id, 'story_id', true);
    return $meta > 0 ? $meta : 0;
}

/**
 * @return int|false
 */
function hw_chapter_discussion_reader_user_id() {
    return is_user_logged_in() ? (int) get_current_user_id() : 0;
}

/**
 * @param string $reader_key
 * @return int|false user_id or 0 for guest rows
 */
function hw_chapter_discussion_user_id_for_storage($reader_key) {
    if (preg_match('/^user_(\d+)$/', (string) $reader_key, $m)) {
        return (int) $m[1];
    }
    return 0;
}

/**
 * @param int $chapter_id
 * @return bool
 */
function hw_chapter_discussion_can_access_chapter($chapter_id) {
    $chapter_id = (int) $chapter_id;
    if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter') {
        return false;
    }
    return get_post_status($chapter_id) === 'publish';
}

/**
 * Map a 0–100 dedication score to a public badge tier (D7 locked taxonomy).
 *
 * @return array{slug:string,label:string}
 */
function hw_reader_dedication_tier_from_score($score) {
    $score = (int) $score;
    if ($score >= 80) {
        return ['slug' => 'chronicler', 'label' => __('Chronicler', 'default')];
    }
    if ($score >= 60) {
        return ['slug' => 'hearthsworn', 'label' => __('Hearthsworn', 'default')];
    }
    if ($score >= 40) {
        return ['slug' => 'devoted', 'label' => __('Devoted', 'default')];
    }
    if ($score >= 15) {
        return ['slug' => 'regular', 'label' => __('Regular', 'default')];
    }
    return ['slug' => 'new-reader', 'label' => __('New Reader', 'default')];
}

/**
 * Per-reader dedication for a story (community / chapter discussion badges).
 * Not the story-level Studio Fan Score.
 *
 * dedication = round(0.50*activity + 0.35*progress + 0.15*patronage)
 * Activity/progress/patronage are reader×story signals only (never story Fan Score meta).
 *
 * @return array{available:bool,label:string,tier:string,value:int|null,components:array<string,float>}
 */
function hw_chapter_discussion_reader_fan_profile($story_id, $user_id, $reader_key) {
    $story_id = (int) $story_id;
    $user_id = (int) $user_id;
    $reader_key = (string) $reader_key;
    $new = hw_reader_dedication_tier_from_score(0);
    if ($story_id <= 0 || $reader_key === '') {
        return [
            'available' => false,
            'label' => $new['label'],
            'tier' => $new['slug'],
            'value' => null,
            'components' => [],
            'founding_reader' => false,
        ];
    }

    global $wpdb;
    $comments_t = hw_table_name('hw_chapter_comments');
    $votes_t = hw_table_name('hw_chapter_comment_votes');
    $likes_t = hw_table_name('hw_chapter_likes');
    $interactions_t = hw_table_name('hw_reader_interactions');

    $comments_posted = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE story_id = %d AND reader_key = %s",
        $comments_t,
        $story_id,
        $reader_key
    ));

    $votes_cast = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i v INNER JOIN %i c ON c.id = v.comment_id WHERE c.story_id = %d AND v.reader_key = %s",
        $votes_t,
        $comments_t,
        $story_id,
        $reader_key
    ));

    $votes_received = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COALESCE(SUM(c.up_count + c.down_count),0) FROM %i c WHERE c.story_id = %d AND c.reader_key = %s",
        $comments_t,
        $story_id,
        $reader_key
    ));

    $chapter_likes = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i l INNER JOIN {$wpdb->posts} p ON p.ID = l.chapter_id
         WHERE p.post_type = 'chapter' AND p.post_parent = %d AND l.reader_key = %s",
        $likes_t,
        $story_id,
        $reader_key
    ));

    $reviews = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE story_id = %d AND reader_key = %s AND interaction_type = 'review'",
        $interactions_t,
        $story_id,
        $reader_key
    ));
    $follows = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE story_id = %d AND reader_key = %s AND interaction_type = 'follow'",
        $interactions_t,
        $story_id,
        $reader_key
    ));
    // Legacy favorites still count as follow-equivalent patronage for badge scoring.
    $favorites = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE story_id = %d AND reader_key = %s AND interaction_type = 'favorite'",
        $interactions_t,
        $story_id,
        $reader_key
    ));
    $is_following = $follows > 0 || $favorites > 0 ? 1 : 0;

    $community_replies = 0;
    if ($user_id > 0 && function_exists('hw_community_table')) {
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $replies_t)) === $replies_t) {
            $community_replies = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM %i r
                 INNER JOIN %i t ON t.id = r.topic_id
                 WHERE r.author_user_id = %d AND t.scope_type = 'story' AND t.scope_id = %d AND r.status <> 'hidden'",
                $replies_t,
                $topics_t,
                $user_id,
                $story_id
            ));
        }
    }

    $chapters_completed = 0;
    if (function_exists('hw_tracking_table')) {
        $marks_t = hw_tracking_table('hw_tracking_marks');
        $chapters_completed = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT chapter_id) FROM %i
             WHERE story_id = %d AND reader_key = %s AND mark_type = %s AND chapter_id > 0",
            $marks_t,
            $story_id,
            $reader_key,
            'hw_chapter_completed_reader_keys'
        ));
    }
    $published_chapters = 0;
    if (function_exists('hw_home_get_story_chapter_count')) {
        $published_chapters = max(0, (int) hw_home_get_story_chapter_count($story_id));
    }
    $reader_status = (string) $wpdb->get_var($wpdb->prepare(
        "SELECT interaction_value FROM %i
         WHERE story_id = %d AND reader_key = %s AND interaction_type = %s LIMIT 1",
        $interactions_t,
        $story_id,
        $reader_key,
        'reader_status'
    ));
    if ($reader_status === 'completed') {
        $chapters_completed = max($chapters_completed, $published_chapters);
    }
    $progress = max(0.0, min(100.0, $published_chapters > 0
        ? (100.0 * $chapters_completed / $published_chapters)
        : ($chapters_completed > 0 ? 100.0 : 0.0)));

    $activity_raw = (12 * $comments_posted) + (2 * $votes_cast) + (1.5 * $votes_received)
        + (8 * $chapter_likes) + (10 * $reviews) + (6 * $community_replies);
    $activity = max(0.0, min(100.0, $activity_raw));
    $patronage = max(0.0, min(100.0, 35.0 * $is_following + 10.0 * min(3.0, (float) $chapters_completed)));
    $score = (int) round((0.50 * $activity) + (0.35 * $progress) + (0.15 * $patronage));
    $score = max(0, min(100, $score));

    $inactive = ($score <= 0 && $comments_posted <= 0 && $votes_cast <= 0 && $chapter_likes <= 0
        && $reviews <= 0 && $chapters_completed <= 0 && !$is_following && $community_replies <= 0);
    $founding_reader = function_exists('hw_reader_is_founding_reader') ? hw_reader_is_founding_reader($story_id, $user_id, $reader_key) : false;
    if ($user_id <= 0 || $inactive) {
        return [
            'available' => false,
            'label' => $new['label'],
            'tier' => $new['slug'],
            'value' => null,
            'components' => [
                'activity_score' => $activity,
                'progress_score' => $progress,
                'patronage_score' => $patronage,
            ],
            'founding_reader' => $founding_reader,
        ];
    }

    $tier = hw_reader_dedication_tier_from_score($score);
    return [
        'available' => true,
        'label' => $tier['label'],
        'tier' => $tier['slug'],
        'value' => $score,
        'components' => [
            'activity_score' => $activity,
            'progress_score' => $progress,
            'patronage_score' => $patronage,
        ],
        'founding_reader' => $founding_reader,
    ];
}

/**
 * Build author payload for comment responses.
 *
 * @param int $story_id
 * @param int $user_id
 * @param string $reader_key
 * @param string $created_at
 * @return array<string,mixed>
 */
function hw_chapter_discussion_author_payload($story_id, $user_id, $reader_key, $created_at) {
    $user_id = (int) $user_id;
    $story_id = (int) $story_id;
    $reader_key = (string) $reader_key;
    $name = $user_id > 0 ? (string) get_the_author_meta('display_name', $user_id) : 'Reader';
    $avatar = $user_id > 0 ? get_avatar_url($user_id, ['size' => 64]) : get_avatar_url(0, ['size' => 64, 'default' => 'mp']);
    $fan = hw_chapter_discussion_reader_fan_profile($story_id, $user_id, $reader_key);
    $created_ts = strtotime((string) $created_at);
    $time_ago = $created_ts ? human_time_diff($created_ts, current_time('timestamp')) . ' ago' : '';
    $flair = ($user_id > 0 && function_exists('hw_cosmetics_author_flair'))
        ? hw_cosmetics_author_flair($user_id)
        : ['badge_html' => '', 'username_effect' => '', 'pack_id' => '', 'frame_html' => '', 'frame_url' => ''];
    return [
        'name' => $name !== '' ? $name : 'Reader',
        'user_id' => $user_id,
        'avatar' => $avatar ? esc_url_raw($avatar) : '',
        'fan_label' => (string) $fan['label'],
        'dedication_tier' => (string) ($fan['tier'] ?? 'new-reader'),
        'founding_reader' => !empty($fan['founding_reader']),
        'fan_score' => $fan['value'],
        'fan_components' => $fan['components'],
        'time_ago' => $time_ago,
        'cosmetic_badge_html' => (string) ($flair['badge_html'] ?? ''),
        'username_effect' => (string) ($flair['username_effect'] ?? ''),
        'cosmetic_pack' => (string) ($flair['pack_id'] ?? ''),
        'frame_html' => (string) ($flair['frame_html'] ?? ''),
        'frame_url' => (string) ($flair['frame_url'] ?? ''),
    ];
}

/**
 * Whether the current reader authored a chapter comment (logged-in user_id or guest reader_key).
 *
 * @param int    $user_id    Comment author user id (0 for guests).
 * @param string $reader_key Guest/reader key stored on the comment.
 * @return bool
 */
function hw_chapter_discussion_comment_is_mine($user_id, $reader_key) {
    $user_id = (int) $user_id;
    $reader_key = (string) $reader_key;
    $uid = function_exists('hw_chapter_discussion_reader_user_id') ? (int) hw_chapter_discussion_reader_user_id() : (int) get_current_user_id();
    if ($uid > 0 && $user_id === $uid) {
        return true;
    }
    $mine_key = function_exists('hw_current_user_or_guest_key') ? (string) hw_current_user_or_guest_key() : '';
    return $mine_key !== '' && $reader_key !== '' && $mine_key === $reader_key;
}

/**
 * Recount comment vote tallies from hw_chapter_comment_votes.
 */
function hw_chapter_discussion_recount_comment_votes($comment_id) {
    global $wpdb;
    $comment_id = (int) $comment_id;
    if ($comment_id <= 0) {
        return;
    }
    $t = hw_table_name('hw_chapter_comment_votes');
    $up = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE comment_id = %d AND vote = 1", $t, $comment_id));
    $down = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE comment_id = %d AND vote = -1", $t, $comment_id));
    $wpdb->update(
        hw_table_name('hw_chapter_comments'),
        ['up_count' => $up, 'down_count' => $down, 'updated_at' => hw_now_mysql()],
        ['id' => $comment_id],
        ['%d', '%d', '%s'],
        ['%d']
    );
}

if (!function_exists('hw_chapter_discussion_pagination_params')) {
    /**
     * Normalize pagination arguments for chapter comments (default 25/page, max 50).
     *
     * @param int $page
     * @param int $per_page
     * @return array{page:int,per_page:int,offset:int}
     */
    function hw_chapter_discussion_pagination_params($page = 1, $per_page = 25) {
        $page = max(1, (int) $page);
        $per_page = (int) $per_page;
        if ($per_page <= 0) {
            $per_page = 25;
        }
        $per_page = max(1, min(50, $per_page));
        return [
            'page' => $page,
            'per_page' => $per_page,
            'offset' => ($page - 1) * $per_page,
        ];
    }
}

if (!function_exists('hw_chapter_discussion_pagination_meta')) {
    /**
     * Build pagination metadata from top-level comment counts.
     *
     * @param int $page
     * @param int $per_page
     * @param int $returned_top_count
     * @param int $total_top_level
     * @return array{page:int,per_page:int,has_more:bool,next_page:int|null,total_top_level:int}
     */
    function hw_chapter_discussion_pagination_meta($page, $per_page, $returned_top_count, $total_top_level) {
        $params = hw_chapter_discussion_pagination_params($page, $per_page);
        $total_top_level = max(0, (int) $total_top_level);
        $returned_top_count = max(0, (int) $returned_top_count);
        $has_more = ($params['offset'] + $returned_top_count) < $total_top_level;
        return [
            'page' => $params['page'],
            'per_page' => $params['per_page'],
            'has_more' => $has_more,
            'next_page' => $has_more ? ($params['page'] + 1) : null,
            'total_top_level' => $total_top_level,
        ];
    }
}

function hw_ajax_get_chapter_comments() {
    check_ajax_referer('hw_story_nonce', 'nonce');

    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    if (!hw_chapter_discussion_can_access_chapter($chapter_id)) {
        wp_send_json_error(['message' => 'Invalid chapter.']);
    }

    $req_page = isset($_POST['page']) ? absint($_POST['page']) : 1;
    $req_per_page = isset($_POST['per_page']) ? absint($_POST['per_page']) : 25;
    $paging = hw_chapter_discussion_pagination_params($req_page, $req_per_page);

    hw_chapter_discussion_ensure_para_columns();
    global $wpdb;
    $table = hw_table_name('hw_chapter_comments');

    $total_top_level = (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE chapter_id = %d AND status = 'approved' AND parent_id = 0",
            $table,
            $chapter_id
        )
    );

    $top_rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, chapter_id, story_id, user_id, reader_key, parent_id, paragraph_index, paragraph_quote, content, up_count, down_count, status, is_pinned, moderated_by, moderated_at, created_at
             FROM %i
             WHERE chapter_id = %d AND status = 'approved' AND parent_id = 0
             ORDER BY is_pinned DESC, created_at ASC, id ASC
             LIMIT %d OFFSET %d",
            $table,
            $chapter_id,
            $paging['per_page'],
            $paging['offset']
        ),
        ARRAY_A
    );
    $top_rows = is_array($top_rows) ? $top_rows : [];

    // Fetch all nested replies belonging to the returned top-level threads so threads never break.
    $rows = $top_rows;
    $frontier = array_values(array_unique(array_filter(array_map('intval', wp_list_pluck($top_rows, 'id')))));
    $seen = array_fill_keys($frontier, true);
    $reply_rows = [];
    $depth = 0;
    while (!empty($frontier) && $depth < 12) {
        $depth++;
        $in = implode(',', array_fill(0, count($frontier), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $children = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, chapter_id, story_id, user_id, reader_key, parent_id, paragraph_index, paragraph_quote, content, up_count, down_count, status, is_pinned, moderated_by, moderated_at, created_at
                 FROM %i
                 WHERE chapter_id = %d AND status = 'approved' AND parent_id IN ({$in})
                 ORDER BY is_pinned DESC, created_at ASC, id ASC",
                array_merge([$table, $chapter_id], $frontier)
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $next = [];
        foreach ((array) $children as $ch) {
            $cid = (int) ($ch['id'] ?? 0);
            if ($cid > 0 && !isset($seen[$cid])) {
                $seen[$cid] = true;
                $reply_rows[] = $ch;
                $next[] = $cid;
            }
        }
        $frontier = $next;
    }

    if (!empty($reply_rows)) {
        usort($reply_rows, static function ($a, $b) {
            $pin = ((int) ($b['is_pinned'] ?? 0)) <=> ((int) ($a['is_pinned'] ?? 0));
            if ($pin !== 0) {
                return $pin;
            }
            $dt = strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));
            if ($dt !== 0) {
                return $dt;
            }
            return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
        });
        $rows = array_merge($rows, $reply_rows);
    }

    $reader_key = hw_current_user_or_guest_key();
    $votes_table = hw_table_name('hw_chapter_comment_votes');
    $mine = [];
    if (!empty($rows)) {
        $ids = array_map('intval', wp_list_pluck($rows, 'id'));
        $in = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $vrows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT comment_id, vote FROM %i WHERE reader_key = %s AND comment_id IN ({$in})",
                array_merge([$votes_table, $reader_key], $ids)
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        foreach ((array) $vrows as $vr) {
            $mine[(int) $vr['comment_id']] = (int) $vr['vote'];
        }
    }

    $out = [];
    foreach ((array) $rows as $r) {
        $cid = (int) $r['id'];
        $author_uid = (int) ($r['user_id'] ?? 0);
        $author_key = (string) ($r['reader_key'] ?? '');
        $author = hw_chapter_discussion_author_payload(
            (int) ($r['story_id'] ?? 0),
            $author_uid,
            $author_key,
            (string) ($r['created_at'] ?? '')
        );
        $pidx = isset($r['paragraph_index']) ? (int) $r['paragraph_index'] : -1;
        $pquote = isset($r['paragraph_quote']) ? (string) $r['paragraph_quote'] : '';
        $out[] = [
            'id' => $cid,
            'parent_id' => !empty($r['parent_id']) ? (int) $r['parent_id'] : null,
            'paragraph_index' => $pidx >= 0 ? $pidx : -1,
            'paragraph_quote' => $pquote,
            'content' => $r['content'],
            'up_count' => (int) $r['up_count'],
            'down_count' => (int) $r['down_count'],
            'score' => (int) $r['up_count'] - (int) $r['down_count'],
            'status' => (string) ($r['status'] ?? 'approved'),
            'is_pinned' => !empty($r['is_pinned']),
            'created_at' => $r['created_at'],
            'my_vote' => isset($mine[$cid]) ? $mine[$cid] : 0,
            'is_mine' => hw_chapter_discussion_comment_is_mine($author_uid, $author_key),
            'author_user_id' => $author_uid,
            'author' => $author,
        ];
    }

    $story_id = hw_chapter_discussion_story_id_for_chapter($chapter_id);
    $can_moderate = is_user_logged_in()
        && $story_id > 0
        && function_exists('hw_chapter_discussion_user_can_moderate_story')
        && hw_chapter_discussion_user_can_moderate_story($story_id, (int) get_current_user_id());

    $page_meta = hw_chapter_discussion_pagination_meta($paging['page'], $paging['per_page'], count($top_rows), $total_top_level);

    wp_send_json_success([
        'comments' => $out,
        'story_id' => $story_id,
        'can_moderate' => $can_moderate,
        'paragraph_counts' => (object) hw_chapter_discussion_paragraph_counts($chapter_id),
        'page' => $page_meta['page'],
        'per_page' => $page_meta['per_page'],
        'has_more' => $page_meta['has_more'],
        'next_page' => $page_meta['next_page'],
        'total_top_level' => $page_meta['total_top_level'],
    ]);
}
add_action('wp_ajax_hw_get_chapter_comments', 'hw_ajax_get_chapter_comments');
add_action('wp_ajax_nopriv_hw_get_chapter_comments', 'hw_ajax_get_chapter_comments');

function hw_ajax_submit_chapter_comment() {
    check_ajax_referer('hw_story_nonce', 'nonce');

    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $parent_id = isset($_POST['parent_id']) ? absint($_POST['parent_id']) : 0;
    $paragraph_index = isset($_POST['paragraph_index']) ? (int) $_POST['paragraph_index'] : -1;
    if ($paragraph_index < -1 || $paragraph_index > 9999) {
        $paragraph_index = -1;
    }
    $paragraph_quote = isset($_POST['paragraph_quote'])
        ? mb_substr(trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(wp_unslash((string) $_POST['paragraph_quote']))) ?: ''), 0, 160)
        : '';
    $content = isset($_POST['content']) ? sanitize_textarea_field(wp_unslash((string) $_POST['content'])) : '';

    if (!hw_chapter_discussion_can_access_chapter($chapter_id)) {
        wp_send_json_error(['message' => 'Invalid chapter.']);
    }

    $expected_story = hw_chapter_discussion_story_id_for_chapter($chapter_id);
    if ($expected_story > 0) {
        if ($story_id > 0 && $story_id !== $expected_story) {
            wp_send_json_error(['message' => 'Invalid story for chapter.']);
        }
        $story_id = $expected_story;
    } elseif ($story_id <= 0) {
        wp_send_json_error(['message' => 'Invalid story for chapter.']);
    }

    $content = sanitize_textarea_field($content);
    if ($content === '' || strlen($content) > 5000) {
        wp_send_json_error(['message' => 'Comment is empty or too long (max 5000 characters).']);
    }

    hw_chapter_discussion_ensure_para_columns();
    if ($parent_id > 0) {
        global $wpdb;
        $ptable = hw_table_name('hw_chapter_comments');
        $parent_row = $wpdb->get_row(
            $wpdb->prepare("SELECT id, paragraph_index, paragraph_quote FROM %i WHERE id = %d AND chapter_id = %d LIMIT 1", $ptable, $parent_id, $chapter_id),
            ARRAY_A
        );
        if (!$parent_row) {
            wp_send_json_error(['message' => 'Invalid parent comment.']);
        }
        if ($paragraph_index < 0 && isset($parent_row['paragraph_index']) && (int) $parent_row['paragraph_index'] >= 0) {
            $paragraph_index = (int) $parent_row['paragraph_index'];
            $paragraph_quote = (string) ($parent_row['paragraph_quote'] ?? '');
        }
    }

    $reader_key = hw_current_user_or_guest_key();
    $uid = hw_chapter_discussion_reader_user_id();
    $store_uid = $uid > 0 ? $uid : (int) hw_chapter_discussion_user_id_for_storage($reader_key);

    if (
        $store_uid > 0
        && function_exists('hw_chapter_discussion_is_user_muted_on_story')
        && hw_chapter_discussion_is_user_muted_on_story($story_id, $store_uid)
    ) {
        wp_send_json_error([
            'message' => 'You are muted from commenting on this story.',
            'code' => 'story_muted',
        ], 403);
    }

    if (function_exists('hw_rate_limit_allow')) {
        if (!hw_rate_limit_allow('chapter_comment', 8, 60)) {
            wp_send_json_error(['message' => 'Slow down; try again in a minute.', 'code' => 'rate_limited']);
        }
    } else {
        $transient_key = 'hw_cd_submit_' . md5($reader_key);
        $burst = (int) get_transient($transient_key);
        if ($burst > 8) {
            wp_send_json_error(['message' => 'Slow down; try again in a minute.']);
        }
        set_transient($transient_key, $burst + 1, 60);
    }

    global $wpdb;
    $table = hw_table_name('hw_chapter_comments');
    $now = hw_now_mysql();
    $inserted = $wpdb->insert(
        $table,
        [
            'chapter_id' => $chapter_id,
            'story_id' => $story_id,
            'user_id' => $store_uid > 0 ? $store_uid : 0,
            'reader_key' => $reader_key,
            'parent_id' => $parent_id > 0 ? $parent_id : 0,
            'paragraph_index' => $paragraph_index,
            'paragraph_quote' => $paragraph_quote,
            'content' => $content,
            'up_count' => 0,
            'down_count' => 0,
            'status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ],
        ['%d', '%d', '%d', '%s', '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s', '%s']
    );

    if (!$inserted) {
        wp_send_json_error(['message' => 'Could not save comment.']);
    }

    $new_id = (int) $wpdb->insert_id;
    /**
     * Fires after a chapter discussion comment is stored.
     *
     * @param int    $comment_id
     * @param int    $chapter_id
     * @param int    $story_id
     * @param int    $user_id Stored user id (0 for guests).
     * @param string $reader_key
     * @param array  $context parent_id, content length, etc.
     */
    do_action('hw_chapter_comment_created', $new_id, $chapter_id, $story_id, $store_uid, $reader_key, [
        'parent_id' => $parent_id,
    ]);
    $author = hw_chapter_discussion_author_payload($story_id, $store_uid, $reader_key, $now);
    wp_send_json_success([
        'comment' => [
            'id' => $new_id,
            'parent_id' => $parent_id > 0 ? $parent_id : null,
            'paragraph_index' => $paragraph_index,
            'paragraph_quote' => $paragraph_quote,
            'content' => $content,
            'up_count' => 0,
            'down_count' => 0,
            'score' => 0,
            'status' => 'approved',
            'is_pinned' => false,
            'created_at' => $now,
            'my_vote' => 0,
            'is_mine' => true,
            'author_user_id' => $store_uid > 0 ? $store_uid : 0,
            'author' => $author,
        ],
        'paragraph_counts' => (object) hw_chapter_discussion_paragraph_counts($chapter_id),
    ]);
}
add_action('wp_ajax_hw_submit_chapter_comment', 'hw_ajax_submit_chapter_comment');
add_action('wp_ajax_nopriv_hw_submit_chapter_comment', 'hw_ajax_submit_chapter_comment');

/**
 * Soft-delete own chapter comment (status → deleted). Guests match via reader_key.
 *
 * @return void
 */
function hw_ajax_delete_chapter_comment() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('chapter_comment_delete', 20, 60);
    }

    $comment_id = isset($_POST['comment_id']) ? absint($_POST['comment_id']) : 0;
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;

    if ($comment_id <= 0 || !hw_chapter_discussion_can_access_chapter($chapter_id)) {
        wp_send_json_error(['message' => 'Invalid comment or chapter.']);
    }

    global $wpdb;
    $table = hw_table_name('hw_chapter_comments');
    $row = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id, chapter_id, user_id, reader_key, status FROM %i WHERE id = %d AND chapter_id = %d LIMIT 1",
            $table,
            $comment_id,
            $chapter_id
        ),
        ARRAY_A
    );
    if (empty($row['id'])) {
        wp_send_json_error(['message' => 'Comment not found.']);
    }
    if ((string) ($row['status'] ?? '') === 'deleted') {
        wp_send_json_success(['comment_id' => $comment_id, 'deleted' => true]);
    }
    if (!hw_chapter_discussion_comment_is_mine((int) ($row['user_id'] ?? 0), (string) ($row['reader_key'] ?? ''))) {
        wp_send_json_error(['message' => 'You can only delete your own comments.'], 403);
    }

    $updated = $wpdb->update(
        $table,
        ['status' => 'deleted', 'updated_at' => hw_now_mysql()],
        ['id' => $comment_id],
        ['%s', '%s'],
        ['%d']
    );
    if ($updated === false) {
        wp_send_json_error(['message' => 'Could not delete comment.']);
    }

    /**
     * Fires after a chapter discussion comment is soft-deleted.
     *
     * @param int $comment_id
     * @param int $chapter_id
     */
    do_action('hw_chapter_comment_deleted', $comment_id, $chapter_id);

    wp_send_json_success([
        'comment_id' => $comment_id,
        'deleted' => true,
        'comment_count' => hw_chapter_discussion_comment_count($chapter_id),
    ]);
}
add_action('wp_ajax_hw_delete_chapter_comment', 'hw_ajax_delete_chapter_comment');
add_action('wp_ajax_nopriv_hw_delete_chapter_comment', 'hw_ajax_delete_chapter_comment');

function hw_ajax_vote_chapter_comment() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('chapter_comment_vote', 40, 60);
    }

    $comment_id = isset($_POST['comment_id']) ? absint($_POST['comment_id']) : 0;
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    $vote_value = isset($_POST['vote_value']) ? intval($_POST['vote_value']) : 0;

    if (!in_array($vote_value, [1, -1], true) || !hw_chapter_discussion_can_access_chapter($chapter_id)) {
        wp_send_json_error(['message' => 'Invalid vote or chapter.']);
    }

    global $wpdb;
    $ctable = hw_table_name('hw_chapter_comments');
    $row = $wpdb->get_row(
        $wpdb->prepare("SELECT id, chapter_id FROM %i WHERE id = %d AND chapter_id = %d LIMIT 1", $ctable, $comment_id, $chapter_id),
        ARRAY_A
    );
    if (empty($row['id'])) {
        wp_send_json_error(['message' => 'Comment not found.']);
    }

    $reader_key = hw_current_user_or_guest_key();
    $vtable = hw_table_name('hw_chapter_comment_votes');
    $existing = $wpdb->get_row(
        $wpdb->prepare("SELECT id, vote FROM %i WHERE comment_id = %d AND reader_key = %s LIMIT 1", $vtable, $comment_id, $reader_key),
        ARRAY_A
    );
    $old_vote = !empty($existing) ? (int) $existing['vote'] : 0;

    if ($old_vote === $vote_value) {
        $wpdb->delete($vtable, ['comment_id' => $comment_id, 'reader_key' => $reader_key], ['%d', '%s']);
    } else {
        $uid = hw_chapter_discussion_reader_user_id();
        $store_uid = $uid > 0 ? $uid : hw_chapter_discussion_user_id_for_storage($reader_key);
        $now = hw_now_mysql();
        if (!empty($existing['id'])) {
            $wpdb->update(
                $vtable,
                ['vote' => $vote_value, 'user_id' => $store_uid > 0 ? $store_uid : 0, 'updated_at' => $now],
                ['id' => (int) $existing['id']],
                ['%d', '%d', '%s'],
                ['%d']
            );
        } else {
            $wpdb->insert(
                $vtable,
                [
                    'comment_id' => $comment_id,
                    'chapter_id' => $chapter_id,
                    'user_id' => $store_uid > 0 ? $store_uid : 0,
                    'reader_key' => $reader_key,
                    'vote' => $vote_value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['%d', '%d', '%d', '%s', '%d', '%s', '%s']
            );
        }
    }

    hw_chapter_discussion_recount_comment_votes($comment_id);
    $r2 = $wpdb->get_row($wpdb->prepare("SELECT up_count, down_count, story_id FROM %i WHERE id = %d", $ctable, $comment_id), ARRAY_A);
    $new_row = $wpdb->get_row($wpdb->prepare("SELECT vote FROM %i WHERE comment_id = %d AND reader_key = %s LIMIT 1", $vtable, $comment_id, $reader_key), ARRAY_A);
    $active = !empty($new_row) ? (int) $new_row['vote'] : 0;

    /**
     * Fires after a chapter comment vote is stored or cleared.
     *
     * @param int    $comment_id
     * @param int    $chapter_id
     * @param int    $story_id
     * @param string $reader_key
     * @param int    $vote_value Active vote: 1, -1, or 0 when cleared.
     * @param array  $context previous_vote, etc.
     */
    do_action(
        'hw_chapter_comment_voted',
        $comment_id,
        $chapter_id,
        (int) ($r2['story_id'] ?? 0),
        $reader_key,
        $active,
        ['previous_vote' => $old_vote]
    );

    $net = (int) ($r2['up_count'] ?? 0) - (int) ($r2['down_count'] ?? 0);
    wp_send_json_success([
        'comment_id' => $comment_id,
        'active' => $active,
        'my_vote' => $active,
        'upvotes' => (int) ($r2['up_count'] ?? 0),
        'downvotes' => (int) ($r2['down_count'] ?? 0),
        'net_score' => $net,
        'score' => $net,
    ]);
}
add_action('wp_ajax_hw_vote_chapter_comment', 'hw_ajax_vote_chapter_comment');
add_action('wp_ajax_nopriv_hw_vote_chapter_comment', 'hw_ajax_vote_chapter_comment');

/**
 * @return array{counts: array<int, array{emoji:string,count:int}>, mine: string}
 */
function hw_chapter_discussion_emoji_payload($chapter_id) {
    global $wpdb;
    $chapter_id = (int) $chapter_id;
    $etable = hw_table_name('hw_chapter_emoji_reactions');
    $reader_key = hw_current_user_or_guest_key();

    $counts = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT emoji, COUNT(*) AS c FROM %i WHERE chapter_id = %d GROUP BY emoji ORDER BY c DESC, emoji ASC",
            $etable,
            $chapter_id
        ),
        ARRAY_A
    );

    $mine_row = $wpdb->get_row(
        $wpdb->prepare("SELECT emoji FROM %i WHERE chapter_id = %d AND reader_key = %s LIMIT 1", $etable, $chapter_id, $reader_key),
        ARRAY_A
    );
    $mine = !empty($mine_row['emoji']) ? (string) $mine_row['emoji'] : '';

    $list = [];
    foreach ((array) $counts as $c) {
        $list[] = ['emoji' => (string) $c['emoji'], 'count' => (int) $c['c']];
    }

    return ['counts' => $list, 'mine' => $mine];
}

function hw_ajax_get_chapter_emoji_reactions() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    wp_send_json_success(['counts' => [], 'mine' => '']);
}
add_action('wp_ajax_hw_get_chapter_emoji_reactions', 'hw_ajax_get_chapter_emoji_reactions');
add_action('wp_ajax_nopriv_hw_get_chapter_emoji_reactions', 'hw_ajax_get_chapter_emoji_reactions');

/**
 * Allowed chapter reaction emojis — keep in sync with discussionEmojiCatalog() in HearthWriteChapterReader.js.
 *
 * @return string[]
 */
function hw_chapter_discussion_allowed_emojis() {
    return [
        '🔥', '❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '🤍', '😂', '😭', '😮', '😱', '👀', '👏', '🙌', '🙏',
        '🤯', '😡', '😢', '🥰', '😍', '😎', '🤔', '💀', '✨', '⭐', '🌙', '☀️', '⚔️', '🐉', '📚', '🖋️', '🕯️',
        '👑', '💎', '🎉', '🫡', '😤', '😬', '🫠', '🤌', '💡', '🧠', '🧙‍♂️', '🧛‍♂️', '🧟‍♂️', '🧚‍♀️', '🐺', '🦊',
        '🦉', '🗡️', '🛡️', '🏰', '🌲', '🌊', '⛈️',
    ];
}

function hw_ajax_set_chapter_emoji_reaction() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    wp_send_json_error(['message' => 'Chapter emoji reactions are no longer available.']);
}
add_action('wp_ajax_hw_set_chapter_emoji_reaction', 'hw_ajax_set_chapter_emoji_reaction');
add_action('wp_ajax_nopriv_hw_set_chapter_emoji_reaction', 'hw_ajax_set_chapter_emoji_reaction');

if (!function_exists('hw_chapter_poll_options_for_chapter')) {
    /**
     * Return sanitized 2-6 poll option labels configured on a chapter, or empty array.
     *
     * @param int $chapter_id
     * @return list<string>
     */
    function hw_chapter_poll_options_for_chapter($chapter_id) {
        $raw = (string) get_post_meta((int) $chapter_id, 'hw_chapter_poll_options', true);
        if (trim($raw) === '') {
            return [];
        }
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $clean = trim(sanitize_text_field($line));
            if ($clean !== '') {
                $out[] = mb_substr($clean, 0, 120);
            }
            if (count($out) >= 6) {
                break;
            }
        }
        return count($out) >= 2 ? $out : [];
    }
}

if (!function_exists('hw_chapter_poll_state')) {
    /**
     * Build live poll tally & current viewer vote for a chapter.
     *
     * @param int $chapter_id
     * @return array<string,mixed>|null
     */
    function hw_chapter_poll_state($chapter_id) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0) {
            return null;
        }
        $question = trim(sanitize_text_field((string) get_post_meta($chapter_id, 'hw_chapter_poll_question', true)));
        $options = hw_chapter_poll_options_for_chapter($chapter_id);
        if ($question === '' || count($options) < 2) {
            return null;
        }
        hw_chapter_discussion_ensure_para_columns();
        global $wpdb;
        $polls_t = hw_table_name('hw_chapter_poll_votes');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $polls_t)) !== $polls_t) {
            hw_chapter_discussion_install_tables();
        }
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT option_index, COUNT(*) AS c FROM %i WHERE chapter_id = %d GROUP BY option_index',
                $polls_t,
                $chapter_id
            ),
            ARRAY_A
        );
        $counts = array_fill(0, count($options), 0);
        $total = 0;
        foreach ((array) $rows as $r) {
            $oi = (int) ($r['option_index'] ?? -1);
            $c = (int) ($r['c'] ?? 0);
            if ($oi >= 0 && $oi < count($options)) {
                $counts[$oi] = $c;
                $total += $c;
            }
        }
        $reader_key = function_exists('hw_current_user_or_guest_key') ? (string) hw_current_user_or_guest_key() : '';
        $my_vote = -1;
        if ($reader_key !== '') {
            $mv = $wpdb->get_var(
                $wpdb->prepare('SELECT option_index FROM %i WHERE chapter_id = %d AND reader_key = %s LIMIT 1', $polls_t, $chapter_id, $reader_key)
            );
            if ($mv !== null) {
                $my_vote = (int) $mv;
            }
        }
        $opt_rows = [];
        foreach ($options as $idx => $label) {
            $v = $counts[$idx] ?? 0;
            $pct = $total > 0 ? (int) round(($v / $total) * 100) : 0;
            $opt_rows[] = [
                'index' => $idx,
                'label' => $label,
                'votes' => $v,
                'pct' => $pct,
            ];
        }
        return [
            'chapter_id' => $chapter_id,
            'question' => $question,
            'options' => $opt_rows,
            'total_votes' => $total,
            'my_vote' => $my_vote,
        ];
    }
}

require_once __DIR__ . '/HearthWriteChapterDiscussionHandlers.php';
