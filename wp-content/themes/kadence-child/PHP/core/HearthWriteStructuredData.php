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
        $id = get_the_ID();
        $author_id = (int) get_post_field('post_author', $id);
        $graph[] = [
            '@type' => 'Book',
            '@id' => get_permalink($id) . '#book',
            'name' => get_the_title($id),
            'description' => wp_strip_all_tags(get_the_excerpt($id)),
            'url' => get_permalink($id),
            'author' => [
                '@type' => 'Person',
                'name' => get_the_author_meta('display_name', $author_id),
            ],
            'aggregateRating' => ((float) get_post_meta($id, 'rating_weighted', true) > 0) ? [
                '@type' => 'AggregateRating',
                'ratingValue' => (float) get_post_meta($id, 'rating_weighted', true),
                'ratingCount' => max(0, (int) get_post_meta($id, 'rating_count', true)),
                'bestRating' => 5,
                'worstRating' => 1,
            ] : null,
        ];
    }

    if (is_singular('chapter')) {
        $id = get_the_ID();
        $story_id = (int) get_post_meta($id, 'story_id', true);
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
