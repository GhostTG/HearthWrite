#!/usr/bin/env php
<?php
/**
 * Sync sample_story_id / sample_chapter_id into infra/config/urls.local.json.
 *
 * Usage: php infra/bin/hw-sync-smoke-urls.php
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
require $repo . '/wp-load.php';

$config_path = dirname(__DIR__) . '/config/urls.local.json';
$example = dirname(__DIR__) . '/config/urls.local.json.example';
if (!is_readable($config_path)) {
    if (!is_readable($example)) {
        fwrite(STDERR, "Missing urls.local.json and example\n");
        exit(1);
    }
    copy($example, $config_path);
}

$cfg = json_decode((string) file_get_contents($config_path), true);
if (!is_array($cfg)) {
    $cfg = [];
}

global $wpdb;
$story_id = (int) $wpdb->get_var(
    "SELECT ID FROM {$wpdb->posts} WHERE post_type='story' AND post_status='publish' ORDER BY ID DESC LIMIT 1"
);
$chapter_id = 0;
if ($story_id > 0) {
    $chapter_id = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type='chapter' AND post_status IN ('publish','private')
         AND (post_parent=%d OR ID IN (
           SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('story','hw_story_id') AND meta_value=%s
         )) ORDER BY ID DESC LIMIT 1",
        $story_id,
        (string) $story_id
    ));
}
if ($chapter_id <= 0) {
    $chapter_id = (int) $wpdb->get_var(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type='chapter' AND post_status IN ('publish','private') ORDER BY ID DESC LIMIT 1"
    );
}

$cfg['sample_story_id'] = $story_id;
$cfg['sample_chapter_id'] = $chapter_id;
if (empty($cfg['base_url'])) {
    $cfg['base_url'] = home_url('/');
}
if (empty($cfg['paths']) || !is_array($cfg['paths'])) {
    $cfg['paths'] = [
        'home' => '/',
        'explore' => '/explore/',
        'collections' => '/collections/',
        'studio' => '/studio/',
    ];
}

file_put_contents($config_path, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo json_encode([
    'wrote' => $config_path,
    'sample_story_id' => $story_id,
    'sample_chapter_id' => $chapter_id,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
