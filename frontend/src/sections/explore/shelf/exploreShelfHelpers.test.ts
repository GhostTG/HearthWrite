import { describe, expect, it } from "vitest";
import colorFixtures from "../../../tokens/palettes/colorFixtures.json";
import type { CardDTO } from "../../../types/card";
import type { ExploreItem } from "../../../types/explore";
import {
  FALLBACK_LANES,
  FALLBACK_SORTS,
  LIGHTS,
  bookCardFromItem,
  capCardFromItem,
  pageWindow,
  plain,
} from "./exploreShelfHelpers";

function makeCard(overrides: Partial<CardDTO> = {}): CardDTO {
  return {
    id: 1,
    title: "Ashes of the Lantern",
    url: "/stories/ashes-of-the-lantern/",
    cover: "/covers/ashes.jpg",
    author: "T. Vale",
    genre: "Fantasy",
    rating: 4.7,
    readers: 320,
    views: 15400,
    excerpt: "A lantern keeper bargains with winter.",
    chapters: 28,
    ...overrides,
  };
}

function makeItem(overrides: Partial<ExploreItem> = {}): ExploreItem {
  return {
    id: 42,
    title: "Ashes of the Lantern",
    url: "/stories/ashes-of-the-lantern/",
    rating_weighted: 4.5,
    readers: 210,
    views: 9800,
    chapter_count: 19,
    follow_count: 140,
    reader_status: "",
    is_want_to_read: 0,
    sort_context: "momentum",
    rank: 1,
    card: makeCard({ id: 999 }),
    ...overrides,
  };
}

describe("exploreShelfHelpers constants", () => {
  it("defines non-empty fallback lanes, sorts, and spotlight offsets", () => {
    expect(FALLBACK_LANES.map((lane) => lane.sort)).toEqual([
      "momentum",
      "popularity",
      "bingeability",
      "hidden_gem",
      "new",
    ]);
    expect(FALLBACK_SORTS).toContain("recently_updated");
    expect(FALLBACK_SORTS).toContain("word_count");
    expect(LIGHTS).toEqual(["18%", "72%", "38%"]);
  });
});

describe("capCardFromItem", () => {
  it("prefers card stats while anchoring id to the explore item", () => {
    const card = capCardFromItem(makeItem());
    expect(card.id).toBe(42);
    expect(card.rating).toBe(4.7);
    expect(card.views).toBe(15400);
    expect(card.chapters).toBe(28);
    expect(card.readers).toBe(320);
    expect(card.author).toBe("T. Vale");
  });

  it("falls back to item metrics when card is absent or has zeroed stats", () => {
    const withoutCard = capCardFromItem(
      makeItem({ card: undefined as unknown as CardDTO }),
    );
    expect(withoutCard).toMatchObject({
      id: 42,
      title: "Ashes of the Lantern",
      url: "/stories/ashes-of-the-lantern/",
      cover: "",
      author: "",
      genre: "",
      rating: 4.5,
      views: 9800,
      chapters: 19,
      readers: 210,
    });

    const zeroedCard = capCardFromItem(
      makeItem({
        card: makeCard({ rating: 0, views: 0, chapters: 0, readers: 0 }),
      }),
    );
    expect(zeroedCard.rating).toBe(4.5);
    expect(zeroedCard.views).toBe(9800);
    expect(zeroedCard.chapters).toBe(19);
    expect(zeroedCard.readers).toBe(210);
  });

  it("rounds fractional counts and clamps negative or NaN values to zero", () => {
    const item = makeItem({
      rating_weighted: Number.NaN,
      views: -50,
      chapter_count: 12.6,
      readers: -3,
      card: makeCard({
        rating: Number.NaN,
        views: -10,
        chapters: 0,
        readers: 4.4,
      }),
    });
    const card = capCardFromItem(item);
    expect(card.rating).toBe(0);
    expect(card.views).toBe(0);
    expect(card.chapters).toBe(13);
    expect(card.readers).toBe(4);
  });
});

describe("bookCardFromItem", () => {
  it("preserves cloth palette tuple when present on item.card", () => {
    const cloth: [string, string] = [colorFixtures.exploreCloth[0], colorFixtures.exploreCloth[1]];
    const card = bookCardFromItem(makeItem({ card: makeCard({ cloth }) }));
    expect(card.cloth).toEqual(cloth);
    expect(card.id).toBe(42);
  });

  it("omits cloth when absent from item.card", () => {
    const card = bookCardFromItem(makeItem({ card: makeCard() }));
    expect("cloth" in card).toBe(false);
  });
});

describe("pageWindow", () => {
  it("returns every page without gaps when total is 7 or fewer", () => {
    expect(pageWindow(1, 0)).toEqual([]);
    expect(pageWindow(1, 1)).toEqual([1]);
    expect(pageWindow(3, 5)).toEqual([1, 2, 3, 4, 5]);
    expect(pageWindow(4, 7)).toEqual([1, 2, 3, 4, 5, 6, 7]);
  });

  it("places a trailing gap near the start of a long range", () => {
    expect(pageWindow(1, 10)).toEqual([1, 2, "gap", 10]);
    expect(pageWindow(2, 10)).toEqual([1, 2, 3, "gap", 10]);
    expect(pageWindow(3, 10)).toEqual([1, 2, 3, 4, "gap", 10]);
  });

  it("places gaps on both sides in the middle of a long range", () => {
    expect(pageWindow(4, 10)).toEqual([1, "gap", 3, 4, 5, "gap", 10]);
    expect(pageWindow(5, 10)).toEqual([1, "gap", 4, 5, 6, "gap", 10]);
  });

  it("places a leading gap near the end of a long range", () => {
    expect(pageWindow(8, 10)).toEqual([1, "gap", 7, 8, 9, 10]);
    expect(pageWindow(9, 10)).toEqual([1, "gap", 8, 9, 10]);
    expect(pageWindow(10, 10)).toEqual([1, "gap", 9, 10]);
  });
});

describe("plain", () => {
  const numericEntity = (code: string) => `&#${code};`;

  it("returns empty or entity-free strings untouched", () => {
    expect(plain("")).toBe("");
    expect(plain("No entities here")).toBe("No entities here");
  });

  it("decodes WordPress typographic quote and dash entities", () => {
    expect(plain(`It${numericEntity("8217")}s a ${numericEntity("8220")}test${numericEntity("8221")} ${numericEntity("8212")} really ${numericEntity("8211")} &lsquo;ok&rsquo;`)).toBe(
      "It\u2019s a \u201ctest\u201d \u2014 really \u2013 \u2018ok\u2019",
    );
    expect(plain(`${numericEntity("x2018")}hex${numericEntity("x2019")} &ldquo;named&rdquo; ${numericEntity("x201C")}upper${numericEntity("x201D")}`)).toBe(
      "\u2018hex\u2019 \u201cnamed\u201d \u201cupper\u201d",
    );
    expect(plain("A &ndash; B &mdash; C")).toBe("A \u2013 B \u2014 C");
  });

  it("decodes ampersand, quote, and apostrophe entities while leaving unknown ones alone", () => {
    expect(plain(`Sword ${numericEntity("038")} Shield &amp; &quot;Fire&quot; ${numericEntity("039")}n&apos; &unknown;`)).toBe(
      "Sword & Shield & \"Fire\" 'n' &unknown;",
    );
  });
});
