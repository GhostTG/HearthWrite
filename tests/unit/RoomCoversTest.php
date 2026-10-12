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

    public function test_module_registers_no_hooks(): void {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/HearthWriteRoomCovers.php');
        $this->assertStringContainsString('function hw_room_cover_svg', $src);
        $this->assertStringNotContainsString('add_action', $src);
        $this->assertStringNotContainsString('add_filter', $src);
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
