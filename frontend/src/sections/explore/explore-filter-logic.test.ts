import { afterEach, describe, expect, it, vi } from "vitest";
import { activeChips } from "./room/exploreRoomLabels";
import {
  buildExploreStoriesParams,
  normalizeExploreSort,
  placeTagSlugsInCategories,
  readExploreQueryFromUrl,
  syncExploreQueryToUrl,
} from "../../islands/explore/fetchExplore";
import {
  DEFAULT_EXPLORE_QUERY,
  type ExploreFiltersSchema,
  type ExploreQueryState,
} from "../../types/explore";

const schema: ExploreFiltersSchema = {
  core_filters: [],
  discovery_filters: [],
  advanced_filters: [],
  sort_options: [],
  simple_sort_options: [],
  sort_labels: {},
  genre_terms: [{ slug: "fantasy", name: "Fantasy" }, { slug: "romance", name: "Romance" }],
  status_terms: [],
  story_category_terms: [],
  tag_categories: {
    trope: [{ slug: "found-family", name: "Found Family" }],
    content_flag: [{ slug: "violence", name: "Violence" }],
  },
};

describe("Explore filter logic", () => {
  afterEach(() => vi.unstubAllGlobals());

  it("builds removable chips for included and excluded filters", () => {
    const query: ExploreQueryState = {
      ...DEFAULT_EXPLORE_QUERY,
      genres: ["fantasy"],
      excludedGenres: ["romance"],
      tags: { trope: ["found-family"] },
      excludedTags: { content_flag: ["violence"] },
      lengthMin: 10_000,
      lengthMax: 90_000,
      ratingMin: 4,
      contentRatings: ["teen"],
    };

    const chips = activeChips(query, schema);
    expect(chips.map(({ key, label, out }) => [key, label, out])).toEqual([
      ["g-fantasy", "Fantasy", undefined],
      ["xg-romance", "Romance", true],
      ["t-trope-found-family", "Found Family", undefined],
      ["xt-content_flag-violence", "Violence", true],
      ["lr", "10k–90k words", undefined],
      ["r", "★ 4+", undefined],
      ["m-teen", "Teen 13+", undefined],
    ]);

    const afterRemoval = chips.find(({ key }) => key === "xt-content_flag-violence")!.remove(query);
    expect(afterRemoval.excludedTags).toEqual({ content_flag: [] });
    expect(query.excludedTags).toEqual({ content_flag: ["violence"] });
  });

  it("serializes active filters while presets take precedence over custom word bounds", () => {
    const query: ExploreQueryState = {
      ...DEFAULT_EXPLORE_QUERY,
      search: "  found family  ",
      sortBy: "title",
      sortDir: "asc",
      lane: "momentum",
      genres: ["fantasy", "romance"],
      excludedGenres: ["horror"],
      genreMatchMode: "all",
      lengths: ["short"],
      lengthMin: 10_000,
      lengthMax: 90_000,
      tags: { trope: ["found-family"] },
      excludedTags: { content_flag: ["violence"] },
      tagMatchMode: "all",
      contentRatings: ["teen"],
      languages: ["english"],
      updatedWithin: "month",
    };

    const params = buildExploreStoriesParams(query);
    expect(params.get("search")).toBe("found family");
    expect(params.get("sort_dir")).toBe("asc");
    expect(params.get("genre")).toBe("fantasy,romance");
    expect(params.get("genre_match_mode")).toBe("all");
    expect(params.get("exclude_genre")).toBe("horror");
    expect(params.get("length")).toBe("short");
    expect(params.has("length_words_min")).toBe(false);
    expect(params.has("length_words_max")).toBe(false);
    expect(params.get("trope")).toBe("found-family");
    expect(params.get("exclude_content_flag")).toBe("violence");
    expect(params.get("tag_match_mode")).toBe("all");
    expect(params.get("content_rating")).toBe("teen");
    expect(params.get("language")).toBe("english");
    expect(params.get("updated_within")).toBe("month");
  });

  it("normalizes legacy sort links and places tag names in their categories", () => {
    expect(normalizeExploreSort("title_za")).toEqual({ sortBy: "title", sortDir: "desc" });
    expect(normalizeExploreSort("title_za", "asc")).toEqual({ sortBy: "title", sortDir: "asc" });
    expect(placeTagSlugsInCategories(["FOUND FAMILY", "found-family", "unknown"], schema))
      .toEqual({ trope: ["found-family", "unknown"] });
  });

  it("reads URL filters and syncs changes while preserving unrelated parameters", () => {
    const replaceState = vi.fn();
    vi.stubGlobal("window", {
      location: {
        search: "?sort_by=title-za&genre=fantasy,romance&content_rating=teen",
        href: "https://example.test/explore/?other=1&genre=old#results",
      },
      history: { replaceState },
    });

    expect(readExploreQueryFromUrl("momentum")).toMatchObject({
      sortBy: "title",
      sortDir: "desc",
      lane: "momentum",
      genres: ["fantasy", "romance"],
      contentRatings: ["teen"],
    });
    syncExploreQueryToUrl({
      ...DEFAULT_EXPLORE_QUERY,
      genres: ["fantasy"],
      tags: { trope: ["found-family"] },
    });
    expect(replaceState).toHaveBeenCalledWith(
      {},
      "",
      "/explore/?other=1&genre=fantasy&sort_by=momentum&lane=momentum&tag=found-family#results",
    );
  });
});
