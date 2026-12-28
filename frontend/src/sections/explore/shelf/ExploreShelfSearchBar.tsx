import type { ExploreQueryState } from "../../../types/explore";
import type { ActiveChip } from "../exploreLabels";
import { CloseIcon, FilterIcon, SearchIcon } from "./ExploreShelfIcons";

type ExploreShelfSearchBarProps = {
  phone?: boolean;
  mobView?: "list" | "grid";
  onToggleMobView?: () => void;
  searchValue: string;
  searchPlaceholder: string;
  chips: ActiveChip[];
  visibleTokens: ActiveChip[];
  chipQuery: ExploreQueryState;
  filterCount: number;
  filtersOpen: boolean;
  onSearchChange: (value: string) => void;
  onSearchSubmit: () => void;
  onRemoveChip: (next: ExploreQueryState) => void;
  onOpenFilters: () => void;
  onCloseFilters: () => void;
};

export function ExploreShelfSearchBar({
  phone = false,
  mobView = "list",
  onToggleMobView,
  searchValue,
  searchPlaceholder,
  chips,
  visibleTokens,
  chipQuery,
  filterCount,
  filtersOpen,
  onSearchChange,
  onSearchSubmit,
  onRemoveChip,
  onOpenFilters,
  onCloseFilters,
}: ExploreShelfSearchBarProps) {
  const hiddenTokenCount = chips.length - visibleTokens.length;

  return (
    <div className="hw-e7-hero-row">
      <h1 className="hw-e7-h1">Explore</h1>
      <form
        className="hw-e7-qbar"
        role="search"
        aria-label="Explore stories"
        onSubmit={(event) => {
          event.preventDefault();
          onSearchSubmit();
        }}
      >
        <div className="hw-e7-field">
          <SearchIcon />
          {visibleTokens.length ? (
            <div className="hw-e7-toks" aria-label="Active filters">
              {visibleTokens.map((chip) => (
                <button
                  key={chip.key}
                  type="button"
                  className={`hw-e7-tok${chip.out ? " is-out" : ""}`}
                  aria-label={`Remove filter: ${chip.out ? `NOT ${chip.label}` : chip.label}`}
                  onClick={() => onRemoveChip(chip.remove(chipQuery))}
                >
                  {chip.out ? <span className="hw-e7-tok__not">NOT</span> : null}
                  <span className="hw-e7-tok__label">{chip.label}</span>
                  <span className="hw-e7-tok__x" aria-hidden="true">
                    <CloseIcon />
                  </span>
                </button>
              ))}
              {hiddenTokenCount > 0 ? (
                <button
                  type="button"
                  className="hw-e7-tok hw-e7-tok--more"
                  onClick={onOpenFilters}
                >
                  +{hiddenTokenCount} more
                </button>
              ) : null}
            </div>
          ) : null}
          <label className="screen-reader-text" htmlFor="hw-explore-search">
            Search stories
          </label>
          <input
            id="hw-explore-search"
            type="search"
            value={searchValue}
            placeholder={searchPlaceholder}
            autoComplete="off"
            onChange={(event) => onSearchChange(event.target.value)}
            onKeyDown={(event) => {
              if (event.key !== "Backspace" || searchValue || !chips.length) return;
              event.preventDefault();
              const last = chips[chips.length - 1];
              if (last) onRemoveChip(last.remove(chipQuery));
            }}
          />
        </div>
        <button
          type="button"
          className={`hw-e7-btn hw-e7-fbtn hw-e7-hit${filtersOpen ? " is-open" : ""}`}
          aria-expanded={filtersOpen}
          aria-haspopup="dialog"
          aria-controls="hw-explore-panel"
          aria-label={filterCount > 0 ? `Filters, ${filterCount} active` : "Filters"}
          onClick={() => (filtersOpen ? onCloseFilters() : onOpenFilters())}
        >
          <FilterIcon />
          <span>Filters</span>
          {filterCount > 0 ? <span className="hw-e7-nb">{filterCount}</span> : null}
        </button>
        {phone && onToggleMobView ? (
          <button
            type="button"
            className="hw-e7-btn hw-e7-mob-vbtn"
            aria-label={mobView === "grid" ? "Switch to list view" : "Switch to cover grid view"}
            aria-pressed={mobView === "grid"}
            onClick={onToggleMobView}
          >
            {mobView === "grid" ? (
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.85" strokeLinecap="round" aria-hidden="true">
                <path d="M4 6h16M4 12h16M4 18h10" />
              </svg>
            ) : (
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.85" strokeLinecap="round" aria-hidden="true">
                <rect x="3" y="3" width="7" height="7" rx="1" />
                <rect x="14" y="3" width="7" height="7" rx="1" />
                <rect x="3" y="14" width="7" height="7" rx="1" />
                <rect x="14" y="14" width="7" height="7" rx="1" />
              </svg>
            )}
          </button>
        ) : null}
        <button type="submit" className="hw-e7-btn hw-e7-btn--pri hw-e7-hit">
          Search
        </button>
      </form>
    </div>
  );
}
