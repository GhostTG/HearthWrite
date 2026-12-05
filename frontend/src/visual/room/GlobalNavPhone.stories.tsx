import { useLayoutEffect } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect } from "storybook/test";
import "../../../../wp-content/themes/kadence-child/CSS/HearthWriteGlobalNav.css";
import "../../../../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css";

const meta = {
  title: "Visual/Room global nav phone",
  tags: ["room"],
  parameters: {
    layout: "fullscreen",
    viewport: { width: 390, height: 844 },
  },
} satisfies Meta;

export default meta;

type Story = StoryObj;

const HUMP =
  "M0 38V34H3C9.4 34 10.8 27 11.3 22A26 26 0 0 1 60.7 22C61.2 27 62.6 34 69 34H72V38H0Z";

function Bars({ time, fx, story }: { time: string | null; fx: string; story?: boolean }) {
  useLayoutEffect(() => {
    const root = document.documentElement;
    const body = document.body;
    root.setAttribute("data-hw-room", "1");
    root.setAttribute("data-hw-theme", "ember");
    root.setAttribute("data-hw-scheme", "light");
    root.setAttribute("data-hw-fx", fx);
    if (time) root.setAttribute("data-hw-time", time);
    else root.removeAttribute("data-hw-time");
    body.classList.add("hw-room", "hw-global-nav-active");
    body.classList.toggle("single-story", Boolean(story));
    return () => {
      body.classList.remove("hw-room", "hw-global-nav-active", "single-story");
    };
  }, [time, fx, story]);

  return (
    <>
      <header className="hw-site-header hw-global-nav" data-hw-global-nav data-hw-room-owned="nav" role="banner">
        <div className="hw-site-header__inner hw-global-nav__inner">
          <div className="hw-global-nav__left">
            <a className="hw-global-nav__brand" href="#home" aria-label="Hearthwrite home">
              <span className="hw-global-nav__brand-mark" aria-hidden="true" />
              <span className="hw-global-nav__brand-text">Hearthwrite</span>
            </a>
          </div>
          <nav className="hw-global-nav__center" aria-label="Primary desktop">
            <a className="hw-global-nav__link" href="#explore">
              Explore
            </a>
          </nav>
        </div>
        <nav className="hw-phone-tabbar" aria-label="Primary">
          <svg className="hw-phone-tabbar__hump" viewBox="0 0 72 38" aria-hidden="true" focusable="false">
            <path fill="currentColor" d={HUMP} />
          </svg>
          <a className="hw-phone-tab" href="#home">
            <span>Home</span>
          </a>
          <a className="hw-phone-tab" href="#explore">
            <span>Explore</span>
          </a>
          <a className="hw-phone-tab hw-phone-tab--studio is-active" href="#studio" aria-current="page">
            <span className="hw-phone-tab__studio-orb" aria-hidden="true" />
            <span>Studio</span>
          </a>
          <a className="hw-phone-tab" href="#social">
            <span>Social</span>
          </a>
          <a className="hw-phone-tab" href="#more">
            <span>More</span>
          </a>
        </nav>
      </header>
      <h2>Section</h2>
    </>
  );
}

async function setViewport(width: number, height: number) {
  const { page } = await import("vitest/browser");
  await page.viewport(width, height);
}

function headerOf(canvas: HTMLElement): HTMLElement {
  const header = canvas.querySelector(".hw-global-nav");
  if (!(header instanceof HTMLElement)) throw new Error("nav missing");
  return header;
}

function tabbarOf(canvas: HTMLElement): HTMLElement {
  const bar = canvas.querySelector(".hw-phone-tabbar");
  if (!(bar instanceof HTMLElement)) throw new Error("tab bar missing");
  return bar;
}

async function assertPhone(canvas: HTMLElement, width: number) {
  await setViewport(width, 844);
  await expect(window.innerWidth).toBe(width);
  await expect(window.matchMedia("(max-width: 720px)").matches).toBe(true);
  await expect(document.documentElement.scrollWidth).toBeLessThanOrEqual(window.innerWidth);

  const rootStyle = getComputedStyle(document.documentElement);
  const tabH = rootStyle.getPropertyValue("--hw-phone-tab-h");
  await expect(tabH).toContain("4rem");
  await expect(tabH).not.toContain("3.4rem");
  await expect(rootStyle.getPropertyValue("--hw-phone-top-h").trim()).toBe("56px");

  const header = headerOf(canvas);
  await expect(header.getAttribute("data-hw-room-owned")).toBe("nav");
  await expect(getComputedStyle(header).zIndex).toBe("12000");

  const bar = tabbarOf(canvas);
  const barStyle = getComputedStyle(bar);
  await expect(barStyle.display).toBe("flex");
  await expect(barStyle.position).toBe("fixed");
  await expect(barStyle.zIndex).toBe("12010");
  const rect = bar.getBoundingClientRect();
  await expect(rect.left).toBeLessThanOrEqual(1);
  await expect(rect.right).toBeGreaterThanOrEqual(width - 1);
  await expect(rect.bottom).toBeGreaterThanOrEqual(window.innerHeight - 2);
  await expect(rect.top).toBeGreaterThan(window.innerHeight * 0.7);

  const hump = canvas.querySelector(".hw-phone-tabbar__hump");
  if (!(hump instanceof SVGElement)) throw new Error("hump missing");
  const plate = getComputedStyle(bar, "::before").backgroundColor;
  await expect(getComputedStyle(hump).color).toBe(plate);
  await expect(plate).not.toBe("rgba(0, 0, 0, 0)");

  const orb = canvas.querySelector(".hw-phone-tab__studio-orb");
  if (!(orb instanceof HTMLElement)) throw new Error("studio orb missing");
  const orbStyle = getComputedStyle(orb);
  await expect(orbStyle.width).toBe(orbStyle.height);
  await expect(parseFloat(orbStyle.borderRadius)).toBeGreaterThan(10);

  const tab = canvas.querySelector(".hw-phone-tab");
  if (!(tab instanceof HTMLElement)) throw new Error("tab missing");
  await expect(parseFloat(getComputedStyle(tab).minHeight)).toBeGreaterThanOrEqual(44);

  const word = canvas.querySelector(".hw-global-nav__brand-text");
  if (!(word instanceof HTMLElement)) throw new Error("wordmark missing");
  await expect(getComputedStyle(word).fontFamily.toLowerCase()).toContain("cormorant");
  await expect(word.textContent).toBe("Hearthwrite");

  const brand = canvas.querySelector(".hw-global-nav__brand");
  if (!(brand instanceof HTMLElement)) throw new Error("brand missing");
  brand.focus({ focusVisible: true });
  await expect(parseFloat(getComputedStyle(brand).outlineWidth)).toBeGreaterThanOrEqual(3);
}

export const Solid: Story = {
  globals: { room: "on", theme: "ember", scheme: "light", time: "day" },
  render: () => <Bars time={null} fx="off" />,
  play: async ({ canvasElement }) => {
    await expect(document.documentElement.getAttribute("data-hw-time")).toBeNull();
    await assertPhone(canvasElement, 390);
    await assertPhone(canvasElement, 360);
    const header = headerOf(canvasElement);
    const bar = getComputedStyle(header);
    await expect(bar.backgroundColor).not.toBe("transparent");
    await expect(bar.backgroundColor).not.toBe("rgba(0, 0, 0, 0)");
    await expect(bar.backdropFilter).not.toContain("blur");
    const veil = getComputedStyle(header, "::before");
    await expect(veil.backdropFilter).not.toContain("blur");
    const heading = canvasElement.querySelector("h2");
    if (!(heading instanceof HTMLElement)) throw new Error("heading missing");
    await expect(parseFloat(getComputedStyle(heading).scrollMarginTop)).toBeGreaterThan(56);
  },
};

export const StoryPage: Story = {
  globals: { room: "on", theme: "ember", scheme: "light", time: "day" },
  render: () => <Bars time={null} fx="off" story />,
  play: async ({ canvasElement }) => {
    await assertPhone(canvasElement, 390);
    const header = headerOf(canvasElement);
    const bar = getComputedStyle(header);
    await expect(bar.backgroundColor).not.toBe("transparent");
    await expect(bar.backgroundColor).not.toBe("rgba(0, 0, 0, 0)");
    await expect(bar.backdropFilter).not.toContain("blur");
    const dock = getComputedStyle(tabbarOf(canvasElement), "::before").backgroundColor;
    await expect(bar.backgroundColor).toBe(dock);
  },
};

export const SceneFull: Story = {
  globals: { room: "on", theme: "ember", scheme: "light", time: "dusk" },
  render: () => <Bars time="dusk" fx="full" />,
  play: async ({ canvasElement }) => {
    await assertPhone(canvasElement, 390);
    const header = headerOf(canvasElement);
    await expect(getComputedStyle(header).backdropFilter).not.toContain("blur");
    const veil = getComputedStyle(header, "::before");
    await expect(veil.backdropFilter).toContain("blur");
    const dock = tabbarOf(canvasElement).getBoundingClientRect();
    await expect(dock.bottom).toBeGreaterThanOrEqual(window.innerHeight - 2);
    const plate = getComputedStyle(tabbarOf(canvasElement), "::before").backgroundColor;
    await expect(plate).not.toBe("rgba(0, 0, 0, 0)");
  },
};
