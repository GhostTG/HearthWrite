<?php
/**
 * React Explore shell — global nav + #hw-explore-root only.
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();

echo '<main id="primary" class="site-main hw-explore-react-shell" role="main">';

/* Room only: the plaster walls either side of the stacks, each with one lit arched
   niche from the asset pipeline (partials/explore-niches-l|r.svg). Prints nothing
   when the Room is off. */
if (function_exists('hw_room_surface_enabled') && hw_room_surface_enabled('explore') && function_exists('hw_room_partial')) {
    echo '<div class="hw-ex-stacks" aria-hidden="true">';
    echo '<div class="hw-ex-stacks__col hw-ex-stacks__col--l">';
    hw_room_partial('explore-niches-l');
    echo '</div>';
    echo '<div class="hw-ex-stacks__col hw-ex-stacks__col--r">';
    hw_room_partial('explore-niches-r');
    echo '</div>';
    echo '</div>';
}

if (function_exists('hw_explore_render_react_island_markup')) {
    echo hw_explore_render_react_island_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

echo '</main>';

get_footer();
