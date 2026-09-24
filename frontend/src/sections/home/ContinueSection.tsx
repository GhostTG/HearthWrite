import { StoryCard } from "../../components/StoryCard";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { hwBootUrl } from "../../lib/siteHref";
import { ShelfScene, Vessel } from "../../visual";
import type { CardDTO } from "../../types/card";
import type { ContinueDTO, ReadingRitualDTO } from "../../types/home";
import "./continue-section.css";

type ContinueSectionProps = {
  item?: ContinueDTO | null;
  items?: ContinueDTO[];
  ritual?: ReadingRitualDTO;
};

/** Relative “last read” label for Library continue cards. */
export function formatContinueLastRead(hours: number): string {
  if (!Number.isFinite(hours) || hours < 0) return "";
  if (hours < 1) return "Just now";
  if (hours < 24) return `${Math.round(hours)}h ago`;
  const days = Math.round(hours / 24);
  if (days === 1) return "1d ago";
  if (days < 14) return `${days}d ago`;
  const weeks = Math.round(days / 7);
  return weeks === 1 ? "1w ago" : `${weeks}w ago`;
}

function continueToCard(item: ContinueDTO): CardDTO {
  return {
    id: item.id && item.id > 0 ? item.id : 0,
    title: item.title,
    url: item.url,
    cover: item.cover,
    author: item.author || "",
    genre: item.last_chapter || "",
    rating: 0,
    readers: 0,
    views: 0,
    excerpt: item.chapter_preview || "",
    last_chapter: item.last_chapter,
    is_dummy: item.is_dummy,
  };
}

export function ContinueSection({ item = null, items = [], ritual }: ContinueSectionProps) {
  const stories = (items.length ? items : item ? [item] : []).filter((row) => !row.is_dummy).slice(0, 4);
  const libraryUrl = ritual?.library_url || hwBootUrl("libraryUrl", "/library/");

  return (
    <section data-hw-section="home.continue" className="hw-continue-section">
      <header className="hw-continue-section__header">
        <Text variant="label" as="h2" className="hw-continue-section__title">
          Continue Reading
        </Text>
        <Button href={libraryUrl} variant="link" className="hw-continue-section__all">
          View all
          <Icon name="chevron" />
        </Button>
      </header>

      {stories.length ? (
        <ShelfScene
          variant="covers"
          className="hw-continue-section__shelf"
          aria-label="Continue reading"
          style={{ ["--hw-continue-n" as string]: String(stories.length) }}
        >
          {stories.map((story, index) => (
            <div
              key={story.id ?? `${story.url}-${index}`}
              className="hw-continue-section__item"
              role="listitem"
            >
              <StoryCard story={continueToCard(story)} layout="rail" progress={story.progress} />
            </div>
          ))}
        </ShelfScene>
      ) : (
        <Vessel motif="orbit" label="Pick up a serial and it will wait on this shelf." />
      )}
    </section>
  );
}
