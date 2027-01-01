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
 * Batch-prime story posts, postmeta, taxonomies, cover attachments, and authors
 * so Collections hydration avoids N+1 queries across rails and Genre Spotlight.
 *
 * @param list<int> $ids
 * @return void
 */
function hw_collections_h3_prime_stories(array $ids): void {
    static $primed = [];
    $todo = [];
    foreach ($ids as $id) {
        $sid = absint($id);
        if ($sid > 0 && !isset($primed[$sid])) {
            $todo[$sid] = $sid;
        }
    }
    if (empty($todo)) {
        return;
    }
    $todo_list = array_values($todo);
    foreach ($todo_list as $sid) {
        $primed[$sid] = true;
    }
    if (function_exists('hw_discovery_prime_story_caches')) {
        hw_discovery_prime_story_caches($todo_list, 'story');
    } else {
        if (function_exists('_prime_post_caches')) {
            _prime_post_caches($todo_list, true, true);
        }
        if (function_exists('update_meta_cache')) {
            update_meta_cache('post', $todo_list);
        }
        if (function_exists('update_object_term_cache')) {
            update_object_term_cache($todo_list, 'story');
        }
        $thumb_ids = [];
        foreach ($todo_list as $sid) {
            $tid = absint(get_post_meta($sid, '_thumbnail_id', true));
            if ($tid > 0) {
                $thumb_ids[$tid] = $tid;
            }
        }
        if (!empty($thumb_ids)) {
            $thumb_list = array_values($thumb_ids);
            if (function_exists('_prime_post_caches')) {
                _prime_post_caches($thumb_list, false, true);
            }
            if (function_exists('update_meta_cache')) {
                update_meta_cache('post', $thumb_list);
            }
        }
    }
    // Ensure authors of all primed stories are bulk-cached as well.
    $author_ids = [];
    foreach ($todo_list as $sid) {
        $p = get_post($sid);
        if ($p instanceof WP_Post && (int) $p->post_author > 0) {
            $aid = (int) $p->post_author;
            $author_ids[$aid] = $aid;
        }
    }
    if (!empty($author_ids)) {
        $alist = array_values($author_ids);
        if (function_exists('cache_users')) {
            cache_users($alist);
        }
        if (function_exists('update_meta_cache')) {
            update_meta_cache('user', $alist);
        }
    }
}

/**
 * @return array<string,mixed>|null
 */
function hw_collections_h3_enrich_card(int $story_id): ?array {
    static $card_cache = [];
    $story_id = absint($story_id);
    if ($story_id <= 0 || !function_exists('hw_home_get_story_card_data')) {
        return null;
    }
    if (array_key_exists($story_id, $card_cache)) {
        return $card_cache[$story_id];
    }
    $card = hw_home_get_story_card_data($story_id);
    if (!is_array($card)) {
        $card_cache[$story_id] = null;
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
    $card_cache[$story_id] = $card;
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
        hw_collections_h3_prime_stories($ids);
    }
    $atlas_map = ($ids && function_exists('hw_stories_with_reader_atlas'))
        ? (array) hw_stories_with_reader_atlas($ids)
        : [];
    $rows = [];
    foreach ($ids as $id) {
        $row = hw_collections_h3_enrich_card($id);
        if (!$row || hw_collections_h3_skip_card($row, $id)) {
            continue;
        }
        if (!empty($atlas_map[$id])) {
            $row['has_atlas'] = true;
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
        hw_collections_h3_prime_stories($ids);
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
        if ($more) {
            hw_collections_h3_prime_stories($more);
        }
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
    $boosted_raw = hw_home_r14_most_boosted(max($limit * 2, 12));
    $boosted_ids = [];
    foreach ($boosted_raw as $row) {
        $story = is_array($row['story'] ?? null) ? $row['story'] : null;
        $id = $story ? absint($story['id'] ?? 0) : 0;
        if ($id > 0) {
            $boosted_ids[] = $id;
        }
    }
    if ($boosted_ids) {
        hw_collections_h3_prime_stories($boosted_ids);
    }
    $rows = [];
    foreach ($boosted_raw as $row) {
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
    $snapshot_ids = static function ($key, $limit = HW_COLLECTIONS_H3_RAIL_MAX) use ($snapshot) {
        if (empty($snapshot[$key]) || !is_array($snapshot[$key])) {
            return [];
        }
        return array_slice(array_values(array_filter(array_map('absint', $snapshot[$key]))), 0, $limit);
    };

    // Collect and batch-prime all candidate story IDs across snapshot rails, explore lanes,
    // Fresh Ink, and Genre Spotlight up front to eliminate per-shelf N+1 queries.
    $popular_ids = $snapshot_ids('popular_ids');
    if (!$popular_ids) {
        $popular_ids = hw_collections_h3_ids_explore_sort('popularity', 12);
    }
    $bingeable_ids = $snapshot_ids('bingeable_ids');
    $acclaim_ids = $snapshot_ids('critically_acclaimed_ids');
    $hidden_gem_ids = $snapshot_ids('hidden_gem_ids');
    $consistency_ids = $snapshot_ids('consistently_updated_ids');
    $completed_ids = hw_collections_h3_ids_explore_sort('completed', HW_COLLECTIONS_H3_RAIL_MAX);
    $breakout_ids = hw_collections_h3_ids_explore_sort('breakout', HW_COLLECTIONS_H3_RAIL_MAX);
    $most_shelved_ids = hw_collections_h3_ids_explore_sort('most_shelved', HW_COLLECTIONS_H3_RAIL_MAX);
    $weekend_reads_ids = hw_collections_h3_ids_explore_sort('weekend_reads', HW_COLLECTIONS_H3_RAIL_MAX);
    $fresh_ink_ids = function_exists('hw_fresh_ink_story_ids')
        ? array_values(array_filter(array_map('absint', (array) hw_fresh_ink_story_ids(HW_COLLECTIONS_H3_RAIL_MAX, false))))
        : [];
    $genre_prime_ids = [];
    if (!empty($snapshot['genre_spotlight']['genres']) && is_array($snapshot['genre_spotlight']['genres'])) {
        foreach ($snapshot['genre_spotlight']['genres'] as $g_ids) {
            if (is_array($g_ids)) {
                foreach (array_slice($g_ids, 0, HW_COLLECTIONS_H3_RAIL_MAX) as $gid) {
                    $gid = absint($gid);
                    if ($gid > 0) {
                        $genre_prime_ids[] = $gid;
                    }
                }
            }
        }
    }
    hw_collections_h3_prime_stories(array_merge(
        $trending_ids,
        $popular_ids,
        $snapshot_ids('strongest_fandom_ids'),
        $bingeable_ids,
        $acclaim_ids,
        $hidden_gem_ids,
        $consistency_ids,
        $completed_ids,
        $breakout_ids,
        $most_shelved_ids,
        $weekend_reads_ids,
        $fresh_ink_ids,
        $genre_prime_ids
    ));

    $trending = hw_collections_h3_hydrate_trending($trending_ids, HW_COLLECTIONS_H3_TRENDING_MAX);

    $popular_rows = hw_collections_h3_hydrate($popular_ids, HW_COLLECTIONS_H3_RAIL_MAX);
    $strongest_fans_rows = hw_collections_h3_strongest_fans_stories($snapshot, HW_COLLECTIONS_H3_RAIL_MAX);
    $most_boosted_rows = hw_collections_h3_boosted_stories(12);
    $bingeable_rows = hw_collections_h3_hydrate($bingeable_ids, HW_COLLECTIONS_H3_RAIL_MAX);
    $critically_acclaimed_rows = hw_collections_h3_hydrate($acclaim_ids, HW_COLLECTIONS_H3_RAIL_MAX);
    $hidden_gems_rows = hw_collections_h3_hydrate($hidden_gem_ids, HW_COLLECTIONS_H3_RAIL_MAX);
    $consistency_rows = hw_collections_h3_hydrate($consistency_ids, HW_COLLECTIONS_H3_RAIL_MAX);
    $completed_rows = hw_collections_h3_hydrate($completed_ids, HW_COLLECTIONS_H3_RAIL_MAX);
    $breakout_rows = hw_collections_h3_hydrate($breakout_ids, HW_COLLECTIONS_H3_RAIL_MAX);
    $most_shelved_rows = hw_collections_h3_hydrate($most_shelved_ids, HW_COLLECTIONS_H3_RAIL_MAX);
    $weekend_reads_rows = hw_collections_h3_hydrate($weekend_reads_ids, HW_COLLECTIONS_H3_RAIL_MAX);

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
    foreach ($fresh_ink_ids as $fi_id) {
        $fi_card = hw_collections_h3_enrich_card($fi_id);
        if ($fi_card && !hw_collections_h3_skip_card($fi_card, $fi_id)) {
            $fresh_ink_rows[] = $fi_card;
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

/**
 * Cached public collections catalog base (shared across anonymous & logged-in requests).
 *
 * @param bool|null $cache_hit Output flag indicating transient cache hit.
 * @return array<string,mixed>
 */
if (!function_exists('hw_collections_get_public_catalog_cached')) {
    function hw_collections_get_public_catalog_cached(&$cache_hit = null): array {
        $cache_hit = false;
        $ver = function_exists('hw_discovery_guest_cache_version')
            ? hw_discovery_guest_cache_version()
            : max(1, (int) get_option('hw_discovery_guest_cache_ver', 1));
        $react_enabled = function_exists('hw_collections_react_enabled') && hw_collections_react_enabled();
        $preview_allowed_guess = function_exists('hw_home_preview_fill_allowed')
            ? (bool) hw_home_preview_fill_allowed([])
            : false;
        $cache_key = 'hw_collections_pub_v' . $ver . '_r' . ($react_enabled ? '1' : '0') . '_p' . ($preview_allowed_guess ? '1' : '0');

        $bypass = (function_exists('is_preview') && is_preview())
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only cache-bypass flag.
            || !empty($_GET['nocache']);

        if (!$bypass) {
            $cached = get_transient($cache_key);
            if (is_array($cached) && isset($cached['h3'], $cached['flags'])) {
                $cache_hit = true;
                return $cached;
            }
        }

        $snapshot = function_exists('hw_collections_get_snapshot') ? hw_collections_get_snapshot() : [];
        if (!is_array($snapshot)) {
            $snapshot = [];
        }
        $preview_fill = function_exists('hw_home_preview_fill_allowed')
            ? (bool) hw_home_preview_fill_allowed($snapshot)
            : false;

        $generated_at = isset($snapshot['generated_at']) ? (string) $snapshot['generated_at'] : '';
        if ($generated_at === '' && !empty($snapshot['built_at'])) {
            $generated_at = (string) $snapshot['built_at'];
        }

        $h3 = hw_collections_build_h3_payload($snapshot, $preview_fill);
        $public_rec_lists = function_exists('hw_list_public_rec_lists') ? hw_list_public_rec_lists(8) : [];

        $base = [
            'h3' => $h3,
            'public_rec_lists' => $public_rec_lists,
            'genre_spotlight' => $h3['genre_spotlight'] ?? null,
            'flags' => [
                'react_enabled' => $react_enabled,
                'generated_at' => $generated_at,
                'preview_fill' => $preview_fill,
                'layout' => 'h3_9c',
            ],
        ];

        if (!$bypass && $preview_fill === $preview_allowed_guess) {
            set_transient($cache_key, $base, 2 * MINUTE_IN_SECONDS);
        }

        return $base;
    }
}