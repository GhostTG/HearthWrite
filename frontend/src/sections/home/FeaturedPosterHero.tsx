import { useEffect, useMemo, useRef, useState } from "react";
import { useSwipeNav } from "../../lib/useSwipeNav";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import type { HeroSlideDTO } from "../../types/home";
import "./featured-poster-hero.css";

type FeaturedPosterHeroProps = {
  slides: HeroSlideDTO[];
};

export function FeaturedPosterHero({ slides }: FeaturedPosterHeroProps) {
  const items = useMemo(
    () => (slides ?? []).filter((slide) => slide?.story && (slide.story.id !== 0 || slide.story.title)),
    [slides],
  );
  const [index, setIndex] = useState(0);
  const swipeRef = useRef<HTMLElement>(null);

  useEffect(() => {
    setIndex(0);
  }, [items.length]);

  const safeIndex = items.length ? ((index % items.length) + items.length) % items.length : 0;
  const goTo = (next: number) => {
    if (!items.length) return;
    setIndex(((next % items.length) + items.length) % items.length);
  };

  useSwipeNav(swipeRef, {
    enabled: items.length > 1,
    onPrev: () => goTo(safeIndex - 1),
    onNext: () => goTo(safeIndex + 1),
  });

  if (!items.length) return null;

  const active = items[safeIndex];
  const story = active.story;
  const readUrl = active.read_now_url || story.chapter_url || story.url;
  const label = active.label || "Featured Serial";
  const excerpt =
    story.excerpt ||
    (story.genres?.length ? story.genres.slice(0, 2).join(" · ") : story.genre) ||
    "";

  return (
    <section
      ref={swipeRef}
      data-hw-section="home.hero"
      className="hw-featured-poster"
      aria-label="Featured serial"
      style={{ backgroundImage: story.cover ? `url(${story.cover})` : undefined }}
    >
      <div className="hw-featured-poster__scrim" aria-hidden="true" />
      <div className="hw-featured-poster__copy">
        <Text variant="label" as="p" className="hw-featured-poster__eyebrow">
          {label}
        </Text>
        <Text variant="hero" as="h1" className="hw-featured-poster__title">
          {story.title}
        </Text>
        {story.author ? (
          <Text variant="meta" as="p" className="hw-featured-poster__author">
            By {story.author}
          </Text>
        ) : null}
        <span className="hw-featured-poster__rule" aria-hidden="true" />
        {excerpt ? (
          <Text variant="body" as="p" className="hw-featured-poster__blurb">
            {excerpt}
          </Text>
        ) : null}
        {!story.is_dummy ? (
          <Button href={readUrl} variant="primary" size="lg" className="hw-featured-poster__cta">
            Read now
            <Icon name="chevron" />
          </Button>
        ) : (
          <Button variant="primary" size="lg" className="hw-featured-poster__cta" disabled>
            Read now
            <Icon name="chevron" />
          </Button>
        )}
      </div>

      {items.length > 1 ? (
        <>
          <button
            type="button"
            className="hw-featured-poster__nav hw-featured-poster__nav--prev"
            onClick={() => goTo(safeIndex - 1)}
            aria-label="Previous featured story"
          >
            <Icon name="chevron" className="hw-featured-poster__nav-icon hw-featured-poster__nav-icon--prev" />
          </button>
          <button
            type="button"
            className="hw-featured-poster__nav hw-featured-poster__nav--next"
            onClick={() => goTo(safeIndex + 1)}
            aria-label="Next featured story"
          >
            <Icon name="chevron" className="hw-featured-poster__nav-icon" />
          </button>
          <div className="hw-featured-poster__dots" role="tablist" aria-label="Featured stories">
            {items.map((slide, i) => (
              <button
                key={`${slide.story.id}-${i}`}
                type="button"
                role="tab"
                className={`hw-featured-poster__dot${i === safeIndex ? " hw-featured-poster__dot--active" : ""}`}
                aria-selected={i === safeIndex}
                aria-label={slide.story.title}
                onClick={() => goTo(i)}
              />
            ))}
          </div>
        </>
      ) : null}
    </section>
  );
}
