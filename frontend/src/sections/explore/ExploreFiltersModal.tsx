import { useEffect, useId, useMemo, useState, type ReactNode } from "react";
import { createPortal } from "react-dom";
import type {
  ExploreFiltersSchema,
  ExploreLengthPreset,
  ExploreQueryState,
  ExploreTerm,
} from "../../types/explore";
import {
  LANGUAGE_OPTIONS,
  LENGTH_OPTIONS,
  MATURITY_OPTIONS,
  UPDATED_OPTIONS,
  compactWords,
  termName,
} from "./room/exploreRoomLabels";
import "./shelf/explore-shelf.css";

type ExploreFiltersModalProps = {
  open: boolean;
  draft: ExploreQueryState;
  schema: ExploreFiltersSchema | null;
  matchCount: number | null;
  matchPending: boolean;
  onClose: () => void;
  onChange: (next: ExploreQueryState) => void;
  onApply: () => void;
  onReset: () => void;
};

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

function toggleInList(list: string[] | undefined, value: string): string[] {
  const current = list ?? [];
  return current.includes(value) ? current.filter((v) => v !== value) : [...current, value];
}

function cycleTri(included: string[], excluded: string[], slug: string): { included: string[]; excluded: string[] } {
  if (included.includes(slug)) {
    return { included: included.filter((v) => v !== slug), excluded: [...excluded.filter((v) => v !== slug), slug] };
  }
  if (excluded.includes(slug)) {
    return { included, excluded: excluded.filter((v) => v !== slug) };
  }
  return { included: [...included, slug], excluded: excluded.filter((v) => v !== slug) };
}

function joinSummary(parts: string[]): string {
  if (!parts.length) return "Any";
  if (parts.length <= 2) return parts.join(", ");
  return `${parts[0]} +${parts.length - 1}`;
}

function Caret() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" aria-hidden="true">
      <path d="M7 10l5 5 5-5" />
    </svg>
  );
}

function CloseIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" aria-hidden="true">
      <path d="M6 6l12 12M18 6L6 18" />
    </svg>
  );
}

function Check() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" aria-hidden="true">
      <path d="M5 12.5l4.2 4.2L19 7" />
    </svg>
  );
}

function Row({
  id,
  label,
  summary,
  active,
  open,
  onToggle,
  children,
}: {
  id: string;
  label: string;
  summary: string;
  active: boolean;
  open: boolean;
  onToggle: () => void;
  children: ReactNode;
}) {
  return (
    <div className={`hw-e7-ar${open ? " is-open" : ""}${active ? " is-act" : ""}`}>
      <button
        type="button"
        className="hw-e7-ah hw-e7-hit"
        aria-expanded={open}
        aria-controls={id}
        onClick={onToggle}
      >
        <i className="hw-e7-dot" hidden={!active} />
        <span>{label}</span>
        <span className="hw-e7-sv">{summary}</span>
        <Caret />
      </button>
      <div className="hw-e7-ab" id={id}>
        {children}
      </div>
    </div>
  );
}

function TriChips({
  terms,
  included,
  excluded,
  onCycle,
}: {
  terms: ExploreTerm[];
  included: string[];
  excluded: string[];
  onCycle: (slug: string) => void;
}) {
  if (!terms.length) return <p className="hw-e7-hint">Nothing matches.</p>;
  return (
    <div className="hw-e7-opts">
      {terms.map((term) => {
        const on = included.includes(term.slug);
        const out = excluded.includes(term.slug);
        return (
          <button
            key={term.slug}
            type="button"
            className={`hw-e7-opt hw-e7-hit${on ? " is-on" : ""}${out ? " is-out" : ""}`}
            aria-pressed={on || out}
            onClick={() => onCycle(term.slug)}
          >
            <span>{term.name}</span>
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
  matchCount,
  matchPending,
  onClose,
  onChange,
  onApply,
  onReset,
}: ExploreFiltersModalProps) {
  const titleId = useId();
  const dialogId = useId();
  const [openRows, setOpenRows] = useState<Record<string, boolean>>({});
  const [genreQ, setGenreQ] = useState("");
  const [tagQ, setTagQ] = useState("");
  const [tagCat, setTagCat] = useState("");

  useEffect(() => {
    if (!open) return undefined;
    const prev = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") onClose();
    };
    window.addEventListener("keydown", onKey);
    document.getElementById(dialogId)?.focus();
    return () => {
      document.body.style.overflow = prev;
      window.removeEventListener("keydown", onKey);
    };
  }, [dialogId, open, onClose]);

  useEffect(() => {
    if (!open) return;
    setGenreQ("");
    setTagQ("");
    setOpenRows({
      genre: draft.genres.length + draft.excludedGenres.length > 0,
      status: draft.status.length > 0,
      tags: Object.values(draft.tags).some((l) => l.length) || Object.values(draft.excludedTags).some((l) => l.length),
      length: draft.lengths.length > 0 || (draft.lengthMin ?? 0) > 0 || (draft.lengthMax ?? 0) > 0,
      rating: draft.ratingMin > 0,
      pace: draft.updatesMin > 0,
      updated: Boolean(draft.updatedWithin),
      maturity: (draft.contentRatings?.length ?? 0) > 0,
      type: draft.storyCategories.length > 0 || draft.shortStory,
      language: (draft.languages?.length ?? 0) > 0,
    });
    // Open the rows that already have a value. Later edits keep the user's open/closed choice.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  const tagCategories = schema?.tag_categories ?? {};
  const tagLabels = schema?.tag_category_labels ?? {};
  const tagNav = useMemo(() => {
    const keys = TAG_CATEGORY_ORDER.filter((key) => (tagCategories[key]?.length ?? 0) > 0);
    const extras = Object.keys(tagCategories).filter(
      (key) => !keys.includes(key as (typeof TAG_CATEGORY_ORDER)[number]) && (tagCategories[key]?.length ?? 0) > 0,
    );
    return [...keys, ...extras];
  }, [tagCategories]);

  useEffect(() => {
    if (!tagCat && tagNav.length) setTagCat(tagNav[0]);
  }, [tagCat, tagNav]);

  if (!open || typeof document === "undefined") return null;

  const genres = (schema?.genre_terms ?? []).filter((term) => {
    const q = genreQ.trim().toLowerCase();
    if (!q) return true;
    return term.name.toLowerCase().includes(q) || term.slug.includes(q);
  });
  const tagTerms = (tagCategories[tagCat] ?? []).filter((term) => {
    const q = tagQ.trim().toLowerCase();
    if (!q) return true;
    return term.name.toLowerCase().includes(q) || term.slug.includes(q);
  });

  const genreSummary = joinSummary([
    ...draft.genres.map((slug) => termName(schema?.genre_terms, slug)),
    ...draft.excludedGenres.map((slug) => `${termName(schema?.genre_terms, slug)} out`),
  ]);
  const tagNames = [
    ...Object.entries(draft.tags).flatMap(([cat, slugs]) => slugs.map((slug) => termName(tagCategories[cat], slug))),
    ...Object.entries(draft.excludedTags).flatMap(([cat, slugs]) =>
      slugs.map((slug) => `${termName(tagCategories[cat], slug)} out`),
    ),
  ];
  const lengthSummary = draft.lengths.length
    ? draft.lengths.map((key) => LENGTH_OPTIONS.find((opt) => opt.key === key)?.chip || key).join(", ")
    : (draft.lengthMin ?? 0) > 0 || (draft.lengthMax ?? 0) > 0
      ? `${draft.lengthMin ? compactWords(draft.lengthMin) : "0"}–${draft.lengthMax ? compactWords(draft.lengthMax) : "any"}`
      : "Any";
  const typeSummary = joinSummary([
    ...draft.storyCategories.map((slug) => termName(schema?.story_category_terms, slug)),
    ...(draft.shortStory ? ["Short stories"] : []),
  ]);
  const countLabel = matchCount == null ? (matchPending ? "Counting…" : "Stories") : `${matchCount.toLocaleString()} ${matchCount === 1 ? "story matches" : "stories match"}`;
  const showLabel = matchCount == null ? "Show stories" : `Show ${matchCount.toLocaleString()} ${matchCount === 1 ? "story" : "stories"}`;
  const activeCount =
    draft.genres.length +
    draft.excludedGenres.length +
    draft.status.length +
    draft.storyCategories.length +
    draft.lengths.length +
    (draft.ratingMin > 0 ? 1 : 0) +
    (draft.updatesMin > 0 ? 1 : 0) +
    (draft.shortStory ? 1 : 0) +
    tagNames.length +
    (draft.contentRatings?.length ?? 0) +
    (draft.languages?.length ?? 0) +
    (draft.updatedWithin ? 1 : 0) +
    (!draft.lengths.length && ((draft.lengthMin ?? 0) > 0 || (draft.lengthMax ?? 0) > 0) ? 1 : 0);

  const toggleRow = (key: string) => setOpenRows((rows) => ({ ...rows, [key]: !rows[key] }));

  return createPortal(
    <div
      className="hw-e7-scrim"
      onClick={(event) => {
        if (event.target === event.currentTarget) onClose();
      }}
    >
      <div
        id={dialogId}
        className="hw-e7-dlg"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
      >
        <div className="hw-e7-mh">
          <h2 id={titleId}>Filters</h2>
          <span className="sub">{activeCount ? `${activeCount} active` : "None active"}</span>
          <button type="button" className="hw-e7-link hw-e7-hit" onClick={onReset}>
            Reset all
          </button>
          <button type="button" className="hw-e7-x hw-e7-hit" aria-label="Close filters" onClick={onClose}>
            <CloseIcon />
          </button>
        </div>
        <div className="hw-e7-acc">
          <Row id="e7-genre" label="Genre" summary={genreSummary} active={genreSummary !== "Any"} open={!!openRows.genre} onToggle={() => toggleRow("genre")}>
            <div className="hw-e7-seg" role="group" aria-label="Genre match">
              <button type="button" className={`hw-e7-hit${draft.genreMatchMode !== "all" ? " is-on" : ""}`} onClick={() => onChange({ ...draft, genreMatchMode: "any" })}>Any</button>
              <button type="button" className={`hw-e7-hit${draft.genreMatchMode === "all" ? " is-on" : ""}`} onClick={() => onChange({ ...draft, genreMatchMode: "all" })}>All</button>
            </div>
            <p className="hw-e7-hint">Tap once to include, twice to exclude.</p>
            <label className="hw-e7-find">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true"><circle cx="11" cy="11" r="6.5" /><path d="M16 16l4 4" /></svg>
              <input value={genreQ} placeholder="Search genres" onChange={(event) => setGenreQ(event.target.value)} />
            </label>
            <TriChips
              terms={genres}
              included={draft.genres}
              excluded={draft.excludedGenres}
              onCycle={(slug) => {
                const next = cycleTri(draft.genres, draft.excludedGenres, slug);
                onChange({ ...draft, genres: next.included, excludedGenres: next.excluded });
              }}
            />
          </Row>
          <Row
            id="e7-status"
            label="Status"
            summary={joinSummary(draft.status.map((slug) => termName(schema?.status_terms, slug)))}
            active={draft.status.length > 0}
            open={!!openRows.status}
            onToggle={() => toggleRow("status")}
          >
            {(schema?.status_terms ?? []).map((term) => {
              const on = draft.status.includes(term.slug);
              return (
                <button
                  key={term.slug}
                  type="button"
                  className={`hw-e7-cbx hw-e7-hit${on ? " is-on" : ""}`}
                  aria-pressed={on}
                  onClick={() => onChange({ ...draft, status: toggleInList(draft.status, term.slug) })}
                >
                  <i><Check /></i>
                  {term.name}
                </button>
              );
            })}
          </Row>
          <Row id="e7-tags" label="Tags" summary={joinSummary(tagNames)} active={tagNames.length > 0} open={!!openRows.tags} onToggle={() => toggleRow("tags")}>
            {tagNav.length ? (
              <div className="hw-e7-seg" role="group" aria-label="Tag category">
                {tagNav.map((key) => (
                  <button key={key} type="button" className={`hw-e7-hit${tagCat === key ? " is-on" : ""}`} onClick={() => setTagCat(key)}>
                    {tagLabels[key] || key.replace(/_/g, " ")}
                  </button>
                ))}
              </div>
            ) : null}
            <div className="hw-e7-seg" role="group" aria-label="Tag match">
              <button type="button" className={`hw-e7-hit${draft.tagMatchMode !== "all" ? " is-on" : ""}`} onClick={() => onChange({ ...draft, tagMatchMode: "any" })}>Any</button>
              <button type="button" className={`hw-e7-hit${draft.tagMatchMode === "all" ? " is-on" : ""}`} onClick={() => onChange({ ...draft, tagMatchMode: "all" })}>All</button>
            </div>
            <label className="hw-e7-find">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true"><circle cx="11" cy="11" r="6.5" /><path d="M16 16l4 4" /></svg>
              <input value={tagQ} placeholder="Search tags" onChange={(event) => setTagQ(event.target.value)} />
            </label>
            <TriChips
              terms={tagTerms}
              included={draft.tags[tagCat] ?? []}
              excluded={draft.excludedTags[tagCat] ?? []}
              onCycle={(slug) => {
                const next = cycleTri(draft.tags[tagCat] ?? [], draft.excludedTags[tagCat] ?? [], slug);
                onChange({
                  ...draft,
                  tags: { ...draft.tags, [tagCat]: next.included },
                  excludedTags: { ...draft.excludedTags, [tagCat]: next.excluded },
                });
              }}
            />
          </Row>
          <Row id="e7-length" label="Length" summary={lengthSummary} active={lengthSummary !== "Any"} open={!!openRows.length} onToggle={() => toggleRow("length")}>
            <p className="hw-e7-hint">Word count, from each story’s saved total.</p>
            <div className="hw-e7-opts">
              {LENGTH_OPTIONS.map((opt) => {
                const on = draft.lengths.includes(opt.key);
                return (
                  <button
                    key={opt.key}
                    type="button"
                    className={`hw-e7-opt hw-e7-hit${on ? " is-on" : ""}`}
                    aria-pressed={on}
                    onClick={() => {
                      const lengths = toggleInList(draft.lengths, opt.key) as ExploreLengthPreset[];
                      onChange({ ...draft, lengths, lengthMin: 0, lengthMax: 0 });
                    }}
                  >
                    {opt.label}
                  </button>
                );
              })}
            </div>
            {(draft.lengthMin ?? 0) > 0 || (draft.lengthMax ?? 0) > 0 ? (
              <p className="hw-e7-hint">
                Custom range {lengthSummary}.{" "}
                <button type="button" className="hw-e7-link hw-e7-hit" onClick={() => onChange({ ...draft, lengthMin: 0, lengthMax: 0 })}>
                  Clear range
                </button>
              </p>
            ) : null}
          </Row>
          <Row
            id="e7-rating"
            label="Rating"
            summary={draft.ratingMin > 0 ? `${draft.ratingMin.toFixed(1)}+` : "Any"}
            active={draft.ratingMin > 0}
            open={!!openRows.rating}
            onToggle={() => toggleRow("rating")}
          >
            <div className="hw-e7-slider">
              <div className="row"><span>Minimum rating</span><b>{draft.ratingMin > 0 ? draft.ratingMin.toFixed(1) : "Any"}</b></div>
              <input
                type="range"
                min={0}
                max={5}
                step={0.1}
                value={draft.ratingMin}
                aria-label="Minimum rating"
                onChange={(event) => onChange({ ...draft, ratingMin: Number(event.target.value) })}
              />
            </div>
          </Row>
          <Row
            id="e7-pace"
            label="Update frequency"
            summary={draft.updatesMin > 0 ? `${draft.updatesMin}+ a week` : "Any"}
            active={draft.updatesMin > 0}
            open={!!openRows.pace}
            onToggle={() => toggleRow("pace")}
          >
            <div className="hw-e7-slider">
              <div className="row"><span>Updates per week</span><b>{draft.updatesMin > 0 ? draft.updatesMin : "Any"}</b></div>
              <input
                type="range"
                min={0}
                max={14}
                step={1}
                value={draft.updatesMin}
                aria-label="Minimum updates per week"
                onChange={(event) => onChange({ ...draft, updatesMin: Number(event.target.value) })}
              />
            </div>
          </Row>
          <Row
            id="e7-updated"
            label="Updated within"
            summary={UPDATED_OPTIONS.find((opt) => opt.key === (draft.updatedWithin || ""))?.label || "Any time"}
            active={Boolean(draft.updatedWithin)}
            open={!!openRows.updated}
            onToggle={() => toggleRow("updated")}
          >
            <div className="hw-e7-seg" role="group" aria-label="Updated within">
              {UPDATED_OPTIONS.map((opt) => (
                <button
                  key={opt.key || "any"}
                  type="button"
                  className={`hw-e7-hit${(draft.updatedWithin || "") === opt.key ? " is-on" : ""}`}
                  onClick={() => onChange({ ...draft, updatedWithin: opt.key })}
                >
                  {opt.label}
                </button>
              ))}
            </div>
          </Row>
          <Row
            id="e7-maturity"
            label="Maturity"
            summary={joinSummary((draft.contentRatings ?? []).map((key) => MATURITY_OPTIONS.find((opt) => opt.key === key)?.label || key))}
            active={(draft.contentRatings?.length ?? 0) > 0}
            open={!!openRows.maturity}
            onToggle={() => toggleRow("maturity")}
          >
            <div className="hw-e7-opts">
              {MATURITY_OPTIONS.map((opt) => {
                const on = (draft.contentRatings ?? []).includes(opt.key);
                return (
                  <button
                    key={opt.key}
                    type="button"
                    className={`hw-e7-opt hw-e7-hit${on ? " is-on" : ""}`}
                    aria-pressed={on}
                    onClick={() => onChange({ ...draft, contentRatings: toggleInList(draft.contentRatings, opt.key) })}
                  >
                    {opt.label}
                  </button>
                );
              })}
            </div>
          </Row>
          <Row id="e7-type" label="Story type" summary={typeSummary} active={typeSummary !== "Any"} open={!!openRows.type} onToggle={() => toggleRow("type")}>
            <div className="hw-e7-opts">
              {(schema?.story_category_terms ?? []).map((term) => {
                const on = draft.storyCategories.includes(term.slug);
                return (
                  <button
                    key={term.slug}
                    type="button"
                    className={`hw-e7-opt hw-e7-hit${on ? " is-on" : ""}`}
                    aria-pressed={on}
                    onClick={() => onChange({ ...draft, storyCategories: toggleInList(draft.storyCategories, term.slug) })}
                  >
                    {term.name}
                  </button>
                );
              })}
            </div>
            <button
              type="button"
              className={`hw-e7-cbx hw-e7-hit${draft.shortStory ? " is-on" : ""}`}
              aria-pressed={draft.shortStory}
              onClick={() => onChange({ ...draft, shortStory: !draft.shortStory })}
            >
              <i><Check /></i>
              Short stories only
            </button>
          </Row>
          <Row
            id="e7-language"
            label="Language"
            summary={joinSummary((draft.languages ?? []).map((key) => LANGUAGE_OPTIONS.find((opt) => opt.key === key)?.label || key))}
            active={(draft.languages?.length ?? 0) > 0}
            open={!!openRows.language}
            onToggle={() => toggleRow("language")}
          >
            <div className="hw-e7-opts">
              {LANGUAGE_OPTIONS.map((opt) => {
                const on = (draft.languages ?? []).includes(opt.key);
                return (
                  <button
                    key={opt.key}
                    type="button"
                    className={`hw-e7-opt hw-e7-hit${on ? " is-on" : ""}`}
                    aria-pressed={on}
                    onClick={() => onChange({ ...draft, languages: toggleInList(draft.languages, opt.key) })}
                  >
                    {opt.label}
                  </button>
                );
              })}
            </div>
          </Row>
        </div>
        <div className="hw-e7-mf">
          <span className="meta" aria-live="polite">
            {matchPending && matchCount != null ? `${countLabel}…` : countLabel}
          </span>
          <button type="button" className="hw-e7-btn hw-e7-btn--pri hw-e7-hit" onClick={onApply}>
            {showLabel}
          </button>
        </div>
      </div>
    </div>,
    document.body,
  );
}
