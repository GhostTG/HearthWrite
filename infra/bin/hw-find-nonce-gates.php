<?php
/**
 * Lists Hearthwrite helper functions that verify a nonce inside their own body.
 *
 * PHPCS's NonceVerification sniff only recognises an inline check_ajax_referer()
 * or wp_verify_nonce() call. Handlers that delegate to a shared gate such as
 * hw_social_ajax_require() look unprotected to it, which is why those gate names
 * belong in `customNonceVerificationFunctions` in .phpcs.xml.dist.
 *
 * Run this after adding a new shared auth gate and add anything new to that list.
 *
 * Usage: php infra/bin/hw-find-nonce-gates.php [--gates-only]
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/lib/PhpFunctions.php';

$gates_only = in_array('--gates-only', $argv ?? [], true);
$dir = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';

$verifiers = [];
foreach (HwInfra_PhpFunctions::indexDirectory($dir) as $name => $info) {
    if (strpos($name, 'hw_') !== 0) {
        continue;
    }
    if (!preg_match('/\b(check_ajax_referer|wp_verify_nonce)\s*\(/', $info['body'])) {
        continue;
    }
    // A shared gate exists only to guard; its name reads as one.
    $verifiers[$name] = [
        'file' => $info['file'],
        'gate' => (bool) preg_match('/(_require|_require_[a-z]+|_check_auth)$/', $name),
    ];
}

ksort($verifiers);

$gates = 0;
foreach ($verifiers as $name => $info) {
    $gates += $info['gate'] ? 1 : 0;
    if ($gates_only && !$info['gate']) {
        continue;
    }
    printf('%-46s %-52s %s%s', $name, $info['file'], $info['gate'] ? 'SHARED GATE' : '', PHP_EOL);
}

printf(
    '%s%d functions verify a nonce inline; %d of them are shared gates.%s',
    PHP_EOL,
    count($verifiers),
    $gates,
    PHP_EOL
);
