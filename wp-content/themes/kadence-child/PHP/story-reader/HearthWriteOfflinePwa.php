<?php
/**
 * Phase F — Mobile Offline Reading (PWA Manifest + Service Worker Chapter Cache).
 *
 * Serves:
 * - GET /wp-json/hearthwrite/v1/manifest.webmanifest
 * - GET /wp-json/hearthwrite/v1/sw.js (chapter offline cache via CacheStorage)
 */
if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_head', static function () {
    if (is_admin()) {
        return;
    }
    $manifest_url = rest_url('hearthwrite/v1/manifest.webmanifest');
    echo '<link rel="manifest" href="' . esc_url($manifest_url) . '" />' . "\n";
    echo '<meta name="mobile-web-app-capable" content="yes" />' . "\n";
    echo '<meta name="apple-mobile-web-app-capable" content="yes" />' . "\n";
}, 4);

add_action('rest_api_init', static function () {
    register_rest_route('hearthwrite/v1', '/manifest.webmanifest', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => static function () {
            $site = (string) get_bloginfo('name', 'display');
            $icon_id = (int) get_option('site_icon');
            $icons = [];
            if ($icon_id > 0) {
                $src = wp_get_attachment_image_url($icon_id, 'full');
                if (is_string($src) && $src !== '') {
                    $icons[] = ['src' => $src, 'sizes' => '512x512', 'type' => 'image/png'];
                }
            } elseif (function_exists('hw_public_branding_ember_icon_url')) {
                $i192 = hw_public_branding_ember_icon_url('hearthwrite-ember-192.png');
                $i512 = hw_public_branding_ember_icon_url('hearthwrite-ember-512.png');
                if ($i192 !== '') {
                    $icons[] = ['src' => $i192, 'sizes' => '192x192', 'type' => 'image/png'];
                }
                if ($i512 !== '') {
                    $icons[] = ['src' => $i512, 'sizes' => '512x512', 'type' => 'image/png'];
                }
            }
            $payload = [
                'name' => $site ?: 'HearthWrite',
                'short_name' => 'HearthWrite',
                'start_url' => home_url('/'),
                'display' => 'standalone',
                'background_color' => '#201c1a',
                'theme_color' => '#b85c3a',
                'icons' => $icons,
            ];
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            status_header(200);
            header('Content-Type: application/manifest+json; charset=utf-8');
            header('Cache-Control: public, max-age=86400');
            echo wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        },
    ]);

    register_rest_route('hearthwrite/v1', '/sw.js', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => static function () {
            $js = <<<'JS'
const HW_CACHE = 'hw-offline-chapters-v1';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (ev) => ev.waitUntil(self.clients.claim()));
self.addEventListener('message', (ev) => {
  const d = ev.data || {};
  if (d.type === 'HW_CACHE_URLS' && Array.isArray(d.urls)) {
    ev.waitUntil(
      caches.open(HW_CACHE).then((cache) =>
        Promise.allSettled(d.urls.slice(0, 10).map((u) => cache.add(u)))
      )
    );
  }
});
self.addEventListener('fetch', (ev) => {
  if (ev.request.method !== 'GET' || ev.request.mode !== 'navigate') return;
  ev.respondWith(
    fetch(ev.request).catch(() => caches.match(ev.request))
  );
});
JS;
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            status_header(200);
            header('Content-Type: application/javascript; charset=utf-8');
            header('Service-Worker-Allowed: /');
            header('Cache-Control: public, max-age=3600');
            echo $js; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            exit;
        },
    ]);
});
