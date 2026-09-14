import { useMemo, useState } from "react";
import { FeaturedStoriesGallery } from "./FeaturedStoriesGallery";
import { Button } from "../../primitives/Button";
import { Text } from "../../primitives/Text";
import type { CardDTO } from "../../types/card";
import "./featured-stories-section.css";

type FeaturedStoriesSectionProps = {
  stories: CardDTO[];
};

function storyGenres(story: CardDTO): string[] {
  if (story.genres?.length) return story.genres;
  return story.genre ? [story.genre] : [];
}

function storyTags(story: CardDTO): string[] {
  return story.tags ?? [];
}

function formatRating(rating: number): string {
  return rating > 0 ? rating.toFixed(1) : "—";
}

function formatRecommend(percent: number | undefined): string {
  if (!percent || percent <= 0) return "—";
  return `${Math.round(percent)}%`;
}

function siteExploreFromStories(stories: CardDTO[]): string {
  const real = stories.find((story) => story.id > 0 && story.url);
  if (!real) return "/explore/";
  try {
    const url = new URL(real.url);
    const marker = url.pathname.indexOf("/story/");
    if (marker >= 0) {
      return `${url.origin}${url.pathname.slice(0, marker)}/explore/`;
    }
    return new URL("../explore/", url).href;
  } catch {
    return "/explore/";
  }
}

export function FeaturedStoriesSection({ stories }: FeaturedStoriesSectionProps) {
  const [activeIndex, setActiveIndex] = useState(0);

  const safeStories = useMemo(() => stories.filter((story) => story.id !== 0), [stories]);
  const boundedIndex = safeStories.length ? activeIndex % safeStories.length : 0;
  const activeStory = safeStories[boundedIndex];

  if (!safeStories.length || !activeStory) return null;

  const genres = storyGenres(activeStory);
  const tags = storyTags(activeStory);
  const browseUrl = siteExploreFromStories(safeStories);

  return (
    <section
      data-hw-section="home.featured"
      className="hw-featured-stories"
      aria-label="Featured stories"
    >
      <div className="hw-featured-stories__layout">
        <div className="hw-featured-stories__details">
          <div key={activeStory.id} className="hw-featured-stories__details-body" aria-live="polite">
            <Text variant="hero" as="h2" className="hw-featured-stories__title">
              <a href={activeStory.url}>{activeStory.title}</a>
            </Text>
            <Text variant="meta" as="p" className="hw-featured-stories__author">
              by {activeStory.author}
            </Text>

            {genres.length ? (
              <div className="hw-featured-stories__chip-row" aria-label="Genres">
                {genres.map((genre) => (
                  <span key={genre} className="hw-featured-stories__chip hw-featured-stories__chip--genre">
                    {genre}
                  </span>
                ))}
              </div>
            ) : null}

            {tags.length ? (
              <div className="hw-featured-stories__chip-row" aria-label="Tags">
                {tags.map((tag) => (
                  <span key={tag} className="hw-featured-stories__chip hw-featured-stories__chip--tag">
                    {tag}
                  </span>
                ))}
              </div>
            ) : null}

            <div className="hw-featured-stories__metrics">
              <span className="hw-featured-stories__metric">
                <span className="hw-featured-stories__metric-label">Rating</span>
                <span className="hw-featured-stories__metric-value">{formatRating(activeStory.rating)}</span>
              </span>
              <span className="hw-featured-stories__metric-sep" aria-hidden="true">
                ·
              </span>
              <span className="hw-featured-stories__metric">
                <span className="hw-featured-stories__metric-label">Recommend</span>
                <span className="hw-featured-stories__metric-value">
                  {formatRecommend(activeStory.recommend_percent)}
                </span>
              </span>
            </div>

            <Text variant="body" as="p" className="hw-featured-stories__summary">
              {activeStory.excerpt}
            </Text>

            <div className="hw-featured-stories__actions">
              {activeStory.is_dummy ? (
                <Button href={browseUrl} variant="primary" size="lg" className="hw-featured-stories__cta">
                  Browse stories
                </Button>
              ) : (
                <Button href={activeStory.url} variant="primary" size="lg" className="hw-featured-stories__cta">
                  Read now
                </Button>
              )}
            </div>
          </div>
        </div>

        <FeaturedStoriesGallery
          stories={safeStories}
          activeIndex={boundedIndex}
          onActiveIndexChange={setActiveIndex}
        />
      </div>
    </section>
  );
}
