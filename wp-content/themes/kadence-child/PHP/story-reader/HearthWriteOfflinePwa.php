<?php
/**
 * Wave 4A — Mobile Offline Reading (PWA Manifest + Styled Service Worker Cache).
 *
 * Serves:
 * - GET /wp-json/hearthwrite/v1/manifest.webmanifest
 * - GET /wp-json/hearthwrite/v1/sw.js (chapter HTML + reader CSS/JS/font cache)
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_offline_pwa_reader_assets')) {
    /**
     * Core theme CSS/JS assets pre-cached by the service worker for styled offline reading.
     *
     * @return list<string>
     */
    function hw_offline_pwa_reader_assets(): array {
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $rel = [
            '/CSS/HearthWriteClayTokens.min.css',
            '/CSS/HearthWriteClayTokens.css',
            '/CSS/HearthWriteReaderClayBase.css',
            '/CSS/HearthWriteReaderClay.css',
            '/CSS/HearthWriteReaderPalettes.css',
            '/CSS/HearthWriteGlobalNav.css',
            '/CSS/HearthWriteGlobalNav.min.css',
            '/CSS/HearthWriteReaderClayBase.min.css',
            '/CSS/HearthWriteReaderClay.min.css',
            '/CSS/HearthWriteReaderPalettes.min.css',
            '/CSS/HearthWriteCreatorLastMile.min.css',
            '/JS/HearthWriteReaderChrome.min.js',
        ];
        $out = [];
        foreach ($rel as $path) {
            if (is_file($dir . $path)) {
                $out[] = $uri . $path;
            } else {
                $fallback = str_replace('.min.', '.', $path);
                if (is_file($dir . $fallback)) {
                    $out[] = $uri . $fallback;
                }
            }
        }
        return $out;
    }
}

if (!function_exists('hw_offline_pwa_next_chapter_urls')) {
    /**
     * Return current chapter URL plus up to $limit subsequent published chapter URLs.
     *
     * @return list<string>
     */
    function hw_offline_pwa_next_chapter_urls(int $chapter_id = 0, int $limit = 10): array {
        $chapter_id = $chapter_id > 0 ? $chapter_id : (int) get_queried_object_id();
        if ($chapter_id <= 0) {
            return [];
        }
        $urls = [];
        $cur = get_permalink($chapter_id);
        if (is_string($cur) && $cur !== '') {
            $urls[] = $cur;
        }
        $story_id = (int) get_post_meta($chapter_id, 'story', true);
        if ($story_id <= 0) {
            $story_id = (int) get_post_meta($chapter_id, '_hw_story_id', true);
        }
        if ($story_id <= 0) {
            return $urls;
        }
        $chapters = get_posts([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'orderby' => 'date',
            'order' => 'ASC',
            'meta_key' => 'story',
            'meta_value' => (string) $story_id,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        if (!is_array($chapters) || $chapters === []) {
            return $urls;
        }
        $seen = false;
        $added = 0;
        foreach ($chapters as $cid) {
            $cid = (int) $cid;
            if ($cid === $chapter_id) {
                $seen = true;
                continue;
            }
            if (!$seen) {
                continue;
            }
            $link = get_permalink($cid);
            if (is_string($link) && $link !== '') {
                $urls[] = $link;
                $added++;
                if ($added >= max(1, min(10, $limit))) {
                    break;
                }
            }
        }
        return array_values(array_unique($urls));
    }
}

add_action('wp_head', static function () {
    if (is_admin()) {
        return;
    }
    $manifest_url = rest_url('hearthwrite/v1/manifest.webmanifest');
    echo '<link rel="manifest" href="' . esc_url($manifest_url) . '" />' . "
";
    echo '<meta name="mobile-web-app-capable" content="yes" />' . "
";
    echo '<meta name="apple-mobile-web-app-capable" content="yes" />' . "
";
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
                'background_color' => '#140d0a',
                'theme_color' => '#d96b38',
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
            $precache_json = wp_json_encode(hw_offline_pwa_reader_assets(), JSON_UNESCAPED_SLASHES);
            if (!is_string($precache_json)) {
                $precache_json = '[]';
            }
            $js = "const HW_CHAPTER_CACHE = 'hw-offline-chapters-v2';\n"
                . "const HW_ASSET_CACHE = 'hw-offline-assets-v3';\n"
                . "const HW_ASSET_MAX_ENTRIES = 120;\n"
                . "const HW_PRECACHE = " . $precache_json . ";\n"
                . <<<'JS'
function pruneAssetCache(maxEntries) {
  return caches.open(HW_ASSET_CACHE).then((cache) =>
    cache.keys().then((keys) => {
      if (keys.length <= maxEntries) return;
      const excess = keys.slice(0, keys.length - maxEntries);
      return Promise.all(excess.map((k) => cache.delete(k)));
    })
  ).catch(() => {});
}

self.addEventListener('install', (ev) => {
  ev.waitUntil(
    caches.open(HW_ASSET_CACHE)
      .then((cache) => Promise.allSettled(HW_PRECACHE.map((u) => cache.add(u))))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (ev) => {
  ev.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((k) => k.startsWith('hw-offline-') && k !== HW_CHAPTER_CACHE && k !== HW_ASSET_CACHE)
          .map((k) => caches.delete(k))
      )
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('message', (ev) => {
  const d = ev.data || {};
  if (d.type === 'HW_CACHE_URLS') {
    const urls = Array.isArray(d.urls) ? d.urls.slice(0, 12) : [];
    const assets = Array.isArray(d.assets) ? d.assets.slice(0, 48) : [];
    ev.waitUntil(
      Promise.all([
        caches.open(HW_CHAPTER_CACHE).then((cache) =>
          Promise.allSettled(urls.map((u) => cache.add(new Request(u, { credentials: 'same-origin' }))))
        ),
        caches.open(HW_ASSET_CACHE).then((cache) =>
          Promise.allSettled(assets.map((u) => cache.add(u)))
        ).then(() => pruneAssetCache(HW_ASSET_MAX_ENTRIES)),
      ]).then(() => caches.open(HW_CHAPTER_CACHE).then((c) => c.keys())).then((keys) => {
        if (ev.source && typeof ev.source.postMessage === 'function') {
          ev.source.postMessage({ type: 'HW_CACHE_DONE', count: keys.length });
        }
      })
    );
  }
});

self.addEventListener('fetch', (ev) => {
  const req = ev.request;
  if (req.method !== 'GET') return;

  if (req.mode === 'navigate') {
    ev.respondWith(
      fetch(req)
        .then((res) => {
          if (res && res.ok) {
            const copy = res.clone();
            caches.open(HW_CHAPTER_CACHE).then((c) => c.put(req, copy)).catch(() => {});
          }
          return res;
        })
        .catch(() =>
          caches.match(req).then((hit) => hit || caches.match(req, { ignoreSearch: true }))
        )
    );
    return;
  }

  const dest = req.destination || '';
  const url = new URL(req.url);
  const isThemeAsset = url.pathname.indexOf('/wp-content/themes/') !== -1;
  const isAsset = dest === 'style' || dest === 'script' || dest === 'font' || dest === 'image'
    || isThemeAsset
    || url.pathname.indexOf('/wp-includes/css/') !== -1
    || url.pathname.indexOf('/wp-includes/js/') !== -1;

  if (!isAsset) return;

  // Respect ?ver=<filemtime> on theme assets so deploys bust the SW cache cleanly.
  const versionedThemeAsset = isThemeAsset && url.search.length > 0;

  ev.respondWith(
    caches.match(req)
      .then((hit) => hit || (versionedThemeAsset ? null : caches.match(req, { ignoreSearch: true })))
      .then((cached) => {
        const net = fetch(req).then((res) => {
          if (res && (res.ok || res.type === 'opaque')) {
            const copy = res.clone();
            caches.open(HW_ASSET_CACHE)
              .then((c) => c.put(req, copy))
              .then(() => pruneAssetCache(HW_ASSET_MAX_ENTRIES))
              .catch(() => {});
          }
          return res;
        }).catch(() => cached || (versionedThemeAsset ? caches.match(req, { ignoreSearch: true }) : undefined));
        return cached || net;
      })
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
