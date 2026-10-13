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
  if (!(stage instanceof HTMLElement)) return "missing stage";
  const box = stage.getBoundingClientRect();
  if (box.height <= 0) return "stage has no height";
  if (box.height > window.innerHeight * 0.5) return `stage ${Math.round(box.height)} > half viewport`;
  const button = stage.querySelector(".hw-home-room__plaque a, .hw-home-room__plaque button");
  if (!(button instanceof HTMLElement)) return "missing continue button";
  const hit = button.getBoundingClientRect();
  if (hit.height < 16) return "continue button has no height";
  if (hit.top < box.top - 1 || hit.bottom > box.bottom + 1) return "continue button is clipped";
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
