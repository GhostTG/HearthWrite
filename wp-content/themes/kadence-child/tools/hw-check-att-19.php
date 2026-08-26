<?php
require dirname(__DIR__, 4) . '/wp-load.php';
$id = 19;
$m = wp_get_attachment_metadata($id);
echo "id=$id file=" . basename((string) get_attached_file($id)) . " w=" . ($m['width'] ?? 0) . " h=" . ($m['height'] ?? 0) . " parent=" . wp_get_post_parent_id($id) . "\n";
