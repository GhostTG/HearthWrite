<?php
/**
 * React Explore shell — global nav + #hw-explore-root only.
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();

echo '<main id="primary" class="site-main hw-explore-react-shell" role="main">';

/* Room only (r8 "One wall"): the whole page is one painted room: plaster wall, the
   moonlit window with incense on its sill, two arched niches with Home's shelf books,
   brass sconces. One full-width backdrop per breakpoint from the asset
   pipeline (partials/explore-room-xl|lg|md|sm.svg); explore-room.css shows exactly
   one. The Room floor is #colophon (same mantel as Home), not a second SVG band.
   Prints nothing when the Room is off. */
if (function_exists('hw_room_surface_enabled') && hw_room_surface_enabled('explore') && function_exists('hw_room_partial')) {
    echo '<div class="hw-exroom" aria-hidden="true">';
    foreach (array('xl', 'lg', 'md', 'sm') as $hw_exroom_bp) {
        hw_room_partial('explore-room-' . $hw_exroom_bp);
    }
    echo '</div>';
}

if (function_exists('hw_explore_render_react_island_markup')) {
    echo hw_explore_render_react_island_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

echo '</main>';

get_footer();
