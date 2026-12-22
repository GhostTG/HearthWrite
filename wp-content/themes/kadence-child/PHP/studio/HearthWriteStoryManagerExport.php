<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Story Manager Manuscript Export endpoint.
 * Returns ordered chapters with internal @-mentions stripped to plain reader text.
 */

if (!function_exists('hw_story_manager_ajax_export_data')) {
    function hw_story_manager_ajax_export_data(): void {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $post = get_post($story_id);
        if (!$post) {
            wp_send_json_error(['message' => 'Story not found.'], 404);
        }
        $scope = isset($_POST['scope']) ? sanitize_key((string) wp_unslash($_POST['scope'])) : 'all';
        if (!in_array($scope, ['all', 'published', 'drafts'], true)) {
            $scope = 'all';
        }
        $chapters = function_exists('hw_ad_chapter_list_for_story') ? hw_ad_chapter_list_for_story($story_id) : [];
        $out_chapters = [];
        foreach ($chapters as $row) {
            $cid = isset($row['id']) ? absint($row['id']) : 0;
            if ($cid <= 0) {
                continue;
            }
            $status = (string) ($row['status'] ?? 'draft');
            if ($scope === 'published' && $status !== 'publish') {
                continue;
            }
            if ($scope === 'drafts' && $status === 'publish') {
                continue;
            }
            $ch_post = get_post($cid);
            if (!$ch_post) {
                continue;
            }
            $html = (string) $ch_post->post_content;
            if (function_exists('hw_story_manager_mentions_to_text')) {
                $html = hw_story_manager_mentions_to_text($html, $story_id);
            }
            $out_chapters[] = [
                'id' => $cid,
                'title' => (string) ($row['title'] ?? $ch_post->post_title),
                'status' => $status,
                'html' => $html,
                'word_count' => absint($row['word_count'] ?? 0),
            ];
        }
        $author = get_the_author_meta('display_name', (int) $post->post_author);
        wp_send_json_success([
            'title' => (string) $post->post_title,
            'author' => (string) $author,
            'synopsis' => wp_strip_all_tags((string) $post->post_excerpt),
            'chapters' => $out_chapters,
        ]);
    }
}

add_action('wp_ajax_hw_story_manager_export_data', 'hw_story_manager_ajax_export_data');

/* ============================================================
   PHASE D: EPUB 3 / MARKDOWN / CROSS-POST HTML EXPORT
============================================================ */

if (!function_exists('hw_story_export_collect_chapters')) {
    /**
     * @return list<array{id:int,title:string,html:string,word_count:int}>
     */
    function hw_story_export_collect_chapters(int $story_id, string $scope = 'published'): array {
        $chapters = function_exists('hw_ad_chapter_list_for_story') ? hw_ad_chapter_list_for_story($story_id) : [];
        $out = [];
        foreach ($chapters as $row) {
            $cid = isset($row['id']) ? absint($row['id']) : 0;
            if ($cid <= 0) {
                continue;
            }
            $status = (string) ($row['status'] ?? 'draft');
            if ($scope === 'published' && $status !== 'publish') {
                continue;
            }
            if ($scope === 'drafts' && $status === 'publish') {
                continue;
            }
            $ch_post = get_post($cid);
            if (!$ch_post instanceof WP_Post) {
                continue;
            }
            $html = (string) $ch_post->post_content;
            if (function_exists('hw_story_manager_mentions_to_text')) {
                $html = hw_story_manager_mentions_to_text($html, $story_id);
            }
            $out[] = [
                'id' => $cid,
                'title' => (string) ($row['title'] ?? $ch_post->post_title),
                'html' => wpautop(wp_kses_post($html)),
                'word_count' => absint($row['word_count'] ?? 0),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_story_export_build_epub')) {
    /**
     * Build a valid EPUB 3 archive in a temp file and return its path (or WP_Error).
     *
     * @return string|WP_Error
     */
    function hw_story_export_build_epub(int $story_id, string $scope = 'published') {
        if (!class_exists('ZipArchive')) {
            return new WP_Error('no_zip', __('PHP ZipArchive is required for EPUB export.', 'default'));
        }
        $post = get_post($story_id);
        if (!$post instanceof WP_Post || $post->post_type !== 'story') {
            return new WP_Error('not_found', __('Story not found.', 'default'));
        }
        $chapters = hw_story_export_collect_chapters($story_id, $scope);
        if (empty($chapters)) {
            return new WP_Error('no_chapters', __('No chapters available to export.', 'default'));
        }

        $tmp = wp_tempnam('hw-epub-' . $story_id . '.epub');
        if (!$tmp) {
            return new WP_Error('tmp_fail', __('Could not allocate temporary file.', 'default'));
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            return new WP_Error('zip_fail', __('Could not open EPUB archive.', 'default'));
        }

        // EPUB spec requires uncompressed mimetype as the very first entry.
        $zip->addFromString('mimetype', 'application/epub+zip');
        $zip->setCompressionName('mimetype', ZipArchive::CM_STORE);

        $zip->addFromString(
            'META-INF/container.xml',
            '<?xml version="1.0" encoding="UTF-8"?>'
            . '<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container">'
            . '<rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles>'
            . '</container>'
        );

        $title = esc_html((string) $post->post_title);
        $author = esc_html((string) get_the_author_meta('display_name', (int) $post->post_author));
        $uid = 'urn:hearthwrite:story:' . $story_id;
        $modified = gmdate('Y-m-d\TH:i:s\Z');

        $manifest_items = '<item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/>';
        $spine_items = '';
        $nav_links = '';

        foreach ($chapters as $idx => $ch) {
            $num = $idx + 1;
            $fname = sprintf('ch-%04d.xhtml', $num);
            $id = 'ch' . $num;
            $ch_title = esc_html((string) $ch['title']);
            $xhtml = '<?xml version="1.0" encoding="UTF-8"?>'
                . '<!DOCTYPE html><html xmlns="http://www.w3.org/1999/xhtml"><head><meta charset="utf-8"/><title>' . $ch_title . '</title></head>'
                . '<body><h1>' . $ch_title . '</h1>' . (string) $ch['html'] . '</body></html>';
            $zip->addFromString('OEBPS/' . $fname, $xhtml);
            $manifest_items .= '<item id="' . $id . '" href="' . $fname . '" media-type="application/xhtml+xml"/>';
            $spine_items .= '<itemref idref="' . $id . '"/>';
            $nav_links .= '<li><a href="' . $fname . '">' . $ch_title . '</a></li>';
        }

        $nav = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<!DOCTYPE html><html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops">'
            . '<head><meta charset="utf-8"/><title>' . $title . '</title></head>'
            . '<body><nav epub:type="toc"><h1>Contents</h1><ol>' . $nav_links . '</ol></nav></body></html>';
        $zip->addFromString('OEBPS/nav.xhtml', $nav);

        $opf = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="pub-id">'
            . '<metadata xmlns:dc="http://purl.org/dc/elements/1.1/">'
            . '<dc:identifier id="pub-id">' . esc_html($uid) . '</dc:identifier>'
            . '<dc:title>' . $title . '</dc:title>'
            . '<dc:creator>' . $author . '</dc:creator>'
            . '<dc:language>en</dc:language>'
            . '<meta property="dcterms:modified">' . $modified . '</meta>'
            . '</metadata>'
            . '<manifest>' . $manifest_items . '</manifest>'
            . '<spine>' . $spine_items . '</spine>'
            . '</package>';
        $zip->addFromString('OEBPS/content.opf', $opf);
        $zip->close();

        return $tmp;
    }
}

add_action('wp_ajax_hw_story_export_download', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $story_id = isset($_REQUEST['story_id']) ? absint($_REQUEST['story_id']) : 0;
    $format = isset($_REQUEST['format']) ? sanitize_key((string) wp_unslash($_REQUEST['format'])) : 'epub';
    $scope = isset($_REQUEST['scope']) ? sanitize_key((string) wp_unslash($_REQUEST['scope'])) : 'published';
    $post = get_post($story_id);
    if (!$post instanceof WP_Post || $post->post_type !== 'story' || ((int) $post->post_author !== $uid && !user_can($uid, 'edit_others_posts'))) {
        wp_die(esc_html__('Unauthorized.', 'default'), '', ['response' => 403]);
    }
    $slug = sanitize_file_name($post->post_name ?: ('story-' . $story_id));

    if ($format === 'epub') {
        $path = hw_story_export_build_epub($story_id, $scope);
        if (is_wp_error($path)) {
            wp_die(esc_html($path->get_error_message()), '', ['response' => 400]);
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/epub+zip');
        header('Content-Disposition: attachment; filename="' . $slug . '.epub"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        @unlink($path);
        exit;
    }

    $chapters = hw_story_export_collect_chapters($story_id, $scope);
    if ($format === 'md') {
        $md = '# ' . $post->post_title . "\n\n";
        foreach ($chapters as $ch) {
            $text = html_entity_decode(wp_strip_all_tags(str_replace(['</p>', '<br>', '<br/>'], "\n\n", (string) $ch['html'])), ENT_QUOTES, 'UTF-8');
            $md .= "## " . $ch['title'] . "\n\n" . trim($text) . "\n\n---\n\n";
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/markdown; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $slug . '.md"');
        echo $md; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }

    // Cross-post clean HTML.
    $html = '<!doctype html><meta charset="utf-8"><title>' . esc_html($post->post_title) . '</title>';
    foreach ($chapters as $ch) {
        $html .= '<article><h2>' . esc_html($ch['title']) . '</h2>' . (string) $ch['html'] . '</article><hr>';
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $slug . '-crosspost.html"');
    echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    exit;
});

/* ============================================================
   PHASE D: READER-OPT-IN AUTHOR MAILING LIST EXPORT (CSV)
============================================================ */

add_action('wp_ajax_hw_reader_toggle_author_email_optin', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $optin = !empty($_POST['optin']) ? '1' : '0';
    update_user_meta($uid, 'hw_reader_author_email_optin', $optin);
    wp_send_json_success(['optin' => $optin === '1']);
});

add_action('wp_ajax_hw_author_export_optin_emails', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $story_id = isset($_REQUEST['story_id']) ? absint($_REQUEST['story_id']) : 0;
    $post = get_post($story_id);
    if ($uid <= 0 || !$post instanceof WP_Post || $post->post_type !== 'story' || ((int) $post->post_author !== $uid && !user_can($uid, 'edit_others_posts'))) {
        wp_die(esc_html__('Unauthorized.', 'default'), '', ['response' => 403]);
    }
    global $wpdb;
    $inter = function_exists('hw_table_name') ? hw_table_name('hw_reader_interactions') : ($wpdb->prefix . 'hw_reader_interactions');
    $keys = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT reader_key FROM %i WHERE story_id = %d AND interaction_type = 'follow' AND reader_key LIKE %s LIMIT 5000",
        $inter,
        $story_id,
        $wpdb->esc_like('user_') . '%'
    ));
    $rows = [];
    foreach ((array) $keys as $rk) {
        $fid = absint(substr((string) $rk, 5));
        if ($fid <= 0 || get_user_meta($fid, 'hw_reader_author_email_optin', true) !== '1') {
            continue;
        }
        $u = get_userdata($fid);
        if (!$u || empty($u->user_email)) {
            continue;
        }
        $name = (string) $u->display_name;
        // Neutralize CSV formula injection.
        if (preg_match('/^[=+\-@]/', $name)) {
            $name = "'" . $name;
        }
        $rows[] = [$name, (string) $u->user_email];
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="hearthwrite-optin-followers-' . $story_id . '.csv"');
    $out = fopen('php://output', 'w');
    if ($out) {
        fputcsv($out, ['Display Name', 'Email']);
        foreach ($rows as $r) {
            fputcsv($out, $r);
        }
        fclose($out);
    }
    exit;
});
