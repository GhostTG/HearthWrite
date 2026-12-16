<?php
/**
 * Fan fiction monetization exclusion note for the Supporting Authors article (December 2026).
 *
 * Guidebook articles are stored posts, so changing the seed body alone does not
 * change articles that were already seeded. This adds the note when the article
 * is rendered, without writing to the database. If the stored body already
 * carries the note (fresh seed or later edit), nothing is added.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_guidebook_fanfic_note_html')) {
    function hw_guidebook_fanfic_note_html(): string {
        return '<aside class="hw-gb-note"><p><strong>Fan fiction.</strong> Fan fiction is excluded from HearthWrite’s monetization scheme because authors do not hold full commercial rights to the material.</p></aside>';
    }
}

if (!function_exists('hw_guidebook_with_fanfic_note')) {
    /**
     * @param string $html Rendered or raw article HTML.
     */
    function hw_guidebook_with_fanfic_note(string $html): string {
        if (stripos($html, 'Fan fiction is excluded') !== false) {
            return $html;
        }
        return $html . "\n" . hw_guidebook_fanfic_note_html();
    }
}

// Public Guidebook article. Runs before the table of contents is built from the_content output.
add_filter('the_content', static function ($content) {
    if (!is_string($content) || !defined('HW_GUIDE_CPT') || !is_singular(HW_GUIDE_CPT)) {
        return $content;
    }
    $post = get_post();
    if (!$post instanceof WP_Post || $post->post_name !== 'supporting-authors') {
        return $content;
    }
    return hw_guidebook_with_fanfic_note($content);
}, 9);
