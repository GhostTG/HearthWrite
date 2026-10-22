<?php
/**
 * React Explore shell — global nav + #hw-explore-root only.
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();

echo '<main id="primary" class="site-main hw-explore-react-shell" role="main">';

/* Room only: the two full-height bookcases either side of the stacks. Home's bookcase
   art from the asset pipeline (partials/explore-stacks.svg); the right side reuses its
   pattern. Prints nothing when the Room is off. */
if (function_exists('hw_room_surface_enabled') && hw_room_surface_enabled('explore') && function_exists('hw_room_partial')) {
    echo '<div class="hw-ex-stacks" aria-hidden="true">';
    echo '<div class="hw-ex-stacks__col hw-ex-stacks__col--l">';
    hw_room_partial('explore-stacks');
    echo '</div>';
    echo '<div class="hw-ex-stacks__col hw-ex-stacks__col--r">';
    echo '<svg class="hw-ex-stacks__svg" width="100%" height="100%" focusable="false" aria-hidden="true"><rect y="0" width="100%" height="20000" fill="url(#hw-ex-shelf)"/></svg>';
    echo '</div>';
    echo '</div>';
}

if (function_exists('hw_explore_render_react_island_markup')) {
    echo hw_explore_render_react_island_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

echo '</main>';

get_footer();
