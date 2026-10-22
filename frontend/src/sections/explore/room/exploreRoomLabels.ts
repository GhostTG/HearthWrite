import type { ExploreFiltersSchema, ExploreLengthPreset, ExploreQueryState } from "../../../types/explore";

/** One plain line under the lane name in the rail. */
export const LANE_NOTES: Record<string, string> = {
  momentum: "what readers are pulling off the shelf this week",
  popularity: "the most read on the shelves",
  bingeability: "long runs readers can’t put down",
  hidden_gem: "loved by the few who found them",
  new: "fresh on the shelf and worth a look",
  critical: "the ones reviewers rate highest",
  acclaim: "the ones reviewers rate highest",
  consistency: "writers who update like clockwork",
  recently_updated: "new chapters, freshest first",
  highest_rated: "by reader stars",
};

export const MATURITY_OPTIONS = [
  { key: "everyone", label: "Everyone" },
  { key: "teen", label: "Teen 13+" },
  { key: "mature", label: "Mature 17+" },
  { key: "explicit", label: "Explicit" },
] as const;

export const LANGUAGE_OPTIONS = [
  { key: "english", label: "English" },
  { key: "spanish", label: "Spanish" },
  { key: "french", label: "French" },
  { key: "german", label: "German" },
] as const;

export const UPDATED_OPTIONS = [
  { key: "", label: "Any time" },
  { key: "week", label: "This week" },
  { key: "month", label: "This month" },
  { key: "3months", label: "3 months" },
  { key: "year", label: "This year" },
] as const;

export const LENGTH_OPTIONS: Array<{ key: ExploreLengthPreset; label: string; chip: string }> = [
  { key: "short", label: "Short · under 50k", chip: "Short" },
  { key: "medium", label: "Medium · 50k–200k", chip: "Medium" },
  { key: "long", label: "Long · 200k+", chip: "Long" },
];

export const RATING_OPTIONS = [3, 3.5, 4, 4.5] as const;
export const PACE_OPTIONS = [1, 2, 3, 5] as const;

export function termName(list: Array<{ slug: string; name: string }> | undefined, slug: string): string {
  const hit = (list ?? []).find((t) => t.slug === slug);
  return hit?.name || slug.replace(/[-_]+/g, " ");
}

export function tagName(schema: ExploreFiltersSchema | null, cat: string, slug: string): string {
  return termName(schema?.tag_categories?.[cat], slug);
}

export function compactWords(n: number): string {
  if (n >= 1000) return `${Math.round(n / 1000)}k`;
  return String(n);
}

export type ActiveChip = {
  key: string;
  label: string;
  out?: boolean;
  remove: (q: ExploreQueryState) => ExploreQueryState;
};

const without = (list: string[] | undefined, value: string) => (list ?? []).filter((v) => v !== value);

/** Every filter the reader has on, as removable chips (toolbar order = modal order). */
export function activeChips(query: ExploreQueryState, schema: ExploreFiltersSchema | null): ActiveChip[] {
  const out: ActiveChip[] = [];
  for (const slug of query.genres) {
    out.push({ key: `g-${slug}`, label: termName(schema?.genre_terms, slug), remove: (q) => ({ ...q, genres: without(q.genres, slug) }) });
  }
  for (const slug of query.excludedGenres) {
    out.push({ key: `xg-${slug}`, label: termName(schema?.genre_terms, slug), out: true, remove: (q) => ({ ...q, excludedGenres: without(q.excludedGenres, slug) }) });
  }
  for (const [cat, slugs] of Object.entries(query.tags)) {
    for (const slug of slugs) {
      out.push({ key: `t-${cat}-${slug}`, label: tagName(schema, cat, slug), remove: (q) => ({ ...q, tags: { ...q.tags, [cat]: without(q.tags[cat], slug) } }) });
    }
  }
  for (const [cat, slugs] of Object.entries(query.excludedTags)) {
    for (const slug of slugs) {
      out.push({ key: `xt-${cat}-${slug}`, label: tagName(schema, cat, slug), out: true, remove: (q) => ({ ...q, excludedTags: { ...q.excludedTags, [cat]: without(q.excludedTags[cat], slug) } }) });
    }
  }
  for (const slug of query.storyCategories) {
    out.push({ key: `c-${slug}`, label: termName(schema?.story_category_terms, slug), remove: (q) => ({ ...q, storyCategories: without(q.storyCategories, slug) }) });
  }
  if (query.shortStory) out.push({ key: "short", label: "Short stories", remove: (q) => ({ ...q, shortStory: false }) });
  for (const slug of query.status) {
    out.push({ key: `s-${slug}`, label: termName(schema?.status_terms, slug), remove: (q) => ({ ...q, status: without(q.status, slug) }) });
  }
  for (const preset of query.lengths) {
    const opt = LENGTH_OPTIONS.find((o) => o.key === preset);
    out.push({ key: `l-${preset}`, label: opt?.chip ?? preset, remove: (q) => ({ ...q, lengths: q.lengths.filter((l) => l !== preset) }) });
  }
  if (!query.lengths.length && ((query.lengthMin ?? 0) > 0 || (query.lengthMax ?? 0) > 0)) {
    const lo = query.lengthMin ? compactWords(query.lengthMin) : "0";
    const hi = query.lengthMax ? compactWords(query.lengthMax) : "any";
    out.push({ key: "lr", label: `${lo}–${hi} words`, remove: (q) => ({ ...q, lengthMin: 0, lengthMax: 0 }) });
  }
  if (query.ratingMin > 0) out.push({ key: "r", label: `★ ${query.ratingMin}+`, remove: (q) => ({ ...q, ratingMin: 0 }) });
  if (query.updatesMin > 0) out.push({ key: "p", label: `${query.updatesMin}+ a week`, remove: (q) => ({ ...q, updatesMin: 0 }) });
  if (query.updatedWithin) {
    const opt = UPDATED_OPTIONS.find((o) => o.key === query.updatedWithin);
    out.push({ key: "u", label: `Updated ${opt?.label.toLowerCase() ?? query.updatedWithin}`, remove: (q) => ({ ...q, updatedWithin: "" }) });
  }
  for (const key of query.contentRatings ?? []) {
    const opt = MATURITY_OPTIONS.find((o) => o.key === key);
    out.push({ key: `m-${key}`, label: opt?.label ?? key, remove: (q) => ({ ...q, contentRatings: without(q.contentRatings, key) }) });
  }
  for (const key of query.languages ?? []) {
    const opt = LANGUAGE_OPTIONS.find((o) => o.key === key);
    out.push({ key: `lang-${key}`, label: opt?.label ?? key, remove: (q) => ({ ...q, languages: without(q.languages, key) }) });
  }
  return out;
}

/** Plain sentence about the reader's content settings, for the Maturity section. */
export function contentSettingsNote(blocked: string[], loggedIn: boolean): string {
  const mature = blocked.includes("mature") ? "hidden" : "shown";
  const explicit = blocked.includes("explicit") ? "hidden" : "shown";
  if (!loggedIn) return `mature ${mature}, explicit ${explicit} for guests`;
  return `mature ${mature}, explicit ${explicit}`;
}
