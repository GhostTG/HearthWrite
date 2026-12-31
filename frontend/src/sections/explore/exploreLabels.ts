import type {
  ExploreFiltersSchema,
  ExploreHideLibraryMode,
  ExploreLengthPreset,
  ExploreQueryState,
} from "../../types/explore";

export const HIDE_LIBRARY_OPTIONS: Array<{ key: ExploreHideLibraryMode; label: string; chip: string }> = [
  { key: "library", label: "Hide all in my Library", chip: "Hide Library" },
  { key: "dropped", label: "Hide Dropped", chip: "Hide Dropped" },
  { key: "completed", label: "Hide Completed", chip: "Hide Completed" },
];

export const AI_DISCLOSURE_TAG_KEY = "ai_disclosure";

export type ExploreAiDisclosureMode = "all" | "human_only" | "human_verified";

export const AI_DISCLOSURE_OPTIONS: Array<{
  key: Exclude<ExploreAiDisclosureMode, "all">;
  label: string;
  chip: string;
}> = [
  { key: "human_only", label: "Hide AI-assisted/generated", chip: "Hide AI-assisted/generated" },
  { key: "human_verified", label: "Human Verified", chip: "Human Verified" },
];

export function getAiDisclosureFilter(query: ExploreQueryState): ExploreAiDisclosureMode {
  const raw = query.tags[AI_DISCLOSURE_TAG_KEY]?.[0];
  if (raw === "human_only" || raw === "human_verified") return raw;
  return "all";
}

export function setAiDisclosureFilter(
  query: ExploreQueryState,
  mode: ExploreAiDisclosureMode,
): ExploreQueryState {
  const nextTags = { ...query.tags };
  if (mode === "all") {
    delete nextTags[AI_DISCLOSURE_TAG_KEY];
  } else {
    nextTags[AI_DISCLOSURE_TAG_KEY] = [mode];
  }
  return { ...query, tags: nextTags };
}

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

function isDefaultChipToken(value: string): boolean {
  const v = value.trim().toLowerCase();
  return !v || v === "any" || v === "all" || v === "none";
}

/** Every filter the reader has on, as removable chips (toolbar order = modal order). */
export function activeChips(query: ExploreQueryState, schema: ExploreFiltersSchema | null): ActiveChip[] {
  const out: ActiveChip[] = [];
  for (const slug of query.genres) {
    if (isDefaultChipToken(slug)) continue;
    out.push({ key: `g-${slug}`, label: termName(schema?.genre_terms, slug), remove: (q) => ({ ...q, genres: without(q.genres, slug) }) });
  }
  for (const slug of query.excludedGenres) {
    if (isDefaultChipToken(slug)) continue;
    out.push({ key: `xg-${slug}`, label: termName(schema?.genre_terms, slug), out: true, remove: (q) => ({ ...q, excludedGenres: without(q.excludedGenres, slug) }) });
  }
  for (const [cat, slugs] of Object.entries(query.tags)) {
    if (cat === AI_DISCLOSURE_TAG_KEY) {
      const mode = getAiDisclosureFilter(query);
      if (mode !== "all") {
        const opt = AI_DISCLOSURE_OPTIONS.find((o) => o.key === mode);
        out.push({
          key: `ai-${mode}`,
          label: opt?.chip ?? mode,
          remove: (q) => setAiDisclosureFilter(q, "all"),
        });
      }
      continue;
    }
    for (const slug of slugs) {
      if (isDefaultChipToken(slug)) continue;
      out.push({ key: `t-${cat}-${slug}`, label: tagName(schema, cat, slug), remove: (q) => ({ ...q, tags: { ...q.tags, [cat]: without(q.tags[cat], slug) } }) });
    }
  }
  for (const [cat, slugs] of Object.entries(query.excludedTags)) {
    for (const slug of slugs) {
      if (isDefaultChipToken(slug)) continue;
      out.push({ key: `xt-${cat}-${slug}`, label: tagName(schema, cat, slug), out: true, remove: (q) => ({ ...q, excludedTags: { ...q.excludedTags, [cat]: without(q.excludedTags[cat], slug) } }) });
    }
  }
  for (const slug of query.storyCategories) {
    if (isDefaultChipToken(slug)) continue;
    out.push({ key: `c-${slug}`, label: termName(schema?.story_category_terms, slug), remove: (q) => ({ ...q, storyCategories: without(q.storyCategories, slug) }) });
  }
  if (query.shortStory) out.push({ key: "short", label: "Short stories", remove: (q) => ({ ...q, shortStory: false }) });
  for (const slug of query.status) {
    if (isDefaultChipToken(slug)) continue;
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
  for (const mode of query.hideLibrary ?? []) {
    const opt = HIDE_LIBRARY_OPTIONS.find((o) => o.key === mode);
    out.push({
      key: `hide-${mode}`,
      label: opt?.chip ?? `Hide ${mode}`,
      remove: (q) => ({
        ...q,
        hideLibrary: (q.hideLibrary ?? []).filter((m) => m !== mode),
      }),
    });
  }
  return out;
}

