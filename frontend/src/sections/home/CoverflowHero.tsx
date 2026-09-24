import { useCallback, useEffect, useMemo, useRef, useState, type CSSProperties } from "react";
import { useSwipeNav } from "../../lib/useSwipeNav";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { Vessel } from "../../visual";
import type { HeroSlideDTO } from "../../types/home";
import "./coverflow-hero.css";

type CoverflowHeroProps = {
  slides: HeroSlideDTO[];
};

function slideKey(slide: HeroSlideDTO, i: number) {
  return `${slide.story.id}-${i}`;
}

function formatReaders(n: number): string {
  if (!Number.isFinite(n) || n <= 0) return "0 readers";
  if (n === 1) return "1 reader";
  if (n >= 1000) return `${(n / 1000).toFixed(n >= 10000 ? 0 : 1)}k readers`;
  return `${Math.round(n)} readers`;
}

/** Circular distance from active index into -floor..+floor range. */
function relativeOffset(i: number, active: number, count: number): number {
  let d = i - active;
  if (d > count / 2) d -= count;
  if (d < -count / 2) d += count;
  return d;
}

function CoverflowCard({
  slide,
  offset,
  isActive,
  onSelect,
}: {
  slide: HeroSlideDTO;
  offset: number;
  isActive: boolean;
  onSelect: () => void;
}) {
  const story = slide.story;
  const dummy = Boolean(story.is_dummy);
  const readUrl = slide.read_now_url || story.chapter_url || story.url;
  const storyUrl = story.url || readUrl;
  const label = slide.label || "Featured Serial";
  const excerpt =
    story.excerpt ||
    (story.genres?.length ? story.genres.slice(0, 2).join(" · ") : "") ||
    "";
  const genre = story.genre || story.genres?.[0] || "";
  const status =
    slide.status ||
    story.updated_label ||
    (story.last_chapter ? story.last_chapter : "");
  const rating = Number.isFinite(story.rating) ? story.rating : 0;
  const readers = Number.isFinite(story.readers) ? story.readers : 0;

  const slot = offset === 0 ? "active" : offset < 0 ? "prev" : "next";
  const abs = Math.abs(offset);
  const hidden = abs > 1;

  const style = {
    "--hw-cf-offset": String(offset),
  } as CSSProperties;

  const cardClass = [
    "hw-coverflow-hero__card",
    `hw-coverflow-hero__card--${slot}`,
    dummy ? "hw-coverflow-hero__card--vessel" : "",
    hidden ? "is-hidden" : "",
  ]
    .filter(Boolean)
    .join(" ");

  return (
    <article
      className={cardClass}
      data-offset={offset}
      style={style}
      aria-hidden={!isActive}
      aria-current={isActive ? "true" : undefined}
      onClick={!isActive && !hidden ? onSelect : undefined}
      onKeyDown={
        !isActive && !hidden
          ? (e) => {
              if (e.key === "Enter" || e.key === " ") {
                e.preventDefault();
                onSelect();
              }
            }
          : undefined
      }
      role={!isActive && !hidden ? "button" : undefined}
      tabIndex={!isActive && !hidden ? 0 : undefined}
    >
      {dummy ? (
        <Vessel
          variant={isActive ? "panel" : "portrait"}
          motif="orbit"
          label={isActive ? "More serials are gathering here." : ""}
          className="hw-coverflow-hero__vessel"
        />
      ) : (
        <>
          <div className="hw-coverflow-hero__media">
            {story.cover ? (
              <img className="hw-coverflow-hero__media-img" src={story.cover} alt="" />
            ) : (
              <span className="hw-coverflow-hero__media-fallback">{story.title}</span>
            )}
          </div>

          <div className="hw-coverflow-hero__info">
            <Text variant="label" as="p" className="hw-coverflow-hero__eyebrow">
              <span className="hw-coverflow-hero__eyebrow-rule" aria-hidden="true" />
              {label}
            </Text>
            <Text variant="hero" as={isActive ? "h1" : "h2"} className="hw-coverflow-hero__title">
              {story.title}
            </Text>
            {story.author ? (
              <Text variant="meta" as="p" className="hw-coverflow-hero__author">
                By {story.author}
              </Text>
            ) : null}
            {excerpt ? (
              <Text variant="body" as="p" className="hw-coverflow-hero__blurb">
                {excerpt}
              </Text>
            ) : null}

            {genre ? <span className="hw-coverflow-hero__genre">{genre}</span> : null}

            <div className="hw-coverflow-hero__metrics">
              <span className="hw-coverflow-hero__metric">
                <span className="hw-coverflow-hero__metric-star" aria-hidden="true">
                  ★
                </span>
                {rating.toFixed(1)}
              </span>
              <span className="hw-coverflow-hero__metric">
                <Icon name="people" className="hw-coverflow-hero__metric-icon" />
                {formatReaders(readers)}
              </span>
              {status ? (
                <span className="hw-coverflow-hero__metric hw-coverflow-hero__metric--status">{status}</span>
              ) : null}
            </div>

            <div className="hw-coverflow-hero__rule" aria-hidden="true">
              <svg viewBox="0 0 16 16" width="14" height="14" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
                <path
                  d="M8 2.5c.2 1.3.9 2.2 2 3-1.1.45-1.8 1.25-2 2.7-.2-1.45-.9-2.25-2-2.7 1.1-.8 1.8-1.7 2-3Z"
                  fill="currentColor"
                />
              </svg>
            </div>

            <div className="hw-coverflow-hero__actions">
              <Button href={readUrl} variant="primary" size="lg" className="hw-coverflow-hero__cta" tabIndex={isActive ? undefined : -1}>
                Read now
                <Icon name="chevron" />
              </Button>
              <Button
                href={storyUrl}
                variant="ghost"
                size="lg"
                className="hw-coverflow-hero__cta-secondary"
                tabIndex={isActive ? undefined : -1}
              >
                View story
              </Button>
            </div>
          </div>
        </>
      )}
    </article>
  );
}

export function CoverflowHero({ slides }: CoverflowHeroProps) {
  const items = useMemo(
    () =>
      (slides ?? []).filter((slide) => slide?.story && (slide.story.id !== 0 || slide.story.title || slide.story.is_dummy)),
    [slides],
  );
  const [index, setIndex] = useState(0);
  const swipeRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    setIndex(0);
  }, [items.length]);

  const count = items.length;
  const safeIndex = count ? ((index % count) + count) % count : 0;

  const goTo = useCallback(
    (nextIndex: number) => {
      if (!count) return;
      const target = ((nextIndex % count) + count) % count;
      setIndex((current) => (current === target ? current : target));
    },
    [count],
  );

  useSwipeNav(swipeRef, {
    enabled: count > 1,
    onPrev: () => goTo(safeIndex - 1),
    onNext: () => goTo(safeIndex + 1),
  });

  if (!items.length) return null;

  return (
    <section
      data-hw-section="home.hero"
      className="hw-coverflow-hero"
      aria-roledescription="carousel"
      aria-label="Featured serials"
    >
      <div className="hw-coverflow-hero__stage" ref={swipeRef}>
        {count > 1 ? (
          <button
            type="button"
            className="hw-coverflow-hero__nav hw-coverflow-hero__nav--prev"
            onClick={() => goTo(safeIndex - 1)}
            aria-label="Previous featured story"
          >
            <Icon name="chevron" className="hw-coverflow-hero__nav-icon hw-coverflow-hero__nav-icon--prev" />
          </button>
        ) : (
          <span className="hw-coverflow-hero__nav-spacer" aria-hidden="true" />
        )}

        <div className="hw-coverflow-hero__viewport">
          {items.map((slide, i) => {
            const offset = relativeOffset(i, safeIndex, count);
            return (
              <CoverflowCard
                key={slideKey(slide, i)}
                slide={slide}
                offset={offset}
                isActive={offset === 0}
                onSelect={() => goTo(i)}
              />
            );
          })}
        </div>

        {count > 1 ? (
          <button
            type="button"
            className="hw-coverflow-hero__nav hw-coverflow-hero__nav--next"
            onClick={() => goTo(safeIndex + 1)}
            aria-label="Next featured story"
          >
            <Icon name="chevron" className="hw-coverflow-hero__nav-icon" />
          </button>
        ) : (
          <span className="hw-coverflow-hero__nav-spacer" aria-hidden="true" />
        )}
      </div>

      {count > 1 ? (
        <div className="hw-coverflow-hero__dock" role="tablist" aria-label="Featured stories">
          {items.map((slide, i) => (
            <button
              key={slideKey(slide, i)}
              type="button"
              role="tab"
              aria-selected={i === safeIndex}
              aria-label={slide.story.is_dummy ? "Open serial slot" : `Show ${slide.story.title}`}
              className={`hw-coverflow-hero__dot${i === safeIndex ? " is-active" : ""}`}
              onClick={() => goTo(i)}
            />
          ))}
        </div>
      ) : null}
    </section>
  );
}
