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
const HW_COLLECTIONS_H3_TRENDING_MAX = 8;
const HW_COLLECTIONS_H3_LEADERS_TARGET = 4;

/**
 * Same probe / LOCAL TEST exclusions as Home O3 lists (no data deletion).
 * Self-contained so trending still filters when Home O3 helpers are not loaded.
 */
function hw_collections_h3_skip_card(mixed $card = null, ?int $post_id = null): bool {
    if (!function_exists('hw_home_o3_skip_story') && function_exists('hw_home_require_o3_module')) {
        hw_home_require_o3_module();
    }
    if (!is_array($card)) {
        $card = $post_id ? ['id' => absint($post_id), 'title' => (string) get_the_title(absint($post_id))] : null;
    }
    if (function_exists('hw_home_o3_skip_story') && is_array($card)) {
        return hw_home_o3_skip_story($card);
    }
    if (function_exists('hw_home_r14_is_probe_story') && hw_home_r14_is_probe_story($card, $post_id)) {
        return true;
    }
    $title = is_array($card) ? (string) ($card['title'] ?? '') : '';
    if ($title === '' && $post_id) {
        $title = (string) get_the_title(absint($post_id));
    }
    return $title !== '' && (bool) preg_match('/\[LOCAL TEST\]|\bdelete me\b|\bProbe\b|Vivaria/i', $title);
}

function hw_collections_h3_leader_metric(int $story_id, string $meta_key): float {
    if (!function_exists('hw_hero_meta')) {
        return 0.0;
    }

    return max(0.0, (float) hw_hero_meta($story_id, $meta_key, 0));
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
    // Match Home H3: strip synthetic placeholder covers so shelves paint typeset cloth.
    $has_cover = function_exists('hw_spine_cover_attachment')
        ? hw_spine_cover_attachment($story_id) > 0
        : has_post_thumbnail($story_id);
    if (!$has_cover) {
        $card['cover'] = '';
    }
    if (function_exists('hw_home_get_story_chapter_count')) {
        $card['chapters'] = hw_home_get_story_chapter_count($story_id);
    } else {
        $card['chapters'] = 0;
    }
    $card['words'] = function_exists('hw_home_h3_story_words') ? hw_home_h3_story_words($story_id) : 0;
    // Collections uses the shared kit gilt cloth fallback in React (H3_CLOTH_FALLBACK),
    // not the Home hash palette — omit cloth so covers stay on the kit asset.
    unset($card['cloth']);
    $card['recommend_percent'] = max(0, (float) get_post_meta($story_id, 'recommend_percent', true));
    $card['follow_count'] = function_exists('hw_story_public_follow_count')
        ? max(0, (int) hw_story_public_follow_count($story_id))
        : max(0, (int) get_post_meta($story_id, 'follow_count', true));
    $rating_weighted = (float) get_post_meta($story_id, 'rating_weighted', true);
    if ($rating_weighted > 0) {
        $card['rating'] = max((float) ($card['rating'] ?? 0), $rating_weighted);
    }
    return $card;
}

/**
 * Walk ranked story IDs until one eligible card has a positive stat (probe-aware).
 *
 * @param list<int> $used_ids
 * @return array<string,mixed>|null
 */
function hw_collections_h3_pick_leader_explore(string $sort, string $field, array &$used_ids, int $walk = 32) {
    $sort = sanitize_key($sort);
    $field = sanitize_key($field);
    $walk = max(4, min(40, $walk));
    $ids = hw_collections_h3_ids_explore_sort($sort, $walk);
    foreach ($ids as $id) {
        $id = absint($id);
        if ($id <= 0 || in_array($id, $used_ids, true)) {
            continue;
        }
        $card = hw_collections_h3_enrich_card($id);
        if (!$card || hw_collections_h3_skip_card($card, $id)) {
            continue;
        }
        if ($field === 'rating') {
            $val = (float) ($card['rating'] ?? 0);
            if ($val <= 0) {
                continue;
            }
            $card['stat'] = $val;
            $card['stat_kind'] = 'rating';
        } elseif ($field === 'follow_count') {
            $val = (float) ($card['follow_count'] ?? 0);
            if ($val <= 0) {
                continue;
            }
            $card['stat'] = $val;
            $card['stat_kind'] = 'follow_count';
        } elseif ($field === 'readers') {
            $val = (float) ($card['readers'] ?? 0);
            if ($val <= 0) {
                continue;
            }
            $card['stat'] = $val;
            $card['stat_kind'] = 'readers';
        } elseif ($field === 'views') {
            $val = (float) ($card['views'] ?? 0);
            if ($val <= 0) {
                continue;
            }
            $card['stat'] = $val;
            $card['stat_kind'] = 'views';
        } elseif ($field === 'fandom_score') {
            $val = hw_collections_h3_leader_metric($id, 'hw_fandom_score');
            if ($val <= 0) {
                continue;
            }
            $card['stat'] = $val;
            $card['stat_kind'] = 'fandom_score';
        } elseif ($field === 'momentum') {
            $val = hw_collections_h3_leader_metric($id, 'hw_momentum_score');
            if ($val <= 0) {
                continue;
            }
            $card['stat'] = $val;
            $card['stat_kind'] = 'momentum';
        } elseif ($field === 'popularity') {
            $val = hw_collections_h3_leader_metric($id, 'hw_popularity_score');
            if ($val <= 0) {
                continue;
            }
            $card['stat'] = $val;
            $card['stat_kind'] = 'popularity';
        } else {
            $val = (float) ($card[$field] ?? 0);
            if ($val <= 0) {
                continue;
            }
            $card['stat'] = $val;
            $card['stat_kind'] = $field;
        }
        $used_ids[] = $id;
        return $card;
    }

    return null;
}

/**
 * @param list<int> $used_ids
 * @return array<string,mixed>|null
 */
function hw_collections_h3_pick_leader_recommend(array &$used_ids) {
    foreach (hw_collections_h3_recommend_leaders(HW_COLLECTIONS_H3_LEADERS_TARGET * 3) as $card) {
        $id = (int) ($card['id'] ?? 0);
        if ($id <= 0 || in_array($id, $used_ids, true)) {
            continue;
        }
        if ((float) ($card['recommend_percent'] ?? 0) <= 0) {
            continue;
        }
        $card['stat'] = (float) $card['recommend_percent'];
        $card['stat_kind'] = 'recommend_percent';
        $used_ids[] = $id;
        return $card;
    }

    return null;
}

/**
 * @param list<int> $used_ids
 * @return array<string,mixed>|null
 */
function hw_collections_h3_pick_leader_boosted(array &$used_ids) {
    if (!function_exists('hw_home_r14_most_boosted')) {
        return null;
    }
    foreach (hw_home_r14_most_boosted(8) as $row) {
        $story = is_array($row['story'] ?? null) ? $row['story'] : null;
        if (!$story || (int) ($story['id'] ?? 0) <= 0) {
            continue;
        }
        $id = (int) $story['id'];
        if (in_array($id, $used_ids, true)) {
            continue;
        }
        $card = hw_collections_h3_enrich_card($id);
        if (!$card || hw_collections_h3_skip_card($card, $id)) {
            continue;
        }
        $embers = max(0, (int) ($row['embers'] ?? 0));
        if ($embers <= 0) {
            continue;
        }
        $card['stat'] = $embers;
        $card['stat_kind'] = 'embers';
        $card['supporters'] = max(0, (int) ($row['supporters'] ?? 0));
        $used_ids[] = $id;
        return $card;
    }

    return null;
}

/**
 * @param list<int> $ids
 * @param list<int> $used_ids
 * @return array<string,mixed>|null
 */
function hw_collections_h3_pick_leader_snapshot_ids(array $ids, string $field, array &$used_ids) {
    foreach ($ids as $id) {
        $id = absint($id);
        if ($id <= 0 || in_array($id, $used_ids, true)) {
            continue;
        }
        $card = hw_collections_h3_enrich_card($id);
        if (!$card || hw_collections_h3_skip_card($card, $id)) {
            continue;
        }
        if ($field === 'fandom_score') {
            $val = hw_collections_h3_leader_metric($id, 'hw_fandom_score');
            if ($val <= 0) {
                continue;
            }
            $card['stat'] = $val;
            $card['stat_kind'] = 'fandom_score';
        } else {
            continue;
        }
        $used_ids[] = $id;
        return $card;
    }

    return null;
}

/**
 * Build four single-card leader segments with primary categories and real-data fallbacks.
 *
 * @param array<string,mixed> $snapshot
 * @return array{type:string,segments:list<array<string,mixed>>}|null
 */
function hw_collections_h3_build_leaders_row(array $snapshot, string $explore_base) {
    $explore_base = esc_url_raw($explore_base);
    $used = [];
    $segments = [];

    $try = static function (array $spec) use (&$used, &$segments, $snapshot) {
        $card = null;
        $id = (string) ($spec['id'] ?? '');
        $title = (string) ($spec['title'] ?? '');
        $href = (string) ($spec['href'] ?? '');
        $kind = (string) ($spec['kind'] ?? 'explore');

        if ($kind === 'recommend') {
            $card = hw_collections_h3_pick_leader_recommend($used);
        } elseif ($kind === 'boosted') {
            $card = hw_collections_h3_pick_leader_boosted($used);
        } elseif ($kind === 'snapshot') {
            $key = (string) ($spec['snapshot_key'] ?? '');
            $field = (string) ($spec['field'] ?? '');
            $ids = [];
            if ($key !== '' && !empty($snapshot[$key]) && is_array($snapshot[$key])) {
                $ids = array_values(array_filter(array_map('absint', $snapshot[$key])));
            }
            $card = hw_collections_h3_pick_leader_snapshot_ids($ids, $field, $used);
        } else {
            $sort = (string) ($spec['sort'] ?? '');
            $field = (string) ($spec['field'] ?? '');
            if ($sort !== '' && $field !== '') {
                $card = hw_collections_h3_pick_leader_explore($sort, $field, $used);
            }
        }

        if (!$card) {
            return false;
        }

        $segments[] = [
            'type' => 'leader',
            'id' => $id,
            'title' => $title,
            'href' => $href,
            'stories' => [$card],
            'stat_kind' => (string) ($card['stat_kind'] ?? ''),
        ];

        return true;
    };

    $primary = [
        [
            'id' => 'most_boosted',
            'title' => __('Most Boosted', 'default'),
            'kind' => 'boosted',
            'href' => '',
        ],
        [
            'id' => 'most_followed',
            'title' => __('Most Followed', 'default'),
            'kind' => 'explore',
            'sort' => 'most_followed',
            'field' => 'follow_count',
            'href' => add_query_arg('sort_by', 'most_followed', $explore_base),
        ],
        [
            'id' => 'highest_rated',
            'title' => __('Highest Rated', 'default'),
            'kind' => 'explore',
            'sort' => 'highest_rated',
            'field' => 'rating',
            'href' => add_query_arg('sort_by', 'highest_rated', $explore_base),
        ],
        [
            'id' => 'most_recommended',
            'title' => __('Most Recommended', 'default'),
            'kind' => 'recommend',
            'href' => home_url('/collections/most-recommended/'),
        ],
    ];

    $fallbacks = [
        [
            'id' => 'most_readers',
            'title' => __('Most Read', 'default'),
            'kind' => 'explore',
            'sort' => 'most_readers',
            'field' => 'readers',
            'href' => add_query_arg('sort_by', 'most_readers', $explore_base),
        ],
        [
            'id' => 'most_views',
            'title' => __('Most Views', 'default'),
            'kind' => 'explore',
            'sort' => 'most_views',
            'field' => 'views',
            'href' => add_query_arg('sort_by', 'most_views', $explore_base),
        ],
        [
            'id' => 'strongest_fandom',
            'title' => __('Strongest Fans', 'default'),
            'kind' => 'snapshot',
            'snapshot_key' => 'strongest_fandom_ids',
            'field' => 'fandom_score',
            'href' => home_url('/collections/strongest-fans/'),
        ],
        [
            'id' => 'momentum',
            'title' => __('Trending', 'default'),
            'kind' => 'explore',
            'sort' => 'momentum',
            'field' => 'momentum',
            'href' => add_query_arg('sort_by', 'momentum', $explore_base),
        ],
        [
            'id' => 'popularity',
            'title' => __('Popular', 'default'),
            'kind' => 'explore',
            'sort' => 'popularity',
            'field' => 'popularity',
            'href' => add_query_arg('sort_by', 'popularity', $explore_base),
        ],
    ];

    $fallback_i = 0;
    foreach ($primary as $slot) {
        if ($try($slot)) {
            continue;
        }
        while ($fallback_i < count($fallbacks)) {
            $fb = $fallbacks[$fallback_i++];
            if ($try($fb)) {
                break;
            }
        }
    }

  while (count($segments) < HW_COLLECTIONS_H3_LEADERS_TARGET && $fallback_i < count($fallbacks)) {
        $fb = $fallbacks[$fallback_i++];
        $try($fb);
    }

    if (!$segments) {
        return null;
    }

    return [
        'type' => 'leaders',
        'segments' => array_slice($segments, 0, HW_COLLECTIONS_H3_LEADERS_TARGET),
    ];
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
        'hw_explore_exclude_probes' => 1,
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
    ];

    $leaders_row = hw_collections_h3_build_leaders_row($snapshot, $explore_base);

    $raw_sections[] = $def('hidden_gems', __('Hidden Gems', 'default'), hw_collections_h3_hydrate($snapshot_ids('hidden_gem_ids')), home_url('/collections/hidden-gems/'));
    $raw_sections[] = $def('consistency', __('Consistently Updated', 'default'), hw_collections_h3_hydrate($snapshot_ids('consistently_updated_ids')), home_url('/collections/consistently-updated/'));
    $raw_sections[] = $def('strongest_fans', __('Strongest Fans', 'default'), hw_collections_h3_hydrate($snapshot_ids('strongest_fandom_ids')), home_url('/collections/strongest-fans/'));

    $sections = [];
    $leaders_inserted = false;
    foreach ($raw_sections as $sec) {
        $stories = $sec['stories'];
        $stories = array_values(array_filter($stories, static function ($row) {
            return (int) ($row['id'] ?? 0) > 0 && empty($row['is_dummy']);
        }));
        if (!$stories) {
            continue;
        }
        $sec['stories'] = $stories;
        if (count($stories) < HW_COLLECTIONS_H3_RAIL_MIN) {
            continue;
        }
        $sections[] = array_merge(['type' => 'rail'], $sec);
        if (!$leaders_inserted && $sec['id'] === 'critically_acclaimed' && $leaders_row) {
            $sections[] = $leaders_row;
            $leaders_inserted = true;
        }
    }
    if ($leaders_row && !$leaders_inserted) {
        $insert_at = null;
        foreach ($sections as $idx => $row) {
            if (($row['type'] ?? '') === 'rail' && ($row['id'] ?? '') === 'hidden_gems') {
                $insert_at = $idx;
                break;
            }
        }
        if ($insert_at !== null) {
            array_splice($sections, $insert_at, 0, [$leaders_row]);
        } else {
            $sections[] = $leaders_row;
        }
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