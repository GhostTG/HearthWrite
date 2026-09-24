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
  card(11, "Emberlight Preview", "Fantasy"),
  card(21, "Harbor Lanterns", "Mystery"),
];
const want = [
  card(12, "Rain on the Quiet Street", "Contemporary"),
  card(22, "Olive Window", "Romance"),
];
const finished = [card(13, "Night Market Lanterns", "Mystery")];
const hold = [card(14, "Glass Rain", "Sci-Fi")];

export const MOCK_LIBRARY: LibraryPayload = {
  continue_items: MOCK_HOME.continue_items ?? [],
  shelves: [
    { id: "currently_reading", title: "Reading", stories: reading },
    { id: "want_to_read", title: "Want to read", stories: want },
    { id: "completed", title: "Finished", stories: finished },
    { id: "on_hold", title: "On hold", stories: hold },
    { id: "dropped", title: "Dropped", stories: [] },
  ],
  history: [...reading, ...finished, card(31, "Winter Keep", "Fantasy")],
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
