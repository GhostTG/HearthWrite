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

function boxText(el: HTMLElement) {
  const r = el.getBoundingClientRect();
  return `${Math.round(r.left)},${Math.round(r.top)} ${Math.round(r.width)}x${Math.round(r.height)}`;
}

function boxesAlign(root: HTMLElement, id: string) {
  const slot = root.querySelector(`.hw-room-scene__slot[data-hw-reserved="${id}"]`);
  const copy = root.querySelector(`.hw-home-room__layer [data-hw-reserved="${id}"]`);
  if (!(slot instanceof HTMLElement) || !(copy instanceof HTMLElement)) return `missing ${id}`;
  const a = slot.getBoundingClientRect();
  const b = copy.getBoundingClientRect();
  const ok =
    a.width >= 8 &&
    a.height >= 8 &&
    Math.abs(a.left - b.left) < 3 &&
    Math.abs(a.top - b.top) < 3 &&
    Math.abs(a.width - b.width) < 3 &&
    Math.abs(a.height - b.height) < 3;
  return ok ? "ok" : `${id} slot ${boxText(slot)} copy ${boxText(copy)}`;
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
    await expect(boxesAlign(canvasElement, "greet")).toBe("ok");
    await expect(boxesAlign(canvasElement, "streak")).toBe("ok");
    const plaque = canvasElement.querySelector(".hw-home-room__plaque");
    await expect(plaque).toBeTruthy();
    await expect(boxesAlign(canvasElement, "plaque")).toBe("ok");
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
    await expect(boxesAlign(canvasElement, "greet")).toBe("ok");
  },
};
