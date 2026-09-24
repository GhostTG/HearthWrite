import { Button } from "../primitives/Button";
import { Cluster } from "../primitives/Cluster";
import { Stack } from "../primitives/Stack";
import { Text } from "../primitives/Text";
import type { CinematicHeroSlideDTO } from "../types/cinematic-hero";
import "./cinematic-hero-slide.css";

type CinematicHeroSlideProps = {
  slide: CinematicHeroSlideDTO;
  active?: boolean;
};

export function CinematicHeroSlide({ slide, active = true }: CinematicHeroSlideProps) {
  return (
    <article
      className={`hw-cinematic-hero-slide${active ? " hw-cinematic-hero-slide--active" : ""}`}
      data-slide-id={slide.id}
      aria-hidden={!active}
    >
      <div className="hw-cinematic-hero-slide__panel">
        <div className="hw-cinematic-hero-slide__accent-wash" aria-hidden="true" />
        <div className="hw-cinematic-hero-slide__grain" aria-hidden="true" />
        <div className="hw-cinematic-hero-slide__paper" aria-hidden="true" />
        <div className="hw-cinematic-hero-slide__copy">
          <Stack gap="md">
            <Text variant="label" as="p" className="hw-cinematic-hero-slide__kicker">
              {slide.kicker}
            </Text>
            <Text variant="hero" as="h2" className="hw-cinematic-hero-slide__headline">
              {slide.headline}
            </Text>
            {slide.body ? (
              <Text variant="body" as="p" className="hw-cinematic-hero-slide__body">
                {slide.body}
              </Text>
            ) : null}
            <Cluster className="hw-cinematic-hero-slide__ctas">
              {slide.ctas.map((cta, index) => (
                <Button
                  key={cta.href}
                  href={cta.href}
                  size="lg"
                  variant={index === 0 ? "primary" : "ghost"}
                  className="hw-cinematic-hero-slide__cta"
                >
                  {cta.label}
                </Button>
              ))}
            </Cluster>
          </Stack>
        </div>
        <div className="hw-cinematic-hero-slide__art-wrap">
          <div className="hw-cinematic-hero-slide__art-glow" aria-hidden="true" />
          <img className="hw-cinematic-hero-slide__art" src={slide.artSrc} alt={slide.artAlt} />
        </div>
      </div>
    </article>
  );
}
