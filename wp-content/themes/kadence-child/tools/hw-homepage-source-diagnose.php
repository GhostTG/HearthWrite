<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * CLI: diagnose live homepage PHP/CSS source.
 * Usage: php wp-content/themes/kadence-child/tools/hw-homepage-source-diagnose.php
 */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}

$wp_load = dirname(__DIR__, 4) . '/wp-load.php';
if (!is_readable($wp_load)) {
    fwrite(STDERR, "wp-load not found: {$wp_load}\n");
    exit(1);
}
require $wp_load;

$out = [];
$out['KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP'] = defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP')
    ? (KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP ? 'true' : 'false')
    : 'undef';

foreach (['hw_homepage_shortcode', 'hw_homepage_enqueue_assets', 'hw_table_name'] as $fn) {
    if (!function_exists($fn)) {
        $out["fn:{$fn}"] = 'MISSING';
        continue;
    }
    $ref = new ReflectionFunction($fn);
    $out["fn:{$fn}"] = $ref->getFileName() . ':' . $ref->getStartLine();
}

$child_css_upper = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteHomepage.css';
$child_css_lower = trailingslashit(get_stylesheet_directory()) . 'css/HearthWriteHomepage.css';
$out['child_css_upper_exists'] = is_readable($child_css_upper) ? 'yes mtime=' . filemtime($child_css_upper) : 'no';
$out['child_css_lower_exists'] = is_readable($child_css_lower) ? 'yes mtime=' . filemtime($child_css_lower) : 'no';
$out['child_core_has_cinematic'] = 'unknown';
$core = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteCoreSystems.php';
if (is_readable($core)) {
    $src = file_get_contents($core);
    $out['child_core_has_cinematic'] = (strpos($src, 'hw-featured-final--cinematic') !== false) ? 'yes' : 'no';
    $out['child_core_has_source_marker'] = (strpos($src, 'HW HOMEPAGE HERO SOURCE:') !== false) ? 'yes' : 'no';
}

// WPCode snippets option (cached live code).
$cached = get_option('wpcode_snippets', []);
$snippets = is_array($cached) ? $cached : [];
$out['wpcode_snippets_option_count'] = is_array($snippets) ? count($snippets) : 0;

$homepage_hits = [];
foreach ($snippets as $bucket => $list) {
    if (!is_array($list)) {
        continue;
    }
    foreach ($list as $sn) {
        if (!is_array($sn)) {
            continue;
        }
        $code = (string) ($sn['code'] ?? '');
        $title = (string) ($sn['title'] ?? '');
        $id = (int) ($sn['id'] ?? 0);
        if ($code === '' && $id > 0) {
            continue;
        }
        $has_home = strpos($code, 'hw_homepage_shortcode') !== false
            || strpos($code, 'hearthwrite_homepage') !== false
            || strpos($code, 'hw-featured-final') !== false;
        if ($has_home) {
            $homepage_hits[] = [
                'bucket' => (string) $bucket,
                'id' => $id,
                'title' => $title,
                'code_len' => strlen($code),
                'has_cinematic' => strpos($code, 'hw-featured-final--cinematic') !== false,
                'has_platform_stats' => strpos($code, 'hw-home-platform-stats') !== false,
                'md5' => md5($code),
            ];
        }
    }
}
$out['wpcode_homepage_snippets'] = $homepage_hits;

// DB posts for wpcode snippets.
global $wpdb;
$posts = $wpdb->get_results(
    "SELECT ID, post_title, post_status FROM {$wpdb->posts}
     WHERE post_type = 'wpcode' AND post_status IN ('publish','draft')
     ORDER BY ID ASC",
    ARRAY_A
);
$db_hits = [];
foreach ($posts ?: [] as $row) {
    $id = (int) $row['ID'];
    $content = (string) get_post_field('post_content', $id);
    if (strpos($content, 'hw_homepage_shortcode') !== false
        || strpos($content, 'hw-featured-final') !== false
        || strpos($content, 'hearthwrite_homepage') !== false) {
        $db_hits[] = [
            'id' => $id,
            'title' => (string) $row['post_title'],
            'status' => (string) $row['post_status'],
            'len' => strlen($content),
            'has_cinematic' => strpos($content, 'hw-featured-final--cinematic') !== false,
            'md5' => md5($content),
        ];
    }
}
$out['wpcode_db_homepage_posts'] = $db_hits;

// Homepage page with shortcode.
$home_id = (int) get_option('page_on_front');
$out['page_on_front'] = $home_id;
if ($home_id > 0) {
    $post = get_post($home_id);
    $out['front_has_shortcode'] = $post && has_shortcode((string) $post->post_content, 'hearthwrite_homepage') ? 'yes' : 'no';
    $out['front_content_preview'] = $post ? substr(wp_strip_all_tags((string) $post->post_content), 0, 120) : '';
}

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
