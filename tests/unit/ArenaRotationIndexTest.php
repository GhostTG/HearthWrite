<?php

/**
 * Pure rotation-index + catalog helpers for Weekly Prompt auto-start.
 */
final class ArenaRotationIndexTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        if (!defined('ABSPATH')) {
            define('ABSPATH', '/tmp/');
        }
        if (!function_exists('apply_filters')) {
            // phpcs:ignore Squiz.PHP.Eval.Discouraged -- unit stub for a WordPress helper
            eval('function apply_filters($tag, $value) { return $value; }');
        }
        self::require_module('content/HearthWriteArenaRotation.php');
    }

    public function test_next_index_wraps_after_last_title(): void {
        $catalog = [
            ['title' => 'A'],
            ['title' => 'B'],
            ['title' => 'C'],
        ];
        $this->assertSame(1, hw_arena_rotation_next_index($catalog, 'A'));
        $this->assertSame(2, hw_arena_rotation_next_index($catalog, 'B'));
        $this->assertSame(0, hw_arena_rotation_next_index($catalog, 'C'));
    }

    public function test_unknown_title_starts_at_zero(): void {
        $catalog = [
            ['title' => 'The Last Message'],
            ['title' => 'The Wrong Door'],
        ];
        $this->assertSame(0, hw_arena_rotation_next_index($catalog, ''));
        $this->assertSame(0, hw_arena_rotation_next_index($catalog, 'Unknown'));
    }

    public function test_default_catalog_has_four_tre_lock_titles(): void {
        $catalog = hw_arena_rotation_catalog();
        $titles = array_map(static function ($row) {
            return $row['title'];
        }, $catalog);
        $this->assertSame(
            [
                'The Last Message',
                'The Thing They Left Behind',
                'An Ordinary Day',
                'The Wrong Door',
            ],
            $titles
        );
    }
}
