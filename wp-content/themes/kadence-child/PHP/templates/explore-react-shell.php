<?php
/**
 * React Explore shell — global nav + #hw-explore-root only.
 * Batch 2: ExploreShelf clay only (no Room wall SVG stack).
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();

echo '<main id="primary" class="site-main hw-explore-react-shell" role="main">';

if (function_exists('hw_explore_render_react_island_markup')) {
    echo hw_explore_render_react_island_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

echo '</main>';

get_footer();
