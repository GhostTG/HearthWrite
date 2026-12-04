import { useEffect, useMemo, useRef, useState } from "react";
import { roomUiEnabled } from "../../lib/roomUi";
import { StoryCard } from "../../components/StoryCard";
import { RoomPopularRail } from "./RoomPopularRail";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { useMediaMax, useSwipeNav } from "../../lib/useSwipeNav";
import { openStoryPreview, StoryModalProvider, useStoryModal } from "../../shared/story-modal";
import type { CardDTO } from "../../types/card";
import "./popular-rail.css";

type PopularRailProps = {
  stories: CardDTO[];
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
 * Story detail: M1c modal on click (hover-reveal / legacy popular modal removed).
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
    return () => window.removeEventListener("resize", update);
  }, []);

  return scale;
}

const CARD_HARD_CAP: Record<DeskScale, number> = {
  small: 5.5 * 16,
  standard: 7.25 * 16,
  large: 12.5 * 16,
};

const META_RESERVE: Record<DeskScale, number> = {
  small: 34,
  standard: 38,
  large: 54,
};

/** Popular rail: click → M1c; plain hover lift only (no hover-reveal overlay). */
export function PopularRail({ stories }: PopularRailProps) {
  if (roomUiEnabled()) return <RoomPopularRail stories={stories} />;
  return (
    <StoryModalProvider>
      <PopularRailDesk stories={stories} />
    </StoryModalProvider>
  );
}

function PopularRailDesk({ stories }: PopularRailProps) {
  const visibleCount = useVisibleCount();
  const nativeRail = useMediaMax(720);
  const scale = useDeskScale();
  const modal = useStoryModal();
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
    const host = el.parentElement instanceof HTMLElement ? el.parentElement : el;
    let lockedWidth = -1;
    const measure = () => {
      const width = host.clientWidth;
      if (width <= 0) return;
      if (lockedWidth > 0 && Math.abs(width - lockedWidth) < 18) return;
      lockedWidth = width;
      const slot = Math.max(0, (width - GAP_PX * (visibleCount - 1)) / visibleCount);
      const cap = CARD_HARD_CAP[scale];
      let next = Math.min(slot, cap);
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

  return (
    <section
      data-hw-section="home.popular"
      data-hw-popular-mode="modal"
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
                  hoverReveal={false}
                  onActivate={(s, origin) => {
                    const el =
                      typeof document !== "undefined"
                        ? (document.elementFromPoint(
                            origin.left + origin.width / 2,
                            origin.top + origin.height / 2,
                          ) as HTMLElement | null)
                        : null;
                    openStoryPreview(modal, s, el);
                  }}
                />
              </div>
            ))}
          </div>
        ) : (
          <p className="hw-home-popular__empty">No popular stories in this genre yet.</p>
        )}
      </div>
    </section>
  );
}
