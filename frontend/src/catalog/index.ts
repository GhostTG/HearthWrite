import type { TypeVariant } from "../tokens/tokens";

export const TOKEN_GROUPS = [
  {
    id: "color",
    label: "Color / canvas",
    file: "frontend/src/tokens/color.css",
  },
  {
    id: "typography",
    label: "Typography",
    file: "frontend/src/tokens/typography.css",
  },
  {
    id: "space",
    label: "Space",
    file: "frontend/src/tokens/space.css",
  },
  {
    id: "radius",
    label: "Radius",
    file: "frontend/src/tokens/radius.css",
  },
  {
    id: "shadow",
    label: "Shadow",
    file: "frontend/src/tokens/shadow.css",
  },
  {
    id: "motion",
    label: "Motion",
    file: "frontend/src/tokens/motion.css",
  },
  {
    id: "layout",
    label: "Layout / stage",
    file: "frontend/src/tokens/layout.css",
  },
] as const;

export const COMPONENTS = [
  { id: "Text", kind: "primitive", path: "frontend/src/primitives/Text.tsx" },
  { id: "Button", kind: "primitive", path: "frontend/src/primitives/Button.tsx" },
  { id: "IconButton", kind: "primitive", path: "frontend/src/primitives/IconButton.tsx" },
  { id: "Chip", kind: "primitive", path: "frontend/src/primitives/Chip.tsx" },
  { id: "Segmented", kind: "primitive", path: "frontend/src/primitives/Segmented.tsx" },
  { id: "Surface", kind: "primitive", path: "frontend/src/primitives/Surface.tsx" },
  { id: "Stack", kind: "primitive", path: "frontend/src/primitives/Stack.tsx" },
  { id: "Cluster", kind: "primitive", path: "frontend/src/primitives/Cluster.tsx" },
  { id: "Icon", kind: "primitive", path: "frontend/src/primitives/Icon.tsx" },
  { id: "Stage", kind: "primitive", path: "frontend/src/primitives/Stage.tsx" },
  { id: "SectionHead", kind: "primitive", path: "frontend/src/primitives/SectionHead.tsx" },
  { id: "DiscoveryGrid", kind: "primitive", path: "frontend/src/primitives/DiscoveryGrid.tsx" },
  { id: "Skeleton", kind: "primitive", path: "frontend/src/primitives/Skeleton.tsx" },
  { id: "StoryCard", kind: "composite", path: "frontend/src/components/StoryCard.tsx" },
  { id: "PromoCard", kind: "composite", path: "frontend/src/components/PromoCard.tsx" },
  { id: "Rail", kind: "composite", path: "frontend/src/components/Rail.tsx" },
  { id: "HeroSlide", kind: "composite", path: "frontend/src/components/HeroSlide.tsx" },
  { id: "CinematicHeroSlide", kind: "composite", path: "frontend/src/components/CinematicHeroSlide.tsx" },
  { id: "GenreChip", kind: "composite", path: "frontend/src/components/GenreChip.tsx" },
  { id: "GenreIcon", kind: "composite", path: "frontend/src/components/GenreIcon.tsx" },
  { id: "GenreDiscoveryChip", kind: "composite", path: "frontend/src/components/GenreDiscoveryChip.tsx" },
  { id: "PromptBand", kind: "composite", path: "frontend/src/components/PromptBand.tsx" },
  { id: "ContinueCard", kind: "composite", path: "frontend/src/components/ContinueCard.tsx" },
  { id: "BookshelfRow", kind: "composite", path: "frontend/src/components/BookshelfRow.tsx" },
  { id: "StoryBook", kind: "composite", path: "frontend/src/components/StoryBook.tsx" },
  { id: "BookSpine", kind: "visual", path: "frontend/src/visual/BookSpine.tsx" },
  { id: "RoomDefs", kind: "visual", path: "frontend/src/visual/room/RoomDefs.tsx" },
  { id: "ShelfScene", kind: "visual", path: "frontend/src/visual/ShelfScene.tsx" },
  { id: "FeaturedStoryStackCard", kind: "composite", path: "frontend/src/components/FeaturedStoryStackCard.tsx" },
  { id: "RankListRow", kind: "composite", path: "frontend/src/components/RankListRow.tsx" },
  { id: "SocialPost", kind: "composite", path: "frontend/src/components/SocialPost.tsx" },
  { id: "Pane", kind: "shared", path: "frontend/src/shared/h3/Pane.tsx" },
  { id: "Inspector", kind: "shared", path: "frontend/src/shared/h3/Inspector.tsx" },
  { id: "TreeRow", kind: "shared", path: "frontend/src/shared/h3/TreeRow.tsx" },
  { id: "Popover", kind: "shared", path: "frontend/src/shared/h3/Popover.tsx" },
  { id: "CommandPalette", kind: "shared", path: "frontend/src/shared/h3/CommandPalette.tsx" },
  { id: "FieldSet", kind: "shared", path: "frontend/src/shared/h3/FieldSet.tsx" },
  { id: "CanvasSurface", kind: "shared", path: "frontend/src/shared/h3/CanvasSurface.tsx" },
] as const;

export const HOME_SECTIONS = [
  { id: "home.hero", jsonKey: "hero_slides", component: "FeaturedPosterHero" },
  { id: "home.discovery", jsonKey: "genres", component: "GenrePosterRow" },
  { id: "home.streak", jsonKey: "reading_ritual", component: "ReadingStreakSection" },
  { id: "home.continue", jsonKey: "continue_items", component: "ContinueSection" },
  { id: "home.latest", jsonKey: "latest", component: "LatestUpdates" },
  { id: "home.prompt", jsonKey: "prompt", component: "WeeklyPromptPanel" },
  { id: "home.spine_shelf", jsonKey: "spine (GET hw/v1/home/spine)", component: "StorySpineShelf" },
] as const;

/** Shipped hub: H3 9c (`CollectionsH3.tsx`). Legacy carousel sections removed from registry (Phase 1). */
export const COLLECTIONS_SECTIONS = [
  { id: "collections.h3.trending", jsonKey: "h3.trending", component: "CollectionsTrending" },
  { id: "collections.h3.rails", jsonKey: "h3.sections", component: "RailSection" },
  { id: "collections.h3.leaders", jsonKey: "h3.sections", component: "LeadersRow" },
  { id: "collections.h3.genre", jsonKey: "h3.genre_spotlight", component: "GenreSpotlightH3" },
] as const;

export const EXPLORE_SECTIONS = [
  { id: "explore.shelf", jsonKey: "items", component: "ExploreShelf" },
  { id: "explore.filters", jsonKey: "filters", component: "ExploreFilterPanel" },
] as const;

export const SOCIAL_SECTIONS = [
  { id: "communities.discovery", jsonKey: "communities", component: "CommunitiesApp" },
  { id: "communities.room", jsonKey: "community", component: "CommunitiesApp" },
  { id: "feed.stream", jsonKey: "items", component: "FeedApp" },
  { id: "messages.hub", jsonKey: "threads", component: "MessagesApp" },
  { id: "notifications.hub", jsonKey: "items", component: "NotificationsApp" },
] as const;

export const LIBRARY_SECTIONS = [
  { id: "library.continue", jsonKey: "continue_items", component: "LibraryApp" },
  { id: "library.shelves", jsonKey: "shelves", component: "LibraryApp" },
  { id: "library.history", jsonKey: "history", component: "LibraryApp" },
  { id: "library.lists", jsonKey: "lists", component: "LibraryApp" },
] as const;

export const LATER_SECTIONS = [
  { id: "story.hero", jsonKey: "story", wave: 4 },
  { id: "reader.stream", jsonKey: "chapter", wave: 5 },
] as const;

export const DTOS = [
  "CardDTO",
  "HeroSlideDTO",
  "CinematicHeroSlideDTO",
  "PromptDTO",
  "GenreTileDTO",
  "ContinueDTO",
  "ReadingRitualDTO",
  "HomePayload",
  "PromoCardDTO",
  "CollectionsPayload",
  "RankedCardDTO",
  "ExploreStoriesPayload",
  "ExploreFiltersSchema",
  "CommunityDTO",
  "PostDTO",
  "CommunitiesDiscoveryPayload",
  "CommunityRoomPayload",
  "FeedPayload",
  "MessagesPayload",
  "NotificationsPayload",
  "LibraryPayload",
  "LibraryShelfDTO",
  "LibraryListDTO",
] as const;

export type HomeSectionId = (typeof HOME_SECTIONS)[number]["id"];
export type CollectionsSectionId = (typeof COLLECTIONS_SECTIONS)[number]["id"];
export type ExploreSectionId = (typeof EXPLORE_SECTIONS)[number]["id"];
export type SocialSectionId = (typeof SOCIAL_SECTIONS)[number]["id"];
export type LibrarySectionId = (typeof LIBRARY_SECTIONS)[number]["id"];

export type { TypeVariant };

