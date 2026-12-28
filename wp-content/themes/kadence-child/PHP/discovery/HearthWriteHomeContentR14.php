<?php
/**
 * r14d Content Home extras: Spotlight shelves + Most Boosted pools.
 * Included from HearthWriteHomepageReact.php (local develop, uncommitted).
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_home_r14_is_probe_story')) {
    /**
     * Homepage-only exclusion for obvious local probe/test content.
     * Easy to remove: delete this helper + hw_home_r14_filter_* callers.
     *
     * Matches:
     * - title contains "Probe" (case-insensitive)
     * - exact title "Vivaria First Fiction!"
     * - author login/display "admin" (WP user nicename/login/display_name)
     *
     * @param array<string,mixed>|null $card Story card from hw_home_get_story_card_data.
     * @param int|null $post_id Optional post id when card is incomplete.
     */
    function hw_home_r14_is_probe_story($card = null, $post_id = null) {
        $title = '';
        $author = '';
        $author_login = '';
        $id = 0;
        if (is_array($card)) {
            $title = (string) ($card['title'] ?? '');
            $author = (string) ($card['author'] ?? ($card['author_name'] ?? ''));
            $author_login = (string) ($card['author_login'] ?? ($card['author_nicename'] ?? ''));
            $id = absint($card['id'] ?? 0);
        }
        if ($post_id) {
            $id = absint($post_id);
        }
        if ($id > 0 && ($title === '' || ($author === '' && $author_login === ''))) {
            $post = get_post($id);
            if ($post) {
                if ($title === '') {
                    $title = (string) get_the_title($post);
                }
                $user = get_user_by('id', (int) $post->post_author);
                if ($user) {
                    if ($author === '') {
                        $author = (string) ($user->display_name ?? '');
                    }
                    if ($author_login === '') {
                        $author_login = (string) ($user->user_login ?? $user->user_nicename ?? '');
                    }
                }
            }
        }
        $title_l = strtolower(trim($title));
        if ($title_l !== '' && (strpos($title_l, 'probe') !== false || $title_l === 'vivaria first fiction!')) {
            return true;
        }
        foreach ([$author, $author_login] as $a) {
            if (strtolower(trim((string) $a)) === 'admin') {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_home_r14_filter_cards')) {
    /**
     * @param list<array<string,mixed>> $cards
     * @return list<array<string,mixed>>
     */
    function hw_home_r14_filter_cards(array $cards) {
        $out = [];
        foreach ($cards as $card) {
            if (!is_array($card)) {
                continue;
            }
            if (!empty($card['is_dummy'])) {
                $out[] = $card;
                continue;
            }
            if (hw_home_r14_is_probe_story($card)) {
                continue;
            }
            $out[] = $card;
        }
        return array_values($out);
    }
}

if (!function_exists('hw_home_r14_filter_boosted')) {
    /**
     * @param list<array{story?:array<string,mixed>}> $rows
     * @return list<array{story?:array<string,mixed>}>
     */
    function hw_home_r14_filter_boosted(array $rows) {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $story = is_array($row['story'] ?? null) ? $row['story'] : null;
            if ($story && hw_home_r14_is_probe_story($story)) {
                continue;
            }
            $out[] = $row;
        }
        return array_values($out);
    }
}

if (!function_exists('hw_home_r14_filter_spotlight')) {
    /**
     * @param list<array{story?:array<string,mixed>}> $rows
     * @return list<array{story?:array<string,mixed>}>
     */
    function hw_home_r14_filter_spotlight(array $rows) {
        return hw_home_r14_filter_boosted($rows);
    }
}

if (!function_exists('hw_home_r14_apply_homepage_exclusions')) {
    /**
     * Filter every homepage payload module. Homepage-only; safe to delete.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    function hw_home_r14_apply_homepage_exclusions(array $payload) {
        $list_keys = [
            'featured_stories', 'trending', 'popular', 'hidden_gems', 'latest',
            'followed_updates', 'continue_items', 'hero_slides', 'genre_pools',
        ];
        foreach ($list_keys as $key) {
            if (!empty($payload[$key]) && is_array($payload[$key])) {
                // hero_slides / continue may nest story
                $first = $payload[$key][0] ?? null;
                if (is_array($first) && isset($first['story']) && is_array($first['story'])) {
                    $payload[$key] = hw_home_r14_filter_boosted($payload[$key]);
                } else {
                    $payload[$key] = hw_home_r14_filter_cards($payload[$key]);
                }
            }
        }
        if (!empty($payload['featured']) && is_array($payload['featured']) && isset($payload['featured']['id'])) {
            if (hw_home_r14_is_probe_story($payload['featured'])) {
                $payload['featured'] = null;
            }
        }
        if (!empty($payload['spotlight']) && is_array($payload['spotlight'])) {
            $payload['spotlight'] = hw_home_r14_filter_spotlight($payload['spotlight']);
        }
        if (!empty($payload['most_boosted']) && is_array($payload['most_boosted'])) {
            $payload['most_boosted'] = hw_home_r14_filter_boosted($payload['most_boosted']);
        }
        // Genre tiles may embed a showcase story
        if (!empty($payload['genres']) && is_array($payload['genres'])) {
            foreach ($payload['genres'] as &$g) {
                if (is_array($g) && !empty($g['story']) && is_array($g['story']) && hw_home_r14_is_probe_story($g['story'])) {
                    $g['story'] = null;
                }
            }
            unset($g);
        }
        $payload['_r14_probe_filter'] = [
            'enabled' => true,
            'rules' => ['title contains Probe', 'title is Vivaria First Fiction!', 'author is admin'],
        ];
        return $payload;
    }
}

if (!function_exists('hw_home_r14_spotlight_items')) {
    /**
     * One story per public L2 category for Spotlight.
     *
     * @param array<int> $exclude_ids
     * @return list<array<string,mixed>>
     */
    function hw_home_r14_spotlight_items(array $exclude_ids = []) {
        $exclude = array_fill_keys(array_map('absint', $exclude_ids), true);
        $collections = function_exists('hw_collections_get_snapshot') ? hw_collections_get_snapshot() : [];
        if (!is_array($collections)) {
            $collections = [];
        }
        $lists = is_array($collections['lists'] ?? null) ? $collections['lists'] : $collections;

        $slots = [
            [
                'cat' => 'Momentum',
                'keys' => ['trending_ids'],
                'meta' => 'hw_momentum_score',
                'figure' => static function ($id) {
                    $u7 = (int) get_post_meta($id, 'hw_recent_unique_reader_count_7d', true);
                    if ($u7 <= 0) {
                        return '';
                    }
                    return sprintf('+%s readers · 7d', number_format_i18n($u7));
                },
            ],
            [
                'cat' => 'Hidden Gem',
                'keys' => ['hidden_gem_ids'],
                'meta' => 'hw_hidden_gem_score',
                'figure' => static function ($id) {
                    $score = (float) get_post_meta($id, 'hw_hidden_gem_score', true);
                    return $score > 0 ? sprintf('Gem %s', number_format_i18n((int) round($score))) : '';
                },
            ],
            [
                'cat' => 'Bingeable',
                'keys' => ['bingeable_ids'],
                'meta' => 'hw_bingeability_score',
                'figure' => static function ($id) {
                    $avg = (float) get_post_meta($id, 'hw_avg_chapters_per_session', true);
                    return $avg > 0 ? sprintf('%s ch / sitting', number_format_i18n($avg, 1)) : '';
                },
            ],
            [
                'cat' => 'Critically Acclaimed',
                'keys' => ['critically_acclaimed_ids'],
                'meta' => 'hw_critical_score',
                'figure' => static function ($id) {
                    $rating = (float) get_post_meta($id, 'rating_weighted', true);
                    $count = (int) get_post_meta($id, 'rating_count', true);
                    if ($rating <= 0) {
                        return '';
                    }
                    $label = number_format_i18n($rating, 1) . '★';
                    if ($count > 0) {
                        $label .= ' · ' . number_format_i18n($count) . ' reviews';
                    }
                    return $label;
                },
            ],
            [
                'cat' => 'Consistency',
                'keys' => ['consistently_updated_ids'],
                'meta' => 'hw_consistency_score',
                'figure' => static function ($id) {
                    $score = (float) get_post_meta($id, 'hw_consistency_score', true);
                    return $score > 0 ? sprintf('Cadence %s', number_format_i18n((int) round($score))) : '';
                },
            ],
        ];

        $used = $exclude;
        $out = [];
        foreach ($slots as $slot) {
            $ids = [];
            foreach ($slot['keys'] as $key) {
                $chunk = $lists[$key] ?? [];
                if (is_array($chunk)) {
                    $ids = array_merge($ids, array_map('absint', $chunk));
                }
            }
            // Meta fallback: top scored published stories for this metric.
            if (empty($ids) && !empty($slot['meta']) && function_exists('hw_home_hydrate_snapshot_ids')) {
                $q = new WP_Query([
                    'post_type' => 'story',
                    'post_status' => 'publish',
                    'posts_per_page' => 12,
                    'fields' => 'ids',
                    'orderby' => 'meta_value_num',
                    'meta_key' => $slot['meta'],
                    'order' => 'DESC',
                    'no_found_rows' => true,
                ]);
                $ids = array_map('absint', $q->posts);
            }
            $picked = null;
            foreach ($ids as $id) {
                if ($id <= 0 || isset($used[$id])) {
                    continue;
                }
                $card = function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($id) : null;
                if (!$card) {
                    continue;
                }
                $card['chapters'] = function_exists('hw_home_get_story_chapter_count')
                    ? hw_home_get_story_chapter_count($id)
                    : 0;
                $card['synopsis'] = (string) ($card['excerpt'] ?? '');
                $figure = is_callable($slot['figure']) ? (string) call_user_func($slot['figure'], $id) : '';
                $picked = [
                    'cat' => $slot['cat'],
                    'figure' => $figure,
                    'story' => $card,
                ];
                $used[$id] = true;
                break;
            }
            if ($picked) {
                $out[] = $picked;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_home_r14_most_boosted')) {
    /**
     * Rank stories by community Story Boost pool (Embers).
     *
     * @param int $limit
     * @return list<array{story:array<string,mixed>,embers:int,supporters:int}>
     */
    function hw_home_r14_most_boosted($limit = 6) {
        global $wpdb;
        $limit = max(1, min(12, (int) $limit));
        if (!function_exists('hw_marketplace_table') || !function_exists('hw_home_get_story_card_data')) {
            return [];
        }
        $ver = function_exists('hw_discovery_guest_cache_version')
            ? hw_discovery_guest_cache_version()
            : max(1, (int) get_option('hw_discovery_guest_cache_ver', 1));
        $cache_key = 'hw_home_r14_boosted_v1_' . $ver . '_' . $limit;
        $found = false;
        $mem = wp_cache_get($cache_key, 'hw_home', false, $found);
        if ($found && is_array($mem)) {
            return $mem;
        }
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            wp_cache_set($cache_key, $cached, 'hw_home', 120);
            return $cached;
        }
        $pools = hw_marketplace_table('hw_ad_sponsor_pools');
        $pools_exists = function_exists('hw_table_exists')
            ? hw_table_exists($pools)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pools)) === $pools);
        if (!$pools_exists) {
            return [];
        }
        // Boost total per story = sum over all of its pools of max(budget, spent).
        // Rank on that same total (the old query ordered by budget only, displayed
        // max(budget, spent) and kept just the first pool per story).
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT story_id,
                        SUM(GREATEST(budget_embers, spent_embers)) AS total_embers,
                        GROUP_CONCAT(meta_json SEPARATOR '\\n') AS metas
                 FROM %i
                 WHERE story_id > 0 AND (budget_embers > 0 OR spent_embers > 0)
                 GROUP BY story_id
                 ORDER BY total_embers DESC, story_id ASC
                 LIMIT %d",
                $pools,
                (int) ($limit * 3)
            ),
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        $story_ids = [];
        foreach ($rows as $row) {
            $sid = absint($row['story_id'] ?? 0);
            $embers = (int) ($row['total_embers'] ?? 0);
            if ($sid > 0 && $embers > 0) {
                $story_ids[] = $sid;
            }
        }
        if ($story_ids) {
            if (function_exists('hw_discovery_prime_story_caches')) {
                hw_discovery_prime_story_caches($story_ids, 'story');
            } else {
                if (function_exists('_prime_post_caches')) {
                    _prime_post_caches($story_ids, true, true);
                }
                update_postmeta_cache($story_ids);
                update_object_term_cache($story_ids, 'story');
                $thumb_ids = [];
                $author_ids = [];
                foreach ($story_ids as $sid) {
                    $tid = absint(get_post_meta($sid, '_thumbnail_id', true));
                    if ($tid > 0) {
                        $thumb_ids[$tid] = $tid;
                    }
                    $aid = (int) get_post_field('post_author', $sid);
                    if ($aid > 0) {
                        $author_ids[$aid] = $aid;
                    }
                }
                if ($thumb_ids) {
                    $thumb_list = array_values($thumb_ids);
                    if (function_exists('_prime_post_caches')) {
                        _prime_post_caches($thumb_list, false, true);
                    }
                    update_meta_cache('post', $thumb_list);
                }
                if ($author_ids && function_exists('cache_users')) {
                    cache_users(array_values($author_ids));
                }
            }
        }
        $out = [];
        foreach ($rows as $row) {
            $sid = absint($row['story_id'] ?? 0);
            $embers = (int) ($row['total_embers'] ?? 0);
            if ($sid <= 0 || $embers <= 0) {
                continue;
            }
            $card = hw_home_get_story_card_data($sid);
            if (!$card) {
                continue;
            }
            $supporters = 0;
            if (function_exists('hw_ad_campaign_decode_meta')) {
                foreach (explode("\n", (string) ($row['metas'] ?? '')) as $meta_json) {
                    $meta = hw_ad_campaign_decode_meta($meta_json);
                    $supporters += (int) ($meta['contributors'] ?? 0);
                }
            }
            $out[] = [
                'story' => $card,
                'embers' => $embers,
                'supporters' => $supporters,
            ];
        }
        // Stable sort by total, highest first, then keep the top N.
        usort($out, static function ($a, $b) {
            return $b['embers'] <=> $a['embers'];
        });
        $result = array_slice($out, 0, $limit);
        set_transient($cache_key, $result, 120);
        wp_cache_set($cache_key, $result, 'hw_home', 120);
        return $result;
    }
}
