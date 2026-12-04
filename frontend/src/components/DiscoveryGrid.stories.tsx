import type { Meta, StoryObj } from "@storybook/react-vite";
import { DiscoveryGrid } from "../primitives/DiscoveryGrid";
import { Stage } from "../primitives/Stage";
import { PromoCard, type PromoCardDTO } from "./PromoCard";
import { StoryCard } from "./StoryCard";
import { insertPromoSlots } from "../lib/insertPromoSlots";
import { MOCK_HOME } from "../mocks/home";
import { HW_VIEWPORT_PRESETS } from "../tokens/breakpoints";

const promos: PromoCardDTO[] = [
  {
    id: "promo-arena",
    title: "This week’s Weekly Prompt",
    url: "/writing-arena/",
    excerpt: "A warm prompt, a shared hearth, and a chance to be discovered.",
    variant: "arena",
    ctaLabel: "Open Weekly Prompts",
  },
  {
    id: "promo-feature",
    title: "Quest Board is live",
    url: "/quest-board/",
    excerpt: "Answer callings, earn XP, and keep the ember burning.",
    variant: "feature",
    ctaLabel: "Open board",
  },
];

const stories = [
  ...MOCK_HOME.trending,
  ...MOCK_HOME.hidden_gems,
  ...MOCK_HOME.featured_stories,
].slice(0, 12);

const mixed = insertPromoSlots(stories, promos, { every: 4, offset: 2, max: 2, section: "explore" });

function DiscoveryDemo() {
  return (
    <Stage density="wide" adAware pad>
      <DiscoveryGrid aria-label="Sample discovery">
        {mixed.map((entry) =>
          entry.kind === "promo" ? (
            <div key={`promo-${entry.item.id}`} className="hw-promo-card-slot" role="listitem">
              <PromoCard promo={entry.item} />
            </div>
          ) : (
            <StoryCard key={entry.item.id} story={entry.item} layout="grid" />
          ),
        )}
      </DiscoveryGrid>
    </Stage>
  );
}

const meta = {
  title: "Layout/DiscoveryGrid",
  component: DiscoveryDemo,
  parameters: {
    layout: "fullscreen",
  },
} satisfies Meta<typeof DiscoveryDemo>;

export default meta;
type Story = StoryObj<typeof meta>;

export const FluidDesktop: Story = {};

export const At1024: Story = {
  parameters: { viewport: { width: 1024, height: 768 } },
};

export const At1440: Story = {
  parameters: { viewport: { width: HW_VIEWPORT_PRESETS[3].width, height: HW_VIEWPORT_PRESETS[3].height } },
};

export const At1920: Story = {
  parameters: { viewport: { width: 1920, height: 1080 } },
};

export const At2560: Story = {
  parameters: { viewport: { width: 2560, height: 1440 } },
};

