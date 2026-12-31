<?php
/**
 * Explore Hide-Library filtering and Saved Filter Recipes (3 free / unlimited Premium).
 * Loaded by HearthWriteExploreSearch.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_EXPLORE_RECIPES_FREE_CAP')) {
    define('HW_EXPLORE_RECIPES_FREE_CAP', 3);
}
if (!defined('HW_EXPLORE_RECIPES_PREMIUM_CAP')) {
    define('HW_EXPLORE_RECIPES_PREMIUM_CAP', 50);
}

/* ============================================================
   1. HIDE STORIES IN MY LIBRARY / DROPPED / COMPLETED
============================================================ */

if (!function_exists('hw_explore_parse_hide_library_modes')) {
    /**
     * Normalize `hide_library` query parameter into canonical modes.
     *
     * @param mixed $raw
     * @return list<string> Subset of ['library','dropped','completed']
     */
    function hw_explore_parse_hide_library_modes($raw): array {
        if ($raw === null || $raw === '' || $raw === false || $raw === '0') {
            return [];
        }
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $out = [];
        foreach ($parts as $p) {
            $key = sanitize_key((string) $p);
            if ($key === '1' || $key === 'true' || $key === 'all') {
                return ['library', 'dropped', 'completed'];
            }
            if (in_array($key, ['library', 'dropped', 'completed'], true)) {
                $out[$key] = $key;
            }
        }
        return array_values($out);
    }
}

if (!function_exists('hw_explore_hidden_story_ids_for_viewer')) {
    /**
     * Story IDs to hide from Explore for the current reader based on `hide_library` modes.
     *
     * @param list<string> $modes Subset of ['library','dropped','completed']
     * @return list<int>
     */
    function hw_explore_hidden_story_ids_for_viewer(array $modes): array {
        if (empty($modes)) {
            return [];
        }
        $reader_key = function_exists('hw_peek_user_or_guest_key')
            ? sanitize_text_field((string) hw_peek_user_or_guest_key())
            : ((is_user_logged_in() || !empty($_COOKIE['hw_guest_key'])) && function_exists('hw_current_user_or_guest_key')
                ? sanitize_text_field((string) hw_current_user_or_guest_key())
                : '');
        if ($reader_key === '' || !function_exists('hw_table_name')) {
            return [];
        }

        $statuses = [];
        foreach ($modes as $mode) {
            if ($mode === 'library') {
                $statuses['want_to_read'] = 'want_to_read';
                $statuses['currently_reading'] = 'currently_reading';
                $statuses['on_hold'] = 'on_hold';
                $statuses['completed'] = 'completed';
                $statuses['dropped'] = 'dropped';
            } elseif ($mode === 'dropped') {
                $statuses['dropped'] = 'dropped';
            } elseif ($mode === 'completed') {
                $statuses['completed'] = 'completed';
            }
        }
        $status_list = array_values($statuses);
        if (empty($status_list)) {
            return [];
        }

        global $wpdb;
        $table = hw_table_name('hw_reader_interactions');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($status_list), '%s'));
        $params = array_merge([$table, $reader_key], $status_list);
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT story_id FROM %i
             WHERE reader_key = %s
               AND interaction_type = 'reader_status'
               AND interaction_value IN ({$placeholders})
               AND story_id > 0
             LIMIT 2000",
            ...$params
        ));
        // phpcs:enable
        return array_values(array_unique(array_filter(array_map('absint', is_array($ids) ? $ids : []))));
    }
}

/* ============================================================
   2. SAVED FILTER RECIPES (3 FREE / UNLIMITED PREMIUM)
============================================================ */

if (!function_exists('hw_explore_recipes_limit_for_user')) {
    function hw_explore_recipes_limit_for_user(int $user_id): int {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        $is_premium = (function_exists('hw_user_has_premium') && hw_user_has_premium($user_id))
            || (function_exists('hw_user_has_reader_premium') && hw_user_has_reader_premium($user_id))
            || (function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($user_id));
        return $is_premium ? (int) HW_EXPLORE_RECIPES_PREMIUM_CAP : (int) HW_EXPLORE_RECIPES_FREE_CAP;
    }
}

if (!function_exists('hw_explore_sanitize_recipe_query')) {
    /**
     * Whitelist and sanitize stored recipe filter query state.
     *
     * @param array<string,mixed> $raw
     * @return array<string,mixed>
     */
    function hw_explore_sanitize_recipe_query(array $raw): array {
        $clean_list = static function ($val): array {
            $arr = is_array($val) ? $val : explode(',', (string) $val);
            $out = [];
            foreach ($arr as $v) {
                $s = sanitize_title((string) $v);
                if ($s !== '') {
                    $out[$s] = $s;
                }
            }
            return array_values($out);
        };
        $clean_tag_map = static function ($val) use ($clean_list): array {
            if (!is_array($val)) {
                return [];
            }
            $out = [];
            foreach ($val as $cat => $slugs) {
                $k = sanitize_key((string) $cat);
                $list = $clean_list($slugs);
                if ($k !== '' && !empty($list)) {
                    $out[$k] = $list;
                }
            }
            return $out;
        };

        $sort_dir = strtolower(sanitize_key((string) ($raw['sortDir'] ?? 'desc')));
        return [
            'search' => mb_substr(sanitize_text_field((string) ($raw['search'] ?? '')), 0, 120),
            'lane' => sanitize_key((string) ($raw['lane'] ?? 'momentum')) ?: 'momentum',
            'sortBy' => sanitize_key((string) ($raw['sortBy'] ?? 'momentum')) ?: 'momentum',
            'sortDir' => $sort_dir === 'asc' ? 'asc' : 'desc',
            'genres' => $clean_list($raw['genres'] ?? []),
            'excludedGenres' => $clean_list($raw['excludedGenres'] ?? []),
            'genreMatchMode' => sanitize_key((string) ($raw['genreMatchMode'] ?? 'any')) === 'all' ? 'all' : 'any',
            'status' => $clean_list($raw['status'] ?? []),
            'storyCategories' => $clean_list($raw['storyCategories'] ?? []),
            'lengths' => array_values(array_intersect($clean_list($raw['lengths'] ?? []), ['short', 'medium', 'long'])),
            'lengthMin' => max(0, (int) ($raw['lengthMin'] ?? 0)),
            'lengthMax' => max(0, (int) ($raw['lengthMax'] ?? 0)),
            'ratingMin' => max(0.0, min(5.0, round((float) ($raw['ratingMin'] ?? 0), 1))),
            'updatesMin' => max(0.0, min(20.0, round((float) ($raw['updatesMin'] ?? 0), 1))),
            'shortStory' => !empty($raw['shortStory']),
            'tags' => $clean_tag_map($raw['tags'] ?? []),
            'excludedTags' => $clean_tag_map($raw['excludedTags'] ?? []),
            'tagMatchMode' => sanitize_key((string) ($raw['tagMatchMode'] ?? 'any')) === 'all' ? 'all' : 'any',
            'contentRatings' => array_values(array_intersect($clean_list($raw['contentRatings'] ?? []), ['everyone', 'teen', 'mature', 'explicit'])),
            'languages' => array_values(array_intersect($clean_list($raw['languages'] ?? []), ['english', 'spanish', 'french', 'german'])),
            'updatedWithin' => in_array(sanitize_key((string) ($raw['updatedWithin'] ?? '')), ['week', 'month', '3months', 'year'], true)
                ? sanitize_key((string) $raw['updatedWithin'])
                : '',
            'hideLibrary' => hw_explore_parse_hide_library_modes($raw['hideLibrary'] ?? []),
        ];
    }
}

if (!function_exists('hw_explore_recipes_get')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_explore_recipes_get(int $user_id): array {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        $raw = get_user_meta($user_id, 'hw_explore_saved_recipes', true);
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $entry) {
            if (!is_array($entry) || empty($entry['id']) || empty($entry['name'])) {
                continue;
            }
            $out[] = [
                'id' => sanitize_key((string) $entry['id']),
                'name' => sanitize_text_field((string) $entry['name']),
                'query' => is_array($entry['query'] ?? null) ? $entry['query'] : [],
                'created_at' => (string) ($entry['created_at'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_explore_recipes_save')) {
    /**
     * @param int                 $user_id
     * @param string              $name
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    function hw_explore_recipes_save(int $user_id, string $name, array $query): array {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'code' => 'auth_required', 'message' => __('Sign in to save filter recipes.', 'default')];
        }
        $clean_name = mb_substr(trim(sanitize_text_field($name)), 0, 60);
        if ($clean_name === '') {
            return ['ok' => false, 'code' => 'missing_name', 'message' => __('Give this filter recipe a short name.', 'default')];
        }
        $recipes = hw_explore_recipes_get($user_id);
        $limit = hw_explore_recipes_limit_for_user($user_id);
        if (count($recipes) >= $limit) {
            $is_premium = $limit > HW_EXPLORE_RECIPES_FREE_CAP;
            return [
                'ok' => false,
                'code' => 'limit_reached',
                'limit' => $limit,
                'is_premium' => $is_premium,
                'upgrade_url' => home_url('/premium/'),
                'message' => $is_premium
                    ? sprintf(__('You have reached the %d-recipe limit.', 'default'), $limit)
                    : sprintf(__('Free accounts can save up to %d filter recipes. Upgrade to Premium for unlimited recipes.', 'default'), HW_EXPLORE_RECIPES_FREE_CAP),
            ];
        }
        $recipe = [
            'id' => 'rcp_' . substr(md5($user_id . '|' . microtime(true) . '|' . wp_rand()), 0, 10),
            'name' => $clean_name,
            'query' => hw_explore_sanitize_recipe_query($query),
            'created_at' => current_time('mysql'),
        ];
        array_unshift($recipes, $recipe);
        update_user_meta($user_id, 'hw_explore_saved_recipes', $recipes);
        return [
            'ok' => true,
            'recipe' => $recipe,
            'recipes' => $recipes,
            'limit' => $limit,
            'is_premium' => $limit > HW_EXPLORE_RECIPES_FREE_CAP,
        ];
    }
}

if (!function_exists('hw_explore_recipes_delete')) {
    /**
     * @return array<string,mixed>
     */
    function hw_explore_recipes_delete(int $user_id, string $recipe_id): array {
        $user_id = absint($user_id);
        $recipe_id = sanitize_key($recipe_id);
        if ($user_id <= 0 || $recipe_id === '') {
            return ['ok' => false, 'code' => 'invalid_request'];
        }
        $recipes = hw_explore_recipes_get($user_id);
        $next = array_values(array_filter($recipes, static function ($r) use ($recipe_id) {
            return (string) ($r['id'] ?? '') !== $recipe_id;
        }));
        update_user_meta($user_id, 'hw_explore_saved_recipes', $next);
        $limit = hw_explore_recipes_limit_for_user($user_id);
        return [
            'ok' => true,
            'recipes' => $next,
            'limit' => $limit,
            'is_premium' => $limit > HW_EXPLORE_RECIPES_FREE_CAP,
        ];
    }
}

if (!function_exists('hw_explore_rest_get_recipes')) {
    function hw_explore_rest_get_recipes(): WP_REST_Response {
        $uid = get_current_user_id();
        $limit = hw_explore_recipes_limit_for_user($uid);
        $response = rest_ensure_response([
            'recipes' => $uid > 0 ? hw_explore_recipes_get($uid) : [],
            'limit' => $limit,
            'is_premium' => $limit > HW_EXPLORE_RECIPES_FREE_CAP,
            'upgrade_url' => home_url('/premium/'),
        ]);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }
}

if (!function_exists('hw_explore_rest_create_recipe')) {
    function hw_explore_rest_create_recipe(WP_REST_Request $request) {
        $uid = get_current_user_id();
        $body = $request->get_json_params();
        if (!is_array($body)) {
            $body = $request->get_params();
        }
        $name = (string) ($body['name'] ?? '');
        $query = is_array($body['query'] ?? null) ? $body['query'] : [];
        $res = hw_explore_recipes_save($uid, $name, $query);
        if (empty($res['ok'])) {
            $status = ($res['code'] ?? '') === 'limit_reached' ? 403 : 400;
            return new WP_REST_Response($res, $status);
        }
        return rest_ensure_response($res);
    }
}

if (!function_exists('hw_explore_rest_delete_recipe')) {
    function hw_explore_rest_delete_recipe(WP_REST_Request $request) {
        $uid = get_current_user_id();
        $rid = sanitize_key((string) $request->get_param('id'));
        $res = hw_explore_recipes_delete($uid, $rid);
        if (empty($res['ok'])) {
            return new WP_REST_Response($res, 400);
        }
        return rest_ensure_response($res);
    }
}
