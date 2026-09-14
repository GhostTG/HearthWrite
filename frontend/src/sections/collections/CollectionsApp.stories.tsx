import type { Meta, StoryObj } from "@storybook/react-vite";
import { CollectionsApp } from "./CollectionsApp";
import { MOCK_COLLECTIONS } from "../../mocks/collections";

const meta = {
  title: "Sections/Collections",
  component: CollectionsApp,
} satisfies Meta<typeof CollectionsApp>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Assembled: Story = {
  args: { payload: MOCK_COLLECTIONS },
};

export const EmptyWantToRead: Story = {
  args: {
    payload: {
      ...MOCK_COLLECTIONS,
      want_to_read: [],
    },
  },
};
