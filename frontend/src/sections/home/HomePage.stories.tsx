import type { Meta, StoryObj } from "@storybook/react-vite";
import { HomeApp } from "./HomeApp";
import { MOCK_HOME } from "../../mocks/home";

const meta = {
  title: "Sections/Home",
  component: HomeApp,
} satisfies Meta<typeof HomeApp>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Assembled: Story = {
  args: { payload: MOCK_HOME },
};
