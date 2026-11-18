import type {
  ExploreFiltersSchema,
  ExploreQueryState,
  ExploreStoriesPayload,
} from "../../types/explore";
import { fillExploreCardSlots } from "../../lib/fillExploreCardSlots";

function authHeaders(restNonce?: string): HeadersInit {
  const headers: Record<string, string> = {
    Accept: "application/json",
  };
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  return headers;
}

export function buildExploreStoriesParams(query: ExploreQueryState): URLSearchParams {
  const params = new URLSearchParams();
  params.set("page", String(query.page));
  params.set("per_page", String(query.perPage));
  params.set("sort_by", query.sortBy || "momentum");
  if (isExploreCatalogSort(query.sortBy)) {
    params.set("sort_dir", query.sortDir || defaultExploreSortDir(query.sortBy));
    /* Keep the selected ranking list when catalog-sorting. */
    if (query.lane) params.set("lane", query.lane);
  }
  if (query.search.trim()) params.set("search", query.search.trim());
  if (query.genres.length) {
    params.set("genre", query.genres.join(","));
    if (query.genreMatchMode === "all") params.set("genre_match_mode", "all");
  }
  if (query.excludedGenres.length) {
    params.set("exclude_genre", query.excludedGenres.join(","));
  }
  if (query.status.length) params.set("status", query.status.join(","));
  if (query.storyCategories.length) {
    params.set("story_category", query.storyCategories.join(","));
  }
  if (query.lengths.length) params.set("length", query.lengths.join(","));
  else {
    if ((query.lengthMin ?? 0) > 0) params.set("length_words_min", String(query.lengthMin));
    if ((query.lengthMax ?? 0) > 0) params.set("length_words_max", String(query.lengthMax));
  }
  if (query.shortStory) params.set("short_story", "1");
  if (query.ratingMin > 0) params.set("rating_min", String(query.ratingMin));
  if (query.updatesMin > 0) params.set("updates_per_week_min", String(query.updatesMin));
  if (query.tagMatchMode === "all") params.set("tag_match_mode", "all");
  if (query.contentRatings?.length) params.set("content_rating", query.contentRatings.join(","));
  if (query.languages?.length) params.set("language", query.languages.join(","));
  if (query.updatedWithin) params.set("updated_within", query.updatedWithin);
  for (const [cat, slugs] of Object.entries(query.tags)) {
    if (slugs.length) params.set(cat, slugs.join(","));
  }
  for (const [cat, slugs] of Object.entries(query.excludedTags)) {
    if (slugs.length) params.set(`exclude_${cat}`, slugs.join(","));
  }
  return params;
}

export async function fetchExploreFilters(
  endpoint: string,
  restNonce?: string,
): Promise<ExploreFiltersSchema> {
  const res = await fetch(endpoint, {
    credentials: "include",
    headers: authHeaders(restNonce),
  });
  if (!res.ok) throw new Error(`Explore filters failed: ${res.status}`);
  return (await res.json()) as ExploreFiltersSchema;
}

export async function fetchExploreStories(
  endpoint: string,
  query: ExploreQueryState,
  restNonce?: string,
  options?: { pad?: boolean },
): Promise<ExploreStoriesPayload> {
  const url = `${endpoint}?${buildExploreStoriesParams(query).toString()}`;
  const res = await fetch(url, {
    credentials: "include",
    headers: authHeaders(restNonce),
  });
  if (!res.ok) throw new Error(`Explore stories failed: ${res.status}`);
  const data = (await res.json()) as ExploreStoriesPayload;
  data.promos = (data.promos || []).map((promo) => ({
    ...promo,
    ctaLabel:
      (promo as { ctaLabel?: string; cta_label?: string }).ctaLabel ??
      (promo as { cta_label?: string }).cta_label,
    sponsorLabel:
      (promo as { sponsorLabel?: string; sponsor_label?: string }).sponsorLabel ??
      (promo as { sponsor_label?: string }).sponsor_label,
    adSlot:
      (promo as { adSlot?: string; ad_slot?: string }).adSlot ??
      (promo as { ad_slot?: string }).ad_slot,
    adHtml:
      (promo as { adHtml?: string; ad_html?: string }).adHtml ??
      (promo as { ad_html?: string }).ad_html,
    networkUnit:
      (promo as { networkUnit?: string; network_unit?: string }).networkUnit ??
      (promo as { network_unit?: string }).network_unit,
  }));
  if (options?.pad === false) return data;
  return fillExploreCardSlots(data, Math.max(24, query.perPage));
}

/** Shareable URL params: genre, sort_by, search, tag. */
export function readExploreUrlTagSlugs(): string[] {
  const params = new URLSearchParams(window.location.search);
  const raw = params.get("tag");
  if (!raw) return [];
  return raw
    .split(",")
    .map((s) => s.trim())
    .filter(Boolean);
}

export function placeTagSlugsInCategories(
  slugs: string[],
  schema: ExploreFiltersSchema,
): Record<string, string[]> {
  const out: Record<string, string[]> = {};
  const cats = schema.tag_categories || {};
  const fallback = Object.keys(cats)[0] || "trope";

  for (const raw of slugs) {
    const needle = raw.toLowerCase();
    let placed = false;
    for (const [cat, terms] of Object.entries(cats)) {
      const match = (terms ?? []).find(
        (t) => t.slug.toLowerCase() === needle || t.name.toLowerCase() === needle,
      );
      if (!match) continue;
      const list = out[cat] ?? [];
      if (!list.includes(match.slug)) list.push(match.slug);
      out[cat] = list;
      placed = true;
      break;
    }
    if (!placed) {
      const list = out[fallback] ?? [];
      if (!list.includes(raw)) list.push(raw);
      out[fallback] = list;
    }
  }
  return out;
}

/** Catalog / utility sort keys — mirrors hw_explore_catalog_sort_options(). */
const EXPLORE_CATALOG_SORT_KEYS = new Set([
  "title",
  "word_count",
  "chapters",
  "published",
  "recently_updated",
  "most_followed",
  "most_readers",
  "most_views",
  /* Legacy direction-encoded keys still count as catalog. */
  "title_az",
  "title_za",
  "word_count_asc",
  "oldest",
]);

const EXPLORE_SORT_ALIASES: Record<string, { sort: string; dir: "asc" | "desc" }> = {
  title_az: { sort: "title", dir: "asc" },
  title_za: { sort: "title", dir: "desc" },
  word_count_asc: { sort: "word_count", dir: "asc" },
  oldest: { sort: "published", dir: "asc" },
};

const EXPLORE_DEFAULT_SORT_DIR: Record<string, "asc" | "desc"> = {
  title: "asc",
  word_count: "desc",
  chapters: "desc",
  published: "desc",
  recently_updated: "desc",
  most_followed: "desc",
  most_readers: "desc",
  most_views: "desc",
};

export function isExploreCatalogSort(key: string): boolean {
  return EXPLORE_CATALOG_SORT_KEYS.has(key);
}

export function defaultExploreSortDir(sortBy: string): "asc" | "desc" {
  const canonical = EXPLORE_SORT_ALIASES[sortBy]?.sort ?? sortBy;
  return EXPLORE_DEFAULT_SORT_DIR[canonical] ?? "desc";
}

/** Normalize legacy sort keys and optional sort_dir into canonical query fields. */
export function normalizeExploreSort(
  sortBy: string,
  sortDir?: string,
): { sortBy: string; sortDir: "asc" | "desc" } {
  const alias = EXPLORE_SORT_ALIASES[sortBy];
  const canonical = alias?.sort ?? sortBy;
  const requested = String(sortDir || "").toLowerCase();
  if (requested === "asc" || requested === "desc") {
    return { sortBy: canonical, sortDir: requested };
  }
  if (alias) return { sortBy: canonical, sortDir: alias.dir };
  return { sortBy: canonical, sortDir: defaultExploreSortDir(canonical) };
}

export function readExploreQueryFromUrl(defaultSort: string): Partial<ExploreQueryState> {
  const params = new URLSearchParams(window.location.search);
  const out: Partial<ExploreQueryState> = {};
  const search = params.get("search");
  if (search) out.search = search;
  const rawSort = (params.get("sort_by") || "").replace(/-/g, "_");
  const laneParam = (params.get("lane") || "").replace(/-/g, "_");
  const rawDir = (params.get("sort_dir") || "").toLowerCase();
  const normalized = normalizeExploreSort(rawSort || defaultSort, rawDir);
  out.sortBy = normalized.sortBy;
  out.sortDir = normalized.sortDir;
  if (laneParam) {
    out.lane = laneParam;
  } else if (rawSort && !isExploreCatalogSort(rawSort) && !isExploreCatalogSort(normalized.sortBy)) {
    out.lane = normalized.sortBy;
  } else {
    out.lane = defaultSort;
  }
  const genre = params.get("genre");
  if (genre) {
    out.genres = genre.split(",").map((g) => g.trim()).filter(Boolean);
  }
  const rating = params.get("content_rating");
  if (rating) {
    out.contentRatings = rating.split(",").map((r) => r.trim()).filter(Boolean);
  }
  return out;
}

export function syncExploreQueryToUrl(query: ExploreQueryState): void {
  const url = new URL(window.location.href);
  const params = url.searchParams;
  if (query.search.trim()) params.set("search", query.search.trim());
  else params.delete("search");
  if (query.sortBy) params.set("sort_by", query.sortBy);
  else params.delete("sort_by");
  /* Always persist lane when set so list + catalog sort survive refresh. */
  if (query.lane) params.set("lane", query.lane);
  else params.delete("lane");
  if (isExploreCatalogSort(query.sortBy)) {
    params.set("sort_dir", query.sortDir || defaultExploreSortDir(query.sortBy));
  } else {
    params.delete("sort_dir");
  }
  if (query.genres.length) params.set("genre", query.genres.join(","));
  else params.delete("genre");
  if (query.contentRatings?.length) params.set("content_rating", query.contentRatings.join(","));
  else params.delete("content_rating");
  const tagSlugs = Object.values(query.tags).flat().filter(Boolean);
  if (tagSlugs.length) params.set("tag", tagSlugs.join(","));
  else params.delete("tag");
  const next = `${url.pathname}${params.toString() ? `?${params}` : ""}${url.hash}`;
  window.history.replaceState({}, "", next);
}
