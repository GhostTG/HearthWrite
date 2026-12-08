import type { Meta, StoryObj } from "@storybook/react-vite";
import { useLayoutEffect, type ReactNode } from "react";
import { expect, userEvent, within } from "storybook/test";
import "../../../../wp-content/themes/kadence-child/CSS/tokens/hw-buttons.css";
import "../../../../wp-content/themes/kadence-child/CSS/tokens/hw-scale.css";
import "./desk-kit.css";
import { MapDesk, TimelineDesk, WriteDesk } from "./DeskFrames";

function ThemeFrame({ theme, children }: { theme: "dark" | "light"; children: ReactNode }) {
  if (typeof document !== "undefined") {
    const root = document.documentElement;
    root.setAttribute("data-theme", theme);
    root.setAttribute("data-hw-scheme", theme);
  }
  useLayoutEffect(() => {
    const root = document.documentElement;
    root.setAttribute("data-theme", theme);
    root.setAttribute("data-hw-scheme", theme);
  }, [theme]);
  return (
    <div>
      <div data-shot="write">
        <WriteDesk />
      </div>
      <div data-shot="map">
        <MapDesk />
      </div>
      <div data-shot="timeline">
        <TimelineDesk />
      </div>
      {children}
    </div>
  );
}

const meta = {
  title: "Shared/Desk kit",
  parameters: { layout: "fullscreen" },
} satisfies Meta;

export default meta;

type Story = StoryObj;

export const Dark: Story = {
  globals: { scheme: "dark", theme: "ember" },
  render: () => <ThemeFrame theme="dark">{null}</ThemeFrame>,
};

export const Interactions: Story = {
  globals: { scheme: "dark", theme: "ember" },
  render: () => <ThemeFrame theme="dark">{null}</ThemeFrame>,
  play: async ({ canvasElement }) => {
    const canvas = within(canvasElement);
    await expect(canvas.queryByText(/ctrl|⌘|\besc\b/i)).toBeNull();
    const hide = canvas.getAllByRole("button", { name: "Hide Rail" })[0];
    if (!hide) throw new Error("missing rail control");
    await userEvent.click(hide);
    await expect(canvas.getAllByRole("button", { name: "Show Rail" }).length).toBeGreaterThan(0);
    const search = canvas.getAllByRole("combobox", { name: "Search" })[0];
    if (!search) throw new Error("missing search");
    await userEvent.click(search);
    await userEvent.type(search, "chapter");
    await userEvent.keyboard("{ArrowDown}{Escape}");
    const surface = canvas.getAllByRole("region", { name: "Map" })[0];
    surface?.focus();
    await userEvent.keyboard("{ArrowRight}{ArrowDown}");
  },
};

export const Light: Story = {
  globals: { scheme: "light", theme: "ember" },
  render: () => <ThemeFrame theme="light">{null}</ThemeFrame>,
};
