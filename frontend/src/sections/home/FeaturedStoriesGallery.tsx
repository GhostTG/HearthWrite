import { useCallback, useEffect, useRef, useState, type CSSProperties } from "react";
import { FeaturedStoryStackCard } from "../../components/FeaturedStoryStackCard";
import { useSwipeNav } from "../../lib/useSwipeNav";
import { Icon } from "../../primitives/Icon";
import type { CardDTO } from "../../types/card";
import "./featured-stories-gallery.css";

type FeaturedStoriesGalleryProps = {
  stories: CardDTO[];
  activeIndex: number;
  onActiveIndexChange: (index: number) => void;
};

const ORBIT_MS = 680;
const ARC_STEP_RAD = 0.72;
const ARC_SPREAD_REM = 13.25;
const ARC_LIFT_REM = 1.15;
const SIDE_SCALE = 0.92;

function mod(i: number, n: number): number {
  return ((i % n) + n) % n;
}

function wrapOffset(diff: number, count: number): number {
  let offset = diff;
  const half = count / 2;
  while (offset > half) offset -= count;
  while (offset < -half) offset += count;
  return offset;
}

function easeOutCubic(t: number): number {
  return 1 - (1 - t) ** 3;
}

function orbitStyle(offset: number): { style: CSSProperties; active: boolean } {
  const x = Math.sin(offset * ARC_STEP_RAD) * ARC_SPREAD_REM;
  const y = (1 - Math.cos(Math.abs(offset) * ARC_STEP_RAD)) * ARC_LIFT_REM;
  const scale = Math.max(SIDE_SCALE, 1 - Math.abs(offset) * (1 - SIDE_SCALE));
  const opacity = Math.max(0.55, Math.min(1, 1.02 - Math.abs(offset) * 0.1));
  const active = Math.abs(offset) < 0.08;

  return {
    active,
    style: {
      transform: `translate3d(calc(-50% + ${x}rem), calc(-50% + ${y}rem), 0) scale(${scale})`,
      opacity,
      zIndex: Math.round(50 - Math.abs(offset) * 12),
      pointerEvents: Math.abs(offset) > 1.2 ? "none" : "auto",
    },
  };
}

export function FeaturedStoriesGallery({
  stories,
  activeIndex,
  onActiveIndexChange,
}: FeaturedStoriesGalleryProps) {
  const count = stories.length;
  const animatingRef = useRef(false);
  const rafRef = useRef<number | null>(null);
  const rotationRef = useRef(activeIndex);
  const [rotation, setRotation] = useState(activeIndex);

  useEffect(() => {
    if (!animatingRef.current) {
      rotationRef.current = activeIndex;
      setRotation(activeIndex);
    }
  }, [activeIndex]);

  useEffect(() => {
    return () => {
      if (rafRef.current !== null) {
        cancelAnimationFrame(rafRef.current);
      }
    };
  }, []);

  const showNav = count > 1;

  const runRotation = useCallback((from: number, to: number, onComplete: () => void) => {
    if (rafRef.current !== null) {
      cancelAnimationFrame(rafRef.current);
    }

    const startTime = performance.now();
    animatingRef.current = true;

    const tick = (now: number) => {
      const elapsed = now - startTime;
      const t = Math.min(1, elapsed / ORBIT_MS);
      const eased = easeOutCubic(t);
      const nextRotation = from + (to - from) * eased;
      rotationRef.current = nextRotation;
      setRotation(nextRotation);

      if (t < 1) {
        rafRef.current = requestAnimationFrame(tick);
        return;
      }

      rafRef.current = null;
      animatingRef.current = false;
      onComplete();
    };

    rafRef.current = requestAnimationFrame(tick);
  }, []);

  const goNext = useCallback(() => {
    if (animatingRef.current || count <= 1) return;
    const from = rotationRef.current;
    const to = from + 1;
    const nextIndex = mod(activeIndex + 1, count);

    runRotation(from, to, () => {
      rotationRef.current = nextIndex;
      setRotation(nextIndex);
      onActiveIndexChange(nextIndex);
    });
  }, [activeIndex, count, onActiveIndexChange, runRotation]);

  const goPrev = useCallback(() => {
    if (animatingRef.current || count <= 1) return;
    const from = rotationRef.current;
    const to = from - 1;
    const prevIndex = mod(activeIndex - 1, count);

    runRotation(from, to, () => {
      rotationRef.current = prevIndex;
      setRotation(prevIndex);
      onActiveIndexChange(prevIndex);
    });
  }, [activeIndex, count, onActiveIndexChange, runRotation]);

  const selectStory = useCallback(
    (index: number) => {
      if (index === activeIndex || animatingRef.current) return;
      if (index === mod(activeIndex + 1, count)) goNext();
      else if (index === mod(activeIndex - 1, count)) goPrev();
    },
    [activeIndex, count, goNext, goPrev],
  );

  const swipeRef = useRef<HTMLDivElement>(null);
  useSwipeNav(swipeRef, {
    enabled: showNav,
    onPrev: goPrev,
    onNext: goNext,
  });

  return (
    <div className="hw-featured-stories__carousel" data-hw-carousel="featured" ref={swipeRef}>
      <div className="hw-featured-stories__gallery">
        {showNav ? (
          <button
            type="button"
            className="hw-featured-stories__nav hw-featured-stories__nav--prev"
            onClick={goPrev}
            aria-label="Previous featured story"
          >
            <Icon name="chevron" className="hw-featured-stories__nav-icon hw-featured-stories__nav-icon--prev" />
          </button>
        ) : null}

        <div className="hw-featured-stories__orbit-viewport">
          <div className="hw-featured-stories__orbit" role="list">
            {stories.map((story, storyIndex) => {
              const offset = wrapOffset(storyIndex - rotation, count);
              const { style, active } = orbitStyle(offset);

              return (
                <div
                  key={story.id}
                  className={[
                    "hw-featured-stories__orbit-card",
                    active ? "hw-featured-stories__orbit-card--active" : "",
                  ]
                    .filter(Boolean)
                    .join(" ")}
                  style={style}
                >
                  <FeaturedStoryStackCard
                    story={story}
                    active={active}
                    onSelect={() => selectStory(storyIndex)}
                  />
                </div>
              );
            })}
          </div>
        </div>

        {showNav ? (
          <button
            type="button"
            className="hw-featured-stories__nav hw-featured-stories__nav--next"
            onClick={goNext}
            aria-label="Next featured story"
          >
            <Icon name="chevron" className="hw-featured-stories__nav-icon" />
          </button>
        ) : null}
      </div>
    </div>
  );
}
