import type { CardDTO } from "./card";
import type { ContinueDTO } from "./home";

export type LibraryShelfDTO = {
  id: string;
  title: string;
  stories: CardDTO[];
};

export type LibraryListDTO = {
  id: string;
  raw_id?: number;
  title: string;
  description?: string;
  is_public?: boolean;
  share_url?: string;
  notes?: Record<string, string>;
  stories: CardDTO[];
};

export type LibraryFlags = {
  react_enabled: boolean;
  generated_at: string;
  logged_in: boolean;
};

export type LibraryWeeklyDayDTO = {
  label: string;
  minutes: number;
  active: boolean;
};

export type LibraryReaderPathDTO = {
  tier_label: string;
  tier?: number;
  rank_name: string;
  xp: number;
  next_rank_name: string;
  xp_to_next: number;
  seal_label: string;
  seal_current: number;
  seal_target: number;
};

export type LibraryHeatmapCellDTO = {
  date: string;
  minutes: number;
  level: 0 | 1 | 2 | 3 | 4;
};

export type LibraryMostReadDTO = {
  id: number;
  title: string;
  author: string;
  cover: string;
  url: string;
  minutes: number;
  chapters: number;
};

export type LibraryGenreCountDTO = {
  name: string;
  count: number;
};

export type LibraryActivityItemDTO = {
  id: string;
  kind: "review" | "post" | "comment" | string;
  title: string;
  context: string;
  excerpt: string;
  rating: number | null;
  url: string;
  created_at: string;
};

export type LibraryWeeklyStatsDTO = {
  minutes_total: number;
  minutes_delta_pct: number | null;
  minutes_by_day: LibraryWeeklyDayDTO[];
  streak_current: number;
  streak_best: number;
  streak_freezes: number;
  chapters_week: number;
  words_week: number;
  stories_completed: number;
  all_time_minutes?: number;
  all_time_chapters?: number;
  all_time_words?: number;
  heatmap?: LibraryHeatmapCellDTO[];
  most_read?: LibraryMostReadDTO[];
  top_genres?: LibraryGenreCountDTO[];
  top_tags?: LibraryGenreCountDTO[];
  reader_path: LibraryReaderPathDTO;
};

export type LibraryPayload = {
  continue_items: ContinueDTO[];
  shelves: LibraryShelfDTO[];
  history: CardDTO[];
  lists: LibraryListDTO[];
  weekly_stats?: LibraryWeeklyStatsDTO;
  activity_history?: LibraryActivityItemDTO[];
  explore_url: string;
  flags: LibraryFlags;
};

export type LibraryTabId =
  | "all"
  | "currently_reading"
  | "want_to_read"
  | "completed"
  | "on_hold"
  | "dropped"
  | "history"
  | "lists";
