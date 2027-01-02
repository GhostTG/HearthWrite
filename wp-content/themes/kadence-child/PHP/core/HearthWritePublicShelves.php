<?php
/**
 * Public Followable Curated Shelves & Opt-In Taste Neighbors Preference.
 *
 * - Schema v28: hw_reader_list_follows + guarded slug/follower_count columns on hw_reader_lists
 * - Rewrite route /shelves/{user_nicename}/{slug}/ with Clay curated shelf renderer
 * - Follow toggle (refuses private and self-owned lists) with recalculated follower_count
 * - Story About-tab featured shelves row (public, >= 3 published stories, verified curator)
 * - Opt-in Taste Neighbors privacy meta (`hw_privacy_taste_neighbors`, default '0'),
 *   strictly isolated from XP/badges/streaks.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

defined('HW_PUBLIC_SHELVES_DB_VERSION') || define('HW_PUBLIC_SHELVES_DB_VERSION', '1.0.0');
defined('HW_PUBLIC_SHELF_MIN_STORIES') || define('HW_PUBLIC_SHELF_MIN_STORIES', 3);

if (!function_exists('hw_public_shelves_table')) {
    function hw_public_shelves_table(string $suffix): string {
        if (function_exists('hw_table_name')) return (string) hw_table_name($suffix);
        global $wpdb;
        $prefix = (isset($wpdb) && is_object($wpdb) && isset($wpdb->prefix)) ? (string) $wpdb->prefix : 'wp_';
        return $prefix . ltrim($suffix, '_');
    }
}

if (!function_exists('hw_public_shelves_table_exists')) {
    function hw_public_shelves_table_exists(string $table): bool {
        if ($table === '') return false;
        if (function_exists('hw_table_exists')) return (bool) hw_table_exists($table);
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return false;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }
}

if (!function_exists('hw_public_shelves_now_mysql')) {
    function hw_public_shelves_now_mysql(): string {
        if (function_exists('hw_now_mysql')) return (string) hw_now_mysql();
        return function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('hw_public_shelves_ensure_list_columns')) {
    /** @return list<string> Added column/index names. */
    function hw_public_shelves_ensure_list_columns(): array {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return [];
        $lists_table = hw_public_shelves_table('hw_reader_lists');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lists_table)) !== $lists_table) return [];

        $added = [];
        $columns = [
            'slug' => "ADD COLUMN slug VARCHAR(120) NOT NULL DEFAULT ''",
            'follower_count' => 'ADD COLUMN follower_count INT UNSIGNED NOT NULL DEFAULT 0',
        ];
        foreach ($columns as $col => $alter_clause) {
            if (empty($wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $lists_table, $col)))) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- static allowlisted DDL on prefix-owned table.
                $wpdb->query("ALTER TABLE {$lists_table} {$alter_clause}");
                $added[] = $col;
            }
        }
        $idx = $wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name = %s', $lists_table, 'idx_public_followers'), ARRAY_A);
        if (empty($idx)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- static allowlisted DDL on prefix-owned table.
            $wpdb->query("ALTER TABLE {$lists_table} ADD KEY idx_public_followers (is_public, follower_count)");
            $added[] = 'idx_public_followers';
        }
        return $added;
    }
}

if (!function_exists('hw_public_shelves_install')) {
    /** Installed via hw_schema_installers(); see HearthWriteSchema.php. */
    function hw_public_shelves_install(): void {
        if ((string) get_option('hw_public_shelves_db_v', '') === HW_PUBLIC_SHELVES_DB_VERSION) return;
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return;
        if (!function_exists('dbDelta') && defined('ABSPATH') && is_readable(ABSPATH . 'wp-admin/includes/upgrade.php')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }
        $charset = $wpdb->get_charset_collate();
        $follows_table = hw_public_shelves_table('hw_reader_list_follows');
        dbDelta("CREATE TABLE {$follows_table} (
            list_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (list_id, user_id),
            KEY idx_user (user_id)
        ) {$charset};");
        hw_public_shelves_ensure_list_columns();
        update_option('hw_public_shelves_db_v', HW_PUBLIC_SHELVES_DB_VERSION, false);
    }
}

if (!function_exists('hw_public_shelf_parse_list_id')) {
    /** @param int|string $raw */
    function hw_public_shelf_parse_list_id($raw): int {
        if (function_exists('hw_parse_custom_list_id')) return (int) hw_parse_custom_list_id($raw);
        $str = sanitize_text_field((string) $raw);
        if (strpos($str, 'list_') === 0) $str = substr($str, 5);
        return absint($str);
    }
}

if (!function_exists('hw_public_shelf_owner_user_id')) {
    function hw_public_shelf_owner_user_id(string $reader_key): int {
        return strpos($reader_key, 'user_') === 0 ? absint(substr($reader_key, 5)) : 0;
    }
}

if (!function_exists('hw_public_shelf_curator_is_verified')) {
    function hw_public_shelf_curator_is_verified(int $user_id): bool {
        $user_id = absint($user_id);
        if ($user_id <= 0) return false;
        if (function_exists('get_user_by') && !get_user_by('id', $user_id)) return false;
        if (function_exists('hw_account_email_is_verified')) return (bool) hw_account_email_is_verified($user_id);
        if (function_exists('user_can') && user_can($user_id, 'manage_options')) return true;
        return (string) get_user_meta($user_id, 'hw_email_verified', true) !== '0';
    }
}

if (!function_exists('hw_public_shelf_build_slug')) {
    function hw_public_shelf_build_slug(int $list_id, string $label): string {
        $list_id = absint($list_id);
        $base = trim(substr(sanitize_title(wp_strip_all_tags($label)), 0, 100), '-');
        if ($base === '') $base = 'shelf';
        return $list_id > 0 ? ($base . '-' . $list_id) : $base;
    }
}

if (!function_exists('hw_public_shelf_ensure_slug')) {
    function hw_public_shelf_ensure_slug(int $list_id, string $label): string {
        $list_id = absint($list_id);
        $computed = hw_public_shelf_build_slug($list_id, $label);
        if ($list_id <= 0) return $computed;
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return $computed;
        $lists_table = hw_public_shelves_table('hw_reader_lists');
        if (!hw_public_shelves_table_exists($lists_table)) return $computed;

        $existing = $wpdb->get_var($wpdb->prepare('SELECT slug FROM %i WHERE id = %d LIMIT 1', $lists_table, $list_id));
        $existing = is_string($existing) ? sanitize_title($existing) : '';
        if ($existing !== '') return $existing;

        $wpdb->update($lists_table, ['slug' => $computed], ['id' => $list_id], ['%s'], ['%d']);
        return $computed;
    }
}

if (!function_exists('hw_public_shelf_url')) {
    function hw_public_shelf_url(int $user_id, string $slug): string {
        $user_id = absint($user_id);
        $slug = sanitize_title($slug);
        if ($user_id <= 0 || $slug === '') return home_url('/collections/');
        $nicename = '';
        if (function_exists('get_user_by')) {
            $user = get_user_by('id', $user_id);
            if (is_object($user)) {
                $nicename = sanitize_title((string) ($user->user_nicename ?? ''));
                if ($nicename === '') $nicename = sanitize_title((string) ($user->user_login ?? ''));
            }
        }
        return $nicename !== ''
            ? home_url('/shelves/' . rawurlencode($nicename) . '/' . rawurlencode($slug) . '/')
            : home_url('/collections/');
    }
}

if (!function_exists('hw_public_shelf_is_following')) {
    function hw_public_shelf_is_following(int $list_id, int $user_id): bool {
        $list_id = absint($list_id);
        $user_id = absint($user_id);
        if ($list_id <= 0 || $user_id <= 0) return false;
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return false;
        $follows_table = hw_public_shelves_table('hw_reader_list_follows');
        if (!hw_public_shelves_table_exists($follows_table)) return false;
        return !empty($wpdb->get_var($wpdb->prepare(
            'SELECT 1 FROM %i WHERE list_id = %d AND user_id = %d LIMIT 1',
            $follows_table,
            $list_id,
            $user_id
        )));
    }
}

if (!function_exists('hw_public_shelf_toggle_follow')) {
    /** @return array{list_id:int,following:bool,follower_count:int}|WP_Error */
    function hw_public_shelf_toggle_follow(int $list_id, int $user_id) {
        $list_id = absint($list_id);
        $user_id = absint($user_id);
        if ($user_id <= 0) return new WP_Error('login_required', __('Please log in to follow shelves.', 'default'), ['status' => 401]);
        if ($list_id <= 0) return new WP_Error('invalid_list', __('Invalid shelf.', 'default'), ['status' => 400]);
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return new WP_Error('db_unavailable', __('Database unavailable.', 'default'), ['status' => 500]);

        $lists_table = hw_public_shelves_table('hw_reader_lists');
        $follows_table = hw_public_shelves_table('hw_reader_list_follows');
        if (!hw_public_shelves_table_exists($lists_table) || !hw_public_shelves_table_exists($follows_table)) {
            return new WP_Error('unavailable', __('Public shelves are not ready yet.', 'default'), ['status' => 503]);
        }

        $row = $wpdb->get_row($wpdb->prepare('SELECT id, reader_key, is_public, follower_count FROM %i WHERE id = %d LIMIT 1', $lists_table, $list_id), ARRAY_A);
        if (!is_array($row) || empty($row['id'])) return new WP_Error('not_found', __('Shelf not found.', 'default'), ['status' => 404]);
        if ((int) ($row['is_public'] ?? 0) !== 1) return new WP_Error('private_shelf', __('Private shelves cannot be followed.', 'default'), ['status' => 403]);
        if ((string) ($row['reader_key'] ?? '') === ('user_' . $user_id)) return new WP_Error('self_follow', __('You cannot follow your own shelf.', 'default'), ['status' => 400]);

        if (hw_public_shelf_is_following($list_id, $user_id)) {
            $wpdb->delete($follows_table, ['list_id' => $list_id, 'user_id' => $user_id], ['%d', '%d']);
            $following = false;
        } else {
            $wpdb->insert($follows_table, [
                'list_id' => $list_id,
                'user_id' => $user_id,
                'created_at' => hw_public_shelves_now_mysql(),
            ], ['%d', '%d', '%s']);
            $following = true;
        }

        $count = max(0, (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE list_id = %d', $follows_table, $list_id)));
        $wpdb->update($lists_table, ['follower_count' => $count], ['id' => $list_id], ['%d'], ['%d']);
        return ['list_id' => $list_id, 'following' => $following, 'follower_count' => $count];
    }
}

if (!function_exists('hw_ajax_toggle_list_follow')) {
    function hw_ajax_toggle_list_follow(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) wp_send_json_error(['message' => __('Please log in to follow shelves.', 'default')], 401);
        $raw_id = isset($_POST['list_id']) ? sanitize_text_field(wp_unslash((string) $_POST['list_id'])) : '';
        $res = hw_public_shelf_toggle_follow(hw_public_shelf_parse_list_id($raw_id), (int) get_current_user_id());
        if (is_wp_error($res)) {
            $d = $res->get_error_data();
            wp_send_json_error(['code' => $res->get_error_code(), 'message' => $res->get_error_message()], (is_array($d) && isset($d['status'])) ? (int) $d['status'] : 400);
        }
        wp_send_json_success($res);
    }
}

if (!function_exists('hw_public_shelves_for_story')) {
    /** @return list<array<string,mixed>> */
    function hw_public_shelves_for_story(int $story_id, int $limit = 4): array {
        $story_id = absint($story_id);
        $limit = max(1, min(12, $limit));
        if ($story_id <= 0) return [];
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return [];
        $lists_table = hw_public_shelves_table('hw_reader_lists');
        $items_table = hw_public_shelves_table('hw_reader_list_items');
        if (!hw_public_shelves_table_exists($lists_table) || !hw_public_shelves_table_exists($items_table)) return [];

        $posts_table = isset($wpdb->posts) ? (string) $wpdb->posts : ($wpdb->prefix . 'posts');
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.reader_key, l.label, l.description, l.slug, l.follower_count,
                    COUNT(DISTINCT p.ID) AS published_story_count
             FROM %i l
             INNER JOIN %i li_match ON li_match.list_id = l.id AND li_match.story_id = %d
             INNER JOIN %i li_all ON li_all.list_id = l.id
             INNER JOIN %i p ON p.ID = li_all.story_id AND p.post_type = 'story' AND p.post_status = 'publish'
             WHERE l.is_public = 1
             GROUP BY l.id, l.reader_key, l.label, l.description, l.slug, l.follower_count
             HAVING COUNT(DISTINCT p.ID) >= %d
             ORDER BY l.follower_count DESC, l.updated_at DESC, l.id DESC
             LIMIT %d",
            $lists_table,
            $items_table,
            $story_id,
            $items_table,
            $posts_table,
            HW_PUBLIC_SHELF_MIN_STORIES,
            min(24, $limit * 3)
        ), ARRAY_A);

        $shelves = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $list_id = absint($row['id'] ?? 0);
            $story_count = (int) ($row['published_story_count'] ?? 0);
            if ($list_id <= 0 || $story_count < HW_PUBLIC_SHELF_MIN_STORIES) continue;
            $curator_id = hw_public_shelf_owner_user_id((string) ($row['reader_key'] ?? ''));
            if ($curator_id <= 0 || !hw_public_shelf_curator_is_verified($curator_id)) continue;

            $label = sanitize_text_field((string) ($row['label'] ?? ''));
            if ($label === '') $label = __('Curated Shelf', 'default');
            $slug = sanitize_title((string) ($row['slug'] ?? ''));
            if ($slug === '') $slug = hw_public_shelf_ensure_slug($list_id, $label);

            $curator_name = __('Reader', 'default');
            if (function_exists('get_user_by')) {
                $u = get_user_by('id', $curator_id);
                if (is_object($u)) $curator_name = sanitize_text_field((string) ($u->display_name ?: $u->user_login));
            }
            $shelves[] = [
                'id' => $list_id,
                'label' => $label,
                'description' => sanitize_text_field((string) ($row['description'] ?? '')),
                'slug' => $slug,
                'url' => hw_public_shelf_url($curator_id, $slug),
                'curator_id' => $curator_id,
                'curator_name' => $curator_name,
                'story_count' => $story_count,
                'follower_count' => max(0, (int) ($row['follower_count'] ?? 0)),
            ];
            if (count($shelves) >= $limit) break;
        }
        return $shelves;
    }
}

if (!function_exists('hw_ajax_public_shelves_for_story')) {
    function hw_ajax_public_shelves_for_story(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $story_id = isset($_REQUEST['story_id']) ? absint($_REQUEST['story_id']) : 0;
        if ($story_id <= 0) wp_send_json_error(['message' => __('Invalid story.', 'default')], 400);
        $limit = isset($_REQUEST['limit']) ? max(1, min(12, absint($_REQUEST['limit']))) : 4;
        wp_send_json_success(['story_id' => $story_id, 'shelves' => hw_public_shelves_for_story($story_id, $limit)]);
    }
}

if (!function_exists('hw_public_shelves_featured_row_html')) {
    /** Quiet Clay row for Story About panel; omitted cleanly when empty. */
    function hw_public_shelves_featured_row_html(int $story_id): string {
        $shelves = hw_public_shelves_for_story($story_id, 4);
        if ($shelves === []) return '';
        $items = '';
        foreach ($shelves as $shelf) {
            $meta = sprintf(__('by %1$s · %2$d stories', 'default'), (string) ($shelf['curator_name'] ?? ''), (int) ($shelf['story_count'] ?? 0));
            $followers = (int) ($shelf['follower_count'] ?? 0);
            if ($followers > 0) {
                $meta .= ' · ' . sprintf(_n('%d follower', '%d followers', $followers, 'default'), $followers);
            }
            $items .= '<li class="hw-story-shelves__item">'
                . '<a class="hw-story-shelves__card md-well" href="' . esc_url((string) ($shelf['url'] ?? '')) . '">'
                . '<strong class="hw-story-shelves__title">' . esc_html((string) ($shelf['label'] ?? '')) . '</strong>'
                . '<span class="hw-story-shelves__meta">' . esc_html($meta) . '</span>'
                . '</a></li>';
        }
        return '<section class="hw-story-shelves" data-hw-featured-shelves data-story-id="' . esc_attr((string) absint($story_id)) . '" aria-label="' . esc_attr__('Featured on reader shelves', 'default') . '">'
            . '<h3 class="hw-story-about__sub">' . esc_html__('Featured on reader shelves', 'default') . '</h3>'
            . '<ul class="hw-story-shelves__list">' . $items . '</ul></section>';
    }
}

if (!function_exists('hw_public_shelves_register_rewrite')) {
    function hw_public_shelves_register_rewrite(): void {
        add_rewrite_rule('^shelves/([^/]+)/([^/]+)/?$', 'index.php?hw_shelf_user=$matches[1]&hw_shelf_slug=$matches[2]', 'top');
    }
}

if (!function_exists('hw_public_shelves_query_vars')) {
    /** @param array<int,string> $vars @return array<int,string> */
    function hw_public_shelves_query_vars(array $vars): array {
        $vars[] = 'hw_shelf_user';
        $vars[] = 'hw_shelf_slug';
        return $vars;
    }
}

if (!function_exists('hw_public_shelf_find_by_route')) {
    /** @return array<string,mixed>|null */
    function hw_public_shelf_find_by_route(string $user_nicename, string $slug): ?array {
        $user_nicename = sanitize_title($user_nicename);
        $slug = sanitize_title($slug);
        if ($user_nicename === '' || $slug === '' || !function_exists('get_user_by')) return null;
        $user = get_user_by('slug', $user_nicename);
        if (!is_object($user) || empty($user->ID)) return null;
        $curator_id = (int) $user->ID;
        $reader_key = 'user_' . $curator_id;
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return null;
        $lists_table = hw_public_shelves_table('hw_reader_lists');
        $items_table = hw_public_shelves_table('hw_reader_list_items');
        if (!hw_public_shelves_table_exists($lists_table)) return null;

        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT id, reader_key, label, description, slug, is_public, follower_count FROM %i WHERE reader_key = %s AND slug = %s AND is_public = 1 LIMIT 1',
            $lists_table,
            $reader_key,
            $slug
        ), ARRAY_A);

        if ((!is_array($row) || empty($row['id'])) && preg_match('/-(\d+)$/', $slug, $m)) {
            $cid = absint($m[1]);
            if ($cid > 0) {
                $fb = $wpdb->get_row($wpdb->prepare(
                    'SELECT id, reader_key, label, description, slug, is_public, follower_count FROM %i WHERE id = %d AND reader_key = %s AND is_public = 1 LIMIT 1',
                    $lists_table,
                    $cid,
                    $reader_key
                ), ARRAY_A);
                if (is_array($fb) && !empty($fb['id'])) {
                    $resolved = hw_public_shelf_ensure_slug($cid, (string) ($fb['label'] ?? ''));
                    if ($resolved === $slug) {
                        $fb['slug'] = $resolved;
                        $row = $fb;
                    }
                }
            }
        }
        if (!is_array($row) || empty($row['id'])) return null;

        $list_id = (int) $row['id'];
        $stories = [];
        if (hw_public_shelves_table_exists($items_table)) {
            $posts_table = isset($wpdb->posts) ? (string) $wpdb->posts : ($wpdb->prefix . 'posts');
            $item_rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT li.story_id, li.note, p.post_title, p.post_author
                 FROM %i li
                 INNER JOIN %i p ON p.ID = li.story_id AND p.post_type = 'story' AND p.post_status = 'publish'
                 WHERE li.list_id = %d
                 ORDER BY li.position ASC, li.created_at ASC, li.id ASC
                 LIMIT 60",
                $items_table,
                $posts_table,
                $list_id
            ), ARRAY_A);
            foreach ($item_rows as $it) {
                $sid = absint($it['story_id'] ?? 0);
                if ($sid <= 0) continue;
                $aid = absint($it['post_author'] ?? 0);
                $stories[] = [
                    'id' => $sid,
                    'title' => sanitize_text_field((string) ($it['post_title'] ?? get_the_title($sid))),
                    'url' => (string) get_permalink($sid),
                    'author_name' => $aid > 0 ? sanitize_text_field((string) get_the_author_meta('display_name', $aid)) : '',
                    'cover' => (string) (function_exists('get_the_post_thumbnail_url') ? (get_the_post_thumbnail_url($sid, 'medium_large') ?: '') : ''),
                    'note' => trim(sanitize_text_field((string) ($it['note'] ?? ''))),
                ];
            }
        }

        $final_slug = sanitize_title((string) ($row['slug'] ?? $slug));
        return [
            'id' => $list_id,
            'label' => sanitize_text_field((string) ($row['label'] ?? __('Curated Shelf', 'default'))),
            'description' => sanitize_text_field((string) ($row['description'] ?? '')),
            'slug' => $final_slug,
            'url' => hw_public_shelf_url($curator_id, $final_slug),
            'follower_count' => max(0, (int) ($row['follower_count'] ?? 0)),
            'curator_id' => $curator_id,
            'curator_name' => sanitize_text_field((string) ($user->display_name ?: $user->user_login)),
            'curator_url' => function_exists('hw_profile_url_for_user') ? (string) hw_profile_url_for_user($curator_id) : '',
            'stories' => $stories,
        ];
    }
}

if (!function_exists('hw_public_shelf_render_page_html')) {
    /**
     * Clay Curated Shelf renderer: Follow + bookmark icon, zero helper text, zero raw hex.
     *
     * @param array<string,mixed> $shelf
     */
    function hw_public_shelf_render_page_html(array $shelf, int $viewer_id = 0): string {
        $list_id = absint($shelf['id'] ?? 0);
        $curator_id = absint($shelf['curator_id'] ?? 0);
        $label = (string) ($shelf['label'] ?? '');
        $desc = trim((string) ($shelf['description'] ?? ''));
        $curator_name = (string) ($shelf['curator_name'] ?? '');
        $curator_url = (string) ($shelf['curator_url'] ?? '');
        $followers = max(0, (int) ($shelf['follower_count'] ?? 0));
        $stories = is_array($shelf['stories'] ?? null) ? $shelf['stories'] : [];
        $is_owner = $viewer_id > 0 && $viewer_id === $curator_id;
        $is_following = (!$is_owner && $viewer_id > 0) ? hw_public_shelf_is_following($list_id, $viewer_id) : false;
        $nonce = function_exists('wp_create_nonce') ? (string) wp_create_nonce('hw_story_nonce') : '';
        $ajax_url = function_exists('admin_url') ? (string) admin_url('admin-ajax.php') : '';
        $bookmark = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>';

        ob_start();
        ?>
        <main class="hw-public-shelf" data-hw-public-shelf data-list-id="<?php echo esc_attr((string) $list_id); ?>" data-ajax="<?php echo esc_url($ajax_url); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
            <header class="hw-public-shelf__head lib-slab">
                <div class="hw-public-shelf__info">
                    <h1 class="hw-public-shelf__title"><?php echo esc_html($label); ?></h1>
                    <p class="hw-public-shelf__byline">
                        <?php echo $curator_url !== '' ? '<a href="' . esc_url($curator_url) . '">' . esc_html($curator_name) . '</a>' : '<span>' . esc_html($curator_name) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        &middot; <span data-hw-shelf-follower-count><?php echo esc_html(sprintf(_n('%d follower', '%d followers', $followers, 'default'), $followers)); ?></span>
                        &middot; <span><?php echo esc_html(sprintf(_n('%d story', '%d stories', count($stories), 'default'), count($stories))); ?></span>
                    </p>
                    <?php if ($desc !== '') : ?><p class="hw-public-shelf__desc"><?php echo esc_html($desc); ?></p><?php endif; ?>
                </div>
                <?php if (!$is_owner) : ?>
                    <div class="hw-public-shelf__actions">
                        <button type="button" class="cfol<?php echo $is_following ? ' is-active' : ''; ?>" data-hw-shelf-follow aria-pressed="<?php echo $is_following ? 'true' : 'false'; ?>">
                            <?php echo $bookmark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG icon ?>
                            <span data-hw-shelf-follow-label><?php echo esc_html($is_following ? __('Following', 'default') : __('Follow', 'default')); ?></span>
                        </button>
                    </div>
                <?php endif; ?>
            </header>
            <section class="hw-public-shelf__stories lib-slab" aria-label="<?php echo esc_attr__('Stories on this shelf', 'default'); ?>">
                <?php if ($stories === []) : ?>
                    <p class="hw-empty"><?php esc_html_e('No stories on this shelf yet.', 'default'); ?></p>
                <?php else : ?>
                    <ol class="hw-public-shelf__list">
                        <?php foreach ($stories as $st) :
                            $st_title = (string) ($st['title'] ?? '');
                            $st_url = (string) ($st['url'] ?? '');
                            $st_author = (string) ($st['author_name'] ?? '');
                            $st_cover = (string) ($st['cover'] ?? '');
                            $st_note = trim((string) ($st['note'] ?? ''));
                            ?>
                            <li class="hw-public-shelf__row md-well">
                                <a class="hw-public-shelf__story" href="<?php echo esc_url($st_url); ?>">
                                    <?php if ($st_cover !== '') : ?><img class="hw-public-shelf__cover" src="<?php echo esc_url($st_cover); ?>" alt="<?php echo esc_attr($st_title); ?>" loading="lazy" /><?php endif; ?>
                                    <span class="hw-public-shelf__story-meta">
                                        <strong class="hw-public-shelf__story-title"><?php echo esc_html($st_title); ?></strong>
                                        <?php if ($st_author !== '') : ?><span class="hw-public-shelf__story-author"><?php echo esc_html($st_author); ?></span><?php endif; ?>
                                    </span>
                                </a>
                                <?php if ($st_note !== '') : ?><blockquote class="hw-public-shelf__note"><?php echo esc_html($st_note); ?></blockquote><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>
        </main>
        <?php if (!$is_owner) : ?>
        <script>
        (function(){var r=document.querySelector('[data-hw-public-shelf]');if(!r||r.getAttribute('data-bound')==='1')return;r.setAttribute('data-bound','1');var b=r.querySelector('[data-hw-shelf-follow]');if(!b)return;b.addEventListener('click',function(){b.disabled=true;var fd=new FormData();fd.append('action','hw_toggle_list_follow');fd.append('nonce',r.getAttribute('data-nonce')||'');fd.append('list_id',r.getAttribute('data-list-id')||'0');fetch(r.getAttribute('data-ajax')||'',{method:'POST',credentials:'same-origin',body:fd}).then(function(x){return x.json();}).then(function(j){b.disabled=false;if(!(j&&j.success&&j.data))return;var on=Boolean(j.data.following);b.classList.toggle('is-active',on);b.setAttribute('aria-pressed',on?'true':'false');var l=b.querySelector('[data-hw-shelf-follow-label]');if(l)l.textContent=on?'Following':'Follow';var c=r.querySelector('[data-hw-shelf-follower-count]');if(c&&typeof j.data.follower_count==='number')c.textContent=j.data.follower_count+(j.data.follower_count===1?' follower':' followers');}).catch(function(){b.disabled=false;});});})();
        </script>
        <?php endif; ?>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_public_shelves_template_redirect')) {
    function hw_public_shelves_template_redirect(): void {
        $user_slug = (string) get_query_var('hw_shelf_user', '');
        $shelf_slug = (string) get_query_var('hw_shelf_slug', '');
        if ($user_slug === '' || $shelf_slug === '') return;
        $shelf = hw_public_shelf_find_by_route($user_slug, $shelf_slug);
        if ($shelf === null) {
            status_header(404);
            nocache_headers();
            return;
        }
        status_header(200);
        get_header();
        echo hw_public_shelf_render_page_html($shelf, (int) get_current_user_id()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        get_footer();
        exit;
    }
}

if (!function_exists('hw_user_taste_neighbors_opted_in')) {
    function hw_user_taste_neighbors_opted_in(int $user_id): bool {
        $user_id = absint($user_id);
        return $user_id > 0 && (string) get_user_meta($user_id, 'hw_privacy_taste_neighbors', true) === '1';
    }
}

if (!function_exists('hw_save_user_taste_neighbors_pref')) {
    /** @param mixed $enabled @return array{user_id:int,enabled:bool,value:string}|WP_Error */
    function hw_save_user_taste_neighbors_pref(int $user_id, $enabled) {
        $user_id = absint($user_id);
        if ($user_id <= 0) return new WP_Error('login_required', __('Please log in to update preferences.', 'default'), ['status' => 401]);
        $is_on = ($enabled === true || $enabled === 1 || $enabled === '1' || $enabled === 'true');
        $val = $is_on ? '1' : '0';
        update_user_meta($user_id, 'hw_privacy_taste_neighbors', $val);
        return ['user_id' => $user_id, 'enabled' => $is_on, 'value' => $val];
    }
}

if (!function_exists('hw_ajax_save_taste_neighbors_pref')) {
    function hw_ajax_save_taste_neighbors_pref(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) wp_send_json_error(['message' => __('Please log in to update preferences.', 'default')], 401);
        $raw = isset($_POST['enabled']) ? sanitize_text_field(wp_unslash((string) $_POST['enabled'])) : '0';
        $res = hw_save_user_taste_neighbors_pref((int) get_current_user_id(), $raw);
        if (is_wp_error($res)) wp_send_json_error(['message' => $res->get_error_message()], 400);
        wp_send_json_success(['enabled' => $res['enabled'], 'value' => $res['value']]);
    }
}

if (function_exists('add_action')) {
    add_action('init', 'hw_public_shelves_register_rewrite', 12);
    add_action('template_redirect', 'hw_public_shelves_template_redirect');
    add_action('wp_ajax_hw_toggle_list_follow', 'hw_ajax_toggle_list_follow');
    add_action('wp_ajax_hw_public_shelves_for_story', 'hw_ajax_public_shelves_for_story');
    add_action('wp_ajax_nopriv_hw_public_shelves_for_story', 'hw_ajax_public_shelves_for_story');
    add_action('wp_ajax_hw_save_taste_neighbors_pref', 'hw_ajax_save_taste_neighbors_pref');
}

if (function_exists('add_filter')) {
    add_filter('query_vars', 'hw_public_shelves_query_vars');
}
