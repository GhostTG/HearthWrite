<?php
/**
 * Collections H3 (9c) payload — switchable live Hero boards, Genre spotlight,
 * Strongest Fans (Fan Score) + trimmed curated rails. Snapshot + Explore sorts;
 * zero invented stats, zero singular LeadersRow cards.
 * Loaded after HearthWriteCollectionsReact.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

const HW_COLLECTIONS_H3_RAIL_MIN = 4;
const HW_COLLECTIONS_H3_RAIL_MAX = 20;
const HW_COLLECTIONS_H3_HERO_MAX = 7;
const HW_COLLECTIONS_H3_TRENDING_MAX = 8;

/**
 * Same probe / LOCAL TEST exclusions as Home O3 lists (no data deletion).
 * Self-contained so collections still filter when Home O3 helpers are not loaded.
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
    if (function_exists('hw_hero_meta')) {
        return max(0.0, (float) hw_hero_meta($story_id, $meta_key, 0));
    }
    return max(0.0, (float) get_post_meta($story_id, $meta_key, true));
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
    unset($card['cloth']);
    $card['recommend_percent'] = max(0, (float) get_post_meta($story_id, 'recommend_percent', true));
    $card['follow_count'] = function_exists('hw_story_public_follow_count')
        ? max(0, (int) hw_story_public_follow_count($story_id))
        : max(0, (int) get_post_meta($story_id, 'follow_count', true));
    $rating_weighted = (float) get_post_meta($story_id, 'rating_weighted', true);
    if ($rating_weighted > 0) {
        $card['rating'] = max((float) ($card['rating'] ?? 0), $rating_weighted);
    }
    $fandom_score = hw_collections_h3_leader_metric($story_id, 'hw_fandom_score');
    if ($fandom_score > 0) {
        $card['fandom_score'] = round($fandom_score, 1);
    }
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
 * Hydrate Trending ids with Explore fallback when snapshot has fewer than $limit real stories.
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
 * Most boosted stories hydrated with real ember counts.
 *
 * @return list<array<string,mixed>>
 */
function hw_collections_h3_boosted_stories(int $limit = HW_COLLECTIONS_H3_HERO_MAX) {
    if (!function_exists('hw_home_r14_most_boosted')) {
        return [];
    }
    $rows = [];
    foreach (hw_home_r14_most_boosted(max($limit * 2, 12)) as $row) {
        $story = is_array($row['story'] ?? null) ? $row['story'] : null;
        $id = $story ? absint($story['id'] ?? 0) : 0;
        if ($id <= 0) {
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
        $rows[] = $card;
        if (count($rows) >= $limit) {
            break;
        }
    }
    return $rows;
}

/**
 * Strongest Fans (Fan Score) stories from snapshot or real hw_fandom_score meta fallback.
 *
 * @param array<string,mixed> $snapshot
 * @return list<array<string,mixed>>
 */
function hw_collections_h3_strongest_fans_stories(array $snapshot, int $limit = HW_COLLECTIONS_H3_RAIL_MAX) {
    $ids = !empty($snapshot['strongest_fandom_ids']) && is_array($snapshot['strongest_fandom_ids'])
        ? array_values(array_filter(array_map('absint', $snapshot['strongest_fandom_ids'])))
        : [];
    if (!$ids) {
        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => $limit * 2,
            'fields' => 'ids',
            'no_found_rows' => true,
            'meta_key' => 'hw_fandom_score',
            'orderby' => 'meta_value_num',
            'order' => 'DESC',
            'hw_explore_exclude_probes' => 1,
            'meta_query' => [
                [
                    'key' => 'hw_fandom_score',
                    'value' => 0,
                    'compare' => '>',
                    'type' => 'DECIMAL',
                ],
            ],
        ]);
        $ids = array_values(array_filter(array_map('absint', (array) ($q->posts ?? []))));
    }
    $rows = hw_collections_h3_hydrate($ids, $limit);
    foreach ($rows as $i => $row) {
        $score = (float) ($row['fandom_score'] ?? 0);
        if ($score > 0) {
            $rows[$i]['stat'] = $score;
            $rows[$i]['stat_kind'] = 'fandom_score';
        }
    }
    return $rows;
}

/**
 * @param array<string,mixed> $snapshot
 * @param bool                $preview_fill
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

    $snapshot_ids = static function ($key, $limit = HW_COLLECTIONS_H3_RAIL_MAX) use ($snapshot) {
        if (empty($snapshot[$key]) || !is_array($snapshot[$key])) {
            return [];
        }
        return array_slice(array_values(array_filter(array_map('absint', $snapshot[$key]))), 0, $limit);
    };

    $stat_line_stories = static function ($sort, $field, $limit = HW_COLLECTIONS_H3_HERO_MAX) {
        $ids = hw_collections_h3_ids_explore_sort($sort, max($limit * 2, 12));
        $rows = hw_collections_h3_hydrate($ids, max($limit * 2, 12));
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
        $filtered = array_values(array_filter($rows, static function ($row) use ($field) {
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
        return array_slice($filtered, 0, $limit);
    };

    $popular_rows = hw_collections_h3_hydrate($snapshot_ids('popular_ids'), HW_COLLECTIONS_H3_RAIL_MAX);
    if (!$popular_rows) {
        $popular_rows = hw_collections_h3_hydrate(hw_collections_h3_ids_explore_sort('popularity', 12), 12);
    }
    $strongest_fans_rows = hw_collections_h3_strongest_fans_stories($snapshot, HW_COLLECTIONS_H3_RAIL_MAX);
    $most_boosted_rows = hw_collections_h3_boosted_stories(12);
    $bingeable_rows = hw_collections_h3_hydrate($snapshot_ids('bingeable_ids'), HW_COLLECTIONS_H3_RAIL_MAX);
    $critically_acclaimed_rows = hw_collections_h3_hydrate($snapshot_ids('critically_acclaimed_ids'), HW_COLLECTIONS_H3_RAIL_MAX);
    $hidden_gems_rows = hw_collections_h3_hydrate($snapshot_ids('hidden_gem_ids'), HW_COLLECTIONS_H3_RAIL_MAX);
    $consistency_rows = hw_collections_h3_hydrate($snapshot_ids('consistently_updated_ids'), HW_COLLECTIONS_H3_RAIL_MAX);
    $completed_rows = hw_collections_h3_hydrate(hw_collections_h3_ids_explore_sort('completed', HW_COLLECTIONS_H3_RAIL_MAX), HW_COLLECTIONS_H3_RAIL_MAX);
    $breakout_rows = hw_collections_h3_hydrate(hw_collections_h3_ids_explore_sort('breakout', HW_COLLECTIONS_H3_RAIL_MAX), HW_COLLECTIONS_H3_RAIL_MAX);
    $most_shelved_rows = hw_collections_h3_hydrate(hw_collections_h3_ids_explore_sort('most_shelved', HW_COLLECTIONS_H3_RAIL_MAX), HW_COLLECTIONS_H3_RAIL_MAX);
    $weekend_reads_rows = hw_collections_h3_hydrate(hw_collections_h3_ids_explore_sort('weekend_reads', HW_COLLECTIONS_H3_RAIL_MAX), HW_COLLECTIONS_H3_RAIL_MAX);

    $attach_score = static function (array $rows, string $stat_kind, string $meta_key): array {
        foreach ($rows as $i => $row) {
            $sid = absint($row['id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            $val = hw_collections_h3_leader_metric($sid, $meta_key);
            if ($val > 0) {
                $rows[$i]['stat'] = round($val, 1);
                $rows[$i]['stat_kind'] = $stat_kind;
            }
        }
        return $rows;
    };
    $bingeable_rows = $attach_score($bingeable_rows, 'bingeability_score', 'hw_bingeability_score');
    $hidden_gems_rows = $attach_score($hidden_gems_rows, 'hidden_gem_score', 'hw_hidden_gem_score');
    $consistency_rows = $attach_score($consistency_rows, 'consistency_score', 'hw_consistency_score');
    $breakout_rows = $attach_score($breakout_rows, 'momentum_score', 'hw_momentum_score');
    $most_shelved_rows = $attach_score($most_shelved_rows, 'shelved_count', 'want_to_read_count');

    $clean_rows = static function (array $rows): array {
        return array_values(array_filter($rows, static function ($row) {
            return (int) ($row['id'] ?? 0) > 0 && empty($row['is_dummy']);
        }));
    };

    // Switchable Hero boards (Popular is the default active board; redundant Highest Rated & Most Followed removed).
    $board_defs = [
        ['id' => 'popular', 'title' => __('Popular', 'default'), 'href' => home_url('/collections/most-popular/'), 'stat_kind' => '', 'rows' => $popular_rows],
        ['id' => 'breakout', 'title' => __('Breakout', 'default'), 'href' => add_query_arg('lane', 'breakout', $explore_base), 'stat_kind' => 'momentum_score', 'rows' => $breakout_rows],
        ['id' => 'completed', 'title' => __('Completed', 'default'), 'href' => add_query_arg('lane', 'completed', $explore_base), 'stat_kind' => '', 'rows' => $completed_rows],
        ['id' => 'strongest_fans', 'title' => __('Strongest Fans', 'default'), 'href' => home_url('/collections/strongest-fans/'), 'stat_kind' => 'fandom_score', 'rows' => $strongest_fans_rows],
        ['id' => 'most_boosted', 'title' => __('Most Boosted', 'default'), 'href' => '', 'stat_kind' => 'embers', 'rows' => $most_boosted_rows],
        ['id' => 'bingeable', 'title' => __('Bingeable', 'default'), 'href' => home_url('/collections/bingeable/'), 'stat_kind' => 'bingeability_score', 'rows' => $bingeable_rows],
        ['id' => 'critically_acclaimed', 'title' => __('Critically Acclaimed', 'default'), 'href' => home_url('/collections/critically-acclaimed/'), 'stat_kind' => '', 'rows' => $critically_acclaimed_rows],
        ['id' => 'hidden_gems', 'title' => __('Hidden Gems', 'default'), 'href' => home_url('/collections/hidden-gems/'), 'stat_kind' => 'hidden_gem_score', 'rows' => $hidden_gems_rows],
        ['id' => 'consistency', 'title' => __('Consistently Updated', 'default'), 'href' => home_url('/collections/consistently-updated/'), 'stat_kind' => 'consistency_score', 'rows' => $consistency_rows],
        ['id' => 'most_shelved', 'title' => __('Most Shelved', 'default'), 'href' => add_query_arg('lane', 'most_shelved', $explore_base), 'stat_kind' => 'shelved_count', 'rows' => $most_shelved_rows],
    ];

    $hero_boards = [];
    foreach ($board_defs as $b) {
        $stories = $clean_rows($b['rows']);
        if (!$stories) {
            continue;
        }
        $hero_boards[] = [
            'id' => $b['id'],
            'title' => $b['title'],
            'href' => $b['href'],
            'count' => count($stories),
            'stat_kind' => $b['stat_kind'],
            'stories' => array_slice($stories, 0, HW_COLLECTIONS_H3_HERO_MAX),
        ];
    }

    $fresh_ink_rows = [];
    if (function_exists('hw_fresh_ink_story_ids')) {
        foreach (hw_fresh_ink_story_ids(HW_COLLECTIONS_H3_RAIL_MAX, false) as $fi_id) {
            $fi_card = hw_collections_h3_enrich_card($fi_id);
            if ($fi_card && !hw_collections_h3_skip_card($fi_card, $fi_id)) {
                $fresh_ink_rows[] = $fi_card;
            }
        }
    }

    // Trimmed curated shelf rails below Genre Spotlight (no LeadersRow, no duplicate Most Views/Readers/Popular).
    $rail_defs = [
        ['id' => 'strongest_fans', 'title' => __('Strongest Fans', 'default'), 'href' => home_url('/collections/strongest-fans/'), 'stat_kind' => 'fandom_score', 'rows' => $strongest_fans_rows],
        ['id' => 'fresh_ink', 'title' => __('Fresh Ink', 'default'), 'href' => add_query_arg('lane', 'fresh_ink', $explore_base), 'stat_kind' => '', 'rows' => $fresh_ink_rows],
        ['id' => 'completed', 'title' => __('Completed', 'default'), 'href' => add_query_arg('lane', 'completed', $explore_base), 'stat_kind' => '', 'rows' => $completed_rows],
        ['id' => 'hidden_gems', 'title' => __('Hidden Gems', 'default'), 'href' => home_url('/collections/hidden-gems/'), 'stat_kind' => 'hidden_gem_score', 'rows' => $hidden_gems_rows],
        ['id' => 'critically_acclaimed', 'title' => __('Critically Acclaimed', 'default'), 'href' => home_url('/collections/critically-acclaimed/'), 'stat_kind' => '', 'rows' => $critically_acclaimed_rows],
        ['id' => 'bingeable', 'title' => __('Bingeable', 'default'), 'href' => home_url('/collections/bingeable/'), 'stat_kind' => 'bingeability_score', 'rows' => $bingeable_rows],
        ['id' => 'consistency', 'title' => __('Consistently Updated', 'default'), 'href' => home_url('/collections/consistently-updated/'), 'stat_kind' => 'consistency_score', 'rows' => $consistency_rows],
        ['id' => 'weekend_reads', 'title' => __('Weekend Reads', 'default'), 'href' => add_query_arg('lane', 'weekend_reads', $explore_base), 'stat_kind' => '', 'rows' => $weekend_reads_rows],
    ];

    $sections = [];
    foreach ($rail_defs as $sec) {
        $stories = $clean_rows($sec['rows']);
        if (count($stories) < HW_COLLECTIONS_H3_RAIL_MIN) {
            continue;
        }
        $sections[] = [
            'type' => 'rail',
            'id' => $sec['id'],
            'title' => $sec['title'],
            'href' => $sec['href'],
            'stat_kind' => $sec['stat_kind'],
            'stories' => $stories,
        ];
    }

    if ($preview_fill && function_exists('hw_collections_react_pad_cards')) {
        /* H3 does not pad rails with dummies — sections with no real stories stay hidden. */
    }

    $genre_spotlight = function_exists('hw_collections_react_build_genre_spotlight')
        ? hw_collections_react_build_genre_spotlight($snapshot, HW_COLLECTIONS_H3_RAIL_MAX, false)
        : null;

    return [
        'layout' => '9c',
        'hero_boards' => $hero_boards,
        'trending' => $trending,
        'trending_href' => home_url('/collections/trending/'),
        'sections' => $sections,
        'genre_spotlight' => $genre_spotlight,
        'genres_url' => home_url('/genres/'),
    ];
}