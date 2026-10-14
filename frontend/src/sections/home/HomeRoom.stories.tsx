import { useSyncExternalStore } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect } from "storybook/test";
import { HomeApp } from "./HomeApp";
import { homeRoomHeroBound } from "./room/homeRoomRegistry";
import { MOCK_HOME } from "../../mocks/home";
import type { HomePayload } from "../../types/home";
import "../../tokens/room.css";
import "../../../../wp-content/themes/kadence-child/assets/room/dist/room-tokens.css";

const meta = {
  title: "Sections/Home room hero",
  component: HomeApp,
  args: { payload: MOCK_HOME },
} satisfies Meta<typeof HomeApp>;

export default meta;
type Story = StoryObj<typeof meta>;

function stampRoom(on: boolean) {
  const root = document.documentElement;
  if (on) {
    root.setAttribute("data-hw-room", "1");
    root.setAttribute("data-hw-theme", "ember");
    root.setAttribute("data-hw-time", "dusk");
    return;
  }
  root.removeAttribute("data-hw-room");
  root.removeAttribute("data-hw-time");
}

const heroListeners = new Set<() => void>();
let heroPromise: Promise<void> | null = null;

function subscribeHero(onStoreChange: () => void) {
  heroListeners.add(onStoreChange);
  return () => {
    heroListeners.delete(onStoreChange);
  };
}

function requestHero() {
  if (homeRoomHeroBound() || heroPromise) return;
  heroPromise = import("./room/HomeRoomHero").then(() => {
    heroListeners.forEach((listener) => listener());
  });
}

function RoomHome({ payload, on }: { payload: HomePayload; on: boolean }) {
  const bound = useSyncExternalStore(subscribeHero, homeRoomHeroBound, () => false);
  if (on) requestHero();
  stampRoom(on);
  if (on && !bound) return <div data-hw-room-loading="" />;
  return <HomeApp payload={payload} />;
}

async function waitFor(root: HTMLElement, selector: string) {
  const start = Date.now();
  while (Date.now() - start < 4000) {
    const found = root.querySelector(selector);
    if (found) return found;
    await new Promise((resolve) => setTimeout(resolve, 20));
  }
  return null;
}

function heroFits(root: HTMLElement) {
  const stage = root.querySelector(".hw-home-room__stage");
  const scene = root.querySelector(".hw-room-scene");
  const below = root.querySelector(".hw-home-room__below");
  if (!(stage instanceof HTMLElement) || !(scene instanceof HTMLElement) || !(below instanceof HTMLElement)) {
    return "missing stage";
  }
  const box = stage.getBoundingClientRect();
  const sceneBox = scene.getBoundingClientRect();
  const belowBox = below.getBoundingClientRect();
  if (box.height <= 0 || sceneBox.height <= 0) return "stage has no height";
  if (Math.abs(sceneBox.height - box.height) > 2 || Math.abs(sceneBox.width - box.width) > 2) {
    return "scene does not fill the stage";
  }
  if (box.height > 28 * 16 + 2) return `stage ${Math.round(box.height)} is taller than 28rem`;
  if (belowBox.top < box.bottom - 1) return "cards overlay the scene";
  const button = below.querySelector(".hw-home-room__plaque a, .hw-home-room__plaque button");
  if (!(button instanceof HTMLElement)) return "missing continue button";
  const hit = button.getBoundingClientRect();
  if (hit.height < 16) return "continue button has no height";
  if (hit.top < belowBox.top - 1 || hit.bottom > belowBox.bottom + 1) return "continue button is clipped";
  const prompt = root.querySelector(".hw-home-room__prompt:not(.hw-home-room__prompt--flow)");
  if (prompt instanceof HTMLElement) {
    const promptBox = prompt.getBoundingClientRect();
    if (getComputedStyle(prompt).transform !== "none") return "prompt is rotated";
    if (promptBox.left < box.left - 1 || promptBox.right > box.right + 1 || promptBox.bottom > box.bottom + 1) {
      return "prompt is outside the scene";
    }
  }
  return "ok";
}

export const FlagOff: Story = {
  render: (args) => <RoomHome payload={args.payload} on={false} />,
  play: async ({ canvasElement }) => {
    await expect(canvasElement.querySelector("[data-hw-section='home.evening-desk']")).toBeTruthy();
    await expect(canvasElement.querySelector("[data-hw-scene]")).toBeNull();
    await expect(canvasElement.querySelector("[data-hw-section='home.room-hero']")).toBeNull();
  },
};

export const SceneHero: Story = {
  render: (args) => <RoomHome payload={args.payload} on />,
  play: async ({ canvasElement }) => {
    await expect(await waitFor(canvasElement, "[data-hw-scene='home'], [data-hw-scene='home-phone']")).toBeTruthy();
    await expect(canvasElement.querySelector("[data-hw-section='home.evening-desk']")).toBeNull();
    await expect(canvasElement.querySelector(".hw-evening-desk")).toBeNull();
    await expect(canvasElement.textContent?.includes("Echoes of the Shifting City")).toBe(true);
    await expect(canvasElement.textContent?.includes("The Lantern Road")).toBe(false);
    await expect(canvasElement.querySelector("[data-hw-reserved='greet']")).toBeTruthy();
    await expect(canvasElement.querySelector("[data-hw-reserved='streak']")).toBeTruthy();
    await expect(canvasElement.querySelector(".hw-home-room__plaque")).toBeTruthy();
    await expect(heroFits(canvasElement)).toBe("ok");
    await expect(canvasElement.querySelector(".hw-home-popular .hw-card-vessel-slot")).toBeNull();
    const nodes = canvasElement.querySelectorAll("*").length;
    let filtered = 0;
    canvasElement.querySelectorAll("*").forEach((el) => {
      const style = getComputedStyle(el);
      if (style.filter !== "none" || style.backdropFilter !== "none") filtered += 1;
    });
    await expect(nodes).toBeLessThanOrEqual(5000);
    await expect(filtered).toBeLessThanOrEqual(200);
  },
};

export const EmptyDesk: Story = {
  args: {
    payload: { ...MOCK_HOME, continue: null, continue_items: [] },
  },
  render: (args) => <RoomHome payload={args.payload} on />,
  play: async ({ canvasElement }) => {
    await expect(await waitFor(canvasElement, "[data-hw-continue='0']")).toBeTruthy();
    await expect(canvasElement.querySelector(".hw-home-room__book")).toBeNull();
    await expect(canvasElement.querySelector(".hw-home-room__plaque")).toBeNull();
    await expect(canvasElement.querySelector("[data-hw-section='home.evening-desk']")).toBeNull();
    await expect(canvasElement.textContent).toContain("The desk is clear.");
    await expect(canvasElement.querySelector("[data-hw-reserved='greet']")).toBeTruthy();
  },
};
