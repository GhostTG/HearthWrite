<?php
/**
 * Hearthwrite Author Dashboard — core story metrics, KPIs, rows, activity, and momentum data helpers.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   DATA HELPERS
============================================================ */

if (!function_exists('hw_author_dashboard_format_number')) {
    /**
     * @param mixed $value
     * @return mixed
     */
    function hw_author_dashboard_format_number($value) {
        return number_format_i18n(max(0, (int) $value));
    }
}

if (!function_exists('hw_author_dashboard_get_author_story_ids')) {
    /**
     * @return int[]
     * @param mixed $user_id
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
    /**
     * @param mixed $story_id
     * @return mixed
     */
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
    /**
     * @param mixed $story_id
     * @return mixed
     */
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
    /**
     * @param mixed $story_id
     * @return mixed
     */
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
    /**
     * @param mixed $story_id
     * @return mixed
     */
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
    /**
     * @param mixed $story_id
     * @return mixed
     */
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
    /**
     * @param array<mixed> $story_ids
     * @return mixed
     */
    function hw_author_dashboard_get_total_reads(array $story_ids) {
        $total = 0;
        foreach ($story_ids as $story_id) {
            $total += hw_author_dashboard_story_reads($story_id);
        }
        return (int) apply_filters('hw_author_dashboard_total_reads', $total, $story_ids);
    }
}

if (!function_exists('hw_author_dashboard_get_total_followers')) {
    /**
     * @param array<mixed> $story_ids
     * @return mixed
     */
    function hw_author_dashboard_get_total_followers(array $story_ids) {
        $total = 0;
        foreach ($story_ids as $story_id) {
            $total += hw_author_dashboard_story_followers($story_id);
        }
        return (int) apply_filters('hw_author_dashboard_total_followers', $total, $story_ids);
    }
}

if (!function_exists('hw_author_dashboard_get_total_comments')) {
    /**
     * @param array<mixed> $story_ids
     * @return mixed
     */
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
     * @param array<mixed> $story_ids
     * @return mixed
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
    /**
     * @param mixed $user_id
     * @return mixed
     */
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
     * @param mixed $user_id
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
    /**
     * @param mixed $user_id
     * @return mixed
     */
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
     * @param array<mixed> $kpis
     * @param array<mixed> $story_rows
     * @param mixed $user_id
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
