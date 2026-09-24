import type { Meta, StoryObj } from "@storybook/react-vite";
import { ExploreApp } from "./ExploreApp";
import type { WpExploreBootstrap } from "../../islands/explore/bootstrap";

const boot: WpExploreBootstrap = {
  restStories: "/wp-json/hw/v1/explore/stories",
  restFilters: "/wp-json/hw/v1/explore/filters",
  restUrl: "/wp-json/",
  ajaxUrl: "/wp-admin/admin-ajax.php",
  nonce: "",
  defaultSort: "momentum",
  loggedIn: 0,
};

const meta = {
  title: "Sections/Explore/ExploreApp",
  component: ExploreApp,
  parameters: {
    layout: "fullscreen",
  },
} satisfies Meta<typeof ExploreApp>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {
  args: { boot },
};
