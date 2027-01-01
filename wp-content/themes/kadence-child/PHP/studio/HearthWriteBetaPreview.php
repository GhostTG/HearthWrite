<?php
/**
 * HearthWrite Beta-Reader Private Draft Links & Inline Beta Notes.
 *
 * - Tokenized private URLs at /beta/{token}/ (tokens stored as SHA-256 hashes only)
 * - Renders unpublished drafts OR _hw_chapter_working_draft of published chapters
 * - Applies anti-piracy forensic watermarking, emits noindex/noarchive/noai headers, skips analytics
 * - Inline paragraph-anchored notes + author resolution in Beta Preview and Story Manager Inspector
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_BETA_PREVIEW_DB_VERSION')) {
    define('HW_BETA_PREVIEW_DB_VERSION', '1.0.0');
}

if (!function_exists('hw_beta_preview_table')) {
    function hw_beta_preview_table(string $suffix): string {
        if (function_exists('hw_table_name')) {
            return hw_table_name($suffix);
        }
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }
}

if (!function_exists('hw_beta_preview_install_tables')) {
    function hw_beta_preview_install_tables(): void {
        if (get_option('hw_beta_preview_db_v') === HW_BETA_PREVIEW_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $links_table = hw_beta_preview_table('hw_beta_preview_links');
        dbDelta("CREATE TABLE {$links_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            token_hash CHAR(64) NOT NULL,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            chapter_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            author_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            label VARCHAR(120) NOT NULL DEFAULT '',
            allow_notes TINYINT(1) NOT NULL DEFAULT 1,
            max_uses INT UNSIGNED NOT NULL DEFAULT 0,
            use_count INT UNSIGNED NOT NULL DEFAULT 0,
            expires_at DATETIME NULL,
            revoked_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_token_hash (token_hash),
            KEY idx_story_chapter (story_id, chapter_id),
            KEY idx_author (author_id)
        ) {$charset};");

        $notes_table = hw_beta_preview_table('hw_beta_notes');
        dbDelta("CREATE TABLE {$notes_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            link_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            chapter_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            paragraph_index INT NOT NULL DEFAULT -1,
            paragraph_quote VARCHAR(180) NOT NULL DEFAULT '',
            reviewer_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            reviewer_name VARCHAR(80) NOT NULL DEFAULT '',
            note_text TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            created_at DATETIME NOT NULL,
            resolved_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_chapter_status (chapter_id, status),
            KEY idx_story_status (story_id, status),
            KEY idx_link (link_id)
        ) {$charset};");

        update_option('hw_beta_preview_db_v', HW_BETA_PREVIEW_DB_VERSION, false);
    }
}

if (!function_exists('hw_beta_preview_register_rewrite')) {
    function hw_beta_preview_register_rewrite(): void {
        add_rewrite_rule('^beta/([A-Za-z0-9_-]{32,96})/?$', 'index.php?hw_beta_token=$matches[1]', 'top');
    }
}
add_action('init', 'hw_beta_preview_register_rewrite', 12);

add_filter('query_vars', static function (array $vars): array {
    $vars[] = 'hw_beta_token';
    return $vars;
});

if (!function_exists('hw_beta_token_hash')) {
    function hw_beta_token_hash(string $token): string {
        return hash('sha256', trim($token));
    }
}

if (!function_exists('hw_beta_user_can_manage_story')) {
    function hw_beta_user_can_manage_story(int $story_id, int $user_id = 0): bool {
        $user_id = $user_id > 0 ? $user_id : get_current_user_id();
        if ($story_id <= 0 || $user_id <= 0) {
            return false;
        }
        $post = get_post($story_id);
        if (!$post instanceof WP_Post || $post->post_type !== 'story') {
            return false;
        }
        return ((int) $post->post_author === $user_id) || user_can($user_id, 'edit_others_posts');
    }
}

if (!function_exists('hw_beta_link_create')) {
    /**
     * Mint a private beta-reader link. Returns raw token once; only SHA-256 hash is stored.
     *
     * @param array{label?:string,allow_notes?:bool,max_uses?:int,expires_days?:int} $opts
     * @return array<string,mixed>|WP_Error
     */
    function hw_beta_link_create(int $author_id, int $story_id, int $chapter_id = 0, array $opts = []) {
        if (!hw_beta_user_can_manage_story($story_id, $author_id)) {
            return new WP_Error('forbidden', __('You do not own this story.', 'default'), ['status' => 403]);
        }
        if ($chapter_id > 0) {
            $ch = get_post($chapter_id);
            if (!$ch instanceof WP_Post || $ch->post_type !== 'chapter' || (int) get_post_meta($chapter_id, 'story', true) !== $story_id) {
                return new WP_Error('invalid_chapter', __('Invalid chapter for this story.', 'default'), ['status' => 400]);
            }
        }
        hw_beta_preview_install_tables();
        try {
            $token = bin2hex(random_bytes(24));
        } catch (Exception $e) {
            $token = wp_generate_password(48, false, false);
        }
        $token_hash = hw_beta_token_hash($token);
        $label = mb_substr(sanitize_text_field((string) ($opts['label'] ?? '')), 0, 120);
        if ($label === '') {
            $label = __('Beta Review', 'default');
        }
        $allow_notes = !array_key_exists('allow_notes', $opts) || !empty($opts['allow_notes']) ? 1 : 0;
        $max_uses = max(0, min(500, (int) ($opts['max_uses'] ?? 0)));
        $expires_days = max(0, min(90, (int) ($opts['expires_days'] ?? 7)));
        $now_gmt = gmdate('Y-m-d H:i:s');
        $expires_at = $expires_days > 0 ? gmdate('Y-m-d H:i:s', time() + ($expires_days * DAY_IN_SECONDS)) : null;

        global $wpdb;
        $table = hw_beta_preview_table('hw_beta_preview_links');
        $inserted = $wpdb->insert(
            $table,
            [
                'token_hash' => $token_hash,
                'story_id' => $story_id,
                'chapter_id' => $chapter_id,
                'author_id' => $author_id,
                'label' => $label,
                'allow_notes' => $allow_notes,
                'max_uses' => $max_uses,
                'use_count' => 0,
                'expires_at' => $expires_at,
                'revoked_at' => null,
                'created_at' => $now_gmt,
            ],
            ['%s', '%d', '%d', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%s']
        );
        if ($inserted === false) {
            return new WP_Error('db_error', __('Could not create beta link.', 'default'), ['status' => 500]);
        }
        $id = (int) $wpdb->insert_id;
        return [
            'id' => $id,
            'token' => $token,
            'url' => home_url('/beta/' . $token . '/'),
            'story_id' => $story_id,
            'chapter_id' => $chapter_id,
            'label' => $label,
            'allow_notes' => $allow_notes === 1,
            'max_uses' => $max_uses,
            'use_count' => 0,
            'expires_at' => $expires_at,
            'created_at' => $now_gmt,
        ];
    }
}

if (!function_exists('hw_beta_link_validate')) {
    /**
     * Validate a raw beta token against stored SHA-256 hash, expiry, revocation, and use cap.
     *
     * @return array<string,mixed>|WP_Error
     */
    function hw_beta_link_validate(string $token) {
        $token = trim($token);
        if (!preg_match('/^[A-Za-z0-9_-]{32,96}$/', $token)) {
            return new WP_Error('not_found', __('Beta preview link not found.', 'default'), ['status' => 404]);
        }
        global $wpdb;
        $table = hw_beta_preview_table('hw_beta_preview_links');
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM %i WHERE token_hash = %s LIMIT 1', $table, hw_beta_token_hash($token)),
            ARRAY_A
        );
        if (!is_array($row)) {
            return new WP_Error('not_found', __('Beta preview link not found.', 'default'), ['status' => 404]);
        }
        if (!empty($row['revoked_at'])) {
            return new WP_Error('revoked', __('This beta preview link has been revoked.', 'default'), ['status' => 410]);
        }
        if (!empty($row['expires_at'])) {
            $exp_ts = strtotime((string) $row['expires_at'] . ' GMT');
            if ($exp_ts && $exp_ts <= time()) {
                return new WP_Error('expired', __('This beta preview link has expired.', 'default'), ['status' => 410]);
            }
        }
        $max_uses = (int) ($row['max_uses'] ?? 0);
        $use_count = (int) ($row['use_count'] ?? 0);
        if ($max_uses > 0 && $use_count >= $max_uses) {
            return new WP_Error('max_used', __('This beta preview link has reached its view limit.', 'default'), ['status' => 410]);
        }
        return $row;
    }
}

if (!function_exists('hw_beta_link_revoke')) {
    /**
     * @return bool|WP_Error
     */
    function hw_beta_link_revoke(int $link_id, int $user_id = 0) {
        $user_id = $user_id > 0 ? $user_id : get_current_user_id();
        global $wpdb;
        $table = hw_beta_preview_table('hw_beta_preview_links');
        $row = $wpdb->get_row($wpdb->prepare('SELECT id, story_id, author_id FROM %i WHERE id = %d LIMIT 1', $table, $link_id), ARRAY_A);
        if (!is_array($row)) {
            return new WP_Error('not_found', __('Beta link not found.', 'default'), ['status' => 404]);
        }
        if (!hw_beta_user_can_manage_story((int) $row['story_id'], $user_id)) {
            return new WP_Error('forbidden', __('Unauthorized.', 'default'), ['status' => 403]);
        }
        $wpdb->update(
            $table,
            ['revoked_at' => gmdate('Y-m-d H:i:s')],
            ['id' => $link_id],
            ['%s'],
            ['%d']
        );
        return true;
    }
}

if (!function_exists('hw_beta_notes_for_chapter')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_beta_notes_for_chapter(int $story_id, int $chapter_id = 0): array {
        global $wpdb;
        $table = hw_beta_preview_table('hw_beta_notes');
        if ($chapter_id > 0) {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT * FROM %i WHERE story_id = %d AND chapter_id = %d ORDER BY created_at DESC LIMIT 200',
                $table,
                $story_id,
                $chapter_id
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT * FROM %i WHERE story_id = %d ORDER BY created_at DESC LIMIT 200',
                $table,
                $story_id
            ), ARRAY_A);
        }
        $out = [];
        foreach ($rows ?: [] as $r) {
            $out[] = [
                'id' => (int) $r['id'],
                'link_id' => (int) $r['link_id'],
                'story_id' => (int) $r['story_id'],
                'chapter_id' => (int) $r['chapter_id'],
                'paragraph_index' => (int) $r['paragraph_index'],
                'paragraph_quote' => (string) $r['paragraph_quote'],
                'reviewer_user_id' => (int) $r['reviewer_user_id'],
                'reviewer_name' => (string) $r['reviewer_name'],
                'note_text' => (string) $r['note_text'],
                'status' => (string) $r['status'],
                'created_at' => (string) $r['created_at'],
                'resolved_at' => $r['resolved_at'] ? (string) $r['resolved_at'] : null,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_beta_note_create')) {
    /**
     * @return array<string,mixed>|WP_Error
     */
    function hw_beta_note_create(array $link, int $chapter_id, int $paragraph_index, string $paragraph_quote, string $reviewer_name, string $note_text, int $reviewer_user_id = 0) {
        if (empty($link['allow_notes'])) {
            return new WP_Error('notes_disabled', __('Notes are disabled for this beta link.', 'default'), ['status' => 403]);
        }
        $note_text = trim(mb_substr(sanitize_textarea_field($note_text), 0, 2000));
        if ($note_text === '') {
            return new WP_Error('empty_note', __('Write a note first.', 'default'), ['status' => 400]);
        }
        $story_id = (int) ($link['story_id'] ?? 0);
        if ((int) ($link['chapter_id'] ?? 0) > 0) {
            $chapter_id = (int) $link['chapter_id'];
        }
        if ($chapter_id <= 0 || (int) get_post_meta($chapter_id, 'story', true) !== $story_id) {
            return new WP_Error('invalid_chapter', __('Invalid chapter.', 'default'), ['status' => 400]);
        }
        $quote = trim(mb_substr(sanitize_text_field($paragraph_quote), 0, 180));
        $name = trim(mb_substr(sanitize_text_field($reviewer_name), 0, 80));
        if ($name === '' && $reviewer_user_id > 0) {
            $u = get_userdata($reviewer_user_id);
            if ($u) {
                $name = (string) $u->display_name;
            }
        }
        if ($name === '') {
            $name = __('Beta Reader', 'default');
        }
        $now_gmt = gmdate('Y-m-d H:i:s');
        global $wpdb;
        $table = hw_beta_preview_table('hw_beta_notes');
        $ok = $wpdb->insert(
            $table,
            [
                'link_id' => (int) ($link['id'] ?? 0),
                'story_id' => $story_id,
                'chapter_id' => $chapter_id,
                'paragraph_index' => max(-1, $paragraph_index),
                'paragraph_quote' => $quote,
                'reviewer_user_id' => max(0, $reviewer_user_id),
                'reviewer_name' => $name,
                'note_text' => $note_text,
                'status' => 'open',
                'created_at' => $now_gmt,
                'resolved_at' => null,
            ],
            ['%d', '%d', '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s']
        );
        if ($ok === false) {
            return new WP_Error('db_error', __('Could not save beta note.', 'default'), ['status' => 500]);
        }
        return [
            'id' => (int) $wpdb->insert_id,
            'link_id' => (int) ($link['id'] ?? 0),
            'story_id' => $story_id,
            'chapter_id' => $chapter_id,
            'paragraph_index' => max(-1, $paragraph_index),
            'paragraph_quote' => $quote,
            'reviewer_user_id' => max(0, $reviewer_user_id),
            'reviewer_name' => $name,
            'note_text' => $note_text,
            'status' => 'open',
            'created_at' => $now_gmt,
            'resolved_at' => null,
        ];
    }
}

if (!function_exists('hw_beta_note_resolve')) {
    /**
     * @return array<string,mixed>|WP_Error
     */
    function hw_beta_note_resolve(int $note_id, string $next_status = 'resolved', int $user_id = 0) {
        $user_id = $user_id > 0 ? $user_id : get_current_user_id();
        $next_status = $next_status === 'open' ? 'open' : 'resolved';
        global $wpdb;
        $table = hw_beta_preview_table('hw_beta_notes');
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $note_id), ARRAY_A);
        if (!is_array($row)) {
            return new WP_Error('not_found', __('Beta note not found.', 'default'), ['status' => 404]);
        }
        if (!hw_beta_user_can_manage_story((int) $row['story_id'], $user_id)) {
            return new WP_Error('forbidden', __('Only the story author can resolve beta notes.', 'default'), ['status' => 403]);
        }
        $resolved_at = $next_status === 'resolved' ? gmdate('Y-m-d H:i:s') : null;
        $wpdb->update(
            $table,
            ['status' => $next_status, 'resolved_at' => $resolved_at],
            ['id' => $note_id],
            ['%s', '%s'],
            ['%d']
        );
        return [
            'id' => $note_id,
            'status' => $next_status,
            'resolved_at' => $resolved_at,
        ];
    }
}

if (!function_exists('hw_beta_number_paragraphs')) {
    /**
     * Annotate chapter <p> elements with sequential paragraph numbers for click-to-note anchoring.
     *
     * @return array{html:string,count:int}
     */
    function hw_beta_number_paragraphs(string $html): array {
        $index = 0;
        $annotated = preg_replace_callback(
            '/<p(\b[^>]*)>/i',
            static function (array $m) use (&$index): string {
                $attrs = (string) ($m[1] ?? '');
                if (stripos($attrs, 'aria-hidden="true"') !== false) {
                    return $m[0];
                }
                $index++;
                return '<p' . $attrs . ' data-hw-beta-para="' . $index . '">';
            },
            $html
        );
        return [
            'html' => is_string($annotated) ? $annotated : $html,
            'count' => $index,
        ];
    }
}

if (!function_exists('hw_beta_resolve_chapter_payload')) {
    /**
     * Resolve chapter prose for a beta link: supports unpublished chapters and
     * _hw_chapter_working_draft buffers on published chapters, watermarked via anti-piracy.
     *
     * @return array<string,mixed>|WP_Error
     */
    function hw_beta_resolve_chapter_payload(array $link, int $requested_chapter_id = 0) {
        $story_id = (int) ($link['story_id'] ?? 0);
        $story = get_post($story_id);
        if (!$story instanceof WP_Post || $story->post_type !== 'story') {
            return new WP_Error('not_found', __('Story not found.', 'default'), ['status' => 404]);
        }
        $chapters = function_exists('hw_ad_chapter_list_for_story') ? hw_ad_chapter_list_for_story($story_id) : [];
        $target_id = (int) ($link['chapter_id'] ?? 0);
        if ($target_id <= 0 && $requested_chapter_id > 0) {
            foreach ($chapters as $ch) {
                if ((int) ($ch['id'] ?? 0) === $requested_chapter_id) {
                    $target_id = $requested_chapter_id;
                    break;
                }
            }
        }
        if ($target_id <= 0 && !empty($chapters)) {
            $target_id = (int) ($chapters[0]['id'] ?? 0);
        }
        $chapter = $target_id > 0 ? get_post($target_id) : null;
        if (!$chapter instanceof WP_Post || $chapter->post_type !== 'chapter' || (int) get_post_meta($target_id, 'story', true) !== $story_id) {
            return new WP_Error('no_chapter', __('No chapter available for preview.', 'default'), ['status' => 404]);
        }

        $title = function_exists('hw_plain_display_text') ? hw_plain_display_text(get_the_title($chapter)) : (string) $chapter->post_title;
        $raw_html = (string) $chapter->post_content;
        $draft_label = $chapter->post_status === 'publish' ? __('Live', 'default') : __('Draft', 'default');

        if ($chapter->post_status === 'publish' && function_exists('hw_ad_chapter_get_working_draft')) {
            $working = hw_ad_chapter_get_working_draft($target_id);
            if (is_array($working)) {
                if (!empty($working['title'])) {
                    $title = (string) $working['title'];
                }
                if (!empty($working['content'])) {
                    $raw_html = (string) $working['content'];
                }
                $draft_label = __('Working Draft', 'default');
            }
        }

        if (function_exists('hw_story_manager_mentions_to_text')) {
            $raw_html = hw_story_manager_mentions_to_text($raw_html, $story_id);
        }
        $clean_html = function_exists('hw_story_manager_kses_chapter')
            ? hw_story_manager_kses_chapter($raw_html)
            : wp_kses_post($raw_html);
        $formatted_html = wpautop($clean_html);
        if (function_exists('hw_anti_piracy_protect_chapter_html')) {
            $formatted_html = hw_anti_piracy_protect_chapter_html($formatted_html, $target_id, $story_id);
        }
        $numbered = hw_beta_number_paragraphs($formatted_html);

        return [
            'story_id' => $story_id,
            'story_title' => function_exists('hw_plain_display_text') ? hw_plain_display_text(get_the_title($story)) : (string) $story->post_title,
            'author_name' => (string) get_the_author_meta('display_name', (int) $story->post_author),
            'chapter_id' => $target_id,
            'chapter_title' => $title,
            'draft_label' => $draft_label,
            'word_count' => str_word_count(wp_strip_all_tags($clean_html)),
            'html' => $numbered['html'],
            'paragraph_count' => $numbered['count'],
            'chapters' => ((int) ($link['chapter_id'] ?? 0) > 0) ? [] : $chapters,
        ];
    }
}

if (!function_exists('hw_beta_preview_render_error')) {
    function hw_beta_preview_render_error(int $status, string $message): void {
        status_header($status);
        header('X-Robots-Tag: noindex, nofollow, noarchive, noai');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        ?><!doctype html>
        <html <?php language_attributes(); ?> data-hw-theme="dark">
        <head>
            <meta charset="<?php bloginfo('charset'); ?>" />
            <meta name="viewport" content="width=device-width, initial-scale=1" />
            <meta name="robots" content="noindex,nofollow,noarchive,noai" />
            <title><?php echo esc_html__('Beta Preview Unavailable', 'default'); ?> — HearthWrite</title>
            <?php wp_head(); ?>
        </head>
        <body class="hw-beta-page">
            <main class="hw-beta-err">
                <section class="hw-beta-err__card">
                    <span class="hw-beta-pill"><i class="hw-beta-dot" aria-hidden="true"></i><?php esc_html_e('Beta Preview', 'default'); ?></span>
                    <h1><?php echo esc_html($message); ?></h1>
                    <a class="hw-beta-btn hw-beta-btn--pri" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Return to HearthWrite', 'default'); ?></a>
                </section>
            </main>
            <?php wp_footer(); ?>
        </body>
        </html><?php
        exit;
    }
}

if (!function_exists('hw_beta_preview_enqueue_assets')) {
    function hw_beta_preview_enqueue_assets(): void {
        if (function_exists('hw_enqueue_design_tokens')) {
            hw_enqueue_design_tokens();
        }
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $css_rel = is_readable($dir . 'CSS/HearthWriteBetaPreview.min.css') ? 'CSS/HearthWriteBetaPreview.min.css' : 'CSS/HearthWriteBetaPreview.css';
        if (is_readable($dir . $css_rel)) {
            wp_enqueue_style('hw-beta-preview', $uri . $css_rel, ['kchw-hw-design-tokens'], (string) filemtime($dir . $css_rel));
        }
        $js_rel = is_readable($dir . 'JS/HearthWriteBetaPreview.min.js') ? 'JS/HearthWriteBetaPreview.min.js' : 'JS/HearthWriteBetaPreview.js';
        if (is_readable($dir . $js_rel)) {
            wp_enqueue_script('hw-beta-preview', $uri . $js_rel, [], (string) filemtime($dir . $js_rel), true);
        }
    }
}

add_action('template_redirect', static function (): void {
    $token = (string) get_query_var('hw_beta_token', '');
    if ($token === '') {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    add_filter('hw_reader_tracking_should_log', '__return_false');
    add_filter('hw_global_nav_should_render', '__return_false');
    hw_beta_preview_enqueue_assets();

    $link = hw_beta_link_validate($token);
    if (is_wp_error($link)) {
        $data = $link->get_error_data();
        $code = is_array($data) && isset($data['status']) ? (int) $data['status'] : 404;
        hw_beta_preview_render_error($code, $link->get_error_message());
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only chapter selector on tokenized link
    $req_ch = isset($_GET['chapter_id']) ? absint($_GET['chapter_id']) : 0;
    $payload = hw_beta_resolve_chapter_payload($link, $req_ch);
    if (is_wp_error($payload)) {
        hw_beta_preview_render_error(404, $payload->get_error_message());
    }

    // Increment view counter atomically.
    global $wpdb;
    $links_table = hw_beta_preview_table('hw_beta_preview_links');
    $wpdb->query($wpdb->prepare('UPDATE %i SET use_count = use_count + 1 WHERE id = %d', $links_table, (int) $link['id']));

    $notes = hw_beta_notes_for_chapter((int) $payload['story_id'], (int) $payload['chapter_id']);
    $is_author = hw_beta_user_can_manage_story((int) $payload['story_id']);
    $open_count = count(array_filter($notes, static fn (array $n): bool => ($n['status'] ?? '') === 'open'));

    $expires_label = '';
    if (!empty($link['expires_at'])) {
        $diff = strtotime((string) $link['expires_at'] . ' GMT') - time();
        if ($diff > 0) {
            $days = max(1, (int) ceil($diff / DAY_IN_SECONDS));
            $expires_label = sprintf(_n('Expires in %d day', 'Expires in %d days', $days, 'default'), $days);
        }
    }

    header('X-Robots-Tag: noindex, nofollow, noarchive, noai');
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    status_header(200);

    $boot = [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'token' => $token,
        'noteNonce' => wp_create_nonce('hw_beta_note_nonce'),
        'storyNonce' => $is_author ? wp_create_nonce('hw_story_nonce') : '',
        'storyId' => (int) $payload['story_id'],
        'chapterId' => (int) $payload['chapter_id'],
        'allowNotes' => !empty($link['allow_notes']),
        'canResolve' => $is_author,
        'notes' => $notes,
    ];
    ?><!doctype html>
    <html <?php language_attributes(); ?> data-hw-theme="dark">
    <head>
        <meta charset="<?php bloginfo('charset'); ?>" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="robots" content="noindex,nofollow,noarchive,noai" />
        <title><?php echo esc_html((string) $payload['chapter_title']); ?> — <?php esc_html_e('Beta Preview', 'default'); ?></title>
        <?php wp_head(); ?>
    </head>
    <body class="hw-beta-page">
        <header class="hw-beta-top">
            <div class="hw-beta-top__left">
                <a class="hw-beta-brand" href="<?php echo esc_url(home_url('/')); ?>">HearthWrite</a>
                <span class="hw-beta-sep" aria-hidden="true">/</span>
                <span class="hw-beta-story"><?php echo esc_html((string) $payload['story_title']); ?></span>
                <?php if (!empty($payload['chapters'])) : ?>
                    <span class="hw-beta-sep" aria-hidden="true">/</span>
                    <select class="hw-beta-ch-select" aria-label="<?php esc_attr_e('Chapter', 'default'); ?>" data-hw-beta-ch-select>
                        <?php foreach ($payload['chapters'] as $ch_item) : ?>
                            <option value="<?php echo esc_attr((string) (int) $ch_item['id']); ?>" <?php selected((int) $ch_item['id'], (int) $payload['chapter_id']); ?>>
                                <?php echo esc_html((string) ($ch_item['title'] ?? 'Untitled')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            <div class="hw-beta-top__right">
                <span class="hw-beta-pill"><i class="hw-beta-dot" aria-hidden="true"></i><?php esc_html_e('Beta Preview', 'default'); ?></span>
                <button type="button" class="hw-beta-icon-btn" data-hw-beta-font aria-label="<?php esc_attr_e('Text size', 'default'); ?>">Aa</button>
                <button type="button" class="hw-beta-icon-btn" data-hw-beta-theme aria-label="<?php esc_attr_e('Switch theme', 'default'); ?>">◐</button>
                <a class="hw-beta-btn" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Finish Review', 'default'); ?></a>
            </div>
        </header>

        <div class="hw-beta-shell" data-hw-beta-root>
            <article class="hw-beta-prose-col">
                <header class="hw-beta-head">
                    <h1><?php echo esc_html((string) $payload['chapter_title']); ?></h1>
                    <div class="hw-beta-meta">
                        <span><?php echo esc_html(sprintf(__('by %s', 'default'), (string) $payload['author_name'])); ?></span>
                        <span aria-hidden="true">·</span>
                        <span><?php echo esc_html(sprintf(__('%s words', 'default'), number_format_i18n((int) $payload['word_count']))); ?></span>
                        <span class="hw-beta-badge"><?php echo esc_html((string) $payload['draft_label']); ?></span>
                        <?php if ($expires_label !== '') : ?>
                            <span aria-hidden="true">·</span>
                            <span><?php echo esc_html($expires_label); ?></span>
                        <?php endif; ?>
                    </div>
                </header>
                <div class="hw-beta-body" data-hw-beta-body>
                    <?php echo $payload['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- KSES-sanitized & watermarked ?>
                </div>
            </article>

            <aside class="hw-beta-rail" aria-label="<?php esc_attr_e('Beta Notes', 'default'); ?>">
                <div class="hw-beta-rail__head">
                    <h2><?php esc_html_e('Beta Notes', 'default'); ?></h2>
                    <span class="hw-beta-count-pill" data-hw-beta-open-count><?php echo esc_html(sprintf(__('%d open', 'default'), $open_count)); ?></span>
                </div>
                <div class="hw-beta-seg" role="tablist" aria-label="<?php esc_attr_e('Filter notes', 'default'); ?>">
                    <button type="button" role="tab" aria-selected="true" class="is-on" data-hw-beta-filter="all"><?php echo esc_html(sprintf(__('All (%d)', 'default'), count($notes))); ?></button>
                    <button type="button" role="tab" aria-selected="false" data-hw-beta-filter="open"><?php echo esc_html(sprintf(__('Open (%d)', 'default'), $open_count)); ?></button>
                    <button type="button" role="tab" aria-selected="false" data-hw-beta-filter="resolved"><?php echo esc_html(sprintf(__('Resolved (%d)', 'default'), count($notes) - $open_count)); ?></button>
                </div>
                <div class="hw-beta-notes-list" data-hw-beta-notes-list></div>
            </aside>
        </div>

        <script>window.HearthwriteBetaPreview=<?php echo wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
        <?php wp_footer(); ?>
    </body>
    </html><?php
    exit;
}, 5);

/* ─── AJAX Endpoints ─────────────────────────────────────────────────── */

if (!function_exists('hw_beta_ajax_link_create')) {
    function hw_beta_ajax_link_create(): void {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('beta_link_create', 20, 60);
        }
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
        $opts = [
            'label' => isset($_POST['label']) ? sanitize_text_field(wp_unslash((string) $_POST['label'])) : '',
            'allow_notes' => !isset($_POST['allow_notes']) || sanitize_text_field(wp_unslash((string) $_POST['allow_notes'])) !== '0',
            'max_uses' => isset($_POST['max_uses']) ? absint($_POST['max_uses']) : 0,
            'expires_days' => isset($_POST['expires_days']) ? absint($_POST['expires_days']) : 7,
        ];
        $res = hw_beta_link_create(get_current_user_id(), $story_id, $chapter_id, $opts);
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            wp_send_json_error(['message' => $res->get_error_message()], is_array($data) && isset($data['status']) ? (int) $data['status'] : 400);
        }
        wp_send_json_success(['link' => $res]);
    }
}
add_action('wp_ajax_hw_beta_link_create', 'hw_beta_ajax_link_create');

if (!function_exists('hw_beta_ajax_link_revoke')) {
    function hw_beta_ajax_link_revoke(): void {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        $link_id = isset($_POST['link_id']) ? absint($_POST['link_id']) : 0;
        $res = hw_beta_link_revoke($link_id, get_current_user_id());
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            wp_send_json_error(['message' => $res->get_error_message()], is_array($data) && isset($data['status']) ? (int) $data['status'] : 400);
        }
        wp_send_json_success(['revoked' => $link_id]);
    }
}
add_action('wp_ajax_hw_beta_link_revoke', 'hw_beta_ajax_link_revoke');

if (!function_exists('hw_beta_ajax_link_list')) {
    function hw_beta_ajax_link_list(): void {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
        if (!hw_beta_user_can_manage_story($story_id)) {
            wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
        }
        global $wpdb;
        $table = hw_beta_preview_table('hw_beta_preview_links');
        if ($chapter_id > 0) {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT id, story_id, chapter_id, label, allow_notes, max_uses, use_count, expires_at, revoked_at, created_at FROM %i WHERE story_id = %d AND (chapter_id = %d OR chapter_id = 0) AND revoked_at IS NULL ORDER BY created_at DESC LIMIT 50',
                $table,
                $story_id,
                $chapter_id
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT id, story_id, chapter_id, label, allow_notes, max_uses, use_count, expires_at, revoked_at, created_at FROM %i WHERE story_id = %d AND revoked_at IS NULL ORDER BY created_at DESC LIMIT 50',
                $table,
                $story_id
            ), ARRAY_A);
        }
        $links = [];
        foreach ($rows ?: [] as $r) {
            $links[] = [
                'id' => (int) $r['id'],
                'story_id' => (int) $r['story_id'],
                'chapter_id' => (int) $r['chapter_id'],
                'label' => (string) $r['label'],
                'allow_notes' => (int) $r['allow_notes'] === 1,
                'max_uses' => (int) $r['max_uses'],
                'use_count' => (int) $r['use_count'],
                'expires_at' => $r['expires_at'] ? (string) $r['expires_at'] : null,
                'created_at' => (string) $r['created_at'],
            ];
        }
        wp_send_json_success([
            'links' => $links,
            'notes' => hw_beta_notes_for_chapter($story_id, $chapter_id),
        ]);
    }
}
add_action('wp_ajax_hw_beta_link_list', 'hw_beta_ajax_link_list');

if (!function_exists('hw_beta_ajax_note_submit')) {
    function hw_beta_ajax_note_submit(): void {
        check_ajax_referer('hw_beta_note_nonce', 'nonce');
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('beta_note_submit', 20, 60);
        }
        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash((string) $_POST['token'])) : '';
        $link = hw_beta_link_validate($token);
        if (is_wp_error($link)) {
            $data = $link->get_error_data();
            wp_send_json_error(['message' => $link->get_error_message()], is_array($data) && isset($data['status']) ? (int) $data['status'] : 403);
        }
        $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
        $para_idx = isset($_POST['paragraph_index']) ? (int) $_POST['paragraph_index'] : -1;
        $quote = isset($_POST['paragraph_quote']) ? sanitize_textarea_field(wp_unslash((string) $_POST['paragraph_quote'])) : '';
        $name = isset($_POST['reviewer_name']) ? sanitize_text_field(wp_unslash((string) $_POST['reviewer_name'])) : '';
        $text = isset($_POST['note_text']) ? sanitize_textarea_field(wp_unslash((string) $_POST['note_text'])) : '';

        $res = hw_beta_note_create($link, $chapter_id, $para_idx, $quote, $name, $text, get_current_user_id());
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            wp_send_json_error(['message' => $res->get_error_message()], is_array($data) && isset($data['status']) ? (int) $data['status'] : 400);
        }
        wp_send_json_success(['note' => $res]);
    }
}
add_action('wp_ajax_hw_beta_note_submit', 'hw_beta_ajax_note_submit');
add_action('wp_ajax_nopriv_hw_beta_note_submit', 'hw_beta_ajax_note_submit');

if (!function_exists('hw_beta_ajax_note_resolve')) {
    function hw_beta_ajax_note_resolve(): void {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        $note_id = isset($_POST['note_id']) ? absint($_POST['note_id']) : 0;
        $status = isset($_POST['status']) ? sanitize_key((string) wp_unslash($_POST['status'])) : 'resolved';
        $res = hw_beta_note_resolve($note_id, $status, get_current_user_id());
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            wp_send_json_error(['message' => $res->get_error_message()], is_array($data) && isset($data['status']) ? (int) $data['status'] : 400);
        }
        wp_send_json_success($res);
    }
}
add_action('wp_ajax_hw_beta_note_resolve', 'hw_beta_ajax_note_resolve');
