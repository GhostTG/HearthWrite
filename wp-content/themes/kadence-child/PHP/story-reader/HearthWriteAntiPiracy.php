<?php
/**
 * HearthWrite Layered Anti-Piracy Protection
 *
 * Applies to ALL stories (both native HearthWrite originals and imported works):
 * 1. Client-side copy/selection/drag/contextmenu/print deterrence on reader prose
 * 2. Invisible per-viewer zero-width Unicode forensic watermarking (+ admin decoder)
 * 3. Per-request CSS-hidden anti-scraper decoy notices (aria-hidden for real readers)
 * 4. RSS feed excerpt lock & WP Core REST (/wp-json/wp/v2/chapter) content redaction
 * 5. Burst-scraping velocity guard (HTTP 429) & noarchive/max-snippet headers
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_ANTI_PIRACY_BURST_LIMIT')) {
    define('HW_ANTI_PIRACY_BURST_LIMIT', 35);
}
if (!defined('HW_ANTI_PIRACY_BURST_WINDOW')) {
    define('HW_ANTI_PIRACY_BURST_WINDOW', 60);
}

/* ─── 1. Forensic Zero-Width Watermarking ────────────────────────── */

if (!function_exists('hw_anti_piracy_encode_watermark')) {
    /**
     * Encode a short ASCII payload into invisible zero-width Unicode characters
     * using 2-bit quaternary encoding wrapped in sentinel markers.
     * @param mixed $payload
     * @return mixed
     */
    function hw_anti_piracy_encode_watermark($payload) {
        $payload = substr((string) $payload, 0, 48);
        if ($payload === '') {
            return '';
        }
        // Quaternary alphabet: 00 = U+200B, 01 = U+200C, 10 = U+200D, 11 = U+2060
        $map = ["\xE2\x80\x8B", "\xE2\x80\x8C", "\xE2\x80\x8D", "\xE2\x81\xA0"];
        $out = "\xEF\xBB\xBF"; // Start sentinel (U+FEFF)
        $len = strlen($payload);
        for ($i = 0; $i < $len; $i++) {
            $byte = ord($payload[$i]);
            $out .= $map[($byte >> 6) & 3];
            $out .= $map[($byte >> 4) & 3];
            $out .= $map[($byte >> 2) & 3];
            $out .= $map[$byte & 3];
        }
        $out .= "\xEF\xBB\xBF"; // End sentinel
        return $out;
    }
}

if (!function_exists('hw_anti_piracy_decode_watermark')) {
    /**
     * Decode an invisible forensic watermark from copied/leaked text.
     *
     * @return string Decoded payload (e.g. "u12:c45:s7") or empty string if none found.
     * @param mixed $text
     */
    function hw_anti_piracy_decode_watermark($text) {
        $text = (string) $text;
        $sentinel = "\xEF\xBB\xBF";
        $start = strpos($text, $sentinel);
        if ($start === false) {
            return '';
        }
        $end = strpos($text, $sentinel, $start + 3);
        if ($end === false) {
            return '';
        }
        $encoded = substr($text, $start + 3, $end - $start - 3);
        $rev = [
            "\xE2\x80\x8B" => 0,
            "\xE2\x80\x8C" => 1,
            "\xE2\x80\x8D" => 2,
            "\xE2\x81\xA0" => 3,
        ];
        $chunks = preg_split('//u', $encoded, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($chunks) || count($chunks) < 4) {
            return '';
        }
        $decoded = '';
        $count = count($chunks);
        for ($i = 0; $i + 3 < $count; $i += 4) {
            if (!isset($rev[$chunks[$i]], $rev[$chunks[$i + 1]], $rev[$chunks[$i + 2]], $rev[$chunks[$i + 3]])) {
                break;
            }
            $byte = ($rev[$chunks[$i]] << 6) | ($rev[$chunks[$i + 1]] << 4) | ($rev[$chunks[$i + 2]] << 2) | $rev[$chunks[$i + 3]];
            if ($byte < 32 || $byte > 126) {
                break;
            }
            $decoded .= chr($byte);
        }
        return $decoded;
    }
}

if (!function_exists('hw_anti_piracy_viewer_fingerprint')) {
    /**
     * @param mixed $chapter_id
     * @param mixed $story_id
     * @return mixed
     */
    function hw_anti_piracy_viewer_fingerprint($chapter_id, $story_id) {
        $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($uid > 0) {
            $actor = 'u' . $uid;
        } else {
            $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : 'anon';
            $salt = defined('NONCE_SALT') ? NONCE_SALT : 'hw-ap';
            $actor = 'a' . substr(hash('sha256', $ip . '|' . $salt), 0, 8);
        }
        return $actor . ':c' . absint($chapter_id) . ':s' . absint($story_id);
    }
}

/* ─── 2. Chapter HTML Protection (Watermark + Hidden Scraper Decoy) ── */

if (!function_exists('hw_anti_piracy_protect_chapter_html')) {
    /**
     * Weave an invisible per-viewer forensic watermark and a randomized CSS-hidden
     * anti-scraper attribution decoy into rendered chapter HTML.
     *
     * @param string $html
     * @param int    $chapter_id
     * @param int    $story_id
     * @return string
     */
    function hw_anti_piracy_protect_chapter_html($html, $chapter_id, $story_id = 0) {
        $html = (string) $html;
        $chapter_id = absint($chapter_id);
        $story_id = absint($story_id);
        if ($html === '' || $chapter_id <= 0) {
            return $html;
        }

        // Do not alter content inside wp-admin editors or when an author is editing.
        if (is_admin() && !wp_doing_ajax()) {
            return $html;
        }

        $fp = hw_anti_piracy_viewer_fingerprint($chapter_id, $story_id);
        $watermark = hw_anti_piracy_encode_watermark($fp);

        // Randomized per-request decoy class so scrapers cannot hardcode a static selector.
        $rand = substr(hash('sha256', $fp . '|' . microtime(true) . '|' . wp_rand()), 0, 8);
        $trap_class = 'hw-rd-g-' . $rand;
        $story_title = $story_id > 0 ? wp_strip_all_tags((string) get_the_title($story_id)) : 'this story';
        $canonical = $story_id > 0 ? (string) get_permalink($story_id) : (string) get_permalink($chapter_id);

        $trap_style = '<style>.' . $trap_class . '{position:absolute!important;width:1px!important;height:1px!important;margin:-1px!important;padding:0!important;overflow:hidden!important;clip-path:inset(50%)!important;opacity:0!important;pointer-events:none!important;user-select:none!important;}</style>';
        $trap_p = '<p class="' . $trap_class . '" aria-hidden="true">'
            . esc_html(sprintf(
                'You are reading an unauthorized copy of %s. The original chapter is published on HearthWrite at %s.',
                $story_title,
                $canonical
            ))
            . '</p>';

        // Split on closing </p> tags to weave watermark into paragraph #2 and decoy mid-chapter.
        $parts = preg_split('#(</p>)#i', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts) || count($parts) < 4) {
            return $trap_style . $html . $watermark . $trap_p;
        }

        $p_count = (int) floor(count($parts) / 2);
        $wm_target = min($p_count, max(1, (int) floor($p_count / 3)));
        $trap_target = min($p_count, max(2, (int) floor($p_count / 2)));

        $out = $trap_style;
        $p_seen = 0;
        foreach ($parts as $chunk) {
            if (strtolower($chunk) === '</p>') {
                $p_seen++;
                if ($p_seen === $wm_target) {
                    $out .= $watermark;
                }
                $out .= $chunk;
                if ($p_seen === $trap_target) {
                    $out .= $trap_p;
                }
            } else {
                $out .= $chunk;
            }
        }
        return $out;
    }
}

/* ─── 3. RSS Feed Excerpt Lock & WP Core REST Chapter Redaction ──── */

if (!function_exists('hw_anti_piracy_lock_rss_chapter')) {
    /**
     * @param mixed $content
     * @return mixed
     */
    function hw_anti_piracy_lock_rss_chapter($content) {
        if (get_post_type() !== 'chapter') {
            return $content;
        }
        $teaser = wp_trim_words(wp_strip_all_tags((string) $content), 35, '…');
        $url = get_permalink();
        return '<p>' . esc_html($teaser) . '</p><p><a href="' . esc_url($url) . '">' . esc_html__('Read the full chapter on HearthWrite →', 'default') . '</a></p>';
    }
}
add_filter('the_content_feed', 'hw_anti_piracy_lock_rss_chapter', 99);
add_filter('the_excerpt_rss', 'hw_anti_piracy_lock_rss_chapter', 99);

if (!function_exists('hw_anti_piracy_lock_wp_rest_chapter')) {
    /**
     * Prevent unauthenticated bulk scraping via /wp-json/wp/v2/chapter.
     * Authors/editors who can edit the chapter still receive full fields.
     * @param mixed $post
     * @param mixed $request
     * @param mixed $response
     * @return mixed
     */
    function hw_anti_piracy_lock_wp_rest_chapter($response, $post, $request) {
        if (!($response instanceof WP_REST_Response) || !($post instanceof WP_Post)) {
            return $response;
        }
        if (current_user_can('edit_post', $post->ID)) {
            return $response;
        }
        $data = $response->get_data();
        if (is_array($data)) {
            $teaser = wp_trim_words(wp_strip_all_tags((string) $post->post_content), 28, '…');
            if (isset($data['content']) && is_array($data['content'])) {
                $data['content']['rendered'] = '<p>' . esc_html($teaser) . '</p>';
                unset($data['content']['raw']);
            }
            if (isset($data['excerpt']) && is_array($data['excerpt'])) {
                $data['excerpt']['rendered'] = '<p>' . esc_html($teaser) . '</p>';
                unset($data['excerpt']['raw']);
            }
            $response->set_data($data);
        }
        return $response;
    }
}
add_filter('rest_prepare_chapter', 'hw_anti_piracy_lock_wp_rest_chapter', 99, 3);

/* ─── 4. Burst-Scraping Velocity Guard, Honeypot Trap & REST Guard ─ */

if (!function_exists('hw_anti_piracy_ip_hash')) {
    /**
     * @param mixed $ip
     * @return mixed
     */
    function hw_anti_piracy_ip_hash($ip = null) {
        $ip = $ip !== null ? (string) $ip : (isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : '0.0.0.0');
        $salt = defined('NONCE_SALT') ? NONCE_SALT : 'hw-ap';
        return substr(hash('sha256', $ip . '|' . $salt), 0, 16);
    }
}

if (!function_exists('hw_anti_piracy_mark_trapped')) {
    /**
     * @param mixed $ip
     * @return void
     */
    function hw_anti_piracy_mark_trapped($ip = null) {
        $key = 'hw_ap_trap_' . hw_anti_piracy_ip_hash($ip);
        set_transient($key, time(), DAY_IN_SECONDS);
    }
}

if (!function_exists('hw_anti_piracy_is_trapped')) {
    /**
     * @param mixed $ip
     * @return mixed
     */
    function hw_anti_piracy_is_trapped($ip = null) {
        if (current_user_can('manage_options')) {
            return false;
        }
        $key = 'hw_ap_trap_' . hw_anti_piracy_ip_hash($ip);
        return (bool) get_transient($key);
    }
}

if (!function_exists('hw_anti_piracy_ai_crawler_patterns')) {
    /**
     * AI training and scraping bot user-agent tokens blocked on chapter/reader surfaces.
     * Standard search indexers (Googlebot, Bingbot) are intentionally excluded.
     *
     * @return list<string>
     */
    function hw_anti_piracy_ai_crawler_patterns(): array {
        return [
            'gptbot',
            'chatgpt-user',
            'oai-searchbot',
            'ccbot',
            'claudebot',
            'claude-web',
            'anthropic-ai',
            'google-extended',
            'bytespider',
            'applebot-extended',
            'perplexitybot',
            'amazonbot',
            'meta-externalagent',
            'diffbot',
            'cohere-ai',
        ];
    }
}

if (!function_exists('hw_anti_piracy_is_scraper_ua')) {
    /**
     * @param mixed $ua
     * @return bool
     */
    function hw_anti_piracy_is_scraper_ua($ua) {
        $ua = strtolower(trim((string) $ua));
        if ($ua === '') {
            return true;
        }
        if (preg_match('/\b(python-requests|python-urllib|scrapy|curl\/|wget\/|go-http-client|libwww-perl|httpx|aiohttp|httpie|node-fetch|undici|mechanize|phantomjs|headlesschrome)\b/i', $ua)) {
            return true;
        }
        foreach (hw_anti_piracy_ai_crawler_patterns() as $bot) {
            if (strpos($ua, $bot) !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_anti_piracy_chapter_robots_header')) {
    /**
     * Machine-readable X-Robots-Tag directive for chapter responses.
     */
    function hw_anti_piracy_chapter_robots_header(): string {
        return 'noarchive, noai, noimageai, max-snippet:160';
    }
}

if (!function_exists('hw_anti_piracy_tdmrep_payload')) {
    /**
     * W3C TDM Reservation Protocol payload for /.well-known/tdmrep.json.
     *
     * @return list<array{location:string,tdm-reservation:int}>
     */
    function hw_anti_piracy_tdmrep_payload(): array {
        return [
            [
                'location' => '/story/',
                'tdm-reservation' => 1,
            ],
            [
                'location' => '/chapter/',
                'tdm-reservation' => 1,
            ],
        ];
    }
}

if (!function_exists('hw_anti_piracy_is_tdmrep_request')) {
    /**
     * Check whether the current (or provided) request URI targets /.well-known/tdmrep.json.
     */
    function hw_anti_piracy_is_tdmrep_request(?string $request_uri = null): bool {
        if ($request_uri === null) {
            $request_uri = isset($_SERVER['REQUEST_URI'])
                ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI']))
                : '';
        }
        if ($request_uri === '') {
            return false;
        }
        $parsed = function_exists('wp_parse_url') ? wp_parse_url($request_uri) : parse_url($request_uri);
        $path = is_array($parsed) && isset($parsed['path']) ? (string) $parsed['path'] : '';
        if ($path === '') {
            return false;
        }
        if (function_exists('hw_seo_strip_home_prefix_path') && function_exists('home_url')) {
            $path = hw_seo_strip_home_prefix_path($path, (string) home_url('/'));
        }
        return (bool) preg_match('#^/\.well-known/tdmrep\.json$#i', $path);
    }
}

if (!function_exists('hw_anti_piracy_maybe_serve_tdmrep')) {
    /**
     * Serve /.well-known/tdmrep.json with W3C TDM reservation headers.
     */
    function hw_anti_piracy_maybe_serve_tdmrep(): void {
        if (is_admin() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
            return;
        }
        if (!hw_anti_piracy_is_tdmrep_request()) {
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        status_header(200);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: public, max-age=86400');
            header('X-Robots-Tag: noarchive');
        }
        echo wp_json_encode(hw_anti_piracy_tdmrep_payload());
        exit;
    }
}
if (function_exists('add_action')) {
    add_action('parse_request', 'hw_anti_piracy_maybe_serve_tdmrep', 1);
}

add_filter('rest_pre_dispatch', static function ($result, $server, $request) {
    unset($server);
    if (!($request instanceof WP_REST_Request)) {
        return $result;
    }
    $route = (string) $request->get_route();
    if (strpos($route, '/hearthwrite/v1/chapter-reader') !== 0) {
        return $result;
    }
    if (current_user_can('manage_options')) {
        return $result;
    }
    if (hw_anti_piracy_is_trapped()) {
        return new WP_Error(
            'scraper_throttled',
            __('Automated scraping is not permitted on HearthWrite.', 'default'),
            ['status' => 429, 'retry_after' => 3600]
        );
    }
    $sec_fetch = strtolower((string) $request->get_header('sec_fetch_site'));
    if ($sec_fetch === 'cross-site') {
        return new WP_Error(
            'cross_site_blocked',
            __('Direct cross-site chapter scraping is not permitted.', 'default'),
            ['status' => 403]
        );
    }
    $ua = (string) $request->get_header('user_agent');
    if (hw_anti_piracy_is_scraper_ua($ua)) {
        return new WP_Error(
            'scraper_ua_blocked',
            __('Automated chapter scraping is not permitted.', 'default'),
            ['status' => 403]
        );
    }
    return $result;
}, 5, 3);

if (!function_exists('hw_anti_piracy_check_velocity')) {
    /**
     * Sliding-window burst guard: blocks automated scrapers fetching >35 chapters/min.
     *
     * @return bool True if allowed, false if rate-limited.
     */
    function hw_anti_piracy_check_velocity() {
        if (current_user_can('manage_options')) {
            return true;
        }
        $uid = get_current_user_id();
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : '0.0.0.0';
        $key = 'hw_ap_vel_' . substr(hash('sha256', ($uid > 0 ? 'u' . $uid : 'ip:' . $ip)), 0, 16);
        $now = time();
        $window = (int) HW_ANTI_PIRACY_BURST_WINDOW;
        $limit = (int) HW_ANTI_PIRACY_BURST_LIMIT;

        $bucket = get_transient($key);
        if (!is_array($bucket) || ($now - (int) ($bucket['start'] ?? 0)) >= $window) {
            set_transient($key, ['start' => $now, 'count' => 1], $window + 5);
            return true;
        }
        $count = (int) ($bucket['count'] ?? 0) + 1;
        $bucket['count'] = $count;
        set_transient($key, $bucket, $window + 5);
        return $count <= $limit;
    }
}

add_action('template_redirect', static function () {
    if (is_admin()) {
        return;
    }
    // Invisible scraper canary trap: real humans/screen readers never follow this link.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if (isset($_GET['hw_ap_canary']) && (string) $_GET['hw_ap_canary'] === '1') {
        if (!current_user_can('manage_options')) {
            hw_anti_piracy_mark_trapped();
        }
        status_header(404);
        exit;
    }
    if (!is_singular('chapter')) {
        return;
    }
    if (!headers_sent()) {
        header('X-Robots-Tag: ' . hw_anti_piracy_chapter_robots_header());
    }
    if (hw_anti_piracy_is_trapped() || !hw_anti_piracy_check_velocity()) {
        status_header(429);
        if (!headers_sent()) {
            header('Retry-After: 60');
        }
        wp_die(
            esc_html__('You are loading chapters too quickly. Please wait a moment before continuing.', 'default'),
            esc_html__('Too Many Requests', 'default'),
            ['response' => 429]
        );
    }
}, 5);

add_action('wp_footer', static function () {
    if (is_admin() || !is_singular(['story', 'chapter'])) {
        return;
    }
    $trap_url = add_query_arg('hw_ap_canary', '1', home_url('/'));
    echo '<a href="' . esc_url($trap_url) . '" rel="nofollow noindex" aria-hidden="true" tabindex="-1" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;opacity:0;pointer-events:none;">Archive index</a>' . "\n";
}, 99);

if (!function_exists('hw_anti_piracy_filter_wp_robots')) {
    /**
     * @param array<string,mixed> $robots
     * @return array<string,mixed>
     */
    function hw_anti_piracy_filter_wp_robots($robots) {
        if ((function_exists('is_admin') && is_admin()) || (function_exists('is_singular') && !is_singular('chapter')) || !is_array($robots)) {
            return $robots;
        }
        $robots['noarchive'] = true;
        $robots['noai'] = true;
        $robots['noimageai'] = true;
        $robots['max-snippet'] = '160';
        return $robots;
    }
}
add_filter('wp_robots', 'hw_anti_piracy_filter_wp_robots', 99);

/* ─── 5. Enqueue Reader Anti-Piracy CSS & JS ─────────────────────── */

add_action('wp_enqueue_scripts', static function () {
    if (is_admin()) {
        return;
    }
    if (!is_singular(['chapter', 'story'])) {
        return;
    }
    if (function_exists('kchw_hw_child_asset_uri') && function_exists('kchw_hw_child_asset_ver')) {
        wp_enqueue_style(
            'kchw-hw-anti-piracy',
            kchw_hw_child_asset_uri('CSS/HearthWriteAntiPiracy.css'),
            [],
            kchw_hw_child_asset_ver('CSS/HearthWriteAntiPiracy.css')
        );
        wp_enqueue_script(
            'kchw-hw-anti-piracy',
            kchw_hw_child_asset_uri('JS/HearthWriteAntiPiracy.js'),
            [],
            kchw_hw_child_asset_ver('JS/HearthWriteAntiPiracy.js'),
            true
        );
    }
}, 35);

/* ─── 6. Admin Forensic Watermark Decoder UI ─────────────────────── */

add_action('admin_menu', static function () {
    add_submenu_page(
        'hw-moderation',
        __('Watermark Decoder', 'default'),
        __('Watermark Decoder', 'default'),
        'manage_options',
        'hw-watermark-decoder',
        'hw_anti_piracy_render_admin_decoder'
    );
}, 25);

if (!function_exists('hw_anti_piracy_render_admin_decoder')) {
    /**
     * @return void
     */
    function hw_anti_piracy_render_admin_decoder() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized.', 'default'), 403);
        }
        $sample = '';
        $decoded = '';
        $parsed_meta = null;
        if (
            isset($_POST['hw_ap_sample'])
            && isset($_POST['hw_ap_decoder_nonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['hw_ap_decoder_nonce'])), 'hw_ap_decode_watermark')
        ) {
            // Preserve raw zero-width characters (do not strip_tags or sanitize_text_field).
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $sample = (string) wp_unslash($_POST['hw_ap_sample']);
            $decoded = hw_anti_piracy_decode_watermark($sample);
            if ($decoded !== '' && preg_match('/^(u(\d+)|a([a-f0-9]+)):c(\d+):s(\d+)$/i', $decoded, $m)) {
                $uid = $m[2] !== '' ? absint($m[2]) : 0;
                $anon = $m[3] !== '' ? sanitize_text_field($m[3]) : '';
                $cid = absint($m[4]);
                $sid = absint($m[5]);
                $user = $uid > 0 ? get_user_by('id', $uid) : null;
                $parsed_meta = [
                    'uid'          => $uid,
                    'anon'         => $anon,
                    'user_label'   => $user ? ($user->display_name . ' (@' . $user->user_login . ' — ' . $user->user_email . ')') : ($anon !== '' ? 'Anonymous IP Hash: ' . $anon : 'Unknown'),
                    'user_url'     => $user ? get_edit_user_link($uid) : '',
                    'chapter_id'   => $cid,
                    'chapter_name' => $cid > 0 ? get_the_title($cid) : '',
                    'chapter_url'  => $cid > 0 ? get_permalink($cid) : '',
                    'story_id'     => $sid,
                    'story_name'   => $sid > 0 ? get_the_title($sid) : '',
                    'story_url'    => $sid > 0 ? get_permalink($sid) : '',
                ];
            }
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Forensic Watermark Decoder', 'default'); ?></h1>
            <p><?php esc_html_e('Paste a paragraph copied from an external pirate/aggregator site to extract the invisible per-viewer HearthWrite fingerprint.', 'default'); ?></p>
            <form method="post" style="max-width:760px;">
                <?php wp_nonce_field('hw_ap_decode_watermark', 'hw_ap_decoder_nonce'); ?>
                <textarea name="hw_ap_sample" rows="6" class="large-text code" placeholder="<?php esc_attr_e('Paste suspected pirated chapter text here…', 'default'); ?>"><?php echo esc_textarea($sample); ?></textarea>
                <p><button type="submit" class="button button-primary"><?php esc_html_e('Decode Watermark', 'default'); ?></button></p>
            </form>
            <?php if ($sample !== '') : ?>
                <div class="notice <?php echo $decoded !== '' ? 'notice-success' : 'notice-warning'; ?>" style="max-width:740px;padding:12px 16px;">
                    <?php if ($decoded === '') : ?>
                        <p><strong><?php esc_html_e('No HearthWrite zero-width watermark detected in this excerpt.', 'default'); ?></strong></p>
                    <?php else : ?>
                        <p><strong><?php esc_html_e('Watermark Found:', 'default'); ?></strong> <code><?php echo esc_html($decoded); ?></code></p>
                        <?php if (is_array($parsed_meta)) : ?>
                            <ul style="margin:8px 0 0 18px;list-style:disc;">
                                <li><strong><?php esc_html_e('Viewer:', 'default'); ?></strong> <?php echo esc_html($parsed_meta['user_label']); ?>
                                    <?php if ($parsed_meta['user_url'] !== '') : ?> — <a href="<?php echo esc_url($parsed_meta['user_url']); ?>"><?php esc_html_e('Edit User', 'default'); ?></a><?php endif; ?>
                                </li>
                                <li><strong><?php esc_html_e('Story:', 'default'); ?></strong> #<?php echo esc_html((string) $parsed_meta['story_id']); ?> <?php echo esc_html($parsed_meta['story_name']); ?>
                                    <?php if ($parsed_meta['story_url'] !== '') : ?> — <a href="<?php echo esc_url($parsed_meta['story_url']); ?>" target="_blank"><?php esc_html_e('View Story', 'default'); ?></a><?php endif; ?>
                                </li>
                                <li><strong><?php esc_html_e('Chapter:', 'default'); ?></strong> #<?php echo esc_html((string) $parsed_meta['chapter_id']); ?> <?php echo esc_html($parsed_meta['chapter_name']); ?>
                                    <?php if ($parsed_meta['chapter_url'] !== '') : ?> — <a href="<?php echo esc_url($parsed_meta['chapter_url']); ?>" target="_blank"><?php esc_html_e('View Chapter', 'default'); ?></a><?php endif; ?>
                                </li>
                            </ul>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}
