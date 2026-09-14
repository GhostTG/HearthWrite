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
  if (query.shortStory) params.set("short_story", "1");
  if (query.ratingMin > 0) params.set("rating_min", String(query.ratingMin));
  if (query.updatesMin > 0) params.set("updates_per_week_min", String(query.updatesMin));
  if (query.tagMatchMode === "all") params.set("tag_match_mode", "all");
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
  return fillExploreCardSlots(data, Math.max(24, query.perPage));
}

/** Shareable URL params only: genre, sort_by, search. */
export function readExploreQueryFromUrl(defaultSort: string): Partial<ExploreQueryState> {
  const params = new URLSearchParams(window.location.search);
  const out: Partial<ExploreQueryState> = {};
  const search = params.get("search");
  if (search) out.search = search;
  const sort = params.get("sort_by");
  out.sortBy = sort || defaultSort;
  const genre = params.get("genre");
  if (genre) {
    out.genres = genre.split(",").map((g) => g.trim()).filter(Boolean);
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
  if (query.genres.length) params.set("genre", query.genres.join(","));
  else params.delete("genre");
  const next = `${url.pathname}${params.toString() ? `?${params}` : ""}${url.hash}`;
  window.history.replaceState({}, "", next);
}
