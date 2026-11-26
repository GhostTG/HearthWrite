<?php
/**
 * React Collections hub shell — global nav + #hw-collections-root only.
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();

echo '<main id="primary" class="site-main hw-homepage-react-shell hw-collections-react-shell" role="main">';

/* Room only (R7 r6b "Reading Chair"): one plaster wall edge to edge, the reading corner
   in the hero, a vignette on each side wall, the floor under the last shelf, and the
   lamp light that falls over the shelves. Built by the asset pipeline
   (partials/collections-room-*.svg). Prints nothing when the Room is off. */
$hw_colr_room = function_exists('hw_room_surface_enabled') && hw_room_surface_enabled('collections') && function_exists('hw_room_partial');
if ($hw_colr_room) {
    echo '<div class="hw-colr-room" aria-hidden="true">';
    echo '<div class="hw-colr-room__wall">';
    hw_room_partial('collections-room-wall');
    echo '</div>';
    echo '<div class="hw-colr-room__hero">';
    hw_room_partial('collections-room-hero');
    echo '</div>';
    echo '<div class="hw-colr-room__side hw-colr-room__side--l">';
    hw_room_partial('collections-room-side-l');
    echo '</div>';
    echo '<div class="hw-colr-room__side hw-colr-room__side--r">';
    hw_room_partial('collections-room-side-r');
    echo '</div>';
    echo '<div class="hw-colr-room__floor">';
    hw_room_partial('collections-room-floor');
    echo '</div>';
    echo '<div class="hw-colr-room__phone">';
    hw_room_partial('collections-room-phone');
    echo '</div>';
    echo '</div>';
}

if (function_exists('hw_collections_render_react_island_markup')) {
    echo hw_collections_render_react_island_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/* Room only: the lamp light over the shelves (screen-blended, no pointer events). */
if ($hw_colr_room) {
    echo '<div class="hw-colr-lt" aria-hidden="true">';
    echo '<div class="hw-colr-room__hero">';
    hw_room_partial('collections-room-hero-lt');
    echo '</div>';
    echo '<div class="hw-colr-room__side hw-colr-room__side--l">';
    hw_room_partial('collections-room-side-l-lt');
    echo '</div>';
    echo '<div class="hw-colr-room__side hw-colr-room__side--r">';
    hw_room_partial('collections-room-side-r-lt');
    echo '</div>';
    echo '</div>';
}

echo '</main>';

get_footer();
