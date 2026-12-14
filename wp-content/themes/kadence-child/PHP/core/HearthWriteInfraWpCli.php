<?php
/**
 * WP-CLI commands for HearthWrite platform checks.
 *
 *   wp hearthwrite health|drift|integrity|perf|report
 */
if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

/**
 * @param list<string> $args
 */
function hw_infra_wpcli_run(array $args): void {
    $cmd = $args[0] ?? 'report';
    // __DIR__ = kadence-child/PHP/core → repo root is five levels up.
    $repo = dirname(__DIR__, 5);
    $bin = $repo . DIRECTORY_SEPARATOR . 'infra' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'hw-infra.php';
    if (!is_readable($bin)) {
        WP_CLI::error("infra CLI not found: {$bin}");
    }
    $php = PHP_BINARY ?: 'php';
    $full = escapeshellarg($php) . ' ' . escapeshellarg($bin) . ' ' . escapeshellarg($cmd);
    passthru($full, $code);
    if ((int) $code !== 0) {
        WP_CLI::error("hw-infra exited with code {$code}", (int) $code);
    }
    WP_CLI::success("hw-infra {$cmd} complete");
}

WP_CLI::add_command('hearthwrite health', static function () {
    hw_infra_wpcli_run(['health']);
});
WP_CLI::add_command('hearthwrite drift', static function () {
    hw_infra_wpcli_run(['drift']);
});
WP_CLI::add_command('hearthwrite integrity', static function () {
    hw_infra_wpcli_run(['integrity']);
});
WP_CLI::add_command('hearthwrite perf', static function () {
    hw_infra_wpcli_run(['perf']);
});
WP_CLI::add_command('hearthwrite report', static function () {
    hw_infra_wpcli_run(['report']);
});
