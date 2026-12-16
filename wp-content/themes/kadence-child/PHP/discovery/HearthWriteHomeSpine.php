<?php
/**
 * Homepage story spine shelf — compact catalog index + REST.
 *
 * Lightweight rows for the virtualized bookshelf (not full CardDTO hydration).
 *
 * @see docs/homepage-architecture.md
 * @see docs/frontend-catalog.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_HOME_SPINE_OPTION')) {
    define('HW_HOME_SPINE_OPTION', 'hw_home_spine_index_v1');
}

if (!function_exists('hw_home_spine_genre_bucket')) {
    /**
     * @param int $story_id
     * @return array{name:string,slug:string,bucket:string}
     */
    function hw_home_spine_genre_bucket($story_id) {
        $story_id = absint($story_id);
        $name = 'Fantasy';
        $slug = 'fantasy';
        $bucket = 'fantasy';
        $terms = get_the_terms($story_id, 'genre');
        if (!empty($terms) && !is_wp_error($terms) && isset($terms[0]) && $terms[0] instanceof WP_Term) {
            $name = (string) $terms[0]->name;
            $slug = (string) $terms[0]->slug;
            $bucket = function_exists('hw_collections_genre_bucket_key')
                ? (string) hw_collections_genre_bucket_key($slug)
                : sanitize_key(str_replace('-', '_', $slug));
            if ($bucket === '') {
                $bucket = 'fantasy';
            }
        }
        return [
            'name' => $name,
            'slug' => $slug,
            'bucket' => $bucket,
        ];
    }
}

if (!function_exists('hw_home_spine_cover_url')) {
    /** Real uploaded cover only (no generated/no-cover art), for spine artwork. */
    function hw_home_spine_cover_url($story_id) {
        $url = get_the_post_thumbnail_url($story_id, 'medium');
        if (!$url || !is_string($url)) {
            return '';
        }
        if (function_exists('hw_story_uploaded_cover_is_pg_auto') && hw_story_uploaded_cover_is_pg_auto($story_id)) {
            return '';
        }
        if (stripos($url, 'generic-book') !== false || stripos($url, 'placeholder') !== false) {
            return '';
        }
        return $url;
    }
}

if (!function_exists('hw_home_build_spine_index')) {
    /**
     * Build a compact published-story index for the homepage spine shelf.
     *
     * @return array{items:list<array<string,mixed>>,generated_at:string,count:int}
     */
    function hw_home_build_spine_index($force = false) {
        if (!$force) {
            $cached = get_option(HW_HOME_SPINE_OPTION, null);
            // v2 items carry a cover for the O3 spine art; rebuild older caches once.
            if (is_array($cached) && !empty($cached['items']) && is_array($cached['items']) && array_key_exists('cover', (array) $cached['items'][0])) {
                return $cached;
            }
        }

        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'date',
            'order' => 'ASC',
            'fields' => 'ids',
            'no_found_rows' => true,
            'update_post_meta_cache' => true,
            'update_post_term_cache' => true,
        ]);
        $ids = array_map('absint', (array) $q->posts);
        $items = [];
        foreach ($ids as $story_id) {
            if ($story_id <= 0) {
                continue;
            }
            $genre = hw_home_spine_genre_bucket($story_id);
            $items[] = [
                'id' => $story_id,
                'title' => (string) get_the_title($story_id),
                'url' => (string) get_permalink($story_id),
                'genre' => $genre['name'],
                'genre_slug' => $genre['slug'],
                'genre_bucket' => $genre['bucket'],
                'published_at' => (string) get_post_time('c', true, $story_id),
                'published_ts' => (int) get_post_time('U', true, $story_id),
                'readers' => (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true),
                'cover' => hw_home_spine_cover_url($story_id),
            ];
        }

        $payload = [
            'items' => $items,
            'count' => count($items),
            'generated_at' => gmdate('c'),
        ];
        update_option(HW_HOME_SPINE_OPTION, $payload, false);
        return $payload;
    }
}

if (!function_exists('hw_home_get_spine_index')) {
    function hw_home_get_spine_index() {
        return hw_home_build_spine_index(false);
    }
}

if (!function_exists('hw_home_spine_story_detail')) {
    /**
     * Full card + publish fields for the spine detail panel.
     *
     * @return array<string,mixed>|null
     */
    function hw_home_spine_story_detail($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_home_get_story_card_data')) {
            return null;
        }
        $card = hw_home_get_story_card_data($story_id);
        if (!is_array($card)) {
            return null;
        }
        $genre = hw_home_spine_genre_bucket($story_id);
        $card['genre_slug'] = $genre['slug'];
        $card['genre_bucket'] = $genre['bucket'];
        $card['published_at'] = (string) get_post_time('c', true, $story_id);
        $card['published_ts'] = (int) get_post_time('U', true, $story_id);
        return $card;
    }
}

if (!defined('HW_HOME_CLASSICS_TRANSIENT')) {
    define('HW_HOME_CLASSICS_TRANSIENT', 'hw_home_classics_v1');
}

if (!function_exists('hw_home_clear_classics_cache')) {
    function hw_home_clear_classics_cache() {
        delete_transient(HW_HOME_CLASSICS_TRANSIENT);
    }
}

if (!function_exists('hw_home_get_classics')) {
    /**
     * Published classics for the Room bookcase.
     * A classic is hw_story_is_classic(): Gutenberg import meta or the classics tag.
     *
     * @return array{items:list<array<string,mixed>>}
     */
    function hw_home_get_classics() {
        $cached = get_transient(HW_HOME_CLASSICS_TRANSIENT);
        if (is_array($cached) && isset($cached['items']) && is_array($cached['items'])) {
            return $cached;
        }

        $ids = [];
        $meta_q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => 24,
            'orderby' => 'date',
            'order' => 'ASC',
            'fields' => 'ids',
            'no_found_rows' => true,
            'meta_query' => [[
                'key' => 'hw_pd_gutenberg_id',
                'value' => '',
                'compare' => '!=',
            ]],
        ]);
        foreach ((array) $meta_q->posts as $story_id) {
            $ids[] = (int) $story_id;
        }

        if (count($ids) < 24) {
            $tag_q = new WP_Query([
                'post_type' => 'story',
                'post_status' => 'publish',
                'posts_per_page' => 24,
                'orderby' => 'date',
                'order' => 'ASC',
                'fields' => 'ids',
                'no_found_rows' => true,
                'post__not_in' => $ids ?: [0],
                'tax_query' => [[
                    'taxonomy' => 'story_tag',
                    'field' => 'slug',
                    'terms' => ['classics'],
                ]],
            ]);
            foreach ((array) $tag_q->posts as $story_id) {
                $ids[] = (int) $story_id;
                if (count($ids) >= 24) {
                    break;
                }
            }
        }

        $items = [];
        foreach ($ids as $story_id) {
            if ($story_id <= 0) {
                continue;
            }
            if (function_exists('hw_story_is_classic') && !hw_story_is_classic($story_id)) {
                continue;
            }
            if (!function_exists('hw_home_get_story_card_data')) {
                continue;
            }
            $card = hw_home_get_story_card_data($story_id);
            if (!is_array($card)) {
                continue;
            }
            $card['year'] = (int) get_post_time('Y', true, $story_id);
            $items[] = $card;
            if (count($items) >= 24) {
                break;
            }
        }

        $payload = ['items' => $items];
        set_transient(HW_HOME_CLASSICS_TRANSIENT, $payload, DAY_IN_SECONDS);
        return $payload;
    }
}

add_action('hw_home_snapshot_built', static function () {
    if (function_exists('hw_home_build_spine_index')) {
        hw_home_build_spine_index(true);
    }
    if (function_exists('hw_home_clear_classics_cache')) {
        hw_home_clear_classics_cache();
    }
}, 20);

add_action('rest_api_init', static function () {
    register_rest_route('hw/v1', '/home/spine', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => static function () {
            if (!function_exists('hw_home_get_spine_index')) {
                return new WP_Error('hw_spine_missing', __('Spine index unavailable', 'default'), ['status' => 500]);
            }
            return rest_ensure_response(hw_home_get_spine_index());
        },
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('hw/v1', '/home/classics', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => static function () {
            if (!function_exists('hw_home_get_classics')) {
                return new WP_Error('hw_classics_missing', __('Classics unavailable', 'default'), ['status' => 500]);
            }
            $items = hw_home_get_classics();
            if (function_exists('hw_home_r14_filter_cards') && is_array($items)) {
                if (isset($items['items']) && is_array($items['items'])) {
                    $items['items'] = hw_home_r14_filter_cards($items['items']);
                } elseif (array_is_list($items)) {
                    $items = hw_home_r14_filter_cards($items);
                }
            }
            return rest_ensure_response($items);
        },
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('hw/v1', '/home/spine/(?P<id>\d+)', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => static function (WP_REST_Request $request) {
            $detail = hw_home_spine_story_detail((int) $request['id']);
            if (!$detail) {
                return new WP_Error('hw_spine_not_found', __('Story not found', 'default'), ['status' => 404]);
            }
            return rest_ensure_response($detail);
        },
        'permission_callback' => '__return_true',
        'args' => [
            'id' => [
                'required' => true,
                'type' => 'integer',
            ],
        ],
    ]);
});
