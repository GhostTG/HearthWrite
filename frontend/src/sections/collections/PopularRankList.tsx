import { PhoneRail, usePhone } from "../../phone";
import { RankListRow } from "../../components/RankListRow";
import { StoryCard } from "../../components/StoryCard";
import { Button } from "../../primitives/Button";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type { CardDTO } from "../../types/card";
import type { RankedCardDTO } from "../../types/collections";
import "./popular-rank-list.css";

type PopularRankListProps = {
  stories: RankedCardDTO[];
  popularUrl: string;
  isWantToRead?: (id: number) => boolean;
  onToggleWantToRead?: (story: CardDTO) => void;
  isBookmarkBusy?: (id: number) => boolean;
};

export function PopularRankList({
  stories,
  popularUrl,
  isWantToRead,
  onToggleWantToRead,
  isBookmarkBusy,
}: PopularRankListProps) {
  const phone = usePhone();
  if (phone) {
    const phoneStories = stories.filter((story) => story.id > 0 && !story.is_dummy).slice(0, 8);
    return (
      <PhoneRail label="Popular" seeAllHref={popularUrl} seeAllLabel="View all">
        {phoneStories.map((story) => (
          <StoryCard
            key={story.id}
            story={story}
            density="compact"
            layout="rail"
            wantToRead={isWantToRead?.(story.id) ?? false}
            onToggleWantToRead={onToggleWantToRead}
            bookmarkBusy={isBookmarkBusy?.(story.id) ?? false}
          />
        ))}
      </PhoneRail>
    );
  }

  return (
    <section
      data-hw-section="collections.popular"
      className="hw-popular-rank-list"
      aria-labelledby="hw-popular-rank-heading"
    >
      <Surface tone="hearth" embers="hearth" className="hw-popular-rank-list__surface">
        <div className="hw-popular-rank-list__head">
          <Text variant="title" as="h2" id="hw-popular-rank-heading" className="hw-popular-rank-list__title">
            Popular
          </Text>
          <Button variant="link" href={popularUrl}>
            View all
          </Button>
        </div>
        {stories.length ? (
          <div className="hw-popular-rank-list__scroll" role="list">
            {stories.map((story) => (
              <div key={`${story.rank}-${story.id}`} className="hw-popular-rank-list__row" role="listitem">
                <RankListRow
                  story={story}
                  wantToRead={isWantToRead?.(story.id) ?? false}
                  onToggleWantToRead={onToggleWantToRead}
                  bookmarkBusy={isBookmarkBusy?.(story.id) ?? false}
                />
              </div>
            ))}
          </div>
        ) : (
          <Text variant="body" as="p" className="hw-popular-rank-list__empty">
            Popular ranks will appear once the collections snapshot has enough stories.
          </Text>
        )}
      </Surface>
    </section>
  );
}
