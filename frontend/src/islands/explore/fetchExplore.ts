import type {
  ExploreCountPayload,
  ExploreFiltersSchema,
  ExploreHideLibraryMode,
  ExploreQueryState,
  ExploreSavedRecipe,
  ExploreStoriesPayload,
  ExploreSuggestPayload,
} from "../../types/explore";
import { fillExploreCardSlots } from "../../lib/fillExploreCardSlots";

/** Session memo for `count_only` responses (keyed by serialized params). */
const exploreCountMemo = new Map<string, ExploreCountPayload>();

const EXPLORE_STORIES_FRESH_MS = 30_000;
const EXPLORE_STORIES_STALE_MS = 60_000;
const EXPLORE_STORIES_CACHE_MAX = 32;
const exploreStoriesCache = new Map<string, { data: ExploreStoriesPayload; ts: number }>();

const EXPLORE_FILTERS_TTL_MS = 5 * 60_000;
const exploreFiltersCache = new Map<string, { data: ExploreFiltersSchema; ts: number }>();

function exploreStoriesCacheKey(
  endpoint: string,
  query: ExploreQueryState,
  options?: { pad?: boolean },
): string {
  const padFlag = options?.pad === false ? "0" : "1";
  return `${endpoint}?${buildExploreStoriesParams(query).toString()}&__pad=${padFlag}`;
}

export function peekExploreStoriesCache(
  endpoint: string,
  query: ExploreQueryState,
  options?: { pad?: boolean },
): { data: ExploreStoriesPayload; stale: boolean } | null {
  const key = exploreStoriesCacheKey(endpoint, query, options);
  const hit = exploreStoriesCache.get(key);
  if (!hit) return null;
  const age = Date.now() - hit.ts;
  if (age >= EXPLORE_STORIES_STALE_MS) {
    exploreStoriesCache.delete(key);
    return null;
  }
  return { data: hit.data, stale: age >= EXPLORE_STORIES_FRESH_MS };
}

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
  if (query.hideLibrary?.length) params.set("hide_library", query.hideLibrary.join(","));
  for (const [cat, slugs] of Object.entries(query.tags)) {
    if (slugs.length) params.set(cat, slugs.join(","));
  }
  for (const [cat, slugs] of Object.entries(query.excludedTags)) {
    if (slugs.length) params.set(`exclude_${cat}`, slugs.join(","));
  }
  return params;
}

type PrefetchEntry<T> = {
  url: string;
  promise: Promise<{ ok: true; data: T } | { ok: false; err: unknown }>;
};

type ExplorePrefetchWindow = Window & {
  __hwExploreFiltersPrefetch?: PrefetchEntry<ExploreFiltersSchema>;
  __hwExploreStoriesPrefetch?: PrefetchEntry<ExploreStoriesPayload>;
};

function takePrefetch<T>(
  slot: "__hwExploreFiltersPrefetch" | "__hwExploreStoriesPrefetch",
  expectedUrl: string,
): PrefetchEntry<T>["promise"] | null {
  if (typeof window === "undefined") return null;
  const w = window as ExplorePrefetchWindow;
  const entry = w[slot] as PrefetchEntry<T> | undefined;
  if (!entry || entry.url !== expectedUrl) return null;
  delete w[slot];
  return entry.promise;
}

export async function fetchExploreFilters(
  endpoint: string,
  restNonce?: string,
  signal?: AbortSignal,
): Promise<ExploreFiltersSchema> {
  const hit = exploreFiltersCache.get(endpoint);
  if (hit && Date.now() - hit.ts < EXPLORE_FILTERS_TTL_MS) {
    return hit.data;
  }
  const pref = takePrefetch<ExploreFiltersSchema>("__hwExploreFiltersPrefetch", endpoint);
  if (pref) {
    const settled = await pref;
    if (settled.ok && settled.data) {
      exploreFiltersCache.set(endpoint, { data: settled.data, ts: Date.now() });
      return settled.data;
    }
  }
  const res = await fetch(endpoint, {
    credentials: "include",
    headers: authHeaders(restNonce),
    signal,
  });
  if (!res.ok) throw new Error(`Explore filters failed: ${res.status}`);
  const data = (await res.json()) as ExploreFiltersSchema;
  exploreFiltersCache.set(endpoint, { data, ts: Date.now() });
  return data;
}

export async function fetchExploreStories(
  endpoint: string,
  query: ExploreQueryState,
  restNonce?: string,
  options?: { pad?: boolean; signal?: AbortSignal; forceRefresh?: boolean },
): Promise<ExploreStoriesPayload> {
  const cacheKey = exploreStoriesCacheKey(endpoint, query, options);
  if (!options?.forceRefresh) {
    const hit = exploreStoriesCache.get(cacheKey);
    if (hit && Date.now() - hit.ts < EXPLORE_STORIES_FRESH_MS) {
      return hit.data;
    }
  }
  const url = `${endpoint}?${buildExploreStoriesParams(query).toString()}`;
  let data: ExploreStoriesPayload | null = null;
  if (!options?.forceRefresh) {
    const pref = takePrefetch<ExploreStoriesPayload>("__hwExploreStoriesPrefetch", url);
    if (pref) {
      const settled = await pref;
      if (settled.ok && settled.data) data = settled.data;
    }
  }
  if (!data) {
    const res = await fetch(url, {
      credentials: "include",
      headers: authHeaders(restNonce),
      signal: options?.signal,
    });
    if (!res.ok) throw new Error(`Explore stories failed: ${res.status}`);
    data = (await res.json()) as ExploreStoriesPayload;
  }
  data.promos = (data.promos || []).map((promo) => ({
    ...promo,
    ctaLabel:
      (promo as { ctaLabel?: string; cta_label?: string }).ctaLabel ??
      (promo as { cta_label?: string }).cta_label,
    sponsorLabel:
      (promo as { sponsorLabel?: string; sponsor_label?: string }).sponsorLabel ??
      (promo as { sponsor_label?: string }).sponsor_label,
    adClient:
      (promo as { adClient?: string; ad_client?: string }).adClient ??
      (promo as { ad_client?: string }).ad_client,
    adSlot:
      (promo as { adSlot?: string; ad_slot?: string }).adSlot ??
      (promo as { ad_slot?: string }).ad_slot,
    adFormat:
      (promo as { adFormat?: string; ad_format?: string }).adFormat ??
      (promo as { ad_format?: string }).ad_format,
    adHtml:
      (promo as { adHtml?: string; ad_html?: string }).adHtml ??
      (promo as { ad_html?: string }).ad_html,
    networkUnit:
      (promo as { networkUnit?: string; network_unit?: string }).networkUnit ??
      (promo as { network_unit?: string }).network_unit,
  }));
  const result = options?.pad === false ? data : fillExploreCardSlots(data, Math.max(24, query.perPage));
  if (exploreStoriesCache.size >= EXPLORE_STORIES_CACHE_MAX) {
    const oldest = exploreStoriesCache.keys().next().value;
    if (oldest !== undefined) exploreStoriesCache.delete(oldest);
  }
  exploreStoriesCache.set(cacheKey, { data: result, ts: Date.now() });
  return result;
}

/** Live match count + ≤12 cover previews for the filter panel (`count_only=1`). */
export async function fetchExploreCount(
  endpoint: string,
  query: ExploreQueryState,
  restNonce?: string,
  signal?: AbortSignal,
): Promise<ExploreCountPayload> {
  const params = buildExploreStoriesParams({ ...query, page: 1, perPage: 12 });
  params.set("count_only", "1");
  params.set("preview_n", "12");
  const key = params.toString();
  const hit = exploreCountMemo.get(key);
  if (hit) return hit;

  const res = await fetch(`${endpoint}?${key}`, {
    credentials: "include",
    headers: authHeaders(restNonce),
    signal,
  });
  if (!res.ok) throw new Error(`Explore count failed: ${res.status}`);
  const data = (await res.json()) as ExploreCountPayload;
  const normalized: ExploreCountPayload = {
    total: Math.max(0, Number(data.total) || 0),
    preview: Array.isArray(data.preview) ? data.preview : [],
  };
  exploreCountMemo.set(key, normalized);
  return normalized;
}

/** Shareable URL params: genre, sort_by, search, tag/tags. */
export function readExploreUrlTagSlugs(): string[] {
  const params = new URLSearchParams(window.location.search);
  const raw = [params.get("tag"), params.get("tags")].filter(Boolean).join(",");
  if (!raw) return [];
  return [
    ...new Set(
      raw
        .split(",")
        .map((s) => s.trim())
        .filter(Boolean),
    ),
  ];
}

/** Instant autocomplete suggestions (Stories, Authors, Tags) for Explore search bar. */
export async function fetchExploreSuggest(
  endpoint: string,
  q: string,
  restNonce?: string,
  signal?: AbortSignal,
): Promise<ExploreSuggestPayload> {
  const clean = q.trim();
  if (clean.length < 2) return { stories: [], authors: [], tags: [] };
  const sep = endpoint.includes("?") ? "&" : "?";
  const res = await fetch(`${endpoint}${sep}q=${encodeURIComponent(clean)}`, {
    credentials: "include",
    headers: authHeaders(restNonce),
    signal,
  });
  if (!res.ok) return { stories: [], authors: [], tags: [] };
  const data = (await res.json()) as Partial<ExploreSuggestPayload>;
  return {
    stories: Array.isArray(data.stories) ? data.stories : [],
    authors: Array.isArray(data.authors) ? data.authors : [],
    tags: Array.isArray(data.tags) ? data.tags : [],
  };
}

export async function fetchExploreRecipes(
  endpoint: string,
  restNonce?: string,
  signal?: AbortSignal,
): Promise<{ recipes: ExploreSavedRecipe[]; limit: number; is_premium: boolean; upgrade_url?: string }> {
  const res = await fetch(endpoint, {
    credentials: "include",
    headers: authHeaders(restNonce),
    signal,
  });
  if (!res.ok) return { recipes: [], limit: 3, is_premium: false };
  const data = (await res.json()) as {
    recipes?: ExploreSavedRecipe[];
    limit?: number;
    is_premium?: boolean;
    upgrade_url?: string;
  };
  return {
    recipes: Array.isArray(data.recipes) ? data.recipes : [],
    limit: Number(data.limit) || 3,
    is_premium: Boolean(data.is_premium),
    upgrade_url: data.upgrade_url,
  };
}

export async function saveExploreRecipe(
  endpoint: string,
  name: string,
  query: ExploreQueryState,
  restNonce?: string,
): Promise<{ ok: boolean; message?: string; recipes?: ExploreSavedRecipe[]; limit?: number; upgrade_url?: string; code?: string }> {
  const headers: Record<string, string> = {
    Accept: "application/json",
    "Content-Type": "application/json",
  };
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  const res = await fetch(endpoint, {
    method: "POST",
    credentials: "include",
    headers,
    body: JSON.stringify({ name, query }),
  });
  const data = (await res.json().catch(() => ({}))) as {
    ok?: boolean;
    message?: string;
    recipes?: ExploreSavedRecipe[];
    limit?: number;
    upgrade_url?: string;
    code?: string;
  };
  return { ok: Boolean(res.ok && data.ok), ...data };
}

export async function deleteExploreRecipe(
  endpoint: string,
  recipeId: string,
  restNonce?: string,
): Promise<{ ok: boolean; recipes?: ExploreSavedRecipe[] }> {
  const base = endpoint.replace(/\/$/, "");
  const res = await fetch(`${base}/${encodeURIComponent(recipeId)}`, {
    method: "DELETE",
    credentials: "include",
    headers: authHeaders(restNonce),
  });
  const data = (await res.json().catch(() => ({}))) as { ok?: boolean; recipes?: ExploreSavedRecipe[] };
  return { ok: Boolean(res.ok && data.ok), recipes: data.recipes };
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

/** Query-string keys owned by Explore (not dynamic tag category slugs). */
const EXPLORE_URL_RESERVED = new Set([
  "page",
  "per_page",
  "sort_by",
  "sort_dir",
  "lane",
  "search",
  "genre",
  "genres",
  "exclude_genre",
  "exclude_genres",
  "genre_match_mode",
  "match",
  "status",
  "story_category",
  "length",
  "length_words_min",
  "length_words_max",
  "short_story",
  "rating_min",
  "updates_per_week_min",
  "tag_match_mode",
  "content_rating",
  "language",
  "updated_within",
  "hide_library",
  "tag",
  "tags",
  "preview",
  "count_only",
  "preview_n",
  "nocache",
  "theme",
]);

/** Default / empty filter tokens must never hydrate into chips or badge counts. */
function isDefaultFilterToken(value: string): boolean {
  const v = value.trim().toLowerCase();
  return !v || v === "any" || v === "all" || v === "none";
}

function csvParam(params: URLSearchParams, key: string): string[] {
  const raw = params.get(key);
  if (!raw) return [];
  return raw
    .split(",")
    .map((s) => s.trim())
    .filter(Boolean);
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
  const genres = [
    ...csvParam(params, "genre"),
    ...csvParam(params, "genres"),
  ].filter((slug) => !isDefaultFilterToken(slug));
  if (genres.length) out.genres = [...new Set(genres)];
  const excludedGenres = [
    ...csvParam(params, "exclude_genre"),
    ...csvParam(params, "exclude_genres"),
  ].filter((slug) => !isDefaultFilterToken(slug));
  if (excludedGenres.length) out.excludedGenres = [...new Set(excludedGenres)];
  const matchMode = (params.get("genre_match_mode") || params.get("match") || "").toLowerCase();
  if (matchMode === "all") out.genreMatchMode = "all";
  const status = csvParam(params, "status");
  if (status.length) out.status = status;
  const storyCategories = csvParam(params, "story_category");
  if (storyCategories.length) out.storyCategories = storyCategories;
  const lengths = csvParam(params, "length").filter(
    (v): v is ExploreQueryState["lengths"][number] => v === "short" || v === "medium" || v === "long",
  );
  if (lengths.length) out.lengths = lengths;
  const lengthMin = Number(params.get("length_words_min") || 0);
  const lengthMax = Number(params.get("length_words_max") || 0);
  if (lengthMin > 0) out.lengthMin = lengthMin;
  if (lengthMax > 0) out.lengthMax = lengthMax;
  if (params.get("short_story") === "1") out.shortStory = true;
  const ratingMin = Number(params.get("rating_min") || 0);
  if (ratingMin > 0) out.ratingMin = ratingMin;
  const updatesMin = Number(params.get("updates_per_week_min") || 0);
  if (updatesMin > 0) out.updatesMin = updatesMin;
  if (params.get("tag_match_mode") === "all") out.tagMatchMode = "all";
  const contentRatings = csvParam(params, "content_rating");
  if (contentRatings.length) out.contentRatings = contentRatings;
  const languages = csvParam(params, "language");
  if (languages.length) out.languages = languages;
  const updatedWithin = params.get("updated_within");
  if (updatedWithin) out.updatedWithin = updatedWithin;
  const hideLibRaw = csvParam(params, "hide_library");
  if (hideLibRaw.length) {
    const valid = hideLibRaw.flatMap((v): ExploreHideLibraryMode[] => {
      if (v === "all" || v === "1" || v === "true") return ["library", "dropped", "completed"];
      if (v === "library" || v === "dropped" || v === "completed") return [v];
      return [];
    });
    if (valid.length) out.hideLibrary = [...new Set(valid)];
  }
  const page = Number(params.get("page") || 0);
  if (page > 0) out.page = page;
  const perPage = Number(params.get("per_page") || 0);
  if (perPage > 0) out.perPage = perPage;

  const tags: Record<string, string[]> = {};
  const excludedTags: Record<string, string[]> = {};
  for (const [key, value] of params.entries()) {
    if (!value.trim()) continue;
    if (key.startsWith("exclude_")) {
      const cat = key.slice("exclude_".length);
      if (!cat || cat === "genre" || cat === "genres" || EXPLORE_URL_RESERVED.has(key)) continue;
      const slugs = value
        .split(",")
        .map((s) => s.trim())
        .filter((s) => !isDefaultFilterToken(s));
      if (slugs.length) excludedTags[cat] = slugs;
      continue;
    }
    if (EXPLORE_URL_RESERVED.has(key)) continue;
    const slugs = value
      .split(",")
      .map((s) => s.trim())
      .filter((s) => !isDefaultFilterToken(s));
    if (slugs.length) tags[key] = slugs;
  }
  if (Object.keys(tags).length) out.tags = tags;
  if (Object.keys(excludedTags).length) out.excludedTags = excludedTags;
  return out;
}

export function syncExploreQueryToUrl(
  query: ExploreQueryState,
  mode: "push" | "replace" = "replace",
): void {
  const url = new URL(window.location.href);
  const params = url.searchParams;
  /* Drop prior Explore keys (including dynamic tag cats); keep QA/passthrough. */
  for (const key of [...params.keys()]) {
    if (key === "nocache" || key.startsWith("utm_")) continue;
    params.delete(key);
  }
  const next = buildExploreStoriesParams(query);
  next.forEach((value, key) => {
    params.set(key, value);
  });
  const href = `${url.pathname}${params.toString() ? `?${params}` : ""}${url.hash}`;
  if (mode === "push") window.history.pushState({}, "", href);
  else window.history.replaceState({}, "", href);
}
