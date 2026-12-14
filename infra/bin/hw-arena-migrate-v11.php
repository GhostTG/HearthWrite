<?php
require dirname(__DIR__, 2) . '/wp-load.php';
delete_option('hw_arena_db_v');
hw_arena_install_tables();
echo 'db_v=' . get_option('hw_arena_db_v') . "\n";
global $wpdb;
$reports = hw_table_name('hw_prompt_reports');
$subs = hw_table_name('hw_prompt_submissions');
echo 'reports_table=' . ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $reports)) === $reports ? 'ok' : 'missing') . "\n";
$idx = $wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name = %s', $subs, 'uniq_user_prompt'), ARRAY_A);
echo 'uniq_user_prompt=' . (!empty($idx) ? 'ok' : 'missing') . "\n";
