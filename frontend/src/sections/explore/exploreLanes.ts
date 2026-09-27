import {
  isExploreCatalogSort,
} from "../../islands/explore/fetchExplore";
import {
  DEFAULT_EXPLORE_QUERY,
  type ExploreFiltersSchema,
  type ExploreItem,
  type ExploreLane,
  type ExploreQueryState,
  type ExploreStoriesPayload,
} from "../../types/explore";

export const EXPLORE_FALLBACK_LANES: ExploreLane[] = [
  { sort: "momentum", label: "Trending" },
  { sort: "popularity", label: "Popular" },
  { sort: "bingeability", label: "Bingeable" },
  { sort: "hidden_gem", label: "Hidden Gems" },
  { sort: "new", label: "New & Noteworthy" },
];

/** Phone shelf browse shows this many labeled rails (P-DISCOVER). */
export const EXPLORE_PHONE_SHELF_COUNT = 3;

/** Covers per shelf. Real rows only — preview fill is not applied to these requests. */
export const EXPLORE_PHONE_SHELF_PAGE_SIZE = 8;

export function resolveExploreLanes(
  schema: ExploreFiltersSchema | null,
  payload?: ExploreStoriesPayload | null,
): ExploreLane[] {
  if (schema?.suggested_lanes?.length) return schema.suggested_lanes;
  if (payload?.suggested_lanes?.length) return payload.suggested_lanes;
  if (schema?.simple_sort_options?.length) {
    return schema.simple_sort_options.map((sort) => ({
      sort,
      label: schema.sort_labels?.[sort] || sort,
    }));
  }
  return EXPLORE_FALLBACK_LANES;
}

export function phoneShelfLanes(lanes: ExploreLane[]): ExploreLane[] {
  const seen = new Set<string>();
  const out: ExploreLane[] = [];
  for (const lane of lanes) {
    const sort = (lane.sort || "").trim();
    if (!sort || seen.has(sort)) continue;
    seen.add(sort);
    out.push({ sort, label: lane.label || sort });
    if (out.length >= EXPLORE_PHONE_SHELF_COUNT) break;
  }
  return out;
}

export function exploreShelfQuery(lane: ExploreLane): ExploreQueryState {
  return {
    ...DEFAULT_EXPLORE_QUERY,
    search: "",
    lane: lane.sort,
    sortBy: lane.sort,
    sortDir: "desc",
    page: 1,
    perPage: EXPLORE_PHONE_SHELF_PAGE_SIZE,
  };
}

/** Real catalog rows. Drops localhost preview-fill dummies (negative ids / is_dummy). */
export function isRealExploreItem(item: ExploreItem): boolean {
  return item.id > 0 && item.card?.is_dummy !== true;
}

/**
 * Deep links that should open the one-column list instead of shelf browse.
 * A bare default ranking (`sort_by` equal to the page default) stays on shelves.
 */
export function exploreLandingWantsList(defaultSort: string, search = ""): boolean {
  if (typeof window === "undefined" && !search) return false;
  const params = new URLSearchParams(search || (typeof window !== "undefined" ? window.location.search : ""));
  if ((params.get("search") || "").trim()) return true;
  if ((params.get("genre") || "").trim()) return true;
  if ((params.get("tag") || "").trim()) return true;
  const sort = (params.get("sort_by") || "").replace(/-/g, "_");
  if (!sort) return false;
  if (isExploreCatalogSort(sort)) return true;
  return sort !== defaultSort;
}
