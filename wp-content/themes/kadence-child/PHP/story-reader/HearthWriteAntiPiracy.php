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
    function hw_anti_piracy_viewer_fingerprint($chapter_id, $story_id) {
        $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($uid > 0) {
            $actor = 'u' . $uid;
        } else {
            $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'anon';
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

/* ─── 4. Burst-Scraping Velocity Guard & No-Archive Headers ──────── */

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
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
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
    if (is_admin() || !is_singular('chapter')) {
        return;
    }
    if (!headers_sent()) {
        header('X-Robots-Tag: noarchive, max-snippet:160');
    }
    if (!hw_anti_piracy_check_velocity()) {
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

add_filter('wp_robots', static function ($robots) {
    if (is_admin() || !is_singular('chapter') || !is_array($robots)) {
        return $robots;
    }
    $robots['noarchive'] = true;
    $robots['max-snippet'] = '160';
    return $robots;
}, 99);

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
