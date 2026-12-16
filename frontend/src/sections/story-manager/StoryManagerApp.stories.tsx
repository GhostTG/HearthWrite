import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect, fn } from "storybook/test";
import { StoryManagerApp } from "./StoryManagerApp";
import { MOCK_STORY_MANAGER, MOCK_STORY_MANAGER_EMPTY } from "../../mocks/storyManager";
import { TimelineBoard } from "./views/TimelineBoard";
import { markerFromEntity } from "./views/storyMapMarkers";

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
      notes: MOCK_STORY_MANAGER.notes.map((note) => ({ ...note, body: "<p><strong>A sealed gate</strong></p>" })),
    },
  },
  play: async ({ canvas, userEvent }) => {
    const originalUrl = window.location.href;
    try {
      await expect(canvas.getByRole("button", { name: "Collapse Volume I" })).toBeVisible();
      await expect(canvas.getByRole("button", { name: "Collapse The Gate" })).toBeVisible();
      await userEvent.click(canvas.getByRole("button", { name: "Pieces" }));
      await userEvent.click(await canvas.findByRole("button", { name: "Main cast · 1" }));
      await expect(canvas.getByRole("region", { name: "Main cast" })).toHaveTextContent("Mara");
      await expect(canvas.queryByRole("region", { name: "Chapters" })).not.toBeInTheDocument();
      await userEvent.click(canvas.getByRole("region", { name: "Main cast" }).querySelector("button")!);
      const mentionsToggle = await canvas.findByRole("button", { name: /Mentions: 1 mention/i });
      await expect(mentionsToggle).toBeVisible();
      await userEvent.click(mentionsToggle);
      await expect(canvas.getByRole("button", { name: /Ash on the stones/i })).toBeVisible();
      await expect(canvas.getAllByRole("textbox", { name: /^Name$/ })).toHaveLength(1);
      await userEvent.click(canvas.getByRole("button", { name: "Notes · 1" }));
      await userEvent.click(canvas.getByRole("button", { name: /Gate revelation/ }));
      await expect(await canvas.findByRole("textbox", { name: "Note body" })).toHaveTextContent("A sealed gate");
      await expect(canvas.getByRole("textbox", { name: "Note body" })).not.toHaveTextContent("<strong>");
      await userEvent.click(canvas.getByRole("button", { name: /^Pin$/ }));
      await expect(canvas.getByRole("region", { name: "Pinned" })).toHaveTextContent("Gate revelation");
      await userEvent.click(canvas.getByRole("button", { name: "Unpin" }));
      await userEvent.click(canvas.getByRole("button", { name: "+ New component" }));
      const modal = await canvas.findByRole("dialog", { name: "New component" });
      await expect(modal).toBeVisible();
      await expect(canvas.getByRole("checkbox", { name: "Open dossier after creating" })).toBeChecked();
      await userEvent.click(canvas.getByRole("button", { name: /^Place$/ }));
      await expect(canvas.getByRole("button", { name: "Create place" })).toBeDisabled();
      await userEvent.click(canvas.getByRole("button", { name: "Cancel" }));
      await userEvent.click(canvas.getByRole("tab", { name: "Timeline" }));
      const plot = await canvas.findByRole("region", { name: "Timeline plot" });
      await expect(plot).toHaveTextContent("Tracks");
      await expect(plot).toHaveTextContent("Main cast");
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

const commitTimeline = fn();
export const StableTimeline: Story = {
  args: { boot, initial: MOCK_STORY_MANAGER },
  render: () => (
    <div className="hw-sm-desk hw-desk">
      <TimelineBoard
        chapters={[]} entities={[]} links={[]}
        categories={Array.from({ length: 20 }, (_, i) => ({
          id: `extra-${i}`, name: `Extra lane ${i + 1}`, feature_type: "note", items: [],
        }))}
        markers={[
          markerFromEntity({ id: 1, name: "Arrival", attrs: { kind: "point", axis_start: "25", lane: "character" } }),
          markerFromEntity({ id: 2, name: "Stay", attrs: { kind: "span", axis_start: "20", axis_end: "45", lane: "character" } }),
          markerFromEntity({ id: 3, name: "Brief stop", attrs: { kind: "span", axis_start: "74", axis_end: "75", lane: "location" } }),
        ]}
        selectedId={3}
        onCommit={commitTimeline}
      />
    </div>
  ),
  play: async ({ canvas, canvasElement, userEvent }) => {
    commitTimeline.mockClear();
    const lanes = [...canvasElement.querySelectorAll<HTMLElement>("[data-lane]")];
    await expect(lanes.slice(0, 3).map((lane) => lane.dataset.lane)).toEqual(["character", "location", "note"]);
    const point = canvas.getByRole("button", { name: "Arrival" });
    const plot = canvas.getByRole("region", { name: "Timeline plot" });
    await expect(canvas.getByText("End", { exact: true })).toBeVisible();
    await expect(canvas.getByText("Start Climax", { exact: true })).toBeVisible();
    const tag = canvas.getByText("End Climax", { exact: true }).getBoundingClientRect();
    const guide = plot.querySelectorAll<HTMLElement>(".hw-sm-tl-guide")[1].getBoundingClientRect();
    await expect(guide.x).toBeCloseTo(tag.left, 0);
    await expect(guide.top).toBeCloseTo(lanes[0].getBoundingClientRect().top, 0);
    const destination = lanes[2].querySelector<HTMLElement>(".hw-sm-tl-track")!;
    const pointBox = point.getBoundingClientRect();
    const destBox = destination.getBoundingClientRect();
    const before = lanes.map((lane) => [lane.getBoundingClientRect().top, lane.getBoundingClientRect().height]);
    const start = { clientX: pointBox.left + 8, clientY: pointBox.top + 8 };
    const end = { clientX: destBox.left + destBox.width / 2, clientY: destBox.top + destBox.height / 2 };
    await userEvent.pointer([{ keys: "[MouseLeft>]", target: point, coords: start }, { target: destination, coords: end }]);
    await expect(lanes.map((lane) => [lane.getBoundingClientRect().top, lane.getBoundingClientRect().height])).toEqual(before);
    await userEvent.pointer({ keys: "[/MouseLeft]", target: destination, coords: end });
    await expect(commitTimeline).toHaveBeenCalledWith(expect.objectContaining({ id: 1, attrs: expect.objectContaining({ lane: "note" }) }));
    commitTimeline.mockClear();
    await userEvent.pointer([{ keys: "[MouseLeft>]", target: point, coords: start }, { target: destination, coords: end }]);
    await userEvent.keyboard("{Escape}");
    await userEvent.pointer({ keys: "[/MouseLeft]", target: destination, coords: end });
    await expect(commitTimeline).not.toHaveBeenCalled();
    const rulerLabel = canvas.getByText("Tracks");
    const rulerTop = rulerLabel.getBoundingClientRect().top;
    plot.scrollTop = 100;
    await expect(plot.scrollTop).toBeGreaterThan(0);
    await expect(rulerLabel.getBoundingClientRect().top).toBeCloseTo(rulerTop, 0);
    const actBand = canvas.getByText("Book", { exact: true });
    const playhead = canvas.getByRole("button", { name: "Playhead Start" });
    await expect(playhead.getBoundingClientRect().top).toBeGreaterThan(actBand.getBoundingClientRect().bottom);
    await userEvent.click(canvas.getByRole("button", { name: /^Places$/, pressed: false }));
    await expect(point).not.toBeInTheDocument();
    await expect(canvas.getByRole("button", { name: "Brief stop" })).toBeVisible();
    await userEvent.click(canvas.getByRole("button", { name: "Zoom in" }));
    await expect(canvas.getByRole("slider", { name: "Timeline viewport" })).toBeEnabled();
  },
};
