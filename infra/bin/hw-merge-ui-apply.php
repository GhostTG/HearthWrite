<?php
/**
 * Apply guest→user identity merge for a captured hw_guest_key (CLI only).
 * Usage: php infra/bin/hw-merge-ui-apply.php guest_xxxx [user_id]
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
require $repo . '/wp-load.php';

$guest_key = isset($argv[1]) ? sanitize_text_field((string) $argv[1]) : '';
if ($guest_key === '' || strpos($guest_key, 'guest_') !== 0) {
    fwrite(STDERR, "Need guest_… key as argv1\n");
    exit(2);
}

$user_id = isset($argv[2]) ? (int) $argv[2] : 0;
if ($user_id <= 0) {
    $users = get_users([
        'role'    => 'administrator',
        'number'  => 1,
        'orderby' => 'ID',
        'order'   => 'ASC',
    ]);
    $user_id = $users ? (int) $users[0]->ID : 0;
}

$user = get_user_by('id', $user_id);
if (!$user instanceof WP_User) {
    fwrite(STDERR, "No user\n");
    exit(2);
}

$_COOKIE['hw_guest_key'] = $guest_key;

global $wpdb;
$table = hw_table_name('hw_reader_interactions');
$story_id = isset($argv[3]) ? (int) $argv[3] : 0;

$guest_before = $story_id > 0
    ? (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE reader_key = %s AND story_id = %d AND interaction_type = %s",
        $table,
        $guest_key,
        $story_id,
        'reader_status'
    ))
    : 0;

do_action('wp_login', $user->user_login, $user);

$user_key = 'user_' . (int) $user->ID;
$guest_after = $story_id > 0
    ? (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE reader_key = %s AND story_id = %d AND interaction_type = %s",
        $table,
        $guest_key,
        $story_id,
        'reader_status'
    ))
    : 0;
$user_after = $story_id > 0
    ? (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE reader_key = %s AND story_id = %d AND interaction_type = %s AND interaction_value = %s",
        $table,
        $user_key,
        $story_id,
        'reader_status',
        'want_to_read'
    ))
    : 0;

echo json_encode([
    'status'        => 'ok',
    'guest_key'     => $guest_key,
    'user_id'       => (int) $user->ID,
    'user_key'      => $user_key,
    'story_id'      => $story_id,
    'guest_before'  => $guest_before,
    'guest_after'   => $guest_after,
    'user_want'     => $user_after,
], JSON_UNESCAPED_SLASHES) . PHP_EOL;
