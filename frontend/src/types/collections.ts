import type { CardDTO } from "./card";
import type { GenreBucket } from "./genre";
import type { PromoCardDTO } from "../components/PromoCard";
import type { PromoInsertRules } from "../lib/insertPromoSlots";
import type { BecauseYouReadDTO } from "./home";

export type RankedCardDTO = CardDTO & {
  rank: number;
};

export type CollectionsPeriod = "daily" | "weekly" | "all_time";

export type CollectionsPeriodBoard = {
  best_story: CardDTO | null;
  popular: RankedCardDTO[];
};

export type CollectionsShelfDTO = {
  id: string;
  title: string;
  kicker?: string;
  href?: string;
  stories: CardDTO[];
};

export type GenreSpotlightStatsDTO = {
  readers: number;
  growth_7d: number;
  avg_rating: number;
  chapters_7d: number;
};

export type GenreSpotlightGenreDTO = {
  slug: string;
  label: string;
  blurb: string;
  browse_url: string;
  stories: CardDTO[];
  stats: GenreSpotlightStatsDTO;
  /** Optional bucket override for GenreIcon. */
  bucket?: GenreBucket;
};

export type GenreSpotlightDTO = {
  active_genre: string;
  genres: GenreSpotlightGenreDTO[];
};

export type CollectionsFlags = {
  react_enabled: boolean;
  generated_at: string;
  preview_fill?: boolean;
  layout?: string;
};

export type CollectionsH3HeroBoard = {
  id: string;
  title: string;
  href?: string;
  count: number;
  stat_kind?: string;
  stories: CardDTO[];
};

export type CollectionsH3Section = {
  type: "rail" | "leaders" | "leader";
  id: string;
  title: string;
  href?: string;
  stat_kind?: string;
  stories?: CardDTO[];
  segments?: CollectionsH3Section[];
};

export type CollectionsH3Payload = {
  layout: string;
  hero_boards?: CollectionsH3HeroBoard[];
  trending: CardDTO[];
  trending_href?: string;
  sections: CollectionsH3Section[];
  genre_spotlight?: GenreSpotlightDTO | null;
  genres_url?: string;
};

/** Per-reader Want to Read shelf (uncached; null when logged out). */
export type CollectionsWantToRead = {
  count: number;
  items: CardDTO[];
  /** Full membership ids for cover +/check state (may exceed items length). */
  ids?: number[];
  view_all_url: string;
};

export type PublicRecListDTO = {
  id: number;
  list_key: string;
  title: string;
  description?: string;
  is_public: boolean;
  curator_name: string;
  curator_url?: string;
  share_url: string;
  story_count: number;
  stories: CardDTO[];
  notes?: Record<string, string>;
  updated_at?: string;
};

export type CollectionsPayload = {
  h3?: CollectionsH3Payload;
  /** H3 path: structured shelf. Legacy carousel used CardDTO[]. */
  want_to_read?: CollectionsWantToRead | CardDTO[] | null;
  active_rec_list?: PublicRecListDTO | null;
  public_rec_lists?: PublicRecListDTO[];
  /** Default board (weekly) for backward-compatible consumers. */
  best_story?: CardDTO | null;
  popular?: RankedCardDTO[];
  period_boards?: Partial<Record<CollectionsPeriod, CollectionsPeriodBoard>>;
  shelves?: CollectionsShelfDTO[];
  genre_spotlight?: GenreSpotlightDTO;
  promos?: PromoCardDTO[];
  promo_rules?: PromoInsertRules;
  because_you_read?: BecauseYouReadDTO | null;
  flags: CollectionsFlags;
};
