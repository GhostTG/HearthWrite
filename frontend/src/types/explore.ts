import type { CardDTO } from "./card";
import type { PromoCardDTO } from "../components/PromoCard";
import type { PromoInsertRules } from "../lib/insertPromoSlots";

export type ExploreTerm = {
  id?: number;
  slug: string;
  name: string;
};

export type ExploreLane = {
  sort: string;
  label: string;
};

export type ExploreItem = {
  id: number;
  title: string;
  url: string;
  rating_weighted: number;
  readers: number;
  views: number;
  chapter_count: number;
  follow_count: number;
  reader_status: string;
  is_want_to_read: number;
  sort_context: string;
  rank: number;
  card: CardDTO;
};

export type ExploreStoriesPayload = {
  items: ExploreItem[];
  promos: PromoCardDTO[];
  promo_rules: PromoInsertRules;
  pagination: {
    page: number;
    per_page: number;
    total: number;
    total_pages: number;
  };
  sort_options?: string[];
  simple_sort_options?: string[];
  sort_labels?: Record<string, string>;
  suggested_lanes?: ExploreLane[];
  empty_message?: string;
  flags?: {
    react_enabled?: boolean;
    preview_fill?: boolean;
  };
};

export type ExploreFiltersSchema = {
  core_filters: string[];
  discovery_filters: string[];
  advanced_filters: string[];
  sort_options: string[];
  simple_sort_options: string[];
  sort_labels: Record<string, string>;
  genre_terms: ExploreTerm[];
  status_terms: ExploreTerm[];
  story_category_terms: ExploreTerm[];
  tag_categories: Record<string, ExploreTerm[]>;
  tag_category_labels?: Record<string, string>;
};

export type ExploreLengthPreset = "short" | "medium" | "long";

export type ExploreQueryState = {
  search: string;
  sortBy: string;
  page: number;
  perPage: number;
  genres: string[];
  /** Genre slugs to exclude (NOT IN). Mutually exclusive with `genres` per slug. */
  excludedGenres: string[];
  genreMatchMode: "any" | "all";
  status: string[];
  storyCategories: string[];
  lengths: ExploreLengthPreset[];
  ratingMin: number;
  updatesMin: number;
  shortStory: boolean;
  /** Tag category slug → included term slugs */
  tags: Record<string, string[]>;
  /** Tag category slug → excluded term slugs */
  excludedTags: Record<string, string[]>;
  tagMatchMode: "any" | "all";
};

export const DEFAULT_EXPLORE_QUERY: ExploreQueryState = {
  search: "",
  sortBy: "momentum",
  page: 1,
  perPage: 24,
  genres: [],
  excludedGenres: [],
  genreMatchMode: "any",
  status: [],
  storyCategories: [],
  lengths: [],
  ratingMin: 0,
  updatesMin: 0,
  shortStory: false,
  tags: {},
  excludedTags: {},
  tagMatchMode: "any",
};

export const EXPLORE_PER_PAGE_OPTIONS = [24, 48, 72, 96] as const;
