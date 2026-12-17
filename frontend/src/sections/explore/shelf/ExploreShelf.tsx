import { useEffect, useMemo, useRef, useState, type CSSProperties } from "react";
import { PromoCard, type PromoCardDTO } from "../../../components/PromoCard";
import type { WpExploreBootstrap } from "../../../islands/explore/bootstrap";
import {
  defaultExploreSortDir,
  isExploreCatalogSort,
} from "../../../islands/explore/fetchExplore";
import { Plank } from "../../../shared/h3/icons";
import { HubWantToReadProvider } from "../../../shared/h3/hubWantToRead";
import { StoryModalProvider } from "../../../shared/story-modal";
import { Book, Cap, H3ShelfProvider } from "../../../shared/h3/shelf";
import { usePhone } from "../../../phone";
import type {
  ExploreFiltersSchema,
  ExploreItem,
  ExploreQueryState,
  ExploreStoriesPayload,
} from "../../../types/explore";
import {
  ExploreFilterPanel,
  type ExploreFilterPanelProps,
} from "../ExploreFilterPanel";
import { activeChips } from "../exploreLabels";
import {
  explorePerPageForCols,
  explorePerPageOptions,
} from "./exploreGrid";
import { ExploreShelfControls } from "./ExploreShelfControls";
import {
  bookCardFromItem,
  capCardFromItem,
  FALLBACK_LANES,
  FALLBACK_SORTS,
  LIGHTS,
  plain,
  useShelfCols,
} from "./exploreShelfHelpers";
import { CloseIcon } from "./ExploreShelfIcons";
import { ExploreShelfPager } from "./ExploreShelfPager";
import { ExploreShelfSearchBar } from "./ExploreShelfSearchBar";
import "./explore-shelf.css";

export type ExploreShelfProps = {
  boot: WpExploreBootstrap;
  query: ExploreQueryState;
  /** When the panel is open, tokens mirror the draft (brief §3.2). */
  tokenQuery?: ExploreQueryState;
  schema: ExploreFiltersSchema | null;
  payload: ExploreStoriesPayload | null;
  loading: boolean;
  error: string;
  searchValue: string;
  filterCount: number;
  filtersOpen: boolean;
  forcePhone?: boolean;
  onSearchChange: (value: string) => void;
  onSearchSubmit: () => void;
  onLaneChange: (lane: string) => void;
  onCatalogSortChange: (sort: string) => void;
  onSortDirChange: (dir: "asc" | "desc") => void;
  onPerPageChange: (perPage: number) => void;
  onPageChange: (page: number) => void;
  onOpenFilters: () => void;
  onCloseFilters: () => void;
  onClearAll: () => void;
  onRemoveChip: (next: ExploreQueryState) => void;
  /** Live filter modal (shelf path). */
  filterPanel?: Omit<ExploreFilterPanelProps, "open" | "trapRootRef">;
};

export function ExploreShelf(props: ExploreShelfProps) {
  const {
    boot,
    query,
    tokenQuery,
    schema,
    payload,
    loading,
    error,
    searchValue,
    filterCount,
    filtersOpen,
    forcePhone = false,
    onSearchChange,
    onSearchSubmit,
    onLaneChange,
    onCatalogSortChange,
    onSortDirChange,
    onPerPageChange,
    onPageChange,
    onOpenFilters,
    onCloseFilters,
    onClearAll,
    onRemoveChip,
    filterPanel,
  } = props;
  const phone = usePhone() || forcePhone;
  const measureRef = useRef<HTMLDivElement>(null);
  const { cols, gap: gridGap, coverW } = useShelfCols(measureRef);
  const perPageOptions = useMemo(() => explorePerPageOptions(cols), [cols]);
  const fittedPerPage = useMemo(() => explorePerPageForCols(cols), [cols]);
  // Snap to a whole-row page size when cols change (24@8 → 28@14). Keep valid dropdown picks.
  useEffect(() => {
    if (perPageOptions.includes(query.perPage)) return;
    onPerPageChange(fittedPerPage);
  }, [fittedPerPage, onPerPageChange, perPageOptions, query.perPage]);
  const [tokenCap, setTokenCap] = useState(3);

  useEffect(() => {
    const syncCap = () => {
      const w = window.innerWidth;
      if (w <= 720) setTokenCap(0);
      else if (w <= 1180) setTokenCap(1);
      else setTokenCap(3);
    };
    syncCap();
    window.addEventListener("resize", syncCap);
    return () => window.removeEventListener("resize", syncCap);
  }, []);

  const lanes = schema?.suggested_lanes?.length
    ? schema.suggested_lanes
    : schema?.simple_sort_options?.length
      ? schema.simple_sort_options.map((sort) => ({ sort, label: schema.sort_labels?.[sort] || sort }))
      : FALLBACK_LANES;
  const sorts = schema?.catalog_sort_options?.length ? schema.catalog_sort_options : FALLBACK_SORTS;
  const catalogOn = isExploreCatalogSort(query.sortBy) || sorts.includes(query.sortBy);
  const sortDir = query.sortDir || defaultExploreSortDir(query.sortBy);

  const realItems = useMemo(
    () => (payload?.items ?? []).filter((item) => item.id > 0 && !item.card?.is_dummy),
    [payload],
  );
  const promos = (payload?.promos ?? []) as PromoCardDTO[];
  const rows = useMemo(() => {
    const out: Array<{ books: ExploreItem[]; light: string; key: string }> = [];
    for (let i = 0; i < realItems.length; i += cols) {
      const books = realItems.slice(i, i + cols);
      out.push({ books, light: LIGHTS[out.length % LIGHTS.length], key: `row-${out.length}-${books[0].id}` });
    }
    return out;
  }, [cols, realItems]);

  const chipQuery = tokenQuery ?? query;
  const chips = useMemo(() => activeChips(chipQuery, schema), [chipQuery, schema]);
  const fieldTokenCap = phone ? 0 : tokenCap;
  const visibleTokens = fieldTokenCap > 0 ? chips.slice(0, fieldTokenCap) : [];
  const hiddenTokenCount = fieldTokenCap > 0 ? Math.max(0, chips.length - fieldTokenCap) : 0;
  const total = payload?.flags?.catalog_total ?? payload?.pagination.total ?? realItems.length;
  const page = payload?.pagination.page ?? query.page;
  const perPage = payload?.pagination.per_page ?? query.perPage;
  const totalPages = Math.max(1, payload?.flags?.catalog_pages ?? payload?.pagination.total_pages ?? 1);
  const storyWord = total === 1 ? "story" : "stories";
  const searchPlaceholder = chips.length
    ? "Add a title, an author, a feeling…"
    : phone
      ? "Search stories…"
      : "A title, an author, a feeling…";

  const shelfBoot = useMemo(
    () => ({ ajaxUrl: boot.ajaxUrl, nonce: boot.nonce, restUrl: boot.restUrl, restNonce: boot.restNonce }),
    [boot],
  );
  const wtrIds = useMemo(
    () => realItems.filter((item) => Number(item.is_want_to_read) > 0).map((item) => item.id),
    [realItems],
  );

  return (
    <H3ShelfProvider value={{ boot: shelfBoot }}>
    <HubWantToReadProvider
      loggedIn={Boolean(boot.loggedIn)}
      boot={shelfBoot}
      initialIds={wtrIds}
    >
    <StoryModalProvider>
    <div className={`hw-h3 hw-e7-page${phone ? " is-phone" : ""}`}>
      <div className="hw-e7-w">
        <div className="hw-e7-head">
          <ExploreShelfSearchBar
            phone={phone}
            searchValue={searchValue}
            searchPlaceholder={searchPlaceholder}
            chips={chips}
            visibleTokens={visibleTokens}
            hiddenTokenCount={hiddenTokenCount}
            chipQuery={chipQuery}
            filterCount={filterCount}
            filtersOpen={filtersOpen}
            onSearchChange={onSearchChange}
            onSearchSubmit={onSearchSubmit}
            onRemoveChip={onRemoveChip}
            onOpenFilters={onOpenFilters}
            onCloseFilters={onCloseFilters}
          />
          {filterPanel ? (
            <ExploreFilterPanel {...filterPanel} open={filtersOpen} />
          ) : null}

          {/* Desktop: lanes above the shelf. Phone controls render after the grid. */}
          {!phone ? (
            <ExploreShelfControls
              phone={false}
              lanes={lanes}
              sorts={sorts}
              schema={schema}
              query={query}
              catalogOn={catalogOn}
              sortDir={sortDir}
              total={total}
              storyWord={storyWord}
              perPageOptions={perPageOptions}
              fittedPerPage={fittedPerPage}
              onLaneChange={onLaneChange}
              onPerPageChange={onPerPageChange}
              onCatalogSortChange={onCatalogSortChange}
              onSortDirChange={onSortDirChange}
            />
          ) : null}
        </div>

        {phone && chips.length ? (
          <div className="hw-e7-chips hw-e7-chips--swipe" aria-label="Active filters">
            {chips.map((chip) => (
              <button
                key={chip.key}
                type="button"
                className={`hw-e7-chip hw-e7-hit${chip.out ? " is-out" : " is-on"}`}
                aria-label={`Remove filter: ${chip.out ? `NOT ${chip.label}` : chip.label}`}
                onClick={() => onRemoveChip(chip.remove(chipQuery))}
              >
                <span>{chip.out ? `NOT ${chip.label}` : chip.label}</span>
                <CloseIcon />
              </button>
            ))}
            <button type="button" className="hw-e7-link hw-e7-hit" onClick={onClearAll}>
              Clear all
            </button>
          </div>
        ) : null}

        {error ? <p className="hw-e7-status">{error}</p> : null}

        <div ref={measureRef} className="hw-e7-measure" aria-hidden="true" />
        <div className={`hw-e7-grid${loading ? " hw-e7-loading" : ""}`}>
          {!loading && payload && realItems.length === 0 ? (
            <div className="hw-e7-empty">
              <h2>No stories match</h2>
              <p>{payload.empty_message || "Try removing a filter, or clear the search."}</p>
              <button type="button" className="hw-e7-btn hw-e7-hit" onClick={onClearAll}>
                Clear all
              </button>
            </div>
          ) : null}
          {rows.map((row) => (
            <div
              key={row.key}
              className="hw-e7-shelf"
              style={
                {
                  ["--cols" as string]: cols,
                  ["--grid-gap" as string]: `${Math.round(gridGap * 100) / 100}px`,
                } as CSSProperties
              }
            >
              <div className="hw-e7-shelf-rail" role="list">
                {row.books.map((item) => {
                  /* Rank tabs only in ranking/lane order — catalog sorts hide them. */
                  const rank = !catalogOn && item.rank > 0 ? item.rank : undefined;
                  return (
                    <article key={item.id} className="hw-e7-card" role="listitem">
                      <Book card={bookCardFromItem(item)} w={coverW} rank={rank} />
                      <Cap
                        className="hw-e7-cap"
                        card={capCardFromItem(item)}
                        link={false}
                        titlePlain={plain(item.card?.title || item.title)}
                      />
                    </article>
                  );
                })}
                <Plank l={1} lx={row.light} className="cplank full hw-e7-plank" />
              </div>
            </div>
          ))}
        </div>
        {promos.length ? (
          <div
            className="hw-e7-promos"
            style={
              {
                ["--cols" as string]: cols,
                ["--grid-gap" as string]: `${Math.round(gridGap * 100) / 100}px`,
                ["--grid-cov" as string]: `${Math.round(coverW * 100) / 100}px`,
              } as CSSProperties
            }
          >
            {promos.map((promo) => (
              <div key={promo.id} className="hw-e7-promo">
                <PromoCard promo={promo} />
              </div>
            ))}
          </div>
        ) : null}

        {/* Phone: lists/sort sit under stories so the first viewport is books, not chips. */}
        {phone ? (
          <ExploreShelfControls
            phone
            lanes={lanes}
            sorts={sorts}
            schema={schema}
            query={query}
            catalogOn={catalogOn}
            sortDir={sortDir}
            total={total}
            storyWord={storyWord}
            perPageOptions={perPageOptions}
            fittedPerPage={fittedPerPage}
            onLaneChange={onLaneChange}
            onPerPageChange={onPerPageChange}
            onCatalogSortChange={onCatalogSortChange}
            onSortDirChange={onSortDirChange}
          />
        ) : null}

        {payload && total > 0 ? (
          <ExploreShelfPager
            total={total}
            storyWord={storyWord}
            page={page}
            totalPages={totalPages}
            perPage={perPage}
            onPageChange={onPageChange}
          />
        ) : null}
      </div>
    </div>
    </StoryModalProvider>
    </HubWantToReadProvider>
    </H3ShelfProvider>
  );
}
