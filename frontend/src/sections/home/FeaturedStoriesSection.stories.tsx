import type { Meta, StoryObj } from "@storybook/react-vite";
import { FeaturedStoriesSection } from "./FeaturedStoriesSection";
import { MOCK_HOME } from "../../mocks/home";

const meta = {
  title: "Sections/Home/FeaturedStories",
  component: FeaturedStoriesSection,
} satisfies Meta<typeof FeaturedStoriesSection>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {
  args: { stories: MOCK_HOME.featured_stories },
};
