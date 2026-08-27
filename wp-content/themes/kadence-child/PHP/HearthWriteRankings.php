<?php
/**
 * Public Rankings board — vertical lists by L2 discovery score family.
 * Prefer collections/home snapshots; meta query only as cached fallback.
 *
 * Shortcode: [hearthwrite_rankings]
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_rankings_category_defs')) {
    /**
     * Switcher categories — genres/labels from public stats family + Consistency.
     *
     * @return list<array{id:string,label:string,meta:string,snapshot_keys:list<string>,blurb:string}>
     */
    function hw_rankings_category_defs() {
        return [
            [
                'id' => 'momentum',
                'label' => __('Momentum', 'default'),
                'meta' => 'hw_momentum_score',
                'snapshot_keys' => ['trending_ids'],
                'blurb' => __('Who is catching fire right now.', 'default'),
            ],
            [
                'id' => 'popular',
                'label' => __('Popular', 'default'),
                'meta' => 'hw_popularity_score',
                'snapshot_keys' => ['popular_ids'],
                'blurb' => __('Reach and rating quality across the catalog.', 'default'),
            ],
            [
                'id' => 'consistency',
                'label' => __('Consistency', 'default'),
                'meta' => 'hw_consistency_score',
                'snapshot_keys' => ['consistently_updated_ids'],
                'blurb' => __('Reliable update cadence and publishing rhythm.', 'default'),
            ],
            [
                'id' => 'hidden_gem',
                'label' => __('Hidden Gem', 'default'),
                'meta' => 'hw_hidden_gem_score',
                'snapshot_keys' => ['hidden_gem_ids'],
                'blurb' => __('Strong quality with quieter reach.', 'default'),
            ],
            [
                'id' => 'bingeable',
                'label' => __('Bingeable', 'default'),
                'meta' => 'hw_bingeability_score',
                'snapshot_keys' => ['bingeable_ids'],
                'blurb' => __('Readers keep going chapter after chapter.', 'default'),
            ],
            [
                'id' => 'acclaim',
                'label' => __('Critically Acclaimed', 'default'),
                'meta' => 'hw_critical_score',
                'snapshot_keys' => ['critically_acclaimed_ids'],
                'blurb' => __('Ratings strength and recommendations.', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_rankings_board_filter_ids')) {
    /**
     * Rankings board uses a softer bar than homepage/explore discovery shelves:
     * published stories with a title, while still blocking import/originality gates.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    function hw_rankings_board_filter_ids(array $ids) {
        $out = [];
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id <= 0 || get_post_type($id) !== 'story' || get_post_status($id) !== 'publish') {
                continue;
            }
            $title = get_the_title($id);
            if ($title === '' || $title === __('(no title)')) {
                continue;
            }
            if (function_exists('hw_story_is_import') && hw_story_is_import($id)) {
                $own = function_exists('hw_publish_gate_import_ownership')
                    ? hw_publish_gate_import_ownership($id)
                    : ['ok' => true];
                if (empty($own['ok'])) {
                    continue;
                }
            }
            $orig = sanitize_key((string) get_post_meta($id, 'hw_originality_status', true));
            if ($orig === 'blocked') {
                continue;
            }
            $out[] = $id;
        }
        return apply_filters('hw_rankings_board_filter_ids', $out, $ids);
    }
}

if (!function_exists('hw_rankings_resolve_ids_for_category')) {
    /**
     * Snapshot-first ID list; always fill up to $limit via meta (so ranks 4+ exist).
     *
     * @return list<int>
     */
    function hw_rankings_resolve_ids_for_category(array $def, $limit = 20) {
        $limit = max(8, min(40, (int) $limit));
        $ids = [];

        $try_keys = (array) ($def['snapshot_keys'] ?? []);
        $snaps = [];
        if (function_exists('hw_collections_get_snapshot')) {
            $snaps[] = hw_collections_get_snapshot();
        }
        if (function_exists('hw_home_get_snapshot')) {
            $snaps[] = hw_home_get_snapshot();
        }
        foreach ($snaps as $snap) {
            if (!is_array($snap)) {
                continue;
            }
            foreach ($try_keys as $key) {
                $chunk = isset($snap[$key]) ? (array) $snap[$key] : [];
                foreach ($chunk as $sid) {
                    $sid = absint($sid);
                    if ($sid > 0) {
                        $ids[] = $sid;
                    }
                }
                if ($ids) {
                    break 2;
                }
            }
        }

        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        if (function_exists('hw_rankings_board_filter_ids')) {
            $ids = hw_rankings_board_filter_ids($ids);
        }
        if (count($ids) >= $limit) {
            return array_slice($ids, 0, $limit);
        }

        $meta = sanitize_key((string) ($def['meta'] ?? ''));
        $cat = sanitize_key((string) ($def['id'] ?? 'momentum'));
        $need = $limit - count($ids);
        if ($meta === '' || $need <= 0) {
            return array_slice($ids, 0, $limit);
        }

        $cache_key = 'hw_rankings_meta_fill_' . $cat . '_v3';
        $cached = get_transient($cache_key);
        $fill = [];
        if (is_array($cached) && !empty($cached)) {
            $fill = array_values(array_filter(array_map('absint', $cached)));
        } else {
            $q = new WP_Query([
                'post_type' => 'story',
                'post_status' => 'publish',
                'posts_per_page' => $limit * 2,
                'orderby' => 'meta_value_num',
                'meta_key' => $meta,
                'order' => 'DESC',
                'fields' => 'ids',
                'no_found_rows' => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);
            $fill = array_values(array_filter(array_map('absint', $q->posts ?: [])));
            if (function_exists('hw_rankings_board_filter_ids')) {
                $fill = hw_rankings_board_filter_ids($fill);
            }
            // Secondary fill: any published stories if meta shelf is thin.
            if (count($fill) < $limit) {
                $q2 = new WP_Query([
                    'post_type' => 'story',
                    'post_status' => 'publish',
                    'posts_per_page' => $limit * 2,
                    'orderby' => 'date',
                    'order' => 'DESC',
                    'fields' => 'ids',
                    'no_found_rows' => true,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                    'post__not_in' => $fill,
                ]);
                $extra = array_values(array_filter(array_map('absint', $q2->posts ?: [])));
                if (function_exists('hw_rankings_board_filter_ids')) {
                    $extra = hw_rankings_board_filter_ids($extra);
                }
                $fill = array_values(array_unique(array_merge($fill, $extra)));
            }
            set_transient($cache_key, $fill, 20 * MINUTE_IN_SECONDS);
        }

        foreach ($fill as $sid) {
            if (in_array($sid, $ids, true)) {
                continue;
            }
            $ids[] = $sid;
            if (count($ids) >= $limit) {
                break;
            }
        }

        return array_slice($ids, 0, $limit);
    }
}

if (!function_exists('hw_rankings_story_genres')) {
    /**
     * @return list<string>
     */
    function hw_rankings_story_genres($story_id, $limit = 3) {
        $story_id = absint($story_id);
        $limit = max(1, min(5, (int) $limit));
        $terms = get_the_terms($story_id, 'genre');
        if (empty($terms) || is_wp_error($terms)) {
            return [];
        }
        $names = [];
        foreach ($terms as $term) {
            $name = trim((string) ($term->name ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
            if (count($names) >= $limit) {
                break;
            }
        }
        return $names;
    }
}

if (!function_exists('hw_rankings_build_rows')) {
    /**
     * @param list<int> $ids
     * @return list<array<string,mixed>>
     */
    function hw_rankings_build_rows(array $ids, $meta_key) {
        $meta_key = sanitize_key((string) $meta_key);
        $ids = array_values(array_filter(array_map('absint', $ids)));
        if (!$ids) {
            return [];
        }
        if (function_exists('update_postmeta_cache')) {
            update_postmeta_cache($ids);
        }
        if (function_exists('update_object_term_cache')) {
            update_object_term_cache($ids, 'story');
        }
        $rows = [];
        $max_score = 0.0;
        foreach ($ids as $sid) {
            $card = function_exists('hw_home_get_story_card_data')
                ? hw_home_get_story_card_data($sid)
                : null;
            if (!$card) {
                continue;
            }
            $score = (float) get_post_meta($sid, $meta_key, true);
            if ($score > $max_score) {
                $max_score = $score;
            }
            $genres = hw_rankings_story_genres($sid, 3);
            if (!$genres && !empty($card['genre'])) {
                $genres = [(string) $card['genre']];
            }
            $cover = function_exists('hw_ad_get_story_cover_url')
                ? trim((string) hw_ad_get_story_cover_url($sid))
                : trim((string) ($card['cover'] ?? ''));
            if ($cover === '') {
                $thumb = get_the_post_thumbnail_url($sid, 'large');
                $cover = is_string($thumb) ? trim($thumb) : '';
            }
            $card['cover'] = $cover;
            $card['has_cover'] = ($cover !== '');
            $card['score'] = round($score, 1);
            $card['genres'] = $genres;
            $card['rating'] = isset($card['rating']) ? (float) $card['rating'] : (float) get_post_meta($sid, 'rating_weighted', true);
            $card['views'] = isset($card['views'])
                ? (int) $card['views']
                : (function_exists('hw_get_int_meta')
                    ? (int) hw_get_int_meta($sid, 'total_views')
                    : max(0, (int) get_post_meta($sid, 'total_views', true)));
            if (!isset($card['excerpt']) || trim((string) $card['excerpt']) === '') {
                $card['excerpt'] = has_excerpt($sid)
                    ? (string) get_the_excerpt($sid)
                    : (string) wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $sid)), 28);
            }
            $comments = (int) get_post_meta($sid, 'hw_story_comment_count', true);
            if ($comments <= 0) {
                $comments = (int) get_comments_number($sid);
            }
            $card['comments'] = max(0, $comments);
            $rows[] = $card;
        }
        if ($max_score <= 0) {
            $max_score = 100.0;
        }
        foreach ($rows as $i => $row) {
            $rows[$i]['rank'] = $i + 1;
            $rows[$i]['bar'] = min(100, max(6, round(((float) $row['score'] / $max_score) * 100)));
            if (!isset($rows[$i]['rating'])) {
                $rows[$i]['rating'] = 0.0;
            }
            if (!isset($rows[$i]['views'])) {
                $rows[$i]['views'] = 0;
            }
        }
        return $rows;
    }
}

if (!function_exists('hw_rankings_format_count')) {
    /**
     * Compact count for standings (e.g. 2.4K).
     */
    function hw_rankings_format_count($n) {
        $n = max(0, (int) $n);
        if ($n >= 1000000) {
            return rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M';
        }
        if ($n >= 1000) {
            return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K';
        }
        return (string) $n;
    }
}

if (!function_exists('hw_rankings_format_likes')) {
    /** @deprecated Use hw_rankings_format_count */
    function hw_rankings_format_likes($n) {
        return hw_rankings_format_count($n);
    }
}

if (!function_exists('hw_rankings_enqueue_assets')) {
    function hw_rankings_enqueue_assets() {
        if (!is_singular('page')) {
            return;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return;
        }
        $load = ($post->post_name === 'rankings')
            || has_shortcode((string) $post->post_content, 'hearthwrite_rankings');
        if (!$load) {
            return;
        }
        $css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteRankings.css';
        $js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteRankings.js';
        $deps = [];
        if (wp_style_is('kchw-hw-design-tokens', 'registered')) {
            $deps[] = 'kchw-hw-design-tokens';
        }
        if (wp_style_is('kchw-hw-fonts', 'registered')) {
            $deps[] = 'kchw-hw-fonts';
        }
        if (is_readable($css)) {
            wp_enqueue_style(
                'hw-rankings',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteRankings.css',
                $deps,
                (string) filemtime($css)
            );
        }
        if (is_readable($js)) {
            wp_enqueue_script(
                'hw-rankings',
                trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteRankings.js',
                [],
                (string) filemtime($js),
                true
            );
            $titles = function_exists('hw_seo_rankings_title_map')
                ? hw_seo_rankings_title_map()
                : [];
            wp_localize_script('hw-rankings', 'hwRankingsSeo', function_exists('hw_seo_client_payload')
                ? hw_seo_client_payload($titles)
                : [
                    'siteName' => (string) get_bloginfo('name', 'display'),
                    'sep' => '-',
                    'titles' => $titles,
                ]);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_rankings_enqueue_assets', 40);

if (!function_exists('hw_rankings_is_board_page')) {
    /**
     * True on the Rankings page (slug or shortcode).
     */
    function hw_rankings_is_board_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        return ($post->post_name === 'rankings')
            || has_shortcode((string) $post->post_content, 'hearthwrite_rankings');
    }
}

add_filter('body_class', static function ($classes) {
    if (hw_rankings_is_board_page()) {
        $classes[] = 'hw-rk-page';
        $classes[] = 'hw-hide-entry-title';
        if (hw_rankings_hearth_wash_enabled()) {
            $classes[] = 'hw-rk-hearth-wash';
        }
    }
    return $classes;
});

if (!function_exists('hw_rankings_hearth_wash_enabled')) {
    /**
     * Hearth Wash atmosphere on Rankings (podium hall).
     * Revert: define HW_RK_HEARTH_WASH as false, or:
     *   add_filter( 'hw_rankings_hearth_wash_enabled', '__return_false' );
     */
    function hw_rankings_hearth_wash_enabled() {
        if (defined('HW_RK_HEARTH_WASH')) {
            return (bool) HW_RK_HEARTH_WASH;
        }
        // Watercolor / Hearth Wash paused — basic brown page chrome until a plate is locked.
        return (bool) apply_filters('hw_rankings_hearth_wash_enabled', false);
    }
}

if (!function_exists('hw_rankings_render_page_wash')) {
    /**
     * Fixed full-viewport wash — must not live inside .hw-rk (max-width clips it).
     */
    function hw_rankings_render_page_wash() {
        static $rendered = false;
        if ($rendered || is_admin()) {
            return;
        }
        if (!function_exists('hw_rankings_is_board_page') || !hw_rankings_is_board_page()) {
            return;
        }
        if (!hw_rankings_hearth_wash_enabled()) {
            return;
        }

        $base = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $pick = static function ($rels) use ($base, $uri) {
            foreach ((array) $rels as $rel) {
                $rel = ltrim((string) $rel, '/');
                $path = $base . $rel;
                if (!is_readable($path)) {
                    continue;
                }
                return $uri . $rel . '?ver=' . rawurlencode((string) filemtime($path));
            }
            return '';
        };

        // True Rankings B original (first draft you chose) — not soft mid-edit, not vivid alt.
        $plate = $pick([
            'assets/rankings/hw-rk-page-atmosphere.png',
            'assets/rankings/hw-rk-hearth-wash-atmosphere.png',
            'assets/design-kit-v2/mockups/mockup-hearth-wash-rankings-b-original.png',
            'assets/design-kit-v2/mockups/mockup-hearth-wash-rankings-b.png',
        ]);
        if ($plate === '') {
            return;
        }
        $rendered = true;
        echo '<div class="hw-rk-page-wash" aria-hidden="true">';
        echo '<img class="hw-rk-page-wash__plate" src="' . esc_url($plate) . '" alt="" decoding="async" loading="eager" />';
        echo '<div class="hw-rk-page-wash__veil"></div>';
        echo '</div>';
    }
}
add_action('wp_body_open', 'hw_rankings_render_page_wash', 3);
add_action('wp_footer', 'hw_rankings_render_page_wash', 9998);

if (!function_exists('hw_rankings_asset_url')) {
    /**
     * Recraft podium / list chrome under theme assets/rankings/.
     */
    function hw_rankings_asset_url($filename) {
        $filename = ltrim((string) $filename, '/');
        if ($filename === '') {
            return '';
        }
        $path = trailingslashit(get_stylesheet_directory()) . 'assets/rankings/' . $filename;
        if (!is_readable($path)) {
            return '';
        }
        $url = trailingslashit(get_stylesheet_directory_uri()) . 'assets/rankings/' . $filename;
        $ver = (string) filemtime($path);
        return $ver !== '' ? add_query_arg('ver', $ver, $url) : $url;
    }
}

if (!function_exists('hw_rankings_make_dummy_row')) {
    /**
     * Placeholder standing when a board is thin.
     *
     * @return array<string,mixed>
     */
    function hw_rankings_make_dummy_row($rank) {
        $rank = max(1, (int) $rank);
        return [
            'id' => 0,
            'rank' => $rank,
            'title' => __('Awaiting challenger', 'default'),
            'author' => __('Open seat', 'default'),
            'url' => '#',
            'cover' => '',
            'has_cover' => false,
            'score' => 0.0,
            'bar' => 8,
            'rating' => 0.0,
            'views' => 0,
            'comments' => 0,
            'excerpt' => '',
            'genres' => [],
            'is_dummy' => true,
        ];
    }
}

if (!function_exists('hw_rankings_next_refresh_label')) {
    /**
     * Human countdown until next daily rankings refresh (local midnight).
     */
    function hw_rankings_next_refresh_label() {
        $now = (int) current_time('timestamp');
        $next = (int) strtotime('tomorrow midnight', $now);
        if ($next <= $now) {
            $next = $now + DAY_IN_SECONDS;
        }
        $delta = max(0, $next - $now);
        $d = (int) floor($delta / DAY_IN_SECONDS);
        $h = (int) floor(($delta % DAY_IN_SECONDS) / HOUR_IN_SECONDS);
        $m = (int) floor(($delta % HOUR_IN_SECONDS) / MINUTE_IN_SECONDS);
        if ($d > 0) {
            return sprintf(
                /* translators: 1: days, 2: hours, 3: minutes */
                __('Next update in %1$dd %2$dh %3$dm', 'default'),
                $d,
                $h,
                $m
            );
        }
        return sprintf(
            /* translators: 1: hours, 2: minutes */
            __('Next update in %1$dh %2$dm', 'default'),
            $h,
            $m
        );
    }
}

if (!function_exists('hw_rankings_icon_svg')) {
    /**
     * Inline SVG icons for ranking cards.
     *
     * @param string $name star|eye|chat|bookmark|chart|trophy|check|crown
     */
    function hw_rankings_icon_svg($name) {
        $name = sanitize_key((string) $name);
        $svgs = [
            'star' => '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="currentColor"><path d="M12 2.6l2.7 5.5 6.1.9-4.4 4.3 1 6.1L12 16.5 6.6 19.4l1-6.1L3.2 9l6.1-.9L12 2.6z"/></svg>',
            'eye' => '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12s-3.5 6.5-9.5 6.5S2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.6"/></svg>',
            'chat' => '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 18.5V7.8A2.8 2.8 0 0 1 7.8 5h8.4A2.8 2.8 0 0 1 19 7.8v5.4a2.8 2.8 0 0 1-2.8 2.8H9.2L5 18.5z"/></svg>',
            'bookmark' => '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 4.5h10a1 1 0 0 1 1 1V20l-6-3.2L6 20V5.5a1 1 0 0 1 1-1z"/></svg>',
            'chart' => '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16M7 16V9m5 7V5m5 11v-4"/></svg>',
            'trophy' => '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M8 4h8v3a4 4 0 0 1-8 0V4zm-3 1h3m10 0h3M6 5a3 3 0 0 0 3 3M18 5a3 3 0 0 1-3 3M10 14h4v2.5a2 2 0 0 1-2 2h0a2 2 0 0 1-2-2V14zm-1 7h6"/></svg>',
            'check' => '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" fill="currentColor"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm-1.2 13.3-3.4-3.4 1.4-1.4 2 2 4.4-4.4 1.4 1.4-5.8 5.8z"/></svg>',
            'crown' => '<svg viewBox="0 0 24 24" width="22" height="18" aria-hidden="true" fill="currentColor"><path d="M3.5 16.5 5 8l4.2 3.2L12 5.5l2.8 5.7L19 8l1.5 8.5H3.5zM5 18.5h14v1.5H5z"/></svg>',
        ];
        return isset($svgs[$name]) ? $svgs[$name] : '';
    }
}

if (!function_exists('hw_rankings_pad_rows')) {
    /**
     * Ensure podium + list look complete while catalogs fill in.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    function hw_rankings_pad_rows(array $rows, $target = 12) {
        $target = max(3, min(24, (int) $target));
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = $row;
        }
        $n = count($out);
        for ($i = $n; $i < $target; $i++) {
            $out[] = hw_rankings_make_dummy_row($i + 1);
        }
        foreach ($out as $i => $row) {
            $out[$i]['rank'] = $i + 1;
            if (empty($out[$i]['bar']) && empty($out[$i]['is_dummy'])) {
                $out[$i]['bar'] = 40;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_rankings_render_cover')) {
    /**
     * @param array<string,mixed> $row
     */
    function hw_rankings_render_cover(array $row, $link_class, $img_class, $sizes = '280') {
        $is_dummy = !empty($row['is_dummy']);
        $url = (string) ($row['url'] ?? '#');
        $title = (string) ($row['title'] ?? __('Story', 'default'));
        $cover = (string) ($row['cover'] ?? '');
        $has_cover = !$is_dummy && !empty($row['has_cover']) && $cover !== '';
        $tag = ($is_dummy || $url === '#' || $url === '') ? 'div' : 'a';
        $href = ($tag === 'a') ? ' href="' . esc_url($url) . '"' : '';
        ob_start();
        ?>
        <<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="<?php echo esc_attr($link_class . ($has_cover ? '' : ' hw-rk__cover-link--empty') . ($is_dummy ? ' is-dummy' : '')); ?>"<?php echo $href; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
            <?php if ($has_cover) : ?>
                <img class="<?php echo esc_attr($img_class); ?>" src="<?php echo esc_url($cover); ?>" alt="" loading="lazy" width="<?php echo esc_attr((string) $sizes); ?>" height="<?php echo esc_attr((string) ((int) $sizes * 1.5)); ?>" />
            <?php else : ?>
                <span class="hw-rk__cover-placeholder<?php echo $is_dummy ? ' hw-rk__cover-placeholder--seat' : ''; ?>" aria-hidden="true">
                    <span class="hw-rk__cover-placeholder__mark"><?php echo $is_dummy ? '·' : 'HW'; ?></span>
                    <span class="hw-rk__cover-placeholder__label"><?php echo $is_dummy ? esc_html__('Open seat', 'default') : esc_html__('No cover', 'default'); ?></span>
                </span>
            <?php endif; ?>
            <?php if ($tag === 'a') : ?>
                <span class="screen-reader-text"><?php echo esc_html($title); ?></span>
            <?php endif; ?>
        </<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_rankings_render_stage_tile')) {
    /**
     * Ember Stage v2 — glass slab tile on the circular platform.
     *
     * @param array<string,mixed> $row
     */
    function hw_rankings_render_stage_tile(array $row) {
        $rank = max(1, min(3, (int) ($row['rank'] ?? 0)));
        $is_dummy = !empty($row['is_dummy']);
        $crown = ($rank === 1) ? hw_rankings_asset_url('rk-crown-champ.svg') : '';
        if ($rank === 1 && !$crown) {
            $crown = hw_rankings_asset_url('rk-crown-2d-gold.svg');
        }
        ob_start();
        ?>
        <article
            class="hw-rk__stage-tile hw-rk__stage-tile--<?php echo esc_attr((string) $rank); ?><?php echo $is_dummy ? ' is-dummy' : ''; ?>"
            aria-label="<?php echo esc_attr(sprintf(/* translators: %d: rank number */ __('Rank %d', 'default'), $rank)); ?>"
        >
            <?php if ($rank === 1) : ?>
                <div class="hw-rk__stage-tile__halo" aria-hidden="true"></div>
            <?php endif; ?>
            <div class="hw-rk__stage-tile__head">
                <?php if ($crown) : ?>
                    <img class="hw-rk__stage-tile__crown" src="<?php echo esc_url($crown); ?>" alt="" width="44" height="32" decoding="async" />
                <?php endif; ?>
                <span class="hw-rk__stage-tile__rank" aria-hidden="true"><?php echo esc_html((string) $rank); ?></span>
            </div>
            <div class="hw-rk__stage-tile__body">
                <div class="hw-rk__stage-tile__glass">
                    <?php
                    echo hw_rankings_render_cover( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        $row,
                        'hw-rk__stage-tile__cover',
                        'hw-rk__stage-tile__img',
                        $rank === 1 ? '208' : '164'
                    );
                    ?>
                </div>
                <div class="hw-rk__stage-tile__foot" aria-hidden="true"></div>
            </div>
        </article>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_rankings_render_stage_rim')) {
    /**
     * Title / author on the front lip of the stage disk (mockup layout).
     *
     * @param array<string,mixed> $row
     */
    function hw_rankings_render_stage_rim(array $row) {
        $rank = max(1, min(3, (int) ($row['rank'] ?? 0)));
        $title = (string) ($row['title'] ?? __('Story', 'default'));
        $author = (string) ($row['author'] ?? '');
        $url = (string) ($row['url'] ?? '#');
        $is_dummy = !empty($row['is_dummy']);
        ob_start();
        ?>
        <div class="hw-rk__stage-rim hw-rk__stage-rim--<?php echo esc_attr((string) $rank); ?>">
            <?php if ($is_dummy) : ?>
                <span class="hw-rk__stage-rim__title"><?php echo esc_html($title); ?></span>
            <?php else : ?>
                <a class="hw-rk__stage-rim__title" href="<?php echo esc_url($url); ?>"><?php echo esc_html($title); ?></a>
            <?php endif; ?>
            <?php if ($author !== '') : ?>
                <span class="hw-rk__stage-rim__author"><?php echo esc_html($author); ?></span>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_rankings_render_ember_book')) {
    /**
     * @param array<string,mixed> $row
     */
    function hw_rankings_render_ember_book(array $row) {
        return hw_rankings_render_stage_tile($row);
    }
}

if (!function_exists('hw_rankings_render_ember_caption')) {
    /**
     * Title / author etched on the front face of the circular stage.
     *
     * @param array<string,mixed> $row
     */
    function hw_rankings_render_ember_caption(array $row) {
        $rank = max(1, min(3, (int) ($row['rank'] ?? 0)));
        $title = (string) ($row['title'] ?? __('Story', 'default'));
        $author = (string) ($row['author'] ?? '');
        $url = (string) ($row['url'] ?? '#');
        $is_dummy = !empty($row['is_dummy']);
        ob_start();
        ?>
        <div class="hw-rk__ember-caption hw-rk__ember-caption--<?php echo esc_attr((string) $rank); ?>">
            <?php if ($is_dummy) : ?>
                <span class="hw-rk__ember-caption__title"><?php echo esc_html($title); ?></span>
            <?php else : ?>
                <a class="hw-rk__ember-caption__title" href="<?php echo esc_url($url); ?>"><?php echo esc_html($title); ?></a>
            <?php endif; ?>
            <?php if ($author !== '') : ?>
                <span class="hw-rk__ember-caption__author"><?php echo esc_html($author); ?></span>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_rankings_render_podium_slot')) {
    /**
     * Legacy wrapper — Ember Stage uses hw_rankings_render_ember_book.
     *
     * @param array<string,mixed> $row
     */
    function hw_rankings_render_podium_slot(array $row) {
        return hw_rankings_render_ember_book($row);
    }
}

if (!function_exists('hw_rankings_render_list_card')) {
    /**
     * Editorial ranking card — rank | cover | story | stats.
     *
     * @param array<string,mixed> $row
     */
    function hw_rankings_render_list_card(array $row, $index = 0) {
        $rank = (int) ($row['rank'] ?? 0);
        $url = (string) ($row['url'] ?? '#');
        $title = (string) ($row['title'] ?? __('Story', 'default'));
        $author = (string) ($row['author'] ?? '');
        $rating = (float) ($row['rating'] ?? 0);
        $views = (int) ($row['views'] ?? 0);
        $comments = (int) ($row['comments'] ?? 0);
        $excerpt = trim((string) ($row['excerpt'] ?? ''));
        $is_dummy = !empty($row['is_dummy']);
        $genres = isset($row['genres']) && is_array($row['genres']) ? $row['genres'] : [];
        $delta = isset($row['delta']) ? (int) $row['delta'] : null;
        $is_new = !empty($row['is_new']);
        $is_top = (!$is_dummy && $rank >= 1 && $rank <= 3);
        $card_class = 'hw-rk__card';
        if ($is_top) {
            $card_class .= ' hw-rk__card--top hw-rk__card--rank-' . $rank;
        }
        if ($rank === 1) {
            $card_class .= ' hw-rk__card--champ';
        }
        if ($is_dummy) {
            $card_class .= ' is-dummy';
        }
        $crown = '';
        if ($is_top) {
            if ($rank === 1) {
                $crown = hw_rankings_asset_url('rk-crown-champ.svg');
                if (!$crown) {
                    $crown = hw_rankings_asset_url('rk-crown-2d-gold.svg');
                }
            } elseif ($rank === 2) {
                $crown = hw_rankings_asset_url('rk-crown-2d-silver.svg');
            } elseif ($rank === 3) {
                $crown = hw_rankings_asset_url('rk-crown-2d-bronze.svg');
            }
        }
        $cover_size = ($rank === 1 && !$is_dummy) ? '140' : (($rank <= 3 && !$is_dummy) ? '128' : '120');
        ob_start();
        ?>
        <article
            class="<?php echo esc_attr($card_class); ?>"
            role="listitem"
            style="--hw-rk-i:<?php echo esc_attr((string) (int) $index); ?>"
        >
            <div class="hw-rk__card-rank">
                <?php if ($crown) : ?>
                    <img class="hw-rk__card-crown" src="<?php echo esc_url($crown); ?>" alt="" width="28" height="20" decoding="async" />
                <?php elseif ($rank === 1 && !$is_dummy) : ?>
                    <span class="hw-rk__card-crown hw-rk__card-crown--svg"><?php echo hw_rankings_icon_svg('crown'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <?php endif; ?>
                <?php if ($is_top) : ?>
                    <span class="hw-rk__card-rank-kicker"><?php echo esc_html($rank === 1 ? __('1st', 'default') : ($rank === 2 ? __('2nd', 'default') : __('3rd', 'default'))); ?></span>
                <?php endif; ?>
                <span class="hw-rk__card-rank-num" aria-hidden="true"><?php echo esc_html((string) $rank); ?></span>
                <span class="screen-reader-text"><?php echo esc_html(sprintf(/* translators: %d: rank */ __('Rank %d', 'default'), $rank)); ?></span>
                <?php if ($is_new) : ?>
                    <span class="hw-rk__card-delta hw-rk__card-delta--new"><?php esc_html_e('NEW', 'default'); ?></span>
                <?php elseif ($delta !== null && $delta > 0) : ?>
                    <span class="hw-rk__card-delta hw-rk__card-delta--up">▲ <?php echo esc_html((string) $delta); ?></span>
                <?php elseif ($delta !== null && $delta < 0) : ?>
                    <span class="hw-rk__card-delta hw-rk__card-delta--down">▼ <?php echo esc_html((string) abs($delta)); ?></span>
                <?php endif; ?>
            </div>

            <div class="hw-rk__card-cover-wrap">
                <?php
                echo hw_rankings_render_cover( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    $row,
                    'hw-rk__card-cover',
                    'hw-rk__card-cover-img',
                    $cover_size
                );
                ?>
            </div>

            <div class="hw-rk__card-main">
                <?php if ($is_dummy) : ?>
                    <h3 class="hw-rk__card-title"><?php echo esc_html($title); ?></h3>
                <?php else : ?>
                    <h3 class="hw-rk__card-title">
                        <a href="<?php echo esc_url($url); ?>"><?php echo esc_html($title); ?></a>
                    </h3>
                <?php endif; ?>
                <div class="hw-rk__card-byline">
                    <span class="hw-rk__card-by"><?php esc_html_e('by', 'default'); ?></span>
                    <span class="hw-rk__card-author"><?php echo esc_html($author !== '' ? $author : '—'); ?></span>
                    <?php if (!$is_dummy && $author !== '') : ?>
                        <span class="hw-rk__card-verified" title="<?php esc_attr_e('Author', 'default'); ?>"><?php echo hw_rankings_icon_svg('check'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($genres) : ?>
                    <div class="hw-rk__card-tags">
                        <?php foreach (array_slice($genres, 0, 2) as $g) : ?>
                            <span class="hw-rk__card-tag"><?php echo esc_html((string) $g); ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php elseif ($is_dummy) : ?>
                    <div class="hw-rk__card-tags">
                        <span class="hw-rk__card-tag"><?php esc_html_e('Open seat', 'default'); ?></span>
                    </div>
                <?php endif; ?>
                <?php if ($excerpt !== '') : ?>
                    <p class="hw-rk__card-excerpt"><?php echo esc_html(wp_trim_words($excerpt, 28)); ?></p>
                <?php elseif ($is_dummy) : ?>
                    <p class="hw-rk__card-excerpt"><?php esc_html_e('This seat is open. Publish and climb the board.', 'default'); ?></p>
                <?php endif; ?>
            </div>

            <div class="hw-rk__card-aside">
                <?php if (!$is_dummy && $url !== '#' && $url !== '') : ?>
                    <a class="hw-rk__card-bookmark" href="<?php echo esc_url($url); ?>" title="<?php esc_attr_e('Open story', 'default'); ?>">
                        <?php echo hw_rankings_icon_svg('bookmark'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <span class="screen-reader-text"><?php esc_html_e('Open story', 'default'); ?></span>
                    </a>
                <?php else : ?>
                    <span class="hw-rk__card-bookmark is-disabled" aria-hidden="true"><?php echo hw_rankings_icon_svg('bookmark'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <?php endif; ?>
                <ul class="hw-rk__card-stats">
                    <li>
                        <span class="hw-rk__card-stat-icon"><?php echo hw_rankings_icon_svg('star'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <span class="hw-rk__card-stat-val">
                            <?php echo ($is_dummy || $rating <= 0) ? '—' : esc_html(number_format_i18n($rating, 1)); ?>
                        </span>
                        <span class="hw-rk__card-stat-label"><?php esc_html_e('Rating', 'default'); ?></span>
                    </li>
                    <li>
                        <span class="hw-rk__card-stat-icon"><?php echo hw_rankings_icon_svg('eye'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <span class="hw-rk__card-stat-val">
                            <?php echo $is_dummy ? '—' : esc_html(hw_rankings_format_count($views)); ?>
                        </span>
                        <span class="hw-rk__card-stat-label"><?php esc_html_e('Views', 'default'); ?></span>
                    </li>
                    <li>
                        <span class="hw-rk__card-stat-icon"><?php echo hw_rankings_icon_svg('chat'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <span class="hw-rk__card-stat-val">
                            <?php echo $is_dummy ? '—' : esc_html(hw_rankings_format_count($comments)); ?>
                        </span>
                        <span class="hw-rk__card-stat-label"><?php esc_html_e('Comments', 'default'); ?></span>
                    </li>
                </ul>
            </div>
        </article>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_rankings_render_board')) {
    function hw_rankings_render_board() {
        $cats = hw_rankings_category_defs();
        $active = isset($_GET['hw_rank']) ? sanitize_key((string) wp_unslash($_GET['hw_rank'])) : 'momentum';
        $valid_ids = array_map(static function ($c) {
            return $c['id'];
        }, $cats);
        if (!in_array($active, $valid_ids, true)) {
            $active = 'momentum';
        }

        $boards = [];
        foreach ($cats as $def) {
            $ids = hw_rankings_resolve_ids_for_category($def, 24);
            $rows = hw_rankings_build_rows($ids, $def['meta']);
            $boards[$def['id']] = [
                'def' => $def,
                'rows' => hw_rankings_pad_rows($rows, 10),
            ];
        }

        $learn_url = function_exists('hw_guidebook_home_url')
            ? hw_guidebook_home_url()
            : home_url('/guidebook/');
        $explore_url = function_exists('hw_home_explore_url')
            ? hw_home_explore_url()
            : home_url('/explore/');
        $refresh_label = hw_rankings_next_refresh_label();

        ob_start();
        ?>
        <section
            class="hw-rk hw-rk--reader-list"
            data-hw-rankings
            data-active="<?php echo esc_attr($active); ?>"
        >
            <header class="hw-rk__hero">
                <div class="hw-rk__hero-copy">
                    <h1><?php esc_html_e('The Best Stories, Chosen by Readers', 'default'); ?></h1>
                    <p class="hw-rk__lede"><?php esc_html_e('Rankings refresh from community reading, ratings, and discovery signals — not pay-to-win boosts.', 'default'); ?></p>
                </div>
                <aside class="hw-rk__update-card">
                    <span class="hw-rk__update-card__icon" aria-hidden="true"><?php echo hw_rankings_icon_svg('chart'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <p><?php esc_html_e('Scores blend momentum, reach, and quality. Climb by writing stories readers finish and return to.', 'default'); ?></p>
                    <p class="hw-rk__update-card__timer"><?php echo esc_html($refresh_label); ?></p>
                    <a class="hw-rk__update-card__link" href="<?php echo esc_url($learn_url); ?>"><?php esc_html_e('How rankings work', 'default'); ?></a>
                </aside>
            </header>

            <div class="hw-rk__bar" role="tablist" aria-label="<?php esc_attr_e('Ranking categories', 'default'); ?>">
                <?php foreach ($cats as $def) :
                    $is = ($def['id'] === $active);
                    ?>
                    <button
                        type="button"
                        class="hw-rk__tab<?php echo $is ? ' is-active' : ''; ?>"
                        role="tab"
                        aria-selected="<?php echo $is ? 'true' : 'false'; ?>"
                        data-hw-rk-tab="<?php echo esc_attr($def['id']); ?>"
                        id="hw-rk-tab-<?php echo esc_attr($def['id']); ?>"
                        aria-controls="hw-rk-panel-<?php echo esc_attr($def['id']); ?>"
                    >
                        <?php echo esc_html($def['label']); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="hw-rk__panel-stack">
            <?php foreach ($boards as $cat_id => $board) :
                $def = $board['def'];
                $rows = $board['rows'];
                $is = ($cat_id === $active);
                ?>
                <div
                    class="hw-rk__panel<?php echo $is ? ' is-active' : ''; ?>"
                    id="hw-rk-panel-<?php echo esc_attr($cat_id); ?>"
                    role="tabpanel"
                    aria-labelledby="hw-rk-tab-<?php echo esc_attr($cat_id); ?>"
                    data-hw-rk-panel="<?php echo esc_attr($cat_id); ?>"
                    <?php echo $is ? '' : 'hidden'; ?>
                >
                    <p class="hw-rk__panel-blurb"><?php echo esc_html((string) ($def['blurb'] ?? '')); ?></p>
                    <div class="hw-rk__list" role="list">
                        <?php foreach ($rows as $i => $row) {
                            echo hw_rankings_render_list_card($row, $i); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        } ?>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>

            <footer class="hw-rk__cta">
                <span class="hw-rk__cta-icon" aria-hidden="true"><?php echo hw_rankings_icon_svg('trophy'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <p><?php esc_html_e('Think a story deserves to be here? Read, vote, and help shape the rankings.', 'default'); ?></p>
                <a class="hw-rk__cta-btn" href="<?php echo esc_url($explore_url); ?>"><?php esc_html_e('Explore More Stories', 'default'); ?> →</a>
            </footer>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_rankings_shortcode')) {
    function hw_rankings_shortcode() {
        return hw_rankings_render_board();
    }
}
add_shortcode('hearthwrite_rankings', 'hw_rankings_shortcode');

if (!function_exists('hw_rankings_ensure_page')) {
    function hw_rankings_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_rankings_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                if (!has_shortcode((string) $stored->post_content, 'hearthwrite_rankings')) {
                    wp_update_post(['ID' => $stored->ID, 'post_content' => '[hearthwrite_rankings]']);
                }
                return;
            }
        }
        $existing = get_page_by_path('rankings', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_rankings')) {
                wp_update_post(['ID' => $existing->ID, 'post_content' => '[hearthwrite_rankings]']);
            }
            update_option('hw_rankings_page_id', $existing->ID);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => 'Rankings',
            'post_name' => 'rankings',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_rankings]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_rankings_page_id', (int) $page_id);
        }
    }
}
add_action('init', 'hw_rankings_ensure_page', 13);
