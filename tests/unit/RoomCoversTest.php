<?php

use Brain\Monkey\Functions;

/**
 * P1A-12: PHP procedural covers match the Python golden files.
 */
final class RoomCoversTest extends HearthwriteUnitTestCase {

    /** @var array<string,mixed> */
    private static $fixture = [];

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteRoomCovers.php');
        $path = dirname(__DIR__) . '/fixtures/room-covers/inputs.json';
        $decoded = json_decode((string) file_get_contents($path), true);
        self::$fixture = is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function inputs(): array {
        $rows = self::$fixture['inputs'] ?? [];
        return is_array($rows) ? $rows : [];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function opts(array $row): array {
        return [
            'title' => $row['title'] ?? '',
            'author' => $row['author'] ?? '',
            'genre' => $row['genre'] ?? '',
            'pack' => $row['pack'] ?? 'ember',
            'palette' => $row['palette'] ?? null,
        ];
    }

    public function test_golden_files_match_across_genres_tiers_and_packs(): void {
        $rows = $this->inputs();
        $this->assertGreaterThanOrEqual(12, count($rows));
        $genres = [];
        $tiers = [];
        $packs = [];
        $dir = dirname(__DIR__) . '/fixtures/room-covers/';
        foreach ($rows as $row) {
            $this->assertIsArray($row);
            $file = (string) ($row['file'] ?? '');
            $svg = hw_room_cover_render((int) $row['story_id'], (string) $row['tier'], $this->opts($row));
            $expected = file_get_contents($dir . $file);
            $this->assertIsString($expected, $file);
            $this->assertSame($expected, $svg, $file);
            $this->assertSame($svg, hw_room_cover_render((int) $row['story_id'], (string) $row['tier'], $this->opts($row)), $file);
            $genres[(string) $row['genre']] = true;
            $tiers[(string) $row['tier']] = true;
            $packs[(string) $row['pack']] = true;
            $this->assertBudget($svg, (string) $row['tier'], $file);
            $this->assertHexOnlyAllowListedCvDefaults($svg, $file);
        }
        $this->assertGreaterThanOrEqual(6, count($genres));
        $this->assertArrayHasKey('shelf', $tiers);
        $this->assertArrayHasKey('hero', $tiers);
        $this->assertGreaterThanOrEqual(4, count($packs));
    }

    public function test_output_is_deterministic_and_seeded_by_story_id(): void {
        $row = $this->inputs()[0];
        $opts = $this->opts($row);
        $once = hw_room_cover_render(101, 'shelf', $opts);
        $twice = hw_room_cover_render(101, 'shelf', $opts);
        $this->assertSame($once, $twice);
        $this->assertNotSame($once, hw_room_cover_render(102, 'shelf', $opts));
        $this->assertNotSame($once, hw_room_cover_render(101, 'hero', $opts));
        $this->assertSame($once, hw_room_cover_render(101, 'poster', $opts));
    }

    public function test_cover_palette_meta_overrides_the_genre_palette(): void {
        $row = null;
        foreach ($this->inputs() as $candidate) {
            if (!empty($candidate['palette'])) {
                $row = $candidate;
                break;
            }
        }
        $this->assertIsArray($row);
        $golden = file_get_contents(dirname(__DIR__) . '/fixtures/room-covers/' . $row['file']);
        $this->assertIsString($golden);
        $opts = $this->opts($row);
        unset($opts['palette']);
        Functions\when('get_post_meta')->alias(static function ($id, $key) use ($row) {
            if ((int) $id === (int) $row['story_id'] && $key === 'hw_cover_palette') {
                return $row['palette'];
            }
            return '';
        });
        $this->assertSame($golden, hw_room_cover_render((int) $row['story_id'], (string) $row['tier'], $opts));

        Functions\when('get_post_meta')->alias(static function ($id, $key) use ($row) {
            if ((int) $id === (int) $row['story_id'] && $key === 'hw_cover_palette') {
                return (string) json_encode($row['palette']);
            }
            return '';
        });
        $this->assertSame($golden, hw_room_cover_render((int) $row['story_id'], (string) $row['tier'], $opts));
    }

    public function test_public_entry_is_empty_when_the_room_flag_is_off(): void {
        $row = $this->inputs()[0];
        $rendered = hw_room_cover_render(101, 'shelf', $this->opts($row));
        $this->assertNotSame('', $rendered);
        if (!function_exists('hw_room_ui_enabled')) {
            $this->assertSame($rendered, hw_room_cover_svg(101, 'shelf', $this->opts($row)));
            return;
        }
        if (!hw_room_ui_enabled()) {
            $this->assertSame('', hw_room_cover_svg(101, 'shelf', $this->opts($row)));
            return;
        }
        $this->assertSame($rendered, hw_room_cover_svg(101, 'shelf', $this->opts($row)));
    }

    public function test_delivery_registers_only_the_cover_stream(): void {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/HearthWriteRoomCovers.php');
        $this->assertStringContainsString('function hw_room_cover_svg', $src);
        $this->assertStringContainsString("add_action('template_redirect', 'hw_room_cover_maybe_send', 0)", $src);
        $this->assertStringNotContainsString('add_filter', $src);
        $this->assertStringNotContainsString('wp_' . 'ajax_', $src);
        $this->assertStringNotContainsString('register_' . 'rest_route', $src);
        $this->assertStringNotContainsString('add_' . 'shortcode', $src);
    }

    public function test_nocover_url_keeps_the_legacy_placeholder_when_the_surface_is_off(): void {
        $legacy = 'https://via.placeholder.com/480x720?text=Hearthwrite';
        $this->roomOff();
        $this->assertSame($legacy, hw_room_nocover_url(7, 'shelf', 'home', $legacy));
        if (function_exists('hw_room_ui_enabled')) {
            $this->assertSame('', hw_room_cover_url(7, 'shelf', ['title' => 'Salt', 'pack' => 'ember']));
        }
    }

    public function test_cache_file_headers_and_invalidation(): void {
        $this->roomOn();
        // Another unit test may already have defined wp_unslash, so mock it here.
        Functions\when('wp_unslash')->returnArg(1);
        $dir = sys_get_temp_dir() . '/hw-room-covers-' . bin2hex(random_bytes(4));
        $base = 'https://example.test/uploads/hw-room-covers';
        hw_room_cover_cache_bind($dir, $base);
        try {
            $opts = [
                'title' => 'Salt',
                'author' => 'Ada',
                'genre' => 'Fantasy',
                'pack' => 'ember',
                'palette' => null,
            ];
            $url = hw_room_cover_url(42, 'shelf', $opts);
            $this->assertMatchesRegularExpression('#^' . preg_quote($base, '#') . '/42-shelf-ember-[a-f0-9]{12}\\.svg$#', $url);
            $name = basename((string) parse_url($url, PHP_URL_PATH));
            $this->assertFileExists($dir . '/' . $name);
            $svg = (string) file_get_contents($dir . '/' . $name);
            $this->assertStringStartsWith('<svg', $svg);
            $this->assertStringNotContainsString('<script', strtolower($svg));
            $htaccess = (string) file_get_contents($dir . '/.htaccess');
            $this->assertStringContainsString('image/svg+xml; charset=utf-8', $htaccess);
            $this->assertStringContainsString('public, max-age=31536000, immutable', $htaccess);
            $headers = hw_room_cover_response_headers();
            $this->assertSame('image/svg+xml; charset=utf-8', $headers['Content-Type']);
            $this->assertSame('public, max-age=31536000, immutable', $headers['Cache-Control']);
            $this->assertSame('nosniff', $headers['X-Content-Type-Options']);
            $this->assertSame($url, hw_room_cover_url(42, 'shelf', $opts));

            $renamed = hw_room_cover_url(42, 'shelf', array_merge($opts, ['title' => 'Pepper']));
            $this->assertNotSame($url, $renamed);
            $this->assertFileDoesNotExist($dir . '/' . $name);

            $palette = [
                'tint' => $this->hex('112233'),
                'bg_dark' => $this->hex('010101'),
                'bg_light' => $this->hex('fefefe'),
                'accents' => ['ember_dark' => $this->hex('445566')],
            ];
            $recoloured = hw_room_cover_url(42, 'shelf', array_merge($opts, ['title' => 'Pepper', 'palette' => $palette]));
            $this->assertNotSame($renamed, $recoloured);
            $this->assertStringNotContainsString('via.placeholder.com', $recoloured);

            $_GET['hw_room_cover'] = '42';
            $_GET['hw_room_cover_tier'] = 'shelf';
            $_GET['hw_room_cover_pack'] = 'ember';
            $_GET['hw_room_cover_ver'] = substr(basename((string) parse_url($recoloured, PHP_URL_PATH)), -16, 12);
            $sent = hw_room_cover_request_result();
            $this->assertSame(200, $sent['status']);
            $this->assertSame('image/svg+xml; charset=utf-8', $sent['headers']['Content-Type']);
            $this->assertSame('public, max-age=31536000, immutable', $sent['headers']['Cache-Control']);
            $this->assertStringStartsWith('<svg', $sent['body']);
        } finally {
            $this->clearCoverQuery();
            $this->removeTree($dir);
            hw_room_cover_cache_bind(null, null);
        }
    }

    public function test_unwritable_cache_does_not_call_the_placeholder(): void {
        $this->roomOn();
        $parent = sys_get_temp_dir() . '/hw-room-covers-ro-' . bin2hex(random_bytes(4));
        mkdir($parent);
        $blocker = $parent . '/not-a-dir';
        file_put_contents($blocker, 'x');
        hw_room_cover_cache_bind($blocker . '/child', 'https://example.test/uploads/hw-room-covers');
        try {
            $url = hw_room_cover_url(9, 'hero', [
                'title' => 'Salt',
                'author' => 'Ada',
                'genre' => 'Fantasy',
                'pack' => 'midnight',
                'palette' => null,
            ]);
            $this->assertStringStartsWith('data:image/svg+xml', $url);
            $this->assertStringNotContainsString('via.placeholder.com', $url);
        } finally {
            hw_room_cover_cache_bind(null, null);
            @unlink($blocker);
            @rmdir($parent);
        }
    }

    public function test_call_sites_keep_the_legacy_string_and_gate_the_room_path(): void {
        $root = dirname(__DIR__, 2);
        $home = (string) file_get_contents($root . '/wp-content/themes/kadence-child/PHP/HearthWriteHomepage.php');
        $story = (string) file_get_contents($root . '/wp-content/themes/kadence-child/PHP/HearthWriteStoryHeroRender.php');
        $collections = (string) file_get_contents($root . '/wp-content/themes/kadence-child/PHP/HearthWriteCollectionsSnapshot.php');
        $loader = (string) file_get_contents($root . '/wp-content/themes/kadence-child/functions.php');
        $this->assertStringContainsString('https://via.placeholder.com/480x720?text=Hearthwrite', $home);
        $this->assertStringContainsString("hw_room_nocover_url(\$story_id, 'shelf', 'home', \$legacy)", $home);
        $this->assertStringContainsString('https://via.placeholder.com/520x780?text=Hearthwrite', $story);
        $this->assertStringContainsString("hw_room_nocover_url((int) \$story_id, 'hero', 'story', \$legacy)", $story);
        $this->assertStringContainsString('https://via.placeholder.com/480x720/2a1810/fbbf24?text=', $collections);
        $this->assertStringContainsString("hw_room_surface_enabled('collections')", $collections);
        $this->assertStringContainsString("kchw_hw_require_child_php('HearthWriteRoomCovers.php')", $loader);
    }

    protected function tear_down() {
        $this->clearCoverQuery();
        hw_room_cover_cache_bind(null, null);
        if ($this->touchedRoom) {
            unset($GLOBALS['hw_room_ui_enabled_cache']);
            $this->touchedRoom = false;
        }
        parent::tear_down();
    }

    private bool $touchedRoom = false;

    private function roomOn(): void {
        if (function_exists('hw_room_ui_enabled')) {
            $GLOBALS['hw_room_ui_enabled_cache'] = true;
            $this->touchedRoom = true;
        }
    }

    private function roomOff(): void {
        if (function_exists('hw_room_ui_enabled')) {
            $GLOBALS['hw_room_ui_enabled_cache'] = false;
            $this->touchedRoom = true;
        }
    }

    private function hex(string $digits): string {
        return '#' . strtolower($digits);
    }

    private function clearCoverQuery(): void {
        unset($_GET['hw_room_cover'], $_GET['hw_room_cover_tier'], $_GET['hw_room_cover_pack'], $_GET['hw_room_cover_ver']);
    }

    private function removeTree(string $dir): void {
        if (!is_dir($dir)) {
            return;
        }
        $found = glob($dir . '/*');
        if (is_array($found)) {
            foreach ($found as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
        $hidden = $dir . '/.htaccess';
        if (is_file($hidden)) {
            unlink($hidden);
        }
        rmdir($dir);
    }

    private function assertBudget(string $svg, string $tier, string $name): void {
        $budgets = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/design/assets/pipeline/py/budgets.json'), true);
        $this->assertIsArray($budgets);
        $key = $tier === 'hero' ? 'cover-hero' : 'cover-shelf';
        $limit = $budgets[$key];
        $this->assertIsArray($limit);
        $raw = strlen($svg);
        $gzip = strlen((string) gzencode($svg, 9));
        $refs = preg_match_all('/filter="url\\(#hw-f-/', $svg);
        $this->assertLessThanOrEqual((float) $limit['raw_kb'] * 1024, $raw, $name . ' raw');
        $this->assertLessThanOrEqual((float) $limit['gzip_kb'] * 1024, $gzip, $name . ' gzip');
        $this->assertLessThanOrEqual((int) $limit['max_filter_refs'], $refs, $name . ' filters');
    }

    private function assertHexOnlyAllowListedCvDefaults(string $svg, string $name): void {
        $budgets = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/design/assets/pipeline/py/budgets.json'), true);
        $this->assertIsArray($budgets);
        $allowed = [];
        foreach ($budgets['allowed_literal_hex'] as $hex) {
            $allowed[strtolower((string) $hex)] = true;
        }
        $stripped = preg_replace('/var\\(--cv-\\d+, #[0-9a-fA-F]{6}\\)/', 'var(--cv)', $svg);
        $this->assertIsString($stripped);
        preg_match_all('/#[0-9a-fA-F]{3,8}(?![A-Za-z0-9_])/', $stripped, $outside);
        $this->assertSame([], $outside[0], $name . ' hex outside --cv-* defaults');
        preg_match_all('/#[0-9a-fA-F]{3,8}(?![A-Za-z0-9_])/', $svg, $all);
        foreach ($all[0] as $hex) {
            $this->assertArrayHasKey(strtolower($hex), $allowed, $name . ' ' . $hex);
        }
    }
}
