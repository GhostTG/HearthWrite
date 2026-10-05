import { useEffect, useMemo, useRef, useState } from "react";
import { StoryCard } from "../../components/StoryCard";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { useMediaMax, useSwipeNav } from "../../lib/useSwipeNav";
import type { CardDTO } from "../../types/card";
import { useHomeStoryModal } from "./useHomeStoryModal";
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
  const { openStory, modal } = useHomeStoryModal();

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
    const measure = () => {
      const width = el.clientWidth;
      const height = el.clientHeight;
      const slot = Math.max(0, (width - GAP_PX * (visibleCount - 1)) / visibleCount);
      const metaReserve = META_RESERVE[scale];
      const maxByHeight = height > 0 ? Math.max(64, (height - metaReserve) * (2 / 3)) : slot;
      setCardPx(Math.min(slot, maxByHeight, CARD_HARD_CAP[scale]));
    };
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(el);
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
                  onActivate={openStory}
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
