import type { ReactNode } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect } from "storybook/test";
import { Button } from "../primitives/Button";
import { Skeleton } from "../primitives/Skeleton";
import type { RoomMarkName } from "./types";
import { Vessel } from "./Vessel";

const MARKS: RoomMarkName[] = ["vessel", "lamp", "shelf", "door", "hearth", "desk"];

const meta = {
  title: "Visual/Empty states",
  parameters: {
    a11y: { test: "error" },
  },
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

function Frame({ children }: { children: ReactNode }) {
  return (
    <div
      data-hw-room-root=""
      className="hw-room-root"
      style={{
        padding: "1.5rem",
        background: "var(--hw-pg-bg, var(--hw-bg))",
        color: "var(--hw-pg-text, var(--hw-text))",
        maxWidth: "36rem",
      }}
    >
      {children}
    </div>
  );
}

export const Empty: Story = {
  globals: { room: "on", theme: "ember", scheme: "light" },
  render: () => (
    <Frame>
      <Vessel mark="shelf" label="Nothing on this shelf yet.">
        <Button variant="secondary">Browse stories</Button>
      </Vessel>
    </Frame>
  ),
  play: async ({ canvasElement }) => {
    const copy = canvasElement.querySelectorAll(".hw-vessel__copy");
    await expect(copy.length).toBe(1);
    await expect(copy[0]?.textContent).toBe("Nothing on this shelf yet.");
    await expect(canvasElement.querySelectorAll(".hw-vessel .hw-btn").length).toBe(1);
    const mark = canvasElement.querySelector(".hw-room-mark");
    await expect(mark?.getAttribute("aria-hidden")).toBe("true");
    await expect(mark?.getAttribute("width")).toBe("64");
    await expect(mark?.getAttribute("height")).toBe("64");
    await expect(mark?.innerHTML.toLowerCase().includes("book")).toBe(false);
    const box = mark?.getBoundingClientRect();
    await expect(box && box.width <= 64 && box.height <= 64).toBe(true);
  },
};

export const ErrorState: Story = {
  globals: { room: "on", theme: "ember", scheme: "dark" },
  render: () => (
    <Frame>
      <Vessel tone="error" mark="lamp" label="This shelf could not be loaded.">
        <Button variant="secondary">Try again</Button>
      </Vessel>
    </Frame>
  ),
  play: async ({ canvasElement }) => {
    const alert = canvasElement.querySelector('[role="alert"]');
    await expect(alert).toBeTruthy();
    await expect(alert?.textContent).toContain("This shelf could not be loaded.");
    await expect(canvasElement.querySelectorAll(".hw-vessel .hw-btn").length).toBe(1);
  },
};

export const Loading: Story = {
  globals: { room: "on", theme: "ember", scheme: "light" },
  render: () => (
    <Frame>
      <Skeleton block lines={3} />
    </Frame>
  ),
  play: async ({ canvasElement }) => {
    const root = document.documentElement;
    const line = canvasElement.querySelector(".hw-room-skeleton__line");
    await expect(line).toBeTruthy();
    await expect(canvasElement.querySelector(".hw-room-skeleton")?.getAttribute("aria-busy")).toBe("true");
    await expect(canvasElement.querySelector(".hw-room-skeleton__label")?.textContent).toBe("Loading");
    try {
      root.removeAttribute("data-hw-fx");
      await expect(getComputedStyle(line as Element).animationName).toBe("hw-room-skeleton-sheen");
      root.setAttribute("data-hw-fx", "off");
      await expect(getComputedStyle(line as Element).animationName).toBe("none");
    } finally {
      root.removeAttribute("data-hw-fx");
    }
  },
};

export const Marks: Story = {
  globals: { room: "on", theme: "midnight", scheme: "dark" },
  render: () => (
    <Frame>
      <div style={{ display: "flex", flexWrap: "wrap", gap: "1rem" }}>
        {MARKS.map((name) => (
          <Vessel key={name} mark={name} label={name} />
        ))}
      </div>
    </Frame>
  ),
  play: async ({ canvasElement }) => {
    const marks = canvasElement.querySelectorAll(".hw-room-mark");
    await expect(marks.length).toBe(MARKS.length);
    for (const mark of marks) {
      await expect(mark.getAttribute("aria-hidden")).toBe("true");
      await expect(mark.getAttribute("width")).toBe("64");
      await expect(mark.getAttribute("height")).toBe("64");
      await expect(mark.querySelector("text")).toBeNull();
      const box = mark.getBoundingClientRect();
      await expect(box.width).toBeLessThanOrEqual(64);
      await expect(box.height).toBeLessThanOrEqual(64);
    }
  },
};

function lookStory(theme: string, scheme: string): Story {
  return {
    globals: { room: "on", theme, scheme },
    render: () => (
      <Frame>
        <Vessel mark="vessel" label="The shelf is clear.">
          <Button>Follow a story</Button>
        </Vessel>
      </Frame>
    ),
  };
}

export const EmberDay: Story = lookStory("ember", "light");
export const EmberDark: Story = lookStory("ember", "dark");
export const Cinder: Story = lookStory("cinder", "dark");
export const Parchment: Story = lookStory("parchment", "dark");

export const FlagOff: Story = {
  globals: { room: "off", theme: "ember", scheme: "light" },
  parameters: { a11y: { test: "off" } },
  render: () => (
    <Vessel motif="orbit" label="Pick up a serial and it will wait on this shelf." />
  ),
  play: async ({ canvasElement }) => {
    await expect(canvasElement.querySelector(".hw-room-mark")).toBeNull();
    await expect(canvasElement.querySelector("[data-hw-partial]")).toBeNull();
    await expect(canvasElement.querySelector(".hw-vessel__motif")).toBeTruthy();
    await expect(canvasElement.querySelector(".hw-vessel")?.className.includes("hw-vessel--marked")).toBe(
      false,
    );
  },
};
