<?php
/**
 * Hearth Recommendations — Native, attribution-tracked author cross-promotion
 * with up to 3 active recommendations per story and optional 1-click mutual swap requests.
 *
 * Organic Ranking Firewall: recommendation clicks increment only the partner
 * attribution counter on hw_story_recommendations and never bypass organic
 * discovery scoring or quarantine rules.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_STORY_RECS_DB_VERSION')) {
    define('HW_STORY_RECS_DB_VERSION', '1.0.0');
}

if (!defined('HW_STORY_RECS_MAX_ACTIVE')) {
    define('HW_STORY_RECS_MAX_ACTIVE', 3);
}

if (!function_exists('hw_story_recs_table')) {
    function hw_story_recs_table(): string {
        global $wpdb;
        if (function_exists('hw_table_name')) {
            return hw_table_name('hw_story_recommendations');
        }
        return $wpdb->prefix . 'hw_story_recommendations';
    }
}

if (!function_exists('hw_story_recs_install')) {
    function hw_story_recs_install(): void {
        global $wpdb;
        if (get_option('hw_story_recs_db_version') === HW_STORY_RECS_DB_VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = hw_story_recs_table();
        $charset = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            from_story_id BIGINT UNSIGNED NOT NULL,
            to_story_id BIGINT UNSIGNED NOT NULL,
            from_author_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            to_author_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            blurb VARCHAR(160) NOT NULL DEFAULT '',
            position TINYINT UNSIGNED NOT NULL DEFAULT 1,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            is_mutual TINYINT(1) NOT NULL DEFAULT 0,
            clicks INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_story_pair (from_story_id, to_story_id),
            KEY idx_from_status (from_story_id, status, position),
            KEY idx_to_author_status (to_author_id, status, updated_at),
            KEY idx_from_author (from_author_id, status)
        ) {$charset}");

        update_option('hw_story_recs_db_version', HW_STORY_RECS_DB_VERSION, false);
    }
}

if (!function_exists('hw_story_recs_table_ready')) {
    function hw_story_recs_table_ready(): bool {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        global $wpdb;
        $table = hw_story_recs_table();
        $ready = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        return $ready;
    }
}

if (!function_exists('hw_story_recs_user_owns_story')) {
    function hw_story_recs_user_owns_story(int $story_id, int $user_id): bool {
        if ($story_id <= 0 || $user_id <= 0) {
            return false;
        }
        $post = get_post($story_id);
        if (!$post instanceof WP_Post || $post->post_type !== 'story') {
            return false;
        }
        if ((int) $post->post_author === $user_id) {
            return true;
        }
        return user_can($user_id, 'edit_others_posts');
    }
}

if (!function_exists('hw_story_recs_get_active')) {
    /**
     * Hydrated active recommendations for a story (capped at HW_STORY_RECS_MAX_ACTIVE).
     *
     * @param int $story_id
     * @return list<array<string,mixed>>
     */
    function hw_story_recs_get_active(int $story_id): array {
        if ($story_id <= 0 || !hw_story_recs_table_ready()) {
            return [];
        }
        global $wpdb;
        $table = hw_story_recs_table();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, from_story_id, to_story_id, blurb, position, is_mutual, clicks
             FROM %i
             WHERE from_story_id = %d AND status = 'active'
             ORDER BY position ASC, id ASC
             LIMIT %d",
            $table,
            $story_id,
            HW_STORY_RECS_MAX_ACTIVE
        ), ARRAY_A);
        if (!is_array($rows) || empty($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $to_id = (int) ($row['to_story_id'] ?? 0);
            if ($to_id <= 0 || get_post_status($to_id) !== 'publish') {
                continue;
            }
            $to_author_id = (int) get_post_field('post_author', $to_id);
            $genres = wp_get_object_terms($to_id, 'genre', ['fields' => 'names']);
            $genre = (is_array($genres) && !empty($genres)) ? (string) $genres[0] : '';
            $chapters = (int) get_post_meta($to_id, 'hw_story_published_chapter_count', true);
            $rating = (float) get_post_meta($to_id, 'rating_weighted', true);
            $url = add_query_arg([
                'ref' => 'author_rec',
                'rec_from' => $story_id,
            ], (string) get_permalink($to_id));
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'from_story_id' => $story_id,
                'to_story_id' => $to_id,
                'title' => (string) get_the_title($to_id),
                'author' => (string) get_the_author_meta('display_name', $to_author_id),
                'cover_url' => (string) get_the_post_thumbnail_url($to_id, 'medium'),
                'genre' => $genre,
                'chapters' => $chapters,
                'rating' => $rating,
                'blurb' => (string) ($row['blurb'] ?? ''),
                'is_mutual' => !empty($row['is_mutual']),
                'clicks' => (int) ($row['clicks'] ?? 0),
                'url' => $url,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_story_recs_get_incoming_swaps')) {
    /**
     * Pending mutual swap requests addressed to an author's stories.
     *
     * @param int $author_id
     * @return list<array<string,mixed>>
     */
    function hw_story_recs_get_incoming_swaps(int $author_id): array {
        if ($author_id <= 0 || !hw_story_recs_table_ready()) {
            return [];
        }
        global $wpdb;
        $table = hw_story_recs_table();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, from_story_id, to_story_id, from_author_id, blurb, created_at
             FROM %i
             WHERE to_author_id = %d AND status = 'pending'
             ORDER BY created_at DESC
             LIMIT 20",
            $table,
            $author_id
        ), ARRAY_A);
        if (!is_array($rows) || empty($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $from_id = (int) ($row['from_story_id'] ?? 0);
            $to_id = (int) ($row['to_story_id'] ?? 0);
            if ($from_id <= 0 || $to_id <= 0) {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'from_story_id' => $from_id,
                'from_story_title' => (string) get_the_title($from_id),
                'from_author_name' => (string) get_the_author_meta('display_name', (int) ($row['from_author_id'] ?? 0)),
                'to_story_id' => $to_id,
                'to_story_title' => (string) get_the_title($to_id),
                'blurb' => (string) ($row['blurb'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_story_recs_save')) {
    /**
     * Save or update a recommendation (max 3 active per story).
     *
     * @return array{ok:bool,message?:string,id?:int}
     */
    function hw_story_recs_save(int $from_story_id, int $to_story_id, int $actor_id, string $blurb = '', bool $request_mutual = false): array {
        if (!hw_story_recs_table_ready()) {
            return ['ok' => false, 'message' => __('Recommendations storage is not ready yet.', 'default')];
        }
        if ($from_story_id <= 0 || $to_story_id <= 0 || $from_story_id === $to_story_id) {
            return ['ok' => false, 'message' => __('Choose another published story to recommend.', 'default')];
        }
        if (!hw_story_recs_user_owns_story($from_story_id, $actor_id)) {
            return ['ok' => false, 'message' => __('You do not have permission to edit recommendations for this story.', 'default')];
        }
        $target = get_post($to_story_id);
        if (!$target instanceof WP_Post || $target->post_type !== 'story' || $target->post_status !== 'publish') {
            return ['ok' => false, 'message' => __('Recommended story must be published.', 'default')];
        }

        global $wpdb;
        $table = hw_story_recs_table();
        $now = current_time('mysql');
        $clean_blurb = mb_substr(trim(wp_strip_all_tags($blurb)), 0, 160);
        $to_author_id = (int) $target->post_author;

        $existing_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE from_story_id = %d AND to_story_id = %d",
            $table,
            $from_story_id,
            $to_story_id
        ));

        if ($existing_id <= 0) {
            $active_count = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE from_story_id = %d AND status = 'active'",
                $table,
                $from_story_id
            ));
            if ($active_count >= HW_STORY_RECS_MAX_ACTIVE) {
                return ['ok' => false, 'message' => sprintf(__('You can have at most %d active recommendations per story.', 'default'), HW_STORY_RECS_MAX_ACTIVE)];
            }
            $pos = min(HW_STORY_RECS_MAX_ACTIVE, $active_count + 1);
            $wpdb->insert($table, [
                'from_story_id' => $from_story_id,
                'to_story_id' => $to_story_id,
                'from_author_id' => $actor_id,
                'to_author_id' => $to_author_id,
                'blurb' => $clean_blurb,
                'position' => $pos,
                'status' => 'active',
                'is_mutual' => 0,
                'clicks' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ], ['%d', '%d', '%d', '%d', '%s', '%d', '%s', '%d', '%d', '%s', '%s']);
            $existing_id = (int) $wpdb->insert_id;
        } else {
            $wpdb->update($table, [
                'blurb' => $clean_blurb,
                'status' => 'active',
                'updated_at' => $now,
            ], ['id' => $existing_id], ['%s', '%s', '%s'], ['%d']);
        }

        // Optional 1-click mutual swap request (creates a pending reciprocal row for the partner author).
        if ($request_mutual && $to_author_id > 0 && $to_author_id !== $actor_id) {
            $recip = $wpdb->get_row($wpdb->prepare(
                "SELECT id, status FROM %i WHERE from_story_id = %d AND to_story_id = %d",
                $table,
                $to_story_id,
                $from_story_id
            ), ARRAY_A);
            if (is_array($recip) && ($recip['status'] ?? '') === 'active') {
                $wpdb->update($table, ['is_mutual' => 1, 'updated_at' => $now], ['id' => $existing_id], ['%d', '%s'], ['%d']);
                $wpdb->update($table, ['is_mutual' => 1, 'updated_at' => $now], ['id' => (int) $recip['id']], ['%d', '%s'], ['%d']);
            } elseif (!is_array($recip)) {
                $wpdb->insert($table, [
                    'from_story_id' => $to_story_id,
                    'to_story_id' => $from_story_id,
                    'from_author_id' => $to_author_id,
                    'to_author_id' => $to_author_id,
                    'blurb' => '',
                    'position' => HW_STORY_RECS_MAX_ACTIVE,
                    'status' => 'pending',
                    'is_mutual' => 0,
                    'clicks' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], ['%d', '%d', '%d', '%d', '%s', '%d', '%s', '%d', '%d', '%s', '%s']);
                if (function_exists('hw_notifications_insert')) {
                    hw_notifications_insert(
                        'user_' . (int) $to_author_id,
                        'story_rec_swap',
                        (int) $to_story_id,
                        0,
                        [
                            'title' => sprintf(
                                /* translators: 1: author name, 2: story title */
                                __('%1$s recommended your story and invited a Hearth Recommendation swap (%2$s).', 'default'),
                                (string) get_the_author_meta('display_name', $actor_id),
                                (string) get_the_title($from_story_id)
                            ),
                            'url' => function_exists('hw_author_dashboard_tab_url')
                                ? hw_author_dashboard_tab_url('analytics', ['hw_story' => $to_story_id])
                                : home_url('/studio/'),
                            'from_story_id' => (int) $from_story_id,
                            'actor_id' => (int) $actor_id,
                        ]
                    );
                }
            }
        }

        return ['ok' => true, 'id' => $existing_id];
    }
}

if (!function_exists('hw_story_recs_record_click')) {
    function hw_story_recs_record_click(int $from_story_id, int $to_story_id): void {
        if ($from_story_id <= 0 || $to_story_id <= 0 || !hw_story_recs_table_ready()) {
            return;
        }
        global $wpdb;
        $table = hw_story_recs_table();
        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET clicks = clicks + 1 WHERE from_story_id = %d AND to_story_id = %d AND status = 'active'",
            $table,
            $from_story_id,
            $to_story_id
        ));
    }
}

if (!function_exists('hw_story_recs_maybe_track_landing')) {
    /**
     * Attribute inbound ?ref=author_rec&rec_from=<story_id> landing clicks once per story view.
     */
    function hw_story_recs_maybe_track_landing(): void {
        if (is_admin() || !is_singular('story')) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only referral query params.
        $ref = isset($_GET['ref']) ? sanitize_key((string) wp_unslash($_GET['ref'])) : '';
        $from_id = isset($_GET['rec_from']) ? absint($_GET['rec_from']) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ($ref === 'author_rec' && $from_id > 0) {
            hw_story_recs_record_click($from_id, (int) get_the_ID());
        }
    }
}
add_action('template_redirect', 'hw_story_recs_maybe_track_landing', 20);

if (!function_exists('hw_story_recs_render_strip')) {
    /**
     * Compact clay strip of an author's active Hearth Recommendations (max 3).
     * Shared by the End-of-Latest-Chapter Caught-Up card and Story Page.
     */
    function hw_story_recs_render_strip(int $story_id, string $heading = ''): string {
        $recs = hw_story_recs_get_active($story_id);
        if (empty($recs)) {
            return '';
        }
        $title = $heading !== '' ? $heading : __('Author recommends', 'default');
        ob_start();
        ?>
        <div class="hw-story-recs" aria-label="<?php echo esc_attr($title); ?>">
            <h4 class="hw-story-recs__h"><?php echo esc_html($title); ?></h4>
            <div class="hw-story-recs__grid">
                <?php foreach ($recs as $rec) : ?>
                    <a class="hw-story-recs__card" href="<?php echo esc_url((string) $rec['url']); ?>">
                        <?php if (!empty($rec['cover_url'])) : ?>
                            <span class="hw-story-recs__cv"><img src="<?php echo esc_url((string) $rec['cover_url']); ?>" alt="<?php echo esc_attr((string) $rec['title']); ?>" loading="lazy" /></span>
                        <?php endif; ?>
                        <span class="hw-story-recs__meta">
                            <strong><?php echo esc_html((string) $rec['title']); ?></strong>
                            <em><?php echo esc_html(trim((string) $rec['author'] . (!empty($rec['genre']) ? ' · ' . (string) $rec['genre'] : ''))); ?></em>
                            <?php if (!empty($rec['blurb'])) : ?>
                                <span class="hw-story-recs__blurb"><?php echo esc_html((string) $rec['blurb']); ?></span>
                            <?php endif; ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

add_action('hw_reader_caught_up_after_actions', static function ($story_id) {
    $html = hw_story_recs_render_strip((int) $story_id);
    if ($html !== '') {
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}, 10, 1);

/* ============================================================
   AJAX HANDLERS (hw_story_nonce)
============================================================ */

add_action('wp_ajax_hw_story_rec_save', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $from_id = isset($_POST['from_story_id']) ? absint($_POST['from_story_id']) : 0;
    $to_id = isset($_POST['to_story_id']) ? absint($_POST['to_story_id']) : 0;
    $blurb = isset($_POST['blurb']) ? sanitize_text_field(wp_unslash((string) $_POST['blurb'])) : '';
    $mutual = !empty($_POST['request_mutual']);
    $res = hw_story_recs_save($from_id, $to_id, $uid, $blurb, $mutual);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => $res['message'] ?? __('Could not save recommendation.', 'default')], 400);
    }
    wp_send_json_success(['id' => (int) ($res['id'] ?? 0), 'recs' => hw_story_recs_get_active($from_id)]);
});

add_action('wp_ajax_hw_story_rec_remove', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $from_id = isset($_POST['from_story_id']) ? absint($_POST['from_story_id']) : 0;
    $to_id = isset($_POST['to_story_id']) ? absint($_POST['to_story_id']) : 0;
    if (!hw_story_recs_user_owns_story($from_id, $uid) || !hw_story_recs_table_ready()) {
        wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
    }
    global $wpdb;
    $table = hw_story_recs_table();
    $wpdb->update($table, [
        'status' => 'removed',
        'is_mutual' => 0,
        'updated_at' => current_time('mysql'),
    ], ['from_story_id' => $from_id, 'to_story_id' => $to_id], ['%s', '%d', '%s'], ['%d', '%d']);
    wp_send_json_success(['recs' => hw_story_recs_get_active($from_id)]);
});

add_action('wp_ajax_hw_story_rec_respond_swap', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $rec_id = isset($_POST['rec_id']) ? absint($_POST['rec_id']) : 0;
    $decision = isset($_POST['decision']) ? sanitize_key((string) wp_unslash($_POST['decision'])) : '';
    if ($rec_id <= 0 || !in_array($decision, ['accept', 'decline'], true) || !hw_story_recs_table_ready()) {
        wp_send_json_error(['message' => __('Invalid swap response.', 'default')], 400);
    }
    global $wpdb;
    $table = hw_story_recs_table();
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d AND status = 'pending'", $table, $rec_id), ARRAY_A);
    if (!is_array($row) || !hw_story_recs_user_owns_story((int) $row['from_story_id'], $uid)) {
        wp_send_json_error(['message' => __('Swap request not found or unauthorized.', 'default')], 403);
    }
    $now = current_time('mysql');
    if ($decision === 'decline') {
        $wpdb->update($table, ['status' => 'removed', 'updated_at' => $now], ['id' => $rec_id], ['%s', '%s'], ['%d']);
        wp_send_json_success(['status' => 'declined']);
    }
    $active_cnt = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE from_story_id = %d AND status = 'active'",
        $table,
        (int) $row['from_story_id']
    ));
    if ($active_cnt >= HW_STORY_RECS_MAX_ACTIVE) {
        wp_send_json_error(['message' => sprintf(__('Remove one active recommendation before accepting (max %d).', 'default'), HW_STORY_RECS_MAX_ACTIVE)], 400);
    }
    $wpdb->update($table, [
        'status' => 'active',
        'is_mutual' => 1,
        'position' => min(HW_STORY_RECS_MAX_ACTIVE, $active_cnt + 1),
        'updated_at' => $now,
    ], ['id' => $rec_id], ['%s', '%d', '%d', '%s'], ['%d']);
    $wpdb->update($table, ['is_mutual' => 1, 'updated_at' => $now], [
        'from_story_id' => (int) $row['to_story_id'],
        'to_story_id' => (int) $row['from_story_id'],
    ], ['%d', '%s'], ['%d', '%d']);
    wp_send_json_success(['status' => 'accepted']);
});

if (!function_exists('hw_ajax_story_rec_search')) {
    function hw_ajax_story_rec_search(): void {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Please log in.', 'default')], 401);
        }
        check_ajax_referer('hw_story_recs_nonce', 'nonce');
        $raw_q = filter_input(INPUT_POST, 'q');
        $q = is_string($raw_q) ? sanitize_text_field(wp_unslash($raw_q)) : '';
        $exclude_id = absint(filter_input(INPUT_POST, 'exclude_id'));
        $args = [
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => 10,
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
        ];
        if ($q !== '') {
            $args['s'] = $q;
        }
        if ($exclude_id > 0) {
            $args['post__not_in'] = [$exclude_id];
        }
        $posts = get_posts($args);
        $items = [];
        foreach ($posts as $p) {
            if (!($p instanceof WP_Post)) {
                continue;
            }
            $author_name = (string) get_the_author_meta('display_name', (int) $p->post_author);
            $items[] = [
                'id' => (int) $p->ID,
                'title' => (string) get_the_title($p->ID),
                'author' => $author_name !== '' ? $author_name : __('Author', 'default'),
            ];
        }
        wp_send_json_success(['items' => $items]);
    }
    add_action('wp_ajax_hw_story_rec_search', 'hw_ajax_story_rec_search');
}
