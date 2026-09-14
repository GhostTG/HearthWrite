<?php
/**
 * React Library shell — global nav + #hw-library-root only.
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();

echo '<main id="primary" class="site-main hw-library-react-shell" role="main">';

if (function_exists('hw_library_render_react_island_markup')) {
    echo hw_library_render_react_island_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

echo '</main>';

get_footer();
