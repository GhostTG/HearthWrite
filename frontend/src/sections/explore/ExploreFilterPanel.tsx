import { useEffect, useId, useMemo, useRef, useState, type ReactNode } from "react";
import {
  isExploreCatalogSort,
} from "../../islands/explore/fetchExplore";
import { HwPackIcon } from "../../shared/hw-icons/HwPackIcon";
import { genrePackIcon } from "../../shared/hw-icons/packNames";
import { H3_CLOTH_BLEND, H3_CLOTH_FALLBACK } from "../../tokens/readerThemeSwatches";
import type {
  ExploreCountPreview,
  ExploreFiltersSchema,
  ExploreLengthPreset,
  ExploreQueryState,
  ExploreTerm,
} from "../../types/explore";
import { isRealCover } from "../home/h3/h3data";
import {
  LANGUAGE_OPTIONS,
  LENGTH_OPTIONS,
  MATURITY_OPTIONS,
  PACE_OPTIONS,
  RATING_OPTIONS,
  UPDATED_OPTIONS,
  compactWords,
  termName,
} from "./room/exploreRoomLabels";
import "./explore-filter-panel.css";

export type ExploreFilterPanelProps = {
  open: boolean;
  draft: ExploreQueryState;
  schema: ExploreFiltersSchema | null;
  matchCount: number | null;
  matchPending: boolean;
  matchFailed?: boolean;
  preview: ExploreCountPreview[];
  onClose: () => void;
  onChange: (next: ExploreQueryState) => void;
  onApply: () => void;
  onReset: () => void;
  /** Optional: trap focus within field+panel (qwrap element). */
  trapRoot?: HTMLElement | null;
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

const CONTENT_FLAG = "content_flag";
const TAG_CHIP_CAP = 14;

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

function Check() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" aria-hidden="true">
      <path d="M5 12.5l4.2 4.2L19 7" />
    </svg>
  );
}

function Group({
  title,
  summary,
  children,
}: {
  title: string;
  summary: string;
  children: ReactNode;
}) {
  return (
    <fieldset className="hw-e7-panel__g">
      <legend>
        <span>{title}</span>
        <span className="hw-e7-panel__sum">{summary || "Any"}</span>
      </legend>
      {children}
    </fieldset>
  );
}

function Seg({
  label,
  value,
  options,
  onChange,
}: {
  label: string;
  value: string;
  options: Array<{ key: string; label: string }>;
  onChange: (key: string) => void;
}) {
  return (
    <div className="hw-e7-panel__seg" role="radiogroup" aria-label={label}>
      {options.map((opt) => (
        <button
          key={opt.key}
          type="button"
          role="radio"
          aria-checked={value === opt.key}
          className={value === opt.key ? "is-on" : undefined}
          onClick={() => onChange(opt.key)}
        >
          {opt.label}
        </button>
      ))}
    </div>
  );
}

function Chip({
  label,
  on,
  out,
  ariaLabel,
  onClick,
  hint,
}: {
  label: string;
  on?: boolean;
  out?: boolean;
  ariaLabel?: string;
  onClick: () => void;
  hint?: string;
}) {
  return (
    <button
      type="button"
      className={`hw-e7-panel__xo${on ? " is-on" : ""}${out ? " is-out" : ""}`}
      aria-pressed={on || out ? true : false}
      aria-label={ariaLabel || (out ? `${label}, excluded` : label)}
      onClick={onClick}
    >
      {out ? <s>Not</s> : null}
      {label}
      {hint ? <em>{hint}</em> : null}
    </button>
  );
}

function PreviewCover({ item }: { item: ExploreCountPreview }) {
  const cloth = item.cloth || [...H3_CLOTH_FALLBACK];
  const [bg, fg] = cloth;
  if (isRealCover(item.cover)) {
    return (
      <div className="hw-e7-panel__cov" aria-hidden="true">
        <img src={item.cover} alt="" loading="lazy" decoding="async" />
      </div>
    );
  }
  return (
    <div
      className="hw-e7-panel__cov hw-e7-panel__cov--cloth"
      aria-hidden="true"
      style={{
        background: `radial-gradient(120% 80% at 50% 30%,color-mix(in srgb,${bg} 80%,${H3_CLOTH_BLEND} 8%),${bg})`,
        color: fg,
      }}
    >
      <b>{item.title || "Story"}</b>
    </div>
  );
}

export function ExploreFilterPanel({
  open,
  draft,
  schema,
  matchCount,
  matchPending,
  matchFailed = false,
  preview,
  onClose,
  onChange,
  onApply,
  onReset,
  trapRoot,
}: ExploreFilterPanelProps) {
  const titleId = useId();
  const panelRef = useRef<HTMLDivElement>(null);
  const [tagQ, setTagQ] = useState("");
  const [tagCat, setTagCat] = useState("");
  const [tagsExpanded, setTagsExpanded] = useState(false);

  const tagCategories = schema?.tag_categories ?? {};
  const tagLabels = schema?.tag_category_labels ?? {};
  const tagNav = useMemo(() => {
    const keys = TAG_CATEGORY_ORDER.filter((key) => (tagCategories[key]?.length ?? 0) > 0);
    const extras = Object.keys(tagCategories).filter(
      (key) => !keys.includes(key as (typeof TAG_CATEGORY_ORDER)[number]) && (tagCategories[key]?.length ?? 0) > 0,
    );
    return [...keys, ...extras].filter((key) => key !== CONTENT_FLAG);
  }, [tagCategories]);

  const flagTerms = tagCategories[CONTENT_FLAG] ?? [];

  useEffect(() => {
    if (!open) return;
    setTagQ("");
    setTagsExpanded(false);
    if (!tagCat && tagNav.length) setTagCat(tagNav[0]);
  }, [open, tagCat, tagNav]);

  useEffect(() => {
    if (!open) return undefined;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault();
        onClose();
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [open, onClose]);

  /* Focus trap: field wrapper + panel. */
  useEffect(() => {
    if (!open) return undefined;
    const root = trapRoot || panelRef.current;
    if (!root) return undefined;
    const selector =
      'a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';
    const focusFirst = () => {
      const genreBtn = panelRef.current?.querySelector<HTMLElement>(".hw-e7-panel__gens button");
      (genreBtn || panelRef.current)?.focus();
    };
    focusFirst();
    const onTab = (event: KeyboardEvent) => {
      if (event.key !== "Tab") return;
      const nodes = Array.from(root.querySelectorAll<HTMLElement>(selector)).filter(
        (el) => !el.hasAttribute("disabled") && el.offsetParent !== null,
      );
      if (!nodes.length) return;
      const first = nodes[0];
      const last = nodes[nodes.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    };
    root.addEventListener("keydown", onTab);
    return () => root.removeEventListener("keydown", onTab);
  }, [open, trapRoot]);

  if (!open) return null;

  const genres = schema?.genre_terms ?? [];
  const tagTerms = (tagCategories[tagCat] ?? []).filter((term) => {
    const q = tagQ.trim().toLowerCase();
    if (!q) return true;
    return term.name.toLowerCase().includes(q) || term.slug.includes(q);
  });
  const visibleTags = tagsExpanded ? tagTerms : tagTerms.slice(0, TAG_CHIP_CAP);
  const hiddenTagCount = Math.max(0, tagTerms.length - TAG_CHIP_CAP);

  const genreIn = draft.genres.length;
  const genreOut = draft.excludedGenres.length;
  const genreSummary =
    genreIn || genreOut
      ? [genreIn ? `${genreIn} in` : "", genreOut ? `${genreOut} out` : ""].filter(Boolean).join(" · ")
      : "Any";

  const tagIn =
    Object.values(draft.tags).reduce((n, list) => n + list.length, 0) -
    (draft.tags[CONTENT_FLAG]?.length ?? 0);
  const tagOut =
    Object.values(draft.excludedTags).reduce((n, list) => n + list.length, 0) -
    (draft.excludedTags[CONTENT_FLAG]?.length ?? 0);
  const tagSummary =
    tagIn || tagOut
      ? [tagIn ? `${tagIn} in` : "", tagOut ? `${tagOut} out` : ""].filter(Boolean).join(" · ")
      : "Any";

  const flagOut = draft.excludedTags[CONTENT_FLAG]?.length ?? 0;
  const lengthSummary = draft.lengths.length
    ? draft.lengths.map((key) => LENGTH_OPTIONS.find((opt) => opt.key === key)?.chip || key).join(", ")
    : (draft.lengthMin ?? 0) > 0 || (draft.lengthMax ?? 0) > 0
      ? `${draft.lengthMin ? compactWords(draft.lengthMin) : "0"}–${draft.lengthMax ? compactWords(draft.lengthMax) : "any"}`
      : "Any";

  const catalogOn = isExploreCatalogSort(draft.sortBy);
  const sortLabels = schema?.sort_labels ?? {};
  const laneKeys = schema?.simple_sort_options ?? [];
  const catalogKeys = schema?.catalog_sort_options ?? [];
  const sortSummary = sortLabels[draft.sortBy] || draft.sortBy || "Any";

  const failed = matchFailed && matchCount == null;
  const countNum = matchCount;
  const showLabel = failed
    ? "Show results"
    : countNum == null
      ? "Show stories"
      : countNum === 0
        ? "No stories match"
        : `Show ${countNum.toLocaleString()} ${countNum === 1 ? "story" : "stories"}`;

  const findPlaceholder =
    tagCat && tagLabels[tagCat]
      ? `Find a ${(tagLabels[tagCat] || "tag").replace(/s$/i, "").toLowerCase()}`
      : "Find a tag";

  return (
    <div
      ref={panelRef}
      id="hw-explore-panel"
      className="hw-e7-panel"
      role="dialog"
      aria-modal="true"
      aria-labelledby={titleId}
    >
      <h2 id={titleId} className="screen-reader-text">
        Filters
      </h2>
      <div className="hw-e7-panel__cols">
        <div className="hw-e7-panel__col">
          <Group title="Genre" summary={genreSummary}>
            <Seg
              label="Genre match"
              value={draft.genreMatchMode === "all" ? "all" : "any"}
              options={[
                { key: "any", label: "Match any" },
                { key: "all", label: "Match all" },
              ]}
              onChange={(genreMatchMode) =>
                onChange({ ...draft, genreMatchMode: genreMatchMode === "all" ? "all" : "any" })
              }
            />
            <div className="hw-e7-panel__gens">
              {genres.map((term) => {
                const on = draft.genres.includes(term.slug);
                const out = draft.excludedGenres.includes(term.slug);
                const icon = genrePackIcon(term.slug);
                return (
                  <button
                    key={term.slug}
                    type="button"
                    className={`hw-e7-panel__gen${on ? " is-on" : ""}${out ? " is-out" : ""}`}
                    aria-pressed={on || out}
                    aria-label={out ? `${term.name}, excluded` : term.name}
                    onClick={() => {
                      const next = cycleTri(draft.genres, draft.excludedGenres, term.slug);
                      onChange({ ...draft, genres: next.included, excludedGenres: next.excluded });
                    }}
                  >
                    {icon ? <HwPackIcon name={icon} size={22} /> : null}
                    <span>
                      {out ? <s>Not</s> : null}
                      {term.name}
                    </span>
                  </button>
                );
              })}
            </div>
            <p className="hw-e7-panel__hint">Click once to include, twice to exclude</p>
          </Group>
          <Group
            title="Status"
            summary={
              draft.status.length
                ? draft.status.map((slug) => termName(schema?.status_terms, slug)).join(", ")
                : "Any"
            }
          >
            <div className="hw-e7-panel__cbs">
              {(schema?.status_terms ?? []).map((term) => {
                const on = draft.status.includes(term.slug);
                return (
                  <button
                    key={term.slug}
                    type="button"
                    className={`hw-e7-panel__cb${on ? " is-on" : ""}`}
                    aria-pressed={on}
                    onClick={() => onChange({ ...draft, status: toggleInList(draft.status, term.slug) })}
                  >
                    <i>{on ? <Check /> : null}</i>
                    {term.name}
                  </button>
                );
              })}
            </div>
          </Group>
        </div>

        <div className="hw-e7-panel__col hw-e7-panel__col--tags">
          <Group title="Tags" summary={tagSummary}>
            {tagNav.length ? (
              <div className="hw-e7-panel__tabs" role="tablist" aria-label="Tag category">
                {tagNav.map((key) => {
                  const count = tagCategories[key]?.length ?? 0;
                  const selected = tagCat === key;
                  return (
                    <button
                      key={key}
                      type="button"
                      role="tab"
                      aria-selected={selected}
                      className={selected ? "is-on" : undefined}
                      onClick={() => {
                        setTagCat(key);
                        setTagsExpanded(false);
                        setTagQ("");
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
                const on = (draft.tags[tagCat] ?? []).includes(term.slug);
                const out = (draft.excludedTags[tagCat] ?? []).includes(term.slug);
                return (
                  <Chip
                    key={term.slug}
                    label={term.name}
                    on={on}
                    out={out}
                    onClick={() => {
                      const next = cycleTri(draft.tags[tagCat] ?? [], draft.excludedTags[tagCat] ?? [], term.slug);
                      onChange({
                        ...draft,
                        tags: { ...draft.tags, [tagCat]: next.included },
                        excludedTags: { ...draft.excludedTags, [tagCat]: next.excluded },
                      });
                    }}
                  />
                );
              })}
            </div>
            {!tagsExpanded && hiddenTagCount > 0 ? (
              <button
                type="button"
                className="hw-e7-panel__more"
                onClick={() => setTagsExpanded(true)}
              >
                Show all {tagTerms.length}
              </button>
            ) : null}
          </Group>
          <Group title="Exclude content" summary={flagOut ? `${flagOut} hidden` : "Any"}>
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
        </div>

        <div className="hw-e7-panel__col">
          <Group title="Length" summary={lengthSummary}>
            <div className="hw-e7-panel__chips">
              {LENGTH_OPTIONS.map((opt) => {
                const on = draft.lengths.includes(opt.key);
                return (
                  <Chip
                    key={opt.key}
                    label={opt.chip}
                    hint={opt.label.replace(/^[^·]+·\s*/, "")}
                    on={on}
                    onClick={() => {
                      const lengths = toggleInList(draft.lengths, opt.key) as ExploreLengthPreset[];
                      onChange({ ...draft, lengths, lengthMin: 0, lengthMax: 0 });
                    }}
                  />
                );
              })}
            </div>
            <div className="hw-e7-panel__range">
              <label>
                <i>Min words</i>
                <input
                  type="number"
                  min={0}
                  step={1000}
                  value={draft.lengths.length ? "" : draft.lengthMin || ""}
                  placeholder="—"
                  disabled={draft.lengths.length > 0}
                  onChange={(event) => {
                    const v = Math.max(0, Number(event.target.value) || 0);
                    onChange({ ...draft, lengths: [], lengthMin: v });
                  }}
                />
              </label>
              <span>–</span>
              <label>
                <i>Max words</i>
                <input
                  type="number"
                  min={0}
                  step={1000}
                  value={draft.lengths.length ? "" : draft.lengthMax || ""}
                  placeholder="—"
                  disabled={draft.lengths.length > 0}
                  onChange={(event) => {
                    const v = Math.max(0, Number(event.target.value) || 0);
                    onChange({ ...draft, lengths: [], lengthMax: v });
                  }}
                />
              </label>
            </div>
          </Group>
          <Group
            title="Maturity"
            summary={
              (draft.contentRatings?.length ?? 0)
                ? (draft.contentRatings ?? [])
                    .map((key) => MATURITY_OPTIONS.find((o) => o.key === key)?.label || key)
                    .join(", ")
                : "Any"
            }
          >
            <div className="hw-e7-panel__cbs hw-e7-panel__cbs--two">
              {MATURITY_OPTIONS.map((opt) => {
                const on = (draft.contentRatings ?? []).includes(opt.key);
                return (
                  <button
                    key={opt.key}
                    type="button"
                    className={`hw-e7-panel__cb${on ? " is-on" : ""}`}
                    aria-pressed={on}
                    onClick={() =>
                      onChange({ ...draft, contentRatings: toggleInList(draft.contentRatings, opt.key) })
                    }
                  >
                    <i>{on ? <Check /> : null}</i>
                    {opt.label}
                  </button>
                );
              })}
            </div>
          </Group>
          <Group
            title="Language"
            summary={
              (draft.languages?.length ?? 0)
                ? (draft.languages ?? [])
                    .map((key) => LANGUAGE_OPTIONS.find((o) => o.key === key)?.label || key)
                    .join(", ")
                : "Any"
            }
          >
            <div className="hw-e7-panel__cbs hw-e7-panel__cbs--two">
              {LANGUAGE_OPTIONS.map((opt) => {
                const on = (draft.languages ?? []).includes(opt.key);
                return (
                  <button
                    key={opt.key}
                    type="button"
                    className={`hw-e7-panel__cb${on ? " is-on" : ""}`}
                    aria-pressed={on}
                    onClick={() => onChange({ ...draft, languages: toggleInList(draft.languages, opt.key) })}
                  >
                    <i>{on ? <Check /> : null}</i>
                    {opt.label}
                  </button>
                );
              })}
            </div>
          </Group>
          <Group
            title="Story type"
            summary={
              draft.storyCategories.length || draft.shortStory
                ? [
                    ...draft.storyCategories.map((slug) => termName(schema?.story_category_terms, slug)),
                    ...(draft.shortStory ? ["Short stories"] : []),
                  ].join(", ")
                : "Any"
            }
          >
            <div className="hw-e7-panel__chips">
              {(schema?.story_category_terms ?? []).map((term) => {
                const on = draft.storyCategories.includes(term.slug);
                return (
                  <Chip
                    key={term.slug}
                    label={term.name}
                    on={on}
                    onClick={() =>
                      onChange({ ...draft, storyCategories: toggleInList(draft.storyCategories, term.slug) })
                    }
                  />
                );
              })}
            </div>
            <button
              type="button"
              className={`hw-e7-panel__cb${draft.shortStory ? " is-on" : ""}`}
              aria-pressed={draft.shortStory}
              onClick={() => onChange({ ...draft, shortStory: !draft.shortStory })}
            >
              <i>{draft.shortStory ? <Check /> : null}</i>
              Short stories only
            </button>
          </Group>
        </div>

        <div className="hw-e7-panel__col">
          <Group title="Sort by" summary={sortSummary}>
            <div className="hw-e7-panel__chips">
              {laneKeys.map((key) => {
                const on = !catalogOn && (draft.lane === key || draft.sortBy === key);
                return (
                  <Chip
                    key={`lane-${key}`}
                    label={sortLabels[key] || key}
                    on={on}
                    onClick={() =>
                      onChange({
                        ...draft,
                        lane: key,
                        sortBy: key,
                        sortDir: "desc",
                      })
                    }
                  />
                );
              })}
              {catalogKeys.map((key) => {
                const on = catalogOn && draft.sortBy === key;
                return (
                  <Chip
                    key={`cat-${key}`}
                    label={sortLabels[key] || key}
                    on={on}
                    onClick={() =>
                      onChange({
                        ...draft,
                        sortBy: key,
                        sortDir: draft.sortDir || "desc",
                      })
                    }
                  />
                );
              })}
            </div>
            {catalogOn ? (
              <Seg
                label="Sort direction"
                value={draft.sortDir === "asc" ? "asc" : "desc"}
                options={[
                  { key: "desc", label: "Descending" },
                  { key: "asc", label: "Ascending" },
                ]}
                onChange={(sortDir) => onChange({ ...draft, sortDir: sortDir === "asc" ? "asc" : "desc" })}
              />
            ) : null}
          </Group>
          <Group
            title="Minimum rating"
            summary={draft.ratingMin > 0 ? `${draft.ratingMin}+` : "Any"}
          >
            <Seg
              label="Minimum rating"
              value={draft.ratingMin > 0 ? String(draft.ratingMin) : "0"}
              options={[
                { key: "0", label: "Any" },
                ...RATING_OPTIONS.map((n) => ({ key: String(n), label: `${n}+` })),
              ]}
              onChange={(key) => onChange({ ...draft, ratingMin: Number(key) || 0 })}
            />
          </Group>
          <Group
            title="Update frequency"
            summary={draft.updatesMin > 0 ? `${draft.updatesMin}+` : "Any"}
          >
            <Seg
              label="Update frequency"
              value={draft.updatesMin > 0 ? String(draft.updatesMin) : "0"}
              options={[
                { key: "0", label: "Any" },
                ...PACE_OPTIONS.map((n) => ({ key: String(n), label: `${n}+` })),
              ]}
              onChange={(key) => onChange({ ...draft, updatesMin: Number(key) || 0 })}
            />
            <p className="hw-e7-panel__hint">Chapters a week</p>
          </Group>
          <Group
            title="Updated within"
            summary={UPDATED_OPTIONS.find((o) => o.key === (draft.updatedWithin || ""))?.label || "Any time"}
          >
            <div className="hw-e7-panel__chips">
              {UPDATED_OPTIONS.map((opt) => (
                <Chip
                  key={opt.key || "any"}
                  label={opt.label}
                  on={(draft.updatedWithin || "") === opt.key}
                  onClick={() => onChange({ ...draft, updatedWithin: opt.key })}
                />
              ))}
            </div>
          </Group>
        </div>
      </div>

      <div className="hw-e7-panel__foot">
        <div className="hw-e7-panel__pl" aria-live="polite">
          {failed ? (
            <span className="hw-e7-panel__fail">Could not count</span>
          ) : (
            <>
              <b className={matchPending && countNum != null ? "is-pending" : undefined}>
                {countNum != null ? countNum.toLocaleString() : "—"}
              </b>
              <span>stories match</span>
            </>
          )}
          <button
            type="button"
            className={`hw-e7-panel__reset${countNum === 0 ? " is-emph" : ""}`}
            onClick={onReset}
          >
            Reset all
          </button>
        </div>
        {!failed && preview.length ? (
          <div className="hw-e7-panel__covs" aria-hidden="true">
            {preview.slice(0, 12).map((item) => (
              <PreviewCover key={item.id} item={item} />
            ))}
          </div>
        ) : (
          <div className="hw-e7-panel__covs hw-e7-panel__covs--empty" aria-hidden="true" />
        )}
        <button
          type="button"
          className="hw-e7-btn hw-e7-btn--pri hw-e7-hit hw-e7-panel__apply"
          disabled={countNum === 0 && !failed}
          onClick={onApply}
        >
          {showLabel}
        </button>
      </div>
    </div>
  );
}
