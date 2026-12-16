<?php
/**
 * 0010 — Literary Development System (LDS) Craft Studies & Evidence Portfolio.
 *
 * Adds:
 * - hw_lds_studies (versioned Tier A drills & Tier B proof definitions)
 * - hw_lds_attempts (deterministic attempt log; anti-farming guard)
 * - hw_lds_evidence (verified competence portfolio with provenance & opt-in visibility)
 */

return [
    'label' => 'LDS Craft Studies and verified evidence tables',
    'up' => static function () {
        if (!function_exists('hw_lds_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteLdsStudies.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_lds_install')) {
            throw new RuntimeException('hw_lds_install() is unavailable');
        }
        delete_option('hw_lds_db_version');
        hw_lds_install();

        return [
            'installers' => ['hw_lds_install'],
            'tables' => [
                'hw_lds_studies',
                'hw_lds_attempts',
                'hw_lds_evidence',
            ],
        ];
    },
];
