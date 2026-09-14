import { useEffect, useMemo, useRef, useState } from "react";
import { CinematicHeroSlide } from "../../components/CinematicHeroSlide";
import { useSwipeNav } from "../../lib/useSwipeNav";
import { Icon } from "../../primitives/Icon";
import { getCinematicHeroSlides } from "./cinematic-slides";
import "./hero-carousel.css";

const ROTATE_MS = 8000;

export function HeroCarousel() {
  const slides = useMemo(() => getCinematicHeroSlides(), []);
  const [index, setIndex] = useState(0);

  useEffect(() => {
    if (slides.length <= 1) return undefined;
    const timer = window.setInterval(() => {
      setIndex((current) => (current + 1) % slides.length);
    }, ROTATE_MS);
    return () => window.clearInterval(timer);
  }, [slides.length]);

  const goTo = (next: number) => {
    setIndex((next + slides.length) % slides.length);
  };

  const swipeRef = useRef<HTMLElement>(null);
  useSwipeNav(swipeRef, {
    enabled: slides.length > 1,
    onPrev: () => goTo(index - 1),
    onNext: () => goTo(index + 1),
  });

  return (
    <section ref={swipeRef} data-hw-section="home.hero" className="hw-hero-carousel" aria-label="Hearthwrite">
      {slides.length > 1 ? (
        <button
          type="button"
          className="hw-hero-carousel__nav hw-hero-carousel__nav--prev"
          onClick={() => goTo(index - 1)}
          aria-label="Previous slide"
        >
          <Icon name="chevron" className="hw-hero-carousel__nav-icon hw-hero-carousel__nav-icon--prev" />
        </button>
      ) : (
        <span className="hw-hero-carousel__nav-spacer" aria-hidden="true" />
      )}

      <div className="hw-hero-carousel__stage">
        {slides.map((slide, slideIndex) => (
          <CinematicHeroSlide key={slide.id} slide={slide} active={slideIndex === index} />
        ))}
        {slides.length > 1 ? (
          <div className="hw-hero-carousel__dots" role="tablist" aria-label="Hero slides">
            {slides.map((slide, slideIndex) => (
              <button
                key={slide.id}
                type="button"
                role="tab"
                className={`hw-hero-carousel__dot${slideIndex === index ? " hw-hero-carousel__dot--active" : ""}`}
                aria-selected={slideIndex === index}
                aria-label={slide.kicker}
                onClick={() => goTo(slideIndex)}
              />
            ))}
          </div>
        ) : null}
      </div>

      {slides.length > 1 ? (
        <button
          type="button"
          className="hw-hero-carousel__nav hw-hero-carousel__nav--next"
          onClick={() => goTo(index + 1)}
          aria-label="Next slide"
        >
          <Icon name="chevron" className="hw-hero-carousel__nav-icon" />
        </button>
      ) : (
        <span className="hw-hero-carousel__nav-spacer" aria-hidden="true" />
      )}
    </section>
  );
}
