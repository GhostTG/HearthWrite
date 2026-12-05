<?php
/**
 * React Collections hub shell — global nav + #hw-collections-root only.
 * Batch 2: clay H3 only (no Room reading-chair SVG stack).
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();

echo '<main id="primary" class="site-main hw-homepage-react-shell hw-collections-react-shell" role="main">';

if (function_exists('hw_collections_render_react_island_markup')) {
    echo hw_collections_render_react_island_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

echo '</main>';

get_footer();
