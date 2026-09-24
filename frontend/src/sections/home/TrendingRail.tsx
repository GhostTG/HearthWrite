import { Rail } from "../../components/Rail";
import { StoryCard } from "../../components/StoryCard";
import type { CardDTO } from "../../types/card";

type TrendingRailProps = {
  stories: CardDTO[];
};

export function TrendingRail({ stories }: TrendingRailProps) {
  if (!stories.length) return null;
  return (
    <section data-hw-section="home.trending" className="hw-home-trending" aria-label="Trending">
      <Rail title="Trending now" kicker="This week">
        {stories.map((story, i) => (
          <StoryCard key={story.id} story={story} density="ranked" rank={i + 1} layout="rail" />
        ))}
      </Rail>
    </section>
  );
}
