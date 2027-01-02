<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

if (!class_exists('WP_Query')) {
    class WP_Query {
        /** @var array<int,mixed> */
        public array $posts = [];
        public function __construct($args = []) {}
    }
}

final class ReaderAtlasHardeningTest extends HearthwriteUnitTestCase {
    public static function setUpBeforeClass(): void {
        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!function_exists('add_action')) {
            function add_action($hook, $cb, $prio = 10, $args = 1) {}
        }
        if (!function_exists('add_filter')) {
            function add_filter($hook, $cb, $prio = 10, $args = 1) {}
        }
        require_once __DIR__ . '/../../wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReaderAtlas.php';
        require_once __DIR__ . '/../../wp-content/themes/kadence-child/PHP/monetization/HearthWriteAtlasPacks.php';
        require_once __DIR__ . '/../../wp-content/themes/kadence-child/PHP/studio/HearthWriteCreatorLastMileUi.php';
    }

    protected function setUp(): void {
        parent::setUp();
        Functions\when('sanitize_key')->alias(static function ($k): string {
            return strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $k));
        });
        Functions\when('sanitize_text_field')->alias(static function ($s): string {
            return trim(strip_tags((string) $s));
        });
        Functions\when('sanitize_textarea_field')->alias(static function ($s): string {
            return trim(strip_tags((string) $s));
        });
        Functions\when('sanitize_title')->alias(static function ($s): string {
            return strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', (string) $s), '-'));
        });
        Functions\when('absint')->alias(static function ($n): int {
            return abs((int) $n);
        });
        Functions\when('esc_url_raw')->alias(static function ($u): string {
            return (string) $u;
        });
        Functions\when('esc_attr')->alias(static function ($s): string {
            return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        });
        Functions\when('esc_html')->alias(static function ($s): string {
            return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        });
        Functions\when('esc_html__')->alias(static function ($s): string {
            return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        });
        Functions\when('__')->alias(static function ($s): string {
            return (string) $s;
        });
        Functions\when('hw_story_manager_table')->alias(static function (string $suffix): string {
            return 'wp_' . ltrim($suffix, '_');
        });
    }

    public function testSanitizeMapAttrsForwardsPaidPackSettingLightingScaleAndFloor(): void {
        $sanitized = hw_reader_atlas_sanitize_map_attrs([
            'base' => 'sketch',
            'preset' => 'city',
            'seed' => 'sector-7',
            'map_setting' => 'scifi',
            'map_lighting' => 'night',
            'floor' => '-1',
            'scale_km' => '4200',
            'portal_id' => '91',
        ]);

        $this->assertSame('scifi', $sanitized['map_setting']);
        $this->assertSame('night', $sanitized['map_lighting']);
        $this->assertSame(-1, $sanitized['floor']);
        $this->assertSame(-1, $sanitized['floor_level']);
        $this->assertSame(4200, $sanitized['scale_km']);
        $this->assertSame(4200, $sanitized['scaleKm']);
        $this->assertSame(91, $sanitized['portal_id']);
    }

    public function testSanitizeMapAttrsNormalizesFloorLevelAndRejectsInvalidSetting(): void {
        $sanitized = hw_reader_atlas_sanitize_map_attrs([
            'map_setting' => 'invalid_genre',
            'map_lighting' => 'laser_disco',
            'floor_level' => '2',
            'width_km' => '1500',
        ]);

        $this->assertArrayNotHasKey('map_setting', $sanitized);
        $this->assertArrayNotHasKey('map_lighting', $sanitized);
        $this->assertSame(2, $sanitized['floor']);
        $this->assertSame(2, $sanitized['floor_level']);
        $this->assertSame(1500, $sanitized['scaleKm']);
    }

    public function testLabelKindAllowedInStudioAndReaderAllowlists(): void {
        $studioSrc = (string) file_get_contents(
            __DIR__ . '/../../wp-content/themes/kadence-child/PHP/studio/HearthWriteStoryManagerMaps.php'
        );
        $readerSrc = (string) file_get_contents(
            __DIR__ . '/../../wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReaderAtlas.php'
        );

        $this->assertStringContainsString("['region', 'route', 'label']", $studioSrc);
        $this->assertStringContainsString("['pin', 'region', 'route', 'label']", $readerSrc);
    }

    public function testSanitizeMarkerAttrsPreservesLabelCurveAndTypography(): void {
        $attrs = hw_reader_atlas_sanitize_marker_attrs([
            'font_size' => 'lg',
            'font_style' => 'italic',
            'rotation' => '-14.5',
            'label_curve' => '0.65',
            'custom_color' => '#D29A5B',
        ], 'Whispering Sea', 'info');

        $this->assertSame('lg', $attrs['font_size']);
        $this->assertSame('italic', $attrs['font_style']);
        $this->assertSame(-14.5, $attrs['rotation']);
        $this->assertSame(0.65, $attrs['label_curve']);
        $this->assertSame('#d29a5b', $attrs['color']);
        $this->assertSame('Whispering Sea', $attrs['label']);
    }

    public function testChapterAtlasPreviewSvgUsesOnlyClayTokens(): void {
        foreach (['world', 'city', 'floorplan', 'dungeon', 'planet', 'orbital'] as $preset) {
            $svg = hw_chapter_atlas_preview_svg($preset);
            $this->assertStringStartsWith('<svg ', $svg);
            $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $svg);
            $this->assertStringNotContainsString('rgba(', $svg);
        }
    }

    public function testMarkerSlugDeterministic(): void {
        $this->assertSame('sunspire-citadel', hw_reader_atlas_marker_slug('Sunspire Citadel', 12));
        $this->assertSame('pin-44', hw_reader_atlas_marker_slug('   ', 44));
    }

    public function testAtlasPacksKeepsPlanetAndOrbitalFree(): void {
        Functions\when('get_current_user_id')->justReturn(0);
        Functions\when('home_url')->alias(static fn($p = ''): string => 'https://hearthwrite.test' . $p);
        $state = hw_atlas_packs_user_state(0);
        $this->assertContains('orbital', $state['unlockedPresets']);
        $this->assertContains('planet', $state['unlockedPresets']);
        $this->assertContains('fantasy', $state['unlockedSettings']);
    }

    public function testPinPopoverRuntimeEscapesScriptBreakout(): void {
        Functions\when('is_admin')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('wp_json_encode')->alias(static function ($data, $flags = 0): string {
            return (string) json_encode($data, $flags);
        });
        hw_reader_atlas_pin_mention_store(null, true);
        hw_reader_atlas_pin_mention_store([
            'key' => '10:evil-pin',
            'story_id' => 10,
            'map_id' => 1,
            'map_name' => 'Map </script><script>alert(1)</script>',
            'marker_id' => 99,
            'slug' => 'evil-pin',
            'name' => 'Pin </script>',
            'summary' => 'Body & </script>',
            'chapter_ord' => 1,
        ]);

        ob_start();
        hw_reader_atlas_render_pin_popover_runtime();
        $out = (string) ob_get_clean();
        hw_reader_atlas_pin_mention_store(null, true);

        $this->assertStringContainsString('<script id="hw-atlas-pin-mention-js">', $out);
        $this->assertSame(1, substr_count($out, '</script>'), 'Only the closing runtime </script> tag may appear');
        $this->assertStringContainsString('\u003C/script\u003E', $out);
    }

    public function testChapterEmbedHidesPrivateOrCrossStoryMap(): void {
        global $wpdb;
        $prevWpdb = $wpdb ?? null;
        $fakeRow = null;
        $capturedSql = '';
        $wpdb = new class($fakeRow, $capturedSql) {
            public string $prefix = 'wp_';
            public $rowRef;
            public $sqlRef;
            public function __construct(&$rowRef, &$sqlRef) {
                $this->rowRef = &$rowRef;
                $this->sqlRef = &$sqlRef;
            }
            public function prepare($query, ...$args): string {
                $this->sqlRef = $query . ' :: ' . implode(',', array_map('strval', $args));
                return $this->sqlRef;
            }
            public function get_var($sql) {
                return 'wp_hw_story_manager_entities';
            }
            public function get_row($sql, $output = ARRAY_A) {
                return $this->rowRef;
            }
            public function get_col($sql): array {
                return is_array($this->rowRef) ? [(string) ($this->rowRef['attrs'] ?? '')] : [];
            }
        };

        $storyIdMeta = 42;
        Functions\when('get_post_meta')->alias(static function ($postId, $key) use (&$storyIdMeta) {
            if ($key === 'hw_chapter_atlas_map') {
                return ['map_id' => 77, 'spoiler_safe' => true];
            }
            if ($key === 'story') {
                return $storyIdMeta;
            }
            return '';
        });
        Functions\when('get_stylesheet_directory')->justReturn(__DIR__);
        Functions\when('get_stylesheet_directory_uri')->justReturn('https://hearthwrite.test/theme');
        Functions\when('wp_enqueue_style')->justReturn(null);
        Functions\when('wp_enqueue_script')->justReturn(null);
        Functions\when('wp_localize_script')->justReturn(null);
        Functions\when('admin_url')->justReturn('https://hearthwrite.test/wp-admin/admin-ajax.php');
        Functions\when('wp_create_nonce')->justReturn('nonce');
        Functions\when('get_permalink')->justReturn('https://hearthwrite.test/story/test/');
        Functions\when('add_query_arg')->alias(static function ($args, $url): string {
            return $url . '?' . http_build_query((array) $args);
        });
        Functions\when('esc_url')->alias(static function ($u): string {
            return (string) $u;
        });
        Functions\when('get_posts')->justReturn([100]);

        try {
            // 1. Private map (reader_visible = '0') must NOT render publicly
            $fakeRow = [
                'name' => 'Secret Author Map',
                'summary' => '',
                'media_id' => 0,
                'attrs' => json_encode(['preset' => 'world', 'reader_visible' => '0']),
            ];
            $this->assertSame('', hw_chapter_atlas_map_embed_html(100));
            $this->assertStringContainsString('story_id = %d', $capturedSql);

            // 2. Cross-story / missing row must NOT render publicly
            $fakeRow = null;
            $this->assertSame('', hw_chapter_atlas_map_embed_html(100));

            // 3. Chapter without a valid story_id must NOT render publicly
            $storyIdMeta = 0;
            $fakeRow = [
                'name' => 'Northern Frontier',
                'summary' => '',
                'media_id' => 0,
                'attrs' => json_encode(['preset' => 'world', 'reader_visible' => '1']),
            ];
            $this->assertSame('', hw_chapter_atlas_map_embed_html(100));

            // 4. Public same-story map renders embed card with exact map_id & spoiler_safe
            $storyIdMeta = 42;
            $html = hw_chapter_atlas_map_embed_html(100);
            $this->assertStringContainsString('data-map-id="77"', $html);
            $this->assertStringContainsString('data-spoiler-safe="1"', $html);
            $this->assertStringContainsString('Northern Frontier', $html);
        } finally {
            $wpdb = $prevWpdb;
        }
    }
}
