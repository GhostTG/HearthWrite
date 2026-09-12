#!/usr/bin/env php
<?php
require dirname(__DIR__, 2) . '/wp-load.php';
if (!function_exists('hw_arena_activate_prompt')) {
    fwrite(STDERR, "Weekly Prompts not loaded\n");
    exit(1);
}
$existing = get_posts([
    'post_type' => HW_ARENA_CPT,
    'post_status' => 'publish',
    'posts_per_page' => 1,
    'meta_key' => 'hw_prompt_status',
    'meta_value' => 'active',
    'fields' => 'ids',
]);
if ($existing) {
    echo "already_active=" . (int) $existing[0] . "\n";
    exit(0);
}
$now = current_time('timestamp');
$id = wp_insert_post([
    'post_type' => HW_ARENA_CPT,
    'post_status' => 'publish',
    'post_title' => 'A letter that will not burn',
    'post_content' => 'Write the moment a sealed letter is opened beside a hearth that refuses to die. Stay in scene; end on a choice.',
    'post_excerpt' => 'The wax holds longer than the night.',
    'post_author' => 1,
], true);
if (is_wp_error($id)) {
    fwrite(STDERR, $id->get_error_message() . "\n");
    exit(1);
}
update_post_meta($id, 'hw_prompt_starts_at', gmdate('Y-m-d H:i:s', $now - 60));
update_post_meta($id, 'hw_prompt_ends_at', gmdate('Y-m-d H:i:s', $now + 7 * DAY_IN_SECONDS));
update_post_meta($id, 'hw_prompt_theme', 'Ember Correspondence');
update_post_meta($id, 'hw_prompt_voting_enabled', 1);
hw_arena_activate_prompt((int) $id);
echo "prompt={$id} status=" . get_post_meta($id, 'hw_prompt_status', true) . " url=" . hw_arena_url() . "\n";
