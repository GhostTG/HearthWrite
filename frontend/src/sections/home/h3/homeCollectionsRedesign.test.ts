import { createElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { beforeAll, describe, expect, it } from "vitest";
import { BrowseByGenre, ContinueReadingRow, TrendingShowcase } from "./HomeH3";
import { CollectionsTrending } from "../../collections/h3/CollectionsTrending";
import { GenreSpotlightH3 } from "../../collections/h3/CollectionsH3";
import type { H3ContinueItem, H3Genre, H3Story } from "./h3data";
import type { CardDTO } from "../../../types/card";
import type { CollectionsH3HeroBoard, CollectionsH3Payload } from "../../../types/collections";

beforeAll(() => {
  if (typeof globalThis.window === "undefined") {
    (globalThis as unknown as { window: Record<string, unknown> }).window = {};
  }
});

function makeCard(id: number, overrides: Partial<CardDTO> = {}): CardDTO {
  return {
    id,
    title: `Story ${id}`,
    author: `Author ${id}`,
    url: `/story/story-${id}/`,
    cover: "",
    genre: "Fantasy",
    excerpt: `Excerpt for story ${id}.`,
    rating: 4.7,
    views: 4200,
    readers: 900,
    chapters: 18,
    ...overrides,
  };
}

function makeH3Story(id: number, genre = "Fantasy", slug = "fantasy"): H3Story {
  return {
    id,
    title: `Story ${id}`,
    author: `Author ${id}`,
    author_id: id,
    url: `/story/story-${id}/`,
    cover: "",
    genre,
    genres: [{ slug, name: genre }],
    excerpt: `Excerpt for story ${id}.`,
    readers: 900,
    views: 4200,
    views_7d: 320,
    rating: 4.7,
    chapters: 18,
    words: 24000,
    published_ts: 1700000000,
    slug: `story-${id}`,
    spine: null,
    cloth: ["var(--surface)", "var(--ink)"],
  };
}

describe("Home & Collections locked redesign", () => {
  it("ContinueReadingRow renders only when reader has 2+ stories read", () => {
    const one: H3ContinueItem[] = [
      {
        id: 1,
        title: "The Secret Garden",
        author: "Frances Hodgson Burnett",
        cover: "",
        url: "/story/secret-garden/",
        read_url: "/story/secret-garden/ch-2/",
        chapter: "Chapter II",
        pct: 14,
        left: "12 min left",
        has_new: true,
      },
    ];
    expect(renderToStaticMarkup(createElement(ContinueReadingRow, { items: [], libraryUrl: "/library/" }))).toBe("");
    expect(renderToStaticMarkup(createElement(ContinueReadingRow, { items: one, libraryUrl: "/library/" }))).toBe("");

    const two: H3ContinueItem[] = [
      ...one,
      {
        id: 2,
        title: "Treasure Island",
        author: "Robert Louis Stevenson",
        cover: "",
        url: "/story/treasure-island/",
        read_url: "/story/treasure-island/ch-5/",
        chapter: "Chapter V",
        pct: 48,
        left: "24 min left",
      },
    ];
    const html = renderToStaticMarkup(createElement(ContinueReadingRow, { items: two, libraryUrl: "/library/" }));
    expect(html).toContain("Continue reading");
    expect(html).toContain("Your library");
    expect(html).toContain("The Secret Garden");
    expect(html).toContain("Treasure Island");
    expect(html).toContain("14%");
    expect(html).toContain("New");
  });

  it("BrowseByGenre renders serif tabs + Explore <Genre> and omits All genres CTA", () => {
    const stories: Record<string, H3Story> = {
      "1": makeH3Story(1, "Fantasy", "fantasy"),
      "2": makeH3Story(2, "Fantasy", "fantasy"),
      "3": makeH3Story(3, "Mystery", "mystery"),
    };
    const genres: H3Genre[] = [
      { slug: "fantasy", name: "Fantasy", views: 500, stories: 14, url: "/genre/fantasy/", top: 1, flats: [2], ids: [1, 2] },
      { slug: "mystery", name: "Mystery", views: 200, stories: 9, url: "/genre/mystery/", top: 3, flats: [], ids: [3] },
    ];
    const html = renderToStaticMarkup(createElement(BrowseByGenre, { genres, stories }));
    expect(html).toContain("Browse by genre");
    expect(html).toContain("Explore Fantasy");
    expect(html).not.toContain("All genres");
    expect(html).toContain("Story 1");
    expect(html).toContain("Story 2");
  });

  it("TrendingShowcase renders crown No. 1 lockup and ranks 2-5 on shared plank", () => {
    const items = [1, 2, 3, 4, 5].map((id) => makeCard(id));
    const html = renderToStaticMarkup(
      createElement(TrendingShowcase, {
        title: "Trending",
        href: "/collections/trending/",
        items,
        ranked: true,
      }),
    );
    expect(html).toContain("No. 1");
    expect(html).toContain("Start reading");
    expect(html).toContain("Story 1");
    expect(html).toContain("Story 5");
  });

  it("CollectionsTrending renders switchable sidebar defaulting to Popular and #1-#7 stage", () => {
    const boards: CollectionsH3HeroBoard[] = [
      {
        id: "popular",
        title: "Popular",
        href: "/collections/most-popular/",
        count: 12,
        stories: [1, 2, 3, 4, 5, 6, 7].map((id) => makeCard(id)),
      },
      {
        id: "strongest_fans",
        title: "Strongest Fans",
        href: "/collections/strongest-fans/",
        count: 10,
        stat_kind: "fandom_score",
        stories: [8, 9].map((id) => makeCard(id)),
      },
    ];
    const html = renderToStaticMarkup(createElement(CollectionsTrending, { boards }));
    expect(html).toContain("Collections");
    expect(html).toContain("Popular");
    expect(html).toContain("Strongest Fans");
    expect(html).toContain("See all Popular");
    expect(html).toContain("No. 1");
    expect(html).toContain("Story 7");
  });

  it("GenreSpotlightH3 renders Spotlight 04 with Open story right-aligned and no Read/Follow buttons", () => {
    const payload: CollectionsH3Payload = {
      layout: "9c",
      trending: [],
      sections: [],
      genre_spotlight: {
        active_genre: "mystery",
        genres: [
          {
            slug: "mystery",
            label: "Mystery",
            blurb: "Whodunits and locked rooms.",
            browse_url: "/genre/mystery/",
            stories: [10, 11, 12, 13, 14].map((id) => makeCard(id, { genre: "Mystery" })),
            stats: { readers: 1200, growth_7d: 45, avg_rating: 4.6, chapters_7d: 12 },
          },
        ],
      },
    };
    const html = renderToStaticMarkup(createElement(GenreSpotlightH3, { payload }));
    expect(html).toContain("Genre spotlight");
    expect(html).toContain("Spotlight");
    expect(html).toContain("Open story");
    expect(html).toContain("All Mystery");
    expect(html).not.toContain("Start reading");
    expect(html).not.toContain(">Follow<");
  });
});
