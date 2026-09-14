import { Rail } from "../../components/Rail";
import { StoryCard } from "../../components/StoryCard";
import type { CardDTO } from "../../types/card";

type HiddenGemsRailProps = {
  stories: CardDTO[];
};

export function HiddenGemsRail({ stories }: HiddenGemsRailProps) {
  if (!stories.length) return null;
  return (
    <div data-hw-section="home.gems">
      <Rail title="Quiet finds" kicker="Worth the slower look">
        {stories.slice(0, 6).map((story) => (
          <StoryCard key={story.id} story={story} />
        ))}
      </Rail>
    </div>
  );
}
