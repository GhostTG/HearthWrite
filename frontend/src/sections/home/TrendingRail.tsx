import { Rail } from "../../components/Rail";
import { StoryCard } from "../../components/StoryCard";
import type { CardDTO } from "../../types/card";

type TrendingRailProps = {
  stories: CardDTO[];
};

export function TrendingRail({ stories }: TrendingRailProps) {
  if (!stories.length) return null;
  return (
    <div data-hw-section="home.trending">
      <Rail title="What’s catching" kicker="This week in the room">
        {stories.map((story, i) => (
          <StoryCard key={story.id} story={story} density="ranked" rank={i + 1} />
        ))}
      </Rail>
    </div>
  );
}
