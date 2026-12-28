import { useEffect, useMemo, useRef, useState, type CSSProperties } from "react";
import type { WpExploreBootstrap } from "../../../islands/explore/bootstrap";
import {
  defaultExploreSortDir,
  isExploreCatalogSort,
} from "../../../islands/explore/fetchExplore";
import { Plank } from "../../../shared/h3/icons";
import { HubWantToReadProvider } from "../../../shared/h3/hubWantToRead";
import { WantToReadPin } from "../../../shared/h3/wantToReadKit";
import { StoryModalProvider } from "../../../shared/story-modal";
import { Book, Cap, H3ShelfProvider } from "../../../shared/h3/shelf";
import { useMediaMax } from "../../../lib/useSwipeNav";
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
  FALLBACK_LANES,
  FALLBACK_SORTS,
  LIGHTS,
  plain,
  useShelfCols,
} from "./exploreShelfHelpers";
import { CloseIcon } from "./ExploreShelfIcons";
import { ExploreShelfPager } from "./ExploreShelfPager";
import { ExploreShelfSearchBar } from "./ExploreShelfSearchBar";
import { HomeShelfCorners, HomeShelfLedgeDecor } from "../../home/h3/HomeShelfSceneOverlay";
import "../../home/h3/home-shelf-scenes.css";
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
  const [mobView, setMobView] = useState<"list" | "grid">("list");
  const measureRef = useRef<HTMLDivElement>(null);
  const { cols, gap: gridGap, coverW } = useShelfCols(measureRef);
  const perPageOptions = useMemo(() => explorePerPageOptions(cols), [cols]);
  const fittedPerPage = perPageOptions.includes(query.perPage) ? query.perPage : explorePerPageForCols(cols);
  // Snap to a whole-row page size when cols change (24@8 → 28@14). Keep valid dropdown picks.
  useEffect(() => {
    if (query.perPage !== fittedPerPage) onPerPageChange(fittedPerPage);
  }, [fittedPerPage, onPerPageChange, query.perPage]);
  const narrow = useMediaMax(1180);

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
  const rows: ExploreItem[][] = [];
  const rowSize = phone ? realItems.length : cols;
  for (let i = 0; i < realItems.length; i += rowSize) {
    rows.push(realItems.slice(i, i + rowSize));
  }

  const chipQuery = tokenQuery ?? query;
  const chips = useMemo(() => activeChips(chipQuery, schema), [chipQuery, schema]);
  const fieldTokenCap = phone ? 0 : narrow ? 1 : 3;
  const visibleTokens = chips.slice(0, fieldTokenCap);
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
  const gridStyle = { "--cols": cols, "--grid-gap": `${Math.round(gridGap * 100) / 100}px` } as CSSProperties;

  return (
    <H3ShelfProvider value={{ boot: shelfBoot }}>
    <HubWantToReadProvider
      loggedIn={Boolean(boot.loggedIn)}
      boot={shelfBoot}
      initialIds={wtrIds}
    >
    <StoryModalProvider mode={phone ? "modal" : "popover"}>
    <div className={`hw-h3 hw-shelf-host hw-e7-page${phone ? " is-phone" : ""}`}>
      <div className="hw-e7-w">
        <div className="hw-e7-head">
          <ExploreShelfSearchBar
            phone={phone}
            mobView={mobView}
            onToggleMobView={() => setMobView((v) => (v === "list" ? "grid" : "list"))}
            searchValue={searchValue}
            searchPlaceholder={searchPlaceholder}
            chips={chips}
            visibleTokens={visibleTokens}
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

          <ExploreShelfControls
            phone={phone}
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
        </div>

        {phone && chips.length ? (
          <div className="hw-e7-chips hw-e7-chips--swipe" aria-label="Active filters">
            {chips.map((chip) => {
              const label = chip.out ? `NOT ${chip.label}` : chip.label;
              return (
                <button
                  key={chip.key}
                  type="button"
                  className={`hw-e7-chip hw-e7-hit${chip.out ? " is-out" : " is-on"}`}
                  aria-label={`Remove filter: ${label}`}
                  onClick={() => onRemoveChip(chip.remove(chipQuery))}
                >
                  <span>{label}</span>
                  <CloseIcon />
                </button>
              );
            })}
            <button type="button" className="hw-e7-link hw-e7-hit" onClick={onClearAll}>
              Clear all
            </button>
          </div>
        ) : null}

        {error ? <p className="hw-e7-status">{error}</p> : null}

        <div ref={measureRef} className="hw-e7-measure" aria-hidden="true" />
        <div className={`hw-e7-grid${loading ? " hw-e7-loading" : ""}${phone && mobView === "grid" ? " is-mob-grid" : ""}`}>
          <HomeShelfCorners compact />
          {!loading && payload && realItems.length === 0 ? (
            <div className="hw-e7-empty">
              <h2>No stories match</h2>
              <p>{payload.empty_message || "Try removing a filter, or clear the search."}</p>
              <button type="button" className="hw-e7-btn hw-e7-hit" onClick={onClearAll}>
                Clear all
              </button>
            </div>
          ) : null}
          {rows.map((row, i) => (
            <div
              key={phone ? "phone" : `row-${i}-${row[0].id}`}
              className={phone ? undefined : "hw-e7-shelf"}
              style={phone ? undefined : gridStyle}
            >
              <div className={phone ? (mobView === "grid" ? "hw-e7-mob-grid" : "hw-e7-mob-list") : "hw-e7-shelf-rail"} role="list">
                {row.map((item) => {
                  /* Rank tabs only for top-3 podium finishes in ranking/lane order — catalog sorts hide them. */
                  const rank = !catalogOn && item.rank > 0 && item.rank <= 6 ? item.rank : undefined;
                  const card = bookCardFromItem(item);
                  const isGrid = phone && mobView === "grid";
                  return (
                    <article
                      key={item.id}
                      className={phone ? (isGrid ? "hw-e7-mob-card" : "hw-e7-book-row") : "hw-e7-card"}
                      role="listitem"
                    >
                      <Book card={card} w={phone ? (isGrid ? 112 : 60) : coverW} rank={rank} wtrPin={!phone || isGrid} />
                      <Cap
                        className="hw-e7-cap"
                        card={card}
                        link
                        titlePlain={phone ? undefined : plain(item.card?.title || item.title)}
                      >
                        {phone && !isGrid && (
                          <>
                            {card.genre && <span className="hw-e7-genre">{plain(card.genre)}</span>}
                          </>
                        )}
                      </Cap>
                      {phone && !isGrid && <WantToReadPin card={card} />}
                    </article>
                  );
                })}
                {!phone && (
                  <Plank l={1} lx={LIGHTS[i % LIGHTS.length]} className="cplank full hw-e7-plank">
                    <HomeShelfLedgeDecor />
                  </Plank>
                )}
              </div>
            </div>
          ))}
        </div>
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
