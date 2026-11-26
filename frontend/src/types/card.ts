/** Mirrors PHP hw_home_get_story_card_data(). */
export type CardDTO = {
  id: number;
  title: string;
  url: string;
  cover: string;
  author: string;
  genre: string;
  rating: number;
  readers: number;
  views: number;
  /** Hover blurb — story hook (`hw_story_subtitle`), not full synopsis. */
  excerpt: string;
  /** All genre labels when hydrated for featured surfaces. */
  genres?: string[];
  /** Story tag labels (story_tag taxonomy). */
  tags?: string[];
  /** Reader recommend percentage (0–100). */
  recommend_percent?: number;
  last_chapter?: string;
  chapter_url?: string;
  updated_label?: string;
  /** Presentation-only filler; never a ranked catalog row. */
  is_dummy?: boolean;
  chapters?: number;
  words?: number;
  cloth?: [string, string];
  stat?: number;
  stat_kind?: string;
  follow_count?: number;
  supporters?: number;
};
