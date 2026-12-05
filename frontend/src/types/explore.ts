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
  /** Room flag only. Cached story word count for the cover overlay and preview. */
  word_count?: number;
  /** Room flag only. */
  rating_count?: number;
  /** Room flag only. story_status term label. */
  status_label?: string;
  /** Room flag only. story_status term slug (ongoing|completed|hiatus|...). */
  status_slug?: string;
};

/** `GET hw/v1/explore/stories?preview={id}` when the Room flag is on. */
export type ExplorePreviewChapter = {
  label: string;
  title: string;
  text: string;
};

export type ExplorePreview = {
  id: number;
  synopsis: string;
  author_url: string;
  continue_url: string;
  following: boolean;
  chapter: ExplorePreviewChapter | null;
  status_label?: string;
  status_slug?: string;
  chapter_count?: number;
  word_count?: number;
  follow_count?: number;
  rating_weighted?: number;
  rating_count?: number;
  readers?: number;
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
    /** API total before local dummy padding. The shelf uses this so counts stay real. */
    catalog_total?: number;
    catalog_pages?: number;
  };
};

/** `GET hw/v1/explore/stories?count_only=1` — cheap total + cover previews for the filter panel. */
export type ExploreCountPreview = {
  id: number;
  title: string;
  cover: string;
  cloth?: [string, string];
};

export type ExploreCountPayload = {
  total: number;
  preview: ExploreCountPreview[];
};

export type ExploreFiltersSchema = {
  core_filters: string[];
  discovery_filters: string[];
  advanced_filters: string[];
  sort_options: string[];
  /** Discovery ranking lane keys (quick search / Ranking control). */
  simple_sort_options: string[];
  /** Catalog / utility sorts for the Sort by select — distinct from lanes. */
  catalog_sort_options?: string[];
  sort_labels: Record<string, string>;
  suggested_lanes?: ExploreLane[];
  genre_terms: ExploreTerm[];
  status_terms: ExploreTerm[];
  story_category_terms: ExploreTerm[];
  tag_categories: Record<string, ExploreTerm[]>;
  tag_category_labels?: Record<string, string>;
};

export type ExploreLengthPreset = "short" | "medium" | "long";

export type ExploreQueryState = {
  search: string;
  /**
   * Ranking lane (Trending, Popular, …). Independent from catalog Sort by —
   * both can be active: catalog orders results, lane remains the selected list
   * (and secondary ranking when combined).
   */
  lane: string;
  /**
   * Primary ORDER BY key. Catalog sorts (title, word_count, …) or the active
   * lane key when Sort by is “Ranking order”.
   */
  sortBy: string;
  /** ASC | DESC — toggled beside Sort by (not duplicate sort options). */
  sortDir: "asc" | "desc";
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
  /** Maturity ratings to show (everyone|teen|mature|explicit). Empty = any the reader's settings allow. */
  contentRatings?: string[];
  /** Story languages (english|spanish|french|german). Empty = any. */
  languages?: string[];
  /** week | month | 3months | year. Empty = any time. */
  updatedWithin?: string;
  /** Custom word range, used only when no length preset is picked. 0 = open. */
  lengthMin?: number;
  lengthMax?: number;
};

export const DEFAULT_EXPLORE_QUERY: ExploreQueryState = {
  search: "",
  lane: "momentum",
  sortBy: "momentum",
  sortDir: "desc",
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
