<?php
/**
 * React homepage shell — global nav + #hw-home-root only (no Kadence content column).
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();

echo '<main id="primary" class="site-main hw-home-react-shell" role="main">';

if (function_exists('hw_homepage_render_react_island_markup')) {
    echo hw_homepage_render_react_island_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

echo '</main>';

get_footer();
