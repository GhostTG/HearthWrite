import { ContinueCard } from "../../components/ContinueCard";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { hwBootUrl } from "../../lib/siteHref";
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

export function ContinueSection({ item = null, items = [], ritual }: ContinueSectionProps) {
  const stories = (items.length ? items : item ? [item] : []).slice(0, 4);
  if (!stories.length) return null;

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

      <div className="hw-continue-section__grid">
        {stories.map((story, index) => (
          <ContinueCard key={story.id ?? `${story.url}-${index}`} item={story} />
        ))}
      </div>
    </section>
  );
}
