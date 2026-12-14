import type { CSSProperties } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect, within } from "storybook/test";
import { BookSpine } from "./BookSpine";
import { ShelfScene } from "./ShelfScene";
import { deriveBookPresentation, layoutSpineOffsets } from "./deriveBookPresentation";
import type { BookMaterial } from "./types";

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

export const SpineDye: Story = {
  globals: { theme: "ember", scheme: "light" },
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
  },
};
