import { useEffect, useId, useLayoutEffect, useMemo, useRef, useState } from "react";
import { PromoCard, type PromoCardDTO } from "../../../components/PromoCard";
import type { WpExploreBootstrap } from "../../../islands/explore/bootstrap";
import { insertPromoSlots } from "../../../lib/insertPromoSlots";
import {
  EXPLORE_PER_PAGE_OPTIONS,
  type ExploreFiltersSchema,
  type ExploreItem,
  type ExploreQueryState,
  type ExploreStoriesPayload,
} from "../../../types/explore";
import { RoomFollowButton } from "../../home/RoomFollowButton";
import { RoomTitleCover } from "../../home/RoomTitleCover";
import { countLabel, decodeTitle } from "../../home/roomFormat";
import { ExploreRoomFilters } from "./ExploreRoomFilters";
import { LANE_NOTES, activeChips } from "./exploreRoomLabels";
import { roomIncenseSvg, roomWindowSvg } from "./roomWindowSvg";
import "../../home/room-lower.css";
import "./explore-room.css";

export type ExploreRoomProps = {
  boot: WpExploreBootstrap;
  query: ExploreQueryState;
  draft: ExploreQueryState;
  schema: ExploreFiltersSchema | null;
  payload: ExploreStoriesPayload | null;
  loading: boolean;
  error: string;
  searchValue: string;
  filterCount: number;
  filtersOpen: boolean;
  countFilters: (q: ExploreQueryState) => number;
  onSearchChange: (value: string) => void;
  onSearchSubmit: () => void;
  applyQuery: (next: ExploreQueryState) => void;
  onLaneChange: (lane: string) => void;
  onCatalogSortChange: (sort: string) => void;
  onPageChange: (page: number) => void;
  onOpenFilters: () => void;
  onCloseFilters: () => void;
  onDraftChange: (next: ExploreQueryState) => void;
  onApplyDraft: () => void;
  onReset: () => void;
};

const TRY_TERMS = ["cozy mystery", "sea voyage"];
const RAIL_LANES = 5;

function SearchIcon() {
  return (
    <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true">
      <circle cx="6.8" cy="6.8" r="4.4" fill="none" stroke="currentColor" strokeWidth="1.4" />
      <path d="M10.2 10.2 14 14" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" />
    </svg>
  );
}

function FilterIcon() {
  return (
    <svg width="11" height="11" viewBox="0 0 12 12" aria-hidden="true">
      <path d="M1 3h10M3 6h6M5 9h2" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" />
    </svg>
  );
}

function Caret() {
  return (
    <svg className="hw-exr__caret" viewBox="0 0 10 10" aria-hidden="true">
      <path d="M2 3.5 5 6.5 8 3.5" stroke="currentColor" strokeWidth="1.5" fill="none" strokeLinecap="round" />
    </svg>
  );
}

function pageWindow(page: number, total: number): Array<number | "gap"> {
  if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1);
  const out: Array<number | "gap"> = [1];
  const lo = Math.max(2, page - 1);
  const hi = Math.min(total - 1, Math.max(page + 1, 4));
  if (lo > 2) out.push("gap");
  for (let p = lo; p <= hi; p += 1) out.push(p);
  if (hi < total - 1) out.push("gap");
  out.push(total);
  return out;
}

/** Moonlit window header: the Library/Home window drawn to the bay width, incense on the ledge. */
function ExploreWindow({ uid }: { uid: string }) {
  const ref = useRef<HTMLDivElement>(null);
  const [size, setSize] = useState<{ w: number; h: number } | null>(null);

  useLayoutEffect(() => {
    const el = ref.current;
    if (!el) return undefined;
    const measure = () => {
      const r = el.getBoundingClientRect();
      const w = Math.round(r.width);
      const h = Math.round(r.height);
      setSize((prev) => (prev && prev.w === w && prev.h === h ? prev : { w, h }));
    };
    measure();
    if (typeof ResizeObserver === "undefined") return undefined;
    const ro = new ResizeObserver(measure);
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  const svg = useMemo(() => {
    if (!size || size.w < 40 || size.h < 40) return "";
    const { w, h } = size;
    const big = w >= 1200;
    const phone = w < 560;
    const s = big ? (w >= 1260 && h >= 340 ? 1.18 : 1.06) : phone ? 0.8 : 0.92;
    const win = roomWindowSvg({
      uid,
      width: w,
      height: h,
      lights: phone ? 3 : w < 900 ? 4 : 6,
      moonLight: phone ? 2 : w < 900 ? 3 : 2,
      moonR: big ? (h >= 340 ? 24 : 21) : 18,
      moonY: 0.13,
    });
    const cx = phone ? Math.round(w * 0.82) : Math.round(w * 0.515);
    const incense = roomIncenseSvg(cx, h - 24, s, uid);
    return win.replace(/<\/svg>\s*$/, `${incense}</svg>`);
  }, [size, uid]);

  return (
    <div ref={ref} className="hw-exr__window" aria-hidden="true" dangerouslySetInnerHTML={{ __html: svg }} />
  );
}

function RoomCover({ item }: { item: ExploreItem }) {
  const card = item.card;
  const title = decodeTitle(card?.title || item.title);
  const url = card?.url || item.url;
  return (
    <a className="hw-exr__cover" href={url} tabIndex={-1} aria-hidden="true">
      {card?.cover ? (
        <img src={card.cover} alt="" loading="lazy" width={400} height={600} />
      ) : (
        <RoomTitleCover title={title} genre={card?.genre || ""} />
      )}
    </a>
  );
}

function StoryCell({
  item,
  rank,
  laneLabel,
  boot,
}: {
  item: ExploreItem;
  rank: number;
  laneLabel: string;
  boot: WpExploreBootstrap;
}) {
  const card = item.card;
  const title = decodeTitle(card?.title || item.title);
  const url = card?.url || item.url;
  const readUrl = card?.chapter_url || url;
  const rating = item.rating_weighted > 0 ? item.rating_weighted : card?.rating ?? 0;
  const reads = item.readers || card?.readers || 0;
  const chapters = item.chapter_count || 0;
  const kicker = [
    rank > 0 ? `No. ${rank} in ${laneLabel}` : laneLabel,
    card?.genre || "",
    chapters > 0 ? countLabel(chapters, "chapter") : "",
  ].filter(Boolean);
  const stats = [
    rating > 0 ? `★ ${rating.toFixed(1)}` : "",
    countLabel(reads, "read"),
    countLabel(item.follow_count || 0, "follower"),
    card?.updated_label ? `updated ${card.updated_label}` : "",
  ].filter(Boolean);

  return (
    <div className="hw-exr__item" role="listitem">
      <div className="hw-exr__book">
        <div className="hw-exr__body">
          <RoomCover item={item} />
          <span className="hw-exr__dim" aria-hidden="true" />
          {rank > 0 ? (
            <span className={`hw-exr__rk${rank <= 3 ? " is-top" : ""}`} aria-hidden="true">
              <i>{rank}</i>
            </span>
          ) : null}
        </div>
      </div>
      <h3 className="hw-exr__nm">
        <a href={url}>{title}</a>
      </h3>
      {card?.author ? <p className="hw-exr__au">{card.author}</p> : null}
      <p className="hw-exr__meta">
        {rating > 0 ? (
          <>
            <em>★</em> <b>{rating.toFixed(1)}</b> ·{" "}
          </>
        ) : null}
        {countLabel(reads, "read")}
      </p>
      <article className="hw-room-popular__card hw-exr__peek">
        <p className="hw-exr__pk">{kicker.join(" · ")}</p>
        <h4 className="hw-exr__pt">{title}</h4>
        {card?.author ? <p className="hw-exr__pa">by {card.author}</p> : null}
        {card?.excerpt ? <p className="hw-exr__pb">{decodeTitle(card.excerpt)}</p> : null}
        <p className="hw-exr__pm">{stats.join(" · ")}</p>
        <div className="hw-exr__pr">
          <a className="hw-room-read" href={readUrl}>
            Read<span className="hw-room-sr">{` ${title}`}</span>
          </a>
          {item.id > 0 ? <RoomFollowButton storyId={item.id} title={title} boot={boot} /> : null}
        </div>
      </article>
    </div>
  );
}

export function ExploreRoom(props: ExploreRoomProps) {
  const {
    boot,
    query,
    draft,
    schema,
    payload,
    loading,
    error,
    searchValue,
    filterCount,
    filtersOpen,
    countFilters,
    onSearchChange,
    onSearchSubmit,
    applyQuery,
    onLaneChange,
    onCatalogSortChange,
    onPageChange,
    onOpenFilters,
    onCloseFilters,
    onDraftChange,
    onApplyDraft,
    onReset,
  } = props;
  const uid = useId().replace(/[^a-zA-Z0-9]/g, "");
  const titleId = useId();
  const [sortOpen, setSortOpen] = useState(false);
  const sortRef = useRef<HTMLDivElement>(null);

  const lanes = useMemo(() => {
    const fromSchema = schema?.suggested_lanes ?? payload?.suggested_lanes ?? [];
    return fromSchema.length ? fromSchema : [{ sort: query.lane, label: "Trending" }];
  }, [schema, payload, query.lane]);
  const sortLabels = schema?.sort_labels ?? payload?.sort_labels ?? {};
  const laneLabel = lanes.find((l) => l.sort === query.lane)?.label || sortLabels[query.lane] || "Trending";
  const catalogSorts = schema?.catalog_sort_options ?? [];
  const catalogOn = query.sortBy !== query.lane && catalogSorts.includes(query.sortBy);
  const railLanes = useMemo(() => {
    const first = lanes.slice(0, RAIL_LANES);
    const active = lanes.find((l) => l.sort === query.lane);
    if (active && !first.some((l) => l.sort === active.sort)) first[first.length - 1] = active;
    return first;
  }, [lanes, query.lane]);

  const items = useMemo(() => payload?.items ?? [], [payload]);
  const promos = useMemo(() => (payload?.promos ?? []) as PromoCardDTO[], [payload]);
  const mixed = useMemo(
    () => insertPromoSlots(items, promos, payload?.promo_rules ?? { every: 6, offset: 2, max: 2, section: "explore" }),
    [items, promos, payload?.promo_rules],
  );
  const pagination = payload?.pagination;
  const rawTotal = pagination?.total ?? 0;
  const page = pagination?.page ?? query.page;
  const totalPages = pagination?.total_pages ?? 1;
  const perPage = pagination?.per_page ?? query.perPage;
  const chips = useMemo(() => activeChips(query, schema), [query, schema]);
  /* Position of each real story on this page (preview filler doesn't count). */
  const organicOrder = useMemo(() => {
    const order = new Map<number, number>();
    for (const row of items) {
      if (row.card?.is_dummy || row.id <= 0) continue;
      order.set(row.id, order.size + 1);
    }
    return order;
  }, [items]);
  /* Local preview pads the page with filler cards; the count shows real stories only. */
  const total = payload?.flags?.preview_fill ? Math.max(organicOrder.size, rawTotal - (items.length - organicOrder.size)) : rawTotal;
  const shownChips = chips.slice(0, 6);

  useEffect(() => {
    if (!sortOpen) return undefined;
    const onDoc = (event: MouseEvent) => {
      if (sortRef.current && !sortRef.current.contains(event.target as Node)) setSortOpen(false);
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setSortOpen(false);
    };
    document.addEventListener("mousedown", onDoc);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onDoc);
      document.removeEventListener("keydown", onKey);
    };
  }, [sortOpen]);

  const surprise = () => {
    const real = items.filter((row) => row.id > 0 && !row.card?.is_dummy && (row.card?.url || row.url));
    if (!real.length) return;
    const pick = real[Math.floor(Math.random() * real.length)];
    window.location.href = pick.card?.url || pick.url;
  };

  const sortValueLabel = catalogOn
    ? `${sortLabels[query.sortBy] || query.sortBy} ${query.sortDir === "asc" ? "↑" : "↓"}`
    : "List order";

  return (
    <div className="hw-exr" data-hw-explore="room">
      <div className="hw-exr__bay">
        <header className="hw-exr__hero">
          <ExploreWindow uid={uid} />
          <span className="hw-exr__hshade" aria-hidden="true" />
          <div className="hw-exr__greet">
            <h1 className="hw-exr__gt">Explore</h1>
            <p className="hw-exr__gs">
              Wander the shelves for your next <b>story</b>.
            </p>
          </div>
          <form
            className="hw-exr__glass"
            role="search"
            onSubmit={(event) => {
              event.preventDefault();
              onSearchSubmit();
            }}
          >
            <label className="hw-exr__hk" htmlFor={`${uid}-q`}>
              Find a story
            </label>
            <div className="hw-exr__sf">
              <SearchIcon />
              <input
                id={`${uid}-q`}
                type="search"
                value={searchValue}
                placeholder="A title, an author, a feeling…"
                autoComplete="off"
                onChange={(event) => onSearchChange(event.target.value)}
              />
              <button type="submit" className="hw-room-read">
                Search
              </button>
            </div>
            <div className="hw-exr__try">
              <span className="hw-exr__trylab">Try</span>
              {TRY_TERMS.map((term) => (
                <button
                  key={term}
                  type="button"
                  className="hw-room-chip"
                  onClick={() => {
                    onSearchChange(term);
                    applyQuery({ ...query, search: term });
                  }}
                >
                  {term}
                </button>
              ))}
              <button type="button" className="hw-room-chip" onClick={surprise}>
                Surprise me
              </button>
            </div>
          </form>
        </header>

        <div className="hw-exr__crown" aria-hidden="true" />
        <div className="hw-exr__rail">
          <div className="hw-exr__rhead">
            <span className="hw-exr__kick">The stacks</span>
            <h2 id={titleId} className="hw-exr__rt">
              {laneLabel}
            </h2>
            {LANE_NOTES[query.lane] ? <span className="hw-exr__rs">{LANE_NOTES[query.lane]}</span> : null}
          </div>
          <div className="hw-exr__rtools">
            <div className="hw-exr__lanes" role="group" aria-label="Lists">
              {railLanes.map((lane) => (
                <button
                  key={lane.sort}
                  type="button"
                  className={`hw-exr__wchip${lane.sort === query.lane ? " is-on" : ""}`}
                  aria-pressed={lane.sort === query.lane}
                  onClick={() => onLaneChange(lane.sort)}
                >
                  {lane.label}
                </button>
              ))}
            </div>
            <span className="hw-exr__sep" aria-hidden="true" />
            <label className="hw-exr__wchip hw-exr__perpage">
              <select
                value={query.perPage}
                aria-label="Stories per page"
                onChange={(event) => applyQuery({ ...query, perPage: Number(event.target.value) })}
              >
                {EXPLORE_PER_PAGE_OPTIONS.map((n) => (
                  <option key={n} value={n}>{`${n} per page`}</option>
                ))}
              </select>
            </label>
          </div>
        </div>

        <section className="hw-exr__cmp" aria-labelledby={titleId}>
          <div className="hw-exr__tbar">
            <div className="hw-exr__tl">
              <button
                type="button"
                className={`hw-exr__fbtn${filtersOpen ? " is-open" : ""}`}
                aria-haspopup="dialog"
                aria-expanded={filtersOpen}
                onClick={onOpenFilters}
              >
                <FilterIcon /> Filters
                {filterCount > 0 ? <span className="hw-exr__n">{filterCount}</span> : null}
              </button>
              {shownChips.length ? <span className="hw-exr__tdiv" aria-hidden="true" /> : null}
              <div className="hw-exr__chips">
                {shownChips.map((chip) => (
                  <button
                    key={chip.key}
                    type="button"
                    className={`hw-exr__ach${chip.out ? " is-out" : ""}`}
                    aria-label={`Remove ${chip.out ? "excluded " : ""}${chip.label}`}
                    onClick={() => applyQuery(chip.remove(query))}
                  >
                    {chip.out ? <s>{chip.label}</s> : chip.label} <i aria-hidden="true">✕</i>
                  </button>
                ))}
                {chips.length > shownChips.length ? (
                  <button type="button" className="hw-exr__viewall hw-exr__more" onClick={onOpenFilters}>
                    {`+${chips.length - shownChips.length} more`}
                  </button>
                ) : null}
                {chips.length || query.search ? (
                  <button type="button" className="hw-exr__viewall" onClick={onReset}>
                    Clear all
                  </button>
                ) : null}
              </div>
            </div>
            <div className="hw-exr__tr">
              <span className="hw-exr__reads" aria-live="polite">
                <b>{total.toLocaleString()}</b> {total === 1 ? "story" : "stories"}
              </span>
              <span className="hw-exr__tdiv" aria-hidden="true" />
              <div className="hw-exr__sortwrap" ref={sortRef}>
                <button
                  type="button"
                  className={`hw-room-chip hw-exr__sortchip${sortOpen ? " is-open" : ""}`}
                  aria-haspopup="listbox"
                  aria-expanded={sortOpen}
                  onClick={() => setSortOpen((v) => !v)}
                >
                  Sort · <b>{sortValueLabel}</b>
                  <Caret />
                </button>
                {sortOpen ? (
                  <div className="hw-exr__pop" role="listbox" aria-label="Sort the stacks">
                    <p className="hw-exr__hk hw-exr__pophk">Sort the stacks</p>
                    <ul className="hw-exr__sl">
                      <li>
                        <button
                          type="button"
                          role="option"
                          aria-selected={!catalogOn}
                          className={!catalogOn ? "is-on" : ""}
                          onClick={() => {
                            onCatalogSortChange("");
                            setSortOpen(false);
                          }}
                        >
                          <span>
                            <b>List order</b>
                            <em>{`as ranked in ${laneLabel}`}</em>
                          </span>
                          {!catalogOn ? <span className="hw-exr__ok">✓</span> : null}
                        </button>
                      </li>
                      {catalogSorts.map((key) => {
                        const on = catalogOn && query.sortBy === key;
                        return (
                          <li key={key}>
                            <button
                              type="button"
                              role="option"
                              aria-selected={on}
                              className={on ? "is-on" : ""}
                              onClick={() => {
                                onCatalogSortChange(key);
                                setSortOpen(false);
                              }}
                            >
                              <span>
                                <b>{sortLabels[key] || key}</b>
                              </span>
                              {on ? <span className="hw-exr__ok">✓</span> : null}
                            </button>
                          </li>
                        );
                      })}
                    </ul>
                    {catalogOn ? (
                      <div className="hw-exr__seg hw-exr__popseg" role="group" aria-label="Direction">
                        <button
                          type="button"
                          className={query.sortDir === "desc" ? "is-on" : ""}
                          aria-pressed={query.sortDir === "desc"}
                          onClick={() => applyQuery({ ...query, sortDir: "desc" })}
                        >
                          High → low
                        </button>
                        <button
                          type="button"
                          className={query.sortDir === "asc" ? "is-on" : ""}
                          aria-pressed={query.sortDir === "asc"}
                          onClick={() => applyQuery({ ...query, sortDir: "asc" })}
                        >
                          Low → high
                        </button>
                      </div>
                    ) : null}
                  </div>
                ) : null}
              </div>
            </div>
          </div>

          {error ? <p className="hw-exr__status">{error}</p> : null}

          {loading && !payload ? <div className="hw-exr__loading" aria-busy="true" /> : null}

          {!loading && payload && items.length === 0 ? (
            <div className="hw-exr__empty">
              <p className="hw-exr__kick">Nothing on this shelf</p>
              <h3 className="hw-exr__et">No stories match all of these.</h3>
              <p>{payload.empty_message || "Try loosening a filter, or widen the length."}</p>
              <div className="hw-exr__erow">
                <button type="button" className="hw-room-read" onClick={onReset}>
                  Clear filters
                </button>
                <button type="button" className="hw-room-read hw-room-read--ol" onClick={onOpenFilters}>
                  Open filters
                </button>
              </div>
            </div>
          ) : null}

          {mixed.length ? (
            <div className={`hw-exr__grid${loading ? " is-loading" : ""}`} role="list" aria-label="Explore story results">
              {mixed.map((entry) => {
                if (entry.kind === "promo") {
                  return (
                    <div key={`promo-${entry.item.id}-${entry.slotIndex}`} className="hw-exr__item hw-exr__promo" role="listitem">
                      <PromoCard promo={entry.item} />
                    </div>
                  );
                }
                const item = entry.item;
                /* Preview filler is not a story: the room grid shows real shelves only. */
                if (item.card?.is_dummy || item.id <= 0) return null;
                const rank = item.rank > 0 ? item.rank : (page - 1) * perPage + (organicOrder.get(item.id) ?? 0);
                return <StoryCell key={item.id} item={item} rank={rank} laneLabel={laneLabel} boot={boot} />;
              })}
            </div>
          ) : null}

          {totalPages > 1 ? (
            <nav className="hw-exr__pager" aria-label="Pages">
              <button
                type="button"
                className="hw-exr__wchip"
                disabled={page <= 1}
                onClick={() => onPageChange(page - 1)}
              >
                ← Prev
              </button>
              {pageWindow(page, totalPages).map((p, i) =>
                p === "gap" ? (
                  <span key={`gap-${i}`} className="hw-exr__wchip hw-exr__gap">
                    …
                  </span>
                ) : (
                  <button
                    key={p}
                    type="button"
                    className={`hw-exr__wchip${p === page ? " is-on" : ""}`}
                    aria-current={p === page ? "page" : undefined}
                    onClick={() => onPageChange(p)}
                  >
                    {p}
                  </button>
                ),
              )}
              <button
                type="button"
                className="hw-exr__viewall hw-exr__next"
                disabled={page >= totalPages}
                onClick={() => onPageChange(page + 1)}
              >
                Next page
              </button>
            </nav>
          ) : null}
          {payload && total > 0 ? (
            <p className="hw-exr__pmeta">
              <span className="hw-exr__reads">
                <b>{total.toLocaleString()}</b> {total === 1 ? "story" : "stories"} · page {page} of {Math.max(1, totalPages)} · {perPage} per page
              </span>
            </p>
          ) : null}
        </section>
        <div className="hw-exr__floor" aria-hidden="true" />
      </div>

      <ExploreRoomFilters
        open={filtersOpen}
        boot={boot}
        draft={draft}
        schema={schema}
        lanes={lanes}
        sortLabels={sortLabels}
        countFilters={countFilters}
        onChange={onDraftChange}
        onClose={onCloseFilters}
        onApply={onApplyDraft}
        onReset={onReset}
      />
    </div>
  );
}
