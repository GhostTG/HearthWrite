<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

final class AnalyticsDeepRenderTest extends HearthwriteUnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once __DIR__ . '/../../wp-content/themes/kadence-child/PHP/studio/HearthWriteAnalyticsDeepRender.php';
    }

    protected function set_up(): void {
        parent::set_up();

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('absint')->alias(static function ($v): int {
            return abs((int) $v);
        });
        Functions\when('sanitize_key')->alias(static function ($key): string {
            return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key));
        });
        Functions\when('sanitize_html_class')->alias(static function ($cls): string {
            return (string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $cls);
        });
        Functions\when('number_format_i18n')->alias(static function ($num, int $dec = 0): string {
            return number_format((float) $num, $dec, '.', ',');
        });
        Functions\when('selected')->alias(static function ($selected, $current = true, bool $display = true): string {
            $out = ((string) $selected === (string) $current) ? " selected='selected'" : '';
            if ($display) {
                echo $out;
            }
            return $out;
        });
        Functions\when('add_query_arg')->alias(static function (array $args, string $url = '/studio/'): string {
            return $url . '?' . http_build_query($args);
        });
    }

    public function testEntrypointsDegradeGracefullyWhenDataModuleAbsent(): void {
        $this->assertSame('', hw_ad_deep_render_retention_slabs(42, 30));
        $this->assertSame('', hw_ad_deep_render_audience_slabs(42, 30));
        $this->assertSame('', hw_ad_deep_render_chapters_slabs(42));
        $this->assertSame('', hw_ad_deep_render_retention_slabs(0, 30));
    }

    public function testLowSampleSlabsRenderHonestEmptyStatesWithoutFabricatedNumbers(): void {
        $dropoff = hw_ad_deep_render_dropoff_slab(42, 30, [
            'available' => false,
            'total_exits' => 4,
            'bands' => [
                ['label' => '0–10%', 'exits' => 4, 'pct' => 100.0, 'avg_dwell_sec' => 12],
            ],
        ]);
        $this->assertStringContainsString('Chapter Drop-Off Bands', $dropoff);
        $this->assertStringContainsString('class="hw-an-empty"', $dropoff);
        $this->assertStringNotContainsString('<svg', $dropoff);
        $this->assertStringNotContainsString('100%', $dropoff);

        // Even if available=true, <10 exits must enforce the honest 10-exit gate.
        $dropoff_gate = hw_ad_deep_render_dropoff_slab(42, 30, [
            'available' => true,
            'total_exits' => 9,
            'bands' => [
                ['label' => '0–10%', 'exits' => 9, 'pct' => 100.0, 'avg_dwell_sec' => 18],
            ],
        ]);
        $this->assertStringContainsString('class="hw-an-empty"', $dropoff_gate);
        $this->assertStringNotContainsString('<svg', $dropoff_gate);

        $arcs = hw_ad_deep_render_arc_retention_slab(['available' => false]);
        $this->assertStringContainsString('class="hw-an-empty"', $arcs);
        $this->assertStringNotContainsString('<table', $arcs);

        $length = hw_ad_deep_render_length_sweet_spot_slab(['available' => false]);
        $this->assertStringContainsString('class="hw-an-empty"', $length);
        $this->assertStringNotContainsString('hw-deep-bands', $length);

        $binge = hw_ad_deep_render_binge_slab(['available' => false]);
        $this->assertStringContainsString('class="hw-an-empty"', $binge);
        $this->assertStringNotContainsString('hw-deep-kstrip', $binge);

        $vel = hw_ad_deep_render_release_velocity_slab([
            'available' => true,
            'chapter_count' => 4,
            'best_window' => 'Tue',
            'days' => [
                ['day' => 'Mon', 'velocity_24h' => 50, 'velocity_72h' => 80],
            ],
        ]);
        $this->assertStringContainsString('class="hw-an-empty"', $vel);
        $this->assertStringNotContainsString('<svg', $vel);
        $this->assertStringNotContainsString('Best window', $vel);

        $silent = hw_ad_deep_render_silent_loyalists_slab(['available' => false]);
        $this->assertStringContainsString('class="hw-an-empty"', $silent);
        $this->assertStringNotContainsString('hw-deep-silent"', $silent);

        $sources = hw_ad_deep_render_source_retention_slab(['available' => false]);
        $this->assertStringContainsString('class="hw-an-empty"', $sources);
        $this->assertStringNotContainsString('<table', $sources);

        // Index Entity Engagement must omit cleanly when unavailable or no qualifying entities.
        $this->assertSame('', hw_ad_deep_render_index_entities_slab(['available' => false]));
        $this->assertSame('', hw_ad_deep_render_index_entities_slab([
            'available' => true,
            'rows' => [
                ['name' => 'Too Few', 'type' => 'character', 'chapters' => 2, 'avg_completion_pct' => 90, 'avg_comments_per_ch' => 4],
                ['name' => 'Bad Type', 'type' => 'lore', 'chapters' => 6, 'avg_completion_pct' => 90, 'avg_comments_per_ch' => 4],
            ],
        ]));
    }

    public function testPopulatedRetentionSlabsRenderSvgTablesAndEscapeXss(): void {
        $xss = '<script>alert("xss")</script>';
        $bands = [];
        for ($i = 0; $i < 10; $i++) {
            $bands[] = [
                'label' => ($i * 10) . '–' . (($i + 1) * 10) . '%',
                'exits' => $i === 3 ? 20 : 5,
                'pct' => $i === 3 ? 30.8 : 7.7,
                'avg_dwell_sec' => 30 + ($i * 10),
            ];
        }
        $dropoff = hw_ad_deep_render_dropoff_slab(
            42,
            30,
            [
                'available' => true,
                'chapter_id' => 102,
                'total_exits' => 65,
                'peak_band' => 3,
                'bands' => $bands,
            ],
            [
                ['id' => 101, 'number' => 1, 'title' => 'Opening'],
                ['id' => 102, 'number' => 2, 'title' => 'Trap ' . $xss],
            ],
            102
        );
        $this->assertStringContainsString('<select class="ap-metric hw-deep-select" name="hw_dropoff_ch"', $dropoff);
        $this->assertStringContainsString('hw_dropoff_ch=102', $dropoff);
        $this->assertStringContainsString('<svg class="hw-deep-svg hw-deep-svg--decile"', $dropoff);
        $this->assertSame(10, substr_count($dropoff, 'class="hw-deep-bar-group'));
        $this->assertStringContainsString('class="hw-deep-bar is-peak"', $dropoff);
        $this->assertStringContainsString('1m', $dropoff);
        $this->assertStringNotContainsString('<script>', $dropoff);

        $arcs = hw_ad_deep_render_arc_retention_slab([
            'available' => true,
            'rows' => [
                [
                    'type' => 'volume',
                    'title' => 'Vol 1 ' . $xss,
                    'chapters' => 12,
                    'avg_opens' => 420,
                    'completion_pct' => 84.5,
                    'continue_pct' => 76.2,
                    'comments_per_ch' => 14.3,
                ],
            ],
        ]);
        $this->assertStringContainsString('Arc &amp; Volume Retention', $arcs);
        $this->assertStringContainsString('Vol', $arcs);
        $this->assertStringContainsString('85%', $arcs);
        $this->assertStringContainsString('14.3', $arcs);
        $this->assertStringNotContainsString('<script>', $arcs);

        $length = hw_ad_deep_render_length_sweet_spot_slab([
            'available' => true,
            'sweet_spot_key' => 'mid',
            'bands' => [
                ['key' => 'short', 'label' => '<1.5k', 'completion_pct' => 71],
                ['key' => 'mid', 'label' => '1.5–2.5k', 'completion_pct' => 88],
                ['key' => 'long', 'label' => '2.5–4k', 'completion_pct' => 82],
                ['key' => 'xl', 'label' => '4k+', 'completion_pct' => 64],
            ],
        ]);
        $this->assertStringContainsString('Length Sweet-Spot', $length);
        $this->assertStringContainsString('cr is-sweet', $length);
        $this->assertStringContainsString('88%', $length);

        $binge = hw_ad_deep_render_binge_slab([
            'available' => true,
            'binge_sessions' => 54,
            'return_14d_pct' => 67.0,
            'avg_chapters_per_binge' => 7.4,
        ]);
        $this->assertStringContainsString('Binge-to-Wait Conversion', $binge);
        $this->assertStringContainsString('54', $binge);
        $this->assertStringContainsString('67%', $binge);
        $this->assertStringContainsString('7.4', $binge);
    }

    public function testPopulatedAudienceAndChaptersSlabsRenderSvgTablesAndEscapeXss(): void {
        $xss = '<img src=x onerror=alert(1)>';
        $vel = hw_ad_deep_render_release_velocity_slab([
            'available' => true,
            'chapter_count' => 8,
            'best_window' => 'Tue ' . $xss,
            'days' => [
                ['day' => 'Mon', 'velocity_24h' => 30, 'velocity_72h' => 55],
                ['day' => 'Tue', 'velocity_24h' => 52, 'velocity_72h' => 81, 'is_best' => true],
                ['day' => 'Wed', 'velocity_24h' => 40, 'velocity_72h' => 60],
                ['day' => 'Thu', 'velocity_24h' => 35, 'velocity_72h' => 58],
                ['day' => 'Fri', 'velocity_24h' => 45, 'velocity_72h' => 70],
                ['day' => 'Sat', 'velocity_24h' => 28, 'velocity_72h' => 49],
                ['day' => 'Sun', 'velocity_24h' => 31, 'velocity_72h' => 52],
            ],
        ]);
        $this->assertStringContainsString('<svg class="hw-deep-svg hw-deep-svg--vel"', $vel);
        $this->assertStringContainsString('hw-deep-bar--24h', $vel);
        $this->assertStringContainsString('hw-deep-bar--72h', $vel);
        $this->assertStringContainsString('hw-deep-window-chip', $vel);
        $this->assertStringNotContainsString('<img src=x', $vel);

        $silent = hw_ad_deep_render_silent_loyalists_slab([
            'available' => true,
            'count' => 37,
            'share_pct' => 62,
        ]);
        $this->assertStringContainsString('Silent Loyalists', $silent);
        $this->assertStringContainsString('37', $silent);
        $this->assertStringContainsString('62%', $silent);

        $sources = hw_ad_deep_render_source_retention_slab([
            'available' => true,
            'rows' => [
                [
                    'source' => 'promo/' . $xss,
                    'sessions' => 120,
                    'ch3_retention_pct' => 48,
                    'follow_conversion_pct' => 12.5,
                ],
            ],
        ]);
        $this->assertStringContainsString('Source → Chapter 3 Retention', $sources);
        $this->assertStringContainsString('120', $sources);
        $this->assertStringContainsString('48%', $sources);
        $this->assertStringContainsString('12.5%', $sources);
        $this->assertStringNotContainsString('<img src=x', $sources);

        $entities = hw_ad_deep_render_index_entities_slab([
            'available' => true,
            'rows' => [
                [
                    'name' => 'Kael ' . $xss,
                    'type' => 'character',
                    'chapters' => 7,
                    'avg_completion_pct' => 91,
                    'avg_comments_per_ch' => 6.5,
                ],
                [
                    'name' => 'Hidden One',
                    'type' => 'location',
                    'chapters' => 2,
                    'avg_completion_pct' => 99,
                    'avg_comments_per_ch' => 9.0,
                ],
            ],
        ]);
        $this->assertStringContainsString('Index Entity Engagement', $entities);
        $this->assertStringContainsString('Character', $entities);
        $this->assertStringContainsString('7 ch', $entities);
        $this->assertStringContainsString('91%', $entities);
        $this->assertStringContainsString('6.5', $entities);
        $this->assertStringNotContainsString('Hidden One', $entities);
        $this->assertStringNotContainsString('<img src=x', $entities);
    }

    public function testEntrypointsDispatchToDataModuleWhenPresent(): void {
        Functions\when('hw_ad_deep_chapter_dropoff_bands')->justReturn([
            'available' => false,
            'total_exits' => 3,
            'chapters' => [['id' => 11, 'number' => 1, 'title' => 'Prologue']],
        ]);
        Functions\when('hw_ad_deep_arc_retention')->justReturn(['available' => false]);
        Functions\when('hw_ad_deep_length_sweet_spot')->justReturn(['available' => false]);
        Functions\when('hw_ad_deep_binge_conversion')->justReturn(['available' => false]);
        Functions\when('hw_ad_deep_release_velocity')->justReturn(['available' => false, 'chapter_count' => 2]);
        Functions\when('hw_ad_deep_silent_loyalists')->justReturn(['available' => false]);
        Functions\when('hw_ad_deep_source_ch3_retention')->justReturn(['available' => false]);
        Functions\when('hw_ad_deep_index_entity_engagement')->justReturn([
            'available' => true,
            'rows' => [
                ['name' => 'The Lantern', 'type' => 'thread', 'chapters' => 4, 'avg_completion_pct' => 86, 'avg_comments_per_ch' => 3.2],
            ],
        ]);

        $ret = hw_ad_deep_render_retention_slabs(42, 30);
        $this->assertStringContainsString('Chapter Drop-Off Bands', $ret);
        $this->assertStringContainsString('Arc &amp; Volume Retention', $ret);
        $this->assertStringContainsString('Length Sweet-Spot', $ret);
        $this->assertStringContainsString('Binge-to-Wait Conversion', $ret);

        $aud = hw_ad_deep_render_audience_slabs(42, 30);
        $this->assertStringContainsString('Release-Day Velocity', $aud);
        $this->assertStringContainsString('Silent Loyalists', $aud);
        $this->assertStringContainsString('Source → Chapter 3 Retention', $aud);

        $ch = hw_ad_deep_render_chapters_slabs(42);
        $this->assertStringContainsString('Index Entity Engagement', $ch);
        $this->assertStringContainsString('The Lantern', $ch);
    }

    public function testDeepAnalyticsCssHasZeroRawHexRgbOrLiteralBorderRadius(): void {
        $css = (string) file_get_contents(
            __DIR__ . '/../../wp-content/themes/kadence-child/CSS/HearthWriteAuthorDashboardAnalytics.css'
        );
        $pos = strpos($css, '/* Deep Analytics — Clay SVG charts');
        $this->assertNotFalse($pos, 'Deep Analytics CSS section marker missing.');
        $deep_css = substr($css, (int) $pos);

        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $deep_css, 'Raw hex color found in deep analytics CSS.');
        $this->assertDoesNotMatchRegularExpression('/\brgba?\s*\(/i', $deep_css, 'Raw rgb()/rgba() color found in deep analytics CSS.');
        $this->assertDoesNotMatchRegularExpression('/border-radius\s*:\s*[^;]*\d+(?:px|rem|em|%)/i', $deep_css, 'Literal border-radius found in deep analytics CSS.');
    }
}
