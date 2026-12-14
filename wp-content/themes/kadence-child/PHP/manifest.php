<?php
/**
 * Declarative PHP module manifest for kadence-child/PHP/.
 *
 * Maps every HearthWrite*.php filename to its relative path inside PHP/,
 * grouped into the 8 architectural domains so Phase 3 directory moves only
 * need to update the relative path values here.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('kchw_hw_php_manifest')) {
    /**
     * Return the full filename => relative-path manifest under kadence-child/PHP/.
     *
     * @return array<string, string>
     */
    function kchw_hw_php_manifest(): array {
        static $manifest = null;
        if ($manifest !== null) {
            return $manifest;
        }

        $manifest = [
            // ================================================================
            // 1. core
            // ================================================================
            'HearthWriteAccountSafety.php' => 'HearthWriteAccountSafety.php',
            'HearthWriteAjaxRegistry.php' => 'HearthWriteAjaxRegistry.php',
            'HearthWriteAjaxRestBridge.php' => 'HearthWriteAjaxRestBridge.php',
            'HearthWriteAuth.php' => 'HearthWriteAuth.php',
            'HearthWriteBuildLock.php' => 'HearthWriteBuildLock.php',
            'HearthWriteCoreAggregates.php' => 'HearthWriteCoreAggregates.php',
            'HearthWriteCoreAjax.php' => 'HearthWriteCoreAjax.php',
            'HearthWriteCoreCustomLists.php' => 'HearthWriteCoreCustomLists.php',
            'HearthWriteCoreFoundation.php' => 'HearthWriteCoreFoundation.php',
            'HearthWriteCoreIntegrity.php' => 'HearthWriteCoreIntegrity.php',
            'HearthWriteCoreStorage.php' => 'HearthWriteCoreStorage.php',
            'HearthWriteCoreSystems.php' => 'HearthWriteCoreSystems.php',
            'HearthWriteDesignTokens.php' => 'HearthWriteDesignTokens.php',
            'HearthWriteEnqueue.php' => 'HearthWriteEnqueue.php',
            'HearthWriteFrontendAssets.php' => 'HearthWriteFrontendAssets.php',
            'HearthWriteGlobalNav.php' => 'HearthWriteGlobalNav.php',
            'HearthWriteHelpers.php' => 'HearthWriteHelpers.php',
            'HearthWriteIconsPack.php' => 'HearthWriteIconsPack.php',
            'HearthWriteInfraWpCli.php' => 'HearthWriteInfraWpCli.php',
            'HearthWriteInteractionModel.php' => 'HearthWriteInteractionModel.php',
            'HearthWriteMediaScreening.php' => 'HearthWriteMediaScreening.php',
            'HearthWriteModeration.php' => 'HearthWriteModeration.php',
            'HearthWriteModerationAdmin.php' => 'HearthWriteModerationAdmin.php',
            'HearthWriteObservability.php' => 'HearthWriteObservability.php',
            'HearthWritePostTypes.php' => 'HearthWritePostTypes.php',
            'HearthWritePublicBranding.php' => 'HearthWritePublicBranding.php',
            'HearthWriteRateLimit.php' => 'HearthWriteRateLimit.php',
            'HearthWriteReaderStores.php' => 'HearthWriteReaderStores.php',
            'HearthWriteSchema.php' => 'HearthWriteSchema.php',
            'HearthWriteSecurity.php' => 'HearthWriteSecurity.php',
            'HearthWriteSeoTitles.php' => 'HearthWriteSeoTitles.php',
            'HearthWriteSettings.php' => 'HearthWriteSettings.php',
            'HearthWriteStructuredData.php' => 'HearthWriteStructuredData.php',
            'HearthWriteUiTheme.php' => 'HearthWriteUiTheme.php',

            // ================================================================
            // 2. discovery
            // ================================================================
            'HearthWriteCollections.php' => 'HearthWriteCollections.php',
            'HearthWriteCollectionsH3.php' => 'HearthWriteCollectionsH3.php',
            'HearthWriteCollectionsReact.php' => 'HearthWriteCollectionsReact.php',
            'HearthWriteCollectionsRender.php' => 'HearthWriteCollectionsRender.php',
            'HearthWriteCollectionsSnapshot.php' => 'HearthWriteCollectionsSnapshot.php',
            'HearthWriteCoverPalette.php' => 'HearthWriteCoverPalette.php',
            'HearthWriteDiscoveryConstants.php' => 'HearthWriteDiscoveryConstants.php',
            'HearthWriteDiscoveryHelpers.php' => 'HearthWriteDiscoveryHelpers.php',
            'HearthWriteDiscoveryIngest.php' => 'HearthWriteDiscoveryIngest.php',
            'HearthWriteDiscoveryTaxonomy.php' => 'HearthWriteDiscoveryTaxonomy.php',
            'HearthWriteExplore.php' => 'HearthWriteExplore.php',
            'HearthWriteExploreAdmin.php' => 'HearthWriteExploreAdmin.php',
            'HearthWriteExploreCount.php' => 'HearthWriteExploreCount.php',
            'HearthWriteExploreQuery.php' => 'HearthWriteExploreQuery.php',
            'HearthWriteExploreReact.php' => 'HearthWriteExploreReact.php',
            'HearthWriteExploreRender.php' => 'HearthWriteExploreRender.php',
            'HearthWriteExploreRest.php' => 'HearthWriteExploreRest.php',
            'HearthWriteFeaturePromo.php' => 'HearthWriteFeaturePromo.php',
            'HearthWriteHomeCardExtras.php' => 'HearthWriteHomeCardExtras.php',
            'HearthWriteHomeContentR14.php' => 'HearthWriteHomeContentR14.php',
            'HearthWriteHomeH3.php' => 'HearthWriteHomeH3.php',
            'HearthWriteHomeO3.php' => 'HearthWriteHomeO3.php',
            'HearthWriteHomePackBadges.php' => 'HearthWriteHomePackBadges.php',
            'HearthWriteHomeSnapshot.php' => 'HearthWriteHomeSnapshot.php',
            'HearthWriteHomeSpine.php' => 'HearthWriteHomeSpine.php',
            'HearthWriteHomepage.php' => 'HearthWriteHomepage.php',
            'HearthWriteHomepageData.php' => 'HearthWriteHomepageData.php',
            'HearthWriteHomepageHero.php' => 'HearthWriteHomepageHero.php',
            'HearthWriteHomepagePlaceholders.php' => 'HearthWriteHomepagePlaceholders.php',
            'HearthWriteHomepageReact.php' => 'HearthWriteHomepageReact.php',
            'HearthWriteHomepageReader.php' => 'HearthWriteHomepageReader.php',
            'HearthWriteHomepageRender.php' => 'HearthWriteHomepageRender.php',
            'HearthWriteMetricsEngine.php' => 'HearthWriteMetricsEngine.php',
            'HearthWriteRankingBenchmarks.php' => 'HearthWriteRankingBenchmarks.php',
            'HearthWriteRankings.php' => 'HearthWriteRankings.php',
            'HearthWriteSpines.php' => 'HearthWriteSpines.php',
            'HearthWriteStatsTaxonomy.php' => 'HearthWriteStatsTaxonomy.php',

            // ================================================================
            // 3. studio
            // ================================================================
            'HearthWriteAuthorDashboard.php' => 'HearthWriteAuthorDashboard.php',
            'HearthWriteAuthorDashboardActionData.php' => 'HearthWriteAuthorDashboardActionData.php',
            'HearthWriteAuthorDashboardAnalyticsCharts.php' => 'HearthWriteAuthorDashboardAnalyticsCharts.php',
            'HearthWriteAuthorDashboardAnalyticsData.php' => 'HearthWriteAuthorDashboardAnalyticsData.php',
            'HearthWriteAuthorDashboardAnalyticsFormatters.php' => 'HearthWriteAuthorDashboardAnalyticsFormatters.php',
            'HearthWriteAuthorDashboardAnalyticsQueries.php' => 'HearthWriteAuthorDashboardAnalyticsQueries.php',
            'HearthWriteAuthorDashboardAnalyticsRender.php' => 'HearthWriteAuthorDashboardAnalyticsRender.php',
            'HearthWriteAuthorDashboardAnalyticsSeries.php' => 'HearthWriteAuthorDashboardAnalyticsSeries.php',
            'HearthWriteAuthorDashboardArt.php' => 'HearthWriteAuthorDashboardArt.php',
            'HearthWriteAuthorDashboardAssets.php' => 'HearthWriteAuthorDashboardAssets.php',
            'HearthWriteAuthorDashboardAudienceData.php' => 'HearthWriteAuthorDashboardAudienceData.php',
            'HearthWriteAuthorDashboardAudienceRender.php' => 'HearthWriteAuthorDashboardAudienceRender.php',
            'HearthWriteAuthorDashboardChapters.php' => 'HearthWriteAuthorDashboardChapters.php',
            'HearthWriteAuthorDashboardChaptersData.php' => 'HearthWriteAuthorDashboardChaptersData.php',
            'HearthWriteAuthorDashboardChaptersRender.php' => 'HearthWriteAuthorDashboardChaptersRender.php',
            'HearthWriteAuthorDashboardCommunity.php' => 'HearthWriteAuthorDashboardCommunity.php',
            'HearthWriteAuthorDashboardCommunityRender.php' => 'HearthWriteAuthorDashboardCommunityRender.php',
            'HearthWriteAuthorDashboardCreateStory.php' => 'HearthWriteAuthorDashboardCreateStory.php',
            'HearthWriteAuthorDashboardCreateStoryData.php' => 'HearthWriteAuthorDashboardCreateStoryData.php',
            'HearthWriteAuthorDashboardCreateStoryOnboardingRender.php' => 'HearthWriteAuthorDashboardCreateStoryOnboardingRender.php',
            'HearthWriteAuthorDashboardCreateStoryRender.php' => 'HearthWriteAuthorDashboardCreateStoryRender.php',
            'HearthWriteAuthorDashboardCreateStoryStepper.php' => 'HearthWriteAuthorDashboardCreateStoryStepper.php',
            'HearthWriteAuthorDashboardCreateStoryValidation.php' => 'HearthWriteAuthorDashboardCreateStoryValidation.php',
            'HearthWriteAuthorDashboardData.php' => 'HearthWriteAuthorDashboardData.php',
            'HearthWriteAuthorDashboardDemoSeed.php' => 'HearthWriteAuthorDashboardDemoSeed.php',
            'HearthWriteAuthorDashboardImportData.php' => 'HearthWriteAuthorDashboardImportData.php',
            'HearthWriteAuthorDashboardImportValidation.php' => 'HearthWriteAuthorDashboardImportValidation.php',
            'HearthWriteAuthorDashboardManage.php' => 'HearthWriteAuthorDashboardManage.php',
            'HearthWriteAuthorDashboardMonetization.php' => 'HearthWriteAuthorDashboardMonetization.php',
            'HearthWriteAuthorDashboardMonetizationRender.php' => 'HearthWriteAuthorDashboardMonetizationRender.php',
            'HearthWriteAuthorDashboardOverviewData.php' => 'HearthWriteAuthorDashboardOverviewData.php',
            'HearthWriteAuthorDashboardOverviewExtended.php' => 'HearthWriteAuthorDashboardOverviewExtended.php',
            'HearthWriteAuthorDashboardOverviewRender.php' => 'HearthWriteAuthorDashboardOverviewRender.php',
            'HearthWriteAuthorDashboardPanels.php' => 'HearthWriteAuthorDashboardPanels.php',
            'HearthWriteAuthorDashboardReliability.php' => 'HearthWriteAuthorDashboardReliability.php',
            'HearthWriteAuthorDashboardSettings.php' => 'HearthWriteAuthorDashboardSettings.php',
            'HearthWriteAuthorDashboardShellRender.php' => 'HearthWriteAuthorDashboardShellRender.php',
            'HearthWriteAuthorDashboardStoriesCover.php' => 'HearthWriteAuthorDashboardStoriesCover.php',
            'HearthWriteAuthorDashboardStoriesData.php' => 'HearthWriteAuthorDashboardStoriesData.php',
            'HearthWriteAuthorDashboardStoriesRender.php' => 'HearthWriteAuthorDashboardStoriesRender.php',
            'HearthWriteCreatorOnboarding.php' => 'HearthWriteCreatorOnboarding.php',
            'HearthWriteImportAdapterRegistry.php' => 'import/HearthWriteImportAdapterRegistry.php',
            'HearthWriteImportParsers.php' => 'HearthWriteImportParsers.php',
            'HearthWriteImportUrl.php' => 'HearthWriteImportUrl.php',
            'HearthWriteStoryManager.php' => 'HearthWriteStoryManager.php',
            'HearthWriteStoryManagerExport.php' => 'HearthWriteStoryManagerExport.php',
            'HearthWriteStoryManagerIndexCategories.php' => 'HearthWriteStoryManagerIndexCategories.php',
            'HearthWriteStoryManagerMaps.php' => 'HearthWriteStoryManagerMaps.php',
            'HearthWriteStoryManagerMentions.php' => 'HearthWriteStoryManagerMentions.php',
            'HearthWriteStoryManagerOutline.php' => 'HearthWriteStoryManagerOutline.php',
            'HearthWriteStoryManagerSnapshots.php' => 'HearthWriteStoryManagerSnapshots.php',
            'HearthWriteStoryManagerWorkspace.php' => 'HearthWriteStoryManagerWorkspace.php',
            'HearthWriteStudioAlmanac.php' => 'HearthWriteStudioAlmanac.php',
            'HearthWriteStudioOverviewPanels.php' => 'HearthWriteStudioOverviewPanels.php',
            'HearthWriteStudioTopStories.php' => 'HearthWriteStudioTopStories.php',

            // ================================================================
            // 4. story-reader
            // ================================================================
            'HearthWriteChapterDiscussion.php' => 'HearthWriteChapterDiscussion.php',
            'HearthWriteChapterReaderRender.php' => 'HearthWriteChapterReaderRender.php',
            'HearthWriteLibrary.php' => 'HearthWriteLibrary.php',
            'HearthWriteLibraryReact.php' => 'HearthWriteLibraryReact.php',
            'HearthWriteLibraryRender.php' => 'HearthWriteLibraryRender.php',
            'HearthWriteProgress.php' => 'HearthWriteProgress.php',
            'HearthWriteRatings.php' => 'HearthWriteRatings.php',
            'HearthWriteReaderChrome.php' => 'HearthWriteReaderChrome.php',
            'HearthWriteReaderOnboardingData.php' => 'HearthWriteReaderOnboardingData.php',
            'HearthWriteReaderOnboardingRender.php' => 'HearthWriteReaderOnboardingRender.php',
            'HearthWriteReaderPrefs.php' => 'HearthWriteReaderPrefs.php',
            'HearthWriteReaderStatusAjax.php' => 'HearthWriteReaderStatusAjax.php',
            'HearthWriteReviewStore.php' => 'HearthWriteReviewStore.php',
            'HearthWriteStoryArt.php' => 'HearthWriteStoryArt.php',
            'HearthWriteStoryClayCommunity.php' => 'HearthWriteStoryClayCommunity.php',
            'HearthWriteStoryClayTabs.php' => 'HearthWriteStoryClayTabs.php',
            'HearthWriteStoryHeroRender.php' => 'HearthWriteStoryHeroRender.php',
            'HearthWriteStoryHeroShortcode.php' => 'HearthWriteStoryHeroShortcode.php',
            'HearthWriteStoryRelated.php' => 'HearthWriteStoryRelated.php',
            'HearthWriteStoryStructure.php' => 'HearthWriteStoryStructure.php',
            'HearthWriteStoryTrust.php' => 'HearthWriteStoryTrust.php',
            'HearthWriteTracking1.php' => 'HearthWriteTracking1.php',
            'HearthWriteTrackingCleanup.php' => 'HearthWriteTrackingCleanup.php',

            // ================================================================
            // 5. social
            // ================================================================
            'HearthWriteCommunitiesBrowseData.php' => 'HearthWriteCommunitiesBrowseData.php',
            'HearthWriteCommunitiesExplore.php' => 'HearthWriteCommunitiesExplore.php',
            'HearthWriteCommunity.php' => 'HearthWriteCommunity.php',
            'HearthWriteCommunityAjax.php' => 'HearthWriteCommunityAjax.php',
            'HearthWriteCommunityRender.php' => 'HearthWriteCommunityRender.php',
            'HearthWriteCommunityReputation.php' => 'HearthWriteCommunityReputation.php',
            'HearthWriteMessages.php' => 'HearthWriteMessages.php',
            'HearthWriteMessagesRender.php' => 'HearthWriteMessagesRender.php',
            'HearthWriteNotifications.php' => 'HearthWriteNotifications.php',
            'HearthWriteNotificationsRender.php' => 'HearthWriteNotificationsRender.php',
            'HearthWriteSocialApi.php' => 'HearthWriteSocialApi.php',
            'HearthWriteSocialCommunities.php' => 'HearthWriteSocialCommunities.php',
            'HearthWriteSocialCore.php' => 'HearthWriteSocialCore.php',
            'HearthWriteSocialGraph.php' => 'HearthWriteSocialGraph.php',
            'HearthWriteSocialModeration.php' => 'HearthWriteSocialModeration.php',
            'HearthWriteSocialPermissions.php' => 'HearthWriteSocialPermissions.php',
            'HearthWriteSocialPosts.php' => 'HearthWriteSocialPosts.php',
            'HearthWriteSocialPromptsEvents.php' => 'HearthWriteSocialPromptsEvents.php',
            'HearthWriteSocialReact.php' => 'HearthWriteSocialReact.php',
            'HearthWriteSocialSchema.php' => 'HearthWriteSocialSchema.php',
            'HearthWriteSuggestions.php' => 'HearthWriteSuggestions.php',

            // ================================================================
            // 6. profile-rpg
            // ================================================================
            'HearthWriteAuthorMilestones.php' => 'HearthWriteAuthorMilestones.php',
            'HearthWriteCosmeticPacks.php' => 'HearthWriteCosmeticPacks.php',
            'HearthWriteCosmetics.php' => 'HearthWriteCosmetics.php',
            'HearthWriteCosmeticsAjax.php' => 'HearthWriteCosmeticsAjax.php',
            'HearthWriteCosmeticsEarn.php' => 'HearthWriteCosmeticsEarn.php',
            'HearthWriteCosmeticsRender.php' => 'HearthWriteCosmeticsRender.php',
            'HearthWriteProfile.php' => 'HearthWriteProfile.php',
            'HearthWriteProfileActivity.php' => 'HearthWriteProfileActivity.php',
            'HearthWriteProfileAjax.php' => 'HearthWriteProfileAjax.php',
            'HearthWriteProfileAssets.php' => 'HearthWriteProfileAssets.php',
            'HearthWriteProfileBanner.php' => 'HearthWriteProfileBanner.php',
            'HearthWriteProfileClayExtras.php' => 'HearthWriteProfileClayExtras.php',
            'HearthWriteProfileCommunity.php' => 'HearthWriteProfileCommunity.php',
            'HearthWriteProfileGenreOnboarding.php' => 'HearthWriteProfileGenreOnboarding.php',
            'HearthWriteProfileHearth.php' => 'HearthWriteProfileHearth.php',
            'HearthWriteProfileHelpers.php' => 'HearthWriteProfileHelpers.php',
            'HearthWriteProfileProgression.php' => 'HearthWriteProfileProgression.php',
            'HearthWriteProfileRender.php' => 'HearthWriteProfileRender.php',
            'HearthWriteProgression.php' => 'HearthWriteProgression.php',
            'HearthWriteProgressionIcons.php' => 'HearthWriteProgressionIcons.php',
            'HearthWriteProgressionRender.php' => 'HearthWriteProgressionRender.php',
            'HearthWriteReaderMilestones.php' => 'HearthWriteReaderMilestones.php',

            // ================================================================
            // 7. monetization
            // ================================================================
            'HearthWriteAdCampaigns.php' => 'HearthWriteAdCampaigns.php',
            'HearthWriteEmbers.php' => 'HearthWriteEmbers.php',
            'HearthWriteEscrowHeld.php' => 'HearthWriteEscrowHeld.php',
            'HearthWriteExternalAds.php' => 'HearthWriteExternalAds.php',
            'HearthWriteHearthCoin.php' => 'HearthWriteHearthCoin.php',
            'HearthWriteMarketplace.php' => 'HearthWriteMarketplace.php',
            'HearthWriteMonetizationFees.php' => 'HearthWriteMonetizationFees.php',
            'HearthWriteMonetizationLedger.php' => 'HearthWriteMonetizationLedger.php',
            'HearthWriteMonetizationScaffold.php' => 'HearthWriteMonetizationScaffold.php',
            'HearthWritePaymentWebhooks.php' => 'HearthWritePaymentWebhooks.php',
            'HearthWritePremium.php' => 'HearthWritePremium.php',
            'HearthWriteReaderAdsMock.php' => 'HearthWriteReaderAdsMock.php',
            'HearthWriteStoryAdsMock.php' => 'HearthWriteStoryAdsMock.php',
            'HearthWriteStripeCheckout.php' => 'HearthWriteStripeCheckout.php',
            'HearthWriteWallet.php' => 'HearthWriteWallet.php',
            'HearthWriteWisps.php' => 'HearthWriteWisps.php',

            // ================================================================
            // 8. content
            // ================================================================
            'HearthWriteArena.php' => 'HearthWriteArena.php',
            'HearthWriteArenaAdmin.php' => 'HearthWriteArenaAdmin.php',
            'HearthWriteArenaAjax.php' => 'HearthWriteArenaAjax.php',
            'HearthWriteArenaData.php' => 'HearthWriteArenaData.php',
            'HearthWriteArenaPanels.php' => 'HearthWriteArenaPanels.php',
            'HearthWriteArenaProgress.php' => 'HearthWriteArenaProgress.php',
            'HearthWriteArenaRender.php' => 'HearthWriteArenaRender.php',
            'HearthWriteCallingStanding.php' => 'HearthWriteCallingStanding.php',
            'HearthWriteCallingStore.php' => 'HearthWriteCallingStore.php',
            'HearthWriteGuidebook.php' => 'HearthWriteGuidebook.php',
            'HearthWriteGuidebookRender.php' => 'HearthWriteGuidebookRender.php',
            'HearthWriteGuidebookSeed.php' => 'HearthWriteGuidebookSeed.php',
            'HearthWriteGuidebookSeedBodies.php' => 'HearthWriteGuidebookSeedBodies.php',
            'HearthWriteGuidebookSeedDiscovery.php' => 'HearthWriteGuidebookSeedDiscovery.php',
            'HearthWriteHoldingPages.php' => 'HearthWriteHoldingPages.php',
            'HearthWriteLaunchPages.php' => 'HearthWriteLaunchPages.php',
            'HearthWriteLegal.php' => 'HearthWriteLegal.php',
            'HearthWriteQuestBoard.php' => 'HearthWriteQuestBoard.php',
            'HearthWriteQuestBoardDetail.php' => 'HearthWriteQuestBoardDetail.php',
            'HearthWriteQuestBoardMine.php' => 'HearthWriteQuestBoardMine.php',
            'HearthWriteQuestBoardOfficial.php' => 'HearthWriteQuestBoardOfficial.php',
            'HearthWriteQuestBoardPost.php' => 'HearthWriteQuestBoardPost.php',
            'HearthWriteQuestBoardRender.php' => 'HearthWriteQuestBoardRender.php',
        ];

        return $manifest;
    }
}

if (!function_exists('kchw_hw_resolve_php_path')) {
    /**
     * Resolve a HearthWrite PHP module filename (or relative path) through the manifest.
     *
     * @param string $file Module filename (e.g. 'HearthWriteSchema.php') or relative path under PHP/.
     * @return string Absolute path inside kadence-child/PHP/.
     */
    function kchw_hw_resolve_php_path(string $file): string {
        $normalized = ltrim(str_replace(['/', '\\'], '/', $file), '/');
        $manifest = kchw_hw_php_manifest();
        if (isset($manifest[$normalized])) {
            $rel = $manifest[$normalized];
        } else {
            $base = basename($normalized);
            if (!str_contains($normalized, '/') && isset($manifest[$base])) {
                $rel = $manifest[$base];
            } else {
                $rel = $normalized;
            }
        }
        $rel = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rel), DIRECTORY_SEPARATOR);
        return __DIR__ . DIRECTORY_SEPARATOR . $rel;
    }
}

return kchw_hw_php_manifest();
