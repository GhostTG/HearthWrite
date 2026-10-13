import type { ReactNode } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect } from "storybook/test";
import { RoomScene, type RoomSceneRect } from "./RoomScene";
import "../../tokens/room.css";
import "../../../../wp-content/themes/kadence-child/assets/room/dist/room-tokens.css";

const meta = {
  title: "Visual/Room scene",
  tags: ["room"],
  parameters: { layout: "padded" },
} satisfies Meta;

export default meta;

type Story = StoryObj;

const PACKS = ["ember", "cinder", "midnight", "parchment"] as const;
const TIMES = ["day", "dusk", "night"] as const;
const INTENSITY: Record<(typeof TIMES)[number], { lamp: number; fire: number; shaft: number }> = {
  day: { lamp: 0, fire: 0.18, shaft: 0.95 },
  dusk: { lamp: 1, fire: 1, shaft: 0.9 },
  night: { lamp: 1.1, fire: 1.15, shaft: 1.1 },
};

function Stage({ width, children }: { width: number; children: ReactNode }) {
  return (
    <div data-hw-room-root="" className="hw-room-root" style={{ width, background: "var(--hw-pg-bg)", color: "var(--hw-pg-text)" }}>
      <h2 style={{ font: "600 1.5rem/1.2 var(--hw-pg-font-display, serif)", margin: "0 0 1rem" }}>Home scene</h2>
      {children}
    </div>
  );
}

function overlaps(a: RoomSceneRect, b: RoomSceneRect): boolean {
  const w = Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x);
  const h = Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y);
  return w > 0.5 && h > 0.5;
}

function readBox(value: string | null): RoomSceneRect | null {
  if (!value) return null;
  const parts = value.split(",").map((part) => Number(part));
  if (parts.length !== 4 || parts.some((n) => !Number.isFinite(n))) return null;
  return { id: "", x: parts[0], y: parts[1], w: parts[2], h: parts[3] };
}

function wrapperNodes(root: Element): number {
  let count = 0;
  const walk = (el: Element) => {
    if (el.tagName === "svg") return;
    count += 1;
    for (const child of el.children) walk(child);
  };
  walk(root);
  return count;
}

async function expectClear(root: HTMLElement) {
  const scene = root.querySelector(".hw-room-scene");
  if (!scene) throw new Error("missing scene");
  const sceneBox = scene.getBoundingClientRect();
  const ratio = sceneBox.width / sceneBox.height;
  const view = (scene.getAttribute("style") || "").match(/(\d+)\s*\/\s*(\d+)/);
  if (!view) throw new Error("missing aspect");
  await expect(Math.abs(ratio - Number(view[1]) / Number(view[2]))).toBeLessThan(0.02);
  const busy = [...scene.querySelectorAll(".hw-room-scene__art [data-hw-box]")]
    .map((el) => readBox(el.getAttribute("data-hw-box")))
    .filter((box): box is RoomSceneRect => box !== null);
  const slots = [...scene.querySelectorAll("[data-hw-reserved]")];
  await expect(slots.length).toBeGreaterThan(0);
  await expect(busy.length).toBeGreaterThan(0);
  for (const slot of slots) {
    const rect = readBox(slot.getAttribute("data-hw-box"));
    if (!rect) throw new Error("slot box");
    const placed = slot.getBoundingClientRect();
    const left = sceneBox.left + (rect.x / Number(view[1])) * sceneBox.width;
    await expect(Math.abs(placed.left - left)).toBeLessThan(2);
    for (const block of busy) {
      await expect(overlaps(rect, block)).toBe(false);
    }
  }
}

export const Home: Story = {
  globals: { room: "on", theme: "ember", scheme: "light", time: "dusk" },
  render: () => (
    <Stage width={720}>
      <RoomScene scene="home" />
    </Stage>
  ),
  play: async ({ canvasElement }) => {
    const root = canvasElement as HTMLElement;
    const scene = root.querySelector(".hw-room-scene");
    await expect(scene).toBeTruthy();
    await expect(root.querySelectorAll("svg.hw-scene").length).toBe(1);
    await expect(root.querySelector(".hw-room-scene__art")?.getAttribute("aria-hidden")).toBe("true");
    await expect(root.querySelectorAll(".hw-room-flame").length).toBe(3);
    await expect(wrapperNodes(scene as Element)).toBeLessThanOrEqual(400);
    const filtered = root.querySelectorAll("[filter], filter");
    await expect(filtered.length).toBeLessThanOrEqual(200);
    await expectClear(root);
    const prop = root.querySelector("[data-hw-prop='bookstack']");
    await expect(prop).toBeTruthy();
    const picture = root.querySelector("picture.hw-room-scene__prop-raster");
    if (picture) {
      const img = picture.querySelector("img");
      await expect(img?.getAttribute("decoding")).toBe("async");
      await expect(Number(img?.getAttribute("width"))).toBeGreaterThan(0);
      await expect(Number(img?.getAttribute("height"))).toBeGreaterThan(0);
    } else {
      const svg = prop?.querySelector("svg");
      await expect(svg?.getAttribute("width")).toBe("71");
      await expect(svg?.getAttribute("height")).toBe("28");
      await expect(svg?.getAttribute("viewBox")).toBe("1013 606 71 28");
    }

    const html = document.documentElement;
    for (const pack of PACKS) {
      for (const time of TIMES) {
        html.setAttribute("data-hw-room", "1");
        html.setAttribute("data-hw-theme", pack);
        html.setAttribute("data-hw-time", time);
        const style = getComputedStyle(html);
        const want = INTENSITY[time];
        await expect(Number(style.getPropertyValue("--hw-lamp"))).toBeCloseTo(want.lamp, 2);
        await expect(Number(style.getPropertyValue("--hw-fire"))).toBeCloseTo(want.fire, 2);
        await expect(Number(style.getPropertyValue("--hw-shaft"))).toBeCloseTo(want.shaft, 2);
      }
    }

    const flame = root.querySelector(".hw-room-flame");
    if (!flame) throw new Error("missing flame");
    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    html.setAttribute("data-hw-fx", "full");
    const full = getComputedStyle(flame).animationName;
    await expect(full).toBe(reduce ? "none" : "hw-room-flicker");
    for (const fx of ["lite", "off"] as const) {
      html.setAttribute("data-hw-fx", fx);
      await expect(getComputedStyle(flame).animationName).toBe("none");
      if (picture) {
        await expect(getComputedStyle(picture).display).toBe("none");
        const fallback = root.querySelector(".hw-room-scene__prop-fallback");
        await expect(fallback ? getComputedStyle(fallback).display : "").toBe("block");
      }
    }
    html.removeAttribute("data-hw-fx");
  },
};

export const Phone: Story = {
  globals: { room: "on", theme: "ember", scheme: "dark", time: "night" },
  render: () => (
    <Stage width={390}>
      <RoomScene scene="home-phone" />
    </Stage>
  ),
  play: async ({ canvasElement }) => {
    const root = canvasElement as HTMLElement;
    await expect(root.querySelector('[data-hw-scene="home-phone"]')).toBeTruthy();
    await expect(root.querySelectorAll(".hw-room-flame").length).toBe(0);
    await expect(root.querySelector("[data-hw-prop]")).toBeNull();
    await expectClear(root);
  },
};

export const Layers: Story = {
  globals: { room: "on", theme: "cinder", scheme: "dark", time: "dusk" },
  render: () => (
    <Stage width={720}>
      <RoomScene scene="home" layers={["wall", "window"]} reserved={[]} />
    </Stage>
  ),
  play: async ({ canvasElement }) => {
    const root = canvasElement as HTMLElement;
    await expect(root.querySelector('[data-hw-layer="wall"]')).toBeTruthy();
    await expect(root.querySelector('[data-hw-layer="window"]')).toBeTruthy();
    await expect(root.querySelector('[data-hw-layer="lamp"]')).toBeNull();
    await expect(root.querySelector('[data-hw-layer="fire"]')).toBeNull();
    await expect(root.querySelector("[data-hw-prop]")).toBeNull();
    await expect(root.querySelectorAll("[data-hw-reserved]").length).toBe(0);
  },
};

export const FlagOff: Story = {
  globals: { room: "off", theme: "ember", scheme: "light", time: "day" },
  render: () => (
    <Stage width={720}>
      <RoomScene scene="home" />
    </Stage>
  ),
  play: async ({ canvasElement }) => {
    await expect(canvasElement.querySelectorAll(".hw-room-scene").length).toBe(0);
    await expect(canvasElement.querySelectorAll("svg.hw-scene").length).toBe(0);
    await expect(canvasElement.querySelectorAll("svg[data-hw-defs]").length).toBe(0);
    await expect(canvasElement.querySelectorAll("[data-hw-prop]").length).toBe(0);
  },
};
