<?php
/**
 * Collections H3 (9c) payload — snapshot + Explore sorts, no invented stats.
 * Loaded after HearthWriteCollectionsReact.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

const HW_COLLECTIONS_H3_RAIL_MIN = 4;
const HW_COLLECTIONS_H3_RAIL_MAX = 20;
const HW_COLLECTIONS_H3_TRENDING_MAX = 5;

/**
 * Same probe / LOCAL TEST exclusions as Home O3 lists (no data deletion).
 */
function hw_collections_h3_skip_card(mixed $card = null, ?int $post_id = null): bool {
    if (function_exists('hw_home_o3_skip_story')) {
        if (!is_array($card)) {
            $card = $post_id ? ['id' => absint($post_id)] : null;
        }
        return hw_home_o3_skip_story($card);
    }
    return false;
}

/**
 * @return array<string,mixed>|null
 */
function hw_collections_h3_enrich_card(int $story_id): ?array {
    $story_id = absint($story_id);
    if ($story_id <= 0 || !function_exists('hw_home_get_story_card_data')) {
        return null;
    }
    $card = hw_home_get_story_card_data($story_id);
    if (!is_array($card)) {
        return null;
    }
    if (function_exists('hw_home_get_story_chapter_count')) {
        $card['chapters'] = hw_home_get_story_chapter_count($story_id);
    } else {
        $card['chapters'] = 0;
    }
    $card['words'] = function_exists('hw_home_h3_story_words') ? hw_home_h3_story_words($story_id) : 0;
    $slug = (string) get_post_field('post_name', $story_id);
    if ($slug !== '' && function_exists('hw_home_h3_cloth')) {
        $card['cloth'] = hw_home_h3_cloth($slug);
    }
    $card['recommend_percent'] = max(0, (float) get_post_meta($story_id, 'recommend_percent', true));
    $card['follow_count'] = function_exists('hw_story_public_follow_count')
        ? max(0, (int) hw_story_public_follow_count($story_id))
        : max(0, (int) get_post_meta($story_id, 'follow_count', true));
    return $card;
}

/**
 * @param list<int> $ids
 * @return list<array<string,mixed>>
 */
function hw_collections_h3_hydrate(array $ids, int $limit = 20) {
    $limit = max(0, (int) $limit);
    $ids = array_values(array_filter(array_map('absint', $ids)));
    if ($limit > 0) {
        $ids = array_slice($ids, 0, $limit);
    }
    if ($ids) {
        update_postmeta_cache($ids);
        update_object_term_cache($ids, 'story');
    }
    $rows = [];
    foreach ($ids as $id) {
        $row = hw_collections_h3_enrich_card($id);
        if (!$row || hw_collections_h3_skip_card($row, $id)) {
            continue;
        }
        $rows[] = $row;
        if ($limit > 0 && count($rows) >= $limit) {
            break;
        }
    }
    return $rows;
}

/**
 * Trending chart needs $limit stories after probe/test skips — walk a longer id list.
 *
 * @param list<int> $ids
 * @return list<array<string,mixed>>
 */
function hw_collections_h3_hydrate_trending(array $ids, int $limit = HW_COLLECTIONS_H3_TRENDING_MAX) {
    $limit = max(1, (int) $limit);
    $ids = array_values(array_filter(array_map('absint', $ids)));
    if ($ids) {
        update_postmeta_cache($ids);
        update_object_term_cache($ids, 'story');
    }
    $rows = [];
    foreach ($ids as $id) {
        if (count($rows) >= $limit) {
            break;
        }
        $row = hw_collections_h3_enrich_card($id);
        if (!$row || hw_collections_h3_skip_card($row, $id)) {
            continue;
        }
        $rows[] = $row;
    }
    if (count($rows) < $limit && function_exists('hw_collections_h3_ids_explore_sort')) {
        $more = hw_collections_h3_ids_explore_sort('trending', $limit * 4);
        foreach ($more as $id) {
            if (count($rows) >= $limit) {
                break;
            }
            if (in_array($id, $ids, true)) {
                continue;
            }
            $row = hw_collections_h3_enrich_card($id);
            if (!$row || hw_collections_h3_skip_card($row, $id)) {
                continue;
            }
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * @return list<int>
 */
function hw_collections_h3_ids_explore_sort(string $sort, int $limit) {
    $sort = sanitize_key((string) $sort);
    $limit = max(1, min(40, (int) $limit));
    if (!function_exists('hw_explore_query_stories')) {
        return [];
    }
    $args = hw_explore_query_stories(['sort_by' => $sort, 'per_page' => $limit]);
    $args['fields'] = 'ids';
    $args['no_found_rows'] = true;
    $args['posts_per_page'] = $limit;
    $q = new WP_Query($args);
    $ids = array_values(array_filter(array_map('absint', (array) ($q->posts ?? []))));
    if (function_exists('hw_rankings_board_filter_ids')) {
        $ids = hw_rankings_board_filter_ids($ids);
    }
    return array_slice($ids, 0, $limit);
}

/**
 * Highest recommend_percent from catalog (Explore REST uses the same ordering).
 *
 * @return list<array<string,mixed>>
 */
function hw_collections_h3_recommend_leaders(int $limit) {
    $args = [
        'post_type' => 'story',
        'post_status' => 'publish',
        'posts_per_page' => $limit * 3,
        'fields' => 'ids',
        'no_found_rows' => true,
        'meta_key' => 'recommend_percent',
        'orderby' => 'meta_value_num',
        'order' => 'DESC',
        'meta_query' => [
            [
                'key' => 'recommend_percent',
                'value' => 0.01,
                'compare' => '>',
                'type' => 'DECIMAL',
            ],
        ],
    ];
    $q = new WP_Query($args);
    $out = [];
    foreach ((array) $q->posts as $sid) {
        $card = hw_collections_h3_enrich_card((int) $sid);
        if (!$card || hw_collections_h3_skip_card($card, (int) $sid) || (float) ($card['recommend_percent'] ?? 0) <= 0) {
            continue;
        }
        $card['stat'] = (float) $card['recommend_percent'];
        $card['stat_kind'] = 'recommend_percent';
        $out[] = $card;
        if (count($out) >= $limit) {
            break;
        }
    }
    return $out;
}

/**
 * @param array<string,mixed> $snapshot
 * @param bool              $preview_fill
 * @return array<string,mixed>
 */
function hw_collections_build_h3_payload(array $snapshot, $preview_fill = false) {
    $explore_base = function_exists('hw_get_page_url_by_path')
        ? hw_get_page_url_by_path('explore', '/explore/')
        : home_url('/explore/');

    $trending_ids = [];
    if (!empty($snapshot['trending_ids']) && is_array($snapshot['trending_ids'])) {
        foreach ($snapshot['trending_ids'] as $sid) {
            $sid = absint($sid);
            if ($sid > 0) {
                $trending_ids[] = $sid;
            }
        }
    }
    if (!$trending_ids && function_exists('hw_home_get_snapshot_section_ids')) {
        $trending_ids = hw_home_get_snapshot_section_ids('trending_ids');
    }
    $trending = hw_collections_h3_hydrate_trending($trending_ids, HW_COLLECTIONS_H3_TRENDING_MAX);

    $popular_ids = isset($snapshot['popular_ids']) && is_array($snapshot['popular_ids'])
        ? array_values(array_filter(array_map('absint', $snapshot['popular_ids'])))
        : [];

    $def = static function ($id, $title, $stories, $href = '', $stat_kind = '') {
        return [
            'id' => $id,
            'title' => $title,
            'href' => $href,
            'stories' => array_values($stories),
            'stat_kind' => $stat_kind,
        ];
    };

    $stat_line_stories = static function ($sort, $field, $limit = HW_COLLECTIONS_H3_RAIL_MAX) {
        $ids = hw_collections_h3_ids_explore_sort($sort, $limit);
        $rows = hw_collections_h3_hydrate($ids, $limit);
        foreach ($rows as $i => $row) {
            if ($field === 'rating') {
                $rows[$i]['stat'] = (float) ($row['rating'] ?? 0);
            } elseif ($field === 'follow_count') {
                $rows[$i]['stat'] = (float) ($row['follow_count'] ?? 0);
            } else {
                $rows[$i]['stat'] = (float) ($row[$field] ?? 0);
            }
            $rows[$i]['stat_kind'] = $field;
        }
        return array_values(array_filter($rows, static function ($row) use ($field) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                return false;
            }
            if ($field === 'rating') {
                return ((float) ($row['rating'] ?? 0)) > 0;
            }
            if ($field === 'follow_count') {
                return ((float) ($row['follow_count'] ?? 0)) > 0;
            }
            return ((float) $row['stat']) > 0;
        }));
    };

  $snapshot_ids = static function ($key, $limit = HW_COLLECTIONS_H3_RAIL_MAX) use ($snapshot) {
        if (empty($snapshot[$key]) || !is_array($snapshot[$key])) {
            return [];
        }
        return array_slice(array_values(array_filter(array_map('absint', $snapshot[$key]))), 0, $limit);
    };

    $raw_sections = [
        $def('popular', __('Popular', 'default'), hw_collections_h3_hydrate($popular_ids), home_url('/collections/most-popular/')),
        $def('most_readers', __('Most Readers', 'default'), $stat_line_stories('most_readers', 'readers'), add_query_arg('sort_by', 'most_readers', $explore_base), 'readers'),
        $def('most_views', __('Most Views', 'default'), $stat_line_stories('most_views', 'views'), add_query_arg('sort_by', 'most_views', $explore_base), 'views'),
        $def('bingeable', __('Bingeable', 'default'), hw_collections_h3_hydrate($snapshot_ids('bingeable_ids')), home_url('/collections/bingeable/')),
        $def('critically_acclaimed', __('Critically Acclaimed', 'default'), hw_collections_h3_hydrate($snapshot_ids('critically_acclaimed_ids')), home_url('/collections/critically-acclaimed/')),
        $def('highest_rated', __('Highest Rated', 'default'), $stat_line_stories('highest_rated', 'rating', 1), add_query_arg('sort_by', 'highest_rated', $explore_base), 'rating'),
        $def('most_recommended', __('Most Recommended', 'default'), hw_collections_h3_recommend_leaders(1), home_url('/collections/most-recommended/'), 'recommend_percent'),
        $def('most_followed', __('Most Followed', 'default'), $stat_line_stories('most_followed', 'follow_count', 1), add_query_arg('sort_by', 'most_followed', $explore_base), 'follow_count'),
    ];

    $boosted = [];
    if (function_exists('hw_home_r14_most_boosted')) {
        foreach (hw_home_r14_most_boosted(3) as $row) {
            $story = is_array($row['story'] ?? null) ? $row['story'] : null;
            if (!$story || (int) ($story['id'] ?? 0) <= 0) {
                continue;
            }
            $card = hw_collections_h3_enrich_card((int) $story['id']);
            if (!$card) {
                continue;
            }
            $embers = max(0, (int) ($row['embers'] ?? 0));
            if ($embers <= 0) {
                continue;
            }
            $card['stat'] = $embers;
            $card['stat_kind'] = 'embers';
            $card['supporters'] = max(0, (int) ($row['supporters'] ?? 0));
            $boosted[] = $card;
            break;
        }
    }
    if ($boosted) {
        $raw_sections[] = $def('most_boosted', __('Most Boosted', 'default'), $boosted, '', 'embers');
    }

    $raw_sections[] = $def('hidden_gems', __('Hidden Gems', 'default'), hw_collections_h3_hydrate($snapshot_ids('hidden_gem_ids')), home_url('/collections/hidden-gems/'));
    $raw_sections[] = $def('consistency', __('Consistently Updated', 'default'), hw_collections_h3_hydrate($snapshot_ids('consistently_updated_ids')), home_url('/collections/consistently-updated/'));

    $sections = [];
    $leader_buffer = [];
    foreach ($raw_sections as $sec) {
        $stories = $sec['stories'];
        $stories = array_values(array_filter($stories, static function ($row) {
            return (int) ($row['id'] ?? 0) > 0 && empty($row['is_dummy']);
        }));
        if (!$stories) {
            continue;
        }
        $sec['stories'] = $stories;
        if (count($stories) >= HW_COLLECTIONS_H3_RAIL_MIN && $sec['id'] !== 'highest_rated' && $sec['id'] !== 'most_recommended' && $sec['id'] !== 'most_followed' && $sec['id'] !== 'most_boosted') {
            if ($leader_buffer) {
                $sections[] = ['type' => 'leaders', 'segments' => $leader_buffer];
                $leader_buffer = [];
            }
            $sections[] = array_merge(['type' => 'rail'], $sec);
        } else {
            if (count($stories) < 1) {
                continue;
            }
            $leader_buffer[] = array_merge(['type' => 'leader'], $sec);
        }
    }
    if ($leader_buffer) {
        $sections[] = ['type' => 'leaders', 'segments' => $leader_buffer];
    }

    if ($preview_fill && function_exists('hw_collections_react_pad_cards')) {
        /* H3 does not pad rails with dummies — sections with no real stories stay hidden. */
    }

    $genre_spotlight = function_exists('hw_collections_react_build_genre_spotlight')
        ? hw_collections_react_build_genre_spotlight($snapshot, HW_COLLECTIONS_H3_RAIL_MAX, false)
        : null;

    return [
        'layout' => '9c',
        'trending' => $trending,
        'trending_href' => home_url('/collections/trending/'),
        'sections' => $sections,
        'genre_spotlight' => $genre_spotlight,
        'genres_url' => home_url('/genres/'),
    ];
}