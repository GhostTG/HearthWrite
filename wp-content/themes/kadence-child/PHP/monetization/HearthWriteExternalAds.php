<?php
/**
 * Production Google AdSense units and discovery PromoCards (Home, Explore,
 * Collections, Chapter Reader) per docs/monetization/MONETIZATION-SPEC.md (v3.4).
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_adsense_publisher_id')) {
    /**
     * Production Google AdSense publisher client ID.
     *
     * @return string
     */
    function hw_adsense_publisher_id(): string {
        return sanitize_text_field((string) apply_filters('hw_adsense_publisher_id', 'ca-pub-7226725756957696'));
    }
}

if (!function_exists('hw_adsense_slot_ids')) {
    /**
     * Per-surface AdSense ad unit slot IDs (MONETIZATION-SPEC.md §6.4, §8).
     *
     * - chapter_top / chapter_bottom: 70% author / 30% platform
     * - browse_native / home_native:  100% platform
     *
     * @return array<string,string>
     */
    function hw_adsense_slot_ids(): array {
        $defaults = [
            'chapter_top'    => '2839960213',
            'chapter_bottom' => '2390890732',
            'browse_native'  => '5483957933',
            'home_native'    => '4170876266',
        ];
        $slots = (array) apply_filters('hw_adsense_slot_ids', $defaults);
        $out = [];
        foreach ($slots as $key => $slot) {
            $k = sanitize_key((string) $key);
            if ($k === '') {
                continue;
            }
            $out[$k] = preg_replace('/[^0-9A-Za-z_-]/', '', (string) $slot) ?? '';
        }
        return $out;
    }
}

if (!function_exists('hw_adsense_slot_id')) {
    /**
     * Resolve one AdSense slot ID by surface key.
     *
     * @param string $surface
     * @return string
     */
    function hw_adsense_slot_id(string $surface): string {
        $slots = hw_adsense_slot_ids();
        $key = sanitize_key($surface);
        return isset($slots[$key]) ? $slots[$key] : '';
    }
}

if (!function_exists('hw_external_ads_enabled')) {
    /**
     * Master kill-switch for third-party / external ads.
     *
     * @return bool
     */
    function hw_external_ads_enabled(): bool {
        $enabled = (bool) get_option('hw_external_ads_enabled', true);
        return (bool) apply_filters('hw_external_ads_enabled', $enabled);
    }
}

if (!function_exists('hw_external_ads_suppressed_for_user')) {
    function hw_external_ads_suppressed_for_user($user_id = 0) {
        if (!hw_external_ads_enabled()) {
            return true;
        }
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        if ($user_id > 0 && function_exists('hw_user_has_reader_premium') && hw_user_has_reader_premium($user_id)) {
            return true;
        }
        return (bool) apply_filters('hw_external_ads_suppressed', false, $user_id);
    }
}

if (!function_exists('hw_adsense_is_local_host')) {
    /**
     * True on localhost / local dev domains so AdSense does not burn bandwidth or
     * main-thread time in local testing (override via define('HW_FORCE_ADSENSE_LOCAL', true)).
     *
     * @return bool
     */
    function hw_adsense_is_local_host(): bool {
        if (defined('HW_FORCE_ADSENSE_LOCAL') && HW_FORCE_ADSENSE_LOCAL) {
            return false;
        }
        $http_host = !empty($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_HOST'])) : '';
        $home_host = '';
        if (function_exists('home_url')) {
            $parsed = function_exists('wp_parse_url')
                ? wp_parse_url(home_url('/'), PHP_URL_HOST)
                : parse_url(home_url('/'), PHP_URL_HOST);
            if (is_string($parsed)) {
                $home_host = $parsed;
            }
        }
        foreach ([[$http_host, true], [$home_host, false]] as $entry) {
            $raw = $entry[0];
            $from_http = $entry[1];
            if ($raw === '') {
                continue;
            }
            $host = strtolower(trim($raw));
            $host = preg_replace('/:\d+$/', '', $host) ?? $host;
            $host = trim($host, '[]');
            if (
                $host === 'localhost'
                || $host === '127.0.0.1'
                || $host === '::1'
                || str_ends_with($host, '.local')
                || ($from_http && str_ends_with($host, '.test'))
            ) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_adsense_should_load_script')) {
    /**
     * Whether the AdSense loader script should be printed in wp_head.
     * Public frontend only: never in wp-admin, AJAX, REST, cron, login, localhost,
     * or for Reader Premium viewers.
     *
     * @param int $user_id
     * @return bool
     */
    function hw_adsense_should_load_script(int $user_id = 0): bool {
        if (hw_adsense_is_local_host()) {
            return false;
        }
        if (function_exists('is_admin') && is_admin()) {
            return false;
        }
        if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
            return false;
        }
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return false;
        }
        if (function_exists('wp_doing_cron') && wp_doing_cron()) {
            return false;
        }
        if (function_exists('wp_is_json_request') && wp_is_json_request()) {
            return false;
        }
        $pagenow = isset($GLOBALS['pagenow']) ? (string) $GLOBALS['pagenow'] : '';
        if (in_array($pagenow, ['wp-login.php', 'wp-register.php'], true)) {
            return false;
        }
        if (hw_adsense_publisher_id() === '') {
            return false;
        }
        if (hw_external_ads_suppressed_for_user($user_id)) {
            return false;
        }
        return (bool) apply_filters('hw_adsense_should_load_script', true, $user_id);
    }
}

if (!function_exists('hw_adsense_print_script_tag')) {
    /**
     * Print the Google AdSense async loader tag on eligible public frontend pages.
     *
     * @return void
     */
    function hw_adsense_print_script_tag(): void {
        if (!hw_adsense_should_load_script()) {
            return;
        }
        $client = hw_adsense_publisher_id();
        $src = 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . rawurlencode($client);
        echo '<script async src="' . esc_url($src) . '" crossorigin="anonymous"></script>' . "
"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- AdSense requires exact async client loader in head
    }
}
add_action('wp_head', 'hw_adsense_print_script_tag', 5);

if (!function_exists('hw_chapter_ad_slots_for_word_count')) {
    /**
     * Server-enforced chapter ad slot policy (MONETIZATION-SPEC.md §8):
     * - Reader Premium / suppressed: 0 units
     * - < 1,500 words: 1 unit (chapter_bottom — preserves chapter opening immersion)
     * - >= 1,500 words: 2 units (chapter_top + chapter_bottom; zero mid-text ads)
     *
     * @param int $word_count
     * @param int $user_id
     * @return array<int,string>
     */
    function hw_chapter_ad_slots_for_word_count(int $word_count, int $user_id = 0): array {
        if (hw_external_ads_suppressed_for_user($user_id)) {
            return [];
        }
        $wc = max(0, $word_count);
        $slots = $wc >= 1500
            ? ['chapter_top', 'chapter_bottom']
            : ['chapter_bottom'];
        /** @var array<int,string> $filtered */
        $filtered = (array) apply_filters('hw_chapter_ad_slots', $slots, $wc, $user_id);
        return $filtered;
    }
}

if (!function_exists('hw_chapter_render_ad_slot')) {
    /**
     * Render a responsive AdSense unit for a chapter slot if allowed by word count
     * and user entitlement. Returns empty string when suppressed or disallowed.
     *
     * @param string $slot_key   'chapter_top' or 'chapter_bottom'
     * @param int    $word_count Chapter word count
     * @param int    $chapter_id Optional chapter post ID
     * @param int    $user_id    Optional viewer user ID
     * @return string
     */
    function hw_chapter_render_ad_slot(string $slot_key, int $word_count, int $chapter_id = 0, int $user_id = 0): string {
        $slot_key = sanitize_key($slot_key);
        if (!in_array($slot_key, ['chapter_top', 'chapter_bottom'], true)) {
            return '';
        }
        $allowed = hw_chapter_ad_slots_for_word_count($word_count, $user_id);
        if (!in_array($slot_key, $allowed, true)) {
            return '';
        }
        $client = hw_adsense_publisher_id();
        $slot_id = hw_adsense_slot_id($slot_key);
        if ($client === '' || $slot_id === '') {
            return '';
        }
        $server_fallback = (bool) apply_filters('hw_chapter_ad_server_count_fallback', false, $slot_key, $chapter_id);
        if ($server_fallback && $chapter_id > 0 && function_exists('hw_chapter_ad_record_qualified_view')) {
            hw_chapter_ad_record_qualified_view($slot_key, (int) $chapter_id);
        }
        $pos = $slot_key === 'chapter_top' ? 'top' : 'bottom';
        $chapter_attr = absint($chapter_id);
        $fill_url = function_exists('rest_url')
            ? rest_url('hw/v1/ads/chapter-fill')
            : home_url('/wp-json/hw/v1/ads/chapter-fill');

        return sprintf(
            '<aside class="hw-rd-ad hw-rd-ad--%1$s" data-hw-adsense-container data-hw-ad-surface="%2$s" data-chapter-id="%3$d" data-hw-fill-mode="client" data-hw-fill-url="%8$s" aria-label="%4$s">'
            . '<span class="hw-rd-ad__label">%5$s</span>'
            . '<div class="hw-rd-ad__frame">'
            . '<ins class="adsbygoogle" style="display:block" data-ad-client="%6$s" data-ad-slot="%7$s" data-ad-format="auto" data-full-width-responsive="true" data-hw-adsense-unit="%2$s"></ins>'
            . '</div>'
            . '</aside>',
            esc_attr($pos),
            esc_attr($slot_key),
            $chapter_attr,
            esc_attr__('Advertisement', 'default'),
            esc_html__('Advertisement', 'default'),
            esc_attr($client),
            esc_attr($slot_id),
            esc_url($fill_url)
        );
    }
}

if (!function_exists('hw_chapter_ad_client_fill_script')) {
    /**
     * Lightweight client MutationObserver that beacons chapter AdSense fill events
     * to /wp-json/hw/v1/ads/chapter-fill only when data-ad-status="filled" fires.
     */
    function hw_chapter_ad_client_fill_script(): void {
        if (!function_exists('is_singular') || !is_singular('chapter')) {
            return;
        }
        if (hw_external_ads_suppressed_for_user()) {
            return;
        }
        $rest_nonce = function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '';
        ?>
        <script id="hw-chapter-ad-fill-observer">
        (function(){
          if(typeof MutationObserver==="undefined")return;
          var restNonce=<?php echo wp_json_encode($rest_nonce, JSON_HEX_TAG | JSON_HEX_AMP); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;
          var sent={};
          function sendFill(box){
            var slot=box.getAttribute("data-hw-ad-surface")||"";
            var cid=parseInt(box.getAttribute("data-chapter-id")||"0",10);
            var url=box.getAttribute("data-hw-fill-url")||"";
            if(!slot||!cid||!url)return;
            var k=cid+":"+slot;
            if(sent[k])return;
            sent[k]=1;
            var body=JSON.stringify({slot_key:slot,chapter_id:cid,filled:true});
            var headers={"Content-Type":"application/json"};
            if(restNonce){headers["X-WP-Nonce"]=restNonce;}
            try{
              fetch(url,{method:"POST",credentials:"same-origin",keepalive:true,headers:headers,body:body}).catch(function(){});
            }catch(e){}
          }
          function watchBox(box){
            if(box.getAttribute("data-hw-fill-watched")==="1")return;
            var ins=box.querySelector("ins.adsbygoogle");
            if(!ins)return;
            box.setAttribute("data-hw-fill-watched","1");
            if(ins.getAttribute("data-ad-status")==="filled"){sendFill(box);return;}
            var obs=new MutationObserver(function(){
              var st=ins.getAttribute("data-ad-status");
              if(st==="filled"){sendFill(box);obs.disconnect();}
              else if(st==="unfilled"){obs.disconnect();}
            });
            obs.observe(ins,{attributes:true,attributeFilter:["data-ad-status"]});
          }
          function scan(root){
            (root||document).querySelectorAll('[data-hw-adsense-container][data-hw-fill-mode="client"]').forEach(watchBox);
          }
          scan(document);
          var domObs=new MutationObserver(function(muts){
            muts.forEach(function(m){
              m.addedNodes&&m.addedNodes.forEach(function(n){
                if(n&&n.nodeType===1){
                  if(n.matches&&n.matches('[data-hw-adsense-container][data-hw-fill-mode="client"]'))watchBox(n);
                  else if(n.querySelectorAll)scan(n);
                }
              });
            });
          });
          if(document.body)domObs.observe(document.body,{childList:true,subtree:true});
        })();
        </script>
        <?php
    }
}
if (function_exists('add_action')) {
    add_action('wp_footer', 'hw_chapter_ad_client_fill_script', 40);
}

if (!function_exists('hw_external_ad_units')) {
    /**
     * Configurable external ad creatives / network unit IDs.
     *
     * @return array<int,array<string,mixed>>
     */
    function hw_external_ad_units($surface = 'explore') {
        $surface = sanitize_key((string) $surface);
        $client = hw_adsense_publisher_id();
        $browse_slot = hw_adsense_slot_id('browse_native');
        $home_slot = hw_adsense_slot_id('home_native');

        $defaults = [
            [
                'id' => 'ext-browse-native',
                'surfaces' => ['explore', 'collections'],
                'title' => __('Sponsored', 'default'),
                'url' => home_url('/explore/'),
                'excerpt' => __('Sponsored placement', 'default'),
                'variant' => 'external',
                'cta_label' => __('Learn more', 'default'),
                'sponsor_label' => __('Sponsored', 'default'),
                'ad_client' => $client,
                'ad_slot' => $browse_slot,
                'ad_format' => 'auto',
                'ad_html' => '',
                'network_unit' => 'browse_native',
            ],
            [
                'id' => 'ext-home-native',
                'surfaces' => ['home'],
                'title' => __('Sponsored', 'default'),
                'url' => home_url('/explore/'),
                'excerpt' => __('Sponsored placement', 'default'),
                'variant' => 'external',
                'cta_label' => __('Learn more', 'default'),
                'sponsor_label' => __('Sponsored', 'default'),
                'ad_client' => $client,
                'ad_slot' => $home_slot,
                'ad_format' => 'auto',
                'ad_html' => '',
                'network_unit' => 'home_native',
            ],
        ];
        $stored = get_option('hw_external_ad_units', []);
        if (is_array($stored) && $stored !== []) {
            $defaults = $stored;
        }
        $units = (array) apply_filters('hw_external_ad_units', $defaults, $surface);
        $out = [];
        foreach ($units as $unit) {
            if (!is_array($unit)) {
                continue;
            }
            $surfaces = isset($unit['surfaces']) && is_array($unit['surfaces'])
                ? array_map('sanitize_key', $unit['surfaces'])
                : ['explore', 'collections', 'home'];
            if ($surface !== '' && !in_array($surface, $surfaces, true)) {
                continue;
            }
            $id = sanitize_key((string) ($unit['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'title' => (string) ($unit['title'] ?? __('Sponsored', 'default')),
                'url' => esc_url_raw((string) ($unit['url'] ?? home_url('/'))),
                'excerpt' => (string) ($unit['excerpt'] ?? ''),
                'variant' => 'external',
                'cta_label' => (string) ($unit['cta_label'] ?? __('Learn more', 'default')),
                'sponsor_label' => (string) ($unit['sponsor_label'] ?? __('Sponsored', 'default')),
                'cover' => isset($unit['cover']) ? (string) $unit['cover'] : '',
                'ad_client' => sanitize_text_field((string) ($unit['ad_client'] ?? $client)),
                'ad_slot' => preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($unit['ad_slot'] ?? '')) ?? '',
                'ad_format' => sanitize_key((string) ($unit['ad_format'] ?? 'auto')),
                'ad_html' => (string) ($unit['ad_html'] ?? ''),
                'network_unit' => sanitize_text_field((string) ($unit['network_unit'] ?? '')),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_discovery_grid_promos')) {
    /**
     * Internal + external promos for a discovery surface, with optional targeting context.
     *
     * @param string              $surface
     * @param array<string,mixed> $context Optional: genre, tags, search.
     * @return array<int,array<string,mixed>>
     */
    function hw_discovery_grid_promos($surface = 'explore', array $context = []) {
        $surface = sanitize_key((string) $surface);
        $promos = [];
        if ($surface === 'explore' && function_exists('hw_explore_get_grid_promos')) {
            // Avoid recursion: temporarily call the unfiltered internals via a dedicated builder.
            $promos = hw_explore_get_internal_grid_promos();
        } elseif ($surface === 'collections') {
            $promos = hw_collections_get_internal_grid_promos();
        } elseif ($surface === 'home') {
            // Home New this week uses external PromoCards only (no internal house promos).
            $promos = [];
        }
        if (!hw_external_ads_suppressed_for_user()) {
            foreach (hw_external_ad_units($surface) as $ext) {
                $promos[] = $ext;
            }
        }
        return (array) apply_filters('hw_discovery_grid_promos', $promos, $surface, $context);
    }
}

if (!function_exists('hw_explore_get_internal_grid_promos')) {
    /**
     * Retired: legacy house-promo cards ("Weekly Prompt", "Quest Board") no longer
     * render in discovery grids. Paid story promos ('story') and AdSense ('external')
     * are mixed by hw_discovery_grid_promos().
     *
     * @return array<int,array<string,mixed>>
     */
    function hw_explore_get_internal_grid_promos() {
        return [];
    }
}

if (!function_exists('hw_collections_get_internal_grid_promos')) {
    /**
     * Retired: legacy house-promo cards no longer render on Collections shelves.
     *
     * @return array<int,array<string,mixed>>
     */
    function hw_collections_get_internal_grid_promos() {
        return [];
    }
}

/**
 * Prefer discovery helper when Explore asks for grid promos.
 */
add_filter('hw_explore_grid_promos', static function ($promos) {
    if (function_exists('hw_discovery_grid_promos')) {
        return hw_discovery_grid_promos('explore');
    }
    return $promos;
}, 20);
