import { useEffect, useId, useMemo, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { PromoCard, type PromoCardDTO } from "../../../components/PromoCard";
import type { WpExploreBootstrap } from "../../../islands/explore/bootstrap";
import {
  defaultExploreSortDir,
  isExploreCatalogSort,
} from "../../../islands/explore/fetchExplore";
import { postRegistryAction } from "../../../lib/registryAjax";
import { usePhone } from "../../../phone";
import {
  EXPLORE_PER_PAGE_OPTIONS,
  type ExploreFiltersSchema,
  type ExploreItem,
  type ExploreLane,
  type ExploreQueryState,
  type ExploreStoriesPayload,
} from "../../../types/explore";
import { activeChips } from "../room/exploreRoomLabels";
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

const THEMES = [
  { id: "dark", label: "Dark", swatch: "#1f140f" },
  { id: "ember", label: "Ember", swatch: "#372016" },
  { id: "light", label: "Light", swatch: "#f6f0e2" },
  { id: "sepia", label: "Sepia", swatch: "#f8e9cd" },
] as const;

type ThemeId = (typeof THEMES)[number]["id"];

const LIGHTS = ["18%", "72%", "38%"];

export type ExploreShelfProps = {
  boot: WpExploreBootstrap;
  query: ExploreQueryState;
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
  onClearAll: () => void;
  onRemoveChip: (next: ExploreQueryState) => void;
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

function FollowGlyph({ on }: { on: boolean }) {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true">
      <circle cx="10" cy="8" r="3.6" fill="none" stroke="currentColor" strokeWidth="1.8" />
      <path d="M3.5 19.5c.8-3.4 3.4-5.2 6.5-5.2s5.7 1.8 6.5 5.2" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" />
      {on ? (
        <path d="M16.2 12.2 18 14l3.4-3.6" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
      ) : (
        <path d="M19 8v6M16 11h6" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" />
      )}
    </svg>
  );
}

function currentTheme(): ThemeId {
  const t = document.documentElement.getAttribute("data-hw-palette");
  return t === "ember" || t === "light" || t === "sepia" ? t : "dark";
}

function applyTheme(t: ThemeId) {
  const html = document.documentElement;
  html.setAttribute("data-hw-palette", t);
  html.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
  try {
    window.localStorage.setItem(
      "hw:readerTheme",
      t === "ember" ? "hw-reader-theme-ember" : t === "light" || t === "sepia" ? "hw-reader-theme-light" : "",
    );
    const raw = window.localStorage.getItem("hw:roomReader:v1");
    const st = (raw ? JSON.parse(raw) : {}) || {};
    st.paper = t === "sepia" ? "sepia" : "";
    window.localStorage.setItem("hw:roomReader:v1", JSON.stringify(st));
  } catch {
    /* this view keeps the choice */
  }
}

function ThemeDots() {
  const [host] = useState<HTMLElement | null>(() => {
    if (typeof document === "undefined") return null;
    if (!document.querySelector(".hw-global-nav__actions")) return null;
    const el = document.createElement("div");
    el.className = "hw-e7-themes-host";
    return el;
  });
  const [theme, setTheme] = useState<ThemeId>(() => (typeof document === "undefined" ? "dark" : currentTheme()));
  useEffect(() => {
    const actions = document.querySelector<HTMLElement>(".hw-global-nav__actions");
    if (!actions || !host) return undefined;
    actions.insertBefore(host, actions.firstChild);
    return () => host.remove();
  }, [host]);
  if (!host) return null;
  return createPortal(
    <div className="hw-e7-themes" role="radiogroup" aria-label="Reading theme">
      {THEMES.map((t) => (
        <button
          key={t.id}
          type="button"
          role="radio"
          aria-checked={theme === t.id}
          aria-label={t.label}
          title={t.label}
          className={theme === t.id ? "on" : undefined}
          onClick={() => {
            applyTheme(t.id);
            setTheme(t.id);
          }}
        >
          <b style={{ background: t.swatch }} />
        </button>
      ))}
    </div>,
    host,
  );
}

function useCols(forcePhone: boolean, phone: boolean): number {
  const [cols, setCols] = useState(forcePhone || phone ? 2 : 8);
  useEffect(() => {
    const sync = () => {
      if (forcePhone || window.matchMedia("(max-width: 720px)").matches) {
        setCols(2);
        return;
      }
      const w = window.innerWidth;
      setCols(w < 800 ? 3 : w < 1100 ? 4 : w < 1400 ? 6 : 8);
    };
    sync();
    window.addEventListener("resize", sync);
    return () => window.removeEventListener("resize", sync);
  }, [forcePhone, phone]);
  return cols;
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

function FollowButton({
  storyId,
  title,
  boot,
  className,
}: {
  storyId: number;
  title: string;
  boot: WpExploreBootstrap;
  className: string;
}) {
  const [on, setOn] = useState(false);
  const [busy, setBusy] = useState(false);
  return (
    <button
      type="button"
      className={`hw-e7-fo hw-e7-hit${on ? " is-on" : ""} ${className}`}
      aria-pressed={on}
      aria-label={`${on ? "Following" : "Follow"} ${title}`}
      title={on ? "Following" : "Follow"}
      disabled={busy || storyId <= 0}
      onClick={(event) => {
        event.preventDefault();
        event.stopPropagation();
        if (busy || storyId <= 0) return;
        if (!boot.loggedIn) {
          const home = (boot.homeUrl || "/").replace(/\/?$/, "/");
          window.location.href = `${home}wp-login.php`;
          return;
        }
        setBusy(true);
        void postRegistryAction<{ success?: boolean; data?: { active?: boolean } }>(
          "hw_toggle_interaction",
          { story_id: storyId, type: "follow" },
          boot,
        )
          .then(({ ok, data }) => {
            if (!ok || !data || data.success === false) return;
            if (typeof data.data?.active === "boolean") setOn(data.data.active);
          })
          .catch((err) => console.error(err))
          .finally(() => setBusy(false));
      }}
    >
      <FollowGlyph on={on} />
    </button>
  );
}

function Cover({ item, boot }: { item: ExploreItem; boot: WpExploreBootstrap }) {
  const card = item.card;
  const title = plain(card?.title || item.title || "Story");
  const url = card?.url || item.url || "#";
  const excerpt = plain(card?.excerpt?.trim() || "");
  const { genre, stat } = hoverStat(item);
  return (
    <div className="hw-e7-cov">
      <a className="hw-e7-coverlink" href={url}>
        {card?.cover ? (
          <img src={card.cover} alt="" />
        ) : (
          <span className="hw-e7-ccov">
            <b>{title}</b>
            {card?.author ? <em>{plain(card.author)}</em> : null}
          </span>
        )}
      </a>
      <div className="hw-e7-ov">
        {genre ? <span className="hw-e7-g">{genre}</span> : null}
        {stat ? <span className="hw-e7-stt">{stat}</span> : null}
        {excerpt ? <p>{excerpt}</p> : null}
        <div className="hw-e7-ovbt">
          <a className="hw-e7-vm" href={url}>
            <b>View</b>
            <i> more</i>
          </a>
          <FollowButton storyId={item.id} title={title} boot={boot} className="" />
        </div>
      </div>
      <FollowButton storyId={item.id} title={title} boot={boot} className="hw-e7-pin" />
    </div>
  );
}

export function ExploreShelf(props: ExploreShelfProps) {
  const {
    boot,
    query,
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
    onClearAll,
    onRemoveChip,
  } = props;
  const phone = usePhone() || forcePhone;
  const cols = useCols(forcePhone, phone);
  const moreRef = useRef<HTMLDivElement>(null);
  const [moreOpen, setMoreOpen] = useState(false);
  const moreId = useId();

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

  const chips = useMemo(() => activeChips(query, schema), [query, schema]);
  const total = payload?.flags?.catalog_total ?? payload?.pagination.total ?? realItems.length;
  const page = payload?.pagination.page ?? query.page;
  const perPage = payload?.pagination.per_page ?? query.perPage;
  const totalPages = Math.max(1, payload?.flags?.catalog_pages ?? payload?.pagination.total_pages ?? 1);
  const storyWord = total === 1 ? "story" : "stories";

  return (
    <div className={`hw-e7-page${phone ? " is-phone" : ""}`}>
      <div className="hw-e7-glow" aria-hidden="true" />
      <div className="hw-e7-grain" aria-hidden="true" />
      <ThemeDots />
      <div className="hw-e7-w">
        <div className="hw-e7-head">
          <h1 className="hw-e7-h1">Explore</h1>
          <form
            className="hw-e7-qbar"
            role="search"
            onSubmit={(event) => {
              event.preventDefault();
              onSearchSubmit();
            }}
          >
            <SearchIcon />
            <label className="screen-reader-text" htmlFor="hw-explore-search">
              Search stories
            </label>
            <input
              id="hw-explore-search"
              type="search"
              value={searchValue}
              placeholder="A title, an author, a feeling…"
              autoComplete="off"
              onChange={(event) => onSearchChange(event.target.value)}
            />
            <button
              type="button"
              className={`hw-e7-btn hw-e7-fbtn hw-e7-hit${filtersOpen ? " is-open" : ""}`}
              aria-expanded={filtersOpen}
              aria-haspopup="dialog"
              onClick={onOpenFilters}
            >
              <FilterIcon />
              <span className={phone ? "hw-e7-flabel" : undefined}>Filters</span>
              {filterCount > 0 ? <span className="hw-e7-nb">{filterCount}</span> : null}
            </button>
            <span className="hw-e7-vr" aria-hidden="true" />
            <button type="submit" className="hw-e7-btn hw-e7-btn--pri hw-e7-hit">
              Search
            </button>
          </form>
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

        {chips.length || query.search ? (
          <div className="hw-e7-chips">
            {chips.map((chip) => (
              <button
                key={chip.key}
                type="button"
                className={`hw-e7-chip hw-e7-hit${chip.out ? " is-out" : " is-on"}`}
                aria-label={`Remove ${chip.out ? "excluded " : ""}${chip.label}`}
                onClick={() => onRemoveChip(chip.remove(query))}
              >
                <span>{chip.out ? `${chip.label} out` : chip.label}</span>
                <CloseIcon />
              </button>
            ))}
            <button type="button" className="hw-e7-link hw-e7-hit" onClick={onClearAll}>
              Clear all
            </button>
          </div>
        ) : null}

        {error ? <p className="hw-e7-status">{error}</p> : null}

        <div className={`hw-e7-grid${loading ? " hw-e7-loading" : ""}`} style={{ ["--cols" as string]: cols }}>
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
              <div key={row.key} className="hw-e7-shelf" style={{ ["--cols" as string]: cols }}>
                <div className="hw-e7-books" role="list">
                  {row.books.map((item) => (
                    <div key={item.id} className="hw-e7-bk" role="listitem">
                      <Cover item={item} boot={boot} />
                    </div>
                  ))}
                </div>
                <div className="hw-e7-plank" style={{ ["--lx" as string]: row.light }} aria-hidden="true">
                  <div className="top" />
                  <div className="lip" />
                </div>
                <div className="hw-e7-caps">
                  {row.books.map((item) => {
                    const title = plain(item.card?.title || item.title);
                    const rank = item.rank > 0 && item.rank <= 10 ? item.rank : 0;
                    return (
                      <div key={item.id} className="hw-e7-cap">
                        <div className="t">
                          {rank ? <span className="rank">{rank}</span> : null}
                          {title}
                        </div>
                        {item.card?.author ? <div className="a">{plain(item.card.author)}</div> : null}
                      </div>
                    );
                  })}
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
