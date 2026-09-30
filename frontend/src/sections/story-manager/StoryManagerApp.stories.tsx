import type { Meta, StoryObj } from "@storybook/react-vite";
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
  args: { boot, initial: MOCK_STORY_MANAGER },
};

export const EmptyManuscript: Story = {
  args: { boot, initial: MOCK_STORY_MANAGER_EMPTY },
};

export const FocusShell: Story = {
  args: {
    boot: { ...boot, shell: "focus" },
    initial: MOCK_STORY_MANAGER,
  },
};
