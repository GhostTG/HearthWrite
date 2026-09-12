<?php
define('WP_USE_THEMES', false);
require dirname(__DIR__, 4) . '/wp-load.php';

foreach ([159, 170, 556] as $id) {
    echo "Story {$id} get_attached_media:\n";
    $media = get_attached_media('image', $id);
  foreach ($media as $m) {
        echo "  {$m->ID} " . basename((string) get_attached_file($m->ID)) . "\n";
    }
    if (!$media) {
        echo "  (none)\n";
    }
}
