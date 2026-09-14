import type { CardDTO } from "./card";
import type { GenreBucket } from "./genre";
import type { PromoCardDTO } from "../components/PromoCard";
import type { PromoInsertRules } from "../lib/insertPromoSlots";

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
};

export type CollectionsPayload = {
  want_to_read: CardDTO[];
  /** Default board (weekly) for backward-compatible consumers. */
  best_story: CardDTO | null;
  popular: RankedCardDTO[];
  period_boards?: Partial<Record<CollectionsPeriod, CollectionsPeriodBoard>>;
  shelves?: CollectionsShelfDTO[];
  genre_spotlight?: GenreSpotlightDTO;
  promos?: PromoCardDTO[];
  promo_rules?: PromoInsertRules;
  flags: CollectionsFlags;
};
