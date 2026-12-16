<?php
/**
 * Stripe readiness & configuration check (secret-safe: never prints key values).
 *
 * Usage:
 *   php infra/bin/hw-stripe-check.php
 *   php infra/bin/hw-stripe-check.php --ping
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__, 2);
require_once $root . '/wp-load.php';

$ping = in_array('--ping', $argv ?? [], true);

$pk = function_exists('hw_stripe_publishable_key') ? (string) hw_stripe_publishable_key() : '';
$sk = function_exists('hw_stripe_secret_key') ? (string) hw_stripe_secret_key() : '';
$wh = function_exists('hw_secret') ? (string) hw_secret('HW_STRIPE_WEBHOOK_SECRET') : (defined('HW_STRIPE_WEBHOOK_SECRET') ? (string) HW_STRIPE_WEBHOOK_SECRET : (string) getenv('HW_STRIPE_WEBHOOK_SECRET'));

$mode_of = static function (string $key, string $live_prefix, string $test_prefix): string {
    if ($key === '') {
        return 'missing';
    }
    if (strpos($key, $live_prefix) === 0) {
        return 'live';
    }
    if (strpos($key, $test_prefix) === 0) {
        return 'test';
    }
    return 'unknown';
};

$pk_mode = $mode_of($pk, 'pk_live_', 'pk_test_');
$sk_mode = $mode_of($sk, 'sk_live_', 'sk_test_');
$wh_ok = $wh !== '' && strpos($wh, 'whsec_') === 0;
$test_checkout = function_exists('hw_embers_test_checkout_enabled') && hw_embers_test_checkout_enabled();
$configured = function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured();

echo "================================================\n";
echo "  HEARTHWRITE STRIPE READINESS CHECK\n";
echo "================================================\n";
echo sprintf("  HW_STRIPE_PUBLISHABLE_KEY : %s\n", $pk_mode);
echo sprintf("  HW_STRIPE_SECRET_KEY      : %s\n", $sk_mode);
echo sprintf("  HW_STRIPE_WEBHOOK_SECRET  : %s\n", $wh_ok ? 'configured (whsec_*)' : ($wh !== '' ? 'present (unexpected prefix)' : 'missing'));
echo sprintf("  HW_EMBERS_TEST_CHECKOUT   : %s\n", $test_checkout ? 'ENABLED (local QA only)' : 'off');
echo sprintf("  Stripe checkout active    : %s\n", $configured ? 'YES' : 'NO');

$issues = [];
if ($pk_mode === 'missing' || $sk_mode === 'missing') {
    $issues[] = 'Missing HW_STRIPE_PUBLISHABLE_KEY and/or HW_STRIPE_SECRET_KEY in wp-config.php or environment.';
}
if ($pk_mode !== 'missing' && $sk_mode !== 'missing' && $pk_mode !== $sk_mode) {
    $issues[] = "Key mode mismatch: publishable is {$pk_mode}, secret is {$sk_mode}.";
}
if (!$wh_ok) {
    $issues[] = 'Missing valid HW_STRIPE_WEBHOOK_SECRET (whsec_...) for webhook HMAC verification.';
}

if ($ping && $sk !== '' && function_exists('hw_stripe_api_request')) {
    $res = hw_stripe_api_request('GET', 'balance');
    if (!empty($res['ok'])) {
        echo "  Live API ping (/balance)  : PASS (HTTP {$res['status']})\n";
    } else {
        echo "  Live API ping (/balance)  : FAIL (" . ($res['error'] ?? 'unknown') . ")\n";
        $issues[] = 'Stripe API ping failed: ' . ($res['error'] ?? 'unknown');
    }
}

$webhook_url = rest_url('hearthwrite/v1/payments/webhook/stripe');
echo "\nWebhook Endpoint (paste into Stripe Dashboard → Developers → Webhooks):\n";
echo "  {$webhook_url}\n";
echo "Events to subscribe:\n";
echo "  - checkout.session.completed\n";
echo "  - payment_intent.succeeded\n";
echo "  - invoice.paid\n";
echo "  - customer.subscription.updated\n";
echo "  - customer.subscription.deleted\n";
echo "  - transfer.created\n";
echo "  - transfer.updated\n";
echo "  - transfer.reversed\n";

echo "\nActive Ember Packs (100 Embers = \$1.00 + buyer processing fee):\n";
if (function_exists('hw_ember_packs')) {
    foreach (hw_ember_packs() as $slug => $pack) {
        $cents = (int) ($pack['amount_cents'] ?? 0);
        $fee = function_exists('hw_monetization_buyer_fee_cents') ? hw_monetization_buyer_fee_cents($cents) : 0;
        echo sprintf(
            "  - %-12s %-12s %5d Embers | \$%5.2f + \$%.2f fee\n",
            $slug,
            (string) ($pack['label'] ?? ''),
            (int) ($pack['embers'] ?? 0),
            $cents / 100,
            $fee / 100
        );
    }
}

echo "\nOverall: " . ($issues === [] ? 'READY' : 'NEEDS KEYS / SETUP') . "\n";
if ($issues !== []) {
    foreach ($issues as $issue) {
        echo "  - {$issue}\n";
    }
    exit(1);
}
exit(0);
