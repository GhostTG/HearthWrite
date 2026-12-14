<?php
/**
 * Studio demo catalog story — seeded meta for previewing populated analytics.
 * Never writes invented metrics into non-demo stories. Admin-only.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_DEMO_STORY_META')) {
    define('HW_DEMO_STORY_META', '_hw_is_demo_catalog');
}

if (!function_exists('hw_ad_demo_is_admin_preview')) {
    function hw_ad_demo_is_admin_preview() {
        return is_user_logged_in() && current_user_can('manage_options');
    }
}

if (!function_exists('hw_ad_demo_story_id_for_author')) {
    /**
     * @return int Story ID or 0.
     */
    function hw_ad_demo_story_id_for_author($author_id) {
        $author_id = absint($author_id);
        if ($author_id <= 0) {
            return 0;
        }
        $q = new WP_Query([
            'post_type' => 'story',
            'author' => $author_id,
            'post_status' => ['publish', 'draft', 'private'],
            'posts_per_page' => 1,
            'fields' => 'ids',
            'meta_key' => HW_DEMO_STORY_META,
            'meta_value' => '1',
            'no_found_rows' => true,
        ]);
        return !empty($q->posts[0]) ? (int) $q->posts[0] : 0;
    }
}

if (!function_exists('hw_ad_demo_is_demo_story')) {
    function hw_ad_demo_is_demo_story($story_id) {
        $story_id = absint($story_id);
        return $story_id > 0 && (string) get_post_meta($story_id, HW_DEMO_STORY_META, true) === '1';
    }
}

if (!function_exists('hw_ad_demo_seed_story_meta')) {
    /**
     * Populate story + chapter engagement meta for visual preview (demo story only).
     */
    function hw_ad_demo_seed_story_meta($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !hw_ad_demo_is_demo_story($story_id)) {
            return false;
        }
        $seed = 'hw_demo_catalog_' . $story_id;
        $f = static function ($key, $min, $max, $decimals = 0) use ($seed) {
            return function_exists('hw_ad_seeded_float')
                ? hw_ad_seeded_float($seed . '_' . $key, $min, $max, $decimals)
                : (int) round(($min + $max) / 2);
        };

        $meta = [
            'hw_story_unique_reader_count' => $f('readers', 1200, 2400),
            'hw_story_view_count' => $f('views', 18000, 32000),
            'follow_count' => $f('follows', 70, 120),
            'favorite_count' => $f('favs', 80, 140),
            'rating_count' => $f('rc', 40, 90),
            'rating_weighted' => $f('rw', 38, 46, 1) / 10,
            'hw_weighted_rating_overall' => $f('wro', 38, 46, 1) / 10,
            'hw_raw_rating_overall' => $f('rro', 40, 48, 1) / 10,
            'hw_rating_count' => $f('hrc', 40, 90),
            'hw_rating_confidence' => $f('conf', 55, 85, 2) / 100,
            'recommend_percent' => $f('rec', 62, 84, 1),
            'hw_story_completion_rate' => $f('comp', 28, 48, 2) / 100,
            'hw_avg_chapters_per_session' => $f('avgch', 28, 52, 1) / 10,
            'hw_retention_chapter_1_count' => $f('c1', 900, 1400),
            'hw_retention_chapter_2_count' => $f('c2', 700, 1100),
            'hw_retention_chapter_3_count' => $f('c3', 520, 900),
            'hw_retention_chapter_5_count' => $f('c5', 320, 620),
            'hw_retention_chapter_2_rate' => 0.82,
            'hw_retention_chapter_3_rate' => 0.71,
            'hw_retention_chapter_5_rate' => 0.54,
            'hw_retention_chapter_10_rate' => 0.31,
            'hw_return_7d_rate' => 0.41,
            'hw_story_bounce_rate' => 0.18,
            'hw_fan_strength_score' => $f('fs', 60, 78, 1),
            'hw_fan_loyalty_score' => $f('fl', 55, 72, 1),
            'hw_community_activity_score' => $f('ca', 48, 68, 1),
            'hw_community_engagement_score' => $f('ce', 50, 70, 1),
            'hw_fandom_score' => $f('fd', 52, 74, 1),
            'hw_momentum_base_score' => $f('mom', 62, 82, 1),
            'hw_story_completed_reader_count' => $f('done', 120, 260),
        ];
        foreach ($meta as $k => $v) {
            update_post_meta($story_id, $k, $v);
        }

        $breakdown = [
            'overall' => ['raw' => 4.2, 'weighted' => 4.1, 'count' => (int) $meta['hw_rating_count']],
            'story' => ['raw' => 4.3, 'weighted' => 4.2, 'count' => (int) $meta['hw_rating_count']],
            'characters' => ['raw' => 4.1, 'weighted' => 4.0, 'count' => (int) $meta['hw_rating_count']],
            'worldbuilding' => ['raw' => 4.5, 'weighted' => 4.4, 'count' => (int) $meta['hw_rating_count']],
            'writing' => ['raw' => 3.9, 'weighted' => 3.9, 'count' => (int) $meta['hw_rating_count']],
            'pacing' => ['raw' => 3.7, 'weighted' => 3.6, 'count' => (int) $meta['hw_rating_count']],
        ];
        update_post_meta($story_id, 'hw_rating_breakdown_json', wp_json_encode($breakdown));

        $chapters = get_posts([
            'post_type' => 'chapter',
            'post_status' => ['publish', 'draft', 'future'],
            'posts_per_page' => 20,
            'meta_query' => [['key' => 'story', 'value' => $story_id]],
            'orderby' => 'menu_order',
            'order' => 'ASC',
            'no_found_rows' => true,
        ]);
        foreach ($chapters as $i => $ch) {
            $cid = (int) $ch->ID;
            $n = $i + 1;
            update_post_meta($cid, 'chapter_number', $n);
            update_post_meta($cid, 'hw_chapter_like_count', max(4, (int) $f('like_' . $n, 12, 90)));
            update_post_meta($cid, 'hw_chapter_open_count', max(20, (int) $f('open_' . $n, 180, 900)));
            update_post_meta($cid, 'hw_chapter_completion_count', max(8, (int) $f('fin_' . $n, 60, 420)));
            update_post_meta($cid, 'hw_total_time_spent_seconds', max(600, (int) $f('sec_' . $n, 8000, 48000)));
        }

        return true;
    }
}

if (!function_exists('hw_ad_demo_ensure_catalog_story')) {
    /**
     * Create (or refresh) the author's demo catalog story + chapters.
     *
     * @return array{ok:bool,story_id:int,created:bool,message:string}
     */
    function hw_ad_demo_ensure_catalog_story($author_id) {
        $author_id = absint($author_id);
        if ($author_id <= 0 || !user_can($author_id, 'manage_options')) {
            return ['ok' => false, 'story_id' => 0, 'created' => false, 'message' => 'Admin only.'];
        }

        $existing = hw_ad_demo_story_id_for_author($author_id);
        $created = false;
        if ($existing <= 0) {
            $story_id = wp_insert_post([
                'post_type' => 'story',
                'post_status' => 'publish',
                'post_author' => $author_id,
                'post_title' => 'Emberlight Preview (Demo)',
                'post_content' => "A seeded demo serial for studio analytics and community layout previews.\n\nThis story's metrics are synthetic and marked as demo catalog data.",
                'post_excerpt' => 'Demo catalog story — populated charts without inventing live catalog stats.',
            ], true);
            if (is_wp_error($story_id) || !$story_id) {
                return ['ok' => false, 'story_id' => 0, 'created' => false, 'message' => 'Could not create demo story.'];
            }
            $story_id = (int) $story_id;
            update_post_meta($story_id, HW_DEMO_STORY_META, '1');
            update_post_meta($story_id, '_hw_demo_story', '1');
            $created = true;

            $chapter_titles = [
                'Ash on the Threshold',
                'The Quiet Hearth',
                'Letters in Ember Ink',
                'Night of the First Watch',
                'Sparks Along the Ridge',
                'The Binding Flame',
                'What the Crowd Remembers',
                'Return to Emberlight',
            ];
            foreach ($chapter_titles as $i => $title) {
                $cid = wp_insert_post([
                    'post_type' => 'chapter',
                    'post_status' => 'publish',
                    'post_author' => $author_id,
                    'post_title' => $title,
                    'post_content' => '<p>Demo chapter body for studio previews. Readers would continue the serial here.</p>',
                    'menu_order' => $i + 1,
                ], true);
                if (!is_wp_error($cid) && $cid) {
                    update_post_meta((int) $cid, 'story', $story_id);
                    update_post_meta((int) $cid, 'chapter_number', $i + 1);
                }
            }
        } else {
            $story_id = $existing;
        }

        hw_ad_demo_seed_story_meta($story_id);

        return [
            'ok' => true,
            'story_id' => $story_id,
            'created' => $created,
            'message' => $created ? 'Demo story created and seeded.' : 'Demo story refreshed with preview stats.',
        ];
    }
}

add_filter('hw_author_dashboard_demo_mode', static function ($on, $author_id, $args) {
    if ($on || !hw_ad_demo_is_admin_preview()) {
        return (bool) $on;
    }
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only admin preview query params.
    if (isset($_GET['hw_demo']) && sanitize_text_field((string) wp_unslash($_GET['hw_demo'])) === '1') {
        return true;
    }
    $story_id = 0;
    if (!empty($args['story_id'])) {
        $story_id = absint($args['story_id']);
    } elseif (isset($_GET['hw_story'])) {
        $story_id = absint(wp_unslash($_GET['hw_story']));
    }
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    if ($story_id > 0 && hw_ad_demo_is_demo_story($story_id)) {
        return true;
    }
    return false;
}, 10, 3);

add_action('init', static function () {
    if (!hw_ad_demo_is_admin_preview()) {
        return;
    }
    if (!isset($_GET['hw_seed_demo']) || sanitize_text_field((string) wp_unslash($_GET['hw_seed_demo'])) !== '1') {
        return;
    }
    if (!function_exists('hw_author_dashboard_is_studio_page') || !hw_author_dashboard_is_studio_page()) {
        return;
    }
    if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'hw_seed_demo')) {
        return;
    }
    $result = hw_ad_demo_ensure_catalog_story(get_current_user_id());
    $redirect = function_exists('hw_author_dashboard_panel_url')
        ? hw_author_dashboard_panel_url('analytics', [
            'hw_story' => (int) ($result['story_id'] ?? 0),
            'hw_demo' => '1',
            'hw_demo_seeded' => $result['ok'] ? '1' : '0',
        ])
        : home_url('/studio/');
    wp_safe_redirect($redirect);
    exit;
}, 20);
