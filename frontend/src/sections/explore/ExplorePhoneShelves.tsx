import type { ReactNode } from "react";
import { PhoneRail } from "../../phone";
import { StoryCard } from "../../components/StoryCard";
import { Button } from "../../primitives/Button";
import { Text } from "../../primitives/Text";
import type { ExploreItem, ExploreLane } from "../../types/explore";
import { isRealExploreItem } from "./exploreLanes";
import "./explore-phone-shelves.css";

export type ExplorePhoneShelf = {
  lane: ExploreLane;
  items: ExploreItem[];
  loading: boolean;
  error: boolean;
};

type ExplorePhoneShelvesProps = {
  shelves: ExplorePhoneShelf[];
  onSeeAll?: (lane: ExploreLane) => void;
  onReset?: () => void;
};

function ShelfChrome({ label, children }: { label: string; children: ReactNode }) {
  return (
    <section className="hw-phone-rail hw-explore-phone-shelves__block" aria-label={label}>
      <div className="hw-phone-rail__head">
        <h2 className="hw-phone-rail__label">{label}</h2>
      </div>
      {children}
    </section>
  );
}

export function ExplorePhoneShelves({ shelves, onSeeAll, onReset }: ExplorePhoneShelvesProps) {
  return (
    <div className="hw-explore-phone-shelves" data-hw-section="explore.shelves">
      {shelves.map((shelf) => {
        const label = shelf.lane.label || shelf.lane.sort;
        const stories = shelf.items.filter(isRealExploreItem);
        if (shelf.loading) {
          return (
            <ShelfChrome key={shelf.lane.sort} label={label}>
              <Text variant="meta" as="p" className="hw-explore-phone-shelves__status">
                Loading stories…
              </Text>
            </ShelfChrome>
          );
        }
        if (shelf.error || stories.length === 0) {
          return (
            <ShelfChrome key={shelf.lane.sort} label={label}>
              <div className="hw-explore-phone-shelves__empty">
                <Text variant="body" as="p">
                  {shelf.error
                    ? `Couldn’t load ${label}.`
                    : `No stories in ${label} yet`}
                </Text>
                {onReset ? (
                  <Button variant="ghost" onClick={onReset}>
                    Reset
                  </Button>
                ) : null}
              </div>
            </ShelfChrome>
          );
        }
        return (
          <PhoneRail
            key={shelf.lane.sort}
            label={label}
            seeAllLabel="See all"
            onSeeAll={onSeeAll ? () => onSeeAll(shelf.lane) : undefined}
          >
            {stories.map((item) => (
              <StoryCard
                key={`${shelf.lane.sort}-${item.id}`}
                story={item.card}
                density="compact"
                layout="rail"
              />
            ))}
          </PhoneRail>
        );
      })}
    </div>
  );
}
