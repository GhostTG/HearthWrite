<?php
/**
 * Hearthwrite Core Systems — thin loader for discovery modules.
 * Interaction foundation: HearthWriteCoreFoundation.php
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_CORE_VERSION')) {
    define('HW_CORE_VERSION', '1.0.0');
}

if (!defined('HW_SCALABLE_STORAGE_VERSION')) {
    define('HW_SCALABLE_STORAGE_VERSION', '1.1.0');
}

foreach ([
    // Owns hw_log(); first so every module below can report through it.
    'HearthWriteObservability.php',
    'HearthWriteHelpers.php',
    // Atomic build mutex used by the snapshot builders below.
    'HearthWriteBuildLock.php',
    // Schema generation gate; must precede every module that owns a table.
    'HearthWriteSchema.php',
    'HearthWriteRankingBenchmarks.php',
    'HearthWriteRateLimit.php',
    // Secret handling, REST rate limits, input sanitizers; needs RateLimit.
    'HearthWriteSecurity.php',
    // Registers the admin_init pre-dispatch guard; needs RateLimit above it.
    'HearthWriteAjaxRegistry.php',
    // Opt-in REST aliases for registry actions marked rest=>true.
    'HearthWriteAjaxRestBridge.php',
    // Must precede every discovery-facing writer: it owns the quarantine gate.
    'HearthWriteDiscoveryIngest.php',
    'HearthWriteStoryTrust.php',
    'HearthWriteRatings.php',
    // Owns hw_reader_keyed_stores(); CoreFoundation's identity merge walks it.
    'HearthWriteReaderStores.php',
    // Review documents and the per-type CPT retirement policy. Both are called
    // from CoreFoundation's interaction path, so they load ahead of it.
    'HearthWriteReviewStore.php',
    'HearthWriteInteractionModel.php',
    'HearthWriteCoreFoundation.php',
    // Reader-status AJAX extracted from CoreFoundation (Want to Read count patch).
    'HearthWriteReaderStatusAjax.php',
    'HearthWriteDiscoveryConstants.php',
    'HearthWriteDiscoveryHelpers.php',
    'HearthWriteDiscoveryTaxonomy.php',
    'HearthWriteExplore.php',
    'HearthWriteExploreCount.php',
    'HearthWriteExploreReact.php',
    'HearthWriteHomeSnapshot.php',
    'HearthWriteCollectionsSnapshot.php',
    'HearthWriteCollections.php',
    'HearthWriteCollectionsReact.php',
    'HearthWriteCollectionsH3.php',
    'HearthWriteHomepage.php',
    'HearthWriteHomePackBadges.php',
    'HearthWriteHomeCardExtras.php',
    'HearthWriteHomepagePlaceholders.php',
    'HearthWriteHomepageReact.php',
    'HearthWriteHomeContentR14.php',
    'HearthWriteSpines.php',
    'HearthWriteDesignTokens.php',
    'HearthWriteHomeH3.php',
    'HearthWriteHomeSpine.php',
    'HearthWriteStoryArt.php',
] as $basename) {
    $path = __DIR__ . '/' . $basename;
    if (is_readable($path)) {
        require_once $path;
    }
}
