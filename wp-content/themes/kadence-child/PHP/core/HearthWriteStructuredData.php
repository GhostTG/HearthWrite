<?php
/**
 * JSON-LD structured data for stories, chapters, and discovery pages.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_structured_data_print')) {
    function hw_structured_data_print(array $graph) {
        if (!$graph) {
            return;
        }
        echo '<script type="application/ld+json">' . wp_json_encode(
            ['@context' => 'https://schema.org', '@graph' => $graph],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . '</script>' . "\n";
    }
}

add_action('wp_head', static function () {
    if (is_admin()) {
        return;
    }
    if (function_exists('hw_seo_is_private_surface') && hw_seo_is_private_surface()) {
        return;
    }
    $graph = [];

    if (is_singular('story')) {
        $id = (int) get_the_ID();
        $author_id = (int) get_post_field('post_author', $id);
        $author_obj = [
            '@type' => 'Person',
            'name' => (string) get_the_author_meta('display_name', $author_id),
        ];
        if (function_exists('hw_profile_url_for_user') && $author_id > 0) {
            $profile_url = (string) hw_profile_url_for_user($author_id);
            if ($profile_url !== '') {
                $author_obj['url'] = $profile_url;
            }
        }
        $desc = function_exists('hw_story_synopsis_text')
            ? trim(wp_strip_all_tags((string) hw_story_synopsis_text($id)))
            : trim(wp_strip_all_tags((string) get_the_excerpt($id)));
        $book = [
            '@type' => 'Book',
            '@id' => get_permalink($id) . '#book',
            'name' => get_the_title($id),
            'url' => get_permalink($id),
            'datePublished' => get_the_date('c', $id),
            'dateModified' => get_the_modified_date('c', $id),
            'author' => $author_obj,
        ];
        if ($desc !== '') {
            $book['description'] = $desc;
        }
        $cover_url = get_the_post_thumbnail_url($id, 'large');
        if (is_string($cover_url) && $cover_url !== '') {
            $book['image'] = $cover_url;
        }
        $genre_names = wp_get_object_terms($id, 'genre', ['fields' => 'names']);
        if (is_array($genre_names) && !empty($genre_names)) {
            $book['genre'] = array_values(array_map('strval', $genre_names));
        }
        $rating_val = (float) get_post_meta($id, 'rating_weighted', true);
        $rating_cnt = max(0, (int) get_post_meta($id, 'rating_count', true));
        if ($rating_val > 0 && $rating_cnt > 0) {
            $book['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => round($rating_val, 2),
                'ratingCount' => $rating_cnt,
                'bestRating' => 5,
                'worstRating' => 1,
            ];
        }
        $graph[] = $book;
    }

    if (is_singular('chapter')) {
        $id = (int) get_the_ID();
        $story_id = function_exists('hw_chapter_get_story_id')
            ? (int) hw_chapter_get_story_id($id)
            : (int) get_post_meta($id, 'story', true);
        if ($story_id <= 0) {
            $story_id = (int) get_post_meta($id, 'story_id', true);
        }
        $position = (int) get_post_meta($id, 'chapter_number', true);
        if ($position <= 0) {
            $position = (int) get_post_meta($id, 'hw_chapter_number', true);
        }
        $part = [
            '@type' => 'Article',
            '@id' => get_permalink($id) . '#chapter',
            'name' => get_the_title($id),
            'headline' => get_the_title($id),
            'url' => get_permalink($id),
            'datePublished' => get_the_date('c', $id),
            'dateModified' => get_the_modified_date('c', $id),
        ];
        if ($story_id > 0) {
            $part['isPartOf'] = [
                '@type' => 'Book',
                '@id' => get_permalink($story_id) . '#book',
                'name' => get_the_title($story_id),
                'url' => get_permalink($story_id),
            ];
        }
        if ($position > 0) {
            $part['position'] = $position;
        }
        $graph[] = $part;
    }

    if (function_exists('hw_explore_is_page') && hw_explore_is_page()) {
        $graph[] = [
            '@type' => 'CollectionPage',
            'name' => wp_get_document_title(),
            'url' => home_url(add_query_arg([])),
        ];
    }

    $graph = array_values(array_filter($graph));
    hw_structured_data_print($graph);
}, 20);
