<?php
require dirname(__DIR__) . '/wp-load.php';
foreach ([558, 172, 171, 161, 160, 598, 599] as $cid) {
    echo "ch={$cid} story=" . var_export(get_post_meta($cid, 'story', true), true);
    echo ' chapter_number=' . var_export(get_post_meta($cid, 'chapter_number', true), true);
    echo ' status=' . get_post_status($cid) . "\n";
}
