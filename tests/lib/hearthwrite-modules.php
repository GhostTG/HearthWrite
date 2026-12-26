<?php
/**
 * Loads Hearthwrite child-theme PHP modules into the WordPress test runtime.
 *
 * The integration suite deliberately does NOT activate the kadence-child theme:
 * the parent theme and Pods are not part of this repository, so a theme switch
 * would make the suite unrunnable in CI. The modules are plain function/hook
 * definitions, so requiring them directly gives the same runtime surface.
 */

if (!function_exists('hw_tests_php_dir')) {
    /**
     * Absolute path to the child-theme PHP module directory.
     *
     * @return string
     */
    function hw_tests_php_dir() {
        return dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
    }
}

if (!function_exists('hw_tests_module_list')) {
    /**
     * Modules loaded for integration tests.
     *
     * Mirrors kchw_hw_canonical_php_modules() in the child theme functions.php,
     * plus the always-loaded modules whose behavior is under test. Render-only
     * modules are mostly excluded: they are lazy-loaded in production and
     * contribute no testable backend contracts.
     *
     * The chapter reader is the exception. Its payload builder decides whether
     * a gated chapter's body is included, and that decision is served by a
     * public REST route — a backend contract that happens to live in a render
     * module. See ChapterGateTest.
     *
     * @return list<string>
     */
    function hw_tests_module_list() {
        return [
            // Canonical set (order matters; CoreSystems pulls in Foundation et al).
            'HearthWriteObservability.php',
            'HearthWriteHelpers.php',
            'HearthWriteBuildLock.php',
            'HearthWriteSchema.php',
            'HearthWriteIconsPack.php',
            'HearthWriteCoreSystems.php',
            'HearthWriteRatings.php',
            'HearthWriteChapterDiscussion.php',
            'HearthWriteStoryStructure.php',
            'HearthWriteTracking1.php',
            'HearthWriteTrackingCleanup.php',
            'HearthWriteMetricsEngine.php',
            'HearthWriteStatsTaxonomy.php',

            // Always-loaded in production, and load-bearing for backend contracts.
            'HearthWriteAccountSafety.php',
            'HearthWriteProfileHelpers.php',
            'HearthWriteNotifications.php',
            'HearthWriteSocialGraph.php',

            // Monetization. Ledger before HearthCoin and Embers, which delegate
            // to it, and before the webhook receiver, which uses its table
            // helper. Same order as functions.php.
            'HearthWriteMonetizationLedger.php',
            'HearthWriteMonetizationFees.php',
            'HearthWritePaymentWebhooks.php',
            'HearthWriteWisps.php',
            'HearthWriteHearthCoin.php',
            'HearthWriteEmbers.php',
            'HearthWriteMarketplace.php',
            'HearthWriteCosmetics.php',
            'HearthWriteCosmeticsEarn.php',
            'HearthWriteCosmeticsAjax.php',
            'HearthWriteAdCampaigns.php',
            'HearthWriteStripeCheckout.php',
            'HearthWriteStripeElements.php',
            'HearthWriteAffiliates.php',
            'HearthWriteExternalAds.php',
            'HearthWriteModeration.php',

            'HearthWriteQuestBoard.php',
            'HearthWriteCallingStanding.php',
            'HearthWriteCallingStore.php',
            'HearthWriteProgression.php',
            // functions.php loads Streaks right after Progression; the reader
            // streak tick (hw_reader_streak_touch) delegates to hw_streak_touch().
            'HearthWriteStreaks.php',
            'HearthWriteReaderMilestones.php',
            'HearthWriteAuthorMilestones.php',
            'HearthWriteCommunity.php',
            'HearthWriteMessages.php',
            'HearthWriteArena.php',

            // Chapter reader: owns the payload the paywall is enforced in, and
            // registers the public chapter-reader REST route.
            'HearthWriteStoryHeroShortcode.php',
            'HearthWriteChapterReaderRender.php',
        ];
    }
}

if (!function_exists('hw_tests_resolve_module')) {
    /**
     * Resolve a HearthWrite module filename through kadence-child/PHP/manifest.php.
     *
     * @param string $basename
     * @return string
     */
    function hw_tests_resolve_module($basename) {
        $dir = hw_tests_php_dir();
        if (!function_exists('kchw_hw_resolve_php_path')) {
            $manifest = $dir . '/manifest.php';
            if (is_readable($manifest)) {
                require_once $manifest;
            }
        }
        if (function_exists('kchw_hw_resolve_php_path')) {
            return kchw_hw_resolve_php_path((string) $basename);
        }
        return $dir . '/' . ltrim((string) $basename, '/\\');
    }
}

if (!function_exists('hw_tests_load_modules')) {
    /**
     * Require every test module once. Returns the list that actually loaded.
     *
     * @return list<string>
     */
    function hw_tests_load_modules() {
        $loaded = [];
        foreach (hw_tests_module_list() as $basename) {
            $path = hw_tests_resolve_module($basename);
            if (is_readable($path)) {
                require_once $path;
                $loaded[] = $basename;
            }
        }
        return $loaded;
    }
}

if (!function_exists('hw_tests_register_stub_post_types')) {
    /**
     * Register minimal stand-ins for the Pods-owned post types.
     *
     * Pods is a plugin and is not in this repository, so `story`, `chapter`, and
     * `story_interaction` do not exist in the test database. Registering plain
     * versions here lets the factory create them. Registration is skipped for any
     * type that already exists, so a Pods-enabled environment wins.
     */
    function hw_tests_register_stub_post_types() {
        $types = [
            'story' => 'Stories',
            'chapter' => 'Chapters',
            'story_interaction' => 'Story Interactions',
        ];
        foreach ($types as $slug => $label) {
            if (post_type_exists($slug)) {
                continue;
            }
            register_post_type($slug, [
                'label' => $label,
                'public' => true,
                'show_ui' => false,
                'hierarchical' => false,
                'supports' => ['title', 'editor', 'author', 'custom-fields', 'thumbnail'],
                'has_archive' => false,
                'rewrite' => ['slug' => $slug],
                'capability_type' => 'post',
                'map_meta_cap' => true,
            ]);
        }

        if (!taxonomy_exists('genre')) {
            register_taxonomy('genre', ['story'], [
                'label' => 'Genres',
                'public' => true,
                'show_ui' => false,
                'hierarchical' => false,
            ]);
        }
    }
}
