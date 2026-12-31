import type { ExploreFiltersSchema, ExploreQueryState } from "../../../types/explore";
import {
  AI_DISCLOSURE_TAG_KEY,
  LENGTH_OPTIONS,
  compactWords,
  getAiDisclosureFilter,
  termName,
} from "../exploreLabels";
import { CONTENT_FLAG } from "../exploreFilterPanelHelpers";
import type { RailSection } from "./RailIcon";

export type RailItem = { key: RailSection; label: string; count?: number; value?: string };

/** Pure derivation of every count / summary string the panel chrome shows. */
export function computePanelSummary(
  draft: ExploreQueryState,
  schema: ExploreFiltersSchema | null,
  matchCount: number | null,
  matchFailed: boolean,
) {
  const genreIn = draft.genres.length;
  const genreOut = draft.excludedGenres.length;
  const genreSummary =
    genreIn || genreOut
      ? [genreIn ? `${genreIn} in` : "", genreOut ? `${genreOut} out` : ""].filter(Boolean).join(" · ")
      : "Any";

  const statusSummary = draft.status.length
    ? draft.status.map((slug) => termName(schema?.status_terms, slug)).join(", ")
    : "Any";

  const aiDisclosureActive = getAiDisclosureFilter(draft) !== "all";
  const tagIn =
    Object.entries(draft.tags).reduce(
      (n, [cat, list]) => (cat === AI_DISCLOSURE_TAG_KEY ? n : n + list.length),
      0,
    ) - (draft.tags[CONTENT_FLAG]?.length ?? 0);
  const tagOut =
    Object.values(draft.excludedTags).reduce((n, list) => n + list.length, 0) -
    (draft.excludedTags[CONTENT_FLAG]?.length ?? 0);
  const tagSummary =
    tagIn || tagOut
      ? [tagIn ? `${tagIn} in` : "", tagOut ? `${tagOut} out` : ""].filter(Boolean).join(" · ")
      : "Any";

  const flagOut = draft.excludedTags[CONTENT_FLAG]?.length ?? 0;
  const lengthSummary = draft.lengths.length
    ? draft.lengths.map((key) => LENGTH_OPTIONS.find((opt) => opt.key === key)?.chip || key).join(", ")
    : (draft.lengthMin ?? 0) > 0 || (draft.lengthMax ?? 0) > 0
      ? `${draft.lengthMin ? compactWords(draft.lengthMin) : "0"}–${draft.lengthMax ? compactWords(draft.lengthMax) : "any"}`
      : "Any";

  const sortLabels = schema?.sort_labels ?? {};
  const sortSummary = sortLabels[draft.sortBy] || draft.sortBy || "Any";
  const genreInCount = draft.genres.length;
  const tagInCount = Object.entries(draft.tags).reduce(
    (sum, [cat, list]) => (cat === AI_DISCLOSURE_TAG_KEY ? sum : sum + list.length),
    0,
  );
  const lengthActive =
    draft.lengths.length +
    (!draft.lengths.length && ((draft.lengthMin ?? 0) > 0 || (draft.lengthMax ?? 0) > 0) ? 1 : 0);

  const genreSectionCount =
    genreInCount +
    draft.excludedGenres.length +
    draft.status.length +
    draft.storyCategories.length +
    (draft.shortStory ? 1 : 0);
  const tagsSectionCount = tagIn + tagOut + flagOut;
  const lengthSectionCount =
    lengthActive + (draft.contentRatings?.length ?? 0) + (draft.languages?.length ?? 0);
  const ratingSectionCount =
    (draft.ratingMin > 0 ? 1 : 0) +
    (draft.updatesMin > 0 ? 1 : 0) +
    (draft.updatedWithin ? 1 : 0) +
    (aiDisclosureActive ? 1 : 0) +
    (draft.hideLibrary?.length ?? 0);

  const activeCount =
    genreInCount +
    draft.excludedGenres.length +
    draft.status.length +
    draft.storyCategories.length +
    draft.lengths.length +
    (draft.ratingMin > 0 ? 1 : 0) +
    (draft.updatesMin > 0 ? 1 : 0) +
    (draft.shortStory ? 1 : 0) +
    tagInCount +
    Object.values(draft.excludedTags).reduce((sum, list) => sum + list.length, 0) +
    (draft.genreMatchMode === "all" && genreInCount > 1 ? 1 : 0) +
    (draft.tagMatchMode === "all" && tagInCount > 0 ? 1 : 0) +
    (draft.contentRatings?.length ?? 0) +
    (draft.languages?.length ?? 0) +
    (draft.updatedWithin ? 1 : 0) +
    (aiDisclosureActive ? 1 : 0) +
    (draft.hideLibrary?.length ?? 0) +
    (!draft.lengths.length && ((draft.lengthMin ?? 0) > 0 || (draft.lengthMax ?? 0) > 0) ? 1 : 0);

  const failed = matchFailed && matchCount == null;
  const countNum = matchCount;
  const showLabel = failed
    ? "Show results"
    : countNum == null
      ? "Show stories"
      : countNum === 0
        ? "No stories match"
        : `Show ${countNum.toLocaleString()} ${countNum === 1 ? "story" : "stories"}`;

  const railItems: RailItem[] = [
    { key: "genre", label: "Genre & Status", count: genreSectionCount },
    { key: "tags", label: "Tags & Warnings", count: tagsSectionCount },
    { key: "length", label: "Length & Maturity", count: lengthSectionCount },
    { key: "rating", label: "Rating & Activity", count: ratingSectionCount },
    { key: "sort", label: "Sort Order", value: sortSummary },
  ];

  return {
    genreSummary,
    statusSummary,
    tagSummary,
    lengthSummary,
    sortSummary,
    flagOut,
    activeCount,
    failed,
    countNum,
    showLabel,
    railItems,
  };
}
