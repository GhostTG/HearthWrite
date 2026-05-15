<?php
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
require dirname(__DIR__, 4) . '/wp-load.php';

$cached = get_option('wpcode_snippets', []);
$found = false;
foreach ($cached as $location => $snippets) {
    if (!is_array($snippets)) {
        continue;
    }
    foreach ($snippets as $snippet) {
        if ((int) ($snippet['id'] ?? 0) !== 433) {
            continue;
        }
        $found = true;
        $code = (string) ($snippet['code'] ?? '');
        echo "Cached snippet #433 in wpcode_snippets option:\n";
        echo '  code_bytes=' . strlen($code) . "\n";
        echo '  has_RENDER-BUILD=' . (strpos($code, 'RENDER-BUILD') !== false ? 'yes' : 'no') . "\n";
        echo '  has_progress_head=' . (strpos($code, 'hw-chapter-progress-chrome__head') !== false ? 'yes' : 'no') . "\n";
        echo '  md5=' . md5($code) . "\n";
    }
}
if (!$found) {
    echo "Snippet #433 not found in wpcode_snippets cache option.\n";
}

$post = get_post(433);
echo "\npost_content from DB:\n";
echo '  bytes=' . strlen((string) $post->post_content) . "\n";
echo '  has_RENDER-BUILD=' . (strpos((string) $post->post_content, 'RENDER-BUILD') !== false ? 'yes' : 'no') . "\n";
echo '  md5=' . md5((string) $post->post_content) . "\n";
