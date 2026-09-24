<?php
/**
 * Shared React shell for social islands (communities / feed / messages / notifications).
 */
if (!defined('ABSPATH')) {
    exit;
}
get_header();
$which = $GLOBALS['hw_social_react_shell'] ?? 'communities';
$markup = '';
if ($which === 'communities' && function_exists('hw_communities_render_react_island_markup')) {
    $markup = hw_communities_render_react_island_markup();
} elseif ($which === 'feed' && function_exists('hw_feed_render_react_island_markup')) {
    $markup = hw_feed_render_react_island_markup();
} elseif ($which === 'messages' && function_exists('hw_messages_render_react_island_markup')) {
    $markup = hw_messages_render_react_island_markup();
} elseif ($which === 'notifications' && function_exists('hw_notifications_render_react_island_markup')) {
    $markup = hw_notifications_render_react_island_markup();
}
?>
<main id="primary" class="site-main hw-social-react-shell hw-social-react-shell--<?php echo esc_attr($which); ?>">
    <?php echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</main>
<?php
get_footer();
