import type { CSSProperties } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect, within } from "storybook/test";
import { BookSpine } from "./BookSpine";
import { ShelfScene } from "./ShelfScene";
import { deriveBookPresentation, layoutSpineOffsets } from "./deriveBookPresentation";
import type { BookMaterial } from "./types";
import "../../../wp-content/themes/kadence-child/assets/room/dist/room-tokens.css";

const MATERIALS: BookMaterial[] = ["cloth", "hardback", "paperback", "vintage", "minimal"];

const DYES = [
  "var(--hw-genre-fantasy)",
  "var(--hw-genre-romance)",
  "var(--hw-genre-mystery)",
  "var(--hw-genre-scifi)",
  "var(--hw-genre-horror)",
];

const SAMPLE_TITLES = [
  "Emberwake",
  "The Quiet Cartography of Rain",
  "Salt & Cinders",
  "Night Ledger",
  "A Study in Soft Light",
  "Harbor of Thorns",
  "Paper Moons",
  "The Last Hearth",
];

const meta: Meta<typeof BookSpine> = {
  title: "Visual/BookSpine",
  component: BookSpine,
  parameters: { layout: "padded" },
};

export default meta;
type Story = StoryObj<typeof BookSpine>;

export const MaterialGallery: Story = {
  render: () => (
    <div
      style={
        {
          display: "flex",
          alignItems: "flex-end",
          gap: "1.25rem",
          padding: "2rem 1rem 1rem",
          minHeight: 360,
          background: "var(--hw-bg)",
        } as CSSProperties
      }
    >
      {MATERIALS.map((material, i) => {
        const presentation = deriveBookPresentation(
          {
            id: 1000 + i * 17,
            title: SAMPLE_TITLES[i] ?? "Untitled",
            dye: DYES[i % DYES.length] ?? "var(--hw-genre-default)",
          },
          { material },
        );
        return (
          <div key={material} style={{ position: "relative", width: presentation.widthPx + 16, height: 340 }}>
            <BookSpine
              title={SAMPLE_TITLES[i] ?? material}
              presentation={presentation}
              className="hw-book-spine--demo"
              onClick={() => undefined}
            />
            <p
              style={{
                margin: "0.75rem 0 0",
                textAlign: "center",
                fontFamily: "var(--hw-font-ui)",
                fontSize: "0.7rem",
                color: "var(--hw-muted)",
                textTransform: "uppercase",
                letterSpacing: "0.08em",
              }}
            >
              {material}
            </p>
          </div>
        );
      })}
    </div>
  ),
};

export const ShelfComposition: Story = {
  render: () => {
    const items = SAMPLE_TITLES.map((title, i) => {
      const presentation = deriveBookPresentation({
        id: 200 + i * 31,
        title,
        dye: DYES[i % DYES.length] ?? "var(--hw-genre-default)",
      });
      return { title, presentation };
    });
    const { lefts, trackWidth } = layoutSpineOffsets(
      items.map((i) => i.presentation),
      8,
      12,
    );

    return (
      <div style={{ padding: "1.5rem", background: "var(--hw-bg)" }}>
        <ShelfScene trackWidth={trackWidth} aria-label="Sample shelf">
          {items.map((item, i) => (
            <BookSpine
              key={item.title}
              title={item.title}
              presentation={item.presentation}
              role="listitem"
              style={{ left: lefts[i] }}
              onClick={() => undefined}
            />
          ))}
        </ShelfScene>
      </div>
    );
  },
};

function spineDye(spine: HTMLElement): string {
  const body = spine.querySelector(".hw-book-spine__body");
  return body ? getComputedStyle(body).backgroundColor : "";
}

function SpineRow({ title }: { title: string }) {
  const presentation = deriveBookPresentation({
    id: 13,
    title,
    dye: "var(--hw-genre-fantasy)",
  });
  return (
    <div style={{ position: "relative", width: presentation.widthPx + 24, height: 360 }}>
      <BookSpine title={title} presentation={presentation} className="hw-book-spine--demo" />
    </div>
  );
}

export const RoomSpineRecolour: Story = {
  tags: ["room"],
  globals: { room: "on", theme: "cinder", scheme: "dark", time: "night" },
  render: () => (
    <div style={{ padding: "2rem", background: "var(--hw-pg-bg, var(--hw-bg))" }}>
      <SpineRow title="Salt and Cinders" />
    </div>
  ),
  play: async ({ canvasElement }) => {
    const canvas = within(canvasElement);
    const spine = canvas.getByRole("button", { name: "Salt and Cinders" });
    const slot = spine.getAttribute("data-hw-spine");
    expect(slot).toMatch(/^(?:[0-9]|1[01])$/);
    const root = document.documentElement;
    const token = getComputedStyle(root).getPropertyValue(`--hw-spine-${slot}`).trim();
    expect(token).not.toBe("");
    const cinder = spineDye(spine);
    expect(cinder).not.toBe("");
    expect(cinder).not.toBe("rgba(0, 0, 0, 0)");
    root.setAttribute("data-hw-theme", "ember");
    const ember = spineDye(spine);
    root.setAttribute("data-hw-theme", "cinder");
    expect(ember).not.toBe(cinder);
    root.setAttribute("data-hw-time", "day");
    const dayToken = getComputedStyle(root).getPropertyValue(`--hw-spine-${slot}`).trim();
    root.setAttribute("data-hw-time", "night");
    expect(dayToken).not.toBe("");
  },
};

export const FlagOffSpine: Story = {
  globals: { room: "off", theme: "ember", scheme: "light" },
  render: () => (
    <div style={{ padding: "2rem", background: "var(--hw-bg)" }}>
      <SpineRow title="Salt and Cinders" />
    </div>
  ),
  play: async ({ canvasElement }) => {
    const canvas = within(canvasElement);
    const spine = canvas.getByRole("button", { name: "Salt and Cinders" });
    const lift = spine.querySelector(".hw-book-spine__lift");
    expect(lift).toBeTruthy();
    const dye = getComputedStyle(lift as HTMLElement).getPropertyValue("--hw-book-dye");
    expect(dye.includes("--hw-spine-")).toBe(false);
    expect(document.documentElement.getAttribute("data-hw-room")).not.toBe("1");
  },
};
