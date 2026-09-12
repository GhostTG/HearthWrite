<?php
/**
 * Guidebook shell template (singular guide + section taxonomy).
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();

echo '<main id="hw-guidebook-main" class="hw-gb-shell">';

if (is_singular(HW_GUIDE_CPT)) {
    while (have_posts()) {
        the_post();
        echo hw_guidebook_render_single(get_post()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
} elseif (is_tax(HW_GUIDE_SECTION_TAX)) {
    $term = get_queried_object();
    if ($term instanceof WP_Term) {
        echo hw_guidebook_render_section_archive($term); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
} else {
    echo hw_guidebook_render_landing(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

echo '</main>';

get_footer();
