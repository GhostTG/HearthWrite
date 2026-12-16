import { useRef } from "react";
import type { ExploreQueryState } from "../../../types/explore";
import type { ActiveChip } from "../exploreLabels";
import { CloseIcon, FilterIcon, SearchIcon } from "./ExploreShelfIcons";

type ExploreShelfSearchBarProps = {
  phone: boolean;
  searchValue: string;
  searchPlaceholder: string;
  chips: ActiveChip[];
  visibleTokens: ActiveChip[];
  hiddenTokenCount: number;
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
  phone,
  searchValue,
  searchPlaceholder,
  chips,
  visibleTokens,
  hiddenTokenCount,
  chipQuery,
  filterCount,
  filtersOpen,
  onSearchChange,
  onSearchSubmit,
  onRemoveChip,
  onOpenFilters,
  onCloseFilters,
}: ExploreShelfSearchBarProps) {
  const searchInputRef = useRef<HTMLInputElement>(null);

  return (
    <div className="hw-e7-hero-row">
      <h1 className="hw-e7-h1">Explore</h1>
      <form
        className={`hw-e7-qbar${phone ? " is-stacked" : ""}`}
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
            ref={searchInputRef}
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
        <button type="submit" className="hw-e7-btn hw-e7-btn--pri hw-e7-hit">
          Search
        </button>
      </form>
    </div>
  );
}
