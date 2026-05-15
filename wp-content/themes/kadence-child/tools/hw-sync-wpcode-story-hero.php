<?php
/**
 * One-time: replace WPCode Story Hero snippet (ID 433) with clean child-theme source.
 * Run once as admin, then delete this file.
 *
 * URL: /wp-content/themes/kadence-child/tools/hw-sync-wpcode-story-hero.php
 */
declare(strict_types=1);

$wp_load = dirname(__DIR__, 4) . '/wp-load.php';
if (!is_readable($wp_load)) {
    http_response_code(500);
    exit('wp-load.php not found');
}
require_once $wp_load;

if (!is_user_logged_in() || !current_user_can('manage_options')) {
    wp_die('Administrator login required.', 403);
}

$snippet_id = 433;
$source = get_stylesheet_directory() . '/PHP/HearthWriteStoryHeroShortcode.wpcode-snippet.php';

if (!is_readable($source)) {
    wp_die('Missing source: HearthWriteStoryHeroShortcode.wpcode-snippet.php');
}

$code = file_get_contents($source);
if ($code === false || $code === '') {
    wp_die('Could not read snippet source file.');
}

$bad = ['=&gt;', '&lt;', '&gt;', '&amp;&amp;', '&#039;'];
foreach ($bad as $token) {
    if (strpos($code, $token) !== false) {
        wp_die('Source file still contains escaped token: ' . esc_html($token));
    }
}
if (strpos($code, 'hw_story_hero_safe_icon') === false) {
    wp_die('Source file missing hw_story_hero_safe_icon().');
}
if (strpos($code, '=>') === false) {
    wp_die('Source file missing raw => operator.');
}

$post = get_post($snippet_id);
if (!$post || $post->post_type !== 'wpcode') {
    wp_die('WPCode snippet post 433 not found.');
}

$result = wp_update_post(
    [
        'ID' => $snippet_id,
        'post_content' => $code,
        'post_status' => 'publish',
    ],
    true
);

if (is_wp_error($result)) {
    wp_die('wp_update_post failed: ' . esc_html($result->get_error_message()));
}

delete_post_meta($snippet_id, '_wpcode_last_error');

$priority_map = [
    432 => 1,  // Core Systems
    444 => 2,  // Icons Pack
    433 => 20, // Story Hero Shortcode
];
foreach ($priority_map as $id => $priority) {
    update_post_meta((int) $id, '_wpcode_priority', (int) $priority);
}

header('Content-Type: text/plain; charset=utf-8');
echo "OK: Updated WPCode snippet #{$snippet_id} (" . strlen($code) . " bytes)\n";
echo "Priorities: Core 432=1, Icons 444=2, Story Hero 433=20\n";
echo "Verified: hw_story_hero_safe_icon present, no HTML-entity operators.\n";
echo "Delete this file: wp-content/themes/kadence-child/tools/hw-sync-wpcode-story-hero.php\n";
