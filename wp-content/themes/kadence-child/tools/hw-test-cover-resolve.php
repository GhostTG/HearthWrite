<?php
define('WP_USE_THEMES', false);
require dirname(__DIR__, 4) . '/wp-load.php';

$used = [];
foreach ([159, 170, 556] as $id) {
    $r = hw_ad_resolve_story_cover($id);
    if (!empty($r['attachment_id'])) {
        $used[] = (int) $r['attachment_id'];
    }
    echo $id . ' | ' . get_the_title($id) . "\n";
    echo '  id=' . $r['attachment_id'] . ' url=' . ($r['url'] ?: '(none)') . ' source=' . $r['source'] . ' reason=' . $r['rejection_reason'] . "\n";
    echo '  has_art=' . (hw_ad_story_has_cover_art($id) ? 'yes' : 'no') . "\n\n";
}
