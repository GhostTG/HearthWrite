import { useEffect, useId, useMemo, useRef, useState, type CSSProperties } from "react";
import { PromoCard, type PromoCardDTO } from "../../../components/PromoCard";
import type { WpExploreBootstrap } from "../../../islands/explore/bootstrap";
import {
  defaultExploreSortDir,
  isExploreCatalogSort,
} from "../../../islands/explore/fetchExplore";
import { isRealCover } from "../../home/h3/h3data";
import { RoomFollowButton } from "../../home/RoomFollowButton";
import { Plank } from "../../../shared/h3/icons";
import { CapStats } from "../../../shared/h3/shelf";
import type { CardDTO } from "../../../types/card";

import { H3_CLOTH_BLEND, H3_CLOTH_FALLBACK } from "../../../tokens/readerThemeSwatches";
import { usePhone } from "../../../phone";
import {
  EXPLORE_PER_PAGE_OPTIONS,
  type ExploreFiltersSchema,
  type ExploreItem,
  type ExploreLane,
  type ExploreQueryState,
  type ExploreStoriesPayload,
} from "../../../types/explore";
import {
  ExploreFilterPanel,
  type ExploreFilterPanelProps,
} from "../ExploreFilterPanel";
import { activeChips } from "../room/exploreRoomLabels";
import { EXPLORE_GRID_COV, exploreFitRow, type ExploreGridFit } from "./exploreGrid";
import "./explore-shelf.css";

const FALLBACK_LANES: ExploreLane[] = [
  { sort: "momentum", label: "Trending" },
  { sort: "popularity", label: "Popular" },
  { sort: "bingeability", label: "Bingeable" },
  { sort: "hidden_gem", label: "Hidden Gems" },
  { sort: "new", label: "New & Noteworthy" },
];

const FALLBACK_SORTS = [
  "title",
  "word_count",
  "chapters",
  "published",
  "recently_updated",
  "most_followed",
  "most_readers",
  "most_views",
];

const LIGHTS = ["18%", "72%", "38%"];

/** CapStats card: real rating/views/chapters only — never invent sample stats. */
function capCardFromItem(item: ExploreItem): CardDTO {
  const card = item.card;
  const base: CardDTO = card || {
    id: item.id,
    title: item.title,
    url: item.url,
    cover: "",
    author: "",
    genre: "",
    rating: 0,
    readers: 0,
    views: 0,
    excerpt: "",
  };
  return {
    ...base,
    id: item.id,
    rating: Number(base.rating) || Number(item.rating_weighted) || 0,
    views: Math.max(0, Math.round(Number(base.views) || Number(item.views) || 0)),
    chapters: Math.max(0, Math.round(Number(base.chapters) || Number(item.chapter_count) || 0)),
    readers: Math.max(0, Math.round(Number(base.readers) || Number(item.readers) || 0)),
  };
}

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
  /** Live filter panel (shelf path). */
  filterPanel?: Omit<ExploreFilterPanelProps, "open" | "trapRootRef">;
};

function SearchIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
      <circle cx="11" cy="11" r="6.5" />
      <path d="M16 16l4 4" />
    </svg>
  );
}

function FilterIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" aria-hidden="true">
      <path d="M4 7h9M17 7h3M4 17h3M11 17h9" />
      <circle cx="15" cy="7" r="2" />
      <circle cx="9" cy="17" r="2" />
    </svg>
  );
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

function useShelfCols(measureRef: React.RefObject<HTMLElement | null>): ExploreGridFit {
  const [fit, setFit] = useState<ExploreGridFit>({ cols: 2, gap: 24, coverW: EXPLORE_GRID_COV });
  useEffect(() => {
    const el = measureRef.current;
    if (!el) return;
    const sync = () => {
      setFit(exploreFitRow(el.clientWidth));
    };
    sync();
    if (typeof ResizeObserver === "undefined") {
      window.addEventListener("resize", sync);
      return () => window.removeEventListener("resize", sync);
    }
    const ro = new ResizeObserver(sync);
    ro.observe(el);
    window.addEventListener("resize", sync);
    return () => {
      ro.disconnect();
      window.removeEventListener("resize", sync);
    };
  }, [measureRef]);
  return fit;
}

function pageWindow(page: number, total: number): Array<number | "gap"> {
  if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1);
  const out: Array<number | "gap"> = [1];
  const lo = Math.max(2, page - 1);
  const hi = Math.min(total - 1, page + 1);
  if (lo > 2) out.push("gap");
  for (let p = lo; p <= hi; p += 1) out.push(p);
  if (hi < total - 1) out.push("gap");
  out.push(total);
  return out;
}

function plain(text: string): string {
  if (!text || !text.includes("&")) return text;
  return text
    .replace(/&#8217;|&#x2019;|&rsquo;/gi, "\u2019")
    .replace(/&#8216;|&#x2018;|&lsquo;/gi, "\u2018")
    .replace(/&#8220;|&#x201C;|&ldquo;/gi, "\u201c")
    .replace(/&#8221;|&#x201D;|&rdquo;/gi, "\u201d")
    .replace(/&#8211;|&ndash;/gi, "\u2013")
    .replace(/&#8212;|&mdash;/gi, "\u2014")
    .replace(/&#038;|&amp;/g, "&")
    .replace(/&quot;/g, "\"")
    .replace(/&#039;|&apos;/g, "'");
}

function hoverStat(item: ExploreItem): { genre: string; stat: string } {
  const card = item.card;
  const genre = plain(card?.genre?.trim() || "");
  const reads = card?.readers || 0;
  const rating = card?.rating || 0;
  const stat = [
    rating > 0 ? `★ ${rating.toFixed(1)}` : "",
    reads > 0 ? `${reads.toLocaleString()} ${reads === 1 ? "read" : "reads"}` : "",
  ]
    .filter(Boolean)
    .join(" · ");
  return { genre, stat };
}

function Cover({
  item,
  boot,
  phone,
  coverW,
  rank,
}: {
  item: ExploreItem;
  boot: WpExploreBootstrap;
  phone: boolean;
  coverW: number;
  /** Global lane rank tab (Home `.rk`). Omit for catalog sorts. */
  rank?: number;
}) {
  const card = item.card;
  const title = plain(card?.title || item.title || "Story");
  const url = card?.url || item.url || "#";
  const excerpt = plain(card?.excerpt?.trim() || "");
  const { genre, stat } = hoverStat(item);
  const cloth = (card as { cloth?: [string, string] } | undefined)?.cloth || [...H3_CLOTH_FALLBACK];
  const [bg, fg] = cloth;
  const showRank = typeof rank === "number" && rank > 0;
  return (
    <div className={`bk${showRank ? " trk" : ""}`}>
      <div className="cov" style={{ width: coverW }}>
        <a className="cvl" href={url} aria-label={title}>
          {isRealCover(card?.cover) ? (
            <img src={card!.cover} alt="" loading="lazy" decoding="async" />
          ) : (
            <div
              className="ccov"
              style={{
                fontSize: `${Math.max(8, coverW * 0.125).toFixed(1)}px`,
                background: `radial-gradient(120% 80% at 50% 30%,color-mix(in srgb,${bg} 80%,${H3_CLOTH_BLEND} 8%),${bg})`,
                color: fg,
              }}
            >
              <b>{title}</b>
              {card?.author ? <em>{plain(card.author)}</em> : null}
            </div>
          )}
        </a>
        {showRank ? <span className={`rk${rank <= 3 ? " top" : ""}`}>{rank}</span> : null}
        {!phone ? (
          <div className="ov">
            <div className="ovi">
              {genre ? <span className="g">{genre}</span> : null}
              {stat ? <span className="stt">{stat}</span> : null}
              {excerpt ? <p>{excerpt}</p> : null}
              <div className="bt">
                <a className="vm" href={url}>
                  <span className="vw">View </span>more
                </a>
                <RoomFollowButton storyId={item.id} title={title} boot={boot} className="fo" variant="icon" />
              </div>
            </div>
          </div>
        ) : (
          <RoomFollowButton storyId={item.id} title={title} boot={boot} className="fo pin" variant="icon" />
        )}
      </div>
    </div>
  );
}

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
  const moreRef = useRef<HTMLDivElement>(null);
  const searchInputRef = useRef<HTMLInputElement>(null);
  const qwrapRef = useRef<HTMLDivElement>(null);
  const [moreOpen, setMoreOpen] = useState(false);
  const moreId = useId();
  const [tokenCap, setTokenCap] = useState(4);
  const [scrimTop, setScrimTop] = useState(168);

  useEffect(() => {
    if (!filtersOpen || !qwrapRef.current) return undefined;
    const sync = () => {
      const rect = qwrapRef.current?.getBoundingClientRect();
      if (rect) setScrimTop(Math.max(0, Math.round(rect.bottom)));
    };
    sync();
    window.addEventListener("resize", sync);
    window.addEventListener("scroll", sync, true);
    return () => {
      window.removeEventListener("resize", sync);
      window.removeEventListener("scroll", sync, true);
    };
  }, [filtersOpen]);

  /* Phone sheet must sit above wood nav + phone tabbar (z ~12000). */
  useEffect(() => {
    if (!filtersOpen || !phone) return undefined;
    document.documentElement.classList.add("hw-e7-sheet-open");
    document.body.classList.add("hw-e7-sheet-open");
    return () => {
      document.documentElement.classList.remove("hw-e7-sheet-open");
      document.body.classList.remove("hw-e7-sheet-open");
    };
  }, [filtersOpen, phone]);

  useEffect(() => {
    const syncCap = () => {
      const w = window.innerWidth;
      if (w <= 720) setTokenCap(0);
      else if (w <= 1180) setTokenCap(2);
      else setTokenCap(4);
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

  const { shown, more } = useMemo(() => {
    if (phone || lanes.length <= 6) return { shown: lanes, more: [] as ExploreLane[] };
    const head = lanes.slice(0, 5);
    let rest = lanes.slice(5);
    const active = rest.find((lane) => lane.sort === query.lane);
    if (active) {
      const swapped = [...head.slice(0, 4), active];
      rest = lanes.filter((lane) => !swapped.some((row) => row.sort === lane.sort));
      return { shown: swapped, more: rest };
    }
    return { shown: head, more: rest };
  }, [lanes, phone, query.lane]);

  useEffect(() => {
    if (!moreOpen) return undefined;
    const onDoc = (event: MouseEvent) => {
      if (moreRef.current && !moreRef.current.contains(event.target as Node)) setMoreOpen(false);
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setMoreOpen(false);
    };
    document.addEventListener("mousedown", onDoc);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onDoc);
      document.removeEventListener("keydown", onKey);
    };
  }, [moreOpen]);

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

  return (
    <div className={`hw-h3 hw-e7-page${phone ? " is-phone" : ""}`}>
<div className="hw-e7-w">
        <div className="hw-e7-head">
          <h1 className="hw-e7-h1">Explore</h1>
          <div ref={qwrapRef} className={`hw-e7-qwrap${filtersOpen ? " is-open" : ""}`}>
            <form
              className={`hw-e7-qbar${phone ? " is-stacked" : ""}${filtersOpen ? " is-open" : ""}`}
              role="search"
              onSubmit={(event) => {
                event.preventDefault();
                onSearchSubmit();
              }}
            >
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
                <span className={phone ? "hw-e7-flabel" : undefined}>
                  {phone && filterCount > 0 ? `Filters · ${filterCount}` : "Filters"}
                </span>
                {filterCount > 0 && !phone ? <span className="hw-e7-nb">{filterCount}</span> : null}
                {!filtersOpen ? (
                  <span className="hw-e7-fchev" aria-hidden="true">
                    <Caret />
                  </span>
                ) : null}
              </button>
              <button type="submit" className="hw-e7-btn hw-e7-btn--pri hw-e7-hit">
                Search
              </button>
            </form>
            {filterPanel ? (
              <ExploreFilterPanel
                {...filterPanel}
                open={filtersOpen}
                trapRootRef={qwrapRef}
              />
            ) : null}
          </div>
          {filtersOpen ? (
            <div
              className="hw-e7-panel-scrim"
              style={{ "--hw-e7-scrim-top": `${scrimTop}px` } as CSSProperties}
              onClick={onCloseFilters}
              aria-hidden="true"
            />
          ) : null}
        </div>

        <div className="hw-e7-ctl">
          <div className="hw-e7-seg hw-e7-lanes" role="group" aria-label="Lists">
            {shown.map((lane) => (
              <button
                key={lane.sort}
                type="button"
                className={`hw-e7-hit${query.lane === lane.sort ? " is-on" : ""}`}
                aria-pressed={query.lane === lane.sort}
                onClick={() => onLaneChange(lane.sort)}
              >
                {lane.label}
              </button>
            ))}
            {more.length ? (
              <div className="hw-e7-more" ref={moreRef}>
                <button
                  type="button"
                  className={`hw-e7-hit${more.some((lane) => lane.sort === query.lane) ? " is-on" : ""}`}
                  aria-expanded={moreOpen}
                  aria-controls={moreId}
                  onClick={() => setMoreOpen((open) => !open)}
                >
                  More
                  <Caret />
                </button>
                {moreOpen ? (
                  <div id={moreId} className="hw-e7-more-pop" role="listbox" aria-label="More lists">
                    {more.map((lane) => (
                      <button
                        key={lane.sort}
                        type="button"
                        role="option"
                        aria-selected={query.lane === lane.sort}
                        className={`hw-e7-hit${query.lane === lane.sort ? " is-on" : ""}`}
                        onClick={() => {
                          onLaneChange(lane.sort);
                          setMoreOpen(false);
                        }}
                      >
                        {lane.label}
                      </button>
                    ))}
                  </div>
                ) : null}
              </div>
            ) : null}
          </div>
          <div className="hw-e7-tools">
            <span className="hw-e7-count">
              {total.toLocaleString()} {storyWord}
            </span>
            <label className="hw-e7-sel">
              <span className="k">Per page</span>
              <select
                aria-label="Per page"
                value={query.perPage}
                onChange={(event) => onPerPageChange(Number(event.target.value))}
              >
                {EXPLORE_PER_PAGE_OPTIONS.map((n) => (
                  <option key={n} value={n}>
                    {n}
                  </option>
                ))}
              </select>
              <Caret />
            </label>
            <label className="hw-e7-sel">
              <span className="k">Sort</span>
              <select
                aria-label="Sort"
                value={catalogOn ? query.sortBy : ""}
                onChange={(event) => onCatalogSortChange(event.target.value)}
              >
                <option value="">List order</option>
                {sorts.map((key) => (
                  <option key={key} value={key}>
                    {schema?.sort_labels?.[key] || key.replace(/_/g, " ")}
                  </option>
                ))}
              </select>
              <Caret />
            </label>
            {catalogOn ? (
              <div className="hw-e7-dir" role="group" aria-label="Sort direction">
                <button
                  type="button"
                  className={`hw-e7-hit${sortDir === "asc" ? " is-on" : ""}`}
                  aria-pressed={sortDir === "asc"}
                  onClick={() => onSortDirChange("asc")}
                >
                  Asc
                </button>
                <button
                  type="button"
                  className={`hw-e7-hit${sortDir === "desc" ? " is-on" : ""}`}
                  aria-pressed={sortDir === "desc"}
                  onClick={() => onSortDirChange("desc")}
                >
                  Desc
                </button>
              </div>
            ) : null}
          </div>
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
                    ["--grid-cov" as string]: `${Math.round(coverW * 100) / 100}px`,
                  } as CSSProperties
                }
              >
                <div className="hw-e7-shelf-rail">
                <div className="hw-e7-books" role="list">
                  {row.books.map((item) => {
                    /* Rank tabs only in ranking/lane order — catalog sorts hide them. */
                    const rank = !catalogOn && item.rank > 0 ? item.rank : undefined;
                    return (
                      <div key={item.id} role="listitem">
                        <Cover item={item} boot={boot} phone={phone} coverW={coverW} rank={rank} />
                      </div>
                    );
                  })}
                </div>
                <Plank l={1} lx={row.light} />
                <div className="hw-e7-caps">
                  {row.books.map((item) => {
                    const title = plain(item.card?.title || item.title);
                    return (
                      <div key={item.id} className="hw-e7-cap">
                        <div className="t" title={title}>
                          {title}
                        </div>
                        {item.card?.author ? <div className="a">{plain(item.card.author)}</div> : null}
                        <CapStats card={capCardFromItem(item)} />
                      </div>
                    );
                  })}
                </div>
                </div>
              </div>
          ))}
        </div>
        {promos.length ? (
          <div className="hw-e7-promos">
            {promos.map((promo) => (
              <div key={promo.id} className="hw-e7-promo">
                <PromoCard promo={promo} />
              </div>
            ))}
          </div>
        ) : null}

        {payload && total > 0 ? (
          <div className="hw-e7-pager">
            <span className="meta">
              {total.toLocaleString()} {storyWord} · page {page} of {totalPages} · {perPage} per page
            </span>
            {totalPages > 1 ? (
              <div className="hw-e7-pp">
                <button type="button" className="hw-e7-hit" disabled={page <= 1} aria-label="Previous page" onClick={() => onPageChange(page - 1)}>
                  <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true" style={{ transform: "rotate(180deg)" }}>
                    <path d="M3 8h10M9 4l4 4-4 4" />
                  </svg>
                </button>
                {pageWindow(page, totalPages).map((p, i) =>
                  p === "gap" ? (
                    <span key={`gap-${i}`} className="meta">
                      …
                    </span>
                  ) : (
                    <button
                      key={p}
                      type="button"
                      className={`hw-e7-hit${p === page ? " is-on" : ""}`}
                      aria-current={p === page ? "page" : undefined}
                      onClick={() => onPageChange(p)}
                    >
                      {p}
                    </button>
                  ),
                )}
                <button type="button" className="hw-e7-hit" disabled={page >= totalPages} onClick={() => onPageChange(page + 1)}>
                  Next page
                  <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
                    <path d="M3 8h10M9 4l4 4-4 4" />
                  </svg>
                </button>
              </div>
            ) : null}
          </div>
        ) : null}
      </div>
    </div>
  );
}
