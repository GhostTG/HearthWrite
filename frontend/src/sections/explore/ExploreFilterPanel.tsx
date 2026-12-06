import { useEffect, useId, useMemo, useRef, useState, type RefObject } from "react";
import { createPortal } from "react-dom";
import {
  isExploreCatalogSort,
} from "../../islands/explore/fetchExplore";
import { HwPackIcon } from "../../shared/hw-icons/HwPackIcon";
import { genrePackIcon } from "../../shared/hw-icons/packNames";
import type {
  ExploreCountPreview,
  ExploreFiltersSchema,
  ExploreLengthPreset,
  ExploreQueryState,
  ExploreTerm,
} from "../../types/explore";
import {
  LANGUAGE_OPTIONS,
  LENGTH_OPTIONS,
  MATURITY_OPTIONS,
  PACE_OPTIONS,
  UPDATED_OPTIONS,
  compactWords,
  termName,
} from "./room/exploreRoomLabels";
import {
  Check,
  Chip,
  ClaySlider,
  Group,
  Seg,
} from "./exploreFilterPanelBits";
import {
  CONTENT_FLAG,
  cycleTri,
  TAG_CATEGORY_ORDER,
  TAG_CHIP_CAP,
  toggleInList,
} from "./exploreFilterPanelHelpers";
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
  /** @deprecated Focus trap is owned by the centered modal; kept for call-site compat. */
  trapRootRef?: RefObject<HTMLElement | null>;
};

export function ExploreFilterPanel({
  open,
  draft,
  schema,
  matchCount,
  matchPending,
  matchFailed = false,
  preview: _preview,
  onClose,
  onChange,
  onApply,
  onReset,
}: ExploreFilterPanelProps) {
  const titleId = useId();
  const panelRef = useRef<HTMLDivElement>(null);
  const [tagQ, setTagQ] = useState("");
  const [tagsExpanded, setTagsExpanded] = useState(false);
  void _preview;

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

  /* Esc closes; body scroll locked while the centered modal is open. */
  useEffect(() => {
    if (!open) return undefined;
    const prevOverflow = document.body.style.overflow;
    const prevHtml = document.documentElement.style.overflow;
    document.body.style.overflow = "hidden";
    document.documentElement.style.overflow = "hidden";
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault();
        onClose();
      }
    };
    window.addEventListener("keydown", onKey);
    return () => {
      document.body.style.overflow = prevOverflow;
      document.documentElement.style.overflow = prevHtml;
      window.removeEventListener("keydown", onKey);
    };
  }, [open, onClose]);

  /* Focus trap within the dialog only (not the hero search field). */
  useEffect(() => {
    if (!open) return undefined;
    const root = panelRef.current;
    if (!root) return undefined;
    const selector =
      'a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';
    const focusFirst = () => {
      const closeBtn = root.querySelector<HTMLElement>(".hw-e7-panel__close");
      const genreBtn = root.querySelector<HTMLElement>(".hw-e7-panel__gens button");
      (closeBtn || genreBtn || root).focus();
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
  }, [open]);

  if (!open || typeof document === "undefined") return null;

  const genres = schema?.genre_terms ?? [];
  const tagTerms = (tagCategories[activeTagCat] ?? []).filter((term) => {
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
  /* Catalog list must not repeat keys already shown as lanes (e.g. recently_updated). */
  const catalogKeys = (schema?.catalog_sort_options ?? []).filter((key) => !laneKeys.includes(key));
  const sortSummary = sortLabels[draft.sortBy] || draft.sortBy || "Any";

  const genreInCount = draft.genres.length;
  const tagInCount = Object.values(draft.tags).reduce((sum, list) => sum + list.length, 0);
  const activeCount =
    genreInCount +
    draft.excludedGenres.length +
    draft.status.length +
    draft.storyCategories.length +
    draft.lengths.length +
    (draft.ratingMin > 0 ? 1 : 0) +
    (draft.updatesMin > 0 ? 1 : 0) +
    (draft.shortStory ? 1 : 0) +
    tagInCount +
    Object.values(draft.excludedTags).reduce((sum, list) => sum + list.length, 0) +
    (draft.genreMatchMode === "all" && genreInCount > 1 ? 1 : 0) +
    (draft.tagMatchMode === "all" && tagInCount > 0 ? 1 : 0) +
    (draft.contentRatings?.length ?? 0) +
    (draft.languages?.length ?? 0) +
    (draft.updatedWithin ? 1 : 0) +
    (!draft.lengths.length && ((draft.lengthMin ?? 0) > 0 || (draft.lengthMax ?? 0) > 0) ? 1 : 0);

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
    activeTagCat && tagLabels[activeTagCat]
      ? `Find a ${(tagLabels[activeTagCat] || "tag").replace(/s$/i, "").toLowerCase()}`
      : "Find a tag";

  return createPortal(
    <div className="hw-e7-modal-root" data-hw-explore-filters="modal">
      <div className="hw-e7-panel-scrim" onClick={onClose} aria-hidden="true" />
      <div
        ref={panelRef}
        id="hw-explore-panel"
        className="hw-e7-panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
      >
      <div className="hw-e7-panel__head">
        <h2 id={titleId} className="hw-e7-panel__title">
          Filters
        </h2>
        {activeCount > 0 ? (
          <span className="hw-e7-panel__badge" aria-label={`${activeCount} active`}>
            {activeCount} active
          </span>
        ) : null}
        <button
          type="button"
          className="hw-e7-panel__close hw-e7-hit"
          aria-label="Close filters"
          onClick={onClose}
        >
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
            <path d="M6 6l12 12M18 6L6 18" />
          </svg>
        </button>
      </div>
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
                  const selected = activeTagCat === key;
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
              <div className="hw-e7-panel__chips hw-e7-panel__chips--dir" role="group" aria-label="Sort direction">
                <Chip
                  label="Descending"
                  on={draft.sortDir !== "asc"}
                  onClick={() => onChange({ ...draft, sortDir: "desc" })}
                />
                <Chip
                  label="Ascending"
                  on={draft.sortDir === "asc"}
                  onClick={() => onChange({ ...draft, sortDir: "asc" })}
                />
              </div>
            ) : null}
          </Group>
          <Group
            title="Minimum rating"
            summary={draft.ratingMin > 0 ? `${draft.ratingMin}+` : "Any"}
          >
            <ClaySlider
              label="Minimum rating"
              min={0}
              max={5}
              step={0.5}
              value={Math.min(5, Math.max(0, Math.round((draft.ratingMin || 0) * 2) / 2))}
              valueText={draft.ratingMin > 0 ? `${draft.ratingMin} and up` : "Any rating"}
              ticks={["Any", "1", "2", "3", "4", "5"]}
              onChange={(ratingMin) => onChange({ ...draft, ratingMin })}
            />
          </Group>
          <Group
            title="Update frequency"
            summary={draft.updatesMin > 0 ? `${draft.updatesMin}+` : "Any"}
          >
            <ClaySlider
              label="Update frequency"
              min={0}
              max={PACE_OPTIONS.length}
              step={1}
              value={[0, ...PACE_OPTIONS].reduce((best, stop, index) => (draft.updatesMin >= stop ? index : best), 0)}
              valueText={draft.updatesMin > 0 ? `${draft.updatesMin} or more chapters a week` : "Any update frequency"}
              ticks={["Any", ...PACE_OPTIONS.map((n) => `${n}+`)]}
              onChange={(index) => onChange({ ...draft, updatesMin: [0, ...PACE_OPTIONS][index] ?? 0 })}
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
        <button
          type="button"
          className={`hw-e7-panel__reset${countNum === 0 ? " is-emph" : ""}`}
          onClick={onReset}
        >
          Reset all
        </button>
        <div className="hw-e7-panel__pl" aria-live="polite">
          {failed ? (
            <span className="hw-e7-panel__fail">Could not count</span>
          ) : (
            <div className="hw-e7-panel__count">
              <b className={matchPending && countNum != null ? "is-pending" : undefined}>
                {countNum != null ? countNum.toLocaleString() : "—"}
              </b>
              <span> stories match</span>
            </div>
          )}
        </div>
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
    </div>,
    document.body,
  );
}
