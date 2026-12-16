<?php
/**
 * HearthWrite Core Foundation — interactions, reader identity, AJAX, custom lists.
 * Loaded by HearthWriteCoreSystems.php (do not require directly unless bootstrapping).
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteCoreStorage.php';
require_once __DIR__ . '/HearthWriteCoreIntegrity.php';
require_once __DIR__ . '/HearthWriteCoreAggregates.php';
require_once __DIR__ . '/HearthWriteCoreAjax.php';
require_once __DIR__ . '/HearthWriteCoreCustomLists.php';
