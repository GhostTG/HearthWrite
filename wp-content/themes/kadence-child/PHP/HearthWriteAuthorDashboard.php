<?php
/**
 * Hearthwrite Author Dashboard â€” /studio/ shell (V1 layout).
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   ROUTE / PAGE DETECTION
============================================================ */

if (!function_exists('hw_author_dashboard_is_studio_page')) {
    function hw_author_dashboard_is_studio_page() {
        if (is_admin()) {
            return false;
        }
        if (function_exists('hw_collections_is_bleed_page')) {
            /* no-op â€” avoid coupling */
        }
        if (!is_page()) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        if (has_shortcode((string) $post->post_content, 'hearthwrite_author_dashboard')) {
            return true;
        }
        return $post->post_name === 'studio';
    }
}

if (!function_exists('hw_author_dashboard_body_class')) {
    function hw_author_dashboard_body_class($classes) {
        if (hw_author_dashboard_is_studio_page()) {
            $classes[] = 'hw-author-dashboard-page';
        }
        return $classes;
    }
}
add_filter('body_class', 'hw_author_dashboard_body_class');

/* ============================================================
   ACCESS CONTROL
============================================================ */

if (!function_exists('hw_author_dashboard_guard')) {
    /**
     * @return true|WP_Error True when access allowed; WP_Error when blocked (redirect handled).
     */
    function hw_author_dashboard_guard() {
        if (!is_user_logged_in()) {
            $login = function_exists('hw_get_page_url_by_path')
                ? hw_get_page_url_by_path('login', '/login/')
                : wp_login_url(hw_author_dashboard_current_url());
            wp_safe_redirect($login);
            exit;
        }
        if (!function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            $onboarding = function_exists('hw_get_page_url_by_path')
                ? hw_get_page_url_by_path('creator-onboarding', '/creator-onboarding/')
                : home_url('/creator-onboarding/');
            wp_safe_redirect($onboarding);
            exit;
        }
        return true;
    }
}

if (!function_exists('hw_author_dashboard_current_url')) {
    function hw_author_dashboard_current_url() {
        $request = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/studio/';
        return home_url($request);
    }
}

add_action('template_redirect', static function () {
    if (!hw_author_dashboard_is_studio_page()) {
        return;
    }
    hw_author_dashboard_guard();
}, 5);

/* ============================================================
   DATA HELPERS
============================================================ */

if (!function_exists('hw_author_dashboard_format_number')) {
    function hw_author_dashboard_format_number($value) {
        return number_format_i18n(max(0, (int) $value));
    }
}

if (!function_exists('hw_author_dashboard_get_author_story_ids')) {
    /**
     * @return int[]
     */
    function hw_author_dashboard_get_author_story_ids($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        $ids = get_posts([
            'post_type' => 'story',
            'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
            'author' => $user_id,
            'posts_per_page' => -1,
            'fields' => 'ids',
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);
        return array_values(array_filter(array_map('absint', (array) $ids)));
    }
}

if (!function_exists('hw_author_dashboard_story_chapter_count')) {
    function hw_author_dashboard_story_chapter_count($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return 0;
        }
        $q = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => false,
            'meta_query' => [
                [
                    'key' => 'story',
                    'value' => $story_id,
                    'compare' => '=',
                ],
            ],
        ]);
        $count = (int) $q->found_posts;
        wp_reset_postdata();
        return $count;
    }
}

if (!function_exists('hw_author_dashboard_get_author_content_post_ids')) {
    /**
     * Story + chapter post IDs for comments / activity queries.
     *
     * @param int[] $story_ids
     * @return int[]
     */
    function hw_author_dashboard_get_author_content_post_ids(array $story_ids) {
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return [];
        }
        $post_ids = $story_ids;
        $chapter_q = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => ['publish', 'private'],
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'meta_query' => [
                [
                    'key' => 'story',
                    'value' => $story_ids,
                    'compare' => 'IN',
                ],
            ],
        ]);
        if (!empty($chapter_q->posts)) {
            $post_ids = array_merge($post_ids, array_map('absint', $chapter_q->posts));
        }
        wp_reset_postdata();
        return array_values(array_unique($post_ids));
    }
}

if (!function_exists('hw_author_dashboard_story_reads')) {
    function hw_author_dashboard_story_reads($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return 0;
        }
        $views = function_exists('hw_get_int_meta')
            ? (int) hw_get_int_meta($story_id, 'total_views')
            : max(0, (int) get_post_meta($story_id, 'total_views', true));
        if ($views > 0) {
            return $views;
        }
        return max(0, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
    }
}

if (!function_exists('hw_author_dashboard_story_followers')) {
    function hw_author_dashboard_story_followers($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return 0;
        }
        return function_exists('hw_get_int_meta')
            ? (int) hw_get_int_meta($story_id, 'follow_count')
            : max(0, (int) get_post_meta($story_id, 'follow_count', true));
    }
}

if (!function_exists('hw_author_dashboard_story_rating')) {
    function hw_author_dashboard_story_rating($story_id) {
        $story_id = absint($story_id);
        foreach (['hw_weighted_rating_overall', 'rating_weighted', 'rating'] as $key) {
            $val = get_post_meta($story_id, $key, true);
            if ($val !== '' && $val !== null && is_numeric($val)) {
                return round((float) $val, 1);
            }
        }
        return 0.0;
    }
}

if (!function_exists('hw_author_dashboard_story_momentum_label')) {
    function hw_author_dashboard_story_momentum_label($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return __('â€”', 'default');
        }
        $modified = (int) get_post_modified_time('U', false, $story_id);
        if ($modified <= 0) {
            return __('â€”', 'default');
        }
        $days = (current_time('timestamp') - $modified) / DAY_IN_SECONDS;
        if ($days <= 7) {
            return __('Active', 'default');
        }
        if ($days <= 14) {
            return __('Stable', 'default');
        }
        return __('Cooling', 'default');
    }
}

if (!function_exists('hw_author_dashboard_get_total_reads')) {
    function hw_author_dashboard_get_total_reads(array $story_ids) {
        $total = 0;
        foreach ($story_ids as $story_id) {
            $total += hw_author_dashboard_story_reads($story_id);
        }
        return (int) apply_filters('hw_author_dashboard_total_reads', $total, $story_ids);
    }
}

if (!function_exists('hw_author_dashboard_get_total_followers')) {
    function hw_author_dashboard_get_total_followers(array $story_ids) {
        $total = 0;
        foreach ($story_ids as $story_id) {
            $total += hw_author_dashboard_story_followers($story_id);
        }
        return (int) apply_filters('hw_author_dashboard_total_followers', $total, $story_ids);
    }
}

if (!function_exists('hw_author_dashboard_get_total_comments')) {
    function hw_author_dashboard_get_total_comments(array $story_ids) {
        $post_ids = hw_author_dashboard_get_author_content_post_ids($story_ids);
        if (empty($post_ids)) {
            return 0;
        }
        $count = (int) get_comments([
            'post__in' => $post_ids,
            'status' => 'approve',
            'count' => true,
        ]);
        return (int) apply_filters('hw_author_dashboard_total_comments', $count, $story_ids);
    }
}

if (!function_exists('hw_author_dashboard_get_total_revenue')) {
    /**
     * Monetization not wired â€” placeholder raw cents/dollars for filters.
     */
    function hw_author_dashboard_get_total_revenue(array $story_ids) {
        $total = 0.0;
        foreach ($story_ids as $story_id) {
            $val = get_post_meta((int) $story_id, 'hw_author_revenue_total', true);
            if (is_numeric($val)) {
                $total += (float) $val;
            }
        }
        return (float) apply_filters('hw_author_dashboard_total_revenue', $total, $story_ids);
    }
}

if (!function_exists('hw_author_dashboard_get_kpis')) {
    function hw_author_dashboard_get_kpis($user_id) {
        $user_id = absint($user_id);
        $story_ids = hw_author_dashboard_get_author_story_ids($user_id);
        $reads = hw_author_dashboard_get_total_reads($story_ids);
        $followers = hw_author_dashboard_get_total_followers($story_ids);
        $comments = hw_author_dashboard_get_total_comments($story_ids);
        $revenue = hw_author_dashboard_get_total_revenue($story_ids);

        $kpis = [
            'reads' => [
                'value' => hw_author_dashboard_format_number($reads),
                'raw' => $reads,
                'trend' => '',
                'up' => null,
                'has_trend' => false,
            ],
            'followers' => [
                'value' => hw_author_dashboard_format_number($followers),
                'raw' => $followers,
                'trend' => '',
                'up' => null,
                'has_trend' => false,
            ],
            'comments' => [
                'value' => hw_author_dashboard_format_number($comments),
                'raw' => $comments,
                'trend' => '',
                'up' => null,
                'has_trend' => false,
            ],
            'revenue' => [
                'value' => $revenue > 0 ? '$' . number_format_i18n($revenue, 2) : 'â€”',
                'raw' => $revenue,
                'trend' => '',
                'up' => null,
                'has_trend' => false,
                'is_placeholder' => $revenue <= 0,
            ],
        ];

        return apply_filters('hw_author_dashboard_kpis', $kpis, $user_id, $story_ids);
    }
}

if (!function_exists('hw_author_dashboard_get_story_rows')) {
    /**
     * @return array<int, array<string, mixed>>
     */
    function hw_author_dashboard_get_story_rows($user_id) {
        $user_id = absint($user_id);
        $rows = [];
        foreach (hw_author_dashboard_get_author_story_ids($user_id) as $story_id) {
            $story = get_post($story_id);
            if (!$story instanceof WP_Post || (int) $story->post_author !== $user_id) {
                continue;
            }
            $thumb = get_the_post_thumbnail_url($story_id, 'thumbnail');
            $rows[] = [
                'id' => $story_id,
                'title' => get_the_title($story_id),
                'url' => get_permalink($story_id),
                'edit_url' => get_edit_post_link($story_id, 'raw'),
                'thumb' => $thumb ? (string) $thumb : '',
                'status' => get_post_status($story_id),
                'chapters' => hw_author_dashboard_story_chapter_count($story_id),
                'reads' => hw_author_dashboard_story_reads($story_id),
                'followers' => hw_author_dashboard_story_followers($story_id),
                'rating' => hw_author_dashboard_story_rating($story_id),
                'momentum' => hw_author_dashboard_story_momentum_label($story_id),
                'modified' => (int) get_post_modified_time('U', false, $story_id),
                'modified_human' => human_time_diff(
                    (int) get_post_modified_time('U', false, $story_id),
                    current_time('timestamp')
                ) . ' ' . __('ago', 'default'),
            ];
        }
        return apply_filters('hw_author_dashboard_story_rows', $rows, $user_id);
    }
}

if (!function_exists('hw_author_dashboard_get_recent_activity')) {
    function hw_author_dashboard_get_recent_activity($user_id) {
        $user_id = absint($user_id);
        $story_ids = hw_author_dashboard_get_author_story_ids($user_id);
        $post_ids = hw_author_dashboard_get_author_content_post_ids($story_ids);
        $items = [];

        if (!empty($post_ids)) {
            $comments = get_comments([
                'post__in' => $post_ids,
                'status' => 'approve',
                'number' => 6,
                'orderby' => 'comment_date_gmt',
                'order' => 'DESC',
            ]);
            foreach ((array) $comments as $comment) {
                if (!$comment instanceof WP_Comment) {
                    continue;
                }
                $post = get_post((int) $comment->comment_post_ID);
                $post_title = $post ? get_the_title($post) : __('your content', 'default');
                $excerpt = wp_trim_words(wp_strip_all_tags((string) $comment->comment_content), 12, 'â€¦');
                $items[] = [
                    'type' => 'comment',
                    'text' => sprintf(
                        /* translators: 1: comment excerpt, 2: post title */
                        __('Comment on %2$s: â€œ%1$sâ€', 'default'),
                        $excerpt,
                        $post_title
                    ),
                    'time' => human_time_diff(strtotime($comment->comment_date_gmt), current_time('timestamp', true)) . ' ' . __('ago', 'default'),
                    'url' => get_comment_link($comment),
                ];
            }
        }

        /**
         * Future event types (followers, reviews, milestones) can be merged here.
         */
        $items = apply_filters('hw_author_dashboard_recent_activity', $items, $user_id, $story_ids);

        return array_slice($items, 0, 6);
    }
}

if (!function_exists('hw_author_dashboard_get_momentum')) {
    /**
     * V1 heuristic author health chips â€” replace with analytics later.
     *
     * @return array<int, array<string, string>>
     */
    function hw_author_dashboard_get_momentum($user_id, array $kpis, array $story_rows) {
        $user_id = absint($user_id);
        $now = current_time('timestamp');
        $recent_update = false;
        $has_publish = false;
        $stale_story = false;

        foreach ($story_rows as $row) {
            if (($row['status'] ?? '') === 'publish') {
                $has_publish = true;
            }
            $modified = (int) ($row['modified'] ?? 0);
            if ($modified > 0 && ($now - $modified) <= 14 * DAY_IN_SECONDS) {
                $recent_update = true;
            }
            if ($modified > 0 && ($now - $modified) > 14 * DAY_IN_SECONDS) {
                $stale_story = true;
            }
        }

        $reads = (int) ($kpis['reads']['raw'] ?? 0);
        $followers = (int) ($kpis['followers']['raw'] ?? 0);
        $comments = (int) ($kpis['comments']['raw'] ?? 0);

        $momentum_label = __('Stable', 'default');
        $momentum_state = 'neutral';
        if ($recent_update && ($reads > 0 || $followers > 0 || $comments > 0)) {
            $momentum_label = __('Rising', 'default');
            $momentum_state = 'positive';
        } elseif (!$recent_update && !empty($story_rows)) {
            $momentum_label = __('Cooling', 'default');
            $momentum_state = 'warn';
        }

        $publishing_label = $recent_update ? __('On Track', 'default') : __('Needs Update', 'default');
        $publishing_state = $recent_update ? 'positive' : 'warn';

        $engagement_label = ($comments > 0 || $followers > 0) ? __('Active', 'default') : __('Developing', 'default');
        $engagement_state = ($comments > 0 || $followers > 0) ? 'positive' : 'neutral';

        $discovery_label = __('Building', 'default');
        $discovery_state = 'neutral';
        if ($has_publish) {
            foreach ($story_rows as $row) {
                if ((int) ($row['chapters'] ?? 0) >= 5) {
                    $discovery_label = __('Eligible', 'default');
                    $discovery_state = 'positive';
                    break;
                }
            }
        }

        $chips = [
            [
                'key' => 'momentum',
                'label' => __('Momentum', 'default'),
                'value' => $momentum_label,
                'state' => $momentum_state,
            ],
            [
                'key' => 'publishing',
                'label' => __('Publishing Consistency', 'default'),
                'value' => $publishing_label,
                'state' => $publishing_state,
            ],
            [
                'key' => 'engagement',
                'label' => __('Audience Engagement', 'default'),
                'value' => $engagement_label,
                'state' => $engagement_state,
            ],
            [
                'key' => 'discovery',
                'label' => __('Discovery Visibility', 'default'),
                'value' => $discovery_label,
                'state' => $discovery_state,
            ],
        ];

        return apply_filters('hw_author_dashboard_momentum', $chips, $user_id, $kpis, $story_rows);
    }
}

if (!function_exists('hw_author_dashboard_get_action_items')) {
    /**
     * @return array<int, array<string, string>>
     */
    function hw_author_dashboard_get_action_items($user_id, array $story_rows) {
        $user_id = absint($user_id);
        $items = [];
        $studio_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        $new_story_url = function_exists('hw_author_dashboard_new_story_url')
            ? hw_author_dashboard_new_story_url($user_id)
            : hw_author_dashboard_panel_url('create-story');
        $new_chapter_url = apply_filters(
            'hw_author_dashboard_new_chapter_url',
            home_url('/studio/new-chapter/'),
            $user_id
        );

        if (empty($story_rows)) {
            $items[] = [
                'icon' => 'quill',
                'title' => __('Start your first story', 'default'),
                'text' => __('Your command center is ready â€” publish a story to unlock performance tracking.', 'default'),
                'url' => $new_story_url,
                'cta' => __('Start Your First Story', 'default'),
            ];
        } else {
            $now = current_time('timestamp');
            foreach ($story_rows as $row) {
                $sid = (int) ($row['id'] ?? 0);
                if ($sid <= 0) {
                    continue;
                }
                if (empty($row['thumb'])) {
                    $items[] = [
                        'icon' => 'book',
                        'title' => sprintf(
                            /* translators: %s: story title */
                            __('Add a cover to â€œ%sâ€', 'default'),
                            $row['title']
                        ),
                        'text' => __('Covers improve discovery and first impressions in Collections.', 'default'),
                        'url' => !empty($row['edit_url']) ? (string) $row['edit_url'] : (string) $row['url'],
                        'cta' => __('Add Cover', 'default'),
                    ];
                    break;
                }
            }

            foreach ($story_rows as $row) {
                $modified = (int) ($row['modified'] ?? 0);
                if ($modified > 0 && ($now - $modified) > 14 * DAY_IN_SECONDS) {
                    $items[] = [
                        'icon' => 'clock',
                        'title' => sprintf(
                            /* translators: %s: story title */
                            __('%s has not updated recently', 'default'),
                            $row['title']
                        ),
                        'text' => __('Readers return when chapters keep arriving â€” even a small update helps momentum.', 'default'),
                        'url' => (string) ($row['url'] ?? $studio_url),
                        'cta' => __('Update Story', 'default'),
                    ];
                    break;
                }
            }

            foreach ($story_rows as $row) {
                if (($row['status'] ?? '') === 'draft') {
                    $items[] = [
                        'icon' => 'document',
                        'title' => sprintf(
                            /* translators: %s: story title */
                            __('Continue editing â€œ%sâ€', 'default'),
                            $row['title']
                        ),
                        'text' => __('Your draft is waiting â€” pick up where you left off.', 'default'),
                        'url' => !empty($row['edit_url']) ? (string) $row['edit_url'] : $new_story_url,
                        'cta' => __('Continue Draft', 'default'),
                    ];
                    break;
                }
            }

            foreach ($story_rows as $row) {
                if ((int) ($row['chapters'] ?? 0) === 0) {
                    $items[] = [
                        'icon' => 'layers',
                        'title' => sprintf(
                            /* translators: %s: story title */
                            __('â€œ%sâ€ has no chapters yet', 'default'),
                            $row['title']
                        ),
                        'text' => __('Add your opening chapter so readers can begin the journey.', 'default'),
                        'url' => $new_chapter_url,
                        'cta' => __('New Chapter', 'default'),
                    ];
                    break;
                }
            }

            $comments_total = hw_author_dashboard_get_total_comments(
                hw_author_dashboard_get_author_story_ids($user_id)
            );
            if ($comments_total > 0) {
                $items[] = [
                    'icon' => 'comment',
                    'title' => __('Respond to recent comments', 'default'),
                    'text' => __('Engaging with readers builds loyalty and signals an active author.', 'default'),
                    'url' => $studio_url . '#comments',
                    'cta' => __('View Comments', 'default'),
                ];
            }

            foreach ($story_rows as $row) {
                $chapters = (int) ($row['chapters'] ?? 0);
                if ($chapters > 0 && $chapters < 5 && ($row['status'] ?? '') === 'publish') {
                    $items[] = [
                        'icon' => 'target',
                        'title' => sprintf(
                            /* translators: 1: story title, 2: chapter count */
                            __('â€œ%1$sâ€ is at %2$d chapters', 'default'),
                            $row['title'],
                            $chapters
                        ),
                        'text' => __('Stories often gain more visibility after reaching five published chapters.', 'default'),
                        'url' => $new_chapter_url,
                        'cta' => __('Add Chapter', 'default'),
                    ];
                    break;
                }
            }
        }

        $items = array_slice($items, 0, 5);
        return apply_filters('hw_author_dashboard_action_items', $items, $user_id, $story_rows);
    }
}

if (!function_exists('hw_author_dashboard_get_continue_draft_url')) {
    function hw_author_dashboard_get_continue_draft_url($user_id, array $story_rows) {
        foreach ($story_rows as $row) {
            if (($row['status'] ?? '') === 'draft' && !empty($row['edit_url'])) {
                return (string) $row['edit_url'];
            }
        }
        $new_chapter_url = apply_filters(
            'hw_author_dashboard_new_chapter_url',
            home_url('/studio/new-chapter/'),
            $user_id
        );
        return $new_chapter_url;
    }
}

/** @deprecated Use hw_author_dashboard_get_kpis() */
if (!function_exists('hw_author_dashboard_metric_cards')) {
    function hw_author_dashboard_metric_cards($user_id) {
        return hw_author_dashboard_get_kpis($user_id);
    }
}

if (!function_exists('hw_author_dashboard_format_compact')) {
    function hw_author_dashboard_format_compact($value) {
        $value = max(0, (float) $value);
        if ($value >= 1000000) {
            return rtrim(rtrim(number_format_i18n($value / 1000000, 1), '0'), '.') . 'M';
        }
        if ($value >= 1000) {
            return rtrim(rtrim(number_format_i18n($value / 1000, 1), '0'), '.') . 'K';
        }
        return hw_author_dashboard_format_number((int) $value);
    }
}

if (!function_exists('hw_author_dashboard_story_momentum_score')) {
    function hw_author_dashboard_story_momentum_score($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return ['label' => '—', 'score' => 0, 'tier' => 'low'];
        }
        $reads = hw_author_dashboard_story_reads($story_id);
        $modified = (int) get_post_modified_time('U', false, $story_id);
        $days = $modified > 0 ? (current_time('timestamp') - $modified) / DAY_IN_SECONDS : 99;
        $recency = max(0, min(40, 40 - ($days * 2)));
        $read_score = min(60, (int) round(log10(max(1, $reads) + 1) * 18));
        $score = min(100, max(0, $recency + $read_score));
        if ($score >= 75) {
            $label = __('High', 'default');
            $tier = 'high';
        } elseif ($score >= 55) {
            $label = __('Medium', 'default');
            $tier = 'medium';
        } elseif ($score >= 40) {
            $label = __('Rising', 'default');
            $tier = 'rising';
        } else {
            $label = __('Low', 'default');
            $tier = 'low';
        }
        return ['label' => $label, 'score' => $score, 'tier' => $tier];
    }
}

if (!function_exists('hw_author_dashboard_get_overview_mock')) {
    function hw_author_dashboard_get_overview_mock() {
        return [
            'date_range' => 'May 20 – Jun 20, 2026',
            'profile' => [
                'name' => 'Elarion Moonshade',
                'since' => 'Feb 2026',
                'stories' => 12,
                'chapters' => 87,
                'streak' => 14,
            ],
            'hero_stats' => [
                ['key' => 'readers', 'icon' => 'users', 'label' => 'Readers', 'value' => '48,240', 'sub' => 'Unique readers', 'delta' => '+12%', 'sparkline' => [8, 10, 9, 12, 14, 13, 16, 18, 17, 19, 21, 22]],
                ['key' => 'follows', 'icon' => 'heart', 'label' => 'Follows', 'value' => '6,412', 'sub' => 'Across your catalog', 'delta' => null, 'sparkline' => [6, 7, 8, 8, 9, 10, 11, 12, 12, 13, 14, 15]],
                ['key' => 'fan_score', 'icon' => 'fire', 'label' => 'Fan Score', 'value' => '72', 'sub' => 'Devoted', 'delta' => 'Loyal core', 'sparkline' => [40, 42, 45, 48, 50, 55, 58, 60, 63, 66, 70, 72]],
                ['key' => 'earnings', 'icon' => 'wallet', 'label' => 'Earnings', 'value' => '$1,482', 'sub' => 'Lifetime across stories', 'delta' => 'From monetization', 'sparkline' => [40, 48, 52, 58, 62, 70, 78, 88, 95, 110, 125, 140]],
            ],
            'insight' => 'Your stories are connecting deeply. Keep building the world only you can create.',
            'insight_cards' => [
                [
                    'key' => 'peak_engagement',
                    'icon' => 'clock',
                    'title' => 'Peak Engagement',
                    'value' => '7 PM – 9 PM',
                    'note' => 'Readers spend about 1.8× longer in this window.',
                    'available' => true,
                    'story_id' => 0,
                    'analytics_tab' => 'engagement',
                    'href' => function_exists('hw_ad_insight_analytics_url')
                        ? hw_ad_insight_analytics_url(0, 'engagement')
                        : hw_author_dashboard_panel_url('analytics', ['hw_analytics_tab' => 'engagement']),
                ],
                [
                    'key' => 'opportunity_zone',
                    'icon' => 'chart',
                    'title' => 'Opportunity Zone',
                    'value' => 'Weekends',
                    'note' => 'About 30% quieter — a strong publish window.',
                    'available' => true,
                    'story_id' => 0,
                    'analytics_tab' => 'content-performance',
                    'href' => function_exists('hw_ad_insight_analytics_url')
                        ? hw_ad_insight_analytics_url(0, 'content-performance')
                        : hw_author_dashboard_panel_url('analytics', ['hw_analytics_tab' => 'content-performance']),
                ],
                [
                    'key' => 'retention_signal',
                    'icon' => 'refresh',
                    'title' => 'Reader Hold',
                    'value' => '71%',
                    'note' => 'Retention is holding strong across your catalog.',
                    'available' => true,
                    'story_id' => 0,
                    'analytics_tab' => 'retention',
                    'href' => function_exists('hw_ad_insight_analytics_url')
                        ? hw_ad_insight_analytics_url(0, 'retention')
                        : hw_author_dashboard_panel_url('analytics', ['hw_analytics_tab' => 'retention']),
                ],
                [
                    'key' => 'weekly_growth',
                    'icon' => 'users',
                    'title' => 'This Week',
                    'value' => '+1,240',
                    'note' => 'New unique readers in the last 7 days.',
                    'available' => true,
                    'story_id' => 0,
                    'analytics_tab' => 'audience',
                    'href' => function_exists('hw_ad_insight_analytics_url')
                        ? hw_ad_insight_analytics_url(0, 'audience')
                        : hw_author_dashboard_panel_url('analytics', ['hw_analytics_tab' => 'audience']),
                ],
            ],
            'secondary_kpis' => [
                ['key' => 'new_readers', 'label' => 'New Readers', 'value' => '3,241', 'sub' => 'In selected timeframe', 'delta' => 'Audience growing', 'accent' => 'ember', 'icon' => 'users'],
                ['key' => 'follow_conversion', 'label' => 'Follower Conversion', 'value' => '12.4%', 'sub' => 'Follows per reader reach', 'delta' => 'Strong commitment', 'accent' => 'gold', 'icon' => 'heart'],
                ['key' => 'avg_chapters', 'label' => 'Avg. Chapters per Reader', 'value' => '3.2', 'sub' => 'Continuation depth', 'delta' => 'Readers continuing', 'accent' => 'teal', 'icon' => 'layers'],
                ['key' => 'reviews', 'label' => 'Review Activity', 'value' => '18', 'sub' => 'Last 30 days', 'delta' => 'Public response', 'accent' => 'purple', 'icon' => 'star'],
                ['key' => 'fan_score', 'label' => 'Fan Score', 'value' => '72 / 100', 'sub' => 'Devoted', 'delta' => '0–100 devotion composite', 'accent' => 'gold', 'icon' => 'fire'],
            ],
            'momentum_chart' => [
                'points' => [42, 48, 52, 55, 58, 62, 65, 68, 72, 75, 78, 82, 85, 88, 86, 88, 90, 89, 88, 87, 88, 89, 90, 88, 87, 88, 89, 90, 88, 88],
                'labels' => ['May 20', 'May 24', 'May 28', 'Jun 1', 'Jun 4', 'Jun 8', 'Jun 12', 'Jun 16', 'Jun 20'],
                'events' => [
                    ['index' => 6, 'type' => 'chapter'],
                    ['index' => 14, 'type' => 'review'],
                    ['index' => 22, 'type' => 'follower'],
                ],
            ],
            'top_stories' => [
                ['id' => 0, 'title' => 'Shadows of Aethel', 'genre' => 'Fantasy', 'momentum' => 'High', 'score' => 87, 'retention' => '73%', 'readers' => '4,812', 'views' => '32.4K', 'thumb' => '', 'url' => '#'],
                ['id' => 0, 'title' => 'Ashborne Heir', 'genre' => 'Fantasy', 'momentum' => 'Medium', 'score' => 62, 'retention' => '68%', 'readers' => '2,341', 'views' => '18.7K', 'thumb' => '', 'url' => '#'],
                ['id' => 0, 'title' => 'The Last Lumen', 'genre' => 'Fantasy', 'momentum' => 'High', 'score' => 81, 'retention' => '76%', 'readers' => '1,932', 'views' => '15.2K', 'thumb' => '', 'url' => '#'],
                ['id' => 0, 'title' => 'Whispers in Winterford', 'genre' => 'Fantasy', 'momentum' => 'Rising', 'score' => 49, 'retention' => '61%', 'readers' => '756', 'views' => '6.8K', 'thumb' => '', 'url' => '#'],
            ],
            'revenue' => [
                'total' => '$1,482',
                'delta' => '+16% vs prev 30d',
                'breakdown' => [
                    ['label' => 'Unlock Revenue', 'value' => '$642', 'delta' => '+18%'],
                    ['label' => 'Tip Revenue', 'value' => '$386', 'delta' => '+12%'],
                    ['label' => 'Ad Revenue', 'value' => '$264', 'delta' => '+22%'],
                    ['label' => 'Memberships', 'value' => '$190', 'delta' => '+15%'],
                ],
                'chart' => [120, 135, 128, 142, 155, 148, 162, 175, 168, 182, 195, 188, 210, 225, 218, 240, 255, 248, 265, 280, 272, 290, 305, 298, 315, 330, 322, 340, 355, 348],
            ],
            'insights' => [
                'Readers who finish Chapter 3 are 72% more likely to follow.',
                'Your retention increased 18% after shorter chapter lengths.',
                'Tuesday uploads perform 18% better for your audience.',
            ],
            'activity' => [
                ['text' => 'New review on Shadows of Aethel', 'time' => '2 min ago', 'icon' => 'star'],
                ['text' => 'You hit 50,000 total reading hours!', 'time' => '32 min ago', 'icon' => 'fire'],
                ['text' => '+120 new followers', 'time' => '1 hr ago', 'icon' => 'users'],
                ['text' => 'Chapter 24 of Ashborne Heir is trending', 'time' => '3 hrs ago', 'icon' => 'chart'],
                ['text' => 'New comment on The Last Lumen', 'time' => '5 hrs ago', 'icon' => 'comment'],
            ],
            'milestones' => [
                ['title' => '10K Readers', 'date' => 'Achieved May 5, 2026', 'locked' => false],
                ['title' => '25K Readers', 'date' => 'Achieved May 18, 2026', 'locked' => false],
                ['title' => '50K Reading Hours', 'date' => 'Achieved Jun 12, 2026', 'locked' => false],
                ['title' => '100 Followers', 'date' => 'Achieved Apr 28, 2026', 'locked' => false],
                ['title' => 'First $100 Earned', 'date' => 'Keep going!', 'locked' => true],
            ],
            'tier' => [
                'name' => 'Rising',
                'xp' => 620,
                'xp_max' => 1000,
                'next' => 'Established',
            ],
        ];
    }
}

if (!function_exists('hw_author_dashboard_get_top_stories_glance')) {
    /** @deprecated Use hw_ad_build_top_stories_glance() */
    function hw_author_dashboard_get_top_stories_glance($user_id, array $story_rows) {
        return hw_ad_build_top_stories_glance($user_id, $story_rows);
    }
}

$hw_dash_overview_data = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardOverviewData.php';
if (is_readable($hw_dash_overview_data)) {
    require_once $hw_dash_overview_data;
}

$hw_dash_overview_extended = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardOverviewExtended.php';
if (is_readable($hw_dash_overview_extended)) {
    require_once $hw_dash_overview_extended;
}

$hw_dash_reliability = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardReliability.php';
if (is_readable($hw_dash_reliability)) {
    require_once $hw_dash_reliability;
}

$hw_dash_stories_cover = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardStoriesCover.php';
if (is_readable($hw_dash_stories_cover)) {
    require_once $hw_dash_stories_cover;
}

$hw_dash_stories_data = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardStoriesData.php';
if (is_readable($hw_dash_stories_data)) {
    require_once $hw_dash_stories_data;
}

$hw_dash_stories_render = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardStoriesRender.php';
if (is_readable($hw_dash_stories_render)) {
    require_once $hw_dash_stories_render;
}

$hw_dash_analytics_data = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardAnalyticsData.php';
if (is_readable($hw_dash_analytics_data)) {
    require_once $hw_dash_analytics_data;
}

$hw_dash_audience_data = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardAudienceData.php';
if (is_readable($hw_dash_audience_data)) {
    require_once $hw_dash_audience_data;
}

$hw_dash_analytics_render = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardAnalyticsRender.php';
if (is_readable($hw_dash_analytics_render)) {
    require_once $hw_dash_analytics_render;
}

$hw_studio_almanac = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteStudioAlmanac.php';
if (is_readable($hw_studio_almanac)) {
    require_once $hw_studio_almanac;
}

$hw_dash_audience_render = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardAudienceRender.php';
if (is_readable($hw_dash_audience_render)) {
    require_once $hw_dash_audience_render;
}

$hw_dash_create_story = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardCreateStory.php';
if (is_readable($hw_dash_create_story)) {
    require_once $hw_dash_create_story;
}

$hw_dash_chapters = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardChapters.php';
if (is_readable($hw_dash_chapters)) {
    require_once $hw_dash_chapters;
}

$hw_story_manager = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteStoryManager.php';
if (is_readable($hw_story_manager)) {
    require_once $hw_story_manager;
}

$hw_dash_manage = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardManage.php';
if (is_readable($hw_dash_manage)) {
    require_once $hw_dash_manage;
}

$hw_dash_demo = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardDemoSeed.php';
if (is_readable($hw_dash_demo)) {
    require_once $hw_dash_demo;
}

$hw_dash_milestones = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorMilestones.php';
if (is_readable($hw_dash_milestones)) {
    require_once $hw_dash_milestones;
}

$hw_dash_community = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardCommunity.php';
if (is_readable($hw_dash_community)) {
    require_once $hw_dash_community;
}

$hw_dash_art = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardArt.php';
if (is_readable($hw_dash_art)) {
    require_once $hw_dash_art;
}

$hw_dash_mono = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardMonetization.php';
if (is_readable($hw_dash_mono)) {
    require_once $hw_dash_mono;
}

if (!function_exists('hw_author_dashboard_get_active_panel')) {
    function hw_author_dashboard_get_active_panel($forced = null) {
        if ($forced !== null && $forced !== '') {
            return sanitize_key((string) $forced);
        }
        $panel = 'overview';
        if (isset($_GET['hw_dashboard'])) {
            $panel = sanitize_key(wp_unslash($_GET['hw_dashboard']));
        }
        $valid = array_column(hw_author_dashboard_nav_items(), 'slug');
        $valid[] = 'create-story';
        $valid[] = 'chapters';
        $valid[] = 'manage';
        return in_array($panel, $valid, true) ? $panel : 'overview';
    }
}

if (!function_exists('hw_author_dashboard_panel_url')) {
    function hw_author_dashboard_panel_url($slug, array $query = []) {
        $studio_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        $slug = sanitize_key((string) $slug);
        if ($slug === 'overview') {
            return !empty($query) ? add_query_arg($query, $studio_url) : $studio_url;
        }
        return add_query_arg(array_merge(['hw_dashboard' => $slug], $query), $studio_url);
    }
}

if (!function_exists('hw_author_dashboard_render_panel')) {
    function hw_author_dashboard_render_panel($user_id, $panel = null) {
        $user_id = absint($user_id);
        $panel = hw_author_dashboard_get_active_panel($panel);

        switch ($panel) {
            case 'stories':
                if (function_exists('hw_author_dashboard_render_stories')) {
                    return hw_author_dashboard_render_stories($user_id);
                }
                break;
            case 'overview':
                if (function_exists('hw_author_dashboard_render_overview')) {
                    return hw_author_dashboard_render_overview($user_id);
                }
                break;
            case 'analytics':
                if (function_exists('hw_author_dashboard_render_analytics')) {
                    return hw_author_dashboard_render_analytics($user_id);
                }
                break;
            case 'almanac':
                if (function_exists('hw_author_dashboard_render_almanac')) {
                    return hw_author_dashboard_render_almanac($user_id);
                }
                break;
            case 'create-story':
                if (function_exists('hw_author_dashboard_render_create_story')) {
                    return hw_author_dashboard_render_create_story($user_id);
                }
                break;
            case 'chapters':
                if (function_exists('hw_author_dashboard_render_chapters')) {
                    return hw_author_dashboard_render_chapters($user_id);
                }
                break;
            case 'manage':
                if (function_exists('hw_author_dashboard_render_manage')) {
                    return hw_author_dashboard_render_manage($user_id);
                }
                break;
            case 'community':
                if (function_exists('hw_author_dashboard_render_community')) {
                    return hw_author_dashboard_render_community($user_id);
                }
                if (function_exists('hw_author_dashboard_render_workspace_placeholder')) {
                    return hw_author_dashboard_render_workspace_placeholder($panel);
                }
                break;
            case 'art':
                if (function_exists('hw_author_dashboard_render_art')) {
                    return hw_author_dashboard_render_art($user_id);
                }
                break;
            case 'monetization':
                if (function_exists('hw_author_dashboard_render_monetization')) {
                    return hw_author_dashboard_render_monetization($user_id);
                }
                if (function_exists('hw_author_dashboard_render_workspace_placeholder')) {
                    return hw_author_dashboard_render_workspace_placeholder($panel);
                }
                break;
            case 'settings':
                if (function_exists('hw_author_dashboard_render_settings')) {
                    return hw_author_dashboard_render_settings($user_id);
                }
                if (function_exists('hw_author_dashboard_render_workspace_placeholder')) {
                    return hw_author_dashboard_render_workspace_placeholder($panel);
                }
                break;
            default:
                return hw_author_dashboard_render_coming_soon($panel);
        }

        return hw_author_dashboard_render_coming_soon($panel);
    }
}

if (!function_exists('hw_author_dashboard_render_settings')) {
    function hw_author_dashboard_render_settings($user_id = 0) {
        $user_id = absint($user_id) ?: get_current_user_id();
        $settings = home_url('/settings/');
        $profile = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('profile', '/profile/')
            : home_url('/profile/');
        $notif = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('notifications', '/notifications/')
            : home_url('/notifications/');
        $email_ok = !function_exists('hw_account_email_is_verified') || hw_account_email_is_verified($user_id);
        $links = [
            [
                'href' => $settings . '#account',
                'title' => __('Account security', 'default'),
                'blurb' => __('Password, email, and verification.', 'default'),
            ],
            [
                'href' => $settings . '#privacy',
                'title' => __('Privacy & content', 'default'),
                'blurb' => __('Profile visibility and mature-content Explore prefs.', 'default'),
            ],
            [
                'href' => $settings . '#notifications',
                'title' => __('Notification preferences', 'default'),
                'blurb' => __('In-app and email toggles (same as inbox settings).', 'default'),
            ],
            [
                'href' => $settings . '#safety',
                'title' => __('Pause & delete', 'default'),
                'blurb' => __('Export data, pause discovery, or leave with story keep/unpublish choice.', 'default'),
            ],
            [
                'href' => $profile . '#customize',
                'title' => __('Author profile / Customize Hearth', 'default'),
                'blurb' => __('Public bio, banner, cosmetics, and showcase.', 'default'),
            ],
            [
                'href' => $notif,
                'title' => __('Notification inbox', 'default'),
                'blurb' => __('Read chapter, community, and Job Board alerts.', 'default'),
            ],
            [
                'href' => $settings . '#appearance',
                'title' => __('Site appearance', 'default'),
                'blurb' => __('Logged-in site theme packs.', 'default'),
            ],
        ];
        ob_start();
        ?>
        <section class="hw-ad-settings hw-ad-card">
            <header class="hw-ad-settings__head">
                <h1><?php esc_html_e('Studio Settings', 'default'); ?></h1>
                <p><?php esc_html_e('Author account preferences live in the shared Settings hub. Creator payouts and fee tools live under Studio → Monetization.', 'default'); ?></p>
                <?php if (!$email_ok) : ?>
                    <p class="hw-ad-settings__warn">
                        <?php esc_html_e('Your email is unverified — confirm it in Settings before importing stories or posting peer Job Board callings.', 'default'); ?>
                        <a href="<?php echo esc_url($settings . '#account'); ?>"><?php esc_html_e('Verify email', 'default'); ?></a>
                    </p>
                <?php endif; ?>
            </header>
            <ul class="hw-ad-settings__links">
                <?php foreach ($links as $row) : ?>
                    <li>
                        <a class="hw-ad-settings__link" href="<?php echo esc_url($row['href']); ?>">
                            <strong><?php echo esc_html($row['title']); ?></strong>
                            <span><?php echo esc_html($row['blurb']); ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="hw-ad-settings__soon">
                <?php esc_html_e('Coming later in Studio: social link editor and extra platform preference stubs. Payouts are live under Monetization.', 'default'); ?>
            </p>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_render_workspace_placeholder')) {
    function hw_author_dashboard_render_workspace_placeholder($panel) {
        $panel = sanitize_key((string) $panel);
        $defs = [
            'community' => [
                'title' => __('Community', 'default'),
                'subtitle' => __('Communities rooms, story discussion boards, and reports.', 'default'),
                'tabs' => [
                    __('Comments', 'default'),
                    __('Discussions', 'default'),
                    __('Announcements', 'default'),
                    __('Fan Activity', 'default'),
                    __('Notifications', 'default'),
                    __('Moderation', 'default'),
                ],
            ],
            'monetization' => [
                'title' => __('Monetization', 'default'),
                'subtitle' => __('Author business center for revenue, payouts, and promotions.', 'default'),
                'tabs' => [
                    __('Revenue Overview', 'default'),
                    __('Earnings', 'default'),
                    __('Promotions', 'default'),
                    __('Payouts', 'default'),
                    __('Paid Chapters', 'default'),
                    __('Tips/Donations', 'default'),
                    __('Internal Ad Campaigns / Boosts', 'default'),
                ],
            ],
            'settings' => [
                'title' => __('Settings', 'default'),
                'subtitle' => __('Author profile, account preferences, and platform configuration.', 'default'),
                'tabs' => [
                    __('Author Profile', 'default'),
                    __('Social Links', 'default'),
                    __('Notifications', 'default'),
                    __('Privacy', 'default'),
                    __('Payment Settings', 'default'),
                    __('Platform Preferences', 'default'),
                ],
            ],
        ];
        $cfg = $defs[$panel] ?? null;
        if (!$cfg) {
            return hw_author_dashboard_render_coming_soon($panel);
        }

        ob_start();
        ?>
        <section class="hw-ad-coming-soon hw-ad-card">
            <span class="hw-ad-coming-soon__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?></span>
            <h1><?php echo esc_html((string) $cfg['title']); ?></h1>
            <p><?php echo esc_html((string) $cfg['subtitle']); ?></p>
            <div class="hw-ad-coming-soon__chips" aria-label="<?php esc_attr_e('Planned workspace sections', 'default'); ?>">
                <?php foreach ((array) ($cfg['tabs'] ?? []) as $tab) : ?>
                    <span class="hw-ad-coming-soon__chip"><?php echo esc_html((string) $tab); ?></span>
                <?php endforeach; ?>
            </div>
            <a class="hw-ad-btn hw-ad-btn--primary" href="<?php echo esc_url(hw_author_dashboard_panel_url('overview')); ?>">
                <?php esc_html_e('Back to Author Overview', 'default'); ?>
            </a>
        </section>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_render_coming_soon')) {
    function hw_author_dashboard_render_coming_soon($panel) {
        $items = hw_author_dashboard_nav_items();
        $label = $panel;
        foreach ($items as $item) {
            if (($item['slug'] ?? '') === $panel) {
                $label = (string) ($item['label'] ?? $panel);
                break;
            }
        }
        ob_start();
        ?>
        <div class="hw-ad-coming-soon hw-ad-card">
            <span class="hw-ad-coming-soon__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?></span>
            <h1><?php echo esc_html($label); ?></h1>
            <p><?php esc_html_e('This studio section is coming soon. Continue in Author Overview, Stories, or Analytics while this workspace is being expanded.', 'default'); ?></p>
            <a class="hw-ad-btn hw-ad-btn--primary" href="<?php echo esc_url(hw_author_dashboard_panel_url('overview')); ?>">
                <?php esc_html_e('Back to Author Overview', 'default'); ?>
            </a>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_nav_items')) {
    function hw_author_dashboard_nav_items() {
        return [
            ['slug' => 'overview', 'label' => __('Overview', 'default'), 'icon' => 'fire'],
            ['slug' => 'stories', 'label' => __('Stories', 'default'), 'icon' => 'book'],
            // Chapters is story-scoped (Stories → Manage chapters), not a top-level nav item.
            ['slug' => 'analytics', 'label' => __('Analytics', 'default'), 'icon' => 'chart'],
            ['slug' => 'almanac', 'label' => __('Almanac', 'default'), 'icon' => 'compass'],
            ['slug' => 'community', 'label' => __('Community', 'default'), 'icon' => 'users'],
            ['slug' => 'art', 'label' => __('Art', 'default'), 'icon' => 'star'],
            ['slug' => 'monetization', 'label' => __('Monetization', 'default'), 'icon' => 'wallet'],
            ['slug' => 'settings', 'label' => __('Settings', 'default'), 'icon' => 'gear'],
        ];
    }
}

if (!function_exists('hw_author_dashboard_icon')) {
    function hw_author_dashboard_icon($name) {
        if (function_exists('hw_icon')) {
            return hw_icon($name, 'hw-author-dash__icon');
        }
        if (function_exists('hw_global_nav_icon')) {
            return hw_global_nav_icon($name, 'hw-author-dash__icon');
        }
        return '';
    }
}

/* ============================================================
   ASSETS
============================================================ */

function hw_author_dashboard_enqueue_assets() {
    if (!hw_author_dashboard_is_studio_page()) {
        return;
    }
    $dash_deps = [];
    $uid = get_current_user_id();
    $panel = function_exists('hw_author_dashboard_get_active_panel')
        ? hw_author_dashboard_get_active_panel()
        : (isset($_GET['hw_dashboard']) ? sanitize_key((string) $_GET['hw_dashboard']) : 'overview');
    $fe = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteFrontendTokens.css';
    if (is_readable($fe)) {
        wp_enqueue_style(
            'kchw-hw-frontend-tokens',
            trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteFrontendTokens.css',
            [],
            (string) filemtime($fe)
        );
        $dash_deps[] = 'kchw-hw-frontend-tokens';
    }
    if (function_exists('hw_progression_visual_v2_enabled') && hw_progression_visual_v2_enabled($uid)) {
        $prog_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteProgression.css';
        if (is_readable($prog_css)) {
            wp_enqueue_style(
                'hw-progression',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteProgression.css',
                [],
                (string) filemtime($prog_css)
            );
            $dash_deps[] = 'hw-progression';
        }
    }
    $css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboard.css';
    $js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteAuthorDashboard.js';
    if (is_readable($css)) {
        wp_enqueue_style(
            'kchw-hw-author-dashboard',
            trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboard.css',
            $dash_deps,
            (string) filemtime($css)
        );
    }
    if (is_readable($js)) {
        wp_enqueue_script(
            'kchw-hw-author-dashboard',
            trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteAuthorDashboard.js',
            [],
            (string) filemtime($js),
            true
        );
    }

    /* Panel-scoped CSS/JS — avoid shipping every studio sheet on every route.
     * Overview Top Stories reuses Creator Library shelf markup, so load Library CSS there too. */
    if ($panel === 'stories' || $panel === 'overview') {
        $stories_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardLibrary.css';
        if (is_readable($stories_css)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-stories',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardLibrary.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($stories_css)
            );
        }
    }
    if ($panel === 'community') {
        $path = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardCommunity.css';
        if (is_readable($path)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-community',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardCommunity.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($path)
            );
        }
    }
    if ($panel === 'art') {
        $path = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardArt.css';
        if (is_readable($path)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-art',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardArt.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($path)
            );
        }
    }
    if ($panel === 'monetization') {
        $mono_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardMonetization.css';
        if (is_readable($mono_css)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-mono',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardMonetization.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($mono_css)
            );
        }
        $mono_js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteAuthorDashboardMonetization.js';
        if (is_readable($mono_js)) {
            wp_enqueue_script(
                'kchw-hw-author-dashboard-mono',
                trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteAuthorDashboardMonetization.js',
                [],
                (string) filemtime($mono_js),
                true
            );
        }
    }
    if ($panel === 'chapters') {
        $path = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardChapters.css';
        if (is_readable($path)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-chapters',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardChapters.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($path)
            );
        }
    }
    $story_manager_react = $panel === 'manage'
        && function_exists('hw_story_manager_react_enabled')
        && hw_story_manager_react_enabled()
        && isset($_GET['story_id'])
        && absint($_GET['story_id']) > 0;
    if ($panel === 'manage' && !$story_manager_react) {
        $path = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardManage.css';
        if (is_readable($path)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-manage',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardManage.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($path)
            );
        }
    }
    if (in_array($panel, ['manage', 'chapters'], true)) {
        $trust_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteStoryTrust.css';
        $trust_js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteStoryTrust.js';
        if (is_readable($trust_css)) {
            wp_enqueue_style(
                'hw-story-trust',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteStoryTrust.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($trust_css)
            );
        }
        if (is_readable($trust_js) && !wp_script_is('hw-story-trust', 'enqueued')) {
            wp_enqueue_script(
                'hw-story-trust',
                trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteStoryTrust.js',
                [],
                (string) filemtime($trust_js),
                true
            );
            wp_localize_script('hw-story-trust', 'hwStoryTrust', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce($panel === 'chapters' ? 'hw_ad_chapters' : 'hw_story_nonce'),
            ]);
        }
    }
    if (in_array($panel, ['almanac', 'analytics'], true)) {
        $almanac_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteStudioAlmanac.css';
        if (is_readable($almanac_css)) {
            wp_enqueue_style(
                'kchw-hw-studio-almanac',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteStudioAlmanac.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($almanac_css)
            );
        }
    }
    if ($panel === 'analytics') {
        $analytics_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardAnalytics.css';
        if (is_readable($analytics_css)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-analytics',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardAnalytics.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($analytics_css)
            );
        }
        $analytics_js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteAuthorDashboardAnalytics.js';
        if (is_readable($analytics_js)) {
            wp_enqueue_script(
                'kchw-hw-author-dashboard-analytics',
                trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteAuthorDashboardAnalytics.js',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($analytics_js),
                true
            );
        }

        $analytics_tab = function_exists('hw_ad_analytics_active_tab_slug')
            ? hw_ad_analytics_active_tab_slug()
            : 'overview';
        if (in_array($analytics_tab, ['readers', 'audience'], true)) {
            $audience_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardAudience.css';
            if (is_readable($audience_css)) {
                wp_enqueue_style(
                    'kchw-hw-author-dashboard-audience',
                    trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardAudience.css',
                    ['kchw-hw-author-dashboard-analytics'],
                    (string) filemtime($audience_css)
                );
            }
            wp_enqueue_script(
                'chartjs',
                'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
                [],
                '4.4.1',
                true
            );
            wp_enqueue_style(
                'jsvectormap-css',
                'https://cdn.jsdelivr.net/npm/jsvectormap@1.5.3/dist/css/jsvectormap.min.css',
                [],
                '1.5.3'
            );
            wp_enqueue_script(
                'jsvectormap',
                'https://cdn.jsdelivr.net/npm/jsvectormap@1.5.3/dist/js/jsvectormap.min.js',
                [],
                '1.5.3',
                true
            );
            wp_enqueue_script(
                'jsvectormap-world',
                'https://cdn.jsdelivr.net/npm/jsvectormap@1.5.3/dist/maps/world.js',
                ['jsvectormap'],
                '1.5.3',
                true
            );
            $audience_js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteAuthorDashboardAudience.js';
            if (is_readable($audience_js)) {
                wp_enqueue_script(
                    'kchw-hw-author-dashboard-audience',
                    trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteAuthorDashboardAudience.js',
                    ['chartjs', 'jsvectormap-world'],
                    (string) filemtime($audience_js),
                    true
                );
            }
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_author_dashboard_enqueue_assets', 25);

/* ============================================================
   RENDER
============================================================ */

if (!function_exists('hw_author_dashboard_render_sidebar')) {
    function hw_author_dashboard_render_sidebar($active = 'overview') {
        $items = hw_author_dashboard_nav_items();
        $studio_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        ob_start();
        ?>
        <aside id="hw-author-dash-sidebar" class="hw-author-dash__sidebar" data-hw-author-dash-sidebar>
            <a class="hw-author-dash__brand" href="<?php echo esc_url($studio_url); ?>">
                <span class="hw-author-dash__brand-mark" aria-hidden="true"><?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?></span>
                <span class="hw-author-dash__brand-text">
                    <strong>Hearthwrite</strong>
                    <small><?php esc_html_e('Studio', 'default'); ?></small>
                </span>
            </a>
            <nav class="hw-author-dash__nav" aria-label="<?php esc_attr_e('Author dashboard', 'default'); ?>">
                <ul>
                    <?php foreach ($items as $item) :
                        $is_active = ($item['slug'] === $active);
                        ?>
                        <li>
                            <a
                                class="hw-author-dash__nav-link<?php echo $is_active ? ' is-active' : ''; ?>"
                                href="<?php echo esc_url(hw_author_dashboard_panel_url((string) $item['slug'])); ?>"
                                <?php echo $is_active ? 'aria-current="page"' : ''; ?>
                            >
                                <span class="hw-author-dash__nav-icon" aria-hidden="true"><?php echo hw_author_dashboard_icon($item['icon']); // phpcs:ignore ?></span>
                                <span><?php echo esc_html($item['label']); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>
            <?php
            $uid = get_current_user_id();
            $tier_data = hw_author_dashboard_get_overview_data($uid);
            $tier = $tier_data['tier'] ?? hw_author_dashboard_get_overview_mock()['tier'];
            $tier = apply_filters('hw_author_dashboard_tier_card', $tier, $uid);
            $xp_min = (int) ($tier['xp_min'] ?? 0);
            $xp_max = (int) ($tier['xp_max'] ?? 1000);
            $xp_now = (int) ($tier['xp'] ?? 0);
            $span = max(1, $xp_max - $xp_min);
            $xp_pct = min(100, round(100 * max(0, $xp_now - $xp_min) / $span));
            $tier_defs = function_exists('hw_author_tier_definitions') ? hw_author_tier_definitions() : [];
            $current_slug = (string) ($tier['slug'] ?? '');
            $prog_v2 = function_exists('hw_progression_visual_v2_enabled') && hw_progression_visual_v2_enabled($uid);
            $milestone_rows = (array) ($tier_data['milestones'] ?? []);
            if (!$milestone_rows && function_exists('hw_author_milestones_panel_rows')) {
                $milestone_rows = hw_author_milestones_panel_rows($uid);
            }
            $author_streak = (int) get_user_meta($uid, 'hw_author_streak_days', true);
            ?>
            <div class="hw-ad-prog<?php echo $prog_v2 ? ' hw-ad-prog--v2' : ''; ?>">
            <button type="button" class="hw-ad-tier<?php echo $prog_v2 ? ' hw-ad-tier--seal' : ''; ?>" aria-labelledby="hw-ad-tier-title" data-hw-ad-tier-open aria-haspopup="dialog" aria-controls="hw-ad-tier-roadmap">
                <h3 id="hw-ad-tier-title" class="hw-ad-tier__title"><?php echo $prog_v2 ? esc_html__('Emberwright', 'default') : esc_html__('Author Tier', 'default'); ?></h3>
                <?php if ($prog_v2 && function_exists('hw_progression_render_icon')) : ?>
                    <div class="hw-ad-tier__seal" aria-hidden="true">
                        <div class="hw-prog-seal__ring-wrap hw-ad-tier__ring-wrap">
                            <div class="hw-prog-seal__ring" style="--hw-prog-pct: <?php echo esc_attr((string) $xp_pct); ?>">
                                <span class="hw-prog-seal__ring-fill"></span>
                                <span class="hw-prog-seal__core">
                                    <?php echo hw_progression_render_icon('quill'); // phpcs:ignore ?>
                                </span>
                            </div>
                            <span class="hw-prog-seal__pct"><?php echo esc_html((string) (int) $xp_pct); ?>%</span>
                        </div>
                    </div>
                <?php else : ?>
                    <div class="hw-ad-tier__badge" aria-hidden="true">
                        <span class="hw-ad-tier__emblem"><?php echo hw_author_dashboard_icon('quill'); // phpcs:ignore ?></span>
                    </div>
                <?php endif; ?>
                <p class="hw-ad-tier__name"><?php echo esc_html((string) ($tier['name'] ?? 'Rising')); ?></p>
                <?php if (!$prog_v2) : ?>
                <div class="hw-ad-tier__bar" aria-hidden="true">
                    <span class="hw-ad-tier__bar-fill" style="width:<?php echo esc_attr((string) $xp_pct); ?>%"></span>
                </div>
                <?php endif; ?>
                <p class="hw-ad-tier__xp">
                    <?php
                    echo esc_html(
                        sprintf(
                            '%1$s / %2$s XP',
                            number_format_i18n($xp_now),
                            number_format_i18n($xp_max)
                        )
                    );
                    ?>
                </p>
                <?php if ($prog_v2 && $author_streak > 0) : ?>
                    <p class="hw-ad-tier__streak">
                        <span class="hw-ad-tier__streak-icon" aria-hidden="true"><?php echo hw_progression_render_icon('fire'); // phpcs:ignore ?></span>
                        <?php
                        echo esc_html(sprintf(
                            /* translators: %d: weeks */
                            _n('%d publish week', '%d publish weeks', $author_streak, 'default'),
                            $author_streak
                        ));
                        ?>
                    </p>
                <?php endif; ?>
                <p class="hw-ad-tier__next">
                    <?php
                    echo esc_html(
                        sprintf(
                            /* translators: %s: next tier name */
                            __('Next: %s', 'default'),
                            (string) ($tier['next'] ?? 'Established')
                        )
                    );
                    ?>
                </p>
                <p class="hw-ad-tier__encourage"><?php esc_html_e('Tap for tier roadmap', 'default'); ?></p>
            </button>

            <?php if ($prog_v2 && $milestone_rows && function_exists('hw_progression_render_badge_medal')) : ?>
                <section class="hw-ad-milestones-panel" aria-label="<?php esc_attr_e('Emberwright badges', 'default'); ?>">
                    <header class="hw-ad-milestones-panel__head">
                        <h3 class="hw-ad-milestones-panel__title"><?php esc_html_e('Milestones', 'default'); ?></h3>
                        <p class="hw-ad-milestones-panel__lede"><?php esc_html_e('Author badge families', 'default'); ?></p>
                    </header>
                    <div class="hw-ad-milestones-panel__wall">
                        <?php
                        foreach ($milestone_rows as $row) {
                            echo hw_progression_render_badge_medal($row, true); // phpcs:ignore
                        }
                        ?>
                    </div>
                    <a class="hw-ad-milestones-panel__link" href="<?php echo esc_url(function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('profile', '/profile/') : home_url('/profile/')); ?>">
                        <?php esc_html_e('Open Progress on profile', 'default'); ?> →
                    </a>
                </section>
            <?php endif; ?>
            </div>

            <?php
            $current_idx = 0;
            foreach ($tier_defs as $i => $row) {
                if ((string) ($row['slug'] ?? '') === $current_slug) {
                    $current_idx = (int) $i;
                    break;
                }
            }
            $badge_parts = ['in_progress' => [], 'earned' => [], 'locked' => []];
            if ($prog_v2 && $milestone_rows && function_exists('hw_progression_partition_badge_rows')) {
                $badge_parts = hw_progression_partition_badge_rows($milestone_rows);
            }
            $profile_progress_url = function_exists('hw_get_page_url_by_path')
                ? hw_get_page_url_by_path('profile', '/profile/')
                : home_url('/profile/');
            ?>
            <dialog class="hw-ad-tier-roadmap" id="hw-ad-tier-roadmap" data-hw-ad-tier-roadmap>
                <form method="dialog" class="hw-ad-tier-roadmap__panel">
                    <header class="hw-ad-tier-roadmap__head">
                        <div class="hw-ad-tier-roadmap__head-copy">
                            <p class="hw-ad-tier-roadmap__kicker"><?php esc_html_e('Emberwright', 'default'); ?></p>
                            <h2 id="hw-ad-tier-roadmap-title"><?php esc_html_e('Author tier roadmap', 'default'); ?></h2>
                            <p class="hw-ad-tier-roadmap__meta">
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: 1: tier name, 2: xp */
                                    __('You are %1$s · %2$s XP', 'default'),
                                    (string) ($tier['name'] ?? ''),
                                    number_format_i18n($xp_now)
                                ));
                                if (!empty($tier['next']) && (string) $tier['next'] !== '—') {
                                    echo ' · ' . esc_html(sprintf(__('Next: %s', 'default'), (string) $tier['next']));
                                }
                                ?>
                            </p>
                        </div>
                        <button type="submit" class="hw-ad-tier-roadmap__close" aria-label="<?php esc_attr_e('Close', 'default'); ?>">×</button>
                    </header>

                    <div class="hw-ad-tier-roadmap__xpbar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) (int) $xp_pct); ?>" aria-label="<?php esc_attr_e('Progress toward next tier', 'default'); ?>">
                        <span style="width:<?php echo esc_attr((string) (int) $xp_pct); ?>%"></span>
                    </div>

                    <ol class="hw-ad-tier-roadmap__path" aria-label="<?php esc_attr_e('Tier path', 'default'); ?>">
                        <?php foreach ($tier_defs as $i => $row) :
                            $slug = (string) ($row['slug'] ?? '');
                            $is_current = $slug === $current_slug;
                            $is_done = (int) $i < $current_idx;
                            $state = $is_current ? 'is-current' : ($is_done ? 'is-done' : 'is-locked');
                            $xp_label = sprintf(
                                '%s–%s XP',
                                number_format_i18n((int) ($row['xp_min'] ?? 0)),
                                number_format_i18n((int) ($row['xp_max'] ?? 0))
                            );
                            ?>
                            <li class="hw-ad-tier-roadmap__station <?php echo esc_attr($state); ?>">
                                <button
                                    type="button"
                                    class="hw-ad-tier-roadmap__node"
                                    data-hw-ad-tier-node
                                    data-name="<?php echo esc_attr((string) ($row['name'] ?? '')); ?>"
                                    data-xp="<?php echo esc_attr($xp_label); ?>"
                                    data-blurb="<?php echo esc_attr((string) ($row['blurb'] ?? '')); ?>"
                                    data-next="<?php echo esc_attr(!empty($row['next']) && $row['next'] !== '—' ? (string) $row['next'] : ''); ?>"
                                    data-state="<?php echo esc_attr($state); ?>"
                                    aria-pressed="<?php echo $is_current ? 'true' : 'false'; ?>"
                                >
                                    <span class="hw-ad-tier-roadmap__node-dot" aria-hidden="true"></span>
                                    <span class="hw-ad-tier-roadmap__node-name"><?php echo esc_html((string) ($row['name'] ?? '')); ?></span>
                                    <span class="hw-ad-tier-roadmap__node-xp"><?php echo esc_html($xp_label); ?></span>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ol>

                    <div class="hw-ad-tier-roadmap__detail" data-hw-ad-tier-detail data-state="is-current">
                        <p class="hw-ad-tier-roadmap__detail-status" data-tier-detail-status><?php esc_html_e('You are here', 'default'); ?></p>
                        <h3 class="hw-ad-tier-roadmap__detail-name" data-tier-detail-name><?php echo esc_html((string) ($tier['name'] ?? '')); ?></h3>
                        <p class="hw-ad-tier-roadmap__detail-xp" data-tier-detail-xp>
                            <?php
                            echo esc_html(sprintf(
                                '%s / %s XP',
                                number_format_i18n($xp_now),
                                number_format_i18n($xp_max)
                            ));
                            ?>
                        </p>
                        <p class="hw-ad-tier-roadmap__detail-blurb" data-tier-detail-blurb>
                            <?php echo esc_html((string) ($tier['blurb'] ?? __('Publish, gather readers, and keep a steady cadence to climb author tiers.', 'default'))); ?>
                        </p>
                        <p class="hw-ad-tier-roadmap__detail-next" data-tier-detail-next>
                            <?php
                            if (!empty($tier['next']) && (string) $tier['next'] !== '—') {
                                echo esc_html(sprintf(__('Leads to %s', 'default'), (string) $tier['next']));
                            }
                            ?>
                        </p>
                    </div>

                    <?php if ($prog_v2 && ($badge_parts['in_progress'] || $badge_parts['earned'] || $badge_parts['locked'])) : ?>
                        <div class="hw-ad-tier-roadmap__badges-block">
                            <div class="hw-ad-tier-roadmap__badges-head">
                                <h3><?php esc_html_e('Emberwright badges', 'default'); ?></h3>
                                <p>
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: 1: in progress, 2: earned, 3: locked */
                                        __('%1$d in progress · %2$d unlocked · %3$d locked', 'default'),
                                        count($badge_parts['in_progress']),
                                        count($badge_parts['earned']),
                                        count($badge_parts['locked'])
                                    ));
                                    ?>
                                </p>
                            </div>
                            <div class="hw-ad-tier-roadmap__lanes">
                                <?php
                                if (function_exists('hw_progression_render_badge_lane')) {
                                    echo hw_progression_render_badge_lane( // phpcs:ignore
                                        __('In progress', 'default'),
                                        __('Families with a live threshold on this track.', 'default'),
                                        $badge_parts['in_progress'],
                                        'hw-prog-lane--active'
                                    );
                                    echo hw_progression_render_badge_lane( // phpcs:ignore
                                        __('Unlocked', 'default'),
                                        __('Highest metal earned so far.', 'default'),
                                        $badge_parts['earned'],
                                        ''
                                    );
                                    echo hw_progression_render_badge_lane( // phpcs:ignore
                                        __('Still locked', 'default'),
                                        __('Keep publishing to light these seals.', 'default'),
                                        $badge_parts['locked'],
                                        ''
                                    );
                                }
                                ?>
                            </div>
                            <a class="hw-ad-tier-roadmap__profile-link" href="<?php echo esc_url($profile_progress_url); ?>">
                                <?php esc_html_e('Open Progress on profile', 'default'); ?> →
                            </a>
                        </div>
                    <?php endif; ?>

                    <div class="hw-ad-tier-roadmap__how">
                        <h3><?php esc_html_e('How to earn XP', 'default'); ?></h3>
                        <ul>
                            <li><?php esc_html_e('Publish chapters on a steady cadence', 'default'); ?></li>
                            <li><?php esc_html_e('Grow unique readers and follows', 'default'); ?></li>
                            <li><?php esc_html_e('Collect ratings and keep your community warm', 'default'); ?></li>
                            <li><?php esc_html_e('Unlock Emberwright badge families on your profile', 'default'); ?></li>
                        </ul>
                    </div>
                </form>
            </dialog>
            <script>
            (function () {
              var btn = document.querySelector('[data-hw-ad-tier-open]');
              var dlg = document.querySelector('[data-hw-ad-tier-roadmap]');
              if (!btn || !dlg || typeof dlg.showModal !== 'function') return;
              var detail = dlg.querySelector('[data-hw-ad-tier-detail]');
              var nodes = dlg.querySelectorAll('[data-hw-ad-tier-node]');
              var statusEl = detail && detail.querySelector('[data-tier-detail-status]');
              var nameEl = detail && detail.querySelector('[data-tier-detail-name]');
              var xpEl = detail && detail.querySelector('[data-tier-detail-xp]');
              var blurbEl = detail && detail.querySelector('[data-tier-detail-blurb]');
              var nextEl = detail && detail.querySelector('[data-tier-detail-next]');
              var statusCopy = {
                'is-current': <?php echo wp_json_encode(__('You are here', 'default')); ?>,
                'is-done': <?php echo wp_json_encode(__('Completed', 'default')); ?>,
                'is-locked': <?php echo wp_json_encode(__('Still ahead', 'default')); ?>
              };
              function paintDetail(node) {
                if (!detail || !node) return;
                var state = node.getAttribute('data-state') || 'is-locked';
                var next = node.getAttribute('data-next') || '';
                detail.setAttribute('data-state', state);
                if (statusEl) statusEl.textContent = statusCopy[state] || statusCopy['is-locked'];
                if (nameEl) nameEl.textContent = node.getAttribute('data-name') || '';
                if (xpEl) xpEl.textContent = node.getAttribute('data-xp') || '';
                if (blurbEl) blurbEl.textContent = node.getAttribute('data-blurb') || '';
                if (nextEl) {
                  nextEl.textContent = next
                    ? <?php echo wp_json_encode(__('Leads to %s', 'default')); ?>.replace('%s', next)
                    : '';
                }
                nodes.forEach(function (n) {
                  n.setAttribute('aria-pressed', n === node ? 'true' : 'false');
                  n.classList.toggle('is-previewing', n === node);
                });
              }
              btn.addEventListener('click', function () { dlg.showModal(); });
              dlg.addEventListener('click', function (e) {
                if (e.target === dlg) dlg.close();
              });
              nodes.forEach(function (node) {
                node.addEventListener('click', function () { paintDetail(node); });
              });
            })();
            </script>
        </aside>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_render_metrics')) {
    function hw_author_dashboard_render_metrics(array $metrics) {
        $defs = [
            'reads' => ['label' => __('Total Reads', 'default'), 'icon' => 'eye'],
            'followers' => ['label' => __('Followers', 'default'), 'icon' => 'users'],
            'comments' => ['label' => __('Comments', 'default'), 'icon' => 'comment'],
            'revenue' => ['label' => __('Revenue', 'default'), 'icon' => 'wallet'],
        ];
        ob_start();
        ?>
        <div class="hw-author-dash__metrics" role="list">
            <?php foreach ($defs as $key => $def) :
                $card = isset($metrics[$key]) ? $metrics[$key] : [];
                $value = isset($card['value']) ? (string) $card['value'] : 'â€”';
                $trend = isset($card['trend']) ? (string) $card['trend'] : '';
                $has_trend = !empty($card['has_trend']) && $trend !== '';
                $up = isset($card['up']) ? (bool) $card['up'] : true;
                ?>
                <article class="hw-author-dash__metric-card" role="listitem">
                    <div class="hw-author-dash__metric-icon" aria-hidden="true"><?php echo hw_author_dashboard_icon($def['icon']); // phpcs:ignore ?></div>
                    <div class="hw-author-dash__metric-body">
                        <span class="hw-author-dash__metric-label"><?php echo esc_html($def['label']); ?></span>
                        <strong class="hw-author-dash__metric-value"><?php echo esc_html($value); ?></strong>
                        <?php if ($has_trend) : ?>
                            <span class="hw-author-dash__metric-trend<?php echo $up ? ' is-up' : ' is-down'; ?>">
                                <?php echo esc_html($trend); ?>
                                <span class="hw-author-dash__metric-trend-note"><?php esc_html_e('vs previous 30 days', 'default'); ?></span>
                            </span>
                        <?php elseif (!empty($card['is_placeholder']) && $key === 'revenue') : ?>
                            <span class="hw-author-dash__metric-note"><?php esc_html_e('Monetization coming soon', 'default'); ?></span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

$hw_dash_overview_render = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardOverviewRender.php';
if (is_readable($hw_dash_overview_render)) {
    require_once $hw_dash_overview_render;
}

if (!function_exists('hw_author_dashboard_shortcode')) {
    function hw_author_dashboard_shortcode($atts = []) {
        $atts = shortcode_atts(['panel' => ''], (array) $atts, 'hearthwrite_author_dashboard');
        $was_rendering = !empty($GLOBALS['hw_author_dashboard_rendering']);
        $GLOBALS['hw_author_dashboard_rendering'] = true;
        try {
            return hw_author_dashboard_render($atts['panel'] !== '' ? $atts['panel'] : null);
        } finally {
            $GLOBALS['hw_author_dashboard_rendering'] = $was_rendering;
        }
    }
}

add_shortcode('hearthwrite_author_dashboard', 'hw_author_dashboard_shortcode');

if (!function_exists('hw_author_dashboard_stories_shortcode')) {
    function hw_author_dashboard_stories_shortcode() {
        $was_rendering = !empty($GLOBALS['hw_author_dashboard_rendering']);
        $GLOBALS['hw_author_dashboard_rendering'] = true;
        try {
            return hw_author_dashboard_render('stories');
        } finally {
            $GLOBALS['hw_author_dashboard_rendering'] = $was_rendering;
        }
    }
}

add_shortcode('hearthwrite_author_dashboard_stories', 'hw_author_dashboard_stories_shortcode');

/**
 * Ensure /studio/ exists (published page with dashboard shortcode).
 */
if (!function_exists('hw_author_dashboard_ensure_studio_page')) {
    function hw_author_dashboard_ensure_studio_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }

        $stored_id = (int) get_option('hw_studio_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_type === 'page' && $stored->post_status === 'publish') {
                return;
            }
        }

        $existing = get_page_by_path('studio', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post([
                    'ID' => $existing->ID,
                    'post_status' => 'publish',
                ]);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_author_dashboard')) {
                wp_update_post([
                    'ID' => $existing->ID,
                    'post_content' => '[hearthwrite_author_dashboard]',
                ]);
            }
            update_option('hw_studio_page_id', $existing->ID);
            return;
        }

        $page_id = wp_insert_post([
            'post_title' => 'Writing Studio',
            'post_name' => 'studio',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_author_dashboard]',
        ], true);

        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_studio_page_id', (int) $page_id);
            flush_rewrite_rules(false);
        }
    }
}
add_action('init', 'hw_author_dashboard_ensure_studio_page', 12);

add_filter('the_content', static function ($content) {
    // Nested the_content (e.g. Almanac embedding a guide) must not re-inject Studio.
    if (!empty($GLOBALS['hw_author_dashboard_rendering'])) {
        return $content;
    }
    if (!function_exists('hw_author_dashboard_is_studio_page') || !hw_author_dashboard_is_studio_page()) {
        return $content;
    }
    if (has_shortcode((string) $content, 'hearthwrite_author_dashboard')) {
        return $content;
    }
    return do_shortcode('[hearthwrite_author_dashboard]');
}, 8);
