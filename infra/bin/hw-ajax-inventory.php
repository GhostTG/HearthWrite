#!/usr/bin/env php
<?php
/**
 * Enumerates every admin-ajax action the theme registers, statically.
 *
 * For each action it reports the handler, whether the action is exposed to
 * logged-out visitors (`nopriv`), whether the handler verifies a nonce, whether
 * it enforces a rate limit, whether it checks a capability, and whether the
 * action appears in hw_ajax_action_registry().
 *
 * This is the source data for the registry, for the DriftCheck default-deny
 * rule, and for the generated coverage table in docs/ajax-endpoints.md.
 *
 * Usage:
 *   php infra/bin/hw-ajax-inventory.php              human table
 *   php infra/bin/hw-ajax-inventory.php --json       machine-readable
 *   php infra/bin/hw-ajax-inventory.php --unregistered   only gaps
 *   php infra/bin/hw-ajax-inventory.php --markdown   docs coverage table
 *   php infra/bin/hw-ajax-inventory.php --write-docs splice it into docs/ajax-endpoints.md
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(2);
}

require dirname(__DIR__) . '/lib/PhpFunctions.php';
require dirname(__DIR__) . '/lib/AjaxInventory.php';

$args = array_slice($argv ?? [], 1);
$as_json = in_array('--json', $args, true);
$as_markdown = in_array('--markdown', $args, true);
$write_docs = in_array('--write-docs', $args, true);
$only_gaps = in_array('--unregistered', $args, true);

$root = dirname(__DIR__, 2);
$php_dir = $root . '/wp-content/themes/kadence-child/PHP';
$inventory = HwInfra_AjaxInventory::build($php_dir);

if ($only_gaps) {
    $inventory = array_filter($inventory, static fn($a) => !$a['registered']);
}

if ($as_json) {
    echo json_encode(array_values($inventory), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

if ($as_markdown || $write_docs) {
    $registry = HwInfra_AjaxInventory::registryDescriptors(HwInfra_AjaxInventory::registryPath($php_dir));
    $table = HwInfra_AjaxInventory::toMarkdown($inventory, $registry);

    if (!$write_docs) {
        echo $table;
        exit(0);
    }

    $doc = $root . '/docs/ajax-endpoints.md';
    $changed = HwInfra_AjaxInventory::writeDocs($doc, $table);
    printf("%s docs/ajax-endpoints.md (%d actions)%s", $changed ? 'Updated' : 'Unchanged', count($inventory), PHP_EOL);
    exit(0);
}

$totals = ['nopriv' => 0, 'nonce' => 0, 'limit' => 0, 'cap' => 0, 'registered' => 0];
printf("%-44s %-6s %-5s %-5s %-5s %-4s %s%s",
    'ACTION', 'NOPRIV', 'NONCE', 'LIMIT', 'CAP', 'REG', 'HANDLER', PHP_EOL);
echo str_repeat('-', 132) . PHP_EOL;

foreach ($inventory as $action) {
    foreach (array_keys($totals) as $k) {
        $totals[$k] += $action[$k] ? 1 : 0;
    }
    printf("%-44s %-6s %-5s %-5s %-5s %-4s %s%s",
        $action['action'],
        $action['nopriv'] ? 'yes' : '-',
        $action['nonce'] ? 'yes' : 'NO',
        $action['limit'] ? 'yes' : 'NO',
        $action['cap'] ? 'yes' : '-',
        $action['registered'] ? 'yes' : 'NO',
        $action['handler'],
        PHP_EOL
    );
}

$count = count($inventory);
printf('%s%d actions: %d nopriv, %d nonce-checked, %d rate-limited, %d capability-checked, %d in registry.%s',
    PHP_EOL, $count, $totals['nopriv'], $totals['nonce'], $totals['limit'], $totals['cap'], $totals['registered'], PHP_EOL);
