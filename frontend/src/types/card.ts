/** Mirrors PHP hw_home_get_story_card_data(). */
export type CardDTO = {
  id: number;
  title: string;
  url: string;
  cover: string;
  author: string;
  /** Author user id when known (Latest updates Follow). */
  author_id?: number;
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
  /** Absolute date for the update label's title tooltip. */
  updated_title?: string;
  /** Presentation-only filler; never a ranked catalog row. */
  is_dummy?: boolean;
  chapters?: number;
  /** Prompt / arena vote count when CapStats shows a votes slot (not a rating). */
  votes?: number;
  words?: number;
  cloth?: [string, string];
  stat?: number;
  stat_kind?: string;
  fandom_score?: number;
  follow_count?: number;
  supporters?: number;
  /** True when the story currently has an active community boost. */
  boosted?: boolean;
  /** Hand-drawn pack badge keys earned from real story data (e.g. badge-chapter-10). */
  badges?: string[];
  /** Normalized story status slug (ongoing | completed | hiatus). */
  status?: string;
  /** True when the story or its latest chapter was updated within the last 7 days. */
  updated_7d?: boolean;
  /** True when the story publishes an Interactive Reader Atlas (`#lore`). */
  has_atlas?: boolean;
  /** Transparent personalization reason label (e.g. "Because you read ..."). */
  rec_reason?: string;
};
