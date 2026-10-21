import {
  useCallback,
  useEffect,
  useId,
  useMemo,
  useRef,
  useState,
  type CSSProperties,
} from "react";
import { genreBucketFromSlug } from "../../components/GenreIcon";
import { GENRE_ICON_ART } from "../../components/genreIconAssets";
import { genreColorToken } from "../../components/genreColors";
import { usePhone } from "../../phone";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { roomUiEnabled } from "../../lib/roomUi";
import { fetchSpineDetail, fetchSpineIndex } from "../../lib/fetchSpine";
import type { GenreBucket } from "../../types/genre";
import type { SpineDetailDTO, SpineIndexDTO, SpineSort } from "../../types/spine";
import {
  BookSpine,
  ShelfScene,
  deriveBookPresentation,
  layoutSpineOffsets,
  type BookPresentation,
} from "../../visual";
import { RoomStoryLedge } from "./RoomStoryLedge";
import { useRoomWall } from "./roomWallContext";
import { hwBootUrl } from "../../lib/siteHref";
import "./story-spine-shelf.css";

const OVERSCAN = 12;
const SORT_OVERSCAN = 40;
const SPARSE_COUNT = 14;
const SORT_ANIM_MS = 520;

type StorySpineShelfProps = {
  restSpine: string;
  restNonce?: string;
};

type OpenState = {
  item: SpineIndexDTO;
  bucket: GenreBucket;
  detail: SpineDetailDTO | null;
  loading: boolean;
  origin: DOMRect;
};

type LaidOutSpine = {
  item: SpineIndexDTO;
  bucket: GenreBucket;
  presentation: BookPresentation;
  left: number;
};

/** Room: equal width and height. Lean and lift stay on the presentation. */
function equalRoomSpine(p: BookPresentation, phone: boolean): BookPresentation {
  const widthPx = 30;
  const heightPx = phone ? 168 : 206;
  return {
    ...p,
    widthPx,
    heightPx,
    styleVars: {
      ...p.styleVars,
      "--hw-book-w": `${widthPx}px`,
      "--hw-book-h": `${heightPx}px`,
    },
  };
}

function RoomEndPanel({ side }: { side: "l" | "r" }) {
  const uid = useId().replace(/:/g, "");
  const face = `hwEndFace${side}${uid}`;
  const inner = `hwEndInner${side}${uid}`;
  const grain = `hwEndGrain${side}${uid}`;
  return (
    <svg
      className={`hw-room-spine-end hw-room-spine-end--${side}`}
      viewBox="0 0 40 300"
      preserveAspectRatio="none"
      aria-hidden="true"
    >
      <defs>
        <linearGradient id={face} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="var(--hw-room-near)" />
          <stop offset="0.25" stopColor="var(--hw-room-wood)" />
          <stop offset="0.6" stopColor="var(--hw-room-desk-top)" />
          <stop offset="1" stopColor="var(--hw-room-desk-body)" />
        </linearGradient>
        <linearGradient id={inner} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="var(--hw-room-wood-hi)" />
          <stop offset="0.5" stopColor="var(--hw-room-wood)" />
          <stop offset="1" stopColor="var(--hw-room-near)" />
        </linearGradient>
        <filter id={grain} x="0" y="0" width="100%" height="100%">
          <feTurbulence type="fractalNoise" baseFrequency="0.5 0.012" numOctaves="3" seed="4" />
          <feColorMatrix values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 1.2 -0.35" />
        </filter>
      </defs>
      <path d="M28 4 L40 16 V262 L28 262 Z" fill={`url(#${inner})`} />
      <path d="M28 4 L40 16" stroke="var(--hw-room-lamp-hi)" opacity="0.35" />
      <path d="M0 300 V30 Q0 6 16 4 Q24 3 28 4 V300 H22 Q14 284 6 300 Z" fill={`url(#${face})`} />
      <path d="M0 300 V30 Q0 6 16 4 Q24 3 28 4 V300 H22 Q14 284 6 300 Z" filter={`url(#${grain})`} opacity="0.55" />
      <path d="M1 298 V30 Q1 7 16 5" fill="none" stroke="var(--hw-room-lamp-hi)" strokeWidth="1.2" opacity="0.35" />
      <rect x="8" y="36" width="12" height="200" rx="1" fill="none" stroke="var(--hw-room-near)" opacity="0.45" />
      <circle cx="14" cy="267" r="1.6" fill="var(--hw-room-near)" />
      <circle cx="14" cy="267" r="0.7" fill="var(--hw-room-lamp-mid)" opacity="0.6" />
    </svg>
  );
}

function sortSpines(items: SpineIndexDTO[], sort: SpineSort): SpineIndexDTO[] {
  const next = [...items];
  if (sort === "published") {
    next.sort((a, b) => (a.published_ts || 0) - (b.published_ts || 0) || a.id - b.id);
  } else if (sort === "readers") {
    next.sort((a, b) => (b.readers || 0) - (a.readers || 0) || a.id - b.id);
  } else {
    next.sort(
      (a, b) =>
        String(a.genre).localeCompare(String(b.genre)) ||
        a.title.localeCompare(b.title) ||
        a.id - b.id,
    );
  }
  return next;
}

function formatPublished(iso?: string, ts?: number): string {
  const d = iso ? new Date(iso) : ts ? new Date(ts * 1000) : null;
  if (!d || Number.isNaN(d.getTime())) return "";
  return d.toLocaleDateString(undefined, { year: "numeric", month: "short", day: "numeric" });
}

function formatReaders(n: number): string {
  if (!Number.isFinite(n) || n <= 0) return "0";
  if (n >= 1000) return `${(n / 1000).toFixed(n >= 10000 ? 0 : 1)}k`;
  return String(Math.round(n));
}

function findStartIndex(lefts: number[], scrollLeft: number): number {
  let lo = 0;
  let hi = lefts.length;
  while (lo < hi) {
    const mid = (lo + hi) >> 1;
    if ((lefts[mid] ?? 0) < scrollLeft) lo = mid + 1;
    else hi = mid;
  }
  return Math.max(0, lo - 1);
}

export function StorySpineShelf({ restSpine, restNonce }: StorySpineShelfProps) {
  return <StorySpineShelfDesk restSpine={restSpine} restNonce={restNonce} />;
}

function StorySpineShelfDesk({ restSpine, restNonce }: StorySpineShelfProps) {
  const titleId = useId();
  const room = roomUiEnabled();
  const wall = useRoomWall();
  const scrollerRef = useRef<HTMLDivElement>(null);
  const [items, setItems] = useState<SpineIndexDTO[]>([]);
  const [status, setStatus] = useState<"loading" | "ready" | "error">("loading");
  const [sort, setSort] = useState<SpineSort>("published");
  const [scrollLeft, setScrollLeft] = useState(0);
  const [viewportW, setViewportW] = useState(0);
  const [open, setOpen] = useState<OpenState | null>(null);
  const [entered, setEntered] = useState(false);
  const [sorting, setSorting] = useState(false);
  const sortTimerRef = useRef<number | null>(null);

  const setSortAnimated = useCallback((next: SpineSort) => {
    setSort((prev) => {
      if (prev === next) return prev;
      setSorting(true);
      if (sortTimerRef.current != null) window.clearTimeout(sortTimerRef.current);
      sortTimerRef.current = window.setTimeout(() => {
        setSorting(false);
        sortTimerRef.current = null;
      }, SORT_ANIM_MS);
      return next;
    });
  }, []);

  useEffect(() => {
    return () => {
      if (sortTimerRef.current != null) window.clearTimeout(sortTimerRef.current);
    };
  }, []);

  useEffect(() => {
    let cancelled = false;
    setStatus("loading");
    void fetchSpineIndex(restSpine, restNonce)
      .then((payload) => {
        if (cancelled) return;
        setItems(payload.items);
        setStatus("ready");
      })
      .catch(() => {
        if (!cancelled) setStatus("error");
      });
    return () => {
      cancelled = true;
    };
  }, [restSpine, restNonce]);

  useEffect(() => {
    const el = scrollerRef.current;
    if (!el) return undefined;
    const measure = () => setViewportW(el.clientWidth);
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(el);
    return () => ro.disconnect();
  }, [status]);

  useEffect(() => {
    if (!open) {
      setEntered(false);
      return undefined;
    }
    const frame = window.requestAnimationFrame(() => setEntered(true));
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setOpen(null);
    };
    document.addEventListener("keydown", onKey);
    const prevOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    return () => {
      window.cancelAnimationFrame(frame);
      document.removeEventListener("keydown", onKey);
      document.body.style.overflow = prevOverflow;
    };
  }, [open]);

  const phone = usePhone();
  const sorted = useMemo(() => {
    const next = sortSpines(items, sort);
    const ordered = room && sort === "published" ? [...next].reverse() : next;
    return phone && !room ? ordered.slice(0, 10) : ordered;
  }, [items, sort, phone, room]);
  const sparse = sorted.length > 0 && sorted.length < SPARSE_COUNT;

  const laidOut = useMemo((): { rows: LaidOutSpine[]; trackWidth: number; lefts: number[] } => {
    const gap =
      sparse && viewportW > 0
        ? Math.max(14, Math.round((viewportW - 48) / Math.max(sorted.length + 1, 2) - 46))
        : viewportW > 0 && viewportW < 640
          ? 4
          : 7;
    const presentations = sorted.map((item) => {
      const bucket = genreBucketFromSlug(item.genre_slug, item.genre_bucket);
      const p = deriveBookPresentation({
        id: item.id,
        title: item.title,
        dye: genreColorToken(bucket),
      });
      return room ? equalRoomSpine(p, phone) : p;
    });
    const pad = sparse ? Math.max(12, gap / 2) : 6;
    const { lefts, trackWidth } = layoutSpineOffsets(presentations, gap, pad);
    const rows: LaidOutSpine[] = sorted.map((item, i) => {
      const bucket = genreBucketFromSlug(item.genre_slug, item.genre_bucket);
      return {
        item,
        bucket,
        presentation: presentations[i] as BookPresentation,
        left: lefts[i] ?? 0,
      };
    });
    return {
      rows,
      lefts,
      trackWidth: Math.max(viewportW || 0, trackWidth),
    };
  }, [sorted, sparse, viewportW, room, phone]);

  const range = useMemo(() => {
    const { rows, lefts } = laidOut;
    if (rows.length === 0 || viewportW <= 0) {
      return { start: 0, end: 0 };
    }
    const overscan = sorting ? SORT_OVERSCAN : OVERSCAN;
    const start = Math.max(0, findStartIndex(lefts, scrollLeft) - overscan);
    let end = start;
    const rightEdge = scrollLeft + viewportW;
    while (end < rows.length) {
      const row = rows[end];
      if (!row) break;
      if (row.left > rightEdge) break;
      end += 1;
    }
    end = Math.min(rows.length, end + overscan);
    return { start, end };
  }, [laidOut, scrollLeft, viewportW, sorting]);

  const onScroll = useCallback(() => {
    const el = scrollerRef.current;
    if (!el) return;
    setScrollLeft(el.scrollLeft);
  }, []);

  const openSpine = (item: SpineIndexDTO, button: HTMLButtonElement) => {
    const bucket = genreBucketFromSlug(item.genre_slug, item.genre_bucket);
    setOpen({
      item,
      bucket,
      detail: null,
      loading: true,
      origin: button.getBoundingClientRect(),
    });
    void fetchSpineDetail(restSpine, item.id, restNonce)
      .then((detail) => {
        setOpen((prev) => (prev && prev.item.id === item.id ? { ...prev, detail, loading: false } : prev));
      })
      .catch(() => {
        setOpen((prev) => (prev && prev.item.id === item.id ? { ...prev, loading: false } : prev));
      });
  };

  const close = () => {
    setEntered(false);
    window.setTimeout(() => setOpen(null), 220);
  };

  if (status === "error") {
    return null;
  }
  if (status === "loading" && items.length === 0) {
    return (
      <section data-hw-section="home.spine_shelf" className="hw-story-spine-shelf" aria-busy="true">
        <header className="hw-story-spine-shelf__header">
          <Text variant="label" as="h2" className="hw-story-spine-shelf__title">
            Story shelf
          </Text>
        </header>
        <p className="hw-story-spine-shelf__status">Gathering spines…</p>
      </section>
    );
  }
  if (!sorted.length) {
    return null;
  }

  const detail = open?.detail ?? null;
  const sortNote = sort === "readers" ? "most readers first" : sort === "genre" ? "grouped by genre" : "newest on the left";
  const readUrl = detail?.chapter_url || detail?.url || open?.item.url || "#";
  const visible = laidOut.rows.slice(range.start, range.end);

  return (
    <section
      data-hw-section="home.spine_shelf"
      className={room ? `hw-story-spine-shelf hw-story-spine-shelf--room${wall ? " hw-story-spine-shelf--wall" : ""}` : "hw-story-spine-shelf"}
      aria-labelledby={titleId}
    >
      {wall ? (
        <>
          <header className="hw-story-spine-shelf__header hw-room-ledge__head">
            <div>
              <p className="hw-room-kicker">Every published story</p>
              <h2 id={titleId} className="hw-room-title">
                Story shelf
              </h2>
              <p className="hw-room-sub">Spine out, newest on the left</p>
            </div>
            <div className="hw-room-ledge__tools">
              <div className="hw-room-ledge__sorts" role="group" aria-label="Sort spines">
                {(
                  [
                    ["published", "Newest"],
                    ["readers", "Most readers"],
                    ["genre", "Genre"],
                  ] as ReadonlyArray<readonly [SpineSort, string]>
                ).map(([value, label]) => (
                  <button
                    key={value}
                    type="button"
                    className={`hw-room-chip${sort === value ? " is-on" : ""}`}
                    aria-pressed={sort === value}
                    onClick={() => setSort(value)}
                  >
                    {label}
                  </button>
                ))}
              </div>
              <a className="hw-room-viewall hw-room-viewall--arrow" href={hwBootUrl("exploreUrl", "/explore/")}>
                Browse all
              </a>
            </div>
          </header>
          <RoomStoryLedge items={sorted} sortNote={sortNote} onOpen={openSpine} />
        </>
      ) : (
      <>
      <header className="hw-story-spine-shelf__header">
        <div className="hw-story-spine-shelf__heading">
          <Text variant="label" as="h2" id={titleId} className="hw-story-spine-shelf__title">
            Story shelf
          </Text>
          <p className="hw-story-spine-shelf__sub">
            {room
              ? "Every published story, spine out."
              : "Every published story, lined as a living timeline of the hearth."}
          </p>
        </div>
        <div className="hw-story-spine-shelf__sorts" role="group" aria-label="Sort spines">
          {(
            (room && phone
              ? [
                  ["published", "Date"],
                  ["readers", "Readers"],
                  ["genre", "Genre"],
                ]
              : [
                  ["published", "Date published"],
                  ["readers", "Most readers"],
                  ["genre", "Genre"],
                ]) as ReadonlyArray<readonly [SpineSort, string]>
          ).map(([value, label]) => (
            <button
              key={value}
              type="button"
              className={`hw-story-spine-shelf__sort${sort === value ? " is-active" : ""}`}
              aria-pressed={sort === value}
              onClick={() => setSortAnimated(value)}
            >
              {label}
            </button>
          ))}
        </div>
      </header>

      <div className={room ? "hw-room-spine-unit" : undefined}>
        {room ? <RoomEndPanel side="l" /> : null}
        {room && !phone ? <RoomEndPanel side="r" /> : null}
      <div
        ref={scrollerRef}
        className={`hw-story-spine-shelf__scroller${sparse ? " hw-story-spine-shelf__scroller--sparse" : ""}${sorting ? " is-sorting" : ""}`}
        onScroll={onScroll}
      >
        <ShelfScene trackWidth={laidOut.trackWidth} aria-label="Published stories">
          {visible.map((row) => (
            <BookSpine
              key={row.item.id}
              title={row.item.title}
              presentation={row.presentation}
              genreIconSrc={GENRE_ICON_ART[row.bucket]}
              role="listitem"
              style={{ left: row.left }}
              aria-label={`${row.item.title}. ${row.item.genre}. Open story details.`}
              onClick={(event) => openSpine(row.item, event.currentTarget)}
            />
          ))}
        </ShelfScene>
      </div>
      </div>
      {room ? (
        <div className="hw-room-spine-foot">
          <span>
            {phone
              ? `${sorted.length} stories · swipe the shelf`
              : `${sorted.length} stories · ${sortNote}`}
          </span>
          {phone ? null : (
            <span className="hw-room-spine-foot__arrows">
              <button
                type="button"
                aria-label="Scroll stories left"
                onClick={() => scrollerRef.current?.scrollBy({ left: -Math.max(240, viewportW * 0.8), behavior: "smooth" })}
              >
                ‹
              </button>
              <button
                type="button"
                aria-label="Scroll stories right"
                onClick={() => scrollerRef.current?.scrollBy({ left: Math.max(240, viewportW * 0.8), behavior: "smooth" })}
              >
                ›
              </button>
            </span>
          )}
        </div>
      ) : null}
      </>
      )}

      {open ? (
        <div
          className={`hw-story-spine-modal${entered ? " hw-story-spine-modal--open" : ""}`}
          role="presentation"
          onClick={close}
        >
          <div
            className="hw-story-spine-modal__dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby={`${titleId}-modal`}
            style={
              {
                "--hw-spine-origin-x": `${open.origin.left + open.origin.width / 2}px`,
                "--hw-spine-origin-y": `${open.origin.top + open.origin.height / 2}px`,
                "--hw-spine-bg": genreColorToken(open.bucket),
              } as CSSProperties
            }
            onClick={(event) => event.stopPropagation()}
          >
            <button type="button" className="hw-story-spine-modal__close" onClick={close} aria-label="Close">
              ×
            </button>
            <div className="hw-story-spine-modal__body">
              <div className="hw-story-spine-modal__cover-wrap" aria-hidden="true">
                {detail?.cover ? (
                  <img
                    className="hw-story-spine-modal__cover-img"
                    src={detail.cover}
                    alt=""
                    loading="lazy"
                    decoding="async"
                  />
                ) : (
                  <div className="hw-story-spine-modal__cover-fallback" />
                )}
              </div>
              <div className="hw-story-spine-modal__copy">
                <Text variant="label" as="p" className="hw-story-spine-modal__genre">
                  {detail?.genre || open.item.genre}
                </Text>
                <Text variant="title" as="h3" id={`${titleId}-modal`} className="hw-story-spine-modal__story-title">
                  {detail?.title || open.item.title}
                </Text>
                {(detail?.author || open.loading) && (
                  <Text variant="meta" as="p" className="hw-story-spine-modal__meta">
                    {open.loading && !detail
                      ? "Pulling the bookmark…"
                      : [
                          detail?.author,
                          room ? "" : formatPublished(detail?.published_at, detail?.published_ts || open.item.published_ts),
                          `${formatReaders(detail?.readers ?? open.item.readers)} readers`,
                        ]
                          .filter(Boolean)
                          .join(" · ")}
                  </Text>
                )}
                {detail?.excerpt ? (
                  <Text variant="body" as="p" className="hw-story-spine-modal__excerpt">
                    {detail.excerpt}
                  </Text>
                ) : null}
                <div className="hw-story-spine-modal__actions">
                  <Button href={readUrl} variant="primary" size="lg">
                    Open story
                    <Icon name="chevron" />
                  </Button>
                </div>
              </div>
            </div>
          </div>
        </div>
      ) : null}
    </section>
  );
}
