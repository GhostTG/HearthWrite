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
            'HearthWriteAccountSafety.php' => 'core/HearthWriteAccountSafety.php',
            'HearthWriteAjaxRegistry.php' => 'core/HearthWriteAjaxRegistry.php',
            'HearthWriteAjaxRestBridge.php' => 'core/HearthWriteAjaxRestBridge.php',
            'HearthWriteAuth.php' => 'core/HearthWriteAuth.php',
            'HearthWriteAuthGoogle.php' => 'core/HearthWriteAuthGoogle.php',
            'HearthWriteBuildLock.php' => 'core/HearthWriteBuildLock.php',
            'HearthWriteCoreAggregates.php' => 'core/HearthWriteCoreAggregates.php',
            'HearthWriteCoreAjax.php' => 'core/HearthWriteCoreAjax.php',
            'HearthWriteCoreCustomLists.php' => 'core/HearthWriteCoreCustomLists.php',
            'HearthWriteCoreFoundation.php' => 'core/HearthWriteCoreFoundation.php',
            'HearthWriteCoreIntegrity.php' => 'core/HearthWriteCoreIntegrity.php',
            'HearthWriteCoreStorage.php' => 'core/HearthWriteCoreStorage.php',
            'HearthWriteCoreSystems.php' => 'core/HearthWriteCoreSystems.php',
            'HearthWriteDesignTokens.php' => 'core/HearthWriteDesignTokens.php',
            'HearthWriteEnqueue.php' => 'core/HearthWriteEnqueue.php',
            'HearthWriteFrontendAssets.php' => 'core/HearthWriteFrontendAssets.php',
            'HearthWriteGlobalNav.php' => 'core/HearthWriteGlobalNav.php',
            'HearthWriteHelpers.php' => 'core/HearthWriteHelpers.php',
            'HearthWriteIconsPack.php' => 'core/HearthWriteIconsPack.php',
            'HearthWriteInfraWpCli.php' => 'core/HearthWriteInfraWpCli.php',
            'HearthWriteInteractionModel.php' => 'core/HearthWriteInteractionModel.php',
            'HearthWriteMediaScreening.php' => 'core/HearthWriteMediaScreening.php',
            'HearthWriteModeration.php' => 'core/HearthWriteModeration.php',
            'HearthWriteModerationAdmin.php' => 'core/HearthWriteModerationAdmin.php',
            'HearthWriteObservability.php' => 'core/HearthWriteObservability.php',
            'HearthWritePostTypes.php' => 'core/HearthWritePostTypes.php',
            'HearthWritePublicBranding.php' => 'core/HearthWritePublicBranding.php',
            'HearthWritePublicShelves.php' => 'core/HearthWritePublicShelves.php',
            'HearthWriteRateLimit.php' => 'core/HearthWriteRateLimit.php',
            'HearthWriteReaderStores.php' => 'core/HearthWriteReaderStores.php',
            'HearthWriteSchema.php' => 'core/HearthWriteSchema.php',
            'HearthWriteSecurity.php' => 'core/HearthWriteSecurity.php',
            'HearthWriteSeoCanonicalRss.php' => 'core/HearthWriteSeoCanonicalRss.php',
            'HearthWriteSeoOgCache.php' => 'core/HearthWriteSeoOgCache.php',
            'HearthWriteSeoTitles.php' => 'core/HearthWriteSeoTitles.php',
            'HearthWriteSettings.php' => 'core/HearthWriteSettings.php',
            'HearthWriteSettingsProgression.php' => 'core/HearthWriteSettingsProgression.php',
            'HearthWriteStructuredData.php' => 'core/HearthWriteStructuredData.php',
            'HearthWriteStructuredDataBuilders.php' => 'core/HearthWriteStructuredDataBuilders.php',
            'HearthWriteUiTheme.php' => 'core/HearthWriteUiTheme.php',

            // ================================================================
            // 2. discovery
            // ================================================================
            'HearthWriteCollections.php' => 'discovery/HearthWriteCollections.php',
            'HearthWriteCollectionsH3.php' => 'discovery/HearthWriteCollectionsH3.php',
            'HearthWriteCollectionsReact.php' => 'discovery/HearthWriteCollectionsReact.php',
            'HearthWriteCollectionsSnapshot.php' => 'discovery/HearthWriteCollectionsSnapshot.php',
            'HearthWriteCoverPalette.php' => 'discovery/HearthWriteCoverPalette.php',
            'HearthWriteDiscoveryConstants.php' => 'discovery/HearthWriteDiscoveryConstants.php',
            'HearthWriteDiscoveryHelpers.php' => 'discovery/HearthWriteDiscoveryHelpers.php',
            'HearthWriteDiscoveryIngest.php' => 'discovery/HearthWriteDiscoveryIngest.php',
            'HearthWriteDiscoveryTaxonomy.php' => 'discovery/HearthWriteDiscoveryTaxonomy.php',
            'HearthWriteDiscoveryTaxonomyMaintenance.php' => 'discovery/HearthWriteDiscoveryTaxonomyMaintenance.php',
            'HearthWriteExplore.php' => 'discovery/HearthWriteExplore.php',
            'HearthWriteExploreAdmin.php' => 'discovery/HearthWriteExploreAdmin.php',
            'HearthWriteExploreCount.php' => 'discovery/HearthWriteExploreCount.php',
            'HearthWriteExploreQuery.php' => 'discovery/HearthWriteExploreQuery.php',
            'HearthWriteExploreReact.php' => 'discovery/HearthWriteExploreReact.php',
            'HearthWriteExploreRecipes.php' => 'discovery/HearthWriteExploreRecipes.php',
            'HearthWriteExploreSearch.php' => 'discovery/HearthWriteExploreSearch.php',
            'HearthWriteStoryRecs.php' => 'discovery/HearthWriteStoryRecs.php',
            'HearthWriteSeries.php' => 'discovery/HearthWriteSeries.php',
            'HearthWriteCoreads.php' => 'discovery/HearthWriteCoreads.php',
            'HearthWriteChapterDigest.php' => 'social/HearthWriteChapterDigest.php',
            'HearthWriteAdvanceChapters.php' => 'monetization/HearthWriteAdvanceChapters.php',
    'HearthWriteArcDownloads.php' => 'monetization/HearthWriteArcDownloads.php',
    'HearthWriteMembershipWidget.php' => 'monetization/HearthWriteMembershipWidget.php',
            'HearthWriteStubbedVolumes.php' => 'story-reader/HearthWriteStubbedVolumes.php',
            'HearthWriteCoverBuilder.php' => 'studio/HearthWriteCoverBuilder.php',
            'HearthWriteOfflinePwa.php' => 'story-reader/HearthWriteOfflinePwa.php',
            'HearthWriteExploreRest.php' => 'discovery/HearthWriteExploreRest.php',
            'HearthWriteFeaturePromo.php' => 'discovery/HearthWriteFeaturePromo.php',
            'HearthWriteHomeCardExtras.php' => 'discovery/HearthWriteHomeCardExtras.php',
            'HearthWriteHomeContentR14.php' => 'discovery/HearthWriteHomeContentR14.php',
            'HearthWriteHomeH3.php' => 'discovery/HearthWriteHomeH3.php',
            'HearthWriteHomeO3.php' => 'discovery/HearthWriteHomeO3.php',
            'HearthWriteHomePackBadges.php' => 'discovery/HearthWriteHomePackBadges.php',
            'HearthWriteHomeSnapshot.php' => 'discovery/HearthWriteHomeSnapshot.php',
            'HearthWriteHomeSpine.php' => 'discovery/HearthWriteHomeSpine.php',
            'HearthWriteHomepage.php' => 'discovery/HearthWriteHomepage.php',
            'HearthWriteHomepageData.php' => 'discovery/HearthWriteHomepageData.php',
            'HearthWriteHomepageHero.php' => 'discovery/HearthWriteHomepageHero.php',
            'HearthWriteHomepagePersonalization.php' => 'discovery/HearthWriteHomepagePersonalization.php',
            'HearthWriteHomepagePlaceholders.php' => 'discovery/HearthWriteHomepagePlaceholders.php',
            'HearthWriteHomepageReact.php' => 'discovery/HearthWriteHomepageReact.php',
            'HearthWriteHomepageReader.php' => 'discovery/HearthWriteHomepageReader.php',
            'HearthWriteMetricsEngine.php' => 'discovery/HearthWriteMetricsEngine.php',
            'HearthWriteRankingBenchmarks.php' => 'discovery/HearthWriteRankingBenchmarks.php',
            'HearthWriteRankings.php' => 'discovery/HearthWriteRankings.php',
            'HearthWriteSpines.php' => 'discovery/HearthWriteSpines.php',
            'HearthWriteStatsTaxonomy.php' => 'discovery/HearthWriteStatsTaxonomy.php',

            // ================================================================
            // 3. studio
            // ================================================================
            'HearthWriteAnalyticsDeepData.php' => 'studio/HearthWriteAnalyticsDeepData.php',
            'HearthWriteAnalyticsDeepRender.php' => 'studio/HearthWriteAnalyticsDeepRender.php',
            'HearthWriteAuthorDashboard.php' => 'studio/HearthWriteAuthorDashboard.php',
            'HearthWriteAuthorDashboardActionData.php' => 'studio/HearthWriteAuthorDashboardActionData.php',
            'HearthWriteAuthorDashboardAnalyticsCharts.php' => 'studio/HearthWriteAuthorDashboardAnalyticsCharts.php',
            'HearthWriteAuthorDashboardAnalyticsData.php' => 'studio/HearthWriteAuthorDashboardAnalyticsData.php',
            'HearthWriteAuthorDashboardAnalyticsFormatters.php' => 'studio/HearthWriteAuthorDashboardAnalyticsFormatters.php',
            'HearthWriteAuthorDashboardAnalyticsQueries.php' => 'studio/HearthWriteAuthorDashboardAnalyticsQueries.php',
            'HearthWriteAuthorDashboardAnalyticsRender.php' => 'studio/HearthWriteAuthorDashboardAnalyticsRender.php',
            'HearthWriteAuthorDashboardAnalyticsSeries.php' => 'studio/HearthWriteAuthorDashboardAnalyticsSeries.php',
            'HearthWriteAuthorDashboardArt.php' => 'studio/HearthWriteAuthorDashboardArt.php',
            'HearthWriteAuthorDashboardAssets.php' => 'studio/HearthWriteAuthorDashboardAssets.php',
            'HearthWriteAuthorDashboardAudienceData.php' => 'studio/HearthWriteAuthorDashboardAudienceData.php',
            'HearthWriteAuthorDashboardAudienceRender.php' => 'studio/HearthWriteAuthorDashboardAudienceRender.php',
            'HearthWriteAuthorDashboardChapters.php' => 'studio/HearthWriteAuthorDashboardChapters.php',
            'HearthWriteAuthorDashboardChaptersData.php' => 'studio/HearthWriteAuthorDashboardChaptersData.php',
            'HearthWriteAuthorDashboardChaptersRender.php' => 'studio/HearthWriteAuthorDashboardChaptersRender.php',
            'HearthWriteAuthorDashboardCommunity.php' => 'studio/HearthWriteAuthorDashboardCommunity.php',
            'HearthWriteAuthorDashboardCommunityRender.php' => 'studio/HearthWriteAuthorDashboardCommunityRender.php',
            'HearthWriteAuthorDashboardCreateStory.php' => 'studio/HearthWriteAuthorDashboardCreateStory.php',
            'HearthWriteAuthorDashboardCreateStoryData.php' => 'studio/HearthWriteAuthorDashboardCreateStoryData.php',
            'HearthWriteAuthorDashboardCreateStoryOnboardingRender.php' => 'studio/HearthWriteAuthorDashboardCreateStoryOnboardingRender.php',
            'HearthWriteAuthorDashboardCreateStoryRender.php' => 'studio/HearthWriteAuthorDashboardCreateStoryRender.php',
            'HearthWriteAuthorDashboardCreateStoryStepper.php' => 'studio/HearthWriteAuthorDashboardCreateStoryStepper.php',
            'HearthWriteAuthorDashboardCreateStoryValidation.php' => 'studio/HearthWriteAuthorDashboardCreateStoryValidation.php',
            'HearthWriteAuthorDashboardData.php' => 'studio/HearthWriteAuthorDashboardData.php',
            'HearthWriteAuthorDashboardDemoSeed.php' => 'studio/HearthWriteAuthorDashboardDemoSeed.php',
            'HearthWriteAuthorDashboardImportData.php' => 'studio/HearthWriteAuthorDashboardImportData.php',
            'HearthWriteAuthorDashboardImportValidation.php' => 'studio/HearthWriteAuthorDashboardImportValidation.php',
            'HearthWriteAuthorDashboardManage.php' => 'studio/HearthWriteAuthorDashboardManage.php',
            'HearthWriteAuthorDashboardMonetization.php' => 'studio/HearthWriteAuthorDashboardMonetization.php',
            'HearthWriteAuthorDashboardMonetizationRender.php' => 'studio/HearthWriteAuthorDashboardMonetizationRender.php',
    'HearthWriteStudioMembershipsRender.php' => 'studio/HearthWriteStudioMembershipsRender.php',
            'HearthWriteStudioPromotionsRender.php' => 'studio/HearthWriteStudioPromotionsRender.php',
            'HearthWriteCreatorLastMile.php' => 'studio/HearthWriteCreatorLastMile.php',
            'HearthWriteCreatorLastMileUi.php' => 'studio/HearthWriteCreatorLastMileUi.php',
            'HearthWriteAuthorDashboardOverviewData.php' => 'studio/HearthWriteAuthorDashboardOverviewData.php',
            'HearthWriteAuthorDashboardOverviewExtended.php' => 'studio/HearthWriteAuthorDashboardOverviewExtended.php',
            'HearthWriteAuthorDashboardOverviewRender.php' => 'studio/HearthWriteAuthorDashboardOverviewRender.php',
            'HearthWriteAuthorDashboardPanels.php' => 'studio/HearthWriteAuthorDashboardPanels.php',
            'HearthWriteAuthorDashboardReliability.php' => 'studio/HearthWriteAuthorDashboardReliability.php',
            'HearthWriteAuthorDashboardSettings.php' => 'studio/HearthWriteAuthorDashboardSettings.php',
            'HearthWriteAuthorWebhooks.php' => 'studio/HearthWriteAuthorWebhooks.php',
            'HearthWriteBetaCircles.php' => 'studio/HearthWriteBetaCircles.php',
            'HearthWriteBetaPreview.php' => 'studio/HearthWriteBetaPreview.php',
            'HearthWriteCollaborators.php' => 'studio/HearthWriteCollaborators.php',
            'HearthWriteShoutouts.php' => 'studio/HearthWriteShoutouts.php',
            'HearthWriteAuthorDashboardShellRender.php' => 'studio/HearthWriteAuthorDashboardShellRender.php',
            'HearthWriteAuthorDashboardStoriesCover.php' => 'studio/HearthWriteAuthorDashboardStoriesCover.php',
            'HearthWriteAuthorDashboardStoriesData.php' => 'studio/HearthWriteAuthorDashboardStoriesData.php',
            'HearthWriteAuthorDashboardStoriesRender.php' => 'studio/HearthWriteAuthorDashboardStoriesRender.php',
            'HearthWriteCreatorOnboarding.php' => 'studio/HearthWriteCreatorOnboarding.php',
            'HearthWriteImportAdapterRegistry.php' => 'import/HearthWriteImportAdapterRegistry.php',
            'HearthWriteImportParsers.php' => 'studio/HearthWriteImportParsers.php',
            'HearthWriteImportUrl.php' => 'studio/HearthWriteImportUrl.php',
            'HearthWriteStoryManager.php' => 'studio/HearthWriteStoryManager.php',
            'HearthWriteStoryManagerExport.php' => 'studio/HearthWriteStoryManagerExport.php',
            'HearthWriteStoryManagerIndexCategories.php' => 'studio/HearthWriteStoryManagerIndexCategories.php',
            'HearthWriteStoryManagerMaps.php' => 'studio/HearthWriteStoryManagerMaps.php',
            'HearthWriteStoryManagerMentions.php' => 'studio/HearthWriteStoryManagerMentions.php',
            'HearthWriteStoryManagerOutline.php' => 'studio/HearthWriteStoryManagerOutline.php',
            'HearthWriteStoryManagerSnapshots.php' => 'studio/HearthWriteStoryManagerSnapshots.php',
            'HearthWriteStoryManagerWorkspace.php' => 'studio/HearthWriteStoryManagerWorkspace.php',
            'HearthWriteStudioAlmanac.php' => 'studio/HearthWriteStudioAlmanac.php',
            'HearthWriteStudioOverviewPanels.php' => 'studio/HearthWriteStudioOverviewPanels.php',
            'HearthWriteStudioTopStories.php' => 'studio/HearthWriteStudioTopStories.php',

            // ================================================================
            // 4. story-reader
            // ================================================================
            'HearthWriteAntiPiracy.php' => 'story-reader/HearthWriteAntiPiracy.php',
            'HearthWriteChapterDiscussion.php' => 'story-reader/HearthWriteChapterDiscussion.php',
            'HearthWriteChapterReaderRender.php' => 'story-reader/HearthWriteChapterReaderRender.php',
            'HearthWriteEarlyReaders.php' => 'story-reader/HearthWriteEarlyReaders.php',
            'HearthWriteLibrary.php' => 'story-reader/HearthWriteLibrary.php',
            'HearthWriteLibraryReact.php' => 'story-reader/HearthWriteLibraryReact.php',
            'HearthWriteLibraryStats.php' => 'story-reader/HearthWriteLibraryStats.php',
            'HearthWriteProgress.php' => 'story-reader/HearthWriteProgress.php',
            'HearthWriteRatings.php' => 'story-reader/HearthWriteRatings.php',
            'HearthWriteReaderAtlas.php' => 'story-reader/HearthWriteReaderAtlas.php',
            'HearthWriteReaderAtlasMentions.php' => 'story-reader/HearthWriteReaderAtlasMentions.php',
            'HearthWriteReaderBookmarks.php' => 'story-reader/HearthWriteReaderBookmarks.php',
            'HearthWriteReaderChrome.php' => 'story-reader/HearthWriteReaderChrome.php',
            'HearthWriteReaderCodex.php' => 'story-reader/HearthWriteReaderCodex.php',
            'HearthWriteReaderOnboardingData.php' => 'story-reader/HearthWriteReaderOnboardingData.php',
            'HearthWriteReaderOnboardingRender.php' => 'story-reader/HearthWriteReaderOnboardingRender.php',
            'HearthWriteReaderPrefs.php' => 'story-reader/HearthWriteReaderPrefs.php',
            'HearthWriteReaderStatusAjax.php' => 'story-reader/HearthWriteReaderStatusAjax.php',
            'HearthWriteReviewStore.php' => 'story-reader/HearthWriteReviewStore.php',
            'HearthWriteStoryArt.php' => 'story-reader/HearthWriteStoryArt.php',
            'HearthWriteStoryClayCommunity.php' => 'story-reader/HearthWriteStoryClayCommunity.php',
            'HearthWriteStoryClayTabs.php' => 'story-reader/HearthWriteStoryClayTabs.php',
            'HearthWriteStoryHeroRender.php' => 'story-reader/HearthWriteStoryHeroRender.php',
            'HearthWriteStoryHeroShortcode.php' => 'story-reader/HearthWriteStoryHeroShortcode.php',
            'HearthWriteStoryRelated.php' => 'story-reader/HearthWriteStoryRelated.php',
            'HearthWriteStoryStructure.php' => 'story-reader/HearthWriteStoryStructure.php',
            'HearthWriteStoryTrust.php' => 'story-reader/HearthWriteStoryTrust.php',
            'HearthWriteTracking1.php' => 'story-reader/HearthWriteTracking1.php',
            'HearthWriteTrackingCleanup.php' => 'story-reader/HearthWriteTrackingCleanup.php',
            'HearthWriteTrackingDecay.php' => 'story-reader/HearthWriteTrackingDecay.php',

            // ================================================================
            // 5. social
            // ================================================================
            'HearthWriteCommunitiesBrowseData.php' => 'social/HearthWriteCommunitiesBrowseData.php',
            'HearthWriteCommunitiesExplore.php' => 'social/HearthWriteCommunitiesExplore.php',
            'HearthWriteCommunity.php' => 'social/HearthWriteCommunity.php',
            'HearthWriteCommunityAjax.php' => 'social/HearthWriteCommunityAjax.php',
            'HearthWriteCommunityRender.php' => 'social/HearthWriteCommunityRender.php',
            'HearthWriteCommunityReputation.php' => 'social/HearthWriteCommunityReputation.php',
            'HearthWriteMessages.php' => 'social/HearthWriteMessages.php',
            'HearthWriteNotifications.php' => 'social/HearthWriteNotifications.php',
            'HearthWriteNotificationsRender.php' => 'social/HearthWriteNotificationsRender.php',
            'HearthWriteSocialApi.php' => 'social/HearthWriteSocialApi.php',
            'HearthWriteSocialCommunities.php' => 'social/HearthWriteSocialCommunities.php',
            'HearthWriteSocialCore.php' => 'social/HearthWriteSocialCore.php',
            'HearthWriteSocialGraph.php' => 'social/HearthWriteSocialGraph.php',
            'HearthWriteSocialModeration.php' => 'social/HearthWriteSocialModeration.php',
            'HearthWriteSocialPermissions.php' => 'social/HearthWriteSocialPermissions.php',
            'HearthWriteSocialPosts.php' => 'social/HearthWriteSocialPosts.php',
            'HearthWriteSocialPromptsEvents.php' => 'social/HearthWriteSocialPromptsEvents.php',
            'HearthWriteSocialReact.php' => 'social/HearthWriteSocialReact.php',
            'HearthWriteSocialReadingClubs.php' => 'social/HearthWriteSocialReadingClubs.php',
            'HearthWriteSocialSchema.php' => 'social/HearthWriteSocialSchema.php',
            'HearthWriteSocialSprints.php' => 'social/HearthWriteSocialSprints.php',
            'HearthWriteSuggestions.php' => 'social/HearthWriteSuggestions.php',
            'HearthWriteSuggestionsApi.php' => 'social/HearthWriteSuggestionsApi.php',

            // ================================================================
            // 6. profile-rpg
            // ================================================================
            'HearthWriteAuthorMilestones.php' => 'profile-rpg/HearthWriteAuthorMilestones.php',
            'HearthWriteLdsStudies.php' => 'profile-rpg/HearthWriteLdsStudies.php',
            'HearthWriteCosmeticPacks.php' => 'profile-rpg/HearthWriteCosmeticPacks.php',
            'HearthWriteCosmetics.php' => 'profile-rpg/HearthWriteCosmetics.php',
    'HearthWriteAuthorCosmetics.php' => 'profile-rpg/HearthWriteAuthorCosmetics.php',
            'HearthWriteCosmeticsAjax.php' => 'profile-rpg/HearthWriteCosmeticsAjax.php',
            'HearthWriteCosmeticsEarn.php' => 'profile-rpg/HearthWriteCosmeticsEarn.php',
            'HearthWriteCosmeticsExtras.php' => 'profile-rpg/HearthWriteCosmeticsExtras.php',
            'HearthWriteCosmeticsLoadout.php' => 'profile-rpg/HearthWriteCosmeticsLoadout.php',
            'HearthWriteCosmeticsRender.php' => 'profile-rpg/HearthWriteCosmeticsRender.php',
            'HearthWriteProfile.php' => 'profile-rpg/HearthWriteProfile.php',
            'HearthWriteProfileActivity.php' => 'profile-rpg/HearthWriteProfileActivity.php',
            'HearthWriteProfileAjax.php' => 'profile-rpg/HearthWriteProfileAjax.php',
            'HearthWriteProfileAssets.php' => 'profile-rpg/HearthWriteProfileAssets.php',
            'HearthWriteProfileBanner.php' => 'profile-rpg/HearthWriteProfileBanner.php',
            'HearthWriteProfileClayExtras.php' => 'profile-rpg/HearthWriteProfileClayExtras.php',
            'HearthWriteProfileCommunity.php' => 'profile-rpg/HearthWriteProfileCommunity.php',
            'HearthWriteProfileGenreOnboarding.php' => 'profile-rpg/HearthWriteProfileGenreOnboarding.php',
            'HearthWriteProfileHearth.php' => 'profile-rpg/HearthWriteProfileHearth.php',
            'HearthWriteProfileHelpers.php' => 'profile-rpg/HearthWriteProfileHelpers.php',
            'HearthWriteProfileProgression.php' => 'profile-rpg/HearthWriteProfileProgression.php',
            'HearthWriteProfileRender.php' => 'profile-rpg/HearthWriteProfileRender.php',
            'HearthWriteProgression.php' => 'profile-rpg/HearthWriteProgression.php',
            'HearthWriteProgressionIcons.php' => 'profile-rpg/HearthWriteProgressionIcons.php',
            'HearthWriteProgressionRender.php' => 'profile-rpg/HearthWriteProgressionRender.php',
            'HearthWriteProgressionRuntime.php' => 'profile-rpg/HearthWriteProgressionRuntime.php',
            'HearthWriteReaderMilestones.php' => 'profile-rpg/HearthWriteReaderMilestones.php',
            'HearthWriteStreaks.php' => 'profile-rpg/HearthWriteStreaks.php',
            'HearthWriteStudioActivities.php' => 'profile-rpg/HearthWriteStudioActivities.php',

            // ================================================================
            // 7. monetization
            // ================================================================
            'HearthWriteAdCampaigns.php' => 'monetization/HearthWriteAdCampaigns.php',
            'HearthWriteAdCampaignsDelivery.php' => 'monetization/HearthWriteAdCampaignsDelivery.php',
            'HearthWriteAffiliates.php' => 'monetization/HearthWriteAffiliates.php',
            'HearthWriteEmbers.php' => 'monetization/HearthWriteEmbers.php',
            'HearthWriteEmbersExt.php' => 'monetization/HearthWriteEmbersExt.php',
            'HearthWriteEscrowHeld.php' => 'monetization/HearthWriteEscrowHeld.php',
            'HearthWriteExternalAds.php' => 'monetization/HearthWriteExternalAds.php',
    'HearthWriteChapterAdRevshare.php' => 'monetization/HearthWriteChapterAdRevshare.php',
            'HearthWriteAtlasPacks.php' => 'monetization/HearthWriteAtlasPacks.php',
            'HearthWriteHearthCoin.php' => 'monetization/HearthWriteHearthCoin.php',
            'HearthWriteMarketplace.php' => 'monetization/HearthWriteMarketplace.php',
            'HearthWriteMonetizationFees.php' => 'monetization/HearthWriteMonetizationFees.php',
            'HearthWriteMonetizationLedger.php' => 'monetization/HearthWriteMonetizationLedger.php',
            'HearthWriteMonetizationReconcile.php' => 'monetization/HearthWriteMonetizationReconcile.php',
            'HearthWriteMonetizationScaffold.php' => 'monetization/HearthWriteMonetizationScaffold.php',
            'HearthWritePaymentWebhooks.php' => 'monetization/HearthWritePaymentWebhooks.php',
            'HearthWritePremium.php' => 'monetization/HearthWritePremium.php',
            'HearthWritePremiumPerks.php' => 'monetization/HearthWritePremiumPerks.php',
            'HearthWriteFoundingCohort.php' => 'monetization/HearthWriteFoundingCohort.php',
            'HearthWriteReaderAdsMock.php' => 'monetization/HearthWriteReaderAdsMock.php',
            'HearthWriteStoryAdsMock.php' => 'monetization/HearthWriteStoryAdsMock.php',
            'HearthWriteStripeCheckout.php' => 'monetization/HearthWriteStripeCheckout.php',
            'HearthWriteStripeElements.php' => 'monetization/HearthWriteStripeElements.php',
    'HearthWriteStripeElementsCreator.php' => 'monetization/HearthWriteStripeElementsCreator.php',
            'HearthWriteWallet.php' => 'monetization/HearthWriteWallet.php',
            'HearthWriteWisps.php' => 'monetization/HearthWriteWisps.php',

            // ================================================================
            // 8. content
            // ================================================================
            'HearthWriteArena.php' => 'content/HearthWriteArena.php',
            'HearthWriteArenaAdmin.php' => 'content/HearthWriteArenaAdmin.php',
            'HearthWriteArenaAjax.php' => 'content/HearthWriteArenaAjax.php',
            'HearthWriteArenaData.php' => 'content/HearthWriteArenaData.php',
            'HearthWriteArenaPanels.php' => 'content/HearthWriteArenaPanels.php',
            'HearthWriteArenaPromote.php' => 'content/HearthWriteArenaPromote.php',
            'HearthWriteArenaProgress.php' => 'content/HearthWriteArenaProgress.php',
            'HearthWriteArenaRender.php' => 'content/HearthWriteArenaRender.php',
            'HearthWriteArenaRotation.php' => 'content/HearthWriteArenaRotation.php',
            'HearthWriteCallingStanding.php' => 'content/HearthWriteCallingStanding.php',
            'HearthWriteCallingStore.php' => 'content/HearthWriteCallingStore.php',
            'HearthWriteChangelog.php' => 'content/HearthWriteChangelog.php',
            'HearthWriteGuidebook.php' => 'content/HearthWriteGuidebook.php',
            'HearthWriteGuidebookRender.php' => 'content/HearthWriteGuidebookRender.php',
            'HearthWriteGuidebookSearch.php' => 'content/HearthWriteGuidebookSearch.php',
            'HearthWritePartnerPages.php' => 'content/HearthWritePartnerPages.php',
            'HearthWriteGuidebookSeed.php' => 'content/HearthWriteGuidebookSeed.php',
            'HearthWriteGuidebookSeedBodies.php' => 'content/HearthWriteGuidebookSeedBodies.php',
            'HearthWriteGuidebookSeedDiscovery.php' => 'content/HearthWriteGuidebookSeedDiscovery.php',
            'HearthWriteHoldingPages.php' => 'content/HearthWriteHoldingPages.php',
            'HearthWriteLaunchPages.php' => 'content/HearthWriteLaunchPages.php',
            'HearthWriteLegal.php' => 'content/HearthWriteLegal.php',
            'HearthWriteQuestBoard.php' => 'content/HearthWriteQuestBoard.php',
            'HearthWriteQuestBoardDetail.php' => 'content/HearthWriteQuestBoardDetail.php',
            'HearthWriteQuestBoardMine.php' => 'content/HearthWriteQuestBoardMine.php',
            'HearthWriteQuestBoardOfficial.php' => 'content/HearthWriteQuestBoardOfficial.php',
            'HearthWriteQuestBoardPost.php' => 'content/HearthWriteQuestBoardPost.php',
            'HearthWriteQuestBoardRender.php' => 'content/HearthWriteQuestBoardRender.php',
            'HearthWriteStoryHeroParts.php' => 'story-reader/HearthWriteStoryHeroParts.php',
            'HearthWriteProfileRenderSections.php' => 'profile-rpg/HearthWriteProfileRenderSections.php',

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
