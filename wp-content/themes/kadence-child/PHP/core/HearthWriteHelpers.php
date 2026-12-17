<?php
/**
 * Shared Hearthwrite helpers (single source of truth).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_score_to_stored')) {
    /**
     * Clamp a ranking score to 0–100 (2 decimal places) for post meta storage.
     */
    function hw_score_to_stored($value) {
        $v = (float) $value;
        if (!is_finite($v)) {
            $v = 0.0;
        }
        return max(0.0, min(100.0, round($v, 2)));
    }
}

if (!defined('HW_CLASSIC_BASELINE_SCORE')) {
    define('HW_CLASSIC_BASELINE_SCORE', 2.0);
}
if (!defined('HW_CLASSIC_BASELINE_POPULARITY')) {
    define('HW_CLASSIC_BASELINE_POPULARITY', 2.0);
}

if (!function_exists('hw_story_is_classic')) {
    /**
     * True when a story is an imported public-domain classic (Project Gutenberg
     * et al). Detected by the `classics` story_tag term or the import provenance
     * meta, so it also matches older imports that predate the tag.
     *
     * @param int|string $story_id
     * @return bool
     */
    function hw_story_is_classic($story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0) {
            return false;
        }
        $meta = get_post_meta($story_id, 'hw_pd_gutenberg_id', true);
        if ($meta !== '' && $meta !== null && $meta !== false) {
            return true;
        }
        return has_term('classics', 'story_tag', $story_id);
    }
}

if (!function_exists('hw_public_story_badges')) {
    /**
     * Reader-facing discovery badges (plain language, no percentile jargon).
     *
     * @return list<array{slug:string,label:string}>
     */
    function hw_public_story_badges($story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0) {
            return [];
        }
        $badges = [];
        $momentum = (float) get_post_meta($story_id, 'hw_momentum_score', true);
        $hidden = (float) get_post_meta($story_id, 'hw_hidden_gem_score', true);
        $consistency = (float) get_post_meta($story_id, 'hw_consistency_score', true);
        if ($momentum >= 55.0) {
            $badges[] = ['slug' => 'trending', 'label' => __('Trending', 'default')];
        }
        if ($hidden >= 50.0) {
            $badges[] = ['slug' => 'hidden_gem', 'label' => __('Hidden Gem', 'default')];
        }
        if ($consistency >= 55.0) {
            $badges[] = ['slug' => 'consistent', 'label' => __('Consistent', 'default')];
        }
        return $badges;
    }
}

if (!function_exists('hw_public_story_badge_html')) {
    function hw_public_story_badge_html($story_id, $class = 'hw-public-badge') {
        $html = '';
        foreach (hw_public_story_badges($story_id) as $badge) {
            $html .= sprintf(
                '<span class="%s %s--%s">%s</span>',
                esc_attr($class),
                esc_attr($class),
                esc_attr(sanitize_key($badge['slug'])),
                esc_html($badge['label'])
            );
        }
        return $html;
    }
}

if (!function_exists('hw_homepage_catalog_story_count')) {
    function hw_homepage_catalog_story_count() {
        static $count = null;
        if ($count !== null) {
            return $count;
        }
        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => false,
        ]);
        $count = (int) $q->found_posts;
        wp_reset_postdata();
        return $count;
    }
}

if (!function_exists('hw_homepage_genre_entry_tiles')) {
    /**
     * Curated genre doorway tiles for the homepage browse panel.
     *
     * @return list<array{slug:string,bucket:string,name:string,url:string,count:int,icon:string}>
     */
    function hw_homepage_genre_entry_tiles($limit = 8) {
        $limit = max(1, min(12, (int) $limit));
        $source = function_exists('hw_explore_get_genre_source') ? hw_explore_get_genre_source() : ['taxonomy' => 'genre'];
        $tax = (string) ($source['taxonomy'] ?? 'genre');
        if ($tax === '' || !taxonomy_exists($tax)) {
            return [];
        }

        $explore = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('explore', '/explore/')
            : home_url('/explore/');

        // Prefer the same ordered catalog Collections uses so the panel feels complete.
        $preferred = [
            'action' => ['action'],
            'adventure' => ['adventure'],
            'fantasy' => ['fantasy'],
            'sci_fi' => ['science-fiction', 'sci-fi', 'scifi'],
            'romance' => ['romance'],
            'mystery' => ['mystery'],
            'thriller' => ['thriller'],
            'horror' => ['horror'],
            'drama' => ['drama'],
            'comedy' => ['comedy'],
        ];
        if (function_exists('hw_collections_genre_slugs_ordered')) {
            $ordered = hw_collections_genre_slugs_ordered();
            $reordered = [];
            foreach ($ordered as $bucket) {
                if (isset($preferred[$bucket])) {
                    $reordered[$bucket] = $preferred[$bucket];
                }
            }
            if ($reordered) {
                $preferred = $reordered;
            }
        }

        $tiles = [];
        foreach ($preferred as $bucket => $slugs) {
            $term = null;
            foreach ($slugs as $slug) {
                $found = get_term_by('slug', $slug, $tax);
                if ($found instanceof WP_Term) {
                    $term = $found;
                    break;
                }
            }
            if (!$term instanceof WP_Term) {
                continue;
            }
            $icon = function_exists('hw_collections_genre_icon_name')
                ? hw_collections_genre_icon_name($bucket)
                : 'book';
            $tiles[] = [
                'slug' => (string) $term->slug,
                'bucket' => (string) $bucket,
                'name' => function_exists('hw_collections_genre_label')
                    ? hw_collections_genre_label($bucket)
                    : (string) $term->name,
                'url' => add_query_arg('genre', $term->slug, $explore),
                'count' => (int) $term->count,
                'icon' => $icon,
            ];
            if (count($tiles) >= $limit) {
                break;
            }
        }

        // Fallback: fill from live terms if curated map is thin.
        if (count($tiles) < min(4, $limit)) {
            $terms = get_terms([
                'taxonomy' => $tax,
                'hide_empty' => false,
                'number' => $limit,
                'orderby' => 'count',
                'order' => 'DESC',
            ]);
            if (!is_wp_error($terms) && $terms) {
                $seen = array_column($tiles, 'slug');
                foreach ($terms as $term) {
                    if (!$term instanceof WP_Term || in_array((string) $term->slug, $seen, true)) {
                        continue;
                    }
                    $bucket = function_exists('hw_collections_genre_bucket_key')
                        ? hw_collections_genre_bucket_key($term->slug)
                        : sanitize_key((string) $term->slug);
                    $tiles[] = [
                        'slug' => (string) $term->slug,
                        'bucket' => (string) $bucket,
                        'name' => (string) $term->name,
                        'url' => add_query_arg('genre', $term->slug, $explore),
                        'count' => (int) $term->count,
                        'icon' => function_exists('hw_collections_genre_icon_name')
                            ? hw_collections_genre_icon_name($bucket)
                            : 'book',
                    ];
                    if (count($tiles) >= $limit) {
                        break;
                    }
                }
            }
        }

        return $tiles;
    }
}

if (!function_exists('hw_story_health_composite')) {
    /**
     * Single Story Health score (0–100) for Manage hub.
     */
    function hw_story_health_composite($story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0) {
            return ['score' => 0, 'level' => 'unknown', 'label' => __('Unknown', 'default')];
        }
        $gate = function_exists('hw_publish_gate_story') ? hw_publish_gate_story($story_id) : null;
        $blockers = is_array($gate) ? count((array) ($gate['blockers'] ?? [])) : 0;
        $warnings = is_array($gate) ? count((array) ($gate['warnings'] ?? [])) : 0;
        $readers = (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true);
        $momentum = (float) get_post_meta($story_id, 'hw_momentum_score', true);
        $rating = (float) get_post_meta($story_id, 'rating_weighted', true);
        $chapters = function_exists('hw_author_dashboard_story_chapter_count')
            ? (int) hw_author_dashboard_story_chapter_count($story_id)
            : 0;

        $score = 40.0;
        if ($chapters >= 1) {
            $score += 15.0;
        }
        if ($chapters >= 5) {
            $score += 10.0;
        }
        if ($readers > 0) {
            $score += min(15.0, log(max(1, $readers), 10) * 5);
        }
        if ($momentum > 0) {
            $score += min(10.0, $momentum / 10);
        }
        if ($rating > 0) {
            $score += min(10.0, $rating * 2);
        }
        $score -= ($blockers * 25) + ($warnings * 8);
        $score = hw_score_to_stored($score);

        if ($blockers > 0) {
            $level = 'blocked';
            $label = __('Needs attention', 'default');
        } elseif ($score >= 75) {
            $level = 'strong';
            $label = __('Strong', 'default');
        } elseif ($score >= 50) {
            $level = 'steady';
            $label = __('Steady', 'default');
        } else {
            $level = 'building';
            $label = __('Building', 'default');
        }

        return ['score' => $score, 'level' => $level, 'label' => $label];
    }
}

if (!function_exists('hw_plain_display_text')) {
    /**
     * Turn text that WordPress prepared for HTML output (get_the_title() runs
     * wptexturize, so "Doctor's" becomes "Doctor&#8217;s") into plain text for
     * places that render it as text: JSON/AJAX payloads read by JS textContent,
     * React, or input values. Also unwraps titles stored with entities such as
     * "&amp;". Never use the result unescaped inside HTML; escape it on output.
     *
     * @param mixed $text
     * @return string
     */
    function hw_plain_display_text($text) {
        $text = (string) $text;
        if ($text === '' || strpos($text, '&') === false) {
            return $text;
        }
        for ($i = 0; $i < 2; $i++) {
            $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $text) {
                break;
            }
            $text = $decoded;
            if (strpos($text, '&') === false) {
                break;
            }
        }
        return $text;
    }
}
