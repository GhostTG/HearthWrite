import type { Meta, StoryObj } from "@storybook/react-vite";
import { LibraryApp } from "./LibraryApp";
import { MOCK_LIBRARY, MOCK_LIBRARY_EMPTY } from "../../mocks/library";

const meta = {
  title: "Sections/Library",
  component: LibraryApp,
} satisfies Meta<typeof LibraryApp>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Assembled: Story = {
  args: { payload: MOCK_LIBRARY },
};

export const Empty: Story = {
  args: { payload: MOCK_LIBRARY_EMPTY },
};

export const PhoneReading: Story = {
  args: { payload: MOCK_LIBRARY, forcePhone: true },
  parameters: {
    viewport: { defaultViewport: "mobile1" },
  },
};