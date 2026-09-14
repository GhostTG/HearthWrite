import { useEffect, useId, useMemo, useState, type MouseEvent } from "react";
import { createPortal } from "react-dom";
import { Button } from "../../primitives/Button";
import { Text } from "../../primitives/Text";
import type {
  ExploreFiltersSchema,
  ExploreLengthPreset,
  ExploreQueryState,
  ExploreTerm,
} from "../../types/explore";
import "./explore-filters-modal.css";

type FilterTab = "basics" | "genres" | "tags" | "quality";

type ExploreFiltersModalProps = {
  open: boolean;
  draft: ExploreQueryState;
  schema: ExploreFiltersSchema | null;
  onClose: () => void;
  onChange: (next: ExploreQueryState) => void;
  onApply: () => void;
  onReset: () => void;
};

const LENGTH_OPTIONS: { value: ExploreLengthPreset; label: string; hint: string }[] = [
  { value: "short", label: "Short", hint: "<50k" },
  { value: "medium", label: "Medium", hint: "50k–200k" },
  { value: "long", label: "Long", hint: "200k+" },
];

const TAG_CATEGORY_ORDER = [
  "trope",
  "setting",
  "protagonist",
  "theme",
  "tone",
  "narrative_style",
  "content_flag",
  "mechanic",
] as const;

function toggleInList(list: string[], value: string): string[] {
  return list.includes(value) ? list.filter((v) => v !== value) : [...list, value];
}

/** Legacy explore cycle: neutral → include → exclude → neutral */
type TriChipState = "neutral" | "include" | "exclude";

function getTriState(included: string[], excluded: string[], slug: string): TriChipState {
  if (included.includes(slug)) return "include";
  if (excluded.includes(slug)) return "exclude";
  return "neutral";
}

function cycleTriLists(
  included: string[],
  excluded: string[],
  slug: string,
): { included: string[]; excluded: string[] } {
  const inInc = included.includes(slug);
  const inExc = excluded.includes(slug);
  if (inInc) {
    return {
      included: included.filter((v) => v !== slug),
      excluded: inExc ? excluded : [...excluded, slug],
    };
  }
  if (inExc) {
    return {
      included,
      excluded: excluded.filter((v) => v !== slug),
    };
  }
  return {
    included: [...included, slug],
    excluded: excluded.filter((v) => v !== slug),
  };
}

/** Keep keyboard focus; skip sticky mouse :focus so theme btn-bg cannot flash */
function suppressMouseFocus(e: MouseEvent) {
  if (e.button === 0) e.preventDefault();
}

function MatchToggle({
  value,
  onChange,
  label,
}: {
  value: "any" | "all";
  onChange: (next: "any" | "all") => void;
  label: string;
}) {
  return (
    <div className="hw-explore-filters-modal__match" role="group" aria-label={label} title="OR = any selected. AND = all selected.">
      <button
        type="button"
        className={value === "any" ? "is-active" : ""}
        aria-pressed={value === "any"}
        onClick={() => onChange("any")}
      >
        OR
      </button>
      <button
        type="button"
        className={value === "all" ? "is-active" : ""}
        aria-pressed={value === "all"}
        onClick={() => onChange("all")}
      >
        AND
      </button>
    </div>
  );
}

function FilterSearchField({
  value,
  onChange,
  placeholder,
}: {
  value: string;
  onChange: (next: string) => void;
  placeholder: string;
}) {
  return (
    <label className="hw-explore-filters-modal__search-wrap">
      <span className="hw-explore-filters-modal__search-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="16" height="16">
          <circle cx="10.5" cy="10.5" r="6.25" fill="none" stroke="currentColor" strokeWidth="1.8" />
          <path d="M15.4 15.4 20 20" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" />
        </svg>
      </span>
      <input
        type="search"
        className="hw-explore-filters-modal__search"
        value={value}
        placeholder={placeholder}
        onChange={(e) => onChange(e.target.value)}
      />
      {value ? (
        <button
          type="button"
          className="hw-explore-filters-modal__search-clear"
          aria-label="Clear search"
          onClick={() => onChange("")}
        >
          ×
        </button>
      ) : null}
    </label>
  );
}

function StarRating({ value }: { value: number }) {
  const pct = Math.max(0, Math.min(100, (value / 5) * 100));
  return (
    <div className="hw-explore-filters-modal__stars" aria-hidden="true">
      <span className="hw-explore-filters-modal__stars-track">★★★★★</span>
      <span className="hw-explore-filters-modal__stars-fill" style={{ width: `${pct}%` }}>
        ★★★★★
      </span>
    </div>
  );
}

function ChipGrid({
  terms,
  included,
  excluded = [],
  onCycle,
  allowExclude = false,
  emptyLabel = "No matches",
}: {
  terms: ExploreTerm[];
  included: string[];
  excluded?: string[];
  onCycle: (slug: string) => void;
  allowExclude?: boolean;
  emptyLabel?: string;
}) {
  if (!terms.length) {
    return (
      <Text variant="meta" as="p" className="hw-explore-filters-modal__empty-chips">
        {emptyLabel}
      </Text>
    );
  }
  return (
    <div className="hw-explore-filters-modal__chips">
      {terms.map((term) => {
        const state = allowExclude
          ? getTriState(included, excluded, term.slug)
          : included.includes(term.slug)
            ? "include"
            : "neutral";
        const className = [
          "hw-explore-filters-modal__chip",
          state === "include" ? "is-included" : "",
          state === "exclude" ? "is-excluded" : "",
        ]
          .filter(Boolean)
          .join(" ");
        const ariaLabel =
          state === "include"
            ? `${term.name}, included. Click to exclude.`
            : state === "exclude"
              ? `${term.name}, excluded. Click to clear.`
              : allowExclude
                ? `${term.name}. Click to include.`
                : term.name;
        return (
          <button
            key={term.slug}
            type="button"
            className={className}
            data-state={state}
            aria-pressed={state !== "neutral"}
            aria-label={allowExclude ? ariaLabel : undefined}
            title={
              allowExclude
                ? state === "include"
                  ? "Included — click to exclude"
                  : state === "exclude"
                    ? "Excluded — click to clear"
                    : "Click to include"
                : undefined
            }
            onClick={() => onCycle(term.slug)}
            onMouseDown={suppressMouseFocus}
          >
            {state === "include" ? (
              <span className="hw-explore-filters-modal__chip-check" aria-hidden="true">
                ✓
              </span>
            ) : null}
            {state === "exclude" ? (
              <span className="hw-explore-filters-modal__chip-exclude" aria-hidden="true">
                ✕
              </span>
            ) : null}
            {term.name}
          </button>
        );
      })}
    </div>
  );
}

export function ExploreFiltersModal({
  open,
  draft,
  schema,
  onClose,
  onChange,
  onApply,
  onReset,
}: ExploreFiltersModalProps) {
  const titleId = useId();
  const [tab, setTab] = useState<FilterTab>("basics");
  const [genreSearch, setGenreSearch] = useState("");
  const [tagSearch, setTagSearch] = useState("");
  const [tagCat, setTagCat] = useState<string>("all");

  useEffect(() => {
    if (!open) return;
    const prev = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    document.documentElement.classList.add("hw-explore-filters-open");
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") onClose();
    };
    window.addEventListener("keydown", onKey);
    return () => {
      document.body.style.overflow = prev;
      document.documentElement.classList.remove("hw-explore-filters-open");
      window.removeEventListener("keydown", onKey);
    };
  }, [open, onClose]);

  useEffect(() => {
    if (open) {
      setTab("basics");
      setGenreSearch("");
      setTagSearch("");
      setTagCat("all");
    }
  }, [open]);

  const genres = schema?.genre_terms ?? [];
  const statuses = schema?.status_terms ?? [];
  const categories = schema?.story_category_terms ?? [];
  const tagCategories = schema?.tag_categories ?? {};
  const tagLabels = schema?.tag_category_labels ?? {};

  const tagNav = useMemo(() => {
    const keys = TAG_CATEGORY_ORDER.filter((k) => (tagCategories[k]?.length ?? 0) > 0);
    const extras = Object.keys(tagCategories).filter((k) => !keys.includes(k as (typeof TAG_CATEGORY_ORDER)[number]));
    return [...keys, ...extras];
  }, [tagCategories]);

  const filteredGenres = useMemo(() => {
    const q = genreSearch.trim().toLowerCase();
    if (!q) return genres;
    return genres.filter((t) => t.name.toLowerCase().includes(q) || t.slug.includes(q));
  }, [genreSearch, genres]);

  const selectedTagCount = useMemo(() => {
    const included = Object.values(draft.tags).reduce((n, list) => n + list.length, 0);
    const excluded = Object.values(draft.excludedTags).reduce((n, list) => n + list.length, 0);
    return included + excluded;
  }, [draft.excludedTags, draft.tags]);

  const selectedGenreCount = draft.genres.length + draft.excludedGenres.length;

  const visibleTagSections = useMemo(() => {
    const q = tagSearch.trim().toLowerCase();
    const keys = tagCat === "all" ? tagNav : tagNav.filter((k) => k === tagCat);
    return keys
      .map((key) => {
        const terms = (tagCategories[key] ?? []).filter((t) => {
          if (!q) return true;
          return t.name.toLowerCase().includes(q) || t.slug.includes(q);
        });
        return { key, terms, label: tagLabels[key] || key.replace(/_/g, " ") };
      })
      .filter((s) => s.terms.length > 0);
  }, [tagCat, tagCategories, tagLabels, tagNav, tagSearch]);

  if (!open || typeof document === "undefined") return null;

  const cycleTagsForCat = (cat: string, slug: string) => {
    const next = cycleTriLists(draft.tags[cat] ?? [], draft.excludedTags[cat] ?? [], slug);
    onChange({
      ...draft,
      tags: { ...draft.tags, [cat]: next.included },
      excludedTags: { ...draft.excludedTags, [cat]: next.excluded },
    });
  };

  const clearTags = () => {
    onChange({ ...draft, tags: {}, excludedTags: {}, tagMatchMode: "any" });
  };

  const clearGenres = () => {
    onChange({ ...draft, genres: [], excludedGenres: [], genreMatchMode: "any" });
  };

  const tagNavCount = (key: string) =>
    (draft.tags[key]?.length ?? 0) + (draft.excludedTags[key]?.length ?? 0);

  return createPortal(
    <div className="hw-explore-filters-modal" role="presentation">
      <button
        type="button"
        className="hw-explore-filters-modal__backdrop"
        aria-label="Close filters"
        onClick={onClose}
      />
      <div
        className="hw-explore-filters-modal__panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
      >
        <header className="hw-explore-filters-modal__head">
          <div>
            <Text variant="title" as="h2" id={titleId}>
              Refine search
            </Text>
            <Text variant="meta" as="p">
              Narrow by genre, tags, length, rating, and update pace.
            </Text>
          </div>
          <div className="hw-explore-filters-modal__head-actions">
            <Button variant="link" size="small" onClick={onReset}>
              Reset all
            </Button>
            <button
              type="button"
              className="hw-explore-filters-modal__close"
              onClick={onClose}
              aria-label="Close filters"
            >
              ×
            </button>
          </div>
        </header>

        <nav className="hw-explore-filters-modal__tabs" aria-label="Filter sections">
          {(
            [
              ["basics", "Basics"],
              ["genres", "Genres"],
              ["tags", "Tags"],
              ["quality", "Quality"],
            ] as [FilterTab, string][]
          ).map(([id, label]) => (
            <button
              key={id}
              type="button"
              className={`hw-explore-filters-modal__tab${tab === id ? " is-active" : ""}`}
              aria-selected={tab === id}
              onClick={() => setTab(id)}
            >
              {label}
              {id === "genres" && selectedGenreCount > 0 ? (
                <span className="hw-explore-filters-modal__tab-count">{selectedGenreCount}</span>
              ) : null}
              {id === "tags" && selectedTagCount > 0 ? (
                <span className="hw-explore-filters-modal__tab-count">{selectedTagCount}</span>
              ) : null}
            </button>
          ))}
        </nav>

        <div className="hw-explore-filters-modal__body">
          {tab === "basics" ? (
            <>
              {categories.length ? (
                <section className="hw-explore-filters-modal__block">
                  <Text variant="label" as="h3">
                    Story type
                  </Text>
                  <Text variant="meta" as="p" className="hw-explore-filters-modal__hint">
                    Match stories of any selected type.
                  </Text>
                  <div className="hw-explore-filters-modal__chips">
                    {categories.map((term) => (
                      <button
                        key={term.slug}
                        type="button"
                        className={`hw-explore-filters-modal__chip${draft.storyCategories.includes(term.slug) ? " is-active" : ""}`}
                        aria-pressed={draft.storyCategories.includes(term.slug)}
                        onMouseDown={suppressMouseFocus}
                        onClick={() =>
                          onChange({
                            ...draft,
                            storyCategories: toggleInList(draft.storyCategories, term.slug),
                          })
                        }
                      >
                        {term.name}
                      </button>
                    ))}
                  </div>
                </section>
              ) : null}

              {statuses.length ? (
                <section className="hw-explore-filters-modal__block">
                  <Text variant="label" as="h3">
                    Status
                  </Text>
                  <div className="hw-explore-filters-modal__chips">
                    {statuses.map((term) => (
                      <button
                        key={term.slug}
                        type="button"
                        className={`hw-explore-filters-modal__chip${draft.status.includes(term.slug) ? " is-active" : ""}`}
                        aria-pressed={draft.status.includes(term.slug)}
                        onMouseDown={suppressMouseFocus}
                        onClick={() =>
                          onChange({ ...draft, status: toggleInList(draft.status, term.slug) })
                        }
                      >
                        {term.name}
                      </button>
                    ))}
                  </div>
                </section>
              ) : null}

              <section className="hw-explore-filters-modal__block">
                <Text variant="label" as="h3">
                  Length
                </Text>
                <Text variant="meta" as="p" className="hw-explore-filters-modal__hint">
                  Pick any combination — stories matching any selected length are included.
                </Text>
                <div className="hw-explore-filters-modal__chips">
                  {LENGTH_OPTIONS.map((opt) => (
                    <button
                      key={opt.value}
                      type="button"
                      className={`hw-explore-filters-modal__chip hw-explore-filters-modal__chip--length${draft.lengths.includes(opt.value) ? " is-active" : ""}`}
                      aria-pressed={draft.lengths.includes(opt.value)}
                      onMouseDown={suppressMouseFocus}
                      onClick={() =>
                        onChange({
                          ...draft,
                          lengths: toggleInList(draft.lengths, opt.value) as ExploreLengthPreset[],
                        })
                      }
                    >
                      <span className="hw-explore-filters-modal__len-t">{opt.label}</span>
                      <span className="hw-explore-filters-modal__len-s">{opt.hint}</span>
                    </button>
                  ))}
                </div>
              </section>

              <section className="hw-explore-filters-modal__block">
                <label className="hw-explore-filters-modal__check">
                  <input
                    type="checkbox"
                    checked={draft.shortStory}
                    onChange={(e) => onChange({ ...draft, shortStory: e.target.checked })}
                  />
                  Short stories only
                </label>
              </section>
            </>
          ) : null}

          {tab === "genres" ? (
            <section className="hw-explore-filters-modal__block hw-explore-filters-modal__block--stretch">
              <div className="hw-explore-filters-modal__toolbar">
                <MatchToggle
                  value={draft.genreMatchMode}
                  label="Genre match mode"
                  onChange={(genreMatchMode) => onChange({ ...draft, genreMatchMode })}
                />
                <FilterSearchField
                  value={genreSearch}
                  placeholder="Search genres…"
                  onChange={setGenreSearch}
                />
                {selectedGenreCount ? (
                  <Button variant="link" size="small" onClick={clearGenres}>
                    Clear
                  </Button>
                ) : null}
              </div>
              <Text variant="meta" as="p" className="hw-explore-filters-modal__hint">
                Click once to include, again to exclude, again to clear.
              </Text>
              <ChipGrid
                terms={filteredGenres}
                included={draft.genres}
                excluded={draft.excludedGenres}
                allowExclude
                onCycle={(slug) => {
                  const next = cycleTriLists(draft.genres, draft.excludedGenres, slug);
                  onChange({
                    ...draft,
                    genres: next.included,
                    excludedGenres: next.excluded,
                  });
                }}
                emptyLabel="No genres match your search"
              />
            </section>
          ) : null}

          {tab === "tags" ? (
            <div className="hw-explore-filters-modal__tags-layout">
              <aside className="hw-explore-filters-modal__tags-nav">
                <div className="hw-explore-filters-modal__tags-nav-head">
                  <strong>{selectedTagCount}</strong>
                  <span>Tag filters</span>
                </div>
                <button
                  type="button"
                  className={`hw-explore-filters-modal__tags-nav-item${tagCat === "all" ? " is-active" : ""}`}
                  onClick={() => setTagCat("all")}
                >
                  All tags
                </button>
                {tagNav.map((key) => (
                  <button
                    key={key}
                    type="button"
                    className={`hw-explore-filters-modal__tags-nav-item${tagCat === key ? " is-active" : ""}`}
                    onClick={() => setTagCat(key)}
                  >
                    {tagLabels[key] || key.replace(/_/g, " ")}
                    {tagNavCount(key) > 0 ? <span>{tagNavCount(key)}</span> : null}
                  </button>
                ))}
              </aside>
              <div className="hw-explore-filters-modal__tags-main">
                <div className="hw-explore-filters-modal__toolbar">
                  <MatchToggle
                    value={draft.tagMatchMode}
                    label="Tag match mode"
                    onChange={(tagMatchMode) => onChange({ ...draft, tagMatchMode })}
                  />
                  <FilterSearchField
                    value={tagSearch}
                    placeholder="Search tags…"
                    onChange={setTagSearch}
                  />
                  {selectedTagCount ? (
                    <Button variant="link" size="small" onClick={clearTags}>
                      Clear
                    </Button>
                  ) : null}
                </div>
                <Text variant="meta" as="p" className="hw-explore-filters-modal__hint">
                  Click once to include, again to exclude, again to clear.
                </Text>
                {visibleTagSections.length === 0 ? (
                  <Text variant="meta" as="p" className="hw-explore-filters-modal__empty-chips">
                    No tags available yet
                  </Text>
                ) : (
                  visibleTagSections.map((section) => (
                    <section key={section.key} className="hw-explore-filters-modal__tag-section">
                      <Text variant="label" as="h3">
                        {section.label}
                      </Text>
                      <ChipGrid
                        terms={section.terms}
                        included={draft.tags[section.key] ?? []}
                        excluded={draft.excludedTags[section.key] ?? []}
                        allowExclude
                        onCycle={(slug) => cycleTagsForCat(section.key, slug)}
                      />
                    </section>
                  ))
                )}
              </div>
            </div>
          ) : null}

          {tab === "quality" ? (
            <>
              <section className="hw-explore-filters-modal__block">
                <div className="hw-explore-filters-modal__slider-head">
                  <Text variant="label" as="h3">
                    Minimum rating
                  </Text>
                  <strong>
                    {draft.ratingMin > 0 ? draft.ratingMin.toFixed(1) : "Any"}
                  </strong>
                </div>
                <div className="hw-explore-filters-modal__rating-row">
                  <StarRating value={draft.ratingMin} />
                  <input
                    type="range"
                    className="hw-explore-filters-modal__range"
                    min={0}
                    max={5}
                    step={0.1}
                    value={draft.ratingMin}
                    aria-label="Minimum rating"
                    onChange={(e) =>
                      onChange({ ...draft, ratingMin: Number(e.target.value) })
                    }
                  />
                </div>
              </section>

              <section className="hw-explore-filters-modal__block">
                <div className="hw-explore-filters-modal__slider-head">
                  <Text variant="label" as="h3">
                    Updates / week
                  </Text>
                  <strong>{draft.updatesMin > 0 ? draft.updatesMin : "Any"}</strong>
                </div>
                <input
                  type="range"
                  className="hw-explore-filters-modal__range"
                  min={0}
                  max={14}
                  step={1}
                  value={draft.updatesMin}
                  aria-label="Minimum updates per week"
                  onChange={(e) =>
                    onChange({ ...draft, updatesMin: Number(e.target.value) })
                  }
                />
              </section>
            </>
          ) : null}
        </div>

        <footer className="hw-explore-filters-modal__foot">
          <Button
            variant="primary"
            size="lg"
            className="hw-explore-filters-modal__apply"
            onClick={onApply}
          >
            Apply filters
          </Button>
        </footer>
      </div>
    </div>,
    document.body,
  );
}
