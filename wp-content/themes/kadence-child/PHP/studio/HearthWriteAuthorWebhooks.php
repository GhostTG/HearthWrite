<?php
/**
 * HearthWrite Discord & Custom Author Webhooks.
 *
 * - Strict SSRF-safe HTTPS validation (Discord allowlist + private/loopback/metadata IP blocking)
 * - HMAC-SHA256 signing (X-HearthWrite-Signature) for custom HTTPS webhooks
 * - Deduplicated single WP-Cron dispatch on non-publish -> publish chapter transitions
 * - Studio Settings Clay tray with live Discord Embed Preview (tall full-height 2:3 cover)
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_AUTHOR_WEBHOOKS_DB_VERSION')) {
    define('HW_AUTHOR_WEBHOOKS_DB_VERSION', '1.0.0');
}

if (!function_exists('hw_author_webhooks_table')) {
    function hw_author_webhooks_table(): string {
        if (function_exists('hw_table_name')) {
            return hw_table_name('hw_author_webhooks');
        }
        global $wpdb;
        return $wpdb->prefix . 'hw_author_webhooks';
    }
}

if (!function_exists('hw_author_webhooks_install_tables')) {
    function hw_author_webhooks_install_tables(): void {
        if (get_option('hw_author_webhooks_db_v') === HW_AUTHOR_WEBHOOKS_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $table = hw_author_webhooks_table();

        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            author_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            provider VARCHAR(24) NOT NULL DEFAULT 'discord',
            label VARCHAR(80) NOT NULL DEFAULT '',
            endpoint_url VARCHAR(512) NOT NULL DEFAULT '',
            secret_hash VARCHAR(128) NOT NULL DEFAULT '',
            role_mention VARCHAR(48) NOT NULL DEFAULT '',
            include_excerpt TINYINT(1) NOT NULL DEFAULT 1,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            last_status INT NOT NULL DEFAULT 0,
            last_sent_at DATETIME NULL,
            last_error VARCHAR(240) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_author_story (author_id, story_id),
            KEY idx_active (is_active)
        ) {$charset};");

        update_option('hw_author_webhooks_db_v', HW_AUTHOR_WEBHOOKS_DB_VERSION, false);
    }
}

if (!function_exists('hw_author_webhook_is_public_ip')) {
    function hw_author_webhook_is_public_ip(string $ip): bool {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}

if (!function_exists('hw_author_webhook_validate_url')) {
    /**
     * Strict SSRF-safe webhook URL validation.
     *
     * @param callable|null $dns_resolver Optional resolver(string $host): list<string> for deterministic testing.
     * @return true|WP_Error
     */
    function hw_author_webhook_validate_url(string $url, string $provider = 'discord', ?callable $dns_resolver = null) {
        $url = trim($url);
        $provider = $provider === 'custom' ? 'custom' : 'discord';
        if ($url === '' || strlen($url) > 512) {
            return new WP_Error('invalid_url', __('Enter a valid HTTPS webhook URL.', 'default'), ['status' => 400]);
        }
        $parts = wp_parse_url($url);
        if (!is_array($parts)) {
            return new WP_Error('invalid_url', __('Malformed webhook URL.', 'default'), ['status' => 400]);
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return new WP_Error('https_required', __('Webhook URLs must use HTTPS.', 'default'), ['status' => 400]);
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return new WP_Error('creds_blocked', __('Credentials in webhook URLs are not allowed.', 'default'), ['status' => 400]);
        }
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '') {
            return new WP_Error('invalid_host', __('Missing webhook host.', 'default'), ['status' => 400]);
        }
        $path = (string) ($parts['path'] ?? '');
        $port = isset($parts['port']) ? (int) $parts['port'] : 443;

        if ($provider === 'discord') {
            if (!in_array($host, ['discord.com', 'discordapp.com'], true) || $port !== 443) {
                return new WP_Error('discord_host', __('Discord webhooks must use discord.com or discordapp.com.', 'default'), ['status' => 400]);
            }
            if (!preg_match('#^/api/webhooks/\d+/[A-Za-z0-9_-]+$#', $path)) {
                return new WP_Error('discord_path', __('Invalid Discord webhook path.', 'default'), ['status' => 400]);
            }
            return true;
        }

        if ($host === 'localhost' || substr($host, -6) === '.local' || substr($host, -9) === '.internal') {
            return new WP_Error('ssrf_blocked', __('Private or local webhook hosts are blocked.', 'default'), ['status' => 400]);
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (!hw_author_webhook_is_public_ip($host)) {
                return new WP_Error('ssrf_blocked', __('Private, loopback, or metadata IP addresses are blocked.', 'default'), ['status' => 400]);
            }
            return true;
        }

        $ips = [];
        if ($dns_resolver !== null) {
            $resolved = $dns_resolver($host);
            if (is_array($resolved)) {
                $ips = $resolved;
            }
        } else {
            $a = @gethostbynamel($host);
            if (is_array($a)) {
                $ips = $a;
            }
        }
        if (empty($ips)) {
            return new WP_Error('dns_failed', __('Could not resolve webhook host.', 'default'), ['status' => 400]);
        }
        foreach ($ips as $ip) {
            if (!hw_author_webhook_is_public_ip((string) $ip)) {
                return new WP_Error('ssrf_blocked', __('Webhook host resolves to a restricted IP address.', 'default'), ['status' => 400]);
            }
        }
        return true;
    }
}

if (!function_exists('hw_author_webhook_sign_payload')) {
    function hw_author_webhook_sign_payload(string $json_body, string $secret): string {
        return 'sha256=' . hash_hmac('sha256', $json_body, $secret);
    }
}

if (!function_exists('hw_author_webhook_mask_url')) {
    function hw_author_webhook_mask_url(string $url): string {
        if (preg_match('#^(https://[^/]+/api/webhooks/\d+/)([A-Za-z0-9_-]{4}).*([A-Za-z0-9_-]{4})$#', $url, $m)) {
            return $m[1] . $m[2] . '••••' . $m[3];
        }
        $parts = wp_parse_url($url);
        if (is_array($parts) && !empty($parts['host'])) {
            return 'https://' . $parts['host'] . '/••••';
        }
        return 'https://••••';
    }
}

if (!function_exists('hw_author_webhook_build_discord_payload')) {
    /**
     * @param array<string,mixed> $webhook
     * @return array<string,mixed>
     */
    function hw_author_webhook_build_discord_payload(int $story_id, int $chapter_id, array $webhook): array {
        $story = get_post($story_id);
        $chapter = get_post($chapter_id);
        $decode = static fn (string $v): string => html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $story_title = $story ? $decode(wp_strip_all_tags((string) $story->post_title)) : 'HearthWrite';
        $chapter_title = $chapter ? $decode(wp_strip_all_tags((string) $chapter->post_title)) : 'New Chapter';
        $story_url = $story ? (string) get_permalink($story_id) : home_url('/');
        $chapter_url = $chapter ? (string) get_permalink($chapter_id) : $story_url;
        $raw_content = $chapter ? (string) $chapter->post_content : '';
        if (function_exists('hw_story_manager_mentions_to_text')) {
            $raw_content = hw_story_manager_mentions_to_text($raw_content, $story_id);
        }
        $plain = trim(wp_strip_all_tags($raw_content));
        $word_count = str_word_count($plain);
        $include_excerpt = !empty($webhook['include_excerpt']);
        $excerpt = $include_excerpt ? wp_trim_words($plain, 32, '…') : '';

        $cover_url = '';
        if (function_exists('hw_ad_resolve_story_cover')) {
            $cov = hw_ad_resolve_story_cover($story_id);
            if (is_array($cov) && !empty($cov['url'])) {
                $cover_url = (string) $cov['url'];
            }
        }
        if ($cover_url === '' && has_post_thumbnail($story_id)) {
            $cover_url = (string) get_the_post_thumbnail_url($story_id, 'medium');
        }

        $embed = [
            'title' => $chapter_title,
            'url' => $chapter_url,
            'color' => 0xb85c3a,
            'author' => [
                'name' => 'HearthWrite · ' . $story_title,
                'url' => $story_url,
            ],
            'footer' => [
                'text' => sprintf('%s · %s words', $story_title, number_format($word_count)),
            ],
            'timestamp' => gmdate('c'),
        ];
        if ($excerpt !== '') {
            $embed['description'] = $excerpt;
        }
        if ($cover_url !== '' && preg_match('#^https?://#i', $cover_url)) {
            $embed['thumbnail'] = ['url' => $cover_url];
        }

        $payload = ['embeds' => [$embed]];
        $role = preg_replace('/[^0-9]/', '', (string) ($webhook['role_mention'] ?? ''));
        if ($role !== '') {
            $payload['content'] = '<@&' . $role . '>';
        }
        return $payload;
    }
}

if (!function_exists('hw_author_webhook_send_one')) {
    /**
     * @param array<string,mixed> $webhook
     * @param array<string,mixed> $payload
     * @return array{ok:bool,status:int,error:string}
     */
    function hw_author_webhook_send_one(array $webhook, array $payload): array {
        $url = (string) ($webhook['endpoint_url'] ?? '');
        $provider = (string) ($webhook['provider'] ?? 'discord');
        $valid = hw_author_webhook_validate_url($url, $provider);
        if (is_wp_error($valid)) {
            return ['ok' => false, 'status' => 0, 'error' => $valid->get_error_message()];
        }
        $body = (string) wp_json_encode($payload);
        $headers = [
            'Content-Type' => 'application/json; charset=utf-8',
            'User-Agent' => 'HearthWrite-Webhooks/1.0',
        ];
        if ($provider === 'custom' && !empty($webhook['secret_hash'])) {
            $headers['X-HearthWrite-Signature'] = hw_author_webhook_sign_payload($body, (string) $webhook['secret_hash']);
        }
        $resp = wp_remote_post($url, [
            'timeout' => 8,
            'redirection' => 0,
            'headers' => $headers,
            'body' => $body,
        ]);
        $status = 0;
        $error = '';
        if (is_wp_error($resp)) {
            $error = mb_substr($resp->get_error_message(), 0, 240);
        } else {
            $status = (int) wp_remote_retrieve_response_code($resp);
            if ($status < 200 || $status >= 300) {
                $error = 'HTTP ' . $status;
            }
        }
        if (!empty($webhook['id'])) {
            global $wpdb;
            $wpdb->update(
                hw_author_webhooks_table(),
                [
                    'last_status' => $status,
                    'last_sent_at' => gmdate('Y-m-d H:i:s'),
                    'last_error' => $error,
                ],
                ['id' => (int) $webhook['id']],
                ['%d', '%s', '%s'],
                ['%d']
            );
        }
        return ['ok' => ($status >= 200 && $status < 300), 'status' => $status, 'error' => $error];
    }
}

if (!function_exists('hw_author_webhook_on_chapter_transition')) {
    /**
     * Enqueue a single deduplicated WP-Cron event on non-publish -> publish transitions.
     * Re-saves of already-published chapters never double-post.
     */
    function hw_author_webhook_on_chapter_transition(string $new_status, string $old_status, WP_Post $post): void {
        if ($post->post_type !== 'chapter') {
            return;
        }
        if ($new_status !== 'publish' || $old_status === 'publish') {
            return;
        }
        $chapter_id = (int) $post->ID;
        if (get_post_meta($chapter_id, '_hw_webhook_dispatched_once', true) === '1') {
            return;
        }
        update_post_meta($chapter_id, '_hw_webhook_dispatched_once', '1');
        if (!wp_next_scheduled('hw_webhook_dispatch_chapter', [$chapter_id])) {
            wp_schedule_single_event(time() + 5, 'hw_webhook_dispatch_chapter', [$chapter_id]);
        }
    }
}
add_action('transition_post_status', 'hw_author_webhook_on_chapter_transition', 20, 3);

if (!function_exists('hw_author_webhook_dispatch_chapter')) {
    function hw_author_webhook_dispatch_chapter(int $chapter_id): void {
        $chapter = get_post($chapter_id);
        if (!$chapter instanceof WP_Post || $chapter->post_type !== 'chapter' || $chapter->post_status !== 'publish') {
            return;
        }
        $story_id = (int) get_post_meta($chapter_id, 'story', true);
        if ($story_id <= 0) {
            return;
        }
        $story = get_post($story_id);
        if (!$story instanceof WP_Post) {
            return;
        }
        $author_id = (int) $story->post_author;
        global $wpdb;
        $table = hw_author_webhooks_table();
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE author_id = %d AND is_active = 1 AND (story_id = 0 OR story_id = %d) ORDER BY id ASC LIMIT 20',
            $table,
            $author_id,
            $story_id
        ), ARRAY_A);
        foreach ($rows ?: [] as $wh) {
            $provider = (string) ($wh['provider'] ?? 'discord');
            if ($provider === 'discord') {
                $payload = hw_author_webhook_build_discord_payload($story_id, $chapter_id, $wh);
            } else {
                $payload = [
                    'event' => 'chapter.published',
                    'story_id' => $story_id,
                    'story_title' => html_entity_decode(wp_strip_all_tags((string) $story->post_title), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'chapter_id' => $chapter_id,
                    'chapter_title' => html_entity_decode(wp_strip_all_tags((string) $chapter->post_title), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'url' => (string) get_permalink($chapter_id),
                    'word_count' => str_word_count(wp_strip_all_tags((string) $chapter->post_content)),
                    'published_at' => gmdate('c'),
                ];
            }
            hw_author_webhook_send_one($wh, $payload);
        }
    }
}
add_action('hw_webhook_dispatch_chapter', 'hw_author_webhook_dispatch_chapter', 10, 1);

if (!function_exists('hw_author_webhooks_list_for_user')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_author_webhooks_list_for_user(int $user_id): array {
        hw_author_webhooks_install_tables();
        global $wpdb;
        $table = hw_author_webhooks_table();
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE author_id = %d ORDER BY created_at DESC LIMIT 30',
            $table,
            $user_id
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}

/* ─── AJAX Endpoints ─────────────────────────────────────────────────── */

if (!function_exists('hw_author_ajax_webhook_save')) {
    function hw_author_ajax_webhook_save(): void {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('author_webhook_save', 15, 60);
        }
        $uid = get_current_user_id();
        $id = isset($_POST['webhook_id']) ? absint($_POST['webhook_id']) : 0;
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        if ($story_id > 0) {
            $st = get_post($story_id);
            if (!$st instanceof WP_Post || $st->post_type !== 'story' || ((int) $st->post_author !== $uid && !user_can($uid, 'edit_others_posts'))) {
                wp_send_json_error(['message' => __('Unauthorized story.', 'default')], 403);
            }
        }
        $provider = isset($_POST['provider']) ? sanitize_key((string) wp_unslash($_POST['provider'])) : 'discord';
        $provider = $provider === 'custom' ? 'custom' : 'discord';
        $label = mb_substr(sanitize_text_field(isset($_POST['label']) ? (string) wp_unslash($_POST['label']) : ''), 0, 80);
        if ($label === '') {
            $label = $provider === 'discord' ? __('Discord Server', 'default') : __('Custom Webhook', 'default');
        }
        $endpoint = isset($_POST['endpoint_url']) ? trim(esc_url_raw(wp_unslash((string) $_POST['endpoint_url']))) : '';
        $valid = hw_author_webhook_validate_url($endpoint, $provider);
        if (is_wp_error($valid)) {
            wp_send_json_error(['message' => $valid->get_error_message()], 400);
        }
        $role_mention = preg_replace('/[^0-9]/', '', isset($_POST['role_mention']) ? sanitize_text_field(wp_unslash((string) $_POST['role_mention'])) : '');
        $role_mention = substr((string) $role_mention, 0, 48);
        $secret_raw = isset($_POST['secret']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['secret']))) : '';
        $secret_hash = $secret_raw !== '' ? hash('sha256', $secret_raw) : '';
        $include_excerpt = !isset($_POST['include_excerpt']) || sanitize_text_field(wp_unslash((string) $_POST['include_excerpt'])) !== '0' ? 1 : 0;
        $is_active = !isset($_POST['is_active']) || sanitize_text_field(wp_unslash((string) $_POST['is_active'])) !== '0' ? 1 : 0;

        hw_author_webhooks_install_tables();
        global $wpdb;
        $table = hw_author_webhooks_table();
        if ($id > 0) {
            $owner = (int) $wpdb->get_var($wpdb->prepare('SELECT author_id FROM %i WHERE id = %d', $table, $id));
            if ($owner !== $uid && !user_can($uid, 'edit_others_posts')) {
                wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
            }
            $data = [
                'story_id' => $story_id,
                'provider' => $provider,
                'label' => $label,
                'endpoint_url' => $endpoint,
                'role_mention' => $role_mention,
                'include_excerpt' => $include_excerpt,
                'is_active' => $is_active,
            ];
            $formats = ['%d', '%s', '%s', '%s', '%s', '%d', '%d'];
            if ($secret_hash !== '') {
                $data['secret_hash'] = $secret_hash;
                $formats[] = '%s';
            }
            $wpdb->update($table, $data, ['id' => $id], $formats, ['%d']);
        } else {
            $wpdb->insert(
                $table,
                [
                    'author_id' => $uid,
                    'story_id' => $story_id,
                    'provider' => $provider,
                    'label' => $label,
                    'endpoint_url' => $endpoint,
                    'secret_hash' => $secret_hash,
                    'role_mention' => $role_mention,
                    'include_excerpt' => $include_excerpt,
                    'is_active' => $is_active,
                    'last_status' => 0,
                    'last_sent_at' => null,
                    'last_error' => '',
                    'created_at' => gmdate('Y-m-d H:i:s'),
                ],
                ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s']
            );
            $id = (int) $wpdb->insert_id;
        }
        wp_send_json_success([
            'webhook' => [
                'id' => $id,
                'story_id' => $story_id,
                'provider' => $provider,
                'label' => $label,
                'masked_url' => hw_author_webhook_mask_url($endpoint),
                'include_excerpt' => $include_excerpt === 1,
                'is_active' => $is_active === 1,
            ],
        ]);
    }
}
add_action('wp_ajax_hw_author_webhook_save', 'hw_author_ajax_webhook_save');

if (!function_exists('hw_author_ajax_webhook_delete')) {
    function hw_author_ajax_webhook_delete(): void {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        $uid = get_current_user_id();
        $id = isset($_POST['webhook_id']) ? absint($_POST['webhook_id']) : 0;
        global $wpdb;
        $table = hw_author_webhooks_table();
        $owner = (int) $wpdb->get_var($wpdb->prepare('SELECT author_id FROM %i WHERE id = %d', $table, $id));
        if ($owner <= 0 || ($owner !== $uid && !user_can($uid, 'edit_others_posts'))) {
            wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
        }
        $wpdb->delete($table, ['id' => $id], ['%d']);
        wp_send_json_success(['deleted' => $id]);
    }
}
add_action('wp_ajax_hw_author_webhook_delete', 'hw_author_ajax_webhook_delete');

if (!function_exists('hw_author_ajax_webhook_test')) {
    function hw_author_ajax_webhook_test(): void {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('author_webhook_test', 10, 60);
        }
        $uid = get_current_user_id();
        $id = isset($_POST['webhook_id']) ? absint($_POST['webhook_id']) : 0;
        global $wpdb;
        $table = hw_author_webhooks_table();
        $wh = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $id), ARRAY_A);
        if (!is_array($wh) || ((int) $wh['author_id'] !== $uid && !user_can($uid, 'edit_others_posts'))) {
            wp_send_json_error(['message' => __('Webhook not found.', 'default')], 404);
        }
        $provider = (string) ($wh['provider'] ?? 'discord');
        $payload = $provider === 'discord'
            ? [
                'embeds' => [[
                    'title' => __('HearthWrite Webhook Connected', 'default'),
                    'description' => __('Test ping from HearthWrite Author Studio.', 'default'),
                    'color' => 0xb85c3a,
                    'timestamp' => gmdate('c'),
                ]],
            ]
            : [
                'event' => 'webhook.test',
                'label' => (string) $wh['label'],
                'sent_at' => gmdate('c'),
            ];
        $res = hw_author_webhook_send_one($wh, $payload);
        if (!$res['ok']) {
            wp_send_json_error(['message' => $res['error'] ?: __('Test ping failed.', 'default'), 'status' => $res['status']], 502);
        }
        wp_send_json_success(['status' => $res['status'], 'sent_at' => gmdate('Y-m-d H:i:s')]);
    }
}
add_action('wp_ajax_hw_author_webhook_test', 'hw_author_ajax_webhook_test');

/* ─── Studio Settings Clay Card ─────────────────────────────────────── */

if (!function_exists('hw_author_webhooks_render_studio_card')) {
    function hw_author_webhooks_render_studio_card(int $user_id = 0): string {
        $user_id = $user_id > 0 ? $user_id : get_current_user_id();
        if (function_exists('hw_beta_preview_enqueue_assets')) {
            hw_beta_preview_enqueue_assets();
        }
        $webhooks = hw_author_webhooks_list_for_user($user_id);
        $stories = get_posts([
            'post_type' => 'story',
            'post_status' => ['publish', 'draft', 'private'],
            'author' => $user_id,
            'posts_per_page' => 50,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);
        $story_meta = [];
        foreach ($stories as $st) {
            $cov = '';
            if (function_exists('hw_ad_resolve_story_cover')) {
                $resolved = hw_ad_resolve_story_cover((int) $st->ID);
                if (is_array($resolved) && !empty($resolved['url'])) {
                    $cov = (string) $resolved['url'];
                }
            }
            if ($cov === '' && has_post_thumbnail((int) $st->ID)) {
                $cov = (string) get_the_post_thumbnail_url((int) $st->ID, 'medium');
            }
            $story_meta[(int) $st->ID] = [
                'title' => html_entity_decode(wp_strip_all_tags((string) $st->post_title), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'cover' => $cov,
            ];
        }
        $first_story = reset($story_meta);
        $preview_story = is_array($first_story) ? $first_story['title'] : __('Your Story', 'default');
        $preview_cover = is_array($first_story) ? $first_story['cover'] : '';
        $connected = !empty($webhooks);
        $nonce = wp_create_nonce('hw_story_nonce');
        $ajax_url = admin_url('admin-ajax.php');

        ob_start();
        ?>
        <section class="lib-slab hw-studio-slab hw-wh-tray" data-hw-wh-root data-ajax="<?php echo esc_url($ajax_url); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
            <header class="hw-studio-slab__head hw-wh-head">
                <h2><?php esc_html_e('Discord & Webhooks', 'default'); ?></h2>
                <span class="hw-wh-pill <?php echo $connected ? 'is-ok' : ''; ?>">
                    <i class="hw-wh-dot" aria-hidden="true"></i>
                    <?php echo $connected ? esc_html__('Connected', 'default') : esc_html__('Not connected', 'default'); ?>
                </span>
            </header>
            <div class="md-well hw-studio-slab__well hw-wh-body">
                <?php if (!empty($webhooks)) : ?>
                    <div class="hw-wh-list" data-hw-wh-list>
                        <?php foreach ($webhooks as $wh) : ?>
                            <?php
                            $st_code = (int) ($wh['last_status'] ?? 0);
                            $st_ok = $st_code >= 200 && $st_code < 300;
                            ?>
                            <div class="hw-wh-item" data-hw-wh-row="<?php echo esc_attr((string) (int) $wh['id']); ?>">
                                <div class="hw-wh-item__info">
                                    <strong><?php echo esc_html((string) $wh['label']); ?></strong>
                                    <span class="hw-wh-url"><?php echo esc_html(hw_author_webhook_mask_url((string) $wh['endpoint_url'])); ?></span>
                                </div>
                                <div class="hw-wh-item__acts">
                                    <?php if ($st_code > 0) : ?>
                                        <span class="hw-wh-status <?php echo $st_ok ? 'is-ok' : 'is-bad'; ?>"><?php echo esc_html($st_ok ? ($st_code . ' OK') : ('HTTP ' . $st_code)); ?></span>
                                    <?php endif; ?>
                                    <button type="button" class="cbtn" data-hw-wh-test="<?php echo esc_attr((string) (int) $wh['id']); ?>"><?php esc_html_e('Send test ping', 'default'); ?></button>
                                    <button type="button" class="cbtn" data-hw-wh-delete="<?php echo esc_attr((string) (int) $wh['id']); ?>"><?php esc_html_e('Remove', 'default'); ?></button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="hw-wh-embed-wrap">
                    <div class="hw-wh-embed-head">
                        <span class="hw-wh-embed-chip"><?php esc_html_e('Embed Preview', 'default'); ?></span>
                        <span class="hw-wh-embed-kind"><?php esc_html_e('Discord Rich Embed', 'default'); ?></span>
                    </div>
                    <div class="hw-wh-embed">
                        <div class="hw-wh-embed__copy">
                            <span class="hw-wh-embed__kicker">HearthWrite · <?php esc_html_e('New Chapter', 'default'); ?></span>
                            <h3 class="hw-wh-embed__title"><?php esc_html_e('Latest Chapter Release', 'default'); ?></h3>
                            <p class="hw-wh-embed__excerpt" data-hw-wh-preview-excerpt><?php esc_html_e('Opening lines appear here when chapter excerpts are enabled.', 'default'); ?></p>
                            <div class="hw-wh-embed__foot">
                                <span data-hw-wh-preview-story><?php echo esc_html($preview_story); ?></span>
                                <span aria-hidden="true">·</span>
                                <span class="hw-wh-embed__cta"><?php esc_html_e('Read Chapter', 'default'); ?></span>
                            </div>
                        </div>
                        <div class="hw-wh-embed__cover" data-hw-wh-preview-cover>
                            <?php if ($preview_cover !== '') : ?>
                                <img src="<?php echo esc_url($preview_cover); ?>" alt="" loading="lazy" />
                            <?php else : ?>
                                <span class="hw-wh-embed__cloth" aria-hidden="true">◆</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <form class="hw-wh-form" data-hw-wh-form>
                    <div class="hw-wh-form__row">
                        <label class="hw-wh-field">
                            <span><?php esc_html_e('Label', 'default'); ?></span>
                            <input type="text" name="label" maxlength="80" placeholder="Discord Guild" required />
                        </label>
                        <label class="hw-wh-field">
                            <span><?php esc_html_e('Provider', 'default'); ?></span>
                            <select name="provider">
                                <option value="discord">Discord</option>
                                <option value="custom"><?php esc_html_e('Custom HTTPS', 'default'); ?></option>
                            </select>
                        </label>
                        <label class="hw-wh-field">
                            <span><?php esc_html_e('Story', 'default'); ?></span>
                            <select name="story_id" data-hw-wh-story-select>
                                <option value="0"><?php esc_html_e('All stories', 'default'); ?></option>
                                <?php foreach ($story_meta as $sid => $sinfo) : ?>
                                    <option value="<?php echo esc_attr((string) $sid); ?>" data-title="<?php echo esc_attr($sinfo['title']); ?>" data-cover="<?php echo esc_url($sinfo['cover']); ?>">
                                        <?php echo esc_html($sinfo['title']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <div class="hw-wh-form__row">
                        <label class="hw-wh-field hw-wh-field--wide">
                            <span><?php esc_html_e('Webhook URL', 'default'); ?></span>
                            <input type="url" name="endpoint_url" maxlength="512" placeholder="https://discord.com/api/webhooks/…" required />
                        </label>
                        <label class="hw-wh-field">
                            <span><?php esc_html_e('Role ID', 'default'); ?></span>
                            <input type="text" name="role_mention" maxlength="48" inputmode="numeric" />
                        </label>
                    </div>
                    <div class="hw-wh-form__foot">
                        <label class="hw-wh-check">
                            <input type="checkbox" name="include_excerpt" value="1" checked data-hw-wh-excerpt-toggle />
                            <span><?php esc_html_e('Include excerpt', 'default'); ?></span>
                        </label>
                        <span class="hw-wh-msg" data-hw-wh-msg role="status" aria-live="polite"></span>
                        <button type="submit" class="cbtn pri"><?php esc_html_e('Save Webhook', 'default'); ?></button>
                    </div>
                </form>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
