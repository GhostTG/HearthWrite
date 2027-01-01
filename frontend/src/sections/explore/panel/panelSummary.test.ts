import { describe, expect, it } from "vitest";
import {
  DEFAULT_EXPLORE_QUERY,
  type ExploreFiltersSchema,
  type ExploreQueryState,
} from "../../../types/explore";
import { CONTENT_FLAG } from "../exploreFilterPanelHelpers";
import { computePanelSummary } from "./panelSummary";

function makeDraft(overrides: Partial<ExploreQueryState> = {}): ExploreQueryState {
  return {
    ...DEFAULT_EXPLORE_QUERY,
    genres: [],
    excludedGenres: [],
    status: [],
    storyCategories: [],
    lengths: [],
    tags: {},
    excludedTags: {},
    ...overrides,
  };
}

const SAMPLE_SCHEMA: ExploreFiltersSchema = {
  core_filters: [],
  discovery_filters: [],
  advanced_filters: [],
  sort_options: ["momentum", "word_count"],
  simple_sort_options: ["momentum"],
  sort_labels: {
    momentum: "Trending",
    word_count: "Word Count",
  },
  genre_terms: [
    { slug: "fantasy", name: "Fantasy" },
    { slug: "sci-fi", name: "Sci-Fi" },
  ],
  status_terms: [
    { slug: "ongoing", name: "Ongoing" },
    { slug: "completed", name: "Completed" },
  ],
  story_category_terms: [{ slug: "serial", name: "Web Serial" }],
  tag_categories: {},
};

describe("computePanelSummary", () => {
  it("returns clean defaults for an unfiltered draft", () => {
    const result = computePanelSummary(makeDraft(), null, null, false);

    expect(result.genreSummary).toBe("Any");
    expect(result.statusSummary).toBe("Any");
    expect(result.tagSummary).toBe("Any");
    expect(result.lengthSummary).toBe("Any");
    expect(result.sortSummary).toBe("momentum");
    expect(result.flagOut).toBe(0);
    expect(result.activeCount).toBe(0);
    expect(result.failed).toBe(false);
    expect(result.countNum).toBeNull();
    expect(result.showLabel).toBe("Show stories");
    expect(result.railItems).toEqual([
      { key: "genre", label: "Genre & Status", count: 0 },
      { key: "tags", label: "Tags & Warnings", count: 0 },
      { key: "length", label: "Length & Maturity", count: 0 },
      { key: "rating", label: "Rating & Activity", count: 0 },
      { key: "sort", label: "Sort Order", value: "momentum" },
    ]);
  });

  it("summarizes included/excluded genres, status names, and genre section counts", () => {
    const draft = makeDraft({
      genres: ["fantasy", "sci-fi"],
      excludedGenres: ["horror"],
      genreMatchMode: "all",
      status: ["ongoing", "on_hiatus"],
      storyCategories: ["serial"],
      shortStory: true,
    });
    const result = computePanelSummary(draft, SAMPLE_SCHEMA, 12, false);

    expect(result.genreSummary).toBe("2 in · 1 out");
    expect(result.statusSummary).toBe("Ongoing, on hiatus");
    expect(result.railItems.find((item) => item.key === "genre")?.count).toBe(7);
    // 2 genres + 1 excluded + 2 status + 1 category + 1 shortStory + 1 genreMatchMode("all" with >1 genre)
    expect(result.activeCount).toBe(8);
  });

  it("does not count genreMatchMode='all' in activeCount when fewer than two genres are selected", () => {
    const oneGenre = computePanelSummary(
      makeDraft({ genres: ["fantasy"], genreMatchMode: "all" }),
      SAMPLE_SCHEMA,
      null,
      false,
    );
    expect(oneGenre.genreSummary).toBe("1 in");
    expect(oneGenre.activeCount).toBe(1);

    const onlyExcluded = computePanelSummary(
      makeDraft({ excludedGenres: ["romance"], genreMatchMode: "all" }),
      SAMPLE_SCHEMA,
      null,
      false,
    );
    expect(onlyExcluded.genreSummary).toBe("1 out");
    expect(onlyExcluded.activeCount).toBe(1);
  });

  it("separates content_flag warnings from regular tag summaries while counting them in tagsSectionCount", () => {
    const draft = makeDraft({
      tags: {
        trope: ["found-family", "time-loop"],
        [CONTENT_FLAG]: ["gore"],
      },
      excludedTags: {
        tone: ["grimdark"],
        [CONTENT_FLAG]: ["spiders", "heights"],
      },
      tagMatchMode: "all",
    });
    const result = computePanelSummary(draft, SAMPLE_SCHEMA, 4, false);

    expect(result.tagSummary).toBe("2 in · 1 out");
    expect(result.flagOut).toBe(2);
    // tagIn(2) + tagOut(1) + flagOut(2)
    expect(result.railItems.find((item) => item.key === "tags")?.count).toBe(5);
    // tagInCount(3) + excludedTags total(3) + tagMatchMode("all" with tagInCount > 0)
    expect(result.activeCount).toBe(7);
  });

  it("formats preset lengths and custom word ranges without double-counting", () => {
    const preset = computePanelSummary(
      makeDraft({
        lengths: ["short", "long"],
        lengthMin: 10000,
        lengthMax: 50000,
        contentRatings: ["teen"],
        languages: ["english", "french"],
      }),
      SAMPLE_SCHEMA,
      null,
      false,
    );
    expect(preset.lengthSummary).toBe("Short, Long");
    expect(preset.railItems.find((item) => item.key === "length")?.count).toBe(5);
    expect(preset.activeCount).toBe(5);

    const minOnly = computePanelSummary(
      makeDraft({ lengthMin: 15000 }),
      SAMPLE_SCHEMA,
      null,
      false,
    );
    expect(minOnly.lengthSummary).toBe("15k–any");
    expect(minOnly.activeCount).toBe(1);

    const maxOnly = computePanelSummary(
      makeDraft({ lengthMax: 500 }),
      SAMPLE_SCHEMA,
      null,
      false,
    );
    expect(maxOnly.lengthSummary).toBe("0–500");
    expect(maxOnly.activeCount).toBe(1);

    const bounded = computePanelSummary(
      makeDraft({ lengthMin: 25000, lengthMax: 120000 }),
      SAMPLE_SCHEMA,
      null,
      false,
    );
    expect(bounded.lengthSummary).toBe("25k–120k");
    expect(bounded.railItems.find((item) => item.key === "length")?.count).toBe(1);
    expect(bounded.activeCount).toBe(1);
  });

  it("computes rating/activity counts and resolves sort label fallbacks", () => {
    const draft = makeDraft({
      ratingMin: 4,
      updatesMin: 2,
      updatedWithin: "month",
      sortBy: "word_count",
    });
    const result = computePanelSummary(draft, SAMPLE_SCHEMA, 3, false);

    expect(result.sortSummary).toBe("Word Count");
    expect(result.railItems.find((item) => item.key === "rating")?.count).toBe(3);
    expect(result.railItems.find((item) => item.key === "sort")?.value).toBe("Word Count");
    expect(result.activeCount).toBe(3);

    const emptySort = computePanelSummary(makeDraft({ sortBy: "" }), SAMPLE_SCHEMA, null, false);
    expect(emptySort.sortSummary).toBe("Any");
  });

  it("derives showLabel and failed state across all match count branches", () => {
    const failed = computePanelSummary(makeDraft(), SAMPLE_SCHEMA, null, true);
    expect(failed.failed).toBe(true);
    expect(failed.showLabel).toBe("Show results");

    const staleCount = computePanelSummary(makeDraft(), SAMPLE_SCHEMA, 5, true);
    expect(staleCount.failed).toBe(false);
    expect(staleCount.showLabel).toBe("Show 5 stories");

    const zero = computePanelSummary(makeDraft(), SAMPLE_SCHEMA, 0, false);
    expect(zero.showLabel).toBe("No stories match");

    const singular = computePanelSummary(makeDraft(), SAMPLE_SCHEMA, 1, false);
    expect(singular.showLabel).toBe("Show 1 story");

    const many = computePanelSummary(makeDraft(), SAMPLE_SCHEMA, 1234, false);
    expect(many.showLabel).toBe(`Show ${(1234).toLocaleString()} stories`);
  });

  it("counts ai_disclosure under rating section without inflating tag summaries", () => {
    const draft = makeDraft({
      tags: { ai_disclosure: ["human_verified"] },
      tagMatchMode: "all",
    });
    const result = computePanelSummary(draft, SAMPLE_SCHEMA, 9, false);

    expect(result.tagSummary).toBe("Any");
    expect(result.railItems.find((item) => item.key === "tags")?.count).toBe(0);
    expect(result.railItems.find((item) => item.key === "rating")?.count).toBe(1);
    expect(result.activeCount).toBe(1);
  });
});
