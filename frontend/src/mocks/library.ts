import type { CardDTO } from "../types/card";
import type { LibraryPayload } from "../types/library";
import { MOCK_HOME } from "./home";

const card = (
  id: number,
  title: string,
  genre: string,
  extras: Partial<CardDTO> = {},
): CardDTO => ({
  id,
  title,
  url: `#story-${id}`,
  cover: "",
  author: "Emberwright",
  genre,
  rating: 4.5,
  readers: 900 + id,
  views: 4000 + id * 8,
  excerpt: "A hearth-lit serial kept on a private shelf.",
  genres: [genre],
  tags: ["Library"],
  recommend_percent: 84,
  ...extras,
});

const reading = [
  card(11, "Emberlight Archive", "Fantasy", {
    author: "Liora Venn",
    genres: ["Fantasy", "Adventure"],
    last_chapter: "Chapter 12",
  }),
  card(21, "Rain on Quiet Street", "Drama", {
    author: "Mara Ellison",
    genres: ["Drama", "Slice of Life"],
    last_chapter: "Chapter 5",
  }),
  card(12, "Harbor Lanterns", "Mystery", {
    author: "Cedric Holt",
    genres: ["Mystery"],
    last_chapter: "Chapter 8",
  }),
];
const want = [
  card(22, "Olive Window", "Romance", { author: "Sable Quinn", genres: ["Romance"] }),
  card(32, "Glass Orchard", "Fantasy", { author: "Ivy Marsh", genres: ["Fantasy"] }),
];
const finished = [
  card(13, "Night Market Lanterns", "Mystery", {
    author: "Cedric Holt",
    genres: ["Mystery"],
    last_chapter: "Chapter 19",
  }),
];
const hold = [card(14, "Glass Rain", "Sci-Fi", { author: "Nova Keel", genres: ["Sci-Fi"] })];
const dropped = [
  card(41, "Ashroad Chronicle", "Fantasy", {
    author: "Bram Sol",
    genres: ["Fantasy"],
    last_chapter: "Chapter 3",
  }),
];

export const MOCK_LIBRARY: LibraryPayload = {
  continue_items: MOCK_HOME.continue_items ?? [],
  shelves: [
    { id: "currently_reading", title: "Reading", stories: reading },
    { id: "want_to_read", title: "Want to read", stories: want },
    { id: "completed", title: "Finished", stories: finished },
    { id: "on_hold", title: "On hold", stories: hold },
    { id: "dropped", title: "Dropped", stories: dropped },
  ],
  history: [...reading, ...finished, card(31, "Winter Keep", "Fantasy", { author: "Ash Vale" })],
  lists: [
    {
      id: "list_1",
      title: "Rainy-day rereads",
      stories: [want[0], finished[0]],
    },
    {
      id: "list_2",
      title: "Quiet finds",
      stories: [],
    },
  ],
  explore_url: "/explore/",
  flags: {
    react_enabled: true,
    generated_at: "2026-09-04T00:00:00Z",
    logged_in: true,
  },
};

export const MOCK_LIBRARY_EMPTY: LibraryPayload = {
  continue_items: [],
  shelves: [
    { id: "currently_reading", title: "Reading", stories: [] },
    { id: "want_to_read", title: "Want to read", stories: [] },
    { id: "completed", title: "Finished", stories: [] },
    { id: "on_hold", title: "On hold", stories: [] },
    { id: "dropped", title: "Dropped", stories: [] },
  ],
  history: [],
  lists: [],
  explore_url: "/explore/",
  flags: {
    react_enabled: true,
    generated_at: "2026-09-04T00:00:00Z",
    logged_in: false,
  },
};