import { useState } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import { ExploreFiltersModal } from "./ExploreFiltersModal";
import { ExplorePhoneShelves, type ExplorePhoneShelf } from "./ExplorePhoneShelves";
import { ExploreToolbar } from "./ExploreToolbar";
import {
  DEFAULT_EXPLORE_QUERY,
  type ExploreItem,
  type ExploreLane,
  type ExploreQueryState,
} from "../../types/explore";
import type { CardDTO } from "../../types/card";
import "./explore-app.css";

/**
 * Phone shelf browse (P-DISCOVER). CSS phone rules apply at viewport ≤720.
 * Proof widths: 375, 390, and 430 — same composition, wider peek at 430.
 * Covers here are Storybook fixtures, not the localhost preview-fill catalog.
 */

const meta = {
  title: "Sections/Explore/PhoneShelves",
  component: ExplorePhoneShelves,
  parameters: {
    layout: "fullscreen",
  },
} satisfies Meta<typeof ExplorePhoneShelves>;

export default meta;
type Story = StoryObj<typeof meta>;

function fixtureCover(from: string, to: string): string {
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="320" height="480" viewBox="0 0 320 480"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${from}"/><stop offset="1" stop-color="${to}"/></linearGradient></defs><rect width="320" height="480" fill="url(#g)"/><rect x="16" y="16" width="288" height="448" fill="none" stroke="#ead6c2" stroke-width="3" opacity=".4"/></svg>`;
  return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg)}`;
}

function storyItem(
  id: number,
  title: string,
  author: string,
  genre: string,
  from: string,
  to: string,
): ExploreItem {
  const card: CardDTO = {
    id,
    title,
    url: `#story-${id}`,
    cover: fixtureCover(from, to),
    author,
    genre,
    rating: 4.6,
    readers: 120,
    views: 800,
    excerpt: "",
  };
  return {
    id,
    title,
    url: card.url,
    rating_weighted: card.rating,
    readers: card.readers,
    views: card.views,
    chapter_count: 8,
    follow_count: 3,
    reader_status: "none",
    is_want_to_read: 0,
    sort_context: "momentum",
    rank: id,
    card,
  };
}

const FIXTURES: ExploreItem[] = [
  storyItem(101, "Lantern Debt", "I. Morrow", "Fantasy", "#1c1916", "#c45a22"),
  storyItem(102, "Salt and Second Season", "N. Pell", "Drama", "#243028", "#8d6a45"),
  storyItem(103, "The Quiet Forge", "A. Voss", "Romance", "#2a211c", "#a5683d"),
  storyItem(104, "Mile Markers", "S. Quinn", "Adventure", "#161412", "#d7c4b0"),
];

function rotate(items: ExploreItem[], by: number): ExploreItem[] {
  return items.slice(by).concat(items.slice(0, by));
}

function shelf(lane: ExploreLane, items: ExploreItem[]): ExplorePhoneShelf {
  return { lane, items, loading: false, error: false };
}

const WITH_COVERS: ExplorePhoneShelf[] = [
  shelf({ sort: "momentum", label: "Trending" }, rotate(FIXTURES, 0)),
  shelf({ sort: "popularity", label: "Popular" }, rotate(FIXTURES, 1)),
  shelf({ sort: "bingeability", label: "Bingeable" }, rotate(FIXTURES, 2)),
];

const EMPTY_TRENDING: ExplorePhoneShelf[] = [
  shelf({ sort: "momentum", label: "Trending" }, []),
  shelf({ sort: "popularity", label: "Popular" }, rotate(FIXTURES, 1)),
  shelf({ sort: "bingeability", label: "Bingeable" }, rotate(FIXTURES, 2)),
];

function PhoneBrowse({
  width,
  shelves,
}: {
  width: number;
  shelves: ExplorePhoneShelf[];
}) {
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [query, setQuery] = useState<ExploreQueryState>({ ...DEFAULT_EXPLORE_QUERY });
  const [searchValue, setSearchValue] = useState("");
  return (
    <div
      className="hw-explore-app"
      style={{ width: "100%", maxWidth: width, margin: "0 auto", minHeight: "100vh" }}
    >
      <ExploreToolbar
        query={query}
        searchValue={searchValue}
        schema={null}
        filterCount={0}
        filtersOpen={filtersOpen}
        hideLanes
        onSearchChange={setSearchValue}
        onSearchSubmit={() => setQuery((q) => ({ ...q, search: searchValue }))}
        onLaneChange={(lane) => setQuery((q) => ({ ...q, lane, sortBy: lane }))}
        onCatalogSortChange={(sort) => setQuery((q) => ({ ...q, sortBy: sort || q.lane }))}
        onSortDirChange={(sortDir) => setQuery((q) => ({ ...q, sortDir }))}
        onPerPageChange={(perPage) => setQuery((q) => ({ ...q, perPage }))}
        onOpenFilters={() => setFiltersOpen(true)}
        onClearAll={() => {
          setSearchValue("");
          setQuery({ ...DEFAULT_EXPLORE_QUERY });
          setFiltersOpen(false);
        }}
      />
      <ExplorePhoneShelves shelves={shelves} onSeeAll={() => undefined} onReset={() => undefined} />
      <ExploreFiltersModal
        open={filtersOpen}
        draft={query}
        schema={null}
        onClose={() => setFiltersOpen(false)}
        onChange={setQuery}
        onApply={() => setFiltersOpen(false)}
        onReset={() => {
          setQuery({ ...DEFAULT_EXPLORE_QUERY });
          setFiltersOpen(false);
        }}
      />
    </div>
  );
}

export const At375: Story = {
  args: { shelves: WITH_COVERS },
  parameters: { viewport: { width: 375, height: 812 } },
  render: () => <PhoneBrowse width={375} shelves={WITH_COVERS} />,
};

export const At390: Story = {
  args: { shelves: WITH_COVERS },
  parameters: { viewport: { width: 390, height: 844 } },
  render: () => <PhoneBrowse width={390} shelves={WITH_COVERS} />,
};

/** Same ≤720 composition. 430 only shows a little more of the next cover. */
export const At430: Story = {
  args: { shelves: WITH_COVERS },
  parameters: { viewport: { width: 430, height: 932 } },
  render: () => <PhoneBrowse width={430} shelves={WITH_COVERS} />,
};

export const EmptyTrending: Story = {
  args: { shelves: EMPTY_TRENDING },
  parameters: { viewport: { width: 390, height: 844 } },
  render: () => <PhoneBrowse width={390} shelves={EMPTY_TRENDING} />,
};
