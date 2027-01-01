import { Chip, Group, Seg } from "../exploreFilterPanelBits";
import { CONTENT_FLAG, cycleTri, toggleInList } from "../exploreFilterPanelHelpers";
import type { ExploreTerm } from "../../../types/explore";
import type { SectionProps } from "./panelTypes";
import type { TagFilterState } from "./useTagFilterState";

export function TagsSection({
  draft,
  tagSummary,
  flagOut,
  tags,
  onChange,
}: Omit<SectionProps, "schema"> & { tagSummary: string; flagOut: number; tags: TagFilterState }) {
  const {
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
  } = tags;

  const toggleRegularTag = (category: string, slug: string) => {
    const next = cycleTri(draft.tags[category] ?? [], draft.excludedTags[category] ?? [], slug);
    onChange({
      ...draft,
      tags: { ...draft.tags, [category]: next.included },
      excludedTags: { ...draft.excludedTags, [category]: next.excluded },
    });
  };

  const toggleContentFlag = (slug: string) => {
    const excludedTags = { ...draft.excludedTags };
    excludedTags[CONTENT_FLAG] = toggleInList(excludedTags[CONTENT_FLAG], slug);
    /* Exclude-only: never put content flags in included tags. */
    const nextTags = { ...draft.tags };
    if (nextTags[CONTENT_FLAG]?.length) {
      nextTags[CONTENT_FLAG] = nextTags[CONTENT_FLAG].filter((s) => s !== slug);
    }
    onChange({ ...draft, tags: nextTags, excludedTags });
  };

  return (
    <>
      <Group
        title="Tags"
        summary={tagSummary}
        action={
          <Seg
            label="Tag order"
            value={tagSort}
            options={[
              { key: "popular", label: "Popular" },
              { key: "az", label: "A–Z" },
            ]}
            onChange={(mode) => setTagSort(mode === "az" ? "az" : "popular")}
          />
        }
      >
        {tagNav.length && !isGlobalSearching ? (
          <div className="hw-e7-panel__tabs" role="tablist" aria-label="Tag category">
            {tagNav.map((key) => {
              const count = tagCategories[key]?.length ?? 0;
              const selected = activeTagCat === key;
              return (
                <button
                  key={key}
                  type="button"
                  role="tab"
                  aria-selected={selected}
                  className={selected ? "is-on" : undefined}
                  onClick={() => selectTagCat(key)}
                >
                  {tagLabels[key] || key.replace(/_/g, " ")}
                  {count > 0 ? <em>{count}</em> : null}
                </button>
              );
            })}
          </div>
        ) : null}
        <div className="hw-e7-panel__trow">
          <label className="hw-e7-panel__find">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
              <circle cx="11" cy="11" r="6.5" />
              <path d="M16 16l4 4" />
            </svg>
            <input
              value={tagQ}
              placeholder={findPlaceholder}
              onChange={(event) => setTagQ(event.target.value)}
            />
          </label>
          <Seg
            label="Tag match"
            value={draft.tagMatchMode === "all" ? "all" : "any"}
            options={[
              { key: "any", label: "Any" },
              { key: "all", label: "All" },
            ]}
            onChange={(tagMatchMode) =>
              onChange({ ...draft, tagMatchMode: tagMatchMode === "all" ? "all" : "any" })
            }
          />
        </div>

        {isGlobalSearching ? (
          <div className="hw-e7-panel__global-hits">
            <p className="hw-e7-panel__global-meta">
              {globalMatches.length === 0
                ? `No tags matching “${tagQ.trim()}” across all categories.`
                : `Showing ${globalMatches.length} matching ${globalMatches.length === 1 ? "tag" : "tags"} across all categories`}
            </p>
            <div className="hw-e7-panel__chips">
              {globalMatches.map(({ term, category, categoryLabel, isContentFlag }) => {
                const on = !isContentFlag && (draft.tags[category] ?? []).includes(term.slug);
                const out = (draft.excludedTags[category] ?? []).includes(term.slug);
                const countStr = (term.count ?? 0) > 0 ? ` · ${term.count}` : "";
                return (
                  <Chip
                    key={`${category}-${term.slug}`}
                    label={term.name}
                    hint={`${categoryLabel}${countStr}`}
                    on={on}
                    out={out}
                    ariaLabel={
                      isContentFlag
                        ? out
                          ? `${term.name} (${categoryLabel}), excluded`
                          : `Exclude ${term.name} (${categoryLabel})`
                        : out
                          ? `${term.name} (${categoryLabel}), excluded`
                          : `${term.name} (${categoryLabel})`
                    }
                    onClick={() =>
                      isContentFlag ? toggleContentFlag(term.slug) : toggleRegularTag(category, term.slug)
                    }
                  />
                );
              })}
            </div>
          </div>
        ) : (
          <>
            <div className="hw-e7-panel__chips">
              {visibleTags.map((term) => {
                const on = (draft.tags[activeTagCat] ?? []).includes(term.slug);
                const out = (draft.excludedTags[activeTagCat] ?? []).includes(term.slug);
                const countHint = (term.count ?? 0) > 0 ? String(term.count) : undefined;
                return (
                  <Chip
                    key={term.slug}
                    label={term.name}
                    hint={countHint}
                    on={on}
                    out={out}
                    onClick={() => toggleRegularTag(activeTagCat, term.slug)}
                  />
                );
              })}
            </div>
            {hiddenTagCount > 0 ? (
              <button
                type="button"
                className="hw-e7-panel__more"
                onClick={() => setTagsExpanded((v) => !v)}
              >
                {tagsExpanded ? "Show fewer" : `Show all ${tagTerms.length}`}
              </button>
            ) : null}
          </>
        )}
      </Group>

      <Group title="Mature Content" summary={flagOut ? `${flagOut} hidden` : "Any"}>
        <div className="hw-e7-panel__chips">
          {flagTerms.map((term: ExploreTerm) => {
            const out = (draft.excludedTags[CONTENT_FLAG] ?? []).includes(term.slug);
            return (
              <Chip
                key={term.slug}
                label={term.name}
                hint={(term.count ?? 0) > 0 ? String(term.count) : undefined}
                out={out}
                ariaLabel={out ? `${term.name}, excluded` : `Exclude ${term.name}`}
                onClick={() => toggleContentFlag(term.slug)}
              />
            );
          })}
        </div>
      </Group>
    </>
  );
}
