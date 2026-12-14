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
    findPlaceholder,
    tagQ,
    setTagQ,
    tagsExpanded,
    setTagsExpanded,
    selectTagCat,
  } = tags;
  return (
    <>
      <Group title="Tags" summary={tagSummary}>
        {tagNav.length ? (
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
                  onClick={() => {
                              selectTagCat(key);
                  }}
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
        <div className="hw-e7-panel__chips">
          {visibleTags.map((term) => {
            const on = (draft.tags[activeTagCat] ?? []).includes(term.slug);
            const out = (draft.excludedTags[activeTagCat] ?? []).includes(term.slug);
            return (
              <Chip
                key={term.slug}
                label={term.name}
                on={on}
                out={out}
                onClick={() => {
                  const next = cycleTri(
                    draft.tags[activeTagCat] ?? [],
                    draft.excludedTags[activeTagCat] ?? [],
                    term.slug,
                  );
                  onChange({
                    ...draft,
                    tags: { ...draft.tags, [activeTagCat]: next.included },
                    excludedTags: { ...draft.excludedTags, [activeTagCat]: next.excluded },
                  });
                }}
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
      </Group>

      <Group title="Mature Content" summary={flagOut ? `${flagOut} hidden` : "Any"}>
        <div className="hw-e7-panel__chips">
          {flagTerms.map((term: ExploreTerm) => {
            const out = (draft.excludedTags[CONTENT_FLAG] ?? []).includes(term.slug);
            return (
              <Chip
                key={term.slug}
                label={term.name}
                out={out}
                ariaLabel={out ? `${term.name}, excluded` : `Exclude ${term.name}`}
                onClick={() => {
                  const excludedTags = { ...draft.excludedTags };
                  excludedTags[CONTENT_FLAG] = toggleInList(excludedTags[CONTENT_FLAG], term.slug);
                  /* Exclude-only: never put content flags in included tags. */
                  const tags = { ...draft.tags };
                  if (tags[CONTENT_FLAG]?.length) {
                    tags[CONTENT_FLAG] = tags[CONTENT_FLAG].filter((s) => s !== term.slug);
                  }
                  onChange({ ...draft, tags, excludedTags });
                }}
              />
            );
          })}
        </div>
      </Group>
    </>
  );
}
