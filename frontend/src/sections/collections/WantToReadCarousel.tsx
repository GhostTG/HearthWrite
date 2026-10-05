import { useCallback, useEffect, useRef, useState, type CSSProperties } from "react";
import { FeaturedStoryStackCard } from "../../components/FeaturedStoryStackCard";
import { usePhone } from "../../phone";
import { useSwipeNav } from "../../lib/useSwipeNav";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import type { CardDTO } from "../../types/card";
import "./want-to-read-carousel.css";

type WantToReadCarouselProps = {
  stories: CardDTO[];
  exploreUrl: string;
  libraryUrl?: string;
};

const ORBIT_MS = 420;
/** How many offsets from center reach each stage edge (lower = more spacing). */
const VISIBLE_HALF = 2.35;
const STEP_FALLBACK_REM = 8.5;
/** Mild peak — stage height fits full cards under the label. */
const PEAK_LIFT_REM = 0.45;
const DROP_PER_STEP_REM = 0.55;
const SIDE_SCALE = 0.9;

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

function orbitStyle(
  offset: number,
  stepRem: number,
): { style: CSSProperties; active: boolean } {
  const abs = Math.abs(offset);
  // Linear x keeps cards evenly spaced across the stage width.
  const x = offset * stepRem;
  // Wide isosceles: selected highest, neighbors slightly lower, edges lowest.
  const y = -PEAK_LIFT_REM + abs * DROP_PER_STEP_REM;
  const scale = Math.max(SIDE_SCALE, 1 - abs * (1 - SIDE_SCALE) * 0.55);
      const opacity = abs > VISIBLE_HALF + 0.45 ? 0 : Math.max(0.4, Math.min(1, 1.02 - abs * 0.12));
  const blur = abs > 0.25 && abs <= VISIBLE_HALF + 0.25 ? Math.min(1.4, abs * 0.45) : 0;
  const active = abs < 0.08;

  return {
    active,
    style: {
      transform: `translate3d(calc(-50% + ${x}rem), calc(-50% + ${y}rem), 0) scale(${scale})`,
      opacity,
      filter: blur > 0 ? `blur(${blur}px)` : undefined,
      zIndex: Math.round(50 - abs * 12),
      pointerEvents: abs > 1.65 || opacity < 0.05 ? "none" : "auto",
      visibility: opacity < 0.05 ? "hidden" : "visible",
    },
  };
}

export function WantToReadCarousel({ stories, exploreUrl, libraryUrl }: WantToReadCarouselProps) {
  const phone = usePhone();
  const count = stories.length;
  const targetIndexRef = useRef(0);
  const rafRef = useRef<number | null>(null);
  const rotationRef = useRef(0);
  const stageRef = useRef<HTMLDivElement>(null);
  const [rotation, setRotation] = useState(0);
  const [stepRem, setStepRem] = useState(STEP_FALLBACK_REM);

  useEffect(() => {
    return () => {
      if (rafRef.current !== null) cancelAnimationFrame(rafRef.current);
    };
  }, []);

  useEffect(() => {
    if (!count) {
      targetIndexRef.current = 0;
      rotationRef.current = 0;
      setRotation(0);
      return;
    }
    const next = mod(targetIndexRef.current, count);
    targetIndexRef.current = next;
    rotationRef.current = next;
    setRotation(next);
  }, [count]);

  useEffect(() => {
    const el = stageRef.current;
    if (!el || typeof ResizeObserver === "undefined") return;

    const measure = () => {
      const width = el.clientWidth;
      const root =
        parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
      /* Match CSS --hw-wtr-card-active scale so spacing tracks visible covers. */
      const cardPx = Math.min(Math.max(width * 0.1, 11 * root), 13.75 * root);
      const edgePad = Math.min(0.75 * root, width * 0.02);
      const halfUsable = Math.max(0, width / 2 - cardPx * 0.26 - edgePad);
      setStepRem(Math.max(7.75, halfUsable / root / VISIBLE_HALF));
    };

    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(el);
    return () => ro.disconnect();
  }, [count]);

  const runRotation = useCallback((from: number, to: number, onComplete: () => void) => {
    if (rafRef.current !== null) cancelAnimationFrame(rafRef.current);
    const startTime = performance.now();
    const tick = (now: number) => {
      const t = Math.min(1, (now - startTime) / ORBIT_MS);
      const next = from + (to - from) * easeOutCubic(t);
      rotationRef.current = next;
      setRotation(next);
      if (t < 1) {
        rafRef.current = requestAnimationFrame(tick);
        return;
      }
      onComplete();
    };
    rafRef.current = requestAnimationFrame(tick);
  }, []);

  const goTo = useCallback(
    (index: number) => {
      if (!count) return;
      const next = mod(index, count);
      targetIndexRef.current = next;

      const from = rotationRef.current;
      let delta = next - from;
      const half = count / 2;
      while (delta > half) delta -= count;
      while (delta < -half) delta += count;
      if (Math.abs(delta) < 0.001) {
        rotationRef.current = next;
        setRotation(next);
        return;
      }

      runRotation(from, from + delta, () => {
        /* Another click may have retargeted mid-flight — only settle if still current. */
        if (targetIndexRef.current !== next) return;
        rotationRef.current = next;
        setRotation(next);
      });
    },
    [count, runRotation],
  );

  const goBy = useCallback(
    (delta: number) => {
      goTo(targetIndexRef.current + delta);
    },
    [goTo],
  );

  useSwipeNav(stageRef, {
    enabled: count > 1,
    ignoreSelector: ".hw-want-to-read__nav button",
    swallowClick: true,
    onPrev: () => goBy(-1),
    onNext: () => goBy(1),
  });

  if (!count) {
    return (
      <section
        data-hw-section="collections.want_to_read"
        className="hw-want-to-read hw-want-to-read--empty"
        aria-label="Want To Read"
      >
        <div className="hw-want-to-read__head">
          <Text variant="title" as="h2">
            Want To Read
          </Text>
        </div>
        <div className="hw-want-to-read__empty">
          <Text variant="body" as="p" className="hw-want-to-read__empty-copy">
            Nothing queued yet. Browse Explore and mark stories you want to open later.
          </Text>
          <div className="hw-want-to-read__empty-actions">
            <Button variant="primary" size="lg" href={exploreUrl}>
              Explore stories
            </Button>
            {libraryUrl ? (
              <Button variant="ghost" size="lg" href={libraryUrl}>
                Open library
              </Button>
            ) : null}
          </div>
        </div>
      </section>
    );
  }

  const showNav = count > 1;

  return (
    <section
      data-hw-section="collections.want_to_read"
      className="hw-want-to-read"
      aria-labelledby="hw-want-to-read-heading"
    >
      <div className="hw-want-to-read__head">
        <div className="hw-want-to-read__title-row">
          <Text variant="title" as="h2" id="hw-want-to-read-heading">
            Want To Read
          </Text>
          {libraryUrl ? (
            <Button variant="link" href={libraryUrl} className="hw-want-to-read__view-all">
              View all
            </Button>
          ) : null}
        </div>
      </div>

      <div className="hw-want-to-read__stage" ref={stageRef}>
        <div className="hw-want-to-read__orbit" role="list">
          {stories.map((story, index) => {
            const offset = wrapOffset(index - rotation, count);
            const { style, active: isActive } = orbitStyle(offset, stepRem);
            return (
              <div key={story.id} className="hw-want-to-read__slot" style={style} role="listitem">
                <FeaturedStoryStackCard
                  story={story}
                  active={isActive}
                  onSelect={() => {
                    if (story.is_dummy || !story.url) {
                      goTo(index);
                      return;
                    }
                    window.location.assign(story.url);
                  }}
                />
              </div>
            );
          })}
        </div>
        {showNav && !phone ? (
          <div className="hw-want-to-read__nav">
            <button
              type="button"
              className="hw-want-to-read__nav-btn hw-want-to-read__nav-btn--prev"
              aria-label="Previous cover"
              onClick={() => goBy(-1)}
            >
              <Icon name="chevron-right" />
            </button>
            <button
              type="button"
              className="hw-want-to-read__nav-btn"
              aria-label="Next cover"
              onClick={() => goBy(1)}
            >
              <Icon name="chevron-right" />
            </button>
          </div>
        ) : null}
      </div>
    </section>
  );
}
