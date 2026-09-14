import { Button } from "../primitives/Button";
import { Cluster } from "../primitives/Cluster";
import { Stack } from "../primitives/Stack";
import { Text } from "../primitives/Text";
import type { HeroSlideDTO } from "../types/home";
import "./hero-slide.css";

type HeroSlideProps = {
  slide: HeroSlideDTO;
};

export function HeroSlide({ slide }: HeroSlideProps) {
  const { story } = slide;
  return (
    <article className="hw-hero-slide">
      <div
        className="hw-hero-slide__bg"
        style={{ backgroundImage: story.cover ? `url(${story.cover})` : undefined }}
      />
      <div className="hw-hero-slide__copy">
        <Stack gap="sm">
          <Text variant="label" as="p">
            {slide.label}
          </Text>
          <Text variant="hero" as="h2">
            {story.title}
          </Text>
          <Text variant="body" as="p">
            {story.excerpt}
          </Text>
          <Cluster>
            <Text variant="meta" as="span">
              {story.author}
            </Text>
            <Text variant="meta" as="span">
              {slide.status} · {slide.chapter_count} chapters
            </Text>
          </Cluster>
          <Cluster>
            <Button href={slide.read_now_url}>Read now</Button>
            <Button href={story.url} variant="ghost">
              Story page
            </Button>
          </Cluster>
        </Stack>
      </div>
      <div className="hw-hero-slide__cover-wrap">
        {story.cover ? (
          <img className="hw-hero-slide__cover" src={story.cover} alt="" />
        ) : null}
      </div>
    </article>
  );
}
