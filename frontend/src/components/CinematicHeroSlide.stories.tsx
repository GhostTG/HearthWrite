import type { Meta, StoryObj } from "@storybook/react-vite";
import { CinematicHeroSlide } from "./CinematicHeroSlide";
import { getCinematicHeroSlides } from "../sections/home/cinematic-slides";

const slides = getCinematicHeroSlides();
const meta = {
  title: "Components/CinematicHeroSlide",
  component: CinematicHeroSlide,
} satisfies Meta<typeof CinematicHeroSlide>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Welcome: Story = {
  args: { slide: slides[0], active: true },
};

export const Arena: Story = {
  args: { slide: slides[1], active: true },
};
