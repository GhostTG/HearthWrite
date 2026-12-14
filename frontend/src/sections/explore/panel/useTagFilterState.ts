import { useMemo, useState } from "react";
import type { ExploreFiltersSchema, ExploreTerm } from "../../../types/explore";
import { CONTENT_FLAG, TAG_CATEGORY_ORDER, TAG_CHIP_CAP } from "../exploreFilterPanelHelpers";

export type TagFilterState = {
  tagCategories: Record<string, ExploreTerm[]>;
  tagLabels: Record<string, string>;
  tagNav: string[];
  activeTagCat: string;
  flagTerms: ExploreTerm[];
  tagTerms: ExploreTerm[];
  visibleTags: ExploreTerm[];
  hiddenTagCount: number;
  findPlaceholder: string;
  tagQ: string;
  setTagQ: (value: string) => void;
  tagsExpanded: boolean;
  setTagsExpanded: (update: (prev: boolean) => boolean) => void;
  selectTagCat: (key: string) => void;
};

/** Tag-tab state lives in the panel (not the section) so it survives section switches. */
export function useTagFilterState(schema: ExploreFiltersSchema | null): TagFilterState {
  const [tagQ, setTagQ] = useState("");
  const [tagsExpanded, setTagsExpanded] = useState(false);
  const tagCategories = useMemo(() => schema?.tag_categories ?? {}, [schema?.tag_categories]);
  const tagLabels = schema?.tag_category_labels ?? {};
  const tagNav = useMemo(() => {
    const keys = TAG_CATEGORY_ORDER.filter((key) => (tagCategories[key]?.length ?? 0) > 0);
    const extras = Object.keys(tagCategories).filter(
      (key) => !keys.includes(key as (typeof TAG_CATEGORY_ORDER)[number]) && (tagCategories[key]?.length ?? 0) > 0,
    );
    return [...keys, ...extras].filter((key) => key !== CONTENT_FLAG);
  }, [tagCategories]);
  const [tagCat, setTagCat] = useState(() => tagNav[0] ?? "");
  const activeTagCat = tagCat && tagNav.includes(tagCat) ? tagCat : (tagNav[0] ?? "");

  const flagTerms = tagCategories[CONTENT_FLAG] ?? [];
  const tagTerms = (tagCategories[activeTagCat] ?? []).filter((term) => {
    const q = tagQ.trim().toLowerCase();
    if (!q) return true;
    return term.name.toLowerCase().includes(q) || term.slug.includes(q);
  });
  const visibleTags = tagsExpanded ? tagTerms : tagTerms.slice(0, TAG_CHIP_CAP);
  const hiddenTagCount = Math.max(0, tagTerms.length - TAG_CHIP_CAP);
  const findPlaceholder =
    activeTagCat && tagLabels[activeTagCat]
      ? `Find a ${(tagLabels[activeTagCat] || "tag").replace(/s$/i, "").toLowerCase()}`
      : "Find a tag";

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
    findPlaceholder,
    tagQ,
    setTagQ,
    tagsExpanded,
    setTagsExpanded,
    selectTagCat,
  };
}
