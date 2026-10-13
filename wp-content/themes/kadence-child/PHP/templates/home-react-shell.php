<?php
/**
 * React homepage shell — global nav + #hw-home-root only (no Kadence content column).
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();

$hw_room_home = function_exists('hw_room_surface_enabled') && hw_room_surface_enabled('home');
$hw_home_main_class = 'site-main hw-home-react-shell';
if ($hw_room_home) {
    $hw_home_main_class .= ' hw-room-root';
}
$hw_home_room_attr = $hw_room_home ? ' data-hw-room-root=""' : '';

echo '<main id="primary" class="' . esc_attr($hw_home_main_class) . '" role="main"' . $hw_home_room_attr . '>';

if (function_exists('hw_homepage_render_react_island_markup')) {
    echo hw_homepage_render_react_island_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

echo '</main>';

get_footer();
