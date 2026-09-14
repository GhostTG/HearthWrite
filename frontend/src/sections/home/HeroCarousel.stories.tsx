import type { Meta, StoryObj } from "@storybook/react-vite";
import { HeroCarousel } from "./HeroCarousel";

const meta = {
  title: "Sections/Home/HeroCarousel",
  component: HeroCarousel,
} satisfies Meta<typeof HeroCarousel>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Cinematic: Story = {};
