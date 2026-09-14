import { Button } from "../../primitives/Button";
import { Text } from "../../primitives/Text";
import {
  EXPLORE_PER_PAGE_OPTIONS,
  type ExploreFiltersSchema,
  type ExploreLane,
  type ExploreQueryState,
} from "../../types/explore";
import "./explore-toolbar.css";

type ExploreToolbarProps = {
  query: ExploreQueryState;
  searchValue: string;
  schema: ExploreFiltersSchema | null;
  filterCount: number;
  filtersOpen: boolean;
  onSearchChange: (value: string) => void;
  onSearchSubmit: () => void;
  onSortChange: (sort: string) => void;
  onPerPageChange: (perPage: number) => void;
  onOpenFilters: () => void;
  onClearAll: () => void;
};

export function ExploreToolbar({
  query,
  searchValue,
  schema,
  filterCount,
  filtersOpen,
  onSearchChange,
  onSearchSubmit,
  onSortChange,
  onPerPageChange,
  onOpenFilters,
  onClearAll,
}: ExploreToolbarProps) {
  const lanes: ExploreLane[] =
    schema?.simple_sort_options?.map((sort) => ({
      sort,
      label: schema.sort_labels?.[sort] || sort,
    })) ?? [
      { sort: "momentum", label: "Trending" },
      { sort: "popularity", label: "Popular" },
      { sort: "bingeability", label: "Bingeable" },
      { sort: "hidden_gem", label: "Hidden Gems" },
      { sort: "new", label: "New & Noteworthy" },
    ];

  const resolvedSortOptions = schema?.simple_sort_options?.length
    ? schema.simple_sort_options
    : lanes.map((l) => l.sort);

  return (
    <header className="hw-explore-toolbar" data-hw-section="explore.filters">
      <div className="hw-explore-toolbar__row">
        <Text variant="title" as="h1" className="hw-explore-toolbar__title">
          Explore
        </Text>
        <div className="hw-explore-toolbar__search">
          <label className="hw-explore-toolbar__field">
            <span className="screen-reader-text">Search stories</span>
            <input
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
          <Button variant="primary" onClick={onSearchSubmit}>
            Search
          </Button>
        </div>
      </div>

      <div className="hw-explore-toolbar__lanes" role="list" aria-label="Suggested ranking lanes">
        {lanes.map((lane) => (
          <button
            key={lane.sort}
            type="button"
            role="listitem"
            className={`hw-explore-toolbar__lane${query.sortBy === lane.sort ? " is-active" : ""}`}
            onClick={() => onSortChange(lane.sort)}
          >
            {lane.label}
          </button>
        ))}
      </div>

      <div className="hw-explore-toolbar__meta">
        <label className="hw-explore-toolbar__select">
          <span>Sort by</span>
          <select
            value={query.sortBy}
            onChange={(e) => onSortChange(e.target.value)}
          >
            {resolvedSortOptions.map((key) => (
              <option key={key} value={key}>
                {schema?.sort_labels?.[key] || key}
              </option>
            ))}
          </select>
        </label>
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
        {filterCount > 0 ? (
          <Button variant="link" size="small" onClick={onClearAll}>
            Clear all
          </Button>
        ) : null}
      </div>
    </header>
  );
}
