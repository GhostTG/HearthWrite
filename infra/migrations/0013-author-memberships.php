<?php
/**
 * 0013 — Author Memberships (90/10 creator memberships table).
 *
 * Adds:
 * - hw_author_memberships (active reader memberships per author, grants advance-chapter access)
 */

return [
    'label' => 'Author Memberships table (90/10 creator split)',
    'up' => static function () {
        if (!function_exists('hw_author_memberships_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteAdvanceChapters.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_author_memberships_install')) {
            throw new RuntimeException('hw_author_memberships_install() is unavailable');
        }
        delete_option('hw_author_memberships_db_version');
        hw_author_memberships_install();

        return [
            'installers' => ['hw_author_memberships_install'],
            'tables' => ['hw_author_memberships'],
        ];
    },
];
