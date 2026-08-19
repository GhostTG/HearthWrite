<?php
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$rows = $wpdb->get_results(
    "SELECT ID, post_title FROM {$wpdb->posts}
     WHERE post_type = 'wpcode'
     AND post_status = 'publish'
     AND (
       post_content LIKE '%HearthWriteAuthorDashboard%'
       OR post_content LIKE '%hw_dashboard=stories%'
       OR post_content LIKE '%hw-story-card%'
       OR post_content LIKE '%hw-shelf%'
       OR post_content LIKE '%initStoriesPage%'
     )
     LIMIT 20"
);
foreach ($rows as $row) {
    echo $row->ID . ' | ' . $row->post_title . "\n";
}
