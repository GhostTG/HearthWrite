import type { CardDTO } from "./card";
import type { PromoCardDTO } from "../components/PromoCard";

export type HeroSlideDTO = {
  story: CardDTO;
  label: string;
  status: string;
  chapter_count: number;
  read_now_url: string;
  sponsored?: boolean;
  campaign_id?: number;
  imp_token?: string;
  click_token?: string;
  hook?: string;
};

export type ForYouRailDTO = {
  mode: string;
  genre: string;
  genre_slug: string;
  reason?: string;
  stories: CardDTO[];
};

export type BecauseYouReadDTO = {
  source_story_id: number;
  source_story_title: string;
  source_story_url: string;
  reason: string;
  signal?: "coreads" | "genre_tags" | string;
  stories: CardDTO[];
};

export type PromptDTO = {
  has_active: boolean;
  title: string;
  excerpt: string;
  participants: number;
  url: string;
  time_remaining?: string;
  past_url?: string;
  prompt_id?: number;
  /** Closed prompt: its own page in the Arena archive. */
  prompt_url?: string;
  theme?: string;
  ends_at?: string;
};

export type GenreTileDTO = {
  slug: string;
  bucket?: string;
  name: string;
  url: string;
  count: number;
  icon?: string;
  /** Featured story pulled from the spine (modal). */
  story?: CardDTO | null;
  /** Total views attributed to this genre (heatmap). */
  views?: number;
  /** Associated tag labels for heatmap cards. */
  tags?: string[];
};

export type PopularTagDTO = {
  name: string;
  slug: string;
  count: number;
  url: string;
};

export type ContinueDTO = {
  id?: number;
  title: string;
  cover: string;
  url: string;
  author: string;
  last_chapter: string;
  chapter_preview: string;
  last_hours: number;
  progress: number;
  is_dummy?: boolean;
};

export type ReadingRitualDTO = {
  streak_days: number;
  in_progress: number;
  library_url: string;
  /** Deep link for Continue today (chapter/story). */
  continue_url?: string;
  /** Mon–Sun (0/1) marks for the current week ending today. */
  week_marks?: number[];
};

export type HomeFlags = {
  trending_low_data: boolean;
  generated_at: string;
  react_enabled: boolean;
  /** Local/dev only: pad featured/continue/latest to layout targets. */
  preview_fill?: boolean;
};

export type HomeCta = {
  title: string;
  body: string;
  action_label: string;
  action_url: string;
  footer_title: string;
  footer_tagline: string;
};

export type SpotlightItemDTO = {
  cat: string;
  figure: string;
  story: import("./card").CardDTO & { chapters?: number; chapter_count?: number; synopsis?: string };
};

export type MostBoostedItemDTO = {
  story: import("./card").CardDTO;
  embers: number;
  supporters: number;
};

export type PromptEntryDTO = {
  id: number;
  title: string;
  author: string;
  initials: string;
  opening: string;
  votes: number;
  words: number;
  url: string;
};

export type PromptEntriesDTO = {
  prompt_id?: number;
  prompt_title?: string;
  items: PromptEntryDTO[];
};

export type RisingWriterDTO = {
  id: number;
  name: string;
  initials: string;
  followers: number;
  readers: number;
  gain_7d: number;
  url: string;
  story: CardDTO;
};

export type HomePayload = {
  hero_slides: HeroSlideDTO[];
  prompt: PromptDTO;
  genres: GenreTileDTO[];
  popular_tags?: PopularTagDTO[];
  featured_stories: CardDTO[];
  continue: ContinueDTO | null;
  continue_items?: ContinueDTO[];
  reading_ritual?: ReadingRitualDTO;
  latest: CardDTO[];
  followed_updates: CardDTO[];
  trending: CardDTO[];
  popular?: CardDTO[];
  hidden_gems: CardDTO[];
  flags: HomeFlags;
  cta: HomeCta;
  spotlight?: SpotlightItemDTO[];
  most_boosted?: MostBoostedItemDTO[];
  /** O3: true only when the reader has real chapter progress. */
  has_current_book?: boolean;
  new_this_week?: CardDTO[];
  quick_reads?: Array<CardDTO & { words?: number }>;
  prompt_entries?: PromptEntriesDTO;
  rising_writers?: RisingWriterDTO[];
  /** Opening line of the lead Featured story (empty-state Continue card). */
  featured_opening?: string;
  /** Promoted / Sponsored tiles for New this week (PromoCard). */
  promos?: PromoCardDTO[];
  /** Personalized "For You" rail (logged-in / returning readers). */
  for_you?: ForYouRailDTO;
  /** Personalized "Because you read [Story X]" co-read rail. */
  because_you_read?: BecauseYouReadDTO | null;
};
