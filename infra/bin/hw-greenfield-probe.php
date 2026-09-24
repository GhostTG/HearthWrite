<?php
/**
 * Greenfield publish probe (CLI): blank story + first chapter, then eligibility.
 * Usage: php infra/bin/hw-greenfield-probe.php
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
require $repo . '/wp-load.php';

$users = get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'order' => 'ASC']);
if (!$users) {
    fwrite(STDERR, "No admin\n");
    exit(2);
}
$user = $users[0];
wp_set_current_user((int) $user->ID);

$stamp = gmdate('Ymd-His');
$title = 'September Ember Probe ' . $stamp;
$synopsis = 'A lantern clerk in a quiet harbor counts bargains at dusk while rain stitches the cobbles. Written as a local greenfield publish probe, not a demo seed.';
$body = '<p>The harbor bell rang twice before the clerk trimmed the wick. Emberlight pooled on the ledger like spilled tea. He wrote one honest line, then another, until the rain forgot to argue with the roof.</p><p>No imported chapter lived here. The probe only needed a first live page so discovery could see a real publish path.</p>';

$story_id = wp_insert_post([
    'post_type'    => 'story',
    'post_status'  => 'publish',
    'post_title'   => $title,
    'post_author'  => (int) $user->ID,
    'post_excerpt' => $synopsis,
], true);
if (is_wp_error($story_id) || !$story_id) {
    fwrite(STDERR, "Could not create story\n");
    exit(1);
}
$story_id = (int) $story_id;
update_post_meta($story_id, 'hw_story_synopsis', $synopsis);
update_post_meta($story_id, 'hw_story_content_rating', 'everyone');
update_post_meta($story_id, 'story_status', 'ongoing');
update_post_meta($story_id, 'hw_create_story_mode', 'fresh');
delete_post_meta($story_id, 'hw_demo');

$cover = (int) get_post_thumbnail_id(556);
if ($cover > 0) {
    set_post_thumbnail($story_id, $cover);
}

if (taxonomy_exists('genre')) {
    $genre = get_terms(['taxonomy' => 'genre', 'hide_empty' => false, 'number' => 1]);
    if (!is_wp_error($genre) && $genre) {
        wp_set_object_terms($story_id, [(int) $genre[0]->term_id], 'genre', false);
    }
}

$chapter_id = wp_insert_post([
    'post_type'    => 'chapter',
    'post_status'  => 'publish',
    'post_title'   => 'Chapter 1: Harbor Bell',
    'post_content' => $body,
    'post_author'  => (int) $user->ID,
    'menu_order'   => 1,
], true);
if (is_wp_error($chapter_id) || !$chapter_id) {
    fwrite(STDERR, "Could not create chapter\n");
    exit(1);
}
$chapter_id = (int) $chapter_id;
update_post_meta($chapter_id, 'story', $story_id);
update_post_meta($chapter_id, 'chapter_number', 1);

if (function_exists('hw_story_trust_update_chapter_fingerprint')) {
    hw_story_trust_update_chapter_fingerprint($chapter_id);
}

$elig = function_exists('hw_story_discovery_eligible')
    ? hw_story_discovery_eligible($story_id)
    : ['ok' => false, 'reasons' => ['missing_helper']];

$explore_hit = false;
if (function_exists('rest_do_request') && function_exists('rest_ensure_response')) {
    $req = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req->set_param('q', 'September Ember Probe');
    $req->set_param('per_page', 12);
    $res = rest_do_request($req);
    $data = $res instanceof WP_REST_Response ? $res->get_data() : [];
    $items = isset($data['items']) && is_array($data['items']) ? $data['items'] : (isset($data['stories']) && is_array($data['stories']) ? $data['stories'] : []);
    foreach ($items as $item) {
        $id = (int) ($item['id'] ?? $item['story_id'] ?? 0);
        if ($id === $story_id) {
            $explore_hit = true;
            break;
        }
    }
    if (!$explore_hit && is_array($data)) {
        $blob = wp_json_encode($data);
        $explore_hit = is_string($blob) && strpos($blob, (string) $story_id) !== false;
    }
}

echo json_encode([
    'status'       => !empty($elig['ok']) ? 'ok' : 'partial',
    'story_id'     => $story_id,
    'chapter_id'   => $chapter_id,
    'title'        => $title,
    'permalink'    => get_permalink($story_id),
    'eligibility'  => $elig,
    'explore_hit'  => $explore_hit,
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;

exit(!empty($elig['ok']) ? 0 : 1);
