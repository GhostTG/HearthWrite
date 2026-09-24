import type { Meta, StoryObj } from "@storybook/react-vite";
import { StoryCard } from "./StoryCard";
import { MOCK_HOME } from "../mocks/home";
import { Cluster } from "../primitives/Cluster";
import { DiscoveryGrid } from "../primitives/DiscoveryGrid";
import { Stage } from "../primitives/Stage";

const meta = {
  title: "Components/StoryCard",
  component: StoryCard,
  parameters: {
    a11y: { test: "error" },
  },
} satisfies Meta<typeof StoryCard>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {
  args: { story: MOCK_HOME.trending[0] },
};

export const Ranked: Story = {
  args: { story: MOCK_HOME.trending[0], density: "ranked", rank: 1 },
  render: () => (
    <Cluster>
      {MOCK_HOME.trending.map((story, i) => (
        <StoryCard key={story.id} story={story} density="ranked" rank={i + 1} />
      ))}
    </Cluster>
  ),
};

export const GridLayout: Story = {
  args: { story: MOCK_HOME.trending[0], layout: "grid" },
  render: () => (
    <Stage density="wide" pad>
      <DiscoveryGrid>
        {[...MOCK_HOME.trending, ...MOCK_HOME.featured_stories].map((story) => (
          <StoryCard key={story.id} story={story} layout="grid" />
        ))}
      </DiscoveryGrid>
    </Stage>
  ),
};

