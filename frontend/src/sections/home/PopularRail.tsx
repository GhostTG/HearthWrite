import { isRealCover } from "./roomFormat";
import { useEffect, useId, useMemo, useRef, useState, type CSSProperties } from "react";
import { createPortal } from "react-dom";
import { roomUiEnabled } from "../../lib/roomUi";
import { StoryCard } from "../../components/StoryCard";
import { RoomPopularRail } from "./RoomPopularRail";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { genreBucketFromSlug } from "../../components/GenreIcon";
import { genreColorToken } from "../../components/genreColors";
import { useMediaMax, useSwipeNav } from "../../lib/useSwipeNav";
import type { CardDTO } from "../../types/card";
import "./popular-rail.css";

type PopularRailProps = {
  stories: CardDTO[];
};

type OpenDetail = {
  story: CardDTO;
  origin: DOMRect;
};

const DESKTOP_VISIBLE = 8;
const TABLET_VISIBLE = 5;
const MOBILE_VISIBLE = 3;
const GAP_PX = 12;

/**
 * Width-only desk scale — MUST match evening-desk.css / home-app.css
 * (same bands as evening-desk PR #19):
 *
 *   SMALL:    width < 981   (phone / tablet; touch rail ≤720 unchanged)
 *   STANDARD: 981–1920      (typical desktop; not exact-1920 only)
 *   LARGE:    width ≥ 1921
 *
 * Story detail modal: ALL widths (phone + standard + large). Card click opens modal; does not navigate.
 * Hover blurbs / expand: LARGE only (>=1921). Hover is additive — click still opens modal on large.
 * CARD_HARD_CAP for `small` stays tight; desktop uses standard/large caps (not 3.5rem).
 */
type DeskScale = "small" | "standard" | "large";

function deskScaleFromWidth(width: number): DeskScale {
  if (width < 981) return "small";
  if (width > 1920) return "large";
  return "standard";
}

function pageStep(visibleCount: number): number {
  return Math.max(2, visibleCount - 1);
}

function useVisibleCount(): number {
  const [count, setCount] = useState(DESKTOP_VISIBLE);

  useEffect(() => {
    const update = () => {
      const w = window.innerWidth;
      if (w <= 640) setCount(MOBILE_VISIBLE);
      else if (w <= 980) setCount(TABLET_VISIBLE);
      else setCount(DESKTOP_VISIBLE);
    };
    update();
    window.addEventListener("resize", update);
    return () => window.removeEventListener("resize", update);
  }, []);

  return count;
}

function useDeskScale(): DeskScale {
  const [scale, setScale] = useState<DeskScale>(() =>
    typeof window !== "undefined" ? deskScaleFromWidth(window.innerWidth) : "standard",
  );

  useEffect(() => {
    const update = () => setScale(deskScaleFromWidth(window.innerWidth));
    update();
    window.addEventListener("resize", update);
    const mqs = [
      window.matchMedia("(max-width: 980px)"),
      window.matchMedia("(min-width: 981px) and (max-width: 1920px)"),
      window.matchMedia("(min-width: 1921px)"),
    ];
    mqs.forEach((mq) => mq.addEventListener("change", update));
    return () => {
      window.removeEventListener("resize", update);
      mqs.forEach((mq) => mq.removeEventListener("change", update));
    };
  }, []);

  return scale;
}

/** Cover width caps (px). small is tablet/phone only; desktop uses standard/large. */
const CARD_HARD_CAP: Record<DeskScale, number> = {
  small: 3.5 * 16,
  /* STANDARD laptops: ~7.25rem mid cap - nudge up from 6.5rem. */
  standard: 7.25 * 16,
  large: 12.5 * 16,
};

const META_RESERVE: Record<DeskScale, number> = {
  small: 34,
  standard: 38,
  large: 54,
};

/** Popular rail: click->modal all widths; LARGE hover blurbs (additive); touch layout <=720. */
export function PopularRail({ stories }: PopularRailProps) {
  if (roomUiEnabled()) return <RoomPopularRail stories={stories} />;
  return <PopularRailDesk stories={stories} />;
}

function PopularRailDesk({ stories }: PopularRailProps) {
  const visibleCount = useVisibleCount();
  const nativeRail = useMediaMax(720);
  const scale = useDeskScale();
  const [genreFilter, setGenreFilter] = useState("all");
  const genres = useMemo(() => {
    const map = new Map<string, string>();
    for (const story of stories) {
      const label = (story.genre || "").trim();
      if (!label) continue;
      const key = label.toLowerCase();
      if (!map.has(key)) map.set(key, label);
    }
    return [...map.entries()]
      .sort((a, b) => a[1].localeCompare(b[1]))
      .map(([key, label]) => ({ key, label }));
  }, [stories]);

  const filteredStories = useMemo(() => {
    if (genreFilter === "all") return stories;
    return stories.filter((story) => (story.genre || "").trim().toLowerCase() === genreFilter);
  }, [stories, genreFilter]);

  const maxIndex = Math.max(0, filteredStories.length - visibleCount);
  const [index, setIndex] = useState(0);
  const viewportRef = useRef<HTMLDivElement>(null);
  const [cardPx, setCardPx] = useState(0);
  const [open, setOpen] = useState<OpenDetail | null>(null);
  const [entered, setEntered] = useState(false);
  const titleId = useId();

  useEffect(() => {
    setIndex((prev) => Math.min(prev, maxIndex));
  }, [maxIndex]);

  useEffect(() => {
    setIndex(0);
  }, [genreFilter]);

  useEffect(() => {
    if (genreFilter === "all") return;
    if (!genres.some((g) => g.key === genreFilter)) setGenreFilter("all");
  }, [genres, genreFilter]);

  useEffect(() => {
    if (nativeRail) return;
    const el = viewportRef.current;
    if (!el || typeof ResizeObserver === "undefined") return;
    // The section width is not changed by the cards or by a scrollbar on the
    // track. Measuring the viewport itself feeds card size back into the observer.
    const host = el.parentElement instanceof HTMLElement ? el.parentElement : el;
    let lockedWidth = -1;
    const measure = () => {
      const width = host.clientWidth;
      if (width <= 0) return;
      // A classic scrollbar is ~15px. Ignore that twitch so the row cannot
      // resize itself into and out of overflow.
      if (lockedWidth > 0 && Math.abs(width - lockedWidth) < 18) return;
      lockedWidth = width;
      const slot = Math.max(0, (width - GAP_PX * (visibleCount - 1)) / visibleCount);
      const cap = CARD_HARD_CAP[scale];
      let next = Math.min(slot, cap);
      // Height cap only for a fixed band. A content-sized row's height is the
      // cards, so using it to pick the card width oscillates when titles wrap.
      const specified = getComputedStyle(host).height;
      if (specified.endsWith("px")) {
        const height = el.clientHeight;
        const metaReserve = META_RESERVE[scale];
        const maxByHeight = height > 0 ? Math.max(64, (height - metaReserve) * (2 / 3)) : next;
        next = Math.min(next, maxByHeight);
      }
      const rounded = Math.max(0, Math.floor(next));
      setCardPx((prev) => (prev === rounded ? prev : rounded));
    };
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(host);
    return () => ro.disconnect();
  }, [visibleCount, nativeRail, scale]);

  useEffect(() => {
    if (!open) {
      setEntered(false);
      return;
    }
    const id = window.requestAnimationFrame(() => setEntered(true));
    return () => window.cancelAnimationFrame(id);
  }, [open]);

  useEffect(() => {
    if (!open) return;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        setEntered(false);
        window.setTimeout(() => setOpen(null), 220);
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [open]);

  const close = () => {
    setEntered(false);
    window.setTimeout(() => setOpen(null), 220);
  };

  const canPrev = index > 0;
  const canNext = index < maxIndex;
  const showNav = !nativeRail && filteredStories.length > visibleCount;
  const step = cardPx + GAP_PX;
  const page = pageStep(visibleCount);

  useSwipeNav(viewportRef, {
    enabled: showNav,
    onPrev: () => setIndex((i) => Math.max(0, i - page)),
    onNext: () => setIndex((i) => Math.min(maxIndex, i + page)),
  });

  if (!stories.length) return null;

  const openStory = open?.story ?? null;
  const bucket = openStory
    ? genreBucketFromSlug(openStory.genre || "", undefined)
    : "fantasy";
  const readUrl = openStory?.chapter_url || openStory?.url || "#";

  const modal =
    open && openStory
      ? createPortal(
          <div
            className={`hw-home-popular-modal${entered ? " hw-home-popular-modal--open" : ""}`}
            role="presentation"
            onClick={close}
          >
            <div
              className="hw-home-popular-modal__dialog"
              role="dialog"
              aria-modal="true"
              aria-labelledby={titleId}
              style={
                {
                  "--hw-spine-origin-x": `${open.origin.left + open.origin.width / 2}px`,
                  "--hw-spine-origin-y": `${open.origin.top + open.origin.height / 2}px`,
                  "--hw-popular-modal-bg": genreColorToken(bucket),
                } as CSSProperties
              }
              onClick={(event) => event.stopPropagation()}
            >
              <button
                type="button"
                className="hw-home-popular-modal__close"
                onClick={close}
                aria-label="Close"
              >
                ×
              </button>
              <div className="hw-home-popular-modal__body">
                <div className="hw-home-popular-modal__cover-wrap" aria-hidden="true">
                  {isRealCover(openStory.cover) ? (
                    <img
                      className="hw-home-popular-modal__cover-img"
                      src={openStory.cover}
                      alt=""
                      loading="lazy"
                      decoding="async"
                    />
                  ) : (
                    <div className="hw-home-popular-modal__cover-fallback" />
                  )}
                </div>
                <div className="hw-home-popular-modal__copy">
                  {openStory.genre ? (
                    <Text variant="label" as="p" className="hw-home-popular-modal__genre">
                      {openStory.genre}
                    </Text>
                  ) : null}
                  <Text
                    variant="title"
                    as="h3"
                    id={titleId}
                    className="hw-home-popular-modal__story-title"
                  >
                    {openStory.title}
                  </Text>
                  <Text variant="meta" as="p" className="hw-home-popular-modal__meta">
                    {[
                      openStory.author,
                      openStory.rating > 0 ? `★ ${openStory.rating.toFixed(1)}` : "",
                      openStory.readers > 0 ? `${openStory.readers} readers` : "",
                    ]
                      .filter(Boolean)
                      .join(" · ")}
                  </Text>
                  {openStory.excerpt ? (
                    <Text variant="body" as="p" className="hw-home-popular-modal__excerpt">
                      {openStory.excerpt}
                    </Text>
                  ) : null}
                  <div className="hw-home-popular-modal__actions">
                    <Button href={readUrl} variant="primary" size="small">
                      Open story
                      <Icon name="chevron" />
                    </Button>
                  </div>
                </div>
              </div>
            </div>
          </div>,
          document.body,
        )
      : null;

  return (
    <section
      data-hw-section="home.popular"
      data-hw-popular-mode={scale === "large" ? "hover" : "modal"}
      className={`hw-home-popular${nativeRail ? " hw-home-popular--touch" : ""} hw-home-popular--${scale}`}
      data-hw-desk-scale={scale}
      aria-label="Popular stories"
    >
      <div className="hw-home-popular__head">
        <div className="hw-home-popular__titles">
          <Text variant="label" as="p">
            Most read
          </Text>
          <Text variant="title" as="h2">
            Popular stories
          </Text>
        </div>

        {genres.length ? (
          <div
            className="hw-home-popular__genres"
            role="group"
            aria-label="Filter popular stories by genre"
          >
            <button
              type="button"
              className={`hw-home-popular__genre-chip${genreFilter === "all" ? " is-active" : ""}`}
              aria-pressed={genreFilter === "all"}
              onClick={() => setGenreFilter("all")}
            >
              All
            </button>
            {genres.map((genre) => (
              <button
                key={genre.key}
                type="button"
                className={`hw-home-popular__genre-chip${genreFilter === genre.key ? " is-active" : ""}`}
                aria-pressed={genreFilter === genre.key}
                onClick={() => setGenreFilter(genre.key)}
              >
                {genre.label}
              </button>
            ))}
          </div>
        ) : null}

        {showNav ? (
          <div className="hw-home-popular__nav" role="group" aria-label="Popular stories gallery">
            <button
              type="button"
              className="hw-home-popular__nav-btn hw-home-popular__nav-btn--prev"
              aria-label="Previous popular stories"
              disabled={!canPrev}
              onClick={() => setIndex((i) => Math.max(0, i - page))}
            >
              <Icon name="chevron" />
            </button>
            <button
              type="button"
              className="hw-home-popular__nav-btn"
              aria-label="Next popular stories"
              disabled={!canNext}
              onClick={() => setIndex((i) => Math.min(maxIndex, i + page))}
            >
              <Icon name="chevron" />
            </button>
          </div>
        ) : null}
      </div>

      <div className="hw-home-popular__viewport" ref={viewportRef}>
        {filteredStories.length ? (
          <div
            className="hw-home-popular__track"
            style={{
              gap: GAP_PX,
              transform: !nativeRail && cardPx ? `translate3d(${-index * step}px, 0, 0)` : undefined,
            }}
            role="list"
          >
            {filteredStories.map((story) => (
              <div
                key={story.id}
                className="hw-home-popular__item"
                style={!nativeRail && cardPx ? { width: cardPx, flexBasis: cardPx } : undefined}
                role="listitem"
              >
                <StoryCard
                  story={story}
                  layout="rail"
                  hoverReveal={scale === "large"}
                  onActivate={(s, origin) => setOpen({ story: s, origin })}
                />
              </div>
            ))}
          </div>
        ) : (
          <p className="hw-home-popular__empty">No popular stories in this genre yet.</p>
        )}
      </div>

      {modal}
    </section>
  );
}
