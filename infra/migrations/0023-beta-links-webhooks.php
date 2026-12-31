<?php
/**
 * 0023 — Beta-Reader Private Draft Links, Inline Beta Notes, and Discord/Custom Webhooks.
 *
 * Creates:
 * - hw_beta_preview_links
 * - hw_beta_notes
 * - hw_author_webhooks
 */

return [
    'label' => 'Beta-reader private draft links, inline beta notes & author webhooks',
    'up' => static function () {
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        if (!function_exists('hw_beta_preview_install_tables') && is_readable($theme . '/studio/HearthWriteBetaPreview.php')) {
            require_once $theme . '/studio/HearthWriteBetaPreview.php';
        }
        if (!function_exists('hw_author_webhooks_install_tables') && is_readable($theme . '/studio/HearthWriteAuthorWebhooks.php')) {
            require_once $theme . '/studio/HearthWriteAuthorWebhooks.php';
        }

        $ran = [];
        if (function_exists('hw_beta_preview_install_tables')) {
            delete_option('hw_beta_preview_db_v');
            hw_beta_preview_install_tables();
            $ran[] = 'hw_beta_preview_install_tables';
        }
        if (function_exists('hw_author_webhooks_install_tables')) {
            delete_option('hw_author_webhooks_db_v');
            hw_author_webhooks_install_tables();
            $ran[] = 'hw_author_webhooks_install_tables';
        }

        return [
            'installers' => $ran,
            'tables' => ['hw_beta_preview_links', 'hw_beta_notes', 'hw_author_webhooks'],
        ];
    },
];
