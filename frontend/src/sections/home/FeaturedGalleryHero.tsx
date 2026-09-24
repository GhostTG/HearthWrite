import { useEffect, useMemo, useRef, useState } from "react";
import { useSwipeNav } from "../../lib/useSwipeNav";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import type { HeroSlideDTO } from "../../types/home";
import "./featured-gallery-hero.css";

type FeaturedGalleryHeroProps = {
  slides: HeroSlideDTO[];
};

export function FeaturedGalleryHero({ slides }: FeaturedGalleryHeroProps) {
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
  const label = active.label || "Featured Story";
  const excerpt =
    story.excerpt ||
    (story.genres?.length ? story.genres.slice(0, 2).join(" · ") : story.genre) ||
    "";

  return (
    <section ref={swipeRef} data-hw-section="home.hero" className="hw-featured-gallery-hero" aria-label="Featured stories">
      <div className="hw-featured-gallery-hero__copy">
        <Text variant="label" as="p" className="hw-featured-gallery-hero__eyebrow">
          {label}
        </Text>
        <Text variant="hero" as="h1" className="hw-featured-gallery-hero__title">
          {story.title}
        </Text>
        {story.author ? (
          <Text variant="meta" as="p" className="hw-featured-gallery-hero__author">
            {story.author}
          </Text>
        ) : null}
        {excerpt ? (
          <Text variant="body" as="p" className="hw-featured-gallery-hero__blurb">
            {excerpt}
          </Text>
        ) : null}
        {!story.is_dummy ? (
          <Button href={readUrl} variant="primary" size="lg" className="hw-featured-gallery-hero__cta">
            Read story
            <Icon name="chevron" />
          </Button>
        ) : (
          <Button variant="primary" size="lg" className="hw-featured-gallery-hero__cta" disabled>
            Read story
            <Icon name="chevron" />
          </Button>
        )}
      </div>

      <div className="hw-featured-gallery-hero__gallery">
        <div className="hw-featured-gallery-hero__stage">
          {items.length > 1 ? (
            <button
              type="button"
              className="hw-featured-gallery-hero__nav hw-featured-gallery-hero__nav--prev"
              onClick={() => goTo(safeIndex - 1)}
              aria-label="Previous featured story"
            >
              <Icon name="chevron" className="hw-featured-gallery-hero__nav-icon hw-featured-gallery-hero__nav-icon--prev" />
            </button>
          ) : null}

          <div className="hw-featured-gallery-hero__card-wrap">
            {story.is_dummy ? (
              <div
                className="hw-featured-gallery-hero__card hw-featured-gallery-hero__card--dummy"
                aria-hidden="true"
                style={{ backgroundImage: story.cover ? `url(${story.cover})` : undefined }}
              />
            ) : (
              <a
                className="hw-featured-gallery-hero__card"
                href={story.url}
                aria-label={`${story.title} by ${story.author}`}
                style={{ backgroundImage: story.cover ? `url(${story.cover})` : undefined }}
              />
            )}
          </div>

          {items.length > 1 ? (
            <button
              type="button"
              className="hw-featured-gallery-hero__nav hw-featured-gallery-hero__nav--next"
              onClick={() => goTo(safeIndex + 1)}
              aria-label="Next featured story"
            >
              <Icon name="chevron" className="hw-featured-gallery-hero__nav-icon" />
            </button>
          ) : null}
        </div>

        {items.length > 1 ? (
          <div className="hw-featured-gallery-hero__pager">
            <div className="hw-featured-gallery-hero__dots" role="tablist" aria-label="Featured story slides">
              {items.map((slide, i) => (
                <button
                  key={`${slide.story.id}-${i}`}
                  type="button"
                  role="tab"
                  className={`hw-featured-gallery-hero__dot${i === safeIndex ? " hw-featured-gallery-hero__dot--active" : ""}`}
                  aria-selected={i === safeIndex}
                  aria-label={`${slide.story.title}`}
                  onClick={() => goTo(i)}
                />
              ))}
            </div>
            <Text variant="meta" as="p" className="hw-featured-gallery-hero__count">
              {safeIndex + 1} of {items.length}
            </Text>
          </div>
        ) : null}
      </div>
    </section>
  );
}
