import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect } from "storybook/test";
import { RoomDefs, useHwRoomFlag } from "./RoomDefs";
import "../../tokens/room.css";
import "../../../../wp-content/themes/kadence-child/assets/room/dist/room-tokens.css";
import paperNote from "../../../../wp-content/themes/kadence-child/assets/room/dist/partials/paper-note.svg?raw";
import paperTicket from "../../../../wp-content/themes/kadence-child/assets/room/dist/partials/paper-ticket.svg?raw";
import paperTag from "../../../../wp-content/themes/kadence-child/assets/room/dist/partials/paper-tag.svg?raw";

const meta = {
  title: "Visual/Room defs",
  tags: ["room"],
  parameters: { layout: "padded" },
} satisfies Meta;

export default meta;

type Story = StoryObj;

const PAPERS = [
  { name: "Note", svg: paperNote },
  { name: "Ticket", svg: paperTicket },
  { name: "Tag", svg: paperTag },
] as const;

function Specimen() {
  const on = useHwRoomFlag();
  if (!on) {
    return (
      <p style={{ font: "1rem/1.5 var(--hw-font-body, serif)", margin: "1.5rem" }}>
        Room off. The defs sprite stays out of the page.
      </p>
    );
  }
  return (
    <div
      data-hw-room-root=""
      className="hw-room-root"
      style={{
        background: "var(--hw-pg-bg)",
        color: "var(--hw-pg-text)",
        padding: "1.5rem",
        display: "flex",
        flexWrap: "wrap",
        gap: "1.5rem",
        alignItems: "flex-start",
      }}
    >
      <RoomDefs />
      <div style={{ flex: "1 1 16rem", maxWidth: "36rem" }}>
        <h2 style={{ font: "600 1.75rem/1.2 var(--hw-pg-font-display, serif)", margin: "0 0 .5rem" }}>
          Paper objects
        </h2>
        <p style={{ font: "1rem/1.5 var(--hw-pg-font-body, serif)", margin: 0 }}>
          The note, ticket and tag are shapes. Their words stay in HTML, beside the drawing.
        </p>
      </div>
      {PAPERS.map((paper) => (
        <figure key={paper.name} style={{ margin: 0 }}>
          <span dangerouslySetInnerHTML={{ __html: paper.svg }} />
          <figcaption style={{ font: "600 .75rem/1.4 var(--hw-pg-font-ui, sans-serif)", marginTop: ".5rem" }}>
            {paper.name}
          </figcaption>
        </figure>
      ))}
    </div>
  );
}

export const TwoPartials: Story = {
  globals: { room: "on", theme: "ember", scheme: "light", time: "day" },
  render: () => <Specimen />,
  play: async ({ canvasElement }) => {
    const defs = canvasElement.querySelectorAll("svg[data-hw-defs]");
    await expect(defs.length).toBe(1);
    await expect(canvasElement.querySelectorAll("svg[data-hw-partial]").length).toBe(3);
  },
};

export const FlagOff: Story = {
  globals: { room: "off", theme: "ember", scheme: "light", time: "day" },
  render: () => <Specimen />,
  play: async ({ canvasElement }) => {
    await expect(canvasElement.querySelectorAll("svg[data-hw-defs]").length).toBe(0);
    await expect(canvasElement.querySelectorAll("svg[data-hw-partial]").length).toBe(0);
  },
};
