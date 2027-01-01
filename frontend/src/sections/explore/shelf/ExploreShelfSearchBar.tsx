import { useEffect, useId, useRef, useState } from "react";
import { fetchExploreSuggest } from "../../../islands/explore/fetchExplore";
import type {
  ExploreQueryState,
  ExploreSuggestPayload,
  ExploreSuggestTag,
} from "../../../types/explore";
import type { ActiveChip } from "../exploreLabels";
import { CloseIcon, FilterIcon, SearchIcon } from "./ExploreShelfIcons";

type ExploreShelfSearchBarProps = {
  phone?: boolean;
  mobView?: "list" | "grid";
  onToggleMobView?: () => void;
  searchValue: string;
  searchPlaceholder: string;
  suggestEndpoint?: string;
  restNonce?: string;
  chips: ActiveChip[];
  visibleTokens: ActiveChip[];
  chipQuery: ExploreQueryState;
  filterCount: number;
  filtersOpen: boolean;
  onSearchChange: (value: string) => void;
  onSearchSubmit: () => void;
  onPickSuggestionTag?: (tag: ExploreSuggestTag) => void;
  onPickSuggestionAuthor?: (authorName: string) => void;
  onRemoveChip: (next: ExploreQueryState) => void;
  onOpenFilters: () => void;
  onCloseFilters: () => void;
};

type FlatOption =
  | { kind: "story"; key: string; url: string; label: string; sub: string; cover?: string }
  | { kind: "author"; key: string; name: string; label: string; sub: string }
  | { kind: "tag"; key: string; tag: ExploreSuggestTag; label: string; sub: string };

export function ExploreShelfSearchBar({
  phone = false,
  mobView = "list",
  onToggleMobView,
  searchValue,
  searchPlaceholder,
  suggestEndpoint,
  restNonce,
  chips,
  visibleTokens,
  chipQuery,
  filterCount,
  filtersOpen,
  onSearchChange,
  onSearchSubmit,
  onPickSuggestionTag,
  onPickSuggestionAuthor,
  onRemoveChip,
  onOpenFilters,
  onCloseFilters,
}: ExploreShelfSearchBarProps) {
  const hiddenTokenCount = chips.length - visibleTokens.length;
  const listboxId = useId();
  const fieldWrapRef = useRef<HTMLDivElement>(null);
  const [focused, setFocused] = useState(false);
  const [suggestEntry, setSuggestEntry] = useState<{ q: string; data: ExploreSuggestPayload } | null>(null);
  const [activeIdx, setActiveIdx] = useState(-1);
  const trimmedQ = searchValue.trim();

  useEffect(() => {
    if (!suggestEndpoint || !focused || trimmedQ.length < 2) {
      return undefined;
    }
    const controller = new AbortController();
    let cancelled = false;
    const timer = window.setTimeout(() => {
      void fetchExploreSuggest(suggestEndpoint, trimmedQ, restNonce, controller.signal)
        .then((res) => {
          if (cancelled) return;
          setSuggestEntry({ q: trimmedQ, data: res });
          setActiveIdx(-1);
        })
        .catch(() => {});
    }, 180);
    return () => {
      cancelled = true;
      controller.abort();
      window.clearTimeout(timer);
    };
  }, [focused, restNonce, suggestEndpoint, trimmedQ]);

  const suggest = focused && trimmedQ.length >= 2 && suggestEntry?.q === trimmedQ ? suggestEntry.data : null;

  useEffect(() => {
    const onDocDown = (event: MouseEvent) => {
      if (fieldWrapRef.current && !fieldWrapRef.current.contains(event.target as Node)) {
        setFocused(false);
      }
    };
    document.addEventListener("mousedown", onDocDown);
    return () => document.removeEventListener("mousedown", onDocDown);
  }, []);

  const options: FlatOption[] = [];
  if (suggest) {
    for (const s of suggest.stories) {
      options.push({
        kind: "story",
        key: `st-${s.id}`,
        url: s.url,
        label: s.title,
        sub: [s.author, s.genre].filter(Boolean).join(" · "),
        cover: s.cover,
      });
    }
    for (const a of suggest.authors) {
      options.push({
        kind: "author",
        key: `au-${a.id}`,
        name: a.name,
        label: a.name,
        sub: `${a.story_count} ${a.story_count === 1 ? "story" : "stories"}`,
      });
    }
    for (const t of suggest.tags) {
      options.push({
        kind: "tag",
        key: `tg-${t.kind}-${t.category}-${t.slug}`,
        tag: t,
        label: t.name,
        sub: `${t.category_label}${t.count > 0 ? ` · ${t.count}` : ""}`,
      });
    }
  }
  const showMenu = focused && searchValue.trim().length >= 2 && options.length > 0;

  const chooseOption = (opt: FlatOption) => {
    setFocused(false);
    setSuggestEntry(null);
    setActiveIdx(-1);
    if (opt.kind === "story") {
      window.location.href = opt.url;
      return;
    }
    if (opt.kind === "author") {
      onSearchChange(opt.name);
      if (onPickSuggestionAuthor) onPickSuggestionAuthor(opt.name);
      else onSearchSubmit();
      return;
    }
    if (onPickSuggestionTag) {
      onPickSuggestionTag(opt.tag);
    }
  };

  return (
    <div className="hw-e7-hero-row">
      <h1 className="hw-e7-h1">Explore</h1>
      <form
        className="hw-e7-qbar"
        role="search"
        aria-label="Explore stories"
        onSubmit={(event) => {
          event.preventDefault();
          setFocused(false);
          onSearchSubmit();
        }}
      >
        <div className="hw-e7-field-wrap" ref={fieldWrapRef}>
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
              role="combobox"
              aria-expanded={showMenu}
              aria-controls={showMenu ? listboxId : undefined}
              aria-autocomplete="list"
              value={searchValue}
              placeholder={searchPlaceholder}
              autoComplete="off"
              onFocus={() => setFocused(true)}
              onChange={(event) => onSearchChange(event.target.value)}
              onKeyDown={(event) => {
                if (showMenu) {
                  if (event.key === "ArrowDown") {
                    event.preventDefault();
                    setActiveIdx((i) => (i + 1) % options.length);
                    return;
                  }
                  if (event.key === "ArrowUp") {
                    event.preventDefault();
                    setActiveIdx((i) => (i <= 0 ? options.length - 1 : i - 1));
                    return;
                  }
                  if (event.key === "Escape") {
                    event.preventDefault();
                    setFocused(false);
                    return;
                  }
                  if (event.key === "Enter" && activeIdx >= 0 && options[activeIdx]) {
                    event.preventDefault();
                    chooseOption(options[activeIdx]);
                    return;
                  }
                }
                if (event.key !== "Backspace" || searchValue || !chips.length) return;
                event.preventDefault();
                const last = chips[chips.length - 1];
                if (last) onRemoveChip(last.remove(chipQuery));
              }}
            />
          </div>

          {showMenu ? (
            <div className="hw-e7-suggest" id={listboxId} role="listbox" aria-label="Search suggestions">
              {(["story", "author", "tag"] as const).map((group) => {
                const groupOpts = options.filter((o) => o.kind === group);
                if (!groupOpts.length) return null;
                const heading =
                  group === "story" ? "Stories" : group === "author" ? "Authors" : "Genres & Tags";
                return (
                  <div key={group} className="hw-e7-suggest__grp">
                    <div className="hw-e7-suggest__hd">{heading}</div>
                    {groupOpts.map((opt) => {
                      const idx = options.indexOf(opt);
                      const isActive = idx === activeIdx;
                      return (
                        <button
                          key={opt.key}
                          type="button"
                          role="option"
                          aria-selected={isActive}
                          className={`hw-e7-suggest__item${isActive ? " is-active" : ""}`}
                          onMouseDown={(e) => {
                            e.preventDefault();
                            chooseOption(opt);
                          }}
                        >
                          {opt.kind === "story" && opt.cover ? (
                            <img className="hw-e7-suggest__thumb" src={opt.cover} alt="" />
                          ) : null}
                          <span className="hw-e7-suggest__main">
                            <b>{opt.label}</b>
                            {opt.sub ? <em>{opt.sub}</em> : null}
                          </span>
                        </button>
                      );
                    })}
                  </div>
                );
              })}
            </div>
          ) : null}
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
