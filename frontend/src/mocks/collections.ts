import type { CardDTO } from "../types/card";
import type { CollectionsPayload, RankedCardDTO } from "../types/collections";
import { fillCollectionsCardSlots } from "../lib/fillCollectionsCardSlots";

const empty: CollectionsPayload = {
  want_to_read: [] as CardDTO[],
  best_story: null,
  popular: [] as RankedCardDTO[],
  period_boards: {
    daily: { best_story: null, popular: [] },
    weekly: { best_story: null, popular: [] },
    all_time: { best_story: null, popular: [] },
  },
  shelves: [],
  genre_spotlight: { active_genre: "romance", genres: [] },
  flags: {
    react_enabled: true,
    generated_at: "2026-09-03T00:00:00Z",
    preview_fill: true,
  },
};

/** Storybook / vite-dev payload with full cinematic dummy density. */
export const MOCK_COLLECTIONS: CollectionsPayload = fillCollectionsCardSlots(empty);
