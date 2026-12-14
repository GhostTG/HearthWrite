<?php
/**
 * Shared chapter row helpers for story sync, explore, and homepage.
 * Loaded by HearthWriteCoreSystems.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Latest published chapter for homepage “Latest Updates” row (cover uses story thumbnail, not this).
 */

function hw_home_get_latest_published_chapter_row($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) return null;
    $build = static function (WP_Post $ch) {
        $title = (string) get_the_title($ch);
        $menu_order = (int) $ch->menu_order;
        $display = $title;
        if ($menu_order > 0 && stripos($title, 'chapter') === false) {
            $display = sprintf(/* translators: 1: chapter number, 2: chapter title */ __('Chapter %1$d: %2$s', 'default'), $menu_order, $title);
        }
        return [
            'id' => (int) $ch->ID,
            'title' => $title,
            'display' => $display,
            'url' => (string) get_permalink($ch),
            // Latest-updates stamp reads chapter post_date_gmt. No separate publication-year column exists.
            'ts' => (int) get_post_time('U', true, $ch),
            'menu_order' => $menu_order,
        ];
    };
    $lid = (int) get_post_meta($story_id, 'hw_latest_chapter_id', true);
    if ($lid > 0) {
        $ch = get_post($lid);
        if ($ch instanceof WP_Post && $ch->post_type === 'chapter' && $ch->post_status === 'publish') {
            return $build($ch);
        }
    }
    $base = [
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'orderby' => 'date',
        'order' => 'DESC',
        'no_found_rows' => true,
        'ignore_sticky_posts' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ];
    $q = new WP_Query(array_merge($base, ['post_parent' => $story_id]));
    if (!empty($q->posts[0]) && ($q->posts[0] instanceof WP_Post)) {
        $row = $build($q->posts[0]);
        update_post_meta($story_id, 'hw_latest_chapter_id', (int) $row['id']);
        return $row;
    }
    $q2 = new WP_Query(array_merge($base, [
        'post_parent' => 0,
        'meta_query' => [
            'relation' => 'OR',
            ['key' => 'story', 'value' => $story_id, 'compare' => '='],
            ['key' => 'chapter_story', 'value' => $story_id, 'compare' => '='],
            ['key' => 'story_id', 'value' => $story_id, 'compare' => '='],
            ['key' => 'interaction_story', 'value' => $story_id, 'compare' => '='],
        ],
    ]));
    if (empty($q2->posts[0]) || !($q2->posts[0] instanceof WP_Post)) return null;
    $row = $build($q2->posts[0]);
    update_post_meta($story_id, 'hw_latest_chapter_id', (int) $row['id']);
    return $row;
}

function hw_home_get_first_published_chapter_row($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) return null;
    $from_post = static function (WP_Post $ch) {
        return [
            'id' => (int) $ch->ID,
            'title' => (string) get_the_title($ch),
            'url' => (string) get_permalink($ch),
            'ts' => (int) get_post_time('U', true, $ch),
        ];
    };
    $fid = (int) get_post_meta($story_id, 'hw_first_chapter_id', true);
    if ($fid > 0) {
        $ch = get_post($fid);
        if ($ch instanceof WP_Post && $ch->post_type === 'chapter' && $ch->post_status === 'publish') {
            return $from_post($ch);
        }
    }
    $base = [
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'orderby' => 'menu_order date',
        'order' => 'ASC',
        'no_found_rows' => true,
        'ignore_sticky_posts' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ];
    $q = new WP_Query(array_merge($base, ['post_parent' => $story_id]));
    if (!empty($q->posts[0]) && ($q->posts[0] instanceof WP_Post)) {
        $ch = $q->posts[0];
        $row = [
            'id' => (int) $ch->ID,
            'title' => (string) get_the_title($ch),
            'url' => (string) get_permalink($ch),
            'ts' => (int) get_post_time('U', true, $ch),
        ];
        update_post_meta($story_id, 'hw_first_chapter_id', (int) $row['id']);
        return $row;
    }
    $q2 = new WP_Query(array_merge($base, [
        'post_parent' => 0,
        'meta_query' => [
            'relation' => 'OR',
            ['key' => 'story', 'value' => $story_id, 'compare' => '='],
            ['key' => 'chapter_story', 'value' => $story_id, 'compare' => '='],
            ['key' => 'story_id', 'value' => $story_id, 'compare' => '='],
            ['key' => 'interaction_story', 'value' => $story_id, 'compare' => '='],
        ],
    ]));
    if (empty($q2->posts[0]) || !($q2->posts[0] instanceof WP_Post)) return null;
    $ch = $q2->posts[0];
    $row = [
        'id' => (int) $ch->ID,
        'title' => (string) get_the_title($ch),
        'url' => (string) get_permalink($ch),
        'ts' => (int) get_post_time('U', true, $ch),
    ];
    update_post_meta($story_id, 'hw_first_chapter_id', (int) $row['id']);
    return $row;
}

if (!function_exists('hw_new_noteworthy_shelf_max_age_days')) {
    /**
     * Max publish age (days) for New & Noteworthy shelves / Explore lane.
     * Matches Collections primary snapshot gate in hw_collections_build_snapshot_v1().
     */
    function hw_new_noteworthy_shelf_max_age_days(): int {
        return (int) apply_filters('hw_new_noteworthy_shelf_max_age_days', 90);
    }
}

if (!function_exists('hw_explore_apply_new_noteworthy_age_gate')) {
    /**
     * Apply the shared New & Noteworthy publish-age date_query to Explore WP_Query args.
     *
     * @param array<string,mixed> $args
     */
    function hw_explore_apply_new_noteworthy_age_gate(array &$args): void {
        $max_age = (int) hw_new_noteworthy_shelf_max_age_days();
        if ($max_age <= 0) {
            return;
        }
        $args['date_query'] = [
            [
                'after' => gmdate('Y-m-d H:i:s', time() - ($max_age * DAY_IN_SECONDS)),
                'inclusive' => true,
                'column' => 'post_date',
            ],
        ];
    }
}
