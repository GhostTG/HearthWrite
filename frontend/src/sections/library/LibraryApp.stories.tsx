import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect, waitFor } from "storybook/test";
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

export const PhoneTabs: Story = {
  args: { payload: MOCK_LIBRARY, forcePhone: true },
  decorators: [(Story) => <div style={{ width: 360 }}><Story /></div>],
  play: async ({ canvas, canvasElement, userEvent }) => {
    const scroller = canvasElement.querySelector<HTMLElement>(".hw-library-app__phone-tabs");
    const next = canvas.getByRole("button", { name: "Scroll to more library lists" });
    await waitFor(() => expect(next).toBeEnabled());
    await userEvent.click(next);
    await waitFor(() => expect(scroller?.scrollLeft).toBeGreaterThan(0));
  },
};