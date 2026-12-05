import { Text } from "../primitives/Text";
import type { CardDTO } from "../types/card";
import { roomUiEnabled } from "../lib/roomUi";
import { Vessel } from "../visual";
import "./featured-story-stack-card.css";
import "./room-cards.css";

type FeaturedStoryStackCardProps = {
  story: CardDTO;
  active: boolean;
  onSelect: () => void;
};

export function FeaturedStoryStackCard({ story, active, onSelect }: FeaturedStoryStackCardProps) {
  if (story.is_dummy && roomUiEnabled()) {
    return (
      <div className="hw-card-vessel-slot" role="img" aria-label="Open slot">
        <Vessel variant="portrait" motif="diamond" decorative />
      </div>
    );
  }
  return (
    <button
      type="button"
      className={[
        "hw-featured-story-stack-card",
        active ? "hw-featured-story-stack-card--active" : "",
        story.is_dummy ? "hw-featured-story-stack-card--dummy" : "",
      ]
        .filter(Boolean)
        .join(" ")}
      onClick={onSelect}
      aria-label={
        story.is_dummy
          ? `Preview ${story.title}`
          : `Open ${story.title}`
      }
      aria-pressed={active}
      tabIndex={active ? 0 : -1}
    >
      <span
        className="hw-featured-story-stack-card__cover"
        style={{ backgroundImage: story.cover ? `url(${story.cover})` : undefined }}
        role="img"
        aria-hidden="true"
      />
      <span className="hw-featured-story-stack-card__shade" aria-hidden="true" />
      {story.is_dummy ? (
        <span className="hw-featured-story-stack-card__vessel" aria-hidden="true" />
      ) : (
        <Text variant="label" as="span" className="hw-featured-story-stack-card__title">
          {story.title}
        </Text>
      )}
    </button>
  );
}
