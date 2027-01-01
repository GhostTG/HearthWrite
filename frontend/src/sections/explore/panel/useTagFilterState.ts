import { useMemo, useState } from "react";
import type { ExploreFiltersSchema, ExploreTerm } from "../../../types/explore";
import { CONTENT_FLAG, TAG_CATEGORY_ORDER, TAG_CHIP_CAP } from "../exploreFilterPanelHelpers";

export type TagSortMode = "popular" | "az";

export type GlobalTagMatch = {
  term: ExploreTerm;
  category: string;
  categoryLabel: string;
  isContentFlag: boolean;
};

export type TagFilterState = {
  tagCategories: Record<string, ExploreTerm[]>;
  tagLabels: Record<string, string>;
  tagNav: string[];
  activeTagCat: string;
  flagTerms: ExploreTerm[];
  tagTerms: ExploreTerm[];
  visibleTags: ExploreTerm[];
  hiddenTagCount: number;
  globalMatches: GlobalTagMatch[];
  isGlobalSearching: boolean;
  tagSort: TagSortMode;
  setTagSort: (mode: TagSortMode) => void;
  findPlaceholder: string;
  tagQ: string;
  setTagQ: (value: string) => void;
  tagsExpanded: boolean;
  setTagsExpanded: (update: (prev: boolean) => boolean) => void;
  selectTagCat: (key: string) => void;
};

function sortTerms(list: ExploreTerm[], mode: TagSortMode): ExploreTerm[] {
  return [...list].sort((a, b) => {
    if (mode === "popular") {
      const diff = (Number(b.count) || 0) - (Number(a.count) || 0);
      if (diff !== 0) return diff;
    }
    return a.name.localeCompare(b.name, undefined, { sensitivity: "base", numeric: true });
  });
}

/** Tag-tab state lives in the panel (not the section) so it survives section switches. */
export function useTagFilterState(schema: ExploreFiltersSchema | null): TagFilterState {
  const [tagQ, setTagQ] = useState("");
  const [tagsExpanded, setTagsExpanded] = useState(false);
  const [tagSort, setTagSort] = useState<TagSortMode>("popular");

  const tagCategories = useMemo(() => schema?.tag_categories ?? {}, [schema?.tag_categories]);
  const tagLabels = useMemo(() => schema?.tag_category_labels ?? {}, [schema?.tag_category_labels]);
  const allCatKeys = useMemo(() => {
    const ordered = TAG_CATEGORY_ORDER.filter((key) => (tagCategories[key]?.length ?? 0) > 0);
    const extras = Object.keys(tagCategories).filter(
      (key) => !ordered.includes(key as (typeof TAG_CATEGORY_ORDER)[number]) && (tagCategories[key]?.length ?? 0) > 0,
    );
    return [...ordered, ...extras];
  }, [tagCategories]);

  const tagNav = useMemo(() => allCatKeys.filter((key) => key !== CONTENT_FLAG), [allCatKeys]);
  const [tagCat, setTagCat] = useState(() => tagNav[0] ?? "");
  const activeTagCat = tagCat && tagNav.includes(tagCat) ? tagCat : (tagNav[0] ?? "");

  const flagTerms = useMemo(
    () => sortTerms(tagCategories[CONTENT_FLAG] ?? [], tagSort),
    [tagCategories, tagSort],
  );

  const normalizedQ = tagQ.trim().toLowerCase();
  const isGlobalSearching = normalizedQ.length > 0;

  /** Cross-category search across ALL 8 tag categories simultaneously with category badges. */
  const globalMatches = useMemo<GlobalTagMatch[]>(() => {
    if (!normalizedQ) return [];
    const hits: GlobalTagMatch[] = [];
    for (const cat of allCatKeys) {
      const catLabel = tagLabels[cat] || cat.replace(/_/g, " ");
      for (const term of tagCategories[cat] ?? []) {
        const nameLower = term.name.toLowerCase();
        const slugLower = term.slug.toLowerCase();
        if (nameLower.includes(normalizedQ) || slugLower.includes(normalizedQ)) {
          hits.push({
            term,
            category: cat,
            categoryLabel: catLabel,
            isContentFlag: cat === CONTENT_FLAG,
          });
        }
      }
    }
    return hits.sort((a, b) => {
      const aExact = a.term.name.toLowerCase() === normalizedQ ? 1 : 0;
      const bExact = b.term.name.toLowerCase() === normalizedQ ? 1 : 0;
      if (aExact !== bExact) return bExact - aExact;
      const aPref = a.term.name.toLowerCase().startsWith(normalizedQ) ? 1 : 0;
      const bPref = b.term.name.toLowerCase().startsWith(normalizedQ) ? 1 : 0;
      if (aPref !== bPref) return bPref - aPref;
      if (tagSort === "popular") {
        const diff = (Number(b.term.count) || 0) - (Number(a.term.count) || 0);
        if (diff !== 0) return diff;
      }
      return a.term.name.localeCompare(b.term.name, undefined, { sensitivity: "base", numeric: true });
    });
  }, [allCatKeys, normalizedQ, tagCategories, tagLabels, tagSort]);

  const tagTerms = useMemo(
    () => sortTerms(tagCategories[activeTagCat] ?? [], tagSort),
    [activeTagCat, tagCategories, tagSort],
  );
  const visibleTags = tagsExpanded ? tagTerms : tagTerms.slice(0, TAG_CHIP_CAP);
  const hiddenTagCount = isGlobalSearching ? 0 : Math.max(0, tagTerms.length - TAG_CHIP_CAP);
  const findPlaceholder = "Search all 8 tag categories (e.g. LitRPG, Found Family…)";

  const selectTagCat = (key: string) => {
    setTagCat(key);
    setTagsExpanded(false);
    setTagQ("");
  };

  return {
    tagCategories,
    tagLabels,
    tagNav,
    activeTagCat,
    flagTerms,
    tagTerms,
    visibleTags,
    hiddenTagCount,
    globalMatches,
    isGlobalSearching,
    tagSort,
    setTagSort,
    findPlaceholder,
    tagQ,
    setTagQ,
    tagsExpanded,
    setTagsExpanded,
    selectTagCat,
  };
}
