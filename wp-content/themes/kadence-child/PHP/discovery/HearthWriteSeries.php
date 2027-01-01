<?php
/**
 * Multi-Book Series: schema, rewrite landing page (/series/{slug}/),
 * Story Hero strip, Chapter Reader continuation card, and AJAX management.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_SERIES_DB_VERSION')) {
    define('HW_SERIES_DB_VERSION', '1.0.0');
}

if (!function_exists('hw_series_install')) {
    /**
     * Install / upgrade hw_series and hw_series_items tables.
     */
    function hw_series_install(): void {
        if (get_option('hw_series_db_v', '') === HW_SERIES_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $series_t = hw_table_name('hw_series');
        $items_t = hw_table_name('hw_series_items');

        $sql_series = "CREATE TABLE {$series_t} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            author_id BIGINT UNSIGNED NOT NULL,
            slug VARCHAR(120) NOT NULL,
            title VARCHAR(200) NOT NULL,
            synopsis TEXT NULL,
            cover_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'ongoing',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_slug (slug),
            KEY idx_author (author_id)
        ) {$charset};";

        $sql_items = "CREATE TABLE {$items_t} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            series_id BIGINT UNSIGNED NOT NULL,
            story_id BIGINT UNSIGNED NOT NULL,
            book_order SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            entry_label VARCHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_story (story_id),
            KEY idx_series_order (series_id, book_order)
        ) {$charset};";

        dbDelta($sql_series);
        dbDelta($sql_items);

        update_option('hw_series_db_v', HW_SERIES_DB_VERSION, false);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_series_url')) {
    function hw_series_url(string $slug): string {
        $slug = sanitize_title($slug);
        if ($slug === '') {
            return home_url('/');
        }
        return home_url('/series/' . rawurlencode($slug) . '/');
    }
}

if (!function_exists('hw_series_allowed_statuses')) {
    /** @return list<string> */
    function hw_series_allowed_statuses(): array {
        return ['ongoing', 'completed', 'hiatus'];
    }
}

if (!function_exists('hw_series_user_can_manage')) {
    function hw_series_user_can_manage(int $series_id, int $user_id): bool {
        $series_id = absint($series_id);
        $user_id = absint($user_id);
        if ($series_id <= 0 || $user_id <= 0) {
            return false;
        }
        if (function_exists('user_can') && user_can($user_id, 'edit_others_posts')) {
            return true;
        }
        $row = hw_series_get($series_id);
        return !empty($row) && (int) ($row['author_id'] ?? 0) === $user_id;
    }
}

if (!function_exists('hw_series_get')) {
    /** @return array<string,mixed>|null */
    function hw_series_get(int $series_id): ?array {
        $series_id = absint($series_id);
        if ($series_id <= 0 || !function_exists('hw_table_name')) {
            return null;
        }
        global $wpdb;
        $table = hw_table_name('hw_series');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            return null;
        }
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $series_id),
            ARRAY_A
        );
        return is_array($row) && !empty($row['id']) ? $row : null;
    }
}

if (!function_exists('hw_series_get_by_slug')) {
    /** @return array<string,mixed>|null */
    function hw_series_get_by_slug(string $slug): ?array {
        $slug = sanitize_title($slug);
        if ($slug === '' || !function_exists('hw_table_name')) {
            return null;
        }
        global $wpdb;
        $table = hw_table_name('hw_series');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            return null;
        }
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM %i WHERE slug = %s LIMIT 1', $table, $slug),
            ARRAY_A
        );
        return is_array($row) && !empty($row['id']) ? $row : null;
    }
}

if (!function_exists('hw_series_get_items')) {
    /**
     * Ordered books in a series.
     *
     * @param int $series_id
     * @return list<array<string,mixed>>
     */
    function hw_series_get_items(int $series_id): array {
        $series_id = absint($series_id);
        if ($series_id <= 0 || !function_exists('hw_table_name')) {
            return [];
        }
        global $wpdb;
        $table = hw_table_name('hw_series_items');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            return [];
        }
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, series_id, story_id, book_order, entry_label, created_at
                 FROM %i
                 WHERE series_id = %d
                 ORDER BY book_order ASC, id ASC',
                $table,
                $series_id
            ),
            ARRAY_A
        );
        $out = [];
        foreach ((array) $rows as $row) {
            $sid = (int) ($row['story_id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            $order = max(1, (int) ($row['book_order'] ?? 1));
            $label = trim((string) ($row['entry_label'] ?? ''));
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'series_id' => $series_id,
                'story_id' => $sid,
                'book_order' => $order,
                'entry_label' => $label !== '' ? $label : sprintf(__('Book %d', 'default'), $order),
                'title' => (string) get_the_title($sid),
                'url' => (string) get_permalink($sid),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_story_series_context')) {
    /**
     * Series placement context for a story (used on Story Hero and final chapter continuation).
     *
     * @param int $story_id
     * @return array<string,mixed>|null
     */
    function hw_story_series_context(int $story_id): ?array {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_table_name')) {
            return null;
        }
        global $wpdb;
        $items_t = hw_table_name('hw_series_items');
        $series_t = hw_table_name('hw_series');
        $exists = function_exists('hw_table_exists')
            ? (hw_table_exists($items_t) && hw_table_exists($series_t))
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $items_t)) === $items_t);
        if (!$exists) {
            return null;
        }
        $item = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT series_id, book_order, entry_label FROM %i WHERE story_id = %d LIMIT 1',
                $items_t,
                $story_id
            ),
            ARRAY_A
        );
        if (empty($item['series_id'])) {
            return null;
        }
        $series_id = (int) $item['series_id'];
        $series = hw_series_get($series_id);
        if (!$series) {
            return null;
        }
        $books = hw_series_get_items($series_id);
        $total = count($books);
        $pos = 0;
        $prev = null;
        $next = null;
        foreach ($books as $i => $book) {
            if ((int) $book['story_id'] === $story_id) {
                $pos = $i + 1;
                if ($i > 0) {
                    $prev = $books[$i - 1];
                }
                if ($i < ($total - 1)) {
                    $next = $books[$i + 1];
                }
                break;
            }
        }
        $order = max(1, (int) ($item['book_order'] ?? $pos));
        $label = trim((string) ($item['entry_label'] ?? ''));

        return [
            'series_id' => $series_id,
            'title' => (string) ($series['title'] ?? ''),
            'slug' => (string) ($series['slug'] ?? ''),
            'url' => hw_series_url((string) ($series['slug'] ?? '')),
            'status' => (string) ($series['status'] ?? 'ongoing'),
            'book_order' => $order,
            'position' => $pos > 0 ? $pos : $order,
            'entry_label' => $label !== '' ? $label : sprintf(__('Book %d', 'default'), $order),
            'total_books' => max(1, $total),
            'prev_story' => $prev,
            'next_story' => $next,
        ];
    }
}

if (!function_exists('hw_series_is_following')) {
    function hw_series_is_following(int $series_id, int $user_id): bool {
        $series_id = absint($series_id);
        $user_id = absint($user_id);
        if ($series_id <= 0 || $user_id <= 0) {
            return false;
        }
        $followed = get_user_meta($user_id, 'hw_followed_series_ids', true);
        if (!is_array($followed)) {
            return false;
        }
        return in_array($series_id, array_map('absint', $followed), true);
    }
}

if (!function_exists('hw_series_toggle_follow')) {
    /**
     * Toggle Follow Series for a logged-in reader.
     *
     * @return array<string,mixed>
     */
    function hw_series_toggle_follow(int $series_id, int $user_id): array {
        $series_id = absint($series_id);
        $user_id = absint($user_id);
        if ($series_id <= 0 || $user_id <= 0) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid series.'];
        }
        $series = hw_series_get($series_id);
        if (!$series) {
            return ['ok' => false, 'status' => 404, 'message' => 'Series not found.'];
        }
        $followed = get_user_meta($user_id, 'hw_followed_series_ids', true);
        $ids = is_array($followed) ? array_values(array_unique(array_filter(array_map('absint', $followed)))) : [];
        $was_following = in_array($series_id, $ids, true);
        if ($was_following) {
            $ids = array_values(array_diff($ids, [$series_id]));
            $now_following = false;
        } else {
            $ids[] = $series_id;
            $now_following = true;
        }
        update_user_meta($user_id, 'hw_followed_series_ids', $ids);

        $count_opt = 'hw_series_follow_count_' . $series_id;
        $count = max(0, (int) get_option($count_opt, 0) + ($now_following ? 1 : -1));
        update_option($count_opt, $count, false);

        return [
            'ok' => true,
            'series_id' => $series_id,
            'following' => $now_following,
            'follower_count' => $count,
        ];
    }
}

if (!function_exists('hw_series_save_record')) {
    /**
     * Create or update a series owned by $actor_id.
     *
     * @param int                 $actor_id
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    function hw_series_save_record(int $actor_id, array $input): array {
        $actor_id = absint($actor_id);
        if ($actor_id <= 0) {
            return ['ok' => false, 'status' => 401, 'message' => 'Login required.'];
        }
        $series_id = absint($input['series_id'] ?? 0);
        $title = trim(sanitize_text_field((string) ($input['title'] ?? '')));
        if ($title === '' || mb_strlen($title) > 200) {
            return ['ok' => false, 'status' => 400, 'message' => 'Title is required (max 200 characters).'];
        }
        $synopsis = trim(wp_kses_post((string) ($input['synopsis'] ?? '')));
        if (mb_strlen(wp_strip_all_tags($synopsis)) > 3000) {
            return ['ok' => false, 'status' => 400, 'message' => 'Synopsis is too long.'];
        }
        $status = sanitize_key((string) ($input['status'] ?? 'ongoing'));
        if (!in_array($status, hw_series_allowed_statuses(), true)) {
            $status = 'ongoing';
        }
        $cover_id = absint($input['cover_id'] ?? 0);
        $raw_slug = trim((string) ($input['slug'] ?? ''));
        $slug = sanitize_title($raw_slug !== '' ? $raw_slug : $title);
        if ($slug === '') {
            $slug = 'series-' . $actor_id . '-' . time();
        }
        $slug = substr($slug, 0, 120);

        global $wpdb;
        $table = hw_table_name('hw_series');
        $now = function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql');

        if ($series_id > 0) {
            if (!hw_series_user_can_manage($series_id, $actor_id)) {
                return ['ok' => false, 'status' => 403, 'message' => 'Only the series owner can edit this series.'];
            }
            $collision = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT id FROM %i WHERE slug = %s AND id <> %d LIMIT 1',
                $table,
                $slug,
                $series_id
            ));
            if ($collision > 0) {
                $slug = substr($slug, 0, 108) . '-' . $series_id;
            }
            $updated = $wpdb->update(
                $table,
                [
                    'slug' => $slug,
                    'title' => $title,
                    'synopsis' => $synopsis,
                    'cover_id' => $cover_id,
                    'status' => $status,
                    'updated_at' => $now,
                ],
                ['id' => $series_id],
                ['%s', '%s', '%s', '%d', '%s', '%s'],
                ['%d']
            );
            if ($updated === false) {
                return ['ok' => false, 'status' => 500, 'message' => 'Could not update series.'];
            }
            return [
                'ok' => true,
                'series_id' => $series_id,
                'slug' => $slug,
                'url' => hw_series_url($slug),
                'title' => $title,
                'status' => $status,
            ];
        }

        $collision = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM %i WHERE slug = %s LIMIT 1',
            $table,
            $slug
        ));
        if ($collision > 0) {
            $slug = substr($slug, 0, 108) . '-' . substr((string) time(), -6);
        }
        $inserted = $wpdb->insert(
            $table,
            [
                'author_id' => $actor_id,
                'slug' => $slug,
                'title' => $title,
                'synopsis' => $synopsis,
                'cover_id' => $cover_id,
                'status' => $status,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s']
        );
        if (!$inserted) {
            return ['ok' => false, 'status' => 500, 'message' => 'Could not create series.'];
        }
        $new_id = (int) $wpdb->insert_id;
        return [
            'ok' => true,
            'series_id' => $new_id,
            'slug' => $slug,
            'url' => hw_series_url($slug),
            'title' => $title,
            'status' => $status,
        ];
    }
}

if (!function_exists('hw_series_delete_record')) {
    /** @return array<string,mixed> */
    function hw_series_delete_record(int $series_id, int $actor_id): array {
        $series_id = absint($series_id);
        $actor_id = absint($actor_id);
        if ($series_id <= 0 || $actor_id <= 0) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid series.'];
        }
        if (!hw_series_user_can_manage($series_id, $actor_id)) {
            return ['ok' => false, 'status' => 403, 'message' => 'Only the series owner can delete this series.'];
        }
        global $wpdb;
        $wpdb->delete(hw_table_name('hw_series_items'), ['series_id' => $series_id], ['%d']);
        $wpdb->delete(hw_table_name('hw_series'), ['id' => $series_id], ['%d']);
        return ['ok' => true, 'series_id' => $series_id, 'deleted' => true];
    }
}

if (!function_exists('hw_series_assign_story_record')) {
    /**
     * Assign or remove a story from a series.
     *
     * @return array<string,mixed>
     */
    function hw_series_assign_story_record(
        int $series_id,
        int $story_id,
        int $actor_id,
        int $book_order = 1,
        string $entry_label = '',
        bool $remove = false
    ): array {
        $series_id = absint($series_id);
        $story_id = absint($story_id);
        $actor_id = absint($actor_id);
        if ($story_id <= 0 || $actor_id <= 0) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid story.'];
        }
        $story = get_post($story_id);
        if (!$story || (string) ($story->post_type ?? '') !== 'story') {
            return ['ok' => false, 'status' => 404, 'message' => 'Story not found.'];
        }
        $owns_story = ((int) ($story->post_author ?? 0) === $actor_id)
            || (function_exists('user_can') && user_can($actor_id, 'edit_others_posts'));
        if (!$owns_story) {
            return ['ok' => false, 'status' => 403, 'message' => 'Only the story owner can assign series membership.'];
        }

        global $wpdb;
        $items_t = hw_table_name('hw_series_items');
        if ($remove || $series_id <= 0) {
            $wpdb->delete($items_t, ['story_id' => $story_id], ['%d']);
            return ['ok' => true, 'story_id' => $story_id, 'series_id' => 0, 'removed' => true];
        }
        if (!hw_series_user_can_manage($series_id, $actor_id)) {
            return ['ok' => false, 'status' => 403, 'message' => 'Only the series owner can add stories to this series.'];
        }
        $order = max(1, min(999, $book_order));
        $label = mb_substr(trim(sanitize_text_field($entry_label)), 0, 64);
        $now = function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql');

        $existing = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM %i WHERE story_id = %d LIMIT 1',
            $items_t,
            $story_id
        ));
        if ($existing > 0) {
            $wpdb->update(
                $items_t,
                [
                    'series_id' => $series_id,
                    'book_order' => $order,
                    'entry_label' => $label,
                ],
                ['id' => $existing],
                ['%d', '%d', '%s'],
                ['%d']
            );
        } else {
            $wpdb->insert(
                $items_t,
                [
                    'series_id' => $series_id,
                    'story_id' => $story_id,
                    'book_order' => $order,
                    'entry_label' => $label,
                    'created_at' => $now,
                ],
                ['%d', '%d', '%d', '%s', '%s']
            );
        }

        return [
            'ok' => true,
            'series_id' => $series_id,
            'story_id' => $story_id,
            'book_order' => $order,
            'entry_label' => $label,
        ];
    }
}

if (!function_exists('hw_series_reorder_items')) {
    /**
     * Reorder stories inside a series according to $ordered_story_ids.
     *
     * @param int       $series_id
     * @param int       $actor_id
     * @param list<int> $ordered_story_ids
     * @return array<string,mixed>
     */
    function hw_series_reorder_items(int $series_id, int $actor_id, array $ordered_story_ids): array {
        $series_id = absint($series_id);
        $actor_id = absint($actor_id);
        if ($series_id <= 0 || $actor_id <= 0) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid series.'];
        }
        if (!hw_series_user_can_manage($series_id, $actor_id)) {
            return ['ok' => false, 'status' => 403, 'message' => 'Only the series owner can reorder books.'];
        }
        $ids = array_values(array_unique(array_filter(array_map('absint', $ordered_story_ids))));
        if ($ids === []) {
            return ['ok' => false, 'status' => 400, 'message' => 'No stories provided.'];
        }
        global $wpdb;
        $items_t = hw_table_name('hw_series_items');
        $pos = 1;
        foreach ($ids as $sid) {
            $wpdb->update(
                $items_t,
                ['book_order' => $pos++],
                ['series_id' => $series_id, 'story_id' => $sid],
                ['%d'],
                ['%d', '%d']
            );
        }
        return ['ok' => true, 'series_id' => $series_id, 'order' => $ids];
    }
}

/* ============================================================
   STORY HERO STRIP & CHAPTER READER CONTINUATION CARD
============================================================ */

if (!function_exists('hw_series_story_hero_strip_html')) {
    /**
     * Compact Clay strip for Story Hero: "Part of Series · Book X of Y".
     */
    function hw_series_story_hero_strip_html(int $story_id): string {
        $ctx = hw_story_series_context($story_id);
        if (!$ctx) {
            return '';
        }
        $series_title = (string) ($ctx['title'] ?? '');
        $series_url = (string) ($ctx['url'] ?? '');
        $pos = (int) ($ctx['position'] ?? 1);
        $total = (int) ($ctx['total_books'] ?? 1);
        if ($series_title === '' || $series_url === '') {
            return '';
        }
        return '<div class="hw-series-strip" data-hw-series-strip>'
            . '<span class="hw-series-strip__label">' . esc_html__('Part of Series', 'default') . '</span>'
            . '<a class="hw-series-strip__link" href="' . esc_url($series_url) . '">' . esc_html($series_title) . '</a>'
            . '<span class="hw-series-strip__pos">' . esc_html(sprintf(__('Book %1$d of %2$d', 'default'), $pos, $total)) . '</span>'
            . '</div>';
    }
}

if (!function_exists('hw_series_continue_card_html')) {
    /**
     * Calm continuation card for the final chapter of a book in a series when a next book exists.
     */
    function hw_series_continue_card_html(int $story_id): string {
        $ctx = hw_story_series_context($story_id);
        if (!$ctx || empty($ctx['next_story']) || !is_array($ctx['next_story'])) {
            return '';
        }
        $next = $ctx['next_story'];
        $next_title = (string) ($next['title'] ?? '');
        $next_url = (string) ($next['url'] ?? '');
        $next_label = (string) ($next['entry_label'] ?? '');
        $series_title = (string) ($ctx['title'] ?? '');
        $series_url = (string) ($ctx['url'] ?? '');
        if ($next_title === '' || $next_url === '') {
            return '';
        }
        ob_start();
        ?>
        <aside class="hw-series-continue lib-slab" data-hw-series-continue aria-label="<?php esc_attr_e('Continue the series', 'default'); ?>">
            <div class="hw-series-continue__body">
                <span class="md-chip"><?php esc_html_e('Continue the series', 'default'); ?></span>
                <h3 class="hw-series-continue__title"><?php echo esc_html($next_title); ?></h3>
                <p class="hw-series-continue__meta">
                    <a href="<?php echo esc_url($series_url); ?>"><?php echo esc_html($series_title); ?></a>
                    <?php if ($next_label !== '') : ?>
                        &middot; <?php echo esc_html($next_label); ?>
                    <?php endif; ?>
                </p>
            </div>
            <a class="cbtn pri" href="<?php echo esc_url($next_url); ?>"><?php esc_html_e('Read next book', 'default'); ?></a>
        </aside>
        <?php
        return (string) ob_get_clean();
    }
}

/* ============================================================
   REWRITE ROUTE & CLAY LANDING PAGE (/series/{slug}/)
============================================================ */

if (!function_exists('hw_series_register_rewrite')) {
    function hw_series_register_rewrite(): void {
        add_rewrite_rule('^series/([^/]+)/?$', 'index.php?hw_series_slug=$matches[1]', 'top');
    }
}
add_action('init', 'hw_series_register_rewrite', 12);

add_filter('query_vars', static function (array $vars): array {
    $vars[] = 'hw_series_slug';
    return $vars;
});

if (!function_exists('hw_series_render_landing_html')) {
    /**
     * Render the Clay series landing page inner markup (matching series-landing-1440-dark.png).
     *
     * @param array<string,mixed>        $series
     * @param list<array<string,mixed>>  $books
     * @param int                        $viewer_id
     * @return string
     */
    function hw_series_render_landing_html(array $series, array $books, int $viewer_id = 0): string {
        $series_id = (int) ($series['id'] ?? 0);
        $author_id = (int) ($series['author_id'] ?? 0);
        $author_name = $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : '';
        $author_url = ($author_id > 0 && function_exists('hw_profile_url_for_user'))
            ? (string) hw_profile_url_for_user($author_id)
            : ($author_id > 0 ? (string) get_author_posts_url($author_id) : '');
        $title = (string) ($series['title'] ?? '');
        $synopsis = trim((string) ($series['synopsis'] ?? ''));
        $status = (string) ($series['status'] ?? 'ongoing');
        $status_label = ucfirst($status);
        $cover_id = (int) ($series['cover_id'] ?? 0);
        $cover_url = $cover_id > 0 ? (string) wp_get_attachment_image_url($cover_id, 'large') : '';

        $total_words = 0;
        foreach ($books as $b) {
            $sid = (int) ($b['story_id'] ?? 0);
            if ($sid > 0) {
                $total_words += (int) get_post_meta($sid, 'hw_story_word_count_cached', true);
                if ($cover_url === '') {
                    $thumb = (int) get_post_thumbnail_id($sid);
                    if ($thumb > 0) {
                        $cover_url = (string) wp_get_attachment_image_url($thumb, 'large');
                    }
                }
            }
        }
        $first_url = !empty($books[0]['url']) ? (string) $books[0]['url'] : '';
        $is_following = $viewer_id > 0 && hw_series_is_following($series_id, $viewer_id);
        $nonce = wp_create_nonce('hw_story_nonce');
        $ajax = admin_url('admin-ajax.php');

        ob_start();
        ?>
        <main class="hw-series-page" data-hw-series-page data-series-id="<?php echo esc_attr((string) $series_id); ?>" data-ajax="<?php echo esc_url($ajax); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
            <header class="hw-series-hero lib-slab">
                <div class="hw-series-hero__cover md-well">
                    <?php if ($cover_url !== '') : ?>
                        <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($title); ?>" loading="eager" />
                    <?php else : ?>
                        <span class="hw-series-hero__cloth" aria-hidden="true"><?php echo esc_html(mb_substr($title, 0, 1)); ?></span>
                    <?php endif; ?>
                </div>
                <div class="hw-series-hero__body">
                    <div class="hw-series-hero__meta">
                        <span class="md-chip"><?php echo esc_html($status_label); ?></span>
                        <span><?php echo esc_html(sprintf(_n('%d book', '%d books', count($books), 'default'), count($books))); ?></span>
                        <?php if ($total_words > 0) : ?>
                            <span><?php echo esc_html(sprintf(__('%s words', 'default'), number_format_i18n($total_words))); ?></span>
                        <?php endif; ?>
                    </div>
                    <h1 class="hw-series-hero__title"><?php echo esc_html($title); ?></h1>
                    <?php if ($author_name !== '') : ?>
                        <p class="hw-series-hero__author">
                            <a href="<?php echo esc_url($author_url); ?>"><?php echo esc_html($author_name); ?></a>
                        </p>
                    <?php endif; ?>
                    <?php if ($synopsis !== '') : ?>
                        <div class="hw-series-hero__synopsis"><?php echo wpautop(wp_kses_post($synopsis)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                    <?php endif; ?>
                    <div class="hw-series-hero__actions">
                        <?php if ($first_url !== '') : ?>
                            <a class="cbtn pri" href="<?php echo esc_url($first_url); ?>"><?php esc_html_e('Start Book 1', 'default'); ?></a>
                        <?php endif; ?>
                        <button type="button" class="cfol<?php echo $is_following ? ' is-active' : ''; ?>" data-hw-series-follow aria-pressed="<?php echo $is_following ? 'true' : 'false'; ?>">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                            <span data-hw-series-follow-label><?php echo esc_html($is_following ? __('Following Series', 'default') : __('Follow Series', 'default')); ?></span>
                        </button>
                    </div>
                </div>
            </header>

            <section class="hw-series-shelf lib-slab" aria-label="<?php esc_attr_e('Books in this series', 'default'); ?>">
                <header class="hw-series-shelf__head">
                    <h2><?php esc_html_e('Books', 'default'); ?></h2>
                    <span class="hw-studio-count"><?php echo esc_html(number_format_i18n(count($books))); ?></span>
                </header>
                <?php if ($books === []) : ?>
                    <p class="hw-empty"><?php esc_html_e('No books added to this series yet.', 'default'); ?></p>
                <?php else : ?>
                    <ol class="hw-series-grid">
                        <?php foreach ($books as $book) :
                            $bid = (int) ($book['story_id'] ?? 0);
                            $bthumb = $bid > 0 ? (int) get_post_thumbnail_id($bid) : 0;
                            $bcover = $bthumb > 0 ? (string) wp_get_attachment_image_url($bthumb, 'medium_large') : '';
                            ?>
                            <li class="hw-series-book">
                                <a class="hw-series-book__link" href="<?php echo esc_url((string) ($book['url'] ?? '')); ?>">
                                    <div class="hw-series-book__cover md-well">
                                        <?php if ($bcover !== '') : ?>
                                            <img src="<?php echo esc_url($bcover); ?>" alt="<?php echo esc_attr((string) ($book['title'] ?? '')); ?>" loading="lazy" />
                                        <?php else : ?>
                                            <span class="hw-series-hero__cloth" aria-hidden="true"><?php echo esc_html(mb_substr((string) ($book['title'] ?? ''), 0, 1)); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="md-chip hw-series-book__badge"><?php echo esc_html((string) ($book['entry_label'] ?? '')); ?></span>
                                    <strong class="hw-series-book__title"><?php echo esc_html((string) ($book['title'] ?? '')); ?></strong>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>
        </main>
        <script>
        (function () {
          var page = document.querySelector('[data-hw-series-page]');
          if (!page || page.getAttribute('data-bound') === '1') return;
          page.setAttribute('data-bound', '1');
          var btn = page.querySelector('[data-hw-series-follow]');
          if (!btn) return;
          btn.addEventListener('click', function () {
            btn.disabled = true;
            var fd = new FormData();
            fd.append('action', 'hw_series_follow_toggle');
            fd.append('nonce', page.getAttribute('data-nonce') || '');
            fd.append('series_id', page.getAttribute('data-series-id') || '0');
            fetch(page.getAttribute('data-ajax') || '', { method: 'POST', credentials: 'same-origin', body: fd })
              .then(function (r) { return r.json(); })
              .then(function (json) {
                btn.disabled = false;
                if (!(json && json.success && json.data)) return;
                var on = Boolean(json.data.following);
                btn.classList.toggle('is-active', on);
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                var lbl = btn.querySelector('[data-hw-series-follow-label]');
                if (lbl) lbl.textContent = on ? 'Following Series' : 'Follow Series';
              })
              .catch(function () { btn.disabled = false; });
          });
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }
}

add_action('template_redirect', static function (): void {
    $slug = (string) get_query_var('hw_series_slug', '');
    if ($slug === '') {
        return;
    }
    $series = hw_series_get_by_slug($slug);
    if (!$series) {
        status_header(404);
        nocache_headers();
        return;
    }
    if (function_exists('kchw_hw_child_asset_uri')) {
        wp_enqueue_style(
            'kchw-hw-series',
            kchw_hw_child_asset_uri('CSS/HearthWriteSeries.css'),
            ['kchw-hw-design-tokens', 'kchw-hw-fonts'],
            kchw_hw_child_asset_ver('CSS/HearthWriteSeries.css')
        );
    }
    $books = hw_series_get_items((int) $series['id']);
    status_header(200);
    get_header();
    if (function_exists('hw_sd_build_book_series_schema')) {
        $author_id = (int) ($series['author_id'] ?? 0);
        $ld = hw_sd_build_book_series_schema([
            'name' => (string) ($series['title'] ?? ''),
            'url' => hw_series_url((string) ($series['slug'] ?? '')),
            'description' => wp_strip_all_tags((string) ($series['synopsis'] ?? '')),
            'author_name' => $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : '',
            'status' => (string) ($series['status'] ?? 'ongoing'),
            'books' => $books,
        ]);
        echo '<script type="application/ld+json">' . wp_json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    echo hw_series_render_landing_html($series, $books, (int) get_current_user_id()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    get_footer();
    exit;
});

/* ============================================================
   AJAX HANDLERS
============================================================ */

function hw_ajax_series_save(): void {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('series_save', 20, 60);
    }
    $res = hw_series_save_record((int) get_current_user_id(), [
        'series_id' => isset($_POST['series_id']) ? absint($_POST['series_id']) : 0,
        'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '',
        'slug' => isset($_POST['slug']) ? sanitize_title(wp_unslash((string) $_POST['slug'])) : '',
        'synopsis' => isset($_POST['synopsis']) ? sanitize_textarea_field(wp_unslash((string) $_POST['synopsis'])) : '',
        'status' => isset($_POST['status']) ? sanitize_key(wp_unslash((string) $_POST['status'])) : 'ongoing',
        'cover_id' => isset($_POST['cover_id']) ? absint($_POST['cover_id']) : 0,
    ]);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Could not save series.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_series_save', 'hw_ajax_series_save');

function hw_ajax_series_delete(): void {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('series_delete', 15, 60);
    }
    $series_id = isset($_POST['series_id']) ? absint($_POST['series_id']) : 0;
    $res = hw_series_delete_record($series_id, (int) get_current_user_id());
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Could not delete series.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_series_delete', 'hw_ajax_series_delete');

function hw_ajax_series_assign_story(): void {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('series_assign', 30, 60);
    }
    $series_id = isset($_POST['series_id']) ? absint($_POST['series_id']) : 0;
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $book_order = isset($_POST['book_order']) ? absint($_POST['book_order']) : 1;
    $entry_label = isset($_POST['entry_label']) ? sanitize_text_field(wp_unslash((string) $_POST['entry_label'])) : '';
    $remove = isset($_POST['remove']) && sanitize_text_field((string) wp_unslash($_POST['remove'])) === '1';
    $res = hw_series_assign_story_record($series_id, $story_id, (int) get_current_user_id(), $book_order, $entry_label, $remove);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Could not assign story.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_series_assign_story', 'hw_ajax_series_assign_story');

function hw_ajax_series_reorder(): void {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('series_reorder', 30, 60);
    }
    $series_id = isset($_POST['series_id']) ? absint($_POST['series_id']) : 0;
    if (isset($_POST['story_ids']) && is_array($_POST['story_ids'])) {
        $story_ids = array_map('absint', wp_unslash($_POST['story_ids']));
    } elseif (isset($_POST['story_ids'])) {
        $raw_order = sanitize_text_field(wp_unslash((string) $_POST['story_ids']));
        $decoded = json_decode($raw_order, true);
        $story_ids = is_array($decoded) ? array_map('absint', $decoded) : array_map('absint', explode(',', $raw_order));
    } else {
        $story_ids = [];
    }
    $res = hw_series_reorder_items($series_id, (int) get_current_user_id(), array_map('absint', $story_ids));
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Could not reorder series.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_series_reorder', 'hw_ajax_series_reorder');

function hw_ajax_series_follow_toggle(): void {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('series_follow', 30, 60);
    }
    $series_id = isset($_POST['series_id']) ? absint($_POST['series_id']) : 0;
    $res = hw_series_toggle_follow($series_id, (int) get_current_user_id());
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Could not update follow.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_series_follow_toggle', 'hw_ajax_series_follow_toggle');
