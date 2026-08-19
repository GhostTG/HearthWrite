<?php
/**
 * Per-chapter discussion: comments, votes, emoji reactions (custom tables + AJAX).
 * Loaded after HearthWriteCoreSystems.php (uses hw_table_name, hw_current_user_or_guest_key).
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_CHAPTER_DISCUSSION_DB_VERSION')) {
    define('HW_CHAPTER_DISCUSSION_DB_VERSION', '1.0.0');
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

    $sql_comments = "CREATE TABLE {$comments} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        chapter_id BIGINT UNSIGNED NOT NULL,
        story_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reader_key VARCHAR(191) NOT NULL,
        parent_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        content LONGTEXT NOT NULL,
        up_count INT UNSIGNED NOT NULL DEFAULT 0,
        down_count INT UNSIGNED NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'approved',
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        PRIMARY KEY (id),
        KEY idx_chapter_created (chapter_id, created_at),
        KEY idx_story_created (story_id, created_at),
        KEY idx_parent (parent_id),
        KEY idx_user (user_id),
        KEY idx_reader (reader_key(64))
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
        KEY idx_comment (comment_id),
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
        KEY idx_chapter (chapter_id),
        KEY idx_story (story_id),
        KEY idx_emoji (emoji(16))
    ) {$charset};";

    dbDelta($sql_comments);
    dbDelta($sql_votes);
    dbDelta($sql_emoji);

    update_option('hw_chapter_discussion_db_v', HW_CHAPTER_DISCUSSION_DB_VERSION, false);
}

add_action('init', 'hw_chapter_discussion_install_tables', 12);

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
 * Compute a holistic reader fan score for a specific story.
 * Formula:
 * fan_score = round(0.35*fan_strength + 0.30*fan_loyalty + 0.20*activity_score + 0.15*patronage_score)
 * All components normalized to 0..100.
 *
 * @param int $story_id
 * @param int $user_id
 * @param string $reader_key
 * @return array{available:bool,label:string,value:int|null,components:array<string,float>}
 */
function hw_chapter_discussion_reader_fan_profile($story_id, $user_id, $reader_key) {
    $story_id = (int) $story_id;
    $user_id = (int) $user_id;
    $reader_key = (string) $reader_key;
    if ($story_id <= 0 || $reader_key === '') {
        return ['available' => false, 'label' => 'New Reader', 'value' => null, 'components' => []];
    }

    $strength = (float) get_post_meta($story_id, 'hw_fan_strength_score', true);
    $loyalty = (float) get_post_meta($story_id, 'hw_fan_loyalty_score', true);
    $strength = max(0.0, min(100.0, $strength));
    $loyalty = max(0.0, min(100.0, $loyalty));

    global $wpdb;
    $comments_t = hw_table_name('hw_chapter_comments');
    $votes_t = hw_table_name('hw_chapter_comment_votes');
    $likes_t = hw_table_name('hw_chapter_likes');
    $interactions_t = hw_table_name('hw_reader_interactions');

    $comments_posted = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$comments_t} WHERE story_id = %d AND reader_key = %s",
        $story_id,
        $reader_key
    ));

    $votes_cast = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$votes_t} v INNER JOIN {$comments_t} c ON c.id = v.comment_id WHERE c.story_id = %d AND v.reader_key = %s",
        $story_id,
        $reader_key
    ));

    $votes_received = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COALESCE(SUM(c.up_count + c.down_count),0) FROM {$comments_t} c WHERE c.story_id = %d AND c.reader_key = %s",
        $story_id,
        $reader_key
    ));

    $chapter_likes = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$likes_t} l INNER JOIN {$wpdb->posts} p ON p.ID = l.chapter_id
         WHERE p.post_type = 'chapter' AND p.post_parent = %d AND l.reader_key = %s",
        $story_id,
        $reader_key
    ));

    $reviews = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$interactions_t} WHERE story_id = %d AND reader_key = %s AND interaction_type = 'review'",
        $story_id,
        $reader_key
    ));
    $progress = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$interactions_t} WHERE story_id = %d AND reader_key = %s AND interaction_type = 'chapter_progress'",
        $story_id,
        $reader_key
    ));
    $follows = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$interactions_t} WHERE story_id = %d AND reader_key = %s AND interaction_type = 'follow'",
        $story_id,
        $reader_key
    ));
    $favorites = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$interactions_t} WHERE story_id = %d AND reader_key = %s AND interaction_type = 'favorite'",
        $story_id,
        $reader_key
    ));

    $activity_raw = (12 * $comments_posted) + (2 * $votes_cast) + (1.5 * $votes_received) + (8 * $chapter_likes) + (10 * $reviews) + (8 * $progress);
    $activity = max(0.0, min(100.0, $activity_raw));
    $patronage_raw = (20 * $follows) + (15 * $favorites);
    $patronage = max(0.0, min(100.0, $patronage_raw));
    $score = (int) round((0.35 * $strength) + (0.30 * $loyalty) + (0.20 * $activity) + (0.15 * $patronage));
    $score = max(0, min(100, $score));

    if ($user_id <= 0 || ($score <= 0 && $comments_posted <= 0 && $votes_cast <= 0 && $chapter_likes <= 0 && $reviews <= 0 && $progress <= 0 && $follows <= 0 && $favorites <= 0)) {
        return [
            'available' => false,
            'label' => 'New Reader',
            'value' => null,
            'components' => ['fan_strength_score' => $strength, 'fan_loyalty_score' => $loyalty, 'activity_score' => $activity, 'patronage_score' => $patronage]
        ];
    }

    return [
        'available' => true,
        'label' => 'Fan Score ' . $score,
        'value' => $score,
        'components' => ['fan_strength_score' => $strength, 'fan_loyalty_score' => $loyalty, 'activity_score' => $activity, 'patronage_score' => $patronage]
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
    return [
        'name' => $name !== '' ? $name : 'Reader',
        'avatar' => $avatar ? esc_url_raw($avatar) : '',
        'fan_label' => (string) $fan['label'],
        'fan_score' => $fan['value'],
        'fan_components' => $fan['components'],
        'time_ago' => $time_ago,
    ];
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
    $up = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE comment_id = %d AND vote = 1", $comment_id));
    $down = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE comment_id = %d AND vote = -1", $comment_id));
    $wpdb->update(
        hw_table_name('hw_chapter_comments'),
        ['up_count' => $up, 'down_count' => $down, 'updated_at' => hw_now_mysql()],
        ['id' => $comment_id],
        ['%d', '%d', '%s'],
        ['%d']
    );
}

function hw_ajax_get_chapter_comments() {
    check_ajax_referer('hw_story_nonce', 'nonce');

    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    if (!hw_chapter_discussion_can_access_chapter($chapter_id)) {
        wp_send_json_error(['message' => 'Invalid chapter.']);
    }

    global $wpdb;
    $table = hw_table_name('hw_chapter_comments');
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, chapter_id, story_id, user_id, reader_key, parent_id, content, up_count, down_count, status, created_at
             FROM {$table}
             WHERE chapter_id = %d AND status = 'approved'
             ORDER BY (parent_id = 0) DESC, created_at ASC, id ASC",
            $chapter_id
        ),
        ARRAY_A
    );

    $reader_key = hw_current_user_or_guest_key();
    $votes_table = hw_table_name('hw_chapter_comment_votes');
    $mine = [];
    if (!empty($rows)) {
        $ids = array_map('intval', wp_list_pluck($rows, 'id'));
        $in = implode(',', array_fill(0, count($ids), '%d'));
        $sql = $wpdb->prepare(
            "SELECT comment_id, vote FROM {$votes_table} WHERE reader_key = %s AND comment_id IN ($in)",
            array_merge([$reader_key], $ids)
        );
        $vrows = $wpdb->get_results($sql, ARRAY_A);
        foreach ((array) $vrows as $vr) {
            $mine[(int) $vr['comment_id']] = (int) $vr['vote'];
        }
    }

    $out = [];
    foreach ((array) $rows as $r) {
        $cid = (int) $r['id'];
        $author = hw_chapter_discussion_author_payload(
            (int) ($r['story_id'] ?? 0),
            (int) ($r['user_id'] ?? 0),
            (string) ($r['reader_key'] ?? ''),
            (string) ($r['created_at'] ?? '')
        );
        $out[] = [
            'id' => $cid,
            'parent_id' => !empty($r['parent_id']) ? (int) $r['parent_id'] : null,
            'content' => $r['content'],
            'up_count' => (int) $r['up_count'],
            'down_count' => (int) $r['down_count'],
            'score' => (int) $r['up_count'] - (int) $r['down_count'],
            'created_at' => $r['created_at'],
            'my_vote' => isset($mine[$cid]) ? $mine[$cid] : 0,
            'author' => $author,
        ];
    }

    wp_send_json_success(['comments' => $out]);
}
add_action('wp_ajax_hw_get_chapter_comments', 'hw_ajax_get_chapter_comments');
add_action('wp_ajax_nopriv_hw_get_chapter_comments', 'hw_ajax_get_chapter_comments');

function hw_ajax_submit_chapter_comment() {
    check_ajax_referer('hw_story_nonce', 'nonce');

    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $parent_id = isset($_POST['parent_id']) ? absint($_POST['parent_id']) : 0;
    $content = isset($_POST['content']) ? wp_unslash((string) $_POST['content']) : '';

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

    if ($parent_id > 0) {
        global $wpdb;
        $ptable = hw_table_name('hw_chapter_comments');
        $ok = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$ptable} WHERE id = %d AND chapter_id = %d LIMIT 1", $parent_id, $chapter_id));
        if (!$ok) {
            wp_send_json_error(['message' => 'Invalid parent comment.']);
        }
    }

    $reader_key = hw_current_user_or_guest_key();
    $uid = hw_chapter_discussion_reader_user_id();
    $store_uid = $uid > 0 ? $uid : (int) hw_chapter_discussion_user_id_for_storage($reader_key);

    $transient_key = 'hw_cd_submit_' . md5($reader_key);
    $burst = (int) get_transient($transient_key);
    if ($burst > 8) {
        wp_send_json_error(['message' => 'Slow down; try again in a minute.']);
    }
    set_transient($transient_key, $burst + 1, 60);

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
            'content' => $content,
            'up_count' => 0,
            'down_count' => 0,
            'status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ],
        ['%d', '%d', '%d', '%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s']
    );

    if (!$inserted) {
        wp_send_json_error(['message' => 'Could not save comment.']);
    }

    $new_id = (int) $wpdb->insert_id;
    $author = hw_chapter_discussion_author_payload($story_id, $store_uid, $reader_key, $now);
    wp_send_json_success([
        'comment' => [
            'id' => $new_id,
            'parent_id' => $parent_id > 0 ? $parent_id : null,
            'content' => $content,
            'up_count' => 0,
            'down_count' => 0,
            'score' => 0,
            'created_at' => $now,
            'my_vote' => 0,
            'author' => $author,
        ],
    ]);
}
add_action('wp_ajax_hw_submit_chapter_comment', 'hw_ajax_submit_chapter_comment');
add_action('wp_ajax_nopriv_hw_submit_chapter_comment', 'hw_ajax_submit_chapter_comment');

function hw_ajax_vote_chapter_comment() {
    check_ajax_referer('hw_story_nonce', 'nonce');

    $comment_id = isset($_POST['comment_id']) ? absint($_POST['comment_id']) : 0;
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    $vote_value = isset($_POST['vote_value']) ? (int) $_POST['vote_value'] : 0;

    if (!in_array($vote_value, [1, -1], true) || !hw_chapter_discussion_can_access_chapter($chapter_id)) {
        wp_send_json_error(['message' => 'Invalid vote or chapter.']);
    }

    global $wpdb;
    $ctable = hw_table_name('hw_chapter_comments');
    $row = $wpdb->get_row(
        $wpdb->prepare("SELECT id, chapter_id FROM {$ctable} WHERE id = %d AND chapter_id = %d LIMIT 1", $comment_id, $chapter_id),
        ARRAY_A
    );
    if (empty($row['id'])) {
        wp_send_json_error(['message' => 'Comment not found.']);
    }

    $reader_key = hw_current_user_or_guest_key();
    $vtable = hw_table_name('hw_chapter_comment_votes');
    $existing = $wpdb->get_row(
        $wpdb->prepare("SELECT id, vote FROM {$vtable} WHERE comment_id = %d AND reader_key = %s LIMIT 1", $comment_id, $reader_key),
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
    $r2 = $wpdb->get_row($wpdb->prepare("SELECT up_count, down_count FROM {$ctable} WHERE id = %d", $comment_id), ARRAY_A);
    $new_row = $wpdb->get_row($wpdb->prepare("SELECT vote FROM {$vtable} WHERE comment_id = %d AND reader_key = %s LIMIT 1", $comment_id, $reader_key), ARRAY_A);
    $active = !empty($new_row) ? (int) $new_row['vote'] : 0;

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
            "SELECT emoji, COUNT(*) AS c FROM {$etable} WHERE chapter_id = %d GROUP BY emoji ORDER BY c DESC, emoji ASC",
            $chapter_id
        ),
        ARRAY_A
    );

    $mine_row = $wpdb->get_row(
        $wpdb->prepare("SELECT emoji FROM {$etable} WHERE chapter_id = %d AND reader_key = %s LIMIT 1", $chapter_id, $reader_key),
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

    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    if (!hw_chapter_discussion_can_access_chapter($chapter_id)) {
        wp_send_json_error(['message' => 'Invalid chapter.']);
    }

    wp_send_json_success(hw_chapter_discussion_emoji_payload($chapter_id));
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

    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $emoji = isset($_POST['emoji']) ? wp_unslash((string) $_POST['emoji']) : '';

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

    $allowed = hw_chapter_discussion_allowed_emojis();
    if (!in_array($emoji, $allowed, true)) {
        wp_send_json_error(['message' => 'Invalid emoji.']);
    }

    $reader_key = hw_current_user_or_guest_key();
    $uid = hw_chapter_discussion_reader_user_id();
    $store_uid = $uid > 0 ? $uid : hw_chapter_discussion_user_id_for_storage($reader_key);
    $etable = hw_table_name('hw_chapter_emoji_reactions');
    $now = hw_now_mysql();

    global $wpdb;
    $existing = $wpdb->get_row(
        $wpdb->prepare("SELECT id, emoji FROM {$etable} WHERE chapter_id = %d AND reader_key = %s LIMIT 1", $chapter_id, $reader_key),
        ARRAY_A
    );

    if (!empty($existing['id']) && (string) $existing['emoji'] === $emoji) {
        $wpdb->delete($etable, ['id' => (int) $existing['id']], ['%d']);
    } elseif (!empty($existing['id'])) {
        $wpdb->update(
            $etable,
            ['emoji' => $emoji, 'updated_at' => $now],
            ['id' => (int) $existing['id']],
            ['%s', '%s'],
            ['%d']
        );
    } else {
        $wpdb->insert(
            $etable,
            [
                'chapter_id' => $chapter_id,
                'story_id' => $story_id,
                'user_id' => $store_uid > 0 ? $store_uid : 0,
                'reader_key' => $reader_key,
                'emoji' => $emoji,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%d', '%d', '%s', '%s', '%s', '%s']
        );
    }

    wp_send_json_success(hw_chapter_discussion_emoji_payload($chapter_id));
}
add_action('wp_ajax_hw_set_chapter_emoji_reaction', 'hw_ajax_set_chapter_emoji_reaction');
add_action('wp_ajax_nopriv_hw_set_chapter_emoji_reaction', 'hw_ajax_set_chapter_emoji_reaction');
