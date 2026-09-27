import type { Meta, StoryObj } from "@storybook/react-vite";
import type { ReactNode } from "react";
import { ExploreApp, type ExploreFixture } from "./ExploreApp";
import type { WpExploreBootstrap } from "../../islands/explore/bootstrap";
import type { ExploreItem } from "../../types/explore";
import type { CardDTO } from "../../types/card";

const boot: WpExploreBootstrap = {
  restStories: "/wp-json/hw/v1/explore/stories",
  restFilters: "/wp-json/hw/v1/explore/filters",
  restUrl: "/wp-json/",
  ajaxUrl: "/wp-admin/admin-ajax.php",
  nonce: "storybook",
  defaultSort: "momentum",
  loggedIn: 1,
};

function bookCover(from: string, to: string): string {
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="240" height="360" viewBox="0 0 240 360"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${from}"/><stop offset="1" stop-color="${to}"/></linearGradient></defs><rect width="240" height="360" fill="url(#g)"/><rect x="16" y="16" width="208" height="328" rx="10" fill="none" stroke="#f3e6d8" stroke-width="2" opacity=".45"/><path d="M118 28v304" stroke="#f3e6d8" stroke-width="3" opacity=".35"/></svg>`;
  return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg)}`;
}

function storyCard(partial: CardDTO): CardDTO {
  return partial;
}

function item(rank: number, card: CardDTO): ExploreItem {
  return {
    id: card.id,
    title: card.title,
    url: card.url,
    rating_weighted: card.rating,
    readers: card.readers,
    views: card.views,
    chapter_count: 12,
    follow_count: 40,
    reader_status: "none",
    is_want_to_read: 0,
    sort_context: "momentum",
    rank,
    card,
  };
}

const cards: CardDTO[] = [
  storyCard({
    id: 101,
    title: "The Story Of Life",
    url: "/story/the-story-of-life/",
    cover: bookCover("#8d2a2a", "#5c1618"),
    author: "admin",
    genre: "Comedy",
    genres: ["Comedy", "Slice of life"],
    tags: ["Cozy", "Found family"],
    rating: 4,
    readers: 220,
    views: 1800,
    recommend_percent: 86,
    excerpt:
      "A neighborhood comedy about borrowed umbrellas, late dinners, and the year everyone finally told the truth at the table.",
  }),
  storyCard({
    id: 102,
    title: "Vivaria First Fiction!",
    url: "/story/vivaria-first-fiction/",
    cover: bookCover("#9a3030", "#6a1c1c"),
    author: "admin",
    genre: "Action",
    genres: ["Action", "Adventure"],
    tags: ["Heist", "Fast"],
    rating: 4,
    readers: 180,
    views: 1400,
    recommend_percent: 79,
    excerpt: "The first job goes right up until the glasshouse locks itself and the crew has to leave through the orchids.",
  }),
  storyCard({
    id: 103,
    title: "Vivaria Second Story!",
    url: "/story/vivaria-second-story/",
    cover: bookCover("#7c2428", "#3e1214"),
    author: "admin",
    genre: "Fantasy",
    genres: ["Fantasy"],
    tags: ["Garden", "Mythic"],
    rating: 4.2,
    readers: 96,
    views: 880,
    recommend_percent: 91,
    excerpt: "A second season in the living archive, where every new plot sprouts thorns and the librarian keeps the only map.",
  }),
  storyCard({
    id: 104,
    title: "September Ember Probe",
    url: "/story/september-ember-probe/",
    cover: bookCover("#a33b2e", "#4a2218"),
    author: "admin",
    genre: "Action",
    genres: ["Action", "Sci-Fi"],
    tags: ["Orbital", "Tense"],
    rating: 3.8,
    readers: 64,
    views: 540,
    recommend_percent: 74,
    excerpt: "A short probe into a cooling station finds the ember still lit, and a crew that was not supposed to still be aboard.",
  }),
];

const fixture: ExploreFixture = {
  schema: {
    core_filters: [],
    discovery_filters: [],
    advanced_filters: [],
    sort_options: ["momentum", "popularity", "title"],
    simple_sort_options: ["momentum", "popularity", "bingeability", "hidden_gem"],
    catalog_sort_options: ["title", "word_count", "recently_updated"],
    sort_labels: {
      momentum: "Trending",
      popularity: "Popular",
      bingeability: "Bingeable",
      hidden_gem: "Hidden Gems",
      title: "Title",
      word_count: "Word count",
      recently_updated: "Recently updated",
    },
    suggested_lanes: [
      { sort: "momentum", label: "Trending" },
      { sort: "popularity", label: "Popular" },
      { sort: "bingeability", label: "Bingeable" },
      { sort: "hidden_gem", label: "Hidden Gems" },
    ],
    genre_terms: [],
    status_terms: [],
    story_category_terms: [],
    tag_categories: {},
  },
  payload: {
    items: cards.map((card, index) => item(index + 1, card)),
    promos: [],
    promo_rules: { every: 6, offset: 2, max: 0, section: "explore" },
    pagination: { page: 1, per_page: 24, total: 4, total_pages: 1 },
    suggested_lanes: [
      { sort: "momentum", label: "Trending" },
      { sort: "popularity", label: "Popular" },
      { sort: "bingeability", label: "Bingeable" },
      { sort: "hidden_gem", label: "Hidden Gems" },
    ],
  },
  lists: [
    { id: "list_3", label: "Weekend reads", active: false, count: 4 },
    { id: "list_8", label: "Comfort", active: true, count: 2 },
    { id: "list_12", label: "Later", active: false, count: 1 },
  ],
};

function PhoneFrame({ children }: { children: ReactNode }) {
  return (
    <div
      style={{
        width: "100%",
        maxWidth: 390,
        minHeight: "100vh",
        margin: "0 auto",
        background: "#f7f3ed",
        ["--hw-global-nav-h" as string]: "0px",
      }}
    >
      {children}
    </div>
  );
}

const meta = {
  title: "Sections/Explore/ExploreApp",
  component: ExploreApp,
  parameters: {
    layout: "fullscreen",
    viewport: { defaultViewport: "390x844" },
  },
} satisfies Meta<typeof ExploreApp>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {
  args: { boot: { ...boot, loggedIn: 0, nonce: "" } },
};

export const Phone: Story = {
  args: { boot, fixture, forcePhone: true },
  decorators: [
    (Story) => (
      <PhoneFrame>
        <Story />
      </PhoneFrame>
    ),
  ],
};

export const PhonePreview: Story = {
  args: { boot, fixture, forcePhone: true, initialPreviewId: 101 },
  decorators: Phone.decorators,
};

export const PhoneListMenu: Story = {
  args: { boot, fixture, forcePhone: true, initialMenuId: 101 },
  decorators: Phone.decorators,
};
