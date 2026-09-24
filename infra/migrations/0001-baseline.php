<?php
/**
 * 0001 — Baseline.
 *
 * Adopts the schema as the 19 module installers already build it. This is not
 * a rewrite of 58 table definitions into migration files: those definitions are
 * live, tested by everything that reads them, and re-expressing them by hand
 * would risk a mismatch with production that no test could catch.
 *
 * Instead the installers stay where they are and this migration invokes them in
 * registry order. Each keeps its own version guard, so on an existing database
 * every one returns immediately and this migration only records that the schema
 * has reached generation 1. On a fresh database it creates everything.
 *
 * Migrations from 0002 on express one change each and should not call the
 * installer registry.
 */

return [
    'label' => 'Baseline: build the schema from the module installer registry',
    'up' => static function () {
        if (!function_exists('hw_schema_run_installers')) {
            throw new RuntimeException('hw_schema_run_installers() is unavailable; is the child theme loaded?');
        }

        $result = hw_schema_run_installers();

        if ($result['failed'] !== []) {
            throw new RuntimeException(
                'installer(s) failed: ' . implode(', ', array_keys($result['failed']))
            );
        }

        return [
            'installers_run' => count($result['ran']),
            'installers_skipped' => count($result['skipped']),
            // Lazy modules are not loaded on a CLI or plain front-end request;
            // they install themselves when their route is first hit.
            'skipped' => $result['skipped'],
        ];
    },
];
