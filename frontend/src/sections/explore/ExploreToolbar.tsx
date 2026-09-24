import { useEffect, useId, useRef, useState } from "react";
import { PhoneSheet, usePhone } from "../../phone";
import { Button } from "../../primitives/Button";
import { Text } from "../../primitives/Text";
import {
  EXPLORE_PER_PAGE_OPTIONS,
  type ExploreFiltersSchema,
  type ExploreLane,
  type ExploreQueryState,
} from "../../types/explore";
import {
  defaultExploreSortDir,
  isExploreCatalogSort,
} from "../../islands/explore/fetchExplore";
import "./explore-toolbar.css";

type ExploreToolbarProps = {
  query: ExploreQueryState;
  searchValue: string;
  schema: ExploreFiltersSchema | null;
  filterCount: number;
  filtersOpen: boolean;
  onSearchChange: (value: string) => void;
  onSearchSubmit: () => void;
  /** Ranking list (Trending, Popular, …). */
  onLaneChange: (lane: string) => void;
  /** Catalog Sort by. Empty string = ranking order for active lane. */
  onCatalogSortChange: (sort: string | "") => void;
  onSortDirChange: (dir: "asc" | "desc") => void;
  onPerPageChange: (perPage: number) => void;
  onOpenFilters: () => void;
  onClearAll: () => void;
};

const FALLBACK_LANES: ExploreLane[] = [
  { sort: "momentum", label: "Trending" },
  { sort: "popularity", label: "Popular" },
  { sort: "bingeability", label: "Bingeable" },
  { sort: "hidden_gem", label: "Hidden Gems" },
  { sort: "new", label: "New & Noteworthy" },
];

const FALLBACK_CATALOG_SORTS = [
  "title",
  "word_count",
  "chapters",
  "published",
  "recently_updated",
  "most_followed",
  "most_readers",
  "most_views",
];

export function ExploreToolbar({
  query,
  searchValue,
  schema,
  filterCount,
  filtersOpen,
  onSearchChange,
  onSearchSubmit,
  onLaneChange,
  onCatalogSortChange,
  onSortDirChange,
  onPerPageChange,
  onOpenFilters,
  onClearAll,
}: ExploreToolbarProps) {
  const lanes: ExploreLane[] = schema?.suggested_lanes?.length
    ? schema.suggested_lanes
    : schema?.simple_sort_options?.length
      ? schema.simple_sort_options.map((sort) => ({
          sort,
          label: schema.sort_labels?.[sort] || sort,
        }))
      : FALLBACK_LANES;

  const catalogSorts = schema?.catalog_sort_options?.length
    ? schema.catalog_sort_options
    : FALLBACK_CATALOG_SORTS;

  const phone = usePhone();
  const [sortOpen, setSortOpen] = useState(false);
  const [rankOpen, setRankOpen] = useState(false);
  const rankWrapRef = useRef<HTMLDivElement>(null);
  const rankListId = useId();
  const activeLane =
    lanes.find((lane) => lane.sort === query.lane) ||
    lanes.find((lane) => lane.sort === query.sortBy);
  const catalogActive = isExploreCatalogSort(query.sortBy) || catalogSorts.includes(query.sortBy);
  const rankingLabel = activeLane?.label ?? "Trending";
  const sortSelectValue = catalogActive ? query.sortBy : "";
  const sortDir = query.sortDir || defaultExploreSortDir(query.sortBy);

  useEffect(() => {
    if (!rankOpen) return undefined;
    const onPointer = (event: MouseEvent) => {
      if (!rankWrapRef.current?.contains(event.target as Node)) {
        setRankOpen(false);
      }
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setRankOpen(false);
    };
    document.addEventListener("mousedown", onPointer);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onPointer);
      document.removeEventListener("keydown", onKey);
    };
  }, [rankOpen]);

  useEffect(() => {
    if (!phone) return undefined;
    const btn = document.querySelector<HTMLButtonElement>('[aria-label="Search stories and authors"]');
    const input = document.getElementById("hw-explore-search");
    if (!btn || !input) return undefined;
    const onClick = (event: Event) => {
      event.preventDefault();
      event.stopPropagation();
      input.focus();
    };
    btn.addEventListener("click", onClick, true);
    return () => btn.removeEventListener("click", onClick, true);
  }, [phone]);

  const sortFields = (
    <>
      <label className="hw-explore-toolbar__select">
        <span>Sort by</span>
        <select
          value={sortSelectValue}
          onChange={(e) => onCatalogSortChange(e.target.value)}
          aria-label="Catalog sort"
        >
          <option value="">
            {activeLane ? `List order · ${activeLane.label}` : "List order"}
          </option>
          {catalogSorts.map((key) => (
            <option key={key} value={key}>
              {schema?.sort_labels?.[key] || key.replace(/_/g, " ")}
            </option>
          ))}
        </select>
      </label>
      {catalogActive ? (
        <div className="hw-explore-toolbar__dir" role="group" aria-label="Sort direction">
          <button
            type="button"
            className={`hw-explore-toolbar__dir-btn${sortDir === "asc" ? " is-active" : ""}`}
            aria-pressed={sortDir === "asc"}
            onClick={() => onSortDirChange("asc")}
          >
            Asc
          </button>
          <button
            type="button"
            className={`hw-explore-toolbar__dir-btn${sortDir === "desc" ? " is-active" : ""}`}
            aria-pressed={sortDir === "desc"}
            onClick={() => onSortDirChange("desc")}
          >
            Desc
          </button>
        </div>
      ) : null}
      <label className="hw-explore-toolbar__select">
        <span>Per page</span>
        <select
          value={query.perPage}
          onChange={(e) => onPerPageChange(Number(e.target.value))}
          aria-label="Results per page"
        >
          {EXPLORE_PER_PAGE_OPTIONS.map((n) => (
            <option key={n} value={n}>
              {n}
            </option>
          ))}
        </select>
      </label>
    </>
  );

  return (
    <header
      className={`hw-explore-toolbar${phone ? " hw-explore-toolbar--phone" : ""}`}
      data-hw-section="explore.filters"
    >
      <div className="hw-explore-toolbar__row">
        <Text variant="title" as="h1" className="hw-explore-toolbar__title">
          Explore
        </Text>
        <div className="hw-explore-toolbar__search">
          <label className="hw-explore-toolbar__field">
            <span className="screen-reader-text">Search stories</span>
            <input
              id="hw-explore-search"
              type="search"
              value={searchValue}
              placeholder="Search title, author, or trope…"
              autoComplete="off"
              onChange={(e) => onSearchChange(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === "Enter") onSearchSubmit();
              }}
            />
          </label>
          <div className="hw-explore-toolbar__actions" ref={rankWrapRef}>
            <button
              type="button"
              className={`hw-explore-toolbar__filters-btn${filterCount > 0 ? " has-filters" : ""}${filtersOpen ? " is-open" : ""}`}
              aria-expanded={filtersOpen}
              aria-haspopup="dialog"
              onClick={onOpenFilters}
            >
              Filters
              {filterCount > 0 ? (
                <span className="hw-explore-toolbar__count">{filterCount}</span>
              ) : null}
            </button>
            <div className={`hw-explore-toolbar__rank${rankOpen ? " is-open" : ""}`}>
              <button
                type="button"
                className="hw-explore-toolbar__rank-btn"
                aria-expanded={rankOpen}
                aria-haspopup="listbox"
                aria-controls={rankListId}
                onClick={() => setRankOpen((open) => !open)}
              >
                <span className="hw-explore-toolbar__rank-kicker">Ranking</span>
                <span className="hw-explore-toolbar__rank-value">{rankingLabel}</span>
                <span className="hw-explore-toolbar__rank-caret" aria-hidden="true" />
              </button>
            </div>
            {phone ? (
              <button type="button" className="hw-explore-toolbar__filters-btn" onClick={() => setSortOpen(true)}>
                Sort
              </button>
            ) : (
              <Button
                variant="primary"
                className="hw-explore-toolbar__search-btn"
                onClick={onSearchSubmit}
              >
                Search
              </Button>
            )}
            {rankOpen ? (
              <ul
                id={rankListId}
                className="hw-explore-toolbar__rank-panel"
                role="listbox"
                aria-label="Ranking"
              >
                {lanes.map((lane) => (
                  <li key={lane.sort} role="none">
                    <button
                      type="button"
                      role="option"
                      aria-selected={query.lane === lane.sort}
                      className={`hw-explore-toolbar__rank-option${query.lane === lane.sort ? " is-active" : ""}`}
                      onClick={() => {
                        onLaneChange(lane.sort);
                        setRankOpen(false);
                      }}
                    >
                      {lane.label}
                    </button>
                  </li>
                ))}
              </ul>
            ) : null}
          </div>
        </div>
      </div>

      <div className="hw-explore-toolbar__lanes" role="list" aria-label="Suggested ranking lanes">
        {lanes.map((lane) => (
          <button
            key={lane.sort}
            type="button"
            role="listitem"
            className={`hw-explore-toolbar__lane${query.lane === lane.sort ? " is-active" : ""}`}
            onClick={() => onLaneChange(lane.sort)}
          >
            {lane.label}
          </button>
        ))}
      </div>

      {phone ? (
        <PhoneSheet open={sortOpen} title="Sort" onClose={() => setSortOpen(false)}>
          {sortFields}
          {filterCount > 0 ? (
            <Button variant="link" size="small" onClick={onClearAll}>
              Clear all
            </Button>
          ) : null}
        </PhoneSheet>
      ) : (
        <div className="hw-explore-toolbar__meta">
          {sortFields}
          {filterCount > 0 ? (
            <Button variant="link" size="small" onClick={onClearAll}>
              Clear all
            </Button>
          ) : null}
        </div>
      )}
    </header>
  );
}
