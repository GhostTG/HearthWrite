import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect } from "storybook/test";
import { StoryManagerApp } from "./StoryManagerApp";
import { MOCK_STORY_MANAGER, MOCK_STORY_MANAGER_EMPTY } from "../../mocks/storyManager";

const boot = {
  ajaxUrl: "/wp-admin/admin-ajax.php",
  nonce: "storybook",
  storyManagerNonce: "storybook",
  storyNonce: "storybook",
  storyId: 1,
  shell: "embedded" as const,
  focusEnabled: true,
  focusUrl: "/studio/write/?story_id=1",
  manageUrl: "/studio/?hw_dashboard=manage&story_id=1",
};

const meta = {
  title: "Sections/Story Manager",
  component: StoryManagerApp,
} satisfies Meta<typeof StoryManagerApp>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Planning: Story = {
  args: {
    boot: { ...boot, focusEnabled: false },
    initial: {
      ...MOCK_STORY_MANAGER,
      index_categories: [{ id: "cast", name: "Main cast", feature_type: "character", items: [1] }],
    },
  },
  play: async ({ canvas, userEvent }) => {
    const originalUrl = window.location.href;
    try {
      await expect(canvas.getByRole("button", { name: "Collapse Volume I" })).toBeVisible();
      await expect(canvas.getByRole("button", { name: "Collapse The Gate" })).toBeVisible();
      await userEvent.click(canvas.getByRole("button", { name: "Pieces" }));
      await userEvent.selectOptions(await canvas.findByRole("combobox", { name: "Piece type" }), "index:cast");
      await expect(canvas.getByRole("region", { name: "Main cast" })).toHaveTextContent("Mara");
      await expect(canvas.queryByRole("region", { name: "Chapters" })).not.toBeInTheDocument();
    } finally {
      window.history.replaceState(window.history.state, "", originalUrl);
    }
  },
};

export const EmptyManuscript: Story = {
  args: { boot, initial: MOCK_STORY_MANAGER_EMPTY },
  play: async ({ canvas, userEvent }) => {
    await userEvent.click(canvas.getByRole("button", { name: "Add volume" }));
    await expect(canvas.getByRole("textbox", { name: "Volume title" })).toBeVisible();
  },
};

export const FocusShell: Story = {
  args: {
    boot: { ...boot, shell: "focus", manageUrl: "" },
    initial: MOCK_STORY_MANAGER,
  },
};
